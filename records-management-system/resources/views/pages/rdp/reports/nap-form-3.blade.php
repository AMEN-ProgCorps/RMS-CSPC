<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Carbon\Carbon;
use App\Services\RdpRetentionService;

new #[Layout('layouts.rdp')] #[Title('Records Disposition Program - NAP Form 3')] class extends Component {
    use \App\Traits\WithEditAccessRequest;

    public string $search = '';
    public string $officeFilter = ''; // '' for all, or office_code
    public string $retentionFilter = ''; // 'all', 'temporary'
    
    // Checkbox selections & feedback messages
    public array $selectedIds = [];
    public array $seriesSelectionMode = [];
    public array $selectedSubjectIds = [];
    public bool $selectAll = false;
    public string $errorMessage = '';
    public string $successMessage = '';

    // Cluster Creation Modal Properties
    public bool $showClusterModal = false;
    public string $clusterName = '';
    public string $clusterNotes = '';

    // Print Modal Properties
    public bool $showPrintModal = false;

    // View Modal Properties
    public bool $showViewModal = false;
    public ?object $viewSeriesData = null;

    // Edit Subject Modal Properties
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

    // Printable Custom Header & Signature Fields (NAP Form 3 Revised 2012)
    public string $agencyName = 'Camarines Sur Polytechnic Colleges';
    public string $agencyAddress = 'San Miguel, Nabua, Camarines Sur';
    public string $telephoneNumber = '(054) 288-1534 loc. 113';
    public string $orgUnit = 'Records Management Unit';
    public string $personInCharge = 'Gennica Aprille S. Penetrante';
    public string $datePrepared = '';

    // Signatories (NAP Form 3 Revised 2012 Official PDF)
    public string $preparedBy = 'Gennica Aprille S. Penetrante';
    public string $preparedPosition = '';
    public string $approvedBy = '';
    public string $approvedPosition = '';
    public bool $includeDescriptionOnPrint = false;

    /**
     * Initializes component state, authorization gates, and default configurations.
     * @return void
     */
    public function mount(): void
    {
        $user = Auth::user();
        $perms = $user?->permissions;

        // Access clearance check
        if (!$perms || (!(bool)($perms->is_sadm ?? false) && !(bool)($perms->can_rdp_access_reports ?? true))) {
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
        }

        if ($details) {
            $fullName = trim(($details->first_name ?? '') . ' ' . ($details->last_name ?? ''));
            if ($fullName) {
                $this->preparedBy = $fullName;
                $this->personInCharge = $fullName;
            }
        }

        $sysTable = \Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
        $this->includeDescriptionOnPrint = (\Illuminate\Support\Facades\DB::table($sysTable)->where('key', 'rdp_include_description_on_print')->value('value') === 'true');

        // Synchronize retention expiration ONCE on page load (not on every Livewire render)
        RdpRetentionService::syncTransferredRecords();

        if (request()->has('search')) {
            $this->search = trim((string)request()->query('search'));
        }
    }

    // Cached table name lookups (resolved once, reused on every render)
    private ?string $_officesTable = null;
    private ?string $_sysTable = null;

    /**
     * Retrieves and populates offices table data.
     * @return string
     */
    private function getOfficesTable(): string
    {
        return $this->_officesTable ??= (\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office');
    }

    /**
     * Retrieves and populates sys table data.
     * @return string
     */
    private function getSysTable(): string
    {
        return $this->_sysTable ??= (\Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings');
    }

    private ?array $_dropdownLists = null;

    /**
     * Retrieves and populates dropdown lists data.
     * @return array
     */
    private function getDropdownLists(): array
    {
        if (!$this->showEditSubjectModal) {
            return [
                'mediaList'         => collect(),
                'restrictionsList'  => collect(),
                'frequenciesList'   => collect(),
                'timeValuesList'    => collect(),
                'utilityValuesList' => collect(),
            ];
        }

        return $this->_dropdownLists ??= [
            'mediaList'         => DB::table('rdp_recorded_value')->orderBy('medium_name', 'asc')->get(),
            'restrictionsList'  => DB::table('rdp_restriction_type')->orderBy('restriction_value', 'asc')->get(),
            'frequenciesList'   => DB::table('rdp_frequence_use')->orderBy('freq_type', 'asc')->get(),
            'timeValuesList'    => DB::table('rdp_time_value')->orderBy('char_value', 'asc')->get(),
            'utilityValuesList' => DB::table('rdp_utility_medium')->orderBy('utility_name', 'asc')->get(),
        ];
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

            // Only records transferred to NAP Form 3 (expired)
            $query = DB::table('rdp_record')
                ->where('rdp_record.is_draft', false)
                ->where('rdp_record.is_active', true)
                ->where('rdp_record.transferred_to_nap3', true);

            if ($effectiveOffice) {
                $query->where(function($q) use ($effectiveOffice) {
                    $q->where('rdp_record.office_own', $effectiveOffice)
                      ->orWhereExists(function($sub) use ($effectiveOffice) {
                          $sub->select(DB::raw(1))
                              ->from('rdp_duplication_section')
                              ->whereColumn('rdp_duplication_section.dup_id_manager', 'rdp_record.duplication_id')
                              ->where('rdp_duplication_section.office_code', $effectiveOffice);
                      });
                });
            }

            if (!empty($this->search)) {
                $this->applySearchFilter($query, [
                    'rdp_record.description',
                    'rdp_record.volume',
                    'rdp_record.records_location',
                ]);
            }

            // Exclude records already packaged in active NAP 3 disposal clusters
            $lockedRecordIds = DB::table('rdp_grouped_record')
                ->join('rdp_pending_record', 'rdp_grouped_record.group_head', '=', 'rdp_pending_record.cluster_id')
                ->where('rdp_grouped_record.is_active', true)
                ->where('rdp_pending_record.is_active', true)
                ->where('rdp_pending_record.is_for_nap_three', true)
                ->whereIn('rdp_pending_record.status_id', [1, 2, 4, 5])
                ->pluck('rdp_grouped_record.record_id')
                ->all();

            if (!empty($lockedRecordIds)) {
                $query->whereNotIn('rdp_record.id', $lockedRecordIds);
            }

            $allRecords = $query->select('rdp_record.id', 'rdp_record.record_series_id')->get();
            $this->selectedIds = array_map('strval', $allRecords->pluck('id')->toArray());

            // Mark all series as 'series' mode
            $this->seriesSelectionMode = [];
            foreach ($allRecords->pluck('record_series_id')->filter()->unique() as $sId) {
                $this->seriesSelectionMode[(string)$sId] = 'series';
            }
            $this->selectedSubjectIds = [];
        } else {
            $this->selectedIds = [];
            $this->seriesSelectionMode = [];
            $this->selectedSubjectIds = [];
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
        $strChildIds = array_map('strval', $childRecordIds);
        $seriesKey = (string)$seriesId;

        // Check if currently selected in 'series' mode or all child IDs are currently selected
        $isCurrentlyChecked = ($this->seriesSelectionMode[$seriesKey] ?? null) === 'series'
            || (!empty($strChildIds) && empty(array_diff($strChildIds, $this->selectedIds)));

        if ($isCurrentlyChecked) {
            // Deselect series and its child records
            $this->selectedIds = array_values(array_diff($this->selectedIds, $strChildIds));
            unset($this->seriesSelectionMode[$seriesKey]);
            foreach ($strChildIds as $id) {
                unset($this->selectedSubjectIds[$id]);
            }
            // Clean up any sub-series modes that reference this series
            foreach ($this->seriesSelectionMode as $key => $mode) {
                if ($key !== $seriesKey) {
                    // Check if this key's records are a subset of what we just removed
                    // No DB needed — just clear modes whose records are all gone
                }
            }
        } else {
            // Select whole series: all child records included in cluster
            $this->selectedIds = array_values(array_unique(array_merge($this->selectedIds, $strChildIds)));
            $this->seriesSelectionMode[$seriesKey] = 'series';
            foreach ($strChildIds as $id) {
                unset($this->selectedSubjectIds[$id]);
            }
        }
    }

    /**
     * Toggles the subject selection setting or state.
     *
     * @param int $recordId
     * @param int $seriesId
     * @param array $allSeriesRecordIds
     *
     * @return void
     */
    public function toggleSubjectSelection(int $recordId, int $seriesId, array $allSeriesRecordIds = []): void
    {
        $recIdStr = (string)$recordId;
        $seriesKey = (string)$seriesId;
        $isRecSelected = in_array($recIdStr, $this->selectedIds, true) && !empty($this->selectedSubjectIds[$recIdStr]);

        // If the series was in 'series' mode, convert all its records to explicit subjects first
        if (($this->seriesSelectionMode[$seriesKey] ?? null) === 'series' && !empty($allSeriesRecordIds)) {
            foreach ($allSeriesRecordIds as $rid) {
                $ridStr = (string)$rid;
                if (in_array($ridStr, $this->selectedIds, true)) {
                    $this->selectedSubjectIds[$ridStr] = true;
                }
            }
            $this->seriesSelectionMode[$seriesKey] = 'subjects';
        }

        if ($isRecSelected) {
            $this->selectedIds = array_values(array_diff($this->selectedIds, [$recIdStr]));
            unset($this->selectedSubjectIds[$recIdStr]);

            $strChildIds = array_map('strval', $allSeriesRecordIds);
            if (empty(array_intersect($strChildIds, $this->selectedIds))) {
                unset($this->seriesSelectionMode[$seriesKey]);
            } else {
                $this->seriesSelectionMode[$seriesKey] = 'subjects';
            }
        } else {
            $this->selectedIds[] = $recIdStr;
            $this->selectedIds = array_values(array_unique($this->selectedIds));
            $this->selectedSubjectIds[$recIdStr] = true;
            $this->seriesSelectionMode[$seriesKey] = 'subjects';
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
            $this->errorMessage = 'You do not have clearance to create or generate NAP Form 3.';
            return;
        }

        if (empty($this->selectedIds)) {
            $this->errorMessage = 'Please select at least one expired record to create a disposal form.';
            return;
        }

        $userOffice = Auth::user()?->details?->office?->office_code ?? Auth::user()?->details?->office_code ?? 'OFFICE';
        $this->clusterName = 'Disposal Authority Form — ' . $userOffice . ' (' . Carbon::now()->format('Y-m-d') . ')';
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
            $this->errorMessage = 'You do not have clearance to create or generate NAP Form 3.';
            return;
        }

        if (empty($this->selectedIds)) {
            $this->errorMessage = 'Please select at least one expired record to create a disposal form.';
            return;
        }

        try {
            DB::beginTransaction();

            $user = Auth::user();
            $userOffice = $user?->details?->office?->office_code ?? $user?->details?->office_code ?? null;

            $mainPendingTbl = \Illuminate\Support\Facades\Schema::hasTable('rdp_main_pending_id') ? 'rdp_main_pending_id' : 'main_pending_id';
            $mainPendingId = DB::table($mainPendingTbl)->insertGetId([
                'status'     => 'UNUSED',
                'is_active'  => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('rdp_pending_record')->insert([
                'cluster_id'       => $mainPendingId,
                'cluster_name'     => trim($this->clusterName) ?: ('Disposal Authority Form — ' . ($userOffice ?: 'OFFICE') . ' (' . now()->format('Y-m-d') . ')'),
                'status_id'        => 1, // Pending Verification
                'office'           => $userOffice,
                'created_by'       => $user?->id,
                'is_for_nap_one'   => false,
                'is_for_nap_three' => true,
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

            // Safe lock: ensure none of the selected records are already part of an active NAP 3 cluster
            $alreadyPackaged = DB::table('rdp_grouped_record')
                ->join('rdp_pending_record', 'rdp_grouped_record.group_head', '=', 'rdp_pending_record.cluster_id')
                ->whereIn('rdp_grouped_record.record_id', $validRecordIds)
                ->where('rdp_grouped_record.is_active', true)
                ->where('rdp_pending_record.is_active', true)
                ->where('rdp_pending_record.is_for_nap_three', true)
                ->whereIn('rdp_pending_record.status_id', [1, 2, 4, 5])
                ->select(['rdp_grouped_record.record_id', 'rdp_pending_record.cluster_name'])
                ->get();

            if ($alreadyPackaged->isNotEmpty()) {
                $firstLocked = $alreadyPackaged->first();
                $this->errorMessage = "Record #{$firstLocked->record_id} is already packaged in active disposal form '{$firstLocked->cluster_name}'. Please refresh the page.";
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

            $this->successMessage = 'Disposal Authority form created successfully! It is now available under Pending / List for disposal verification.';
            $this->selectedIds = [];
            $this->seriesSelectionMode = [];
            $this->selectedSubjectIds = [];
            $this->selectAll = false;
            $this->closeClusterModal();
        } catch (\Exception $e) {
            DB::rollBack();
            $this->errorMessage = 'Failed to create disposal form: ' . $e->getMessage();
        }
    }

    /**
     * Displays the print modal.
     *
     * @param array $specificIds
     * @param array $selectionModes
     * @param array $subjectIds
     *
     * @return void
     */
    public function openPrintModal(array $specificIds = [], array $selectionModes = [], array $subjectIds = []): void
    {
        $perms = Auth::user()?->permissions;
        if (!($perms->is_sadm ?? false) && !(bool)($perms->can_rdp_generate_reports ?? true)) {
            $this->errorMessage = 'You do not have clearance to generate or print NAP Form 3.';
            return;
        }

        if (!empty($specificIds)) {
            $this->selectedIds = array_values(array_unique(array_map('strval', $specificIds)));
        }
        if (!empty($selectionModes)) {
            $this->seriesSelectionMode = $selectionModes;
        }
        if (!empty($subjectIds)) {
            $this->selectedSubjectIds = $subjectIds;
        }

        $sysTable = $this->getSysTable();
        $this->includeDescriptionOnPrint = (\Illuminate\Support\Facades\DB::table($sysTable)->where('key', 'rdp_include_description_on_print')->value('value') === 'true');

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
     * Resets record and clears active selections.
     * @return void
     */
    public function cancelRecord(): void
    {
        if (!$this->editingSubjectId) return;

        if (!$this->canCancelRecord) {
            $this->errorMessage = 'You do not have clearance to cancel records on NAP Form 3.';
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
                    'changes'      => 'Canceled Batch Sub-Period Record (ID: ' . $this->editingPeriodId . ') of Record ID: ' . $this->editingSubjectId . ' via NAP Form 3',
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
                'changes'      => 'Canceled Subject Record via NAP Form 3: "' . ($record->description ?? '') . '" (ID: ' . $this->editingSubjectId . ')',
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
            ? 'NAP Form 3: ' . $this->editSubjectDescription
            : 'NAP Form 3 Record #' . $this->editingSubjectId;
        $this->submitEditAccessRequestFor('rdp', 'rdp_record', (string) $this->editingSubjectId, $label);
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
        $this->seriesSelectionMode = [];
        $this->selectedSubjectIds = [];
        $this->selectAll = false;
    }

    // --- Helper Compilers for Summary Rows & Print Sheet ---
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
                $text = (in_array($c->month, [6, 7])) ? $c->format('F Y') : $c->format('M Y');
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
     * @param &$rootDates $arg
     * @param &$rootVols $arg
     * @param &$rootMediums $arg
     * @param &$rootRestrictions $arg
     * @param &$rootLocs $arg
     * @param &$rootFreqs $arg
     * @param &$rootDups $arg
     * @param &$rootTimes $arg
     * @param &$rootUtils $arg
     * @param &$allLocs $arg
     * @param &$allVols $arg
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
        &$rootDates = null,
        &$rootVols = null,
        &$rootMediums = null,
        &$rootRestrictions = null,
        &$rootLocs = null,
        &$rootFreqs = null,
        &$rootDups = null,
        &$rootTimes = null,
        &$rootUtils = null,
        &$allLocs = null,
        &$allVols = null,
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

            // Collect expired periods for all records in this group
            $groupPeriods = [];
            foreach ($group as $r) {
                $rPeriods = $periods[$r->id] ?? collect();
                $periodIndices = [];
                foreach ($rPeriods->values() as $idx => $origP) {
                    $periodIndices[$origP->id] = $idx + 1;
                }
                $isRecordBatch = (bool)($r->ispartof_batch ?? false) || $rPeriods->count() > 1;

                if ($isRecordBatch) {
                    $expiredP = $rPeriods->filter(function($p) use ($effTotal, $effActive, $effStorage, $isPerm) {
                        return \App\Services\RdpRetentionService::isPeriodExpired(
                            $p->date_covered,
                            $p->date_covered_end ?? null,
                            $effTotal,
                            $effActive,
                            $effStorage,
                            $isPerm
                        );
                    });
                } else {
                    if (!(bool)($r->transferred_to_nap3 ?? false)) {
                        continue;
                    }
                    $expiredP = $rPeriods;
                }

                foreach ($expiredP as $p) {
                    $groupPeriods[] = [
                        'rec'            => $r,
                        'period'         => $p,
                        'original_index' => $periodIndices[$p->id] ?? 1,
                    ];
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
                if (!empty($rawDate) && !empty($rawDateEnd)) {
                    $compiledDates[] = $rawDate . ' - ' . $rawDateEnd;
                    if ($rootDates !== null) $rootDates[] = $rawDate . ' - ' . $rawDateEnd;
                } elseif (!empty($rawDate)) {
                    $compiledDates[] = $rawDate;
                    if ($rootDates !== null) $rootDates[] = $rawDate;
                } elseif (!empty($rawDateEnd)) {
                    $compiledDates[] = $rawDateEnd;
                    if ($rootDates !== null) $rootDates[] = $rawDateEnd;
                }
                $formattedDate = !empty($rawDateEnd) ? $this->formatDateRange($rawDate, $rawDateEnd) : $this->formatItemDate($rawDate);
                $recVolume = $r->volume ?: '';

                $recMedium = !empty($r->records_medium) ? ($mediumsMap[$r->records_medium] ?? (string)$r->records_medium) : '';
                $recRestriction = !empty($r->restriction) ? $r->restriction : '';
                $recFreq = !empty($r->frequence_use) ? $r->frequence_use : '';

                if (!empty($r->duplication_id) && isset($duplications[$r->duplication_id])) {
                    $dupCodes = $duplications[$r->duplication_id]->pluck('office_code')->unique()->values()->all();
                    $recDup = !empty($dupCodes) ? implode(', ', $dupCodes) : '';
                } else {
                    $recDup = '';
                }

                $uRows = ($utilities[$r->id] ?? collect())->pluck('utility_name')->all();

                $compiledVols[] = $recVolume;
                if ($rootVols !== null) $rootVols[] = $recVolume;
                $compiledMediums[] = $recMedium;
                if ($rootMediums !== null) $rootMediums[] = $recMedium;
                $compiledRestrictions[] = $recRestriction;
                if ($rootRestrictions !== null) $rootRestrictions[] = $recRestriction;
                $compiledLocs[] = $r->records_location;
                if ($rootLocs !== null) $rootLocs[] = $r->records_location;
                $compiledFreqs[] = $recFreq;
                if ($rootFreqs !== null) $rootFreqs[] = $recFreq;
                $compiledDups[] = $recDup;
                if ($rootDups !== null) $rootDups[] = $recDup;
                $compiledTimes[] = $r->time_value;
                if ($rootTimes !== null) $rootTimes[] = $r->time_value;

                $compiledUtils = array_merge($compiledUtils, $uRows);
                if ($rootUtils !== null) $rootUtils = array_merge($rootUtils, $uRows);

                if ($allLocs !== null) $allLocs[] = $r->records_location;
                if ($allVols !== null) $allVols[] = $recVolume;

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
                    'location'            => $r->records_location ?: '',
                    'frequence_use'       => $recFreq,
                    'duplication'         => $recDup,
                    'time_value'          => $r->time_value ?: '',
                    'utility'             => $this->formatItemUtility($uRows),
                    'utility_abbr'        => $this->compileUtility($uRows),
                    'is_batch'            => false,
                    'sub_periods'         => [],
                    'is_locked'           => $isChildLocked,
                    'locked_status_label' => $childLockedStatus,
                    'locked_cluster_name' => $childLockedCluster?->cluster_name,
                    'locked_cluster_id'   => $childLockedCluster?->cluster_id,
                ];
                $totalItemsCount++;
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

                    if (!empty($pStart)) $allStartDates[] = $pStart;
                    if (!empty($pEnd)) $allEndDates[] = $pEnd;

                    $rMedium = !empty($r->records_medium) ? ($mediumsMap[$r->records_medium] ?? (string)$r->records_medium) : '';
                    $rRestriction = !empty($r->restriction) ? $r->restriction : '';
                    $rFreq = !empty($r->frequence_use) ? $r->frequence_use : '';

                    if (!empty($r->duplication_id) && isset($duplications[$r->duplication_id])) {
                        $dupCodes = $duplications[$r->duplication_id]->pluck('office_code')->unique()->values()->all();
                        $rDup = !empty($dupCodes) ? implode(', ', $dupCodes) : '';
                    } else {
                        $rDup = '';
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

                    $subVol = !empty($p->volume) ? $p->volume : (!empty($r->volume) ? $r->volume : '');

                    $subPeriodItems[] = (object)[
                        'id'            => $r->id . '-sub-' . $p->id,
                        'parent_rec_id' => $r->id,
                        'period_id'     => $p->id,
                        'description'   => $subTitle,
                        'date_covered'  => $this->formatBatchDateRange($pStart, $pEnd, false),
                        'volume'        => $subVol,
                        'medium'        => $rMedium,
                        'restriction'   => $rRestriction,
                        'location'      => $r->records_location ?: '',
                        'frequence_use' => $rFreq,
                        'duplication'   => $rDup,
                        'time_value'    => $r->time_value ?: '',
                        'utility'       => $this->formatItemUtility($rURows),
                        'utility_abbr'  => $this->compileUtility($rURows),
                        'is_sub_period' => true,
                        'sub_index'     => 1,
                        'raw_sort_date' => $pEnd ?: ($pStart ?: '0000-00-00'),
                    ];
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

                $batchStart = !empty($allStartDates) ? min($allStartDates) : null;
                $batchEnd = !empty($allEndDates) ? max($allEndDates) : (!empty($allStartDates) ? max($allStartDates) : null);
                $formattedDate = $this->formatBatchDateRange($batchStart, $batchEnd, false);

                if (!empty($batchStart) && !empty($batchEnd)) {
                    $compiledDates[] = $batchStart . ' - ' . $batchEnd;
                    if ($rootDates !== null) $rootDates[] = $batchStart . ' - ' . $batchEnd;
                }
                foreach ($groupPeriods as $gp) {
                    $p = $gp['period'];
                    if (!empty($p->date_covered) && !empty($p->date_covered_end)) {
                        $compiledDates[] = $p->date_covered . ' - ' . $p->date_covered_end;
                        if ($rootDates !== null) $rootDates[] = $p->date_covered . ' - ' . $p->date_covered_end;
                    } elseif (!empty($p->date_covered)) {
                        $compiledDates[] = $p->date_covered;
                        if ($rootDates !== null) $rootDates[] = $p->date_covered;
                    } elseif (!empty($p->date_covered_end)) {
                        $compiledDates[] = $p->date_covered_end;
                        if ($rootDates !== null) $rootDates[] = $p->date_covered_end;
                    }
                }

                $subVols = array_filter(array_map(fn($s) => ($s->volume !== '' ? $s->volume : null), $subPeriodItems));
                $batchExpiredVol = $this->compileVolume($subVols);
                $recVolume = $batchExpiredVol ?: '';

                $compiledVols[] = $recVolume;
                if ($rootVols !== null) $rootVols[] = $recVolume;

                $allMediums = array_unique(array_filter(array_map(fn($s) => ($s->medium !== '' ? $s->medium : null), $subPeriodItems)));
                $parentMedium = !empty($allMediums) ? implode(', ', $allMediums) : '';
                $compiledMediums[] = $parentMedium;
                if ($rootMediums !== null) $rootMediums[] = $parentMedium;

                $allRestrictions = array_unique(array_filter(array_map(fn($s) => ($s->restriction !== '' ? $s->restriction : null), $subPeriodItems)));
                $parentRestriction = !empty($allRestrictions) ? implode(', ', $allRestrictions) : '';
                $compiledRestrictions[] = $parentRestriction;
                if ($rootRestrictions !== null) $rootRestrictions[] = $parentRestriction;

                $allLocsArr = array_unique(array_filter(array_map(fn($s) => ($s->location !== '' ? $s->location : null), $subPeriodItems)));
                $parentLocation = !empty($allLocsArr) ? implode(', ', $allLocsArr) : '';
                $compiledLocs[] = $parentLocation;
                if ($rootLocs !== null) $rootLocs[] = $parentLocation;

                $allFreqsArr = array_unique(array_filter(array_map(fn($s) => ($s->frequence_use !== '' ? $s->frequence_use : null), $subPeriodItems)));
                $parentFreq = !empty($allFreqsArr) ? implode(', ', $allFreqsArr) : '';
                $compiledFreqs[] = $parentFreq;
                if ($rootFreqs !== null) $rootFreqs[] = $parentFreq;

                $allDupsArr = array_unique(array_filter(array_map(fn($s) => ($s->duplication !== '' ? $s->duplication : null), $subPeriodItems)));
                $parentDup = !empty($allDupsArr) ? implode(', ', $allDupsArr) : '';
                $compiledDups[] = $parentDup;
                if ($rootDups !== null) $rootDups[] = $parentDup;

                $compiledTimes[] = $firstRec->time_value ?: '';
                if ($rootTimes !== null) $rootTimes[] = $firstRec->time_value ?: '';

                $allUtils = [];
                foreach ($group as $r) {
                    $uRows = ($utilities[$r->id] ?? collect())->pluck('utility_name')->all();
                    foreach ($uRows as $un) {
                        $compiledUtils[] = $un;
                        if ($rootUtils !== null) $rootUtils[] = $un;
                        $allUtils[] = $un;
                    }
                }
                $parentUtils = array_values(array_unique($allUtils));

                if ($allLocs !== null) $allLocs[] = $parentLocation;
                if ($allVols !== null) $allVols[] = $recVolume;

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
                $selectableBatchRecIds = array_values(array_unique(array_filter(array_map(fn($s) => empty($s->is_locked) ? (string)$s->parent_rec_id : null, $subPeriodItems))));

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
                    'time_value'          => $firstRec->time_value ?: '',
                    'utility'             => $this->formatItemUtility($parentUtils),
                    'utility_abbr'        => $this->compileUtility($parentUtils),
                    'is_batch'            => true,
                    'sub_periods'         => $subPeriodItems,
                    'is_locked'           => $isBatchLocked,
                    'locked_status_label' => $batchLockedStatus,
                    'locked_cluster_name' => $batchLockedCluster?->cluster_name,
                    'locked_cluster_id'   => $batchLockedCluster?->cluster_id,
                ];
                $totalItemsCount++;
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
        return !empty($unique) ? implode(', ', $unique) : 'T';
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
        return !empty($unique) ? implode(', ', $unique) : 'A';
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
        $valid = [];
        foreach ($dups as $d) {
            $d = trim((string)$d);
            if (!empty($d) && $d !== '—') {
                $valid[] = $d;
            }
        }
        $unique = array_values(array_unique($valid));
        return !empty($unique) ? implode(', ', $unique) : '—';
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
        if (empty($rawDate) || $rawDate === '—') return '—';

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $rawDate, $m)) {
            return Carbon::parse($rawDate)->format('j_F_Y');
        }
        return $rawDate;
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

        $officesTable = $this->getOfficesTable();
        $officesList = DB::table($officesTable)->where('is_active', true)->orderBy('office_name')->get();

        // Effective office: locks strictly to user's office if not canViewAll; if canViewAll, respects officeFilter
        $effectiveOffice = ($canViewAll && !empty($this->officeFilter)) ? $this->officeFilter : $userOfficeCode;

        // 1. Fetch records that are transferred to NAP Form 3 or part of a batch
        $recordsQuery = DB::table('rdp_record')
            ->select([
                'rdp_record.id',
                'rdp_record.record_series_id',
                'rdp_record.description',
                'rdp_record.volume',
                'rdp_record.records_medium',
                'rdp_record.restriction',
                'rdp_record.records_location',
                'rdp_record.frequence_use',
                'rdp_record.duplication_id',
                'rdp_record.time_value',
                'rdp_record.ispartof_batch',
                'rdp_record.transferred_to_nap3',
                'rdp_record.office_own',
            ])
            ->where('rdp_record.is_draft', false)
            ->where('rdp_record.is_active', true)
            ->where(function($q) {
                $q->where('rdp_record.transferred_to_nap3', true)
                  ->orWhere('rdp_record.ispartof_batch', true);
            });

        if ($effectiveOffice) {
            $recordsQuery->where(function($q) use ($effectiveOffice) {
                $q->where('rdp_record.office_own', $effectiveOffice)
                  ->orWhereExists(function($sub) use ($effectiveOffice) {
                      $sub->select(DB::raw(1))
                          ->from('rdp_duplication_section')
                          ->whereColumn('rdp_duplication_section.dup_id_manager', 'rdp_record.duplication_id')
                          ->where('rdp_duplication_section.office_code', $effectiveOffice);
                  });
            });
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

        // Safe Lock: Pre-fetch records already packaged in active NAP 3 disposal clusters
        $activeClustersByRecord = empty($recordIds) ? collect() : DB::table('rdp_grouped_record')
            ->join('rdp_pending_record', 'rdp_grouped_record.group_head', '=', 'rdp_pending_record.cluster_id')
            ->whereIn('rdp_grouped_record.record_id', $recordIds)
            ->where('rdp_grouped_record.is_active', true)
            ->where('rdp_pending_record.is_active', true)
            ->where('rdp_pending_record.is_for_nap_three', true)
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

        $sysTable = $this->getSysTable();
        $includeDescriptionOnPrint = DB::table($sysTable)
            ->where('key', 'rdp_include_description_on_print')
            ->value('value') === 'true';

        if ($allRecords->isEmpty()) {
            return [
                'hierarchyTree'             => [],
                'officesList'               => $officesList,
                'totalItemsCount'           => 0,
                'allCompiledLocation'       => '',
                'allCompiledVolume'         => '',
                'userOfficeCode'            => $userOfficeCode,
                'userOfficeName'            => $userOfficeName,
                'isSadm'                    => $isSadm,
                'includeDescriptionOnPrint' => $includeDescriptionOnPrint,
                'cleanVal'                  => fn($v) => $this->cleanVal($v),
                ...$this->getDropdownLists(),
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

        // 2. Fetch only the Record Series that have transferred records
        $directSeries = DB::table('rdp_record_series')
            ->leftJoin('rdp_retention_period', 'rdp_record_series.retention_period', '=', 'rdp_retention_period.id')
            ->leftJoin('rdp_record_series_type', 'rdp_record_series.series_type', '=', 'rdp_record_series_type.id')
            ->leftJoin('rdp_record_series_type_id', 'rdp_record_series_type.series_type_id', '=', 'rdp_record_series_type_id.id')
            ->leftJoin('rdp_remarks_logic', 'rdp_record_series.remarks', '=', 'rdp_remarks_logic.id')
            ->select([
                'rdp_record_series.*',
                'rdp_record_series_type.shorted_type',
                'rdp_record_series_type_id.shorten_identifier_value as series_type_identifier',
                'rdp_retention_period.active_period',
                'rdp_retention_period.storage_period',
                'rdp_retention_period.total_period',
            ])
            ->addSelect('rdp_remarks_logic.remarks_value as remarks')
            ->whereIn('rdp_record_series.id', $usedSeriesIds)
            ->where('rdp_record_series.is_active', true)
            ->get();

        $neededParentIds = $directSeries->pluck('parent_id')->filter()->unique()->all();

        $parentSeries = empty($neededParentIds) ? collect() : DB::table('rdp_record_series')
            ->leftJoin('rdp_retention_period', 'rdp_record_series.retention_period', '=', 'rdp_retention_period.id')
            ->leftJoin('rdp_record_series_type', 'rdp_record_series.series_type', '=', 'rdp_record_series_type.id')
            ->leftJoin('rdp_record_series_type_id', 'rdp_record_series_type.series_type_id', '=', 'rdp_record_series_type_id.id')
            ->leftJoin($officesTable . ' as office', 'rdp_record_series.recorded_at_office', '=', 'office.office_code')
            ->leftJoin('rdp_remarks_logic', 'rdp_record_series.remarks', '=', 'rdp_remarks_logic.id')
            ->select([
                'rdp_record_series.*',
                'rdp_record_series_type.shorted_type',
                'rdp_record_series_type_id.shorten_identifier_value as series_type_identifier',
                'rdp_retention_period.active_period',
                'rdp_retention_period.storage_period',
                'rdp_retention_period.total_period',
                'office.office_name as recorded_office_name',
            ])
            ->addSelect('rdp_remarks_logic.remarks_value as remarks')
            ->whereIn('rdp_record_series.id', $neededParentIds)
            ->where('rdp_record_series.is_active', true)
            ->get();

        $allRoots = $parentSeries->concat($directSeries->whereNull('parent_id'))->unique('id');
        $subSeriesByParent = $directSeries->whereNotNull('parent_id')->groupBy('parent_id');

        // 3. Sorting of Record Series based on which one was added first (by minimum record ID)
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

        // 4. Assemble the Hierarchical Tree (Matching Mockup Image 1 & 2 + PDF Template)
        $tree = [];
        $totalItemsCount = 0;
        $allLocs = [];
        $allVols = [];

        foreach ($sortedRoots as $root) {
            $rootNode = (object)[
                'id'            => $root->id,
                'item_number'   => $root->item_number,
                'series_type_identifier' => $root->series_type_identifier ?? null,
                'series_title'  => $root->series_title,
                'shorted_type'  => $root->shorted_type,
                'is_verified'   => $root->is_verified,
                'office_name'   => $root->recorded_office_name ?? $root->recorded_at_office,
                'remarks'       => $root->remarks ?? '',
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

                $rootDates = [];
                $rootVols = [];
                $rootMediums = [];
                $rootRestrictions = [];
                $rootLocs = [];
                $rootFreqs = [];
                $rootDups = [];
                $rootTimes = [];
                $rootUtils = [];

                foreach ($sortedSubs as $sub) {
                    $subRecs = $recordsBySeries[$sub->id] ?? collect();
                    if ($subRecs->isEmpty()) continue; // Only show if used in Form 3!

                    $isPerm = (bool)($sub->is_retention_period_permanent ?? false) 
                              || strtolower(trim($sub->total_period ?? '')) === 'permanent'
                              || (empty($sub->total_period) && ((bool)($root->is_retention_period_permanent ?? false) || strtolower(trim($root->total_period ?? '')) === 'permanent'));
                    $effActive = $sub->active_period ?: ($root->active_period ?: '');
                    $effStorage = $sub->storage_period ?: ($root->storage_period ?: '');
                    $effTotal = $sub->total_period ?: ($root->total_period ?: '');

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
                        $rootDates,
                        $rootVols,
                        $rootMediums,
                        $rootRestrictions,
                        $rootLocs,
                        $rootFreqs,
                        $rootDups,
                        $rootTimes,
                        $rootUtils,
                        $allLocs,
                        $allVols,
                        $activeClustersByRecord
                    );

                    if (empty($childItems)) continue;

                    $unlockedChildItems = array_values(array_filter($childItems, fn($c) => empty($c->is_locked)));
                    $selectableChildIds = [];
                    foreach ($childItems as $c) {
                        if (!empty($c->is_batch)) {
                            foreach ($c->selectable_rec_ids ?? [] as $bId) {
                                $selectableChildIds[] = (string)$bId;
                            }
                        } elseif (empty($c->is_locked)) {
                            $selectableChildIds[] = (string)$c->id;
                        }
                    }
                    $selectableChildIds = array_values(array_unique($selectableChildIds));
                    $allRecordsLocked = !empty($childItems) && empty($unlockedChildItems);

                    $rootNode->sub_series[] = (object)[
                        'id'                  => $sub->id,
                        'item_number'         => $sub->item_number ?? null,
                        'series_type_identifier' => $sub->series_type_identifier ?? $root->series_type_identifier ?? null,
                        'series_title'        => $sub->series_title,
                        'shorted_type'        => $sub->shorted_type ?: $root->shorted_type,
                        'compiled_period'     => $this->compilePeriodCovered($compiledDates),
                        'compiled_volume'     => $this->compileVolume($compiledVols),
                        'compiled_medium'     => $this->compileMedium($compiledMediums),
                        'compiled_restriction'=> $this->compileRestriction($compiledRestrictions),
                        'compiled_location'   => $this->compileLocation($compiledLocs),
                        'compiled_freq'       => $this->compileFrequency($compiledFreqs),
                        'compiled_duplication'=> $this->compileDuplication($compiledDups),
                        'compiled_time'       => $this->compileTimeValue($compiledTimes),
                        'compiled_util'       => $this->compileUtility($compiledUtils),
                        'active_period'       => $isPerm ? 'PERMANENT' : $effActive,
                        'storage_period'      => $isPerm ? '' : $effStorage,
                        'total_period'        => $isPerm ? 'PERMANENT' : $effTotal,
                        'is_permanent'        => $isPerm,
                        'remarks'             => $sub->remarks ?: ($root->remarks ?: ''),
                        'records'             => $childItems,
                        'record_ids'          => array_column($childItems, 'id'),
                        'selectable_record_ids'  => $selectableChildIds,
                        'unlocked_records_count' => count($unlockedChildItems),
                        'all_records_locked'     => $allRecordsLocked,
                    ];
                }

                $allSelectableInSubs = [];
                $allSubRecordsCount = 0;
                $unlockedSubRecordsCount = 0;
                foreach ($rootNode->sub_series as $s) {
                    foreach ($s->selectable_record_ids as $sId) {
                        $allSelectableInSubs[] = $sId;
                    }
                    $allSubRecordsCount += count($s->records);
                    $unlockedSubRecordsCount += ($s->unlocked_records_count ?? 0);
                }
                $rootNode->selectable_record_ids  = array_values(array_unique($allSelectableInSubs));
                $rootNode->unlocked_records_count = $unlockedSubRecordsCount;
                $rootNode->all_records_locked     = ($allSubRecordsCount > 0 && $unlockedSubRecordsCount === 0);

                $isRootPerm = (bool)($root->is_retention_period_permanent ?? false) || strtolower(trim($root->total_period ?? '')) === 'permanent';
                $rootNode->compiled_period      = $this->compilePeriodCovered($rootDates);
                $rootNode->compiled_volume      = $this->compileVolume($rootVols);
                $rootNode->compiled_medium      = $this->compileMedium($rootMediums);
                $rootNode->compiled_restriction = $this->compileRestriction($rootRestrictions);
                $rootNode->compiled_location    = $this->compileLocation($rootLocs);
                $rootNode->compiled_freq        = $this->compileFrequency($rootFreqs);
                $rootNode->compiled_duplication = $this->compileDuplication($rootDups);
                $rootNode->compiled_time        = $this->compileTimeValue($rootTimes);
                $rootNode->compiled_util        = $this->compileUtility($rootUtils);
                $rootNode->active_period        = $isRootPerm ? 'PERMANENT' : ($root->active_period ?: '');
                $rootNode->storage_period       = $isRootPerm ? '' : ($root->storage_period ?: '');
                $rootNode->total_period         = $isRootPerm ? 'PERMANENT' : ($root->total_period ?: '');
                $rootNode->is_permanent         = $isRootPerm;

                // Fallback for retention & remarks from sub-series if parent series itself has none
                if (!$isRootPerm && empty($rootNode->total_period)) {
                    $subTotals = array_unique(array_filter(array_map(fn($s) => $s->total_period ?? '', $rootNode->sub_series)));
                    if (!empty($subTotals)) {
                        $rootNode->total_period = implode(', ', $subTotals);
                    }
                }
                if (empty($rootNode->remarks)) {
                    $subRemarks = array_unique(array_filter(array_map(fn($s) => $s->remarks ?? '', $rootNode->sub_series)));
                    if (!empty($subRemarks)) {
                        $rootNode->remarks = implode(', ', $subRemarks);
                    }
                }
            } else {
                // Direct records under root
                $directRecs = $recordsBySeries[$root->id] ?? collect();
                if ($directRecs->isEmpty()) continue;

                $isPerm = (bool)($root->is_retention_period_permanent ?? false) || strtolower(trim($root->total_period ?? '')) === 'permanent';
                $effActive = $root->active_period ?: '';
                $effStorage = $root->storage_period ?: '';
                $effTotal = $root->total_period ?: '';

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
                    $dummyDates,
                    $dummyVols,
                    $dummyMediums,
                    $dummyRestrictions,
                    $dummyLocs,
                    $dummyFreqs,
                    $dummyDups,
                    $dummyTimes,
                    $dummyUtils,
                    $allLocs,
                    $allVols,
                    $activeClustersByRecord
                );

                if (empty($childItems)) continue;

                $unlockedChildItems = array_values(array_filter($childItems, fn($c) => empty($c->is_locked)));
                $selectableChildIds = [];
                foreach ($childItems as $c) {
                    if (!empty($c->is_batch)) {
                        foreach ($c->selectable_rec_ids ?? [] as $bId) {
                            $selectableChildIds[] = (string)$bId;
                        }
                    } elseif (empty($c->is_locked)) {
                        $selectableChildIds[] = (string)$c->id;
                    }
                }
                $selectableChildIds = array_values(array_unique($selectableChildIds));
                $allRecordsLocked = !empty($childItems) && empty($unlockedChildItems);

                $rootNode->compiled_period      = $this->compilePeriodCovered($compiledDates);
                $rootNode->compiled_volume      = $this->compileVolume($compiledVols);
                $rootNode->compiled_medium      = $this->compileMedium($compiledMediums);
                $rootNode->compiled_restriction = $this->compileRestriction($compiledRestrictions);
                $rootNode->compiled_location    = $this->compileLocation($compiledLocs);
                $rootNode->compiled_freq        = $this->compileFrequency($compiledFreqs);
                $rootNode->compiled_duplication = $this->compileDuplication($compiledDups);
                $rootNode->compiled_time        = $this->compileTimeValue($compiledTimes);
                $rootNode->compiled_util        = $this->compileUtility($compiledUtils);
                $rootNode->active_period        = $isPerm ? 'PERMANENT' : ($root->active_period ?: '');
                $rootNode->storage_period       = $isPerm ? '' : ($root->storage_period ?: '');
                $rootNode->total_period         = $isPerm ? 'PERMANENT' : ($root->total_period ?: '');
                $rootNode->is_permanent         = $isPerm;
                $rootNode->direct_records       = $childItems;
                $rootNode->record_ids           = array_column($childItems, 'id');
                $rootNode->selectable_record_ids  = $selectableChildIds;
                $rootNode->unlocked_records_count = count($unlockedChildItems);
                $rootNode->all_records_locked     = $allRecordsLocked;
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
        foreach ($tree as $r) {
            if (!empty($r->selectable_record_ids)) {
                foreach ($r->selectable_record_ids as $rid) {
                    $allSelectableRecordIds[] = (string)$rid;
                }
            }
        }
        $allSelectableRecordIds = array_values(array_unique($allSelectableRecordIds));

        return [
            'hierarchyTree'             => $tree,
            'allSelectableRecordIds'    => $allSelectableRecordIds,
            'officesList'               => $officesList,
            'totalItemsCount'           => $totalItemsCount,
            'allCompiledLocation'       => $this->compileLocation($allLocs),
            'allCompiledVolume'         => $this->compileVolume($allVols),
            'userOfficeCode'            => $userOfficeCode,
            'userOfficeName'            => $userOfficeName,
            'isSadm'                    => $isSadm,
            'includeDescriptionOnPrint' => $includeDescriptionOnPrint,
            'cleanVal'                  => fn($v) => $this->cleanVal($v),
            'seriesSelectionMode'       => $this->seriesSelectionMode,
            'selectedSubjectIds'        => $this->selectedSubjectIds,
            'compileLocationHelper'     => fn(array $locs) => $this->compileLocation($locs),
            'compileVolumeHelper'       => fn(array $vols) => $this->compileVolume($vols),
            ...$this->getDropdownLists(),
        ];
    }
};
?>

@push('styles')
    @vite(['resources/css/admin/console.css'])
@endpush

<div class="nap-page-container" 
     style="padding: 24px; min-height: 100vh; font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;"
     x-data="{
        printModalOpen: @entangle('showPrintModal'),
        selectedIds: @entangle('selectedIds'),
        seriesSelectionMode: @entangle('seriesSelectionMode'),
        selectedSubjectIds: @entangle('selectedSubjectIds'),
        allSelectableIds: @js($allSelectableRecordIds ?? []),
        collapsedSubjects: {},
        allSubjectsCollapsed: false,
        collapsedRoots: {},
        allRootsCollapsed: false,
        collapsedBatches: {},

        isSelected(id) {
            return this.selectedIds.includes(String(id));
        },
        isSubjectChecked(id) {
            return Boolean(this.selectedSubjectIds && this.selectedSubjectIds[String(id)]);
        },
        isSeriesChecked(seriesId, childIds) {
            const sKey = String(seriesId);
            if (this.seriesSelectionMode && this.seriesSelectionMode[sKey] === 'series') return true;
            if (!childIds || !childIds.length) return false;
            const strIds = childIds.map(String);
            return strIds.every(id => this.selectedIds.includes(id));
        },
        toggleSubject(recId, seriesId, allSeriesRecordIds) {
            const rId = String(recId);
            const sKey = String(seriesId);
            const isCurrentlyChecked = this.selectedIds.includes(rId) && Boolean(this.selectedSubjectIds && this.selectedSubjectIds[rId]);

            if (this.seriesSelectionMode && this.seriesSelectionMode[sKey] === 'series' && allSeriesRecordIds && allSeriesRecordIds.length) {
                allSeriesRecordIds.forEach(id => {
                    const sid = String(id);
                    if (this.selectedIds.includes(sid)) {
                        this.selectedSubjectIds[sid] = true;
                    }
                });
                this.seriesSelectionMode[sKey] = 'subjects';
            }

            if (isCurrentlyChecked) {
                this.selectedIds = this.selectedIds.filter(id => id !== rId);
                delete this.selectedSubjectIds[rId];
                const strChildIds = (allSeriesRecordIds || []).map(String);
                const hasRemaining = strChildIds.some(id => this.selectedIds.includes(id));
                if (!hasRemaining) {
                    delete this.seriesSelectionMode[sKey];
                } else {
                    this.seriesSelectionMode[sKey] = 'subjects';
                }
            } else {
                if (!this.selectedIds.includes(rId)) {
                    this.selectedIds = [...this.selectedIds, rId];
                }
                this.selectedSubjectIds[rId] = true;
                this.seriesSelectionMode[sKey] = 'subjects';
            }

            if (this.$wire) {
                this.$wire.set('selectedIds', this.selectedIds, false);
                this.$wire.set('seriesSelectionMode', this.seriesSelectionMode, false);
                this.$wire.set('selectedSubjectIds', this.selectedSubjectIds, false);
            }
        },
        toggleSeries(seriesId, childIds) {
            if (!childIds || !childIds.length) return;
            const strChildIds = childIds.map(String);
            const sKey = String(seriesId);
            const isCurrentlyChecked = (this.seriesSelectionMode && this.seriesSelectionMode[sKey] === 'series') ||
                strChildIds.every(id => this.selectedIds.includes(id));

            if (isCurrentlyChecked) {
                this.selectedIds = this.selectedIds.filter(id => !strChildIds.includes(id));
                delete this.seriesSelectionMode[sKey];
                strChildIds.forEach(id => {
                    delete this.selectedSubjectIds[id];
                });
            } else {
                const set = new Set([...this.selectedIds, ...strChildIds]);
                this.selectedIds = Array.from(set);
                this.seriesSelectionMode[sKey] = 'series';
                strChildIds.forEach(id => {
                    delete this.selectedSubjectIds[id];
                });
            }

            if (this.$wire) {
                this.$wire.set('selectedIds', this.selectedIds, false);
                this.$wire.set('seriesSelectionMode', this.seriesSelectionMode, false);
                this.$wire.set('selectedSubjectIds', this.selectedSubjectIds, false);
            }
        },
        isAllSelected() {
            if (!this.allSelectableIds || !this.allSelectableIds.length) return false;
            return this.allSelectableIds.every(id => this.selectedIds.includes(id));
        },
        toggleSelectAll() {
            if (this.isAllSelected()) {
                this.selectedIds = [];
                this.seriesSelectionMode = {};
                this.selectedSubjectIds = {};
            } else {
                this.selectedIds = [...this.allSelectableIds];
                this.selectedSubjectIds = {};
                this.seriesSelectionMode = {};
            }
            if (this.$wire) {
                this.$wire.set('selectedIds', this.selectedIds, false);
                this.$wire.set('seriesSelectionMode', this.seriesSelectionMode, false);
                this.$wire.set('selectedSubjectIds', this.selectedSubjectIds, false);
            }
        },
        clearSelection() {
            this.selectedIds = [];
            this.seriesSelectionMode = {};
            this.selectedSubjectIds = {};
            if (this.$wire) {
                this.$wire.set('selectedIds', [], false);
                this.$wire.set('seriesSelectionMode', {}, false);
                this.$wire.set('selectedSubjectIds', {}, false);
            }
        },
        openPrintModal() {
            this.printModalOpen = true;
            if (this.$wire) {
                this.$wire.call('openPrintModal', this.selectedIds, this.seriesSelectionMode, this.selectedSubjectIds);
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
     }">
    <style>
        .nap-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; box-shadow: 0 2px 8px rgba(0,0,0,0.04); margin-bottom: 24px; }
        .nap-table { width: 100%; border-collapse: collapse; font-size: 13px; text-align: left; }
        .nap-table th { background: #f8fafc; padding: 10px 12px; font-weight: 700; color: #475569; border: 1px solid #cbd5e1; font-size: 11.5px; text-transform: uppercase; letter-spacing: 0.5px; }
        .nap-table td { padding: 9px 12px; border: 1px solid #e2e8f0; vertical-align: middle; color: #0f172a; }
        .nap-btn { padding: 8px 16px; border-radius: 8px; font-weight: 700; font-size: 13px; cursor: pointer; border: none; transition: all 0.2s; display: inline-flex; align-items: center; gap: 6px; text-decoration: none; }
        .nap-btn-primary { background: #dc2626; color: #ffffff; }
        .nap-btn-primary:hover { background: #b91c1c; }
        .nap-btn-secondary { background: #f1f5f9; color: #475569; border: 1px solid #cbd5e1; }
        .nap-btn-secondary:hover { background: #e2e8f0; }

        .nap-page-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 16px; }
        .nap-page-title { font-size: 22px; font-weight: 800; color: #0f172a; margin: 0; }
        .nap-page-subtitle { font-size: 13.5px; color: #64748b; margin: 4px 0 0 0; }

        .nap-stat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 16px; margin-bottom: 24px; }
        .nap-stat-card { background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 18px; box-shadow: 0 2px 8px rgba(0,0,0,0.04); display: flex; align-items: center; gap: 16px; }
        .nap-stat-icon { width: 44px; height: 44px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 20px; font-weight: 800; }
        .nap-stat-icon-red { background: #fef2f2; color: #dc2626; }
        .nap-stat-icon-blue { background: #eff6ff; color: #2563eb; }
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
            border-color: #dc2626;
            box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.1);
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

        /* Row styles strictly matching Mockup */
        .root-series-row { background: #f8fafc; font-weight: 800; border-top: 2px solid #cbd5e1 !important; border-bottom: 2px solid #cbd5e1 !important; }
        .sub-series-row { background: #ffffff; font-weight: 700; border-bottom: 1px solid #cbd5e1; }
        .record-item-row { background: #fafafa; font-size: 12.5px; transition: background 0.15s; }
        .record-item-row:hover { background: #f1f5f9; }
        .record-item-row.is-selected { background: #fee2e2 !important; }
        .record-sub-period-row.is-selected { background: #fee2e2 !important; }
        [x-cloak] { display: none !important; }

        .corner-symbol { font-family: ui-monospace, SFMono-Regular, monospace; font-size: 14px; color: #dc2626; font-weight: 900; margin-right: 6px; }
        .sub-branch-line { font-family: ui-monospace, SFMono-Regular, monospace; color: #94a3b8; margin-right: 8px; font-weight: 700; }

        .nap-chevron-btn {
            background: transparent;
            border: 1px solid transparent;
            cursor: pointer;
            padding: 2px 4px;
            border-radius: 4px;
            color: #64748b;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            transition: all 0.15s ease-in-out;
            line-height: 1;
        }
        .nap-chevron-btn:hover {
            background: #e2e8f0;
            color: #0f172a;
        }

        /* Print Modal & Sheet Styles - NAP Form No. 3 (Revised 2012 Portrait) */
        .modal-overlay { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.65); backdrop-filter: blur(4px); z-index: 9999; display: flex; align-items: center; justify-content: center; padding: 16px; box-sizing: border-box; }
        .modal-content { background: #94a3b8; width: 100%; max-width: min(1040px, 100%); height: 100%; max-height: 100%; border-radius: 14px; overflow-y: auto; box-shadow: 0 20px 40px rgba(0,0,0,0.3); padding: 20px 24px; box-sizing: border-box; display: flex; flex-direction: column; gap: 16px; }
        .modal-dialog { background: #ffffff; width: 100%; max-width: 600px; border-radius: 14px; box-shadow: 0 20px 40px rgba(0,0,0,0.2); padding: 24px; }

        .print-sheet {
            width: 100%;
            max-width: 800px;
            margin: 0 auto;
            background: #ffffff;
            box-shadow: 0 10px 25px rgba(0,0,0,0.15);
            padding: 36px 32px;
            box-sizing: border-box;
            color: #000000;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10px;
        }

        .print-table {
            width: 100%;
            border-collapse: collapse;
            border: 2px solid #000000;
            font-size: 9px;
            margin-top: 0;
            table-layout: fixed;
        }

        .print-table th {
            border: 1px solid #000000;
            padding: 6px 5px;
            background: #f2f2f2;
            text-align: center;
            font-weight: bold;
            font-size: 9px;
            vertical-align: middle;
        }

        .print-table td {
            border: 1px solid #000000;
            padding: 5px 6px;
            vertical-align: middle;
            font-size: 9px;
        }

        @media print {
            body { background: #ffffff !important; margin: 0 !important; padding: 0 !important; }
            header, #navigation, .navigation, nav, .top-nav-tabs-wrapper, .dcs-top-tabs-host, .messify-floating-widget, .rms-scanner-fab-wrap, .rms-patch-fab-wrap, .rms-side-alert-stack, .no-print, .nap-page-header, .nap-stat-grid, .nap-card, footer { display: none !important; }
            section, #article-container, .article-container { width: 100% !important; max-width: 100% !important; height: auto !important; margin: 0 !important; padding: 0 !important; overflow: visible !important; display: block !important; }
            .modal-overlay { position: static !important; background: none !important; padding: 0 !important; display: block !important; }
            .modal-content { background: none !important; width: 100% !important; max-width: 100% !important; height: auto !important; max-height: none !important; padding: 0 !important; box-shadow: none !important; overflow: visible !important; }
            .print-sheet { box-shadow: none !important; padding: 0 !important; width: 100% !important; max-width: 100% !important; margin-bottom: 0 !important; page-break-after: always; break-after: page; }
            .print-sheet:last-child { page-break-after: auto; break-after: auto; }
            @page { size: legal portrait; margin: 0.5in; }
        }
    </style>

    <!-- Header Section -->
    <div class="nap-page-header">
        <div>
            <div style="display: flex; align-items: center; gap: 8px; margin-bottom: 4px;">
                <h1 class="nap-page-title">NAP Form 3: Request for Authority to Dispose of Records</h1>
                <span style="padding: 3px 10px; background: #fee2e2; color: #dc2626; border: 1px solid #fecaca; border-radius: 12px; font-weight: 800; font-size: 11px;">
                    DISPOSAL AUTHORITY
                </span>
            </div>
            <p class="nap-page-subtitle">Hierarchical authority matrix for expired temporary records transferred from NAP Form 1.</p>
        </div>
        @php
            $canGenerateReports = (bool)(auth()->user()?->permissions?->is_sadm ?? false) 
                || (bool)(auth()->user()?->permissions?->can_rdp_generate_reports ?? true);
        @endphp
        <div style="display: flex; gap: 10px; flex-wrap: wrap;">
            <button type="button" 
                    @if(!$canGenerateReports)
                        disabled
                        class="nap-btn nap-btn-secondary"
                        style="background: #ffffff; border: 1px solid #cbd5e1; color: #94a3b8; box-shadow: 0 1px 2px rgba(0,0,0,0.05); display: inline-flex; align-items: center; gap: 6px; opacity: 0.5; cursor: not-allowed;"
                        title="You do not have clearance to generate or print NAP Form 3."
                    @else
                        @click="openPrintModal()" 
                        class="nap-btn nap-btn-secondary"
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
                        title="You do not have clearance to generate or print NAP Form 3."
                    @else
                        wire:click="openClusterModal" 
                        class="nap-btn nap-btn-primary" 
                        :disabled="selectedIds.length === 0" 
                        :style="selectedIds.length === 0 ? 'opacity: 0.5; cursor: not-allowed;' : ''"
                    @endif>
                Create Disposal Form (<span x-text="selectedIds.length"></span>)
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
                <input type="text" wire:model.live.debounce.300ms="search" placeholder="Search expired record subject..." class="nap-input nap-search-input">

                @if($isSadm)
                    <select wire:model.live="officeFilter" class="nap-input nap-select-input">
                        <option value="">All Offices</option>
                        @foreach($officesList as $off)
                            <option value="{{ $off->office_code }}">{{ $off->office_name }} ({{ $off->office_code }})</option>
                        @endforeach
                    </select>
                @else
                    <div style="display: flex; align-items: center; gap: 8px; padding: 8px 14px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 13px; font-weight: 700; color: #1e293b;">
                        <span style="color: #dc2626; display: inline-flex; align-items: center;">
                            <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="2" width="16" height="20" rx="2" ry="2"></rect><path d="M9 22v-4h6v4"></path><path d="M8 6h.01"></path><path d="M16 6h.01"></path><path d="M8 10h.01"></path><path d="M16 10h.01"></path><path d="M8 14h.01"></path><path d="M16 14h.01"></path></svg>
                        </span>
                        <span>Office: {{ $userOfficeCode ?? 'N/A' }}</span>
                    </div>
                @endif

                <button type="button" 
                        wire:click="clearFilters" 
                        @click="clearSelection()" 
                        x-show="@js(!empty($search) || ($isSadm && !empty($officeFilter) && $officeFilter !== $userOfficeCode)) || selectedIds.length > 0"
                        class="nap-btn nap-btn-secondary">
                    Reset Filters
                </button>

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

            <div x-show="selectedIds.length > 0" style="display: flex; align-items: center; gap: 8px;">
                <div style="font-size: 12px; font-weight: 700; color: #dc2626; background: #fef2f2; border: 1px solid #fecaca; padding: 6px 12px; border-radius: 6px; display: inline-flex; align-items: center; gap: 6px;">
                    <span x-text="selectedIds.length + ' records selected'"></span>
                    <button type="button" @click="clearSelection()" style="background: none; border: none; color: #991b1b; font-size: 14px; cursor: pointer; padding: 0 2px;" title="Clear selection">&times;</button>
                </div>
            </div>
        </div>

        <!-- MAIN HIERARCHICAL NAP FORM 3 TABLE (OFFICIAL 4-COLUMN MATRIX) -->
        <div style="overflow-x: auto;">
            <table class="nap-table">
                <thead>
                    <tr>
                        <th style="width: 56px; text-align: center; padding: 8px 4px;">
                            <div style="display: inline-flex; align-items: center; justify-content: center; gap: 4px;">
                                <input type="checkbox" 
                                       :checked="isAllSelected()" 
                                       @change="toggleSelectAll()" 
                                       style="width: 15px; height: 15px; cursor: pointer; accent-color: #dc2626;" 
                                       title="Select / Deselect All">
                                <span style="width: 20px; height: 20px; display: inline-block;"></span>
                            </div>
                        </th>
                        <th style="min-width: 130px; text-align: left; padding-left: 12px;">ITEM NO.</th>
                        <th style="min-width: 260px;">RECORD SERIES TITLE AND DESCRIPTION</th>
                        <th style="width: 160px; text-align: center;">PERIOD COVERED</th>
                        <th style="width: 260px; text-align: center;">RETENTION PERIOD AND PROVISION/S COMPLIED (If Any)</th>
                        <th style="width: 80px; text-align: right;">ACTION</th>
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
                                                   :checked="isSeriesChecked({{ $root->id }}, @js($strIds))" 
                                                   @click.stop="toggleSeries({{ $root->id }}, @js($strIds))" 
                                                   style="width: 15px; height: 15px; cursor: pointer; accent-color: #dc2626;" 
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
                                                   :checked="isSeriesChecked({{ $root->id }}, @js($strRootIds))" 
                                                   @click.stop="toggleSeries({{ $root->id }}, @js($strRootIds))" 
                                                   style="width: 15px; height: 15px; cursor: pointer; accent-color: #dc2626;" 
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
                            <td style="text-align: left; padding-left: 12px; font-weight: 800; font-size: 13px; color: #1e293b; white-space: nowrap;">
                                {{ $root->item_number ? ($root->series_type_identifier ? $root->item_number . ' - ' . $root->series_type_identifier : $root->item_number) : ($root->series_type_identifier ?: '—') }}
                            </td>
                            <td style="font-weight: 800; font-size: 13.5px; color: #0f172a; letter-spacing: 0.3px;">
                                <div style="display: flex; align-items: center; gap: 8px;">
                                    @if(!$root->has_children)
                                        <span @click="toggleSubjects('root-{{ $root->id }}')" style="cursor: pointer;" title="Click to hide/unhide subjects">{{ $root->series_title }}</span>
                                        @if(count($root->direct_records) > 0)
                                            @if(!empty($root->all_records_locked))
                                                <span style="font-size: 11px; font-weight: 600; color: #64748b;" title="All records packaged">({{ count($root->direct_records) }} packaged)</span>
                                            @elseif(($root->unlocked_records_count ?? 0) < count($root->direct_records))
                                                <span style="font-size: 11px; font-weight: 600; color: #dc2626;" title="{{ $root->unlocked_records_count }} of {{ count($root->direct_records) }} available">({{ $root->unlocked_records_count }}/{{ count($root->direct_records) }} available)</span>
                                            @else
                                                <span style="font-size: 11px; font-weight: 600; color: #64748b;">({{ count($root->direct_records) }})</span>
                                            @endif
                                        @endif
                                    @else
                                        <span @click="toggleRoot('root-{{ $root->id }}')" style="cursor: pointer;" title="Click to hide/unhide group">{{ $root->series_title }}</span>
                                        @if(!empty($root->all_records_locked))
                                            <span style="font-size: 11px; font-weight: 600; color: #64748b;" title="All records packaged">({{ count($root->sub_series) }} sub, packaged)</span>
                                        @else
                                            <span style="font-size: 11px; font-weight: 600; color: #64748b;">({{ count($root->sub_series) }} sub)</span>
                                        @endif
                                    @endif
                                    @if($root->shorted_type)
                                        <span style="font-size: 11px; padding: 1px 6px; border-radius: 4px; background: #fee2e2; color: #dc2626; border: 1px solid #fecaca; font-weight: 700;">
                                            {{ $root->shorted_type }}
                                        </span>
                                    @endif
                                </div>
                            </td>
                            @if(!$root->has_children)
                                <td style="text-align: center; font-weight: 600; color: #334155; font-size: 12px;">{{ $root->compiled_period }}</td>
                                <td style="text-align: center; font-size: 12px; font-weight: 700; color: #0f172a;">
                                    {{ $root->total_period }}
                                    @if($root->remarks)
                                        <span style="font-weight: normal; color: #64748b; font-size: 11px; display: block;">{{ $root->remarks }}</span>
                                    @endif
                                </td>
                            @else
                                <td colspan="2" style="background: #f8fafc;"></td>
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
                                                       :checked="isSeriesChecked({{ $sub->id }}, @js($strIds))" 
                                                       @click.stop="toggleSeries({{ $sub->id }}, @js($strIds))" 
                                                       style="width: 15px; height: 15px; cursor: pointer; accent-color: #dc2626;" 
                                                       title="Select record series">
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
                                    <td style="text-align: left; padding-left: 12px; font-weight: 700; font-size: 12px; color: #475569; white-space: nowrap;">
                                        {{ !empty($sub->item_number) ? ($sub->series_type_identifier ? $sub->item_number . ' - ' . $sub->series_type_identifier : $sub->item_number) : '—' }}
                                    </td>
                                    <td style="padding-left: 20px; font-weight: 700; color: #0f172a;">
                                        <div style="display: flex; align-items: center; gap: 6px;">
                                            <span class="corner-symbol">└</span>
                                            <span @click="toggleSubjects('sub-{{ $sub->id }}')" style="cursor: pointer;" title="Click to hide/unhide subjects">{{ $sub->series_title }}</span>
                                            @if(count($sub->records) > 0)
                                                @if(!empty($sub->all_records_locked))
                                                    <span style="font-size: 11px; font-weight: 600; color: #64748b;" title="All records packaged">({{ count($sub->records) }} packaged)</span>
                                                @elseif(($sub->unlocked_records_count ?? 0) < count($sub->records))
                                                    <span style="font-size: 11px; font-weight: 600; color: #dc2626;" title="{{ $sub->unlocked_records_count }} of {{ count($sub->records) }} available">({{ $sub->unlocked_records_count }}/{{ count($sub->records) }} available)</span>
                                                @else
                                                    <span style="font-size: 11px; font-weight: 600; color: #64748b;">({{ count($sub->records) }})</span>
                                                @endif
                                            @endif
                                        </div>
                                    </td>
                                    <td style="text-align: center; font-weight: 600; color: #1e293b; font-size: 12px;">{{ $sub->compiled_period }}</td>
                                    <td style="text-align: center; font-size: 12px; font-weight: 700; color: #0f172a;">
                                        {{ $sub->total_period }}
                                        @php $subRem = $sub->remarks ?: $root->remarks; @endphp
                                        @if($subRem)
                                            <span style="font-weight: normal; color: #64748b; font-size: 11px; display: block;">{{ $subRem }}</span>
                                        @endif
                                    </td>
                                    <td style="text-align: right; white-space: nowrap;">
                                        <span style="color: #94a3b8; font-size: 11px;">—</span>
                                    </td>
                                </tr>

                                <!-- CHILD RECORDS (SUBJECTS) UNDER THIS SUB-SERIES -->
                                @foreach($sub->records as $rec)
                                    @php
                                        $recIdStr = (string)$rec->id;
                                        $isSubjChecked = !empty($selectedSubjectIds[$recIdStr]);
                                    @endphp
                                    <tr class="record-item-row" 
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
                                                    <span style="display: inline-flex; align-items: center; justify-content: center; width: 16px; height: 16px;" title="Packaged in active disposal form: {{ $rec->locked_cluster_name }}">
                                                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round">
                                                            <polyline points="20 6 9 17 4 12"></polyline>
                                                        </svg>
                                                    </span>
                                                    <span style="width: 20px; height: 20px; display: inline-block;"></span>
                                                @else
                                                    <input type="checkbox" 
                                                           :checked="isSubjectChecked('{{ $rec->id }}')" 
                                                           @click.stop="toggleSubject({{ $rec->id }}, {{ $sub->id }}, @js($strIds))" 
                                                           style="width: 15px; height: 15px; cursor: pointer; accent-color: #dc2626;" 
                                                           title="Select subject">
                                                    <span style="width: 20px; height: 20px; display: inline-block;"></span>
                                                @endif
                                            </div>
                                        </td>
                                        <td></td>
                                        <td style="padding-left: 42px;">
                                            <span class="sub-branch-line">│</span>
                                            @if(!empty($rec->is_batch))
                                                <span @click="toggleBatch('batch-{{ $rec->id }}')" style="font-weight: 600; color: #1e293b; cursor: pointer;" title="Click to expand/collapse batch records">{{ $rec->description }}</span>
                                            @else
                                                <span style="font-weight: 600; color: #1e293b;">{{ $rec->description }}</span>
                                            @endif
                                        </td>
                                        <td style="text-align: center; color: #475569; font-size: 12px;">{{ $rec->date_covered }}</td>
                                        <td style="text-align: center; color: #cbd5e1;">—</td>
                                        <td style="text-align: right; white-space: nowrap;">
                                            @if(empty($rec->is_batch))
                                                <button type="button" wire:click="openEditSubjectModal({{ $rec->id }})" class="nap-btn nap-btn-secondary" style="padding: 4px 8px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px;" title="View Record Details">
                                                    <svg style="width: 13px; height: 13px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-7-9.542-7z"/></svg>
                                                    View
                                                </button>
                                            @else
                                                <span style="color: #94a3b8; font-size: 11px;">—</span>
                                            @endif
                                        </td>
                                    </tr>

                                    @if(!empty($rec->is_batch) && !empty($rec->sub_periods))
                                        @foreach($rec->sub_periods as $subP)
                                            <tr class="record-sub-period-row" 
                                                :class="{ 'is-selected': isSelected('{{ (string)$subP->parent_rec_id }}') }"
                                                x-show="!isRootCollapsed('root-{{ $root->id }}') && !isSubjectsCollapsed('sub-{{ $sub->id }}') && !isBatchCollapsed('batch-{{ $rec->id }}')">
                                                <td style="text-align: center; padding: 6px 4px; white-space: nowrap;">
                                                    <div style="display: inline-flex; align-items: center; justify-content: center; gap: 4px;">
                                                        @if(!empty($subP->is_locked))
                                                            <span style="display: inline-flex; align-items: center; justify-content: center; width: 16px; height: 16px;" title="Packaged in active disposal form: {{ $subP->locked_cluster_name }}">
                                                                <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round">
                                                                    <polyline points="20 6 9 17 4 12"></polyline>
                                                                </svg>
                                                            </span>
                                                        @else
                                                            <input type="checkbox" 
                                                                   :checked="isSubjectChecked('{{ (string)$subP->parent_rec_id }}')" 
                                                                   @click.stop="toggleSubject({{ $subP->parent_rec_id }}, {{ $sub->id }}, @js($strIds))" 
                                                                   style="width: 15px; height: 15px; cursor: pointer; accent-color: #dc2626;" 
                                                                   title="Select record item">
                                                        @endif
                                                        <span style="width: 20px; height: 20px; display: inline-block;"></span>
                                                    </div>
                                                </td>
                                                <td></td>
                                                <td style="padding-left: 64px;">
                                                    <span style="color: #94a3b8; margin-right: 4px;">└</span>
                                                    <span style="font-weight: 500; color: #334155; font-size: 12px;">{{ $subP->description }}</span>
                                                </td>
                                                <td style="text-align: center; color: #64748b; font-size: 11.5px;">{{ $subP->date_covered }}</td>
                                                <td style="text-align: center; color: #cbd5e1;">—</td>
                                                <td style="text-align: right; white-space: nowrap;">
                                                    <button type="button" wire:click="openEditSubjectModal({{ $subP->parent_rec_id ?? $rec->id }}, {{ $subP->period_id }})" class="nap-btn nap-btn-secondary" style="padding: 4px 8px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px;" title="View Record Details">
                                                        <svg style="width: 13px; height: 13px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-7-9.542-7z"/></svg>
                                                        View
                                                    </button>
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
                                    $isSubjChecked = !empty($selectedSubjectIds[$recIdStr]);
                                @endphp
                                <tr class="record-item-row" 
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
                                                <span style="display: inline-flex; align-items: center; justify-content: center; width: 16px; height: 16px;" title="Packaged in active disposal form: {{ $rec->locked_cluster_name }}">
                                                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round">
                                                        <polyline points="20 6 9 17 4 12"></polyline>
                                                    </svg>
                                                </span>
                                                <span style="width: 20px; height: 20px; display: inline-block;"></span>
                                            @else
                                                <input type="checkbox" 
                                                       :checked="isSubjectChecked('{{ $rec->id }}')" 
                                                       @click.stop="toggleSubject({{ $rec->id }}, {{ $root->id }}, @js(array_values(array_map('strval', $root->record_ids))))" 
                                                       style="width: 15px; height: 15px; cursor: pointer; accent-color: #dc2626;" 
                                                       title="Select subject">
                                                <span style="width: 20px; height: 20px; display: inline-block;"></span>
                                            @endif
                                        </div>
                                    </td>
                                    <td></td>
                                    <td style="padding-left: 28px;">
                                        <span class="sub-branch-line">│</span>
                                        @if(!empty($rec->is_batch))
                                            <span @click="toggleBatch('batch-{{ $rec->id }}')" style="font-weight: 600; color: #1e293b; cursor: pointer;" title="Click to expand/collapse batch records">{{ $rec->description }}</span>
                                        @else
                                            <span style="font-weight: 600; color: #1e293b;">{{ $rec->description }}</span>
                                        @endif
                                    </td>
                                    <td style="text-align: center; color: #475569; font-size: 12px;">{{ $rec->date_covered }}</td>
                                    <td style="text-align: center; color: #cbd5e1;">—</td>
                                    <td style="text-align: right; white-space: nowrap;">
                                        @if(empty($rec->is_batch))
                                            <button type="button" wire:click="openEditSubjectModal({{ $rec->id }})" class="nap-btn nap-btn-secondary" style="padding: 4px 8px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px;" title="View Record Details">
                                                <svg style="width: 13px; height: 13px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-7-9.542-7z"/></svg>
                                                View
                                            </button>
                                        @else
                                            <span style="color: #94a3b8; font-size: 11px;">—</span>
                                        @endif
                                    </td>
                                </tr>

                                @if(!empty($rec->is_batch) && !empty($rec->sub_periods))
                                    @foreach($rec->sub_periods as $subP)
                                        <tr class="record-sub-period-row" 
                                            :class="{ 'is-selected': isSelected('{{ (string)$subP->parent_rec_id }}') }"
                                            x-show="!isSubjectsCollapsed('root-{{ $root->id }}') && !isBatchCollapsed('batch-{{ $rec->id }}')">
                                            <td style="text-align: center; padding: 6px 4px; white-space: nowrap;">
                                                <div style="display: inline-flex; align-items: center; justify-content: center; gap: 4px;">
                                                    @if(!empty($subP->is_locked))
                                                        <span style="display: inline-flex; align-items: center; justify-content: center; width: 16px; height: 16px;" title="Packaged in active disposal form: {{ $subP->locked_cluster_name }}">
                                                            <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#16a34a" stroke-width="2.8" stroke-linecap="round" stroke-linejoin="round">
                                                                <polyline points="20 6 9 17 4 12"></polyline>
                                                            </svg>
                                                        </span>
                                                    @else
                                                        <input type="checkbox" 
                                                               :checked="isSubjectChecked('{{ (string)$subP->parent_rec_id }}')" 
                                                               @click.stop="toggleSubject({{ $subP->parent_rec_id }}, {{ $root->id }}, @js(array_values(array_map('strval', $root->record_ids))))" 
                                                               style="width: 15px; height: 15px; cursor: pointer; accent-color: #dc2626;" 
                                                               title="Select record item">
                                                    @endif
                                                    <span style="width: 20px; height: 20px; display: inline-block;"></span>
                                                </div>
                                            </td>
                                            <td></td>
                                            <td style="padding-left: 50px;">
                                                <span style="color: #94a3b8; margin-right: 4px;">└</span>
                                                <span style="font-weight: 500; color: #334155; font-size: 12px;">{{ $subP->description }}</span>
                                            </td>
                                            <td style="text-align: center; color: #64748b; font-size: 11.5px;">{{ $subP->date_covered }}</td>
                                            <td style="text-align: center; color: #cbd5e1;">—</td>
                                            <td style="text-align: right; white-space: nowrap;">
                                                <button type="button" wire:click="openEditSubjectModal({{ $subP->parent_rec_id ?? $rec->id }}, {{ $subP->period_id }})" class="nap-btn nap-btn-secondary" style="padding: 4px 8px; font-size: 11px; display: inline-flex; align-items: center; gap: 4px;" title="View Record Details">
                                                    <svg style="width: 13px; height: 13px;" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-7-9.542-7z"/></svg>
                                                    View
                                                </button>
                                            </td>
                                        </tr>
                                    @endforeach
                                @endif
                            @endforeach
                        @endif
                    @empty
                        <tr>
                            <td colspan="6" style="padding: 36px; text-align: center; color: #64748b;">
                                No expired records ready for disposal found matching filter criteria.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- PRINT PREVIEW MODAL (OFFICIAL NAP FORM 3 REVISED 2012 PDF LAYOUT) -->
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
            $previewLocs = [];
            $previewVols = [];

            if ($hasSelection) {
                foreach ($hierarchyTree as $root) {
                    if (!$root->has_children) {
                        $rootChildStrIds = array_map('strval', $root->record_ids);
                        $seriesMode = $seriesSelectionMode[(string)$root->id] ?? null;
                        $isSeriesSelected = ($seriesMode === 'series') || !empty(array_intersect($rootChildStrIds, $selectedIds));

                        if (!$isSeriesSelected) {
                            continue;
                        }

                        $flattenedItems[] = [
                            'type' => 'root_standalone',
                            'root' => $root,
                        ];
                        if (!empty($root->compiled_location)) $previewLocs[] = $root->compiled_location;
                        if (!empty($root->compiled_volume)) $previewVols[] = $root->compiled_volume;

                        // Conditional inclusion for subjects:
                        // If user selected the series directly, only the series is visible.
                        // If user selected specific subject(s), only those specific subject(s) are visible.
                        if ($seriesMode !== 'series') {
                            foreach ($root->direct_records as $rec) {
                                $recIdStr = (string)$rec->id;
                                if (!empty($selectedSubjectIds[$recIdStr])) {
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
                        }
                    } else {
                        $rootMode = $seriesSelectionMode[(string)$root->id] ?? null;
                        if ($rootMode === 'series') {
                            // User selected the entire parent record series directly!
                            // Only display the parent record series, without sub-series / subjects.
                            $flattenedItems[] = [
                                'type' => 'root_standalone',
                                'root' => $root,
                            ];
                            if (!empty($root->compiled_location)) $previewLocs[] = $root->compiled_location;
                            if (!empty($root->compiled_volume)) $previewVols[] = $root->compiled_volume;
                        } else {
                            $selectedSubs = [];
                            foreach ($root->sub_series as $sub) {
                                $subChildStrIds = array_map('strval', $sub->record_ids);
                                $subMode = $seriesSelectionMode[(string)$sub->id] ?? null;
                                $isSubSelected = ($subMode === 'series') || !empty(array_intersect($subChildStrIds, $selectedIds));

                                if ($isSubSelected) {
                                    $selectedSubs[] = [
                                        'sub'     => $sub,
                                        'subMode' => $subMode,
                                    ];
                                }
                            }

                            if (empty($selectedSubs)) {
                                continue;
                            }

                            $flattenedItems[] = [
                                'type' => 'root_header',
                                'root' => $root,
                            ];

                            foreach ($selectedSubs as $subData) {
                                $sub = $subData['sub'];
                                $subMode = $subData['subMode'];

                                $flattenedItems[] = [
                                    'type'   => 'sub_series',
                                    'sub'    => $sub,
                                    'root'   => $root,
                                    'indent' => 14,
                                ];
                                if (!empty($sub->compiled_location)) $previewLocs[] = $sub->compiled_location;
                                if (!empty($sub->compiled_volume)) $previewVols[] = $sub->compiled_volume;

                                if ($subMode !== 'series') {
                                    foreach ($sub->records as $rec) {
                                        $recIdStr = (string)$rec->id;
                                        if (!empty($selectedSubjectIds[$recIdStr])) {
                                            $flattenedItems[] = [
                                                'type'   => 'record',
                                                'rec'    => $rec,
                                                'indent' => 28,
                                            ];
                                            if (!empty($rec->is_batch) && !empty($rec->sub_periods)) {
                                                foreach ($rec->sub_periods as $subP) {
                                                    $flattenedItems[] = [
                                                        'type'   => 'record',
                                                        'rec'    => $subP,
                                                        'indent' => 40,
                                                    ];
                                                }
                                            }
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

            $effectivePrintLocation = ($hasSelection && !empty($previewLocs)) ? $compileLocationHelper($previewLocs) : '';
            $effectivePrintVolume = ($hasSelection && !empty($previewVols)) ? $compileVolumeHelper($previewVols) : '';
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
                            Print Preview: NAP Form No. 3 (Revised 2012)
                        </div>
                        <div style="color: #cbd5e1; font-size: 12px; margin-top: 2px;">
                            @if($hasSelection)
                                Showing only selected Record Series / Subjects (<span x-text="selectedIds.length"></span> records selected).
                            @else
                                Official Request for Authority to Dispose of Records Preview (No records selected — Blank Template).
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
                            ? max(60, 750 - (count($pageItems) * 22)) 
                            : max(60, 900 - (count($pageItems) * 22));
                    @endphp
                    <!-- Printable Sheet Matching the Official PDF Layout -->
                    <div class="print-sheet">
                        <!-- Top Form ID Line -->
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 4px; font-size: 8.5px; font-family: Arial, sans-serif;">
                            <div>
                                <div style="font-weight: bold;">NAP Form No. 3</div>
                                <div style="font-style: italic;">Revised 2012</div>
                            </div>
                            <div style="font-style: italic; font-size: 8.5px;">
                                Accomplish in 3 copies
                            </div>
                        </div>

                        <!-- Header Box -->
                        <table style="width: 100%; border-collapse: collapse; border: 2px solid #000; font-size: 9px; font-family: Arial, sans-serif; table-layout: fixed;">
                            <tr>
                                <td rowspan="2" style="width: 50%; border: 1px solid #000; text-align: center; padding: 6px; vertical-align: middle;">
                                    <div style="border: 1.5px solid #000; padding: 8px 6px; margin: 2px;">
                                        <div style="font-weight: bold; font-size: 10px; text-transform: uppercase;">NATIONAL ARCHIVES OF THE PHILIPPINES</div>
                                        <div style="font-size: 8.5px; font-style: italic; margin: 2px 0 6px 0;">Pambansang Sinupan ng Pilipinas</div>
                                        <div style="font-weight: 800; font-size: 10.5px; text-transform: uppercase; letter-spacing: 0.5px;">
                                            REQUEST FOR AUTHORITY TO DISPOSE<br>OF RECORDS
                                        </div>
                                    </div>
                                </td>
                                <td style="width: 50%; border: 1px solid #000; padding: 6px 8px; vertical-align: top;">
                                    <div><strong>AGENCY NAME:</strong> <span style="text-transform: uppercase;">{{ $cleanVal($agencyName) }}</span></div>
                                </td>
                            </tr>
                            <tr>
                                <td style="border: 1px solid #000; padding: 6px 8px; vertical-align: top;">
                                    <div><strong>ADDRESS:</strong> {{ $cleanVal($agencyAddress) }}</div>
                                </td>
                            </tr>
                            <tr>
                                <td style="border: 1px solid #000; padding: 6px 8px;">
                                    <strong>DATE:</strong> {{ $cleanVal($datePrepared) }}
                                </td>
                                <td style="border: 1px solid #000; padding: 6px 8px;">
                                    <strong>TELEPHONE NUMBER:</strong>
                                </td>
                            </tr>
                        </table>

                        <!-- Official Table (Revised 2012) -->
                        <table class="print-table" style="width: 100%; border-collapse: collapse; border: 2px solid #000; font-size: 9px; margin-top: 0; border-top: none; table-layout: fixed;">
                            <thead>
                                <tr>
                                    <th style="width: 14%; border: 1px solid #000; padding: 6px 5px; text-align: left; padding-left: 8px; font-weight: bold;">ITEM NO.</th>
                                    <th style="width: 46%; border: 1px solid #000; padding: 6px 5px; text-align: center; font-weight: bold;">RECORD SERIES TITLE AND DESCRIPTION</th>
                                    <th style="width: 20%; border: 1px solid #000; padding: 6px 5px; text-align: center; font-weight: bold;">PERIOD COVERED</th>
                                    <th style="width: 20%; border: 1px solid #000; padding: 6px 5px; text-align: center; font-weight: bold;">RETENTION PERIOD AND PROVISION/S COMPLIED (If Any)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($pageItems as $item)
                                    @if($item['type'] === 'root_standalone')
                                        @php
                                            $root = $item['root'];
                                            $rootItemFormatted = $root->item_number ? ($root->series_type_identifier ? $root->item_number . ' - ' . $root->series_type_identifier : $root->item_number) : ($root->series_type_identifier ?: '—');
                                        @endphp
                                        <tr style="vertical-align: top;">
                                            <td style="{{ $cellBorder }} text-align: center; padding: 12px 8px; line-height: 1.2; font-weight: bold;">{{ $cleanVal($rootItemFormatted) }}</td>
                                            <td style="{{ $cellBorder }} text-align: left; padding: 12px 8px; line-height: 1.2; font-weight: bold;">{{ strtoupper($cleanVal($root->series_title)) }}</td>
                                            <td style="{{ $cellBorder }} text-align: center; padding: 12px 8px; line-height: 1.2;">{{ $cleanVal($root->compiled_period) }}</td>
                                            <td style="{{ $cellBorder }} text-align: center; padding: 12px 8px; line-height: 1.2;">{{ $cleanVal(trim($root->total_period . ($root->remarks ? ' / ' . $root->remarks : ''))) }}</td>
                                        </tr>
                                    @elseif($item['type'] === 'root_header')
                                        @php
                                            $root = $item['root'];
                                            $rootItemFormatted = $root->item_number ? ($root->series_type_identifier ? $root->item_number . ' - ' . $root->series_type_identifier : $root->item_number) : ($root->series_type_identifier ?: '—');
                                        @endphp
                                        <tr style="vertical-align: top;">
                                            <td style="{{ $cellBorder }} text-align: center; padding: 12px 8px; line-height: 1.2; font-weight: bold;">{{ $cleanVal($rootItemFormatted) }}</td>
                                            <td style="{{ $cellBorder }} text-align: left; padding: 12px 8px; line-height: 1.2; font-weight: bold;">{{ strtoupper($cleanVal($root->series_title)) }}</td>
                                            <td style="{{ $cellBorder }} text-align: center; padding: 12px 8px; line-height: 1.2;"></td>
                                            <td style="{{ $cellBorder }} text-align: center; padding: 12px 8px; line-height: 1.2;"></td>
                                        </tr>
                                    @elseif($item['type'] === 'sub_series')
                                        @php
                                            $sub = $item['sub'];
                                            $subItemFormatted = !empty($sub->item_number) ? ($sub->series_type_identifier ? $sub->item_number . ' - ' . $sub->series_type_identifier : $sub->item_number) : '';
                                        @endphp
                                        <tr style="vertical-align: top;">
                                            <td style="{{ $cellBorder }} text-align: center; padding: 12px 8px; line-height: 1.2; font-size: 8.5px;">{{ $cleanVal($subItemFormatted) }}</td>
                                            <td style="{{ $cellBorder }} text-align: left; padding: 12px 8px 12px {{ $item['indent'] ?? 14 }}px; line-height: 1.2; font-weight: normal;">
                                                └ {{ $cleanVal($sub->series_title) }}
                                            </td>
                                            <td style="{{ $cellBorder }} text-align: center; padding: 12px 8px; line-height: 1.2;">{{ $cleanVal($sub->compiled_period) }}</td>
                                            <td style="{{ $cellBorder }} text-align: center; padding: 12px 8px; line-height: 1.2;">{{ $cleanVal(trim($sub->total_period . (($sub->remarks ?: $root->remarks) ? ' / ' . ($sub->remarks ?: $root->remarks) : ''))) }}</td>
                                        </tr>
                                    @elseif($item['type'] === 'record')
                                        @php $rec = $item['rec']; @endphp
                                        <tr style="vertical-align: top;">
                                            <td style="{{ $cellBorder }} text-align: center; padding: 12px 8px; line-height: 1.2;"></td>
                                            <td style="{{ $cellBorder }} text-align: left; padding: 12px 8px 12px {{ $item['indent'] ?? 20 }}px; line-height: 1.2; font-size: 8.5px;">
                                                @if(!empty($rec->is_sub_period))
                                                    <span style="margin-right: 2px;">└</span>
                                                @endif
                                                {{ $cleanVal($rec->description) }}
                                            </td>
                                            <td style="{{ $cellBorder }} text-align: center; padding: 12px 8px; line-height: 1.2;">{{ $cleanVal($rec->date_covered) }}</td>
                                            <td style="{{ $cellBorder }} text-align: center; padding: 12px 8px; line-height: 1.2;"></td>
                                        </tr>
                                    @endif
                                @endforeach

                                <!-- Tall vertical column lines extending to bottom table border -->
                                <tr style="height: {{ $computedFiller }}px;">
                                    <td style="{{ $cellBorder }}">&nbsp;</td>
                                    <td style="{{ $cellBorder }}">&nbsp;</td>
                                    <td style="{{ $cellBorder }}">&nbsp;</td>
                                    <td style="{{ $cellBorder }}">&nbsp;</td>
                                </tr>
                            </tbody>
                        </table>

                        <!-- Official Footer Blocks (Revised 2012) -->
                        @if($isLastPage)
                            <table style="width: 100%; border-collapse: collapse; border: 2px solid #000; border-top: none; font-size: 8.5px; page-break-inside: avoid; font-family: Arial, sans-serif;">
                                <tr>
                                    <td style="width: 50%; border: 1px solid #000; padding: 8px;">
                                        <strong>LOCATION OF RECORDS:</strong> {{ $cleanVal($effectivePrintLocation) }}
                                    </td>
                                    <td style="width: 50%; border: 1px solid #000; padding: 8px;">
                                        <strong>VOLUME IN CUBIC METER:</strong> {{ $cleanVal($effectivePrintVolume) }}
                                    </td>
                                </tr>
                                <tr>
                                    <td style="width: 50%; border: 1px solid #000; padding: 8px;">
                                        <strong>PREPARED BY:</strong> {{ $cleanVal($preparedBy) }}
                                    </td>
                                    <td style="width: 50%; border: 1px solid #000; padding: 8px;">
                                        <strong>POSITION:</strong>
                                    </td>
                                </tr>
                                <tr>
                                    <td colspan="2" style="border: 1px solid #000; padding: 14px 10px; vertical-align: top;">
                                        <strong>CERTIFIED AND APPROVED BY:</strong>
                                        <div style="font-size: 8px; margin-top: 6px; text-align: center; line-height: 1.4;">
                                            This is to certify that the above mentioned records are no longer needed and<br>not involved nor connected in any administrative or judicial cases.
                                        </div>
                                        <div style="margin-top: 36px; text-align: center; border-bottom: 1px solid #000; width: 45%; margin-left: auto; margin-right: 40px; font-weight: bold; font-size: 9px; min-height: 13px;">
                                            {{ $cleanVal($approvedBy) }}
                                        </div>
                                        <div style="text-align: center; font-size: 8px; margin-top: 3px; width: 45%; margin-left: auto; margin-right: 40px; line-height: 1.3;">
                                            Name and Signature of Agency Head<br>or Duly Authorized Representative
                                        </div>
                                    </td>
                                </tr>
                            </table>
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

    <!-- EDIT SUBJECT MODAL -->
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
                                                        <input type="checkbox" wire:model="editSubjectUtilities" value="{{ $uv->id }}" {{ !$canEditFields ? 'disabled' : '' }} style="accent-color: #dc2626; width: 14px; height: 14px; cursor: {{ !$canEditFields ? 'default' : 'pointer' }}; margin: 0;">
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
                                        <span style="font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.06em;">Attached Record File</span>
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

                    <!-- Footer Action Bar -->
                    @include('pages.rdp.reports.partials.edit-access-request-banner', [
                        'hasPermanentEdit' => $canEditDescription && !$hasApprovedEditGrant,
                        'requestSubmitAction' => 'submitRecordEditRequest',
                    ])

                    <div style="display: flex; justify-content: space-between; align-items: center; margin-top: 14px; border-top: 1px solid #e2e8f0; padding-top: 12px;">
                        <div>
                            @if($canCancelRecord)
                                <button type="button" wire:click="cancelRecord" wire:confirm="Are you sure you want to cancel this record? This will remove it from NAP Form 3." class="nap-btn" style="background: #fee2e2; color: #dc2626; border: 1px solid #fecaca; font-size: 12px; padding: 6px 12px;">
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

    <!-- CREATE DISPOSAL FORM MODAL -->
    @if($showClusterModal)
        <div class="modal-overlay" wire:click.self="closeClusterModal">
            <div class="modal-dialog">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; border-bottom: 1px solid #e2e8f0; padding-bottom: 12px;">
                    <h3 style="margin: 0; font-size: 16px; font-weight: 800; color: #0f172a;">Create Request for Disposal Authority Form</h3>
                    <button type="button" wire:click="closeClusterModal" style="background: none; border: none; font-size: 18px; cursor: pointer; color: #64748b; display: flex; align-items: center; justify-content: center; padding: 4px; border-radius: 6px;" title="Close Modal">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
                    </button>
                </div>

                <div style="display: flex; flex-direction: column; gap: 14px;">
                    <div style="background: #fef2f2; border: 1px solid #fecaca; border-radius: 8px; padding: 12px 16px; font-size: 13px; color: #991b1b; font-weight: 600; display: flex; align-items: center; gap: 8px;">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 6h18"></path><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"></path><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
                        <span>Packaging selected expired records into a Request for Disposal Authority submission form.</span>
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