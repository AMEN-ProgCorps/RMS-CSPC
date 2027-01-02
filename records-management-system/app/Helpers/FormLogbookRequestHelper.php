<?php

namespace App\Helpers;

use App\Services\DcsGovernanceService;
use App\Services\DcsNotificationService;
use App\Services\DocumentStorageService;
use App\Services\RateLimiterService;
use App\Support\DcsUploadGuard;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Backend workflow for Office Intake "Form & Logbook Registration Requests".
 * Digital-only workflow (no print template / no print-and-sign handoff):
 * Office submits Proposed Title, Proposed Effectivity Date, Revision No., Purpose, and Template Link;
 * Document Controller reviews the template link, can send remarks back to the office for revision,
 * or approve / mark completed.
 */
class FormLogbookRequestHelper
{
    public const TABLE = 'dcs_form_logbook_requests';

    public const LOGS_TABLE = 'dcs_form_logbook_request_logs';

    public static function tableReady(): bool
    {
        return Schema::hasTable(self::TABLE);
    }

    public static function ensureRequestLetterColumns(): bool
    {
        if (! self::tableReady()) {
            return false;
        }
        if (Schema::hasColumn(self::TABLE, 'request_letter_path')
            && Schema::hasColumn(self::TABLE, 'request_letter_original_name')
        ) {
            return true;
        }
        try {
            Schema::table(self::TABLE, function ($table) {
                if (! Schema::hasColumn(self::TABLE, 'request_letter_path')) {
                    $table->string('request_letter_path', 512)->nullable();
                }
                if (! Schema::hasColumn(self::TABLE, 'request_letter_original_name')) {
                    $table->string('request_letter_original_name', 255)->nullable();
                }
            });
        } catch (\Throwable) {
            // Non-fatal
        }

        return Schema::hasColumn(self::TABLE, 'request_letter_path');
    }

    /**
     * Validate & store an optional Request Letter PDF when enabled in Admin Console.
     *
     * @return array{path: string, original_name: string}|null
     */
    private static function storeOptionalRequestLetter(Request $request): ?array
    {
        if (! DcsGovernanceService::isFormRequestLetterUploadEnabled()) {
            return null;
        }
        if (! $request->hasFile('requestLetter')) {
            return null;
        }
        $file = $request->file('requestLetter');
        if (! ($file instanceof UploadedFile)) {
            return null;
        }

        $maxMb = max(1, min(100, (int) (DcsGovernanceService::config()['pdf_max_mb'] ?? 25)));
        $problem = DcsUploadGuard::pdfProblem($file, $maxMb * 1024);
        if ($problem !== null) {
            throw ValidationException::withMessages(['requestLetter' => $problem]);
        }

        $originalName = trim((string) ($file->getClientOriginalName() ?: 'request_letter.pdf'));
        $originalName = mb_substr($originalName, 0, 240);
        $safeBase = Str::slug(pathinfo($originalName, PATHINFO_FILENAME), '_');
        if ($safeBase === '') {
            $safeBase = 'request_letter';
        }
        $safeBase = substr($safeBase, 0, 80);

        $year = now('Asia/Manila')->format('Y');
        $date = now('Asia/Manila')->format('Y-m-d');
        $filename = "{$date}_REQ_LETTER_" . strtoupper(Str::random(6)) . "_{$safeBase}.pdf";
        $relativePath = "DCS/DCC_ECOPY/DCC_FORM_REQUEST_LETTERS/{$year}/{$filename}";

        $localRel = DocumentStorageService::localUploadsPath($relativePath);
        $contents = file_get_contents($file->getRealPath());
        Storage::disk('local')->put($localRel, (string) $contents);

        return [
            'path' => $relativePath,
            'original_name' => $originalName,
        ];
    }

    private static function deleteRequestLetterFile(?string $relativePath): void
    {
        $clean = ltrim(str_replace('\\', '/', trim((string) $relativePath)), '/');
        if ($clean === '' || str_contains($clean, '..')) {
            return;
        }
        try {
            $localRel = DocumentStorageService::localUploadsPath($clean);
            if (Storage::disk('local')->exists($localRel)) {
                Storage::disk('local')->delete($localRel);
            }
        } catch (\Throwable) {
            // Non-fatal
        }
    }

