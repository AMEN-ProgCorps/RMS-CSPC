<?php

namespace App\Helpers;

use App\Services\DcsNotificationService;
use App\Services\DocumentStorageService;
use App\Services\StampBackupService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Document Registration UPDATES & DELETES — edit live docs, soft-delete, restore, purge.
 *
 * LOCATION: app/Helpers/RegisterUpdateHelper.php (Composer-autoloaded). Do not move under resources/views.
 * Entry points: update(), destroy(), restore(), permanentDestroy(), purgeExpiredRecycleBin().
 * Shares validation/scan helpers with RegisterPersistHelper.
 *
 * DEBUG MAP (symptom → start here):
 *   Edit save fails / 422                  → update(), RegisterPersistHelper validators it calls
 *   Soft-delete not appearing in bin       → destroy(), supportsSoftDelete, recycleBinList
 *   Restore fails / wrong status           → restore()
 *   Permanent delete blocked               → permanentDestroy, canPermanentlyDeleteDcsDocuments
 *   Draft duplicates after autosave        → collapseDuplicateDrafts, destroyDraftPermanently
 *   Recycle Bin still shows old rows       → purgeExpiredRecycleBin (scheduled) / purgeRequestRecords
 *
 * Related: RegisterPersistHelper (create), RegisterQueryHelper (assertCanEditDocument / lists).
*/
class RegisterUpdateHelper
{
    /**
     * Stores an uploaded DCS scan PDF and returns the saved path.
     *
     * DEBUG: scan missing after save → DocumentStorageService + this method.
     */
    private static function storeDcsScanUpload($file, array &$uploadedFiles, string $category, ?string $conventionBase = null, array $dccContext = []): string
    {
        return RegisterPersistHelper::storeDcsScanUpload($file, $uploadedFiles, $category, $conventionBase, $dccContext);
    }

    /**
     * Helper used for flash redirect.
     */
    private static function flashRedirect(string $route, string $type, string $message, array $params = []): RedirectResponse
    {
        session()->flash($type, $message);

        return new RedirectResponse(route($route, $params, false));
    }

    // =====================================================================
    // SECTION: UPDATE — edit an existing registration (draft or final)
    // =====================================================================
    
    /**
     * Saves edits to an existing Document Registration (or draft autosave), including scans and related rows.
     *
     * DEBUG: edit save fails → validators inside update() + RegisterPersistHelper.
     */
    public static function update(Request $request, int $id): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        RegisterQueryHelper::assertFullDcsUser('register');

        $autosave = RegisterPersistHelper::isAutosaveRequest($request) && $request->boolean('save_as_draft');

        if (! $autosave) {
            $rateCheck = \App\Services\RateLimiterService::check('dcs_create');
            if (!$rateCheck['allowed']) {
                return RegisterPersistHelper::draftErrorResponse($request, $rateCheck['message'], 429);
            }
        }

