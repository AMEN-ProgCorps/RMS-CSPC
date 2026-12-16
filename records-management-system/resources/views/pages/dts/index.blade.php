<?php
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\On;
use Livewire\Volt\Component;
use Livewire\WithPagination;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

new #[Layout('layouts.dts')] #[Title('Document Tracking System')] class extends Component {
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

    public string $activeTab = 'all';
    public string $searchQuery = '';
    public int $perPage = 10;
    public string $layoutMode = 'table'; // table or box
    public string $pathViewMode = 'timeline'; // timeline or table
    public bool $groupByOffice = false;

    /**
     * Toggles the group by office setting or state.
     * @return void
     */
    public function toggleGroupByOffice(): void
    {
        $this->groupByOffice = !$this->groupByOffice;
    }

    // Modal state properties
    public string $attachedDocName = '';
    #[Locked]
    public string $selectedTransactionId = '';
    public int $modalOpenNonce = 0;
    public $selectedTransaction = null;
    public string $controlNumber = '';
    public string $transactionFlow = '';
    public string $fileCode = '';
    public string $particulars = '';
    public string $classification = '';
    public string $actionNeeded = '';
    public string $activeAction = 'forwarded';
    public string $forwardToOfficeCode = '';
    public string $activeNotes = '';

    // Forward HUB Selection Modal State
    public bool $showForwardHubModal = false;
    public string $forwardHubSearch = '';
    public array $forwardHubOffices = [];
    public array $forwardHubTempSelected = [];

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

    public string $resubmitTarget = 'start'; // 'start' (Option A: Restart chain) or 'requestor' (Option B: Fast-Track to Requestor)
    public bool $showRevisionResubmitModal = false;
    public bool $editingAll = false;
    public bool $showCancelActionModal = false;
    public string $cancelModalMode = 'cancel'; // 'delete' | 'return_for_cancel' | 'cancel'
    public string $cancelReason = '';
    public string $cancelActionError = '';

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
    public bool $showFullConfiguredPath = false;
    public bool $showMoreDetails = false;
    public bool $showPassword = false;

    // Show More Details edit properties
    public string $requestorName = '';
    public string $requestorPosition = '';
    public string $emailAccess = '';
    public string $docPassword = '';
    public string $sourceOffice = '';
    public string $applyToOffice = '';
    public array $flowOffices = [];
    public string $selectedFlowOfficeToAdd = '';

    // Copy Furnished state properties
    public bool $showCopyFurnished = false;
    public array $cfSelectedOffices = [];
    public string $selectedCfOfficeToAdd = '';

    // Reaffirmation & Upload Modal properties
    public bool $showCompletionConfirmModal = false;
    public bool $showUploadModal = false;
    public bool $showViewFileModal = false;
    public bool $showPdfPreviewModal = false;
    public $uploadedFile = null;
    public string $uploadFileName = '';
    public string $uploadErrorMessage = '';
    public string $currentRouteName = '';
    public array $expandedHubTransactions = [];

    /**
     * Toggles the expand hub setting or state.
     *
     * @param string $controlNumber
     *
     * @return void
     */
    public function toggleExpandHub(string $controlNumber): void
    {
        if (in_array($controlNumber, $this->expandedHubTransactions)) {
            $this->expandedHubTransactions = array_values(array_diff($this->expandedHubTransactions, [$controlNumber]));
        } else {
            $this->expandedHubTransactions[] = $controlNumber;
        }
    }

    /**
     * Initializes component state, authorization gates, and default configurations.
     * @return void
     */
    public function mount(): void
    {
        $this->currentRouteName = request()->route()?->getName() ?: 'dts';

        \App\Services\DtsWorkingHoursService::dispatchPendingOutsideWorkingHoursTransactions();

        $openId = request()->query('open');
        if (!empty($openId)) {
            $trans = DB::table('dts_transactions as dt')
                ->join('dts_transaction_details as dtd', 'dtd.id', '=', 'dt.transaction_id')
                ->where('dt.transaction_id', $openId)
                ->orWhere('dtd.control_number', $openId)
                ->select('dt.transaction_id')
                ->first();
            if ($trans) {
                $this->openTransaction($trans->transaction_id);
            } elseif (DB::table('dts_transactions')->where('transaction_id', $openId)->exists()) {
                $this->openTransaction($openId);
            }
        }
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
     * Sets the active tab.
     *
     * @param string $tab
     *
     * @return void
     */
    public function setTab(string $tab): void
    {
        $perms = auth()->user()?->permissions;
        if ($perms && !$perms->is_sadm) {
            if ($tab === 'internal' && !($perms->can_dts_receive_internal ?? $perms->can_dts_use_internal)) return;
            if ($tab === 'external' && !($perms->can_dts_receive_external ?? $perms->can_dts_use_external)) return;
            if ($tab === 'applications' && !($perms->can_dts_receive_application ?? $perms->can_dts_use_application)) return;
            if ($tab === 'issuances' && !($perms->can_dts_receive_issuance ?? $perms->can_dts_use_issuance)) return;
        }

        $this->activeTab = $tab;
        $this->searchQuery = '';
        $this->resetPage();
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
     * Retrieves and populates transactions property data.
     */
    public function getTransactionsProperty()
    {
        $userOfficeCode = auth()->user()?->details?->office?->office_code 
            ?? \App\Services\DocumentStorageService::resolveOfficeCode(auth()->user());
        if (!$userOfficeCode) {
            return new \Illuminate\Pagination\LengthAwarePaginator([], 0, $this->perPage);
        }

        // Auto-heal any legacy records where current_office was saved as 'ORIGIN'
        try {
            $originTxIds = DB::table('dts_transactions')
                ->where('current_office', 'ORIGIN')
                ->pluck('transaction_id');

            if ($originTxIds->isNotEmpty()) {
                $details = DB::table('dts_transaction_details')
                    ->whereIn('id', $originTxIds)
                    ->pluck('originated_from', 'id');

                foreach ($details as $txId => $originatedFrom) {
                    if ($originatedFrom) {
                        DB::table('dts_transactions')
                            ->where('transaction_id', $txId)
                            ->update(['current_office' => $originatedFrom]);
                    }
                }
            }
        } catch (\Throwable $e) {}

        $routeName = !empty($this->currentRouteName) ? $this->currentRouteName : (request()->route()?->getName() ?: 'dts');
        $isMyTx = ($routeName === 'dts.my-transactions' || $this->activeTab === 'my-transactions');
        $isForwarded = ($routeName === 'dts.forwarded' || $this->activeTab === 'forwarded');
        $isReceived = ($routeName === 'dts.received' || $this->activeTab === 'received');
        $isIncoming = ($routeName === 'dts.incoming' || $routeName === 'dts' || $this->activeTab === 'incoming' || (!$isMyTx && !$isForwarded && !$isReceived));

        $query = DB::table('dts_transactions as dt')
            ->join('dts_transaction_details as dtd', 'dtd.id', '=', 'dt.transaction_id')
            ->leftJoin('dts_requestor_history as req', 'req.id', '=', 'dtd.requestor_id')
            ->leftJoin('dts_source_office as src', 'src.s_office_code', '=', 'dtd.source_office')
            ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office') . ' as originated_office', 'originated_office.office_code', '=', 'dtd.originated_from')
            ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office') . ' as current_office', 'current_office.office_code', '=', 'dt.current_office')
            ->leftJoin('dts_transaction_flow as flow', 'flow.flow_code', '=', 'dtd.transaction_flow')
            ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_document_data') ? 'sys_document_data' : 'document_data') . ' as doc', 'doc.document_path', '=', 'dt.doc_dir')
            ->where('dtd.is_active', 1)
            ->whereNotIn('dt.status', ['completed', 'cancelled']);

        $logsTable = \Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs';

        if ($isMyTx) {
            $query->where(function($q) use ($userOfficeCode) {
                $q->where('dtd.originated_from', $userOfficeCode)
                  ->orWhere('dtd.created_by', auth()->id());
            });

            if (empty($this->searchQuery)) {
                $query->whereNotExists(function($q) {
                    $q->select(DB::raw(1))
                      ->from('dts_transaction_details as p_dtd')
                      ->whereColumn('p_dtd.id', '!=', 'dtd.id')
                      ->whereRaw("dtd.control_number LIKE CONCAT(p_dtd.control_number, '-%')");
                });
            }
        } elseif ($isForwarded) {
            $query->where('dt.current_office', '!=', $userOfficeCode)
                  ->whereExists(function($q) use ($logsTable, $userOfficeCode) {
                      $q->select(DB::raw(1))
                        ->from($logsTable . ' as ulog')
                        ->whereColumn('ulog.transaction_id', 'dt.transaction_id')
                        ->where('ulog.office_code', $userOfficeCode)
                        ->whereNotNull('ulog.date_out');
                  })
                  ->whereNotExists(function($q) use ($logsTable) {
                      $q->select(DB::raw(1))
                        ->from($logsTable . ' as destlog')
                        ->whereColumn('destlog.transaction_id', 'dt.transaction_id')
                        ->whereColumn('destlog.office_code', 'dt.current_office')
                        ->where(function($sub) {
                            $sub->where('destlog.type', 'received')
                                ->orWhere(function($sub2) {
                                    $sub2->whereNotNull('destlog.date_in')
                                         ->where('destlog.type', '!=', 'forwarded');
                                });
                        })
                        ->whereRaw("destlog.id = (
                            SELECT MAX(dl2.id) 
                            FROM {$logsTable} dl2 
                            WHERE dl2.transaction_id = destlog.transaction_id 
                              AND dl2.office_code = destlog.office_code
                        )");
                  });
        } elseif ($isReceived) {
            $query->where(function($q) use ($userOfficeCode) {
                $q->where('dt.current_office', $userOfficeCode)
                  ->orWhere(function($sub) use ($userOfficeCode) {
                      $sub->where('dt.current_office', 'ORIGIN')
                          ->where('dtd.originated_from', $userOfficeCode);
                  });
            })
            ->whereExists(function($q) use ($logsTable, $userOfficeCode) {
                $q->select(DB::raw(1))
                  ->from($logsTable . ' as rlog')
                  ->whereColumn('rlog.transaction_id', 'dt.transaction_id')
                  ->where(function($sub) use ($userOfficeCode) {
                      $sub->where('rlog.office_code', $userOfficeCode)
                          ->orWhereColumn('rlog.office_code', 'dt.current_office');
                  })
                  ->where(function($sub) {
                      $sub->where('rlog.type', 'received')
                          ->orWhere(function($sub2) {
                              $sub2->whereNotNull('rlog.date_in')
                                   ->where('rlog.type', '!=', 'forwarded');
                          });
                  })
                  ->whereRaw("rlog.id = (
                      SELECT MAX(rl2.id) 
                      FROM {$logsTable} rl2 
                      WHERE rl2.transaction_id = rlog.transaction_id 
                        AND rl2.office_code = rlog.office_code
                  )");
            });
        } else {
            // Default & Incoming Transactions: Current office is user's office, but NOT yet received
            $query->where(function($q) use ($userOfficeCode) {
                $q->where('dt.current_office', $userOfficeCode)
                  ->orWhere(function($sub) use ($userOfficeCode) {
                      $sub->where('dt.current_office', 'ORIGIN')
                          ->where('dtd.originated_from', $userOfficeCode);
                  });
            })
            ->whereNotExists(function($q) use ($logsTable, $userOfficeCode) {
                $q->select(DB::raw(1))
                  ->from($logsTable . ' as rlog')
                  ->whereColumn('rlog.transaction_id', 'dt.transaction_id')
                  ->where(function($sub) use ($userOfficeCode) {
                      $sub->where('rlog.office_code', $userOfficeCode)
                          ->orWhereColumn('rlog.office_code', 'dt.current_office');
                  })
                  ->where(function($sub) {
                      $sub->where('rlog.type', 'received')
                          ->orWhere(function($sub2) {
                              $sub2->whereNotNull('rlog.date_in')
                                   ->where('rlog.type', '!=', 'forwarded');
                          });
                  })
                  ->whereRaw("rlog.id = (
                      SELECT MAX(rl2.id) 
                      FROM {$logsTable} rl2 
                      WHERE rl2.transaction_id = rlog.transaction_id 
                        AND rl2.office_code = rlog.office_code
                  )");
            });
        }

        $perms = auth()->user()?->permissions;
        if ($perms && !$perms->is_sadm) {
            $allowedTypes = [];
            if ($perms->can_dts_receive_internal ?? $perms->can_dts_use_internal) {
                $allowedTypes[] = 'internal';
            }
            if ($perms->can_dts_receive_external ?? $perms->can_dts_use_external) {
                $allowedTypes[] = 'external';
            }
            if ($perms->can_dts_receive_application ?? $perms->can_dts_use_application) {
                $allowedTypes[] = 'others';
            }
            if ($perms->can_dts_receive_issuance ?? $perms->can_dts_use_issuance) {
                $allowedTypes[] = 'memorandom';
            }

            if (empty($allowedTypes)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('dt.trans_type', $allowedTypes);
            }
        }

        // Tab filters
        if ($this->activeTab === 'internal') {
            $query->where('dt.trans_type', 'internal');
        } elseif ($this->activeTab === 'external') {
            $query->where('dt.trans_type', 'external');
        } elseif ($this->activeTab === 'applications') {
            $query->where('dt.trans_type', 'others');
        } elseif ($this->activeTab === 'issuances') {
            $query->where('dt.trans_type', 'memorandom');
        }

        // Smart search filter & relevance ranking
        if (!empty(trim($this->searchQuery))) {
            \App\Helpers\SmartSearchHelper::applySearch($query, $this->searchQuery, [
                'primary'   => ['dtd.control_number', 'dt.qr_code'],
                'secondary' => ['dtd.subject'],
                'meta'      => [
                    'req.requestor_name',
                    'src.s_office_name',
                    'originated_office.office_name',
                    'dtd.action_needed',
                    'dtd.classification',
                ],
            ]);
        }

        $selectCols = [
            'dt.transaction_id',
            'dt.status',
            'dt.sequence',
            'dt.qr_code',
            'dt.current_office',
            'dt.trans_type',
            'dtd.control_number',
            'dtd.requestor_id',
            'dtd.source_office',
            'dtd.originated_from',
            'dtd.transaction_flow as dtd_transaction_flow',
            'req.requestor_name',
            'req.requestor_position as requestor_label',
            'src.s_office_name as source_office_name',
            'dtd.subject',
            'dtd.classification',
            'dtd.action_needed',
            'dtd.date_created',
            'flow.id as flow_control_id',
            DB::raw("COALESCE(NULLIF(flow.flow_name, ''), flow.referenced_flow) as doc_type_name"),
            'originated_office.office_name as originated_office_name',
            'current_office.office_name as current_office_name',
            'doc.document_name',
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('dts_transactions', 'revision_requested_by_sequence')) {
            $selectCols[] = 'dt.revision_requested_by_sequence';
            $selectCols[] = 'dt.revision_requested_by_office';
            $selectCols[] = 'dt.revision_resubmit_type';
        }

        $list = $query->select($selectCols)
        ->orderBy('dtd.date_created', 'desc')
        ->paginate($this->perPage);

        // Map elapsed days, next office, previous office, and received date/time
        $list->getCollection()->transform(function ($t) use ($userOfficeCode) {
            // Resolve actual Document Type Name (avoiding raw REF-CUSTOM-XX codes and 'Flow for ...' titles)
            $docType = $t->doc_type_name ?? '';
            if (empty($docType) || preg_match('/^REF-(?:CUSTOM|PREDEFINED)-(\d+)$/', $docType, $mMatches) || str_starts_with($docType, 'Flow for ')) {
                $refId = null;
                if (preg_match('/^REF-(?:CUSTOM|PREDEFINED)-(\d+)$/', $docType, $mMatches)) {
                    $refId = $mMatches[1];
                } elseif (!empty($t->dtd_transaction_flow) && preg_match('/^REF-(?:CUSTOM|PREDEFINED)-(\d+)$/', $t->dtd_transaction_flow, $mMatches)) {
                    $refId = $mMatches[1];
                }
                
                if ($refId) {
                    $realName = DB::table('dts_transaction_flow')->where('id', $refId)->value('flow_name');
                    if (!empty($realName) && !str_starts_with($realName, 'Flow for ')) {
                        $docType = $realName;
                    }
                }

                if (empty($docType) || str_starts_with($docType, 'Flow for ') || str_starts_with($docType, 'REF-')) {
                    if (!empty($t->dtd_transaction_flow)) {
                        $flowObj = DB::table('dts_transaction_flow')->where('flow_code', $t->dtd_transaction_flow)->first();
                        if ($flowObj) {
                            if (!empty($flowObj->flow_name) && !str_starts_with($flowObj->flow_name, 'Flow for ') && !str_starts_with($flowObj->flow_name, 'REF-')) {
                                $docType = $flowObj->flow_name;
                            } elseif (!empty($flowObj->referenced_flow) && preg_match('/^REF-(?:CUSTOM|PREDEFINED)-(\d+)$/', $flowObj->referenced_flow, $mMatches)) {
                                $realName = DB::table('dts_transaction_flow')->where('id', $mMatches[1])->value('flow_name');
                                if (!empty($realName) && !str_starts_with($realName, 'Flow for ')) {
                                    $docType = $realName;
                                }
                            }
                        }
                    }
                }
            }

            if (!empty($docType) && !str_starts_with($docType, 'Flow for ') && !str_starts_with($docType, 'REF-')) {
                $t->doc_type_name = $docType;
            } else {
                $t->doc_type_name = !empty($t->classification) ? ucfirst($t->classification) : ucfirst($t->trans_type);
            }
            // 1. Created Date & Total Elapsed Days (My Transactions & Incoming)
            $firstLog = DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')
                ->where('transaction_id', $t->transaction_id)
                ->orderBy('id', 'asc')
                ->first();
            $createdDateRaw = $firstLog?->date_in ?? $t->date_created;
            $t->created_at_fmt = $createdDateRaw ? \Carbon\Carbon::parse($createdDateRaw)->format('M d, Y h:i A') : 'N/A';
            $t->total_elapsed_days = $createdDateRaw ? \App\Services\DtsWorkingHoursService::calculateWorkingDays($createdDateRaw) : 0;

            // 2. Incoming Elapsed Days (Duration of last office Forwarded to current office)
            $prevForwardedLog = DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')
                ->where('transaction_id', $t->transaction_id)
                ->whereNotNull('date_out')
                ->orderBy('id', 'desc')
                ->first();
            $forwardedToUserAt = $prevForwardedLog?->date_out ?? $createdDateRaw;
            $t->incoming_elapsed_days = $forwardedToUserAt ? \App\Services\DtsWorkingHoursService::calculateWorkingDays($forwardedToUserAt) : 0;

            // 3. Current Office Log & Received Date/Elapsed Days
            $userOfficeLog = DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')
                ->where('transaction_id', $t->transaction_id)
                ->where('office_code', $userOfficeCode)
                ->orderBy('id', 'desc')
                ->first();

            if (!$userOfficeLog) {
                $userOfficeLog = DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')
                    ->where('transaction_id', $t->transaction_id)
                    ->where('office_code', $t->current_office)
                    ->orderBy('id', 'desc')
                    ->first();
            }

            $isReceivedAtUserOffice = $userOfficeLog && ($userOfficeLog->type === 'received' || (!empty($userOfficeLog->date_in) && $userOfficeLog->type !== 'forwarded'));
            $t->is_received = $isReceivedAtUserOffice;

            $receivedTimestamp = $userOfficeLog?->date_in;
            $t->received_at_fmt = $receivedTimestamp ? \Carbon\Carbon::parse($receivedTimestamp)->format('M d, Y h:i A') : 'N/A';
            $t->received_elapsed_days = $receivedTimestamp ? \App\Services\DtsWorkingHoursService::calculateWorkingDays($receivedTimestamp) : 0;
            $t->date_received = $receivedTimestamp ?: $createdDateRaw;

            // 4. Forwarded/Released Date & Released Elapsed Days (Date & Time forwarded by current office & days elapsed)
            $releasedLog = DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')
                ->where('transaction_id', $t->transaction_id)
                ->where('office_code', $userOfficeCode)
                ->whereNotNull('date_out')
                ->orderBy('id', 'desc')
                ->first();

            $releasedTimestamp = $releasedLog?->date_out;
            $t->released_at_fmt = $releasedTimestamp ? \Carbon\Carbon::parse($releasedTimestamp)->format('M d, Y h:i A') : 'N/A';
            $t->released_elapsed_days = $releasedTimestamp ? \App\Services\DtsWorkingHoursService::calculateWorkingDays($releasedTimestamp) : 0;

            $t->elapsed_days = $t->total_elapsed_days;
            $t->diff_in_minutes = \App\Services\DtsWorkingHoursService::calculateWorkingMinutes($t->date_received);

            // Previous office (from office)
            $prevLog = DB::table((\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs') . ' as log')
                ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office') . ' as office', 'office.office_code', '=', 'log.office_code')
                ->where('log.transaction_id', $t->transaction_id)
                ->whereNotNull('log.date_out')
                ->orderBy('log.id', 'desc')
                ->first();
            $t->from_office = $prevLog ? $prevLog->office_name : 'Originated';

            // Next office
            $flow = DB::table('dts_transaction_details')
                ->where('id', $t->transaction_id)
                ->first();
            $t->next_office_name = 'N/A';
            if ($flow && $flow->transaction_flow) {
                $flowRow = DB::table('dts_transaction_flow')
                    ->where('flow_code', $flow->transaction_flow)
                    ->first();
                if ($flowRow) {
                    $nextSequence = DB::table('dts_sequence_list')
                        ->where('control_id', $flowRow->id)
                        ->where('sequence_ranking', $t->sequence + 1)
                        ->first();
                    if ($nextSequence) {
                        $nextOffice = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')
                            ->where('office_code', $nextSequence->office_code)
                            ->first();
                        $t->next_office_name = $nextOffice ? $nextOffice->office_name : 'N/A';
                    } else {
                        $t->next_office_name = 'Completed';
                    }
                }
            }

            $flowControlId = $t->flow_control_id ?? null;
            $flowCode = $t->dtd_transaction_flow ?? ($t->transaction_flow ?? null);

            if (!$flowControlId && !empty($flowCode)) {
                $flowControlId = DB::table('dts_transaction_flow')->where('flow_code', $flowCode)->value('id');
            }

            $originOfficeCode = $t->originated_from;
            $originOfficeName = $t->originated_office_name ?? 'Originated Office';

            $clusterHeadCode = $originOfficeCode;
            $clusterHeadName = $originOfficeName;
            if (!empty($originOfficeCode)) {
                $offRec = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('office_code', $originOfficeCode)->first();
                if ($offRec && $offRec->cluster) {
                    $cluster = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_cluster') ? 'sys_cluster' : 'cluster')->where('cluster_code', $offRec->cluster)->first();
                    if ($cluster && $cluster->cluster_head) {
                        $clusterHeadCode = $cluster->cluster_head;
                        $headOffice = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('office_code', $cluster->cluster_head)->first();
                        if ($headOffice) {
                            $clusterHeadName = $headOffice->office_name;
                        }
                    }
                }
            }

            $steps = collect();
            if ($flowControlId) {
                $steps = DB::table('dts_sequence_list as seq')
                    ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office') . ' as office', 'office.office_code', '=', 'seq.office_code')
                    ->where('seq.control_id', $flowControlId)
                    ->select('seq.*', 'office.office_name')
                    ->orderBy('seq.sequence_ranking', 'asc')
                    ->get();

                $processedTimeline = collect();
                $prevStepList = null;
                foreach ($steps as $idx => $step) {
                    if ($step->office_code === 'ORIGIN') {
                        $step->office_code = $originOfficeCode;
                        $step->office_name = $originOfficeName;
                    } elseif ($step->office_code === '[H]') {
                        $step->office_code = $clusterHeadCode;
                        $step->office_name = $clusterHeadName;
                    } elseif (empty($step->office_name)) {
                        $off = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('office_code', $step->office_code)->first();
                        $step->office_name = $off ? $off->office_name : $step->office_code;
                    }

                    $step->is_active_step = (
                        $step->office_code === $t->current_office
                        && $step->sequence_ranking == $t->sequence
                        && in_array($t->status, ['ongoing', 'revision'])
                        && !is_null($step->date_in)
                        && is_null($step->date_out)
                    );

                    // Receiving Total Time (Forward -> Received)
                    if ($idx === 0) {
                        $step->total_time_received = '-';
                    } else {
                        if (!empty($step->total_time_received)) {
                            // persisted
                        } elseif (!empty($step->date_in) && !empty($prevStepList?->date_out)) {
                            $step->total_time_received = \App\Services\DtsWorkingHoursService::calculateDurationString($prevStepList->date_out, $step->date_in);
                        } elseif (empty($step->date_in) && empty($step->date_out) && !empty($prevStepList?->date_out)) {
                            $step->total_time_received = \App\Services\DtsWorkingHoursService::calculateDurationString($prevStepList->date_out, now()) . ' (in transit)';
                        } else {
                            $step->total_time_received = '-';
                        }
                    }

                    // Processing Total Time (Received -> Forward)
                    if (!empty($step->date_in) && empty($step->total_time_completed) && ($step->date_out || $t->status === 'completed')) {
                        $step->total_time_completed = \App\Services\DtsWorkingHoursService::calculateDurationString($step->date_in, $step->date_out ?: now());
                    } elseif (!empty($step->date_in) && empty($step->date_out)) {
                        $step->total_time_completed = \App\Services\DtsWorkingHoursService::calculateDurationString($step->date_in, now()) . ' (ongoing)';
                    }

                    $prevStepList = $step;
                    $processedTimeline->push($step);
                }
                $steps = $processedTimeline;
            }

            // Fallback to transaction logs if sequence_list has no steps
            if ($steps->isEmpty()) {
                $logs = DB::table((\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs') . ' as log')
                    ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office') . ' as office', 'office.office_code', '=', 'log.office_code')
                    ->where('log.transaction_id', $t->transaction_id)
                    ->select('log.*', 'office.office_name')
                    ->orderBy('log.id', 'asc')
                    ->get();

                if ($logs->isNotEmpty()) {
                    $steps = $logs->map(function ($logStep, $idx) use ($t) {
                        $step = new \stdClass();
                        $step->sequence_ranking = ($logStep->sequence ?? null) ?: ($idx + 1);
                        $step->office_code = $logStep->office_code;
                        $step->office_name = $logStep->office_name ?: $logStep->office_code;
                        $step->date_in = $logStep->date_in;
                        $step->date_out = $logStep->date_out;
                        $step->action_needed = $logStep->action_needed ?? ($logStep->type === 'forwarded' ? 'Forwarded' : 'Received');
                        $step->total_time_completed = null;
                        $step->is_active_step = ($logStep->office_code === $t->current_office && is_null($logStep->date_out));
                        return $step;
                    });
                }
            }

            $t->timeline_path = $steps;

            // Load child transactions if any exist for this root control number
            $officeTable = \Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office';
            $clusterTable = \Illuminate\Support\Facades\Schema::hasTable('sys_cluster') ? 'sys_cluster' : 'cluster';

            $childSelectCols = [
                'dt.transaction_id',
                'dt.status',
                'dt.sequence',
                'dt.qr_code',
                'dt.current_office',
                'dt.trans_type',
                'dtd.control_number',
                'dtd.subject',
                'dtd.date_created',
                'originated_office.office_name as originated_office_name',
                'current_office.office_name as current_office_name',
                'current_office.cluster as current_office_cluster',
                'clust.cluster_name as current_cluster_name',
            ];
            if (\Illuminate\Support\Facades\Schema::hasColumn('dts_transactions', 'revision_requested_by_sequence')) {
                $childSelectCols[] = 'dt.revision_requested_by_sequence';
                $childSelectCols[] = 'dt.revision_requested_by_office';
                $childSelectCols[] = 'dt.revision_resubmit_type';
            }

            $childBranches = DB::table('dts_transactions as dt')
                ->join('dts_transaction_details as dtd', 'dtd.id', '=', 'dt.transaction_id')
                ->leftJoin($officeTable . ' as current_office', 'current_office.office_code', '=', 'dt.current_office')
                ->leftJoin($officeTable . ' as originated_office', 'originated_office.office_code', '=', 'dtd.originated_from')
                ->leftJoin($clusterTable . ' as clust', 'clust.cluster_code', '=', 'current_office.cluster')
                ->where('dtd.control_number', 'like', $t->control_number . '-%')
                ->where('dtd.is_active', 1)
                ->whereNotIn('dt.status', ['cancelled'])
                ->select($childSelectCols)
                ->orderByRaw("COALESCE(current_office.cluster, 'ZZZZ') ASC")
                ->orderBy('current_office.office_name', 'asc')
                ->orderBy('dtd.control_number', 'asc')
                ->get();

            // Find hub step ranking in parent flow
            $hubStep = $t->timeline_path->first(function ($s) {
                return ($s->office_code === '[HUB]' || !empty($s->is_hub));
            });
            $hubRank = $hubStep ? $hubStep->sequence_ranking : 2;

            $childBranches->transform(function ($child) use ($t, $hubRank) {
                $childLogs = DB::table((\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs') . ' as log')
                    ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office') . ' as office', 'office.office_code', '=', 'log.office_code')
                    ->where('log.transaction_id', $child->transaction_id)
                    ->select('log.*', 'office.office_name')
                    ->orderBy('log.id', 'asc')
                    ->get();

                $destLog = $childLogs->where('office_code', $child->current_office)->last();

                $childIsCompleted = strtolower($child->status ?? '') === 'completed';
                $childIsForwarded = !empty($destLog?->date_out);
                $childPassed = ($child->sequence ?? 0) > $hubRank;
                $child->is_completed_or_forwarded = ($childIsCompleted || $childIsForwarded || $childPassed);

                if ($t->timeline_path->isNotEmpty()) {
                    $childSteps = $t->timeline_path->map(function ($pStep) use ($child, $destLog, $t) {
                        $cStep = clone $pStep;
                        if ($cStep->office_code === '[HUB]' || $cStep->office_code === $t->current_office || $cStep->sequence_ranking == 2) {
                            $cStep->office_code = $child->current_office;
                            $cStep->office_name = $child->current_office_name ?: $child->current_office;
                            $cStep->date_in = $destLog?->date_in;
                            $cStep->date_out = $destLog?->date_out;
                            $cStep->is_active_step = ($child->sequence == 2 && is_null($cStep->date_out) && $child->status !== 'completed');
                        } elseif ($cStep->sequence_ranking > 2) {
                            // Only mark completed if child transaction has actually returned or completed
                            $cStep->date_in = ($child->sequence >= $cStep->sequence_ranking || $child->status === 'completed') ? now() : null;
                            $cStep->date_out = ($child->sequence > $cStep->sequence_ranking || $child->status === 'completed') ? now() : null;
                            $cStep->is_active_step = ($child->sequence == $cStep->sequence_ranking && $child->status !== 'completed');
                        } else {
                            $cStep->is_active_step = false;
                        }

                        return $cStep;
                    });
                } else {
                    $childSteps = $childLogs->map(function ($cLog, $cIdx) use ($child) {
                        $cStep = new \stdClass();
                        $cStep->sequence_ranking = $cIdx + 1;
                        $cStep->office_code = $cLog->office_code;
                        $cStep->office_name = $cLog->office_name ?: $cLog->office_code;
                        $cStep->date_in = $cLog->date_in;
                        $cStep->date_out = $cLog->date_out;
                        $cStep->is_hub = false;
                        $cStep->is_active_step = ($cLog->office_code === $child->current_office && is_null($cLog->date_out));
                        return $cStep;
                    });
                }

                $child->timeline_path = $childSteps;
                $child->created_at_fmt = \Carbon\Carbon::parse($child->date_created)->format('M d, Y h:i A');
                return $child;
            });

            // Priority sort: pending action (0) ABOVE, completed & forwarded (1) LOWEST.
            // Secondary sort: Cluster, Office Name, Control Number.
            $childBranches = $childBranches->sort(function ($a, $b) {
                $pA = $a->is_completed_or_forwarded ? 1 : 0;
                $pB = $b->is_completed_or_forwarded ? 1 : 0;
                if ($pA !== $pB) {
                    return $pA <=> $pB;
                }

                $clusterA = $a->current_cluster_name ?: ($a->current_office_cluster ?: 'ZZZZ');
                $clusterB = $b->current_cluster_name ?: ($b->current_office_cluster ?: 'ZZZZ');
                $cComp = strcasecmp($clusterA, $clusterB);
                if ($cComp !== 0) {
                    return $cComp;
                }

                $nameA = $a->current_office_name ?: $a->current_office;
                $nameB = $b->current_office_name ?: $b->current_office;
                $nComp = strcasecmp($nameA, $nameB);
                if ($nComp !== 0) {
                    return $nComp;
                }

                return strcasecmp($a->control_number, $b->control_number);
            })->values();

            $t->child_branches = $childBranches;

            // Hub counts for timeline step
            $hubCompletedCount = $childBranches->where('is_completed_or_forwarded', true)->count();
            $hubTotalCount = $childBranches->count();

            if ($hubTotalCount === 0) {
                $cfRecord = DB::table('dts_copy_filled_transaction')->where('control_num', $t->control_number)->first();
                $hubOffices = $cfRecord ? DB::table('dts_copy_filled_to_office')->where('control_id', $cfRecord->assign_offices_id)->pluck('office_code')->toArray() : [];
                $hubTotalCount = count($hubOffices);
            }

            foreach ($t->timeline_path as $pStep) {
                if ($pStep->office_code === '[HUB]' || !empty($pStep->is_hub)) {
                    $pStep->is_hub = true;
                    $pStep->hub_forwarded_count = $hubCompletedCount;
                    $pStep->hub_total = $hubTotalCount;
                    if ($hubTotalCount > 0 && $hubCompletedCount >= $hubTotalCount) {
                        $pStep->date_out = now();
                    }
                }
            }

            // Build primary branch timeline replacing [HUB] with current office (e.g. ICTU)
            $primaryBranchSteps = $t->timeline_path->map(function ($step) use ($t) {
                $clone = clone $step;
                if ($clone->office_code === '[HUB]') {
                    $clone->office_code = $t->current_office;
                    $clone->office_name = $t->current_office_name ?: $t->current_office;
                }
                return $clone;
            });
            $t->primary_branch_timeline = $primaryBranchSteps;

            return $t;
        });

        return $list;
    }

    // Modal methods
    public function getTransactionPathProperty()
    {
        if (!$this->selectedTransactionId) {
            return collect();
        }

        return DB::table((\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs') . ' as log')
            ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office') . ' as office', 'office.office_code', '=', 'log.office_code')
            ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_log_types') ? 'dts_transaction_log_types' : 'sub_document_tracking_system_logs_types') . ' as lt', 'lt.type_id', '=', 'log.type')
            ->where('log.transaction_id', $this->selectedTransactionId)
            ->select('log.*', 'office.office_name', 'lt.description')
            ->orderBy('log.id', 'asc')
            ->get()
            ->map(function ($step) {
                $step->is_active_step = ($step->office_code === auth()->user()?->details?->office?->office_code && is_null($step->date_out));
                return $step;
            });
    }

    /**
     * Toggles the full configured path setting or state.
     * @return void
     */
    public function toggleFullConfiguredPath(): void
    {
        $this->showFullConfiguredPath = !$this->showFullConfiguredPath;
    }

    /**
     * Retrieves and populates full flow path property data.
     */
    public function getFullFlowPathProperty()
    {
        if (!$this->selectedTransactionId || !$this->selectedTransaction) {
            return collect();
        }

        if ($this->editingAll) {
            $originOfficeCode = $this->selectedTransaction->originated_from;
            $originOffice = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('office_code', $originOfficeCode)->first();
            $originOfficeName = $originOffice ? $originOffice->office_name : 'Originated Office';
            
            $clusterHeadCode = $originOfficeCode;
            $clusterHeadName = $originOfficeName;
            if ($originOffice && $originOffice->cluster) {
                $cluster = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_cluster') ? 'sys_cluster' : 'cluster')->where('cluster_code', $originOffice->cluster)->first();
                if ($cluster && $cluster->cluster_head) {
                    $clusterHeadCode = $cluster->cluster_head;
                    $headOffice = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('office_code', $cluster->cluster_head)->first();
                    if ($headOffice) {
                        $clusterHeadName = $headOffice->office_name;
                    }
                }
            }

            return collect($this->flowOffices)->map(function ($stepData, $index) use ($originOfficeCode, $originOfficeName, $clusterHeadCode, $clusterHeadName) {
                $officeCode = $stepData['office_code'];
                $resolvedCode = $officeCode;
                $resolvedName = $officeCode;
                if ($officeCode === 'ORIGIN') {
                    $resolvedCode = $originOfficeCode;
                    $resolvedName = $originOfficeName;
                } elseif ($officeCode === '[H]') {
                    $resolvedCode = $clusterHeadCode;
                    $resolvedName = $clusterHeadName;
                } else {
                    $office = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('office_code', $officeCode)->first();
                    if ($office) {
                        $resolvedName = $office->office_name;
                    }
                }

                $step = new \stdClass();
                $step->sequence_ranking = $index + 1;
                $step->office_code = $resolvedCode;
                $step->office_name = $resolvedName;
                $step->date_in = ($index === 0) ? now() : null;
                $step->date_out = null;
                $step->action_needed = ($index === 0) ? 'Created' : null;
                $step->note = ($index === 0) ? 'Created transaction' : null;
                $step->total_time_completed = null;
                $step->is_active_step = false;
                $step->description = $step->note;
                $step->type = $step->action_needed;
                $step->notes = $step->note;
                $step->is_locked = $stepData['is_locked'];
                $step->log_type = null;
                $step->is_historical = false;
                return $step;
            });
        }

        // Resolve origin and cluster head offices
        $originOfficeCode = $this->selectedTransaction->originated_from;
        $originOffice = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('office_code', $originOfficeCode)->first();
        $originOfficeName = $originOffice ? $originOffice->office_name : 'Originated Office';
        
        $clusterHeadCode = $originOfficeCode;
        $clusterHeadName = $originOfficeName;
        if ($originOffice && $originOffice->cluster) {
            $cluster = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_cluster') ? 'sys_cluster' : 'cluster')->where('cluster_code', $originOffice->cluster)->first();
            if ($cluster && $cluster->cluster_head) {
                $clusterHeadCode = $cluster->cluster_head;
                $headOffice = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('office_code', $cluster->cluster_head)->first();
                if ($headOffice) {
                    $clusterHeadName = $headOffice->office_name;
                }
            }
        }

        // Resolve sequence list accounts (received & forwarded)
        $flowCode = $this->selectedTransaction->transaction_flow;
        $flow = DB::table('dts_transaction_flow')->where('flow_code', $flowCode)->first();
        if (!$flow) {
            return collect();
        }

        $userOfficeCode = auth()->user()?->details?->office?->office_code;
        $t = $this->selectedTransaction;
        $isChildBranch = !empty($t->control_number) && str_contains($t->control_number, '-') && preg_match('/-\d+$/', $t->control_number);

        $rawSteps = DB::table('dts_sequence_list as seq')
            ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office') . ' as office', 'office.office_code', '=', 'seq.office_code')
            ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details') . ' as r_ad', 'r_ad.account_id', '=', 'seq.account_received')
            ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_account') ? 'sys_account' : 'account') . ' as r_acc', 'r_acc.id', '=', 'seq.account_received')
            ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details') . ' as f_ad', 'f_ad.account_id', '=', 'seq.account_forwarded')
            ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_account') ? 'sys_account' : 'account') . ' as f_acc', 'f_acc.id', '=', 'seq.account_forwarded')
            ->where('seq.control_id', $flow->id)
            ->select(
                'seq.*',
                'office.office_name',
                DB::raw("TRIM(CONCAT(COALESCE(r_ad.first_name, ''), ' ', COALESCE(r_ad.last_name, ''))) as receiver_name"),
                'r_acc.username as receiver_username',
                DB::raw("TRIM(CONCAT(COALESCE(f_ad.first_name, ''), ' ', COALESCE(f_ad.last_name, ''))) as forwarder_name"),
                'f_acc.username as forwarder_username'
            )
            ->orderBy('seq.sequence_ranking', 'asc')
            ->get();

        $processed = collect();
        $prevStep = null;

        foreach ($rawSteps as $index => $step) {
            if ($step->office_code === 'ORIGIN') {
                $step->office_code = $originOfficeCode;
                $step->office_name = $originOfficeName;
            } elseif ($step->office_code === '[H]') {
                $step->office_code = $clusterHeadCode;
                $step->office_name = $clusterHeadName;
            } elseif ($step->office_code === '[HUB]') {
                if ($isChildBranch && !empty($t->current_office) && $t->current_office !== '[HUB]') {
                    $step->office_code = $t->current_office;
                    $off = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('office_code', $t->current_office)->first();
                    $step->office_name = $off ? $off->office_name : $t->current_office;
                    $childLog = DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')
                        ->where('transaction_id', $t->transaction_id)
                        ->where('office_code', $t->current_office)
                        ->orderBy('id', 'desc')
                        ->first();
                    if ($childLog) {
                        $step->date_in = $childLog->date_in;
                        $step->date_out = $childLog->date_out;
                        $step->note = $childLog->notes;
                    }
                } else {
                    $step->office_code = '[HUB]';
                    $step->office_name = 'Office Hub [Multi-Receiving]';
                    $step->is_hub = true;

                    // Calculate hub counts for modal view
                    $cBranches = DB::table('dts_transactions as dt')
                        ->join('dts_transaction_details as dtd', 'dtd.id', '=', 'dt.transaction_id')
                        ->where('dtd.control_number', 'like', $t->control_number . '-%')
                        ->where('dtd.is_active', 1)
                        ->whereNotIn('dt.status', ['cancelled'])
                        ->select('dt.transaction_id', 'dt.status', 'dt.sequence', 'dt.current_office')
                        ->get();

                    $hubTotal = $cBranches->count();
                    if ($hubTotal === 0) {
                        $cfRecord = DB::table('dts_copy_filled_transaction')->where('control_num', $t->control_number)->first();
                        $hubOffices = $cfRecord ? DB::table('dts_copy_filled_to_office')->where('control_id', $cfRecord->assign_offices_id)->pluck('office_code')->toArray() : [];
                        $hubTotal = count($hubOffices);
                    }

                    $hubDone = 0;
                    if ($cBranches->isNotEmpty()) {
                        $cIds = $cBranches->pluck('transaction_id')->toArray();
                        $fwdLogs = DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')
                            ->whereIn('transaction_id', $cIds)
                            ->whereNotNull('date_out')
                            ->pluck('transaction_id')
                            ->toArray();

                        foreach ($cBranches as $cb) {
                            if (strtolower($cb->status) === 'completed' || in_array($cb->transaction_id, $fwdLogs) || ($cb->sequence ?? 0) > $step->sequence_ranking) {
                                $hubDone++;
                            }
                        }
                    }

                    $step->hub_forwarded_count = $hubDone;
                    $step->hub_total = $hubTotal;
                    if ($hubTotal > 0 && $hubDone >= $hubTotal) {
                        $step->date_out = now();
                    }
                }
            } elseif (empty($step->office_name)) {
                $off = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('office_code', $step->office_code)->first();
                $step->office_name = $off ? $off->office_name : $step->office_code;
            }

            $step->receiver_name = !empty(trim($step->receiver_name ?? '')) ? $step->receiver_name : ($step->receiver_username ?: '—');
            $step->forwarder_name = !empty(trim($step->forwarder_name ?? '')) ? $step->forwarder_name : ($step->forwarder_username ?: '—');

            $step->is_active_step = (
                $step->office_code === $userOfficeCode
                && $step->office_code === $t->current_office
                && $step->sequence_ranking == $t->sequence
                && in_array($t->status, ['ongoing', 'revision'])
                && (!is_null($step->date_in) || $step->office_code === '[HUB]')
                && is_null($step->date_out)
            );

            // Receiving Total Time (Forward -> Received):
            if ($index === 0) {
                $step->total_time_received = '-';
            } else {
                if (!empty($step->total_time_received)) {
                    // Already persisted in database
                } elseif (!empty($step->date_in) && !empty($prevStep?->date_out)) {
                    $durationRec = \App\Services\DtsWorkingHoursService::calculateDurationString($prevStep->date_out, $step->date_in);
                    $step->total_time_received = $durationRec;
                    // Persist to database so dynamic policy changes in future don't mutate history
                    try {
                        DB::table('dts_sequence_list')
                            ->where('control_id', $step->control_id)
                            ->where('sequence_ranking', $step->sequence_ranking)
                            ->update(['total_time_received' => $durationRec]);
                    } catch (\Throwable) {}
                } elseif (empty($step->date_in) && empty($step->date_out) && !empty($prevStep?->date_out)) {
                    $step->total_time_received = \App\Services\DtsWorkingHoursService::calculateDurationString($prevStep->date_out, now()) . ' (in transit)';
                } else {
                    $step->total_time_received = '-';
                }
            }

            // Processing Total Time (Received -> Forward):
            if (!empty($step->date_in) && empty($step->total_time_completed) && ($step->date_out || $t->status === 'completed')) {
                $dateOut = $step->date_out ?: now();
                $durationComp = \App\Services\DtsWorkingHoursService::calculateDurationString($step->date_in, $dateOut);
                $step->total_time_completed = $durationComp;
                try {
                    DB::table('dts_sequence_list')
                        ->where('control_id', $step->control_id)
                        ->where('sequence_ranking', $step->sequence_ranking)
                        ->update(['total_time_completed' => $durationComp]);
                } catch (\Throwable) {}
            } elseif (!empty($step->date_in) && empty($step->date_out)) {
                $step->total_time_completed = \App\Services\DtsWorkingHoursService::calculateDurationString($step->date_in, now()) . ' (ongoing)';
            }

            if ($t->status === 'completed' && $step->sequence_ranking == $t->sequence) {
                $step->action_needed = $step->action_needed ?: 'Finished';
            }

            $step->description = $step->note ?: 'Pending office flow step.';
            $step->type = $step->action_needed ?: ($step->date_in ? 'Ongoing' : 'Pending');
            $step->notes = $step->note ?: '';
            $step->is_locked = ($step->sequence_ranking <= ($t->sequence ?? 1)) || !is_null($step->date_in);

            $prevStep = $step;
            $processed->push($step);
        }

        return $processed;
    }

    /**
     * Retrieves and populates visible path property data.
     */
    public function getVisiblePathProperty()
    {
        return $this->fullFlowPath;
    }

    /**
     * Displays the transaction dialog or panel.
     *
     * @param string $id
     *
     * @return void
     */
    #[On('open-transaction')]
    public function openTransaction(string $id): void
    {
        $this->editingAll = false;
        $this->showCopyFurnished = false;
        $this->showPassword = false;
        $this->showMoreDetails = false;
        $this->showFullConfiguredPath = false;
        $this->showRevisionResubmitModal = false;
        $this->modalOpenNonce++;
        $this->selectedTransactionId = $id;
        $this->loadSelectedTransaction();
    }

    /**
     * Closes or dismisses the transaction.
     * @return void
     */
    public function closeTransaction(): void
    {
        $this->editingAll = false;
        $this->selectedTransactionId = '';
        $this->selectedTransaction = null;
        $this->showFullConfiguredPath = false;
        $this->showMoreDetails = false;
        $this->showPassword = false;
        $this->showCopyFurnished = false;
        $this->cfSelectedOffices = [];
        $this->selectedCfOfficeToAdd = '';
        $this->requestorName = '';
        $this->requestorPosition = '';
        $this->emailAccess = '';
        $this->docPassword = '';
        $this->sourceOffice = '';
        $this->applyToOffice = '';
        $this->transactionFlow = '';
        $this->resubmitTarget = 'start';
        $this->showRevisionResubmitModal = false;
        $this->showCompletionConfirmModal = false;
        $this->showUploadModal = false;
        $this->uploadedFile = null;
        $this->uploadErrorMessage = '';
        $this->forwardToOfficeCode = '';
        $this->forwardHubOffices = [];
        $this->forwardHubTempSelected = [];
        $this->showForwardHubModal = false;
    }

    /**
     * Toggles the more details setting or state.
     * @return void
     */
    public function toggleMoreDetails(): void
    {
        $this->showMoreDetails = !$this->showMoreDetails;
    }

    /**
     * Lifecycle hook executed after updating the transaction flow property.
     *
     * @param mixed $value
     *
     * @return void
     */
    public function updatedTransactionFlow($value): void
    {
        $currentSequenceNum = $this->selectedTransaction->sequence ?? 1;
        // Keep the locked steps
        $lockedSteps = array_filter($this->flowOffices, fn($step) => $step['is_locked']);
        $lockedSteps = array_values($lockedSteps);

        // Fetch the new flow's sequence
        $flow = DB::table('dts_transaction_flow')->where('flow_code', $value)->first();
        $newSteps = [];
        if ($flow) {
            $newSteps = DB::table('dts_sequence_list')
                ->where('control_id', $flow->id)
                ->orderBy('sequence_ranking', 'asc')
                ->get()
                ->map(function ($seq) {
                    return [
                        'office_code' => $seq->office_code,
                        'is_locked' => false,
                    ];
                })
                ->toArray();
        }

        // Merge them
        $this->flowOffices = array_merge($lockedSteps, $newSteps);
    }

    /**
     * Creates a new flow office record.
     * @return void
     */
    public function addFlowOffice(): void
    {
        if ($this->selectedFlowOfficeToAdd) {
            $this->flowOffices[] = [
                'office_code' => $this->selectedFlowOfficeToAdd,
                'is_locked' => false,
            ];
            $this->selectedFlowOfficeToAdd = '';
        }
    }

    /**
     * Deletes or deactivates the specified flow office.
     *
     * @param int $index
     *
     * @return void
     */
    public function removeFlowOffice(int $index): void
    {
        if (isset($this->flowOffices[$index]) && !$this->flowOffices[$index]['is_locked']) {
            unset($this->flowOffices[$index]);
            $this->flowOffices = array_values($this->flowOffices);
        }
    }

    /**
     * Reorders flow office up items.
     *
     * @param int $index
     *
     * @return void
     */
    public function moveFlowOfficeUp(int $index): void
    {
        if ($index > 0 && !$this->flowOffices[$index]['is_locked'] && !$this->flowOffices[$index - 1]['is_locked']) {
            $temp = $this->flowOffices[$index];
            $this->flowOffices[$index] = $this->flowOffices[$index - 1];
            $this->flowOffices[$index - 1] = $temp;
        }
    }

    /**
     * Reorders flow office down items.
     *
     * @param int $index
     *
     * @return void
     */
    public function moveFlowOfficeDown(int $index): void
    {
        if ($index < count($this->flowOffices) - 1 && !$this->flowOffices[$index]['is_locked'] && !$this->flowOffices[$index + 1]['is_locked']) {
            $temp = $this->flowOffices[$index];
            $this->flowOffices[$index] = $this->flowOffices[$index + 1];
            $this->flowOffices[$index + 1] = $temp;
        }
    }

    /**
     * Retrieves and populates selected transaction data.
     * @return void
     */
    public function loadSelectedTransaction(): void
    {
        $this->selectedTransaction = DB::table('dts_transactions as dt')
            ->join('dts_transaction_details as dtd', 'dtd.id', '=', 'dt.transaction_id')
            ->leftJoin('dts_requestor_history as req', 'req.id', '=', 'dtd.requestor_id')
            ->leftJoin('dts_source_office as src', 'src.s_office_code', '=', 'dtd.source_office')
            ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office') . ' as originated_office', 'originated_office.office_code', '=', 'dtd.originated_from')
            ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office') . ' as applied_office', 'applied_office.office_code', '=', 'dtd.apply_to_office')
            ->leftJoin('dts_email_access as dea', 'dea.id', '=', 'dtd.email_access')
            ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details') . ' as creator_ad', 'creator_ad.account_id', '=', 'dtd.created_by')
            ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_account') ? 'sys_account' : 'account') . ' as creator_acc', 'creator_acc.id', '=', 'dtd.created_by')
            ->where(function ($q) {
                $q->where('dt.transaction_id', $this->selectedTransactionId)
                  ->orWhere('dtd.control_number', $this->selectedTransactionId);
            })
            ->select(
                'dt.*',
                'dtd.*',
                'dt.status as status',
                'req.requestor_name',
                'req.requestor_position as requestor_label',
                'src.s_office_name as source_office_name',
                'dea.email as access_email',
                'originated_office.office_name as originated_office_name',
                'applied_office.office_name as applied_office_name',
                DB::raw("TRIM(CONCAT(COALESCE(creator_ad.first_name, ''), ' ', COALESCE(creator_ad.last_name, ''))) as creator_name"),
                'creator_acc.username as creator_username'
            )
            ->first();

        if ($this->selectedTransaction) {
            $this->controlNumber = $this->selectedTransaction->control_number;
            $this->fileCode = $this->selectedTransaction->copy_filled_id ?: '';
            // Fetch the attached document name
            $this->attachedDocName = '';
            if (!empty($this->selectedTransaction->doc_dir)) {
                $docData = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_document_data') ? 'sys_document_data' : 'document_data')->where('document_path', $this->selectedTransaction->doc_dir)->first();
                $this->attachedDocName = $docData->document_name ?? basename($this->selectedTransaction->doc_dir);
            }
            $this->particulars = $this->selectedTransaction->subject ?: '';
            $this->classification = $this->selectedTransaction->classification ?: '';
            $this->actionNeeded = $this->selectedTransaction->action_needed ?: '';
            $this->activeAction = $this->actionOptions[0] ?? 'For Approval';
            $this->forwardToOfficeCode = '';
            $this->forwardHubOffices = [];
            $this->forwardHubTempSelected = [];
            $this->showForwardHubModal = false;
            
            $this->requestorName = $this->selectedTransaction->requestor_name ?: '';
            $this->requestorPosition = $this->selectedTransaction->requestor_label ?: '';
            $this->sourceOffice = $this->selectedTransaction->source_office ?? '';
            $this->applyToOffice = $this->selectedTransaction->apply_to_office ?? '';
            $this->emailAccess = $this->selectedTransaction->access_email ?: '';
            $this->docPassword = $this->selectedTransaction->document_password ?: '';
            $this->transactionFlow = $this->selectedTransaction->transaction_flow ?: '';
            // Load Transaction Path offices for editing
            $this->flowOffices = [];
            $flow = DB::table('dts_transaction_flow')->where('flow_code', $this->transactionFlow)->first();
            if ($flow) {
                $currentSequenceNum = $this->selectedTransaction->sequence ?? 1;
                $this->flowOffices = DB::table('dts_sequence_list')
                    ->where('control_id', $flow->id)
                    ->orderBy('sequence_ranking', 'asc')
                    ->get()
                    ->map(function ($seq) use ($currentSequenceNum) {
                        return [
                            'office_code' => $seq->office_code,
                            'is_locked' => ($seq->sequence_ranking <= $currentSequenceNum) || !is_null($seq->date_in),
                        ];
                    })
                    ->toArray();
            }
            
            // Load Copy Furnished offices
            $this->cfSelectedOffices = [];
            if ($this->selectedTransaction->copy_filled_id) {
                $cfRecord = DB::table('dts_copy_filled_transaction')->where('id', $this->selectedTransaction->copy_filled_id)->first();
                if ($cfRecord) {
                    $this->cfSelectedOffices = DB::table('dts_copy_filled_to_office')
                        ->where('control_id', $cfRecord->assign_offices_id)
                        ->pluck('office_code')
                        ->toArray();
                }
            }

            // Auto-repair completed transaction steps if missing Finished action or elapsed time
            if ($this->selectedTransaction && $this->selectedTransaction->status === 'completed') {
                $flow = DB::table('dts_transaction_flow')->where('flow_code', $this->selectedTransaction->transaction_flow)->first();
                if ($flow) {
                    $lastSeq = DB::table('dts_sequence_list')
                        ->where('control_id', $flow->id)
                        ->where('sequence_ranking', $this->selectedTransaction->sequence)
                        ->first();
                    if ($lastSeq && ($lastSeq->action_needed !== 'Finished' || empty($lastSeq->total_time_completed))) {
                        $duration = $lastSeq->total_time_completed;
                        if (!$duration && $lastSeq->date_in) {
                            $dateIn = \Carbon\Carbon::parse($lastSeq->date_in);
                            $dateOut = $lastSeq->date_out ? \Carbon\Carbon::parse($lastSeq->date_out) : now();
                            $diff = $dateIn->diff($dateOut);
                            $parts = [];
                            if ($diff->d > 0) $parts[] = $diff->d . ' ' . \Illuminate\Support\Str::plural('day', $diff->d);
                            if ($diff->h > 0) $parts[] = $diff->h . ' ' . \Illuminate\Support\Str::plural('hour', $diff->h);
                            if ($diff->i > 0) $parts[] = $diff->i . ' ' . \Illuminate\Support\Str::plural('minute', $diff->i);
                            if (empty($parts)) $parts[] = 'less than a minute';
                            $duration = implode(' ', $parts);
                        }
                        DB::table('dts_sequence_list')
                            ->where('control_id', $flow->id)
                            ->where('sequence_ranking', $this->selectedTransaction->sequence)
                            ->update([
                                'action_needed' => 'Finished',
                                'date_out' => $lastSeq->date_out ?: now(),
                                'total_time_completed' => $duration ?: 'less than a minute',
                            ]);
                    }
                }
            }
        }
    }

    /**
     * Is last step.
     * @return bool
     */
    public function isLastStep(): bool
    {
        if (!$this->selectedTransaction) {
            return false;
        }
        $flow = DB::table('dts_transaction_flow')
            ->where('flow_code', $this->selectedTransaction->transaction_flow)
            ->first();
        if (!$flow) {
            return false;
        }
        $nextSequence = DB::table('dts_sequence_list')
            ->where('control_id', $flow->id)
            ->where('sequence_ranking', $this->selectedTransaction->sequence + 1)
            ->first();
        return !$nextSequence;
    }

    /**
     * Triggers completion confirm.
     * @return void
     */
    public function triggerCompletionConfirm(): void
    {
        $this->showCompletionConfirmModal = true;
    }

    /**
     * Resets completion confirm and clears active selections.
     * @return void
     */
    public function cancelCompletionConfirm(): void
    {
        $this->showCompletionConfirmModal = false;
    }

    /**
     * Submits and processes and complete transaction.
     * @return void
     */
    public function confirmAndCompleteTransaction(): void
    {
        $this->showCompletionConfirmModal = false;

        if (!\App\Services\DtsWorkingHoursService::canProcessStationAction()) {
            session()->flash('error', \App\Services\DtsWorkingHoursService::getStationActionRestrictionNotice());
            return;
        }

        if (!$this->selectedTransactionId || !$this->selectedTransaction) {
            return;
        }

        if (strtolower((string) ($this->selectedTransaction->status ?? '')) === 'cancelled') {
            session()->flash('error', 'Cancelled transactions are permanent and cannot be restored to active.');
            return;
        }

        $userOfficeCode = auth()->user()?->details?->office?->office_code;

        DB::transaction(function () use ($userOfficeCode) {
            DB::table('dts_transactions')
                ->where('transaction_id', $this->selectedTransactionId)
                ->update([
                    'status' => 'completed',
                ]);

            $flow = DB::table('dts_transaction_flow')->where('flow_code', $this->selectedTransaction->transaction_flow)->first();
            if ($flow) {
                $lastSeq = DB::table('dts_sequence_list')
                    ->where('control_id', $flow->id)
                    ->where('sequence_ranking', $this->selectedTransaction->sequence)
                    ->first();
                if ($lastSeq) {
                    $duration = $lastSeq->total_time_completed;
                    if (!$duration && $lastSeq->date_in) {
                        $dateIn = \Carbon\Carbon::parse($lastSeq->date_in);
                        $dateOut = now();
                        $diff = $dateIn->diff($dateOut);
                        $parts = [];
                        if ($diff->d > 0) $parts[] = $diff->d . ' ' . \Illuminate\Support\Str::plural('day', $diff->d);
                        if ($diff->h > 0) $parts[] = $diff->h . ' ' . \Illuminate\Support\Str::plural('hour', $diff->h);
                        if ($diff->i > 0) $parts[] = $diff->i . ' ' . \Illuminate\Support\Str::plural('minute', $diff->i);
                        if (empty($parts)) $parts[] = 'less than a minute';
                        $duration = implode(' ', $parts);
                    }
                    DB::table('dts_sequence_list')
                        ->where('control_id', $flow->id)
                        ->where('sequence_ranking', $this->selectedTransaction->sequence)
                        ->update([
                            'action_needed' => 'Finished',
                            'date_out' => $lastSeq->date_out ?: now(),
                            'total_time_completed' => $duration ?: 'less than a minute',
                        ]);
                }
            }

            DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')->insert([
                'transaction_id' => $this->selectedTransactionId,
                'office_code' => $userOfficeCode,
                'type' => 'completed',
                'date_in' => now(),
                'date_out' => now(),
                'notes' => 'Completed transaction flow.',
                'performed_by' => auth()->id(),
            ]);

            $controlNo = $this->selectedTransaction->control_number ?? $this->controlNumber ?? '';
            $transId = $this->selectedTransactionId;

            if ($userOfficeCode) {
                \App\Services\DtsNotificationService::notifyCompleted($userOfficeCode, $controlNo, $transId);
            }

            $originatedFrom = $this->selectedTransaction->originated_from ?? null;
            if ($originatedFrom && $originatedFrom !== $userOfficeCode) {
                \App\Services\DtsNotificationService::notifyCompleted($originatedFrom, $controlNo, $transId);
            }
        });

        $completedTxId = $this->selectedTransactionId;
        $controlNo = $this->selectedTransaction->control_number ?? $this->controlNumber ?? '';
        $this->closeTransaction();

        if ($completedTxId) {
            $this->dispatch('open-dts-rdp-handoff', transactionId: $completedTxId, controlNumber: $controlNo);
        }
    }

    /**
     * Triggers upload file modal.
     * @return void
     */
        public function canUploadDocument(): bool
    {
        if (!$this->selectedTransaction) {
            return false;
        }

        $userOfficeCode = auth()->user()?->details?->office?->office_code;
        $status = strtolower($this->selectedTransaction->status ?? '');
        $effectiveCurrentOffice = ($this->selectedTransaction->current_office === 'ORIGIN')
            ? ($this->selectedTransaction->originated_from ?? null)
            : ($this->selectedTransaction->current_office ?? null);

        $isCurrentOffice = !empty($userOfficeCode)
            && ($effectiveCurrentOffice === $userOfficeCode)
            && !in_array($status, ['completed', 'cancelled'], true);

        if ($status === 'cancelled') {
            return false;
        }

        $perms = auth()->user()?->permissions;
        $isAdmin = $perms && (
            $perms->is_sadm
            || $perms->is_admin
            || ($perms->can_dts_modify_transaction ?? false)
            || ($perms->can_dts_list_modify_transaction ?? false)
        );

        return $isCurrentOffice || ($isAdmin && $this->editingAll);
    }

    public function triggerUploadFileModal(): void
    {
        if (!$this->canUploadDocument()) {
            return;
        }

        $this->uploadFileName = '';
        $this->uploadErrorMessage = '';
        $this->uploadedFile = null;
        $this->showUploadModal = true;
    }

    /**
     * Displays the view file modal.
     * @return void
     */
    public function openViewFileModal(): void
    {
        $this->showViewFileModal = true;
    }

    /**
     * Closes the view file modal.
     * @return void
     */
    public function closeViewFileModal(): void
    {
        $this->showViewFileModal = false;
    }

    /**
     * Displays the pdf preview modal.
     * @return void
     */
    public function openPdfPreviewModal(): void
    {
        $this->showPdfPreviewModal = true;
    }

    /**
     * Closes the pdf preview modal.
     * @return void
     */
    public function closePdfPreviewModal(): void
    {
        $this->showPdfPreviewModal = false;
    }

    /**
     * Deletes or deactivates the specified uploaded file.
     * @return void
     */
    public function removeUploadedFile(): void
    {
        if (!$this->selectedTransactionId || !$this->selectedTransaction) return;

        $oldDocDir = $this->selectedTransaction->doc_dir ?? null;

        DB::table('dts_transactions')
            ->where('transaction_id', $this->selectedTransactionId)
            ->update(['doc_dir' => null]);

        if ($oldDocDir) {
            \App\Services\DocumentStorageService::deleteDocument($oldDocDir);
        }

        $this->loadSelectedTransaction();
        $this->showViewFileModal = false;
    }

    /**
     * Sets the active uploaded file.
     * @return void
     */
    public function changeUploadedFile(): void
    {
        $this->showViewFileModal = false;
        $this->triggerUploadFileModal();
    }

    /**
     * Resets upload modal and clears active selections.
     * @return void
     */
    public function cancelUploadModal(): void
    {
        $this->showUploadModal = false;
        $this->uploadedFile = null;
        $this->uploadErrorMessage = '';
        $this->forwardToOfficeCode = '';
        $this->forwardHubOffices = [];
        $this->forwardHubTempSelected = [];
        $this->showForwardHubModal = false;
    }

    /**
     * Handles upload file event or action.
     * @return void
     */
    public function handleUploadFile(): void
    {
        $this->uploadErrorMessage = '';

        $sysTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
        $txType = strtolower((string) ($this->selectedTransaction->trans_type ?? $this->selectedTransaction->type ?? ''));
        $perTypeKey = match ($txType) {
            'internal' => 'dts_required_attachment_internal',
            'external' => 'dts_required_attachment_external',
            'others', 'application' => 'dts_required_attachment_application',
            'memorandom', 'memorandum', 'issuance', 'issuances' => 'dts_required_attachment_issuances',
            default => null,
        };
        $reqVal = $perTypeKey ? DB::table($sysTbl)->where('key', $perTypeKey)->value('value') : null;
        $requiredUpload = $reqVal !== null ? ($reqVal === 'true') : (DB::table($sysTbl)->where('key', 'dts_required_upload_file')->value('value') === 'true');
        if ($requiredUpload && !$this->uploadedFile) {
            $this->uploadErrorMessage = 'Please select a PDF file to upload.';
            return;
        }

        if (!$this->uploadedFile) {
            $this->showUploadModal = false;
            return;
        }

        $extension = strtolower($this->uploadedFile->getClientOriginalExtension());
        if ($extension !== 'pdf') {
            $this->uploadErrorMessage = 'Only PDF files (.pdf) are allowed.';
            return;
        }

        try {
            $docId = 'DOC-' . strtoupper(Str::random(8));
            $originalName = $this->uploadedFile->getClientOriginalName() ?: 'attached_document.pdf';

            $uploadResult = \App\Services\DocumentStorageService::storeUpload(
                $this->uploadedFile,
                'DTS',
                auth()->user(),
                $docId,
                $originalName
            );
            $docPath = $uploadResult['document_path'];

            $assignOfficesId = (DB::table('dts_copy_filled_transaction')->max('assign_offices_id') ?? 1000) + 1;
            $codeNum = trim($this->uploadFileName) ?: $originalName;

            $copyFilledId = DB::table('dts_copy_filled_transaction')->insertGetId([
                'control_num' => $codeNum,
                'total_office' => count($this->cfSelectedOffices),
                'is_modified' => false,
                'assign_offices_id' => $assignOfficesId,
                'data_created' => now(),
                'date_modified' => now(),
            ]);

            DB::table('dts_transactions')
                ->where('transaction_id', $this->selectedTransactionId)
                ->update(['doc_dir' => $docPath]);

            DB::table('dts_transaction_details')
                ->where('id', $this->selectedTransactionId)
                ->update(['copy_filled_id' => $copyFilledId]);

            $this->loadSelectedTransaction();
            $this->showUploadModal = false;
            $this->uploadedFile = null;
        } catch (\Exception $e) {
            $this->uploadErrorMessage = 'Upload failed: ' . $e->getMessage();
        }
    }

    /**
     * Is transaction received.
     * @return bool
     */
    public function isTransactionReceived(): bool
    {
        if (!$this->selectedTransactionId || !$this->selectedTransaction) {
            return false;
        }

        $log = DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')
            ->where('transaction_id', $this->selectedTransactionId)
            ->where('office_code', $this->selectedTransaction->current_office)
            ->orderBy('id', 'desc')
            ->first();

        return $log && ($log->type === 'received' || (!empty($log->date_in) && $log->type !== 'forwarded'));
    }

    /**
     * Receives transaction.
     *
     * @param ?string $transId
     *
     * @return void
     */
    public function receiveTransaction(?string $transId = null): void
    {
        if (!\App\Services\DtsWorkingHoursService::canProcessStationAction()) {
            session()->flash('error', \App\Services\DtsWorkingHoursService::getStationActionRestrictionNotice());
            return;
        }

        $perms = auth()->user()?->permissions;
        if ($perms && !$perms->is_sadm && !$perms->can_dts_user_received) {
            return;
        }

        $rateCheck = \App\Services\RateLimiterService::check('dts_action');
        if (!$rateCheck['allowed']) {
            session()->flash('error', $rateCheck['message']);
            return;
        }

        $targetId = $transId ?: $this->selectedTransactionId;
        if (!$targetId) {
            return;
        }

        $userOfficeCode = auth()->user()?->details?->office?->office_code;
        $trans = DB::table('dts_transactions as dt')
            ->join('dts_transaction_details as dtd', 'dtd.id', '=', 'dt.transaction_id')
            ->where('dt.transaction_id', $targetId)
            ->select('dt.*', 'dtd.transaction_flow', 'dtd.originated_from')
            ->first();

        if (!$trans || $trans->current_office !== $userOfficeCode) {
            return;
        }

        // A document may only be received ONCE per office visit.
        if (\App\Services\DtsReceiveGuardService::alreadyReceived((string) $targetId, $userOfficeCode)) {
            session()->flash('error', 'This document has already been received at your office.');
            return;
        }

        $alreadyReceived = false;

        DB::transaction(function () use ($targetId, $userOfficeCode, $trans, &$alreadyReceived) {
            // Row lock makes the re-check authoritative against concurrent requests.
            \App\Services\DtsReceiveGuardService::lockTransaction((string) $targetId);
            if (\App\Services\DtsReceiveGuardService::alreadyReceived((string) $targetId, $userOfficeCode)) {
                $alreadyReceived = true;
                return;
            }

            $log = DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')
                ->where('transaction_id', $targetId)
                ->where('office_code', $userOfficeCode)
                ->orderBy('id', 'desc')
                ->first();

            if ($log) {
                DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')
                    ->where('id', $log->id)
                    ->update([
                        'type' => 'received',
                        'date_in' => now(),
                        'performed_by' => auth()->id(),
                    ]);
            } else {
                DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')->insert([
                    'transaction_id' => $targetId,
                    'office_code' => $userOfficeCode,
                    'type' => 'received',
                    'date_in' => now(),
                    'date_out' => null,
                    'notes' => 'Received at office',
                    'performed_by' => auth()->id(),
                ]);
            }

            $flow = DB::table('dts_transaction_flow')->where('flow_code', $trans->transaction_flow)->first();
            if ($flow) {
                $prevSeq = DB::table('dts_sequence_list')
                    ->where('control_id', $flow->id)
                    ->where('sequence_ranking', $trans->sequence - 1)
                    ->first();
                $totalTimeReceived = null;
                if ($prevSeq && $prevSeq->date_out) {
                    $totalTimeReceived = \App\Services\DtsWorkingHoursService::calculateDurationString($prevSeq->date_out, now());
                } elseif ($trans->sequence == 1) {
                    $totalTimeReceived = '-';
                }

                DB::table('dts_sequence_list')
                    ->where('control_id', $flow->id)
                    ->where('sequence_ranking', $trans->sequence)
                    ->update([
                        'date_in' => now(),
                        'account_received' => auth()->id(),
                        'scanned_id' => true,
                        'total_time_received' => $totalTimeReceived,
                    ]);
            }

            $userFirstName = auth()->user()?->details?->first_name 
                ?: DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details')->where('account_id', auth()->id())->value('first_name')
                ?: auth()->user()?->username 
                ?: 'User';

            $controlNumber = DB::table('dts_transaction_details')->where('id', $targetId)->value('control_number') ?? '';

            if ($userOfficeCode) {
                \App\Services\DtsNotificationService::notifyReceived($userOfficeCode, $userFirstName, $controlNumber, $targetId);
            }

            if (!empty($trans->originated_from) && $trans->originated_from !== $userOfficeCode) {
                \App\Services\DtsNotificationService::notifyReceived($trans->originated_from, $userFirstName, $controlNumber, $targetId);
            }
        });

        if ($this->selectedTransactionId === $targetId) {
            $this->loadSelectedTransaction();
        }

        if ($alreadyReceived) {
            session()->flash('error', 'This document has already been received at your office.');
        }
    }

    /**
     * Completes transaction.
     * @return void
     */
    public function closeRevisionResubmitModal(): void
    {
        $this->showRevisionResubmitModal = false;
    }

    public function confirmRevisionResubmit(): void
    {
        $this->showRevisionResubmitModal = false;
        $this->completeTransaction(true);
    }

    public function completeTransaction(bool $confirmedRevision = false): void
    {
        if (!\App\Services\DtsWorkingHoursService::canProcessStationAction()) {
            session()->flash('error', \App\Services\DtsWorkingHoursService::getStationActionRestrictionNotice());
            return;
        }

        $perms = auth()->user()?->permissions;
        if ($perms && !$perms->is_sadm && !$perms->can_dts_user_received) {
            return;
        }

        $rateCheck = \App\Services\RateLimiterService::check('dts_action');
        if (!$rateCheck['allowed']) {
            session()->flash('error', $rateCheck['message']);
            return;
        }

        if (!$this->selectedTransactionId || !$this->selectedTransaction) {
            return;
        }

        if (strtolower((string) ($this->selectedTransaction->status ?? '')) === 'cancelled') {
            session()->flash('error', 'Cancelled transactions are permanent and cannot be restored to active.');
            return;
        }

        $userOfficeCode = auth()->user()?->details?->office?->office_code;
        if ($this->selectedTransaction->current_office !== $userOfficeCode) {
            return;
        }

        if (!\App\Services\DtsReceiveGuardService::alreadyReceived($this->selectedTransactionId, $userOfficeCode)) {
            session()->flash('error', 'You must receive this transaction first before forwarding or completing it.');
            return;
        }

        $flow = DB::table('dts_transaction_flow')
            ->where('flow_code', $this->selectedTransaction->transaction_flow)
            ->first();

        if (!$flow) {
            return;
        }

        if ($this->activeAction === 'To be Forwarded to') {
            if (empty($this->forwardToOfficeCode)) {
                session()->flash('error', 'Please select a destination office to forward to.');
                return;
            }

            if ($this->forwardToOfficeCode === '[HUB]' && empty($this->forwardHubOffices)) {
                session()->flash('error', 'Please select at least one recipient office for Office Hub broadcast.');
                return;
            }

            try {
                $result = \App\Services\DtsRoutingService::forwardToOtherOffice(
                    $this->selectedTransactionId,
                    $this->forwardToOfficeCode,
                    $this->activeNotes,
                    auth()->id(),
                    $this->forwardHubOffices
                );
                session()->flash('success', "Transaction '{$result['control_number']}' has been forwarded to {$result['target_office_name']}!");
                $this->closeTransaction();
            } catch (\Throwable $e) {
                session()->flash('error', 'Failed to forward transaction: ' . $e->getMessage());
            }
            return;
        }

        if (
            !$confirmedRevision
            && strtolower($this->selectedTransaction->status ?? '') === 'revision'
            && !in_array(strtolower(trim($this->activeAction)), ['for revision', 'returned for revision'], true)
        ) {
            $this->showRevisionResubmitModal = true;
            return;
        }

        // Calculate time duration
        $duration = null;
        $currentStep = DB::table('dts_sequence_list')
            ->where('control_id', $flow->id)
            ->where('sequence_ranking', $this->selectedTransaction->sequence)
            ->first();
        if ($currentStep && $currentStep->date_in) {
            $duration = \App\Services\DtsWorkingHoursService::calculateDurationString($currentStep->date_in);
        }

        // Update current step in sequence list
        DB::table('dts_sequence_list')
            ->where('control_id', $flow->id)
            ->where('sequence_ranking', $this->selectedTransaction->sequence)
            ->update([
                'date_out' => now(),
                'account_forwarded' => auth()->id(),
                'action_needed' => $this->activeAction,
                'note' => $this->activeNotes,
                'total_time_completed' => $duration,
            ]);

        if ($this->activeAction === 'For Revision') {
            // Returned for Revision
            $updateTransData = [
                'current_office' => $this->selectedTransaction->originated_from,
                'sequence' => 1,
                'status' => 'revision',
            ];
            if (\Illuminate\Support\Facades\Schema::hasColumn('dts_transactions', 'revision_requested_by_sequence')) {
                $updateTransData['revision_requested_by_sequence'] = $this->selectedTransaction->sequence;
                $updateTransData['revision_requested_by_office'] = $userOfficeCode;
            }

            DB::table('dts_transactions')
                ->where('transaction_id', $this->selectedTransactionId)
                ->update($updateTransData);

            // Reset subsequent steps and set first step as active again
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
                    'date_in' => now(),
                    'date_out' => null,
                    'account_received' => auth()->id(),
                    'account_forwarded' => null,
                    'action_needed' => 'Returned for Revision',
                    'note' => $this->activeNotes,
                    'total_time_completed' => null,
                ]);

            DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')->insert([
                'transaction_id' => $this->selectedTransactionId,
                'office_code' => $this->selectedTransaction->originated_from,
                'type' => 'returned',
                'date_in' => now(),
                'date_out' => null,
                'notes' => 'Returned for revision from ' . $userOfficeCode . ': ' . $this->activeNotes,
                'performed_by' => auth()->id(),
            ]);

        } else {
            // Forwarded/Completed logic
            $targetSeqNum = $this->selectedTransaction->sequence + 1;
            if ($this->selectedTransaction->status === 'revision') {
                $reqSeq = $this->selectedTransaction->revision_requested_by_sequence ?? null;
                if ($this->resubmitTarget === 'requestor' && $reqSeq && $reqSeq > 1) {
                    $targetSeqNum = (int)$reqSeq;
                } else {
                    $targetSeqNum = 2; // Option A: Restart at next sequential step
                }
            }

            $nextSequence = DB::table('dts_sequence_list')
                ->where('control_id', $flow->id)
                ->where('sequence_ranking', $targetSeqNum)
                ->first();

            // Also update the sub_document_tracking_system_logs completion of current step
            DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')
                ->where('transaction_id', $this->selectedTransactionId)
                ->where('office_code', $userOfficeCode)
                ->whereNull('date_out')
                ->update([
                    'date_out' => now(),
                    'type' => 'received',
                    'notes' => $this->activeNotes,
                    'performed_by' => auth()->id(),
                ]);

            if ($nextSequence) {
                // Resolve destination office code if special symbol (ORIGIN or [H])
                $destOfficeCode = $nextSequence->office_code;
                $originatedFrom = $this->selectedTransaction->originated_from;
                if ($destOfficeCode === 'ORIGIN') {
                    $destOfficeCode = $originatedFrom;
                } elseif ($destOfficeCode === '[H]') {
                    $originOffice = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('office_code', $originatedFrom)->first();
                    if ($originOffice && $originOffice->cluster) {
                        $cluster = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_cluster') ? 'sys_cluster' : 'cluster')->where('cluster_code', $originOffice->cluster)->first();
                        if ($cluster && $cluster->cluster_head) {
                            $destOfficeCode = $cluster->cluster_head;
                        }
                    }
                }

                // Route to next office
                $updateTransData = [
                    'current_office' => $destOfficeCode,
                    'sequence' => $targetSeqNum,
                    'status' => 'ongoing',
                ];
                if ($this->selectedTransaction->status === 'revision' && \Illuminate\Support\Facades\Schema::hasColumn('dts_transactions', 'revision_resubmit_type')) {
                    $updateTransData['revision_resubmit_type'] = $this->resubmitTarget;
                }

                DB::table('dts_transactions')
                    ->where('transaction_id', $this->selectedTransactionId)
                    ->update($updateTransData);

                if ($this->selectedTransaction->status === 'revision') {
                    $reqSeq = $this->selectedTransaction->revision_requested_by_sequence ?? null;
                    if ($reqSeq && $this->resubmitTarget === 'start') {
                        DB::table('dts_sequence_list')
                            ->where('control_id', $flow->id)
                            ->where('sequence_ranking', '>', 1)
                            ->where('sequence_ranking', '<=', $reqSeq)
                            ->update([
                                'date_in' => null,
                                'date_out' => null,
                                'action_needed' => null,
                                'note' => null,
                                'total_time_completed' => null,
                            ]);
                    }
                }

                // Update next step in sequence list (date_in remains null until received at next office)
                DB::table('dts_sequence_list')
                    ->where('control_id', $flow->id)
                    ->where('sequence_ranking', $targetSeqNum)
                    ->update([
                        'date_in' => null,
                        'date_out' => null,
                        'action_needed' => null,
                        'note' => null,
                        'total_time_completed' => null,
                    ]);

                // Create next pending log
                $logNote = ($this->selectedTransaction->status === 'revision')
                    ? ($this->resubmitTarget === 'requestor' ? 'Resubmitted directly to ' : 'Resubmitted to ') . $destOfficeCode
                    : 'Forwarded from ' . auth()->user()?->details?->office?->office_name;

                DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')->insert([
                    'transaction_id' => $this->selectedTransactionId,
                    'office_code' => $destOfficeCode,
                    'type' => 'forwarded',
                    'date_in' => null,
                    'date_out' => null,
                    'notes' => $logNote,
                    'performed_by' => auth()->id(),
                ]);

                $userFirstName = auth()->user()?->details?->first_name 
                    ?: DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details')->where('account_id', auth()->id())->value('first_name')
                    ?: auth()->user()?->username 
                    ?: 'User';

                $controlNo = $this->selectedTransaction->control_number ?? $this->controlNumber ?? '';
                $transId = $this->selectedTransactionId;

                if ($userOfficeCode) {
                    \App\Services\DtsNotificationService::notifyForwarded($userOfficeCode, $userFirstName, $controlNo, $transId);
                }

                if (!empty($destOfficeCode)) {
                    \App\Services\DtsNotificationService::notifyWaitingToBeReceived($destOfficeCode, $controlNo, $transId);
                }
            } else {
                // Flow sequence complete - keep transaction in Current Transactions for file upload
            }
        }

        $perms = auth()->user()?->permissions;
        $isIssuance = ($this->selectedTransaction?->trans_type ?? '') === 'issuances';
        $canCtrlMod = $isIssuance ? ($perms?->can_dts_modify_issuance_control_no ?? false) : ($perms?->can_dts_modify_control_no ?? false);
        if ($perms && ($perms->is_sadm || $perms->can_dts_modify_transaction || $canCtrlMod || ($perms->can_dts_list_modify_transaction ?? false))) {
            DB::table('dts_transaction_details')
                ->where('id', $this->selectedTransactionId)
                ->update([
                    'control_number' => $this->controlNumber,
                    'copy_filled_id' => $this->fileCode ?: null,
                    'subject' => $this->particulars,
                    'classification' => $this->classification ?: null,
                    'action_needed' => $this->actionNeeded ?: null,
                ]);
        }

        $this->closeTransaction();
    }

    /**
     * Deletes or deactivates the specified transaction.
     * @return void
     */
        public function reopenTransaction(): void
    {
        $perms = auth()->user()?->permissions;
        if ($perms && !$perms->is_sadm && !$perms->can_dts_modify_transaction && !$perms->can_dts_user_received) {
            return;
        }

        if (!$this->selectedTransactionId || !$this->selectedTransaction) {
            return;
        }

        if (strtolower((string) ($this->selectedTransaction->status ?? '')) === 'cancelled') {
            session()->flash('error', 'Cancelled transactions are permanent and cannot be restored to active.');
            return;
        }

        $userOfficeCode = auth()->user()?->details?->office?->office_code;

        DB::transaction(function () use ($userOfficeCode) {
            $effectiveOffice = ($this->selectedTransaction->current_office === 'ORIGIN') 
                ? $this->selectedTransaction->originated_from 
                : $this->selectedTransaction->current_office;

            DB::table('dts_transactions')
                ->where('transaction_id', $this->selectedTransactionId)
                ->update([
                    'status' => 'ongoing',
                    'current_office' => $effectiveOffice,
                ]);

            DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')->insert([
                'transaction_id' => $this->selectedTransactionId,
                'office_code' => $userOfficeCode ?: $effectiveOffice,
                'type' => 'received',
                'date_in' => now(),
                'date_out' => null,
                'notes' => 'Restored/Re-opened to Current Transactions for review.',
                'performed_by' => auth()->id(),
            ]);
        });

        $this->loadSelectedTransaction();
        session()->flash('success', 'Transaction successfully restored back to Active status.');
    }

    public function openCancelActionModal(string $mode): void
    {
        if (!$this->selectedTransactionId || !$this->selectedTransaction) {
            return;
        }
        $this->cancelModalMode = in_array($mode, ['revert', 'delete', 'return_for_cancel', 'cancel'], true) ? $mode : 'revert';
        $this->cancelReason = '';
        $this->cancelActionError = '';
        $this->showCancelActionModal = true;
    }

    public function closeCancelActionModal(): void
    {
        $this->showCancelActionModal = false;
        $this->cancelReason = '';
        $this->cancelActionError = '';
    }

    public function confirmCancelAction(?string $mode = null, ?string $reason = null, ?string $transactionId = null): void
    {
        $targetId = !empty($transactionId) ? $transactionId : $this->selectedTransactionId;
        if (!$targetId) {
            return;
        }

        $activeMode = !empty($mode) ? $mode : $this->cancelModalMode;
        $activeReason = $reason !== null ? $reason : $this->cancelReason;
        $this->cancelActionError = '';

        try {
            if ($activeMode === 'revert') {
                $res = \App\Services\DtsCancellationService::revertForwardedTransaction(
                    $targetId,
                    auth()->id(),
                    $activeReason
                );
                $this->closeCancelActionModal();
                $this->dispatch('close-dts-cancel-modal');
                $this->closeTransaction();
                $this->dispatch('dts-transaction-updated');
                session()->flash('success', "Transaction {$res['control_number']} has been reverted back to Received Transactions.");
            } elseif ($activeMode === 'delete') {
                $res = \App\Services\DtsCancellationService::deleteTransaction(
                    $targetId,
                    auth()->id(),
                    $activeReason
                );
                $this->closeCancelActionModal();
                $this->dispatch('close-dts-cancel-modal');
                $this->closeTransaction();
                $this->dispatch('dts-transaction-updated');
                session()->flash('success', "Transaction {$res['control_number']} has been deleted.");
            } elseif ($activeMode === 'return_for_cancel') {
                $res = \App\Services\DtsCancellationService::returnToOriginForCancellation(
                    $targetId,
                    $activeReason,
                    auth()->id()
                );
                $this->closeCancelActionModal();
                $this->dispatch('close-dts-cancel-modal');
                $this->closeTransaction();
                $this->dispatch('dts-transaction-updated');
                session()->flash('success', "Transaction {$res['control_number']} has been returned to {$res['returned_to']} for cancellation.");
            } else {
                $res = \App\Services\DtsCancellationService::cancelTransaction(
                    $targetId,
                    $activeReason,
                    auth()->id()
                );
                $this->closeCancelActionModal();
                $this->dispatch('close-dts-cancel-modal');
                $this->closeTransaction();
                $this->dispatch('dts-transaction-updated');
                session()->flash('success', "Transaction {$res['control_number']} has been permanently cancelled.");
            }
        } catch (\Throwable $e) {
            $this->cancelActionError = $e->getMessage();
            $this->dispatch('dts-cancel-modal-error', message: $e->getMessage());
        }
    }

    public function deleteTransaction(): void
    {
        $this->openCancelActionModal('delete');
    }

    /**
     * Toggles the edit all setting or state.
     * @return void
     */
    public function toggleEditAll(): void
    {
        $perms = auth()->user()?->permissions;
        $isSadm = $perms?->is_sadm ?? false;
        $isIssuance = ($this->selectedTransaction?->trans_type ?? '') === 'issuances';
        $canCtrlMod = $isIssuance ? ($perms?->can_dts_modify_issuance_control_no ?? false) : ($perms?->can_dts_modify_control_no ?? false);
        $hasWideEditClearance = $isSadm || ($perms?->can_dts_list_modify_transaction ?? false) || ($perms?->can_dts_modify_transaction ?? false) || $canCtrlMod;
        $canEditMetadata = (bool) $hasWideEditClearance;

        if (!$canEditMetadata) {
            return;
        }
        $this->editingAll = !$this->editingAll;
    }

    /**
     * Creates a new cf office record.
     * @return void
     */
    public function addCfOffice(): void
    {
        if (empty($this->selectedCfOfficeToAdd)) {
            return;
        }
        if (!in_array($this->selectedCfOfficeToAdd, $this->cfSelectedOffices)) {
            $this->cfSelectedOffices[] = $this->selectedCfOfficeToAdd;
        }
        $this->selectedCfOfficeToAdd = '';
    }

    /**
     * Deletes or deactivates the specified cf office.
     *
     * @param string $officeCode
     *
     * @return void
     */
    public function removeCfOffice(string $officeCode): void
    {
        $this->cfSelectedOffices = array_values(array_diff($this->cfSelectedOffices, [$officeCode]));
    }

    /**
     * Persists metadata only changes to the database.
     * @return void
     */
    public function saveMetadataOnly(): void
    {
        $perms = auth()->user()?->permissions;
        $isSadm = $perms?->is_sadm ?? false;
        $isIssuance = ($this->selectedTransaction?->trans_type ?? '') === 'issuances';
        $canCtrlMod = $isIssuance ? ($perms?->can_dts_modify_issuance_control_no ?? false) : ($perms?->can_dts_modify_control_no ?? false);
        $hasWideEditClearance = $isSadm || ($perms?->can_dts_list_modify_transaction ?? false) || ($perms?->can_dts_modify_transaction ?? false) || $canCtrlMod;
        $canEditMetadata = (bool) $hasWideEditClearance;

        if ($canEditMetadata) {
            try {
                DB::transaction(function () use ($hasWideEditClearance) {
                    // Find/create email access ID if provided
                    $emailAccessId = null;
                    if (!empty(trim($this->emailAccess ?? ''))) {
                        $trimmedEmail = trim($this->emailAccess);
                        $existingEmail = DB::table('dts_email_access')->where('email', $trimmedEmail)->first();
                        if (!$existingEmail) {
                            $emailAccessId = DB::table('dts_email_access')->insertGetId([
                                'email' => $trimmedEmail,
                                'is_active' => true,
                                'date_created' => now(),
                            ]);
                        } else {
                            $emailAccessId = $existingEmail->id;
                        }
                    }

                    // Sync copy furnished records
                    $copyFilledId = $this->selectedTransaction->copy_filled_id;
                    if (count($this->cfSelectedOffices) > 0) {
                        if ($copyFilledId) {
                            $cfRecord = DB::table('dts_copy_filled_transaction')->where('id', $copyFilledId)->first();
                            if ($cfRecord) {
                                // update transaction
                                DB::table('dts_copy_filled_transaction')
                                    ->where('id', $copyFilledId)
                                    ->update([
                                        'control_num' => $hasWideEditClearance ? $this->controlNumber : $this->selectedTransaction->control_number,
                                        'total_office' => count($this->cfSelectedOffices),
                                        'date_modified' => now(),
                                    ]);
                                // delete and re-insert offices
                                DB::table('dts_copy_filled_to_office')
                                    ->where('control_id', $cfRecord->assign_offices_id)
                                    ->delete();
                                foreach ($this->cfSelectedOffices as $cfOffice) {
                                    DB::table('dts_copy_filled_to_office')->insert([
                                        'control_id' => $cfRecord->assign_offices_id,
                                        'office_code' => $cfOffice,
                                    ]);
                                }
                            }
                        } else {
                            // insert new
                            $assignOfficesId = (DB::table('dts_copy_filled_transaction')->max('assign_offices_id') ?? 1000) + 1;
                            $copyFilledId = DB::table('dts_copy_filled_transaction')->insertGetId([
                                'control_num' => $hasWideEditClearance ? $this->controlNumber : $this->selectedTransaction->control_number,
                                'total_office' => count($this->cfSelectedOffices),
                                'assign_offices_id' => $assignOfficesId,
                                'data_created' => now(),
                                'date_modified' => now(),
                            ]);
                            foreach ($this->cfSelectedOffices as $cfOffice) {
                                DB::table('dts_copy_filled_to_office')->insert([
                                    'control_id' => $assignOfficesId,
                                    'office_code' => $cfOffice,
                                ]);
                            }
                        }
                    } else {
                        // if empty but had cf record, remove it
                        if ($copyFilledId) {
                            $cfRecord = DB::table('dts_copy_filled_transaction')->where('id', $copyFilledId)->first();
                            // Safely unlink copy_filled_id from transaction details first before deleting
                            DB::table('dts_transaction_details')
                                ->where('id', $this->selectedTransactionId)
                                ->update(['copy_filled_id' => null]);

                            if ($cfRecord) {
                                DB::table('dts_copy_filled_to_office')->where('control_id', $cfRecord->assign_offices_id)->delete();
                                DB::table('dts_copy_filled_transaction')->where('id', $copyFilledId)->delete();
                            }
                            $copyFilledId = null;
                        }
                    }

                    $reqId = null;
                    if (!empty(trim($this->requestorName ?? ''))) {
                        $reqOffice = $this->sourceOffice ?: ($this->selectedTransaction->source_office ?? ($this->selectedTransaction->originated_from ?? 'ORIGIN'));
                        $existingReq = DB::table('dts_requestor_history')
                            ->where('requestor_name', trim($this->requestorName))
                            ->where('office', $reqOffice)
                            ->first();
                        if ($existingReq) {
                            $reqId = $existingReq->id;
                            if (!empty($this->requestorPosition)) {
                                DB::table('dts_requestor_history')
                                    ->where('id', $existingReq->id)
                                    ->update(['requestor_position' => trim($this->requestorPosition)]);
                            }
                        } else {
                            $reqId = DB::table('dts_requestor_history')->insertGetId([
                                'requestor_name' => trim($this->requestorName),
                                'requestor_position' => trim($this->requestorPosition ?? ''),
                                'office' => $reqOffice,
                                'is_active' => true,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ]);
                        }
                    }

                    $controlNumberToSave = $hasWideEditClearance ? $this->controlNumber : $this->selectedTransaction->control_number;

                    DB::table('dts_transaction_details')
                        ->where('id', $this->selectedTransactionId)
                        ->update([
                            'control_number' => $controlNumberToSave,
                            'copy_filled_id' => $copyFilledId ?: null,
                            'subject' => $this->particulars,
                            'classification' => $this->classification ?: null,
                            'action_needed' => $this->actionNeeded ?: null,
                            'source_office' => $this->sourceOffice ?: ($this->selectedTransaction->source_office ?? null),
                            'apply_to_office' => $this->applyToOffice ?: ($this->selectedTransaction->apply_to_office ?? null),
                            'requestor_id' => $reqId,
                            'email_access' => $emailAccessId,
                            'document_password' => $this->docPassword ?: null,
                            'transaction_flow' => $this->transactionFlow,
                        ]);

                    $flow = DB::table('dts_transaction_flow')->where('flow_code', $this->transactionFlow)->first();
                    if ($flow) {
                        $originalSequence = DB::table('dts_sequence_list')
                            ->where('control_id', $flow->id)
                            ->orderBy('sequence_ranking', 'asc')
                            ->get()
                            ->keyBy('sequence_ranking');

                        if (str_starts_with($flow->flow_code, 'FLOW-CUSTOM-')) {
                            DB::table('dts_sequence_list')->where('control_id', $flow->id)->delete();
                            foreach ($this->flowOffices as $rank => $officeData) {
                                $rank1 = $rank + 1;
                                $officeCode = is_array($officeData) ? $officeData['office_code'] : $officeData->office_code;
                                $isLocked = is_array($officeData) ? ($officeData['is_locked'] ?? false) : ($officeData->is_locked ?? false);
                                
                                $orig = $originalSequence->get($rank1);
                                if ($isLocked && $orig) {
                                    $origDateIn = is_array($orig) ? ($orig['date_in'] ?? null) : ($orig->date_in ?? null);
                                    $origDateOut = is_array($orig) ? ($orig['date_out'] ?? null) : ($orig->date_out ?? null);
                                    $origActionNeeded = is_array($orig) ? ($orig['action_needed'] ?? null) : ($orig->action_needed ?? null);
                                    $origNote = is_array($orig) ? ($orig['note'] ?? null) : ($orig->note ?? null);
                                    $origTotalTime = is_array($orig) ? ($orig['total_time_completed'] ?? null) : ($orig->total_time_completed ?? null);

                                    DB::table('dts_sequence_list')->insert([
                                        'control_id' => $flow->id,
                                        'sequence_ranking' => $rank1,
                                        'office_code' => $officeCode,
                                        'date_in' => $origDateIn,
                                        'date_out' => $origDateOut,
                                        'action_needed' => $origActionNeeded,
                                        'note' => $origNote,
                                        'total_time_completed' => $origTotalTime,
                                    ]);
                                } else {
                                    DB::table('dts_sequence_list')->insert([
                                        'control_id' => $flow->id,
                                        'sequence_ranking' => $rank1,
                                        'office_code' => $officeCode,
                                        'date_in' => null,
                                        'date_out' => null,
                                        'action_needed' => null,
                                        'note' => null,
                                        'total_time_completed' => null,
                                    ]);
                                }
                            }
                        } else {
                            $predefinedOffices = DB::table('dts_sequence_list')
                                ->where('control_id', $flow->id)
                                ->orderBy('sequence_ranking', 'asc')
                                ->pluck('office_code')
                                ->toArray();
                            
                            $currentOfficeCodes = array_map(fn($o) => is_array($o) ? $o['office_code'] : $o->office_code, $this->flowOffices);
                            
                            if ($predefinedOffices !== $currentOfficeCodes) {
                                $newFlowCode = 'FLOW-CUSTOM-' . strtoupper(Str::random(10));
                                $maxId = DB::table('dts_transaction_flow')->max('id') ?? 0;
                                $newFlowId = $maxId + 1;
                                
                                DB::table('dts_transaction_flow')->insert([
                                    'flow_code' => $newFlowCode,
                                    'flow_name' => 'Flow for ' . $controlNumberToSave . ' (' . $newFlowCode . ')',
                                    'id' => $newFlowId,
                                    'is_active' => true,
                                    'added_by' => auth()->id() ?? 1,
                                    'date_added' => now(),
                                    'flow_use' => 'none',
                                    'flow_for' => 'system',
                                    'referenced_flow' => $flow ? ($flow->referenced_flow ?? $flow->flow_name) : null,
                                ]);

                                foreach ($this->flowOffices as $rank => $officeData) {
                                    $rank1 = $rank + 1;
                                    $officeCode = is_array($officeData) ? $officeData['office_code'] : $officeData->office_code;
                                    $isLocked = is_array($officeData) ? ($officeData['is_locked'] ?? false) : ($officeData->is_locked ?? false);
                                    
                                    $orig = $originalSequence->get($rank1);
                                    if ($isLocked && $orig) {
                                        $origDateIn = is_array($orig) ? ($orig['date_in'] ?? null) : ($orig->date_in ?? null);
                                        $origDateOut = is_array($orig) ? ($orig['date_out'] ?? null) : ($orig->date_out ?? null);
                                        $origActionNeeded = is_array($orig) ? ($orig['action_needed'] ?? null) : ($orig->action_needed ?? null);
                                        $origNote = is_array($orig) ? ($orig['note'] ?? null) : ($orig->note ?? null);
                                        $origTotalTime = is_array($orig) ? ($orig['total_time_completed'] ?? null) : ($orig->total_time_completed ?? null);

                                        DB::table('dts_sequence_list')->insert([
                                            'control_id' => $newFlowId,
                                            'sequence_ranking' => $rank1,
                                            'office_code' => $officeCode,
                                            'date_in' => $origDateIn,
                                            'date_out' => $origDateOut,
                                            'action_needed' => $origActionNeeded,
                                            'note' => $origNote,
                                            'total_time_completed' => $origTotalTime,
                                        ]);
                                    } else {
                                        DB::table('dts_sequence_list')->insert([
                                            'control_id' => $newFlowId,
                                            'sequence_ranking' => $rank1,
                                            'office_code' => $officeCode,
                                            'date_in' => null,
                                            'date_out' => null,
                                            'action_needed' => null,
                                            'note' => null,
                                            'total_time_completed' => null,
                                        ]);
                                    }
                                }
                                $this->transactionFlow = $newFlowCode;
                                
                                DB::table('dts_transaction_details')
                                    ->where('id', $this->selectedTransactionId)
                                    ->update(['transaction_flow' => $newFlowCode]);
                            }
                        }
                    }
                });

                $this->loadSelectedTransaction();
                $this->editingAll = false;
                $this->dispatch('dts-transaction-updated');
                session()->flash('success', 'Transaction details updated successfully.');
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Error saving transaction metadata: ' . $e->getMessage(), [
                    'exception' => $e,
                    'transaction_id' => $this->selectedTransactionId,
                ]);
                session()->flash('error', 'Failed to save changes: ' . $e->getMessage());
            }
        }
        $this->editingAll = false;
    }
};
?>

@push('styles')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    @vite(['resources/css/dts/internal.css', 'resources/css/dts/receive.css', 'resources/css/dts/list_transaction.css'])
    <style>
        .dts-topbar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 16px 24px;
            margin-bottom: 20px;
            gap: 16px;
            flex-wrap: nowrap;
        }
        .dts-nav-group {
            display: flex;
            gap: 8px;
            align-items: center;
            flex-shrink: 0;
        }
        .dts-topbar-actions {
            display: flex;
            gap: 10px;
            align-items: center;
            flex-shrink: 0;
            margin-left: auto;
        }
        .dts-nav-btn--back {
            margin-left: 0 !important;
        }
        .dts-responsive-icon-btn {
            display: inline-flex !important;
            align-items: center !important;
            justify-content: center !important;
            flex-shrink: 0;
        }
        @media screen and (max-width: 1600px) {
            .dts-responsive-icon-btn {
                padding: 0 12px !important;
                width: 42px !important;
                min-width: 42px !important;
                height: 42px !important;
                justify-content: center !important;
                border-radius: 8px !important;
            }
            .dts-responsive-icon-btn .dts-btn-label {
                display: none !important;
            }
            .dts-responsive-icon-btn .dts-btn-icon,
            .dts-responsive-icon-btn i,
            .dts-responsive-icon-btn svg {
                margin-right: 0 !important;
                margin-left: 0 !important;
            }
            .dts-search-wrap {
                width: 220px !important;
                max-width: 260px !important;
            }
        }
        @media screen and (max-width: 1200px) {
            .dts-search-wrap {
                width: 170px !important;
                max-width: 200px !important;
            }
        }
        @media screen and (max-width: 768px) {
            .dts-topbar {
                flex-wrap: wrap !important;
                padding: 12px 14px;
                gap: 10px;
            }
            .dts-nav-group {
                overflow-x: auto;
                max-width: 100%;
                padding-bottom: 2px;
            }
            .dts-topbar-actions {
                width: 100%;
            }
            .dts-topbar-actions .dts-search-wrap {
                flex: 1;
                width: 100% !important;
                max-width: 100% !important;
                min-width: 120px;
            }
        }

/* ═══════════════════════════════════════════════════════════════
           DTS ISSUANCE OVERHAULED MODAL (Unique Registry Dossier)
           ═══════════════════════════════════════════════════════════════ */
                /* ═══════════════════════════════════════════════════════════════
           DTS TIMELINE VIEW (Flowchart & Hover Tooltips)
           ═══════════════════════════════════════════════════════════════ */
        .dts-timeline-node-wrapper {
            position: relative;
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            margin: 0;
        }
        .dts-timeline-node-wrapper .dts-node-tooltip {
            position: absolute;
            bottom: 42px;
            left: 50%;
            transform: translateX(-50%);
            width: 220px;
            background: #0f172a;
            color: #f8fafc;
            padding: 8px 11px;
            border-radius: 8px;
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.5);
            border: 1px solid #334155;
            opacity: 0;
            visibility: hidden;
            pointer-events: none;
            transition: opacity 0.15s ease, visibility 0.15s ease;
            z-index: 9999;
            text-align: left;
            font-size: 11px;
            line-height: 1.4;
        }
        .dts-timeline-node-wrapper .dts-node-tooltip::after {
            content: '';
            position: absolute;
            top: 100%;
            left: 50%;
            transform: translateX(-50%);
            border-width: 6px;
            border-style: solid;
            border-color: #0f172a transparent transparent transparent;
        }
        .dts-timeline-node-wrapper:first-child .dts-node-tooltip {
            left: -10px;
            right: auto;
            transform: none;
        }
        .dts-timeline-node-wrapper:first-child .dts-node-tooltip::after {
            left: 26px;
            right: auto;
            transform: none;
        }
        .dts-timeline-node-wrapper:last-child .dts-node-tooltip {
            left: auto;
            right: -10px;
            transform: none;
        }
        .dts-timeline-node-wrapper:last-child .dts-node-tooltip::after {
            left: auto;
            right: 26px;
            transform: none;
        }
        .dts-timeline-node-wrapper:only-child .dts-node-tooltip,
        .dts-timeline-node-wrapper:first-child:last-child .dts-node-tooltip {
            left: 50%;
            right: auto;
            transform: translateX(-50%);
        }
        .dts-timeline-node-wrapper:only-child .dts-node-tooltip::after,
        .dts-timeline-node-wrapper:first-child:last-child .dts-node-tooltip::after {
            left: 50%;
            right: auto;
            transform: translateX(-50%);
        }
        .dts-timeline-node-wrapper:hover .dts-node-tooltip {
            opacity: 1 !important;
            visibility: visible !important;
        }
        .dts-timeline-node-dot {
            transition: all 0.2s ease;
        }
        .dts-timeline-node-wrapper:hover .dts-timeline-node-dot {
            transform: scale(1.15) !important;
        }

        .dts-im-backdrop {
            position: fixed;
            inset: 0;
            z-index: 9999;
            background: rgba(15, 23, 42, 0.7);
            backdrop-filter: blur(8px);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
            box-sizing: border-box;
            animation: dtsImFadeIn 0.2s ease-out;
        }
        @keyframes dtsImFadeIn {
            from { opacity: 0; transform: scale(0.98); }
            to { opacity: 1; transform: scale(1); }
        }
        .dts-im-card {
            background: #ffffff;
            width: 100%;
            max-width: 1060px;
            max-height: 94vh;
            border-radius: 18px;
            box-shadow: 0 25px 60px -15px rgba(15, 23, 42, 0.4), 0 0 0 1px rgba(255, 255, 255, 0.1);
            display: flex;
            flex-direction: column;
            overflow: hidden;
            font-family: 'Inter', system-ui, -apple-system, sans-serif;
            border: 1px solid #e2e8f0;
        }
        .dts-im-header {
            background: linear-gradient(135deg, #091b3e 0%, #173878 50%, #1e40af 100%);
            color: #ffffff;
            padding: 20px 26px 18px;
            flex-shrink: 0;
            position: relative;
            border-bottom: 1px solid rgba(255, 255, 255, 0.12);
        }
        .dts-im-header-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 12px;
        }
        .dts-im-header-identity {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }
        .dts-im-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 6px;
            background: rgba(255, 255, 255, 0.15);
            border: 1px solid rgba(255, 255, 255, 0.25);
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.8px;
            text-transform: uppercase;
            color: #e0f2fe;
        }
        .dts-im-status-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 11.5px;
            font-weight: 700;
            border: 1px solid transparent;
        }
        .dts-im-close-btn {
            background: rgba(255, 255, 255, 0.15);
            border: 1px solid rgba(255, 255, 255, 0.2);
            font-size: 20px;
            color: #ffffff;
            cursor: pointer;
            border-radius: 50%;
            width: 34px;
            height: 34px;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.15s ease;
            line-height: 1;
        }
        .dts-im-close-btn:hover {
            background: rgba(255, 255, 255, 0.3);
            transform: rotate(90deg);
        }
        .dts-im-header-main {
            display: flex;
            align-items: flex-end;
            justify-content: space-between;
            gap: 16px;
            flex-wrap: wrap;
        }
        .dts-im-control-wrap {
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        .dts-im-control-label {
            font-size: 10.5px;
            font-weight: 700;
            letter-spacing: 0.9px;
            text-transform: uppercase;
            color: #93c5fd;
        }
        .dts-im-control-val {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            font-size: 20px;
            font-weight: 800;
            color: #ffffff;
            font-family: 'JetBrains Mono', monospace, monospace;
            letter-spacing: 0.5px;
        }
        .dts-im-copy-btn {
            background: rgba(255, 255, 255, 0.18);
            border: 1px solid rgba(255, 255, 255, 0.25);
            color: #ffffff;
            border-radius: 6px;
            padding: 3px 9px;
            font-size: 11px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: all 0.15s ease;
        }
        .dts-im-copy-btn:hover {
            background: rgba(255, 255, 255, 0.3);
        }
        .dts-im-meta-cluster {
            display: flex;
            align-items: center;
            gap: 14px;
            flex-wrap: wrap;
        }
        .dts-im-meta-item {
            display: flex;
            align-items: center;
            gap: 8px;
            background: rgba(15, 23, 42, 0.35);
            padding: 6px 12px;
            border-radius: 8px;
            border: 1px solid rgba(255, 255, 255, 0.15);
        }
        .dts-im-meta-item i {
            color: #93c5fd;
            font-size: 13px;
        }
        .dts-im-meta-k {
            display: block;
            font-size: 9.5px;
            text-transform: uppercase;
            font-weight: 700;
            letter-spacing: 0.5px;
            color: #cbd5e1;
        }
        .dts-im-meta-v {
            display: block;
            font-size: 12px;
            font-weight: 600;
            color: #ffffff;
            white-space: nowrap;
        }
        .dts-im-body {
            padding: 22px 26px;
            overflow-y: auto;
            display: flex;
            flex-direction: column;
            gap: 20px;
            background: #f8fafc;
        }
        .dts-im-card-panel {
            background: #ffffff;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
            padding: 18px 20px;
        }
        .dts-im-panel-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 12px;
            gap: 10px;
        }
        .dts-im-panel-title {
            font-size: 13.5px;
            font-weight: 700;
            color: #0f172a;
            display: flex;
            align-items: center;
            gap: 8px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }
        .dts-im-subject-box {
            border-left: 4px solid #2563eb;
            background: #f8fafc;
            border-radius: 0 8px 8px 0;
            padding: 12px 16px;
            font-size: 13.5px;
            line-height: 1.6;
            color: #1e293b;
            font-weight: 500;
            margin-bottom: 16px;
        }
        .dts-im-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
            gap: 12px;
        }
        .dts-im-tile {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 10px 14px;
            display: flex;
            flex-direction: column;
            gap: 4px;
        }
        .dts-im-tile-k {
            font-size: 10.5px;
            font-weight: 700;
            color: #64748b;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .dts-im-tile-v {
            font-size: 13px;
            font-weight: 600;
            color: #0f172a;
            word-break: break-word;
        }
        .dts-im-tabs {
            display: flex;
            align-items: center;
            gap: 6px;
            background: #f1f5f9;
            padding: 4px;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
        }
        .dts-im-tab-btn {
            border: none;
            background: transparent;
            padding: 6px 14px;
            border-radius: 7px;
            font-size: 12px;
            font-weight: 600;
            color: #64748b;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.15s ease;
        }
        .dts-im-tab-btn.active {
            background: #ffffff;
            color: #1e40af;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.08);
        }
        .dts-im-table-wrap {
            width: 100%;
            overflow-x: auto;
            border-radius: 10px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.04);
        }
        .dts-im-table {
            width: 100%;
            border-collapse: separate;
            border-spacing: 0;
            font-size: 12.5px;
            text-align: left;
        }
        .dts-im-table th {
            background: #f1f5f9;
            color: #475569;
            font-weight: 700;
            padding: 10px 14px;
            border-bottom: 1.5px solid #cbd5e1;
            font-size: 11px;
            text-transform: uppercase;
            letter-spacing: 0.6px;
            white-space: nowrap;
        }
        .dts-im-table td {
            padding: 12px 14px;
            border-bottom: 1px solid #f1f5f9;
            vertical-align: middle;
            color: #334155;
            background: #ffffff;
        }
        .dts-im-table tbody tr:hover td {
            background: #f8fafc;
        }
        .dts-im-table tbody tr:last-child td {
            border-bottom: none;
        }
        .dts-im-step-num {
            width: 24px;
            height: 24px;
            border-radius: 50%;
            background: #e0f2fe;
            color: #0284c7;
            font-weight: 700;
            font-size: 11.5px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
        .dts-im-office-badge {
            font-weight: 700;
            color: #1e40af;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            padding: 2px 8px;
            border-radius: 4px;
            font-size: 11.5px;
            margin-right: 6px;
            display: inline-block;
        }
        .dts-im-user-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            font-size: 11.5px;
            color: #475569;
            margin-top: 3px;
        }
        .dts-im-duration-pill {
            background: #f1f5f9;
            color: #475569;
            padding: 3px 8px;
            border-radius: 12px;
            font-size: 11px;
            font-weight: 600;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            white-space: nowrap;
        }
        .dts-im-footer {
            padding: 14px 26px;
            background: #ffffff;
            border-top: 1px solid #e2e8f0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            flex-wrap: wrap;
            flex-shrink: 0;
        }
        .dts-im-footer-group {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .dts-im-btn {
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #334155;
            padding: 8px 14px;
            border-radius: 8px;
            font-size: 12.5px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.15s ease;
            font-family: inherit;
            line-height: 1;
        }
        .dts-im-btn:hover {
            background: #f8fafc;
            border-color: #94a3b8;
        }
        .dts-im-btn-primary {
            background: #2563eb;
            color: #ffffff;
            border-color: #1d4ed8;
        }
        .dts-im-btn-primary:hover {
            background: #1d4ed8;
        }
        .dts-im-btn-success {
            background: #16a34a;
            color: #ffffff;
            border-color: #15803d;
        }
        .dts-im-btn-success:hover {
            background: #15803d;
        }
        .dts-im-btn-danger {
            background: #fee2e2;
            color: #b91c1c;
            border-color: #fca5a5;
        }
        .dts-im-btn-danger:hover {
            background: #fecaca;
        }

        /* Dark Mode Overrides */
        [data-theme="dark"] .dts-im-card {
            background: #0f172a;
            border-color: #1e293b;
            color: #f8fafc;
        }
        [data-theme="dark"] .dts-im-body {
            background: #090d16;
        }
        [data-theme="dark"] .dts-im-card-panel {
            background: #131c2e;
            border-color: #1e293b;
        }
        [data-theme="dark"] .dts-im-panel-title {
            color: #f8fafc;
        }
        [data-theme="dark"] .dts-im-subject-box {
            background: #1e293b;
            color: #f1f5f9;
        }
        [data-theme="dark"] .dts-im-tile {
            background: #1a2438;
            border-color: #334155;
        }
        [data-theme="dark"] .dts-im-tile-v {
            color: #f8fafc;
        }
        [data-theme="dark"] .dts-im-tabs {
            background: #1e293b;
            border-color: #334155;
        }
        [data-theme="dark"] .dts-im-tab-btn.active {
            background: #0f172a;
            color: #60a5fa;
        }
        [data-theme="dark"] .dts-im-table th {
            background: #1e293b;
            color: #cbd5e1;
            border-color: #334155;
        }
        [data-theme="dark"] .dts-im-table td {
            background: #131c2e;
            color: #e2e8f0;
            border-color: #1e293b;
        }
        [data-theme="dark"] .dts-im-table tbody tr:hover td {
            background: #1a2438;
        }
        [data-theme="dark"] .dts-im-footer {
            background: #0f172a;
            border-color: #1e293b;
        }
        [data-theme="dark"] .dts-im-btn {
            background: #1e293b;
            border-color: #334155;
            color: #e2e8f0;
        }
        [data-theme="dark"] .dts-im-btn:hover {
            background: #334155;
        }
        .status-standby {
            background-color: #fef3c7 !important;
            color: #92400e !important;
        }
    
        </style>
@endpush

<div class="dts-page min-h-screen" wire:poll.5s.keep-alive>
    @php
        $perms = auth()->user()?->permissions;
        $isSadm = $perms?->is_sadm ?? false;
        $isIssuance = ($this->selectedTransaction?->trans_type ?? '') === 'issuances';
        $canCtrlMod = $isIssuance ? ($perms?->can_dts_modify_issuance_control_no ?? false) : ($perms?->can_dts_modify_control_no ?? false);
        $hasWideEditClearance = $isSadm || ($perms?->can_dts_list_modify_transaction ?? false) || ($perms?->can_dts_modify_transaction ?? false) || $canCtrlMod;
        $canEditMetadata = isset($selectedTransaction) && (bool) $hasWideEditClearance;
        $canProcess = $isSadm || ($perms?->can_dts_user_received ?? false);
    @endphp

    @if(\App\Services\DtsWorkingHoursService::isEnabled() && !\App\Services\DtsWorkingHoursService::isWithinWorkingHours())
        <div style="background: #fffbeb; border: 1px solid #fde68a; border-left: 5px solid #d97706; padding: 12px 18px; margin: 0 0 16px 0; border-radius: 8px; display: flex; align-items: center; justify-content: space-between; gap: 14px; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
            <div style="display: flex; align-items: center; gap: 12px;">
                <i class="fa-solid fa-business-time" style="color: #d97706; font-size: 18px; flex-shrink: 0;"></i>
                <div>
                    <strong style="font-size: 13px; color: #92400e; display: block;">System Outside Working Hours Mode</strong>
                    <span style="font-size: 12px; color: #b45309; line-height: 1.4;">
                        Document tracking &amp; viewing are available. Receiving, forwarding, proceeding, and completing are restricted outside configured hours ({{ \App\Services\DtsWorkingHoursService::getWorkingHoursWindowNotice() }}). New transactions created now will be held and dispatched at the start of the next working hours.
                    </span>
                </div>
            </div>
            <span style="font-size: 11px; font-weight: 700; text-transform: uppercase; background: #fef3c7; color: #b45309; padding: 4px 8px; border-radius: 6px; white-space: nowrap; border: 1px solid #fcd34d;">Processing Paused</span>
        </div>
    @endif

    <div class="dts-topbar">
        <div class="dts-nav-group">

            <button wire:click="setTab('all')"
                class="dts-nav-btn dts-nav-btn--back {{ $activeTab === 'all' ? 'dts-nav-btn--active' : 'dts-nav-btn--inactive dts-nav-btn--pill' }}">
                <svg class="dts-nav-icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 19 19" fill="none">
                    <path d="M6.98828 10.8447C7.31464 10.8447 7.57578 10.9523 7.81152 11.1885C8.04812 11.4256 8.15571 11.6876 8.15625 12.0137V17.083C8.15625 17.4094 8.04873 17.6705 7.8125 17.9062C7.57563 18.1426 7.31408 18.25 6.98828 18.25H1.91895C1.59147 18.25 1.33023 18.1422 1.09473 17.9062C0.887473 17.6985 0.77902 17.4723 0.754883 17.2012L0.75 17.082V12.0127C0.750012 11.6863 0.857514 11.4252 1.09375 11.1895C1.30126 10.9824 1.52792 10.8747 1.7998 10.8506L1.91895 10.8447H6.98828ZM17.082 10.8438C17.4084 10.8438 17.6695 10.9513 17.9053 11.1875C18.1124 11.3951 18.221 11.6216 18.2451 11.8936L18.25 12.0127V17.082C18.25 17.4084 18.1425 17.6695 17.9062 17.9053C17.6691 18.1419 17.4072 18.2495 17.0811 18.25H12.0127C11.6852 18.25 11.424 18.1422 11.1885 17.9062C10.9814 17.6987 10.8728 17.4722 10.8486 17.2002L10.8438 17.0811V12.0117C10.8438 11.6853 10.9513 11.4242 11.1875 11.1885C11.3951 10.9814 11.6216 10.8728 11.8936 10.8486L12.0127 10.8438H17.082ZM6.98828 0.75C7.31465 0.75 7.57577 0.857501 7.81152 1.09375C8.01861 1.3013 8.12722 1.52784 8.15137 1.7998L8.15625 1.91895V6.98828C8.15625 7.31465 8.04875 7.57577 7.8125 7.81152C7.57537 8.04812 7.31347 8.15576 6.9873 8.15625H1.91895C1.59147 8.15624 1.33023 8.0485 1.09473 7.8125C0.887637 7.60495 0.779032 7.37841 0.754883 7.10645L0.75 6.9873V1.91797C0.75 1.5916 0.857501 1.33048 1.09375 1.09473C1.3013 0.887637 1.52784 0.779032 1.7998 0.754883L1.91895 0.75H6.98828ZM17.082 0.75C17.4084 0.75 17.6695 0.857501 17.9053 1.09375C18.1124 1.3013 18.221 1.52784 18.2451 1.7998L18.25 1.91895V6.98828C18.25 7.31465 18.1425 7.57577 17.9062 7.81152C17.6691 8.04812 17.4072 8.15576 17.0811 8.15625H12.0127C11.6852 8.15624 11.424 8.0485 11.1885 7.8125C10.9814 7.60495 10.8728 7.37841 10.8486 7.10645L10.8438 6.9873V1.91797C10.8438 1.5916 10.9513 1.33048 11.1875 1.09473C11.3951 0.887637 11.6216 0.779032 11.8936 0.754883L12.0127 0.75H17.082Z" stroke="currentColor" stroke-width="1.5"/>
                </svg>
                All Records
            </button>

            @if ($isSadm || ($perms?->can_dts_receive_internal ?? $perms?->can_dts_use_internal ?? false))
                <button wire:click="setTab('internal')"
                    class="dts-nav-btn {{ $activeTab === 'internal' ? 'dts-nav-btn--active' : 'dts-nav-btn--inactive' }}">
                    <svg class="dts-nav-icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 26 26" fill="none">
                        <path d="M22 22H3" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
                        <path d="M17.25 22V6.8C17.25 5.0083 17.25 4.1134 16.6933 3.5567C16.1366 3 15.2417 3 13.45 3H11.55C9.75825 3 8.86335 3 8.30665 3.5567C7.74995 4.1134 7.74995 5.0083 7.74995 6.8V22M21.05 22V12.025C21.05 10.6902 21.05 10.0233 20.7298 9.54455C20.5911 9.337 20.413 9.15881 20.2054 9.02015C19.7266 8.7 19.0588 8.7 17.725 8.7M3.94995 22V12.025C3.94995 10.6902 3.94995 10.0233 4.2701 9.54455C4.40876 9.337 4.58695 9.15881 4.7945 9.02015C5.2733 8.7 5.94115 8.7 7.27495 8.7" stroke="currentColor" stroke-width="1.5"/>
                        <path d="M12.5001 22.0001V19.1501M10.6001 5.8501H14.4001M10.6001 8.7001H14.4001M10.6001 11.5501H14.4001M10.6001 14.4001H14.4001" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"/>
                    </svg>
                    Internal
                </button>
            @endif

            @if ($isSadm || ($perms?->can_dts_receive_external ?? $perms?->can_dts_use_external ?? false))
                <button wire:click="setTab('external')"
                    class="dts-nav-btn {{ $activeTab === 'external' ? 'dts-nav-btn--active' : 'dts-nav-btn--inactive' }}">
                    <svg class="dts-nav-icon" xmlns="http://www.w3.org/2000/svg" width="14" height="17" viewBox="0 0 17 21" fill="none">
                        <path d="M2.89286 19.75C2.32454 19.75 1.77949 19.5276 1.37763 19.1317C0.975765 18.7358 0.75 18.1988 0.75 17.6389V0.75H10.3929L15.75 6.02778V17.6389C15.75 18.1988 15.5242 18.7358 15.1224 19.1317C14.7205 19.5276 14.1755 19.75 13.6071 19.75H2.89286Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M9.32153 0.75V7.08333H15.7501" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"/>
                        <path d="M5.03589 11.3055H11.4645M5.03589 15.5278H11.4645" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    External
                </button>
            @endif

            @if ($isSadm || ($perms?->can_dts_receive_application ?? $perms?->can_dts_use_application ?? false))
                <button wire:click="setTab('applications')"
                    class="dts-nav-btn dts-nav-btn--pill {{ $activeTab === 'applications' ? 'dts-nav-btn--active' : 'dts-nav-btn--inactive' }}">
                    <svg class="dts-nav-icon" xmlns="http://www.w3.org/2000/svg" width="16" height="15" viewBox="0 0 21 19" fill="none">
                        <path d="M8.25 7.125C8.25 6.91504 8.32902 6.71367 8.46967 6.56521C8.61032 6.41674 8.80109 6.33333 9 6.33333H15C15.1989 6.33333 15.3897 6.41674 15.5303 6.56521C15.671 6.71367 15.75 6.91504 15.75 7.125C15.75 7.33496 15.671 7.53633 15.5303 7.68479C15.3897 7.83326 15.1989 7.91667 15 7.91667H9C8.80109 7.91667 8.61032 7.83326 8.46967 7.68479C8.32902 7.53633 8.25 7.33496 8.25 7.125ZM9 11.0833H15C15.1989 11.0833 15.3897 10.9999 15.5303 10.8515C15.671 10.703 15.75 10.5016 15.75 10.2917C15.75 10.0817 15.671 9.88034 15.5303 9.73187C15.3897 9.58341 15.1989 9.5 15 9.5H9C8.80109 9.5 8.61032 9.58341 8.46967 9.73187C8.32902 9.88034 8.25 10.0817 8.25 10.2917C8.25 10.5016 8.32902 10.703 8.46967 10.8515C8.61032 10.9999 8.80109 11.0833 9 11.0833ZM21 15.8333C21 16.6732 20.6839 17.4786 20.1213 18.0725C19.5587 18.6664 18.7957 19 18 19H7.5C6.70435 19 5.94129 18.6664 5.37868 18.0725C4.81607 17.4786 4.5 16.6732 4.5 15.8333V3.16667C4.5 2.74674 4.34197 2.34401 4.06066 2.04708C3.77936 1.75015 3.39783 1.58333 3 1.58333C2.60218 1.58333 2.22064 1.75015 1.93934 2.04708C1.65804 2.34401 1.5 2.74674 1.5 3.16667C1.5 3.73469 1.95281 4.11865 1.9575 4.1226C2.08163 4.22343 2.17273 4.36275 2.21804 4.52101C2.26334 4.67927 2.26057 4.84853 2.21011 5.00505C2.15965 5.16156 2.06404 5.29747 1.93668 5.39371C1.80933 5.48995 1.65663 5.54169 1.5 5.54167C1.33782 5.54189 1.18006 5.48592 1.05094 5.38234C0.942187 5.29823 0 4.51349 0 3.16667C0 2.32681 0.316071 1.52136 0.87868 0.927495C1.44129 0.33363 2.20435 0 3 0H15.75C16.5457 0 17.3087 0.33363 17.8713 0.927495C18.4339 1.52136 18.75 2.32681 18.75 3.16667V13.4583H19.5C19.6623 13.4583 19.8202 13.5139 19.95 13.6167C20.0625 13.7018 21 14.4865 21 15.8333ZM8.27438 14.0006C8.32562 13.841 8.42342 13.7025 8.55376 13.6051C8.6841 13.5077 8.84031 13.4563 9 13.4583H17.25V3.16667C17.25 2.74674 17.092 2.34401 16.8107 2.04708C16.5294 1.75015 16.1478 1.58333 15.75 1.58333H5.59594C5.86124 2.06396 6.00069 2.61041 6 3.16667V15.8333C6 16.2533 6.15804 16.656 6.43934 16.9529C6.72065 17.2499 7.10218 17.4167 7.5 17.4167C7.89783 17.4167 8.27936 17.2499 8.56066 16.9529C8.84197 16.656 9 16.2533 9 15.8333C9 15.2653 8.54719 14.8814 8.5425 14.8774C8.41469 14.7809 8.31963 14.6436 8.27136 14.4857C8.22308 14.3279 8.22414 14.1578 8.27438 14.0006ZM19.5 15.8333C19.4906 15.54 19.3834 15.2596 19.1972 15.0417H10.3847C10.46 15.298 10.4982 15.5649 10.4981 15.8333C10.4989 16.3893 10.3602 16.9357 10.0959 17.4167H18C18.3978 17.4167 18.7794 17.2499 19.0607 16.9529C19.342 16.656 19.5 16.2533 19.5 15.8333Z" fill="currentColor"/>
                    </svg>
                    Application
                </button>
            @endif

            @if ($isSadm || ($perms?->can_dts_receive_issuance ?? $perms?->can_dts_use_issuance ?? false))
                <button wire:click="setTab('issuances')"
                    class="dts-nav-btn dts-nav-btn--pill {{ $activeTab === 'issuances' ? 'dts-nav-btn--active' : 'dts-nav-btn--inactive' }}">
                    <svg class="dts-nav-icon" xmlns="http://www.w3.org/2000/svg" width="16" height="17" viewBox="0 0 21 22" fill="none">
                        <path d="M6.25 3.35718H3.41667C3.04094 3.35718 2.68061 3.50016 2.41493 3.75468C2.14926 4.00919 2 4.35438 2 4.71432V19.6429C2 20.0028 2.14926 20.348 2.41493 20.6025C2.68061 20.8571 3.04094 21 3.41667 21H17.5833C17.9591 21 18.3194 20.8571 18.5851 20.6025C18.8507 20.348 19 20.0028 19 19.6429V4.71432C19 4.35438 18.8507 4.00919 18.5851 3.75468C18.3194 3.50016 17.9591 3.35718 17.5833 3.35718H14.75" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M9.08325 8.78571H16.1666M9.08325 12.8571H16.1666M9.08325 16.9286H16.1666M4.83325 8.78571H6.24992M4.83325 12.8571H6.24992M4.83325 16.9286H6.24992M7.66659 2H13.3333C13.709 2 14.0693 2.14298 14.335 2.3975C14.6007 2.65201 14.7499 2.99721 14.7499 3.35714C14.7499 3.71708 14.6007 4.06227 14.335 4.31679C14.0693 4.5713 13.709 4.71429 13.3333 4.71429H7.66659C7.29086 4.71429 6.93053 4.5713 6.66485 4.31679C6.39917 4.06227 6.24992 3.71708 6.24992 3.35714C6.24992 2.99721 6.39917 2.65201 6.66485 2.3975C6.93053 2.14298 7.29086 2 7.66659 2Z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                    Issuances
                </button>
            @endif
        </div>

        <div class="dts-topbar-actions" style="display: flex; gap: 12px; align-items: center;">
            <button type="button" wire:click="toggleGroupByOffice" class="dts-nav-btn dts-responsive-icon-btn" style="border: 1.5px solid {{ $groupByOffice ? '#003699' : 'var(--border-gray)' }}; background: {{ $groupByOffice ? '#003699' : 'white' }}; color: {{ $groupByOffice ? '#ffffff' : 'inherit' }}; font-weight: 600; white-space: nowrap; height: 42px; box-sizing: border-box; display: inline-flex; align-items: center; padding: 0 16px; border-radius: 8px; font-size: 13px; cursor: pointer; outline: none; transition: all 0.2s ease; font-family: 'Inter', sans-serif;" title="{{ $groupByOffice ? 'Grouped by Office' : 'Group by Office' }}" aria-label="{{ $groupByOffice ? 'Grouped by Office' : 'Group by Office' }}">
                <i class="fa-solid fa-folder-tree dts-btn-icon" style="margin-right: 6px;"></i>
                <span class="dts-btn-label">{{ $groupByOffice ? 'Grouped by Office' : 'Group by Office' }}</span>
            </button>

            <button type="button" wire:click="toggleLayout" class="dts-nav-btn dts-responsive-icon-btn" style="border: 1.5px solid var(--border-gray); background: white; white-space: nowrap; height: 42px; box-sizing: border-box; display: inline-flex; align-items: center; padding: 0 16px; border-radius: 8px; font-size: 13px; cursor: pointer; outline: none; transition: all 0.2s ease; font-family: 'Inter', sans-serif;" title="{{ $layoutMode === 'table' ? 'Grid View' : 'Table View' }}" aria-label="{{ $layoutMode === 'table' ? 'Grid View' : 'Table View' }}">
                @if ($layoutMode === 'table')
                    <svg class="dts-btn-icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right: 6px;"><rect x="3" y="3" width="7" height="7"></rect><rect x="14" y="3" width="7" height="7"></rect><rect x="14" y="14" width="7" height="7"></rect><rect x="3" y="14" width="7" height="7"></rect></svg>
                    <span class="dts-btn-label">Grid View</span>
                @else
                    <svg class="dts-btn-icon" xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="margin-right: 6px;"><line x1="8" y1="6" x2="21" y2="6"></line><line x1="8" y1="12" x2="21" y2="12"></line><line x1="8" y1="18" x2="21" y2="18"></line><line x1="3" y1="6" x2="3.01" y2="6"></line><line x1="3" y1="12" x2="3.01" y2="12"></line><line x1="3" y1="18" x2="3.01" y2="18"></line></svg>
                    <span class="dts-btn-label">Table View</span>
                @endif
            </button>

            <div class="dts-search-wrap">
                <input
                    type="text"
                    wire:model.live="searchQuery"
                    placeholder="Search control number, subject..."
                    class="dts-search-input"
                    style="margin-left: 0; padding-left: 40px; height: 42px;"
                />
                <svg class="dts-search-icon" style="left: 12px;" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 25 25" fill="none">
                    <path d="M17.1088 17.1091L21.1345 21.1347M3.01904 11.0706C3.01904 13.2059 3.8673 15.2538 5.37722 16.7637C6.88713 18.2736 8.93501 19.1219 11.0703 19.1219C13.2057 19.1219 15.2536 18.2736 16.7635 16.7637C18.2734 15.2538 19.1217 13.2059 19.1217 11.0706C19.1217 8.93525 18.2734 6.88737 16.7635 5.37746C15.2536 3.86755 13.2057 3.01929 11.0703 3.01929C8.93501 3.01929 6.88713 3.86755 5.37722 5.37746C3.8673 6.88737 3.01904 8.93525 3.01904 11.0706Z" stroke="#9CA3AF" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </div>
        </div>
    </div>

    @php
        $isMyTxPage = ($activeTab === 'my-transactions' || request()->routeIs('dts.my-transactions') || $this->currentRouteName === 'dts.my-transactions');
        $isIncomingPage = ($activeTab === 'incoming' || request()->routeIs('dts.incoming') || request()->routeIs('dts') || in_array($this->currentRouteName, ['dts', 'dts.incoming']));
        $isReceivedPage = ($activeTab === 'received' || request()->routeIs('dts.received') || $this->currentRouteName === 'dts.received');
        $isForwardedPage = ($activeTab === 'forwarded' || request()->routeIs('dts.forwarded') || $this->currentRouteName === 'dts.forwarded');
    @endphp

    @if ($layoutMode === 'table')
        <div class="rms-table-responsive max-w-full mx-auto" style="background: white;">
            <table class="rms-table">
                <thead>
                    <tr>
                        <th style="padding: 12px 14px; text-transform: uppercase;">CONTROL NO.</th>
                        <th style="padding: 12px 14px; text-transform: uppercase;">QR CODE</th>
                        @if ($isMyTxPage)
                            <th style="padding: 12px 14px; text-transform: uppercase;">CREATED</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">ORIGINATOR</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">SUBJECT</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">TIMELINE</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">ELAPSED DAY</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">STATUS</th>
                            <th style="width: 100px; text-align: center; text-transform: uppercase;">ACTION</th>
                        @elseif ($isIncomingPage)
                            <th style="padding: 12px 14px; text-transform: uppercase;">CREATED</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">ORIGINATOR</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">SUBJECT</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">ACTION NEEDED</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">ELAPSED DAY</th>
                            <th style="width: 100px; text-align: center; text-transform: uppercase;">ACTION</th>
                        @elseif ($isReceivedPage)
                            <th style="padding: 12px 14px; text-transform: uppercase;">RECEIVED</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">ORIGINATOR</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">SUBJECT</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">NEXT OFFICE</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">ACTION NEEDED</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">ELAPSED DAY</th>
                            <th style="width: 120px; text-align: center; text-transform: uppercase;">ACTION</th>
                        @elseif ($isForwardedPage)
                            <th style="padding: 12px 14px; text-transform: uppercase;">RELEASED</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">ORIGINATOR</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">SUBJECT</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">NEXT OFFICE</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">ACTION NEEDED</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">ELAPSED DAY</th>
                            <th style="width: 100px; text-align: center; text-transform: uppercase;">ACTION</th>
                        @else
                            <th style="padding: 12px 14px; text-transform: uppercase;">CREATED</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">ORIGINATOR</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">SUBJECT</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">NEXT OFFICE</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">ACTION NEEDED</th>
                            <th style="padding: 12px 14px; text-transform: uppercase;">ELAPSED DAY</th>
                            <th style="width: 100px; text-align: center; text-transform: uppercase;">ACTION</th>
                        @endif
                    </tr>
                </thead>

                <tbody>
                    @if ($groupByOffice)
                        @php
                            $groupedTransactions = collect($this->transactions->items())->groupBy('current_office_name');
                        @endphp
                        @forelse ($groupedTransactions as $officeName => $items)
                            <tr class="office-divider-row">
                                <td colspan="{{ $isIncomingPage ? 8 : 9 }}" style="padding: 14px 12px; background: #f8fafc; font-weight: 700; color: #475569; letter-spacing: 0.05em; font-size: 12px; font-family: 'Inter', sans-serif;">
                                    <div style="display: flex; align-items: center; justify-content: center; gap: 14px;">
                                        <div style="flex: 1; height: 1px; background: #cbd5e1;"></div>
                                        <div style="text-transform: uppercase; display: flex; align-items: center; gap: 8px;">
                                            <i class="fa-solid fa-building" style="color: #003699;"></i>
                                            <span>{{ $officeName ?: 'Unassigned Office' }}</span>
                                        </div>
                                        <div style="flex: 1; height: 1px; background: #cbd5e1;"></div>
                                    </div>
                                </td>
                            </tr>
                            @php
                                $sortedItems = $items->sortBy(function($t) {
                                    if ($t->diff_in_minutes > 60) return 1;
                                    if ($t->diff_in_minutes >= 10) return 2;
                                    return 3;
                                });
                            @endphp
                            @foreach ($sortedItems as $t)
                                @php
                                    $hasBranches = !empty($t->child_branches) && $t->child_branches->isNotEmpty();
                                    $isExpanded = in_array($t->control_number, $expandedHubTransactions);
                                @endphp
                                <tr style="{{ $hasBranches && $isExpanded ? 'background: #f8fafc;' : '' }}">
                                    <td style="font-weight: 700; color: #1e40af; white-space: nowrap;">
                                        <div>{{ $t->control_number }}</div>
                                        @if($isMyTxPage && $hasBranches)
                                            <button type="button" wire:click="toggleExpandHub('{{ $t->control_number }}')" style="margin-top: 6px; display: inline-flex; align-items: center; gap: 5px; background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; padding: 2px 8px; border-radius: 9999px; font-size: 11px; font-weight: 700; cursor: pointer; transition: all 0.2s ease;">
                                                <i class="fa-solid fa-bolt" style="color: #2563eb;"></i> {{ count($t->child_branches) }} Hub Units
                                                <i class="fa-solid {{ $isExpanded ? 'fa-chevron-up' : 'fa-chevron-down' }}" style="font-size: 9px; margin-left: 2px;"></i>
                                            </button>
                                        @endif
                                    </td>
                                    <td style="white-space: nowrap;">
                                        @if(!empty($t->qr_code))
                                            <span style="font-family: monospace; font-size: 11px; background: #eff6ff; color: #1e40af; padding: 3px 8px; border-radius: 6px; border: 1px solid #bfdbfe; font-weight: 700;">
                                                <i class="fa-solid fa-qrcode" style="margin-right: 3px;"></i>{{ $t->qr_code }}
                                            </span>
                                        @else
                                            <span style="color: #94a3b8; font-size: 11px; font-style: italic;">N/A</span>
                                        @endif
                                    </td>

                                    @if ($isMyTxPage)
                                        <td style="padding: 12px 14px; color: #475569; font-size: 12px; white-space: nowrap;">{{ $t->created_at_fmt }}</td>
                                        <td style="padding: 12px 14px; color: #ef4444; font-weight: 500;">{{ $t->originated_office_name ?? $t->originated_from }}</td>
                                        <td style="max-width: 260px; white-space: normal; word-break: break-word;">
                                            <div style="font-weight: 600; color: #0f172a;">
                                                @if(mb_strlen($t->subject ?? '') > 100)
                                                    {{ mb_substr($t->subject, 0, 100) }}...
                                                    <button type="button" wire:click.stop="openTransaction('{{ $t->transaction_id }}')" class="dts-show-more-link" style="background: none; border: none; padding: 0; margin-left: 2px; color: #2563eb; font-size: inherit; font-weight: 600; cursor: pointer; text-decoration: underline; font-family: inherit; display: inline; vertical-align: baseline;">see more</button>
                                                @else
                                                    {{ $t->subject }}
                                                @endif
                                            </div>
                                            @if(!empty($t->requestor_name))
                                                <div style="font-size: 11px; color: #64748b;">Req: {{ $t->requestor_name }}</div>
                                            @endif
                                        </td>
                                        <td style="padding: 10px 12px; min-width: 250px; max-width: 360px;">
                                            @if(strtolower($t->status ?? '') === 'completed')
                                                <span style="font-weight: 600; color: #16a34a; font-size: 12px; display: inline-flex; align-items: center; gap: 5px;">
                                                    <i class="fa-solid fa-circle-check" style="color: #16a34a;"></i> Timeline completed
                                                </span>
                                            @else
                                                <div style="display: flex; align-items: center; justify-content: flex-start; gap: 0; position: relative; padding: 4px 10px 32px 10px; overflow-x: auto;">
                                                    @forelse ($t->timeline_path as $index => $step)
                                                        @php
                                                            $isReceived = !is_null($step->date_in) || $t->status === 'completed';
                                                            $isForwarded = !is_null($step->date_out) || $t->status === 'completed';
                                                            $isCompleted = ($isReceived && $isForwarded) || $isForwarded || ((int) ($step->sequence_ranking ?? 0) < (int) ($t->sequence ?? 1)) || strtolower($t->status ?? '') === 'completed';
                                                            $hasRevision = !empty($t->revision_requested_by_sequence) || strtolower($t->status ?? '') === 'revision';
                                                            $revReqSeq = $t->revision_requested_by_sequence ?? null;
                                                            $revType = $t->revision_resubmit_type ?? null;
                                                            $isRevisionStep = false;
                                                            if ($hasRevision) {
                                                                $seq = $step->sequence_ranking;
                                                                if ($seq == 1) {
                                                                    $isRevisionStep = true;
                                                                } elseif ($seq == $revReqSeq) {
                                                                    $isRevisionStep = true;
                                                                } elseif ($revType === 'start' && $seq > 1 && $seq < $revReqSeq) {
                                                                    $isRevisionStep = true;
                                                                }
                                                            }

                                                            $isCurrentOffice = $step->office_code === $t->current_office && $step->sequence_ranking == $t->sequence && strtolower($t->status ?? '') !== 'completed';
                                                            $isInTransitToThisOffice = $step->sequence_ranking == $t->sequence && is_null($step->date_in) && strtolower($t->status ?? '') !== 'completed';
                                                            $isHubStep = ($step->office_code === '[HUB]' || !empty($step->is_hub));
                                                            $isOnHubArea = $isHubStep && ($isCurrentOffice || $step->sequence_ranking == $t->sequence || $t->current_office === '[HUB]' || (!is_null($step->date_in) && is_null($step->date_out)));

                                                            $isCurrentRevisionOrigin = $isRevisionStep && ($step->sequence_ranking == $t->sequence) && strtolower($t->status ?? '') !== 'completed';
                                                            if ($isCurrentRevisionOrigin) {
                                                                $dotColor = '#dc2626';
                                                                $lineColor = ($revReqSeq && $step->sequence_ranking < $revReqSeq) ? '#fca5a5' : '#e2e8f0';
                                                                $textColor = '#dc2626';
                                                            } elseif ($isRevisionStep) {
                                                                $dotColor = '#ef4444';
                                                                $lineColor = ($revReqSeq && $step->sequence_ranking < $revReqSeq) ? '#fca5a5' : '#e2e8f0';
                                                                $textColor = '#dc2626';
                                                            } elseif ($isCompleted) {
                                                                $dotColor = '#10b981';
                                                                $lineColor = '#10b981';
                                                                $textColor = '#059669';
                                                            } elseif ($isCurrentOffice && $isReceived) {
                                                                $dotColor = '#2563eb';
                                                                $lineColor = '#cbd5e1';
                                                                $textColor = '#1d4ed8';
                                                            } elseif ($isCurrentOffice || $isInTransitToThisOffice) {
                                                                $dotColor = '#f59e0b';
                                                                $lineColor = '#cbd5e1';
                                                                $textColor = '#d97706';
                                                            } elseif ($isReceived) {
                                                                $dotColor = '#10b981';
                                                                $lineColor = $isForwarded ? '#10b981' : '#cbd5e1';
                                                                $textColor = '#059669';
                                                            } else {
                                                                $dotColor = '#cbd5e1';
                                                                $lineColor = '#e2e8f0';
                                                                $textColor = '#64748b';
                                                            }
                                                        @endphp

                                                        <div class="dts-timeline-node-wrapper" style="width: 26px; min-width: 26px; height: 26px; position: relative; display: inline-flex; align-items: center; justify-content: center; margin: 0;">
                                                            <div class="dts-timeline-node-dot" style="width: 26px; height: 26px; border-radius: 50%; background: {{ $dotColor }}; color: {{ ($dotColor === '#cbd5e1') ? '#475569' : '#ffffff' }}; font-size: 11px; font-weight: 700; display: flex; align-items: center; justify-content: center; z-index: 2; cursor: pointer; {{ $isCurrentRevisionOrigin ? 'box-shadow: 0 0 0 4px rgba(239, 68, 68, 0.35); border: 2px solid #ffffff;' : (($isCurrentOffice && $isReceived) ? 'box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.3); border: 2px solid #ffffff;' : (($isCurrentOffice || $isInTransitToThisOffice) ? 'box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.35); border: 2px solid #ffffff;' : '')) }}" title="Step {{ $index + 1 }}: {{ $step->office_name ?? $step->office_code }} ({{ ($isRevisionStep && !$isCurrentRevisionOrigin) ? 'Returned for Revision' : ($isCompleted ? 'Forwarded' : ($isReceived ? 'Received/Holder' : ($isCurrentOffice || $isInTransitToThisOffice ? 'In Transit / Incoming' : 'Pending'))) }})">
                                                                @if ($isRevisionStep && !$isCurrentRevisionOrigin)
                                                                    <i class="fa-solid fa-rotate-left" style="font-size: 10px;"></i>
                                                                @elseif ($isCompleted || $isReceived)
                                                                    <i class="fa-solid fa-check" style="font-size: 10px;"></i>
                                                                @else
                                                                    {{ $index + 1 }}
                                                                @endif
                                                            </div>

                                                            <span style="position: absolute; top: 30px; left: 50%; transform: translateX(-50%); font-size: 9.5px; font-weight: 700; color: {{ $textColor }}; font-family: 'Inter', sans-serif; max-width: 65px; width: max-content; text-align: center; line-height: 1.15; overflow-wrap: break-word; pointer-events: none;">
                                                                @if ($isHubStep)
                                                                    [HUB]@if($isOnHubArea && isset($step->hub_total) && $step->hub_total > 0)({{ $step->hub_forwarded_count ?? 0 }}/{{ $step->hub_total }})@endif
                                                                @else
                                                                    {{ $step->office_code }}
                                                                @endif
                                                            </span>

                                                            <div class="dts-node-tooltip" style="position: absolute; bottom: 34px; left: 50%; transform: translateX(-50%); width: 210px; background: #0f172a; color: #f8fafc; padding: 8px 10px; border-radius: 8px; box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.5); border: 1px solid #334155; opacity: 0; visibility: hidden; pointer-events: none; transition: opacity 0.15s ease; z-index: 9999; text-align: left; font-size: 11px; line-height: 1.4;">
                                                                <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #334155; padding-bottom: 4px; margin-bottom: 4px;">
                                                                    <span style="font-weight: 700; font-size: 11px; color: #38bdf8;">
                                                                        Step {{ $index + 1 }}: @if ($step->office_code === '[HUB]' || !empty($step->is_hub)) [HUB] @else {{ $step->office_code }} @endif
                                                                    </span>
                                                                    @if ($isRevisionStep)
                                                                        <span style="background: #7f1d1d; color: #fca5a5; font-size: 9.5px; font-weight: 700; padding: 1px 5px; border-radius: 10px;">↺ Revision</span>
                                                                    @elseif ($isCompleted)
                                                                        <span style="background: #166534; color: #4ade80; font-size: 9.5px; font-weight: 700; padding: 1px 5px; border-radius: 10px;">✓ Forwarded</span>
                                                                    @elseif ($isReceived && !$isForwarded)
                                                                        <span style="background: #1e3a8a; color: #60a5fa; font-size: 9.5px; font-weight: 700; padding: 1px 5px; border-radius: 10px;">📍 Held</span>
                                                                    @else
                                                                        <span style="background: #450a0a; color: #fca5a5; font-size: 9.5px; font-weight: 700; padding: 1px 5px; border-radius: 10px;">⏳ Pending</span>
                                                                    @endif
                                                                </div>
                                                                
                                                                <div style="font-size: 10.5px; font-weight: 600; color: #f1f5f9; margin-bottom: 4px;">
                                                                    {{ $step->office_name }}
                                                                </div>
                                                                @if ($step->office_code === '[HUB]' || !empty($step->is_hub))
                                                                    <div style="font-size: 10px; color: #93c5fd; margin-bottom: 4px; font-weight: 600;">
                                                                        Completed &amp; Forwarded: {{ $step->hub_forwarded_count ?? 0 }} / {{ $step->hub_total ?? 0 }} offices
                                                                    </div>
                                                                @endif

                                                                <div style="font-size: 10px; color: #94a3b8; display: flex; flex-direction: column; gap: 2px;">
                                                                    <div><strong style="color: #cbd5e1;">Date In:</strong> {{ $step->date_in ? \Carbon\Carbon::parse($step->date_in)->format('M d, Y h:i A') : 'N/A' }}</div>
                                                                    <div><strong style="color: #cbd5e1;">Date Out:</strong> {{ $step->date_out ? \Carbon\Carbon::parse($step->date_out)->format('M d, Y h:i A') : ($step->date_in ? 'Pending' : 'N/A') }}</div>
                                                                    @if (!empty($step->total_time_received) && $step->total_time_received !== '-')
                                                                        <div><strong style="color: #cbd5e1;">Receiving Time:</strong> <span style="color: #38bdf8; font-weight: 700;">{{ $step->total_time_received }}</span></div>
                                                                    @endif
                                                                    @if (!empty($step->total_time_completed) && $step->total_time_completed !== '-')
                                                                        <div><strong style="color: #cbd5e1;">Processing Time:</strong> <span style="color: #38bdf8; font-weight: 700;">{{ $step->total_time_completed }}</span></div>
                                                                    @endif
                                                                    <div><strong style="color: #cbd5e1;">Action:</strong> {{ ($t->status === 'completed' || !is_null($step->date_out)) ? ($step->action_needed ?: 'Finished') : ($step->action_needed ?: ($step->date_in ? 'Ongoing' : 'Pending')) }}</div>
                                                                </div>
                                                            </div>
                                                        </div>

                                                        @if (!$loop->last)
                                                            <div style="flex: 1; height: 4px; background: {{ $lineColor }}; min-width: 38px; margin: 0 -2px; border-radius: 2px; z-index: 1; transition: all 0.3s ease;"></div>
                                                        @endif
                                                    @empty
                                                        <span style="color: #94a3b8; font-size: 11px; font-style: italic;">No path data</span>
                                                    @endforelse
                                                </div>
                                            @endif
                                        </td>
                                        <td style="font-weight: 600; white-space: nowrap; text-align: center;">{{ strtolower($t->status ?? '') === 'completed' ? '' : ($t->total_elapsed_days . ' day(s)') }}</td>
                                        <td style="padding: 12px 14px;">
                                            <span class="rms-badge badge-{{ $t->status === 'completed' ? 'success' : ($t->status === 'cancelled' ? 'danger' : 'warning') }}">
                                                {{ ucfirst($t->status) }}
                                            </span>
                                        </td>
                                        <td style="text-align: center; white-space: nowrap;">
                                            <div style="display: inline-flex; align-items: center; justify-content: center; gap: 8px;">
                                                <button type="button" wire:click="openTransaction('{{ $t->transaction_id }}')" class="rms-select" style="border: none; background: transparent; cursor: pointer; color: #043899; font-weight: 600;">View</button>
                                                @if($isMyTxPage && $hasBranches)
                                                    <button type="button" wire:click="toggleExpandHub('{{ $t->control_number }}')" style="border: 1px solid {{ $isExpanded ? '#93c5fd' : '#bfdbfe' }}; background: {{ $isExpanded ? '#dbeafe' : '#eff6ff' }}; color: #1d4ed8; border-radius: 6px; width: 26px; height: 26px; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; transition: all 0.2s ease; padding: 0;" title="{{ $isExpanded ? 'Collapse Branches' : 'Expand ' . (count($t->child_branches) + 1) . ' Hub Branches' }}">
                                                        <i class="fa-solid {{ $isExpanded ? 'fa-chevron-up' : 'fa-chevron-down' }}" style="font-size: 11px;"></i>
                                                    </button>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>

                                    {{-- Expanded Hub Sub-Rows Container --}}
                                    @if($isMyTxPage && $hasBranches && $isExpanded)
                                        <tr class="hub-branches-container-row" style="background: #f8fafc;">
                                            <td colspan="{{ $isIncomingPage ? 8 : 9 }}" style="padding: 4px 16px 14px 28px; border-top: none; border-bottom: 2px solid #cbd5e1;">
                                                <div style="background: #ffffff; border: 1.5px solid #bfdbfe; border-radius: 8px; box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05); overflow: hidden;">
                                                    <div style="padding: 8px 14px; background: #eff6ff; border-bottom: 1px solid #bfdbfe; display: flex; align-items: center; justify-content: space-between;">
                                                        <div style="display: flex; align-items: center; gap: 8px;">
                                                            <span style="font-size: 11.5px; font-weight: 700; color: #1e40af; display: inline-flex; align-items: center; gap: 5px;">
                                                                <i class="fa-solid fa-layer-group" style="color: #2563eb;"></i> Hubbed Unit Transactions ({{ count($t->child_branches) }})
                                                            </span>
                                                            <span style="font-size: 11px; color: #64748b; font-weight: 500;">
                                                                &bull; Sorted by Cluster &amp; Office Name
                                                            </span>
                                                        </div>
                                                        <div style="font-size: 11px; color: #1e40af; font-weight: 600;">
                                                            Parent: <span style="font-family: monospace;">{{ $t->control_number }}</span>
                                                        </div>
                                                    </div>

                                                    <div style="{{ count($t->child_branches) >= 10 ? 'max-height: 460px; overflow-y: auto;' : '' }}">
                                                        <table style="width: 100%; border-collapse: collapse; font-size: 12px; text-align: left; background: #ffffff;">
                                                            <thead>
                                                                <tr style="background: #f1f5f9; border-bottom: 1px solid #cbd5e1; font-size: 10.5px; text-transform: uppercase; color: #475569; font-weight: 700; letter-spacing: 0.03em;">
                                                                    <th style="padding: 8px 10px; width: 145px; white-space: nowrap;">Control No.</th>
                                                                    <th style="padding: 8px 10px; width: 150px; white-space: nowrap;">QR Code</th>
                                                                    <th style="padding: 8px 10px; width: 200px; max-width: 220px;">Receiving Office</th>
                                                                    <th style="padding: 8px 10px; min-width: 150px; max-width: 240px;">Subject</th>
                                                                    <th style="padding: 8px 10px; width: 170px;">Timeline</th>
                                                                    <th style="padding: 8px 8px; text-align: center; width: 65px; white-space: nowrap;">Elapsed</th>
                                                                    <th style="padding: 8px 8px; text-align: center; width: 75px; white-space: nowrap;">Status</th>
                                                                    <th style="padding: 8px 10px; text-align: center; width: 65px; white-space: nowrap;">Action</th>
                                                                </tr>
                                                            </thead>
                                                            <tbody>
                                                                @foreach($t->child_branches as $cIdx => $child)
                                                                    <tr style="border-bottom: 1px solid #f1f5f9; {{ $loop->even ? 'background: #fbfcfe;' : 'background: #ffffff;' }}">
                                                                        <td style="padding: 8px 10px; font-weight: 700; color: #2563eb; width: 145px; white-space: nowrap;">
                                                                            {{ $child->control_number }}
                                                                        </td>
                                                                        <td style="padding: 8px 10px; width: 150px; white-space: nowrap;">
                                                                            <span style="font-family: monospace; font-size: 10.5px; background: #eff6ff; color: #1e40af; padding: 2px 6px; border-radius: 4px; border: 1px solid #bfdbfe; font-weight: 700;">
                                                                                <i class="fa-solid fa-qrcode" style="margin-right: 2px;"></i>{{ $child->qr_code }}
                                                                            </span>
                                                                        </td>
                                                                        <td style="padding: 8px 10px; width: 200px; max-width: 220px; font-weight: 600; color: #0f172a; white-space: normal; word-break: break-word; font-size: 11.5px; line-height: 1.3;">
                                                                            <div>{{ $child->current_office_name ?: $child->current_office }}</div>
                                                                            @if(!empty($child->current_office_name) && $child->current_office_name !== $child->current_office)
                                                                                <div style="font-size: 10px; color: #64748b; font-weight: 600; margin-top: 2px;">({{ $child->current_office }})</div>
                                                                            @endif
                                                                        </td>
                                                                        <td style="padding: 8px 10px; min-width: 150px; max-width: 240px; white-space: normal; word-break: break-word; color: #334155; font-size: 11.5px; line-height: 1.3;">
                                                                            {{ $child->subject }}
                                                                        </td>
                                                                        <td style="padding: 6px 10px; width: 170px;">
                                                                            @if(strtolower($child->status ?? '') === 'completed' || strtolower($t->status ?? '') === 'completed')
                                                                                <span style="font-weight: 600; color: #16a34a; font-size: 11px; display: inline-flex; align-items: center; gap: 4px;">
                                                                                    <i class="fa-solid fa-circle-check" style="color: #16a34a;"></i> Timeline completed
                                                                                </span>
                                                                            @else
                                                                                <div style="display: flex; align-items: center; justify-content: flex-start; gap: 0; position: relative; padding: 2px 6px 18px 6px;">
                                                                                    @forelse ($child->timeline_path as $cStepIdx => $cStep)
                                                                                        @php
                                                                                            $cIsReceived = !is_null($cStep->date_in) || $child->status === 'completed';
                                                                                            $cIsForwarded = !is_null($cStep->date_out) || $child->status === 'completed';
                                                                                            $cIsCompleted = ($cIsReceived && $cIsForwarded) || strtolower($child->status ?? '') === 'completed';
                                                                                            $cIsCurrent = $cStep->office_code === $child->current_office && is_null($cStep->date_out) && $child->status !== 'completed';
                                                                                            if ($cIsCompleted) {
                                                                                                $cDotColor = '#10b981';
                                                                                                $cLineColor = '#10b981';
                                                                                                $cTextColor = '#059669';
                                                                                            } elseif ($cIsCurrent && $cIsReceived) {
                                                                                                $cDotColor = '#2563eb';
                                                                                                $cLineColor = '#cbd5e1';
                                                                                                $cTextColor = '#1d4ed8';
                                                                                            } elseif ($cIsCurrent) {
                                                                                                $cDotColor = '#f59e0b';
                                                                                                $cLineColor = '#cbd5e1';
                                                                                                $cTextColor = '#d97706';
                                                                                            } elseif ($cIsReceived) {
                                                                                                $cDotColor = '#10b981';
                                                                                                $cLineColor = $cIsForwarded ? '#10b981' : '#cbd5e1';
                                                                                                $cTextColor = '#059669';
                                                                                            } else {
                                                                                                $cDotColor = '#cbd5e1';
                                                                                                $cLineColor = '#e2e8f0';
                                                                                                $cTextColor = '#64748b';
                                                                                            }
                                                                                        @endphp
                                                                                        <div class="dts-timeline-node-wrapper" style="width: 20px; min-width: 20px; height: 20px; position: relative; display: inline-flex; align-items: center; justify-content: center; margin: 0;">
                                                                                            <div class="dts-timeline-node-dot" style="width: 20px; height: 20px; border-radius: 50%; background: {{ $cDotColor }}; color: {{ ($cDotColor === '#cbd5e1') ? '#475569' : '#ffffff' }}; font-size: 9.5px; font-weight: 700; display: flex; align-items: center; justify-content: center; z-index: 2; {{ $cIsCurrent ? 'box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.3); border: 2px solid #ffffff;' : '' }}" title="{{ $cStep->office_name ?: $cStep->office_code }}">
                                                                                                @if ($cIsCompleted || $cIsReceived)
                                                                                                    <i class="fa-solid fa-check" style="font-size: 8px;"></i>
                                                                                                @else
                                                                                                    {{ $cStepIdx + 1 }}
                                                                                                @endif
                                                                                            </div>
                                                                                            <span style="position: absolute; top: 23px; left: 50%; transform: translateX(-50%); font-size: 8.5px; font-weight: 700; color: {{ $cTextColor }}; font-family: 'Inter', sans-serif; white-space: nowrap; pointer-events: none;">
                                                                                                {{ $cStep->office_code }}
                                                                                            </span>
                                                                                        </div>
                                                                                        @if (!$loop->last)
                                                                                            <div style="flex: 1; height: 2.5px; background: {{ $cLineColor }}; min-width: 12px; margin: 0 -2px; border-radius: 2px; z-index: 1;"></div>
                                                                                        @endif
                                                                                    @empty
                                                                                        <span style="color: #94a3b8; font-size: 11px; font-style: italic;">No path data</span>
                                                                                    @endforelse
                                                                                </div>
                                                                            @endif
                                                                        </td>
                                                                        <td style="padding: 8px 12px; font-weight: 600; white-space: nowrap; text-align: center; font-size: 11.5px; color: #475569;">
                                                                            {{ (strtolower($child->status ?? '') === 'completed' || strtolower($t->status ?? '') === 'completed') ? '' : ($t->total_elapsed_days . ' day(s)') }}
                                                                        </td>
                                                                        <td style="padding: 8px 12px; text-align: center; white-space: nowrap;">
                                                                            <span class="rms-badge badge-{{ $child->status === 'completed' ? 'success' : 'warning' }}" style="font-size: 10.5px; padding: 2px 7px;">
                                                                                {{ ucfirst($child->status) }}
                                                                            </span>
                                                                        </td>
                                                                        <td style="padding: 8px 12px; text-align: center; white-space: nowrap;">
                                                                            <button type="button" wire:click="openTransaction('{{ $child->transaction_id }}')" class="rms-select" style="border: none; background: transparent; cursor: pointer; color: #043899; font-weight: 600; font-size: 11.5px;">View</button>
                                                                        </td>
                                                                    </tr>
                                                                @endforeach
                                                            </tbody>
                                                        </table>
                                                    </div>
                                                </div>
                                            </td>
                                        </tr>
                                    @endif

                                    @elseif ($isIncomingPage)
                                        <td style="padding: 12px 14px; color: #475569; font-size: 12px; white-space: nowrap;">{{ $t->created_at_fmt }}</td>
                                        <td style="padding: 12px 14px; color: #ef4444; font-weight: 500;">{{ $t->originated_office_name ?? $t->originated_from }}</td>
                                        <td style="max-width: 260px; white-space: normal; word-break: break-word;">
                                            <div style="font-weight: 600; color: #0f172a;">
                                                @if(mb_strlen($t->subject ?? '') > 100)
                                                    {{ mb_substr($t->subject, 0, 100) }}...
                                                    <button type="button" wire:click.stop="openTransaction('{{ $t->transaction_id }}')" class="dts-show-more-link" style="background: none; border: none; padding: 0; margin-left: 2px; color: #2563eb; font-size: inherit; font-weight: 600; cursor: pointer; text-decoration: underline; font-family: inherit; display: inline; vertical-align: baseline;">see more</button>
                                                @else
                                                    {{ $t->subject }}
                                                @endif
                                            </div>
                                            @if(!empty($t->requestor_name))
                                                <div style="font-size: 11px; color: #64748b;">Req: {{ $t->requestor_name }}</div>
                                            @endif
                                        </td>
                                        <td style="padding: 12px 14px; color: #16a34a; font-weight: 600;">{{ $t->action_needed ?? 'For action' }}</td>
                                        <td style="font-weight: 600; white-space: nowrap; text-align: center;">{{ strtolower($t->status ?? '') === 'completed' ? '' : ($t->incoming_elapsed_days . ' day(s)') }}</td>
                                        <td style="text-align: center; white-space: nowrap;">
                                            <button type="button" onclick="if(window.openScannerModal) window.openScannerModal();" class="rms-select" style="text-decoration: none; display: inline-flex; align-items: center; gap: 4px; border: none; background: transparent; cursor: pointer; color: #0284c7; font-weight: 600;">
                                                <i class="fa-solid fa-qrcode"></i> Scan
                                            </button>
                                        </td>

                                    @elseif ($isReceivedPage)
                                        <td style="padding: 12px 14px; color: #475569; font-size: 12px; white-space: nowrap;">{{ $t->received_at_fmt }}</td>
                                        <td style="padding: 12px 14px; color: #ef4444; font-weight: 500;">{{ $t->originated_office_name ?? $t->originated_from }}</td>
                                        <td style="max-width: 260px; white-space: normal; word-break: break-word;">
                                            <div style="font-weight: 600; color: #0f172a;">
                                                @if(mb_strlen($t->subject ?? '') > 100)
                                                    {{ mb_substr($t->subject, 0, 100) }}...
                                                    <button type="button" wire:click.stop="openTransaction('{{ $t->transaction_id }}')" class="dts-show-more-link" style="background: none; border: none; padding: 0; margin-left: 2px; color: #2563eb; font-size: inherit; font-weight: 600; cursor: pointer; text-decoration: underline; font-family: inherit; display: inline; vertical-align: baseline;">see more</button>
                                                @else
                                                    {{ $t->subject }}
                                                @endif
                                            </div>
                                            @if(!empty($t->requestor_name))
                                                <div style="font-size: 11px; color: #64748b;">Req: {{ $t->requestor_name }}</div>
                                            @endif
                                        </td>
                                        <td style="padding: 12px 14px; color: #3b82f6; font-weight: 600;">{{ $t->next_office_name }}</td>
                                        <td style="padding: 12px 14px; color: #16a34a; font-weight: 600;">{{ $t->action_needed ?? 'For action' }}</td>
                                        <td style="font-weight: 600; white-space: nowrap; text-align: center;">{{ strtolower($t->status ?? '') === 'completed' ? '' : ($t->received_elapsed_days . ' day(s)') }}</td>
                                        <td style="text-align: center; white-space: nowrap;">
                                            <div style="display: flex; align-items: center; justify-content: center; gap: 8px;">
                                                <button type="button" wire:click="openTransaction('{{ $t->transaction_id }}')" class="rms-select" style="border: none; background: transparent; cursor: pointer; color: #043899; font-weight: 500;">View</button>
                                                <button type="button" onclick="if(window.openScannerModal) window.openScannerModal();" class="rms-select" style="text-decoration: none; display: inline-flex; align-items: center; gap: 4px; border: none; background: transparent; cursor: pointer; color: #0284c7; font-weight: 600;">
                                                    <i class="fa-solid fa-qrcode"></i> Scan
                                                </button>
                                            </div>
                                        </td>

                                    @elseif ($isForwardedPage)
                                        <td style="padding: 12px 14px; color: #475569; font-size: 12px; white-space: nowrap;">{{ $t->released_at_fmt }}</td>
                                        <td style="padding: 12px 14px; color: #ef4444; font-weight: 500;">{{ $t->originated_office_name ?? $t->originated_from }}</td>
                                        <td style="max-width: 260px; white-space: normal; word-break: break-word;">
                                            <div style="font-weight: 600; color: #0f172a;">
                                                @if(mb_strlen($t->subject ?? '') > 100)
                                                    {{ mb_substr($t->subject, 0, 100) }}...
                                                    <button type="button" wire:click.stop="openTransaction('{{ $t->transaction_id }}')" class="dts-show-more-link" style="background: none; border: none; padding: 0; margin-left: 2px; color: #2563eb; font-size: inherit; font-weight: 600; cursor: pointer; text-decoration: underline; font-family: inherit; display: inline; vertical-align: baseline;">see more</button>
                                                @else
                                                    {{ $t->subject }}
                                                @endif
                                            </div>
                                            @if(!empty($t->requestor_name))
                                                <div style="font-size: 11px; color: #64748b;">Req: {{ $t->requestor_name }}</div>
                                            @endif
                                        </td>
                                        <td style="padding: 12px 14px; color: #3b82f6; font-weight: 600;">{{ $t->next_office_name }}</td>
                                        <td style="padding: 12px 14px; color: #16a34a; font-weight: 600;">{{ $t->action_needed ?? 'For action' }}</td>
                                        <td style="font-weight: 600; white-space: nowrap; text-align: center;">{{ strtolower($t->status ?? '') === 'completed' ? '' : ($t->released_elapsed_days . ' day(s)') }}</td>
                                        <td style="text-align: center; white-space: nowrap;">
                                            <button type="button" wire:click="openTransaction('{{ $t->transaction_id }}')" class="rms-select" style="border: none; background: transparent; cursor: pointer; color: #043899; font-weight: 600;">View</button>
                                        </td>

                                    @else
                                        <td style="padding: 12px 14px; color: #475569; font-size: 12px; white-space: nowrap;">{{ $t->created_at_fmt }}</td>
                                        <td style="padding: 12px 14px; color: #ef4444; font-weight: 500;">{{ $t->originated_office_name ?? $t->originated_from }}</td>
                                        <td style="max-width: 260px; white-space: normal; word-break: break-word;">
                                            <div style="font-weight: 600; color: #0f172a;">
                                                @if(mb_strlen($t->subject ?? '') > 100)
                                                    {{ mb_substr($t->subject, 0, 100) }}...
                                                    <button type="button" wire:click.stop="openTransaction('{{ $t->transaction_id }}')" class="dts-show-more-link" style="background: none; border: none; padding: 0; margin-left: 2px; color: #2563eb; font-size: inherit; font-weight: 600; cursor: pointer; text-decoration: underline; font-family: inherit; display: inline; vertical-align: baseline;">see more</button>
                                                @else
                                                    {{ $t->subject }}
                                                @endif
                                            </div>
                                            @if(!empty($t->requestor_name))
                                                <div style="font-size: 11px; color: #64748b;">Req: {{ $t->requestor_name }}</div>
                                            @endif
                                        </td>
                                        <td style="padding: 12px 14px; color: #3b82f6; font-weight: 600;">{{ $t->next_office_name }}</td>
                                        <td style="padding: 12px 14px; color: #16a34a; font-weight: 600;">{{ $t->action_needed ?? 'For action' }}</td>
                                        <td style="font-weight: 600; white-space: nowrap; text-align: center;">{{ strtolower($t->status ?? '') === 'completed' ? '' : ($t->total_elapsed_days . ' day(s)') }}</td>
                                        <td style="text-align: center; white-space: nowrap;">
                                            <button type="button" wire:click="openTransaction('{{ $t->transaction_id }}')" class="rms-select" style="border: none; background: transparent; cursor: pointer; color: #043899; font-weight: 600;">View</button>
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                        @empty
                            <tr>
                                <td class="rms-no-data" colspan="{{ $isIncomingPage ? 8 : 9 }}">No records found.</td>
                            </tr>
                        @endforelse
                    @else
                        @forelse ($this->transactions as $t)
                            @php
                                $hasBranches = !empty($t->child_branches) && $t->child_branches->isNotEmpty();
                                $isExpanded = in_array($t->control_number, $expandedHubTransactions);
                            @endphp
                            <tr style="{{ $hasBranches && $isExpanded ? 'background: #f8fafc;' : '' }}">
                                <td style="font-weight: 700; color: #1e40af; white-space: nowrap;">
                                    <div>{{ $t->control_number }}</div>
                                    @if($isMyTxPage && $hasBranches)
                                        <button type="button" wire:click="toggleExpandHub('{{ $t->control_number }}')" style="margin-top: 6px; display: inline-flex; align-items: center; gap: 5px; background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; padding: 2px 8px; border-radius: 9999px; font-size: 11px; font-weight: 700; cursor: pointer; transition: all 0.2s ease;">
                                            <i class="fa-solid fa-bolt" style="color: #2563eb;"></i> {{ count($t->child_branches) }} Hub Units
                                            <i class="fa-solid {{ $isExpanded ? 'fa-chevron-up' : 'fa-chevron-down' }}" style="font-size: 9px; margin-left: 2px;"></i>
                                        </button>
                                    @endif
                                </td>
                                <td style="white-space: nowrap;">
                                    @if(!empty($t->qr_code))
                                        <span style="font-family: monospace; font-size: 11px; background: #eff6ff; color: #1e40af; padding: 3px 8px; border-radius: 6px; border: 1px solid #bfdbfe; font-weight: 700;">
                                            <i class="fa-solid fa-qrcode" style="margin-right: 3px;"></i>{{ $t->qr_code }}
                                        </span>
                                    @else
                                        <span style="color: #94a3b8; font-size: 11px; font-style: italic;">N/A</span>
                                    @endif
                                </td>

                                @if ($isMyTxPage)
                                    <td style="padding: 12px 14px; color: #475569; font-size: 12px; white-space: nowrap;">{{ $t->created_at_fmt }}</td>
                                    <td style="padding: 12px 14px; color: #ef4444; font-weight: 500;">{{ $t->originated_office_name ?? $t->originated_from }}</td>
                                    <td style="max-width: 260px; white-space: normal; word-break: break-word;">
                                        <div style="font-weight: 600; color: #0f172a;">
                                            @if(mb_strlen($t->subject ?? '') > 100)
                                                {{ mb_substr($t->subject, 0, 100) }}...
                                                <button type="button" wire:click.stop="openTransaction('{{ $t->transaction_id }}')" class="dts-show-more-link" style="background: none; border: none; padding: 0; margin-left: 2px; color: #2563eb; font-size: inherit; font-weight: 600; cursor: pointer; text-decoration: underline; font-family: inherit; display: inline; vertical-align: baseline;">see more</button>
                                            @else
                                                {{ $t->subject }}
                                            @endif
                                        </div>
                                        @if(!empty($t->requestor_name))
                                            <div style="font-size: 11px; color: #64748b;">Req: {{ $t->requestor_name }}</div>
                                        @endif
                                    </td>
                                    <td style="padding: 10px 12px; min-width: 250px; max-width: 360px;">
                                        @if(strtolower($t->status ?? '') === 'completed')
                                            <span style="font-weight: 600; color: #16a34a; font-size: 12px; display: inline-flex; align-items: center; gap: 5px;">
                                                <i class="fa-solid fa-circle-check" style="color: #16a34a;"></i> Timeline completed
                                            </span>
                                        @else
                                            <div style="display: flex; align-items: center; justify-content: flex-start; gap: 0; position: relative; padding: 4px 10px 32px 10px; overflow-x: auto;">
                                            @forelse ($t->timeline_path as $index => $step)
                                                @php
                                                    $isReceived = !is_null($step->date_in) || $t->status === 'completed';
                                                    $isForwarded = !is_null($step->date_out) || $t->status === 'completed';
                                                    $isCompleted = ($isReceived && $isForwarded) || $isForwarded || ((int) ($step->sequence_ranking ?? 0) < (int) ($t->sequence ?? 1)) || strtolower($t->status ?? '') === 'completed';
                                                    $hasRevision = !empty($t->revision_requested_by_sequence) || strtolower($t->status ?? '') === 'revision';
                                                    $revReqSeq = $t->revision_requested_by_sequence ?? null;
                                                    $revType = $t->revision_resubmit_type ?? null;
                                                    $isRevisionStep = false;
                                                    if ($hasRevision) {
                                                        $seq = $step->sequence_ranking;
                                                        if ($seq == 1) {
                                                            $isRevisionStep = true;
                                                        } elseif ($seq == $revReqSeq) {
                                                            $isRevisionStep = true;
                                                        } elseif ($revType === 'start' && $seq > 1 && $seq < $revReqSeq) {
                                                            $isRevisionStep = true;
                                                        }
                                                    }

                                                    $isCurrentOffice = $step->office_code === $t->current_office && $step->sequence_ranking == $t->sequence && strtolower($t->status ?? '') !== 'completed';
                                                    $isInTransitToThisOffice = $step->sequence_ranking == $t->sequence && is_null($step->date_in) && strtolower($t->status ?? '') !== 'completed';
                                                    $isHubStep = ($step->office_code === '[HUB]' || !empty($step->is_hub));
                                                    $isOnHubArea = $isHubStep && ($isCurrentOffice || $step->sequence_ranking == $t->sequence || $t->current_office === '[HUB]' || (!is_null($step->date_in) && is_null($step->date_out)));

                                                    $isCurrentRevisionOrigin = $isRevisionStep && ($step->sequence_ranking == $t->sequence) && strtolower($t->status ?? '') !== 'completed';
                                                    if ($isCurrentRevisionOrigin) {
                                                        $dotColor = '#dc2626';
                                                        $lineColor = ($revReqSeq && $step->sequence_ranking < $revReqSeq) ? '#fca5a5' : '#e2e8f0';
                                                        $textColor = '#dc2626';
                                                    } elseif ($isRevisionStep) {
                                                        $dotColor = '#ef4444';
                                                        $lineColor = ($revReqSeq && $step->sequence_ranking < $revReqSeq) ? '#fca5a5' : '#e2e8f0';
                                                        $textColor = '#dc2626';
                                                    } elseif ($isCompleted) {
                                                        $dotColor = '#10b981';
                                                        $lineColor = '#10b981';
                                                        $textColor = '#059669';
                                                    } elseif ($isCurrentOffice && $isReceived) {
                                                        $dotColor = '#2563eb';
                                                        $lineColor = '#cbd5e1';
                                                        $textColor = '#1d4ed8';
                                                    } elseif ($isCurrentOffice || $isInTransitToThisOffice) {
                                                        $dotColor = '#f59e0b';
                                                        $lineColor = '#cbd5e1';
                                                        $textColor = '#d97706';
                                                    } elseif ($isReceived) {
                                                        $dotColor = '#10b981';
                                                        $lineColor = $isForwarded ? '#10b981' : '#cbd5e1';
                                                        $textColor = '#059669';
                                                    } else {
                                                        $dotColor = '#cbd5e1';
                                                        $lineColor = '#e2e8f0';
                                                        $textColor = '#64748b';
                                                    }
                                                @endphp

                                                <div class="dts-timeline-node-wrapper" style="width: 26px; min-width: 26px; height: 26px; position: relative; display: inline-flex; align-items: center; justify-content: center; margin: 0;">
                                                    <div class="dts-timeline-node-dot" style="width: 26px; height: 26px; border-radius: 50%; background: {{ $dotColor }}; color: {{ ($dotColor === '#cbd5e1') ? '#475569' : '#ffffff' }}; font-size: 11px; font-weight: 700; display: flex; align-items: center; justify-content: center; z-index: 2; cursor: pointer; {{ $isCurrentRevisionOrigin ? 'box-shadow: 0 0 0 4px rgba(239, 68, 68, 0.35); border: 2px solid #ffffff;' : (($isCurrentOffice && $isReceived) ? 'box-shadow: 0 0 0 4px rgba(37, 99, 235, 0.3); border: 2px solid #ffffff;' : (($isCurrentOffice || $isInTransitToThisOffice) ? 'box-shadow: 0 0 0 4px rgba(245, 158, 11, 0.35); border: 2px solid #ffffff;' : '')) }}" title="Step {{ $index + 1 }}: {{ $step->office_name ?? $step->office_code }} ({{ ($isRevisionStep && !$isCurrentRevisionOrigin) ? 'Returned for Revision' : ($isCompleted ? 'Forwarded' : ($isReceived ? 'Received/Holder' : ($isCurrentOffice || $isInTransitToThisOffice ? 'In Transit / Incoming' : 'Pending'))) }})">
                                                        @if ($isRevisionStep && !$isCurrentRevisionOrigin)
                                                            <i class="fa-solid fa-rotate-left" style="font-size: 10px;"></i>
                                                        @elseif ($isCompleted || $isReceived)
                                                            <i class="fa-solid fa-check" style="font-size: 10px;"></i>
                                                        @else
                                                            {{ $index + 1 }}
                                                        @endif
                                                    </div>

                                                    <span style="position: absolute; top: 30px; left: 50%; transform: translateX(-50%); font-size: 9.5px; font-weight: 700; color: {{ $textColor }}; font-family: 'Inter', sans-serif; max-width: 65px; width: max-content; text-align: center; line-height: 1.15; overflow-wrap: break-word; pointer-events: none;">
                                                        @if ($isHubStep)
                                                            [HUB]@if($isOnHubArea && isset($step->hub_total) && $step->hub_total > 0)({{ $step->hub_forwarded_count ?? 0 }}/{{ $step->hub_total }})@endif
                                                        @else
                                                            {{ $step->office_code }}
                                                        @endif
                                                    </span>

                                                    <div class="dts-node-tooltip" style="position: absolute; bottom: 34px; left: 50%; transform: translateX(-50%); width: 210px; background: #0f172a; color: #f8fafc; padding: 8px 10px; border-radius: 8px; box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.5); border: 1px solid #334155; opacity: 0; visibility: hidden; pointer-events: none; transition: opacity 0.15s ease; z-index: 9999; text-align: left; font-size: 11px; line-height: 1.4;">
                                                        <div style="display: flex; justify-content: space-between; align-items: center; border-bottom: 1px solid #334155; padding-bottom: 4px; margin-bottom: 4px;">
                                                            <span style="font-weight: 700; font-size: 11px; color: #38bdf8;">
                                                                Step {{ $index + 1 }}: @if ($step->office_code === '[HUB]' || !empty($step->is_hub)) [HUB] @else {{ $step->office_code }} @endif
                                                            </span>
                                                            @if ($isRevisionStep)
                                                                <span style="background: #7f1d1d; color: #fca5a5; font-size: 9.5px; font-weight: 700; padding: 1px 5px; border-radius: 10px;">↺ Revision</span>
                                                            @elseif ($isCompleted)
                                                                <span style="background: #166534; color: #4ade80; font-size: 9.5px; font-weight: 700; padding: 1px 5px; border-radius: 10px;">✓ Forwarded</span>
                                                                @elseif ($isReceived && !$isForwarded)
                                                                <span style="background: #1e3a8a; color: #60a5fa; font-size: 9.5px; font-weight: 700; padding: 1px 5px; border-radius: 10px;">📍 Held</span>
                                                            @else
                                                                <span style="background: #450a0a; color: #fca5a5; font-size: 9.5px; font-weight: 700; padding: 1px 5px; border-radius: 10px;">⏳ Pending</span>
                                                            @endif
                                                        </div>
                                                        
                                                        <div style="font-size: 10.5px; font-weight: 600; color: #f1f5f9; margin-bottom: 4px;">
                                                            {{ $step->office_name }}
                                                        </div>
                                                        @if ($step->office_code === '[HUB]' || !empty($step->is_hub))
                                                            <div style="font-size: 10px; color: #93c5fd; margin-bottom: 4px; font-weight: 600;">
                                                                Completed &amp; Forwarded: {{ $step->hub_forwarded_count ?? 0 }} / {{ $step->hub_total ?? 0 }} offices
                                                            </div>
                                                        @endif

                                                        <div style="font-size: 10px; color: #94a3b8; display: flex; flex-direction: column; gap: 2px;">
                                                            <div><strong style="color: #cbd5e1;">Date In:</strong> {{ $step->date_in ? \Carbon\Carbon::parse($step->date_in)->format('M d, Y h:i A') : 'N/A' }}</div>
                                                            <div><strong style="color: #cbd5e1;">Date Out:</strong> {{ $step->date_out ? \Carbon\Carbon::parse($step->date_out)->format('M d, Y h:i A') : ($step->date_in ? 'Pending' : 'N/A') }}</div>
                                                            @if (!empty($step->total_time_received) && $step->total_time_received !== '-')
                                                                <div><strong style="color: #cbd5e1;">Receiving Time:</strong> <span style="color: #38bdf8; font-weight: 700;">{{ $step->total_time_received }}</span></div>
                                                            @endif
                                                            @if (!empty($step->total_time_completed) && $step->total_time_completed !== '-')
                                                                <div><strong style="color: #cbd5e1;">Processing Time:</strong> <span style="color: #38bdf8; font-weight: 700;">{{ $step->total_time_completed }}</span></div>
                                                            @endif
                                                            <div><strong style="color: #cbd5e1;">Action:</strong> {{ ($t->status === 'completed' || !is_null($step->date_out)) ? ($step->action_needed ?: 'Finished') : ($step->action_needed ?: ($step->date_in ? 'Ongoing' : 'Pending')) }}</div>
                                                        </div>
                                                    </div>
                                                </div>

                                                @if (!$loop->last)
                                                    <div style="flex: 1; height: 4px; background: {{ $lineColor }}; min-width: 38px; margin: 0 -2px; border-radius: 2px; z-index: 1; transition: all 0.3s ease;"></div>
                                                @endif
                                            @empty
                                                <span style="color: #94a3b8; font-size: 11px; font-style: italic;">No path data</span>
                                            @endforelse
                                            </div>
                                        @endif
                                    </td>
                                    <td style="font-weight: 600; white-space: nowrap; text-align: center;">{{ strtolower($t->status ?? '') === 'completed' ? '' : ($t->total_elapsed_days . ' day(s)') }}</td>
                                    <td style="padding: 12px 14px;">
                                        <span class="rms-badge badge-{{ $t->status === 'completed' ? 'success' : ($t->status === 'cancelled' ? 'danger' : 'warning') }}">
                                            {{ ucfirst($t->status) }}
                                        </span>
                                    </td>
                                    <td style="text-align: center; white-space: nowrap;">
                                        <div style="display: inline-flex; align-items: center; justify-content: center; gap: 8px;">
                                            <button type="button" wire:click="openTransaction('{{ $t->transaction_id }}')" class="rms-select" style="border: none; background: transparent; cursor: pointer; color: #043899; font-weight: 600;">View</button>
                                            @if($isMyTxPage && $hasBranches)
                                                <button type="button" wire:click="toggleExpandHub('{{ $t->control_number }}')" style="border: 1px solid {{ $isExpanded ? '#93c5fd' : '#bfdbfe' }}; background: {{ $isExpanded ? '#dbeafe' : '#eff6ff' }}; color: #1d4ed8; border-radius: 6px; width: 26px; height: 26px; display: inline-flex; align-items: center; justify-content: center; cursor: pointer; transition: all 0.2s ease; padding: 0;" title="{{ $isExpanded ? 'Collapse Branches' : 'Expand ' . count($t->child_branches) . ' Hub Branches' }}">
                                                    <i class="fa-solid {{ $isExpanded ? 'fa-chevron-up' : 'fa-chevron-down' }}" style="font-size: 11px;"></i>
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                </tr>

                                {{-- Expanded Hub Sub-Rows Container --}}
                                @if($isMyTxPage && $hasBranches && $isExpanded)
                                    <tr class="hub-branches-container-row" style="background: #f8fafc;">
                                        <td colspan="{{ $isIncomingPage ? 8 : 9 }}" style="padding: 4px 16px 14px 28px; border-top: none; border-bottom: 2px solid #cbd5e1;">
                                            <div style="background: #ffffff; border: 1.5px solid #bfdbfe; border-radius: 8px; box-shadow: 0 4px 12px rgba(15, 23, 42, 0.05); overflow: hidden;">
                                                <div style="padding: 8px 14px; background: #eff6ff; border-bottom: 1px solid #bfdbfe; display: flex; align-items: center; justify-content: space-between;">
                                                    <div style="display: flex; align-items: center; gap: 8px;">
                                                        <span style="font-size: 11.5px; font-weight: 700; color: #1e40af; display: inline-flex; align-items: center; gap: 5px;">
                                                            <i class="fa-solid fa-layer-group" style="color: #2563eb;"></i> Hubbed Unit Transactions ({{ count($t->child_branches) }})
                                                        </span>
                                                        <span style="font-size: 11px; color: #64748b; font-weight: 500;">
                                                            &bull; Sorted by Cluster &amp; Office Name
                                                        </span>
                                                    </div>
                                                    <div style="font-size: 11px; color: #1e40af; font-weight: 600;">
                                                        Parent: <span style="font-family: monospace;">{{ $t->control_number }}</span>
                                                    </div>
                                                </div>

                                                <div style="{{ count($t->child_branches) >= 10 ? 'max-height: 460px; overflow-y: auto;' : '' }}">
                                                    <table style="width: 100%; border-collapse: collapse; font-size: 12px; text-align: left; background: #ffffff;">
                                                        <thead>
                                                            <tr style="background: #f1f5f9; border-bottom: 1px solid #cbd5e1; font-size: 10.5px; text-transform: uppercase; color: #475569; font-weight: 700; letter-spacing: 0.03em;">
                                                                <th style="padding: 8px 10px; width: 145px; white-space: nowrap;">Control No.</th>
                                                                <th style="padding: 8px 10px; width: 150px; white-space: nowrap;">QR Code</th>
                                                                <th style="padding: 8px 10px; width: 200px; max-width: 220px;">Receiving Office</th>
                                                                <th style="padding: 8px 10px; min-width: 150px; max-width: 240px;">Subject</th>
                                                                <th style="padding: 8px 10px; width: 170px;">Timeline</th>
                                                                <th style="padding: 8px 8px; text-align: center; width: 65px; white-space: nowrap;">Elapsed</th>
                                                                <th style="padding: 8px 8px; text-align: center; width: 75px; white-space: nowrap;">Status</th>
                                                                <th style="padding: 8px 10px; text-align: center; width: 65px; white-space: nowrap;">Action</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            @foreach($t->child_branches as $cIdx => $child)
                                                                <tr style="border-bottom: 1px solid #f1f5f9; {{ $loop->even ? 'background: #fbfcfe;' : 'background: #ffffff;' }}">
                                                                    <td style="padding: 8px 10px; font-weight: 700; color: #2563eb; width: 145px; white-space: nowrap;">
                                                                        {{ $child->control_number }}
                                                                    </td>
                                                                    <td style="padding: 8px 10px; width: 150px; white-space: nowrap;">
                                                                        <span style="font-family: monospace; font-size: 10.5px; background: #eff6ff; color: #1e40af; padding: 2px 6px; border-radius: 4px; border: 1px solid #bfdbfe; font-weight: 700;">
                                                                            <i class="fa-solid fa-qrcode" style="margin-right: 2px;"></i>{{ $child->qr_code }}
                                                                        </span>
                                                                    </td>
                                                                    <td style="padding: 8px 10px; width: 200px; max-width: 220px; font-weight: 600; color: #0f172a; white-space: normal; word-break: break-word; font-size: 11.5px; line-height: 1.3;">
                                                                        <div>{{ $child->current_office_name ?: $child->current_office }}</div>
                                                                        @if(!empty($child->current_office_name) && $child->current_office_name !== $child->current_office)
                                                                            <div style="font-size: 10px; color: #64748b; font-weight: 600; margin-top: 2px;">({{ $child->current_office }})</div>
                                                                        @endif
                                                                    </td>
                                                                    <td style="padding: 8px 10px; min-width: 150px; max-width: 240px; white-space: normal; word-break: break-word; color: #334155; font-size: 11.5px; line-height: 1.3;">
                                                                        {{ $child->subject }}
                                                                    </td>
                                                                    <td style="padding: 6px 10px; width: 170px;">
                                                                        @if(strtolower($child->status ?? '') === 'completed' || strtolower($t->status ?? '') === 'completed')
                                                                            <span style="font-weight: 600; color: #16a34a; font-size: 11px; display: inline-flex; align-items: center; gap: 4px;">
                                                                                <i class="fa-solid fa-circle-check" style="color: #16a34a;"></i> Timeline completed
                                                                            </span>
                                                                        @else
                                                                            <div style="display: flex; align-items: center; justify-content: flex-start; gap: 0; position: relative; padding: 2px 6px 18px 6px;">
                                                                                @forelse ($child->timeline_path as $cStepIdx => $cStep)
                                                                                    @php
                                                                                        $cIsReceived = !is_null($cStep->date_in) || $child->status === 'completed';
                                                                                        $cIsForwarded = !is_null($cStep->date_out) || $child->status === 'completed';
                                                                                        $cIsCompleted = ($cIsReceived && $cIsForwarded) || strtolower($child->status ?? '') === 'completed';
                                                                                        $cIsCurrent = $cStep->office_code === $child->current_office && is_null($cStep->date_out) && $child->status !== 'completed';
                                                                                        if ($cIsCompleted) {
                                                                                            $cDotColor = '#10b981';
                                                                                            $cLineColor = '#10b981';
                                                                                            $cTextColor = '#059669';
                                                                                        } elseif ($cIsCurrent && $cIsReceived) {
                                                                                            $cDotColor = '#2563eb';
                                                                                            $cLineColor = '#cbd5e1';
                                                                                            $cTextColor = '#1d4ed8';
                                                                                        } elseif ($cIsCurrent) {
                                                                                            $cDotColor = '#f59e0b';
                                                                                            $cLineColor = '#cbd5e1';
                                                                                            $cTextColor = '#d97706';
                                                                                        } elseif ($cIsReceived) {
                                                                                            $cDotColor = '#10b981';
                                                                                            $cLineColor = $cIsForwarded ? '#10b981' : '#cbd5e1';
                                                                                            $cTextColor = '#059669';
                                                                                        } else {
                                                                                            $cDotColor = '#cbd5e1';
                                                                                            $cLineColor = '#e2e8f0';
                                                                                            $cTextColor = '#64748b';
                                                                                        }
                                                                                    @endphp
                                                                                    <div class="dts-timeline-node-wrapper" style="width: 20px; min-width: 20px; height: 20px; position: relative; display: inline-flex; align-items: center; justify-content: center; margin: 0;">
                                                                                        <div class="dts-timeline-node-dot" style="width: 20px; height: 20px; border-radius: 50%; background: {{ $cDotColor }}; color: {{ ($cDotColor === '#cbd5e1') ? '#475569' : '#ffffff' }}; font-size: 9.5px; font-weight: 700; display: flex; align-items: center; justify-content: center; z-index: 2; {{ $cIsCurrent ? 'box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.3); border: 2px solid #ffffff;' : '' }}" title="{{ $cStep->office_name ?: $cStep->office_code }}">
                                                                                            @if ($cIsCompleted || $cIsReceived)
                                                                                                <i class="fa-solid fa-check" style="font-size: 8px;"></i>
                                                                                            @else
                                                                                                {{ $cStepIdx + 1 }}
                                                                                            @endif
                                                                                        </div>
                                                                                        <span style="position: absolute; top: 23px; left: 50%; transform: translateX(-50%); font-size: 8.5px; font-weight: 700; color: {{ $cTextColor }}; font-family: 'Inter', sans-serif; white-space: nowrap; pointer-events: none;">
                                                                                            {{ $cStep->office_code }}
                                                                                        </span>
                                                                                    </div>
                                                                                    @if (!$loop->last)
                                                                                        <div style="flex: 1; height: 2.5px; background: {{ $cLineColor }}; min-width: 12px; margin: 0 -2px; border-radius: 2px; z-index: 1;"></div>
                                                                                    @endif
                                                                                @empty
                                                                                    <span style="color: #94a3b8; font-size: 11px; font-style: italic;">No path data</span>
                                                                                @endforelse
                                                                            </div>
                                                                        @endif
                                                                    </td>
                                                                    <td style="padding: 8px 8px; font-weight: 600; white-space: nowrap; text-align: center; width: 65px; font-size: 11.5px; color: #475569;">
                                                                        {{ (strtolower($child->status ?? '') === 'completed' || strtolower($t->status ?? '') === 'completed') ? '' : ($t->total_elapsed_days . ' day(s)') }}
                                                                    </td>
                                                                    <td style="padding: 8px 8px; text-align: center; width: 75px; white-space: nowrap;">
                                                                        <span class="rms-badge badge-{{ $child->status === 'completed' ? 'success' : 'warning' }}" style="font-size: 10.5px; padding: 2px 7px;">
                                                                            {{ ucfirst($child->status) }}
                                                                        </span>
                                                                    </td>
                                                                    <td style="padding: 8px 10px; text-align: center; width: 65px; white-space: nowrap;">
                                                                        <button type="button" wire:click="openTransaction('{{ $child->transaction_id }}')" class="rms-select" style="border: none; background: transparent; cursor: pointer; color: #043899; font-weight: 600; font-size: 11.5px;">View</button>
                                                                    </td>
                                                                </tr>
                                                            @endforeach
                                                        </tbody>
                                                    </table>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                @endif

                                @elseif ($isIncomingPage)
                                    <td style="padding: 12px 14px; color: #475569; font-size: 12px; white-space: nowrap;">{{ $t->created_at_fmt }}</td>
                                    <td style="padding: 12px 14px; color: #ef4444; font-weight: 500;">{{ $t->originated_office_name ?? $t->originated_from }}</td>
                                    <td style="max-width: 260px; white-space: normal; word-break: break-word;">
                                        <div style="font-weight: 600; color: #0f172a;">
                                            @if(mb_strlen($t->subject ?? '') > 100)
                                                {{ mb_substr($t->subject, 0, 100) }}...
                                                <button type="button" wire:click.stop="openTransaction('{{ $t->transaction_id }}')" class="dts-show-more-link" style="background: none; border: none; padding: 0; margin-left: 2px; color: #2563eb; font-size: inherit; font-weight: 600; cursor: pointer; text-decoration: underline; font-family: inherit; display: inline; vertical-align: baseline;">see more</button>
                                            @else
                                                {{ $t->subject }}
                                            @endif
                                        </div>
                                        @if(!empty($t->requestor_name))
                                            <div style="font-size: 11px; color: #64748b;">Req: {{ $t->requestor_name }}</div>
                                        @endif
                                    </td>
                                    <td style="padding: 12px 14px; color: #16a34a; font-weight: 600;">{{ $t->action_needed ?? 'For action' }}</td>
                                    <td style="font-weight: 600; white-space: nowrap; text-align: center;">{{ strtolower($t->status ?? '') === 'completed' ? '' : ($t->incoming_elapsed_days . ' day(s)') }}</td>
                                    <td style="text-align: center; white-space: nowrap;">
                                        <button type="button" onclick="if(window.openScannerModal) window.openScannerModal();" class="rms-select" style="text-decoration: none; display: inline-flex; align-items: center; gap: 4px; border: none; background: transparent; cursor: pointer; color: #0284c7; font-weight: 600;">
                                            <i class="fa-solid fa-qrcode"></i> Scan
                                        </button>
                                    </td>

                                @elseif ($isReceivedPage)
                                    <td style="padding: 12px 14px; color: #475569; font-size: 12px; white-space: nowrap;">{{ $t->received_at_fmt }}</td>
                                    <td style="padding: 12px 14px; color: #ef4444; font-weight: 500;">{{ $t->originated_office_name ?? $t->originated_from }}</td>
                                    <td style="max-width: 260px; white-space: normal; word-break: break-word;">
                                        <div style="font-weight: 600; color: #0f172a;">
                                            @if(mb_strlen($t->subject ?? '') > 100)
                                                {{ mb_substr($t->subject, 0, 100) }}...
                                                <button type="button" wire:click.stop="openTransaction('{{ $t->transaction_id }}')" class="dts-show-more-link" style="background: none; border: none; padding: 0; margin-left: 2px; color: #2563eb; font-size: inherit; font-weight: 600; cursor: pointer; text-decoration: underline; font-family: inherit; display: inline; vertical-align: baseline;">see more</button>
                                            @else
                                                {{ $t->subject }}
                                            @endif
                                        </div>
                                        @if(!empty($t->requestor_name))
                                            <div style="font-size: 11px; color: #64748b;">Req: {{ $t->requestor_name }}</div>
                                        @endif
                                    </td>
                                    <td style="padding: 12px 14px; color: #3b82f6; font-weight: 600;">{{ $t->next_office_name }}</td>
                                    <td style="padding: 12px 14px; color: #16a34a; font-weight: 600;">{{ $t->action_needed ?? 'For action' }}</td>
                                    <td style="font-weight: 600; white-space: nowrap; text-align: center;">{{ strtolower($t->status ?? '') === 'completed' ? '' : ($t->received_elapsed_days . ' day(s)') }}</td>
                                    <td style="text-align: center; white-space: nowrap;">
                                        <div style="display: flex; align-items: center; justify-content: center; gap: 8px;">
                                            <button type="button" wire:click="openTransaction('{{ $t->transaction_id }}')" class="rms-select" style="border: none; background: transparent; cursor: pointer; color: #043899; font-weight: 500;">View</button>
                                            <button type="button" onclick="if(window.openScannerModal) window.openScannerModal();" class="rms-select" style="text-decoration: none; display: inline-flex; align-items: center; gap: 4px; border: none; background: transparent; cursor: pointer; color: #0284c7; font-weight: 600;">
                                                <i class="fa-solid fa-qrcode"></i> Scan
                                            </button>
                                        </div>
                                    </td>

                                @elseif ($isForwardedPage)
                                    <td style="padding: 12px 14px; color: #475569; font-size: 12px; white-space: nowrap;">{{ $t->released_at_fmt }}</td>
                                    <td style="padding: 12px 14px; color: #ef4444; font-weight: 500;">{{ $t->originated_office_name ?? $t->originated_from }}</td>
                                    <td style="max-width: 260px; white-space: normal; word-break: break-word;">
                                        <div style="font-weight: 600; color: #0f172a;">
                                            @if(mb_strlen($t->subject ?? '') > 100)
                                                {{ mb_substr($t->subject, 0, 100) }}...
                                                <button type="button" wire:click.stop="openTransaction('{{ $t->transaction_id }}')" class="dts-show-more-link" style="background: none; border: none; padding: 0; margin-left: 2px; color: #2563eb; font-size: inherit; font-weight: 600; cursor: pointer; text-decoration: underline; font-family: inherit; display: inline; vertical-align: baseline;">see more</button>
                                            @else
                                                {{ $t->subject }}
                                            @endif
                                        </div>
                                        @if(!empty($t->requestor_name))
                                            <div style="font-size: 11px; color: #64748b;">Req: {{ $t->requestor_name }}</div>
                                        @endif
                                    </td>
                                    <td style="padding: 12px 14px; color: #3b82f6; font-weight: 600;">{{ $t->next_office_name }}</td>
                                    <td style="padding: 12px 14px; color: #16a34a; font-weight: 600;">{{ $t->action_needed ?? 'For action' }}</td>
                                    <td style="font-weight: 600; white-space: nowrap; text-align: center;">{{ strtolower($t->status ?? '') === 'completed' ? '' : ($t->released_elapsed_days . ' day(s)') }}</td>
                                    <td style="text-align: center; white-space: nowrap;">
                                        <button type="button" wire:click="openTransaction('{{ $t->transaction_id }}')" class="rms-select" style="border: none; background: transparent; cursor: pointer; color: #043899; font-weight: 600;">View</button>
                                    </td>

                                @else
                                    <td style="padding: 12px 14px; color: #475569; font-size: 12px; white-space: nowrap;">{{ $t->created_at_fmt }}</td>
                                    <td style="padding: 12px 14px; color: #ef4444; font-weight: 500;">{{ $t->originated_office_name ?? $t->originated_from }}</td>
                                    <td style="max-width: 260px; white-space: normal; word-break: break-word;">
                                        <div style="font-weight: 600; color: #0f172a;">
                                            @if(mb_strlen($t->subject ?? '') > 100)
                                                {{ mb_substr($t->subject, 0, 100) }}...
                                                <button type="button" wire:click.stop="openTransaction('{{ $t->transaction_id }}')" class="dts-show-more-link" style="background: none; border: none; padding: 0; margin-left: 2px; color: #2563eb; font-size: inherit; font-weight: 600; cursor: pointer; text-decoration: underline; font-family: inherit; display: inline; vertical-align: baseline;">see more</button>
                                            @else
                                                {{ $t->subject }}
                                            @endif
                                        </div>
                                        @if(!empty($t->requestor_name))
                                            <div style="font-size: 11px; color: #64748b;">Req: {{ $t->requestor_name }}</div>
                                        @endif
                                    </td>
                                    <td style="padding: 12px 14px; color: #3b82f6; font-weight: 600;">{{ $t->next_office_name }}</td>
                                    <td style="padding: 12px 14px; color: #16a34a; font-weight: 600;">{{ $t->action_needed ?? 'For action' }}</td>
                                    <td style="font-weight: 600; white-space: nowrap; text-align: center;">{{ strtolower($t->status ?? '') === 'completed' ? '' : ($t->total_elapsed_days . ' day(s)') }}</td>
                                    <td style="text-align: center; white-space: nowrap;">
                                        <button type="button" wire:click="openTransaction('{{ $t->transaction_id }}')" class="rms-select" style="border: none; background: transparent; cursor: pointer; color: #043899; font-weight: 600;">View</button>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td class="rms-no-data" colspan="{{ $isIncomingPage ? 8 : 9 }}">No records found.</td>
                            </tr>
                        @endforelse
                    @endif
                </tbody>
            </table>
        </div>
    @else
        <!-- Box Layout (Card Grid) -->
        <div class="dts-card-grid-container" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(360px, 1fr)); gap: 20px; margin-bottom: 20px;">
            @if ($groupByOffice)
                @php
                    $groupedTransactions = collect($this->transactions->items())->groupBy('current_office_name');
                @endphp
                @forelse ($groupedTransactions as $officeName => $items)
                    <div style="grid-column: 1 / -1; margin: 16px 0 8px; display: flex; align-items: center; justify-content: center; gap: 14px; font-weight: 700; color: #475569; letter-spacing: 0.05em; font-size: 12px; font-family: 'Inter', sans-serif;">
                        <div style="flex: 1; height: 1px; background: #cbd5e1;"></div>
                        <div style="text-transform: uppercase; display: flex; align-items: center; gap: 8px; background: #f1f5f9; padding: 6px 16px; border-radius: 99px; border: 1px solid #cbd5e1;">
                            <i class="fa-solid fa-building" style="color: #003699;"></i>
                            <span>{{ $officeName ?: 'Unassigned Office' }}</span>
                        </div>
                        <div style="flex: 1; height: 1px; background: #cbd5e1;"></div>
                    </div>
                    @php
                        $sortedItems = $items->sortBy(function($t) {
                            if ($t->diff_in_minutes > 60) return 1;
                            if ($t->diff_in_minutes >= 10) return 2;
                            return 3;
                        });
                    @endphp
                    @foreach ($sortedItems as $t)
                        <div class="dts-box-card" style="background: white; border: 1.5px solid var(--border-gray); border-radius: 12px; padding: 24px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); display: flex; flex-direction: column; justify-content: space-between; position: relative;">
                        @php
                            $minutes = $t->diff_in_minutes ?? 0;
                            if ($minutes <= 10) {
                                $indicatorColor = '#10b981'; // Green: 0s -> 10m
                                $indicatorTitle = 'New (0 - 10 mins)';
                            } elseif ($minutes <= 60) {
                                $indicatorColor = '#f59e0b'; // Yellow: >10m -> 1h
                                $indicatorTitle = 'Pending (10 mins - 1 hr)';
                            } else {
                                $indicatorColor = '#ef4444'; // Red: >1h
                                $indicatorTitle = 'Urgent (More than 1 hr)';
                            }
                        @endphp
                        <!-- Top Header: Indicator + Elapsed Time on Left, QR Code on Far Right -->
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
                            <div style="display: flex; align-items: center; gap: 8px; font-size: 12px; color: #6b7280; font-weight: 500;">
                                <span style="display: inline-flex; width: 18px; height: 18px; background-color: {{ $indicatorColor }}; transform: rotate(45deg); align-items: center; justify-content: center; border-radius: 3px; flex-shrink: 0;" title="{{ $indicatorTitle }}">
                                    <span style="transform: rotate(-45deg); color: white; font-size: 10px; font-weight: bold;">!</span>
                                </span>
                                <span>{{ \Carbon\Carbon::parse($t->date_received)->diffForHumans(null, true) }} ago</span>
                            </div>

                            @if(!empty($t->qr_code))
                                <div style="font-size: 11px; font-weight: 700; color: #1e40af; background: #eff6ff; padding: 3px 8px; border-radius: 6px; border: 1px solid #bfdbfe; font-family: monospace;" title="QR Code">
                                    <i class="fa-solid fa-qrcode" style="margin-right: 4px;"></i>{{ $t->qr_code }}
                                </div>
                            @endif
                        </div>

                            <!-- Card Body contents -->
                            <div style="font-size: 13px; color: #4b5563; line-height: 1.6; margin-top: 12px; font-family: Roboto, sans-serif;">
                                <div style="margin-bottom: 6px; word-break: break-word; overflow-wrap: break-word; white-space: normal;">
                                    <strong>Subject:</strong>
                                    @if(mb_strlen($t->subject ?? '') > 100)
                                        {{ mb_substr($t->subject, 0, 100) }}...
                                        <button type="button" wire:click.stop="openTransaction('{{ $t->transaction_id }}')" class="dts-show-more-link" style="background: none; border: none; padding: 0; margin-left: 2px; color: #2563eb; font-size: inherit; font-weight: 600; cursor: pointer; text-decoration: underline; font-family: inherit; display: inline; vertical-align: baseline;">see more</button>
                                    @else
                                        {{ $t->subject }}
                                    @endif
                                </div>
                                <div style="margin-bottom: 6px;"><strong>Name of Requestor:</strong> {{ $t->requestor_name }} @if(!empty($t->requestor_label)) <span style="font-size: 12px; color: #6b7280; font-weight: normal;">({{ $t->requestor_label }})</span> @endif</div>
                                <div style="margin-bottom: 6px;"><strong>Control Number:</strong> <span style="font-weight: 600; color: #1e40af;">{{ $t->control_number }}</span></div>
                                <div style="margin-bottom: 12px;"><strong>Type of Document:</strong> {{ (!empty($t->doc_type_name) && !str_starts_with($t->doc_type_name, 'Flow for ')) ? $t->doc_type_name : ucfirst($t->trans_type) }}</div>

                                @if ($isMyTxPage)
                                    <!-- Timeline Indicator -->
                                    <div style="margin-bottom: 12px; background: #f8fafc; padding: 10px 12px; border-radius: 8px; border: 1px solid #e2e8f0;">
                                        <strong style="display: block; margin-bottom: 6px; color: #334155; font-size: 12px;">Timeline:</strong>
                                        @if(strtolower($t->status ?? '') === 'completed')
                                            <div style="padding: 4px 0;">
                                                <span style="font-weight: 600; color: #16a34a; font-size: 12px; display: inline-flex; align-items: center; gap: 5px;">
                                                    <i class="fa-solid fa-circle-check" style="color: #16a34a;"></i> Timeline completed
                                                </span>
                                            </div>
                                        @else
                                            <div style="display: flex; align-items: center; justify-content: flex-start; gap: 0; position: relative; overflow-x: auto; padding: 4px 8px 20px 8px;">
                                                @forelse ($t->timeline_path as $index => $step)
                                                    @php
                                                        $isReceived = !is_null($step->date_in) || $t->status === 'completed';
                                                        $isForwarded = !is_null($step->date_out) || $t->status === 'completed';
                                                        $isCompleted = ($isReceived && $isForwarded) || $isForwarded || ((int) ($step->sequence_ranking ?? 0) < (int) ($t->sequence ?? 1)) || strtolower($t->status ?? '') === 'completed';
                                                        $hasRevision = !empty($t->revision_requested_by_sequence) || strtolower($t->status ?? '') === 'revision';
                                                        $revReqSeq = $t->revision_requested_by_sequence ?? null;
                                                        $revType = $t->revision_resubmit_type ?? null;
                                                        $isRevisionStep = false;
                                                        if ($hasRevision) {
                                                            $seq = $step->sequence_ranking;
                                                            if ($seq == 1) {
                                                                $isRevisionStep = true;
                                                            } elseif ($seq == $revReqSeq) {
                                                                $isRevisionStep = true;
                                                            } elseif ($revType === 'start' && $seq > 1 && $seq < $revReqSeq) {
                                                                $isRevisionStep = true;
                                                            }
                                                        }

                                                        $isCurrentOffice = $step->office_code === $t->current_office && $step->sequence_ranking == $t->sequence && strtolower($t->status ?? '') !== 'completed';
                                                        $isInTransitToThisOffice = $step->sequence_ranking == $t->sequence && is_null($step->date_in) && strtolower($t->status ?? '') !== 'completed';
                                                        $isHubStep = ($step->office_code === '[HUB]' || !empty($step->is_hub));
                                                        $isOnHubArea = $isHubStep && ($isCurrentOffice || $step->sequence_ranking == $t->sequence || $t->current_office === '[HUB]' || (!is_null($step->date_in) && is_null($step->date_out)));

                                                        $isCurrentRevisionOrigin = $isRevisionStep && ($step->sequence_ranking == $t->sequence) && strtolower($t->status ?? '') !== 'completed';
                                                        if ($isCurrentRevisionOrigin) {
                                                            $dotColor = '#dc2626';
                                                            $lineColor = ($revReqSeq && $step->sequence_ranking < $revReqSeq) ? '#fca5a5' : '#e2e8f0';
                                                            $textColor = '#dc2626';
                                                        } elseif ($isRevisionStep) {
                                                            $dotColor = '#ef4444';
                                                            $lineColor = ($revReqSeq && $step->sequence_ranking < $revReqSeq) ? '#fca5a5' : '#e2e8f0';
                                                            $textColor = '#dc2626';
                                                        } elseif ($isCompleted) {
                                                            $dotColor = '#10b981';
                                                            $lineColor = '#10b981';
                                                            $textColor = '#059669';
                                                        } elseif ($isCurrentOffice && $isReceived) {
                                                            $dotColor = '#2563eb';
                                                            $lineColor = '#cbd5e1';
                                                            $textColor = '#1d4ed8';
                                                        } elseif ($isCurrentOffice || $isInTransitToThisOffice) {
                                                            $dotColor = '#f59e0b';
                                                            $lineColor = '#cbd5e1';
                                                            $textColor = '#d97706';
                                                        } elseif ($isReceived) {
                                                            $dotColor = '#10b981';
                                                            $lineColor = $isForwarded ? '#10b981' : '#cbd5e1';
                                                            $textColor = '#059669';
                                                        } else {
                                                            $dotColor = '#cbd5e1';
                                                            $lineColor = '#e2e8f0';
                                                            $textColor = '#64748b';
                                                        }
                                                    @endphp

                                                    <div class="dts-timeline-node-wrapper" style="width: 24px; min-width: 24px; height: 24px; position: relative; display: inline-flex; align-items: center; justify-content: center; margin: 0;">
                                                        <div class="dts-timeline-node-dot" style="width: 24px; height: 24px; border-radius: 50%; background: {{ $dotColor }}; color: {{ ($dotColor === '#cbd5e1') ? '#475569' : '#ffffff' }}; font-size: 10px; font-weight: 700; display: flex; align-items: center; justify-content: center; z-index: 2; cursor: pointer; {{ $isCurrentRevisionOrigin ? 'box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.35); border: 2px solid #ffffff;' : (($isCurrentOffice && $isReceived) ? 'box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.3); border: 2px solid #ffffff;' : (($isCurrentOffice || $isInTransitToThisOffice) ? 'box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.35); border: 2px solid #ffffff;' : '')) }}" title="Step {{ $index + 1 }}: {{ $step->office_name ?? $step->office_code }} ({{ ($isRevisionStep && !$isCurrentRevisionOrigin) ? 'Returned for Revision' : ($isCompleted ? 'Forwarded' : ($isReceived ? 'Received/Holder' : ($isCurrentOffice || $isInTransitToThisOffice ? 'In Transit / Incoming' : 'Pending'))) }})">
                                                            @if ($isRevisionStep && !$isCurrentRevisionOrigin)
                                                                <i class="fa-solid fa-rotate-left" style="font-size: 9px;"></i>
                                                            @elseif ($isCompleted || $isReceived)
                                                                <i class="fa-solid fa-check" style="font-size: 9px;"></i>
                                                            @else
                                                                {{ $index + 1 }}
                                                            @endif
                                                        </div>

                                                        <span style="position: absolute; top: 27px; left: 50%; transform: translateX(-50%); font-size: 9.5px; font-weight: 700; color: {{ $textColor }}; font-family: 'Inter', sans-serif; white-space: nowrap; pointer-events: none;">
                                                            @if ($isHubStep)
                                                                [HUB]@if($isOnHubArea && isset($step->hub_total) && $step->hub_total > 0)({{ $step->hub_forwarded_count ?? 0 }}/{{ $step->hub_total }})@endif
                                                            @else
                                                                {{ $step->office_code }}
                                                            @endif
                                                        </span>
                                                    </div>

                                                    @if (!$loop->last)
                                                        <div style="flex: 1; height: 3px; background: {{ $lineColor }}; min-width: 14px; margin: 0 -2px; border-radius: 2px; z-index: 1;"></div>
                                                    @endif
                                                @empty
                                                    <span style="color: #94a3b8; font-size: 11px; font-style: italic;">No path data</span>
                                                @endforelse
                                            </div>
                                        @endif
                                    </div>
                                @else
                                    <div style="margin-bottom: 6px;"><strong>Originator:</strong> <span style="color: #ef4444; font-weight: 500;">{{ $t->originated_office_name ?? 'N/A' }}</span></div>
                                    <div style="margin-bottom: 14px;"><strong>Receive Date:</strong> {{ $t->date_received ? \Carbon\Carbon::parse($t->date_received)->format('M d, Y h:i A') : 'N/A' }}</div>
                                    <div style="margin-bottom: 14px;"><strong>Current Office:</strong> {{ $t->current_office_name }}</div>
                                    <div style="margin-bottom: 6px;"><strong>Action Needed:</strong> <span style="color: #16a34a; font-weight: 600;">{{ $t->action_needed ?? 'For action' }}</span></div>
                                @endif

                                <div style="margin-bottom: 6px;"><strong>Elapsed Day:</strong> <span style="color: #ef4444; font-style: italic;">{{ strtolower($t->status ?? '') === 'completed' ? '' : ($t->elapsed_days . ' day(s)') }}</span></div>
                            </div>

                            <!-- Card Footer action -->
                            <div style="display: flex; justify-content: flex-end; align-items: center; gap: 8px; margin-top: 16px;">
                                @if(request()->routeIs('dts.incoming') || request()->routeIs('dts') || $this->currentRouteName === 'dts.incoming' || $this->currentRouteName === 'dts' || $activeTab === 'incoming')
                                    <button type="button" onclick="if(window.openScannerModal) window.openScannerModal();" class="rms-select" style="text-decoration: none; display: inline-flex; align-items: center; gap: 4px; border: none; background: transparent; cursor: pointer; color: #0284c7; font-weight: 600;">
                                        <i class="fa-solid fa-qrcode"></i> Scan
                                    </button>
                                @elseif(request()->routeIs('dts.received') || $this->currentRouteName === 'dts.received' || $activeTab === 'received')
                                    <button type="button" wire:click="openTransaction('{{ $t->transaction_id }}')" class="rms-select" style="text-decoration: none; display: inline-block; border: none; background: transparent; cursor: pointer; color: #043899; font-weight: 500;">View</button>
                                    <button type="button" onclick="if(window.openScannerModal) window.openScannerModal();" class="rms-select" style="text-decoration: none; display: inline-flex; align-items: center; gap: 4px; border: none; background: transparent; cursor: pointer; color: #0284c7; font-weight: 600;">
                                        <i class="fa-solid fa-qrcode"></i> Scan
                                    </button>
                                @else
                                    <button type="button" wire:click="openTransaction('{{ $t->transaction_id }}')" class="rms-select" style="text-decoration: none; display: inline-block; border: none; background: transparent; cursor: pointer; color: #043899; font-weight: 500;">View</button>
                                @endif
                            </div>
                        </div>
                    @endforeach
                @empty
                    <div style="grid-column: 1 / -1; background: white; border-radius: 12px; padding: 40px; text-align: center; color: #9CA3AF; font-style: italic; border: 1.5px solid var(--border-gray);">
                        No records found.
                    </div>
                @endforelse
            @else
                @forelse ($this->transactions as $t)
                    <div class="dts-box-card" style="background: white; border: 1.5px solid var(--border-gray); border-radius: 12px; padding: 24px; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.05); display: flex; flex-direction: column; justify-content: space-between; position: relative;">
                        @php
                            $minutes = $t->diff_in_minutes ?? 0;
                            if ($minutes <= 10) {
                                $indicatorColor = '#10b981'; // Green: 0s -> 10m
                                $indicatorTitle = 'New (0 - 10 mins)';
                            } elseif ($minutes <= 60) {
                                $indicatorColor = '#f59e0b'; // Yellow: >10m -> 1h
                                $indicatorTitle = 'Pending (10 mins - 1 hr)';
                            } else {
                                $indicatorColor = '#ef4444'; // Red: >1h
                                $indicatorTitle = 'Urgent (More than 1 hr)';
                            }
                        @endphp
                        <!-- Top Header: Indicator + Elapsed Time on Left, QR Code on Far Right -->
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 12px;">
                            <div style="display: flex; align-items: center; gap: 8px; font-size: 12px; color: #6b7280; font-weight: 500;">
                                <span style="display: inline-flex; width: 18px; height: 18px; background-color: {{ $indicatorColor }}; transform: rotate(45deg); align-items: center; justify-content: center; border-radius: 3px; flex-shrink: 0;" title="{{ $indicatorTitle }}">
                                    <span style="transform: rotate(-45deg); color: white; font-size: 10px; font-weight: bold;">!</span>
                                </span>
                                <span>{{ \Carbon\Carbon::parse($t->date_received)->diffForHumans(null, true) }} ago</span>
                            </div>

                            @if(!empty($t->qr_code))
                                <div style="font-size: 11px; font-weight: 700; color: #1e40af; background: #eff6ff; padding: 3px 8px; border-radius: 6px; border: 1px solid #bfdbfe; font-family: monospace;" title="QR Code">
                                    <i class="fa-solid fa-qrcode" style="margin-right: 4px;"></i>{{ $t->qr_code }}
                                </div>
                            @endif
                        </div>

                        <!-- Card Body contents -->
                        <div style="font-size: 13px; color: #4b5563; line-height: 1.6; margin-top: 12px; font-family: Roboto, sans-serif;">
                            <div style="margin-bottom: 6px; word-break: break-word; overflow-wrap: break-word; white-space: normal;">
                                <strong>Subject:</strong>
                                @if(mb_strlen($t->subject ?? '') > 100)
                                    {{ mb_substr($t->subject, 0, 100) }}...
                                    <button type="button" wire:click.stop="openTransaction('{{ $t->transaction_id }}')" class="dts-show-more-link" style="background: none; border: none; padding: 0; margin-left: 2px; color: #2563eb; font-size: inherit; font-weight: 600; cursor: pointer; text-decoration: underline; font-family: inherit; display: inline; vertical-align: baseline;">see more</button>
                                @else
                                    {{ $t->subject }}
                                @endif
                            </div>
                            <div style="margin-bottom: 6px;"><strong>Name of Requestor:</strong> {{ $t->requestor_name }} @if(!empty($t->requestor_label)) <span style="font-size: 12px; color: #6b7280; font-weight: normal;">({{ $t->requestor_label }})</span> @endif</div>
                            <div style="margin-bottom: 6px;"><strong>Control Number:</strong> <span style="font-weight: 600; color: #1e40af;">{{ $t->control_number }}</span></div>
                            <div style="margin-bottom: 12px;"><strong>Type of Document:</strong> {{ (!empty($t->doc_type_name) && !str_starts_with($t->doc_type_name, 'Flow for ')) ? $t->doc_type_name : ucfirst($t->trans_type) }}</div>

                            @if ($isMyTxPage)
                                <!-- Timeline Indicator -->
                                <div style="margin-bottom: 12px; background: #f8fafc; padding: 10px 12px; border-radius: 8px; border: 1px solid #e2e8f0;">
                                    <strong style="display: block; margin-bottom: 6px; color: #334155; font-size: 12px;">Timeline:</strong>
                                    @if(strtolower($t->status ?? '') === 'completed')
                                        <div style="padding: 4px 0;">
                                            <span style="font-weight: 600; color: #16a34a; font-size: 12px; display: inline-flex; align-items: center; gap: 5px;">
                                                <i class="fa-solid fa-circle-check" style="color: #16a34a;"></i> Timeline completed
                                            </span>
                                        </div>
                                    @else
                                        <div style="display: flex; align-items: center; justify-content: flex-start; gap: 0; position: relative; overflow-x: auto; padding: 4px 8px 20px 8px;">
                                            @forelse ($t->timeline_path as $index => $step)
                                                @php
                                                    $isReceived = !is_null($step->date_in) || $t->status === 'completed';
                                                    $isForwarded = !is_null($step->date_out) || $t->status === 'completed';
                                                    $isCompleted = ($isReceived && $isForwarded) || $isForwarded || ((int) ($step->sequence_ranking ?? 0) < (int) ($t->sequence ?? 1)) || strtolower($t->status ?? '') === 'completed';
                                                    $hasRevision = !empty($t->revision_requested_by_sequence) || strtolower($t->status ?? '') === 'revision';
                                                    $revReqSeq = $t->revision_requested_by_sequence ?? null;
                                                    $revType = $t->revision_resubmit_type ?? null;
                                                    $isRevisionStep = false;
                                                    if ($hasRevision) {
                                                        $seq = $step->sequence_ranking;
                                                        if ($seq == 1) {
                                                            $isRevisionStep = true;
                                                        } elseif ($seq == $revReqSeq) {
                                                            $isRevisionStep = true;
                                                        } elseif ($revType === 'start' && $seq > 1 && $seq < $revReqSeq) {
                                                            $isRevisionStep = true;
                                                        }
                                                    }

                                                    $isCurrentOffice = $step->office_code === $t->current_office && $step->sequence_ranking == $t->sequence && strtolower($t->status ?? '') !== 'completed';
                                                    $isInTransitToThisOffice = $step->sequence_ranking == $t->sequence && is_null($step->date_in) && strtolower($t->status ?? '') !== 'completed';
                                                    $isHubStep = ($step->office_code === '[HUB]' || !empty($step->is_hub));
                                                    $isOnHubArea = $isHubStep && ($isCurrentOffice || $step->sequence_ranking == $t->sequence || $t->current_office === '[HUB]' || (!is_null($step->date_in) && is_null($step->date_out)));

                                                    $isCurrentRevisionOrigin = $isRevisionStep && ($step->sequence_ranking == $t->sequence) && strtolower($t->status ?? '') !== 'completed';
                                                    if ($isCurrentRevisionOrigin) {
                                                        $dotColor = '#dc2626';
                                                        $lineColor = ($revReqSeq && $step->sequence_ranking < $revReqSeq) ? '#fca5a5' : '#e2e8f0';
                                                        $textColor = '#dc2626';
                                                    } elseif ($isRevisionStep) {
                                                        $dotColor = '#ef4444';
                                                        $lineColor = ($revReqSeq && $step->sequence_ranking < $revReqSeq) ? '#fca5a5' : '#e2e8f0';
                                                        $textColor = '#dc2626';
                                                    } elseif ($isCompleted) {
                                                        $dotColor = '#10b981';
                                                        $lineColor = '#10b981';
                                                        $textColor = '#059669';
                                                    } elseif ($isCurrentOffice && $isReceived) {
                                                        $dotColor = '#2563eb';
                                                        $lineColor = '#cbd5e1';
                                                        $textColor = '#1d4ed8';
                                                    } elseif ($isCurrentOffice || $isInTransitToThisOffice) {
                                                        $dotColor = '#f59e0b';
                                                        $lineColor = '#cbd5e1';
                                                        $textColor = '#d97706';
                                                    } elseif ($isReceived) {
                                                        $dotColor = '#10b981';
                                                        $lineColor = $isForwarded ? '#10b981' : '#cbd5e1';
                                                        $textColor = '#059669';
                                                    } else {
                                                        $dotColor = '#cbd5e1';
                                                        $lineColor = '#e2e8f0';
                                                        $textColor = '#64748b';
                                                    }
                                                @endphp

                                                    <div class="dts-timeline-node-wrapper" style="width: 24px; min-width: 24px; height: 24px; position: relative; display: inline-flex; align-items: center; justify-content: center; margin: 0;">
                                                        <div class="dts-timeline-node-dot" style="width: 24px; height: 24px; border-radius: 50%; background: {{ $dotColor }}; color: {{ ($dotColor === '#cbd5e1') ? '#475569' : '#ffffff' }}; font-size: 10px; font-weight: 700; display: flex; align-items: center; justify-content: center; z-index: 2; cursor: pointer; {{ $isCurrentRevisionOrigin ? 'box-shadow: 0 0 0 3px rgba(239, 68, 68, 0.35); border: 2px solid #ffffff;' : (($isCurrentOffice && $isReceived) ? 'box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.3); border: 2px solid #ffffff;' : (($isCurrentOffice || $isInTransitToThisOffice) ? 'box-shadow: 0 0 0 3px rgba(245, 158, 11, 0.35); border: 2px solid #ffffff;' : '')) }}" title="Step {{ $index + 1 }}: {{ $step->office_name ?? $step->office_code }} ({{ ($isRevisionStep && !$isCurrentRevisionOrigin) ? 'Returned for Revision' : ($isCompleted ? 'Forwarded' : ($isReceived ? 'Received/Holder' : ($isCurrentOffice || $isInTransitToThisOffice ? 'In Transit / Incoming' : 'Pending'))) }})">
                                                            @if ($isRevisionStep && !$isCurrentRevisionOrigin)
                                                                <i class="fa-solid fa-rotate-left" style="font-size: 9px;"></i>
                                                            @elseif ($isCompleted || $isReceived)
                                                                <i class="fa-solid fa-check" style="font-size: 9px;"></i>
                                                            @else
                                                                {{ $index + 1 }}
                                                            @endif
                                                        </div>

                                                        <span style="position: absolute; top: 27px; left: 50%; transform: translateX(-50%); font-size: 9.5px; font-weight: 700; color: {{ $textColor }}; font-family: 'Inter', sans-serif; white-space: nowrap; pointer-events: none;">
                                                            @if ($isHubStep)
                                                                [HUB]@if($isOnHubArea && isset($step->hub_total) && $step->hub_total > 0)({{ $step->hub_forwarded_count ?? 0 }}/{{ $step->hub_total }})@endif
                                                            @else
                                                                {{ $step->office_code }}
                                                            @endif
                                                        </span>
                                                </div>

                                                @if (!$loop->last)
                                                    <div style="flex: 1; height: 3px; background: {{ $lineColor }}; min-width: 14px; margin: 0 -2px; border-radius: 2px; z-index: 1;"></div>
                                                @endif
                                            @empty
                                                <span style="color: #94a3b8; font-size: 11px; font-style: italic;">No path data</span>
                                            @endforelse
                                        </div>
                                    @endif
                                </div>
                            @else
                                <div style="margin-bottom: 6px;"><strong>Originator:</strong> <span style="color: #ef4444; font-weight: 500;">{{ $t->originated_office_name ?? 'N/A' }}</span></div>
                                <div style="margin-bottom: 14px;"><strong>Receive Date:</strong> {{ $t->date_received ? \Carbon\Carbon::parse($t->date_received)->format('M d, Y h:i A') : 'N/A' }}</div>
                                <div style="margin-bottom: 14px;"><strong>Current Office:</strong> {{ $t->current_office_name }}</div>
                                <div style="margin-bottom: 6px;"><strong>Action Needed:</strong> <span style="color: #16a34a; font-weight: 600;">{{ $t->action_needed ?? 'For action' }}</span></div>
                            @endif

                            <div style="margin-bottom: 6px;"><strong>Elapsed Day:</strong> <span style="color: #ef4444; font-style: italic;">{{ strtolower($t->status ?? '') === 'completed' ? '' : ($t->elapsed_days . ' day(s)') }}</span></div>
                        </div>

                        <!-- Card Footer action -->
                        <div style="display: flex; justify-content: flex-end; align-items: center; gap: 8px; margin-top: 16px;">
                            @if(request()->routeIs('dts.incoming') || request()->routeIs('dts') || $this->currentRouteName === 'dts.incoming' || $this->currentRouteName === 'dts' || $activeTab === 'incoming')
                                <button type="button" onclick="if(window.openScannerModal) window.openScannerModal();" class="rms-select" style="text-decoration: none; display: inline-flex; align-items: center; gap: 4px; border: none; background: transparent; cursor: pointer; color: #0284c7; font-weight: 600;">
                                    <i class="fa-solid fa-qrcode"></i> Scan
                                </button>
                            @elseif(request()->routeIs('dts.received') || $this->currentRouteName === 'dts.received' || $activeTab === 'received')
                                <button type="button" wire:click="openTransaction('{{ $t->transaction_id }}')" class="rms-select" style="text-decoration: none; display: inline-block; border: none; background: transparent; cursor: pointer; color: #043899; font-weight: 500;">View</button>
                                <button type="button" onclick="if(window.openScannerModal) window.openScannerModal();" class="rms-select" style="text-decoration: none; display: inline-flex; align-items: center; gap: 4px; border: none; background: transparent; cursor: pointer; color: #0284c7; font-weight: 600;">
                                    <i class="fa-solid fa-qrcode"></i> Scan
                                </button>
                            @else
                                <button type="button" wire:click="openTransaction('{{ $t->transaction_id }}')" class="rms-select" style="text-decoration: none; display: inline-block; border: none; background: transparent; cursor: pointer; color: #043899; font-weight: 500;">View</button>
                            @endif
                        </div>
                    </div>
                @empty
                    <div style="grid-column: 1 / -1; background: white; border-radius: 12px; padding: 40px; text-align: center; color: #9CA3AF; font-style: italic; border: 1.5px solid var(--border-gray);">
                        No records found.
                    </div>
                @endforelse
            @endif
        </div>
    @endif

    <div class="dts-footer">
        <span class="dts-footer-total">Total Records: <strong>{{ $this->transactions->total() }}</strong></span>
        <div class="dts-pagination">
            @if ($this->transactions->onFirstPage())
                <button type="button" class="dts-page-btn" style="cursor: not-allowed; opacity: 0.5;" disabled>← Previous</button>
            @else
                <button type="button" class="dts-page-btn" wire:click="previousPage">← Previous</button>
            @endif
            <span class="dts-page-indicator">Page <strong>{{ $this->transactions->currentPage() }}</strong> of <strong>{{ $this->transactions->lastPage() }}</strong></span>
            @if ($this->transactions->hasMorePages())
                <button type="button" class="dts-page-btn" wire:click="nextPage">Next →</button>
            @else
                <button type="button" class="dts-page-btn" style="cursor: not-allowed; opacity: 0.5;" disabled>Next →</button>
            @endif
        </div>
    </div>

    <!-- Details Overlay Modal -->
    <!-- Details Overlay Modal (Executive Dossier) -->
    @if($selectedTransactionId && $selectedTransaction)
        <div class="dts-im-backdrop"
             wire:key="dts-modal-{{ $selectedTransactionId }}-{{ $modalOpenNonce }}"
             x-data="{ open: true }"
             x-show="open"
             x-on:keydown.escape.window="if (open && !$wire.showUploadModal && !$wire.showViewFileModal && !$wire.showPdfPreviewModal && !$wire.showCompletionConfirmModal && !$wire.showForwardHubModal) { open = false; $wire.closeTransaction(); }"
             x-on:click="open = false; $wire.closeTransaction();">
            <div class="dts-im-card" x-on:click.stop>
                
                <!-- ══ Header Banner ══ -->
                <div class="dts-im-header">
                    <div class="dts-im-header-top">
                        <div class="dts-im-header-identity">
                            @php
                                $rawType = strtolower($selectedTransaction->trans_type ?? 'internal');
                                $typeLabel = match($rawType) {
                                    'external' => 'EXTERNAL TRANSACTION DOSSIER',
                                    'application-letters', 'application_letters', 'applications', 'application', 'others' => 'APPLICATION LETTER DOSSIER',
                                    'issuances', 'issuance' => 'ISSUANCE RECORD DOSSIER',
                                    default => 'INTERNAL TRANSACTION DOSSIER'
                                };
                                $typeIcon = match($rawType) {
                                    'external' => 'fa-earth-americas',
                                    'application-letters', 'application_letters', 'applications', 'application', 'others' => 'fa-envelope-open-text',
                                    'issuances', 'issuance' => 'fa-file-signature',
                                    default => 'fa-building-user'
                                };
                            @endphp
                            <div class="dts-im-badge">
                                <i class="fa-solid {{ $typeIcon }}"></i>
                                <span>{{ $typeLabel }}</span>
                            </div>
                            @php
                                $status = strtolower($selectedTransaction->status ?? 'ongoing');
                                $statusConfig = match($status) {
                                    'completed' => ['bg' => '#dcfce7', 'text' => '#15803d', 'border' => '#86efac', 'icon' => 'fa-circle-check', 'label' => 'Completed'],
                                    'revision'  => ['bg' => '#fef3c7', 'text' => '#b45309', 'border' => '#fcd34d', 'icon' => 'fa-triangle-exclamation', 'label' => 'In Revision'],
                                    'cancelled' => ['bg' => '#fee2e2', 'text' => '#b91c1c', 'border' => '#fca5a5', 'icon' => 'fa-ban', 'label' => 'Cancelled'],
                                    'drafted'   => ['bg' => '#f1f5f9', 'text' => '#475569', 'border' => '#cbd5e1', 'icon' => 'fa-pen-ruler', 'label' => 'Draft'],
                                    default     => ['bg' => '#e0f2fe', 'text' => '#0369a1', 'border' => '#7dd3fc', 'icon' => 'fa-arrows-rotate fa-spin', 'label' => 'Ongoing']
                                };
                            @endphp
                            <div class="dts-im-status-pill" style="background: {{ $statusConfig['bg'] }}; color: {{ $statusConfig['text'] }}; border: 1px solid {{ $statusConfig['border'] }};">
                                <i class="fa-solid {{ $statusConfig['icon'] }}"></i>
                                <span>{{ $statusConfig['label'] }}</span>
                            </div>
                        </div>
                        <button type="button" class="dts-im-close-btn" x-on:click="open = false; $wire.closeTransaction();" title="Close modal">&times;</button>
                    </div>

                    @if ($status === 'cancelled')
                        @php $cancelSummary = \App\Services\DtsCancellationService::getCancellationSummary($selectedTransaction); @endphp
                        @if ($cancelSummary)
                            <div style="margin: 10px 24px 0; padding: 11px 14px; border-radius: 10px; background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; font-size: 12.5px; display: flex; align-items: flex-start; gap: 10px;">
                                <i class="fa-solid fa-ban" style="margin-top: 2px; font-size: 14px; color: #dc2626; flex-shrink: 0;"></i>
                                <div style="line-height: 1.45;">
                                    <div style="font-weight: 700;">
                                        Transaction Cancelled by {{ $cancelSummary['cancelled_by'] }}
                                        @if ($cancelSummary['cancelled_at'])
                                            <span style="font-weight: 500; color: #b91c1c;">· {{ $cancelSummary['cancelled_at'] }}</span>
                                        @endif
                                    </div>
                                    <div style="margin-top: 2px; color: #7f1d1d;"><strong>Reason:</strong> {{ $cancelSummary['reason'] }}</div>
                                </div>
                            </div>
                        @endif
                    @endif

                    <div class="dts-im-header-main">
                        <div class="dts-im-control-wrap">
                            <span class="dts-im-control-label">Control Number</span>
                            @php
                                $perms = auth()->user()?->permissions;
                                $isIssuanceModal = ($selectedTransaction->trans_type ?? '') === 'issuances';
                                $canCtrlModModal = $isIssuanceModal ? ($perms?->can_dts_modify_issuance_control_no ?? false) : ($perms?->can_dts_modify_control_no ?? false);
                                $canSeeModalCtrlNo = ($perms?->is_sadm ?? false) 
                                    || $canCtrlModModal
                                    || ($perms?->can_dts_modify_transaction ?? false)
                                    || ($perms?->can_dts_list_modify_transaction ?? false)
                                    || (strtolower($selectedTransaction->status ?? '') === 'completed');
                                $canEditCtrlNo = ($perms?->is_sadm ?? false) || $canCtrlModModal || ($perms?->can_dts_modify_transaction ?? false) || ($perms?->can_dts_list_modify_transaction ?? false);
                            @endphp
                            @if ($canSeeModalCtrlNo)
                                @if ($editingAll && $canEditCtrlNo)
                                    <input type="text" class="receive-field-input" wire:model="controlNumber" style="font-size: 16px; font-weight: 700; max-width: 300px; color: #0f172a;">
                                @else
                                    <div class="dts-im-control-val">
                                        <span>{{ $controlNumber ?: ($selectedTransaction->control_number ?? 'N/A') }}</span>
                                        <button type="button" class="dts-im-copy-btn" onclick="navigator.clipboard.writeText('{{ $controlNumber ?: ($selectedTransaction->control_number ?? '') }}'); const el = this; el.innerHTML = '<i class=\'fa-solid fa-check\'></i> Copied'; setTimeout(() => { el.innerHTML = '<i class=\'fa-regular fa-copy\'></i> Copy'; }, 1500);" title="Copy Control Number">
                                            <i class="fa-regular fa-copy"></i> Copy
                                        </button>
                                    </div>
                                @endif
                            @else
                                <div class="dts-im-control-val" style="color: #94a3b8; font-style: italic; font-size: 13px;">
                                    Hidden (Clearance Required)
                                </div>
                            @endif
                        </div>

                        <div class="dts-im-meta-cluster">
                            <div class="dts-im-meta-item" title="Date Created">
                                <i class="fa-regular fa-calendar-check"></i>
                                <div>
                                    <span class="dts-im-meta-k">Created</span>
                                    <span class="dts-im-meta-v">{{ !empty($selectedTransaction->date_created) ? \Carbon\Carbon::parse($selectedTransaction->date_created)->format('M d, Y · h:i A') : 'N/A' }}</span>
                                </div>
                            </div>
                            <div class="dts-im-meta-item" title="Originating Office">
                                <i class="fa-solid fa-landmark"></i>
                                <div>
                                    <span class="dts-im-meta-k">Origin Office</span>
                                    <span class="dts-im-meta-v">{{ $selectedTransaction->originated_office_name ?? ($selectedTransaction->originated_from ?? 'N/A') }}</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ══ Scrollable Body ══ -->
                <div class="dts-im-body">
                    
                    <!-- Panel 1: Document Details & Subject -->
                    <div class="dts-im-card-panel">
                        <div class="dts-im-panel-header">
                            <div class="dts-im-panel-title">
                                <i class="fa-solid fa-align-left" style="color: #2563eb;"></i>
                                <span>Subject &amp; Core Information</span>
                            </div>
                            @if (!empty($selectedTransaction->classification))
                                <span style="background: #eff6ff; color: #1e40af; border: 1px solid #bfdbfe; font-size: 11px; font-weight: 700; padding: 2px 10px; border-radius: 12px; text-transform: uppercase;">
                                    {{ $selectedTransaction->classification }}
                                </span>
                            @endif
                        </div>

                        <!-- Subject / Particulars Box -->
                        @if ($editingAll)
                            <div style="margin-bottom: 14px;">
                                <label style="display: block; font-size: 11px; font-weight: 700; color: #475569; text-transform: uppercase; margin-bottom: 4px;">Subject / Particulars:</label>
                                <textarea class="receive-field-input" wire:model="particulars" style="min-height: 75px; max-height: 180px; width: 100%; border-radius: 8px; padding: 10px 12px; font-size: 13px; line-height: 1.5; resize: vertical;"></textarea>
                            </div>
                        @else
                            <div class="dts-im-subject-box">
                                <div style="font-size: 10.5px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 4px;">
                                    <i class="fa-regular fa-comment-dots" style="margin-right: 4px; color: #3b82f6;"></i> Subject / Particulars
                                </div>
                                <div>{{ $particulars ?: 'No subject or particulars provided.' }}</div>
                            </div>
                        @endif

                        <!-- Key Attributes Grid -->
                        <div class="dts-im-grid">
                            <!-- Flow Template -->
                            <div class="dts-im-tile">
                                <span class="dts-im-tile-k"><i class="fa-solid fa-diagram-project" style="color: #3b82f6;"></i> Flow Template</span>
                                @if ($editingAll)
                                    @php
                                        $availableFlows = DB::table('dts_transaction_flow')
                                            ->where('is_active', true)
                                            ->where('flow_name', 'not like', 'Flow for %')
                                            ->orWhere('flow_code', $transactionFlow)
                                            ->orderBy('flow_name', 'asc')
                                            ->get();
                                    @endphp
                                    <select class="receive-field-input" wire:model.live="transactionFlow" style="height: 36px; padding: 0 8px; border-radius: 6px; font-size: 12px;">
                                        @foreach ($availableFlows as $f)
                                            @php
                                                $fDisplay = null;
                                                if (!empty($f->referenced_flow)) {
                                                    if (preg_match('/^REF-(?:CUSTOM|PREDEFINED)-(\\d+)$/', $f->referenced_flow, $matches)) {
                                                        $rName = DB::table('dts_transaction_flow')->where('id', $matches[1])->value('flow_name');
                                                        if (!empty($rName) && !str_starts_with($rName, 'Flow for ') && !str_starts_with($rName, 'REF-')) {
                                                            $fDisplay = $rName;
                                                        }
                                                    } elseif (!str_starts_with($f->referenced_flow, 'REF-') && !str_starts_with($f->referenced_flow, 'FLOW-') && !str_starts_with($f->referenced_flow, 'Flow for ')) {
                                                        $fDisplay = $f->referenced_flow;
                                                    }
                                                }
                                                if (empty($fDisplay) && !empty($f->flow_name)) {
                                                    if (!str_starts_with($f->flow_name, 'Flow for ') && !str_starts_with($f->flow_name, 'REF-') && !str_starts_with($f->flow_name, 'FLOW-')) {
                                                        $fDisplay = $f->flow_name;
                                                    }
                                                }
                                                if (empty($fDisplay) || str_starts_with($fDisplay, 'REF-') || str_starts_with($fDisplay, 'FLOW-') || str_starts_with($fDisplay, 'Flow for ')) {
                                                    $fDisplay = !empty($selectedTransaction->classification)
                                                        ? ucfirst($selectedTransaction->classification)
                                                        : ucfirst($selectedTransaction->trans_type ?? 'Transaction');
                                                }
                                            @endphp
                                            <option value="{{ $f->flow_code }}">{{ $fDisplay }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    @php
                                        $flowRow = DB::table('dts_transaction_flow')->where('flow_code', $transactionFlow)->first();
                                        $flowName = null;
                                        if ($flowRow && !empty($flowRow->referenced_flow)) {
                                            if (preg_match('/^REF-(?:CUSTOM|PREDEFINED)-(\\d+)$/', $flowRow->referenced_flow, $matches)) {
                                                $rName = DB::table('dts_transaction_flow')->where('id', $matches[1])->value('flow_name');
                                                if (!empty($rName) && !str_starts_with($rName, 'Flow for ') && !str_starts_with($rName, 'REF-')) {
                                                    $flowName = $rName;
                                                }
                                            } elseif (!str_starts_with($flowRow->referenced_flow, 'REF-') && !str_starts_with($flowRow->referenced_flow, 'FLOW-') && !str_starts_with($flowRow->referenced_flow, 'Flow for ')) {
                                                $flowName = $flowRow->referenced_flow;
                                            }
                                        }
                                        if (empty($flowName) && $flowRow && !empty($flowRow->flow_name)) {
                                            if (!str_starts_with($flowRow->flow_name, 'Flow for ') && !str_starts_with($flowRow->flow_name, 'REF-') && !str_starts_with($flowRow->flow_name, 'FLOW-')) {
                                                $flowName = $flowRow->flow_name;
                                            }
                                        }
                                        if (empty($flowName)) {
                                            $attName = $this->attachedDocName ?? ($attachedDocName ?? '');
                                            if (!empty($attName)) {
                                                $flowName = $attName;
                                            }
                                        }
                                        if (empty($flowName) || str_starts_with($flowName, 'REF-') || str_starts_with($flowName, 'FLOW-') || str_starts_with($flowName, 'Flow for ')) {
                                            $flowName = !empty($selectedTransaction->classification)
                                                ? ucfirst($selectedTransaction->classification)
                                                : ucfirst($selectedTransaction->trans_type ?? 'Transaction');
                                        }
                                    @endphp
                                    <span class="dts-im-tile-v">{{ $flowName }}</span>
                                @endif
                            </div>

                            <!-- Current Station -->
                            <div class="dts-im-tile">
                                <span class="dts-im-tile-k"><i class="fa-solid fa-location-dot" style="color: #ef4444;"></i> Current Location</span>
                                <span class="dts-im-tile-v">
                                    <span class="dts-im-office-badge">{{ $selectedTransaction->current_office ?: 'N/A' }}</span>
                                    <span style="font-size: 11px; color: #64748b;">(Step {{ $selectedTransaction->sequence ?? 1 }})</span>
                                </span>
                            </div>

                            <!-- Classification -->
                            @php
                                $classDisplay = trim((string) ($classification ?: ($selectedTransaction->classification ?? '')));
                                $hasClassification = $classDisplay !== '' && strtoupper($classDisplay) !== 'N/A';
                            @endphp
                            @if ($editingAll || $hasClassification)
                            <div class="dts-im-tile">
                                <span class="dts-im-tile-k"><i class="fa-solid fa-tags" style="color: #8b5cf6;"></i> Classification</span>
                                @if ($editingAll)
                                    @php
                                        if (\Illuminate\Support\Facades\Schema::hasTable('dts_classifications')) {
                                            $availableClassifications = DB::table('dts_classifications')
                                                ->where('is_active', true)
                                                ->orderBy('classification_name', 'asc')
                                                ->get()
                                                ->map(fn ($c) => ['value' => $c->classification_name, 'label' => $c->classification_name])
                                                ->all();
                                        } else {
                                            $availableClassifications = [
                                                ['value' => 'simple', 'label' => 'Simple'],
                                                ['value' => 'complex', 'label' => 'Complex'],
                                                ['value' => 'highly_technical', 'label' => 'Highly Technical'],
                                            ];
                                        }
                                        $currentClassVal = trim((string) ($classification ?? ''));
                                        if ($currentClassVal !== '' && !collect($availableClassifications)->contains('value', $currentClassVal)) {
                                            $availableClassifications[] = ['value' => $currentClassVal, 'label' => ucwords(str_replace('_', ' ', $currentClassVal))];
                                        }
                                    @endphp
                                    <select class="receive-field-input" wire:model="classification" style="height: 36px; padding: 0 8px; border-radius: 6px; font-size: 12px;">
                                        <option value="">Select Classification...</option>
                                        @foreach ($availableClassifications as $c)
                                            <option value="{{ $c['value'] }}">{{ $c['label'] }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <span class="dts-im-tile-v">{{ $classDisplay ?: 'N/A' }}</span>
                                @endif
                            </div>
                            @endif

                            <!-- Action Needed -->
                            <div class="dts-im-tile">
                                <span class="dts-im-tile-k"><i class="fa-solid fa-clipboard-check" style="color: #10b981;"></i> Action Needed</span>
                                @if ($editingAll)
                                    @php
                                        $availableActionNeeded = \App\Services\DtsRoutingService::getActionOptionsQuery(true)->get();
                                    @endphp
                                    <select class="receive-field-input" wire:model="actionNeeded" style="height: 36px; padding: 0 8px; border-radius: 6px; font-size: 12px;">
                                        <option value="">Select Action Needed...</option>
                                        @foreach ($availableActionNeeded as $an)
                                            <option value="{{ $an->option_name }}">{{ $an->option_name }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <span class="dts-im-tile-v">{{ $actionNeeded ?: ($selectedTransaction->action_needed ?? 'N/A') }}</span>
                                @endif
                            </div>

                            <!-- Source Office (for External) -->
                            @if (($selectedTransaction->trans_type ?? '') === 'external' || !empty($selectedTransaction->source_office))
                                <div class="dts-im-tile">
                                    <span class="dts-im-tile-k"><i class="fa-solid fa-building-columns" style="color: #0284c7;"></i> Source Office</span>
                                    @if ($editingAll)
                                        @php
                                            $allSrcOffices = DB::table('dts_source_office')->where('is_active', true)->orderBy('s_office_name', 'asc')->get();
                                        @endphp
                                        <select class="receive-field-input" wire:model.live="sourceOffice" style="height: 36px; padding: 0 8px; border-radius: 6px; font-size: 12px;">
                                            <option value="">-- Select Source Office --</option>
                                            @foreach ($allSrcOffices as $so)
                                                <option value="{{ $so->s_office_code }}">{{ $so->s_office_name }}</option>
                                            @endforeach
                                        </select>
                                    @else
                                        <span class="dts-im-tile-v">{{ $selectedTransaction->source_office_name ?? ($selectedTransaction->source_office ?: 'N/A') }}</span>
                                    @endif
                                </div>
                            @endif

                            <!-- Applied Unit/Colleges (for Applications / Others) -->
                            @if (($selectedTransaction->trans_type ?? '') === 'others' || ($selectedTransaction->trans_type ?? '') === 'application-letters' || ($selectedTransaction->trans_type ?? '') === 'applications' || !empty($selectedTransaction->apply_to_office))
                                <div class="dts-im-tile">
                                    <span class="dts-im-tile-k"><i class="fa-solid fa-graduation-cap" style="color: #0284c7;"></i> Applied Unit/Colleges</span>
                                    @if ($editingAll)
                                        @php
                                            $allAppliedOffices = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('is_active', true)->orderBy('office_name', 'asc')->get();
                                        @endphp
                                        <select class="receive-field-input" wire:model.live="applyToOffice" style="height: 36px; padding: 0 8px; border-radius: 6px; font-size: 12px;">
                                            <option value="">-- Select Applied Unit/Office --</option>
                                            @foreach ($allAppliedOffices as $ao)
                                                <option value="{{ $ao->office_code }}">{{ $ao->office_name }} ({{ $ao->office_code }})</option>
                                            @endforeach
                                        </select>
                                    @else
                                        <span class="dts-im-tile-v">{{ $selectedTransaction->applied_office_name ?? ($selectedTransaction->apply_to_office ?: 'N/A') }}</span>
                                    @endif
                                </div>
                            @endif

                            <!-- Requestor Name -->
                            <div class="dts-im-tile">
                                <span class="dts-im-tile-k"><i class="fa-regular fa-user" style="color: #6366f1;"></i> Requestor Name</span>
                                @if ($editingAll)
                                    <input type="text" class="receive-field-input" wire:model="requestorName" style="height: 36px; padding: 0 8px; border-radius: 6px; font-size: 12px;">
                                @else
                                    <span class="dts-im-tile-v">{{ $requestorName ?: ($selectedTransaction->requestor_name ?? 'N/A') }}</span>
                                @endif
                            </div>

                            <!-- Requestor Position -->
                            @php
                                $posDisplay = trim((string) ($requestorPosition ?: ($selectedTransaction->requestor_label ?? '')));
                                $hasRequestorPosition = $posDisplay !== '' && strtoupper($posDisplay) !== 'N/A';
                            @endphp
                            @if ($editingAll || $hasRequestorPosition)
                            <div class="dts-im-tile">
                                <span class="dts-im-tile-k"><i class="fa-solid fa-id-badge" style="color: #6366f1;"></i> Requestor Position</span>
                                @if ($editingAll)
                                    <input type="text" class="receive-field-input" wire:model="requestorPosition" style="height: 36px; padding: 0 8px; border-radius: 6px; font-size: 12px;">
                                @else
                                    <span class="dts-im-tile-v">{{ $posDisplay ?: 'N/A' }}</span>
                                @endif
                            </div>
                            @endif

                            <!-- Email Access -->
                            @php
                                $hasEmailAccess = (!empty(trim($emailAccess ?? '')) && trim($emailAccess) !== 'N/A') || (!empty(trim($selectedTransaction->access_email ?? '')) && trim($selectedTransaction->access_email) !== 'N/A');
                            @endphp
                            @if ($editingAll || $hasEmailAccess)
                            <div class="dts-im-tile">
                                <span class="dts-im-tile-k"><i class="fa-regular fa-envelope" style="color: #0284c7;"></i> Email Access</span>
                                @if ($editingAll)
                                    <input type="email" class="receive-field-input" wire:model="emailAccess" style="height: 36px; padding: 0 8px; border-radius: 6px; font-size: 12px;">
                                @else
                                    <span class="dts-im-tile-v">{{ $emailAccess ?: ($selectedTransaction->access_email ?? 'N/A') }}</span>
                                @endif
                            </div>
                            @endif

                            <!-- Document Password -->
                            @php
                                $hasDocPassword = (!empty(trim($docPassword ?? '')) && !in_array(trim($docPassword), ['N/A', 'None'], true)) || (!empty(trim($selectedTransaction->document_password ?? '')) && !in_array(trim($selectedTransaction->document_password), ['N/A', 'None'], true));
                            @endphp
                            @if ($editingAll || $hasDocPassword)
                            <div class="dts-im-tile">
                                <span class="dts-im-tile-k"><i class="fa-solid fa-key" style="color: #f59e0b;"></i> Document Password</span>
                                @if ($editingAll)
                                    <input type="text" class="receive-field-input" wire:model="docPassword" style="height: 36px; padding: 0 8px; border-radius: 6px; font-size: 12px;">
                                @else
                                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 6px;">
                                        <span class="dts-im-tile-v font-mono" style="font-family: monospace;">
                                            {{ $showPassword ? ($docPassword ?: ($selectedTransaction->document_password ?? 'None')) : (!empty($docPassword) || !empty($selectedTransaction->document_password) ? '••••••••' : 'None') }}
                                        </span>
                                        @if (!empty($docPassword) || !empty($selectedTransaction->document_password))
                                            <button type="button" wire:click="$toggle('showPassword')" style="border: none; background: none; color: #64748b; cursor: pointer; font-size: 12px; padding: 0;" title="Toggle Password">
                                                <i class="fa-solid {{ $showPassword ? 'fa-eye-slash' : 'fa-eye' }}"></i>
                                            </button>
                                        @endif
                                    </div>
                                @endif
                            </div>
                            @endif


                            <!-- Attached Document -->
                            @if (!empty($selectedTransaction->doc_dir) || ($editingAll && $this->canUploadDocument()))
                            <div class="dts-im-tile" style="grid-column: span 2;">
                                <span class="dts-im-tile-k"><i class="fa-solid fa-paperclip" style="color: #0891b2;"></i> Attached Document</span>
                                @if (!empty($selectedTransaction->doc_dir))
                                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-top: 2px;">
                                        <div style="display: flex; align-items: center; gap: 6px; min-width: 0;">
                                            <i class="fa-solid fa-file-pdf" style="color: #dc2626; font-size: 16px;"></i>
                                            <span style="font-size: 12px; font-weight: 600; color: #0284c7; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                                {{ $attachedDocName ?: basename($selectedTransaction->doc_dir) }}
                                            </span>
                                        </div>
                                        <div style="display: flex; align-items: center; gap: 6px; flex-shrink: 0;">
                                            <button type="button" class="dts-im-btn" wire:click="openPdfPreviewModal" style="padding: 4px 10px; font-size: 11.5px; color: #0284c7; border-color: #bae6fd; background: #f0f9ff;">
                                                <i class="fa-solid fa-file-pdf"></i> Preview
                                            </button>
                                            @if ($this->canUploadDocument())
                                            <button type="button" class="dts-im-btn" wire:click="openViewFileModal" style="padding: 4px 10px; font-size: 11.5px;">
                                                <i class="fa-solid fa-gear"></i> Manage
                                            </button>
                                            @endif
                                        </div>
                                    </div>
                                @else
                                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-top: 2px;">
                                        <span style="font-size: 12px; color: #94a3b8; font-style: italic;">No document currently attached</span>
                                        @if ($this->canUploadDocument())
                                        <button type="button" class="dts-im-btn" wire:click="triggerUploadFileModal" style="padding: 4px 10px; font-size: 11.5px; color: #16a34a; border-color: #bbf7d0; background: #f0fdf4;">
                                            <i class="fa-solid fa-cloud-arrow-up"></i> Upload Document
                                        </button>
                                        @endif
                                    </div>
                                @endif
                            </div>
                            @endif
                        </div>
                    </div>

                    <!-- Panel 2: Routing Flow & Steps -->
                    <div class="dts-im-card-panel">
                        <div class="dts-im-panel-header">
                            <div class="dts-im-panel-title">
                                <i class="fa-solid fa-route" style="color: #2563eb;"></i>
                                <span>Routing Stations &amp; Audit Trail</span>
                            </div>
                            <!-- View Mode Tabs -->
                            <div class="dts-im-tabs">
                                <button type="button" class="dts-im-tab-btn {{ !$showCopyFurnished && $pathViewMode === 'table' ? 'active' : '' }}" wire:click="$set('pathViewMode', 'table'); $set('showCopyFurnished', false);">
                                    <i class="fa-solid fa-table-list"></i> Table View
                                </button>
                                <button type="button" class="dts-im-tab-btn {{ !$showCopyFurnished && $pathViewMode === 'timeline' ? 'active' : '' }}" wire:click="$set('pathViewMode', 'timeline'); $set('showCopyFurnished', false);">
                                    <i class="fa-solid fa-timeline"></i> Timeline View
                                </button>
                                <button type="button" class="dts-im-tab-btn {{ !$showCopyFurnished && $pathViewMode === 'logs' ? 'active' : '' }}" wire:click="$set('pathViewMode', 'logs'); $set('showCopyFurnished', false);">
                                    <i class="fa-solid fa-clock-rotate-left"></i> Audit Logs
                                </button>
                                <button type="button" class="dts-im-tab-btn {{ $showCopyFurnished ? 'active' : '' }}" wire:click="$set('showCopyFurnished', true)">
                                    <i class="fa-solid fa-copy"></i> Copy Furnished ({{ count($cfSelectedOffices) }})
                                </button>
                            </div>
                        </div>

                        <!-- Edit Flow Add-Office Toolbar -->
                        @if ($editingAll && !$showCopyFurnished)
                            <div style="display: flex; gap: 8px; align-items: center; margin-bottom: 14px; background: #eff6ff; padding: 10px 14px; border-radius: 8px; border: 1px solid #bfdbfe;">
                                <i class="fa-solid fa-plus-circle" style="color: #2563eb;"></i>
                                <span style="font-size: 12px; font-weight: 700; color: #1e40af; white-space: nowrap;">Add Station to Path:</span>
                                @php
                                    $allSystemOffices = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')
                                        ->where('is_active', true)
                                        ->whereNotIn('office_code', ['ORIGIN', '[H]'])
                                        ->orderBy('office_name', 'asc')
                                        ->get();
                                @endphp
                                <select class="receive-field-input" wire:model="selectedFlowOfficeToAdd" style="flex: 1; height: 34px; padding: 0 10px; border-radius: 6px; font-size: 12px; background: #ffffff;">
                                    <option value="">Select Office to Add...</option>
                                    <option value="ORIGIN">ORIGIN (Creator Office)</option>
                                    <option value="[H]"> [H] (Cluster Head Office)</option>
                                    @foreach ($allSystemOffices as $o)
                                        <option value="{{ $o->office_code }}">{{ $o->office_name }} ({{ $o->office_code }})</option>
                                    @endforeach
                                </select>
                                <button type="button" wire:click="addFlowOffice" class="dts-im-btn dts-im-btn-primary" style="height: 34px; font-size: 12px; padding: 0 14px;">
                                    Add Office
                                </button>
                            </div>
                        @endif

                        <!-- View 1: Copy Furnished -->
                        @if ($showCopyFurnished)
                            @if ($editingAll)
                                <div style="display: flex; gap: 8px; margin-bottom: 12px; align-items: center; background: #f8fafc; padding: 10px 14px; border-radius: 8px; border: 1px solid #e2e8f0;">
                                    <select class="receive-field-input" style="flex: 1; height: 34px; border-radius: 6px; padding: 0 10px; font-size: 12px;" wire:model="selectedCfOfficeToAdd">
                                        <option value="">-- Select Office to Add to Copy Furnished --</option>
                                        @foreach(DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('is_active', true)->whereNotIn('office_code', ['ORIGIN', '[H]'])->orderBy('office_name', 'asc')->get() as $off)
                                            <option value="{{ $off->office_code }}">{{ $off->office_name }} ({{ $off->office_code }})</option>
                                        @endforeach
                                    </select>
                                    <button type="button" class="dts-im-btn dts-im-btn-primary" wire:click="addCfOffice" style="height: 34px; font-size: 12px;">
                                        + Add Office
                                    </button>
                                </div>
                            @endif

                            <div class="dts-im-table-wrap">
                                <table class="dts-im-table">
                                    <thead>
                                        <tr>
                                            <th style="width: 50px; text-align: center;">#</th>
                                            <th style="width: 140px;">Office Code</th>
                                            <th>Office Name</th>
                                            @if ($editingAll)
                                                <th style="width: 100px; text-align: center;">Actions</th>
                                            @endif
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @php
                                            $cfOfficeDetails = collect($cfSelectedOffices)->map(function($code) {
                                                $off = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('office_code', $code)->first();
                                                return (object)[
                                                    'code' => $code,
                                                    'name' => $off ? $off->office_name : 'Unknown Office'
                                                ];
                                            });
                                        @endphp
                                        @forelse ($cfOfficeDetails as $index => $cf)
                                            <tr>
                                                <td style="text-align: center;">
                                                    <span class="dts-im-step-num">{{ $index + 1 }}</span>
                                                </td>
                                                <td>
                                                    <span class="dts-im-office-badge">{{ $cf->code }}</span>
                                                </td>
                                                <td style="font-weight: 600; color: #1e293b;">{{ $cf->name }}</td>
                                                @if ($editingAll)
                                                    <td style="text-align: center;">
                                                        <button type="button" class="dts-im-btn dts-im-btn-danger" wire:click="removeCfOffice('{{ $cf->code }}')" style="padding: 4px 10px; font-size: 11px;">
                                                            <i class="fa-solid fa-trash-can"></i> Remove
                                                        </button>
                                                    </td>
                                                @endif
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="{{ $editingAll ? 4 : 3 }}" style="padding: 24px; color: #94a3b8; font-style: italic; text-align: center;">
                                                    No copy furnished offices attached to this record.
                                                </td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>

                        <!-- View 2: Timeline View -->
                        @elseif ($pathViewMode === 'timeline')
                            <div style="width: 100%; overflow-x: auto; padding: 75px 35px 25px 35px; box-sizing: border-box; background: #ffffff; border-radius: 10px; border: 1px solid #e2e8f0; position: relative;">
                                <div style="display: flex; align-items: center; justify-content: {{ count($this->visiblePath) <= 1 ? 'center' : 'space-between' }}; width: 100%; min-width: max-content; padding: 0; position: relative;">
                                    @forelse ($this->visiblePath as $index => $step)
                                        @php
                                            $seqRank = (int) ($step->sequence_ranking ?? ($index + 1));
                                            $currentSeq = (int) ($selectedTransaction->sequence ?? 1);
                                            $isReceived = !is_null($step->date_in) || $selectedTransaction->status === 'completed';
                                            $isForwarded = !is_null($step->date_out) || $selectedTransaction->status === 'completed';
                                            $isCompleted = ($isReceived && $isForwarded) || ($seqRank < $currentSeq) || strtolower($selectedTransaction->status ?? '') === 'completed';

                                            $hasRevision = !empty($selectedTransaction->revision_requested_by_sequence) || strtolower($selectedTransaction->status ?? '') === 'revision';
                                            $revReqSeq = $selectedTransaction->revision_requested_by_sequence ?? null;
                                            $revType = $selectedTransaction->revision_resubmit_type ?? null;
                                            $isRevisionStep = false;
                                            if ($hasRevision) {
                                                if ($seqRank == 1 || ($revReqSeq && $seqRank == $revReqSeq)) {
                                                    $isRevisionStep = true;
                                                } elseif ($revType === 'start' && $revReqSeq && $seqRank > 1 && $seqRank < $revReqSeq) {
                                                    $isRevisionStep = true;
                                                }
                                            }

                                            $isCurrentStation = ($seqRank == $selectedTransaction->sequence) && strtolower($selectedTransaction->status ?? '') !== 'completed';
                                            $isCurrentOffice = $isCurrentStation && !is_null($step->date_in) && is_null($step->date_out);
                                            $isInTransitToThisOffice = $isCurrentStation && is_null($step->date_in);
                                            $isHubStep = ($step->office_code === '[HUB]' || !empty($step->is_hub));
                                            $isOnHubArea = $isHubStep && ($isCurrentStation || $selectedTransaction->current_office === '[HUB]' || (!is_null($step->date_in) && is_null($step->date_out)));

                                            if ($isRevisionStep && $isCurrentStation) {
                                                $dotBg = '#dc2626';
                                                $dotBorder = '#ffffff';
                                                $dotColor = '#ffffff';
                                                $lineColor = ($revReqSeq && $seqRank < $revReqSeq) ? '#fca5a5' : '#e2e8f0';
                                                $labelColor = '#dc2626';
                                                $boxShadow = '0 0 0 4px rgba(239, 68, 68, 0.38), 0 2px 6px rgba(0,0,0,0.15)';
                                                $iconHtml = '<span style="font-size: 13px; font-weight: 700; color: #ffffff;">' . $seqRank . '</span>';
                                            } elseif ($isRevisionStep) {
                                                $dotBg = '#ef4444';
                                                $dotBorder = '#ffffff';
                                                $dotColor = '#ffffff';
                                                $lineColor = ($revReqSeq && $seqRank < $revReqSeq) ? '#fca5a5' : '#e2e8f0';
                                                $labelColor = '#dc2626';
                                                $boxShadow = '0 0 0 4px rgba(239, 68, 68, 0.35), 0 2px 6px rgba(0,0,0,0.15)';
                                                $iconHtml = '<i class="fa-solid fa-rotate-left" style="font-size: 12px; color: #fff;"></i>';
                                            } elseif ($isCompleted) {
                                                $dotBg = '#10b981';
                                                $dotBorder = '#ffffff';
                                                $dotColor = '#ffffff';
                                                $lineColor = '#10b981';
                                                $labelColor = '#059669';
                                                $boxShadow = '0 2px 6px rgba(16, 185, 129, 0.25)';
                                                $iconHtml = '<i class="fa-solid fa-check" style="font-size: 13px; color: #fff;"></i>';
                                            } elseif ($isCurrentOffice) {
                                                $dotBg = '#2563eb';
                                                $dotBorder = '#ffffff';
                                                $dotColor = '#ffffff';
                                                $lineColor = '#cbd5e1';
                                                $labelColor = '#1d4ed8';
                                                $boxShadow = '0 0 0 4px rgba(37, 99, 235, 0.35), 0 2px 6px rgba(0,0,0,0.15)';
                                                $iconHtml = '<i class="fa-solid fa-check" style="font-size: 13px; color: #fff;"></i>';
                                            } elseif ($isCurrentStation) {
                                                $dotBg = '#f59e0b';
                                                $dotBorder = '#ffffff';
                                                $dotColor = '#ffffff';
                                                $lineColor = '#cbd5e1';
                                                $labelColor = '#d97706';
                                                $boxShadow = '0 0 0 4px rgba(245, 158, 11, 0.4), 0 2px 6px rgba(0,0,0,0.15)';
                                                $iconHtml = '<span style="font-size: 13px; font-weight: 700; color: #ffffff;">' . $seqRank . '</span>';
                                            } elseif ($isOnHubArea) {
                                                $dotBg = '#3b82f6';
                                                $dotBorder = '#ffffff';
                                                $dotColor = '#ffffff';
                                                $lineColor = '#3b82f6';
                                                $labelColor = '#2563eb';
                                                $boxShadow = '0 0 0 4px rgba(59, 130, 246, 0.35), 0 2px 6px rgba(0,0,0,0.15)';
                                                $iconHtml = '<i class="fa-solid fa-arrows-split-up-and-left" style="font-size: 13px; color: #fff;"></i>';
                                            } else {
                                                $dotBg = '#cbd5e1';
                                                $dotBorder = '#ffffff';
                                                $dotColor = '#475569';
                                                $lineColor = '#e2e8f0';
                                                $labelColor = '#64748b';
                                                $boxShadow = '0 1px 3px rgba(0,0,0,0.1)';
                                                $iconHtml = '<span style="font-size: 12px; font-weight: 700; color: #475569;">' . $seqRank . '</span>';
                                            }
                                        @endphp

                                        <div class="dts-timeline-node-wrapper">
                                            <!-- Dot -->
                                            <div class="dts-timeline-node-dot" style="width: 32px; height: 32px; border-radius: 50%; background: {{ $dotBg }}; border: 2px solid {{ $dotBorder }}; display: flex; align-items: center; justify-content: center; z-index: 2; box-shadow: {{ $boxShadow }}; cursor: pointer; position: relative;">
                                                {!! $iconHtml !!}
                                                @if ($isCurrentStation || $isOnHubArea)
                                                    <div style="position: absolute; inset: -5px; border-radius: 50%; border: 2px solid {{ ($isCurrentStation && $isRevisionStep) ? '#ef4444' : ($isCurrentOffice ? '#3b82f6' : (($isCurrentStation && !$isRevisionStep) ? '#f59e0b' : '#3b82f6')) }}; animation: ping 1.5s cubic-bezier(0, 0, 0.2, 1) infinite; opacity: 0.75; pointer-events: none;"></div>
                                                @endif
                                            </div>

                                            <!-- Label -->
                                            <div style="margin-top: 8px; text-align: center; max-width: 90px;">
                                                <div style="font-size: 11.5px; font-weight: 700; color: {{ $labelColor }}; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                                    {{ $step->office_code }}
                                                </div>
                                                <div style="font-size: 10px; color: {{ $isCurrentStation ? ($isRevisionStep ? '#dc2626' : ($isCurrentOffice ? '#1d4ed8' : '#b45309')) : '#64748b' }}; font-weight: {{ $isCurrentStation ? '700' : '500' }};">
                                                    Step {{ $seqRank }}
                                                </div>
                                            </div>

                                            <!-- Tooltip -->
                                            <div class="dts-node-tooltip">
                                                <div style="font-weight: 700; color: #93c5fd; margin-bottom: 2px; font-size: 11.5px;">
                                                    {{ $step->office_code }} - {{ $step->office_name }}
                                                </div>
                                                <div style="color: #cbd5e1; margin-bottom: 4px; font-size: 10.5px;">
                                                    Action: <span style="color: #fff; font-weight: 600;">{{ $step->action_needed ?: 'None' }}</span>
                                                </div>
                                                <div style="border-top: 1px solid rgba(255,255,255,0.15); padding-top: 4px; margin-top: 4px; font-size: 10px; color: #94a3b8;">
                                                    <div>In: {{ $step->date_in ? \Carbon\Carbon::parse($step->date_in)->format('M d, g:i A') : 'Pending' }}</div>
                                                    <div>Out: {{ $step->date_out ? \Carbon\Carbon::parse($step->date_out)->format('M d, g:i A') : 'Pending' }}</div>
                                                    @if(!empty($step->receiver_name) && $step->receiver_name !== '—')
                                                        <div style="margin-top: 2px; color: #86efac;">Recv: {{ $step->receiver_name }}</div>
                                                    @endif
                                                </div>
                                            </div>
                                        </div>

                                        @if (!$loop->last)
                                            <div style="flex: 1; height: 3px; background: {{ $lineColor }}; min-width: 40px; margin: 0 4px; align-self: flex-start; margin-top: 15px; z-index: 1;"></div>
                                        @endif
                                    @empty
                                        <div style="color: #94a3b8; font-style: italic; font-size: 13px;">No timeline stations available.</div>
                                    @endforelse
                                </div>
                            </div>

                        <!-- View 2b: Audit Logs -->
                        @elseif ($pathViewMode === 'logs')
                            <x-dts.audit-logs-table :transaction-id="$selectedTransaction->transaction_id ?? $selectedTransactionId" />

                        <!-- View 3: Table View -->
                        @else
                            <div class="dts-im-table-wrap">
                                <table class="dts-im-table">
                                    <thead>
                                        <tr>
                                            <th style="width: 45px; text-align: center;">Seq</th>
                                            <th style="width: 200px;">Station / Office</th>
                                            <th style="width: 140px;">Date In / Receiver</th>
                                            <th style="width: 140px;">Date Out / Forwarder</th>
                                            <th style="width: 110px;">
                                                <div>Receiving Time</div>
                                                <div style="font-size: 10px; font-weight: normal; color: #64748b; text-transform: none;">Forward &rarr; Received</div>
                                            </th>
                                            <th style="width: 110px;">
                                                <div>Processing Time</div>
                                                <div style="font-size: 10px; font-weight: normal; color: #64748b; text-transform: none;">Received &rarr; Forward</div>
                                            </th>
                                            <th style="width: 150px;">Action Taken</th>
                                            <th>Notes / Remarks</th>
                                            @if ($editingAll)
                                                <th style="width: 110px; text-align: center;">Actions</th>
                                            @endif
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($this->fullFlowPath as $index => $step)
                                            @php
                                                $isCurrentStep = !empty($step->is_active_step) && !is_null($step->date_in) && is_null($step->date_out);
                                                $isPassedStep = !is_null($step->date_out);
                                            @endphp
                                            <tr style="{{ $isCurrentStep ? 'background: #f0fdf4;' : '' }}">
                                                <td style="text-align: center;">
                                                    <span class="dts-im-step-num" style="{{ $isCurrentStep ? 'background: #22c55e; color: #ffffff;' : '' }}">
                                                        {{ $step->sequence_ranking ?? ($index + 1) }}
                                                    </span>
                                                </td>
                                                <td>
                                                    <div style="display: flex; align-items: center; gap: 4px; flex-wrap: wrap;">
                                                        <span class="dts-im-office-badge">{{ $step->office_code }}</span>
                                                        <span style="font-weight: 600; color: #1e293b;">{{ $step->office_name }}</span>
                                                    </div>
                                                    @if ($isCurrentStep)
                                                        <span style="display: inline-flex; align-items: center; gap: 4px; background: #dcfce7; color: #166534; font-size: 10px; font-weight: 700; padding: 1px 6px; border-radius: 4px; margin-top: 4px;">
                                                            <i class="fa-solid fa-arrows-spin fa-spin"></i> Active Station
                                                        </span>
                                                    @endif
                                                </td>
                                                <td style="white-space: nowrap;">
                                                    <div style="font-weight: 600; color: #1e293b; font-size: 12px;">
                                                        {{ $step->date_in ? \Carbon\Carbon::parse($step->date_in)->format('M d, Y · h:i A') : 'N/A' }}
                                                    </div>
                                                    @if (!empty($step->receiver_name) && $step->receiver_name !== '—')
                                                        <div class="dts-im-user-badge">
                                                            <i class="fa-solid fa-user-check" style="color: #10b981; font-size: 11px;"></i>
                                                            <span>{{ $step->receiver_name }}</span>
                                                        </div>
                                                    @endif
                                                </td>
                                                <td style="white-space: nowrap;">
                                                    <div style="font-weight: 600; color: #1e293b; font-size: 12px;">
                                                        {{ $step->date_out ? \Carbon\Carbon::parse($step->date_out)->format('M d, Y · h:i A') : ($step->date_in ? 'Pending' : 'N/A') }}
                                                    </div>
                                                    @if (!empty($step->forwarder_name) && $step->forwarder_name !== '—')
                                                        <div class="dts-im-user-badge">
                                                            <i class="fa-solid fa-paper-plane" style="color: #3b82f6; font-size: 11px;"></i>
                                                            <span>{{ $step->forwarder_name }}</span>
                                                        </div>
                                                    @endif
                                                </td>
                                                <td>
                                                    @if (!empty($step->total_time_received) && $step->total_time_received !== '-')
                                                        <span class="dts-im-duration-pill">
                                                            <i class="fa-regular fa-clock" style="color: #0284c7;"></i>
                                                            {{ $step->total_time_received }}
                                                        </span>
                                                    @else
                                                        <span style="color: #94a3b8;">-</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    @if (!empty($step->total_time_completed) && $step->total_time_completed !== '-')
                                                        <span class="dts-im-duration-pill">
                                                            <i class="fa-regular fa-clock" style="color: #0284c7;"></i>
                                                            {{ $step->total_time_completed }}
                                                        </span>
                                                    @else
                                                        <span style="color: #94a3b8;">-</span>
                                                    @endif
                                                </td>
                                                <td>
                                                    @if (!empty($step->is_active_step) && is_null($step->date_out) && !in_array($selectedTransaction->status, ['completed', 'cancelled']))
                                                        <select wire:model.live="activeAction" style="padding: 4px 8px; border: 1.5px solid #3b82f6; border-radius: 6px; font-size: 12px; font-weight: 600; background: #eff6ff; color: #1e40af;">
                                                            @foreach($this->actionOptions as $opt)
                                                                <option value="{{ $opt }}">{{ $opt }}</option>
                                                            @endforeach
                                                        </select>
                                                        @if ($activeAction === 'To be Forwarded to')
                                                            <div style="margin-top: 6px;">
                                                                <select wire:model.live="forwardToOfficeCode" style="width: 100%; padding: 4px 8px; border: 1.5px solid #3b82f6; border-radius: 6px; font-size: 11px; font-weight: 600; background: #ffffff; color: #1e40af;">
                                                                    <option value="">-- Target Office --</option>
                                                                    @foreach($this->availableTargetOffices as $availOff)
                                                                        <option value="{{ $availOff->office_code }}">{{ $availOff->office_code }} - {{ $availOff->office_name }}</option>
                                                                    @endforeach
                                                                </select>

                                                                @if($forwardToOfficeCode === '[HUB]')
                                                                    <div style="margin-top: 6px; padding: 6px; background: #f8fafc; border: 1.5px dashed #3b82f6; border-radius: 6px; text-align: left;">
                                                                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 4px;">
                                                                            <button type="button" 
                                                                                    wire:click="openForwardHubModal" 
                                                                                    style="background: #2563eb; color: #ffffff; border: none; border-radius: 5px; padding: 3px 8px; font-size: 11px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 5px;">
                                                                                <i class="fa-solid fa-plus-circle"></i> Office Hub [ {{ in_array('ALL', $forwardHubOffices) ? 'ALL' : count($forwardHubOffices) }} selected ]
                                                                            </button>
                                                                        </div>
                                                                        @if(empty($forwardHubOffices))
                                                                            <div style="font-size: 11px; color: #dc2626; font-style: italic;">
                                                                                ⚠️ Select Hub offices
                                                                            </div>
                                                                        @else
                                                                            <div style="display: flex; flex-wrap: wrap; gap: 4px; max-height: 80px; overflow-y: auto;">
                                                                                @if(in_array('ALL', $forwardHubOffices))
                                                                                    <span style="display: inline-flex; align-items: center; gap: 4px; background: #dbeafe; color: #1e40af; border: 1px solid #bfdbfe; padding: 2px 6px; border-radius: 4px; font-size: 10.5px; font-weight: 700;">
                                                                                        ALL OFFICES
                                                                                        <button type="button" wire:click="clearForwardHubOffices" style="background: none; border: none; color: #dc2626; cursor: pointer; font-size: 11px; line-height: 1; padding: 0;">&times;</button>
                                                                                    </span>
                                                                                @else
                                                                                    @foreach($forwardHubOffices as $idx => $fCode)
                                                                                        <span style="display: inline-flex; align-items: center; gap: 4px; background: #ffffff; color: #0f172a; border: 1px solid #cbd5e1; padding: 2px 6px; border-radius: 4px; font-size: 10.5px; font-weight: 600;">
                                                                                            <strong>{{ $fCode }}</strong>
                                                                                            <button type="button" wire:click="removeForwardHubOffice({{ $idx }})" style="background: none; border: none; color: #dc2626; cursor: pointer; font-size: 11px; line-height: 1; padding: 0;">&times;</button>
                                                                                        </span>
                                                                                    @endforeach
                                                                                @endif
                                                                            </div>
                                                                        @endif
                                                                    </div>
                                                                @endif
                                                            </div>
                                                        @endif
                                                    @else
                                                        @if ($selectedTransaction->status === 'completed' || !is_null($step->date_out))
                                                            <span style="background: #dcfce7; color: #166534; border: 1px solid #86efac; padding: 3px 8px; border-radius: 12px; font-size: 11px; font-weight: 700; display: inline-flex; align-items: center; gap: 4px;">
                                                                <i class="fa-solid fa-check"></i> {{ $step->action_needed ?: 'Finished' }}
                                                            </span>
                                                        @else
                                                            <span style="background: #f1f5f9; color: #64748b; border: 1px solid #cbd5e1; padding: 3px 8px; border-radius: 12px; font-size: 11px; font-weight: 600; display: inline-flex; align-items: center;">
                                                                {{ $step->action_needed ?: ($step->date_in ? 'Ongoing' : 'Pending') }}
                                                            </span>
                                                        @endif
                                                    @endif
                                                </td>
                                                <td>
                                                    @if (!empty($step->is_active_step) && is_null($step->date_out) && !in_array($selectedTransaction->status, ['completed', 'cancelled']))
                                                        <input type="text" wire:model="activeNotes" class="receive-field-input" placeholder="Type notes here..." style="font-size: 12px; height: 30px; padding: 0 8px;">
                                                    @else
                                                        <span style="font-size: 12px; color: {{ $step->note ? '#334155' : '#94a3b8' }};">
                                                            {{ $step->note ?: '-' }}
                                                        </span>
                                                    @endif
                                                </td>
                                                @if ($editingAll)
                                                    <td style="text-align: center; white-space: nowrap;">
                                                        @if (!($step->is_locked ?? false))
                                                            <div style="display: inline-flex; gap: 4px;">
                                                                <button type="button" wire:click="moveFlowOfficeUp({{ $index }})" {{ $index === 0 || ($flowOffices[$index - 1]['is_locked'] ?? false) ? 'disabled' : '' }} style="border: none; background: #f1f5f9; color: {{ $index === 0 || ($flowOffices[$index - 1]['is_locked'] ?? false) ? '#cbd5e1' : '#475569' }}; padding: 5px 8px; border-radius: 4px; font-size: 11px; cursor: {{ $index === 0 || ($flowOffices[$index - 1]['is_locked'] ?? false) ? 'not-allowed' : 'pointer' }}; font-weight: bold;" title="Move Up">
                                                                    <i class="fa-solid fa-arrow-up"></i>
                                                                </button>
                                                                <button type="button" wire:click="moveFlowOfficeDown({{ $index }})" {{ $index === count($flowOffices) - 1 || ($flowOffices[$index + 1]['is_locked'] ?? false) ? 'disabled' : '' }} style="border: none; background: #f1f5f9; color: {{ $index === count($flowOffices) - 1 || ($flowOffices[$index + 1]['is_locked'] ?? false) ? '#cbd5e1' : '#475569' }}; padding: 5px 8px; border-radius: 4px; font-size: 11px; cursor: {{ $index === count($flowOffices) - 1 || ($flowOffices[$index + 1]['is_locked'] ?? false) ? 'not-allowed' : 'pointer' }}; font-weight: bold;" title="Move Down">
                                                                    <i class="fa-solid fa-arrow-down"></i>
                                                                </button>
                                                                <button type="button" wire:click="removeFlowOffice({{ $index }})" style="border: none; background: #fee2e2; color: #dc2626; padding: 5px 8px; border-radius: 4px; font-size: 11px; cursor: pointer; font-weight: bold;" title="Remove Office">
                                                                    <i class="fa-solid fa-trash-can"></i>
                                                                </button>
                                                            </div>
                                                        @else
                                                            <span style="font-size: 11px; color: #94a3b8; font-style: italic;"><i class="fa-solid fa-lock" style="margin-right: 3px;"></i> Locked</span>
                                                        @endif
                                                    </td>
                                                @endif
                                            </tr>
                                        @empty
                                            <tr>
                                                <td colspan="{{ $editingAll ? 8 : 7 }}" style="padding: 24px; color: #94a3b8; font-style: italic; text-align: center;">No transaction routing paths listed.</td>
                                            </tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>

                </div>

                <!-- ══ Docked Action Toolbar Footer ══ -->
                <div class="dts-im-footer">
                    <!-- Left Utility Group -->
                    <div class="dts-im-footer-group">
                        <button type="button" class="dts-im-btn" onclick="openQrViewModal('{{ $selectedTransaction->qr_code ?? '' }}')">
                            <i class="fa-solid fa-qrcode" style="color: #0284c7;"></i>
                            <span>View QR</span>
                        </button>

                        @if (!empty($selectedTransaction->doc_dir))
                            <button type="button" class="dts-im-btn" wire:click="openPdfPreviewModal">
                                <i class="fa-solid fa-file-pdf" style="color: #dc2626;"></i>
                                <span>View Document</span>
                            </button>
                        @endif
                    </div>

                    <!-- Right Controls Group -->
                    <div class="dts-im-footer-group">
                        <!-- Operational Forward / Complete -->
                        @php
                            $allowManualComplete = \DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings')->where('key', 'dts_allow_manual_completion_button')->value('value') === 'true';
                            $effectiveCurrentOffice = ($selectedTransaction->current_office === 'ORIGIN') ? $selectedTransaction->originated_from : $selectedTransaction->current_office;
                            $isUserOffice = ($effectiveCurrentOffice === auth()->user()?->details?->office?->office_code);
                        @endphp
                        @php
                            $isReceivedState = $this->isTransactionReceived();
                        @endphp
                        @if ($isUserOffice && !in_array($selectedTransaction->status, ['completed', 'cancelled']))
                            @if (!$isReceivedState)
                                <button type="button" class="dts-im-btn" wire:click="receiveTransaction" style="background: #059669 !important; color: #ffffff !important; border-color: #059669 !important;">
                                    <i class="fa-solid fa-inbox"></i>
                                    <span>Receive Document</span>
                                </button>
                            @elseif ($this->isLastStep() && $activeAction !== 'To be Forwarded to')
                                @if ($allowManualComplete)
                                    <button type="button" class="dts-im-btn dts-im-btn-success" wire:click="triggerCompletionConfirm">
                                        <i class="fa-solid fa-check"></i>
                                        <span>Complete Transaction</span>
                                    </button>
                                @endif
                            @elseif ($allowManualComplete)
                                @php
                                    $listActionLower = strtolower(trim($activeAction));
                                    $listIsApprovalFlow = in_array($listActionLower, [
                                        'for approval', 
                                        'for endorsement', 
                                        'for recomendation', 
                                        'for recommendation', 
                                        'for signature'
                                    ]);
                                    $listIsRevision = in_array($listActionLower, [
                                        'for revision', 
                                        'returned for revision'
                                    ]);
                                    $listIsToBeForwarded = ($listActionLower === 'to be forwarded to');

                                    if ($listIsRevision) {
                                        $listBtnLabel = 'Return for Revision';
                                        $listBtnBg = '#dc2626';
                                        $listBtnIcon = 'fa-arrow-rotate-left';
                                    } elseif ($this->isLastStep()) {
                                        $listBtnLabel = 'Complete Transaction';
                                        $listBtnBg = '#059669';
                                        $listBtnIcon = 'fa-check';
                                    } elseif ($listIsToBeForwarded) {
                                        $listBtnLabel = 'Proceed Action';
                                        $listBtnBg = '#2563eb';
                                        $listBtnIcon = 'fa-paper-plane';
                                    } elseif ($listIsApprovalFlow) {
                                        $listBtnLabel = 'Proceed Forward';
                                        $listBtnBg = '#16a34a';
                                        $listBtnIcon = 'fa-paper-plane';
                                    } else {
                                        $listBtnLabel = 'Forward to Office';
                                        $listBtnBg = '#16a34a';
                                        $listBtnIcon = 'fa-paper-plane';
                                    }
                                @endphp
                                <button type="button" class="dts-im-btn" wire:click="completeTransaction" style="background: {{ $listBtnBg }} !important; color: #ffffff !important; border-color: {{ $listBtnBg }} !important;">
                                    <i class="fa-solid {{ $listBtnIcon }}"></i>
                                    <span>{{ $listBtnLabel }}</span>
                                </button>
                            @endif
                        @endif

                        <!-- Revert Unreceived Forward / Return for Cancellation / Cancel -->
                        @if (\App\Services\DtsCancellationService::canCancel($selectedTransaction))
                            <button type="button" class="dts-im-btn" x-on:click="$dispatch('open-dts-cancel-modal', { mode: 'cancel', transactionId: @js($selectedTransaction->transaction_id ?? ''), controlNumber: @js($selectedTransaction->control_number ?? ''), originOffice: @js($selectedTransaction->originated_office_name ?? ($selectedTransaction->originated_from ?? '')) })" style="background: rgba(220, 38, 38, 0.25) !important; color: #991b1b !important; border-color: rgba(220, 38, 38, 0.35) !important;" title="Permanently cancel this transaction">
                                <i class="fa-solid fa-ban"></i>
                                <span>Cancel Transaction?</span>
                            </button>
                        @endif

                        @if (\App\Services\DtsCancellationService::canRevertForward($selectedTransaction))
                            <button type="button" class="dts-im-btn" x-on:click="$dispatch('open-dts-cancel-modal', { mode: 'revert', transactionId: @js($selectedTransaction->transaction_id ?? ''), controlNumber: @js($selectedTransaction->control_number ?? ''), originOffice: @js($selectedTransaction->originated_office_name ?? ($selectedTransaction->originated_from ?? '')) })" style="color: #b45309; border-color: #fcd34d; background: #fffbeb;" title="Revert forward action back to your Received Transactions (destination office has not received it yet)">
                                <i class="fa-solid fa-rotate-left"></i>
                                <span>Revert</span>
                            </button>
                        @endif

                        @if (\App\Services\DtsCancellationService::canReturnForCancellation($selectedTransaction))
                            <button type="button" class="dts-im-btn" x-on:click="$dispatch('open-dts-cancel-modal', { mode: 'return_for_cancel', transactionId: @js($selectedTransaction->transaction_id ?? ''), controlNumber: @js($selectedTransaction->control_number ?? ''), originOffice: @js($selectedTransaction->originated_office_name ?? ($selectedTransaction->originated_from ?? '')) })" style="color: #b45309; border-color: #fcd34d; background: #fffbeb;" title="Return this transaction to its originating office so they can cancel it from Received Transactions">
                                <i class="fa-solid fa-arrow-rotate-left"></i>
                                <span>Return for Cancellation</span>
                            </button>
                        @endif

                        <!-- Restore / Reopen to Active -->
                        @if ($selectedTransaction->status === 'completed' || ($selectedTransaction->current_office === 'ORIGIN' && $selectedTransaction->status !== 'cancelled'))
                            <button type="button" class="dts-im-btn" wire:click="reopenTransaction" style="color: #ea580c; border-color: #fdba74;" title="Restore this record back to Active">
                                <i class="fa-solid fa-arrow-rotate-left"></i>
                                <span>Restore to Active</span>
                            </button>
                        @endif

                        <!-- Edit / Save Toggle -->
                        <!-- Share Transaction via Chatify -->
                        @if (\App\Services\DtsChatShareService::isChatifyActive())
                            <button
                                type="button"
                                class="dts-im-btn"
                                x-on:click="$dispatch('open-dts-share-modal', { transactionId: @js($selectedTransaction->transaction_id ?? ''), controlNumber: @js($selectedTransaction->control_number ?? ''), subject: @js($selectedTransaction->subject ?? '') })"
                                title="Share transaction link via Chatify"
                            >
                                <i class="fa-solid fa-share"></i>
                                <span>Share</span>
                            </button>
                        @endif

                        @php
                            $perms = auth()->user()?->permissions;
                            $isIssuanceModal = ($selectedTransaction->trans_type ?? '') === 'issuances';
                            $canCtrlModModal = $isIssuanceModal ? ($perms?->can_dts_modify_issuance_control_no ?? false) : ($perms?->can_dts_modify_control_no ?? false);
                            $canListModify = $perms && ($perms->is_sadm || ($perms->can_dts_list_modify_transaction ?? false) || ($perms->can_dts_modify_transaction ?? false) || $canCtrlModModal);
                            $canEditMetadata = (bool) $canListModify;
                        @endphp
                        @if ($canEditMetadata && $selectedTransaction->status !== 'cancelled')
                            @if ($editingAll)
                                <button type="button" class="dts-im-btn dts-im-btn-success" wire:click="saveMetadataOnly">
                                    <i class="fa-solid fa-floppy-disk"></i>
                                    <span>Save Changes</span>
                                </button>
                                <button type="button" class="dts-im-btn" wire:click="toggleEditAll">
                                    <span>Cancel</span>
                                </button>
                            @else
                                <button type="button" class="dts-im-btn" wire:click="toggleEditAll">
                                    <i class="fa-solid fa-pen-to-square"></i>
                                    <span>Edit Info</span>
                                </button>
                            @endif
                        @endif

                        <!-- Close Modal Button -->
                        <button type="button" class="dts-im-btn" x-on:click="open = false; $wire.closeTransaction();">
                            Close
                        </button>
                    </div>
                </div>

            </div>
        </div>
    @endif

    
    <!-- Revision Resubmission Path Selection Re-Confirmation Modal -->
    <x-dts.revision-resubmit-modal
        :show="$showRevisionResubmitModal"
        mode="confirm"
        :target="$resubmitTarget"
        :requestorSequence="$selectedTransaction?->revision_requested_by_sequence ?? null"
        :requestorOffice="$selectedTransaction?->revision_requested_by_office ?? null"
        :controlNumber="$selectedTransaction?->control_number ?? ''"
        wireClose="closeRevisionResubmitModal"
        wireConfirm="confirmRevisionResubmit"
    />

    <!-- Delete / Return-for-Cancellation / Cancel Transaction Modal (0ms Client-Side Alpine) -->
    <x-dts.cancel-transaction-modal wireConfirm="confirmCancelAction" />

    <!-- Complete Transaction Confirmation Popout Modal -->
    @if ($showCompletionConfirmModal)
        <div style="position: fixed; inset: 0; z-index: 9999; background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(4px); display: flex; align-items: center; justify-content: center; padding: 16px;">
            <div style="background: #ffffff; width: 100%; max-width: 440px; border-radius: 16px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1), 0 8px 10px -6px rgba(0,0,0,0.1); overflow: hidden; font-family: 'Inter', sans-serif; animation: fadeIn 0.2s ease-out;">
                
                <!-- Modal Header -->
                <div style="padding: 20px 24px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: space-between;">
                    <div style="display: flex; align-items: center; gap: 12px;">
                        <div style="width: 40px; height: 40px; border-radius: 10px; background: #dcfce7; color: #15803d; display: flex; align-items: center; justify-content: center; font-size: 18px;">
                            <i class="fa-solid fa-circle-check"></i>
                        </div>
                        <div>
                            <h3 style="margin: 0; font-size: 16px; font-weight: 700; color: #0f172a;">Complete Transaction</h3>
                            <span style="font-size: 12px; color: #64748b;">Final step verification</span>
                        </div>
                    </div>
                    <button type="button" wire:click="cancelCompletionConfirm" style="background: none; border: none; font-size: 20px; color: #94a3b8; cursor: pointer; border-radius: 50%; width: 32px; height: 32px; display: flex; align-items: center; justify-content: center;" onmouseover="this.style.background='#e2e8f0'" onmouseout="this.style.background='transparent'">&times;</button>
                </div>

                <!-- Modal Body -->
                <div style="padding: 24px; font-family: Roboto, sans-serif;">
                    <p style="margin: 0 0 14px 0; font-size: 14px; font-weight: 600; color: #1e293b; line-height: 1.5;">
                        Are you sure you want to complete this transaction?
                    </p>

                    @php
                        $hasUploadedFile = !empty($selectedTransaction->doc_dir) || !empty($selectedTransaction->copy_filled_id);
                    @endphp

                    @if (!$hasUploadedFile)
                        <div style="background: #fffbeb; border: 1.5px solid #f59e0b; border-radius: 10px; padding: 12px 14px; color: #b45309; font-size: 13px; margin-bottom: 16px; display: flex; align-items: center; gap: 10px;">
                            <i class="fa-solid fa-triangle-exclamation" style="font-size: 16px; color: #d97706; flex-shrink: 0;"></i>
                            <span>This document still has no upload file bind to it.</span>
                        </div>
                    @else
                        <div style="background: #f0fdf4; border: 1.5px solid #22c55e; border-radius: 10px; padding: 12px 14px; color: #15803d; font-size: 13px; margin-bottom: 16px; display: flex; align-items: center; gap: 10px;">
                            <i class="fa-solid fa-circle-check" style="font-size: 16px; color: #16a34a; flex-shrink: 0;"></i>
                            <span>Circulated document file is attached and bound.</span>
                        </div>
                    @endif

                    @if ($selectedTransaction)
                        <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 12px 16px; font-size: 12.5px; color: #475569;">
                            <div style="margin-bottom: 4px;"><strong>Control No:</strong> <span style="font-family: monospace; font-weight: 700; color: #1e40af;">{{ $selectedTransaction->control_number }}</span></div>
                            <div><strong>Subject:</strong> {{ $selectedTransaction->subject }}</div>
                        </div>
                    @endif
                </div>

                <!-- Modal Footer -->
                <div style="padding: 16px 24px; background: #f8fafc; border-top: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: flex-end; gap: 12px;">
                    <button type="button" wire:click="cancelCompletionConfirm" style="padding: 9px 18px; border-radius: 8px; border: 1.5px solid #cbd5e1; background: #ffffff; color: #475569; font-size: 13px; font-weight: 600; cursor: pointer; transition: all 0.15s;" onmouseover="this.style.background='#f1f5f9'" onmouseout="this.style.background='#ffffff'">
                        Cancel
                    </button>
                    <button type="button" wire:click="confirmAndCompleteTransaction" style="padding: 9px 20px; border-radius: 8px; border: none; background: #16a34a; color: #ffffff; font-size: 13px; font-weight: 700; cursor: pointer; display: flex; align-items: center; gap: 6px; box-shadow: 0 4px 10px rgba(22, 163, 74, 0.25); transition: background 0.15s;" onmouseover="this.style.backgroundColor='#15803d'" onmouseout="this.style.backgroundColor='#16a34a'">
                        <i class="fa-solid fa-check"></i> Yes
                    </button>
                </div>

            </div>
        </div>
    @endif

    <!-- Upload File Modal -->
    @if ($showUploadModal)
        <div class="dts-im-backdrop"
             wire:key="dts-upload-modal"
             role="dialog"
             aria-modal="true"
             x-data="{ open: true }"
             x-show="open"
             x-on:keydown.escape.window="if (open) { open = false; $wire.cancelUploadModal(); }"
             x-on:click.self="open = false; $wire.cancelUploadModal();"
             style="z-index: 99999; background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(4px);">
            <div style="background: #ffffff; width: 100%; max-width: 500px; border-radius: 16px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1), 0 8px 10px -6px rgba(0,0,0,0.1); overflow: hidden; font-family: 'Inter', sans-serif;">
                
                <!-- Header -->
                <div style="padding: 20px 24px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: space-between;">
                    <div style="display: flex; align-items: center; gap: 12px;">
                        <div style="width: 40px; height: 40px; border-radius: 10px; background: #e0f2fe; color: #0284c7; display: flex; align-items: center; justify-content: center; font-size: 18px;">
                            <i class="fa-solid fa-file-arrow-up"></i>
                        </div>
                        <div>
                            <h3 style="margin: 0; font-size: 16px; font-weight: 700; color: #0f172a;">Upload Circulated Document</h3>
                            <span style="font-size: 12px; color: #64748b;">Attach PDF file for this transaction</span>
                        </div>
                    </div>
                    <button type="button" x-on:click="open = false; $wire.cancelUploadModal();" style="background: none; border: none; font-size: 20px; color: #94a3b8; cursor: pointer; border-radius: 50%; width: 32px; height: 32px; display: flex; align-items: center; justify-content: center;" onmouseover="this.style.background='#e2e8f0'" onmouseout="this.style.background='transparent'">&times;</button>
                </div>

                <!-- Body -->
                <form wire:submit.prevent="handleUploadFile">
                    <div style="padding: 24px;">
                        @if (!empty($uploadErrorMessage))
                            <div style="background: #fef2f2; border: 1.5px solid #ef4444; border-radius: 8px; padding: 10px 14px; color: #dc2626; font-size: 13px; margin-bottom: 16px;">
                                {{ $uploadErrorMessage }}
                            </div>
                        @endif

                        <div style="margin-bottom: 16px;">
                            <label style="display: block; font-size: 13px; font-weight: 600; color: #334155; margin-bottom: 6px;">File Name (Optional):</label>
                            <input type="text" wire:model="uploadFileName" placeholder="Auto-detected from file if left blank" style="width: 100%; padding: 9px 12px; border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: 13px; box-sizing: border-box;">
                        </div>

                        <div x-data="{ uploading: false, progress: 0 }"
                             x-on:livewire-upload-start="uploading = true; progress = 0"
                             x-on:livewire-upload-finish="uploading = false; progress = 100"
                             x-on:livewire-upload-cancel="uploading = false; progress = 0"
                             x-on:livewire-upload-error="uploading = false; progress = 0"
                             x-on:livewire-upload-progress="progress = $event.detail.progress">
                            <label style="display: block; font-size: 13px; font-weight: 600; color: #334155; margin-bottom: 6px;">Select Document PDF (*.pdf):</label>
                            <input type="file" wire:model="uploadedFile" accept=".pdf" style="width: 100%; padding: 8px 12px; border: 1.5px dashed #0284c7; border-radius: 8px; font-size: 13px; background: #f0f9ff; cursor: pointer; box-sizing: border-box;">
                            
                            <!-- Upload Progress Bar -->
                            <div x-show="uploading" x-cloak style="margin-top: 10px;">
                                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 4px;">
                                    <span style="font-size: 12px; font-weight: 600; color: #0284c7;">Uploading...</span>
                                    <span style="font-size: 12px; font-weight: 700; color: #0284c7;" x-text="progress + '%'"></span>
                                </div>
                                <div style="width: 100%; height: 8px; background: #e0f2fe; border-radius: 99px; overflow: hidden;">
                                    <div style="height: 100%; background: linear-gradient(90deg, #0284c7, #06b6d4); border-radius: 99px; transition: width 0.3s ease;" x-bind:style="'width: ' + progress + '%'"></div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Footer -->
                    <div style="padding: 16px 24px; background: #f8fafc; border-top: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: flex-end; gap: 12px;">
                        <button type="button" x-on:click="open = false; $wire.cancelUploadModal();" style="padding: 9px 18px; border-radius: 8px; border: 1.5px solid #cbd5e1; background: #ffffff; color: #475569; font-size: 13px; font-weight: 600; cursor: pointer;">
                            Cancel
                        </button>
                        <button type="submit" style="padding: 9px 20px; border-radius: 8px; border: none; background: #0284c7; color: #ffffff; font-size: 13px; font-weight: 700; cursor: pointer; display: flex; align-items: center; gap: 6px; box-shadow: 0 4px 10px rgba(2, 132, 199, 0.25);">
                            <i class="fa-solid fa-cloud-arrow-up"></i> Upload Document
                        </button>
                    </div>
                </form>

            </div>
        </div>
    @endif

    <!-- View File Modal -->
    @if ($showViewFileModal && $selectedTransaction && !empty($selectedTransaction->doc_dir))
        <div style="position: fixed; inset: 0; z-index: 99999; background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(4px); display: flex; align-items: center; justify-content: center; padding: 16px;">
            <div style="background: #ffffff; width: 100%; max-width: 460px; border-radius: 16px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.1), 0 8px 10px -6px rgba(0,0,0,0.1); overflow: hidden; font-family: 'Inter', sans-serif;">
                
                <!-- Header -->
                <div style="padding: 20px 24px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: space-between;">
                    <div style="display: flex; align-items: center; gap: 12px;">
                        <div style="width: 40px; height: 40px; border-radius: 10px; background: #f0fdf4; color: #16a34a; display: flex; align-items: center; justify-content: center; font-size: 18px;">
                            <i class="fa-solid fa-file-pdf"></i>
                        </div>
                        <div>
                            <h3 style="margin: 0; font-size: 16px; font-weight: 700; color: #0f172a;">Attached Document</h3>
                            <span style="font-size: 12px; color: #64748b;">Manage the uploaded circulated document</span>
                        </div>
                    </div>
                    <button type="button" wire:click="closeViewFileModal" style="background: none; border: none; font-size: 20px; color: #94a3b8; cursor: pointer; border-radius: 50%; width: 32px; height: 32px; display: flex; align-items: center; justify-content: center;" onmouseover="this.style.background='#e2e8f0'" onmouseout="this.style.background='transparent'">&times;</button>
                </div>

                <!-- Body -->
                <div style="padding: 24px;">
                    <!-- File Info Card -->
                    <div style="background: #f8fafc; border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 16px; margin-bottom: 20px; display: flex; align-items: center; gap: 14px;">
                        <div style="width: 44px; height: 44px; border-radius: 10px; background: #fef2f2; color: #dc2626; display: flex; align-items: center; justify-content: center; font-size: 20px; flex-shrink: 0;">
                            <i class="fa-solid fa-file-pdf"></i>
                        </div>
                        <div style="min-width: 0; flex: 1;">
                            <div style="font-size: 14px; font-weight: 700; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">{{ $attachedDocName ?: 'Document' }}</div>
                            <div style="font-size: 12px; color: #64748b; margin-top: 2px;">PDF Document</div>
                        </div>
                    </div>

                    <!-- Action Buttons -->
                    <div style="display: flex; flex-direction: column; gap: 10px;">
                        <!-- View Document -->
                        <button type="button" wire:click="openPdfPreviewModal" style="display: flex; align-items: center; gap: 12px; padding: 14px 16px; border-radius: 10px; border: 1.5px solid #e2e8f0; background: #ffffff; color: #334155; font-size: 13px; font-weight: 600; cursor: pointer; transition: all 0.15s; width: 100%; text-align: left;" onmouseover="this.style.background='#f0f9ff'; this.style.borderColor='#0284c7'" onmouseout="this.style.background='#ffffff'; this.style.borderColor='#e2e8f0'">
                            <div style="width: 36px; height: 36px; border-radius: 8px; background: #e0f2fe; color: #0284c7; display: flex; align-items: center; justify-content: center; font-size: 15px; flex-shrink: 0;">
                                <i class="fa-solid fa-eye"></i>
                            </div>
                            <div>
                                <div style="font-weight: 700; color: #0f172a;">View Document</div>
                                <div style="font-size: 11px; color: #64748b; margin-top: 1px;">Open PDF popout previewer directly in browser</div>
                            </div>
                        </button>

                        @php
                            $perms = auth()->user()?->permissions;
                            $canListModify = $perms && ($perms->is_sadm || ($perms->can_dts_list_modify_transaction ?? false) || ($perms->can_dts_modify_transaction ?? false));
                            $canModifyFile = ($selectedTransaction->status !== 'cancelled') && (($selectedTransaction->status !== 'completed') || $canListModify);
                        @endphp

                        @if ($canModifyFile)
                            <!-- Change File -->
                            <button type="button" wire:click="changeUploadedFile" style="display: flex; align-items: center; gap: 12px; padding: 14px 16px; border-radius: 10px; border: 1.5px solid #e2e8f0; background: #ffffff; color: #334155; font-size: 13px; font-weight: 600; cursor: pointer; transition: all 0.15s; width: 100%; text-align: left;" onmouseover="this.style.background='#fffbeb'; this.style.borderColor='#f59e0b'" onmouseout="this.style.background='#ffffff'; this.style.borderColor='#e2e8f0'">
                                <div style="width: 36px; height: 36px; border-radius: 8px; background: #fef3c7; color: #d97706; display: flex; align-items: center; justify-content: center; font-size: 15px; flex-shrink: 0;">
                                    <i class="fa-solid fa-file-pen"></i>
                                </div>
                                <div>
                                    <div style="font-weight: 700; color: #0f172a;">Change File</div>
                                    <div style="font-size: 11px; color: #64748b; margin-top: 1px;">Replace with a different PDF document</div>
                                </div>
                            </button>

                            <!-- Remove File -->
                            <button type="button" wire:click="removeUploadedFile" onclick="return confirm('Are you sure you want to remove this uploaded document?')" style="display: flex; align-items: center; gap: 12px; padding: 14px 16px; border-radius: 10px; border: 1.5px solid #e2e8f0; background: #ffffff; color: #334155; font-size: 13px; font-weight: 600; cursor: pointer; transition: all 0.15s; width: 100%; text-align: left;" onmouseover="this.style.background='#fef2f2'; this.style.borderColor='#ef4444'" onmouseout="this.style.background='#ffffff'; this.style.borderColor='#e2e8f0'">
                                <div style="width: 36px; height: 36px; border-radius: 8px; background: #fef2f2; color: #dc2626; display: flex; align-items: center; justify-content: center; font-size: 15px; flex-shrink: 0;">
                                    <i class="fa-solid fa-trash-can"></i>
                                </div>
                                <div>
                                    <div style="font-weight: 700; color: #0f172a;">Remove File</div>
                                    <div style="font-size: 11px; color: #64748b; margin-top: 1px;">Detach and delete the uploaded document</div>
                                </div>
                            </button>
                        @endif
                    </div>
                </div>

                <!-- Footer -->
                <div style="padding: 14px 24px; background: #f8fafc; border-top: 1px solid #e2e8f0; display: flex; justify-content: flex-end;">
                    <button type="button" wire:click="closeViewFileModal" style="padding: 9px 18px; border-radius: 8px; border: 1.5px solid #cbd5e1; background: #ffffff; color: #475569; font-size: 13px; font-weight: 600; cursor: pointer;">
                        Close
                    </button>
                </div>
            </div>
        </div>
    @endif

    <!-- PDF Preview Popout Modal -->
    @if ($showPdfPreviewModal && $selectedTransaction && !empty($selectedTransaction->doc_dir))
        <div style="position: fixed; inset: 0; z-index: 999999; background: rgba(15, 23, 42, 0.75); backdrop-filter: blur(6px); display: flex; align-items: center; justify-content: center; padding: 16px;">
            <div style="background: #ffffff; width: 95%; max-width: 1000px; height: 90vh; border-radius: 16px; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25); overflow: hidden; display: flex; flex-direction: column; font-family: 'Inter', sans-serif;">
                
                <!-- Header -->
                <div style="padding: 16px 24px; background: #f8fafc; border-bottom: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: space-between;">
                    <div style="display: flex; align-items: center; gap: 12px; min-width: 0;">
                        <div style="width: 38px; height: 38px; border-radius: 10px; background: #e0f2fe; color: #0284c7; display: flex; align-items: center; justify-content: center; font-size: 18px; flex-shrink: 0;">
                            <i class="fa-solid fa-file-pdf"></i>
                        </div>
                        <div style="min-width: 0;">
                            <h3 style="margin: 0; font-size: 15px; font-weight: 700; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">{{ $attachedDocName ?: 'Document Preview' }}</h3>
                            <span style="font-size: 11px; color: #64748b;">PDF Document Popout Viewer</span>
                        </div>
                    </div>
                    
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <a href="{{ route('dts.view-document', ['path' => $selectedTransaction->doc_dir]) }}" target="_blank" style="padding: 7px 14px; border-radius: 8px; border: 1.5px solid #cbd5e1; background: #ffffff; color: #0284c7; font-size: 12px; font-weight: 600; text-decoration: none; display: flex; align-items: center; gap: 6px; transition: all 0.15s;" onmouseover="this.style.background='#f0f9ff'" onmouseout="this.style.background='#ffffff'">
                            <i class="fa-solid fa-arrow-up-right-from-square"></i> Open in New Tab
                        </a>
                        <button type="button" wire:click="closePdfPreviewModal" style="background: none; border: none; font-size: 22px; color: #94a3b8; cursor: pointer; border-radius: 50%; width: 32px; height: 32px; display: flex; align-items: center; justify-content: center;" onmouseover="this.style.background='#e2e8f0'" onmouseout="this.style.background='transparent'">&times;</button>
                    </div>
                </div>

                <!-- Body (PDF Viewer IFrame) -->
                <div style="flex: 1; background: #525659; width: 100%; height: 100%; position: relative;">
                    <iframe src="{{ route('dts.view-document', ['path' => $selectedTransaction->doc_dir]) }}" style="width: 100%; height: 100%; border: none;"></iframe>
                </div>

            </div>
        </div>
    @endif

    <!-- View QR Code Modal -->
    <div id="dts-qr-view-modal" class="modal-backdrop" wire:ignore wire:key="dts-qr-view-modal-idx" style="display: none; z-index: 1000000; align-items: center; justify-content: center;" onclick="closeQrViewModal()">
        <div class="modal-content" style="max-width: 320px; padding: 24px; text-align: center; position: relative; border-radius: 12px; display: flex; flex-direction: column; align-items: center; gap: 14px;" onclick="event.stopPropagation()">
            <button type="button" class="modal-close-btn" style="position: absolute; top: 12px; right: 16px; font-size: 20px; border: none; background: transparent; cursor: pointer; color: #94a3b8;" onclick="closeQrViewModal()">&times;</button>
            <h3 style="margin: 0; font-family: Roboto, sans-serif; font-size: 16px; font-weight: 700; color: #043899; text-transform: uppercase;">QR Code Scan</h3>
            
            <div style="background: #f8fafc; padding: 16px; border-radius: 8px; border: 1.5px solid #cbd5e1; display: flex; align-items: center; justify-content: center; width: 182px; height: 182px; box-sizing: border-box; margin: 0 auto;">
                <img id="dts-qr-image" src="" alt="QR Code" style="width: 150px; height: 150px; display: none;">
                <div id="dts-qr-loading" style="font-family: Roboto, sans-serif; font-size: 13px; color: #64748b;">Generating...</div>
            </div>

            <div style="font-family: monospace; font-weight: 700; font-size: 14px; color: #1e293b; word-break: break-all; background: #f1f5f9; padding: 6px 12px; border-radius: 6px; border: 1px solid #e2e8f0; width: 100%; box-sizing: border-box;" id="dts-qr-code-text"></div>

            <button type="button" onclick="printQrCodeFromModal()" style="display: inline-flex; align-items: center; justify-content: center; gap: 8px; width: 100%; background: #0284c7; color: #ffffff; border: none; border-radius: 8px; padding: 10px 16px; font-family: Roboto, sans-serif; font-size: 13px; font-weight: 600; cursor: pointer; box-shadow: 0 2px 6px rgba(2, 132, 199, 0.25); transition: background-color 0.15s ease;">
                <i class="fa-solid fa-print"></i> Print QR Code
            </button>
        </div>
    </div>

    <!-- Dynamic QR Code Print Modal -->
    @include('components.dts.qr-print-modal')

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
</div>
