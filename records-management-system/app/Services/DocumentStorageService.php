<?php

namespace App\Services;

use App\Models\User;
use App\Support\DcsUploadGuard;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * DCS (and shared) document file storage — local private disk and/or Google Drive.
 *
 * Scan categories: DCS_CATEGORIES. Paths written by RegisterPersistHelper::storeDcsScanUpload.
 *
 * DEBUG MAP:
 *   Scan saved but not viewable       → store path + signed URL / view-document route
 *   Drive folder missing              → driveFolderIds / office folder create
 *   Checksum/size empty after upload  → lastScanMetaByPath populated in storeDcsScan*
 *   Legacy public/scans leftover      → artisan dcs:migrate-legacy-scans
 */
class DocumentStorageService
{
    /** @var array<string, string> */
    private static array $driveFolderIds = [];

    /**
     * SHA-256 / size / mime captured during the current request's storeDcsScan calls.
     *
     * @var array<string, array{file_checksum: string, file_checksum_algo: string, file_size: int, file_mime: string}>
     */
    private static array $lastScanMetaByPath = [];

    /**
     * Helper used for local uploads path.
     */
    public static function localUploadsPath(string $relativePath): string
    {
        return 'uploads/' . ltrim(str_replace(['\\'], '/', $relativePath), '/');
    }

    public const DCS_CATEGORIES = [
        'masterlist',
        'drf',
        'dcn',
        'distribution',
        'retrieval',
        'revisions',
        'syllabi',
        'generated_reports',
    ];

    /**
     * @var list<array{
     *     table: string,
     *     column: string,
     *     category: string,
     *     request_column?: string,
     *     join?: array{0: string, 1: string, 2: string, 3: string}
     * }>
     */
    public const DCS_SCAN_SOURCES = [
        ['table' => 'dcs_document_request_form', 'column' => 'scanned_drf', 'category' => 'drf'],
        ['table' => 'dcs_document_change_notice', 'column' => 'scanned_dcn', 'category' => 'dcn'],
        ['table' => 'dcs_masterlist_registration', 'column' => 'scanned_masterlist', 'category' => 'masterlist'],
        ['table' => 'dcs_document_distribution', 'column' => 'scanned_distribution', 'category' => 'distribution'],
        [
            'table' => 'dcs_doc_revision',
            'column' => 'scanned_copy',
            'category' => 'revisions',
            'request_column' => 'dcn.request_id',
            'join' => ['dcs_document_change_notice as dcn', 'src.dcn_id', '=', 'dcn.id'],
        ],
        [
            'table' => 'dcs_syllabi_drf',
            'column' => 'scanned_drf',
            'category' => 'syllabi',
            'request_column' => 'sy.request_id',
            'join' => ['dcs_syllabi as sy', 'src.syllabi_id', '=', 'sy.id'],
        ],
    ];

    public const DCC_ROOT = 'DCS';

    /** @var array<string, string> */
    public const DCC_DOCINFO_GROUPS = [
        'internal_docs' => 'INTERNAL',
        'internal_forms' => 'INTERNALFORMS',
        'external_docs' => 'EXTERNAL',
        'forms' => 'FORMS',
        'logbooks' => 'LOGBOOKS',
    ];

    /**
     * Helper used for dcc static folders.
     */
    public static function dccStaticFolders(): array
    {
        $folders = [
            'DCS',
            'DCS/DCC_ECOPY',
            'DCS/DCC_ECOPY/DCC_DRF_ECOPY',
            'DCS/DCC_ECOPY/DCC_DCN_ECOPY',
            'DCS/DCC_ECOPY/DCC_D&R_ECOPY',
            'DCS/DCC_ECOPY/DCC_DOCINFO_ECOPY',
            'DCS/DCC_MASTERLIST',
            'DCS/DCC_RANDOM_CHECKING',
            'DCS/DCC_RANDOM_CHECKING/INVENTORY_RANDOM_CHECKING',
            'DCS/DCC_RANDOM_CHECKING/RESULT_RANDOM_CHECKING',
            'DCS/DCC_GENERATED_REPORTS',
            'DCS/DCC_STAMPED_DOCUMENTS',
        ];

        $currentYear = now('Asia/Manila')->format('Y');
        foreach (self::DCC_DOCINFO_GROUPS as $prefix) {
            $folders[] = "DCS/DCC_ECOPY/DCC_DOCINFO_ECOPY/{$prefix}_DOCINFO_ECOPY";
            if (! in_array($prefix, ['FORMS', 'LOGBOOKS'], true)) {
                $folders[] = "DCS/DCC_ECOPY/DCC_DOCINFO_ECOPY/{$prefix}_DOCINFO_ECOPY/LATEST_{$prefix}_DOCINFO_ECOPY";
                $folders[] = "DCS/DCC_ECOPY/DCC_DOCINFO_ECOPY/{$prefix}_DOCINFO_ECOPY/SUPERSEDED_{$prefix}_DOCINFO_ECOPY";
                $folders[] = "DCS/DCC_ECOPY/DCC_DOCINFO_ECOPY/{$prefix}_DOCINFO_ECOPY/OBSOLETE_{$prefix}_DOCINFO_ECOPY";
            }
            $folders[] = "DCS/DCC_MASTERLIST/{$prefix}_MASTERLIST";
            $folders[] = "DCS/DCC_MASTERLIST/{$prefix}_MASTERLIST/{$currentYear}_{$prefix}_MASTERLIST";
        }

        return $folders;
    }

    /**
     * Parses or normalizes values used by normalize lifecycle.
     */
    public static function normalizeLifecycle(mixed $lifecycle, ?bool $latestAlias = null): string
    {
        $raw = strtolower(trim((string) $lifecycle));
        if (in_array($raw, ['latest', 'superseded', 'obsolete'], true)) {
            return $raw;
        }
        // Legacy misspelling still maps to obsolete.
        if ($raw === 'obselete' || $raw === 'archived') {
            return 'obsolete';
        }
        if ($latestAlias === null) {
            return 'latest';
        }

        return $latestAlias ? 'latest' : 'obsolete';
    }

    /**
     * Helper used for lifecycle from revision status.
     */
    public static function lifecycleFromRevisionStatus(?string $status): string
    {
        $status = strtolower(trim((string) $status));
        if ($status === '' || $status === 'latest') {
            return 'latest';
        }
        if ($status === 'superseded') {
            return 'superseded';
        }
        if (in_array($status, ['obsolete', 'obselete', 'archived'], true)) {
            return 'obsolete';
        }

        return 'latest';
    }

    /**
     * Helper used for docinfo lifecycle leaf token.
     */
    public static function docinfoLifecycleLeafToken(string $lifecycle, string $prefix): string
    {
        $lifecycle = self::normalizeLifecycle($lifecycle);
        $token = match ($lifecycle) {
            'superseded' => 'SUPERSEDED',
            'obsolete' => 'OBSOLETE',
            default => 'LATEST',
        };

        return "{$token}_{$prefix}_DOCINFO_ECOPY";
    }

    /**
     * Helper used for path matches lifecycle.
     */
    public static function pathMatchesLifecycle(?string $path, string $lifecycle): bool
    {
        $path = ltrim(str_replace(['\\'], '/', (string) $path), '/');
        $lifecycle = self::normalizeLifecycle($lifecycle);
        if ($path === '') {
            return false;
        }

        if (preg_match('#/(?:DCC_DRF_ECOPY|DCC_DCN_ECOPY|DCC_D&R_ECOPY)/\d{4}_[^/]+_ECOPY/#', $path)) {
            $inferred = self::inferFormScanLifecycleFromPath($path);

            return $inferred === $lifecycle;
        }

        return match ($lifecycle) {
            'superseded' => (bool) preg_match('#/SUPERSEDED_[^/]+_DOCINFO_ECOPY/#', $path),
            'obsolete' => (bool) preg_match('#/OBSOLETE_[^/]+_DOCINFO_ECOPY/#', $path),
            default => (bool) preg_match('#/LATEST_[^/]+_DOCINFO_ECOPY/#', $path)
                && ! preg_match('#/(?:SUPERSEDED|OBSOLETE|OBSELETE)_[^/]+_DOCINFO_ECOPY/#', $path),
        };
    }

    /**
     * Helper used for infer form scan lifecycle from path.
     */
    public static function inferFormScanLifecycleFromPath(?string $path): string
    {
        $path = ltrim(str_replace(['\\'], '/', (string) $path), '/');
        if (preg_match('#/\d{4}_[^/]+_ECOPY/SUPERSEDED/#i', $path)) {
            return 'superseded';
        }
        if (preg_match('#/\d{4}_[^/]+_ECOPY/(?:OBSOLETE|OBSELETE)/#i', $path)) {
            return 'obsolete';
        }

        return 'latest';
    }

    /**
     * Tells whether is legacy obsolete leaf — used for access and UI decisions.
     */
    public static function isLegacyObsoleteLeaf(?string $path): bool
    {
        return (bool) preg_match('#/OBSELETE_[^/]+_DOCINFO_ECOPY/#', ltrim(str_replace(['\\'], '/', (string) $path), '/'));
    }

    /**
     * Tells whether is dcc storage path — used for access and UI decisions.
     */
    public static function isDccStoragePath(?string $path): bool
    {
        $path = ltrim(str_replace(['\\'], '/', (string) $path), '/');

        return (bool) preg_match('#^DCS/DCC_#i', $path);
    }

    /**
     * Helper used for dcc group key from doc type id.
     */
    public static function dccGroupKeyFromDocTypeId(mixed $docTypeId): string
    {
        $id = (int) $docTypeId;
        if ($id < 1 || ! Schema::hasTable('dcs_doc_types')) {
            return '';
        }

        $type = DB::table('dcs_doc_types')->where('id', $id)->first();
        if (! $type) {
            return '';
        }
        if (! empty($type->parent_id)) {
            $type = DB::table('dcs_doc_types')->where('id', $type->parent_id)->first() ?: $type;
        }
        $name = mb_strtolower(trim((string) ($type->doc_type_name ?? '')));
        if ($name === '') {
            return '';
        }

        if (str_contains($name, 'internal form')) {
            return 'internal_forms';
        }
        if ($name === 'forms' || str_starts_with($name, 'form')) {
            return 'forms';
        }
        if (str_contains($name, 'logbook')) {
            return 'logbooks';
        }
        if (str_contains($name, 'external')) {
            return 'external_docs';
        }

        return 'internal_docs';
    }

    /**
     * Parses or normalizes values used by normalize dcc group key.
     */
    public static function normalizeDccGroupKey(?string $group): string
    {
        $group = strtolower(trim((string) $group));
        $aliases = [
            'internal' => 'internal_docs',
            'internal_docs' => 'internal_docs',
            'internal_forms' => 'internal_forms',
            'internalforms' => 'internal_forms',
            'external' => 'external_docs',
            'external_docs' => 'external_docs',
            'forms' => 'forms',
            'form' => 'forms',
            'logbooks' => 'logbooks',
            'logbook' => 'logbooks',
        ];

        return $aliases[$group] ?? (isset(self::DCC_DOCINFO_GROUPS[$group]) ? $group : '');
    }

    /**
     * Helper used for dcc folder label.
     */
    public static function dccFolderLabel(?string $name, string $fallback): string
    {
        $name = trim(preg_replace('/[\/\\\\]+/', ' ', (string) $name) ?? '');
        $name = trim(preg_replace('/\s+/u', ' ', $name) ?? '');

        return $name !== '' ? $name : $fallback;
    }

    /**
     * Helper used for dcc year from value.
     */
    public static function dccYearFromValue(mixed $value): string
    {
        $raw = trim((string) $value);
        if (preg_match('/\b(19\d{2}|20\d{2}|2100)\b/', $raw, $matches)) {
            $year = (int) $matches[1];
            if ($year >= 1900 && $year <= 2100) {
                return (string) $year;
            }
        }

        return now('Asia/Manila')->format('Y');
    }

    /**
     * Builds or formats data for build dcc relative path.
     * @param  array{
     */
    public static function buildDccRelativePath(string $category, string $filename, array $context = []): string
    {
        $filename = ltrim(str_replace(['\\', '/'], '', $filename), '.');
        if ($filename === '') {
            $filename = 'scan.pdf';
        }

        if (($context['kind'] ?? '') === 'stamped') {
            return 'DCS/DCC_STAMPED_DOCUMENTS/' . $filename;
        }

        $category = self::normalizeDcsCategory($category);
        $year = self::dccYearFromValue($context['year'] ?? $context['date'] ?? $filename);
        $lifecycle = array_key_exists('lifecycle', $context)
            ? self::normalizeLifecycle($context['lifecycle'])
            : self::normalizeLifecycle(null, array_key_exists('latest', $context) ? (bool) $context['latest'] : true);

        if (in_array($category, ['drf', 'syllabi'], true)) {
            return self::buildFormYearRelativePath('DRF', $year, $filename, $lifecycle);
        }
        if (in_array($category, ['dcn', 'revisions'], true)) {
            return self::buildFormYearRelativePath('DCN', $year, $filename, $lifecycle);
        }
        if (in_array($category, ['distribution', 'retrieval'], true)) {
            return self::buildFormYearRelativePath('D&R', $year, $filename, $lifecycle);
        }
        if ($category === 'generated_reports') {
            $masterlistGroup = self::normalizeDccGroupKey((string) ($context['masterlist_group'] ?? ''));
            if ($masterlistGroup !== '' && isset(self::DCC_DOCINFO_GROUPS[$masterlistGroup])) {
                return self::buildMasterlistYearRelativePath($masterlistGroup, $year, $filename);
            }

            return "DCS/DCC_GENERATED_REPORTS/{$filename}";
        }

        $group = self::normalizeDccGroupKey((string) ($context['group'] ?? ''));
        $prefix = self::DCC_DOCINFO_GROUPS[$group] ?? '';
        if ($prefix === '') {
            throw ValidationException::withMessages([
                'file' => 'The document type could not be resolved, so the scan was not filed. Choose Internal, External, Internal Forms, Forms, or Logbooks and try again.',
            ]);
        }
        $leaf = self::docinfoLifecycleLeafToken($lifecycle, $prefix);

        if (in_array($group, ['forms', 'logbooks'], true)) {
            $cluster = self::dccFolderLabel($context['cluster'] ?? null, 'UNASSIGNED CLUSTER');
            $office = self::dccFolderLabel($context['office_name'] ?? null, 'UNASSIGNED OFFICE');

            return "DCS/DCC_ECOPY/DCC_DOCINFO_ECOPY/{$prefix}_DOCINFO_ECOPY/{$cluster}/{$office}/{$leaf}/{$filename}";
        }

        return "DCS/DCC_ECOPY/DCC_DOCINFO_ECOPY/{$prefix}_DOCINFO_ECOPY/{$leaf}/{$filename}";
    }

