<?php
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\On;
use Livewire\Volt\Component;
use Livewire\WithPagination;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Carbon\Carbon;

new #[Layout('layouts.dts')] #[Title('Received Transactions - Document Tracking System')] class extends Component {
    use WithPagination;
    use WithFileUploads;

    #[On('dts-transaction-updated')]
    #[On('refresh-transactions')]
    /**
     * Refreshes transactions list data.
     * @return void
     */
    public function refreshTransactionsList(): void
    {
        $this->resetPage();
    }

    public string $searchQuery = '';
    public int $perPage = 10;
    public string $layoutMode = 'table';
    public string $successMessage = '';
    public string $errorMessage = '';

    // Forward Modal State
    public bool $showForwardModal = false;
    public string $forwardTransId = '';
    public array $forwardTransData = [];
    public string $actionNeeded = '';
    public string $forwardToOfficeCode = '';
    public string $notes = '';

    // Forward HUB Selection Modal State
    public bool $showForwardHubModal = false;
    public string $forwardHubSearch = '';
    public array $forwardHubOffices = [];
    public array $forwardHubTempSelected = [];

    // Cancel / Return for Cancellation Modal State
    public bool $showCancelActionModal = false;
    public string $cancelModalMode = 'cancel'; // 'cancel' | 'return_for_cancel'
    public string $cancelTargetId = '';
    public string $cancelTargetControlNo = '';
    public string $cancelTargetOrigin = '';
    public string $cancelReason = '';
    public string $cancelActionError = '';

    public function openCancelActionModal(
        string $transactionId,
        string $mode = 'cancel',
        string $controlNumber = '',
        string $originOffice = ''
    ): void {
        $this->clearMessages();
        $this->cancelTargetId = $transactionId;
        $this->cancelModalMode = in_array($mode, ['cancel', 'return_for_cancel'], true) ? $mode : 'cancel';
        $this->cancelTargetControlNo = $controlNumber;
        $this->cancelTargetOrigin = $originOffice;
        $this->cancelReason = '';
        $this->cancelActionError = '';
        $this->showCancelActionModal = true;
    }

    public function closeCancelActionModal(): void
    {
        $this->showCancelActionModal = false;
        $this->cancelTargetId = '';
        $this->cancelTargetControlNo = '';
        $this->cancelTargetOrigin = '';
        $this->cancelReason = '';
        $this->cancelActionError = '';
    }

    public function confirmCancelAction(?string $mode = null, ?string $reason = null, ?string $transactionId = null): void
    {
        $targetId = !empty($transactionId) ? $transactionId : $this->cancelTargetId;
        if (empty($targetId)) {
            return;
        }

        $activeMode = !empty($mode) ? $mode : $this->cancelModalMode;
        $activeReason = $reason !== null ? $reason : $this->cancelReason;
        $this->cancelActionError = '';

        try {
            if ($activeMode === 'return_for_cancel') {
                $res = \App\Services\DtsCancellationService::returnToOriginForCancellation(
                    $targetId,
                    $activeReason,
                    auth()->id()
                );
                $this->closeCancelActionModal();
                $this->dispatch('close-dts-cancel-modal');
                $this->closeForwardModal();
                $this->refreshTransactionsList();
                $this->dispatch('dts-transaction-updated');
                $this->successMessage = "Transaction '{$res['control_number']}' has been returned to {$res['returned_to']} for cancellation.";
            } else {
                $res = \App\Services\DtsCancellationService::cancelTransaction(
                    $targetId,
                    $activeReason,
                    auth()->id()
                );
                $this->closeCancelActionModal();
                $this->dispatch('close-dts-cancel-modal');
                $this->closeForwardModal();
                $this->refreshTransactionsList();
                $this->dispatch('dts-transaction-updated');
                $this->successMessage = "Transaction '{$res['control_number']}' has been permanently cancelled.";
            }
        } catch (\Throwable $e) {
            $this->cancelActionError = $e->getMessage();
            $this->dispatch('dts-cancel-modal-error', message: $e->getMessage());
        }
    }

    /**
     * Displays the forward hub modal.
     * @return void
     */
    public function openForwardHubModal(): void
    {
        $this->forwardHubTempSelected = $this->forwardHubOffices;
        $this->forwardHubSearch = '';
        $this->showForwardHubModal = true;
    }

    /**
     * Closes the forward hub modal.
     * @return void
     */
    public function closeForwardHubModal(): void
    {
        $this->showForwardHubModal = false;
        $this->forwardHubSearch = '';
    }

    /**
     * Toggles the forward hub office setting or state.
     *
     * @param string $officeCode
     *
     * @return void
     */
    public function toggleForwardHubOffice(string $officeCode): void
    {
        $userOfficeCode = auth()->user()?->details?->office?->office_code 
            ?? \App\Services\DocumentStorageService::resolveOfficeCode(auth()->user());

        if ($officeCode === $userOfficeCode || in_array($officeCode, ['ORIGIN', '[H]', '[HUB]'])) {
            return;
        }

        if (in_array('ALL', $this->forwardHubTempSelected)) {
            $allActive = collect($this->availableTargetOffices)
                ->pluck('office_code')
                ->filter(fn($c) => $c !== $userOfficeCode && !in_array($c, ['ORIGIN', '[H]', '[HUB]', 'ALL']))
                ->toArray();
            $this->forwardHubTempSelected = array_values(array_diff($allActive, [$officeCode]));
            return;
        }

        if (in_array($officeCode, $this->forwardHubTempSelected)) {
            $this->forwardHubTempSelected = array_values(array_diff($this->forwardHubTempSelected, [$officeCode]));
        } else {
            $this->forwardHubTempSelected[] = $officeCode;
        }
    }

    /**
     * Selects all forward hub offices and populates the details panel.
     * @return void
     */
    public function selectAllForwardHubOffices(): void
    {
        $this->forwardHubTempSelected = ['ALL'];
    }

    /**
     * Resets forward hub offices and clears active selections.
     * @return void
     */
    public function clearForwardHubOffices(): void
    {
        $this->forwardHubTempSelected = [];
    }

    /**
     * Filters and queries forward hub modal based on criteria.
     * @return void
     */
    public function applyForwardHubModal(): void
    {
        $this->forwardHubOffices = $this->forwardHubTempSelected;
        $this->showForwardHubModal = false;
        $this->forwardHubSearch = '';
    }

    /**
     * Deletes or deactivates the specified forward hub office.
     *
     * @param int $index
     *
     * @return void
     */
    public function removeForwardHubOffice(int $index): void
    {
        if (isset($this->forwardHubOffices[$index])) {
            array_splice($this->forwardHubOffices, $index, 1);
        }
    }

    /**
     * Initializes component state, authorization gates, and default configurations.
     * @return void
     */
    public function mount(): void
    {
        $perms = auth()->user()?->permissions;
        if ($perms && !$perms->is_sadm && !$perms->can_access_dts) {
            abort(403, 'Unauthorized access to DTS.');
        }

        $this->actionNeeded = $this->actionOptions[0] ?? 'For Approval';
    }

    /**
     * Retrieves and populates action options property data.
     * @return array
     */
    public function getActionOptionsProperty(): array
    {
        return \App\Services\DtsRoutingService::getActionOptions();
    }

    /**
     * Retrieves and populates available target offices property data.
     */
    public function getAvailableTargetOfficesProperty()
    {
        $userOfficeCode = auth()->user()?->details?->office?->office_code 
            ?? \App\Services\DocumentStorageService::resolveOfficeCode(auth()->user());
        return \App\Services\DtsRoutingService::getAvailableTargetOffices($userOfficeCode);
    }

    /**
     * Toggles the layout setting or state.
     * @return void
     */
    public function toggleLayout(): void
    {
        $this->layoutMode = $this->layoutMode === 'table' ? 'box' : 'table';
    }

    /**
     * Lifecycle hook executed before updating the search query property.
     * @return void
     */
    public function updatingSearchQuery(): void
    {
        $this->resetPage();
    }

    /**
     * Resets messages and clears active selections.
     * @return void
     */
    public function clearMessages(): void
    {
        $this->successMessage = '';
        $this->errorMessage = '';
    }

    /**
     * Displays the forward modal.
     *
     * @param string $transactionId
     *
     * @return void
     */
    public function openForwardModal(string $transactionId): void
    {
        $this->clearMessages();
        $userOfficeCode = auth()->user()?->details?->office?->office_code 
            ?? \App\Services\DocumentStorageService::resolveOfficeCode(auth()->user());

        $t = DB::table('dts_transactions as dt')
            ->join('dts_transaction_details as dtd', 'dtd.id', '=', 'dt.transaction_id')
            ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office') . ' as originated_office', 'originated_office.office_code', '=', 'dtd.originated_from')
            ->leftJoin('dts_transaction_flow as flow', 'flow.flow_code', '=', 'dtd.transaction_flow')
            ->where('dt.transaction_id', $transactionId)
            ->select(
                'dt.transaction_id',
                'dt.status',
                'dt.sequence',
                'dt.current_office',
                'dtd.control_number',
                'dtd.subject',
                'dtd.originated_from',
                'dtd.created_by',
                'dtd.is_active',
                'dtd.transaction_flow',
                'originated_office.office_name as originated_office_name'
            )
            ->first();

        $hasOfficeLog = DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')
            ->where('transaction_id', $t->transaction_id)
            ->where('office_code', $userOfficeCode)
            ->exists();

        if (!$t || ($t->current_office !== $userOfficeCode && $t->current_office !== '[HUB]' && !$hasOfficeLog)) {
            $this->errorMessage = 'Unauthorized: This transaction is not currently at your office.';
            return;
        }

        // Determine next office
        $nextOfficeName = 'N/A';
        $nextOfficeCode = null;
        $flow = DB::table('dts_transaction_flow')->where('flow_code', $t->transaction_flow)->first();
        $nextSequence = null;

        if ($flow) {
            $nextSequence = DB::table('dts_sequence_list')
                ->where('control_id', $flow->id)
                ->where('sequence_ranking', $t->sequence + 1)
                ->first();

            if ($nextSequence) {
                $nextCode = $nextSequence->office_code;
                if ($nextCode === 'ORIGIN') {
                    $nextCode = $t->originated_from;
                } elseif ($nextCode === '[H]') {
                    // Resolve cluster head placeholder from the originating office's cluster
                    $originClusterCode = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('office_code', $t->originated_from)->value('cluster');
                    $nextCode = $originClusterCode
                        ? (DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_cluster') ? 'sys_cluster' : 'cluster')->where('cluster_code', $originClusterCode)->value('cluster_head') ?: $t->originated_from)
                        : $t->originated_from;
                } elseif ($nextCode === '[HUB]') {
                    $cfRecord = DB::table('dts_copy_filled_transaction')->where('control_num', $t->control_number)->first();
                    $hubOffices = $cfRecord ? DB::table('dts_copy_filled_to_office')->where('control_id', $cfRecord->assign_offices_id)->pluck('office_code')->toArray() : [];
                    $nextOfficeCode = '[HUB]';
                    $nextOfficeName = 'Office Hub [Multi-Receiving] (' . implode(', ', $hubOffices) . ')';
                }

                if ($nextCode !== '[HUB]') {
                    $nextOfficeCode = $nextCode;
                    $nextOfficeName = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('office_code', $nextCode)->value('office_name') ?: $nextCode;
                }
            } else {
                $nextOfficeName = 'End of Flow (Complete)';
            }
        }

        $tData = (array) $t;
        $tData['next_office_name'] = $nextOfficeName;
        $tData['next_office_code'] = $nextOfficeCode;
        $tData['is_last_step'] = empty($nextSequence);

        $this->forwardTransId = $transactionId;
        $this->forwardTransData = $tData;
        $this->forwardToOfficeCode = '';
        $this->forwardHubOffices = [];
        $this->forwardHubTempSelected = [];
        $this->showForwardHubModal = false;
        $this->actionNeeded = $this->actionOptions[0] ?? 'For Approval';
        $this->showForwardModal = true;
    }

    /**
     * Closes the forward modal.
     * @return void
     */
    public function closeForwardModal(): void
    {
        $this->showForwardModal = false;
        $this->forwardTransId = '';
        $this->forwardTransData = [];
        $this->forwardToOfficeCode = '';
        $this->forwardHubOffices = [];
        $this->forwardHubTempSelected = [];
        $this->showForwardHubModal = false;
    }

    /**
     * Submits and processes forward.
     * @return void
     */
    public function confirmForward(): void
    {
        $this->clearMessages();
        if (empty($this->forwardTransId) || empty($this->forwardTransData)) {
            return;
        }

        $userOfficeCode = auth()->user()?->details?->office?->office_code
            ?? \App\Services\DocumentStorageService::resolveOfficeCode(auth()->user());
        if (!\App\Services\DtsReceiveGuardService::alreadyReceived($this->forwardTransId, $userOfficeCode)) {
            $this->errorMessage = 'You must receive this transaction first before forwarding or completing it.';
            return;
        }

        if ($this->actionNeeded === 'To be Forwarded to') {
            if (empty($this->forwardToOfficeCode)) {
                $this->errorMessage = 'Please select a destination office to forward to.';
                return;
            }

            if ($this->forwardToOfficeCode === '[HUB]' && empty($this->forwardHubOffices)) {
                $this->errorMessage = 'Please select at least one recipient office for Office Hub broadcast.';
                return;
            }

            try {
                $result = \App\Services\DtsRoutingService::forwardToOtherOffice(
                    $this->forwardTransId,
                    $this->forwardToOfficeCode,
                    $this->notes,
                    auth()->id(),
                    $this->forwardHubOffices
                );
                $this->successMessage = "Transaction '{$result['control_number']}' has been forwarded to {$result['target_office_name']}!";
                $this->closeForwardModal();
                $this->refreshTransactionsList();
            } catch (\Throwable $e) {
                $this->errorMessage = 'Failed to forward transaction: ' . $e->getMessage();
            }
            return;
        }

        $userOfficeCode = auth()->user()?->details?->office?->office_code 
            ?? \App\Services\DocumentStorageService::resolveOfficeCode(auth()->user());

        try {
            DB::transaction(function () use ($userOfficeCode) {
                $transId = $this->forwardTransId;
                $tData = $this->forwardTransData;

                $flow = DB::table('dts_transaction_flow')
                    ->where('flow_code', $tData['transaction_flow'])
                    ->first();

                if (!$flow) {
                    throw new \Exception('Transaction flow configuration missing.');
                }

                // Close current office log
                DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')
                    ->where('transaction_id', $transId)
                    ->where('office_code', $userOfficeCode)
                    ->orderBy('id', 'desc')
                    ->limit(1)
                    ->update([
                        'type' => 'forwarded',
                        'date_out' => now(),
                        'notes' => $this->notes ?: 'Forwarded to next office',
                        'performed_by' => auth()->id(),
                    ]);

                // Update dts_sequence_list
                if ($flow) {
                    DB::table('dts_sequence_list')
                        ->where('control_id', $flow->id)
                        ->where('sequence_ranking', $tData['sequence'])
                        ->update([
                            'date_out' => now(),
                            'account_forwarded' => auth()->id(),
                            'action_needed' => $this->actionNeeded ?: 'Forwarded',
                            'note' => $this->notes,
                        ]);
                }

                if ($tData['is_last_step']) {
                    // Mark Completed
                    DB::table('dts_transactions')
                        ->where('transaction_id', $transId)
                        ->update(['status' => 'completed']);

                    DB::table('dts_transaction_details')
                        ->where('id', $transId)
                        ->update(['status' => 'completed']);

                    $this->successMessage = "Transaction '{$tData['control_number']}' has reached final step and is COMPLETED!";
                } else {
                    $nextCode = $tData['next_office_code'];
                    $nextSeq = $tData['sequence'] + 1;

                    if ($nextCode === '[HUB]') {
                        $cfRecord = DB::table('dts_copy_filled_transaction')->where('control_num', $tData['control_number'])->first();
                        $hubOffices = $cfRecord ? DB::table('dts_copy_filled_to_office')->where('control_id', $cfRecord->assign_offices_id)->pluck('office_code')->toArray() : [];

                        // Exclude origin office and placeholder codes
                        $originatedOffice = $tData['originated_from'] ?? '';
                        $hubOffices = array_values(array_filter($hubOffices, fn($c) => $c !== $originatedOffice && !in_array($c, ['ORIGIN', '[H]', '[HUB]'])));

                        if (count($hubOffices) > 0) {
                            // Office 1 uses the original transaction
                            $primaryHubOffice = $hubOffices[0];
                            DB::table('dts_transactions')
                                ->where('transaction_id', $transId)
                                ->update([
                                    'current_office' => $primaryHubOffice,
                                    'sequence' => $nextSeq,
                                ]);

                            DB::table('dts_transaction_details')
                                ->where('id', $transId)
                                ->update([
                                    'current_office_hold' => $primaryHubOffice,
                                    'action_needed' => $this->actionNeeded,
                                ]);

                            DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')->insert([
                                'transaction_id' => $transId,
                                'office_code' => $primaryHubOffice,
                                'type' => 'forwarded',
                                'date_in' => null,
                                'date_out' => null,
                                'notes' => 'Dispatched via Office Hub [HUB] (Primary)',
                                'performed_by' => auth()->id(),
                            ]);
                            \App\Services\DtsNotificationService::notifyWaitingToBeReceived($primaryHubOffice, $tData['control_number'], $transId);

                            // Parse control number parts for child suffixes
                            $cParts = explode('-', $tData['control_number']);
                            $typePrefix = $cParts[0] ?? 'DOC';
                            $seqBase = end($cParts);

                            // Copy prior logs to replicate complete routing history for children
                            $priorLogs = DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')
                                ->where('transaction_id', $transId)
                                ->whereNotNull('date_in')
                                ->orderBy('id', 'asc')
                                ->get();

                            // Offices 2..N spawn child transactions with hyphenated suffixes (-1, -2, ...)
                            for ($i = 1; $i < count($hubOffices); $i++) {
                                $childOffice = $hubOffices[$i];
                                $childSeq = $seqBase . '-' . $i;
                                $childControlNumber = $tData['control_number'] . '-' . $i;
                                $childQrCode = \App\Services\DtsQrCodeService::generate($typePrefix, $childSeq);
                                $childTransId = 'TRANS-' . strtoupper(Str::random(10));

                                // Insert child into dts_transactions
                                DB::table('dts_transactions')->insert([
                                    'transaction_id' => $childTransId,
                                    'enable_notif' => 1,
                                    'trans_type' => $tData['trans_type'] ?? 'memorandom',
                                    'doc_dir' => $tData['doc_dir'] ?? null,
                                    'qr_code' => $childQrCode,
                                    'current_office' => $childOffice,
                                    'status' => 'ongoing',
                                    'sequence' => $nextSeq,
                                ]);

                                // Insert child into dts_transaction_details
                                DB::table('dts_transaction_details')->insert([
                                    'id' => $childTransId,
                                    'type' => $tData['type'] ?? 'memorandom',
                                    'created_by' => $tData['created_by'] ?? auth()->id(),
                                    'originated_from' => $tData['originated_from'] ?? $userOfficeCode,
                                    'requestor_id' => $tData['requestor_id'] ?? null,
                                    'source_office' => $tData['source_office'] ?? null,
                                    'subject' => $tData['subject'] ?? '',
                                    'classification' => $tData['classification'] ?? null,
                                    'action_needed' => $this->actionNeeded,
                                    'current_office_hold' => $childOffice,
                                    'status' => 'ongoing',
                                    'document_password' => $tData['document_password'] ?? null,
                                    'email_access' => $tData['email_access'] ?? null,
                                    'transaction_flow' => $tData['transaction_flow'],
                                    'is_active' => 1,
                                    'date_created' => $tData['date_created'] ?? now(),
                                    'control_number' => $childControlNumber,
                                    'copy_filled_id' => $tData['copy_filled_id'] ?? null,
                                ]);

                                // Replicate prior logs for this child transaction
                                foreach ($priorLogs as $pLog) {
                                    DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')->insert([
                                        'transaction_id' => $childTransId,
                                        'office_code' => $pLog->office_code,
                                        'type' => $pLog->type,
                                        'date_in' => $pLog->date_in,
                                        'date_out' => $pLog->date_out,
                                        'notes' => $pLog->notes,
                                        'performed_by' => $pLog->performed_by,
                                    ]);
                                }

                                // Pending log for child recipient office
                                DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')->insert([
                                    'transaction_id' => $childTransId,
                                    'office_code' => $childOffice,
                                    'type' => 'forwarded',
                                    'date_in' => null,
                                    'date_out' => null,
                                    'notes' => 'Dispatched via Office Hub [HUB] (Child Branch #' . $i . ')',
                                    'performed_by' => auth()->id(),
                                ]);

                                \App\Services\DtsNotificationService::notifyWaitingToBeReceived($childOffice, $childControlNumber, $childTransId);
                            }
                        }

                        $this->successMessage = "Transaction '{$tData['control_number']}' broadcast to Office Hub recipients successfully!";
                    } else {
                        // Advance transaction to next single office
                        DB::table('dts_transactions')
                            ->where('transaction_id', $transId)
                            ->update([
                                'current_office' => $nextCode,
                                'sequence' => $nextSeq,
                            ]);

                        DB::table('dts_transaction_details')
                            ->where('id', $transId)
                            ->update([
                                'current_office_hold' => $nextCode,
                                'action_needed' => $this->actionNeeded,
                            ]);

                        // Insert log for next office
                        $fwdNote = ($tData['current_office'] === '[HUB]') 
                            ? 'Returned from Office Hub (' . $userOfficeCode . ')'
                            : 'Forwarded from ' . $userOfficeCode;

                        DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')->insert([
                            'transaction_id' => $transId,
                            'office_code' => $nextCode,
                            'type' => 'forwarded',
                            'date_in' => null,
                            'date_out' => null,
                            'notes' => $fwdNote,
                            'performed_by' => auth()->id(),
                        ]);

                        \App\Services\DtsNotificationService::notifyWaitingToBeReceived($nextCode, $tData['control_number'], $transId);

                        $userFirstName = auth()->user()?->details?->first_name ?: (auth()->user()?->username ?: 'User');
                        if (!empty($tData['originated_from']) && $tData['originated_from'] !== $userOfficeCode) {
                            \App\Services\DtsNotificationService::notifyHubOfficeForwarded(
                                $tData['originated_from'],
                                $userOfficeCode,
                                $tData['control_number'],
                                $transId,
                                $userFirstName
                            );
                        }

                        $this->successMessage = "Transaction '{$tData['control_number']}' successfully forwarded to {$tData['next_office_name']}! Moved to Forwarded Transactions.";
                    }
                }
            });

            $isLastStep = ($tData['is_last_step'] ?? false);
            $completedTransId = $this->forwardTransId;
            $completedControlNo = $tData['control_number'] ?? '';

            // Hand a fully-completed transaction to RDP intake.
            \App\Services\DtsRdpIntakeService::recordCompleted($this->forwardTransId);

            $this->closeForwardModal();

            if ($isLastStep && $completedTransId) {
                $this->dispatch('open-dts-rdp-handoff', transactionId: $completedTransId, controlNumber: $completedControlNo);
            }
        } catch (\Throwable $e) {
            $this->errorMessage = 'Failed to forward transaction: ' . $e->getMessage();
        }
    }

    /**
     * Retrieves and populates received transactions property data.
     */
    public function getReceivedTransactionsProperty()
    {
        $userOfficeCode = auth()->user()?->details?->office?->office_code 
            ?? \App\Services\DocumentStorageService::resolveOfficeCode(auth()->user());

        if (!$userOfficeCode) {
            return new \Illuminate\Pagination\LengthAwarePaginator([], 0, $this->perPage);
        }

        $query = DB::table('dts_transactions as dt')
            ->join('dts_transaction_details as dtd', 'dtd.id', '=', 'dt.transaction_id')
            ->leftJoin('dts_requestor_history as req', 'req.id', '=', 'dtd.requestor_id')
            ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office') . ' as originated_office', 'originated_office.office_code', '=', 'dtd.originated_from')
            ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office') . ' as current_office', 'current_office.office_code', '=', 'dt.current_office')
            ->leftJoin('dts_transaction_flow as flow', 'flow.flow_code', '=', 'dtd.transaction_flow')
            ->where('dtd.is_active', 1)
            ->whereNotIn('dt.status', ['cancelled'])
            ->where(function($q) use ($userOfficeCode) {
                $logsTable = \Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs';
                $q->where('dt.current_office', $userOfficeCode)
                  ->orWhereExists(function($sub) use ($userOfficeCode, $logsTable) {
                      $sub->select(DB::raw(1))
                          ->from($logsTable . ' as sub_logs')
                          ->whereColumn('sub_logs.transaction_id', 'dt.transaction_id')
                          ->where('sub_logs.office_code', $userOfficeCode)
                          ->whereNotNull('sub_logs.date_in')
                          ->where('sub_logs.type', 'received');
                  });
            });

        if (!empty(trim($this->searchQuery))) {
            \App\Helpers\SmartSearchHelper::applySearch($query, $this->searchQuery, [
                'primary'   => ['dtd.control_number', 'dt.qr_code'],
                'secondary' => ['dtd.subject'],
                'meta'      => ['req.requestor_name', 'originated_office.office_name', 'dtd.action_needed'],
            ]);
        }

        $items = $query->select(
            'dt.transaction_id',
            'dt.status',
            'dt.sequence',
            'dt.qr_code',
            'dt.current_office',
            'dt.trans_type',
            'dtd.control_number',
            'req.requestor_name',
            'dtd.subject',
            'dtd.action_needed',
            'dtd.date_created',
            'dtd.originated_from',
            'dtd.created_by',
            'dtd.transaction_flow',
            'dtd.is_active',
            DB::raw("COALESCE(NULLIF(flow.flow_name, ''), flow.referenced_flow) as doc_type_name"),
            'originated_office.office_name as originated_office_name'
        )
        ->orderBy('dtd.date_created', 'desc')
        ->get();

        // Include ONLY transactions that HAVE been received by user office
        $receivedOnly = $items->filter(function($t) use ($userOfficeCode) {
            $currentLog = DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')
                ->where('transaction_id', $t->transaction_id)
                ->where('office_code', $userOfficeCode)
                ->orderBy('id', 'desc')
                ->first();

            return $currentLog && ($currentLog->type === 'received' || (!empty($currentLog->date_in) && $currentLog->type !== 'forwarded'));
        });

        if (!empty(trim($this->searchQuery))) {
            $receivedOnly = \App\Helpers\SmartSearchHelper::sortCollection($receivedOnly, $this->searchQuery, function ($t) {
                return [
                    'primary'   => trim(($t->control_number ?? '') . ' ' . ($t->qr_code ?? '')),
                    'secondary' => $t->subject ?? '',
                    'meta'      => trim(($t->requestor_name ?? '') . ' ' . ($t->originated_office_name ?? '') . ' ' . ($t->action_needed ?? '')),
                ];
            });
        }

        $page = \Illuminate\Pagination\Paginator::resolveCurrentPage() ?: 1;
        $sliced = $receivedOnly->slice(($page - 1) * $this->perPage, $this->perPage)->values();

        return new \Illuminate\Pagination\LengthAwarePaginator(
            $sliced,
            $receivedOnly->count(),
            $this->perPage,
            $page,
            ['path' => \Illuminate\Pagination\Paginator::resolveCurrentPath()]
        );
    }
};
?>

