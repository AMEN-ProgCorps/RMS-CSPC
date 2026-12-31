<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class EditAccessRequestService
{
    public const TABLE = 'sys_edit_access_requests';

    /**
     * Submit an edit access request for an RDP or DTS record.
     *
     * @return array{ok: bool, routed_to_admin: bool, message: string, request_id?: int}
     */
    public static function submitRequest(
        User $requester,
        string $subsystem,
        string $recordType,
        string $recordId,
        ?string $recordLabel,
        string $reason
    ): array {
        $reason = trim($reason);
        if ($reason === '') {
            return [
                'ok'              => false,
                'routed_to_admin' => false,
                'message'         => 'Please provide a reason for requesting edit access.',
            ];
        }

        if (! Schema::hasTable(self::TABLE)) {
            return [
                'ok'              => false,
                'routed_to_admin' => false,
                'message'         => 'Edit access request system is not initialized. Please run migrations.',
            ];
        }

        $subsystem = strtolower(trim($subsystem));
        $recordType = trim($recordType);
        $recordId = trim($recordId);

        // Prevent duplicate pending or already-approved requests
        $existing = DB::table(self::TABLE)
            ->where('requester_id', $requester->id)
            ->where('subsystem', $subsystem)
            ->where('record_type', $recordType)
            ->where('record_id', $recordId)
            ->whereIn('status', ['pending', 'approved'])
            ->orderByDesc('id')
            ->first();

        if ($existing) {
            if ($existing->status === 'approved') {
                return [
                    'ok'              => false,
                    'routed_to_admin' => (bool) $existing->routed_to_admin,
                    'message'         => 'You already have an approved edit access grant for this record.',
                ];
            }
            return [
                'ok'              => false,
                'routed_to_admin' => (bool) $existing->routed_to_admin,
                'message'         => 'You already have a pending edit access request for this record.',
            ];
        }

        $details = $requester->details;
        $officeId = $details?->office_id ? (int) $details->office_id : null;
        $officeCode = null;
        if ($officeId) {
            $officeTbl = Schema::hasTable('sys_office') ? 'sys_office' : 'office';
            $officeCode = DB::table($officeTbl)->where('id', $officeId)->value('office_code');
        }

        $hasOfficeHead = OfficeHeadService::officeHasHead($officeId);
        $routedToAdmin = ! $hasOfficeHead;

        $requestId = DB::table(self::TABLE)->insertGetId([
            'subsystem'       => $subsystem,
            'record_type'     => $recordType,
            'record_id'       => $recordId,
            'record_label'    => $recordLabel ? mb_substr(trim($recordLabel), 0, 255) : null,
            'requester_id'    => $requester->id,
            'office_id'       => $officeId,
            'office_code'     => $officeCode,
            'reason'          => $reason,
            'status'          => 'pending',
            'routed_to_admin' => $routedToAdmin,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        static::notifyOnRequestSubmitted($requester, $subsystem, $recordLabel ?: $recordId, $officeCode, $routedToAdmin);

        $msg = $routedToAdmin
            ? 'Edit access request submitted. Your office currently has no assigned Office Head, so this request has been routed to System Administrators for approval.'
            : 'Edit access request submitted and sent to your Office Head for approval.';

        return [
            'ok'              => true,
            'routed_to_admin' => $routedToAdmin,
            'message'         => $msg,
            'request_id'      => (int) $requestId,
        ];
    }

    /**
     * Get the latest active ('approved' or 'pending') edit access request for a user & record.
     */
    public static function getActiveRequest(
        int $userId,
        string $subsystem,
        string $recordType,
        string $recordId
    ): ?object {
        if (! Schema::hasTable(self::TABLE)) {
            return null;
        }

        return DB::table(self::TABLE)
            ->where('requester_id', $userId)
            ->where('subsystem', strtolower(trim($subsystem)))
            ->where('record_type', trim($recordType))
            ->where('record_id', trim($recordId))
            ->whereIn('status', ['approved', 'pending'])
            ->orderByRaw("CASE WHEN status = 'approved' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Check whether a user currently holds an approved (unconsumed) edit access grant for a record.
     */
    public static function hasApprovedEditAccess(
        int $userId,
        string $subsystem,
        string $recordType,
        string $recordId
    ): bool {
        if (! Schema::hasTable(self::TABLE)) {
            return false;
        }

        return DB::table(self::TABLE)
            ->where('requester_id', $userId)
            ->where('subsystem', strtolower(trim($subsystem)))
            ->where('record_type', trim($recordType))
            ->where('record_id', trim($recordId))
            ->where('status', 'approved')
            ->exists();
    }

    /**
     * Consume an approved one-time edit access grant after the user saves their edit.
     */
    public static function consumeApprovedAccess(
        int $userId,
        string $subsystem,
        string $recordType,
        string $recordId
    ): void {
        if (! Schema::hasTable(self::TABLE)) {
            return;
        }

        DB::table(self::TABLE)
            ->where('requester_id', $userId)
            ->where('subsystem', strtolower(trim($subsystem)))
            ->where('record_type', trim($recordType))
            ->where('record_id', trim($recordId))
            ->where('status', 'approved')
            ->update([
                'status'      => 'consumed',
                'consumed_at' => now(),
                'updated_at'  => now(),
            ]);
    }

    /**
     * Determine whether a reviewer is authorized to approve/reject a specific request.
     * Office Heads may review requests from their own office; Admins/Super Admins may review any as fallback.
     */
    public static function canReviewRequest(User $reviewer, object $request): bool
    {
        $perms = $reviewer->permissions;
        if ($perms && (($perms->is_sadm ?? false) || ($perms->is_admin ?? false))) {
            return true;
        }

        if ($reviewer->isOfficeHead() && $reviewer->officeId() && ! empty($request->office_id)) {
            return (int) $reviewer->officeId() === (int) $request->office_id;
        }

        return false;
    }

    /**
     * Approve a pending edit access request.
     *
     * @return array{ok: bool, message: string}
     */
    public static function approveRequest(int $requestId, User $reviewer, ?string $remarks = null): array
    {
        if (! Schema::hasTable(self::TABLE)) {
            return ['ok' => false, 'message' => 'Edit access request table missing.'];
        }

        $req = DB::table(self::TABLE)->where('id', $requestId)->first();
        if (! $req) {
            return ['ok' => false, 'message' => 'Edit access request not found.'];
        }
        if ($req->status !== 'pending') {
            return ['ok' => false, 'message' => "Request is already {$req->status}."];
        }
        if (! static::canReviewRequest($reviewer, $req)) {
            return ['ok' => false, 'message' => 'Unauthorized: You cannot review requests outside your office.'];
        }

        DB::table(self::TABLE)->where('id', $requestId)->update([
            'status'         => 'approved',
            'reviewed_by'    => $reviewer->id,
            'review_remarks' => $remarks !== null && trim($remarks) !== '' ? trim($remarks) : null,
            'reviewed_at'    => now(),
            'updated_at'     => now(),
        ]);

        static::notifyOnRequestReviewed($req, $reviewer, true, $remarks);

        return ['ok' => true, 'message' => 'Edit access request approved. The user now has one-time edit access.'];
    }

    /**
     * Reject a pending edit access request.
     *
     * @return array{ok: bool, message: string}
     */
    public static function rejectRequest(int $requestId, User $reviewer, ?string $remarks = null): array
    {
        if (! Schema::hasTable(self::TABLE)) {
            return ['ok' => false, 'message' => 'Edit access request table missing.'];
        }

        $req = DB::table(self::TABLE)->where('id', $requestId)->first();
        if (! $req) {
            return ['ok' => false, 'message' => 'Edit access request not found.'];
        }
        if ($req->status !== 'pending') {
            return ['ok' => false, 'message' => "Request is already {$req->status}."];
        }
        if (! static::canReviewRequest($reviewer, $req)) {
            return ['ok' => false, 'message' => 'Unauthorized: You cannot review requests outside your office.'];
        }

        DB::table(self::TABLE)->where('id', $requestId)->update([
            'status'         => 'rejected',
            'reviewed_by'    => $reviewer->id,
            'review_remarks' => $remarks !== null && trim($remarks) !== '' ? trim($remarks) : null,
            'reviewed_at'    => now(),
            'updated_at'     => now(),
        ]);

        static::notifyOnRequestReviewed($req, $reviewer, false, $remarks);

        return ['ok' => true, 'message' => 'Edit access request rejected.'];
    }

    /**
     * Build a scoped query for edit access requests visible to the given reviewer.
     * Ready to be used directly by the Head Console and Admin Fallback Queue.
     */
    public static function queryForReviewer(User $reviewer, array $filters = []): Builder
    {
        $accTbl = Schema::hasTable('sys_account') ? 'sys_account' : 'account';
        $detTbl = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
        $officeTbl = Schema::hasTable('sys_office') ? 'sys_office' : 'office';

        $q = DB::table(self::TABLE . ' as ear')
            ->leftJoin($detTbl . ' as req_det', 'req_det.account_id', '=', 'ear.requester_id')
            ->leftJoin($accTbl . ' as req_acc', 'req_acc.id', '=', 'ear.requester_id')
            ->leftJoin($detTbl . ' as rev_det', 'rev_det.account_id', '=', 'ear.reviewed_by')
            ->leftJoin($officeTbl . ' as off', 'off.id', '=', 'ear.office_id')
            ->select(
                'ear.*',
                'req_det.first_name as requester_first_name',
                'req_det.last_name as requester_last_name',
                'req_det.position as requester_position',
                'req_acc.username as requester_username',
                'rev_det.first_name as reviewer_first_name',
                'rev_det.last_name as reviewer_last_name',
                'off.office_name'
            );

        $perms = $reviewer->permissions;
        $isAdmin = $perms && (($perms->is_sadm ?? false) || ($perms->is_admin ?? false));

        if (! $isAdmin) {
            if ($reviewer->isOfficeHead() && $reviewer->officeId()) {
                $q->where('ear.office_id', $reviewer->officeId());
            } else {
                // Non-admin, non-office-head sees nothing
                $q->whereRaw('1 = 0');
            }
        } elseif (! empty($filters['office_id'])) {
            $q->where('ear.office_id', (int) $filters['office_id']);
        }

        if (! empty($filters['status']) && $filters['status'] !== 'all') {
            $q->where('ear.status', $filters['status']);
        }
        if (! empty($filters['subsystem']) && $filters['subsystem'] !== 'all') {
            $q->where('ear.subsystem', strtolower($filters['subsystem']));
        }
        if (! empty($filters['only_admin_fallback'])) {
            $q->where('ear.routed_to_admin', true);
        }
        if (! empty($filters['search'])) {
            $like = '%' . trim((string) $filters['search']) . '%';
            $q->where(function ($sub) use ($like) {
                $sub->where('ear.record_label', 'ilike', $like)
                    ->orWhere('ear.record_id', 'ilike', $like)
                    ->orWhere('ear.reason', 'ilike', $like)
                    ->orWhere('req_det.first_name', 'ilike', $like)
                    ->orWhere('req_det.last_name', 'ilike', $like)
                    ->orWhere('off.office_name', 'ilike', $like);
            });
        }

        return $q->orderByDesc('ear.created_at');
    }

    /**
     * Dispatch a notification when a new edit access request is submitted.
     */
    protected static function notifyOnRequestSubmitted(
        User $requester,
        string $subsystem,
        string $recordLabel,
        ?string $officeCode,
        bool $routedToAdmin
    ): void {
        try {
            $requesterName = trim(($requester->first_name ?? '') . ' ' . ($requester->last_name ?? ''));
            if ($requesterName === '') {
                $requesterName = $requester->username ?? 'A user';
            }

            $subUpper = strtoupper($subsystem);
            $targetOffice = $officeCode ?: 'ADMIN';
            $message = $routedToAdmin
                ? "[Admin Fallback] {$requesterName} requested {$subUpper} edit access for '{$recordLabel}' (no Office Head assigned)."
                : "{$requesterName} requested {$subUpper} edit access for '{$recordLabel}'.";

            $url = $routedToAdmin ? '/admin/edit-requests' : '/head/requests';

            if ($subsystem === 'rdp') {
                RdpNotificationService::createNotification($targetOffice, $message, $url, $requester->id);
            } else {
                DtsNotificationService::createNotification($targetOffice, $message, $url);
            }
        } catch (\Throwable $e) {
            Log::warning('EditAccessRequestService notifyOnRequestSubmitted failed: ' . $e->getMessage());
        }
    }

    /**
     * Dispatch a notification when a request is approved or rejected.
     */
    protected static function notifyOnRequestReviewed(
        object $req,
        User $reviewer,
        bool $approved,
        ?string $remarks
    ): void {
        try {
            $reviewerName = trim(($reviewer->first_name ?? '') . ' ' . ($reviewer->last_name ?? ''));
            if ($reviewerName === '') {
                $reviewerName = $reviewer->username ?? 'Approver';
            }
            $subUpper = strtoupper((string) $req->subsystem);
            $label = $req->record_label ?: $req->record_id;
            $statusWord = $approved ? 'approved' : 'rejected';
            $remarksNote = ! empty(trim((string) $remarks)) ? ' Remarks: ' . trim((string) $remarks) : '';
            $message = "Your {$subUpper} edit access request for '{$label}' was {$statusWord} by {$reviewerName}.{$remarksNote}";

            $officeCode = $req->office_code ?: null;
            if (! $officeCode) {
                return;
            }

            if ($req->subsystem === 'rdp') {
                RdpNotificationService::createNotification($officeCode, $message, '/rdp/reports/nap-form-1', $reviewer->id);
            } else {
                DtsNotificationService::createNotification($officeCode, $message, '/dts/list/internal');
            }
        } catch (\Throwable $e) {
            Log::warning('EditAccessRequestService notifyOnRequestReviewed failed: ' . $e->getMessage());
        }
    }
}