    /**
     * DRF / DCN / D&R: new uploads stay in the year folder; superseded/obsolete nest under that year.
     */
    public static function buildFormYearRelativePath(string $formToken, string $year, string $filename, string $lifecycle = 'latest'): string
    {
        $formToken = strtoupper(trim($formToken));
        $root = match ($formToken) {
            'DRF' => 'DCS/DCC_ECOPY/DCC_DRF_ECOPY',
            'DCN' => 'DCS/DCC_ECOPY/DCC_DCN_ECOPY',
            'D&R' => 'DCS/DCC_ECOPY/DCC_D&R_ECOPY',
            default => 'DCS/DCC_ECOPY/DCC_DRF_ECOPY',
        };
        $yearFolder = "{$year}_{$formToken}_ECOPY";
        $lifecycle = self::normalizeLifecycle($lifecycle);
        if ($lifecycle === 'superseded') {
            return "{$root}/{$yearFolder}/SUPERSEDED/{$filename}";
        }
        if ($lifecycle === 'obsolete') {
            return "{$root}/{$yearFolder}/OBSOLETE/{$filename}";
        }

        return "{$root}/{$yearFolder}/{$filename}";
    }

    /**
     * Build a clean, consistent filename for archived Masterlist & DCS generated reports.
     * - Masterlist: {YYYY-MM-DD}_MASTERLIST_{INT|IF|EXT|F|LB}_{Title}.{ext}
     * - Other DCS reports: {YYYY-MM-DD}_RPT_{CATEGORY}_{Title}.{ext}
     */
    public static function buildGeneratedReportFilename(array $meta, string $format): string
    {
        $extension = strtolower($format) === 'csv' ? 'csv' : 'pdf';
        $rawDate = trim((string) ($meta['date_to'] ?? $meta['date_from'] ?? ''));
        $datePart = now('Asia/Manila')->format('Y-m-d');
        if ($rawDate !== '') {
            try {
                $datePart = \Carbon\Carbon::parse($rawDate)->format('Y-m-d');
            } catch (\Throwable) {
                $datePart = now('Asia/Manila')->format('Y-m-d');
            }
        }

        $category = strtolower(trim((string) ($meta['category'] ?? 'general')));
        $rawTitle = trim((string) ($meta['title'] ?? 'Report')) ?: 'Report';
        $titleWords = preg_replace('/[^\p{L}\p{N}\s&-]+/u', ' ', $rawTitle) ?? '';
        $titleWords = trim(preg_replace('/\s+/u', ' ', $titleWords) ?? '');
        $titleSegment = $titleWords !== ''
            ? str_replace(' ', '_', mb_convert_case($titleWords, MB_CASE_TITLE, 'UTF-8'))
            : 'Report';
        $titleSegment = self::sanitizeDcsScanBasename(mb_substr($titleSegment, 0, 120));

        if ($category === 'masterlist') {
            $mlGroup = self::normalizeDccGroupKey((string) ($meta['sub_category'] ?? ''));
            $typeCode = match ($mlGroup) {
                'internal_forms' => 'IF',
                'external_docs' => 'EXT',
                'forms' => 'F',
                'logbooks' => 'LB',
                default => 'INT',
            };

            return "{$datePart}_MASTERLIST_{$typeCode}_{$titleSegment}.{$extension}";
        }

        $catCode = match ($category) {
            'monitoring' => 'MONITORING',
            'opcr' => 'OPCR',
            'distribution_retrieval', 'distribution', 'retrieval' => 'D&R',
            'syllabi_tos', 'syllabi' => 'SYLLABI',
            default => strtoupper(preg_replace('/[^A-Za-z0-9]+/', '_', $category) ?: 'REPORT'),
        };

        return "{$datePart}_RPT_{$catCode}_{$titleSegment}.{$extension}";
    }

    /**
     * Masterlist exports by document type and year:
     * DCS/DCC_MASTERLIST/{PREFIX}_MASTERLIST/{YYYY}_{PREFIX}_MASTERLIST/{filename}
     */
    public static function buildMasterlistYearRelativePath(string $group, string $year, string $filename): string
    {
        $normalized = self::normalizeDccGroupKey($group);
        $prefix = self::DCC_DOCINFO_GROUPS[$normalized] ?? 'INTERNAL';
        $year = self::dccYearFromValue($year);
        $filename = ltrim(str_replace(['\\', '/'], '', $filename), '.');
        if ($filename === '') {
            $filename = 'masterlist.pdf';
        }

        return "DCS/DCC_MASTERLIST/{$prefix}_MASTERLIST/{$year}_{$prefix}_MASTERLIST/{$filename}";
    }

    /**
     * Helper used for infer dcc context from path.
     */
    public static function inferDccContextFromPath(?string $path): array
    {
        $defaults = [
            'group' => '',
            'latest' => true,
            'lifecycle' => 'latest',
            'cluster' => '',
            'office_name' => '',
        ];
        $path = ltrim(str_replace(['\\'], '/', (string) $path), '/');
        if ($path === '') {
            return $defaults;
        }

        foreach (self::DCC_DOCINFO_GROUPS as $group => $prefix) {
            if (! str_contains($path, "{$prefix}_DOCINFO_ECOPY")) {
                continue;
            }
            $defaults['group'] = $group;
            if (str_contains($path, "SUPERSEDED_{$prefix}_DOCINFO_ECOPY")) {
                $defaults['lifecycle'] = 'superseded';
                $defaults['latest'] = false;
            } elseif (
                str_contains($path, "OBSOLETE_{$prefix}_DOCINFO_ECOPY")
                || str_contains($path, "OBSELETE_{$prefix}_DOCINFO_ECOPY")
            ) {
                $defaults['lifecycle'] = 'obsolete';
                $defaults['latest'] = false;
            } else {
                $defaults['lifecycle'] = 'latest';
                $defaults['latest'] = true;
            }
            if (in_array($group, ['forms', 'logbooks'], true)
                && preg_match('#/DCC_DOCINFO_ECOPY/' . preg_quote($prefix, '#') . '_DOCINFO_ECOPY/([^/]+)/([^/]+)/#', $path, $m)
            ) {
                $defaults['cluster'] = $m[1];
                $defaults['office_name'] = $m[2];
            }
            break;
        }

        return $defaults;
    }

    /**
     * Helper used for ensure dcc skeleton.
     */
    public static function ensureDccSkeleton(): void
    {
        foreach (self::dccStaticFolders() as $folder) {
            self::ensureDcsDirectory($folder);
        }
    }

    /**
     * Create the local cache folder as the app user can write it.
     * A root-owned 0700 folder makes Flysystem report "Unable to create a directory".
     */
    private static function ensureLocalUploadDirectory(string $relativeDir): void
    {
        $relativeDir = trim(str_replace('\\', '/', $relativeDir), '/');
        if ($relativeDir === '' || str_contains($relativeDir, '..')) {
            return;
        }

        $full = storage_path('app/private/'.self::localUploadsPath($relativeDir));
        if (! is_dir($full) && ! @mkdir($full, 0777, true) && ! is_dir($full)) {
            logger()->warning("Local DCC directory notice ({$relativeDir}): unable to create {$full}");

            return;
        }

        $stop = storage_path('app/private/uploads');
        $cursor = $full;
        while (is_string($cursor) && str_starts_with($cursor, $stop)) {
            @chmod($cursor, 0777);
            if ($cursor === $stop) {
                break;
            }
            $parent = dirname($cursor);
            if ($parent === $cursor) {
                break;
            }
            $cursor = $parent;
        }
    }

    /**
     * Helper used for ensure dcs directory.
     */
    public static function ensureDcsDirectory(string $relativeDir): void
    {
        $relativeDir = trim(str_replace('\\', '/', $relativeDir), '/');
        if ($relativeDir === '' || str_contains($relativeDir, '..')) {
            return;
        }

        self::ensureLocalUploadDirectory($relativeDir);

        try {
            self::ensureGoogleDirectoryExact($relativeDir);
        } catch (\Throwable $e) {
            logger()->warning("Drive DCC directory notice ({$relativeDir}): " . $e->getMessage());
        }
    }

    /**
     * Reuse a Drive folder whose name matches the path segment exactly, including "&".
     * Uses a process-safe file lock (flock) + Drive API lookup so concurrent uploads
     * never create duplicate folders (e.g. multiple DCC_ECOPY or DCC_RANDOM_CHECKING).
     */
    private static function ensureGoogleDirectoryExact(string $relativeDir): ?string
    {
        $relativeDir = trim(str_replace('\\', '/', $relativeDir), '/');
        if ($relativeDir === '' || $relativeDir === '.') {
            return null;
        }

        $adapter = self::googleDriveAdapter();
        if ($adapter === null) {
            return null;
        }

        $rootProp = new \ReflectionProperty($adapter, 'root');
        $rootProp->setAccessible(true);
        $parentId = trim((string) $rootProp->getValue($adapter));
        if ($parentId === '') {
            return null;
        }

        $service = $adapter->getService();
        $built = '';

        $lockDir = storage_path('framework/cache');
        if (! is_dir($lockDir)) {
            @mkdir($lockDir, 0775, true);
        }
        $lockHandle = @fopen($lockDir . '/dcs-drive-folder.lock', 'c+');
        $locked = $lockHandle ? @flock($lockHandle, LOCK_EX) : false;

        try {
            foreach (explode('/', $relativeDir) as $segment) {
                if ($segment === '') {
                    continue;
                }
                $built = $built === '' ? $segment : $built.'/'.$segment;
                $known = self::$driveFolderIds[$built] ?? Cache::get('dcs-drive-folder:'.sha1($built));
                if (is_string($known) && $known !== '') {
                    self::$driveFolderIds[$built] = $known;
                    $parentId = $known;

                    continue;
                }

                $folderId = self::findDriveChildFolderId($service, $parentId, $segment);
                if ($folderId === null) {
                    $file = new \Google\Service\Drive\DriveFile();
                    $file->setName($segment);
                    $file->setParents([$parentId]);
                    $file->setMimeType('application/vnd.google-apps.folder');
                    $created = $service->files->create($file, [
                        'fields' => 'id',
                        'supportsAllDrives' => true,
                    ]);
                    $folderId = $created->getId();
                }
                if (! is_string($folderId) || $folderId === '') {
                    throw new \RuntimeException('Drive did not return a folder id for '.$built);
                }
                self::$driveFolderIds[$built] = $folderId;
                Cache::put('dcs-drive-folder:'.sha1($built), $folderId, now()->addHours(12));
                $parentId = $folderId;
            }
        } finally {
            if ($locked && $lockHandle) {
                @flock($lockHandle, LOCK_UN);
            }
            if ($lockHandle) {
                @fclose($lockHandle);
            }
        }

        return $parentId;
    }

    /**
     * Upload a DCS file directly into its exact Google Drive folder ID, bypassing
     * Flysystem's internal makeDirectory() so duplicate folders are never created.
     */
    private static function uploadToGoogleDriveExact(string $relativePath, string $fileContent, ?string $mimeType = null): void
    {
        $relativePath = ltrim(str_replace('\\', '/', $relativePath), '/');
        if ($relativePath === '' || str_contains($relativePath, '..')) {
            return;
        }

        $adapter = self::googleDriveAdapter();
        if ($adapter === null) {
            Storage::disk('google')->put($relativePath, $fileContent);

            return;
        }

        $dir = trim(str_replace('\\', '/', dirname($relativePath)), '/');
        $filename = basename($relativePath);
        $folderId = ($dir !== '' && $dir !== '.') ? self::ensureGoogleDirectoryExact($dir) : null;
        if (! is_string($folderId) || $folderId === '') {
            $rootProp = new \ReflectionProperty($adapter, 'root');
            $rootProp->setAccessible(true);
            $folderId = trim((string) $rootProp->getValue($adapter));
        }
        if ($folderId === '') {
            Storage::disk('google')->put($relativePath, $fileContent);

            return;
        }

        $service = $adapter->getService();
        $mimeType = $mimeType ?: self::dcsFileMimeType($relativePath);

        // Reuse existing file with the same name in this folder instead of creating duplicates.
        $existingFileId = null;
        try {
            $escapedParent = str_replace("'", "\\'", $folderId);
            $escapedName = str_replace("'", "\\'", $filename);
            $list = $service->files->listFiles([
                'q' => "'{$escapedParent}' in parents and name = '{$escapedName}' and mimeType != 'application/vnd.google-apps.folder' and trashed = false",
                'fields' => 'files(id)',
                'pageSize' => 1,
                'supportsAllDrives' => true,
                'includeItemsFromAllDrives' => true,
            ]);
            foreach ($list->getFiles() ?? [] as $found) {
                $existingFileId = $found->getId();
                break;
            }
        } catch (\Throwable) {
            $existingFileId = null;
        }

        if (is_string($existingFileId) && $existingFileId !== '') {
            $meta = new \Google\Service\Drive\DriveFile();
            $service->files->update($existingFileId, $meta, [
                'data' => $fileContent,
                'mimeType' => $mimeType,
                'uploadType' => 'multipart',
                'supportsAllDrives' => true,
            ]);

            return;
        }

        $driveFile = new \Google\Service\Drive\DriveFile();
        $driveFile->setName($filename);
        $driveFile->setParents([$folderId]);
        $service->files->create($driveFile, [
            'data' => $fileContent,
            'mimeType' => $mimeType,
            'uploadType' => 'multipart',
            'fields' => 'id',
            'supportsAllDrives' => true,
        ]);
    }

    /**
     * Helper used for google drive adapter.
     */
    private static function googleDriveAdapter(): ?\Masbug\Flysystem\GoogleDriveAdapter
    {
        try {
            $adapter = Storage::disk('google')->getAdapter();
        } catch (\Throwable $e) {
            return null;
        }

        return $adapter instanceof \Masbug\Flysystem\GoogleDriveAdapter ? $adapter : null;
    }

