<?php
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

new #[Layout('layouts.dts')] #[Title('Document Tracking System - Create Issuance')] class extends Component {
    use WithFileUploads;

    public $uploadedFile = null;
    public bool $enableCreationAttachment = true;
    public bool $requireAttachment = false;

    public string $availabilityMessage = '';
    public ?bool $isAvailable = null;

    public array $free_flow_receiving_offices = [];
    public string $receiving_search = '';

    public string $issuance_type = 'NM';
    public string $seq_number = '';
    public string $subject = '';
    public string $transaction_flow = '';
    public string $receiving_office = '';
    public string $copy_furnished = 'Yes';

    public array $cf_selected_offices = [];
    public string $cf_search = '';

    public array $offices = [];
    public array $officeClusters = [];
    public array $flows = [];
    public string $userOfficeCode = '';
    public string $rateLimitError = '';
    public bool $canReceivingOffice = false;
    public bool $canTransactionFlow = false;

    /**
     * Retrieves and populates has hub property data.
     * @return bool
     */
    public function getHasHubProperty(): bool
    {
        if (!$this->canTransactionFlow && $this->canReceivingOffice) {
            return in_array('ALL', $this->free_flow_receiving_offices) || count($this->free_flow_receiving_offices) > 1;
        }

        return in_array('[HUB]', $this->flow_offices) 
            || in_array('[HUB]', $this->customFlowSequence);
    }

    /**
     * Selects free flow office and populates the details panel.
     *
     * @param string $officeCode
     *
     * @return void
     */
    public function selectFreeFlowOffice(string $officeCode): void
    {
        if ($officeCode === $this->userOfficeCode || in_array($officeCode, ['ORIGIN', '[H]', '[HUB]'])) {
            return;
        }

        if ($officeCode === 'ALL') {
            $this->free_flow_receiving_offices = ['ALL'];
            $this->cf_selected_offices = ['ALL'];
            $this->copy_furnished = 'Yes';
        } else {
            $this->free_flow_receiving_offices = array_values(array_filter($this->free_flow_receiving_offices, fn($code) => $code !== 'ALL'));
            if (!in_array($officeCode, $this->free_flow_receiving_offices)) {
                $this->free_flow_receiving_offices[] = $officeCode;
            }

            // Auto-add to Copy Furnished
            $this->cf_selected_offices = array_values(array_filter($this->cf_selected_offices, fn($code) => $code !== 'ALL'));
            if (!in_array($officeCode, $this->cf_selected_offices)) {
                $this->cf_selected_offices[] = $officeCode;
            }
            $this->copy_furnished = 'Yes';
        }
        $this->receiving_search = '';
    }

    /**
     * Deletes or deactivates the specified free flow office.
     *
     * @param int $index
     *
     * @return void
     */
    public function removeFreeFlowOffice(int $index): void
    {
        // Independent removal: only removes from receiving offices
        unset($this->free_flow_receiving_offices[$index]);
        $this->free_flow_receiving_offices = array_values($this->free_flow_receiving_offices);
    }

    /**
     * Selects all receiving offices and populates the details panel.
     * @return void
     */
    public function selectAllReceivingOffices(): void
    {
        $this->free_flow_receiving_offices = ['ALL'];
        $this->cf_selected_offices = ['ALL'];
        $this->copy_furnished = 'Yes';
        $this->receiving_search = '';
    }

    /**
     * Resets receiving offices and clears active selections.
     * @return void
     */
    public function clearReceivingOffices(): void
    {
        $this->free_flow_receiving_offices = [];
        $this->receiving_search = '';
    }

    // Office Hub Selection Modal (Office Collective Style)
    public bool $showHubModal = false;
    public string $hubModalSearch = '';
    public array $hubModalTempSelected = [];

    /**
     * Displays the hub modal.
     * @return void
     */
    public function openHubModal(): void
    {
        $this->hubModalTempSelected = $this->free_flow_receiving_offices;
        $this->hubModalSearch = '';
        $this->showHubModal = true;
    }

    /**
     * Closes the hub modal.
     * @return void
     */
    public function closeHubModal(): void
    {
        $this->showHubModal = false;
        $this->hubModalSearch = '';
    }

    /**
     * Toggles the hub modal office setting or state.
     *
     * @param string $officeCode
     *
     * @return void
     */
    public function toggleHubModalOffice(string $officeCode): void
    {
        if ($officeCode === $this->userOfficeCode || in_array($officeCode, ['ORIGIN', '[H]', '[HUB]'])) {
            return;
        }

        if (in_array('ALL', $this->hubModalTempSelected)) {
            $allActive = collect($this->offices)
                ->pluck('office_code')
                ->filter(fn($c) => $c !== $this->userOfficeCode && !in_array($c, ['ORIGIN', '[H]', '[HUB]', 'ALL']))
                ->toArray();
            $this->hubModalTempSelected = array_values(array_diff($allActive, [$officeCode]));
            return;
        }

        if (in_array($officeCode, $this->hubModalTempSelected)) {
            $this->hubModalTempSelected = array_values(array_diff($this->hubModalTempSelected, [$officeCode]));
        } else {
            $this->hubModalTempSelected[] = $officeCode;
        }
    }

    /**
     * Selects all hub modal offices and populates the details panel.
     * @return void
     */
    public function selectAllHubModalOffices(): void
    {
        $this->hubModalTempSelected = ['ALL'];
    }

    /**
     * Resets hub modal offices and clears active selections.
     * @return void
     */
    public function clearHubModalOffices(): void
    {
        $this->hubModalTempSelected = [];
    }

    /**
     * Filters and queries hub modal based on criteria.
     * @return void
     */
    public function applyHubModal(): void
    {
        $this->free_flow_receiving_offices = $this->hubModalTempSelected;

        // Auto-add to Copy Furnished
        if (in_array('ALL', $this->free_flow_receiving_offices)) {
            $this->cf_selected_offices = ['ALL'];
            $this->copy_furnished = 'Yes';
        } else {
            $this->cf_selected_offices = array_values(array_filter($this->cf_selected_offices, fn($c) => $c !== 'ALL'));
            foreach ($this->free_flow_receiving_offices as $c) {
                if (!in_array($c, $this->cf_selected_offices)) {
                    $this->cf_selected_offices[] = $c;
                }
            }
            if (count($this->free_flow_receiving_offices) > 0) {
                $this->copy_furnished = 'Yes';
            }
        }

        $this->showHubModal = false;
        $this->hubModalSearch = '';
    }

    /**
     * Selects all cf offices and populates the details panel.
     * @return void
     */
    public function selectAllCfOffices(): void
    {
        $this->cf_selected_offices = ['ALL'];
        $this->copy_furnished = 'Yes';
        $this->cf_search = '';
    }

    /**
     * Resets cf offices and clears active selections.
     * @return void
     */
    public function clearCfOffices(): void
    {
        $this->cf_selected_offices = [];
        $this->cf_search = '';
    }

    // Custom flow creator fields
    public bool $showCustomFlowModal = false;
    public string $customFlowDocType = '';
    public array $customFlowSequence = [];
    public string $customFlowSelectedOffice = '';
    public string $customFlowFor = 'user';
    public bool $allowCustomFlowScopeSelection = false;
    public array $customFlowHubOffices = [];
    public string $customFlowSelectedHubOffice = '';
    public string $customFlowHubSearch = '';
    public string $toastMessage = '';

    /**
     * Selects custom flow hub office and populates the details panel.
     *
     * @param string $officeCode
     *
     * @return void
     */
    public function selectCustomFlowHubOffice(string $officeCode): void
    {
        if ($officeCode === $this->userOfficeCode || in_array($officeCode, ['ORIGIN', '[H]', '[HUB]'])) {
            return;
        }

        if ($officeCode === 'ALL') {
            $this->customFlowHubOffices = ['ALL'];
        } else {
            $this->customFlowHubOffices = array_values(array_filter($this->customFlowHubOffices, fn($code) => $code !== 'ALL'));
            if (!in_array($officeCode, $this->customFlowHubOffices)) {
                $this->customFlowHubOffices[] = $officeCode;
            }
        }
        $this->customFlowHubSearch = '';
    }

    /**
     * Deletes or deactivates the specified custom flow hub office.
     *
     * @param int $index
     *
     * @return void
     */
    public function removeCustomFlowHubOffice(int $index): void
    {
        unset($this->customFlowHubOffices[$index]);
        $this->customFlowHubOffices = array_values($this->customFlowHubOffices);
    }

    /**
     * Selects all custom flow hub offices and populates the details panel.
     * @return void
     */
    public function selectAllCustomFlowHubOffices(): void
    {
        $this->customFlowHubOffices = ['ALL'];
        $this->customFlowHubSearch = '';
    }

    /**
     * Resets custom flow hub offices and clears active selections.
     * @return void
     */
    public function clearCustomFlowHubOffices(): void
    {
        $this->customFlowHubOffices = [];
        $this->customFlowHubSearch = '';
    }

    // Success Modal properties
    public bool $showSuccessModal = false;
    public array $createdTransactionSummary = [];

    /**
     * Closes the success modal.
     * @return void
     */
    public function closeSuccessModal(): void
    {
        $this->showSuccessModal = false;
        $this->createdTransactionSummary = [];
    }

    // Flow Diagram modal states
    public bool $showFlowModal = false;
    public array $flow_offices = [];
    public ?int $selected_gap_index = null;
    public string $insert_office_code = '';
    public string $insert_office_search = '';

    /**
     * Ensures origin bounds.
     *
     * @param array $offices
     * @param string $originOfficeCode
     *
     * @return array
     */
    private function ensureOriginBounds(array $offices, string $originOfficeCode): array
    {
        if (empty($offices)) {
            return ['ORIGIN', 'ORIGIN'];
        }

        $first = reset($offices);
        $last = end($offices);

        $needsStart = ($first !== 'ORIGIN' && $first !== $originOfficeCode);
        $needsEnd = ($last !== 'ORIGIN' && $last !== $originOfficeCode);

        if ($needsStart) {
            array_unshift($offices, 'ORIGIN');
        }

        if ($needsEnd) {
            $offices[] = 'ORIGIN';
        }

        return array_values($offices);
    }

    /**
     * Validates and verifies transaction flow.
     *
     * @param string $originOfficeCode
     * @param ?string $clusterHead
     *
     * @return ?string
     */
    private function validateTransactionFlow(string $originOfficeCode, ?string $clusterHead = null): ?string
    {
        $count = count($this->flow_offices);

        if ($count <= 2) {
            $officeText = $count === 1 ? '1 office' : "{$count} offices";
            return "Incomplete transaction flow being only has {$officeText}, on which is insufficient to be a transaction.";
        }

        $starter = reset($this->flow_offices);
        $final = end($this->flow_offices);

        if ($starter !== 'ORIGIN' && $starter !== $originOfficeCode) {
            return 'Incomplete transaction flow - The starter office must be the ORIGIN office.';
        }

        if ($final !== 'ORIGIN' && $final !== $originOfficeCode) {
            return 'Incomplete transaction flow - The final office must also be the ORIGIN office.';
        }

        $intermediate = array_slice($this->flow_offices, 1, -1);
        $hasIntermediate = collect($intermediate)->contains(function ($office) use ($originOfficeCode, $clusterHead) {
            if (empty($office)) {
                return false;
            }
            if ($office === 'ORIGIN' || $office === $originOfficeCode) {
                return false;
            }
            if ($office === '[H]' && (empty($clusterHead) || $clusterHead === $originOfficeCode)) {
                return false;
            }
            return true;
        });

        if (!$hasIntermediate) {
            return 'Incomplete transaction flow - There must be an office or offices in between both ORIGIN offices.';
        }

        return null;
    }

    /**
     * Initializes component state, authorization gates, and default configurations.
     * @return void
     */
    public function mount(): void
    {
        $perms = auth()->user()?->permissions;
        if ($perms && !$perms->is_sadm && !($perms->can_dts_create_issuance ?? $perms->can_dts_use_issuance)) {
            abort(403, 'Unauthorized access to Issuance transactions.');
        }

        $isSadm = (bool) ($perms?->is_sadm ?? false);
        $sysTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
        $attCfg = DB::table($sysTbl)->whereIn('key', ['dts_enable_creation_attachment_issuances', 'dts_required_attachment_issuances', 'dts_required_upload_file'])->pluck('value', 'key');
        $this->enableCreationAttachment = ($attCfg['dts_enable_creation_attachment_issuances'] ?? 'true') !== 'false';
        $this->requireAttachment = array_key_exists('dts_required_attachment_issuances', $attCfg->all())
            ? ($attCfg['dts_required_attachment_issuances'] === 'true')
            : (($attCfg['dts_required_upload_file'] ?? 'false') === 'true');
        $this->canReceivingOffice = $isSadm || (bool) ($perms?->can_dts_issuance_receiving_office ?? false);
        $this->canTransactionFlow = $isSadm || (bool) ($perms?->can_dts_issuance_transaction_flow ?? false);

        // Fallback for roles where sub-clearances are not yet assigned
        if (!$this->canReceivingOffice && !$this->canTransactionFlow) {
            if ($isSadm || (bool) ($perms?->can_dts_create_issuance ?? $perms?->can_dts_use_issuance ?? false)) {
                $this->canReceivingOffice = true;
                $this->canTransactionFlow = true;
            } else {
                abort(403, 'Unauthorized access to Issuance: No clearance for Receiving Office or Transaction Flow.');
            }
        }

        $this->userOfficeCode = auth()->user()?->details?->office?->office_code 
            ?? \App\Services\DocumentStorageService::resolveOfficeCode(auth()->user()) 
            ?? (DB::table('sys_office')->where('is_active', true)->whereNotIn('office_code', ['ORIGIN', '[H]', '[HUB]'])->value('office_code') ?: 'RFOIU');
        $this->offices = DB::table('sys_office')
            ->where('is_active', true)
            ->whereNotIn('office_code', ['ORIGIN', '[H]'])
            ->orderBy('office_name')
            ->get()
            ->map(fn($o) => (array)$o)
            ->toArray();

        $clusterTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_cluster')
            ? 'sys_cluster'
            : (\Illuminate\Support\Facades\Schema::hasTable('cluster') ? 'cluster' : null);

        if ($clusterTbl) {
            $officesByCluster = [];
            foreach ($this->offices as $off) {
                $cc = trim((string) ($off['cluster'] ?? ''));
                if ($cc !== '' && ($off['office_code'] ?? '') !== '[HUB]') {
                    $officesByCluster[$cc][] = [
                        'office_code' => $off['office_code'],
                        'office_name' => $off['office_name'],
                    ];
                }
            }

            $this->officeClusters = DB::table($clusterTbl)
                ->where('is_active', true)
                ->orderBy('cluster_name')
                ->get()
                ->map(function ($c) use ($officesByCluster) {
                    $code = (string) ($c->cluster_code ?? '');
                    return [
                        'cluster_code' => $code,
                        'cluster_name' => (string) ($c->cluster_name ?? $code),
                        'offices'      => $officesByCluster[$code] ?? [],
                    ];
                })
                ->filter(fn($c) => count($c['offices']) > 0)
                ->values()
                ->toArray();
        }

        $userOfficeId = auth()->user()?->details?->office_id;
        $this->flows = DB::table('dts_transaction_flow')
            ->where('is_active', true)
            ->whereIn('flow_use', ['issuances', 'none'])
            ->where('flow_name', 'not like', 'Flow for %')
            ->where(function($query) use ($userOfficeId) {
                $query->where('flow_for', 'system')
                      ->orWhere(function($q) {
                          $q->where('flow_for', 'user')
                            ->where('added_by', auth()->id());
                      });
                if ($userOfficeId) {
                    $query->orWhere(function($q) use ($userOfficeId) {
                        $q->where('flow_for', 'office')
                          ->whereExists(function($sub) use ($userOfficeId) {
                              $sub->select(DB::raw(1))
                                  ->from(\Illuminate\Support\Facades\Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details')
                                  ->whereColumn('account_id', 'dts_transaction_flow.added_by')
                                  ->where('office_id', $userOfficeId);
                          });
                    });
                }
            })
            ->orderBy('flow_name')
            ->get()
            ->map(fn($f) => (array)$f)
            ->toArray();

        $this->allowCustomFlowScopeSelection = \App\Helpers\DtsFlowHelper::isScopeSelectionAllowed();
    }

    /**
     * Validates and verifies availability.
     * @return void
     */
    public function checkAvailability(): void
    {
        if (empty($this->seq_number)) {
            $this->availabilityMessage = 'Please enter a sequence number.';
            $this->isAvailable = false;
            return;
        }

        $controlNumber = $this->issuance_type . '-' . now()->format('Y-m') . '-' . $this->seq_number;

        $exists = DB::table('dts_transaction_details')
            ->where('control_number', $controlNumber)
            ->exists();

        if ($exists) {
            $this->availabilityMessage = 'Control number is already taken.';
            $this->isAvailable = false;
        } else {
            $this->availabilityMessage = 'Control number is available!';
            $this->isAvailable = true;
        }
    }

    /**
     * Generates random seq.
     * @return void
     */
    public function generateRandomSeq(): void
    {
        $prefix = $this->issuance_type . '-' . now()->format('Y-m') . '-';
        
        $attempts = 0;
        do {
            do {
                $randomStr = Str::random(6);
            } while (!preg_match('/[0-9]/', $randomStr));
            
            $controlNumber = $prefix . $randomStr;
            $exists = DB::table('dts_transaction_details')
                ->where('control_number', $controlNumber)
                ->exists();
            $attempts++;
        } while ($exists && $attempts < 100);

        $this->seq_number = $randomStr;
        $this->availabilityMessage = 'Control number is available!';
        $this->isAvailable = true;
    }


    /**
     * Lifecycle hook executed after updating the seq number property.
     * @return void
     */
    public function updatedSeqNumber(): void
    {
        $this->availabilityMessage = '';
        $this->isAvailable = null;
    }

    /**
     * Lifecycle hook executed after updating the issuance type property.
     * @return void
     */
    public function updatedIssuanceType(): void
    {
        $this->availabilityMessage = '';
        $this->isAvailable = null;
    }

    /**
     * Lifecycle hook executed after updating the unit college property.
     * @return void
     */
    public function updatedUnitCollege(): void
    {
        if (!empty($this->transaction_flow)) {
            $this->updatedTransactionFlow($this->transaction_flow);
        }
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
        $this->selected_gap_index = null;
        $this->insert_office_code = '';

        if (empty($value)) {
            $this->flow_offices = [];
            return;
        }

        $flow = DB::table('dts_transaction_flow')->where('flow_code', $value)->first();
        if ($flow) {
            $rawOffices = DB::table('dts_sequence_list')
                ->where('control_id', $flow->id)
                ->orderBy('sequence_ranking', 'asc')
                ->pluck('office_code')
                ->toArray();

            $originOfficeCode = $this->userOfficeCode;
            $originOffice = DB::table('sys_office')->where('office_code', $originOfficeCode)->first();
            $clusterHead = null;
            if ($originOffice && $originOffice->cluster) {
                $cluster = \DB::table('sys_cluster')->where('cluster_code', $originOffice->cluster)->first();
                if ($cluster) {
                    $clusterHead = $cluster->cluster_head;
                }
            }

            $rawOffices = $this->ensureOriginBounds($rawOffices, $originOfficeCode);

            $resolvedOffices = [];
            foreach ($rawOffices as $officeCode) {
                $resolved = $officeCode;
                if ($officeCode === 'ORIGIN') {
                    $resolved = $originOfficeCode;
                } elseif ($officeCode === '[H]') {
                    $resolved = $clusterHead ?: $originOfficeCode;
                }
                
                // Deduplicate adjacent/consecutive identical offices (e.g. if ORIGIN is followed by same office)
                if (empty($resolvedOffices) || end($resolvedOffices) !== $resolved) {
                    $resolvedOffices[] = $resolved;
                }
            }
            $this->flow_offices = $resolvedOffices;

            // Load predefined copy furnished offices if any
            $predefinedCF = DB::table('dts_copy_filled_transaction')
                ->where('control_num', $value)
                ->first();

            if ($predefinedCF) {
                $this->cf_selected_offices = DB::table('dts_copy_filled_to_office')
                    ->where('control_id', $predefinedCF->assign_offices_id)
                    ->pluck('office_code')
                    ->toArray();
                $this->copy_furnished = 'Yes';
            } else {
                $this->cf_selected_offices = [];
                $this->copy_furnished = 'Yes';
            }

            // Load predefined HUB receiving offices if sequence contains [HUB]
            if (in_array('[HUB]', $rawOffices)) {
                $predefinedHubOffices = DB::table('dts_hub_flow_datas')
                    ->where('flow_owner', $flow->id)
                    ->pluck('offices_hub')
                    ->toArray();

                $predefinedHubOffices = array_values(array_filter(
                    $predefinedHubOffices, 
                    fn($code) => $code !== $this->userOfficeCode && !in_array($code, ['ORIGIN', '[H]', '[HUB]'])
                ));

                if (!empty($predefinedHubOffices)) {
                    $this->free_flow_receiving_offices = $predefinedHubOffices;
                    // Auto-sync into Copy Furnished according to one-way rule
                    foreach ($predefinedHubOffices as $hOff) {
                        if ($hOff !== $this->userOfficeCode && !in_array($hOff, $this->cf_selected_offices)) {
                            $this->cf_selected_offices[] = $hOff;
                        }
                    }
                }
            }
        } else {
            $this->flow_offices = [];
        }
    }

    /**
     * Displays the flow diagram dialog or panel.
     * @return void
     */
    public function openFlowDiagram(): void
    {
        if (!empty($this->transaction_flow)) {
            $this->selected_gap_index = null;
            $this->insert_office_code = '';
            $this->insert_office_search = '';
            $this->showFlowModal = true;
        }
    }

    /**
     * Selects office for insert and populates the details panel.
     *
     * @param string $code
     * @param string $name
     *
     * @return void
     */
    public function selectOfficeForInsert(string $code, string $name): void
    {
        $this->insert_office_code = $code;
        $this->insert_office_search = "$name ($code)";
    }

    /**
     * Resets insert and clears active selections.
     * @return void
     */
    public function cancelInsert(): void
    {
        $this->selected_gap_index = null;
        $this->insert_office_code = '';
        $this->insert_office_search = '';
    }

    /**
     * Creates a new office record.
     * @return void
     */
    public function insertOffice(): void
    {
        if ($this->selected_gap_index !== null && !empty($this->insert_office_code)) {
            array_splice($this->flow_offices, $this->selected_gap_index, 0, $this->insert_office_code);
            $this->selected_gap_index = null;
            $this->insert_office_code = '';
            $this->insert_office_search = '';
        }
    }

    /**
     * Deletes or deactivates the specified office from flow.
     *
     * @param int $index
     *
     * @return void
     */
    public function removeOfficeFromFlow(int $index): void
    {
        unset($this->flow_offices[$index]);
        $this->flow_offices = array_values($this->flow_offices);
        $this->selected_gap_index = null;
    }

    /**
     * Resets flow to default and clears active selections.
     * @return void
     */
    public function resetFlowToDefault(): void
    {
        $this->updatedTransactionFlow($this->transaction_flow);
    }

    /**
     * Selects cf office and populates the details panel.
     *
     * @param string $officeCode
     *
     * @return void
     */
    public function selectCfOffice(string $officeCode): void
    {
        if ($officeCode === 'ALL') {
            $this->cf_selected_offices = ['ALL'];
        } else {
            $this->cf_selected_offices = array_values(array_filter($this->cf_selected_offices, fn($code) => $code !== 'ALL'));
            if (!in_array($officeCode, $this->cf_selected_offices)) {
                $this->cf_selected_offices[] = $officeCode;
            }
        }
        $this->copy_furnished = 'Yes';
        $this->cf_search = '';
    }


    public ?string $generatedQrCode = null;

    /**
     * Splits string.
     *
     * @param string $str
     *
     * @return array
     */
    private function splitString(string $str): array
    {
        $len = strlen($str);
        if ($len > 2) {
            return [
                'first' => $str[0],
                'last' => $str[$len - 1],
                'center' => substr($str, 1, $len - 2)
            ];
        } elseif ($len === 2) {
            return [
                'first' => $str[0],
                'last' => $str[1],
                'center' => ''
            ];
        } elseif ($len === 1) {
            return [
                'first' => '',
                'last' => '',
                'center' => $str
            ];
        } else {
            return [
                'first' => '',
                'last' => '',
                'center' => ''
            ];
        }
    }

    /**
     * Combines action.
     *
     * @param string $a
     * @param string $b
     *
     * @return string
     */
    private function combine(string $a, string $b): string
    {
        if ($a === '') return $b;
        if ($b === '') return $a;

        $lenA = strlen($a);
        $lenB = strlen($b);

        if ($lenA === 1 && $lenB === 1) {
            if ($a === $b) return $a;
            $aIsAlpha = ctype_alpha($a);
            $bIsAlpha = ctype_alpha($b);
            if ($aIsAlpha && !$bIsAlpha) return $a . $b;
            if (!$aIsAlpha && $bIsAlpha) return $b . $a;
            return $a . $b;
        }

        // Identify longer and shorter
        if ($lenA >= $lenB) {
            $L = $a;
            $S = $b;
        } else {
            $L = $b;
            $S = $a;
        }

        $lenL = strlen($L);
        $lenS = strlen($S);

        if ($lenL === $lenS && $lenL % 2 === 0) {
            $res = '';
            for ($i = 0; $i < $lenL; $i++) {
                $res .= $a[$i] . $b[$i];
            }
            return $res;
        }

        $splitA = $this->splitString($a);
        $splitB = $this->splitString($b);
        $splitL = $lenA >= $lenB ? $splitA : $splitB;
        $splitS = $lenA >= $lenB ? $splitB : $splitA;

        // Apply deduplication rule specifically for MONTH + (YEAR + TYPE)
        if ($lenS === 3 && $lenL === 8 && $splitS['first'] === 'M' && str_starts_with($splitL['center'], 'M')) {
            $splitL['center'] = substr($splitL['center'], 1);
        }

        $part1 = $splitA['first'] . $splitB['first'];
        $part3 = $splitL['last'] . $splitS['last'];

        $L_center = $splitL['center'];
        $S_center = $splitS['center'];

        $part2 = '';
        if ($L_center !== '' || $S_center !== '') {
            $lenLc = strlen($L_center);
            if ($lenLc > 0 && $lenLc % 2 === 0) {
                $mid = (int)($lenLc / 2);
                $left = substr($L_center, 0, $mid);
                $right = substr($L_center, $mid);
                $part2 = $left . $S_center . $right;
            } else {
                $part2 = $this->combine($L_center, $S_center);
            }
        }

        return $part1 . $part2 . $part3;
    }

    /**
     * Generates qr code.
     * @return void
     */
    public function generateQrCode(): void
    {
        if ($this->generatedQrCode) {
            return;
        }

        if (empty($this->seq_number)) {
            $this->generateRandomSeq();
        }

        // Prepare the Hacore formula variables
        $transCode = strtoupper(trim($this->seq_number));
        $month = strtoupper(now()->format('M'));
        $year = now()->format('Y');
        
        $type = strtoupper($this->issuance_type);

        // Run the Hacore formula
        $rawCode = $this->combine($transCode, $this->combine($month, $this->combine($year, $type)));
        
        // Pad with '0' to make length a multiple of 4
        $len = strlen($rawCode);
        $remainder = $len % 4;
        if ($remainder !== 0) {
            $rawCode .= str_repeat('0', 4 - $remainder);
        }
        
        // Format to groups of 4 separated by dash
        $formatted = implode('-', str_split($rawCode, 4));
        $this->generatedQrCode = $formatted;

        // Register in the qr code table with 'not used' status
        DB::table('dts_qr_code')->updateOrInsert(
            ['code_id' => $this->generatedQrCode],
            [
                'qr_status' => 'not used',
                'created_at' => now(),
            ]
        );
    }

    /**
     * Displays the custom flow creator dialog or panel.
     * @return void
     */
    public function openCustomFlowCreator(): void
    {
        $hasPermission = auth()->user()?->permissions?->is_sadm || auth()->user()?->permissions?->can_dts_create_own_flow;

        if (!$hasPermission) {
            $this->toastMessage = 'Your account does not have permission to create its own transaction flow.';
            return;
        }

        $this->customFlowDocType = '';
        $this->customFlowSequence = [];
        $this->customFlowSelectedOffice = '';
        $this->customFlowFor = $this->allowCustomFlowScopeSelection ? 'user' : 'office';
        $this->customFlowHubOffices = [];
        $this->customFlowSelectedHubOffice = '';
        $this->customFlowHubSearch = '';
        $this->showCustomFlowModal = true;
    }

    /**
     * Creates a new to custom flow sequence record.
     * @return void
     */
    public function addToCustomFlowSequence(): void
    {
        if (empty($this->customFlowSelectedOffice)) {
            return;
        }
        
        $this->customFlowSequence[] = $this->customFlowSelectedOffice;
        $this->customFlowSelectedOffice = '';
    }

    /**
     * Deletes or deactivates the specified from custom flow sequence.
     *
     * @param int $index
     *
     * @return void
     */
    public function removeFromCustomFlowSequence(int $index): void
    {
        unset($this->customFlowSequence[$index]);
        $this->customFlowSequence = array_values($this->customFlowSequence);
    }

    /**
     * Reorders up custom flow sequence items.
     *
     * @param int $index
     *
     * @return void
     */
    public function moveUpCustomFlowSequence(int $index): void
    {
        if ($index > 0) {
            $temp = $this->customFlowSequence[$index];
            $this->customFlowSequence[$index] = $this->customFlowSequence[$index - 1];
            $this->customFlowSequence[$index - 1] = $temp;
        }
    }

    /**
     * Reorders down custom flow sequence items.
     *
     * @param int $index
     *
     * @return void
     */
    public function moveDownCustomFlowSequence(int $index): void
    {
        if ($index < count($this->customFlowSequence) - 1) {
            $temp = $this->customFlowSequence[$index];
            $this->customFlowSequence[$index] = $this->customFlowSequence[$index + 1];
            $this->customFlowSequence[$index + 1] = $temp;
        }
    }

    /**
     * Persists custom flow changes to the database.
     * @return void
     */
    public function saveCustomFlow(): void
    {
        $this->validate([
            'customFlowDocType' => 'required|string|max:255',
        ]);

        if (count($this->customFlowSequence) === 0) {
            $this->addError('customFlowSequence', 'You must add at least one office to the sequence.');
            return;
        }

        if (!$this->allowCustomFlowScopeSelection) {
            $this->customFlowFor = 'office';
        }

        try {
            DB::transaction(function () {
                $maxId = DB::table('dts_transaction_flow')->max('id') ?? 0;
                $flowId = $maxId + 1;
                $flowCode = 'FLOW-CUSTOM-' . time() . '-' . rand(100, 999);

                // Insert into dts_transaction_flow
                DB::table('dts_transaction_flow')->insert([
                    'id' => $flowId,
                    'flow_name' => trim($this->customFlowDocType),
                    'flow_code' => $flowCode,
                    'is_active' => true,
                    'flow_use' => 'issuances',
                    'flow_for' => $this->customFlowFor,
                    'added_by' => auth()->id() ?? 1,
                    'date_added' => now(),
                ]);

                // Insert sequence list
                foreach ($this->customFlowSequence as $rank => $officeCode) {
                    DB::table('dts_sequence_list')->insert([
                        'control_id' => $flowId,
                        'sequence_ranking' => $rank + 1,
                        'office_code' => $officeCode,
                    ]);
                }

                // Insert custom predefined HUB receiving offices
                if (in_array('[HUB]', $this->customFlowSequence) && count($this->customFlowHubOffices) > 0) {
                    $officesToSave = $this->customFlowHubOffices;
                    if (in_array('ALL', $officesToSave)) {
                        $allOffices = DB::table('sys_office')
                            ->where('is_active', true)
                            ->whereNotIn('office_code', ['ORIGIN', '[H]', '[HUB]', $this->userOfficeCode])
                            ->orderByRaw("COALESCE(cluster, 'ZZZZ') ASC")
                            ->orderBy('office_name', 'asc')
                            ->pluck('office_code')
                            ->toArray();
                        $officesToSave = $allOffices;
                    }
                    foreach ($officesToSave as $hOff) {
                        if ($hOff === $this->userOfficeCode || in_array($hOff, ['ORIGIN', '[H]', '[HUB]'])) {
                            continue;
                        }
                        DB::table('dts_hub_flow_datas')->insert([
                            'flow_owner' => $flowId,
                            'offices_hub' => $hOff,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                }

                $this->transaction_flow = $flowCode;
            });

            // Reload flows list
            $userOfficeId = auth()->user()?->details?->office_id;
            $this->flows = DB::table('dts_transaction_flow')
                ->where('is_active', true)
                ->whereIn('flow_use', ['issuances', 'none'])
                ->where('flow_name', 'not like', 'Flow for %')
                ->where(function($query) use ($userOfficeId) {
                    $query->where('flow_for', 'system')
                          ->orWhere(function($q) {
                              $q->where('flow_for', 'user')
                                ->where('added_by', auth()->id());
                          });
                    if ($userOfficeId) {
                        $query->orWhere(function($q) use ($userOfficeId) {
                            $q->where('flow_for', 'office')
                              ->whereExists(function($sub) use ($userOfficeId) {
                                  $sub->select(DB::raw(1))
                                      ->from(\Illuminate\Support\Facades\Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details')
                                      ->whereColumn('account_id', 'dts_transaction_flow.added_by')
                                      ->where('office_id', $userOfficeId);
                              });
                        });
                    }
                })
                ->orderBy('flow_name')
                ->get()
                ->map(fn($f) => (array)$f)
                ->toArray();

            $this->showCustomFlowModal = false;
            $this->updatedTransactionFlow($this->transaction_flow);

        } catch (\Exception $e) {
            $this->addError('customFlowDocType', 'Failed to save custom flow: ' . $e->getMessage());
        }
    }

    /**
     * Deletes or deactivates the specified cf office.
     *
     * @param int $index
     *
     * @return void
     */
    public function removeCfOffice(int $index): void
    {
        unset($this->cf_selected_offices[$index]);
        $this->cf_selected_offices = array_values($this->cf_selected_offices);
    }

    /**
     * Saves changes to the database.
     */
    public function save()
    {
        $this->rateLimitError = '';
        $rateCheck = \App\Services\RateLimiterService::check('dts_create');
        if (!$rateCheck['allowed']) {
            $this->rateLimitError = $rateCheck['message'];
            $this->addError('rate_limit', $rateCheck['message']);
            return;
        }

        if (empty($this->seq_number)) {
            $this->generateRandomSeq();
        }

        $rules = [
            'issuance_type' => 'required|string|in:NM,AM,EM,TO,OM,TR,EN,DES,TA,AO',
            'seq_number' => 'required|string|max:50',
            'subject' => 'required|string|max:500',
            'copy_furnished' => 'required|string|in:Yes,No',
            'cf_selected_offices' => 'nullable|array',
        ];

        if ($this->canTransactionFlow) {
            $rules['transaction_flow'] = 'required|string|exists:dts_transaction_flow,flow_code';
        }

        if ($this->hasHub || (!$this->canTransactionFlow && $this->canReceivingOffice)) {
            $rules['free_flow_receiving_offices'] = 'required|array|min:1';
        }

        $this->validate($rules, [
            'free_flow_receiving_offices.required' => 'Please select at least one receiving office.',
            'free_flow_receiving_offices.min' => 'Please select at least one receiving office.',
        ]);

        $sysTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
        $attCfg = DB::table($sysTbl)->whereIn('key', ['dts_enable_creation_attachment_issuances', 'dts_required_attachment_issuances', 'dts_required_upload_file'])->pluck('value', 'key');
        $this->enableCreationAttachment = ($attCfg['dts_enable_creation_attachment_issuances'] ?? 'true') !== 'false';
        $this->requireAttachment = array_key_exists('dts_required_attachment_issuances', $attCfg->all())
            ? ($attCfg['dts_required_attachment_issuances'] === 'true')
            : (($attCfg['dts_required_upload_file'] ?? 'false') === 'true');
        if ($this->enableCreationAttachment && $this->requireAttachment && !$this->uploadedFile) {
            $this->addError('uploadedFile', 'A PDF document attachment is required.');
            return;
        }
        if ($this->enableCreationAttachment && $this->uploadedFile) {
            $ext = strtolower((string) $this->uploadedFile->getClientOriginalExtension());
            if ($ext !== 'pdf') {
                $this->addError('uploadedFile', 'Only PDF files (.pdf) are allowed.');
                return;
            }
            $this->validate([
                'uploadedFile' => 'file|mimes:pdf|max:25600',
            ], [
                'uploadedFile.mimes' => 'Only PDF files (.pdf) are allowed.',
                'uploadedFile.max' => 'The PDF file must not exceed 25 MB.',
            ]);
        }

        $originOfficeCode = $this->userOfficeCode;
        $originOffice = DB::table('sys_office')->where('office_code', $originOfficeCode)->first();
        $clusterHead = null;
        if ($originOffice && $originOffice->cluster) {
            $cluster = \DB::table('sys_cluster')->where('cluster_code', $originOffice->cluster)->first();
            if ($cluster) {
                $clusterHead = $cluster->cluster_head;
            }
        }

        if ($this->canTransactionFlow) {
            $flowError = $this->validateTransactionFlow($originOfficeCode, $clusterHead);
            if ($flowError) {
                $this->addError('transaction_flow', $flowError);
                $this->toastMessage = $flowError;
                return;
            }
        }

        DB::beginTransaction();
        try {
            $attempts = 0;
            $controlNumber = '';
            $collision = false;

            do {
                $attempts++;
                if ($attempts > 1 || empty($this->seq_number)) {
                    $this->generateRandomSeq();
                    $this->generatedQrCode = null;
                }

                if (!$this->generatedQrCode) {
                    $this->generateQrCode();
                }

                $controlNumber = $this->issuance_type . '-' . now()->format('Y-m') . '-' . $this->seq_number;
                $collision = DB::table('dts_transaction_details')->where('control_number', $controlNumber)->exists();
            } while ($collision && $attempts < 5);

            if ($collision) {
                DB::rollBack();
                $this->addError('seq_number', 'High concurrency detected. Please click Create Transaction again.');
                return;
            }

            // Ensure the QR code exists in dts_qr_code and mark as used
            DB::table('dts_qr_code')->updateOrInsert(
                ['code_id' => $this->generatedQrCode],
                [
                    'qr_status' => 'used',
                    'created_at' => now(),
                ]
            );

            // Resolve or create requestor in dts_requestor_history
            $reqName = auth()->user()?->details ? (auth()->user()->details->first_name . ' ' . auth()->user()->details->last_name) : 'Authorized User';
            $reqPos = auth()->user()?->details?->job_position ?? '';
            $reqOffice = $this->userOfficeCode;

            $existingReq = DB::table('dts_requestor_history')
                ->where('requestor_name', $reqName)
                ->where('office', $reqOffice)
                ->first();

            if ($existingReq) {
                $requestorId = $existingReq->id;
                if (!empty($reqPos) && $existingReq->requestor_position !== $reqPos) {
                    DB::table('dts_requestor_history')
                        ->where('id', $existingReq->id)
                        ->update(['requestor_position' => $reqPos]);
                }
            } else {
                $requestorId = DB::table('dts_requestor_history')->insertGetId([
                    'requestor_name' => $reqName,
                    'requestor_position' => $reqPos,
                    'office' => $reqOffice,
                    'is_active' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $allSystemOffices = DB::table('sys_office')
                ->where('is_active', true)
                ->whereNotIn('office_code', ['ORIGIN', '[H]', '[HUB]'])
                ->orderByRaw("COALESCE(cluster, 'ZZZZ') ASC")
                ->orderBy('office_name', 'asc')
                ->pluck('office_code')
                ->toArray();

            $qrCodeId = $this->generatedQrCode;
            $transactionId = 'TRANS-' . strtoupper(Str::random(10));
            $originOfficeCode = $this->userOfficeCode;

            $isHubBroadcast = in_array('ALL', $this->free_flow_receiving_offices) || count($this->free_flow_receiving_offices) > 1;

            if (!$this->canTransactionFlow && $this->canReceivingOffice) {
                if ($isHubBroadcast) {
                    $this->flow_offices = ['ORIGIN', '[HUB]', 'ORIGIN'];
                } else {
                    $singleRecipient = $this->free_flow_receiving_offices[0] ?? null;
                    $this->flow_offices = ['ORIGIN', $singleRecipient, 'ORIGIN'];
                }
                $flow = null;
            } else {
                $flow = DB::table('dts_transaction_flow')->where('flow_code', $this->transaction_flow)->first();
            }
            
            $originOffice = DB::table('sys_office')->where('office_code', $originOfficeCode)->first();
            $clusterHead = null;
            if ($originOffice && $originOffice->cluster) {
                $cluster = \DB::table('sys_cluster')->where('cluster_code', $originOffice->cluster)->first();
                if ($cluster) {
                    $clusterHead = $cluster->cluster_head;
                }
            }

            $this->flow_offices = $this->ensureOriginBounds($this->flow_offices, $originOfficeCode);

            $resolvedOffices = [];
            foreach ($this->flow_offices as $officeCode) {
                $resolved = $officeCode;
                if ($officeCode === 'ORIGIN') {
                    $resolved = $originOfficeCode;
                } elseif ($officeCode === '[H]') {
                    $resolved = $clusterHead ?: $originOfficeCode;
                } elseif ($officeCode === '[HUB]') {
                    $resolved = '[HUB]';
                }
                
                if (empty($resolvedOffices) || end($resolvedOffices) !== $resolved) {
                    $resolvedOffices[] = $resolved;
                }
            }

            if (count($resolvedOffices) <= 2) {
                DB::rollBack();
                $count = count($resolvedOffices);
                $officeText = $count === 1 ? '1 office' : "{$count} offices";
                $error = "Incomplete transaction flow being only has {$officeText}, on which is insufficient to be a transaction.";
                $this->addError('transaction_flow', $error);
                $this->toastMessage = $error;
                return;
            }

            // Always create custom copied flow
            $flowCode = 'FLOW-CUSTOM-' . strtoupper(Str::random(10));
            $maxId = DB::table('dts_transaction_flow')->max('id') ?? 0;
            $newFlowId = $maxId + 1;

            $flowName = (!$this->canTransactionFlow && $this->canReceivingOffice)
                ? ($isHubBroadcast ? 'Hub Broadcast Flow for ' . $controlNumber : 'Linear Flow to ' . ($this->free_flow_receiving_offices[0] ?? 'Unit') . ' for ' . $controlNumber)
                : ('Flow for ' . $controlNumber . ' (' . $flowCode . ')');

            DB::table('dts_transaction_flow')->insert([
                'flow_code' => $flowCode,
                'flow_name' => $flowName,
                'id' => $newFlowId,
                'is_active' => 1,
                'added_by' => auth()->id() ?? 1,
                'date_added' => now(),
                'flow_use' => 'issuances',
                'flow_for' => 'system',
                'referenced_flow' => $flow ? ('REF-' . (str_starts_with($flow->flow_code, 'FLOW-PREDEFINED') || str_starts_with($flow->flow_code, 'PREDEFINED') ? 'PREDEFINED' : 'CUSTOM') . '-' . $flow->id) : null,
            ]);

            $sysSettingsTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
            $autoFwdSetting = DB::table($sysSettingsTbl)->where('key', 'dts_auto_forward_created_transaction')->value('value');
            $shouldAutoForward = ($autoFwdSetting !== 'false') && (count($resolvedOffices) > 1);

            $isOutsideWorkingHours = \App\Services\DtsWorkingHoursService::isEnabled() && !\App\Services\DtsWorkingHoursService::isWithinWorkingHours();
            if ($isOutsideWorkingHours) {
                $shouldAutoForward = false;
            }

            $nextOfficeCode = $resolvedOffices[1] ?? $originOfficeCode;
            $currentOffice = $shouldAutoForward ? $nextOfficeCode : ($resolvedOffices[0] ?? $originOfficeCode);
            $initialSequence = $shouldAutoForward ? 2 : 1;

            foreach ($this->flow_offices as $rank => $officeCode) {
                $toSave = $officeCode;
                if ($officeCode === $originOfficeCode) {
                    $toSave = 'ORIGIN';
                } elseif ($officeCode === $clusterHead) {
                    $toSave = '[H]';
                } elseif ($officeCode === '[HUB]') {
                    $toSave = '[HUB]';
                }

                DB::table('dts_sequence_list')->insert([
                    'control_id' => $newFlowId,
                    'sequence_ranking' => $rank + 1,
                    'office_code' => $toSave,
                    'date_in' => ($rank === 0) ? now() : null,
                    'account_received' => ($rank === 0) ? auth()->id() : null,
                    'date_out' => ($rank === 0 && $shouldAutoForward) ? now() : null,
                    'account_forwarded' => ($rank === 0 && $shouldAutoForward) ? auth()->id() : null,
                    'action_needed' => ($rank === 0) ? 'Created' : null,
                    'note' => ($rank === 0) ? ($isOutsideWorkingHours ? 'Created outside working hours. Scheduled for dispatch at ' . \App\Services\DtsWorkingHoursService::getNextWorkingHoursStart()->format('M d, Y g:i A') : ($shouldAutoForward ? 'Created & auto-forwarded transaction' : 'Created issuance transaction')) : null,
                    'total_time_received' => ($rank === 0) ? '-' : null,
                    'total_time_completed' => null,
                ]);
            }

            // Resolve Hub recipient offices
            $finalHubOffices = [];
            if ($this->hasHub && count($this->free_flow_receiving_offices) > 0) {
                foreach ($this->free_flow_receiving_offices as $hOffice) {
                    if ($hOffice === 'ALL') {
                        foreach ($allSystemOffices as $oCode) {
                            if ($oCode !== $originOfficeCode && !in_array($oCode, ['ORIGIN', '[H]', '[HUB]'])) {
                                $finalHubOffices[] = $oCode;
                            }
                        }
                    } else {
                        if ($hOffice !== $originOfficeCode && !in_array($hOffice, ['ORIGIN', '[H]', '[HUB]'])) {
                            $finalHubOffices[] = $hOffice;
                        }
                    }
                }
                $finalHubOffices = array_values(array_unique(array_filter($finalHubOffices)));
                if (count($finalHubOffices) > 0) {
                    $orderedHubOffices = DB::table('sys_office')
                        ->whereIn('office_code', $finalHubOffices)
                        ->orderByRaw("COALESCE(cluster, 'ZZZZ') ASC")
                        ->orderBy('office_name', 'asc')
                        ->pluck('office_code')
                        ->toArray();
                    if (!empty($orderedHubOffices)) {
                        $finalHubOffices = $orderedHubOffices;
                    }
                }
            }

            // Resolve Copy Furnished offices
            $finalCfOffices = [];
            if ($this->copy_furnished === 'Yes' && count($this->cf_selected_offices) > 0) {
                foreach ($this->cf_selected_offices as $cfOffice) {
                    if ($cfOffice === 'ALL') {
                        foreach ($allSystemOffices as $oCode) {
                            if ($oCode !== $originOfficeCode && !in_array($oCode, ['ORIGIN', '[H]', '[HUB]'])) {
                                $finalCfOffices[] = $oCode;
                            }
                        }
                    } else {
                        if ($cfOffice !== $originOfficeCode && !in_array($cfOffice, ['ORIGIN', '[H]', '[HUB]'])) {
                            $finalCfOffices[] = $cfOffice;
                        }
                    }
                }
                $finalCfOffices = array_values(array_unique(array_filter($finalCfOffices)));
            }

            $allIndexedOffices = array_values(array_unique(array_filter(array_merge($finalHubOffices, $finalCfOffices))));

            $copyFilledId = null;
            if (count($allIndexedOffices) > 0) {
                $assignOfficesId = (DB::table('dts_copy_filled_transaction')->max('assign_offices_id') ?? 1000) + 1;
                $copyFilledId = DB::table('dts_copy_filled_transaction')->insertGetId([
                    'control_num' => $controlNumber,
                    'total_office' => count($allIndexedOffices),
                    'assign_offices_id' => $assignOfficesId,
                    'data_created' => now(),
                    'date_modified' => now(),
                ]);

                foreach ($allIndexedOffices as $offCode) {
                    DB::table('dts_copy_filled_to_office')->insert([
                        'control_id' => $assignOfficesId,
                        'office_code' => $offCode,
                    ]);
                }
            }

            $docDir = null;
            if ($this->enableCreationAttachment && $this->uploadedFile) {
                $docId = 'DOC-' . strtoupper(Str::random(8));
                $originalName = $this->uploadedFile->getClientOriginalName() ?: 'attached_document.pdf';
                $uploadResult = \App\Services\DocumentStorageService::storeUpload(
                    $this->uploadedFile,
                    'DTS',
                    auth()->user(),
                    $docId,
                    $originalName
                );
                $docDir = $uploadResult['document_path'] ?? null;
            }

            // Insert into dts_transactions
            DB::table('dts_transactions')->insert([
                'transaction_id' => $transactionId,
                'enable_notif' => 1,
                'trans_type' => 'memorandom',
                'doc_dir' => $docDir,
                'qr_code' => $qrCodeId,
                'current_office' => $currentOffice,
                'status' => 'ongoing',
                'sequence' => $initialSequence,
                'pending_working_hours_dispatch' => $isOutsideWorkingHours,
            ]);

            // Insert into dts_transaction_details
            DB::table('dts_transaction_details')->insert([
                'id' => $transactionId,
                'type' => 'memorandom',
                'created_by' => auth()->id(),
                'originated_from' => $originOfficeCode,
                'requestor_id' => $requestorId,
                'source_office' => null,
                'subject' => $this->subject,
                'classification' => null,
                'action_needed' => 'For action / dissemination',
                'current_office_hold' => $currentOffice,
                'status' => 'ongoing',
                'document_password' => null,
                'email_access' => null,
                'transaction_flow' => $flowCode,
                'is_active' => 1,
                'date_created' => now(),
                'control_number' => $controlNumber,
                'copy_filled_id' => $copyFilledId ?: null,
            ]);

            $originOfficeName = DB::table('sys_office')->where('office_code', $originOfficeCode)->value('office_name') ?: $originOfficeCode;

            // Step 1 log: Origin Office
            DB::table('dts_transaction_logs')->insert([
                'transaction_id' => $transactionId,
                'office_code' => $originOfficeCode,
                'type' => 'received',
                'date_in' => now(),
                'date_out' => $shouldAutoForward ? now() : null,
                'notes' => $isOutsideWorkingHours
                    ? 'Issuance transaction created outside working hours. Scheduled for dispatch at ' . \App\Services\DtsWorkingHoursService::getNextWorkingHoursStart()->format('M d, Y g:i A')
                    : ($shouldAutoForward ? 'Created & auto-forwarded transaction' : 'Created issuance transaction'),
                'performed_by' => auth()->id(),
            ]);

            if ($shouldAutoForward) {
                if ($nextOfficeCode === '[HUB]' && count($finalHubOffices) > 0) {
                    // Office 1 uses the original transaction
                    $primaryHubOffice = $finalHubOffices[0];
                    DB::table('dts_transactions')->where('transaction_id', $transactionId)->update(['current_office' => $primaryHubOffice]);
                    DB::table('dts_transaction_details')->where('id', $transactionId)->update(['current_office_hold' => $primaryHubOffice]);

                    DB::table('dts_transaction_logs')->insert([
                        'transaction_id' => $transactionId,
                        'office_code' => $primaryHubOffice,
                        'type' => 'forwarded',
                        'date_in' => null,
                        'date_out' => null,
                        'notes' => 'Dispatched via Office Hub [HUB] (Primary)',
                        'performed_by' => auth()->id(),
                    ]);
                    \App\Services\DtsNotificationService::notifyWaitingToBeReceived($primaryHubOffice, $controlNumber, $transactionId);

                    // Offices 2..N are divided into child transactions with hyphenated suffixes (-1, -2, ...)
                    for ($i = 1; $i < count($finalHubOffices); $i++) {
                        $childOffice = $finalHubOffices[$i];
                        $childSeq = $this->seq_number . '-' . $i;
                        $childControlNumber = $this->issuance_type . '-' . now()->format('Y-m') . '-' . $childSeq;
                        $childQrCode = \App\Services\DtsQrCodeService::generate($this->issuance_type, $childSeq);
                        $childTransId = 'TRANS-' . strtoupper(Str::random(10));

                        // Insert child into dts_transactions
                        DB::table('dts_transactions')->insert([
                            'transaction_id' => $childTransId,
                            'enable_notif' => 1,
                            'trans_type' => 'memorandom',
                            'doc_dir' => $docDir,
                            'qr_code' => $childQrCode,
                            'current_office' => $childOffice,
                            'status' => 'ongoing',
                            'sequence' => $initialSequence,
                        ]);

                        // Insert child into dts_transaction_details
                        DB::table('dts_transaction_details')->insert([
                            'id' => $childTransId,
                            'type' => 'memorandom',
                            'created_by' => auth()->id(),
                            'originated_from' => $originOfficeCode,
                            'requestor_id' => $requestorId,
                            'source_office' => null,
                            'subject' => $this->subject,
                            'classification' => null,
                            'action_needed' => 'For action / dissemination',
                            'current_office_hold' => $childOffice,
                            'status' => 'ongoing',
                            'document_password' => null,
                            'email_access' => null,
                            'transaction_flow' => $flowCode,
                            'is_active' => 1,
                            'date_created' => now(),
                            'control_number' => $childControlNumber,
                            'copy_filled_id' => $copyFilledId ?: null,
                        ]);

                        // Step 1 log: Origin office
                        DB::table('dts_transaction_logs')->insert([
                            'transaction_id' => $childTransId,
                            'office_code' => $originOfficeCode,
                            'type' => 'received',
                            'date_in' => now(),
                            'date_out' => now(),
                            'notes' => 'Created & auto-forwarded child transaction',
                            'performed_by' => auth()->id(),
                        ]);

                        // Step 2 log: Child recipient office
                        DB::table('dts_transaction_logs')->insert([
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
                } else {
                    DB::table('dts_transaction_logs')->insert([
                        'transaction_id' => $transactionId,
                        'office_code' => $nextOfficeCode,
                        'type' => 'forwarded',
                        'date_in' => null,
                        'date_out' => null,
                        'notes' => 'Forwarded from ' . $originOfficeName,
                        'performed_by' => auth()->id(),
                    ]);
                    \App\Services\DtsNotificationService::notifyWaitingToBeReceived($nextOfficeCode, $controlNumber, $transactionId);
                }

                $userFirstName = auth()->user()?->details?->first_name ?: (auth()->user()?->username ?: 'User');
                \App\Services\DtsNotificationService::notifyForwarded($originOfficeCode, $userFirstName, $controlNumber, $transactionId);
            }

            DB::commit();

            // Save summary for modal
            $this->createdTransactionSummary = [
                'control_number' => $controlNumber,
                'subject' => $this->subject,
                'requestor' => $reqName,
                'requestor_position' => $reqPos,
                'qr_code' => $this->generatedQrCode,
                'office' => $this->userOfficeCode,
                'type' => 'Issuance (' . $this->issuance_type . ')' . ($this->hasHub ? ' - Hub Multi-Mode' : ' - Linear'),
            ];

            // Reset form
            $this->seq_number = '';
            $this->subject = '';
            $this->transaction_flow = '';
            $this->receiving_office = '';
            $this->copy_furnished = 'Yes';
            $this->cf_selected_offices = [];
            $this->free_flow_receiving_offices = [];
            $this->receiving_search = '';
            $this->cf_search = '';
            $this->generatedQrCode = null;
            $this->availabilityMessage = '';
            $this->isAvailable = null;
            $this->flow_offices = [];
            $this->uploadedFile = null;

            $this->showSuccessModal = true;
            $this->dispatch('dts-transaction-updated');

        } catch (\Exception $e) {
            DB::rollBack();
            $this->addError('seq_number', 'Error creating transaction: ' . $e->getMessage());
        }
    }
};
?>

@push('styles')
    @vite(['resources/css/dts/create.css'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
@endpush

<div class="rms-container {{ \App\Helpers\SiteGuideHelper::isEnabledForUser() ? '' : 'dts-guides-off' }}">

    <!-- Breadcrumb -->
    <div class="dts-create-breadcrumb">
        <span>Transactions</span>
        <span class="dts-bc-sep">&rsaquo;</span>
        <span class="dts-bc-current">Create Transaction</span>
    </div>

    <!-- Header Section -->
    <div class="rms-header dts-cspc-banner-header">
        <div class="dts-cspc-banner-left">
            <div class="dts-cspc-banner-icon" aria-hidden="true">
                <i class="fa-regular fa-file-lines"></i>
            </div>
            <div class="dts-cspc-banner-text">
                <h2>Create Transaction</h2>
                <div class="dts-cspc-banner-sub">Issuances</div>
                <p class="dts-cspc-banner-desc">Create a new Issuance document transaction</p>
            </div>
        </div>
        <div class="dts-cspc-banner-ribbon" aria-hidden="true"></div>
    </div>

    @if(\App\Services\DtsWorkingHoursService::isEnabled() && !\App\Services\DtsWorkingHoursService::isWithinWorkingHours())
        <div style="margin-bottom: 20px; padding: 14px 18px; background: #fffbeb; border: 1.5px solid #fcd34d; border-radius: 8px; color: #92400e; font-size: 13px; font-weight: 500; display: flex; align-items: flex-start; gap: 12px; box-shadow: 0 1px 3px rgba(245, 158, 11, 0.1);">
            <i class="fa-solid fa-clock-rotate-left" style="font-size: 18px; color: #d97706; margin-top: 2px; flex-shrink: 0;"></i>
            <div>
                <strong style="color: #92400e; font-size: 13.5px; display: block; margin-bottom: 2px;">Outside Working Hours Notice</strong>
                <span style="color: #b45309; font-size: 12.5px; line-height: 1.45;">
                    {{ \App\Services\DtsWorkingHoursService::getCreationNoticeBanner() }}
                </span>
            </div>
        </div>
    @endif

    @if ($rateLimitError)
        <div style="margin-bottom: 20px; padding: 14px 18px; background: #fef2f2; border: 1.5px solid #fca5a5; border-radius: 8px; color: #991b1b; font-size: 13px; font-weight: 500; display: flex; align-items: center; gap: 12px; box-shadow: 0 1px 3px rgba(220, 38, 38, 0.1);">
            <i class="fa-solid fa-triangle-exclamation" style="font-size: 18px; color: #dc2626; flex-shrink: 0;"></i>
            <span>{{ $rateLimitError }}</span>
        </div>
    @endif

    <!-- Issuances Form -->
    <form class="rms-form" wire:submit.prevent="save">
            
            <!-- Form Fields -->
            <div>
                    <!-- Control Number Selection Dropdown and Input -->
                    <div class="control-wrapper dts-control-card">
                        <div class="dts-section-head">
                            <span class="dts-section-num">#</span>
                            <i class="fa-solid fa-hashtag dts-section-ico" aria-hidden="true"></i>
                            <div class="dts-section-meta">
                                <div class="dts-section-title">Control Number</div>
                                <div class="dts-section-sub">Select the issuance type and optionally assign or verify a custom sequence number.</div>
                            </div>
                        </div>
                        <div class="dts-control-card-body">
                        <label class="control-label">Control Number Type:</label>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                            <select wire:model.live="issuance_type" class="select-input" style="max-width: 240px; height: 32px; padding: 2px 6px;">
                                <option value="NM">Numbered Memo (NM)</option>
                                <option value="AM">Admin Memo (AM)</option>
                                <option value="EM">Executive Memo (EM)</option>
                                <option value="TO">Travel Order (TO)</option>
                                <option value="OM">Office Memo (OM)</option>
                                <option value="TR">Transmittal (TR)</option>
                                <option value="EN">Endorsement (EN)</option>
                                <option value="DES">Designation (DES)</option>
                                <option value="TA">Travel Authority (TA)</option>
                                <option value="AO">Admin Order (AO)</option>
                            </select>

                            @if((auth()->user()?->permissions?->is_sadm ?? false) || (auth()->user()?->permissions?->can_dts_modify_issuance_control_no ?? false))
                                <div style="display: flex; align-items: center; max-width: 300px; border: 1px solid #ced4da; border-radius: 4px; overflow: hidden; background: #e9ecef; height: 32px; box-sizing: border-box;">
                                    <span style="padding: 0 10px; font-family: 'Inter', sans-serif; font-size: 13px; color: #495057; font-weight: 600; border-right: 1px solid #ced4da; user-select: none; line-height: 30px;">
                                        {{ $issuance_type }}-{{ now()->format('Y-m') }}-
                                    </span>
                                    <input type="text" wire:model.live="seq_number" class="text-input" placeholder="0001" style="flex: 1; border: none; height: 100%; padding: 0 8px; font-size: 13px; background: transparent; outline: none; box-shadow: none;">
                                </div>
                                @if(empty($seq_number))
                                    <button type="button" wire:click="generateRandomSeq" class="btn-primary" style="padding: 0 12px; height: 32px; font-size: 12px; background-color: #3b82f6; border-radius: 4px;">
                                        Generate
                                    </button>
                                @else
                                    <button type="button" wire:click="checkAvailability" class="btn-primary" style="padding: 0 12px; height: 32px; font-size: 12px; background-color: #4b5563; border-radius: 4px;">
                                        Check Availability
                                    </button>
                                @endif
                            @else
                                <span style="font-size: 13px; font-weight: 600; color: #4b5563; font-family: 'Inter', sans-serif;">-{{ now()->format('Y-m') }}-{{ $seq_number ?: 'Auto' }}</span>
                            @endif
                        </div>
                        @if((auth()->user()?->permissions?->is_sadm ?? false) || (auth()->user()?->permissions?->can_dts_modify_issuance_control_no ?? false))
                            @if($availabilityMessage)
                                <span style="font-size: 12px; margin-top: 4px; display: block; font-weight: 600; color: {{ $isAvailable ? '#10b981' : '#dc2626' }};">
                                    {{ $availabilityMessage }}
                                </span>
                            @endif
                            @error('seq_number')
                                <span class="error-msg" style="color: #dc2626; font-size: 12px; margin-top: 4px; display: block;">{{ $message }}</span>
                            @enderror
                        @endif
                        </div>
                    </div>

                <!-- 2-Column Renovated Issuances Layout -->
                <div class="dts-create-grid">
                    <!-- LEFT COLUMN: Subject, Receiving Office(s) / Hub, & Copy Furnished -->
                    <div class="dts-create-col-left">
                        <div class="dts-section-head">
                            <span class="dts-section-num">1</span>
                            <i class="fa-regular fa-user dts-section-ico" aria-hidden="true"></i>
                            <div class="dts-section-meta">
                                <div class="dts-section-title">Requestor Information</div>
                                <div class="dts-section-sub">Provide the details of the issuing requestor and document subject.</div>
                            </div>
                        </div>
                        <!-- Subject field -->
                        <div class="dts-field-group">
                            <label class="input-label">Subject:</label>
                            <textarea wire:model="subject" class="textarea-input subject-area dts-full-input" placeholder="Enter subject..." rows="4" maxlength="500"></textarea>
                            @error('subject')
                                <span class="error-msg" style="color: #dc2626; font-size: 12px; margin-top: 4px; display: block;">{{ $message }}</span>
                            @enderror
                        </div>

                        @if($canTransactionFlow && $this->hasHub)
                            <!-- DYNAMIC OFFICE HUB [HUB] RECEIVING BOX (Visible when [HUB] is in flow) -->
                            <div class="dts-field-group">
                                <div style="width: 100%; box-sizing: border-box; padding: 16px; border: 1.5px solid #93c5fd; border-radius: 10px; background-color: #eff6ff;">
                                    <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 8px; flex-wrap: wrap;">
                                        <span style="background: #2563eb; color: #fff; padding: 3px 9px; border-radius: 6px; font-size: 11px; font-weight: 700;">
                                            <i class="fa-solid fa-bolt"></i> [HUB] Office Hub
                                        </span>
                                        <span style="font-size: 12px; color: #1e40af; font-weight: 600;">Multi-Mode Broadcast Recipients</span>
                                    </div>

                                    <p style="font-size: 11.5px; color: #3b82f6; margin-top: 0; margin-bottom: 12px; line-height: 1.4;">
                                        When this transaction reaches the <strong>[HUB]</strong> stage in the routing sequence, it will broadcast simultaneously to all designated receiving offices below.
                                    </p>

                                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 10px; flex-wrap: wrap;">
                                        <button type="button" wire:click="openHubModal" class="ia-btn ia-btn-collective {{ (count($free_flow_receiving_offices) > 0) ? 'is-active' : '' }}" style="display: inline-flex; align-items: center; gap: 8px; height: 36px; padding: 0 16px; font-size: 12.5px; font-weight: 700; border-radius: 8px; cursor: pointer; background: {{ (count($free_flow_receiving_offices) > 0) ? '#eff6ff' : '#ffffff' }}; color: {{ (count($free_flow_receiving_offices) > 0) ? '#1d4ed8' : '#334155' }}; border: 1.5px solid {{ (count($free_flow_receiving_offices) > 0) ? '#93c5fd' : '#cbd5e1' }}; box-shadow: 0 1px 3px rgba(0,0,0,0.08);">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                <path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"></path>
                                                <path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"></path>
                                                <path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"></path>
                                                <path d="M10 6h4"></path>
                                                <path d="M10 10h4"></path>
                                                <path d="M10 14h4"></path>
                                                <path d="M10 18h4"></path>
                                            </svg>
                                            <span>Office Hub [ {{ in_array('ALL', $free_flow_receiving_offices) ? 'All Offices' : count($free_flow_receiving_offices) }} selected ]</span>
                                        </button>

                                        <div style="display: flex; gap: 8px;">
                                            <button type="button" wire:click="selectAllReceivingOffices" style="background: none; border: none; font-size: 11.5px; color: #2563eb; font-weight: 600; cursor: pointer; text-decoration: underline;">Select All Units</button>
                                            @if(count($free_flow_receiving_offices) > 0)
                                                <button type="button" wire:click="clearReceivingOffices" style="background: none; border: none; font-size: 11.5px; color: #dc2626; font-weight: 600; cursor: pointer; text-decoration: underline;">Clear</button>
                                            @endif
                                        </div>
                                    </div>

                                    @if(count($free_flow_receiving_offices) > 0)
                                        <div style="display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 4px;">
                                            @foreach($free_flow_receiving_offices as $index => $code)
                                                @php
                                                    $rList = array_merge([
                                                        ['office_code' => 'ALL', 'office_name' => 'All Offices / Units']
                                                    ], $offices);
                                                    $officeName = collect($rList)->firstWhere('office_code', $code)['office_name'] ?? $code;
                                                @endphp
                                                <span class="badge" style="display: inline-flex; align-items: center; gap: 6px; background-color: #ffffff; color: #1e40af; border: 1px solid #bfdbfe; padding: 4px 10px; border-radius: 6px; font-size: 11.5px; font-weight: 600; box-shadow: 0 1px 2px rgba(0,0,0,0.05);">
                                                    <i class="fa-solid fa-building" style="font-size: 10px; color: #3b82f6;"></i>
                                                    {{ $officeName }}
                                                    <button type="button" wire:click="removeFreeFlowOffice({{ $index }})" style="border: none; background: none; color: #64748b; cursor: pointer; font-weight: bold; font-size: 13px; padding: 0 2px; line-height: 1;">&times;</button>
                                                </span>
                                            @endforeach
                                        </div>
                                    @endif

                                    @error('free_flow_receiving_offices')
                                        <span class="error-msg" style="color: #dc2626; font-size: 12px; margin-top: 6px; display: block;">{{ $message }}</span>
                                    @enderror
                                </div>
                            </div>
                        @elseif($canTransactionFlow && $canReceivingOffice)
                            <!-- Optional Single Receiving Office when no [HUB] in flow -->
                            <div class="dts-field-group">
                                <label class="input-label">Receiving Office(s)</label>
                                <select wire:model="receiving_office" class="select-input dts-full-input">
                                    <option value="">Receiving Office(s)</option>
                                    <option value="All Units">All Units</option>
                                    @foreach($offices as $office)
                                        @if(($office['office_code'] ?? '') !== '[HUB]')
                                            <option value="{{ $office['office_code'] }}">{{ $office['office_name'] }} ({{ $office['office_code'] }})</option>
                                        @endif
                                    @endforeach
                                </select>
                                @error('receiving_office')
                                    <span class="error-msg" style="color: #dc2626; font-size: 12px; margin-top: 4px; display: block;">{{ $message }}</span>
                                @enderror
                            </div>
                        @endif
                    </div>

                    <!-- RIGHT COLUMN: Transaction Flow, Live Flow Display (or Dedicated Receiving Offices) & Copy Furnished Offices -->
                    <div class="dts-create-col-right">
                        <div class="dts-section-head">
                            <span class="dts-section-num">2</span>
                            <i class="fa-regular fa-file-lines dts-section-ico" aria-hidden="true"></i>
                            <div class="dts-section-meta">
                                <div class="dts-section-title">Document Details &amp; Routing</div>
                                <div class="dts-section-sub">Specify the transaction routing flow or receiving offices, and add copy furnished offices.</div>
                            </div>
                        </div>
                        @if($canTransactionFlow)
                            <!-- Transaction Path field -->
                            <div class="dts-field-group">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px; gap: 8px;">
                                    <label class="input-label" style="margin: 0;">Transaction Flow / Path</label>
                                    @if(empty($transaction_flow))
                                        <a href="#" wire:click.prevent="openCustomFlowCreator" style="font-size: 11.5px; color: #2563eb; text-decoration: none; font-weight: 600;">Flow Can't be found?</a>
                                    @endif
                                </div>
                                <select wire:model.live="transaction_flow" class="select-input dts-full-input">
                                    <option value="">Select Path</option>
                                    @foreach($flows as $flow)
                                        <option value="{{ $flow['flow_code'] }}">{{ $flow['flow_name'] }} ({{ $flow['flow_code'] }})</option>
                                    @endforeach
                                </select>
                                @error('transaction_flow')
                                    <span class="error-msg" style="color: #dc2626; font-size: 12px; margin-top: 4px; display: block;">{{ $message }}</span>
                                @enderror
                            </div>

                            <!-- Live Inline Flow Diagram Display Panel (100% Client-Side Instant Editing) -->
                            <div
                                x-data="{
                                    steps: @entangle('flow_offices'),
                                    allOffices: @js($offices),
                                    addSearch: '',
                                    addCode: '',
                                    addOpen: false,
                                    expanded: false,
                                    draggingIdx: null,
                                    dropSlot: null,
                                    get filteredOffices() {
                                        const q = this.addSearch.trim().toLowerCase();
                                        if (!q) return this.allOffices;
                                        return this.allOffices.filter(o =>
                                            (o.office_name || '').toLowerCase().includes(q) ||
                                            (o.office_code || '').toLowerCase().includes(q)
                                        );
                                    },
                                    officeName(code) {
                                        if (code === '[HUB]') return 'Office Hub (Multi-Mode Broadcast)';
                                        const found = this.allOffices.find(o => o.office_code === code);
                                        return found ? found.office_name : code;
                                    },
                                    pickOffice(off) {
                                        this.addCode = off.office_code;
                                        this.addSearch = off.office_name + ' (' + off.office_code + ')';
                                        this.addOpen = false;
                                    },
                                    addStep() {
                                        let code = this.addCode;
                                        if (!code && this.addSearch.trim()) {
                                            const q = this.addSearch.trim().toLowerCase();
                                            const match = this.allOffices.find(o =>
                                                (o.office_code || '').toLowerCase() === q ||
                                                (o.office_name || '').toLowerCase() === q ||
                                                ((o.office_name || '') + ' (' + (o.office_code || '') + ')').toLowerCase() === q
                                            );
                                            if (match) code = match.office_code;
                                        }
                                        if (!code) return;
                                        this.steps = [...(this.steps || []), code];
                                        this.addCode = '';
                                        this.addSearch = '';
                                        this.addOpen = false;
                                    },
                                    removeStep(idx) {
                                        if (!this.steps || this.steps.length <= 1) return;
                                        const next = [...this.steps];
                                        next.splice(idx, 1);
                                        this.steps = next;
                                    },
                                    onCardDragOver(idx, ev) {
                                        if (this.draggingIdx === null) return;
                                        const rect = ev.currentTarget.getBoundingClientRect();
                                        const before = ev.clientY < (rect.top + rect.height / 2);
                                        this.dropSlot = before ? idx : idx + 1;
                                    },
                                    shouldShowGap(slot) {
                                        return this.draggingIdx !== null
                                            && this.dropSlot === slot
                                            && slot !== this.draggingIdx
                                            && slot !== this.draggingIdx + 1;
                                    },
                                    commitDrop() {
                                        if (this.draggingIdx !== null && this.dropSlot !== null && Array.isArray(this.steps)) {
                                            const from = this.draggingIdx;
                                            const to = this.dropSlot > from ? this.dropSlot - 1 : this.dropSlot;
                                            if (to !== from && from >= 0 && from < this.steps.length && to >= 0 && to < this.steps.length) {
                                                const next = [...this.steps];
                                                const [moved] = next.splice(from, 1);
                                                next.splice(to, 0, moved);
                                                this.steps = next;
                                            }
                                        }
                                        this.draggingIdx = null;
                                        this.dropSlot = null;
                                    }
                                }"
                                x-on:keydown.escape.window="if (expanded) { expanded = false; }"
                                :class="{ 'dts-flow-expanded-backdrop': expanded }"
                                x-on:click.self="if (expanded) { expanded = false; }"
                            >
                            <div class="dts-flow-display-panel" :class="{ 'dts-flow-display-panel--expanded': expanded }">
                                <div class="dts-flow-display-header">
                                    <div style="display: flex; align-items: center; gap: 8px;">
                                        <i class="fa-solid fa-diagram-project" style="color: #2563eb; font-size: 13px;"></i>
                                        <span class="dts-flow-display-title">Flow Diagram</span>
                                        @if(!empty($transaction_flow))
                                            <span class="dts-flow-step-pill" x-show="steps && steps.length > 0" x-text="(steps ? steps.length : 0) + ((steps && steps.length === 1) ? ' step' : ' steps')"></span>
                                        @endif
                                    </div>
                                    @if(!empty($transaction_flow))
                                        <div style="display: flex; align-items: center; gap: 6px;">
                                            <button type="button" wire:click="resetFlowToDefault" class="dts-flow-mini-btn" title="Reset flow to default">
                                                <i class="fa-solid fa-rotate-left"></i> Reset
                                            </button>
                                            <button type="button" x-on:click="expanded = !expanded" class="dts-flow-mini-btn" :title="expanded ? 'Collapse flow view' : 'Expand flow view'">
                                                <i class="fa-solid" :class="expanded ? 'fa-down-left-and-up-right-to-center' : 'fa-up-right-and-down-left-from-center'"></i>
                                                <span x-text="expanded ? 'Collapse' : 'Expand'">Expand</span>
                                            </button>
                                        </div>
                                    @endif
                                </div>

                                <div class="dts-flow-display-body">
                                    @if(empty($transaction_flow))
                                        <div class="dts-flow-empty">
                                            <div class="dts-flow-empty-icon">
                                                <i class="fa-solid fa-route"></i>
                                            </div>
                                            <div class="dts-flow-empty-title">No Routing Flow Selected</div>
                                            <div class="dts-flow-empty-sub">Select a <strong>Transaction Flow / Path</strong> above to preview and customize the routing sequence live here.</div>
                                        </div>
                                    @else
                                        <!-- Top Add Office Bar (0ms Client-Side Search & Add) -->
                                        <div class="dts-flow-add-bar">
                                            <span class="dts-flow-add-label">
                                                <i class="fa-solid fa-building-circle-arrow-right"></i>
                                                <span>Add Office</span>
                                            </span>
                                            <div @click.outside="addOpen = false" style="position: relative; flex: 1; min-width: 0;">
                                                <input type="text"
                                                       class="dts-flow-add-input"
                                                       placeholder="Search office to add..."
                                                       x-model="addSearch"
                                                       x-on:input="addCode = ''; addOpen = true"
                                                       x-on:focus="addOpen = true"
                                                       x-on:keydown.enter.prevent="addStep()"
                                                       autocomplete="off">
                                                <div x-show="addOpen" class="dts-custom-dropdown" style="top: 34px; max-height: 170px; display: none;">
                                                    <template x-for="off in filteredOffices" :key="off.office_code">
                                                        <div x-on:click="pickOffice(off)" class="dts-dropdown-item" style="font-size: 11.5px;">
                                                            <span style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" x-text="off.office_name"></span>
                                                            <span style="color: #64748b; font-weight: 600; flex-shrink: 0;" x-text="off.office_code"></span>
                                                        </div>
                                                    </template>
                                                    <div x-show="filteredOffices.length === 0" class="dts-dropdown-empty" style="font-size: 11.5px;">
                                                        No offices found
                                                    </div>
                                                </div>
                                            </div>
                                            <button type="button"
                                                    x-on:click="addStep()"
                                                    class="dts-flow-add-btn"
                                                    :disabled="!addCode && !addSearch.trim()"
                                                    title="Add office to routing flow">
                                                <i class="fa-solid fa-plus"></i> Add
                                            </button>
                                        </div>

                                        <div class="dts-flow-drag-hint">
                                            <i class="fa-solid fa-grip-vertical"></i> Drag any office card to reorder steps
                                        </div>

                                        <!-- Draggable Flow Step Nodes (0ms Client-Side Reorder & Remove) -->
                                        <div
                                            class="dts-flow-nodes"
                                            x-on:dragover.prevent
                                            x-on:drop.prevent="commitDrop()"
                                        >
                                            <template x-for="(code, idx) in (steps || [])" :key="idx + '-' + code">
                                                <div style="display: flex; flex-direction: column; gap: 6px;">
                                                    <!-- Dynamic Drop Gap Before Step -->
                                                    <div
                                                        class="dts-flow-drop-gap"
                                                        x-show="shouldShowGap(idx)"
                                                        x-on:dragover.prevent="dropSlot = idx"
                                                        x-on:drop.prevent.stop="commitDrop()"
                                                        style="display: none;"
                                                    >
                                                        <i class="fa-solid fa-arrow-right-to-bracket"></i>
                                                        <span>Drop here</span>
                                                    </div>

                                                    <div
                                                        class="dts-flow-node-card"
                                                        draggable="true"
                                                        x-on:dragstart="draggingIdx = idx; dropSlot = null; $event.dataTransfer.effectAllowed = 'move'; $event.dataTransfer.setData('text/plain', String(idx));"
                                                        x-on:dragover.prevent="onCardDragOver(idx, $event); $event.dataTransfer.dropEffect = 'move';"
                                                        x-on:drop.prevent.stop="commitDrop()"
                                                        x-on:dragend="draggingIdx = null; dropSlot = null;"
                                                        :class="{ 'dts-flow-node-dragging': draggingIdx === idx }"
                                                    >
                                                        <div style="display: flex; align-items: center; gap: 8px; min-width: 0; flex: 1;">
                                                            <span class="dts-flow-drag-handle" title="Drag to reorder">
                                                                <i class="fa-solid fa-grip-vertical"></i>
                                                            </span>
                                                            <span class="dts-flow-node-num" x-text="idx + 1"></span>
                                                            <div class="dts-flow-node-text">
                                                                <span class="dts-flow-node-name" :title="officeName(code)" x-text="officeName(code)"></span>
                                                                <span class="dts-flow-node-code-pill" x-text="code"></span>
                                                            </div>
                                                        </div>
                                                        <div style="display: flex; align-items: center; gap: 6px; flex-shrink: 0;">
                                                            <span x-show="idx === 0" class="dts-flow-tag dts-flow-tag--start">START</span>
                                                            <span x-show="idx > 0 && idx === (steps.length - 1)" class="dts-flow-tag dts-flow-tag--end">END</span>
                                                            <button
                                                                type="button"
                                                                x-show="steps.length > 1"
                                                                x-on:click.stop="removeStep(idx)"
                                                                class="dts-flow-node-del"
                                                                title="Remove office from flow"
                                                            >&times;</button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </template>

                                            <!-- Dynamic Drop Gap After Last Step -->
                                            <div
                                                class="dts-flow-drop-gap"
                                                x-show="shouldShowGap((steps || []).length)"
                                                x-on:dragover.prevent="dropSlot = (steps || []).length"
                                                x-on:drop.prevent.stop="commitDrop()"
                                                style="display: none;"
                                            >
                                                <i class="fa-solid fa-arrow-right-to-bracket"></i>
                                                <span>Drop here</span>
                                            </div>
                                        </div>
                                    @endif
                                </div>
                            </div>
                            </div>
                        @elseif($canReceivingOffice)
                            <!-- DEDICATED RECEIVING OFFICE(S) BOX (When Transaction Flow clearance is disabled) -->
                            <div style="width: 100%; box-sizing: border-box; padding: 18px; border: 1.5px solid #93c5fd; border-radius: 10px; background-color: #eff6ff;">
                                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; flex-wrap: wrap; gap: 8px;">
                                    <div style="display: flex; align-items: center; gap: 8px;">
                                        <span style="background: #2563eb; color: #fff; padding: 3px 9px; border-radius: 6px; font-size: 11px; font-weight: 700;">
                                            <i class="fa-solid fa-building-circle-arrow-right"></i> Receiving Office(s)
                                        </span>
                                        <span style="font-size: 12px; color: #1e40af; font-weight: 600;">
                                            {{ (in_array('ALL', $free_flow_receiving_offices) || count($free_flow_receiving_offices) > 1) ? 'Multi-Office Broadcast (Hub Mode)' : (count($free_flow_receiving_offices) === 1 ? 'Direct Linear Route' : 'Designate Recipient(s)') }}
                                        </span>
                                    </div>
                                </div>

                                <p style="font-size: 11.5px; color: #3b82f6; margin-top: 0; margin-bottom: 12px; line-height: 1.4;">
                                    Select a single unit for direct routing (<code>ORIGIN &rarr; Unit &rarr; ORIGIN</code>), or choose multiple units / <strong>"Select All Units"</strong> to broadcast across offices simultaneously.
                                </p>

                                <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; margin-bottom: 12px; flex-wrap: wrap;">
                                    <button type="button" wire:click="openHubModal" class="ia-btn ia-btn-collective {{ (count($free_flow_receiving_offices) > 0) ? 'is-active' : '' }}" style="display: inline-flex; align-items: center; gap: 8px; height: 36px; padding: 0 16px; font-size: 12.5px; font-weight: 700; border-radius: 8px; cursor: pointer; background: {{ (count($free_flow_receiving_offices) > 0) ? '#eff6ff' : '#ffffff' }}; color: {{ (count($free_flow_receiving_offices) > 0) ? '#1d4ed8' : '#334155' }}; border: 1.5px solid {{ (count($free_flow_receiving_offices) > 0) ? '#93c5fd' : '#cbd5e1' }}; box-shadow: 0 1px 3px rgba(0,0,0,0.08);">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M6 22V4a2 2 0 0 1 2-2h8a2 2 0 0 1 2 2v18Z"></path>
                                            <path d="M6 12H4a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h2"></path>
                                            <path d="M18 9h2a2 2 0 0 1 2 2v9a2 2 0 0 1-2 2h-2"></path>
                                            <path d="M10 6h4"></path>
                                            <path d="M10 10h4"></path>
                                            <path d="M10 14h4"></path>
                                            <path d="M10 18h4"></path>
                                        </svg>
                                        <span>Office Hub [ {{ in_array('ALL', $free_flow_receiving_offices) ? 'All Offices' : count($free_flow_receiving_offices) }} selected ]</span>
                                    </button>

                                    <div style="display: flex; gap: 8px;">
                                        <button type="button" wire:click="selectAllReceivingOffices" style="background: none; border: none; font-size: 11.5px; color: #2563eb; font-weight: 600; cursor: pointer; text-decoration: underline;">Select All Units</button>
                                        @if(count($free_flow_receiving_offices) > 0)
                                            <button type="button" wire:click="clearReceivingOffices" style="background: none; border: none; font-size: 11.5px; color: #dc2626; font-weight: 600; cursor: pointer; text-decoration: underline;">Clear</button>
                                        @endif
                                    </div>
                                </div>

                                @if(count($free_flow_receiving_offices) > 0)
                                    <div style="display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 4px;">
                                        @foreach($free_flow_receiving_offices as $index => $code)
                                            @php
                                                $rList = array_merge([
                                                    ['office_code' => 'ALL', 'office_name' => 'All Offices / Units']
                                                ], $offices);
                                                $officeName = collect($rList)->firstWhere('office_code', $code)['office_name'] ?? $code;
                                            @endphp
                                            <span class="badge" style="display: inline-flex; align-items: center; gap: 6px; background-color: #ffffff; color: #1e40af; border: 1px solid #bfdbfe; padding: 4px 10px; border-radius: 6px; font-size: 11.5px; font-weight: 600; box-shadow: 0 1px 2px rgba(0,0,0,0.05);">
                                                <i class="fa-solid fa-building" style="font-size: 10px; color: #3b82f6;"></i>
                                                {{ $officeName }}
                                                <button type="button" wire:click="removeFreeFlowOffice({{ $index }})" style="border: none; background: none; color: #64748b; cursor: pointer; font-weight: bold; font-size: 13px; padding: 0 2px; line-height: 1;">&times;</button>
                                            </span>
                                        @endforeach
                                    </div>
                                @endif

                                @error('free_flow_receiving_offices')
                                    <span class="error-msg" style="color: #dc2626; font-size: 12px; margin-top: 6px; display: block;">{{ $message }}</span>
                                @enderror
                            </div>
                        @endif

                        <!-- Copy Furnished Selector Box (Below Flow Diagram) -->
                        <div
                            class="dts-cf-box"
                            x-data="{
                                selected: @entangle('cf_selected_offices'),
                                originOffice: @js($userOfficeCode),
                                allOffices: @js(array_merge([['office_code' => 'ALL', 'office_name' => 'All Office']], array_values(array_filter($offices, fn($o) => ($o['office_code'] ?? '') !== '[HUB]')))),
                                clusters: @js($officeClusters),
                                activeClusters: [],
                                openClusters: {},
                                search: '',
                                dropdownOpen: false,
                                officeName(code) {
                                    const found = this.allOffices.find(o => o.office_code === code);
                                    return found ? found.office_name : code;
                                },
                                clusterMemberCodes(cluster) {
                                    return (cluster.offices || [])
                                        .map(o => o.office_code)
                                        .filter(c => c !== this.originOffice);
                                },
                                selectedMembersOf(clusterCode) {
                                    const cl = this.clusters.find(c => c.cluster_code === clusterCode);
                                    if (!cl) return [];
                                    const sel = this.selected || [];
                                    return (cl.offices || []).filter(o => sel.includes(o.office_code));
                                },
                                get activeClusterObjects() {
                                    return this.activeClusters
                                        .map(cc => this.clusters.find(c => c.cluster_code === cc))
                                        .filter(cl => cl && this.selectedMembersOf(cl.cluster_code).length > 0);
                                },
                                get standaloneOffices() {
                                    const clusteredCodes = new Set();
                                    this.activeClusterObjects.forEach(cl => {
                                        this.selectedMembersOf(cl.cluster_code).forEach(o => clusteredCodes.add(o.office_code));
                                    });
                                    return (this.selected || []).filter(code => !clusteredCodes.has(code));
                                },
                                get filteredClusters() {
                                    const q = this.search.trim().toLowerCase();
                                    return this.clusters.filter(cl => {
                                        if (this.activeClusters.includes(cl.cluster_code) && this.selectedMembersOf(cl.cluster_code).length > 0) {
                                            return false;
                                        }
                                        if (this.clusterMemberCodes(cl).length === 0) return false;
                                        if (!q) return true;
                                        return (cl.cluster_name || '').toLowerCase().includes(q)
                                            || (cl.cluster_code || '').toLowerCase().includes(q)
                                            || 'cluster'.includes(q);
                                    });
                                },
                                get filteredOffices() {
                                    const sel = this.selected || [];
                                    const q = this.search.trim().toLowerCase();
                                    return this.allOffices.filter(o => {
                                        if (sel.includes(o.office_code) || o.office_code === this.originOffice) return false;
                                        if (!q) return true;
                                        return (o.office_code || '').toLowerCase().includes(q)
                                            || (o.office_name || '').toLowerCase().includes(q);
                                    });
                                },
                                selectCluster(cl) {
                                    const codes = this.clusterMemberCodes(cl);
                                    if (codes.length === 0) return;
                                    const base = (this.selected || []).filter(c => c !== 'ALL');
                                    this.selected = Array.from(new Set([...base, ...codes]));
                                    if (!this.activeClusters.includes(cl.cluster_code)) {
                                        this.activeClusters = [...this.activeClusters, cl.cluster_code];
                                    }
                                    this.openClusters = { ...this.openClusters, [cl.cluster_code]: false };
                                    this.search = '';
                                    this.dropdownOpen = false;
                                },
                                toggleClusterOpen(clusterCode) {
                                    this.openClusters = {
                                        ...this.openClusters,
                                        [clusterCode]: !this.openClusters[clusterCode]
                                    };
                                },
                                removeCluster(clusterCode) {
                                    const cl = this.clusters.find(c => c.cluster_code === clusterCode);
                                    const toRemove = new Set((cl ? cl.offices : []).map(o => o.office_code));
                                    this.activeClusters = this.activeClusters.filter(cc => cc !== clusterCode);
                                    const keepCodes = new Set();
                                    this.activeClusters.forEach(cc => {
                                        const other = this.clusters.find(c => c.cluster_code === cc);
                                        if (other) (other.offices || []).forEach(o => keepCodes.add(o.office_code));
                                    });
                                    this.selected = (this.selected || []).filter(code => !toRemove.has(code) || keepCodes.has(code));
                                },
                                selectOffice(code) {
                                    if (!code) return;
                                    if (code === 'ALL') {
                                        this.selected = ['ALL'];
                                        this.activeClusters = [];
                                    } else {
                                        const base = (this.selected || []).filter(c => c !== 'ALL');
                                        if (!base.includes(code)) {
                                            this.selected = [...base, code];
                                        }
                                    }
                                    this.search = '';
                                    this.dropdownOpen = false;
                                },
                                selectAll() {
                                    this.selected = ['ALL'];
                                    this.activeClusters = [];
                                    this.search = '';
                                    this.dropdownOpen = false;
                                },
                                clearAll() {
                                    this.selected = [];
                                    this.activeClusters = [];
                                },
                                removeOffice(code) {
                                    this.selected = (this.selected || []).filter(c => c !== code);
                                    this.activeClusters = this.activeClusters.filter(cc => this.selectedMembersOf(cc).length > 0);
                                }
                            }"
                        >
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; gap: 8px; flex-wrap: wrap;">
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <label class="input-label" style="margin: 0;">Copy Furnished Offices</label>
                                    <span x-show="(selected || []).length > 0" class="dts-cf-count-pill" x-text="(selected || []).includes('ALL') ? 'All Offices' : ((selected || []).length + ((selected || []).length === 1 ? ' office' : ' offices'))" style="display: none;"></span>
                                </div>
                                <div style="display: flex; align-items: center; gap: 10px;">
                                    <button type="button" x-on:click="selectAll()" style="background: none; border: none; font-size: 11.5px; color: #2563eb; font-weight: 600; cursor: pointer; text-decoration: underline; padding: 0;">Select All Units</button>
                                    <button type="button" x-show="(selected || []).length > 0" x-on:click="clearAll()" style="display: none; background: none; border: none; font-size: 11.5px; color: #dc2626; font-weight: 600; cursor: pointer; text-decoration: underline; padding: 0;">Clear</button>
                                </div>
                            </div>

                            <!-- Search Input + Unified Clusters & Offices Dropdown (First) -->
                            <div style="position: relative;" @click.outside="dropdownOpen = false">
                                <input type="text"
                                    x-model="search"
                                    x-on:focus="dropdownOpen = true"
                                    x-on:input="dropdownOpen = true"
                                    class="text-input dts-full-input"
                                    placeholder="Search office, cluster, or code..."
                                    autocomplete="off"
                                    style="font-size: 12.5px; padding: 7px 10px;"
                                >

                                <div x-show="dropdownOpen" class="dts-custom-dropdown" style="top: 38px; max-height: 220px; display: none;">
                                    <!-- Office Clusters Section -->
                                    <template x-if="filteredClusters.length > 0">
                                        <div>
                                            <div class="dts-dropdown-header">Office Clusters</div>
                                            <template x-for="cl in filteredClusters" :key="'cl-' + cl.cluster_code">
                                                <button type="button"
                                                    class="dts-dropdown-item"
                                                    x-on:click="selectCluster(cl)"
                                                    style="width: 100%; text-align: left; border: none; background: none; font-size: 12px;"
                                                >
                                                    <span style="display: inline-flex; align-items: center; gap: 6px; min-width: 0;">
                                                        <i class="fa-solid fa-layer-group" style="color: #2563eb; font-size: 11px; flex-shrink: 0;"></i>
                                                        <strong x-text="cl.cluster_name" style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"></strong>
                                                    </span>
                                                    <span class="dts-cf-dd-pill" x-text="clusterMemberCodes(cl).length + ' offices'"></span>
                                                </button>
                                            </template>
                                        </div>
                                    </template>

                                    <!-- Individual Offices Section -->
                                    <template x-if="filteredOffices.length > 0">
                                        <div>
                                            <div class="dts-dropdown-header" :style="filteredClusters.length > 0 ? 'border-top: 1px solid #e2e8f0;' : ''">Offices</div>
                                            <template x-for="off in filteredOffices" :key="'off-' + off.office_code">
                                                <button type="button"
                                                    class="dts-dropdown-item"
                                                    x-on:click="selectOffice(off.office_code)"
                                                    style="width: 100%; text-align: left; border: none; background: none; font-size: 12px; display: block;"
                                                >
                                                    <strong x-text="off.office_code"></strong> - <span x-text="off.office_name"></span>
                                                </button>
                                            </template>
                                        </div>
                                    </template>

                                    <div x-show="filteredClusters.length === 0 && filteredOffices.length === 0" class="dts-dropdown-empty" style="padding: 8px 12px; font-size: 12px;">
                                        No matching offices or clusters found.
                                    </div>
                                </div>
                            </div>

                            <!-- Selected Clusters (Expandable Dropdown Labels, Below Search) -->
                            <div x-show="activeClusterObjects.length > 0" class="dts-cf-cluster-list" style="display: none; margin-top: 10px; margin-bottom: 0;">
                                <template x-for="cl in activeClusterObjects" :key="cl.cluster_code">
                                    <div class="dts-cf-cluster-card">
                                        <div class="dts-cf-cluster-header">
                                            <button type="button" class="dts-cf-cluster-toggle" x-on:click="toggleClusterOpen(cl.cluster_code)">
                                                <i class="fa-solid fa-layer-group" style="color: #2563eb; font-size: 11.5px;"></i>
                                                <span class="dts-cf-cluster-name" x-text="cl.cluster_name"></span>
                                                <span class="dts-cf-cluster-count" x-text="selectedMembersOf(cl.cluster_code).length + ' ' + (selectedMembersOf(cl.cluster_code).length === 1 ? 'office' : 'offices')"></span>
                                                <i class="fa-solid fa-chevron-down dts-cf-cluster-chevron" :class="{ 'is-open': openClusters[cl.cluster_code] }"></i>
                                            </button>
                                            <button type="button" class="dts-cf-cluster-remove" x-on:click="removeCluster(cl.cluster_code)" title="Remove cluster">&times;</button>
                                        </div>

                                        <!-- Expanded Member Offices List -->
                                        <div x-show="openClusters[cl.cluster_code]" class="dts-cf-cluster-members" style="display: none;">
                                            <template x-for="off in selectedMembersOf(cl.cluster_code)" :key="off.office_code">
                                                <div class="dts-cf-cluster-member-row">
                                                    <div style="min-width: 0; display: flex; align-items: center; gap: 6px;">
                                                        <span class="dts-cf-member-code" x-text="off.office_code"></span>
                                                        <span class="dts-cf-member-name" x-text="off.office_name"></span>
                                                    </div>
                                                    <button type="button" class="dts-cf-member-del" x-on:click="removeOffice(off.office_code)" title="Exclude this office">&times;</button>
                                                </div>
                                            </template>
                                        </div>
                                    </div>
                                </template>
                            </div>

                            <!-- Selected Standalone Offices (Below Search) -->
                            <div x-show="standaloneOffices.length > 0" class="dts-cf-standalone-list" style="display: none;">
                                <template x-for="code in standaloneOffices" :key="code">
                                    <span class="badge dts-cf-badge">
                                        <span x-text="officeName(code)"></span>
                                        <button type="button" x-on:click="removeOffice(code)" style="border: none; background: none; color: inherit; cursor: pointer; font-weight: bold; font-size: 13px; padding: 0 2px; line-height: 1;">&times;</button>
                                    </span>
                                </template>
                            </div>
                            @error('cf_selected_offices')
                                <span class="error-msg" style="color: #dc2626; font-size: 12px; margin-top: 4px; display: block;">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>
                </div>

                <style>
                    .dts-create-breadcrumb {
                        display: flex;
                        align-items: center;
                        gap: 6px;
                        font-size: 12px;
                        color: #64748b;
                        margin-bottom: 10px;
                    }
                    .dts-create-breadcrumb .dts-bc-sep {
                        color: #94a3b8;
                        font-size: 13px;
                    }
                    .dts-create-breadcrumb .dts-bc-current {
                        color: #1e3a8a;
                        font-weight: 600;
                    }
                    [data-theme="dark"] .dts-create-breadcrumb {
                        color: #94a3b8;
                    }
                    [data-theme="dark"] .dts-create-breadcrumb .dts-bc-current {
                        color: #93c5fd;
                    }
                    .dts-cspc-banner-header {
                        position: relative;
                        overflow: hidden;
                        background: linear-gradient(180deg, #e5eff9 0%, #f1f7fd 100%) !important;
                        border: 1px solid #dbeafe !important;
                        border-bottom: 1px solid #dbeafe !important;
                        border-radius: 12px;
                        padding: 18px 230px 18px 22px !important;
                        margin-bottom: 22px !important;
                        display: flex;
                        align-items: center;
                        min-height: 92px;
                        box-sizing: border-box;
                    }
                    .dts-cspc-banner-left {
                        position: relative;
                        z-index: 1;
                        display: flex;
                        align-items: flex-start;
                        gap: 14px;
                    }
                    .dts-cspc-banner-icon {
                        width: 46px;
                        height: 46px;
                        border-radius: 50%;
                        background: #0052cc;
                        color: #ffffff;
                        display: flex;
                        align-items: center;
                        justify-content: center;
                        font-size: 20px;
                        flex-shrink: 0;
                        margin-top: 2px;
                        box-shadow: 0 4px 10px rgba(0, 82, 204, 0.22);
                    }
                    .dts-cspc-banner-text {
                        display: flex;
                        flex-direction: column;
                    }
                    .dts-cspc-banner-header h2 {
                        margin: 0 !important;
                        position: relative;
                        z-index: 1;
                        color: #0b2559 !important;
                        font-size: 1.3rem !important;
                        font-weight: 800 !important;
                        text-transform: none !important;
                        letter-spacing: -0.01em !important;
                        line-height: 1.2 !important;
                    }
                    .dts-cspc-banner-sub {
                        color: #0052cc;
                        font-size: 0.9rem;
                        font-weight: 700;
                        line-height: 1.3;
                        margin-top: 2px;
                    }
                    .dts-cspc-banner-desc {
                        margin: 6px 0 0 !important;
                        color: #64748b;
                        font-size: 0.78rem;
                        font-weight: 500;
                        line-height: 1.35;
                    }
                    .dts-cspc-banner-ribbon {
                        position: absolute;
                        top: 0;
                        right: 0;
                        bottom: 0;
                        width: 240px;
                        pointer-events: none;
                        background: linear-gradient(
                            135deg,
                            transparent 0%,
                            transparent 44%,
                            #6294d4 44%,
                            #6294d4 51%,
                            #f5a600 51%,
                            #f5a600 58%,
                            #003594 58%,
                            #003594 100%
                        );
                    }
                    [data-theme="dark"] .dts-cspc-banner-header {
                        background: linear-gradient(180deg, #172554 0%, #1e293b 100%) !important;
                        border-color: #334155 !important;
                    }
                    [data-theme="dark"] .dts-cspc-banner-icon {
                        background: #1d4ed8;
                    }
                    [data-theme="dark"] .dts-cspc-banner-header h2 {
                        color: #f8fafc !important;
                    }
                    [data-theme="dark"] .dts-cspc-banner-sub {
                        color: #60a5fa;
                    }
                    [data-theme="dark"] .dts-cspc-banner-desc {
                        color: #94a3b8;
                    }
                    @media (max-width: 640px) {
                        .dts-cspc-banner-header {
                            padding-right: 110px !important;
                        }
                        .dts-cspc-banner-ribbon {
                            width: 130px;
                        }
                    }
                    .dts-create-grid {
                        display: grid;
                        grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr);
                        gap: 24px;
                        align-items: start;
                    }
                    .dts-create-col-left,
                    .dts-create-col-right,
                    .dts-control-card {
                        display: flex;
                        flex-direction: column;
                        gap: 16px;
                        min-width: 0;
                        background: #ffffff;
                        border: 1px solid #dbe4f0;
                        border-radius: 12px;
                        padding: 0 18px 18px;
                        box-sizing: border-box;
                    }
                    .dts-control-card {
                        margin-bottom: 20px;
                    }
                    .dts-control-card-body {
                        display: flex;
                        flex-direction: column;
                    }
                    .dts-section-badge {
                        display: inline-block;
                        margin-left: 6px;
                        padding: 1px 7px;
                        border-radius: 999px;
                        font-size: 10px;
                        font-weight: 700;
                        text-transform: uppercase;
                        letter-spacing: 0.04em;
                        background: #dbeafe;
                        color: #1d4ed8;
                        vertical-align: middle;
                    }
                    [data-theme="dark"] .dts-control-card {
                        background: #0f172a;
                        border-color: #334155;
                    }
                    [data-theme="dark"] .dts-section-badge {
                        background: rgba(59, 130, 246, 0.2);
                        color: #93c5fd;
                    }
                    .dts-section-head {
                        margin: 0 -18px 2px;
                        padding: 12px 18px;
                        background: linear-gradient(180deg, #f3f8ff 0%, #f8fbff 100%);
                        border-bottom: 1px solid #e2eaf4;
                        border-radius: 12px 12px 0 0;
                        display: flex;
                        align-items: center;
                        gap: 10px;
                    }
                    .dts-section-num {
                        width: 22px;
                        height: 22px;
                        border-radius: 50%;
                        background: #0052cc;
                        color: #ffffff;
                        font-size: 11.5px;
                        font-weight: 700;
                        display: inline-flex;
                        align-items: center;
                        justify-content: center;
                        flex-shrink: 0;
                    }
                    .dts-section-ico {
                        font-size: 18px;
                        color: #0052cc;
                        flex-shrink: 0;
                    }
                    .dts-section-meta {
                        display: flex;
                        flex-direction: column;
                        min-width: 0;
                    }
                    .dts-section-title {
                        font-size: 13.5px;
                        font-weight: 700;
                        color: #0b2559;
                        line-height: 1.25;
                    }
                    .dts-section-sub {
                        font-size: 11.5px;
                        color: #64748b;
                        line-height: 1.35;
                        margin-top: 1px;
                    }
                    [data-theme="dark"] .dts-create-col-left,
                    [data-theme="dark"] .dts-create-col-right {
                        background: #0f172a;
                        border-color: #334155;
                    }
                    [data-theme="dark"] .dts-section-head {
                        background: linear-gradient(180deg, #172554 0%, #1e293b 100%);
                        border-bottom-color: #334155;
                    }
                    [data-theme="dark"] .dts-section-num {
                        background: #2563eb;
                    }
                    [data-theme="dark"] .dts-section-ico {
                        color: #60a5fa;
                    }
                    [data-theme="dark"] .dts-section-title {
                        color: #f8fafc;
                    }
                    [data-theme="dark"] .dts-section-sub {
                        color: #94a3b8;
                    }
                    .dts-guides-off .dts-section-head {
                        display: none !important;
                    }
                    .dts-guides-off .dts-create-col-left,
                    .dts-guides-off .dts-create-col-right,
                    .dts-guides-off .dts-control-card {
                        background: transparent !important;
                        border: none !important;
                        border-radius: 0 !important;
                        padding: 0 !important;
                    }
                    .dts-field-group {
                        display: flex;
                        flex-direction: column;
                        min-width: 0;
                    }
                    .dts-full-input {
                        width: 100% !important;
                        max-width: 100% !important;
                        box-sizing: border-box;
                    }
                    .dts-cf-box {
                        padding: 14px 16px;
                        border: 1px solid #cbd5e1;
                        border-radius: 8px;
                        background: #f8fafc;
                    }
                    .dts-cf-badge {
                        display: inline-flex;
                        align-items: center;
                        gap: 5px;
                        background: #e2e8f0;
                        color: #334155;
                        padding: 4px 9px;
                        border-radius: 6px;
                        font-size: 11.5px;
                        font-weight: 600;
                    }
                    .dts-cf-standalone-list {
                        display: flex;
                        flex-wrap: wrap;
                        gap: 6px;
                        margin-top: 10px;
                    }
                    .dts-cf-count-pill {
                        font-size: 11px;
                        font-weight: 600;
                        padding: 2px 8px;
                        border-radius: 999px;
                        background: #dbeafe;
                        color: #1d4ed8;
                    }
                    .dts-cf-cluster-list {
                        display: flex;
                        flex-direction: column;
                        gap: 6px;
                        margin-bottom: 8px;
                    }
                    .dts-cf-cluster-card {
                        border: 1px solid #bfdbfe;
                        background: #eff6ff;
                        border-radius: 7px;
                        overflow: hidden;
                    }
                    .dts-cf-cluster-header {
                        display: flex;
                        align-items: center;
                        justify-content: space-between;
                        gap: 6px;
                        padding: 6px 8px 6px 10px;
                    }
                    .dts-cf-cluster-toggle {
                        flex: 1;
                        min-width: 0;
                        border: none;
                        background: transparent;
                        padding: 0;
                        cursor: pointer;
                        display: flex;
                        align-items: center;
                        gap: 7px;
                        text-align: left;
                    }
                    .dts-cf-cluster-name {
                        font-size: 12px;
                        font-weight: 700;
                        color: #1e3a8a;
                        white-space: nowrap;
                        overflow: hidden;
                        text-overflow: ellipsis;
                    }
                    .dts-cf-cluster-count {
                        font-size: 10.5px;
                        font-weight: 600;
                        padding: 1px 6px;
                        border-radius: 999px;
                        background: #dbeafe;
                        color: #1d4ed8;
                        flex-shrink: 0;
                    }
                    .dts-cf-cluster-chevron {
                        font-size: 10px;
                        color: #3b82f6;
                        margin-left: auto;
                        transition: transform 0.16s ease;
                    }
                    .dts-cf-cluster-chevron.is-open {
                        transform: rotate(180deg);
                    }
                    .dts-cf-cluster-remove {
                        border: none;
                        background: transparent;
                        color: #64748b;
                        font-size: 15px;
                        font-weight: 700;
                        line-height: 1;
                        cursor: pointer;
                        padding: 2px 5px;
                        border-radius: 4px;
                    }
                    .dts-cf-cluster-remove:hover {
                        background: #fee2e2;
                        color: #dc2626;
                    }
                    .dts-cf-cluster-members {
                        border-top: 1px solid #dbeafe;
                        background: #ffffff;
                        padding: 6px 10px;
                        display: flex;
                        flex-direction: column;
                        gap: 4px;
                        max-height: 150px;
                        overflow-y: auto;
                    }
                    .dts-cf-cluster-member-row {
                        display: flex;
                        align-items: center;
                        justify-content: space-between;
                        gap: 8px;
                        font-size: 11.5px;
                        padding: 3px 4px;
                        border-radius: 4px;
                    }
                    .dts-cf-cluster-member-row:hover {
                        background: #f8fafc;
                    }
                    .dts-cf-member-code {
                        font-weight: 700;
                        color: #1e40af;
                        font-size: 10.5px;
                        background: #eff6ff;
                        padding: 1px 5px;
                        border-radius: 4px;
                        flex-shrink: 0;
                    }
                    .dts-cf-member-name {
                        color: #334155;
                        white-space: nowrap;
                        overflow: hidden;
                        text-overflow: ellipsis;
                    }
                    .dts-cf-member-del {
                        border: none;
                        background: transparent;
                        color: #94a3b8;
                        font-size: 14px;
                        line-height: 1;
                        cursor: pointer;
                        padding: 0 4px;
                        border-radius: 4px;
                    }
                    .dts-cf-member-del:hover {
                        background: #fee2e2;
                        color: #dc2626;
                    }
                    .dts-cf-dd-pill {
                        font-size: 10.5px;
                        font-weight: 600;
                        padding: 1px 6px;
                        border-radius: 999px;
                        background: #eff6ff;
                        color: #2563eb;
                        flex-shrink: 0;
                    }
                    [data-theme="dark"] .dts-cf-cluster-card {
                        background: rgba(37, 99, 235, 0.14);
                        border-color: rgba(59, 130, 246, 0.35);
                    }
                    [data-theme="dark"] .dts-cf-cluster-name {
                        color: #93c5fd;
                    }
                    [data-theme="dark"] .dts-cf-cluster-members {
                        background: #1e293b;
                        border-top-color: #334155;
                    }
                    [data-theme="dark"] .dts-cf-cluster-member-row:hover {
                        background: #0f172a;
                    }
                    [data-theme="dark"] .dts-cf-member-name {
                        color: #e2e8f0;
                    }
                    [data-theme="dark"] .dts-cf-member-code {
                        background: #0f172a;
                        color: #93c5fd;
                    }
                    .dts-flow-display-panel {
                        border: 1.5px solid #cbd5e1;
                        border-radius: 10px;
                        background: #f8fafc;
                        display: flex;
                        flex-direction: column;
                        overflow: hidden;
                        min-height: 290px;
                    }
                    .dts-flow-expanded-backdrop {
                        position: fixed;
                        inset: 0;
                        z-index: 10040;
                        background: rgba(15, 23, 42, 0.55);
                        backdrop-filter: blur(3px);
                        display: flex;
                        align-items: center;
                        justify-content: center;
                        padding: 20px;
                    }
                    .dts-flow-display-panel--expanded {
                        width: 100%;
                        max-width: 680px;
                        max-height: 84vh;
                        box-shadow: 0 24px 48px -12px rgba(15, 23, 42, 0.35);
                    }
                    .dts-flow-display-panel--expanded .dts-flow-display-body {
                        max-height: calc(84vh - 54px);
                    }
                    .dts-flow-display-header {
                        display: flex;
                        align-items: center;
                        justify-content: space-between;
                        gap: 8px;
                        padding: 11px 14px;
                        background: #ffffff;
                        border-bottom: 1px solid #e2e8f0;
                    }
                    .dts-flow-display-title {
                        font-size: 13px;
                        font-weight: 700;
                        color: #1e3a8a;
                        letter-spacing: 0.01em;
                    }
                    .dts-flow-step-pill {
                        font-size: 11px;
                        font-weight: 600;
                        padding: 2px 8px;
                        border-radius: 999px;
                        background: #dbeafe;
                        color: #1d4ed8;
                    }
                    .dts-flow-mini-btn {
                        border: 1px solid #cbd5e1;
                        background: #ffffff;
                        color: #475569;
                        font-size: 11px;
                        font-weight: 600;
                        padding: 4px 8px;
                        border-radius: 6px;
                        cursor: pointer;
                        display: inline-flex;
                        align-items: center;
                        gap: 4px;
                        transition: all 0.15s ease;
                    }
                    .dts-flow-mini-btn:hover {
                        background: #eff6ff;
                        border-color: #93c5fd;
                        color: #1d4ed8;
                    }
                    .dts-flow-display-body {
                        padding: 14px;
                        flex: 1;
                        max-height: 360px;
                        overflow-y: auto;
                    }
                    .dts-flow-empty {
                        display: flex;
                        flex-direction: column;
                        align-items: center;
                        justify-content: center;
                        text-align: center;
                        min-height: 220px;
                        padding: 16px;
                        color: #64748b;
                    }
                    .dts-flow-empty-icon {
                        width: 44px;
                        height: 44px;
                        border-radius: 12px;
                        background: #e2e8f0;
                        color: #64748b;
                        display: flex;
                        align-items: center;
                        justify-content: center;
                        font-size: 18px;
                        margin-bottom: 10px;
                    }
                    .dts-flow-empty-title {
                        font-size: 13.5px;
                        font-weight: 700;
                        color: #334155;
                        margin-bottom: 4px;
                    }
                    .dts-flow-empty-sub {
                        font-size: 12px;
                        line-height: 1.45;
                        max-width: 280px;
                    }
                    .dts-flow-add-bar {
                        display: flex;
                        align-items: center;
                        gap: 8px;
                        padding: 8px 10px;
                        margin-bottom: 8px;
                        background: #ffffff;
                        border: 1px solid #cbd5e1;
                        border-radius: 8px;
                    }
                    .dts-flow-add-label {
                        display: inline-flex;
                        align-items: center;
                        gap: 5px;
                        font-size: 11.5px;
                        font-weight: 700;
                        color: #1e3a8a;
                        white-space: nowrap;
                        flex-shrink: 0;
                    }
                    .dts-flow-add-input {
                        width: 100%;
                        height: 30px;
                        padding: 4px 10px;
                        font-size: 12px;
                        border: 1px solid #cbd5e1;
                        border-radius: 6px;
                        background: #f8fafc;
                        color: #0f172a;
                        box-sizing: border-box;
                        outline: none;
                    }
                    .dts-flow-add-input:focus {
                        background: #ffffff;
                        border-color: #2563eb;
                    }
                    .dts-flow-add-btn {
                        height: 30px;
                        padding: 0 12px;
                        border: none;
                        border-radius: 6px;
                        background: #2563eb;
                        color: #ffffff;
                        font-size: 12px;
                        font-weight: 600;
                        cursor: pointer;
                        display: inline-flex;
                        align-items: center;
                        gap: 4px;
                        white-space: nowrap;
                        flex-shrink: 0;
                        transition: background 0.15s ease;
                    }
                    .dts-flow-add-btn:hover:not(:disabled) {
                        background: #1d4ed8;
                    }
                    .dts-flow-add-btn:disabled {
                        opacity: 0.45;
                        cursor: not-allowed;
                    }
                    .dts-flow-drag-hint {
                        font-size: 11px;
                        color: #64748b;
                        margin-bottom: 8px;
                        display: flex;
                        align-items: center;
                        gap: 5px;
                    }
                    .dts-flow-nodes {
                        display: flex;
                        flex-direction: column;
                        gap: 6px;
                    }
                    .dts-flow-node-card {
                        display: flex;
                        align-items: center;
                        justify-content: space-between;
                        gap: 8px;
                        padding: 8px 10px;
                        background: #ffffff;
                        border: 1px solid #cbd5e1;
                        border-radius: 8px;
                        box-shadow: 0 1px 2px rgba(15, 23, 42, 0.04);
                        cursor: grab;
                        transition: border-color 0.15s ease, box-shadow 0.15s ease, opacity 0.15s ease, transform 0.15s ease;
                        user-select: none;
                    }
                    .dts-flow-node-card:hover {
                        border-color: #93c5fd;
                        box-shadow: 0 2px 6px rgba(37, 99, 235, 0.08);
                    }
                    .dts-flow-node-card:active {
                        cursor: grabbing;
                    }
                    .dts-flow-node-dragging {
                        opacity: 0.45;
                        border-style: dashed;
                    }
                    .dts-flow-drop-gap {
                        height: 36px;
                        border: 2px dashed #2563eb;
                        border-radius: 8px;
                        background: #eff6ff;
                        color: #1d4ed8;
                        font-size: 11.5px;
                        font-weight: 700;
                        display: flex;
                        align-items: center;
                        justify-content: center;
                        gap: 6px;
                        animation: dtsDropGapIn 0.12s ease-out;
                    }
                    @keyframes dtsDropGapIn {
                        from { opacity: 0; transform: scaleY(0.6); }
                        to { opacity: 1; transform: scaleY(1); }
                    }
                    [data-theme="dark"] .dts-flow-drop-gap {
                        background: rgba(37, 99, 235, 0.16);
                        border-color: #60a5fa;
                        color: #93c5fd;
                    }
                    .dts-flow-drag-handle {
                        color: #94a3b8;
                        font-size: 12px;
                        padding: 0 2px;
                        flex-shrink: 0;
                    }
                    .dts-flow-node-card:hover .dts-flow-drag-handle {
                        color: #2563eb;
                    }
                    .dts-flow-node-num {
                        width: 22px;
                        height: 22px;
                        border-radius: 50%;
                        background: #2563eb;
                        color: #ffffff;
                        font-size: 11px;
                        font-weight: 700;
                        display: inline-flex;
                        align-items: center;
                        justify-content: center;
                        flex-shrink: 0;
                    }
                    .dts-flow-node-text {
                        display: flex;
                        align-items: center;
                        gap: 6px;
                        min-width: 0;
                        flex: 1;
                    }
                    .dts-flow-node-name {
                        font-size: 12.5px;
                        font-weight: 600;
                        color: #0f172a;
                        white-space: nowrap;
                        overflow: hidden;
                        text-overflow: ellipsis;
                    }
                    .dts-flow-node-code-pill {
                        font-size: 10.5px;
                        font-weight: 600;
                        color: #475569;
                        background: #f1f5f9;
                        border: 1px solid #e2e8f0;
                        padding: 1px 6px;
                        border-radius: 4px;
                        white-space: nowrap;
                        flex-shrink: 0;
                    }
                    .dts-flow-tag {
                        font-size: 9.5px;
                        font-weight: 700;
                        letter-spacing: 0.04em;
                        padding: 2px 6px;
                        border-radius: 4px;
                    }
                    .dts-flow-tag--start {
                        background: #dcfce7;
                        color: #15803d;
                    }
                    .dts-flow-tag--end {
                        background: #dbeafe;
                        color: #1d4ed8;
                    }
                    .dts-flow-node-del {
                        background: none;
                        border: none;
                        color: #ef4444;
                        font-size: 16px;
                        line-height: 1;
                        cursor: pointer;
                        padding: 2px 5px;
                        border-radius: 4px;
                    }
                    .dts-flow-node-del:hover {
                        background: #fee2e2;
                    }

                    /* Dark Mode */
                    [data-theme="dark"] .dts-cf-box,
                    [data-theme="dark"] .dts-flow-display-panel {
                        background: #0f172a;
                        border-color: #334155;
                    }
                    [data-theme="dark"] .dts-flow-display-header,
                    [data-theme="dark"] .dts-flow-add-bar,
                    [data-theme="dark"] .dts-flow-node-card {
                        background: #1e293b;
                        border-color: #334155;
                    }
                    [data-theme="dark"] .dts-flow-add-input {
                        background: #0f172a;
                        border-color: #334155;
                        color: #f8fafc;
                    }
                    [data-theme="dark"] .dts-flow-display-title,
                    [data-theme="dark"] .dts-flow-add-label {
                        color: #93c5fd;
                    }
                    [data-theme="dark"] .dts-flow-node-name,
                    [data-theme="dark"] .dts-flow-empty-title {
                        color: #f8fafc;
                    }
                    [data-theme="dark"] .dts-flow-node-code-pill {
                        background: #0f172a;
                        border-color: #334155;
                        color: #cbd5e1;
                    }
                    [data-theme="dark"] .dts-flow-drag-hint,
                    [data-theme="dark"] .dts-flow-empty {
                        color: #94a3b8;
                    }
                    [data-theme="dark"] .dts-flow-empty-icon,
                    [data-theme="dark"] .dts-cf-badge {
                        background: #334155;
                        color: #cbd5e1;
                    }
                    [data-theme="dark"] .dts-flow-mini-btn {
                        background: #0f172a;
                        border-color: #334155;
                        color: #cbd5e1;
                    }
                    [data-theme="dark"] .dts-flow-mini-btn:hover {
                        background: #334155;
                        color: #ffffff;
                    }

                    @media (max-width: 1024px) {
                        .dts-create-grid {
                            grid-template-columns: 1fr;
                        }
                    }
                </style>

            </div>

            <!-- Step 3: Review & Finalize -->
            <div class="actions-row" style="display: flex; gap: 14px; align-items: center; justify-content: flex-end; margin-top: 22px; flex-wrap: wrap; clear: both;">
                <div class="dts-section-head" style="margin: 0; padding: 8px 14px; border: 1px solid #dbe4f0; border-radius: 10px;">
                    <span class="dts-section-num">3</span>
                    <i class="fa-solid fa-paper-plane dts-section-ico" aria-hidden="true"></i>
                    <div class="dts-section-meta">
                        <div class="dts-section-title">Review &amp; Finalize</div>
                        <div class="dts-section-sub">Review details, then create transaction.</div>
                    </div>
                </div>
                @if (session()->has('error'))
                    <span style="color: #dc2626; font-size: 13px; align-self: center; margin-right: 15px;">{{ session('error') }}</span>
                @endif
                @if($enableCreationAttachment)
                @php
                    $hasUploadedPdf = $uploadedFile && method_exists($uploadedFile, 'getClientOriginalName');
                    $pdfBtnBg = $hasUploadedPdf ? '#10b981' : (($requireAttachment || $errors->has('uploadedFile')) ? '#ef4444' : '#3b82f6');
                    $pdfBtnIcon = $hasUploadedPdf ? 'fa-circle-check' : (($requireAttachment || $errors->has('uploadedFile')) ? 'fa-triangle-exclamation' : 'fa-paperclip');
                @endphp
                <div style="display: inline-flex; flex-direction: column; align-items: flex-end; gap: 4px;">
                    <div style="display: inline-flex; align-items: center; gap: 6px;">
                        <label
                            class="btn-primary"
                            title="{{ $hasUploadedPdf ? $uploadedFile->getClientOriginalName() : 'Attach PDF document' }}"
                            style="background-color: {{ $pdfBtnBg }}; border-radius: 4px; padding: 10px 18px; font-size: 13px; font-weight: 600; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; margin: 0; transition: background-color 0.15s; color: #ffffff;"
                        >
                            <input type="file" wire:model="uploadedFile" accept="application/pdf,.pdf" style="display: none;">
                            <i class="fa-solid {{ $pdfBtnIcon }}" wire:loading.remove wire:target="uploadedFile"></i>
                            <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="uploadedFile"></i>
                            <span wire:loading.remove wire:target="uploadedFile" style="max-width: 170px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                                @if($hasUploadedPdf)
                                    {{ $uploadedFile->getClientOriginalName() }}
                                @elseif($requireAttachment)
                                    Attach PDF (Required)
                                @else
                                    Attach PDF
                                @endif
                            </span>
                            <span wire:loading wire:target="uploadedFile">Uploading PDF...</span>
                        </label>
                        @if($hasUploadedPdf)
                            <button
                                type="button"
                                wire:click="$set('uploadedFile', null)"
                                title="Remove attached PDF"
                                style="background: #fee2e2; color: #dc2626; border: 1px solid #fecaca; border-radius: 4px; padding: 9px 10px; font-size: 12px; font-weight: 700; cursor: pointer; line-height: 1;"
                            >
                                <i class="fa-solid fa-xmark"></i>
                            </button>
                        @endif
                    </div>
                    @error('uploadedFile')
                        <span style="color: #dc2626; font-size: 11.5px; font-weight: 600;">{{ $message }}</span>
                    @enderror
                </div>
                @endif
                <button type="submit" class="btn-primary" style="background-color: #3b82f6; border-radius: 4px; padding: 10px 24px; font-size: 13px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 6px; box-shadow: 0 2px 4px rgba(59, 130, 246, 0.2);">
                    <i class="fa-solid fa-plus"></i> CREATE TRANSACTION
                </button>
            </div>
        </form>
        <!-- Dynamic QR Code Print Modal moved to root -->

    <!-- Flow Diagram Modal -->
    @if($showFlowModal)
        <div style="position: fixed; inset: 0; background: rgba(0,0,0,0.5); display: flex; align-items: center; justify-content: center; z-index: 1050; padding: 20px; box-sizing: border-box;">
            <div style="background: #ffffff; width: 100%; max-width: 600px; border-radius: 8px; box-shadow: 0 10px 25px rgba(0,0,0,0.15); display: flex; flex-direction: column; max-height: 90vh;">
                
                <!-- Modal Header -->
                <div style="padding: 16px; border-bottom: 1px solid #e5e7eb; display: flex; justify-content: space-between; align-items: center;">
                    <h3 style="margin: 0; font-size: 1.1rem; color: #1e3a8a; font-weight: 700; text-transform: uppercase;">
                        Transaction Flow Diagram
                    </h3>
                    <button type="button" wire:click="$set('showFlowModal', false)" style="background: none; border: none; font-size: 24px; color: #9ca3af; cursor: pointer; line-height: 1;">&times;</button>
                </div>

                <!-- Modal Body -->
                <div style="padding: 20px; overflow-y: auto; flex: 1;">
                    <p style="font-size: 13px; color: #6b7280; margin-top: 0; margin-bottom: 20px;">
                        This is the routing path for this transaction. You can modify the offices in the flow by inserting a new office in the gaps (indicated by +).
                    </p>

                    <!-- Flow Path Nodes -->
                    <div style="display: flex; flex-direction: column; gap: 8px; max-width: 450px; margin: 0 auto;">
                        
                        @for($i = 0; $i < count($flow_offices); $i++)
                            <!-- Gap before Node $i -->
                            <div style="display: flex; justify-content: center; align-items: center; gap: 8px; margin: 4px 0;">
                                @if($selected_gap_index === $i)
                                    <div x-data="{ open: false }" @click.outside="open = false" style="position: relative; flex: 1; display: flex;">
                                        <div style="position: relative; flex: 1;">
                                            <input type="text" 
                                                   class="select-input" 
                                                   placeholder="Search office..." 
                                                   wire:model.live="insert_office_search"
                                                   @focus="open = true"
                                                   style="width: 100%; height: 28px; padding: 2px 8px; font-size: 12px; border: 1px solid #cbd5e1; border-radius: 4px; box-sizing: border-box; outline: none; background: #ffffff;">
                                            
                                            <div x-show="open" style="position: absolute; bottom: 100%; left: 0; right: 0; background: #ffffff; border: 1.5px solid #cbd5e1; border-radius: 6px; max-height: 150px; overflow-y: auto; z-index: 2000; margin-bottom: 4px; box-shadow: 0 -4px 12px rgba(0,0,0,0.08);">
                                                @php
                                                    $specialOffices = [
                                                        ['office_code' => '[HUB]', 'office_name' => 'Office Hub [Multi-Receiving]'],
                                                        ['office_code' => 'ORIGIN', 'office_name' => 'Originated Office'],
                                                        ['office_code' => '[H]', 'office_name' => 'Cluster Head'],
                                                    ];
                                                    $allAvailable = array_merge($specialOffices, $offices);
                                                    $filtered = collect($allAvailable)->filter(function($off) {
                                                        if (empty($this->insert_office_search)) return true;
                                                        return stripos($off['office_name'], $this->insert_office_search) !== false 
                                                            || stripos($off['office_code'], $this->insert_office_search) !== false;
                                                    });
                                                @endphp
                                                
                                                @forelse($filtered as $off)
                                                    <div @click="open = false"
                                                         wire:click="selectOfficeForInsert('{{ $off['office_code'] }}', '{{ $off['office_name'] }}')"
                                                         style="padding: 6px 10px; cursor: pointer; display: flex; justify-content: space-between; font-size: 11.5px; font-family: 'Inter', sans-serif; transition: background 0.15s ease; border-bottom: 1px solid #f1f5f9;"
                                                         onmouseover="this.style.backgroundColor='#f1f5f9'"
                                                         onmouseout="this.style.backgroundColor='transparent'">
                                                        <span style="font-weight: 500; color: #1e293b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 180px;">
                                                            @if($off['office_code'] === '[HUB]') ⚡ @endif {{ $off['office_name'] }}
                                                        </span>
                                                        <span style="color: #64748b; font-weight: 600; flex-shrink: 0;">{{ $off['office_code'] }}</span>
                                                    </div>
                                                @empty
                                                    <div style="padding: 6px 10px; color: #94a3b8; font-size: 11.5px; font-style: italic; text-align: center;">No offices found</div>
                                                @endforelse
                                            </div>
                                        </div>
                                    </div>
                                    <button type="button" wire:click="insertOffice" class="btn-primary" style="padding: 4px 8px; font-size: 11px; background-color: #10b981; height: 28px; line-height: 20px; border-radius: 4px; border: none; color: white; cursor: pointer; font-weight: bold; flex-shrink: 0;">Insert</button>
                                    <button type="button" wire:click="cancelInsert" style="background: #ef4444; color: white; border: none; border-radius: 4px; padding: 4px 8px; font-size: 11px; cursor: pointer; height: 28px; font-weight: bold; flex-shrink: 0;">Cancel</button>
                                @else
                                    <button type="button" wire:click="$set('selected_gap_index', {{ $i }})" style="width: 20px; height: 20px; border-radius: 50%; border: 1px dashed #3b82f6; background: #eff6ff; color: #3b82f6; font-weight: bold; cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 12px; outline: none;" title="Insert office here">+</button>
                                    <span style="font-size: 11px; color: #9ca3af; font-style: italic;">Insert Gap</span>
                                @endif
                            </div>

                            <!-- Office Node Card -->
                            @php
                                $code = $flow_offices[$i];
                                $isHub = ($code === '[HUB]');
                                $officeName = $isHub ? 'Office Hub [Multi-Receiving]' : (collect($offices)->firstWhere('office_code', $code)['office_name'] ?? $code);
                            @endphp
                            <div style="padding: 10px 14px; background: {{ $isHub ? '#eff6ff' : '#f8fafc' }}; border: 1px solid {{ $isHub ? '#93c5fd' : '#cbd5e1' }}; border-radius: 6px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <span style="display: flex; align-items: center; justify-content: center; width: 22px; height: 22px; border-radius: 50%; background: {{ $isHub ? '#2563eb' : '#3b82f6' }}; color: #ffffff; font-size: 11px; font-weight: bold;">
                                        {{ $i + 1 }}
                                    </span>
                                    <span style="font-size: 13px; font-weight: 600; color: {{ $isHub ? '#1e40af' : '#1e293b' }};">
                                        @if($isHub) <i class="fa-solid fa-bolt" style="color: #2563eb; margin-right: 4px;"></i> @endif
                                        {{ $officeName }} ({{ $code }})
                                    </span>
                                </div>
                                <!-- Remove node button -->
                                @if(count($flow_offices) > 1)
                                    <button type="button" wire:click="removeOfficeFromFlow({{ $i }})" style="background: none; border: none; color: #ef4444; cursor: pointer; font-size: 14px; padding: 0 4px;" title="Remove office">&times;</button>
                                @endif
                            </div>
                        @endfor

                        <!-- Final Gap after last node -->
                        <div style="display: flex; justify-content: center; align-items: center; gap: 8px; margin: 4px 0;">
                            @if($selected_gap_index === count($flow_offices))
                                <div x-data="{ open: false }" @click.outside="open = false" style="position: relative; flex: 1; display: flex;">
                                    <div style="position: relative; flex: 1;">
                                        <input type="text" 
                                               class="select-input" 
                                               placeholder="Search office..." 
                                               wire:model.live="insert_office_search"
                                               @focus="open = true"
                                               style="width: 100%; height: 28px; padding: 2px 8px; font-size: 12px; border: 1px solid #cbd5e1; border-radius: 4px; box-sizing: border-box; outline: none; background: #ffffff;">
                                        
                                        <div x-show="open" style="position: absolute; bottom: 100%; left: 0; right: 0; background: #ffffff; border: 1.5px solid #cbd5e1; border-radius: 6px; max-height: 150px; overflow-y: auto; z-index: 2000; margin-bottom: 4px; box-shadow: 0 -4px 12px rgba(0,0,0,0.08);">
                                            @php
                                                $specialOffices = [
                                                    ['office_code' => '[HUB]', 'office_name' => 'Office Hub [Multi-Receiving]'],
                                                    ['office_code' => 'ORIGIN', 'office_name' => 'Originated Office'],
                                                    ['office_code' => '[H]', 'office_name' => 'Cluster Head'],
                                                ];
                                                $allAvailable = array_merge($specialOffices, $offices);
                                                $filtered = collect($allAvailable)->filter(function($off) {
                                                    if (empty($this->insert_office_search)) return true;
                                                    return stripos($off['office_name'], $this->insert_office_search) !== false 
                                                        || stripos($off['office_code'], $this->insert_office_search) !== false;
                                                });
                                            @endphp
                                                
                                            @forelse($filtered as $off)
                                                <div @click="open = false"
                                                     wire:click="selectOfficeForInsert('{{ $off['office_code'] }}', '{{ $off['office_name'] }}')"
                                                     style="padding: 6px 10px; cursor: pointer; display: flex; justify-content: space-between; font-size: 11.5px; font-family: 'Inter', sans-serif; transition: background 0.15s ease; border-bottom: 1px solid #f1f5f9;"
                                                     onmouseover="this.style.backgroundColor='#f1f5f9'"
                                                     onmouseout="this.style.backgroundColor='transparent'">
                                                    <span style="font-weight: 500; color: #1e293b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 180px;">
                                                        @if($off['office_code'] === '[HUB]') ⚡ @endif {{ $off['office_name'] }}
                                                    </span>
                                                    <span style="color: #64748b; font-weight: 600; flex-shrink: 0;">{{ $off['office_code'] }}</span>
                                                </div>
                                            @empty
                                                <div style="padding: 6px 10px; color: #94a3b8; font-size: 11.5px; font-style: italic; text-align: center;">No offices found</div>
                                            @endforelse
                                        </div>
                                    </div>
                                </div>
                                <button type="button" wire:click="insertOffice" class="btn-primary" style="padding: 4px 8px; font-size: 11px; background-color: #10b981; height: 28px; line-height: 20px; border-radius: 4px; border: none; color: white; cursor: pointer; font-weight: bold; flex-shrink: 0;">Insert</button>
                                <button type="button" wire:click="cancelInsert" style="background: #ef4444; color: white; border: none; border-radius: 4px; padding: 4px 8px; font-size: 11px; cursor: pointer; height: 28px; font-weight: bold; flex-shrink: 0;">Cancel</button>
                            @else
                                <button type="button" wire:click="$set('selected_gap_index', {{ count($flow_offices) }})" style="width: 20px; height: 20px; border-radius: 50%; border: 1px dashed #3b82f6; background: #eff6ff; color: #3b82f6; font-weight: bold; cursor: pointer; display: flex; align-items: center; justify-content: center; font-size: 12px; outline: none;" title="Insert office here">+</button>
                                <span style="font-size: 11px; color: #9ca3af; font-style: italic;">Insert Gap</span>
                            @endif
                        </div>

                    </div>
                </div>

                <!-- Modal Footer -->
                <div style="padding: 16px; border-top: 1px solid #e5e7eb; display: flex; justify-content: space-between; align-items: center; background-color: #f9fafb;">
                    <button type="button" wire:click="resetFlowToDefault" style="background: #ef4444; color: white; border: none; border-radius: 6px; padding: 8px 14px; font-size: 13px; font-weight: 600; cursor: pointer;">
                        Reset to Default
                    </button>
                    <button type="button" wire:click="$set('showFlowModal', false)" style="background: #3b82f6; color: white; border: none; border-radius: 6px; padding: 8px 16px; font-size: 13px; font-weight: 600; cursor: pointer;">
                        Close
                    </button>
                </div>

            </div>
        </div>
    @endif

    <!-- Custom Flow Creator Modal -->
    @if($showCustomFlowModal)
        <div style="position: fixed; inset: 0; background: rgba(15, 23, 42, 0.45); backdrop-filter: blur(8px); display: flex; align-items: center; justify-content: center; z-index: 9999; padding: 16px; font-family: 'Inter', sans-serif;">
            <div style="background: #ffffff; border-radius: 16px; width: 100%; max-width: 620px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04); display: flex; flex-direction: column; overflow: hidden; border: 1px solid #e2e8f0; animation: modalEnter 0.3s ease-out;">
                <!-- Header -->
                <div style="padding: 18px 24px; border-bottom: 1px solid #f1f5f9; display: flex; justify-content: space-between; align-items: center; background: #fafafa;">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <div style="width: 32px; height: 32px; border-radius: 8px; background: #e0f2fe; color: #0284c7; display: flex; align-items: center; justify-content: center;">
                            <i class="fa-solid fa-route" style="font-size: 14px;"></i>
                        </div>
                        <div>
                            <h3 style="margin: 0; font-size: 16px; font-weight: 700; color: #0f172a;">Create Custom Flow</h3>
                            <span style="font-size: 11.5px; color: #64748b;">Build a custom routing sequence for your documents</span>
                        </div>
                    </div>
                    <button type="button" wire:click="$set('showCustomFlowModal', false)" style="background: none; border: none; color: #94a3b8; font-size: 20px; cursor: pointer; padding: 4px; line-height: 1; outline: none; transition: color 0.15s;" onmouseover="this.style.color='#475569'" onmouseout="this.style.color='#94a3b8'">&times;</button>
                </div>

                <!-- Body -->
                <div style="padding: 24px; display: flex; flex-direction: column; gap: 18px; max-height: 480px; overflow-y: auto;">
                    <!-- Type of Document / Flow Name -->
                    <div style="display: flex; flex-direction: column; gap: 6px;">
                        <label style="font-size: 12.5px; font-weight: 600; color: #334155;">Type of Document (Flow Name)</label>
                        <input type="text" wire:model="customFlowDocType" placeholder="e.g. Clearance Form, Requisition Request" style="width: 100%; height: 38px; padding: 8px 12px; border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: 13.5px; outline: none; transition: border-color 0.15s;" onfocus="this.style.borderColor='#3b82f6'" onblur="this.style.borderColor='#cbd5e1'">
                        @error('customFlowDocType') <span style="font-size: 11.5px; color: #ef4444; font-weight: 500;">{{ $message }}</span> @enderror
                    </div>

                    <!-- Who can use this flow (Visibility) -->
                    @if($allowCustomFlowScopeSelection)
                    <div style="display: flex; flex-direction: column; gap: 6px;">
                        <label style="font-size: 12.5px; font-weight: 600; color: #334155;">Who can use this flow?</label>
                        <select wire:model="customFlowFor" style="width: 100%; height: 38px; padding: 0 12px; border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: 13px; outline: none; background: #ffffff;">
                            <option value="user">Only Me</option>
                            @if(auth()->user()?->details?->office_id)
                                <option value="office">My Office</option>
                            @endif
                        </select>
                        @error('customFlowFor') <span style="font-size: 11.5px; color: #ef4444; font-weight: 500;">{{ $message }}</span> @enderror
                    </div>
                    @endif

                    <!-- Flow Sequence Selector -->
                    <div style="display: flex; flex-direction: column; gap: 8px; padding: 16px; background: #f8fafc; border-radius: 12px; border: 1px solid #e2e8f0;">
                        <label style="font-size: 12.5px; font-weight: 600; color: #334155; margin-bottom: 2px;">Add Offices to Routing Sequence</label>
                        <div style="display: flex; gap: 8px; width: 100%;">
                            <select wire:model="customFlowSelectedOffice" style="flex: 1; min-width: 0; height: 38px; padding: 0 12px; border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: 13px; outline: none; background: #ffffff; overflow: hidden; text-overflow: ellipsis;">
                                <option value="">Select an Office...</option>
                                <option value="[HUB]">⚡ [HUB] (Office Hub [Multi-Receiving])</option>
                                <option value="ORIGIN">ORIGIN (Your Current Office)</option>
                                <option value="[H]">[H] (Your Cluster Head Office)</option>
                                @foreach($offices as $off)
                                    @if(!in_array($off['office_code'], ['ORIGIN', '[H]', '[HUB]']))
                                        <option value="{{ $off['office_code'] }}">{{ $off['office_name'] }} ({{ $off['office_code'] }})</option>
                                    @endif
                                @endforeach
                            </select>
                            <button type="button" wire:click="addToCustomFlowSequence" style="background: #3b82f6; color: #ffffff; border: none; padding: 0 16px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer; transition: background 0.15s;" onmouseover="this.style.backgroundColor='#2563eb'" onmouseout="this.style.backgroundColor='#3b82f6'">Add</button>
                        </div>
                    </div>

                    <!-- Visualized Current Sequence -->
                    <div style="display: flex; flex-direction: column; gap: 8px;">
                        <label style="font-size: 12.5px; font-weight: 600; color: #334155;">Routing Sequence Path</label>
                        @if(count($customFlowSequence) === 0)
                            <div style="text-align: center; padding: 30px; border: 2px dashed #cbd5e1; border-radius: 12px; color: #94a3b8; font-size: 13px;">
                                <i class="fa-solid fa-route" style="font-size: 24px; margin-bottom: 8px; display: block; color: #cbd5e1;"></i>
                                No offices added to the routing sequence yet.
                            </div>
                        @else
                            <div style="display: flex; flex-direction: column; gap: 8px;">
                                @foreach($customFlowSequence as $idx => $code)
                                    @php
                                        $isHub = ($code === '[HUB]');
                                        $name = $isHub ? 'Office Hub [Multi-Receiving]' : ($code === 'ORIGIN' ? 'ORIGIN (Your Current Office)' : ($code === '[H]' ? '[H] (Your Cluster Head Office)' : (collect($offices)->firstWhere('office_code', $code)['office_name'] ?? $code)));
                                    @endphp
                                    <div style="display: flex; align-items: center; justify-content: space-between; padding: 10px 14px; background: {{ $isHub ? '#eff6ff' : '#ffffff' }}; border: 1.5px solid {{ $isHub ? '#93c5fd' : '#e2e8f0' }}; border-radius: 10px; transition: border-color 0.15s;">
                                        <div style="display: flex; align-items: center; gap: 10px;">
                                            <span style="width: 22px; height: 22px; border-radius: 50%; background: {{ $isHub ? '#2563eb' : '#3b82f6' }}; color: #ffffff; font-size: 11px; font-weight: 700; display: flex; align-items: center; justify-content: center;">{{ $idx + 1 }}</span>
                                            <div>
                                                <span style="font-size: 13px; font-weight: 600; color: {{ $isHub ? '#1e40af' : '#1e293b' }}; display: block;">
                                                    @if($isHub) <i class="fa-solid fa-bolt" style="color: #2563eb; margin-right: 4px;"></i> @endif
                                                    {{ $name }}
                                                </span>
                                                <span style="font-size: 11px; color: #64748b; font-weight: 500;">Code: {{ $code }}</span>
                                            </div>
                                        </div>
                                        <div style="display: flex; align-items: center; gap: 4px;">
                                            <button type="button" wire:click="moveUpCustomFlowSequence({{ $idx }})" {{ $idx === 0 ? 'disabled' : '' }} style="background: none; border: none; color: {{ $idx === 0 ? '#cbd5e1' : '#64748b' }}; cursor: {{ $idx === 0 ? 'not-allowed' : 'pointer' }}; padding: 6px; border-radius: 6px; transition: background 0.15s;" onmouseover="if({{ $idx !== 0 ? 'true' : 'false' }}) this.style.backgroundColor='#f1f5f9'" onmouseout="this.style.backgroundColor='transparent'">
                                                <i class="fa-solid fa-arrow-up" style="font-size: 11px;"></i>
                                            </button>
                                            <button type="button" wire:click="moveDownCustomFlowSequence({{ $idx }})" {{ $idx === count($customFlowSequence) - 1 ? 'disabled' : '' }} style="background: none; border: none; color: {{ $idx === count($customFlowSequence) - 1 ? '#cbd5e1' : '#64748b' }}; cursor: {{ $idx === count($customFlowSequence) - 1 ? 'not-allowed' : 'pointer' }}; padding: 6px; border-radius: 6px; transition: background 0.15s;" onmouseover="if({{ $idx !== count($customFlowSequence) - 1 ? 'true' : 'false' }}) this.style.backgroundColor='#f1f5f9'" onmouseout="this.style.backgroundColor='transparent'">
                                                <i class="fa-solid fa-arrow-down" style="font-size: 11px;"></i>
                                            </button>
                                            <button type="button" wire:click="removeFromCustomFlowSequence({{ $idx }})" style="background: none; border: none; color: #ef4444; cursor: pointer; padding: 6px; border-radius: 6px; transition: background 0.15s;" onmouseover="this.style.backgroundColor='#fef2f2'" onmouseout="this.style.backgroundColor='transparent'">
                                                <i class="fa-solid fa-trash-can" style="font-size: 11px;"></i>
                                            </button>
                                        </div>
                                    </div>
                                    @if($idx < count($customFlowSequence) - 1)
                                        <div style="display: flex; justify-content: center; margin: -4px 0; color: #cbd5e1;">
                                            <i class="fa-solid fa-arrow-down" style="font-size: 12px;"></i>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        @endif
                        @error('customFlowSequence') <span style="font-size: 11.5px; color: #ef4444; font-weight: 500;">{{ $message }}</span> @enderror
                    </div>

                    @if(in_array('[HUB]', $customFlowSequence))
                        <!-- Predefined HUB Receiving Offices Selection for this Custom Flow -->
                        <div style="display: flex; flex-direction: column; gap: 8px; padding: 16px; background: rgba(245, 158, 11, 0.05); border-radius: 12px; border: 1px solid rgba(245, 158, 11, 0.25);">
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <label style="font-size: 12.5px; font-weight: 700; color: #b45309; display: flex; align-items: center; gap: 6px; margin: 0;">
                                    <i class="fa-solid fa-layer-group"></i> Predefined HUB Receiving Offices
                                </label>
                                <div style="display: flex; gap: 6px;">
                                    <button type="button" wire:click="selectAllCustomFlowHubOffices" style="padding: 3px 8px; font-size: 11px; font-weight: 600; background: #fef3c7; color: #92400e; border: 1px solid #fde68a; border-radius: 6px; cursor: pointer;">
                                        Select All
                                    </button>
                                    @if(count($customFlowHubOffices) > 0)
                                        <button type="button" wire:click="clearCustomFlowHubOffices" style="padding: 3px 8px; font-size: 11px; font-weight: 600; background: #fee2e2; color: #b91c1c; border: 1px solid #fecaca; border-radius: 6px; cursor: pointer;">
                                            Clear
                                        </button>
                                    @endif
                                </div>
                            </div>
                            <span style="font-size: 11px; color: #64748b;">Specify target receiving offices to be pre-selected when this custom flow is chosen:</span>
                            
                            <div style="display: flex; gap: 8px; width: 100%;">
                                <select wire:model="customFlowSelectedHubOffice" style="flex: 1; min-width: 0; height: 38px; padding: 0 12px; border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: 13px; outline: none; background: #ffffff;">
                                    <option value="">Select a Hub Recipient Office...</option>
                                    <option value="ALL">🌟 ALL OFFICES (Broadcast to All)</option>
                                    @foreach($offices as $off)
                                        @if(!in_array($off['office_code'], ['ORIGIN', '[H]', '[HUB]']))
                                            <option value="{{ $off['office_code'] }}">{{ $off['office_name'] }} ({{ $off['office_code'] }})</option>
                                        @endif
                                    @endforeach
                                </select>
                                <button type="button" wire:click="selectCustomFlowHubOffice(customFlowSelectedHubOffice)" style="background: #f59e0b; color: #ffffff; border: none; padding: 0 16px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer;">Add</button>
                            </div>

                            <div style="display: flex; flex-wrap: wrap; gap: 6px; margin-top: 6px; padding: 8px; background: #ffffff; border: 1px solid #fde68a; border-radius: 8px; min-height: 38px;">
                                @forelse($customFlowHubOffices as $idx => $code)
                                    @php
                                        $isAll = ($code === 'ALL');
                                        $name = $isAll ? '🌟 ALL OFFICES' : (collect($offices)->firstWhere('office_code', $code)['office_name'] ?? $code);
                                    @endphp
                                    <div style="display: inline-flex; align-items: center; gap: 6px; background: #fef3c7; color: #92400e; padding: 4px 10px; border-radius: 16px; font-size: 11.5px; font-weight: 600; border: 1px solid #fcd34d;">
                                        <span>{{ $name }} ({{ $code }})</span>
                                        <button type="button" wire:click="removeCustomFlowHubOffice({{ $idx }})" style="background: none; border: none; color: #ef4444; cursor: pointer; font-size: 13px; font-weight: bold; line-height: 1; padding: 0;">&times;</button>
                                    </div>
                                @empty
                                    <div style="font-size: 11.5px; color: #94a3b8; font-style: italic; display: flex; align-items: center; justify-content: center; width: 100%;">
                                        No hub receiving offices selected yet.
                                    </div>
                                @endforelse
                            </div>
                        </div>
                    @endif
                </div>

                <!-- Footer -->
                <div style="padding: 16px 24px; border-top: 1px solid #f1f5f9; display: flex; justify-content: flex-end; gap: 12px; background: #fafafa;">
                    <button type="button" wire:click="$set('showCustomFlowModal', false)" style="background: #ffffff; border: 1.5px solid #cbd5e1; color: #334155; padding: 8px 16px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer; transition: background 0.15s;" onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background='#ffffff'">Cancel</button>
                    <button type="button" wire:click="saveCustomFlow" style="background: #10b981; border: none; color: #ffffff; padding: 8px 20px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer; transition: background 0.15s;" onmouseover="this.style.backgroundColor='#059669'" onmouseout="this.style.backgroundColor='#10b981'">Save & Select Flow</button>
                </div>
            </div>
        </div>
        <style>
            @keyframes modalEnter {
                from { transform: scale(0.95); opacity: 0; }
                to { transform: scale(1); opacity: 1; }
            }
        </style>
    @endif

    <!-- Toast Alert message -->
    @if(!empty($toastMessage))
        <div style="position: fixed; bottom: 20px; left: 20px; z-index: 99999; background: #ef4444; color: #fff; padding: 12px 18px; border-radius: 8px; box-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05); display: flex; align-items: center; gap: 10px; font-family: 'Inter', sans-serif; font-size: 13px; font-weight: 500; animation: toastSlideIn 0.3s cubic-bezier(0.16, 1, 0.3, 1); max-width: 380px;">
            <i class="fa-solid fa-triangle-exclamation" style="font-size: 16px; color: #fee2e2;"></i>
            <span style="line-height: 1.4;">{{ $toastMessage }}</span>
            <button type="button" wire:click="$set('toastMessage', '')" style="background: none; border: none; color: #fee2e2; font-size: 18px; cursor: pointer; margin-left: auto; outline: none; padding: 0 4px; display: flex; align-items: center; justify-content: center; height: 20px; width: 20px; border-radius: 50%;" onmouseover="this.style.background='rgba(255,255,255,0.1)'" onmouseout="this.style.background='transparent'">&times;</button>
        </div>
        <script>
            setTimeout(() => {
                @this.set('toastMessage', '');
            }, 6000);
        </script>
        <style>
            @keyframes toastSlideIn {
                from { transform: translateX(-100%); opacity: 0; }
                to { transform: translateX(0); opacity: 1; }
            }
        </style>
    @endif

    <!-- Success Modal with Print QR Code -->
    @if($showSuccessModal && !empty($createdTransactionSummary))
        <div class="dts-success-modal-backdrop">
            <div class="dts-success-modal-card">
                
                <!-- Success Header -->
                <div class="dts-success-header">
                    <div class="dts-success-icon">
                        <i class="fa-solid fa-check"></i>
                    </div>
                    <h3 class="dts-success-title">Transaction Created Successfully!</h3>
                    <p class="dts-success-control-no">Control No: <strong>{{ $createdTransactionSummary['control_number'] }}</strong></p>
                </div>

                <!-- Modal Content Details -->
                <div class="dts-success-body">
                    <!-- QR Code Image -->
                    <div class="dts-success-qr-box">
                        <img src="https://api.qrserver.com/v1/create-qr-code/?size=180x180&data={{ urlencode($createdTransactionSummary['qr_code']) }}" alt="QR Code" style="width: 160px; height: 160px; display: block; margin: 0 auto 8px auto;">
                        <div class="dts-success-qr-code">{{ $createdTransactionSummary['control_number'] }}</div>
                        <div class="dts-success-qr-meta">{{ $createdTransactionSummary['office'] }} • {{ $createdTransactionSummary['type'] }}</div>
                    </div>

                    <!-- Summary Table -->
                    <div class="dts-success-summary-box">
                        <div class="dts-success-summary-row">
                            <span class="dts-success-summary-label">Issuer/Encoder:</span>
                            <span class="dts-success-summary-value">{{ $createdTransactionSummary['requestor'] }} @if(!empty($createdTransactionSummary['requestor_position'])) ({{ $createdTransactionSummary['requestor_position'] }}) @endif</span>
                        </div>
                        <div class="dts-success-summary-row">
                            <span class="dts-success-summary-label">Originating Office:</span>
                            <span class="dts-success-summary-value">{{ $createdTransactionSummary['office'] }}</span>
                        </div>
                        <div class="dts-success-summary-row">
                            <span class="dts-success-summary-label">Subject:</span>
                            <span class="dts-success-summary-value" style="max-width: 260px; text-align: right; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $createdTransactionSummary['subject'] }}</span>
                        </div>
                    </div>
                </div>

                <!-- Footer Actions -->
                <div class="dts-success-footer">
                    <button type="button" onclick="if(window.openDynamicPrintModal) { openDynamicPrintModal('{{ $createdTransactionSummary['qr_code'] }}'); } else { printQrCodeOnly(); }" class="dts-success-btn-print">
                        <i class="fa-solid fa-print"></i> Print QR Code
                    </button>
                    <button type="button" wire:click="closeSuccessModal" class="dts-success-btn-done">
                        Done / Create Another
                    </button>
                </div>
            </div>
        </div>

        <script>
            /**
             * Prints qr code only.
             */
            function printQrCodeOnly() {
                const controlNo = "{{ $createdTransactionSummary['control_number'] }}";
                const office = "{{ $createdTransactionSummary['office'] }}";
                const type = "{{ $createdTransactionSummary['type'] }}";
                const subject = "{{ addslashes($createdTransactionSummary['subject']) }}";
                const requestor = "{{ addslashes($createdTransactionSummary['requestor']) }}";
                const qrUrl = "https://api.qrserver.com/v1/create-qr-code/?size=220x220&data={{ urlencode(base64_encode($createdTransactionSummary['qr_code'])) }}";

                const printWin = window.open('', '_blank', 'width=600,height=600');
                printWin.document.write(`
                    <!DOCTYPE html>
                    <html>
                    <head>
                        <title>Print QR Code - \${controlNo}</title>
                        <style>
                            body { font-family: 'Inter', sans-serif; text-align: center; padding: 40px; }
                            .print-box { border: 2px solid #000; padding: 24px; border-radius: 12px; display: inline-block; max-width: 350px; }
                            .qr-img { width: 200px; height: 200px; }
                            .ctrl-no { font-size: 18px; font-weight: bold; font-family: monospace; margin-top: 12px; }
                            .meta { font-size: 12px; color: #333; margin-top: 6px; }
                            @media print {
                                body { padding: 0; }
                            }
                        </style>
                    </head>
                    <body>
                        <div class="print-box">
                            <img src="\${qrUrl}" class="qr-img" />
                        </div>
                        <script>
                            /**
                             * Onloads action.
                             */
                            window.onload = function() { window.print(); window.close(); }
                        <\/script>
                    </body>
                    </html>
                `);
                printWin.document.close();
            }
        </script>
    @endif

    <!-- Dynamic QR Code Print Modal -->
    @include('components.dts.qr-print-modal')

    <!-- Office Hub Selection Modal -->
    <x-dts.hub-collective-modal 
        :show="$showHubModal" 
        :search="$hubModalSearch" 
        :selected="$hubModalTempSelected" 
        :offices="$offices" 
    />
</div>