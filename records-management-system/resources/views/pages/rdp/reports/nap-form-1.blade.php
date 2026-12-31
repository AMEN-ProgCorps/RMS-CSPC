<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;

new #[Layout('layouts.rdp')] #[Title('Records Disposition Program - NAP Form 1')] class extends Component {
    use \App\Traits\WithEditAccessRequest;

    public string $search = '';
    public string $retentionFilter = ''; // 'all', 'permanent', 'temporary'
    public string $officeFilter = ''; // '' for all, or office_code
    
    // Checkbox selections & feedback messages
    public array $selectedIds = [];
    public bool $selectAll = false;
    public string $errorMessage = '';
    public string $successMessage = '';

    // Cluster Creation Modal Properties
    public bool $showClusterModal = false;
    public string $clusterName = '';
    public string $clusterNotes = '';

    // Print Modal Properties
    public bool $showPrintModal = false;
    public bool $includeDescriptionOnPrint = false;
    public bool $shortenDuplicationOnPrint = true;

    // View Modal Properties
    public bool $showViewModal = false;
    public ?object $viewSeriesData = null;

    // Edit / View Subject Modal Properties
    public bool $showEditSubjectModal = false;
    public bool $isEditingSubject = false;
    public ?int $editingSubjectId = null;
    public ?int $editingPeriodId = null;
    public bool $editingIsBatchSubPeriod = false;
    public string $editSubjectDescription = '';
    public string $editSubjectDateCovered = '';
    public string $editSubjectVolume = '';
    public string $editSubjectLocation = '';
    public ?int $editSubjectMedium = null;
    public ?string $editSubjectRestriction = null;
    public ?string $editSubjectFrequency = null;
    public string $editSubjectTimeValue = 'T';
    public array $editSubjectUtilities = [];
    public array $editSubjectDuplicates = [];
    public bool $hasAttachedFile = false;
    public ?string $attachedFileName = null;
    public ?string $attachedFilePath = null;
    public ?string $attachedFileId = null;
    public ?string $attachedFileSize = null;
    public ?string $attachedFileType = null;
    public ?string $attachedFileUrl = null;
    public bool $canEditDescription = true;
    public bool $canCancelRecord = true;

    // Printable Custom Header & Signature Fields
    public string $agencyName = 'Camarines Sur Polytechnic Colleges';
    public string $agencyAddress = 'San Miguel, Nabua, Camarines Sur';
    public string $departmentDivision = 'Administrative Services Division';
    public string $sectionUnit = 'Records Management Unit';
    public string $emailAddress = 'records@cspc.edu.ph';
    public string $personInCharge = 'Gennica Aprille S. Penetrante';
    public string $telephoneNumber = '(054) 288-1534 loc. 113';
    public string $datePrepared = '';

    // Signature Block Fields
    public string $preparedBy = 'Gennica Aprille S. Penetrante';
    public string $preparedPosition = 'Administrative Officer V / Records Officer';
    public string $assistedBy = '';
    public string $assistedPosition = 'NAP Records Management Analyst';
    public string $approvedBy = '';
    public string $approvedPosition = 'Chief of Division / Department Head';

    /**
     * Initializes component state, authorization gates, and default configurations.
     * @return void
     */
    public function mount(): void
    {
        $user = Auth::user();
        $perms = $user?->permissions;

        // Access clearance check
        $canAccessReports = (bool)($perms->is_sadm ?? false) 
            || (bool)($perms->can_rdp_access_reports ?? true);

        if (!$perms || !$canAccessReports) {
            $this->redirectRoute('rdp');
            return;
        }

        $details = $user?->details;
        $this->datePrepared = Carbon::now()->format('F d, Y');

        $userOfficeCode = $details?->office?->office_code ?? $details?->office_code ?? null;
        $userOfficeName = $details?->office?->office_name ?? null;

        if ($userOfficeCode) {
            $this->officeFilter = $userOfficeCode;
        }
        if ($userOfficeName) {
            $this->orgUnit = $userOfficeName;
            $this->departmentDivision = $userOfficeName;
            $this->sectionUnit = $userOfficeName;
        }
        
        if ($details) {
            $fullName = trim(($details->first_name ?? '') . ' ' . ($details->last_name ?? ''));
            if ($fullName) {
                $this->preparedBy = $fullName;
                $this->personInCharge = $fullName;
            }
            if (!empty($details->designation)) {
                $this->preparedPosition = $details->designation;
            }
        }

        $sysTable = \Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
        $this->includeDescriptionOnPrint = (\Illuminate\Support\Facades\DB::table($sysTable)->where('key', 'rdp_include_description_on_print')->value('value') === 'true');
        $shortenDupVal = \Illuminate\Support\Facades\DB::table($sysTable)->where('key', 'rdp_shorten_duplication_on_print')->value('value');
        $this->shortenDuplicationOnPrint = ($shortenDupVal === null) ? true : ($shortenDupVal === 'true');
    }

    /**
     * Lifecycle hook executed after updating the select all property.
     *
     * @param mixed $value
     *
     * @return void
     */
    public function updatedSelectAll($value): void
    {
        if ($value) {
            $user = Auth::user();
            $perms = $user?->permissions;
            $canViewAll = (bool)($perms->is_sadm ?? false) || (bool)($perms->is_admin ?? false) || (bool)($perms->can_access_rdp_admin ?? false) || (bool)($perms->rdp_view_all_files ?? false);
            $userOffice = $user?->details?->office?->office_code ?? $user?->details?->office_code ?? null;
            $effectiveOffice = ($canViewAll && !empty($this->officeFilter)) ? $this->officeFilter : $userOffice;

            // Ensure expired records are synced so they are excluded from selection
            \App\Services\RdpRetentionService::syncTransferredRecords();

            $query = DB::table('rdp_record')
                ->where('rdp_record.is_draft', false)
                ->where('rdp_record.is_active', true)
                ->where('rdp_record.transferred_to_nap3', false);

            // NAP Form 1 lists inventory owned by this office only.
            // Being listed under another office's Duplicate chips must not pull that row in.
            if ($effectiveOffice) {
                $query->whereRaw('UPPER(TRIM(rdp_record.office_own)) = ?', [mb_strtoupper(trim((string) $effectiveOffice))]);
            }

            if (!empty($this->search)) {
                $this->applySearchFilter($query, [
                    'rdp_record.description',
                    'rdp_record.volume',
                    'rdp_record.records_location',
                ]);
            }

            // Exclude records already packaged in active NAP 1 clusters
            $lockedRecordIds = DB::table('rdp_grouped_record')
                ->join('rdp_pending_record', 'rdp_grouped_record.group_head', '=', 'rdp_pending_record.cluster_id')
                ->where('rdp_grouped_record.is_active', true)
                ->where('rdp_pending_record.is_active', true)
                ->where('rdp_pending_record.is_for_nap_one', true)
                ->whereIn('rdp_pending_record.status_id', [1, 2, 4, 5])
                ->pluck('rdp_grouped_record.record_id')
                ->all();

            if (!empty($lockedRecordIds)) {
                $query->whereNotIn('rdp_record.id', $lockedRecordIds);
            }

            $allIds = $query->pluck('rdp_record.id')->toArray();
            $this->selectedIds = array_map('strval', $allIds);
        } else {
            $this->selectedIds = [];
        }
    }

    /**
     * Toggles the series selection setting or state.
     *
     * @param int $seriesId
     * @param array $childRecordIds
     *
     * @return void
     */
    public function toggleSeriesSelection(int $seriesId, array $childRecordIds): void
    {
        $stringIds = array_values(array_filter(array_map('strval', $childRecordIds)));
        if (empty($stringIds)) return;

        $allSelected = count(array_intersect($stringIds, $this->selectedIds)) === count($stringIds);

        if ($allSelected) {
            // Deselect all
            $this->selectedIds = array_values(array_diff($this->selectedIds, $stringIds));
        } else {
            // Select all
            $this->selectedIds = array_values(array_unique(array_merge($this->selectedIds, $stringIds)));
        }
    }

    /**
     * Word-level AND search: every typed word must match at least one of the
     * given columns, in any order — so "Pasay Travel" finds
     * "Travel Order to Pasay", and swapping a word ("Pasay certificate")
     * narrows the list to the records containing that word.
     */
    private function applySearchFilter($query, array $columns): void
    {
        \App\Helpers\SmartSearchHelper::applySearch($query, $this->search, $columns);
    }

    /**
     * Displays the cluster modal.
     * @return void
     */
    public function openClusterModal(): void
    {
        $perms = Auth::user()?->permissions;
        if (!($perms->is_sadm ?? false) && !(bool)($perms->can_rdp_generate_reports ?? true)) {
            $this->errorMessage = 'You do not have clearance to create or generate NAP Form 1.';
            return;
        }

        if (empty($this->selectedIds)) {
            $this->errorMessage = 'Please select at least one record to create a form.';
            return;
        }

        $user = Auth::user();
        $perms = $user?->permissions;
        $isSadm = (bool)($perms->is_sadm ?? false);
        $userOffice = $user?->details?->office?->office_code ?? $user?->details?->office_code ?? null;
        if (empty($userOffice) && !empty($user?->details?->office_id)) {
            $officeTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office';
            $userOffice = DB::table($officeTbl)->where('id', $user->details->office_id)->value('office_code');
        }
        if (empty($userOffice) && $isSadm && !empty($this->officeFilter)) {
            $userOffice = $this->officeFilter;
        }
        if (empty($userOffice) && !empty($this->selectedIds)) {
            $firstRec = DB::table('rdp_record')->whereIn('id', array_map('intval', $this->selectedIds))->first();
            $userOffice = $firstRec?->office_own ?? null;
        }

        $officeDisplay = $userOffice ?: 'OFFICE';
        $this->clusterName = 'Inventory Form — ' . $officeDisplay . ' (' . Carbon::now()->format('Y-m-d') . ')';
        $this->clusterNotes = '';
        $this->showClusterModal = true;
    }

    /**
     * Closes the cluster modal.
     * @return void
     */
    public function closeClusterModal(): void
    {
        $this->showClusterModal = false;
    }

    /**
     * Submits and processes cluster creation.
     * @return void
     */
    public function submitClusterCreation(): void
    {
        $perms = Auth::user()?->permissions;
        if (!($perms->is_sadm ?? false) && !(bool)($perms->can_rdp_generate_reports ?? true)) {
            $this->errorMessage = 'You do not have clearance to create or generate NAP Form 1.';
            return;
        }

        if (empty($this->selectedIds)) {
            $this->errorMessage = 'Please select at least one record to create a form.';
            return;
        }

        try {
            DB::beginTransaction();

            $user = Auth::user();
            $perms = $user?->permissions;
            $isSadm = (bool)($perms->is_sadm ?? false);
            $userOffice = $user?->details?->office?->office_code ?? $user?->details?->office_code ?? null;
            if (empty($userOffice) && !empty($user?->details?->office_id)) {
                $officeTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office';
                $userOffice = DB::table($officeTbl)->where('id', $user->details->office_id)->value('office_code');
            }
            if (empty($userOffice) && $isSadm && !empty($this->officeFilter)) {
                $userOffice = $this->officeFilter;
            }
            if (empty($userOffice) && !empty($this->selectedIds)) {
                $firstRec = DB::table('rdp_record')->whereIn('id', array_map('intval', $this->selectedIds))->first();
                $userOffice = $firstRec?->office_own ?? null;
            }

            $mainPendingTbl = \Illuminate\Support\Facades\Schema::hasTable('rdp_main_pending_id') ? 'rdp_main_pending_id' : 'main_pending_id';
            $mainPendingId = DB::table($mainPendingTbl)->insertGetId([
                'status'     => 'UNUSED',
                'is_active'  => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('rdp_pending_record')->insert([
                'cluster_id'       => $mainPendingId,
                'cluster_name'     => trim($this->clusterName) ?: ('Inventory Form — ' . ($userOffice ?: 'OFFICE') . ' (' . now()->format('Y-m-d') . ')'),
                'status_id'        => 1, // Pending Verification
                'office'           => $userOffice,
                'created_by'       => $user?->id,
                'is_for_nap_one'   => true,
                'is_for_nap_three' => false,
                'is_active'        => true,
                'created_at'       => now(),
                'updated_at'       => now(),
            ]);

            $selectedInts = array_map('intval', $this->selectedIds);
            $validRecordIds = DB::table('rdp_record')
                ->whereIn('id', $selectedInts)
                ->pluck('id')
                ->all();

            if (empty($validRecordIds)) {
                $this->errorMessage = 'Please select at least one valid record to create a form.';
                DB::rollBack();
                return;
            }

            // Safe lock: ensure none of the selected records are already part of an active NAP 1 cluster
            $alreadyPackaged = DB::table('rdp_grouped_record')
                ->join('rdp_pending_record', 'rdp_grouped_record.group_head', '=', 'rdp_pending_record.cluster_id')
                ->whereIn('rdp_grouped_record.record_id', $validRecordIds)
                ->where('rdp_grouped_record.is_active', true)
                ->where('rdp_pending_record.is_active', true)
                ->where('rdp_pending_record.is_for_nap_one', true)
                ->whereIn('rdp_pending_record.status_id', [1, 2, 4, 5])
                ->select(['rdp_grouped_record.record_id', 'rdp_pending_record.cluster_name'])
                ->get();

            if ($alreadyPackaged->isNotEmpty()) {
                $firstLocked = $alreadyPackaged->first();
                $this->errorMessage = "Record #{$firstLocked->record_id} is already packaged in active form '{$firstLocked->cluster_name}'. Please refresh the page.";
                DB::rollBack();
                return;
            }

            foreach ($validRecordIds as $recId) {
                DB::table('rdp_grouped_record')->insert([
                    'group_head' => $mainPendingId,
                    'record_id'  => (int)$recId,
                    'is_active'  => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::commit();

            $this->successMessage = 'Inventory form created successfully! It is now available under Pending / List for submission.';
            $this->selectedIds = [];
            $this->selectAll = false;
            $this->closeClusterModal();
        } catch (\Exception $e) {
            DB::rollBack();
            $this->errorMessage = 'Failed to create form: ' . $e->getMessage();
        }
    }

    /**
     * Displays the print modal.
     *
     * @param array $specificIds
     *
     * @return void
     */
    public function openPrintModal(array $specificIds = []): void
    {
        $perms = Auth::user()?->permissions;
        if (!($perms->is_sadm ?? false) && !(bool)($perms->can_rdp_generate_reports ?? true)) {
            $this->errorMessage = 'You do not have clearance to generate or print NAP Form 1.';
            return;
        }
        if (!empty($specificIds)) {
            $this->selectedIds = array_values(array_unique(array_map('strval', $specificIds)));
        }
        $sysTable = \Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
        $this->includeDescriptionOnPrint = (\Illuminate\Support\Facades\DB::table($sysTable)->where('key', 'rdp_include_description_on_print')->value('value') === 'true');
        $shortenDupVal = \Illuminate\Support\Facades\DB::table($sysTable)->where('key', 'rdp_shorten_duplication_on_print')->value('value');
        $this->shortenDuplicationOnPrint = ($shortenDupVal === null) ? true : ($shortenDupVal === 'true');
        $this->showPrintModal = true;
    }

    /**
     * Closes the print modal.
     * @return void
     */
    public function closePrintModal(): void
    {
        $this->showPrintModal = false;
    }

    /**
     * Displays the view modal.
     *
     * @param int $id
     *
     * @return void
     */
    public function openViewModal(int $id): void
    {
        $query = DB::table('rdp_record_series')
            ->leftJoin('rdp_retention_period', 'rdp_record_series.retention_period', '=', 'rdp_retention_period.id')
            ->leftJoin('rdp_record_series as parent', 'rdp_record_series.parent_id', '=', 'parent.id')
            ->leftJoin('rdp_record', 'rdp_record_series.id', '=', 'rdp_record.record_series_id')
            ->leftJoin('rdp_recorded_value', 'rdp_record.records_medium', '=', 'rdp_recorded_value.id')
            ->select([
                'rdp_record_series.*',
                'rdp_retention_period.active_period',
                'rdp_retention_period.storage_period',
                'rdp_retention_period.total_period',
                'parent.series_title as parent_title',
                'rdp_record.description as rec_description',
                'rdp_record.volume as rec_volume',
                'rdp_record.records_location as rec_location',
                'rdp_record.frequence_use as rec_freq',
                'rdp_recorded_value.medium_name as rec_medium',
            ])
            ->where('rdp_record_series.id', $id)
            ->first();

        if ($query) {
            $this->viewSeriesData = $query;
            $this->showViewModal = true;
        }
    }

    /**
     * Closes the view modal.
     * @return void
     */
    public function closeViewModal(): void
    {
        $this->showViewModal = false;
        $this->viewSeriesData = null;
    }

    /**
     * Displays the edit subject modal.
     *
     * @param int $id
     * @param ?int $periodId
     *
     * @return void
     */
    public function openEditSubjectModal(int $id, ?int $periodId = null): void
    {
        $rec = DB::table('rdp_record')->where('id', $id)->first();
        if ($rec) {
            $user = Auth::user();
            $perms = $user?->permissions;
            $isSadm = (bool)($perms->is_sadm ?? false);
            $userOffice = $user?->details?->office?->office_code ?? $user?->details?->office_code ?? null;
            if (empty($userOffice) && !empty($user?->details?->office_id)) {
                $officeTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office';
                $userOffice = DB::table($officeTbl)->where('id', $user->details->office_id)->value('office_code');
            }
            $hasRoleEdit = $isSadm || (bool)($perms->can_rdp_modify_series ?? true);
            $this->syncEditAccessRequestState('rdp', 'rdp_record', (string) $rec->id, $hasRoleEdit);
            $this->canEditDescription = $hasRoleEdit || $this->hasApprovedEditGrant;
            $this->canCancelRecord = $hasRoleEdit;

            $this->editingSubjectId = $rec->id;
            $this->editingPeriodId = $periodId;
            $this->editingIsBatchSubPeriod = !empty($periodId);

            $this->editSubjectLocation = $rec->records_location ?? '';
            $this->editSubjectMedium = $rec->records_medium ? (int)$rec->records_medium : null;
            $this->editSubjectRestriction = $rec->restriction ?? null;
            $this->editSubjectFrequency = $rec->frequence_use ?? null;
            $this->editSubjectTimeValue = $rec->time_value ?: 'T';

            if ($periodId) {
                $period = DB::table('rdp_period_covered')->where('id', $periodId)->first();
                $allPeriods = DB::table('rdp_period_covered')->where('period_owner', $id)->orderBy('id', 'asc')->get();
                $subIdx = 1;
                foreach ($allPeriods as $idx => $p) {
                    if ($p->id == $periodId) {
                        $subIdx = $idx + 1;
                        break;
                    }
                }
                $this->editSubjectDescription = ($rec->description ?? '') . ' ' . $subIdx;
                $this->editSubjectVolume = $period->volume ?? '';
                if ($period) {
                    if (!empty($period->date_covered_end) && $period->date_covered_end !== $period->date_covered) {
                        $this->editSubjectDateCovered = $period->date_covered . ' to ' . $period->date_covered_end;
                    } else {
                        $this->editSubjectDateCovered = $period->date_covered ?? '';
                    }
                } else {
                    $this->editSubjectDateCovered = '';
                }
            } else {
                $this->editSubjectDescription = $rec->description ?? '';
                $this->editSubjectVolume = $rec->volume ?? '';
                $period = DB::table('rdp_period_covered')->where('period_owner', $id)->orderBy('id', 'desc')->first();
                $this->editSubjectDateCovered = $period->date_covered ?? '';
            }

            // Utilities
            $this->editSubjectUtilities = DB::table('rdp_utility_manager')
                ->where('record_holder', $id)
                ->where('is_active', true)
                ->pluck('utility_medium')
                ->map(fn($v) => (int)$v)
                ->all();

            // Duplication
            $dupId = $rec->duplication_id ?: $rec->id;
            $this->editSubjectDuplicates = DB::table('rdp_duplication_section')
                ->where('dup_id_manager', $dupId)
                ->pluck('office_code')
                ->filter()
                ->unique()
                ->values()
                ->all();

            // Attached File
            $this->hasAttachedFile = false;
            $this->attachedFileName = null;
            $this->attachedFilePath = null;
            $this->attachedFileId = null;
            $this->attachedFileSize = null;
            $this->attachedFileType = null;
            $this->attachedFileUrl = null;

            $docTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_document_data') ? 'sys_document_data' : 'document_data';
            $doc = null;

            if (!empty($rec->upload_doc_id_handler)) {
                $doc = DB::table($docTbl)->where('document_id', $rec->upload_doc_id_handler)->first();
            }

            if (!$doc && !empty($rec->upload_doc_id_handler) && \Illuminate\Support\Facades\Schema::hasTable('rdp_document_record')) {
                $rdpDoc = DB::table('rdp_document_record')->where('parent_id', $rec->upload_doc_id_handler)->first();
                if ($rdpDoc) {
                    $doc = (object)[
                        'document_id'   => $rec->upload_doc_id_handler,
                        'document_name' => $rdpDoc->doc_name ?: 'Attached Document',
                        'document_path' => $rdpDoc->doc_path,
                        'file_size'     => null,
                        'file_type'     => null,
                    ];
                }
            }

            if (!$doc && \Illuminate\Support\Facades\Schema::hasTable('rdp_received_documents')) {
                $rcv = DB::table('rdp_received_documents')
                    ->where('appraised_record_id', $rec->id)
                    ->where(function($q) {
                        $q->whereNotNull('file_path')->orWhereNotNull('document_id_handler');
                    })
                    ->first();
                if ($rcv) {
                    if (!empty($rcv->document_id_handler)) {
                        $doc = DB::table($docTbl)->where('document_id', $rcv->document_id_handler)->first();
                    }
                    if (!$doc) {
                        $doc = (object)[
                            'document_id'   => $rcv->document_id_handler ?: ('RCV-' . $rcv->id),
                            'document_name' => $rcv->file_name ?: $rcv->document_title ?: 'Attached Document',
                            'document_path' => $rcv->file_path,
                            'file_size'     => null,
                            'file_type'     => null,
                        ];
                    }
                }
            }

            if ($doc) {
                $this->hasAttachedFile = true;
                $this->attachedFileName = $doc->document_name ?? 'Attached Document';
                $this->attachedFilePath = $doc->document_path ?? null;
                $this->attachedFileId = $doc->document_id ?? null;
                $this->attachedFileSize = !empty($doc->file_size) && is_numeric($doc->file_size)
                    ? round((int)$doc->file_size / 1024, 1) . ' KB'
                    : null;
                $this->attachedFileType = $doc->file_type ?? null;
                $this->attachedFileUrl = route('rdp.view-document', [
                    'path' => $this->attachedFilePath,
                    'id'   => $this->attachedFileId,
                ]);
            }

            $this->isEditingSubject = false;
            $this->showEditSubjectModal = true;
        }
    }

    /**
     * Creates a new edit duplicate office record.
     *
     * @param string $code
     *
     * @return void
     */
    public function addEditDuplicateOffice(string $code): void
    {
        $code = trim($code);
        if (!empty($code) && !in_array($code, $this->editSubjectDuplicates, true)) {
            $this->editSubjectDuplicates[] = $code;
        }
    }

    /**
     * Deletes or deactivates the specified edit duplicate office.
     *
     * @param int $index
     *
     * @return void
     */
    public function removeEditDuplicateOffice(int $index): void
    {
        if (isset($this->editSubjectDuplicates[$index])) {
            unset($this->editSubjectDuplicates[$index]);
            $this->editSubjectDuplicates = array_values($this->editSubjectDuplicates);
        }
    }

    /**
     * Enables edit subject.
     * @return void
     */
    public function enableEditSubject(): void
    {
        if ($this->canEditDescription) {
            $this->isEditingSubject = true;
        }
    }

    /**
     * Resets edit subject and clears active selections.
     * @return void
     */
    public function cancelEditSubject(): void
    {
        if ($this->editingSubjectId) {
            $this->openEditSubjectModal($this->editingSubjectId, $this->editingPeriodId);
        }
        $this->isEditingSubject = false;
    }

    /**
     * Closes the edit subject modal.
     * @return void
     */
    public function closeEditSubjectModal(): void
    {
        $this->showEditSubjectModal = false;
        $this->isEditingSubject = false;
        $this->editingSubjectId = null;
        $this->editingPeriodId = null;
        $this->editingIsBatchSubPeriod = false;
        $this->editSubjectDuplicates = [];
        $this->hasAttachedFile = false;
        $this->attachedFileName = null;
        $this->attachedFilePath = null;
        $this->attachedFileId = null;
        $this->attachedFileSize = null;
        $this->attachedFileType = null;
        $this->attachedFileUrl = null;
    }

    /**
     * Persists edit subject changes to the database.
     * @return void
     */
    public function saveEditSubject(): void
    {
        if (!$this->editingSubjectId) return;

        if (!$this->canEditDescription) {
            $this->errorMessage = 'You do not have clearance to edit this record.';
            return;
        }

        $cleanDesc = trim($this->editSubjectDescription);
        if (empty($cleanDesc)) {
            $this->errorMessage = 'Subject description cannot be empty.';
            return;
        }

        try {
            DB::beginTransaction();

            if ($this->editingPeriodId) {
                // Parse date range if entered as range (e.g. "2022-01-01 to 2022-12-31" or "2022-01-01 - 2022-12-31")
                $rawDate = trim($this->editSubjectDateCovered);
                $startDate = $rawDate;
                $endDate = null;

                if (preg_match('/^(.*?)\s+(?:-|to)\s+(.*)$/i', $rawDate, $m)) {
                    $startDate = trim($m[1]);
                    $endDate = trim($m[2]);
                }

                DB::table('rdp_period_covered')->where('id', $this->editingPeriodId)->update([
                    'date_covered'     => $startDate ?: null,
                    'date_covered_end' => $endDate ?: null,
                    'volume'           => mb_strtoupper(trim($this->editSubjectVolume)),
                    'modified_at'      => Carbon::now(),
                ]);

                // Recompile parent volume from all sub-periods
                $allSubVols = DB::table('rdp_period_covered')
                    ->where('period_owner', $this->editingSubjectId)
                    ->whereNotNull('volume')
                    ->pluck('volume')
                    ->all();
                $compiledVol = $this->compileVolume($allSubVols);

                $updatePayload = [
                    'volume'           => mb_strtoupper($compiledVol ?: trim($this->editSubjectVolume)),
                    'records_location' => mb_strtoupper(trim($this->editSubjectLocation)),
                    'records_medium'   => $this->editSubjectMedium ?: null,
                    'restriction'      => $this->editSubjectRestriction ?: null,
                    'frequence_use'    => $this->editSubjectFrequency ?: null,
                    'time_value'       => $this->editSubjectTimeValue ?: 'T',
                    'updated_at'       => Carbon::now(),
                ];

                DB::table('rdp_record')
                    ->where('id', $this->editingSubjectId)
                    ->update($updatePayload);
            } else {
                $updatePayload = [
                    'volume'           => mb_strtoupper(trim($this->editSubjectVolume)),
                    'records_location' => mb_strtoupper(trim($this->editSubjectLocation)),
                    'records_medium'   => $this->editSubjectMedium ?: null,
                    'restriction'      => $this->editSubjectRestriction ?: null,
                    'frequence_use'    => $this->editSubjectFrequency ?: null,
                    'time_value'       => $this->editSubjectTimeValue ?: 'T',
                    'updated_at'       => Carbon::now(),
                ];

                if ($this->canEditDescription) {
                    $updatePayload['description'] = mb_strtoupper($cleanDesc);
                }

                DB::table('rdp_record')
                    ->where('id', $this->editingSubjectId)
                    ->update($updatePayload);

                // Update or insert period covered
                $existingPeriod = DB::table('rdp_period_covered')->where('period_owner', $this->editingSubjectId)->orderBy('id', 'desc')->first();
                if ($existingPeriod) {
                    DB::table('rdp_period_covered')
                        ->where('id', $existingPeriod->id)
                        ->update([
                            'date_covered' => trim($this->editSubjectDateCovered),
                            'modified_at'  => Carbon::now(),
                        ]);
                } elseif (!empty(trim($this->editSubjectDateCovered))) {
                    DB::table('rdp_period_covered')->insert([
                        'period_owner' => $this->editingSubjectId,
                        'date_covered' => trim($this->editSubjectDateCovered),
                        'created_at'   => Carbon::now(),
                        'modified_at'  => Carbon::now(),
                    ]);
                }
            }

            // Update utility manager
            DB::table('rdp_utility_manager')->where('record_holder', $this->editingSubjectId)->delete();
            foreach ($this->editSubjectUtilities as $uId) {
                if (empty($uId)) continue;
                DB::table('rdp_utility_manager')->insert([
                    'record_holder'  => $this->editingSubjectId,
                    'utility_medium' => (int)$uId,
                    'is_active'      => true,
                    'created_at'     => Carbon::now(),
                    'updated_at'     => Carbon::now(),
                ]);
            }

            // Update duplication section
            $curRec = DB::table('rdp_record')->where('id', $this->editingSubjectId)->first();
            $dupId = $curRec?->duplication_id ?: $this->editingSubjectId;
            if (empty($curRec?->duplication_id)) {
                DB::table('rdp_record')->where('id', $this->editingSubjectId)->update(['duplication_id' => $dupId]);
            }
            DB::table('rdp_duplication_section')->where('dup_id_manager', $dupId)->delete();
            foreach ($this->editSubjectDuplicates as $dOff) {
                if (empty($dOff)) continue;
                DB::table('rdp_duplication_section')->insert([
                    'dup_id_manager' => $dupId,
                    'office_code'    => $dOff,
                    'created_at'     => Carbon::now(),
                    'updated_at'     => Carbon::now(),
                ]);
            }

            DB::commit();

            if ($this->hasApprovedEditGrant && $this->editingSubjectId) {
                $this->consumeEditAccessGrantFor('rdp', 'rdp_record', (string) $this->editingSubjectId);
            }

            $this->successMessage = $this->editingPeriodId ? "Batch item record updated successfully." : "Record subject updated successfully.";
            $this->closeEditSubjectModal();
        } catch (\Exception $e) {
            DB::rollBack();
            $this->errorMessage = 'Failed to update record: ' . $e->getMessage();
        }
    }

    public function submitRecordEditRequest(): void
    {
        if (!$this->editingSubjectId) {
            return;
        }
        $label = trim($this->editSubjectDescription) !== ''
            ? 'NAP Form 1: ' . $this->editSubjectDescription
            : 'NAP Form 1 Record #' . $this->editingSubjectId;
        $this->submitEditAccessRequestFor('rdp', 'rdp_record', (string) $this->editingSubjectId, $label);
    }

    /**
     * Resets record and clears active selections.
     * @return void
     */
    public function cancelRecord(): void
    {
        if (!$this->editingSubjectId) return;

        if (!$this->canCancelRecord) {
            $this->errorMessage = 'You do not have clearance to cancel records on NAP Form 1.';
            return;
        }

        try {
            DB::beginTransaction();

            if ($this->editingPeriodId) {
                // Delete this sub-period
                DB::table('rdp_period_covered')->where('id', $this->editingPeriodId)->delete();

                $remainingPeriods = DB::table('rdp_period_covered')->where('period_owner', $this->editingSubjectId)->count();
                if ($remainingPeriods === 0) {
                    DB::table('rdp_record')->where('id', $this->editingSubjectId)->update([
                        'is_active'  => false,
                        'updated_at' => Carbon::now(),
                    ]);
                } else {
                    $allSubVols = DB::table('rdp_period_covered')
                        ->where('period_owner', $this->editingSubjectId)
                        ->whereNotNull('volume')
                        ->pluck('volume')
                        ->all();
                    $compiledVol = $this->compileVolume($allSubVols);
                    DB::table('rdp_record')->where('id', $this->editingSubjectId)->update([
                        'volume'     => $compiledVol ?: '—',
                        'updated_at' => Carbon::now(),
                    ]);
                }

                $adminId = auth()->id() ?? 1;
                DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : 'admin_logs')->insert([
                    'admin_id'     => $adminId,
                    'changes'      => 'Canceled Batch Sub-Period Record (ID: ' . $this->editingPeriodId . ') of Record ID: ' . $this->editingSubjectId . ' via NAP Form 1',
                    'what_system'  => 2,
                    'when_changes' => now(),
                ]);

                DB::commit();
                $this->successMessage = 'Batch item record removed successfully.';
                $this->closeEditSubjectModal();
                return;
            }

            $record = DB::table('rdp_record')->where('id', $this->editingSubjectId)->first();
            if (!$record) {
                $this->errorMessage = 'Record not found.';
                return;
            }

            DB::table('rdp_record')->where('id', $this->editingSubjectId)->update([
                'is_active'  => false,
                'updated_at' => Carbon::now(),
            ]);

            // Audit Log
            $adminId = auth()->id() ?? 1;
            DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : 'admin_logs')->insert([
                'admin_id'     => $adminId,
                'changes'      => 'Canceled Subject Record via NAP Form 1: "' . ($record->description ?? '') . '" (ID: ' . $this->editingSubjectId . ')',
                'what_system'  => 2,
                'when_changes' => now(),
            ]);

            DB::commit();

            $this->successMessage = 'Record canceled successfully.';
            $this->closeEditSubjectModal();
        } catch (\Exception $e) {
            DB::rollBack();
            $this->errorMessage = 'Failed to cancel record: ' . $e->getMessage();
        }
    }

    /**
     * Resets filters and clears active selections.
     * @return void
     */
    public function clearFilters(): void
    {
        $this->search = '';
        $this->retentionFilter = '';
        $user = Auth::user();
        $userOffice = $user?->details?->office?->office_code ?? $user?->details?->office_code ?? null;
        $this->officeFilter = $userOffice ?? '';
        $this->selectedIds = [];
        $this->selectAll = false;
    }

    /**
     * Redirects to nap3.
     *
     * @param int $recordId
     *
     * @return void
     */
    public function redirectToNap3(int $recordId): void
    {
        $rec = DB::table('rdp_record')->where('id', $recordId)->first();
        $search = $rec?->description ? trim($rec->description) : '';
        $this->redirectRoute('rdp.reports.nap-form-3', ['search' => $search]);
    }

    /**
     * Redirects to dcs.
     *
     * @param int $recordId
     *
     * @return void
     */
    public function redirectToDcs(int $recordId): void
    {
        $docCode = null;
        if (\Illuminate\Support\Facades\Schema::hasTable('rdp_received_documents')) {
            $docCode = DB::table('rdp_received_documents')
                ->where('source_subsystem', 'DCS')
                ->where('appraised_record_id', $recordId)
                ->value('document_code');
        }

        if ($docCode) {
            $this->redirectRoute('dcs.database.index', ['search' => $docCode]);
        } else {
            $this->redirectRoute('dcs.database.index');
        }
    }

    // Helper compilers for series summary rows
    private function compilePeriodCovered(array $dates): string
    {
        $years = [];
        $rawList = [];
        $maxParsedDate = null;
        $maxParsedYear = null;
        $now = Carbon::now();

        foreach ($dates as $d) {
            $d = trim((string)$d);
            if (empty($d) || $d === '—') continue;

            try {
                $parsed = Carbon::parse($d);
                if ($maxParsedDate === null || $parsed->gt($maxParsedDate)) {
                    $maxParsedDate = $parsed;
                }
            } catch (\Throwable) {}

            if (preg_match_all('/(19\d\d|20\d\d)/', $d, $allMatches)) {
                $matchedYears = array_map('intval', $allMatches[1]);
                $minY = min($matchedYears);
                $maxY = max($matchedYears);
                for ($y = $minY; $y <= $maxY; $y++) {
                    $years[] = $y;
                }
                if ($maxParsedYear === null || $maxY > $maxParsedYear) {
                    $maxParsedYear = $maxY;
                }
            } else {
                $rawList[] = $d;
            }
        }

        $years = array_values(array_unique($years));
        sort($years);

        if (empty($years)) {
            return !empty($rawList) ? implode(', ', array_unique($rawList)) : '—';
        }

        // Check if the period covered extends beyond current date/year
        $isFutureOrPresent = ($maxParsedYear && $maxParsedYear > $now->year)
                          || ($maxParsedDate && $maxParsedDate->year > $now->year);

        // Group consecutive years
        $groups = [];
        $currentGroup = [];
        foreach ($years as $y) {
            if (empty($currentGroup)) {
                $currentGroup[] = $y;
            } else {
                $last = end($currentGroup);
                if ($last + 1 === $y) {
                    $currentGroup[] = $y;
                } else {
                    $groups[] = $currentGroup;
                    $currentGroup = [$y];
                }
            }
        }
        if (!empty($currentGroup)) {
            $groups[] = $currentGroup;
        }

        $formattedGroups = [];
        $numGroups = count($groups);
        foreach ($groups as $gIdx => $grp) {
            $startYear = $grp[0];
            $endYear = end($grp);
            $isLastGroup = ($gIdx === $numGroups - 1);

            if ($isLastGroup && $isFutureOrPresent) {
                $formattedGroups[] = $startYear . ' - Present';
            } elseif ($startYear !== $endYear) {
                $formattedGroups[] = $startYear . '-' . $endYear;
            } else {
                $formattedGroups[] = (string)$startYear;
            }
        }

        $res = implode(', ', $formattedGroups);
        if (!empty($rawList)) {
            $res .= ', ' . implode(', ', array_unique($rawList));
        }
        return $res;
    }

    /**
     * Formats and prepares batch date range data.
     *
     * @param ?string $startDate
     * @param ?string $endDate
     * @param bool $isHeader
     *
     * @return string
     */
    private function formatBatchDateRange(?string $startDate, ?string $endDate = null, bool $isHeader = false): string
    {
        $startDate = trim((string)$startDate);
        $endDate = trim((string)$endDate);

        if (empty($startDate) && empty($endDate)) return '—';

        if (empty($endDate) && preg_match('/^(.*?)\s+(?:-|to)\s+(.*)$/i', $startDate, $m)) {
            $startDate = trim($m[1]);
            $endDate = trim($m[2]);
        }

        $formatToken = function(string $token): array {
            $token = trim($token);
            if (empty($token) || $token === '—') return ['text' => '—', 'year' => null, 'carbon' => null, 'has_month' => false];

            if (preg_match('/^(19\d\d|20\d\d)$/', $token, $m)) {
                $y = (int)$m[1];
                return ['text' => (string)$y, 'year' => $y, 'carbon' => Carbon::createFromDate($y, 1, 1), 'has_month' => false];
            }

            if (preg_match('/^([a-zA-Z]+)\s+(\d{4})$/', $token, $m)) {
                try {
                    $c = Carbon::parse("1 {$m[1]} {$m[2]}");
                    $text = in_array(strtolower($m[1]), ['june', 'july']) ? $c->format('F Y') : $c->format('M Y');
                    return ['text' => $text, 'year' => (int)$m[2], 'carbon' => $c, 'has_month' => true];
                } catch (\Throwable) {}
            }

            try {
                $c = Carbon::parse($token);
                $isJuneJuly = in_array((int)$c->month, [6, 7]);
                $text = \App\Helpers\RegisterQueryHelper::formatRdpPeriodDate($c);
                if ($isJuneJuly && ((int)$c->format('j') === 1 || (int)$c->format('j') === (int)$c->format('t'))) {
                    $text = $c->format('F Y');
                }
                return ['text' => $text, 'year' => $c->year, 'carbon' => $c, 'has_month' => true];
            } catch (\Throwable) {
                return ['text' => $token, 'year' => null, 'carbon' => null, 'has_month' => false];
            }
        };

        $sInfo = $formatToken($startDate);
        $eInfo = !empty($endDate) ? $formatToken($endDate) : null;

        if ($isHeader) {
            $now = Carbon::now();
            $isFutureOrPresent = false;
            if ($eInfo && $eInfo['carbon']) {
                $isFutureOrPresent = $eInfo['carbon']->year > $now->year;
            } elseif ($sInfo && $sInfo['carbon']) {
                $isFutureOrPresent = $sInfo['carbon']->year > $now->year;
            }

            if ($isFutureOrPresent) {
                $headerStart = ($sInfo['has_month'] ? $sInfo['text'] : (string)$sInfo['year']);
                return $headerStart . ' - Present';
            }
        }

        if (!$eInfo || empty($endDate)) {
            return $sInfo['text'];
        }

        // If start date had no month (year-only)
        if (!$sInfo['has_month']) {
            if ($sInfo['year'] === $eInfo['year']) {
                return (string)$sInfo['year'];
            }
            return (string)$sInfo['year'] . ' - ' . (string)$eInfo['year'];
        }

        if ($sInfo['text'] === $eInfo['text']) {
            return $sInfo['text'];
        }

        return $sInfo['text'] . ' - ' . $eInfo['text'];
    }

    /**
     * Formats and prepares date range data.
     *
     * @param ?string $startDate
     * @param ?string $endDate
     *
     * @return string
     */
    private function formatDateRange(?string $startDate, ?string $endDate = null): string
    {
        return $this->formatBatchDateRange($startDate, $endDate, false);
    }

    /**
     * Formats and prepares sub period year data.
     *
     * @param ?string $startStr
     * @param ?string $endStr
     *
     * @return string
     */
    private function formatSubPeriodYear(?string $startStr, ?string $endStr): string
    {
        try {
            $startY = !empty($startStr) ? \Carbon\Carbon::parse($startStr)->year : null;
            $endY = !empty($endStr) ? \Carbon\Carbon::parse($endStr)->year : null;
            if ($startY && $endY) {
                return ($startY === $endY) ? (string)$startY : ($startY . '–' . $endY);
            }
            if ($startY) return (string)$startY;
            if ($endY) return (string)$endY;
        } catch (\Throwable $e) {}
        return '';
    }

    /**
     * Formats and prepares sub period title data.
     *
     * @param string $parentSubject
     * @param ?string $pDesc
     * @param ?string $startStr
     * @param ?string $endStr
     * @param int $fallbackIndex
     *
     * @return string
     */
    private function formatSubPeriodTitle(string $parentSubject, ?string $pDesc, ?string $startStr, ?string $endStr, int $fallbackIndex = 1): string
    {
        $pDesc = trim((string)$pDesc);
        if (!empty($pDesc)) {
            return $pDesc;
        }

        $year = $this->formatSubPeriodYear($startStr, $endStr);
        $parentSubject = trim($parentSubject);
        if (!empty($parentSubject) && !empty($year)) {
            return $parentSubject . ' ' . $year;
        }
        if (!empty($parentSubject)) {
            return $parentSubject . ' ' . $fallbackIndex;
        }
        return $year ?: ('Item ' . $fallbackIndex);
    }

    /**
     * Formats and prepares duplication data.
     *
     * @param array $offices
     *
     * @return string
     */
    private function formatDuplication(array $offices): string
    {
        $valid = [];
        foreach ($offices as $o) {
            $parts = preg_split('/\s*,\s*/', trim((string)$o));
            foreach ($parts as $p) {
                $p = trim($p);
                if (!empty($p) && $p !== '—') {
                    $valid[] = $p;
                }
            }
        }
        $unique = array_values(array_unique($valid));
        if (empty($unique)) {
            return '—';
        }
        if ($this->shortenDuplicationOnPrint && (count($unique) > 5 || in_array('Office Concern', $unique, true))) {
            return 'Office Concern';
        }
        return implode(', ', $unique);
    }

    /**
     * Submits and processes series records.
     *
     * @param mixed $records
     * @param mixed $seriesId
     * @param mixed $effTotal
     * @param mixed $effActive
     * @param mixed $effStorage
     * @param mixed $isPerm
     * @param mixed $periods
     * @param mixed $utilities
     * @param mixed $mediumsMap
     * @param mixed $duplications
     * @param &$compiledDates $arg
     * @param &$compiledVols $arg
     * @param &$compiledMediums $arg
     * @param &$compiledRestrictions $arg
     * @param &$compiledLocs $arg
     * @param &$compiledFreqs $arg
     * @param &$compiledDups $arg
     * @param &$compiledTimes $arg
     * @param &$compiledUtils $arg
     * @param &$totalItemsCount $arg
     * @param array $revisedRecordIds
     * @param array $dcsObsoleteDocs
     * @param mixed $effRemarks
     * @param mixed $effKeyWordId
     * @param mixed $effIsActionBefore
     * @param mixed $effRemActive
     * @param mixed $effRemStorage
     * @param mixed $effRemTotal
     * @param mixed $activeClustersByRecord
     *
     * @return array
     */
    private function processSeriesRecords(
        $records,
        $seriesId,
        $effTotal,
        $effActive,
        $effStorage,
        $isPerm,
        $periods,
        $utilities,
        $mediumsMap,
        $duplications,
        &$compiledDates,
        &$compiledVols,
        &$compiledMediums,
        &$compiledRestrictions,
        &$compiledLocs,
        &$compiledFreqs,
        &$compiledDups,
        &$compiledTimes,
        &$compiledUtils,
        &$totalItemsCount,
        array $revisedRecordIds = [],
        array $dcsObsoleteDocs = [],
        $effRemarks = null,
        $effKeyWordId = null,
        $effIsActionBefore = null,
        $effRemActive = null,
        $effRemStorage = null,
        $effRemTotal = null,
        $activeClustersByRecord = null
    ): array {
        $childItems = [];

        // Group records by office and normalized description (subject)
        $groupedBySubject = $records->groupBy(function($r) {
            $off = trim((string)($r->office_own ?? ''));
            $desc = trim(mb_strtoupper((string)($r->description ?? '')));
            return $off . '___' . $desc;
        });

        foreach ($groupedBySubject as $group) {
            $firstRec = $group->first();
            $primarySubject = $firstRec->description;

            // Collect all periods for all records in this group
            $groupPeriods = [];
            foreach ($group as $r) {
                $rPeriods = $periods[$r->id] ?? collect();
                $periodIndices = [];
                foreach ($rPeriods->values() as $idx => $origP) {
                    $periodIndices[$origP->id] = $idx + 1;
                }
                if ($rPeriods->isEmpty()) {
                    $groupPeriods[] = [
                        'rec'            => $r,
                        'period'         => (object)[
                            'id'               => null,
                            'date_covered'     => '—',
                            'date_covered_end' => null,
                            'volume'           => $r->volume,
                            'description'      => null,
                        ],
                        'original_index' => 1,
                    ];
                } else {
                    foreach ($rPeriods as $p) {
                        $groupPeriods[] = [
                            'rec'            => $r,
                            'period'         => $p,
                            'original_index' => $periodIndices[$p->id] ?? 1,
                        ];
                    }
                }
            }

            if (empty($groupPeriods)) {
                continue;
            }

            $isBatch = ($group->count() > 1) 
                || count($groupPeriods) > 1 
                || (bool)($firstRec->ispartof_batch ?? false);
            $isNativeBatch = (bool)($firstRec->ispartof_batch ?? false);

            if (!$isBatch) {
                // Single Record
                $r = $groupPeriods[0]['rec'];
                $p = $groupPeriods[0]['period'];

                $rawDate = $p->date_covered ?? '';
                $rawDateEnd = $p->date_covered_end ?? null;
                $formattedDate = !empty($rawDateEnd) ? $this->formatDateRange($rawDate, $rawDateEnd) : $this->formatItemDate($rawDate);
                $recVolume = $r->volume ?: '—';

                $recMedium = !empty($r->records_medium) ? ($mediumsMap[$r->records_medium] ?? (string)$r->records_medium) : '—';
                $recRestriction = !empty($r->restriction) ? $r->restriction : '—';
                $recFreq = !empty($r->frequence_use) ? $r->frequence_use : '—';

                if (!empty($r->duplication_id) && isset($duplications[$r->duplication_id])) {
                    $dupCodes = $duplications[$r->duplication_id]->pluck('office_code')->unique()->values()->all();
                    $recDup = $this->formatDuplication($dupCodes);
                } else {
                    $recDup = '—';
                }

                $uRows = ($utilities[$r->id] ?? collect())->pluck('utility_name')->all();

                // Determine single record footprint status
                $isRecRevised = isset($revisedRecordIds[$r->id]);
                if (!$isRecRevised && !empty($dcsObsoleteDocs)) {
                    $dLow = mb_strtolower((string)$r->description);
                    foreach ($dcsObsoleteDocs as $obs) {
                        if (!empty($obs) && str_contains($dLow, $obs)) {
                            $isRecRevised = true;
                            break;
                        }
                    }
                }
                // Only structured markers — titles containing the word "REVISED" are not DCS revisions.
                if (!$isRecRevised) {
                    $dLow = mb_strtolower((string)$r->description);
                    if (str_contains($dLow, '[revised]') || str_contains($dLow, '(revised)')) {
                        $isRecRevised = true;
                    }
                }

                $immunity = \App\Services\RdpRetentionService::resolveImmunity(
                    $effActive,
                    $effStorage,
                    $effTotal,
                    $isPerm,
                    $effRemarks,
                    $effKeyWordId,
                    $effIsActionBefore,
                    $effRemActive,
                    $effRemStorage,
                    $effRemTotal,
                    $r->action_date
                );

                $isPExpired = \App\Services\RdpRetentionService::isPeriodExpiredWithImmunity(
                    $p->date_covered ?? null,
                    $p->date_covered_end ?? null,
                    $immunity,
                    $r->action_date
                );
                $isRecordTransferred = (bool)($r->transferred_to_nap3 ?? false);

                if ($isRecRevised) {
                    $singleStatus = 'revised';
                } elseif ($isRecordTransferred || $isPExpired) {
                    $singleStatus = 'disposed';
                } else {
                    $singleStatus = 'active';
                }

                // In NAP Form 1, only active records must be visible (disposed/revised update changes belong in Generalized Records)
                if ($singleStatus !== 'active') {
                    continue;
                }

                if (!empty($rawDate)) $compiledDates[] = $rawDate;
                if (!empty($rawDateEnd)) $compiledDates[] = $rawDateEnd;
                if (!empty($recVolume) && $recVolume !== '—') $compiledVols[] = $recVolume;
                if (!empty($recMedium) && $recMedium !== '—') $compiledMediums[] = $recMedium;
                if (!empty($recRestriction) && $recRestriction !== '—') $compiledRestrictions[] = $recRestriction;
                if (!empty($r->records_location) && $r->records_location !== '—') $compiledLocs[] = $r->records_location;
                if (!empty($recFreq) && $recFreq !== '—') $compiledFreqs[] = $recFreq;
                if (!empty($recDup) && $recDup !== '—') $compiledDups[] = $recDup;
                if (!empty($r->time_value) && $r->time_value !== '—') $compiledTimes[] = $r->time_value;
                foreach ($uRows as $un) $compiledUtils[] = $un;
                $totalItemsCount++;

                $childLockedCluster = null;
                if (!empty($activeClustersByRecord) && isset($activeClustersByRecord[$r->id])) {
                    $childLockedCluster = $activeClustersByRecord[$r->id]->first();
                }
                $isChildLocked = !empty($childLockedCluster);
                $childLockedStatus = $isChildLocked ? (((int)$childLockedCluster->status_id === 5 || (int)$childLockedCluster->status_id === 2 || (bool)($childLockedCluster->is_verified ?? false)) ? 'Submitted' : 'Pending') : null;

                $childItems[] = (object)[
                    'id'                  => $r->id,
                    'series_id'           => $seriesId,
                    'description'         => $r->description,
                    'date_covered'        => $formattedDate,
                    'volume'              => $recVolume,
                    'medium'              => $recMedium,
                    'restriction'         => $recRestriction,
                    'location'            => $r->records_location ?: '—',
                    'frequence_use'       => $recFreq,
                    'duplication'         => $recDup,
                    'time_value'          => $r->time_value ?: 'T',
                    'utility'             => $this->formatItemUtility($uRows),
                    'is_batch'            => false,
                    'sub_periods'         => [],
                    'status'              => $singleStatus,
                    'is_disposed'         => ($singleStatus === 'disposed'),
                    'is_revised'          => ($singleStatus === 'revised'),
                    'immunity'            => $immunity,
                    'is_locked'           => $isChildLocked,
                    'locked_status_label' => $childLockedStatus,
                    'locked_cluster_name' => $childLockedCluster?->cluster_name,
                    'locked_cluster_id'   => $childLockedCluster?->cluster_id,
                ];
            } else {
                // Batch Record (Single Batch or Merged Batch from same subject & office)
                $subPeriodItems = [];
                $allStartDates = [];
                $allEndDates = [];

                foreach ($groupPeriods as $gp) {
                    $r = $gp['rec'];
                    $p = $gp['period'];

                    $pStart = $p->date_covered ?? null;
                    $pEnd = $p->date_covered_end ?? null;

                    $rMedium = !empty($r->records_medium) ? ($mediumsMap[$r->records_medium] ?? (string)$r->records_medium) : '—';
                    $rRestriction = !empty($r->restriction) ? $r->restriction : '—';
                    $rFreq = !empty($r->frequence_use) ? $r->frequence_use : '—';

                    if (!empty($r->duplication_id) && isset($duplications[$r->duplication_id])) {
                        $dupCodes = $duplications[$r->duplication_id]->pluck('office_code')->unique()->values()->all();
                        $rDup = $this->formatDuplication($dupCodes);
                    } else {
                        $rDup = '—';
                    }

                    $rURows = ($utilities[$r->id] ?? collect())->pluck('utility_name')->all();

                    if ($isNativeBatch) {
                        $subTitle = !empty($p->description) 
                            ? trim((string)$p->description) 
                            : ($primarySubject . ' ' . ($gp['original_index'] ?? 1));
                    } else {
                        $subTitle = $this->formatSubPeriodTitle(
                            $primarySubject,
                            $p->description ?? null,
                            $pStart,
                            $pEnd,
                            $gp['original_index'] ?? 1
                        );
                    }

                    $subVol = !empty($p->volume) ? $p->volume : (!empty($r->volume) ? $r->volume : '—');

                    // Determine sub-period footprint status
                    $isGpRecRevised = isset($revisedRecordIds[$r->id]);
                    if (!$isGpRecRevised && !empty($dcsObsoleteDocs)) {
                        $dLow = mb_strtolower((string)$r->description);
                        foreach ($dcsObsoleteDocs as $obs) {
                            if (!empty($obs) && str_contains($dLow, $obs)) {
                                $isGpRecRevised = true;
                                break;
                            }
                        }
                    }
                    if (!$isGpRecRevised) {
                        $dLow = mb_strtolower((string)($p->description ?: $r->description));
                        if (str_contains($dLow, '[revised]') || str_contains($dLow, '(revised)')) {
                            $isGpRecRevised = true;
                        }
                    }

                    $subImmunity = \App\Services\RdpRetentionService::resolveImmunity(
                        $effActive,
                        $effStorage,
                        $effTotal,
                        $isPerm,
                        $effRemarks,
                        $effKeyWordId,
                        $effIsActionBefore,
                        $effRemActive,
                        $effRemStorage,
                        $effRemTotal,
                        $r->action_date
                    );

                    $isPExpired = \App\Services\RdpRetentionService::isPeriodExpiredWithImmunity(
                        $p->date_covered ?? null,
                        $p->date_covered_end ?? null,
                        $subImmunity,
                        $r->action_date
                    );
                    $isPTransferred = (bool)($r->transferred_to_nap3 ?? false);

                    if ($isGpRecRevised) {
                        $pStatus = 'revised';
                    } elseif ($isPTransferred || $isPExpired) {
                        $pStatus = 'disposed';
                    } else {
                        $pStatus = 'active';
                    }

                    // In NAP Form 1, only active sub-periods are included
                    if ($pStatus !== 'active') {
                        continue;
                    }

                    if (!empty($pStart)) $allStartDates[] = $pStart;
                    if (!empty($pEnd)) $allEndDates[] = $pEnd;

                    $subLockedCluster = null;
                    if (!empty($activeClustersByRecord) && isset($activeClustersByRecord[$r->id])) {
                        $subLockedCluster = $activeClustersByRecord[$r->id]->first();
                    }
                    $isSubLocked = !empty($subLockedCluster);
                    $subLockedStatus = $isSubLocked ? (((int)$subLockedCluster->status_id === 5 || (int)$subLockedCluster->status_id === 2 || (bool)($subLockedCluster->is_verified ?? false)) ? 'Submitted' : 'Pending') : null;

                    $subPeriodItems[] = (object)[
                        'id'                  => $r->id . '-sub-' . ($p->id ?? rand(1000, 9999)),
                        'parent_rec_id'       => $r->id,
                        'period_id'           => $p->id ?? null,
                        'description'         => $subTitle,
                        'date_covered'        => $this->formatBatchDateRange($pStart, $pEnd, false),
                        'volume'              => $subVol,
                        'medium'              => $rMedium,
                        'restriction'         => $rRestriction,
                        'location'            => $r->records_location ?: '—',
                        'frequence_use'       => $rFreq,
                        'duplication'         => $rDup,
                        'time_value'          => $r->time_value ?: 'T',
                        'utility'             => $this->formatItemUtility($rURows),
                        'is_sub_period'       => true,
                        'sub_index'           => 1,
                        'raw_sort_date'       => $pEnd ?: ($pStart ?: '0000-00-00'),
                        'status'              => $pStatus,
                        'is_disposed'         => ($pStatus === 'disposed'),
                        'is_revised'          => ($pStatus === 'revised'),
                        'immunity'            => $subImmunity,
                        'is_locked'           => $isSubLocked,
                        'locked_status_label' => $subLockedStatus,
                        'locked_cluster_name' => $subLockedCluster?->cluster_name,
                        'locked_cluster_id'   => $subLockedCluster?->cluster_id,
                    ];
                }

                if (empty($subPeriodItems)) {
                    continue;
                }

                // Sort sub-periods: native batches sort ascending (earliest to latest); merged batches sort descending (latest year on top)
                usort($subPeriodItems, function($a, $b) use ($isNativeBatch) {
                    if ($isNativeBatch) {
                        return strcmp($a->raw_sort_date, $b->raw_sort_date);
                    }
                    return strcmp($b->raw_sort_date, $a->raw_sort_date);
                });

                foreach ($subPeriodItems as $sIdx => $sItem) {
                    $sItem->sub_index = $sIdx + 1;
                }

                // Determine parent batch footprint status
                $allDisposed = !empty($subPeriodItems) && count(array_filter($subPeriodItems, fn($s) => $s->status === 'disposed')) === count($subPeriodItems);
                $anyRevised = !empty($subPeriodItems) && count(array_filter($subPeriodItems, fn($s) => $s->status === 'revised')) > 0;

                if ($anyRevised) {
                    $batchStatus = 'revised';
                } elseif ($allDisposed) {
                    $batchStatus = 'disposed';
                } else {
                    $batchStatus = 'active';
                }

                $batchStart = !empty($allStartDates) ? min($allStartDates) : null;
                $batchEnd = !empty($allEndDates) ? max($allEndDates) : (!empty($allStartDates) ? max($allStartDates) : null);
                $formattedDate = $this->formatBatchDateRange($batchStart, $batchEnd, true);

                $subVols = array_filter(array_map(fn($s) => ($s->volume !== '—' ? $s->volume : null), $subPeriodItems));
                $batchActiveVol = $this->compileVolume($subVols);
                $recVolume = $batchActiveVol ?: '—';

                $allMediums = array_unique(array_filter(array_map(fn($s) => ($s->medium !== '—' ? $s->medium : null), $subPeriodItems)));
                $parentMedium = !empty($allMediums) ? implode(', ', $allMediums) : '—';

                $allRestrictions = array_unique(array_filter(array_map(fn($s) => ($s->restriction !== '—' ? $s->restriction : null), $subPeriodItems)));
                $parentRestriction = !empty($allRestrictions) ? implode(', ', $allRestrictions) : '—';

                $allLocs = array_unique(array_filter(array_map(fn($s) => ($s->location !== '—' ? $s->location : null), $subPeriodItems)));
                $parentLocation = !empty($allLocs) ? implode(', ', $allLocs) : '—';

                $allFreqs = array_unique(array_filter(array_map(fn($s) => ($s->frequence_use !== '—' ? $s->frequence_use : null), $subPeriodItems)));
                $parentFreq = !empty($allFreqs) ? implode(', ', $allFreqs) : '—';

                $allDups = array_filter(array_map(fn($s) => ($s->duplication !== '—' ? $s->duplication : null), $subPeriodItems));
                $parentDup = $this->formatDuplication($allDups);

                $allUtils = [];
                foreach ($group as $r) {
                    $uRows = ($utilities[$r->id] ?? collect())->pluck('utility_name')->all();
                    foreach ($uRows as $un) {
                        $allUtils[] = $un;
                    }
                }
                $parentUtils = array_values(array_unique($allUtils));

                // Disposed batch records must not contribute to the series compilation/total details
                if ($batchStatus !== 'disposed') {
                    if (!empty($batchStart) && !empty($batchEnd)) {
                        $compiledDates[] = $batchStart . ' - ' . $batchEnd;
                    }
                    foreach ($subPeriodItems as $sItem) {
                        if (!empty($sItem->date_covered) && $sItem->date_covered !== '—') {
                            $compiledDates[] = $sItem->date_covered;
                        }
                    }

                    if (!empty($recVolume) && $recVolume !== '—') $compiledVols[] = $recVolume;
                    if (!empty($parentMedium) && $parentMedium !== '—') $compiledMediums[] = $parentMedium;
                    if (!empty($parentRestriction) && $parentRestriction !== '—') $compiledRestrictions[] = $parentRestriction;
                    if (!empty($parentLocation) && $parentLocation !== '—') $compiledLocs[] = $parentLocation;
                    if (!empty($parentFreq) && $parentFreq !== '—') $compiledFreqs[] = $parentFreq;
                    if (!empty($parentDup) && $parentDup !== '—') $compiledDups[] = $parentDup;
                    if (!empty($firstRec->time_value) && $firstRec->time_value !== '—') $compiledTimes[] = $firstRec->time_value;
                    foreach ($allUtils as $un) $compiledUtils[] = $un;
                    $totalItemsCount++;
                }

                $unlockedSubItems = array_values(array_filter($subPeriodItems, fn($s) => empty($s->is_locked)));
                $isBatchLocked = !empty($subPeriodItems) && empty($unlockedSubItems);
                $batchLockedCluster = null;
                if ($isBatchLocked && !empty($subPeriodItems)) {
                    $firstLocked = collect($subPeriodItems)->first(fn($s) => !empty($s->is_locked));
                    if ($firstLocked) {
                        $batchLockedCluster = (object)[
                            'cluster_name' => $firstLocked->locked_cluster_name,
                            'cluster_id'   => $firstLocked->locked_cluster_id,
                            'status_id'    => 5,
                        ];
                    }
                }
                $batchLockedStatus = $isBatchLocked ? 'Submitted' : null;
                $selectableBatchRecIds = array_values(array_unique(array_filter(array_map(fn($s) => (empty($s->is_locked) && ($s->status ?? 'active') !== 'disposed') ? (string)$s->parent_rec_id : null, $subPeriodItems))));

                $childItems[] = (object)[
                    'id'                  => $firstRec->id,
                    'group_rec_ids'       => $group->pluck('id')->all(),
                    'selectable_rec_ids'  => $selectableBatchRecIds,
                    'series_id'           => $seriesId,
                    'description'         => $primarySubject,
                    'date_covered'        => $formattedDate,
                    'volume'              => $recVolume,
                    'medium'              => $parentMedium,
                    'restriction'         => $parentRestriction,
                    'location'            => $parentLocation,
                    'frequence_use'       => $parentFreq,
                    'duplication'         => $parentDup,
                    'time_value'          => $firstRec->time_value ?: 'T',
                    'utility'             => $this->formatItemUtility($parentUtils),
                    'is_batch'            => true,
                    'sub_periods'         => $subPeriodItems,
                    'status'              => $batchStatus,
                    'is_disposed'         => ($batchStatus === 'disposed'),
                    'is_revised'          => ($batchStatus === 'revised'),
                    'immunity'            => $subPeriodItems[0]->immunity ?? null,
                    'is_locked'           => $isBatchLocked,
                    'locked_status_label' => $batchLockedStatus,
                    'locked_cluster_name' => $batchLockedCluster?->cluster_name,
                    'locked_cluster_id'   => $batchLockedCluster?->cluster_id,
                ];
            }
        }

        return $childItems;
    }

    /**
     * Compiles volume.
     *
     * @param array $volumes
     *
     * @return string
     */
    private function compileVolume(array $volumes): string
    {
        $totals = [];
        $unmatched = [];

        foreach ($volumes as $v) {
            if (is_array($v)) {
                $v = $this->compileVolume($v);
            }
            $v = trim((string)$v);
            if (empty($v) || $v === '—') continue;

            $matchedAny = false;
            if (preg_match_all('/(\d+(?:\.\d+)?)\s*([a-zA-Z\s\.]+)?/u', $v, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $m) {
                    $amount = (float)$m[1];
                    $unit = isset($m[2]) ? trim($m[2]) : '';
                    $unit = trim(preg_replace('/^(and|&|,)\s*/i', '', $unit));
                    $unit = trim(preg_replace('/[,\.]+$/', '', $unit));
                    $unitLower = strtolower($unit);
                    if (str_starts_with($unitLower, 'paper') || str_starts_with($unitLower, 'sheet') || str_starts_with($unitLower, 'page') || $unit === '') {
                        $normUnit = 'papers';
                    } elseif (str_starts_with($unitLower, 'folder')) {
                        $normUnit = 'folders';
                    } elseif (str_starts_with($unitLower, 'box')) {
                        $normUnit = 'boxes';
                    } elseif (str_starts_with($unitLower, 'bundle')) {
                        $normUnit = 'bundles';
                    } elseif (str_starts_with($unitLower, 'cu') || str_contains($unitLower, 'meter') || str_contains($unitLower, 'm.')) {
                        $normUnit = 'cu. m.';
                    } else {
                        $normUnit = $unitLower;
                    }
                    $totals[$normUnit] = ($totals[$normUnit] ?? 0) + $amount;
                    $matchedAny = true;
                }
            }
            if (!$matchedAny) {
                $unmatched[] = $v;
            }
        }

        $compiledParts = [];
        $preferredOrder = ['folders', 'boxes', 'papers', 'bundles', 'cu. m.'];
        foreach ($preferredOrder as $u) {
            if (isset($totals[$u])) {
                $cnt = $totals[$u];
                if ($u === 'folders') {
                    $compiledParts[] = $cnt . ' ' . ($cnt == 1 ? 'folder' : 'folders');
                } elseif ($u === 'papers') {
                    $compiledParts[] = $cnt . ' ' . ($cnt == 1 ? 'paper' : 'papers');
                } elseif ($u === 'boxes') {
                    $compiledParts[] = $cnt . ' ' . ($cnt == 1 ? 'box' : 'boxes');
                } elseif ($u === 'bundles') {
                    $compiledParts[] = $cnt . ' ' . ($cnt == 1 ? 'bundle' : 'bundles');
                } else {
                    $compiledParts[] = $cnt . ' ' . $u;
                }
                unset($totals[$u]);
            }
        }
        foreach ($totals as $u => $cnt) {
            $compiledParts[] = $cnt . ' ' . $u;
        }
        foreach (array_unique($unmatched) as $um) {
            $compiledParts[] = $um;
        }

        return !empty($compiledParts) ? implode(', ', $compiledParts) : '—';
    }

    /**
     * Compiles location.
     *
     * @param array $locations
     *
     * @return string
     */
    private function compileLocation(array $locations): string
    {
        $locs = [];
        foreach ($locations as $l) {
            $l = trim((string)$l);
            if (!empty($l) && $l !== '—') {
                $locs[] = $l;
            }
        }
        $unique = array_values(array_unique($locs));
        if (empty($unique)) return '—';

        $hasCabinet = true;
        $cabSub = [];
        foreach ($unique as $item) {
            if (preg_match('/^Cabinet\s+(.+)$/i', $item, $m)) {
                $cabSub[] = $m[1];
            } else {
                $hasCabinet = false;
            }
        }

        if ($hasCabinet && count($cabSub) > 1) {
            return 'Cabinet ' . implode(', ', $cabSub);
        }

        return implode(', ', $unique);
    }

    /**
     * Compiles time value.
     *
     * @param array $times
     *
     * @return string
     */
    private function compileTimeValue(array $times): string
    {
        $valid = [];
        foreach ($times as $t) {
            $t = strtoupper(trim((string)$t));
            if (!empty($t) && $t !== '—') {
                $valid[] = $t;
            }
        }
        $unique = array_values(array_unique($valid));
        return !empty($unique) ? implode(', ', $unique) : '—';
    }

    /**
     * Compiles utility.
     *
     * @param array $utilityNames
     *
     * @return string
     */
    private function compileUtility(array $utilityNames): string
    {
        $map = [
            'Administrative' => 'A',
            'Archival'       => 'ARC',
            'Fiscal'         => 'F',
            'Legal'          => 'L',
        ];
        $abbrs = [];
        foreach ($utilityNames as $n) {
            $abbrs[] = $map[$n] ?? strtoupper(substr($n, 0, 3));
        }
        $unique = array_values(array_unique($abbrs));
        return !empty($unique) ? implode(', ', $unique) : '—';
    }

    /**
     * Formats and prepares item utility data.
     *
     * @param array $utilityNames
     *
     * @return string
     */
    private function formatItemUtility(array $utilityNames): string
    {
        $map = [
            'Administrative' => 'A - Administrative',
            'Archival'       => 'ARC - ARCHIVAL',
            'Fiscal'         => 'F - FISCAL',
            'Legal'          => 'L - LEGAL',
        ];
        $parts = [];
        foreach ($utilityNames as $n) {
            $parts[] = $map[$n] ?? $n;
        }
        $unique = array_values(array_unique($parts));
        return !empty($unique) ? implode(', ', $unique) : '—';
    }

    /**
     * Compiles medium.
     *
     * @param array $mediums
     *
     * @return string
     */
    private function compileMedium(array $mediums): string
    {
        $valid = [];
        foreach ($mediums as $m) {
            $m = trim((string)$m);
            if (!empty($m) && $m !== '—') {
                $valid[] = $m;
            }
        }
        $unique = array_values(array_unique($valid));
        return !empty($unique) ? implode(', ', $unique) : '—';
    }

    /**
     * Compiles restriction.
     *
     * @param array $restrictions
     *
     * @return string
     */
    private function compileRestriction(array $restrictions): string
    {
        $valid = [];
        foreach ($restrictions as $r) {
            $r = trim((string)$r);
            if (!empty($r) && $r !== '—') {
                $valid[] = $r;
            }
        }
        $unique = array_values(array_unique($valid));
        return !empty($unique) ? implode(', ', $unique) : '—';
    }

    /**
     * Compiles frequency.
     *
     * @param array $freqs
     *
     * @return string
     */
    private function compileFrequency(array $freqs): string
    {
        $valid = [];
        foreach ($freqs as $f) {
            $f = trim((string)$f);
            if (!empty($f) && $f !== '—') {
                $valid[] = $f;
            }
        }
        $unique = array_values(array_unique($valid));
        return !empty($unique) ? implode(', ', $unique) : '—';
    }

    /**
     * Compiles duplication.
     *
     * @param array $dups
     *
     * @return string
     */
    private function compileDuplication(array $dups): string
    {
        return $this->formatDuplication($dups);
    }

    /**
     * Formats and prepares item date data.
     *
     * @param string $rawDate
     *
     * @return string
     */
    private function formatItemDate(string $rawDate): string
    {
        $rawDate = trim($rawDate);
        if (empty($rawDate) || $rawDate === '—') {
            return '—';
        }

        $formatted = \App\Helpers\RegisterQueryHelper::formatRdpPeriodDate($rawDate, '');
        return $formatted !== '' ? $formatted : $rawDate;
    }

    /**
     * Cleans val.
     *
     * @param mixed $val
     *
     * @return string
     */
    public function cleanVal($val): string
    {
        if ($val === null) return '';
        $str = trim((string)$val);
        if ($str === '—' || $str === '-' || $str === 'N/A' || $str === 'None' || $str === 'null') {
            return '';
        }
        return $str;
    }

    /**
     * Supplies view data, query collections, and metrics to the Blade template.
     * @return array
     */
    public function with(): array
    {
        $user = Auth::user();
        $perms = $user?->permissions;
        $canViewAll = (bool)($perms->is_sadm ?? false) || (bool)($perms->is_admin ?? false) || (bool)($perms->can_access_rdp_admin ?? false) || (bool)($perms->rdp_view_all_files ?? false);
        $isSadm = $canViewAll;
        $userOfficeCode = $user?->details?->office?->office_code ?? $user?->details?->office_code ?? null;
        $userOfficeName = $user?->details?->office?->office_name ?? null;

        $officesTable = \Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office';
        $officesList = DB::table($officesTable)->where('is_active', true)->orderBy('office_name')->get();

        // Effective office: locks strictly to user's office if not canViewAll; if canViewAll, respects officeFilter
        $effectiveOffice = ($canViewAll && !empty($this->officeFilter)) ? $this->officeFilter : $userOfficeCode;

        // Synchronize retention expiration so expired records are automatically transferred to NAP Form 3
        \App\Services\RdpRetentionService::syncTransferredRecords();

        // 1. Fetch Records added or registered on the user's office (including records whose life cycle ended to leave footprint)
        $recordsQuery = DB::table('rdp_record')
            ->where('is_draft', false)
            ->where('is_active', true);

        // Owned inventory only — Duplicate chips on another office's record do not appear here.
        if ($effectiveOffice) {
            $recordsQuery->whereRaw('UPPER(TRIM(rdp_record.office_own)) = ?', [mb_strtoupper(trim((string) $effectiveOffice))]);
        }

        if (!empty($this->search)) {
            $this->applySearchFilter($recordsQuery, [
                'description',
                'volume',
                'records_location',
            ]);
        }

        // Sorting records chronologically by which one was added first (id ASC)
        $allRecords = $recordsQuery->orderBy('id', 'asc')->get();
        $recordIds = $allRecords->pluck('id')->all();

        // Safe Lock: Pre-fetch records already packaged in active NAP 1 clusters
        $activeClustersByRecord = empty($recordIds) ? collect() : DB::table('rdp_grouped_record')
            ->join('rdp_pending_record', 'rdp_grouped_record.group_head', '=', 'rdp_pending_record.cluster_id')
            ->whereIn('rdp_grouped_record.record_id', $recordIds)
            ->where('rdp_grouped_record.is_active', true)
            ->where('rdp_pending_record.is_active', true)
            ->where('rdp_pending_record.is_for_nap_one', true)
            ->whereIn('rdp_pending_record.status_id', [1, 2, 4, 5])
            ->select([
                'rdp_grouped_record.record_id',
                'rdp_pending_record.cluster_id',
                'rdp_pending_record.cluster_name',
                'rdp_pending_record.status_id',
                'rdp_pending_record.is_verified',
            ])
            ->get()
            ->groupBy('record_id');

        // Pre-load DCS revision / obsolete records to detect "Revised" footprint
        $dcsObsoleteDocs = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('dcs_masterlist_registration')) {
            $dcsObsoleteDocs = DB::table('dcs_masterlist_registration as ml')
                ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                ->where('ml.revision_status', 'obsolete')
                ->where(function ($q) {
                    $q->where('dr.is_draft', false)->orWhereNull('dr.is_draft');
                })
                ->pluck('ml.doc_no')
                ->map(fn($v) => mb_strtolower(trim((string)$v)))
                ->filter()
                ->unique()
                ->all();
        }

        $revisedRecordIds = [];
        if (!empty($dcsObsoleteDocs) && \Illuminate\Support\Facades\Schema::hasTable('rdp_received_documents')) {
            $receivedDcs = DB::table('rdp_received_documents')
                ->where('source_subsystem', 'DCS')
                ->whereNotNull('appraised_record_id')
                ->get(['appraised_record_id', 'document_code']);
            foreach ($receivedDcs as $rd) {
                $code = mb_strtolower(trim((string)$rd->document_code));
                if (in_array($code, $dcsObsoleteDocs, true)) {
                    $revisedRecordIds[$rd->appraised_record_id] = true;
                }
            }
        }

        $hasRecordClearance = function($recOffice = null) use ($canViewAll, $perms, $userOfficeCode) {
            if ($canViewAll) {
                return true;
            }
            $canModify = (bool)($perms->can_rdp_modify_series ?? true);
            if (!$canModify) {
                return false;
            }
            if (empty($recOffice) || empty($userOfficeCode) || $recOffice === $userOfficeCode) {
                return true;
            }
            return false;
        };

        if ($allRecords->isEmpty()) {
            return [
                'hierarchyTree'          => [],
                'allSelectableRecordIds' => [],
                'officesList'            => $officesList,
                'totalItemsCount'    => 0,
                'permanentCount'     => 0,
                'temporaryCount'     => 0,
                'userOfficeCode'     => $userOfficeCode,
                'userOfficeName'     => $userOfficeName,
                'isSadm'             => $isSadm,
                'hasRecordClearance' => $hasRecordClearance,
                'mediaList'          => DB::table('rdp_recorded_value')->orderBy('medium_name', 'asc')->get(),
                'restrictionsList'   => DB::table('rdp_restriction_type')->orderBy('restriction_value', 'asc')->get(),
                'frequenciesList'    => DB::table('rdp_frequence_use')->orderBy('freq_type', 'asc')->get(),
                'timeValuesList'     => DB::table('rdp_time_value')->orderBy('char_value', 'asc')->get(),
                'utilityValuesList'  => DB::table('rdp_utility_medium')->orderBy('utility_name', 'asc')->get(),
            ];
        }

        // Periods covered
        $periods = DB::table('rdp_period_covered')
            ->whereIn('period_owner', $recordIds)
            ->orderBy('id', 'asc')
            ->get()
            ->groupBy('period_owner');

        // Utilities
        $utilities = DB::table('rdp_utility_manager')
            ->join('rdp_utility_medium', 'rdp_utility_manager.utility_medium', '=', 'rdp_utility_medium.id')
            ->whereIn('rdp_utility_manager.record_holder', $recordIds)
            ->where('rdp_utility_manager.is_active', true)
            ->select('rdp_utility_manager.record_holder', 'rdp_utility_medium.utility_name')
            ->get()
            ->groupBy('record_holder');

        // Lookups for Medium and Duplications
        $mediumsMap = DB::table('rdp_recorded_value')->pluck('medium_name', 'id')->all();

        $dupHolders = $allRecords->pluck('duplication_id')->filter()->unique()->all();
        $duplications = empty($dupHolders) ? collect() : DB::table('rdp_duplication_section')
            ->whereIn('dup_id_manager', $dupHolders)
            ->select('dup_id_manager', 'office_code')
            ->get()
            ->groupBy('dup_id_manager');

        $recordsBySeries = $allRecords->groupBy('record_series_id');
        $usedSeriesIds = $allRecords->pluck('record_series_id')->unique()->all();

        // 2. Fetch only the Record Series that are actually used
        $directSeries = DB::table('rdp_record_series')
            ->leftJoin('rdp_retention_period', 'rdp_record_series.retention_period', '=', 'rdp_retention_period.id')
            ->leftJoin('rdp_record_series_type', 'rdp_record_series.series_type', '=', 'rdp_record_series_type.id')
            ->leftJoin('rdp_remarks_logic', 'rdp_record_series.remarks', '=', 'rdp_remarks_logic.id')
            ->leftJoin('rdp_remark_key_triggers', 'rdp_remarks_logic.key_word_id', '=', 'rdp_remark_key_triggers.id')
            ->select([
                'rdp_record_series.*',
                'rdp_record_series_type.shorted_type',
                'rdp_retention_period.active_period',
                'rdp_retention_period.storage_period',
                'rdp_retention_period.total_period',
                'rdp_remarks_logic.remarks_value as remarks',
                'rdp_remarks_logic.key_word_id as remarks_key_word_id',
                'rdp_remarks_logic.active_period_backup as remark_active_period',
                'rdp_remarks_logic.storage_period_backup as remark_storage_period',
                'rdp_remarks_logic.total_period_backup as remark_total_period',
                'rdp_remark_key_triggers.key_word as remarks_trigger_keyword',
                'rdp_remark_key_triggers.is_action_before as remarks_is_action_before',
            ])
            ->whereIn('rdp_record_series.id', $usedSeriesIds)
            ->where('rdp_record_series.is_active', true)
            ->get();

        $neededParentIds = $directSeries->pluck('parent_id')->filter()->unique()->all();

        $parentSeries = empty($neededParentIds) ? collect() : DB::table('rdp_record_series')
            ->leftJoin('rdp_retention_period', 'rdp_record_series.retention_period', '=', 'rdp_retention_period.id')
            ->leftJoin('rdp_record_series_type', 'rdp_record_series.series_type', '=', 'rdp_record_series_type.id')
            ->leftJoin($officesTable . ' as office', 'rdp_record_series.recorded_at_office', '=', 'office.office_code')
            ->leftJoin('rdp_remarks_logic', 'rdp_record_series.remarks', '=', 'rdp_remarks_logic.id')
            ->leftJoin('rdp_remark_key_triggers', 'rdp_remarks_logic.key_word_id', '=', 'rdp_remark_key_triggers.id')
            ->select([
                'rdp_record_series.*',
                'rdp_record_series_type.shorted_type',
                'rdp_retention_period.active_period',
                'rdp_retention_period.storage_period',
                'rdp_retention_period.total_period',
                'office.office_name as recorded_office_name',
                'rdp_remarks_logic.remarks_value as remarks',
                'rdp_remarks_logic.key_word_id as remarks_key_word_id',
                'rdp_remarks_logic.active_period_backup as remark_active_period',
                'rdp_remarks_logic.storage_period_backup as remark_storage_period',
                'rdp_remarks_logic.total_period_backup as remark_total_period',
                'rdp_remark_key_triggers.key_word as remarks_trigger_keyword',
                'rdp_remark_key_triggers.is_action_before as remarks_is_action_before',
            ])
            ->whereIn('rdp_record_series.id', $neededParentIds)
            ->where('rdp_record_series.is_active', true)
            ->get();

        // All roots: parent series of sub-series + direct series that are roots (parent_id IS NULL)
        $allRoots = $parentSeries->concat($directSeries->whereNull('parent_id'))->unique('id');
        $subSeriesByParent = $directSeries->whereNotNull('parent_id')->groupBy('parent_id');

        // 3. Sorting of Record Series based on which one is added first:
        // For each root, determine the earliest record ID added (under direct root or its sub-series)
        $sortedRoots = $allRoots->sortBy(function($root) use ($subSeriesByParent, $recordsBySeries) {
            $minId = PHP_INT_MAX;
            if (isset($recordsBySeries[$root->id])) {
                $minId = min($minId, $recordsBySeries[$root->id]->min('id'));
            }
            if (isset($subSeriesByParent[$root->id])) {
                foreach ($subSeriesByParent[$root->id] as $sub) {
                    if (isset($recordsBySeries[$sub->id])) {
                        $minId = min($minId, $recordsBySeries[$sub->id]->min('id'));
                    }
                }
            }
            return $minId;
        })->values();

        // 4. Assemble the Hierarchical Tree
        $tree = [];
        $totalItemsCount = 0;
        $permanentCount = 0;
        $temporaryCount = 0;

        foreach ($sortedRoots as $root) {
            $rootNode = (object)[
                'id'            => $root->id,
                'item_number'   => $root->item_number,
                'series_title'  => $root->series_title,
                'shorted_type'  => $root->shorted_type,
                'is_verified'   => $root->is_verified,
                'remarks'       => $root->remarks ?? '',
                'office_name'   => $root->recorded_office_name ?? $root->recorded_at_office,
                'sub_series'    => [],
                'direct_records'=> [],
                'has_children'  => false,
            ];

            $subs = $subSeriesByParent[$root->id] ?? collect();

            if ($subs->isNotEmpty()) {
                $rootNode->has_children = true;

                // Sort sub-series based on which one was added first
                $sortedSubs = $subs->sortBy(function($sub) use ($recordsBySeries) {
                    return isset($recordsBySeries[$sub->id]) ? $recordsBySeries[$sub->id]->min('id') : PHP_INT_MAX;
                })->values();

                foreach ($sortedSubs as $sub) {
                    $subRecs = $recordsBySeries[$sub->id] ?? collect();
                    if ($subRecs->isEmpty()) continue; // Only show if used!

                    $isPerm = (bool)($sub->is_retention_period_permanent) 
                              || strtolower(trim($sub->total_period ?? '')) === 'permanent'
                              || (empty($sub->total_period) && ((bool)($root->is_retention_period_permanent) || strtolower(trim($root->total_period ?? '')) === 'permanent'));

                    $effActive = $sub->active_period ?: ($root->active_period ?: '—');
                    $effStorage = $sub->storage_period ?: ($root->storage_period ?: '');
                    $effTotal = $sub->total_period ?: ($root->total_period ?: '—');

                    $subRemarks = $sub->remarks ?: ($root->remarks ?: '');
                    $subKeyWordId = $sub->remarks_key_word_id ?? ($root->remarks_key_word_id ?? null);
                    $subIsActionBefore = $sub->remarks_is_action_before ?? ($root->remarks_is_action_before ?? null);
                    $subRemActive = $sub->remark_active_period ?? ($root->remark_active_period ?? null);
                    $subRemStorage = $sub->remark_storage_period ?? ($root->remark_storage_period ?? null);
                    $subRemTotal = $sub->remark_total_period ?? ($root->remark_total_period ?? null);

                    $subImmunity = \App\Services\RdpRetentionService::resolveImmunity(
                        $effActive,
                        $effStorage,
                        $effTotal,
                        $isPerm,
                        $subRemarks,
                        $subKeyWordId,
                        $subIsActionBefore,
                        $subRemActive,
                        $subRemStorage,
                        $subRemTotal,
                        null
                    );

                    $compiledDates = [];
                    $compiledVols = [];
                    $compiledMediums = [];
                    $compiledRestrictions = [];
                    $compiledLocs = [];
                    $compiledFreqs = [];
                    $compiledDups = [];
                    $compiledTimes = [];
                    $compiledUtils = [];
                    $childItems = $this->processSeriesRecords(
                        $subRecs,
                        $sub->id,
                        $effTotal,
                        $effActive,
                        $effStorage,
                        $isPerm,
                        $periods,
                        $utilities,
                        $mediumsMap,
                        $duplications,
                        $compiledDates,
                        $compiledVols,
                        $compiledMediums,
                        $compiledRestrictions,
                        $compiledLocs,
                        $compiledFreqs,
                        $compiledDups,
                        $compiledTimes,
                        $compiledUtils,
                        $totalItemsCount,
                        $revisedRecordIds,
                        $dcsObsoleteDocs,
                        $subRemarks,
                        $subKeyWordId,
                        $subIsActionBefore,
                        $subRemActive,
                        $subRemStorage,
                        $subRemTotal,
                        $activeClustersByRecord
                    );

                    if (empty($childItems)) continue;

                    $activeChildItems = array_values(array_filter($childItems, fn($c) => ($c->status ?? 'active') !== 'disposed'));
                    $unlockedChildItems = array_values(array_filter($activeChildItems, fn($c) => empty($c->is_locked)));
                    $hasOnlyDisposed = !empty($childItems) && empty($activeChildItems);
                    $allRecordsLocked = !empty($activeChildItems) && empty($unlockedChildItems);
                    $selectableChildIds = [];
                    foreach ($activeChildItems as $c) {
                        if (!empty($c->is_batch)) {
                            foreach ($c->selectable_rec_ids ?? [] as $bId) {
                                $selectableChildIds[] = (string)$bId;
                            }
                        } elseif (empty($c->is_locked)) {
                            $selectableChildIds[] = (string)$c->id;
                        }
                    }
                    $selectableChildIds = array_values(array_unique($selectableChildIds));

                    if (!$hasOnlyDisposed) {
                        if ($isPerm) $permanentCount++; else $temporaryCount++;
                    }

                    $rootNode->sub_series[] = (object)[
                        'id'                     => $sub->id,
                        'series_title'           => $sub->series_title,
                        'is_verified'            => $sub->is_verified ?? false,
                        'shorted_type'           => $sub->shorted_type ?: $root->shorted_type,
                        'compiled_period'        => $hasOnlyDisposed ? '—' : $this->compilePeriodCovered($compiledDates),
                        'compiled_volume'        => $hasOnlyDisposed ? '—' : $this->compileVolume($compiledVols),
                        'compiled_medium'        => $hasOnlyDisposed ? '—' : $this->compileMedium($compiledMediums),
                        'compiled_restriction'   => $hasOnlyDisposed ? '—' : $this->compileRestriction($compiledRestrictions),
                        'compiled_location'      => $hasOnlyDisposed ? '—' : $this->compileLocation($compiledLocs),
                        'compiled_freq'          => $hasOnlyDisposed ? '—' : $this->compileFrequency($compiledFreqs),
                        'compiled_duplication'   => $hasOnlyDisposed ? '—' : $this->compileDuplication($compiledDups),
                        'compiled_time'          => $hasOnlyDisposed ? '—' : $this->compileTimeValue($compiledTimes),
                        'compiled_util'          => $hasOnlyDisposed ? '—' : $this->compileUtility($compiledUtils),
                        'active_period'          => $hasOnlyDisposed ? '—' : ($isPerm ? 'PERMANENT' : $effActive),
                        'storage_period'         => $hasOnlyDisposed ? '—' : ($isPerm ? '' : $effStorage),
                        'total_period'           => $hasOnlyDisposed ? '—' : ($isPerm ? 'PERMANENT' : $effTotal),
                        'is_permanent'           => $isPerm,
                        'remarks'                => $hasOnlyDisposed ? '—' : ($sub->remarks ?: ($root->remarks ?: '')),
                        'records'                => $childItems,
                        'record_ids'             => array_column($childItems, 'id'),
                        'selectable_record_ids'  => $selectableChildIds,
                        'active_records_count'   => count($activeChildItems),
                        'unlocked_records_count' => count($unlockedChildItems),
                        'all_records_locked'     => $allRecordsLocked,
                        'has_only_disposed'      => $hasOnlyDisposed,
                        'immunity'               => $subImmunity,
                    ];
                }

                $allSelectableInSubs = [];
                $allSubRecordsCount = 0;
                $activeSubRecordsCount = 0;
                $unlockedSubRecordsCount = 0;
                foreach ($rootNode->sub_series as $s) {
                    foreach ($s->selectable_record_ids as $sId) {
                        $allSelectableInSubs[] = $sId;
                    }
                    $allSubRecordsCount += count($s->records);
                    $activeSubRecordsCount += ($s->active_records_count ?? 0);
                    $unlockedSubRecordsCount += ($s->unlocked_records_count ?? 0);
                }
                $rootNode->selectable_record_ids  = array_values(array_unique($allSelectableInSubs));
                $rootNode->active_records_count   = $activeSubRecordsCount;
                $rootNode->unlocked_records_count = $unlockedSubRecordsCount;
                $rootNode->all_records_locked     = ($activeSubRecordsCount > 0 && $unlockedSubRecordsCount === 0);
                $rootNode->has_only_disposed      = ($allSubRecordsCount > 0 && $activeSubRecordsCount === 0);
            } else {
                // Direct records under root
                $directRecs = $recordsBySeries[$root->id] ?? collect();
                if ($directRecs->isEmpty()) continue; // Only show if used!

                $isPerm = (bool)($root->is_retention_period_permanent) || strtolower(trim($root->total_period ?? '')) === 'permanent';
                $effActive = $root->active_period ?: '—';
                $effStorage = $root->storage_period ?: '';
                $effTotal = $root->total_period ?: '—';

                $rootRemarks = $root->remarks ?? '';
                $rootKeyWordId = $root->remarks_key_word_id ?? null;
                $rootIsActionBefore = $root->remarks_is_action_before ?? null;
                $rootRemActive = $root->remark_active_period ?? null;
                $rootRemStorage = $root->remark_storage_period ?? null;
                $rootRemTotal = $root->remark_total_period ?? null;

                $rootImmunity = \App\Services\RdpRetentionService::resolveImmunity(
                    $effActive,
                    $effStorage,
                    $effTotal,
                    $isPerm,
                    $rootRemarks,
                    $rootKeyWordId,
                    $rootIsActionBefore,
                    $rootRemActive,
                    $rootRemStorage,
                    $rootRemTotal,
                    null
                );

                $compiledDates = [];
                $compiledVols = [];
                $compiledMediums = [];
                $compiledRestrictions = [];
                $compiledLocs = [];
                $compiledFreqs = [];
                $compiledDups = [];
                $compiledTimes = [];
                $compiledUtils = [];
                $childItems = $this->processSeriesRecords(
                    $directRecs,
                    $root->id,
                    $effTotal,
                    $effActive,
                    $effStorage,
                    $isPerm,
                    $periods,
                    $utilities,
                    $mediumsMap,
                    $duplications,
                    $compiledDates,
                    $compiledVols,
                    $compiledMediums,
                    $compiledRestrictions,
                    $compiledLocs,
                    $compiledFreqs,
                    $compiledDups,
                    $compiledTimes,
                    $compiledUtils,
                    $totalItemsCount,
                    $revisedRecordIds,
                    $dcsObsoleteDocs,
                    $rootRemarks,
                    $rootKeyWordId,
                    $rootIsActionBefore,
                    $rootRemActive,
                    $rootRemStorage,
                    $rootRemTotal,
                    $activeClustersByRecord
                );

                if (empty($childItems)) continue;

                $activeChildItems = array_values(array_filter($childItems, fn($c) => ($c->status ?? 'active') !== 'disposed'));
                $unlockedChildItems = array_values(array_filter($activeChildItems, fn($c) => empty($c->is_locked)));
                $hasOnlyDisposed = !empty($childItems) && empty($activeChildItems);
                $allRecordsLocked = !empty($activeChildItems) && empty($unlockedChildItems);
                $selectableChildIds = [];
                foreach ($activeChildItems as $c) {
                    if (!empty($c->is_batch)) {
                        foreach ($c->selectable_rec_ids ?? [] as $bId) {
                            $selectableChildIds[] = (string)$bId;
                        }
                    } elseif (empty($c->is_locked)) {
                        $selectableChildIds[] = (string)$c->id;
                    }
                }
                $selectableChildIds = array_values(array_unique($selectableChildIds));

                if (!$hasOnlyDisposed) {
                    if ($isPerm) $permanentCount++; else $temporaryCount++;
                }

                $rootNode->has_only_disposed      = $hasOnlyDisposed;
                $rootNode->active_records_count   = count($activeChildItems);
                $rootNode->unlocked_records_count = count($unlockedChildItems);
                $rootNode->all_records_locked     = $allRecordsLocked;
                $rootNode->selectable_record_ids  = $selectableChildIds;

                $rootNode->compiled_period      = $hasOnlyDisposed ? '—' : $this->compilePeriodCovered($compiledDates);
                $rootNode->compiled_volume      = $hasOnlyDisposed ? '—' : $this->compileVolume($compiledVols);
                $rootNode->compiled_medium      = $hasOnlyDisposed ? '—' : $this->compileMedium($compiledMediums);
                $rootNode->compiled_restriction = $hasOnlyDisposed ? '—' : $this->compileRestriction($compiledRestrictions);
                $rootNode->compiled_location    = $hasOnlyDisposed ? '—' : $this->compileLocation($compiledLocs);
                $rootNode->compiled_freq        = $hasOnlyDisposed ? '—' : $this->compileFrequency($compiledFreqs);
                $rootNode->compiled_duplication = $hasOnlyDisposed ? '—' : $this->compileDuplication($compiledDups);
                $rootNode->compiled_time        = $hasOnlyDisposed ? '—' : $this->compileTimeValue($compiledTimes);
                $rootNode->compiled_util        = $hasOnlyDisposed ? '—' : $this->compileUtility($compiledUtils);
                $rootNode->active_period        = $hasOnlyDisposed ? '—' : ($isPerm ? 'PERMANENT' : ($root->active_period ?: '—'));
                $rootNode->storage_period       = $hasOnlyDisposed ? '—' : ($isPerm ? '' : ($root->storage_period ?: ''));
                $rootNode->total_period         = $hasOnlyDisposed ? '—' : ($isPerm ? 'PERMANENT' : ($root->total_period ?: '—'));
                $rootNode->is_permanent         = $isPerm;
                $rootNode->remarks              = $hasOnlyDisposed ? '—' : ($root->remarks ?? '');
                $rootNode->direct_records       = $childItems;
                $rootNode->record_ids           = array_column($childItems, 'id');
                $rootNode->immunity             = $rootImmunity;
            }

            // Retention filter check
            if ($this->retentionFilter === 'permanent') {
                if ($rootNode->has_children) {
                    $rootNode->sub_series = array_values(array_filter($rootNode->sub_series, fn($s) => $s->is_permanent));
                    if (empty($rootNode->sub_series)) continue;
                } else {
                    if (!$rootNode->is_permanent) continue;
                }
            } elseif ($this->retentionFilter === 'temporary') {
                if ($rootNode->has_children) {
                    $rootNode->sub_series = array_values(array_filter($rootNode->sub_series, fn($s) => !$s->is_permanent));
                    if (empty($rootNode->sub_series)) continue;
                } else {
                    if ($rootNode->is_permanent) continue;
                }
            }

            // Only add root to tree if it actually has visible records
            if ($rootNode->has_children && empty($rootNode->sub_series)) {
                continue;
            }
            if (!$rootNode->has_children && empty($rootNode->direct_records)) {
                continue;
            }

            $tree[] = $rootNode;
        }

        $allSelectableRecordIds = [];
        foreach ($tree as $rNode) {
            if (!empty($rNode->selectable_record_ids)) {
                $allSelectableRecordIds = array_merge($allSelectableRecordIds, $rNode->selectable_record_ids);
            }
        }
        $allSelectableRecordIds = array_values(array_unique(array_map('strval', $allSelectableRecordIds)));

        return [
            'hierarchyTree'          => $tree,
            'allSelectableRecordIds' => $allSelectableRecordIds,
            'officesList'            => $officesList,
            'totalItemsCount'  => $totalItemsCount,
            'permanentCount'   => $permanentCount,
            'temporaryCount'   => $temporaryCount,
            'userOfficeCode'   => $userOfficeCode,
            'userOfficeName'   => $userOfficeName,
            'isSadm'           => $isSadm,
            'hasRecordClearance' => $hasRecordClearance,
            'mediaList'        => DB::table('rdp_recorded_value')->orderBy('medium_name', 'asc')->get(),
            'restrictionsList' => DB::table('rdp_restriction_type')->orderBy('restriction_value', 'asc')->get(),
            'frequenciesList'  => DB::table('rdp_frequence_use')->orderBy('freq_type', 'asc')->get(),
            'timeValuesList'   => DB::table('rdp_time_value')->orderBy('char_value', 'asc')->get(),
            'utilityValuesList'=> DB::table('rdp_utility_medium')->orderBy('utility_name', 'asc')->get(),
            'cleanVal'         => function($val) {
                if ($val === null) return '';
                $str = trim((string)$val);
                if ($str === '—' || $str === '-' || $str === 'N/A' || $str === 'None' || $str === 'null') {
                    return '';
                }
                return $str;
            },
        ];
    }
};
?>

@push('styles')
    @vite(['resources/css/admin/console.css'])
@endpush

<div class="nap-page-container" 
     x-data="{
        printModalOpen: @entangle('showPrintModal'),
        selectedIds: @entangle('selectedIds'),
        allSelectableIds: @js($allSelectableRecordIds ?? []),
        collapsedSubjects: {},
        allSubjectsCollapsed: false,
        collapsedRoots: {},
        allRootsCollapsed: false,
        collapsedBatches: {},

        isSelected(id) {
            return this.selectedIds.includes(String(id));
        },
        toggleRecord(id) {
            if (!id) return;
            const strId = String(id);
            if (this.selectedIds.includes(strId)) {
                this.selectedIds = this.selectedIds.filter(i => i !== strId);
            } else {
                this.selectedIds = [...this.selectedIds, strId];
            }
            if (this.$wire) {
                this.$wire.set('selectedIds', this.selectedIds, false);
            }
        },
        isSeriesSelected(childIds) {
            if (!childIds || !childIds.length) return false;
            const strIds = childIds.map(String);
            return strIds.every(id => this.selectedIds.includes(id));
        },
        toggleSeries(childIds) {
            if (!childIds || !childIds.length) return;
            const strIds = childIds.map(String);
            const allIn = strIds.every(id => this.selectedIds.includes(id));
            if (allIn) {
                this.selectedIds = this.selectedIds.filter(id => !strIds.includes(id));
            } else {
                const set = new Set([...this.selectedIds, ...strIds]);
                this.selectedIds = Array.from(set);
            }
            if (this.$wire) {
                this.$wire.set('selectedIds', this.selectedIds, false);
            }
        },
        isAllSelected() {
            if (!this.allSelectableIds || !this.allSelectableIds.length) return false;
            return this.allSelectableIds.every(id => this.selectedIds.includes(id));
        },
        toggleSelectAll() {
            if (this.isAllSelected()) {
                this.selectedIds = [];
            } else {
                this.selectedIds = [...this.allSelectableIds];
            }
            if (this.$wire) {
                this.$wire.set('selectedIds', this.selectedIds, false);
            }
        },
        clearSelection() {
            this.selectedIds = [];
            if (this.$wire) {
                this.$wire.set('selectedIds', [], false);
            }
        },
        openPrintModal() {
            this.printModalOpen = true;
            if (this.$wire) {
                this.$wire.call('openPrintModal', this.selectedIds);
            }
        },
        closePrintModal() {
            this.printModalOpen = false;
            if (this.$wire) {
                this.$wire.call('closePrintModal');
            }
        },
        toggleSubjects(key) {
            this.collapsedSubjects[key] = !this.isSubjectsCollapsed(key);
        },
        isSubjectsCollapsed(key) {
            if (this.$wire?.search && this.$wire.search.trim().length > 0) return false;
            if (this.collapsedSubjects[key] !== undefined) return this.collapsedSubjects[key];
            return this.allSubjectsCollapsed;
        },
        toggleRoot(key) {
            this.collapsedRoots[key] = !this.isRootCollapsed(key);
        },
        isRootCollapsed(key) {
            if (this.$wire?.search && this.$wire.search.trim().length > 0) return false;
            if (this.collapsedRoots[key] !== undefined) return this.collapsedRoots[key];
            return this.allRootsCollapsed;
        },
        toggleBatch(key) {
            this.collapsedBatches[key] = !this.isBatchCollapsed(key);
        },
        isBatchCollapsed(key) {
            if (this.$wire?.search && this.$wire.search.trim().length > 0) return false;
            if (this.collapsedBatches[key] !== undefined) return this.collapsedBatches[key];
            return false;
        },
        collapseAll() {
            this.allSubjectsCollapsed = true;
            this.allRootsCollapsed = false;
            this.collapsedSubjects = {};
            this.collapsedRoots = {};
            this.collapsedBatches = {};
        },
        expandAll() {
            this.allSubjectsCollapsed = false;
            this.allRootsCollapsed = false;
            this.collapsedSubjects = {};
            this.collapsedRoots = {};
            this.collapsedBatches = {};
        }
     }"
     style="padding: 24px; min-height: 100vh; font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;">
    <style>
        .nap-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.04); margin-bottom: 24px; }
        .nap-table { width: 100%; border-collapse: collapse; font-size: 13px; text-align: left; border: 1px solid #000; }
        .nap-table th { background: #f8fafc; padding: 10px 12px; font-weight: 700; color: #475569; border: 1px solid #000; font-size: 11.5px; text-transform: uppercase; letter-spacing: 0.5px; }
        .nap-table td { padding: 9px 12px; border: 1px solid #000; vertical-align: middle; color: #0f172a; }
        .nap-btn { padding: 8px 16px; border-radius: 8px; font-weight: 700; font-size: 13px; cursor: pointer; border: none; transition: all 0.2s; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; }
        .nap-btn-primary { background: #2563eb; color: #ffffff; }
        .nap-btn-primary:hover { background: #1d4ed8; }
        .nap-btn-secondary { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
        .nap-btn-secondary:hover { background: #e2e8f0; }

        .nap-page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 16px; }
        .nap-page-title { font-size: 22px; font-weight: 800; color: #0f172a; margin: 0; }
        .nap-page-subtitle { font-size: 13.5px; color: #64748b; margin: 4px 0 0 0; }

        .nap-stat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 24px; }
        .nap-stat-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 18px; box-shadow: 0 2px 8px rgba(0,0,0,0.04); display: flex; align-items: center; gap: 16px; }
        .nap-stat-icon { width: 44px; height: 44px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px; font-weight: 800; }
        .nap-stat-icon-blue { background: #eff6ff; color: #2563eb; }
        .nap-stat-icon-green { background: #f0fdf4; color: #16a34a; }
        .nap-stat-icon-orange { background: #fff7ed; color: #ea580c; }
        .nap-stat-value { font-size: 22px; font-weight: 800; color: #0f172a; }
        .nap-stat-label { font-size: 12.5px; font-weight: 600; color: #64748b; }

        .nap-input { padding: 9px 14px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 13px; outline: none; background: #ffffff; color: #0f172a; }
        .nap-search-input { min-width: 280px; }
        .nap-select-input { font-weight: 600; }

        .nap-form-control {
            width: 100%;
            height: 40px;
            padding: 8px 12px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            font-size: 13px;
            font-family: inherit;
            outline: none;
            box-sizing: border-box;
            background: #ffffff;
            color: #0f172a;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .nap-form-control:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }
        .nap-form-control:disabled,
        .nap-form-control[readonly] {
            background-color: #f8fafc !important;
            border-color: #e2e8f0 !important;
            color: #64748b !important;
            cursor: not-allowed !important;
        }
        textarea.nap-form-control {
            height: auto;
            min-height: 60px;
            resize: vertical;
        }
        select.nap-form-control {
            appearance: none;
            background-image: url("data:image/svg+xml,%3csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 20 20'%3e%3cpath stroke='%236b7280' stroke-linecap='round' stroke-linejoin='round' stroke-width='1.5' d='M6 8l4 4 4-4'/%3e%3c/svg%3e");
            background-position: right 0.6rem center;
            background-repeat: no-repeat;
            background-size: 1.5em 1.5em;
            padding-right: 2.2rem;
        }

        /* Row styles */
        .root-series-row { background: #f8fafc; font-weight: 800; border-top: 2px solid #000 !important; border-bottom: 2px solid #000 !important; }
        .sub-series-row { background: #ffffff; font-weight: 700; border-bottom: 1px solid #000; }
        .record-item-row { background: #fafafa; font-size: 12.5px; transition: background 0.15s; }
        .record-item-row:hover { background: #f1f5f9; }
        .record-item-row.is-selected { background: #eff6ff !important; }

        /* Darkened Footprint for Disposed & Revised Records */
        .record-item-row.is-disposed,
        .record-sub-period-row.is-disposed {
            background: #94a3b8 !important;
        }
        .record-item-row.is-disposed td,
        .record-sub-period-row.is-disposed td {
            color: #0f172a !important;
            font-weight: 500;
            border-color: #000 !important;
        }

        /* Selection column always retains clean white background & uniform border */
        .record-item-row.is-disposed td:first-child,
        .record-sub-period-row.is-disposed td:first-child,
        .record-item-row.is-revised td:first-child,
        .record-sub-period-row.is-revised td:first-child {
            background: #ffffff !important;
            border-color: #000 !important;
        }

        .nap-badge-disposed {
            display: inline-flex;
            align-items: center;
            font-size: 10px;
            font-weight: 700;
            background: rgba(15, 23, 42, 0.14);
            color: #0f172a;
            padding: 1px 7px;
            border-radius: 4px;
            border: 1px solid rgba(15, 23, 42, 0.25);
            margin-left: 6px;
            letter-spacing: 0.02em;
        }

        .record-item-row.is-revised,
        .record-sub-period-row.is-revised {
            background: #ffedd5 !important;
        }
        .record-item-row.is-revised td,
        .record-sub-period-row.is-revised td {
            color: #9a3412 !important;
            border-color: #000 !important;
        }
        .record-item-row.is-revised:hover,
        .record-sub-period-row.is-revised:hover {
            background: #fed7aa !important;
        }

        .nap-btn-disposed {
            background: #334155 !important;
            color: #ffffff !important;
            border: 1px solid #1e293b !important;
        }
        .nap-btn-disposed:hover {
            background: #1e293b !important;
        }

        .nap-btn-revised {
            background: #c2410c !important;
            color: #ffffff !important;
            border: 1px solid #9a3412 !important;
        }
        .nap-btn-revised:hover {
            background: #9a3412 !important;
        }

        .corner-symbol { font-family: ui-monospace, SFMono-Regular, monospace; font-size: 14px; color: #2563eb; font-weight: 900; margin-right: 6px; }
        .nap-unverified-text { color: #dc2626 !important; }
        [data-theme="dark"] .nap-unverified-text { color: #f87171 !important; }
        .nap-chevron-btn {
            background: transparent;
            border: none;
            padding: 2px;
            border-radius: 4px;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #64748b;
            transition: transform 0.2s ease, background-color 0.15s ease, color 0.15s ease;
            width: 20px;
            height: 20px;
        }
        .nap-chevron-btn:hover {
            background: #e2e8f0;
            color: #1e293b;
        }

        /* Print Modal & Sheet Styles */
        .modal-overlay { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.65); backdrop-filter: blur(4px); z-index: 9999; display: flex; align-items: center; justify-content: center; padding: 16px; box-sizing: border-box; }
        .modal-content { background: #94a3b8; width: 100%; max-width: min(1440px, 100%); height: 100%; max-height: 100%; border-radius: 14px; overflow-y: auto; box-shadow: 0 20px 40px rgba(0,0,0,0.3); padding: 20px 24px; box-sizing: border-box; display: flex; flex-direction: column; gap: 16px; }
        .modal-dialog { background: #ffffff; width: 100%; max-width: 600px; border-radius: 14px; box-shadow: 0 20px 40px rgba(0,0,0,0.2); padding: 24px; }

        .print-sheet {
            width: 100%;
            background: #ffffff;
            box-shadow: 0 10px 25px rgba(0,0,0,0.15);
            padding: 24px 28px;
            box-sizing: border-box;
            color: #000000;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 8.5px;
            margin-bottom: 24px;
        }

        .print-table {
            width: 100%;
            border-collapse: collapse;
            border: 2px solid #000000;
            font-size: 8px;
            margin-top: 0;
            background: #ffffff;
        }

        .print-table th {
            border: 1px solid #000000;
            padding: 4px 2px;
            background: #ffffff;
            text-align: center;
            font-weight: bold;
            font-size: 7px;
            vertical-align: middle;
            color: #000000;
        }

        .print-table td {
            border-left: 1px solid #000000;
            border-right: 1px solid #000000;
            border-top: none;
            border-bottom: none;
            padding: 3px 4px;
            vertical-align: top;
            font-size: 7px;
            color: #000000;
            background: #ffffff;
        }

        @media print {
            body { background: #ffffff !important; margin: 0 !important; padding: 0 !important; }
            header, #navigation, .navigation, nav, .top-nav-tabs-wrapper, .dcs-top-tabs-host, .messify-floating-widget, .rms-scanner-fab-wrap, .rms-patch-fab-wrap, .rms-side-alert-stack, .no-print, .nap-page-header, .nap-stat-grid, .nap-card, footer { display: none !important; }
            section, #article-container, .article-container { width: 100% !important; max-width: 100% !important; height: auto !important; margin: 0 !important; padding: 0 !important; overflow: visible !important; display: block !important; }
            .modal-overlay { position: static !important; background: none !important; padding: 0 !important; display: block !important; }
            .modal-content { background: none !important; width: 100% !important; max-width: 100% !important; height: auto !important; max-height: none !important; padding: 0 !important; box-shadow: none !important; overflow: visible !important; }
            .print-sheet { box-shadow: none !important; padding: 0 !important; width: 100% !important; max-width: 100% !important; margin-bottom: 0 !important; page-break-after: always; break-after: page; }
            .print-sheet:last-child { page-break-after: auto; break-after: auto; }
            @page { size: legal landscape; margin: 0.4in; }
        }

        [data-theme="dark"] .nap-page-title { color: #f8fafc !important; }
        [data-theme="dark"] .nap-page-subtitle { color: #94a3b8 !important; }
        [data-theme="dark"] .nap-card {
            background: #131c2e !important;
            border-color: #1e293b !important;
            color: #cbd5e1 !important;
            box-shadow: none !important;
        }
        [data-theme="dark"] .nap-input,
        [data-theme="dark"] .nap-form-control {
            background: #0f172a !important;
            border-color: #334155 !important;
            color: #f8fafc !important;
        }
        [data-theme="dark"] .nap-btn-secondary {
            background: #1e293b !important;
            color: #e2e8f0 !important;
            border-color: #334155 !important;
        }
        [data-theme="dark"] .nap-table th {
            background: #0f172a !important;
            color: #cbd5e1 !important;
            border-color: #1e293b !important;
        }
        [data-theme="dark"] .nap-table td {
            background: #131c2e !important;
            color: #e2e8f0 !important;
            border-color: #1e293b !important;
        }
        [data-theme="dark"] .nap-table tr:hover td {
            background: #1e293b !important;
        }
    </style>

    <!-- Header Section -->
    <div class="nap-page-header">
        <div>
            <h1 class="nap-page-title">NAP Form 1: Records Inventory and Appraisal</h1>
            <p class="nap-page-subtitle">Hierarchical inventory appraisal matrix and disposition schedule for National Archives of the Philippines.</p>
        </div>
        @php
            $canGenerateReports = (bool)(auth()->user()?->permissions?->is_sadm ?? false) 
                || (bool)(auth()->user()?->permissions?->can_rdp_generate_reports ?? true);
        @endphp
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <button type="button" 
                    @if(!$canGenerateReports)
                        disabled
                        style="background: #ffffff; border: 1px solid #cbd5e1; color: #94a3b8; box-shadow: 0 1px 2px rgba(0,0,0,0.05); display: inline-flex; align-items: center; gap: 6px; opacity: 0.5; cursor: not-allowed;"
                        title="You do not have clearance to generate or print NAP Form 1."
                    @else
                        @click="openPrintModal()" 
                        class="nap-btn nap-btn-secondary"
                        style="background: #ffffff; border: 1px solid #cbd5e1; color: #0f172a; box-shadow: 0 1px 2px rgba(0,0,0,0.05); display: inline-flex; align-items: center; gap: 6px;"
                    @endif>
                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                <span>Print Preview</span>
                <span x-show="selectedIds.length > 0" x-text="'(' + selectedIds.length + ')'"></span>
            </button>
            <button type="button" 
                    @if(!$canGenerateReports)
                        disabled
                        class="nap-btn nap-btn-primary" 
                        style="opacity: 0.5; cursor: not-allowed;"
                        title="You do not have clearance to generate or print NAP Form 1."
                    @else
                        wire:click="openClusterModal" 
                        class="nap-btn nap-btn-primary" 
                        :disabled="selectedIds.length === 0" 
                        :style="selectedIds.length === 0 ? 'opacity: 0.5; cursor: not-allowed;' : ''"
                    @endif>
                Create Form (<span x-text="selectedIds.length"></span>)
            </button>
        </div>
    </div>

    <!-- Alert Messages -->
    @if($successMessage)
        <div style="background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; font-size: 13px; display: flex; justify-content: space-between; align-items: center;">
            <span>{{ $successMessage }}</span>
            <button type="button" wire:click="$set('successMessage', '')" style="background:none;border:none;cursor:pointer;color:#065f46;font-size:16px;">&times;</button>
        </div>
    @endif

    @if($errorMessage)
        <div style="background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; padding: 12px 16px; border-radius: 8px; margin-bottom: 20px; font-size: 13px; display: flex; justify-content: space-between; align-items: center;">
            <span>{{ $errorMessage }}</span>
            <button type="button" wire:click="$set('errorMessage', '')" style="background:none;border:none;cursor:pointer;color:#991b1b;font-size:16px;">&times;</button>
        </div>
    @endif

    <!-- Filters & Table Card -->
    <div class="nap-card">
        <div style="display: flex; gap: 12px; align-items: center; justify-content: space-between; flex-wrap: wrap; margin-bottom: 20px;">
            <div style="display: flex; gap: 12px; flex-wrap: wrap; flex: 1; align-items: center;">
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search subject, volume, location..." class="nap-input nap-search-input">
                
                <select wire:model.live="retentionFilter" class="nap-input nap-select-input">
                    <option value="">All Retention Types</option>
                    <option value="permanent">Permanent Retention</option>
                    <option value="temporary">Temporary Retention</option>
                </select>

                @if($isSadm)
                    <select wire:model.live="officeFilter" class="nap-input nap-select-input">
                        <option value="">All Offices</option>
                        @foreach($officesList as $off)
                            <option value="{{ $off->office_code }}">{{ $off->office_name }} ({{ $off->office_code }})</option>
                        @endforeach
                    </select>
                @else
                    <div style="display: flex; align-items: center; gap: 8px; padding: 8px 14px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 13px; font-weight: 700; color: #1e293b;">
                        <span style="color: #2563eb; display: inline-flex; align-items: center;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="2" width="16" height="20" rx="2" ry="2"></rect><path d="M9 22v-4h6v4"></path><path d="M8 6h.01"></path><path d="M16 6h.01"></path><path d="M8 10h.01"></path><path d="M16 10h.01"></path><path d="M8 14h.01"></path><path d="M16 14h.01"></path></svg>
                        </span>
                        <span>Office: {{ $userOfficeCode ?? 'N/A' }}</span>
                    </div>
                @endif

                <template x-if="selectedIds.length > 0 || {{ ($search || $retentionFilter || ($isSadm && !empty($officeFilter) && $officeFilter !== $userOfficeCode)) ? 'true' : 'false' }}">
                    <button type="button" @click="clearSelection()" wire:click="clearFilters" class="nap-btn nap-btn-secondary">
                        Reset Filters
                    </button>
                </template>

                <div style="display: inline-flex; gap: 8px; align-items: center; margin-left: 4px;">
                    <button type="button" @click="expandAll()" class="nap-btn nap-btn-secondary" style="padding: 7px 12px; font-size: 12px;" title="Expand all series to show subjects">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="6 9 12 15 18 9"></polyline>
                        </svg>
                        Expand All
                    </button>
                    <button type="button" @click="collapseAll()" class="nap-btn nap-btn-secondary" style="padding: 7px 12px; font-size: 12px;" title="Collapse all series to show only compilation totals">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="transform: rotate(-90deg);">
                            <polyline points="6 9 12 15 18 9"></polyline>
                        </svg>
                        Collapse All
                    </button>
                </div>
            </div>

            <div x-show="selectedIds.length > 0" x-cloak style="font-size: 13px; font-weight: 700; color: #2563eb;">
                <span x-text="selectedIds.length"></span> records selected
            </div>
        </div>

        <!-- MAIN HIERARCHICAL NAP FORM 1 TABLE -->
        <div style="overflow-x: auto;">
            <table class="nap-table">
                <thead>
                    <tr>
                        <th rowspan="2" style="width: 56px; text-align: center; padding: 8px 4px;">
                            <div style="display: inline-flex; align-items: center; justify-content: center; gap: 4px;">
                                <input type="checkbox" 
                                       :checked="isAllSelected()" 
                                       @change="toggleSelectAll()" 
                                       style="width: 15px; height: 15px; cursor: pointer; accent-color: #2563eb;" 
                                       title="Select / Deselect All">
                                <span style="width: 20px; height: 20px; display: inline-block;"></span>
                            </div>
                        </th>
                        <th rowspan="2" style="min-width: 220px;">RECORD SERIES TITLE & DESCRIPTION</th>
                        <th rowspan="2" style="width: 120px; text-align: center;">PERIOD COVERED</th>
                        <th rowspan="2" style="width: 90px; text-align: center;">VOLUME</th>
                        <th rowspan="2" style="width: 85px; text-align: center;">MEDIUM</th>
                        <th rowspan="2" style="width: 95px; text-align: center;">RESTRICTIONS</th>
                        <th rowspan="2" style="width: 100px; text-align: center;">LOCATION</th>
                        <th rowspan="2" style="width: 85px; text-align: center;">FREQ. OF USE</th>
                        <th rowspan="2" style="width: 90px; text-align: center;">DUPLICATION</th>
                        <th rowspan="2" style="width: 50px; text-align: center;">TIME</th>
                        <th rowspan="2" style="width: 65px; text-align: center;">UTIL</th>
                        <th colspan="3" style="text-align: center; border-bottom: 1px solid #000;">RETENTION PERIOD</th>
                        <th rowspan="2" style="width: 130px; text-align: left;">DISPOSITION PROVISION</th>
                        <th rowspan="2" style="width: 80px; text-align: right;">ACTION</th>
                    </tr>
                    <tr>
                        <th style="width: 65px; text-align: center; padding: 6px 4px; font-size: 11px;">ACTIVE</th>
                        <th style="width: 65px; text-align: center; padding: 6px 4px; font-size: 11px;">STORAGE</th>
                        <th style="width: 65px; text-align: center; padding: 6px 4px; font-size: 11px;">TOTAL</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($hierarchyTree as $root)
                        <!-- ROOT SERIES ROW -->
                        <tr class="root-series-row">
                            <td style="text-align: center; padding: 6px 4px; white-space: nowrap;">
                                <div style="display: inline-flex; align-items: center; justify-content: center; gap: 4px;">
                                    @if(!$root->has_children)
                                        @if(!empty($root->selectable_record_ids))
                                            @php
                                                $strIds = array_values(array_map('strval', $root->selectable_record_ids));
                                            @endphp
                                            <input type="checkbox" 
                                                   :checked="isSeriesSelected(@js($strIds))" 
                                                   @click.stop="toggleSeries(@js($strIds))" 
                                                   style="width: 15px; height: 15px; cursor: pointer; accent-color: #2563eb;" 
                                                   title="Select record series">
                                        @else
                                            <span style="width: 15px; display: inline-block;"></span>
                                        @endif
                                    @elseif($root->has_children)
                                        @if(!empty($root->selectable_record_ids))
                                            @php
                                                $strRootIds = array_values(array_map('strval', $root->selectable_record_ids));
                                            @endphp
                                            <input type="checkbox" 
                                                   :checked="isSeriesSelected(@js($strRootIds))" 
                                                   @click.stop="toggleSeries(@js($strRootIds))" 
                                                   style="width: 15px; height: 15px; cursor: pointer; accent-color: #2563eb;" 
                                                   title="Select record series group">
                                        @else
                                            <span style="width: 15px; display: inline-block;"></span>
                                        @endif
                                    @else
                                        <span style="width: 15px; display: inline-block;"></span>
                                    @endif

                                    @if(!$root->has_children)
                                        @if(count($root->direct_records) > 0)
                                            <button type="button" 
                                                    @click.stop="toggleSubjects('root-{{ $root->id }}')" 
                                                    class="nap-chevron-btn"
                                                    :style="isSubjectsCollapsed('root-{{ $root->id }}') ? 'transform: rotate(-90deg);' : 'transform: rotate(0deg);'"
                                                    title="Toggle subjects">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                    <polyline points="6 9 12 15 18 9"></polyline>
                                                </svg>
                                            </button>
                                        @else
                                            <span style="width: 20px; height: 20px; display: inline-block;"></span>
                                        @endif
                                    @else
                                        <button type="button" 
                                                @click.stop="toggleRoot('root-{{ $root->id }}')" 
                                                class="nap-chevron-btn"
                                                :style="isRootCollapsed('root-{{ $root->id }}') ? 'transform: rotate(-90deg);' : 'transform: rotate(0deg);'"
                                                title="Toggle sub-series group">
                                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                <polyline points="6 9 12 15 18 9"></polyline>
                                            </svg>
                                        </button>
                                    @endif
                                </div>
                            </td>
                            @php
                                $isRootUnverified = !(bool)($root->is_verified ?? false);
                            @endphp
                            <td style="font-weight: 800; font-size: 13.5px; color: {{ $isRootUnverified ? '#dc2626' : '#0f172a' }}; letter-spacing: 0.3px;">
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    @if(!$root->has_children)
                                        <span class="{{ $isRootUnverified ? 'nap-unverified-text' : '' }}" @click="toggleSubjects('root-{{ $root->id }}')" style="cursor: pointer; {{ $isRootUnverified ? 'color: #dc2626;' : '' }}" title="Click to hide/unhide subjects">{{ $root->series_title }}</span>
                                        @if(($root->active_records_count ?? 0) > 0)
                                            @if(!empty($root->all_records_locked))
                                                <span style="font-size: 11px; font-weight: 600; color: #64748b;" title="All records packaged">({{ $root->active_records_count }} packaged)</span>
                                            @elseif(($root->unlocked_records_count ?? 0) < $root->active_records_count)
                                                <span style="font-size: 11px; font-weight: 600; color: #0284c7;" title="{{ $root->unlocked_records_count }} of {{ $root->active_records_count }} available">({{ $root->unlocked_records_count }}/{{ $root->active_records_count }} available)</span>
                                            @else
                                                <span style="font-size: 11px; font-weight: 600; color: #64748b;">({{ $root->active_records_count }})</span>
                                            @endif
                                        @endif
                                    @else
                                        <span class="{{ $isRootUnverified ? 'nap-unverified-text' : '' }}" @click="toggleRoot('root-{{ $root->id }}')" style="cursor: pointer; {{ $isRootUnverified ? 'color: #dc2626;' : '' }}" title="Click to hide/unhide group">{{ $root->series_title }}</span>
                                        @php
                                            $activeSubsCount = count(array_filter($root->sub_series, fn($s) => !($s->has_only_disposed ?? false)));
                                        @endphp
                                        @if($activeSubsCount > 0)
                                            @if(!empty($root->all_records_locked))
                                                <span style="font-size: 11px; font-weight: 600; color: #64748b;" title="All records packaged">({{ $activeSubsCount }} sub, packaged)</span>
                                            @elseif(($root->unlocked_records_count ?? 0) < ($root->active_records_count ?? 0))
                                                <span style="font-size: 11px; font-weight: 600; color: #0284c7;" title="{{ $root->unlocked_records_count }} of {{ $root->active_records_count }} available">({{ $activeSubsCount }} sub, {{ $root->unlocked_records_count }} available)</span>
                                            @else
                                                <span style="font-size: 11px; font-weight: 600; color: #64748b;">({{ $activeSubsCount }} sub)</span>
                                            @endif
                                        @endif
                                    @endif
                                    @if($root->shorted_type)
                                        <span style="font-size: 11px; padding: 1px 6px; border-radius: 4px; background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; font-weight: 700;">
                                            {{ $root->shorted_type }}
                                        </span>
                                    @endif
                                </div>
                            </td>
                            @if(!$root->has_children)
                                <!-- Direct compilation on root row if no sub-series -->
                                <td style="text-align: center; font-weight: 600; color: #334155; font-size: 12px;">{{ $root->compiled_period }}</td>
                                <td style="text-align: center; font-weight: 600; color: #334155; font-size: 12px;">{{ $root->compiled_volume }}</td>
                                <td style="text-align: center; font-size: 12px; color: #334155;">{{ $root->compiled_medium }}</td>
                                <td style="text-align: center; font-size: 12px; color: #334155;">{{ $root->compiled_restriction }}</td>
                                <td style="text-align: center; font-weight: 600; color: #334155; font-size: 12px;">{{ $root->compiled_location }}</td>
                                <td style="text-align: center; font-size: 12px; color: #334155;">{{ $root->compiled_freq }}</td>
                                <td style="text-align: center; font-size: 12px; color: #334155;">{{ $root->compiled_duplication }}</td>
                                <td style="text-align: center; font-weight: 800; color: #1e40af;">{{ $root->compiled_time }}</td>
                                <td style="text-align: center; font-weight: 700; color: #334155; font-size: 11.5px;">{{ $root->compiled_util }}</td>
                                @if($root->has_only_disposed ?? false)
                                    <td style="text-align: center; font-size: 12px; font-weight: 600; color: #94a3b8;">—</td>
                                    <td style="text-align: center; font-size: 12px; font-weight: 600; color: #94a3b8;">—</td>
                                    <td style="text-align: center; font-size: 12px; font-weight: 800; color: #94a3b8;">—</td>
                                @elseif(!empty($root->immunity) && $root->immunity->uses_remark_retention)
                                    <td style="text-align: center;">
                                        <div style="color: #94a3b8; font-weight: 500; font-size: 11.5px;">{{ $root->immunity->original_active ?: '—' }}</div>
                                        @if(!empty($root->immunity->remark_active))
                                            <div style="font-size: 10px; font-weight: 700; background: #e0f2fe; color: #0369a1; padding: 1.5px 6px; border-radius: 4px; border: 1px solid #bae6fd; margin-top: 2px; display: inline-block; white-space: nowrap;">{{ $root->immunity->remark_active }}</div>
                                        @endif
                                    </td>
                                    <td style="text-align: center;">
                                        <div style="color: #94a3b8; font-weight: 500; font-size: 11.5px;">{{ $root->immunity->original_storage ?: '—' }}</div>
                                        @if(!empty($root->immunity->remark_storage))
                                            <div style="font-size: 10px; font-weight: 700; background: #e0f2fe; color: #0369a1; padding: 1.5px 6px; border-radius: 4px; border: 1px solid #bae6fd; margin-top: 2px; display: inline-block; white-space: nowrap;">{{ $root->immunity->remark_storage }}</div>
                                        @endif
                                    </td>
                                    <td style="text-align: center; font-weight: 800;">
                                        <div style="color: #94a3b8; font-weight: 500; font-size: 11.5px;">{{ $root->immunity->original_is_perm ? 'PERMANENT' : ($root->immunity->original_total ?: '—') }}</div>
                                        @if(!empty($root->immunity->remark_total))
                                            <div style="font-size: 10px; font-weight: 700; background: #e0f2fe; color: #0369a1; padding: 1.5px 6px; border-radius: 4px; border: 1px solid #bae6fd; margin-top: 2px; display: inline-block; white-space: nowrap;">{{ $root->immunity->remark_total }}</div>
                                        @endif
                                    </td>
                                @elseif($root->is_permanent)
                                    <td colspan="3" style="text-align: center; font-weight: 800; color: #dc2626; background: #fef2f2;">PERMANENT</td>
                                @else
                                    <td style="text-align: center; font-size: 12px; font-weight: 600;">{{ $root->active_period }}</td>
                                    <td style="text-align: center; font-size: 12px; font-weight: 600;">{{ $root->storage_period ?: '—' }}</td>
                                    <td style="text-align: center; font-size: 12px; font-weight: 800;">{{ $root->total_period }}</td>
                                @endif
                                <td style="font-size: 12px; color: #334155;">{{ $root->remarks ?: '—' }}</td>
                            @else
                                <!-- Blank summary columns for parent header row when children exist -->
                                <td colspan="13" style="background: #f8fafc;"></td>
                            @endif
                            <td style="text-align: right; white-space: nowrap;">
                                <span style="color: #94a3b8; font-size: 11px;">—</span>
                            </td>
                        </tr>

                        <!-- SUB-SERIES ROWS (IF ANY) -->
                        @if($root->has_children)
                            @foreach($root->sub_series as $sub)
                                <tr class="sub-series-row" x-show="!isRootCollapsed('root-{{ $root->id }}')">
                                    <td style="text-align: center; padding: 6px 4px; white-space: nowrap;">
                                        <div style="display: inline-flex; align-items: center; justify-content: center; gap: 4px;">
                                            @if(!empty($sub->selectable_record_ids))
                                                @php
                                                    $strIds = array_values(array_map('strval', $sub->selectable_record_ids));
                                                @endphp
                                                <input type="checkbox" 
                                                       :checked="isSeriesSelected(@js($strIds))" 
                                                       @click.stop="toggleSeries(@js($strIds))" 
                                                       style="width: 15px; height: 15px; cursor: pointer; accent-color: #2563eb;" 
                                                       title="Select sub-series">
                                            @else
                                                <span style="width: 15px; display: inline-block;"></span>
                                            @endif

                                            @if(count($sub->records) > 0)
                                                <button type="button" 
                                                        @click.stop="toggleSubjects('sub-{{ $sub->id }}')" 
                                                        class="nap-chevron-btn"
                                                        :style="isSubjectsCollapsed('sub-{{ $sub->id }}') ? 'transform: rotate(-90deg);' : 'transform: rotate(0deg);'"
                                                        title="Toggle subjects">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                        <polyline points="6 9 12 15 18 9"></polyline>
                                                    </svg>
                                                </button>
                                            @else
                                                <span style="width: 20px; height: 20px; display: inline-block;"></span>
                                            @endif
                                        </div>
                                    </td>
                                    @php
                                        $isSubUnverified = !(bool)($sub->is_verified ?? false);
                                    @endphp
                                    <td style="padding-left: 20px; font-weight: 700; color: {{ $isSubUnverified ? '#dc2626' : '#0f172a' }};">
                                        <div style="display: flex; align-items: center; gap: 6px;">
                                            <span class="corner-symbol {{ $isSubUnverified ? 'nap-unverified-text' : '' }}">└</span>
                                            <span class="{{ $isSubUnverified ? 'nap-unverified-text' : '' }}" @click="toggleSubjects('sub-{{ $sub->id }}')" style="cursor: pointer; {{ $isSubUnverified ? 'color: #dc2626;' : '' }}" title="Click to hide/unhide subjects">{{ $sub->series_title }}</span>
                                            @if(($sub->active_records_count ?? 0) > 0)
                                                @if(!empty($sub->all_records_locked))
                                                    <span style="font-size: 11px; font-weight: 600; color: #64748b;" title="All records packaged">({{ $sub->active_records_count }} packaged)</span>
                                                @elseif(($sub->unlocked_records_count ?? 0) < $sub->active_records_count)
                                                    <span style="font-size: 11px; font-weight: 600; color: #0284c7;" title="{{ $sub->unlocked_records_count }} of {{ $sub->active_records_count }} available">({{ $sub->unlocked_records_count }}/{{ $sub->active_records_count }} available)</span>
                                                @else
                                                    <span style="font-size: 11px; font-weight: 600; color: #64748b;">({{ $sub->active_records_count }})</span>
                                                @endif
                                            @endif
                                        </div>
                                    </td>
                                    <td style="text-align: center; font-weight: 600; color: #1e293b; font-size: 12px;">{{ $sub->compiled_period }}</td>
                                    <td style="text-align: center; font-weight: 600; color: #1e293b; font-size: 12px;">{{ $sub->compiled_volume }}</td>
                                    <td style="text-align: center; font-size: 12px; color: #1e293b;">{{ $sub->compiled_medium }}</td>
                                    <td style="text-align: center; font-size: 12px; color: #1e293b;">{{ $sub->compiled_restriction }}</td>
                                    <td style="text-align: center; font-weight: 600; color: #1e293b; font-size: 12px;">{{ $sub->compiled_location }}</td>
                                    <td style="text-align: center; font-size: 12px; color: #1e293b;">{{ $sub->compiled_freq }}</td>
                                    <td style="text-align: center; font-size: 12px; color: #1e293b;">{{ $sub->compiled_duplication }}</td>
                                    <td style="text-align: center; font-weight: 800; color: #1e40af;">{{ $sub->compiled_time }}</td>
                                    <td style="text-align: center; font-weight: 700; color: #334155; font-size: 11.5px;">{{ $sub->compiled_util }}</td>
                                    @if($sub->has_only_disposed ?? false)
                                        <td style="text-align: center; font-size: 12px; font-weight: 600; color: #94a3b8;">—</td>
                                        <td style="text-align: center; font-size: 12px; font-weight: 600; color: #94a3b8;">—</td>
                                        <td style="text-align: center; font-size: 12px; font-weight: 800; color: #94a3b8;">—</td>
                                    @elseif(!empty($sub->immunity) && $sub->immunity->uses_remark_retention)
                                        <td style="text-align: center;">
                                            <div style="color: #94a3b8; font-weight: 500; font-size: 11.5px;">{{ $sub->immunity->original_active ?: '—' }}</div>
                                            @if(!empty($sub->immunity->remark_active))
                                                <div style="font-size: 10px; font-weight: 700; background: #e0f2fe; color: #0369a1; padding: 1.5px 6px; border-radius: 4px; border: 1px solid #bae6fd; margin-top: 2px; display: inline-block; white-space: nowrap;">{{ $sub->immunity->remark_active }}</div>
                                            @endif
                                        </td>
                                        <td style="text-align: center;">
                                            <div style="color: #94a3b8; font-weight: 500; font-size: 11.5px;">{{ $sub->immunity->original_storage ?: '—' }}</div>
                                            @if(!empty($sub->immunity->remark_storage))
                                                <div style="font-size: 10px; font-weight: 700; background: #e0f2fe; color: #0369a1; padding: 1.5px 6px; border-radius: 4px; border: 1px solid #bae6fd; margin-top: 2px; display: inline-block; white-space: nowrap;">{{ $sub->immunity->remark_storage }}</div>
                                            @endif
                                        </td>
                                        <td style="text-align: center; font-weight: 800;">
                                            <div style="color: #94a3b8; font-weight: 500; font-size: 11.5px;">{{ $sub->immunity->original_is_perm ? 'PERMANENT' : ($sub->immunity->original_total ?: '—') }}</div>
                                            @if(!empty($sub->immunity->remark_total))
                                                <div style="font-size: 10px; font-weight: 700; background: #e0f2fe; color: #0369a1; padding: 1.5px 6px; border-radius: 4px; border: 1px solid #bae6fd; margin-top: 2px; display: inline-block; white-space: nowrap;">{{ $sub->immunity->remark_total }}</div>
                                            @endif
                                        </td>
                                    @elseif($sub->is_permanent)
                                        <td colspan="3" style="text-align: center; font-weight: 800; color: #dc2626; background: #fef2f2;">PERMANENT</td>
                                    @else
                                        <td style="text-align: center; font-size: 12px; font-weight: 600;">{{ $sub->active_period }}</td>
                                        <td style="text-align: center; font-size: 12px; font-weight: 600;">{{ $sub->storage_period ?: '—' }}</td>
                                        <td style="text-align: center; font-size: 12px; font-weight: 800;">{{ $sub->total_period }}</td>
                                    @endif
                                    <td style="font-size: 12px; color: #334155;">{{ $sub->remarks ?: ($root->remarks ?: '—') }}</td>
                                    <td style="text-align: right; white-space: nowrap;">
                                        <span style="color: #94a3b8; font-size: 11px;">—</span>
                                    </td>
                                </tr>

                                <!-- CHILD RECORDS (SUBJECTS) UNDER THIS SUB-SERIES -->
                                @foreach($sub->records as $rec)
                                    @php
                                        $recIdStr = (string)$rec->id;
                                        $isSelected = in_array($recIdStr, $selectedIds);
                                        $recStatus = $rec->status ?? 'active';
                                    @endphp
                                    <tr class="record-item-row {{ $isSelected ? 'is-selected' : '' }} {{ $recStatus === 'disposed' ? 'is-disposed' : '' }} {{ $recStatus === 'revised' ? 'is-revised' : '' }}" 
                                        :class="{ 'is-selected': isSelected('{{ $recIdStr }}') }"
                                        x-show="!isRootCollapsed('root-{{ $root->id }}') && !isSubjectsCollapsed('sub-{{ $sub->id }}')">
                                        <td style="text-align: center; padding: 6px 4px; white-space: nowrap;">
                                            <div style="display: inline-flex; align-items: center; justify-content: center; gap: 4px;">
                                                @if(!empty($rec->is_batch))
                                                    <span style="width: 15px; display: inline-block;"></span>
                                                    <button type="button" 
                                                            @click.stop="toggleBatch('batch-{{ $rec->id }}')" 
                                                            class="nap-chevron-btn"
                                                            :style="isBatchCollapsed('batch-{{ $rec->id }}') ? 'transform: rotate(-90deg);' : 'transform: rotate(0deg);'"
                                                            title="Toggle batch records">
                                                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                            <polyline points="6 9 12 15 18 9"></polyline>
                                                        </svg>
                                                    </button>
                                                @elseif(!empty($rec->is_locked))
                                                    <span style="display: inline-flex; align-items: center; justify-content: center; width: 16px; height: 16px;" title="Packaged in active form: {{ $rec->locked_cluster_name }}">
                                                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round">
                                                            <polyline points="20 6 9 17 4 12"></polyline>
                                                        </svg>
                                                    </span>
                                                    <span style="width: 20px; height: 20px; display: inline-block;"></span>
                                                @elseif(($rec->status ?? 'active') === 'active')
                                                    <input type="checkbox" 
                                                           :checked="isSelected('{{ $recIdStr }}')" 
                                                           @click.stop="toggleRecord('{{ $recIdStr }}')" 
                                                           style="width: 15px; height: 15px; cursor: pointer; accent-color: #2563eb;" 
                                                           title="Select record">
                                                    <span style="width: 20px; height: 20px; display: inline-block;"></span>
                                                @else
                                                    <span style="width: 15px; display: inline-block;"></span>
                                                    <span style="width: 20px; height: 20px; display: inline-block;"></span>
                                                @endif
                                            </div>
                                        </td>
                                        <td style="padding-left: 42px;">
                                            @if(!empty($rec->is_batch))
                                                <span @click="toggleBatch('batch-{{ $rec->id }}')" style="font-weight: 600; color: #1e293b; cursor: pointer;" title="Click to expand/collapse batch records">{{ $rec->description }}</span>
                                            @else
                                                <span style="font-weight: 600; color: #1e293b;">{{ $rec->description }}</span>
                                            @endif
                                            @if($recStatus === 'disposed')
                                                <span class="nap-badge-disposed" title="Disposed / Lifecycle ended">Disposed</span>
                                            @elseif($recStatus === 'revised')
                                                <span style="display: inline-flex; align-items: center; gap: 3px; font-size: 10px; font-weight: 700; background: #ffedd5; color: #9a3412; padding: 1px 6px; border-radius: 4px; border: 1px solid #fdba74; margin-left: 6px;" title="Revised on Document Control">
                                                    Revised
                                                </span>
                                            @endif
                                        </td>
                                        <td style="text-align: center; color: #475569; font-size: 12px;">{{ $rec->date_covered }}</td>
                                        <td style="text-align: center; color: #475569; font-size: 12px;">{{ $rec->volume }}</td>
                                        <td style="text-align: center; color: #475569; font-size: 12px;">{{ $rec->medium }}</td>
                                        <td style="text-align: center; color: #475569; font-size: 12px;">{{ $rec->restriction }}</td>
                                        <td style="text-align: center; color: #475569; font-size: 12px;">{{ $rec->location }}</td>
                                        <td style="text-align: center; color: #475569; font-size: 12px;">{{ $rec->frequence_use }}</td>
                                        <td style="text-align: center; color: #475569; font-size: 12px;">{{ $rec->duplication }}</td>
                                        <td style="text-align: center; font-weight: 700; color: #475569;">{{ $rec->time_value }}</td>
                                        <td style="text-align: center; font-size: 11px; color: #475569;">{{ $rec->utility }}</td>
                                        @if(!empty($rec->immunity) && $rec->immunity->uses_remark_retention)
                                            <td style="text-align: center;">
                                                <div style="color: #94a3b8; font-weight: 500; font-size: 11px;">{{ $rec->immunity->original_active ?: '—' }}</div>
                                                @if(!empty($rec->immunity->remark_active))
                                                    <div style="font-size: 9.5px; font-weight: 700; background: #e0f2fe; color: #0369a1; padding: 1px 5px; border-radius: 4px; border: 1px solid #bae6fd; margin-top: 1px; display: inline-block; white-space: nowrap;">{{ $rec->immunity->remark_active }}</div>
                                                @endif
                                            </td>
                                            <td style="text-align: center;">
                                                <div style="color: #94a3b8; font-weight: 500; font-size: 11px;">{{ $rec->immunity->original_storage ?: '—' }}</div>
                                                @if(!empty($rec->immunity->remark_storage))
                                                    <div style="font-size: 9.5px; font-weight: 700; background: #e0f2fe; color: #0369a1; padding: 1px 5px; border-radius: 4px; border: 1px solid #bae6fd; margin-top: 1px; display: inline-block; white-space: nowrap;">{{ $rec->immunity->remark_storage }}</div>
                                                @endif
                                            </td>
                                            <td style="text-align: center;">
                                                <div style="color: #94a3b8; font-weight: 500; font-size: 11px;">{{ $rec->immunity->original_is_perm ? 'PERMANENT' : ($rec->immunity->original_total ?: '—') }}</div>
                                                @if(!empty($rec->immunity->remark_total))
                                                    <div style="font-size: 9.5px; font-weight: 700; background: #e0f2fe; color: #0369a1; padding: 1px 5px; border-radius: 4px; border: 1px solid #bae6fd; margin-top: 1px; display: inline-block; white-space: nowrap;">{{ $rec->immunity->remark_total }}</div>
                                                @endif
                                            </td>
                                        @else
                                            <td colspan="3" style="text-align: center; color: #cbd5e1;">—</td>
                                        @endif
                                        <td style="text-align: center; color: #cbd5e1;">—</td>
                                        <td style="text-align: right; white-space: nowrap;">
                                            @if(!empty($rec->is_batch))
                                                <span style="color: #cbd5e1;">—</span>
                                            @elseif($recStatus === 'disposed')
                                                @if($hasRecordClearance($rec->office_code ?? null))
                                                    <button type="button" wire:click="openEditSubjectModal({{ $rec->id }})" class="nap-btn nap-btn-secondary" style="padding: 4px 8px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px;">
                                                        <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                                        View
                                                    </button>
                                                @endif
                                            @elseif($recStatus === 'revised')
                                                <button type="button" wire:click="redirectToDcs({{ $rec->id }})" class="nap-btn nap-btn-revised" title="Document revised on Document Control" style="padding: 4px 8px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px; border-radius: 6px; font-weight: 700; cursor: pointer;">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                        <polyline points="1 4 1 10 7 10"></polyline>
                                                        <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path>
                                                    </svg>
                                                    Revised
                                                </button>
                                            @else
                                                <button type="button" wire:click="openEditSubjectModal({{ $rec->id }})" class="nap-btn nap-btn-secondary" style="padding: 4px 8px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px;">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                                    View
                                                </button>
                                            @endif
                                        </td>
                                    </tr>

                                    @if(!empty($rec->is_batch) && !empty($rec->sub_periods))
                                        @foreach($rec->sub_periods as $subP)
                                            @php
                                                $subPStatus = $subP->status ?? 'active';
                                            @endphp
                                            <tr class="record-sub-period-row {{ $isSelected ? 'is-selected' : '' }} {{ $subPStatus === 'disposed' ? 'is-disposed' : '' }} {{ $subPStatus === 'revised' ? 'is-revised' : '' }}" 
                                                :class="{ 'is-selected': isSelected('{{ (string)$subP->parent_rec_id }}') }"
                                                x-show="!isRootCollapsed('root-{{ $root->id }}') && !isSubjectsCollapsed('sub-{{ $sub->id }}') && !isBatchCollapsed('batch-{{ $rec->id }}')">
                                                <td style="text-align: center; padding: 6px 4px; white-space: nowrap;">
                                                    <div style="display: inline-flex; align-items: center; justify-content: center; gap: 4px;">
                                                        @if(!empty($subP->is_locked))
                                                            <span style="display: inline-flex; align-items: center; justify-content: center; width: 16px; height: 16px;" title="Packaged in active form: {{ $subP->locked_cluster_name }}">
                                                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round">
                                                                    <polyline points="20 6 9 17 4 12"></polyline>
                                                                </svg>
                                                            </span>
                                                        @elseif(($subPStatus ?? 'active') === 'active')
                                                            <input type="checkbox" 
                                                                   :checked="isSelected('{{ (string)$subP->parent_rec_id }}')" 
                                                                   @click.stop="toggleRecord('{{ (string)$subP->parent_rec_id }}')" 
                                                                   style="width: 15px; height: 15px; cursor: pointer; accent-color: #2563eb;" 
                                                                   title="Select record item">
                                                        @else
                                                            <span style="width: 15px; display: inline-block;"></span>
                                                        @endif
                                                        <span style="width: 20px; height: 20px; display: inline-block;"></span>
                                                    </div>
                                                </td>
                                                <td style="padding-left: 64px;">
                                                    <span style="color: #94a3b8; margin-right: 4px;">└</span>
                                                    <span style="font-weight: 500; color: #334155; font-size: 12px;">{{ $subP->description }}</span>
                                                    @if($subPStatus === 'disposed')
                                                        <span class="nap-badge-disposed" title="Disposed / Lifecycle ended">Disposed</span>
                                                    @elseif($subPStatus === 'revised')
                                                        <span style="display: inline-flex; align-items: center; gap: 3px; font-size: 10px; font-weight: 700; background: #ffedd5; color: #9a3412; padding: 1px 6px; border-radius: 4px; border: 1px solid #fdba74; margin-left: 6px;" title="Revised on Document Control">
                                                            Revised
                                                        </span>
                                                    @endif
                                                </td>
                                                <td style="text-align: center; color: #64748b; font-size: 11.5px;">{{ $subP->date_covered }}</td>
                                                <td style="text-align: center; color: #64748b; font-size: 11.5px;">{{ $subP->volume }}</td>
                                                <td style="text-align: center; color: #64748b; font-size: 11.5px;">{{ $subP->medium }}</td>
                                                <td style="text-align: center; color: #64748b; font-size: 11.5px;">{{ $subP->restriction }}</td>
                                                <td style="text-align: center; color: #64748b; font-size: 11.5px;">{{ $subP->location }}</td>
                                                <td style="text-align: center; color: #64748b; font-size: 11.5px;">{{ $subP->frequence_use }}</td>
                                                <td style="text-align: center; color: #64748b; font-size: 11.5px;">{{ $subP->duplication }}</td>
                                                <td style="text-align: center; font-weight: 600; color: #64748b; font-size: 11.5px;">{{ $subP->time_value }}</td>
                                                <td style="text-align: center; font-size: 11px; color: #64748b;">{{ $subP->utility }}</td>
                                                <td colspan="3" style="text-align: center; color: #cbd5e1;">—</td>
                                                <td style="text-align: center; color: #cbd5e1;">—</td>
                                                <td style="text-align: right; white-space: nowrap;">
                                                    @if($subPStatus === 'disposed')
                                                        @if($hasRecordClearance($rec->office_code ?? null))
                                                            <button type="button" wire:click="openEditSubjectModal({{ $subP->parent_rec_id ?? $rec->id }}, {{ $subP->period_id }})" class="nap-btn nap-btn-secondary" style="padding: 4px 8px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px;">
                                                                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                                                View
                                                            </button>
                                                        @endif
                                                    @elseif($subPStatus === 'revised')
                                                        <button type="button" wire:click="redirectToDcs({{ $subP->parent_rec_id ?? $rec->id }})" class="nap-btn nap-btn-revised" title="Document revised on Document Control" style="padding: 4px 8px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px; border-radius: 6px; font-weight: 700; cursor: pointer;">
                                                            <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                                <polyline points="1 4 1 10 7 10"></polyline>
                                                                <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path>
                                                            </svg>
                                                            Revised
                                                        </button>
                                                    @else
                                                        <button type="button" wire:click="openEditSubjectModal({{ $subP->parent_rec_id ?? $rec->id }}, {{ $subP->period_id }})" class="nap-btn nap-btn-secondary" style="padding: 4px 8px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px;">
                                                            <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                                            View
                                                        </button>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    @endif
                                @endforeach
                            @endforeach
                        @else
                            <!-- DIRECT CHILD RECORDS UNDER ROOT SERIES (IF NO SUBSERIES) -->
                            @foreach($root->direct_records as $rec)
                                @php
                                    $recIdStr = (string)$rec->id;
                                    $isSelected = in_array($recIdStr, $selectedIds);
                                    $recStatus = $rec->status ?? 'active';
                                @endphp
                                <tr class="record-item-row {{ $isSelected ? 'is-selected' : '' }} {{ $recStatus === 'disposed' ? 'is-disposed' : '' }} {{ $recStatus === 'revised' ? 'is-revised' : '' }}" 
                                    :class="{ 'is-selected': isSelected('{{ $recIdStr }}') }"
                                    x-show="!isSubjectsCollapsed('root-{{ $root->id }}')">
                                    <td style="text-align: center; padding: 6px 4px; white-space: nowrap;">
                                        <div style="display: inline-flex; align-items: center; justify-content: center; gap: 4px;">
                                            @if(!empty($rec->is_batch))
                                                <span style="width: 15px; display: inline-block;"></span>
                                                <button type="button" 
                                                        @click.stop="toggleBatch('batch-{{ $rec->id }}')" 
                                                        class="nap-chevron-btn"
                                                        :style="isBatchCollapsed('batch-{{ $rec->id }}') ? 'transform: rotate(-90deg);' : 'transform: rotate(0deg);'"
                                                        title="Toggle batch records">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                                        <polyline points="6 9 12 15 18 9"></polyline>
                                                    </svg>
                                                </button>
                                            @elseif(!empty($rec->is_locked))
                                                <span style="display: inline-flex; align-items: center; justify-content: center; width: 16px; height: 16px;" title="Packaged in active form: {{ $rec->locked_cluster_name }}">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round">
                                                        <polyline points="20 6 9 17 4 12"></polyline>
                                                    </svg>
                                                </span>
                                                <span style="width: 20px; height: 20px; display: inline-block;"></span>
                                            @elseif(($rec->status ?? 'active') === 'active')
                                                <input type="checkbox" 
                                                       :checked="isSelected('{{ $recIdStr }}')" 
                                                       @click.stop="toggleRecord('{{ $recIdStr }}')" 
                                                       style="width: 15px; height: 15px; cursor: pointer; accent-color: #2563eb;" 
                                                       title="Select record">
                                                <span style="width: 20px; height: 20px; display: inline-block;"></span>
                                            @else
                                                <span style="width: 15px; display: inline-block;"></span>
                                                <span style="width: 20px; height: 20px; display: inline-block;"></span>
                                            @endif
                                        </div>
                                    </td>
                                    <td style="padding-left: 28px;">
                                        @if(!empty($rec->is_batch))
                                            <span @click="toggleBatch('batch-{{ $rec->id }}')" style="font-weight: 600; color: #1e293b; cursor: pointer;" title="Click to expand/collapse batch records">{{ $rec->description }}</span>
                                        @else
                                            <span style="font-weight: 600; color: #1e293b;">{{ $rec->description }}</span>
                                        @endif
                                        @if($recStatus === 'disposed')
                                            <span class="nap-badge-disposed" title="Disposed / Lifecycle ended">Disposed</span>
                                        @elseif($recStatus === 'revised')
                                            <span style="display: inline-flex; align-items: center; gap: 3px; font-size: 10px; font-weight: 700; background: #ffedd5; color: #9a3412; padding: 1px 6px; border-radius: 4px; border: 1px solid #fdba74; margin-left: 6px;" title="Revised on Document Control">
                                                Revised
                                            </span>
                                        @endif
                                    </td>
                                    <td style="text-align: center; color: #475569; font-size: 12px;">{{ $rec->date_covered }}</td>
                                    <td style="text-align: center; color: #475569; font-size: 12px;">{{ $rec->volume }}</td>
                                    <td style="text-align: center; color: #475569; font-size: 12px;">{{ $rec->medium }}</td>
                                    <td style="text-align: center; color: #475569; font-size: 12px;">{{ $rec->restriction }}</td>
                                    <td style="text-align: center; color: #475569; font-size: 12px;">{{ $rec->location }}</td>
                                    <td style="text-align: center; color: #475569; font-size: 12px;">{{ $rec->frequence_use }}</td>
                                    <td style="text-align: center; color: #475569; font-size: 12px;">{{ $rec->duplication }}</td>
                                    <td style="text-align: center; font-weight: 700; color: #475569;">{{ $rec->time_value }}</td>
                                    <td style="text-align: center; font-size: 11px; color: #475569;">{{ $rec->utility }}</td>
                                    <td colspan="3" style="text-align: center; color: #cbd5e1;">—</td>
                                    <td style="text-align: center; color: #cbd5e1;">—</td>
                                    <td style="text-align: right; white-space: nowrap;">
                                        @if(!empty($rec->is_batch))
                                            <span style="color: #cbd5e1;">—</span>
                                        @elseif($recStatus === 'disposed')
                                            @if($hasRecordClearance($rec->office_code ?? null))
                                                <button type="button" wire:click="openEditSubjectModal({{ $rec->id }})" class="nap-btn nap-btn-secondary" style="padding: 4px 8px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px;">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                                    View
                                                </button>
                                            @endif
                                        @elseif($recStatus === 'revised')
                                            <button type="button" wire:click="redirectToDcs({{ $rec->id }})" class="nap-btn nap-btn-revised" title="Document revised on Document Control" style="padding: 4px 8px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px; border-radius: 6px; font-weight: 700; cursor: pointer;">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                    <polyline points="1 4 1 10 7 10"></polyline>
                                                    <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path>
                                                </svg>
                                                Revised
                                            </button>
                                        @else
                                            <button type="button" wire:click="openEditSubjectModal({{ $rec->id }})" class="nap-btn nap-btn-secondary" style="padding: 4px 8px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px;">
                                                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                                View
                                            </button>
                                        @endif
                                    </td>
                                </tr>

                                @if(!empty($rec->is_batch) && !empty($rec->sub_periods))
                                    @foreach($rec->sub_periods as $subP)
                                        @php
                                            $subPStatus = $subP->status ?? 'active';
                                        @endphp
                                        <tr class="record-sub-period-row {{ $isSelected ? 'is-selected' : '' }} {{ $subPStatus === 'disposed' ? 'is-disposed' : '' }} {{ $subPStatus === 'revised' ? 'is-revised' : '' }}" 
                                            :class="{ 'is-selected': isSelected('{{ (string)$subP->parent_rec_id }}') }"
                                            x-show="!isSubjectsCollapsed('root-{{ $root->id }}') && !isBatchCollapsed('batch-{{ $rec->id }}')">
                                            <td style="text-align: center; padding: 6px 4px; white-space: nowrap;">
                                                <div style="display: inline-flex; align-items: center; justify-content: center; gap: 4px;">
                                                    @if(!empty($subP->is_locked))
                                                        <span style="display: inline-flex; align-items: center; justify-content: center; width: 16px; height: 16px;" title="Packaged in active form: {{ $subP->locked_cluster_name }}">
                                                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round">
                                                                <polyline points="20 6 9 17 4 12"></polyline>
                                                            </svg>
                                                        </span>
                                                    @elseif(($subPStatus ?? 'active') === 'active')
                                                        <input type="checkbox" 
                                                               :checked="isSelected('{{ (string)$subP->parent_rec_id }}')" 
                                                               @click.stop="toggleRecord('{{ (string)$subP->parent_rec_id }}')" 
                                                               style="width: 15px; height: 15px; cursor: pointer; accent-color: #2563eb;" 
                                                               title="Select record item">
                                                    @else
                                                        <span style="width: 15px; display: inline-block;"></span>
                                                    @endif
                                                    <span style="width: 20px; height: 20px; display: inline-block;"></span>
                                                </div>
                                            </td>
                                            <td style="padding-left: 50px;">
                                                <span style="color: #94a3b8; margin-right: 4px;">└</span>
                                                <span style="font-weight: 500; color: #334155; font-size: 12px;">{{ $subP->description }}</span>
                                                @if($subPStatus === 'disposed')
                                                    <span class="nap-badge-disposed" title="Disposed / Lifecycle ended">Disposed</span>
                                                @elseif($subPStatus === 'revised')
                                                    <span style="display: inline-flex; align-items: center; gap: 3px; font-size: 10px; font-weight: 700; background: #ffedd5; color: #9a3412; padding: 1px 6px; border-radius: 4px; border: 1px solid #fdba74; margin-left: 6px;" title="Revised on Document Control">
                                                        Revised
                                                    </span>
                                                @endif
                                            </td>
                                            <td style="text-align: center; color: #64748b; font-size: 11.5px;">{{ $subP->date_covered }}</td>
                                            <td style="text-align: center; color: #64748b; font-size: 11.5px;">{{ $subP->volume }}</td>
                                            <td style="text-align: center; color: #64748b; font-size: 11.5px;">{{ $subP->medium }}</td>
                                            <td style="text-align: center; color: #64748b; font-size: 11.5px;">{{ $subP->restriction }}</td>
                                            <td style="text-align: center; color: #64748b; font-size: 11.5px;">{{ $subP->location }}</td>
                                            <td style="text-align: center; color: #64748b; font-size: 11.5px;">{{ $subP->frequence_use }}</td>
                                            <td style="text-align: center; color: #64748b; font-size: 11.5px;">{{ $subP->duplication }}</td>
                                            <td style="text-align: center; font-weight: 600; color: #64748b; font-size: 11.5px;">{{ $subP->time_value }}</td>
                                            <td style="text-align: center; font-size: 11px; color: #64748b;">{{ $subP->utility }}</td>
                                            @if(!empty($rec->immunity) && $rec->immunity->uses_remark_retention)
                                            <td style="text-align: center;">
                                                <div style="color: #94a3b8; font-weight: 500; font-size: 11px;">{{ $rec->immunity->original_active ?: '—' }}</div>
                                                @if(!empty($rec->immunity->remark_active))
                                                    <div style="font-size: 9.5px; font-weight: 700; background: #e0f2fe; color: #0369a1; padding: 1px 5px; border-radius: 4px; border: 1px solid #bae6fd; margin-top: 1px; display: inline-block; white-space: nowrap;">{{ $rec->immunity->remark_active }}</div>
                                                @endif
                                            </td>
                                            <td style="text-align: center;">
                                                <div style="color: #94a3b8; font-weight: 500; font-size: 11px;">{{ $rec->immunity->original_storage ?: '—' }}</div>
                                                @if(!empty($rec->immunity->remark_storage))
                                                    <div style="font-size: 9.5px; font-weight: 700; background: #e0f2fe; color: #0369a1; padding: 1px 5px; border-radius: 4px; border: 1px solid #bae6fd; margin-top: 1px; display: inline-block; white-space: nowrap;">{{ $rec->immunity->remark_storage }}</div>
                                                @endif
                                            </td>
                                            <td style="text-align: center;">
                                                <div style="color: #94a3b8; font-weight: 500; font-size: 11px;">{{ $rec->immunity->original_is_perm ? 'PERMANENT' : ($rec->immunity->original_total ?: '—') }}</div>
                                                @if(!empty($rec->immunity->remark_total))
                                                    <div style="font-size: 9.5px; font-weight: 700; background: #e0f2fe; color: #0369a1; padding: 1px 5px; border-radius: 4px; border: 1px solid #bae6fd; margin-top: 1px; display: inline-block; white-space: nowrap;">{{ $rec->immunity->remark_total }}</div>
                                                @endif
                                            </td>
                                        @else
                                            <td colspan="3" style="text-align: center; color: #cbd5e1;">—</td>
                                        @endif
                                            <td style="text-align: center; color: #cbd5e1;">—</td>
                                            <td style="text-align: right; white-space: nowrap;">
                                                @if($subPStatus === 'disposed')
                                                    @if($hasRecordClearance($rec->office_code ?? null))
                                                        <button type="button" wire:click="openEditSubjectModal({{ $subP->parent_rec_id ?? $rec->id }}, {{ $subP->period_id }})" class="nap-btn nap-btn-secondary" style="padding: 4px 8px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px;">
                                                            <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                                            View
                                                        </button>
                                                    @endif
                                                @elseif($subPStatus === 'revised')
                                                    <button type="button" wire:click="redirectToDcs({{ $subP->parent_rec_id ?? $rec->id }})" class="nap-btn nap-btn-revised" title="Document revised on Document Control" style="padding: 4px 8px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px; border-radius: 6px; font-weight: 700; cursor: pointer;">
                                                        <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                                            <polyline points="1 4 1 10 7 10"></polyline>
                                                            <path d="M3.51 15a9 9 0 1 0 2.13-9.36L1 10"></path>
                                                        </svg>
                                                        Revised
                                                    </button>
                                                @else
                                                    <button type="button" wire:click="openEditSubjectModal({{ $subP->parent_rec_id ?? $rec->id }}, {{ $subP->period_id }})" class="nap-btn nap-btn-secondary" style="padding: 4px 8px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px;">
                                                        <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                                        View
                                                    </button>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                @endif
                            @endforeach
                        @endif
                    @empty
                        <tr>
                            <td colspan="16" style="padding: 36px; text-align: center; color: #64748b;">
                                No records or series match the filter criteria.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- PRINT PREVIEW MODAL (OFFICIAL NAP FORM 1 LANDSCAPE) -->
    @if($showPrintModal)
        @php
            $cleanVal = function($val) {
                if ($val === null) return '';
                $str = trim((string)$val);
                if ($str === '—' || $str === '-' || $str === 'N/A' || $str === 'None' || $str === 'null') {
                    return '';
                }
                return $str;
            };

            $hasSelection = !empty($selectedIds);
            $flattenedItems = [];
            if ($hasSelection) {
                foreach ($hierarchyTree as $root) {
                    if (!$root->has_children) {
                        $rootChildStrIds = array_map('strval', $root->record_ids);
                        $isSeriesSelected = !empty(array_intersect($rootChildStrIds, $selectedIds));

                        // If user selected specific record series, only include selected record series
                        if (!$isSeriesSelected) {
                            continue;
                        }

                        $flattenedItems[] = [
                            'type' => 'root_standalone',
                            'root' => $root,
                        ];
                        if ($includeDescriptionOnPrint) {
                            foreach ($root->direct_records as $rec) {
                                $flattenedItems[] = [
                                    'type'   => 'record',
                                    'rec'    => $rec,
                                    'indent' => 20,
                                ];
                                if (!empty($rec->is_batch) && !empty($rec->sub_periods)) {
                                    foreach ($rec->sub_periods as $subP) {
                                        $flattenedItems[] = [
                                            'type'   => 'record',
                                            'rec'    => $subP,
                                            'indent' => 32,
                                        ];
                                    }
                                }
                            }
                        }
                    } else {
                        $selectedSubs = [];
                        foreach ($root->sub_series as $sub) {
                            $subChildStrIds = array_map('strval', $sub->record_ids);
                            $isSubSelected = !empty(array_intersect($subChildStrIds, $selectedIds));

                            if ($isSubSelected) {
                                $selectedSubs[] = $sub;
                            }
                        }

                        if (empty($selectedSubs)) {
                            continue;
                        }

                        $flattenedItems[] = [
                            'type' => 'root_header',
                            'root' => $root,
                        ];
                        foreach ($selectedSubs as $sub) {
                            $flattenedItems[] = [
                                'type'   => 'sub_series',
                                'sub'    => $sub,
                                'root'   => $root,
                                'indent' => 16,
                            ];
                            if ($includeDescriptionOnPrint) {
                                foreach ($sub->records as $rec) {
                                    $flattenedItems[] = [
                                        'type'   => 'record',
                                        'rec'    => $rec,
                                        'indent' => 26,
                                    ];
                                    if (!empty($rec->is_batch) && !empty($rec->sub_periods)) {
                                        foreach ($rec->sub_periods as $subP) {
                                            $flattenedItems[] = [
                                                'type'   => 'record',
                                                'rec'    => $subP,
                                                'indent' => 38,
                                            ];
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }

            $totalItems = count($flattenedItems);
            $pages = [];
            $maxRowsFinalPage = 10;
            $maxRowsOtherPages = 15;

            if ($totalItems === 0) {
                // When no data selected, show no data rows, only the blank official template
                $pages = [ [] ];
            } elseif ($totalItems <= $maxRowsFinalPage) {
                $pages = [ $flattenedItems ];
            } else {
                $remaining = $flattenedItems;
                while (!empty($remaining)) {
                    if (count($remaining) <= $maxRowsFinalPage) {
                        $pages[] = $remaining;
                        break;
                    }
                    $chunkSize = min($maxRowsOtherPages, max(1, count($remaining) - 1));
                    $chunk = array_splice($remaining, 0, $chunkSize);
                    $pages[] = $chunk;
                }
            }
            $totalPages = count($pages);
        @endphp
        <div class="modal-overlay" 
             x-show="printModalOpen"
             x-cloak
             @click.self="closePrintModal()"
             @keydown.escape.window="closePrintModal()">
            <div class="modal-content">
                <div style="display: flex; justify-content: space-between; align-items: center;" class="no-print">
                    <div>
                        <div style="color: #ffffff; font-size: 16px; font-weight: 800;">
                            Print Preview: NAP Form 1 (Records Inventory and Appraisal)
                        </div>
                        <div style="color: #cbd5e1; font-size: 12px; margin-top: 2px;">
                            @if($hasSelection)
                                Showing only selected Record Series (<span x-text="selectedIds.length"></span> records selected).
                            @else
                                Official Records Inventory and Appraisal Form Preview (No records selected — Blank Template).
                            @endif
                        </div>
                    </div>
                    <div style="display: flex; gap: 10px; align-items: center;">
                        <button type="button" 
                                onclick="window.print()" 
                                class="nap-btn" 
                                style="background: #16a34a; color: #ffffff; border: none; font-weight: 700; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 1px 2px rgba(0,0,0,0.1); cursor: pointer;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 6 2 18 2 18 9"></polyline><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"></path><rect x="6" y="14" width="12" height="8"></rect></svg>
                            <span>Print Now</span>
                        </button>
                        <button type="button" @click="closePrintModal()" class="nap-btn nap-btn-secondary" style="background: #ffffff; color: #0f172a; font-weight: 700; display: inline-flex; align-items: center; gap: 6px;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                            <span>Close Preview</span>
                        </button>
                    </div>
                </div>

                @foreach($pages as $pageIndex => $pageItems)
                    @php
                        $isLastPage = ($pageIndex + 1) === $totalPages;
                        $cellBorder = "border-left: 1px solid #000; border-right: 1px solid #000; border-top: none; border-bottom: none;";
                        $computedFiller = $isLastPage 
                            ? max(30, 280 - (count($pageItems) * 20)) 
                            : max(50, 470 - (count($pageItems) * 20));
                    @endphp
                    <div class="print-sheet">
                        <!-- Top Form Identifier -->
                        <div style="font-size: 8px; font-weight: normal; margin-bottom: 2px; font-family: Arial, sans-serif; line-height: 1.25;">
                            NAP Records Inventory and Appraisal Form<br>2024
                        </div>
                        <br>

                        <!-- TOP HEADER GRID BOX (Fields 1 to 8) -->
                        <table style="width: 100%; border-collapse: collapse; border: 2px solid #000; border-bottom: none; font-size: 8px; text-align: left; table-layout: fixed; font-family: Arial, sans-serif;">
                            <tr>
                                <td rowspan="3" style="width: 27.5%; border: 1px solid #000; text-align: center; vertical-align: middle; padding: 4px;">
                                    <div style="border: 1.5px solid #000; padding: 8px 6px; margin: 2px;">
                                        <div style="font-weight: bold; font-size: 10px; font-family: Arial, sans-serif; text-align: center;">NATIONAL ARCHIVES OF THE PHILIPPINES</div>
                                        <div style="font-style: italic; font-size: 8.5px; margin: 2px 0 8px 0; font-family: Arial, sans-serif; text-align: center;">Pambansang Sinupan ng Pilipinas</div>
                                        <div style="font-weight: bold; font-size: 10px; font-family: Arial, sans-serif; text-align: center;">RECORDS INVENTORY AND APPRAISAL</div>
                                    </div>
                                </td>
                                <td rowspan="2" style="width: 27%; border: 1px solid #000; padding: 4px 6px; vertical-align: top;">
                                    <strong>1. NAME OF OFFICE:</strong>
                                    <div style="font-size: 9px; font-weight: bold; margin-top: 2px;">{{ $cleanVal($agencyName) }}</div>
                                </td>
                                <td style="width: 17.5%; border: 1px solid #000; padding: 4px 6px; vertical-align: top;">
                                    <strong>2. DEPARTMENT/DIVISION:</strong>
                                    <div style="font-size: 9px; font-weight: bold; margin-top: 2px;">{{ $cleanVal($departmentDivision) }}</div>
                                </td>
                                <td style="width: 28%; border: 1px solid #000; padding: 4px 6px; vertical-align: top;">
                                    <strong>4. TELEPHONE NO.:</strong>
                                    <div style="font-size: 9px; font-weight: bold; margin-top: 2px; min-height: 12px;"></div>
                                </td>
                            </tr>
                            <tr>
                                <td style="border: 1px solid #000; padding: 4px 6px; vertical-align: top;">
                                    <strong>3. SECTION/UNIT:</strong>
                                    <div style="font-size: 9px; font-weight: bold; margin-top: 2px;">{{ $cleanVal($sectionUnit) }}</div>
                                </td>
                                <td style="border: 1px solid #000; padding: 4px 6px; vertical-align: top;">
                                    <strong>5. EMAIL ADDRESS.:</strong>
                                    <div style="font-size: 9px; font-weight: bold; margin-top: 2px; min-height: 12px;"></div>
                                </td>
                            </tr>
                            <tr>
                                <td style="border: 1px solid #000; padding: 4px 6px; vertical-align: top;">
                                    <strong>6. ADDRESS:</strong>
                                    <div style="font-size: 9px; font-weight: bold; margin-top: 2px;">{{ $cleanVal($agencyAddress) }}</div>
                                </td>
                                <td style="border: 1px solid #000; padding: 4px 6px; vertical-align: top;">
                                    <strong>7. PERSON-IN-CHARGE OF FILES:</strong>
                                    <div style="font-size: 9px; font-weight: bold; margin-top: 2px;">{{ $cleanVal($personInCharge) }}</div>
                                </td>
                                <td style="border: 1px solid #000; padding: 4px 6px; vertical-align: top;">
                                    <strong>8. DATE PREPARED:</strong>
                                    <div style="font-size: 9px; font-weight: bold; margin-top: 2px;">{{ $cleanVal($datePrepared) }}</div>
                                </td>
                            </tr>
                        </table>

                        <!-- MAIN DATA TABLE (Columns 9 to 20) -->
                        <table class="print-table" style="width: 100%; border-collapse: collapse; border: 2px solid #000; font-size: 7px; text-align: center; table-layout: fixed;">
                            <thead style="font-size: 7px;">
                                <tr style="font-weight: bold;">
                                    <th rowspan="2" style="border: 1px solid #000; width: 17%; padding: 4px 2px; text-align: center;">9. RECORDS SERIES TITLE AND DESCRIPTION</th>
                                    <th rowspan="2" style="border: 1px solid #000; width: 8%; padding: 4px 2px; text-align: center;">10. PERIOD COVERED / INCLUSIVE DATES</th>
                                    <th rowspan="2" style="border: 1px solid #000; width: 5%; padding: 4px 2px; text-align: center;">11. VOLUME</th>
                                    <th rowspan="2" style="border: 1px solid #000; width: 6.5%; padding: 4px 2px; text-align: center;">12. RECORDS MEDIUM</th>
                                    <th rowspan="2" style="border: 1px solid #000; width: 6.5%; padding: 4px 2px; text-align: center;">13. RESTRICTION/S</th>
                                    <th rowspan="2" style="border: 1px solid #000; width: 7.5%; padding: 4px 2px; text-align: center;">14. LOCATION OF RECORDS</th>
                                    <th rowspan="2" style="border: 1px solid #000; width: 6.5%; padding: 4px 2px; text-align: center;">15. FREQUENCY OF USE</th>
                                    <th rowspan="2" style="border: 1px solid #000; width: 5.5%; padding: 4px 2px; text-align: center;">16. DUPLICATION</th>
                                    <th rowspan="2" style="border: 1px solid #000; width: 5%; padding: 4px 2px; text-align: center;">17. TIME VALUE (T/P)</th>
                                    <th rowspan="2" style="border: 1px solid #000; width: 6.5%; padding: 4px 2px; text-align: center;">18. UTILITY VALUE Adm/F/L/Arc</th>
                                    <th colspan="3" style="border: 1px solid #000; width: 11%; padding: 4px 2px; text-align: center;">19. RETENTION PERIOD</th>
                                    <th rowspan="2" style="border: 1px solid #000; width: 15%; padding: 4px 2px; text-align: center;">20. DISPOSITION PROVISION</th>
                                </tr>
                                <tr style="font-weight: bold;">
                                    <th style="border: 1px solid #000; width: 3.6%; padding: 3px 2px; text-align: center;">Active</th>
                                    <th style="border: 1px solid #000; width: 3.6%; padding: 3px 2px; text-align: center;">Storage</th>
                                    <th style="border: 1px solid #000; width: 3.8%; padding: 3px 2px; text-align: center;">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <!-- Spacing row below header -->
                                <tr style="height: 10px; line-height: 10px;">
                                    <td style="{{ $cellBorder }} padding: 0;">&nbsp;</td>
                                    <td style="{{ $cellBorder }} padding: 0;">&nbsp;</td>
                                    <td style="{{ $cellBorder }} padding: 0;">&nbsp;</td>
                                    <td style="{{ $cellBorder }} padding: 0;">&nbsp;</td>
                                    <td style="{{ $cellBorder }} padding: 0;">&nbsp;</td>
                                    <td style="{{ $cellBorder }} padding: 0;">&nbsp;</td>
                                    <td style="{{ $cellBorder }} padding: 0;">&nbsp;</td>
                                    <td style="{{ $cellBorder }} padding: 0;">&nbsp;</td>
                                    <td style="{{ $cellBorder }} padding: 0;">&nbsp;</td>
                                    <td style="{{ $cellBorder }} padding: 0;">&nbsp;</td>
                                    <td style="{{ $cellBorder }} padding: 0;">&nbsp;</td>
                                    <td style="{{ $cellBorder }} padding: 0;">&nbsp;</td>
                                    <td style="{{ $cellBorder }} padding: 0;">&nbsp;</td>
                                    <td style="{{ $cellBorder }} padding: 0;">&nbsp;</td>
                                </tr>
                                @foreach($pageItems as $item)
                                    @if($item['type'] === 'root_standalone')
                                        @php $root = $item['root']; @endphp
                                        <tr style="vertical-align: top;">
                                            <td style="{{ $cellBorder }} text-align: left; padding: 3px 6px; font-weight: bold; font-size: 7.5px;">
                                                {{ strtoupper($cleanVal($root->series_title)) }}
                                            </td>
                                            <td style="{{ $cellBorder }} padding: 3px 2px; text-align: center;">{{ $cleanVal($root->compiled_period) }}</td>
                                            <td style="{{ $cellBorder }} padding: 3px 2px; text-align: center;">{{ $cleanVal($root->compiled_volume) }}</td>
                                            <td style="{{ $cellBorder }} padding: 3px 2px; text-align: center;">{{ $cleanVal($root->compiled_medium) }}</td>
                                            <td style="{{ $cellBorder }} padding: 3px 2px; text-align: center;">{{ $cleanVal($root->compiled_restriction) }}</td>
                                            <td style="{{ $cellBorder }} padding: 3px 2px; text-align: center;">{{ $cleanVal($root->compiled_location) }}</td>
                                            <td style="{{ $cellBorder }} padding: 3px 2px; text-align: center;">{{ $cleanVal($root->compiled_freq) }}</td>
                                            <td style="{{ $cellBorder }} padding: 3px 2px; text-align: center;">{{ $cleanVal($root->compiled_duplication) }}</td>
                                            <td style="{{ $cellBorder }} padding: 3px 2px; text-align: center; font-weight: bold;">{{ $cleanVal($root->compiled_time) }}</td>
                                            <td style="{{ $cellBorder }} padding: 3px 2px; text-align: center; font-weight: bold;">{{ $cleanVal($root->compiled_util) }}</td>
                                            @if($root->is_permanent)
                                                <td colspan="3" style="{{ $cellBorder }} padding: 3px 2px; text-align: center; font-weight: bold;">PERMANENT</td>
                                            @else
                                                <td style="{{ $cellBorder }} padding: 3px 2px; text-align: center;">{{ $cleanVal($root->active_period) }}</td>
                                                <td style="{{ $cellBorder }} padding: 3px 2px; text-align: center;">{{ $cleanVal($root->storage_period) }}</td>
                                                <td style="{{ $cellBorder }} padding: 3px 2px; text-align: center; font-weight: bold;">{{ $cleanVal($root->total_period) }}</td>
                                            @endif
                                            <td style="{{ $cellBorder }} padding: 3px 4px; text-align: left;">{{ $cleanVal($root->remarks) }}</td>
                                        </tr>
                                    @elseif($item['type'] === 'root_header')
                                        @php $root = $item['root']; @endphp
                                        <tr style="vertical-align: top;">
                                            <td style="{{ $cellBorder }} text-align: left; padding: 4px 6px 2px 6px; font-weight: bold; font-size: 7.5px;">
                                                {{ strtoupper($cleanVal($root->series_title)) }}
                                            </td>
                                            <td style="{{ $cellBorder }} padding: 2px;"></td>
                                            <td style="{{ $cellBorder }} padding: 2px;"></td>
                                            <td style="{{ $cellBorder }} padding: 2px;"></td>
                                            <td style="{{ $cellBorder }} padding: 2px;"></td>
                                            <td style="{{ $cellBorder }} padding: 2px;"></td>
                                            <td style="{{ $cellBorder }} padding: 2px;"></td>
                                            <td style="{{ $cellBorder }} padding: 2px;"></td>
                                            <td style="{{ $cellBorder }} padding: 2px;"></td>
                                            <td style="{{ $cellBorder }} padding: 2px;"></td>
                                            <td style="{{ $cellBorder }} padding: 2px;"></td>
                                            <td style="{{ $cellBorder }} padding: 2px;"></td>
                                            <td style="{{ $cellBorder }} padding: 2px;"></td>
                                            <td style="{{ $cellBorder }} padding: 2px;"></td>
                                        </tr>
                                    @elseif($item['type'] === 'sub_series')
                                        @php 
                                            $sub = $item['sub']; 
                                            $root = $item['root']; 
                                        @endphp
                                        <tr style="vertical-align: top;">
                                            <td style="{{ $cellBorder }} text-align: left; padding: 2px 6px 3px {{ $item['indent'] ?? 16 }}px; font-weight: normal; font-size: 7.5px;">
                                                {{ $cleanVal($sub->series_title) }}
                                            </td>
                                            <td style="{{ $cellBorder }} padding: 2px; text-align: center;">{{ $cleanVal($sub->compiled_period) }}</td>
                                            <td style="{{ $cellBorder }} padding: 2px; text-align: center;">{{ $cleanVal($sub->compiled_volume) }}</td>
                                            <td style="{{ $cellBorder }} padding: 2px; text-align: center;">{{ $cleanVal($sub->compiled_medium) }}</td>
                                            <td style="{{ $cellBorder }} padding: 2px; text-align: center;">{{ $cleanVal($sub->compiled_restriction) }}</td>
                                            <td style="{{ $cellBorder }} padding: 2px; text-align: center;">{{ $cleanVal($sub->compiled_location) }}</td>
                                            <td style="{{ $cellBorder }} padding: 2px; text-align: center;">{{ $cleanVal($sub->compiled_freq) }}</td>
                                            <td style="{{ $cellBorder }} padding: 2px; text-align: center;">{{ $cleanVal($sub->compiled_duplication) }}</td>
                                            <td style="{{ $cellBorder }} padding: 2px; text-align: center; font-weight: bold;">{{ $cleanVal($sub->compiled_time) }}</td>
                                            <td style="{{ $cellBorder }} padding: 2px; text-align: center; font-weight: bold;">{{ $cleanVal($sub->compiled_util) }}</td>
                                            @if($sub->is_permanent)
                                                <td colspan="3" style="{{ $cellBorder }} padding: 2px; text-align: center; font-weight: bold;">PERMANENT</td>
                                            @else
                                                <td style="{{ $cellBorder }} padding: 2px; text-align: center;">{{ $cleanVal($sub->active_period) }}</td>
                                                <td style="{{ $cellBorder }} padding: 2px; text-align: center;">{{ $cleanVal($sub->storage_period) }}</td>
                                                <td style="{{ $cellBorder }} padding: 2px; text-align: center; font-weight: bold;">{{ $cleanVal($sub->total_period) }}</td>
                                            @endif
                                            <td style="{{ $cellBorder }} padding: 2px 4px; text-align: left;">{{ $cleanVal($sub->remarks ?: $root->remarks) }}</td>
                                        </tr>
                                    @elseif($item['type'] === 'record')
                                        @php $rec = $item['rec']; @endphp
                                        <tr style="vertical-align: top;">
                                            <td style="{{ $cellBorder }} text-align: left; padding: 2px 6px 2px {{ $item['indent'] ?? 20 }}px; font-size: 7px;">
                                                @if(!empty($rec->is_sub_period))
                                                    <span style="margin-right: 2px;">└</span>
                                                @endif
                                                {{ $cleanVal($rec->description) }}
                                            </td>
                                            <td style="{{ $cellBorder }} padding: 2px; text-align: center;">{{ $cleanVal($rec->date_covered) }}</td>
                                            <td style="{{ $cellBorder }} padding: 2px; text-align: center;">{{ $cleanVal($rec->volume) }}</td>
                                            <td style="{{ $cellBorder }} padding: 2px; text-align: center;">{{ $cleanVal($rec->medium) }}</td>
                                            <td style="{{ $cellBorder }} padding: 2px; text-align: center;">{{ $cleanVal($rec->restriction) }}</td>
                                            <td style="{{ $cellBorder }} padding: 2px; text-align: center;">{{ $cleanVal($rec->location) }}</td>
                                            <td style="{{ $cellBorder }} padding: 2px; text-align: center;">{{ $cleanVal($rec->frequence_use) }}</td>
                                            <td style="{{ $cellBorder }} padding: 2px; text-align: center;">{{ $cleanVal($rec->duplication) }}</td>
                                            <td style="{{ $cellBorder }} padding: 2px; text-align: center;">{{ $cleanVal($rec->time_value) }}</td>
                                            <td style="{{ $cellBorder }} padding: 2px; text-align: center;">{{ $cleanVal($rec->utility) }}</td>
                                            <td colspan="3" style="{{ $cellBorder }} padding: 2px;"></td>
                                            <td style="{{ $cellBorder }} padding: 2px;"></td>
                                        </tr>
                                    @endif
                                @endforeach

                                <!-- Tall vertical column lines extending to bottom table border -->
                                <tr style="height: {{ $computedFiller }}px;">
                                    <td style="{{ $cellBorder }}">&nbsp;</td>
                                    <td style="{{ $cellBorder }}">&nbsp;</td>
                                    <td style="{{ $cellBorder }}">&nbsp;</td>
                                    <td style="{{ $cellBorder }}">&nbsp;</td>
                                    <td style="{{ $cellBorder }}">&nbsp;</td>
                                    <td style="{{ $cellBorder }}">&nbsp;</td>
                                    <td style="{{ $cellBorder }}">&nbsp;</td>
                                    <td style="{{ $cellBorder }}">&nbsp;</td>
                                    <td style="{{ $cellBorder }}">&nbsp;</td>
                                    <td style="{{ $cellBorder }}">&nbsp;</td>
                                    <td style="{{ $cellBorder }}">&nbsp;</td>
                                    <td style="{{ $cellBorder }}">&nbsp;</td>
                                    <td style="{{ $cellBorder }}">&nbsp;</td>
                                    <td style="{{ $cellBorder }}">&nbsp;</td>
                                </tr>
                            </tbody>
                        </table>

                        <!-- LEGEND SECTION (Visible on every page) -->
                        <div style="font-size: 8px; font-family: Arial, sans-serif; margin-top: 6px; line-height: 1.35;">
                            <div style="font-weight: bold;">LEGEND:</div>
                            <div style="display: flex; gap: 30px; margin-top: 1px; padding-left: 50px;">
                                <div style="display: flex; gap: 15px;">
                                    <span style="font-weight: normal; width: 90px;">TIME VALUE:</span>
                                    <span><strong>T</strong> - Temporary &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp; <strong>P</strong> - Permanent</span>
                                </div>
                            </div>
                            <div style="display: flex; gap: 30px; margin-top: 1px; padding-left: 50px;">
                                <div style="display: flex; gap: 15px;">
                                    <span style="font-weight: normal; width: 90px;">UTILITY VALUE:</span>
                                    <span><strong>Adm</strong> - Administrative &nbsp;&nbsp;&nbsp;&nbsp; <strong>F</strong> - Fiscal &nbsp;&nbsp;&nbsp;&nbsp; <strong>L</strong> - Legal &nbsp;&nbsp;&nbsp;&nbsp; <strong>Arc</strong> - Archival</span>
                                </div>
                            </div>
                        </div>

                        <!-- SIGNATURE BLOCK (Visible on the last page) -->
                        @if($isLastPage)
                            <div style="display: flex; justify-content: space-between; font-size: 8.5px; font-family: Arial, sans-serif; margin-top: 20px;">
                                <div style="width: 30%; text-align: center;">
                                    <div style="font-weight: bold; text-align: left; margin-bottom: 25px;">PREPARED BY:</div>
                                    <div style="border-bottom: 1.5px solid #000; width: 90%; margin: 0 auto; font-weight: bold; font-size: 9px; min-height: 13px;">
                                        {{ $cleanVal($preparedBy) }}
                                    </div>
                                    <div style="font-size: 8px; margin-top: 3px;">
                                        {{ $cleanVal($preparedPosition) ?: 'Name and Position' }}
                                    </div>
                                </div>
                                <div style="width: 30%; text-align: center;">
                                    <div style="font-weight: bold; text-align: left; margin-bottom: 25px;">ASSISTED BY:</div>
                                    <div style="border-bottom: 1.5px solid #000; width: 90%; margin: 0 auto; font-weight: bold; font-size: 9px; min-height: 13px;">
                                        {{ $cleanVal($assistedBy) }}
                                    </div>
                                    <div style="font-size: 8px; margin-top: 3px;">
                                        {{ $cleanVal($assistedPosition) ?: 'NAP Records Management Analyst' }}
                                    </div>
                                </div>
                                <div style="width: 30%; text-align: center;">
                                    <div style="font-weight: bold; text-align: left; margin-bottom: 25px;">APPROVED BY:</div>
                                    <div style="border-bottom: 1.5px solid #000; width: 90%; margin: 0 auto; font-weight: bold; font-size: 9px; min-height: 13px;">
                                        {{ $cleanVal($approvedBy) }}
                                    </div>
                                    <div style="font-size: 8px; margin-top: 3px;">
                                        {{ $cleanVal($approvedPosition) ?: 'Chief of the Division/Department' }}
                                    </div>
                                </div>
                            </div>
                        @endif

                        <!-- BOTTOM PAGE NUMBER -->
                        <div style="text-align: right; font-size: 8px; font-family: Arial, sans-serif; margin-top: 10px;">
                            Page {{ $pageIndex + 1 }} of {{ $totalPages }} {{ $totalPages === 1 ? 'Page' : 'Pages' }}
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <!-- VIEW / EDIT SUBJECT MODAL -->
    @if($showEditSubjectModal)
        <div class="modal-overlay" wire:click.self="closeEditSubjectModal">
            <div class="modal-dialog" style="max-width: 900px; width: 100%;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; border-bottom: 1px solid #e2e8f0; padding-bottom: 12px;">
                    <div>
                        <div style="display: flex; align-items: center; gap: 8px;">
                            <h3 style="margin: 0; font-size: 16px; font-weight: 800; color: #0f172a;">
                                {{ $isEditingSubject ? ($editingIsBatchSubPeriod ? 'Edit Batch Item Record' : 'Edit Record Subject') : ($editingIsBatchSubPeriod ? 'View Batch Item Record' : 'View Record Subject') }}
                            </h3>
                            @if($isEditingSubject)
                                <span style="display: inline-flex; align-items: center; gap: 5px; font-size: 10.5px; font-weight: 800; color: #b45309; background: #fef3c7; border: 1px solid #fde68a; padding: 2px 8px; border-radius: 9999px;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 3a2.85 2.83 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5Z"/><path d="m15 5 4 4"/></svg>
                                    EDITING
                                </span>
                            @else
                                <span style="display: inline-flex; align-items: center; gap: 5px; font-size: 10.5px; font-weight: 800; color: #1e40af; background: #eff6ff; border: 1px solid #bfdbfe; padding: 2px 8px; border-radius: 9999px;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                    VIEW ONLY
                                </span>
                            @endif
                        </div>
                        <p style="margin: 2px 0 0 0; font-size: 12px; color: #64748b;">
                            {{ $isEditingSubject ? ($editingIsBatchSubPeriod ? 'Update volume, dates, or classifications for this batch item.' : 'Update and fix details, typos, or classifications for this record.') : 'Inspect record details, classifications, and storage parameters.' }}
                        </p>
                    </div>
                    <button type="button" wire:click="closeEditSubjectModal" style="background: none; border: none; font-size: 18px; cursor: pointer; color: #64748b; display: flex; align-items: center; justify-content: center; padding: 4px; border-radius: 6px;" title="Close Modal">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                    </button>
                </div>

                <form wire:submit.prevent="saveEditSubject" style="display: flex; flex-direction: column; gap: 14px;">
                    @php
                        $canEditFields = $isEditingSubject && $canEditDescription;
                        $fieldStyle = !$canEditFields ? 'background: #f8fafc; cursor: default; color: #1e293b; border-color: #e2e8f0;' : '';
                    @endphp

                    <!-- Subject Description -->
                    <div>
                        <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 4px;">
                            <label style="font-size: 12px; font-weight: 700; color: #334155;">{{ $editingIsBatchSubPeriod ? 'Batch Item Name' : 'Subject / Description' }}</label>
                            @if(!$canEditDescription || $editingIsBatchSubPeriod)
                                <span title="{{ $editingIsBatchSubPeriod ? 'Batch item name is generated automatically' : 'You do not have clearance to edit this record\'s description' }}" style="display: inline-flex; align-items: center; gap: 4px; font-size: 11px; font-weight: 600; color: #94a3b8; background: #f1f5f9; padding: 2px 8px; border-radius: 9999px; border: 1px solid #cbd5e1;">
                                    <i class="fa-solid fa-lock" style="font-size: 10px;"></i> {{ $editingIsBatchSubPeriod ? 'Auto' : 'Locked' }}
                                </span>
                            @endif
                        </div>
                        @if($canEditFields && !$editingIsBatchSubPeriod)
                            <textarea wire:model="editSubjectDescription" rows="2" class="nap-form-control" placeholder="Enter record subject title or description" required></textarea>
                        @else
                            <textarea wire:model="editSubjectDescription" rows="2" class="nap-form-control" readonly disabled style="{{ $fieldStyle }} font-weight: 600;" title="{{ $editingIsBatchSubPeriod ? 'Batch item title is formatted from the batch series' : 'View mode or locked' }}"></textarea>
                        @endif
                    </div>

                    <!-- 2-COLUMN MAIN CONTENT (Left: Storage & Classification | Right: Duplication List) -->
                    <div style="display: grid; grid-template-columns: minmax(0, 1.35fr) minmax(260px, 0.95fr); gap: 14px; align-items: stretch;">
                        <!-- Left Column: Storage & Classification -->
                        <div style="display: flex; flex-direction: column; gap: 14px;">
                            <!-- ── SECTION: Storage & Coverage ── -->
                            <div style="border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden; background: #ffffff;">
                                <div style="display: flex; align-items: center; gap: 8px; padding: 8px 14px; background: #f8fafc; border-bottom: 1px solid #e2e8f0;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                    <span style="font-size: 10.5px; font-weight: 800; color: #64748b; text-transform: uppercase; letter-spacing: 0.06em;">Storage &amp; Coverage</span>
                                </div>
                                <div style="padding: 12px 14px; display: flex; flex-direction: column; gap: 10px;">
                                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                                        <div>
                                            <label style="font-size: 12px; font-weight: 700; color: #334155; display: block; margin-bottom: 4px;">Period Covered / Inclusive Dates</label>
                                            <input type="text" wire:model="editSubjectDateCovered" class="nap-form-control" placeholder="e.g. 2020-2024 or 2023" style="{{ $fieldStyle }}" {{ !$canEditFields ? 'readonly disabled' : '' }}>
                                        </div>
                                        <div>
                                            <label style="font-size: 12px; font-weight: 700; color: #334155; display: block; margin-bottom: 4px;">Volume Amount &amp; Unit</label>
                                            <input type="text" wire:model="editSubjectVolume" class="nap-form-control" placeholder="e.g. 2 papers, 1 box, 2 bundles" style="{{ $fieldStyle }}" {{ !$canEditFields ? 'readonly disabled' : '' }}>
                                        </div>
                                    </div>
                                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                                        <div>
                                            <label style="font-size: 12px; font-weight: 700; color: #334155; display: block; margin-bottom: 4px;">Location of Records</label>
                                            <input type="text" wire:model="editSubjectLocation" class="nap-form-control" placeholder="e.g. Cabinet 2L, Shelf 3" style="{{ $fieldStyle }}" {{ !$canEditFields ? 'readonly disabled' : '' }}>
                                        </div>
                                        <div>
                                            <label style="font-size: 12px; font-weight: 700; color: #334155; display: block; margin-bottom: 4px;">Records Medium</label>
                                            <select wire:model="editSubjectMedium" class="nap-form-control" style="{{ $fieldStyle }}" {{ !$canEditFields ? 'disabled' : '' }}>
                                                <option value="" {{ empty($editSubjectMedium) ? 'selected' : '' }}>Select Medium...</option>
                                                @foreach($mediaList as $med)
                                                    <option value="{{ $med->id }}" {{ (string)$editSubjectMedium === (string)$med->id ? 'selected' : '' }}>{{ $med->medium_name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- ── SECTION: Classification ── -->
                            <div style="border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden; background: #ffffff;">
                                <div style="display: flex; align-items: center; gap: 8px; padding: 8px 14px; background: #f8fafc; border-bottom: 1px solid #e2e8f0;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"/><line x1="7" y1="7" x2="7.01" y2="7"/></svg>
                                    <span style="font-size: 10.5px; font-weight: 800; color: #64748b; text-transform: uppercase; letter-spacing: 0.06em;">Classification</span>
                                </div>
                                <div style="padding: 12px 14px; display: flex; flex-direction: column; gap: 10px;">
                                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px;">
                                        <div>
                                            <label style="font-size: 12px; font-weight: 700; color: #334155; display: block; margin-bottom: 4px;">Restriction / Access</label>
                                            <select wire:model="editSubjectRestriction" class="nap-form-control" style="{{ $fieldStyle }}" {{ !$canEditFields ? 'disabled' : '' }}>
                                                <option value="" {{ empty($editSubjectRestriction) ? 'selected' : '' }}>Select Restriction...</option>
                                                @foreach($restrictionsList as $rest)
                                                    <option value="{{ $rest->restriction_value }}" {{ $editSubjectRestriction === $rest->restriction_value ? 'selected' : '' }}>{{ $rest->restriction_value }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label style="font-size: 12px; font-weight: 700; color: #334155; display: block; margin-bottom: 4px;">Frequency of Use</label>
                                            <select wire:model="editSubjectFrequency" class="nap-form-control" style="{{ $fieldStyle }}" {{ !$canEditFields ? 'disabled' : '' }}>
                                                <option value="" {{ empty($editSubjectFrequency) ? 'selected' : '' }}>Select Frequency...</option>
                                                @foreach($frequenciesList as $freq)
                                                    <option value="{{ $freq->freq_type }}" {{ $editSubjectFrequency === $freq->freq_type ? 'selected' : '' }}>{{ $freq->freq_type }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                    </div>
                                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 12px; align-items: start;">
                                        <div>
                                            <label style="font-size: 12px; font-weight: 700; color: #334155; display: block; margin-bottom: 4px;">Time Value (T/P)</label>
                                            <select wire:model="editSubjectTimeValue" class="nap-form-control" style="{{ $fieldStyle }}" {{ !$canEditFields ? 'disabled' : '' }}>
                                                @foreach($timeValuesList as $tv)
                                                    <option value="{{ $tv->char_value }}" {{ $editSubjectTimeValue === $tv->char_value ? 'selected' : '' }}>{{ $tv->char_value }} — {{ $tv->description }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div>
                                            <label style="font-size: 12px; font-weight: 700; color: #334155; display: block; margin-bottom: 4px;">Utility Value</label>
                                            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 6px;">
                                                @foreach($utilityValuesList as $uv)
                                                    <label style="display: flex; align-items: center; gap: 6px; font-size: 12px; font-weight: 600; padding: 7px 10px; border-radius: 8px; border: 1px solid {{ !$canEditFields ? '#e2e8f0' : '#cbd5e1' }}; background: {{ !$canEditFields ? '#f8fafc' : '#ffffff' }}; color: {{ !$canEditFields ? '#64748b' : '#334155' }}; cursor: {{ !$canEditFields ? 'default' : 'pointer' }}; box-sizing: border-box;">
                                                        <input type="checkbox" wire:model="editSubjectUtilities" value="{{ $uv->id }}" {{ !$canEditFields ? 'disabled' : '' }} style="accent-color: #2563eb; width: 14px; height: 14px; cursor: {{ !$canEditFields ? 'default' : 'pointer' }}; margin: 0;">
                                                        <span style="white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">{{ $uv->utility_name }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Right Column: Duplication List Layout -->
                        <div style="display: flex; flex-direction: column;">
                            <div style="border: 1px solid #e2e8f0; border-radius: 10px; overflow: hidden; background: #ffffff; display: flex; flex-direction: column; height: 100%;">
                                <div style="display: flex; align-items: center; justify-content: space-between; padding: 8px 14px; background: #f8fafc; border-bottom: 1px solid #e2e8f0;">
                                    <div style="display: flex; align-items: center; gap: 8px;">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#64748b" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><rect x="9" y="9" width="13" height="13" rx="2" ry="2"/><path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"/></svg>
                                        <span style="font-size: 10.5px; font-weight: 800; color: #64748b; text-transform: uppercase; letter-spacing: 0.06em;">Duplication</span>
                                    </div>
                                    <span style="font-size: 11px; font-weight: 700; color: #1e40af; background: #eff6ff; padding: 1px 7px; border-radius: 9999px; border: 1px solid #bfdbfe;">
                                        {{ count($editSubjectDuplicates) }} {{ count($editSubjectDuplicates) === 1 ? 'Office' : 'Offices' }}
                                    </span>
                                </div>

                                <div style="padding: 12px 14px; flex: 1; display: flex; flex-direction: column; gap: 10px;">
                                    <p style="margin: 0; font-size: 11px; color: #64748b;">
                                        Offices holding duplicate copies:
                                    </p>

                                    <!-- Duplication Vertical List -->
                                    <div style="flex: 1; max-height: 290px; overflow-y: auto; display: flex; flex-direction: column; gap: 6px; padding-right: 2px;">
                                        @forelse($editSubjectDuplicates as $dIdx => $dOff)
                                            @php
                                                $offObj = collect($officesList)->firstWhere('office_code', $dOff);
                                                $offName = $offObj->office_name ?? $dOff;
                                            @endphp
                                            <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 7px 10px;">
                                                <div style="display: flex; align-items: center; gap: 8px; min-width: 0;">
                                                    <span style="display: inline-block; width: 6px; height: 6px; border-radius: 50%; background: #3b82f6; flex-shrink: 0;"></span>
                                                    <div style="min-width: 0;">
                                                        <div style="font-size: 12px; font-weight: 700; color: #1e293b;">
                                                            {{ $dOff }}
                                                        </div>
                                                        @if($offName !== $dOff)
                                                            <div style="font-size: 11px; color: #64748b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="{{ $offName }}">
                                                                {{ $offName }}
                                                            </div>
                                                        @endif
                                                    </div>
                                                </div>
                                                @if($canEditFields)
                                                    <button type="button" wire:click="removeEditDuplicateOffice({{ $dIdx }})" title="Remove office" style="border: none; background: #fee2e2; color: #dc2626; border-radius: 4px; width: 22px; height: 22px; display: flex; align-items: center; justify-content: center; cursor: pointer; font-size: 12px; flex-shrink: 0; font-weight: bold;">&times;</button>
                                                @endif
                                            </div>
                                        @empty
                                            <div style="padding: 24px 12px; text-align: center; color: #94a3b8; font-size: 12px; font-style: italic; background: #f8fafc; border: 1px dashed #cbd5e1; border-radius: 8px;">
                                                No duplicate offices recorded
                                            </div>
                                        @endforelse
                                    </div>

                                    @if($canEditFields)
                                        <div style="border-top: 1px solid #f1f5f9; padding-top: 8px; margin-top: auto;">
                                            <label style="font-size: 11px; font-weight: 700; color: #475569; display: block; margin-bottom: 4px;">+ Add Duplicate Office</label>
                                            <select wire:change="addEditDuplicateOffice($event.target.value); $event.target.value = '';" class="nap-form-control" style="font-size: 11.5px; padding: 4px 8px; cursor: pointer; width: 100%;">
                                                <option value="">Select office...</option>
                                                @foreach($officesList as $off)
                                                    @if(!in_array($off->office_code, $editSubjectDuplicates))
                                                        <option value="{{ $off->office_code }}">{{ $off->office_code }} — {{ $off->office_name }}</option>
                                                    @endif
                                                @endforeach
                                            </select>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Attached File / View File -->
                    @if($hasAttachedFile)
                        <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 14px; display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                            <div style="display: flex; align-items: center; gap: 10px; min-width: 0;">
                                <div style="width: 36px; height: 36px; border-radius: 8px; background: #eff6ff; color: #2563eb; display: flex; align-items: center; justify-content: center; flex-shrink: 0; border: 1px solid #dbeafe;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="16" y1="13" x2="8" y2="13"/><line x1="16" y1="17" x2="8" y2="17"/><polyline points="10 9 9 9 8 9"/></svg>
                                </div>
                                <div style="min-width: 0;">
                                    <div style="display: flex; align-items: center; gap: 6px;">
                                        <span style="font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.03em;">Attached Record File</span>
                                        @if($attachedFileSize)
                                            <span style="font-size: 10px; font-weight: 600; color: #94a3b8; background: #e2e8f0; padding: 1px 5px; border-radius: 4px;">{{ $attachedFileSize }}</span>
                                        @endif
                                    </div>
                                    <div style="font-size: 13px; font-weight: 600; color: #1e293b; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;" title="{{ $attachedFileName }}">
                                        {{ $attachedFileName }}
                                    </div>
                                </div>
                            </div>
                            <a href="{{ $attachedFileUrl }}" target="_blank" rel="noopener noreferrer" class="nap-btn nap-btn-primary" style="display: inline-flex; align-items: center; gap: 6px; font-size: 12px; padding: 6px 14px; text-decoration: none; flex-shrink: 0; white-space: nowrap;">
                                <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
                                View File
                            </a>
                        </div>
                    @endif

                    @include('pages.rdp.reports.partials.edit-access-request-banner', [
                        'hasPermanentEdit' => $canEditDescription && !$hasApprovedEditGrant,
                        'requestSubmitAction' => 'submitRecordEditRequest',
                    ])

                    <!-- Footer Action Bar -->
                    <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 14px; border-top: 1px solid #e2e8f0; padding-top: 12px;">
                        <div>
                            @if($canCancelRecord)
                                <button type="button" wire:click="cancelRecord" wire:confirm="Are you sure you want to cancel this record? This will remove it from NAP Form 1." class="nap-btn" style="background: #fee2e2; color: #dc2626; border: 1px solid #fecaca; font-size: 12px; padding: 6px 12px;">
                                    Cancel Record
                                </button>
                            @endif
                        </div>
                        <div style="display: flex; gap: 10px; align-items: center;">
                            @if(!$isEditingSubject)
                                <button type="button" wire:click="closeEditSubjectModal" class="nap-btn nap-btn-secondary" style="font-size: 12px; padding: 6px 14px;">Close</button>
                                @if($canEditDescription)
                                    <button type="button" wire:click="enableEditSubject" class="nap-btn nap-btn-primary" style="display: inline-flex; align-items: center; gap: 5px; font-size: 12px; padding: 6px 14px;">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M11 4H4a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2v-7"/><path d="M18.5 2.5a2.121 2.121 0 0 1 3 3L12 15l-4 1 1-4 9.5-9.5z"/></svg>
                                        Edit
                                    </button>
                                @endif
                            @else
                                <button type="button" wire:click="cancelEditSubject" class="nap-btn nap-btn-secondary" style="font-size: 12px; padding: 6px 14px;">Cancel Edit</button>
                                <button type="submit" class="nap-btn nap-btn-primary" style="font-size: 12px; padding: 6px 14px;">Save Changes</button>
                            @endif
                        </div>
                    </div>
                </form>
            </div>
        </div>
    @endif

    <!-- CREATE FORM MODAL -->
    @if($showClusterModal)
        <div class="modal-overlay" wire:click.self="closeClusterModal">
            <div class="modal-dialog">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; border-bottom: 1px solid #e2e8f0; padding-bottom: 12px;">
                    <h3 style="margin: 0; font-size: 16px; font-weight: 800; color: #0f172a;">Create Inventory Submission Form</h3>
                    <button type="button" wire:click="closeClusterModal" style="background: none; border: none; font-size: 18px; cursor: pointer; color: #64748b; display: flex; align-items: center; justify-content: center; padding: 4px; border-radius: 6px;" title="Close Modal">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                    </button>
                </div>

                <div style="display: flex; flex-direction: column; gap: 14px;">
                    <div style="background: #eff6ff; border: 1px solid #bfdbfe; border-radius: 8px; padding: 12px 16px; font-size: 13px; color: #1e40af; font-weight: 600; display: flex; align-items: center; gap: 8px;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m7.5 4.27 9 5.15"></path><path d="M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z"></path><path d="m3.3 7 8.7 5 8.7-5"></path><path d="M12 22V12"></path></svg>
                        <span>Packaging <strong>{{ count($selectedIds) }}</strong> selected inventory records into a submission form.</span>
                    </div>

                    <div>
                        <label style="font-size: 12.5px; font-weight: 700; color: #334155; display: block; margin-bottom: 4px;">Form Name</label>
                        <input type="text" wire:model="clusterName" class="form-control" style="width: 100%; padding: 9px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 13px; outline: none; box-sizing: border-box;">
                    </div>

                    <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 10px;">
                        <button type="button" wire:click="closeClusterModal" class="nap-btn nap-btn-secondary">Cancel</button>
                        <button type="button" wire:click="submitClusterCreation" class="nap-btn nap-btn-primary">Confirm & Create Form</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>