<?php

namespace App\Helpers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use App\Services\DocumentStorageService;
use App\Services\DcsNotificationService;

/**
 * Document Registration WRITES — inserts/updates controlled documents via DB::table().
 *
 * LOCATION: app/Helpers/RegisterPersistHelper.php (Composer-autoloaded). Do not move under resources/views.
 * Primary entry: persist(Request) — called from Register Volt pages and office-intake beginRegister handoff.
 * PK on DCS registration tables is always `id` (not legacy composite keys).
 *
 * FLOW:
 *   validate + scan upload → insert request/masterlist/DRF|DCN/distribution rows →
 *   syncRevisionStatus / promoteLatest → office-intake close/mark → notices + admin_logs.
 *
 * DEBUG MAP (symptom → start here):
 *   Registration save fails / 422          → persist, validateMasterlistHasData, rejectDuplicate*
 *   Scan missing / wrong path              → storeDcsScanUpload, dcsScanFields, sync*ScanName*
 *   Originator blank after save            → syncMasterlistOriginators, resolveOriginator*
 *   Revision / recur status wrong          → syncRevisionStatusForMasterlist, promoteLatest*, supersede*
 *   Office intake not closed after register→ closePendingIntakeForRegistration (OfficeIntakeHelper) called from persist
 *   Activity log missing Area/Side         → logAdminChange, appendOfficeContext, dcsActionArea
 *   Duplicate DRF number                   → rejectDuplicateDrfNo, drfNoTaken
 *   Syllabi context collision              → rejectDuplicateSyllabiContext, findSyllabiContextDuplicate
 *
 * Related: RegisterQueryHelper (reads), RegisterUpdateHelper (edit/delete), OfficeIntakeHelper (office forms).
*/
class RegisterPersistHelper
{
    public const SCAN_MAX_KB = 204800;

    /**
     * Writes one DCS activity line to admin_logs (with Area / Side / office).
     *
     * DEBUG: missing activity text or wrong Area/Side → appendOfficeContext + this method.
     */
    // =====================================================================
    // SECTION: AUDIT LOG — admin_logs Area/Side stamping for DCS actions
    // =====================================================================
    
