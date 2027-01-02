<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Centralized, cached, fail-safe governance settings service for the Document Control System (DCS).
 * Backed by `sys_system_settings` so Admin Console changes take effect immediately across DCS.
 */
class DcsGovernanceService
{
    public const KEY_INTAKE_FREEZE_ENABLED = 'dcs_intake_freeze_enabled';
    public const KEY_INTAKE_FREEZE_MESSAGE = 'dcs_intake_freeze_message';
    public const KEY_MUTE_CLIENT_NOTIFS = 'dcs_mute_client_notifications_enabled';
    public const KEY_OFFICE_SELF_PRINT_ENABLED = 'dcs_office_self_print_enabled';
    public const KEY_DATE_EDIT_REQUEST_ENABLED = 'dcs_date_edit_request_enabled';
    public const KEY_FORM_REQUEST_LETTER_UPLOAD_ENABLED = 'dcs_form_request_letter_upload_enabled';
    public const KEY_COPY_REQUEST_ATTACHMENT_UPLOAD_ENABLED = 'dcs_copy_request_attachment_upload_enabled';
    public const KEY_DCN_ALWAYS_APPROVAL_POSITION = 'dcs_dcn_always_approval_position';
    public const KEY_DCN_ALWAYS_APPROVAL_NAME = 'dcs_dcn_always_approval_name';
    public const KEY_COURSE_TYPE_SERVICING_OFFICES = 'dcs_course_type_servicing_offices';
    public const KEY_SELF_CONTAINED_COLLEGES = 'dcs_self_contained_colleges';

    public const SERVICING_COURSE_TYPES = [
        'GE Courses',
        'PE Courses',
        'NSTP',
    ];

    public const KEY_NON_ORIGIN_DCN_ALLOWED = 'dcs_non_origin_dcn_allowed';
    public const KEY_NON_ORIGIN_APPROVAL_REQUIRED = 'dcs_non_origin_approval_required';

    public const KEY_DRAFT_EXPIRY_DAYS = 'dcs_draft_expiry_days';
    public const KEY_RECYCLE_RETENTION_DAYS = 'dcs_recycle_retention_days';

    public const KEY_PDF_MAX_MB = 'dcs_pdf_max_mb';
    public const KEY_OCR_ENABLED = 'dcs_ocr_enabled';
    public const KEY_PDF_COMPARE_ENABLED = 'dcs_pdf_compare_enabled';

    public const KEY_DOC_NO_PREFIX = 'dcs_doc_no_prefix';
    public const KEY_DOC_NO_STRICT_UNIQUE = 'dcs_doc_no_strict_unique';
    public const KEY_REV_NO_AUTO_INCREMENT = 'dcs_rev_no_auto_increment';

    public const KEY_REMIND_UNPRINTED_DAYS = 'dcs_remind_unprinted_days';
    public const KEY_REMIND_PENDING_APPROVAL_DAYS = 'dcs_remind_pending_approval_days';
    public const KEY_REMIND_OVERDUE_REVIEW_DAYS = 'dcs_remind_overdue_review_days';

    private const CACHE_KEY = 'sys_setting:dcs_governance_config:v1';

    /** @var array<string, bool> */
    private static array $ensured = [];

