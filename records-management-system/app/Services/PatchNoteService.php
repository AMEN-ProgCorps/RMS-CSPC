<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;

class PatchNoteService
{
    private const CACHE_RELEASES_KEY = 'patch_notes_releases_all_v3';
    private const CACHE_MTIME_KEY = 'patch_notes_md_mtime_v3';
    private const CACHE_SUBSYSTEMS_SYNCED_HASH_KEY = 'patch_notes_subsystems_synced_hash_v1';
    private const CACHE_TTL_SECONDS = 3600;

    /**
     * Known subsystems registry with their database names and cache keys.
     */
    public static function getSubsystemsMap(): array
    {
        return [
            'dts' => [
                'code' => 'DTS',
                'name' => 'Document Tracking System',
                'cache' => 'subsystem_ver_dts',
                'color' => '#003699',
            ],
            'rdp' => [
                'code' => 'RDP',
                'name' => 'Records Disposition Program',
                'cache' => 'subsystem_ver_rdp',
                'color' => '#0284c7',
            ],
            'dcs' => [
                'code' => 'DCS',
                'name' => 'Document Control System',
                'cache' => 'subsystem_ver_dcs',
                'color' => '#7c3aed',
            ],
            'admin' => [
                'code' => 'ADMIN',
                'name' => 'Admin Console',
                'cache' => 'subsystem_ver_admin_console',
                'color' => '#475569',
            ],
            'profile' => [
                'code' => 'PROFILE',
                'name' => 'Profile Manager',
                'cache' => 'subsystem_ver_profile',
                'color' => '#64748b',
            ],
            'chatify' => [
                'code' => 'CHATIFY',
                'name' => 'Chatify',
                'cache' => 'subsystem_ver_chatify',
                'color' => '#0d9488',
            ],
            'all' => [
                'code' => 'ALL',
                'name' => 'All Subsystems',
                'cache' => null,
                'color' => '#10b981',
            ],
        ];
    }

    /**
     * Path to the master patch notes markdown file.
     */
    public static function getPatchFilePath(): string
    {
        $dir = resource_path('patch-notes');
        if (!is_dir($dir)) {
            File::makeDirectory($dir, 0755, true, true);
        }

        $file = $dir . DIRECTORY_SEPARATOR . 'README.md';
        if (!is_file($file)) {
            file_put_contents($file, "# System Release Notes & Patch Updates\n\nAll notable changes across the system are documented here.\n");
        }

        return $file;
    }

    /**
     * Get raw markdown content from disk.
     */
    public static function getRawContent(): string
    {
        $path = self::getPatchFilePath();
        return is_file($path) ? (string) file_get_contents($path) : '';
    }

    /**
     * Save raw markdown content to disk and immediately refresh the DB cache.
     */
    public static function saveRawContent(string $content): bool
    {
        $path = self::getPatchFilePath();

        if (is_file($path)) {
            $backupPath = resource_path('patch-notes/README.backup.md');
            @copy($path, $backupPath);
        }

        $normalized = str_replace(["\r\n", "\r"], "\n", $content);
        $saved = (bool) file_put_contents($path, $normalized);

        if ($saved) {
            self::syncFromMarkdown(true);
        }

        return $saved;
    }