    public static function logAdminChange(string $changes, bool $includeOffice = true): void
    {
        try {
            $adminId = auth()->id();
            if (!$adminId) {
                return;
            }

            $systemId = once(static function () {
                return (int) DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_subsystems') ? 'sys_subsystems' : 'subsystems')
                    ->where('subsystem_name', 'Document Control System')
                    ->value('subsystem_id');
            });

            if ($systemId < 1) {
                return;
            }

            if ($includeOffice) {
                $changes = self::appendOfficeContext($changes);
            }

            DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : 'admin_logs')->insert([
                'changes' => $changes,
                'admin_id' => $adminId,
                'what_system' => $systemId,
                'when_changes' => now(),
            ]);
        } catch (\Throwable $e) {
            // Non-fatal — never break the primary operation
        }
    }

    /**
     * Tells whether the current page/route is under Office Intake.
     */
    public static function isOfficeIntakeArea(?string $routeName = null, ?string $path = null): bool
    {
        $routeName = $routeName ?? request()?->route()?->getName();
        $path = ltrim(str_replace('\\', '/', (string) ($path ?? request()?->path() ?? '')), '/');
        $route = (string) $routeName;

        return str_starts_with($path, 'dcs/office')
            || str_starts_with($route, 'dcs.office.');
    }

    /**
     * Tells whether the signed-in user is office-intake staff (same /dcs shell as Admin DCS, but Office Intake content only).
     */
    public static function actorIsOfficeIntakeUser(): bool
    {
        return RegisterQueryHelper::isLimitedDcsUser()
            && RegisterQueryHelper::canAccessOfficeIntake();
    }

    /**
     * Returns “Office Intake” or “DCS” for activity-log Area.
     */
    public static function dcsActionArea(?string $routeName = null, ?string $path = null, ?string $changes = null): string
    {
        if (self::isOfficeIntakeArea($routeName, $path)) {
            return 'Office Intake';
        }

        // Shared dashboard / shell routes used by office-intake users.
        if (self::actorIsOfficeIntakeUser()) {
            return 'Office Intake';
        }

        if ($changes !== null && self::inferIsOfficeIntakeAction($changes)) {
            return 'Office Intake';
        }

        return 'DCS';
    }

    /**
     * Returns the actor Side label for activity logs (office / Admin DCS / Super Admin).
     */
    public static function dcsActorSide(?string $routeName = null, ?string $path = null): string
    {
        return self::dcsActionArea($routeName, $path);
    }

    /**
     * Returns the actor’s office name/code for activity logs.
     */
    public static function dcsActorOfficeLabel(): string
    {
        $code = RegisterQueryHelper::currentOfficeCode();
        $name = RegisterQueryHelper::currentOfficeName();
        if ($code && $name !== '—') {
            return $code . ' (' . $name . ')';
        }
        if ($code) {
            return $code;
        }
        if ($name !== '—') {
            return $name;
        }

        return 'Unassigned';
    }

    /**
     * Adds Area, Side, and office labels onto an admin log message.
     */
    public static function appendOfficeContext(string $changes): string
    {
        $area = self::dcsActionArea(null, null, $changes);
        $office = self::dcsActorOfficeLabel();

        // Prefer Area; still skip if an older Side tag is already present.
        if (! str_contains($changes, ' — Area: ') && ! str_contains($changes, ' — Side: ')) {
            $changes .= ' — Area: ' . $area;
        }

        if (! str_contains($changes, ' — Office: ')) {
            $changes .= ' — Office: ' . $office;
        }

        return $changes;
    }

    /**
     * Reads Area, Side, and Office labels out of a stored admin_logs.changes line.
     *
     * @return array{area: string|null, office: string|null, action: string, is_office_intake: bool}
     */
    public static function parseLogContext(string $changes): array
    {
        $area = null;
        $office = null;
        $action = $changes;

        if (preg_match('/ — Area: ([^—]+?)(?= — Office: |$)/u', $changes, $m)) {
            $area = trim($m[1]);
        } elseif (preg_match('/ — Side: ([^—]+?)(?= — Office: |$)/u', $changes, $m)) {
            $area = trim($m[1]);
        }
        if (preg_match('/ — Office: (.+)$/u', $changes, $m)) {
            $office = trim($m[1]);
        }

        $action = trim((string) preg_replace('/ — Area: .+?(?= — Office: |$)/u', '', $action));
        $action = trim((string) preg_replace('/ — Side: .+?(?= — Office: |$)/u', '', $action));
        $action = trim((string) preg_replace('/ — Office: .+$/u', '', $action));
        if ($action === '') {
            $action = $changes;
        }

        $normalized = self::normalizeLogArea($area, $action);

        return [
            'area' => $normalized,
            'side' => $normalized, // backward-compatible alias for the UI
            'office' => $office !== '' ? $office : null,
            'action' => $action,
            'is_office_intake' => $normalized === 'Office Intake',
        ];
    }

    /**
     * Converts older Area labels (Admin DCS / Main DCS / Super Admin) into the current “DCS” / “Office Intake” values.
     */
    public static function normalizeLogArea(?string $stored, string $action = ''): ?string
    {
        $lower = mb_strtolower($action);
        // RFIU-only actions on intake forms always happen on the main DCS side, never in Office Intake.
        if (
            str_starts_with($lower, 'began registration from office')
            || str_starts_with($lower, 'linked office ')
            || str_starts_with($lower, 'received signed office')
            || str_starts_with($lower, 'cleared receipt on office')
        ) {
            return 'DCS';
        }

        if ($stored === 'Office Intake') {
            return 'Office Intake';
        }

        if ($stored !== null && $stored !== '') {
            // Explicit Area/Side stored (DCS / Admin DCS / Main DCS / Super Admin) → DCS
            return 'DCS';
        }

        if (self::inferIsOfficeIntakeAction($action)) {
            return 'Office Intake';
        }

        if ($action !== '') {
            return 'DCS';
        }

        return null;
    }

    /**
     * Guesses whether an old activity-log action belongs to Office Intake when Area was not stored.
     */
    public static function inferIsOfficeIntakeAction(string $action): bool
    {
        $lower = mb_strtolower($action);

        if (
            str_starts_with($lower, 'began registration from office')
            || str_starts_with($lower, 'linked office ')
            || str_starts_with($lower, 'received signed office')
            || str_starts_with($lower, 'cleared receipt on office')
        ) {
            return false;
        }

        return str_contains($lower, 'office drf')
            || str_contains($lower, 'office dcn')
            || str_contains($lower, 'office intake')
            || str_starts_with($lower, 'cleared receipt on office')
            || str_contains($lower, 'opened office ')
            || str_contains($lower, 'viewed office ')
            || str_contains($lower, 'printed office ')
            || str_contains($lower, 'denied admin dcs page (office intake');
    }

    /**
     * Guesses the actor Side from an old activity-log action text.
     */
    public static function inferSideFromAction(string $action): ?string
    {
        return self::inferIsOfficeIntakeAction($action) ? 'Office Intake' : 'DCS';
    }

    /**
     * Logs a successful DCS page access for audit.
     */
    public static function logDcsAccess(Request $request): void
    {
        if (! self::shouldLogDcsPageVisit($request)) {
            return;
        }

        $routeName = $request->route()?->getName();
        $label = self::dcsPageActionLabel($routeName);
        if ($label === null) {
            return;
        }

        $sessionKey = 'dcs_page_logged_at.' . ($routeName ?? md5($request->path()));
        $lastAt = (int) session()->get($sessionKey, 0);
        $cooldownSec = 20;
        if ($lastAt > 0 && (time() - $lastAt) < $cooldownSec) {
            return;
        }
        session()->put($sessionKey, time());

        $details = self::dcsPageActionDetails($request, $routeName);
        self::logAdminChange($label . $details);
    }

    private static function isBackgroundPrewarmRequest(Request $request): bool
    {
        if ($request->headers->has('X-RMS-Prewarm')) {
            return true;
        }
        $secPurpose = strtolower((string) $request->header('Sec-Purpose', ''));
        $purpose = strtolower((string) $request->header('Purpose', ''));

        return str_contains($secPurpose, 'prefetch') || str_contains($purpose, 'prefetch');
    }

    /**
     * Logs a blocked DCS access attempt (403 / allowlist / module deny).
     */
    public static function logDcsBlockedAccess(Request $request, string $reason): void
    {
        if (self::isBackgroundPrewarmRequest($request)) {
            return;
        }
        try {
            $adminId = auth()->id();
            if (!$adminId) {
                return;
            }

            // Browser / CDN speculative loads are not real visits — skip noise.
            $purpose = strtolower(trim(
                (string) ($request->headers->get('Sec-Purpose')
                    ?: $request->headers->get('Purpose')
                    ?: '')
            ));
            if ($purpose !== '' && (str_contains($purpose, 'prefetch') || str_contains($purpose, 'prerender'))) {
                return;
            }
            if ($request->headers->get('Sec-Fetch-Dest') === 'empty'
                && strtolower((string) $request->headers->get('Sec-Fetch-Mode')) === 'no-cors') {
                return;
            }

            $path = ltrim($request->path(), '/');
            $sessionKey = 'dcs_blocked_logged.' . md5($reason . '|' . $path);
            if (session()->get($sessionKey)) {
                return;
            }
            session()->put($sessionKey, true);

            $routeName = $request->route()?->getName();
            $detail = $routeName ? ('route: ' . $routeName) : ('path: ' . $path);
            $method = strtoupper($request->method());
            $referer = (string) $request->headers->get('Referer', '');
            $from = '';
            if ($referer !== '') {
                $fromPath = parse_url($referer, PHP_URL_PATH);
                if (is_string($fromPath) && $fromPath !== '') {
                    $from = ' — from: ' . $fromPath;
                }
            }

            // Clearer copy: office-intake roles are redirected away from admin pages; not a security incident.
            $label = match (true) {
                str_contains($reason, 'intake allowlist') => 'Denied admin DCS page (office intake role)',
                str_contains($reason, 'full DCS') => 'Denied DCS page (full DCS required)',
                default => 'Denied DCS access (' . $reason . ')',
            };

            self::logAdminChange($label . ' — ' . $method . ' — ' . $detail . $from);
        } catch (\Throwable $e) {
            // Non-fatal
        }
    }

    /**
     * Tells whether should log dcs page visit — used for access and UI decisions.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    private static function shouldLogDcsPageVisit(Request $request): bool
    {
        if (self::isBackgroundPrewarmRequest($request)) {
            return false;
        }

        if (! $request->isMethod('GET') && ! $request->isMethod('HEAD')) {
            return false;
        }

        $path = ltrim($request->path(), '/');
        if (str_contains($path, '/api/') || str_starts_with($path, 'dcs/api/')) {
            return false;
        }
        if (str_contains($path, 'view-document')) {
            return false;
        }
        if (str_contains($path, 'livewire')) {
            return false;
        }

        return true;
    }

    /**
     * Helper used for dcs page action label.
     */
    private static function dcsPageActionLabel(?string $routeName): ?string
    {
        if (in_array($routeName, ['dcs', 'dcs.dashboard'], true)) {
            return self::actorIsOfficeIntakeUser()
                ? 'Opened Office Intake Dashboard'
                : 'Opened DCS Dashboard';
        }

        return match ($routeName) {
            'dcs.register.create' => 'Opened Document Registration',
            'dcs.register.update' => 'Opened Update Documents',
            'dcs.register.edit' => 'Opened Document Editor',
            'dcs.register.history' => 'Viewed Document History',
            'dcs.register.historyByRequest' => 'Viewed Document History',
            'dcs.recycle-bin' => 'Opened Recycle Bin (redirected to Admin)',
            'admin.recycle-bin' => 'Opened Admin Recycle Bin',
            'dcs.review' => 'Opened Document Review',
            'dcs.database.index' => 'Opened Document Database',
            'dcs.stamping.index' => 'Opened Document Stamping',
            'dcs.manage-files' => 'Opened Manage Files',
            'dcs.settings.index' => 'Opened DCS Settings',
            'dcs.office.incoming' => 'Opened Office Incoming',
            'dcs.office.documents' => 'Opened Office Documents',
            'dcs.office.drf.index' => 'Opened Office DRF List',
            'dcs.office.drf.create' => 'Opened Create Office DRF',
            'dcs.office.drf.edit' => 'Opened Edit Office DRF',
            'dcs.office.drf.show' => 'Viewed Office DRF',
            'dcs.office.drf.print' => 'Printed Office DRF',
            'dcs.office.dcn.index' => 'Opened Office DCN List',
            'dcs.office.dcn.create' => 'Opened Create Office DCN',
            'dcs.office.dcn.edit' => 'Opened Edit Office DCN',
            'dcs.office.dcn.show' => 'Viewed Office DCN',
            'dcs.office.dcn.print' => 'Printed Office DCN',
            'dcs.reports.masterlist' => 'Opened Masterlist Report',
            'dcs.reports.monitoring' => 'Opened Monitoring Report',
            'dcs.reports.distributionRetrieval' => 'Opened Distribution and Retrieval monitor',
            'dcs.reports.opcr' => 'Opened OPCR Report',
            'dcs.reports.others' => 'Opened Other Reports',
            'dcs.reports.syllabiTos' => 'Opened Syllabi/TOS Report',
            default => null,
        };
    }

    /**
     * Helper used for dcs page action details.
     */
    private static function dcsPageActionDetails(Request $request, ?string $routeName): string
    {
        $details = '';

        try {
            if ($routeName === 'dcs.register.edit' || $routeName === 'dcs.register.historyByRequest') {
                $id = (int) ($request->route('id') ?? $request->route('requestId') ?? 0);
                if ($id > 0 && Schema::hasTable('dcs_masterlist_registration')) {
                    $ml = DB::table('dcs_masterlist_registration')
                        ->where('request_id', $id)
                        ->first(['doc_no', 'doc_title']);
                    $docNo = trim((string) ($ml->doc_no ?? ''));
                    $title = trim((string) ($ml->doc_title ?? ''));
                    $label = trim(($docNo !== '' ? $docNo . ($title !== '' ? ': ' : '') : '') . $title);
                    $details = $label !== '' ? ' — ' . $label : '';
                }
            } elseif ($routeName === 'dcs.register.history') {
                $docNo = trim((string) $request->route('docNo'));
                if ($docNo !== '') {
                    $title = Schema::hasTable('dcs_masterlist_registration')
                        ? trim((string) DB::table('dcs_masterlist_registration')
                            ->where('doc_no', $docNo)
                            ->orderByDesc('id')
                            ->value('doc_title'))
                        : '';
                    $details = ' — ' . $docNo . ($title !== '' ? ': ' . $title : '');
                }
            } elseif (in_array($routeName, ['dcs.office.drf.show', 'dcs.office.drf.print', 'dcs.office.drf.edit'], true)) {
                $id = (int) $request->route('id');
                if ($id > 0 && Schema::hasTable('dcs_office_intake_drf')) {
                    $title = trim((string) DB::table('dcs_office_intake_drf')->where('id', $id)->value('doc_title'));
                    $details = $title !== '' ? ' — ' . $title : '';
                }
            } elseif (in_array($routeName, ['dcs.office.dcn.show', 'dcs.office.dcn.print', 'dcs.office.dcn.edit'], true)) {
                $id = (int) $request->route('id');
                if ($id > 0 && Schema::hasTable('dcs_office_intake_dcn')) {
                    $dcn = DB::table('dcs_office_intake_dcn')->where('id', $id)->first(['document_no', 'document_title']);
                    $docNo = trim((string) ($dcn->document_no ?? ''));
                    $title = trim((string) ($dcn->document_title ?? ''));
                    $label = trim(($docNo !== '' ? $docNo . ($title !== '' ? ': ' : '') : '') . $title);
                    $details = $label !== '' ? ' — ' . $label : '';
                }
            }
        } catch (\Throwable) {
            // Non-fatal.
        }

        return $details;
    }

    // =====================================================================
    // SECTION: SCAN UPLOAD HELPERS — validation rules, naming, storage paths
    // =====================================================================
    
    /**
     * Returns Laravel validation rules for DCS scan PDF uploads.
     */
    public static function scanFileRules(): array
    {
        $maxKb = \App\Services\DcsGovernanceService::pdfMaxKb();
        $rule = ['nullable', 'file', 'max:'.$maxKb, function (string $attribute, mixed $value, \Closure $fail) use ($maxKb): void {
            if (! $value instanceof \Illuminate\Http\UploadedFile) {
                return;
            }
            $problem = \App\Support\DcsUploadGuard::pdfProblem($value, $maxKb);
            if ($problem !== null) {
                $fail($problem);
            }
        }];

        return [
            'drfFile' => $rule,
            'dcnFile' => $rule,
            'uploadScannedCopy' => $rule,
            'scanneddist' => $rule,
            'scannedCopy.*' => $rule,
            'syllabiScannedDrf.*' => $rule,
        ];
    }

    /**
     * Helper used for masterlist original name from request.
     */
    public static function masterlistOriginalNameFromRequest(Request $request): ?string
    {
        $convention = self::buildScanBasename($request, 'DOC', $request->input('masterlistEffectivityDate'));

        return DocumentStorageService::sanitizeDcsScanBasename($convention) . '.pdf';
    }

    /**
     * Applies a query filter/scope: apply masterlist original name.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     */
    public static function applyMasterlistOriginalName(array &$row, Request $request, bool $onlyIfUploaded = true): void
    {
        if (!Schema::hasColumn('dcs_masterlist_registration', 'scanned_masterlist_original_name')) {
            return;
        }
        if ($onlyIfUploaded && !$request->hasFile('uploadScannedCopy')) {
            return;
        }
        $original = self::masterlistOriginalNameFromRequest($request);
        if ($original !== null) {
            $row['scanned_masterlist_original_name'] = $original;
        }
    }

    /**
     * When title/date/rev change on update without a new upload, rename the stored scan
     * and refresh the display name to match the convention.
     *
     * DEBUG: missing/wrong scan path → check upload/naming here.
     */
    public static function syncExistingMasterlistScanName(Request $request, ?string $existingPath): array
    {
        $result = [
            'path' => $existingPath,
            'original_name' => null,
        ];
        if (!is_string($existingPath) || trim($existingPath) === '') {
            return $result;
        }

        $convention = self::buildScanBasename($request, 'DOC', $request->input('masterlistEffectivityDate'));
        $ext = pathinfo($existingPath, PATHINFO_EXTENSION) ?: 'pdf';
        $desiredName = DocumentStorageService::sanitizeDcsScanBasename($convention) . '.' . $ext;
        $result['original_name'] = $desiredName;

        $currentBase = pathinfo($existingPath, PATHINFO_FILENAME);
        $desiredBase = pathinfo($desiredName, PATHINFO_FILENAME);
        if (strcasecmp($currentBase, $desiredBase) === 0) {
            return $result;
        }

        $newPath = DocumentStorageService::renameDcsScanToBasename($existingPath, $convention);
        if (is_string($newPath) && $newPath !== '') {
            $result['path'] = $newPath;
            $result['original_name'] = basename($newPath);
        }

        return $result;
    }

    /**
     * Saves data for sync drf title for request.
     *
     * DEBUG: save failures / wrong DB rows → step through this write path.
     */
    public static function syncDrfTitleForRequest(int $requestId, ?string $title): void
    {
        $title = trim((string) $title);
        if ($requestId < 1 || $title === '') {
            return;
        }
        if (! Schema::hasTable('dcs_document_request_form')) {
            return;
        }
        DB::table('dcs_document_request_form')
            ->where('request_id', $requestId)
            ->update(array_filter([
                'doc_title' => $title,
                'updated_at' => Schema::hasColumn('dcs_document_request_form', 'updated_at') ? now() : null,
            ], fn ($v) => $v !== null));
    }

    /**
     * Rename masterlist scan after the registration transaction committed
     * (file moves are not transactional — avoid orphaning the PDF on rollback).
     *
     * DEBUG: missing/wrong scan path → check upload/naming here.
     */
    public static function syncMasterlistScanNameAfterCommit(Request $request, int $requestId): void
    {
        if ($requestId < 1) {
            return;
        }
        $ml = DB::table('dcs_masterlist_registration')->where('request_id', $requestId)->first();
        if (! $ml || empty($ml->scanned_masterlist)) {
            return;
        }

        $synced = self::syncExistingMasterlistScanName($request, (string) $ml->scanned_masterlist);
        $newPath = $synced['path'] ?? null;
        $original = $synced['original_name'] ?? null;
        if (! is_string($newPath) || $newPath === '') {
            return;
        }

        $payload = ['scanned_masterlist' => $newPath];
        if ($original && Schema::hasColumn('dcs_masterlist_registration', 'scanned_masterlist_original_name')) {
            $payload['scanned_masterlist_original_name'] = $original;
        }
        if (Schema::hasColumn('dcs_masterlist_registration', 'updated_at')) {
            $payload['updated_at'] = now();
        }

        DB::table('dcs_masterlist_registration')->where('id', $ml->id)->update($payload);
        DocumentStorageService::relocateMasterlistScanToSource((int) $ml->id);
    }

    /**
     * After the registration is saved, rename every stored scan to the naming convention.
     * The name comes from the saved document, not from the file that was uploaded.
     *
     * DEBUG: missing/wrong scan path → check upload/naming here.
     */
    public static function syncSavedScanNamesAfterCommit(Request $request, int $requestId): void
    {
        self::syncMasterlistScanNameAfterCommit($request, $requestId);
        self::renameStoredScan($request, $requestId, 'dcs_document_request_form', 'scanned_drf', 'DRF', $request->input('drfDate'));
        self::renameStoredScan($request, $requestId, 'dcs_document_change_notice', 'scanned_dcn', 'DCN', $request->input('noticeDate'));
        $distributionDate = $request->input('distributionFormDate') ?: $request->input('distributionDate');
        self::renameStoredScan($request, $requestId, 'dcs_document_distribution', 'scanned_distribution', 'D&R', $distributionDate);
    }

    /**
     * Helper used for rename stored scan.
     */
    private static function renameStoredScan(Request $request, int $requestId, string $table, string $column, string $token, mixed $date): void
    {
        if ($requestId < 1 || ! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
            return;
        }
        $row = DB::table($table)->where('request_id', $requestId)->orderByDesc('id')->first();
        if (! $row || empty($row->{$column})) {
            return;
        }

        $convention = self::buildScanBasename($request, $token, is_string($date) ? $date : null);
        $newPath = DocumentStorageService::renameDcsScanToBasename((string) $row->{$column}, $convention);
        if (! is_string($newPath) || $newPath === '' || $newPath === (string) $row->{$column}) {
            return;
        }

        $payload = [$column => $newPath];
        if (Schema::hasColumn($table, 'updated_at')) {
            $payload['updated_at'] = now();
        }
        DB::table($table)->where('id', $row->id)->update($payload);
    }

    // =====================================================================
    // SECTION: REQUEST NORMALIZATION — blank→null, inactive offices, titles
    // =====================================================================
    
    /**
     * Validates request input for reject inactive office ids.
     *
     * DEBUG: unexpected validation error/pass → check here.
     */
    public static function rejectInactiveOfficeIds(Request $request): ?RedirectResponse
    {
        $ids = [];
        foreach (['drfSourceUnit', 'dcnSourceUnit', 'masterlistOfficeIds', 'distOffice', 'retrievalOffice'] as $key) {
            foreach ((array) $request->input($key, []) as $value) {
                $id = (int) $value;
                if ($id > 0) {
                    $ids[] = $id;
                }
            }
        }
        $ids = array_values(array_unique($ids));
        if ($ids === []) {
            return null;
        }

        $inactive = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')
            ->whereIn('id', $ids)
            ->where('is_active', false)
            ->orderBy('office_name')
            ->pluck('office_name');

        if ($inactive->isEmpty()) {
            return null;
        }

        return back()->withInput()->with(
            'error',
            'These offices are inactive and cannot be used: ' . $inactive->implode(', ') . '.'
        );
    }

    /**
     * Converts empty request strings to null before validation and save.
     */
    public static function blankStringsToNull(Request $request): void
    {
        $multiline = [
            'descriptionReason', 'description_reason', 'keywords',
            'changeFrom', 'changeTo', 'change_from', 'change_to',
            'deleteReason', 'deleted_reason', 'remarks', 'recommended_actions',
            'revisionPurpose', 'briefPurpose', 'justification', 'dcnJustification',
            'editUnlockReason', 'edit_unlock_reason', 'reason', 'denyNote', 'description',
        ];
        $skip = array_merge(['_token', '_method'], array_keys($request->allFiles()));
        $clean = [];
        foreach ($request->all() as $key => $value) {
            if (in_array($key, $skip, true)) {
                continue;
            }
            $clean[$key] = self::sanitizeIncomingValue($value, is_string($key) ? $key : '', $multiline);
        }
        if ($clean !== []) {
            $request->merge($clean);
        }
    }

    /**
     * Helper used for sanitize incoming value.
     */
    private static function sanitizeIncomingValue(mixed $value, string $key, array $multiline): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $childKey => $child) {
                $nextKey = is_string($childKey) ? $childKey : $key;
                $out[$childKey] = self::sanitizeIncomingValue($child, $nextKey, $multiline);
            }

            return $out;
        }
        if (! is_string($value)) {
            return $value;
        }

        $value = str_replace("\0", '', $value);
        $value = html_entity_decode($value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $value = preg_replace('#<script\b[^>]*>.*?</script>#is', '', $value) ?? '';
        $value = preg_replace('#<style\b[^>]*>.*?</style>#is', '', $value) ?? '';
        $value = strip_tags($value);
        $value = str_replace(['<', '>'], '', $value);
        if (in_array($key, $multiline, true)) {
            $value = str_replace(["\r\n", "\r"], "\n", $value);
            $value = preg_replace("/[ \t]+/u", ' ', $value) ?? '';
            $value = preg_replace("/\n{3,}/u", "\n\n", $value) ?? '';
        } else {
            $value = preg_replace('/\s+/u', ' ', $value) ?? '';
        }
        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * Returns the document title used consistently across DRF/DCN/masterlist on this request.
     */
    public static function syncedDocTitle(Request $request): ?string
    {
        // Masterlist / syllabi title is the controlled-document source of truth.
        // Prefer them over a stale DRF title left in the form when DRF is unchecked.
        $ml = trim((string) $request->input('masterlistDocTitle', ''));
        if ($ml !== '') {
            return $ml;
        }
        $syllabi = trim((string) $request->input('syllabiDocTitle', ''));
        if ($syllabi !== '') {
            return $syllabi;
        }
        $drf = trim((string) $request->input('drfTitle', ''));

        return $drf !== '' ? $drf : null;
    }

    /**
     * Finds the document number this registration revises (revised_from).
     */
    public static function resolveRevisedFromDocNo(
        Request $request,
        string $newDocNo,
        int $docTypeId,
        ?int $subTypeId = null
    ): ?string {
        if (!Schema::hasColumn('dcs_masterlist_registration', 'revised_from_doc_no')) {
            return null;
        }

        $newDocNo = trim($newDocNo);
        $from = trim((string) $request->input('revised_from_doc_no', ''));
        if ($from !== '' && ($newDocNo === '' || strcasecmp($from, $newDocNo) !== 0)) {
            return $from;
        }

        if ($newDocNo === '' || $docTypeId < 1) {
            return null;
        }

        $query = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->where('ml.doc_no', $newDocNo)
            ->where('dr.doc_type_id', $docTypeId)
            ->whereNotNull('ml.revised_from_doc_no')
            ->where('ml.revised_from_doc_no', '!=', '');

        if ($subTypeId) {
            $query->where('dr.sub_type_id', $subTypeId);
        } else {
            $query->whereNull('dr.sub_type_id');
        }

        if (Schema::hasColumn('dcs_document_requests', 'deleted_at')) {
            $query->whereNull('dr.deleted_at');
        }

        $inherited = $query
            ->orderByDesc('ml.revise_no')
            ->orderByDesc('ml.id')
            ->value('ml.revised_from_doc_no');

        $inherited = trim((string) ($inherited ?? ''));
        if ($inherited === '' || strcasecmp($inherited, $newDocNo) === 0) {
            return null;
        }

        return $inherited;
    }

    /**
     * Computes the next revision number for this document family.
     */
    public static function resolveReviseNo(Request $request, mixed $fallback = null): int
    {
        $mode = $request->input('registration_mode', 'new');
        if ($mode !== 'revised' && ($request->boolean('insert_shift_confirmed') || $request->boolean('allow_duplicate_doc_no'))) {
            return 0;
        }

        $raw = $request->input('masterlistRevisionNo');
        if ($raw === null || $raw === '') {
            if ($fallback === null || $fallback === '') {
                return 0;
            }

            return max(0, (int) $fallback);
        }

        return max(0, (int) $raw);
    }

    /**
     * Split a syllabi faculty field into names without breaking credentials
     * such as "Bien Paolo Monsalve, MNE".
     *
     * @return list<string>
     */
    // =====================================================================
    // SECTION: ORIGINATORS & SYLLABI PARSE — name lists ↔ account / junction rows
    // =====================================================================

    /**
     * Exact normalized (uppercase, dot-stripped) name extensions and post-nominal
     * credentials that stay attached to the preceding person when splitting by comma.
     *
     * Note: Exact-token matching ensures Philippine names like "Ma. Elena Santos"
     * are never mistaken for the standalone "MA" degree extension.
     *
     * @var array<string, true>
     */
    private const NAME_EXTENSION_TOKENS = [
        // Generational suffixes
        'JR' => true, 'SR' => true,
        'II' => true, 'III' => true, 'IV' => true, 'V' => true, 'VI' => true, 'VII' => true, 'VIII' => true,
        '2ND' => true, '3RD' => true, '4TH' => true, '5TH' => true,
        // Doctorates & law/medical degrees
        'PHD' => true, 'EDD' => true, 'DPA' => true, 'DBA' => true, 'DIT' => true,
        'DENG' => true, 'DTECH' => true, 'DM' => true, 'DMD' => true, 'DVM' => true, 'MD' => true,
        'JD' => true, 'LLD' => true, 'SJD' => true, 'THD' => true, 'THM' => true,
        'DMIN' => true, 'DSC' => true, 'DSCN' => true, 'DNS' => true, 'DRPH' => true, 'DNP' => true,
        'LLB' => true, 'LLM' => true,
        // Master's & post-nominal academic degrees
        'MA' => true, 'MAED' => true, 'MAT' => true, 'MAN' => true, 'MAHN' => true,
        'MBA' => true, 'MPA' => true, 'MPM' => true, 'MPE' => true, 'MSPE' => true,
        'MIT' => true, 'MS' => true, 'MSC' => true, 'MSIT' => true, 'MSCS' => true, 'MCS' => true,
        'MSCE' => true, 'MSEE' => true, 'MSME' => true, 'MSEM' => true, 'MSECE' => true,
        'MSAE' => true, 'MSABE' => true, 'MSN' => true, 'MN' => true, 'MNE' => true, 'MNM' => true, 'MCH' => true,
        'MPH' => true, 'MSPH' => true, 'MPHM' => true, 'MHPE' => true, 'MHPED' => true,
        'MEM' => true, 'MENG' => true, 'ME' => true, 'MARCH' => true, 'MFA' => true, 'MLIS' => true,
        'MM' => true, 'MHA' => true, 'MDIV' => true, 'MTECH' => true, 'MST' => true,
        'MED' => true, 'MEED' => true, 'MHRM' => true, 'MMPA' => true, 'MBM' => true, 'MSTM' => true,
        'BSN' => true, 'BSM' => true,
        // Professional licenses, boards & fellowships (PRC / CSC / Health Sciences / Engineering)
        'LPT' => true, 'CPA' => true, 'CMA' => true, 'CIA' => true,
        'RN' => true, 'RM' => true, 'USRN' => true, 'CNM' => true, 'CCRN' => true, 'CHN' => true, 'PHN' => true,
        'RCH' => true, 'RCHT' => true, 'RCHE' => true, 'RPH' => true, 'RMT' => true,
        'RCE' => true, 'REE' => true, 'RME' => true, 'ECE' => true, 'PECE' => true, 'PME' => true, 'PEE' => true,
        'CE' => true, 'CHE' => true, 'GE' => true, 'RGE' => true, 'AE' => true, 'ABE' => true, 'RABE' => true,
        'EE' => true, 'IE' => true, 'PIE' => true, 'CIE' => true, 'SE' => true, 'ASEP' => true,
        'ENP' => true, 'RL' => true, 'RLB' => true, 'RSW' => true, 'RPM' => true, 'RPSY' => true,
        'RGC' => true, 'RCRIM' => true, 'RF' => true, 'RFT' => true, 'RND' => true,
        'RT' => true, 'RRT' => true, 'PTRP' => true, 'OTRP' => true, 'SLP' => true, 'OD' => true, 'EMT' => true,
        'UAP' => true, 'FUAP' => true, 'PIA' => true, 'PICHE' => true,
        'IIEE' => true, 'PICE' => true, 'PSME' => true, 'IECEP' => true, 'PSITE' => true,
        'PCPE' => true, 'CPE' => true, 'RFP' => true, 'CFP' => true, 'CFA' => true,
        'CISSP' => true, 'CISA' => true, 'CISM' => true, 'PMP' => true, 'ITIL' => true,
        'CLSSYB' => true, 'CLSSGB' => true, 'CLSSBB' => true,
        'CESO' => true, 'CSEE' => true, 'CESE' => true, 'CAR' => true, 'RET' => true,
        'FPCP' => true, 'FPOGS' => true, 'FPCS' => true, 'FPPS' => true, 'FPSA' => true,
        'FPAFP' => true, 'FACC' => true, 'FACS' => true, 'FACP' => true, 'FESC' => true,
        'FICS' => true, 'DPCP' => true, 'DPOGS' => true,
    ];

    /**
     * Tells whether a comma-separated token is a name extension or post-nominal
     * credential (e.g. "Jr.", "III", "Ph.D.", "MIT", "CESO IV", "PhD (Cand.)")
     * that must stay attached to the preceding person's name.
     */
    public static function isNameExtensionToken(string $token): bool
    {
        $clean = trim($token);
        if ($clean === '') {
            return false;
        }

        // Strip trailing parenthetical qualifiers like "(Cand.)", "(CAR)", "(Ret.)".
        $base = trim((string) preg_replace('/\s*\((?:cand\.?|candidate|car|ret\.?|retired)\)\s*$/iu', '', $clean));
        if ($base === '') {
            return false;
        }

        $norm = strtoupper(trim((string) preg_replace('/\s+/u', ' ', str_replace('.', '', $base))));
        if ($norm === '') {
            return false;
        }

        if (isset(self::NAME_EXTENSION_TOKENS[$norm])) {
            return true;
        }

        // Patterns like "CESO IV", "CESO III", "ME-1", "PE-2"
        if (preg_match('/^(?:CESO|CSEE|CESE)\s+(?:I|II|III|IV|V|VI)$/u', $norm)) {
            return true;
        }
        if (preg_match('/^(?:ME|PE|CE|EE)-\d+$/u', $norm)) {
            return true;
        }

        return false;
    }

    /**
     * Tells whether a token looks like a single-word ALL-CAPS post-nominal acronym
     * (e.g. "MNE", "MSPH", "RM", "USRN") when immediately following a multi-word person name.
     */
    private static function isUppercaseAcronymExtension(string $token): bool
    {
        $clean = trim((string) preg_replace('/\s*\((?:cand\.?|candidate|car|ret\.?|retired)\)\s*$/iu', '', trim($token)));
        if ($clean === '' || preg_match('/\s/u', $clean)) {
            return false;
        }
        $stripped = str_replace('.', '', $clean);

        return (bool) preg_match('/^[A-Z]{2,7}$/', $stripped);
    }

    /**
     * Tells whether an entire string consists only of name extension / credential tokens
     * (e.g. "RM, MAN", "RM, MAN, PHD", "Jr.") with no actual person name.
     */
    public static function isExtensionOnlyName(string $raw): bool
    {
        $tokens = array_values(array_filter(
            array_map('trim', preg_split('/\s*,\s*/u', trim($raw)) ?: []),
            fn ($t) => $t !== ''
        ));
        if ($tokens === []) {
            return false;
        }

        foreach ($tokens as $tok) {
            if (! self::isNameExtensionToken($tok)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Splits a string or array of person names on commas while keeping name
     * extensions/credentials (e.g. ", Jr.", ", III", ", PhD", ", LPT") attached
     * to the preceding person, and deduplicating case-insensitively.
     *
     * @return list<string>
     */
    public static function splitPersonNames(mixed $raw): array
    {
        $inputs = is_array($raw) ? $raw : [$raw];
        $result = [];
        $seen = [];

        foreach ($inputs as $item) {
            $str = trim((string) $item);
            if ($str === '') {
                continue;
            }

            $tokens = preg_split('/\s*,\s*/u', $str) ?: [];
            $grouped = [];
            foreach ($tokens as $tok) {
                $tok = trim((string) preg_replace('/\s+/u', ' ', trim((string) $tok)));
                if ($tok === '') {
                    continue;
                }
                if ($grouped !== [] && (
                    self::isNameExtensionToken($tok)
                    || (str_contains($grouped[count($grouped) - 1], ' ') && self::isUppercaseAcronymExtension($tok))
                )) {
                    $grouped[count($grouped) - 1] .= ', ' . $tok;
                } else {
                    $grouped[] = $tok;
                }
            }

            foreach ($grouped as $name) {
                $key = mb_strtolower($name);
                if (! isset($seen[$key])) {
                    $seen[$key] = true;
                    $result[] = $name;
                }
            }
        }

        return $result;
    }

    /**
     * Parses or normalizes values used by parse syllabi faculty names.
     */
    public static function parseSyllabiFacultyNames(?string $raw): array
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return [];
        }

        // Lookup canonical casing for existing single-person faculty rows (ignoring any legacy multi-person rows).
        $knownByLower = [];
        if (Schema::hasTable('dcs_faculties')) {
            $q = DB::table('dcs_faculties');
            if (class_exists(SettingsRecycleHelper::class)) {
                SettingsRecycleHelper::applyNotDeleted($q, 'dcs_faculties');
            }
            foreach ($q->pluck('faculty_name') as $n) {
                $trimmed = trim((string) $n);
                if ($trimmed !== '' && count(self::splitPersonNames($trimmed)) === 1) {
                    $knownByLower[mb_strtolower($trimmed)] = $trimmed;
                }
            }
        }

        $result = [];
        foreach (self::splitPersonNames($raw) as $part) {
            $key = mb_strtolower($part);
            $result[] = $knownByLower[$key] ?? $part;
        }

        return $result;
    }

    /**
     * Parses or normalizes values used by parse originator name list.
     * @return list<string>
     */
    public static function parseOriginatorNameList(mixed $rawName): array
    {
        return self::splitPersonNames($rawName);
    }

    /**
     * Helper used for joined originator names.
     */
    public static function joinedOriginatorNames(mixed $rawName): string
    {
        return implode(', ', self::parseOriginatorNameList($rawName));
    }

    /**
     * Parses or normalizes values used by resolve originator ids.
     * @return array{ids: list<int>, names: list<string>, joined: string}
     */
    public static function resolveOriginatorIds(mixed $rawName): array
    {
        $names = self::parseOriginatorNameList($rawName);
        if ($names === [] || ! Schema::hasTable('dcs_originators')) {
            return ['ids' => [], 'names' => $names, 'joined' => implode(', ', $names)];
        }

        $ids = [];
        $canonical = [];
        foreach ($names as $name) {
            $row = self::findOrCreateOriginatorRow($name);
            if ($row === null) {
                continue;
            }
            if (in_array($row['id'], $ids, true)) {
                continue;
            }
            $ids[] = $row['id'];
            $canonical[] = $row['name'];
        }

        return ['ids' => $ids, 'names' => $canonical, 'joined' => implode(', ', $canonical)];
    }

    /**
     * Saves originator links for a masterlist row after register/edit.
     *
     * DEBUG: originator blank after register → this sync + resolveOriginatorIds.
     */
    public static function syncMasterlistOriginators(int $masterlistId, mixed $rawName): string
    {
        $resolved = self::resolveOriginatorIds($rawName);
        if ($masterlistId < 1 || ! Schema::hasTable('dcs_masterlist_originators')) {
            return $resolved['joined'];
        }

        DB::table('dcs_masterlist_originators')->where('masterlist_id', $masterlistId)->delete();
        foreach ($resolved['ids'] as $index => $originatorId) {
            DB::table('dcs_masterlist_originators')->insert([
                'masterlist_id' => $masterlistId,
                'originator_id' => $originatorId,
                'sort_order' => $index,
            ]);
        }

        return $resolved['joined'];
    }

    /**
     * Saves data for sync masterlist keywords.
     *
     * DEBUG: save failures / wrong DB rows → step through this write path.
     */
    public static function syncMasterlistKeywords(int $masterlistId, mixed $raw): string
    {
        $parts = is_array($raw) ? $raw : [$raw];
        $keywords = [];
        foreach ($parts as $part) {
            foreach (preg_split('/\s*,\s*/u', trim((string) $part)) ?: [] as $keyword) {
                $keyword = trim($keyword);
                if ($keyword === '') {
                    continue;
                }
                $keyword = mb_substr($keyword, 0, 255);
                if (! in_array($keyword, $keywords, true)) {
                    $keywords[] = $keyword;
                }
            }
        }
        $joined = implode(', ', $keywords);
        if ($masterlistId < 1 || ! Schema::hasTable('dcs_masterlist_keywords')) {
            return $joined;
        }

        DB::table('dcs_masterlist_keywords')->where('masterlist_id', $masterlistId)->delete();
        foreach ($keywords as $index => $keyword) {
            DB::table('dcs_masterlist_keywords')->insert([
                'masterlist_id' => $masterlistId,
                'keyword' => $keyword,
                'sort_order' => $index,
            ]);
        }

        return $joined;
    }

    /**
     * Loads or finds data for find or create originator row.
     *
     * DEBUG: blank/missing originator or Undefined property → check here.
     * @return array{id: int, name: string}|null
     */
    private static function findOrCreateOriginatorRow(string $name): ?array
    {
        $name = trim($name);
        if ($name === '' || ! Schema::hasTable('dcs_originators')) {
            return null;
        }

        $existingQ = DB::table('dcs_originators')
            ->whereRaw('LOWER(TRIM(originator_name)) = ?', [mb_strtolower($name)]);
        if (class_exists(SettingsRecycleHelper::class)) {
            SettingsRecycleHelper::applyNotDeleted($existingQ, 'dcs_originators');
        }
        $existing = $existingQ->first();
        if ($existing) {
            return ['id' => (int) $existing->id, 'name' => trim((string) $existing->originator_name)];
        }

        $now = now();
        try {
            $id = (int) DB::table('dcs_originators')->insertGetId([
                'originator_name' => $name,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (\Throwable $e) {
            $existingQ = DB::table('dcs_originators')
                ->whereRaw('LOWER(TRIM(originator_name)) = ?', [mb_strtolower($name)]);
            if (class_exists(SettingsRecycleHelper::class)) {
                SettingsRecycleHelper::applyNotDeleted($existingQ, 'dcs_originators');
            }
            $existing = $existingQ->first();
            if ($existing) {
                return ['id' => (int) $existing->id, 'name' => trim((string) $existing->originator_name)];
            }
            throw $e;
        }

        return ['id' => $id, 'name' => $name];
    }

    /**
     * Helper used for originator seed from stored.
     * @return list<array{type: string, id: mixed, label: string}>
     */
    public static function originatorSeedFromStored(mixed $rawName, mixed $originatorId = null): array
    {
        $parts = self::parseOriginatorNameList($rawName);
        if ($parts === []) {
            return [];
        }

        $seed = [];
        foreach ($parts as $i => $label) {
            $seed[] = [
                'type' => 'name',
                'id' => ($i === 0 && $originatorId) ? $originatorId : ('n' . ($i + 1)),
                'label' => $label,
            ];
        }

        return $seed;
    }

    /**
     * Prefer junction rows (atomic originator ids) when seeding the register chips.
     * @return list<array{type: string, id: mixed, label: string}>
     */
    public static function originatorSeedFromMasterlist(int $masterlistId, mixed $rawName = null, mixed $originatorId = null): array
    {
        if ($masterlistId > 0 && Schema::hasTable('dcs_masterlist_originators') && Schema::hasTable('dcs_originators')) {
            $rows = DB::table('dcs_masterlist_originators as mo')
                ->join('dcs_originators as og', 'og.id', '=', 'mo.originator_id')
                ->where('mo.masterlist_id', $masterlistId)
                ->orderBy('mo.sort_order')
                ->orderBy('mo.id')
                ->get(['og.id', 'og.originator_name']);
            if ($rows->isNotEmpty()) {
                return $rows->map(fn ($row) => [
                    'type' => 'name',
                    'id' => (int) $row->id,
                    'label' => trim((string) $row->originator_name),
                ])->filter(fn ($row) => $row['label'] !== '')->values()->all();
            }
        }

        return self::originatorSeedFromStored($rawName, $originatorId);
    }

    /**
     * Resolves a typed originator name into an id and display name.
     */
    public static function resolveOriginator(mixed $rawName): array
    {
        $resolved = self::resolveOriginatorIds($rawName);
        if ($resolved['joined'] === '') {
            return ['originator_id' => null, 'originator_name' => null];
        }

        return [
            'originator_id' => $resolved['ids'][0] ?? null,
            'originator_name' => $resolved['joined'],
        ];
    }

    // =====================================================================
    // SECTION: PRE-PERSIST VALIDATION — checklist, drafts, deadlines
    // =====================================================================
    
    /**
     * Validates request input for validate checked sections.
     *
     * DEBUG: unexpected validation error/pass → check here.
     */
    public static function validateCheckedSections(Request $request): ?RedirectResponse
    {
        $checked = self::withRequiredMasterlistChecklist(
            array_map('intval', $request->input('checklists', []))
        );

        if (! in_array(3, $checked, true)) {
            return back()->withInput()->with('error', 'Masterlist Registration is required.');
        }

        if (! $request->boolean('save_as_draft') && $checked === []) {
            return back()->withInput()->with('error', 'Select at least one checklist section.');
        }

        return null;
    }

    /**
     * Helper used for safe draft leave redirect.
     */
    public static function safeDraftLeaveRedirect(mixed $raw): ?string
    {
        $path = trim((string) $raw);
        if ($path === '' || ! str_starts_with($path, '/') || str_starts_with($path, '//')) {
            return null;
        }
        if (str_contains($path, "\0") || preg_match('/[\s\\\\]/', $path)) {
            return null;
        }

        return $path;
    }

    /**
     * Ensures required masterlist fields (and scan when needed) are present before final save.
     */
    public static function validateMasterlistHasData(Request $request, bool $requireScan = false): RedirectResponse|\Illuminate\Http\JsonResponse|null
    {
        $docNo = trim((string) $request->input('masterlistDocNo', ''));
        $title = trim((string) (self::syncedDocTitle($request)
            ?: $request->input('masterlistDocTitle')
            ?: $request->input('drfTitle')
            ?: $request->input('syllabiDocTitle')
            ?: ''));
        $effectivity = trim((string) $request->input('masterlistEffectivityDate', ''));
        $pages = trim((string) $request->input('masterlistNoOfPages', ''));
        $keywords = trim((string) $request->input('keywords', ''));
        $deadline = trim((string) $request->input('deadlineOfSubmission', ''));
        $receiptDate = trim((string) $request->input('masterlistReceiptDate', ''));
        $hasUpload = $request->hasFile('uploadScannedCopy');
        $hasExistingScan = (bool) $request->boolean('has_existing_masterlist_scan');
        $hasOriginator = collect((array) $request->input('masterlistOriginator', []))
            ->merge((array) $request->input('masterlistOriginatorNames', []))
            ->filter(fn ($v) => trim((string) $v) !== '')
            ->isNotEmpty()
            || trim((string) $request->input('masterlistOriginatorName', '')) !== '';
        $hasSource = collect((array) $request->input('masterlistOfficeIds', []))
            ->merge((array) $request->input('masterlistSourceOffice', []))
            ->merge((array) $request->input('sourceOffice', []))
            ->filter()
            ->isNotEmpty();

        $flags = [
            'docNo' => $docNo !== '',
            'title' => $title !== '',
            'effectivity' => $effectivity !== '',
            'pages' => $pages !== '' && $pages !== '0',
            'keywords' => $keywords !== '',
            'deadline' => $deadline !== '',
            'receiptDate' => $receiptDate !== '',
            'originator' => $hasOriginator,
            'sourceUnit' => $hasSource,
            'scannedCopy' => $hasUpload || $hasExistingScan,
        ];
        $filledCount = count(array_filter($flags));
        $saveAsDraft = $request->boolean('save_as_draft');

        if ($saveAsDraft) {
            if ($filledCount < 2 || ($flags['docNo'] && $filledCount === 1)) {
                return self::draftErrorResponse(
                    $request,
                    'To save a draft, fill Document No plus at least one other masterlist field (e.g. Title, Effectivity Date, Pages, Keywords, Originator, or Source Unit).'
                );
            }
        } elseif ($filledCount < 1) {
            return self::draftErrorResponse(
                $request,
                'Masterlist Registration needs data (Document No, Title, Effectivity Date, or a scanned master copy) before saving.'
            );
        }

        if ($requireScan && ! $hasUpload && ! $hasExistingScan) {
            $subType = self::dcsDocType($request->input('sub_type_id'));
            if (! self::isSyllabiLikeSubTypeRow($subType)) {
                return self::draftErrorResponse(
                    $request,
                    'Upload the scanned master copy in Masterlist Registration before saving.'
                );
            }
        }

        if (! $saveAsDraft && $effectivity === '') {
            return self::draftErrorResponse(
                $request,
                'Effectivity Date is required.'
            );
        }

        return null;
    }

    /**
     * Helper used for masterlist deadline value.
     */
    public static function masterlistDeadlineValue(Request $request): ?string
    {
        if ($request->boolean('deadlineNotApplicable')) {
            return null;
        }

        $deadline = trim((string) $request->input('deadlineOfSubmission', ''));

        return $deadline !== '' ? $deadline : null;
    }

    /**
     * Helper used for with required masterlist checklist.
     */
    public static function withRequiredMasterlistChecklist(array $checked): array
    {
        $checked = array_values(array_unique(array_map('intval', $checked)));
        if (! in_array(3, $checked, true)) {
            $checked[] = 3;
        }

        return $checked;
    }

    /**
     * Parent doc-type code for scan filenames: INT / IF / EXT / F / LB.
     */
    public static function parentDocTypeCode(mixed $docTypeId): string
    {
        $type = self::dcsDocType($docTypeId);
        if (! $type) {
            return 'INT';
        }
        if (! empty($type->parent_id)) {
            $type = self::dcsDocType($type->parent_id) ?: $type;
        }
        $name = mb_strtolower(trim((string) ($type->doc_type_name ?? '')));

        if (str_contains($name, 'internal form')) {
            return 'IF';
        }
        if ($name === 'forms' || str_starts_with($name, 'form')) {
            return 'F';
        }
        if (str_contains($name, 'logbook')) {
            return 'LB';
        }
        if (str_contains($name, 'external')) {
            return 'EXT';
        }
        if ($name === 'internal' || str_starts_with($name, 'internal')) {
            return 'INT';
        }

        return 'INT';
    }

    /**
     * Build convention basename (no extension):
     * {Y-m-d}_{FORM}_{DOCTYPE}_{Document_Title}_Rev{N}
     * FORM: DRF | DOC | D&R | DCN | DRR
     */
    // =====================================================================
    // SECTION: DCC SCAN CONTEXT — basename / source unit for stored PDFs
    // =====================================================================
    
    /**
     * Builds or formats data for build scan basename.
     *
     * DEBUG: missing/wrong scan path → check upload/naming here.
     */
    public static function buildScanBasename(Request $request, string $formToken, ?string $date): string
    {
        $datePart = self::formatScanDatePart($date);
        $typeCode = self::parentDocTypeCode($request->input('doc_type_id'));
        $title = trim((string) (self::syncedDocTitle($request)
            ?: $request->input('masterlistDocTitle')
            ?: $request->input('drfTitle')
            ?: 'Untitled'));
        $titlePart = self::titleToScanSegment($title);
        $rev = self::resolveReviseNo($request);

        if (strcasecmp($formToken, 'D&R') === 0) {
            return "{$datePart}_{$formToken}_{$titlePart}_Rev{$rev}";
        }

        return "{$datePart}_{$formToken}_{$typeCode}_{$titlePart}_Rev{$rev}";
    }

    /**
     * Helper used for dcc group key from doc type.
     */
    public static function dccGroupKeyFromDocType(mixed $docTypeId): string
    {
        return DocumentStorageService::dccGroupKeyFromDocTypeId($docTypeId);
    }

    /**
     * Helper used for dcc source unit from request.
     */
    public static function dccSourceUnitFromRequest(Request $request): array
    {
        $ids = array_values(array_filter(array_map('intval', array_merge(
            (array) $request->input('masterlistOfficeIds', []),
            (array) $request->input('drfSourceUnit', []),
            (array) $request->input('dcnSourceUnit', [])
        ))));

        return DocumentStorageService::sourceClusterOfficeForOfficeId((int) ($ids[0] ?? 0));
    }

    /**
     * Helper used for dcc context from request.
     * @return array<string, mixed>
     */
    public static function dccContextFromRequest(Request $request, string $category, bool $latest = true): array
    {
        $effectivityDate = $request->input('masterlistEffectivityDate');
        $fallbackDate = match (DocumentStorageService::normalizeDcsCategory($category)) {
            'drf', 'syllabi' => $request->input('drfDate') ?: $request->input('syllabiEffectivityDate'),
            'dcn', 'revisions' => $request->input('noticeDate'),
            'distribution', 'retrieval' => $request->input('distributionFormDate'),
            default => $effectivityDate,
        };
        $date = $effectivityDate ?: $fallbackDate;
        $source = self::dccSourceUnitFromRequest($request);

        return [
            'date' => $date,
            'group' => self::dccGroupKeyFromDocType($request->input('doc_type_id')),
            'latest' => $latest,
            'cluster' => $source['cluster'],
            'office_name' => $source['office_name'],
        ];
    }

    /**
     * Builds or formats data for format scan date part.
     *
     * DEBUG: missing/wrong scan path → check upload/naming here.
     */
    public static function formatScanDatePart(?string $date): string
    {
        $date = trim((string) $date);
        if ($date === '') {
            return now()->format('Y-m-d');
        }
        try {
            return \Carbon\Carbon::parse($date)->format('Y-m-d');
        } catch (\Throwable) {
            return now()->format('Y-m-d');
        }
    }

    /**
     * Helper used for title to scan segment.
     */
    public static function titleToScanSegment(string $title): string
    {
        $title = trim(preg_replace('/\s+/u', '_', $title) ?? '');
        // Keep letters, numbers, underscore, hyphen, ampersand (for consistency with D&R token).
        $title = preg_replace('/[^\p{L}\p{N}_&\-]+/u', '', $title) ?? '';
        $title = trim($title, '_');

        return $title !== '' ? $title : 'Untitled';
    }

    /**
     * Stores an uploaded DCS scan PDF and returns the saved path.
     *
     * DEBUG: scan missing after save → DocumentStorageService + this method.
     */
    public static function storeDcsScanUpload($file, array &$uploadedFiles, string $category, ?string $conventionBase = null, array $dccContext = []): string
    {
        $original = null;
        $useConvention = false;
        if ($conventionBase !== null && trim($conventionBase) !== '') {
            $ext = 'pdf';
            $base = pathinfo($conventionBase, PATHINFO_FILENAME) ?: $conventionBase;
            $original = DocumentStorageService::sanitizeDcsScanBasename($base) . '.' . $ext;
            $useConvention = true;
        }
        if ($dccContext === [] && request()) {
            $dccContext = self::dccContextFromRequest(request(), $category, true);
        }
        $path = DocumentStorageService::storeDcsScan($file, auth()->user(), $original, $category, $useConvention, $dccContext);
        $uploadedFiles[] = $path;

        return $path;
    }

    /**
     * Tells whether is known public scan path — used for access and UI decisions.
     *
     * DEBUG: missing/wrong scan path → check upload/naming here.
     */
    public static function isKnownPublicScanPath(string $path, array $extraAllowed = []): bool
    {
        $path = ltrim(str_replace(['../', '..\\'], '', $path), '/');
        if ($path === '' || str_contains($path, '..')) {
            return false;
        }
        if ($extraAllowed === [] || !in_array($path, $extraAllowed, true)) {
            return false;
        }

        // Path is already allow-listed from this request's DB rows; avoid slow Google Drive exists() calls during save.
        return true;
    }

    /**
     * Helper used for dcs scan fields.
     */
    public static function dcsScanFields(string $table, string $pathColumn, ?string $path): array
    {
        return DocumentStorageService::dcsScanFields($table, $pathColumn, $path);
    }

    /**
     * Helper used for existing office id set.
     * @param  list<int|string>  $ids
     * @return array<int, int> office id => office id, for isset() checks
     */
    public static function existingOfficeIdSet(array $ids): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $id) => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $table = Schema::hasTable('sys_office') ? 'sys_office' : 'office';
        if (! Schema::hasTable($table)) {
            return [];
        }

        return DB::table($table)
            ->whereIn('id', $ids)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->flip()
            ->all();
    }

    /**
     * Helper used for syllabi draft context.
     * @return array{college_id: int, program_id: int, semester_id: int, school_year_id: int, course_type: string}
     */
    public static function syllabiDraftContext(Request $request): array
    {
        return [
            'college_id' => (int) $request->input('college_id', 0),
            'program_id' => (int) $request->input('program_id', 0),
            'semester_id' => (int) $request->input('semester_id', 0),
            'school_year_id' => (int) $request->input('school_year_id', 0),
            'course_type' => trim((string) $request->input('course_type', '')),
        ];
    }

    // =====================================================================
    // SECTION: DISTRIBUTION & DRAFT AUTOSAVE HELPERS
    // =====================================================================
    
    /**
     * Saves data for save distribution offices.
     *
     * DEBUG: save failures / wrong DB rows → step through this write path.
     */
    public static function saveDistributionOffices(int $distributionId, Request $request): void
    {
        $officeIds = array_values(array_filter(array_map('intval', (array) $request->input('distOffice', []))));
        $copies = (array) $request->input('distCopies', []);
        $validOffices = self::existingOfficeIdSet($officeIds);

        // DRF office intake: distribution offices are fixed to what the submitter selected.
        $intakeType = strtolower(trim((string) $request->input('office_intake_type', '')));
        $intakeId = (int) $request->input('office_intake_id', 0);
        if ($intakeType === 'drf' && $intakeId > 0) {
            $allowed = self::allowedDistributeOfficeIdsForDrfIntake($intakeId);
            if ($allowed !== []) {
                $officeIds = array_values(array_filter(
                    $officeIds,
                    static fn (int $id) => in_array($id, $allowed, true)
                ));
            }
        }

        $keptReceipts = [];
        if (Schema::hasColumn('dcs_distribution_offices', 'office_received_at')) {
            $keptReceipts = DB::table('dcs_distribution_offices')
                ->where('distribution_id', $distributionId)
                ->whereNotNull('office_received_at')
                ->get(['office_id', 'office_received_at', 'office_received_by'])
                ->keyBy(fn ($row) => (int) $row->office_id)
                ->all();
        }

        DB::table('dcs_distribution_offices')->where('distribution_id', $distributionId)->delete();

        $hasDistributionDate = Schema::hasColumn('dcs_distribution_offices', 'distribution_date');
        $hasReceivedAt = Schema::hasColumn('dcs_distribution_offices', 'office_received_at');
        $rows = [];
        foreach ($officeIds as $i => $id) {
            if ($id <= 0 || ! isset($validOffices[$id])) {
                continue;
            }
            $row = [
                'distribution_id' => $distributionId,
                'office_id' => $id,
                'copies' => $copies[$i] ?? 1,
                'sort_order' => $i,
            ];
            if ($hasDistributionDate) {
                $row['distribution_date'] = $request->input('distOfficeDate')[$i] ?? null;
            }
            $prior = $keptReceipts[$id] ?? null;
            if ($hasReceivedAt) {
                $row['office_received_at'] = $prior->office_received_at ?? null;
                $row['office_received_by'] = $prior->office_received_by ?? null;
            }
            $rows[] = $row;
        }
        self::insertRows('dcs_distribution_offices', $rows);
    }

    /**
     * Office IDs the DRF submitter selected for distribution (empty = no lock / unknown).
     * @return list<int>
     */
    public static function allowedDistributeOfficeIdsForDrfIntake(int $drfId): array
    {
        $drf = OfficeIntakeHelper::findOfficeDrf($drfId);
        if (! $drf) {
            return [];
        }

        return OfficeIntakeHelper::distributeOfficeIds($drfId);
    }

    /**
     * Tells whether this request is a draft autosave (JSON-friendly errors).
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function isAutosaveRequest(Request $request): bool
    {
        return $request->boolean('autosave')
            || $request->header('X-DCS-Autosave') === '1';
    }

    /**
     * Returns a JSON or redirect error response for draft/autosave flows.
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */
    public static function draftErrorResponse(Request $request, string $message, int $status = 422)
    {
        if (self::isAutosaveRequest($request) && $request->boolean('save_as_draft')) {
            return response()->json([
                'ok' => false,
                'autosave' => true,
                'message' => $message,
            ], $status);
        }

        return back()->withInput()->with('error', $message);
    }

    /**
     * Parses or normalizes values used by normalize drf no.
     */
    public static function normalizeDrfNo(mixed $raw): string
    {
        return trim((string) $raw);
    }

    /**
     * Helper used for drf no taken.
     */
    public static function drfNoTaken(string $drfNo, int $excludeRequestId = 0): bool
    {
        $drfNo = self::normalizeDrfNo($drfNo);
        if ($drfNo === '' || ! Schema::hasTable('dcs_document_request_form')) {
            return false;
        }

        $query = DB::table('dcs_document_request_form')
            ->whereNotNull('drf_no')
            ->whereRaw("TRIM(drf_no) <> ''")
            ->whereRaw('LOWER(TRIM(drf_no)) = ?', [mb_strtolower($drfNo)]);
        if ($excludeRequestId > 0) {
            $query->where('request_id', '!=', $excludeRequestId);
        }

        return $query->exists();
    }

    /**
     * Blocks saving when the DRF number is already used by another request.
     *
     * DEBUG: duplicate DRF No. errors → drfNoTaken + this method.
     */
    public static function rejectDuplicateDrfNo(Request $request, int $excludeRequestId = 0): RedirectResponse|\Illuminate\Http\JsonResponse|null
    {
        $drfNo = self::normalizeDrfNo($request->input('drfNo'));
        if ($drfNo === '' || ! self::drfNoTaken($drfNo, $excludeRequestId)) {
            return null;
        }

        return self::draftErrorResponse(
            $request,
            'DRF No. "' . $drfNo . '" is already used. Please enter a unique DRF number.'
        );
    }

    /**
     * Returns the success JSON after a draft autosave.
     * @return \Illuminate\Http\JsonResponse
     */
    public static function draftAutosaveSuccessResponse(int $requestId, string $message = '')
    {
        return response()->json([
            'ok' => true,
            'autosave' => true,
            'request_id' => $requestId,
            'edit_url' => route('dcs.register.edit', $requestId, absolute: false),
            'update_url' => route('dcs.register.updateDoc', $requestId, absolute: false),
            'drafts_url' => route('dcs.register.drafts', absolute: false),
            'message' => $message !== ''
                ? $message
                : 'Draft auto-saved. Continue anytime from Document Registration → Drafts.',
            'saved_at' => now('Asia/Manila')->format('g:i A'),
        ]);
    }

    // =====================================================================
    // SECTION: MAIN WRITE — persist() creates the full registration graph
    // =====================================================================
    
    /**
     * Creates a full Document Registration (or draft): validates, saves scans, writes all related rows, and finishes office-intake handoff.
     *
     * DEBUG: registration save fails / wrong DB rows → step through persist() first.
     */
    public static function persist(Request $request): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        RegisterQueryHelper::assertFullDcsUser('register');

        $autosave = self::isAutosaveRequest($request) && $request->boolean('save_as_draft');
        if (! $request->boolean('save_as_draft') && \App\Services\DcsWorkingHoursService::isRestrictedNow()) {
            $msg = \App\Services\DcsWorkingHoursService::restrictionMessage();
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['ok' => false, 'message' => $msg], 423);
            }
            return back()->withInput()->with('error', $msg);
        }

        if (! $autosave) {
            $rateCheck = \App\Services\RateLimiterService::check('dcs_create');
            if (!$rateCheck['allowed']) {
                return self::draftErrorResponse($request, $rateCheck['message'], 429);
            }
        }

        self::blankStringsToNull($request);
        $mode = $request->input('registration_mode', 'new');
        $saveAsDraft = $request->boolean('save_as_draft');

        $allowsRevision = self::effectiveAllowsRevision(
            $request->input('doc_type_id'),
            $request->input('sub_type_id')
        );
        $officeDcnRevision = self::pendingIntakeIsOfficeDcnRevision($request);

        if (
            ! $request->boolean('allow_duplicate_doc_no')
            && ! $request->boolean('insert_shift_confirmed')
        ) {
            $versionName = strtolower((string) DB::table('dcs_version_type')
                ->where('id', $request->input('version_id'))
                ->value('version_name'));
            if (str_contains($versionName, 'recur')) {
                $mode = 'recurring';
                $request->merge(['registration_mode' => 'recurring']);
            } elseif (str_contains($versionName, 'revis')) {
                $mode = 'revised';
                $request->merge(['registration_mode' => 'revised']);
            }
        }

        if ($mode === 'new' && ($request->boolean('insert_shift_confirmed') || $request->boolean('allow_duplicate_doc_no'))) {
            $request->merge([
                'masterlistRevisionNo' => 0,
                'revised_from_doc_no' => null,
            ]);
        }

        $recurSourceRequestId = 0;
        if ($mode === 'recurring') {
            $picked = self::findLatestMasterlistForRecur($request);
            if ($picked === null) {
                return back()->withInput()
                    ->with('error', 'This document is not in the system. Recur can only continue a document that is already registered.');
            }
            $recurSourceRequestId = (int) ($picked->request_id ?? 0);
            $typedNo = trim((string) $request->input('masterlistDocNo', ''));
            $pickedNo = trim((string) ($picked->doc_no ?? ''));
            $recurMerge = [
                'registration_mode' => 'recurring',
                'masterlistRevisionNo' => (int) ($picked->revise_no ?? 0),
                'supersede_masterlist_id' => (int) ($picked->id ?? 0),
            ];
            // Keep an empty Recur number empty. Do not copy a blank source onto masterlistDocNo.
            if ($pickedNo !== '') {
                $recurMerge['revised_from_doc_no'] = $pickedNo;
                if ($typedNo === '') {
                    $recurMerge['masterlistDocNo'] = $pickedNo;
                }
            } else {
                $recurMerge['revised_from_doc_no'] = '';
            }
            $request->merge($recurMerge);
        }

        if ($mode === 'revised' && ! $saveAsDraft) {
            $subType = self::dcsDocType($request->input('sub_type_id'));
            $isSyllabi = self::isSyllabiLikeSubTypeRow($subType);
            $docNo = trim((string) $request->input('masterlistDocNo'));
            $fromDocNo = trim((string) $request->input('revised_from_doc_no', ''));
            $lookupDocNo = $fromDocNo !== '' ? $fromDocNo : $docNo;
            $docTypeId = $request->input('doc_type_id');
            $subTypeId = $request->input('sub_type_id');

            // Non-syllabi revised docs must be based on a DCN "Documents for Revision" pick.
            if (!$isSyllabi) {
                $hasRevisionDoc = false;
                $titles = $request->input('documentTitle', []);
                $numbers = $request->input('documentNo', []);
                $rowCount = max(is_array($titles) ? count($titles) : 0, is_array($numbers) ? count($numbers) : 0);
                for ($i = 0; $i < $rowCount; $i++) {
                    if (trim((string) ($titles[$i] ?? '')) !== '' || trim((string) ($numbers[$i] ?? '')) !== '') {
                        $hasRevisionDoc = true;
                        break;
                    }
                }
                if (!$hasRevisionDoc || $fromDocNo === '') {
                    return back()->withInput()
                        ->with('error', 'Select the document being revised under Documents for Revision (DCN) before saving. That selection is required for revised registrations.');
                }
            }

            if ($lookupDocNo === '') {
                return back()->withInput()
                    ->with('error', 'You must enter a registered document number before revising it. Register it as a New Document first if it is not yet registered.');
            }

            if ($docNo === '') {
                return back()->withInput()
                    ->with('error', 'Document number is required for the revised registration.');
            }

            $result = self::findMatchingRegistrationRows($lookupDocNo, (int) $docTypeId, $subTypeId ? (int) $subTypeId : null);

            if (!$result['found']) {
                if (($result['reason'] ?? '') === 'not_registered') {
                    return back()->withInput()
                        ->with('error', 'Document "' . $lookupDocNo . '" is not registered. You must register it as a New Document first before revising it.');
                }

                return back()->withInput()
                    ->with('error', self::mismatchErrorMessageFromRow($lookupDocNo, $result));
            }

            $requestedRev = self::resolveReviseNo($request);
            // Family-wide: Rev 2 on an older renumbered doc_no still occupies Rev 2 for the tip.
            $visibleIds = RegisterQueryHelper::visibleRequestIds();
            $takenFamilyRevs = RegisterQueryHelper::familyReviseNumbers(
                $docNo,
                (int) $docTypeId,
                $subTypeId ? (int) $subTypeId : null,
                $visibleIds
            );
            if (in_array($requestedRev, $takenFamilyRevs, true)) {
                $suggested = $takenFamilyRevs !== [] ? (max($takenFamilyRevs) + 1) : ($requestedRev + 1);

                return back()->withInput()
                    ->with(
                        'error',
                        'Revision ' . $requestedRev . ' is taken. Use Rev ' . $suggested . '.'
                    );
            }

            // Exact (doc_no, revise_no) safety net when family walk is empty.
            $newFamily = self::findMatchingRegistrationRows($docNo, (int) $docTypeId, $subTypeId ? (int) $subTypeId : null);
            if ($newFamily['found'] && $takenFamilyRevs === []) {
                $matchingIds = $newFamily['matches']->pluck('id');
                $dupQuery = DB::table('dcs_masterlist_registration')
                    ->whereIn('request_id', $matchingIds)
                    ->where('doc_no', $docNo)
                    ->where('revise_no', $requestedRev);
                if (Schema::hasColumn('dcs_masterlist_registration', 'revision_status')) {
                    $dupQuery->whereIn('revision_status', ['latest', 'obsolete']);
                }
                if ($dupQuery->exists()) {
                    return back()->withInput()
                        ->with('error', 'Revision ' . $requestedRev . ' for document "' . $docNo . '" already exists. Please use a different revision number.');
                }
            }
        }

        if ($redirect = self::rejectInactiveOfficeIds($request)) {
            return $redirect;
        }

        if ($redirect = self::rejectDuplicateDrfNo($request)) {
            return $redirect;
        }

        if ($mode === 'new') {
            $request->validate([
                'doc_type_id' => 'required|integer|exists:dcs_doc_types,id',
                'version_id' => 'required|integer|exists:dcs_version_type,id',
                'approval_status' => $saveAsDraft ? 'nullable|in:applicable,not_applicable' : 'required|in:applicable,not_applicable',
                'masterlistRevisionNo' => 'nullable|integer|min:0',
            ]);
        }

        $request->validate(array_merge([
            'doc_type_id' => 'required|integer|exists:dcs_doc_types,id',
            'version_id' => 'required|integer|exists:dcs_version_type,id',
            'approval_status' => $saveAsDraft ? 'nullable|in:applicable,not_applicable' : 'required|in:applicable,not_applicable',
        ], self::scanFileRules()));

        $subType = self::dcsDocType($request->sub_type_id);
        $isSyllabi = self::isSyllabiLikeSubTypeRow($subType);
        $allowsRevision = self::effectiveAllowsRevision($request->doc_type_id, $request->sub_type_id);
        if (! empty($officeDcnRevision)) {
            $allowsRevision = true;
            $mode = 'revised';
            $revisedVersionId = self::revisedVersionTypeId();
            $request->merge([
                'registration_mode' => 'revised',
                'version_id' => $revisedVersionId ?: $request->input('version_id'),
            ]);
        }
        if ($mode === 'recurring') {
            $allowsRevision = true;
        }

        if ($mode === 'recurring' && $isSyllabi && ! $saveAsDraft && $recurSourceRequestId > 0) {
            $recurSyl = RegisterQueryHelper::recurringSyllabiContextForRequest($recurSourceRequestId);
            if ($recurSyl !== null) {
                if (! empty($recurSyl['missing_next_school_year_message'])) {
                    return back()->withInput()->with('error', (string) $recurSyl['missing_next_school_year_message']);
                }
                $expectedCollegeId = (int) ($recurSyl['college_id'] ?? 0);
                $expectedCourseType = trim((string) ($recurSyl['course_type'] ?? ''));
                $expectedSemesterId = (int) ($recurSyl['semester_id'] ?? 0);
                $expectedNextSyId = (int) ($recurSyl['next_school_year_id'] ?? 0);

                if ($expectedCollegeId > 0 && (int) $request->input('college_id', 0) !== $expectedCollegeId) {
                    $cName = (string) ($recurSyl['college_name'] ?: 'the previously registered college');

                    return back()->withInput()->with('error', "Recurring Syllabi / TOS must use the same college ({$cName}).");
                }
                if ($expectedCourseType !== '' && trim((string) $request->input('course_type', '')) !== $expectedCourseType) {
                    return back()->withInput()->with('error', "Recurring Syllabi / TOS must use the same course type ({$expectedCourseType}).");
                }
                if ($expectedSemesterId > 0 && (int) $request->input('semester_id', 0) !== $expectedSemesterId) {
                    $sName = (string) ($recurSyl['semester_name'] ?: 'the previously registered semester');

                    return back()->withInput()->with('error', "Recurring Syllabi / TOS must use the same semester ({$sName}).");
                }
                if ($expectedNextSyId > 0 && (int) $request->input('school_year_id', 0) !== $expectedNextSyId) {
                    $nextLabel = (string) ($recurSyl['next_school_year'] ?: $recurSyl['expected_next_school_year'] ?: 'the next school year');

                    return back()->withInput()->with('error', "Recurring Syllabi / TOS must advance to the next school year (S/Y {$nextLabel}).");
                }
            }
        }

        if ($redirect = self::rejectDuplicateSyllabiContext($request)) {
            return $redirect;
        }
        if (! $saveAsDraft) {
            if ($redirect = self::validateSyllabiLikeRequestRows($request)) {
                return $redirect;
            }
        }
        if ($redirect = self::validateCheckedSections($request)) {
            return $redirect;
        }
        if ($redirect = self::validateMasterlistHasData($request, requireScan: false)) {
            return $redirect;
        }

        if ($saveAsDraft && RegisterQueryHelper::supportsDrafts()) {
            $draftDocNo = trim((string) $request->input('masterlistDocNo', ''));
            $draftSubTypeId = $request->input('sub_type_id') ? (int) $request->input('sub_type_id') : null;
            $draftContext = $isSyllabi ? self::syllabiDraftContext($request) : null;
            $existingDraftId = $draftDocNo !== ''
                ? RegisterQueryHelper::findExistingDraftRequestId(
                    $draftDocNo,
                    (int) $request->input('doc_type_id'),
                    $draftSubTypeId,
                    0,
                    $draftContext
                )
                : null;
            if ($existingDraftId) {
                RegisterUpdateHelper::collapseDuplicateDrafts($existingDraftId);
                $existingDraftId = RegisterQueryHelper::findExistingDraftRequestId(
                    $draftDocNo,
                    (int) $request->input('doc_type_id'),
                    $draftSubTypeId,
                    0,
                    $draftContext
                ) ?: $existingDraftId;

                return RegisterUpdateHelper::update($request, $existingDraftId);
            }
        }

        if ($mode === 'new' && $allowsRevision) {
            $docNo = $request->input('masterlistDocNo');
            $docTypeId = (int) $request->input('doc_type_id');
            $subTypeId = $request->input('sub_type_id');

            if ($docNo) {
                $result = self::findMatchingRegistrationRows($docNo, $docTypeId, $subTypeId ? (int) $subTypeId : null);

                if ($result['found']) {
                    // Ignore other drafts — only published (or non-draft) rows block a new registration.
                    $publishedMatches = $result['matches'];
                    if (RegisterQueryHelper::supportsDrafts()) {
                        $publishedMatches = $publishedMatches->filter(fn ($row) => empty($row->is_draft))->values();
                    }
                    if ($publishedMatches->isNotEmpty()
                        && ! $request->boolean('insert_shift_confirmed')
                        && ! $request->boolean('allow_duplicate_doc_no')) {
                        $latest = DB::table('dcs_masterlist_registration')
                            ->whereIn('request_id', $publishedMatches->pluck('id'))
                            ->where('doc_no', $docNo)
                            ->orderByDesc('revise_no')
                            ->first();

                        return back()->withInput()
                            ->with(
                                'error',
                                'Document "' . $docNo . '" is already registered (Rev ' . ($latest->revise_no ?? 0) . '). Please use Revised Registration to create a new revision.'
                            );
                    }
                }
            }
        }

        DB::beginTransaction();

        if ($mode === 'recurring' && ! $saveAsDraft) {
            self::supersedeLatestForRecur($request);
        }

        $uploadedFiles = [];
        $filesToDelete = [];

        try {
            $now = now();
            $userId = auth()->id();

            // Serialize concurrent registrations of the same office intake.
            $intakeLockError = OfficeIntakeHelper::lockAndAssertIntakeNotRegistered($request);
            if ($intakeLockError !== null) {
                DB::rollBack();

                return self::draftErrorResponse($request, $intakeLockError);
            }

            if ($mode === 'new' && ! $saveAsDraft && $request->boolean('insert_shift_confirmed')) {
                $request->merge([
                    'insert_shift_doc_no' => trim((string) (
                        $request->input('insert_shift_doc_no')
                        ?: $request->input('masterlistDocNo')
                        ?: $request->input('doc_no')
                        ?: ''
                    )),
                ]);
                $shift = \App\Helpers\DocumentNumberSeriesHelper::applyInsertShift($request);
                if (empty($shift['ok'])) {
                    DB::rollBack();

                    return self::draftErrorResponse(
                        $request,
                        $shift['error'] ?? 'Could not renumber the selected document(s).'
                    );
                }

                $freedDocNo = trim((string) $request->input('insert_shift_doc_no', ''));
                $reviseNo = (int) self::resolveReviseNo($request, 0);
                if ($freedDocNo !== ''
                    && $allowsRevision
                    && Schema::hasColumn('dcs_masterlist_registration', 'allows_revision')
                ) {
                    $stillTaken = DB::table('dcs_masterlist_registration')
                        ->whereRaw('LOWER(TRIM(doc_no)) = ?', [mb_strtolower($freedDocNo)])
                        ->where('revise_no', $reviseNo)
                        ->where('doc_type_id', (int) $request->input('doc_type_id'))
                        ->where('allows_revision', true)
                        ->when(
                            Schema::hasColumn('dcs_masterlist_registration', 'revision_status'),
                            fn ($q) => $q->where('revision_status', 'latest')
                        )
                        ->exists();
                    if ($stillTaken) {
                        DB::rollBack();

                        return self::draftErrorResponse(
                            $request,
                            'That document number is still used by another registration. Select every tip registration on this number to renumber, or choose Register another copy.'
                        );
                    }
                }
            }

            $requestRow = [
                'version_id' => $request->version_id,
                'doc_type_id' => $request->doc_type_id,
                'sub_type_id' => $request->sub_type_id ?: null,
                'approval_status' => $request->input('approval_status', 'not_applicable') ?: 'not_applicable',
                'is_draft' => RegisterQueryHelper::supportsDrafts() ? $saveAsDraft : null,
                'created_by' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            // Client rule: every registered document needs appraisal.
            if (Schema::hasColumn('dcs_document_requests', 'appraisal_opt_in')) {
                $requestRow['appraisal_opt_in'] = ! $saveAsDraft && (string) $request->input('open_appraisal') === '1';
            }
            $isMutedBackfill = \App\Services\DcsGovernanceService::isClientNotificationsMuted();
            $hasOfficeIntakeOrigin = (
                in_array((string) $request->input('office_intake_type'), ['drf', 'dcn'], true)
                && (int) $request->input('office_intake_id') > 0
            ) || (int) $request->input('form_request_id') > 0;
            $liveDistributionBypass = (string) $request->input('live_distribution') === '1'
                || ($hasOfficeIntakeOrigin && (string) $request->input('live_distribution_present') !== '1');
            $isHistoricalBackfill = $isMutedBackfill && ! $liveDistributionBypass;
            if (\App\Services\DcsGovernanceService::ensureHistoricalBackfillColumn()) {
                $requestRow['is_historical_backfill'] = $isHistoricalBackfill;
            }
            $requestId = DB::table('dcs_document_requests')->insertGetId(array_filter($requestRow, fn ($v) => $v !== null));

            $docTypeId = $request->doc_type_id;
            $checkedChecklists = self::withRequiredMasterlistChecklist(
                array_map('intval', $request->input('checklists', []))
            );

            if (in_array(1, $checkedChecklists, true)) {
                $drfFile = null;
                if ($request->hasFile('drfFile')) {
                    $drfFile = self::storeDcsScanUpload(
                        $request->file('drfFile'),
                        $uploadedFiles,
                        'drf',
                        self::buildScanBasename($request, 'DRF', $request->input('drfDate'))
                    );
                }

                $drfOfficeIds = array_values(array_filter($request->input('drfSourceUnit', [])));
                $drfNoNorm = trim((string) ($request->drfNo ?? ''));
                if ($drfNoNorm !== '') {
                    if (DB::connection()->getDriverName() === 'pgsql') {
                        DB::statement('SELECT pg_advisory_xact_lock(41011, hashtext(?))', [mb_strtolower($drfNoNorm)]);
                    }
                    if (DocumentNumberSeriesHelper::formNumberTaken('drf', $drfNoNorm)) {
                        DB::rollBack();
                        foreach ($uploadedFiles as $file) {
                            DocumentStorageService::deleteDcsScan($file);
                        }

                        return self::draftErrorResponse(
                            $request,
                            "DRF No. \"{$drfNoNorm}\" is already used by another registration. Please refresh the DRF number and try again.",
                            422
                        );
                    }
                }

                $drfId = DB::table('dcs_document_request_form')->insertGetId(array_merge([
                    'request_id' => $requestId,
                    'drf_no' => $request->drfNo,
                    'drf_date' => $request->drfDate,
                    'drf_receipt_date' => $request->drfReceiptDate,
                    'drf_receipt_time' => $request->drfTime,
                    'doc_title' => self::syncedDocTitle($request) ?: $request->drfTitle,
                    'created_by' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], self::dcsScanFields('dcs_document_request_form', 'scanned_drf', $drfFile)));

                $drfOfficeRows = [];
                foreach ($drfOfficeIds as $officeId) {
                    $id = (int) $officeId;
                    if ($id <= 0) {
                        continue;
                    }
                    $drfOfficeRows[] = [
                        'document_request_form_id' => $drfId,
                        'office_id' => $id,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                self::insertRows('dcs_drf_offices', $drfOfficeRows);
            }

            if (in_array(2, $checkedChecklists, true) && $allowsRevision) {
                $dcnFile = null;
                if ($request->hasFile('dcnFile')) {
                    $dcnFile = self::storeDcsScanUpload(
                        $request->file('dcnFile'),
                        $uploadedFiles,
                        'dcn',
                        self::buildScanBasename($request, 'DCN', $request->input('noticeDate'))
                    );
                }

                $dcnOfficeIds = array_values(array_filter($request->input('dcnSourceUnit', [])));
                $dcnNoNorm = trim((string) ($request->dcnNumber ?? ''));
                if ($dcnNoNorm !== '') {
                    if (DB::connection()->getDriverName() === 'pgsql') {
                        DB::statement('SELECT pg_advisory_xact_lock(41012, hashtext(?))', [mb_strtolower($dcnNoNorm)]);
                    }
                    if (DocumentNumberSeriesHelper::formNumberTaken('dcn', $dcnNoNorm)) {
                        DB::rollBack();
                        foreach ($uploadedFiles as $file) {
                            DocumentStorageService::deleteDcsScan($file);
                        }

                        return self::draftErrorResponse(
                            $request,
                            "DCN No. \"{$dcnNoNorm}\" is already used by another registration. Please refresh the DCN number and try again.",
                            422
                        );
                    }
                }

                $dcnRow = array_merge([
                    'request_id' => $requestId,
                    'dcn_no' => $request->dcnNumber,
                    'dcn_date' => $request->noticeDate,
                    'dcn_receipt_date' => $request->receiptDate,
                    'dcn_receipt_time' => $request->receiptTime,
                    'created_by' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], self::dcsScanFields('dcs_document_change_notice', 'scanned_dcn', $dcnFile));
                if (Schema::hasColumn('dcs_document_change_notice', 'brief_purpose')) {
                    $dcnRow['brief_purpose'] = $request->dcnJustification;
                }
                $dcnId = DB::table('dcs_document_change_notice')->insertGetId($dcnRow);
                self::saveDcnOfficesById($dcnId, $dcnOfficeIds);

                if ($request->has('documentTitle') || $request->has('documentNo')) {
                    $titles = $request->documentTitle ?? [];
                    $numbers = $request->documentNo ?? [];
                    $totalRows = max(count($titles), count($numbers));
                    $revisionHasPurpose = Schema::hasColumn('dcs_doc_revision', 'brief_purpose');
                    $revRows = [];

                    for ($i = 0; $i < $totalRows; $i++) {
                        $title = $titles[$i] ?? null;
                        $docNo = $numbers[$i] ?? null;
                        if (empty($title) && empty($docNo)) {
                            continue;
                        }

                        $revPath = self::resolveRevisionScannedCopyPath($request, $i, $uploadedFiles);
                        $revRow = array_merge([
                            'dcn_id' => $dcnId,
                            'title' => $title,
                            'document_no' => $docNo,
                            'effectivity_date' => $request->effectiveDate[$i] ?? null,
                            'revision_no' => $request->revisionNo[$i] ?? null,
                            'created_at' => $now,
                        ], self::dcsScanFields('dcs_doc_revision', 'scanned_copy', $revPath));
                        if ($revisionHasPurpose) {
                            $revRow['brief_purpose'] = $request->revisionPurpose[$i] ?? null;
                        }
                        $revRows[] = $revRow;
                    }
                    self::insertRows('dcs_doc_revision', $revRows);
                }
            }

            if (in_array(3, $checkedChecklists, true) && !$isSyllabi) {
                $masterlistFile = null;
                if ($request->hasFile('uploadScannedCopy')) {
                    $masterlistFile = self::storeDcsScanUpload(
                        $request->file('uploadScannedCopy'),
                        $uploadedFiles,
                        'masterlist',
                        self::buildScanBasename($request, 'DOC', $request->input('masterlistEffectivityDate')),
                        self::dccContextFromRequest($request, 'masterlist', ! $saveAsDraft)
                    );
                    $uploadedFiles[] = $masterlistFile;
                }

                $masterlistTimeSpent = null;
                if ($request->filled('masterlistTimeSpent') && is_numeric($request->masterlistTimeSpent) && $request->masterlistTimeSpent >= 0) {
                    $masterlistTimeSpent = intval($request->masterlistTimeSpent);
                }

                $originator = self::resolveOriginator($request->masterlistOriginator);
                $masterlistRow = array_merge([
                    'request_id' => $requestId,
                    'doc_type_id' => $docTypeId,
                    'doc_no' => $request->masterlistDocNo,
                    'doc_receipt_date' => $request->masterlistReceiptDate,
                    'doc_receipt_time' => $request->masterlistReceiptTime,
                    'doc_registered_date' => $request->masterlistRegisteredDate,
                    'doc_registered_time' => $request->masterlistRegisteredTime,
                    'time_spent' => $masterlistTimeSpent,
                    'doc_title' => self::syncedDocTitle($request) ?: $request->masterlistDocTitle,
                    'effectivity_date' => $request->masterlistEffectivityDate,
                    'revise_no' => self::resolveReviseNo($request),
                    'no_pages' => $request->masterlistNoOfPages,
                    'deadline' => self::masterlistDeadlineValue($request),
                    'created_by' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], self::dcsScanFields('dcs_masterlist_registration', 'scanned_masterlist', $masterlistFile));
                self::applyMasterlistOriginalName($masterlistRow, $request);
                if (RegisterQueryHelper::supportsRevisionStatus()) {
                    // DCS statuses are latest | obsolete only. Drafts use obsolete + is_draft
                    // so they stay out of the live unique index and inventory listings.
                    $masterlistRow['revision_status'] = $saveAsDraft ? 'obsolete' : 'latest';
                }
                self::applyAllowsRevisionToMasterlistRow(
                    $masterlistRow,
                    $allowsRevision && ! $request->boolean('allow_duplicate_doc_no')
                );
                if (Schema::hasColumn('dcs_masterlist_registration', 'originator_id')) {
                    $masterlistRow['originator_id'] = $originator['originator_id'];
                }
                if (Schema::hasColumn('dcs_masterlist_registration', 'originator_name')) {
                    $masterlistRow['originator_name'] = $originator['originator_name'];
                }
                if (Schema::hasColumn('dcs_masterlist_registration', 'originator_account_id')) {
                    $masterlistRow['originator_account_id'] = RegisterQueryHelper::resolveOriginatorAccountIdForName($originator['originator_name']);
                }
                $keywordVal = $request->keywords ?? $request->briefPurpose;
                if (Schema::hasColumn('dcs_masterlist_registration', 'keywords')) {
                    $masterlistRow['keywords'] = $keywordVal;
                }
                if (Schema::hasColumn('dcs_masterlist_registration', 'masterlist_note')) {
                    $mlNote = trim((string) $request->input('masterlistNote', ''));
                    $masterlistRow['masterlist_note'] = $mlNote !== '' ? mb_substr($mlNote, 0, 255) : null;
                }
                self::applyRelatedStackGroup($masterlistRow, $request);
                if ($mode === 'revised' && Schema::hasColumn('dcs_masterlist_registration', 'revised_from_doc_no')) {
                    $fromDocNo = self::resolveRevisedFromDocNo(
                        $request,
                        trim((string) $request->masterlistDocNo),
                        (int) $docTypeId,
                        $request->sub_type_id ? (int) $request->sub_type_id : null
                    );
                    if ($fromDocNo) {
                        $masterlistRow['revised_from_doc_no'] = $fromDocNo;
                    }
                }
                self::applyRecurRevisedFrom($masterlistRow, $request, $mode);
                $masterlistId = DB::table('dcs_masterlist_registration')->insertGetId($masterlistRow);

                self::saveOriginsFromOfficeIds($masterlistId, $request->input('masterlistOfficeIds', []));
                $relatedIds = array_filter(array_map('intval', $request->input('relatedDocumentIds', [])));
                self::saveRelatedDocumentIds($masterlistId, $relatedIds);
                self::syncMasterlistOriginators((int) $masterlistId, $request->masterlistOriginator);
                self::syncMasterlistKeywords((int) $masterlistId, $keywordVal);
            }

            if (in_array(3, $checkedChecklists, true) && $isSyllabi) {
                $totalPages = 0;
                if ($request->has('syllabiNoPages')) {
                    $totalPages = array_sum(
                        array_filter($request->syllabiNoPages, fn ($p) => is_numeric($p) && $p > 0)
                    );
                }

                $masterlist = DB::table('dcs_masterlist_registration')->where('request_id', $requestId)->first();
                $masterlistFile = $masterlist ? $masterlist->scanned_masterlist : null;

                if ($request->hasFile('uploadScannedCopy')) {
                    if ($masterlistFile) {
                        $filesToDelete[] = $masterlistFile;
                    }
                    $masterlistFile = self::storeDcsScanUpload(
                        $request->file('uploadScannedCopy'),
                        $uploadedFiles,
                        'masterlist',
                        self::buildScanBasename($request, 'DOC', $request->input('masterlistEffectivityDate')),
                        self::dccContextFromRequest($request, 'masterlist', ! $saveAsDraft)
                    );
                    $uploadedFiles[] = $masterlistFile;
                }

                $masterlistTimeSpent = null;
                if ($request->filled('masterlistTimeSpent') && is_numeric($request->masterlistTimeSpent) && $request->masterlistTimeSpent >= 0) {
                    $masterlistTimeSpent = intval($request->masterlistTimeSpent);
                }

                $originator = self::resolveOriginator($request->masterlistOriginator);
                $masterlistData = [
                    'doc_type_id' => $docTypeId,
                    'doc_no' => $request->masterlistDocNo,
                    'doc_title' => $request->syllabiDocTitle ?: $request->masterlistDocTitle,
                    'doc_receipt_date' => $request->masterlistReceiptDate,
                    'doc_receipt_time' => $request->masterlistReceiptTime,
                    'doc_registered_date' => $request->masterlistRegisteredDate,
                    'doc_registered_time' => $request->masterlistRegisteredTime,
                    'time_spent' => $masterlistTimeSpent,
                    'effectivity_date' => $request->masterlistEffectivityDate,
                    'deadline' => self::masterlistDeadlineValue($request),
                    'revise_no' => self::resolveReviseNo($request),
                    'no_pages' => $totalPages,
                    'updated_at' => $now,
                ];
                $masterlistData = array_merge(
                    $masterlistData,
                    self::dcsScanFields('dcs_masterlist_registration', 'scanned_masterlist', $masterlistFile)
                );
                self::applyMasterlistOriginalName($masterlistData, $request);
                if (RegisterQueryHelper::supportsRevisionStatus()) {
                    $masterlistData['revision_status'] = $saveAsDraft ? 'obsolete' : 'latest';
                }
                self::applyAllowsRevisionToMasterlistRow(
                    $masterlistData,
                    $allowsRevision && ! $request->boolean('allow_duplicate_doc_no')
                );
                if (Schema::hasColumn('dcs_masterlist_registration', 'originator_id')) {
                    $masterlistData['originator_id'] = $originator['originator_id'];
                }
                if (Schema::hasColumn('dcs_masterlist_registration', 'masterlist_note')) {
                    $mlNote = trim((string) $request->input('masterlistNote', ''));
                    $masterlistData['masterlist_note'] = $mlNote !== '' ? mb_substr($mlNote, 0, 255) : null;
                }
                if (Schema::hasColumn('dcs_masterlist_registration', 'originator_name')) {
                    $masterlistData['originator_name'] = $originator['originator_name'];
                }
                if (Schema::hasColumn('dcs_masterlist_registration', 'originator_account_id')) {
                    $masterlistData['originator_account_id'] = RegisterQueryHelper::resolveOriginatorAccountIdForName($originator['originator_name']);
                }
                $keywordVal = $request->keywords ?? $request->briefPurpose;
                if (Schema::hasColumn('dcs_masterlist_registration', 'keywords')) {
                    $masterlistData['keywords'] = $keywordVal;
                }
                self::applyRelatedStackGroup($masterlistData, $request);
                if ($mode === 'revised' && Schema::hasColumn('dcs_masterlist_registration', 'revised_from_doc_no')) {
                    $fromDocNo = self::resolveRevisedFromDocNo(
                        $request,
                        trim((string) $request->masterlistDocNo),
                        (int) $docTypeId,
                        $request->sub_type_id ? (int) $request->sub_type_id : null
                    );
                    if ($fromDocNo) {
                        $masterlistData['revised_from_doc_no'] = $fromDocNo;
                    }
                }
                self::applyRecurRevisedFrom($masterlistData, $request, $mode);

                if ($masterlist) {
                    DB::table('dcs_masterlist_registration')->where('id', $masterlist->id)->update($masterlistData);
                    $masterlistId = $masterlist->id;
                } else {
                    $masterlistId = DB::table('dcs_masterlist_registration')->insertGetId(array_merge($masterlistData, [
                        'request_id' => $requestId,
                        'created_by' => $userId,
                        'created_at' => $now,
                    ]));
                }

                DB::table('dcs_masterlist_source_offices')->where('masterlist_id', $masterlistId)->delete();
                self::saveOriginsFromOfficeIds($masterlistId, $request->input('masterlistOfficeIds', []));

                $relatedIds = array_filter(array_map('intval', $request->input('relatedDocumentIds', [])));
                self::saveRelatedDocumentIds($masterlistId, $relatedIds);
                self::syncMasterlistOriginators((int) $masterlistId, $request->masterlistOriginator);
                self::syncMasterlistKeywords((int) $masterlistId, $keywordVal);

                self::saveSyllabiRowsFromRequest($requestId, $request, $uploadedFiles);
            }

            if (in_array(4, $checkedChecklists, true)) {
                $retrievalId = DB::table('dcs_document_retrieval')->insertGetId([
                    'request_id' => $requestId,
                    'created_by' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                if ($request->has('retrievalOffice')) {
                    $validRetrievalOffices = self::existingOfficeIdSet((array) $request->retrievalOffice);
                    $retrievalHasStatus = Schema::hasColumn('dcs_retrieval_offices', 'retrieval_status');
                    $retrievalHasDate = Schema::hasColumn('dcs_retrieval_offices', 'retrieval_date');
                    $retrievalHasTime = Schema::hasColumn('dcs_retrieval_offices', 'retrieval_time');
                    $retrievalRows = [];
                    foreach ($request->retrievalOffice as $i => $officeId) {
                        $id = (int) $officeId;
                        if ($id <= 0 || ! isset($validRetrievalOffices[$id])) {
                            continue;
                        }
                        $retrievalOfficeRow = [
                            'retrieval_id' => $retrievalId,
                            'office_id' => $id,
                            'copies' => $request->retrievalCopies[$i] ?? 1,
                            'retrieval_status' => $retrievalHasStatus
                                ? ($request->input('retrievalStatus')[$i] ?? 'pending')
                                : null,
                        ];
                        if ($retrievalHasDate) {
                            $retrievalOfficeRow['retrieval_date'] = $request->input('retrievalOfficeDate')[$i] ?? null;
                        }
                        if ($retrievalHasTime) {
                            $retrievalOfficeRow['retrieval_time'] = $request->input('retrievalOfficeTime')[$i] ?? null;
                        }
                        $retrievalRows[] = $retrievalOfficeRow;
                    }
                    self::insertRows('dcs_retrieval_offices', $retrievalRows);
                }
            }

            if (in_array(5, $checkedChecklists, true)) {
                $distFile = null;
                if ($request->hasFile('scanneddist')) {
                    $distFile = self::storeDcsScanUpload(
                        $request->file('scanneddist'),
                        $uploadedFiles,
                        'distribution',
                        self::buildScanBasename($request, 'D&R', $request->input('distributionFormDate') ?: $request->input('distributionDate'))
                    );
                }

                $distTimeSpent = null;
                if ($request->filled('distributionTimeSpent') && is_numeric($request->distributionTimeSpent) && $request->distributionTimeSpent >= 0) {
                    $distTimeSpent = intval($request->distributionTimeSpent);
                }

                $distRow = array_merge([
                    'request_id' => $requestId,
                    'doc_distribution_date_actual' => $request->distributionDate,
                    'doc_distribution_time_actual' => $request->distributionTime,
                    'doc_distribution_date_file' => $request->distributionFormDate,
                    'doc_distribution_time_file' => $request->distributionFormTime,
                    'time_spent' => $distTimeSpent,
                    'remarks' => $request->distributionRemarks,
                    'created_by' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], self::dcsScanFields('dcs_document_distribution', 'scanned_distribution', $distFile));
                $distributionId = DB::table('dcs_document_distribution')->insertGetId($distRow);

                if ($request->has('distOffice')) {
                    self::saveDistributionOffices($distributionId, $request);
                }
            }

            if ($request->approval_status === 'applicable' && $request->filled('approvalBody')) {
                DB::table('dcs_approval_records')->insert([
                    'request_id' => $requestId,
                    'approval_body_id' => $request->approvalBody,
                    'approval_date' => $request->approvalDate,
                    'approval_no' => $request->approvalNo,
                ]);
            }

            $savedMl = DB::table('dcs_masterlist_registration')->where('request_id', $requestId)->first();
            if ($savedMl && ! $saveAsDraft && $mode === 'recurring') {
                // Recur already superseded the selected latest. Do not let the
                // family tip rewrite turn that row back into Latest.
                self::supersedeLatestForRecur($request, (int) $savedMl->id);
                if (RegisterQueryHelper::supportsRevisionStatus()) {
                    DB::table('dcs_masterlist_registration')
                        ->where('id', (int) $savedMl->id)
                        ->update(['revision_status' => 'latest', 'updated_at' => now()]);
                }
            } elseif ($savedMl && ! $saveAsDraft) {
                $rowAllowsRevision = RegisterQueryHelper::supportsAllowsRevisionColumn()
                    ? (bool) ($savedMl->allows_revision ?? true)
                    : $allowsRevision;

                if ($rowAllowsRevision) {
                    self::syncRevisionStatusForMasterlist((int) $savedMl->id);

                    // Re-assert tip = max revise_no across the whole renumber family.
                    self::promoteLatestForDoc(
                        trim((string) $savedMl->doc_no),
                        (int) $docTypeId,
                        $request->sub_type_id ? (int) $request->sub_type_id : null
                    );
                } elseif (RegisterQueryHelper::supportsRevisionStatus()) {
                    DB::table('dcs_masterlist_registration')
                        ->where('id', $savedMl->id)
                        ->update(['revision_status' => 'latest', 'revise_no' => 0, 'updated_at' => now()]);
                }

                if ($mode === 'revised') {
                    self::obsoleteSelectedRevisionSources(
                        $request,
                        (int) $requestId,
                        trim((string) ($savedMl->doc_no ?? ''))
                    );
                    // Source obsolescence can clear the tip when gap-filling a lower
                    // revise_no (e.g. register Rev 0 while Rev 2 already exists).
                    // Re-assert tip = max revise_no in the family.
                    if ($rowAllowsRevision) {
                        self::promoteLatestForDoc(
                            trim((string) $savedMl->doc_no),
                            (int) $docTypeId,
                            $request->sub_type_id ? (int) $request->sub_type_id : null
                        );
                    }
                }
            }

            DB::commit();
            RegisterQueryHelper::bumpDocumentListCache();

            foreach ($filesToDelete as $file) {
                if ($file) {
                    DocumentStorageService::deleteDcsScan($file);
                }
            }

            if (! $saveAsDraft) {
                try {
                    self::syncSavedScanNamesAfterCommit($request, (int) $requestId);
                } catch (\Throwable $e) {
                    \Log::warning('Scan rename after register skipped: '.$e->getMessage());
                }
            }

            if (! self::isAutosaveRequest($request) && RegisterEditHistoryHelper::tableReady()) {
                RegisterEditHistoryHelper::recordBaseline(
                    (int) $requestId,
                    RegisterEditHistoryHelper::snapshot((int) $requestId),
                    $saveAsDraft ? 'draft' : 'register'
                );
            }

            $savedLabel = trim(
                (!empty($savedMl?->doc_no) ? (string) $savedMl->doc_no : '')
                . (isset($savedMl?->revise_no) ? ' (Rev ' . $savedMl->revise_no . ')' : '')
                . (!empty($savedMl?->doc_title) ? (!empty($savedMl?->doc_no) || isset($savedMl?->revise_no) ? ': ' : '') . $savedMl->doc_title : '')
            );
            RegisterPersistHelper::logAdminChange(
                ($saveAsDraft ? 'Saved draft' : 'Registered document')
                . ($savedLabel !== '' ? ' — ' . $savedLabel : '')
            );

            \App\Services\DcsAuditService::log(
                $saveAsDraft ? 'register.draft' : 'register.create',
                'register',
                (int) $requestId,
                null,
                [
                    'doc_no' => $savedMl->doc_no ?? null,
                    'revise_no' => $savedMl->revise_no ?? null,
                    'is_draft' => $saveAsDraft,
                ]
            );

            $docNo = trim((string) ($savedMl->doc_no ?? ''));
            $docTitle = trim((string) ($savedMl->doc_title ?? ''));
            $revisedFrom = '';
            if ($savedMl && Schema::hasColumn('dcs_masterlist_registration', 'revised_from_doc_no')) {
                $revisedFrom = trim((string) ($savedMl->revised_from_doc_no ?? ''));
            }
            $pending = OfficeIntakeHelper::pendingRegisterIntake($request);
            $explicit = OfficeIntakeHelper::explicitRegisterIntake($request);
            $explicitMatch = $explicit
                && $pending
                && $explicit['type'] === $pending['type']
                && (int) $explicit['id'] === (int) $pending['id'];

            // Notify the office that created this My DRF / My DCN form when this
            // save is that form (Proceed to Registration). A document the admin
            // creates with only a DRF or DCN source unit has no pending intake,
            // so those offices are not notified. Link/close only when the form
            // posts office_intake_id — never a leftover Proceed cookie alone.
            $submitterOfficeCodes = [];
            $holdForAppraisal = (string) $request->input('open_appraisal') === '1';            if ($explicitMatch && $pending && in_array($pending['type'], ['drf', 'dcn'], true) && $pending['id'] > 0) {
                if ($saveAsDraft) {
                    OfficeIntakeHelper::linkIntakeToRegistrationRequest(
                        $pending['type'],
                        (int) $pending['id'],
                        (int) $requestId
                    );
                } else {
                    // Explicit office_intake_id skips title/doc-no identity match —
                    // syllabi pack titles differ from the office request title.
                    $submitterOfficeCodes = OfficeIntakeHelper::closePendingIntakeForRegistration(
                        $pending['type'],
                        (int) $pending['id'],
                        (int) $requestId,
                        $docNo,
                        $docTitle !== '' ? $docTitle : null,
                        $revisedFrom !== '' ? $revisedFrom : null,
                        false,
                        false
                    );
                }
            }

            $formReqId = (int) $request->input('form_request_id', 0);
            if ($formReqId > 0) {
                if ($saveAsDraft) {
                    \App\Helpers\FormLogbookRequestHelper::linkToDraftRegistration($formReqId, (int) $requestId);
                } else {
                    \App\Helpers\FormLogbookRequestHelper::markCompletedFromRegistration($formReqId, (int) $requestId, $docNo);
                }
            }
            if (! $saveAsDraft) {
                OfficeIntakeHelper::reconcileClaimedIntakesWithRegistrations();
                OfficeIntakeHelper::bumpOfficeInventoryCache();
            }

            if (! $saveAsDraft && $docNo !== '' && ! $holdForAppraisal) {
                $registrarName = RegisterQueryHelper::currentUserDisplayName();
                $revNo = isset($savedMl->revise_no) ? (int) $savedMl->revise_no : null;
                $actorOffice = RegisterQueryHelper::currentOfficeCode();
                $actorAccountId = (int) (auth()->id() ?? 0);
                $submitterSkipCodes = collect($submitterOfficeCodes)
                    ->map(fn ($c) => strtoupper(trim((string) $c)))
                    ->filter()
                    ->unique()
                    ->all();
                $masterlistSkipCodes = $submitterSkipCodes;
                if ($actorOffice) {
                    $masterlistSkipCodes[] = strtoupper(trim((string) $actorOffice));
                    $masterlistSkipCodes = array_values(array_unique($masterlistSkipCodes));
                }

                $distIds = array_values(array_unique(array_filter(array_map(
                    'intval',
                    (array) $request->input('distOffice', [])
                ))));
                $masterlistIds = array_values(array_unique(array_filter(array_map(
                    'intval',
                    (array) $request->input('masterlistOfficeIds', [])
                ))));
                $masterlistOnlyIds = array_values(array_diff($masterlistIds, $distIds));

                $notifyDocNo = $docNo;
                $notifyTitle = $docTitle !== '' ? $docTitle : null;
                $notifyRequestId = (int) $requestId;
                $savedRevStatus = RegisterQueryHelper::supportsRevisionStatus()
                    ? strtolower(trim((string) (DB::table('dcs_masterlist_registration')->where('request_id', $notifyRequestId)->orderByDesc('id')->value('revision_status') ?? 'latest')))
                    : 'latest';
                $isLatestRevision = $savedRevStatus === '' || $savedRevStatus === 'latest';

                $allowClientNotify = ! $isHistoricalBackfill;
                $bypassMute = $liveDistributionBypass;
                if ($isLatestRevision && $allowClientNotify) {
                    app()->terminating(function () use ($distIds, $masterlistOnlyIds, $masterlistSkipCodes, $actorAccountId, $registrarName, $notifyDocNo, $notifyTitle, $notifyRequestId, $revNo, $bypassMute) {
                        if (! $bypassMute && \App\Services\DcsGovernanceService::isClientNotificationsMuted()) {
                            return;
                        }
                        // Fail-safe: confirm the request committed cleanly, is not draft/deleted, and is still latest.
                        $reqRow = DB::table('dcs_document_requests')->where('id', $notifyRequestId)->first(['id', 'is_draft', 'deleted_at']);
                        if (! $reqRow || ! empty($reqRow->is_draft) || ! empty($reqRow->deleted_at)) {
                            return;
                        }
                        if (RegisterQueryHelper::supportsRevisionStatus()) {
                            $liveStatus = strtolower(trim((string) (DB::table('dcs_masterlist_registration')->where('request_id', $notifyRequestId)->orderByDesc('id')->value('revision_status') ?? 'latest')));
                            if ($liveStatus !== '' && $liveStatus !== 'latest') {
                                return;
                            }
                        }
                        foreach (DcsNotificationService::officeCodesFromIds($distIds) as $officeCode) {
                            DcsNotificationService::notifyDocumentDistributed(
                                $officeCode,
                                $notifyDocNo,
                                $notifyTitle,
                                $revNo,
                                $actorAccountId > 0 ? $actorAccountId : null,
                                $bypassMute
                            );
                        }

                        foreach (DcsNotificationService::officeCodesFromIds($masterlistOnlyIds) as $officeCode) {
                            if (in_array(strtoupper($officeCode), $masterlistSkipCodes, true)) {
                                continue;
                            }
                            DcsNotificationService::notifyDocumentRegistered(
                                $officeCode,
                                $registrarName,
                                $notifyDocNo,
                                $notifyRequestId,
                                $revNo,
                                $bypassMute
                            );
                        }
                    });
                }
            }

            $successMessage = $saveAsDraft
                ? 'Draft saved. Continue anytime from Document Registration → Drafts.'
                : 'Document registered successfully!';

            if ($saveAsDraft && self::isAutosaveRequest($request)) {
                return self::draftAutosaveSuccessResponse((int) $requestId, $successMessage);
            }

            if ($saveAsDraft) {
                $leaveTo = self::safeDraftLeaveRedirect($request->input('draft_leave_to'));
                if ($leaveTo) {
                    return redirect()->to($leaveTo)->with('success', $successMessage);
                }
            }

            $appraisalRedirect = \App\Services\RdpIntakeService::redirectToAdminAppraisal($request, (int) $requestId, $successMessage);
            if (! $saveAsDraft && $appraisalRedirect) {
                return $appraisalRedirect;
            }

            return redirect()->route('dcs.register.edit', $requestId)
                ->with('success', $successMessage);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            DB::rollBack();

            foreach ($uploadedFiles as $file) {
                DocumentStorageService::deleteDcsScan($file);
            }

            return self::draftErrorResponse(
                $request,
                'This DRF or DCN number was just used by another registration. Please refresh the form number and try again.',
                422
            );
        } catch (\Throwable $e) {
            DB::rollBack();

            foreach ($uploadedFiles as $file) {
                DocumentStorageService::deleteDcsScan($file);
            }

            $refId = uniqid('err_');
            Log::error("Document registration failed [{$refId}]: " . $e->getMessage());

            return self::draftErrorResponse(
                $request,
                'Failed to save document. Please try again. (ref: ' . $refId . ')',
                500
            );
        }
    }

    // =====================================================================
    // SECTION: DOC-TYPE / REVISION RULES — allows_revision, revised vs recur version ids
    // =====================================================================
    
    /**
     * Helper used for dcs doc type.
     */
    public static function dcsDocType(mixed $id): ?object
    {
        if (!$id) {
            return null;
        }

        return DB::table('dcs_doc_types')->where('id', (int) $id)->first();
    }

    /**
     * Tells whether is syllabi like sub type row — used for access and UI decisions.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function isSyllabiLikeSubTypeRow(?object $subType): bool
    {
        if (!$subType) {
            return false;
        }

        return RegisterQueryHelper::isSyllabiLikeName($subType->doc_type_name ?? null);
    }

    /**
     * Parses or normalizes values used by normalize syllabi year level.
     */
    public static function normalizeSyllabiYearLevel(mixed $year): ?string
    {
        $year = trim((string) $year);
        if ($year === '' || ! in_array($year, CourseTypeRules::allYearLevels(), true)) {
            return null;
        }

        return $year;
    }

    /**
     * Helper used for type blocks revision.
     */
    public static function typeBlocksRevision(?object $typeRow): bool
    {
        return ! RegisterQueryHelper::typeAllowsRevision($typeRow);
    }

    /**
     * Helper used for effective allows revision.
     */
    public static function effectiveAllowsRevision(mixed $docTypeId, mixed $subTypeId = null): bool
    {
        return RegisterQueryHelper::effectiveTypeAllowsRevision($docTypeId, $subTypeId);
    }

    /**
     * Office DCN registration (including a DRF created from that DCN) revises
     * the document the office already selected.
     */
    public static function pendingIntakeIsOfficeDcnRevision(\Illuminate\Http\Request $request): bool
    {
        if (! class_exists(\App\Helpers\OfficeIntakeHelper::class)) {
            return false;
        }

        $pending = \App\Helpers\OfficeIntakeHelper::pendingRegisterIntake($request);
        if (! $pending) {
            return false;
        }
        if (($pending['type'] ?? '') === 'dcn') {
            return true;
        }
        if (($pending['type'] ?? '') === 'drf') {
            return \App\Helpers\OfficeIntakeHelper::findSourceDcnIdForOfficeDrf((int) ($pending['id'] ?? 0)) !== null;
        }

        return false;
    }

    /**
     * Helper used for version id is revised.
     */
    public static function versionIdIsRevised(int $versionId): bool
    {
        if ($versionId < 1) {
            return false;
        }
        $name = strtolower((string) DB::table('dcs_version_type')->where('id', $versionId)->value('version_name'));

        return str_contains($name, 'revis');
    }

    /**
     * Helper used for version id is recur.
     */
    public static function versionIdIsRecur(int $versionId): bool
    {
        if ($versionId < 1) {
            return false;
        }
        $name = strtolower((string) DB::table('dcs_version_type')->where('id', $versionId)->value('version_name'));

        return str_contains($name, 'recur');
    }

    /**
     * Helper used for revised version type id.
     */
    public static function revisedVersionTypeId(): ?int
    {
        static $id = null;
        if ($id !== null) {
            return $id;
        }
        $row = DB::table('dcs_version_type')
            ->whereRaw("LOWER(version_name) LIKE '%revis%'")
            ->orderBy('id')
            ->first();
        $id = $row ? (int) $row->id : 0;

        return $id > 0 ? $id : null;
    }

    /**
     * Helper used for new version type id.
     */
    public static function newVersionTypeId(): ?int
    {
        static $id = null;
        if ($id !== null) {
            return $id;
        }
        $row = DB::table('dcs_version_type')
            ->whereRaw("LOWER(version_name) LIKE '%new%'")
            ->whereRaw("LOWER(version_name) NOT LIKE '%revis%'")
            ->orderBy('id')
            ->first();
        $id = $row ? (int) $row->id : (int) (DB::table('dcs_version_type')->orderBy('id')->value('id') ?: 0);

        return $id > 0 ? $id : null;
    }

    /**
     * Applies a query filter/scope: apply allows revision to masterlist row.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     */
    public static function applyAllowsRevisionToMasterlistRow(array &$row, bool $allowsRevision): void
    {
        if (! Schema::hasColumn('dcs_masterlist_registration', 'allows_revision')) {
            return;
        }
        // false = "Register another copy" — same doc no, outside the revision/series tip.
        $row['allows_revision'] = $allowsRevision;
    }

    // =====================================================================
    // SECTION: DUPLICATE / MATCH LOOKUPS before insert
    // =====================================================================
    
    /**
     * Loads or finds data for find matching registration rows.
     */
    public static function findMatchingRegistrationRows(string $docNo, int $docTypeId, ?int $subTypeId, bool $anySubType = false): array
    {
        $allMl = DB::table('dcs_masterlist_registration')->where('doc_no', $docNo)->get();

        if ($allMl->isEmpty()) {
            return ['found' => false, 'reason' => 'not_registered'];
        }

        $requestIds = $allMl->pluck('request_id')->unique()->filter();
        $relatedDocRequests = DB::table('dcs_document_requests')->whereIn('id', $requestIds)->get();
        if (\Illuminate\Support\Facades\Schema::hasColumn('dcs_document_requests', 'deleted_at')) {
            $relatedDocRequests = $relatedDocRequests->filter(fn ($dr) => $dr->deleted_at === null)->values();
        }

        if ($relatedDocRequests->isEmpty()) {
            return ['found' => false, 'reason' => 'not_registered'];
        }

        $hasSubType = $subTypeId && (int) $subTypeId > 0;

        $matching = $relatedDocRequests->filter(function ($dr) use ($docTypeId, $subTypeId, $hasSubType, $anySubType) {
            if ((int) $dr->doc_type_id !== (int) $docTypeId) {
                return false;
            }
            if ($anySubType) {
                return true;
            }
            if ($hasSubType) {
                return $dr->sub_type_id && (int) $dr->sub_type_id === (int) $subTypeId;
            }

            return $dr->sub_type_id === null || $dr->sub_type_id === '';
        });

        if ($matching->isNotEmpty()) {
            $matchingIds = $matching->pluck('id');
            $latestQuery = DB::table('dcs_masterlist_registration')
                ->whereIn('request_id', $matchingIds)
                ->where('doc_no', $docNo);
            if (RegisterQueryHelper::supportsRevisionStatus()) {
                $latestQuery->where('revision_status', 'latest');
            }
            $latest = $latestQuery->orderByDesc('id')->first();
            if (!$latest) {
                $latest = DB::table('dcs_masterlist_registration')
                    ->whereIn('request_id', $matchingIds)
                    ->where('doc_no', $docNo)
                    ->orderByDesc('revise_no')
                    ->orderByDesc('id')
                    ->first();
            }

            return [
                'found' => true,
                'latest' => $latest,
                'all' => $allMl,
                'matches' => $matching,
            ];
        }

        $existingDr = $relatedDocRequests->first();

        if (!$existingDr) {
            return ['found' => false, 'reason' => 'not_registered'];
        }

        if ($hasSubType && (int) $existingDr->doc_type_id === (int) $docTypeId) {
            return [
                'found' => false,
                'reason' => 'wrong_subtype',
                'existing_dr' => $existingDr,
            ];
        }

        return [
            'found' => false,
            'reason' => 'wrong_type',
            'existing_dr' => $existingDr,
        ];
    }

    /**
     * Helper used for mismatch error message from row.
     */
    public static function mismatchErrorMessageFromRow(string $docNo, array $result): string
    {
        $existingDr = $result['existing_dr'];

        if ($result['reason'] === 'wrong_subtype') {
            $existingSubType = self::dcsDocType($existingDr->sub_type_id);

            return 'Document "' . $docNo . '" is registered under "'
                . ($existingSubType ? $existingSubType->doc_type_name : 'Unknown sub-type')
                . '", not the selected sub-type.';
        }

        $type = self::dcsDocType($existingDr->doc_type_id);

        return 'Document "' . $docNo . '" is registered under "'
            . ($type ? $type->doc_type_name : 'Unknown')
            . '", not the selected Document Type.';
    }

    /**
     * Block a second Syllabi/TOS pack for the same college + program + semester
     * + school year + course type, even when course rows were cleared.
     *
     * DEBUG: duplicate blocked or slipped through → check here.
     * @return \Illuminate\Http\RedirectResponse|\Illuminate\Http\JsonResponse|null
     */
    public static function rejectDuplicateSyllabiContext(Request $request, ?int $exceptRequestId = null)
    {
        $subType = self::dcsDocType($request->sub_type_id);
        if (! self::isSyllabiLikeSubTypeRow($subType)) {
            return null;
        }

        $collegeId = (int) $request->input('college_id', 0);
        $semesterId = (int) $request->input('semester_id', 0);
        $schoolYearId = (int) $request->input('school_year_id', 0);
        $courseType = trim((string) $request->input('course_type', ''));
        $subTypeId = $request->input('sub_type_id') ? (int) $request->input('sub_type_id') : null;

        if ($collegeId < 1 || $semesterId < 1 || $schoolYearId < 1 || $courseType === '') {
            return null;
        }
        if (self::syllabiProgramIdsFromRequest($request) === []) {
            return null;
        }

        $duplicate = self::findSyllabiContextDuplicate(
            $collegeId,
            0,
            $semesterId,
            $schoolYearId,
            $courseType,
            $subTypeId,
            $exceptRequestId
        );
        if (! $duplicate) {
            return null;
        }

        $label = RegisterQueryHelper::isSyllabiLikeName($subType->doc_type_name ?? null)
            ? trim((string) ($subType->doc_type_name ?? 'Syllabi'))
            : 'Syllabi';
        $sy = DB::table('dcs_school_years')->where('id', $schoolYearId)->value('school_year');
        $sem = DB::table('dcs_semesters')->where('id', $semesterId)->value('semester_name');
        $college = (string) (DB::table('dcs_colleges')->where('id', $collegeId)->value('college_name') ?? 'this college');

        return self::draftErrorResponse(
            $request,
            "{$label} is already registered for {$college}, {$courseType}, {$sem}, S/Y {$sy}. "
            . 'Open the existing registration to add more programs or courses.'
        );
    }

    /**
     * Validates request input for validate syllabi like request rows.
     *
     * DEBUG: unexpected validation error/pass → check here.
     */
    public static function validateSyllabiLikeRequestRows(Request $request, ?int $exceptRequestId = null): ?RedirectResponse
    {
        $subType = self::dcsDocType($request->sub_type_id);
        $isSyllabi = self::isSyllabiLikeSubTypeRow($subType);

        if (! $isSyllabi) {
            return null;
        }

        $courseNames = collect((array) $request->input('syllabiCourseName', []))
            ->map(fn ($name) => trim((string) $name))
            ->filter();
        $courseTypeEarly = trim((string) $request->input('course_type', ''));
        $missingContext = [];
        foreach ([
            'college_id' => 'College',
            'semester_id' => 'Semester',
            'course_type' => 'Course type',
            'school_year_id' => 'School year',
        ] as $field => $label) {
            if (trim((string) $request->input($field, '')) === '') {
                $missingContext[] = $label;
            }
        }
        if (self::syllabiProgramIdsFromRequest($request) === []) {
            $missingContext[] = 'Program';
        }
        if ($missingContext !== []) {
            return back()->withInput()->with(
                'error',
                'Select ' . implode(', ', $missingContext) . ' before registering this document.'
            );
        }

        if (! self::settingsHasSyllabiCourses($request)) {
            return back()->withInput()->with(
                'error',
                'There are no course names in Settings for the selected program(s), semester, and course type. Add them in Settings before registering.'
            );
        }

        if ($courseNames->isEmpty()) {
            return back()->withInput()->with(
                'error',
                'Add at least one course from Settings before registering this document.'
            );
        }

        if ($redirect = self::rejectDuplicateSyllabiContext($request, $exceptRequestId)) {
            return $redirect instanceof \Illuminate\Http\RedirectResponse ? $redirect : back()->withInput()->with(
                'error',
                $redirect->getData(true)['message'] ?? 'This semester and school year are already registered.'
            );
        }

        if (! $request->has('syllabiCourseName')) {
            return null;
        }

        $courseNames = $request->syllabiCourseName;
        $copiesArr = $request->syllabiCopies ?? [];
        $yearArr = $request->syllabiYearLevel ?? [];
        $total = count($courseNames);
        $i = 0;

        while ($i < $total) {
            $courseName = $courseNames[$i];
            $copies = max(1, (int) ($copiesArr[$i] ?? 1));
            $courseLabel = $courseName ?: ('Course group starting row ' . ($i + 1));

            if (empty($courseName)) {
                $i += $copies;
                continue;
            }

            $rowYear = self::normalizeSyllabiYearLevel($yearArr[$i] ?? null);
            $matchedSettingsCourse = self::settingsCourseForSyllabiRow($request, trim((string) $courseName), $rowYear);
            if ($rowYear === null && $matchedSettingsCourse && ! empty($matchedSettingsCourse->year_level)) {
                $rowYear = self::normalizeSyllabiYearLevel($matchedSettingsCourse->year_level);
            }
            if ($rowYear === null && Schema::hasColumn('dcs_program_courses', 'year_level')) {
                return back()->withInput()->with('error',
                    "{$courseLabel}: Year level is required.");
            }

            if (! $matchedSettingsCourse) {
                return back()->withInput()->with(
                    'error',
                    "\"{$courseLabel}\" is not a course name in Settings for the selected program(s), semester, and course type."
                );
            }

            $usedFaculty = [];
            for ($c = 0; $c < $copies; $c++) {
                $rowIdx = $i + $c;
                if ($rowIdx >= $total) {
                    break;
                }
                $copyNum = $c + 1;
                $rowLabel = "Syllabi \"{$courseLabel}\" (Copy {$copyNum})";

                if ($copies > 1) {
                    $rowFaculties = self::parseSyllabiFacultyNames($request->syllabiFaculty[$rowIdx] ?? '');
                    if (count($rowFaculties) > 1) {
                        return back()->withInput()->with('error',
                            "{$rowLabel}: Only one faculty per row is allowed when copies are split across rows.");
                    }
                    $rowName = mb_strtolower($rowFaculties[0] ?? '');
                    if ($rowName !== '') {
                        if (isset($usedFaculty[$rowName])) {
                            return back()->withInput()->with('error',
                                "{$rowLabel}: The same faculty cannot be used on more than one copy of this syllabi.");
                        }
                        $usedFaculty[$rowName] = true;
                    }
                }

                if ($request->hasFile('syllabiScannedDrf') && isset($request->file('syllabiScannedDrf')[$rowIdx])) {
                    $file = $request->file('syllabiScannedDrf')[$rowIdx];
                    $ext = strtolower($file->getClientOriginalExtension());
                    if ($ext !== 'pdf') {
                        return back()->withInput()->with('error', "{$rowLabel}: Scanned DRF — only scanned PDF files are accepted.");
                    }
                    if ($file->getSize() > self::SCAN_MAX_KB * 1024) {
                        return back()->withInput()->with('error', "{$rowLabel}: Scanned DRF — file size must not exceed 200MB.");
                    }
                }
            }

            $i += $copies;
        }

        $courseTypeForRules = trim((string) $request->input('course_type', ''));
        $request->validate([
            'college_id' => 'required|integer|exists:dcs_colleges,id',
            'program_id' => 'nullable|integer|exists:dcs_programs,id',
            'program_ids' => 'nullable|array',
            'program_ids.*' => 'integer|exists:dcs_programs,id',
            'semester_id' => 'required|integer|exists:dcs_semesters,id',
            'school_year_id' => 'required|integer|exists:dcs_school_years,id',
            'course_type' => 'required|string|max:50|in:GE Courses,PE Courses,NSTP,Major',
            'year_levels' => 'nullable|array',
            'year_levels.*' => 'nullable|string|max:50|in:'.implode(',', CourseTypeRules::allowedYearLevels($courseTypeForRules)),
            'syllabiYearLevel' => 'nullable|array',
            'syllabiYearLevel.*' => 'nullable|string|max:50|in:'.implode(',', CourseTypeRules::allowedYearLevels($courseTypeForRules)),
            'syllabiDocNo' => 'nullable|string',
            'syllabiDocTitle' => 'nullable|string',
            'syllabiEffectivityDate' => 'nullable|date',
            'syllabiDeadline' => 'nullable|date',
        ]);

        $duplicate = self::findSyllabiContextDuplicate(
            (int) $request->input('college_id'),
            0,
            (int) $request->input('semester_id'),
            (int) $request->input('school_year_id'),
            $courseTypeForRules,
            $request->input('sub_type_id') ? (int) $request->input('sub_type_id') : null,
            $exceptRequestId
        );

        if ($duplicate) {
            $label = RegisterQueryHelper::isSyllabiLikeName($subType->doc_type_name ?? null)
                ? trim((string) ($subType->doc_type_name ?? 'Syllabi'))
                : 'Syllabi';
            $sy = DB::table('dcs_school_years')->where('id', (int) $request->input('school_year_id'))->value('school_year');
            $sem = DB::table('dcs_semesters')->where('id', (int) $request->input('semester_id'))->value('semester_name');
            $courseType = trim((string) $request->input('course_type'));
            $college = (string) (DB::table('dcs_colleges')->where('id', (int) $request->input('college_id'))->value('college_name') ?? 'this college');

            return back()->withInput()->with(
                'error',
                "{$label} is already registered for {$college}, {$courseType}, {$sem}, S/Y {$sy}. "
                . 'Open the existing registration to add more programs or courses.'
            );
        }

        return null;
    }

    /**
     * @return list<int>
     */
    private static function syllabiProgramIdsFromRequest(Request $request): array
    {
        $ids = collect((array) $request->input('program_ids', []))
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();
        if ($ids === [] && (int) $request->input('program_id', 0) > 0) {
            $ids = [(int) $request->input('program_id')];
        }

        return $ids;
    }

    /**
     * Syllabi / TOS-like registrations are once per college + semester
     * + school year + course type (+ document sub-type).
     * Programs are not part of the pack key — multiple programs append into the same pack.
     * Year levels live on course rows. $programId is kept for call-site compatibility only.
     *
     * DEBUG: duplicate blocked or slipped through → check here.
     */
    public static function findSyllabiContextDuplicate(
        int $collegeId,
        int $programId,
        int $semesterId,
        int $schoolYearId,
        string $courseType,
        ?int $subTypeId = null,
        ?int $exceptRequestId = null
    ): ?object {
        if ($collegeId < 1 || $semesterId < 1 || $schoolYearId < 1) {
            return null;
        }
        if ($courseType === '') {
            return null;
        }
        if (! Schema::hasTable('dcs_syllabi')) {
            return null;
        }

        // Pack uniqueness ignores program so later programs append into the same registration.
        unset($programId);

        $query = DB::table('dcs_syllabi as s')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 's.request_id')
            ->where('s.college_id', $collegeId)
            ->where('s.semester_id', $semesterId)
            ->where('s.school_year_id', $schoolYearId);

        if ($subTypeId) {
            $query->where('dr.sub_type_id', $subTypeId);
        }

        if ($exceptRequestId) {
            $query->where('s.request_id', '!=', $exceptRequestId);
        }

        if (Schema::hasColumn('dcs_document_requests', 'deleted_at')) {
            $query->whereNull('dr.deleted_at');
        }

        // Drafts are not registrations. Only a saved document blocks the same context.
        if (Schema::hasColumn('dcs_document_requests', 'is_draft')) {
            $query->where(function ($q) {
                $q->where('dr.is_draft', false)->orWhereNull('dr.is_draft');
            });
        }

        if (Schema::hasColumn('dcs_program_courses', 'course_type')) {
            $query->join('dcs_program_courses as pc', 'pc.id', '=', 's.course_id')
                ->where('pc.course_type', $courseType);
        }

        return $query
            ->orderByDesc('s.request_id')
            ->select(['s.request_id', 's.college_id', 's.program_id', 's.semester_id', 's.school_year_id'])
            ->first();
    }

    /**
     * Prior masterlist scanned copy for a DCN "Documents for Revision" row
     * (matched by document no. + revise_no). Used when dcs_doc_revision.scanned_copy
     * was never stored — the Database tip/obsolete rows still have scanned_masterlist.
     *
     * DEBUG: missing/wrong scan path → check upload/naming here.
     */
    public static function masterlistScanPathForRevision(
        string $docNo,
        mixed $reviseNo,
        ?int $docTypeId = null,
        ?int $subTypeId = null
    ): ?string {
        $docNo = trim($docNo);
        if ($docNo === '' || $reviseNo === null || $reviseNo === '') {
            return null;
        }
        if (! Schema::hasTable('dcs_masterlist_registration')) {
            return null;
        }

        $query = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->where('ml.doc_no', $docNo)
            ->where('ml.revise_no', (int) $reviseNo)
            ->whereNotNull('ml.scanned_masterlist')
            ->where('ml.scanned_masterlist', '!=', '');

        if (Schema::hasColumn('dcs_document_requests', 'deleted_at')) {
            $query->whereNull('dr.deleted_at');
        }
        if (Schema::hasColumn('dcs_document_requests', 'is_draft')) {
            $query->where(function ($w) {
                $w->where('dr.is_draft', false)->orWhereNull('dr.is_draft');
            });
        }
        if ($docTypeId !== null && $docTypeId > 0) {
            $query->where('dr.doc_type_id', $docTypeId);
        }
        if ($subTypeId !== null && $subTypeId > 0) {
            $query->where('dr.sub_type_id', $subTypeId);
        } elseif ($subTypeId === null && $docTypeId !== null && $docTypeId > 0) {
            $query->whereNull('dr.sub_type_id');
        }

        $path = $query->orderByDesc('ml.id')->value('ml.scanned_masterlist');
        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        $path = ltrim(str_replace(['../', '..\\'], '', $path), '/');
        if ($path === '' || str_contains($path, '..')) {
            return null;
        }

        // Path came directly from dcs_masterlist_registration; avoid blocking save on Google Drive exists() probes.
        return $path;
    }

    /**
     * Parses or normalizes values used by resolve revision scanned copy path.
     */
    public static function resolveRevisionScannedCopyPath(Request $request, int $i, array &$uploadedFiles, array $allowedPaths = []): ?string
    {
        if ($request->hasFile('scannedCopy') && isset($request->file('scannedCopy')[$i])) {
            $rowTitle = trim((string) ($request->input('documentTitle')[$i] ?? ''));
            $base = self::buildScanBasename($request, 'DCN', $request->input('noticeDate'));
            if ($rowTitle !== '') {
                // Prefer per-row title in the basename when present.
                $datePart = self::formatScanDatePart($request->input('noticeDate'));
                $typeCode = self::parentDocTypeCode($request->input('doc_type_id'));
                $rev = self::resolveReviseNo($request);
                $base = "{$datePart}_DCN_{$typeCode}_" . self::titleToScanSegment($rowTitle) . "_Rev{$rev}";
            }
            $path = self::storeDcsScanUpload($request->file('scannedCopy')[$i], $uploadedFiles, 'revisions', $base);

            return $path;
        }

        $docNo = trim((string) ($request->input('documentNo')[$i] ?? ''));
        $rowRev = $request->input('revisionNo')[$i] ?? null;
        $docTypeId = (int) ($request->input('doc_type_id') ?? 0);
        $subTypeRaw = $request->input('sub_type_id');
        $subTypeId = ($subTypeRaw !== null && $subTypeRaw !== '') ? (int) $subTypeRaw : null;
        $masterlistPath = self::masterlistScanPathForRevision(
            $docNo,
            $rowRev,
            $docTypeId > 0 ? $docTypeId : null,
            $subTypeId
        );
        if ($masterlistPath) {
            $allowedPaths[] = $masterlistPath;
        }

        $source = $request->input('revisionScannedPath')[$i] ?? null;
        if (! is_string($source) || trim($source) === '') {
            $source = $masterlistPath;
        }
        if (! is_string($source) || trim($source) === '') {
            return null;
        }

        $source = ltrim(str_replace(['../', '..\\'], '', $source), '/');
        if (! self::isKnownPublicScanPath($source, $allowedPaths)) {
            return null;
        }

        // The revision row shows the document already on file. Keep that path.
        return $source;
    }

    // =====================================================================
    // SECTION: CHILD ROW WRITERS — offices, origins, related docs, syllabi rows
    // =====================================================================
    
    /**
     * Saves data for save dcn offices by id.
     *
     * DEBUG: save failures / wrong DB rows → step through this write path.
     */
    public static function saveDcnOfficesById(int $dcnId, array $officeIds): void
    {
        DB::table('dcs_dcn_offices')->where('dcn_id', $dcnId)->delete();
        $now = now();
        $seen = [];
        $rows = [];
        $validOffices = self::existingOfficeIdSet($officeIds);
        foreach ($officeIds as $officeId) {
            $id = (int) trim((string) $officeId);
            if ($id <= 0 || isset($seen[$id]) || ! isset($validOffices[$id])) {
                continue;
            }
            $seen[$id] = true;
            $rows[] = [
                'dcn_id' => $dcnId,
                'office_id' => $id,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        self::insertRows('dcs_dcn_offices', $rows);
    }

    /**
     * Saves data for save origins from office ids.
     *
     * DEBUG: save failures / wrong DB rows → step through this write path.
     */
    public static function saveOriginsFromOfficeIds(int $masterlistId, array $officeIds): void
    {
        $now = now();
        $seen = [];
        $rows = [];
        $validOffices = self::existingOfficeIdSet($officeIds);
        foreach ($officeIds as $officeId) {
            $id = (int) trim((string) $officeId);
            if ($id <= 0 || isset($seen[$id]) || ! isset($validOffices[$id])) {
                continue;
            }
            $seen[$id] = true;
            $rows[] = [
                'masterlist_id' => $masterlistId,
                'office_id' => $id,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        self::insertRows('dcs_masterlist_source_offices', $rows);
    }

    /**
     * Saves data for save related document ids.
     *
     * DEBUG: save failures / wrong DB rows → step through this write path.
     */
    public static function saveRelatedDocumentIds(int $masterlistId, array $relatedIds): void
    {
        $now = now();
        DB::table('dcs_masterlist_related_docs')
            ->where(function ($q) use ($masterlistId) {
                $q->where('masterlist_id', $masterlistId)
                    ->orWhere('related_doc_id', $masterlistId);
            })
            ->delete();

        $rows = [];
        foreach ($relatedIds as $id) {
            if ((int) $id === (int) $masterlistId) {
                continue;
            }
            $rows[] = [
                'masterlist_id' => $masterlistId,
                'related_doc_id' => (int) $id,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        self::insertRows('dcs_masterlist_related_docs', $rows);

        // Related documents are a sidecar list for retrieval. They must not join this family stack.
        if ($relatedIds === [] || ! Schema::hasColumn('dcs_masterlist_registration', 'stack_group')) {
            return;
        }
        $host = DB::table('dcs_masterlist_registration')->where('id', $masterlistId)->first(['doc_no', 'stack_group']);
        $hostStack = trim((string) ($host->stack_group ?? ''));
        $hostNo = mb_strtolower(trim((string) ($host->doc_no ?? '')));
        if ($hostStack === '' || $hostNo === '') {
            return;
        }
        DB::table('dcs_masterlist_registration')
            ->whereIn('id', $relatedIds)
            ->where('stack_group', $hostStack)
            ->whereRaw('LOWER(TRIM(COALESCE(doc_no, \'\'))) <> ?', [$hostNo])
            ->update(['stack_group' => null, 'updated_at' => now()]);
    }

    /**
     * Saves data for insert rows.
     *
     * DEBUG: save failures / wrong DB rows → step through this write path.
     */
    public static function insertRows(string $table, array $rows): void
    {
        if ($rows === []) {
            return;
        }

        $keys = [];
        foreach ($rows as $row) {
            foreach (array_keys($row) as $key) {
                $keys[$key] = true;
            }
        }

        $normalized = [];
        foreach ($rows as $row) {
            $filled = [];
            foreach ($keys as $key => $unused) {
                $filled[$key] = $row[$key] ?? null;
            }
            $normalized[] = $filled;
        }

        foreach (array_chunk($normalized, 200) as $chunk) {
            DB::table($table)->insert($chunk);
        }
    }

    /**
     * Helper used for settings has syllabi courses.
     */
    private static function settingsHasSyllabiCourses(Request $request): bool
    {
        if (! Schema::hasTable('dcs_program_courses') || empty($request->semester_id)) {
            return false;
        }

        $courseType = trim((string) $request->input('course_type', ''));
        $programIds = self::syllabiProgramIdsFromRequest($request);
        if ($programIds === []) {
            return false;
        }

        $query = DB::table('dcs_program_courses')
            ->where('semester_id', $request->semester_id)
            ->whereRaw("TRIM(COALESCE(course_name, '')) <> ''")
            ->whereIn('program_id', $programIds);

        if (Schema::hasColumn('dcs_program_courses', 'course_type') && $courseType !== '') {
            $query->where('course_type', $courseType);
        }

        return $query->exists();
    }

    /**
     * Helper used for settings course for syllabi row.
     */
    private static function settingsCourseForSyllabiRow(Request $request, string $courseName, ?string $yearLevel, int $rowProgramId = 0): ?object
    {
        $courseName = trim($courseName);
        if ($courseName === '' || ! Schema::hasTable('dcs_program_courses') || empty($request->semester_id)) {
            return null;
        }

        $courseType = trim((string) $request->input('course_type', ''));
        $schoolYearId = (int) $request->input('school_year_id', 0);
        $curriculumId = (int) $request->input('curriculum_id', 0);
        $hasSchoolYear = Schema::hasColumn('dcs_program_courses', 'school_year_id');
        $hasCurriculum = Schema::hasColumn('dcs_program_courses', 'curriculum_id');
        $programIds = self::syllabiProgramIdsFromRequest($request);
        if ($rowProgramId > 0) {
            $programIds = [$rowProgramId];
        }
        if ($programIds === []) {
            return null;
        }

        $build = function (?string $year, bool $withType) use ($request, $courseName, $programIds, $courseType, $schoolYearId, $curriculumId, $hasSchoolYear, $hasCurriculum) {
            $query = DB::table('dcs_program_courses')
                ->where('semester_id', $request->semester_id)
                ->whereRaw('LOWER(TRIM(course_name)) = ?', [mb_strtolower($courseName)])
                ->whereIn('program_id', $programIds);

            if ($hasCurriculum) {
                if ($curriculumId > 0) {
                    $query->where('curriculum_id', $curriculumId);
                } else {
                    // Curriculum-versioned courses apply across school years; legacy courses require a matching school_year_id.
                    $query->where(function ($scopeQ) use ($hasSchoolYear, $schoolYearId) {
                        $scopeQ->where(function ($currQ) {
                            $currQ->whereNotNull('curriculum_id')->where('curriculum_id', '>', 0);
                        });
                        if ($hasSchoolYear) {
                            $scopeQ->orWhere(function ($syQ) use ($schoolYearId) {
                                $syQ->whereNotNull('school_year_id');
                                if ($schoolYearId > 0) {
                                    $syQ->where('school_year_id', $schoolYearId);
                                }
                            });
                        }
                    });
                }
            } elseif ($hasSchoolYear) {
                $query->whereNotNull('school_year_id');
                if ($schoolYearId > 0) {
                    $query->where('school_year_id', $schoolYearId);
                }
            }

            if ($withType && Schema::hasColumn('dcs_program_courses', 'course_type') && $courseType !== '') {
                $query->where('course_type', $courseType);
            }

            if ($year !== null && $year !== '' && Schema::hasColumn('dcs_program_courses', 'year_level')) {
                $query->where('year_level', $year);
            }

            return $query->first();
        };

        // Prefer exact year + course type, then relax so office-intake rows still save.
        return $build($yearLevel, true)
            ?: $build(null, true)
            ?: $build($yearLevel, false)
            ?: $build(null, false);
    }

    /**
     * Saves data for save syllabi rows from request.
     *
     * DEBUG: save failures / wrong DB rows → step through this write path.
     */
    public static function saveSyllabiRowsFromRequest(
        int $requestId,
        Request $request,
        array &$uploadedFiles,
        array $allowedExistingPaths = []
    ): void {
        if (!$request->has('syllabiCourseName')) {
            return;
        }

        $courseNames = $request->syllabiCourseName;
        $availability = $request->syllabiAvailability ?? [];
        $copiesArr = $request->syllabiCopies ?? [];
        $pagesArr = $request->syllabiNoPages ?? [];
        $dateReceived = $request->syllabiDateReceived ?? [];
        $timeReceived = $request->syllabiTimeReceived ?? [];
        $facultyArr = $request->syllabiFaculty ?? [];
        $drfAvailArr = $request->syllabiDrfAvailability ?? [];
        $drfNoArr = $request->syllabiDrfNo ?? [];
        $drfDateArr = $request->syllabiDrfDate ?? [];
        $drfRecvArr = $request->syllabiDrfReceived ?? [];
        $existingScanned = $request->input('syllabiExistingScannedDrf', []);

        $total = count($courseNames);
        $i = 0;
        $now = now();
        $hasYearLevel = Schema::hasColumn('dcs_program_courses', 'year_level');
        $yearArr = $request->syllabiYearLevel ?? [];
        $rowProgramIdArr = $request->input('syllabiRowProgramId', []);

        while ($i < $total) {
            $courseName = $courseNames[$i];
            $copies = max(1, (int) ($copiesArr[$i] ?? 1));
            $yearLevel = $hasYearLevel ? self::normalizeSyllabiYearLevel($yearArr[$i] ?? null) : null;
            $rowProgramHint = (int) ($rowProgramIdArr[$i] ?? 0);

            if (empty($courseName)) {
                $i += $copies;
                continue;
            }

            if (empty($request->semester_id) || self::syllabiProgramIdsFromRequest($request) === []) {
                $i += $copies;
                continue;
            }

            $course = self::settingsCourseForSyllabiRow($request, trim((string) $courseName), $yearLevel, $rowProgramHint);
            if (! $course) {
                $i += $copies;
                continue;
            }
            $courseId = $course->id;
            $rowProgramId = isset($course->program_id) ? (int) $course->program_id : null;
            if ($rowProgramId < 1) {
                $legacy = (int) $request->input('program_id', 0);
                $rowProgramId = $legacy > 0 ? $legacy : null;
            }

            $syllabiInsert = [
                'request_id' => $requestId,
                'college_id' => $request->college_id,
                'program_id' => $rowProgramId,
                'semester_id' => $request->semester_id,
                'school_year_id' => $request->school_year_id,
                'course_id' => $courseId,
                'is_available' => ($availability[$i] ?? 'not available') === 'available',
                'no_copies' => $copies,
                'no_pages' => $pagesArr[$i] ?? null,
                'date_received' => $dateReceived[$i] ?? null,
                'time_received' => $timeReceived[$i] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if (Schema::hasColumn('dcs_syllabi', 'curriculum_id')) {
                $syllabiInsert['curriculum_id'] = isset($course->curriculum_id) && (int) $course->curriculum_id > 0
                    ? (int) $course->curriculum_id
                    : null;
            }
            $syllabiId = DB::table('dcs_syllabi')->insertGetId($syllabiInsert);

            for ($c = 0; $c < $copies; $c++) {
                $rowIdx = $i + $c;
                if ($rowIdx >= $total) {
                    break;
                }

                $scannedDrf = self::storeOptionalUploadedFile(
                    $request, 'syllabiScannedDrf', $rowIdx, 'scans/syllabi-drf',
                    "Syllabi \"{$courseName}\" copy " . ($c + 1) . ': Scanned DRF'
                );
                if (!$scannedDrf && !empty($existingScanned[$rowIdx])) {
                    $candidate = ltrim((string) $existingScanned[$rowIdx], '/');
                    if ($allowedExistingPaths !== [] && self::isKnownPublicScanPath($candidate, $allowedExistingPaths)) {
                        $scannedDrf = $candidate;
                    }
                }
                if ($scannedDrf && $request->hasFile('syllabiScannedDrf') && isset($request->file('syllabiScannedDrf')[$rowIdx])) {
                    $uploadedFiles[] = $scannedDrf;
                }

                $facultyNames = self::parseSyllabiFacultyNames($facultyArr[$rowIdx] ?? '');
                if (empty($facultyNames)) {
                    $facultyNames = [''];
                }

                foreach ($facultyNames as $facultyName) {
                    $facultyId = null;
                    if ($facultyName !== '') {
                        $facultyQ = DB::table('dcs_faculties')
                            ->whereRaw('LOWER(TRIM(faculty_name)) = ?', [mb_strtolower(trim($facultyName))]);
                        if (class_exists(SettingsRecycleHelper::class)) {
                            SettingsRecycleHelper::applyNotDeleted($facultyQ, 'dcs_faculties');
                        }
                        $faculty = $facultyQ->first();
                        if (! $faculty) {
                            $facultyId = DB::table('dcs_faculties')->insertGetId([
                                'faculty_name' => $facultyName,
                                'created_at' => $now,
                                'updated_at' => $now,
                            ]);
                        } else {
                            $facultyId = (int) $faculty->id;
                            $facultyName = trim((string) ($faculty->faculty_name ?? $facultyName));
                        }
                        // Link office-originator faculty to the syllabi college so GE/Major filters keep them.
                        $collegeId = (int) $request->input('college_id', 0);
                        if ($facultyId > 0 && $collegeId > 0 && Schema::hasTable('dcs_faculty_colleges')) {
                            $exists = DB::table('dcs_faculty_colleges')
                                ->where('faculty_id', $facultyId)
                                ->where('college_id', $collegeId)
                                ->exists();
                            if (! $exists) {
                                DB::table('dcs_faculty_colleges')->insert([
                                    'faculty_id' => $facultyId,
                                    'college_id' => $collegeId,
                                    'created_at' => $now,
                                    'updated_at' => $now,
                                ]);
                            }
                        }
                    }

                    $syllabiDrfRow = [
                        'syllabi_id' => $syllabiId,
                        'faculty_id' => $facultyId,
                        'is_drf_available' => ($drfAvailArr[$rowIdx] ?? 'not available') === 'available',
                        'drf_no' => $drfNoArr[$rowIdx] ?? null,
                        'drf_date' => $drfDateArr[$rowIdx] ?? null,
                        'drf_received_date' => $drfRecvArr[$rowIdx] ?? null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    if (Schema::hasColumn('dcs_syllabi_drf', 'faculty_name')) {
                        $syllabiDrfRow['faculty_name'] = $facultyName;
                    }
                    DB::table('dcs_syllabi_drf')->insert(array_merge(
                        $syllabiDrfRow,
                        self::dcsScanFields('dcs_syllabi_drf', 'scanned_drf', $scannedDrf)
                    ));
                }
            }

            $i += $copies;
        }
    }

    /**
     * Helper used for program course code taken.
     */
    private static function programCourseCodeTaken(
        int $programId,
        int $semesterId,
        string $courseCode,
        ?int $exceptId = null,
        ?string $yearLevel = null,
        ?string $courseType = null
    ): bool {
        $query = DB::table('dcs_program_courses')
            ->where('program_id', $programId)
            ->where('semester_id', $semesterId)
            ->where('course_code', $courseCode);
        if ($exceptId) {
            $query->where('id', '!=', $exceptId);
        }
        if ($yearLevel !== null && Schema::hasColumn('dcs_program_courses', 'year_level')) {
            $query->where('year_level', $yearLevel);
        }
        if ($courseType !== null && Schema::hasColumn('dcs_program_courses', 'course_type')) {
            $query->where('course_type', $courseType);
        }

        return $query->exists();
    }

    /**
     * Saves data for store optional uploaded file.
     *
     * DEBUG: missing/wrong scan path → check upload/naming here.
     */
    private static function storeOptionalUploadedFile(
        Request $request,
        string $inputName,
        int $index,
        string $directory,
        string $label
    ): ?string {
        if (!$request->hasFile($inputName) || !isset($request->file($inputName)[$index])) {
            return null;
        }

        $file = $request->file($inputName)[$index];
        $category = DocumentStorageService::normalizeDcsCategory($directory);
        $convention = null;
        if ($category === 'syllabi' || $category === 'drf') {
            $convention = self::buildScanBasename($request, 'DRF', $request->input('drfDate') ?: $request->input('syllabiEffectivityDate'));
        }
        $original = null;
        $useConvention = false;
        if ($convention) {
            $original = DocumentStorageService::sanitizeDcsScanBasename($convention) . '.pdf';
            $useConvention = true;
        }

        return DocumentStorageService::storeDcsScan(
            $file,
            auth()->user(),
            $original,
            $category,
            $useConvention,
            self::dccContextFromRequest($request, $category, true)
        );
    }

    // =====================================================================
    // SECTION: REVISION STATUS — mark latest / obsolete / supersede for recur
    // =====================================================================
    
    /**
     * Saves data for sync revision status for masterlist.
     *
     * DEBUG: save failures / wrong DB rows → step through this write path.
     */
    public static function syncRevisionStatusForMasterlist(int $masterlistId): void
    {
        if (! RegisterQueryHelper::supportsRevisionStatus()) {
            return;
        }

        $ml = DB::table('dcs_masterlist_registration')->where('id', $masterlistId)->first();
        if (!$ml || !trim((string) $ml->doc_no)) {
            if ($ml) {
                DB::table('dcs_masterlist_registration')
                    ->where('id', $masterlistId)
                    ->update(['revision_status' => 'latest', 'updated_at' => now()]);
            }

            return;
        }

        $dr = DB::table('dcs_document_requests')->where('id', $ml->request_id)->first();
        if (!$dr) {
            return;
        }

        // Tip = highest revise_no in the renumber family (not "row just saved").
        // Gap-fill Rev 5 while Rev 7 exists → 7 stays Latest; new Rev 10 → 10 becomes Latest.
        self::promoteLatestForDoc(
            trim((string) $ml->doc_no),
            (int) $dr->doc_type_id,
            $dr->sub_type_id ? (int) $dr->sub_type_id : null
        );
    }

    /**
     * Helper used for mark latest masterlist.
     */
    public static function markLatestMasterlist(string $docNo, int $docTypeId, ?int $subTypeId, int $latestMasterlistId): void
    {
        // Tip is always max revise_no in the renumber family (explicit id is ignored).
        self::promoteLatestForDoc($docNo, $docTypeId, $subTypeId);
    }

    /**
     * Promote the live tip of a doc family to latest.
     *
     * @param  bool  $relocateFamilyFiles  When false (soft-delete), only re-home the new tip
     *                                     instead of moving every family scan synchronously.
     */
    public static function promoteLatestForDoc(string $docNo, int $docTypeId, ?int $subTypeId, bool $relocateFamilyFiles = true): void
    {
        if (! RegisterQueryHelper::supportsRevisionStatus()) {
            return;
        }

        $docNo = trim($docNo);
        if ($docNo === '') {
            return;
        }

        // Non-revisable types stack many Rev 0 latest rows — never obsolesce siblings.
        if (! RegisterQueryHelper::effectiveTypeAllowsRevision($docTypeId, $subTypeId)) {
            return;
        }

        $requestIds = RegisterQueryHelper::requestIdsWithSameDocType((object) [
            'doc_type_id' => $docTypeId,
            'sub_type_id' => $subTypeId,
        ]);
        if ($requestIds === []) {
            return;
        }

        // Syllabi / TOS / rubric stacks stay multiple "latest" Rev 0 rows — do not promote.
        if (! RegisterQueryHelper::effectiveTypeAllowsRevision($docTypeId, $subTypeId)) {
            return;
        }

        $familySeed = RegisterQueryHelper::revisionFamilyDocNos(
            $docNo,
            $docTypeId,
            $subTypeId,
            $requestIds,
            true
        );
        if ($familySeed === []) {
            $familySeed = [$docNo];
        }

        // Active tip = highest revise_no among live rows in this revision family.
        // Include superseded so deleting a recur tip re-promotes the prior superseded copy
        // (not an older obsolete revision with a lower revise_no).
        $activeTipQuery = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->whereIn('ml.request_id', $requestIds)
            ->whereIn('ml.doc_no', $familySeed)
            ->where(function ($q) {
                $q->whereIn('ml.revision_status', ['latest', 'obsolete', 'superseded'])
                    ->orWhereNull('ml.revision_status')
                    ->orWhere('ml.revision_status', '');
            });
        RegisterQueryHelper::applyNotDeleted($activeTipQuery, 'dr');
        RegisterQueryHelper::applyExcludeDrafts($activeTipQuery, 'dr');
        if ($subTypeId) {
            $activeTipQuery->where('dr.sub_type_id', $subTypeId);
        } else {
            $activeTipQuery->whereNull('dr.sub_type_id');
        }

        $activeTip = $activeTipQuery
            ->orderByDesc('ml.revise_no')
            ->orderByDesc('ml.id')
            ->select('ml.id', 'ml.doc_no')
            ->first();

        if (!$activeTip || !trim((string) ($activeTip->doc_no ?? ''))) {
            return;
        }

        $anchorDocNo = trim((string) $activeTip->doc_no);
        $familyNos = RegisterQueryHelper::revisionFamilyDocNos(
            $anchorDocNo,
            $docTypeId,
            $subTypeId,
            $requestIds,
            true
        );
        if ($familyNos === []) {
            $familyNos = [$anchorDocNo];
        }

        if (strcasecmp($docNo, $anchorDocNo) !== 0) {
            $extraFamily = RegisterQueryHelper::revisionFamilyDocNos(
                $docNo,
                $docTypeId,
                $subTypeId,
                $requestIds,
                true
            );
            if ($extraFamily !== []) {
                $merged = [];
                foreach (array_merge($familyNos, $extraFamily) as $no) {
                    $merged[strtolower($no)] = $no;
                }
                $familyNos = array_values($merged);
            }
        }

        // Heal live legacy "archived" → obsolete (DCS no longer uses archived).
        // Skip drafts (is_draft) and soft-deleted recycle-bin rows.
        $legacyArchived = [];
        if (RegisterQueryHelper::supportsArchivedRevisionStatus()) {
            $legacyQuery = DB::table('dcs_masterlist_registration as m')
                ->join('dcs_document_requests as dr', 'dr.id', '=', 'm.request_id')
                ->whereIn('m.request_id', $requestIds)
                ->whereIn('m.doc_no', $familyNos)
                ->where('m.revision_status', 'archived')
                ->select('m.id', 'm.doc_no', 'm.revise_no', 'm.doc_type_id');
            RegisterQueryHelper::applyNotDeleted($legacyQuery, 'dr');
            RegisterQueryHelper::applyExcludeDrafts($legacyQuery, 'dr');
            $legacyArchived = $legacyQuery->get();
        }

        foreach ($legacyArchived as $row) {
            $conflict = DB::table('dcs_masterlist_registration')
                ->where('id', '!=', $row->id)
                ->where('doc_no', $row->doc_no)
                ->where('doc_type_id', $row->doc_type_id)
                ->where('revise_no', $row->revise_no)
                ->whereIn('revision_status', ['latest', 'obsolete'])
                ->exists();
            if (!$conflict) {
                DB::table('dcs_masterlist_registration')
                    ->where('id', $row->id)
                    ->update(['revision_status' => 'obsolete', 'updated_at' => now()]);
            }
        }

        $tipId = (int) $activeTip->id;

        $obsoleteOthers = DB::table('dcs_masterlist_registration')
            ->whereIn('doc_no', $familyNos)
            ->whereIn('request_id', $requestIds)
            ->where(function ($q) {
                $q->whereIn('revision_status', ['latest', 'obsolete'])
                    ->orWhereNull('revision_status')
                    ->orWhere('revision_status', '');
            })
            ->where('id', '!=', $tipId);
        if (Schema::hasColumn('dcs_document_requests', 'is_draft')) {
            $obsoleteOthers->whereNotIn('request_id', function ($q) {
                $q->select('id')->from('dcs_document_requests')->where('is_draft', true);
            });
        }
        $obsoleteOthers->update(['revision_status' => 'obsolete', 'updated_at' => now()]);

        DB::table('dcs_masterlist_registration')
            ->where('id', $tipId)
            ->update(['revision_status' => 'latest', 'updated_at' => now()]);

        if ($relocateFamilyFiles) {
            DocumentStorageService::moveObsoleteDocinfoFilesForFamily($familyNos, $requestIds, $tipId);
        } else {
            // Soft-delete / fast path: tip placement only (caller may relocate the deleted row).
            DocumentStorageService::ensureCorrectLifecyclePlacement($tipId);
        }
        RegisterQueryHelper::bumpDocumentListCache();
    }


    /**
     * Helper used for obsolete selected revision sources.
     */
    public static function obsoleteSelectedRevisionSources(Request $request, int $newRequestId, string $newDocNo): void
    {
        if (! RegisterQueryHelper::supportsRevisionStatus()) {
            return;
        }
        if (self::isSyllabiLikeSubTypeRow(self::dcsDocType($request->input('sub_type_id')))) {
            return;
        }
        $versionName = strtolower((string) DB::table('dcs_version_type')->where('id', $request->input('version_id'))->value('version_name'));
        $mode = strtolower((string) $request->input('registration_mode', ''));
        if ($mode !== 'revised' && ! str_contains($versionName, 'revis')) {
            return;
        }

        $docNos = array_values((array) $request->input('documentNo', []));
        $titles = array_values((array) $request->input('documentTitle', []));
        $revNos = array_values((array) $request->input('revisionNo', []));
        $picks = [];
        $count = max(count($docNos), count($titles), count($revNos));
        for ($i = 0; $i < $count; $i++) {
            $no = trim((string) ($docNos[$i] ?? ''));
            $title = trim((string) ($titles[$i] ?? ''));
            if ($no === '' && $title === '') {
                continue;
            }
            $picks[] = [
                'doc_no' => $no,
                'title' => $title,
                'revise_no' => isset($revNos[$i]) && trim((string) $revNos[$i]) !== '' ? (int) $revNos[$i] : null,
            ];
        }
        if ($picks === []) {
            return;
        }

        $docTypeId = (int) $request->input('doc_type_id');
        if ($docTypeId <= 0) {
            $docTypeId = (int) (DB::table('dcs_document_requests')->where('id', $newRequestId)->value('doc_type_id') ?? 0);
        }
        $hasStack = Schema::hasColumn('dcs_masterlist_registration', 'stack_group');

        // Use ONE unified stack_group across the new revised document AND every
        // combined source document (plus their previous revisions) so all combined
        // documents appear together under the new revised document in Database & Update List.
        $targetStackGroup = $hasStack
            ? trim((string) (DB::table('dcs_masterlist_registration')->where('request_id', $newRequestId)->value('stack_group') ?? ''))
            : '';

        foreach ($picks as $pick) {
            $query = DB::table('dcs_masterlist_registration as ml')
                ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                ->where('dr.doc_type_id', $docTypeId)
                ->where('ml.request_id', '!=', $newRequestId)
                ->select(array_values(array_filter([
                    'ml.id',
                    'ml.doc_no',
                    'ml.doc_title',
                    'ml.revision_status',
                    'ml.revise_no',
                    $hasStack ? 'ml.stack_group' : null,
                ])));
            if ($pick['doc_no'] !== '') {
                $query->whereRaw('LOWER(TRIM(ml.doc_no)) = ?', [mb_strtolower($pick['doc_no'])]);
            }
            RegisterQueryHelper::applyNotDeleted($query, 'dr');
            RegisterQueryHelper::applyExcludeDrafts($query, 'dr');
            $matched = $query->get()->filter(function ($row) use ($pick) {
                if ($pick['title'] !== '' && strcasecmp(trim((string) $row->doc_title), $pick['title']) !== 0) {
                    return false;
                }
                if ($pick['revise_no'] !== null && (int) $row->revise_no !== $pick['revise_no']) {
                    return false;
                }

                return true;
            })->values();
            if ($matched->isEmpty()) {
                continue;
            }
            $selected = $matched->first(function ($row) {
                $status = strtolower(trim((string) ($row->revision_status ?? '')));

                return $status === '' || $status === 'latest';
            }) ?? $matched->first();

            $existingStack = $hasStack ? trim((string) ($selected->stack_group ?? '')) : '';
            if ($hasStack && $targetStackGroup === '') {
                $targetStackGroup = $existingStack !== '' ? $existingStack : (string) \Illuminate\Support\Str::uuid();
            }
            $update = [
                'revision_status' => 'obsolete',
                'updated_at' => now(),
            ];
            if ($hasStack && $targetStackGroup !== '') {
                $update['stack_group'] = $targetStackGroup;
            }
            $status = strtolower(trim((string) ($selected->revision_status ?? '')));
            if ($status !== '' && $status !== 'latest') {
                unset($update['revision_status']);
            }
            DB::table('dcs_masterlist_registration')->where('id', (int) $selected->id)->update($update);
            DocumentStorageService::ensureCorrectLifecyclePlacement((int) $selected->id);

            if ($hasStack && $targetStackGroup !== '') {
                // If this combined source document belonged to another stack_group,
                // merge its entire previous-revision family into $targetStackGroup.
                if ($existingStack !== '' && $existingStack !== $targetStackGroup) {
                    DB::table('dcs_masterlist_registration')
                        ->where('stack_group', $existingStack)
                        ->update(['stack_group' => $targetStackGroup, 'updated_at' => now()]);
                }
                self::attachEmptyStackPredecessors((int) $selected->id, $targetStackGroup);
            }
        }

        if ($hasStack && $targetStackGroup !== '') {
            DB::table('dcs_masterlist_registration')
                ->where('request_id', $newRequestId)
                ->update(['stack_group' => $targetStackGroup, 'updated_at' => now()]);
        }
    }

    /**
     * Loads or finds data for find latest masterlist for recur.
     */
    public static function findLatestMasterlistForRecur(Request $request, int $exceptMasterlistId = 0): ?object
    {
        $pickedId = (int) $request->input('supersede_masterlist_id');
        $lookup = trim((string) $request->input('revised_from_doc_no', ''));
        if ($lookup === '') {
            $lookup = trim((string) $request->input('masterlistDocNo', ''));
        }
        if ($lookup === '') {
            $numbers = collect((array) $request->input('documentNo', []))
                ->map(fn ($no) => trim((string) $no))
                ->filter();
            $lookup = (string) ($numbers->first() ?? '');
        }
        if ($pickedId < 1 && $lookup === '') {
            return null;
        }

        $docTypeId = (int) $request->input('doc_type_id');
        $query = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->where(function ($q) {
                $q->where('ml.revision_status', 'latest')
                    ->orWhereNull('ml.revision_status')
                    ->orWhere('ml.revision_status', '');
            })
            ->orderByDesc('ml.revise_no')
            ->orderByDesc('ml.id')
            ->select('ml.id', 'ml.doc_no', 'ml.revise_no', 'ml.request_id');
        if ($pickedId > 0) {
            $query->where('ml.id', $pickedId);
        } else {
            $query->whereRaw('LOWER(TRIM(ml.doc_no)) = ?', [mb_strtolower($lookup)]);
            if ($exceptMasterlistId > 0) {
                $query->where('ml.id', '!=', $exceptMasterlistId);
            }
        }
        if ($docTypeId > 0) {
            $query->where('dr.doc_type_id', $docTypeId);
        }
        RegisterQueryHelper::applyNotDeleted($query, 'dr');
        RegisterQueryHelper::applyExcludeDrafts($query, 'dr');

        $row = $query->first();

        return $row ?: null;
    }

    /**
     * Helper used for supersede latest for recur.
     */
    public static function supersedeLatestForRecur(Request $request, int $exceptMasterlistId = 0): void
    {
        if (! RegisterQueryHelper::supportsRevisionStatus()) {
            return;
        }
        $picked = self::findLatestMasterlistForRecur($request, $exceptMasterlistId);
        if ($picked === null || (int) $picked->id === $exceptMasterlistId) {
            return;
        }
        $update = [
            'revision_status' => 'superseded',
            'updated_at' => now(),
        ];
        if (Schema::hasColumn('dcs_masterlist_registration', 'stack_group')) {
            $group = trim((string) DB::table('dcs_masterlist_registration')->where('id', (int) $picked->id)->value('stack_group'));
            if ($group === '') {
                $group = (string) \Illuminate\Support\Str::uuid();
                $update['stack_group'] = $group;
            }
            $request->merge(['recur_stack_group' => $group]);
            self::attachEmptyStackPredecessors((int) $picked->id, $group);
        }
        $pickedId = (int) $picked->id;
        DB::table('dcs_masterlist_registration')
            ->where('id', $pickedId)
            ->update($update);

        DocumentStorageService::ensureCorrectLifecyclePlacement($pickedId);
    }

    /**
     * Older obsolete or superseded copies of this same document join its stack.
     * Another latest that only shares the document number is left alone.
     *
     * DEBUG: blank/missing fields on list/show → check this hydrator.
     */
    private static function attachEmptyStackPredecessors(int $masterlistId, string $stackGroup): void
    {
        if ($stackGroup === '' || ! Schema::hasColumn('dcs_masterlist_registration', 'stack_group')) {
            return;
        }
        $picked = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->where('ml.id', $masterlistId)
            ->select('ml.doc_no', 'ml.doc_title', 'dr.doc_type_id')
            ->first();
        if (! $picked) {
            return;
        }
        $title = trim((string) ($picked->doc_title ?? ''));
        $docNo = trim((string) ($picked->doc_no ?? ''));
        if ($title === '') {
            return;
        }
        $ids = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->where('dr.doc_type_id', (int) $picked->doc_type_id)
            ->where('ml.id', '!=', $masterlistId)
            ->whereRaw('LOWER(TRIM(ml.doc_title)) = ?', [mb_strtolower($title)])
            ->when($docNo !== '', function ($q) use ($docNo) {
                $q->whereRaw('LOWER(TRIM(ml.doc_no)) = ?', [mb_strtolower($docNo)]);
            }, function ($q) {
                $q->where(function ($empty) {
                    $empty->whereNull('ml.doc_no')->orWhere('ml.doc_no', '');
                });
            })
            ->where(function ($q) {
                $q->whereNull('ml.stack_group')->orWhere('ml.stack_group', '');
            })
            ->whereIn('ml.revision_status', ['obsolete', 'superseded'])
            ->pluck('ml.id');
        if ($ids->isEmpty()) {
            return;
        }
        DB::table('dcs_masterlist_registration')
            ->whereIn('id', $ids->all())
            ->update(['stack_group' => $stackGroup, 'updated_at' => now()]);
    }

    /**
     * Applies a query filter/scope: apply recur revised from.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     */
    public static function applyRecurRevisedFrom(array &$row, Request $request, string $mode): void
    {
        if ($mode !== 'recurring') {
            return;
        }
        if (Schema::hasColumn('dcs_masterlist_registration', 'revised_from_doc_no')) {
            $from = trim((string) $request->input('revised_from_doc_no', ''));
            if ($from === '') {
                $from = trim((string) ($request->input('masterlistDocNo') ?? ''));
            }
            if ($from !== '') {
                $row['revised_from_doc_no'] = $from;
            }
        }
        if (Schema::hasColumn('dcs_masterlist_registration', 'stack_group')) {
            $group = trim((string) $request->input('recur_stack_group', ''));
            if ($group !== '') {
                $row['stack_group'] = $group;
            }
        }
    }

    /**
     * Applies a query filter/scope: apply related stack group.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     */
    private static function applyRelatedStackGroup(array &$row, Request $request): void
    {
        // Stacking two Latest copies of the same number is no longer offered.
        return;
    }

    /**
     * Create-or-link a faculty from Syllabi registration into Settings → Faculty.
     *
     * @return array{ok: bool, message?: string, faculty?: array{id:int,faculty_name:string,college_ids:list<int>}, created?: bool}
     */
    public static function ensureFaculty(Request $request): array
    {
        if (! Schema::hasTable('dcs_faculties')) {
            return ['ok' => false, 'message' => 'Faculty catalog is not available.'];
        }

        $rawName = trim((string) $request->input('faculty_name', ''));
        $collegeId = (int) $request->input('college_id', 0);
        $courseType = trim((string) $request->input('course_type', ''));

        $names = self::splitPersonNames($rawName);
        if ($names === [] || mb_strlen($names[0]) < 2) {
            return ['ok' => false, 'message' => 'Enter at least 2 characters for the faculty name.'];
        }
        if ($collegeId < 1 || ! DB::table('dcs_colleges')->where('id', $collegeId)->exists()) {
            return ['ok' => false, 'message' => 'Select a college first.'];
        }

        $collegeIds = [$collegeId];
        if ($courseType === 'GE Courses' && Schema::hasTable('dcs_colleges')) {
            $casId = (int) (DB::table('dcs_colleges')
                ->where(function ($q) {
                    $q->whereRaw('LOWER(TRIM(college_code)) = ?', ['cas'])
                        ->orWhereRaw('LOWER(college_name) LIKE ?', ['%arts and sciences%']);
                })
                ->value('id') ?? 0);
            if ($casId > 0) {
                $collegeIds[] = $casId;
            }
        }
        $collegeIds = array_values(array_unique(array_filter($collegeIds)));

        $now = now();
        $createdCount = 0;
        $faculties = [];
        foreach ($names as $personName) {
            if (mb_strlen($personName) < 2) {
                continue;
            }
            $q = DB::table('dcs_faculties')
                ->whereRaw('LOWER(TRIM(faculty_name)) = ?', [mb_strtolower($personName)]);
            SettingsRecycleHelper::applyNotDeleted($q, 'dcs_faculties');
            $existing = $q->first(['id', 'faculty_name']);

            if ($existing) {
                $facultyId = (int) $existing->id;
                $personName = trim((string) ($existing->faculty_name ?? $personName));
            } else {
                $facultyId = (int) DB::table('dcs_faculties')->insertGetId([
                    'faculty_name' => $personName,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $createdCount++;
            }

            foreach ($collegeIds as $cid) {
                FacultyCollegeHelper::attach($facultyId, (int) $cid);
            }

            $faculties[] = [
                'id' => $facultyId,
                'faculty_name' => $personName,
                'college_ids' => FacultyCollegeHelper::collegeIdsFor($facultyId),
            ];
        }

        if ($faculties === []) {
            return ['ok' => false, 'message' => 'Enter at least 2 characters for the faculty name.'];
        }

        $primary = $faculties[0];
        $created = $createdCount > 0;
        $message = count($faculties) > 1
            ? ($createdCount > 0 ? "Added/linked {$createdCount} new faculty record(s) to Settings." : 'All listed faculty are already linked in Settings.')
            : ($created ? 'Faculty added to Settings.' : 'Faculty linked to this college in Settings.');

        return [
            'ok' => true,
            'created' => $created,
            'message' => $message,
            'faculty' => $primary,
            'faculties' => $faculties,
        ];
    }
}