    /**
     * Loads or finds data for find drive child folder id.
     */
    private static function findDriveChildFolderId(object $service, string $parentId, string $name): ?string
    {
        $escapedParent = str_replace("'", "\\'", $parentId);
        $pageToken = null;
        do {
            $params = [
                'q' => "'{$escapedParent}' in parents and mimeType = 'application/vnd.google-apps.folder' and trashed = false",
                'fields' => 'nextPageToken, files(id, name)',
                'orderBy' => 'createdTime asc',
                'pageSize' => 200,
                'supportsAllDrives' => true,
                'includeItemsFromAllDrives' => true,
            ];
            if (is_string($pageToken) && $pageToken !== '') {
                $params['pageToken'] = $pageToken;
            }
            $list = $service->files->listFiles($params);
            foreach ($list->getFiles() as $file) {
                if ((string) $file->getName() === $name) {
                    $id = $file->getId();

                    return is_string($id) && $id !== '' ? $id : null;
                }
            }
            $pageToken = $list->getNextPageToken();
        } while (is_string($pageToken) && $pageToken !== '');

        return null;
    }

    /**
     * Helper used for ensure random check inventory folders.
     */
    public static function ensureRandomCheckInventoryFolders(?string $cluster, ?string $officeName): void
    {
        $cluster = self::dccFolderLabel($cluster, 'UNASSIGNED CLUSTER');
        $officeName = self::dccFolderLabel($officeName, 'UNASSIGNED OFFICE');
        self::ensureDcsDirectory("DCS/DCC_RANDOM_CHECKING/INVENTORY_RANDOM_CHECKING/{$cluster}/{$officeName}");
    }

    /**
     * Helper used for ensure random check result year.
     */
    public static function ensureRandomCheckResultYear(mixed $year): void
    {
        $year = self::dccYearFromValue($year);
        self::ensureDcsDirectory("DCS/DCC_RANDOM_CHECKING/RESULT_RANDOM_CHECKING/{$year}_RESULT_RANDOM_CHECKING");
    }

    /**
     * Helper used for move dcs file.
     */
    public static function moveDcsFile(string $from, string $to): string
    {
        $from = ltrim(str_replace(['\\'], '/', $from), '/');
        $to = ltrim(str_replace(['\\'], '/', $to), '/');
        if ($from === '' || $to === '' || $from === $to || str_contains($from, '..') || str_contains($to, '..')) {
            return $from;
        }

        self::ensureDcsDirectory(trim(dirname($to), '.'));

        $moved = false;
        try {
            $localFrom = self::localUploadsPath($from);
            $localTo = self::localUploadsPath($to);
            if (Storage::disk('local')->exists($localFrom)) {
                Storage::disk('local')->move($localFrom, $localTo);
                $moved = true;
            }
        } catch (\Throwable $e) {
            logger()->error("Local DCS move failed {$from} → {$to}: " . $e->getMessage());
        }

        try {
            if (self::googleExistsSafe($from)) {
                $content = Storage::disk('google')->get($from);
                if ($content !== null && $content !== '') {
                    self::uploadToGoogleDriveExact($to, $content, self::dcsFileMimeType($to));
                    Storage::disk('google')->delete($from);
                    $moved = true;
                }
            }
        } catch (\Throwable $e) {
            logger()->error("Google Drive DCS move failed {$from} → {$to}: " . $e->getMessage());
        }

        return $moved ? $to : $from;
    }

    /**
     * Helper used for relocate docinfo to lifecycle.
     * @param  array<string, mixed>  $context
     */
    public static function relocateDocinfoToLifecycle(?string $relativePath, string $lifecycle, array $context = []): ?string
    {
        if (! is_string($relativePath) || trim($relativePath) === '') {
            return $relativePath;
        }

        $relativePath = ltrim(str_replace(['\\'], '/', $relativePath), '/');
        $lifecycle = self::normalizeLifecycle($lifecycle);
        if (
            $lifecycle === 'obsolete'
            && self::pathMatchesLifecycle($relativePath, 'obsolete')
            && ! self::isLegacyObsoleteLeaf($relativePath)
        ) {
            return $relativePath;
        }
        if ($lifecycle !== 'obsolete' && self::pathMatchesLifecycle($relativePath, $lifecycle)) {
            return $relativePath;
        }

        $inferred = self::inferDccContextFromPath($relativePath);
        $context = array_merge($inferred, $context, [
            'lifecycle' => $lifecycle,
            'latest' => $lifecycle === 'latest',
        ]);
        $newPath = self::buildDccRelativePath('masterlist', basename($relativePath), $context);
        if ($newPath === $relativePath) {
            return $relativePath;
        }

        $moved = self::moveDcsFile($relativePath, $newPath);
        if ($moved !== $relativePath) {
            self::rememberDocumentDataPath($relativePath, $moved);
        }

        return $moved;
    }

    /**
     * Helper used for relocate docinfo to obsolete.
     * @param  array<string, mixed>  $context
     */
    public static function relocateDocinfoToObsolete(?string $relativePath, array $context = []): ?string
    {
        return self::relocateDocinfoToLifecycle($relativePath, 'obsolete', $context);
    }

    /**
     * Move DOCINFO (+ linked DRF/D&R/DCN) so Drive leaf matches DB revision_status.
     */
    public static function ensureCorrectLifecyclePlacement(int $masterlistId): ?string
    {
        if ($masterlistId < 1 || ! Schema::hasTable('dcs_masterlist_registration')) {
            return null;
        }

        $ml = DB::table('dcs_masterlist_registration')->where('id', $masterlistId)->first();
        if (! $ml) {
            return null;
        }

        $lifecycle = self::lifecycleFromRevisionStatus($ml->revision_status ?? null);
        $path = ltrim(str_replace(['\\'], '/', (string) ($ml->scanned_masterlist ?? '')), '/');
        $finalPath = $path !== '' ? $path : null;

        if ($path !== '') {
            $group = self::dccGroupKeyFromDocTypeId($ml->doc_type_id ?? null);
            if ($group === '' && ! empty($ml->request_id) && Schema::hasTable('dcs_document_requests')) {
                $typeId = DB::table('dcs_document_requests')->where('id', $ml->request_id)->value('doc_type_id');
                $group = self::dccGroupKeyFromDocTypeId($typeId);
            }
            if ($group === '') {
                logger()->warning('Skipped lifecycle harden for masterlist '.$masterlistId.' because its document type could not be resolved.');
            } else {
                $source = self::sourceClusterOfficeForMasterlist($masterlistId);
                $context = [
                    'group' => $group,
                    'lifecycle' => $lifecycle,
                    'latest' => $lifecycle === 'latest',
                    'date' => $ml->effectivity_date ?? null,
                    'cluster' => $source['cluster'],
                    'office_name' => $source['office_name'],
                ];
                $expectedPrefix = self::DCC_DOCINFO_GROUPS[$group] ?? '';
                $wrongGroupFolder = $expectedPrefix !== '' && ! str_contains($path, "/{$expectedPrefix}_DOCINFO_ECOPY/");
                $needsMove = ! self::pathMatchesLifecycle($path, $lifecycle)
                    || $wrongGroupFolder
                    || ($lifecycle === 'obsolete' && self::isLegacyObsoleteLeaf($path));
                if ($needsMove) {
                    $moved = self::relocateDocinfoToLifecycle($path, $lifecycle, $context);
                    if (is_string($moved) && $moved !== '' && $moved !== $path) {
                        $payload = ['scanned_masterlist' => $moved];
                        if (Schema::hasColumn('dcs_masterlist_registration', 'updated_at')) {
                            $payload['updated_at'] = now();
                        }
                        DB::table('dcs_masterlist_registration')->where('id', $masterlistId)->update($payload);
                        $finalPath = $moved;
                    }
                }
            }
        }

        $requestId = (int) ($ml->request_id ?? 0);
        if ($requestId > 0) {
            self::moveLinkedFormScansForRequest($requestId, $lifecycle);
        }

        return $finalPath;
    }

    /**
     * Move DRF / DCN / D&R scans for a request into year/SUPERSEDED or year/OBSOLETE (latest → bare year).
     *
     * DEBUG: missing/wrong scan file path → check upload/naming here.
     */
    public static function moveLinkedFormScansForRequest(int $requestId, string $lifecycle): void
    {
        if ($requestId < 1) {
            return;
        }
        $lifecycle = self::normalizeLifecycle($lifecycle);

        $sources = [
            ['table' => 'dcs_document_request_form', 'column' => 'scanned_drf', 'category' => 'drf', 'token' => 'DRF'],
            ['table' => 'dcs_document_change_notice', 'column' => 'scanned_dcn', 'category' => 'dcn', 'token' => 'DCN'],
            ['table' => 'dcs_document_distribution', 'column' => 'scanned_distribution', 'category' => 'distribution', 'token' => 'D&R'],
        ];

        foreach ($sources as $source) {
            if (! Schema::hasTable($source['table']) || ! Schema::hasColumn($source['table'], $source['column'])) {
                continue;
            }
            $rows = DB::table($source['table'])
                ->where('request_id', $requestId)
                ->whereNotNull($source['column'])
                ->where($source['column'], '!=', '')
                ->get(['id', $source['column']]);
            foreach ($rows as $row) {
                $path = ltrim(str_replace(['\\'], '/', (string) data_get($row, $source['column'])), '/');
                if ($path === '') {
                    continue;
                }
                if (self::inferFormScanLifecycleFromPath($path) === $lifecycle
                    && ! ($lifecycle === 'obsolete' && preg_match('#/\d{4}_[^/]+_ECOPY/OBSELETE/#i', $path))
                ) {
                    continue;
                }
                $year = self::dccYearFromValue($path);
                if (preg_match('#/(\d{4})_[^/]+_ECOPY/#', $path, $m)) {
                    $year = $m[1];
                }
                $newPath = self::buildFormYearRelativePath($source['token'], $year, basename($path), $lifecycle);
                if ($newPath === $path) {
                    continue;
                }
                $moved = self::moveDcsFile($path, $newPath);
                if ($moved === $path) {
                    continue;
                }
                self::rememberDocumentDataPath($path, $moved);
                $payload = [$source['column'] => $moved];
                if (Schema::hasColumn($source['table'], 'updated_at')) {
                    $payload['updated_at'] = now();
                }
                DB::table($source['table'])->where('id', $row->id)->update($payload);
            }
        }
    }

    /**
     * Helper used for move obsolete docinfo files for family.
     * @param  list<string>  $familyNos
     * @param  list<int>  $requestIds
     */
    public static function moveObsoleteDocinfoFilesForFamily(array $familyNos, array $requestIds, int $tipId): void
    {
        if ($familyNos === [] || $requestIds === [] || ! Schema::hasTable('dcs_masterlist_registration')) {
            return;
        }

        $rows = DB::table('dcs_masterlist_registration')
            ->whereIn('doc_no', $familyNos)
            ->whereIn('request_id', $requestIds)
            ->get(['id']);

        foreach ($rows as $row) {
            // Tip ($tipId) → LATEST; priors → OBSOLETE/SUPERSEDED per DB revision_status (+ linked forms).
            self::ensureCorrectLifecyclePlacement((int) $row->id);
        }
    }

    /**
     * Helper used for source cluster office for masterlist.
     */
    public static function sourceClusterOfficeForMasterlist(int $masterlistId): array
    {
        $empty = ['cluster' => '', 'office_name' => ''];
        if ($masterlistId < 1 || ! Schema::hasTable('dcs_masterlist_source_offices')) {
            return $empty;
        }

        $officeTbl = Schema::hasTable('sys_office') ? 'sys_office' : 'office';
        $clusterTbl = Schema::hasTable('sys_cluster') ? 'sys_cluster' : (Schema::hasTable('cluster') ? 'cluster' : null);

        $query = DB::table('dcs_masterlist_source_offices as so')
            ->join($officeTbl . ' as o', 'o.id', '=', 'so.office_id')
            ->where('so.masterlist_id', $masterlistId)
            ->select('o.office_name', 'o.cluster');

        $row = $query->orderBy('so.id')->first();
        if (! $row) {
            return $empty;
        }

        return [
            'cluster' => self::resolveClusterLabel($row->cluster ?? null),
            'office_name' => trim((string) ($row->office_name ?? '')),
        ];
    }

    /**
     * Resolves an office's cluster code, id, or name into its display cluster name.
     */
    private static function resolveClusterLabel(mixed $clusterRef): string
    {
        $ref = trim((string) ($clusterRef ?? ''));
        if ($ref === '') {
            return '';
        }

        $clusterTbl = Schema::hasTable('sys_cluster') ? 'sys_cluster' : (Schema::hasTable('cluster') ? 'cluster' : null);
        if ($clusterTbl) {
            $lower = mb_strtolower($ref);
            $resolved = (string) (DB::table($clusterTbl)
                ->where(function ($q) use ($ref, $lower) {
                    $q->whereRaw('LOWER(TRIM(cluster_code)) = ?', [$lower])
                        ->orWhereRaw('LOWER(TRIM(cluster_name)) = ?', [$lower]);
                    if (ctype_digit($ref)) {
                        $q->orWhere('id', (int) $ref);
                    }
                })
                ->value('cluster_name') ?? '');
            if (trim($resolved) !== '') {
                return trim($resolved);
            }
        }

        return ctype_digit($ref) ? '' : $ref;
    }

