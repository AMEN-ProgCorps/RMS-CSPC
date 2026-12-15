<?php
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

new #[Layout('layouts.dts')] #[Title('Document Tracking System - Create Internal Transaction')] class extends Component {
    use WithFileUploads;

    public $uploadedFile = null;
    public bool $enableCreationAttachment = true;
    public bool $requireAttachment = false;

    public string $availabilityMessage = '';
    public ?bool $isAvailable = null;

    public string $seq_number = '';
    public string $unit_college = '';
    public string $requestor_name = '';
    public string $requestor_label = '';
    public string $type_of_document = '';
    public bool $showDocTypeDropdown = false;
    public ?string $classification = null;
    public string $subject = '';
    public string $action_needed = '';
    public string $transaction_flow = '';
    public string $copy_furnished = 'Yes';

    public array $cf_selected_offices = [];
    public string $cf_search = '';

    public array $offices = [];
    public array $officeClusters = [];
    public array $flows = [];

    // Flow Diagram modal states
    public bool $showFlowModal = false;
    public array $flow_offices = [];
    public ?int $selected_gap_index = null;
    public string $insert_office_code = '';
    public string $insert_office_search = '';

    // Custom flow creator fields
    public bool $showCustomFlowModal = false;
    public string $customFlowDocType = '';
    public array $customFlowSequence = [];
    public string $customFlowSelectedOffice = '';
    public string $customFlowFor = 'user';
    public bool $allowCustomFlowScopeSelection = false;
    public string $toastMessage = '';
    public string $rateLimitError = '';

    // Email Access & Password management fields
    public bool $showEmailAccessModal = false;
    public string $email_access_input = '';
    public array $authorized_emails = [];
    public string $document_password_input = '';

    // Edit Requestor properties
    public bool $showEditRequestorModal = false;
    public ?int $editingRequestorId = null;
    public string $editRequestorName = '';
    public string $editRequestorPosition = '';
    public string $editRequestorOriginalName = '';

    public bool $showRequestorDropdown = false;
    public bool $showSuccessModal = false;
    public array $createdTransactionSummary = [];

    /**
     * Retrieves all configured DTS action options (built-in and custom).
     *
     * @return array<int, string>
     */
    public function getActionOptionsProperty(): array
    {
        return \App\Services\DtsRoutingService::getActionOptions(true);
    }

    /**
     * Selects requestor and populates the details panel.
     *
     * @param string $name
     * @param string $position
     *
     * @return void
     */
    public function selectRequestor(string $name, string $position): void
    {
        $this->requestor_name = $name;
        $this->requestor_label = $position;
        $this->showRequestorDropdown = false;
    }

    /**
     * Starts edit requestor.
     *
     * @param int $id
     *
     * @return void
     */
    public function startEditRequestor(int $id): void
    {
        $req = DB::table('dts_requestor_history')->where('id', $id)->first();
        if (!$req) {
            return;
        }

        $userOfficeCode = $this->unit_college ?: (auth()->user()?->details?->office?->office_code);
        $isSuperAdmin = auth()->user()?->permissions?->is_sadm ?? false;

        if (!$isSuperAdmin && $req->office !== $userOfficeCode) {
            return;
        }

        $this->editingRequestorId = $req->id;
        $this->editRequestorName = $req->requestor_name;
        $this->editRequestorPosition = $req->requestor_position ?? '';
        $this->editRequestorOriginalName = $req->requestor_name;
        $this->showEditRequestorModal = true;
        $this->showRequestorDropdown = false;
    }

    /**
     * Updates requestor.
     * @return void
     */
    public function updateRequestor(): void
    {
        $this->validate([
            'editRequestorName' => 'required|string|max:255',
            'editRequestorPosition' => 'nullable|string|max:255',
        ]);

        if (!$this->editingRequestorId) {
            return;
        }

        $name = trim($this->editRequestorName);
        $pos = trim($this->editRequestorPosition ?? '');

        $userOfficeCode = $this->unit_college ?: (auth()->user()?->details?->office?->office_code);
        $isSuperAdmin = auth()->user()?->permissions?->is_sadm ?? false;

        $req = DB::table('dts_requestor_history')->where('id', $this->editingRequestorId)->first();
        if (!$req || (!$isSuperAdmin && $req->office !== $userOfficeCode)) {
            $this->addError('editRequestorName', 'Unauthorized: Only your office can edit this requestor record.');
            return;
        }

        DB::table('dts_requestor_history')
            ->where('id', $this->editingRequestorId)
            ->update([
                'requestor_name' => $name,
                'requestor_position' => $pos,
                'updated_at' => now(),
            ]);

        if (isset($this->requestor_name) && $this->requestor_name === $this->editRequestorOriginalName) {
            $this->requestor_name = $name;
            $this->requestor_label = $pos;
        }

        $this->editingRequestorId = null;
        $this->editRequestorName = '';
        $this->editRequestorPosition = '';
        $this->editRequestorOriginalName = '';
        $this->showEditRequestorModal = false;
    }

    /**
     * Closes the success modal.
     * @return void
     */
    public function closeSuccessModal(): void
    {
        $this->showSuccessModal = false;
        $this->createdTransactionSummary = [];
    }

    /**
     * Toggles the email access modal setting or state.
     * @return void
     */
    public function toggleEmailAccessModal(): void
    {
        if ($this->showEmailAccessModal && trim($this->email_access_input) !== '') {
            $this->addAuthorizedEmail();
            if ($this->getErrorBag()->has('email_access_input')) {
                return;
            }
        }
        $this->showEmailAccessModal = !$this->showEmailAccessModal;
    }

    /**
     * Adds one or more email addresses from the input box into $authorized_emails.
     */
    public function addAuthorizedEmail(): void
    {
        $this->resetErrorBag('email_access_input');
        $raw = trim($this->email_access_input);
        if ($raw === '') {
            return;
        }

        $parsed = \App\Services\DtsEmailAccessService::parseEmails($raw);
        if (!empty($parsed['invalid'])) {
            $this->addError('email_access_input', 'Invalid email address: ' . implode(', ', $parsed['invalid']));
            return;
        }

        $merged = array_values(array_unique(array_merge($this->authorized_emails, $parsed['valid'])));
        $this->authorized_emails = $merged;
        $this->email_access_input = '';
    }

    /**
     * Removes an authorized email chip by index.
     */
    public function removeAuthorizedEmail(int $index): void
    {
        if (isset($this->authorized_emails[$index])) {
            unset($this->authorized_emails[$index]);
            $this->authorized_emails = array_values($this->authorized_emails);
        }
    }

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
        if ($perms && !$perms->is_sadm && !($perms->can_dts_create_internal ?? $perms->can_dts_use_internal)) {
            abort(403, 'Unauthorized access to Internal transactions.');
        }

        $this->unit_college = auth()->user()?->details?->office?->office_code ?? '';
        $sysTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
        $attCfg = DB::table($sysTbl)->whereIn('key', ['dts_enable_creation_attachment_internal', 'dts_required_attachment_internal', 'dts_required_upload_file'])->pluck('value', 'key');
        $this->enableCreationAttachment = ($attCfg['dts_enable_creation_attachment_internal'] ?? 'true') !== 'false';
        $this->requireAttachment = array_key_exists('dts_required_attachment_internal', $attCfg->all())
            ? ($attCfg['dts_required_attachment_internal'] === 'true')
            : (($attCfg['dts_required_upload_file'] ?? 'false') === 'true');

        $this->offices = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')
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
                if ($cc !== '') {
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
            ->whereIn('flow_use', ['internal', 'none'])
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

        $userOfficeCode = auth()->user()?->details?->office?->office_code;
        if ($userOfficeCode) {
            $this->unit_college = $userOfficeCode;
        }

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

        $controlNumber = 'INT-' . now()->format('Y-m') . '-' . $this->seq_number;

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
        $prefix = 'INT-' . now()->format('Y-m') . '-';
        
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
     * Lifecycle hook executed after updating the type of document property.
     *
     * @param mixed $value
     *
     * @return void
     */
    public function updatedTypeOfDocument($value): void
    {
        if (empty($value)) {
            $this->applyTypeOfDocument(null);
            return;
        }

        // Typed text only carries the name, so match it against the flows this screen
        // may use; the dropdown passes a flow_code for an exact match.
        $this->applyTypeOfDocument($this->resolveFlow(null, (string) $value));
    }

    /**
     * Selects document type and populates the details panel.
     *
     * @param string $flowName
     * @param string $flowCode
     *
     * @return void
     */
    public function selectDocumentType(string $flowName, string $flowCode = ''): void
    {
        $this->type_of_document = $flowName;
        $this->showDocTypeDropdown = false;
        $this->applyTypeOfDocument($this->resolveFlow($flowCode ?: null, $flowName));
    }

    /**
     * flow_name is not unique anymore, so resolve a picker selection by flow_code
     * whenever the dropdown provides one.
     */
    protected function resolveFlow(?string $flowCode, string $flowName): ?object
    {
        if ($flowCode) {
            $listed = collect($this->flows)->firstWhere('flow_code', $flowCode);
            if ($listed) {
                return (object) $listed;
            }

            $flow = DB::table('dts_transaction_flow')->where('flow_code', $flowCode)->first();
            if ($flow) {
                return $flow;
            }
        }

        $listed = collect($this->flows)->firstWhere('flow_name', $flowName);
        if ($listed) {
            return (object) $listed;
        }

        return DB::table('dts_transaction_flow')
            ->where('flow_name', $flowName)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();
    }

    /**
     * Filters and queries type of document based on criteria.
     *
     * @param ?object $flow
     *
     * @return void
     */
    protected function applyTypeOfDocument(?object $flow): void
    {
        if ($flow) {
            $this->transaction_flow = $flow->flow_code;
            $this->updatedTransactionFlow($flow->flow_code);
            return;
        }

        $this->transaction_flow = '';
        $this->flow_offices = [];
        $this->cf_selected_offices = [];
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

            $originOfficeCode = $this->unit_college;
            $originOffice = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('office_code', $originOfficeCode)->first();
            $clusterHead = null;
            if ($originOffice && $originOffice->cluster) {
                $cluster = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_cluster') ? 'sys_cluster' : 'cluster')->where('cluster_code', $originOffice->cluster)->first();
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
     * Appends a selected office to the flow from the top Add bar.
     */
    public function addOfficeToFlow(): void
    {
        if (empty($this->insert_office_code) && !empty($this->insert_office_search)) {
            $search = trim($this->insert_office_search);
            $matched = collect($this->offices)->first(function ($off) use ($search) {
                return strcasecmp($off['office_code'], $search) === 0
                    || strcasecmp($off['office_name'], $search) === 0
                    || strcasecmp($off['office_name'] . ' (' . $off['office_code'] . ')', $search) === 0;
            });
            if ($matched) {
                $this->insert_office_code = $matched['office_code'];
            }
        }

        if (!empty($this->insert_office_code)) {
            $this->flow_offices[] = $this->insert_office_code;
            $this->flow_offices = array_values($this->flow_offices);
            $this->insert_office_code = '';
            $this->insert_office_search = '';
            $this->selected_gap_index = null;
        }
    }

    /**
     * Reorders an office node in the flow via drag-and-drop.
     */
    public function reorderFlowOffice(int $fromIndex, int $toIndex): void
    {
        $count = count($this->flow_offices);
        if ($fromIndex < 0 || $fromIndex >= $count || $toIndex < 0 || $toIndex >= $count || $fromIndex === $toIndex) {
            return;
        }

        $moved = array_splice($this->flow_offices, $fromIndex, 1);
        array_splice($this->flow_offices, $toIndex, 0, $moved);
        $this->flow_offices = array_values($this->flow_offices);
        $this->selected_gap_index = null;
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
        
        $type = 'INT';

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
                    'flow_use' => 'internal',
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

                $this->transaction_flow = $flowCode;
            });

            // Reload flows list
            $userOfficeId = auth()->user()?->details?->office_id;
            $this->flows = DB::table('dts_transaction_flow')
                ->where('is_active', true)
                ->whereIn('flow_use', ['internal', 'none'])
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

        $isRequired = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings')->where('key', 'dts_email_access_required_internal')->value('value') === 'true';

        $combinedEmailParse = \App\Services\DtsEmailAccessService::parseEmails(
            array_merge($this->authorized_emails, trim($this->email_access_input) !== '' ? [$this->email_access_input] : [])
        );

        if (!empty($combinedEmailParse['invalid'])) {
            $this->addError('email_access_input', 'The Authorized Email must be a valid email address.');
            return;
        }

        $allAuthorizedEmails = $combinedEmailParse['valid'];

        if ($isRequired) {
            if (empty($allAuthorizedEmails)) {
                $this->addError('email_access_input', 'The Authorized Email Address is required.');
                return;
            }
            $this->validate([
                'document_password_input' => 'required|string|min:4',
            ], [
                'document_password_input.required' => 'The Document Password is required.',
                'document_password_input.min' => 'The Document Password must be at least 4 characters.',
            ]);
        } else {
            $this->validate([
                'document_password_input' => 'nullable|string|min:4',
            ], [
                'document_password_input.min' => 'The Document Password must be at least 4 characters.',
            ]);
        }

        if (empty($this->seq_number)) {
            $this->generateRandomSeq();
        }

        $officeTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office';

        $this->validate([
            'unit_college' => "required|string|exists:{$officeTbl},office_code",
            'seq_number' => 'required|string|max:50',
            'requestor_name' => 'required|string|max:255',
            'requestor_label' => 'nullable|string|max:255',
            'type_of_document' => 'nullable|string|max:255',
            'action_needed' => 'required|string|max:255',
            'subject' => 'required|string|max:500',
            'transaction_flow' => 'required|string|exists:dts_transaction_flow,flow_code',
            'copy_furnished' => 'required|string|in:Yes,No',
            'cf_selected_offices' => 'nullable|array',
        ]);

        $sysTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
        $attCfg = DB::table($sysTbl)->whereIn('key', ['dts_enable_creation_attachment_internal', 'dts_required_attachment_internal', 'dts_required_upload_file'])->pluck('value', 'key');
        $this->enableCreationAttachment = ($attCfg['dts_enable_creation_attachment_internal'] ?? 'true') !== 'false';
        $this->requireAttachment = array_key_exists('dts_required_attachment_internal', $attCfg->all())
            ? ($attCfg['dts_required_attachment_internal'] === 'true')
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

        $originOfficeCode = $this->unit_college;
        $originOffice = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('office_code', $originOfficeCode)->first();
        $clusterHead = null;
        if ($originOffice && $originOffice->cluster) {
            $cluster = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_cluster') ? 'sys_cluster' : 'cluster')->where('cluster_code', $originOffice->cluster)->first();
            if ($cluster) {
                $clusterHead = $cluster->cluster_head;
            }
        }

        $flowError = $this->validateTransactionFlow($originOfficeCode, $clusterHead);
        if ($flowError) {
            $this->addError('transaction_flow', $flowError);
            $this->toastMessage = $flowError;
            return;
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

                $controlNumber = 'INT-' . now()->format('Y-m') . '-' . $this->seq_number;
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

            // Resolve or create record in dts_requestor_history
            $reqName = trim($this->requestor_name);
            $reqPos = trim($this->requestor_label ?? '');
            $reqOffice = $this->unit_college;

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

            // Check if flow sequence was modified
            $flowCode = $this->transaction_flow;
            $flow = DB::table('dts_transaction_flow')->where('flow_code', $this->transaction_flow)->first();
            
            // Find cluster head of the originating office
            $originOfficeCode = $this->unit_college;
            $originOffice = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('office_code', $originOfficeCode)->first();
            $clusterHead = null;
            if ($originOffice && $originOffice->cluster) {
                $cluster = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_cluster') ? 'sys_cluster' : 'cluster')->where('cluster_code', $originOffice->cluster)->first();
                if ($cluster) {
                    $clusterHead = $cluster->cluster_head;
                }
            }

            $this->flow_offices = $this->ensureOriginBounds($this->flow_offices, $originOfficeCode);

            // Resolve dynamic ORIGIN and [H] to the creator's office / cluster head for all elements (used dynamically)
            $resolvedOffices = [];
            foreach ($this->flow_offices as $officeCode) {
                $resolved = $officeCode;
                if ($officeCode === 'ORIGIN') {
                    $resolved = $originOfficeCode;
                } elseif ($officeCode === '[H]') {
                    $resolved = $clusterHead ?: $originOfficeCode;
                }
                
                // Deduplicate adjacent/consecutive identical offices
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

            $resolvedPredefined = [];
            if ($flow) {
                $predefinedOffices = DB::table('dts_sequence_list')
                    ->where('control_id', $flow->id)
                    ->orderBy('sequence_ranking', 'asc')
                    ->pluck('office_code')
                    ->toArray();

                foreach ($predefinedOffices as $officeCode) {
                    $resolved = $officeCode;
                    if ($officeCode === 'ORIGIN') {
                        $resolved = $originOfficeCode;
                    } elseif ($officeCode === '[H]') {
                        $resolved = $clusterHead ?: $originOfficeCode;
                    }
                    if (empty($resolvedPredefined) || end($resolvedPredefined) !== $resolved) {
                        $resolvedPredefined[] = $resolved;
                    }
                }
            }

            // Always copy the flow to dts_sequence_list to make it unique per transaction
            $flowCode = 'FLOW-CUSTOM-' . strtoupper(Str::random(10));
            $maxId = DB::table('dts_transaction_flow')->max('id') ?? 0;
            $newFlowId = $maxId + 1;

            DB::table('dts_transaction_flow')->insert([
                'flow_code' => $flowCode,
                'flow_name' => 'Flow for ' . $controlNumber . ' (' . $flowCode . ')',
                'id' => $newFlowId,
                'is_active' => 1,
                'added_by' => auth()->id() ?? 1,
                'date_added' => now(),
                'flow_use' => 'internal',
                'flow_for' => 'system',
                'referenced_flow' => $flow ? ('REF-' . (str_starts_with($flow->flow_code, 'FLOW-PREDEFINED') || str_starts_with($flow->flow_code, 'PREDEFINED') ? 'PREDEFINED' : 'CUSTOM') . '-' . $flow->id) : null,
            ]);

            $autoFwdSetting = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings')->where('key', 'dts_auto_forward_created_transaction')->value('value');
            $shouldAutoForward = ($autoFwdSetting !== 'false') && (count($resolvedOffices) > 1);

            $isOutsideWorkingHours = \App\Services\DtsWorkingHoursService::isEnabled() && !\App\Services\DtsWorkingHoursService::isWithinWorkingHours();
            if ($isOutsideWorkingHours) {
                $shouldAutoForward = false;
            }

            $originOfficeCode = $this->unit_college;
            $nextOfficeCode = $resolvedOffices[1] ?? $originOfficeCode;
            $currentOffice = $shouldAutoForward ? $nextOfficeCode : ($resolvedOffices[0] ?? $originOfficeCode);
            $initialSequence = $shouldAutoForward ? 2 : 1;

            foreach ($this->flow_offices as $rank => $officeCode) {
                $toSave = $officeCode;
                if ($officeCode === $originOfficeCode) {
                    $toSave = 'ORIGIN';
                } elseif ($officeCode === $clusterHead) {
                    $toSave = '[H]';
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
                    'note' => ($rank === 0) ? ($isOutsideWorkingHours ? 'Created outside working hours. Scheduled for dispatch at ' . \App\Services\DtsWorkingHoursService::getNextWorkingHoursStart()->format('M d, Y g:i A') : ($shouldAutoForward ? 'Created & auto-forwarded transaction' : 'Created internal transaction')) : null,
                    'total_time_received' => ($rank === 0) ? '-' : null,
                    'total_time_completed' => null,
                ]);
            }

            $qrCodeId = $this->generatedQrCode;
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
            $transactionId = 'TRANS-' . strtoupper(Str::random(10));

            // Insert into dts_transactions
            DB::table('dts_transactions')->insert([
                'transaction_id' => $transactionId,
                'enable_notif' => 1,
                'trans_type' => 'internal',
                'doc_dir' => $docDir,
                'qr_code' => $qrCodeId,
                'current_office' => $currentOffice,
                'status' => 'ongoing',
                'sequence' => $initialSequence,
                'pending_working_hours_dispatch' => $isOutsideWorkingHours,
            ]);

            $copyFilledId = null;
            // Insert Copy Furnished records
            if ($this->copy_furnished === 'Yes' && count($this->cf_selected_offices) > 0) {
                $assignOfficesId = (DB::table('dts_copy_filled_transaction')->max('assign_offices_id') ?? 1000) + 1;

                $finalCfOffices = [];
                foreach ($this->cf_selected_offices as $cfOffice) {
                    if ($cfOffice === 'ALL') {
                        $allOffices = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->pluck('office_code')->toArray();
                        foreach ($allOffices as $oCode) {
                            $finalCfOffices[] = $oCode;
                        }
                    } else {
                        $finalCfOffices[] = $cfOffice;
                    }
                }
                $finalCfOffices = array_values(array_unique(array_filter($finalCfOffices)));

                $copyFilledId = DB::table('dts_copy_filled_transaction')->insertGetId([
                    'control_num' => $controlNumber,
                    'total_office' => count($finalCfOffices),
                    'assign_offices_id' => $assignOfficesId,
                    'data_created' => now(),
                    'date_modified' => now(),
                ]);

                foreach ($finalCfOffices as $cfOffice) {
                    DB::table('dts_copy_filled_to_office')->insert([
                        'control_id' => $assignOfficesId,
                        'office_code' => $cfOffice,
                    ]);
                }
            }

            $emailAccessId = \App\Services\DtsEmailAccessService::syncEmailsForTransaction(
                $transactionId,
                $allAuthorizedEmails
            );

            // Insert into dts_transaction_details with requestor_id and source_office = null
            DB::table('dts_transaction_details')->insert([
                'id' => $transactionId,
                'type' => 'internal',
                'created_by' => auth()->id(),
                'originated_from' => $this->unit_college,
                'requestor_id' => $requestorId,
                'source_office' => null,
                'subject' => $this->subject,
                'classification' => null,
                'action_needed' => $this->action_needed,
                'current_office_hold' => $currentOffice,
                'status' => 'ongoing',
                'document_password' => $this->document_password_input ?: null,
                'email_access' => $emailAccessId,
                'transaction_flow' => $flowCode,
                'is_active' => 1,
                'copy_filled_id' => $copyFilledId ?: null,
                'control_number' => $controlNumber,
                'date_created' => now(),
            ]);

            if ($shouldAutoForward) {
                $originOfficeName = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('office_code', $originOfficeCode)->value('office_name') ?: $originOfficeCode;

                // Step 1 log: Completed/Forwarded at origin
                DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')->insert([
                    'transaction_id' => $transactionId,
                    'office_code' => $originOfficeCode,
                    'type' => 'received',
                    'date_in' => now(),
                    'date_out' => now(),
                    'notes' => 'Internal transaction created & auto-forwarded',
                    'performed_by' => auth()->id(),
                ]);

                // Step 2 log: Pending forwarding log at target destination office
                DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')->insert([
                    'transaction_id' => $transactionId,
                    'office_code' => $nextOfficeCode,
                    'type' => 'forwarded',
                    'date_in' => null,
                    'date_out' => null,
                    'notes' => 'Forwarded from ' . $originOfficeName,
                    'performed_by' => auth()->id(),
                ]);
            } else {
                // Initial tracking log at origin waiting to be forwarded
                DB::table(\Illuminate\Support\Facades\Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs')->insert([
                    'transaction_id' => $transactionId,
                    'office_code' => $this->unit_college,
                    'type' => 'received',
                    'date_in' => now(),
                    'date_out' => null,
                    'notes' => $isOutsideWorkingHours
                        ? 'Internal transaction created outside working hours. Scheduled for dispatch at ' . \App\Services\DtsWorkingHoursService::getNextWorkingHoursStart()->format('M d, Y g:i A')
                        : 'Internal transaction created',
                    'performed_by' => auth()->id(),
                ]);
            }

            DB::commit();

            // Notifications
            if ($shouldAutoForward) {
                \App\Services\DtsNotificationService::notifyWaitingToBeReceived($currentOffice, $controlNumber, $transactionId);
                $userFirstName = auth()->user()?->details?->first_name ?: (auth()->user()?->username ?: 'User');
                \App\Services\DtsNotificationService::notifyForwarded($originOfficeCode, $userFirstName, $controlNumber, $transactionId);
            } else {
                if (!empty($currentOffice)) {
                    \App\Services\DtsNotificationService::notifyWaitingToBeReceived($currentOffice, $controlNumber, $transactionId);
                }
            }

            // Save summary info for Success Modal
            $this->createdTransactionSummary = [
                'control_number' => $controlNumber,
                'subject' => $this->subject,
                'requestor' => $this->requestor_name,
                'requestor_position' => $this->requestor_label,
                'qr_code' => $this->generatedQrCode,
                'office' => $this->unit_college,
                'type' => 'Internal Transaction',
            ];

            // Reset form fields
            $this->seq_number = '';
            $this->requestor_name = '';
            $this->requestor_label = '';
            $this->type_of_document = '';
            $this->subject = '';
            $this->action_needed = '';
            $this->transaction_flow = '';
            $this->copy_furnished = 'Yes';
            $this->cf_selected_offices = [];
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
                <div class="dts-cspc-banner-sub">Internal Transaction</div>
                <p class="dts-cspc-banner-desc">Create a new Internal document transaction</p>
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

    <!-- Internal Transaction Form -->
    <form class="rms-form" wire:submit.prevent="save">
            
            <!-- Form Fields -->
            <div>
                
                @if(auth()->user()?->permissions?->can_dts_modify_control_no)
                    <!-- Original Control Number Input Field -->
                    <div class="control-wrapper dts-control-card">
                        <div class="dts-section-head">
                            <span class="dts-section-num">#</span>
                            <i class="fa-solid fa-hashtag dts-section-ico" aria-hidden="true"></i>
                            <div class="dts-section-meta">
                                <div class="dts-section-title">Control Number <span class="dts-section-badge">Admin</span></div>
                                <div class="dts-section-sub">Optionally assign or verify a custom sequence number for this transaction.</div>
                            </div>
                        </div>
                        <div class="dts-control-card-body">
                        <label class="control-label">Control Number:</label>
                        <div style="display: flex; gap: 8px; align-items: center;">
                            <div style="display: flex; align-items: center; max-width: 300px; border: 1px solid #ced4da; border-radius: 4px; overflow: hidden; background: #e9ecef; height: 32px; box-sizing: border-box;">
                                <span style="padding: 0 10px; font-family: 'Inter', sans-serif; font-size: 13px; color: #495057; font-weight: 600; border-right: 1px solid #ced4da; user-select: none; line-height: 30px;">
                                    INT-{{ now()->format('Y-m') }}-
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

                        </div>
                        @if($availabilityMessage)
                            <span style="font-size: 12px; margin-top: 4px; display: block; font-weight: 600; color: {{ $isAvailable ? '#10b981' : '#dc2626' }};">
                                {{ $availabilityMessage }}
                            </span>
                        @endif
                        @error('seq_number')
                            <span class="error-msg" style="color: #dc2626; font-size: 12px; margin-top: 4px; display: block;">{{ $message }}</span>
                        @enderror
                        </div>
                    </div>
                @endif

                <!-- 2-Column Renovated Internal Transaction Layout -->
                <div class="dts-create-grid">
                    <!-- LEFT COLUMN: Transaction Details -->
                    <div class="dts-create-col-left">
                        <div class="dts-section-head">
                            <span class="dts-section-num">1</span>
                            <i class="fa-regular fa-user dts-section-ico" aria-hidden="true"></i>
                            <div class="dts-section-meta">
                                <div class="dts-section-title">Requestor Information</div>
                                <div class="dts-section-sub">Provide the details of the person making the request, document subject, and action needed.</div>
                            </div>
                        </div>
                        <!-- Unit/College field -->
                        @if(auth()->user()?->permissions?->is_sadm)
                        <div class="dts-field-group">
                            <label class="input-label">Originating Unit/College</label>
                            <select wire:model="unit_college" class="select-input dts-full-input">
                                <option value="">Select Unit/College</option>
                                @foreach($offices as $office)
                                    <option value="{{ $office['office_code'] }}">{{ $office['office_name'] }} ({{ $office['office_code'] }})</option>
                                @endforeach
                            </select>
                            @error('unit_college')
                                <span class="error-msg" style="color: #dc2626; font-size: 12px; margin-top: 4px; display: block;">{{ $message }}</span>
                            @enderror
                        </div>
                        @endif

                        <!-- Name of Requestor + Requestor Job Position (Side-by-Side) -->
                        <div class="dts-field-pair">
                            <!-- Name of Requestor field -->
                            <div class="dts-field-group" style="position: relative;">
                                @php
                                    $userOfficeCodeForReq = $this->unit_college ?: (auth()->user()?->details?->office?->office_code);
                                    $isSuperAdminForReq = auth()->user()?->permissions?->is_sadm ?? false;
                                    $selectedReqRec = (!empty($requestor_name) && !empty($unit_college))
                                        ? \DB::table('dts_requestor_history')->where('office', $unit_college)->where('requestor_name', $requestor_name)->first()
                                        : null;
                                    $canEditSelectedReq = $selectedReqRec && ($isSuperAdminForReq || $selectedReqRec->office === $userOfficeCodeForReq);
                                @endphp
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px; gap: 6px;">
                                    <label class="input-label" style="margin: 0;">Name of Requestor</label>
                                    @if($canEditSelectedReq)
                                        <button type="button" wire:click="startEditRequestor({{ $selectedReqRec->id }})" style="background: none; border: none; font-size: 11px; color: #0284c7; font-weight: 600; cursor: pointer; text-decoration: underline; padding: 0; display: inline-flex; align-items: center; gap: 3px; white-space: nowrap;">
                                            <i class="fa-solid fa-pen-to-square"></i> Edit
                                        </button>
                                    @endif
                                </div>
                                <div style="position: relative;" wire:click.outside="$set('showRequestorDropdown', false)">
                                    <input type="text" wire:model.live="requestor_name" wire:focus="$set('showRequestorDropdown', true)" class="text-input dts-full-input" placeholder="Type or select Requestor Name" autocomplete="off" style="padding-right: 32px;">
                                    <span style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); pointer-events: none; color: #94a3b8; font-size: 10px;">▼</span>
                                    @if($showRequestorDropdown)
                                        <div class="dts-custom-dropdown">
                                            @php
                                                $targetOffice = $unit_college;
                                                $existingRequestors = \DB::table('dts_requestor_history')
                                                    ->where('office', $targetOffice)
                                                    ->where('is_active', true)
                                                    ->when(!empty($requestor_name), function($q) use ($requestor_name) {
                                                        $q->where('requestor_name', 'like', '%' . $requestor_name . '%');
                                                    })
                                                    ->orderBy('requestor_name')
                                                    ->get();
                                            @endphp
                                            @forelse($existingRequestors as $req)
                                                @php
                                                    $canEditReqThis = $isSuperAdminForReq || ($req->office === $userOfficeCodeForReq);
                                                @endphp
                                                <div class="dts-dropdown-item" wire:click="selectRequestor('{{ addslashes($req->requestor_name) }}', '{{ addslashes($req->requestor_position) }}')">
                                                    <div>
                                                        <div style="font-weight: 600;">{{ $req->requestor_name }}</div>
                                                        @if(!empty($req->requestor_position))
                                                            <div style="font-size: 11px; color: #64748b;">{{ $req->requestor_position }}</div>
                                                        @endif
                                                    </div>
                                                    @if($canEditReqThis)
                                                        <button type="button" wire:click.stop="startEditRequestor({{ $req->id }})" title="Edit requestor details" style="background: #e0f2fe; color: #0284c7; border: 1px solid #bae6fd; padding: 3px 8px; border-radius: 6px; font-size: 11px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 4px; flex-shrink: 0;" onmouseover="this.style.backgroundColor='#0284c7'; this.style.color='#ffffff';" onmouseout="this.style.backgroundColor='#e0f2fe'; this.style.color='#0284c7';">
                                                            <i class="fa-solid fa-pen-to-square"></i> Edit
                                                        </button>
                                                    @endif
                                                </div>
                                            @empty
                                                <div class="dts-dropdown-empty" style="font-style: italic;">
                                                    No existing requestor found. Typing a new requestor...
                                                </div>
                                            @endforelse
                                        </div>
                                    @endif
                                </div>
                                @error('requestor_name')
                                    <span class="error-msg" style="color: #dc2626; font-size: 12px; margin-top: 4px; display: block;">{{ $message }}</span>
                                @enderror
                            </div>

                            <!-- Requestor Job Position field -->
                            <div class="dts-field-group">
                                <label class="input-label">Requestor Job Position <span style="font-size: 11px; color: #94a3b8; font-weight: normal;">(Optional)</span></label>
                                <input type="text" wire:model="requestor_position" class="text-input dts-full-input" placeholder="e.g. Dean, Faculty, Staff">
                                @error('requestor_position')
                                    <span class="error-msg" style="color: #dc2626; font-size: 12px; margin-top: 4px; display: block;">{{ $message }}</span>
                                @enderror
                            </div>
                        </div>

                        <!-- Subject field with label and textarea -->
                        <div class="dts-field-group">
                            <label class="input-label">Subject:</label>
                            <textarea wire:model="subject" class="textarea-input subject-area dts-full-input" placeholder="Enter subject..." rows="5" maxlength="500"></textarea>
                            @error('subject')
                                <span class="error-msg" style="color: #dc2626; font-size: 12px; margin-top: 4px; display: block;">{{ $message }}</span>
                            @enderror
                        </div>

                        <!-- Action Needed dropdown (Below Subject) -->
                        <div class="dts-field-group">
                            <label class="input-label">Action Needed</label>
                            <select wire:model="action_needed" class="select-input dts-full-input">
                                <option value="">Select action</option>
                                @foreach($this->actionOptions as $actionOpt)
                                    <option value="{{ $actionOpt }}">{{ $actionOpt }}</option>
                                @endforeach
                            </select>
                            @error('action_needed')
                                <span class="error-msg" style="color: #dc2626; font-size: 12px; margin-top: 4px; display: block;">{{ $message }}</span>
                            @enderror
                        </div>
                    </div>

                    <!-- RIGHT COLUMN: Type of Document, Live Flow Display & Copy Furnished Offices -->
                    <div class="dts-create-col-right">
                        <div class="dts-section-head">
                            <span class="dts-section-num">2</span>
                            <i class="fa-regular fa-file-lines dts-section-ico" aria-hidden="true"></i>
                            <div class="dts-section-meta">
                                <div class="dts-section-title">Document Details &amp; Routing</div>
                                <div class="dts-section-sub">Specify the document type, preview its routing flow, and add copy furnished offices.</div>
                            </div>
                        </div>

                        <!-- Type of Document field -->
                        <div class="dts-field-group" style="position: relative;">
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 4px; gap: 8px;">
                                <label class="input-label" style="margin: 0;">Type of Document</label>
                                @if(empty($transaction_flow))
                                    <a href="#" wire:click.prevent="openCustomFlowCreator" style="font-size: 11.5px; color: #2563eb; text-decoration: none; font-weight: 600;">Flow Can't be found?</a>
                                @endif
                            </div>
                            <div style="position: relative;" wire:click.outside="$set('showDocTypeDropdown', false)">
                                <input type="text" wire:model.live="type_of_document" wire:focus="$set('showDocTypeDropdown', true)" class="text-input dts-full-input" placeholder="Type of Document" autocomplete="off" style="padding-right: 32px;">
                                <span style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); pointer-events: none; color: #94a3b8; font-size: 10px;">▼</span>
                                @if($showDocTypeDropdown)
                                    <div class="dts-custom-dropdown">
                                        @php
                                            $searchTerm = strtolower($type_of_document);
                                            $filteredFlows = array_filter($flows, fn($f) => empty($searchTerm) || str_contains(strtolower($f['flow_name']), $searchTerm));
                                            $predefinedFlows = array_filter($filteredFlows, fn($f) => !str_starts_with($f['flow_code'], 'FLOW-CUSTOM-'));
                                            $customFlows = array_filter($filteredFlows, fn($f) => str_starts_with($f['flow_code'], 'FLOW-CUSTOM-'));
                                        @endphp

                                        @if(count($predefinedFlows) > 0)
                                            <div class="dts-dropdown-header">Predefined Flows</div>
                                            @foreach($predefinedFlows as $flow)
                                                <div class="dts-dropdown-item" wire:click="selectDocumentType('{{ addslashes($flow['flow_name']) }}', '{{ $flow['flow_code'] }}')">
                                                    <span>{{ $flow['flow_name'] }} <span style="color: #94a3b8; font-size: 10px;">({{ $flow['flow_code'] }})</span></span>
                                                </div>
                                            @endforeach
                                        @endif

                                        @if(count($customFlows) > 0)
                                            <div class="dts-dropdown-header" @if(count($predefinedFlows) > 0) style="border-top: 1px solid #e2e8f0;" @endif>Custom Flows</div>
                                            @foreach($customFlows as $flow)
                                                <div class="dts-dropdown-item" wire:click="selectDocumentType('{{ addslashes($flow['flow_name']) }}', '{{ $flow['flow_code'] }}')">
                                                    <span>{{ $flow['flow_name'] }} <span style="color: #94a3b8; font-size: 10px;">({{ $flow['flow_code'] }})</span></span>
                                                </div>
                                            @endforeach
                                        @endif

                                        @if(count($predefinedFlows) === 0 && count($customFlows) === 0)
                                            <div class="dts-dropdown-empty">No matching documents found</div>
                                        @endif
                                    </div>
                                @endif
                            </div>
                            @error('type_of_document')
                                <span class="error-msg" style="color: #dc2626; font-size: 12px; margin-top: 4px; display: block;">{{ $message }}</span>
                            @enderror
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
                                        <div class="dts-flow-empty-sub">Select a <strong>Type of Document</strong> above to preview and customize the routing sequence live here.</div>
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

                        <!-- Copy Furnished Selector Box (Below Flow Diagram) -->
                        <div
                            class="dts-cf-box"
                            x-data="{
                                selected: @entangle('cf_selected_offices'),
                                originOffice: @entangle('unit_college'),
                                allOffices: @js(array_merge([['office_code' => 'ALL', 'office_name' => 'All Office']], $offices)),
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
                                    const merged = Array.from(new Set([...(this.selected || []), ...codes]));
                                    this.selected = merged;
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
                                    // Keep any office that still belongs to another remaining active cluster
                                    const keepCodes = new Set();
                                    this.activeClusters.forEach(cc => {
                                        const other = this.clusters.find(c => c.cluster_code === cc);
                                        if (other) (other.offices || []).forEach(o => keepCodes.add(o.office_code));
                                    });
                                    this.selected = (this.selected || []).filter(code => !toRemove.has(code) || keepCodes.has(code));
                                },
                                selectOffice(code) {
                                    if (!code || (this.selected || []).includes(code)) return;
                                    this.selected = [...(this.selected || []), code];
                                    this.search = '';
                                    this.dropdownOpen = false;
                                },
                                removeOffice(code) {
                                    this.selected = (this.selected || []).filter(c => c !== code);
                                    this.activeClusters = this.activeClusters.filter(cc => this.selectedMembersOf(cc).length > 0);
                                }
                            }"
                        >
                            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 8px; gap: 8px;">
                                <label class="input-label" style="margin: 0;">Copy Furnished Offices</label>
                                <span x-show="(selected || []).length > 0" class="dts-cf-count-pill" x-text="(selected || []).length + ((selected || []).length === 1 ? ' office' : ' offices')" style="display: none;"></span>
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
                    .dts-field-pair {
                        display: grid;
                        grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
                        gap: 14px;
                        align-items: start;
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
                    @media (max-width: 640px) {
                        .dts-field-pair {
                            grid-template-columns: 1fr;
                        }
                    }
                </style>

            </div>

            <!-- Step 3: Email Access & Finalize -->
            <div class="actions-row" style="display: flex; gap: 14px; align-items: center; justify-content: flex-end; margin-top: 22px; flex-wrap: wrap; clear: both;">
                <div class="dts-section-head" style="margin: 0; padding: 8px 14px; border: 1px solid #dbe4f0; border-radius: 10px;">
                    <span class="dts-section-num">3</span>
                    <i class="fa-solid fa-paper-plane dts-section-ico" aria-hidden="true"></i>
                    <div class="dts-section-meta">
                        <div class="dts-section-title">Email Access &amp; Finalize</div>
                        <div class="dts-section-sub">Set tracking access, then create transaction.</div>
                    </div>
                </div>
                @if (session()->has('error'))
                    <span style="color: #dc2626; font-size: 13px; align-self: center; margin-right: 15px;">{{ session('error') }}</span>
                @endif
                @php
                    $emailAccessRequired = DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings')->where('key', 'dts_email_access_required_internal')->value('value') === 'true';
                @endphp
                <div
                    x-data="{
                        emails: @entangle('authorized_emails'),
                        pwd: @entangle('document_password_input'),
                        required: {{ $emailAccessRequired ? 'true' : 'false' }},
                        get emailCount() { return Array.isArray(this.emails) ? this.emails.length : 0; },
                        get hasPwd() { return (this.pwd || '').trim().length >= 4; },
                        get isConfigured() { return this.emailCount > 0 && this.hasPwd; },
                        get hasAny() { return this.emailCount > 0 || (this.pwd || '').trim().length > 0; },
                        get isRed() { return !this.isConfigured && (this.required || this.hasAny); },
                        get btnBg() { return this.isConfigured ? '#10b981' : (this.isRed ? '#ef4444' : '#3b82f6'); },
                        get btnIcon() { return this.isConfigured ? 'fa-circle-check' : (this.isRed ? 'fa-triangle-exclamation' : 'fa-envelope'); }
                    }"
                    style="display: inline-flex;"
                >
                    <button
                        type="button"
                        x-on:click="$dispatch('open-dts-email-access-modal')"
                        class="btn-primary"
                        :style="'background-color: ' + btnBg + '; border-radius: 4px; padding: 10px 20px; font-size: 13px; font-weight: 600; cursor: pointer; display: flex; align-items: center; gap: 6px; transition: background-color 0.15s;'"
                    >
                        <i class="fa-solid" :class="btnIcon"></i>
                        <span x-text="'Manage Email Access' + (emailCount > 0 ? ' (' + emailCount + ')' : '')">Manage Email Access</span>
                    </button>
                </div>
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
                                                    $filtered = collect($offices)->filter(function($off) {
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
                                                        <span style="font-weight: 500; color: #1e293b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 180px;">{{ $off['office_name'] }}</span>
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
                                $officeName = collect($offices)->firstWhere('office_code', $code)['office_name'] ?? $code;
                            @endphp
                            <div style="padding: 10px 14px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 6px; display: flex; justify-content: space-between; align-items: center; box-shadow: 0 1px 3px rgba(0,0,0,0.05);">
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    <span style="display: flex; align-items: center; justify-content: center; width: 22px; height: 22px; border-radius: 50%; background: #3b82f6; color: #ffffff; font-size: 11px; font-weight: bold;">
                                        {{ $i + 1 }}
                                    </span>
                                    <span style="font-size: 13px; font-weight: 600; color: #1e293b;">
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
                                                $filtered = collect($offices)->filter(function($off) {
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
                                                        <span style="font-weight: 500; color: #1e293b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 180px;">{{ $off['office_name'] }}</span>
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
                                <option value="ORIGIN">ORIGIN (Your Current Office)</option>
                                <option value="[H]">[H] (Your Cluster Head Office)</option>
                                @foreach($offices as $off)
                                    <option value="{{ $off['office_code'] }}">{{ $off['office_name'] }} ({{ $off['office_code'] }})</option>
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
                                        $name = $code === 'ORIGIN' ? 'ORIGIN (Your Current Office)' : ($code === '[H]' ? '[H] (Your Cluster Head Office)' : (collect($offices)->firstWhere('office_code', $code)['office_name'] ?? $code));
                                    @endphp
                                    <div style="display: flex; align-items: center; justify-content: space-between; padding: 10px 14px; background: #ffffff; border: 1.5px solid #e2e8f0; border-radius: 10px; transition: border-color 0.15s;">
                                        <div style="display: flex; align-items: center; gap: 10px;">
                                            <span style="width: 22px; height: 22px; border-radius: 50%; background: #3b82f6; color: #ffffff; font-size: 11px; font-weight: 700; display: flex; align-items: center; justify-content: center;">{{ $idx + 1 }}</span>
                                            <div>
                                                <span style="font-size: 13px; font-weight: 600; color: #1e293b; display: block;">{{ $name }}</span>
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
    <style>
        .dts-email-modal-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.45);
            backdrop-filter: blur(4px);
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
            z-index: 10050;
            font-family: 'Inter', sans-serif;
        }
        .dts-email-chips-box {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 4px;
            max-height: 130px;
            overflow-y: auto;
            padding: 8px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            box-sizing: border-box;
        }
        .dts-email-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            max-width: 100%;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #1e40af;
            padding: 4px 8px;
            border-radius: 6px;
            font-size: 11.5px;
            font-weight: 600;
            box-sizing: border-box;
        }
        .dts-email-chip-text {
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }
        @keyframes modalEnter {
            from { transform: scale(0.95); opacity: 0; }
            to { transform: scale(1); opacity: 1; }
        }
    </style>
    <!-- Email Access & Password Modal (100% Client-Side Instant Alpine.js) -->
    <div
        x-data="{
            open: false,
            emails: @entangle('authorized_emails'),
            pwd: @entangle('document_password_input'),
            draftEmail: '',
            emailError: '',
            isValidEmail(v) {
                return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(v);
            },
            addEmails() {
                this.emailError = '';
                const raw = (this.draftEmail || '').trim();
                if (!raw) return true;
                const parts = raw.split(/[\s,;]+/).map(s => s.trim().toLowerCase()).filter(Boolean);
                const invalid = parts.filter(p => !this.isValidEmail(p));
                if (invalid.length > 0) {
                    this.emailError = 'Invalid email address: ' + invalid.join(', ');
                    return false;
                }
                const current = Array.isArray(this.emails) ? this.emails : [];
                this.emails = Array.from(new Set([...current, ...parts]));
                this.draftEmail = '';
                return true;
            },
            removeEmail(idx) {
                if (!Array.isArray(this.emails)) return;
                const next = [...this.emails];
                next.splice(idx, 1);
                this.emails = next;
            },
            saveAndClose() {
                if (!this.addEmails()) return;
                this.open = false;
            },
            closeModal() {
                this.emailError = '';
                this.open = false;
            }
        }"
        x-on:open-dts-email-access-modal.window="open = true; emailError = '';"
        x-on:keydown.escape.window="if (open) { $event.stopPropagation(); closeModal(); }"
    >
        <div
            x-show="open"
            x-cloak
            x-on:click.self="closeModal()"
            class="dts-email-modal-backdrop"
            style="display: none;"
        >
            <div x-on:click.stop class="dts-email-modal-card" style="background: #ffffff; border-radius: 16px; width: 100%; max-width: 460px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04); display: flex; flex-direction: column; overflow: hidden; animation: modalEnter 0.2s cubic-bezier(0.16, 1, 0.3, 1);">

                <!-- Header -->
                <div style="padding: 20px 24px; border-bottom: 1px solid #f1f5f9; display: flex; align-items: center; justify-content: space-between;">
                    <div style="display: flex; align-items: center; gap: 10px;">
                        <div style="width: 36px; height: 36px; border-radius: 8px; background: #e0e7ff; color: #4f46e5; display: flex; align-items: center; justify-content: center; font-size: 16px;">
                            <i class="fa-solid fa-envelope"></i>
                        </div>
                        <div>
                            <h3 style="font-size: 15px; font-weight: 700; color: #0f172a; margin: 0;">Manage Email Access</h3>
                            <span style="font-size: 11px; color: #64748b; font-weight: 500;">Restrict document tracking permissions</span>
                        </div>
                    </div>
                    <button type="button" x-on:click="closeModal()" style="background: none; border: none; font-size: 20px; color: #94a3b8; cursor: pointer; display: flex; align-items: center; justify-content: center; width: 28px; height: 28px; border-radius: 50%;" onmouseover="this.style.background='#f1f5f9'" onmouseout="this.style.background='transparent'">&times;</button>
                </div>

                <!-- Body -->
                <div style="padding: 24px; display: flex; flex-direction: column; gap: 16px;">
                    <!-- Authorized Emails input (0ms Client-Side Multiple) -->
                    <div style="display: flex; flex-direction: column; gap: 6px;">
                        <div style="display: flex; justify-content: space-between; align-items: center;">
                            <label style="font-size: 12px; font-weight: 600; color: #334155;">Authorized Email Addresses</label>
                            <span
                                x-show="(emails || []).length > 0"
                                x-text="(emails || []).length + ' added'"
                                style="display: none; font-size: 11px; font-weight: 600; color: #2563eb; background: #eff6ff; padding: 2px 8px; border-radius: 999px;"
                            ></span>
                        </div>
                        <div style="display: flex; gap: 8px; align-items: center;">
                            <input
                                type="email"
                                x-model="draftEmail"
                                x-on:input="emailError = ''"
                                x-on:keydown.enter.prevent="addEmails()"
                                placeholder="e.g. user@gmail.com (press Enter or Add)"
                                style="flex: 1; padding: 10px 12px; border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: 13px; outline: none; transition: border-color 0.15s; font-family: 'Inter', sans-serif;"
                                onfocus="this.style.borderColor='#3b82f6'"
                                onblur="this.style.borderColor='#cbd5e1'"
                            >
                            <button
                                type="button"
                                x-on:click="addEmails()"
                                style="background: #2563eb; color: #ffffff; border: none; border-radius: 8px; padding: 10px 14px; font-size: 12.5px; font-weight: 600; cursor: pointer; white-space: nowrap; display: inline-flex; align-items: center; gap: 5px;"
                            >
                                <i class="fa-solid fa-plus"></i> Add
                            </button>
                        </div>
                        <span x-show="emailError" x-text="emailError" style="display: none; font-size: 11.5px; color: #ef4444; font-weight: 500;"></span>
                        @error('email_access_input') <span style="font-size: 11.5px; color: #ef4444; font-weight: 500;">{{ $message }}</span> @enderror

                        <div
                            x-show="(emails || []).length > 0"
                            class="dts-email-chips-box"
                            style="display: none;"
                        >
                            <template x-for="(authEmail, idx) in (emails || [])" :key="authEmail">
                                <span class="dts-email-chip">
                                    <i class="fa-solid fa-envelope" style="font-size: 10px; color: #3b82f6; flex-shrink: 0;"></i>
                                    <span class="dts-email-chip-text" x-text="authEmail" :title="authEmail"></span>
                                    <button type="button" x-on:click="removeEmail(idx)" style="border: none; background: transparent; color: #64748b; cursor: pointer; font-size: 14px; line-height: 1; padding: 0 2px; flex-shrink: 0;" title="Remove email">&times;</button>
                                </span>
                            </template>
                        </div>

                        <p style="margin: 0; font-size: 11px; color: #64748b; line-height: 1.4;">Add one or more email addresses permitted to verify and track this document on the public portal. You can also paste comma-separated emails.</p>
                    </div>

                    <!-- Password input -->
                    <div style="display: flex; flex-direction: column; gap: 6px;">
                        <label style="font-size: 12px; font-weight: 600; color: #334155;">Document Password</label>
                        <input
                            type="text"
                            x-model="pwd"
                            placeholder="Enter secure password (min. 4 chars)"
                            style="width: 100%; padding: 10px 12px; border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: 13px; outline: none; transition: border-color 0.15s; font-family: 'Inter', sans-serif;"
                            onfocus="this.style.borderColor='#3b82f6'"
                            onblur="this.style.borderColor='#cbd5e1'"
                        >
                        @error('document_password_input') <span style="font-size: 11.5px; color: #ef4444; font-weight: 500;">{{ $message }}</span> @enderror
                        <p style="margin: 0; font-size: 11px; color: #64748b; line-height: 1.4;">Required for non-CSPC email addresses to view document tracking updates.</p>
                    </div>
                </div>

                <!-- Footer -->
                <div style="padding: 16px 24px; border-top: 1px solid #f1f5f9; display: flex; justify-content: flex-end; gap: 12px; background: #fafafa;">
                    <button type="button" x-on:click="closeModal()" style="background: #ffffff; border: 1.5px solid #cbd5e1; color: #334155; padding: 8px 16px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer; transition: background 0.15s;" onmouseover="this.style.background='#f8fafc'" onmouseout="this.style.background='#ffffff'">Cancel</button>
                    <button type="button" x-on:click="saveAndClose()" style="background: #3b82f6; border: none; color: #ffffff; padding: 8px 20px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer; transition: background 0.15s;" onmouseover="this.style.backgroundColor='#2563eb'" onmouseout="this.style.backgroundColor='#3b82f6'">Save & Close</button>
                </div>
            </div>
        </div>
    </div>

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

    <!-- Modal: Edit Requestor -->
    @if($showEditRequestorModal)
        <div style="position: fixed; inset: 0; background: rgba(15, 23, 42, 0.45); backdrop-filter: blur(4px); display: flex; align-items: center; justify-content: center; z-index: 10000; font-family: 'Inter', sans-serif;">
            <div style="background: #ffffff; border-radius: 16px; width: 100%; max-width: 440px; box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1); display: flex; flex-direction: column; overflow: hidden;">
                <div style="padding: 16px 24px; border-bottom: 1px solid #f1f5f9; display: flex; align-items: center; justify-content: space-between; background: linear-gradient(135deg, #0284c7, #0369a1); color: white;">
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <i class="fa-solid fa-user-pen" style="font-size: 15px;"></i>
                        <h3 style="font-size: 15px; font-weight: 700; margin: 0;">Edit Requestor Details</h3>
                    </div>
                    <button type="button" wire:click="$set('showEditRequestorModal', false)" style="background: none; border: none; font-size: 20px; color: rgba(255,255,255,0.8); cursor: pointer;">&times;</button>
                </div>
                <div style="padding: 24px; display: flex; flex-direction: column; gap: 16px;">
                    <div style="background: #f0f9ff; border: 1px solid #bae6fd; padding: 10px 12px; border-radius: 8px; font-size: 12px; color: #0369a1; display: flex; align-items: center; gap: 8px;">
                        <i class="fa-solid fa-shield-halved"></i>
                        <span>Only your office (<strong>{{ $this->unit_college ?: (auth()->user()?->details?->office?->office_code) }}</strong>) can edit its requestors.</span>
                    </div>
                    <div>
                        <label style="font-size: 12px; font-weight: 600; color: #334155;">Requestor Name <span style="color: #ef4444;">*</span></label>
                        <input type="text" wire:model="editRequestorName" placeholder="e.g. Dr. Juan Dela Cruz" style="width: 100%; padding: 10px 12px; border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: 13px; margin-top: 4px;">
                        @error('editRequestorName') <span style="font-size: 11.5px; color: #ef4444; margin-top: 2px; display: block;">{{ $message }}</span> @enderror
                    </div>
                    <div>
                        <label style="font-size: 12px; font-weight: 600; color: #334155;">Job Position / Designation</label>
                        <input type="text" wire:model="editRequestorPosition" placeholder="e.g. Department Head" style="width: 100%; padding: 10px 12px; border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: 13px; margin-top: 4px;">
                        @error('editRequestorPosition') <span style="font-size: 11.5px; color: #ef4444; margin-top: 2px; display: block;">{{ $message }}</span> @enderror
                    </div>
                </div>
                <div style="padding: 16px 24px; border-top: 1px solid #f1f5f9; display: flex; justify-content: flex-end; gap: 12px; background: #fafafa;">
                    <button type="button" wire:click="$set('showEditRequestorModal', false)" style="background: #ffffff; border: 1.5px solid #cbd5e1; color: #334155; padding: 8px 16px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer;">Cancel</button>
                    <button type="button" wire:click="updateRequestor" style="background: linear-gradient(135deg, #0284c7, #0369a1); border: none; color: #ffffff; padding: 8px 20px; border-radius: 8px; font-size: 13px; font-weight: 600; cursor: pointer;">Update Requestor</button>
                </div>
            </div>
        </div>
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
                            <span class="dts-success-summary-label">Requestor:</span>
                            <span class="dts-success-summary-value">{{ $createdTransactionSummary['requestor'] }} @if(!empty($createdTransactionSummary['requestor_position'])) ({{ $createdTransactionSummary['requestor_position'] }}) @endif</span>
                        </div>
                        <div class="dts-success-summary-row">
                            <span class="dts-success-summary-label">Origin Office:</span>
                            <span class="dts-success-summary-value">{{ $createdTransactionSummary['office'] }}</span>
                        </div>
                        <div class="dts-success-summary-row">
                            <span class="dts-success-summary-label">Subject:</span>
                            <span class="dts-success-summary-value">{{ $createdTransactionSummary['subject'] }}</span>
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
</div>