    /**
     * Parse raw markdown text into structured releases.
     *
     * @return array<int, array{
     *     release_key: string,
     *     version: string,
     *     clean_version: string,
     *     subsystem_code: string,
     *     subsystem_name: string,
     *     date: string,
     *     is_latest: bool,
     *     summary: ?string,
     *     categories: array<int, array{name: string, type: string, items: array<int, array{label: string, text: string, raw: string}>}>,
     *     raw: string
     * }>
     */
    public static function parseMarkdown(string $content): array
    {
        if (trim($content) === '') {
            return [];
        }

        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $content));
        $releases = [];
        $currentRelease = null;
        $currentCategory = null;
        $summaryLines = [];
        $subMap = self::getSubsystemsMap();

        foreach ($lines as $line) {
            $trimmed = trim($line);

            // Version Heading:
            // Matches: ## [DTS v2.4.2] - 2026-11-21 or ## [v2.4.2] - 2026-11-21 (DTS) or ## [v2.4.2] - 2026-11-21
            if (preg_match('/^##\s+\[?(?:([a-zA-Z0-9_\-]+)\s+)?(v?[\d\.]+(?:-[a-zA-Z0-9\.]+)?)\]?(?:\s*-\s*([0-9]{4}-[0-9]{2}-[0-9]{2}))?(?:\s*\(([^)]+)\))?/i', $trimmed, $m)) {
                if ($currentRelease !== null) {
                    if ($currentCategory !== null) {
                        $currentRelease['categories'][] = $currentCategory;
                        $currentCategory = null;
                    }
                    if (!empty($summaryLines) && empty($currentRelease['summary'])) {
                        $currentRelease['summary'] = trim(implode("\n", $summaryLines));
                        $summaryLines = [];
                    }
                    $releases[] = $currentRelease;
                }

                $prefixSub = !empty($m[1]) ? trim($m[1]) : (!empty($m[4]) ? trim($m[4]) : 'ALL');
                $subKey = strtolower($prefixSub);
                $subCode = $subMap[$subKey]['code'] ?? strtoupper($prefixSub);
                $subName = $subMap[$subKey]['name'] ?? ($subCode === 'ALL' ? 'All Subsystems' : $subCode);

                $version = trim($m[2]);
                $cleanVer = ltrim($version, 'vV');
                $formattedVer = str_starts_with(strtolower($version), 'v') ? $version : 'v' . $version;
                $date = isset($m[3]) ? trim($m[3]) : '';

                $currentRelease = [
                    'release_key' => $subCode . ':' . $formattedVer,
                    'version' => $formattedVer,
                    'clean_version' => $cleanVer,
                    'subsystem_code' => $subCode,
                    'subsystem_name' => $subName,
                    'date' => $date,
                    'is_latest' => false,
                    'summary' => null,
                    'categories' => [],
                    'raw' => $line . "\n",
                ];
                $summaryLines = [];
                continue;
            }

            if ($currentRelease === null) {
                continue;
            }

            $currentRelease['raw'] .= $line . "\n";

            // Category Heading: e.g. ### Added, ### Fixed, ### Changed, ### Security, etc.
            if (preg_match('/^###\s+([A-Za-z0-9_\-\s]+)/', $trimmed, $cm)) {
                if ($currentCategory !== null) {
                    $currentRelease['categories'][] = $currentCategory;
                }
                if (!empty($summaryLines) && empty($currentRelease['summary'])) {
                    $currentRelease['summary'] = trim(implode("\n", $summaryLines));
                    $summaryLines = [];
                }

                $catName = trim($cm[1]);
                $catType = strtolower($catName);
                if (str_contains($catType, 'add') || str_contains($catType, 'feat') || str_contains($catType, 'new')) {
                    $normType = 'added';
                } elseif (str_contains($catType, 'fix') || str_contains($catType, 'bug') || str_contains($catType, 'patch')) {
                    $normType = 'fixed';
                } elseif (str_contains($catType, 'change') || str_contains($catType, 'update') || str_contains($catType, 'improv')) {
                    $normType = 'changed';
                } elseif (str_contains($catType, 'secur')) {
                    $normType = 'security';
                } elseif (str_contains($catType, 'deprecat')) {
                    $normType = 'deprecated';
                } elseif (str_contains($catType, 'remov')) {
                    $normType = 'removed';
                } else {
                    $normType = 'info';
                }

                $currentCategory = [
                    'name' => $catName,
                    'type' => $normType,
                    'items' => [],
                ];
                continue;
            }

            // List item: - **Label**: Text or - Text or * Text
            if (preg_match('/^[-*]\s+(.*)$/', $trimmed, $im)) {
                $itemText = trim($im[1]);
                $label = '';
                $text = $itemText;

                if (preg_match('/^\*\*([^*]+)\*\*:\s*(.*)$/', $itemText, $lm)) {
                    $label = trim($lm[1]);
                    $text = trim($lm[2]);
                }

                $item = [
                    'label' => $label,
                    'text' => $text,
                    'raw' => $itemText,
                ];

                if ($currentCategory === null) {
                    $currentCategory = [
                        'name' => 'General',
                        'type' => 'info',
                        'items' => [],
                    ];
                }
                $currentCategory['items'][] = $item;
                continue;
            }

            // Prose line (could be release summary)
            if ($currentCategory === null && $trimmed !== '' && !str_starts_with($trimmed, '---')) {
                $summaryLines[] = $trimmed;
            }
        }

        if ($currentRelease !== null) {
            if ($currentCategory !== null) {
                $currentRelease['categories'][] = $currentCategory;
            }
            if (!empty($summaryLines) && empty($currentRelease['summary'])) {
                $currentRelease['summary'] = trim(implode("\n", $summaryLines));
            }
            $releases[] = $currentRelease;
        }

        // Deduplicate release_key in case README.md contains repeated [SUB vX.Y.Z] headers
        $seenKeys = [];
        foreach ($releases as &$rel) {
            $baseKey = $rel['release_key'];
            if (isset($seenKeys[$baseKey])) {
                $seenKeys[$baseKey]++;
                $rel['release_key'] = $baseKey . '#' . $seenKeys[$baseKey];
            } else {
                $seenKeys[$baseKey] = 1;
            }
        }
        unset($rel);

        return $releases;
    }

    /**
     * Synchronize releases from resources/patch-notes/README.md into the sys_patch_notes DB cache table.
     * Returns the number of releases synced.
     */
    public static function syncFromMarkdown(bool $force = false): int
    {
        $path = self::getPatchFilePath();
        $content = is_file($path) ? (string) file_get_contents($path) : '';
        $hash = hash('sha256', $content);
        $mtime = is_file($path) ? (int) @filemtime($path) : 0;

        if (!self::hasPatchNotesTable()) {
            $parsed = self::parseMarkdown($content);
            try {
                Cache::put(self::CACHE_RELEASES_KEY, $parsed, self::CACHE_TTL_SECONDS);
                Cache::put(self::CACHE_MTIME_KEY, $mtime, self::CACHE_TTL_SECONDS);
            } catch (\Throwable) {
            }
            self::syncAllSubsystemVersionsFromReleases($parsed, $hash, $force);
            return count($parsed);
        }

        if (!$force) {
            $existingHash = DB::table('sys_patch_notes')->value('source_hash');
            if ($existingHash !== null && hash_equals((string) $existingHash, $hash)) {
                $rows = self::loadReleasesFromDatabase();
                try {
                    Cache::put(self::CACHE_RELEASES_KEY, $rows, self::CACHE_TTL_SECONDS);
                    Cache::put(self::CACHE_MTIME_KEY, $mtime, self::CACHE_TTL_SECONDS);
                } catch (\Throwable) {
                }
                self::syncAllSubsystemVersionsFromReleases($rows, $hash, false);
                return count($rows);
            }
        }

        $parsed = self::parseMarkdown($content);
        $now = now();

        DB::transaction(function () use ($parsed, $hash, $now) {
            DB::table('sys_patch_notes')->delete();

            if (!empty($parsed)) {
                $rows = [];
                foreach ($parsed as $idx => $rel) {
                    $rows[] = [
                        'release_key' => $rel['release_key'],
                        'subsystem_code' => $rel['subsystem_code'],
                        'subsystem_name' => $rel['subsystem_name'],
                        'version' => $rel['version'],
                        'clean_version' => $rel['clean_version'],
                        'release_date' => $rel['date'] ?: null,
                        'summary' => $rel['summary'],
                        'categories' => json_encode($rel['categories'], JSON_UNESCAPED_UNICODE),
                        'raw_markdown' => $rel['raw'],
                        'sort_order' => $idx,
                        'source_hash' => $hash,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                DB::table('sys_patch_notes')->insert($rows);
            }
        });

        try {
            Cache::put(self::CACHE_RELEASES_KEY, $parsed, self::CACHE_TTL_SECONDS);
            Cache::put(self::CACHE_MTIME_KEY, $mtime, self::CACHE_TTL_SECONDS);
        } catch (\Throwable) {
            // Ignore file-cache permission errors; DB cache is already updated
        }

        self::syncAllSubsystemVersionsFromReleases($parsed, $hash, $force);

        return count($parsed);
    }

    /**
     * Load all releases from the fast DB cache table (with Laravel Cache + automatic MD freshness check).
     */
    public static function getAllReleases(): array
    {
        $path = self::getPatchFilePath();
        $currentMtime = is_file($path) ? (int) @filemtime($path) : 0;
        $cachedMtime = Cache::get(self::CACHE_MTIME_KEY);
        $cachedReleases = Cache::get(self::CACHE_RELEASES_KEY);

        if (is_array($cachedReleases) && $cachedMtime !== null && (int) $cachedMtime === $currentMtime) {
            return $cachedReleases;
        }

        if (self::hasPatchNotesTable()) {
            try {
                $dbRows = self::loadReleasesFromDatabase();

                // Auto-sync when DB is empty (new school / fresh deployment) or README.md changed on disk
                $needsSync = empty($dbRows);
                $mdHash = null;
                if ($currentMtime > 0) {
                    $content = is_file($path) ? (string) file_get_contents($path) : '';
                    $mdHash = hash('sha256', $content);
                    if (!$needsSync) {
                        $dbHash = DB::table('sys_patch_notes')->value('source_hash');
                        if ($dbHash === null || !hash_equals((string) $dbHash, $mdHash)) {
                            $needsSync = true;
                        }
                    }
                }

                if ($needsSync) {
                    self::syncFromMarkdown(true);
                    $dbRows = self::loadReleasesFromDatabase();
                } else {
                    self::syncAllSubsystemVersionsFromReleases($dbRows, $mdHash, false);
                }

                try {
                    Cache::put(self::CACHE_RELEASES_KEY, $dbRows, self::CACHE_TTL_SECONDS);
                    Cache::put(self::CACHE_MTIME_KEY, $currentMtime, self::CACHE_TTL_SECONDS);
                } catch (\Throwable) {
                    // Ignore file-cache write failures
                }
                return $dbRows;
            } catch (\Throwable) {
                // Fall back to direct markdown parse if DB is temporarily unavailable
            }
        }

        $parsed = self::parseMarkdown(self::getRawContent());
        try {
            Cache::put(self::CACHE_RELEASES_KEY, $parsed, self::CACHE_TTL_SECONDS);
            Cache::put(self::CACHE_MTIME_KEY, $currentMtime, self::CACHE_TTL_SECONDS);
        } catch (\Throwable) {
            // Ignore file-cache write failures
        }
        return $parsed;
    }

    /**
     * Query structured releases directly from sys_patch_notes.
     */
    protected static function loadReleasesFromDatabase(): array
    {
        $rows = DB::table('sys_patch_notes')
            ->orderBy('sort_order')
            ->get();

        $releases = [];
        foreach ($rows as $row) {
            $categories = is_string($row->categories)
                ? json_decode($row->categories, true)
                : (is_array($row->categories) ? $row->categories : []);

            $releases[] = [
                'release_key' => (string) $row->release_key,
                'version' => (string) $row->version,
                'clean_version' => (string) $row->clean_version,
                'subsystem_code' => (string) $row->subsystem_code,
                'subsystem_name' => (string) $row->subsystem_name,
                'date' => (string) ($row->release_date ?? ''),
                'is_latest' => false,
                'summary' => $row->summary !== null ? (string) $row->summary : null,
                'categories' => is_array($categories) ? $categories : [],
                'raw' => (string) ($row->raw_markdown ?? ''),
            ];
        }

        return $releases;
    }

    /**
     * Get structured releases (optionally filtered by subsystem).
     * Marks the first matching release as is_latest AFTER filtering.
     */
    public static function getReleases(?string $subsystemFilter = null): array
    {
        $releases = self::getAllReleases();

        if (!empty($subsystemFilter) && strtoupper(trim($subsystemFilter)) !== 'ALL') {
            $sf = strtoupper(trim($subsystemFilter));
            $releases = array_values(array_filter(
                $releases,
                fn($r) => $r['subsystem_code'] === $sf || $r['subsystem_code'] === 'ALL'
            ));
        } else {
            $releases = array_values($releases);
        }

        foreach ($releases as $idx => &$rel) {
            $rel['is_latest'] = ($idx === 0);
        }
        unset($rel);

        return $releases;
    }

    /**
     * Get the latest release (optionally filtered by subsystem).
     */
    public static function getLatestRelease(?string $subsystem = null): ?array
    {
        $releases = self::getReleases($subsystem);
        return $releases[0] ?? null;
    }

    /**
     * Return DB cache sync diagnostics for the Admin Manager UI.
     */
    public static function getSyncStatus(): array
    {
        $tableReady = self::hasPatchNotesTable();
        $mdContent = self::getRawContent();
        $mdHash = hash('sha256', $mdContent);

        if (!$tableReady) {
            return [
                'table_ready' => false,
                'db_count' => 0,
                'in_sync' => false,
                'last_synced_at' => null,
            ];
        }

        $dbCount = (int) DB::table('sys_patch_notes')->count();
        $first = DB::table('sys_patch_notes')->select('source_hash', 'updated_at')->first();
        $inSync = $first !== null && $first->source_hash !== null && hash_equals((string) $first->source_hash, $mdHash);

        return [
            'table_ready' => true,
            'db_count' => $dbCount,
            'in_sync' => $inSync,
            'last_synced_at' => $first?->updated_at ? (string) $first->updated_at : null,
        ];
    }

    /**
     * Per-user tracker: get the release_key last seen by a user.
     */
    public static function getUserLastSeenKey(?int $userId): ?string
    {
        if (!$userId) {
            return null;
        }

        $cacheKey = self::userSeenCacheKey($userId);

        if (!self::hasPatchNoteReadsTable()) {
            try {
                $cached = Cache::get($cacheKey);
                if (is_string($cached) && $cached !== '') {
                    return $cached;
                }
            } catch (\Throwable) {
            }

            $sessionVal = session('rms_patch_last_seen_key');
            return is_string($sessionVal) && $sessionVal !== '' ? $sessionVal : null;
        }

        $resolver = function () use ($userId) {
            $val = DB::table('sys_patch_note_reads')
                ->where('account_id', $userId)
                ->value('last_seen_release_key');

            return $val !== null ? (string) $val : null;
        };

        try {
            return Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, $resolver);
        } catch (\Throwable) {
            return $resolver();
        }
    }

    /**
     * Per-user tracker: return only releases the user has NOT yet seen.
     */
    public static function getUnseenReleases(?int $userId, ?string $subsystemFilter = null): array
    {
        $releases = self::getReleases($subsystemFilter);
        if (!$userId || empty($releases)) {
            return [];
        }

        $lastSeen = self::getUserLastSeenKey($userId);
        if ($lastSeen === null || $lastSeen === '') {
            return $releases;
        }

        $unseen = [];
        foreach ($releases as $rel) {
            if (($rel['release_key'] ?? '') === $lastSeen) {
                break;
            }
            $unseen[] = $rel;
        }

        return $unseen;
    }

    /**
     * Per-user tracker: count how many releases the user has NOT yet seen.
     */
    public static function getUnseenCount(?int $userId): int
    {
        if (!$userId) {
            return 0;
        }

        $releases = self::getAllReleases();
        if (empty($releases)) {
            return 0;
        }

        $lastSeen = self::getUserLastSeenKey($userId);
        if ($lastSeen === null || $lastSeen === '') {
            return count($releases);
        }

        $count = 0;
        foreach ($releases as $rel) {
            if (($rel['release_key'] ?? '') === $lastSeen) {
                return $count;
            }
            $count++;
        }

        return $count;
    }

    /**
     * Per-user tracker: whether the user has NOT yet seen the latest published release.
     */
    public static function hasUnseenRelease(?int $userId): bool
    {
        return self::getUnseenCount($userId) > 0;
    }

    /**
     * Whether the floating Patch Notes FAB should be visible in the bottom-right widget area.
     *
     * Rules:
     * - Visible whenever the user has unseen release(s) (badge shows unseen count).
     * - Remains visible for the rest of the current login session after the user views them.
     * - Once the user logs out and starts a new session with 0 unseen releases, the FAB disappears
     *   from the widget area (still accessible anytime in /profile/patch-notes) until a new release arrives.
     */
    public static function shouldShowWidgetFab(?int $userId): bool
    {
        if (!$userId) {
            return false;
        }

        if (self::getUnseenCount($userId) > 0) {
            session(['rms_patch_widget_session_active' => true]);
            return true;
        }

        return (bool) session('rms_patch_widget_session_active', false);
    }

    /**
     * Per-user tracker: mark the latest (or given) release as seen by the user.
     * Keeps the widget icon available for the remainder of the current session.
     */
    public static function markLatestSeen(?int $userId, ?string $releaseKey = null): bool
    {
        if (!$userId) {
            return false;
        }

        if ($releaseKey === null || trim($releaseKey) === '') {
            $latest = self::getLatestRelease();
            if (!$latest || empty($latest['release_key'])) {
                return false;
            }
            $releaseKey = $latest['release_key'];
        }

        try {
            if (self::hasPatchNoteReadsTable()) {
                $now = now();
                DB::table('sys_patch_note_reads')->updateOrInsert(
                    ['account_id' => $userId],
                    [
                        'last_seen_release_key' => $releaseKey,
                        'seen_at' => $now,
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );
            }

            session(['rms_patch_last_seen_key' => $releaseKey]);
            try {
                Cache::put(self::userSeenCacheKey($userId), $releaseKey, self::CACHE_TTL_SECONDS);
            } catch (\Throwable) {
            }
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Insert a new release entry into the markdown file, sync DB cache, and optionally sync subsystem version.
     */
    public static function createRelease(
        string $version,
        string $date,
        array $itemsByCategory,
        ?string $summary = null,
        string $subsystemCode = 'ALL',
        bool $syncDatabase = true
    ): bool {
        $content = self::getRawContent();
        $version = trim($version);
        if (!str_starts_with(strtolower($version), 'v')) {
            $version = 'v' . $version;
        }
        $date = trim($date) ?: now()->format('Y-m-d');
        $subsystemCode = strtoupper(trim($subsystemCode));

        $headerTag = ($subsystemCode !== 'ALL' && $subsystemCode !== '') ? "[{$subsystemCode} {$version}]" : "[{$version}]";
        $newBlock = "\n## {$headerTag} - {$date}\n";

        if (!empty($summary)) {
            $newBlock .= trim($summary) . "\n\n";
        }

        foreach ($itemsByCategory as $category => $items) {
            if (empty($items)) continue;
            $newBlock .= "### " . ucfirst($category) . "\n";
            foreach ($items as $it) {
                $it = trim($it);
                if ($it === '') continue;
                if (!str_starts_with($it, '- ')) {
                    $it = "- " . $it;
                }
                $newBlock .= $it . "\n";
            }
            $newBlock .= "\n";
        }

        $newBlock .= "---\n";

        if (preg_match('/^(#[^\n]+\n(?:[^\n#]+\n)*)/', $content, $matches)) {
            $header = $matches[1];
            $rest = substr($content, strlen($header));
            $finalContent = rtrim($header) . "\n\n" . trim($newBlock) . "\n\n" . ltrim($rest);
        } else {
            $finalContent = "# System Release Notes & Patch Updates\n\n" . trim($newBlock) . "\n\n" . $content;
        }

        $saved = self::saveRawContent($finalContent);

        if ($saved && $syncDatabase && $subsystemCode !== 'ALL') {
            self::syncSubsystemVersion($subsystemCode, $version);
        }

        return $saved;
    }

    /**
     * Synchronize each subsystem's latest release version from parsed README.md releases
     * into sys_subsystems (only updating rows whose stored version differs).
     */
    public static function syncAllSubsystemVersionsFromReleases(array $releases, ?string $sourceHash = null, bool $force = false): int
    {
        if (!$force && $sourceHash !== null) {
            try {
                $syncedHash = Cache::get(self::CACHE_SUBSYSTEMS_SYNCED_HASH_KEY);
                if (is_string($syncedHash) && hash_equals($syncedHash, $sourceHash)) {
                    return 0;
                }
            } catch (\Throwable) {
            }
        }

        $latestByCode = [];
        foreach ($releases as $rel) {
            $code = strtoupper(trim((string) ($rel['subsystem_code'] ?? '')));
            $cleanVer = ltrim(trim((string) ($rel['clean_version'] ?? ($rel['version'] ?? ''))), 'vV');
            if ($code === '' || $code === 'ALL' || $cleanVer === '' || isset($latestByCode[$code])) {
                continue;
            }
            $latestByCode[$code] = $cleanVer;
        }

        $synced = 0;
        foreach ($latestByCode as $code => $cleanVer) {
            if (self::syncSubsystemVersion($code, $cleanVer)) {
                $synced++;
            }
        }

        if ($sourceHash !== null) {
            try {
                Cache::put(self::CACHE_SUBSYSTEMS_SYNCED_HASH_KEY, $sourceHash, self::CACHE_TTL_SECONDS);
            } catch (\Throwable) {
            }
        }

        return $synced;
    }

    /**
     * Get the current display version for a subsystem (auto-syncing from README.md when modified).
     */
    public static function getSubsystemVersion(string $subsystemCode): string
    {
        $map = self::getSubsystemsMap();
        $key = strtolower(trim($subsystemCode));
        if (!isset($map[$key])) {
            return 'N/A';
        }

        $info = $map[$key];
        $cacheKey = $info['cache'];

        $path = self::getPatchFilePath();
        $currentMtime = is_file($path) ? (int) @filemtime($path) : 0;
        $cachedMtime = null;
        try {
            $cachedMtime = Cache::get(self::CACHE_MTIME_KEY);
        } catch (\Throwable) {
        }

        if ($cachedMtime === null || (int) $cachedMtime !== $currentMtime) {
            self::getAllReleases();
        }

        $resolver = function () use ($info) {
            try {
                $subsystemsTbl = Schema::hasTable('sys_subsystems') ? 'sys_subsystems' : 'subsystems';
                if (Schema::hasTable($subsystemsTbl)) {
                    $ver = DB::table($subsystemsTbl)
                        ->where('subsystem_name', $info['name'])
                        ->value('subsystem_version');
                    if ($ver !== null && trim((string) $ver) !== '') {
                        return ltrim(trim((string) $ver), 'vV');
                    }
                }
            } catch (\Throwable) {
            }

            $latest = self::getLatestRelease($info['code']);
            return $latest['clean_version'] ?? 'N/A';
        };

        if (empty($cacheKey)) {
            return $resolver();
        }

        try {
            return (string) Cache::remember($cacheKey, self::CACHE_TTL_SECONDS, $resolver);
        } catch (\Throwable) {
            return $resolver();
        }
    }

    /**
     * Synchronize a specific subsystem's version in the sys_subsystems table and bust its cache.
     */
    public static function syncSubsystemVersion(string $subsystemCode, string $version): bool
    {
        $map = self::getSubsystemsMap();
        $key = strtolower(trim($subsystemCode));
        if (!isset($map[$key]) || empty($map[$key]['cache'])) {
            return false;
        }

        $info = $map[$key];
        $cleanVer = ltrim(trim($version), 'vV');
        if ($cleanVer === '') {
            return false;
        }

        $subsystemsTbl = Schema::hasTable('sys_subsystems') ? 'sys_subsystems' : 'subsystems';
        $versionsLogTbl = Schema::hasTable('sys_subsystem_versions_log') ? 'sys_subsystem_versions_log' : 'subsystem_versions_log';

        try {
            if (!Schema::hasTable($subsystemsTbl)) {
                return false;
            }

            $subsystem = DB::table($subsystemsTbl)->where('subsystem_name', $info['name'])->first();
            if ($subsystem) {
                $currentVer = ltrim(trim((string) ($subsystem->subsystem_version ?? '')), 'vV');
                if ($currentVer !== $cleanVer) {
                    DB::table($subsystemsTbl)->where('subsystem_id', $subsystem->subsystem_id)->update([
                        'subsystem_version' => $cleanVer,
                        'update_at' => now(),
                    ]);

                    if (Schema::hasTable($versionsLogTbl)) {
                        DB::table($versionsLogTbl)->insert([
                            'subsystem_key' => $subsystem->subsystem_id,
                            'version_change' => $cleanVer,
                            'changes_on' => now(),
                        ]);
                    }
                }
            }

            try {
                Cache::forget($info['cache']);
            } catch (\Throwable) {
            }
            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Clear all subsystem version caches across all layouts.
     */
    public static function clearAllSubsystemVersionCaches(): void
    {
        Cache::forget('subsystem_ver_dts');
        Cache::forget('subsystem_ver_rdp');
        Cache::forget('subsystem_ver_dcs');
        Cache::forget('subsystem_ver_admin_console');
        Cache::forget('subsystem_ver_profile');
        Cache::forget('subsystem_ver_chatify');
    }

    /**
     * Clear cached release lists.
     */
    public static function clearReleaseCache(): void
    {
        Cache::forget(self::CACHE_RELEASES_KEY);
        Cache::forget(self::CACHE_MTIME_KEY);
        Cache::forget(self::CACHE_SUBSYSTEMS_SYNCED_HASH_KEY);
    }

    protected static function userSeenCacheKey(int $userId): string
    {
        return "patch_notes_user_seen_{$userId}";
    }

    protected static function hasPatchNotesTable(): bool
    {
        static $exists = null;
        if ($exists === null) {
            try {
                $exists = Schema::hasTable('sys_patch_notes');
            } catch (\Throwable) {
                $exists = false;
            }
        }
        return $exists;
    }

    protected static function hasPatchNoteReadsTable(): bool
    {
        static $exists = null;
        if ($exists === null) {
            try {
                $exists = Schema::hasTable('sys_patch_note_reads');
            } catch (\Throwable) {
                $exists = false;
            }
        }
        return $exists;
    }
}