    /**
     * @return array{
     *   intake_freeze_enabled: bool,
     *   intake_freeze_message: string,
     *   non_origin_dcn_allowed: bool,
     *   non_origin_approval_required: bool,
     *   draft_expiry_days: int,
     *   recycle_retention_days: int,
     *   pdf_max_mb: int,
     *   ocr_enabled: bool,
     *   pdf_compare_enabled: bool,
     *   doc_no_prefix: string,
     *   doc_no_strict_unique: bool,
     *   rev_no_auto_increment: bool,
     *   remind_unprinted_days: int,
     *   remind_pending_approval_days: int,
     *   remind_overdue_review_days: int
     * }
     */
    public static function defaults(): array
    {
        return [
            'intake_freeze_enabled' => false,
            'intake_freeze_message' => 'Office Intake DRF/DCN submissions are temporarily paused for ISO audit / inventory reconciliation. Please contact RFIU for urgent requests.',
            'mute_client_notifications_enabled' => false,
            'office_self_print_enabled' => false,
            'date_edit_request_enabled' => false,
            'form_request_letter_upload_enabled' => false,
            'copy_request_attachment_upload_enabled' => false,
            'non_origin_dcn_allowed' => true,
            'non_origin_approval_required' => true,
            'draft_expiry_days' => 30,
            'recycle_retention_days' => 90,
            'pdf_max_mb' => 25,
            'ocr_enabled' => true,
            'pdf_compare_enabled' => true,
            'doc_no_prefix' => 'CSPC-',
            'doc_no_strict_unique' => true,
            'rev_no_auto_increment' => true,
            'remind_unprinted_days' => 3,
            'remind_pending_approval_days' => 2,
            'remind_overdue_review_days' => 7,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function config(): array
    {
        $defaults = self::defaults();

        try {
            return Cache::remember(self::CACHE_KEY, 120, function () use ($defaults): array {
                if (! Schema::hasTable('sys_system_settings')) {
                    return $defaults;
                }

                $keys = [
                    self::KEY_INTAKE_FREEZE_ENABLED,
                    self::KEY_INTAKE_FREEZE_MESSAGE,
                    self::KEY_MUTE_CLIENT_NOTIFS,
                    self::KEY_OFFICE_SELF_PRINT_ENABLED,
                    self::KEY_DATE_EDIT_REQUEST_ENABLED,
                    self::KEY_FORM_REQUEST_LETTER_UPLOAD_ENABLED,
                    self::KEY_NON_ORIGIN_DCN_ALLOWED,
                    self::KEY_NON_ORIGIN_APPROVAL_REQUIRED,
                    self::KEY_DRAFT_EXPIRY_DAYS,
                    self::KEY_RECYCLE_RETENTION_DAYS,
                    self::KEY_PDF_MAX_MB,
                    self::KEY_OCR_ENABLED,
                    self::KEY_PDF_COMPARE_ENABLED,
                    self::KEY_DOC_NO_PREFIX,
                    self::KEY_DOC_NO_STRICT_UNIQUE,
                    self::KEY_REV_NO_AUTO_INCREMENT,
                    self::KEY_REMIND_UNPRINTED_DAYS,
                    self::KEY_REMIND_PENDING_APPROVAL_DAYS,
                    self::KEY_REMIND_OVERDUE_REVIEW_DAYS,
                ];

                $rows = DB::table('sys_system_settings')
                    ->whereIn('key', $keys)
                    ->pluck('value', 'key');

                $bool = static function (string $key, bool $fallback) use ($rows): bool {
                    if (! isset($rows[$key])) {
                        return $fallback;
                    }
                    $v = strtolower(trim((string) $rows[$key]));

                    return in_array($v, ['1', 'true', 'yes', 'on'], true);
                };

                $int = static function (string $key, int $fallback, int $min, int $max) use ($rows): int {
                    if (! isset($rows[$key]) || ! is_numeric($rows[$key])) {
                        return $fallback;
                    }

                    return max($min, min($max, (int) $rows[$key]));
                };

                $msg = trim((string) ($rows[self::KEY_INTAKE_FREEZE_MESSAGE] ?? ''));
                $prefix = trim((string) ($rows[self::KEY_DOC_NO_PREFIX] ?? $defaults['doc_no_prefix']));
                $prefix = preg_replace('/[^A-Za-z0-9\-_\/]/', '', $prefix) ?? $defaults['doc_no_prefix'];
                $prefix = substr($prefix, 0, 32);

                return [
                    'intake_freeze_enabled' => $bool(self::KEY_INTAKE_FREEZE_ENABLED, $defaults['intake_freeze_enabled']),
                    'intake_freeze_message' => $msg !== '' ? mb_substr($msg, 0, 300) : $defaults['intake_freeze_message'],
                    'mute_client_notifications_enabled' => $bool(self::KEY_MUTE_CLIENT_NOTIFS, $defaults['mute_client_notifications_enabled']),
                    'office_self_print_enabled' => $bool(self::KEY_OFFICE_SELF_PRINT_ENABLED, $defaults['office_self_print_enabled']),
                    'date_edit_request_enabled' => $bool(self::KEY_DATE_EDIT_REQUEST_ENABLED, $defaults['date_edit_request_enabled']),
                    'form_request_letter_upload_enabled' => $bool(self::KEY_FORM_REQUEST_LETTER_UPLOAD_ENABLED, $defaults['form_request_letter_upload_enabled']),
                    'copy_request_attachment_upload_enabled' => $bool(self::KEY_COPY_REQUEST_ATTACHMENT_UPLOAD_ENABLED, $defaults['copy_request_attachment_upload_enabled']),
                    'non_origin_dcn_allowed' => $bool(self::KEY_NON_ORIGIN_DCN_ALLOWED, $defaults['non_origin_dcn_allowed']),
                    'non_origin_approval_required' => $bool(self::KEY_NON_ORIGIN_APPROVAL_REQUIRED, $defaults['non_origin_approval_required']),
                    'draft_expiry_days' => $int(self::KEY_DRAFT_EXPIRY_DAYS, $defaults['draft_expiry_days'], 0, 365),
                    'recycle_retention_days' => $int(self::KEY_RECYCLE_RETENTION_DAYS, $defaults['recycle_retention_days'], 0, 365),
                    'pdf_max_mb' => $int(self::KEY_PDF_MAX_MB, $defaults['pdf_max_mb'], 1, 100),
                    'ocr_enabled' => $bool(self::KEY_OCR_ENABLED, $defaults['ocr_enabled']),
                    'pdf_compare_enabled' => $bool(self::KEY_PDF_COMPARE_ENABLED, $defaults['pdf_compare_enabled']),
                    'doc_no_prefix' => $prefix !== '' ? $prefix : $defaults['doc_no_prefix'],
                    'doc_no_strict_unique' => $bool(self::KEY_DOC_NO_STRICT_UNIQUE, $defaults['doc_no_strict_unique']),
                    'rev_no_auto_increment' => $bool(self::KEY_REV_NO_AUTO_INCREMENT, $defaults['rev_no_auto_increment']),
                    'remind_unprinted_days' => $int(self::KEY_REMIND_UNPRINTED_DAYS, $defaults['remind_unprinted_days'], 1, 60),
                    'remind_pending_approval_days' => $int(self::KEY_REMIND_PENDING_APPROVAL_DAYS, $defaults['remind_pending_approval_days'], 1, 60),
                    'remind_overdue_review_days' => $int(self::KEY_REMIND_OVERDUE_REVIEW_DAYS, $defaults['remind_overdue_review_days'], 1, 90),
                ];
            });
        } catch (\Throwable) {
            return $defaults;
        }
    }

    public static function clearCache(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable) {
            // Non-fatal.
        }
        try {
            if (class_exists(\App\Helpers\OfficeIntakeHelper::class)) {
                \App\Helpers\OfficeIntakeHelper::bumpOfficeInventoryCache();
            }
        } catch (\Throwable) {
            // Non-fatal.
        }
    }

    public static function isIntakeFrozen(): bool
    {
        return (bool) self::config()['intake_freeze_enabled'];
    }

    public static function isClientNotificationsMuted(): bool
    {
        try {
            if (Schema::hasTable('sys_system_settings')) {
                $raw = DB::table('sys_system_settings')
                    ->where('key', self::KEY_MUTE_CLIENT_NOTIFS)
                    ->value('value');
                if ($raw !== null) {
                    return in_array(strtolower(trim((string) $raw)), ['1', 'true', 'yes', 'on'], true);
                }
            }
        } catch (\Throwable) {
            // Fall through to cached config.
        }

        return (bool) (self::config()['mute_client_notifications_enabled'] ?? false);
    }

    public static function isOfficeSelfPrintAllowed(): bool
    {
        try {
            if (Schema::hasTable('sys_system_settings')) {
                $raw = DB::table('sys_system_settings')
                    ->where('key', self::KEY_OFFICE_SELF_PRINT_ENABLED)
                    ->value('value');
                if ($raw !== null) {
                    return in_array(strtolower(trim((string) $raw)), ['1', 'true', 'yes', 'on'], true);
                }
            }
        } catch (\Throwable) {
            // Fall through to cached config.
        }

        return (bool) (self::config()['office_self_print_enabled'] ?? false);
    }

    /**
     * Ensures dcs_document_requests.is_historical_backfill exists so live/backfill
     * separation works immediately even before running artisan migrate.
     */
    public static function ensureHistoricalBackfillColumn(): bool
    {
        if (isset(self::$ensured['dcs_document_requests.is_historical_backfill'])) {
            return self::$ensured['dcs_document_requests.is_historical_backfill'];
        }
        try {
            if (! Schema::hasTable('dcs_document_requests')) {
                return self::$ensured['dcs_document_requests.is_historical_backfill'] = false;
            }
            if (! Schema::hasColumn('dcs_document_requests', 'is_historical_backfill')) {
                Schema::table('dcs_document_requests', function (\Illuminate\Database\Schema\Blueprint $table) {
                    $table->boolean('is_historical_backfill')->default(false)->index();
                });
            }

            return self::$ensured['dcs_document_requests.is_historical_backfill'] = Schema::hasColumn('dcs_document_requests', 'is_historical_backfill');
        } catch (\Throwable) {
            return self::$ensured['dcs_document_requests.is_historical_backfill'] = Schema::hasColumn('dcs_document_requests', 'is_historical_backfill');
        }
    }

    public static function isDateEditRequestEnabled(): bool
    {
        return (bool) (self::config()['date_edit_request_enabled'] ?? false);
    }

    public static function isFormRequestLetterUploadEnabled(): bool
    {
        return (bool) (self::config()['form_request_letter_upload_enabled'] ?? false);
    }

    public static function isCopyRequestAttachmentUploadEnabled(): bool
    {
        return (bool) (self::config()['copy_request_attachment_upload_enabled'] ?? false);
    }

    /**
     * Global approver that always appears in every DCN's Approvals section.
     *
     * @return array{position: string, name: string}|null
     */
    public static function dcnAlwaysApprover(): ?array
    {
        try {
            if (! Schema::hasTable('sys_system_settings')) {
                return null;
            }
            $rows = DB::table('sys_system_settings')
                ->whereIn('key', [self::KEY_DCN_ALWAYS_APPROVAL_POSITION, self::KEY_DCN_ALWAYS_APPROVAL_NAME])
                ->pluck('value', 'key');
            $position = trim((string) ($rows[self::KEY_DCN_ALWAYS_APPROVAL_POSITION] ?? ''));
            $name = trim((string) ($rows[self::KEY_DCN_ALWAYS_APPROVAL_NAME] ?? ''));
            if ($position === '' && $name === '') {
                return null;
            }

            return [
                'position' => mb_substr($position, 0, 255),
                'name' => mb_substr($name, 0, 255),
            ];
        } catch (\Throwable) {
            return null;
        }
    }

    public static function setDcnAlwaysApprover(string $position, string $name, ?int $actorId = null): void
    {
        self::savePairs([
            self::KEY_DCN_ALWAYS_APPROVAL_POSITION => mb_substr(trim($position), 0, 255),
            self::KEY_DCN_ALWAYS_APPROVAL_NAME => mb_substr(trim($name), 0, 255),
        ], $actorId);
    }

    public static function intakeFreezeMessage(): string
    {
        return (string) self::config()['intake_freeze_message'];
    }

    public static function isNonOriginDcnAllowed(): bool
    {
        return (bool) self::config()['non_origin_dcn_allowed'];
    }

    public static function isNonOriginApprovalRequired(): bool
    {
        return (bool) self::config()['non_origin_approval_required'];
    }

    public static function pdfMaxKb(): int
    {
        return ((int) self::config()['pdf_max_mb']) * 1024;
    }

    public static function isOcrEnabled(): bool
    {
        return (bool) self::config()['ocr_enabled'];
    }

    public static function isPdfCompareEnabled(): bool
    {
        return (bool) self::config()['pdf_compare_enabled'];
    }

    /**
     * Auto-expire stale DCS registration drafts older than `draft_expiry_days` (0 = Never).
     * Moves expired drafts safely to the Admin Recycle Bin (soft-delete) when supported.
     */
    public static function purgeExpiredDraftsIfDue(): int
    {
        $days = (int) (self::config()['draft_expiry_days'] ?? 0);
        if ($days <= 0) {
            return 0;
        }

        try {
            if (! Schema::hasTable('dcs_document_requests') || ! Schema::hasColumn('dcs_document_requests', 'is_draft')) {
                return 0;
            }

            $cutoff = now()->subDays($days);
            $q = DB::table('dcs_document_requests')
                ->where('is_draft', true)
                ->where('updated_at', '<=', $cutoff);

            $hasSoftDelete = Schema::hasColumn('dcs_document_requests', 'deleted_at');
            if ($hasSoftDelete) {
                $q->whereNull('deleted_at');
            }

            $ids = $q->pluck('id')->map(fn ($v) => (int) $v)->all();
            if ($ids === []) {
                return 0;
            }

            $count = 0;
            if ($hasSoftDelete) {
                $now = now();
                $update = ['deleted_at' => $now, 'updated_at' => $now];
                if (Schema::hasColumn('dcs_document_requests', 'deleted_reason')) {
                    $update['deleted_reason'] = "Auto-expired draft after {$days} day(s) of inactivity";
                }
                $count = DB::table('dcs_document_requests')
                    ->whereIn('id', $ids)
                    ->update($update);
            } else {
                foreach ($ids as $id) {
                    \App\Helpers\RegisterUpdateHelper::destroyDraftPermanently($id, false);
                    $count++;
                }
            }

            if ($count > 0) {
                \App\Helpers\RegisterQueryHelper::bumpDocumentListCache();
            }

            return $count;
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Save a validated subset of governance keys into sys_system_settings.
     *
     * @param  array<string, string|int|bool>  $pairs
     */
    public static function savePairs(array $pairs, ?int $updatedBy = null): void
    {
        if (! Schema::hasTable('sys_system_settings')) {
            return;
        }

        $now = now();
        $hasUpdatedBy = Schema::hasColumn('sys_system_settings', 'updated_by');

        foreach ($pairs as $key => $val) {
            $strVal = is_bool($val) ? ($val ? 'true' : 'false') : (string) $val;
            $payload = [
                'value' => $strVal,
                'updated_at' => $now,
            ];
            if ($hasUpdatedBy) {
                $payload['updated_by'] = $updatedBy;
            }
            DB::table('sys_system_settings')->updateOrInsert(
                ['key' => $key],
                $payload
            );
        }

        self::clearCache();
    }

    /**
     * Runtime auto-ensure for new granular DCS clearance columns on sys_condition_details.
     * Safe to call repeatedly; memoized per request.
     */
    public static function ensureGranularClearanceColumns(): void
    {
        if (! empty(self::$ensured['clearances'])) {
            return;
        }
        self::$ensured['clearances'] = true;

        try {
            $table = Schema::hasTable('sys_condition_details') ? 'sys_condition_details' : 'condition_details';
            if (! Schema::hasTable($table)) {
                return;
            }
            foreach (['dcs_can_approve_non_origin', 'dcs_can_edit_documents', 'dcs_can_delete_documents'] as $col) {
                if (! Schema::hasColumn($table, $col)) {
                    Schema::table($table, function ($blueprint) use ($col) {
                        $blueprint->boolean($col)->nullable();
                    });
                }
            }
        } catch (\Throwable) {
            // Non-fatal if DB user lacks DDL privileges; callers fall back gracefully.
        }
    }

    /**
     * Hardened, deduplicated, cache-locked runner for the 3 DCS Reminder / Escalation thresholds:
     *  1. Unprinted "Ready to print" DRF/DCN reminders to submitting offices
     *  2. Stale pending Non-Originating DCN approval escalations to RFIU
     *  3. Overdue Document Review escalations to RFIU
     *
     * Runs automatically at most once every 6 hours during working hours (or immediately when $force = true).
     * Each individual item is deduplicated for 24 hours so users are never spammed.
     *
     * @return array{ran: bool, unprinted_sent: int, approval_sent: int, review_sent: int}
     */
    public static function runReminderEscalationsIfDue(bool $force = false): array
    {
        $result = ['ran' => false, 'unprinted_sent' => 0, 'approval_sent' => 0, 'review_sent' => 0];

        if (! $force && DcsWorkingHoursService::isRestrictedNow()) {
            return $result;
        }

        try {
            if (! $force && ! Cache::add('dcs_gov_escalations_lock:v1', 1, 21600)) {
                return $result;
            }
            $result['ran'] = true;

            $cfg = self::config();
            $unprintedDays = max(1, (int) $cfg['remind_unprinted_days']);
            $approvalDays = max(1, (int) $cfg['remind_pending_approval_days']);
            $reviewDays = max(1, (int) $cfg['remind_overdue_review_days']);
            $rfiuOffice = \App\Helpers\RegisterQueryHelper::rfioNotificationOfficeCode();

            // 1. Unprinted "Ready to print" DRF/DCN reminders
            $unprintedCutoff = now()->subDays($unprintedDays);
            foreach (['drf' => 'dcs_office_intake_drf', 'dcn' => 'dcs_office_intake_dcn'] as $kind => $tbl) {
                if (! Schema::hasTable($tbl) || ! Schema::hasColumn($tbl, 'rfio_print_notified_at') || ! Schema::hasColumn($tbl, 'office_printed_at')) {
                    continue;
                }
                $q = DB::table($tbl)
                    ->whereNotNull('rfio_print_notified_at')
                    ->whereNull('office_printed_at')
                    ->where('rfio_print_notified_at', '<=', $unprintedCutoff);
                if (Schema::hasColumn($tbl, 'rfio_registered_at')) {
                    $q->whereNull('rfio_registered_at');
                }
                if (Schema::hasColumn($tbl, 'rfio_claimed_at')) {
                    $q->whereNull('rfio_claimed_at');
                }
                if (Schema::hasColumn($tbl, 'rfio_received_at')) {
                    $q->whereNull('rfio_received_at');
                }
                if (Schema::hasColumn($tbl, 'edit_unlocked_at')) {
                    $q->whereNull('edit_unlocked_at');
                }
                if (Schema::hasColumn($tbl, 'registered_request_id')) {
                    $q->where(function ($sub) {
                        $sub->whereNull('registered_request_id')
                            ->orWhere('registered_request_id', 0);
                    });
                }
                if ($kind === 'dcn' && Schema::hasColumn($tbl, 'non_origin_approval_status')) {
                    $q->where(function ($sub) {
                        $sub->whereNull('non_origin_approval_status')
                            ->orWhere('non_origin_approval_status', '!=', 'rejected');
                    });
                }
                $titleCol = $kind === 'dcn' && Schema::hasColumn($tbl, 'document_title') ? 'document_title' : 'doc_title';
                $rows = $q->limit(40)->get(['id', $titleCol . ' as title']);
                foreach ($rows as $r) {
                    $dedupKey = 'dcs_esc_unprinted:' . $kind . ':' . $r->id;
                    if (! Cache::add($dedupKey, 1, 86400)) {
                        continue;
                    }
                    $label = trim((string) ($r->title ?? '')) ?: (strtoupper($kind) . ' #' . $r->id);
                    $url = $kind === 'dcn'
                        ? route('dcs.office.dcn.show', ['id' => (int) $r->id], false)
                        : route('dcs.office.drf.show', ['id' => (int) $r->id], false);
                    $codes = \App\Helpers\OfficeIntakeHelper::intakeOfficeCodesForEscalation($kind, (int) $r->id);
                    foreach ($codes as $code) {
                        if (DcsNotificationService::createNotification(
                            $code,
                            'Reminder: Your ' . strtoupper($kind) . ' "' . $label . '" has been Ready to Print for over ' . $unprintedDays . ' day(s). Please print, sign, and submit the hard copy to RFIU.',
                            $url
                        )) {
                            $result['unprinted_sent']++;
                        }
                    }
                }
            }

            // 2. Stale Pending Non-Originating DCN Approval escalations to RFIU
            if (
                $rfiuOffice !== ''
                && Schema::hasTable('dcs_office_intake_dcn')
                && Schema::hasColumn('dcs_office_intake_dcn', 'non_origin_approval_status')
            ) {
                $approvalCutoff = now()->subDays($approvalDays);
                $staleDcns = DB::table('dcs_office_intake_dcn')
                    ->whereRaw("LOWER(TRIM(COALESCE(non_origin_approval_status, ''))) = 'pending'")
                    ->where('created_at', '<=', $approvalCutoff)
                    ->limit(30)
                    ->get(['id', 'document_title', 'document_no']);

                foreach ($staleDcns as $d) {
                    $dedupKey = 'dcs_esc_nonorig:' . $d->id;
                    if (! Cache::add($dedupKey, 1, 86400)) {
                        continue;
                    }
                    $label = trim((string) ($d->document_no ?? '')) ?: trim((string) ($d->document_title ?? '')) ?: ('DCN #' . $d->id);
                    $url = route('dcs.requests.show', ['type' => 'dcn', 'id' => (int) $d->id], false);
                    if (DcsNotificationService::createNotification(
                        $rfiuOffice,
                        'Escalation: Non-originating DCN "' . $label . '" has been waiting for RFIU approval for over ' . $approvalDays . ' day(s).',
                        $url
                    )) {
                        $result['approval_sent']++;
                    }
                }
            }

            // 3. Overdue Document Review escalations to RFIU
            if ($rfiuOffice !== '' && Schema::hasTable('dcs_document_reviews')) {
                $overdueCount = self::countOverdueReviews($reviewDays);
                if ($overdueCount > 0 && Cache::add('dcs_esc_overdue_reviews:' . now('Asia/Manila')->toDateString(), 1, 86400)) {
                    if (DcsNotificationService::createNotification(
                        $rfiuOffice,
                        'Escalation: ' . $overdueCount . ' controlled document review(s) are overdue by more than ' . $reviewDays . ' day(s).',
                        route('dcs.review.index', absolute: false)
                    )) {
                        $result['review_sent']++;
                    }
                }
            }
        } catch (\Throwable) {
            // Non-fatal: never interrupt page render.
        }

        return $result;
    }

    /**
     * Safely count overdue DCS document reviews past $overdueDays.
     */
    public static function countOverdueReviews(?int $overdueDays = null): int
    {
        try {
            if (! Schema::hasTable('dcs_document_reviews')) {
                return 0;
            }
            $days = max(1, (int) ($overdueDays ?? self::config()['remind_overdue_review_days']));
            $cutoff = now('Asia/Manila')->subDays($days)->toDateString();

            $q = DB::table('dcs_document_reviews');
            if (Schema::hasColumn('dcs_document_reviews', 'status')) {
                $q->whereRaw("LOWER(TRIM(COALESCE(status, ''))) IN ('pending', 'overdue', 'for_review', 'in_progress')");
            }
            if (Schema::hasColumn('dcs_document_reviews', 'due_date')) {
                $q->whereNotNull('due_date')->whereDate('due_date', '<=', $cutoff);
            } elseif (Schema::hasColumn('dcs_document_reviews', 'next_review_date')) {
                $q->whereNotNull('next_review_date')->whereDate('next_review_date', '<=', $cutoff);
            } elseif (Schema::hasColumn('dcs_document_reviews', 'created_at')) {
                $q->where('created_at', '<=', now()->subDays($days));
            } else {
                return 0;
            }

            return (int) $q->count();
        } catch (\Throwable) {
            return 0;
        }
    }

    /**
     * Runtime auto-ensure for is_locked on dcs_distribution_office_groups.
     */
    public static function ensureDistributionGroupLockColumn(): void
    {
        if (! empty(self::$ensured['dist_lock'])) {
            return;
        }
        self::$ensured['dist_lock'] = true;

        try {
            if (! Schema::hasTable('dcs_distribution_office_groups')) {
                return;
            }
            if (! Schema::hasColumn('dcs_distribution_office_groups', 'is_locked')) {
                Schema::table('dcs_distribution_office_groups', function ($blueprint) {
                    $blueprint->boolean('is_locked')->default(false);
                });
            }
        } catch (\Throwable) {
            // Non-fatal.
        }
    }

    /**
     * Flexible mapping of institution-wide course types (GE Courses, PE Courses, NSTP)
     * to an optional servicing college ID (`dcs_colleges.id`).
     * null / 0 = each college manages its own courses per program.
     *
     * @return array<string, ?int>
     */
    public static function courseTypeServicingMap(): array
    {
        $defaults = [
            'GE Courses' => null,
            'PE Courses' => null,
            'NSTP' => null,
        ];

        try {
            $table = Schema::hasTable('sys_system_settings')
                ? 'sys_system_settings'
                : (Schema::hasTable('system_settings') ? 'system_settings' : null);
            if (! $table) {
                return $defaults;
            }
            $raw = Cache::remember('sys_setting:' . self::KEY_COURSE_TYPE_SERVICING_OFFICES, 60, function () use ($table) {
                return DB::table($table)->where('key', self::KEY_COURSE_TYPE_SERVICING_OFFICES)->value('value');
            });
            if (! is_string($raw) || trim($raw) === '') {
                return $defaults;
            }
            $decoded = json_decode($raw, true);
            if (! is_array($decoded)) {
                return $defaults;
            }
            foreach (self::SERVICING_COURSE_TYPES as $ct) {
                $val = isset($decoded[$ct]) ? (int) $decoded[$ct] : 0;
                $defaults[$ct] = $val > 0 ? $val : null;
            }
        } catch (\Throwable) {
            // Non-fatal: fall back to per-college handling.
        }

        return $defaults;
    }

    public static function servicingCollegeIdForCourseType(string $courseType): ?int
    {
        $map = self::courseTypeServicingMap();
        $trimmed = trim($courseType);
        foreach ($map as $key => $collegeId) {
            if (strcasecmp($key, $trimmed) === 0) {
                return $collegeId;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $map
     */
    public static function setCourseTypeServicingMap(array $map): void
    {
        $table = Schema::hasTable('sys_system_settings')
            ? 'sys_system_settings'
            : (Schema::hasTable('system_settings') ? 'system_settings' : null);
        if (! $table) {
            return;
        }
        $clean = [];
        foreach (self::SERVICING_COURSE_TYPES as $ct) {
            $val = isset($map[$ct]) ? (int) $map[$ct] : 0;
            $clean[$ct] = $val > 0 ? $val : null;
        }
        $json = json_encode($clean);
        $exists = DB::table($table)->where('key', self::KEY_COURSE_TYPE_SERVICING_OFFICES)->exists();
        if ($exists) {
            DB::table($table)
                ->where('key', self::KEY_COURSE_TYPE_SERVICING_OFFICES)
                ->update(['value' => $json, 'updated_at' => now()]);
        } else {
            DB::table($table)->insert([
                'key' => self::KEY_COURSE_TYPE_SERVICING_OFFICES,
                'value' => $json,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        Cache::forget('sys_setting:' . self::KEY_COURSE_TYPE_SERVICING_OFFICES);
    }

    /**
     * College IDs (`dcs_colleges.id`) that operate as self-contained campuses/colleges
     * managing their own Major, GE, PE, and NSTP independently (e.g., Buhi Campus).
     * Their GE/PE/NSTP courses stay isolated from Main Campus servicing colleges (CAS/CTDE).
     *
     * @return list<int>
     */
    public static function selfContainedCollegeIds(): array
    {
        try {
            $table = Schema::hasTable('sys_system_settings')
                ? 'sys_system_settings'
                : (Schema::hasTable('system_settings') ? 'system_settings' : null);
            if (! $table) {
                return [];
            }
            $raw = Cache::remember('sys_setting:' . self::KEY_SELF_CONTAINED_COLLEGES, 60, function () use ($table) {
                return DB::table($table)->where('key', self::KEY_SELF_CONTAINED_COLLEGES)->value('value');
            });
            if (! is_string($raw) || trim($raw) === '') {
                return [];
            }
            $decoded = json_decode($raw, true);
            if (! is_array($decoded)) {
                return [];
            }

            return array_values(array_unique(array_filter(array_map('intval', $decoded), fn ($id) => $id > 0)));
        } catch (\Throwable) {
            return [];
        }
    }

    public static function isSelfContainedCollege(int $collegeId): bool
    {
        return $collegeId > 0 && in_array($collegeId, self::selfContainedCollegeIds(), true);
    }

    /**
     * @param  array<int, mixed>  $ids
     */
    public static function setSelfContainedCollegeIds(array $ids): void
    {
        $table = Schema::hasTable('sys_system_settings')
            ? 'sys_system_settings'
            : (Schema::hasTable('system_settings') ? 'system_settings' : null);
        if (! $table) {
            return;
        }
        $clean = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($id) => $id > 0)));
        $json = json_encode($clean);
        $exists = DB::table($table)->where('key', self::KEY_SELF_CONTAINED_COLLEGES)->exists();
        if ($exists) {
            DB::table($table)
                ->where('key', self::KEY_SELF_CONTAINED_COLLEGES)
                ->update(['value' => $json, 'updated_at' => now()]);
        } else {
            DB::table($table)->insert([
                'key' => self::KEY_SELF_CONTAINED_COLLEGES,
                'value' => $json,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        Cache::forget('sys_setting:' . self::KEY_SELF_CONTAINED_COLLEGES);
    }

    /**
     * Course types that a given college is allowed to request & monitor.
     * - Self-contained colleges (e.g., Buhi Campus) always handle all 4 course types for their own campus.
     * - Main Campus colleges always handle Major, plus any shared course type (GE/PE/NSTP)
     *   either unassigned or assigned to them in courseTypeServicingMap().
     *
     * @return list<string>
     */
    public static function allowedCourseTypesForCollege(int $collegeId): array
    {
        $all = \App\Helpers\CourseTypeRules::ALL_TYPES;
        if ($collegeId < 1 || self::isSelfContainedCollege($collegeId)) {
            return $all;
        }
        $map = self::courseTypeServicingMap();
        $allowed = [];
        foreach ($all as $ct) {
            if (strcasecmp($ct, 'Major') === 0) {
                $allowed[] = $ct;
                continue;
            }
            $ownerId = null;
            foreach ($map as $key => $cid) {
                if (strcasecmp($key, $ct) === 0) {
                    $ownerId = $cid;
                    break;
                }
            }
            if ($ownerId === null || $ownerId < 1 || (int) $ownerId === $collegeId) {
                $allowed[] = $ct;
            }
        }

        return $allowed;
    }
}
