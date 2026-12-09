<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DtsCancellationService
{
    /** @var array<string, bool> In-request cache for Schema::hasTable checks */
    protected static array $tableExistsCache = [];

    /** @var array<string, bool> In-request cache for Schema::hasColumn checks */
    protected static array $columnExistsCache = [];

    protected static function hasTableCached(string $table): bool
    {
        if (!array_key_exists($table, self::$tableExistsCache)) {
            self::$tableExistsCache[$table] = Schema::hasTable($table);
        }
        return self::$tableExistsCache[$table];
    }

    protected static function hasColumnCached(string $table, string $column): bool
    {
        $key = $table . '.' . $column;
        if (!array_key_exists($key, self::$columnExistsCache)) {
            self::$columnExistsCache[$key] = Schema::hasColumn($table, $column);
        }
        return self::$columnExistsCache[$key];
    }

    public static function logsTable(): string
    {
        return self::hasTableCached('dts_transaction_logs')
            ? 'dts_transaction_logs'
            : 'sub_document_tracking_system_logs';
    }

    public static function isRevertReasonEnabled(): bool
    {
        return \Illuminate\Support\Facades\Cache::remember('dts_enable_revert_reason', 300, function () {
            $sysTable = self::hasTableCached('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
            if (!self::hasTableCached($sysTable)) {
                return true;
            }
            $val = DB::table($sysTable)->where('key', 'dts_enable_revert_reason')->value('value');
            return $val !== 'false';
        });
    }

    public static function isCancelReasonEnabled(): bool
    {
        return \Illuminate\Support\Facades\Cache::remember('dts_enable_cancel_reason', 300, function () {
            $sysTable = self::hasTableCached('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
            if (!self::hasTableCached($sysTable)) {
                return true;
            }
            $val = DB::table($sysTable)->where('key', 'dts_enable_cancel_reason')->value('value');
            return $val !== 'false';
        });
    }

    public static function clearReasonSettingsCache(): void
    {
        \Illuminate\Support\Facades\Cache::forget('dts_enable_revert_reason');
        \Illuminate\Support\Facades\Cache::forget('dts_enable_cancel_reason');
    }

    public static function logTypesTable(): ?string
    {
        if (self::hasTableCached('dts_transaction_log_types')) {
            return 'dts_transaction_log_types';
        }
        if (self::hasTableCached('sub_document_tracking_system_logs_types')) {
            return 'sub_document_tracking_system_logs_types';
        }
        return null;
    }

    protected static function ensureLogType(string $typeId, string $label, string $description): void
    {
        $table = self::logTypesTable();
        if (!$table) {
            return;
        }

        if (!DB::table($table)->where('type_id', $typeId)->exists()) {
            DB::table($table)->insert([
                'type_id' => $typeId,
                'type_label' => $label,
                'description' => $description,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public static function resolveUserOfficeCode(?User $user = null): ?string
    {
        $user = $user ?? auth()->user();
        if (!$user) {
            return null;
        }

        return $user->details?->office?->office_code
            ?? DocumentStorageService::resolveOfficeCode($user);
    }

    public static function resolveEffectiveCurrentOffice(object $transaction): string
    {
        $current = (string) ($transaction->current_office ?? '');
        $origin = (string) ($transaction->originated_from ?? '');

        return $current === 'ORIGIN' ? $origin : $current;
    }

    /**
     * Determine if ANY office other than the originating office has EVER received this transaction.
     *
     * Checks the immutable transaction logs first so that returning a document to Origin
     * (which resets dts_sequence_list steps > 1) never erases the fact that another office received it.
     */
    public static function hasBeenReceivedByAnotherOffice(
        string $transactionId,
        ?string $originatedFrom = null,
        ?string $transactionFlow = null
    ): bool {
        if ($originatedFrom === null || $originatedFrom === '') {
            $details = DB::table('dts_transaction_details')
                ->where('id', $transactionId)
                ->select('originated_from', 'transaction_flow')
                ->first();
            $originatedFrom = $details->originated_from ?? '';
            $transactionFlow = $transactionFlow ?? ($details->transaction_flow ?? null);
        }

        $logsTable = self::logsTable();

        $receivedInLogs = DB::table($logsTable)
            ->where('transaction_id', $transactionId)
            ->whereNotNull('office_code')
            ->where('office_code', '!=', '')
            ->where('office_code', '!=', $originatedFrom)
            ->where('office_code', '!=', 'ORIGIN')
            ->where(function ($q) {
                $q->where('type', 'received')
                    ->orWhereNotNull('date_in');
            })
            ->exists();

        if ($receivedInLogs) {
            return true;
        }

        // Fallback check on dts_sequence_list for legacy records without log entries
        if (!empty($transactionFlow)) {
            $flowId = DB::table('dts_transaction_flow')
                ->where('flow_code', $transactionFlow)
                ->value('id');

            if ($flowId) {
                $receivedInSeq = DB::table('dts_sequence_list')
                    ->where('control_id', $flowId)
                    ->where('sequence_ranking', '>', 1)
                    ->whereNotNull('office_code')
                    ->where('office_code', '!=', $originatedFrom)
                    ->where('office_code', '!=', 'ORIGIN')
                    ->whereNotNull('date_in')
                    ->exists();

                if ($receivedInSeq) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Soft Delete is allowed ONLY before any other office has received the transaction.
     */
    public static function canDelete(?object $transaction, ?User $user = null): bool
    {
        if (!$transaction) {
            return false;
        }

        $user = $user ?? auth()->user();
        if (!$user) {
            return false;
        }

        if (property_exists($transaction, 'is_active') && !$transaction->is_active) {
            return false;
        }

        $status = strtolower(trim((string) ($transaction->status ?? '')));
        if (in_array($status, ['completed', 'cancelled'], true)) {
            return false;
        }

        $txId = (string) ($transaction->transaction_id ?? $transaction->id ?? '');
        $originatedFrom = (string) ($transaction->originated_from ?? '');
        if ($txId === '' || $originatedFrom === '') {
            return false;
        }

        $isSadm = (bool) ($user->permissions?->is_sadm ?? false);
        $userOffice = self::resolveUserOfficeCode($user);
        $createdBy = isset($transaction->created_by) ? (int) $transaction->created_by : null;

        $isOriginAuthorized = $isSadm
            || ($userOffice !== null && $userOffice === $originatedFrom)
            || ($createdBy !== null && (int) $user->id === $createdBy);

        if (!$isOriginAuthorized) {
            return false;
        }

        return !self::hasBeenReceivedByAnotherOffice(
            $txId,
            $originatedFrom,
            $transaction->transaction_flow ?? null
        );
    }

    /**
     * A non-origin office currently holding (having received) the transaction can return it
     * to the originating office so the originating office can cancel it.
     */
    public static function canReturnForCancellation(?object $transaction, ?User $user = null): bool
    {
        if (!$transaction) {
            return false;
        }

        $user = $user ?? auth()->user();
        if (!$user) {
            return false;
        }

        if (property_exists($transaction, 'is_active') && !$transaction->is_active) {
            return false;
        }

        $status = strtolower(trim((string) ($transaction->status ?? '')));
        if (in_array($status, ['completed', 'cancelled', 'drafted'], true)) {
            return false;
        }

        $txId = (string) ($transaction->transaction_id ?? $transaction->id ?? '');
        $originatedFrom = (string) ($transaction->originated_from ?? '');
        $effectiveOffice = self::resolveEffectiveCurrentOffice($transaction);

        if ($txId === '' || $originatedFrom === '' || $effectiveOffice === '' || $effectiveOffice === $originatedFrom) {
            return false;
        }

        $isSadm = (bool) ($user->permissions?->is_sadm ?? false);
        $userOffice = self::resolveUserOfficeCode($user);

        if (!$isSadm && $userOffice !== $effectiveOffice) {
            return false;
        }

        return DtsReceiveGuardService::alreadyReceived($txId, $effectiveOffice);
    }

    /**
     * Resolve the station immediately preceding the transaction's current sequence step.
     *
     * @return array{sequence: int, office_code: string}|null
     */
    public static function resolvePreviousStation(object $transaction): ?array
    {
        $currentSeq = (int) ($transaction->sequence ?? 0);
        if ($currentSeq <= 1) {
            return null;
        }

        $prevSeq = $currentSeq - 1;
        $originatedFrom = (string) ($transaction->originated_from ?? '');
        $flowCode = (string) ($transaction->transaction_flow ?? '');

        if ($flowCode !== '') {
            $flowId = DB::table('dts_transaction_flow')
                ->where('flow_code', $flowCode)
                ->value('id');

            if ($flowId) {
                $prevStep = DB::table('dts_sequence_list')
                    ->where('control_id', $flowId)
                    ->where('sequence_ranking', $prevSeq)
                    ->first();

                if ($prevStep && !empty($prevStep->office_code)) {
                    $code = $prevStep->office_code;
                    if ($code === 'ORIGIN') {
                        $code = $originatedFrom;
                    } elseif ($code === '[H]') {
                        $officeTbl = self::hasTableCached('sys_office') ? 'sys_office' : 'office';
                        $clusterTbl = self::hasTableCached('sys_cluster') ? 'sys_cluster' : 'cluster';
                        $clusterCode = DB::table($officeTbl)->where('office_code', $originatedFrom)->value('cluster');
                        if ($clusterCode) {
                            $code = DB::table($clusterTbl)->where('cluster_code', $clusterCode)->value('cluster_head') ?: $originatedFrom;
                        } else {
                            $code = $originatedFrom;
                        }
                    }

                    return [
                        'sequence' => $prevSeq,
                        'office_code' => $code,
                    ];
                }
            }
        }

        if ($prevSeq === 1 && $originatedFrom !== '') {
            return [
                'sequence' => 1,
                'office_code' => $originatedFrom,
            ];
        }

        return null;
    }

    /**
     * A sender office that forwarded a transaction can REVERT the forward action as long as
     * the destination office has NOT received it yet. Reverting pulls it back into the sender's
     * Received Transactions page.
     */
    public static function canRevertForward(?object $transaction, ?User $user = null): bool
    {
        if (!$transaction) {
            return false;
        }

        $user = $user ?? auth()->user();
        if (!$user) {
            return false;
        }

        if (property_exists($transaction, 'is_active') && !$transaction->is_active) {
            return false;
        }

        $status = strtolower(trim((string) ($transaction->status ?? '')));
        if (in_array($status, ['completed', 'cancelled', 'drafted'], true)) {
            return false;
        }

        $txId = (string) ($transaction->transaction_id ?? $transaction->id ?? '');
        $effectiveCurrent = self::resolveEffectiveCurrentOffice($transaction);
        if ($txId === '' || $effectiveCurrent === '') {
            return false;
        }

        // Cannot revert if the destination office has already received it
        if (DtsReceiveGuardService::alreadyReceived($txId, $effectiveCurrent)) {
            return false;
        }

        $prev = self::resolvePreviousStation($transaction);
        if (!$prev || empty($prev['office_code'])) {
            return false;
        }

        $isSadm = (bool) ($user->permissions?->is_sadm ?? false);
        $userOffice = self::resolveUserOfficeCode($user);

        return $isSadm || ($userOffice !== null && $userOffice === $prev['office_code']);
    }

    /**
     * Cancel Transaction is allowed on the Received Transactions page when the originating office
     * currently holds (has received/reverted/returned) the transaction.
     */
    public static function canCancel(?object $transaction, ?User $user = null): bool
    {
        if (!$transaction) {
            return false;
        }

        $user = $user ?? auth()->user();
        if (!$user) {
            return false;
        }

        if (property_exists($transaction, 'is_active') && !$transaction->is_active) {
            return false;
        }

        $status = strtolower(trim((string) ($transaction->status ?? '')));
        if (in_array($status, ['completed', 'cancelled', 'drafted'], true)) {
            return false;
        }

        $txId = (string) ($transaction->transaction_id ?? $transaction->id ?? '');
        $originatedFrom = (string) ($transaction->originated_from ?? '');
        $effectiveOffice = self::resolveEffectiveCurrentOffice($transaction);

        if ($txId === '' || $originatedFrom === '' || $effectiveOffice !== $originatedFrom) {
            return false;
        }

        $isSadm = (bool) ($user->permissions?->is_sadm ?? false);
        $userOffice = self::resolveUserOfficeCode($user);
        $createdBy = isset($transaction->created_by) ? (int) $transaction->created_by : null;

        $isOriginAuthorized = $isSadm
            || ($userOffice !== null && $userOffice === $originatedFrom)
            || ($createdBy !== null && (int) $user->id === $createdBy);

        if (!$isOriginAuthorized) {
            return false;
        }

        return DtsReceiveGuardService::alreadyReceived($txId, $originatedFrom);
    }

    /**
     * Revert an unreceived forward action, pulling the transaction back to the sender's
     * Received Transactions queue so they can re-forward or cancel it.
     *
     * @throws \Exception
     */
    public static function revertForwardedTransaction(
        string $transactionId,
        ?int $userId = null,
        ?string $reason = null
    ): array {
        $userId = $userId ?? auth()->id();
        $user = $userId ? User::find($userId) : auth()->user();

        if (!$user) {
            throw new \Exception('Authentication required.');
        }

        return DB::transaction(function () use ($transactionId, $userId, $user, $reason) {
            $trans = DB::table('dts_transactions as dt')
                ->join('dts_transaction_details as dtd', 'dtd.id', '=', 'dt.transaction_id')
                ->where('dt.transaction_id', $transactionId)
                ->select(
                    'dt.transaction_id',
                    'dt.status',
                    'dt.sequence',
                    'dt.current_office',
                    'dtd.created_by',
                    'dtd.originated_from',
                    'dtd.transaction_flow',
                    'dtd.control_number',
                    'dtd.is_active'
                )
                ->lockForUpdate()
                ->first();

            if (!$trans || !$trans->is_active) {
                throw new \Exception('Transaction not found.');
            }

            $effectiveCurrent = self::resolveEffectiveCurrentOffice($trans);
            if (DtsReceiveGuardService::alreadyReceived($transactionId, $effectiveCurrent)) {
                throw new \Exception("Cannot revert: {$effectiveCurrent} has already received this transaction. Ask {$effectiveCurrent} to return it for cancellation first.");
            }

            if (!self::canRevertForward($trans, $user)) {
                throw new \Exception('Unauthorized: Only the office that forwarded this transaction can revert it.');
            }

            $prev = self::resolvePreviousStation($trans);
            if (!$prev) {
                throw new \Exception('Unable to resolve the previous station to revert to.');
            }

            $prevSeq = $prev['sequence'];
            $prevOffice = $prev['office_code'];
            $now = now();

            // Roll back transaction pointers to previous office
            DB::table('dts_transactions')
                ->where('transaction_id', $transactionId)
                ->update([
                    'current_office' => $prevOffice,
                    'sequence' => $prevSeq,
                    'status' => 'ongoing',
                ]);

            DB::table('dts_transaction_details')
                ->where('id', $transactionId)
                ->update([
                    'current_office_hold' => $prevOffice,
                    'status' => 'ongoing',
                ]);

            // Reopen previous step in dts_sequence_list
            $flow = DB::table('dts_transaction_flow')
                ->where('flow_code', $trans->transaction_flow)
                ->first();

            if ($flow) {
                DB::table('dts_sequence_list')
                    ->where('control_id', $flow->id)
                    ->where('sequence_ranking', $prevSeq)
                    ->update([
                        'date_out' => null,
                        'account_forwarded' => null,
                        'total_time_completed' => null,
                    ]);
            }

            $logsTable = self::logsTable();

            // Remove pending unreceived forwarded log for destination office so it leaves their Incoming queue
            DB::table($logsTable)
                ->where('transaction_id', $transactionId)
                ->where('office_code', $effectiveCurrent)
                ->whereNull('date_in')
                ->delete();

            // Insert a received log at the sender's office so it immediately appears on Received Transactions
            $noteText = trim((string) ($reason ?? ''));
            DB::table($logsTable)->insert([
                'transaction_id' => $transactionId,
                'office_code' => $prevOffice,
                'type' => 'received',
                'date_in' => $now,
                'date_out' => null,
                'notes' => 'Reverted forward to ' . $effectiveCurrent . ($noteText !== '' ? ': ' . $noteText : ' (pulled back to Received Transactions).'),
                'performed_by' => $userId,
            ]);

            return [
                'success' => true,
                'transaction_id' => $transactionId,
                'control_number' => $trans->control_number,
                'reverted_to' => $prevOffice,
                'reverted_from' => $effectiveCurrent,
            ];
        });
    }

    /**
     * Soft-delete a transaction before any other office has received it.
     *
     * @throws \Exception
     */
    public static function deleteTransaction(string $transactionId, ?int $userId = null, ?string $reason = null): array
    {
        $userId = $userId ?? auth()->id();
        $user = $userId ? User::find($userId) : auth()->user();

        if (!$user) {
            throw new \Exception('Authentication required.');
        }

        return DB::transaction(function () use ($transactionId, $userId, $user, $reason) {
            $trans = DB::table('dts_transactions as dt')
                ->join('dts_transaction_details as dtd', 'dtd.id', '=', 'dt.transaction_id')
                ->where('dt.transaction_id', $transactionId)
                ->select(
                    'dt.transaction_id',
                    'dt.status',
                    'dt.sequence',
                    'dt.current_office',
                    'dtd.created_by',
                    'dtd.originated_from',
                    'dtd.transaction_flow',
                    'dtd.control_number',
                    'dtd.is_active'
                )
                ->lockForUpdate()
                ->first();

            if (!$trans || !$trans->is_active) {
                throw new \Exception('Transaction not found.');
            }

            if (in_array(strtolower((string) $trans->status), ['completed', 'cancelled'], true)) {
                throw new \Exception('Completed or cancelled transactions cannot be deleted.');
            }

            if (self::hasBeenReceivedByAnotherOffice($transactionId, $trans->originated_from, $trans->transaction_flow)) {
                throw new \Exception('This transaction has already been received by another office and can no longer be deleted. It must be returned to the originating office and cancelled instead.');
            }

            if (!self::canDelete($trans, $user)) {
                throw new \Exception('Unauthorized: Only the originating office can delete this transaction.');
            }

            $detailUpdate = ['is_active' => false];
            if (self::hasColumnCached('dts_transaction_details', 'deleted_by')) {
                $detailUpdate['deleted_by'] = $userId;
            }
            if (self::hasColumnCached('dts_transaction_details', 'deleted_at')) {
                $detailUpdate['deleted_at'] = now();
            }

            DB::table('dts_transaction_details')
                ->where('id', $transactionId)
                ->update($detailUpdate);

            $logsTable = self::logsTable();
            DB::table($logsTable)
                ->where('transaction_id', $transactionId)
                ->whereNull('date_out')
                ->update(['date_out' => now()]);

            self::ensureLogType(
                'deleted',
                'Deleted',
                'The transaction was soft-deleted by the originating office before any other office received it.'
            );

            $noteText = trim((string) ($reason ?? ''));
            DB::table($logsTable)->insert([
                'transaction_id' => $transactionId,
                'office_code' => $trans->originated_from,
                'type' => 'deleted',
                'date_in' => now(),
                'date_out' => now(),
                'notes' => $noteText !== '' ? ('Soft-deleted: ' . $noteText) : 'Soft-deleted before any other office received the transaction.',
                'performed_by' => $userId,
            ]);

            return [
                'success' => true,
                'transaction_id' => $transactionId,
                'control_number' => $trans->control_number,
            ];
        });
    }

    /**
     * Return a transaction held by a non-origin office back to its originating office so the
     * originating office can cancel it.
     *
     * @throws \Exception
     */
    public static function returnToOriginForCancellation(
        string $transactionId,
        string $reason,
        ?int $userId = null
    ): array {
        $reason = trim($reason);
        if (self::isCancelReasonEnabled() && $reason === '') {
            throw new \Exception('Please provide a reason for returning this transaction for cancellation.');
        }

        if (!DtsWorkingHoursService::canProcessStationAction()) {
            throw new \Exception(DtsWorkingHoursService::getStationActionRestrictionNotice());
        }

        $userId = $userId ?? auth()->id();
        $user = $userId ? User::find($userId) : auth()->user();

        if (!$user) {
            throw new \Exception('Authentication required.');
        }

        return DB::transaction(function () use ($transactionId, $reason, $userId, $user) {
            $trans = DB::table('dts_transactions as dt')
                ->join('dts_transaction_details as dtd', 'dtd.id', '=', 'dt.transaction_id')
                ->where('dt.transaction_id', $transactionId)
                ->select(
                    'dt.transaction_id',
                    'dt.status',
                    'dt.sequence',
                    'dt.current_office',
                    'dtd.created_by',
                    'dtd.originated_from',
                    'dtd.transaction_flow',
                    'dtd.control_number',
                    'dtd.is_active'
                )
                ->lockForUpdate()
                ->first();

            if (!$trans || !$trans->is_active) {
                throw new \Exception('Transaction not found.');
            }

            if (!self::canReturnForCancellation($trans, $user)) {
                throw new \Exception('This transaction cannot be returned for cancellation from your current station.');
            }

            $holdingOffice = self::resolveEffectiveCurrentOffice($trans);
            $originatedFrom = $trans->originated_from;
            $now = now();

            $flow = DB::table('dts_transaction_flow')
                ->where('flow_code', $trans->transaction_flow)
                ->first();

            if ($flow) {
                $currentStep = DB::table('dts_sequence_list')
                    ->where('control_id', $flow->id)
                    ->where('sequence_ranking', $trans->sequence)
                    ->first();

                $duration = null;
                if ($currentStep && $currentStep->date_in) {
                    $duration = DtsWorkingHoursService::calculateDurationString($currentStep->date_in);
                }

                DB::table('dts_sequence_list')
                    ->where('control_id', $flow->id)
                    ->where('sequence_ranking', $trans->sequence)
                    ->update([
                        'date_out' => $now,
                        'account_forwarded' => $userId,
                        'action_needed' => 'Returned for Cancellation',
                        'note' => $reason,
                        'total_time_completed' => $duration,
                    ]);

                DB::table('dts_sequence_list')
                    ->where('control_id', $flow->id)
                    ->where('sequence_ranking', '>', 1)
                    ->update([
                        'date_in' => null,
                        'date_out' => null,
                        'account_received' => null,
                        'account_forwarded' => null,
                        'action_needed' => null,
                        'note' => null,
                        'total_time_completed' => null,
                    ]);

                DB::table('dts_sequence_list')
                    ->where('control_id', $flow->id)
                    ->where('sequence_ranking', 1)
                    ->update([
                        'date_in' => $now,
                        'date_out' => null,
                        'account_received' => $userId,
                        'account_forwarded' => null,
                        'action_needed' => 'Returned for Cancellation',
                        'note' => $reason,
                        'total_time_completed' => null,
                    ]);
            }

            $updateTrans = [
                'current_office' => $originatedFrom,
                'sequence' => 1,
                'status' => 'revision',
            ];
            if (self::hasColumnCached('dts_transactions', 'revision_requested_by_sequence')) {
                $updateTrans['revision_requested_by_sequence'] = $trans->sequence;
                $updateTrans['revision_requested_by_office'] = $holdingOffice;
            }

            DB::table('dts_transactions')
                ->where('transaction_id', $transactionId)
                ->update($updateTrans);

            DB::table('dts_transaction_details')
                ->where('id', $transactionId)
                ->update([
                    'current_office_hold' => $originatedFrom,
                    'status' => 'revision',
                    'action_needed' => 'Returned for Cancellation',
                ]);

            $logsTable = self::logsTable();

            // Close holding office's open log
            DB::table($logsTable)
                ->where('transaction_id', $transactionId)
                ->where('office_code', $holdingOffice)
                ->whereNull('date_out')
                ->update([
                    'date_out' => $now,
                    'notes' => 'Returned to ' . $originatedFrom . ' for cancellation' . ($reason !== '' ? ': ' . $reason : '.'),
                    'performed_by' => $userId,
                ]);

            self::ensureLogType(
                'returned',
                'Returned for Revision',
                'The transaction has been returned to the originating office.'
            );

            // Insert returned log for originating office
            DB::table($logsTable)->insert([
                'transaction_id' => $transactionId,
                'office_code' => $originatedFrom,
                'type' => 'returned',
                'date_in' => $now,
                'date_out' => null,
                'notes' => 'Returned for cancellation from ' . $holdingOffice . ($reason !== '' ? ': ' . $reason : '.'),
                'performed_by' => $userId,
            ]);

            DtsNotificationService::notifyReturnedForCancellation(
                $originatedFrom,
                $holdingOffice,
                $trans->control_number,
                $transactionId,
                $reason
            );

            return [
                'success' => true,
                'transaction_id' => $transactionId,
                'control_number' => $trans->control_number,
                'returned_to' => $originatedFrom,
            ];
        });
    }

    /**
     * Permanently cancel a transaction once it has been returned back to its originating office.
     *
     * @throws \Exception
     */
    public static function cancelTransaction(
        string $transactionId,
        string $reason,
        ?int $userId = null
    ): array {
        $reason = trim($reason);
        if (self::isCancelReasonEnabled() && $reason === '') {
            throw new \Exception('Please provide a reason for cancelling this transaction.');
        }

        $userId = $userId ?? auth()->id();
        $user = $userId ? User::find($userId) : auth()->user();

        if (!$user) {
            throw new \Exception('Authentication required.');
        }

        return DB::transaction(function () use ($transactionId, $reason, $userId, $user) {
            $trans = DB::table('dts_transactions as dt')
                ->join('dts_transaction_details as dtd', 'dtd.id', '=', 'dt.transaction_id')
                ->where('dt.transaction_id', $transactionId)
                ->select(
                    'dt.transaction_id',
                    'dt.status',
                    'dt.sequence',
                    'dt.current_office',
                    'dtd.created_by',
                    'dtd.originated_from',
                    'dtd.transaction_flow',
                    'dtd.control_number',
                    'dtd.is_active'
                )
                ->lockForUpdate()
                ->first();

            if (!$trans || !$trans->is_active) {
                throw new \Exception('Transaction not found.');
            }

            if (in_array(strtolower((string) $trans->status), ['completed', 'cancelled'], true)) {
                throw new \Exception('This transaction is already in a final state and cannot be cancelled.');
            }

            $effectiveOffice = self::resolveEffectiveCurrentOffice($trans);
            if ($effectiveOffice !== $trans->originated_from) {
                throw new \Exception('This transaction is currently held by another office (' . $effectiveOffice . '). It must be returned or reverted to the originating office (' . $trans->originated_from . ') before it can be cancelled.');
            }

            if (!self::canCancel($trans, $user)) {
                throw new \Exception('Unauthorized: Only the originating office holding this transaction on Received Transactions can cancel it.');
            }

            $now = now();

            DB::table('dts_transactions')
                ->where('transaction_id', $transactionId)
                ->update([
                    'status' => 'cancelled',
                    'current_office' => $trans->originated_from,
                ]);

            $detailUpdate = [
                'status' => 'cancelled',
                'current_office_hold' => $trans->originated_from,
                'action_needed' => 'Cancelled',
            ];
            if (self::hasColumnCached('dts_transaction_details', 'cancelled_by')) {
                $detailUpdate['cancelled_by'] = $userId;
            }
            if (self::hasColumnCached('dts_transaction_details', 'cancelled_at')) {
                $detailUpdate['cancelled_at'] = $now;
            }
            if (self::hasColumnCached('dts_transaction_details', 'cancellation_reason')) {
                $detailUpdate['cancellation_reason'] = $reason !== '' ? $reason : null;
            }

            DB::table('dts_transaction_details')
                ->where('id', $transactionId)
                ->update($detailUpdate);

            $logsTable = self::logsTable();

            // Close any open logs
            DB::table($logsTable)
                ->where('transaction_id', $transactionId)
                ->whereNull('date_out')
                ->update(['date_out' => $now]);

            self::ensureLogType(
                'cancelled',
                'Cancelled',
                'The transaction has been cancelled by the originating office.'
            );

            DB::table($logsTable)->insert([
                'transaction_id' => $transactionId,
                'office_code' => $trans->originated_from,
                'type' => 'cancelled',
                'date_in' => $now,
                'date_out' => $now,
                'notes' => $reason !== '' ? $reason : 'Cancelled by originating office.',
                'performed_by' => $userId,
            ]);

            // Notify all other offices that previously handled this transaction
            $involvedOffices = DB::table($logsTable)
                ->where('transaction_id', $transactionId)
                ->whereNotNull('office_code')
                ->where('office_code', '!=', '')
                ->where('office_code', '!=', $trans->originated_from)
                ->where('office_code', '!=', 'ORIGIN')
                ->distinct()
                ->pluck('office_code');

            foreach ($involvedOffices as $officeCode) {
                DtsNotificationService::notifyCancelled(
                    $officeCode,
                    $trans->originated_from,
                    $trans->control_number,
                    $transactionId,
                    $reason
                );
            }

            return [
                'success' => true,
                'transaction_id' => $transactionId,
                'control_number' => $trans->control_number,
            ];
        });
    }

    /**
     * Resolve display-friendly cancellation metadata for a transaction modal or tracking page.
     */
    public static function getCancellationSummary(?object $transaction): ?array
    {
        if (!$transaction || strtolower((string) ($transaction->status ?? '')) !== 'cancelled') {
            return null;
        }

        $txId = (string) ($transaction->transaction_id ?? $transaction->id ?? '');
        $cancelledBy = $transaction->cancelled_by ?? null;
        $cancelledAt = $transaction->cancelled_at ?? null;
        $reason = $transaction->cancellation_reason ?? null;

        if ($txId !== '' && ($cancelledBy === null || $cancelledAt === null || $reason === null)) {
            $cols = ['id'];
            if (self::hasColumnCached('dts_transaction_details', 'cancelled_by')) $cols[] = 'cancelled_by';
            if (self::hasColumnCached('dts_transaction_details', 'cancelled_at')) $cols[] = 'cancelled_at';
            if (self::hasColumnCached('dts_transaction_details', 'cancellation_reason')) $cols[] = 'cancellation_reason';

            if (count($cols) > 1) {
                $row = DB::table('dts_transaction_details')->where('id', $txId)->select($cols)->first();
                if ($row) {
                    $cancelledBy = $cancelledBy ?? ($row->cancelled_by ?? null);
                    $cancelledAt = $cancelledAt ?? ($row->cancelled_at ?? null);
                    $reason = $reason ?? ($row->cancellation_reason ?? null);
                }
            }
        }

        $cancelledByName = 'Originating Office';
        if ($cancelledBy) {
            $accDetailsTbl = self::hasTableCached('sys_account_details') ? 'sys_account_details' : 'account_details';
            $accTbl = self::hasTableCached('sys_account') ? 'sys_account' : 'account';
            $detail = DB::table($accDetailsTbl)->where('account_id', $cancelledBy)->first();
            if ($detail && (!empty($detail->first_name) || !empty($detail->last_name))) {
                $cancelledByName = trim(($detail->first_name ?? '') . ' ' . ($detail->last_name ?? ''));
            } else {
                $uname = DB::table($accTbl)->where('id', $cancelledBy)->value('username');
                if ($uname) {
                    $cancelledByName = $uname;
                }
            }
        }

        return [
            'cancelled_by' => $cancelledByName,
            'cancelled_at' => $cancelledAt ? \Carbon\Carbon::parse($cancelledAt)->format('M d, Y h:i A') : null,
            'reason' => $reason ?: 'No reason provided.',
        ];
    }
}