    /**
     * Move a saved masterlist scan into the folder for its current source unit.
     * Logbooks and Forms use {cluster}/{office}. An empty source stays under Unassigned.
     *
     * DEBUG: missing/wrong scan file path → check upload/naming here.
     */
    public static function relocateMasterlistScanToSource(int $masterlistId): ?string
    {
        if ($masterlistId < 1 || ! Schema::hasTable('dcs_masterlist_registration')) {
            return null;
        }

        $ml = DB::table('dcs_masterlist_registration')->where('id', $masterlistId)->first();
        if (! $ml || empty($ml->scanned_masterlist)) {
            return null;
        }

        $path = ltrim(str_replace(['\\'], '/', (string) $ml->scanned_masterlist), '/');
        $group = self::dccGroupKeyFromDocTypeId($ml->doc_type_id ?? null);
        if ($group === '' && ! empty($ml->request_id) && Schema::hasTable('dcs_document_requests')) {
            $typeId = DB::table('dcs_document_requests')->where('id', $ml->request_id)->value('doc_type_id');
            $group = self::dccGroupKeyFromDocTypeId($typeId);
        }
        if ($group === '') {
            return $path;
        }

        $source = self::sourceClusterOfficeForMasterlist($masterlistId);
        $lifecycle = self::lifecycleFromRevisionStatus($ml->revision_status ?? null);
        $newPath = self::buildDccRelativePath('masterlist', basename($path), [
            'group' => $group,
            'lifecycle' => $lifecycle,
            'latest' => $lifecycle === 'latest',
            'date' => $ml->effectivity_date ?? null,
            'cluster' => $source['cluster'],
            'office_name' => $source['office_name'],
        ]);
        if ($newPath === $path) {
            // Still harden linked forms if needed.
            self::ensureCorrectLifecyclePlacement($masterlistId);

            return $path;
        }

        $moved = self::moveDcsFile($path, $newPath);
        if ($moved === $path) {
            return $path;
        }

        self::rememberDocumentDataPath($path, $moved);

        $payload = ['scanned_masterlist' => $moved];
        if (Schema::hasColumn('dcs_masterlist_registration', 'updated_at')) {
            $payload['updated_at'] = now();
        }
        DB::table('dcs_masterlist_registration')->where('id', $masterlistId)->update($payload);

        // Re-run harden so linked DRF/D&R/DCN follow the same lifecycle.
        self::ensureCorrectLifecyclePlacement($masterlistId);

        return $moved;
    }

    /**
     * Helper used for source cluster office for office id.
     */
    public static function sourceClusterOfficeForOfficeId(int $officeId): array
    {
        $empty = ['cluster' => '', 'office_name' => ''];
        if ($officeId < 1) {
            return $empty;
        }

        $officeTbl = Schema::hasTable('sys_office') ? 'sys_office' : 'office';
        $row = DB::table($officeTbl)->where('id', $officeId)->first();
        if (! $row) {
            return $empty;
        }

        return [
            'cluster' => self::resolveClusterLabel($row->cluster ?? null),
            'office_name' => trim((string) ($row->office_name ?? '')),
        ];
    }

    /**
     * Store an uploaded file organized by Office and Subsystem (DTS or RDP).
     *
     * DEBUG: save failures / wrong DB rows → step through this write path.
     * @param UploadedFile|string|resource $file
     * @param string $subsystem 'DTS' or 'RDP'
     * @param User|null $user
     * @param string|null $customDocumentId
     * @param string|null $originalFilename
     * @return array Contains document_id, document_name, document_path, file_size, user_office
     */
    public static function storeUpload(
        $file,
        string $subsystem = 'DTS',
        ?User $user = null,
        ?string $customDocumentId = null,
        ?string $originalFilename = null
    ): array {
        $subsystem = strtoupper(trim($subsystem));
        if (!in_array($subsystem, ['DTS', 'RDP', 'DCS'])) {
            $subsystem = 'DTS';
        }

        // 1. Resolve Uploader & Office
        $user = $user ?: auth()->user();
        $officeCode = self::resolveOfficeCode($user);
        $officeFolderName = Str::slug($officeCode, '_');
        if (empty($officeFolderName)) {
            $officeFolderName = 'GENERAL';
        }
        $officeFolderName = strtoupper($officeFolderName);

        // 2. Prepare File Metadata & Content
        if ($file instanceof UploadedFile) {
            $originalName = $originalFilename ?: $file->getClientOriginalName();
            $mimeType = $file->getClientMimeType() ?: $file->getMimeType();
            $fileContent = file_get_contents($file->getRealPath());
            $fileSize = $file->getSize() ?: strlen($fileContent);
            $extension = $file->getClientOriginalExtension() ?: 'pdf';
        } else {
            $fileContent = is_resource($file) ? stream_get_contents($file) : (string) $file;
            $originalName = $originalFilename ?: 'document_' . time() . '.pdf';
            $fileSize = strlen($fileContent);
            $extension = pathinfo($originalName, PATHINFO_EXTENSION) ?: 'pdf';
            $mimeType = 'application/' . $extension;
        }

        // Security Check 1: Block dangerous extensions and double-extensions (e.g. finaltest.php.pdf)
        $dangerousExtensions = [
            'php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'phps',
            'exe', 'bat', 'cmd', 'sh', 'bash', 'bin', 'pl', 'py', 'cgi',
            'jar', 'vbs', 'scr', 'msi', 'com', 'gadget', 'ps1', 'jsp', 'asp', 'aspx'
        ];

        $nameParts = explode('.', strtolower($originalName));
        if (count($nameParts) > 1) {
            foreach ($nameParts as $part) {
                if (in_array(trim($part), $dangerousExtensions, true)) {
                    throw new \InvalidArgumentException('Uploaded file contains prohibited executable extensions or double extension.');
                }
            }
        }

        // Security Check 2: Block embedded PHP execution tags
        if (stripos($fileContent, '<?php') !== false || stripos($fileContent, '<?=') !== false) {
            throw new \InvalidArgumentException('Uploaded file contains server-side executable code tags.');
        }

        // Security Check 3: For PDF files, verify PDF magic header
        $extLower = strtolower($extension);
        if ($extLower === 'pdf') {
            $headerSnippet = substr($fileContent, 0, 1024);
            if (!str_contains($headerSnippet, '%PDF-')) {
                throw new \InvalidArgumentException('Uploaded file does not have a valid PDF header.');
            }
        }

        $documentId = $customDocumentId ?: 'DOC-' . strtoupper(Str::random(10));
        $safeBaseName = Str::slug(pathinfo($originalName, PATHINFO_FILENAME), '_');
        $storedFileName = "{$documentId}_{$safeBaseName}.{$extension}";
        $subsystemFolder = strtolower($subsystem);
        $relativePath = "{$subsystemFolder}/{$officeFolderName}/{$storedFileName}";

        // 3. Optimize Folder Creation using folder_data Database Caching
        self::ensureDriveFolderStructure($officeFolderName, $subsystem, $fileSize);

        // 4. Save Local Copy (for fast preview & optimized serving)
        Storage::disk('local')->put(self::localUploadsPath($relativePath), $fileContent);

        // 5. Upload to Google Drive Cloud Storage
        try {
            Storage::disk('google')->put($relativePath, $fileContent);
        } catch (\Throwable $e) {
            logger()->error("Google Drive upload failed for {$relativePath}: " . $e->getMessage());
        }

        // 6. Insert / Update sys_document_data Record
        // Ensure document_name is unique if another record already has it
        $nameConflict = DB::table('sys_document_data')
            ->where('document_name', $originalName)
            ->where('document_id', '!=', $documentId)
            ->first();

        if ($nameConflict) {
            $ext = pathinfo($originalName, PATHINFO_EXTENSION);
            $base = pathinfo($originalName, PATHINFO_FILENAME);
            $originalName = "{$base}_" . strtoupper(Str::random(4)) . ($ext ? ".{$ext}" : "");
        }

        $existingDoc = DB::table('sys_document_data')->where('document_id', $documentId)->first();

        if ($existingDoc) {
            DB::table('sys_document_data')->where('document_id', $documentId)->update([
                'document_name' => $originalName,
                'document_path' => $relativePath,
                'uploaded_by'   => $user?->id ?: $existingDoc->uploaded_by,
                'user_office'   => $officeCode ?: $existingDoc->user_office,
                'file_size'     => (string) $fileSize,
                'file_type'     => $mimeType,
                'is_active'     => true,
                'date_modified' => now(),
                'date_deleted'  => now(),
            ]);
        } else {
            DB::table('sys_document_data')->insert([
                'document_id'   => $documentId,
                'document_name' => $originalName,
                'document_path' => $relativePath,
                'uploaded_by'   => $user?->id,
                'user_office'   => $officeCode,
                'file_size'     => (string) $fileSize,
                'file_type'     => $mimeType,
                'is_active'     => true,
                'date_added'    => now(),
                'date_modified' => now(),
                'date_deleted'  => now(),
            ]);
        }

        return [
            'document_id'   => $documentId,
            'document_name' => $originalName,
            'document_path' => $relativePath,
            'local_path'    => self::localUploadsPath($relativePath),
            'user_office'   => $officeCode,
            'file_size'     => $fileSize,
            'file_type'     => $mimeType,
        ];
    }

    /**
     * Delete/Purge a document from Google Drive, Local Storage cache, and sys_document_data database.
     * @param string|null $relativePath Relative storage path e.g. "DEV/DTS/DOC-1234_filename.pdf"
     */
    public static function deleteDocument(?string $relativePath): void
    {
        if (empty($relativePath)) {
            return;
        }

        try {
            // 1. Delete from Google Drive Cloud Storage
            if (Storage::disk('google')->exists($relativePath)) {
                Storage::disk('google')->delete($relativePath);
            }
        } catch (\Throwable $e) {
            logger()->error("Google Drive delete failed for {$relativePath}: " . $e->getMessage());
        }

        try {
            // 2. Delete from Local Storage Cache
            $localPath = self::localUploadsPath($relativePath);
            if (Storage::disk('local')->exists($localPath)) {
                Storage::disk('local')->delete($localPath);
            }
        } catch (\Throwable $e) {
            logger()->error("Local storage delete failed for {$relativePath}: " . $e->getMessage());
        }

        try {
            // 3. Delete / Purge record from sys_document_data database table
            DB::table('sys_document_data')->where('document_path', $relativePath)->delete();
        } catch (\Throwable $e) {
            logger()->error("Database delete failed for sys_document_data ({$relativePath}): " . $e->getMessage());
        }
    }

    /**
     * Ensure folder structure exists on Google Drive using sys_folder_data database cache.
     */
    protected static function ensureDriveFolderStructure(string $officeName, string $subsystem, int $fileSize): void
    {
        $subsystem = strtoupper($subsystem);
        $subsystemFolder = strtolower($subsystem);
        $isDts = ($subsystem === 'DTS');
        $isRdp = ($subsystem === 'RDP');
        $isDcs = ($subsystem === 'DCS');

        try {
            $folderRecord = DB::table('sys_folder_data')->where('office_name', $officeName)->first();

            if (!$folderRecord) {
                // First time uploading for this office: Create Subsystem & Office folders on Drive
                try {
                    Storage::disk('google')->makeDirectory($subsystemFolder);
                    Storage::disk('google')->makeDirectory("{$subsystemFolder}/{$officeName}");
                } catch (\Throwable $e) {
                    logger()->warning("Drive directory creation notice ({$subsystemFolder}/{$officeName}): " . $e->getMessage());
                }

                DB::table('sys_folder_data')->insert([
                    'office_name'       => $officeName,
                    'total_folder_size' => $fileSize,
                    'is_dts_available'  => $isDts,
                    'current_dts_size'  => $isDts ? $fileSize : 0,
                    'is_rdp_available'  => $isRdp,
                    'current_rdp_size'  => $isRdp ? $fileSize : 0,
                    'is_active'         => true,
                    'created_at'        => now(),
                    'updated_at'        => now(),
                ]);

                if ($isDcs && Schema::hasColumn('sys_folder_data', 'is_dcs_available')) {
                    DB::table('sys_folder_data')->where('office_name', $officeName)->update([
                        'is_dcs_available' => true,
                        'current_dcs_size' => $fileSize,
                    ]);
                }
            } else {
                $needsDtsSubsystem = $isDts && !$folderRecord->is_dts_available;
                $needsRdpSubsystem = $isRdp && !$folderRecord->is_rdp_available;
                $needsDcsSubsystem = $isDcs && !($folderRecord->is_dcs_available ?? false);

                if ($needsDtsSubsystem || $needsRdpSubsystem || $needsDcsSubsystem) {
                    // Create subsystem/office folder on Drive
                    try {
                        Storage::disk('google')->makeDirectory($subsystemFolder);
                        Storage::disk('google')->makeDirectory("{$subsystemFolder}/{$officeName}");
                    } catch (\Throwable $e) {
                        logger()->warning("Drive subsystem directory creation notice ({$subsystemFolder}/{$officeName}): " . $e->getMessage());
                    }
                }

                // Zero API calls made if subsystem is already available!
                DB::table('sys_folder_data')->where('office_name', $officeName)->update([
                    'total_folder_size' => DB::raw("total_folder_size + {$fileSize}"),
                    'is_dts_available'  => $isDts ? true : $folderRecord->is_dts_available,
                    'current_dts_size'  => $isDts ? DB::raw("current_dts_size + {$fileSize}") : $folderRecord->current_dts_size,
                    'is_rdp_available'  => $isRdp ? true : $folderRecord->is_rdp_available,
                    'current_rdp_size'  => $isRdp ? DB::raw("current_rdp_size + {$fileSize}") : $folderRecord->current_rdp_size,
                    'updated_at'        => now(),
                ]);

                if ($isDcs && Schema::hasColumn('sys_folder_data', 'is_dcs_available')) {
                    DB::table('sys_folder_data')->where('office_name', $officeName)->update([
                        'is_dcs_available' => true,
                        'current_dcs_size' => DB::raw('current_dcs_size + ' . $fileSize),
                    ]);
                }
            }
        } catch (\Throwable $e) {
            logger()->error("ensureDriveFolderStructure error for {$officeName}: " . $e->getMessage());
        }
    }

    /**
     * Parses or normalizes values used by resolve office code.
     */
    public static function resolveOfficeCode(?User $user = null): string
    {
        if (!$user) {
            return 'GENERAL';
        }

        try {
            $user->loadMissing('details.office');
            if ($user->details && $user->details->office) {
                return $user->details->office->office_code ?: $user->details->office->office_name ?: 'GENERAL';
            }

            if ($user->details && !empty($user->details->office_id)) {
                $office = DB::table('sys_office')->where('id', $user->details->office_id)->first();
                if ($office) {
                    return $office->office_code ?: $office->office_name ?: 'GENERAL';
                }
            }
        } catch (\Throwable $e) {
            logger()->warning("Could not resolve user office code: " . $e->getMessage());
        }

        return 'GENERAL';
    }