    public static function serveRequestLetter(int $id, bool $download = false): Response
    {
        $row = self::findAccessible($id, false);
        abort_unless($row, 404);

        $rel = ltrim(str_replace('\\', '/', trim((string) ($row->request_letter_path ?? ''))), '/');
        abort_if($rel === '' || str_contains($rel, '..'), 404, 'No request letter is attached to this request.');

        $localRel = DocumentStorageService::localUploadsPath($rel);
        abort_unless(Storage::disk('local')->exists($localRel), 404, 'Request letter file not found.');

        $fullPath = Storage::disk('local')->path($localRel);
        $filename = trim((string) ($row->request_letter_original_name ?? '')) ?: basename($rel);
        $safeHeaderName = str_replace(['"', "\r", "\n", '\\'], '', $filename);
        if (! str_ends_with(strtolower($safeHeaderName), '.pdf')) {
            $safeHeaderName .= '.pdf';
        }

        return response()->file($fullPath, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($download ? 'attachment' : 'inline') . '; filename="' . $safeHeaderName . '"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public static function kindLabel(?string $kind): string
    {
        return strtolower(trim((string) $kind)) === 'logbook' ? 'Logbook' : 'Form';
    }

    /**
     * Find a Form & Logbook request by ID, enforcing office ownership unless user is a reviewer.
     */
    public static function findAccessible(int $id, bool $requireReviewer = false): ?object
    {
        if (! self::tableReady() || $id < 1) {
            return null;
        }
        $row = DB::table(self::TABLE)->where('id', $id)->first();
        if (! $row) {
            return null;
        }
        $isReviewer = RegisterQueryHelper::canBrowseAllOfficeIntake();
        if ($requireReviewer) {
            abort_unless($isReviewer, 403);

            return $row;
        }
        if ($isReviewer) {
            return $row;
        }
        $userId = (int) auth()->id();
        $officeId = (int) (RegisterQueryHelper::currentOfficeId() ?? 0);
        $ownsByUser = $userId > 0 && (int) ($row->created_by ?? 0) === $userId;
        $ownsByOffice = $officeId > 0 && (int) ($row->office_id ?? 0) === $officeId;
        abort_unless($ownsByUser || $ownsByOffice, 403, 'You do not have permission to view this request.');

        return $row;
    }

    public static function canOfficeEdit(?object $row): bool
    {
        if (! $row) {
            return false;
        }
        if (RegisterQueryHelper::canBrowseAllOfficeIntake()) {
            return false;
        }
        if (! empty($row->proceeded_at) || ! empty($row->registered_request_id)) {
            return false;
        }
        $status = strtolower(trim((string) ($row->status ?? 'pending')));

        return in_array($status, ['returned', 'pending'], true);
    }

    /**
     * Store a new Form & Logbook Registration Request from an Office Intake user.
     */
    public static function store(Request $request): RedirectResponse
    {
        OfficeIntakeHelper::assertCanAccessIntake();
        if (DcsGovernanceService::isIntakeFrozen() && RegisterQueryHelper::isLimitedDcsUser()) {
            return back()->withInput()->with('error', DcsGovernanceService::intakeFreezeMessage());
        }
        $rateCheck = RateLimiterService::check('dcs_create');
        if (! $rateCheck['allowed']) {
            return back()->withInput()->with('error', $rateCheck['message']);
        }
        abort_unless(self::tableReady(), 503, 'Form & Logbook requests table is not migrated yet.');

        $data = $request->validate([
            'requestKind' => 'required|in:form,logbook',
            'proposedTitle' => 'required|string|max:500',
            'proposedEffectivityDate' => 'required|date',
            'revisionNo' => 'required|string|max:40',
            'purpose' => 'required|string|max:5000',
            'templateLink' => 'required|url|max:2048',
        ], [
            'templateLink.url' => 'Please enter a valid URL (e.g., https://docs.google.com/...).',
        ]);

        $userId = (int) auth()->id();
        $officeId = RegisterQueryHelper::currentOfficeId();
        $now = now();
        $letter = self::storeOptionalRequestLetter($request);
        $hasLetterCols = $letter !== null && self::ensureRequestLetterColumns();

        $id = DB::transaction(function () use ($data, $userId, $officeId, $now, $letter, $hasLetterCols): int {
            $insert = [
                'request_kind' => strtolower(trim($data['requestKind'])),
                'proposed_title' => trim($data['proposedTitle']),
                'proposed_effectivity_date' => $data['proposedEffectivityDate'],
                'revision_no' => trim($data['revisionNo']),
                'purpose' => trim($data['purpose']),
                'template_link' => trim($data['templateLink']),
                'status' => 'pending',
                'office_id' => $officeId ?: null,
                'created_by' => $userId,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if ($hasLetterCols && $letter !== null) {
                $insert['request_letter_path'] = $letter['path'];
                $insert['request_letter_original_name'] = $letter['original_name'];
            }
            $id = (int) DB::table(self::TABLE)->insertGetId($insert);

            self::appendLog($id, 'submitted', null, $userId, $now);

            return $id;
        });

        try {
            $submitter = self::displayNameForUser($userId);
            DcsNotificationService::notifyFormLogbookSubmitted(
                self::rfiuOfficeCode(),
                $submitter,
                self::kindLabel($data['requestKind']),
                trim($data['proposedTitle']),
                $id
            );
        } catch (\Throwable) {
            // Non-fatal
        }

        return redirect()
            ->route('dcs.office.form-requests.show', $id)
            ->with('success', 'Form & Logbook registration request submitted to the Document Controller.');
    }

    /**
     * Update & resubmit a Form & Logbook Registration Request (when returned with remarks or still pending).
     */
    public static function update(Request $request, int $id): RedirectResponse
    {
        OfficeIntakeHelper::assertCanAccessIntake();
        $existing = self::findAccessible($id, false);
        abort_unless($existing, 404);
        abort_unless(self::canOfficeEdit($existing), 403, 'This request can no longer be edited.');

        $data = $request->validate([
            'requestKind' => 'required|in:form,logbook',
            'proposedTitle' => 'required|string|max:500',
            'proposedEffectivityDate' => 'required|date',
            'revisionNo' => 'required|string|max:40',
            'purpose' => 'required|string|max:5000',
            'templateLink' => 'required|url|max:2048',
            'officeNote' => 'nullable|string|max:1500',
        ], [
            'templateLink.url' => 'Please enter a valid URL (e.g., https://docs.google.com/...).',
        ]);

        $wasReturned = strtolower(trim((string) ($existing->status ?? ''))) === 'returned';
        $userId = (int) auth()->id();
        $now = now();
        $note = trim((string) ($data['officeNote'] ?? ''));
        $newLetter = self::storeOptionalRequestLetter($request);
        $removeLetter = DcsGovernanceService::isFormRequestLetterUploadEnabled() && $request->boolean('removeRequestLetter');
        $hasLetterCols = ($newLetter !== null || $removeLetter) && self::ensureRequestLetterColumns();
        $oldLetterPath = trim((string) ($existing->request_letter_path ?? ''));

        DB::transaction(function () use ($id, $existing, $data, $wasReturned, $userId, $now, $note, $newLetter, $removeLetter, $hasLetterCols): void {
            $update = [
                'request_kind' => strtolower(trim($data['requestKind'])),
                'proposed_title' => trim($data['proposedTitle']),
                'proposed_effectivity_date' => $data['proposedEffectivityDate'],
                'revision_no' => trim($data['revisionNo']),
                'purpose' => trim($data['purpose']),
                'template_link' => trim($data['templateLink']),
                'status' => 'pending',
                'updated_at' => $now,
            ];
            if ($hasLetterCols) {
                if ($newLetter !== null) {
                    $update['request_letter_path'] = $newLetter['path'];
                    $update['request_letter_original_name'] = $newLetter['original_name'];
                } elseif ($removeLetter) {
                    $update['request_letter_path'] = null;
                    $update['request_letter_original_name'] = null;
                }
            }
            if ($wasReturned) {
                $update['resubmitted_at'] = $now;
                $update['resubmission_count'] = ((int) ($existing->resubmission_count ?? 0)) + 1;
            }
            DB::table(self::TABLE)->where('id', $id)->update($update);

            self::appendLog(
                $id,
                $wasReturned ? 'resubmitted' : 'updated',
                $note !== '' ? $note : ($wasReturned ? 'Updated and resubmitted after Document Controller remarks.' : 'Updated request details.'),
                $userId,
                $now
            );
        });

        if ($hasLetterCols && $oldLetterPath !== '' && ($newLetter !== null || $removeLetter)) {
            self::deleteRequestLetterFile($oldLetterPath);
        }

        try {
            $submitter = self::displayNameForUser($userId);
            DcsNotificationService::notifyFormLogbookResubmitted(
                self::rfiuOfficeCode(),
                $submitter,
                self::kindLabel($data['requestKind']),
                trim($data['proposedTitle']),
                $id
            );
        } catch (\Throwable) {
            // Non-fatal
        }

        return redirect()
            ->route('dcs.office.form-requests.show', $id)
            ->with('success', $wasReturned
                ? 'Request updated and resubmitted to the Document Controller.'
                : 'Request details updated.');
    }

    /**
     * Quick one-click resubmit after the office applies Document Controller's remarks directly in the template.
     */
    public static function resubmitApplied(Request $request, int $id): RedirectResponse
    {
        OfficeIntakeHelper::assertCanAccessIntake();
        $existing = self::findAccessible($id, false);
        abort_unless($existing, 404);
        abort_unless(
            strtolower(trim((string) ($existing->status ?? ''))) === 'returned',
            422,
            'This request is not currently awaiting revisions.'
        );

        $note = trim((string) $request->input('officeNote', ''));
        $userId = (int) auth()->id();
        $now = now();

        DB::transaction(function () use ($id, $existing, $userId, $now, $note): void {
            DB::table(self::TABLE)->where('id', $id)->update([
                'status' => 'pending',
                'resubmitted_at' => $now,
                'resubmission_count' => ((int) ($existing->resubmission_count ?? 0)) + 1,
                'updated_at' => $now,
            ]);
            self::appendLog(
                $id,
                'resubmitted',
                $note !== '' ? $note : 'Office confirmed revisions were applied to the template and resubmitted.',
                $userId,
                $now
            );
        });

        try {
            $submitter = self::displayNameForUser($userId);
            DcsNotificationService::notifyFormLogbookResubmitted(
                self::rfiuOfficeCode(),
                $submitter,
                self::kindLabel($existing->request_kind ?? 'form'),
                (string) ($existing->proposed_title ?? ''),
                $id
            );
        } catch (\Throwable) {
            // Non-fatal
        }

        return redirect()
            ->route('dcs.office.form-requests.show', $id)
            ->with('success', 'Revisions marked as applied and resubmitted to the Document Controller.');
    }

    /**
     * Document Controller sends remarks back to the requesting office for revision.
     */
    public static function sendRemarks(Request $request, int $id): JsonResponse
    {
        $row = self::findAccessible($id, true);
        if (! $row) {
            return response()->json(['ok' => false, 'message' => 'Request not found.'], 404);
        }
        $data = $request->validate([
            'remarks' => 'required|string|min:2|max:3000',
            'additionalNotes' => 'nullable|string|max:3000',
            'assignedDocNo' => 'nullable|string|max:150',
            'assignedEffectivityDate' => 'nullable|date',
            'assignedRevisionNo' => 'nullable|string|max:40',
            'adminTemplateLink' => 'nullable|url|max:2048',
        ], [
            'remarks.required' => 'Please enter remarks before sending back to the office.',
            'adminTemplateLink.url' => 'Please enter a valid URL for the template link (e.g., https://docs.google.com/...).',
        ]);

        $remarks = trim($data['remarks']);
        $additionalNotes = trim((string) ($data['additionalNotes'] ?? ''));
        $combinedRemarks = $additionalNotes !== ''
            ? $remarks . "\n\nNotes:\n" . $additionalNotes
            : $remarks;
        $assignedDocNo = trim((string) ($data['assignedDocNo'] ?? ''));
        $assignedEffDate = trim((string) ($data['assignedEffectivityDate'] ?? ''));
        $assignedRevNo = trim((string) ($data['assignedRevisionNo'] ?? ''));
        $adminTemplateLink = trim((string) ($data['adminTemplateLink'] ?? ''));
        $actorId = (int) auth()->id();
        $now = now();

        DB::transaction(function () use ($id, $combinedRemarks, $assignedDocNo, $assignedEffDate, $assignedRevNo, $adminTemplateLink, $actorId, $now): void {
            $update = [
                'status' => 'returned',
                'admin_remarks' => $combinedRemarks,
                'remarks_sent_at' => $now,
                'remarks_sent_by' => $actorId,
                'updated_at' => $now,
            ];
            if (Schema::hasColumn(self::TABLE, 'assigned_doc_no')) {
                $update['assigned_doc_no'] = $assignedDocNo !== '' ? $assignedDocNo : null;
            }
            if (Schema::hasColumn(self::TABLE, 'assigned_effectivity_date')) {
                $update['assigned_effectivity_date'] = $assignedEffDate !== '' ? $assignedEffDate : null;
            }
            if (Schema::hasColumn(self::TABLE, 'assigned_revision_no')) {
                $update['assigned_revision_no'] = $assignedRevNo !== '' ? $assignedRevNo : null;
            }
            if (Schema::hasColumn(self::TABLE, 'admin_template_link')) {
                $update['admin_template_link'] = $adminTemplateLink !== '' ? $adminTemplateLink : null;
            }
            DB::table(self::TABLE)->where('id', $id)->update($update);

            $assignedBits = [];
            if ($assignedDocNo !== '') {
                $assignedBits[] = 'Doc No.: ' . $assignedDocNo;
            }
            if ($assignedEffDate !== '') {
                $assignedBits[] = 'Effectivity: ' . RegisterQueryHelper::formatRdpPeriodDate($assignedEffDate);
            }
            if ($assignedRevNo !== '') {
                $assignedBits[] = 'Rev: ' . $assignedRevNo;
            }
            $logMsg = $assignedBits !== []
                ? '[' . implode(' · ', $assignedBits) . "]\n" . $combinedRemarks
                : $combinedRemarks;
            if ($adminTemplateLink !== '') {
                $logMsg .= "\nTemplate Link: " . $adminTemplateLink;
            }
            self::appendLog($id, 'remarks_sent', $logMsg, $actorId, $now);
        });

        $officeCode = self::officeCodeForRequest($row);
        if ($officeCode !== '') {
            try {
                $notifNote = $assignedDocNo !== ''
                    ? "Assigned Doc No.: {$assignedDocNo}. {$remarks}"
                    : $remarks;
                DcsNotificationService::notifyFormLogbookRemarks(
                    $officeCode,
                    self::kindLabel($row->request_kind ?? 'form'),
                    (string) ($row->proposed_title ?? ''),
                    $notifNote,
                    $id
                );
            } catch (\Throwable) {
                // Non-fatal
            }
        }

        return response()->json([
            'ok' => true,
            'message' => 'Remarks and assigned details sent to the requesting office.',
            'status' => 'returned',
        ]);
    }

    /**
     * Document Controller approves the Form & Logbook registration request (optional remarks).
     */
    public static function approve(Request $request, int $id): JsonResponse
    {
        $row = self::findAccessible($id, true);
        if (! $row) {
            return response()->json(['ok' => false, 'message' => 'Request not found.'], 404);
        }
        $data = $request->validate([
            'remarks' => 'nullable|string|max:3000',
        ]);

        $remarks = trim((string) ($data['remarks'] ?? ''));
        $actorId = (int) auth()->id();
        $now = now();

        DB::transaction(function () use ($id, $remarks, $actorId, $now): void {
            $update = [
                'status' => 'approved',
                'approved_at' => $now,
                'approved_by' => $actorId,
                'updated_at' => $now,
            ];
            if ($remarks !== '') {
                $update['admin_remarks'] = $remarks;
                $update['remarks_sent_at'] = $now;
                $update['remarks_sent_by'] = $actorId;
            }
            DB::table(self::TABLE)->where('id', $id)->update($update);
            self::appendLog($id, 'approved', $remarks !== '' ? $remarks : 'Approved by Document Controller.', $actorId, $now);
        });

        $officeCode = self::officeCodeForRequest($row);
        if ($officeCode !== '') {
            try {
                DcsNotificationService::notifyFormLogbookApproved(
                    $officeCode,
                    self::kindLabel($row->request_kind ?? 'form'),
                    (string) ($row->proposed_title ?? ''),
                    $remarks,
                    $id
                );
            } catch (\Throwable) {
                // Non-fatal
            }
        }

        return response()->json([
            'ok' => true,
            'message' => 'Request approved and office notified.',
            'status' => 'approved',
        ]);
    }

    /**
     * Document Controller marks the request as Completed / Registered.
     */
    public static function markCompleted(Request $request, int $id): JsonResponse
    {
        $row = self::findAccessible($id, true);
        if (! $row) {
            return response()->json(['ok' => false, 'message' => 'Request not found.'], 404);
        }
        $data = $request->validate([
            'remarks' => 'nullable|string|max:3000',
        ]);
        $remarks = trim((string) ($data['remarks'] ?? ''));
        $actorId = (int) auth()->id();
        $now = now();

        DB::transaction(function () use ($id, $remarks, $actorId, $now): void {
            $update = [
                'status' => 'completed',
                'completed_at' => $now,
                'completed_by' => $actorId,
                'updated_at' => $now,
            ];
            if ($remarks !== '') {
                $update['admin_remarks'] = $remarks;
                $update['remarks_sent_at'] = $now;
                $update['remarks_sent_by'] = $actorId;
            }
            DB::table(self::TABLE)->where('id', $id)->update($update);
            self::appendLog($id, 'completed', $remarks !== '' ? $remarks : 'Marked as completed / registered.', $actorId, $now);
        });

        return response()->json([
            'ok' => true,
            'message' => 'Request marked as completed.',
            'status' => 'completed',
        ]);
    }

    /**
     * Lightweight real-time lock status endpoint for DRF, DCN, and Form/Logbook review pages.
     * Allows another admin or tab sitting on the review page to see the lock overlay live
     * the moment someone proceeds to registration or completes registration.
     */
    public static function lockStatusForRequest(string $type, int $id): JsonResponse
    {
        abort_unless(RegisterQueryHelper::canBrowseAllOfficeIntake(), 403);
        $type = strtolower(trim($type));
        if ($id < 1 || ! in_array($type, ['drf', 'dcn', 'form_request'], true)) {
            return response()->json(['locked' => false, 'registered' => false]);
        }

        if ($type === 'form_request') {
            if (! self::tableReady()) {
                return response()->json(['locked' => false, 'registered' => false]);
            }
            $row = DB::table(self::TABLE)->where('id', $id)->first(['status', 'proceeded_at']);
            if (! $row) {
                return response()->json(['locked' => false, 'registered' => false]);
            }
            $st = strtolower(trim((string) ($row->status ?? '')));
            if ($st === 'completed') {
                return response()->json([
                    'locked' => true,
                    'registered' => true,
                    'title' => 'Already Registered',
                    'message' => 'This request has already been registered and completed.',
                ]);
            }
            if (! empty($row->proceeded_at)) {
                return response()->json([
                    'locked' => true,
                    'registered' => false,
                    'title' => 'Already Proceeded to Registration',
                    'message' => 'This request has already been proceeded to registration. Finish it in the open registration tab or continue it from Drafts.',
                ]);
            }

            return response()->json(['locked' => false, 'registered' => false]);
        }

        // DRF or DCN
        if (OfficeIntakeHelper::isIntakeRegistered($type, $id)) {
            return response()->json([
                'locked' => true,
                'registered' => true,
                'title' => 'Already Registered',
                'message' => 'This request has already been registered.',
            ]);
        }
        if (OfficeIntakeHelper::isIntakeClaimedPending($type, $id)) {
            return response()->json([
                'locked' => true,
                'registered' => false,
                'title' => 'Already Proceeded to Registration',
                'message' => 'This request has already been proceeded to registration. Finish it in the open registration tab or continue it from Drafts.',
            ]);
        }

        return response()->json(['locked' => false, 'registered' => false]);
    }

    /**
     * Atomically claims a Form & Logbook request for registration (prevents double-tab duplicate proceed).
     */
    public static function beginRegister(int $id, ?Request $request = null): JsonResponse
    {
        $row = self::findAccessible($id, true);
        if (! $row) {
            return response()->json(['ok' => false, 'message' => 'Request not found.'], 404);
        }

        $assignedDocNo = $request ? trim((string) $request->input('assignedDocNo', '')) : '';
        $assignedEffDate = $request ? trim((string) $request->input('assignedEffectivityDate', '')) : '';
        $assignedRevNo = $request ? trim((string) $request->input('assignedRevisionNo', '')) : '';

        $result = DB::transaction(function () use ($id, $assignedDocNo, $assignedEffDate, $assignedRevNo): array {
            $locked = DB::table(self::TABLE)->where('id', $id)->lockForUpdate()->first();
            if (! $locked) {
                return ['status' => 404, 'message' => 'Request not found.'];
            }
            $st = strtolower(trim((string) ($locked->status ?? 'pending')));
            if ($st === 'completed') {
                return ['status' => 409, 'already_proceeded' => true, 'message' => 'This request has already been registered.'];
            }
            if ($st === 'returned') {
                return ['status' => 422, 'message' => 'Waiting for the office to revise and resubmit before proceeding to registration.'];
            }
            if (Schema::hasColumn(self::TABLE, 'proceeded_at') && ! empty($locked->proceeded_at)) {
                return ['status' => 409, 'already_proceeded' => true, 'message' => 'This request has already been proceeded to registration.'];
            }

            $now = now();
            $actorId = (int) auth()->id();
            $update = ['updated_at' => $now];
            if (Schema::hasColumn(self::TABLE, 'proceeded_at')) {
                $update['proceeded_at'] = $now;
            }
            if ($assignedDocNo !== '' && Schema::hasColumn(self::TABLE, 'assigned_doc_no')) {
                $update['assigned_doc_no'] = mb_substr($assignedDocNo, 0, 150);
            }
            if ($assignedEffDate !== '' && Schema::hasColumn(self::TABLE, 'assigned_effectivity_date')) {
                $update['assigned_effectivity_date'] = $assignedEffDate;
            }
            if ($assignedRevNo !== '' && Schema::hasColumn(self::TABLE, 'assigned_revision_no')) {
                $update['assigned_revision_no'] = mb_substr($assignedRevNo, 0, 40);
            }
            DB::table(self::TABLE)->where('id', $id)->update($update);
            self::appendLog($id, 'proceeded', 'Proceeded to Document Registration.', $actorId ?: null, $now);

            return [
                'status' => 200,
                'registerUrl' => route('dcs.register.create', ['type' => 'new', 'from_form_request' => $id], false),
            ];
        });

        if (($result['status'] ?? 500) !== 200) {
            return response()->json([
                'ok' => false,
                'already_proceeded' => ! empty($result['already_proceeded']),
                'message' => $result['message'] ?? 'Could not proceed to registration.',
            ], (int) $result['status']);
        }

        return response()->json([
            'ok' => true,
            'registerUrl' => $result['registerUrl'],
        ]);
    }

    /**
     * Build prefill payload for /dcs/register?from_form_request={id}.
     */
    public static function registerPrefillPayload(int $id): ?array
    {
        if (! self::tableReady() || $id < 1 || ! RegisterQueryHelper::canBrowseAllOfficeIntake()) {
            return null;
        }
        $row = DB::table(self::TABLE)->where('id', $id)->first();
        if (! $row) {
            return null;
        }
        $kind = strtolower(trim((string) ($row->request_kind ?? 'form')));
        $docTypeId = 0;
        if (Schema::hasTable('dcs_doc_types')) {
            $needle = $kind === 'logbook' ? 'logbook' : 'forms';
            $docTypeId = (int) (DB::table('dcs_doc_types')
                ->whereNull('parent_id')
                ->whereRaw('LOWER(TRIM(doc_type_name)) = ?', [$needle])
                ->value('id') ?? 0);
            if ($docTypeId < 1) {
                $docTypeId = (int) (DB::table('dcs_doc_types')
                    ->whereNull('parent_id')
                    ->whereRaw('LOWER(doc_type_name) LIKE ?', ['%' . ($kind === 'logbook' ? 'logbook' : 'form') . '%'])
                    ->orderBy('id')
                    ->value('id') ?? 0);
            }
        }
        $assignedRev = trim((string) ($row->assigned_revision_no ?? ''));
        $revRaw = $assignedRev !== '' ? $assignedRev : trim((string) ($row->revision_no ?? '0'));
        $revInt = ctype_digit($revRaw) ? (int) $revRaw : 0;
        $effDate = trim((string) ($row->assigned_effectivity_date ?? ''))
            ?: (string) ($row->proposed_effectivity_date ?? '');

        return [
            'id' => (int) $row->id,
            'request_kind' => $kind,
            'kind_label' => self::kindLabel($kind),
            'doc_type_id' => $docTypeId,
            'assigned_doc_no' => trim((string) ($row->assigned_doc_no ?? '')),
            'proposed_title' => (string) ($row->proposed_title ?? ''),
            'proposed_effectivity_date' => $effDate,
            'revision_no' => $revInt,
            'purpose' => (string) ($row->purpose ?? ''),
            'template_link' => trim((string) ($row->admin_template_link ?? '')) ?: (string) ($row->template_link ?? ''),
            'office_id' => (int) ($row->office_id ?? 0),
            'office_name' => self::officeNameForRequest($row),
            'submitter_name' => self::displayNameForUser((int) ($row->created_by ?? 0)),
        ];
    }

    /**
     * Links a Form & Logbook request to an autosaved/manual draft registration so publishing that draft completes it.
     */
    public static function linkToDraftRegistration(int $formRequestId, int $registeredRequestId): void
    {
        if (! self::tableReady() || $formRequestId < 1 || $registeredRequestId < 1) {
            return;
        }
        if (! Schema::hasColumn(self::TABLE, 'registered_request_id')) {
            return;
        }
        $update = [
            'registered_request_id' => $registeredRequestId,
            'updated_at' => now(),
        ];
        if (Schema::hasColumn(self::TABLE, 'proceeded_at')) {
            DB::table(self::TABLE)
                ->where('id', $formRequestId)
                ->whereNull('proceeded_at')
                ->update(['proceeded_at' => now()]);
        }
        DB::table(self::TABLE)->where('id', $formRequestId)->update($update);
    }

    /**
     * Automatically marks the Form & Logbook request as completed when registered via /dcs/register or draft publish.
     */
    public static function markCompletedFromRegistration(int $formRequestId, int $registeredRequestId, string $docNo = ''): void
    {
        if (! self::tableReady()) {
            return;
        }
        $row = null;
        if ($formRequestId > 0) {
            $row = DB::table(self::TABLE)->where('id', $formRequestId)->first();
        } elseif ($registeredRequestId > 0 && Schema::hasColumn(self::TABLE, 'registered_request_id')) {
            $row = DB::table(self::TABLE)->where('registered_request_id', $registeredRequestId)->first();
        }
        if (! $row) {
            return;
        }
        $targetId = (int) $row->id;
        if (strtolower(trim((string) ($row->status ?? ''))) === 'completed') {
            return;
        }
        $actorId = (int) auth()->id();
        $now = now();
        $note = trim($docNo) !== ''
            ? "Registered as controlled document {$docNo} (Request #{$registeredRequestId})."
            : "Registered in Document Control System (Request #{$registeredRequestId}).";

        $update = [
            'status' => 'completed',
            'completed_at' => $now,
            'completed_by' => $actorId ?: null,
            'approved_at' => $row->approved_at ?? $now,
            'approved_by' => $row->approved_by ?? ($actorId ?: null),
            'updated_at' => $now,
        ];
        if (Schema::hasColumn(self::TABLE, 'proceeded_at') && empty($row->proceeded_at)) {
            $update['proceeded_at'] = $now;
        }
        if (Schema::hasColumn(self::TABLE, 'registered_request_id')) {
            $update['registered_request_id'] = $registeredRequestId > 0 ? $registeredRequestId : null;
        }
        DB::table(self::TABLE)->where('id', $targetId)->update($update);
        self::appendLog($targetId, 'completed', $note, $actorId ?: null, $now);
    }

    /**
     * Paginated list for the signed-in office.
     */
    public static function paginateMyRequests(int $perPage = 20, string $search = '', string $status = 'all'): LengthAwarePaginator
    {
        if (! self::tableReady()) {
            return new LengthAwarePaginator([], 0, $perPage);
        }

        $query = DB::table(self::TABLE . ' as flr');
        $userId = (int) auth()->id();
        $officeId = (int) (RegisterQueryHelper::currentOfficeId() ?? 0);

        $query->where(function ($q) use ($userId, $officeId) {
            if ($userId > 0) {
                $q->where('flr.created_by', $userId);
            }
            if ($officeId > 0) {
                $q->orWhere('flr.office_id', $officeId);
            }
        });

        if (in_array($status, ['pending', 'returned', 'approved', 'completed'], true)) {
            $query->where('flr.status', $status);
        }

        $search = trim($search);
        if ($search !== '') {
            $like = '%' . mb_strtolower($search) . '%';
            $query->where(function ($q) use ($like) {
                $q->whereRaw("LOWER(COALESCE(flr.proposed_title, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(flr.purpose, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(flr.revision_no, '')) LIKE ?", [$like])
                    ->orWhereRaw("LOWER(COALESCE(flr.request_kind, '')) LIKE ?", [$like]);
            });
        }

        return $query
            ->orderByDesc('flr.updated_at')
            ->orderByDesc('flr.id')
            ->paginate($perPage);
    }

    /**
     * Lightweight change-detection fingerprint for the signed-in office's Form & Logbook requests.
     */
    public static function myRequestsFingerprint(): string
    {
        if (! self::tableReady()) {
            return '0|';
        }
        $userId = (int) auth()->id();
        $officeId = (int) (RegisterQueryHelper::currentOfficeId() ?? 0);
        if ($userId < 1 && $officeId < 1) {
            return '0|';
        }
        $row = DB::table(self::TABLE . ' as flr')
            ->where(function ($q) use ($userId, $officeId) {
                if ($userId > 0) {
                    $q->where('flr.created_by', $userId);
                }
                if ($officeId > 0) {
                    $q->orWhere('flr.office_id', $officeId);
                }
            })
            ->selectRaw('COUNT(*) as cnt, MAX(flr.updated_at) as max_upd')
            ->first();

        return ((int) ($row->cnt ?? 0)) . '|' . ((string) ($row->max_upd ?? ''));
    }

    /**
     * Compact JSON payload for client-side Form & Logbook Requests list.
     *
     * @return array{items: list<array<string, mixed>>, fingerprint: string}
     */
    public static function myRequestsClientPayload(int $maxRows = 2500): array
    {
        if (! self::tableReady()) {
            return ['items' => [], 'fingerprint' => '0|'];
        }

        $userId = (int) auth()->id();
        $officeId = (int) (RegisterQueryHelper::currentOfficeId() ?? 0);
        if ($userId < 1 && $officeId < 1) {
            return ['items' => [], 'fingerprint' => '0|'];
        }

        $rows = DB::table(self::TABLE . ' as flr')
            ->where(function ($q) use ($userId, $officeId) {
                if ($userId > 0) {
                    $q->where('flr.created_by', $userId);
                }
                if ($officeId > 0) {
                    $q->orWhere('flr.office_id', $officeId);
                }
            })
            ->orderByDesc('flr.updated_at')
            ->orderByDesc('flr.id')
            ->limit($maxRows)
            ->get();

        $items = [];
        $maxUpd = '';
        foreach ($rows as $row) {
            $upd = (string) ($row->updated_at ?? '');
            if ($upd > $maxUpd) {
                $maxUpd = $upd;
            }
            $st = strtolower(trim((string) ($row->status ?? 'pending')));
            $kind = strtolower(trim((string) ($row->request_kind ?? 'form')));
            $canEdit = self::canOfficeEdit($row);

            $items[] = [
                'id' => (int) $row->id,
                'kind' => $kind === 'logbook' ? 'logbook' : 'form',
                'kind_label' => $kind === 'logbook' ? 'LOGBOOK' : 'FORM',
                'title' => (string) ($row->proposed_title ?? ''),
                'purpose' => (string) ($row->purpose ?? ''),
                'rev_no' => (string) ($row->revision_no ?? '0'),
                'effectivity_date' => $row->proposed_effectivity_date
                    ? RegisterQueryHelper::formatRdpPeriodDate($row->proposed_effectivity_date)
                    : '—',
                'status' => $st,
                'proceeded' => ! empty($row->proceeded_at),
                'admin_remarks' => (! empty($row->admin_remarks) && $st === 'returned')
                    ? \Illuminate\Support\Str::limit((string) $row->admin_remarks, 90)
                    : '',
                'submitted_at' => $row->created_at
                    ? \Carbon\Carbon::parse($row->created_at)->timezone('Asia/Manila')->format('M d, Y g:i A')
                    : '—',
                'show_url' => route('dcs.office.form-requests.show', $row->id, absolute: false),
                'edit_url' => $canEdit ? route('dcs.office.form-requests.edit', $row->id, absolute: false) : '',
                'edit_label' => $st === 'returned' ? 'Revise' : 'Edit',
                'template_link' => (string) ($row->template_link ?? ''),
            ];
        }

        return [
            'items' => $items,
            'fingerprint' => count($items) . '|' . $maxUpd,
        ];
    }

    /**
     * Pipeline counts for the signed-in office's Form & Logbook list.
     *
     * @return array{total: int, pending: int, returned: int, approved: int, completed: int}
     */
    public static function myStatusCounts(): array
    {
        $empty = ['total' => 0, 'pending' => 0, 'returned' => 0, 'approved' => 0, 'completed' => 0];
        if (! self::tableReady()) {
            return $empty;
        }
        $userId = (int) auth()->id();
        $officeId = (int) (RegisterQueryHelper::currentOfficeId() ?? 0);

        $rows = DB::table(self::TABLE)
            ->where(function ($q) use ($userId, $officeId) {
                if ($userId > 0) {
                    $q->where('created_by', $userId);
                }
                if ($officeId > 0) {
                    $q->orWhere('office_id', $officeId);
                }
            })
            ->selectRaw("LOWER(TRIM(COALESCE(status, 'pending'))) as st, COUNT(*) as cnt")
            ->groupByRaw("LOWER(TRIM(COALESCE(status, 'pending')))")
            ->get();

        foreach ($rows as $r) {
            $st = (string) ($r->st ?? '');
            $cnt = (int) ($r->cnt ?? 0);
            $empty['total'] += $cnt;
            if (array_key_exists($st, $empty)) {
                $empty[$st] = $cnt;
            }
        }

        return $empty;
    }

    /**
     * Pending (open) Form & Logbook requests formatted for the Admin DCS Requests queue.
     */
    public static function listPendingForAdminQueue(): Collection
    {
        if (! self::tableReady()) {
            return collect();
        }

        $q = DB::table(self::TABLE)->whereIn('status', ['pending', 'returned']);
        if (Schema::hasColumn(self::TABLE, 'proceeded_at')) {
            $q->whereNull('proceeded_at');
        }
        $rows = $q->orderByDesc('updated_at')->orderByDesc('id')->get();

        return self::formatAdminQueueRows($rows, false);
    }

    /**
     * Completed / Proceeded Form & Logbook requests formatted for the Admin DCS Requests queue.
     */
    public static function listCompletedForAdminQueue(): Collection
    {
        if (! self::tableReady()) {
            return collect();
        }

        $hasProceeded = Schema::hasColumn(self::TABLE, 'proceeded_at');
        $rows = DB::table(self::TABLE)
            ->where(function ($q) use ($hasProceeded) {
                $q->whereIn('status', ['approved', 'completed']);
                if ($hasProceeded) {
                    $q->orWhereNotNull('proceeded_at');
                }
            })
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->get();

        return self::formatAdminQueueRows($rows, true);
    }

    public static function pendingCountForAdmin(): int
    {
        if (! self::tableReady()) {
            return 0;
        }

        $q = DB::table(self::TABLE)->whereIn('status', ['pending', 'returned']);
        if (Schema::hasColumn(self::TABLE, 'proceeded_at')) {
            $q->whereNull('proceeded_at');
        }

        return (int) $q->count();
    }

    /**
     * Activity logs for a request (newest first).
     */
    public static function logsFor(int $formRequestId): Collection
    {
        if (! Schema::hasTable(self::LOGS_TABLE) || $formRequestId < 1) {
            return collect();
        }
        $rows = DB::table(self::LOGS_TABLE)
            ->where('form_request_id', $formRequestId)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();

        return $rows->map(function ($r) {
            return (object) [
                'id' => (int) $r->id,
                'action' => (string) $r->action,
                'message' => trim((string) ($r->message ?? '')),
                'actor_name' => ! empty($r->actor_id) ? self::displayNameForUser((int) $r->actor_id) : 'System',
                'created_at' => $r->created_at,
            ];
        });
    }

    public static function submitterSummary(object $row): array
    {
        $name = self::displayNameForUser((int) ($row->created_by ?? 0));
        $office = self::officeNameForRequest($row);

        return [
            'name' => $name,
            'office' => $office,
        ];
    }

    /**
     * Suggests the next per-office controlled Document No. for a Form or Logbook request
     * based on the submitting office's existing controlled forms/logbooks in Masterlist.
     *
     * @return array{suggested: string, office_count: int, office_label: string, kind_plural: string}|null
     */
    public static function suggestDocumentNo(object $row): ?array
    {
        $kind = strtolower(trim((string) ($row->request_kind ?? 'form')));
        $isLogbook = $kind === 'logbook';
        $kindPlural = $isLogbook ? 'logbooks' : 'forms';

        $officeId = (int) ($row->office_id ?? 0);
        if ($officeId < 1 && ! empty($row->created_by)) {
            $detailsTable = Schema::hasTable('sys_account_details')
                ? 'sys_account_details'
                : (Schema::hasTable('account_details') ? 'account_details' : null);
            if ($detailsTable) {
                $officeId = (int) (DB::table($detailsTable)->where('account_id', (int) $row->created_by)->value('office_id') ?? 0);
            }
        }
        $officeCode = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', self::officeCodeForRequest($row)) ?? '');
        $officeLabel = self::officeNameForRequest($row);

        // Resolve Forms or Logbook doc_type_id
        $docTypeId = 0;
        if (Schema::hasTable('dcs_doc_types')) {
            $needle = $isLogbook ? 'logbook' : 'forms';
            $docTypeId = (int) (DB::table('dcs_doc_types')
                ->whereNull('parent_id')
                ->whereRaw('LOWER(TRIM(doc_type_name)) = ?', [$needle])
                ->value('id') ?? 0);
            if ($docTypeId < 1) {
                $docTypeId = (int) (DB::table('dcs_doc_types')
                    ->whereNull('parent_id')
                    ->whereRaw('LOWER(TRIM(doc_type_name)) LIKE ?', ['%' . ($isLogbook ? 'logbook' : 'form') . '%'])
                    ->orderBy('id')
                    ->value('id') ?? 0);
            }
        }

        // Gather this office's existing controlled Forms/Logbooks in Masterlist
        $officeDocNos = [];
        if (
            $officeId > 0
            && $docTypeId > 0
            && Schema::hasTable('dcs_masterlist_registration')
            && Schema::hasTable('dcs_document_requests')
            && Schema::hasTable('dcs_masterlist_source_offices')
        ) {
            $q = DB::table('dcs_masterlist_registration as ml')
                ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                ->join('dcs_masterlist_source_offices as mso', 'mso.masterlist_id', '=', 'ml.id')
                ->where('mso.office_id', $officeId)
                ->where('dr.doc_type_id', $docTypeId)
                ->whereNotNull('ml.doc_no')
                ->whereRaw("TRIM(ml.doc_no) <> ''");
            if (Schema::hasColumn('dcs_document_requests', 'deleted_at')) {
                $q->whereNull('dr.deleted_at');
            }
            if (Schema::hasColumn('dcs_document_requests', 'is_draft')) {
                $q->where(function ($d) {
                    $d->whereNull('dr.is_draft')->orWhere('dr.is_draft', false);
                });
            }
            $seen = [];
            foreach ($q->pluck('ml.doc_no') as $dn) {
                $clean = trim((string) $dn);
                $low = mb_strtolower($clean);
                if ($clean === '' || $low === 'n/a' || isset($seen[$low])) {
                    continue;
                }
                $seen[$low] = true;
                $officeDocNos[] = $clean;
            }
        }

        $officeCount = count($officeDocNos);

        // Gather all taken doc numbers for this doc type (Masterlist + pending Form/Logbook assignments)
        $takenMap = [];
        if ($docTypeId > 0) {
            foreach (DocumentNumberSeriesHelper::liveDocNos($docTypeId, null) as $dn) {
                $low = mb_strtolower(trim((string) $dn));
                if ($low !== '') {
                    $takenMap[$low] = true;
                }
            }
        }
        if (self::tableReady() && Schema::hasColumn(self::TABLE, 'assigned_doc_no')) {
            $pendingAssigned = DB::table(self::TABLE)
                ->where('id', '!=', (int) ($row->id ?? 0))
                ->whereIn('status', ['pending', 'returned'])
                ->whereNotNull('assigned_doc_no')
                ->whereRaw("TRIM(assigned_doc_no) <> ''")
                ->pluck('assigned_doc_no');
            foreach ($pendingAssigned as $dn) {
                $low = mb_strtolower(trim((string) $dn));
                if ($low !== '') {
                    $takenMap[$low] = true;
                }
            }
        }

        // Detect existing office series prefix & max number if this office already has controlled forms/logbooks
        $seriesStats = [];
        foreach ($officeDocNos as $dn) {
            $parsed = DocumentNumberSeriesHelper::parseDocNo($dn);
            if (! $parsed || $parsed['number'] === null || $parsed['series'] === '') {
                continue;
            }
            $sKey = DocumentNumberSeriesHelper::seriesKey($parsed['series']);
            if (! isset($seriesStats[$sKey])) {
                $seriesStats[$sKey] = [
                    'series' => $parsed['series'],
                    'count' => 0,
                    'max' => 0,
                    'width' => 2,
                ];
            }
            $seriesStats[$sKey]['count']++;
            $seriesStats[$sKey]['max'] = max($seriesStats[$sKey]['max'], (int) $parsed['number']);
            $seriesStats[$sKey]['width'] = max($seriesStats[$sKey]['width'], (int) $parsed['width']);
        }

        $chosenSeries = '';
        $nextNum = $officeCount + 1;
        $width = 2;

        if ($seriesStats !== []) {
            uasort($seriesStats, static function (array $a, array $b) use ($officeCode): int {
                $aHasCode = $officeCode !== '' && stripos($a['series'], $officeCode) !== false ? 1 : 0;
                $bHasCode = $officeCode !== '' && stripos($b['series'], $officeCode) !== false ? 1 : 0;
                if ($aHasCode !== $bHasCode) {
                    return $bHasCode <=> $aHasCode;
                }
                if ($a['count'] !== $b['count']) {
                    return $b['count'] <=> $a['count'];
                }

                return $b['max'] <=> $a['max'];
            });
            $top = reset($seriesStats);
            $chosenSeries = (string) $top['series'];
            $nextNum = (int) $top['max'] + 1;
            $width = max(2, (int) $top['width']);
        } else {
            $basePrefix = trim((string) (\App\Services\DcsGovernanceService::config()['doc_no_prefix'] ?? 'CSPC-'));
            if ($basePrefix === '') {
                $basePrefix = 'CSPC-';
            }
            if (! str_ends_with($basePrefix, '-')) {
                $basePrefix .= '-';
            }
            $kindSeg = $isLogbook ? 'LB-' : 'F-';
            $chosenSeries = $officeCode !== ''
                ? ($basePrefix . $kindSeg . $officeCode . '-')
                : ($basePrefix . $kindSeg);
            $nextNum = $officeCount + 1;
            $width = 2;
        }

        $suggested = DocumentNumberSeriesHelper::formatDocNo($chosenSeries, $nextNum, $width);
        $guard = 0;
        while (isset($takenMap[mb_strtolower($suggested)]) && $guard < 500) {
            $nextNum++;
            $suggested = DocumentNumberSeriesHelper::formatDocNo($chosenSeries, $nextNum, $width);
            $guard++;
        }

        return [
            'suggested' => $suggested,
            'office_count' => $officeCount,
            'office_label' => $officeLabel,
            'kind_plural' => $kindPlural,
        ];
    }

    private static function formatAdminQueueRows(Collection $rows, bool $completed): Collection
    {
        if ($rows->isEmpty()) {
            return collect();
        }

        return $rows->map(function ($r) use ($completed) {
            $st = strtolower(trim((string) ($r->status ?? 'pending')));

            return (object) [
                'id' => (int) $r->id,
                'type' => 'form_request',
                'types' => ['form_request'],
                'request_kind' => strtolower(trim((string) ($r->request_kind ?? 'form'))),
                'title' => (string) ($r->proposed_title ?? 'Untitled Request'),
                'submitter_name' => self::displayNameForUser((int) ($r->created_by ?? 0)),
                'submitting_office' => self::officeNameForRequest($r),
                'form_date' => $r->proposed_effectivity_date ?? null,
                'created_at' => $r->created_at ?? null,
                'received' => false,
                'completed' => $completed,
                'registered' => $st === 'completed',
                'form_request_status' => $st,
                'edit_unlocked' => $st === 'returned',
                'date_edit_status' => '',
                'non_origin_approval_status' => '',
                'has_correction_applied' => ((int) ($r->resubmission_count ?? 0)) > 0 && $st === 'pending',
                'correction_changes_count' => (int) ($r->resubmission_count ?? 0),
                'is_after_hours' => false,
            ];
        });
    }

    private static function appendLog(int $formRequestId, string $action, ?string $message, ?int $actorId, $now): void
    {
        if (! Schema::hasTable(self::LOGS_TABLE)) {
            return;
        }
        DB::table(self::LOGS_TABLE)->insert([
            'form_request_id' => $formRequestId,
            'action' => $action,
            'message' => $message,
            'actor_id' => $actorId,
            'created_at' => $now,
        ]);
    }

    public static function displayNameForUser(int $userId): string
    {
        if ($userId < 1) {
            return 'Office User';
        }
        $detailsTable = Schema::hasTable('sys_account_details') ? 'sys_account_details' : (Schema::hasTable('account_details') ? 'account_details' : null);
        if ($detailsTable) {
            $d = DB::table($detailsTable)->where('account_id', $userId)->first(['first_name', 'middle_name', 'last_name']);
            if ($d) {
                $parts = array_filter([
                    trim((string) ($d->first_name ?? '')),
                    trim((string) ($d->last_name ?? '')),
                ]);
                if ($parts !== []) {
                    return implode(' ', $parts);
                }
            }
        }
        if (Schema::hasTable('sys_account')) {
            $u = DB::table('sys_account')->where('id', $userId)->value('username');
            if (trim((string) $u) !== '') {
                return trim((string) $u);
            }
        }

        return 'User #' . $userId;
    }

    private static function officeNameForRequest(object $row): string
    {
        $officeTable = Schema::hasTable('sys_office') ? 'sys_office' : (Schema::hasTable('office') ? 'office' : null);
        if (! $officeTable) {
            return '—';
        }
        $officeId = (int) ($row->office_id ?? 0);
        if ($officeId < 1 && ! empty($row->created_by)) {
            $detailsTable = Schema::hasTable('sys_account_details') ? 'sys_account_details' : (Schema::hasTable('account_details') ? 'account_details' : null);
            if ($detailsTable) {
                $officeId = (int) (DB::table($detailsTable)->where('account_id', (int) $row->created_by)->value('office_id') ?? 0);
            }
        }
        if ($officeId < 1) {
            return '—';
        }
        $o = DB::table($officeTable)->where('id', $officeId)->first(['office_name', 'office_code']);

        return trim((string) ($o->office_name ?? '')) ?: (trim((string) ($o->office_code ?? '')) ?: '—');
    }

    private static function officeCodeForRequest(object $row): string
    {
        $officeTable = Schema::hasTable('sys_office') ? 'sys_office' : (Schema::hasTable('office') ? 'office' : null);
        if (! $officeTable) {
            return '';
        }
        $officeId = (int) ($row->office_id ?? 0);
        if ($officeId < 1 && ! empty($row->created_by)) {
            $detailsTable = Schema::hasTable('sys_account_details') ? 'sys_account_details' : (Schema::hasTable('account_details') ? 'account_details' : null);
            if ($detailsTable) {
                $officeId = (int) (DB::table($detailsTable)->where('account_id', (int) $row->created_by)->value('office_id') ?? 0);
            }
        }
        if ($officeId < 1) {
            return '';
        }

        return trim((string) (DB::table($officeTable)->where('id', $officeId)->value('office_code') ?? ''));
    }

    private static function rfiuOfficeCode(): string
    {
        $officeTable = Schema::hasTable('sys_office') ? 'sys_office' : (Schema::hasTable('office') ? 'office' : null);
        if ($officeTable) {
            $code = DB::table($officeTable)
                ->whereRaw("UPPER(TRIM(COALESCE(office_code, ''))) IN ('RFIU', 'RMO', 'DCS')")
                ->value('office_code');
            if (trim((string) $code) !== '') {
                return trim((string) $code);
            }
        }

        return 'RFIU';
    }
}
