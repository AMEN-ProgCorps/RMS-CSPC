<?php

namespace App\Helpers;

use App\Helpers\DcsPrintTemplateHelper;
use App\Services\DocumentStorageService;
use App\Services\DcsNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Office Intake (non-RFIU DRF / DCN) — create once, then view / print / register handoff.
 *
 * LOCATION: app/Helpers/OfficeIntakeHelper.php (Composer-autoloaded). Do not move under resources/views.
 * UI callers: resources/views/pages/dcs/office-intake/* and Admin Request review pages.
 * Tables: dcs_office_intake_drf / dcs_office_intake_dcn (+ offices, originators, reviewers, approvals).
 * Permission gate: RegisterQueryHelper::canAccessOfficeIntake() / canBrowseAllOfficeIntake().
 *
 * FLOW (happy path):
 *   storeDrf|storeDcn → RFIU listPendingOfficeRequests → beginRegister → RegisterPersistHelper::persist
 *   → markIntakeRegistered / notifyReadyForPrintSign → officeMayPrintIntake.
 *
 * DEBUG MAP (symptom → start here):
 *   My DCN/DRF crash / blank originator     → hydrateIntakeOriginators, findOfficeDcn/Drf, listMy*
 *   403 on office form                      → userCanAccessOfficeIntakeRecord, applyOwnOfficeIntakeScope
 *   Print locked for office                 → officeMayPrintIntake, rfio_print_notified_at, notifyReadyForPrintSign
 *   Proceed to Register disabled / wrong URL→ beginRegister, isIntakeClaimedPending, registerContinueUrl
 *   Duplicate DCN/DRF blocked               → findOpenDuplicate*, assertNoOpenDuplicate*
 *   Wrong register prefill                  → registerPrefillForDrf/Dcn, resolveOfficeDcnDocument
 *   Inventory / incoming counts wrong       → officeDocument*, applyOffice*Scope, bumpOfficeInventoryCache
 *
 * Related helpers: RegisterPersistHelper (writes), RegisterQueryHelper (access + masterlist reads).
*/
class OfficeIntakeHelper
{
    public const IMMUTABLE_MESSAGE = 'This document cannot be edited.';

    public const DRF_TABLE = 'dcs_office_intake_drf';

    public const DCN_TABLE = 'dcs_office_intake_dcn';

    public const DRF_OFFICES_TABLE = 'dcs_office_drf_offices';

    public const DCN_OFFICES_TABLE = 'dcs_office_dcn_offices';

    public const REVIEWERS_TABLE = 'dcs_office_dcn_reviewers';

    public const APPROVALS_TABLE = 'dcs_office_dcn_approvals';

    /** @var array<string, bool> */
    private static array $tableExistsMemo = [];

    /** @var array<string, bool> */
    private static array $columnExistsMemo = [];

    private static function hasTableCached(string $table): bool
    {
        if (array_key_exists($table, self::$tableExistsMemo)) {
            return self::$tableExistsMemo[$table];
        }

        try {
            $exists = (bool) Cache::remember(
                'dcs.ofi.schema.tbl.' . $table,
                600,
                fn () => Schema::hasTable($table)
            );
        } catch (\Throwable) {
            $exists = Schema::hasTable($table);
        }

        return self::$tableExistsMemo[$table] = $exists;
    }

    private static function hasColumnCached(string $table, string $column): bool
    {
        $key = $table . '.' . $column;
        if (array_key_exists($key, self::$columnExistsMemo)) {
            return self::$columnExistsMemo[$key];
        }

        try {
            $exists = (bool) Cache::remember(
                'dcs.ofi.schema.col.' . $key,
                600,
                fn () => Schema::hasColumn($table, $column)
            );
        } catch (\Throwable) {
            $exists = Schema::hasColumn($table, $column);
        }

        return self::$columnExistsMemo[$key] = $exists;
    }

    // =====================================================================
    // SECTION: ACCESS & OWNERSHIP — who may open / print office intake forms
    // =====================================================================
    
    /**
     * Returns the office-intake table name for a form type (`drf` or `dcn`).
     *
     * DEBUG: wrong table/type mixups on My DRF vs My DCN → check the type argument here.
     */
    public static function intakeTable(string $type): string
    {
        return $type === 'dcn' ? self::DCN_TABLE : self::DRF_TABLE;
    }

    /**
     * Tells whether the signed-in user is allowed to use Office Intake (My DRF / My DCN).
     *
     * DEBUG: Office Intake missing from nav / 403 on office pages → canAccessOfficeIntake().
     */
    public static function canAccessIntake(): bool
    {
        return RegisterQueryHelper::canAccessOfficeIntake();
    }

    /**
     * Stops the request with 403 if the user cannot use Office Intake.
     *
     * DEBUG: unexpected 403 on create/show → this guard or canAccessIntake().
     */
    public static function assertCanAccessIntake(): void
    {
        abort_unless(self::canAccessIntake(), 403, 'You do not have access to office DRF/DCN intake.');
    }

    /**
     * Allows print/view for office creators and RFIU reviewers of an intake form.
     *
     * DEBUG: print/view 403 → officeMayPrintIntake() and ownership asserts.
     */
    /**
     * Stops with 403 when print is still locked (CSS/JS alone is not enough).
     * RFIU/reviewers (canBrowseAllOfficeIntake) always pass via officeMayPrintIntake.
     */
    public static function assertOfficeIntakePrintAllowed(?object $record = null, bool $viewerMode = false): void
    {
        self::assertCanAccessIntake();
        if ($record === null) {
            return;
        }

        abort_unless(
            self::officeMayPrintIntake($record),
            403,
            'Print unlocks after RFIU confirms this form and notifies you to print and sign.'
        );
    }

    /**
     * True when an intake form is still awaiting Document Controller approval
     * (non-originating DCN or linked DRF, or pending DRF date-edit request).
     */
    private static function intakeNeedsApproval(?object $record): bool
    {
        if ($record === null) {
            return false;
        }
        $nonOriginSt = strtolower(trim((string) ($record->non_origin_approval_status ?? '')));
        if (in_array($nonOriginSt, ['pending', 'rejected'], true)) {
            return true;
        }
        $dateEditSt = strtolower(trim((string) ($record->date_edit_status ?? '')));
        if ($dateEditSt === 'pending') {
            return true;
        }
        $sourceDcnId = (int) ($record->source_office_dcn_id ?? 0);
        if ($sourceDcnId > 0 && self::hasTableCached('dcs_office_intake_dcn') && self::hasColumnCached('dcs_office_intake_dcn', 'non_origin_approval_status')) {
            $dcnSt = strtolower(trim((string) (DB::table('dcs_office_intake_dcn')->where('id', $sourceDcnId)->value('non_origin_approval_status') ?? '')));
            if (in_array($dcnSt, ['pending', 'rejected'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Tells whether an office user may print this form (only after RFIU unlocks print).
     *
     * DEBUG: Print button locked after RFIU notice → rfio_print_notified_at + this method.
     */
    public static function officeMayPrintIntake(?object $record): bool
    {
        if (RegisterQueryHelper::canBrowseAllOfficeIntake()) {
            return true;
        }
        if ($record === null) {
            return false;
        }
        if (! empty($record->rfio_print_notified_at)) {
            return true;
        }
        if (\App\Services\DcsGovernanceService::isOfficeSelfPrintAllowed()) {
            return ! self::intakeNeedsApproval($record);
        }

        return false;
    }

    /**
     * Returns which intake form ids are unlocked for printing and/or editing (used by live unlock polling).
     *
     * DEBUG: print/edit-unlock polling never unlocks → print-ready API + this method.
     * @param  list<int>  $ids
     * @return array{ready: list<int>, edit_ready: list<int>, edit_reasons: array<string, array{reason: string, html: string}>}
     */
    public static function officeIntakePrintReadyIds(string $type, array $ids): array
    {
        $type = strtolower($type);
        abort_unless(in_array($type, ['drf', 'dcn'], true), 404);
        self::assertCanAccessIntake();

        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', $ids)))), 0, 50);
        $empty = ['ready' => [], 'edit_ready' => [], 'edit_reasons' => [], 'statuses' => []];
        if ($ids === []) {
            return $empty;
        }

        $table = $type === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
        if (! self::hasTableCached($table)) {
            return $empty;
        }

        $hasPrintCol = self::hasColumnCached($table, 'rfio_print_notified_at');
        $hasPrintRemarksCol = self::hasColumnCached($table, 'rfio_print_remarks');
        $hasPrintedCol = self::hasColumnCached($table, 'office_printed_at');
        $hasEditCol = self::hasColumnCached($table, 'edit_unlocked_at');
        $hasReasonCol = self::hasColumnCached($table, 'edit_unlock_reason');
        $hasRegAtCol = self::hasColumnCached($table, 'rfio_registered_at');
        $hasRegIdCol = self::hasColumnCached($table, 'registered_request_id');
        $hasNonOriginCol = $type === 'dcn' && self::hasColumnCached($table, 'non_origin_approval_status');
        if (! $hasPrintCol && ! $hasEditCol) {
            return $empty;
        }

        $select = ['id'];
        if ($hasPrintCol) {
            $select[] = 'rfio_print_notified_at';
        }
        if ($hasPrintRemarksCol) {
            $select[] = 'rfio_print_remarks';
        }
        if ($hasPrintedCol) {
            $select[] = 'office_printed_at';
        }
        if ($hasEditCol) {
            $select[] = 'edit_unlocked_at';
        }
        if ($hasReasonCol) {
            $select[] = 'edit_unlock_reason';
        }
        if ($hasRegAtCol) {
            $select[] = 'rfio_registered_at';
        }
        if ($hasRegIdCol) {
            $select[] = 'registered_request_id';
        }
        if ($hasNonOriginCol) {
            $select[] = 'non_origin_approval_status';
        }
        if (self::hasColumnCached($table, 'date_edit_status')) {
            $select[] = 'date_edit_status';
        }
        if ($type === 'drf' && self::hasColumnCached($table, 'source_office_dcn_id')) {
            $select[] = 'source_office_dcn_id';
        }

        $isReviewer = RegisterQueryHelper::canBrowseAllOfficeIntake();
        $query = DB::table($table)->whereIn('id', $ids);
        if (! $isReviewer) {
            $userId = (int) auth()->id();
            $officeId = (int) (RegisterQueryHelper::currentOfficeId() ?? 0);
            $query->where(function ($q) use ($userId, $officeId, $table) {
                if ($userId > 0) {
                    $q->where('created_by', $userId);
                }
                if ($officeId > 0) {
                    $detailsTable = self::hasTableCached('sys_account_details') ? 'sys_account_details' : 'account_details';
                    $q->orWhereExists(function ($officeQ) use ($officeId, $detailsTable, $table) {
                        $officeQ->select(DB::raw(1))
                            ->from($detailsTable . ' as ofi_ad')
                            ->whereColumn('ofi_ad.account_id', $table . '.created_by')
                            ->where('ofi_ad.office_id', $officeId);
                    });
                }
            });
        }

        $ready = [];
        $editReady = [];
        $editReasons = [];
        $printRemarks = [];
        $statuses = [];
        foreach ($query->get($select) as $row) {
            $rowId = (int) $row->id;
            // Draft-linked registrations (is_draft = true) are NOT registered yet —
            // delegate to isIntakeRegistered() which enforces intakeRegistrationMeta rules.
            $isReg = self::isIntakeRegistered($type, $rowId);
            $nonOriginSt = $hasNonOriginCol ? strtolower(trim((string) ($row->non_origin_approval_status ?? ''))) : '';
            $isEditUnlocked = $hasEditCol && ! empty($row->edit_unlocked_at);
            $selfPrintAllowed = \App\Services\DcsGovernanceService::isOfficeSelfPrintAllowed() && ! self::intakeNeedsApproval($row);
            $isPrintNotified = ($hasPrintCol && ! empty($row->rfio_print_notified_at)) || $selfPrintAllowed;
            $isPrinted = $hasPrintedCol && ! empty($row->office_printed_at);

            if ($isPrintNotified) {
                $ready[] = $rowId;
                if ($hasPrintRemarksCol) {
                    $pr = trim((string) ($row->rfio_print_remarks ?? ''));
                    if ($pr !== '') {
                        $printRemarks[(string) $rowId] = [
                            'remarks' => $pr,
                            'html' => self::linkifyHtml($pr),
                        ];
                    }
                }
            }
            if (! $isReviewer && $isEditUnlocked && ! $isReg) {
                $editReady[] = $rowId;
                $reason = $hasReasonCol ? trim((string) ($row->edit_unlock_reason ?? '')) : '';
                if ($reason !== '') {
                    $editReasons[(string) $rowId] = [
                        'reason' => $reason,
                        'html' => self::linkifyHtml($reason),
                    ];
                }
            }

            if ($isReg) {
                $statuses[(string) $rowId] = ['key' => 'registered', 'label' => 'Registered', 'cls' => 'is-registered'];
            } elseif ($nonOriginSt === 'rejected') {
                $statuses[(string) $rowId] = ['key' => 'rejected', 'label' => 'Rejected', 'cls' => 'is-rejected'];
            } elseif ($nonOriginSt === 'pending') {
                $statuses[(string) $rowId] = ['key' => 'approval', 'label' => 'Awaiting approval', 'cls' => 'is-approval'];
            } elseif (! $isReviewer && $isEditUnlocked) {
                $statuses[(string) $rowId] = ['key' => 'correction', 'label' => 'Needs correction', 'cls' => 'is-correction'];
            } elseif ($isPrintNotified && ! $isPrinted) {
                $statuses[(string) $rowId] = ['key' => 'print_ready', 'label' => 'Ready to print', 'cls' => 'is-print-ready'];
            } elseif ($isPrintNotified && $isPrinted) {
                $statuses[(string) $rowId] = ['key' => 'printed', 'label' => 'Printed', 'cls' => 'is-printed'];
            } else {
                $statuses[(string) $rowId] = ['key' => 'pending', 'label' => 'Awaiting RFIU', 'cls' => 'is-pending'];
            }
        }

        return [
            'ready' => $ready,
            'edit_ready' => $editReady,
            'edit_reasons' => $editReasons,
            'print_remarks' => $printRemarks,
            'statuses' => $statuses,
        ];
    }

    /**
     * Limits My DRF/DCN queries to the current office (or the user’s own unlinked drafts).
     *
     * DEBUG: wrong office sees another office forms (or empty list) → this scope.
     */
    public static function applyOwnOfficeIntakeScope($query, string $alias, string $type): void
    {
        if (RegisterQueryHelper::canBrowseAllOfficeIntake()) {
            return;
        }

        $type = strtolower($type);
        $userId = (int) auth()->id();
        $officeId = (int) (RegisterQueryHelper::currentOfficeId() ?? 0);
        $linkTable = $type === 'dcn' ? self::DCN_OFFICES_TABLE : self::DRF_OFFICES_TABLE;
        $linkFk = $type === 'dcn' ? 'office_intake_dcn_id' : 'office_intake_drf_id';

        $query->where(function ($q) use ($alias, $userId, $officeId, $linkTable, $linkFk) {
            if ($officeId > 0 && self::hasTableCached($linkTable)) {
                $q->whereExists(function ($officeQ) use ($alias, $officeId, $linkTable, $linkFk) {
                    $officeQ->select(DB::raw(1))
                        ->from($linkTable.' as ofi_lnk')
                        ->whereColumn('ofi_lnk.'.$linkFk, $alias.'.id')
                        ->where('ofi_lnk.office_id', $officeId);
                });
            }

            // Own drafts/forms with no office links yet (still creating).
            $q->orWhere(function ($own) use ($alias, $userId, $linkTable, $linkFk) {
                if ($userId > 0) {
                    $own->where($alias.'.created_by', $userId);
                } else {
                    $own->whereRaw('1 = 0');
                }

                if (self::hasTableCached($linkTable)) {
                    $own->whereNotExists(function ($anyLink) use ($alias, $linkTable, $linkFk) {
                        $anyLink->select(DB::raw(1))
                            ->from($linkTable.' as ofi_any')
                            ->whereColumn('ofi_any.'.$linkFk, $alias.'.id');
                    });
                }
            });
        });
    }

    /**
     * Tells whether the user may open a specific office DRF/DCN record.
     *
     * DEBUG: 403 on show/edit for own office form → linked offices / created_by here.
     */
    public static function userCanAccessOfficeIntakeRecord(object $record, string $type): bool
    {
        if (RegisterQueryHelper::canBrowseAllOfficeIntake()) {
            return true;
        }

        $userId = (int) auth()->id();
        if ($userId > 0 && (int) ($record->created_by ?? 0) === $userId) {
            $officeId = (int) (RegisterQueryHelper::currentOfficeId() ?? 0);
            $type = strtolower($type);
            $linkTable = $type === 'dcn' ? self::DCN_OFFICES_TABLE : self::DRF_OFFICES_TABLE;
            $linkFk = $type === 'dcn' ? 'office_intake_dcn_id' : 'office_intake_drf_id';
            $recordId = (int) ($record->id ?? 0);

            if ($officeId > 0 && $recordId > 0 && self::hasTableCached($linkTable)) {
                $linkedIds = DB::table($linkTable)->where($linkFk, $recordId)->pluck('office_id')->map(fn ($id) => (int) $id)->all();
                if ($linkedIds !== [] && ! in_array($officeId, $linkedIds, true)) {
                    return false;
                }
            }

            return true;
        }

        $officeId = (int) (RegisterQueryHelper::currentOfficeId() ?? 0);
        if ($officeId < 1) {
            return false;
        }

        $type = strtolower($type);
        $linkTable = $type === 'dcn' ? self::DCN_OFFICES_TABLE : self::DRF_OFFICES_TABLE;
        $linkFk = $type === 'dcn' ? 'office_intake_dcn_id' : 'office_intake_drf_id';
        $recordId = (int) ($record->id ?? 0);
        if ($recordId < 1 || ! self::hasTableCached($linkTable)) {
            return false;
        }

        return DB::table($linkTable)->where($linkFk, $recordId)->where('office_id', $officeId)->exists();
    }

    /**
     * Stops with 403 if the user may not view this office DRF.
     *
     * DEBUG: DRF show 403 → userCanAccessOfficeIntakeRecord(drf).
     */
    public static function assertOwnsDrf(object $drf): void
    {
        abort_unless(
            self::userCanAccessOfficeIntakeRecord($drf, 'drf'),
            403,
            'You can only view Document Request Forms from your office.'
        );
    }

    /**
     * Stops with 403 if the user may not view this office DCN.
     *
     * DEBUG: DCN show 403 → userCanAccessOfficeIntakeRecord(dcn).
     */
    public static function assertOwnsDcn(object $dcn): void
    {
        abort_unless(
            self::userCanAccessOfficeIntakeRecord($dcn, 'dcn'),
            403,
            'You can only view Document Change Notices from your office.'
        );
    }

    /**
     * Redirects back when the intake form is locked and must not be edited.
     *
     * DEBUG: unexpected edit blocked → canOfficeEditIntake / isIntakeRegistered.
     */
    public static function rejectMutation(): RedirectResponse
    {
        return redirect()->back()->with('error', self::IMMUTABLE_MESSAGE);
    }

    /**
     * Loads the current office’s Document Request Forms for My DRF.
     *
     * DEBUG: My DRF empty or wrong rows → loadMyIntakeRows + applyOwnOfficeIntakeScope.
     * @param  array{limit?: int|null, with_submission?: bool, action_only?: bool}  $options
     * @return \Illuminate\Support\Collection<int, object>
     */
    // =====================================================================
    // SECTION: MY DRF / MY DCN LISTS — office dashboard tables & pipeline chips
    // =====================================================================
    
    public static function listMyDrf(array $options = [])
    {
        return self::loadMyIntakeRows('drf', $options);
    }

    /**
     * Loads the current office’s Document Change Notices for My DCN.
     *
     * DEBUG: My DCN crash on originator → hydrateIntakeOriginators; empty list → scope.
     * @param  array{limit?: int|null, with_submission?: bool, action_only?: bool}  $options
     * @return \Illuminate\Support\Collection<int, object>
     */
    public static function listMyDcn(array $options = [])
    {
        return self::loadMyIntakeRows('dcn', $options);
    }

    /**
     * Paginates My DRF for the office index page.
     *
     * DEBUG: pagination/filter issues on My DRF → paginateMyIntakeRows.
     */
    public static function paginateMyDrf(int $perPage = 25, bool $withSubmissionMeta = false, string $search = '', string $status = 'all')
    {
        return self::paginateMyIntakeRows('drf', $perPage, $withSubmissionMeta, $search, $status);
    }

    /**
     * Paginates My DCN for the office index page.
     *
     * DEBUG: My DCN index issues → paginateMyIntakeRows + hydrateIntakeOriginators.
     */
    public static function paginateMyDcn(int $perPage = 25, bool $withSubmissionMeta = false, string $search = '', string $status = 'all')
    {
        return self::paginateMyIntakeRows('dcn', $perPage, $withSubmissionMeta, $search, $status);
    }

    /**
     * Dashboard pipeline chips without loading full list UIs.
     * @return array{total: int, registered: int, correction: int, print_ready: int, printed: int, submitted: int}
     */
    public static function officeIntakePipelineCounts(string $type): array
    {
        $type = strtolower($type) === 'dcn' ? 'dcn' : 'drf';
        $userId = (int) auth()->id();

        return self::rememberOfficeInventory(
            'pipeline.'.$type.'.'.$userId,
            function () use ($type) {
                $table = $type === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
                $alias = $type;
                $empty = [
                    'total' => 0,
                    'registered' => 0,
                    'correction' => 0,
                    'print_ready' => 0,
                    'printed' => 0,
                    'rejected' => 0,
                    'submitted' => 0,
                ];
                if (! self::hasTableCached($table)) {
                    return $empty;
                }

                self::ensureOfficePrintedColumns($table);
                self::reconcileClaimedIntakesWithRegistrations();

                $query = DB::table($table.' as '.$alias);
                self::applyOwnOfficeIntakeScope($query, $alias, $type);

                $hasReqId = self::hasColumnCached($table, 'registered_request_id');
                $hasRegisteredAt = self::hasColumnCached($table, 'rfio_registered_at');
                $hasUnlock = self::hasColumnCached($table, 'edit_unlocked_at');
                $hasPrint = self::hasColumnCached($table, 'rfio_print_notified_at');
                $hasPrinted = self::hasColumnCached($table, 'office_printed_at');
                $hasDraftCol = $hasReqId
                    && self::hasTableCached('dcs_document_requests')
                    && self::hasColumnCached('dcs_document_requests', 'is_draft');

                if ($hasDraftCol) {
                    $query->leftJoin('dcs_document_requests as ofi_pipe_req', 'ofi_pipe_req.id', '=', $alias.'.registered_request_id');
                }

                $isDraft = $hasDraftCol
                    ? '(COALESCE('.$alias.'.registered_request_id, 0) > 0 AND COALESCE(ofi_pipe_req.is_draft, false) = true)'
                    : 'false';
                $looksRegistered = 'false';
                if ($hasRegisteredAt && $hasReqId) {
                    $looksRegistered = '('.$alias.'.rfio_registered_at IS NOT NULL OR COALESCE('.$alias.'.registered_request_id, 0) > 0)';
                } elseif ($hasRegisteredAt) {
                    $looksRegistered = '('.$alias.'.rfio_registered_at IS NOT NULL)';
                } elseif ($hasReqId) {
                    $looksRegistered = '(COALESCE('.$alias.'.registered_request_id, 0) > 0)';
                }
                $hasNonOriginStatus = $type === 'dcn' && self::hasColumnCached($table, 'non_origin_approval_status');
                $isRegistered = '('.$looksRegistered.' AND NOT '.$isDraft.')';
                $isRejected = $hasNonOriginStatus
                    ? "(NOT {$isRegistered} AND LOWER(TRIM(COALESCE({$alias}.non_origin_approval_status, ''))) = 'rejected')"
                    : 'false';
                $isPendingApproval = $hasNonOriginStatus
                    ? "(NOT {$isRegistered} AND NOT {$isRejected} AND LOWER(TRIM(COALESCE({$alias}.non_origin_approval_status, ''))) = 'pending')"
                    : 'false';
                $isCorrection = $hasUnlock
                    ? '(NOT '.$isRegistered.' AND NOT '.$isRejected.' AND NOT '.$isPendingApproval.' AND '.$alias.'.edit_unlocked_at IS NOT NULL)'
                    : 'false';
                $isPrintNotified = $hasPrint
                    ? '(NOT '.$isRegistered.' AND NOT '.$isRejected.' AND NOT '.$isPendingApproval.' AND NOT '.$isCorrection.' AND '.$alias.'.rfio_print_notified_at IS NOT NULL)'
                    : 'false';
                $isPrintReady = $hasPrinted
                    ? '('.$isPrintNotified.' AND '.$alias.'.office_printed_at IS NULL)'
                    : $isPrintNotified;
                $isPrinted = $hasPrinted
                    ? '('.$isPrintNotified.' AND '.$alias.'.office_printed_at IS NOT NULL)'
                    : 'false';

                $row = $query->selectRaw('COUNT(*)::int as total')
                    ->selectRaw('COUNT(*) FILTER (WHERE '.$isRegistered.')::int as registered')
                    ->selectRaw('COUNT(*) FILTER (WHERE '.$isRejected.')::int as rejected')
                    ->selectRaw('COUNT(*) FILTER (WHERE '.$isPendingApproval.')::int as pending_approval')
                    ->selectRaw('COUNT(*) FILTER (WHERE '.$isCorrection.')::int as correction')
                    ->selectRaw('COUNT(*) FILTER (WHERE '.$isPrintReady.')::int as print_ready')
                    ->selectRaw('COUNT(*) FILTER (WHERE '.$isPrinted.')::int as printed')
                    ->first();

                $total = (int) ($row->total ?? 0);
                $registered = (int) ($row->registered ?? 0);
                $rejected = (int) ($row->rejected ?? 0);
                $pendingApproval = (int) ($row->pending_approval ?? 0);
                $correction = (int) ($row->correction ?? 0);
                $printReady = (int) ($row->print_ready ?? 0);
                $printed = (int) ($row->printed ?? 0);

                return [
                    'total' => $total,
                    'registered' => $registered,
                    'rejected' => $rejected,
                    'pending_approval' => $pendingApproval,
                    'correction' => $correction,
                    'print_ready' => $printReady,
                    'printed' => $printed,
                    'submitted' => max(0, $total - $registered - $rejected - $pendingApproval - $correction - $printReady - $printed),
                ];
            },
            20
        );
    }

    /**
     * Loads or finds data for load my intake rows.
     * @param  array{limit?: int|null, with_submission?: bool, action_only?: bool}  $options
     * @return \Illuminate\Support\Collection<int, object>
     */
    private static function loadMyIntakeRows(string $type, array $options = [])
    {
        $type = strtolower($type) === 'dcn' ? 'dcn' : 'drf';
        $table = $type === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
        $alias = $type;
        if (! self::hasTableCached($table)) {
            return collect();
        }

        self::ensureOfficePrintedColumns($table);
        self::reconcileClaimedIntakesWithRegistrations();

        $query = DB::table($table.' as '.$alias);
        self::applyOwnOfficeIntakeScope($query, $alias, $type);
        self::applyIntakeActionOnlyFilter($query, $alias, $table, ! empty($options['action_only']));

        $limit = isset($options['limit']) ? (int) $options['limit'] : null;
        if ($limit !== null && $limit > 0) {
            $query->limit($limit);
        }

        $rows = $query->orderByDesc($alias.'.id')->get(self::intakeListColumns($type));

        return self::enrichIntakeListRows(
            $type,
            $rows,
            array_key_exists('with_submission', $options) ? (bool) $options['with_submission'] : true
        );
    }

    /**
     * Lists or paginates data for paginate my intake rows.
     */
    private static function paginateMyIntakeRows(
        string $type,
        int $perPage = 25,
        bool $withSubmissionMeta = false,
        string $search = '',
        string $status = 'all'
    ) {
        $type = strtolower($type) === 'dcn' ? 'dcn' : 'drf';
        $table = $type === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
        $alias = $type;
        $perPage = max(10, min(100, $perPage));
        $search = trim($search);
        $status = strtolower(trim($status));

        if (! self::hasTableCached($table)) {
            return new \Illuminate\Pagination\LengthAwarePaginator([], 0, $perPage);
        }

        self::ensureOfficePrintedColumns($table);
        self::reconcileClaimedIntakesWithRegistrations();

        $query = DB::table($table.' as '.$alias);
        // Office boundary first — search only filters within the signed-in office.
        self::applyOwnOfficeIntakeScope($query, $alias, $type);
        self::applyOfficeIntakeListSearch($query, $type, $alias, $table, $search);
        self::applyOfficeIntakeStatusFilter($query, $type, $alias, $table, $status);
        $paginator = $query->orderByDesc($alias.'.id')->paginate($perPage, self::intakeListColumns($type));
        $enriched = self::enrichIntakeListRows($type, collect($paginator->items()), $withSubmissionMeta);
        $paginator->setCollection($enriched);

        return $paginator;
    }

    private static function applyOfficeIntakeStatusFilter($query, string $type, string $alias, string $table, string $status): void
    {
        if ($status === '' || $status === 'all') {
            return;
        }

        $hasReqId = self::hasColumnCached($table, 'registered_request_id');
        $hasRegisteredAt = self::hasColumnCached($table, 'rfio_registered_at');
        $hasUnlock = self::hasColumnCached($table, 'edit_unlocked_at');
        $hasPrint = self::hasColumnCached($table, 'rfio_print_notified_at');
        $hasPrinted = self::hasColumnCached($table, 'office_printed_at');
        $hasDraftCol = $hasReqId
            && self::hasTableCached('dcs_document_requests')
            && self::hasColumnCached('dcs_document_requests', 'is_draft');
        $hasNonOriginStatus = $type === 'dcn' && self::hasColumnCached($table, 'non_origin_approval_status');

        if ($hasDraftCol) {
            $query->leftJoin('dcs_document_requests as ofi_st_req', 'ofi_st_req.id', '=', $alias.'.registered_request_id');
        }

        $isDraft = $hasDraftCol
            ? '(COALESCE('.$alias.'.registered_request_id, 0) > 0 AND COALESCE(ofi_st_req.is_draft, false) = true)'
            : 'false';
        $looksRegistered = 'false';
        if ($hasRegisteredAt && $hasReqId) {
            $looksRegistered = '('.$alias.'.rfio_registered_at IS NOT NULL OR COALESCE('.$alias.'.registered_request_id, 0) > 0)';
        } elseif ($hasRegisteredAt) {
            $looksRegistered = '('.$alias.'.rfio_registered_at IS NOT NULL)';
        } elseif ($hasReqId) {
            $looksRegistered = '(COALESCE('.$alias.'.registered_request_id, 0) > 0)';
        }
        $isRegistered = '('.$looksRegistered.' AND NOT '.$isDraft.')';
        $isRejected = $hasNonOriginStatus
            ? "(NOT {$isRegistered} AND LOWER(TRIM(COALESCE({$alias}.non_origin_approval_status, ''))) = 'rejected')"
            : 'false';
        $isPendingApproval = $hasNonOriginStatus
            ? "(NOT {$isRegistered} AND NOT {$isRejected} AND LOWER(TRIM(COALESCE({$alias}.non_origin_approval_status, ''))) = 'pending')"
            : 'false';
        $isCorrection = $hasUnlock
            ? '(NOT '.$isRegistered.' AND NOT '.$isRejected.' AND NOT '.$isPendingApproval.' AND '.$alias.'.edit_unlocked_at IS NOT NULL)'
            : 'false';
        $isPrintNotified = $hasPrint
            ? '(NOT '.$isRegistered.' AND NOT '.$isRejected.' AND NOT '.$isPendingApproval.' AND NOT '.$isCorrection.' AND '.$alias.'.rfio_print_notified_at IS NOT NULL)'
            : 'false';
        $isPrintReady = $hasPrinted
            ? '('.$isPrintNotified.' AND '.$alias.'.office_printed_at IS NULL)'
            : $isPrintNotified;
        $isPrinted = $hasPrinted
            ? '('.$isPrintNotified.' AND '.$alias.'.office_printed_at IS NOT NULL)'
            : 'false';

        match ($status) {
            'registered' => $query->whereRaw($isRegistered),
            'rejected' => $query->whereRaw($isRejected),
            'pending_approval' => $query->whereRaw($isPendingApproval),
            'correction' => $query->whereRaw($isCorrection),
            'print_ready' => $query->whereRaw($isPrintReady),
            'printed' => $query->whereRaw($isPrinted),
            'submitted' => $query->whereRaw("NOT {$isRegistered} AND NOT {$isRejected} AND NOT {$isPendingApproval} AND NOT {$isCorrection} AND NOT {$isPrintNotified}"),
            default => null,
        };
    }

    /**
     * Title / form-no / originator / registered doc-no search on My DRF and My DCN lists.
     * Always applied after applyOwnOfficeIntakeScope — never searches other offices.
     *
     * DCN document_no = number stored on the form (usually the existing controlled doc).
     * Registered masterlist doc_no = number assigned when RFIU completes the request.
     */
    private static function applyOfficeIntakeListSearch($query, string $type, string $alias, string $table, string $search): void
    {
        $search = trim($search);
        if ($search === '') {
            return;
        }
        $like = '%'.addcslashes(mb_strtolower($search), '%_\\').'%';
        $query->where(function ($q) use ($type, $alias, $table, $like) {
            if ($type === 'drf') {
                $q->whereRaw('LOWER(COALESCE('.$alias.'.doc_title, \'\')) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE('.$alias.'.drf_no, \'\')) LIKE ?', [$like]);
                if (self::hasColumnCached($table, 'previous_document_no')) {
                    $q->orWhereRaw('LOWER(COALESCE('.$alias.'.previous_document_no, \'\')) LIKE ?', [$like]);
                }
                if (self::hasColumnCached($table, 'originator_name')) {
                    $q->orWhereRaw('LOWER(COALESCE('.$alias.'.originator_name, \'\')) LIKE ?', [$like]);
                }
            } else {
                $started = false;
                $add = function (string $column) use ($q, $alias, $like, &$started) {
                    $sql = 'LOWER(COALESCE('.$alias.'.'.$column.', \'\')) LIKE ?';
                    if (! $started) {
                        $q->whereRaw($sql, [$like]);
                        $started = true;
                    } else {
                        $q->orWhereRaw($sql, [$like]);
                    }
                };
                if (self::hasColumnCached($table, 'document_title')) {
                    $add('document_title');
                }
                if (self::hasColumnCached($table, 'document_no')) {
                    $add('document_no');
                }
                if (self::hasColumnCached($table, 'previous_document_no')) {
                    $add('previous_document_no');
                }
                if (self::hasColumnCached($table, 'dcn_no')) {
                    $add('dcn_no');
                }
                if (self::hasColumnCached($table, 'originator_name')) {
                    $add('originator_name');
                }
                if (! $started) {
                    $q->whereRaw('1 = 0');
                }
            }

            // After RFIU registers the request, also match the assigned masterlist document no.
            if (
                self::hasColumnCached($table, 'registered_request_id')
                && self::hasTableCached('dcs_masterlist_registration')
            ) {
                $q->orWhereExists(function ($mlQ) use ($alias, $like) {
                    $mlQ->select(DB::raw(1))
                        ->from('dcs_masterlist_registration as ofi_ml_search')
                        ->whereColumn('ofi_ml_search.request_id', $alias.'.registered_request_id')
                        ->whereRaw('LOWER(COALESCE(ofi_ml_search.doc_no, \'\')) LIKE ?', [$like]);
                });
            }
        });
    }

    /**
     * Escape and wrap a list search term for LIKE matching.
     */
    private static function officeListSearchLike(string $search): string
    {
        return '%'.addcslashes(mb_strtolower(trim($search)), '%_\\').'%';
    }

    /**
     * Filter distinct office document rows by doc no / title.
     * Runs on an already office-scoped query (current office only).
     */
    private static function applyOfficeDocumentSearch($query, string $search): void
    {
        $search = trim($search);
        if ($search === '') {
            return;
        }
        $like = self::officeListSearchLike($search);
        $query->where(function ($q) use ($like) {
            $q->whereRaw('LOWER(COALESCE(doc_no, \'\')) LIKE ?', [$like])
                ->orWhereRaw('LOWER(COALESCE(doc_title, \'\')) LIKE ?', [$like]);
        });
    }

    /**
     * Helper used for intake list columns.
     */
    private static function intakeListColumns(string $type): array
    {
        $type = strtolower($type) === 'dcn' ? 'dcn' : 'drf';
        $table = $type === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
        $alias = $type;

        if ($type === 'drf') {
        $cols = [
            'drf.id',
            'drf.drf_no',
            'drf.drf_date',
            'drf.doc_title',
            'drf.created_at',
            'drf.created_by',
        ];
            if (self::hasColumnCached($table, 'originator_name')) {
            $cols[] = 'drf.originator_name';
        }
            foreach (['doc_type_id', 'sub_type_id', 'doc_type_kind', 'source_office_dcn_id', 'date_edit_status'] as $tc) {
                if (self::hasColumnCached($table, $tc)) {
                    $cols[] = 'drf.' . $tc;
                }
            }
        } else {
            $cols = array_values(array_filter([
                'dcn.id',
                'dcn.dcn_no',
                'dcn.dcn_date',
                self::hasColumnCached($table, 'originator_name') ? 'dcn.originator_name' : null,
                self::hasColumnCached($table, 'document_title') ? 'dcn.document_title' : null,
                self::hasColumnCached($table, 'document_no') ? 'dcn.document_no' : null,
                'dcn.created_at',
                'dcn.created_by',
                self::hasColumnCached($table, 'expects_drf') ? 'dcn.expects_drf' : null,
                self::hasColumnCached($table, 'source_masterlist_id') ? 'dcn.source_masterlist_id' : null,
                self::hasColumnCached($table, 'doc_type_id') ? 'dcn.doc_type_id' : null,
                self::hasColumnCached($table, 'sub_type_id') ? 'dcn.sub_type_id' : null,
            ]));
        }

        foreach ([
            'rfio_received_at',
            'rfio_registered_at',
            'rfio_claimed_at',
            'registered_request_id',
            'rfio_print_notified_at',
            'rfio_print_remarks',
            'office_printed_at',
            'edit_unlocked_at',
            'edit_unlock_reason',
            'non_origin_approval_status',
            'non_origin_rejection_reason',
            'original_office_names',
            'visible_to_rfiu_at',
        ] as $column) {
            if (self::hasColumnCached($table, $column)) {
                $cols[] = $alias.'.'.$column;
            }
        }

        return $cols;
    }

    /**
     * Applies a query filter/scope: apply intake action only filter.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     */
    private static function applyIntakeActionOnlyFilter($query, string $alias, string $table, bool $actionOnly): void
    {
        if (! $actionOnly) {
            return;
        }

        $query->where(function ($q) use ($alias, $table) {
            $hasUnlock = self::hasColumnCached($table, 'edit_unlocked_at');
            $hasPrint = self::hasColumnCached($table, 'rfio_print_notified_at');
            $hasPrinted = self::hasColumnCached($table, 'office_printed_at');

            if ($hasUnlock) {
                $q->whereNotNull($alias.'.edit_unlocked_at');
            }
            if ($hasPrint) {
                $q->orWhere(function ($printQ) use ($alias, $hasPrinted) {
                    $printQ->whereNotNull($alias.'.rfio_print_notified_at');
                    if ($hasPrinted) {
                        $printQ->whereNull($alias.'.office_printed_at');
                    }
                });
            }
            if (! $hasUnlock && ! $hasPrint) {
                $q->whereRaw('1 = 0');
            }
        });

        // Skip finished registrations so attention stays small.
        if (self::hasColumnCached($table, 'rfio_registered_at')) {
            $query->whereNull($alias.'.rfio_registered_at');
        }
    }

    /**
     * Batch-enrich intake list rows (registration + optional submission meta).
     *
     * DEBUG: blank/missing fields on list/show → check this hydrator.
     * @param  \Illuminate\Support\Collection<int, object>  $rows
     * @return \Illuminate\Support\Collection<int, object>
     */
    private static function enrichIntakeListRows(string $type, $rows, bool $withSubmissionMeta = true)
    {
        $type = strtolower($type) === 'dcn' ? 'dcn' : 'drf';
        if ($rows->isEmpty()) {
            return collect();
        }

        self::hydrateIntakeOriginators($type, $rows);

        $ids = $rows->pluck('id')->map(fn ($id) => (int) $id)->all();
        $requestIds = $rows
            ->pluck('registered_request_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        $draftByRequest = [];
        if ($requestIds !== [] && self::hasTableCached('dcs_document_requests') && self::hasColumnCached('dcs_document_requests', 'is_draft')) {
            $draftByRequest = DB::table('dcs_document_requests')
                ->whereIn('id', $requestIds)
                ->pluck('is_draft', 'id')
                ->map(fn ($value) => (bool) $value)
                ->all();
        }

        $mlByRequest = [];
        if ($requestIds !== [] && self::hasTableCached('dcs_masterlist_registration')) {
            $mlRows = DB::table('dcs_masterlist_registration')
                ->whereIn('request_id', $requestIds)
                ->orderByDesc('id')
                ->get(['request_id', 'doc_no', 'doc_title', 'revise_no']);
            foreach ($mlRows as $ml) {
                $rid = (int) $ml->request_id;
                if (! isset($mlByRequest[$rid])) {
                    $mlByRequest[$rid] = $ml;
                }
            }
        }

        $officesByParent = [];
        $people = collect();
        if ($withSubmissionMeta) {
            $userIds = $rows->pluck('created_by')->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
            $officeTable = self::hasTableCached('sys_office') ? 'sys_office' : 'office';
            $accDetails = self::hasTableCached('sys_account_details') ? 'sys_account_details' : 'account_details';
            $linkTable = $type === 'dcn' ? self::DCN_OFFICES_TABLE : self::DRF_OFFICES_TABLE;
            $linkFk = $type === 'dcn' ? 'office_intake_dcn_id' : 'office_intake_drf_id';

            if (self::hasTableCached($linkTable) && $ids !== []) {
                $officeRows = DB::table($linkTable.' as d')
                    ->leftJoin($officeTable.' as o', 'o.id', '=', 'd.office_id')
                    ->whereIn('d.'.$linkFk, $ids)
                    ->orderBy('o.office_name')
                    ->get(['d.'.$linkFk.' as parent_id', 'o.office_name', 'o.office_code']);
                foreach ($officeRows as $office) {
                    $label = trim((string) ($office->office_name ?? '')) ?: trim((string) ($office->office_code ?? ''));
                    if ($label === '') {
                        continue;
                    }
                    $officesByParent[(int) $office->parent_id][$label] = $label;
                }
            }

            if ($userIds !== []) {
                $people = DB::table($accDetails.' as ad')
                    ->leftJoin($officeTable.' as o', 'o.id', '=', 'ad.office_id')
                    ->whereIn('ad.account_id', $userIds)
                    ->get(['ad.account_id', 'ad.first_name', 'ad.last_name', 'o.office_name', 'o.office_code'])
                    ->keyBy(fn ($row) => (int) $row->account_id);
            }
        }

        $linkedDrfIds = $type === 'dcn' ? self::linkedDrfIdsForOfficeDcns($ids) : [];

        $sourceRevByMlId = [];
        $latestRevByDocNo = [];
        if ($type === 'dcn' && self::hasTableCached('dcs_masterlist_registration')) {
            $srcMlIds = $rows->pluck('source_masterlist_id')->map(fn ($v) => (int) $v)->filter(fn ($v) => $v > 0)->unique()->values()->all();
            if ($srcMlIds !== []) {
                $sourceRevByMlId = DB::table('dcs_masterlist_registration')
                    ->whereIn('id', $srcMlIds)
                    ->pluck('revise_no', 'id')
                    ->mapWithKeys(fn ($rev, $id) => [(int) $id => $rev !== null ? (int) $rev : null])
                    ->all();
            }
            $lookupDocNos = $rows->pluck('document_no')->map(fn ($v) => strtolower(trim((string) $v)))->filter()->unique()->values()->all();
            if ($lookupDocNos !== []) {
                $revRows = DB::table('dcs_masterlist_registration as ml')
                    ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                    ->whereIn(DB::raw('LOWER(TRIM(ml.doc_no))'), $lookupDocNos)
                    ->orderByDesc('ml.revise_no')
                    ->orderByDesc('ml.id')
                    ->get(['ml.doc_no', 'ml.revise_no']);
                foreach ($revRows as $rr) {
                    $k = strtolower(trim((string) ($rr->doc_no ?? '')));
                    if ($k !== '' && ! array_key_exists($k, $latestRevByDocNo)) {
                        $latestRevByDocNo[$k] = $rr->revise_no !== null ? (int) $rr->revise_no : null;
                    }
                }
            }
        }

        $docTypeNameById = [];
        $sourceTypeByMlId = [];
        $reqTypeByReqId = [];
        if (self::hasTableCached('dcs_doc_types')) {
            $docTypeNameById = DB::table('dcs_doc_types')
                ->pluck('doc_type_name', 'id')
                ->mapWithKeys(fn ($n, $i) => [(int) $i => trim((string) $n)])
                ->all();
            if ($requestIds !== [] && self::hasTableCached('dcs_document_requests')) {
                foreach (DB::table('dcs_document_requests')->whereIn('id', $requestIds)->get(['id', 'doc_type_id', 'sub_type_id']) as $dr) {
                    $reqTypeByReqId[(int) $dr->id] = [
                        'doc_type_id' => (int) ($dr->doc_type_id ?? 0),
                        'sub_type_id' => (int) ($dr->sub_type_id ?? 0),
                    ];
                }
            }
            if ($type === 'dcn' && self::hasTableCached('dcs_masterlist_registration') && self::hasTableCached('dcs_document_requests')) {
                $srcMlIdsForType = $rows->pluck('source_masterlist_id')->map(fn ($v) => (int) $v)->filter(fn ($v) => $v > 0)->unique()->values()->all();
                if ($srcMlIdsForType !== []) {
                    foreach (
                        DB::table('dcs_masterlist_registration as ml')
                            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                            ->whereIn('ml.id', $srcMlIdsForType)
                            ->get(['ml.id', 'dr.doc_type_id', 'dr.sub_type_id']) as $st
                    ) {
                        $sourceTypeByMlId[(int) $st->id] = [
                            'doc_type_id' => (int) ($st->doc_type_id ?? 0),
                            'sub_type_id' => (int) ($st->sub_type_id ?? 0),
                        ];
                    }
                }
                $dcnDocNosForType = $rows->pluck('document_no')->map(fn ($v) => strtolower(trim((string) $v)))->filter()->unique()->values()->all();
                $docNoTypeMap = [];
                if ($dcnDocNosForType !== []) {
                    foreach (
                        DB::table('dcs_masterlist_registration as ml')
                            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                            ->whereIn(DB::raw('LOWER(TRIM(ml.doc_no))'), $dcnDocNosForType)
                            ->orderByDesc('ml.revise_no')
                            ->orderByDesc('ml.id')
                            ->get(['ml.doc_no', 'dr.doc_type_id', 'dr.sub_type_id']) as $dt
                    ) {
                        $k = strtolower(trim((string) ($dt->doc_no ?? '')));
                        if ($k !== '' && ! isset($docNoTypeMap[$k])) {
                            $docNoTypeMap[$k] = [
                                'doc_type_id' => (int) ($dt->doc_type_id ?? 0),
                                'sub_type_id' => (int) ($dt->sub_type_id ?? 0),
                            ];
                        }
                    }
                }
            } else {
                $docNoTypeMap = [];
            }
        } else {
            $docNoTypeMap = [];
        }

        return $rows->map(function ($row) use ($type, $draftByRequest, $mlByRequest, $withSubmissionMeta, $officesByParent, $people, $linkedDrfIds, $sourceRevByMlId, $latestRevByDocNo, $docTypeNameById, $sourceTypeByMlId, $reqTypeByReqId, $docNoTypeMap) {
            $registeredAt = $row->rfio_registered_at ?? null;
            $registeredRequestId = (int) ($row->registered_request_id ?? 0);
            $isDraft = $registeredRequestId > 0 && ! empty($draftByRequest[$registeredRequestId]);
            $isRegistered = (! empty($registeredAt) || $registeredRequestId > 0) && ! $isDraft;

            $ml = $isRegistered && $registeredRequestId > 0 ? ($mlByRequest[$registeredRequestId] ?? null) : null;
            $row->is_registered = $isRegistered;
            $row->registered_doc_no = $ml ? trim((string) ($ml->doc_no ?? '')) : '';
            $row->registered_doc_title = $ml ? trim((string) ($ml->doc_title ?? '')) : '';
            $dtId = (int) ($row->doc_type_id ?? 0);
            $stId = (int) ($row->sub_type_id ?? 0);
            if ($dtId < 1 && $stId < 1 && $registeredRequestId > 0 && isset($reqTypeByReqId[$registeredRequestId])) {
                $dtId = $reqTypeByReqId[$registeredRequestId]['doc_type_id'];
                $stId = $reqTypeByReqId[$registeredRequestId]['sub_type_id'];
            }
            if ($dtId < 1 && $stId < 1 && $type === 'dcn') {
                $srcIdT = (int) ($row->source_masterlist_id ?? 0);
                if ($srcIdT > 0 && isset($sourceTypeByMlId[$srcIdT])) {
                    $dtId = $sourceTypeByMlId[$srcIdT]['doc_type_id'];
                    $stId = $sourceTypeByMlId[$srcIdT]['sub_type_id'];
                } else {
                    $dk = strtolower(trim((string) ($row->document_no ?? '')));
                    if ($dk !== '' && isset($docNoTypeMap[$dk])) {
                        $dtId = $docNoTypeMap[$dk]['doc_type_id'];
                        $stId = $docNoTypeMap[$dk]['sub_type_id'];
                    }
                }
            }
            $dtName = $dtId > 0 ? ($docTypeNameById[$dtId] ?? '') : '';
            $stName = $stId > 0 ? ($docTypeNameById[$stId] ?? '') : '';
            if ($dtName !== '' && $stName !== '' && strcasecmp($dtName, $stName) !== 0) {
                $row->display_doc_type = $dtName . ' › ' . $stName;
            } elseif ($stName !== '') {
                $row->display_doc_type = $stName;
            } elseif ($dtName !== '') {
                $row->display_doc_type = $dtName;
            } elseif (!empty($row->doc_type_kind)) {
                $row->display_doc_type = ucfirst(str_replace('_', ' ', (string) $row->doc_type_kind));
            } else {
                $row->display_doc_type = '';
            }
            if ($type === 'dcn') {
                $dispRev = null;
                if ($ml && $ml->revise_no !== null) {
                    $dispRev = (int) $ml->revise_no;
                } else {
                    $srcId = (int) ($row->source_masterlist_id ?? 0);
                    if ($srcId > 0 && array_key_exists($srcId, $sourceRevByMlId) && $sourceRevByMlId[$srcId] !== null) {
                        $dispRev = (int) $sourceRevByMlId[$srcId];
                    } else {
                        $docKey = strtolower(trim((string) ($row->document_no ?? '')));
                        if ($docKey !== '' && array_key_exists($docKey, $latestRevByDocNo) && $latestRevByDocNo[$docKey] !== null) {
                            $dispRev = (int) $latestRevByDocNo[$docKey];
                        }
                    }
                }
                $row->display_rev_no = $dispRev;
            }

            if ($withSubmissionMeta) {
                $id = (int) $row->id;
                $person = $people->get((int) ($row->created_by ?? 0));
                $office = implode(', ', array_values($officesByParent[$id] ?? []));
                if ($office === '' && $person) {
                    $office = trim((string) ($person->office_name ?? '')) ?: trim((string) ($person->office_code ?? ''));
                }
                $submitter = $person
                    ? trim(trim((string) ($person->first_name ?? '')).' '.trim((string) ($person->last_name ?? '')))
                    : '';
                $row->submitting_office = $office !== '' ? $office : 'Unknown office';
                $row->submitter_name = $submitter !== '' ? $submitter : 'Unknown submitter';
            } else {
                $row->submitting_office = $row->submitting_office ?? '';
                $row->submitter_name = $row->submitter_name ?? '';
            }

            if ($type === 'dcn') {
                $row->linked_drf_id = $linkedDrfIds[(int) $row->id] ?? null;
            }

            $row->pipeline_status = self::intakePipelineStatus($row);

            return $row;
        })->values();
    }

    /**
     * Helper used for intake pipeline status.
     */
    public static function intakePipelineStatus(?object $row): string
    {
        if ($row === null) {
            return 'submitted';
        }
        if (! empty($row->is_registered)) {
            return 'registered';
        }
        $nonOriginStatus = strtolower(trim((string) ($row->non_origin_approval_status ?? '')));
        if ($nonOriginStatus === 'rejected') {
            return 'rejected';
        }
        if ($nonOriginStatus === 'pending') {
            return 'awaiting_approval';
        }
        if (! empty($row->edit_unlocked_at)) {
            return 'correction';
        }
        if (! empty($row->rfio_print_notified_at)) {
            return ! empty($row->office_printed_at) ? 'printed' : 'print_ready';
        }

        return 'submitted';
    }

    /**
     * Mark that the submitting office has printed this unlocked form.
     * Clears the dashboard "Ready to print" action item.
     *
     * DEBUG: print locked/unlocked wrongly → rfio_print_notified_at logic here.
     * @return array{ok: bool, type: string, id: int, printed_at: string|null}
     */
    public static function markOfficeIntakePrinted(string $type, int $id): array
    {
        self::assertCanAccessIntake();
        $type = strtolower($type);
        abort_unless(in_array($type, ['drf', 'dcn'], true), 404);

        $table = $type === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
        self::ensureOfficePrintedColumns($table);
        $record = $type === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);
        abort_unless($record, 404);
        if ($type === 'dcn') {
            self::assertOwnsDcn($record);
        } else {
            self::assertOwnsDrf($record);
        }

        abort_if(self::isIntakeRegistered($type, $id), 422, 'This submission is already registered.');
        abort_unless(self::officeMayPrintIntake($record), 422, 'Print is still locked for this form.');

        $now = now();
        $userId = (int) auth()->id();
        $printedAt = $record->office_printed_at ?? null;

        // RFIU review print must not clear the office dashboard action item.
        if (RegisterQueryHelper::canBrowseAllOfficeIntake() && ! RegisterQueryHelper::isLimitedDcsUser()) {
            return [
                'ok' => true,
                'type' => $type,
                'id' => $id,
                'printed_at' => $printedAt
                    ? \Carbon\Carbon::parse($printedAt)->timezone('Asia/Manila')->format('M d, Y g:i A')
                    : null,
                'skipped' => true,
            ];
        }

        if (self::hasColumnCached($table, 'office_printed_at') && empty($printedAt)) {
            $update = ['updated_at' => $now];
            $update['office_printed_at'] = $now;
            if (self::hasColumnCached($table, 'office_printed_by')) {
                $update['office_printed_by'] = $userId > 0 ? $userId : null;
            }
            DB::table($table)->where('id', $id)->update($update);
            $printedAt = $now;
            RegisterPersistHelper::logAdminChange(
                'Office printed '.strtoupper($type).' #'.$id
            );
            self::bumpOfficeInventoryCache();
        }

        return [
            'ok' => true,
            'type' => $type,
            'id' => $id,
            'printed_at' => $printedAt
                ? \Carbon\Carbon::parse($printedAt)->timezone('Asia/Manila')->format('M d, Y g:i A')
                : null,
        ];
    }

    /**
     * Helper used for ensure office printed columns.
     */
    private static function ensureOfficePrintedColumns(string $table): void
    {
        if (! self::hasTableCached($table)) {
            return;
        }
        if (self::hasColumnCached($table, 'office_printed_at') && self::hasColumnCached($table, 'office_printed_by')) {
            return;
        }

        try {
            Schema::table($table, function ($blueprint) use ($table) {
                if (! Schema::hasColumn($table, 'office_printed_at')) {
                    $blueprint->timestamp('office_printed_at')->nullable();
                }
                if (! Schema::hasColumn($table, 'office_printed_by')) {
                    $blueprint->unsignedInteger('office_printed_by')->nullable();
                }
            });
            self::$columnExistsMemo[$table . '.office_printed_at'] = true;
            self::$columnExistsMemo[$table . '.office_printed_by'] = true;
            Cache::put('dcs.ofi.schema.col.' . $table . '.office_printed_at', true, 600);
            Cache::put('dcs.ofi.schema.col.' . $table . '.office_printed_by', true, 600);
        } catch (\Throwable) {
            // Another request may have added the columns first.
        }
    }

    /**
     * Office dashboard "Needs your action" payload (shared by page + polling API).
     * total: int,
     * incoming_total: int,
     * items: list<array{
     * kind: string,
     * type: string,
     * title: string,
     * meta: string,
     * meta_label: ?string,
     * href: string
     * }>
     * }
     * @param  \Illuminate\Support\Collection<int, object>|null  $drfRows
     * @param  \Illuminate\Support\Collection<int, object>|null  $dcnRows
     * @return array{
     */
    public static function officeDashboardAttentionPayload($drfRows = null, $dcnRows = null): array
    {
        self::assertCanAccessIntake();
        $userId = (int) auth()->id();

        // When callers already have rows, build immediately (no second cache key miss).
        if ($drfRows !== null || $dcnRows !== null) {
            return self::buildOfficeDashboardAttentionPayload(
                $drfRows ?? collect(),
                $dcnRows ?? collect()
            );
        }

        return self::rememberOfficeInventory(
            'attention.'.$userId,
            function () {
                $drfRows = self::loadMyIntakeRows('drf', [
                    'action_only' => true,
                    'with_submission' => false,
                    'limit' => 40,
                ]);
                $dcnRows = self::loadMyIntakeRows('dcn', [
                    'action_only' => true,
                    'with_submission' => false,
                    'limit' => 40,
                ]);

                return self::buildOfficeDashboardAttentionPayload($drfRows, $dcnRows);
            },
            8
        );
    }

    /**
     * Builds or formats data for build office dashboard attention payload.
     * @param  \Illuminate\Support\Collection<int, object>  $drfRows
     * @param  \Illuminate\Support\Collection<int, object>  $dcnRows
     * @return array{total: int, incoming_total: int, items: list<array<string, mixed>>}
     */
    private static function buildOfficeDashboardAttentionPayload($drfRows, $dcnRows): array
    {
        $incomingBreakdown = self::officeIncomingAttentionBreakdown();
        $incomingPending = (int) ($incomingBreakdown['pending'] ?? 0);
        $incomingAppraisable = (int) ($incomingBreakdown['appraisable'] ?? 0);
        $incomingTotal = (int) ($incomingBreakdown['total'] ?? 0);

        $items = collect();
        foreach ($drfRows as $row) {
            if (($row->pipeline_status ?? '') === 'correction') {
                $reason = trim((string) ($row->edit_unlock_reason ?? ''));
                $items->push([
                    'kind' => 'correction',
                    'type' => 'drf',
                    'title' => $row->doc_title ?: ($row->drf_no ?: 'Untitled DRF'),
                    'meta' => $reason !== '' ? $reason : 'RFIU asked for corrections. Open the form, fix the noted items, then resubmit.',
                    'meta_label' => $reason !== '' ? 'RFIU correction message' : 'What to do',
                    'href' => route('dcs.office.drf.edit', $row->id, absolute: false),
                    'sort' => strtotime((string) ($row->edit_unlocked_at ?? $row->created_at ?? 'now')) ?: 0,
                ]);
            } elseif (($row->pipeline_status ?? '') === 'print_ready') {
                $remarks = trim((string) ($row->rfio_print_remarks ?? ''));
                $items->push([
                    'kind' => 'print_ready',
                    'type' => 'drf',
                    'title' => $row->doc_title ?: ($row->drf_no ?: 'Untitled DRF'),
                    'meta' => $remarks !== '' ? $remarks : 'Print is unlocked — print, sign, then submit to RFIU',
                    'meta_label' => $remarks !== '' ? 'RFIU remarks' : null,
                    'href' => route('dcs.office.drf.show', $row->id, absolute: false),
                    'sort' => strtotime((string) ($row->rfio_print_notified_at ?? $row->created_at ?? 'now')) ?: 0,
                ]);
            }
        }
        foreach ($dcnRows as $row) {
            if (($row->pipeline_status ?? '') === 'correction') {
                $reason = trim((string) ($row->edit_unlock_reason ?? ''));
                $items->push([
                    'kind' => 'correction',
                    'type' => 'dcn',
                    'title' => $row->document_title
                        ?? $row->originator_name
                        ?? ($row->dcn_no ?: 'Untitled DCN'),
                    'meta' => $reason !== '' ? $reason : 'RFIU asked for corrections. Open the form, fix the noted items, then resubmit.',
                    'meta_label' => $reason !== '' ? 'RFIU correction message' : 'What to do',
                    'href' => route('dcs.office.dcn.edit', $row->id, absolute: false),
                    'sort' => strtotime((string) ($row->edit_unlocked_at ?? $row->created_at ?? 'now')) ?: 0,
                ]);
            } elseif (($row->pipeline_status ?? '') === 'print_ready') {
                $remarks = trim((string) ($row->rfio_print_remarks ?? ''));
                $items->push([
                    'kind' => 'print_ready',
                    'type' => 'dcn',
                    'title' => $row->document_title
                        ?? $row->originator_name
                        ?? ($row->dcn_no ?: 'Untitled DCN'),
                    'meta' => $remarks !== '' ? $remarks : 'Print is unlocked — print, sign, then submit to RFIU',
                    'meta_label' => $remarks !== '' ? 'RFIU remarks' : null,
                    'href' => route('dcs.office.dcn.show', $row->id, absolute: false),
                    'sort' => strtotime((string) ($row->rfio_print_notified_at ?? $row->created_at ?? 'now')) ?: 0,
                ]);
            }
        }
        if ($incomingPending > 0) {
            $items->push([
                'kind' => 'incoming_receive',
                'type' => 'incoming',
                'title' => $incomingPending === 1
                    ? '1 document needs to be received'
                    : $incomingPending.' documents need to be received',
                'meta' => 'Open Incoming and confirm receipt so these move to your office masterlist.',
                'meta_label' => 'Action needed',
                'href' => route('dcs.office.incoming', absolute: false),
                'sort' => PHP_INT_MAX,
            ]);
        }
        if ($incomingAppraisable > 0) {
            $items->push([
                'kind' => 'incoming_appraise',
                'type' => 'incoming',
                'title' => $incomingAppraisable === 1
                    ? '1 document needs to be appraised'
                    : $incomingAppraisable.' documents need to be appraised',
                'meta' => 'Already received — finish Appraisal so Save and Appraise copies leave Incoming.',
                'meta_label' => 'Action needed',
                'href' => route('dcs.office.incoming', absolute: false),
                'sort' => PHP_INT_MAX - 1,
            ]);
        }

        foreach (\App\Services\DcsCopyRequestService::officeDashboardAttentionItems() as $copyItem) {
            $items->push($copyItem);
        }

        $sorted = $items->sortByDesc('sort')->values();
        $shown = $sorted->take(8)->map(function (array $item) {
            unset($item['sort']);

            return $item;
        })->values()->all();

        return [
            'total' => $sorted->count(),
            'incoming_total' => $incomingTotal,
            'items' => $shown,
        ];
    }

    /**
     * Lists office intakes waiting in the Admin Request queue for RFIU.
     * @return \Illuminate\Support\Collection<int, object>
     */
    // =====================================================================
    // SECTION: RFIU REQUEST QUEUE — pending office forms awaiting registration
    // =====================================================================
    
    public static function listPendingOfficeRequests(?string $typeFilter = null)
    {
        return self::listOfficeRequestsByStage($typeFilter, false);
    }

    /**
     * Completed office DRF/DCN requests (proceeded to registration / registered)
     * so admins can still view them and inspect their correction & approval trail.
     * @return \Illuminate\Support\Collection<int, object>
     */
    public static function listCompletedOfficeRequests(?string $typeFilter = null)
    {
        return self::listOfficeRequestsByStage($typeFilter, true);
    }

    /**
     * @return \Illuminate\Support\Collection<int, object>
     */
    private static function listOfficeRequestsByStage(?string $typeFilter, bool $completedOnly)
    {
        abort_unless(RegisterQueryHelper::canBrowseAllOfficeIntake(), 403);

        $typeFilter = strtolower(trim((string) $typeFilter));
        $drfRows = self::pendingIntakeQueue('drf', $completedOnly);
        $dcnRows = self::pendingIntakeQueue('dcn', $completedOnly);

        $dcnById = $dcnRows->keyBy(fn ($row) => (int) $row->id);
        $pairedDrfIds = [];

        foreach ($drfRows as $drf) {
            $sourceDcnId = (int) ($drf->source_office_dcn_id ?? 0);
            if ($sourceDcnId > 0 && $dcnById->has($sourceDcnId)) {
                $dcn = $dcnById->get($sourceDcnId);
                $dcn->paired = true;
                $dcn->linked_drf_id = (int) $drf->id;
                $dcn->types = ['dcn', 'drf'];
                $dcn->received = ! empty($dcn->received) && ! empty($drf->received);
                $dcn->completed = ! empty($dcn->completed) || ! empty($drf->completed);
                $dcn->completed_at = $dcn->completed_at ?: ($drf->completed_at ?? null);
                $drfTs = strtotime((string) ($drf->created_at ?? '')) ?: 0;
                $dcnTs = strtotime((string) ($dcn->created_at ?? '')) ?: 0;
                if ($drfTs > $dcnTs) {
                    $dcn->created_at = $drf->created_at;
                }
                $pairedDrfIds[(int) $drf->id] = true;
            }
        }

        $items = collect();
        foreach ($dcnRows as $dcn) {
            if (! isset($dcn->paired)) {
                $dcn->paired = false;
                $dcn->linked_drf_id = null;
                $dcn->types = ['dcn'];
            }
            $items->push($dcn);
        }
        foreach ($drfRows as $drf) {
            if (isset($pairedDrfIds[(int) $drf->id])) {
                continue;
            }
            $drf->paired = false;
            $drf->linked_drf_id = null;
            $drf->types = ['drf'];
            $items->push($drf);
        }

        if ($typeFilter === 'drf' || $typeFilter === 'dcn') {
            $items = $items->filter(fn ($row) => in_array($typeFilter, (array) ($row->types ?? [$row->type]), true))->values();
        }

        // Attach trail summaries (correction applied / return history) in one batch query.
        $pairs = [];
        foreach ($items as $item) {
            $pairs[] = [(string) $item->type, (int) $item->id];
            if (! empty($item->linked_drf_id)) {
                $pairs[] = ['drf', (int) $item->linked_drf_id];
            }
        }
        $summaries = self::intakeTrailSummaries($pairs);
        foreach ($items as $item) {
            $primary = $summaries[$item->type.':'.$item->id] ?? null;
            $peer = ! empty($item->linked_drf_id) ? ($summaries['drf:'.$item->linked_drf_id] ?? null) : null;
            $item->has_correction_applied = (! empty($primary['correction_applied']) || ! empty($peer['correction_applied']))
                && empty($item->edit_unlocked);
            $item->has_return_history = ! empty($primary['returned_count']) || ! empty($peer['returned_count']);
            $item->correction_changes_count = (int) (($primary['latest_changes_count'] ?? 0) + ($peer['latest_changes_count'] ?? 0));
        }

        return $items->sortByDesc(function ($row) use ($completedOnly) {
            if ($completedOnly && ! empty($row->completed_at)) {
                return strtotime((string) $row->completed_at) ?: 0;
            }

            return strtotime((string) ($row->created_at ?? '')) ?: 0;
        })->values();
    }

    /**
     * Pending (or completed) office DRF or DCN rows for the Request queue.
     * One query for the rows, one for offices, one for submitters.
     * @return \Illuminate\Support\Collection<int, object>
     */
    private static function pendingIntakeQueue(string $type, bool $completedOnly = false)
    {
        $isDrf = $type === 'drf';
        $table = $isDrf ? 'dcs_office_intake_drf' : 'dcs_office_intake_dcn';
        if (! self::hasTableCached($table)) {
            return collect();
        }

        $alias = $isDrf ? 'drf' : 'dcn';
        self::ensureDateEditColumns($table);
        $hasDateEditCol = self::hasColumnCached($table, 'date_edit_status');
        $hasClaimedCol = self::hasColumnCached($table, 'rfio_claimed_at');
        $hasRegisteredCol = self::hasColumnCached($table, 'rfio_registered_at');
        $hasRegReqCol = self::hasColumnCached($table, 'registered_request_id');
        $query = DB::table($table.' as '.$alias);
        \App\Services\DcsWorkingHoursService::ensureVisibilityColumns();
        if ($completedOnly) {
            $query->where(function ($done) use ($alias, $hasClaimedCol, $hasRegisteredCol, $hasRegReqCol) {
                $any = false;
                if ($hasClaimedCol) {
                    $done->orWhereNotNull($alias.'.rfio_claimed_at');
                    $any = true;
                }
                if ($hasRegisteredCol) {
                    $done->orWhereNotNull($alias.'.rfio_registered_at');
                    $any = true;
                }
                if ($hasRegReqCol) {
                    $done->orWhere($alias.'.registered_request_id', '>', 0);
                    $any = true;
                }
                if (! $any) {
                    $done->whereRaw('1 = 0');
                }
            });
        } else {
            $query->where(function ($outer) use ($alias, $hasDateEditCol, $hasClaimedCol, $hasRegisteredCol, $hasRegReqCol) {
                $outer->where(function ($pending) use ($alias, $hasClaimedCol, $hasRegisteredCol, $hasRegReqCol) {
                    if ($hasClaimedCol) {
                        $pending->whereNull($alias.'.rfio_claimed_at');
                    }
                    if ($hasRegisteredCol) {
                        $pending->whereNull($alias.'.rfio_registered_at');
                    }
                    if ($hasRegReqCol) {
                        $pending->where(function ($q) use ($alias) {
                            $q->whereNull($alias.'.registered_request_id')
                                ->orWhere($alias.'.registered_request_id', 0);
                        });
                    }
                });
                if ($hasDateEditCol) {
                    $outer->orWhere($alias.'.date_edit_status', 'pending');
                }
            });
        }

        if (! $isDrf && self::hasColumnCached($table, 'non_origin_approval_status')) {
            $query->where(function ($q) use ($alias) {
                $q->whereNull($alias.'.non_origin_approval_status')
                    ->orWhere($alias.'.non_origin_approval_status', '!=', 'rejected');
            });
        }
        // DCNs created with "Also create a DRF" checked must not appear in Admin Requests
        // until the office actually submits the paired DRF.
        if (
            ! $isDrf
            && ! $completedOnly
            && self::hasColumnCached($table, 'expects_drf')
            && self::hasTableCached('dcs_office_intake_drf')
            && self::hasColumnCached('dcs_office_intake_drf', 'source_office_dcn_id')
        ) {
            $query->where(function ($q) use ($alias) {
                $q->where($alias.'.expects_drf', false)
                    ->orWhereNull($alias.'.expects_drf')
                    ->orWhereExists(function ($sub) use ($alias) {
                        $sub->select(DB::raw(1))
                            ->from('dcs_office_intake_drf as paired_drf')
                            ->whereColumn('paired_drf.source_office_dcn_id', $alias.'.id');
                        if (self::hasColumnCached('dcs_office_intake_drf', 'deleted_at')) {
                            $sub->whereNull('paired_drf.deleted_at');
                        }
                    });
            });
        }
        if ($isDrf && self::hasColumnCached($table, 'source_office_dcn_id') && self::hasColumnCached('dcs_office_intake_dcn', 'non_origin_approval_status')) {
            $query->whereNotExists(function ($q) use ($alias) {
                $q->select(DB::raw(1))
                    ->from('dcs_office_intake_dcn as rej_dcn')
                    ->whereColumn('rej_dcn.id', $alias.'.source_office_dcn_id')
                    ->where('rej_dcn.non_origin_approval_status', 'rejected');
            });
        }

        $titleColumn = $isDrf
            ? 'doc_title'
            : (self::hasColumnCached($table, 'document_title') ? 'document_title' : 'doc_title');
        $dateColumn = $isDrf ? 'drf_date' : 'dcn_date';
        $select = [
            $alias.'.id',
            $alias.'.'.$titleColumn.' as title',
            $alias.'.'.$dateColumn.' as form_date',
            $alias.'.created_at',
            $alias.'.created_by',
        ];
        if (self::hasColumnCached($table, 'rfio_received_at')) {
            $select[] = $alias.'.rfio_received_at';
        }
        if ($hasClaimedCol) {
            $select[] = $alias.'.rfio_claimed_at';
        }
        if ($hasRegisteredCol) {
            $select[] = $alias.'.rfio_registered_at';
        }
        if ($hasRegReqCol) {
            $select[] = $alias.'.registered_request_id';
        }
        if (self::hasColumnCached($table, 'edit_unlocked_at')) {
            $select[] = $alias.'.edit_unlocked_at';
        }
        if (self::hasColumnCached($table, 'visible_to_rfiu_at')) {
            $select[] = $alias.'.visible_to_rfiu_at';
        }
        if ($isDrf && self::hasColumnCached($table, 'source_office_dcn_id')) {
            $select[] = $alias.'.source_office_dcn_id';
        }
        if (! $isDrf && self::hasColumnCached($table, 'non_origin_approval_status')) {
            $select[] = $alias.'.non_origin_approval_status';
        }
        if (! $isDrf && self::hasColumnCached($table, 'original_office_names')) {
            $select[] = $alias.'.original_office_names';
        }

        if ($hasDateEditCol) {
            $select[] = $alias.'.date_edit_status';
            $select[] = $alias.'.date_edit_reason';
        }

        $rows = $query->orderByDesc($alias.'.id')->get($select);
        if ($rows->isEmpty()) {
            return collect();
        }

        $ids = $rows->pluck('id')->map(fn ($id) => (int) $id)->all();
        $userIds = $rows->pluck('created_by')->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
        $officeTable = self::hasTableCached('sys_office') ? 'sys_office' : 'office';
        $accDetails = self::hasTableCached('sys_account_details') ? 'sys_account_details' : 'account_details';
        $linkTable = $isDrf ? 'dcs_office_drf_offices' : 'dcs_office_dcn_offices';
        $linkFk = $isDrf ? 'office_intake_drf_id' : 'office_intake_dcn_id';

        $officesByParent = [];
        if (self::hasTableCached($linkTable)) {
            $officeRows = DB::table($linkTable.' as d')
                ->leftJoin($officeTable.' as o', 'o.id', '=', 'd.office_id')
                ->whereIn('d.'.$linkFk, $ids)
                ->orderBy('o.office_name')
                ->get(['d.'.$linkFk.' as parent_id', 'o.office_name', 'o.office_code']);
            foreach ($officeRows as $office) {
                $label = trim((string) ($office->office_name ?? '')) ?: trim((string) ($office->office_code ?? ''));
                if ($label === '') {
                    continue;
                }
                $officesByParent[(int) $office->parent_id][$label] = $label;
            }
        }

        $people = collect();
        if ($userIds !== []) {
            $people = DB::table($accDetails.' as ad')
                ->leftJoin($officeTable.' as o', 'o.id', '=', 'ad.office_id')
                ->whereIn('ad.account_id', $userIds)
                ->get(['ad.account_id', 'ad.first_name', 'ad.last_name', 'o.office_name', 'o.office_code'])
                ->keyBy(fn ($row) => (int) $row->account_id);
        }

        $fallbackTitle = $isDrf ? 'Untitled DRF' : 'Untitled DCN';

        return $rows->map(function ($row) use ($type, $officesByParent, $people, $fallbackTitle) {
            $id = (int) $row->id;
            $person = $people->get((int) ($row->created_by ?? 0));
            $office = implode(', ', array_values($officesByParent[$id] ?? []));
            if ($office === '' && $person) {
                $office = trim((string) ($person->office_name ?? '')) ?: trim((string) ($person->office_code ?? ''));
            }
            $submitter = $person
                ? trim(trim((string) ($person->first_name ?? '')).' '.trim((string) ($person->last_name ?? '')))
                : '';

            return (object) [
                'type' => $type,
                'id' => $id,
                'title' => trim((string) ($row->title ?? '')) ?: $fallbackTitle,
                'form_date' => $row->form_date ?? null,
                'created_at' => $row->created_at ?? null,
                'submitting_office' => $office !== '' ? $office : 'Unknown office',
                'submitter_name' => $submitter !== '' ? $submitter : 'Unknown submitter',
                'received' => ! empty($row->rfio_received_at ?? null),
                'edit_unlocked' => ! empty($row->edit_unlocked_at ?? null),
                'completed' => ! empty($row->rfio_registered_at ?? null)
                    || ! empty($row->rfio_claimed_at ?? null)
                    || (int) ($row->registered_request_id ?? 0) > 0,
                'registered' => ! empty($row->rfio_registered_at ?? null)
                    || (int) ($row->registered_request_id ?? 0) > 0,
                'completed_at' => $row->rfio_registered_at ?? $row->rfio_claimed_at ?? null,
                'registered_request_id' => (int) ($row->registered_request_id ?? 0) ?: null,
                'source_office_dcn_id' => (int) ($row->source_office_dcn_id ?? 0),
                'non_origin_approval_status' => strtolower(trim((string) ($row->non_origin_approval_status ?? ''))),
                'original_office_names' => trim((string) ($row->original_office_names ?? '')),
                'date_edit_status' => strtolower(trim((string) ($row->date_edit_status ?? ''))),
                'date_edit_reason' => trim((string) ($row->date_edit_reason ?? '')),
                'is_after_hours' => \App\Services\DcsWorkingHoursService::isRestrictedNow()
                    && ! empty($row->visible_to_rfiu_at)
                    && \Carbon\Carbon::parse($row->visible_to_rfiu_at)->isFuture(),
            ];
        })->values();
    }

    /**
     * Helper used for request review payload.
     */
    public static function requestReviewPayload(string $type, int $id, bool $allowCompleted = false): ?array
    {
        abort_unless(RegisterQueryHelper::canBrowseAllOfficeIntake(), 403);
        $table = strtolower($type) === 'dcn' ? self::DCN_TABLE : self::DRF_TABLE;
        self::ensureDateEditColumns($table);
        $payload = self::modalPayload($type, $id);
        if (! $payload) {
            return null;
        }

        $record = strtolower($type) === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);
        $hasPendingDateEdit = $record
            && strtolower(trim((string) ($record->date_edit_status ?? ''))) === 'pending';

        $isClaimedOrRegistered = ! empty($payload['registered']) || ($record && ! empty($record->rfio_claimed_at));
        $payload['trail'] = self::getIntakeTrail($type, $id);
        $payload['isCompleted'] = $isClaimedOrRegistered;
        $payload['isRegistered'] = ! empty($payload['registered']);
        $payload['completedAt'] = $record?->rfio_registered_at ?? $record?->rfio_claimed_at ?? null;
        $payload['registeredRequestId'] = (int) ($record?->registered_request_id ?? 0) ?: null;

        if ($isClaimedOrRegistered) {
            if ($hasPendingDateEdit) {
                $payload['isDateEditReview'] = true;

                return $payload;
            }
            if ($allowCompleted) {
                return $payload;
            }

            return null;
        }

        return $payload;
    }

    /**
     * A DCN, including one that also has a DRF, registers as a revision of the
     * document the office selected. A DRF with no DCN registers as a new document.
     * Same syllabi context already registered → edit URL (merge faculty onto that pack).
     * @return array{registerType: string, intakeType: string, intakeId: int, registerUrl: string, mergeRequestId?: int|null}
     */
    public static function registrationTarget(string $type, int $id): array
    {
        $type = strtolower($type);
        $intakeType = $type;
        $intakeId = $id;
        $registerType = 'new';
        $mergeRequestId = null;

        if ($type === 'dcn') {
            $registerType = 'revised';
        } elseif ($type === 'drf') {
            $linkedDcnId = self::findSourceDcnIdForOfficeDrf($id);
            if ($linkedDcnId) {
                $registerType = 'revised';
                $intakeType = 'dcn';
                $intakeId = $linkedDcnId;
            } else {
                $drf = self::findOfficeDrf($id);
                $previousNo = trim((string) ($drf->previous_document_no ?? ''));
                if ($previousNo !== '') {
                    $registerType = 'recurring';
                }
                // Both New and Recurring Syllabi/TOS DRFs merge into the existing
                // registration for that college + course type + semester + school year when present.
                $mergeRequestId = self::existingSyllabiRequestIdForDrf($drf);
            }
        }

        if ($mergeRequestId) {
            return [
                'registerType' => 'edit',
                'intakeType' => $intakeType,
                'intakeId' => $intakeId,
                'mergeRequestId' => $mergeRequestId,
                'registerUrl' => route('dcs.register.edit', [
                    'id' => $mergeRequestId,
                    'intake' => $intakeType,
                    'intake_id' => $intakeId,
                ], absolute: false),
            ];
        }

        return [
            'registerType' => $registerType,
            'intakeType' => $intakeType,
            'intakeId' => $intakeId,
            'mergeRequestId' => null,
            'registerUrl' => route('dcs.register.create', [
                'type' => $registerType,
                'intake' => $intakeType,
                'intake_id' => $intakeId,
            ], absolute: false),
        ];
    }

    /**
     * Existing controlled syllabi request for this office DRF's college/course-type/semester/S/Y.
     * When present, Proceed should open Edit (merge faculty) instead of a new Register.
     */
    public static function existingSyllabiRequestIdForDrf(?object $drf): ?int
    {
        if (! $drf) {
            return null;
        }
        $ctx = self::officeDrfSyllabiContextFromRow($drf);
        if (empty($ctx['is_syllabi'])) {
            return null;
        }
        $collegeId = (int) ($ctx['college_id'] ?? 0);
        $programId = (int) ($ctx['program_id'] ?? 0);
        $semesterId = (int) ($ctx['semester_id'] ?? 0);
        $schoolYearId = (int) ($ctx['school_year_id'] ?? 0);
        $courseType = trim((string) ($ctx['course_type'] ?? ''));
        $subTypeId = (int) ($drf->sub_type_id ?? 0);
        if ($collegeId < 1 || $semesterId < 1 || $schoolYearId < 1 || $courseType === '') {
            return null;
        }

        $duplicate = RegisterPersistHelper::findSyllabiContextDuplicate(
            $collegeId,
            0,
            $semesterId,
            $schoolYearId,
            $courseType,
            $subTypeId > 0 ? $subTypeId : null,
            null
        );

        $requestId = (int) ($duplicate->request_id ?? 0);
        if ($requestId > 0) {
            return $requestId;
        }

        // Also match an active draft registration for the same college + course type + semester + S/Y
        // (including multi-program drafts when a follow-up request covers a subset/single program).
        $currentDrfId = (int) ($drf->id ?? 0);
        if (self::hasTableCached('dcs_syllabi') && self::hasTableCached('dcs_document_requests')) {
            $draftQ = DB::table('dcs_syllabi as s')
                ->join('dcs_document_requests as dr', 'dr.id', '=', 's.request_id')
                ->where('s.college_id', $collegeId)
                ->where('s.semester_id', $semesterId)
                ->where(function ($syQ) use ($schoolYearId) {
                    $syQ->where('s.school_year_id', $schoolYearId)
                        ->orWhere(function ($nullSy) use ($schoolYearId) {
                            $nullSy->whereNull('s.school_year_id')
                                ->whereExists(function ($drfSub) use ($schoolYearId) {
                                    $drfSub->select(DB::raw(1))
                                        ->from('dcs_office_intake_drf as ofi_d')
                                        ->whereColumn('ofi_d.registered_request_id', 's.request_id')
                                        ->where('ofi_d.school_year_id', $schoolYearId);
                                });
                        });
                });
            if ($subTypeId > 0) {
                $draftQ->where('dr.sub_type_id', $subTypeId);
            }
            if (self::hasColumnCached('dcs_document_requests', 'deleted_at')) {
                $draftQ->whereNull('dr.deleted_at');
            }
            if (self::hasColumnCached('dcs_program_courses', 'course_type')) {
                $draftQ->join('dcs_program_courses as pc', 'pc.id', '=', 's.course_id')
                    ->where('pc.course_type', $courseType);
            }
            $draftMatch = $draftQ->orderByDesc('s.request_id')->value('s.request_id');
            if ((int) $draftMatch > 0) {
                return (int) $draftMatch;
            }
        }

        // Fallback: another DRF in the same college/semester/S/Y/sub-type/course-type that already
        // proceeded to registration (even if its draft has not saved syllabi rows yet).
        if (
            self::hasTableCached(self::DRF_TABLE)
            && self::hasColumnCached(self::DRF_TABLE, 'registered_request_id')
            && self::hasTableCached('dcs_document_requests')
        ) {
            $peerQ = DB::table(self::DRF_TABLE . ' as peer')
                ->join('dcs_document_requests as dr', 'dr.id', '=', 'peer.registered_request_id')
                ->where('peer.college_id', $collegeId)
                ->where('peer.semester_id', $semesterId)
                ->where('peer.school_year_id', $schoolYearId)
                ->where('peer.registered_request_id', '>', 0);
            if ($currentDrfId > 0) {
                $peerQ->where('peer.id', '!=', $currentDrfId);
            }
            if ($subTypeId > 0 && self::hasColumnCached(self::DRF_TABLE, 'sub_type_id')) {
                $peerQ->where('peer.sub_type_id', $subTypeId);
            }
            if (self::hasColumnCached('dcs_document_requests', 'deleted_at')) {
                $peerQ->whereNull('dr.deleted_at');
            }
            foreach ($peerQ->orderByDesc('peer.registered_request_id')->get(['peer.*']) as $peerRow) {
                $peerCtx = self::officeDrfSyllabiContextFromRow($peerRow);
                if (trim((string) ($peerCtx['course_type'] ?? '')) === $courseType) {
                    $peerReqId = (int) ($peerRow->registered_request_id ?? 0);
                    if ($peerReqId > 0) {
                        return $peerReqId;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Builds the Register URL used after Proceed / resume claim.
     */
    public static function registerContinueUrl(string $type, int $id): string
    {
        return self::registrationTarget($type, $id)['registerUrl'];
    }

    /**
     * Tells whether RFIU started registration but has not finished yet.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function isIntakeClaimedPending(string $type, int $id): bool
    {
        $type = strtolower($type);
        if (! in_array($type, ['drf', 'dcn'], true) || $id < 1) {
            return false;
        }
        if (self::isIntakeRegistered($type, $id)) {
            return false;
        }
        $record = $type === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);
        if (! $record) {
            return false;
        }

        return ! empty($record->rfio_claimed_at);
    }

    /**
     * Where RFIU should land when opening an intake from a notification / deep link.
     * Claimed-but-not-registered → continue Register (Proceed already ran).
     * Otherwise → Request review page.
     */
    public static function rfioOpenIntakeUrl(string $type, int $id): string
    {
        $type = strtolower($type);
        abort_unless(in_array($type, ['drf', 'dcn'], true), 404);

        if (self::isIntakeRegistered($type, $id)) {
            return route('dcs.requests.index', absolute: false);
        }

        if (self::isIntakeClaimedPending($type, $id)) {
            return self::registerContinueUrl($type, $id);
        }

        return route('dcs.requests.show', ['type' => $type, 'id' => $id], absolute: false);
    }

    /**
     * Helper used for intake registration meta.
     */
    private static function intakeRegistrationMeta(string $type, object $row): array
    {
        $empty = ['is_registered' => false, 'doc_no' => '', 'doc_title' => ''];
        $registeredAt = $row->rfio_registered_at ?? null;
        $registeredRequestId = (int) ($row->registered_request_id ?? 0);
        if (empty($registeredAt) && $registeredRequestId < 1) {
            return $empty;
        }

        // A draft is not a finished registration. Keep the office form as Submitted
        // until the document is actually saved and stored.
        if ($registeredRequestId > 0 && self::hasTableCached('dcs_document_requests') && self::hasColumnCached('dcs_document_requests', 'is_draft')) {
            $linkedDraft = DB::table('dcs_document_requests')
                ->where('id', $registeredRequestId)
                ->value('is_draft');
            if ($linkedDraft) {
                return $empty;
            }
        }

        // Prefer explicit RFIU registration stamp. Draft-linked request ids alone
        // never reach here; non-draft linked rows stay registered for legacy data.
        if (empty($registeredAt) && $registeredRequestId < 1) {
            return $empty;
        }

        $docNo = '';
        $docTitle = '';
        if ($registeredRequestId > 0 && self::hasTableCached('dcs_masterlist_registration')) {
            $ml = DB::table('dcs_masterlist_registration')
                ->where('request_id', $registeredRequestId)
                ->orderByDesc('id')
                ->first(['doc_no', 'doc_title']);
            if ($ml) {
                $docNo = trim((string) ($ml->doc_no ?? ''));
                $docTitle = trim((string) ($ml->doc_title ?? ''));
            }
        }

        return [
            'is_registered' => true,
            'doc_no' => $docNo,
            'doc_title' => $docTitle,
        ];
    }

    // =====================================================================
    // SECTION: LOAD / HYDRATE RECORDS — single-form fetch + 3NF originator fill
    // =====================================================================
    
    /**
     * Loads one office DRF and fills originator / previous-document fields for the show page.
     *
     * DEBUG: blank originator or missing previous title on DRF show → hydrate* here.
     */
    public static function findOfficeDrf(int $id): ?object
    {
        if (! self::hasTableCached('dcs_office_intake_drf')) {
            return null;
        }

        $row = DB::table('dcs_office_intake_drf')
            ->where('id', $id)
            ->first();
        if ($row) {
            self::hydrateIntakeOriginators('drf', [$row]);
            self::hydrateDrfPreviousCopies($row);
        }

        return $row;
    }

    /**
     * Loads one office DCN and fills originator fields for the show page.
     *
     * DEBUG: Undefined property originator_name / blank originator → hydrateIntakeOriginators.
     */
    public static function findOfficeDcn(int $id): ?object
    {
        if (! self::hasTableCached('dcs_office_intake_dcn')) {
            return null;
        }

        $row = DB::table('dcs_office_intake_dcn')
            ->where('id', $id)
            ->first();
        if ($row) {
            self::hydrateIntakeOriginators('dcn', [$row]);
        }

        return $row;
    }

    /**
     * Saves data for sync intake originators.
     *
     * DEBUG: blank/missing originator or Undefined property → check here.
     */
    private static function syncIntakeOriginators(string $junction, string $ownerColumn, int $ownerId, mixed $raw): void
    {
        if ($ownerId < 1 || ! self::hasTableCached($junction)) {
            return;
        }
        $resolved = RegisterPersistHelper::resolveOriginatorIds($raw);
        DB::table($junction)->where($ownerColumn, $ownerId)->delete();
        foreach ($resolved['ids'] as $index => $originatorId) {
            DB::table($junction)->insert([
                $ownerColumn => $ownerId,
                'originator_id' => $originatorId,
                'sort_order' => $index,
            ]);
        }
    }

    /**
     * Fills `originator_name` on intake rows from junction tables so list/show never crash on a missing property.
     *
     * DEBUG: blank/missing originator or Undefined property on My DCN/DRF → this method + junction tables.
     * @param  iterable<mixed>  $rows
     */
    private static function hydrateIntakeOriginators(string $type, iterable $rows): void
    {
        $type = $type === 'dcn' ? 'dcn' : 'drf';
        $junction = $type === 'dcn' ? 'dcs_office_dcn_originators' : 'dcs_office_drf_originators';
        $ownerColumn = $type === 'dcn' ? 'office_intake_dcn_id' : 'office_intake_drf_id';

        // After 3NF, parent originator_name may be dropped. Always expose the property
        // so list/show blades never hit Undefined property on stdClass.
        foreach ($rows as $row) {
            if (! is_object($row)) {
                continue;
            }
            if (! property_exists($row, 'originator_name')) {
                $row->originator_name = '';
            } else {
                $row->originator_name = trim((string) ($row->originator_name ?? ''));
            }
        }

        if (! self::hasTableCached($junction) || ! self::hasTableCached('dcs_originators')) {
            return;
        }

        $need = [];
        foreach ($rows as $row) {
            if (! is_object($row)) {
                continue;
            }
            if (trim((string) ($row->originator_name ?? '')) !== '') {
                continue;
            }
            $id = (int) ($row->id ?? 0);
            if ($id > 0) {
                $need[] = $id;
            }
        }
        if ($need === []) {
            return;
        }

        $grouped = [];
        $links = DB::table($junction.' as j')
            ->join('dcs_originators as og', 'og.id', '=', 'j.originator_id')
            ->whereIn('j.'.$ownerColumn, $need)
            ->orderBy('j.sort_order')
            ->orderBy('j.id')
            ->get(['j.'.$ownerColumn.' as owner_id', 'og.originator_name']);
        foreach ($links as $link) {
            $grouped[(int) $link->owner_id][] = (string) $link->originator_name;
        }
        foreach ($rows as $row) {
            if (! is_object($row)) {
                continue;
            }
            $id = (int) ($row->id ?? 0);
            if ($id > 0 && isset($grouped[$id]) && trim((string) ($row->originator_name ?? '')) === '') {
                $row->originator_name = implode(', ', $grouped[$id]);
            }
        }
    }

    /**
     * Fills extra fields onto rows for the UI (hydrate drf previous copies).
     *
     * DEBUG: blank/missing originator or Undefined property → check here.
     */
    private static function hydrateDrfPreviousCopies(object $drf): void
    {
        $masterlistId = (int) ($drf->previous_masterlist_id ?? 0);
        if ($masterlistId < 1 || ! self::hasTableCached('dcs_masterlist_registration')) {
            return;
        }
        $needsTitle = trim((string) ($drf->previous_document_title ?? '')) === '';
        $needsOriginator = trim((string) ($drf->previous_originator ?? '')) === '';
        if (! $needsTitle && ! $needsOriginator) {
            return;
        }
        $ml = DB::table('dcs_masterlist_registration')->where('id', $masterlistId)->first(['id', 'doc_title']);
        if (! $ml) {
            return;
        }
        if ($needsTitle) {
            $drf->previous_document_title = $ml->doc_title;
        }
        if ($needsOriginator) {
            RegisterQueryHelper::attachOriginatorNames([$ml]);
            $drf->previous_originator = $ml->originator_name ?? null;
        }
    }

    /**
     * Helper used for drf source offices.
     */
    public static function drfSourceOffices(int $drfId)
    {
        return DB::table('dcs_office_drf_offices as d')
            ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office') . ' as o', 'o.id', '=', 'd.office_id')
            ->where('d.office_intake_drf_id', $drfId)
            ->orderBy('o.office_name')
            ->get(['d.office_id', 'o.office_name', 'o.office_code']);
    }

    /**
     * Helper used for dcn source offices.
     */
    public static function dcnSourceOffices(int $dcnId)
    {
        return DB::table('dcs_office_dcn_offices as d')
            ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office') . ' as o', 'o.id', '=', 'd.office_id')
            ->where('d.office_intake_dcn_id', $dcnId)
            ->orderBy('o.office_name')
            ->get(['d.office_id', 'o.office_name', 'o.office_code']);
    }

    /**
     * Helper used for dcn revisions.
     */
    public static function dcnRevisions(int $dcnId)
    {
        $dcn = self::findOfficeDcn($dcnId);
        if (! $dcn) {
            return collect();
        }

        return collect([(object) [
            'id' => $dcnId,
            'dcn_id' => $dcnId,
            'title' => $dcn->document_title ?? null,
            'document_no' => $dcn->document_no ?? null,
            'brief_purpose' => $dcn->brief_purpose ?? null,
            'created_at' => $dcn->created_at ?? null,
        ]]);
    }

    /**
     * Latest registered masterlist row for a document no. that allows revision.
     */
    // =====================================================================
    // SECTION: REVISION LOOKUP — match registered docs for DCN revise / DRF recur
    // =====================================================================
    
    public static function findLatestRevisableRegistration(string $docNo): ?object
    {
        $docNo = trim($docNo);
        if ($docNo === '') {
            return null;
        }

        $query = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->leftJoin('dcs_doc_types as dt', 'dt.id', '=', 'dr.doc_type_id')
            ->leftJoin('dcs_doc_types as st', 'st.id', '=', 'dr.sub_type_id')
            ->whereRaw('LOWER(TRIM(ml.doc_no)) = ?', [mb_strtolower($docNo)]);
        RegisterQueryHelper::applyNotDeleted($query, 'dr');
        RegisterQueryHelper::applyExcludeDrafts($query, 'dr');
        RegisterQueryHelper::applyExcludeOfficeIntakeRequests($query, 'dr');
        RegisterQueryHelper::applyLatestRevisionStatus($query, 'ml');

        return $query->orderByDesc('ml.revise_no')->orderByDesc('ml.id')->first([
            'ml.id as ml_id',
            'ml.request_id',
            'ml.doc_no',
            'ml.doc_title',
            'ml.revise_no',
            'dr.doc_type_id',
            'dr.sub_type_id',
            'dt.doc_type_name',
            'st.doc_type_name as sub_type_name',
        ]);
    }

    /**
     * Stops the request if a required condition fails (assert registered revisable doc no).
     *
     * DEBUG: unexpected 403 / abort → check this guard.
     * @return object Latest revisable registration
     * @throws \Illuminate\Validation\ValidationException
     */
    public static function assertRegisteredRevisableDocNo(string $docNo): object
    {
        $matched = self::findLatestRevisableRegistration($docNo);
        if ($matched) {
            return $matched;
        }

        throw \Illuminate\Validation\ValidationException::withMessages([
            'documentNo' => 'Document No. is not a registered document.',
        ]);
    }

    /**
     * Helper used for search revisable documents.
     * @return array{found: bool, matches: list<array<string, mixed>>, suggestions: list<array<string, mixed>>}
     */
    public static function searchRevisableDocuments(\Illuminate\Http\Request $request): array
    {
        self::assertCanAccessIntake();

        $exceptId = (int) $request->input('exceptId', 0);
        $exceptId = $exceptId > 0 ? $exceptId : null;
        $purpose = self::revisableSearchPurpose($request);

        $q = trim((string) $request->input('q', ''));
        $docNo = trim((string) $request->input('documentNo', ''));
        $title = trim((string) $request->input('currentTitle', ''));
        $originator = trim((string) $request->input('originator', ''));

        // Flexible live search: single query box (Document No. or Document Title or Originator)
        if ($q !== '') {
            $matches = self::searchRevisableByQuery($q, $exceptId, $purpose);
            $emptyReason = ($matches === [] && $purpose === 'dcn')
                ? self::diagnoseEmptyDcnSearch($q)
                : null;

            return [
                'found' => $matches !== [],
                'matches' => $matches,
                'suggestions' => $matches,
                'empty_reason' => $emptyReason,
            ];
        }

        // Legacy 3-field lookup (or partial 1-2 field fallback)
        if ($docNo === '' && $title === '' && $originator === '') {
            return ['found' => false, 'matches' => [], 'suggestions' => []];
        }
        if ($docNo === '' || $title === '' || $originator === '') {
            $fallbackQ = $docNo !== '' ? $docNo : ($title !== '' ? $title : $originator);
            $matches = self::searchRevisableByQuery($fallbackQ, $exceptId, $purpose);

            return [
                'found' => $matches !== [],
                'matches' => $matches,
                'suggestions' => $matches,
            ];
        }

        $matches = [];
        $matched = self::findRevisableRegistrationMatch($docNo, $title, $originator, $purpose);
        if ($matched) {
            $matches[] = self::revisableMatchPayload($matched, false, $exceptId, $purpose);
        }
        foreach (self::nearRevisableMatches($docNo, $title, $originator, $exceptId, $purpose) as $near) {
            $matches[] = $near;
        }

        return [
            'found' => $matches !== [],
            'matches' => $matches,
            'suggestions' => $matches,
        ];
    }

    /**
     * Flexible live suggestion search for DCN and Recurring DRF by Document No., Document Title, or Originator.
     *
     * @return list<array<string, mixed>>
     */
    /**
     * Office-scoped Originator name catalog for Office Intake autocomplete (data-privacy safe).
     * Admin/RFIU users see the full dcs_originators catalog; Office Intake users only see
     * originators associated with their own office (own DRF/DCN, own Masterlist docs, and own office staff).
     *
     * @return list<string>
     */
    public static function originatorCatalogForCurrentOffice(): array
    {
        $seen = [];
        $names = [];
        $push = static function (?string $raw) use (&$seen, &$names): void {
            $clean = trim((string) $raw);
            if ($clean === '') {
                return;
            }
            $low = mb_strtolower($clean);
            if (isset($seen[$low])) {
                return;
            }
            $seen[$low] = true;
            $names[] = $clean;
        };

        $hidden = self::hiddenSuggestionKeys('originator');

        try {
            $hasOriginators = self::hasTableCached('dcs_originators');

            // Admin / RFIU can see the full global catalog (originators + faculties).
            if (RegisterQueryHelper::canBrowseAllOfficeIntake()) {
                if ($hasOriginators) {
                    $q = DB::table('dcs_originators')->orderBy('originator_name');
                    if (class_exists(SettingsRecycleHelper::class)) {
                        SettingsRecycleHelper::applyNotDeleted($q, 'dcs_originators');
                    }
                    foreach ($q->pluck('originator_name') as $n) {
                        $push($n);
                    }
                }
                if (self::hasTableCached('dcs_faculties')) {
                    $fq = DB::table('dcs_faculties')->orderBy('faculty_name');
                    if (class_exists(SettingsRecycleHelper::class)) {
                        SettingsRecycleHelper::applyNotDeleted($fq, 'dcs_faculties');
                    }
                    foreach ($fq->pluck('faculty_name') as $n) {
                        $push($n);
                    }
                }
                if ($hidden !== []) {
                    $names = array_values(array_filter($names, static fn (string $n): bool => ! isset($hidden[mb_strtolower($n)])));
                }
                usort($names, static fn (string $a, string $b): int => strcasecmp($a, $b));

                return $names;
            }

            $officeId = RegisterQueryHelper::currentOfficeId();
            if (! $officeId || $officeId < 1) {
                return [];
            }

            // 1) Originators on this office's Masterlist documents
            if ($hasOriginators && self::hasTableCached('dcs_masterlist_originators') && self::hasTableCached('dcs_masterlist_source_offices')) {
                $q = DB::table('dcs_originators as og')
                    ->join('dcs_masterlist_originators as mo', 'mo.originator_id', '=', 'og.id')
                    ->join('dcs_masterlist_source_offices as mso', 'mso.masterlist_id', '=', 'mo.masterlist_id')
                    ->where('mso.office_id', $officeId);
                if (class_exists(SettingsRecycleHelper::class)) {
                    SettingsRecycleHelper::applyNotDeleted($q, 'dcs_originators', 'og');
                }
                foreach ($q->distinct()->pluck('og.originator_name') as $n) {
                    $push($n);
                }
            }

            // 2) Originators on this office's DRF submissions
            if ($hasOriginators && self::hasTableCached('dcs_office_drf_originators') && self::hasTableCached(self::DRF_OFFICES_TABLE)) {
                $q = DB::table('dcs_originators as og')
                    ->join('dcs_office_drf_originators as j', 'j.originator_id', '=', 'og.id')
                    ->join(self::DRF_OFFICES_TABLE . ' as o', 'o.office_intake_drf_id', '=', 'j.office_intake_drf_id')
                    ->where('o.office_id', $officeId);
                if (class_exists(SettingsRecycleHelper::class)) {
                    SettingsRecycleHelper::applyNotDeleted($q, 'dcs_originators', 'og');
                }
                foreach ($q->distinct()->pluck('og.originator_name') as $n) {
                    $push($n);
                }
            }

            // 3) Originators on this office's DCN submissions
            if ($hasOriginators && self::hasTableCached('dcs_office_dcn_originators') && self::hasTableCached(self::DCN_OFFICES_TABLE)) {
                $q = DB::table('dcs_originators as og')
                    ->join('dcs_office_dcn_originators as j', 'j.originator_id', '=', 'og.id')
                    ->join(self::DCN_OFFICES_TABLE . ' as o', 'o.office_intake_dcn_id', '=', 'j.office_intake_dcn_id')
                    ->where('o.office_id', $officeId);
                if (class_exists(SettingsRecycleHelper::class)) {
                    SettingsRecycleHelper::applyNotDeleted($q, 'dcs_originators', 'og');
                }
                foreach ($q->distinct()->pluck('og.originator_name') as $n) {
                    $push($n);
                }
            }

            // 4) Active staff/faculty accounts assigned to this office
            $accDetails = self::hasTableCached('sys_account_details') ? 'sys_account_details' : ('account_details');
            $accTable = self::hasTableCached('sys_account') ? 'sys_account' : ('account');
            if (self::hasTableCached($accDetails) && self::hasColumnCached($accDetails, 'office_id')) {
                $aq = DB::table($accDetails . ' as ad')
                    ->where('ad.office_id', $officeId);
                if (self::hasTableCached($accTable) && self::hasColumnCached($accTable, 'is_active')) {
                    $aq->join($accTable . ' as a', 'a.id', '=', 'ad.account_id')
                        ->where('a.is_active', true);
                }
                foreach ($aq->get(['ad.first_name', 'ad.last_name']) as $person) {
                    $full = trim(trim((string) ($person->first_name ?? '')) . ' ' . trim((string) ($person->last_name ?? '')));
                    $push($full);
                }
            }

            // 5) Faculty registered under this office's college in dcs_faculties (office/college-scoped)
            if (self::hasTableCached('dcs_faculties') && self::hasTableCached('dcs_colleges')) {
                $officeTable = self::hasTableCached('sys_office') ? 'sys_office' : 'office';
                $officeRow = self::hasTableCached($officeTable)
                    ? DB::table($officeTable)->where('id', $officeId)->first(['office_name', 'office_code'])
                    : null;
                $officeName = trim((string) ($officeRow->office_name ?? ''));
                $officeCode = trim((string) ($officeRow->office_code ?? ''));
                if ($officeName !== '' || $officeCode !== '') {
                    $colQ = DB::table('dcs_colleges');
                    if (class_exists(SettingsRecycleHelper::class)) {
                        SettingsRecycleHelper::applyNotDeleted($colQ, 'dcs_colleges');
                    }
                    $hasColCode = self::hasColumnCached('dcs_colleges', 'college_code');
                    $colQ->where(function ($w) use ($officeName, $officeCode, $hasColCode) {
                        if ($officeName !== '') {
                            $w->whereRaw('LOWER(TRIM(college_name)) = ?', [mb_strtolower($officeName)]);
                        }
                        if ($hasColCode && $officeCode !== '') {
                            $method = $officeName !== '' ? 'orWhereRaw' : 'whereRaw';
                            $w->{$method}('LOWER(TRIM(college_code)) = ?', [mb_strtolower($officeCode)]);
                        }
                    });
                    $collegeIds = $colQ->pluck('id')->map(fn ($id) => (int) $id)->filter()->values()->all();

                    if ($collegeIds !== []) {
                        $fq = DB::table('dcs_faculties as f');
                        if (class_exists(SettingsRecycleHelper::class)) {
                            SettingsRecycleHelper::applyNotDeleted($fq, 'dcs_faculties', 'f');
                        }
                        $usePivot = class_exists(FacultyCollegeHelper::class) && FacultyCollegeHelper::usesPivot();
                        $hasLegacyCol = self::hasColumnCached('dcs_faculties', 'college_id');
                        if ($usePivot && $hasLegacyCol) {
                            $fq->where(function ($w) use ($collegeIds) {
                                $w->whereIn('f.college_id', $collegeIds)
                                    ->orWhereExists(function ($sub) use ($collegeIds) {
                                        $sub->select(DB::raw(1))
                                            ->from('dcs_faculty_colleges as fc')
                                            ->whereColumn('fc.faculty_id', 'f.id')
                                            ->whereIn('fc.college_id', $collegeIds);
                                    });
                            });
                        } elseif ($usePivot) {
                            $fq->join('dcs_faculty_colleges as fc', 'fc.faculty_id', '=', 'f.id')
                                ->whereIn('fc.college_id', $collegeIds);
                        } elseif ($hasLegacyCol) {
                            $fq->whereIn('f.college_id', $collegeIds);
                        } else {
                            $fq->whereRaw('1 = 0');
                        }
                        foreach ($fq->distinct()->orderBy('f.faculty_name')->pluck('f.faculty_name') as $n) {
                            $push($n);
                        }
                    }
                }
            }

            if ($hidden !== []) {
                $names = array_values(array_filter($names, static fn (string $n): bool => ! isset($hidden[mb_strtolower($n)])));
            }

            usort($names, static fn (string $a, string $b): int => strcasecmp($a, $b));
        } catch (\Throwable) {
            return [];
        }

        return $names;
    }

    /**
     * Live Originator name suggestions for Office Intake forms (office-scoped for data privacy).
     *
     * @return array{suggestions: list<string>}
     */
    public static function searchOriginators(\Illuminate\Http\Request $request): array
    {
        self::assertCanAccessIntake();

        $q = trim((string) $request->input('q', ''));
        if ($q === '') {
            return ['suggestions' => []];
        }

        $qLower = mb_strtolower($q);
        $starts = [];
        $contains = [];
        foreach (self::originatorCatalogForCurrentOffice() as $name) {
            $low = mb_strtolower($name);
            if (str_starts_with($low, $qLower)) {
                $starts[] = $name;
            } elseif (str_contains($low, $qLower)) {
                $contains[] = $name;
            }
        }

        return [
            'suggestions' => array_slice(array_merge($starts, $contains), 0, 12),
        ];
    }

    private static function searchRevisableByQuery(string $q, ?int $exceptId, string $purpose): array
    {
        $q = trim($q);
        if ($q === '' || mb_strlen($q) < 1) {
            return [];
        }

        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], mb_strtolower($q));
        $like = '%' . $escaped . '%';

        $originDisplay = RegisterQueryHelper::masterlistOriginatorNameSql('ml');

        $hasDrfTitleLink = self::hasTableCached(self::DRF_TABLE)
            && self::hasColumnCached(self::DRF_TABLE, 'registered_request_id')
            && self::hasColumnCached(self::DRF_TABLE, 'doc_title');

        $query = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->leftJoin('dcs_doc_types as dt', 'dt.id', '=', 'dr.doc_type_id')
            ->leftJoin('dcs_doc_types as st', 'st.id', '=', 'dr.sub_type_id')
            ->where(function ($w) use ($like, $originDisplay, $hasDrfTitleLink) {
                $w->whereRaw("LOWER(COALESCE(ml.doc_no, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(ml.doc_title, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE({$originDisplay}, '')) LIKE ?", [$like]);
                if ($hasDrfTitleLink) {
                    $w->orWhereExists(function ($sub) use ($like) {
                        $sub->select(DB::raw(1))
                            ->from(self::DRF_TABLE . ' as drf_t')
                            ->whereColumn('drf_t.registered_request_id', 'ml.request_id')
                            ->whereRaw("LOWER(COALESCE(drf_t.doc_title, '')) LIKE ?", [$like]);
                    });
                }
            });

        RegisterQueryHelper::applyNotDeleted($query, 'dr');
        RegisterQueryHelper::applyExcludeDrafts($query, 'dr');
        RegisterQueryHelper::applyExcludeOfficeIntakeRequests($query, 'dr');
        if ($purpose !== 'recur') {
            RegisterQueryHelper::applyLatestRevisionStatus($query, 'ml');
        }
        self::excludeObsoleteRevisions($query);
        self::applyDcnOfficeVisibilityScope($query, $purpose);

        $select = [
            'ml.id as ml_id',
            'ml.request_id',
            'ml.doc_no',
            'ml.doc_title',
            'ml.revise_no',
            'dr.doc_type_id',
            'dr.sub_type_id',
            'dt.doc_type_name',
            'st.doc_type_name as sub_type_name',
            DB::raw($originDisplay . ' as originator_label'),
        ];
        if (RegisterQueryHelper::supportsRevisionStatus()) {
            $select[] = 'ml.revision_status';
        }
        if (RegisterQueryHelper::supportsAllowsRevisionColumn()) {
            $select[] = 'ml.allows_revision';
        }

        $qLower = mb_strtolower($q);
        $latestByDocument = [];
        foreach ($query->orderByDesc('ml.revise_no')->orderByDesc('ml.id')->limit(200)->get($select) as $row) {
            if (! self::rowEligibleForRevisablePurpose($row, $purpose)) {
                continue;
            }
            $docNo = trim((string) ($row->doc_no ?? ''));
            $storedTitle = trim((string) ($row->doc_title ?? ''));
            $storedOrigin = trim((string) ($row->originator_label ?? ''));
            $key = mb_strtolower($docNo) . '|' . mb_strtolower($storedTitle) . '|' . mb_strtolower($storedOrigin);
            $reviseNo = (int) ($row->revise_no ?? 0);
            $rowId = (int) ($row->ml_id ?? 0);

            $docNoLower = mb_strtolower($docNo);
            $titleLower = mb_strtolower($storedTitle);
            $rank = 4;
            if ($docNoLower === $qLower) {
                $rank = 0;
            } elseif ($docNoLower !== '' && str_starts_with($docNoLower, $qLower)) {
                $rank = 1;
            } elseif ($titleLower !== '' && str_starts_with($titleLower, $qLower)) {
                $rank = 2;
            } elseif ($docNoLower !== '' && str_contains($docNoLower, $qLower)) {
                $rank = 3;
            }

            $current = $latestByDocument[$key] ?? null;
            if ($current === null || $reviseNo > $current['revise_no'] || ($reviseNo === $current['revise_no'] && $rowId > $current['id'])) {
                $latestByDocument[$key] = ['rank' => $rank, 'revise_no' => $reviseNo, 'id' => $rowId, 'row' => $row];
            }
        }

        $items = array_values($latestByDocument);
        usort($items, static function (array $a, array $b): int {
            if ($a['rank'] !== $b['rank']) {
                return $a['rank'] <=> $b['rank'];
            }

            return $b['id'] <=> $a['id'];
        });

        $out = [];
        foreach (array_slice($items, 0, 20) as $picked) {
            $out[] = self::revisableMatchPayload($picked['row'], false, $exceptId, $purpose);
        }

        return $out;
    }

    /**
     * Explains why a DCN search returned no results when the office has a matching DRF
     * that is ineligible for DCN (e.g. Syllabi/TOS, obsolete, deleted, draft, or missing
     * masterlist registration). Office-scoped for privacy.
     */
    private static function diagnoseEmptyDcnSearch(string $q): ?string
    {
        $q = trim($q);
        if ($q === '' || ! self::hasTableCached(self::DRF_TABLE)) {
            return null;
        }

        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], mb_strtolower($q));
        $like = '%' . $escaped . '%';

        $drfQuery = DB::table(self::DRF_TABLE . ' as d')
            ->whereRaw("LOWER(COALESCE(d.doc_title, '')) LIKE ?", [$like]);
        self::applyOwnOfficeIntakeScope($drfQuery, 'd', 'drf');

        $select = ['d.id', 'd.doc_title'];
        if (self::hasColumnCached(self::DRF_TABLE, 'registered_request_id')) {
            $select[] = 'd.registered_request_id';
        }
        if (self::hasColumnCached(self::DRF_TABLE, 'rfio_registered_at')) {
            $select[] = 'd.rfio_registered_at';
        }
        if (self::hasColumnCached(self::DRF_TABLE, 'sub_type_id')) {
            $select[] = 'd.sub_type_id';
        }

        $drfs = $drfQuery->orderByDesc('d.id')->limit(10)->get($select);
        if ($drfs->isEmpty()) {
            return null;
        }

        $hasUnregisteredOnly = true;
        foreach ($drfs as $drf) {
            $reqId = (int) ($drf->registered_request_id ?? 0);
            $regAt = $drf->rfio_registered_at ?? null;
            if ($reqId < 1 && empty($regAt)) {
                continue;
            }
            $hasUnregisteredOnly = false;

            if (! empty($drf->sub_type_id) && self::isOfficeDrfSyllabiLike((int) $drf->sub_type_id)) {
                return 'Your matching DRF is a Syllabi / TOS / Rubrics document — these are updated via Recurring DRF, not DCN.';
            }

            if ($reqId < 1) {
                return 'Your DRF is marked Registered, but it is not linked to a Masterlist Registration record yet. Ask RFIU to verify the Masterlist entry.';
            }

            $req = DB::table('dcs_document_requests as dr')
                ->leftJoin('dcs_doc_types as dt', 'dt.id', '=', 'dr.doc_type_id')
                ->leftJoin('dcs_doc_types as st', 'st.id', '=', 'dr.sub_type_id')
                ->where('dr.id', $reqId)
                ->first([
                    'dr.id',
                    self::hasColumnCached('dcs_document_requests', 'deleted_at') ? 'dr.deleted_at' : DB::raw('NULL as deleted_at'),
                    self::hasColumnCached('dcs_document_requests', 'is_draft') ? 'dr.is_draft' : DB::raw('false as is_draft'),
                    'dr.sub_type_id',
                    'dt.doc_type_name',
                    'st.doc_type_name as sub_type_name',
                ]);
            if (! $req) {
                return 'The linked document request for your DRF no longer exists in the Register.';
            }
            if (! empty($req->deleted_at)) {
                return 'The registered document for your DRF was moved to the Recycle Bin / deleted by RFIU.';
            }
            if (! empty($req->is_draft)) {
                return 'The registration for your DRF is still saved as a Draft by RFIU and is not finalized yet.';
            }
            if (
                self::isOfficeDrfSyllabiLike((int) ($req->sub_type_id ?? 0))
                || RegisterQueryHelper::isSyllabiLikeName(isset($req->sub_type_name) ? (string) $req->sub_type_name : null)
                || RegisterQueryHelper::isSyllabiLikeName(isset($req->doc_type_name) ? (string) $req->doc_type_name : null)
            ) {
                return 'This registered document is a Syllabi / TOS / Rubrics type — update it via Recurring DRF instead of DCN.';
            }

            $ml = DB::table('dcs_masterlist_registration')
                ->where('request_id', $reqId)
                ->orderByDesc('id')
                ->first([
                    'id',
                    'doc_title',
                    RegisterQueryHelper::supportsRevisionStatus() ? 'revision_status' : DB::raw("'latest' as revision_status"),
                ]);
            if (! $ml) {
                return 'Your DRF was saved in Register without a Masterlist Registration entry (Step 3). Ask RFIU to complete its Masterlist Registration first.';
            }
            $revStatus = strtolower(trim((string) ($ml->revision_status ?? 'latest')));
            if ($revStatus !== '' && $revStatus !== 'latest') {
                return 'Your registered document is currently marked "' . ucfirst($revStatus) . '". Only the latest revision can be revised via DCN.';
            }
        }

        if ($hasUnregisteredOnly) {
            return 'Your matching DRF is not registered by RFIU yet. Only registered controlled documents can be revised via DCN.';
        }

        return null;
    }

    /**
     * Helper used for revisable search purpose.
     */
    private static function revisableSearchPurpose(\Illuminate\Http\Request $request): string
    {
        $raw = strtolower(trim((string) $request->input(
            'purpose',
            (string) $request->input('for', 'dcn')
        )));
        if (in_array($raw, ['recur', 'recurring', 'drf', 'drf-recur', 'recurring-drf'], true)) {
            return 'recur';
        }

        return 'dcn';
    }

    /**
     * Loads or finds data for find revisable registration match.
     */
    public static function findRevisableRegistrationMatch(string $docNo, string $title, string $originator, string $purpose = 'dcn'): ?object
    {
        $docNo = trim($docNo);
        $title = trim($title);
        $originator = trim($originator);
        if ($title === '') {
            return null;
        }

        $query = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->leftJoin('dcs_doc_types as dt', 'dt.id', '=', 'dr.doc_type_id')
            ->leftJoin('dcs_doc_types as st', 'st.id', '=', 'dr.sub_type_id')
            ->whereRaw('LOWER(TRIM(ml.doc_title)) = ?', [mb_strtolower($title)]);
        if ($docNo !== '') {
            $query->whereRaw('LOWER(TRIM(ml.doc_no)) = ?', [mb_strtolower($docNo)]);
        } else {
            $query->whereRaw("TRIM(COALESCE(ml.doc_no, '')) = ''");
        }
        $originDisplay = RegisterQueryHelper::masterlistOriginatorNameSql('ml');
        $originSql = 'LOWER(TRIM(COALESCE('.$originDisplay.", '')))";
        if ($originator !== '') {
            $query->whereRaw($originSql . ' = ?', [mb_strtolower($originator)]);
        } else {
            $query->whereRaw($originSql . " = ''");
        }
        RegisterQueryHelper::applyNotDeleted($query, 'dr');
        RegisterQueryHelper::applyExcludeDrafts($query, 'dr');
        RegisterQueryHelper::applyExcludeOfficeIntakeRequests($query, 'dr');
        if ($purpose !== 'recur') {
            RegisterQueryHelper::applyLatestRevisionStatus($query, 'ml');
        }
        self::excludeObsoleteRevisions($query);
        self::applyDcnOfficeVisibilityScope($query, $purpose);

        $select = [
            'ml.id as ml_id',
            'ml.request_id',
            'ml.doc_no',
            'ml.doc_title',
            'ml.revise_no',
            'dr.doc_type_id',
            'dr.sub_type_id',
            'dt.doc_type_name',
            'st.doc_type_name as sub_type_name',
            DB::raw($originDisplay . ' as originator_label'),
        ];
        if (RegisterQueryHelper::supportsRevisionStatus()) {
            $select[] = 'ml.revision_status';
        }
        if (RegisterQueryHelper::supportsAllowsRevisionColumn()) {
            $select[] = 'ml.allows_revision';
        }

        foreach ($query->orderByDesc('ml.revise_no')->orderByDesc('ml.id')->get($select) as $row) {
            if (! self::rowEligibleForRevisablePurpose($row, $purpose)) {
                continue;
            }

            return $row;
        }

        return null;
    }

    /**
     * Latest rows are always eligible; a Superseded Syllabi/TOS row is also eligible for
     * recurring when its next school year still has remaining (unregistered/unrequested) courses.
     */
    private static function rowEligibleForRevisablePurpose(object $row, string $purpose): bool
    {
        $subTypeId = (int) ($row->sub_type_id ?? 0);
        if ($purpose === 'dcn') {
            // Syllabi & TOS/Rubrics (including under Internal Forms) are updated via Recurring DRF, not DCN.
            if (
                self::isOfficeDrfSyllabiLike($subTypeId)
                || RegisterQueryHelper::isSyllabiLikeName(isset($row->sub_type_name) ? (string) $row->sub_type_name : null)
                || RegisterQueryHelper::isSyllabiLikeName(isset($row->doc_type_name) ? (string) $row->doc_type_name : null)
            ) {
                return false;
            }
            // Note: ml.allows_revision = false is used as a unique-index carve-out for
            // "Register another copy" / shared or blank doc_no rows, NOT to block DCN revision
            // of non-Syllabi controlled documents.
        }

        $status = strtolower(trim((string) ($row->revision_status ?? 'latest')));
        $isLatest = ($status === '' || $status === 'latest');
        $isSyllabiLike = self::isOfficeDrfSyllabiLike($subTypeId)
            || RegisterQueryHelper::isSyllabiLikeName(isset($row->sub_type_name) ? (string) $row->sub_type_name : null)
            || RegisterQueryHelper::isSyllabiLikeName(isset($row->doc_type_name) ? (string) $row->doc_type_name : null);

        if ($purpose === 'recur' && $isSyllabiLike && ($isLatest || $status === 'superseded')) {
            $completion = RegisterQueryHelper::recurringSyllabiNextYearCompletion((int) ($row->request_id ?? 0), $subTypeId);

            return ! $completion['all_completed'];
        }

        return $isLatest;
    }

    /**
     * Helper used for exclude obsolete revisions.
     */
    private static function excludeObsoleteRevisions($query): void
    {
        if (! RegisterQueryHelper::supportsRevisionStatus()) {
            return;
        }

        $query->whereRaw("LOWER(COALESCE(NULLIF(TRIM(ml.revision_status::text), ''), 'latest')) <> 'obsolete'");
    }

    /**
     * For Office Intake DCN searches/submissions, only expose controlled documents that
     * belong to this office as Source Unit OR were distributed to and received by this office.
     * RFIU / Admin users (canBrowseAllOfficeIntake) keep full visibility.
     */
    private static function applyDcnOfficeVisibilityScope($query, string $purpose): void
    {
        if ($purpose !== 'dcn' || RegisterQueryHelper::canBrowseAllOfficeIntake()) {
            return;
        }

        $officeId = (int) (RegisterQueryHelper::currentOfficeId() ?? 0);
        $userId = (int) (auth()->id() ?? 0);
        if ($officeId < 1 && $userId < 1) {
            $query->whereRaw('1 = 0');

            return;
        }

        $hasSource = $officeId > 0 && self::hasTableCached('dcs_masterlist_source_offices');
        $hasRegDrfOffices = $officeId > 0
            && self::hasTableCached('dcs_document_request_form')
            && self::hasTableCached('dcs_drf_offices');
        $hasDist = $officeId > 0
            && self::hasTableCached('dcs_document_distribution')
            && self::hasTableCached('dcs_distribution_offices');
        $hasReceivedAt = $hasDist && self::hasColumnCached('dcs_distribution_offices', 'office_received_at');
        $hasDrfOwn = self::hasTableCached(self::DRF_TABLE)
            && (self::hasColumnCached(self::DRF_TABLE, 'registered_request_id')
                || self::hasColumnCached(self::DRF_TABLE, 'rfio_registered_at'));
        $hasDrfRegReqId = $hasDrfOwn && self::hasColumnCached(self::DRF_TABLE, 'registered_request_id');
        $hasDrfRegAt = $hasDrfOwn && self::hasColumnCached(self::DRF_TABLE, 'rfio_registered_at');
        $hasDrfOffices = $officeId > 0 && self::hasTableCached(self::DRF_OFFICES_TABLE);
        $hasDcnOwn = self::hasTableCached(self::DCN_TABLE)
            && self::hasColumnCached(self::DCN_TABLE, 'registered_request_id');
        $hasDcnOffices = $officeId > 0 && self::hasTableCached(self::DCN_OFFICES_TABLE);
        $accDetails = self::hasTableCached('sys_account_details') ? 'sys_account_details' : 'account_details';
        $hasAccDetails = $officeId > 0 && self::hasTableCached($accDetails) && self::hasColumnCached($accDetails, 'office_id');

        if (! $hasSource && ! $hasRegDrfOffices && ! $hasDist && ! $hasDrfOwn && ! $hasDcnOwn) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where(function ($scope) use (
            $officeId,
            $userId,
            $hasSource,
            $hasRegDrfOffices,
            $hasDist,
            $hasReceivedAt,
            $hasDrfOwn,
            $hasDrfRegReqId,
            $hasDrfRegAt,
            $hasDrfOffices,
            $hasDcnOwn,
            $hasDcnOffices,
            $accDetails,
            $hasAccDetails
        ) {
            $applied = false;
            if ($hasSource) {
                $scope->whereExists(function ($q) use ($officeId) {
                    $q->select(DB::raw(1))
                        ->from('dcs_masterlist_source_offices as dcn_so')
                        ->whereColumn('dcn_so.masterlist_id', 'ml.id')
                        ->where('dcn_so.office_id', $officeId)
                        ->whereNotNull('dcn_so.office_id');
                });
                $applied = true;
            }
            if ($hasRegDrfOffices) {
                $method = $applied ? 'orWhereExists' : 'whereExists';
                $scope->{$method}(function ($q) use ($officeId) {
                    $q->select(DB::raw(1))
                        ->from('dcs_document_request_form as dcn_reg_drf')
                        ->join('dcs_drf_offices as dcn_reg_drfo', 'dcn_reg_drfo.document_request_form_id', '=', 'dcn_reg_drf.id')
                        ->whereColumn('dcn_reg_drf.request_id', 'ml.request_id')
                        ->where('dcn_reg_drfo.office_id', $officeId);
                });
                $applied = true;
            }
            if ($hasDrfOwn && ($hasDrfOffices || $hasAccDetails || $userId > 0)) {
                $method = $applied ? 'orWhereExists' : 'whereExists';
                $scope->{$method}(function ($q) use ($officeId, $userId, $hasDrfRegReqId, $hasDrfRegAt, $hasDrfOffices, $accDetails, $hasAccDetails) {
                    $q->select(DB::raw(1))
                        ->from(self::DRF_TABLE . ' as dcn_own_drf')
                        ->where(function ($link) use ($hasDrfRegReqId, $hasDrfRegAt) {
                            $linked = false;
                            if ($hasDrfRegReqId) {
                                $link->whereColumn('dcn_own_drf.registered_request_id', 'ml.request_id');
                                $linked = true;
                            }
                            if ($hasDrfRegAt) {
                                $m = $linked ? 'orWhere' : 'where';
                                $link->{$m}(function ($legacy) use ($hasDrfRegReqId) {
                                    $legacy->whereNotNull('dcn_own_drf.rfio_registered_at')
                                        ->whereRaw("TRIM(COALESCE(dcn_own_drf.doc_title, '')) <> ''")
                                        ->whereRaw('LOWER(TRIM(dcn_own_drf.doc_title)) = LOWER(TRIM(ml.doc_title))');
                                    if ($hasDrfRegReqId) {
                                        $legacy->where(function ($unlinked) {
                                            $unlinked->whereNull('dcn_own_drf.registered_request_id')
                                                ->orWhere('dcn_own_drf.registered_request_id', 0);
                                        });
                                    }
                                });
                            }
                        })
                        ->where(function ($owner) use ($officeId, $userId, $hasDrfOffices, $accDetails, $hasAccDetails) {
                            $used = false;
                            if ($hasDrfOffices) {
                                $owner->whereExists(function ($sub) use ($officeId) {
                                    $sub->select(DB::raw(1))
                                        ->from(self::DRF_OFFICES_TABLE . ' as dcn_own_drf_o')
                                        ->whereColumn('dcn_own_drf_o.office_intake_drf_id', 'dcn_own_drf.id')
                                        ->where('dcn_own_drf_o.office_id', $officeId);
                                });
                                $used = true;
                            }
                            if ($hasAccDetails) {
                                $m = $used ? 'orWhereExists' : 'whereExists';
                                $owner->{$m}(function ($sub) use ($officeId, $accDetails) {
                                    $sub->select(DB::raw(1))
                                        ->from($accDetails . ' as dcn_own_drf_ad')
                                        ->whereColumn('dcn_own_drf_ad.account_id', 'dcn_own_drf.created_by')
                                        ->where('dcn_own_drf_ad.office_id', $officeId);
                                });
                                $used = true;
                            }
                            if ($userId > 0) {
                                $m = $used ? 'orWhere' : 'where';
                                $owner->{$m}('dcn_own_drf.created_by', $userId);
                            }
                        });
                });
                $applied = true;
            }
            if ($hasDcnOwn && ($hasDcnOffices || $hasAccDetails || $userId > 0)) {
                $method = $applied ? 'orWhereExists' : 'whereExists';
                $scope->{$method}(function ($q) use ($officeId, $userId, $hasDcnOffices, $accDetails, $hasAccDetails) {
                    $q->select(DB::raw(1))
                        ->from(self::DCN_TABLE . ' as dcn_own_dcn')
                        ->whereColumn('dcn_own_dcn.registered_request_id', 'ml.request_id')
                        ->where(function ($owner) use ($officeId, $userId, $hasDcnOffices, $accDetails, $hasAccDetails) {
                            $used = false;
                            if ($hasDcnOffices) {
                                $owner->whereExists(function ($sub) use ($officeId) {
                                    $sub->select(DB::raw(1))
                                        ->from(self::DCN_OFFICES_TABLE . ' as dcn_own_dcn_o')
                                        ->whereColumn('dcn_own_dcn_o.office_intake_dcn_id', 'dcn_own_dcn.id')
                                        ->where('dcn_own_dcn_o.office_id', $officeId);
                                });
                                $used = true;
                            }
                            if ($hasAccDetails) {
                                $m = $used ? 'orWhereExists' : 'whereExists';
                                $owner->{$m}(function ($sub) use ($officeId, $accDetails) {
                                    $sub->select(DB::raw(1))
                                        ->from($accDetails . ' as dcn_own_dcn_ad')
                                        ->whereColumn('dcn_own_dcn_ad.account_id', 'dcn_own_dcn.created_by')
                                        ->where('dcn_own_dcn_ad.office_id', $officeId);
                                });
                                $used = true;
                            }
                            if ($userId > 0) {
                                $m = $used ? 'orWhere' : 'where';
                                $owner->{$m}('dcn_own_dcn.created_by', $userId);
                            }
                        });
                });
                $applied = true;
            }
            if ($hasDist) {
                $method = $applied ? 'orWhereExists' : 'whereExists';
                $scope->{$method}(function ($q) use ($officeId, $hasReceivedAt) {
                    $q->select(DB::raw(1))
                        ->from('dcs_document_distribution as dcn_dist')
                        ->join('dcs_distribution_offices as dcn_doff', 'dcn_doff.distribution_id', '=', 'dcn_dist.id')
                        ->whereColumn('dcn_dist.request_id', 'ml.request_id')
                        ->where('dcn_doff.office_id', $officeId)
                        ->whereNotNull('dcn_doff.office_id');
                    if ($hasReceivedAt) {
                        $q->whereNotNull('dcn_doff.office_received_at');
                    }
                });
            }
        });
    }

    /**
     * Same document number, with a title or originator close to what was typed.
     * @return list<array<string, mixed>>
     */
    private static function nearRevisableMatches(
        string $docNo,
        string $title,
        string $originator,
        ?int $exceptId = null,
        string $purpose = 'dcn'
    ): array
    {
        $docNo = trim($docNo);
        if ($docNo === '') {
            return [];
        }

        $query = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->leftJoin('dcs_doc_types as dt', 'dt.id', '=', 'dr.doc_type_id')
            ->leftJoin('dcs_doc_types as st', 'st.id', '=', 'dr.sub_type_id')
            ->whereRaw('LOWER(TRIM(ml.doc_no)) = ?', [mb_strtolower($docNo)]);
        $originDisplay = RegisterQueryHelper::masterlistOriginatorNameSql('ml');
        RegisterQueryHelper::applyNotDeleted($query, 'dr');
        RegisterQueryHelper::applyExcludeDrafts($query, 'dr');
        RegisterQueryHelper::applyExcludeOfficeIntakeRequests($query, 'dr');
        if ($purpose !== 'recur') {
            RegisterQueryHelper::applyLatestRevisionStatus($query, 'ml');
        }
        self::excludeObsoleteRevisions($query);
        self::applyDcnOfficeVisibilityScope($query, $purpose);

        $select = [
            'ml.id as ml_id',
            'ml.request_id',
            'ml.doc_no',
            'ml.doc_title',
            'ml.revise_no',
            'dr.doc_type_id',
            'dr.sub_type_id',
            'dt.doc_type_name',
            'st.doc_type_name as sub_type_name',
            DB::raw($originDisplay . ' as originator_label'),
        ];
        if (RegisterQueryHelper::supportsRevisionStatus()) {
            $select[] = 'ml.revision_status';
        }
        if (RegisterQueryHelper::supportsAllowsRevisionColumn()) {
            $select[] = 'ml.allows_revision';
        }

        $latestByDocument = [];
        foreach ($query->orderByDesc('ml.revise_no')->orderByDesc('ml.id')->limit(40)->get($select) as $row) {
            if (! self::rowEligibleForRevisablePurpose($row, $purpose)) {
                continue;
            }
            $storedTitle = trim((string) ($row->doc_title ?? ''));
            $storedOrigin = trim((string) ($row->originator_label ?? ''));
            $titleExact = mb_strtolower($storedTitle) === mb_strtolower(trim($title));
            $originExact = mb_strtolower($storedOrigin) === mb_strtolower(trim($originator));
            if ($titleExact && $originExact) {
                continue;
            }
            // Same document number can cover unrelated titles (e.g. Buhi vs ERP).
            // Only suggest rows whose title is near what was typed, and originator words match.
            if (! self::textNear(trim($title), $storedTitle) && mb_strtolower($storedTitle) !== mb_strtolower(trim($title))) {
                continue;
            }
            $originWords = self::completedNameWords($originator);
            if ($originWords === [] || ! self::nameWordsMatch($originWords, $storedOrigin)) {
                continue;
            }
            $key = mb_strtolower(trim((string) ($row->doc_no ?? ''))).'|'.mb_strtolower($storedTitle).'|'.mb_strtolower($storedOrigin);
            $reviseNo = (int) ($row->revise_no ?? 0);
            $rowId = (int) ($row->ml_id ?? 0);
            $current = $latestByDocument[$key] ?? null;
            if ($current === null || $reviseNo > $current['revise_no'] || ($reviseNo === $current['revise_no'] && $rowId > $current['id'])) {
                $latestByDocument[$key] = ['revise_no' => $reviseNo, 'id' => $rowId, 'row' => $row];
            }
        }

        $suggestions = [];
        foreach ($latestByDocument as $picked) {
            $suggestions[] = self::revisableMatchPayload($picked['row'], false, $exceptId, $purpose);
            if (count($suggestions) >= 8) {
                break;
            }
        }

        return $suggestions;
    }

    /**
     * Helper used for text near.
     */
    private static function textNear(string $typed, string $stored): bool
    {
        $typed = mb_strtolower(trim($typed));
        $stored = mb_strtolower(trim($stored));
        if ($typed === '' || $stored === '' || mb_strlen($typed) < 3) {
            return false;
        }
        if ($typed === $stored || str_contains($stored, $typed) || str_contains($typed, $stored)) {
            return true;
        }
        similar_text($typed, $stored, $percent);

        return $percent >= 72;
    }

    /**
     * Whole name words only. "Carlo" counts. "e" and "Carl" do not.
     * @return list<string>
     */
    private static function completedNameWords(string $typed): array
    {
        $parts = preg_split('/[\s.]+/u', mb_strtolower(trim($typed))) ?: [];

        return array_values(array_filter($parts, fn ($word) => mb_strlen($word) >= 2));
    }

    /**
     * Helper used for name words match.
     */
    private static function nameWordsMatch(array $words, string $stored): bool
    {
        if ($words === []) {
            return false;
        }
        $storedWords = self::completedNameWords($stored);
        foreach ($words as $word) {
            if (! in_array($word, $storedWords, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Helper used for row allows dcn revision.
     */
    private static function rowAllowsDcnRevision(object $row): bool
    {
        return RegisterQueryHelper::supportsAllowsRevisionColumn()
            && property_exists($row, 'allows_revision')
            && $row->allows_revision !== null
            ? (bool) $row->allows_revision
            : RegisterQueryHelper::effectiveTypeAllowsRevision($row->doc_type_id ?? null, $row->sub_type_id ?? null);
    }

    /**
     * Helper used for revisable match payload.
     */
    private static function revisableMatchPayload(
        object $row,
        bool $found,
        ?int $exceptId = null,
        string $purpose = 'dcn'
    ): array {
        $typeLabel = trim((string) ($row->sub_type_name ?? '')) !== ''
            ? trim((string) $row->sub_type_name)
            : trim((string) ($row->doc_type_name ?? 'Document'));
        $typeName = trim((string) ($row->doc_type_name ?? ''));
        $subName = trim((string) ($row->sub_type_name ?? ''));
        $kind = str_contains(mb_strtolower($typeName.' '.$subName), 'external') ? 'external' : 'internal';
        $requestId = (int) ($row->request_id ?? 0);
        $recurSylForSig = ($purpose === 'recur' && self::isOfficeDrfSyllabiLike((int) ($row->sub_type_id ?? 0)))
            ? RegisterQueryHelper::recurringSyllabiContextForRequest($requestId)
            : null;
        $sigCollegeId = ! empty($recurSylForSig['college_id']) ? (int) $recurSylForSig['college_id'] : null;
        $effRaw = $row->effectivity_date ?? null;
        if (($effRaw === null || $effRaw === '') && (int) ($row->ml_id ?? 0) > 0 && self::hasTableCached('dcs_masterlist_registration')) {
            $effRaw = DB::table('dcs_masterlist_registration')
                ->where('id', (int) $row->ml_id)
                ->value('effectivity_date');
        }
        $effDate = '';
        if (! empty($effRaw)) {
            try {
                $effDate = \Carbon\Carbon::parse((string) $effRaw)->toDateString();
            } catch (\Throwable) {
                $effDate = '';
            }
        }
        $payload = [
            'document_no' => trim((string) ($row->doc_no ?? '')),
            'current_title' => trim((string) ($row->doc_title ?? '')),
            'originator' => trim((string) ($row->originator_label ?? '')),
            'revise_no' => (int) ($row->revise_no ?? 0),
            'effectivity_date' => $effDate,
            'doc_type' => $typeLabel !== '' ? $typeLabel : 'Document',
            'doc_type_kind' => $kind,
            'request_id' => $requestId,
            'masterlist_id' => (int) ($row->ml_id ?? 0),
            'is_non_originating' => (function () use ($row): bool {
                $mlId = (int) ($row->ml_id ?? 0);
                $curOffice = RegisterQueryHelper::currentOfficeId();
                if ($mlId < 1 || ! $curOffice) {
                    return false;
                }
                $orig = self::originalSourceOfficesForMasterlist($mlId);
                return $orig['ids'] !== [] && ! in_array((int) $curOffice, $orig['ids'], true);
            })(),
            'original_office_names' => (function () use ($row): string {
                $mlId = (int) ($row->ml_id ?? 0);
                if ($mlId < 1) {
                    return '';
                }
                $orig = self::originalSourceOfficesForMasterlist($mlId);
                return implode(', ', $orig['names']);
            })(),
            'doc_type_id' => (int) ($row->doc_type_id ?? 0),
            'sub_type_id' => (int) ($row->sub_type_id ?? 0),
            'distribute_office_ids' => self::distributionOfficeIdsForRequest($requestId),
            'approvals' => self::approvalsForRegisteredRequest($requestId),
            // Prefer signatories saved on the registered DRF; else Settings assignment for this type (+ college for Syllabi/TOS).
            'signatories' => self::signatoriesForRegisteredRequest($requestId)
                ?? self::drfSignatoryPrefill(
                    $kind,
                    (int) ($row->doc_type_id ?? 0) ?: null,
                    (int) ($row->sub_type_id ?? 0) ?: null,
                    $sigCollegeId
                ),
            // Settings → office DCN reviewers/approvals for this catalog type.
            'dcn_signatories' => self::dcnSignatoryPrefill(
                $kind,
                (int) ($row->doc_type_id ?? 0) ?: null,
                (int) ($row->sub_type_id ?? 0) ?: null
            ),
        ];
        // Prefer approvals already on a registered DCN; else Settings DCN assignment.
        if (($payload['approvals'] ?? []) === [] && is_array($payload['dcn_signatories'] ?? null)) {
            $payload['approvals'] = array_values(array_filter(
                (array) ($payload['dcn_signatories']['approvals'] ?? []),
                fn ($row) => is_array($row) && (
                    trim((string) ($row['position'] ?? '')) !== ''
                    || trim((string) ($row['name'] ?? '')) !== ''
                )
            ));
        }
        $docNo = (string) ($row->doc_no ?? '');
        $docTitle = (string) ($row->doc_title ?? '');
        $originLabel = trim((string) ($row->originator_label ?? ''));
        $matchedMlId = (int) ($row->ml_id ?? $row->id ?? 0);
        if ($purpose === 'recur') {
            // Non-syllabi: only one open Recurring DRF at a time per registered document.
            // Syllabi/TOS: allow multiple open Recurring DRFs for remaining courses until
            // all configured courses for the next school year are requested/registered.
            $openDrf = $recurSylForSig === null
                ? self::findOpenDuplicateRecurringDrf($docNo, $docTitle, $exceptId)
                : null;
            if ($openDrf) {
                $payload['open_request_type'] = 'recurring_drf';
                $payload['open_request_message'] = self::duplicateRecurringDrfMessage($openDrf);
                // Only expose open-form id/url when this user may open that record (no cross-office IDOR).
                if (self::userCanAccessOfficeIntakeRecord($openDrf, 'drf')) {
                    $payload['open_request_id'] = (int) $openDrf->id;
                    $payload['open_drf_id'] = (int) $openDrf->id;
                    $payload['open_request_url'] = route('dcs.office.drf.show', ['id' => (int) $openDrf->id], false);
                } else {
                    $payload['open_request_message'] = 'A Recurring DRF for this document is already submitted by another office and still waiting to be registered.';
                }
            } else {
                $openDcn = self::findOpenDuplicateDcn($docNo, $docTitle, '', [$originLabel], null, $matchedMlId > 0 ? $matchedMlId : null);
                if ($openDcn) {
                    $payload['open_request_type'] = 'dcn';
                    $payload['open_request_message'] = self::duplicateDcnBlocksRecurringMessage($openDcn);
                    if (self::userCanAccessOfficeIntakeRecord($openDcn, 'dcn')) {
                        $payload['open_request_id'] = (int) $openDcn->id;
                        $payload['open_dcn_id'] = (int) $openDcn->id;
                        $payload['open_request_url'] = route('dcs.office.dcn.show', ['id' => (int) $openDcn->id], false);
                    } else {
                        $payload['open_request_message'] = 'A Document Change Notice for this document is already submitted by another office and still waiting to be registered.';
                    }
                }
            }
            if ($recurSylForSig !== null) {
                $payload['recurring_syllabi'] = $recurSylForSig;
                if (
                    empty($payload['open_request_message'])
                    && ! empty($recurSylForSig['missing_next_school_year_message'])
                ) {
                    $payload['open_request_type'] = 'missing_school_year';
                    $payload['open_request_message'] = (string) $recurSylForSig['missing_next_school_year_message'];
                } elseif (empty($payload['open_request_message'])) {
                    $completion = RegisterQueryHelper::recurringSyllabiNextYearCompletion($requestId, (int) ($row->sub_type_id ?? 0));
                    if ($completion['all_completed']) {
                        $nextLabel = (string) ($recurSylForSig['next_school_year'] ?: $recurSylForSig['expected_next_school_year'] ?: 'the next school year');
                        $cName = (string) ($recurSylForSig['college_name'] ?: 'this college');
                        $sName = (string) ($recurSylForSig['semester_name'] ?: 'this semester');
                        $ctName = trim((string) ($recurSylForSig['course_type'] ?? ''));
                        $scope = implode(', ', array_filter([$cName, $ctName, $sName]));
                        $payload['open_request_type'] = 'all_courses_completed';
                        $payload['open_request_message'] = "All courses for S/Y {$nextLabel} ({$scope}) have already been requested or registered. This school year can no longer be recurred.";
                    }
                }
            }
        } else {
            // Block non-originating office DCN revisions right during "Find document" when disabled by Admin Console policy.
            if ($matchedMlId > 0 && RegisterQueryHelper::isLimitedDcsUser() && ! \App\Services\DcsGovernanceService::isNonOriginDcnAllowed()) {
                $currOfficeId = RegisterQueryHelper::currentOfficeId();
                $origSrc = self::originalSourceOfficesForMasterlist($matchedMlId);
                $isNonOrig = $origSrc['ids'] !== []
                    && $currOfficeId
                    && ! in_array((int) $currOfficeId, $origSrc['ids'], true);
                if ($isNonOrig) {
                    $ownerLabel = $origSrc['names'] !== [] ? implode(', ', $origSrc['names']) : 'another office';
                    $payload['open_request_type'] = 'non_origin_blocked';
                    $payload['open_request_message'] = 'This document belongs to ' . $ownerLabel . '. Non-originating office DCN revisions are currently disabled by Admin Console policy.';
                }
            }
            if (empty($payload['open_request_type'])) {
                $open = self::findOpenDuplicateDcn($docNo, $docTitle, '', [$originLabel], $exceptId, $matchedMlId > 0 ? $matchedMlId : null);
                if ($open) {
                    $payload['open_request_type'] = 'dcn';
                    $payload['open_request_message'] = self::duplicateDcnMessage($open);
                    if (self::userCanAccessOfficeIntakeRecord($open, 'dcn')) {
                        $payload['open_request_id'] = (int) $open->id;
                        $payload['open_dcn_id'] = (int) $open->id;
                        $payload['open_request_url'] = route('dcs.office.dcn.show', ['id' => (int) $open->id], false);
                    } else {
                        $payload['open_request_message'] = 'A Document Change Notice for this document is already submitted by another office and has not been registered by RFIU yet. Wait until it is registered before submitting another revision.';
                    }
                } else {
                    $openRecur = self::findOpenDuplicateRecurringDrf($docNo, $docTitle, null);
                    if ($openRecur) {
                        $payload['open_request_type'] = 'recurring_drf';
                        $payload['open_request_message'] = self::duplicateRecurringDrfMessage($openRecur)
                            .' Wait until it is registered before submitting a DCN.';
                        if (self::userCanAccessOfficeIntakeRecord($openRecur, 'drf')) {
                            $payload['open_request_id'] = (int) $openRecur->id;
                            $payload['open_drf_id'] = (int) $openRecur->id;
                            $payload['open_request_url'] = route('dcs.office.drf.show', ['id' => (int) $openRecur->id], false);
                        } else {
                            $payload['open_request_message'] = 'A Recurring DRF for this document is already submitted by another office and still waiting to be registered.';
                        }
                    }
                }
            }
        }
        if ($found) {
            $payload = ['found' => true] + $payload;
        }

        return $payload;
    }

    /**
     * Signatories saved on the registered DRF for this document request (recurring DRF prefill).
     * prepared_by_name: string,
     * prepared_by_designation: string,
     * reviewed_by_name: string,
     * reviewed_by_designation: string,
     * approved_by_name: string,
     * approved_by_designation: string
     * }|null
     * @return array{
     */
    private static function signatoriesForRegisteredRequest(int $requestId): ?array
    {
        if ($requestId < 1 || ! self::hasTableCached('dcs_document_request_form')) {
            return null;
        }

        $columns = [
            'prepared_by_name',
            'prepared_by_designation',
            'reviewed_by_name',
            'reviewed_by_designation',
            'approved_by_name',
            'approved_by_designation',
        ];
        $select = [];
        foreach ($columns as $column) {
            if (self::hasColumnCached('dcs_document_request_form', $column)) {
                $select[] = $column;
            }
        }
        if ($select === []) {
            return null;
        }

        $row = DB::table('dcs_document_request_form')
            ->where('request_id', $requestId)
            ->orderByDesc('id')
            ->first($select);
        if (! $row) {
            return null;
        }

        $payload = [];
        $hasAny = false;
        foreach ($columns as $column) {
            $value = in_array($column, $select, true) ? trim((string) ($row->{$column} ?? '')) : '';
            $payload[$column] = $value;
            if ($value !== '') {
                $hasAny = true;
            }
        }

        return $hasAny ? $payload : null;
    }

    /**
     * Helper used for approvals for registered request.
     */
    private static function approvalsForRegisteredRequest(int $requestId): array
    {
        if ($requestId < 1 || ! self::hasTableCached('dcs_document_change_notice') || ! self::hasTableCached('dcs_dcn_approvals')) {
            return [];
        }
        $dcnId = (int) DB::table('dcs_document_change_notice')->where('request_id', $requestId)->orderByDesc('id')->value('id');
        if ($dcnId < 1) {
            return [];
        }

        return DB::table('dcs_dcn_approvals')
            ->where('dcn_id', $dcnId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['position', 'name'])
            ->map(fn ($row) => [
                'position' => trim((string) ($row->position ?? '')),
                'name' => trim((string) ($row->name ?? '')),
            ])
            ->filter(fn (array $row) => $row['position'] !== '' || $row['name'] !== '')
            ->values()
            ->all();
    }

    /**
     * Parses or normalizes values used by resolve office dcn document.
     * @return array{document_no: string, document_title: string, previous_document_no: string}
     */
    public static function resolveOfficeDcnDocument(Request $request): array
    {
        $finderNo = trim((string) $request->input('finderDocumentNo', ''));
        $currentTitle = trim((string) $request->input('finderCurrentTitle', ''));
        $finderOriginator = trim((string) $request->input('finderOriginator', ''));
        $pickedMlId = (int) $request->input('finderMasterlistId', 0);
        $newTitle = trim((string) $request->input('documentTitle', ''));

        $matched = null;
        if ($pickedMlId > 0) {
            $matched = self::findRevisableRegistrationByMasterlistId($pickedMlId, 'dcn');
        }
        if (! $matched) {
            $matched = self::findRevisableRegistrationMatch($finderNo, $currentTitle, $finderOriginator);
        }
        if (! $matched) {
            throw ValidationException::withMessages([
                'finderDocumentNo' => 'No registered document matched that number, title, and originator.',
            ]);
        }

        if ($newTitle === '') {
            throw ValidationException::withMessages([
                'documentTitle' => 'New document title is required.',
            ]);
        }

        $previous = trim((string) ($matched->doc_no ?? ''));

        return [
            'document_no' => $previous,
            'document_title' => $newTitle,
            'previous_document_no' => $previous,
            'masterlist_id' => (int) ($matched->ml_id ?? $matched->id ?? 0),
        ];
    }

    /**
     * Resolve the registered document a recurring office DRF is based on.
     * Match is number + title + originator. Prefer an explicit masterlist id when
     * the finder list selection sent one (same doc_no can belong to other titles).
     * previous_document_no: string,
     * matched_title: string,
     * matched_originator: string,
     * masterlist_id: int,
     * request_id: int,
     * doc_type_kind: string,
     * distribute_office_ids: list<int>
     * }
     * @return array{
     */
    public static function resolveOfficeDrfRecurDocument(Request $request): array
    {
        $finderNo = trim((string) $request->input('finderDocumentNo', ''));
        $currentTitle = trim((string) $request->input('finderCurrentTitle', ''));
        $finderOriginator = trim((string) $request->input('finderOriginator', ''));
        $confirmed = trim((string) $request->input('documentNoConfirmed', '')) === '1';
        $storedNo = trim((string) $request->input('documentNo', ''));
        $pickedMlId = (int) $request->input('finderMasterlistId', 0);
        $pickedRequestId = (int) $request->input('finderRequestId', 0);

        if (! $confirmed || ($storedNo === '' && $finderNo === '' && $pickedMlId < 1)) {
            throw ValidationException::withMessages([
                'finderDocumentNo' => 'Find the registered document before saving.',
            ]);
        }

        $matched = null;
        if ($pickedMlId > 0) {
            $matched = self::findRevisableRegistrationByMasterlistId($pickedMlId, 'recur');
        }
        if (! $matched && $pickedRequestId > 0 && $currentTitle !== '') {
            $matched = self::findRevisableRegistrationMatch($finderNo !== '' ? $finderNo : $storedNo, $currentTitle, $finderOriginator, 'recur');
            if ($matched && (int) ($matched->request_id ?? 0) !== $pickedRequestId) {
                $matched = null;
            }
        }
        if (! $matched) {
            $matched = self::findRevisableRegistrationMatch($finderNo, $currentTitle, $finderOriginator, 'recur');
        }
        if (! $matched) {
            throw ValidationException::withMessages([
                'finderDocumentNo' => 'No registered document matched that number, title, and originator.',
            ]);
        }

        $previous = trim((string) ($matched->doc_no ?? ''));
        if ($previous === '') {
            throw ValidationException::withMessages([
                'finderDocumentNo' => 'No registered document matched that number, title, and originator.',
            ]);
        }

        // Guard: selected row title must match finder title (prevents Buhi pick → ERP family).
        $matchedTitle = trim((string) ($matched->doc_title ?? ''));
        if ($currentTitle !== '' && mb_strtolower($matchedTitle) !== mb_strtolower($currentTitle)) {
            throw ValidationException::withMessages([
                'finderCurrentTitle' => 'The selected document title does not match the finder title. Select the document again.',
            ]);
        }

        $typeName = trim((string) ($matched->doc_type_name ?? ''));
        $subName = trim((string) ($matched->sub_type_name ?? ''));
        $kind = str_contains(mb_strtolower($typeName.' '.$subName), 'external') ? 'external' : 'internal';
        $requestId = (int) ($matched->request_id ?? 0);

        $catalog = self::resolveIntakeCatalogSelection(
            (int) ($matched->doc_type_id ?? 0) ?: null,
            (int) ($matched->sub_type_id ?? 0) ?: null
        );

        return [
            'previous_document_no' => $previous,
            'matched_title' => $matchedTitle,
            'matched_originator' => trim((string) ($matched->originator_label ?? '')),
            'masterlist_id' => (int) ($matched->ml_id ?? 0),
            'request_id' => $requestId,
            'doc_type_kind' => $catalog['doc_type_kind'] ?: $kind,
            'doc_type_id' => $catalog['doc_type_id'],
            'sub_type_id' => $catalog['sub_type_id'],
            'distribute_office_ids' => self::distributionOfficeIdsForRequest($requestId),
        ];
    }

    /**
     * Loads or finds data for find revisable registration by masterlist id.
     */
    public static function findRevisableRegistrationByMasterlistId(int $masterlistId, ?string $purpose = null): ?object
    {
        if ($masterlistId < 1 || ! self::hasTableCached('dcs_masterlist_registration')) {
            return null;
        }

        $query = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->leftJoin('dcs_doc_types as dt', 'dt.id', '=', 'dr.doc_type_id')
            ->leftJoin('dcs_doc_types as st', 'st.id', '=', 'dr.sub_type_id')
            ->where('ml.id', $masterlistId);
        $originDisplay = RegisterQueryHelper::masterlistOriginatorNameSql('ml');
        RegisterQueryHelper::applyNotDeleted($query, 'dr');
        RegisterQueryHelper::applyExcludeDrafts($query, 'dr');
        RegisterQueryHelper::applyExcludeOfficeIntakeRequests($query, 'dr');
        if ($purpose !== null) {
            if ($purpose !== 'recur') {
                RegisterQueryHelper::applyLatestRevisionStatus($query, 'ml');
            }
            self::excludeObsoleteRevisions($query);
            self::applyDcnOfficeVisibilityScope($query, $purpose);
        }

        $select = [
            'ml.id as ml_id',
            'ml.request_id',
            'ml.doc_no',
            'ml.doc_title',
            'ml.revise_no',
            'dr.doc_type_id',
            'dr.sub_type_id',
            'dt.doc_type_name',
            'st.doc_type_name as sub_type_name',
            DB::raw($originDisplay.' as originator_label'),
        ];
        if (RegisterQueryHelper::supportsRevisionStatus()) {
            $select[] = 'ml.revision_status';
        }
        if (RegisterQueryHelper::supportsAllowsRevisionColumn()) {
            $select[] = 'ml.allows_revision';
        }

        $row = $query->first($select);
        if (! $row) {
            return null;
        }
        if ($purpose !== null && ! self::rowEligibleForRevisablePurpose($row, $purpose)) {
            return null;
        }

        return $row;
    }

    /**
     * Helper used for pending office request counts.
     * @return array{drf: int, dcn: int}
     */
    // =====================================================================
    // SECTION: DASHBOARD COUNTS & DCN→DRF PREFILL
    // =====================================================================
    
    public static function pendingOfficeRequestCounts(): array
    {
        return [
            'drf' => self::countOpenIntake('dcs_office_intake_drf'),
            'dcn' => self::countOpenIntake('dcs_office_intake_dcn'),
        ];
    }

    /**
     * Helper used for pending office request total.
     */
    public static function pendingOfficeRequestTotal(): int
    {
        return (int) self::rememberOfficeInventory(
            'pending_request_total',
            function () {
                $counts = self::pendingOfficeRequestCounts();
                $paired = self::countOpenPairedDrfs();

                return max(0, (int) ($counts['drf'] ?? 0) + (int) ($counts['dcn'] ?? 0) - $paired) + FormLogbookRequestHelper::pendingCountForAdmin();
            },
            20
        );
    }

    /**
     * Counts open DRFs linked to an open DCN (shown combined as a single paired request row).
     */
    private static function countOpenPairedDrfs(): int
    {
        if (
            ! self::hasTableCached('dcs_office_intake_drf')
            || ! self::hasTableCached('dcs_office_intake_dcn')
            || ! self::hasColumnCached('dcs_office_intake_drf', 'source_office_dcn_id')
        ) {
            return 0;
        }

        $query = DB::table('dcs_office_intake_drf as drf')
            ->join('dcs_office_intake_dcn as dcn', 'dcn.id', '=', 'drf.source_office_dcn_id')
            ->whereNotNull('drf.source_office_dcn_id')
            ->where('drf.source_office_dcn_id', '>', 0);

        foreach (['drf' => 'dcs_office_intake_drf', 'dcn' => 'dcs_office_intake_dcn'] as $alias => $table) {
            if (self::hasColumnCached($table, 'rfio_registered_at')) {
                $query->whereNull($alias.'.rfio_registered_at');
            }
            if (self::hasColumnCached($table, 'registered_request_id')) {
                $query->where(function ($sub) use ($alias) {
                    $sub->whereNull($alias.'.registered_request_id')->orWhere($alias.'.registered_request_id', 0);
                });
            }
            if (self::hasColumnCached($table, 'rfio_claimed_at')) {
                $query->whereNull($alias.'.rfio_claimed_at');
            }
        }
        if (self::hasColumnCached('dcs_office_intake_dcn', 'non_origin_approval_status')) {
            $query->where(function ($sub) {
                $sub->whereNull('dcn.non_origin_approval_status')
                    ->orWhere('dcn.non_origin_approval_status', '!=', 'rejected');
            });
        }

        return (int) $query->count();
    }

    /**
     * Compact Request-queue items for the admin DCS dashboard.
     * @return list<array{kind: string, type: string, title: string, meta: string, href: string}>
     */
    public static function dashboardRequestAttentionItems(int $limit = 6): array
    {
        if (! RegisterQueryHelper::canBrowseAllOfficeIntake()) {
            return [];
        }

        $limit = max(1, min(12, $limit));

        return self::listPendingOfficeRequests()
            ->take($limit)
            ->map(function ($row) {
                $type = strtolower((string) ($row->type ?? 'drf'));
                $id = (int) ($row->id ?? 0);
                $office = trim((string) ($row->submitting_office ?? ''));
                $submitter = trim((string) ($row->submitter_name ?? ''));
                $metaParts = array_values(array_filter([$office, $submitter]));

                return [
                    'kind' => 'request',
                    'type' => $type,
                    'title' => trim((string) ($row->title ?? '')) ?: ('Untitled '.strtoupper($type)),
                    'meta' => $metaParts !== [] ? implode(' · ', $metaParts) : 'Waiting in Request',
                    'href' => route('dcs.requests.show', ['type' => $type, 'id' => $id], absolute: false),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Helper used for count open intake.
     */
    private static function countOpenIntake(string $table): int
    {
        if (! self::hasTableCached($table)) {
            return 0;
        }

        $query = DB::table($table);
        if (self::hasColumnCached($table, 'rfio_registered_at')) {
            $query->whereNull('rfio_registered_at');
        }
        if (self::hasColumnCached($table, 'registered_request_id')) {
            $query->where(function ($sub) {
                $sub->whereNull('registered_request_id')->orWhere('registered_request_id', 0);
            });
        }
        if (self::hasColumnCached($table, 'rfio_claimed_at')) {
            $query->whereNull('rfio_claimed_at');
        }
        if ($table === 'dcs_office_intake_dcn' && self::hasColumnCached($table, 'non_origin_approval_status')) {
            $query->where(function ($sub) {
                $sub->whereNull('non_origin_approval_status')
                    ->orWhere('non_origin_approval_status', '!=', 'rejected');
            });
        }
        if ($table === 'dcs_office_intake_drf' && self::hasColumnCached($table, 'source_office_dcn_id') && self::hasColumnCached('dcs_office_intake_dcn', 'non_origin_approval_status')) {
            $query->whereNotExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('dcs_office_intake_dcn as rej_dcn')
                    ->whereColumn('rej_dcn.id', 'dcs_office_intake_drf.source_office_dcn_id')
                    ->where('rej_dcn.non_origin_approval_status', 'rejected');
            });
        }

        return (int) $query->count();
    }

    /**
     * Prefill values for DRF create from an owned office DCN.
     * Description/reason is left blank — office fills it manually.
     * @return array{drfTitle: string, originatorName: string, descriptionReason: string, from_dcn: int}
     */
    public static function drfPrefillFromDcn(int $dcnId): array
    {
        self::assertCanAccessIntake();
        $dcn = self::findOfficeDcn($dcnId);
        abort_unless($dcn, 404);
        self::assertOwnsDcn($dcn);
        self::assertOfficeDcnCanCreateDrf($dcnId);

        $revisions = self::dcnRevisions($dcnId);
        $firstRev = $revisions->first();
        $title = trim((string) ($dcn->document_title ?? ''))
            ?: trim((string) ($firstRev->title ?? ''));
        $docNo = trim((string) ($dcn->previous_document_no ?? ''));
        if ($docNo === '') {
            $docNo = trim((string) ($dcn->document_no ?? ''));
        }
        $sourceMasterlistId = (int) ($dcn->source_masterlist_id ?? 0);
        $registered = $sourceMasterlistId > 0
            ? self::findRevisableRegistrationByMasterlistId($sourceMasterlistId)
            : null;
        if (! $registered && $docNo !== '') {
            $registered = self::latestRegistrationForDocNo($docNo);
        }
        $kind = 'internal';
        $label = '';
        $typeName = '';
        $subName = '';
        $officeIds = [];
        $docTypeId = null;
        $subTypeId = null;
        if ($registered) {
            $typeName = trim((string) ($registered->doc_type_name ?? ''));
            $subName = trim((string) ($registered->sub_type_name ?? ''));
            if ($typeName !== '' && $subName !== '' && mb_strtolower($typeName) !== mb_strtolower($subName)) {
                $label = $typeName.' — '.$subName;
            } else {
                $label = $subName !== '' ? $subName : $typeName;
            }
            $catalog = self::resolveIntakeCatalogSelection(
                (int) ($registered->doc_type_id ?? 0) ?: null,
                (int) ($registered->sub_type_id ?? 0) ?: null
            );
            $docTypeId = $catalog['doc_type_id'];
            $subTypeId = $catalog['sub_type_id'];
            $kind = $catalog['doc_type_kind'] ?: 'internal';
            if (str_contains(mb_strtolower($typeName.' '.$subName), 'external')) {
                $kind = 'external';
            }
            if ($kind === 'internal' && $docTypeId !== null) {
                foreach (self::enabledOfficeDrfTypeRadios() as $opt) {
                    if ((int) ($opt['id'] ?? 0) === $docTypeId) {
                        $kind = (string) $opt['slug'];
                        $subTypeId = null;
                        break;
                    }
                }
            }
            $officeIds = self::distributionOfficeIdsForRequest((int) ($registered->request_id ?? 0));
        }
        $hasResolvedType = $registered !== null
            && ($kind === 'external' || $docTypeId !== null || $subTypeId !== null);

        return [
            'drfTitle' => $title,
            'originatorName' => trim((string) ($dcn->originator_name ?? '')),
            'descriptionReason' => '',
            'from_dcn' => $dcnId,
            'docTypeKind' => $kind,
            'docTypeId' => $docTypeId,
            'subTypeId' => $subTypeId,
            'docTypeName' => $typeName,
            'subTypeName' => $subName,
            'docTypeLabel' => $label,
            'lockDocType' => $hasResolvedType,
            'distributeOfficeIds' => $officeIds,
        ];
    }

    /**
     * Helper used for latest registration for doc no.
     */
    public static function latestRegistrationForDocNo(string $docNo, ?string $title = null): ?object
    {
        $docNo = trim($docNo);
        if ($docNo === '' || ! self::hasTableCached('dcs_masterlist_registration')) {
            return null;
        }

        $query = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->leftJoin('dcs_doc_types as dt', 'dt.id', '=', 'dr.doc_type_id')
            ->leftJoin('dcs_doc_types as st', 'st.id', '=', 'dr.sub_type_id')
            ->whereRaw('LOWER(TRIM(ml.doc_no)) = ?', [mb_strtolower($docNo)]);
        $title = trim((string) $title);
        if ($title !== '') {
            $query->whereRaw('LOWER(TRIM(ml.doc_title)) = ?', [mb_strtolower($title)]);
        }
        RegisterQueryHelper::applyNotDeleted($query, 'dr');
        RegisterQueryHelper::applyExcludeDrafts($query, 'dr');
        RegisterQueryHelper::applyExcludeOfficeIntakeRequests($query, 'dr');
        RegisterQueryHelper::applyLatestRevisionStatus($query, 'ml');

        return $query->orderByDesc('ml.revise_no')->orderByDesc('ml.id')->first([
            'ml.id as masterlist_id',
            'ml.request_id',
            'ml.doc_no',
            'ml.doc_title',
            'ml.revise_no',
            'dr.doc_type_id',
            'dr.sub_type_id',
            'dt.doc_type_name',
            'st.doc_type_name as sub_type_name',
        ]);
    }

    /**
     * Helper used for distribution office ids for request.
     */
    public static function distributionOfficeIdsForRequest(int $requestId): array
    {
        if ($requestId < 1 || ! self::hasTableCached('dcs_document_distribution') || ! self::hasTableCached('dcs_distribution_offices')) {
            return [];
        }
        $distId = (int) (DB::table('dcs_document_distribution')->where('request_id', $requestId)->orderByDesc('id')->value('id') ?: 0);
        if ($distId < 1) {
            return [];
        }

        return DB::table('dcs_distribution_offices')
            ->where('distribution_id', $distId)
            ->whereNotNull('office_id')
            ->orderBy('id')
            ->pluck('office_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->values()
            ->all();
    }

    /**
     * Helper used for linked drf ids for office dcns.
     * @param  list<int>  $dcnIds
     * @return array<int, int>
     */
    public static function linkedDrfIdsForOfficeDcns(array $dcnIds): array
    {
        $dcnIds = array_values(array_unique(array_filter(array_map('intval', $dcnIds), static fn (int $id) => $id > 0)));
        if ($dcnIds === [] || ! self::hasColumnCached('dcs_office_intake_drf', 'source_office_dcn_id')) {
            return [];
        }

        $query = DB::table('dcs_office_intake_drf')
            ->whereIn('source_office_dcn_id', $dcnIds)
            ->orderBy('id');

        $out = [];
        foreach ($query->get(['id', 'source_office_dcn_id']) as $row) {
            $dcnId = (int) $row->source_office_dcn_id;
            if ($dcnId > 0 && ! isset($out[$dcnId])) {
                $out[$dcnId] = (int) $row->id;
            }
        }

        return $out;
    }

    /**
     * Loads or finds data for find linked drf id for office dcn.
     */
    public static function findLinkedDrfIdForOfficeDcn(int $dcnId): ?int
    {
        if ($dcnId < 1 || ! self::hasColumnCached('dcs_office_intake_drf', 'source_office_dcn_id')) {
            return null;
        }

        $query = DB::table('dcs_office_intake_drf')
            ->where('source_office_dcn_id', $dcnId);

        $id = $query->orderBy('id')->value('id');

        return $id ? (int) $id : null;
    }

    /**
     * Loads or finds data for find source dcn id for office drf.
     */
    public static function findSourceDcnIdForOfficeDrf(int $drfId): ?int
    {
        if ($drfId < 1 || ! self::hasColumnCached('dcs_office_intake_drf', 'source_office_dcn_id')) {
            return null;
        }

        $query = DB::table('dcs_office_intake_drf')->where('id', $drfId);

        $dcnId = (int) ($query->value('source_office_dcn_id') ?: 0);

        return $dcnId > 0 ? $dcnId : null;
    }

    /**
     * Helper used for office dcn has linked drf.
     */
    public static function officeDcnHasLinkedDrf(int $dcnId): bool
    {
        return self::findLinkedDrfIdForOfficeDcn($dcnId) !== null;
    }

    /**
     * Helper used for office dcn allows later drf.
     * @throws \Illuminate\Validation\ValidationException
     */
    public static function officeDcnAllowsLaterDrf(int $dcnId): bool
    {
        if ($dcnId < 1 || ! self::hasColumnCached('dcs_office_intake_dcn', 'expects_drf')) {
            return false;
        }

        return (bool) DB::table('dcs_office_intake_dcn')->where('id', $dcnId)->value('expects_drf');
    }

    /**
     * Stops the request if a required condition fails (assert office dcn can create drf).
     *
     * DEBUG: unexpected 403 / abort → check this guard.
     */
    public static function assertOfficeDcnCanCreateDrf(int $dcnId): void
    {
        if (! self::officeDcnAllowsLaterDrf($dcnId)) {
            throw ValidationException::withMessages([
                'from_dcn' => 'This Document Change Notice was created without a Document Request Form. A DRF cannot be added to it.',
            ]);
        }

        $existingId = self::findLinkedDrfIdForOfficeDcn($dcnId);
        if ($existingId === null) {
            return;
        }

        throw ValidationException::withMessages([
            'from_dcn' => 'This Document Change Notice already has a Document Request Form (DRF #'
                . $existingId
                . '). Open that DRF.',
        ]);
    }

    /**
     * Another office DCN for this registered document that RFIU has not registered yet.
     *
     * DEBUG: duplicate blocked or slipped through → check here.
     * @param  list<string>  $originators
     */
    // =====================================================================
    // SECTION: DUPLICATE GUARDS — block second open form for same title/originator
    // =====================================================================
    
    public static function findOpenDuplicateDcn(
        string $docNo,
        string $currentTitle,
        string $newTitle,
        array $originators,
        ?int $exceptId = null,
        ?int $sourceMasterlistId = null
    ): ?object {
        if (! self::hasTableCached('dcs_office_intake_dcn')) {
            return null;
        }

        self::reconcileClaimedIntakesWithRegistrations();

        $hasSourceMlCol = self::hasColumnCached('dcs_office_intake_dcn', 'source_masterlist_id');
        $cols = ['id', 'document_no', 'document_title'];
        if (self::hasColumnCached('dcs_office_intake_dcn', 'created_by')) {
            $cols[] = 'created_by';
        }
        if (self::hasColumnCached('dcs_office_intake_dcn', 'originator_name')) {
            $cols[] = 'originator_name';
        }
        if ($hasSourceMlCol) {
            $cols[] = 'source_masterlist_id';
        }

        // Exact masterlist match catches duplicate open DCNs even when doc_no is blank
        // or when the pending DCN changed both title and originator.
        if ($sourceMasterlistId && $sourceMasterlistId > 0 && $hasSourceMlCol) {
            $byMlQuery = self::openIntakeScope('dcs_office_intake_dcn')
                ->where('source_masterlist_id', $sourceMasterlistId);
            if ($exceptId) {
                $byMlQuery->where('id', '<>', $exceptId);
            }
            $byMl = $byMlQuery->orderBy('id')->first($cols);
            if ($byMl) {
                self::hydrateIntakeOriginators('dcn', [$byMl]);

                return $byMl;
            }
        }

        $docNo = mb_strtolower(trim($docNo));
        $titles = array_values(array_unique(array_filter(array_map(
            static fn ($value) => mb_strtolower(trim((string) $value)),
            [$currentTitle, $newTitle]
        ))));
        $origins = array_values(array_unique(array_filter(array_map(
            static fn ($value) => mb_strtolower(trim((string) $value)),
            $originators
        ))));

        if ($docNo === '') {
            if ($titles === []) {
                return null;
            }
            $noCodeQuery = self::openIntakeScope('dcs_office_intake_dcn');
            if ($exceptId) {
                $noCodeQuery->where('id', '<>', $exceptId);
            }
            if ($hasSourceMlCol) {
                $noCodeQuery->where(function ($inner) {
                    $inner->whereNull('source_masterlist_id')->orWhere('source_masterlist_id', 0);
                });
            }
            $noCodeQuery->whereRaw("LOWER(TRIM(COALESCE(document_title, ''))) IN (".implode(',', array_fill(0, count($titles), '?')).')', $titles);
            $byTitle = $noCodeQuery->orderBy('id')->first($cols);
            if ($byTitle) {
                self::hydrateIntakeOriginators('dcn', [$byTitle]);

                return $byTitle;
            }

            return null;
        }

        $query = self::openIntakeScope('dcs_office_intake_dcn');
        if ($exceptId) {
            $query->where('id', '<>', $exceptId);
        }
        $query->where(function ($inner) use ($docNo) {
            $inner->whereRaw("LOWER(TRIM(COALESCE(previous_document_no, ''))) = ?", [$docNo])
                ->orWhereRaw("LOWER(TRIM(COALESCE(document_no, ''))) = ?", [$docNo]);
        });

        $candidates = $query->orderBy('id')->get($cols);
        self::hydrateIntakeOriginators('dcn', $candidates);
        $legacyFallback = null;
        foreach ($candidates as $row) {
            $rowMlId = $hasSourceMlCol ? (int) ($row->source_masterlist_id ?? 0) : 0;
            // Different explicit masterlist record sharing the same doc_no is not a duplicate.
            if ($sourceMasterlistId && $sourceMasterlistId > 0 && $rowMlId > 0 && $rowMlId !== $sourceMasterlistId) {
                continue;
            }
            $title = mb_strtolower(trim((string) ($row->document_title ?? '')));
            $origin = mb_strtolower(trim((string) ($row->originator_name ?? '')));
            $sameTitle = $title !== '' && in_array($title, $titles, true);
            $sameOrigin = $origin !== '' && in_array($origin, $origins, true);
            if ($sameTitle || $sameOrigin) {
                return $row;
            }
            if ($rowMlId < 1 && $legacyFallback === null) {
                $legacyFallback = $row;
            }
        }

        // Legacy open DCN without source_masterlist_id whose title & originator both changed:
        // if only one latest registered masterlist record has this doc_no, it is the same document.
        if ($legacyFallback !== null && self::hasTableCached('dcs_masterlist_registration')) {
            $docNoCountQ = DB::table('dcs_masterlist_registration as ml')
                ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                ->whereRaw('LOWER(TRIM(ml.doc_no)) = ?', [$docNo]);
            RegisterQueryHelper::applyNotDeleted($docNoCountQ, 'dr');
            RegisterQueryHelper::applyExcludeDrafts($docNoCountQ, 'dr');
            RegisterQueryHelper::applyExcludeOfficeIntakeRequests($docNoCountQ, 'dr');
            RegisterQueryHelper::applyLatestRevisionStatus($docNoCountQ, 'ml');
            if ($docNoCountQ->count() <= 1) {
                return $legacyFallback;
            }
        }

        return null;
    }

    /**
     * Helper used for duplicate dcn message.
     */
    public static function duplicateDcnMessage(object $row): string
    {
        $no = trim((string) ($row->document_no ?? ''));
        $title = trim((string) ($row->document_title ?? ''));
        $label = trim($no.($title !== '' ? ' — '.$title : ''));

        return 'A Document Change Notice for '.($label !== '' ? $label : 'this document')
            .' is already submitted and has not been registered by RFIU yet. Wait until it is registered before submitting another revision.';
    }

    /**
     * Loads or finds data for find open duplicate recurring drf.
     *
     * DEBUG: duplicate blocked or slipped through → check here.
     */
    public static function findOpenDuplicateRecurringDrf(
        string $docNo,
        string $title = '',
        ?int $exceptId = null
    ): ?object {
        if (! self::hasTableCached('dcs_office_intake_drf')
            || ! self::hasColumnCached('dcs_office_intake_drf', 'previous_document_no')) {
            return null;
        }

        self::reconcileClaimedIntakesWithRegistrations();

        $docNo = mb_strtolower(trim($docNo));
        if ($docNo === '') {
            return null;
        }

        $query = self::openIntakeScope('dcs_office_intake_drf')
            ->whereRaw("LOWER(TRIM(COALESCE(previous_document_no, ''))) = ?", [$docNo]);

        // Recurring DRFs only — exclude DRFs that were created from a DCN.
        if (self::hasColumnCached('dcs_office_intake_drf', 'source_office_dcn_id')) {
            $query->where(function ($inner) {
                $inner->whereNull('source_office_dcn_id')->orWhere('source_office_dcn_id', 0);
            });
        }

        if ($exceptId) {
            $query->where('id', '<>', $exceptId);
        }

        $cols = ['id', 'doc_title', 'previous_document_no'];
        if (self::hasColumnCached('dcs_office_intake_drf', 'previous_document_title')) {
            $cols[] = 'previous_document_title';
        }
        $candidates = $query->orderBy('id')->get($cols);
        if ($candidates->isEmpty()) {
            return null;
        }

        $titleKey = mb_strtolower(trim($title));
        if ($titleKey !== '') {
            foreach ($candidates as $row) {
                $rowTitle = mb_strtolower(trim((string) (
                    $row->previous_document_title
                    ?? $row->doc_title
                    ?? ''
                )));
                if ($rowTitle !== '' && $rowTitle === $titleKey) {
                    return $row;
                }
            }
        }

        return $candidates->first();
    }

    /**
     * Helper used for duplicate recurring drf message.
     */
    public static function duplicateRecurringDrfMessage(object $row): string
    {
        $no = trim((string) ($row->previous_document_no ?? ''));
        $title = trim((string) (
            $row->previous_document_title
            ?? $row->doc_title
            ?? ''
        ));
        $label = trim($no.($title !== '' ? ' — '.$title : ''));

        return 'A Recurring DRF for '.($label !== '' ? $label : 'this document')
            .' is already submitted and still waiting to be registered.';
    }

    /**
     * Helper used for duplicate dcn blocks recurring message.
     */
    public static function duplicateDcnBlocksRecurringMessage(object $row): string
    {
        $no = trim((string) ($row->document_no ?? ''));
        $title = trim((string) ($row->document_title ?? ''));
        $label = trim($no.($title !== '' ? ' — '.$title : ''));

        return 'A Document Change Notice for '.($label !== '' ? $label : 'this document')
            .' is already submitted and still waiting to be registered. Finish or cancel that DCN before starting a Recurring DRF.';
    }

    /**
     * Stops the request if a required condition fails (assert no open duplicate dcn).
     *
     * DEBUG: duplicate blocked or slipped through → check here.
     */
    public static function assertNoOpenDuplicateDcn(
        string $docNo,
        string $currentTitle,
        string $newTitle,
        array $originators,
        ?int $exceptId = null,
        ?int $sourceMasterlistId = null
    ): void {
        $existing = self::findOpenDuplicateDcn($docNo, $currentTitle, $newTitle, $originators, $exceptId, $sourceMasterlistId);
        if (! $existing) {
            return;
        }

        throw ValidationException::withMessages([
            'finderDocumentNo' => self::duplicateDcnMessage($existing),
        ]);
    }

    /**
     * Stops the request if a required condition fails (assert no open duplicate recurring drf).
     *
     * DEBUG: duplicate blocked or slipped through → check here.
     */
    public static function assertNoOpenDuplicateRecurringDrf(
        string $docNo,
        string $title = '',
        ?int $exceptId = null
    ): void {
        $existing = self::findOpenDuplicateRecurringDrf($docNo, $title, $exceptId);
        if (! $existing) {
            return;
        }

        throw ValidationException::withMessages([
            'finderDocumentNo' => self::duplicateRecurringDrfMessage($existing),
        ]);
    }

    /**
     * Stops the request if a required condition fails (assert no open duplicate drf).
     *
     * DEBUG: duplicate blocked or slipped through → check here.
     */
    public static function assertNoOpenDuplicateDrf(string $title, string $originator, ?int $exceptId = null): void
    {
        if (! self::hasTableCached('dcs_office_intake_drf')) {
            return;
        }

        self::reconcileClaimedIntakesWithRegistrations();

        $title = mb_strtolower(trim($title));
        $originator = mb_strtolower(trim($originator));
        if ($title === '' || $originator === '') {
            return;
        }

        $query = self::openIntakeScope('dcs_office_intake_drf')
            ->whereRaw('LOWER(TRIM(COALESCE(doc_title, \'\'))) = ?', [$title]);
        if (self::hasColumnCached('dcs_office_intake_drf', 'originator_name')) {
            $query->whereRaw('LOWER(TRIM(COALESCE(originator_name, \'\'))) = ?', [$originator]);
        } elseif (self::hasTableCached('dcs_office_drf_originators')) {
            $query->whereRaw(
                "LOWER(TRIM(COALESCE((SELECT string_agg(og.originator_name, ', ' ORDER BY j.sort_order, j.id) FROM dcs_office_drf_originators j INNER JOIN dcs_originators og ON og.id = j.originator_id WHERE j.office_intake_drf_id = dcs_office_intake_drf.id), ''))) = ?",
                [$originator]
            );
        }
        if ($exceptId) {
            $query->where('id', '<>', $exceptId);
        }

        $existing = $query->orderBy('id')->first(['id', 'doc_title']);
        if (! $existing) {
            return;
        }

        throw ValidationException::withMessages([
            'drfTitle' => 'A Document Request Form for "'.trim((string) ($existing->doc_title ?? '')).'"'
                .' by this originator is already submitted and still waiting to be registered. Open DRF #'.(int) $existing->id.'.',
        ]);
    }

    /**
     * Helper used for open intake scope.
     */
    private static function openIntakeScope(string $table)
    {
        $query = DB::table($table);
        if (self::hasColumnCached($table, 'rfio_registered_at')) {
            $query->whereNull('rfio_registered_at');
        }
        if (self::hasColumnCached($table, 'registered_request_id')) {
            $supportsDrafts = self::hasTableCached('dcs_document_requests') && RegisterQueryHelper::supportsDrafts();
            $query->where(function ($inner) use ($table, $supportsDrafts) {
                $inner->whereNull($table . '.registered_request_id')
                    ->orWhere($table . '.registered_request_id', 0);
                if ($supportsDrafts) {
                    $inner->orWhereExists(function ($draftSub) use ($table) {
                        $draftSub->select(DB::raw(1))
                            ->from('dcs_document_requests as ofi_open_dr')
                            ->whereColumn('ofi_open_dr.id', $table . '.registered_request_id')
                            ->where('ofi_open_dr.is_draft', true);
                    });
                }
            });
        }
        if ($table === 'dcs_office_intake_dcn' && self::hasColumnCached($table, 'non_origin_approval_status')) {
            $query->where(function ($inner) {
                $inner->whereNull('non_origin_approval_status')
                    ->orWhere('non_origin_approval_status', '!=', 'rejected');
            });
        }

        return $query;
    }

    /**
     * Helper used for current user office for dcn.
     */
    public static function currentUserOfficeForDcn(): array
    {
        $id = RegisterQueryHelper::currentOfficeId();
        $code = trim((string) (RegisterQueryHelper::currentOfficeCode() ?? ''));
        $name = RegisterQueryHelper::currentOfficeName();
        $name = $name !== '—' ? trim($name) : '';
        $label = '';
        if ($code !== '' && $name !== '') {
            $label = $code . ' — ' . $name;
        } elseif ($name !== '') {
            $label = $name;
        } elseif ($code !== '') {
            $label = $code;
        }

        return [
            'id' => $id,
            'code' => $code,
            'name' => $name,
            'label' => $label,
        ];
    }

    /**
     * Helper used for locked department office id.
     */
    private static function lockedDepartmentOfficeId(): int
    {
        $id = RegisterQueryHelper::currentOfficeId();
        if (! $id) {
            throw ValidationException::withMessages([
                'departmentOfficeId' => 'Your account has no office assigned.',
            ]);
        }

        return $id;
    }

    /**
     * Helper used for originator matches user.
     */
    public static function originatorMatchesUser(?string $originatorName, ?int $originatorAccountId = null): bool
    {
        return RegisterQueryHelper::originatorMatchesCurrentUser($originatorName, $originatorAccountId);
    }

    /**
     * Helper used for merge joined originator.
     */
    private static function mergeJoinedOriginator(Request $request): void
    {
        $request->merge([
            'originatorName' => RegisterPersistHelper::joinedOriginatorNames($request->input('originatorName')),
        ]);
    }

    /**
     * Helper used for bump office inventory cache.
     */
    public static function bumpOfficeInventoryCache(): void
    {
        try {
            $version = (int) Cache::get('dcs.ofi.inventory.version', 1);
            Cache::forever('dcs.ofi.inventory.version', $version + 1);
        } catch (\Throwable) {
        }
    }

    /**
     * Helper used for office inventory cache version.
     */
    private static function officeInventoryCacheVersion(): int
    {
        try {
            return (int) Cache::get('dcs.ofi.inventory.version', 1);
        } catch (\Throwable) {
            return 1;
        }
    }

    /**
     * Workday-friendly default TTL: repeated Incoming/Masterlist polls reuse
     * totals/groups/pages instead of re-scanning distribution rows every click.
     */
    private static function rememberOfficeInventory(string $suffix, callable $loader, int $ttl = 90): mixed
    {
        $officeId = (int) (RegisterQueryHelper::currentOfficeId() ?? 0);
        $rdp = auth()->user()?->permissions?->can_access_rdp ? '1' : '0';
        $key = 'dcs.ofi.inv.' . self::officeInventoryCacheVersion() . '.' . $officeId . '.' . $rdp . '.' . $suffix;
        try {
            $cached = Cache::get($key);
            if ($cached !== null) {
                return $cached;
            }
        } catch (\Throwable) {
            $cached = null;
        }

        $value = $loader();
        try {
            Cache::put($key, $value, $ttl);
        } catch (\Throwable) {
        }

        return $value;
    }

    // =====================================================================
    // SECTION: CREATE / UPDATE / PREVIEW — office submits DRF or DCN
    // =====================================================================
    
    /**
     * Creates a new office Document Request Form from the Create DRF screen.
     *
     * DEBUG: DRF create fails / duplicate blocked → validation + assertNoOpenDuplicate*.
     */
    /**
     * Prevents duplicate creation when a browser/user submits the same form twice
     * (double-click, network retry, or back-button resubmit) using a per-render
     * submissionToken and an atomic Cache::lock.
     */
    private static function runWithSubmissionIdempotency(string $scope, Request $request, callable $callback): RedirectResponse
    {
        $rawToken = trim((string) $request->input('submissionToken', ''));
        if ($rawToken === '' || strlen($rawToken) > 64 || ! preg_match('/^[A-Za-z0-9\-_]+$/', $rawToken)) {
            // Fail closed: every create form renders a token, so a missing/invalid one
            // means a stale page or a scripted client. Never create without idempotency.
            return back()->withInput()->withErrors(['submissionToken' => 'Your form session expired. Please review the form and submit again.']);
        }

        $userId = (int) auth()->id();
        $doneKey = "dcs.ofi.submit.done.{$scope}.{$userId}.{$rawToken}";
        $lockKey = "dcs.ofi.submit.lock.{$scope}.{$userId}.{$rawToken}";

        $cached = Cache::get($doneKey);
        if (is_array($cached) && ! empty($cached['url'])) {
            $resp = redirect()->to((string) $cached['url']);
            if (! empty($cached['success'])) {
                $resp->with('success', (string) $cached['success']);
            }
            if (! empty($cached['locked'])) {
                $resp->with('locked', true);
            }

            return $resp;
        }

        $lock = Cache::lock($lockKey, 60);
        try {
            $lock->block(8);
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
            // Fail closed: the first submit is still running. Never run the create twice.
            return back()->withInput()->withErrors(['submissionToken' => 'Your previous submit is still processing. Please wait a moment, then check your list before submitting again.']);
        }

        try {
            $cached = Cache::get($doneKey);
            if (is_array($cached) && ! empty($cached['url'])) {
                $resp = redirect()->to((string) $cached['url']);
                if (! empty($cached['success'])) {
                    $resp->with('success', (string) $cached['success']);
                }
                if (! empty($cached['locked'])) {
                    $resp->with('locked', true);
                }

                return $resp;
            }

            /** @var RedirectResponse $response */
            try {
                $response = $callback();
            } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                // DB-level guard (see add_office_intake_unique_guards migration) caught a duplicate.
                throw ValidationException::withMessages([
                    $scope === 'dcn' ? 'finderDocumentNo' : 'drfTitle' => 'This '.strtoupper($scope)
                        .' was already submitted and is still waiting to be registered. Please check your list.',
                ]);
            }

            $targetUrl = $response->getTargetUrl();
            $successMsg = session()->get('success');
            $hasErrors = session()->has('errors') || session()->has('error');
            if ($targetUrl !== '' && ! $hasErrors) {
                try {
                    Cache::put($doneKey, [
                        'url' => $targetUrl,
                        'success' => is_string($successMsg) ? $successMsg : '',
                        'locked' => (bool) session()->get('locked', false),
                    ], 300);
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning('DCS intake idempotency cache write failed', ['error' => $e->getMessage()]);
                }
            }

            return $response;
        } finally {
            try {
                $lock->release();
            } catch (\Throwable) {
                // Ignore if lock already expired.
            }
        }
    }

    /**
     * Serializes concurrent intake inserts on the BUSINESS KEY (not the user) inside a
     * PostgreSQL transaction, so two different users submitting the same DRF/DCN cannot
     * both pass the duplicate checks before either commits. Keys are sorted to avoid deadlocks.
     *
     * @param  array<int, string>  $keys
     */
    private static function acquireIntakeXactLocks(string $scope, array $keys): void
    {
        $keys = array_values(array_unique(array_filter(array_map(
            static fn ($k) => mb_strtolower(trim((string) $k)),
            $keys
        ), static fn ($k) => $k !== '' && $k !== '|')));
        if ($keys === [] || DB::connection()->getDriverName() !== 'pgsql') {
            return;
        }
        sort($keys);
        $namespace = $scope === 'dcn' ? 41002 : 41001;
        foreach ($keys as $key) {
            // Errors propagate: silently losing the lock would re-open the race.
            DB::statement('SELECT pg_advisory_xact_lock(?, hashtext(?))', [$namespace, $key]);
        }
    }

    /**
     * Rejects a syllabi batch when any selected course is already in another open DRF.
     *
     * @param  array<int, int>  $courseIds
     */
    private static function assertNoOpenDrfForCourses(array $courseIds): void
    {
        $courseIds = array_values(array_filter(array_map('intval', $courseIds), static fn ($v) => $v > 0));
        if ($courseIds === [] || ! self::hasTableCached('dcs_office_drf_batch_items')) {
            return;
        }
        $openIds = self::openIntakeScope('dcs_office_intake_drf')->select('id');
        $existing = DB::table('dcs_office_drf_batch_items')
            ->whereIn('course_id', $courseIds)
            ->whereIn('office_intake_drf_id', $openIds)
            ->orderBy('office_intake_drf_id')
            ->first(['office_intake_drf_id', 'course_id']);
        if (! $existing) {
            return;
        }

        throw ValidationException::withMessages([
            'drfTitle' => 'One of the selected courses is already in a DRF that is still waiting to be registered. Open DRF #'
                .(int) $existing->office_intake_drf_id.'.',
        ]);
    }

    /**
     * Lock key for a single DRF: normalized title + originator.
     */
    private static function drfLockKey(string $title, string $originator): string
    {
        return 'drf:'.mb_strtolower(trim($title)).'|'.mb_strtolower(trim($originator));
    }

    /**
     * Lock key for a DCN: source masterlist id when known, else document no / title.
     */
    private static function dcnLockKey(int $masterlistId, string $docNo, string $title): string
    {
        if ($masterlistId > 0) {
            return 'ml:'.$masterlistId;
        }
        $docNo = trim($docNo);

        return $docNo !== '' ? 'no:'.$docNo : 'title:'.trim($title);
    }

    public static function storeDrf(Request $request): RedirectResponse
    {
        return self::runWithSubmissionIdempotency('drf', $request, function () use ($request): RedirectResponse {
            $isBatch = strtolower(trim((string) $request->input('syllabiMode', ''))) === 'batch';
            $rawItems = $request->input('batchItems');
            if ($isBatch && is_array($rawItems) && count($rawItems) > 1) {
                $cids = array_values(array_unique(array_filter(
                    array_map(fn ($i) => (int) ($i['course_id'] ?? 0), $rawItems),
                    fn ($v) => $v > 0
                )));
                $courseMeta = $cids !== [] && self::hasTableCached('dcs_program_courses')
                    ? DB::table('dcs_program_courses')
                        ->whereIn('id', $cids)
                        ->get(['id', 'course_type', 'program_id'])
                        ->keyBy('id')
                    : collect();

                $groups = [];
                foreach ($rawItems as $item) {
                    $cid = (int) ($item['course_id'] ?? 0);
                    $meta = $cid > 0 ? $courseMeta->get($cid) : null;
                    $ct = trim((string) ($meta->course_type ?? ($item['course_type'] ?? $request->input('courseType', ''))));
                    if ($ct === '') {
                        $ct = 'Major';
                    }
                    $groups[$ct][] = $item;
                }

                if (count($groups) > 1) {
                    $createdLabels = [];
                    DB::transaction(function () use ($request, $groups, $courseMeta, &$createdLabels): void {
                        foreach ($groups as $ct => $ctItems) {
                            $ctCourseIds = array_values(array_unique(array_filter(
                                array_map(fn ($i) => (int) ($i['course_id'] ?? 0), $ctItems),
                                fn ($v) => $v > 0
                            )));
                            $ctProgramIds = [];
                            foreach ($ctCourseIds as $cidTmp) {
                                $m = $courseMeta->get($cidTmp);
                                if ($m && ! empty($m->program_id)) {
                                    $ctProgramIds[] = (int) $m->program_id;
                                }
                            }
                            $ctProgramIds = array_values(array_unique($ctProgramIds));

                            $input = $request->all();
                            $input['courseType'] = $ct;
                            $input['batchItems'] = array_values($ctItems);
                            $input['courseIds'] = $ctCourseIds;
                            if ($ctProgramIds !== []) {
                                $input['programIds'] = $ctProgramIds;
                                $input['programId'] = $ctProgramIds[0];
                            } elseif (strcasecmp($ct, 'Major') !== 0) {
                                $input['programIds'] = [];
                                $input['programId'] = null;
                            }

                            $subReq = $request->duplicate(null, $input);
                            self::storeDrfInternal($subReq);
                            $createdLabels[] = $ct;
                        }
                    });

                    return redirect()
                        ->route('dcs.office.drf.index')
                        ->with('success', 'Created ' . count($createdLabels) . ' separate DRF requests by course type (' . implode(', ', $createdLabels) . ').');
                }
            }

            return self::storeDrfInternal($request);
        });
    }

    private static function storeDrfInternal(Request $request): RedirectResponse
    {
        self::assertCanAccessIntake();
        if (\App\Services\DcsGovernanceService::isIntakeFrozen() && RegisterQueryHelper::isLimitedDcsUser()) {
            return back()->withInput()->with('error', \App\Services\DcsGovernanceService::intakeFreezeMessage());
        }
        if (\App\Services\DcsWorkingHoursService::isEnabled()) {
            $notice = \App\Services\DcsWorkingHoursService::intakeNoticeMessage();
            if ($notice !== null) {
                session()->flash('info', $notice);
            }
        }
        RegisterPersistHelper::blankStringsToNull($request);
        self::mergeJoinedOriginator($request);

        $rateCheck = \App\Services\RateLimiterService::check('dcs_create');
        if (!$rateCheck['allowed']) {
            return back()->withInput()->with('error', $rateCheck['message']);
        }

        self::mergeDistributeOfficeBackup($request);

        $postedKindPre = strtolower(trim((string) $request->input('docTypeKind', '')));
        $postedSubTypeIdPre = (int) $request->input('subTypeId', 0);
        $isSyllabiSubTypePre = $postedKindPre === 'internal'
            && self::isOfficeDrfSyllabiLike($postedSubTypeIdPre > 0 ? $postedSubTypeIdPre : null);

        $isBatchRequest = $isSyllabiSubTypePre
            && strtolower(trim((string) $request->input('syllabiMode', 'single'))) === 'batch'
            && (int) $request->input('from_dcn', 0) < 1;

        $data = $request->validate([
            'drfDate' => 'required|date',
            'drfTitle' => $isBatchRequest ? 'nullable|string|max:1000' : 'required|string|max:1000',
            'originatorName' => $isBatchRequest ? 'nullable|string|max:1000' : 'required|string|max:1000',
            'docTypeKind' => 'required|in:internal,external,forms,logbooks',
            'docTypeId' => 'nullable|integer',
            'subTypeId' => 'nullable|integer',
            'courseType' => 'nullable|string|max:100',
            'collegeId' => 'nullable|integer',
            'collegeIds' => 'nullable|array',
            'collegeIds.*' => 'integer',
            'programId' => 'nullable|integer',
            'programIds' => 'nullable|array',
            'programIds.*' => 'integer',
            'courseId' => 'nullable|integer',
            'courseIds' => 'nullable|array',
            'courseIds.*' => 'integer',
            'syllabiMode' => 'nullable|in:single,batch',
            'batchItems' => $isBatchRequest ? 'required|array|min:1' : 'nullable|array',
            'batchItems.*.course_id' => $isBatchRequest ? 'required|integer' : 'nullable|integer',
            'batchItems.*.drfTitle' => $isBatchRequest ? 'required|string|max:500' : 'nullable|string',
            'batchItems.*.originatorName' => $isBatchRequest ? 'required|string|max:500' : 'nullable|string',
            'batchItems.*.descriptionReason' => 'nullable|string|max:5000',
            'semesterId' => 'nullable|integer',
            'schoolYearId' => 'nullable|integer',
            'descriptionReason' => 'required|string|max:5000',
            'distributeToOffice' => 'required|array|min:1',
            'distributeToOffice.*' => 'integer',
            'preparedByName' => 'required|string|max:255',
            'preparedByDesignation' => 'required|string|max:255',
            'reviewedByName' => 'required|string|max:255',
            'reviewedByDesignation' => 'required|string|max:255',
            'approvedByName' => 'required|string|max:255',
            'approvedByDesignation' => 'required|string|max:255',
            'from_dcn' => 'nullable|integer',
            'drfMode' => 'nullable|in:recurring',
            'allowAdditionalFaculty' => 'nullable|boolean',
            'confirmDataCorrect' => 'accepted',
        ], [
            'distributeToOffice.required' => 'Please select at least one office in Distribute Document To.',
            'distributeToOffice.min' => 'Please select at least one office in Distribute Document To.',
        ]);

        if ($isBatchRequest && ! empty($data['batchItems']) && is_array($data['batchItems'])) {
            $data['courseIds'] = array_values(array_unique(array_filter(
                array_map(fn ($item) => (int) ($item['course_id'] ?? 0), $data['batchItems']),
                fn ($cid) => $cid > 0
            )));
        }

        if ($isBatchRequest && ! empty($data['batchItems']) && is_array($data['batchItems'])) {
            $seenPerCourse = [];
            foreach ($data['batchItems'] as $bItem) {
                $bcid = (int) ($bItem['course_id'] ?? 0);
                $bOrigRaw = trim((string) ($bItem['originatorName'] ?? ''));
                $bOrigNorm = mb_strtolower((string) preg_replace('/\s+/', ' ', $bOrigRaw));
                if ($bcid < 1 || $bOrigNorm === '') {
                    continue;
                }
                if (isset($seenPerCourse[$bcid][$bOrigNorm])) {
                    throw ValidationException::withMessages([
                        'batchItems' => "Duplicate faculty \"{$bOrigRaw}\" on the same course. Each separate DRF for a course must have a different faculty originator.",
                    ]);
                }
                $seenPerCourse[$bcid][$bOrigNorm] = true;
            }
        }

        $postedKind = strtolower(trim((string) ($data['docTypeKind'] ?? '')));
        $data = self::resolveOfficeDrfTypeSelection($data);

        // External is kind-only. Forms/Logbooks resolve to their catalog parent.
        // Internal requires catalog document type (+ sub-type when present).
        if ($postedKind === 'external') {
            $data['docTypeId'] = null;
            $data['subTypeId'] = null;
        } elseif (! in_array($postedKind, ['forms', 'logbooks'], true)) {
            if (empty($data['docTypeId'])) {
                throw ValidationException::withMessages([
                    'docTypeId' => 'Select a document type.',
                ]);
            }
            if (self::hasTableCached('dcs_doc_types')) {
                $subCheckQ = DB::table('dcs_doc_types')->where('parent_id', (int) $data['docTypeId']);
                SettingsRecycleHelper::applyNotDeleted($subCheckQ, 'dcs_doc_types');
                if (self::hasColumnCached('dcs_doc_types', 'is_active')) {
                    $subCheckQ->where('is_active', true);
                }
                $hasSubs = $subCheckQ->exists();
                if ($hasSubs && empty($data['subTypeId'])) {
                    throw ValidationException::withMessages([
                        'subTypeId' => 'Select a sub-type for this internal document type.',
                    ]);
                }
            }
        }

        $catalog = self::resolveIntakeCatalogSelection(
            isset($data['docTypeId']) ? (int) $data['docTypeId'] : null,
            isset($data['subTypeId']) ? (int) $data['subTypeId'] : null
        );
        $subTypeIdForGuard = ! empty($catalog['sub_type_id']) ? (int) $catalog['sub_type_id'] : null;
        if ($subTypeIdForGuard && self::isOfficeDrfSyllabiLike($subTypeIdForGuard) && RegisterQueryHelper::isLimitedDcsUser() && ! RegisterQueryHelper::canRequestSyllabiTos()) {
            $errMsg = RegisterQueryHelper::currentCollege() === null
                ? 'Only academic colleges may submit Syllabi or TOS/Rubrics requests.'
                : 'Your account does not have College Records Custodian clearance to submit Syllabi or TOS/Rubrics requests.';

            throw ValidationException::withMessages([
                'subTypeId' => $errMsg,
            ]);
        }
        if ($subTypeIdForGuard && self::isOfficeDrfSyllabiLike($subTypeIdForGuard) && RegisterQueryHelper::isLimitedDcsUser()) {
            $ownCol = RegisterQueryHelper::currentCollege();
            $ownColId = (int) (is_array($ownCol) ? ($ownCol['id'] ?? 0) : ($ownCol->id ?? 0));
            if ($ownColId > 0) {
                $allowedTypes = \App\Services\DcsGovernanceService::allowedCourseTypesForCollege($ownColId);
                $allowedLow = array_map(fn ($t) => strtolower(trim((string) $t)), $allowedTypes);
                $postedTypes = [];
                if (! empty($data['courseTypes']) && is_array($data['courseTypes'])) {
                    $postedTypes = $data['courseTypes'];
                } elseif (! empty($data['courseType'])) {
                    $postedTypes = [(string) $data['courseType']];
                }
                foreach ($postedTypes as $pt) {
                    $ptClean = trim((string) $pt);
                    if ($ptClean !== '' && ! in_array(strtolower($ptClean), $allowedLow, true)) {
                        throw ValidationException::withMessages([
                            'courseType' => "Your college is not assigned to request {$ptClean} syllabi/TOS.",
                        ]);
                    }
                }
            }
        }
        $syllabiCtx = self::resolveOfficeDrfSyllabiContext(
            $data,
            $subTypeIdForGuard
        );
        if ($postedKind === 'internal' && ! $catalog['doc_type_id'] && ! $catalog['sub_type_id']) {
            throw ValidationException::withMessages([
                'docTypeId' => 'Select a document type.',
            ]);
        }
        if (in_array($postedKind, ['forms', 'logbooks'], true)) {
            $data['docTypeKind'] = $postedKind;
        } elseif ($catalog['doc_type_id'] || $catalog['sub_type_id']) {
            $data['docTypeKind'] = $catalog['doc_type_kind'];
        } else {
            $data['docTypeKind'] = in_array($postedKind, ['internal', 'external'], true)
                ? $postedKind
                : 'internal';
        }
        $data['resolvedDocTypeId'] = $catalog['doc_type_id'];
        $data['resolvedSubTypeId'] = $catalog['sub_type_id'];

        $sourceDcnId = (int) ($data['from_dcn'] ?? 0);
        if ($sourceDcnId > 0) {
            $sourceDcn = self::findOfficeDcn($sourceDcnId);
            abort_unless($sourceDcn, 404);
            self::assertOwnsDcn($sourceDcn);
            self::assertOfficeDcnCanCreateDrf($sourceDcnId);
        } else {
            $sourceDcnId = 0;
        }

        $isRecurring = $sourceDcnId < 1 && ($data['drfMode'] ?? '') === 'recurring';
        $previousDocNo = '';
        $previousTitle = '';
        $previousOriginator = '';
        $previousMasterlistId = 0;
        $previousRequestId = 0;
        if ($isRecurring) {
            if (! self::hasColumnCached('dcs_office_intake_drf', 'previous_document_no')) {
                throw ValidationException::withMessages([
                    'finderDocumentNo' => 'Recurring DRF is not available until the database migration for previous_document_no is run.',
                ]);
            }
            $resolved = self::resolveOfficeDrfRecurDocument($request);
            $previousDocNo = $resolved['previous_document_no'];
            $previousTitle = trim((string) ($resolved['matched_title'] ?? ''))
                ?: trim((string) $request->input('finderCurrentTitle', ''));
            $previousOriginator = trim((string) ($resolved['matched_originator'] ?? ''))
                ?: trim((string) $request->input('finderOriginator', ''));
            $previousMasterlistId = (int) ($resolved['masterlist_id'] ?? 0);
            $previousRequestId = (int) ($resolved['request_id'] ?? 0);
            // Prefer registered catalog type / kind when the finder resolved a match.
            if (! empty($resolved['doc_type_kind'])) {
                $data['docTypeKind'] = $resolved['doc_type_kind'];
            }
            if (! empty($resolved['doc_type_id'])) {
                $data['resolvedDocTypeId'] = (int) $resolved['doc_type_id'];
            }
            if (array_key_exists('sub_type_id', $resolved)) {
                $data['resolvedSubTypeId'] = ! empty($resolved['sub_type_id'])
                    ? (int) $resolved['sub_type_id']
                    : null;
            }
            // Keep the DRF title aligned with the selected document family unless the office typed another title.
            if ($previousTitle !== '' && trim((string) ($data['drfTitle'] ?? '')) === '') {
                $data['drfTitle'] = $previousTitle;
            }
            if (empty($syllabiCtx['is_syllabi'])) {
                self::assertNoOpenDuplicateRecurringDrf($previousDocNo, $previousTitle);
            }
            $openDcn = self::findOpenDuplicateDcn(
                $previousDocNo,
                $previousTitle,
                '',
                [
                    $previousOriginator,
                    trim((string) ($data['originatorName'] ?? '')),
                ],
                null,
                $previousMasterlistId > 0 ? $previousMasterlistId : null
            );
            if ($openDcn) {
                throw ValidationException::withMessages([
                    'finderDocumentNo' => self::duplicateDcnBlocksRecurringMessage($openDcn),
                ]);
            }
            if (! empty($syllabiCtx['is_syllabi']) && $previousRequestId > 0) {
                $recurSyl = RegisterQueryHelper::recurringSyllabiContextForRequest($previousRequestId);
                if ($recurSyl !== null) {
                    if (! empty($recurSyl['missing_next_school_year_message'])) {
                        throw ValidationException::withMessages([
                            'schoolYearId' => (string) $recurSyl['missing_next_school_year_message'],
                        ]);
                    }
                    $completion = RegisterQueryHelper::recurringSyllabiNextYearCompletion(
                        $previousRequestId,
                        (int) ($data['resolvedSubTypeId'] ?? 0)
                    );
                    if ($completion['all_completed']) {
                        $nextLabel = (string) ($recurSyl['next_school_year'] ?: $recurSyl['expected_next_school_year'] ?: 'the next school year');
                        throw ValidationException::withMessages([
                            'schoolYearId' => "All courses for S/Y {$nextLabel} have already been requested or registered. This school year can no longer be recurred.",
                        ]);
                    }
                    $expectedCollegeId = (int) ($recurSyl['college_id'] ?? 0);
                    $expectedSemesterId = (int) ($recurSyl['semester_id'] ?? 0);
                    $expectedNextSyId = (int) ($recurSyl['next_school_year_id'] ?? 0);
                    $expectedCourseType = trim((string) ($recurSyl['course_type'] ?? ''));

                    if ($expectedCollegeId > 0 && (int) ($syllabiCtx['college_id'] ?? 0) !== $expectedCollegeId) {
                        $cName = (string) ($recurSyl['college_name'] ?: 'the previously registered college');
                        throw ValidationException::withMessages([
                            'collegeId' => "Recurring Syllabi / TOS must use the same college ({$cName}).",
                        ]);
                    }
                    if ($expectedSemesterId > 0 && (int) ($syllabiCtx['semester_id'] ?? 0) !== $expectedSemesterId) {
                        $sName = (string) ($recurSyl['semester_name'] ?: 'the previously registered semester');
                        throw ValidationException::withMessages([
                            'semesterId' => "Recurring Syllabi / TOS must use the same semester ({$sName}).",
                        ]);
                    }
                    if ($expectedNextSyId > 0 && (int) ($syllabiCtx['school_year_id'] ?? 0) !== $expectedNextSyId) {
                        $nextLabel = (string) ($recurSyl['next_school_year'] ?: $recurSyl['expected_next_school_year'] ?: 'the next school year');
                        throw ValidationException::withMessages([
                            'schoolYearId' => "Recurring Syllabi / TOS must advance to the next school year (S/Y {$nextLabel}).",
                        ]);
                    }
                    if ($expectedCourseType !== '' && self::hasColumnCached('dcs_program_courses', 'course_type')) {
                        $selectedCourseIds = array_values(array_unique(array_filter(array_map('intval', (array) ($syllabiCtx['course_ids'] ?? [])))));
                        if ($selectedCourseIds !== []) {
                            $wrongCourseType = DB::table('dcs_program_courses')
                                ->whereIn('id', $selectedCourseIds)
                                ->where(function ($q) use ($expectedCourseType) {
                                    $q->whereNull('course_type')
                                        ->orWhere('course_type', '!=', $expectedCourseType);
                                })
                                ->exists();
                            if ($wrongCourseType) {
                                throw ValidationException::withMessages([
                                    'courseId' => "Recurring Syllabi / TOS must use the same course type ({$expectedCourseType}).",
                                ]);
                            }
                        }
                    }
                }
            }
        }

            // Guard on New DRF (non-recurring, non-DCN): if an earlier school year is already registered
            // for this college + course type + semester + sub-type, require Recurring DRF instead.
            if (! $isRecurring && $sourceDcnId < 1 && ! empty($syllabiCtx['is_syllabi'])) {
                $selCollegeId = (int) ($syllabiCtx['college_id'] ?? 0);
                $selSemesterId = (int) ($syllabiCtx['semester_id'] ?? 0);
                $selSyId = (int) ($syllabiCtx['school_year_id'] ?? 0);
                $selSubId = (int) ($data['resolvedSubTypeId'] ?? 0);
                $selCourseType = trim((string) ($data['courseType'] ?? ''));
                if ($selCourseType === '' && ! empty($syllabiCtx['course_id']) && self::hasColumnCached('dcs_program_courses', 'course_type')) {
                    $selCourseType = trim((string) (DB::table('dcs_program_courses')->where('id', (int) $syllabiCtx['course_id'])->value('course_type') ?? ''));
                }
                if ($selCollegeId > 0 && $selSemesterId > 0 && $selSyId > 0 && $selSubId > 0 && $selCourseType !== '') {
                    $selSyLabel = trim((string) (DB::table('dcs_school_years')->where('id', $selSyId)->value('school_year') ?? ''));
                    $selRange = RegisterQueryHelper::parseSchoolYearRange($selSyLabel);
                    if ($selRange !== null) {
                        $ctxKey = $selCollegeId . ':' . $selSemesterId . ':' . mb_strtolower($selCourseType) . ':' . $selSubId;
                        $registeredList = self::officeDrfRegisteredSyllabiContexts()[$ctxKey] ?? [];
                        foreach ($registeredList as $regEntry) {
                            if ((int) ($regEntry['start_year'] ?? 0) < $selRange[0]) {
                                $prevSy = (string) ($regEntry['school_year'] ?? '');
                                throw ValidationException::withMessages([
                                    'schoolYearId' => "A registered document already exists for S/Y {$prevSy}. To request S/Y {$selSyLabel}, please submit a Recurring DRF instead of a New DRF.",
                                ]);
                            }
                        }
                    }
                }
            }

        // Syllabi/TOS batch mode: create 1 single DRF request record carrying all selected courses
        // (each with its own Document Title, Originator, and Description) so Admin sees 1 request per college
        // while printing/previewing renders each course as its own DRF (2-up per long bond).
        if ($isBatchRequest && ! empty($syllabiCtx['is_syllabi']) && ! empty($data['batchItems']) && is_array($data['batchItems'])) {
            $batchItems = array_values($data['batchItems']);

            $officeIds = [self::lockedDepartmentOfficeId()];
            $userId = (int) auth()->id();
            $now = now();
            $totalBatchCount = count($batchItems);

            // Resolve each batch item's own (program_id, college_id) so multi-college GE/PE/NSTP
            // submissions split cleanly into 1 grouped DRF per college (Option A).
            $allItemCourseIds = array_values(array_unique(array_filter(
                array_map(fn ($i) => (int) ($i['course_id'] ?? 0), $batchItems),
                fn ($v) => $v > 0
            )));
            $courseMetaById = collect();
            if ($allItemCourseIds !== [] && self::hasTableCached('dcs_program_courses') && self::hasTableCached('dcs_programs')) {
                $courseMetaById = DB::table('dcs_program_courses as c')
                    ->join('dcs_programs as p', 'p.id', '=', 'c.program_id')
                    ->whereIn('c.id', $allItemCourseIds)
                    ->get(['c.id', 'c.program_id', 'p.college_id'])
                    ->keyBy(fn ($r) => (int) $r->id);
            }

            $itemsByCollege = [];
            $defaultCollegeId = (int) ($syllabiCtx['college_id'] ?? 0);
            $defaultProgramId = (int) ($syllabiCtx['program_id'] ?? 0);
            foreach ($batchItems as $bItem) {
                $cid = (int) ($bItem['course_id'] ?? 0);
                $meta = $courseMetaById->get($cid);
                $itemCollegeId = $meta ? (int) ($meta->college_id ?? $defaultCollegeId) : $defaultCollegeId;
                $itemProgramId = $meta ? (int) ($meta->program_id ?? $defaultProgramId) : $defaultProgramId;
                if (! isset($itemsByCollege[$itemCollegeId])) {
                    $itemsByCollege[$itemCollegeId] = [
                        'college_id' => $itemCollegeId,
                        'first_program_id' => $itemProgramId,
                        'items' => [],
                    ];
                }
                $itemsByCollege[$itemCollegeId]['items'][] = $bItem;
            }

            $createdGroups = DB::transaction(function () use (
                $itemsByCollege,
                $syllabiCtx,
                $data,
                $officeIds,
                $userId,
                $now,
                $previousDocNo,
                $previousTitle,
                $previousOriginator,
                $previousMasterlistId,
                $previousRequestId
            ) {
                $batchLockKeys = [];
                foreach ($itemsByCollege as $g) {
                    foreach ($g['items'] as $bi) {
                        $cidLock = (int) ($bi['course_id'] ?? 0);
                        if ($cidLock > 0) {
                            $batchLockKeys[] = 'course:'.$cidLock;
                        }
                        $batchLockKeys[] = self::drfLockKey((string) ($bi['drfTitle'] ?? ''), (string) ($bi['originatorName'] ?? ''));
                    }
                }
                self::acquireIntakeXactLocks('drf', $batchLockKeys);
                $created = [];
                foreach ($itemsByCollege as $grp) {
                    $grpItems = $grp['items'];
                    $grpCount = count($grpItems);
                    $firstItem = $grpItems[0];
                    $firstTitle = trim((string) ($firstItem['drfTitle'] ?? ''));
                    $summaryTitle = $grpCount > 1
                        ? ($firstTitle . ' (+' . ($grpCount - 1) . ' more)')
                        : $firstTitle;
                    $allOriginators = [];
                    foreach ($grpItems as $bItem) {
                        foreach (RegisterPersistHelper::parseOriginatorNameList($bItem['originatorName'] ?? '') as $part) {
                            $part = trim((string) $part);
                            if ($part !== '' && ! in_array($part, $allOriginators, true)) {
                                $allOriginators[] = $part;
                            }
                        }
                    }
                    $combinedOriginator = implode(', ', $allOriginators);
                    self::assertNoOpenDuplicateDrf($summaryTitle, $combinedOriginator);
                    foreach ($grpItems as $bItemChk) {
                        self::assertNoOpenDuplicateDrf(
                            (string) ($bItemChk['drfTitle'] ?? ''),
                            (string) ($bItemChk['originatorName'] ?? '')
                        );
                    }
                    self::assertNoOpenDrfForCourses(array_map(fn ($i) => (int) ($i['course_id'] ?? 0), $grpItems));
                    $sharedDesc = trim((string) ($data['descriptionReason'] ?? ''));
                    $summaryDesc = $sharedDesc !== '' ? $sharedDesc : trim((string) ($firstItem['descriptionReason'] ?? ''));
                    $grpItems = array_map(static function (array $bItem) use ($summaryDesc): array {
                        $itemDesc = trim((string) ($bItem['descriptionReason'] ?? ''));
                        $bItem['descriptionReason'] = $itemDesc !== '' ? $itemDesc : $summaryDesc;

                        return $bItem;
                    }, $grpItems);
                    $grpCourseIds = array_values(array_unique(array_filter(
                        array_map(fn ($i) => (int) ($i['course_id'] ?? 0), $grpItems),
                        fn ($v) => $v > 0
                    )));
                    $grpSyllabiCtx = array_merge($syllabiCtx, [
                        'college_id' => (int) ($grp['college_id'] ?: ($syllabiCtx['college_id'] ?? 0)),
                        'program_id' => (int) ($grp['first_program_id'] ?: ($syllabiCtx['program_id'] ?? 0)),
                        'course_id' => $grpCourseIds[0] ?? (int) ($syllabiCtx['course_id'] ?? 0),
                        'course_ids' => $grpCourseIds,
                    ]);

                    $row = [
                        'drf_no' => null,
                        'drf_date' => $data['drfDate'] ?? null,
                        'doc_title' => $summaryTitle,
                        'created_by' => $userId,
                        'created_at' => $now,
                        'updated_at' => $now,
                        'prepared_by_name' => trim((string) ($data['preparedByName'] ?? '')) ?: null,
                        'doc_type_kind' => $data['docTypeKind'] ?? null,
                        'description_reason' => $summaryDesc !== '' ? $summaryDesc : null,
                    ];
                    if (self::hasColumnCached('dcs_office_intake_drf', 'doc_type_id')) {
                        $row['doc_type_id'] = ! empty($data['resolvedDocTypeId']) ? (int) $data['resolvedDocTypeId'] : null;
                    }
                    if (self::hasColumnCached('dcs_office_intake_drf', 'sub_type_id')) {
                        $row['sub_type_id'] = ! empty($data['resolvedSubTypeId']) ? (int) $data['resolvedSubTypeId'] : null;
                    }
                    self::applyOfficeDrfSyllabiColumns($row, $grpSyllabiCtx);
                    if (self::hasColumnCached('dcs_office_intake_drf', 'originator_name')) {
                        $row['originator_name'] = $combinedOriginator !== '' ? $combinedOriginator : null;
                    }
                    if ($previousDocNo !== '' && self::hasColumnCached('dcs_office_intake_drf', 'previous_document_no')) {
                        $row['previous_document_no'] = $previousDocNo;
                    }
                    if ($previousTitle !== '' && self::hasColumnCached('dcs_office_intake_drf', 'previous_document_title')) {
                        $row['previous_document_title'] = $previousTitle;
                    }
                    if ($previousOriginator !== '' && self::hasColumnCached('dcs_office_intake_drf', 'previous_originator')) {
                        $row['previous_originator'] = $previousOriginator;
                    }
                    if ($previousMasterlistId > 0 && self::hasColumnCached('dcs_office_intake_drf', 'previous_masterlist_id')) {
                        $row['previous_masterlist_id'] = $previousMasterlistId;
                    }
                    if ($previousRequestId > 0 && self::hasColumnCached('dcs_office_intake_drf', 'previous_request_id')) {
                        $row['previous_request_id'] = $previousRequestId;
                    }
                    foreach ([
                        'prepared_by_designation' => 'preparedByDesignation',
                        'reviewed_by_name' => 'reviewedByName',
                        'reviewed_by_designation' => 'reviewedByDesignation',
                        'approved_by_name' => 'approvedByName',
                        'approved_by_designation' => 'approvedByDesignation',
                    ] as $column => $inputKey) {
                        $row[$column] = trim((string) ($data[$inputKey] ?? '')) ?: null;
                    }

                    if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
                        \App\Services\DcsWorkingHoursService::ensureVisibilityColumns();
                        if (self::hasColumnCached('dcs_office_intake_drf', 'visible_to_rfiu_at')) {
                            $row['visible_to_rfiu_at'] = \App\Services\DcsWorkingHoursService::nextWorkingOpenAt();
                        }
                    }
                    $newId = (int) DB::table('dcs_office_intake_drf')->insertGetId($row);
                    self::syncIntakeOriginators('dcs_office_drf_originators', 'office_intake_drf_id', $newId, $combinedOriginator);
                    self::syncDistributeOffices($newId, $data['distributeToOffice'] ?? []);
                    self::saveDrfBatchCourseIds($newId, $grpCourseIds);
                    self::saveDrfBatchItems($newId, $grpItems);

                    foreach ($officeIds as $officeId) {
                        if ($officeId <= 0) {
                            continue;
                        }
                        DB::table('dcs_office_drf_offices')->insert([
                            'office_intake_drf_id' => $newId,
                            'office_id' => $officeId,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }

                    $created[] = [
                        'id' => $newId,
                        'title' => $summaryTitle,
                        'count' => $grpCount,
                    ];
                }

                return $created;
            });

            self::bumpOfficeInventoryCache();
            $notifyOffice = RegisterQueryHelper::rfioNotificationOfficeCode();
            $submitter = RegisterQueryHelper::currentUserDisplayName();
            foreach ($createdGroups as $cg) {
                $cid = (int) $cg['id'];
                $ctitle = (string) $cg['title'];
                $ccount = (int) $cg['count'];
                self::saveIntakeReviewLink('drf', $cid, $request->input('reviewDocumentLink'));
                RegisterPersistHelper::logAdminChange(
                    ($isRecurring ? 'Created recurring office DRF' : 'Created office DRF')
                    . ' (batch of ' . $ccount . ') — ' . $ctitle
                );
                \App\Services\DcsAuditService::log(
                    'office.drf.create',
                    'review_intake',
                    null,
                    null,
                    ['drf_id' => $cid, 'title' => $ctitle, 'batch' => true, 'recurring' => $isRecurring, 'course_count' => $ccount]
                );
                \App\Services\DcsWorkingHoursService::dispatchOrDeferRfiuNotification(
                    'notifyOfficeDrfSubmitted',
                    [
                        $notifyOffice,
                        $submitter,
                        '',
                        $ctitle,
                        $cid,
                    ]
                );
            }

            $groupCount = count($createdGroups);
            if ($groupCount > 1) {
                return redirect()
                    ->route('dcs.office.drf.index')
                    ->with('success', "Saved {$groupCount} batch DRF requests (1 per college, {$totalBatchCount} total courses).");
            }

            $drfId = (int) ($createdGroups[0]['id'] ?? 0);

            return redirect()
                ->route('dcs.office.drf.index')
                ->with('success', $totalBatchCount > 1
                    ? "Document Request Form saved as 1 batch request ({$totalBatchCount} individual DRFs)."
                    : 'Document Request Form saved. This document cannot be edited.')
                ->with('locked', true);
        }

        // Source unit / department is always the signed-in office (same as DCN) — not client-editable.
        $officeIds = [self::lockedDepartmentOfficeId()];

        $userId = (int) auth()->id();
        $now = now();

        $id = DB::transaction(function () use (
            $data,
            $officeIds,
            $userId,
            $now,
            $sourceDcnId,
            $isRecurring,
            $previousDocNo,
            $previousTitle,
            $previousOriginator,
            $previousMasterlistId,
            $previousRequestId,
            $syllabiCtx
        ) {
                self::acquireIntakeXactLocks('drf', array_filter([
                    self::drfLockKey((string) ($data['drfTitle'] ?? ''), (string) ($data['originatorName'] ?? '')),
                    $sourceDcnId > 0 ? 'srcdcn:'.$sourceDcnId : null,
                    $isRecurring && $previousDocNo !== '' ? 'recur:'.$previousDocNo : null,
                ]));
                if ($sourceDcnId > 0) {
                    self::assertOfficeDcnCanCreateDrf($sourceDcnId);
                }
                if ($isRecurring && empty($syllabiCtx['is_syllabi'])) {
                    self::assertNoOpenDuplicateRecurringDrf($previousDocNo, $previousTitle);
                }
                self::assertNoOpenDuplicateDrf(
                    (string) ($data['drfTitle'] ?? ''),
                    (string) ($data['originatorName'] ?? '')
                );
                $row = [
                    'drf_no' => null,
                    'drf_date' => $data['drfDate'] ?? null,
                    'doc_title' => $data['drfTitle'],
                    'created_by' => $userId,
                    'created_at' => $now,
                    'updated_at' => $now,
                    'prepared_by_name' => trim((string) ($data['preparedByName'] ?? '')) ?: null,
                    'doc_type_kind' => $data['docTypeKind'] ?? null,
                    'description_reason' => trim((string) ($data['descriptionReason'] ?? '')) ?: null,
                ];
                if (self::hasColumnCached('dcs_office_intake_drf', 'doc_type_id')) {
                    $row['doc_type_id'] = ! empty($data['resolvedDocTypeId']) ? (int) $data['resolvedDocTypeId'] : null;
                }
                if (self::hasColumnCached('dcs_office_intake_drf', 'sub_type_id')) {
                    $row['sub_type_id'] = ! empty($data['resolvedSubTypeId']) ? (int) $data['resolvedSubTypeId'] : null;
                }
                self::applyOfficeDrfSyllabiColumns($row, $syllabiCtx);
                if (self::hasColumnCached('dcs_office_intake_drf', 'originator_name')) {
                    $row['originator_name'] = RegisterPersistHelper::joinedOriginatorNames($data['originatorName'] ?? null) ?: null;
                }

                if ($sourceDcnId > 0) {
                    $row['source_office_dcn_id'] = $sourceDcnId;
                }
                if ($previousDocNo !== '' && self::hasColumnCached('dcs_office_intake_drf', 'previous_document_no')) {
                    $row['previous_document_no'] = $previousDocNo;
                }
                if ($previousTitle !== '' && self::hasColumnCached('dcs_office_intake_drf', 'previous_document_title')) {
                    $row['previous_document_title'] = $previousTitle;
                }
                if ($previousOriginator !== '' && self::hasColumnCached('dcs_office_intake_drf', 'previous_originator')) {
                    $row['previous_originator'] = $previousOriginator;
                }
                if ($previousMasterlistId > 0 && self::hasColumnCached('dcs_office_intake_drf', 'previous_masterlist_id')) {
                    $row['previous_masterlist_id'] = $previousMasterlistId;
                }
                if ($previousRequestId > 0 && self::hasColumnCached('dcs_office_intake_drf', 'previous_request_id')) {
                    $row['previous_request_id'] = $previousRequestId;
                }
                foreach ([
                    'prepared_by_designation' => 'preparedByDesignation',
                    'reviewed_by_name' => 'reviewedByName',
                    'reviewed_by_designation' => 'reviewedByDesignation',
                    'approved_by_name' => 'approvedByName',
                    'approved_by_designation' => 'approvedByDesignation',
                ] as $column => $inputKey) {
                    $row[$column] = trim((string) ($data[$inputKey] ?? '')) ?: null;
                }

                if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
                    \App\Services\DcsWorkingHoursService::ensureVisibilityColumns();
                    if (self::hasColumnCached('dcs_office_intake_drf', 'visible_to_rfiu_at')) {
                        $row['visible_to_rfiu_at'] = \App\Services\DcsWorkingHoursService::nextWorkingOpenAt();
                    }
                }
                $drfId = DB::table('dcs_office_intake_drf')->insertGetId($row);
                self::saveDrfBatchCourseIds((int) $drfId, ! empty($syllabiCtx['is_syllabi']) ? (array) ($syllabiCtx['course_ids'] ?? []) : []);
                self::saveDrfBatchItems((int) $drfId, []);
                self::syncIntakeOriginators('dcs_office_drf_originators', 'office_intake_drf_id', $drfId, $data['originatorName'] ?? null);
                self::syncDistributeOffices($drfId, $data['distributeToOffice'] ?? []);

                foreach ($officeIds as $officeId) {
                    if ($officeId <= 0) {
                        continue;
                    }
                    DB::table('dcs_office_drf_offices')->insert([
                        'office_intake_drf_id' => $drfId,
                        'office_id' => $officeId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }

                return $drfId;
            });

        self::saveIntakeReviewLink('drf', $id, $request->input('reviewDocumentLink'));
        RegisterPersistHelper::logAdminChange(
            'Created office DRF — ' . ($data['drfTitle'] ?: 'Untitled DRF')
        );
        self::bumpOfficeInventoryCache();

        \App\Services\DcsAuditService::log(
            'office.drf.create',
            'review_intake',
            null,
            null,
            ['drf_id' => $id, 'title' => $data['drfTitle']]
        );

        // A DRF that belongs to a DCN is one combined notice. A DRF on its own stays a DRF notice.
        $notifyOffice = RegisterQueryHelper::rfioNotificationOfficeCode();
        $submitter = RegisterQueryHelper::currentUserDisplayName();
        if ($sourceDcnId > 0) {
            $sourceDcn = self::findOfficeDcn($sourceDcnId);
            \App\Services\DcsWorkingHoursService::dispatchOrDeferRfiuNotification(
                'notifyOfficeDcnWithDrfSubmitted',
                [
                    $notifyOffice,
                    $submitter,
                    (string) ($sourceDcn->document_no ?? ''),
                    $data['drfTitle'],
                    $sourceDcnId,
                ]
            );
        } else {
            \App\Services\DcsWorkingHoursService::dispatchOrDeferRfiuNotification(
                'notifyOfficeDrfSubmitted',
                [
                    $notifyOffice,
                    $submitter,
                    '',
                    $data['drfTitle'],
                    $id,
                ]
            );
        }

        return redirect()
            ->route('dcs.office.drf.index')
            ->with('success', 'Document Request Form saved. This document cannot be edited.')
            ->with('locked', true);
    }

    /**
     * Builds the print/preview data for an office DRF without saving.
     */
    public static function previewDrf(Request $request)
    {
        self::assertCanAccessIntake();
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('distributeToOffice', []))));
        $distributeOffices = self::officesForPreview($ids);
        $logoSrc = self::printLogoSrc();
        $sourceOffices = collect();
        $viewerMode = false;
        $allowPrint = false;

        // Editable Form Templates layout drives office DRF print/preview.
        $tpl = DcsPrintTemplateHelper::get('office_drf');
        $identity = DcsPrintTemplateHelper::identityVars($tpl);
        if (($identity['logoSrc'] ?? '') !== '') {
            $logoSrc = $identity['logoSrc'];
        }
        $blocks = DcsPrintTemplateHelper::layoutBlocks($tpl);

        $renderSingleDrf = function (object $drf, bool $embed = false) use ($blocks, $tpl, $identity, $logoSrc, $sourceOffices, $distributeOffices, $viewerMode, $allowPrint): string {
            if ($blocks === []) {
                return view('pages.dcs.office.drf-print', [
                    'drf' => $drf,
                    'logoSrc' => $logoSrc,
                    'sourceOffices' => $sourceOffices,
                    'viewerMode' => $viewerMode,
                    'allowPrint' => $allowPrint,
                    'embed' => $embed,
                    'halfSheet' => true,
                    'hideToolbar' => $embed,
                    'printFormCode' => $identity['letterNumber'] !== '' ? $identity['letterNumber'] : 'CSPC-F-DCC-06',
                    'printFormTitle' => $identity['formTitle'] !== '' ? $identity['formTitle'] : 'Document Request Form',
                    'printRepublic' => $identity['republic'],
                    'printInstitution' => $identity['institutionName'],
                    'printAddress' => $identity['institutionAddress'],
                    'printFooterLeft' => $identity['footerLeft'] !== '' ? $identity['footerLeft'] : 'Effectivity Date:',
                    'printFooterCenter' => $identity['footerCenter'] !== '' ? $identity['footerCenter'] : 'Rev.',
                    'printFooterEffectivity' => $identity['footerEffectivity'] !== '' ? $identity['footerEffectivity'] : 'January 2018',
                    'printFooterRev' => $identity['footerRev'] !== '' ? $identity['footerRev'] : '0',
                ])->render();
            }

            return view('pages.dcs.reports.print-layout-renderer', [
                'tpl' => $tpl,
                'values' => DcsPrintTemplateHelper::drfLayoutValues($drf, $distributeOffices, $sourceOffices),
                'distributeOffices' => $distributeOffices,
                'logoSrcOverride' => $logoSrc,
                'preview' => true,
                'halfSheet' => true,
                'hideToolbar' => $embed,
                'embed' => $embed,
                'viewerMode' => $viewerMode,
                'allowPrint' => false,
                'printLockMessage' => 'Preview only — this is not a printable copy yet.',
            ])->render();
        };

        $previewKind = strtolower(trim((string) $request->input('docTypeKind', '')));
        $previewSubTypeId = (int) $request->input('subTypeId', 0);
        $isBatch = $previewKind === 'internal'
            && self::isOfficeDrfSyllabiLike($previewSubTypeId > 0 ? $previewSubTypeId : null)
            && strtolower(trim((string) $request->input('syllabiMode', 'single'))) === 'batch';
        $batchItems = is_array($request->input('batchItems')) ? array_values($request->input('batchItems')) : [];
        if ($isBatch && $batchItems !== []) {
            $batchItemsValues = [];
            $previews = [];
            $sharedPreviewDesc = trim((string) $request->input('descriptionReason', ''));
            foreach ($batchItems as $bItem) {
                if (! is_array($bItem)) {
                    continue;
                }
                $itemTitle = trim((string) ($bItem['drfTitle'] ?? ''));
                $itemDesc = trim((string) ($bItem['descriptionReason'] ?? ''));
                $itemDrf = (object) [
                    'id' => 0,
                    'doc_title' => $itemTitle,
                    'drf_date' => $request->input('drfDate') ?: null,
                    'previous_document_no' => trim((string) $request->input('documentNo', '')),
                    'originator_name' => RegisterPersistHelper::joinedOriginatorNames($bItem['originatorName'] ?? ''),
                    'doc_type_kind' => $request->input('docTypeKind'),
                    'description_reason' => $itemDesc !== '' ? $itemDesc : $sharedPreviewDesc,
                    'prepared_by_name' => trim((string) $request->input('preparedByName', '')),
                    'prepared_by_designation' => trim((string) $request->input('preparedByDesignation', '')),
                    'reviewed_by_name' => trim((string) $request->input('reviewedByName', '')),
                    'reviewed_by_designation' => trim((string) $request->input('reviewedByDesignation', '')),
                    'approved_by_name' => trim((string) $request->input('approvedByName', '')),
                    'approved_by_designation' => trim((string) $request->input('approvedByDesignation', '')),
                    'preview_distribute_offices' => $distributeOffices,
                ];
                if ($blocks !== []) {
                    $batchItemsValues[] = DcsPrintTemplateHelper::drfLayoutValues($itemDrf, $distributeOffices, $sourceOffices);
                } else {
                    $previews[] = [
                        'title' => $itemTitle,
                        'html' => $renderSingleDrf($itemDrf, true),
                    ];
                }
            }
            if ($batchItemsValues !== []) {
                return response()->view('pages.dcs.reports.print-layout-renderer', [
                    'tpl' => $tpl,
                    'values' => $batchItemsValues[0],
                    'batchItemsValues' => $batchItemsValues,
                    'distributeOffices' => $distributeOffices,
                    'logoSrcOverride' => $logoSrc,
                    'preview' => true,
                    'halfSheet' => true,
                    'hideToolbar' => false,
                    'embed' => false,
                    'viewerMode' => false,
                    'allowPrint' => false,
                    'printLockMessage' => 'Preview only — this is not a printable copy yet.',
                ]);
            }
            if ($previews !== []) {
                return response()->view('pages.dcs.office.drf-batch-preview', [
                    'previews' => $previews,
                ]);
            }
        }

        $drf = (object) [
            'id' => 0,
            'doc_title' => trim((string) $request->input('drfTitle', '')),
            'drf_date' => $request->input('drfDate') ?: null,
            'originator_name' => RegisterPersistHelper::joinedOriginatorNames($request->input('originatorName')),
            'doc_type_kind' => $request->input('docTypeKind'),
            'description_reason' => trim((string) $request->input('descriptionReason', '')),
            'prepared_by_name' => trim((string) $request->input('preparedByName', '')),
            'prepared_by_designation' => trim((string) $request->input('preparedByDesignation', '')),
            'reviewed_by_name' => trim((string) $request->input('reviewedByName', '')),
            'reviewed_by_designation' => trim((string) $request->input('reviewedByDesignation', '')),
            'approved_by_name' => trim((string) $request->input('approvedByName', '')),
            'approved_by_designation' => trim((string) $request->input('approvedByDesignation', '')),
            'preview_distribute_offices' => $distributeOffices,
        ];

        return response($renderSingleDrf($drf, false));
    }

    /**
     * Builds the print/preview data for an office DCN without saving.
     */
    public static function previewDcn(Request $request)
    {
        self::assertCanAccessIntake();
        $names = (array) $request->input('reviewedByName', []);
        $dates = (array) $request->input('reviewedByOn', []);
        $reviewers = [];
        $count = max(count($names), count($dates));
        for ($i = 0; $i < $count; $i++) {
            $name = trim((string) ($names[$i] ?? ''));
            $date = trim((string) ($dates[$i] ?? ''));
            if ($name === '' && $date === '') {
                continue;
            }
            $reviewers[] = [
                'name' => $name,
                'date' => $date !== '' ? $date : null,
                'label' => self::formatReviewedByLabel($name, $date) ?? '',
            ];
        }
        $officeId = (int) $request->input('departmentOfficeId', 0);
        $office = $officeId > 0 ? (self::officesForPreview([$officeId])[0] ?? null) : null;
        $storedNo = trim((string) $request->input('documentNo', ''));
        if ($storedNo === '') {
            $storedNo = trim((string) $request->input('finderDocumentNo', ''));
        }
        $approvals = self::approvalsPayloadFromRequest([
            'approvalPosition' => $request->input('approvalPosition', []),
            'approvalName' => $request->input('approvalName', []),
        ]);
        $dcn = (object) [
            'id' => 0,
            'document_no' => $storedNo,
            'document_title' => trim((string) $request->input('documentTitle', '')),
            'change_from' => trim((string) $request->input('changeFrom', '')),
            'change_to' => trim((string) $request->input('changeTo', '')),
            'brief_purpose' => trim((string) $request->input('dcnJustification', '')),
            'originator_name' => RegisterPersistHelper::joinedOriginatorNames($request->input('originatorName')),
            'department_on' => $request->input('departmentDate') ?: null,
            'dcn_no' => '',
            'preview_reviewers' => $reviewers,
            'preview_approvals' => $approvals,
            'preview_department_code' => $office['code'] ?? '',
            'preview_department' => $office['name'] ?? '',
        ];
        $logoSrc = self::printLogoSrc();
        $revisions = collect();
        $sourceOffices = collect();
        $viewerMode = false;
        $allowPrint = false;

        // Official CSPC-F-DCC-01 blade + live canvas overrides (same as Form Templates preview).
        $tpl = DcsPrintTemplateHelper::get('office_dcn');
        $identity = DcsPrintTemplateHelper::identityVars($tpl);
        if (($identity['logoSrc'] ?? '') !== '') {
            $logoSrc = $identity['logoSrc'];
        }
        $layoutOverrides = DcsPrintTemplateHelper::dcnLiveLayoutOverrides();

        return response()->view('pages.dcs.office.dcn-print', [
            'dcn' => $dcn,
            'logoSrc' => $logoSrc,
            'revisions' => $revisions,
            'sourceOffices' => $sourceOffices,
            'viewerMode' => $viewerMode,
            'allowPrint' => $allowPrint,
            'printLockMessage' => 'Preview only — this is not a printable copy yet.',
            'printFormCode' => $identity['letterNumber'] !== '' ? $identity['letterNumber'] : 'CSPC-F-DCC-01',
            'printFormTitle' => $identity['formTitle'] !== '' ? $identity['formTitle'] : 'Document Change Notice',
            'printRepublic' => $identity['republic'],
            'printInstitution' => $identity['institutionName'],
            'printAddress' => $identity['institutionAddress'],
            'printFooterLeft' => $identity['footerLeft'] !== '' ? $identity['footerLeft'] : 'Effectivity Date:',
            'printFooterCenter' => $identity['footerCenter'] !== '' ? $identity['footerCenter'] : 'Rev.',
            'printFooterEffectivity' => $identity['footerEffectivity'] !== '' ? $identity['footerEffectivity'] : 'January 2018',
            'printFooterRev' => $identity['footerRev'] !== '' ? $identity['footerRev'] : '1',
            'layoutOverrides' => $layoutOverrides,
        ]);
    }

    /**
     * Helper used for offices for preview.
     * @return list<array{office_id: int, code: string, name: string}>
     */
    private static function officesForPreview(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids)));
        if ($ids === []) {
            return [];
        }
        $officeTable = self::hasTableCached('sys_office') ? 'sys_office' : 'office';
        $byId = DB::table($officeTable)->whereIn('id', $ids)->get(['id', 'office_code', 'office_name'])->keyBy('id');
        $offices = [];
        foreach ($ids as $officeId) {
            $row = $byId[$officeId] ?? null;
            if (! $row) {
                continue;
            }
            $offices[] = [
                'office_id' => $officeId,
                'code' => trim((string) ($row->office_code ?? '')),
                'name' => trim((string) ($row->office_name ?? '')),
            ];
        }

        return $offices;
    }

    /**
     * Helper used for print logo src.
     */
    private static function printLogoSrc(): string
    {
        $logoPath = public_path('images/logo.png');

        return file_exists($logoPath) ? ('data:image/png;base64,' . base64_encode((string) file_get_contents($logoPath))) : '';
    }

    /**
     * Creates a new office Document Change Notice from the Create DCN screen.
     *
     * DEBUG: DCN create fails / duplicate blocked → validation + findOpenDuplicateDcn.
     */
    public static function storeDcn(Request $request): RedirectResponse
    {
        return self::runWithSubmissionIdempotency('dcn', $request, function () use ($request): RedirectResponse {
            return self::storeDcnInternal($request);
        });
    }

    private static function storeDcnInternal(Request $request): RedirectResponse
    {
        self::assertCanAccessIntake();
        if (\App\Services\DcsGovernanceService::isIntakeFrozen() && RegisterQueryHelper::isLimitedDcsUser()) {
            return back()->withInput()->with('error', \App\Services\DcsGovernanceService::intakeFreezeMessage());
        }
        if (\App\Services\DcsWorkingHoursService::isEnabled()) {
            $notice = \App\Services\DcsWorkingHoursService::intakeNoticeMessage();
            if ($notice !== null) {
                session()->flash('info', $notice);
            }
        }
        RegisterPersistHelper::blankStringsToNull($request);
        self::mergeJoinedOriginator($request);

        $rateCheck = \App\Services\RateLimiterService::check('dcs_create');
        if (!$rateCheck['allowed']) {
            return back()->withInput()->with('error', $rateCheck['message']);
        }

        $data = $request->validate([
            'finderDocumentNo' => 'nullable|string|max:150',
            'finderMasterlistId' => 'nullable|integer|min:0',
            'finderCurrentTitle' => 'required|string|max:1000',
            'finderOriginator' => 'nullable|string|max:1000',
            'documentNoMode' => 'nullable|in:keep,new',
            'newDocumentNo' => 'nullable|string|max:150',
            'documentNo' => 'nullable|string|max:150',
            'documentTitle' => 'required|string|max:1000',
            'changeFrom' => 'required|string|max:5000',
            'changeTo' => 'required|string|max:5000',
            'dcnJustification' => 'required|string|max:5000',
            'nonOriginRevisionReason' => 'nullable|string|max:2000',
            'originatorName' => 'required|string|max:1000',
            'departmentDate' => 'required|date',
            'reviewedByName' => 'required|array|min:1|max:9',
            'reviewedByName.*' => 'required|string|max:255',
            'approvalPosition' => 'nullable|array|max:9',
            'approvalPosition.*' => 'nullable|string|max:255',
            'approvalName' => 'nullable|array|max:9',
            'approvalName.*' => 'nullable|string|max:255',
            'alsoCreateDrf' => 'nullable|boolean',
            'confirmDataCorrect' => 'accepted',
        ], [
            'reviewedByName.*.required' => 'Each reviewer needs a name. Remove a reviewer you are not using.',
        ]);

        self::assertApprovalRowsComplete($request);

        $resolved = self::resolveOfficeDcnDocument($request);
        $docNo = $resolved['document_no'];
        $docTitle = $resolved['document_title'];
        $previousDocNo = $resolved['previous_document_no'];
        $sourceMasterlistId = (int) ($resolved['masterlist_id'] ?? 0);
        $openRecurDrf = self::findOpenDuplicateRecurringDrf(
            $previousDocNo,
            trim((string) $request->input('finderCurrentTitle', ''))
        );
        if ($openRecurDrf) {
            throw ValidationException::withMessages([
                'finderDocumentNo' => self::duplicateRecurringDrfMessage($openRecurDrf)
                    .' Wait until it is registered before submitting a DCN.',
            ]);
        }
        $reviewers = self::reviewersPayloadFromRequest($data);
        $approvals = self::approvalsPayloadFromRequest($data);

        $userId = (int) auth()->id();
        $now = now();

        $expectsDrf = $request->boolean('alsoCreateDrf');
        self::ensureNonOriginApprovalColumns();
        $currentOfficeIdForCheck = RegisterQueryHelper::currentOfficeId();
        $origSourceOffices = self::originalSourceOfficesForMasterlist($sourceMasterlistId);
        $isNonOriginating = $origSourceOffices['ids'] !== []
            && $currentOfficeIdForCheck
            && ! in_array((int) $currentOfficeIdForCheck, $origSourceOffices['ids'], true);
        $originalOfficeNames = $origSourceOffices['names'] !== []
            ? mb_substr(implode(', ', $origSourceOffices['names']), 0, 500)
            : null;

        $id = DB::transaction(function () use ($request, $data, $docNo, $docTitle, $previousDocNo, $sourceMasterlistId, $isNonOriginating, $originalOfficeNames, $reviewers, $approvals, $userId, $now, $expectsDrf) {
            self::acquireIntakeXactLocks('dcn', [
                self::dcnLockKey($sourceMasterlistId, $previousDocNo, $docTitle),
            ]);
            self::assertNoOpenDuplicateDcn(
                $previousDocNo,
                trim((string) $request->input('finderCurrentTitle', '')),
                $docTitle,
                [
                    trim((string) $request->input('finderOriginator', '')),
                    trim((string) ($data['originatorName'] ?? '')),
                ],
                null,
                $sourceMasterlistId > 0 ? $sourceMasterlistId : null
            );
            $row = [
                'dcn_no' => null,
                'dcn_date' => now('Asia/Manila')->toDateString(),
                'created_by' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
                'brief_purpose' => $data['dcnJustification'],
                'document_no' => $docNo !== '' ? $docNo : null,
                'document_title' => $docTitle !== '' ? $docTitle : null,
                'change_from' => trim((string) ($data['changeFrom'] ?? '')) ?: null,
                'change_to' => trim((string) ($data['changeTo'] ?? '')) ?: null,
                'department_on' => $data['departmentDate'] ?? null,
            ];
            if (self::hasColumnCached('dcs_office_intake_dcn', 'previous_document_no')) {
                $row['previous_document_no'] = $previousDocNo !== '' ? $previousDocNo : null;
            }
            if (self::hasColumnCached('dcs_office_intake_dcn', 'expects_drf')) {
                $row['expects_drf'] = $expectsDrf;
            }
            if (self::hasColumnCached('dcs_office_intake_dcn', 'originator_name')) {
                $row['originator_name'] = RegisterPersistHelper::joinedOriginatorNames($data['originatorName'] ?? null) ?: null;
            }
            if ($sourceMasterlistId > 0 && self::hasColumnCached('dcs_office_intake_dcn', 'source_masterlist_id')) {
                $row['source_masterlist_id'] = $sourceMasterlistId;
            }
            if ($isNonOriginating && ! \App\Services\DcsGovernanceService::isNonOriginDcnAllowed()) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'document_no' => 'Non-originating office DCN revisions are currently disabled by Admin Console policy.',
                ]);
            }
            $nonOriginRevisionReason = trim((string) ($data['nonOriginRevisionReason'] ?? ''));
            if ($isNonOriginating && mb_strlen($nonOriginRevisionReason) < 5) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'nonOriginRevisionReason' => 'Please provide a brief reason (at least 5 characters) explaining why your office is revising a document originated by another office.',
                ]);
            }
            if ($isNonOriginating && self::hasColumnCached('dcs_office_intake_dcn', 'non_origin_approval_status')) {
                $row['non_origin_approval_status'] = \App\Services\DcsGovernanceService::isNonOriginApprovalRequired()
                    ? 'pending'
                    : 'approved';
            }
            if ($originalOfficeNames !== null && self::hasColumnCached('dcs_office_intake_dcn', 'original_office_names')
            && self::hasColumnCached('dcs_office_intake_dcn', 'non_origin_revision_reason')) {
                $row['original_office_names'] = $originalOfficeNames;
            }
            if ($isNonOriginating && $nonOriginRevisionReason !== '' && self::hasColumnCached('dcs_office_intake_dcn', 'non_origin_revision_reason')) {
                $row['non_origin_revision_reason'] = $nonOriginRevisionReason;
            }

            if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
                \App\Services\DcsWorkingHoursService::ensureVisibilityColumns();
                if (self::hasColumnCached('dcs_office_intake_dcn', 'visible_to_rfiu_at')) {
                    $row['visible_to_rfiu_at'] = \App\Services\DcsWorkingHoursService::nextWorkingOpenAt();
                }
            }
            $dcnId = DB::table('dcs_office_intake_dcn')->insertGetId($row);
            self::syncIntakeOriginators('dcs_office_dcn_originators', 'office_intake_dcn_id', $dcnId, $data['originatorName'] ?? null);

            self::syncDcnReviewers($dcnId, $reviewers);
            self::syncDcnApprovals($dcnId, $approvals);

            $currentOfficeId = RegisterQueryHelper::currentOfficeId();
            if ($currentOfficeId) {
                DB::table('dcs_office_dcn_offices')->insert([
                    'office_intake_dcn_id' => $dcnId,
                    'office_id' => $currentOfficeId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            return $dcnId;
        });

        RegisterPersistHelper::logAdminChange(
            'Created office DCN'
            . ($docNo !== '' || $docTitle !== '' ? ' — ' . trim(($docNo !== '' ? $docNo . ($docTitle !== '' ? ': ' : '') : '') . $docTitle) : '')
        );
        self::bumpOfficeInventoryCache();

        \App\Services\DcsAuditService::log(
            'office.dcn.create',
            'review_intake',
            null,
            null,
            ['dcn_id' => $id, 'doc_no' => $docNo, 'title' => $docTitle]
        );

        self::saveIntakeReviewLink('dcn', $id, $request->input('reviewDocumentLink'));
        // A DCN that will include a DRF waits until that DRF is saved, then sends one combined notice.
        if (! $request->boolean('alsoCreateDrf')) {
            \App\Services\DcsWorkingHoursService::dispatchOrDeferRfiuNotification(
                'notifyOfficeDcnSubmitted',
                [
                    RegisterQueryHelper::rfioNotificationOfficeCode(),
                    RegisterQueryHelper::currentUserDisplayName(),
                    '',
                    $docNo,
                    $id,
                ]
            );
        }

        if ($request->boolean('alsoCreateDrf')) {
            return redirect()
                ->route('dcs.office.drf.create', ['from_dcn' => $id])
                ->with('success', 'Document Change Notice saved. Continue with a Document Request Form for this change.')
                ->with('locked', true);
        }

        return redirect()
            ->route('dcs.office.dcn.index')
            ->with('success', 'Document Change Notice saved. This document cannot be edited.')
            ->with('locked', true);
    }

    /**
     * Saves changes to an office DRF while editing is still allowed.
     *
     * DEBUG: cannot save edits → canOfficeEditIntake / isIntakeRegistered.
     */
    public static function updateDrf(Request $request, int $id): RedirectResponse
    {
        self::assertCanAccessIntake();
        if (\App\Services\DcsGovernanceService::isIntakeFrozen() && RegisterQueryHelper::isLimitedDcsUser()) {
            return back()->withInput()->with('error', \App\Services\DcsGovernanceService::intakeFreezeMessage());
        }
        if (\App\Services\DcsWorkingHoursService::isEnabled()) {
            $notice = \App\Services\DcsWorkingHoursService::intakeNoticeMessage();
            if ($notice !== null) {
                session()->flash('info', $notice);
            }
        }
        RegisterPersistHelper::blankStringsToNull($request);
        self::mergeJoinedOriginator($request);
        abort_unless(self::canOfficeEditIntake('drf', $id), 403, self::IMMUTABLE_MESSAGE);

        $rateCheck = \App\Services\RateLimiterService::check('dcs_create');
        if (! $rateCheck['allowed']) {
            return back()->withInput()->with('error', $rateCheck['message']);
        }

        self::mergeDistributeOfficeBackup($request);

        $data = $request->validate([
            'drfDate' => 'required|date',
            'drfTitle' => 'required|string|max:1000',
            'originatorName' => 'required|string|max:1000',
            'docTypeKind' => 'nullable|in:internal,external,forms,logbooks',
            'docTypeId' => 'nullable|integer',
            'subTypeId' => 'nullable|integer',
            'courseType' => 'nullable|string|max:100',
            'collegeId' => 'nullable|integer',
            'collegeIds' => 'nullable|array',
            'collegeIds.*' => 'integer',
            'programId' => 'nullable|integer',
            'programIds' => 'nullable|array',
            'programIds.*' => 'integer',
            'courseId' => 'nullable|integer',
            'courseIds' => 'nullable|array',
            'courseIds.*' => 'integer',
            'syllabiMode' => 'nullable|in:single,batch',
            'semesterId' => 'nullable|integer',
            'schoolYearId' => 'nullable|integer',
            'descriptionReason' => 'required|string|max:5000',
            'distributeToOffice' => 'required|array|min:1',
            'distributeToOffice.*' => 'integer',
            'preparedByName' => 'required|string|max:255',
            'preparedByDesignation' => 'required|string|max:255',
            'reviewedByName' => 'required|string|max:255',
            'reviewedByDesignation' => 'required|string|max:255',
            'approvedByName' => 'required|string|max:255',
            'approvedByDesignation' => 'required|string|max:255',
            'confirmDataCorrect' => 'accepted',
        ], [
            'distributeToOffice.required' => 'Please select at least one office in Distribute Document To.',
            'distributeToOffice.min' => 'Please select at least one office in Distribute Document To.',
        ]);

        $postedKind = strtolower(trim((string) ($data['docTypeKind'] ?? '')));
        $data = self::resolveOfficeDrfTypeSelection($data);
        if ($postedKind === 'external') {
            $data['docTypeId'] = null;
            $data['subTypeId'] = null;
        }

        $catalog = self::resolveIntakeCatalogSelection(
            isset($data['docTypeId']) ? (int) $data['docTypeId'] : null,
            isset($data['subTypeId']) ? (int) $data['subTypeId'] : null
        );
        if (in_array($postedKind, ['forms', 'logbooks'], true)) {
            $data['docTypeKind'] = $postedKind;
        } elseif ($catalog['doc_type_id'] || $catalog['sub_type_id']) {
            $data['docTypeKind'] = $catalog['doc_type_kind'];
        } else {
            $data['docTypeKind'] = in_array($postedKind, ['internal', 'external'], true)
                ? $postedKind
                : 'internal';
        }
        $syllabiCtx = self::resolveOfficeDrfSyllabiContext(
            $data,
            ! empty($catalog['sub_type_id']) ? (int) $catalog['sub_type_id'] : null,
            $id
        );

        self::assertNoOpenDuplicateDrf(
            (string) ($data['drfTitle'] ?? ''),
            (string) ($data['originatorName'] ?? ''),
            $id
        );
        $existingDrf = self::findOfficeDrf($id);
        $beforeTrailSnapshot = self::snapshotDrfForTrail($id, $existingDrf);
        $existingPreviousNo = trim((string) ($existingDrf->previous_document_no ?? ''));
        if ($existingPreviousNo !== '' && self::findSourceDcnIdForOfficeDrf($id) === null && empty($syllabiCtx['is_syllabi'])) {
            self::assertNoOpenDuplicateRecurringDrf(
                $existingPreviousNo,
                trim((string) ($existingDrf->previous_document_title ?? $existingDrf->doc_title ?? '')),
                $id
            );
        }

        $now = now();
        DB::transaction(function () use ($data, $catalog, $id, $now, $syllabiCtx) {
            $row = [
                'drf_date' => $data['drfDate'] ?? null,
                'doc_title' => $data['drfTitle'],
                'updated_at' => $now,
            ];
            if (self::hasColumnCached('dcs_office_intake_drf', 'originator_name')) {
                $row['originator_name'] = RegisterPersistHelper::joinedOriginatorNames($data['originatorName'] ?? null) ?: null;
            }
            if (self::hasColumnCached('dcs_office_intake_drf', 'doc_type_kind')) {
                $row['doc_type_kind'] = $data['docTypeKind'] ?? null;
            }
            if (self::hasColumnCached('dcs_office_intake_drf', 'doc_type_id')) {
                $row['doc_type_id'] = $catalog['doc_type_id'];
            }
            if (self::hasColumnCached('dcs_office_intake_drf', 'sub_type_id')) {
                $row['sub_type_id'] = $catalog['sub_type_id'];
            }
            self::applyOfficeDrfSyllabiColumns($row, $syllabiCtx);
            if (self::hasColumnCached('dcs_office_intake_drf', 'description_reason')) {
                $row['description_reason'] = trim((string) ($data['descriptionReason'] ?? '')) ?: null;
            }
            self::syncDistributeOffices($id, $data['distributeToOffice'] ?? []);
            if (self::hasColumnCached('dcs_office_intake_drf', 'prepared_by_name')) {
                $row['prepared_by_name'] = trim((string) ($data['preparedByName'] ?? '')) ?: null;
            }
            foreach ([
                'prepared_by_designation' => 'preparedByDesignation',
                'reviewed_by_name' => 'reviewedByName',
                'reviewed_by_designation' => 'reviewedByDesignation',
                'approved_by_name' => 'approvedByName',
                'approved_by_designation' => 'approvedByDesignation',
            ] as $column => $inputKey) {
                if (self::hasColumnCached('dcs_office_intake_drf', $column)) {
                    $row[$column] = trim((string) ($data[$inputKey] ?? '')) ?: null;
                }
            }
            if (self::hasColumnCached('dcs_office_intake_drf', 'edit_unlocked_at')) {
                $row['edit_unlocked_at'] = null;
                $row['edit_unlocked_by'] = null;
                $row['edit_unlock_reason'] = null;
            }
            if (self::hasColumnCached('dcs_office_intake_drf', 'rfio_received_at')) {
                $row['rfio_received_at'] = null;
                $row['rfio_received_by'] = null;
            }
            // Resubmit after correction must restart print/sign handoff on the new data.
            if (self::hasColumnCached('dcs_office_intake_drf', 'rfio_print_notified_at')) {
                $row['rfio_print_notified_at'] = null;
                $row['rfio_print_notified_by'] = null;
            }
            if (self::hasColumnCached('dcs_office_intake_drf', 'office_printed_at')) {
                $row['office_printed_at'] = null;
            }
            if (self::hasColumnCached('dcs_office_intake_drf', 'office_printed_by')) {
                $row['office_printed_by'] = null;
            }

            $affected = DB::table('dcs_office_intake_drf')
                ->where('id', $id)
                ->update($row);
            abort_if($affected < 1, 404, 'Document Request Form not found.');
            self::saveDrfBatchCourseIds($id, ! empty($syllabiCtx['is_syllabi']) ? (array) ($syllabiCtx['course_ids'] ?? []) : []);
            if (empty($syllabiCtx['is_syllabi'])) {
                self::saveDrfBatchItems($id, []);
            }
            self::syncIntakeOriginators('dcs_office_drf_originators', 'office_intake_drf_id', $id, $data['originatorName'] ?? null);
        });

        DcsNotificationService::dismissOfficeIntakeNotifications('drf', $id);

        $drfDiff = self::summarizeIntakeDiff('drf', $existingDrf, [
            'doc_title' => $data['drfTitle'] ?? '',
            'originator_name' => $data['originatorName'] ?? '',
            'drf_date' => $data['drfDate'] ?? '',
            'doc_type_kind' => $data['docTypeKind'] ?? '',
            'description_reason' => $data['descriptionReason'] ?? '',
            'prepared_by_name' => $data['preparedByName'] ?? '',
            'reviewed_by_name' => $data['reviewedByName'] ?? '',
            'approved_by_name' => $data['approvedByName'] ?? '',
        ]);
        RegisterPersistHelper::logAdminChange(
            'Updated office DRF — ' . ((string) ($data['drfTitle'] ?? '') !== '' ? (string) $data['drfTitle'] : 'Untitled DRF')
            . ($drfDiff !== '' ? ' — Changes: ' . $drfDiff : '')
        );
        self::saveIntakeReviewLink('drf', $id, $request->input('reviewDocumentLink'));
        $afterTrailSnapshot = self::snapshotDrfForTrail($id, self::findOfficeDrf($id));
        $trailChanges = self::diffIntakeSnapshots($beforeTrailSnapshot, $afterTrailSnapshot);
        self::recordIntakeTrail('drf', $id, 'correction_applied', null, $trailChanges);
        self::bumpOfficeInventoryCache();
        \App\Services\DcsAuditService::log(
            'office.drf.update',
            'review_intake',
            null,
            null,
            ['drf_id' => $id, 'title' => (string) ($data['drfTitle'] ?? '')]
        );

        // Always notify Document Controllers / RFIU review queue.
        // Limited RFOIU staff also use office intake — do not skip when submitter office is RFIU/RFOIU.
        DcsNotificationService::notifyOfficeIntakeResubmitted(
            RegisterQueryHelper::rfioNotificationOfficeCode(),
            RegisterQueryHelper::currentUserDisplayName(),
            'drf',
            $id,
            (string) ($data['drfTitle'] ?? '')
        );

        $linkedDcnId = self::findSourceDcnIdForOfficeDrf($id);
        if ($linkedDcnId && self::canOfficeEditIntake('dcn', $linkedDcnId)) {
            return redirect()
                ->route('dcs.office.dcn.edit', $linkedDcnId)
                ->with('success', 'Document Request Form updated. Please also review and resubmit the linked Document Change Notice.');
        }

        return redirect()
            ->route('dcs.office.drf.index')
            ->with('success', 'Document Request Form updated and resubmitted to RFIU. This document is locked again.')
            ->with('locked', true);
    }

    /**
     * Saves changes to an office DCN while editing is still allowed.
     *
     * DEBUG: cannot save DCN edits → canOfficeEditIntake / lock state.
     */
    public static function updateDcn(Request $request, int $id): RedirectResponse
    {
        self::assertCanAccessIntake();
        if (\App\Services\DcsGovernanceService::isIntakeFrozen() && RegisterQueryHelper::isLimitedDcsUser()) {
            return back()->withInput()->with('error', \App\Services\DcsGovernanceService::intakeFreezeMessage());
        }
        if (\App\Services\DcsWorkingHoursService::isEnabled()) {
            $notice = \App\Services\DcsWorkingHoursService::intakeNoticeMessage();
            if ($notice !== null) {
                session()->flash('info', $notice);
            }
        }
        RegisterPersistHelper::blankStringsToNull($request);
        self::mergeJoinedOriginator($request);
        abort_unless(self::canOfficeEditIntake('dcn', $id), 403, self::IMMUTABLE_MESSAGE);

        $rateCheck = \App\Services\RateLimiterService::check('dcs_create');
        if (! $rateCheck['allowed']) {
            return back()->withInput()->with('error', $rateCheck['message']);
        }

        $existing = self::findOfficeDcn($id);
        abort_unless($existing, 404, 'Document Change Notice not found.');

        $data = $request->validate([
            'finderDocumentNo' => 'nullable|string|max:150',
            'finderCurrentTitle' => 'nullable|string|max:1000',
            'finderOriginator' => 'nullable|string|max:1000',
            'documentNoMode' => 'nullable|in:keep,new',
            'newDocumentNo' => 'nullable|string|max:150',
            'documentNo' => 'nullable|string|max:150',
            'documentTitle' => 'required|string|max:1000',
            'changeFrom' => 'required|string|max:5000',
            'changeTo' => 'required|string|max:5000',
            'dcnJustification' => 'required|string|max:5000',
            'nonOriginRevisionReason' => 'nullable|string|max:2000',
            'originatorName' => 'required|string|max:1000',
            'departmentDate' => 'required|date',
            'reviewedByName' => 'required|array|min:1|max:9',
            'reviewedByName.*' => 'required|string|max:255',
            'approvalPosition' => 'nullable|array|max:9',
            'approvalPosition.*' => 'nullable|string|max:255',
            'approvalName' => 'nullable|array|max:9',
            'approvalName.*' => 'nullable|string|max:255',
            'confirmDataCorrect' => 'accepted',
        ], [
            'reviewedByName.*.required' => 'Each reviewer needs a name. Remove a reviewer you are not using.',
        ]);

        self::assertApprovalRowsComplete($request);

        $sourceMasterlistId = (int) ($existing->source_masterlist_id ?? 0);
        if (trim((string) ($data['finderDocumentNo'] ?? '')) !== '' || (int) $request->input('finderMasterlistId', 0) > 0) {
            $resolved = self::resolveOfficeDcnDocument($request);
            $docNo = $resolved['document_no'];
            $docTitle = $resolved['document_title'];
            $previousDocNo = $resolved['previous_document_no'];
            $sourceMasterlistId = (int) ($resolved['masterlist_id'] ?? 0) ?: $sourceMasterlistId;
        } else {
            $previousDocNo = trim((string) ($existing->previous_document_no ?? ''))
                ?: trim((string) ($existing->document_no ?? ''));
            $docNo = trim((string) ($data['documentNo'] ?? ''))
                ?: trim((string) ($existing->document_no ?? ''));
            $docTitle = trim((string) ($data['documentTitle'] ?? ''));
        }
        self::assertNoOpenDuplicateDcn(
            $previousDocNo,
            trim((string) $request->input('finderCurrentTitle', '')),
            $docTitle,
            [
                trim((string) $request->input('finderOriginator', '')),
                trim((string) ($data['originatorName'] ?? '')),
            ],
            $id,
            $sourceMasterlistId > 0 ? $sourceMasterlistId : null
        );
        $reviewers = self::reviewersPayloadFromRequest($data);
        $approvals = self::approvalsPayloadFromRequest($data);
        $beforeDcnSnapshot = self::snapshotDcnForTrail($id, $existing);
        $now = now();

        DB::transaction(function () use ($data, $existing, $id, $docNo, $docTitle, $previousDocNo, $sourceMasterlistId, $reviewers, $approvals, $now) {
            $row = [
                'updated_at' => $now,
            ];
            if ($sourceMasterlistId > 0 && self::hasColumnCached('dcs_office_intake_dcn', 'source_masterlist_id')) {
                $row['source_masterlist_id'] = $sourceMasterlistId;
            }
            if (self::hasColumnCached('dcs_office_intake_dcn', 'brief_purpose')) {
                $row['brief_purpose'] = $data['dcnJustification'];
            }
            if (self::hasColumnCached('dcs_office_intake_dcn', 'document_no')) {
                $row['document_no'] = $docNo !== '' ? $docNo : null;
                $row['document_title'] = $docTitle !== '' ? $docTitle : null;
                $row['change_from'] = trim((string) ($data['changeFrom'] ?? '')) ?: null;
                $row['change_to'] = trim((string) ($data['changeTo'] ?? '')) ?: null;
                if (self::hasColumnCached('dcs_office_intake_dcn', 'originator_name')) {
                    $row['originator_name'] = RegisterPersistHelper::joinedOriginatorNames($data['originatorName'] ?? null) ?: null;
                }
                $row['department_on'] = $data['departmentDate'] ?? null;
            }
            if (self::hasColumnCached('dcs_office_intake_dcn', 'previous_document_no')) {
                $row['previous_document_no'] = $previousDocNo !== '' ? $previousDocNo : null;
            }
            if (self::hasColumnCached('dcs_office_intake_dcn', 'edit_unlocked_at')) {
                $row['edit_unlocked_at'] = null;
                $row['edit_unlocked_by'] = null;
                $row['edit_unlock_reason'] = null;
            }
            if (self::hasColumnCached('dcs_office_intake_dcn', 'rfio_received_at')) {
                $row['rfio_received_at'] = null;
                $row['rfio_received_by'] = null;
            }
            // Resubmit after correction must restart print/sign handoff on the new data.
            if (self::hasColumnCached('dcs_office_intake_dcn', 'rfio_print_notified_at')) {
                $row['rfio_print_notified_at'] = null;
                $row['rfio_print_notified_by'] = null;
            }
            if (self::hasColumnCached('dcs_office_intake_dcn', 'office_printed_at')) {
                $row['office_printed_at'] = null;
            }
            if (self::hasColumnCached('dcs_office_intake_dcn', 'office_printed_by')) {
                $row['office_printed_by'] = null;
            }
            $editedNonOriginReason = trim((string) ($data['nonOriginRevisionReason'] ?? ''));
            $existingNonOriginSt = strtolower(trim((string) ($existing->non_origin_approval_status ?? '')));
            if (in_array($existingNonOriginSt, ['pending', 'rejected'], true) && self::hasColumnCached('dcs_office_intake_dcn', 'non_origin_revision_reason')) {
                if ($editedNonOriginReason !== '') {
                    $row['non_origin_revision_reason'] = $editedNonOriginReason;
                } elseif (mb_strlen(trim((string) ($existing->non_origin_revision_reason ?? ''))) < 5) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'nonOriginRevisionReason' => 'Please provide a brief reason (at least 5 characters) explaining why your office is revising a document originated by another office.',
                    ]);
                }
            }
            if (
                self::hasColumnCached('dcs_office_intake_dcn', 'non_origin_approval_status')
                && $existingNonOriginSt === 'rejected'
            ) {
                $row['non_origin_approval_status'] = \App\Services\DcsGovernanceService::isNonOriginApprovalRequired()
                    ? 'pending'
                    : 'approved';
                if (self::hasColumnCached('dcs_office_intake_dcn', 'non_origin_approved_at')) {
                    $row['non_origin_approved_at'] = null;
                }
                if (self::hasColumnCached('dcs_office_intake_dcn', 'non_origin_approved_by')) {
                    $row['non_origin_approved_by'] = null;
                }
                if (self::hasColumnCached('dcs_office_intake_dcn', 'non_origin_rejection_reason')) {
                    $row['non_origin_rejection_reason'] = null;
                }
            }

            $affected = DB::table('dcs_office_intake_dcn')
                ->where('id', $id)
                ->update($row);
            abort_if($affected < 1, 404, 'Document Change Notice not found.');
            self::syncIntakeOriginators('dcs_office_dcn_originators', 'office_intake_dcn_id', $id, $data['originatorName'] ?? null);

            self::syncDcnReviewers($id, $reviewers);
            self::syncDcnApprovals($id, $approvals);
        });

        $linkedDrfId = self::findLinkedDrfIdForOfficeDcn($id);
        $keepLinkedDrfUnlocked = false;
        if ($linkedDrfId && ! self::isIntakeRegistered('drf', $linkedDrfId)) {
            $linkedDrf = self::findOfficeDrf($linkedDrfId);
            if ($linkedDrf) {
                if (! empty($linkedDrf->edit_unlocked_at)) {
                    $keepLinkedDrfUnlocked = true;
                } elseif (! empty($existing->edit_unlocked_at)) {
                    $unlockTs = strtotime((string) $existing->edit_unlocked_at) ?: 0;
                    $drfUpdatedTs = strtotime((string) ($linkedDrf->updated_at ?? '')) ?: 0;
                    if ($unlockTs > 0 && $drfUpdatedTs <= $unlockTs && self::hasColumnCached('dcs_office_intake_drf', 'edit_unlocked_at')) {
                        DB::table('dcs_office_intake_drf')->where('id', $linkedDrfId)->update([
                            'edit_unlocked_at' => $existing->edit_unlocked_at,
                            'edit_unlocked_by' => $existing->edit_unlocked_by ?? null,
                            'edit_unlock_reason' => $existing->edit_unlock_reason ?? null,
                        ]);
                        $keepLinkedDrfUnlocked = true;
                    }
                }
            }
        }

        DcsNotificationService::dismissOfficeIntakeNotifications('dcn', $id);

        // Always notify Document Controllers / RFIU review queue.
        // Limited RFOIU staff also use office intake — do not skip when submitter office is RFIU/RFOIU.
        $dcnDiff = self::summarizeIntakeDiff('dcn', $existing, [
            'document_no' => $docNo,
            'document_title' => $docTitle,
            'originator_name' => $data['originatorName'] ?? '',
            'department_on' => $data['departmentDate'] ?? '',
            'brief_purpose' => $data['dcnJustification'] ?? '',
            'change_from' => $data['changeFrom'] ?? '',
            'change_to' => $data['changeTo'] ?? '',
        ]);
        RegisterPersistHelper::logAdminChange(
            'Updated office DCN'
            . ($docNo !== '' || $docTitle !== '' ? ' — ' . trim(($docNo !== '' ? $docNo . ($docTitle !== '' ? ': ' : '') : '') . $docTitle) : '')
            . ($dcnDiff !== '' ? ' — Changes: ' . $dcnDiff : '')
        );
        self::bumpOfficeInventoryCache();
        \App\Services\DcsAuditService::log(
            'office.dcn.update',
            'review_intake',
            null,
            null,
            ['dcn_id' => $id, 'doc_no' => $docNo, 'title' => $docTitle]
        );

        self::saveIntakeReviewLink('dcn', $id, $request->input('reviewDocumentLink'));
        $afterDcnSnapshot = self::snapshotDcnForTrail($id, self::findOfficeDcn($id));
        $dcnTrailChanges = self::diffIntakeSnapshots($beforeDcnSnapshot, $afterDcnSnapshot);
        self::recordIntakeTrail('dcn', $id, 'correction_applied', null, $dcnTrailChanges);
        DcsNotificationService::notifyOfficeIntakeResubmitted(
            RegisterQueryHelper::rfioNotificationOfficeCode(),
            RegisterQueryHelper::currentUserDisplayName(),
            'dcn',
            $id,
            $docTitle !== '' ? $docTitle : $docNo
        );

        if ($linkedDrfId && ($keepLinkedDrfUnlocked || self::canOfficeEditIntake('drf', $linkedDrfId))) {
            return redirect()
                ->route('dcs.office.drf.edit', $linkedDrfId)
                ->with('success', 'Document Change Notice updated. Please also review and resubmit the linked Document Request Form.');
        }

        return redirect()
            ->route('dcs.office.dcn.index')
            ->with('success', 'Document Change Notice updated and resubmitted to RFIU. This document is locked again.')
            ->with('locked', true);
    }


    /**
     * Builds or formats data for format reviewed by label.
     */
    private static function formatReviewedByLabel(?string $name, ?string $date = null): ?string
    {
        $name = trim((string) $name);

        return $name !== '' ? $name : null;
    }

    /**
     * Helper used for reviewers payload from request.
     * @param  array<string, mixed>  $data
     * @return list<array{name: string, date: string|null}>
     */
    // =====================================================================
    // SECTION: SIGNATORIES & APPROVALS — DCN reviewers / approval rows
    // =====================================================================
    
    public static function reviewersPayloadFromRequest(array $data): array
    {
        $names = $data['reviewedByName'] ?? [];
        if (! is_array($names)) {
            $names = [];
        }

        // Legacy single-field form names (reviewedByName / reviewedByName2).
        if ($names === [] && isset($data['reviewedByName']) && ! is_array($data['reviewedByName'] ?? null)) {
            $names = [
                (string) ($data['reviewedByName'] ?? ''),
                (string) ($data['reviewedByName2'] ?? ''),
            ];
        }

        $rows = [];
        foreach ($names as $rawName) {
            $name = trim((string) $rawName);
            if ($name === '') {
                continue;
            }
            $rows[] = [
                'name' => $name,
                'date' => null,
            ];
            if (count($rows) >= 9) {
                break;
            }
        }

        return $rows;
    }

    /**
     * Saves data for sync signatory template fields.
     *
     * DEBUG: save failures / wrong DB rows → step through this write path.
     * @param  array<string, mixed>  $payload
     */
    private static function syncSignatoryTemplateFields(int $templateId, array $payload): void
    {
        if ($templateId < 1 || ! self::hasTableCached('dcs_signatory_template_fields')) {
            return;
        }
        DB::table('dcs_signatory_template_fields')->where('template_id', $templateId)->delete();
        foreach (self::signatoryFieldRows($payload) as $field) {
            DB::table('dcs_signatory_template_fields')->insert([
                'template_id' => $templateId,
                'role_key' => $field['role_key'],
                'name' => $field['name'],
                'designation' => $field['designation'],
            ]);
        }
    }

    /**
     * Fills extra fields onto rows for the UI (attach signatory payloads).
     *
     * DEBUG: blank/missing fields on list/show → check this hydrator.
     * @param  iterable<int, object>  $rows
     */
    private static function attachSignatoryPayloads(iterable $rows): void
    {
        $list = collect($rows);
        if ($list->isEmpty()) {
            return;
        }
        if (! self::hasTableCached('dcs_signatory_template_fields')) {
            foreach ($list as $row) {
                if (! is_object($row)) {
                    continue;
                }
                $row->payload = self::decodeSignatoryPayload($row->payload ?? null);
            }

            return;
        }
        $ids = $list->map(fn ($row) => is_object($row) ? (int) ($row->id ?? 0) : 0)->filter()->values()->all();
        $grouped = [];
        if ($ids !== []) {
            foreach (DB::table('dcs_signatory_template_fields')->whereIn('template_id', $ids)->orderBy('id')->get() as $field) {
                $grouped[(int) $field->template_id][] = $field;
            }
        }
        foreach ($list as $row) {
            if (! is_object($row)) {
                continue;
            }
            $fields = $grouped[(int) ($row->id ?? 0)] ?? [];
            if ($fields !== []) {
                $row->payload = self::payloadFromFieldRows($fields);

                continue;
            }
            $decoded = self::decodeSignatoryPayload($row->payload ?? null);
            $row->payload = is_array($decoded) ? $decoded : [];
        }
    }

    /**
     * Helper used for signatory payload for row.
     */
    private static function signatoryPayloadForRow(object $row): ?array
    {
        $templateId = (int) ($row->id ?? 0);
        if ($templateId > 0 && self::hasTableCached('dcs_signatory_template_fields')) {
            $fields = DB::table('dcs_signatory_template_fields')->where('template_id', $templateId)->orderBy('id')->get();
            if ($fields->isNotEmpty()) {
                return self::payloadFromFieldRows($fields->all());
            }
        }

        return self::decodeSignatoryPayload($row->payload ?? null);
    }

    /**
     * Helper used for decode signatory payload.
     */
    private static function decodeSignatoryPayload(mixed $payload): ?array
    {
        if (is_array($payload)) {
            return $payload;
        }
        if (! is_string($payload) || trim($payload) === '') {
            return null;
        }
        $decoded = json_decode($payload, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Helper used for payload from field rows.
     * @param  list<object>  $fields
     * @return array<string, mixed>
     */
    private static function payloadFromFieldRows(array $fields): array
    {
        $byRole = [];
        foreach ($fields as $field) {
            $byRole[(string) ($field->role_key ?? '')] = $field;
        }
        $payload = [];
        foreach (['prepared_by', 'reviewed_by', 'approved_by'] as $role) {
            $field = $byRole[$role] ?? null;
            $payload[$role.'_name'] = trim((string) ($field->name ?? ''));
            $payload[$role.'_designation'] = trim((string) ($field->designation ?? ''));
        }
        $reviewers = [];
        $approvals = [];
        foreach ($byRole as $key => $field) {
            if (preg_match('/^reviewer_(\d+)$/', $key, $match)) {
                $reviewers[(int) $match[1]] = ['name' => trim((string) ($field->name ?? ''))];
            }
            if (preg_match('/^approval_(\d+)$/', $key, $match)) {
                $approvals[(int) $match[1]] = [
                    'position' => trim((string) ($field->designation ?? '')),
                    'name' => trim((string) ($field->name ?? '')),
                ];
            }
        }
        if ($reviewers !== []) {
            ksort($reviewers);
            $payload['reviewers'] = array_values($reviewers);
        }
        if ($approvals !== []) {
            ksort($approvals);
            $payload['approvals'] = array_values($approvals);
        }

        return $payload;
    }

    /**
     * Helper used for signatory field rows.
     * @param  array<string, mixed>  $payload
     * @return list<array{role_key: string, name: ?string, designation: ?string}>
     */
    private static function signatoryFieldRows(array $payload): array
    {
        $rows = [];
        $roles = [
            'prepared_by' => ['prepared_by_name', 'prepared_by_designation'],
            'reviewed_by' => ['reviewed_by_name', 'reviewed_by_designation'],
            'approved_by' => ['approved_by_name', 'approved_by_designation'],
        ];
        foreach ($roles as $role => [$nameKey, $designationKey]) {
            if (! array_key_exists($nameKey, $payload) && ! array_key_exists($designationKey, $payload)) {
                continue;
            }
            $name = trim((string) ($payload[$nameKey] ?? ''));
            $designation = trim((string) ($payload[$designationKey] ?? ''));
            $rows[] = [
                'role_key' => $role,
                'name' => $name !== '' ? $name : null,
                'designation' => $designation !== '' ? $designation : null,
            ];
        }
        $index = 1;
        foreach ((array) ($payload['reviewers'] ?? []) as $reviewer) {
            $name = trim((string) (is_array($reviewer) ? ($reviewer['name'] ?? '') : $reviewer));
            if ($name === '') {
                continue;
            }
            $rows[] = ['role_key' => 'reviewer_'.$index, 'name' => $name, 'designation' => null];
            $index++;
        }
        $index = 1;
        foreach ((array) ($payload['approvals'] ?? []) as $approval) {
            if (! is_array($approval)) {
                continue;
            }
            $name = trim((string) ($approval['name'] ?? ''));
            $position = trim((string) ($approval['position'] ?? ''));
            if ($name === '' && $position === '') {
                continue;
            }
            $rows[] = [
                'role_key' => 'approval_'.$index,
                'name' => $name !== '' ? $name : null,
                'designation' => $position !== '' ? $position : null,
            ];
            $index++;
        }

        return $rows;
    }

    /**
     * Active campus signatory assignment for a form + catalog type/subtype
     * (sub-type → parent whole type). For Syllabi/TOS, optional college_id scopes
     * the row (college-specific first, then college_id NULL default).
     * @return array<string, mixed>|null
     */
    private static function signatoryClusterTable(): ?string
    {
        return self::hasTableCached('sys_cluster')
            ? 'sys_cluster'
            : (self::hasTableCached('cluster') ? 'cluster' : null);
    }

    private static function signatoryOfficeTable(): ?string
    {
        return self::hasTableCached('sys_office')
            ? 'sys_office'
            : (self::hasTableCached('office') ? 'office' : null);
    }

    public static function formatClusterDisplayName(?string $name): string
    {
        $clean = trim((string) $name);
        if ($clean === '') {
            return '';
        }

        return (string) preg_replace('/\bVPRIC\b/i', 'RIC', $clean);
    }

    /**
     * Lists active clusters available for signatory scoping.
     */
    public static function signatoryClusterOptions(): \Illuminate\Support\Collection
    {
        $table = self::signatoryClusterTable();
        if (! $table) {
            return collect();
        }
        $q = DB::table($table);
        if (self::hasColumnCached($table, 'is_active')) {
            $q->where('is_active', true);
        }
        $cols = ['cluster_code', 'cluster_name'];
        if (self::hasColumnCached($table, 'cluster_head')) {
            $cols[] = 'cluster_head';
        }

        return $q->orderBy('cluster_name')->get($cols)->map(function ($row) {
            $row->cluster_name = self::formatClusterDisplayName((string) ($row->cluster_name ?? ''));
            if (property_exists($row, 'cluster_head')) {
                $row->cluster_head = self::formatClusterDisplayName((string) ($row->cluster_head ?? ''));
            }

            return $row;
        });
    }

    /**
     * Lists active offices available for signatory scoping, optionally filtered by cluster_code.
     */
    public static function signatoryOfficeOptions(?string $clusterCode = null): \Illuminate\Support\Collection
    {
        $table = self::signatoryOfficeTable();
        if (! $table) {
            return collect();
        }
        $q = DB::table($table);
        if (self::hasColumnCached($table, 'is_active')) {
            $q->where('is_active', true);
        } elseif (self::hasColumnCached($table, 'status')) {
            $q->where('status', 'active');
        }
        $hasCluster = self::hasColumnCached($table, 'cluster');
        $normCluster = self::normalizeClusterCode($clusterCode);
        if ($hasCluster && $normCluster !== null) {
            $q->whereRaw('UPPER(TRIM(cluster)) = ?', [$normCluster]);
        }
        $cols = ['id', 'office_name'];
        if (self::hasColumnCached($table, 'office_code')) {
            $cols[] = 'office_code';
        }
        if ($hasCluster) {
            $cols[] = 'cluster';
        }

        return $q->orderBy('office_name')->get($cols);
    }

    public static function normalizeClusterCode(?string $clusterCode): ?string
    {
        $v = strtoupper(trim((string) $clusterCode));

        return $v !== '' ? $v : null;
    }

    /**
     * Resolves an office's cluster_code (from sys_office or office).
     */
    public static function resolveOfficeClusterCode(?int $officeId): ?string
    {
        if (! $officeId || $officeId < 1) {
            return null;
        }
        foreach (['sys_office', 'office'] as $table) {
            if (! self::hasTableCached($table) || ! self::hasColumnCached($table, 'cluster')) {
                continue;
            }
            $val = DB::table($table)->where('id', $officeId)->value('cluster');
            $norm = self::normalizeClusterCode(is_string($val) ? $val : null);
            if ($norm !== null) {
                return $norm;
            }
        }

        return null;
    }

    /**
     * Validates cluster_code + office_id combination and returns normalized pair.
     *
     * @return array{cluster_code: ?string, office_id: ?int}
     */
    public static function validateSignatoryClusterAndOffice(?string $clusterCode, ?int $officeId): array
    {
        $normCluster = self::normalizeClusterCode($clusterCode);
        $normOffice = $officeId && $officeId > 0 ? $officeId : null;
        $clusterTable = self::signatoryClusterTable();

        if ($normCluster !== null && $clusterTable) {
            $exists = DB::table($clusterTable)
                ->whereRaw('UPPER(TRIM(cluster_code)) = ?', [$normCluster])
                ->exists();
            if (! $exists) {
                throw new \InvalidArgumentException('Select a valid cluster.');
            }
        }

        if ($normOffice !== null) {
            $officeTable = self::signatoryOfficeTable();
            if ($officeTable) {
                $officeRow = DB::table($officeTable)->where('id', $normOffice)->first();
                if (! $officeRow) {
                    throw new \InvalidArgumentException('Select a valid office.');
                }
                if (self::hasColumnCached($officeTable, 'cluster')) {
                    $officeCluster = self::normalizeClusterCode((string) ($officeRow->cluster ?? ''));
                    if ($normCluster !== null && $officeCluster !== null && $officeCluster !== $normCluster) {
                        throw new \InvalidArgumentException('The selected office does not belong to the selected cluster.');
                    }
                    if ($normCluster === null && $officeCluster !== null) {
                        $normCluster = $officeCluster;
                    }
                }
            }
        }

        return [
            'cluster_code' => $normCluster,
            'office_id' => $normOffice,
        ];
    }

    /**
     * Builds a readable scope label (e.g. "Work Instructions · Academic · Records Office").
     */
    public static function formatSignatoryScopeLabel(
        int $docTypeId,
        ?int $collegeId = null,
        ?string $clusterCode = null,
        ?int $officeId = null
    ): string {
        $parts = [];
        if ($docTypeId > 0 && self::hasTableCached('dcs_doc_types')) {
            $name = trim((string) DB::table('dcs_doc_types')->where('id', $docTypeId)->value('doc_type_name'));
            if ($name !== '') {
                $parts[] = $name;
            }
        }
        if ($parts === []) {
            $parts[] = 'this document type';
        }
        if ($collegeId && $collegeId > 0 && self::hasTableCached('dcs_colleges')) {
            $cName = trim((string) DB::table('dcs_colleges')->where('id', $collegeId)->value('college_name'));
            if ($cName !== '') {
                $parts[] = $cName;
            }
        }
        $normCluster = self::normalizeClusterCode($clusterCode);
        $clusterTable = self::signatoryClusterTable();
        if ($normCluster !== null && $clusterTable) {
            $clName = self::formatClusterDisplayName((string) DB::table($clusterTable)
                ->whereRaw('UPPER(TRIM(cluster_code)) = ?', [$normCluster])
                ->value('cluster_name'));
            $parts[] = $clName !== '' ? $clName : self::formatClusterDisplayName($normCluster);
        }
        if ($officeId && $officeId > 0) {
            $officeTable = self::signatoryOfficeTable();
            if ($officeTable) {
                $oName = trim((string) DB::table($officeTable)->where('id', $officeId)->value('office_name'));
                if ($oName !== '') {
                    $parts[] = $oName;
                }
            }
        }

        return implode(' · ', $parts);
    }

    public static function signatoryTemplate(
        string $formKind,
        string $docTypeKind = 'internal',
        ?int $docTypeId = null,
        ?string $onDate = null,
        bool $allowKindFallback = false,
        bool $allowParentFallback = true,
        ?int $collegeId = null,
        ?string $clusterCode = null,
        ?int $officeId = null
    ): ?array {
        $formKind = strtolower(trim($formKind));
        $docTypeKind = strtolower(trim($docTypeKind));
        if (! in_array($formKind, ['drf', 'dcn'], true)) {
            return null;
        }
        if (! self::hasTableCached('dcs_signatory_templates')) {
            return null;
        }

        // Catalog type is required — kind-only (null doc_type_id) is no longer used.
        if (! $docTypeId || $docTypeId < 1) {
            return null;
        }
        if (! self::hasColumnCached('dcs_signatory_templates', 'doc_type_id')) {
            return null;
        }

        $day = $onDate ? \Carbon\Carbon::parse($onDate)->toDateString() : now()->toDateString();
        $hasCollegeCol = self::hasColumnCached('dcs_signatory_templates', 'college_id');
        $hasClusterCol = self::hasColumnCached('dcs_signatory_templates', 'cluster_code');
        $hasOfficeCol = self::hasColumnCached('dcs_signatory_templates', 'office_id');
        $collegeId = $collegeId && $collegeId > 0 ? $collegeId : null;
        $officeId = $officeId && $officeId > 0 ? $officeId : null;
        $clusterCode = self::normalizeClusterCode($clusterCode);
        if ($officeId !== null && $clusterCode === null) {
            $clusterCode = self::resolveOfficeClusterCode($officeId);
        }

        $findRow = function (?int $scopedCollegeId, ?string $scopedCluster, ?int $scopedOfficeId) use (
            $formKind,
            $docTypeId,
            $day,
            $hasCollegeCol,
            $hasClusterCol,
            $hasOfficeCol
        ) {
            $query = DB::table('dcs_signatory_templates')
                ->where('form_kind', $formKind)
                ->where('doc_type_id', $docTypeId);
            SettingsRecycleHelper::applyNotDeleted($query, 'dcs_signatory_templates');

            if ($hasCollegeCol) {
                if ($scopedCollegeId !== null) {
                    $query->where('college_id', $scopedCollegeId);
                } else {
                    $query->whereNull('college_id');
                }
            }
            if ($hasClusterCol) {
                if ($scopedCluster !== null) {
                    $query->whereRaw('UPPER(TRIM(cluster_code)) = ?', [$scopedCluster]);
                } else {
                    $query->whereNull('cluster_code');
                }
            }
            if ($hasOfficeCol) {
                if ($scopedOfficeId !== null) {
                    $query->where('office_id', $scopedOfficeId);
                } else {
                    $query->whereNull('office_id');
                }
            }

            if (self::hasColumnCached('dcs_signatory_templates', 'effective_from')) {
                $query->where(function ($q) use ($day) {
                    $q->whereNull('effective_from')->orWhereDate('effective_from', '<=', $day);
                });
            }
            if (self::hasColumnCached('dcs_signatory_templates', 'effective_until')) {
                $query->where(function ($q) use ($day) {
                    $q->whereNull('effective_until')->orWhereDate('effective_until', '>=', $day);
                });
            }

            return $query->orderByDesc('id')->first();
        };

        // Try scopes in strict specificity order: Specific Office → Cluster → Default.
        $candidates = [];
        $pushCandidate = function (?int $col, ?string $cl, ?int $off) use (&$candidates, $hasCollegeCol, $hasClusterCol, $hasOfficeCol): void {
            $c = $hasCollegeCol ? $col : null;
            $k = $hasClusterCol ? $cl : null;
            $o = $hasOfficeCol ? $off : null;
            $sig = ($c ?? 'n').'|'.($k ?? 'n').'|'.($o ?? 'n');
            if (! isset($candidates[$sig])) {
                $candidates[$sig] = [$c, $k, $o];
            }
        };

        if ($collegeId !== null) {
            if ($officeId !== null) {
                $pushCandidate($collegeId, $clusterCode, $officeId);
                $pushCandidate($collegeId, null, $officeId);
            }
            if ($clusterCode !== null) {
                $pushCandidate($collegeId, $clusterCode, null);
            }
            $pushCandidate($collegeId, null, null);
        }
        if ($officeId !== null) {
            $pushCandidate(null, $clusterCode, $officeId);
            $pushCandidate(null, null, $officeId);
        }
        if ($clusterCode !== null) {
            $pushCandidate(null, $clusterCode, null);
        }
        $pushCandidate(null, null, null);

        $row = null;
        $matchedCollegeScope = null;
        foreach ($candidates as [$c, $k, $o]) {
            $row = $findRow($c, $k, $o);
            if ($row) {
                $matchedCollegeScope = $c;
                break;
            }
        }

        if (! $row) {
            if ($allowParentFallback && self::hasTableCached('dcs_doc_types')) {
                $parentId = (int) DB::table('dcs_doc_types')->where('id', $docTypeId)->value('parent_id');
                if ($parentId > 0) {
                    $parentHit = self::signatoryTemplate(
                        $formKind,
                        $docTypeKind,
                        $parentId,
                        $onDate,
                        false,
                        false,
                        $collegeId,
                        $clusterCode,
                        $officeId
                    );
                    if ($parentHit) {
                        $parentHit['_meta'] = is_array($parentHit['_meta'] ?? null) ? $parentHit['_meta'] : [];
                        $parentHit['_meta']['inherited_from'] = 'parent';
                        $parentHit['_meta']['inherited_doc_type_id'] = $parentId;

                        return $parentHit;
                    }
                }
            }

            // $allowKindFallback kept for call-site compatibility; intentionally unused.
            unset($allowKindFallback);

            return null;
        }

        $payload = self::signatoryPayloadForRow($row);
        if (! is_array($payload)) {
            return null;
        }

        $payload['_meta'] = [
            'id' => (int) data_get($row, 'id', 0),
            'doc_type_id' => ($id = data_get($row, 'doc_type_id')) ? (int) $id : null,
            'college_id' => $hasCollegeCol
                ? (($cid = data_get($row, 'college_id')) ? (int) $cid : null)
                : $matchedCollegeScope,
            'cluster_code' => $hasClusterCol ? self::normalizeClusterCode((string) data_get($row, 'cluster_code', '')) : null,
            'office_id' => $hasOfficeCol ? (($oid = data_get($row, 'office_id')) ? (int) $oid : null) : null,
            'doc_type_kind' => data_get($row, 'doc_type_kind', $docTypeKind),
            'effective_from' => data_get($row, 'effective_from'),
            'effective_until' => data_get($row, 'effective_until'),
        ];

        return $payload;
    }

    /**
     * Create a dated assignment window. Closes any open overlapping assignment for the same scope
     * (form_kind + doc_type_id + college_id).
     *
     * DEBUG: save failures / wrong DB rows → step through this write path.
     * @param  array<string, mixed>  $payload
     */
    /**
     * Checks whether a signatory timeline conflicts (same dates or overlapping range)
     * with an existing assignment for the same form, document type/sub-type, and college.
     *
     * @return ?string  Human-readable conflict message, or null if clear.
     */
    public static function findSignatoryTimelineConflict(
        string $formKind,
        int $docTypeId,
        ?string $effectiveFrom,
        ?string $effectiveUntil = null,
        ?int $collegeId = null,
        ?int $excludeId = null,
        bool $allowReplaceEarlierOpen = false,
        ?string $clusterCode = null,
        ?int $officeId = null
    ): ?string {
        if ($docTypeId < 1 || ! self::hasTableCached('dcs_signatory_templates') || ! self::hasColumnCached('dcs_signatory_templates', 'effective_until')) {
            return null;
        }

        $formKind = strtolower(trim($formKind));
        $collegeId = $collegeId && $collegeId > 0 ? $collegeId : null;
        try {
            $scopePair = self::validateSignatoryClusterAndOffice($clusterCode, $officeId);
        } catch (\InvalidArgumentException $e) {
            return $e->getMessage();
        }
        $normCluster = $scopePair['cluster_code'];
        $normOffice = $scopePair['office_id'];

        $from = $effectiveFrom && trim($effectiveFrom) !== ''
            ? \Carbon\Carbon::parse($effectiveFrom)->toDateString()
            : now()->toDateString();
        $until = $effectiveUntil && trim($effectiveUntil) !== ''
            ? \Carbon\Carbon::parse($effectiveUntil)->toDateString()
            : null;

        if ($until !== null && $until < $from) {
            return 'Effective until must be on or after effective from.';
        }

        $scopeLabel = self::formatSignatoryScopeLabel($docTypeId, $collegeId, $normCluster, $normOffice);

        $query = DB::table('dcs_signatory_templates')
            ->where('form_kind', $formKind)
            ->where('doc_type_id', $docTypeId);
        SettingsRecycleHelper::applyNotDeleted($query, 'dcs_signatory_templates');
        if ($excludeId !== null && $excludeId > 0) {
            $query->where('id', '!=', $excludeId);
        }
        if (self::hasColumnCached('dcs_signatory_templates', 'college_id')) {
            if ($collegeId !== null) {
                $query->where('college_id', $collegeId);
            } else {
                $query->whereNull('college_id');
            }
        }
        if (self::hasColumnCached('dcs_signatory_templates', 'cluster_code')) {
            if ($normCluster !== null) {
                $query->whereRaw('UPPER(TRIM(cluster_code)) = ?', [$normCluster]);
            } else {
                $query->whereNull('cluster_code');
            }
        }
        if (self::hasColumnCached('dcs_signatory_templates', 'office_id')) {
            if ($normOffice !== null) {
                $query->where('office_id', $normOffice);
            } else {
                $query->whereNull('office_id');
            }
        }

        $rows = $query->orderByDesc('effective_from')->get(['id', 'effective_from', 'effective_until']);
        foreach ($rows as $row) {
            $rowFrom = ! empty($row->effective_from)
                ? \Carbon\Carbon::parse($row->effective_from)->toDateString()
                : null;
            $rowUntil = ! empty($row->effective_until)
                ? \Carbon\Carbon::parse($row->effective_until)->toDateString()
                : null;
            $range = self::formatSignatoryDateRange($rowFrom, $rowUntil);

            // 1. Exact same timeline window (catches identical open or bounded periods, even legacy inverted rows).
            if ($rowFrom === $from && $rowUntil === $until) {
                return "A signatory timeline already exists for {$scopeLabel} with the same date window ({$range}). Edit the existing timeline or choose different dates.";
            }

            // 2. When replacing an earlier open-ended active set with a strictly later open-ended start date,
            // allow closing that earlier open row at ($from - 1 day).
            if ($allowReplaceEarlierOpen && $until === null && $rowUntil === null && ($rowFrom === null || $rowFrom < $from)) {
                continue;
            }

            // 3. Normalize inverted legacy rows so overlap detection still catches them.
            $cmpFrom = $rowFrom;
            $cmpUntil = $rowUntil;
            if ($cmpFrom !== null && $cmpUntil !== null && $cmpUntil < $cmpFrom) {
                [$cmpFrom, $cmpUntil] = [$cmpUntil, $cmpFrom];
            }

            // Two ranges [from, until] and [cmpFrom, cmpUntil] (null = open-ended) overlap iff:
            $startsBeforeOtherEnds = ($cmpUntil === null) || ($from <= $cmpUntil);
            $otherStartsBeforeEnds = ($until === null) || ($cmpFrom === null) || ($cmpFrom <= $until);

            if ($startsBeforeOtherEnds && $otherStartsBeforeEnds) {
                return "That date window overlaps an existing signatory timeline for {$scopeLabel} ({$range}). Adjust From/Until so timelines do not overlap.";
            }
        }

        return null;
    }

    public static function saveSignatoryTemplate(
        string $formKind,
        string $docTypeKind,
        array $payload,
        ?int $updatedBy = null,
        ?int $docTypeId = null,
        ?string $effectiveFrom = null,
        ?string $effectiveUntil = null,
        ?int $collegeId = null,
        ?string $clusterCode = null,
        ?int $officeId = null
    ): void {
        $formKind = strtolower(trim($formKind));
        $docTypeKind = strtolower(trim($docTypeKind ?: 'internal'));
        if (! in_array($formKind, ['drf', 'dcn'], true) || ! in_array($docTypeKind, ['internal', 'external'], true)) {
            throw new \InvalidArgumentException('Invalid signatory template key.');
        }
        if (! $docTypeId || $docTypeId < 1) {
            throw new \InvalidArgumentException('Select a Document type from the catalog.');
        }
        if (! self::hasTableCached('dcs_signatory_templates')) {
            throw new \RuntimeException('Signatory templates table is not ready. Run migrations.');
        }
        if (! self::hasColumnCached('dcs_signatory_templates', 'doc_type_id')) {
            throw new \RuntimeException('Signatory templates need a doc_type_id column. Run migrations.');
        }

        // Defense-in-depth: never save an empty signatory payload.
        if ($formKind === 'drf') {
            $revName = trim((string) ($payload['reviewed_by_name'] ?? ''));
            $appName = trim((string) ($payload['approved_by_name'] ?? ''));
            if ($revName === '' && $appName === '') {
                throw new \InvalidArgumentException('Enter at least one signatory name (Reviewed by or Approved by) before saving.');
            }
        } else {
            $hasRev = collect((array) ($payload['reviewers'] ?? []))->contains(fn ($r) => trim((string) (is_array($r) ? ($r['name'] ?? '') : $r)) !== '');
            $hasApr = collect((array) ($payload['approvals'] ?? []))->contains(fn ($r) => is_array($r) && (trim((string) ($r['position'] ?? '')) !== '' || trim((string) ($r['name'] ?? '')) !== ''));
            if (! $hasRev && ! $hasApr) {
                throw new \InvalidArgumentException('Enter at least one reviewer or approver before saving.');
            }
        }

        $collegeId = $collegeId && $collegeId > 0 ? $collegeId : null;
        if ($collegeId !== null && self::hasTableCached('dcs_colleges')
            && ! DB::table('dcs_colleges')->where('id', $collegeId)->exists()
        ) {
            throw new \InvalidArgumentException('Select a valid college.');
        }

        $scopePair = self::validateSignatoryClusterAndOffice($clusterCode, $officeId);
        $normCluster = $scopePair['cluster_code'];
        $normOffice = $scopePair['office_id'];

        $now = now();
        $from = $effectiveFrom ? \Carbon\Carbon::parse($effectiveFrom)->toDateString() : $now->toDateString();
        $until = $effectiveUntil ? \Carbon\Carbon::parse($effectiveUntil)->toDateString() : null;
        if ($until && $until < $from) {
            throw new \InvalidArgumentException('Effective until must be on or after effective from.');
        }

        $data = [
            'form_kind' => $formKind,
            'doc_type_kind' => $docTypeKind,
            'doc_type_id' => $docTypeId,
            'updated_by' => $updatedBy,
            'updated_at' => $now,
        ];
        if (self::hasColumnCached('dcs_signatory_templates', 'payload')) {
            $data['payload'] = json_encode($payload, JSON_UNESCAPED_UNICODE);
        }
        if (self::hasColumnCached('dcs_signatory_templates', 'college_id')) {
            $data['college_id'] = $collegeId;
        }
        if (self::hasColumnCached('dcs_signatory_templates', 'cluster_code')) {
            $data['cluster_code'] = $normCluster;
        }
        if (self::hasColumnCached('dcs_signatory_templates', 'office_id')) {
            $data['office_id'] = $normOffice;
        }
        if (self::hasColumnCached('dcs_signatory_templates', 'effective_from')) {
            $data['effective_from'] = $from;
        }
        if (self::hasColumnCached('dcs_signatory_templates', 'effective_until')) {
            $data['effective_until'] = $until;
        }

        if (self::hasColumnCached('dcs_signatory_templates', 'effective_until')) {
            $conflictMessage = self::findSignatoryTimelineConflict(
                $formKind,
                $docTypeId,
                $from,
                $until,
                $collegeId,
                null,
                $until === null,
                $normCluster,
                $normOffice
            );
            if ($conflictMessage !== null) {
                throw new \InvalidArgumentException($conflictMessage);
            }

            if ($until === null) {
                $scopeBase = DB::table('dcs_signatory_templates')
                    ->where('form_kind', $formKind)
                    ->where('doc_type_id', $docTypeId);
                SettingsRecycleHelper::applyNotDeleted($scopeBase, 'dcs_signatory_templates');
                if (self::hasColumnCached('dcs_signatory_templates', 'college_id')) {
                    if ($collegeId !== null) {
                        $scopeBase->where('college_id', $collegeId);
                    } else {
                        $scopeBase->whereNull('college_id');
                    }
                }
                if (self::hasColumnCached('dcs_signatory_templates', 'cluster_code')) {
                    if ($normCluster !== null) {
                        $scopeBase->whereRaw('UPPER(TRIM(cluster_code)) = ?', [$normCluster]);
                    } else {
                        $scopeBase->whereNull('cluster_code');
                    }
                }
                if (self::hasColumnCached('dcs_signatory_templates', 'office_id')) {
                    if ($normOffice !== null) {
                        $scopeBase->where('office_id', $normOffice);
                    } else {
                        $scopeBase->whereNull('office_id');
                    }
                }

                // Close any earlier open assignment at the day before $from.
                (clone $scopeBase)
                    ->whereNull('effective_until')
                    ->where(function ($q) use ($from) {
                        $q->whereNull('effective_from')->orWhereDate('effective_from', '<', $from);
                    })
                    ->update([
                        'effective_until' => \Carbon\Carbon::parse($from)->subDay()->toDateString(),
                        'updated_at' => $now,
                        'updated_by' => $updatedBy,
                    ]);
            }
        }

        $data['created_at'] = $now;
        $templateId = (int) DB::table('dcs_signatory_templates')->insertGetId($data);
        self::syncSignatoryTemplateFields($templateId, $payload);
        self::$signatoryAssignmentsMemo = [];
    }

    /**
     * Loads a single signatory template row with its normalized payload.
     */
    public static function findSignatoryTemplateById(int $id): ?object
    {
        if ($id < 1 || ! self::hasTableCached('dcs_signatory_templates')) {
            return null;
        }
        $rowQ = DB::table('dcs_signatory_templates')->where('id', $id);
        SettingsRecycleHelper::applyNotDeleted($rowQ, 'dcs_signatory_templates');
        $row = $rowQ->first();
        if (! $row) {
            return null;
        }
        $row->payload = self::signatoryPayloadForRow($row) ?? [];

        return $row;
    }

    /**
     * Updates an existing signatory template timeline in place (e.g. fixing typos or adjusting dates).
     *
     * @param  array<string, mixed>  $payload
     */
    public static function updateSignatoryTemplate(
        int $id,
        string $formKind,
        string $docTypeKind,
        array $payload,
        ?int $updatedBy = null,
        ?int $docTypeId = null,
        ?string $effectiveFrom = null,
        ?string $effectiveUntil = null,
        ?int $collegeId = null,
        ?string $clusterCode = null,
        ?int $officeId = null
    ): void {
        if ($id < 1) {
            throw new \InvalidArgumentException('Invalid signatory timeline.');
        }
        $formKind = strtolower(trim($formKind));
        $docTypeKind = strtolower(trim($docTypeKind ?: 'internal'));
        if (! in_array($formKind, ['drf', 'dcn'], true) || ! in_array($docTypeKind, ['internal', 'external'], true)) {
            throw new \InvalidArgumentException('Invalid signatory template key.');
        }
        if (! $docTypeId || $docTypeId < 1) {
            throw new \InvalidArgumentException('Select a Document type from the catalog.');
        }
        if (! self::hasTableCached('dcs_signatory_templates')) {
            throw new \RuntimeException('Signatory templates table is not ready. Run migrations.');
        }
        $existing = DB::table('dcs_signatory_templates')->where('id', $id)->first();
        if (! $existing) {
            throw new \InvalidArgumentException('Signatory timeline not found.');
        }

        if ($formKind === 'drf') {
            $revName = trim((string) ($payload['reviewed_by_name'] ?? ''));
            $appName = trim((string) ($payload['approved_by_name'] ?? ''));
            if ($revName === '' && $appName === '') {
                throw new \InvalidArgumentException('Enter at least one signatory name (Reviewed by or Approved by) before saving.');
            }
        } else {
            $hasRev = collect((array) ($payload['reviewers'] ?? []))->contains(fn ($r) => trim((string) (is_array($r) ? ($r['name'] ?? '') : $r)) !== '');
            $hasApr = collect((array) ($payload['approvals'] ?? []))->contains(fn ($r) => is_array($r) && (trim((string) ($r['position'] ?? '')) !== '' || trim((string) ($r['name'] ?? '')) !== ''));
            if (! $hasRev && ! $hasApr) {
                throw new \InvalidArgumentException('Enter at least one reviewer or approver before saving.');
            }
        }

        $collegeId = $collegeId && $collegeId > 0 ? $collegeId : null;
        if ($collegeId !== null && self::hasTableCached('dcs_colleges')
            && ! DB::table('dcs_colleges')->where('id', $collegeId)->exists()
        ) {
            throw new \InvalidArgumentException('Select a valid college.');
        }

        $scopePair = self::validateSignatoryClusterAndOffice($clusterCode, $officeId);
        $normCluster = $scopePair['cluster_code'];
        $normOffice = $scopePair['office_id'];

        $now = now();
        $from = $effectiveFrom ? \Carbon\Carbon::parse($effectiveFrom)->toDateString() : $now->toDateString();
        $until = $effectiveUntil ? \Carbon\Carbon::parse($effectiveUntil)->toDateString() : null;
        if ($until && $until < $from) {
            throw new \InvalidArgumentException('Effective until must be on or after effective from.');
        }

        if (self::hasColumnCached('dcs_signatory_templates', 'effective_until')) {
            $conflictMessage = self::findSignatoryTimelineConflict(
                $formKind,
                $docTypeId,
                $from,
                $until,
                $collegeId,
                $id,
                false,
                $normCluster,
                $normOffice
            );
            if ($conflictMessage !== null) {
                throw new \InvalidArgumentException($conflictMessage);
            }
        }

        $data = [
            'form_kind' => $formKind,
            'doc_type_kind' => $docTypeKind,
            'doc_type_id' => $docTypeId,
            'updated_by' => $updatedBy,
            'updated_at' => $now,
        ];
        if (self::hasColumnCached('dcs_signatory_templates', 'payload')) {
            $data['payload'] = json_encode($payload, JSON_UNESCAPED_UNICODE);
        }
        if (self::hasColumnCached('dcs_signatory_templates', 'college_id')) {
            $data['college_id'] = $collegeId;
        }
        if (self::hasColumnCached('dcs_signatory_templates', 'cluster_code')) {
            $data['cluster_code'] = $normCluster;
        }
        if (self::hasColumnCached('dcs_signatory_templates', 'office_id')) {
            $data['office_id'] = $normOffice;
        }
        if (self::hasColumnCached('dcs_signatory_templates', 'effective_from')) {
            $data['effective_from'] = $from;
        }
        if (self::hasColumnCached('dcs_signatory_templates', 'effective_until')) {
            $data['effective_until'] = $until;
        }

        DB::table('dcs_signatory_templates')->where('id', $id)->update($data);
        self::syncSignatoryTemplateFields($id, $payload);
        self::$signatoryAssignmentsMemo = [];
    }

    /**
     * Lists or paginates data for list signatory assignments.
     * @return \Illuminate\Support\Collection<int, object>
     */
    /** @var array<string, \Illuminate\Support\Collection<int, object>> */
    private static array $signatoryAssignmentsMemo = [];

    public static function listSignatoryAssignments(string $formKind = 'drf'): \Illuminate\Support\Collection
    {
        $memoKey = strtolower(trim($formKind));
        if ($memoKey === '') {
            $memoKey = 'drf';
        }
        if (isset(self::$signatoryAssignmentsMemo[$memoKey])) {
            return self::$signatoryAssignmentsMemo[$memoKey];
        }

        if (! self::hasTableCached('dcs_signatory_templates')) {
            return self::$signatoryAssignmentsMemo[$memoKey] = collect();
        }

        $query = DB::table('dcs_signatory_templates as t')
            ->where('t.form_kind', $memoKey)
            ->orderByDesc('t.id');
        SettingsRecycleHelper::applyNotDeleted($query, 'dcs_signatory_templates', 't');

        if (self::hasColumnCached('dcs_signatory_templates', 'doc_type_id') && self::hasTableCached('dcs_doc_types')) {
            $query->leftJoin('dcs_doc_types as dt', 'dt.id', '=', 't.doc_type_id');
            $select = [
                't.*',
                'dt.doc_type_name',
                'dt.parent_id as doc_type_parent_id',
            ];
            if (self::hasColumnCached('dcs_signatory_templates', 'college_id') && self::hasTableCached('dcs_colleges')) {
                $query->leftJoin('dcs_colleges as col', 'col.id', '=', 't.college_id');
                $select[] = 'col.college_name';
                $select[] = 'col.college_code';
            }
            $clusterTable = self::signatoryClusterTable();
            if ($clusterTable && self::hasColumnCached('dcs_signatory_templates', 'cluster_code')) {
                $query->leftJoin($clusterTable.' as cl', 'cl.cluster_code', '=', 't.cluster_code');
                $select[] = 'cl.cluster_name';
            }
            $officeTable = self::signatoryOfficeTable();
            if ($officeTable && self::hasColumnCached('dcs_signatory_templates', 'office_id')) {
                $query->leftJoin($officeTable.' as off', 'off.id', '=', 't.office_id');
                $select[] = 'off.office_name';
            }
            $query->select($select);
        } else {
            $query->select('t.*');
        }

        $rows = $query->limit(200)->get();
        self::attachSignatoryPayloads($rows);

        return self::$signatoryAssignmentsMemo[$memoKey] = $rows;
    }

    /**
     * Classify a signatory window relative to $today (Y-m-d).
     */
    public static function signatoryAssignmentStatus(object $row, ?string $today = null): string
    {
        $today = $today ?: now()->toDateString();
        $fromRaw = data_get($row, 'effective_from');
        $untilRaw = data_get($row, 'effective_until');
        $from = $fromRaw ? \Carbon\Carbon::parse($fromRaw)->toDateString() : null;
        $until = $untilRaw ? \Carbon\Carbon::parse($untilRaw)->toDateString() : null;

        if ($from && $from > $today) {
            return 'scheduled';
        }
        if (($from === null || $from <= $today) && ($until === null || $until >= $today)) {
            return 'active';
        }

        return 'ended';
    }

    /**
     * Readable assignment window, e.g. "Oct 27, 2026 – present" or "Jan 5, 2025 – Feb 23, 2025".
     */
    public static function formatSignatoryDateRange(mixed $fromRaw, mixed $untilRaw): string
    {
        $from = self::formatSignatoryDate($fromRaw);
        if ($untilRaw === null || $untilRaw === '') {
            return ($from !== '' ? $from : '—').' – present';
        }

        $until = self::formatSignatoryDate($untilRaw);

        return ($from !== '' ? $from : '—').' – '.($until !== '' ? $until : '—');
    }

    /**
     * Builds or formats data for format signatory date.
     */
    public static function formatSignatoryDate(mixed $raw): string
    {
        if ($raw === null || $raw === '') {
            return '';
        }
        try {
            return \Carbon\Carbon::parse($raw)->format('M j, Y');
        } catch (\Throwable) {
            return trim((string) $raw);
        }
    }

    /**
     * Helper used for signatory assignment status counts.
     * @return array{active: int, scheduled: int, ended: int, total: int}
     */
    public static function signatoryAssignmentStatusCounts(string $formKind = 'drf'): array
    {
        $today = now()->toDateString();
        $counts = ['active' => 0, 'scheduled' => 0, 'ended' => 0, 'total' => 0];
        foreach (self::listSignatoryAssignments($formKind) as $row) {
            $status = self::signatoryAssignmentStatus($row, $today);
            $counts[$status]++;
            $counts['total']++;
        }

        return $counts;
    }

    /**
     * Nest assignments by catalog parent → subtype (or Kind fallback) for Settings history.
     * @param  string|null  $parentKeyFilter  e.g. parent:12, kind, or null/all for every type
     * @return list<array{key: string, label: string, children: list<array{key: string, label: string, items: \Illuminate\Support\Collection<int, object>}>}>
     */
    public static function groupedSignatoryAssignments(string $formKind = 'drf', ?string $parentKeyFilter = null): array
    {
        $rows = self::listSignatoryAssignments($formKind);
        if ($rows->isEmpty()) {
            return [];
        }

        $parentNameById = collect();
        if (self::hasTableCached('dcs_doc_types')) {
            $parentIds = $rows->pluck('doc_type_parent_id')->filter(fn ($id) => (int) $id > 0)->unique()->values();
            $orphanParentIds = $rows
                ->filter(fn ($row) => (int) data_get($row, 'doc_type_id', 0) > 0 && ! (int) data_get($row, 'doc_type_parent_id', 0))
                ->pluck('doc_type_id')
                ->unique();
            $ids = $parentIds->merge($orphanParentIds)->unique()->filter()->values()->all();
            if ($ids !== []) {
                $parentNameById = DB::table('dcs_doc_types')
                    ->whereIn('id', $ids)
                    ->get(['id', 'doc_type_name'])
                    ->keyBy('id');
            }
        }

        $parents = [];
        foreach ($rows as $row) {
            $docTypeId = (int) data_get($row, 'doc_type_id', 0);
            $parentId = (int) data_get($row, 'doc_type_parent_id', 0);
            $typeName = trim((string) data_get($row, 'doc_type_name', ''));
            $kind = strtolower(trim((string) data_get($row, 'doc_type_kind', '')));

            $clusterCode = self::normalizeClusterCode((string) data_get($row, 'cluster_code', ''));
            $clusterName = self::formatClusterDisplayName((string) data_get($row, 'cluster_name', ''));
            $officeId = (int) data_get($row, 'office_id', 0);
            $officeName = trim((string) data_get($row, 'office_name', ''));

            $scopeSuffixKey = '';
            $scopeSuffixLabel = '';
            if ($clusterCode !== null) {
                $scopeSuffixKey .= ':cl:'.$clusterCode;
                $scopeSuffixLabel .= ' · '.($clusterName !== '' ? $clusterName : $clusterCode);
            }
            if ($officeId > 0) {
                $scopeSuffixKey .= ':o:'.$officeId;
                $scopeSuffixLabel .= ' · '.($officeName !== '' ? $officeName : ('Office #'.$officeId));
            }

            if ($docTypeId < 1) {
                // Old rows saved without a catalog type — read-only history.
                $parentKey = 'kind';
                $parentLabel = 'Legacy (no catalog type)';
                $childKey = 'kind:'.($kind !== '' ? $kind : 'unknown').$scopeSuffixKey;
                $childLabel = ($kind !== '' ? ucfirst($kind).' (legacy)' : 'Unspecified (legacy)').$scopeSuffixLabel;
            } elseif ($parentId > 0) {
                $parent = $parentNameById->get($parentId);
                $parentKey = 'parent:'.$parentId;
                $parentLabel = $parent ? trim((string) $parent->doc_type_name) : ('Type #'.$parentId);
                $collegeId = (int) data_get($row, 'college_id', 0);
                $collegeName = trim((string) data_get($row, 'college_name', ''));
                $isSyllabiLike = RegisterQueryHelper::isSyllabiLikeName($typeName);
                if ($isSyllabiLike || $collegeId > 0) {
                    $childKey = 'sub:'.$docTypeId.':c:'.($collegeId > 0 ? $collegeId : 'all').$scopeSuffixKey;
                    $base = $typeName !== '' ? $typeName : ('Subtype #'.$docTypeId);
                    $childLabel = ($collegeId > 0
                        ? ($base.' · '.($collegeName !== '' ? $collegeName : ('College #'.$collegeId)))
                        : ($base.' · All campuses')).$scopeSuffixLabel;
                } else {
                    $childKey = 'sub:'.$docTypeId.$scopeSuffixKey;
                    $childLabel = ($typeName !== '' ? $typeName : ('Subtype #'.$docTypeId)).$scopeSuffixLabel;
                }
            } else {
                $parentKey = 'parent:'.$docTypeId;
                $parentLabel = $typeName !== '' ? $typeName : ('Type #'.$docTypeId);
                $childKey = 'whole'.$scopeSuffixKey;
                $childLabel = ($scopeSuffixLabel !== '' ? 'Whole type'.$scopeSuffixLabel : 'Whole catalog type');
            }

            if (! isset($parents[$parentKey])) {
                $parents[$parentKey] = [
                    'key' => $parentKey,
                    'label' => $parentLabel,
                    'sort' => mb_strtolower($parentLabel),
                    'children' => [],
                ];
            }
            if (! isset($parents[$parentKey]['children'][$childKey])) {
                $parents[$parentKey]['children'][$childKey] = [
                    'key' => $childKey,
                    'label' => $childLabel,
                    'sort' => mb_strtolower($childLabel),
                    'items' => collect(),
                ];
            }
            $parents[$parentKey]['children'][$childKey]['items']->push($row);
        }

        $grouped = collect($parents)
            ->sortBy('sort')
            ->map(function (array $parent) {
                $children = collect($parent['children'])
                    ->sortBy('sort')
                    ->map(fn (array $child) => [
                        'key' => $child['key'],
                        'label' => $child['label'],
                        'items' => $child['items'],
                    ])
                    ->values()
                    ->all();

                return [
                    'key' => $parent['key'],
                    'label' => $parent['label'],
                    'children' => $children,
                ];
            })
            ->values();

        if ($parentKeyFilter && $parentKeyFilter !== 'all') {
            $grouped = $grouped->filter(fn (array $parent) => $parent['key'] === $parentKeyFilter)->values();
        }

        return $grouped->all();
    }

    /**
     * Document-type tabs for Settings recent signatories (catalog parents + kind fallback if used).
     * @param  \Illuminate\Support\Collection<int, object>|iterable<int, object>  $docTypeParents
     * @return list<array{key: string, label: string, count: int}>
     */
    public static function signatoryHistoryDocTypeTabs(string $formKind, $docTypeParents): array
    {
        $groups = self::groupedSignatoryAssignments($formKind);
        $countByKey = [];
        foreach ($groups as $group) {
            $count = 0;
            foreach ($group['children'] as $child) {
                $count += $child['items']->count();
            }
            $countByKey[$group['key']] = $count;
        }

        $tabs = [
            [
                'key' => 'all',
                'label' => 'All',
                'count' => array_sum($countByKey),
            ],
        ];

        foreach ($docTypeParents as $type) {
            $id = (int) ($type->id ?? 0);
            if ($id < 1) {
                continue;
            }
            $name = trim((string) ($type->doc_type_name ?? ''));
            $key = 'parent:'.$id;
            $count = (int) ($countByKey[$key] ?? 0);
            // Forms / Logbooks stay off the tabs until admin enables them for office DRF.
            if (self::isDefaultExcludedDrfParent($name) && ! self::isOfficeDrfParentEnabled($name) && $count < 1) {
                continue;
            }
            $tabs[] = [
                'key' => $key,
                'label' => $name !== '' ? $name : ('Type #'.$id),
                'count' => $count,
            ];
            unset($countByKey[$key]);
        }

        if (isset($countByKey['kind']) && (int) $countByKey['kind'] > 0) {
            $tabs[] = [
                'key' => 'kind',
                'label' => 'Legacy',
                'count' => (int) $countByKey['kind'],
            ];
        }

        return $tabs;
    }

    /**
     * Whether an open (active) assignment already exists for this exact form + catalog + college scope
     * (no parent / kind inheritance — used by Settings editor banners).
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function hasActiveSignatoryAssignment(
        string $formKind,
        string $docTypeKind = 'internal',
        ?int $docTypeId = null,
        ?int $collegeId = null,
        ?string $clusterCode = null,
        ?int $officeId = null
    ): bool {
        $normCluster = self::normalizeClusterCode($clusterCode);
        $normOffice = $officeId && $officeId > 0 ? $officeId : null;
        if ($normOffice !== null && $normCluster === null) {
            $normCluster = self::resolveOfficeClusterCode($normOffice);
        }

        $hit = self::signatoryTemplate($formKind, $docTypeKind, $docTypeId, null, false, false, $collegeId, $normCluster, $normOffice);

        if (! is_array($hit)) {
            return false;
        }
        $hitCollege = (int) data_get($hit, '_meta.college_id', 0);
        if (($collegeId && $collegeId > 0 ? $collegeId : 0) !== $hitCollege) {
            return false;
        }
        $hitCluster = self::normalizeClusterCode((string) data_get($hit, '_meta.cluster_code', ''));
        if ($normCluster !== $hitCluster) {
            return false;
        }
        $hitOffice = (int) data_get($hit, '_meta.office_id', 0);
        if (($normOffice ?? 0) !== $hitOffice) {
            return false;
        }

        return true;
    }

    /**
     * Human label for what office intake will use when this exact scope has no assignment.
     */
    public static function signatoryInheritanceHint(
        string $formKind,
        string $docTypeKind = 'internal',
        ?int $docTypeId = null,
        ?int $collegeId = null,
        ?string $clusterCode = null,
        ?int $officeId = null
    ): ?string {
        if (! $docTypeId || $docTypeId < 1) {
            return null;
        }
        $normCluster = self::normalizeClusterCode($clusterCode);
        $normOffice = $officeId && $officeId > 0 ? $officeId : null;
        if ($normOffice !== null && $normCluster === null) {
            $normCluster = self::resolveOfficeClusterCode($normOffice);
        }

        if (self::hasActiveSignatoryAssignment($formKind, $docTypeKind, $docTypeId, $collegeId, $normCluster, $normOffice)) {
            return null;
        }

        $hit = self::signatoryTemplate($formKind, $docTypeKind, $docTypeId, null, false, true, $collegeId, $normCluster, $normOffice);
        if (! is_array($hit)) {
            if (strtolower($formKind) === 'dcn') {
                $drfHit = self::signatoryTemplate('drf', $docTypeKind, $docTypeId, null, false, true, $collegeId, $normCluster, $normOffice);
                $alwaysAppr = \App\Services\DcsGovernanceService::dcnAlwaysApprover();
                if (is_array($drfHit) || is_array($alwaysAppr)) {
                    $parts = [];
                    if (is_array($drfHit)) {
                        $rn = trim((string) ($drfHit['reviewed_by_name'] ?? ''));
                        $an = trim((string) ($drfHit['approved_by_name'] ?? ''));
                        $ad = trim((string) ($drfHit['approved_by_designation'] ?? ''));
                        if ($rn !== '') {
                            $parts[] = 'Reviewed by: '.$rn;
                        }
                        if ($an !== '' || $ad !== '') {
                            $parts[] = 'Approved by: '.trim($an.($ad !== '' ? ' ('.$ad.')' : ''));
                        }
                    }
                    if (is_array($alwaysAppr)) {
                        $aaName = trim((string) ($alwaysAppr['name'] ?? ''));
                        $aaPos = trim((string) ($alwaysAppr['position'] ?? ''));
                        $parts[] = 'Always-Included Approver: '.trim($aaName.($aaPos !== '' ? ' ('.$aaPos.')' : ''));
                    }
                    return 'Inherits DRF signatories ('.implode(' · ', $parts).').';
                }
            }
            return 'No assignment for this scope or its parent — office intake will leave signatories blank.';
        }

        $from = (string) data_get($hit, '_meta.inherited_from', '');
        if ($from === 'parent') {
            $parentId = (int) data_get($hit, '_meta.inherited_doc_type_id', 0);
            $parentName = $parentId > 0 && self::hasTableCached('dcs_doc_types')
                ? trim((string) DB::table('dcs_doc_types')->where('id', $parentId)->value('doc_type_name'))
                : '';
            $label = $parentName !== '' ? $parentName : 'the parent document type';

            return 'No assignment for this sub-type. Office intake will use the whole '.$label.' assignment.';
        }

        $hitOffice = (int) data_get($hit, '_meta.office_id', 0);
        $hitCluster = self::normalizeClusterCode((string) data_get($hit, '_meta.cluster_code', ''));
        if ($normOffice !== null && $hitOffice < 1) {
            if ($hitCluster !== null) {
                return 'No office-specific assignment. Office intake will use the '.$hitCluster.' cluster assignment for this type.';
            }

            return 'No office-specific assignment. Office intake will use the All clusters default for this type.';
        }
        if ($normCluster !== null && $hitCluster === null) {
            return 'No cluster-specific assignment. Office intake will use the All clusters default for this type.';
        }

        $hitCollege = (int) data_get($hit, '_meta.college_id', 0);
        if ($collegeId && $collegeId > 0 && $hitCollege < 1) {
            return 'No college-specific assignment. Office intake will use the All campuses default for this type.';
        }

        return null;
    }

    /**
     * Helper used for catalog parent id for kind.
     */
    public static function catalogParentIdForKind(string $kind): ?int
    {
        $kind = strtolower(trim($kind));
        if (! in_array($kind, ['internal', 'external'], true) || ! self::hasTableCached('dcs_doc_types')) {
            return null;
        }
        $q = DB::table('dcs_doc_types')->whereNull('parent_id');
        SettingsRecycleHelper::applyNotDeleted($q, 'dcs_doc_types');
        // Prefer exact catalog name (Internal / External).
        $id = (int) ((clone $q)->whereRaw('LOWER(TRIM(doc_type_name)) = ?', [$kind])->value('id') ?? 0);
        if ($id > 0) {
            return $id;
        }

        // Fallback: first parent whose name contains the kind token
        // (e.g. "External Documents") so office intake still finds Settings rows.
        $parents = (clone $q)->orderBy('doc_type_name')->get(['id', 'doc_type_name']);
        foreach ($parents as $parent) {
            $name = mb_strtolower(trim((string) ($parent->doc_type_name ?? '')));
            if ($name === '') {
                continue;
            }
            $isExternal = str_contains($name, 'external');
            if ($kind === 'external' && $isExternal) {
                return (int) $parent->id;
            }
            if ($kind === 'internal' && ! $isExternal && (str_contains($name, 'internal') || $name === 'internal')) {
                return (int) $parent->id;
            }
        }

        return null;
    }

    /**
     * Default-excluded DRF parents (Forms / Logbooks) until admin enables them
     * under Settings → Signatories (Enable for office DRF).
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function isDefaultExcludedDrfParent(string $name): bool
    {
        $n = mb_strtolower(trim($name));

        return in_array($n, ['forms', 'logbooks', 'logbook'], true);
    }

    /**
     * Helper used for office drf parent slug.
     */
    public static function officeDrfParentSlug(string $name): ?string
    {
        $n = mb_strtolower(trim($name));
        if ($n === 'forms') {
            return 'forms';
        }
        if (in_array($n, ['logbooks', 'logbook'], true)) {
            return 'logbooks';
        }

        return null;
    }

    /**
     * Helper used for office drf enable setting key.
     */
    public static function officeDrfEnableSettingKey(string $name): ?string
    {
        $slug = self::officeDrfParentSlug($name);

        return $slug !== null ? 'dcs_office_drf_'.$slug.'_enabled' : null;
    }

    /**
     * Helper used for system settings table.
     */
    private static function systemSettingsTable(): ?string
    {
        if (self::hasTableCached('sys_system_settings')) {
            return 'sys_system_settings';
        }
        if (self::hasTableCached('system_settings')) {
            return 'system_settings';
        }

        return null;
    }

    /**
     * Tells whether is office drf parent enabled — used for access and UI decisions.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function isOfficeDrfParentEnabled(string $name): bool
    {
        $key = self::officeDrfEnableSettingKey($name);
        $table = self::systemSettingsTable();
        if ($key === null || $table === null) {
            return false;
        }

        return DB::table($table)->where('key', $key)->value('value') === 'true';
    }

    /**
     * Helper used for set office drf parent enabled.
     */
    public static function setOfficeDrfParentEnabled(string $name, bool $enabled): bool
    {
        $key = self::officeDrfEnableSettingKey($name);
        $table = self::systemSettingsTable();
        if ($key === null || $table === null) {
            return false;
        }

        $payload = [
            'key' => $key,
            'value' => $enabled ? 'true' : 'false',
            'updated_at' => now(),
        ];
        if (self::hasColumnCached($table, 'created_at')) {
            $exists = DB::table($table)->where('key', $key)->exists();
            if (! $exists) {
                $payload['created_at'] = now();
            }
        }
        DB::table($table)->updateOrInsert(['key' => $key], $payload);

        return true;
    }

    /**
     * Shown for DRF intake / Settings DRF catalog: normal parents, plus Forms/Logbooks
     * only after admin enables them in Admin Console → System Settings.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function isDrfEligibleDocTypeParent(string $name, ?int $parentId = null): bool
    {
        if (! self::isDefaultExcludedDrfParent($name)) {
            return true;
        }

        return self::isOfficeDrfParentEnabled($name);
    }

    /**
     * Catalog parent id for Forms / Logbooks (exact name match, case-insensitive).
     */
    public static function findOptInDrfParentId(string $slugOrName): ?int
    {
        if (! self::hasTableCached('dcs_doc_types')) {
            return null;
        }
        $slug = self::officeDrfParentSlug($slugOrName);
        if ($slug === null) {
            return null;
        }
        $names = $slug === 'forms' ? ['Forms'] : ['Logbooks', 'Logbook'];
        $q = DB::table('dcs_doc_types')->whereNull('parent_id')->where(function ($query) use ($names) {
            foreach ($names as $i => $name) {
                $method = $i === 0 ? 'whereRaw' : 'orWhereRaw';
                $query->{$method}('LOWER(TRIM(doc_type_name)) = ?', [mb_strtolower($name)]);
            }
        });
        SettingsRecycleHelper::applyNotDeleted($q, 'dcs_doc_types');
        $id = (int) ($q->value('id') ?? 0);

        return $id > 0 ? $id : null;
    }

    /**
     * Enabled Forms / Logbooks options for office DRF “Type of document” radios.
     * @return list<array{slug: string, label: string, id: int}>
     */
    public static function enabledOfficeDrfTypeRadios(): array
    {
        $out = [];
        foreach (['Forms', 'Logbooks'] as $label) {
            if (! self::isOfficeDrfParentEnabled($label)) {
                continue;
            }
            $id = self::findOptInDrfParentId($label);
            if (! $id) {
                continue;
            }
            $slug = self::officeDrfParentSlug($label);
            if ($slug === null) {
                continue;
            }
            $out[] = [
                'slug' => $slug,
                'label' => $label === 'Logbooks' ? 'Logbooks' : 'Forms',
                'id' => $id,
            ];
        }

        return $out;
    }

    /**
     * Normalize posted Type of document: forms/logbooks → parent id + keep kind slug.
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function resolveOfficeDrfTypeSelection(array $data): array
    {
        $kind = strtolower(trim((string) ($data['docTypeKind'] ?? '')));
        if (! in_array($kind, ['forms', 'logbooks'], true)) {
            return $data;
        }
        $label = $kind === 'forms' ? 'Forms' : 'Logbooks';
        if (! self::isOfficeDrfParentEnabled($label)) {
            throw ValidationException::withMessages([
                'docTypeKind' => $label.' is not enabled for office DRF.',
            ]);
        }
        $parentId = self::findOptInDrfParentId($kind);
        if (! $parentId) {
            throw ValidationException::withMessages([
                'docTypeKind' => $label.' is not configured in Document Types.',
            ]);
        }
        $data['docTypeKind'] = $kind;
        $data['docTypeId'] = $parentId;
        $data['subTypeId'] = null;

        return $data;
    }

    /**
     * Active Document Types tree for office intake / Settings DRF catalog pickers.
     * @param  'all'|'internal'|'external'|null  $kindFilter  When set, only parents matching that kind.
     * @return array{parents: list<object>, childrenByParent: array<string, list<object>>, parentKind: array<string, string>}
     */
    public static function intakeDocTypeCatalog(?string $kindFilter = null, bool $drfEligibleOnly = true): array
    {
        if (! self::hasTableCached('dcs_doc_types')) {
            return ['parents' => [], 'childrenByParent' => [], 'parentKind' => []];
        }

        $parentsQ = DB::table('dcs_doc_types')->whereNull('parent_id')->orderBy('doc_type_name');
        SettingsRecycleHelper::applyNotDeleted($parentsQ, 'dcs_doc_types');
        $parents = $parentsQ->get(['id', 'doc_type_name']);

        $subsQ = DB::table('dcs_doc_types')->whereNotNull('parent_id')->orderBy('doc_type_name');
        SettingsRecycleHelper::applyNotDeleted($subsQ, 'dcs_doc_types');
        $subs = $subsQ->get(['id', 'doc_type_name', 'parent_id']);

        $parentKind = [];
        $filteredParents = [];
        foreach ($parents as $parent) {
            $name = trim((string) ($parent->doc_type_name ?? ''));
            $pid = (int) ($parent->id ?? 0);
            if ($drfEligibleOnly && ! self::isDrfEligibleDocTypeParent($name, $pid > 0 ? $pid : null)) {
                continue;
            }
            $kind = str_contains(mb_strtolower($name), 'external') ? 'external' : 'internal';
            $parentKind[(string) (int) $parent->id] = $kind;
            if ($kindFilter === 'internal' || $kindFilter === 'external') {
                if ($kind !== $kindFilter) {
                    continue;
                }
            }
            $filteredParents[] = $parent;
        }

        $allowedParentIds = collect($filteredParents)->map(fn ($p) => (int) $p->id)->all();
        $childrenByParent = [];
        foreach ($subs as $sub) {
            $pid = (int) ($sub->parent_id ?? 0);
            if ($pid < 1 || ! in_array($pid, $allowedParentIds, true)) {
                continue;
            }
            $key = (string) $pid;
            $childrenByParent[$key] ??= [];
            $childrenByParent[$key][] = $sub;
            $parentName = '';
            foreach ($filteredParents as $p) {
                if ((int) $p->id === $pid) {
                    $parentName = trim((string) ($p->doc_type_name ?? ''));
                    break;
                }
            }
            $subName = trim((string) ($sub->doc_type_name ?? ''));
            $parentKind[(string) (int) $sub->id] = str_contains(mb_strtolower($parentName.' '.$subName), 'external')
                ? 'external'
                : 'internal';
        }

        return [
            'parents' => $filteredParents,
            'childrenByParent' => $childrenByParent,
            'parentKind' => $parentKind,
        ];
    }

    /**
     * Resolve kind + normalized parent/sub ids from catalog selection.
     * @return array{doc_type_id: ?int, sub_type_id: ?int, doc_type_kind: string}
     */
    public static function resolveIntakeCatalogSelection(?int $docTypeId, ?int $subTypeId): array
    {
        $parentId = $docTypeId && $docTypeId > 0 ? $docTypeId : null;
        $childId = $subTypeId && $subTypeId > 0 ? $subTypeId : null;
        $kind = 'internal';

        if (! self::hasTableCached('dcs_doc_types')) {
            return ['doc_type_id' => $parentId, 'sub_type_id' => $childId, 'doc_type_kind' => $kind];
        }

        $label = '';
        if ($childId) {
            $child = DB::table('dcs_doc_types')->where('id', $childId)->first(['id', 'doc_type_name', 'parent_id']);
            if ($child) {
                $parentId = (int) ($child->parent_id ?? 0) ?: $parentId;
                $label = trim((string) ($child->doc_type_name ?? ''));
            } else {
                $childId = null;
            }
        }
        if ($parentId) {
            $parent = DB::table('dcs_doc_types')->where('id', $parentId)->whereNull('parent_id')->first(['id', 'doc_type_name']);
            if ($parent) {
                $label = trim((string) ($parent->doc_type_name ?? '').' '.$label);
            } else {
                $parentId = null;
                $childId = null;
            }
        }

        if (str_contains(mb_strtolower($label), 'external')) {
            $kind = 'external';
        }

        return [
            'doc_type_id' => $parentId,
            'sub_type_id' => $childId,
            'doc_type_kind' => $kind,
        ];
    }

    /**
     * Tells whether is office drf syllabi like — used for access and UI decisions.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function isOfficeDrfSyllabiLike(?int $subTypeId): bool
    {
        if (! $subTypeId || $subTypeId < 1 || ! self::hasTableCached('dcs_doc_types')) {
            return false;
        }
        $name = DB::table('dcs_doc_types')->where('id', $subTypeId)->value('doc_type_name');

        return RegisterQueryHelper::isSyllabiLikeName($name !== null ? (string) $name : null);
    }

    /**
     * Tells whether a saved office DRF row is a Syllabi or TOS/Rubrics request.
     *
     * External, Forms, Logbooks, and non-Syllabi/TOS Internal subtypes (e.g. PMP, Curriculum)
     * must never be treated as Syllabi/TOS or carry course batch items.
     */
    public static function isDrfRowSyllabiLike(?object $drf): bool
    {
        if (! $drf) {
            return false;
        }
        $kind = strtolower(trim((string) ($drf->doc_type_kind ?? '')));
        if ($kind !== '' && $kind !== 'internal') {
            return false;
        }
        $subTypeId = (int) ($drf->sub_type_id ?? 0);

        return self::isOfficeDrfSyllabiLike($subTypeId > 0 ? $subTypeId : null);
    }

    /**
     * Compact catalog for office DRF syllabi context pickers.
     *
     * @return array{
     *     colleges: list<array{college_id:int,college_name:string,college_code:string}>,
     *     programsByCollege: array<string, list<array{program_id:int,program_name:string,program_code:string}>>,
     *     coursesByProgramSemester: array<string, list<array{id:int,course_name:string,course_code:string,year_level:string,course_type:string}>>,
     *     semesters: list<array{semester_id:int,semester_name:string}>,
     *     schoolYears: list<array{school_year_id:int,school_year:string}>
     * }
     */
    /**
     * School years reserved by another *open* office DRF for the same course + sub-type.
     *
     * Registered syllabi packs are NOT treated as taken — a second faculty can still
     * submit a DRF for that course/S/Y; RFIU Proceed opens the existing registration
     * (edit + intake stamp) instead of creating a new pack.
     *
     * Key: "{college_id}:{program_id}:{semester_id}:{course_id}:{sub_type_id}" → list of school_year_id.
     * program_id 0 = institutional GE/PE/NSTP.
     *
     * @return array<string, list<int>>
     */
    public static function officeDrfSyllabiTakenSchoolYearsByCourse(?int $exceptDrfId = null): array
    {
        $taken = [];

        $push = static function (array &$map, $collegeId, $programId, $semesterId, $courseId, $schoolYearId, $subTypeId): void {
            $collegeId = (int) $collegeId;
            $programId = (int) ($programId ?? 0);
            $semesterId = (int) $semesterId;
            $courseId = (int) $courseId;
            $schoolYearId = (int) $schoolYearId;
            $subTypeId = (int) $subTypeId;
            // program_id 0 = institutional GE/PE/NSTP (no program).
            if ($collegeId < 1 || $programId < 0 || $semesterId < 1 || $courseId < 1 || $schoolYearId < 1 || $subTypeId < 1) {
                return;
            }
            $keys = [$collegeId . ':' . $programId . ':' . $semesterId . ':' . $courseId . ':' . $subTypeId];
            if ($programId > 0) {
                $keys[] = '0:' . $programId . ':' . $semesterId . ':' . $courseId . ':' . $subTypeId;
            }
            foreach ($keys as $key) {
                if (! isset($map[$key])) {
                    $map[$key] = [];
                }
                if (! in_array($schoolYearId, $map[$key], true)) {
                    $map[$key][] = $schoolYearId;
                }
            }
        };

        // Only open (unregistered) office DRFs reserve a course + school year + sub-type.
        // Already-controlled packs stay available so another faculty can request a merge stamp.
        if (
            self::hasTableCached('dcs_office_intake_drf')
            && self::hasColumnCached('dcs_office_intake_drf', 'course_id')
            && self::hasColumnCached('dcs_office_intake_drf', 'school_year_id')
        ) {
            $intake = self::openIntakeScope('dcs_office_intake_drf')
                ->whereNotNull('course_id')
                ->whereNotNull('school_year_id');
            if (self::hasColumnCached('dcs_office_intake_drf', 'sub_type_id')) {
                $intake->whereNotNull('sub_type_id');
            }
            if ($exceptDrfId && $exceptDrfId > 0) {
                $intake->where('id', '!=', $exceptDrfId);
            }
            $cols = ['id', 'college_id', 'program_id', 'semester_id', 'course_id', 'school_year_id'];
            if (self::hasColumnCached('dcs_office_intake_drf', 'sub_type_id')) {
                $cols[] = 'sub_type_id';
            }
            $batchMap = self::readDrfBatchCourseMap();
            $rows = $intake->get($cols);

            // Resolve each course's own program_id so multi-program batches (e.g. BSM + BSN)
            // mark courses under their actual program rather than only the DRF's first program_id.
            $allCourseIds = [];
            foreach ($rows as $row) {
                $drfIdKey = (string) ((int) ($row->id ?? 0));
                $batchIds = $batchMap[$drfIdKey] ?? [];
                if ($batchIds === [] && ! empty($row->course_id)) {
                    $batchIds = [(int) $row->course_id];
                }
                foreach ($batchIds as $cid) {
                    $cid = (int) $cid;
                    if ($cid > 0) {
                        $allCourseIds[$cid] = $cid;
                    }
                }
            }
            $courseProgramMap = ($allCourseIds !== [] && self::hasTableCached('dcs_program_courses'))
                ? DB::table('dcs_program_courses')
                    ->whereIn('id', array_values($allCourseIds))
                    ->pluck('program_id', 'id')
                    ->map(fn ($pid) => (int) ($pid ?? 0))
                    ->all()
                : [];

            foreach ($rows as $row) {
                $drfIdKey = (string) ((int) ($row->id ?? 0));
                $batchIds = $batchMap[$drfIdKey] ?? [];
                if ($batchIds === [] && ! empty($row->course_id)) {
                    $batchIds = [(int) $row->course_id];
                }
                foreach ($batchIds as $cid) {
                    $cid = (int) $cid;
                    $resolvedProgramId = array_key_exists($cid, $courseProgramMap)
                        ? $courseProgramMap[$cid]
                        : (int) ($row->program_id ?? 0);
                    $push(
                        $taken,
                        $row->college_id ?? 0,
                        $resolvedProgramId,
                        $row->semester_id ?? 0,
                        $cid,
                        $row->school_year_id ?? 0,
                        $row->sub_type_id ?? 0
                    );
                }
            }
        }

        // Draft registrations (in progress, not yet published) also count as "Already requested".
        if (
            self::hasTableCached('dcs_syllabi')
            && self::hasTableCached('dcs_document_requests')
            && RegisterQueryHelper::supportsDrafts()
        ) {
            $draftQ = DB::table('dcs_syllabi as s')
                ->join('dcs_document_requests as dr', 'dr.id', '=', 's.request_id')
                ->where('s.is_available', true)
                ->where('dr.is_draft', true)
                ->whereNotNull('s.course_id')
                ->whereNotNull('s.school_year_id')
                ->whereNotNull('dr.sub_type_id');
            if (self::hasColumnCached('dcs_document_requests', 'deleted_at')) {
                $draftQ->whereNull('dr.deleted_at');
            }
            foreach ($draftQ->get([
                's.college_id',
                's.program_id',
                's.semester_id',
                's.course_id',
                's.school_year_id',
                'dr.sub_type_id',
            ]) as $dRow) {
                $push(
                    $taken,
                    $dRow->college_id ?? 0,
                    $dRow->program_id ?? 0,
                    $dRow->semester_id ?? 0,
                    $dRow->course_id ?? 0,
                    $dRow->school_year_id ?? 0,
                    $dRow->sub_type_id ?? 0
                );
            }
        }

        return $taken;
    }

    /**
     * Map of course keys to school_year_id arrays that are already registered in dcs_syllabi
     * (active, non-deleted, non-draft, non-obsolete) for the same sub-type.
     *
     * @return array<string, list<int>>
     */
    public static function officeDrfSyllabiRegisteredSchoolYearsByCourse(): array
    {
        $registered = [];

        if (! self::hasTableCached('dcs_syllabi') || ! self::hasTableCached('dcs_document_requests')) {
            return $registered;
        }

        $regQ = DB::table('dcs_syllabi as s')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 's.request_id')
            ->leftJoin(
                DB::raw('(SELECT DISTINCT ON (request_id) request_id, revision_status, doc_no FROM dcs_masterlist_registration ORDER BY request_id, id DESC) as ml'),
                'ml.request_id',
                '=',
                's.request_id'
            )
            ->where('s.is_available', true)
            ->whereNotNull('s.course_id')
            ->whereNotNull('s.school_year_id')
            ->whereNotNull('dr.sub_type_id');

        if (self::hasColumnCached('dcs_document_requests', 'deleted_at')) {
            $regQ->whereNull('dr.deleted_at');
        }
        RegisterQueryHelper::applyExcludeDrafts($regQ, 'dr');
        if (self::hasColumnCached('dcs_document_requests', 'approval_status')) {
            $regQ->where(function ($q) {
                $q->whereNull('dr.approval_status')
                    ->orWhere('dr.approval_status', '!=', 'draft');
            });
        }
        if (self::hasColumnCached('dcs_masterlist_registration', 'revision_status')) {
            $regQ->where(function ($q) {
                $q->whereNull('ml.revision_status')
                    ->orWhere('ml.revision_status', '!=', 'obsolete');
            });
        }

        $rows = $regQ->get([
            's.college_id',
            's.program_id',
            's.semester_id',
            's.course_id',
            's.school_year_id',
            'dr.sub_type_id',
        ]);

        foreach ($rows as $row) {
            $collegeId = (int) ($row->college_id ?? 0);
            $programId = (int) ($row->program_id ?? 0);
            $semesterId = (int) ($row->semester_id ?? 0);
            $courseId = (int) ($row->course_id ?? 0);
            $schoolYearId = (int) ($row->school_year_id ?? 0);
            $subTypeId = (int) ($row->sub_type_id ?? 0);
            if ($collegeId < 1 || $programId < 0 || $semesterId < 1 || $courseId < 1 || $schoolYearId < 1 || $subTypeId < 1) {
                continue;
            }
            $keys = [$collegeId . ':' . $programId . ':' . $semesterId . ':' . $courseId . ':' . $subTypeId];
            if ($programId > 0) {
                $keys[] = '0:' . $programId . ':' . $semesterId . ':' . $courseId . ':' . $subTypeId;
            }
            foreach ($keys as $key) {
                if (! isset($registered[$key])) {
                    $registered[$key] = [];
                }
                if (! in_array($schoolYearId, $registered[$key], true)) {
                    $registered[$key][] = $schoolYearId;
                }
            }
        }

        return $registered;
    }

    /**
     * Whether this course + school year + sub-type is already registered in DCS.
     */
    public static function officeDrfSyllabiCourseSchoolYearRegistered(
        int $collegeId,
        int $programId,
        int $semesterId,
        int $courseId,
        int $schoolYearId,
        ?int $subTypeId = null
    ): bool {
        if ($collegeId < 1 || $programId < 0 || $semesterId < 1 || $courseId < 1 || $schoolYearId < 1) {
            return false;
        }
        $subTypeId = (int) ($subTypeId ?? 0);
        if ($subTypeId < 1) {
            return false;
        }
        $registered = self::officeDrfSyllabiRegisteredSchoolYearsByCourse();
        $collegeIds = [$collegeId];
        if ($programId > 0) {
            $collegeIds[] = 0;
            if (self::hasTableCached('dcs_programs')) {
                $ownerCollegeId = (int) (DB::table('dcs_programs')->where('id', $programId)->value('college_id') ?? 0);
                if ($ownerCollegeId > 0 && ! in_array($ownerCollegeId, $collegeIds, true)) {
                    $collegeIds[] = $ownerCollegeId;
                }
            }
        }
        foreach ($collegeIds as $cid) {
            $key = $cid . ':' . $programId . ':' . $semesterId . ':' . $courseId . ':' . $subTypeId;
            if (in_array($schoolYearId, $registered[$key] ?? [], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Map of "collegeId:programId:semesterId:courseId:subTypeId:schoolYearId"
     * to list of existing originator names (from open office DRFs & registered syllabi).
     *
     * @return array<string, list<string>>
     */
    public static function officeDrfSyllabiExistingOriginatorsByCourse(?int $exceptDrfId = null): array
    {
        $map = [];
        try {
            $pushOrig = static function (array &$target, $collegeId, $programId, $semesterId, $courseId, $subTypeId, $schoolYearId, ?string $originator): void {
            $c = (int) $collegeId;
            $p = (int) $programId;
            $sem = (int) $semesterId;
            $cid = (int) $courseId;
            $sub = (int) $subTypeId;
            $sy = (int) $schoolYearId;
            if ($c < 1 || $p < 0 || $sem < 1 || $cid < 1 || $sub < 1 || $sy < 1) {
                return;
            }
            $orig = trim((string) $originator);
            if ($orig === '') {
                $orig = 'Existing submission';
            }
            $keys = [$c . ':' . $p . ':' . $sem . ':' . $cid . ':' . $sub . ':' . $sy];
            if ($p > 0) {
                $keys[] = '0:' . $p . ':' . $sem . ':' . $cid . ':' . $sub . ':' . $sy;
            }
            $lower = mb_strtolower($orig);
            foreach ($keys as $key) {
                if (! isset($target[$key])) {
                    $target[$key] = [];
                }
                $dup = false;
                foreach ($target[$key] as $existing) {
                    if (mb_strtolower($existing) === $lower) {
                        $dup = true;
                        break;
                    }
                }
                if (! $dup) {
                    $target[$key][] = $orig;
                }
            }
        };

        // 1. Open office DRF intake (single + batch items)
        if (
            self::hasTableCached('dcs_office_intake_drf')
            && self::hasColumnCached('dcs_office_intake_drf', 'course_id')
            && self::hasColumnCached('dcs_office_intake_drf', 'school_year_id')
        ) {
            $intakeQ = self::openIntakeScope('dcs_office_intake_drf')
                ->whereNotNull('college_id')
                ->whereNotNull('semester_id')
                ->whereNotNull('school_year_id');
            $hasSubTypeCol = self::hasColumnCached('dcs_office_intake_drf', 'sub_type_id');
            if ($hasSubTypeCol) {
                $intakeQ->whereNotNull('sub_type_id');
            }
            if ($exceptDrfId !== null && $exceptDrfId > 0) {
                $intakeQ->where('id', '!=', $exceptDrfId);
            }
            $drfCols = ['id', 'college_id', 'program_id', 'semester_id', 'course_id', 'school_year_id'];
            if ($hasSubTypeCol) {
                $drfCols[] = 'sub_type_id';
            }
            $hasDrfOrigCol = self::hasColumnCached('dcs_office_intake_drf', 'originator_name');
            if ($hasDrfOrigCol) {
                $drfCols[] = 'originator_name';
            }
            $drfRows = $intakeQ->get($drfCols);

            $drfIds = $drfRows->pluck('id')->map(fn ($v) => (int) $v)->all();
            $drfOrigMap = [];
            if ($drfIds !== [] && self::hasTableCached('dcs_office_drf_originators') && self::hasTableCached('dcs_originators')) {
                $oRows = DB::table('dcs_office_drf_originators as j')
                    ->join('dcs_originators as og', 'og.id', '=', 'j.originator_id')
                    ->whereIn('j.office_intake_drf_id', $drfIds)
                    ->orderBy('j.id')
                    ->get(['j.office_intake_drf_id', 'og.originator_name']);
                foreach ($oRows as $oRow) {
                    $did = (int) $oRow->office_intake_drf_id;
                    $nm = trim((string) ($oRow->originator_name ?? ''));
                    if ($nm !== '') {
                        $drfOrigMap[$did][] = $nm;
                    }
                }
            }

            $batchByDrf = [];
            if ($drfIds !== [] && self::hasTableCached('dcs_office_drf_batch_items')) {
                $bRows = DB::table('dcs_office_drf_batch_items')
                    ->whereIn('office_intake_drf_id', $drfIds)
                    ->get(['office_intake_drf_id', 'course_id', 'originator_name']);
                foreach ($bRows as $bRow) {
                    $batchByDrf[(int) $bRow->office_intake_drf_id][] = $bRow;
                }
            }

            $allCids = [];
            foreach ($drfRows as $r) {
                if (! empty($r->course_id)) {
                    $allCids[(int) $r->course_id] = (int) $r->course_id;
                }
                foreach ($batchByDrf[(int) $r->id] ?? [] as $bi) {
                    if (! empty($bi->course_id)) {
                        $allCids[(int) $bi->course_id] = (int) $bi->course_id;
                    }
                }
            }
            $courseProgMap = ($allCids !== [] && self::hasTableCached('dcs_program_courses'))
                ? DB::table('dcs_program_courses')->whereIn('id', array_values($allCids))->pluck('program_id', 'id')->map(fn ($v) => (int) $v)->all()
                : [];

            foreach ($drfRows as $r) {
                $did = (int) $r->id;
                $drfFallbackOrig = ! empty($drfOrigMap[$did])
                    ? implode(', ', $drfOrigMap[$did])
                    : ($hasDrfOrigCol ? trim((string) ($r->originator_name ?? '')) : '');
                $subTypeVal = $hasSubTypeCol ? ($r->sub_type_id ?? 0) : 0;
                $items = $batchByDrf[$did] ?? [];
                if ($items !== []) {
                    foreach ($items as $bi) {
                        $cid = (int) ($bi->course_id ?? 0);
                        $pid = $courseProgMap[$cid] ?? (int) ($r->program_id ?? 0);
                        $orig = trim((string) ($bi->originator_name ?? '')) ?: $drfFallbackOrig;
                        $pushOrig($map, $r->college_id, $pid, $r->semester_id, $cid, $subTypeVal, $r->school_year_id, $orig);
                    }
                } elseif (! empty($r->course_id)) {
                    $cid = (int) $r->course_id;
                    $pid = $courseProgMap[$cid] ?? (int) ($r->program_id ?? 0);
                    $pushOrig($map, $r->college_id, $pid, $r->semester_id, $cid, $subTypeVal, $r->school_year_id, $drfFallbackOrig);
                }
            }
        }

        // 2. Registered syllabi in dcs_syllabi
        if (self::hasTableCached('dcs_syllabi') && self::hasTableCached('dcs_document_requests')) {
            $regQ = DB::table('dcs_syllabi as s')
                ->join('dcs_document_requests as dr', 'dr.id', '=', 's.request_id')
                ->leftJoin(
                    DB::raw('(SELECT DISTINCT ON (request_id) request_id, revision_status FROM dcs_masterlist_registration ORDER BY request_id, id DESC) as ml'),
                    'ml.request_id',
                    '=',
                    's.request_id'
                )
                ->where('s.is_available', true)
                ->whereNotNull('s.course_id')
                ->whereNotNull('s.school_year_id')
                ->whereNotNull('dr.sub_type_id');
            if (self::hasColumnCached('dcs_document_requests', 'deleted_at')) {
                $regQ->whereNull('dr.deleted_at');
            }
            if (RegisterQueryHelper::supportsDrafts()) {
                $regQ->where(function ($w) {
                    $w->where('dr.is_draft', false)->orWhereNull('dr.is_draft');
                });
            }
            $regQ->where(function ($w) {
                $w->whereNull('ml.revision_status')
                    ->orWhereRaw("LOWER(TRIM(ml.revision_status)) NOT IN ('obsolete', 'archived', 'superseded')");
            });

            $regCols = ['s.id as syllabi_id', 's.request_id', 's.college_id', 's.program_id', 's.semester_id', 's.course_id', 's.school_year_id', 'dr.sub_type_id'];
            $hasDrOrig = self::hasColumnCached('dcs_document_requests', 'originator_name');
            if ($hasDrOrig) {
                $regCols[] = 'dr.originator_name';
            }
            $regRows = $regQ->get($regCols);

            // Per-course faculty names from dcs_syllabi_drf -> dcs_faculties (primary source for Syllabi/TOS).
            $sylFacMap = [];
            $sylIds = $regRows->pluck('syllabi_id')->unique()->filter()->map(fn ($v) => (int) $v)->values()->all();
            if ($sylIds !== [] && self::hasTableCached('dcs_syllabi_drf') && self::hasTableCached('dcs_faculties')) {
                $fRows = DB::table('dcs_syllabi_drf as sdf')
                    ->join('dcs_faculties as f', 'f.id', '=', 'sdf.faculty_id')
                    ->whereIn('sdf.syllabi_id', $sylIds)
                    ->orderBy('sdf.id')
                    ->get(['sdf.syllabi_id', 'f.faculty_name']);
                foreach ($fRows as $fRow) {
                    $sidKey = (int) ($fRow->syllabi_id ?? 0);
                    $fn = trim((string) ($fRow->faculty_name ?? ''));
                    if ($sidKey > 0 && $fn !== '') {
                        $sylFacMap[$sidKey][] = $fn;
                    }
                }
            }

            $reqOrigMap = [];
            $reqIds = $regRows->pluck('request_id')->unique()->filter()->values()->all();
            if ($reqIds !== [] && self::hasTableCached('dcs_request_originators')) {
                if (self::hasColumnCached('dcs_request_originators', 'originator_id') && self::hasTableCached('dcs_originators')) {
                    $oRows = DB::table('dcs_request_originators as j')
                        ->join('dcs_originators as og', 'og.id', '=', 'j.originator_id')
                        ->whereIn('j.request_id', $reqIds)
                        ->orderBy('j.id')
                        ->get(['j.request_id', 'og.originator_name']);
                } elseif (self::hasColumnCached('dcs_request_originators', 'originator_name')) {
                    $oRows = DB::table('dcs_request_originators')
                        ->whereIn('request_id', $reqIds)
                        ->orderBy('id')
                        ->get(['request_id', 'originator_name']);
                } else {
                    $oRows = collect();
                }
                foreach ($oRows as $oRow) {
                    $rid = (int) $oRow->request_id;
                    $nm = trim((string) ($oRow->originator_name ?? ''));
                    if ($nm !== '') {
                        $reqOrigMap[$rid][] = $nm;
                    }
                }
            }

            foreach ($regRows as $row) {
                $sidKey = (int) ($row->syllabi_id ?? 0);
                $facNames = $sylFacMap[$sidKey] ?? [];
                if ($facNames !== []) {
                    foreach ($facNames as $fn) {
                        $pushOrig($map, $row->college_id, $row->program_id, $row->semester_id, $row->course_id, $row->sub_type_id, $row->school_year_id, $fn);
                    }
                    continue;
                }
                $rid = (int) ($row->request_id ?? 0);
                $orig = ! empty($reqOrigMap[$rid])
                    ? implode(', ', $reqOrigMap[$rid])
                    : ($hasDrOrig ? trim((string) ($row->originator_name ?? '')) : '');
                $pushOrig($map, $row->college_id, $row->program_id, $row->semester_id, $row->course_id, $row->sub_type_id, $row->school_year_id, $orig);
            }
        }
        } catch (\Throwable $e) {
            report($e);
        }

        return $map;
    }

    private static function drfBatchCoursesPath(): string
    {
        $dir = storage_path('app/private');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir . DIRECTORY_SEPARATOR . 'dcs_drf_batch_courses.json';
    }

    /**
     * @return array<string, list<int>>
     */
    private static function readDrfBatchCourseMap(): array
    {
        if (self::hasTableCached('dcs_office_drf_batch_items')) {
            $out = [];
            $rows = DB::table('dcs_office_drf_batch_items')
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(['office_intake_drf_id', 'course_id']);
            foreach ($rows as $r) {
                $k = (string) ((int) $r->office_intake_drf_id);
                $cid = (int) $r->course_id;
                if ($cid > 0) {
                    $out[$k][] = $cid;
                }
            }

            return $out;
        }

        $path = self::drfBatchCoursesPath();
        if (! is_file($path)) {
            return [];
        }
        $raw = @file_get_contents($path);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;
        if (! is_array($decoded)) {
            return [];
        }
        $out = [];
        foreach ($decoded as $k => $vals) {
            if (! is_array($vals)) {
                continue;
            }
            $ids = array_values(array_unique(array_filter(array_map('intval', $vals), fn ($v) => $v > 0)));
            if ($ids !== []) {
                $out[(string) $k] = $ids;
            }
        }

        return $out;
    }

    /**
     * Persists multiple course IDs for a Batch-mode Syllabi/TOS DRF.
     *
     * @param  list<int|string>  $courseIds
     */
    public static function saveDrfBatchCourseIds(int $drfId, array $courseIds): void
    {
        if ($drfId < 1) {
            return;
        }
        if (self::hasTableCached('dcs_office_drf_batch_items')) {
            // Persisted directly via saveDrfBatchItems() in the 3NF dcs_office_drf_batch_items table.
            return;
        }
        $clean = array_values(array_unique(array_filter(array_map('intval', $courseIds), fn ($v) => $v > 0)));
        $map = self::readDrfBatchCourseMap();
        $key = (string) $drfId;
        if (count($clean) > 1) {
            $map[$key] = $clean;
        } else {
            unset($map[$key]);
        }
        $json = json_encode($map, JSON_PRETTY_PRINT);
        if ($json !== false) {
            @file_put_contents(self::drfBatchCoursesPath(), $json, LOCK_EX);
        }
    }

    /**
     * Returns all course IDs attached to a Batch-mode Syllabi/TOS DRF (empty if single-course or non-Syllabi/TOS).
     *
     * @return list<int>
     */
    public static function drfBatchCourseIds(int $drfId, ?object $drf = null): array
    {
        if ($drfId < 1) {
            return [];
        }
        $row = $drf ?? self::findOfficeDrf($drfId);
        if (! self::isDrfRowSyllabiLike($row)) {
            return [];
        }
        if (self::hasTableCached('dcs_office_drf_batch_items')) {
            return DB::table('dcs_office_drf_batch_items')
                ->where('office_intake_drf_id', $drfId)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->pluck('course_id')
                ->map(fn ($v) => (int) $v)
                ->filter(fn ($v) => $v > 0)
                ->values()
                ->all();
        }
        $map = self::readDrfBatchCourseMap();

        return $map[(string) $drfId] ?? [];
    }

    private static function drfBatchItemsPath(): string
    {
        $dir = storage_path('app/private');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir . DIRECTORY_SEPARATOR . 'dcs_drf_batch_items.json';
    }

    /**
     * @return array<string, list<array{course_id:int,drfTitle:string,originatorName:string,descriptionReason:string}>>
     */
    private static function readDrfBatchItemsMap(): array
    {
        $path = self::drfBatchItemsPath();
        if (! is_file($path)) {
            return [];
        }
        $raw = @file_get_contents($path);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Persists individual per-course DRF payloads (title, originator, description) for a Batch DRF request.
     *
     * @param  list<array<string, mixed>>  $items
     */
    public static function saveDrfBatchItems(int $drfId, array $items): void
    {
        if ($drfId < 1) {
            return;
        }
        $clean = [];
        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }
            $cid = (int) ($item['course_id'] ?? 0);
            if ($cid < 1) {
                continue;
            }
            $clean[] = [
                'course_id' => $cid,
                'drfTitle' => trim((string) ($item['drfTitle'] ?? '')),
                'originatorName' => trim((string) ($item['originatorName'] ?? '')),
                'descriptionReason' => trim((string) ($item['descriptionReason'] ?? '')),
            ];
        }

        if (self::hasTableCached('dcs_office_drf_batch_items')) {
            DB::table('dcs_office_drf_batch_items')->where('office_intake_drf_id', $drfId)->delete();
            if (count($clean) > 1) {
                // Allow multiple faculty rows for the same course_id inside one batch DRF.
                $uniqueCids = array_unique(array_column($clean, 'course_id'));
                if (count($uniqueCids) < count($clean)) {
                    try {
                        DB::statement('ALTER TABLE dcs_office_drf_batch_items DROP CONSTRAINT IF EXISTS dcs_drf_batch_items_drf_course_uq');
                    } catch (\Throwable) {
                        // ignore if already dropped or unsupported driver
                    }
                }
                $now = now();
                foreach ($clean as $idx => $row) {
                    DB::table('dcs_office_drf_batch_items')->insert([
                        'office_intake_drf_id' => $drfId,
                        'course_id' => $row['course_id'],
                        'doc_title' => mb_substr($row['drfTitle'], 0, 500),
                        'originator_name' => mb_substr($row['originatorName'], 0, 500) ?: null,
                        'description_reason' => $row['descriptionReason'] !== '' ? $row['descriptionReason'] : null,
                        'sort_order' => $idx + 1,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
            }
            // Also prune any stale legacy JSON entry for this DRF ID.
            $legacyPath = self::drfBatchItemsPath();
            if (is_file($legacyPath)) {
                $legacyMap = self::readDrfBatchItemsMap();
                $legacyKey = (string) $drfId;
                if (array_key_exists($legacyKey, $legacyMap)) {
                    unset($legacyMap[$legacyKey]);
                    $json = json_encode($legacyMap, JSON_PRETTY_PRINT);
                    if ($json !== false) {
                        @file_put_contents($legacyPath, $json, LOCK_EX);
                    }
                }
            }

            return;
        }

        $map = self::readDrfBatchItemsMap();
        $key = (string) $drfId;
        if (count($clean) > 1) {
            $map[$key] = $clean;
        } else {
            unset($map[$key]);
        }
        $json = json_encode($map, JSON_PRETTY_PRINT);
        if ($json !== false) {
            @file_put_contents(self::drfBatchItemsPath(), $json, LOCK_EX);
        }
    }

    /**
     * Returns per-course DRF items for a saved Batch Syllabi/TOS DRF request (empty if single-course or non-Syllabi/TOS).
     *
     * @return list<array{course_id:int,drfTitle:string,originatorName:string,descriptionReason:string}>
     */
    public static function drfBatchItems(int $drfId, ?object $drf = null): array
    {
        if ($drfId < 1) {
            return [];
        }
        $row = $drf ?? self::findOfficeDrf($drfId);
        if (! self::isDrfRowSyllabiLike($row)) {
            return [];
        }
        if (self::hasTableCached('dcs_office_drf_batch_items')) {
            $fallbackDesc = trim((string) ($row->description_reason ?? ''));

            return DB::table('dcs_office_drf_batch_items')
                ->where('office_intake_drf_id', $drfId)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get(['course_id', 'doc_title', 'originator_name', 'description_reason'])
                ->map(fn ($r) => [
                    'course_id' => (int) $r->course_id,
                    'drfTitle' => trim((string) ($r->doc_title ?? '')),
                    'originatorName' => trim((string) ($r->originator_name ?? '')),
                    'descriptionReason' => trim((string) ($r->description_reason ?? '')) ?: $fallbackDesc,
                ])
                ->values()
                ->all();
        }
        $map = self::readDrfBatchItemsMap();
        $rows = $map[(string) $drfId] ?? [];

        return is_array($rows) ? array_values($rows) : [];
    }

    /**
     * Packs office codes into DRF "Distribute document to" grid cells in tiered order:
     * 1) 1 office per cell if all fit (<= capacity).
     * 2) Up to 2 offices per cell (only combining when both fit cleanly without cutoff).
     * 3) Up to 3+ offices per cell (greedy up to maxUnits).
     * 4) Overflow to attach sheet only when all cells are full and offices still remain.
     *
     * @param  list<string>  $codes
     * @return array{cells: list<string>, overflow: bool}
     */
    public static function packDistributeGridCells(array $codes, int $capacity = 24, float $maxUnits = 14.5): array
    {
        $capacity = max(1, $capacity);
        $clean = array_values(array_filter(array_map(fn ($v) => trim((string) $v), $codes), fn ($v) => $v !== ''));
        if ($clean === []) {
            return ['cells' => array_fill(0, $capacity, ''), 'overflow' => false];
        }

        // Tier 1: exact 1-per-cell when all offices fit in individual cells (<= 24).
        if (count($clean) <= $capacity) {
            return [
                'cells' => array_pad($clean, $capacity, ''),
                'overflow' => false,
            ];
        }

        $measure = static function (string $text): float {
            $units = 0.0;
            $len = mb_strlen($text);
            for ($i = 0; $i < $len; $i++) {
                $ch = mb_substr($text, $i, 1);
                if ($ch === ' ' || $ch === ',' || $ch === '.' || $ch === '-' || $ch === '/') {
                    $units += 0.48;
                } elseif (str_contains('MWGOQDHNU', $ch)) {
                    $units += 1.15;
                } elseif (str_contains('IJL1ijltfr', $ch)) {
                    $units += 0.55;
                } elseif (ctype_upper($ch)) {
                    $units += 1.02;
                } else {
                    $units += 0.80;
                }
            }

            return $units;
        };

        $tryPack = static function (int $maxPerCell) use ($clean, $capacity, $maxUnits, $measure): array {
            $cells = [];
            $total = count($clean);
            $idx = 0;
            $overflow = false;

            while ($idx < $total) {
                if (count($cells) >= $capacity) {
                    $overflow = true;
                    break;
                }
                $current = $clean[$idx++];
                $countInCell = 1;
                $cellsLeftAfter = $capacity - 1 - count($cells);

                // Only combine extra office codes into this cell when remaining offices
                // still exceed the remaining empty cells (e.g. 28 offices -> 20 x 1 + 4 x 2).
                while (
                    $idx < $total
                    && ($total - $idx) > $cellsLeftAfter
                    && $countInCell < $maxPerCell
                ) {
                    $candidate = $current . ', ' . $clean[$idx];
                    if ($measure($candidate) <= $maxUnits) {
                        $current = $candidate;
                        $countInCell++;
                        $idx++;
                    } else {
                        break;
                    }
                }
                $cells[] = $current;
            }

            return [
                'cells' => array_pad(array_slice($cells, 0, $capacity), $capacity, ''),
                'overflow' => $overflow,
            ];
        };

        // Tier 2: fill all 24 cells with 1 per cell + only as many 2-per-cell as needed.
        $twoPerCell = $tryPack(2);
        if (! $twoPerCell['overflow']) {
            return $twoPerCell;
        }

        // Tier 3: allow up to 3 per cell, then unlimited (up to maxUnits).
        $threePerCell = $tryPack(3);
        if (! $threePerCell['overflow']) {
            return $threePerCell;
        }

        return $tryPack(99);
    }

    private static function intakeReviewLinksPath(): string
    {
        $dir = storage_path('app/private');
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        return $dir . DIRECTORY_SEPARATOR . 'dcs_intake_review_links.json';
    }

    /**
     * @return array<string, string>
     */
    private static function readIntakeReviewLinksMap(): array
    {
        $path = self::intakeReviewLinksPath();
        if (! is_file($path)) {
            return [];
        }
        $raw = @file_get_contents($path);
        $decoded = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Persists an optional document review link attached to an office DRF or DCN submission.
     */
    public static function saveIntakeReviewLink(string $type, int $id, ?string $url): void
    {
        $type = strtolower(trim($type));
        if (! in_array($type, ['drf', 'dcn'], true) || $id < 1) {
            return;
        }
        $clean = trim((string) $url);
        if ($clean !== '' && ! preg_match('#^https?://#i', $clean)) {
            $clean = 'https://' . $clean;
        }
        $table = $type === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
        if (self::hasTableCached($table) && self::hasColumnCached($table, 'review_document_link')) {
            DB::table($table)->where('id', $id)->update([
                'review_document_link' => $clean !== '' ? mb_substr($clean, 0, 2000) : null,
            ]);

            return;
        }
        $map = self::readIntakeReviewLinksMap();
        $key = $type . ':' . $id;
        if ($clean !== '') {
            $map[$key] = mb_substr($clean, 0, 2000);
        } else {
            unset($map[$key]);
        }
        $json = json_encode($map, JSON_PRETTY_PRINT);
        if ($json !== false) {
            @file_put_contents(self::intakeReviewLinksPath(), $json, LOCK_EX);
        }
    }

    /**
     * Returns the optional document review link attached to an office DRF or DCN (empty string if none).
     */
    public static function intakeReviewLink(string $type, int $id): string
    {
        $type = strtolower(trim($type));
        if (! in_array($type, ['drf', 'dcn'], true) || $id < 1) {
            return '';
        }
        $table = $type === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
        if (self::hasTableCached($table) && self::hasColumnCached($table, 'review_document_link')) {
            return trim((string) (DB::table($table)->where('id', $id)->value('review_document_link') ?? ''));
        }
        $map = self::readIntakeReviewLinksMap();

        return trim((string) ($map[$type . ':' . $id] ?? ''));
    }

    /**
     * Escapes plain text safely and converts any http(s) URLs inside it into clickable links,
     * even when surrounded by words, phrases, or spaces (e.g. "Please see attached https://...").
     */
    public static function linkifyHtml(?string $text): string
    {
        $raw = (string) $text;
        if ($raw === '') {
            return '';
        }
        $escaped = e($raw);
        $linked = preg_replace_callback(
            '#\bhttps?://[^\s<>"\']+#i',
            static function (array $m): string {
                $url = $m[0];
                $trail = '';
                while ($url !== '' && preg_match('/[.,;:!?)]$/', $url)) {
                    $trail = substr($url, -1) . $trail;
                    $url = substr($url, 0, -1);
                }
                if ($url === '') {
                    return $m[0];
                }

                return '<a href="' . $url . '" target="_blank" rel="noopener noreferrer" style="color:#0d2a7a;text-decoration:underline;word-break:break-all;font-weight:600;">' . $url . '</a>' . $trail;
            },
            $escaped
        );

        return nl2br($linked ?? $escaped);
    }

    /**
     * Helper used for office drf syllabi catalog.
     */
    public static function officeDrfSyllabiCatalog(?int $exceptDrfId = null): array
    {
        if ($exceptDrfId === null) {
            return self::rememberOfficeInventory(
                'drf_syllabi_catalog',
                fn () => self::buildOfficeDrfSyllabiCatalog(null),
                45
            );
        }

        return self::buildOfficeDrfSyllabiCatalog($exceptDrfId);
    }

    private static function buildOfficeDrfSyllabiCatalog(?int $exceptDrfId = null): array
    {
        $full = RegisterQueryHelper::jsCatalog();
        $hasCourseSchoolYear = self::hasColumnCached('dcs_program_courses', 'school_year_id');
        $hasCourseCurriculum = self::hasColumnCached('dcs_program_courses', 'curriculum_id');
        $courses = [];
        foreach (($full['coursesByProgramSemester'] ?? []) as $key => $rows) {
            $filtered = [];
            foreach ((array) $rows as $row) {
                $year = trim((string) ($row['year_level'] ?? ''));
                $type = trim((string) ($row['course_type'] ?? ''));
                if ($year === '' || $type === '') {
                    continue;
                }
                $currId = (int) ($row['curriculum_id'] ?? 0);
                if ($hasCourseCurriculum && $currId > 0) {
                    $filtered[] = $row;
                    continue;
                }
                if ($hasCourseSchoolYear && (int) ($row['school_year_id'] ?? 0) < 1) {
                    continue;
                }
                $filtered[] = $row;
            }
            if ($filtered !== []) {
                usort($filtered, static function (array $a, array $b): int {
                    $codeCmp = strcmp(
                        (string) ($a['course_code'] ?? ''),
                        (string) ($b['course_code'] ?? '')
                    );
                    if ($codeCmp !== 0) {
                        return $codeCmp;
                    }

                    return strcmp((string) ($a['course_name'] ?? ''), (string) ($b['course_name'] ?? ''));
                });
                $courses[$key] = $filtered;
            }
        }
        $shared = [];
        foreach (($full['coursesBySharedSemester'] ?? []) as $key => $rows) {
            $filtered = [];
            foreach ((array) $rows as $row) {
                $year = trim((string) ($row['year_level'] ?? ''));
                $type = trim((string) ($row['course_type'] ?? ''));
                if ($year === '' || $type === '') {
                    continue;
                }
                $filtered[] = $row;
            }
            if ($filtered !== []) {
                $shared[$key] = $filtered;
            }
        }

        $reqOfficeName = '';
        $reqOfficeId = (int) (RegisterQueryHelper::currentOfficeId() ?? 0);
        if ($reqOfficeId > 0) {
            $offTbl = self::signatoryOfficeTable();
            if ($offTbl) {
                $reqOfficeName = trim((string) (DB::table($offTbl)->where('id', $reqOfficeId)->value('office_name') ?? ''));
            }
        }

        $allowedCourseTypesByCollege = [];
        foreach (($full['colleges'] ?? []) as $colRow) {
            $cIdTmp = (int) (is_array($colRow) ? ($colRow['college_id'] ?? $colRow['id'] ?? 0) : ($colRow->college_id ?? $colRow->id ?? 0));
            if ($cIdTmp > 0) {
                $allowedCourseTypesByCollege[(string) $cIdTmp] = \App\Services\DcsGovernanceService::allowedCourseTypesForCollege($cIdTmp);
            }
        }

        return [
            'requestingOfficeName' => $reqOfficeName,
            'colleges' => $full['colleges'] ?? [],
            'allowedCourseTypesByCollege' => $allowedCourseTypesByCollege,
            'selfContainedCollegeIds' => \App\Services\DcsGovernanceService::selfContainedCollegeIds(),
            'programsByCollege' => $full['programsByCollege'] ?? [],
            'curriculaByProgram' => $full['curriculaByProgram'] ?? [],
            'coursesByProgramSemester' => $courses,
            'coursesBySharedSemester' => $shared,
            'semesters' => $full['semesters'] ?? [],
            // Offer all configured school years on office Syllabi/TOS DRF.
            'schoolYears' => self::officeDrfActiveSchoolYears($exceptDrfId),
            'takenSchoolYearsByCourse' => self::officeDrfSyllabiTakenSchoolYearsByCourse($exceptDrfId),
            'registeredSchoolYearsByCourse' => self::officeDrfSyllabiRegisteredSchoolYearsByCourse(),
            'existingOriginatorsByCourse' => self::officeDrfSyllabiExistingOriginatorsByCourse($exceptDrfId),
            'registeredContexts' => self::officeDrfRegisteredSyllabiContexts(),
        ];
    }

    /**
     * Map of "{college_id}:{semester_id}:{course_type_lower}:{sub_type_id}" to registered school years
     * so New DRF can detect when an earlier S/Y is already registered and direct the user to Recurring DRF.
     *
     * @return array<string, list<array{school_year_id:int,school_year:string,start_year:int}>>
     */
    public static function officeDrfRegisteredSyllabiContexts(): array
    {
        $map = [];
        if (
            ! self::hasTableCached('dcs_syllabi')
            || ! self::hasTableCached('dcs_document_requests')
            || ! self::hasTableCached('dcs_school_years')
            || ! self::hasColumnCached('dcs_program_courses', 'course_type')
        ) {
            return $map;
        }

        $q = DB::table('dcs_syllabi as s')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 's.request_id')
            ->join('dcs_school_years as sy', 'sy.id', '=', 's.school_year_id')
            ->leftJoin('dcs_program_courses as pc', 'pc.id', '=', 's.course_id')
            ->leftJoin('dcs_programs as p', 'p.id', '=', 's.program_id')
            ->leftJoin(
                DB::raw('(SELECT DISTINCT ON (request_id) request_id, revision_status, doc_no FROM dcs_masterlist_registration ORDER BY request_id, id DESC) as ml'),
                'ml.request_id',
                '=',
                's.request_id'
            )
            ->where('s.is_available', true)
            ->whereNotNull('s.college_id')
            ->whereNotNull('s.semester_id')
            ->whereNotNull('s.school_year_id')
            ->whereNotNull('dr.sub_type_id')
            ->whereNotNull('pc.course_type');

        if (self::hasColumnCached('dcs_document_requests', 'deleted_at')) {
            $q->whereNull('dr.deleted_at');
        }
        RegisterQueryHelper::applyExcludeDrafts($q, 'dr');
        if (self::hasColumnCached('dcs_masterlist_registration', 'revision_status')) {
            $q->where(function ($inner) {
                $inner->whereNull('ml.revision_status')
                    ->orWhere('ml.revision_status', '!=', 'obsolete');
            });
        }

        $rows = $q->orderByDesc('dr.id')->get([
            's.college_id',
            'p.college_id as program_college_id',
            's.semester_id',
            's.school_year_id',
            'sy.school_year',
            'pc.course_type',
            'dr.sub_type_id',
            'dr.id as request_id',
            'ml.doc_no as document_no',
        ]);

        foreach ($rows as $row) {
            $cid = (int) ($row->college_id ?? 0);
            $progCid = (int) ($row->program_college_id ?? 0);
            $sid = (int) ($row->semester_id ?? 0);
            $syId = (int) ($row->school_year_id ?? 0);
            $subId = (int) ($row->sub_type_id ?? 0);
            $ct = mb_strtolower(trim((string) ($row->course_type ?? '')));
            $syLabel = trim((string) ($row->school_year ?? ''));
            $range = RegisterQueryHelper::parseSchoolYearRange($syLabel);
            if ($cid < 1 || $sid < 1 || $syId < 1 || $subId < 1 || $ct === '' || $range === null) {
                continue;
            }
            $cids = [$cid];
            if ($progCid > 0 && $progCid !== $cid) {
                $cids[] = $progCid;
            }
            foreach ($cids as $keyCid) {
                $key = $keyCid . ':' . $sid . ':' . $ct . ':' . $subId;
                if (! isset($map[$key])) {
                    $map[$key] = [];
                }
                $already = false;
                foreach ($map[$key] as $existing) {
                    if ($existing['school_year_id'] === $syId) {
                        $already = true;
                        break;
                    }
                }
                if (! $already) {
                    $map[$key][] = [
                        'school_year_id' => $syId,
                        'school_year' => $syLabel,
                        'start_year' => $range[0],
                        'request_id' => (int) ($row->request_id ?? 0),
                        'document_no' => trim((string) ($row->document_no ?? '')),
                    ];
                }
            }
        }

        return $map;
    }

    /**
     * School years offered on office Syllabi/TOS DRF: all non-deleted school years.
     *
     * @return list<array{school_year_id:int,school_year:string}>
     */
    public static function officeDrfActiveSchoolYears(?int $exceptDrfId = null): array
    {
        if (! self::hasTableCached('dcs_school_years')) {
            return [];
        }

        $q = DB::table('dcs_school_years')->orderBy('school_year');
        SettingsRecycleHelper::applyNotDeleted($q, 'dcs_school_years');
        $rows = $q->get(['id', 'school_year']);

        return $rows
            ->unique('id')
            ->sortBy('school_year')
            ->values()
            ->map(fn ($y) => [
                'school_year_id' => (int) $y->id,
                'school_year' => (string) $y->school_year,
            ])
            ->all();
    }

    /**
     * Whether this course + school year is reserved by another open office DRF
     * for the same sub-type (registered packs do not block a new request).
     */
    public static function officeDrfSyllabiCourseSchoolYearTaken(
        int $collegeId,
        int $programId,
        int $semesterId,
        int $courseId,
        int $schoolYearId,
        ?int $exceptDrfId = null,
        ?int $subTypeId = null
    ): bool {
        // program_id 0 = institutional GE/PE/NSTP.
        if ($collegeId < 1 || $programId < 0 || $semesterId < 1 || $courseId < 1 || $schoolYearId < 1) {
            return false;
        }
        $subTypeId = (int) ($subTypeId ?? 0);
        if ($subTypeId < 1) {
            return false;
        }
        $taken = self::officeDrfSyllabiTakenSchoolYearsByCourse($exceptDrfId);
        $collegeIds = [$collegeId];
        if ($programId > 0) {
            $collegeIds[] = 0;
            if (self::hasTableCached('dcs_programs')) {
                $ownerCollegeId = (int) (DB::table('dcs_programs')->where('id', $programId)->value('college_id') ?? 0);
                if ($ownerCollegeId > 0 && ! in_array($ownerCollegeId, $collegeIds, true)) {
                    $collegeIds[] = $ownerCollegeId;
                }
            }
        }
        foreach ($collegeIds as $cid) {
            $key = $cid . ':' . $programId . ':' . $semesterId . ':' . $courseId . ':' . $subTypeId;
            if (in_array($schoolYearId, $taken[$key] ?? [], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Helper used for office drf syllabi connector.
     */
    public static function officeDrfSyllabiConnector(?int $subTypeId): string
    {
        if (! $subTypeId || $subTypeId < 1 || ! self::hasTableCached('dcs_doc_types')) {
            return 'syllabus';
        }
        $name = mb_strtolower(trim((string) DB::table('dcs_doc_types')->where('id', $subTypeId)->value('doc_type_name')));
        if (str_contains($name, 'tos') || str_contains($name, 'rubric')) {
            return 'TOS/Rubrics';
        }

        return 'syllabus';
    }

    /**
     * Builds or formats data for build office drf syllabi title.
     */
    public static function buildOfficeDrfSyllabiTitle(
        string $college,
        string $program,
        string $course,
        string $semester,
        string $schoolYear,
        string $connector = 'syllabus',
        ?string $courseType = null
    ): string {
        $college = trim($college);
        $program = trim($program);
        $course = trim($course);
        $semester = trim($semester);
        $schoolYear = trim($schoolYear);
        $connector = trim(rtrim(trim($connector), ',')) !== '' ? trim(rtrim(trim($connector), ',')) : 'syllabus';
        $shared = CourseTypeRules::isSharedType($courseType);
        if ($college === '' || $course === '' || $semester === '' || $schoolYear === '') {
            return '';
        }
        if (! $shared && $program === '') {
            return '';
        }
        $sy = preg_replace('/^\s*s\/?y\s*/i', '', $schoolYear) ?: $schoolYear;
        $for = $shared ? $college : $program;

        return $college.' '.$connector.' for '.$for.' in '.$course.', '.$semester.', S/Y '.$sy;
    }

    /**
     * college_id:?int,program_id:?int,course_id:?int,semester_id:?int,school_year_id:?int,is_syllabi:bool
     * }
     * @param  array<string, mixed>  $data
     * @return array{
     */
    public static function resolveOfficeDrfSyllabiContext(array $data, ?int $subTypeId, ?int $exceptDrfId = null): array
    {
        $empty = [
            'college_id' => null,
            'program_id' => null,
            'course_id' => null,
            'course_ids' => [],
            'semester_id' => null,
            'school_year_id' => null,
            'is_syllabi' => false,
        ];
        if (! self::isOfficeDrfSyllabiLike($subTypeId)) {
            return $empty;
        }

        $collegeId = (int) ($data['collegeId'] ?? $data['college_id'] ?? 0);
        $collegeIds = [];
        if (! empty($data['collegeIds']) && is_array($data['collegeIds'])) {
            $collegeIds = array_values(array_unique(array_filter(
                array_map('intval', $data['collegeIds']),
                fn ($id) => $id > 0
            )));
        }
        if ($collegeIds === [] && $collegeId > 0) {
            $collegeIds = [$collegeId];
        }
        if ($collegeId < 1 && $collegeIds !== []) {
            $collegeId = $collegeIds[0];
        }
        $programId = (int) ($data['programId'] ?? $data['program_id'] ?? 0);
        $programIds = [];
        if (! empty($data['programIds']) && is_array($data['programIds'])) {
            $programIds = array_values(array_unique(array_filter(
                array_map('intval', $data['programIds']),
                fn ($id) => $id > 0
            )));
        }
        if ($programIds === [] && $programId > 0) {
            $programIds = [$programId];
        }
        if ($programId < 1 && $programIds !== []) {
            $programId = $programIds[0];
        }
        $semesterId = (int) ($data['semesterId'] ?? $data['semester_id'] ?? 0);
        $schoolYearId = (int) ($data['schoolYearId'] ?? $data['school_year_id'] ?? 0);
        $mode = strtolower(trim((string) ($data['syllabiMode'] ?? 'single')));

        $courseIds = [];
        if ($mode === 'batch' && ! empty($data['courseIds']) && is_array($data['courseIds'])) {
            $courseIds = array_values(array_unique(array_filter(
                array_map('intval', $data['courseIds']),
                fn ($id) => $id > 0
            )));
        } else {
            $singleId = (int) ($data['courseId'] ?? $data['course_id'] ?? 0);
            if ($singleId > 0) {
                $courseIds = [$singleId];
            } elseif (! empty($data['courseIds']) && is_array($data['courseIds'])) {
                $courseIds = array_values(array_unique(array_filter(
                    array_map('intval', $data['courseIds']),
                    fn ($id) => $id > 0
                )));
            }
        }
        $courseId = $courseIds[0] ?? 0;

        $errors = [];
        if ($collegeId < 1) {
            $errors['collegeId'] = 'Select a college.';
        }
        if ($programId < 1 && strcasecmp(trim((string) ($data['courseType'] ?? '')), 'Major') === 0) {
            $errors['programId'] = 'Select a program.';
        }
        if ($semesterId < 1) {
            $errors['semesterId'] = 'Select a semester.';
        }
        if ($courseIds === []) {
            $errors['courseId'] = $mode === 'batch'
                ? 'Select at least one course for this batch.'
                : 'Select a course.';
        }
        if ($schoolYearId < 1) {
            $errors['schoolYearId'] = 'Select a school year.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $postedCourseType = trim((string) ($data['courseType'] ?? ''));
        $isMajor = strcasecmp($postedCourseType, CourseTypeRules::MAJOR) === 0;

        $matchedPrograms = DB::table('dcs_programs')
            ->whereIn('id', $programIds)
            ->get(['id', 'college_id'])
            ->keyBy(fn ($r) => (int) $r->id);
        $programCollegeIds = [];
        foreach ($programIds as $pid) {
            $pRow = $matchedPrograms->get($pid);
            $pCid = (int) ($pRow->college_id ?? 0);
            if (! $pRow || $pCid < 1) {
                throw ValidationException::withMessages(['programId' => 'One or more selected programs could not be found.']);
            }
            if ($isMajor && $pCid !== $collegeId) {
                throw ValidationException::withMessages(['programId' => 'Selected program(s) must belong to the selected college for Major courses.']);
            }
            $programCollegeIds[$pCid] = true;
        }
        if (count($programCollegeIds) > 1) {
            throw ValidationException::withMessages(['programId' => 'Programs can only be selected from one college.']);
        }

        $courseCols = ['id', 'program_id', 'semester_id', 'course_name'];
        $hasCourseSy = self::hasColumnCached('dcs_program_courses', 'school_year_id');
        $hasCourseType = self::hasColumnCached('dcs_program_courses', 'course_type');
        $hasCourseCurr = self::hasColumnCached('dcs_program_courses', 'curriculum_id');
        if ($hasCourseSy) {
            $courseCols[] = 'school_year_id';
        }
        if ($hasCourseType) {
            $courseCols[] = 'course_type';
        }
        if ($hasCourseCurr) {
            $courseCols[] = 'curriculum_id';
        }
        $matchedCourses = DB::table('dcs_program_courses')
            ->whereIn('id', $courseIds)
            ->get($courseCols)
            ->keyBy(fn ($r) => (int) $r->id);

        $postedCourseType = trim((string) ($data['courseType'] ?? ''));
        foreach ($courseIds as $cid) {
            $course = $matchedCourses->get($cid);
            $isSharedCourse = $course && $course->program_id === null;
            if (! $course
                || (! $isSharedCourse && ! in_array((int) ($course->program_id ?? 0), $programIds, true))
                || (int) ($course->semester_id ?? 0) !== $semesterId
            ) {
                throw ValidationException::withMessages(['courseId' => 'One or more selected courses do not match the selected program(s) and semester.']);
            }
            $courseCurrId = $hasCourseCurr ? (int) ($course->curriculum_id ?? 0) : 0;
            if ($hasCourseSy && $courseCurrId < 1 && ! $isSharedCourse) {
                $courseSy = (int) ($course->school_year_id ?? 0);
                if ($courseSy < 1 || $courseSy !== $schoolYearId) {
                    throw ValidationException::withMessages(['courseId' => 'One or more selected courses do not belong to the selected school year.']);
                }
            }
            if ($hasCourseType && $postedCourseType !== '' && trim((string) ($course->course_type ?? '')) !== $postedCourseType) {
                throw ValidationException::withMessages(['courseId' => 'One or more selected courses do not match the selected course type.']);
            }
        }

        if (! DB::table('dcs_school_years')->where('id', $schoolYearId)->exists()) {
            throw ValidationException::withMessages(['schoolYearId' => 'Select a valid school year.']);
        }

        $allowAdditionalFaculty = ! empty($data['allowAdditionalFaculty']);
        $isBatchSubmission = strtolower(trim((string) ($data['syllabiMode'] ?? 'single'))) === 'batch'
            && ! empty($data['batchItems'])
            && is_array($data['batchItems']);

        // Build per-course submitted originator lists (supports multiple faculty cards for the same course in Batch mode)
        $submittedOriginatorsByCourse = [];
        if ($isBatchSubmission) {
            foreach ($data['batchItems'] as $bItem) {
                $bCid = (int) ($bItem['course_id'] ?? 0);
                $bOrig = trim((string) ($bItem['originatorName'] ?? ''));
                if ($bCid > 0) {
                    $submittedOriginatorsByCourse[$bCid][] = $bOrig;
                }
            }
            // Prevent duplicate identical originator for the same course within the same batch
            foreach ($submittedOriginatorsByCourse as $bCid => $origList) {
                $seen = [];
                foreach ($origList as $oStr) {
                    $norm = mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $oStr)));
                    if ($norm !== '' && isset($seen[$norm])) {
                        $cLabel = trim((string) ($matchedCourses->get($bCid)->course_name ?? 'This course'));
                        throw ValidationException::withMessages([
                            'batchItems' => "Duplicate faculty \"{$oStr}\" for {$cLabel} in the same batch. Enter a different faculty originator for each separate DRF.",
                        ]);
                    }
                    $seen[$norm] = true;
                }
            }
        } else {
            $singleOrig = trim((string) ($data['originatorName'] ?? ''));
            foreach ($courseIds as $cid) {
                $submittedOriginatorsByCourse[$cid] = [$singleOrig];
            }
        }

        $existingOriginatorsMap = $allowAdditionalFaculty
            ? self::officeDrfSyllabiExistingOriginatorsByCourse($exceptDrfId)
            : [];

        foreach ($courseIds as $cid) {
            $courseProgramId = (int) ($matchedCourses->get($cid)->program_id ?? $programId);
            $courseCollegeId = (int) ($matchedPrograms->get($courseProgramId)->college_id ?? $collegeId);
            $isReg = self::officeDrfSyllabiCourseSchoolYearRegistered(
                $courseCollegeId,
                $courseProgramId,
                $semesterId,
                $cid,
                $schoolYearId,
                $subTypeId
            );
            $isTaken = self::officeDrfSyllabiCourseSchoolYearTaken(
                $courseCollegeId,
                $courseProgramId,
                $semesterId,
                $cid,
                $schoolYearId,
                $exceptDrfId,
                $subTypeId
            );

            if ($allowAdditionalFaculty && ($isReg || $isTaken)) {
                $origKey = $courseCollegeId . ':' . $courseProgramId . ':' . $semesterId . ':' . $cid . ':' . $subTypeId . ':' . $schoolYearId;
                $existingList = $existingOriginatorsMap[$origKey] ?? [];
                $existingNorms = array_map(
                    fn ($o) => mb_strtolower(trim((string) preg_replace('/\s+/', ' ', (string) $o))),
                    $existingList
                );
                foreach ($submittedOriginatorsByCourse[$cid] ?? [] as $subOrig) {
                    $subNorm = mb_strtolower(trim((string) preg_replace('/\s+/', ' ', (string) $subOrig)));
                    if ($subNorm !== '' && in_array($subNorm, $existingNorms, true)) {
                        $courseName = trim((string) ($matchedCourses->get($cid)->course_name ?? 'This course'));
                        throw ValidationException::withMessages([
                            'originatorName' => "{$courseName} already has a submission by \"{$subOrig}\" for this school year. Enter a different faculty originator for an additional submission.",
                        ]);
                    }
                }
                continue;
            }

            if ($isReg) {
                $sy = (string) (DB::table('dcs_school_years')->where('id', $schoolYearId)->value('school_year') ?? '');
                $courseName = (string) ($matchedCourses->get($cid)->course_name ?? 'This course');
                $subLabel = trim((string) (DB::table('dcs_doc_types')->where('id', $subTypeId)->value('doc_type_name') ?? 'this document type'));
                throw ValidationException::withMessages([
                    'courseId' => trim($courseName) . ' is already registered for ' . $subLabel
                        . ' (S/Y ' . ($sy !== '' ? $sy : 'that school year') . '). Enable "Allow additional faculty submission" to submit for another faculty.',
                ]);
            }
            if ($isTaken) {
                $sy = (string) (DB::table('dcs_school_years')->where('id', $schoolYearId)->value('school_year') ?? '');
                $courseName = (string) ($matchedCourses->get($cid)->course_name ?? 'This course');
                $subLabel = trim((string) (DB::table('dcs_doc_types')->where('id', $subTypeId)->value('doc_type_name') ?? 'this document type'));
                throw ValidationException::withMessages([
                    'schoolYearId' => trim($courseName) . ' already has an open office ' . $subLabel
                        . ' request for S/Y ' . ($sy !== '' ? $sy : 'that school year')
                        . '. Enable "Allow additional faculty submission" if submitting for another faculty.',
                ]);
            }
        }

        $primaryCurriculumId = $hasCourseCurr
            ? ((int) ($matchedCourses->get($courseId)->curriculum_id ?? 0) ?: null)
            : null;

        return [
            'college_id' => $collegeId,
            'program_id' => $programId,
            'program_ids' => $programIds,
            'curriculum_id' => $primaryCurriculumId,
            'course_id' => $courseId,
            'course_ids' => $courseIds,
            'semester_id' => $semesterId,
            'school_year_id' => $schoolYearId,
            'is_syllabi' => true,
        ];
    }

    /**
     * Applies a query filter/scope: apply office drf syllabi columns.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     * @param  array<string, mixed>  $row
     * @param  array{college_id:?int,program_id:?int,curriculum_id?:?int,course_id:?int,semester_id:?int,school_year_id:?int}  $ctx
     */
    public static function applyOfficeDrfSyllabiColumns(array &$row, array $ctx): void
    {
        foreach (['college_id', 'program_id', 'curriculum_id', 'course_id', 'semester_id', 'school_year_id'] as $col) {
            if (self::hasColumnCached('dcs_office_intake_drf', $col)) {
                $row[$col] = ! empty($ctx[$col]) ? (int) $ctx[$col] : null;
            }
        }
    }

    /**
     * Helper used for office drf syllabi context from row.
     * @return array{
     */
    public static function officeDrfSyllabiContextFromRow(?object $drf): array
    {
        $subTypeId = (int) ($drf->sub_type_id ?? 0);
        $isSyllabi = self::isDrfRowSyllabiLike($drf);
        $collegeId = (int) ($drf->college_id ?? 0);
        $programId = (int) ($drf->program_id ?? 0);
        $courseId = (int) ($drf->course_id ?? 0);
        $semesterId = (int) ($drf->semester_id ?? 0);
        $schoolYearId = (int) ($drf->school_year_id ?? 0);

        $college = $collegeId > 0 ? (string) (DB::table('dcs_colleges')->where('id', $collegeId)->value('college_name') ?? '') : '';
        $program = $programId > 0 ? (string) (DB::table('dcs_programs')->where('id', $programId)->value('program_name') ?? '') : '';
        $semester = $semesterId > 0 ? (string) (DB::table('dcs_semesters')->where('id', $semesterId)->value('semester_name') ?? '') : '';
        $schoolYear = $schoolYearId > 0 ? (string) (DB::table('dcs_school_years')->where('id', $schoolYearId)->value('school_year') ?? '') : '';
        $courseName = '';
        $courseType = '';
        $yearLevel = '';
        if ($courseId > 0 && self::hasTableCached('dcs_program_courses')) {
            $cols = ['course_name'];
            if (self::hasColumnCached('dcs_program_courses', 'course_type')) {
                $cols[] = 'course_type';
            }
            if (self::hasColumnCached('dcs_program_courses', 'year_level')) {
                $cols[] = 'year_level';
            }
            $course = DB::table('dcs_program_courses')->where('id', $courseId)->first($cols);
            if ($course) {
                $courseName = trim((string) ($course->course_name ?? ''));
                $courseType = trim((string) ($course->course_type ?? ''));
                $yearLevel = trim((string) ($course->year_level ?? ''));
            }
        }

        return [
            'is_syllabi' => $isSyllabi,
            'college' => $college !== '' ? $college : null,
            'program' => $program !== '' ? $program : null,
            'course' => $courseName !== '' ? $courseName : null,
            'semester' => $semester !== '' ? $semester : null,
            'school_year' => $schoolYear !== '' ? $schoolYear : null,
            'college_id' => $collegeId > 0 ? $collegeId : null,
            'program_id' => $programId > 0 ? $programId : null,
            'course_id' => $courseId > 0 ? $courseId : null,
            'semester_id' => $semesterId > 0 ? $semesterId : null,
            'school_year_id' => $schoolYearId > 0 ? $schoolYearId : null,
            'course_type' => $courseType !== '' ? $courseType : null,
            'year_level' => $yearLevel !== '' ? $yearLevel : null,
            'connector' => self::officeDrfSyllabiConnector($subTypeId > 0 ? $subTypeId : null),
        ];
    }

    /**
     * Other open (not-yet-registered) syllabi-like DRFs for the same course context.
     * Used to merge peer originators onto one shared syllabi registration.
     *
     * @return list<object>
     */
    public static function peerOpenSyllabiDrfs(object $drf, int $exceptId = 0): array
    {
        if (! self::hasTableCached(self::DRF_TABLE)) {
            return [];
        }

        $collegeId = (int) ($drf->college_id ?? 0);
        $courseId = (int) ($drf->course_id ?? 0);
        $semesterId = (int) ($drf->semester_id ?? 0);
        $schoolYearId = (int) ($drf->school_year_id ?? 0);
        $programId = (int) ($drf->program_id ?? 0);
        $subTypeId = (int) ($drf->sub_type_id ?? 0);
        if ($collegeId < 1 || $courseId < 1 || $semesterId < 1 || $schoolYearId < 1) {
            return [];
        }

        $courseType = '';
        if (self::hasTableCached('dcs_program_courses') && self::hasColumnCached('dcs_program_courses', 'course_type')) {
            $courseType = trim((string) (DB::table('dcs_program_courses')->where('id', $courseId)->value('course_type') ?? ''));
        }
        $shared = CourseTypeRules::isSharedType($courseType);

        $query = DB::table(self::DRF_TABLE.' as d')
            ->where('d.college_id', $collegeId)
            ->where('d.course_id', $courseId)
            ->where('d.semester_id', $semesterId)
            ->where('d.school_year_id', $schoolYearId)
            ->where('d.id', '!=', max(0, $exceptId));

        if ($shared) {
            $query->where(function ($q) {
                $q->whereNull('d.program_id')->orWhere('d.program_id', 0);
            });
        } elseif ($programId > 0) {
            $query->where('d.program_id', $programId);
        }

        if ($subTypeId > 0) {
            $query->where('d.sub_type_id', $subTypeId);
        } else {
            // Only syllabi-like intakes when the seed row has no sub type.
            $query->whereExists(function ($sub) {
                $sub->select(DB::raw(1))
                    ->from('dcs_doc_types as dt')
                    ->whereColumn('dt.id', 'd.sub_type_id')
                    ->where(function ($nameQ) {
                        foreach (['syllabi', 'syllabus', 'tos', 'rubric'] as $needle) {
                            $nameQ->orWhereRaw('LOWER(dt.doc_type_name) LIKE ?', ['%'.$needle.'%']);
                        }
                    });
            });
        }

        if (self::hasColumnCached(self::DRF_TABLE, 'rfio_registered_at')) {
            $query->whereNull('d.rfio_registered_at');
        }
        if (self::hasColumnCached(self::DRF_TABLE, 'registered_request_id')) {
            $query->where(function ($q) {
                $q->whereNull('d.registered_request_id')->orWhere('d.registered_request_id', 0);
            });
        }
        if (self::hasColumnCached(self::DRF_TABLE, 'deleted_at')) {
            $query->whereNull('d.deleted_at');
        }

        $rows = $query->orderBy('d.id')->get(['d.*']);
        if ($rows->isEmpty()) {
            return [];
        }

        $list = $rows->all();
        self::hydrateIntakeOriginators('drf', $list);

        return $list;
    }

    /**
     * Peer originator names + intake ids for shared syllabi merge prefill.
     *
     * @return array{peer_originators: list<string>, peer_intake_ids: list<int>}
     */
    public static function peerSyllabiMergePayload(object $drf, int $exceptId = 0): array
    {
        $peers = self::peerOpenSyllabiDrfs($drf, $exceptId);
        $names = [];
        $ids = [];
        $seenName = [];
        foreach ($peers as $peer) {
            $id = (int) ($peer->id ?? 0);
            if ($id > 0) {
                $ids[] = $id;
            }
            $name = trim((string) ($peer->originator_name ?? ''));
            if ($name === '') {
                continue;
            }
            // Junction may join multiple originators with ", "; preserve extensions/credentials.
            foreach (RegisterPersistHelper::parseOriginatorNameList($name) as $part) {
                $part = trim((string) $part);
                if ($part === '') {
                    continue;
                }
                $key = mb_strtolower($part);
                if (isset($seenName[$key])) {
                    continue;
                }
                $seenName[$key] = true;
                $names[] = $part;
            }
        }

        return [
            'peer_originators' => $names,
            'peer_intake_ids' => array_values(array_unique($ids)),
        ];
    }

    /**
     * DCN reviewers + approvals from Settings for a catalog type (sub-type → parent).
     *
     * @return array{reviewers: list<array{name: string}>, approvals: list<array{position: string, name: string}>}|null
     */
    public static function dcnSignatoryPrefill(
        string $docTypeKind = 'internal',
        ?int $docTypeId = null,
        ?int $subTypeId = null,
        ?int $officeId = null
    ): ?array {
        $kind = in_array($docTypeKind, ['internal', 'external'], true) ? $docTypeKind : 'internal';
        $resolvedOfficeId = ($officeId && $officeId > 0)
            ? $officeId
            : (RegisterQueryHelper::currentOfficeId() ?: ((int) (\Illuminate\Support\Facades\Auth::user()?->office_id ?? 0) ?: null));
        $resolvedCluster = self::resolveOfficeClusterCode($resolvedOfficeId);

        $dcnTemplate = null;
        $drfTemplate = null;

        if ($kind === 'external' && (! $docTypeId || $docTypeId < 1) && (! $subTypeId || $subTypeId < 1)) {
            $externalId = self::catalogParentIdForKind('external');
            if ($externalId) {
                $drfTemplate = self::signatoryTemplate('drf', 'external', $externalId, null, false, false, null, $resolvedCluster, $resolvedOfficeId);
                $dcnTemplate = self::signatoryTemplate('dcn', 'external', $externalId, null, false, false, null, $resolvedCluster, $resolvedOfficeId);
            }
        } else {
            $resolved = self::resolveIntakeCatalogSelection($docTypeId, $subTypeId);
            $lookupId = $resolved['sub_type_id'] ?: $resolved['doc_type_id'];
            if (! $lookupId) {
                // Fall back to kind parent (e.g. External whole type) when the row has no ids.
                $lookupId = self::catalogParentIdForKind($kind);
            }
            if ($lookupId) {
                $kind = in_array($docTypeKind, ['internal', 'external'], true)
                    ? $docTypeKind
                    : ($resolved['doc_type_kind'] ?? $kind);
                $drfTemplate = self::signatoryTemplate('drf', $kind, $lookupId, null, false, true, null, $resolvedCluster, $resolvedOfficeId);
                $dcnTemplate = self::signatoryTemplate('dcn', $kind, $lookupId, null, false, true, null, $resolvedCluster, $resolvedOfficeId);
            }
        }

        $reviewers = [];
        $seenRev = [];
        $pushReviewer = static function (string $name) use (&$reviewers, &$seenRev): void {
            $clean = trim($name);
            if ($clean === '') {
                return;
            }
            $k = mb_strtolower($clean);
            if (isset($seenRev[$k])) {
                return;
            }
            $seenRev[$k] = true;
            $reviewers[] = ['name' => $clean];
        };

        $approvals = [];
        $seenAppr = [];
        $pushApproval = static function (string $position, string $name) use (&$approvals, &$seenAppr): void {
            $pos = trim($position);
            $nm = trim($name);
            if ($pos === '' && $nm === '') {
                return;
            }
            $k = mb_strtolower($pos).'|'.mb_strtolower($nm);
            if (isset($seenAppr[$k])) {
                return;
            }
            $seenAppr[$k] = true;
            $approvals[] = ['position' => $pos, 'name' => $nm];
        };

        // 1) Prefer an explicit DCN template when configured for this scope (allows flexible DCN-only overrides).
        if (is_array($dcnTemplate)) {
            foreach ((array) ($dcnTemplate['reviewers'] ?? []) as $row) {
                $pushReviewer((string) (is_array($row) ? ($row['name'] ?? '') : $row));
            }
            foreach ((array) ($dcnTemplate['approvals'] ?? []) as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $pushApproval((string) ($row['position'] ?? ''), (string) ($row['name'] ?? ''));
            }
        } elseif (is_array($drfTemplate)) {
            // 2) Otherwise auto-mirror the matching DRF template: Reviewed by (NAME ONLY) & Approved by.
            $drfRevName = trim((string) ($drfTemplate['reviewed_by_name'] ?? ''));
            if ($drfRevName !== '') {
                $pushReviewer($drfRevName);
            }
            $drfApprName = trim((string) ($drfTemplate['approved_by_name'] ?? ''));
            $drfApprDesig = trim((string) ($drfTemplate['approved_by_designation'] ?? ''));
            if ($drfApprName !== '' || $drfApprDesig !== '') {
                $pushApproval($drfApprDesig, $drfApprName);
            }
        }

        // 2b) Fall back to the office's designated active Office Head for Reviewer when none is configured in Settings.
        if ($reviewers === [] && $resolvedOfficeId && $resolvedOfficeId > 0) {
            $head = self::primaryOfficeHeadSignatory($resolvedOfficeId);
            if ($head !== null && $head['name'] !== '') {
                $pushReviewer($head['name']);
            }
        }

        // 3) Always append the global Always-Included DCN Approver configured in DCS Settings.
        $alwaysAppr = \App\Services\DcsGovernanceService::dcnAlwaysApprover();
        if (is_array($alwaysAppr)) {
            $pushApproval((string) ($alwaysAppr['position'] ?? ''), (string) ($alwaysAppr['name'] ?? ''));
        }

        if ($reviewers === [] && $approvals === []) {
            return null;
        }

        return [
            'reviewers' => $reviewers,
            'approvals' => $approvals,
        ];
    }

    /**
     * DRF signatory payload from Settings for a catalog selection only (no personal fallback).
     * @return array<string, string>|null
     */
    public static function drfSignatoryPrefill(
        string $docTypeKind = 'internal',
        ?int $docTypeId = null,
        ?int $subTypeId = null,
        ?int $collegeId = null,
        ?string $onDate = null,
        ?int $officeId = null
    ): ?array {
        $kind = in_array($docTypeKind, ['internal', 'external'], true) ? $docTypeKind : 'internal';
        $resolvedOfficeId = ($officeId && $officeId > 0)
            ? $officeId
            : (RegisterQueryHelper::currentOfficeId() ?: ((int) (\Illuminate\Support\Facades\Auth::user()?->office_id ?? 0) ?: null));
        $resolvedCluster = self::resolveOfficeClusterCode($resolvedOfficeId);

        // External has no catalog pickers — use the External catalog parent assignment.
        if ($kind === 'external' && (! $docTypeId || $docTypeId < 1) && (! $subTypeId || $subTypeId < 1)) {
            $externalId = self::catalogParentIdForKind('external');
            if (! $externalId) {
                return null;
            }
            $template = self::signatoryTemplate('drf', 'external', $externalId, $onDate, false, false, null, $resolvedCluster, $resolvedOfficeId);

            return is_array($template) ? self::normalizeDrfSignatoryPayload($template) : null;
        }

        $resolved = self::resolveIntakeCatalogSelection($docTypeId, $subTypeId);
        $lookupId = $resolved['sub_type_id'] ?: $resolved['doc_type_id'];
        if (! $lookupId) {
            return null;
        }

        $kind = in_array($docTypeKind, ['internal', 'external'], true)
            ? $docTypeKind
            : $resolved['doc_type_kind'];

        $collegeScope = null;
        if (self::isOfficeDrfSyllabiLike($resolved['sub_type_id'])) {
            $collegeScope = $collegeId && $collegeId > 0 ? $collegeId : null;
        }

        // Sub-type (+ college for syllabi, + office/cluster) → parent whole type.
        $template = self::signatoryTemplate('drf', $kind, $lookupId, $onDate, false, true, $collegeScope, $resolvedCluster, $resolvedOfficeId);
        $normalized = is_array($template) ? self::normalizeDrfSignatoryPayload($template) : null;

        // Fall back to the office's designated active Office Head for Reviewed by when not set in DCS Settings.
        if ($resolvedOfficeId && $resolvedOfficeId > 0 && trim((string) ($normalized['reviewed_by_name'] ?? '')) === '') {
            $head = self::primaryOfficeHeadSignatory($resolvedOfficeId);
            if ($head !== null && $head['name'] !== '') {
                $normalized = $normalized ?? [
                    'reviewed_by_name' => '',
                    'reviewed_by_designation' => '',
                    'approved_by_name' => '',
                    'approved_by_designation' => '',
                ];
                $normalized['reviewed_by_name'] = $head['name'];
                if (trim((string) ($normalized['reviewed_by_designation'] ?? '')) === '' && $head['position'] !== '') {
                    $normalized['reviewed_by_designation'] = $head['position'];
                }
            }
        }

        return $normalized;
    }

    /**
     * Resolves the primary active Office Head (name + position) for an office via OfficeHeadService.
     *
     * @return array{name: string, position: string}|null
     */
    public static function primaryOfficeHeadSignatory(?int $officeId): ?array
    {
        if (! $officeId || $officeId < 1 || ! class_exists(\App\Services\OfficeHeadService::class)) {
            return null;
        }
        try {
            $head = \App\Services\OfficeHeadService::getOfficeHeads($officeId)->first();
            if (! $head) {
                return null;
            }
            $name = preg_replace('/\s+/', ' ', trim(((string) ($head->first_name ?? '')) . ' ' . ((string) ($head->last_name ?? '')))) ?? '';
            $position = trim((string) ($head->position ?? ''));
            if ($name === '' && $position === '') {
                return null;
            }

            return ['name' => $name, 'position' => $position];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Compact map for office DRF create JS autofill (no extra round-trips).
     * byDocTypeId: array<string, array<string, string>>,
     * byDocTypeCollege: array<string, array<string, array<string, string>>>,
     * syllabiLikeDocTypeIds: list<string>,
     * parentKind: array<string, string>,
     * externalParentId: ?int
     * }
     * @return array{
     */
    public static function drfSignatoryTemplateMap(): array
    {
        $byDocTypeId = [];
        $byDocTypeCollege = [];
        $byKind = [];
        $timelines = [];
        $syllabiLikeDocTypeIds = [];
        $parentKind = [];
        $externalParentId = self::catalogParentIdForKind('external');

        $catalog = self::intakeDocTypeCatalog();
        foreach ($catalog['parents'] as $parent) {
            $pid = (int) ($parent->id ?? 0);
            if ($pid < 1) {
                continue;
            }
            $name = trim((string) ($parent->doc_type_name ?? ''));
            $kind = str_contains(mb_strtolower($name), 'external') ? 'external' : 'internal';
            $parentKind[(string) $pid] = $kind;
            if ($kind === 'external' && (! $externalParentId || $externalParentId < 1)) {
                $externalParentId = $pid;
            }
            if (RegisterQueryHelper::isSyllabiLikeName($name)) {
                $syllabiLikeDocTypeIds[] = (string) $pid;
            }
            foreach ($catalog['childrenByParent'][(string) $pid] ?? [] as $sub) {
                $sid = (int) ($sub->id ?? 0);
                if ($sid < 1) {
                    continue;
                }
                $subName = trim((string) ($sub->doc_type_name ?? ''));
                $subKind = str_contains(mb_strtolower($name.' '.$subName), 'external') ? 'external' : 'internal';
                $parentKind[(string) $sid] = $subKind;
                if (RegisterQueryHelper::isSyllabiLikeName($subName)) {
                    $syllabiLikeDocTypeIds[] = (string) $sid;
                }
            }
        }
        $syllabiLikeDocTypeIds = array_values(array_unique($syllabiLikeDocTypeIds));

        if (! self::hasTableCached('dcs_signatory_templates')) {
            return compact(
                'byDocTypeId',
                'byDocTypeCollege',
                'byKind',
                'timelines',
                'syllabiLikeDocTypeIds',
                'parentKind',
                'externalParentId'
            );
        }

        $day = now()->toDateString();
        $hasFromCol = self::hasColumnCached('dcs_signatory_templates', 'effective_from');
        $hasUntilCol = self::hasColumnCached('dcs_signatory_templates', 'effective_until');
        $hasCollegeCol = self::hasColumnCached('dcs_signatory_templates', 'college_id');
        $hasClusterCol = self::hasColumnCached('dcs_signatory_templates', 'cluster_code');
        $hasOfficeCol = self::hasColumnCached('dcs_signatory_templates', 'office_id');
        $viewerOfficeId = RegisterQueryHelper::currentOfficeId()
            ?: ((int) (\Illuminate\Support\Facades\Auth::user()?->office_id ?? 0) ?: null);
        $viewerCluster = self::resolveOfficeClusterCode($viewerOfficeId);

        $allQuery = DB::table('dcs_signatory_templates')
            ->where('form_kind', 'drf')
            ->whereNotNull('doc_type_id')
            ->orderByDesc('id');
        SettingsRecycleHelper::applyNotDeleted($allQuery, 'dcs_signatory_templates');
        // Filter to rows applicable to the current office (specific office > cluster > default) and sort by specificity.
        $eligibleRows = $allQuery->get()->filter(function ($row) use ($hasClusterCol, $hasOfficeCol, $viewerOfficeId, $viewerCluster) {
            $rowOffice = $hasOfficeCol ? (int) data_get($row, 'office_id', 0) : 0;
            $rowCluster = $hasClusterCol ? self::normalizeClusterCode((string) data_get($row, 'cluster_code', '')) : null;
            if ($rowOffice > 0) {
                return $viewerOfficeId !== null && $rowOffice === $viewerOfficeId;
            }
            if ($rowCluster !== null) {
                return $viewerCluster !== null && $rowCluster === $viewerCluster;
            }

            return true;
        })->sortByDesc(function ($row) use ($hasClusterCol, $hasOfficeCol) {
            $rowOffice = $hasOfficeCol ? (int) data_get($row, 'office_id', 0) : 0;
            $rowCluster = $hasClusterCol ? self::normalizeClusterCode((string) data_get($row, 'cluster_code', '')) : null;
            $specificity = $rowOffice > 0 ? 3 : ($rowCluster !== null ? 2 : 1);

            return [$specificity, (int) data_get($row, 'id', 0)];
        })->values();

        foreach ($eligibleRows as $row) {
            $payload = self::signatoryPayloadForRow($row);
            $normalized = is_array($payload) ? self::normalizeDrfSignatoryPayload($payload) : null;
            if ($normalized === null) {
                continue;
            }
            $docTypeId = (int) data_get($row, 'doc_type_id', 0);
            if ($docTypeId < 1) {
                continue;
            }
            $key = (string) $docTypeId;
            $rowCollegeId = $hasCollegeCol ? (int) data_get($row, 'college_id', 0) : 0;
            $fromStr = $hasFromCol && ! empty(data_get($row, 'effective_from'))
                ? \Carbon\Carbon::parse(data_get($row, 'effective_from'))->toDateString()
                : '';
            $untilStr = $hasUntilCol && ! empty(data_get($row, 'effective_until'))
                ? \Carbon\Carbon::parse(data_get($row, 'effective_until'))->toDateString()
                : '';

            $timelines[] = [
                'id' => (int) data_get($row, 'id', 0),
                'doc_type_id' => $key,
                'college_id' => $rowCollegeId > 0 ? (string) $rowCollegeId : '',
                'effective_from' => $fromStr,
                'effective_until' => $untilStr,
                'signatories' => $normalized,
            ];

            $activeToday = ($fromStr === '' || $fromStr <= $day)
                && ($untilStr === '' || $untilStr >= $day);
            if (! $activeToday) {
                continue;
            }
            if ($rowCollegeId > 0) {
                if (! isset($byDocTypeCollege[$key])) {
                    $byDocTypeCollege[$key] = [];
                }
                $cKey = (string) $rowCollegeId;
                if (! isset($byDocTypeCollege[$key][$cKey])) {
                    $byDocTypeCollege[$key][$cKey] = $normalized;
                }
            } elseif (! isset($byDocTypeId[$key])) {
                $byDocTypeId[$key] = $normalized;
            }
        }

        // Convenience keys for External / Internal whole-type radio (no catalog pickers).
        if ($externalParentId && isset($byDocTypeId[(string) $externalParentId])) {
            $byKind['external'] = $byDocTypeId[(string) $externalParentId];
        } else {
            foreach ($parentKind as $id => $kind) {
                if ($kind === 'external' && isset($byDocTypeId[$id])) {
                    $byKind['external'] = $byDocTypeId[$id];
                    if (! $externalParentId || $externalParentId < 1) {
                        $externalParentId = (int) $id;
                    }
                    break;
                }
            }
        }
        // If External still missing (catalog rename / soft-delete edge), resolve from assignment rows.
        if (! isset($byKind['external']) && $byDocTypeId !== [] && self::hasTableCached('dcs_doc_types')) {
            $typeIds = array_map('intval', array_keys($byDocTypeId));
            $typeRows = DB::table('dcs_doc_types')
                ->whereIn('id', $typeIds)
                ->whereNull('parent_id')
                ->get(['id', 'doc_type_name']);
            foreach ($typeRows as $typeRow) {
                $name = mb_strtolower(trim((string) ($typeRow->doc_type_name ?? '')));
                if ($name === '' || ! str_contains($name, 'external')) {
                    continue;
                }
                $key = (string) (int) $typeRow->id;
                if (! isset($byDocTypeId[$key])) {
                    continue;
                }
                $byKind['external'] = $byDocTypeId[$key];
                if (! $externalParentId || $externalParentId < 1) {
                    $externalParentId = (int) $typeRow->id;
                }
                break;
            }
        }
        $internalParentId = self::catalogParentIdForKind('internal');
        if ($internalParentId && isset($byDocTypeId[(string) $internalParentId])) {
            $byKind['internal'] = $byDocTypeId[(string) $internalParentId];
        }

        return compact(
            'byDocTypeId',
            'byDocTypeCollege',
            'byKind',
            'timelines',
            'syllabiLikeDocTypeIds',
            'parentKind',
            'externalParentId'
        );
    }

    /**
     * Parses or normalizes values used by normalize drf signatory payload.
     * @param  array<string, mixed>  $payload
     * @return array<string, string>|null
     */
    private static function normalizeDrfSignatoryPayload(array $payload): ?array
    {
        $keys = [
            'reviewed_by_name',
            'reviewed_by_designation',
            'approved_by_name',
            'approved_by_designation',
        ];
        $out = [];
        $any = false;
        foreach ($keys as $key) {
            $val = trim((string) ($payload[$key] ?? ''));
            $out[$key] = $val;
            if ($val !== '') {
                $any = true;
            }
        }

        return $any ? $out : null;
    }

    /**
     * Last DRF signatories for the current office / creator (for create-form suggestions).
     * prepared_by_name: string,
     * prepared_by_designation: string,
     * reviewed_by_name: string,
     * reviewed_by_designation: string,
     * approved_by_name: string,
     * approved_by_designation: string
     * }|null
     * @return array{
     */
    public static function previousDrfSignatories(): ?array
    {
        if (! self::hasTableCached(self::DRF_TABLE)) {
            return null;
        }

        $query = DB::table(self::DRF_TABLE.' as drf')->select([
            'drf.prepared_by_name',
            'drf.prepared_by_designation',
            'drf.reviewed_by_name',
            'drf.reviewed_by_designation',
            'drf.approved_by_name',
            'drf.approved_by_designation',
        ]);
        self::applyOwnOfficeIntakeScope($query, 'drf', 'drf');
        $row = $query->orderByDesc('drf.id')->first();
        if (! $row) {
            return null;
        }

        $payload = [
            'prepared_by_name' => trim((string) ($row->prepared_by_name ?? '')),
            'prepared_by_designation' => trim((string) ($row->prepared_by_designation ?? '')),
            'reviewed_by_name' => trim((string) ($row->reviewed_by_name ?? '')),
            'reviewed_by_designation' => trim((string) ($row->reviewed_by_designation ?? '')),
            'approved_by_name' => trim((string) ($row->approved_by_name ?? '')),
            'approved_by_designation' => trim((string) ($row->approved_by_designation ?? '')),
        ];

        $hasAny = false;
        foreach ($payload as $value) {
            if ($value !== '') {
                $hasAny = true;
                break;
            }
        }

        return $hasAny ? $payload : null;
    }

    /**
     * Last DCN reviewers + approvals for the current office / creator.
     * @return array{reviewers: list<array{name: string, date: string|null}>, approvals: list<array{position: string, name: string, date: string|null}>}
     */
    public static function previousDcnSignatories(): array
    {
        $empty = ['reviewers' => [], 'approvals' => []];
        if (! self::hasTableCached(self::DCN_TABLE)) {
            return $empty;
        }

        $query = DB::table(self::DCN_TABLE.' as dcn')->select('dcn.id');
        self::applyOwnOfficeIntakeScope($query, 'dcn', 'dcn');
        $dcnId = (int) ($query->orderByDesc('dcn.id')->value('id') ?? 0);
        if ($dcnId < 1) {
            return $empty;
        }

        $reviewers = array_values(array_filter(
            array_map(function (array $row) {
                $name = trim((string) ($row['name'] ?? ''));
                if ($name === '') {
                    return null;
                }

                return ['name' => $name, 'date' => $row['date'] ?? null];
            }, self::loadDcnReviewers($dcnId))
        ));

        $approvals = array_values(array_filter(
            array_map(function (array $row) {
                $position = trim((string) ($row['position'] ?? ''));
                $name = trim((string) ($row['name'] ?? ''));
                if ($position === '' && $name === '') {
                    return null;
                }

                return [
                    'position' => $position,
                    'name' => $name,
                    'date' => $row['date'] ?? null,
                ];
            }, self::loadDcnApprovals($dcnId))
        ));

        return [
            'reviewers' => $reviewers,
            'approvals' => $approvals,
        ];
    }

    /**
     * Loads or finds data for load dcn reviewers.
     * @return list<array{name: string, date: string|null, label: string}>
     */
    public static function loadDcnReviewers(int $dcnId, ?object $dcn = null): array
    {
        if ($dcn && isset($dcn->preview_reviewers) && is_array($dcn->preview_reviewers)) {
            return $dcn->preview_reviewers;
        }

        if (! self::hasTableCached('dcs_office_dcn_reviewers')) {
            return [];
        }

        return DB::table('dcs_office_dcn_reviewers')
            ->where('office_intake_dcn_id', $dcnId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(function ($row) {
                $name = trim((string) ($row->name ?? ''));
                $date = ! empty($row->reviewed_on)
                    ? \Carbon\Carbon::parse($row->reviewed_on)->format('Y-m-d')
                    : null;

                return [
                    'name' => $name,
                    'date' => $date,
                    'label' => self::formatReviewedByLabel($name, (string) ($date ?? '')) ?? '',
                ];
            })->all();
    }

    /**
     * Saves data for sync dcn reviewers.
     *
     * DEBUG: save failures / wrong DB rows → step through this write path.
     * @param  list<array{name: string, date: string|null}>  $rows
     */
    public static function syncDcnReviewers(int $dcnId, array $rows): void
    {
        if (! self::hasTableCached('dcs_office_dcn_reviewers')) {
            return;
        }

        DB::table('dcs_office_dcn_reviewers')->where('office_intake_dcn_id', $dcnId)->delete();
        $now = now();
        $inserts = [];
        foreach (array_values($rows) as $i => $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $date = $row['date'] ?? null;
            if ($name === '' && empty($date)) {
                continue;
            }
            $inserts[] = [
                'office_intake_dcn_id' => $dcnId,
                'sort_order' => $i,
                'name' => $name !== '' ? $name : '—',
                'reviewed_on' => $date ?: null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        if ($inserts !== []) {
            DB::table('dcs_office_dcn_reviewers')->insert($inserts);
        }
    }

    /**
     * Office DCN Approvals: Position / Name / Date rows in dcs_office_dcn_approvals.
     * @return list<array{position: string, name: string, date: string|null}>
     */
    public static function loadDcnApprovals(int $dcnId, mixed $legacyJson = null): array
    {
        if (self::hasTableCached('dcs_office_dcn_approvals')) {
            $rows = DB::table('dcs_office_dcn_approvals')
                ->where('office_intake_dcn_id', $dcnId)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();
            if ($rows->isNotEmpty()) {
                return $rows->map(function ($row) {
                    return [
                        'position' => trim((string) ($row->position ?? '')),
                        'name' => trim((string) ($row->name ?? '')),
                        'date' => ! empty($row->approved_on)
                            ? \Carbon\Carbon::parse($row->approved_on)->format('Y-m-d')
                            : null,
                    ];
                })->all();
            }
        }

        return self::decodeDcnApprovals($legacyJson);
    }

    /**
     * Saves data for sync dcn approvals.
     *
     * DEBUG: save failures / wrong DB rows → step through this write path.
     * @param  list<array{position: string, name: string, date: string|null}>  $rows
     */
    public static function syncDcnApprovals(int $dcnId, array $rows): void
    {
        if (! self::hasTableCached('dcs_office_dcn_approvals')) {
            return;
        }

        DB::table('dcs_office_dcn_approvals')->where('office_intake_dcn_id', $dcnId)->delete();
        $now = now();
        $inserts = [];
        foreach (array_values($rows) as $i => $row) {
            $position = trim((string) ($row['position'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));
            $date = $row['date'] ?? null;
            if ($position === '' && $name === '' && empty($date)) {
                continue;
            }
            $inserts[] = [
                'office_intake_dcn_id' => $dcnId,
                'sort_order' => $i,
                'position' => $position !== '' ? $position : null,
                'name' => $name !== '' ? $name : null,
                'approved_on' => $date ?: null,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if (count($inserts) >= 9) {
                break;
            }
        }
        if ($inserts !== []) {
            DB::table('dcs_office_dcn_approvals')->insert($inserts);
        }
    }

    /**
     * Helper used for decode dcn approvals.
     * @return list<array{position: string, name: string, date: string|null}>
     */
    public static function decodeDcnApprovals(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = trim($raw);
            if ($raw === '') {
                return [];
            }
            $decoded = json_decode($raw, true);
            $raw = is_array($decoded) ? $decoded : [];
        }
        if (! is_array($raw)) {
            return [];
        }

        $rows = [];
        foreach ($raw as $row) {
            if (! is_array($row)) {
                continue;
            }
            $position = trim((string) ($row['position'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));
            $date = trim((string) ($row['date'] ?? ''));
            if ($position === '' && $name === '' && $date === '') {
                continue;
            }
            $dateOut = null;
            if ($date !== '') {
                try {
                    $dateOut = \Carbon\Carbon::parse($date)->format('Y-m-d');
                } catch (\Throwable) {
                    $dateOut = null;
                }
            }
            $rows[] = [
                'position' => $position,
                'name' => $name,
                'date' => $dateOut,
            ];
            if (count($rows) >= 9) {
                break;
            }
        }

        return $rows;
    }

    /**
     * Helper used for approvals payload from request.
     * @param  array<string, mixed>  $data
     * @return list<array{position: string, name: string, date: string|null}>
     */
    public static function approvalsPayloadFromRequest(array $data): array
    {
        $positions = $data['approvalPosition'] ?? [];
        $names = $data['approvalName'] ?? [];
        if (! is_array($positions)) {
            $positions = [];
        }
        if (! is_array($names)) {
            $names = [];
        }

        $count = max(count($positions), count($names));
        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $position = trim((string) ($positions[$i] ?? ''));
            $name = trim((string) ($names[$i] ?? ''));
            if ($position === '' && $name === '') {
                continue;
            }
            $rows[] = [
                'position' => $position,
                'name' => $name,
                'date' => null,
            ];
            if (count($rows) >= 9) {
                break;
            }
        }

        return $rows;
    }

    /**
     * An added approval card must have both a position and a name.
     * The first card may stay blank when no approval is used.
     *
     * DEBUG: unexpected 403 / abort → check this guard.
     */
    private static function assertApprovalRowsComplete(Request $request): void
    {
        $positions = $request->input('approvalPosition', []);
        $names = $request->input('approvalName', []);
        if (! is_array($positions)) {
            $positions = [];
        }
        if (! is_array($names)) {
            $names = [];
        }

        $count = max(count($positions), count($names));
        $errors = [];
        $completeCount = 0;
        for ($i = 0; $i < $count; $i++) {
            $position = trim((string) ($positions[$i] ?? ''));
            $name = trim((string) ($names[$i] ?? ''));
            if ($position === '' && $name === '') {
                if ($i === 0) {
                    $errors['approvalPosition.0'] = 'At least one approval (position and name) is required.';
                    $errors['approvalName.0'] = 'At least one approval (position and name) is required.';
                } else {
                    $errors['approvalPosition.'.$i] = 'Approval '.($i + 1).' needs a position. Remove an approval you are not using.';
                    $errors['approvalName.'.$i] = 'Approval '.($i + 1).' needs a name. Remove an approval you are not using.';
                }
                continue;
            }
            if ($position === '') {
                $errors['approvalPosition.'.$i] = 'Approval '.($i + 1).' needs a position. Remove an approval you are not using.';
            }
            if ($name === '') {
                $errors['approvalName.'.$i] = 'Approval '.($i + 1).' needs a name. Remove an approval you are not using.';
            }
            if ($position !== '' && $name !== '') {
                $completeCount++;
            }
        }
        if ($completeCount < 1 && $errors === []) {
            $errors['approvalPosition.0'] = 'At least one approval (position and name) is required.';
            $errors['approvalName.0'] = 'At least one approval (position and name) is required.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Helper used for department date for print.
     */
    public static function departmentDateForPrint(object $dcn): string
    {
        $parts = self::parseDepartmentDate($dcn);
        $department = $parts['department_code'] !== ''
            ? $parts['department_code']
            : $parts['department'];
        $dateLabel = $parts['date_label'];

        if ($department !== '' && $dateLabel !== '') {
            return $department . ' / ' . $dateLabel;
        }

        return $department !== '' ? $department : $dateLabel;
    }

    /**
     * Department from the submitting office and the date stored on the DCN.
     * @return array{department: string, department_code: string, department_label: string, date_label: string, date_iso: string}
     */
    public static function parseDepartmentDate(object $dcn): array
    {
        if ($dcn && (! empty($dcn->preview_department_code) || ! empty($dcn->preview_department))) {
            $code = trim((string) ($dcn->preview_department_code ?? ''));
            $name = trim((string) ($dcn->preview_department ?? ''));
            $dateIso = trim((string) ($dcn->department_on ?? ''));
            $dateLabel = $dateIso !== '' ? \Carbon\Carbon::parse($dateIso)->format('F d, Y') : '';

            return [
                'department' => $name !== '' ? $name : $code,
                'department_code' => $code,
                'department_label' => $name !== '' ? $name : $code,
                'date_label' => $dateLabel,
                'date_iso' => $dateIso,
            ];
        }

        $officeTable = self::hasTableCached('sys_office') ? 'sys_office' : 'office';
        $office = null;
        if (self::hasTableCached('dcs_office_dcn_offices')) {
            $officeId = (int) DB::table('dcs_office_dcn_offices')
                ->where('office_intake_dcn_id', (int) ($dcn->id ?? 0))
                ->orderBy('id')
                ->value('office_id');
            if ($officeId > 0) {
                $office = DB::table($officeTable)
                    ->where('id', $officeId)
                    ->whereNotIn('office_code', RegisterQueryHelper::SYSTEM_OFFICE_CODES)
                    ->first(['office_code', 'office_name']);
            }
        }

        $departmentCode = trim((string) ($office->office_code ?? ''));
        $name = trim((string) ($office->office_name ?? ''));
        $department = $departmentCode !== '' ? $departmentCode : $name;
        $departmentLabel = $departmentCode !== '' && $name !== ''
            ? $departmentCode . ' — ' . $name
            : ($name !== '' ? $name : $departmentCode);

        $dateIso = '';
        $dateLabel = '';
        if (! empty($dcn->department_on)) {
            try {
                $parsed = \Carbon\Carbon::parse($dcn->department_on);
                $dateIso = $parsed->format('Y-m-d');
                $dateLabel = \App\Helpers\RegisterQueryHelper::formatSmartDate($parsed);
            } catch (\Throwable) {
                $dateIso = '';
                $dateLabel = '';
            }
        }

        return [
            'department' => $department,
            'department_code' => $departmentCode,
            'department_label' => $departmentLabel,
            'date_label' => $dateLabel,
            'date_iso' => $dateIso,
        ];
    }

    /**
     * Parses or normalizes values used by normalize time.
     */
    private static function normalizeTime(?string $time): ?string
    {
        $time = trim((string) $time);
        if ($time === '') {
            return null;
        }
        if (preg_match('/^\d{2}:\d{2}(:\d{2})?$/', $time)) {
            return substr($time, 0, 5);
        }

        return null;
    }

    /**
     * Parses or normalizes values used by parse intake notification url.
     */
    public static function parseIntakeNotificationUrl(?string $url): ?array
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $path = parse_url($url, PHP_URL_PATH) ?? $url;
        $query = parse_url($url, PHP_URL_QUERY);
        $params = [];
        if (is_string($query) && $query !== '') {
            parse_str($query, $params);
        }

        if (preg_match('#/dcs/(?:requests|register/requests|office)/(drf|dcn)/(\d+)(/edit)?(?:/|$|\?)#', (string) $path, $matches)) {
            // Success notices use ?registered=1 — not an open RFIU review item.
            if (! empty($params['registered'])) {
                return null;
            }

            return [
                'type' => $matches[1],
                'id' => (int) $matches[2],
                'edit' => ! empty($matches[3]),
            ];
        }

        $intake = strtolower(trim((string) ($params['intake'] ?? '')));
        $id = (int) ($params['id'] ?? $params['intake_id'] ?? 0);
        if (in_array($intake, ['drf', 'dcn'], true) && $id > 0) {
            return [
                'type' => $intake,
                'id' => $id,
            ];
        }

        return null;
    }

    // =====================================================================
    // SECTION: REGISTER HANDOFF — claim, match, mark registered, unlock print
    // =====================================================================
    
    /**
     * Tells whether this intake is already linked to a finished registration.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function isIntakeRegistered(string $type, int $id): bool
    {
        $type = strtolower($type);
        $record = $type === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);
        if (! $record) {
            return true;
        }

        // Same rules as intakeRegistrationMeta: draft-linked intakes are NOT registered yet.
        $meta = self::intakeRegistrationMeta($type, $record);
        if (! empty($meta['is_registered']) && ! empty($record->rfio_registered_at) && (int) ($record->request_id ?? 0) > 0) {
                self::detachIntakeFromControlledRequest($type, $id);
            }

        return ! empty($meta['is_registered']);
    }

    /**
     * Office intake must stay detached from dcs_document_requests so Update/Database
     * do not exclude the controlled registration via applyExcludeOfficeIntakeRequests.
     */
    private static function detachIntakeFromControlledRequest(string $type, int $id, bool $markRegisteredAt = false): void
    {
        $type = strtolower($type);
        $table = $type === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
        if (! self::hasTableCached($table) || ! self::hasColumnCached($table, 'request_id')) {
            return;
        }

        $update = [
            'request_id' => null,
            'updated_at' => now(),
        ];
        if ($markRegisteredAt && self::hasColumnCached($table, 'rfio_registered_at')) {
            $update['rfio_registered_at'] = now();
        }

        DB::table($table)
            ->where('id', $id)
            ->whereNotNull('request_id')
            ->update($update);
    }

    /**
     * If this intake was registered without writing request_id / rfio_registered_at,
     * link it quietly so Proceed to Registration stays hidden.
     *
     * DEBUG: save failures / wrong DB rows → step through this write path.
     */
    public static function syncRegisteredIntakeLink(string $type, int $id): void
    {
        $type = strtolower($type);
        $record = $type === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);
        if (! $record) {
            return;
        }
        if (! empty($record->rfio_registered_at) || (int) ($record->request_id ?? 0) > 0) {
            return;
        }

        $matchedRequestId = self::findMatchingControlledRequestId($type, $record);
        if ($matchedRequestId < 1) {
            return;
        }

        $title = $type === 'dcn'
            ? trim((string) ($record->document_title ?? ''))
            : trim((string) ($record->doc_title ?? ''));
        $docNo = '';
        if (self::hasTableCached('dcs_masterlist_registration')) {
            $docNo = trim((string) (DB::table('dcs_masterlist_registration')
                ->where('request_id', $matchedRequestId)
                ->value('doc_no') ?? ''));
        }

        self::markIntakeRegistered(
            $type,
            $id,
            $matchedRequestId,
            $docNo,
            $title !== '' ? $title : null,
            false
        );
    }

    /**
     * Find a controlled masterlist request that matches this office intake title
     * (created at/after the intake), used to close orphaned RFIU review items.
     */
    private static function findMatchingControlledRequestId(string $type, object $record): int
    {
        if (! self::hasTableCached('dcs_masterlist_registration')) {
            return 0;
        }

        $title = $type === 'dcn'
            ? trim((string) ($record->document_title ?? ''))
            : trim((string) ($record->doc_title ?? ''));
        if ($title === '') {
            return 0;
        }

        $query = DB::table('dcs_masterlist_registration')
            ->where('doc_title', $title)
            ->whereNotNull('request_id')
            ->where('request_id', '>', 0)
            ->orderByDesc('id');

        if (self::hasColumnCached('dcs_masterlist_registration', 'is_draft')) {
            $query->where(function ($q) {
                $q->whereNull('is_draft')->orWhere('is_draft', false);
            });
        }

        $createdAt = $record->created_at ?? null;
        if ($createdAt) {
            $query->where('created_at', '>=', $createdAt);
        }

        return (int) ($query->value('request_id') ?? 0);
    }

    /**
     * Tells whether the office may still edit this intake form.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function canOfficeEditIntake(string $type, int $id): bool
    {
        $type = strtolower($type);
        $record = $type === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);
        if (! $record) {
            return false;
        }
        if (self::isIntakeRegistered($type, $id)) {
            return false;
        }
        if (RegisterQueryHelper::canBrowseAllOfficeIntake()) {
            return false;
        }
        if ($type === 'dcn') {
            self::assertOwnsDcn($record);
        } else {
            self::assertOwnsDrf($record);
        }

        return ! empty($record->edit_unlocked_at);
    }

    /**
     * Returns edit/lock flags used by the intake form UI.
     */
    public static function intakeEditState(object $record): array
    {
        $unlocked = ! empty($record->edit_unlocked_at);

        return [
            'editUnlocked' => $unlocked,
            'editUnlockReason' => $unlocked ? trim((string) ($record->edit_unlock_reason ?? '')) : null,
            'editUnlockedAt' => $unlocked
                ? \Carbon\Carbon::parse($record->edit_unlocked_at)->timezone('Asia/Manila')->format('M d, Y g:i A')
                : null,
        ];
    }

    /**
     * Auto-creates non-originating revision approval columns if the migration has not been run yet.
     */
    private static function ensureNonOriginApprovalColumns(): void
    {
        if (! self::hasTableCached('dcs_office_intake_dcn')) {
            return;
        }
        if (self::hasColumnCached('dcs_office_intake_dcn', 'non_origin_approval_status')
            && self::hasColumnCached('dcs_office_intake_dcn', 'original_office_names')
            && self::hasColumnCached('dcs_office_intake_dcn', 'non_origin_revision_reason')) {
            return;
        }
        try {
            Schema::table('dcs_office_intake_dcn', function (\Illuminate\Database\Schema\Blueprint $blueprint) {
                if (! self::hasColumnCached('dcs_office_intake_dcn', 'source_masterlist_id')) {
                    $blueprint->unsignedBigInteger('source_masterlist_id')->nullable()->index();
                }
                if (! self::hasColumnCached('dcs_office_intake_dcn', 'non_origin_approval_status')) {
                    $blueprint->string('non_origin_approval_status', 24)->nullable()->index();
                }
                if (! self::hasColumnCached('dcs_office_intake_dcn', 'non_origin_approved_at')) {
                    $blueprint->timestamp('non_origin_approved_at')->nullable();
                }
                if (! self::hasColumnCached('dcs_office_intake_dcn', 'non_origin_approved_by')) {
                    $blueprint->unsignedBigInteger('non_origin_approved_by')->nullable();
                }
                if (! self::hasColumnCached('dcs_office_intake_dcn', 'non_origin_rejection_reason')) {
                    $blueprint->text('non_origin_rejection_reason')->nullable();
                }
                if (! self::hasColumnCached('dcs_office_intake_dcn', 'original_office_names')) {
                    $blueprint->string('original_office_names', 500)->nullable();
                }
                if (! self::hasColumnCached('dcs_office_intake_dcn', 'non_origin_revision_reason')) {
                    $blueprint->text('non_origin_revision_reason')->nullable();
                }
            });
        } catch (\Throwable) {
            // Non-fatal — handled gracefully by Schema::hasColumn guards.
        }
    }

    /**
     * Returns the originating source office IDs and names for a masterlist row.
     * @return array{ids: list<int>, names: list<string>}
     */
    public static function originalSourceOfficesForMasterlist(int $masterlistId): array
    {
        if ($masterlistId < 1 || ! self::hasTableCached('dcs_masterlist_source_offices')) {
            return ['ids' => [], 'names' => []];
        }
        $officeTable = self::hasTableCached('sys_office') ? 'sys_office' : 'office';
        $rows = DB::table('dcs_masterlist_source_offices as so')
            ->leftJoin($officeTable.' as o', 'o.id', '=', 'so.office_id')
            ->where('so.masterlist_id', $masterlistId)
            ->orderBy('o.office_name')
            ->get(['so.office_id', 'o.office_name', 'o.office_code']);

        $ids = [];
        $names = [];
        foreach ($rows as $row) {
            $oid = (int) ($row->office_id ?? 0);
            if ($oid > 0) {
                $ids[$oid] = $oid;
            }
            $label = trim((string) ($row->office_name ?? '')) ?: trim((string) ($row->office_code ?? ''));
            if ($label !== '') {
                $names[$label] = $label;
            }
        }

        return [
            'ids' => array_values($ids),
            'names' => array_values($names),
        ];
    }

    /**
     * Returns non-originating office revision approval state for a DCN record.
     * @return array<string, mixed>
     */
    public static function nonOriginApprovalState(?object $record): array
    {
        $status = strtolower(trim((string) ($record->non_origin_approval_status ?? '')));
        if (! in_array($status, ['pending', 'approved', 'rejected'], true)) {
            return [
                'nonOriginStatus' => '',
                'nonOriginPending' => false,
                'nonOriginApproved' => false,
                'nonOriginRejected' => false,
                'nonOriginOriginalOffices' => '',
                'nonOriginApprovedAt' => null,
                'nonOriginApprovedBy' => null,
                'nonOriginRejectionReason' => null,
                'nonOriginRevisionReason' => null,
            ];
        }

        $approvedAt = ! empty($record->non_origin_approved_at)
            ? \Carbon\Carbon::parse($record->non_origin_approved_at)->timezone('Asia/Manila')->format('M d, Y g:i A')
            : null;
        $approvedBy = ! empty($record->non_origin_approved_by)
            ? self::displayNameForUser((int) $record->non_origin_approved_by)
            : null;

        return [
            'nonOriginStatus' => $status,
            'nonOriginPending' => $status === 'pending',
            'nonOriginApproved' => $status === 'approved',
            'nonOriginRejected' => $status === 'rejected',
            'nonOriginOriginalOffices' => trim((string) ($record->original_office_names ?? '')),
            'nonOriginApprovedAt' => $approvedAt,
            'nonOriginApprovedBy' => $approvedBy,
            'nonOriginRejectionReason' => trim((string) ($record->non_origin_rejection_reason ?? '')) ?: null,
            'nonOriginRevisionReason' => trim((string) ($record->non_origin_revision_reason ?? '')) ?: null,
        ];
    }

    /**
     * Blocks print-ready, receive, and registration until Admin approves a non-originating office DCN.
     */
    private static function assertNonOriginApprovedIfNeeded(string $type, int $id, ?object $record = null): void
    {
        $dcn = null;
        if ($type === 'dcn') {
            $dcn = $record ?? self::findOfficeDcn($id);
        } elseif ($type === 'drf') {
            $linkedDcnId = self::findSourceDcnIdForOfficeDrf($id);
            if ($linkedDcnId) {
                $dcn = self::findOfficeDcn($linkedDcnId);
            }
        }
        if (! $dcn) {
            return;
        }
        $status = strtolower(trim((string) ($dcn->non_origin_approval_status ?? '')));
        if ($status === 'pending') {
            abort(422, 'Approve this non-originating office revision request before unlocking print & sign or registration.');
        }
        if ($status === 'rejected') {
            abort(422, 'This non-originating office revision request was rejected and cannot proceed.');
        }
    }

    /**
     * Admin approves a non-originating office's DCN revision request.
     * @return array<string, mixed>
     */
    /**
     * Public wrapper returning submitting office codes for a DRF or DCN (used by governance reminder escalations).
     *
     * @return list<string>
     */
    public static function intakeOfficeCodesForEscalation(string $type, int $id): array
    {
        try {
            $record = strtolower($type) === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);
            return self::intakeOfficeCodes($type, $id, $record);
        } catch (\Throwable) {
            return [];
        }
    }

    public static function approveNonOriginatingDcn(int $dcnId): array
    {
        abort_unless(RegisterQueryHelper::canBrowseAllOfficeIntake() && RegisterQueryHelper::canApproveNonOriginatingDcn(), 403, 'You do not have clearance to approve non-originating revision requests.');
        self::ensureNonOriginApprovalColumns();
        $dcn = self::findOfficeDcn($dcnId);
        abort_unless($dcn, 404);
        abort_if(self::isIntakeRegistered('dcn', $dcnId), 422, 'This submission is already registered.');
        if (! self::hasColumnCached('dcs_office_intake_dcn', 'non_origin_approval_status')) {
            abort(422, 'Non-originating revision approval columns are not available yet. Please run migrations.');
        }

        $now = now();
        $userId = (int) auth()->id();
        DB::table('dcs_office_intake_dcn')->where('id', $dcnId)->update([
            'non_origin_approval_status' => 'approved',
            'non_origin_approved_at' => $now,
            'non_origin_approved_by' => $userId > 0 ? $userId : null,
            'non_origin_rejection_reason' => null,
            'updated_at' => $now,
        ]);

        RegisterPersistHelper::logAdminChange('Approved non-originating office revision DCN #'.$dcnId);
        self::bumpOfficeInventoryCache();

        $fresh = self::findOfficeDcn($dcnId);
        $title = trim((string) ($fresh->document_title ?? $dcn->document_title ?? ''));
        foreach (self::intakeOfficeCodes('dcn', $dcnId, $fresh ?? $dcn) as $officeCode) {
            DcsNotificationService::notifyOfficeNonOriginatingRevisionDecision($officeCode, $dcnId, true, $title);
        }

        return array_merge(['ok' => true, 'message' => 'Non-originating revision request approved.'], self::nonOriginApprovalState($fresh));
    }

    /**
     * Admin rejects a non-originating office's DCN revision request with a reason.
     * @return array<string, mixed>
     */
    public static function rejectNonOriginatingDcn(int $dcnId, string $reason): array
    {
        abort_unless(RegisterQueryHelper::canBrowseAllOfficeIntake() && RegisterQueryHelper::canApproveNonOriginatingDcn(), 403, 'You do not have clearance to reject non-originating revision requests.');
        self::ensureNonOriginApprovalColumns();
        $dcn = self::findOfficeDcn($dcnId);
        abort_unless($dcn, 404);
        abort_if(self::isIntakeRegistered('dcn', $dcnId), 422, 'This submission is already registered.');
        if (! self::hasColumnCached('dcs_office_intake_dcn', 'non_origin_approval_status')) {
            abort(422, 'Non-originating revision approval columns are not available yet. Please run migrations.');
        }

        $reason = trim($reason);
        if ($reason === '') {
            abort(422, 'Please provide a reason for rejecting this non-originating revision request.');
        }

        $now = now();
        $userId = (int) auth()->id();
        DB::table('dcs_office_intake_dcn')->where('id', $dcnId)->update([
            'non_origin_approval_status' => 'rejected',
            'non_origin_approved_at' => $now,
            'non_origin_approved_by' => $userId > 0 ? $userId : null,
            'non_origin_rejection_reason' => mb_substr($reason, 0, 1000),
            'updated_at' => $now,
        ]);

        RegisterPersistHelper::logAdminChange('Rejected non-originating office revision DCN #'.$dcnId.': '.$reason);
        self::bumpOfficeInventoryCache();

        $fresh = self::findOfficeDcn($dcnId);
        $title = trim((string) ($fresh->document_title ?? $dcn->document_title ?? ''));
        foreach (self::intakeOfficeCodes('dcn', $dcnId, $fresh ?? $dcn) as $officeCode) {
            DcsNotificationService::notifyOfficeNonOriginatingRevisionDecision($officeCode, $dcnId, false, $title, $reason);
        }

        return array_merge(['ok' => true, 'message' => 'Non-originating revision request rejected.'], self::nonOriginApprovalState($fresh));
    }

    /**
     * Starts RFIU “Proceed to Register”: claims the intake and returns the Register URL.
     *
     * DEBUG: Proceed disabled / wrong register URL → isIntakeClaimedPending + registerContinueUrl.
     */
    public static function beginRegister(string $type, int $id): array
    {
        abort_unless(RegisterQueryHelper::canBrowseAllOfficeIntake(), 403);
        abort_if(\App\Services\DcsWorkingHoursService::isRestrictedNow(), 422, \App\Services\DcsWorkingHoursService::restrictionMessage());
        $type = strtolower($type);
        abort_unless(in_array($type, ['drf', 'dcn'], true), 404);
        $record = $type === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);
        abort_unless($record, 404);
        self::assertNonOriginApprovedIfNeeded($type, $id, $record);
        abort_if(self::isIntakeRegistered($type, $id), 422, 'This office intake is already registered.');

        $table = $type === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
        $target = DB::transaction(function () use ($type, $id, $table): array {
            $lockedRow = DB::table($table)->where('id', $id)->lockForUpdate()->first();
            abort_unless($lockedRow, 404);
            abort_if(self::isIntakeRegistered($type, $id), 422, 'This office intake is already registered.');
            abort_if(self::isIntakeClaimedPending($type, $id), 422, 'This request has already been proceeded to registration. Finish it in the open registration tab or continue it from Drafts.');

            $receivedAt = $lockedRow->rfio_received_at ?? null;
            $printNotifiedAt = $lockedRow->rfio_print_notified_at ?? null;
            $editUnlockedAt = $lockedRow->edit_unlocked_at ?? null;

            abort_if(
                ! empty($editUnlockedAt),
                422,
                'Wait for the submitting office to edit and resubmit this form before registration.'
            );
            $selfPrintBypass = \App\Services\DcsGovernanceService::isOfficeSelfPrintAllowed() || ! empty($lockedRow->office_printed_at);
            abort_if(empty($receivedAt), 422, 'Confirm receipt of the signed '.strtoupper($type).' first to unlock registration.');
            abort_if(empty($printNotifiedAt) && ! $selfPrintBypass, 422, 'Notify the submitting office that this form is correct before registration.');

            if ($type === 'dcn') {
                $linkedDrfId = self::findLinkedDrfIdForOfficeDcn($id);
                if ($linkedDrfId) {
                    $linkedDrf = DB::table('dcs_office_intake_drf')->where('id', $linkedDrfId)->lockForUpdate()->first();
                    abort_if(! $linkedDrf, 422, 'Linked Document Request Form not found.');
                    abort_if(! empty($linkedDrf->edit_unlocked_at), 422, 'Wait for the submitting office to edit and resubmit the linked Document Request Form before registration.');
                    if (empty($linkedDrf->rfio_received_at) && self::hasColumnCached('dcs_office_intake_drf', 'rfio_received_at')) {
                        DB::table('dcs_office_intake_drf')->where('id', $linkedDrfId)->update([
                            'rfio_received_at' => $receivedAt,
                            'rfio_received_by' => $lockedRow->rfio_received_by ?? (auth()->id() ?: null),
                            'updated_at' => now(),
                        ]);
                    }
                    if (empty($linkedDrf->rfio_print_notified_at) && self::hasColumnCached('dcs_office_intake_drf', 'rfio_print_notified_at')) {
                        DB::table('dcs_office_intake_drf')->where('id', $linkedDrfId)->update([
                            'rfio_print_notified_at' => $printNotifiedAt,
                            'rfio_print_notified_by' => $lockedRow->rfio_print_notified_by ?? (auth()->id() ?: null),
                            'updated_at' => now(),
                        ]);
                    }
                }
            } else {
                $linkedDcnId = self::findSourceDcnIdForOfficeDrf($id);
                if ($linkedDcnId) {
                    $linkedDcn = DB::table('dcs_office_intake_dcn')->where('id', $linkedDcnId)->lockForUpdate()->first();
                    abort_if(! $linkedDcn, 422, 'Linked Document Change Notice not found.');
                    abort_if(! empty($linkedDcn->edit_unlocked_at), 422, 'Wait for the submitting office to edit and resubmit the linked Document Change Notice before registration.');
                    if (empty($linkedDcn->rfio_received_at) && self::hasColumnCached('dcs_office_intake_dcn', 'rfio_received_at')) {
                        DB::table('dcs_office_intake_dcn')->where('id', $linkedDcnId)->update([
                            'rfio_received_at' => $receivedAt,
                            'rfio_received_by' => $lockedRow->rfio_received_by ?? (auth()->id() ?: null),
                            'updated_at' => now(),
                        ]);
                    }
                    if (empty($linkedDcn->rfio_print_notified_at) && self::hasColumnCached('dcs_office_intake_dcn', 'rfio_print_notified_at')) {
                        DB::table('dcs_office_intake_dcn')->where('id', $linkedDcnId)->update([
                            'rfio_print_notified_at' => $printNotifiedAt,
                            'rfio_print_notified_by' => $lockedRow->rfio_print_notified_by ?? (auth()->id() ?: null),
                            'updated_at' => now(),
                        ]);
                    }
                }
            }

            $target = self::registrationTarget($type, $id);
            self::claimOfficeIntake($type, $id);
            self::recordIntakeTrail($type, $id, 'proceeded_to_registration');
            if ($target['intakeType'] !== $type || (int) $target['intakeId'] !== $id) {
                self::claimOfficeIntake($target['intakeType'], (int) $target['intakeId']);
                self::recordIntakeTrail($target['intakeType'], (int) $target['intakeId'], 'proceeded_to_registration');
            }
            if ($type === 'dcn') {
                $linkedDrfId = self::findLinkedDrfIdForOfficeDcn($id);
                if ($linkedDrfId) {
                    self::claimOfficeIntake('drf', $linkedDrfId);
                    self::recordIntakeTrail('drf', $linkedDrfId, 'proceeded_to_registration');
                }
            }

            return $target;
        });

        session([
            'dcs_office_intake_pending' => [
                'type' => $target['intakeType'],
                'id' => $target['intakeId'],
            ],
        ]);
        cookie()->queue(cookie(
            'dcs_office_intake_pending',
            $target['intakeType'].':'.$target['intakeId'],
            120
        ));

        $beginLabel = self::formatIntakeLogLabel($type, $id);
        RegisterPersistHelper::logAdminChange(
            'Began registration from office ' . strtoupper($type)
            . ($beginLabel !== '' ? ' — ' . $beginLabel : '')
        );
        \App\Services\DcsAuditService::log(
            'office.intake.begin_register',
            'review_intake',
            null,
            null,
            [
                'intake_type' => $type,
                'intake_id' => $id,
                'register_type' => $target['registerType'] ?? null,
            ]
        );

        return [
            'ok' => true,
            'type' => $target['intakeType'],
            'id' => $target['intakeId'],
            'registerType' => $target['registerType'],
            'registerUrl' => $target['registerUrl'],
        ];
    }

    /**
     * Helper used for claim office intake.
     */
    private static function claimOfficeIntake(string $type, int $id): void
    {
        $type = strtolower($type);
        $table = $type === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
        if ($id < 1 || ! self::hasTableCached($table) || ! self::hasColumnCached($table, 'rfio_claimed_at')) {
            return;
        }

        DB::table($table)->where('id', $id)->whereNull('rfio_claimed_at')->update([
            'rfio_claimed_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Peer office DRF ids merged onto a shared syllabi registration (comma/JSON list).
     *
     * @return list<int>
     */
    public static function peerIntakeIdsFromRequest(?\Illuminate\Http\Request $request = null): array
    {
        $request = $request ?? request();
        $raw = $request?->input('office_intake_peer_ids', $request?->input('peer_intake_ids', ''));
        if (is_array($raw)) {
            return array_values(array_unique(array_filter(array_map('intval', $raw))));
        }
        $text = trim((string) $raw);
        if ($text === '') {
            return [];
        }
        if ($text[0] === '[') {
            $decoded = json_decode($text, true);
            if (is_array($decoded)) {
                return array_values(array_unique(array_filter(array_map('intval', $decoded))));
            }
        }

        return array_values(array_unique(array_filter(array_map(
            'intval',
            preg_split('/[\s,;|]+/', $text) ?: []
        ))));
    }

    /**
     * Helper used for pending register intake.
     */
    public static function pendingRegisterIntake(?\Illuminate\Http\Request $request = null): ?array
    {
        $type = strtolower(trim((string) ($request?->input('office_intake_type') ?? '')));
        $id = (int) ($request?->input('office_intake_id') ?? 0);
        if (in_array($type, ['drf', 'dcn'], true) && $id > 0) {
            return ['type' => $type, 'id' => $id];
        }

        $cookie = trim((string) ($request?->cookie('dcs_office_intake_pending') ?? ''));
        if (preg_match('/^(drf|dcn):(\d+)$/', $cookie, $cookieMatch) === 1) {
            return ['type' => $cookieMatch[1], 'id' => (int) $cookieMatch[2]];
        }

        $pending = session('dcs_office_intake_pending');
        if (is_array($pending)) {
            $type = strtolower(trim((string) ($pending['type'] ?? '')));
            $id = (int) ($pending['id'] ?? 0);
            if (in_array($type, ['drf', 'dcn'], true) && $id > 0) {
                return ['type' => $type, 'id' => $id];
            }
        }

        return null;
    }

    /**
     * Helper used for explicit register intake.
     * @return array{type: string, id: int}|null
     */
    public static function explicitRegisterIntake(?\Illuminate\Http\Request $request = null): ?array
    {
        $type = strtolower(trim((string) ($request?->input('office_intake_type') ?? '')));
        $id = (int) ($request?->input('office_intake_id') ?? 0);
        if (! in_array($type, ['drf', 'dcn'], true) || $id < 1) {
            return null;
        }

        $record = $type === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);
        if (! $record || (int) ($record->created_by ?? 0) < 1) {
            return null;
        }

        return ['type' => $type, 'id' => $id];
    }

    /**
     * A claimed office form stays "Submitted" when the registration save did not
     * carry the intake id. Link it once a controlled copy of that document
     * exists from the moment RFIU started registration.
     */
    public static function reconcileClaimedIntakesWithRegistrations(): void
    {
        static $done = false;
        if ($done || ! self::hasTableCached('dcs_masterlist_registration')) {
            return;
        }
        $done = true;

        try {
            if (! Cache::add('dcs.ofi.reconcile.lock', 1, 45)) {
                return;
            }
        } catch (\Throwable) {
            // Proceed without cross-request throttle if cache store is unavailable.
        }

        if (self::hasTableCached('dcs_office_intake_dcn')) {
            foreach (self::claimedUnregisteredRows('dcs_office_intake_dcn') as $row) {
                $requestId = self::registrationRequestIdAfterClaim($row, [
                    (string) ($row->document_no ?? ''),
                    (string) ($row->previous_document_no ?? ''),
                ], null);
                if ($requestId < 1) {
                    continue;
                }
                [$docNo, $docTitle] = self::masterlistIdentity($requestId);
                self::markIntakeRegistered('dcn', (int) $row->id, $requestId, $docNo, $docTitle, true);
                $linkedDrfId = self::findLinkedDrfIdForOfficeDcn((int) $row->id);
                if ($linkedDrfId) {
                    self::markIntakeRegistered('drf', $linkedDrfId, $requestId, $docNo, $docTitle, true);
                }
            }
        }

        if (self::hasTableCached('dcs_office_intake_drf')) {
            foreach (self::claimedUnregisteredRows('dcs_office_intake_drf') as $row) {
                $linkedDcnId = (int) ($row->source_office_dcn_id ?? 0);
                $numbers = [];
                if ($linkedDcnId > 0) {
                    $dcn = self::findOfficeDcn($linkedDcnId);
                    if ($dcn) {
                        $numbers = [
                            (string) ($dcn->document_no ?? ''),
                            (string) ($dcn->previous_document_no ?? ''),
                        ];
                    }
                }
                $requestId = self::registrationRequestIdAfterClaim(
                    $row,
                    $numbers,
                    (string) ($row->doc_title ?? '')
                );
                if ($requestId < 1) {
                    continue;
                }
                [$docNo, $docTitle] = self::masterlistIdentity($requestId);
                self::markIntakeRegistered('drf', (int) $row->id, $requestId, $docNo, $docTitle, true);
                if ($linkedDcnId > 0) {
                    self::markIntakeRegistered('dcn', $linkedDcnId, $requestId, $docNo, $docTitle, true);
                }
            }
        }
    }

    /**
     * Helper used for intake registration request ids.
     */
    private static function intakeRegistrationRequestIds(): array
    {
        $ids = [];
        foreach (['dcs_office_intake_dcn', 'dcs_office_intake_drf'] as $table) {
            if (! self::hasTableCached($table) || ! self::hasColumnCached($table, 'registered_request_id')) {
                continue;
            }
            $found = DB::table($table)
                ->whereNotNull('registered_request_id')
                ->where('registered_request_id', '>', 0)
                ->pluck('registered_request_id');
            foreach ($found as $id) {
                $ids[] = (int) $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Helper used for claimed unregistered rows.
     */
    private static function claimedUnregisteredRows(string $table)
    {
        $query = DB::table($table)->whereNotNull('rfio_claimed_at');
        if (self::hasColumnCached($table, 'rfio_registered_at')) {
            $query->whereNull('rfio_registered_at');
        }
        if (self::hasColumnCached($table, 'registered_request_id')) {
            $supportsDrafts = self::hasTableCached('dcs_document_requests') && RegisterQueryHelper::supportsDrafts();
            $query->where(function ($inner) use ($table, $supportsDrafts) {
                $inner->whereNull($table . '.registered_request_id')
                    ->orWhere($table . '.registered_request_id', 0);
                if ($supportsDrafts) {
                    $inner->orWhereExists(function ($draftSub) use ($table) {
                        $draftSub->select(DB::raw(1))
                            ->from('dcs_document_requests as ofi_open_dr')
                            ->whereColumn('ofi_open_dr.id', $table . '.registered_request_id')
                            ->where('ofi_open_dr.is_draft', true);
                    });
                }
            });
        }

        return $query->get();
    }

    /**
     * Helper used for registration request id after claim.
     */
    private static function registrationRequestIdAfterClaim(object $row, array $docNos, ?string $title): int
    {
        $claimedAt = $row->rfio_claimed_at ?? null;
        if (! $claimedAt) {
            return 0;
        }

        $docNos = array_values(array_unique(array_filter(array_map(
            static fn ($value) => mb_strtolower(trim((string) $value)),
            $docNos
        ))));
        $title = mb_strtolower(trim((string) $title));

        $query = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->where('ml.created_at', '>=', $claimedAt);
        RegisterQueryHelper::applyExcludeDrafts($query, 'dr');
        RegisterQueryHelper::applyNotDeleted($query, 'dr');

        if ($docNos !== []) {
            $hasRevisedFrom = self::hasColumnCached('dcs_masterlist_registration', 'revised_from_doc_no');
            $query->where(function ($inner) use ($docNos, $hasRevisedFrom) {
                foreach ($docNos as $no) {
                    $inner->orWhereRaw('LOWER(TRIM(ml.doc_no)) = ?', [$no]);
                    if ($hasRevisedFrom) {
                        $inner->orWhereRaw("LOWER(TRIM(COALESCE(ml.revised_from_doc_no, ''))) = ?", [$no]);
                    }
                }
            });
            $takenIds = self::intakeRegistrationRequestIds();
            if ($takenIds !== []) {
                $query->whereNotIn('ml.request_id', $takenIds);
            }
        } elseif ($title !== '') {
            $query->whereRaw('LOWER(TRIM(ml.doc_title)) = ?', [$title]);
        } else {
            return 0;
        }

        return (int) ($query->orderBy('ml.id')->value('ml.request_id') ?? 0);
    }

    /**
     * Helper used for masterlist identity.
     */
    private static function masterlistIdentity(int $requestId): array
    {
        $ml = DB::table('dcs_masterlist_registration')
            ->where('request_id', $requestId)
            ->orderByDesc('id')
            ->first(['doc_no', 'doc_title']);
        $title = trim((string) ($ml->doc_title ?? ''));

        return [
            trim((string) ($ml->doc_no ?? '')),
            $title !== '' ? $title : null,
        ];
    }

    /**
     * Document numbers and titles the office put on this DCN/DRF.
     * A DRF created from a DCN uses that DCN's document as well.
     * @return array{numbers: list<string>, titles: list<string>}
     */
    private static function intakeIdentity(string $type, object $record): array
    {
        $type = strtolower($type);
        $numbers = [];
        $titles = [];
        $push = static function (array &$bucket, mixed $value): void {
            $value = mb_strtolower(trim((string) $value));
            if ($value !== '') {
                $bucket[] = $value;
            }
        };

        if ($type === 'dcn') {
            $push($numbers, $record->document_no ?? '');
            $push($numbers, $record->previous_document_no ?? '');
            $push($titles, $record->document_title ?? '');
        } else {
            $push($titles, $record->doc_title ?? '');
            $dcnId = (int) ($record->source_office_dcn_id ?? 0);
            if ($dcnId > 0) {
                $dcn = self::findOfficeDcn($dcnId);
                if ($dcn) {
                    $linked = self::intakeIdentity('dcn', $dcn);
                    $numbers = array_merge($numbers, $linked['numbers']);
                    $titles = array_merge($titles, $linked['titles']);
                }
            }
        }

        return [
            'numbers' => array_values(array_unique($numbers)),
            'titles' => array_values(array_unique($titles)),
        ];
    }

    /**
     * Checks whether a finished registration matches the office intake so it can be closed/linked.
     *
     * DEBUG: office not notified after register → match failed here / closePendingIntake*.
     */
    public static function registrationMatchesIntake(
        string $type,
        object $record,
        string $docNo,
        ?string $docTitle = null,
        ?string $revisedFromDocNo = null
    ): bool {
        $identity = self::intakeIdentity($type, $record);
        $needles = [];
        foreach ([$docNo, $revisedFromDocNo] as $value) {
            $value = mb_strtolower(trim((string) $value));
            if ($value !== '') {
                $needles[] = $value;
            }
        }
        foreach ($needles as $needle) {
            if (in_array($needle, $identity['numbers'], true)) {
                return true;
            }
        }

        $savedTitle = mb_strtolower(trim((string) $docTitle));

        return $savedTitle !== '' && in_array($savedTitle, $identity['titles'], true);
    }

    /**
     * Close the pending office DCN/DRF after registration only when this document
     * is the one that office created. A different document must not notify them.
     * @return list<string> submitting offices that were notified
     */
    public static function closePendingIntakeForRegistration(
        string $type,
        int $id,
        int $requestId,
        string $docNo,
        ?string $docTitle = null,
        ?string $revisedFromDocNo = null,
        bool $deferRegisteredNotify = false,
        bool $requireIdentityMatch = true
    ): array {
        $type = strtolower($type);
        $record = $type === 'dcn' ? self::findOfficeDcn($id) : ($type === 'drf' ? self::findOfficeDrf($id) : null);
        if (! $record || $id < 1 || $requestId < 1) {
            self::clearPendingRegisterIntake();

            return [];
        }

        $pairType = null;
        $pairId = null;
        if ($type === 'dcn') {
            $pairType = 'drf';
            $pairId = self::findLinkedDrfIdForOfficeDcn($id);
        } else {
            $pairType = 'dcn';
            $pairId = self::findSourceDcnIdForOfficeDrf($id);
        }

        // Explicit Proceed-to-Registration (office_intake_id posted) must close the
        // intake even when admin syllabi pack title differs from the office request title.
        if ($requireIdentityMatch
            && ! self::registrationMatchesIntake($type, $record, $docNo, $docTitle, $revisedFromDocNo)
        ) {
            self::releaseUnregisteredClaim($type, $id);
            if ($pairType && $pairId) {
                self::releaseUnregisteredClaim($pairType, (int) $pairId);
            }
            self::clearPendingRegisterIntake();

            return [];
        }

        $codes = self::intakeSubmitterOfficeCodes($record);
        self::markIntakeRegistered($type, $id, $requestId, $docNo, $docTitle, ! $deferRegisteredNotify, $deferRegisteredNotify);
        if ($pairType && $pairId) {
            $pair = $pairType === 'dcn' ? self::findOfficeDcn((int) $pairId) : self::findOfficeDrf((int) $pairId);
            if ($pair) {
                foreach (self::intakeSubmitterOfficeCodes($pair) as $code) {
                    $codes[] = $code;
                }
            }
            self::markIntakeRegistered($pairType, (int) $pairId, $requestId, $docNo, $docTitle, ! $deferRegisteredNotify, $deferRegisteredNotify);
        }

        // Shared syllabi: close peer pending DRFs merged onto this same registration.
        if ($type === 'drf') {
            foreach (self::peerIntakeIdsFromRequest(request()) as $peerId) {
                if ($peerId === $id || ($pairType === 'drf' && $peerId === (int) $pairId)) {
                    continue;
                }
                if (self::isIntakeRegistered('drf', $peerId)) {
                    continue;
                }
                $peer = self::findOfficeDrf($peerId);
                if (! $peer) {
                    continue;
                }
                foreach (self::intakeSubmitterOfficeCodes($peer) as $code) {
                    $codes[] = $code;
                }
                self::markIntakeRegistered('drf', $peerId, $requestId, $docNo, $docTitle, ! $deferRegisteredNotify, $deferRegisteredNotify);
            }
        }

        return collect($codes)
            ->map(fn ($code) => strtoupper(trim((string) $code)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Removes or clears data for clear pending register intake.
     */
    public static function clearPendingRegisterIntake(): void
    {
        session()->forget('dcs_office_intake_pending');
        cookie()->queue(cookie()->forget('dcs_office_intake_pending'));
    }

    /**
     * Helper used for release unregistered claim.
     */
    private static function releaseUnregisteredClaim(string $type, int $id): void
    {
        $type = strtolower($type);
        if (! in_array($type, ['drf', 'dcn'], true) || $id < 1 || self::isIntakeRegistered($type, $id)) {
            return;
        }

        $table = $type === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
        if (! self::hasTableCached($table) || ! self::hasColumnCached($table, 'rfio_claimed_at')) {
            return;
        }

        DB::table($table)->where('id', $id)->whereNull('rfio_registered_at')->update([
            'rfio_claimed_at' => null,
            'updated_at' => now(),
        ]);
    }

    /**
     * Called inside the register save transaction. Locks the office intake row being
     * registered (SELECT ... FOR UPDATE) and returns an error message when another admin
     * already registered it, so two concurrent saves cannot create two register records.
     */
    public static function lockAndAssertIntakeNotRegistered(\Illuminate\Http\Request $request, int $excludeRequestId = 0): ?string
    {
        // Rely on the form-posted explicit intake ID (not only the Proceed cookie/session,
        // which Tab 1 clears on save — otherwise Tab 2 would bypass this guard!).
        $explicit = self::explicitRegisterIntake($request);
        if (! $explicit
            || ! in_array($explicit['type'], ['drf', 'dcn'], true)
            || (int) $explicit['id'] < 1) {
            return null;
        }

        $table = $explicit['type'] === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
        if (! self::hasTableCached($table)) {
            return null;
        }
        $row = DB::table($table)->where('id', (int) $explicit['id'])->lockForUpdate()->first();
        if (! $row) {
            return null;
        }
        $label = strtoupper($explicit['type']);
        $regId = (int) ($row->registered_request_id ?? 0);
        $isSelfRegisteredEdit = $excludeRequestId > 0 && $regId === $excludeRequestId;

        if (! $isSelfRegisteredEdit && ! empty($row->rfio_registered_at)) {
            return "This office {$label} has already been registered (in another tab or by another admin). Duplicate registration was blocked.";
        }
        if (! $isSelfRegisteredEdit && $regId > 0 && self::hasTableCached('dcs_document_requests')) {
            $reg = DB::table('dcs_document_requests')->where('id', $regId)->first();
            if ($reg && empty($reg->is_draft) && empty($reg->deleted_at)) {
                return "This office {$label} has already been registered (in another tab or by another admin). Duplicate registration was blocked.";
            }
        }

        return null;
    }

    /**
     * Link office intake → draft/registration request without notifying the office.
     * Used when RFIU saves a draft from Proceed to Registration.
     */
    public static function linkIntakeToRegistrationRequest(string $type, int $intakeId, int $requestId): void
    {
        $type = strtolower($type);
        if (! in_array($type, ['drf', 'dcn'], true) || $intakeId < 1 || $requestId < 1) {
            return;
        }

        $table = $type === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
        if (! self::hasTableCached($table) || ! self::hasColumnCached($table, 'registered_request_id')) {
            return;
        }

        $update = ['updated_at' => now(), 'registered_request_id' => $requestId];
        if (self::hasColumnCached($table, 'rfio_claimed_at')) {
            $update['rfio_claimed_at'] = now();
        }
        DB::table($table)->where('id', $intakeId)->update($update);
        self::recordIntakeTrail($type, $intakeId, 'registered', null);

        $pairId = $type === 'dcn'
            ? self::findLinkedDrfIdForOfficeDcn($intakeId)
            : self::findSourceDcnIdForOfficeDrf($intakeId);
        if ($pairId) {
            $pairType = $type === 'dcn' ? 'drf' : 'dcn';
            $pairTable = $pairType === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
            if (self::hasTableCached($pairTable) && self::hasColumnCached($pairTable, 'registered_request_id')) {
                $pairUpdate = ['updated_at' => now(), 'registered_request_id' => $requestId];
                if (self::hasColumnCached($pairTable, 'rfio_claimed_at')) {
                    $pairUpdate['rfio_claimed_at'] = now();
                }
                DB::table($pairTable)->where('id', (int) $pairId)->update($pairUpdate);
            }
        }
    }

    /**
     * Marks an office intake as registered and links it to the controlled document request.
     *
     * DEBUG: still pending after register → linkIntakeToRegistrationRequest + this method.
     */
    public static function markIntakeRegistered(
        string $type,
        int $intakeId,
        int $requestId,
        string $docNo,
        ?string $docTitle = null,
        bool $notifyOffice = true,
        bool $deferRegisteredNotify = false
    ): void {
        $type = strtolower($type);
        if (! in_array($type, ['drf', 'dcn'], true) || $intakeId < 1 || $requestId < 1) {
            return;
        }

        $table = $type === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
        $record = $type === 'dcn' ? self::findOfficeDcn($intakeId) : self::findOfficeDrf($intakeId);
        if (! $record) {
            return;
        }

        $now = now();
        $update = ['updated_at' => $now];
        // Keep office-intake rows detached from dcs_document_requests. Attaching
        // request_id here made Update/Database hide the controlled registration
        // via applyExcludeOfficeIntakeRequests().
        if (self::hasColumnCached($table, 'request_id')) {
            $update['request_id'] = null;
        }
        if (self::hasColumnCached($table, 'rfio_registered_at')) {
            $update['rfio_registered_at'] = $now;
        }
        if (self::hasColumnCached($table, 'rfio_claimed_at')) {
            $update['rfio_claimed_at'] = $now;
        }
        if (self::hasColumnCached($table, 'registered_request_id')) {
            $update['registered_request_id'] = $requestId;
        }
        if (self::hasColumnCached($table, 'registered_notify_pending')) {
            $update['registered_notify_pending'] = $deferRegisteredNotify && ! $notifyOffice;
        }
        if (self::hasColumnCached($table, 'edit_unlocked_at')) {
            $update['edit_unlocked_at'] = null;
            $update['edit_unlocked_by'] = null;
            $update['edit_unlock_reason'] = null;
        }
        DB::table($table)->where('id', $intakeId)->update($update);
        self::recordIntakeTrail($type, $intakeId, 'registered', null);

        self::ensureIntakeOfficeOnMasterlistSources($type, $intakeId, $requestId, $record);

        DcsNotificationService::dismissOfficeIntakeNotifications($type, $intakeId);
        session()->forget('dcs_office_intake_pending');
        cookie()->queue(cookie()->forget('dcs_office_intake_pending'));

        $linkedLabel = trim(($docNo !== '' ? $docNo . ($docTitle ? ': ' : '') : '') . (string) ($docTitle ?? ''));
        RegisterPersistHelper::logAdminChange(
            'Linked office ' . strtoupper($type) . ' to registration'
            . ($linkedLabel !== '' ? ' — ' . $linkedLabel : '')
        );
        \App\Services\DcsAuditService::log(
            'office.intake.registered',
            'review_intake',
            $requestId,
            null,
            [
                'intake_type' => $type,
                'intake_id' => $intakeId,
                'doc_no' => $docNo,
                'title' => $docTitle,
            ]
        );

        if (! $notifyOffice || $deferRegisteredNotify) {
            return;
        }

        self::sendIntakeRegisteredNotification($type, $intakeId, $record, $docNo, $docTitle);
    }

    /**
     * After RDP appraisal finishes for a DCS registration that came from office intake,
     * notify the office that created the DRF/DCN (deferred from register time).
     *
     * DEBUG: missing/wrong bell notice → check here.
     */
    public static function notifyPendingIntakeRegistrationAfterAppraisal(int $requestId): void
    {
        if ($requestId < 1) {
            return;
        }

        foreach (['drf' => 'dcs_office_intake_drf', 'dcn' => 'dcs_office_intake_dcn'] as $type => $table) {
            if (! self::hasTableCached($table) || ! self::hasColumnCached($table, 'registered_request_id')) {
                continue;
            }
            $query = DB::table($table)->where('registered_request_id', $requestId);
            if (self::hasColumnCached($table, 'registered_notify_pending')) {
                $query->where('registered_notify_pending', true);
            }
            foreach ($query->orderBy('id')->get() as $row) {
                $intakeId = (int) ($row->id ?? 0);
                if ($intakeId < 1) {
                    continue;
                }
                $docNo = trim((string) ($row->previous_document_no ?? $row->document_no ?? ''));
                $docTitle = trim((string) ($type === 'dcn' ? ($row->document_title ?? '') : ($row->doc_title ?? '')));
                self::sendIntakeRegisteredNotification($type, $intakeId, $row, $docNo, $docTitle !== '' ? $docTitle : null);
                if (self::hasColumnCached($table, 'registered_notify_pending')) {
                    DB::table($table)->where('id', $intakeId)->update([
                        'registered_notify_pending' => false,
                        'updated_at' => now(),
                    ]);
                }
            }
        }
    }

    /**
     * Sends a notification for send intake registered notification.
     *
     * DEBUG: missing/wrong bell notice → check here.
     */
    private static function sendIntakeRegisteredNotification(
        string $type,
        int $intakeId,
        object $record,
        string $docNo,
        ?string $docTitle = null
    ): void {
        $submitterCodes = self::intakeSubmitterOfficeCodes($record);
        if ($submitterCodes === []) {
            return;
        }

        $title = trim((string) ($docTitle
            ?? ($type === 'dcn' ? ($record->document_title ?? '') : ($record->doc_title ?? ''))
        ));
        $docNo = trim($docNo);
        $formLabel = $type === 'dcn' ? 'Document Change Notice' : 'Document Request Form';
        $titlePart = $title !== '' ? " \"{$title}\"" : '';
        $docPart = $docNo !== '' ? " as {$docNo}" : '';
        $message = "Your {$formLabel}{$titlePart} was registered{$docPart}.";
        $url = '/dcs/office/'.$type.'/'.$intakeId.'?registered=1';

        foreach ($submitterCodes as $officeCode) {
            DcsNotificationService::createNotification($officeCode, $message, $url);
        }
    }

    /**
     * Submitter office codes for a registration that came from office DRF/DCN intake.
     * Used so Incoming-distribution notices never go to the office that filed the request.
     * @return list<string>
     */
    public static function submitterOfficeCodesForRequest(int $requestId, ?Request $request = null): array
    {
        $codes = [];
        if ($requestId > 0) {
            foreach (['drf' => 'dcs_office_intake_drf', 'dcn' => 'dcs_office_intake_dcn'] as $type => $table) {
                if (! self::hasTableCached($table) || ! self::hasColumnCached($table, 'registered_request_id')) {
                    continue;
                }
                $rows = DB::table($table)
                    ->where('registered_request_id', $requestId)
                    ->orderBy('id')
                    ->get();
                foreach ($rows as $row) {
                    foreach (self::intakeSubmitterOfficeCodes($row) as $code) {
                        $codes[] = $code;
                    }
                }
            }
        }

        // Pending claim (not linked yet) — still skip that office during first publish.
        $pending = self::pendingRegisterIntake($request);
        if (is_array($pending)
            && in_array(($pending['type'] ?? ''), ['drf', 'dcn'], true)
            && (int) ($pending['id'] ?? 0) > 0
        ) {
            $type = (string) $pending['type'];
            $id = (int) $pending['id'];
            $record = $type === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);
            if ($record) {
                foreach (self::intakeSubmitterOfficeCodes($record) as $code) {
                    $codes[] = $code;
                }
            }
        }

        return collect($codes)
            ->map(fn ($c) => strtoupper(trim((string) $c)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Office code(s) for the account that created the office intake form.
     * @return list<string>
     */
    public static function intakeSubmitterOfficeCodes(object $record): array
    {
        $officeTbl = self::hasTableCached('sys_office') ? 'sys_office' : 'office';
        $recordId = (int) ($record->id ?? 0);
        $isDcn = property_exists($record, 'dcn_no') || property_exists($record, 'document_title');
        $linkTable = $isDcn ? self::DCN_OFFICES_TABLE : self::DRF_OFFICES_TABLE;
        $linkFk = $isDcn ? 'office_intake_dcn_id' : 'office_intake_drf_id';

        // Prefer the submitting office recorded on the intake form itself (so if the creator later
        // transfers to another office, notifications still go to the form's owning office, not their new office).
        $linkedOfficeIds = [];
        if ($recordId > 0 && self::hasTableCached($linkTable)) {
            $linkedOfficeIds = DB::table($linkTable)
                ->where($linkFk, $recordId)
                ->orderBy('id')
                ->pluck('office_id')
                ->map(fn ($id) => (int) $id)
                ->filter(fn ($id) => $id > 0)
                ->values()
                ->all();
        }

        $createdBy = (int) ($record->created_by ?? 0);
        $submitterOfficeId = 0;
        if ($createdBy > 0) {
            $accDetailsTbl = self::hasTableCached('sys_account_details') ? 'sys_account_details' : 'account_details';
            $submitterOfficeId = (int) (DB::table($accDetailsTbl)->where('account_id', $createdBy)->value('office_id') ?? 0);
        }

        // If the creator is still in one of the form's owning offices, target that office;
        // otherwise target the form's first (submitting) owning office — never the creator's new office.
        $targetOfficeId = 0;
        if ($linkedOfficeIds !== []) {
            $targetOfficeId = ($submitterOfficeId > 0 && in_array($submitterOfficeId, $linkedOfficeIds, true))
                ? $submitterOfficeId
                : $linkedOfficeIds[0];
        } else {
            $targetOfficeId = $submitterOfficeId;
        }

        if ($targetOfficeId < 1) {
            return [];
        }

        $codes = [];
        $code = strtoupper(trim((string) (DB::table($officeTbl)->where('id', $targetOfficeId)->value('office_code') ?? '')));
        if ($code !== '') {
            $codes[] = $code;
        }
        foreach (DcsNotificationService::officeCodesFromIds([$targetOfficeId]) as $fromId) {
            $codes[] = $fromId;
        }

        // Include RFIU/RFOIU when the submitter belongs there (limited intake staff).
        // Other offices are unaffected — this list is only the creator's office.
        return collect($codes)
            ->map(fn ($c) => strtoupper(trim((string) $c)))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Guarantee the submitting office appears as a masterlist Source Unit
     * (keeps Source Unit in sync with the intake office that submitted the form).
     */
    private static function ensureIntakeOfficeOnMasterlistSources(
        string $type,
        int $intakeId,
        int $requestId,
        object $record
    ): void {
        if (! self::hasTableCached('dcs_masterlist_registration')
            || ! self::hasTableCached('dcs_masterlist_source_offices')
            || $requestId < 1) {
            return;
        }

        $masterlistId = (int) (DB::table('dcs_masterlist_registration')
            ->where('request_id', $requestId)
            ->orderByDesc('id')
            ->value('id') ?? 0);
        if ($masterlistId < 1) {
            return;
        }

        $officeIds = [];
        $sourceOffices = $type === 'dcn' ? self::dcnSourceOffices($intakeId) : self::drfSourceOffices($intakeId);
        foreach ($sourceOffices as $row) {
            $oid = (int) ($row->office_id ?? 0);
            if ($oid > 0) {
                $officeIds[] = $oid;
            }
        }

        // Only fall back to the creator's current office if the intake record has no recorded source offices
        // (prevents attaching the creator's new office if they transferred after submitting).
        if ($officeIds === []) {
            $createdBy = (int) ($record->created_by ?? 0);
            if ($createdBy > 0) {
                $accDetailsTbl = self::hasTableCached('sys_account_details') ? 'sys_account_details' : 'account_details';
                $submitterOfficeId = (int) (DB::table($accDetailsTbl)
                    ->where('account_id', $createdBy)
                    ->value('office_id') ?? 0);
                if ($submitterOfficeId > 0) {
                    $officeIds[] = $submitterOfficeId;
                }
            }
        }

        $officeIds = array_values(array_unique(array_filter($officeIds)));
        if ($officeIds === []) {
            return;
        }

        $now = now();
        foreach ($officeIds as $officeId) {
            $exists = DB::table('dcs_masterlist_source_offices')
                ->where('masterlist_id', $masterlistId)
                ->where('office_id', $officeId)
                ->exists();
            if ($exists) {
                continue;
            }
            DB::table('dcs_masterlist_source_offices')->insert([
                'masterlist_id' => $masterlistId,
                'office_id' => $officeId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * RFIU returns an incorrect office intake so the submitting office can edit it.
     * @return array<string, mixed>
     */
    public static function unlockForEdit(string $type, int $id, string $reason): array
    {
        abort_unless(RegisterQueryHelper::canBrowseAllOfficeIntake(), 403);

        $type = strtolower($type);
        abort_unless(in_array($type, ['drf', 'dcn'], true), 404);
        $table = $type === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
        $record = $type === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);
        abort_unless($record, 404);
        abort_if(self::isIntakeRegistered($type, $id), 422, 'This submission is already registered and cannot be returned for edit.');
        abort_if(
            ! empty($record->rfio_print_notified_at),
            422,
            'This submission was already marked correct and the office was notified to print and sign. Enable edit is no longer available.'
        );

        if (! self::hasColumnCached($table, 'edit_unlocked_at')) {
            abort(422, 'Edit unlock is not available yet. Please run migrations.');
        }

        $reason = strip_tags(html_entity_decode((string) $reason, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $reason = trim(preg_replace('/\s+/u', ' ', str_replace("\0", '', $reason)) ?? '');
        $reason = mb_substr($reason, 0, 1000);
        abort_if($reason === '' || mb_strlen($reason) < 5, 422, 'Please provide a short reason (at least 5 characters).');

        $now = now();
        $userId = (int) auth()->id();
        $unlockPayload = [
            'edit_unlocked_at' => $now,
            'edit_unlocked_by' => $userId > 0 ? $userId : null,
            'edit_unlock_reason' => mb_substr($reason, 0, 1000),
            'updated_at' => $now,
        ];
        DB::table($table)->where('id', $id)->update($unlockPayload);
        self::recordIntakeTrail($type, $id, 'returned_for_correction', $reason);

        // Paired DCN + DRF: always unlock both together so the office can correct both forms.
        $peerType = $type === 'dcn' ? 'drf' : 'dcn';
        $peerTable = $peerType === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
        $peerId = $type === 'dcn'
            ? self::findLinkedDrfIdForOfficeDcn($id)
            : self::findSourceDcnIdForOfficeDrf($id);
        $peerUnlocked = false;
        if (
            $peerId
            && ! self::isIntakeRegistered($peerType, $peerId)
            && self::hasTableCached($peerTable)
            && self::hasColumnCached($peerTable, 'edit_unlocked_at')
        ) {
            DB::table($peerTable)->where('id', $peerId)->update($unlockPayload);
            self::recordIntakeTrail($peerType, $peerId, 'returned_for_correction', $reason);
            $peerUnlocked = true;
        }
        self::bumpOfficeInventoryCache();

        $formLabel = $peerUnlocked
            ? 'Document Change Notice & Document Request Form'
            : ($type === 'dcn' ? 'Document Change Notice' : 'Document Request Form');
        $title = trim((string) ($type === 'dcn' ? ($record->document_title ?? '') : ($record->doc_title ?? '')));
        $titlePart = $title !== '' ? " \"{$title}\"" : '';
        $message = $peerUnlocked
            ? "RFIU returned your {$formLabel}{$titlePart} for correction: {$reason}. You can edit and resubmit both forms now."
            : "RFIU returned your {$formLabel}{$titlePart} for correction: {$reason}. You can edit and resubmit it now.";
        $url = '/dcs/office/' . $type . '/' . $id . '/edit';

        foreach (self::intakeOfficeCodes($type, $id, $record) as $officeCode) {
            DcsNotificationService::createNotification($officeCode, $message, $url);
        }

        $record = $type === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);

        return array_merge([
            'ok' => true,
            'type' => $type,
            'id' => $id,
            'peerUnlocked' => $peerUnlocked,
            'peerType' => $peerUnlocked ? $peerType : null,
            'peerId' => $peerUnlocked ? $peerId : null,
        ], self::intakeEditState($record));
    }

    /**
     * Unlocks print for the office and sends the print-and-sign notification.
     *
     * DEBUG: office never got print unlock → DcsNotificationService + this method.
     * @return array<string, mixed>
     */
    private static function ensurePrintRemarksColumn(string $table): void
    {
        if (! self::hasTableCached($table) || self::hasColumnCached($table, 'rfio_print_remarks')) {
            return;
        }
        try {
            Schema::table($table, function (\Illuminate\Database\Schema\Blueprint $t) {
                $t->text('rfio_print_remarks')->nullable();
            });
            self::flushSchemaCache();
        } catch (\Throwable) {
            // Best effort; falls back cleanly if schema change is restricted.
        }
    }

    public static function notifyReadyForPrintSign(string $type, int $id, string $remarks = ''): array
    {
        abort_unless(RegisterQueryHelper::canBrowseAllOfficeIntake(), 403);
        abort_if(\App\Services\DcsWorkingHoursService::isRestrictedNow(), 422, \App\Services\DcsWorkingHoursService::restrictionMessage());

        $type = strtolower($type);
        abort_unless(in_array($type, ['drf', 'dcn'], true), 404);
        $table = $type === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
        self::ensureOfficePrintedColumns($table);
        self::ensurePrintRemarksColumn($table);
        $record = $type === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);
        abort_unless($record, 404);
        abort_if(self::isIntakeRegistered($type, $id), 422, 'This submission is already registered.');
        self::assertNonOriginApprovedIfNeeded($type, $id, $record);
        abort_if(
            ! empty($record->edit_unlocked_at),
            422,
            'Wait for the submitting office to edit and resubmit this form before notifying them to print and sign.'
        );

        $remarks = strip_tags(html_entity_decode($remarks, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $remarks = trim(preg_replace('/\s+/u', ' ', str_replace("\0", '', $remarks)) ?? '');
        $remarks = mb_substr($remarks, 0, 1000);

        $title = trim((string) ($type === 'dcn' ? ($record->document_title ?? '') : ($record->doc_title ?? '')));
        $officeCodes = self::intakeOfficeCodes($type, $id, $record);
        abort_if($officeCodes === [], 422, 'No submitting office found to notify.');

        $now = now();
        $userId = (int) auth()->id();
        if (self::hasColumnCached($table, 'rfio_print_notified_at')) {
            $update = [
                'rfio_print_notified_at' => $now,
                'rfio_print_notified_by' => $userId > 0 ? $userId : null,
                'updated_at' => $now,
            ];
            if (self::hasColumnCached($table, 'rfio_print_remarks')) {
                $update['rfio_print_remarks'] = $remarks !== '' ? $remarks : null;
            }
            // A fresh print notice means the office still needs to print again.
            if (self::hasColumnCached($table, 'office_printed_at')) {
                $update['office_printed_at'] = null;
            }
            if (self::hasColumnCached($table, 'office_printed_by')) {
                $update['office_printed_by'] = null;
            }
            DB::table($table)->where('id', $id)->update($update);
            self::recordIntakeTrail($type, $id, 'notified_print', $remarks !== '' ? $remarks : null);
            self::bumpOfficeInventoryCache();
        }

        $record = $type === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);
        $peer = self::linkedIntakePeer($type, $id);
        $peerAlsoNotified = false;

        // Linked DCN+DRF: one RFIU confirm marks both forms ready and sends a single pair notice.
        // Hold only when the peer is still unlocked for correction.
        if ($peer !== null && empty($peer['record']->rfio_print_notified_at ?? null)) {
            if (! empty($peer['record']->edit_unlocked_at)) {
                return array_merge([
                    'ok' => true,
                    'type' => $type,
                    'id' => $id,
                    'notifiedOffices' => $officeCodes,
                    'noticeHeld' => true,
                    'pairComplete' => false,
                    'peerAlsoNotified' => false,
                    'pairLabel' => strtoupper((string) $peer['type']),
                ], self::intakePrintNotifiedState($record));
            }

            $peerTable = $peer['type'] === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
            self::ensureOfficePrintedColumns($peerTable);
            self::ensurePrintRemarksColumn($peerTable);
            if (self::hasColumnCached($peerTable, 'rfio_print_notified_at')) {
                $peerUpdate = [
                    'rfio_print_notified_at' => $now,
                    'rfio_print_notified_by' => $userId > 0 ? $userId : null,
                    'updated_at' => $now,
                ];
                if (self::hasColumnCached($peerTable, 'rfio_print_remarks')) {
                    $peerUpdate['rfio_print_remarks'] = $remarks !== '' ? $remarks : null;
                }
                if (self::hasColumnCached($peerTable, 'office_printed_at')) {
                    $peerUpdate['office_printed_at'] = null;
                }
                if (self::hasColumnCached($peerTable, 'office_printed_by')) {
                    $peerUpdate['office_printed_by'] = null;
                }
                DB::table($peerTable)->where('id', (int) $peer['id'])->update($peerUpdate);
                self::recordIntakeTrail((string) $peer['type'], (int) $peer['id'], 'notified_print', $remarks !== '' ? $remarks : null);
                self::bumpOfficeInventoryCache();
                $peerAlsoNotified = true;
                $peer['record'] = $peer['type'] === 'dcn'
                    ? self::findOfficeDcn((int) $peer['id'])
                    : self::findOfficeDrf((int) $peer['id']);
            }
        }

        $peerNotified = $peer === null || ! empty($peer['record']->rfio_print_notified_at ?? null);
        $noticeHeld = $peer !== null && ! $peerNotified;
        $sent = 0;

        if (! $noticeHeld) {
            foreach ($officeCodes as $officeCode) {
                $ok = $peer
                    ? DcsNotificationService::notifyOfficeIntakePairReadyForPrintSign(
                        $officeCode,
                        $type === 'dcn' ? $id : (int) $peer['id'],
                        $type === 'drf' ? $id : (int) $peer['id'],
                        $title,
                        $remarks
                    )
                    : DcsNotificationService::notifyOfficeIntakeReadyForPrintSign($officeCode, $type, $id, $title, $remarks);
                if ($ok) {
                    $sent++;
                }
            }
            abort_if($sent < 1, 422, 'Could not send notification to the submitting office.');
        }

        return array_merge([
            'ok' => true,
            'type' => $type,
            'id' => $id,
            'notifiedOffices' => $officeCodes,
            'noticeHeld' => $noticeHeld,
            'pairComplete' => $peer === null || $peerNotified,
            'peerAlsoNotified' => $peerAlsoNotified || ($peer !== null && $peerNotified),
            'pairLabel' => $peer ? strtoupper((string) $peer['type']) : '',
        ], self::intakePrintNotifiedState($record));
    }

    /**
     * Helper used for linked intake peer.
     */
    private static function linkedIntakePeer(string $type, int $id): ?array
    {
        $type = strtolower($type);
        if ($type === 'dcn') {
            $peerId = self::findLinkedDrfIdForOfficeDcn($id);
            if (! $peerId) {
                return null;
            }
            $peer = self::findOfficeDrf($peerId);

            return $peer ? ['type' => 'drf', 'id' => $peerId, 'record' => $peer] : null;
        }

        $peerId = self::findSourceDcnIdForOfficeDrf($id);
        if (! $peerId) {
            return null;
        }
        $peer = self::findOfficeDcn($peerId);

        return $peer ? ['type' => 'dcn', 'id' => $peerId, 'record' => $peer] : null;
    }

    /**
     * Helper used for intake print notified state.
     * @return array{printNotified: bool, printNotifiedAt: string|null, printNotifiedBy: string|null}
     */
    public static function intakePrintNotifiedState(object $record): array
    {
        $at = $record->rfio_print_notified_at ?? null;
        $byId = (int) ($record->rfio_print_notified_by ?? 0);
        $notified = ! empty($at);

        return [
            'printNotified' => $notified,
            'printNotifiedAt' => $notified
                ? \Carbon\Carbon::parse($at)->timezone('Asia/Manila')->format('M d, Y g:i A')
                : null,
            'printNotifiedBy' => $notified && $byId > 0 ? self::displayNameForUser($byId) : null,
            'printNotifyRemarks' => $notified ? (trim((string) ($record->rfio_print_remarks ?? '')) ?: null) : null,
        ];
    }

    /**
     * Helper used for intake office codes.
     */
    private static function intakeOfficeCodes(string $type, int $id, object $record): array
    {
        $officeCodes = [];
        $officeIds = [];

        $sourceOffices = $type === 'dcn' ? self::dcnSourceOffices($id) : self::drfSourceOffices($id);
        foreach ($sourceOffices as $row) {
            $code = strtoupper(trim((string) ($row->office_code ?? '')));
            if ($code !== '') {
                $officeCodes[] = $code;
            }
            $oid = (int) ($row->office_id ?? 0);
            if ($oid > 0) {
                $officeIds[] = $oid;
            }
        }

        // Only fall back to the creator's current office when the intake form has no recorded source offices.
        // If the creator later transferred to a different office, notifications must stay with the form's
        // original submitting office and must NOT be sent to the creator's new office.
        if ($officeCodes === [] && $officeIds === []) {
            $createdBy = (int) ($record->created_by ?? 0);
            if ($createdBy > 0) {
                $accDetailsTbl = self::hasTableCached('sys_account_details') ? 'sys_account_details' : 'account_details';
                $officeTbl = self::hasTableCached('sys_office') ? 'sys_office' : 'office';
                $submitter = DB::table($accDetailsTbl . ' as ad')
                    ->join($officeTbl . ' as o', 'o.id', '=', 'ad.office_id')
                    ->where('ad.account_id', $createdBy)
                    ->select('o.id', 'o.office_code')
                    ->first();
                if ($submitter) {
                    $code = strtoupper(trim((string) ($submitter->office_code ?? '')));
                    if ($code !== '') {
                        $officeCodes[] = $code;
                    }
                    $oid = (int) ($submitter->id ?? 0);
                    if ($oid > 0) {
                        $officeIds[] = $oid;
                    }
                }
            }
        }

        foreach (DcsNotificationService::officeCodesFromIds($officeIds) as $code) {
            $officeCodes[] = $code;
        }

        $rfio = strtoupper(trim((string) RegisterQueryHelper::rfioNotificationOfficeCode()));

        $codes = collect($officeCodes)
            ->map(fn ($code) => strtoupper(trim((string) $code)))
            ->filter()
            ->unique()
            ->values();

        $rfioCodes = collect(RegisterQueryHelper::rfioOfficeCodes())
            ->map(fn ($code) => strtoupper(trim((string) $code)))
            ->filter()
            ->all();
        if ($rfio !== '') {
            $rfioCodes[] = $rfio;
        }
        $rfioCodes = array_values(array_unique($rfioCodes));

        // Prefer non-RFIU client offices. If the submitter is in RFIU/RFOIU (same office
        // as Document Controllers), still notify that office — limited-DCS staff see it;
        // full Document Controllers have client notices filtered from their bell.
        $withoutRfio = $codes
            ->reject(fn ($code) => in_array(strtoupper(trim((string) $code)), $rfioCodes, true))
            ->values();

        return $withoutRfio->isNotEmpty() ? $withoutRfio->all() : $codes->all();
    }

    /**
     * Helper used for intake submission meta.
     */
    public static function intakeSubmissionMeta(object $record, string $type, int $id): array
    {
        $offices = $type === 'dcn' ? self::dcnSourceOffices($id) : self::drfSourceOffices($id);
        $office = $offices
            ->map(fn ($row) => trim((string) ($row->office_name ?? '')) ?: trim((string) ($row->office_code ?? '')))
            ->filter()
            ->unique()
            ->implode(', ');

        if ($office === '') {
            $office = self::officeLabelForUser((int) ($record->created_by ?? 0));
        }

        $submitter = self::displayNameForUser((int) ($record->created_by ?? 0));
        $submittedAt = ! empty($record->created_at)
            ? \Carbon\Carbon::parse($record->created_at)->timezone('Asia/Manila')->format('M d, Y g:i A')
            : '—';

        return [
            'office' => $office !== '' ? $office : 'Unknown office',
            'submitter' => $submitter !== '' ? $submitter : 'Unknown submitter',
            'submittedAt' => $submittedAt,
        ];
    }

    /**
     * Helper used for office label for user.
     */
    public static function officeLabelForUser(int $userId): string
    {
        if ($userId <= 0) {
            return '';
        }

        $accDetailsTbl = self::hasTableCached('sys_account_details') ? 'sys_account_details' : 'account_details';
        $officeTbl = self::hasTableCached('sys_office') ? 'sys_office' : 'office';

        $row = DB::table($accDetailsTbl . ' as ad')
            ->join($officeTbl . ' as o', 'o.id', '=', 'ad.office_id')
            ->where('ad.account_id', $userId)
            ->select('o.office_name', 'o.office_code')
            ->first();

        if (! $row) {
            return '';
        }

        $name = trim((string) ($row->office_name ?? ''));

        return $name !== '' ? $name : trim((string) ($row->office_code ?? ''));
    }

    /**
     * Helper used for display name for user.
     */
    public static function displayNameForUser(int $userId): string
    {
        if ($userId <= 0) {
            return '';
        }

        $accDetailsTbl = self::hasTableCached('sys_account_details') ? 'sys_account_details' : 'account_details';
        $row = DB::table($accDetailsTbl)
            ->where('account_id', $userId)
            ->select('first_name', 'last_name')
            ->first();

        if (! $row) {
            return '';
        }

        return trim(trim((string) ($row->first_name ?? '')) . ' ' . trim((string) ($row->last_name ?? '')));
    }

    /**
     * Helper used for modal payload.
     */
    // =====================================================================
    // SECTION: MODALS, DISTRIBUTE OFFICES, RECEIVED STATE
    // =====================================================================
    
    public static function modalPayload(string $type, int $id): ?array
    {
        return match (strtolower($type)) {
            'dcn' => self::dcnModalPayload($id),
            'drf' => self::drfModalPayload($id),
            default => null,
        };
    }

    /**
     * When the browser posts distributeToOffice[] empty but still sends the CSV
     * backup from the office widget, rebuild the array before validation.
     */
    public static function mergeDistributeOfficeBackup(Request $request): void
    {
        $ids = array_values(array_filter(array_map('intval', (array) $request->input('distributeToOffice', []))));
        if ($ids !== []) {
            $request->merge(['distributeToOffice' => $ids]);

            return;
        }

        $backup = trim((string) $request->input('distributeToOfficeBackup', ''));
        if ($backup === '') {
            return;
        }

        $fromBackup = array_values(array_unique(array_filter(array_map(
            static fn ($part) => (int) trim((string) $part),
            explode(',', $backup)
        ), static fn (int $id) => $id > 0)));

        if ($fromBackup !== []) {
            $request->merge(['distributeToOffice' => $fromBackup]);
        }
    }

    /**
     * Helper used for distribute office ids.
     */
    public static function distributeOfficeIds(int $drfId): array
    {
        if ($drfId <= 0 || ! self::hasTableCached('dcs_office_drf_distribute_offices')) {
            return [];
        }

        return DB::table('dcs_office_drf_distribute_offices')
            ->where('office_intake_drf_id', $drfId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->pluck('office_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn (int $id) => $id > 0)
            ->values()
            ->all();
    }

    /**
     * Saves data for sync distribute offices.
     *
     * DEBUG: save failures / wrong DB rows → step through this write path.
     */
    public static function syncDistributeOffices(int $drfId, array $officeIds): void
    {
        if ($drfId <= 0 || ! self::hasTableCached('dcs_office_drf_distribute_offices')) {
            return;
        }

        DB::table('dcs_office_drf_distribute_offices')
            ->where('office_intake_drf_id', $drfId)
            ->delete();

        $ids = array_values(array_unique(array_filter(array_map('intval', $officeIds))));
        if ($ids === []) {
            return;
        }

        $now = now();
        $rows = [];
        foreach ($ids as $index => $officeId) {
            if ($officeId <= 0) {
                continue;
            }
            $rows[] = [
                'office_intake_drf_id' => $drfId,
                'office_id' => $officeId,
                'sort_order' => $index,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        if ($rows !== []) {
            DB::table('dcs_office_drf_distribute_offices')->insert($rows);
        }
    }

    /**
     * Helper used for drf distribute offices.
     */
    public static function drfDistributeOffices(object $drf): array
    {
        if (isset($drf->preview_distribute_offices) && is_array($drf->preview_distribute_offices)) {
            return $drf->preview_distribute_offices;
        }

        $ids = self::distributeOfficeIds((int) ($drf->id ?? 0));
        if ($ids === []) {
            return [];
        }

        $officeTable = self::hasTableCached('sys_office') ? 'sys_office' : 'office';
        $byId = DB::table($officeTable)
            ->whereIn('id', $ids)
            ->get(['id', 'office_code', 'office_name'])
            ->keyBy('id');

        $offices = [];
        foreach ($ids as $officeId) {
            $row = $byId[$officeId] ?? null;
            if (! $row) {
                continue;
            }
            $code = trim((string) ($row->office_code ?? ''));
            $name = trim((string) ($row->office_name ?? ''));
            if ($code === '' && $name === '') {
                continue;
            }
            $offices[] = [
                'office_id' => $officeId,
                'code' => $code,
                'name' => $name,
            ];
        }

        return $offices;
    }

    /**
     * Helper used for dcn modal payload.
     */
    private static function dcnModalPayload(int $id): ?array
    {
        $dcn = self::findOfficeDcn($id);
        if (! $dcn) {
            return null;
        }

        self::assertOwnsDcn($dcn);
        $dcn = self::findOfficeDcn($id) ?: $dcn;

        $revisions = self::dcnRevisions($id);
        $firstRev = $revisions->first();
        $docNo = trim((string) ($dcn->document_no ?? '')) ?: trim((string) ($firstRev->document_no ?? ''));
        $docTitle = trim((string) ($dcn->document_title ?? '')) ?: trim((string) ($firstRev->title ?? ''));
        $received = self::intakeReceivedState($dcn);
        $canManage = RegisterQueryHelper::canBrowseAllOfficeIntake();
        $canRegister = $canManage && RegisterQueryHelper::canAccessDcsModule('register');
        $registered = self::isIntakeRegistered('dcn', $id);
        $editState = self::intakeEditState($dcn);
        $printState = self::intakePrintNotifiedState($dcn);
        if ($registered) {
            DcsNotificationService::dismissOfficeIntakeNotifications('dcn', $id);
        }

        return array_merge([
            'type' => 'dcn',
            'id' => $id,
            'title' => 'Office DCN Submission',
            'subtitle' => $registered
                ? 'Already registered / controlled — this RFIU review item is closed.'
                : 'Review only — submitted by another office for RFIU processing.',
            'html' => view('pages.dcs.office.partials.review-submission-dcn', [
                'dcn' => $dcn,
                'docNo' => $docNo,
                'docTitle' => $docTitle,
                'meta' => self::intakeSubmissionMeta($dcn, 'dcn', $id),
            ])->render(),
            'registerPrefill' => self::registerPrefillForDcn($dcn, $id, $docNo, $docTitle),
            'registered' => $registered,
        ], self::intakeHandoffMeta('dcn', $id, $received, $canManage, $canRegister, $registered, $editState, $printState), self::nonOriginApprovalState($dcn));
    }

    /**
     * Helper used for drf modal payload.
     */
    private static function drfModalPayload(int $id): ?array
    {
        $drf = self::findOfficeDrf($id);
        if (! $drf) {
            return null;
        }

        self::assertOwnsDrf($drf);
        $drf = self::findOfficeDrf($id) ?: $drf;

        $received = self::intakeReceivedState($drf);
        $canManage = RegisterQueryHelper::canBrowseAllOfficeIntake();
        $canRegister = $canManage && RegisterQueryHelper::canAccessDcsModule('register');
        $registered = self::isIntakeRegistered('drf', $id);
        $editState = self::intakeEditState($drf);
        $printState = self::intakePrintNotifiedState($drf);
        if ($registered) {
            DcsNotificationService::dismissOfficeIntakeNotifications('drf', $id);
        }

        return array_merge([
            'type' => 'drf',
            'id' => $id,
            'title' => 'Office DRF Submission',
            'subtitle' => $registered
                ? 'Already registered / controlled — this RFIU review item is closed.'
                : 'Review only — submitted by another office for RFIU processing.',
            'html' => view('pages.dcs.office.partials.review-submission-drf', [
                'drf' => $drf,
                'distributeOffices' => self::drfDistributeOffices($drf),
                'meta' => self::intakeSubmissionMeta($drf, 'drf', $id),
            ])->render(),
            'registerPrefill' => self::registerPrefillForDrf($drf, $id),
            'registered' => $registered,
        ], self::intakeHandoffMeta('drf', $id, $received, $canManage, $canRegister, $registered, $editState, $printState));
    }

    /**
     * Helper used for intake received state.
     * @return array{received: bool, receivedAt: string|null, receivedBy: string|null}
     */
    public static function intakeReceivedState(object $record): array
    {
        $at = $record->rfio_received_at ?? null;
        $byId = (int) ($record->rfio_received_by ?? 0);
        $received = ! empty($at);

        return [
            'received' => $received,
            'receivedAt' => $received
                ? \Carbon\Carbon::parse($at)->timezone('Asia/Manila')->format('M d, Y g:i A')
                : null,
            'receivedBy' => $received && $byId > 0 ? self::displayNameForUser($byId) : null,
        ];
    }

    /**
     * Helper used for intake handoff meta.
     * @param  array{received: bool, receivedAt: string|null, receivedBy: string|null}  $received
     * @param  array{editUnlocked: bool, editUnlockReason: string|null, editUnlockedAt: string|null}  $editState
     * @param  array{printNotified: bool, printNotifiedAt: string|null, printNotifiedBy: string|null}  $printState
     * @return array<string, mixed>
     */
    private static function intakeHandoffMeta(
        string $type,
        int $id,
        array $received,
        bool $canManage,
        bool $canRegister,
        bool $registered = false,
        array $editState = [],
        array $printState = []
    ): array {
        $target = self::registrationTarget($type, $id);
        $registerType = $target['registerType'];
        $registerUrl = ($canRegister && ! $registered) ? $target['registerUrl'] : null;

        $editUnlocked = (bool) ($editState['editUnlocked'] ?? false);

        return [
            'canConfirmReceived' => $canManage && ! $registered && ! $editUnlocked,
            'canRegister' => $canRegister && ! $registered && ! $editUnlocked,
            'canUnlockEdit' => $canManage && ! $registered,
            'canNotifyPrintReady' => $canManage && ! $registered && ! $editUnlocked,
            'received' => $received['received'],
            'receivedAt' => $received['receivedAt'],
            'receivedBy' => $received['receivedBy'],
            'registerUrl' => $registerUrl,
            'registerType' => $registerType,
            'registered' => $registered,
            'editUnlocked' => $editUnlocked,
            'editUnlockReason' => $editState['editUnlockReason'] ?? null,
            'editUnlockedAt' => $editState['editUnlockedAt'] ?? null,
            'printNotified' => (bool) ($printState['printNotified'] ?? false),
            'printNotifiedAt' => $printState['printNotifiedAt'] ?? null,
            'printNotifiedBy' => $printState['printNotifiedBy'] ?? null,
        ];
    }

    /**
     * Helper used for mark received.
     * @return array<string, mixed>
     */
    public static function markReceived(string $type, int $id): array
    {
        abort_unless(RegisterQueryHelper::canBrowseAllOfficeIntake(), 403);
        abort_if(\App\Services\DcsWorkingHoursService::isRestrictedNow(), 422, \App\Services\DcsWorkingHoursService::restrictionMessage());

        $type = strtolower($type);
        abort_unless(in_array($type, ['drf', 'dcn'], true), 404);

        $table = $type === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
        $record = $type === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);
        abort_unless($record, 404);
        self::assertNonOriginApprovedIfNeeded($type, $id, $record);
        abort_if(
            ! empty($record->edit_unlocked_at),
            422,
            'Wait for the submitting office to edit and resubmit this form before confirming receipt.'
        );
        $selfPrintBypass = \App\Services\DcsGovernanceService::isOfficeSelfPrintAllowed() || ! empty($record->office_printed_at);
        if (self::hasColumnCached($table, 'rfio_print_notified_at') && ! $selfPrintBypass) {
            abort_if(
                empty($record->rfio_print_notified_at),
                422,
                'Notify the submitting office in Step 1 before confirming receipt.'
            );
        }

        if (! self::hasColumnCached($table, 'rfio_received_at')) {
            abort(422, 'Received tracking is not available yet. Please run migrations.');
        }

        $now = now();
        $userId = (int) auth()->id();

        $wasNew = DB::transaction(function () use ($type, $id, $table, $now, $userId): bool {
            $locked = DB::table($table)->where('id', $id)->lockForUpdate()->first();
            abort_unless($locked, 404);
            abort_if(
                ! empty($locked->edit_unlocked_at),
                422,
                'Wait for the submitting office to edit and resubmit this form before confirming receipt.'
            );

            $isNew = empty($locked->rfio_received_at);
            if ($isNew) {
                DB::table($table)->where('id', $id)->update([
                    'rfio_received_at' => $now,
                    'rfio_received_by' => $userId > 0 ? $userId : null,
                    'updated_at' => $now,
                ]);
                self::recordIntakeTrail($type, $id, 'received');
            }

            // Paired DCN + DRF: mark the linked peer received inside the same transaction so they cannot diverge.
            $peerType = $type === 'dcn' ? 'drf' : 'dcn';
            $peerTable = $peerType === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
            $peerId = $type === 'dcn'
                ? self::findLinkedDrfIdForOfficeDcn($id)
                : self::findSourceDcnIdForOfficeDrf($id);
            if ($peerId && self::hasTableCached($peerTable) && self::hasColumnCached($peerTable, 'rfio_received_at')) {
                $peer = DB::table($peerTable)->where('id', $peerId)->lockForUpdate()->first();
                if ($peer && empty($peer->rfio_received_at) && empty($peer->edit_unlocked_at)) {
                    DB::table($peerTable)->where('id', $peerId)->update([
                        'rfio_received_at' => $locked->rfio_received_at ?? $now,
                        'rfio_received_by' => $locked->rfio_received_by ?? ($userId > 0 ? $userId : null),
                        'updated_at' => $now,
                    ]);
                }
            }

            return $isNew;
        });

        $record = $type === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);
        if ($wasNew && $record) {
            $receivedLabel = self::formatIntakeLogLabel($type, $id, $record);
            RegisterPersistHelper::logAdminChange(
                'Received signed office ' . strtoupper($type)
                . ($receivedLabel !== '' ? ' — ' . $receivedLabel : '')
            );
            \App\Services\DcsAuditService::log(
                'office.intake.received',
                'review_intake',
                null,
                null,
                ['intake_type' => $type, 'intake_id' => $id]
            );
        }

        $state = self::intakeReceivedState($record);
        $canRegister = RegisterQueryHelper::canAccessDcsModule('register');

        return array_merge($state, [
            'ok' => true,
            'type' => $type,
            'id' => $id,
            'canRegister' => $canRegister,
            'registerUrl' => $canRegister ? self::registrationTarget($type, $id)['registerUrl'] : null,
        ]);
    }

    /**
     * Undo "I have received the signed printed form…" so RFIU can return it for correction instead.
     * @return array<string, mixed>
     */
    public static function clearReceived(string $type, int $id): array
    {
        abort_unless(RegisterQueryHelper::canBrowseAllOfficeIntake(), 403);

        $type = strtolower($type);
        abort_unless(in_array($type, ['drf', 'dcn'], true), 404);

        $table = $type === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
        $record = $type === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);
        abort_unless($record, 404);
        abort_if(self::isIntakeRegistered($type, $id), 422, 'This submission is already registered.');

        if (self::hasColumnCached($table, 'rfio_received_at')) {
            $wasReceived = ! empty($record->rfio_received_at);
            DB::table($table)->where('id', $id)->update([
                'rfio_received_at' => null,
                'rfio_received_by' => null,
                'updated_at' => now(),
            ]);
            if ($wasReceived) {
                self::recordIntakeTrail($type, $id, 'received_cleared');
            }
            $record = $type === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);

            $peerType = $type === 'dcn' ? 'drf' : 'dcn';
            $peerTable = $peerType === 'dcn' ? 'dcs_office_intake_dcn' : 'dcs_office_intake_drf';
            $peerId = $type === 'dcn'
                ? self::findLinkedDrfIdForOfficeDcn($id)
                : self::findSourceDcnIdForOfficeDrf($id);
            if ($peerId && ! self::isIntakeRegistered($peerType, $peerId) && self::hasTableCached($peerTable) && self::hasColumnCached($peerTable, 'rfio_received_at')) {
                DB::table($peerTable)->where('id', $peerId)->update([
                    'rfio_received_at' => null,
                    'rfio_received_by' => null,
                    'updated_at' => now(),
                ]);
            }

            $clearedLabel = self::formatIntakeLogLabel($type, $id, $record);
            RegisterPersistHelper::logAdminChange(
                'Cleared receipt on office ' . strtoupper($type)
                . ($clearedLabel !== '' ? ' — ' . $clearedLabel : '')
            );
            \App\Services\DcsAuditService::log(
                'office.intake.clear_received',
                'review_intake',
                null,
                null,
                ['intake_type' => $type, 'intake_id' => $id]
            );
        }

        $state = self::intakeReceivedState($record);
        $canRegister = RegisterQueryHelper::canAccessDcsModule('register');

        return array_merge($state, [
            'ok' => true,
            'type' => $type,
            'id' => $id,
            'canRegister' => $canRegister,
            'canUnlockEdit' => true,
            'registerUrl' => $canRegister ? self::registrationTarget($type, $id)['registerUrl'] : null,
        ]);
    }

    /**
     * Maps an office DRF into the Document Registration form fields (prefill).
     *
     * DEBUG: wrong fields after Proceed from DRF → this prefill mapper.
     */
    // =====================================================================
    // SECTION: REGISTER PREFILL — map office intake → Document Registration form
    // =====================================================================
    
    public static function registerPrefillForDrf(object $drf, int $id): array
    {
        self::hydrateIntakeOriginators('drf', [$drf]);
        self::hydrateDrfPreviousCopies($drf);
        $sourceOffices = self::drfSourceOffices($id)->map(fn ($row) => [
            'office_id' => (int) ($row->office_id ?? 0),
            'office_name' => trim((string) ($row->office_name ?? '')),
            'office_code' => trim((string) ($row->office_code ?? '')),
        ])->filter(fn ($o) => ($o['office_id'] ?? 0) > 0 || ($o['office_name'] ?? '') !== '' || ($o['office_code'] ?? '') !== '')
            ->values()
            ->all();

        $distribute = self::drfDistributeOffices($drf);
        $distributeIds = collect($distribute)
            ->map(fn (array $office) => [
                'office_id' => (int) ($office['office_id'] ?? 0),
                'office_name' => trim((string) ($office['name'] ?? '')),
                'office_code' => trim((string) ($office['code'] ?? '')),
            ])
            ->filter(fn (array $office) => $office['office_id'] > 0)
            ->values()
            ->all();

        $kind = strtolower(trim((string) ($drf->doc_type_kind ?? '')));
        $parentMap = RegisterQueryHelper::parentTypeIdMap();
        $storedParentId = (int) ($drf->doc_type_id ?? 0);
        $storedSubId = (int) ($drf->sub_type_id ?? 0);
        if ($storedParentId > 0 || $storedSubId > 0) {
            $resolved = self::resolveIntakeCatalogSelection(
                $storedParentId > 0 ? $storedParentId : null,
                $storedSubId > 0 ? $storedSubId : null
            );
            $docTypeId = $resolved['doc_type_id'];
            $subTypeId = $resolved['sub_type_id'];
            // Keep Forms/Logbooks as posted — catalog resolve would map them to "internal".
            if (! in_array($kind, ['forms', 'logbooks'], true) && ! empty($resolved['doc_type_kind'])) {
                $kind = $resolved['doc_type_kind'];
            }
        } else {
            $docTypeId = match ($kind) {
                'internal' => $parentMap['internal_docs'] ?? null,
                'external' => $parentMap['external_docs'] ?? null,
                'forms' => self::findOptInDrfParentId('forms'),
                'logbooks' => self::findOptInDrfParentId('logbooks'),
                default => null,
            };
            $subTypeId = null;
        }

        $drfDate = ! empty($drf->drf_date)
            ? \Carbon\Carbon::parse($drf->drf_date)->format('Y-m-d')
            : null;

        $previousNo = trim((string) ($drf->previous_document_no ?? ''));
        $isRecurring = $previousNo !== '' && self::findSourceDcnIdForOfficeDrf($id) === null;
        $versionType = $isRecurring ? 'recurring' : 'new';

        $syllabi = self::officeDrfSyllabiContextFromRow($drf);
        $peerMerge = ! empty($syllabi['is_syllabi'])
            ? self::peerSyllabiMergePayload($drf, $id)
            : ['peer_originators' => [], 'peer_intake_ids' => []];
        // Checklist 1 stays on so registration still includes a DRF; syllabi mode
        // hides #section-1 and uses the syllabi wizard DRF (#section-syllabi) instead.

        $prefill = [
            'intake' => 'drf',
            'intakeId' => $id,
            'versionType' => $versionType,
            'checklistIds' => [1, 3, 5],
            'docTypeId' => $docTypeId,
            'subTypeId' => $subTypeId,
            'docTypeKind' => $kind !== '' ? $kind : null,
            'drfTitle' => trim((string) ($drf->doc_title ?? '')),
            'drfDate' => $drfDate,
            'descriptionReason' => trim((string) ($drf->description_reason ?? '')),
            'originatorName' => trim((string) ($drf->originator_name ?? '')),
            'masterlistDocTitle' => trim((string) ($drf->doc_title ?? '')),
            'sourceOffices' => $sourceOffices,
            'distributeOffices' => $distributeIds !== [] ? $distributeIds : collect($distribute)->map(fn ($o) => [
                'office_code' => $o['code'] ?? '',
                'office_name' => $o['name'] ?? '',
            ])->all(),
            // When the submitting office already chose distribution offices on the DRF,
            // DCS register must not add further offices beyond that list.
            'lockDistributeOffices' => ($distributeIds !== [] || $distribute !== []),
            'isSyllabiLike' => ! empty($syllabi['is_syllabi']),
            'peerIntakeIds' => $peerMerge['peer_intake_ids'],
            'syllabi' => ! empty($syllabi['is_syllabi']) ? (function () use ($drf, $syllabi, $drfDate, $peerMerge) {
                $batchIds = self::drfBatchCourseIds((int) ($drf->id ?? 0), $drf);
                $batchItems = self::drfBatchItems((int) ($drf->id ?? 0), $drf);
                $courseOriginators = [];
                $courseOriginatorCopies = [];
                foreach ($batchItems as $bItem) {
                    $bCid = (int) ($bItem['course_id'] ?? 0);
                    $bOrig = trim((string) ($bItem['originatorName'] ?? ''));
                    if ($bCid > 0 && $bOrig !== '') {
                        $parts = RegisterPersistHelper::parseSyllabiFacultyNames($bOrig);
                        if ($parts !== []) {
                            $cidKey = (string) $bCid;
                            $courseOriginatorCopies[$cidKey][] = $parts;
                            if (! isset($courseOriginators[$cidKey])) {
                                $courseOriginators[$cidKey] = [];
                            }
                            foreach ($parts as $pName) {
                                if (! in_array($pName, $courseOriginators[$cidKey], true)) {
                                    $courseOriginators[$cidKey][] = $pName;
                                }
                            }
                        }
                    }
                }
                if ($batchIds === [] && ! empty($syllabi['course_id'])) {
                    $batchIds = [(int) $syllabi['course_id']];
                }
                $yearLevels = [];
                $batchProgramIds = [];
                if ($batchIds !== [] && self::hasTableCached('dcs_program_courses')) {
                    $courseRows = DB::table('dcs_program_courses')
                        ->whereIn('id', $batchIds)
                        ->get(['id', 'program_id', 'year_level']);
                    $yearLevels = $courseRows
                        ->pluck('year_level')
                        ->map(fn ($y) => trim((string) $y))
                        ->filter()
                        ->unique()
                        ->values()
                        ->all();
                    $batchProgramIds = $courseRows
                        ->pluck('program_id')
                        ->map(fn ($p) => (int) $p)
                        ->filter(fn ($p) => $p > 0)
                        ->unique()
                        ->values()
                        ->all();
                }
                if ($yearLevels === [] && ! empty($syllabi['year_level'])) {
                    $yearLevels = [(string) $syllabi['year_level']];
                }
                if ($batchProgramIds === [] && ! empty($syllabi['program_id'])) {
                    $batchProgramIds = [(int) $syllabi['program_id']];
                }

                $targetCollegeId = (int) ($syllabi['college_id'] ?? 0);
                if ($targetCollegeId < 1 && $batchProgramIds !== [] && self::hasTableCached('dcs_programs')) {
                    $targetCollegeId = (int) (DB::table('dcs_programs')->where('id', $batchProgramIds[0])->value('college_id') ?? 0);
                }
                $leadCollegeId = $targetCollegeId;
                $ctForServicing = trim((string) ($syllabi['course_type'] ?? ''));
                if ($ctForServicing !== ''
                    && strcasecmp($ctForServicing, CourseTypeRules::MAJOR) !== 0
                    && ($targetCollegeId < 1 || ! \App\Services\DcsGovernanceService::isSelfContainedCollege($targetCollegeId))
                ) {
                    $servicingId = \App\Services\DcsGovernanceService::servicingCollegeIdForCourseType($ctForServicing);
                    if ($servicingId !== null && $servicingId > 0) {
                        $leadCollegeId = $servicingId;
                    }
                }

                return [
                    'college_id' => $leadCollegeId > 0 ? $leadCollegeId : $syllabi['college_id'],
                    'program_college_id' => $targetCollegeId > 0 ? $targetCollegeId : $syllabi['college_id'],
                    'program_id' => $syllabi['program_id'],
                    'program_ids' => $batchProgramIds,
                    'course_id' => $syllabi['course_id'],
                    'course_ids' => $batchIds,
                    'course_originators' => $courseOriginators,
                    'course_originator_copies' => $courseOriginatorCopies,
                    'originator_names' => RegisterPersistHelper::parseSyllabiFacultyNames((string) ($drf->originator_name ?? '')),
                    'course_name' => $syllabi['course'],
                    'semester_id' => $syllabi['semester_id'],
                    'school_year_id' => $syllabi['school_year_id'],
                    'course_type' => $syllabi['course_type'],
                    'year_level' => $syllabi['year_level'],
                    'year_levels' => $yearLevels,
                    'doc_title' => trim((string) ($drf->doc_title ?? '')),
                    'drf_date' => $drfDate,
                    'peer_originators' => $peerMerge['peer_originators'],
                    'peer_intake_ids' => $peerMerge['peer_intake_ids'],
                ];
            })() : null,
        ];

        if ($isRecurring) {
            $prefill['reviseFromDocNo'] = $previousNo;
            $prefill['masterlistDocNo'] = $previousNo;
            $identityTitle = trim((string) ($drf->previous_document_title ?? ''));
            if ($identityTitle === '') {
                $identityTitle = trim((string) ($drf->doc_title ?? ''));
            }
            $identityOriginator = trim((string) ($drf->previous_originator ?? ''));
            $pinnedMlId = (int) ($drf->previous_masterlist_id ?? 0);
            $pinnedRequestId = (int) ($drf->previous_request_id ?? 0);

            $registered = null;
            if ($pinnedMlId > 0) {
                $byId = self::findRevisableRegistrationByMasterlistId($pinnedMlId);
                if ($byId) {
                    $registered = (object) [
                        'masterlist_id' => (int) ($byId->ml_id ?? 0),
                        'request_id' => (int) ($byId->request_id ?? 0),
                        'doc_no' => trim((string) ($byId->doc_no ?? $previousNo)),
                        'doc_title' => trim((string) ($byId->doc_title ?? '')),
                        'revise_no' => (int) ($byId->revise_no ?? 0),
                        'doc_type_id' => (int) ($byId->doc_type_id ?? 0),
                        'sub_type_id' => (int) ($byId->sub_type_id ?? 0),
                        'originator_name' => trim((string) ($byId->originator_label ?? '')),
                    ];
                }
            }
            if (! $registered) {
                $registered = self::latestRegistrationForDocNo($previousNo, $identityTitle !== '' ? $identityTitle : null);
            }
            if ($registered && $pinnedRequestId > 0 && (int) ($registered->request_id ?? 0) !== $pinnedRequestId) {
                // Prefer the exact request the office selected when doc_no collisions exist.
                $byReq = self::findRevisableRegistrationMatch(
                    $previousNo,
                    $identityTitle,
                    $identityOriginator !== '' ? $identityOriginator : trim((string) ($drf->originator_name ?? ''))
                );
                if ($byReq && (int) ($byReq->request_id ?? 0) === $pinnedRequestId) {
                    $registered = (object) [
                        'masterlist_id' => (int) ($byReq->ml_id ?? 0),
                        'request_id' => (int) ($byReq->request_id ?? 0),
                        'doc_no' => trim((string) ($byReq->doc_no ?? $previousNo)),
                        'doc_title' => trim((string) ($byReq->doc_title ?? '')),
                        'revise_no' => (int) ($byReq->revise_no ?? 0),
                        'doc_type_id' => (int) ($byReq->doc_type_id ?? 0),
                        'sub_type_id' => (int) ($byReq->sub_type_id ?? 0),
                        'originator_name' => trim((string) ($byReq->originator_label ?? '')),
                    ];
                }
            }
            if ($registered) {
                $typeId = (int) ($registered->doc_type_id ?? 0);
                $subId = (int) ($registered->sub_type_id ?? 0);
                if ($typeId > 0) {
                    $prefill['docTypeId'] = $typeId;
                }
                $prefill['subTypeId'] = $subId > 0 ? $subId : null;
                $prefill['revisionRequestId'] = (int) ($registered->request_id ?? 0);
                $prefill['revisionReviseNo'] = (int) ($registered->revise_no ?? 0);
                $prefill['revisionDocTitle'] = trim((string) ($registered->doc_title ?? $identityTitle));
                $prefill['revisionDocNo'] = trim((string) ($registered->doc_no ?? $previousNo));
                $prefill['supersedeMasterlistId'] = (int) ($registered->masterlist_id ?? $pinnedMlId);
                if (! empty($registered->originator_name)) {
                    $prefill['originatorName'] = trim((string) $registered->originator_name);
                } elseif ($identityOriginator !== '') {
                    $prefill['originatorName'] = $identityOriginator;
                }
            }
        }

        return $prefill;
    }

    /**
     * Maps an office DCN into the Document Registration form fields (prefill).
     *
     * DEBUG: wrong fields after Proceed from DCN → this prefill mapper.
     */
    public static function registerPrefillForDcn(object $dcn, int $id, string $docNo, string $docTitle): array
    {
        self::hydrateIntakeOriginators('dcn', [$dcn]);
        $sourceOffices = self::dcnSourceOffices($id)->map(fn ($row) => [
            'office_id' => (int) ($row->office_id ?? 0),
            'office_name' => trim((string) ($row->office_name ?? '')),
            'office_code' => trim((string) ($row->office_code ?? '')),
        ])->filter(fn ($o) => ($o['office_id'] ?? 0) > 0 || ($o['office_name'] ?? '') !== '' || ($o['office_code'] ?? '') !== '')
            ->values()
            ->all();

        $justification = trim((string) ($dcn->brief_purpose ?? ''));
        $changeFrom = trim((string) ($dcn->change_from ?? ''));
        $changeTo = trim((string) ($dcn->change_to ?? ''));

        $noticeDate = ! empty($dcn->dcn_date)
            ? \Carbon\Carbon::parse($dcn->dcn_date)->format('Y-m-d')
            : null;

        $previousNo = trim((string) ($dcn->previous_document_no ?? ''));
        if ($previousNo === '') {
            $previousNo = $docNo;
        }

        $prefill = [
            'intake' => 'dcn',
            'intakeId' => $id,
            'versionType' => 'revised',
            'checklistIds' => [2, 3, 4, 5],
            'documentNo' => $docNo,
            'documentTitle' => $docTitle,
            // Justification = office intake "Justification of Change" only (brief_purpose).
            // Do not seed from Detailed Description (change_from / change_to).
            'dcnJustification' => $justification,
            'noticeDate' => $noticeDate,
            'originatorName' => trim((string) ($dcn->originator_name ?? '')),
            'masterlistDocTitle' => $docTitle,
            'masterlistDocNo' => $docNo,
            'reviseFromDocNo' => $previousNo,
            'changeFrom' => $changeFrom,
            'changeTo' => $changeTo,
            'sourceOffices' => $sourceOffices,
        ];

        $linkedDrfId = self::findLinkedDrfIdForOfficeDcn($id);
        if ($linkedDrfId) {
            $linkedDrf = self::findOfficeDrf($linkedDrfId);
            if ($linkedDrf) {
                $drfPrefill = self::registerPrefillForDrf($linkedDrf, $linkedDrfId);
                $prefill['checklistIds'] = array_values(array_unique(array_merge(
                    [1],
                    $prefill['checklistIds']
                )));
                $prefill['linkedDrfId'] = $linkedDrfId;
                $prefill['drfTitle'] = $drfPrefill['drfTitle'] ?? '';
                $prefill['drfDate'] = $drfPrefill['drfDate'] ?? null;
                $prefill['descriptionReason'] = $drfPrefill['descriptionReason'] ?? '';
                $prefill['distributeOffices'] = $drfPrefill['distributeOffices'] ?? [];
                $prefill['lockDistributeOffices'] = $drfPrefill['lockDistributeOffices'] ?? false;
                if (! empty($drfPrefill['originatorName'])) {
                    $prefill['originatorName'] = $drfPrefill['originatorName'];
                }
                if (! empty($drfPrefill['docTypeKind'])) {
                    $prefill['docTypeKind'] = $drfPrefill['docTypeKind'];
                }
                if (! empty($drfPrefill['docTypeId'])) {
                    $prefill['docTypeId'] = $drfPrefill['docTypeId'];
                }
            }
        }

        $registered = self::latestRegistrationForDocNo($previousNo);
        if ($registered) {
            $typeId = (int) ($registered->doc_type_id ?? 0);
            $subId = (int) ($registered->sub_type_id ?? 0);
            if ($typeId > 0) {
                $prefill['docTypeId'] = $typeId;
            }
            $prefill['subTypeId'] = $subId > 0 ? $subId : null;
            $prefill['revisionRequestId'] = (int) ($registered->request_id ?? 0);
            $prefill['revisionReviseNo'] = (int) ($registered->revise_no ?? 0);
            $prefill['revisionDocTitle'] = trim((string) ($registered->doc_title ?? ''));
            $prefill['revisionDocNo'] = trim((string) ($registered->doc_no ?? $previousNo));
        }

        return $prefill;
    }

    /**
     * Helper used for document group defs.
     */
    // =====================================================================
    // SECTION: OFFICE INVENTORY — grouped documents, incoming, random-check feeds
    // =====================================================================
    
    public static function documentGroupDefs(): array
    {
        return [
            'internal_docs' => 'Internal',
            'internal_forms' => 'Internal Forms',
            'external_docs' => 'External',
            'forms' => 'Forms',
            'logbooks' => 'Logbooks',
        ];
    }

    /**
     * Helper used for document group scope.
     */
    public static function documentGroupScope(string $groupKey): string
    {
        return 'distribution';
    }

    /**
     * Helper used for document group keys for scope.
     */
    public static function documentGroupKeysForScope(string $scope): array
    {
        $keys = [];
        foreach (array_keys(self::documentGroupDefs()) as $key) {
            if (self::documentGroupScope($key) === $scope) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * Helper used for document group label.
     */
    public static function documentGroupLabel(string $groupKey): string
    {
        return self::documentGroupDefs()[$groupKey] ?? 'Documents';
    }

    /**
     * Helper used for doc type ids for group.
     */
    public static function docTypeIdsForGroup(string $groupKey): array
    {
        $parentId = RegisterQueryHelper::parentTypeIdMap()[$groupKey] ?? null;
        if (! $parentId) {
            return [];
        }

        return DB::table('dcs_doc_types')
            ->where(function ($q) use ($parentId) {
                $q->where('id', $parentId)->orWhere('parent_id', $parentId);
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Applies a query filter/scope: apply office distribution scope.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     */
    protected static function applyOfficeDistributionScope($query, int $officeId)
    {
        return $query->whereExists(function ($q) use ($officeId) {
            $q->select(DB::raw(1))
                ->from('dcs_document_distribution as dist')
                ->join('dcs_distribution_offices as doff', 'doff.distribution_id', '=', 'dist.id')
                ->whereColumn('dist.request_id', 'ml.request_id')
                ->where('doff.office_id', $officeId)
                ->whereNotNull('doff.office_id');
        });
    }

    /**
     * Applies a query filter/scope: apply office source scope.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     */
    protected static function applyOfficeSourceScope($query, int $officeId)
    {
        return $query->whereExists(function ($q) use ($officeId) {
            $q->select(DB::raw(1))
                ->from('dcs_masterlist_source_offices as so')
                ->whereColumn('so.masterlist_id', 'ml.id')
                ->where('so.office_id', $officeId)
                ->whereNotNull('so.office_id');
        });
    }

    /**
     * Hide documents this office itself submitted via office intake (DRF/DCN).
     * Applied for all distribution-scoped inventory groups (including Forms / Logbooks).
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     */
    protected static function applyExcludeOwnOfficeIntake($query, int $officeId)
    {
        $detailsTable = self::hasTableCached('sys_account_details') ? 'sys_account_details' : 'account_details';

        if (self::hasColumnCached('dcs_office_intake_drf', 'registered_request_id')) {
            $query->whereNotExists(function ($q) use ($officeId, $detailsTable) {
                $q->select(DB::raw(1))
                    ->from('dcs_office_intake_drf as oi_drf')
                    ->join($detailsTable . ' as oi_ad', 'oi_ad.account_id', '=', 'oi_drf.created_by')
                    ->whereColumn('oi_drf.registered_request_id', 'ml.request_id')
                    ->where('oi_ad.office_id', $officeId)
                    ->whereNotNull('oi_drf.registered_request_id');
            });
        }

        if (self::hasColumnCached('dcs_office_intake_dcn', 'registered_request_id')) {
            $query->whereNotExists(function ($q) use ($officeId, $detailsTable) {
                $q->select(DB::raw(1))
                    ->from('dcs_office_intake_dcn as oi_dcn')
                    ->join($detailsTable . ' as oi_ad', 'oi_ad.account_id', '=', 'oi_dcn.created_by')
                    ->whereColumn('oi_dcn.registered_request_id', 'ml.request_id')
                    ->where('oi_ad.office_id', $officeId)
                    ->whereNotNull('oi_dcn.registered_request_id');
            });
        }

        return $query;
    }

    /**
     * Applies a query filter/scope: apply office inventory common filters.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     */
    protected static function applyOfficeInventoryCommonFilters($query)
    {
        $query->whereExists(function ($q) {
            $q->select(DB::raw(1))
                ->from('dcs_document_requests as dr')
                ->whereColumn('dr.id', 'ml.request_id');
            RegisterQueryHelper::applyNotDeleted($q, 'dr');
            RegisterQueryHelper::applyExcludeOfficeIntakeRequests($q, 'dr');
            RegisterQueryHelper::applyExcludeDrafts($q, 'dr');
        });

        return $query;
    }

    /**
     * Base masterlist query for documents distributed to the current office.
     * @param  'distribution'|'source'|null  $scope  null = combined (All / total)
     */
    protected static function officeMasterlistQuery(?int $officeId = null, ?string $scope = 'distribution')
    {
        $officeId = $officeId ?? RegisterQueryHelper::currentOfficeId();
        $query = DB::table('dcs_masterlist_registration as ml');

        $hasDist = self::hasTableCached('dcs_document_distribution')
            && self::hasTableCached('dcs_distribution_offices');
        $hasSource = self::hasTableCached('dcs_masterlist_source_offices');

        if (! $officeId) {
            $query->whereRaw('1 = 0');

            return $query;
        }

        $officeId = (int) $officeId;

        if ($scope === 'distribution') {
            if (! $hasDist) {
                $query->whereRaw('1 = 0');

                return $query;
            }
            self::applyOfficeDistributionScope($query, $officeId);
        } elseif ($scope === 'source') {
            if (! $hasSource) {
                $query->whereRaw('1 = 0');

                return $query;
            }
            self::applyOfficeSourceScope($query, $officeId);
        } else {
            // Combined All view: any distribution-scoped document type for this office.
            $query->where(function ($outer) use ($officeId, $hasDist) {
                if (! $hasDist) {
                    $outer->whereRaw('1 = 0');

                    return;
                }
                $outer->where(function ($q) use ($officeId) {
                    self::applyOfficeDistributionScope($q, $officeId);
                    $q->where(function ($types) {
                        foreach (self::documentGroupKeysForScope('distribution') as $key) {
                            $types->orWhere(function ($t) use ($key) {
                                self::applyMasterlistGroupFilter($t, $key);
                            });
                        }
                    });
                });
            });
        }

        return self::applyOfficeInventoryCommonFilters($query);
    }

    /**
     * Helper used for dcn document group keys.
     */
    public static function dcnDocumentGroupKeys(): array
    {
        return ['internal_docs', 'external_docs'];
    }

    /**
     * Applies a query filter/scope: apply dcn document type filter.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     */
    protected static function applyDcnDocumentTypeFilter($query)
    {
        return $query->where(function ($outer) {
            foreach (self::dcnDocumentGroupKeys() as $key) {
                $outer->orWhere(function ($q) use ($key) {
                    self::applyMasterlistGroupFilter($q, $key);
                });
            }
        });
    }

    /**
     * Filter by parent document type the same way Inventory type tabs do
     * (dcs_document_requests.doc_type_id = parent type id).
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     */
    protected static function applyMasterlistGroupFilter($query, string $groupKey)
    {
        $parentId = RegisterQueryHelper::parentTypeIdMap()[$groupKey] ?? null;
        if (! $parentId) {
            $query->whereRaw('1 = 0');

            return $query;
        }

        return $query->where(function ($q) use ($parentId) {
            $q->where('ml.doc_type_id', (int) $parentId)
                ->orWhereExists(function ($r) use ($parentId) {
                    $r->select(DB::raw(1))
                        ->from('dcs_document_requests as dr')
                        ->whereColumn('dr.id', 'ml.request_id')
                        ->where('dr.doc_type_id', (int) $parentId);
                })
                ->orWhereExists(function ($r) use ($parentId) {
                    $r->select(DB::raw(1))
                        ->from('dcs_document_requests as dr')
                        ->join('dcs_doc_types as st', 'st.id', '=', 'dr.sub_type_id')
                        ->whereColumn('dr.id', 'ml.request_id')
                        ->where('st.parent_id', (int) $parentId);
                })
                ->orWhereExists(function ($r) use ($parentId) {
                    $r->select(DB::raw(1))
                        ->from('dcs_doc_types as mt')
                        ->whereColumn('mt.id', 'ml.doc_type_id')
                        ->where('mt.parent_id', (int) $parentId);
                });
        });
    }

    /**
     * Helper used for office document total.
     */
    public static function officeDocumentTotal(?int $officeId = null, string $receiptFilter = 'all'): int
    {
        $officeId = $officeId ?? RegisterQueryHelper::currentOfficeId();

        return (int) self::rememberOfficeInventory(
            'total.v2.' . $receiptFilter . '.' . (int) ($officeId ?? 0),
            function () use ($officeId, $receiptFilter) {
                if (! $officeId) {
                    return 0;
                }

                return (int) self::officeDocumentsDistinctQuery('all', (int) $officeId, $receiptFilter)->count();
            }
        );
    }

    /**
     * Helper used for office incoming attention breakdown.
     * @return array{pending: int, appraisable: int, total: int}
     */
    public static function officeIncomingAttentionBreakdown(?int $officeId = null, bool $forceFresh = false): array
    {
        $officeId = $officeId ?? RegisterQueryHelper::currentOfficeId();

        $cacheKey = 'incoming.attention.v2.'.(int) ($officeId ?? 0);
        if ($forceFresh) {
            // Only clear this office's own key instead of bumping the global version for all 100+ users.
            try {
                $curOffice = (int) (RegisterQueryHelper::currentOfficeId() ?? 0);
                $rdp = auth()->user()?->permissions?->can_access_rdp ? '1' : '0';
                \Illuminate\Support\Facades\Cache::forget(
                    'dcs.ofi.inv.'.self::officeInventoryCacheVersion().'.'.$curOffice.'.'.$rdp.'.'.$cacheKey
                );
            } catch (\Throwable) {
                // Non-fatal.
            }
        }

        return self::rememberOfficeInventory(
            $cacheKey,
            function () use ($officeId) {
        $pending = self::officeDocumentTotal($officeId, 'pending');
                $appraisable = 0;
        $perms = auth()->user()?->permissions;
                if ($perms && ($perms->is_sadm || $perms->can_access_rdp) && $officeId) {
                    // SQL distinct count only — no row hydration for the nav badge.
                    $appraisable = self::officeDocumentTotal($officeId, 'received_for_appraisal');
                }

                return [
                    'pending' => $pending,
                    'appraisable' => $appraisable,
                    'total' => $pending + $appraisable,
                ];
            },
            45
        );
    }

    /**
     * Helper used for office incoming attention total.
     */
    public static function officeIncomingAttentionTotal(?int $officeId = null, bool $forceFresh = false): int
    {
        return (int) (self::officeIncomingAttentionBreakdown($officeId, $forceFresh)['total'] ?? 0);
    }

    /**
     * Helper used for request is linked to office intake.
     */
    public static function requestIsLinkedToOfficeIntake(int $requestId): bool
    {
        if ($requestId < 1) {
            return false;
        }

        return isset(self::requestIdsLinkedToOfficeIntake([$requestId])[$requestId]);
    }

    /**
     * Link claimed (not yet finalized) intakes to draft requests by exact title only.
     * Never match on document number — shared form nos (e.g. CSPC-F-COL-13) wrongly
     * lock Delete on unrelated drafts.
     *
     * @param  list<array{request_id:int,title:string,doc_no:string}>  $drafts
     */
    public static function backfillDraftIntakeLinks(array $drafts): void
    {
        if ($drafts === []) {
            return;
        }

        // Drop false links first (cookie/doc-no accidents), then optional title repair.
        self::unlinkMismatchedDraftIntakeLinks($drafts);

        $byTitle = [];
        foreach ($drafts as $draft) {
            $rid = (int) ($draft['request_id'] ?? 0);
            if ($rid < 1 || self::requestIsLinkedToOfficeIntake($rid)) {
                continue;
            }
            $title = mb_strtolower(trim((string) ($draft['title'] ?? '')));
            if ($title !== '' && $title !== 'untitled draft') {
                $byTitle[$title] = $rid;
            }
        }
        if ($byTitle === []) {
            return;
        }

        foreach (['drf' => 'dcs_office_intake_drf', 'dcn' => 'dcs_office_intake_dcn'] as $type => $table) {
            if (! self::hasTableCached($table) || ! self::hasColumnCached($table, 'registered_request_id')) {
                continue;
            }
            if (! self::hasColumnCached($table, 'rfio_claimed_at')) {
                continue;
            }
            $query = DB::table($table)
                ->whereNotNull('rfio_claimed_at')
                ->where(function ($q) {
                    $q->whereNull('registered_request_id')->orWhere('registered_request_id', 0);
                });
            if (self::hasColumnCached($table, 'rfio_registered_at')) {
                $query->whereNull('rfio_registered_at');
            }
            foreach ($query->orderByDesc('id')->limit(100)->get() as $row) {
                $title = mb_strtolower(trim((string) ($type === 'dcn'
                    ? ($row->document_title ?? '')
                    : ($row->doc_title ?? ''))));
                $requestId = $byTitle[$title] ?? 0;
                if ($requestId > 0) {
                    self::linkIntakeToRegistrationRequest($type, (int) $row->id, $requestId);
                }
            }
        }
    }

    /**
     * Clear draft↔intake links that do not share the intake title (and are not finalized).
     * Restores Delete on drafts that were wrongly locked by cookie / doc-no backfill.
     *
     * @param  list<array{request_id:int,title:string,doc_no?:string}>  $drafts
     */
    public static function unlinkMismatchedDraftIntakeLinks(array $drafts): void
    {
        if ($drafts === []) {
            return;
        }

        $titlesByRequest = [];
        foreach ($drafts as $draft) {
            $rid = (int) ($draft['request_id'] ?? 0);
            if ($rid < 1) {
                continue;
            }
            $titlesByRequest[$rid] = mb_strtolower(trim((string) ($draft['title'] ?? '')));
        }
        if ($titlesByRequest === []) {
            return;
        }

        foreach (['drf' => 'dcs_office_intake_drf', 'dcn' => 'dcs_office_intake_dcn'] as $type => $table) {
            if (! self::hasTableCached($table) || ! self::hasColumnCached($table, 'registered_request_id')) {
                continue;
            }
            $query = DB::table($table)
                ->whereIn('registered_request_id', array_keys($titlesByRequest));
            if (self::hasColumnCached($table, 'rfio_registered_at')) {
                $query->whereNull('rfio_registered_at');
            }
            foreach ($query->get() as $row) {
                $requestId = (int) ($row->registered_request_id ?? 0);
                $draftTitle = $titlesByRequest[$requestId] ?? '';
                $intakeTitle = mb_strtolower(trim((string) ($type === 'dcn'
                    ? ($row->document_title ?? '')
                    : ($row->doc_title ?? ''))));
                // Syllabi office DRFs use a pack title on Register that differs from the
                // request title — keep those links.
                if ($type === 'drf' && (int) ($row->course_id ?? 0) > 0) {
                    continue;
                }
                if ($draftTitle !== '' && $intakeTitle !== '' && $draftTitle === $intakeTitle) {
                    continue;
                }

                DB::table($table)->where('id', (int) $row->id)->update([
                    'registered_request_id' => null,
                    'updated_at' => now(),
                ]);
            }
        }
    }

    /**
     * Helper used for request ids linked to office intake.
     * @param  list<int>  $requestIds
     * @return array<int, true>
     */
    public static function requestIdsLinkedToOfficeIntake(array $requestIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $requestIds))));
        if ($ids === []) {
            return [];
        }

        $linked = [];
        foreach (['dcs_office_intake_drf', 'dcs_office_intake_dcn'] as $table) {
            if (! self::hasTableCached($table) || ! self::hasColumnCached($table, 'registered_request_id')) {
                continue;
            }
            foreach (DB::table($table)->whereIn('registered_request_id', $ids)->pluck('registered_request_id') as $id) {
                $linked[(int) $id] = true;
            }
        }

        return $linked;
    }

    /**
     * Tells whether is incoming notice url — used for access and UI decisions.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function isIncomingNoticeUrl(?string $url): bool
    {
        if ($url === null || trim($url) === '') {
            return false;
        }

        $path = (string) (parse_url($url, PHP_URL_PATH) ?? $url);

        return str_contains($path, '/dcs/office/incoming');
    }

    /**
     * Helper used for incoming document code from url.
     */
    public static function incomingDocumentCodeFromUrl(?string $url): ?string
    {
        if (! self::isIncomingNoticeUrl($url)) {
            return null;
        }

        $query = parse_url($url, PHP_URL_QUERY);
        $params = [];
        if (is_string($query) && $query !== '') {
            parse_str($query, $params);
        }

        $doc = trim((string) ($params['doc'] ?? ''));

        return $doc !== '' ? $doc : null;
    }

    /**
     * Helper used for incoming notice still open.
     */
    public static function incomingNoticeStillOpen(?string $url): bool
    {
        if (! self::isIncomingNoticeUrl($url)) {
            return false;
        }

        $doc = self::incomingDocumentCodeFromUrl($url);
        if ($doc === null) {
            return self::officeIncomingAttentionTotal() > 0;
        }

        $officeId = (int) (RegisterQueryHelper::currentOfficeId() ?? 0);
        if ($officeId < 1) {
            return false;
        }

        $unreceived = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_distribution as dist', 'dist.request_id', '=', 'ml.request_id')
            ->join('dcs_distribution_offices as doff', 'doff.distribution_id', '=', 'dist.id')
            ->where('doff.office_id', $officeId)
            ->whereNull('doff.office_received_at')
            ->whereRaw('LOWER(ml.doc_no) = ?', [strtolower($doc)])
            ->exists();
        if ($unreceived) {
            return true;
        }

        $perms = auth()->user()?->permissions;
        if (! $perms || (! $perms->is_sadm && ! $perms->can_access_rdp)) {
            return false;
        }
        if (! self::hasTableCached('rdp_received_documents')) {
            return false;
        }

        $officeCode = RegisterQueryHelper::currentOfficeCode();
        if (! $officeCode) {
            return false;
        }

        return DB::table('rdp_received_documents')
            ->where('source_subsystem', 'DCS')
            ->where('status', 'pending')
            ->whereRaw('LOWER(document_code) = ?', [strtolower($doc)])
            ->whereRaw('LOWER(target_office) = ?', [strtolower($officeCode)])
            ->exists();
    }

    /**
     * Helper used for office document groups.
     * @param  'all'|'received'|'pending'  $receiptFilter
     * @return list<array{key: string, label: string, count: int}>
     */
    public static function officeDocumentGroups(
        ?int $officeId = null,
        bool $onlyWithDocuments = true,
        string $receiptFilter = 'all'
    ): array {
        $officeId = $officeId ?? RegisterQueryHelper::currentOfficeId();
        $onlyFlag = $onlyWithDocuments ? '1' : '0';

        return self::rememberOfficeInventory(
            'groups.v2.' . $receiptFilter . '.' . $onlyFlag . '.' . (int) ($officeId ?? 0),
            function () use ($officeId, $onlyWithDocuments, $receiptFilter) {
                return self::buildOfficeDocumentGroups($officeId, $onlyWithDocuments, $receiptFilter);
            }
        );
    }

    /**
     * Builds or formats data for build office document groups.
     * @return list<array{key: string, label: string, count: int}>
     */
    private static function buildOfficeDocumentGroups(
        ?int $officeId,
        bool $onlyWithDocuments,
        string $receiptFilter
    ): array {
        $groups = [];
        foreach (self::documentGroupDefs() as $key => $label) {
            $count = 0;
            if ($officeId) {
                $count = (int) self::officeDocumentsDistinctQuery($key, (int) $officeId, $receiptFilter)->count();
            }
            if ($onlyWithDocuments && $count < 1) {
                continue;
            }
            $groups[] = [
                'key' => $key,
                'label' => $label,
                'count' => $count,
            ];
        }

        return $groups;
    }

    /**
     * Filter distributed docs by physical receipt status for the office.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     * @param  'all'|'received'|'pending'  $receiptFilter
     */
    protected static function applyOfficeReceiptFilter($query, int $officeId, string $receiptFilter): void
    {
        $keepAwaitingAppraisal = $receiptFilter === 'received_for_appraisal';
        if ($keepAwaitingAppraisal) {
            $receiptFilter = 'received';
        }

        if ($receiptFilter === 'all' || $officeId < 1) {
            return;
        }
        // While Historical Backfill / Mute Client Notifications is enabled, hide only documents
        // tagged as historical backfill; live/urgent distributions still appear in Office Incoming.
        if (($receiptFilter === 'pending' || $keepAwaitingAppraisal) && \App\Services\DcsGovernanceService::isClientNotificationsMuted()) {
            if (self::hasColumnCached('dcs_document_requests', 'is_historical_backfill')) {
                $query->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('dcs_document_requests as dr_bf')
                        ->whereColumn('dr_bf.id', 'ml.request_id')
                        ->where('dr_bf.is_historical_backfill', true);
                });
            } else {
                $query->whereRaw('1 = 0');

                return;
            }
        }
        if (! self::hasColumnCached('dcs_distribution_offices', 'office_received_at')) {
            if ($receiptFilter === 'received') {
                $query->whereRaw('1 = 0');
            }

            return;
        }

        $query->whereExists(function ($q) use ($officeId, $receiptFilter) {
            $q->select(DB::raw(1))
                ->from('dcs_document_distribution as dist_rcpt')
                ->join('dcs_distribution_offices as doff_rcpt', 'doff_rcpt.distribution_id', '=', 'dist_rcpt.id')
                ->whereColumn('dist_rcpt.request_id', 'ml.request_id')
                ->where('doff_rcpt.office_id', $officeId);
            if ($receiptFilter === 'received') {
                $q->whereNotNull('doff_rcpt.office_received_at');
            } elseif ($receiptFilter === 'pending') {
                $q->whereNull('doff_rcpt.office_received_at');
            }
        });

        // Received masterlist keeps all revisions this office has received & appraised (latest as parent, superseded/obsolete as collapsible children).
        // A newly incoming copy with a pending DCS appraisal stays on Incoming until that office creates the record, without removing the older copy from Masterlist.
        if ($receiptFilter === 'received') {
            if ($keepAwaitingAppraisal) {
                RegisterQueryHelper::applyLatestRevisionStatus($query, 'ml');
                self::onlyPendingAppraisal($query, $officeId);
            } else {
                self::excludePendingAppraisal($query, $officeId);
            }
        }

        // A copy this office has already received stays on the masterlist only.
        // Save and Appraise stays off Incoming until the admin forwards the appraisal.
        // Pending badge/list both use latest-only — obsolete unreceived revisions must not inflate the count.
        if ($receiptFilter === 'pending') {
            RegisterQueryHelper::applyLatestRevisionStatus($query, 'ml');
            self::excludeUnforwardedAppraisal($query);
            $query->whereNotExists(function ($q) use ($officeId) {
                $q->select(DB::raw(1))
                    ->from('dcs_document_distribution as dist_got')
                    ->join('dcs_distribution_offices as doff_got', 'doff_got.distribution_id', '=', 'dist_got.id')
                    ->whereColumn('dist_got.request_id', 'ml.request_id')
                    ->where('doff_got.office_id', $officeId)
                    ->whereNotNull('doff_got.office_received_at');
            });
        }
    }

    /**
     * A Save and Appraise registration stays out of Incoming until the admin forwards it.
     */
    protected static function excludeUnforwardedAppraisal($query): void
    {
        if (! self::hasColumnCached('dcs_document_requests', 'appraisal_opt_in')) {
            return;
        }

        $query->whereNotExists(function ($q) {
            $q->select(DB::raw(1))
                ->from('dcs_document_requests as dr_appr')
                ->whereColumn('dr_appr.id', 'ml.request_id')
                ->where('dr_appr.appraisal_opt_in', true);
            if (self::hasTableCached('rdp_received_documents')) {
                $q->whereNotExists(function ($inner) {
                    $inner->select(DB::raw(1))
                        ->from('rdp_received_documents as rdp_appr')
                        ->where('rdp_appr.source_subsystem', 'DCS')
                        ->whereRaw("COALESCE(rdp_appr.metadata->>'dcs_request_id', '') = dr_appr.id::text");
                });
            }
        });
    }

    /**
     * True when this office still has a pending DCS appraisal intake for the document.
     */
    public static function officeHasPendingAppraisalIntake(?string $officeCode, int $requestId, string $docNo = ''): bool
    {
        $officeCode = strtoupper(trim((string) $officeCode));
        if ($officeCode === '' || $requestId < 1 || ! self::hasTableCached('rdp_received_documents')) {
            return false;
        }

        $intakeCode = \App\Services\RdpIntakeService::documentCodeForRequest($requestId, $docNo);
        $docNo = trim($docNo);

        return DB::table('rdp_received_documents')
            ->where('source_subsystem', 'DCS')
            ->where('status', 'pending')
            ->whereRaw('LOWER(target_office) = ?', [strtolower($officeCode)])
            ->where(function ($q) use ($docNo, $intakeCode, $requestId) {
                if ($docNo !== '') {
                    $q->orWhereRaw('LOWER(document_code) = ?', [strtolower($docNo)]);
                }
                $q->orWhereRaw('LOWER(document_code) = ?', [strtolower($intakeCode)])
                    ->orWhereRaw("COALESCE(metadata->>'dcs_request_id', '') = ?", [(string) $requestId]);
            })
            ->exists();
    }

    /**
     * Keep a received copy off the office masterlist while its DCS appraisal is still pending.
     * Applies for every office — Incoming → receive → Appraisal → Masterlist.
     */
    protected static function excludePendingAppraisal($query, int $officeId): void
    {
        $officeCode = self::officeCodeForAppraisalFilter($officeId);
        if ($officeCode === null) {
            return;
        }

        $query->whereNotExists(function ($q) use ($officeCode) {
            self::applyPendingAppraisalExists($q, $officeCode);
        });
    }

    /**
     * Incoming "awaiting appraisal" — only received copies still held by a pending RDP intake.
     */
    protected static function onlyPendingAppraisal($query, int $officeId): void
    {
        $officeCode = self::officeCodeForAppraisalFilter($officeId);
        if ($officeCode === null) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereExists(function ($q) use ($officeCode) {
            self::applyPendingAppraisalExists($q, $officeCode);
        });
    }

    /**
     * Helper used for office code for appraisal filter.
     */
    protected static function officeCodeForAppraisalFilter(int $officeId): ?string
    {
        if ($officeId < 1 || ! self::hasTableCached('rdp_received_documents')) {
            return null;
        }

        $officeTbl = self::hasTableCached('sys_office') ? 'sys_office' : 'office';
        $officeCode = DB::table($officeTbl)->where('id', $officeId)->value('office_code');
        if (! is_string($officeCode) || trim($officeCode) === '') {
            return null;
        }

        return trim($officeCode);
    }

    /**
     * Applies a query filter/scope: apply pending appraisal exists.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     */
    protected static function applyPendingAppraisalExists($q, string $officeCode): void
    {
        $q->select(DB::raw(1))
            ->from('rdp_received_documents as rdp_hold')
            ->where('rdp_hold.source_subsystem', 'DCS')
            ->where('rdp_hold.status', 'pending')
            ->whereRaw('LOWER(rdp_hold.target_office) = ?', [strtolower($officeCode)])
            ->where(function ($match) {
                $match->whereRaw("COALESCE(rdp_hold.metadata->>'dcs_request_id', '') = ml.request_id::text")
                    ->orWhereRaw("rdp_hold.document_code = CONCAT('DCS-REQ-', ml.request_id::text)")
                    ->orWhere(function ($legacy) {
                        $legacy->whereRaw("COALESCE(rdp_hold.metadata->>'dcs_request_id', '') = ''")
                            ->whereColumn('rdp_hold.document_code', 'ml.doc_no');
                    });
            });
    }

    /**
     * Helper used for keep latest distributed documents.
     */
    protected static function keepLatestDistributedDocuments($records)
    {
        $best = [];
        foreach ($records as $ml) {
            $status = strtolower(trim((string) ($ml->revision_status ?? 'latest')));
            if ($status === '') {
                $status = 'latest';
            }
            // Random Check / office lists must only show current (latest) distributed docs.
            if ($status !== 'latest') {
                continue;
            }
            $docNo = strtolower(trim((string) ($ml->doc_no ?? '')));
            $title = strtolower(trim((string) ($ml->doc_title ?? '')));
            $key = $docNo !== '' ? $docNo.'||'.$title : 'id:'.(int) ($ml->id ?? 0);
            $candidate = [
                'row' => $ml,
                'current' => 1,
                'rev' => (int) ($ml->revise_no ?? 0),
                'id' => (int) ($ml->id ?? 0),
            ];
            if (! isset($best[$key]) || self::distributedCopyIsCurrent($candidate, $best[$key])) {
                $best[$key] = $candidate;
            }
        }

        return collect(array_values(array_map(fn (array $item) => $item['row'], $best)))->sortBy(function ($ml) {
            $docNo = trim((string) ($ml->doc_no ?? ''));

            return sprintf('%d-%s-%010d', $docNo === '' ? 1 : 0, $docNo, (int) ($ml->id ?? 0));
        }, SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /**
     * Helper used for distributed copy is current.
     */
    protected static function distributedCopyIsCurrent(array $candidate, array $current): bool
    {
        if ($candidate['current'] !== $current['current']) {
            return $candidate['current'] > $current['current'];
        }
        if ($candidate['rev'] !== $current['rev']) {
            return $candidate['rev'] > $current['rev'];
        }

        return $candidate['id'] > $current['id'];
    }

    /**
     * Lists or paginates data for list office documents.
     * @param  'all'|'received'|'pending'|'received_for_appraisal'  $receiptFilter
     * @return list<array{
     */
    public static function listOfficeDocuments(
        string $groupKey,
        ?int $officeId = null,
        string $receiptFilter = 'all',
        ?int $limit = null
    ): array {
        $officeId = $officeId ?? RegisterQueryHelper::currentOfficeId();
        if (! $officeId) {
            return [];
        }

        // Hard cap so accidental full scans cannot blow memory on large offices.
        $limit = $limit === null ? null : max(1, min(500, $limit));
        $cacheKey = 'rows.v2.' . $receiptFilter . '.' . ($groupKey === '' ? 'all' : $groupKey)
            . '.' . (int) $officeId . '.' . ($limit ?? 'all');

        return self::rememberOfficeInventory(
            $cacheKey,
            function () use ($groupKey, $officeId, $receiptFilter, $limit) {
                return self::buildOfficeDocumentRows($groupKey, (int) $officeId, $receiptFilter, $limit, 1);
            }
        );
    }

    /**
     * DB-paged office document list (distinct current copy per doc no + title).
     * @param  'all'|'received'|'pending'|'received_for_appraisal'  $receiptFilter
     */
    public static function paginateOfficeDocuments(
        string $groupKey,
        ?int $officeId = null,
        string $receiptFilter = 'all',
        int $perPage = 25,
        ?int $page = null,
        string $search = ''
    ): \Illuminate\Pagination\LengthAwarePaginator {
        $officeId = $officeId ?? RegisterQueryHelper::currentOfficeId();
        $perPage = max(10, min(100, $perPage));
        $page = max(1, (int) ($page ?? request()->input('page', 1)));
        $search = trim($search);

        if (! $officeId) {
            return new \Illuminate\Pagination\LengthAwarePaginator([], 0, $perPage, $page);
        }

        $cacheKey = 'page.v3.' . $receiptFilter . '.' . ($groupKey === '' ? 'all' : $groupKey)
            . '.' . (int) $officeId . '.' . $perPage . '.' . $page
            . '.q.' . md5(mb_strtolower($search));

        /** @var array{total:int,page:int,rows:list<array<string,mixed>>} $payload */
        $payload = self::rememberOfficeInventory(
            $cacheKey,
            function () use ($groupKey, $officeId, $receiptFilter, $perPage, $page, $search) {
                $distinct = self::officeDocumentsDistinctQuery($groupKey, (int) $officeId, $receiptFilter);
                self::applyOfficeDocumentSearch($distinct, $search);
                $total = (int) (clone $distinct)->count();
                $lastPage = max(1, (int) ceil(max(0, $total) / $perPage));
                $page = min($page, $lastPage);
                $records = (clone $distinct)
                    ->orderByRaw("CASE WHEN COALESCE(TRIM(doc_no), '') = '' THEN 1 ELSE 0 END")
                    ->orderBy('doc_no')
                    ->orderByDesc('revise_no')
                    ->orderBy('id')
                    ->forPage($page, $perPage)
                    ->get();

                return [
                    'total' => $total,
                    'page' => $page,
                    'rows' => self::mapOfficeDocumentRows($records, (int) $officeId, (($page - 1) * $perPage) + 1),
                ];
            },
            $search !== '' ? 15 : 60
        );

        $page = max(1, (int) ($payload['page'] ?? $page));

        return new \Illuminate\Pagination\LengthAwarePaginator(
            $payload['rows'] ?? [],
            (int) ($payload['total'] ?? 0),
            $perPage,
            $page,
            [
                'path' => request()->url(),
                'pageName' => 'page',
            ]
        );
    }

    /**
     * Incoming queue: pending receipts first, then received-awaiting-appraisal — DB-paged.
     * rows: \Illuminate\Pagination\LengthAwarePaginator,
     * total: int,
     * pending_total: int,
     * appraisal_total: int,
     * active_count: int
     * }
     * @return array{
     */
    public static function paginateOfficeIncomingDocuments(
        string $groupKey,
        ?int $officeId = null,
        int $perPage = 25,
        ?int $page = null,
        string $search = ''
    ): array {
        $officeId = $officeId ?? RegisterQueryHelper::currentOfficeId();
        $perPage = max(10, min(100, $perPage));
        $page = max(1, (int) ($page ?? request()->input('page', 1)));
        $search = trim($search);

        if (! $officeId) {
            $empty = new \Illuminate\Pagination\LengthAwarePaginator([], 0, $perPage, 1);

            return [
                'rows' => $empty,
                'total' => 0,
                'pending_total' => 0,
                'appraisal_total' => 0,
                'active_count' => 0,
            ];
        }

        $cacheKey = 'incoming.page.v3.' . ($groupKey === '' ? 'all' : $groupKey)
            . '.' . (int) $officeId . '.' . $perPage . '.' . $page
            . '.q.' . md5(mb_strtolower($search));

        /** @var array{total:int,page:int,pending_total:int,appraisal_total:int,rows:list<array<string,mixed>>} $payload */
        $payload = self::rememberOfficeInventory(
            $cacheKey,
            function () use ($groupKey, $officeId, $perPage, $page, $search) {
                $pendingQ = self::officeDocumentsDistinctQuery($groupKey, (int) $officeId, 'pending');
                self::applyOfficeDocumentSearch($pendingQ, $search);
                $appraisalQ = self::officeDocumentsDistinctQuery($groupKey, (int) $officeId, 'received_for_appraisal');
                self::applyOfficeDocumentSearch($appraisalQ, $search);
                $pendingTotal = (int) (clone $pendingQ)->count();
                $appraisalTotal = (int) (clone $appraisalQ)->count();
                $total = $pendingTotal + $appraisalTotal;
                $lastPage = max(1, (int) ceil(max(0, $total) / $perPage));
                $page = min($page, $lastPage);
                $offset = ($page - 1) * $perPage;

                $rows = [];
                $itemStart = $offset + 1;

                if ($offset < $pendingTotal) {
                    $take = min($perPage, $pendingTotal - $offset);
                    $pendingRecords = (clone $pendingQ)
                        ->orderByRaw("CASE WHEN COALESCE(TRIM(doc_no), '') = '' THEN 1 ELSE 0 END")
                        ->orderBy('doc_no')
                        ->orderByDesc('revise_no')
                        ->orderBy('id')
                        ->offset($offset)
                        ->limit($take)
                        ->get();
                    $rows = array_merge($rows, self::mapOfficeDocumentRows($pendingRecords, (int) $officeId, $itemStart));
                }

                $filled = count($rows);
                if ($filled < $perPage && $appraisalTotal > 0) {
                    $appraisalOffset = max(0, $offset - $pendingTotal);
                    $appraisalTake = $perPage - $filled;
                    $appraisalRecords = (clone $appraisalQ)
                        ->orderByRaw("CASE WHEN COALESCE(TRIM(doc_no), '') = '' THEN 1 ELSE 0 END")
                        ->orderBy('doc_no')
                        ->orderByDesc('revise_no')
                        ->orderBy('id')
                        ->offset($appraisalOffset)
                        ->limit($appraisalTake)
                        ->get();
                    $appraisalRows = self::mapOfficeDocumentRows(
                        $appraisalRecords,
                        (int) $officeId,
                        $itemStart + $filled
                    );
                    $canAppraise = (bool) (auth()->user()?->permissions?->is_sadm
                        || auth()->user()?->permissions?->can_access_rdp);
                    $officeCode = RegisterQueryHelper::currentOfficeCode();
                    $appraisalUrls = \App\Services\RdpIntakeService::appraisalUrlsForReceivedOfficeDocs(
                        $officeCode,
                        $appraisalRows
                    );
                    foreach ($appraisalRows as &$row) {
                        $requestId = (int) ($row['request_id'] ?? 0);
                        $docNo = trim((string) ($row['doc_no'] ?? ''));
                        $url = ($docNo !== '' ? ($appraisalUrls[$docNo] ?? null) : null)
                            ?? ($appraisalUrls['request:'.$requestId] ?? null)
                            ?? ($appraisalUrls[\App\Services\RdpIntakeService::documentCodeForRequest($requestId, $docNo)] ?? null);
                        $row['appraisal_url'] = ($canAppraise && $url) ? $url : null;
                        $row['awaiting_appraisal'] = true;
                        $row['can_receive'] = false;
                    }
                    unset($row);
                    $rows = array_merge($rows, $appraisalRows);
                }

                return [
                    'total' => $total,
                    'page' => $page,
                    'pending_total' => $pendingTotal,
                    'appraisal_total' => $appraisalTotal,
                    'rows' => $rows,
                ];
            },
            $search !== '' ? 15 : 45
        );

        $page = max(1, (int) ($payload['page'] ?? $page));
        $total = (int) ($payload['total'] ?? 0);
        $pendingTotal = (int) ($payload['pending_total'] ?? 0);
        $appraisalTotal = (int) ($payload['appraisal_total'] ?? 0);

        return [
            'rows' => new \Illuminate\Pagination\LengthAwarePaginator(
                $payload['rows'] ?? [],
                $total,
                $perPage,
                $page,
                [
                    'path' => request()->url(),
                    'pageName' => 'page',
                ]
            ),
            'total' => $groupKey === '' || $groupKey === 'all'
                ? $total
                : $pendingTotal,
            'pending_total' => $pendingTotal,
            'appraisal_total' => $appraisalTotal,
            'active_count' => $total,
        ];
    }

    /**
     * Filtered masterlist query for one office + receipt/type tab (before distinct).
     */
    public static function officeDocumentsFilteredQuery(
        string $groupKey,
        int $officeId,
        string $receiptFilter
    ) {
        if ($groupKey === '' || $groupKey === 'all') {
            $query = self::officeMasterlistQuery($officeId, null);
        } else {
            if (! isset(self::documentGroupDefs()[$groupKey])) {
                return DB::table('dcs_masterlist_registration as ml')->whereRaw('1 = 0');
            }
            $query = self::applyMasterlistGroupFilter(
                self::officeMasterlistQuery($officeId, self::documentGroupScope($groupKey)),
                $groupKey
            );
        }

        self::applyOfficeReceiptFilter($query, $officeId, $receiptFilter);

        return $query;
    }

    /**
     * One current distributed copy per document number + title (SQL window).
     */
    private static function officeDocumentsDistinctQuery(
        string $groupKey,
        int $officeId,
        string $receiptFilter
    ) {
        $query = self::officeDocumentsFilteredQuery($groupKey, $officeId, $receiptFilter);

        $select = [
                'ml.id',
                'ml.doc_no',
                'ml.revise_no',
                'ml.doc_title',
                'ml.effectivity_date',
        ];
        if (self::hasColumnCached('dcs_masterlist_registration', 'no_pages')) {
            $select[] = 'ml.no_pages';
        }
        if (self::hasColumnCached('dcs_masterlist_registration', 'request_id')) {
            $select[] = 'ml.request_id';
        }
        if (RegisterQueryHelper::supportsRevisionStatus()) {
            $select[] = 'ml.revision_status';
        }

        $driver = Schema::getConnection()->getDriverName();
        $orderSql = $driver === 'pgsql'
            ? 'ml.revise_no DESC NULLS LAST, ml.id DESC'
            : 'ml.revise_no DESC, ml.id DESC';

        $inner = (clone $query)->select(array_merge($select, [
            DB::raw(
                "ROW_NUMBER() OVER (
                    PARTITION BY LOWER(TRIM(COALESCE(ml.doc_no, ''))), LOWER(TRIM(COALESCE(ml.doc_title, '')))
                    ORDER BY {$orderSql}
                ) as ofi_rn"
            ),
        ]));

        return DB::query()->fromSub($inner, 'ofi_ml')->where('ofi_rn', 1);
    }

    /**
     * Builds or formats data for build office document rows.
     * @return list<array<string, mixed>>
     */
    private static function buildOfficeDocumentRows(
        string $groupKey,
        int $officeId,
        string $receiptFilter,
        ?int $limit = null,
        int $itemStart = 1
    ): array {
        if (! $officeId) {
            return [];
        }

        $distinct = self::officeDocumentsDistinctQuery($groupKey, $officeId, $receiptFilter)
            ->orderByRaw("CASE WHEN COALESCE(TRIM(doc_no), '') = '' THEN 1 ELSE 0 END")
            ->orderBy('doc_no')
            ->orderByDesc('revise_no')
            ->orderBy('id');

        if ($limit !== null) {
            $distinct->limit($limit);
        }

        return self::mapOfficeDocumentRows($distinct->get(), $officeId, $itemStart);
    }

    /**
     * Helper used for map office document rows.
     * @param  iterable<int, object>  $records
     * @return list<array<string, mixed>>
     */
    private static function mapOfficeDocumentRows(iterable $records, int $officeId, int $itemStart = 1): array
    {
        $records = collect($records);
        $receipts = self::officeDistributionReceipts(
            $officeId,
            $records->pluck('request_id')->filter()->map(fn ($id) => (int) $id)->unique()->all()
        );

        $rows = [];
        $itemNo = max(1, $itemStart) - 1;
        foreach ($records as $ml) {
            $itemNo++;
            $pagesRaw = $ml->no_pages ?? null;
            $pages = ($pagesRaw !== null && $pagesRaw !== '')
                ? (string) (int) $pagesRaw
                : '';
            $requestId = (int) ($ml->request_id ?? 0);
            $receipt = $receipts[$requestId] ?? null;
            $receivedAt = $receipt['received_at'] ?? null;
            $rows[] = [
                'item_no' => $itemNo,
                'request_id' => $requestId,
                'doc_no' => (string) ($ml->doc_no ?? ''),
                'rev_no' => (int) ($ml->revise_no ?? 0),
                'doc_title' => (string) ($ml->doc_title ?? ''),
                'pages' => $pages,
                'effectivity_date' => $ml->effectivity_date
                    ? RegisterQueryHelper::formatRdpPeriodDate($ml->effectivity_date)
                    : null,
                'can_receive' => $requestId > 0 && $receipt !== null && $receivedAt === null,
                'received_at' => $receivedAt,
                'received_by_name' => (string) ($receipt['received_by_name'] ?? ''),
                'distributed_date' => $receipt['distributed_date'] ?? null,
                'receipt_deadline' => $receipt['receipt_deadline'] ?? null,
                'receipt_overdue' => ! empty($receipt['receipt_overdue']),
            ];
        }

        return $rows;
    }

    /**
     * Helper used for office distribution receipts.
     * @param  list<int>  $requestIds
     * @return array<int, array{received_at: string|null, received_by_name: string}>
     */
    protected static function officeDistributionReceipts(int $officeId, array $requestIds): array
    {
        $requestIds = array_values(array_filter($requestIds, static fn (int $id) => $id > 0));
        if ($requestIds === [] || ! self::hasColumnCached('dcs_distribution_offices', 'office_received_at')) {
            return [];
        }

        $selectCols = [
            'dist.request_id',
            'dist.doc_distribution_date_actual',
            'doff.office_received_at',
            'doff.office_received_by',
        ];
        if (self::hasColumnCached('dcs_distribution_offices', 'distribution_date')) {
            $selectCols[] = 'doff.distribution_date';
        }
        if (self::hasColumnCached('dcs_distribution_offices', 'distributed_at')) {
            $selectCols[] = 'doff.distributed_at';
        }

        $rows = DB::table('dcs_document_distribution as dist')
            ->join('dcs_distribution_offices as doff', 'doff.distribution_id', '=', 'dist.id')
            ->whereIn('dist.request_id', $requestIds)
            ->where('doff.office_id', $officeId)
            ->get($selectCols);

        $names = [];
        $receiverIds = $rows
            ->pluck('office_received_by')
            ->filter(fn ($id) => $id !== null && (int) $id > 0)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        if ($receiverIds !== []) {
            $accDetailsTbl = self::hasTableCached('sys_account_details') ? 'sys_account_details' : 'account_details';
            $names = DB::table($accDetailsTbl)
                ->whereIn('account_id', $receiverIds)
                ->get(['account_id', 'first_name', 'last_name'])
                ->mapWithKeys(fn ($d) => [
                    (int) $d->account_id => trim(trim((string) ($d->first_name ?? '')) . ' ' . trim((string) ($d->last_name ?? ''))),
                ])
                ->all();
        }

        $out = [];
        foreach ($rows as $row) {
            $requestId = (int) $row->request_id;
            $rid = (int) ($row->office_received_by ?? 0);
            $isReceived = ! empty($row->office_received_at);
            $rawHandover = (property_exists($row, 'distribution_date') && ! empty($row->distribution_date))
                ? $row->distribution_date
                : ((property_exists($row, 'distributed_at') && ! empty($row->distributed_at))
                    ? $row->distributed_at
                    : ($row->doc_distribution_date_actual ?? null));
            $handoverIso = null;
            if (! empty($rawHandover)) {
                try {
                    $handoverIso = \Carbon\Carbon::parse($rawHandover)->format('Y-m-d');
                } catch (\Throwable) {
                    $handoverIso = null;
                }
            }
            $deadline = DistributionRetrievalMonitorHelper::receiptDeadlineMeta($handoverIso, $isReceived);

            $out[$requestId] = [
                'received_at' => $row->office_received_at
                    ? \Carbon\Carbon::parse($row->office_received_at)->format('M d, Y g:i A')
                    : null,
                'received_by_name' => $rid > 0 ? trim((string) ($names[$rid] ?? '')) : '',
                'distributed_date' => $handoverIso ? RegisterQueryHelper::formatSmartDate($handoverIso) : null,
                'receipt_deadline' => $deadline,
                'receipt_overdue' => ! empty($deadline['overdue']),
            ];
        }

        return $out;
    }

    /**
     * Build a concise, human-readable field diff string when an Office DRF or DCN is updated.
     *
     * @param  array<string, mixed>  $after
     */
    private static function summarizeIntakeDiff(string $type, ?object $before, array $after): string
    {
        if (! $before) {
            return '';
        }

        $labels = $type === 'dcn'
            ? [
                'document_no' => 'Document No.',
                'document_title' => 'Title',
                'originator_name' => 'Originator',
                'dcn_date' => 'DCN Date',
                'revision_no' => 'Revision No.',
                'brief_purpose' => 'Justification',
                'sections_affected' => 'Sections Affected',
                'change_details' => 'Change Details',
            ]
            : [
                'doc_title' => 'Title',
                'originator_name' => 'Originator',
                'drf_date' => 'DRF Date',
                'doc_type_kind' => 'Document Type',
                'description_reason' => 'Reason / Description',
                'prepared_by_name' => 'Prepared By',
                'reviewed_by_name' => 'Reviewed By',
                'approved_by_name' => 'Approved By',
            ];

        $items = [];
        foreach ($labels as $col => $label) {
            $old = preg_replace('/\s+/u', ' ', trim((string) ($before->{$col} ?? ''))) ?? '';
            $new = preg_replace('/\s+/u', ' ', trim((string) ($after[$col] ?? ''))) ?? '';
            if ($old === $new) {
                continue;
            }
            $oldShort = $old === '' ? '—' : mb_strimwidth($old, 0, 40, '…');
            $newShort = $new === '' ? '—' : mb_strimwidth($new, 0, 40, '…');
            $items[] = "{$label}: {$oldShort} → {$newShort}";
        }

        if ($items === []) {
            return '';
        }

        $shown = array_slice($items, 0, 4);
        $summary = implode(' | ', $shown);
        if (count($items) > 4) {
            $summary .= ' | +' . (count($items) - 4) . ' more';
        }

        return $summary;
    }

    /**
     * Human-readable document label (Doc No + Title) for Office Intake activity logs.
     */
    private static function formatIntakeLogLabel(string $type, int $id, ?object $record = null): string
    {
        try {
            $rec = $record ?? ($type === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id));
            if (! $rec) {
                return '';
            }
            if ($type === 'dcn') {
                $docNo = trim((string) ($rec->document_no ?? $rec->doc_no ?? ''));
                $title = trim((string) ($rec->document_title ?? $rec->doc_title ?? ''));
                return trim(($docNo !== '' ? $docNo . ($title !== '' ? ': ' : '') : '') . $title);
            }
            return trim((string) ($rec->doc_title ?? ''));
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Helper used for mark office document received.
     * @return array{ok: bool, already?: bool, message: string}
     */
    public static function markOfficeDocumentReceived(int $requestId): array
    {
        self::assertCanAccessIntake();
        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
            return [
                'ok' => false,
                'message' => 'Marking documents as received is only allowed during working hours (' . \App\Services\DcsWorkingHoursService::windowLabel() . ').',
            ];
        }

        $officeId = RegisterQueryHelper::currentOfficeId();
        if (! $officeId || $requestId <= 0) {
            return ['ok' => false, 'message' => 'Your office is not assigned to this document.'];
        }
        if (! self::hasColumnCached('dcs_distribution_offices', 'office_received_at')) {
            return ['ok' => false, 'message' => 'Physical receipt is not available yet.'];
        }

        $row = DB::table('dcs_document_distribution as dist')
            ->join('dcs_distribution_offices as doff', 'doff.distribution_id', '=', 'dist.id')
            ->where('dist.request_id', $requestId)
            ->where('doff.office_id', $officeId)
            ->select('doff.id', 'doff.office_received_at', 'doff.office_received_by')
            ->first();

        if (! $row) {
            return ['ok' => false, 'message' => 'This document is not listed for your office.'];
        }

        $ml = self::hasTableCached('dcs_masterlist_registration')
            ? DB::table('dcs_masterlist_registration')->where('request_id', $requestId)->first(['doc_title', 'doc_no', 'revise_no'])
            : null;
        $title = trim((string) ($ml->doc_title ?? ''));
        $docNo = trim((string) ($ml->doc_no ?? ''));
        $revNo = isset($ml->revise_no) ? (int) $ml->revise_no : null;

        if (! empty($row->office_received_at)) {
            $who = self::displayNameForUser((int) ($row->office_received_by ?? 0));

            return [
                'ok' => true,
                'already' => true,
                'message' => $who !== ''
                    ? "This document was already received by {$who}."
                    : 'This document was already received by your office.',
            ];
        }

        $userId = (int) (auth()->id() ?? 0);
        DB::table('dcs_distribution_offices')->where('id', $row->id)->update([
            'office_received_at' => now(),
            'office_received_by' => $userId > 0 ? $userId : null,
        ]);

        $receiverName = RegisterQueryHelper::currentUserDisplayName();
        $officeCode = RegisterQueryHelper::currentOfficeCode();
        $appraisalWaiting = false;
        if ($officeCode && self::hasTableCached('rdp_received_documents')) {
            // Every receiving office must appraise — create/keep a pending RDP intake row.
            $appraisalUrl = \App\Services\RdpIntakeService::ensurePendingForOfficeDocument(
                $officeCode,
                $requestId,
                $docNo,
                $title
            );
            $appraisalWaiting = is_string($appraisalUrl) && $appraisalUrl !== '';
            if ($appraisalWaiting) {
                DcsNotificationService::notifyAppraisalStillWaiting(
                    $officeCode,
                    $docNo !== '' ? $docNo : \App\Services\RdpIntakeService::documentCodeForRequest($requestId, $docNo),
                    $title !== '' ? $title : null
                );
            }

            // Do not office-broadcast "marked as received" to distribution / intake offices.
            // Creating offices must not see peer receive notices — RFIU / Document Controllers only.
        }

        DcsNotificationService::notifyAdminOfficeReceivedDocument(
            RegisterQueryHelper::currentOfficeName(),
            $receiverName,
            $title !== '' ? $title : $docNo,
            $docNo !== '' ? $docNo : null,
            $requestId,
            $revNo
        );
        \App\Services\DcsAuditService::log(
            'office.receive',
            'incoming',
            $requestId,
            null,
            [
                'doc_no' => $docNo !== '' ? $docNo : null,
                'doc_title' => $title !== '' ? $title : null,
                'rev_no' => $revNo,
                'office_code' => $officeCode,
                'appraisal_waiting' => $appraisalWaiting,
            ]
        );
        self::bumpOfficeInventoryCache();

        return [
            'ok' => true,
            'already' => false,
            'message' => ! empty($appraisalWaiting)
                ? 'Document marked as received. It stays on Incoming until Appraisal is finished.'
                : 'Document marked as received.',
        ];
    }

    /**
     * Documents for Random Check (by office + optional parent type group).
     * (used by Random Check office audits).
     * masterlist_id: int,
     * doc_no: string,
     * rev_no: int,
     * doc_title: string,
     * effectivity_date: string|null,
     * effectivity_date_raw: string|null,
     * doc_type_key: string,
     * doc_type_label: string
     * }>
     * @param  bool  $distributionOnly  When true, always scope by Document Distribution
     * @return list<array{
     */
    public static function listDocumentsForCheck(
        ?int $officeId = null,
        string $groupKey = 'all',
        bool $distributionOnly = false
    ): array {
        $officeId = $officeId ?? RegisterQueryHelper::currentOfficeId();
        if (! $officeId) {
            return [];
        }

        $groupKey = trim($groupKey);
        $cacheKey = 'check.'.($distributionOnly ? 'dist' : 'all').'.'.($groupKey === '' ? 'all' : $groupKey).'.'.(int) $officeId;

        return self::rememberOfficeInventory($cacheKey, function () use ($officeId, $groupKey, $distributionOnly) {
        if ($groupKey === '' || $groupKey === 'all') {
                // One distribution query for the whole office, then classify + keep latest.
                $scope = $distributionOnly ? 'distribution' : null;
                $query = self::officeMasterlistQuery((int) $officeId, $scope);
                $select = [
                    'ml.id',
                    'ml.doc_no',
                    'ml.revise_no',
                    'ml.doc_title',
                    'ml.effectivity_date',
                    'ml.doc_type_id',
                    'ml.request_id',
                ];
                if (RegisterQueryHelper::supportsRevisionStatus()) {
                    $select[] = 'ml.revision_status';
                }
                $records = $query
                    ->orderByRaw("CASE WHEN COALESCE(TRIM(ml.doc_no), '') = '' THEN 1 ELSE 0 END")
                    ->orderBy('ml.doc_no')
                    ->orderByDesc('ml.revise_no')
                    ->orderBy('ml.id')
                    ->get($select);
                $records = self::keepLatestDistributedDocuments($records);
                $parentMap = RegisterQueryHelper::parentTypeIdMap();
                $idToKey = [];
                foreach ($parentMap as $key => $pid) {
                    $idToKey[(int) $pid] = $key;
                }
                $requestIds = $records->pluck('request_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
                $requestParents = [];
                if ($requestIds !== [] && self::hasTableCached('dcs_document_requests')) {
                    $reqRows = DB::table('dcs_document_requests as dr')
                        ->leftJoin('dcs_doc_types as st', 'st.id', '=', 'dr.sub_type_id')
                        ->whereIn('dr.id', $requestIds)
                        ->get(['dr.id', 'dr.doc_type_id', 'st.parent_id as sub_parent_id']);
                    foreach ($reqRows as $rr) {
                        $parentId = (int) ($rr->sub_parent_id ?: $rr->doc_type_id ?: 0);
                        $requestParents[(int) $rr->id] = $idToKey[$parentId] ?? ($idToKey[(int) ($rr->doc_type_id ?? 0)] ?? 'internal_docs');
                    }
                }
                $rows = [];
                foreach ($records as $ml) {
                    $raw = $ml->effectivity_date ?? null;
                    $typeId = (int) ($ml->doc_type_id ?? 0);
                    $key = $idToKey[$typeId]
                        ?? $requestParents[(int) ($ml->request_id ?? 0)]
                        ?? 'internal_docs';
                    $rows[] = [
                        'masterlist_id' => (int) $ml->id,
                        'doc_no' => (string) ($ml->doc_no ?? ''),
                        'rev_no' => (int) ($ml->revise_no ?? 0),
                        'doc_title' => (string) ($ml->doc_title ?? ''),
                        'effectivity_date' => $raw
                            ? RegisterQueryHelper::formatSmartDate($raw)
                            : null,
                        'effectivity_date_raw' => $raw
                            ? \Carbon\Carbon::parse($raw)->format('Y-m-d')
                            : null,
                        'doc_type_key' => $key,
                        'doc_type_label' => self::documentGroupLabel($key),
                    ];
            }

            return $rows;
        }

        if (! isset(self::documentGroupDefs()[$groupKey])) {
            return [];
        }

        return self::listDocumentsForCheckGroup((int) $officeId, $groupKey, $distributionOnly);
        });
    }

    /**
     * Type counts for an office (distribution recipients when $distributionOnly).
     * @return list<array{key: string, label: string, count: int}>
     */
    public static function officeDocumentGroupsForCheck(?int $officeId = null, bool $distributionOnly = true): array
    {
        $officeId = $officeId ?? RegisterQueryHelper::currentOfficeId();
        $groups = [];
        foreach (self::documentGroupDefs() as $key => $label) {
            $count = $officeId
                ? count(self::listDocumentsForCheckGroup((int) $officeId, $key, $distributionOnly))
                : 0;
            $groups[] = [
                'key' => $key,
                'label' => $label,
                'count' => $count,
            ];
        }

        return $groups;
    }

    /**
     * Lists or paginates data for list documents for check group.
     * @return list<array{
     */
    protected static function listDocumentsForCheckGroup(
        int $officeId,
        string $groupKey,
        bool $distributionOnly = false
    ): array {
        $label = self::documentGroupLabel($groupKey);
        $scope = $distributionOnly ? 'distribution' : self::documentGroupScope($groupKey);
        $query = self::applyMasterlistGroupFilter(
            self::officeMasterlistQuery($officeId, $scope),
            $groupKey
        );

        $select = [
                'ml.id',
                'ml.doc_no',
                'ml.revise_no',
                'ml.doc_title',
                'ml.effectivity_date',
        ];
        if (RegisterQueryHelper::supportsRevisionStatus()) {
            $select[] = 'ml.revision_status';
        }

        $records = $query
            ->orderByRaw("CASE WHEN COALESCE(TRIM(ml.doc_no), '') = '' THEN 1 ELSE 0 END")
            ->orderBy('ml.doc_no')
            ->orderByDesc('ml.revise_no')
            ->orderBy('ml.id')
            ->get($select);

        // Same latest-copy rule as office Masterlist — one current doc per number/title.
        $records = self::keepLatestDistributedDocuments($records);

        $rows = [];
        foreach ($records as $ml) {
            $raw = $ml->effectivity_date ?? null;
            $rows[] = [
                'masterlist_id' => (int) $ml->id,
                'doc_no' => (string) ($ml->doc_no ?? ''),
                'rev_no' => (int) ($ml->revise_no ?? 0),
                'doc_title' => (string) ($ml->doc_title ?? ''),
                'effectivity_date' => $raw
                    ? RegisterQueryHelper::formatSmartDate($raw)
                    : null,
                'effectivity_date_raw' => $raw
                    ? \Carbon\Carbon::parse($raw)->format('Y-m-d')
                    : null,
                'doc_type_key' => $groupKey,
                'doc_type_label' => $label,
            ];
        }

        return $rows;
    }

    /**
     * Lists or paginates data for list distributed documents for check.
     */
    public static function listDistributedDocumentsForCheck(?int $officeId = null): array
    {
        return self::listDocumentsForCheck($officeId, 'all', true);
    }

    // =========================================================================
    // Post-Registration / Controlled Date-Only Edit Request (ISO Audit Workflow)
    // =========================================================================

    private static array $dateEditColsEnsured = [];

    /**
     * Ensures date-only post-registration edit columns exist on the intake table.
     */
    public static function ensureDateEditColumns(string $table): void
    {
        if (! empty(self::$dateEditColsEnsured[$table]) || ! self::hasTableCached($table)) {
            return;
        }
        self::$dateEditColsEnsured[$table] = true;

        $needed = [
            'date_edit_status',
            'date_edit_requested_at',
            'date_edit_requested_by',
            'date_edit_requested_date',
            'date_edit_reason',
            'date_edit_reviewed_at',
            'date_edit_reviewed_by',
            'date_edit_review_note',
        ];
        $missing = [];
        foreach ($needed as $col) {
            if (! Schema::hasColumn($table, $col)) {
                $missing[] = $col;
            }
        }
        if ($missing === []) {
            return;
        }

        try {
            Schema::table($table, function (\Illuminate\Database\Schema\Blueprint $t) use ($missing): void {
                if (in_array('date_edit_status', $missing, true)) {
                    $t->string('date_edit_status', 20)->nullable();
                }
                if (in_array('date_edit_requested_at', $missing, true)) {
                    $t->timestamp('date_edit_requested_at')->nullable();
                }
                if (in_array('date_edit_requested_by', $missing, true)) {
                    $t->unsignedBigInteger('date_edit_requested_by')->nullable();
                }
                if (in_array('date_edit_requested_date', $missing, true)) {
                    $t->date('date_edit_requested_date')->nullable();
                }
                if (in_array('date_edit_reason', $missing, true)) {
                    $t->text('date_edit_reason')->nullable();
                }
                if (in_array('date_edit_reviewed_at', $missing, true)) {
                    $t->timestamp('date_edit_reviewed_at')->nullable();
                }
                if (in_array('date_edit_reviewed_by', $missing, true)) {
                    $t->unsignedBigInteger('date_edit_reviewed_by')->nullable();
                }
                if (in_array('date_edit_review_note', $missing, true)) {
                    $t->text('date_edit_review_note')->nullable();
                }
            });
            self::$columnExistsMemo = [];
        } catch (\Throwable) {
            // Safe fallback if DB user lacks DDL privileges.
        }
    }

    /**
     * Returns UI state for post-registration date-only edit requests on a DRF or DCN.
     *
     * @return array<string, mixed>
     */
    public static function dateEditState(string $type, object $record): array
    {
        $type = strtolower($type);
        $table = $type === 'dcn' ? self::DCN_TABLE : self::DRF_TABLE;
        self::ensureDateEditColumns($table);

        $id = (int) ($record->id ?? 0);
        $isRegistered = $id > 0 && self::isIntakeRegistered($type, $id);
        $isControlledOrPrinted = $isRegistered || ! empty($record->rfio_print_notified_at);
        $isReviewer = RegisterQueryHelper::canBrowseAllOfficeIntake();
        $status = strtolower(trim((string) ($record->date_edit_status ?? '')));
        if (! in_array($status, ['pending', 'approved', 'rejected'], true)) {
            $status = '';
        }

        $lookupUser = static function (?int $uid): string {
            if (! $uid || $uid < 1) {
                return '';
            }
            $detailsTable = self::hasTableCached('sys_account_details') ? 'sys_account_details' : 'account_details';
            if (self::hasTableCached($detailsTable)) {
                $row = DB::table($detailsTable)->where('account_id', $uid)->first(['first_name', 'last_name']);
                if ($row) {
                    $name = trim(trim((string) ($row->first_name ?? '')) . ' ' . trim((string) ($row->last_name ?? '')));
                    if ($name !== '') {
                        return $name;
                    }
                }
            }

            return '';
        };

        $currentDateRaw = $type === 'dcn'
            ? (string) ($record->dcn_date ?? '')
            : (string) ($record->drf_date ?? '');
        $currentDateYmd = '';
        if (trim($currentDateRaw) !== '') {
            try {
                $currentDateYmd = \Carbon\Carbon::parse($currentDateRaw)->format('Y-m-d');
            } catch (\Throwable) {
                $currentDateYmd = '';
            }
        }

        $requestedDateYmd = '';
        if (! empty($record->date_edit_requested_date)) {
            try {
                $requestedDateYmd = \Carbon\Carbon::parse($record->date_edit_requested_date)->format('Y-m-d');
            } catch (\Throwable) {
                $requestedDateYmd = '';
            }
        }

        $dateEditFeatureEnabled = \App\Services\DcsGovernanceService::isDateEditRequestEnabled();

        return [
            'status' => $status,
            'isControlled' => $isControlledOrPrinted,
            'featureEnabled' => $dateEditFeatureEnabled,
            'currentDateYmd' => $currentDateYmd,
            'canRequest' => $dateEditFeatureEnabled && ! $isReviewer && $isControlledOrPrinted && ! in_array($status, ['pending', 'approved'], true),
            'canReview' => self::canReviewDateEdit($record),
            'canApply' => $status === 'approved',
            'reason' => trim((string) ($record->date_edit_reason ?? '')),
            'requestedDateYmd' => $requestedDateYmd,
            'requestedDateLabel' => $requestedDateYmd !== '' ? RegisterQueryHelper::formatSmartDate($requestedDateYmd) : '',
            'requestedAt' => ! empty($record->date_edit_requested_at)
                ? \Carbon\Carbon::parse($record->date_edit_requested_at)->timezone('Asia/Manila')->format('M d, Y g:i A')
                : '',
            'requestedByName' => $lookupUser(! empty($record->date_edit_requested_by) ? (int) $record->date_edit_requested_by : null),
            'reviewNote' => trim((string) ($record->date_edit_review_note ?? '')),
            'reviewedAt' => ! empty($record->date_edit_reviewed_at)
                ? \Carbon\Carbon::parse($record->date_edit_reviewed_at)->timezone('Asia/Manila')->format('M d, Y g:i A')
                : '',
            'reviewedByName' => $lookupUser(! empty($record->date_edit_reviewed_by) ? (int) $record->date_edit_reviewed_by : null),
        ];
    }

    /**
     * Office Intake requests Admin/RFIU approval to edit ONLY the DRF/DCN date on a controlled/registered form.
     */
    public static function requestDateEdit(\Illuminate\Http\Request $request, string $type, int $id)
    {
        self::assertCanAccessIntake();
        abort_unless(
            \App\Services\DcsGovernanceService::isDateEditRequestEnabled(),
            403,
            'Date edit requests are currently disabled by the Administrator.'
        );
        $type = strtolower($type);
        abort_unless(in_array($type, ['drf', 'dcn'], true), 404);
        $table = $type === 'dcn' ? self::DCN_TABLE : self::DRF_TABLE;
        self::ensureDateEditColumns($table);

        $record = $type === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);
        abort_unless($record, 404);
        if ($type === 'dcn') {
            self::assertOwnsDcn($record);
        } else {
            self::assertOwnsDrf($record);
        }

        $isControlled = self::isIntakeRegistered($type, $id) || ! empty($record->rfio_print_notified_at);
        abort_unless($isControlled, 422, 'Date edit requests are only for forms already approved for print or registered.');

        $validated = $request->validate([
            'reason' => 'required|string|min:5|max:1000',
            'requestedDate' => 'nullable|date',
        ], [
            'reason.required' => 'Please enter the reason / audit finding for changing the date.',
            'reason.min' => 'Please enter at least 5 characters explaining why the date needs to be changed.',
        ]);

        $reason = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $validated['reason'])) ?? '');
        $requestedDate = ! empty($validated['requestedDate'])
            ? \Carbon\Carbon::parse($validated['requestedDate'])->format('Y-m-d')
            : null;
        $now = now();
        $userId = (int) auth()->id();

        DB::table($table)->where('id', $id)->update([
            'date_edit_status' => 'pending',
            'date_edit_requested_at' => $now,
            'date_edit_requested_by' => $userId > 0 ? $userId : null,
            'date_edit_requested_date' => $requestedDate,
            'date_edit_reason' => mb_substr($reason, 0, 1000),
            'date_edit_reviewed_at' => null,
            'date_edit_reviewed_by' => null,
            'date_edit_review_note' => null,
            'updated_at' => $now,
        ]);

        $formLabel = $type === 'dcn' ? 'DCN' : 'DRF';
        $title = trim((string) ($type === 'dcn' ? ($record->document_title ?? '') : ($record->doc_title ?? '')));
        $office = self::currentUserOfficeForDcn();
        $officeLabel = trim((string) ($office['office_name'] ?? '')) ?: 'An office';
        $dateHint = $requestedDate ? (' (proposed date: ' . RegisterQueryHelper::formatSmartDate($requestedDate) . ')') : '';
        $adminMsg = "{$officeLabel} requested Admin approval to edit the {$formLabel} date on \"{$title}\"{$dateHint}. Reason: {$reason}";
        $url = '/dcs/register/requests/' . $type . '/' . $id;
        DcsNotificationService::createNotification(RegisterQueryHelper::rfioNotificationOfficeCode(), $adminMsg, $url);

        \App\Services\DcsAuditService::log(
            'office.date_edit_request',
            $table,
            $id,
            $url,
            ['date_edit_status' => 'pending', 'requested_date' => $requestedDate, 'reason' => $reason],
            "Requested {$formLabel} date edit approval for \"{$title}\": {$reason}"
        );

        return redirect()->to(route('dcs.office.' . $type . '.show', $id, false))
            ->with('status', 'Date edit request submitted to DCS Admin / RFIU for approval.');
    }

    /**
     * Whether the current user may approve/reject the date edit request on $record:
     * DCS admins only, never the requester, and only while the request is pending.
     */
    public static function canReviewDateEdit(object $record): bool
    {
        $perms = auth()->user()?->permissions;
        $isDcsAdmin = ! empty($perms?->is_sadm)
            || (RegisterQueryHelper::canBrowseAllOfficeIntake() && RegisterQueryHelper::hasDcsAdminAccess());
        if (! $isDcsAdmin) {
            return false;
        }
        $requestedBy = (int) ($record->date_edit_requested_by ?? 0);
        if ($requestedBy > 0 && $requestedBy === (int) auth()->id()) {
            return false;
        }

        return strtolower(trim((string) ($record->date_edit_status ?? ''))) === 'pending';
    }

    private static function assertCanReviewDateEdit(object $record): void
    {
        $perms = auth()->user()?->permissions;
        abort_unless(
            ! empty($perms?->is_sadm)
                || (RegisterQueryHelper::canBrowseAllOfficeIntake() && RegisterQueryHelper::hasDcsAdminAccess()),
            403,
            'Only DCS Admins can review date edit requests.'
        );
        $requestedBy = (int) ($record->date_edit_requested_by ?? 0);
        abort_if(
            $requestedBy > 0 && $requestedBy === (int) auth()->id(),
            403,
            'You cannot approve or reject your own date edit request.'
        );
        abort_unless(
            strtolower(trim((string) ($record->date_edit_status ?? ''))) === 'pending',
            422,
            'This date edit request is no longer pending.'
        );
    }

    /**
     * DCS Admin / RFIU approves a post-registration date-only edit request.
     */
    public static function approveDateEdit(\Illuminate\Http\Request $request, string $type, int $id)
    {
        $type = strtolower($type);
        abort_unless(in_array($type, ['drf', 'dcn'], true), 404);
        $table = $type === 'dcn' ? self::DCN_TABLE : self::DRF_TABLE;
        self::ensureDateEditColumns($table);

        $record = $type === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);
        abort_unless($record, 404);
        self::assertCanReviewDateEdit($record);

        $note = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $request->input('note', ''))) ?? '');
        $now = now();
        $userId = (int) auth()->id();

        DB::table($table)->where('id', $id)->update([
            'date_edit_status' => 'approved',
            'date_edit_reviewed_at' => $now,
            'date_edit_reviewed_by' => $userId > 0 ? $userId : null,
            'date_edit_review_note' => $note !== '' ? mb_substr($note, 0, 1000) : null,
            'updated_at' => $now,
        ]);

        $formLabel = $type === 'dcn' ? 'DCN' : 'DRF';
        $title = trim((string) ($type === 'dcn' ? ($record->document_title ?? '') : ($record->doc_title ?? '')));
        $url = '/dcs/office/' . $type . '/' . $id;
        $msg = "DCS Admin approved your {$formLabel} date edit request for \"{$title}\". Open the form to update the date and reprint.";
        foreach (self::intakeOfficeCodes($type, $id, $record) as $officeCode) {
            DcsNotificationService::createNotification($officeCode, $msg, $url);
        }

        \App\Services\DcsAuditService::log(
            'office.date_edit_approve',
            $table,
            $id,
            $url,
            ['old_status' => 'pending', 'date_edit_status' => 'approved', 'note' => $note],
            "Approved {$formLabel} date edit request for \"{$title}\""
        );
        RegisterPersistHelper::logAdminChange("Approved {$formLabel} date edit request for \"{$title}\"");

        return redirect()->to(route('dcs.requests.index', absolute: false))
            ->with('status', "Approved date edit for this {$formLabel}. The office has been notified to update the date.");
    }

    /**
     * DCS Admin / RFIU rejects a post-registration date-only edit request.
     */
    public static function rejectDateEdit(\Illuminate\Http\Request $request, string $type, int $id)
    {
        $type = strtolower($type);
        abort_unless(in_array($type, ['drf', 'dcn'], true), 404);
        $table = $type === 'dcn' ? self::DCN_TABLE : self::DRF_TABLE;
        self::ensureDateEditColumns($table);

        $record = $type === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);
        abort_unless($record, 404);
        self::assertCanReviewDateEdit($record);

        $validated = $request->validate([
            'note' => 'required|string|min:5|max:1000',
        ], [
            'note.required' => 'Please provide a reason for rejecting this date edit request.',
            'note.min' => 'Please enter at least 5 characters explaining the rejection.',
        ]);
        $note = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $validated['note'])) ?? '');
        $now = now();
        $userId = (int) auth()->id();

        DB::table($table)->where('id', $id)->update([
            'date_edit_status' => 'rejected',
            'date_edit_reviewed_at' => $now,
            'date_edit_reviewed_by' => $userId > 0 ? $userId : null,
            'date_edit_review_note' => mb_substr($note, 0, 1000),
            'updated_at' => $now,
        ]);

        $formLabel = $type === 'dcn' ? 'DCN' : 'DRF';
        $title = trim((string) ($type === 'dcn' ? ($record->document_title ?? '') : ($record->doc_title ?? '')));
        $url = '/dcs/office/' . $type . '/' . $id;
        $msg = "DCS Admin declined your {$formLabel} date edit request for \"{$title}\": {$note}";
        foreach (self::intakeOfficeCodes($type, $id, $record) as $officeCode) {
            DcsNotificationService::createNotification($officeCode, $msg, $url);
        }

        \App\Services\DcsAuditService::log(
            'office.date_edit_reject',
            $table,
            $id,
            $url,
            ['old_status' => 'pending', 'date_edit_status' => 'rejected', 'note' => $note],
            "Rejected {$formLabel} date edit request for \"{$title}\": {$note}"
        );
        RegisterPersistHelper::logAdminChange("Rejected {$formLabel} date edit request for \"{$title}\": {$note}");

        return redirect()->to(route('dcs.requests.index', absolute: false))
            ->with('status', "Rejected date edit request for this {$formLabel}.");
    }

    /**
     * Applies an Admin-approved date-only edit on a DRF or DCN, auto-syncs the linked
     * registered DRF/DCN date, logs full audit trail, and re-locks the form.
     */
    public static function applyApprovedDateEdit(\Illuminate\Http\Request $request, string $type, int $id)
    {
        self::assertCanAccessIntake();
        $type = strtolower($type);
        abort_unless(in_array($type, ['drf', 'dcn'], true), 404);
        $table = $type === 'dcn' ? self::DCN_TABLE : self::DRF_TABLE;
        self::ensureDateEditColumns($table);

        $record = $type === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);
        abort_unless($record, 404);
        if ($type === 'dcn') {
            self::assertOwnsDcn($record);
        } else {
            self::assertOwnsDrf($record);
        }

        abort_unless(
            strtolower(trim((string) ($record->date_edit_status ?? ''))) === 'approved',
            403,
            'Date editing requires DCS Admin approval first.'
        );

        $validated = $request->validate([
            'newDate' => 'required|date',
        ], [
            'newDate.required' => 'Please select the corrected date.',
        ]);

        $newDate = \Carbon\Carbon::parse($validated['newDate'])->format('Y-m-d');
        $dateCol = $type === 'dcn' ? 'dcn_date' : 'drf_date';
        $oldDateRaw = $record->{$dateCol} ?? null;
        $oldDate = $oldDateRaw ? \Carbon\Carbon::parse($oldDateRaw)->format('Y-m-d') : '';
        $reason = trim((string) ($record->date_edit_reason ?? ''));
        $now = now();

        DB::table($table)->where('id', $id)->update([
            $dateCol => $newDate,
            'date_edit_status' => null,
            'updated_at' => $now,
        ]);

        // Auto-sync the corrected DRF/DCN date to the linked registered document record(s).
        $regRequestId = (int) ($record->registered_request_id ?? 0);
        if ($regRequestId > 0) {
            if ($type === 'drf') {
                if (self::hasTableCached('dcs_document_request_form') && self::hasColumnCached('dcs_document_request_form', 'drf_date')) {
                    $drfPayload = ['drf_date' => $newDate];
                    if (self::hasColumnCached('dcs_document_request_form', 'updated_at')) {
                        $drfPayload['updated_at'] = $now;
                    }
                    DB::table('dcs_document_request_form')
                        ->where('request_id', $regRequestId)
                        ->update($drfPayload);
                }
                if (
                    self::hasTableCached('dcs_syllabi_drf')
                    && self::hasColumnCached('dcs_syllabi_drf', 'drf_date')
                    && self::hasTableCached('dcs_syllabi')
                ) {
                    $courseIds = self::drfBatchCourseIds($id, $record);
                    $sylQ = DB::table('dcs_syllabi_drf as sd')
                        ->join('dcs_syllabi as s', 's.id', '=', 'sd.syllabi_id')
                        ->where('s.request_id', $regRequestId);
                    if ($courseIds !== [] && self::hasColumnCached('dcs_syllabi', 'course_id')) {
                        $sylQ->whereIn('s.course_id', $courseIds);
                    }
                    $sdIds = $sylQ->pluck('sd.id')->all();
                    if ($sdIds !== []) {
                        $sdPayload = ['drf_date' => $newDate];
                        if (self::hasColumnCached('dcs_syllabi_drf', 'updated_at')) {
                            $sdPayload['updated_at'] = $now;
                        }
                        DB::table('dcs_syllabi_drf')->whereIn('id', $sdIds)->update($sdPayload);
                    }
                }
            } else {
                if (self::hasTableCached('dcs_document_change_notice') && self::hasColumnCached('dcs_document_change_notice', 'dcn_date')) {
                    $dcnPayload = ['dcn_date' => $newDate];
                    if (self::hasColumnCached('dcs_document_change_notice', 'updated_at')) {
                        $dcnPayload['updated_at'] = $now;
                    }
                    DB::table('dcs_document_change_notice')
                        ->where('request_id', $regRequestId)
                        ->update($dcnPayload);
                }
            }
        }

        self::bumpOfficeInventoryCache();

        $formLabel = $type === 'dcn' ? 'DCN' : 'DRF';
        $title = trim((string) ($type === 'dcn' ? ($record->document_title ?? '') : ($record->doc_title ?? '')));
        $oldFmt = $oldDate !== '' ? RegisterQueryHelper::formatSmartDate($oldDate) : '—';
        $newFmt = RegisterQueryHelper::formatSmartDate($newDate);
        $diffText = "{$formLabel} Date: {$oldFmt} → {$newFmt}";

        $url = '/dcs/office/' . $type . '/' . $id;
        \App\Services\DcsAuditService::log(
            'office.date_edit_applied',
            $table,
            $id,
            $url,
            ['old_' . $dateCol => $oldDate, $dateCol => $newDate, 'registered_request_id' => $regRequestId ?: null, 'reason' => $reason],
            "Updated {$formLabel} date on \"{$title}\" ({$diffText})" . ($reason !== '' ? " · Reason: {$reason}" : '')
        );
        RegisterPersistHelper::logAdminChange(
            "Updated {$formLabel} date on \"{$title}\" ({$diffText})" . ($reason !== '' ? " · Reason: {$reason}" : '')
        );

        DcsNotificationService::createNotification(
            RegisterQueryHelper::rfioNotificationOfficeCode(),
            "Approved {$formLabel} date correction applied on \"{$title}\" ({$diffText}).",
            $url
        );

        return redirect()->to(route('dcs.office.' . $type . '.show', $id, false))
            ->with('status', "{$formLabel} date updated ({$oldFmt} → {$newFmt}) and synced. You can now reprint the form.");
    }

    // =========================================================================
    // Syllabi / TOS: One-Click "Duplicate for Next S/Y" Helper
    // =========================================================================

    /**
     * Finds the next school year option in dcs_school_years after the given school_year_id.
     *
     * @return array{id: int, label: string}|null
     */
    public static function nextSchoolYearOption(?int $currentSyId): ?array
    {
        if (! $currentSyId || $currentSyId < 1 || ! self::hasTableCached('dcs_school_years')) {
            return null;
        }
        $q = DB::table('dcs_school_years');
        if (class_exists(SettingsRecycleHelper::class)) {
            SettingsRecycleHelper::applyNotDeleted($q, 'dcs_school_years');
        }
        $rows = $q->get(['id', 'school_year'])->all();
        if ($rows === []) {
            return null;
        }
        $extractYear = static function (string $label): int {
            if (preg_match('/(\d{4})/', $label, $m)) {
                return (int) $m[1];
            }

            return 0;
        };
        usort($rows, static function ($a, $b) use ($extractYear): int {
            $ya = $extractYear((string) ($a->school_year ?? ''));
            $yb = $extractYear((string) ($b->school_year ?? ''));
            if ($ya !== $yb) {
                return $ya <=> $yb;
            }

            return strcmp((string) ($a->school_year ?? ''), (string) ($b->school_year ?? ''));
        });

        foreach ($rows as $idx => $r) {
            if ((int) $r->id === $currentSyId && isset($rows[$idx + 1])) {
                return [
                    'id' => (int) $rows[$idx + 1]->id,
                    'label' => trim((string) ($rows[$idx + 1]->school_year ?? '')),
                ];
            }
        }

        return null;
    }

    /**
     * Builds a drf-create prefill payload from a previous Syllabi/TOS DRF, advancing School Year
     * to the next school year and carrying over courses, originators, description, distribution,
     * and signatories so the office does not have to retype everything.
     *
     * @return array<string, mixed>
     */
    public static function drfPrefillFromDuplicate(int $sourceDrfId): array
    {
        $drf = self::findOfficeDrf($sourceDrfId);
        if (! $drf) {
            return [];
        }
        self::assertOwnsDrf($drf);
        if (! self::isDrfRowSyllabiLike($drf)) {
            return [];
        }

        $ctx = self::officeDrfSyllabiContextFromRow($drf);
        $prevSyId = ! empty($ctx['school_year_id']) ? (int) $ctx['school_year_id'] : 0;
        $prevSyLabel = ($prevSyId > 0 && self::hasTableCached('dcs_school_years'))
            ? trim((string) (DB::table('dcs_school_years')->where('id', $prevSyId)->value('school_year') ?? ''))
            : '';
        $nextSy = self::nextSchoolYearOption($prevSyId > 0 ? $prevSyId : null);
        $targetSyId = $nextSy ? (int) $nextSy['id'] : $prevSyId;
        $targetSyLabel = $nextSy ? (string) $nextSy['label'] : $prevSyLabel;

        $batchItems = self::drfBatchItems($sourceDrfId, $drf);
        $sourceCourseIds = self::drfBatchCourseIds($sourceDrfId, $drf);
        if ($sourceCourseIds === [] && ! empty($ctx['course_id'])) {
            $sourceCourseIds = [(int) $ctx['course_id']];
        }

        // Map old course IDs (from previous S/Y) to the corresponding course IDs in the next S/Y
        // by matching (program_id, semester_id, course_code / course_name).
        $mappedCourseIds = [];
        $mappedBatchItems = [];
        $mappedProgramIds = [];
        $hasCoursesTable = self::hasTableCached('dcs_program_courses');
        $hasCourseSyCol = $hasCoursesTable && self::hasColumnCached('dcs_program_courses', 'school_year_id');

        if ($hasCoursesTable && $sourceCourseIds !== []) {
            $oldCourseCols = ['id', 'program_id', 'semester_id', 'course_code', 'course_name'];
            if ($hasCourseSyCol) {
                $oldCourseCols[] = 'school_year_id';
            }
            if (self::hasColumnCached('dcs_program_courses', 'curriculum_id')) {
                $oldCourseCols[] = 'curriculum_id';
            }
            $oldCourses = DB::table('dcs_program_courses')
                ->whereIn('id', $sourceCourseIds)
                ->get($oldCourseCols)
                ->keyBy('id');

            $originatorByOldCourse = [];
            foreach ($batchItems as $bItem) {
                $cid = (int) ($bItem['course_id'] ?? 0);
                if ($cid > 0) {
                    $originatorByOldCourse[$cid] = trim((string) ($bItem['originatorName'] ?? ''));
                }
            }
            $fallbackOrig = trim((string) ($drf->originator_name ?? ''));

            foreach ($sourceCourseIds as $oldCid) {
                $oldC = $oldCourses->get($oldCid);
                if (! $oldC) {
                    continue;
                }
                $pid = (int) ($oldC->program_id ?? 0);
                $semId = (int) ($oldC->semester_id ?? ($ctx['semester_id'] ?? 0));
                if ($pid > 0) {
                    $mappedProgramIds[$pid] = $pid;
                }

                $newCid = $oldCid;
                $oldCourseSy = $hasCourseSyCol ? (int) ($oldC->school_year_id ?? 0) : 0;
                $oldCourseCurr = isset($oldC->curriculum_id) ? (int) $oldC->curriculum_id : 0;
                // Curriculum-based / shared courses (curriculum_id set or school_year_id null/0) are reused directly across school years.
                // Only remap legacy S/Y-bound courses when the source course itself is tied to an older school_year_id.
                if ($hasCourseSyCol && $oldCourseCurr < 1 && $oldCourseSy > 0 && $targetSyId > 0 && $targetSyId !== $oldCourseSy) {
                    $matchQ = DB::table('dcs_program_courses')
                        ->where('program_id', $pid)
                        ->where('school_year_id', $targetSyId);
                    if ($semId > 0) {
                        $matchQ->where('semester_id', $semId);
                    }
                    if (class_exists(SettingsRecycleHelper::class)) {
                        SettingsRecycleHelper::applyNotDeleted($matchQ, 'dcs_program_courses');
                    }
                    $code = trim((string) ($oldC->course_code ?? ''));
                    $name = trim((string) ($oldC->course_name ?? ''));
                    $hit = null;
                    if ($code !== '') {
                        $hit = (clone $matchQ)->whereRaw('LOWER(TRIM(course_code)) = ?', [mb_strtolower($code)])->value('id');
                    }
                    if (! $hit && $name !== '') {
                        $hit = (clone $matchQ)->whereRaw('LOWER(TRIM(course_name)) = ?', [mb_strtolower($name)])->value('id');
                    }
                    if ($hit) {
                        $newCid = (int) $hit;
                    }
                }

                $mappedCourseIds[] = $newCid;
                $mappedBatchItems[] = [
                    'course_id' => $newCid,
                    'drfTitle' => '', // Auto-rebuilt with new School Year by JS
                    'originatorName' => '',
                    'suggestedOriginator' => $originatorByOldCourse[$oldCid] ?? $fallbackOrig,
                    'descriptionReason' => trim((string) ($drf->description_reason ?? '')),
                ];
            }
        }

        if ($mappedProgramIds === [] && ! empty($ctx['program_id'])) {
            $mappedProgramIds[(int) $ctx['program_id']] = (int) $ctx['program_id'];
        }

        $isBatch = count($mappedBatchItems) > 1 || count($batchItems) > 1;
        $distributeIds = self::distributeOfficeIds((int) $drf->id);

        // If the source DRF was already registered (or matches an existing Syllabi pack), resolve its controlled document.
        $recurDoc = null;
        $regReqId = (int) ($drf->registered_request_id ?? 0);
        if ($regReqId < 1) {
            $regReqId = (int) (self::existingSyllabiRequestIdForDrf($drf) ?? 0);
        }
        if ($regReqId > 0 && self::hasTableCached('dcs_masterlist_registration')) {
            $originDisplay = RegisterQueryHelper::masterlistOriginatorNameSql('ml');
            $mlRow = DB::table('dcs_masterlist_registration as ml')
                ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                ->leftJoin('dcs_doc_types as dt', 'dt.id', '=', 'dr.doc_type_id')
                ->leftJoin('dcs_doc_types as st', 'st.id', '=', 'dr.sub_type_id')
                ->where('ml.request_id', $regReqId)
                ->orderByDesc('ml.revise_no')
                ->orderByDesc('ml.id')
                ->first([
                    'ml.id as ml_id',
                    'ml.request_id',
                    'ml.doc_no',
                    'ml.doc_title',
                    'ml.revise_no',
                    'dr.doc_type_id',
                    'dr.sub_type_id',
                    'dt.doc_type_name',
                    'st.doc_type_name as sub_type_name',
                    DB::raw($originDisplay . ' as originator_label'),
                ]);
            if ($mlRow) {
                $recurDoc = [
                    'masterlistId' => (int) ($mlRow->ml_id ?? 0),
                    'requestId' => (int) ($mlRow->request_id ?? 0),
                    'docNo' => trim((string) ($mlRow->doc_no ?? '')),
                    'title' => trim((string) ($mlRow->doc_title ?? '')),
                    'originator' => trim((string) ($mlRow->originator_label ?? '')),
                    'reviseNo' => (int) ($mlRow->revise_no ?? 0),
                    'docType' => trim((string) ($mlRow->sub_type_name ?: $mlRow->doc_type_name ?: '')),
                ];
            }
        }

        return [
            'from_duplicate_id' => $sourceDrfId,
            'duplicate_next_sy_label' => $targetSyLabel,
            'docTypeKind' => (string) ($drf->doc_type_kind ?? 'internal'),
            'docTypeId' => (int) ($drf->doc_type_id ?? 0),
            'subTypeId' => (int) ($drf->sub_type_id ?? 0),
            'drfTitle' => '', // Auto-rebuilt with new S/Y
            'originatorName' => trim((string) ($drf->originator_name ?? '')),
            'descriptionReason' => trim((string) ($drf->description_reason ?? '')),
            'drfDate' => now()->toDateString(),
            'distributeOfficeIds' => $distributeIds,
            'preparedByName' => trim((string) ($drf->prepared_by_name ?? '')),
            'preparedByDesignation' => trim((string) ($drf->prepared_by_designation ?? '')),
            'reviewedByName' => trim((string) ($drf->reviewed_by_name ?? '')),
            'reviewedByDesignation' => trim((string) ($drf->reviewed_by_designation ?? '')),
            'approvedByName' => trim((string) ($drf->approved_by_name ?? '')),
            'approvedByDesignation' => trim((string) ($drf->approved_by_designation ?? '')),
            'syllabi_mode' => $isBatch ? 'batch' : 'single',
            'syllabi_course_type' => (string) ($ctx['course_type'] ?? ''),
            'syllabi_college_id' => (int) ($ctx['college_id'] ?? 0),
            'syllabi_program_id' => (int) (array_values($mappedProgramIds)[0] ?? ($ctx['program_id'] ?? 0)),
            'syllabi_program_ids' => array_values($mappedProgramIds),
            'syllabi_semester_id' => (int) ($ctx['semester_id'] ?? 0),
            'syllabi_school_year_id' => $targetSyId,
            'syllabi_course_id' => (int) ($mappedCourseIds[0] ?? 0),
            'syllabi_course_ids' => $mappedCourseIds,
            'syllabi_batch_items' => $mappedBatchItems,
            'duplicate_syllabi_lock' => [
                'course_type' => (string) ($ctx['course_type'] ?? ''),
                'college_id' => (int) ($ctx['college_id'] ?? 0),
                'program_ids' => array_values($mappedProgramIds),
                'semester_id' => (int) ($ctx['semester_id'] ?? 0),
                'school_year' => $prevSyLabel,
                'next_school_year_id' => $targetSyId,
                'next_school_year' => $targetSyLabel,
            ],
            'recurDoc' => $recurDoc,
        ];
    }

    /**
     * Returns recent unique Prepared By (name + designation) pairs and designations
     * previously submitted by the given (or current) office on DRF intake forms.
     *
     * @return array{entries: list<array{name: string, designation: string}>, designations: list<string>}
     */
    public static function preparedBySuggestionsForOffice(?int $officeId = null): array
    {
        $empty = ['entries' => [], 'designations' => []];
        if (! self::hasTableCached(self::DRF_TABLE) || ! self::hasColumnCached(self::DRF_TABLE, 'prepared_by_name')) {
            return $empty;
        }

        $resolvedOfficeId = ($officeId !== null && $officeId > 0)
            ? $officeId
            : (int) (RegisterQueryHelper::currentOfficeId() ?? 0);
        $userId = (int) auth()->id();

        if ($resolvedOfficeId < 1 && $userId < 1) {
            return $empty;
        }

        $hasDesigCol = self::hasColumnCached(self::DRF_TABLE, 'prepared_by_designation');
        $q = DB::table(self::DRF_TABLE.' as drf')
            ->whereNotNull('drf.prepared_by_name')
            ->whereRaw("TRIM(drf.prepared_by_name) <> ''");

        if (self::hasColumnCached(self::DRF_TABLE, 'deleted_at')) {
            $q->whereNull('drf.deleted_at');
        }

        if ($resolvedOfficeId > 0 && self::hasTableCached(self::DRF_OFFICES_TABLE)) {
            $q->where(function ($scope) use ($resolvedOfficeId, $userId) {
                $scope->whereExists(function ($officeQ) use ($resolvedOfficeId) {
                    $officeQ->select(DB::raw(1))
                        ->from(self::DRF_OFFICES_TABLE.' as ofi_lnk')
                        ->whereColumn('ofi_lnk.office_intake_drf_id', 'drf.id')
                        ->where('ofi_lnk.office_id', $resolvedOfficeId);
                });
                if ($userId > 0) {
                    $scope->orWhere('drf.created_by', $userId);
                }
            });
        } elseif ($userId > 0) {
            $q->where('drf.created_by', $userId);
        }

        $cols = $hasDesigCol
            ? ['drf.prepared_by_name', 'drf.prepared_by_designation']
            : ['drf.prepared_by_name'];

        $rows = $q->orderByDesc('drf.id')->limit(300)->get($cols);
        $hiddenEntries = self::hiddenSuggestionKeys('prepared_by_entry', $resolvedOfficeId > 0 ? $resolvedOfficeId : null);
        $hiddenDesigs = self::hiddenSuggestionKeys('prepared_by_designation', $resolvedOfficeId > 0 ? $resolvedOfficeId : null);

        $entries = [];
        $seenEntries = [];
        $designations = [];
        $seenDesigs = [];

        // Seed suggestions from active accounts in this office (with their saved position/title),
        // putting the current user and designated Office Heads first.
        try {
            $accTbl = self::hasTableCached('sys_account') ? 'sys_account' : (self::hasTableCached('account') ? 'account' : null);
            $detTbl = self::hasTableCached('sys_account_details') ? 'sys_account_details' : (self::hasTableCached('account_details') ? 'account_details' : null);
            if ($accTbl && $detTbl && $resolvedOfficeId > 0) {
                $hasPos = self::hasColumnCached($detTbl, 'position');
                $hasHead = self::hasColumnCached($detTbl, 'is_office_head');
                $acctCols = ['a.id', 'ad.first_name', 'ad.last_name'];
                if ($hasPos) {
                    $acctCols[] = 'ad.position';
                }
                if ($hasHead) {
                    $acctCols[] = 'ad.is_office_head';
                }
                $acctRows = DB::table($detTbl . ' as ad')
                    ->join($accTbl . ' as a', 'a.id', '=', 'ad.account_id')
                    ->where('ad.office_id', $resolvedOfficeId)
                    ->where('a.account_active', true)
                    ->orderByRaw($userId > 0 ? "CASE WHEN a.id = {$userId} THEN 0 ELSE 1 END" : '1')
                    ->orderByDesc($hasHead ? 'ad.is_office_head' : 'ad.first_name')
                    ->orderBy('ad.first_name')
                    ->limit(30)
                    ->get($acctCols);

                foreach ($acctRows as $ar) {
                    $name = preg_replace('/\s+/', ' ', trim(((string) ($ar->first_name ?? '')) . ' ' . ((string) ($ar->last_name ?? '')))) ?? '';
                    $desig = $hasPos ? (preg_replace('/\s+/', ' ', trim((string) ($ar->position ?? ''))) ?? '') : '';
                    if ($name !== '') {
                        $entryKey = mb_strtolower($name) . '|' . mb_strtolower($desig);
                        if (! isset($hiddenEntries[$entryKey]) && ! isset($seenEntries[$entryKey]) && count($entries) < 40) {
                            $seenEntries[$entryKey] = true;
                            $entries[] = ['name' => $name, 'designation' => $desig];
                        }
                    }
                    if ($desig !== '') {
                        $desigKey = mb_strtolower($desig);
                        if (! isset($hiddenDesigs[$desigKey]) && ! isset($seenDesigs[$desigKey]) && count($designations) < 40) {
                            $seenDesigs[$desigKey] = true;
                            $designations[] = $desig;
                        }
                    }
                }
            }
        } catch (\Throwable) {
            // Non-fatal: fall back to historical DRF suggestions only.
        }

        foreach ($rows as $row) {
            $name = preg_replace('/\s+/', ' ', trim((string) ($row->prepared_by_name ?? ''))) ?? '';
            $desig = $hasDesigCol
                ? (preg_replace('/\s+/', ' ', trim((string) ($row->prepared_by_designation ?? ''))) ?? '')
                : '';

            if ($name !== '') {
                $entryKey = mb_strtolower($name).'|'.mb_strtolower($desig);
                if (! isset($hiddenEntries[$entryKey]) && ! isset($seenEntries[$entryKey]) && count($entries) < 40) {
                    $seenEntries[$entryKey] = true;
                    $entries[] = [
                        'name' => $name,
                        'designation' => $desig,
                    ];
                }
            }

            if ($desig !== '') {
                $desigKey = mb_strtolower($desig);
                if (! isset($hiddenDesigs[$desigKey]) && ! isset($seenDesigs[$desigKey]) && count($designations) < 40) {
                    $seenDesigs[$desigKey] = true;
                    $designations[] = $desig;
                }
            }
        }

        return [
            'entries' => $entries,
            'designations' => $designations,
        ];
    }

    /**
     * Returns latest registered documents associated with the given (or current) office
     * so New DRF can detect yearly/periodic duplicates and offer a one-click switch to Recurring DRF.
     *
     * @return list<array{request_id: int, doc_no: string, title: string, revise_no: int}>
     */
    public static function officeControlledDocumentsForRecurHint(?int $officeId = null): array
    {
        $resolvedOfficeId = ($officeId !== null && $officeId > 0)
            ? $officeId
            : (int) (RegisterQueryHelper::currentOfficeId() ?? 0);

        if (
            $resolvedOfficeId < 1
            || ! self::hasTableCached('dcs_masterlist_registration')
            || ! self::hasTableCached('dcs_document_requests')
        ) {
            return [];
        }

        try {
            $hasSource = self::hasTableCached('dcs_masterlist_source_offices');
            $hasDist = self::hasTableCached('dcs_document_distribution') && self::hasTableCached('dcs_distribution_offices');
            if (! $hasSource && ! $hasDist) {
                return [];
            }

            $q = DB::table('dcs_masterlist_registration as ml')
                ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                ->whereNotNull('ml.doc_title')
                ->whereRaw("TRIM(ml.doc_title) <> ''");

            if (self::hasColumnCached('dcs_document_requests', 'deleted_at')) {
                $q->whereNull('dr.deleted_at');
            }
            if (self::hasColumnCached('dcs_document_requests', 'is_draft')) {
                $q->where(function ($d) {
                    $d->whereNull('dr.is_draft')->orWhere('dr.is_draft', false);
                });
            }

            RegisterQueryHelper::applyLatestRevisionStatus($q, 'ml');

            $q->where(function ($scope) use ($resolvedOfficeId, $hasSource, $hasDist) {
                if ($hasSource) {
                    $scope->whereExists(function ($s) use ($resolvedOfficeId) {
                        $s->select(DB::raw(1))
                            ->from('dcs_masterlist_source_offices as mso')
                            ->whereColumn('mso.masterlist_id', 'ml.id')
                            ->where('mso.office_id', $resolvedOfficeId);
                    });
                }
                if ($hasDist) {
                    $method = $hasSource ? 'orWhereExists' : 'whereExists';
                    $scope->{$method}(function ($d) use ($resolvedOfficeId) {
                        $d->select(DB::raw(1))
                            ->from('dcs_document_distribution as dd')
                            ->join('dcs_distribution_offices as doff', 'doff.distribution_id', '=', 'dd.id')
                            ->whereColumn('dd.request_id', 'ml.request_id')
                            ->where('doff.office_id', $resolvedOfficeId);
                    });
                }
            });

            $rows = $q->orderByDesc('ml.id')
                ->limit(300)
                ->get(['ml.request_id', 'ml.doc_no', 'ml.doc_title', 'ml.revise_no']);

            $out = [];
            $seenReq = [];
            foreach ($rows as $r) {
                $reqId = (int) ($r->request_id ?? 0);
                $title = trim((string) ($r->doc_title ?? ''));
                if ($reqId < 1 || $title === '' || isset($seenReq[$reqId])) {
                    continue;
                }
                $seenReq[$reqId] = true;
                $out[] = [
                    'request_id' => $reqId,
                    'doc_no' => trim((string) ($r->doc_no ?? '')),
                    'title' => $title,
                    'revise_no' => $r->revise_no !== null ? (int) $r->revise_no : 0,
                ];
                if (count($out) >= 250) {
                    break;
                }
            }

            return $out;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Ensures the table storing user/office-dismissed autocomplete suggestions exists.
     */
    private static function ensureHiddenSuggestionsTable(): bool
    {
        $table = 'dcs_office_hidden_suggestions';
        try {
            if (! Schema::hasTable($table)) {
                Schema::create($table, function (\Illuminate\Database\Schema\Blueprint $t) {
                    $t->bigIncrements('id');
                    $t->unsignedBigInteger('office_id')->default(0);
                    $t->unsignedBigInteger('user_id')->default(0);
                    $t->string('kind', 32);
                    $t->char('value_hash', 40);
                    $t->text('value_key');
                    $t->timestamp('created_at')->nullable();
                    $t->unique(['office_id', 'user_id', 'kind', 'value_hash'], 'dcs_ofi_hidden_sugg_uniq');
                    $t->index(['kind', 'office_id', 'user_id'], 'dcs_ofi_hidden_sugg_lookup');
                });
            }

            return true;
        } catch (\Throwable) {
            return Schema::hasTable($table);
        }
    }

    /**
     * Returns a lowercase key map of suggestions dismissed by the current user/office.
     *
     * @return array<string, bool>
     */
    public static function hiddenSuggestionKeys(string $kind, ?int $officeId = null): array
    {
        $table = 'dcs_office_hidden_suggestions';
        try {
            if (! Schema::hasTable($table)) {
                return [];
            }
            $resolvedOfficeId = ($officeId !== null && $officeId > 0)
                ? $officeId
                : (int) (RegisterQueryHelper::currentOfficeId() ?? 0);
            $userId = (int) auth()->id();
            if ($resolvedOfficeId < 1 && $userId < 1) {
                return [];
            }

            $q = DB::table($table)->where('kind', $kind);
            if ($resolvedOfficeId > 0 && $userId > 0) {
                $q->where(function ($scope) use ($resolvedOfficeId, $userId) {
                    $scope->where('office_id', $resolvedOfficeId)
                        ->orWhere('user_id', $userId);
                });
            } elseif ($resolvedOfficeId > 0) {
                $q->where('office_id', $resolvedOfficeId);
            } else {
                $q->where('user_id', $userId);
            }

            $map = [];
            foreach ($q->pluck('value_key') as $key) {
                $k = mb_strtolower(trim((string) $key));
                if ($k !== '') {
                    $map[$k] = true;
                }
            }

            return $map;
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Dismisses (hides) a suggested Originator or Signatory (Prepared By) item for the current user/office.
     */
    public static function dismissSuggestion(\Illuminate\Http\Request $request): \Illuminate\Http\JsonResponse
    {
        self::assertCanAccessIntake();

        $validated = $request->validate([
            'kind' => 'required|string|in:originator,prepared_by_entry,prepared_by_designation',
            'value' => 'required|string|max:600',
        ]);

        $kind = (string) $validated['kind'];
        $rawValue = (string) $validated['value'];
        if ($kind === 'prepared_by_entry') {
            $parts = explode('|', $rawValue, 2);
            $name = preg_replace('/\s+/', ' ', trim((string) ($parts[0] ?? ''))) ?? '';
            $desig = preg_replace('/\s+/', ' ', trim((string) ($parts[1] ?? ''))) ?? '';
            $valueKey = mb_strtolower($name).'|'.mb_strtolower($desig);
        } else {
            $clean = preg_replace('/\s+/', ' ', trim($rawValue)) ?? '';
            $valueKey = mb_strtolower($clean);
        }

        if ($valueKey === '' || $valueKey === '|') {
            return response()->json(['ok' => false, 'message' => 'Invalid suggestion value.'], 422);
        }

        if (! self::ensureHiddenSuggestionsTable()) {
            return response()->json(['ok' => false, 'message' => 'Unable to persist dismissal.'], 500);
        }

        $officeId = (int) (RegisterQueryHelper::currentOfficeId() ?? 0);
        $userId = (int) auth()->id();
        $hash = sha1($valueKey);

        try {
            DB::table('dcs_office_hidden_suggestions')->updateOrInsert(
                [
                    'office_id' => $officeId,
                    'user_id' => $userId,
                    'kind' => $kind,
                    'value_hash' => $hash,
                ],
                [
                    'value_key' => $valueKey,
                    'created_at' => now(),
                ]
            );
        } catch (\Throwable) {
            // Non-fatal if already exists under concurrent request.
        }

        \Illuminate\Support\Facades\Cache::forget('dcs.report.filter-options.v4');

        return response()->json(['ok' => true]);
    }

    /**
     * Ensures the persistent request trail table exists (works even before migrate runs).
     */
    public static function ensureTrailTable(): bool
    {
        static $checked = null;
        if ($checked !== null) {
            return $checked;
        }
        try {
            if (! Schema::hasTable('dcs_office_intake_trails')) {
                Schema::create('dcs_office_intake_trails', function (\Illuminate\Database\Schema\Blueprint $table) {
                    $table->bigIncrements('id');
                    $table->string('intake_type', 16);
                    $table->unsignedBigInteger('intake_id');
                    $table->string('event_type', 48);
                    $table->unsignedBigInteger('actor_id')->nullable();
                    $table->string('actor_name', 160)->nullable();
                    $table->text('reason')->nullable();
                    $table->longText('changes_json')->nullable();
                    $table->timestamp('created_at')->useCurrent();
                    $table->index(['intake_type', 'intake_id', 'id'], 'idx_dcs_ofi_trails_lookup');
                });
                self::flushSchemaCache();
            }
            $checked = true;
        } catch (\Throwable $e) {
            $checked = Schema::hasTable('dcs_office_intake_trails');
        }

        return $checked;
    }

    /**
     * Appends an immutable event to the office intake request trail.
     *
     * @param  list<array{field: string, label: string, before: string, after: string}>  $changes
     */
    public static function recordIntakeTrail(
        string $type,
        int $id,
        string $eventType,
        ?string $reason = null,
        array $changes = []
    ): void {
        $type = strtolower(trim($type));
        if (! in_array($type, ['drf', 'dcn'], true) || $id < 1) {
            return;
        }
        if (! self::ensureTrailTable()) {
            return;
        }
        try {
            $actorId = (int) auth()->id();
            $actorName = trim((string) RegisterQueryHelper::currentUserDisplayName());
            $normReason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;
            $normChanges = $changes !== [] ? json_encode(array_values($changes), JSON_UNESCAPED_UNICODE) : null;

            // Avoid duplicate consecutive trail entries (e.g., refresh or repeat toggle on same state).
            $latest = DB::table('dcs_office_intake_trails')
                ->where('intake_type', $type)
                ->where('intake_id', $id)
                ->orderByDesc('id')
                ->first(['event_type', 'reason', 'changes_json']);
            if ($latest
                && (string) ($latest->event_type ?? '') === $eventType
                && ((string) ($latest->reason ?? '')) === ((string) ($normReason ?? ''))
                && ((string) ($latest->changes_json ?? '')) === ((string) ($normChanges ?? ''))
            ) {
                return;
            }

            DB::table('dcs_office_intake_trails')->insert([
                'intake_type' => $type,
                'intake_id' => $id,
                'event_type' => $eventType,
                'actor_id' => $actorId > 0 ? $actorId : null,
                'actor_name' => $actorName !== '' ? mb_substr($actorName, 0, 160) : null,
                'reason' => $normReason,
                'changes_json' => $normChanges,
                'created_at' => now(),
            ]);
        } catch (\Throwable) {
            // Never block the primary intake action if trail logging fails.
        }
    }

    /**
     * Fetches the full persistent trail for an office intake request (newest first).
     *
     * @return list<array<string, mixed>>
     */
    public static function getIntakeTrail(string $type, int $id): array
    {
        $type = strtolower(trim($type));
        if (! in_array($type, ['drf', 'dcn'], true) || $id < 1) {
            return [];
        }
        if (! self::ensureTrailTable()) {
            return [];
        }

        $rows = DB::table('dcs_office_intake_trails')
            ->where('intake_type', $type)
            ->where('intake_id', $id)
            ->orderByDesc('id')
            ->get();

        $labels = [
            'submitted' => 'Submitted by office',
            'returned_for_correction' => 'Returned for correction',
            'correction_applied' => 'Correction applied & resubmitted',
            'notified_print' => 'Notified ready to print & sign',
            'received' => 'Signed hard copy received',
            'received_cleared' => 'Hard copy receipt unchecked',
            'proceeded_to_registration' => 'Proceeded to registration',
            'registered' => 'Registered & completed',
        ];

        $items = [];
        foreach ($rows as $row) {
            $decoded = [];
            if (! empty($row->changes_json)) {
                $parsed = json_decode((string) $row->changes_json, true);
                if (is_array($parsed)) {
                    $decoded = $parsed;
                }
            }
            $at = $row->created_at
                ? \Carbon\Carbon::parse($row->created_at)->timezone('Asia/Manila')->format('M d, Y g:i A')
                : '';
            $ev = (string) ($row->event_type ?? '');
            $actor = trim((string) ($row->actor_name ?? ''));
            $rsn = trim((string) ($row->reason ?? ''));
            $prev = $items !== [] ? $items[count($items) - 1] : null;
            if ($prev
                && $prev['event_type'] === $ev
                && $prev['actor_name'] === $actor
                && $prev['reason'] === $rsn
                && $prev['changes'] === $decoded
                && $prev['created_at'] === $at
            ) {
                continue;
            }
            $items[] = [
                'id' => (int) $row->id,
                'event_type' => $ev,
                'label' => $labels[$ev] ?? ucwords(str_replace('_', ' ', $ev)),
                'actor_name' => $actor,
                'reason' => $rsn,
                'changes' => $decoded,
                'created_at' => $at,
            ];
        }

        // Fallback synthesis for legacy rows returned before trail table existed.
        if ($items === []) {
            $rec = $type === 'dcn' ? self::findOfficeDcn($id) : self::findOfficeDrf($id);
            if ($rec && ! empty($rec->edit_unlock_reason)) {
                $items[] = [
                    'id' => 0,
                    'event_type' => 'returned_for_correction',
                    'label' => 'Returned for correction',
                    'actor_name' => self::userDisplayName($rec->edit_unlocked_by ?? null) ?? '',
                    'reason' => trim((string) $rec->edit_unlock_reason),
                    'changes' => [],
                    'created_at' => ! empty($rec->edit_unlocked_at)
                        ? \Carbon\Carbon::parse($rec->edit_unlocked_at)->timezone('Asia/Manila')->format('M d, Y g:i A')
                        : '',
                ];
            }
        }

        return $items;
    }

    /**
     * Batch summary of correction/return trail state for the Requests list table.
     *
     * @param  list<array{0: string, 1: int}>  $pairs
     * @return array<string, array{correction_applied: bool, returned_count: int, latest_changes_count: int}>
     */
    public static function intakeTrailSummaries(array $pairs): array
    {
        if ($pairs === [] || ! self::ensureTrailTable()) {
            return [];
        }
        $drfIds = [];
        $dcnIds = [];
        foreach ($pairs as [$t, $i]) {
            if ($t === 'drf' && $i > 0) {
                $drfIds[$i] = $i;
            } elseif ($t === 'dcn' && $i > 0) {
                $dcnIds[$i] = $i;
            }
        }
        if ($drfIds === [] && $dcnIds === []) {
            return [];
        }

        $rows = DB::table('dcs_office_intake_trails')
            ->whereIn('event_type', ['returned_for_correction', 'correction_applied'])
            ->where(function ($q) use ($drfIds, $dcnIds) {
                if ($drfIds !== []) {
                    $q->orWhere(function ($sub) use ($drfIds) {
                        $sub->where('intake_type', 'drf')->whereIn('intake_id', array_values($drfIds));
                    });
                }
                if ($dcnIds !== []) {
                    $q->orWhere(function ($sub) use ($dcnIds) {
                        $sub->where('intake_type', 'dcn')->whereIn('intake_id', array_values($dcnIds));
                    });
                }
            })
            ->orderByDesc('id')
            ->get(['intake_type', 'intake_id', 'event_type', 'changes_json']);

        $out = [];
        foreach ($rows as $row) {
            $key = $row->intake_type.':'.(int) $row->intake_id;
            if (! isset($out[$key])) {
                $changes = ! empty($row->changes_json) ? json_decode((string) $row->changes_json, true) : [];
                $out[$key] = [
                    'correction_applied' => $row->event_type === 'correction_applied',
                    'returned_count' => 0,
                    'latest_changes_count' => $row->event_type === 'correction_applied' && is_array($changes) ? count($changes) : 0,
                ];
            }
            if ($row->event_type === 'returned_for_correction') {
                $out[$key]['returned_count']++;
            }
        }

        return $out;
    }

    /**
     * Captures human-readable DRF fields for before/after correction diffing.
     *
     * @return array<string, array{label: string, value: string}>
     */
    private static function snapshotDrfForTrail(int $id, ?object $drf): array
    {
        if (! $drf) {
            return [];
        }
        $distIds = self::distributeOfficeIds($id);
        $distNames = [];
        if ($distIds !== []) {
            $officeTable = self::hasTableCached('sys_office') ? 'sys_office' : 'office';
            if (self::hasTableCached($officeTable)) {
                $distNames = DB::table($officeTable)
                    ->whereIn('id', $distIds)
                    ->orderBy('office_name')
                    ->pluck('office_name')
                    ->map(fn ($v) => trim((string) $v))
                    ->filter()
                    ->values()
                    ->all();
            }
        }
        $fmtDate = static fn ($d) => ! empty($d) ? \Carbon\Carbon::parse((string) $d)->format('M d, Y') : '';

        return [
            'doc_title' => ['label' => 'Document Title', 'value' => trim((string) ($drf->doc_title ?? ''))],
            'originator_name' => ['label' => 'Originator', 'value' => trim((string) ($drf->originator_name ?? ''))],
            'drf_date' => ['label' => 'DRF Date', 'value' => $fmtDate($drf->drf_date ?? null)],
            'doc_type_kind' => ['label' => 'Type of Document', 'value' => ucfirst(trim((string) ($drf->doc_type_kind ?? '')))],
            'description_reason' => ['label' => 'Description / Reason', 'value' => trim((string) ($drf->description_reason ?? ''))],
            'distribute_to' => ['label' => 'Distribute To', 'value' => implode(', ', $distNames)],
            'review_document_link' => ['label' => 'Document Link', 'value' => trim((string) self::intakeReviewLink('drf', $id))],
            'prepared_by_name' => ['label' => 'Prepared by (Name)', 'value' => trim((string) ($drf->prepared_by_name ?? ''))],
            'prepared_by_designation' => ['label' => 'Prepared by (Designation)', 'value' => trim((string) ($drf->prepared_by_designation ?? ''))],
            'reviewed_by_name' => ['label' => 'Reviewed by (Name)', 'value' => trim((string) ($drf->reviewed_by_name ?? ''))],
            'reviewed_by_designation' => ['label' => 'Reviewed by (Designation)', 'value' => trim((string) ($drf->reviewed_by_designation ?? ''))],
            'approved_by_name' => ['label' => 'Approved by (Name)', 'value' => trim((string) ($drf->approved_by_name ?? ''))],
            'approved_by_designation' => ['label' => 'Approved by (Designation)', 'value' => trim((string) ($drf->approved_by_designation ?? ''))],
        ];
    }

    /**
     * Captures human-readable DCN fields for before/after correction diffing.
     *
     * @return array<string, array{label: string, value: string}>
     */
    private static function snapshotDcnForTrail(int $id, ?object $dcn): array
    {
        if (! $dcn) {
            return [];
        }
        $reviewers = [];
        if (self::hasTableCached('dcs_office_dcn_reviewers')) {
            $reviewers = DB::table('dcs_office_dcn_reviewers')
                ->where('office_intake_dcn_id', $id)
                ->orderBy('id')
                ->pluck('reviewer_name')
                ->map(fn ($v) => trim((string) $v))
                ->filter()
                ->values()
                ->all();
        }
        $approvals = [];
        if (self::hasTableCached('dcs_office_dcn_approvals')) {
            $approvals = DB::table('dcs_office_dcn_approvals')
                ->where('office_intake_dcn_id', $id)
                ->orderBy('id')
                ->get(['position', 'approver_name'])
                ->map(fn ($r) => trim(trim((string) ($r->position ?? '')).' — '.trim((string) ($r->approver_name ?? '')), ' —'))
                ->filter()
                ->values()
                ->all();
        }
        $fmtDate = static fn ($d) => ! empty($d) ? \Carbon\Carbon::parse((string) $d)->format('M d, Y') : '';

        return [
            'document_no' => ['label' => 'Document No.', 'value' => trim((string) ($dcn->document_no ?? ''))],
            'document_title' => ['label' => 'Document Title', 'value' => trim((string) ($dcn->document_title ?? ''))],
            'originator_name' => ['label' => 'Originator', 'value' => trim((string) ($dcn->originator_name ?? ''))],
            'department_on' => ['label' => 'Date', 'value' => $fmtDate($dcn->department_on ?? $dcn->dcn_date ?? null)],
            'change_from' => ['label' => 'From (Current)', 'value' => trim((string) ($dcn->change_from ?? ''))],
            'change_to' => ['label' => 'To (Proposed)', 'value' => trim((string) ($dcn->change_to ?? ''))],
            'brief_purpose' => ['label' => 'Justification', 'value' => trim((string) ($dcn->brief_purpose ?? ''))],
            'review_document_link' => ['label' => 'Document Link', 'value' => trim((string) self::intakeReviewLink('dcn', $id))],
            'reviewers' => ['label' => 'Reviewers', 'value' => implode(', ', $reviewers)],
            'approvals' => ['label' => 'Approvals', 'value' => implode(', ', $approvals)],
        ];
    }

    /**
     * Computes structured field-by-field diffs between two intake snapshots.
     *
     * @param  array<string, array{label: string, value: string}>  $before
     * @param  array<string, array{label: string, value: string}>  $after
     * @return list<array{field: string, label: string, before: string, after: string}>
     */
    private static function diffIntakeSnapshots(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $key => $meta) {
            $oldVal = trim((string) ($before[$key]['value'] ?? ''));
            $newVal = trim((string) ($meta['value'] ?? ''));
            if ($oldVal === $newVal) {
                continue;
            }
            if ($key === 'distribute_to') {
                $oldList = $oldVal !== '' ? array_values(array_unique(array_filter(array_map('trim', explode(',', $oldVal))))) : [];
                $newList = $newVal !== '' ? array_values(array_unique(array_filter(array_map('trim', explode(',', $newVal))))) : [];
                $kept = array_values(array_intersect($oldList, $newList));
                $added = array_values(array_diff($newList, $oldList));
                $removed = array_values(array_diff($oldList, $newList));
                // If every single office was replaced (zero overlap and both non-empty), show full before → after.
                if ($oldList !== [] && $newList !== [] && $kept === []) {
                    $changes[] = [
                        'field' => $key,
                        'label' => $meta['label'],
                        'mode' => 'replace',
                        'before' => $oldVal,
                        'after' => $newVal,
                    ];
                } else {
                    $changes[] = [
                        'field' => $key,
                        'label' => $meta['label'],
                        'mode' => 'list_delta',
                        'added' => $added,
                        'removed' => $removed,
                        'before' => $removed !== [] ? implode(', ', $removed) : '—',
                        'after' => $added !== [] ? implode(', ', $added) : '—',
                    ];
                }
                continue;
            }
            $changes[] = [
                'field' => $key,
                'label' => $meta['label'],
                'before' => $oldVal !== '' ? $oldVal : '—',
                'after' => $newVal !== '' ? $newVal : '—',
            ];
        }

        return $changes;
    }

    // =====================================================================
    // SECTION: CLIENT-SIDE LIST PAYLOADS & LIGHTWEIGHT FINGERPRINTS
    // =====================================================================

    /**
     * Compact JSON payload for client-side Incoming Documents list.
     *
     * @return array{items: list<array<string, mixed>>, group_defs: array<string, string>}
     */
    public static function incomingClientPayload(?int $officeId = null, int $maxRows = 2500): array
    {
        $officeId = $officeId ?? RegisterQueryHelper::currentOfficeId();
        $groupDefs = self::documentGroupDefs();
        if (! $officeId) {
            return ['items' => [], 'group_defs' => $groupDefs];
        }

        $typeIdToGroup = [];
        foreach (array_keys($groupDefs) as $gk) {
            foreach (self::docTypeIdsForGroup($gk) as $tid) {
                $typeIdToGroup[(int) $tid] = $gk;
            }
        }

        $pendingRecords = self::officeDocumentsDistinctQuery('all', (int) $officeId, 'pending')
            ->orderByRaw("CASE WHEN COALESCE(TRIM(doc_no), '') = '' THEN 1 ELSE 0 END")
            ->orderBy('doc_no')
            ->orderByDesc('revise_no')
            ->orderBy('id')
            ->limit($maxRows)
            ->get();
        $pendingRows = self::mapOfficeDocumentRows($pendingRecords, (int) $officeId, 1);

        $remaining = max(0, $maxRows - count($pendingRows));
        $appraisalRows = [];
        if ($remaining > 0) {
            $appraisalRecords = self::officeDocumentsDistinctQuery('all', (int) $officeId, 'received_for_appraisal')
                ->orderByRaw("CASE WHEN COALESCE(TRIM(doc_no), '') = '' THEN 1 ELSE 0 END")
                ->orderBy('doc_no')
                ->orderByDesc('revise_no')
                ->orderBy('id')
                ->limit($remaining)
                ->get();
            $appraisalRows = self::mapOfficeDocumentRows($appraisalRecords, (int) $officeId, count($pendingRows) + 1);
            $canAppraise = (bool) (auth()->user()?->permissions?->is_sadm
                || auth()->user()?->permissions?->can_access_rdp);
            $officeCode = RegisterQueryHelper::currentOfficeCode();
            $appraisalUrls = \App\Services\RdpIntakeService::appraisalUrlsForReceivedOfficeDocs(
                $officeCode,
                $appraisalRows
            );
            foreach ($appraisalRows as &$ar) {
                $reqId = (int) ($ar['request_id'] ?? 0);
                $docNo = trim((string) ($ar['doc_no'] ?? ''));
                $url = ($docNo !== '' ? ($appraisalUrls[$docNo] ?? null) : null)
                    ?? ($appraisalUrls['request:'.$reqId] ?? null)
                    ?? ($appraisalUrls[\App\Services\RdpIntakeService::documentCodeForRequest($reqId, $docNo)] ?? null);
                $ar['appraisal_url'] = ($canAppraise && $url) ? $url : null;
                $ar['awaiting_appraisal'] = true;
                $ar['can_receive'] = false;
            }
            unset($ar);
        }

        $all = array_merge($pendingRows, $appraisalRows);
        $items = [];
        foreach ($all as $r) {
            $tid = (int) ($r['doc_type_id'] ?? 0);
            $sid = (int) ($r['sub_type_id'] ?? 0);
            $gk = $typeIdToGroup[$sid] ?? $typeIdToGroup[$tid] ?? 'internal_docs';
            $reqId = (int) ($r['request_id'] ?? 0);
            $canReceive = ! empty($r['can_receive']) && $reqId > 0;
            $appraisalUrl = (string) ($r['appraisal_url'] ?? '');
            $awaitingAppraisal = ! $canReceive && ($appraisalUrl !== '' || ! empty($r['awaiting_appraisal']));

            $items[] = [
                'request_id' => $reqId,
                'group_key' => $gk,
                'doc_no' => (string) ($r['doc_no'] ?? ''),
                'rev_no' => (int) ($r['rev_no'] ?? 0),
                'doc_title' => (string) ($r['doc_title'] ?? ''),
                'effectivity_date' => (string) ($r['effectivity_date'] ?? '—'),
                'pages' => (string) ($r['pages'] ?? ''),
                'can_receive' => $canReceive,
                'appraisal_url' => $appraisalUrl,
                'awaiting_appraisal' => $awaitingAppraisal,
            ];
        }

        return [
            'items' => $items,
            'group_defs' => $groupDefs,
        ];
    }

    /**
     * Lightweight change-detection fingerprint for My DRF or My DCN.
     */
    public static function intakeListFingerprint(string $kind = 'drf'): string
    {
        $table = $kind === 'dcn' ? self::DCN_TABLE : self::DRF_TABLE;
        if (! self::hasTableCached($table)) {
            return '0|';
        }
        $alias = $kind === 'dcn' ? 'dcn' : 'drf';
        $q = DB::table($table . ' as ' . $alias);
        self::applyOwnOfficeIntakeScope($q, $alias, $kind === 'dcn' ? 'dcn' : 'drf');
        if (self::hasColumnCached($table, 'deleted_at')) {
            $q->whereNull($alias . '.deleted_at');
        }
        $row = $q->selectRaw("COUNT(*) as cnt, MAX({$alias}.updated_at) as max_upd")->first();

        return ((int) ($row->cnt ?? 0)) . '|' . ((string) ($row->max_upd ?? ''));
    }

    /**
     * Compact JSON payload for client-side My DRF list.
     *
     * @return array{items: list<array<string, mixed>>, fingerprint: string}
     */
    public static function myDrfClientPayload(int $maxRows = 2500): array
    {
        $paginator = self::paginateMyDrf($maxRows, false, '', 'all');
        $rows = $paginator->items();
        $whNowRestricted = \App\Services\DcsWorkingHoursService::isRestrictedNow();
        $items = [];
        $maxUpd = '';

        foreach ($rows as $row) {
            $upd = (string) ($row->updated_at ?? '');
            if ($upd > $maxUpd) {
                $maxUpd = $upd;
            }
            $isReg = ! empty($row->is_registered);
            $editUnlocked = ! $isReg && ! empty($row->edit_unlocked_at);
            $printNotified = ! empty($row->rfio_print_notified_at);
            $printed = ! empty($row->office_printed_at);

            if ($isReg) {
                $statusKey = 'registered';
                $statusLabel = 'Registered';
                $statusClass = 'is-registered';
            } elseif ($editUnlocked) {
                $statusKey = 'correction';
                $statusLabel = 'Needs correction';
                $statusClass = 'is-correction';
            } elseif ($printNotified && ! $printed) {
                $statusKey = 'print_ready';
                $statusLabel = 'Ready to print';
                $statusClass = 'is-print-ready';
            } elseif ($printNotified && $printed) {
                $statusKey = 'printed';
                $statusLabel = 'Printed';
                $statusClass = 'is-printed';
            } else {
                $statusKey = 'submitted';
                $statusLabel = 'Awaiting RFIU';
                $statusClass = 'is-pending';
            }

            $isQueued = $whNowRestricted
                && ! $isReg
                && ! empty($row->visible_to_rfiu_at)
                && \Carbon\Carbon::parse($row->visible_to_rfiu_at)->isFuture();

            $canPrint = self::officeMayPrintIntake($row);
            $orig = trim((string) data_get($row, 'originator_name', ''));

            $items[] = [
                'id' => (int) $row->id,
                'title' => (string) ($row->doc_title ?: 'Untitled DRF'),
                'drf_no' => (string) ($row->drf_no ?? ''),
                'doc_no' => (string) ($row->document_no ?? $row->doc_no ?? ''),
                'originator' => $orig,
                'status_key' => $statusKey,
                'status_label' => $statusLabel,
                'status_class' => $statusClass,
                'is_queued' => $isQueued,
                'date' => $row->drf_date ? RegisterQueryHelper::formatRdpPeriodDate($row->drf_date) : '—',
                'created_at' => $row->created_at
                    ? \Carbon\Carbon::parse($row->created_at)->timezone('Asia/Manila')->format('M d, Y g:i A')
                    : '—',
                'show_url' => route('dcs.office.drf.show', $row->id, absolute: false),
                'edit_url' => $editUnlocked ? route('dcs.office.drf.edit', $row->id, absolute: false) : '',
                'print_url' => $canPrint ? route('dcs.office.drf.print', $row->id, absolute: false) : '',
            ];
        }

        return [
            'items' => $items,
            'fingerprint' => count($items) . '|' . $maxUpd,
        ];
    }

    /**
     * Compact JSON payload for client-side My DCN list.
     *
     * @return array{items: list<array<string, mixed>>, fingerprint: string}
     */
    public static function myDcnClientPayload(int $maxRows = 2500): array
    {
        $paginator = self::paginateMyDcn($maxRows, false, '', 'all');
        $rows = $paginator->items();
        $whNowRestricted = \App\Services\DcsWorkingHoursService::isRestrictedNow();
        $items = [];
        $maxUpd = '';

        foreach ($rows as $row) {
            $upd = (string) ($row->updated_at ?? '');
            if ($upd > $maxUpd) {
                $maxUpd = $upd;
            }
            $isReg = ! empty($row->is_registered);
            $nonOriginSt = strtolower(trim((string) ($row->non_origin_approval_status ?? '')));
            $editUnlocked = ! $isReg && ! empty($row->edit_unlocked_at);
            $printNotified = ! empty($row->rfio_print_notified_at);
            $printed = ! empty($row->office_printed_at);

            if ($isReg) {
                $statusKey = 'registered';
                $statusLabel = 'Registered';
                $statusClass = 'is-registered';
            } elseif ($nonOriginSt === 'rejected') {
                $statusKey = 'rejected';
                $statusLabel = 'Rejected';
                $statusClass = 'is-rejected';
            } elseif ($nonOriginSt === 'pending') {
                $statusKey = 'pending_approval';
                $statusLabel = 'Awaiting approval';
                $statusClass = 'is-approval';
            } elseif ($editUnlocked) {
                $statusKey = 'correction';
                $statusLabel = 'Needs correction';
                $statusClass = 'is-correction';
            } elseif ($printNotified && ! $printed) {
                $statusKey = 'print_ready';
                $statusLabel = 'Ready to print';
                $statusClass = 'is-print-ready';
            } elseif ($printNotified && $printed) {
                $statusKey = 'printed';
                $statusLabel = 'Printed';
                $statusClass = 'is-printed';
            } else {
                $statusKey = 'submitted';
                $statusLabel = 'Awaiting RFIU';
                $statusClass = 'is-pending';
            }

            $isQueued = $whNowRestricted
                && ! $isReg
                && $nonOriginSt !== 'rejected'
                && ! empty($row->visible_to_rfiu_at)
                && \Carbon\Carbon::parse($row->visible_to_rfiu_at)->isFuture();

            $canPrint = self::officeMayPrintIntake($row);
            $orig = trim((string) data_get($row, 'originator_name', ''));
            $linkedDrfId = (int) ($row->linked_drf_id ?? 0);

            $items[] = [
                'id' => (int) $row->id,
                'title' => (($row->document_title ?? '') !== '' ? (string) $row->document_title : 'Untitled DCN'),
                'doc_no' => (string) ($row->document_no ?? $row->doc_no ?? ''),
                'originator' => $orig,
                'status_key' => $statusKey,
                'status_label' => $statusLabel,
                'status_class' => $statusClass,
                'rejection_reason' => (string) ($row->non_origin_rejection_reason ?? ''),
                'is_queued' => $isQueued,
                'date' => $row->dcn_date ? RegisterQueryHelper::formatRdpPeriodDate($row->dcn_date) : '—',
                'created_at' => $row->created_at
                    ? \Carbon\Carbon::parse($row->created_at)->timezone('Asia/Manila')->format('M d, Y g:i A')
                    : '—',
                'show_url' => route('dcs.office.dcn.show', $row->id, absolute: false),
                'edit_url' => $editUnlocked ? route('dcs.office.dcn.edit', $row->id, absolute: false) : '',
                'linked_drf_url' => $linkedDrfId > 0 ? route('dcs.office.drf.show', $linkedDrfId, absolute: false) : '',
                'create_drf_url' => ($linkedDrfId < 1 && ! empty($row->expects_drf))
                    ? route('dcs.office.drf.create', ['from_dcn' => $row->id], absolute: false)
                    : '',
                'print_url' => $canPrint ? route('dcs.office.dcn.print', $row->id, absolute: false) : '',
            ];
        }

        return [
            'items' => $items,
            'fingerprint' => count($items) . '|' . $maxUpd,
        ];
    }
}