        RegisterPersistHelper::blankStringsToNull($request);
        $saveAsDraft = $request->boolean('save_as_draft');
        if (! $saveAsDraft && \App\Services\DcsWorkingHoursService::isRestrictedNow()) {
            $msg = \App\Services\DcsWorkingHoursService::restrictionMessage();
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json(['ok' => false, 'message' => $msg], 423);
            }
            return back()->withInput()->with('error', $msg);
        }

        if ($redirect = RegisterPersistHelper::rejectInactiveOfficeIds($request)) {
            return $redirect;
        }

        if ($redirect = RegisterPersistHelper::rejectDuplicateDrfNo($request, $id)) {
            return $redirect;
        }

        $request->validate(array_merge([
            'approval_status' => 'nullable|in:applicable,not_applicable',
        ], RegisterPersistHelper::scanFileRules()));

        if ($redirect = RegisterPersistHelper::rejectDuplicateSyllabiContext($request, $id)) {
            return $redirect;
        }
        if (! $saveAsDraft) {
            if ($redirect = RegisterPersistHelper::validateSyllabiLikeRequestRows($request, $id)) {
                return $redirect;
            }
        }

        $docRequest = RegisterQueryHelper::findDocumentRequest($id);
        abort_unless($docRequest, 404);
        RegisterQueryHelper::assertCanAccessRequest($id);
        RegisterQueryHelper::assertCanEditDocument($id, $docRequest);

        $ml = DB::table('dcs_masterlist_registration')->where('request_id', $id)->first();
        $editingObsolete = $ml && $ml->doc_no
            && strtolower(trim((string) ($ml->revision_status ?? ''))) === 'obsolete';

        $previousDocNo = $ml?->doc_no ?? null;

        // Drafts saved without a sub-type may set it on edit; otherwise keep locked value.
        $isDraftRecord = RegisterQueryHelper::supportsDrafts() && ! empty($docRequest->is_draft);
        $editHistoryBefore = (! $autosave && RegisterEditHistoryHelper::tableReady())
            ? RegisterEditHistoryHelper::snapshot($id)
            : null;
        if ($saveAsDraft && ! $isDraftRecord) {
            return back()->with(
                'error',
                'This document is already registered. Save Draft does not apply, and it stays in the database.'
            );
        }
        $resolvedSubTypeId = $docRequest->sub_type_id ? (int) $docRequest->sub_type_id : null;
        if ($isDraftRecord) {
            $postedVersionId = (int) $request->input('version_id', 0);
            if ($postedVersionId > 0 && $postedVersionId !== (int) $docRequest->version_id) {
                if (DB::table('dcs_version_type')->where('id', $postedVersionId)->exists()) {
                    $docRequest->version_id = $postedVersionId;
                }
            }
            $postedDocTypeId = (int) $request->input('doc_type_id', 0);
            if ($postedDocTypeId > 0 && $postedDocTypeId !== (int) $docRequest->doc_type_id) {
                if (DB::table('dcs_doc_types')->where('id', $postedDocTypeId)->exists()) {
                    $docRequest->doc_type_id = $postedDocTypeId;
                    $resolvedSubTypeId = null;
                    $docRequest->sub_type_id = null;
                }
            }
            $postedSubType = $request->input('sub_type_id');
            if ($postedSubType !== null && $postedSubType !== '') {
                $postedSubTypeId = (int) $postedSubType;
                $isValidChild = DB::table('dcs_doc_types')
                    ->where('id', $postedSubTypeId)
                    ->where('parent_id', (int) $docRequest->doc_type_id)
                    ->exists();
                if ($isValidChild) {
                    $resolvedSubTypeId = $postedSubTypeId;
                    $docRequest->sub_type_id = $postedSubTypeId;
                }
            } elseif ($request->has('sub_type_id')) {
                $resolvedSubTypeId = null;
                $docRequest->sub_type_id = null;
            }
        }

        // Doc types with sub-types require one before update / draft save can proceed.
        $docTypeHasChildren = DB::table('dcs_doc_types')
            ->where('parent_id', (int) $docRequest->doc_type_id)
            ->exists();
        if ($docTypeHasChildren && $resolvedSubTypeId === null) {
            return back()->withInput()->with('error', 'Sub-Type Document is required. Please select a sub-type before saving.');
        }

        $docNo = $request->input('masterlistDocNo');
        $allowsRevision = RegisterPersistHelper::effectiveAllowsRevision(
            $docRequest->doc_type_id,
            $resolvedSubTypeId
        );
        $versionIsRevised = RegisterPersistHelper::versionIdIsRevised(
            (int) $request->input('version_id', $docRequest->version_id ?? 0)
        );
        $versionIsRecur = RegisterPersistHelper::versionIdIsRecur((int) ($docRequest->version_id ?? 0));
        if ($versionIsRecur) {
            $allowsRevision = true;
            $request->merge([
                'registration_mode' => 'recurring',
                'masterlistRevisionNo' => (int) ($ml->revise_no ?? 0),
                'version_id' => $docRequest->version_id,
            ]);
        } elseif ($versionIsRevised) {
            $allowsRevision = true;
            $request->merge(['registration_mode' => 'revised']);
        }
        $reviseNoForSameRow = RegisterPersistHelper::resolveReviseNo($request, $ml?->revise_no);
        $sameNumber = $previousDocNo
            && strcasecmp(trim((string) $previousDocNo), trim((string) $docNo)) === 0
            && (int) ($ml->revise_no ?? 0) === $reviseNoForSameRow;
        $storedSeparate = $ml
            && Schema::hasColumn('dcs_masterlist_registration', 'allows_revision')
            && ! (bool) ($ml->allows_revision ?? true);
        $slotTakenByOther = false;
        if ($docNo && $allowsRevision && $ml && Schema::hasColumn('dcs_masterlist_registration', 'allows_revision')) {
            $slotQuery = DB::table('dcs_masterlist_registration')
                ->where('doc_no', $docNo)
                ->where('revise_no', $reviseNoForSameRow)
                ->where('doc_type_id', (int) $docRequest->doc_type_id)
                ->where('id', '!=', $ml->id)
                ->where('allows_revision', true);
            if (Schema::hasColumn('dcs_masterlist_registration', 'revision_status')) {
                $slotQuery->where('revision_status', 'latest');
            }
            $slotTakenByOther = $slotQuery->exists();
        }
        // A second New registration of the same number must stay outside the revision family
        // (draft publish often sets the colliding number for the first time, so sameNumber is false).
        // Recur replaces the selected latest, so it stays in that slot and stacks with it.
        $rowStaysSeparate = $request->boolean('allow_duplicate_doc_no')
            || $storedSeparate
            || ($slotTakenByOther && ! $versionIsRevised && ! $versionIsRecur)
            || ($sameNumber && $slotTakenByOther);
        if ($versionIsRecur) {
            $rowStaysSeparate = false;
        }
        // Unique index allows only one Latest per (doc_no, revise_no, doc_type), except
        // when the user chose "Register another copy" (allow_duplicate_doc_no) — COL-13/16
        // are also excluded from that index so those copies can save.
        // insert_shift_confirmed frees selected holders first (applied below) — do not block here.
        if (! $saveAsDraft
            && $slotTakenByOther
            && ! $versionIsRevised
            && ! $versionIsRecur
            && ! $request->boolean('allow_duplicate_doc_no')
            && ! $request->boolean('insert_shift_confirmed')
        ) {
            return back()->withInput()->with(
                'error',
                'That document number and revision are already registered. Enter a different document number, or choose Register another copy.'
            );
        }
        if ($docNo && $allowsRevision && ! $sameNumber
            && ! $request->boolean('allow_duplicate_doc_no')
            && ! $request->boolean('insert_shift_confirmed')) {
            $result = RegisterPersistHelper::findMatchingRegistrationRows(
                $docNo,
                (int) $docRequest->doc_type_id,
                $resolvedSubTypeId
            );
            if ($result['found']) {
                $reviseNo = RegisterPersistHelper::resolveReviseNo($request, $ml?->revise_no);
                $collision = DB::table('dcs_masterlist_registration as ml')
                    ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                    ->whereIn('ml.request_id', $result['matches']->pluck('id'))
                    ->where('ml.request_id', '!=', $id)
                    ->where('ml.doc_no', $docNo)
                    ->where('ml.revise_no', $reviseNo);
                if (Schema::hasColumn('dcs_document_requests', 'is_draft')) {
                    $collision->where(function ($q) {
                        $q->where('dr.is_draft', false)->orWhereNull('dr.is_draft');
                    });
                }
                if ($collision->exists()) {
                    return back()->withInput()
                        ->with('error', 'Revision ' . $reviseNo . ' for document "' . $docNo . '" already exists.');
                }
            }
        }

        $requestId = $id;
        $fromDb = [];
        if (DB::table('dcs_document_request_form')->where('request_id', $requestId)->exists()) {
            $fromDb[] = 1;
        }
        if (DB::table('dcs_document_change_notice')->where('request_id', $requestId)->exists()) {
            $fromDb[] = 2;
        }
        if (DB::table('dcs_masterlist_registration')->where('request_id', $requestId)->exists()
            || DB::table('dcs_syllabi')->where('request_id', $requestId)->exists()) {
            $fromDb[] = 3;
        }
        if (DB::table('dcs_document_retrieval')->where('request_id', $requestId)->exists()) {
            $fromDb[] = 4;
        }
        if (DB::table('dcs_document_distribution')->where('request_id', $requestId)->exists()) {
            $fromDb[] = 5;
        }
        $fromPost = array_map('intval', $request->input('checklists', []));
        $checkedChecklists = RegisterPersistHelper::withRequiredMasterlistChecklist(
            ($isDraftRecord && $fromPost !== [])
                ? array_values(array_unique($fromPost))
                : array_values(array_unique(array_merge($fromDb, $fromPost)))
        );
        // Prior-revision retrieved offices may appear on edit before this request had a retrieval row.
        $postedRetrievalOffices = collect($request->input('retrievalOffice', []))
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0);
        if ($postedRetrievalOffices->isNotEmpty() && ! in_array(4, $checkedChecklists, true)) {
            $checkedChecklists[] = 4;
        }
        $postedDistOffices = collect($request->input('distOffice', []))
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0);
        if ($postedDistOffices->isNotEmpty() && ! in_array(5, $checkedChecklists, true)) {
            $checkedChecklists[] = 5;
        }
        $request->merge([
            'sub_type_id' => $resolvedSubTypeId,
            'checklists' => array_values(array_unique($checkedChecklists)),
        ]);
        if ($redirect = RegisterPersistHelper::validateCheckedSections($request)) {
            return $redirect;
        }
        $hasExistingScan = $ml && ! empty($ml->scanned_masterlist);
        $request->merge(['has_existing_masterlist_scan' => $hasExistingScan ? 1 : 0]);
        if ($redirect = RegisterPersistHelper::validateMasterlistHasData($request, requireScan: false)) {
            return $redirect;
        }

        $addedDistOfficeIds = [];

        DB::beginTransaction();
        // Serialize concurrent registrations/draft publishes of the same office intake across tabs.
        $intakeLockError = OfficeIntakeHelper::lockAndAssertIntakeNotRegistered(
            $request,
            $isDraftRecord ? 0 : (int) $id
        );
        if ($intakeLockError !== null) {
            DB::rollBack();

            return RegisterPersistHelper::draftErrorResponse($request, $intakeLockError);
        }
        if ($versionIsRecur && ! $saveAsDraft && $ml) {
            RegisterPersistHelper::supersedeLatestForRecur($request, (int) $ml->id);
        }
        $uploadedFiles = [];
        $filesToDelete = [];

        if (! $saveAsDraft && $request->boolean('insert_shift_confirmed')) {
            $request->merge([
                'exclude_request_id' => (int) $id,
                'doc_type_id' => (int) $docRequest->doc_type_id,
                'sub_type_id' => $resolvedSubTypeId,
                'insert_shift_doc_no' => trim((string) (
                    $request->input('insert_shift_doc_no')
                    ?: $request->input('masterlistDocNo')
                    ?: ''
                )),
            ]);
            $shift = \App\Helpers\DocumentNumberSeriesHelper::applyInsertShift($request);
            if (empty($shift['ok'])) {
                DB::rollBack();

                return back()->withInput()->with(
                    'error',
                    $shift['error'] ?? 'Could not renumber the selected document(s).'
                );
            }

            // After freeing selected holders, the tip slot must be clear for this registration.
            if ($docNo
                && $allowsRevision
                && Schema::hasColumn('dcs_masterlist_registration', 'allows_revision')
            ) {
                $stillTaken = DB::table('dcs_masterlist_registration')
                    ->whereRaw('LOWER(TRIM(doc_no)) = ?', [mb_strtolower(trim((string) $docNo))])
                    ->where('revise_no', $reviseNoForSameRow)
                    ->where('doc_type_id', (int) $docRequest->doc_type_id)
                    ->when($ml, fn ($q) => $q->where('id', '!=', (int) $ml->id))
                    ->where('allows_revision', true)
                    ->when(
                        Schema::hasColumn('dcs_masterlist_registration', 'revision_status'),
                        fn ($q) => $q->where('revision_status', 'latest')
                    )
                    ->exists();
                if ($stillTaken) {
                    DB::rollBack();

                    return back()->withInput()->with(
                        'error',
                        'That document number is still used by another registration. Select every tip registration on this number to renumber, or choose Register another copy.'
                    );
                }
            }
        }

        try {
            $now = now();
            $userId = (int) (auth()->id() ?? 0);
            // Deleted accounts leave orphaned created_by FKs; heal before any row updates.
            self::repairOrphanedAccountFks($requestId, $userId);

            $approvalStatus = $request->input('approval_status', $docRequest->approval_status);
            $safeUpdatedBy = self::resolveValidAccountId($userId);
            $requestUpdate = [
                'version_id' => $docRequest->version_id,
                'doc_type_id' => $docRequest->doc_type_id,
                'sub_type_id' => $resolvedSubTypeId,
                'approval_status' => $approvalStatus,
                'is_draft' => RegisterQueryHelper::supportsDrafts() ? $saveAsDraft : null,
                'updated_by' => $safeUpdatedBy,
                'updated_at' => $now,
            ];
            // Client rule: every registered document needs appraisal.
            if (! $saveAsDraft && Schema::hasColumn('dcs_document_requests', 'appraisal_opt_in')) {
                if ((string) $request->input('open_appraisal') === '1') {
                    $requestUpdate['appraisal_opt_in'] = true;
                } elseif (! empty($docRequest->is_draft)) {
                    $requestUpdate['appraisal_opt_in'] = false;
                }
            }
            DB::table('dcs_document_requests')->where('id', $id)->update(array_filter(
                $requestUpdate,
                fn ($v) => $v !== null
            ));

            $docTypeId = $docRequest->doc_type_id;
            $userId = $safeUpdatedBy ?: $userId;

            if ($approvalStatus !== 'applicable') {
                DB::table('dcs_approval_records')->where('request_id', $requestId)->delete();
            }

            if ($isDraftRecord) {
                if (! in_array(1, $checkedChecklists, true)) {
                    $staleDrfIds = DB::table('dcs_document_request_form')->where('request_id', $requestId)->pluck('id');
                    if ($staleDrfIds->isNotEmpty()) {
                        DB::table('dcs_drf_offices')->whereIn('document_request_form_id', $staleDrfIds)->delete();
                        DB::table('dcs_document_request_form')->whereIn('id', $staleDrfIds)->delete();
                    }
                }
                if (! in_array(2, $checkedChecklists, true)) {
                    $staleDcnIds = DB::table('dcs_document_change_notice')->where('request_id', $requestId)->pluck('id');
                    if ($staleDcnIds->isNotEmpty()) {
                        DB::table('dcs_doc_revision')->whereIn('dcn_id', $staleDcnIds)->delete();
                        if (Schema::hasTable('dcs_dcn_offices')) {
                            DB::table('dcs_dcn_offices')->whereIn('dcn_id', $staleDcnIds)->delete();
                        }
                        DB::table('dcs_document_change_notice')->whereIn('id', $staleDcnIds)->delete();
                    }
                }
                if (! in_array(4, $checkedChecklists, true)) {
                    $staleRetIds = DB::table('dcs_document_retrieval')->where('request_id', $requestId)->pluck('id');
                    if ($staleRetIds->isNotEmpty()) {
                        DB::table('dcs_retrieval_offices')->whereIn('retrieval_id', $staleRetIds)->delete();
                        DB::table('dcs_document_retrieval')->whereIn('id', $staleRetIds)->delete();
                    }
                }
            }

            if (in_array(1, $checkedChecklists, true)) {
                $drf = DB::table('dcs_document_request_form')->where('request_id', $requestId)->first();
                $drfFile = $drf ? $drf->scanned_drf : null;
                if ($request->hasFile('drfFile')) {
                    StampBackupService::invalidate($requestId, 'drf');
                    if ($drfFile) {
                        $filesToDelete[] = $drfFile;
                    }
                    $drfFile = self::storeDcsScanUpload(
                        $request->file('drfFile'),
                        $uploadedFiles,
                        'drf',
                        RegisterPersistHelper::buildScanBasename($request, 'DRF', $request->input('drfDate'))
                    );
                }
                $drfOfficeIds = array_values(array_filter($request->input('drfSourceUnit', [])));
                $drfData = array_merge([
                    'drf_no' => $request->drfNo,
                    'drf_date' => $request->drfDate,
                    'drf_receipt_date' => $request->drfReceiptDate,
                    'drf_receipt_time' => $request->drfTime,
                    'doc_title' => RegisterPersistHelper::syncedDocTitle($request) ?: $request->drfTitle,
                    'updated_at' => $now,
                ], RegisterPersistHelper::dcsScanFields('dcs_document_request_form', 'scanned_drf', $drfFile));
                if ($drf) {
                    DB::table('dcs_document_request_form')->where('id', $drf->id)->update($drfData);
                    $drfId = $drf->id;
                } else {
                    $drfId = DB::table('dcs_document_request_form')->insertGetId(array_merge($drfData, [
                        'request_id' => $requestId,
                        'created_by' => $userId,
                        'created_at' => $now,
                    ]));
                }
                DB::table('dcs_drf_offices')->where('document_request_form_id', $drfId)->delete();
                $drfOfficeRows = [];
                foreach ($drfOfficeIds as $officeId) {
                    $oid = (int) $officeId;
                    if ($oid <= 0) {
                        continue;
                    }
                    $drfOfficeRows[] = [
                        'document_request_form_id' => $drfId,
                        'office_id' => $oid,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }
                RegisterPersistHelper::insertRows('dcs_drf_offices', $drfOfficeRows);
            }

            if (in_array(2, $checkedChecklists, true)) {
                $dcn = DB::table('dcs_document_change_notice')->where('request_id', $requestId)->first();
                $dcnFile = $dcn ? $dcn->scanned_dcn : null;
                if ($request->hasFile('dcnFile')) {
                    StampBackupService::invalidate($requestId, 'dcn');
                    if ($dcnFile) {
                        $filesToDelete[] = $dcnFile;
                    }
                    $dcnFile = self::storeDcsScanUpload(
                        $request->file('dcnFile'),
                        $uploadedFiles,
                        'dcn',
                        RegisterPersistHelper::buildScanBasename($request, 'DCN', $request->input('noticeDate'))
                    );
                }
                $dcnOfficeIds = array_values(array_filter($request->input('dcnSourceUnit', [])));
                $dcnData = array_merge([
                    'dcn_no' => $request->dcnNumber,
                    'dcn_date' => $request->noticeDate,
                    'dcn_receipt_date' => $request->receiptDate,
                    'dcn_receipt_time' => $request->receiptTime,
                    'updated_at' => $now,
                ], RegisterPersistHelper::dcsScanFields('dcs_document_change_notice', 'scanned_dcn', $dcnFile));
                if (Schema::hasColumn('dcs_document_change_notice', 'brief_purpose')) {
                    $dcnData['brief_purpose'] = $request->dcnJustification;
                }
                if ($dcn) {
                    DB::table('dcs_document_change_notice')->where('id', $dcn->id)->update($dcnData);
                    $dcnId = $dcn->id;
                } else {
                    $dcnId = DB::table('dcs_document_change_notice')->insertGetId(array_merge($dcnData, [
                        'request_id' => $requestId,
                        'created_by' => $userId,
                        'created_at' => $now,
                    ]));
                }
                RegisterPersistHelper::saveDcnOfficesById($dcnId, $dcnOfficeIds);

                $oldRevisions = DB::table('dcs_doc_revision')->where('dcn_id', $dcnId)->get();
                $allowedRevPaths = $oldRevisions->pluck('scanned_copy')->filter()->values()->all();
                foreach ($oldRevisions as $rev) {
                    if ($rev->scanned_copy) {
                        $filesToDelete[] = $rev->scanned_copy;
                    }
                }
                DB::table('dcs_doc_revision')->where('dcn_id', $dcnId)->delete();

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
                        $revPath = RegisterPersistHelper::resolveRevisionScannedCopyPath($request, $i, $uploadedFiles, $allowedRevPaths);
                        $revRow = array_merge([
                            'dcn_id' => $dcnId,
                            'title' => $title,
                            'document_no' => $docNo,
                            'effectivity_date' => $request->effectiveDate[$i] ?? null,
                            'revision_no' => $request->revisionNo[$i] ?? null,
                            'created_at' => $now,
                        ], RegisterPersistHelper::dcsScanFields('dcs_doc_revision', 'scanned_copy', $revPath));
                        if ($revisionHasPurpose) {
                            $revRow['brief_purpose'] = $request->revisionPurpose[$i] ?? null;
                        }
                        $revRows[] = $revRow;
                    }
                    RegisterPersistHelper::insertRows('dcs_doc_revision', $revRows);
                }
            }

            $subType = RegisterPersistHelper::dcsDocType($docRequest->sub_type_id);
            $isSyllabi = RegisterPersistHelper::isSyllabiLikeSubTypeRow($subType);

            if (in_array(3, $checkedChecklists, true) && !$isSyllabi) {
                $masterlist = DB::table('dcs_masterlist_registration')->where('request_id', $requestId)->first();
                $masterlistFile = $masterlist ? $masterlist->scanned_masterlist : null;
                if ($request->hasFile('uploadScannedCopy')) {
                    StampBackupService::invalidate($requestId, 'masterlist');
                    if ($masterlistFile) {
                        $filesToDelete[] = $masterlistFile;
                    }
                    $masterlistFile = self::storeDcsScanUpload(
                        $request->file('uploadScannedCopy'),
                        $uploadedFiles,
                        'masterlist',
                        RegisterPersistHelper::buildScanBasename($request, 'DOC', $request->input('masterlistEffectivityDate')),
                        RegisterPersistHelper::dccContextFromRequest($request, 'masterlist', ! $saveAsDraft)
                    );
                } elseif ($masterlistFile) {
                    // Rename after commit — see syncMasterlistScanNameAfterCommit()
                }
                $masterlistTimeSpent = null;
                if ($request->filled('masterlistTimeSpent') && is_numeric($request->masterlistTimeSpent) && $request->masterlistTimeSpent >= 0) {
                    $masterlistTimeSpent = intval($request->masterlistTimeSpent);
                }
                $originator = RegisterPersistHelper::resolveOriginator($request->masterlistOriginator);
                $masterlistData = [
                    'doc_type_id' => $docTypeId,
                    'doc_no' => $request->masterlistDocNo,
                    'doc_receipt_date' => $request->masterlistReceiptDate,
                    'doc_receipt_time' => $request->masterlistReceiptTime,
                    'doc_registered_date' => $request->masterlistRegisteredDate,
                    'doc_registered_time' => $request->masterlistRegisteredTime,
                    'time_spent' => $masterlistTimeSpent,
                    'doc_title' => RegisterPersistHelper::syncedDocTitle($request) ?: $request->masterlistDocTitle,
                    'effectivity_date' => $request->masterlistEffectivityDate,
                    'revise_no' => RegisterPersistHelper::resolveReviseNo($request, $masterlist?->revise_no),
                    'no_pages' => $request->masterlistNoOfPages,
                    'deadline' => RegisterPersistHelper::masterlistDeadlineValue($request),
                    'updated_at' => $now,
                ];
                $masterlistData = array_merge(
                    $masterlistData,
                    RegisterPersistHelper::dcsScanFields('dcs_masterlist_registration', 'scanned_masterlist', $masterlistFile)
                );
                if ($request->hasFile('uploadScannedCopy')) {
                    RegisterPersistHelper::applyMasterlistOriginalName($masterlistData, $request);
                }
                if (Schema::hasColumn('dcs_masterlist_registration', 'originator_id')) {
                    $masterlistData['originator_id'] = $originator['originator_id'];
                }
                if (Schema::hasColumn('dcs_masterlist_registration', 'originator_name')) {
                    $masterlistData['originator_name'] = $originator['originator_name'];
                }
                if (Schema::hasColumn('dcs_masterlist_registration', 'masterlist_note')) {
                    $mlNote = trim((string) $request->input('masterlistNote', ''));
                    $masterlistData['masterlist_note'] = $mlNote !== '' ? mb_substr($mlNote, 0, 255) : null;
                }
                if (Schema::hasColumn('dcs_masterlist_registration', 'originator_account_id')) {
                    $masterlistData['originator_account_id'] = RegisterQueryHelper::resolveOriginatorAccountIdForName($originator['originator_name']);
                }
                $keywordVal = $request->keywords ?? $request->briefPurpose;
                if (Schema::hasColumn('dcs_masterlist_registration', 'keywords')) {
                    $masterlistData['keywords'] = $keywordVal;
                }
                if (Schema::hasColumn('dcs_masterlist_registration', 'masterlist_note')) {
                    $mlNote = trim((string) $request->input('masterlistNote', ''));
                    $masterlistData['masterlist_note'] = $mlNote !== '' ? mb_substr($mlNote, 0, 255) : null;
                }
                if (RegisterQueryHelper::supportsRevisionStatus()) {
                    $masterlistData['revision_status'] = $saveAsDraft ? 'obsolete' : 'latest';
                }
                RegisterPersistHelper::applyAllowsRevisionToMasterlistRow(
                    $masterlistData,
                    $allowsRevision && ! $rowStaysSeparate
                );
                if (Schema::hasColumn('dcs_masterlist_registration', 'revised_from_doc_no')) {
                    $newDocNo = trim((string) ($request->masterlistDocNo ?? ''));
                    $dcnFrom = RegisterQueryHelper::primaryDcnRevisionDocNo($requestId);
                    if ($previousDocNo && $newDocNo !== '' && strcasecmp($previousDocNo, $newDocNo) !== 0) {
                        $existingFrom = trim((string) ($masterlist->revised_from_doc_no ?? ''));
                        if ($existingFrom !== ''
                            && strcasecmp($existingFrom, $previousDocNo) !== 0
                            && strcasecmp($existingFrom, $newDocNo) !== 0) {
                            // Multi-step renumber: keep the original lineage anchor (not the last hop).
                            $masterlistData['revised_from_doc_no'] = $existingFrom;
                        } elseif ($dcnFrom !== null && strcasecmp($dcnFrom, $newDocNo) !== 0) {
                            $masterlistData['revised_from_doc_no'] = $dcnFrom;
                        } else {
                            $masterlistData['revised_from_doc_no'] = $previousDocNo;
                        }
                    } elseif ($masterlist && ! empty($masterlist->revised_from_doc_no)) {
                        // Keep existing lineage when doc no unchanged (do not inherit from unrelated rows).
                        $masterlistData['revised_from_doc_no'] = $masterlist->revised_from_doc_no;
                    } elseif ($dcnFrom !== null && strcasecmp($dcnFrom, $newDocNo) !== 0) {
                        $masterlistData['revised_from_doc_no'] = $dcnFrom;
                    } elseif (! $rowStaysSeparate && ($versionIsRevised || $versionIsRecur)) {
                        // Only Revised/Recur may inherit revised_from from a same-number peer.
                        $inherited = RegisterPersistHelper::resolveRevisedFromDocNo(
                            $request,
                            $newDocNo !== '' ? $newDocNo : (string) ($masterlist->doc_no ?? ''),
                            (int) $docTypeId,
                            $docRequest->sub_type_id ? (int) $docRequest->sub_type_id : null
                        );
                        if ($inherited) {
                            $masterlistData['revised_from_doc_no'] = $inherited;
                        }
                    }
                }
                if ($versionIsRecur) {
                    RegisterPersistHelper::applyRecurRevisedFrom($masterlistData, $request, 'recurring');
                }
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
                RegisterPersistHelper::saveOriginsFromOfficeIds($masterlistId, $request->input('masterlistOfficeIds', []));
                $relatedIds = array_filter(array_map('intval', $request->input('relatedDocumentIds', [])));
                RegisterPersistHelper::saveRelatedDocumentIds($masterlistId, $relatedIds);
                RegisterPersistHelper::syncMasterlistOriginators((int) $masterlistId, $request->masterlistOriginator);
                RegisterPersistHelper::syncMasterlistKeywords((int) $masterlistId, $keywordVal);
            }

            if (!$isSyllabi) {
                self::invalidateSyllabiStamps($requestId);
                self::queueSyllabiFiles($requestId, $filesToDelete);
                DB::table('dcs_syllabi')->where('request_id', $requestId)->delete();
            }

            if ($isSyllabi && in_array(3, $checkedChecklists, true)) {
                $totalPages = 0;
                if ($request->has('syllabiNoPages')) {
                    $totalPages = array_sum(array_filter($request->syllabiNoPages, fn ($p) => is_numeric($p) && $p > 0));
                }
                $masterlist = DB::table('dcs_masterlist_registration')->where('request_id', $requestId)->first();
                $masterlistFile = $masterlist ? $masterlist->scanned_masterlist : null;
                if ($request->hasFile('uploadScannedCopy')) {
                    StampBackupService::invalidate($requestId, 'masterlist');
                    if ($masterlistFile) {
                        $filesToDelete[] = $masterlistFile;
                    }
                    $masterlistFile = self::storeDcsScanUpload(
                        $request->file('uploadScannedCopy'),
                        $uploadedFiles,
                        'masterlist',
                        RegisterPersistHelper::buildScanBasename($request, 'DOC', $request->input('masterlistEffectivityDate')),
                        RegisterPersistHelper::dccContextFromRequest($request, 'masterlist', ! $saveAsDraft)
                    );
                } elseif ($masterlistFile) {
                    // Rename after commit — see syncMasterlistScanNameAfterCommit()
                }
                $masterlistTimeSpent = null;
                if ($request->filled('masterlistTimeSpent') && is_numeric($request->masterlistTimeSpent) && $request->masterlistTimeSpent >= 0) {
                    $masterlistTimeSpent = intval($request->masterlistTimeSpent);
                }
                $originator = RegisterPersistHelper::resolveOriginator($request->masterlistOriginator);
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
                    'deadline' => RegisterPersistHelper::masterlistDeadlineValue($request),
                    'revise_no' => RegisterPersistHelper::resolveReviseNo($request, $masterlist?->revise_no),
                    'no_pages' => $totalPages,
                    'updated_at' => $now,
                ];
                $masterlistData = array_merge(
                    $masterlistData,
                    RegisterPersistHelper::dcsScanFields('dcs_masterlist_registration', 'scanned_masterlist', $masterlistFile)
                );
                if ($request->hasFile('uploadScannedCopy')) {
                    RegisterPersistHelper::applyMasterlistOriginalName($masterlistData, $request);
                }
                if (Schema::hasColumn('dcs_masterlist_registration', 'originator_id')) {
                    $masterlistData['originator_id'] = $originator['originator_id'];
                }
                if (Schema::hasColumn('dcs_masterlist_registration', 'originator_name')) {
                    $masterlistData['originator_name'] = $originator['originator_name'];
                }
                if (Schema::hasColumn('dcs_masterlist_registration', 'masterlist_note')) {
                    $mlNote = trim((string) $request->input('masterlistNote', ''));
                    $masterlistData['masterlist_note'] = $mlNote !== '' ? mb_substr($mlNote, 0, 255) : null;
                }
                if (Schema::hasColumn('dcs_masterlist_registration', 'originator_account_id')) {
                    $masterlistData['originator_account_id'] = RegisterQueryHelper::resolveOriginatorAccountIdForName($originator['originator_name']);
                }
                $syllabiKeywordVal = $request->keywords ?? $request->briefPurpose;
                if (Schema::hasColumn('dcs_masterlist_registration', 'keywords')) {
                    $masterlistData['keywords'] = $syllabiKeywordVal;
                }
                if (RegisterQueryHelper::supportsRevisionStatus()) {
                    $masterlistData['revision_status'] = $saveAsDraft ? 'obsolete' : 'latest';
                }
                RegisterPersistHelper::applyAllowsRevisionToMasterlistRow(
                    $masterlistData,
                    $allowsRevision && ! $rowStaysSeparate
                );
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
                RegisterPersistHelper::saveOriginsFromOfficeIds($masterlistId, $request->input('masterlistOfficeIds', []));
                $relatedIds = array_filter(array_map('intval', $request->input('relatedDocumentIds', [])));
                RegisterPersistHelper::saveRelatedDocumentIds($masterlistId, $relatedIds);
                RegisterPersistHelper::syncMasterlistOriginators((int) $masterlistId, $request->masterlistOriginator);
                RegisterPersistHelper::syncMasterlistKeywords((int) $masterlistId, $syllabiKeywordVal);

                $incomingCourseNames = collect((array) $request->input('syllabiCourseName', []))
                    ->map(fn ($name) => trim((string) $name))
                    ->filter()
                    ->values();
                $courseTypeUpdate = trim((string) $request->input('course_type', ''));
                $sharedSyllabiUpdate = \App\Helpers\CourseTypeRules::isSharedType($courseTypeUpdate);
                $hasProgramIds = collect((array) $request->input('program_ids', []))
                    ->contains(fn ($pid) => (int) $pid > 0);
                $replaceSyllabi = $request->filled('college_id')
                    && $request->filled('semester_id')
                    && $request->filled('course_type')
                    && ($sharedSyllabiUpdate || $request->filled('program_id') || $hasProgramIds)
                    && $incomingCourseNames->isNotEmpty();
                if ($replaceSyllabi) {
                    $keepPaths = DB::table('dcs_syllabi as s')
                        ->join('dcs_syllabi_drf as sd', 'sd.syllabi_id', '=', 's.id')
                        ->where('s.request_id', $requestId)
                        ->whereNotNull('sd.scanned_drf')
                        ->pluck('sd.scanned_drf')
                        ->all();
                    self::invalidateSyllabiStamps($requestId);
                    self::queueSyllabiFiles($requestId, $filesToDelete, $keepPaths);
                    DB::table('dcs_syllabi')->where('request_id', $requestId)->delete();
                    RegisterPersistHelper::saveSyllabiRowsFromRequest($requestId, $request, $uploadedFiles, $keepPaths);
                }
            }

            if (in_array(4, $checkedChecklists, true)) {
                $retrieval = DB::table('dcs_document_retrieval')->where('request_id', $requestId)->first();
                $retrievalData = [
                    'updated_at' => $now,
                ];
                if ($retrieval) {
                    DB::table('dcs_document_retrieval')->where('id', $retrieval->id)->update($retrievalData);
                    $retrievalId = $retrieval->id;
                } else {
                    $retrievalId = DB::table('dcs_document_retrieval')->insertGetId(array_merge($retrievalData, [
                        'request_id' => $requestId,
                        'created_by' => $userId,
                        'created_at' => $now,
                    ]));
                }
                DB::table('dcs_retrieval_offices')->where('retrieval_id', $retrievalId)->delete();
                if ($request->has('retrievalOffice')) {
                    $validRetrievalOffices = RegisterPersistHelper::existingOfficeIdSet((array) $request->retrievalOffice);
                    $retrievalHasStatus = Schema::hasColumn('dcs_retrieval_offices', 'retrieval_status');
                    $retrievalHasDate = Schema::hasColumn('dcs_retrieval_offices', 'retrieval_date');
                    $retrievalHasTime = Schema::hasColumn('dcs_retrieval_offices', 'retrieval_time');
                    $retrievalRows = [];
                    foreach ($request->retrievalOffice as $i => $officeId) {
                        $oid = (int) $officeId;
                        if ($oid <= 0 || ! isset($validRetrievalOffices[$oid])) {
                            continue;
                        }
                        $retrievalOfficeRow = [
                            'retrieval_id' => $retrievalId,
                            'office_id' => $oid,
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
                    RegisterPersistHelper::insertRows('dcs_retrieval_offices', $retrievalRows);
                }
            }

            if (in_array(5, $checkedChecklists, true)) {
                $distribution = DB::table('dcs_document_distribution')->where('request_id', $requestId)->first();
                $distFile = $distribution ? $distribution->scanned_distribution : null;
                if ($request->hasFile('scanneddist')) {
                    StampBackupService::invalidate($requestId, 'distribution');
                    if ($distFile) {
                        $filesToDelete[] = $distFile;
                    }
                    $distFile = self::storeDcsScanUpload(
                        $request->file('scanneddist'),
                        $uploadedFiles,
                        'distribution',
                        RegisterPersistHelper::buildScanBasename($request, 'D&R', $request->input('distributionFormDate') ?: $request->input('distributionDate'))
                    );
                }
                $distTimeSpent = null;
                if ($request->filled('distributionTimeSpent') && is_numeric($request->distributionTimeSpent) && $request->distributionTimeSpent >= 0) {
                    $distTimeSpent = intval($request->distributionTimeSpent);
                }
                $distData = array_merge([
                    'doc_distribution_date_actual' => $request->distributionDate,
                    'doc_distribution_time_actual' => $request->distributionTime,
                    'doc_distribution_date_file' => $request->distributionFormDate,
                    'doc_distribution_time_file' => $request->distributionFormTime,
                    'time_spent' => $distTimeSpent,
                    'remarks' => $request->distributionRemarks,
                    'updated_at' => $now,
                ], RegisterPersistHelper::dcsScanFields('dcs_document_distribution', 'scanned_distribution', $distFile));
                if ($distribution) {
                    DB::table('dcs_document_distribution')->where('id', $distribution->id)->update($distData);
                    $distributionId = $distribution->id;
                } else {
                    $distributionId = DB::table('dcs_document_distribution')->insertGetId(array_merge($distData, [
                        'request_id' => $requestId,
                        'created_by' => $userId,
                        'created_at' => $now,
                    ]));
                }
                $previousDistOfficeIds = DB::table('dcs_distribution_offices')
                    ->where('distribution_id', $distributionId)
                    ->pluck('office_id')
                    ->map(fn ($oid) => (int) $oid)
                    ->all();
                RegisterPersistHelper::saveDistributionOffices($distributionId, $request);
                $newDistOfficeIds = array_values(array_unique(array_filter(array_map(
                    'intval',
                    (array) $request->input('distOffice', [])
                ))));
                $addedDistOfficeIds = array_values(array_diff($newDistOfficeIds, $previousDistOfficeIds));
            }

            if ($approvalStatus === 'applicable' && $request->filled('approvalBody')) {
                $approval = DB::table('dcs_approval_records')->where('request_id', $requestId)->first();
                $approvalData = [
                    'approval_body_id' => $request->approvalBody,
                    'approval_date' => $request->approvalDate,
                    'approval_no' => $request->approvalNo,
                ];
                if ($approval) {
                    DB::table('dcs_approval_records')->where('id', $approval->id)->update($approvalData);
                } else {
                    DB::table('dcs_approval_records')->insert(array_merge($approvalData, [
                        'request_id' => $requestId,
                    ]));
                }
            }

            $savedMl = DB::table('dcs_masterlist_registration')->where('request_id', $requestId)->first();
            if ($savedMl && ! $saveAsDraft && $versionIsRecur) {
                RegisterPersistHelper::supersedeLatestForRecur($request, (int) $savedMl->id);
                if (RegisterQueryHelper::supportsRevisionStatus()) {
                    DB::table('dcs_masterlist_registration')
                        ->where('id', (int) $savedMl->id)
                        ->update(['revision_status' => 'latest', 'updated_at' => now()]);
                }
            } elseif ($savedMl && ! $saveAsDraft) {
                if ($rowStaysSeparate) {
                    // Duplicate New copy — stay Latest beside the other registration; do not obsolesce it.
                    if (RegisterQueryHelper::supportsRevisionStatus()) {
                        DB::table('dcs_masterlist_registration')
                            ->where('id', (int) $savedMl->id)
                            ->update(['revision_status' => 'latest', 'updated_at' => now()]);

                        // Heal peers that were wrongly obsolesced when a same-number draft was published.
                        $heal = DB::table('dcs_masterlist_registration')
                            ->where('doc_no', (string) $savedMl->doc_no)
                            ->where('revise_no', (int) ($savedMl->revise_no ?? 0))
                            ->where('doc_type_id', (int) $docRequest->doc_type_id)
                            ->where('id', '!=', (int) $savedMl->id)
                            ->where('revision_status', 'obsolete');
                        if (Schema::hasColumn('dcs_document_requests', 'is_draft')) {
                            $heal->whereNotIn('request_id', function ($q) {
                                $q->select('id')->from('dcs_document_requests')->where('is_draft', true);
                            });
                        }
                        $heal->update(['revision_status' => 'latest', 'updated_at' => now()]);
                    }
                } elseif ($editingObsolete) {
                    // Keep the current tip as latest; do not promote this obsolete row.
                    RegisterPersistHelper::promoteLatestForDoc(
                        (string) $savedMl->doc_no,
                        (int) $docRequest->doc_type_id,
                        $docRequest->sub_type_id ? (int) $docRequest->sub_type_id : null
                    );
                } else {
                    RegisterPersistHelper::syncRevisionStatusForMasterlist((int) $savedMl->id);
                }
                if (! $rowStaysSeparate) {
                    RegisterPersistHelper::obsoleteSelectedRevisionSources(
                        $request,
                        (int) $requestId,
                        trim((string) ($savedMl->doc_no ?? ''))
                    );
                    // Gap-fill / late older rev: keep tip = max revise_no after sources are marked obsolete.
                    RegisterPersistHelper::promoteLatestForDoc(
                        (string) $savedMl->doc_no,
                        (int) $docRequest->doc_type_id,
                        $docRequest->sub_type_id ? (int) $docRequest->sub_type_id : null
                    );
                }
            }

            DB::commit();
            RegisterQueryHelper::bumpDocumentListCache();

            foreach ($filesToDelete as $file) {
                DocumentStorageService::deleteDcsScan($file);
            }

            // Invalidate office intake / syllabi catalog cache immediately so DRF course availability updates right away.
            OfficeIntakeHelper::bumpOfficeInventoryCache();

            // After commit: rename scan to match title (file I/O is not transactional).
            // Skip synchronous Drive rename checks on drafts so draft saves return immediately.
            if (! $saveAsDraft) {
                try {
                    RegisterPersistHelper::syncSavedScanNamesAfterCommit($request, (int) $requestId);
                } catch (\Throwable $e) {
                    Log::warning('Masterlist scan rename after update skipped: '.$e->getMessage());
                }
                if ($isDraftRecord && $savedMl) {
                    try {
                        DocumentStorageService::ensureCorrectLifecyclePlacement((int) $savedMl->id);
                    } catch (\Throwable $e) {
                        Log::warning('Lifecycle placement after publishing draft skipped: '.$e->getMessage());
                    }
                }
            }

            $savedTitle = RegisterPersistHelper::syncedDocTitle($request)
                ?: ($request->input('masterlistDocTitle') ?: $request->input('syllabiDocTitle'));
            try {
                RegisterPersistHelper::syncDrfTitleForRequest((int) $requestId, $savedTitle);
            } catch (\Throwable $e) {
                Log::warning('DRF title sync after update skipped: '.$e->getMessage());
            }

            $publishedFromDraft = $isDraftRecord && ! $saveAsDraft;
            $holdForAppraisal = (string) $request->input('open_appraisal') === '1';
            $mlRevStatus = strtolower(trim((string) ($ml->revision_status ?? 'latest')));
            $isLatestRevision = $mlRevStatus === '' || $mlRevStatus === 'latest';
            $isBackfillDoc = Schema::hasColumn('dcs_document_requests', 'is_historical_backfill')
                && (bool) DB::table('dcs_document_requests')->where('id', $requestId)->value('is_historical_backfill');
            $allowNotify = ! \App\Services\DcsGovernanceService::isClientNotificationsMuted() || ! $isBackfillDoc;
            // On edit, notify ONLY newly added distribution offices (array_diff against previous offices);
            // existing offices and edits without new distribution offices are never re-notified.
            if (! $saveAsDraft && $addedDistOfficeIds !== [] && ! $holdForAppraisal && $isLatestRevision && $allowNotify) {
                $notifyDocNo = trim((string) ($ml->doc_no ?? $docNo ?? ''));
                $notifyTitle = trim((string) $savedTitle);
                $revNo = isset($ml->revise_no) ? (int) $ml->revise_no : null;
                $actorAccountId = (int) (auth()->id() ?? 0);
                $notifyTitleOrNull = $notifyTitle !== '' ? $notifyTitle : null;
                $notifyRequestId = (int) $requestId;
                $bypassMute = ! $isBackfillDoc;
                app()->terminating(function () use ($addedDistOfficeIds, $actorAccountId, $notifyDocNo, $notifyTitleOrNull, $revNo, $notifyRequestId, $bypassMute) {
                    if (! $bypassMute && \App\Services\DcsGovernanceService::isClientNotificationsMuted()) {
                        return;
                    }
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
                    foreach (DcsNotificationService::officeCodesFromIds($addedDistOfficeIds) as $officeCode) {
                        DcsNotificationService::notifyDocumentDistributed(
                            $officeCode,
                            $notifyDocNo,
                            $notifyTitleOrNull,
                            $revNo,
                            $actorAccountId > 0 ? $actorAccountId : null,
                            $bypassMute
                        );
                    }
                });
            }

            $diffSummary = '';
            if (is_array($editHistoryBefore)) {
                $editHistoryAfter = RegisterEditHistoryHelper::snapshot((int) $id);
                if (! $saveAsDraft && ! $publishedFromDraft) {
                    RegisterEditHistoryHelper::record((int) $id, $editHistoryBefore, $editHistoryAfter, 'update');
                }
                $diffSummary = RegisterEditHistoryHelper::summarizeDiff($editHistoryBefore, $editHistoryAfter, 4);
            }

            $updDocNo = trim((string) ($ml->doc_no ?? $docNo ?? ''));
            $updTitle = trim((string) (!empty($savedTitle) ? $savedTitle : ($ml->doc_title ?? '')));
            $updLabel = trim(($updDocNo !== '' ? $updDocNo . ($updTitle !== '' ? ': ' : '') : '') . $updTitle);
            RegisterPersistHelper::logAdminChange(
                ($saveAsDraft
                    ? 'Saved draft'
                    : ($publishedFromDraft ? 'Registered document' : 'Updated document'))
                . ($updLabel !== '' ? ' — ' . $updLabel : '')
                . ($diffSummary !== '' ? ' — Changes: ' . $diffSummary : '')
            );

            \App\Services\DcsAuditService::log(
                $saveAsDraft ? 'register.draft' : ($publishedFromDraft ? 'register.create' : 'register.update'),
                'register',
                (int) $id,
                null,
                ['doc_no' => $ml->doc_no ?? $docNo ?? null, 'is_draft' => $saveAsDraft]
            );

            $pending = OfficeIntakeHelper::pendingRegisterIntake($request);
            $explicit = OfficeIntakeHelper::explicitRegisterIntake($request);
            $explicitMatch = $explicit
                && $pending
                && $explicit['type'] === $pending['type']
                && (int) $explicit['id'] === (int) $pending['id'];
            // Only the form's office_intake_id may link/close — never a leftover Proceed cookie,
            // or opening an unrelated draft would lock Delete on Drafts.
            if ($explicitMatch && $pending && in_array($pending['type'], ['drf', 'dcn'], true) && (int) $pending['id'] > 0) {
                if ($saveAsDraft) {
                    OfficeIntakeHelper::linkIntakeToRegistrationRequest(
                        $pending['type'],
                        (int) $pending['id'],
                        (int) $id
                    );
                } else {
                    // Close on first publish from draft OR when stacking a new office
                    // syllabi request onto an existing registration (edit + intake id).
                    OfficeIntakeHelper::closePendingIntakeForRegistration(
                        $pending['type'],
                        (int) $pending['id'],
                        (int) $id,
                        trim((string) ($ml->doc_no ?? $docNo ?? '')),
                        trim((string) ($savedTitle ?? $ml->doc_title ?? '')) ?: null,
                        null,
                        false,
                        false
                    );
                }
            }

            $formReqId = (int) $request->input('form_request_id', 0);
            if ($saveAsDraft && $formReqId > 0) {
                \App\Helpers\FormLogbookRequestHelper::linkToDraftRegistration($formReqId, (int) $id);
            } elseif (! $saveAsDraft) {
                \App\Helpers\FormLogbookRequestHelper::markCompletedFromRegistration(
                    $formReqId,
                    (int) $id,
                    trim((string) ($ml->doc_no ?? $docNo ?? ''))
                );
            }

            $successMessage = $saveAsDraft
                ? 'Draft saved. Continue anytime from Document Registration → Drafts.'
                : ($publishedFromDraft
                    ? 'Document registered successfully!'
                    : 'Document updated successfully!');

            if ($saveAsDraft && RegisterPersistHelper::isAutosaveRequest($request)) {
                return RegisterPersistHelper::draftAutosaveSuccessResponse((int) $id, $successMessage);
            }

            if ($saveAsDraft) {
                self::collapseDuplicateDrafts((int) $id);
            }

            if ($saveAsDraft && RegisterPersistHelper::isAutosaveRequest($request)) {
                return RegisterPersistHelper::draftAutosaveSuccessResponse((int) $id, $successMessage);
            }

            if ($saveAsDraft) {
                $leaveTo = RegisterPersistHelper::safeDraftLeaveRedirect($request->input('draft_leave_to'));
                if ($leaveTo) {
                    return redirect()->to($leaveTo)->with('success', $successMessage);
                }
            }

            $appraisalRedirect = \App\Services\RdpIntakeService::redirectToAdminAppraisal($request, (int) $id, $successMessage);
            if (! $saveAsDraft && $appraisalRedirect) {
                return $appraisalRedirect;
            }

            // Stay on Edit after a plain save so Generate (distribution) is available.
            return redirect()->route('dcs.register.edit', $id)
                ->with('success', $successMessage);
        } catch (\Throwable $e) {
            DB::rollBack();
            foreach ($uploadedFiles as $file) {
                DocumentStorageService::deleteDcsScan($file);
            }
            $refId = uniqid('err_');
            Log::error("Document update failed [{$refId}]: " . $e->getMessage(), [
                'exception' => $e,
                'request_id' => $id,
            ]);

            if (str_contains($e->getMessage(), 'dcs_ml_doc_no_revise_type_active_unique')) {
                return back()->withInput()->with(
                    'error',
                    'That document number and revision are already registered. Enter a different document number, or choose Register another copy.'
                );
            }

            if (str_contains($e->getMessage(), 'created_by_foreign')
                || str_contains($e->getMessage(), 'updated_by_foreign')) {
                return RegisterPersistHelper::draftErrorResponse(
                    $request,
                    'Could not save because this document still points at a deleted user account. Reload and try again. (ref: ' . $refId . ')',
                    500
                );
            }

            return RegisterPersistHelper::draftErrorResponse(
                $request,
                'Failed to update document. Please try again. (ref: ' . $refId . ')',
                500
            );
        }
    }

    /**
     * Live account table name (sys_account after rename, else legacy account).
     */
    private static function accountTable(): string
    {
        return Schema::hasTable('sys_account') ? 'sys_account' : 'account';
    }

    /**
     * Returns a live sys_account id, preferring $preferred when it still exists.
     */
    private static function resolveValidAccountId(int $preferred = 0): ?int
    {
        $accountTable = self::accountTable();
        if (! Schema::hasTable($accountTable)) {
            return null;
        }
        if ($preferred > 0 && DB::table($accountTable)->where('id', $preferred)->exists()) {
            return $preferred;
        }
        $fallback = (int) (DB::table($accountTable)->orderBy('id')->value('id') ?? 0);

        return $fallback > 0 ? $fallback : null;
    }

    /**
     * Re-points orphaned created_by / updated_by on this request + masterlist
     * so edits do not fail after accounts were removed from sys_account.
     */
    private static function repairOrphanedAccountFks(int $requestId, int $fallbackUserId): void
    {
        if ($requestId < 1) {
            return;
        }
        $fallback = self::resolveValidAccountId($fallbackUserId);
        if (! $fallback) {
            return;
        }
        $accountTable = self::accountTable();

        if (Schema::hasColumn('dcs_document_requests', 'created_by')) {
            $createdBy = (int) (DB::table('dcs_document_requests')->where('id', $requestId)->value('created_by') ?? 0);
            if ($createdBy > 0 && ! DB::table($accountTable)->where('id', $createdBy)->exists()) {
                DB::table('dcs_document_requests')->where('id', $requestId)->update(['created_by' => $fallback]);
            }
        }
        if (Schema::hasColumn('dcs_document_requests', 'updated_by')) {
            $updatedBy = (int) (DB::table('dcs_document_requests')->where('id', $requestId)->value('updated_by') ?? 0);
            if ($updatedBy > 0 && ! DB::table($accountTable)->where('id', $updatedBy)->exists()) {
                DB::table('dcs_document_requests')->where('id', $requestId)->update(['updated_by' => $fallback]);
            }
        }

        if (! Schema::hasColumn('dcs_masterlist_registration', 'created_by')) {
            return;
        }
        $orphanMlIds = DB::table('dcs_masterlist_registration as ml')
            ->where('ml.request_id', $requestId)
            ->whereNotNull('ml.created_by')
            ->whereNotExists(function ($q) use ($accountTable) {
                $q->select(DB::raw(1))
                    ->from($accountTable . ' as a')
                    ->whereColumn('a.id', 'ml.created_by');
            })
            ->pluck('ml.id');
        if ($orphanMlIds->isNotEmpty()) {
            DB::table('dcs_masterlist_registration')
                ->whereIn('id', $orphanMlIds->all())
                ->update(['created_by' => $fallback]);
        }
    }

    // =====================================================================
    // SECTION: SOFT DELETE — move request to Recycle Bin
    // =====================================================================
    
    /**
     * Soft-deletes a registration into the Recycle Bin.
     *
     * DEBUG: deleted doc not in bin → supportsSoftDelete + recycleBinList.
     */
    public static function destroy(int $id, string $reason = ''): RedirectResponse
    {
        if (! RegisterQueryHelper::isDocumentDeleteEnabled()) {
            return self::flashRedirect(
                'dcs.register.update',
                'error',
                'Document delete is disabled. Ask an administrator to enable it in Admin Console → System Settings → Document Control (DCS).'
            );
        }

        if (!RegisterQueryHelper::supportsSoftDelete()) {
            return self::flashRedirect(
                'dcs.register.update',
                'error',
                'Delete requires a pending database migration. Run php artisan migrate.'
            );
        }

        $docRequest = RegisterQueryHelper::findDocumentRequest($id);
        if (! $docRequest) {
            // Already soft-deleted / stale list click — avoid Livewire 404 popout.
            if (RegisterQueryHelper::findTrashedDocumentRequest($id)) {
                return self::flashRedirect(
                    'dcs.register.update',
                    'success',
                    'That document is already in the Recycle Bin.'
                );
            }

            return self::flashRedirect(
                'dcs.register.update',
                'error',
                'That document could not be found. It may have already been deleted — refresh the list and try again.'
            );
        }
        RegisterQueryHelper::assertCanAccessRequest($id);

        $isDraft = RegisterQueryHelper::supportsDrafts() && ! empty($docRequest->is_draft);
        $listRoute = $isDraft ? 'dcs.register.drafts' : 'dcs.register.update';

        $reason = strip_tags(html_entity_decode((string) $reason, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $reason = trim(preg_replace('/\s+/u', ' ', str_replace("\0", '', $reason)) ?? '');
        $reason = mb_substr($reason, 0, 1000);
        if ($reason === '' || mb_strlen($reason) < 5) {
            return self::flashRedirect(
                $listRoute,
                'error',
                'A delete reason is required (at least 5 characters).'
            );
        }
        if (mb_strlen($reason) > 1000) {
            return self::flashRedirect(
                $listRoute,
                'error',
                'Delete reason must be 1000 characters or fewer.'
            );
        }

        $ml = DB::table('dcs_masterlist_registration')->where('request_id', $id)->first();
        $mlStatus = strtolower(trim((string) ($ml->revision_status ?? 'latest')));
        // Drafts use is_draft + obsolete status (DCS has no "archived" status).
        if (
            ! $isDraft
            && $ml
            && $ml->doc_no
            && RegisterQueryHelper::supportsRevisionStatus()
            && $mlStatus !== 'latest'
        ) {
            return self::flashRedirect(
                $listRoute,
                'error',
                'Only the latest revision can be deleted.'
            );
        }

        $promoteDocNo = $isDraft ? null : ($ml?->doc_no ?? null);
        $promoteTypeId = (int) $docRequest->doc_type_id;
        $promoteSubTypeId = $docRequest->sub_type_id ? (int) $docRequest->sub_type_id : null;

        DB::beginTransaction();
        try {
            $now = now();
            $update = ['deleted_at' => $now, 'updated_at' => $now];
            if (Schema::hasColumn('dcs_document_requests', 'deleted_by')) {
                $update['deleted_by'] = auth()->id();
            }
            if (Schema::hasColumn('dcs_document_requests', 'deleted_reason')) {
                $update['deleted_reason'] = $reason;
            }
            DB::table('dcs_document_requests')->where('id', $id)->update($update);

            // Soft-delete tip → obsolete, then promote the previous live revision to latest.
            if ($ml && RegisterQueryHelper::supportsRevisionStatus()) {
                DB::table('dcs_masterlist_registration')
                    ->where('id', $ml->id)
                    ->update(['revision_status' => 'obsolete', 'updated_at' => $now]);
            }

            if ($promoteDocNo) {
                // Fast path: tip re-home only — full family file moves made soft-delete feel stuck.
                RegisterPersistHelper::promoteLatestForDoc($promoteDocNo, $promoteTypeId, $promoteSubTypeId, false);
                RegisterQueryHelper::healRevisedFromFromDcnForActiveFamily(
                    $promoteDocNo,
                    $promoteTypeId,
                    $promoteSubTypeId
                );
            }

            DB::commit();
            RegisterQueryHelper::bumpDocumentListCache();

            RegisterPersistHelper::logAdminChange(
                ($isDraft ? 'Deleted draft' : 'Deleted document')
                . (!empty($ml->doc_no) || !empty($ml->doc_title)
                    ? ' — ' . trim((!empty($ml->doc_no) ? $ml->doc_no . (!empty($ml->doc_title) ? ': ' : '') : '') . (string) ($ml->doc_title ?? ''))
                    : '')
                . ' (Reason: ' . $reason . ')'
            );
            \App\Services\DcsAuditService::log(
                $isDraft ? 'draft.delete' : 'document.delete',
                'register',
                $id,
                null,
                [
                    'doc_no' => $ml->doc_no ?? null,
                    'doc_title' => $ml->doc_title ?? null,
                    'is_draft' => $isDraft,
                    'reason' => $reason,
                ]
            );

            return self::flashRedirect(
                $listRoute,
                'success',
                $isDraft
                    ? 'Draft moved to the Admin Console Recycle Bin.'
                    : 'Document moved to the Admin Console Recycle Bin.'
            );
        } catch (\Throwable $e) {
            DB::rollBack();
            $refId = uniqid('err_');
            Log::error("Document delete failed [{$refId}]: " . $e->getMessage());

            return self::flashRedirect(
                $listRoute,
                'error',
                'Failed to delete document. Please try again. (ref: ' . $refId . ')'
            );
        }
    }

    // =====================================================================
    // SECTION: RESTORE — bring a soft-deleted request back
    // =====================================================================
    
    /**
     * Restores a soft-deleted registration from the Recycle Bin.
     *
     * DEBUG: restore fails / wrong status → this method.
     */
    public static function restore(int $id): RedirectResponse
    {
        $docRequest = RegisterQueryHelper::findTrashedDocumentRequest($id);
        abort_unless($docRequest, 404);
        if (! RegisterQueryHelper::canAccessAdminRecycleBin()) {
            RegisterQueryHelper::assertCanAccessRequest($id);
        }

        $ml = DB::table('dcs_masterlist_registration')->where('request_id', $id)->first();

        if ($ml && trim((string) ($ml->doc_no ?? '')) !== '') {
            $conflict = DB::table('dcs_masterlist_registration as ml')
                ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                ->where('ml.doc_no', $ml->doc_no)
                ->where('ml.revise_no', $ml->revise_no)
                ->where('ml.doc_type_id', $ml->doc_type_id)
                ->where('ml.id', '!=', $ml->id);
            RegisterQueryHelper::applyLiveRevisionStatuses($conflict, 'ml');
            RegisterQueryHelper::applyNotDeleted($conflict, 'dr');

            if ($conflict->exists()) {
                return self::flashRedirect(
                    'admin.recycle-bin',
                    'error',
                    'Cannot restore document number "' . $ml->doc_no . '" (Rev ' . (int) $ml->revise_no
                        . '): it was already registered by a new document. Delete or renumber the active document first, then try restoring again.'
                );
            }
        }

        $now = now();
        $update = ['deleted_at' => null, 'updated_at' => $now];
        if (Schema::hasColumn('dcs_document_requests', 'deleted_by')) {
            $update['deleted_by'] = null;
        }
        if (Schema::hasColumn('dcs_document_requests', 'deleted_reason')) {
            $update['deleted_reason'] = null;
        }
        DB::table('dcs_document_requests')->where('id', $id)->update($update);

        if ($ml && RegisterQueryHelper::supportsRevisionStatus()) {
            // Heal any legacy "archived" rows, then recompute latest/obsolete.
            $status = strtolower(trim((string) ($ml->revision_status ?? '')));
            if ($status === 'archived' || $status === '') {
                DB::table('dcs_masterlist_registration')
                    ->where('id', $ml->id)
                    ->update(['revision_status' => 'obsolete', 'updated_at' => $now]);
            }
        }
        if ($ml) {
            RegisterPersistHelper::syncRevisionStatusForMasterlist((int) $ml->id);
        }

        RegisterQueryHelper::bumpDocumentListCache();
        $restoredLabel = trim(
            (!empty($ml->doc_no) ? $ml->doc_no . (!empty($ml->doc_title) ? ': ' : '') : '')
            . (string) ($ml->doc_title ?? '')
        );
        RegisterPersistHelper::logAdminChange(
            'Restored document'
            . ($restoredLabel !== '' ? ' — ' . $restoredLabel : '')
        );
        \App\Services\DcsAuditService::log(
            'document.restore',
            'recycle_bin',
            $id,
            null,
            [
                'doc_no' => $ml->doc_no ?? null,
                'doc_title' => $ml->doc_title ?? null,
                'rev_no' => isset($ml->revise_no) ? (int) $ml->revise_no : null,
            ]
        );

        return self::flashRedirect(
            'admin.recycle-bin',
            'success',
            'Document restored from Recycle Bin successfully.'
        );
    }

    // =====================================================================
    // SECTION: DRAFT CLEANUP — permanent draft delete + collapse duplicates
    // =====================================================================

    /**
     * Permanently deletes a draft registration and purges its linked files/rows.
     * Refuses registered documents and office-intake-linked drafts.
     */
    public static function destroyDraftPermanently(int $id, bool $redirect = true): ?RedirectResponse
    {
        $docRequest = RegisterQueryHelper::findDocumentRequest($id);
        if (! $docRequest) {
            if (! $redirect) {
                return null;
            }
            abort(404);
        }

        RegisterQueryHelper::assertCanAccessRequest($id);

        $isDraft = RegisterQueryHelper::supportsDrafts() && ! empty($docRequest->is_draft);
        if (! $isDraft) {
            if (! $redirect) {
                return null;
            }

            return self::flashRedirect(
                'dcs.register.drafts',
                'error',
                'Only drafts can be permanently deleted here. Registered documents stay in Update and use the Recycle Bin.'
            );
        }

        if (OfficeIntakeHelper::requestIsLinkedToOfficeIntake($id)) {
            if (! $redirect) {
                return null;
            }

            return self::flashRedirect(
                'dcs.register.drafts',
                'error',
                'This draft came from an office request and cannot be deleted. Finalize or continue registration instead.'
            );
        }

        $ml = DB::table('dcs_masterlist_registration')->where('request_id', $id)->first();

        DB::beginTransaction();
        try {
            $filesToDelete = self::purgeRequestRecords($id);
            DB::commit();
            RegisterQueryHelper::bumpDocumentListCache();
            StampBackupService::pruneOrphans();
            foreach ($filesToDelete as $file) {
                DocumentStorageService::deleteDcsScan($file);
            }

            RegisterPersistHelper::logAdminChange(
                'Permanently deleted draft #' . $id
                . (! empty($ml->doc_no) ? ' — ' . $ml->doc_no : '')
                . (! empty($ml->doc_title) ? ': ' . $ml->doc_title : '')
            );

            if (! $redirect) {
                return null;
            }

            return self::flashRedirect(
                'dcs.register.drafts',
                'success',
                'Draft permanently deleted. The registered document was not changed.'
            );
        } catch (\Throwable $e) {
            DB::rollBack();
            $refId = uniqid('err_');
            Log::error("Draft permanent deletion failed [{$refId}]: " . $e->getMessage());

            if (! $redirect) {
                throw $e;
            }

            return self::flashRedirect(
                'dcs.register.drafts',
                'error',
                'Failed to delete draft. Please try again. (ref: ' . $refId . ')'
            );
        }
    }

    /**
     * Keep one draft per document number + type. Older copies are permanently removed.
     *
     * DEBUG: duplicate blocked or slipped through → check here.
     */
    public static function collapseDuplicateDrafts(?int $keepRequestId = null): void
    {
        if (! RegisterQueryHelper::supportsDrafts()) {
            return;
        }

        $draftIds = RegisterQueryHelper::draftRequestIds();
        if ($draftIds === []) {
            return;
        }

        $rows = DB::table('dcs_document_requests as dr')
            ->join('dcs_masterlist_registration as ml', 'ml.request_id', '=', 'dr.id')
            ->whereIn('dr.id', $draftIds)
            ->whereNotNull('ml.doc_no')
            ->where('ml.doc_no', '!=', '')
            ->get(['dr.id', 'dr.doc_type_id', 'dr.sub_type_id', 'dr.updated_at', 'ml.doc_no']);

        $contextSelect = [
            's.request_id',
            DB::raw('MIN(s.college_id) as college_id'),
            DB::raw('MIN(s.program_id) as program_id'),
            DB::raw('MIN(s.semester_id) as semester_id'),
            DB::raw('MIN(s.school_year_id) as school_year_id'),
        ];
        $contextSelect[] = Schema::hasColumn('dcs_program_courses', 'course_type')
            ? DB::raw('MIN(pc.course_type) as course_type')
            : DB::raw("'' as course_type");
        $contextByRequest = DB::table('dcs_syllabi as s')
            ->leftJoin('dcs_program_courses as pc', 'pc.id', '=', 's.course_id')
            ->whereIn('s.request_id', $draftIds)
            ->groupBy('s.request_id')
            ->select($contextSelect)
            ->get()
            ->keyBy(fn ($row) => (int) $row->request_id);

        $groups = [];
        foreach ($rows as $row) {
            $ctx = $contextByRequest[(int) $row->id] ?? null;
            $key = strtolower(trim((string) $row->doc_no))
                . '|' . (int) $row->doc_type_id
                . '|' . (int) ($row->sub_type_id ?? 0);
            if ($ctx && (int) ($ctx->college_id ?? 0) > 0) {
                $key .= '|' . (int) $ctx->college_id
                    . '|' . (int) $ctx->program_id
                    . '|' . strtolower(trim((string) ($ctx->course_type ?? '')))
                    . '|' . (int) $ctx->semester_id
                    . '|' . (int) $ctx->school_year_id;
            }
            $groups[$key][] = $row;
        }

        foreach ($groups as $group) {
            if (count($group) < 2) {
                continue;
            }
            usort($group, static function ($a, $b) {
                $cmp = strcmp((string) ($b->updated_at ?? ''), (string) ($a->updated_at ?? ''));

                return $cmp !== 0 ? $cmp : ((int) $b->id <=> (int) $a->id);
            });
            if ($keepRequestId) {
                foreach ($group as $i => $row) {
                    if ((int) $row->id === $keepRequestId) {
                        $keep = $row;
                        unset($group[$i]);
                        array_unshift($group, $keep);
                        $group = array_values($group);
                        break;
                    }
                }
            }
            for ($i = 1, $n = count($group); $i < $n; $i++) {
                if ($keepRequestId && (int) $group[$i]->id === $keepRequestId) {
                    continue;
                }
                try {
                    self::destroyDraftPermanently((int) $group[$i]->id, false);
                } catch (\Throwable $e) {
                    Log::warning('Failed to collapse duplicate draft #' . $group[$i]->id . ': ' . $e->getMessage());
                }
            }
        }
    }

    // =====================================================================
    // SECTION: PERMANENT DESTROY & PURGE — hard delete + expired bin purge
    // =====================================================================

    /**
     * Permanently deletes a recycled registration and its related files/rows.
     *
     * DEBUG: permanent delete blocked → canPermanentlyDeleteDcsDocuments.
     */
    public static function permanentDestroy(int $id, bool $redirect = true): ?RedirectResponse
    {
        if ($redirect) {
            abort_unless(
                RegisterQueryHelper::canPermanentlyDeleteDcsDocuments(),
                403,
                'Only the HEAD Admin of DCS can permanently delete documents.'
            );
        }

        $docRequest = RegisterQueryHelper::findTrashedDocumentRequest($id);
        if (!$docRequest) {
            if (!$redirect) {
                return null;
            }
            abort(404);
        }

        $mlSnapshot = DB::table('dcs_masterlist_registration')
            ->where('request_id', $id)
            ->first(['doc_no', 'doc_title', 'revise_no']);

        DB::beginTransaction();
        try {
            $filesToDelete = self::purgeRequestRecords($id);
            DB::commit();
            RegisterQueryHelper::bumpDocumentListCache();
            StampBackupService::pruneOrphans();

            foreach ($filesToDelete as $file) {
                DocumentStorageService::deleteDcsScan($file);
            }

            \App\Services\DcsAuditService::log(
                'document.purge',
                'recycle_bin',
                $id,
                null,
                [
                    'doc_no' => $mlSnapshot->doc_no ?? null,
                    'doc_title' => $mlSnapshot->doc_title ?? null,
                    'rev_no' => isset($mlSnapshot->revise_no) ? (int) $mlSnapshot->revise_no : null,
                    'files_deleted' => count($filesToDelete),
                ],
                'Permanently deleted document'
                    . (!empty($mlSnapshot->doc_no) || !empty($mlSnapshot->doc_title)
                        ? ' — ' . trim((!empty($mlSnapshot->doc_no) ? $mlSnapshot->doc_no . (!empty($mlSnapshot->doc_title) ? ': ' : '') : '') . (string) ($mlSnapshot->doc_title ?? ''))
                        : '')
            );

            if (!$redirect) {
                return null;
            }

            return self::flashRedirect(
                'admin.recycle-bin',
                'success',
                'Document permanently deleted.'
            );
        } catch (\Throwable $e) {
            DB::rollBack();
            $refId = uniqid('err_');
            Log::error("Document permanent deletion failed [{$refId}]: " . $e->getMessage());

            if (!$redirect) {
                throw $e;
            }

            return self::flashRedirect(
                'admin.recycle-bin',
                'error',
                'Failed to permanently delete document. Please try again. (ref: ' . $refId . ')'
            );
        }
    }

    /**
     * Removes or clears data for purge request records.
     */
    private static function purgeRequestRecords(int $id): array
    {
        $filesToDelete = [];

        $drf = DB::table('dcs_document_request_form')->where('request_id', $id)->first();
        if ($drf) {
            if ($drf->scanned_drf) {
                $filesToDelete[] = $drf->scanned_drf;
            }
            DB::table('dcs_drf_offices')->where('document_request_form_id', $drf->id)->delete();
            DB::table('dcs_document_request_form')->where('id', $drf->id)->delete();
        }

        $dcn = DB::table('dcs_document_change_notice')->where('request_id', $id)->first();
        if ($dcn) {
            if ($dcn->scanned_dcn) {
                $filesToDelete[] = $dcn->scanned_dcn;
            }
            foreach (DB::table('dcs_doc_revision')->where('dcn_id', $dcn->id)->get() as $rev) {
                if ($rev->scanned_copy) {
                    $filesToDelete[] = $rev->scanned_copy;
                }
            }
            DB::table('dcs_doc_revision')->where('dcn_id', $dcn->id)->delete();
            if (Schema::hasTable('dcs_dcn_offices')) {
                DB::table('dcs_dcn_offices')->where('dcn_id', $dcn->id)->delete();
            }
            DB::table('dcs_document_change_notice')->where('id', $dcn->id)->delete();
        }

        $masterlist = DB::table('dcs_masterlist_registration')->where('request_id', $id)->first();
        if ($masterlist) {
            if ($masterlist->scanned_masterlist) {
                $filesToDelete[] = $masterlist->scanned_masterlist;
            }
            DB::table('dcs_masterlist_source_offices')->where('masterlist_id', $masterlist->id)->delete();
            DB::table('dcs_masterlist_related_docs')
                ->where(function ($q) use ($masterlist) {
                    $q->where('masterlist_id', $masterlist->id)
                        ->orWhere('related_doc_id', $masterlist->id);
                })
                ->delete();
            // Originators / keywords cascade in schema, but clear explicitly for non-cascade DBs.
            if (Schema::hasTable('dcs_masterlist_originators')) {
                DB::table('dcs_masterlist_originators')->where('masterlist_id', $masterlist->id)->delete();
            }
            if (Schema::hasTable('dcs_masterlist_keywords')) {
                DB::table('dcs_masterlist_keywords')->where('masterlist_id', $masterlist->id)->delete();
            }
            // Random-check items use restrictOnDelete so history is not auto-wiped —
            // permanent recycle-bin delete must remove those links first.
            if (Schema::hasTable('dcs_random_check_items')) {
                DB::table('dcs_random_check_items')->where('masterlist_id', $masterlist->id)->delete();
            }
            if (Schema::hasTable('dcs_office_intake_drf') && Schema::hasColumn('dcs_office_intake_drf', 'previous_masterlist_id')) {
                DB::table('dcs_office_intake_drf')
                    ->where('previous_masterlist_id', $masterlist->id)
                    ->update(['previous_masterlist_id' => null]);
            }
            DB::table('dcs_masterlist_registration')->where('id', $masterlist->id)->delete();
        }

        self::queueSyllabiFiles($id, $filesToDelete);
        self::invalidateSyllabiStamps($id);
        $sylIds = DB::table('dcs_syllabi')->where('request_id', $id)->pluck('id');
        if ($sylIds->isNotEmpty()) {
            DB::table('dcs_syllabi_drf')->whereIn('syllabi_id', $sylIds)->delete();
        }
        DB::table('dcs_syllabi')->where('request_id', $id)->delete();

        $retrieval = DB::table('dcs_document_retrieval')->where('request_id', $id)->first();
        if ($retrieval) {
            DB::table('dcs_retrieval_offices')->where('retrieval_id', $retrieval->id)->delete();
            DB::table('dcs_document_retrieval')->where('id', $retrieval->id)->delete();
        }

        $distribution = DB::table('dcs_document_distribution')->where('request_id', $id)->first();
        if ($distribution) {
            if ($distribution->scanned_distribution) {
                $filesToDelete[] = $distribution->scanned_distribution;
            }
            DB::table('dcs_distribution_offices')->where('distribution_id', $distribution->id)->delete();
            DB::table('dcs_document_distribution')->where('id', $distribution->id)->delete();
        }

        DB::table('dcs_approval_records')->where('request_id', $id)->delete();
        DB::table('dcs_opcr_ratings')->where('request_id', $id)->delete();
        if (Schema::hasTable('dcs_document_stamps')) {
            DB::table('dcs_document_stamps')->where('document_request_id', $id)->delete();
        }
        DB::table('dcs_document_requests')->where('id', $id)->delete();

        return $filesToDelete;
    }

    /**
     * Removes Recycle Bin rows older than the retention period.
     */
    public static function purgeExpiredRecycleBin(): int
    {
        if (!RegisterQueryHelper::supportsSoftDelete()) {
            return 0;
        }

        $cutoff = now()->subYears(RegisterQueryHelper::RECYCLE_BIN_RETENTION_YEARS);
        $ids = DB::table('dcs_document_requests')
            ->whereNotNull('deleted_at')
            ->where('deleted_at', '<=', $cutoff)
            ->pluck('id');

        $purged = 0;
        foreach ($ids as $id) {
            try {
                self::permanentDestroy((int) $id, false);
                $purged++;
            } catch (\Throwable $e) {
                Log::error('Recycle Bin purge failed for request #' . $id . ': ' . $e->getMessage());
            }
        }

        return $purged;
    }

    /**
     * Helper used for queue syllabi files.
     */
    private static function queueSyllabiFiles(int $requestId, array &$filesToDelete, array $keepPaths = []): void
    {
        $old = DB::table('dcs_syllabi')->where('request_id', $requestId)->get();
        foreach ($old as $syl) {
            foreach (DB::table('dcs_syllabi_drf')->where('syllabi_id', $syl->id)->get() as $sd) {
                if ($sd->scanned_drf && !in_array($sd->scanned_drf, $keepPaths, true)) {
                    $filesToDelete[] = $sd->scanned_drf;
                }
            }
        }
    }

    /**
     * Helper used for invalidate syllabi stamps.
     */
    private static function invalidateSyllabiStamps(int $requestId): void
    {
        $ids = DB::table('dcs_syllabi_drf as sd')
            ->join('dcs_syllabi as s', 's.id', '=', 'sd.syllabi_id')
            ->where('s.request_id', $requestId)
            ->pluck('sd.id');

        foreach ($ids as $id) {
            StampBackupService::invalidate($requestId, 'syllabi_drf_' . $id);
        }
    }
}