    /**
     * Resolve the office code from a relative storage path (supports both new subsystem-first and legacy office-first paths).
     */
    public static function resolveOfficeFromPath(?string $path): string
    {
        if (! is_string($path) || trim($path) === '') {
            return 'GENERAL';
        }

        $clean = ltrim(str_replace(['\\'], '/', $path), '/');
        $segments = array_values(array_filter(explode('/', $clean), fn ($s) => $s !== ''));
        if (empty($segments)) {
            return 'GENERAL';
        }

        $knownSubsystems = ['dts', 'rdp', 'dcs', 'chat', 'chatify', 'messify', 'backup', 'admin'];

        // DCC tree: DCS/DCC_*/... has no uploader office in the path.
        if (self::isDccStoragePath($clean)) {
            return 'GENERAL';
        }

        // Subsystem-first layout: dts/{OFFICE}/... or dcs/{OFFICE}/category/...
        if (in_array(strtolower($segments[0]), $knownSubsystems, true)) {
            return isset($segments[1]) ? strtoupper($segments[1]) : 'GENERAL';
        }

        // Office-first layout (legacy): {OFFICE}/DTS/... or {OFFICE}/DCS/...
        if (isset($segments[1]) && in_array(strtolower($segments[1]), $knownSubsystems, true)) {
            return strtoupper($segments[0]);
        }

        return strtoupper($segments[0]);
    }

    /**
     * Resolve the subsystem code (DTS, RDP, DCS, etc.) from a relative storage path.
     */
    public static function resolveSubsystemFromPath(?string $path): string
    {
        if (! is_string($path) || trim($path) === '') {
            return 'DTS';
        }

        $clean = ltrim(str_replace(['\\'], '/', $path), '/');
        $segments = array_values(array_filter(explode('/', $clean), fn ($s) => $s !== ''));
        $knownSubsystems = ['dts', 'rdp', 'dcs', 'chat', 'chatify', 'messify', 'backup', 'admin'];

        // Subsystem-first: segments[0] is subsystem
        if (isset($segments[0]) && in_array(strtolower($segments[0]), $knownSubsystems, true)) {
            return strtoupper($segments[0]);
        }

        // Office-first: segments[1] is subsystem
        if (isset($segments[1]) && in_array(strtolower($segments[1]), $knownSubsystems, true)) {
            return strtoupper($segments[1]);
        }

        if (str_contains(strtolower($clean), 'dts')) {
            return 'DTS';
        }
        if (str_contains(strtolower($clean), 'rdp')) {
            return 'RDP';
        }
        if (str_contains(strtolower($clean), 'dcs')) {
            return 'DCS';
        }

        return 'DTS';
    }

    /**
     * Convert any relative path (legacy or new) to the canonical subsystem-first path.
     */
    public static function toSubsystemFirstPath(?string $path): ?string
    {
        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        $clean = ltrim(str_replace(['\\'], '/', $path), '/');
        if (self::isLegacyPublicScanPath($clean)) {
            return $clean;
        }

        $segments = array_values(array_filter(explode('/', $clean), fn ($s) => $s !== ''));
        if (count($segments) < 2) {
            return $clean;
        }

        $knownSubsystems = ['dts', 'rdp', 'dcs', 'chat', 'chatify', 'messify', 'backup', 'admin'];

        if (self::isDccStoragePath($clean)) {
            return $clean;
        }

        // Already subsystem-first: dts/{OFFICE}/...
        if (in_array(strtolower($segments[0]), $knownSubsystems, true)) {
            $segments[0] = strtolower($segments[0]);
            $segments[1] = strtoupper($segments[1]);
            return implode('/', $segments);
        }

        // Legacy: {OFFICE}/{SUBSYSTEM}/...
        if (in_array(strtolower($segments[1]), $knownSubsystems, true)) {
            $office = strtoupper($segments[0]);
            $subsystem = strtolower($segments[1]);
            $rest = array_slice($segments, 2);
            return implode('/', array_merge([$subsystem, $office], $rest));
        }

        return $clean;
    }

    /**
     * Invert path between new (subsystem/office/...) and legacy (office/subsystem/...) for fallback lookups.
     */
    public static function invertPathArchitecture(?string $path): ?string
    {
        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        $clean = ltrim(str_replace(['\\'], '/', $path), '/');
        $segments = array_values(array_filter(explode('/', $clean), fn ($s) => $s !== ''));
        if (count($segments) < 2) {
            return null;
        }

        $knownSubsystems = ['dts', 'rdp', 'dcs', 'chat', 'chatify', 'messify', 'backup', 'admin'];

        if (self::isDccStoragePath($clean)) {
            return null;
        }

        // Subsystem-first -> Legacy (subsystem/office/... -> office/subsystem/...)
        if (in_array(strtolower($segments[0]), $knownSubsystems, true)) {
            $subsystem = strtoupper($segments[0]);
            $office = strtoupper($segments[1]);
            $rest = array_slice($segments, 2);
            return implode('/', array_merge([$office, $subsystem], $rest));
        }

        // Legacy -> Subsystem-first (office/subsystem/... -> subsystem/office/...)
        if (in_array(strtolower($segments[1]), $knownSubsystems, true)) {
            $office = strtoupper($segments[0]);
            $subsystem = strtolower($segments[1]);
            $rest = array_slice($segments, 2);
            return implode('/', array_merge([$subsystem, $office], $rest));
        }

        return null;
    }

    /**
     * Retrieve file contents (checks local cache first, falls back to Google Drive and caches locally).
     * DCS paths are refused unless $allowDcsPaths is true — DTS/RDP must not read DCS files this way.
     */
    public static function getFileContent(string $relativePath, bool $allowDcsPaths = false): ?string
    {
        if (! $allowDcsPaths && self::isDcsStoragePath($relativePath)) {
            return null;
        }

        $localPath = self::localUploadsPath($relativePath);

        if (Storage::disk('local')->exists($localPath)) {
            return Storage::disk('local')->get($localPath);
        }

        if (Storage::disk('google')->exists($relativePath)) {
            $content = Storage::disk('google')->get($relativePath);
            if ($content) {
                // Cache locally for fast future reads
                Storage::disk('local')->put($localPath, $content);
                return $content;
            }
        }

        // Fallback: check inverted architecture path (legacy <-> new)
        $inverted = self::invertPathArchitecture($relativePath);
        if ($inverted && $inverted !== $relativePath) {
            $invertedLocal = self::localUploadsPath($inverted);
            if (Storage::disk('local')->exists($invertedLocal)) {
                return Storage::disk('local')->get($invertedLocal);
            }
            if (Storage::disk('google')->exists($inverted)) {
                $content = Storage::disk('google')->get($inverted);
                if ($content) {
                    Storage::disk('local')->put($localPath, $content);
                    return $content;
                }
            }
        }

        return null;
    }

    /**
     * Tells whether is legacy public scan path — used for access and UI decisions.
     *
     * DEBUG: missing/wrong scan file path → check upload/naming here.
     */
    public static function isLegacyPublicScanPath(?string $path): bool
    {
        if (! is_string($path) || trim($path) === '') {
            return false;
        }

        $path = ltrim(str_replace(['\\'], '/', $path), '/');

        return str_starts_with($path, 'scans/');
    }

    /**
     * Store a DCS scanned PDF under the DCC_* Drive tree (+ local cache).
     *
     * DEBUG: save failures / wrong DB rows → step through this write path.
     * @param  array<string, mixed>  $dccContext
     */
    public static function storeDcsScan(
        $file,
        ?User $user = null,
        ?string $originalFilename = null,
        string $category = 'masterlist',
        bool $useProvidedBasename = false,
        array $dccContext = []
    ): string {
        $user = $user ?: auth()->user();
        $officeFolderName = strtoupper(Str::slug(self::resolveOfficeCode($user), '_'));
        if ($officeFolderName === '') {
            $officeFolderName = 'GENERAL';
        }

        $category = self::normalizeDcsCategory($category);
        $extension = 'pdf';

        if (! app()->runningInConsole()) {
            if (! auth()->check()) {
                abort(401, 'You must be signed in to upload a document.');
            }
            \App\Helpers\RegisterQueryHelper::assertFullDcsUser('register');
        }

        if ($file instanceof UploadedFile) {
            $problem = DcsUploadGuard::pdfProblem($file, DcsUploadGuard::PDF_MAX_KB);
            if ($problem !== null) {
                throw ValidationException::withMessages(['file' => $problem]);
            }
            $originalName = $originalFilename ?: 'document.pdf';
            $fileContent = file_get_contents($file->getRealPath());
            $fileSize = filesize($file->getRealPath()) ?: strlen((string) $fileContent);
        } else {
            $fileContent = is_resource($file) ? stream_get_contents($file) : (string) $file;
            $problem = DcsUploadGuard::pdfContentsProblem($fileContent, DcsUploadGuard::PDF_MAX_KB);
            if ($problem !== null) {
                throw ValidationException::withMessages(['file' => $problem]);
            }
            $originalName = $originalFilename ?: ('document_' . time() . '.pdf');
            $fileSize = strlen($fileContent);
        }

        if ($useProvidedBasename && $originalFilename) {
            $safeBaseName = self::sanitizeDcsScanBasename(pathinfo($originalFilename, PATHINFO_FILENAME));
            if ($safeBaseName === '') {
                $safeBaseName = 'scan';
            }
            $storedFileName = "{$safeBaseName}.{$extension}";
        } else {
            $safeBaseName = Str::slug(pathinfo($originalName, PATHINFO_FILENAME), '_');
            if ($safeBaseName === '') {
                $safeBaseName = 'scan';
            }
            $storedFileName = 'DCS-' . strtoupper(Str::random(8)) . "_{$safeBaseName}.{$extension}";
        }

        $relativePath = self::buildDccRelativePath($category, $storedFileName, $dccContext);
        if (Storage::disk('local')->exists(self::localUploadsPath($relativePath))) {
            $storedFileName = pathinfo($storedFileName, PATHINFO_FILENAME)
                . '_' . strtoupper(Str::random(4))
                . '.' . $extension;
            $relativePath = self::buildDccRelativePath($category, $storedFileName, $dccContext);
        }

        $relativeDir = trim(str_replace('\\', '/', dirname($relativePath)), '/');
        if ($relativeDir !== '' && $relativeDir !== '.') {
            self::ensureLocalUploadDirectory($relativeDir);
        }

        Storage::disk('local')->put(self::localUploadsPath($relativePath), $fileContent);
        self::queueDriveMirror($officeFolderName, (int) $fileSize, $relativeDir, $relativePath, (string) $fileContent);

        $bytes = (string) $fileContent;
        $mime = 'application/pdf';
        if ($file instanceof UploadedFile) {
            $detected = trim((string) ($file->getMimeType() ?: ''));
            if ($detected !== '') {
                $mime = $detected;
            }
        }
        self::$lastScanMetaByPath[$relativePath] = [
            'file_checksum' => hash('sha256', $bytes),
            'file_checksum_algo' => 'sha256',
            'file_size' => (int) strlen($bytes),
            'file_mime' => $mime,
        ];

        return $relativePath;
    }

    /**
     * Helper used for consume scan meta.
     * @return array{file_checksum?: string, file_checksum_algo?: string, file_size?: int, file_mime?: string}
     */
    public static function consumeScanMeta(?string $path): array
    {
        $path = ltrim(str_replace(['\\'], '/', (string) $path), '/');
        if ($path === '' || ! isset(self::$lastScanMetaByPath[$path])) {
            return [];
        }
        $meta = self::$lastScanMetaByPath[$path];
        unset(self::$lastScanMetaByPath[$path]);

        return $meta;
    }

    /**
     * Re-hash a stored DCS scan and compare to the expected checksum.
     *
     * DEBUG: missing/wrong scan file path → check upload/naming here.
     * @return array{ok: bool, match: bool|null, checksum: string|null, stored: string|null, message: string}
     */
    public static function verifyScanChecksum(?string $relativePath, ?string $expectedChecksum, string $algo = 'sha256'): array
    {
        $relativePath = ltrim(str_replace(['\\'], '/', (string) $relativePath), '/');
        $expected = strtolower(trim((string) $expectedChecksum));
        $algo = strtolower(trim($algo)) ?: 'sha256';

        if ($relativePath === '') {
            return [
                'ok' => false,
                'match' => null,
                'checksum' => null,
                'stored' => $expected !== '' ? $expected : null,
                'message' => 'No scanned file path is stored for this document.',
            ];
        }
        if ($expected === '') {
            return [
                'ok' => false,
                'match' => null,
                'checksum' => null,
                'stored' => null,
                'message' => 'No checksum was saved when this scan was uploaded.',
            ];
        }
        if ($algo !== 'sha256') {
            return [
                'ok' => false,
                'match' => null,
                'checksum' => null,
                'stored' => $expected,
                'message' => 'Unsupported checksum algorithm.',
            ];
        }

        $contents = self::getFileContent($relativePath, true);
        if ($contents === null || $contents === '') {
            return [
                'ok' => false,
                'match' => null,
                'checksum' => null,
                'stored' => $expected,
                'message' => 'Could not read the stored scan to verify.',
            ];
        }

        $actual = hash('sha256', $contents);
        $match = hash_equals($expected, $actual);

        return [
            'ok' => true,
            'match' => $match,
            'checksum' => $actual,
            'stored' => $expected,
            'message' => $match ? 'Checksum matches the stored scan.' : 'Checksum does not match the stored scan.',
        ];
    }

    /**
     * Mirror a scan to Drive after the HTTP response so registration is not
     * blocked on folder lookups and the upload itself. The local copy is
     * already written and is what the app reads first.
     */
    protected static function queueDriveMirror(
        string $officeFolderName,
        int $fileSize,
        string $relativeDir,
        string $relativePath,
        string $fileContent
    ): void {
        app()->terminating(function () use ($officeFolderName, $fileSize, $relativeDir, $relativePath, $fileContent) {
            try {
                self::ensureDriveFolderStructure($officeFolderName, 'DCS', $fileSize);
                self::uploadToGoogleDriveExact($relativePath, $fileContent, self::dcsFileMimeType($relativePath));
            } catch (\Throwable $e) {
                logger()->error("Google Drive DCS upload failed for {$relativePath}: " . $e->getMessage());
            }
        });
    }

