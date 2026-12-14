<?php

namespace App\Services;

use App\Models\ErrorTicket;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/**
 * Persists auto-captured and user-reported errors into sys_error_tickets.
 *
 * DEBUG MAP:
 *   Ticket not created after crash     → recordAuto(); check Schema::hasTable(sys_error_tickets)
 *   Duplicate tickets flooding         → fingerprint() + DEDUPE_HOURS; consolidateHistoricalDuplicates()
 *   Wrong subsystem on ticket          → detectSubsystem($url)
 *   Circuit-breaker / muted errors     → getActiveGuards(); clearGuardsCache() after status change
 *   Slow-internet notices vs real 500  → isSlowInternet()
 *
 * Callers: App exception handler / rms-error.js → recordAuto; Admin Tickets UI → recordUser.
 */
class ErrorTicketRecorder
{
    private const DEDUPE_HOURS = 6;

    /**
     * Creates or bumps an auto-captured server error ticket.
     */
    public static function recordAuto(array $payload): ?ErrorTicket
    {
        try {
            if (! Schema::hasTable('sys_error_tickets')) {
                return null;
            }

            $reference = (string) ($payload['reference'] ?? '');
            $fingerprint = self::fingerprint(
                (string) ($payload['exception_class'] ?? ''),
                (string) ($payload['file'] ?? ''),
                (int) ($payload['line'] ?? 0),
                (string) ($payload['message'] ?? '')
            );

            if ($reference !== '') {
                $existingByRef = ErrorTicket::query()
                    ->where('reference', $reference)
                    ->orWhere('ticket_number', $reference)
                    ->first();
                if ($existingByRef) {
                    return self::bump($existingByRef, $payload, isAuto: true);
                }
            }

            $openMatch = ErrorTicket::query()
                ->where('fingerprint', $fingerprint)
                ->whereIn('status', ['open', 'in_progress', 'notice'])
                ->where('last_seen_at', '>=', now()->subHours(self::DEDUPE_HOURS))
                ->orderByDesc('last_seen_at')
                ->first();

            if ($openMatch) {
                return self::bump($openMatch, $payload, isAuto: true);
            }

            $title = trim((string) ($payload['title'] ?? 'Server error'));
            if ($title === '') {
                $title = 'Server error';
            }

            $isNotice = self::isSlowInternet($payload);
            $initialContext = self::appendOccurrence(
                is_array($payload['context'] ?? null) ? $payload['context'] : [],
                [
                    'source' => ErrorTicket::SOURCE_AUTO,
                    'url' => $payload['url'] ?? null,
                    'http_status' => $payload['http_status'] ?? 500,
                    'reference' => $reference !== '' ? $reference : null,
                ]
            );

            $created = ErrorTicket::query()->create([
                'ticket_number' => $reference !== '' ? $reference : self::nextTicketNumber('SRV'),
                'source' => ErrorTicket::SOURCE_AUTO,
                'reference' => $reference !== '' ? $reference : null,
                'fingerprint' => $fingerprint,
                'title' => Str::limit($title, 240),
                'description' => (string) ($payload['message'] ?? ''),
                'kind' => $payload['kind'] ?? 'server',
                'http_status' => $payload['http_status'] ?? 500,
                'url' => isset($payload['url']) ? Str::limit((string) $payload['url'], 2000, '') : null,
                'subsystem' => self::detectSubsystem($payload['url'] ?? null),
                'exception_class' => $payload['exception_class'] ?? null,
                'file' => $payload['file'] ?? null,
                'line' => $payload['line'] ?? null,
                'context' => $initialContext,
                'status' => $isNotice ? 'notice' : 'open',
                'priority' => $isNotice ? 'low' : self::priorityFromStatus((int) ($payload['http_status'] ?? 500)),
                'occurrence_count' => 1,
                'last_seen_at' => now(),
                'reported_by' => Auth::id(),
            ]);

            self::clearGuardsCache();

            return $created;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Creates a user-submitted error ticket (may merge with an auto ticket).
     * @throws \Illuminate\Validation\ValidationException|\RuntimeException
     */
    public static function recordUser(array $payload): ErrorTicket
    {
        if (! Schema::hasTable('sys_error_tickets')) {
            throw new \RuntimeException('Error ticketing is not available yet.');
        }

        $title = trim((string) ($payload['title'] ?? ''));
        $description = trim((string) ($payload['description'] ?? ''));
        $reference = trim((string) ($payload['reference'] ?? ''));
        $url = (string) ($payload['url'] ?? request()?->fullUrl() ?? '');

        if ($title === '') {
            $title = 'User-reported problem';
        }

        $reporterName = Auth::user()?->username ?? 'User';

        // Case 1: Reference provided matches an existing ticket (e.g. from an error popup or page reference)
        if ($reference !== '') {
            $existing = ErrorTicket::query()
                ->where('reference', $reference)
                ->orWhere('ticket_number', $reference)
                ->first();

            if ($existing) {
                // If it was auto-detected or existing, it becomes User Added | Auto
                $existing->source = ErrorTicket::SOURCE_USER_AUTO;
                if ($description !== '') {
                    $userNote = "[{$reporterName} Report]: {$description}";
                    $existing->description = $existing->description !== ''
                        ? "{$userNote}\n\n--- Diagnostic Stack & Details ---\n{$existing->description}"
                        : $userNote;
                }
                if ($title !== '' && ! in_array(strtolower($title), ['server error', 'client error', 'problem on this page', 'slow internet'], true)) {
                    $existing->title = Str::limit($title, 240);
                }
                if (Auth::check()) {
                    $existing->reported_by = Auth::id();
                }
                $isSlowInternet = self::isSlowInternet($payload)
                    || self::isSlowInternet(['title' => $existing->title, 'description' => $existing->description, 'http_status' => $existing->http_status]);

                if ($isSlowInternet) {
                    $existing->status = 'notice';
                    $existing->priority = 'low';
                } elseif ($payloadPriority = ($payload['priority'] ?? null)) {
                    $existing->priority = $payloadPriority;
                }
                if (! $isSlowInternet && in_array($existing->status, ['resolved', 'closed'], true)) {
                    $existing->status = 'open';
                    $existing->resolved_at = null;
                }
                $existing->occurrence_count = (int) $existing->occurrence_count + 1;
                $existing->last_seen_at = now();
                $existing->context = self::appendOccurrence(
                    is_array($existing->context) ? $existing->context : [],
                    [
                        'source' => ErrorTicket::SOURCE_USER,
                        'url' => $url !== '' ? $url : $existing->url,
                        'http_status' => $payload['http_status'] ?? $existing->http_status,
                        'reference' => $reference !== '' ? $reference : $existing->reference,
                        'note' => $description !== '' ? Str::limit($description, 160) : null,
                    ]
                );
                $existing->save();

                return $existing;
            }
        }

        // Case 2: Matching recent auto ticket on the same path within the last 15 minutes
        if ($url !== '') {
            $pathOnly = parse_url($url, PHP_URL_PATH);
            if (is_string($pathOnly) && $pathOnly !== '' && $pathOnly !== '/') {
                $recentAuto = ErrorTicket::query()
                    ->where('source', ErrorTicket::SOURCE_AUTO)
                    ->whereIn('status', ['open', 'in_progress', 'notice'])
                    ->where('url', 'like', "%{$pathOnly}%")
                    ->where('last_seen_at', '>=', now()->subMinutes(15))
                    ->orderByDesc('last_seen_at')
                    ->first();

                if ($recentAuto) {
                    $recentAuto->source = ErrorTicket::SOURCE_USER_AUTO;
                    if ($description !== '') {
                        $userNote = "[{$reporterName} Report]: {$description}";
                        $recentAuto->description = $recentAuto->description !== ''
                            ? "{$userNote}\n\n--- Diagnostic Stack & Details ---\n{$recentAuto->description}"
                            : $userNote;
                    }
                    if ($title !== '' && ! in_array(strtolower($title), ['server error', 'client error', 'problem on this page', 'slow internet'], true)) {
                        $recentAuto->title = Str::limit($title, 240);
                    }
                    if (Auth::check()) {
                        $recentAuto->reported_by = Auth::id();
                    }

                    if (self::isSlowInternet($payload) || self::isSlowInternet(['title' => $recentAuto->title, 'description' => $recentAuto->description, 'http_status' => $recentAuto->http_status])) {
                        $recentAuto->status = 'notice';
                        $recentAuto->priority = 'low';
                    }

                    $recentAuto->context = self::appendOccurrence(
                        is_array($recentAuto->context) ? $recentAuto->context : [],
                        [
                            'source' => ErrorTicket::SOURCE_USER,
                            'url' => $url !== '' ? $url : $recentAuto->url,
                            'http_status' => $payload['http_status'] ?? $recentAuto->http_status,
                            'reference' => $reference !== '' ? $reference : $recentAuto->reference,
                            'note' => $description !== '' ? Str::limit($description, 160) : null,
                        ]
                    );
                    $recentAuto->save();

                    return $recentAuto;
                }
            }
        }

        // Case 3: Pure user-submitted ticket (no auto-detection match) -> User Added
        $fingerprint = self::fingerprint('user', $url, 0, $title.'|'.$description);
        $isUserNotice = self::isSlowInternet($payload);

        return ErrorTicket::query()->create([
            'ticket_number' => self::nextTicketNumber('TKT'),
            'source' => ErrorTicket::SOURCE_USER,
            'reference' => $reference !== '' ? Str::limit($reference, 32, '') : null,
            'fingerprint' => $fingerprint,
            'title' => Str::limit($title, 240),
            'description' => $description,
            'kind' => $payload['kind'] ?? 'user',
            'http_status' => $payload['http_status'] ?? null,
            'url' => $url !== '' ? Str::limit($url, 2000, '') : null,
            'subsystem' => self::detectSubsystem($url),
            'exception_class' => null,
            'file' => null,
            'line' => null,
            'context' => self::appendOccurrence(
                array_filter([
                    'user_agent' => request()?->userAgent(),
                    'ip' => request()?->ip(),
                    'route' => optional(request()?->route())->getName(),
                ]),
                [
                    'source' => ErrorTicket::SOURCE_USER,
                    'url' => $url !== '' ? $url : null,
                    'http_status' => $payload['http_status'] ?? null,
                    'reference' => $reference !== '' ? Str::limit($reference, 32, '') : null,
                ]
            ),
            'status' => $isUserNotice ? 'notice' : 'open',
            'priority' => $isUserNotice ? 'low' : ($payload['priority'] ?? 'medium'),
            'occurrence_count' => 1,
            'last_seen_at' => now(),
            'reported_by' => Auth::id(),
        ]);
    }

    /**
     * Tells whether is slow internet — used for access and UI decisions.
     */
    public static function isSlowInternet(array $payload): bool
    {
        $title = strtolower((string) ($payload['title'] ?? ''));
        $desc = strtolower((string) ($payload['message'] ?? $payload['description'] ?? ''));
        $httpStatus = (int) ($payload['http_status'] ?? 0);
        $exception = strtolower((string) ($payload['exception_class'] ?? ''));

        if (in_array($httpStatus, [408, 504], true)) {
            return true;
        }

        if (str_contains($title, 'slow internet') || str_contains($title, 'slow connection') || str_contains($title, 'connection is too slow')) {
            return true;
        }

        if (str_contains($desc, 'slow internet') || str_contains($desc, 'connection is too slow') || str_contains($desc, 'internet connection is too slow') || str_contains($desc, 'operation timed out')) {
            return true;
        }

        if (str_contains($exception, 'timeout') || str_contains($exception, 'connectionexception')) {
            return true;
        }

        return false;
    }

    /**
     * Helper used for detect subsystem.
     */
    public static function detectSubsystem(?string $url): ?string
    {
        if (! is_string($url) || $url === '') {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH);
        $path = is_string($path) ? strtolower($path) : strtolower($url);

        return match (true) {
            str_contains($path, '/admin') => 'admin',
            str_contains($path, '/dts') => 'dts',
            str_contains($path, '/rdp') => 'rdp',
            str_contains($path, '/dcs') => 'dcs',
            str_contains($path, '/portal') => 'portal',
            str_contains($path, '/profile') => 'profile',
            default => null,
        };
    }

    /**
     * Helper used for bump.
     */
    private static function bump(ErrorTicket $ticket, array $payload, bool $isAuto = false): ErrorTicket
    {
        $ticket->occurrence_count = (int) $ticket->occurrence_count + 1;
        $ticket->last_seen_at = now();

        if ($isAuto && $ticket->source === ErrorTicket::SOURCE_USER) {
            // Error was originally logged by user, now also caught by automated catcher!
            $ticket->source = ErrorTicket::SOURCE_USER_AUTO;
        }

        if (! empty($payload['reference'])) {
            $ticket->reference = (string) $payload['reference'];
        }
        if (! empty($payload['url']) && empty($ticket->url)) {
            $ticket->url = Str::limit((string) $payload['url'], 2000, '');
        }
        if (! empty($payload['exception_class']) && empty($ticket->exception_class)) {
            $ticket->exception_class = $payload['exception_class'];
        }
        if (! empty($payload['file']) && empty($ticket->file)) {
            $ticket->file = $payload['file'];
        }
        if (! empty($payload['line']) && empty($ticket->line)) {
            $ticket->line = $payload['line'];
        }
        $existingCtx = is_array($ticket->context) ? $ticket->context : [];
        if (! empty($payload['context'])) {
            $incomingCtx = (array) $payload['context'];
            $preservedOccurrences = $existingCtx['occurrences'] ?? null;
            $existingCtx = array_merge($existingCtx, $incomingCtx);
            if (is_array($preservedOccurrences)) {
                $existingCtx['occurrences'] = $preservedOccurrences;
            }
        }
        $ticket->context = self::appendOccurrence($existingCtx, [
            'source' => $isAuto ? ErrorTicket::SOURCE_AUTO : ErrorTicket::SOURCE_USER,
            'url' => $payload['url'] ?? $ticket->url,
            'http_status' => $payload['http_status'] ?? $ticket->http_status,
            'reference' => $payload['reference'] ?? $ticket->reference,
        ]);
        if (self::isSlowInternet($payload) || self::isSlowInternet(['title' => $ticket->title, 'description' => $ticket->description, 'http_status' => $ticket->http_status])) {
            $ticket->status = 'notice';
            $ticket->priority = 'low';
        } elseif ($ticket->status === 'resolved' || $ticket->status === 'closed') {
            $ticket->status = 'open';
            $ticket->resolved_at = null;
        }

        $ticket->save();
        self::clearGuardsCache();

        return $ticket;
    }

    /**
     * Helper used for fingerprint.
     */
    private static function fingerprint(string $class, string $file, int $line, string $message): string
    {
        return hash('sha256', strtolower($class).'|'.strtolower($file).'|'.$line.'|'.md5(strtolower(trim($message))));
    }

    /**
     * Removes or clears data for clear guards cache.
     */
    public static function clearGuardsCache(): void
    {
        try {
            \Illuminate\Support\Facades\Cache::forget('rms_active_error_guards');
            \Illuminate\Support\Facades\Cache::forget('rms_active_error_guards_v2');
        } catch (\Throwable) {}
    }

    /**
     * When a guarded page renders successfully, resolve open auto tickets for that path
     * so the client circuit-breaker stops blocking navigation back to a fixed page.
     */
    public static function resolveGuardsForPath(?string $path): int
    {
        $path = self::normalizeGuardPath($path);
        if ($path === null || $path === '/' || str_contains($path, '/api/')) {
            return 0;
        }

        try {
            if (! Schema::hasTable('sys_error_tickets')) {
                return 0;
            }

            $tickets = ErrorTicket::query()
                ->whereIn('source', [ErrorTicket::SOURCE_AUTO, ErrorTicket::SOURCE_USER_AUTO])
                ->whereIn('status', [ErrorTicket::STATUS_OPEN, ErrorTicket::STATUS_IN_PROGRESS])
                ->whereNotNull('url')
                ->get(['id', 'url', 'status', 'admin_notes', 'resolved_at']);

            $resolved = 0;
            foreach ($tickets as $ticket) {
                $ticketPath = self::normalizeGuardPath(parse_url((string) $ticket->url, PHP_URL_PATH) ?: null);
                if ($ticketPath !== $path) {
                    continue;
                }
                $ticket->status = ErrorTicket::STATUS_RESOLVED;
                $ticket->resolved_at = now();
                $notes = trim((string) ($ticket->admin_notes ?? ''));
                $autoNote = 'Auto-resolved after successful page render.';
                $ticket->admin_notes = $notes === '' || str_contains($notes, $autoNote)
                    ? ($notes !== '' ? $notes : $autoNote)
                    : ($notes."\n".$autoNote);
                $ticket->save();
                $resolved++;
            }

            if ($resolved > 0) {
                self::clearGuardsCache();
            }

            return $resolved;
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * If the PHP file recorded on an automated crash ticket has been modified after
     * the ticket's last_seen_at timestamp, do not keep blocking navigation to that page.
     */
    private static function isTicketStaleAfterCodeChange(ErrorTicket $ticket): bool
    {
        $file = trim((string) ($ticket->file ?? ''));
        if ($file === '' || ! $ticket->last_seen_at) {
            return false;
        }

        $candidates = [$file];
        if (! str_starts_with($file, '/')) {
            $candidates[] = base_path($file);
        } elseif (str_starts_with($file, '/var/www/html/')) {
            $candidates[] = base_path(substr($file, strlen('/var/www/html/')));
        }

        foreach ($candidates as $path) {
            if (is_file($path)) {
                $mtime = @filemtime($path);
                if (is_int($mtime) && $mtime > $ticket->last_seen_at->getTimestamp()) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Normalizes a URL path for circuit-breaker matching.
     */
    public static function normalizeGuardPath(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }
        $path = strtolower(trim($path));
        if ($path === '') {
            return null;
        }
        if ($path[0] !== '/') {
            $path = '/'.$path;
        }
        if (strlen($path) > 1 && str_ends_with($path, '/')) {
            $path = rtrim($path, '/');
        }

        return $path;
    }

    /**
     * Consolidate historical open/in-progress tickets for the same page/fingerprint into unified threads.
     * Preserves total occurrences, updates last_seen_at, and retains historical reference codes.
     *
     * DEBUG: blocked as duplicate or duplicate slipped through → check here.
     */
    public static function consolidateHistoricalDuplicates(): int
    {
        if (! Schema::hasTable('sys_error_tickets')) {
            return 0;
        }

        try {
            $tickets = ErrorTicket::query()
                ->whereIn('status', [ErrorTicket::STATUS_OPEN, ErrorTicket::STATUS_IN_PROGRESS, ErrorTicket::STATUS_NOTICE])
                ->orderBy('created_at', 'asc')
                ->get();

            if ($tickets->isEmpty()) {
                return 0;
            }

            $groups = $tickets->groupBy(function ($t) {
                if ($t->url) {
                    $path = parse_url($t->url, PHP_URL_PATH);
                    if ($path && $path !== '/' && ! str_contains($path, '/api/')) {
                        return 'path:'.strtolower(rtrim($path, '/'));
                    }
                }

                return 'fp:'.($t->fingerprint ?: $t->title);
            });

            $mergedCount = 0;

            foreach ($groups as $key => $items) {
                if ($items->count() <= 1) {
                    continue;
                }

                // Master ticket is the latest ticket
                /** @var ErrorTicket $master */
                $master = $items->last();
                $others = $items->slice(0, $items->count() - 1);

                $totalOccurrences = (int) $items->sum('occurrence_count');
                $maxLastSeen = $items->max('last_seen_at') ?? now();
                $hasUserReport = $items->contains(fn ($t) => in_array($t->source, [ErrorTicket::SOURCE_USER, ErrorTicket::SOURCE_USER_AUTO], true));

                $master->occurrence_count = max($totalOccurrences, (int) $master->occurrence_count);
                $master->last_seen_at = $maxLastSeen;

                if ($hasUserReport && $master->source === ErrorTicket::SOURCE_AUTO) {
                    $master->source = ErrorTicket::SOURCE_USER_AUTO;
                }

                $allRefs = $items->pluck('reference')->filter()->unique()->values()->all();
                $mergedOccurrences = [];
                foreach ($items as $it) {
                    $itCtx = is_array($it->context) ? $it->context : [];
                    if (! empty($itCtx['occurrences']) && is_array($itCtx['occurrences'])) {
                        foreach ($itCtx['occurrences'] as $occ) {
                            if (is_array($occ) && ! empty($occ['at'])) {
                                $mergedOccurrences[] = $occ;
                            }
                        }
                    } else {
                        $ts = $it->last_seen_at ?? $it->created_at;
                        if ($ts) {
                            $mergedOccurrences[] = [
                                'at' => $ts->toIso8601String(),
                                'source' => $it->source ?: ErrorTicket::SOURCE_AUTO,
                                'user' => $it->reporter?->username ?? 'System',
                                'url' => $it->url ? Str::limit((string) $it->url, 300, '') : null,
                                'http_status' => $it->http_status,
                                'reference' => $it->reference ?: $it->ticket_number,
                            ];
                        }
                    }
                }
                usort($mergedOccurrences, fn ($a, $b) => strcmp((string) ($b['at'] ?? ''), (string) ($a['at'] ?? '')));
                $mergedOccurrences = array_slice($mergedOccurrences, 0, 100);

                $ctx = is_array($master->context) ? $master->context : [];
                if (! empty($allRefs)) {
                    $ctx['historical_references'] = $allRefs;
                }
                if (! empty($mergedOccurrences)) {
                    $ctx['occurrences'] = $mergedOccurrences;
                }
                $master->context = $ctx;

                $master->save();

                ErrorTicket::query()->whereIn('id', $others->pluck('id'))->delete();
                $mergedCount += $others->count();
            }

            if ($mergedCount > 0) {
                self::clearGuardsCache();
            }

            return $mergedCount;
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Loads or finds data for get active guards.
     */
    public static function getActiveGuards(): array
    {
        try {
            if (! Schema::hasTable('sys_error_tickets')) {
                return ['pages' => [], 'modals' => []];
            }

            return \Illuminate\Support\Facades\Cache::remember('rms_active_error_guards_v2', 10, function () {
                $tickets = ErrorTicket::query()
                    ->whereIn('source', [ErrorTicket::SOURCE_AUTO, ErrorTicket::SOURCE_USER_AUTO])
                    ->whereIn('status', [ErrorTicket::STATUS_OPEN, ErrorTicket::STATUS_IN_PROGRESS])
                    ->select('id', 'ticket_number', 'url', 'title', 'subsystem', 'kind', 'http_status', 'reference', 'file', 'context', 'last_seen_at')
                    ->get();

                $pages = [];
                $modals = [];

                foreach ($tickets as $t) {
                    if (self::isTicketStaleAfterCodeChange($t)) {
                        continue;
                    }
                    if ($t->url && self::shouldGuardPage($t)) {
                        $path = parse_url($t->url, PHP_URL_PATH);
                        if ($path && $path !== '/' && !str_contains($path, '/api/')) {
                            $pages[strtolower(rtrim($path, '/'))] = [
                                'ticket' => $t->ticket_number,
                                'title' => $t->title,
                                'ref' => $t->reference,
                                'subsystem' => $t->subsystem,
                                'url' => $t->url,
                            ];
                        }
                    }
                    if (!empty($t->kind) && (str_starts_with($t->kind, 'modal:') || str_starts_with($t->kind, 'modal_'))) {
                        $clean = strtolower(preg_replace('/^modal[:_]/', '', $t->kind));
                        $info = [
                            'ticket' => $t->ticket_number,
                            'title' => $t->title,
                            'ref' => $t->reference,
                        ];
                        $modals[strtolower($t->kind)] = $info;
                        $modals[$clean] = $info;
                    }
                    if (is_array($t->context)) {
                        if (!empty($t->context['component'])) {
                            $cKey = strtolower((string) $t->context['component']);
                            $modals[$cKey] = [
                                'ticket' => $t->ticket_number,
                                'title' => $t->title,
                                'ref' => $t->reference,
                            ];
                        }
                        if (!empty($t->context['modal'])) {
                            $mKey = strtolower((string) $t->context['modal']);
                            $modals[$mKey] = [
                                'ticket' => $t->ticket_number,
                                'title' => $t->title,
                                'ref' => $t->reference,
                            ];
                        }
                    }
                }

                return ['pages' => $pages, 'modals' => $modals];
            });
        } catch (\Throwable) {
            return ['pages' => [], 'modals' => []];
        }
    }

    /**
     * Appends a structured occurrence timestamp entry to a ticket's context['occurrences'] array.
     * Keeps the most recent 100 entries (newest first).
     */
    private static function appendOccurrence(array $context, array $entry): array
    {
        $occurrences = isset($context['occurrences']) && is_array($context['occurrences'])
            ? $context['occurrences']
            : [];

        $record = array_filter([
            'at' => now()->toIso8601String(),
            'source' => (string) ($entry['source'] ?? ErrorTicket::SOURCE_AUTO),
            'user' => Auth::user()?->username ?? 'System / Guest',
            'url' => ! empty($entry['url']) ? Str::limit((string) $entry['url'], 300, '') : null,
            'http_status' => $entry['http_status'] ?? null,
            'reference' => ! empty($entry['reference']) ? (string) $entry['reference'] : null,
            'note' => ! empty($entry['note']) ? (string) $entry['note'] : null,
        ], fn ($v) => $v !== null && $v !== '');

        array_unshift($occurrences, $record);
        $context['occurrences'] = array_slice($occurrences, 0, 100);

        return $context;
    }

    /**
     * Helper used for next ticket number.
     */
    private static function nextTicketNumber(string $prefix): string
    {
        return strtoupper($prefix).'-'.strtoupper(Str::random(6));
    }

    /**
     * Helper used for priority from status.
     */
    private static function priorityFromStatus(int $status): string
    {
        if ($status >= 500) {
            return 'high';
        }
        if ($status === 429 || $status === 408) {
            return 'medium';
        }

        return 'low';
    }

    /**
     * Only hard-block navigation for recent serious server failures.
     * Client popouts / network notices must not lock whole office pages.
     */
    private static function shouldGuardPage(ErrorTicket $ticket): bool
    {
        $kind = strtolower(trim((string) ($ticket->kind ?? '')));
        if (in_array($kind, ['client', 'popout', 'network', 'notice'], true)) {
            return false;
        }
        if (str_starts_with($kind, 'modal:') || str_starts_with($kind, 'modal_')) {
            return false;
        }

        $status = (int) ($ticket->http_status ?? 0);
        // Keep 5xx (and unknown/0 with server kind) as page guards only.
        if ($status > 0 && $status < 500) {
            return false;
        }

        // Stale client POP tickets / one-off auto captures should not lock forever.
        $ticketNo = strtoupper((string) ($ticket->ticket_number ?? ''));
        if (str_starts_with($ticketNo, 'POP-')) {
            return false;
        }

        $lastSeen = $ticket->last_seen_at;
        if ($lastSeen && $lastSeen->lt(now()->subHours(2))) {
            return false;
        }

        return true;
    }
}
