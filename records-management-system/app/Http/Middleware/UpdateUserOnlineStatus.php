<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class UpdateUserOnlineStatus
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     * @return \Symfony\Component\HttpFoundation\Response
     */
    protected static ?array $tableNames = null;

    /**
     * Resolve and statically memoize table names across requests in worker process.
     */
    protected function getTableNames(): array
    {
        if (static::$tableNames !== null) {
            return static::$tableNames;
        }

        return static::$tableNames = [
            'sys_system_settings' => \Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings',
            'sys_account_details' => \Illuminate\Support\Facades\Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details',
            'sys_security_logs'   => \Illuminate\Support\Facades\Schema::hasTable('sys_security_logs') ? 'sys_security_logs' : 'security_logs',
            'sys_security_status' => \Illuminate\Support\Facades\Schema::hasTable('sys_security_status') ? 'sys_security_status' : 'security_status',
        ];
    }

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();
        if (! $user) {
            return $next($request);
        }

        // Let the tab-closed termination beacon run directly without marking the user
        // back online or advancing the page navigation sequence.
        if ($request->is('api/session/tab-closed')) {
            return $next($request);
        }

        $tables = $this->getTableNames();
        $sysSettingsTbl = $tables['sys_system_settings'];
        $accDetailsTbl  = $tables['sys_account_details'];
        $secLogsTbl     = $tables['sys_security_logs'];
        $secStatusTbl   = $tables['sys_security_status'];

        // 1. Determine configured session inactivity / tab-close timeout (Default: 15 minutes, cached 5 min)
        // Client shows a warning after $timeoutMinutes of idle, then allows +1 minute grace
        // before logout — keep the server threshold aligned so polls don't kick mid-warning.
        try {
            $timeoutMinutes = \Illuminate\Support\Facades\Cache::remember('tab_close_idle_timeout_minutes', 300, function () use ($sysSettingsTbl) {
                try {
                    $settingVal = DB::table($sysSettingsTbl)->where('key', 'tab_close_idle_timeout_minutes')->value('value');
                    if ($settingVal !== null && is_numeric($settingVal) && (int) $settingVal > 0) {
                        return (int) $settingVal;
                    }
                } catch (\Throwable) {}
                return 15;
            });
        } catch (\Throwable) {
            $timeoutMinutes = 15;
        }
        $logoutMinutes = $timeoutMinutes + 1;

        $isBackgroundPoll = $this->isAutomatedBackgroundPoll($request);
        $clientActiveMs = (int) ($_COOKIE['rms_client_active'] ?? 0);
        $clientAgeMs = $clientActiveMs > 0 ? ((int) round(microtime(true) * 1000) - $clientActiveMs) : PHP_INT_MAX;
        $clientFresh = $clientActiveMs > 0
            && $clientAgeMs < ($logoutMinutes * 60 * 1000)
            && $clientAgeMs > -120000;

        if ($user) {
            $details = DB::table($accDetailsTbl)->where('account_id', $user->id)->first();
            $now = now();

            // Helper to build appropriate logout response depending on request type (AJAX vs Messify iframe vs Main page)
            $buildLogoutResponse = function (string $reasonMessage, ?string $reasonCode = null) use ($request) {
                $loginUrl = $reasonCode ? route('login', ['reason' => $reasonCode]) : route('login');
                $attachReasonCookie = static function ($resp) use ($reasonCode) {
                    if ($reasonCode) {
                        $resp->cookie('rms_logout_reason', $reasonCode, 5, '/', null, false, false, false, 'Lax');
                    }

                    return $resp;
                };
                if ($request->ajax() || $request->wantsJson() || $request->header('X-Livewire') || $request->header('X-Requested-With') === 'XMLHttpRequest') {
                    $response = response()->json([
                        'error' => 'Unauthenticated',
                        'message' => $reasonMessage,
                        'redirect' => $loginUrl,
                    ], 401);

                    if ($request->header('X-Livewire')) {
                        $response->header('X-Livewire-Redirect', $loginUrl);
                    }

                    return $attachReasonCookie($response);
                }

                if ($request->is('chat/unread-count')) {
                    return $attachReasonCookie(response()->json([
                        'error' => 'Unauthenticated',
                        'message' => $reasonMessage,
                        'redirect' => $loginUrl,
                        'unread' => 0,
                    ], 401));
                }

                // open-chat / chatify are loaded inside the Messify iframe.
                // Never navigate window.top — that was kicking the whole RMS
                // portal to login whenever Chatify SSO or idle checks failed.
                if ($request->is('open-chat', 'chatify*', 'messify*')
                    || $request->headers->get('Sec-Fetch-Dest') === 'iframe') {
                    return response('<!DOCTYPE html><html><head><script>'
                        . 'try{parent.postMessage({type:"rms-chatify-auth-failed",reason:"session_expired"},window.location.origin);}catch(e){}'
                        . 'location.replace("about:blank");'
                        . '</script></head><body></body></html>', 401)
                        ->header('Content-Type', 'text/html');
                }

                return $attachReasonCookie(redirect($loginUrl)->with('error', $reasonMessage));
            };

            // A. Check if Admin modified account (Forced Logout)
            // Admin-forced logout is always enforced, even on background polls,
            // because it is an explicit administrative action, not a passive timeout.
            //
            // Exception: if the current browser session started AFTER force_logout_at,
            // the user already re-authenticated — clear the stale flag and continue.
            if ($details && $details->force_logout_at !== null) {
                $forceAt = \Carbon\Carbon::parse($details->force_logout_at);
                $loginAtTs = (int) $request->session()->get('rms_login_at', 0);
                $sessionIsNewerThanForce = $loginAtTs > 0 && $loginAtTs >= $forceAt->getTimestamp();

                if ($sessionIsNewerThanForce) {
                    DB::table($accDetailsTbl)
                        ->where('account_id', $user->id)
                        ->update(['force_logout_at' => null]);
                    $details->force_logout_at = null;
                } else {
                    try {
                        DB::table($secLogsTbl)->insert([
                            'status' => 3, // Logout
                            'account' => $user->id,
                            'user_ipaddr' => \App\Helpers\NetworkHelper::getClientIp(),
                            'time' => $now,
                        ]);
                    } catch (\Throwable) {}

                    DB::table($accDetailsTbl)
                        ->where('account_id', $user->id)
                        ->update([
                            'force_logout_at' => null,
                            'is_currently_online' => false,
                            'last_online_time' => $now,
                        ]);

                    try {
                        DB::table('sessions')->where('user_id', $user->id)->delete();
                        $wsPushFile = is_file(public_path('chatify/core/WsPush.php'))
                            ? public_path('chatify/core/WsPush.php')
                            : public_path('messify/core/WsPush.php');
                        if (is_file($wsPushFile)) {
                            require_once $wsPushFile;
                            if (class_exists('WsPush')) {
                                \WsPush::forceDisconnect((int) $user->id, 'logged_out');
                            }
                        }
                    } catch (\Throwable) {}

                    $reasonCode = (string) (\Illuminate\Support\Facades\Cache::pull('rms:force_logout_reason:' . (int) $user->id) ?: 'account_updated');
                    $reasonMsg = match ($reasonCode) {
                        'role_office_changed' => 'Your assigned office and role were updated by an Administrator. Please sign in again to apply the changes.',
                        'role_changed' => 'Your account role was updated by an Administrator. Please sign in again to apply the changes.',
                        'office_changed' => 'Your assigned office was updated by an Administrator. Please sign in again to apply the changes.',
                        default => 'Your account details were updated by an Administrator. Please sign in again.',
                    };

                    Auth::logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();

                    return $buildLogoutResponse($reasonMsg, $reasonCode);
                }
            }

            // B. Check if inactive for longer than configured timeout
            // IMPORTANT: Skip this check for automated background polls (e.g. chat/unread-count,
            // wire:poll). Messify's iframe requests go directly to standalone PHP files and bypass
            // this Laravel middleware entirely, so they never refresh last_online_time here.
            // Without this guard, a passive poll would see the stale timestamp and force a logout
            // even though the user is actively chatting — the poll should observe, not enforce.
            //
            // Also skip for a short post-login grace window so a brand-new SSO session is not
            // bounced by a stale last_online_time before the first activity cookie is written.
            $loginAtTs = (int) $request->session()->get('rms_login_at', 0);
            $withinLoginGrace = $loginAtTs > 0 && ((time() - $loginAtTs) < 120);

            if (! $isBackgroundPoll && ! $clientFresh && ! $withinLoginGrace && $details && $details->last_online_time !== null) {
                $lastOnline = \Carbon\Carbon::parse($details->last_online_time);
                // Carbon 3 diffs are signed; always use absolute idle minutes.
                $idleMinutes = $lastOnline->diffInMinutes($now, true);

                // Chatify used to write UTC via gmdate() while Laravel uses Asia/Manila.
                // That made a just-active user look ~8 hours idle. Heal skew instead of
                // logging them out when the gap is clearly a timezone artifact.
                if ($idleMinutes >= 180 && $idleMinutes <= 12 * 60) {
                    DB::table($accDetailsTbl)
                        ->where('account_id', $user->id)
                        ->update([
                            'is_currently_online' => true,
                            'last_online_time' => $now,
                        ]);
                    $details->last_online_time = $now;
                    $idleMinutes = 0;
                }

                if ($idleMinutes >= $logoutMinutes) {
                    $statusId = 3;
                    try {
                        if (DB::table($secStatusTbl)->where('status_id', 8)->exists()) {
                            $statusId = 8;
                        }
                    } catch (\Throwable) {}

                    try {
                        DB::table($secLogsTbl)->insert([
                            'status' => $statusId, // Session Timeout (8) or Logout (3)
                            'account' => $user->id,
                            'user_ipaddr' => \App\Helpers\NetworkHelper::getClientIp(),
                            'time' => $now,
                        ]);
                    } catch (\Throwable) {}

                    DB::table($accDetailsTbl)
                        ->where('account_id', $user->id)
                        ->update([
                            'is_currently_online' => false,
                            'last_online_time' => $now,
                        ]);

                    try {
                        DB::table('sessions')->where('user_id', $user->id)->delete();
                        $wsPushFile = is_file(public_path('chatify/core/WsPush.php'))
                        ? public_path('chatify/core/WsPush.php')
                        : public_path('messify/core/WsPush.php');
                        if (is_file($wsPushFile)) {
                            require_once $wsPushFile;
                            if (class_exists('WsPush')) {
                                \WsPush::forceDisconnect((int) $user->id, 'logged_out');
                            }
                        }
                    } catch (\Throwable) {}

                    Auth::logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();

                    return $buildLogoutResponse("Session expired due to {$timeoutMinutes} minutes of inactivity or tab closure.");
                }
            }

            // C. Refresh activity for a real request, or for a poll while the browser
            // still reports the user as active (including inside a preview iframe).
            if (! $isBackgroundPoll || $clientFresh) {
                $wasOffline = $details && ! $details->is_currently_online;
                DB::table($accDetailsTbl)
                    ->where('account_id', $user->id)
                    ->update([
                        'is_currently_online' => true,
                        'last_online_time' => $now,
                    ]);
                $shouldPushOnline = $wasOffline;
                if (! $shouldPushOnline) {
                    try {
                        $shouldPushOnline = \Illuminate\Support\Facades\Cache::add('rms_presence_push_' . $user->id, true, 60);
                    } catch (\Throwable) {
                        $shouldPushOnline = false;
                    }
                }
                if ($shouldPushOnline) {
                    try {
                        $wsPushFile = is_file(public_path('chatify/core/WsPush.php'))
                        ? public_path('chatify/core/WsPush.php')
                        : public_path('messify/core/WsPush.php');
                        if (is_file($wsPushFile)) {
                            require_once $wsPushFile;
                            if (class_exists('WsPush')) {
                                \WsPush::broadcast('presence', [
                                    'account_id' => (int) $user->id,
                                    'status'     => 'online',
                                    'timestamp'  => time(),
                                ]);
                            }
                        }
                    } catch (\Throwable) {}
                }
            }
        }

        // 2. Mark users who haven't made a request in $logoutMinutes as offline (throttled to once per minute)
        try {
            $shouldCleanup = \Illuminate\Support\Facades\Cache::add('rms_offline_cleanup_lock', true, 60);
        } catch (\Throwable) {
            $shouldCleanup = false;
        }
        if ($shouldCleanup) {
            try {
                $staleIds = DB::table($accDetailsTbl)
                    ->where('is_currently_online', true)
                    ->where('last_online_time', '<', now()->subMinutes($logoutMinutes))
                    ->pluck('account_id')
                    ->all();

                if (! empty($staleIds)) {
                    DB::table($accDetailsTbl)
                        ->whereIn('account_id', $staleIds)
                        ->update(['is_currently_online' => false]);

                    $wsPushFile = is_file(public_path('chatify/core/WsPush.php'))
                        ? public_path('chatify/core/WsPush.php')
                        : public_path('messify/core/WsPush.php');
                    if (is_file($wsPushFile)) {
                        require_once $wsPushFile;
                        if (class_exists('WsPush')) {
                            $nowTs = time();
                            foreach ($staleIds as $staleId) {
                                \WsPush::broadcast('presence', [
                                    'account_id' => (int) $staleId,
                                    'status'     => 'offline',
                                    'timestamp'  => $nowTs,
                                ]);
                            }
                        }
                    }
                }
            } catch (\Throwable) {}
        }

        $isTopLevelDocCandidate = $this->isTopLevelDocumentCandidate($request);
        $previousNavSeq = null;
        $navSeqCacheKey = null;
        if ($isTopLevelDocCandidate && $request->hasSession()) {
            $sessionId = (string) $request->session()->getId();
            $navSeqCacheKey = $sessionId !== '' ? ('rms_nav_seq_' . $sessionId) : null;
            $previousNavSeq = $navSeqCacheKey !== null
                ? (int) \Illuminate\Support\Facades\Cache::get($navSeqCacheKey, (int) $request->session()->get('rms_nav_seq', 0))
                : (int) $request->session()->get('rms_nav_seq', 0);
            $nextNavSeq = $previousNavSeq + 1;
            $request->attributes->set('rms_nav_seq', $nextNavSeq);
            $request->session()->put('rms_nav_seq', $nextNavSeq);
            if ($navSeqCacheKey !== null) {
                try {
                    \Illuminate\Support\Facades\Cache::put($navSeqCacheKey, $nextNavSeq, now()->addHours(12));
                } catch (\Throwable) {}
            }
        }

        $response = $next($request);

        $contentType = (string) $response->headers->get('Content-Type', '');
        $isHtmlDocument = $response->getStatusCode() >= 200
            && $response->getStatusCode() < 300
            && stripos($contentType, 'text/html') !== false
            && ! ($response instanceof \Symfony\Component\HttpFoundation\BinaryFileResponse)
            && ! ($response instanceof \Symfony\Component\HttpFoundation\StreamedResponse);

        if ($previousNavSeq !== null && ! $isHtmlDocument && $request->hasSession() && Auth::check()) {
            $request->session()->put('rms_nav_seq', $previousNavSeq);
            if ($navSeqCacheKey !== null) {
                try {
                    \Illuminate\Support\Facades\Cache::put($navSeqCacheKey, $previousNavSeq, now()->addHours(12));
                } catch (\Throwable) {}
            }
        }

        if ($isHtmlDocument && $isTopLevelDocCandidate && Auth::check()) {
            $response->headers->set('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private');
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', 'Sat, 01 Jan 2000 00:00:00 GMT');
        }

        return $response;
    }

    /**
     * Determine whether the incoming request is a top-level browser HTML document
     * navigation (as opposed to AJAX, Livewire XHR/navigate, prewarm, API, or iframe).
     */
    protected function isTopLevelDocumentCandidate(Request $request): bool
    {
        if (! $request->isMethod('GET')) {
            return false;
        }

        if ($request->ajax()
            || $request->wantsJson()
            || $request->expectsJson()
            || $request->header('X-Livewire')
            || $request->header('X-Livewire-Navigate')
            || $request->header('X-RMS-Prewarm')
            || $request->header('X-Requested-With') === 'XMLHttpRequest') {
            return false;
        }

        $secFetchDest = strtolower((string) $request->headers->get('Sec-Fetch-Dest', ''));
        if ($secFetchDest !== '' && $secFetchDest !== 'document') {
            return false;
        }

        if ($request->is('api/*', 'chat/unread-count', 'open-chat', 'chatify*', 'messify*', 'livewire*')) {
            return false;
        }

        return true;
    }

    /**
     * Determine if the incoming request is an automated background poll
     * (e.g. wire:poll without user action, chat unread count polling, etc.)
     */
    protected function isAutomatedBackgroundPoll(Request $request): bool
    {
        // 1. Chat widget unread count badge polling
        if ($request->is('chat/unread-count')) {
            return true;
        }

        // open-chat is a side-channel iframe handshake, not a user navigation.
        // Do not treat it as activity-enforcing for idle logout.
        if ($request->is('open-chat', 'chatify*', 'messify*')) {
            return true;
        }

        // 2. Livewire requests
        if ($request->header('X-Livewire')) {
            $components = $request->input('components');
            if (is_array($components)) {
                $hasUserAction = false;

                foreach ($components as $component) {
                    // Check for property updates (e.g. typing into inputs, wire:model)
                    $updates = $component['updates'] ?? [];
                    if (! empty($updates)) {
                        $hasUserAction = true;
                        break;
                    }

                    // Check for method calls (e.g. wire:click)
                    $calls = $component['calls'] ?? [];
                    if (! empty($calls)) {
                        foreach ($calls as $call) {
                            $method = $call['method'] ?? '';
                            // Methods used purely by background polls
                            $backgroundPollMethods = ['checkRoleUpdate', 'refresh', 'ping', 'render', 'loadNotifications'];
                            if (! in_array($method, $backgroundPollMethods, true)) {
                                $hasUserAction = true;
                                break 2;
                            }
                        }
                    }
                }

                // If no property updates and no user action calls were found, it's an automated poll
                if (! $hasUserAction) {
                    return true;
                }
            }
        }

        return false;
    }
}