    /**
     * Keep Y-m-d, form tokens (incl. D&R), underscores; strip path separators / unsafe chars.
     *
     * DEBUG: missing/wrong scan file path → check upload/naming here.
     */
    public static function sanitizeDcsScanBasename(string $basename): string
    {
        $basename = str_replace(['/', '\\', "\0"], '', $basename);
        $basename = preg_replace('/\s+/u', '_', trim($basename)) ?? '';
        $basename = preg_replace('/[^\p{L}\p{N}_.&-]+/u', '', $basename) ?? '';
        $basename = trim($basename, '._');

        return $basename !== '' ? $basename : 'scan';
    }

    /**
     * Rename an existing DCS scan file to a new convention basename (same folder + extension).
     * Returns the new relative path, or the original path if rename is skipped/fails.
     *
     * DEBUG: missing/wrong scan file path → check upload/naming here.
     */
    public static function renameDcsScanToBasename(?string $relativePath, string $conventionBasename): ?string
    {
        if (! is_string($relativePath) || trim($relativePath) === '') {
            return $relativePath;
        }

        $relativePath = ltrim(str_replace(['\\'], '/', $relativePath), '/');
        if ($relativePath === '' || str_contains($relativePath, '..')) {
            return $relativePath;
        }

        $ext = pathinfo($relativePath, PATHINFO_EXTENSION) ?: 'pdf';
        $safeBase = self::sanitizeDcsScanBasename($conventionBasename);
        if ($safeBase === '') {
            $safeBase = 'scan';
        }

        $dir = trim(str_replace('\\', '/', dirname($relativePath)), '.');
        $newName = "{$safeBase}.{$ext}";
        if (self::isDccStoragePath($relativePath)) {
            $context = self::inferDccContextFromPath($relativePath);
            $context['date'] = $safeBase;
            $newRelative = self::buildDccRelativePath(self::resolveDcsCategoryFromPath($relativePath), $newName, $context);
        } else {
            $newRelative = ($dir === '' || $dir === '.') ? $newName : "{$dir}/{$newName}";
        }

        if ($newRelative === $relativePath) {
            return $relativePath;
        }

        $localOld = self::localUploadsPath($relativePath);
        $localNew = self::localUploadsPath($newRelative);

        if (Storage::disk('local')->exists($localNew) || self::googleExistsSafe($newRelative)) {
            $newName = "{$safeBase}_" . strtoupper(Str::random(4)) . ".{$ext}";
            if (self::isDccStoragePath($relativePath)) {
                $context = self::inferDccContextFromPath($relativePath);
                $context['date'] = $safeBase;
                $newRelative = self::buildDccRelativePath(self::resolveDcsCategoryFromPath($relativePath), $newName, $context);
            } else {
                $newRelative = ($dir === '' || $dir === '.') ? $newName : "{$dir}/{$newName}";
            }
            $localNew = self::localUploadsPath($newRelative);
        }

        self::ensureDcsDirectory(trim(dirname($newRelative), '.'));

        $moved = false;
        try {
            if (Storage::disk('local')->exists($localOld)) {
                Storage::disk('local')->move($localOld, $localNew);
                $moved = true;
            }
        } catch (\Throwable $e) {
            logger()->error("Local DCS rename failed {$relativePath} → {$newRelative}: " . $e->getMessage());
        }

        try {
            if (self::googleExistsSafe($relativePath)) {
                $content = Storage::disk('google')->get($relativePath);
                self::uploadToGoogleDriveExact($newRelative, $content, self::dcsFileMimeType($newRelative));
                Storage::disk('google')->delete($relativePath);
                $moved = true;
            }
        } catch (\Throwable $e) {
            logger()->error("Google Drive DCS rename failed {$relativePath} → {$newRelative}: " . $e->getMessage());
        }

        if (! $moved) {
            return $relativePath;
        }

        self::rememberDocumentDataPath($relativePath, $newRelative);

        return $newRelative;
    }

    /**
     * Helper used for remember document data path.
     */
    private static function rememberDocumentDataPath(string $from, string $to): void
    {
        if ($from === '' || $to === '' || $from === $to || ! Schema::hasTable('sys_document_data')) {
            return;
        }

        $hasSavepoint = false;
        try {
            if (DB::transactionLevel() > 0) {
                DB::statement('SAVEPOINT dcs_scan_rename_meta');
                $hasSavepoint = true;
            }

            $payload = [
                'document_path' => $to,
                'document_name' => basename($to),
            ];
            // sys_document_data uses date_modified (not Laravel updated_at)
            if (\Illuminate\Support\Facades\Schema::hasColumn('sys_document_data', 'date_modified')) {
                $payload['date_modified'] = now();
            }

            DB::table('sys_document_data')
                ->where('document_path', $from)
                ->update($payload);

            if ($hasSavepoint) {
                DB::statement('RELEASE SAVEPOINT dcs_scan_rename_meta');
            }
        } catch (\Throwable $e) {
            // Do not let a metadata miss abort the outer registration transaction (pgsql 25P02).
            logger()->warning("sys_document_data rename skipped {$from}: " . $e->getMessage());
            if ($hasSavepoint) {
                try {
                    DB::statement('ROLLBACK TO SAVEPOINT dcs_scan_rename_meta');
                } catch (\Throwable) {
                    // ignore
                }
            }
        }
    }