<div wire:poll.5s.keep-alive>
    <link rel="stylesheet" href="{{ asset('css/dts/internal.css') }}">
    <style>
        .dts-badge-received {
            background-color: #dcfce7;
            color: #15803d;
            font-weight: 600;
            padding: 4px 10px;
            border-radius: 9999px;
            font-size: 0.75rem;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }
        .btn-forward-action {
            background: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
            color: #ffffff;
            border: none;
            padding: 6px 14px;
            border-radius: 6px;
            font-weight: 600;
            font-size: 0.825rem;
            cursor: pointer;
            transition: all 0.2s ease;
            box-shadow: 0 2px 4px rgba(59, 130, 246, 0.25);
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        .btn-forward-action:hover {
            transform: translateY(-1px);
            box-shadow: 0 4px 8px rgba(59, 130, 246, 0.35);
        }
    </style>

    {{-- Header Banner --}}
    <div style="background: #ffffff; padding: 20px 24px; border-radius: 12px; margin-bottom: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.04);">
        <h1 style="font-size: 1.4rem; font-weight: 700; color: #1e293b; margin: 0; display: flex; align-items: center; gap: 8px;">
            <span>📥 Step 2: Received Transactions</span>
        </h1>
        <p style="color: #64748b; font-size: 0.875rem; margin: 4px 0 0 0;">
            Transactions received and currently held at your office. Click <strong>"Forward Transaction"</strong> when ready to route to the next office.
        </p>
    </div>

    {{-- Alerts --}}
    @if(!empty($successMessage))
        <div style="background:#ecfdf5; border-left:4px solid #10b981; color:#065f46; padding:12px 16px; border-radius:6px; margin-bottom:16px; display:flex; justify-between; align-items:center;">
            <div>✓ {{ $successMessage }}</div>
            <button wire:click="clearMessages" style="background:none; border:none; color:#065f46; cursor:pointer; font-weight:bold;">✕</button>
        </div>
    @endif
    @if(!empty($errorMessage))
        <div style="background:#fef2f2; border-left:4px solid #ef4444; color:#991b1b; padding:12px 16px; border-radius:6px; margin-bottom:16px; display:flex; justify-between; align-items:center;">
            <div>⚠ {{ $errorMessage }}</div>
            <button wire:click="clearMessages" style="background:none; border:none; color:#991b1b; cursor:pointer; font-weight:bold;">✕</button>
        </div>
    @endif

    {{-- Search & Controls --}}
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
        <div style="position: relative; flex: 1; max-width: 400px;">
            <input type="text" wire:model.live.debounce.300ms="searchQuery" placeholder="Search received control no., subject..." style="width: 100%; padding: 10px 14px 10px 38px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 0.875rem; outline: none;">
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#94a3b8" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%);">
                <circle cx="11" cy="11" r="8"></circle>
                <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
            </svg>
        </div>
        <button wire:click="toggleLayout" style="background: #ffffff; border: 1px solid #cbd5e1; padding: 8px 12px; border-radius: 8px; font-size: 0.85rem; cursor: pointer; color: #475569; font-weight: 500;">
            {{ $layoutMode === 'table' ? '📦 Grid View' : '📋 Table View' }}
        </button>
    </div>

    @php $receivedList = $this->receivedTransactions; @endphp

    @if($receivedList->count() === 0)
        <div style="background: #ffffff; border-radius: 12px; padding: 48px; text-align: center; color: #64748b; box-shadow: 0 2px 8px rgba(0,0,0,0.03);">
            <div style="font-size: 2.5rem; margin-bottom: 12px;">✅</div>
            <h3 style="font-size: 1.1rem; font-weight: 600; color: #334155; margin-bottom: 4px;">No Transactions Held in Office</h3>
            <p style="font-size: 0.875rem; margin: 0;">There are no received transactions waiting for forwarding at your office.</p>
        </div>
    @else
        @if($layoutMode === 'table')
            <div style="background: #ffffff; border-radius: 12px; overflow: hidden; box-shadow: 0 2px 8px rgba(0,0,0,0.04);">
                <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 0.875rem;">
                    <thead>
                        <tr style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; color: #475569; font-weight: 600;">
                            <th style="padding: 14px 16px;">Control No.</th>
                            <th style="padding: 14px 16px;">Document Type</th>
                            <th style="padding: 14px 16px;">Subject</th>
                            <th style="padding: 14px 16px;">Originated From</th>
                            <th style="padding: 14px 16px;">Status</th>
                            <th style="padding: 14px 16px; text-align: right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($receivedList as $t)
                            <tr style="border-bottom: 1px solid #f1f5f9;">
                                <td style="padding: 14px 16px; font-weight: 700; color: #0f172a;">
                                    {{ $t->control_number }}
                                </td>
                                <td style="padding: 14px 16px; color: #334155;">
                                    <span style="background: #f1f5f9; padding: 4px 8px; border-radius: 4px; font-size: 0.75rem; font-weight: 600;">
                                        {{ $t->doc_type_name ?: ucfirst($t->trans_type) }}
                                    </span>
                                </td>
                                <td style="padding: 14px 16px; color: #1e293b; max-width: 280px;">
                                    <div style="font-weight: 600;">{{ Str::limit($t->subject ?: 'No subject', 40) }}</div>
                                </td>
                                <td style="padding: 14px 16px; color: #475569;">
                                    {{ $t->originated_office_name ?: $t->originated_from }}
                                </td>
                                <td style="padding: 14px 16px;">
                                    <span class="dts-badge-received">
                                        ✓ Held in Office
                                    </span>
                                </td>
                                <td style="padding: 14px 16px; text-align: right; white-space: nowrap;">
                                    <div style="display: flex; align-items: center; justify-content: flex-end; gap: 8px; flex-wrap: wrap;">
                                        <button wire:click="openForwardModal('{{ $t->transaction_id }}')" class="btn-forward-action">
                                            👁 View
                                        </button>
                                        <button type="button" onclick="if(window.openScannerModal) window.openScannerModal();" class="btn-forward-action" style="background: #0284c7;">
                                            📷 Scan
                                        </button>
                                        @if(\App\Services\DtsCancellationService::canCancel($t))
                                            <button type="button" x-on:click="$dispatch('open-dts-cancel-modal', { mode: 'cancel', transactionId: @js($t->transaction_id ?? ''), controlNumber: @js($t->control_number ?? ''), originOffice: @js($t->originated_office_name ?: ($t->originated_from ?? '')) })" class="btn-forward-action" style="background: rgba(220, 38, 38, 0.25); color: #991b1b; border: 1px solid rgba(220, 38, 38, 0.35); box-shadow: none;" title="Permanently cancel this transaction">
                                                <i class="fa-solid fa-ban"></i> Cancel Transaction?
                                            </button>
                                        @elseif(\App\Services\DtsCancellationService::canReturnForCancellation($t))
                                            <button type="button" x-on:click="$dispatch('open-dts-cancel-modal', { mode: 'return_for_cancel', transactionId: @js($t->transaction_id ?? ''), controlNumber: @js($t->control_number ?? ''), originOffice: @js($t->originated_office_name ?: ($t->originated_from ?? '')) })" class="btn-forward-action" style="background: #d97706; box-shadow: 0 2px 4px rgba(217, 119, 6, 0.25);" title="Return to originating office so they can cancel it">
                                                <i class="fa-solid fa-arrow-rotate-left"></i> Return for Cancellation
                                            </button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(320px, 1fr)); gap: 16px;">
                @foreach($receivedList as $t)
                    <div style="background: #ffffff; border-radius: 12px; padding: 18px; box-shadow: 0 2px 8px rgba(0,0,0,0.04); border: 1px solid #e2e8f0; display: flex; flex-direction: column; justify-content: space-between;">
                        <div>
                            <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 10px;">
                                <span style="font-weight: 700; font-size: 1rem; color: #0f172a;">{{ $t->control_number }}</span>
                                <span class="dts-badge-received">✓ Held in Office</span>
                            </div>
                            <h4 style="font-size: 0.95rem; font-weight: 600; color: #1e293b; margin: 0 0 6px 0;">
                                {{ Str::limit($t->subject ?: 'No subject', 50) }}
                            </h4>
                            <div style="font-size: 0.8rem; color: #64748b; margin-bottom: 12px;">
                                <div><strong>Originated:</strong> {{ $t->originated_office_name ?: $t->originated_from }}</div>
                                <div><strong>Type:</strong> {{ $t->doc_type_name ?: ucfirst($t->trans_type) }}</div>
                            </div>
                        </div>
                        <div style="padding-top: 12px; border-top: 1px solid #f1f5f9; display: flex; justify-content: flex-end; gap: 8px; flex-wrap: wrap;">
                            <button wire:click="openForwardModal('{{ $t->transaction_id }}')" class="btn-forward-action" style="flex: 1; justify-content: center;">
                                👁 View
                            </button>
                            <button type="button" onclick="if(window.openScannerModal) window.openScannerModal();" class="btn-forward-action" style="flex: 1; justify-content: center; background: #0284c7;">
                                📷 Scan
                            </button>
                            @if(\App\Services\DtsCancellationService::canCancel($t))
                                <button type="button" x-on:click="$dispatch('open-dts-cancel-modal', { mode: 'cancel', transactionId: @js($t->transaction_id ?? ''), controlNumber: @js($t->control_number ?? ''), originOffice: @js($t->originated_office_name ?: ($t->originated_from ?? '')) })" class="btn-forward-action" style="width: 100%; justify-content: center; background: rgba(220, 38, 38, 0.25); color: #991b1b; border: 1px solid rgba(220, 38, 38, 0.35); box-shadow: none;">
                                    <i class="fa-solid fa-ban"></i> Cancel Transaction?
                                </button>
                            @elseif(\App\Services\DtsCancellationService::canReturnForCancellation($t))
                                <button type="button" x-on:click="$dispatch('open-dts-cancel-modal', { mode: 'return_for_cancel', transactionId: @js($t->transaction_id ?? ''), controlNumber: @js($t->control_number ?? ''), originOffice: @js($t->originated_office_name ?: ($t->originated_from ?? '')) })" class="btn-forward-action" style="width: 100%; justify-content: center; background: #d97706; box-shadow: 0 2px 4px rgba(217, 119, 6, 0.25);">
                                    <i class="fa-solid fa-arrow-rotate-left"></i> Return for Cancellation
                                </button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        <div style="margin-top: 16px;">
            {{ $receivedList->links() }}
        </div>
    @endif

    {{-- Forward Modal --}}
    @if($showForwardModal)
        <div style="position: fixed; inset: 0; background: rgba(15, 23, 42, 0.5); backdrop-filter: blur(4px); display: flex; justify-content: center; align-items: center; z-index: 9999;">
            <div style="background: #ffffff; border-radius: 12px; width: 100%; max-width: 500px; padding: 24px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1);">
                <h3 style="margin: 0 0 16px 0; font-size: 1.2rem; font-weight: 700; color: #1e293b;">
                    📤 Forward Transaction {{ $forwardTransData['control_number'] ?? '' }}
                </h3>

                <div style="background: #f8fafc; padding: 12px; border-radius: 8px; margin-bottom: 16px; font-size: 0.875rem;">
                    <div><strong>Subject:</strong> {{ $forwardTransData['subject'] ?? 'N/A' }}</div>
                    <div style="margin-top: 4px;"><strong>Next Destination:</strong> <span style="color: #2563eb; font-weight: 700;">{{ $forwardTransData['next_office_name'] ?? 'N/A' }}</span></div>
                </div>

                @if(!($forwardTransData['is_last_step'] ?? false) || \App\Services\DtsRoutingService::canForwardToOtherOffice())
                    <div style="margin-bottom: 14px;">
                        <label style="display: block; font-size: 0.85rem; font-weight: 600; color: #334155; margin-bottom: 4px;">Action Needed:</label>
                        <select wire:model.live="actionNeeded" style="width: 100%; padding: 8px 12px; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 0.875rem;">
                            @foreach($this->actionOptions as $opt)
                                <option value="{{ $opt }}">{{ $opt }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                @if($actionNeeded === 'To be Forwarded to')
                    <div style="margin-bottom: 14px; background: #eff6ff; padding: 12px; border-radius: 8px; border: 1.5px solid #3b82f6;">
                        <label style="display: block; font-size: 0.85rem; font-weight: 700; color: #1e40af; margin-bottom: 6px;">
                            <i class="fa-solid fa-building-circle-arrow-right"></i> Destination Office:
                        </label>
                        <select wire:model.live="forwardToOfficeCode" style="width: 100%; padding: 8px 12px; border-radius: 6px; border: 1px solid #93c5fd; font-size: 0.875rem; background: #ffffff;">
                            <option value="">-- Select Office to Forward To --</option>
                            @foreach($this->availableTargetOffices as $office)
                                <option value="{{ $office->office_code }}">{{ $office->office_name }} ({{ $office->office_code }})</option>
                            @endforeach
                        </select>

                        @if($forwardToOfficeCode === '[HUB]')
                            <div style="margin-top: 10px; padding: 10px; background: #ffffff; border: 1px dashed #3b82f6; border-radius: 6px;">
                                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 8px;">
                                    <span style="font-size: 12px; font-weight: 700; color: #1e40af;">
                                        <i class="fa-solid fa-layer-group"></i> Office Hub Broadcast Recipients:
                                    </span>
                                    <button type="button" 
                                            wire:click="openForwardHubModal" 
                                            style="background: #2563eb; color: #ffffff; border: none; border-radius: 6px; padding: 5px 10px; font-size: 11.5px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 5px;">
                                        <i class="fa-solid fa-plus-circle"></i> Office Hub [ {{ in_array('ALL', $forwardHubOffices) ? 'ALL' : count($forwardHubOffices) }} selected ]
                                    </button>
                                </div>

                                @if(empty($forwardHubOffices))
                                    <div style="font-size: 12px; color: #dc2626; font-style: italic;">
                                        ⚠️ Click "Office Hub" above to select destination offices for broadcast forwarding.
                                    </div>
                                @else
                                    <div style="display: flex; flex-wrap: wrap; gap: 6px; max-height: 120px; overflow-y: auto;">
                                        @if(in_array('ALL', $forwardHubOffices))
                                            <span style="display: inline-flex; align-items: center; gap: 6px; background: #dbeafe; color: #1e40af; border: 1px solid #bfdbfe; padding: 3px 8px; border-radius: 6px; font-size: 11.5px; font-weight: 700;">
                                                <i class="fa-solid fa-globe"></i> ALL ACTIVE OFFICES
                                                <button type="button" wire:click="clearForwardHubOffices" style="background: none; border: none; color: #dc2626; cursor: pointer; font-size: 12px; line-height: 1; padding: 0;">&times;</button>
                                            </span>
                                        @else
                                            @foreach($forwardHubOffices as $idx => $fCode)
                                                <span style="display: inline-flex; align-items: center; gap: 5px; background: #f1f5f9; color: #0f172a; border: 1px solid #cbd5e1; padding: 3px 8px; border-radius: 6px; font-size: 11.5px; font-weight: 600;">
                                                    <strong>{{ $fCode }}</strong>
                                                    <button type="button" wire:click="removeForwardHubOffice({{ $idx }})" style="background: none; border: none; color: #dc2626; cursor: pointer; font-size: 12px; line-height: 1; padding: 0;">&times;</button>
                                                </span>
                                            @endforeach
                                        @endif
                                    </div>
                                @endif
                            </div>
                        @endif

                        <div style="font-size: 11px; color: #3b82f6; margin-top: 5px;">
                            This will route the transaction to this office and insert it directly into the active routing sequence flow.
                        </div>
                    </div>
                @endif

                <div style="margin-bottom: 20px;">
                    <label style="display: block; font-size: 0.85rem; font-weight: 600; color: #334155; margin-bottom: 4px;">Notes / Remarks (Optional):</label>
                    <textarea wire:model="notes" rows="3" placeholder="Add any special instructions or remarks..." style="width: 100%; padding: 8px 12px; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 0.875rem; font-family: inherit;"></textarea>
                </div>

                <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <div>
                        @php $fwdTxObj = !empty($forwardTransData) ? (object) $forwardTransData : null; @endphp
                        @if($fwdTxObj && \App\Services\DtsCancellationService::canCancel($fwdTxObj))
                            <button type="button" x-on:click="$dispatch('open-dts-cancel-modal', { mode: 'cancel', transactionId: @js($forwardTransData['transaction_id'] ?? ''), controlNumber: @js($forwardTransData['control_number'] ?? ''), originOffice: @js($forwardTransData['originated_office_name'] ?? ($forwardTransData['originated_from'] ?? '')) })" style="background: rgba(220, 38, 38, 0.25); color: #991b1b; border: 1px solid rgba(220, 38, 38, 0.35); padding: 8px 12px; border-radius: 6px; font-weight: 700; font-size: 0.82rem; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                                <i class="fa-solid fa-ban"></i> Cancel Transaction?
                            </button>
                        @elseif($fwdTxObj && \App\Services\DtsCancellationService::canReturnForCancellation($fwdTxObj))
                            <button type="button" x-on:click="$dispatch('open-dts-cancel-modal', { mode: 'return_for_cancel', transactionId: @js($forwardTransData['transaction_id'] ?? ''), controlNumber: @js($forwardTransData['control_number'] ?? ''), originOffice: @js($forwardTransData['originated_office_name'] ?? ($forwardTransData['originated_from'] ?? '')) })" style="background: #fffbeb; color: #b45309; border: 1px solid #fcd34d; padding: 8px 12px; border-radius: 6px; font-weight: 700; font-size: 0.82rem; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                                <i class="fa-solid fa-arrow-rotate-left"></i> Return for Cancellation
                            </button>
                        @endif
                    </div>
                    <div style="display: flex; justify-content: flex-end; gap: 10px;">
                    <button wire:click="closeForwardModal" style="background: #f1f5f9; color: #475569; border: none; padding: 8px 16px; border-radius: 6px; font-weight: 600; cursor: pointer;">
                        Cancel
                    </button>
                    @php
                        $rcvActionLower = strtolower(trim($actionNeeded));
                        $rcvIsApprovalFlow = in_array($rcvActionLower, [
                            'for approval', 
                            'for endorsement', 
                            'for recomendation', 
                            'for recommendation', 
                            'for signature'
                        ]);
                        $rcvIsRevision = in_array($rcvActionLower, [
                            'for revision', 
                            'returned for revision'
                        ]);
                        $rcvIsToBeForwarded = ($rcvActionLower === 'to be forwarded to');

                        if ($rcvIsRevision) {
                            $rcvBtnLabel = 'Return for Revision';
                            $rcvBtnBg = '#dc2626';
                        } elseif (($forwardTransData['is_last_step'] ?? false)) {
                            $rcvBtnLabel = '✓ Complete Transaction';
                            $rcvBtnBg = '#059669';
                        } elseif ($rcvIsToBeForwarded) {
                            $rcvBtnLabel = 'Proceed Action';
                            $rcvBtnBg = '#2563eb';
                        } elseif ($rcvIsApprovalFlow) {
                            $rcvBtnLabel = 'Proceed Forward';
                            $rcvBtnBg = '#16a34a';
                        } else {
                            $rcvBtnLabel = 'Forward to Office';
                            $rcvBtnBg = '#16a34a';
                        }
                    @endphp
                    <button wire:click="confirmForward" class="btn-forward-action" style="background-color: {{ $rcvBtnBg }};">
                        {{ $rcvBtnLabel }}
                    </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Office Hub Collective Modal for Forwarding -->
    <x-dts.hub-collective-modal 
        :show="$showForwardHubModal" 
        :search="$forwardHubSearch" 
        :selected="$forwardHubTempSelected" 
        :offices="$this->availableTargetOffices"
        wireClose="closeForwardHubModal"
        wireToggle="toggleForwardHubOffice"
        wireSelectAll="selectAllForwardHubOffices"
        wireClear="clearForwardHubOffices"
        wireApply="applyForwardHubModal"
        wireSearch="forwardHubSearch"
    />

    <!-- Cancel This Transaction / Return for Cancellation Modal (0ms Client-Side Alpine) -->
    <x-dts.cancel-transaction-modal wireConfirm="confirmCancelAction" />
</div>
