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
        self::clearUnreceivedAutoHandleConfigCache();
    }

    /**
     * Retrieve the admin-configured auto-handling policy for unreceived forwarded DTS transactions.
     *
     * @return array{
     *   enabled: bool,
     *   action: string,
     *   trigger_mode: string,
     *   days: int,
     *   unit: string,
     *   day_mode: string,
     *   eod_time: string,
     *   eod_min_hours: int,
     *   warn_hours: int,
     *   scope: string
     * }
     */
    public static function getUnreceivedAutoHandleConfig(): array
    {
        return \Illuminate\Support\Facades\Cache::remember('dts_unreceived_auto_handle_config', 300, function () {
            $defaultEod = DtsWorkingHoursService::getEndHour() ?: '17:00';
            $defaults = [
                'enabled' => false,
                'action' => 'revert',
                'trigger_mode' => 'duration',
                'days' => 1,
                'unit' => 'days',
                'day_mode' => 'working',
                'eod_time' => $defaultEod,
                'eod_min_hours' => 0,
                'warn_hours' => 0,
                'scope' => 'all',
            ];

            $sysTable = self::hasTableCached('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
            if (!self::hasTableCached($sysTable)) {
                return $defaults;
            }

            $rows = DB::table($sysTable)
                ->whereIn('key', [
                    'dts_unreceived_auto_handle_enabled',
                    'dts_unreceived_auto_handle_action',
                    'dts_unreceived_auto_handle_trigger_mode',
                    'dts_unreceived_auto_handle_days',
                    'dts_unreceived_auto_handle_unit',
                    'dts_unreceived_auto_handle_day_mode',
                    'dts_unreceived_auto_handle_eod_time',
                    'dts_unreceived_auto_handle_eod_min_hours',
                    'dts_unreceived_auto_handle_warn_hours',
                    'dts_unreceived_auto_handle_scope',
                ])
                ->pluck('value', 'key');

            $action = (string) ($rows['dts_unreceived_auto_handle_action'] ?? 'revert');
            if (!in_array($action, ['revert', 'cancel'], true)) {
                $action = 'revert';
            }

            $triggerMode = (string) ($rows['dts_unreceived_auto_handle_trigger_mode'] ?? 'duration');
            if (!in_array($triggerMode, ['duration', 'end_of_day'], true)) {
                $triggerMode = 'duration';
            }

            $unit = (string) ($rows['dts_unreceived_auto_handle_unit'] ?? 'days');
            if (!in_array($unit, ['days', 'hours'], true)) {
                $unit = 'days';
            }

            $dayMode = (string) ($rows['dts_unreceived_auto_handle_day_mode'] ?? 'working');
            if (!in_array($dayMode, ['working', 'calendar'], true)) {
                $dayMode = 'working';
            }

            $scope = (string) ($rows['dts_unreceived_auto_handle_scope'] ?? 'all');
            if (!in_array($scope, ['all', 'initial_only'], true)) {
                $scope = 'all';
            }

            $maxVal = $unit === 'hours' ? 168 : 30;
            $days = isset($rows['dts_unreceived_auto_handle_days'])
                ? (int) $rows['dts_unreceived_auto_handle_days']
                : 1;
            $days = max(1, min($maxVal, $days));

            $eodTime = trim((string) ($rows['dts_unreceived_auto_handle_eod_time'] ?? $defaultEod));
            if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $eodTime)) {
                $eodTime = '17:00';
            }

            $eodMinHours = isset($rows['dts_unreceived_auto_handle_eod_min_hours'])
                ? (int) $rows['dts_unreceived_auto_handle_eod_min_hours']
                : 0;
            $eodMinHours = max(0, min(24, $eodMinHours));

            $warnHours = isset($rows['dts_unreceived_auto_handle_warn_hours'])
                ? (int) $rows['dts_unreceived_auto_handle_warn_hours']
                : 0;
            $warnHours = max(0, min(72, $warnHours));

            return [
                'enabled' => (($rows['dts_unreceived_auto_handle_enabled'] ?? 'false') === 'true'),
                'action' => $action,
                'trigger_mode' => $triggerMode,
                'days' => $days,
                'unit' => $unit,
                'day_mode' => $dayMode,
                'eod_time' => $eodTime,
                'eod_min_hours' => $eodMinHours,
                'warn_hours' => $warnHours,
                'scope' => $scope,
            ];
        });
    }

    public static function clearUnreceivedAutoHandleConfigCache(): void
    {
        \Illuminate\Support\Facades\Cache::forget('dts_unreceived_auto_handle_config');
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

        if ($txId !== '' && ($reason === null || $cancelledAt === null)) {
            $cancelLog = DB::table(self::logsTable())
                ->where('transaction_id', $txId)
                ->where('type', 'cancelled')
                ->orderByDesc('id')
                ->first();
            if ($cancelLog) {
                $cancelledBy = $cancelledBy ?? ($cancelLog->performed_by ?? null);
                $cancelledAt = $cancelledAt ?? ($cancelLog->date_in ?? null);
                $reason = $reason ?? ($cancelLog->notes ?? null);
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
        } elseif ($reason && str_starts_with($reason, 'Auto-cancelled by system')) {
            $cancelledByName = 'System (Auto-Cancelled)';
        }

        return [
            'cancelled_by' => $cancelledByName,
            'cancelled_at' => $cancelledAt ? \Carbon\Carbon::parse($cancelledAt)->format('M d, Y h:i A') : null,
            'reason' => $reason ?: 'No reason provided.',
        ];
    }

    /**
     * Resolve the timestamp when a transaction was forwarded to its current unreceived station.
     */
    public static function resolveForwardedAtTimestamp(object $transaction, ?array $prevStation = null): ?\Carbon\Carbon
    {
        $txId = (string) ($transaction->transaction_id ?? $transaction->id ?? '');
        $flowCode = (string) ($transaction->transaction_flow ?? '');
        $prevStation = $prevStation ?? self::resolvePreviousStation($transaction);

        // 1. Check previous step's date_out on dts_sequence_list
        if ($flowCode !== '' && $prevStation && !empty($prevStation['sequence'])) {
            $flowId = DB::table('dts_transaction_flow')
                ->where('flow_code', $flowCode)
                ->value('id');

            if ($flowId) {
                $dateOut = DB::table('dts_sequence_list')
                    ->where('control_id', $flowId)
                    ->where('sequence_ranking', (int) $prevStation['sequence'])
                    ->value('date_out');

                if (!empty($dateOut)) {
                    return DtsWorkingHoursService::resolveTime($dateOut);
                }
            }
        }

        // 2. Check latest forwarded log from the previous station
        $logsTable = self::logsTable();
        if ($txId !== '' && $prevStation && !empty($prevStation['office_code'])) {
            $fwdLog = DB::table($logsTable)
                ->where('transaction_id', $txId)
                ->where('office_code', $prevStation['office_code'])
                ->where('type', 'forwarded')
                ->orderByDesc('id')
                ->first();

            $ts = $fwdLog->date_out ?? $fwdLog->date_in ?? ($fwdLog->created_at ?? null);
            if (!empty($ts)) {
                return DtsWorkingHoursService::resolveTime($ts);
            }
        }

        // 3. Fallback to any latest log timestamp or transaction date_created
        if ($txId !== '') {
            $latestLog = DB::table($logsTable)
                ->where('transaction_id', $txId)
                ->orderByDesc('id')
                ->first();

            $ts = $latestLog->date_out ?? $latestLog->date_in ?? ($latestLog->created_at ?? null);
            if (!empty($ts)) {
                return DtsWorkingHoursService::resolveTime($ts);
            }
        }

        if (!empty($transaction->date_created)) {
            return DtsWorkingHoursService::resolveTime($transaction->date_created);
        }

        return null;
    }

    /**
     * Calculate elapsed days since a transaction was forwarded according to the configured day mode.
     */
    public static function calculateElapsedDaysForAutoHandle(
        \Carbon\Carbon $forwardedAt,
        string $dayMode = 'working',
        ?\Carbon\Carbon $now = null
    ): int {
        $now = $now ? DtsWorkingHoursService::resolveTime($now) : DtsWorkingHoursService::resolveTime();
        $forwardedAt = DtsWorkingHoursService::resolveTime($forwardedAt);

        if ($forwardedAt->greaterThanOrEqualTo($now)) {
            return 0;
        }

        if ($dayMode === 'calendar') {
            return (int) floor($forwardedAt->diffInSeconds($now, false) / 86400);
        }

        return DtsWorkingHoursService::calculateWorkingDays($forwardedAt, $now);
    }

    /**
     * Evaluate whether an unreceived forwarded transaction has reached its trigger deadline
     * or entered the pre-trigger warning window.
     *
     * @param array<string, mixed> $config
     * @return array{is_due: bool, should_warn: bool, seconds_remaining: int, threshold_label: string}
     */
    public static function evaluateUnreceivedTiming(
        \Carbon\Carbon $forwardedAt,
        array $config,
        ?\Carbon\Carbon $now = null
    ): array {
        $now = $now ? DtsWorkingHoursService::resolveTime($now) : DtsWorkingHoursService::resolveTime();
        $forwardedAt = DtsWorkingHoursService::resolveTime($forwardedAt);
        $triggerMode = (string) ($config['trigger_mode'] ?? 'duration');
        $dayMode = (string) ($config['day_mode'] ?? 'working');
        $warnHours = max(0, (int) ($config['warn_hours'] ?? 0));

        if ($triggerMode === 'end_of_day') {
            $eodTime = (string) ($config['eod_time'] ?? '17:00');
            if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $eodTime, $m)) {
                $eodHour = 17;
                $eodMin = 0;
            } else {
                $eodHour = (int) $m[1];
                $eodMin = (int) $m[2];
            }

            $minHours = max(0, (int) ($config['eod_min_hours'] ?? 0));
            $earliestEligible = $forwardedAt->copy()->addHours($minHours);
            $deadline = $earliestEligible->copy()->setTime($eodHour, $eodMin, 0);

            // If forwarded (plus minimum waiting hours) is already at/after that day's cutoff,
            // roll the deadline to the next day's cutoff.
            if ($earliestEligible->greaterThanOrEqualTo($deadline)) {
                $deadline->addDay();
            }

            // In working-day mode, ensure the cutoff lands on a working day when working hours are enabled
            if ($dayMode === 'working' && DtsWorkingHoursService::isEnabled()) {
                $guard = 0;
                while (!DtsWorkingHoursService::isWorkingDay($deadline) && $guard < 14) {
                    $deadline->addDay();
                    $guard++;
                }
            }

            $isDue = $now->greaterThanOrEqualTo($deadline);
            $secondsRemaining = $isDue ? 0 : max(0, (int) $now->diffInSeconds($deadline, false));
            $shouldWarn = !$isDue && $warnHours > 0 && $secondsRemaining <= ($warnHours * 3600);
            $label = 'end of day (' . $deadline->format('g:i A') . ')';

            return [
                'is_due' => $isDue,
                'should_warn' => $shouldWarn,
                'seconds_remaining' => $secondsRemaining,
                'threshold_label' => $label,
            ];
        }

        // Duration mode (days or hours)
        $value = max(1, (int) ($config['days'] ?? 1));
        $unit = (string) ($config['unit'] ?? 'days');
        $useWorking = ($dayMode === 'working') && DtsWorkingHoursService::isEnabled();

        if ($unit === 'hours') {
            $thresholdSeconds = $value * 3600;
            $unitWord = $value === 1 ? 'hour' : 'hours';
        } else {
            $thresholdSeconds = $useWorking
                ? $value * DtsWorkingHoursService::getDailyWorkingSeconds()
                : $value * 86400;
            $unitWord = $value === 1 ? 'day' : 'days';
        }

        if ($forwardedAt->greaterThanOrEqualTo($now)) {
            $elapsedSeconds = 0;
        } elseif ($useWorking) {
            $elapsedSeconds = DtsWorkingHoursService::calculateWorkingSeconds($forwardedAt, $now);
        } else {
            $elapsedSeconds = max(0, (int) $forwardedAt->diffInSeconds($now, false));
        }

        $isDue = $elapsedSeconds >= $thresholdSeconds;
        $secondsRemaining = $isDue ? 0 : max(0, $thresholdSeconds - $elapsedSeconds);
        $shouldWarn = !$isDue && $warnHours > 0 && $secondsRemaining <= ($warnHours * 3600);
        $label = $value . ' ' . ($dayMode === 'calendar' ? 'calendar ' : 'working ') . $unitWord;

        return [
            'is_due' => $isDue,
            'should_warn' => $shouldWarn,
            'seconds_remaining' => $secondsRemaining,
            'threshold_label' => $label,
        ];
    }

    /**
     * Format remaining seconds into a concise human-readable duration (e.g. "5 hours", "45 minutes").
     */
    protected static function formatRemainingDuration(int $seconds): string
    {
        if ($seconds <= 60) {
            return 'less than a minute';
        }
        $hours = (int) floor($seconds / 3600);
        $mins = (int) floor(($seconds % 3600) / 60);

        if ($hours > 0 && $mins > 0) {
            return $hours . ' ' . ($hours === 1 ? 'hour' : 'hours') . ' and ' . $mins . ' ' . ($mins === 1 ? 'minute' : 'minutes');
        }
        if ($hours > 0) {
            return $hours . ' ' . ($hours === 1 ? 'hour' : 'hours');
        }
        return $mins . ' ' . ($mins === 1 ? 'minute' : 'minutes');
    }

    /**
     * Scan for forwarded DTS transactions that have not been received by their destination office
     * past the admin-configured threshold, send pre-trigger warnings when configured, and
     * automatically revert or cancel overdue transactions.
     *
     * @return array{processed: int, reverted: int, cancelled: int, warned: int, skipped: int, transaction_ids: list<string>, warned_ids: list<string>}
     */
    public static function processStaleUnreceivedTransactions(
        ?\Carbon\Carbon $now = null,
        bool $forceWhenDisabled = false
    ): array {
        $config = self::getUnreceivedAutoHandleConfig();
        if (!$config['enabled'] && !$forceWhenDisabled) {
            return [
                'processed' => 0,
                'reverted' => 0,
                'cancelled' => 0,
                'warned' => 0,
                'skipped' => 0,
                'transaction_ids' => [],
                'warned_ids' => [],
            ];
        }

        $now = $now ? DtsWorkingHoursService::resolveTime($now) : DtsWorkingHoursService::resolveTime();
        $query = DB::table('dts_transactions as dt')
            ->join('dts_transaction_details as dtd', 'dtd.id', '=', 'dt.transaction_id')
            ->where('dtd.is_active', true)
            ->whereNotIn(DB::raw('LOWER(dt.status)'), ['completed', 'cancelled', 'drafted'])
            ->where('dt.sequence', '>', 1);

        if (self::hasColumnCached('dts_transactions', 'pending_working_hours_dispatch')) {
            $query->where(function ($q) {
                $q->whereNull('dt.pending_working_hours_dispatch')
                    ->orWhere('dt.pending_working_hours_dispatch', false);
            });
        }

        if ($config['scope'] === 'initial_only') {
            $query->where('dt.sequence', 2);
        }

        $selectCols = [
            'dt.transaction_id',
            'dt.status',
            'dt.sequence',
            'dt.current_office',
            'dtd.created_by',
            'dtd.originated_from',
            'dtd.transaction_flow',
            'dtd.control_number',
            'dtd.is_active',
        ];
        if (self::hasColumnCached('dts_transaction_details', 'date_created')) {
            $selectCols[] = 'dtd.date_created';
        }

        $candidates = $query->select($selectCols)->get();

        $reverted = 0;
        $cancelled = 0;
        $warned = 0;
        $skipped = 0;
        $processedIds = [];
        $warnedIds = [];

        foreach ($candidates as $trans) {
            $txId = (string) $trans->transaction_id;
            $effectiveCurrent = self::resolveEffectiveCurrentOffice($trans);
            if ($txId === '' || $effectiveCurrent === '') {
                $skipped++;
                continue;
            }

            if (DtsReceiveGuardService::alreadyReceived($txId, $effectiveCurrent)) {
                $skipped++;
                continue;
            }

            $prev = self::resolvePreviousStation($trans);
            if (!$prev || empty($prev['office_code'])) {
                $skipped++;
                continue;
            }

            if ($config['scope'] === 'initial_only' && $prev['office_code'] !== (string) $trans->originated_from) {
                $skipped++;
                continue;
            }

            $forwardedAt = self::resolveForwardedAtTimestamp($trans, $prev);
            if (!$forwardedAt) {
                $skipped++;
                continue;
            }

            $timing = self::evaluateUnreceivedTiming($forwardedAt, $config, $now);

            if (!$timing['is_due']) {
                if ($timing['should_warn']) {
                    $warnCacheKey = 'dts_unreceived_warned:' . md5($txId . '|' . $trans->sequence . '|' . $effectiveCurrent . '|' . $forwardedAt->timestamp);
                    if (\Illuminate\Support\Facades\Cache::add($warnCacheKey, true, now()->addDays(7))) {
                        DtsNotificationService::notifyAutoHandleWarning(
                            $effectiveCurrent,
                            $prev['office_code'],
                            (string) $trans->control_number,
                            $txId,
                            $config['action'],
                            self::formatRemainingDuration($timing['seconds_remaining'])
                        );
                        $warned++;
                        $warnedIds[] = $txId;
                    } else {
                        $skipped++;
                    }
                } else {
                    $skipped++;
                }
                continue;
            }

            try {
                $didHandle = $config['action'] === 'cancel'
                    ? self::systemCancelUnreceivedTransaction($txId, $config['days'], $config['day_mode'], $now, $timing['threshold_label'])
                    : self::systemRevertUnreceivedTransaction($txId, $config['days'], $config['day_mode'], $now, $timing['threshold_label']);

                if ($didHandle) {
                    if ($config['action'] === 'cancel') {
                        $cancelled++;
                    } else {
                        $reverted++;
                    }
                    $processedIds[] = $txId;
                } else {
                    $skipped++;
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error(
                    'DtsCancellationService::processStaleUnreceivedTransactions failed for ' . $txId . ': ' . $e->getMessage()
                );
                $skipped++;
            }
        }

        return [
            'processed' => $reverted + $cancelled,
            'reverted' => $reverted,
            'cancelled' => $cancelled,
            'warned' => $warned,
            'skipped' => $skipped,
            'transaction_ids' => $processedIds,
            'warned_ids' => $warnedIds,
        ];
    }

    /**
     * System-initiated revert of an unreceived forwarded transaction back to the sender's
     * Received Transactions queue.
     */
    protected static function systemRevertUnreceivedTransaction(
        string $transactionId,
        int $thresholdDays,
        string $dayMode,
        \Carbon\Carbon $now,
        ?string $thresholdLabel = null
    ): bool {
        return DB::transaction(function () use ($transactionId, $thresholdDays, $dayMode, $now, $thresholdLabel) {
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
                return false;
            }

            if (in_array(strtolower((string) $trans->status), ['completed', 'cancelled', 'drafted'], true)) {
                return false;
            }

            $effectiveCurrent = self::resolveEffectiveCurrentOffice($trans);
            if ($effectiveCurrent === '' || DtsReceiveGuardService::alreadyReceived($transactionId, $effectiveCurrent)) {
                return false;
            }

            $prev = self::resolvePreviousStation($trans);
            if (!$prev || empty($prev['office_code'])) {
                return false;
            }

            $prevSeq = $prev['sequence'];
            $prevOffice = $prev['office_code'];
            $label = $thresholdLabel ?: ($thresholdDays . ' ' . ($dayMode === 'calendar' ? 'calendar ' : 'working ') . ($thresholdDays === 1 ? 'day' : 'days'));
            $note = "Auto-reverted by system: unreceived by {$effectiveCurrent} within {$label} (returned to Received Transactions).";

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

            // Remove pending unreceived log for destination office so it leaves their Incoming queue
            DB::table($logsTable)
                ->where('transaction_id', $transactionId)
                ->where('office_code', $effectiveCurrent)
                ->whereNull('date_in')
                ->delete();

            // Insert a received log at the sender's office so it reappears on Received Transactions
            DB::table($logsTable)->insert([
                'transaction_id' => $transactionId,
                'office_code' => $prevOffice,
                'type' => 'received',
                'date_in' => $now,
                'date_out' => null,
                'notes' => $note,
                'performed_by' => null,
            ]);

            DtsNotificationService::notifyAutoRevertedUnreceived(
                $prevOffice,
                $effectiveCurrent,
                (string) $trans->control_number,
                $transactionId,
                $thresholdDays,
                $dayMode,
                $label
            );

            return true;
        });
    }

    /**
     * System-initiated permanent cancellation of an unreceived forwarded transaction.
     */
    protected static function systemCancelUnreceivedTransaction(
        string $transactionId,
        int $thresholdDays,
        string $dayMode,
        \Carbon\Carbon $now,
        ?string $thresholdLabel = null
    ): bool {
        return DB::transaction(function () use ($transactionId, $thresholdDays, $dayMode, $now, $thresholdLabel) {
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
                return false;
            }

            if (in_array(strtolower((string) $trans->status), ['completed', 'cancelled', 'drafted'], true)) {
                return false;
            }

            $effectiveCurrent = self::resolveEffectiveCurrentOffice($trans);
            if ($effectiveCurrent === '' || DtsReceiveGuardService::alreadyReceived($transactionId, $effectiveCurrent)) {
                return false;
            }

            $label = $thresholdLabel ?: ($thresholdDays . ' ' . ($dayMode === 'calendar' ? 'calendar ' : 'working ') . ($thresholdDays === 1 ? 'day' : 'days'));
            $reason = "Auto-cancelled by system: unreceived by {$effectiveCurrent} within {$label}.";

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
                $detailUpdate['cancelled_by'] = null;
            }
            if (self::hasColumnCached('dts_transaction_details', 'cancelled_at')) {
                $detailUpdate['cancelled_at'] = $now;
            }
            if (self::hasColumnCached('dts_transaction_details', 'cancellation_reason')) {
                $detailUpdate['cancellation_reason'] = $reason;
            }

            DB::table('dts_transaction_details')
                ->where('id', $transactionId)
                ->update($detailUpdate);

            $logsTable = self::logsTable();

            // Remove any pending unreceived log so it leaves destination office's Incoming queue
            DB::table($logsTable)
                ->where('transaction_id', $transactionId)
                ->where('office_code', $effectiveCurrent)
                ->whereNull('date_in')
                ->delete();

            // Close any remaining open logs
            DB::table($logsTable)
                ->where('transaction_id', $transactionId)
                ->whereNull('date_out')
                ->update(['date_out' => $now]);

            self::ensureLogType(
                'cancelled',
                'Cancelled',
                'The transaction has been cancelled.'
            );

            DB::table($logsTable)->insert([
                'transaction_id' => $transactionId,
                'office_code' => $trans->originated_from,
                'type' => 'cancelled',
                'date_in' => $now,
                'date_out' => $now,
                'notes' => $reason,
                'performed_by' => null,
            ]);

            // Notify originating office, destination office, and any other involved offices
            $involvedOffices = DB::table($logsTable)
                ->where('transaction_id', $transactionId)
                ->whereNotNull('office_code')
                ->where('office_code', '!=', '')
                ->where('office_code', '!=', 'ORIGIN')
                ->distinct()
                ->pluck('office_code')
                ->push($trans->originated_from)
                ->push($effectiveCurrent)
                ->filter()
                ->unique()
                ->values();

            foreach ($involvedOffices as $officeCode) {
                DtsNotificationService::notifyAutoCancelledUnreceived(
                    (string) $officeCode,
                    $effectiveCurrent,
                    (string) $trans->control_number,
                    $transactionId,
                    $thresholdDays,
                    $dayMode,
                    $label
                );
            }

            return true;
        });
    }

    /**
     * Fetch the full chronological audit log history for a DTS transaction from dts_transaction_logs,
     * enriched with office names, performer names, and display-friendly event badges.
     *
     * @return list<array{
     *   id: int,
     *   office_code: string,
     *   office_name: string,
     *   type: string,
     *   event_label: string,
     *   badge_bg: string,
     *   badge_color: string,
     *   date_in: ?string,
     *   date_out: ?string,
     *   performed_by_name: string,
     *   notes: string,
     *   is_pending_receipt: bool
     * }>
     */
    public static function getTransactionAuditLogs(?string $transactionId): array
    {
        if (!$transactionId) {
            return [];
        }

        $logsTable = self::logsTable();
        if (!self::hasTableCached($logsTable)) {
            return [];
        }

        $rows = DB::table($logsTable)
            ->where('transaction_id', $transactionId)
            ->orderBy('id', 'asc')
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $officeTbl = self::hasTableCached('sys_office') ? 'sys_office' : 'office';
        $officeCodes = $rows->pluck('office_code')->filter()->unique()->values()->all();
        $officeNames = !empty($officeCodes)
            ? DB::table($officeTbl)->whereIn('office_code', $officeCodes)->pluck('office_name', 'office_code')->all()
            : [];

        $actorIds = $rows->pluck('performed_by')->filter()->map(fn ($v) => (int) $v)->unique()->values()->all();
        $actorNames = [];
        if (!empty($actorIds)) {
            $accDetailsTbl = self::hasTableCached('sys_account_details') ? 'sys_account_details' : 'account_details';
            $accTbl = self::hasTableCached('sys_account') ? 'sys_account' : 'account';

            $details = DB::table($accDetailsTbl)
                ->whereIn('account_id', $actorIds)
                ->select('account_id', 'first_name', 'last_name')
                ->get();
            foreach ($details as $d) {
                $full = trim(($d->first_name ?? '') . ' ' . ($d->last_name ?? ''));
                if ($full !== '') {
                    $actorNames[(int) $d->account_id] = $full;
                }
            }

            $missingIds = array_values(array_diff($actorIds, array_keys($actorNames)));
            if (!empty($missingIds)) {
                $unames = DB::table($accTbl)->whereIn('id', $missingIds)->pluck('username', 'id')->all();
                foreach ($unames as $uid => $uname) {
                    $actorNames[(int) $uid] = (string) $uname;
                }
            }
        }

        $result = [];
        foreach ($rows as $row) {
            $type = strtolower(trim((string) ($row->type ?? '')));
            $notes = trim((string) ($row->notes ?? ''));
            $isPendingReceipt = ($type === 'forwarded' && empty($row->date_in) && empty($row->date_out));
            $isForwardedWithoutReceipt = (empty($row->date_in) && !empty($row->date_out));

            $isAutoRevert = str_starts_with($notes, 'Auto-reverted by system');
            $isManualRevert = str_starts_with($notes, 'Reverted forward to');
            $isAutoCancel = str_starts_with($notes, 'Auto-cancelled by system');

            if ($isAutoRevert) {
                $label = 'Auto-Reverted';
                $bg = '#fef3c7';
                $color = '#b45309';
            } elseif ($isManualRevert) {
                $label = 'Reverted';
                $bg = '#fef3c7';
                $color = '#b45309';
            } elseif ($isAutoCancel) {
                $label = 'Auto-Cancelled';
                $bg = '#fee2e2';
                $color = '#b91c1c';
            } elseif ($isForwardedWithoutReceipt) {
                $label = 'Forwarded (No Receipt)';
                $bg = '#fef3c7';
                $color = '#b45309';
            } elseif ($isPendingReceipt) {
                $label = 'Pending Receipt';
                $bg = '#e0f2fe';
                $color = '#0369a1';
            } else {
                [$label, $bg, $color] = match ($type) {
                    'created' => ['Created', '#ede9fe', '#6d28d9'],
                    'received' => ['Received', '#dcfce7', '#166534'],
                    'forwarded' => ['Forwarded', '#dbeafe', '#1d4ed8'],
                    'returned' => ['Returned', '#ffedd5', '#c2410c'],
                    'completed' => ['Completed', '#d1fae5', '#047857'],
                    'cancelled' => ['Cancelled', '#fee2e2', '#b91c1c'],
                    'deleted' => ['Deleted', '#f1f5f9', '#475569'],
                    default => [$type !== '' ? ucfirst($type) : 'Activity', '#f1f5f9', '#334155'],
                };
            }

            $performedById = !empty($row->performed_by) ? (int) $row->performed_by : null;
            if ($performedById && isset($actorNames[$performedById])) {
                $actorName = $actorNames[$performedById];
            } elseif ($isAutoRevert || $isAutoCancel || str_contains($notes, 'automatically')) {
                $actorName = 'System';
            } else {
                $actorName = '—';
            }

            $officeCode = (string) ($row->office_code ?? '');
            $result[] = [
                'id' => (int) ($row->id ?? 0),
                'office_code' => $officeCode !== '' ? $officeCode : '—',
                'office_name' => $officeNames[$officeCode] ?? ($officeCode !== '' ? $officeCode : '—'),
                'type' => $type,
                'event_label' => $label,
                'badge_bg' => $bg,
                'badge_color' => $color,
                'date_in' => $row->date_in ? \Carbon\Carbon::parse($row->date_in)->format('M d, Y · h:i A') : null,
                'date_out' => $row->date_out ? \Carbon\Carbon::parse($row->date_out)->format('M d, Y · h:i A') : null,
                'performed_by_name' => $actorName,
                'notes' => $notes !== '' ? $notes : '—',
                'is_pending_receipt' => $isPendingReceipt,
            ];
        }

        return $result;
    }
}