    /**
     * Helper used for google exists safe.
     */
    protected static function googleExistsSafe(string $relativePath): bool
    {
        try {
            return Storage::disk('google')->exists($relativePath);
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Write a file to dcs/{OFFICE}/... on local cache + Google Drive (no document_data row).
     *
     * DEBUG: save failures / wrong DB rows → step through this write path.
     */
    public static function storeDcsFileAtPath(
        string $relativePath,
        string $fileContent,
        ?User $user = null,
        ?string $originalFilename = null,
        ?string $mimeType = null
    ): string {
        $relativePath = ltrim(str_replace(['\\'], '/', $relativePath), '/');
        if ($relativePath === '' || str_contains($relativePath, '..')) {
            throw new \InvalidArgumentException('Invalid DCS storage path.');
        }

        $user = $user ?: auth()->user();
        $fileSize = strlen($fileContent);
        $originalName = $originalFilename ?: basename($relativePath);
        $mimeType = $mimeType ?: self::dcsFileMimeType($relativePath);

        $officeFolderName = strtoupper(self::resolveOfficeFromPath($relativePath));
        $category = self::resolveDcsCategoryFromPath($relativePath);

        self::ensureDriveFolderStructure($officeFolderName, 'DCS', $fileSize);
        if (! self::isDccStoragePath($relativePath)) {
            self::ensureDcsCategoryFolder($officeFolderName, $category);
        }
        self::ensureDcsPathDirectory($relativePath);

        try {
            Storage::disk('local')->put(self::localUploadsPath($relativePath), $fileContent);
        } catch (\Throwable $e) {
            logger()->error("Local DCS cache write failed for {$relativePath}: " . $e->getMessage());
        }

        try {
            self::uploadToGoogleDriveExact($relativePath, $fileContent, $mimeType);
        } catch (\Throwable $e) {
            logger()->error("Google Drive DCS file upload failed for {$relativePath}: " . $e->getMessage());
        }

        return $relativePath;
    }

    /**
     * Move a legacy public/scans/... file to Google Drive and return the new path.
     *
     * DEBUG: missing/wrong scan file path → check upload/naming here.
     */
    public static function migrateLegacyScanToDrive(
        string $legacyPath,
        string $category = 'masterlist',
        ?User $user = null,
        ?string $officeFolderName = null
    ): ?string {
        if (! self::isLegacyPublicScanPath($legacyPath)) {
            return null;
        }

        if (! Storage::disk('public')->exists($legacyPath)) {
            return null;
        }

        $absolutePath = Storage::disk('public')->path($legacyPath);
        $fileSize = is_file($absolutePath) ? (int) filesize($absolutePath) : 0;
        if ($fileSize <= 0) {
            return null;
        }

        $user = $user ?: auth()->user();
        $officeFolderName = strtoupper($officeFolderName ?: Str::slug(self::resolveOfficeCode($user), '_'));
        if ($officeFolderName === '') {
            $officeFolderName = 'GENERAL';
        }

        $category = self::normalizeDcsCategory($category);
        $originalName = basename($legacyPath);
        $extension = pathinfo($originalName, PATHINFO_EXTENSION) ?: 'pdf';
        $safeBaseName = Str::slug(pathinfo($originalName, PATHINFO_FILENAME), '_') ?: 'scan';
        $storedFileName = 'DCS-' . strtoupper(Str::random(8)) . "_{$safeBaseName}.{$extension}";
        $relativePath = "dcs/{$officeFolderName}/{$category}/{$storedFileName}";

        self::ensureDriveFolderStructure($officeFolderName, 'DCS', $fileSize);
        self::ensureDcsCategoryFolder($officeFolderName, $category);
        self::ensureDcsPathDirectory($relativePath);

        try {
            self::writeStreamFromAbsolutePath('local', self::localUploadsPath($relativePath), $absolutePath);
            self::writeStreamFromAbsolutePath('google', $relativePath, $absolutePath);
        } catch (\Throwable $e) {
            logger()->error("Google Drive legacy DCS migration failed for {$legacyPath}: " . $e->getMessage());

            return null;
        }

        return $relativePath;
    }

    /**
     * Helper used for dcs file mime type.
     */
    public static function dcsFileMimeType(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'pdf' => 'application/pdf',
            default => 'application/octet-stream',
        };
    }

    /**
     * Helper used for dcs document id from path.
     */
    public static function dcsDocumentIdFromPath(?string $relativePath): ?string
    {
        if (! is_string($relativePath) || trim($relativePath) === '') {
            return null;
        }

        return self::extractDcsDocumentId($relativePath);
    }

    /**
     * Scan path fields for DCS registration inserts/updates.
     * Masterlist rows also pick up checksum/size/mime from the just-stored upload.
     *
     * DEBUG: missing/wrong scan file path → check upload/naming here.
     * @return array<string, mixed>
     */
    public static function dcsScanFields(string $table, string $pathColumn, ?string $path): array
    {
        $fields = [$pathColumn => $path];
        if (
            $path
            && $table === 'dcs_masterlist_registration'
            && $pathColumn === 'scanned_masterlist'
            && Schema::hasTable($table)
        ) {
            $meta = self::consumeScanMeta($path);
            foreach (['file_checksum', 'file_checksum_algo', 'file_size', 'file_mime'] as $column) {
                if (! array_key_exists($column, $meta) || ! Schema::hasColumn($table, $column)) {
                    continue;
                }
                $fields[$column] = $meta[$column];
            }
        }

        return $fields;
    }

    /**
     * Helper used for extract dcs document id.
     */
    protected static function extractDcsDocumentId(string $relativePath): string
    {
        $base = basename($relativePath);
        if (preg_match('/^(DCS-[A-Z0-9]+(?:-TPL)?)/i', $base, $matches)) {
            return strtoupper($matches[1]);
        }

        return 'DCS-' . strtoupper(Str::random(10));
    }

    /**
     * Helper used for collect dcs scan entries.
     * @return \Illuminate\Support\Collection<int, object>
     */
    public static function collectDcsScanEntries(): \Illuminate\Support\Collection
    {
        $officeNames = DB::table('sys_office')
            ->pluck('office_name', 'office_code')
            ->all();

        $byPath = [];

        foreach (self::collectDcsScanRows() as $row) {
            $path = ltrim(str_replace('\\', '/', (string) $row->scan_path), '/');
            if ($path === '' || isset($byPath[$path])) {
                continue;
            }

            $pathOfficeCode = self::resolveOfficeFromPath($path);
            $requestId = isset($row->request_id) && $row->request_id !== null
                ? (int) $row->request_id
                : null;

            $byPath[$path] = (object) [
                'document_id'   => self::extractDcsDocumentId($path),
                'document_name' => basename($path),
                'document_path' => $path,
                'request_id'    => $requestId,
                'user_office'   => $pathOfficeCode,
                'office_name'   => $officeNames[$pathOfficeCode] ?? null,
                'category'      => $row->category,
                'date_added'    => $row->updated_at ?? $row->created_at ?? null,
                'first_name'    => $row->first_name ?? null,
                'last_name'     => $row->last_name ?? null,
            ];
        }

        return collect(array_values($byPath));
    }

    /**
     * Scan files grouped by document request (registration bundle).
     * @return \Illuminate\Support\Collection<int, object>
     */
    public static function collectDcsRequestFileGroups(): \Illuminate\Support\Collection
    {
        $files = self::collectDcsScanEntries();
        if ($files->isEmpty()) {
            return collect();
        }

        $grouped = [];
        foreach ($files as $file) {
            $key = $file->request_id ? 'req-' . $file->request_id : 'unlinked';
            if (! isset($grouped[$key])) {
                $grouped[$key] = (object) [
                    'group_key'            => $key,
                    'request_id'           => $file->request_id,
                    'doc_no'               => null,
                    'doc_title'            => null,
                    'rev_no'               => null,
                    'doc_type_name'        => null,
                    'revision_status'      => null,
                    'primary_office_code'  => null,
                    'office_names'         => [],
                    'file_count'           => 0,
                    'date_updated'         => null,
                    'files'                => [],
                    'register_url'         => null,
                ];
            }

            $grouped[$key]->files[] = $file;
            $grouped[$key]->file_count++;

            if ($file->date_added && (
                $grouped[$key]->date_updated === null
                || $file->date_added > $grouped[$key]->date_updated
            )) {
                $grouped[$key]->date_updated = $file->date_added;
            }
        }

        $requestIds = collect($grouped)
            ->pluck('request_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $masterlists = $requestIds === []
            ? collect()
            : DB::table('dcs_masterlist_registration as ml')
                ->leftJoin('dcs_doc_types as dt', 'ml.doc_type_id', '=', 'dt.id')
                ->whereIn('ml.request_id', $requestIds)
                ->select(
                    'ml.request_id',
                    'ml.doc_no',
                    'ml.doc_title',
                    'ml.revise_no',
                    'ml.revision_status',
                    'dt.doc_type_name'
                )
                ->get()
                ->keyBy('request_id');

        $drfTitles = $requestIds === []
            ? collect()
            : DB::table('dcs_document_request_form')
                ->whereIn('request_id', $requestIds)
                ->pluck('doc_title', 'request_id');

        $sourceOffices = $requestIds === [] || ! Schema::hasTable('dcs_masterlist_source_offices')
            ? collect()
            : DB::table('dcs_masterlist_source_offices as so')
                ->join('sys_office as o', 'so.office_id', '=', 'o.id')
                ->join('dcs_masterlist_registration as ml', 'so.masterlist_id', '=', 'ml.id')
                ->whereIn('ml.request_id', $requestIds)
                ->select('ml.request_id', 'o.office_code', 'o.office_name')
                ->orderBy('o.office_name')
                ->get()
                ->groupBy('request_id');

        foreach ($grouped as $group) {
            if (! $group->request_id) {
                $group->doc_no = 'Unlinked files';
                $group->doc_title = 'Scans not tied to a document request';
                continue;
            }

            $ml = $masterlists->get($group->request_id);
            if ($ml) {
                $group->doc_no = $ml->doc_no;
                $group->doc_title = $ml->doc_title;
                $group->rev_no = (int) $ml->revise_no;
                $group->doc_type_name = $ml->doc_type_name;
                $group->revision_status = $ml->revision_status;
            } else {
                $group->doc_title = $drfTitles->get($group->request_id) ?: ('Request #' . $group->request_id);
                $group->doc_no = 'REQ-' . $group->request_id;
            }

            $offices = $sourceOffices->get($group->request_id, collect());
            if ($offices->isNotEmpty()) {
                $group->office_names = $offices->pluck('office_name')->unique()->values()->all();
                $group->primary_office_code = strtoupper((string) $offices->first()->office_code);
            } elseif ($group->files[0]->user_office ?? null) {
                $group->primary_office_code = $group->files[0]->user_office;
                $group->office_names = $group->files[0]->office_name
                    ? [$group->files[0]->office_name]
                    : [];
            }

            $group->register_url = route('dcs.register.edit', ['id' => $group->request_id], false);
        }

        return collect(array_values($grouped));
    }

    /**
     * Helper used for collect dcs generated report entries.
     * @return \Illuminate\Support\Collection<int, object>
     */
    public static function collectDcsGeneratedReportEntries(): \Illuminate\Support\Collection
    {
        if (! Schema::hasTable('dcs_generated_reports')) {
            return collect();
        }

        $officeNames = DB::table('sys_office')
            ->pluck('office_name', 'office_code')
            ->all();

        return DB::table('dcs_generated_reports as r')
            ->leftJoin('sys_account_details as ad', 'r.generated_by', '=', 'ad.account_id')
            ->orderByDesc('r.created_at')
            ->get([
                'r.id',
                'r.report_token',
                'r.category',
                'r.sub_category',
                'r.title',
                'r.file_path',
                'r.file_name',
                'r.format',
                'r.row_count',
                'r.office_code',
                'r.created_at',
                'ad.first_name',
                'ad.last_name',
            ])
            ->map(function ($row) use ($officeNames) {
                $officeCode = strtoupper((string) ($row->office_code ?: self::resolveOfficeFromPath((string) $row->file_path)));

                return (object) [
                    'id'            => (int) $row->id,
                    'report_token'  => $row->report_token,
                    'category'      => $row->category,
                    'sub_category'  => $row->sub_category,
                    'title'         => $row->title,
                    'file_path'     => $row->file_path,
                    'file_name'     => $row->file_name,
                    'format'        => $row->format,
                    'row_count'     => (int) $row->row_count,
                    'user_office'   => $officeCode,
                    'office_name'   => $officeNames[$officeCode] ?? null,
                    'date_added'    => $row->created_at,
                    'first_name'    => $row->first_name,
                    'last_name'     => $row->last_name,
                ];
            });
    }

    /**
     * Archive a generated DCS report to Google Drive + history table.
     * Identical exports (same office + fingerprint) reuse the existing Manage Files entry.
     *
     * DEBUG: save failures / wrong DB rows → step through this write path.
     * @param  array<string, mixed>  $meta
     * @return array{id: int, report_token: string, file_path: string, file_name: string, reused?: bool}|null
     */
    public static function storeGeneratedReport(
        string $fileContent,
        string $format,
        array $meta,
        ?User $user = null
    ): ?array {
        if (! Schema::hasTable('dcs_generated_reports') || trim($fileContent) === '') {
            return null;
        }

        $user = $user ?: auth()->user();
        if (! $user) {
            return null;
        }

        $format = strtolower($format) === 'csv' ? 'csv' : 'pdf';
        $officeFolderName = strtoupper(Str::slug(self::resolveOfficeCode($user), '_'));
        if ($officeFolderName === '') {
            $officeFolderName = 'GENERAL';
        }

        $fingerprint = self::generatedReportFingerprint($fileContent, $format, $meta);

        if (
            $fingerprint !== ''
            && Schema::hasColumn('dcs_generated_reports', 'content_fingerprint')
        ) {
            $existing = DB::table('dcs_generated_reports')
                ->where('office_code', $officeFolderName)
                ->where('content_fingerprint', $fingerprint)
                ->orderByDesc('id')
                ->first();

            if ($existing && self::dcsScanExists((string) $existing->file_path)) {
                DB::table('dcs_generated_reports')
                    ->where('id', $existing->id)
                    ->update(['updated_at' => now()]);

                return [
                    'id'           => (int) $existing->id,
                    'report_token' => (string) $existing->report_token,
                    'file_path'    => (string) $existing->file_path,
                    'file_name'    => (string) $existing->file_name,
                    'reused'       => true,
                ];
            }
        }

        $token = 'DCS-RPT-' . strtoupper(Str::random(8));
        $title = trim((string) ($meta['title'] ?? 'Report')) ?: 'Report';
        $storedFileName = self::buildGeneratedReportFilename($meta, $format);
        $reportCategory = strtolower(trim((string) ($meta['category'] ?? '')));
        $reportContext = [
            'date' => $meta['date_to'] ?? $meta['date_from'] ?? $meta['period'] ?? null,
        ];
        if ($reportCategory === 'masterlist') {
            $mlGroup = self::normalizeDccGroupKey((string) ($meta['sub_category'] ?? ''));
            if ($mlGroup !== '') {
                $reportContext['masterlist_group'] = $mlGroup;
            }
        }
        $relativePath = self::buildDccRelativePath('generated_reports', $storedFileName, $reportContext);
        if (Storage::disk('local')->exists(self::localUploadsPath($relativePath))) {
            $base = pathinfo($storedFileName, PATHINFO_FILENAME);
            $ext = pathinfo($storedFileName, PATHINFO_EXTENSION) ?: ($format === 'csv' ? 'csv' : 'pdf');
            $storedFileName = $base . '_' . now('Asia/Manila')->format('His') . '.' . $ext;
            $relativePath = self::buildDccRelativePath('generated_reports', $storedFileName, $reportContext);
        }
        $mimeType = $format === 'csv' ? 'text/csv' : 'application/pdf';

        self::ensureDriveFolderStructure($officeFolderName, 'DCS', strlen($fileContent));
        self::ensureDcsDirectory(dirname($relativePath));
        self::storeDcsFileAtPath($relativePath, $fileContent, $user, $storedFileName, $mimeType);

        $filters = $meta['filters'] ?? null;
        if (is_string($filters)) {
            $filters = json_decode($filters, true);
        }

        $insert = [
            'report_token'  => $token,
            'category'      => (string) ($meta['category'] ?? 'general'),
            'sub_category'  => $meta['sub_category'] ?? null,
            'title'         => $title,
            'file_path'     => $relativePath,
            'file_name'     => $storedFileName,
            'format'        => $format,
            'row_count'     => (int) ($meta['row_count'] ?? 0),
            'office_code'   => $officeFolderName,
            'date_from'     => $meta['date_from'] ?? null,
            'date_to'       => $meta['date_to'] ?? null,
            'period'        => $meta['period'] ?? null,
            'generated_by'  => $user->id,
            'created_at'    => now(),
            'updated_at'    => now(),
        ];

        if (Schema::hasColumn('dcs_generated_reports', 'filters')) {
            $insert['filters'] = is_array($filters) && $filters !== [] ? json_encode($filters) : null;
        }
        if (Schema::hasColumn('dcs_generated_reports', 'content_fingerprint')) {
            $insert['content_fingerprint'] = $fingerprint !== '' ? $fingerprint : null;
        }

        $id = (int) DB::table('dcs_generated_reports')->insertGetId($insert);
        self::storeGeneratedReportFilters($id, is_array($filters) ? $filters : []);

        return [
            'id'           => $id,
            'report_token' => $token,
            'file_path'    => $relativePath,
            'file_name'    => $storedFileName,
            'reused'       => false,
        ];
    }

    /**
     * Saves data for store generated report filters.
     *
     * DEBUG: save failures / wrong DB rows → step through this write path.
     * @param  array<string, mixed>  $filters
     */
    private static function storeGeneratedReportFilters(int $reportId, array $filters): void
    {
        if ($reportId < 1 || $filters === [] || ! Schema::hasTable('dcs_generated_report_filters')) {
            return;
        }

        $rows = [];
        self::flattenScalarRows($filters, '', $rows);
        foreach ($rows as $row) {
            DB::table('dcs_generated_report_filters')->insert([
                'report_id' => $reportId,
                'filter_key' => $row['key'],
                'sort_order' => $row['sort'],
                'filter_value' => $row['value'],
            ]);
        }
    }

    /**
     * Helper used for flatten scalar rows.
     * @param  array<string, mixed>  $payload
     * @param  list<array{key: string, sort: int, value: string}>  $rows
     */
    private static function flattenScalarRows(array $payload, string $prefix, array &$rows): void
    {
        foreach ($payload as $key => $value) {
            if ($value === null || $value === '' || $value === []) {
                continue;
            }
            $name = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            if (is_array($value)) {
                $isList = array_keys($value) === range(0, count($value) - 1);
                if ($isList) {
                    foreach (array_values($value) as $index => $item) {
                        if (is_array($item) || $item === null || $item === '') {
                            continue;
                        }
                        $rows[] = [
                            'key' => mb_substr($name, 0, 120),
                            'sort' => $index,
                            'value' => is_bool($item) ? ($item ? '1' : '0') : (string) $item,
                        ];
                    }
                    continue;
                }
                self::flattenScalarRows($value, $name, $rows);
                continue;
            }
            $rows[] = [
                'key' => mb_substr($name, 0, 120),
                'sort' => 0,
                'value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value,
            ];
        }
    }

    /**
     * Stable identity for an export so re-generates can reuse Manage Files storage.
     *
     * DEBUG: print locked/unlocked wrongly → check rfio_print_notified_at logic here.
     * @param  array<string, mixed>  $meta
     */
    public static function generatedReportFingerprint(string $fileContent, string $format, array $meta): string
    {
        $filters = $meta['filters'] ?? null;
        if (is_string($filters)) {
            $decoded = json_decode($filters, true);
            $filters = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($filters)) {
            $filters = [];
        }
        $filters = self::normalizeFingerprintValue($filters);

        return hash('sha256', implode("\n", [
            strtolower($format) === 'csv' ? 'csv' : 'pdf',
            (string) ($meta['category'] ?? ''),
            (string) ($meta['sub_category'] ?? ''),
            (string) ($meta['date_from'] ?? ''),
            (string) ($meta['date_to'] ?? ''),
            (string) ($meta['period'] ?? ''),
            (string) ((int) ($meta['row_count'] ?? 0)),
            json_encode($filters, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]));
    }

    /**
     * Parses or normalizes values used by normalize fingerprint value.
     */
    private static function normalizeFingerprintValue(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $isList = array_keys($value) === range(0, count($value) - 1);
        if (! $isList) {
            ksort($value);
        }

        foreach ($value as $key => $child) {
            $value[$key] = self::normalizeFingerprintValue($child);
        }

        return $value;
    }

    /**
     * Protected helper: collect dcs scan rows.
     *
     * DEBUG: missing/wrong scan file path → check upload/naming here.
     * @return \Illuminate\Support\LazyCollection<int, object>
     */
    protected static function collectDcsScanRows(): \Illuminate\Support\LazyCollection
    {
        return \Illuminate\Support\LazyCollection::make(function () {
            foreach (self::DCS_SCAN_SOURCES as $source) {
                if (! Schema::hasTable($source['table']) || ! Schema::hasColumn($source['table'], $source['column'])) {
                    continue;
                }

                $query = DB::table($source['table'] . ' as src')
                    ->whereNotNull('src.' . $source['column'])
                    ->where('src.' . $source['column'], '!=', '');

                if (Schema::hasColumn($source['table'], 'is_office_intake')) {
                    $query->where(function ($q) {
                        $q->whereNull('src.is_office_intake')
                            ->orWhere('src.is_office_intake', false);
                    });
                }

                if (! empty($source['join'])) {
                    [$joinTable, $left, $operator, $right] = $source['join'];
                    $query->leftJoin($joinTable, $left, $operator, $right);
                }

                $requestColumn = $source['request_column']
                    ?? (Schema::hasColumn($source['table'], 'request_id') ? 'src.request_id' : null);

                if (Schema::hasColumn($source['table'], 'created_by')) {
                    $query->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details') . ' as ad', 'src.created_by', '=', 'ad.account_id');
                }

                $select = [
                    'src.' . $source['column'] . ' as scan_path',
                    DB::raw('\'' . str_replace('\'', '\\\'', $source['category']) . '\' as category'),
                ];

                if ($requestColumn) {
                    $select[] = DB::raw($requestColumn . ' as request_id');
                }

                if (Schema::hasColumn($source['table'], 'updated_at')) {
                    $select[] = 'src.updated_at';
                } elseif (Schema::hasColumn($source['table'], 'created_at')) {
                    $select[] = 'src.created_at';
                }

                if (Schema::hasColumn($source['table'], 'created_by')) {
                    $select[] = 'ad.first_name';
                    $select[] = 'ad.last_name';
                }

                foreach ($query->get($select) as $row) {
                    yield $row;
                }
            }
        });
    }

    /**
     * Helper used for dcs path file size.
     */
    public static function dcsPathFileSize(string $path): int
    {
        $path = ltrim(str_replace('\\', '/', $path), '/');
        if ($path === '') {
            return 0;
        }

        try {
            if (self::isLegacyPublicScanPath($path) && Storage::disk('public')->exists($path)) {
                return (int) Storage::disk('public')->size($path);
            }

            $localPath = self::localUploadsPath($path);
            if (Storage::disk('local')->exists($localPath)) {
                return (int) Storage::disk('local')->size($localPath);
            }
        } catch (\Throwable $e) {
            logger()->warning("DCS path size lookup failed for {$path}: " . $e->getMessage());
        }

        return 0;
    }

    /**
     * Helper used for sum dcs bytes for office.
     */
    public static function sumDcsBytesForOffice(string $officeCode): int
    {
        $officeCode = strtoupper(trim($officeCode));
        if ($officeCode === '') {
            return 0;
        }

        $total = 0;
        foreach (self::collectDcsScanEntries() as $entry) {
            if ($entry->user_office !== $officeCode) {
                continue;
            }
            $total += self::dcsPathFileSize($entry->document_path);
        }

        return $total;
    }

    /**
     * Parses or normalizes values used by normalize dcs category.
     */
    public static function normalizeDcsCategory(string $category): string
    {
        $category = strtolower(trim(str_replace('\\', '/', $category)));
        if (str_contains($category, '/')) {
            $parts = array_values(array_filter(explode('/', $category), fn ($p) => $p !== '' && $p !== 'scans'));
            $category = $parts !== [] ? end($parts) : 'masterlist';
        }
        $category = Str::slug($category, '_');
        $aliases = [
            'masterlist' => 'masterlist',
            'drf' => 'drf',
            'syllabi_drf' => 'syllabi',
            'syllabi-drf' => 'syllabi',
            'syllabi' => 'syllabi',
            'dcn' => 'dcn',
            'distribution' => 'distribution',
            'dist' => 'distribution',
            'retrieval' => 'retrieval',
            'ret' => 'retrieval',
            'revisions' => 'revisions',
            'revision' => 'revisions',
            'generated_reports' => 'generated_reports',
            'generated-report' => 'generated_reports',
        ];

        if (isset($aliases[$category])) {
            return $aliases[$category];
        }

        if (str_starts_with($category, 'scans_')) {
            return self::normalizeDcsCategory(substr($category, 6));
        }

        if (str_contains($category, 'masterlist')) {
            return 'masterlist';
        }
        if (str_contains($category, 'syllabi')) {
            return 'syllabi';
        }
        if (str_contains($category, 'revision')) {
            return 'revisions';
        }
        if (str_contains($category, 'distribution')) {
            return 'distribution';
        }
        if (str_contains($category, 'retrieval')) {
            return 'retrieval';
        }

        return in_array($category, self::DCS_CATEGORIES, true) ? $category : 'masterlist';
    }

    /**
     * Parses or normalizes values used by resolve dcs category from path.
     */
    public static function resolveDcsCategoryFromPath(?string $path): string
    {
        if (! is_string($path) || trim($path) === '') {
            return 'masterlist';
        }

        $path = ltrim(str_replace(['\\'], '/', $path), '/');

        if (self::isLegacyPublicScanPath($path)) {
            $legacy = trim(substr($path, strlen('scans/')), '/');
            $segment = explode('/', $legacy)[0] ?? 'masterlist';

            return self::normalizeDcsCategory($segment);
        }

        if (self::isDccStoragePath($path)) {
            if (str_contains($path, 'DCC_DRF_ECOPY')) {
                return 'drf';
            }
            if (str_contains($path, 'DCC_DCN_ECOPY')) {
                return 'dcn';
            }
            if (str_contains($path, 'DCC_D&R_ECOPY')) {
                return 'distribution';
            }
            if (str_contains($path, 'DCC_GENERATED_REPORTS')) {
                return 'generated_reports';
            }
            if (str_contains($path, 'DCC_STAMPED_DOCUMENTS') || str_contains($path, 'DOCINFO_ECOPY')) {
                return 'masterlist';
            }

            return 'masterlist';
        }

        // Subsystem-first layout: dcs/{office}/{category}/...
        if (preg_match('#^dcs/[^/]+/([^/]+)/#i', $path, $matches) && ! str_starts_with(strtoupper($matches[1] ?? ''), 'DCC_')) {
            return self::normalizeDcsCategory($matches[1]);
        }

        // Legacy layout: {office}/DCS/{category}/...
        if (preg_match('#/DCS/([^/]+)/#i', '/' . $path, $matches)) {
            return self::normalizeDcsCategory($matches[1]);
        }

        return 'masterlist';
    }

    /**
     * Stream a file from disk into a storage driver (avoids loading large files into memory).
     */
    protected static function writeStreamFromAbsolutePath(string $disk, string $targetPath, string $absoluteSourcePath): void
    {
        if (! is_file($absoluteSourcePath) || ! is_readable($absoluteSourcePath)) {
            throw new \RuntimeException("Cannot read file: {$absoluteSourcePath}");
        }

        $stream = fopen($absoluteSourcePath, 'rb');
        if ($stream === false) {
            throw new \RuntimeException("Cannot open file: {$absoluteSourcePath}");
        }

        Storage::disk($disk)->writeStream($targetPath, $stream);
    }

    /**
     * Helper used for ensure dcs category folder.
     */
    protected static function ensureDcsCategoryFolder(string $officeName, string $category): void
    {
        $category = self::normalizeDcsCategory($category);
        $folderPath = "dcs/{$officeName}/{$category}";

        try {
            Storage::disk('local')->makeDirectory(self::localUploadsPath($folderPath));
        } catch (\Throwable $e) {
            logger()->warning("Local DCS category directory notice ({$folderPath}): " . $e->getMessage());
        }

        try {
            Storage::disk('google')->makeDirectory($folderPath);
        } catch (\Throwable $e) {
            logger()->warning("Drive DCS category directory notice ({$folderPath}): " . $e->getMessage());
        }
    }

    /**
     * Helper used for ensure dcs path directory.
     */
    protected static function ensureDcsPathDirectory(string $relativePath): void
    {
        $dir = dirname(str_replace('\\', '/', $relativePath));
        if ($dir === '.' || $dir === '') {
            return;
        }

        try {
            Storage::disk('local')->makeDirectory(self::localUploadsPath($dir));
        } catch (\Throwable $e) {
            logger()->warning("Local DCS path directory notice ({$dir}): " . $e->getMessage());
        }

        try {
            self::ensureGoogleDirectoryExact($dir);
        } catch (\Throwable $e) {
            logger()->warning("Drive DCS path directory notice ({$dir}): " . $e->getMessage());
        }
    }

    /**
     * Parses or normalizes values used by normalize dcs scan path.
     */
    public static function normalizeDcsScanPath(?string $path): ?string
    {
        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        $path = ltrim(str_replace(['../', '..\\', '\\'], ['', '', '/'], $path), '/');
        if ($path === '' || str_contains($path, '..')) {
            return null;
        }

        return $path;
    }

    /**
     * Parses or normalizes values used by resolve request id for scan path.
     */
    public static function resolveRequestIdForScanPath(string $path): ?int
    {
        $path = self::normalizeDcsScanPath($path);
        if ($path === null) {
            return null;
        }

        foreach (self::DCS_SCAN_SOURCES as $source) {
            if (! Schema::hasTable($source['table']) || ! Schema::hasColumn($source['table'], $source['column'])) {
                continue;
            }

            $query = DB::table($source['table'] . ' as src')
                ->where('src.' . $source['column'], $path);

            if (! empty($source['join'])) {
                [$joinTable, $left, $operator, $right] = $source['join'];
                $query->leftJoin($joinTable, $left, $operator, $right);
            }

            $requestColumn = $source['request_column']
                ?? (Schema::hasColumn($source['table'], 'request_id') ? 'src.request_id' : null);

            if (! $requestColumn) {
                continue;
            }

            $requestId = $query->value(DB::raw($requestColumn));
            if ($requestId) {
                return (int) $requestId;
            }
        }

        if (Schema::hasTable('dcs_document_stamps') && Schema::hasColumn('dcs_document_stamps', 'file_path')) {
            $requestId = DB::table('dcs_document_stamps')
                ->where('file_path', $path)
                ->value('document_request_id');
            if ($requestId) {
                return (int) $requestId;
            }
        }

        return null;
    }

    /**
     * Load/lookup: get dcs scan content.
     *
     * DEBUG: missing/wrong scan file path → check upload/naming here.
     */
    public static function getDcsScanContent(?string $path): ?string
    {
        $path = self::normalizeDcsScanPath($path);
        if ($path === null) {
            return null;
        }

        if (self::isLegacyPublicScanPath($path)) {
            return Storage::disk('public')->exists($path)
                ? Storage::disk('public')->get($path)
                : null;
        }

        return self::getFileContent($path, true);
    }

    /**
     * Helper used for dcs scan exists.
     */
    public static function dcsScanExists(?string $path): bool
    {
        $path = self::normalizeDcsScanPath($path);
        if ($path === null) {
            return false;
        }

        static $cache = [];
        if (array_key_exists($path, $cache)) {
            return $cache[$path];
        }

        if (self::isLegacyPublicScanPath($path)) {
            return $cache[$path] = Storage::disk('public')->exists($path);
        }

        $localPath = self::localUploadsPath($path);
        if (Storage::disk('local')->exists($localPath)) {
            return $cache[$path] = true;
        }

        // Drive lookups are network calls. Remember a miss for this request only.
        return $cache[$path] = Storage::disk('google')->exists($path);
    }

    /**
     * Helper used for dcs download filename.
     */
    public static function dcsDownloadFilename(?string $requested, string $path): string
    {
        $candidate = basename(str_replace('\\', '/', (string) $requested));
        if ($candidate === '' || $candidate === '.' || $candidate === '..') {
            $candidate = basename(str_replace('\\', '/', $path)) ?: 'document.pdf';
        }

        $candidate = str_replace(["\r", "\n", '"', "\0"], '', $candidate);
        if ($candidate === '') {
            $candidate = 'document.pdf';
        }
        if (! str_ends_with(strtolower($candidate), '.pdf')) {
            $candidate .= '.pdf';
        }

        return $candidate;
    }

    /**
     * Helper used for dcs inline disposition.
     */
    public static function dcsInlineDisposition(string $filename): string
    {
        $ascii = preg_replace('/[^\x20-\x7E]/', '_', $filename) ?: 'document.pdf';

        return 'inline; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($filename);
    }

    /**
     * Helper used for dcs scan url.
     */
    public static function dcsScanUrl(?string $path, int $ttlMinutes = 60, bool $verifyExists = true): ?string
    {
        $normalized = self::normalizeDcsScanPath($path);
        if ($normalized === null) {
            return null;
        }

        if ($verifyExists && ! self::dcsScanExists($normalized)) {
            return null;
        }

        $downloadAs = self::dcsDownloadFilename(null, $normalized);

        return \Illuminate\Support\Facades\URL::temporarySignedRoute(
            'dcs.view-document',
            now()->addMinutes(max(1, $ttlMinutes)),
            [
                'downloadAs' => $downloadAs,
                'path' => $normalized,
            ]
        );
    }

    /**
     * Tells whether is dcs storage path — used for access and UI decisions.
     */
    public static function isDcsStoragePath(?string $path): bool
    {
        $path = self::normalizeDcsScanPath($path);
        if ($path === null) {
            return false;
        }

        if (self::isLegacyPublicScanPath($path)) {
            return true;
        }

        if (self::isDccStoragePath($path)) {
            return true;
        }

        return (bool) preg_match('#(^|/)dcs/#i', $path);
    }

    /**
     * Helper used for duplicate dcs scan.
     */
    public static function duplicateDcsScan(string $sourcePath, ?User $user = null): ?string
    {
        $content = self::getDcsScanContent($sourcePath);
        if ($content === null) {
            return null;
        }

        $extension = pathinfo($sourcePath, PATHINFO_EXTENSION) ?: 'pdf';
        $originalName = basename($sourcePath);
        if (! str_contains($originalName, '.')) {
            $originalName .= '.' . $extension;
        }

        return self::storeDcsScan(
            $content,
            $user,
            $originalName,
            self::resolveDcsCategoryFromPath($sourcePath),
            false,
            self::inferDccContextFromPath($sourcePath)
        );
    }

    /**
     * Helper used for scan path is referenced.
     */
    public static function scanPathIsReferenced(string $path): bool
    {
        $path = ltrim(str_replace(['\\', '../', '..\\'], '/', $path), '/');
        if ($path === '' || str_contains($path, '..')) {
            return false;
        }

        foreach (self::DCS_SCAN_SOURCES as $source) {
            if (! Schema::hasTable($source['table']) || ! Schema::hasColumn($source['table'], $source['column'])) {
                continue;
            }

            $found = DB::table($source['table'].' as src')
                ->where(function ($query) use ($source, $path) {
                    $query->where('src.'.$source['column'], $path)
                        ->orWhere('src.'.$source['column'], '/'.$path);
                })
                ->exists();
            if ($found) {
                return true;
            }
        }

        return false;
    }

    /**
     * Removes or clears data for delete dcs scan.
     *
     * DEBUG: missing/wrong scan file path → check upload/naming here.
     */
    public static function deleteDcsScan(?string $path): void
    {
        if (! is_string($path) || trim($path) === '') {
            return;
        }

        $path = ltrim(str_replace(['../', '..\\'], '', $path), '/');
        if ($path === '' || str_contains($path, '..')) {
            return;
        }

        // A later revision can point at the same PDF. Replacing one row must not erase the other.
        if (self::scanPathIsReferenced($path)) {
            return;
        }

        if (self::isLegacyPublicScanPath($path)) {
            try {
                if (Storage::disk('public')->exists($path)) {
                    Storage::disk('public')->delete($path);
                }
            } catch (\Throwable $e) {
                logger()->error("Public scan delete failed for {$path}: " . $e->getMessage());
            }

            return;
        }

        try {
            if (Storage::disk('google')->exists($path)) {
                Storage::disk('google')->delete($path);
            }
        } catch (\Throwable $e) {
            logger()->error("Google Drive DCS delete failed for {$path}: " . $e->getMessage());
        }

        try {
            $localPath = self::localUploadsPath($path);
            if (Storage::disk('local')->exists($localPath)) {
                Storage::disk('local')->delete($localPath);
            }
        } catch (\Throwable $e) {
            logger()->error("Local DCS cache delete failed for {$path}: " . $e->getMessage());
        }
    }
}
