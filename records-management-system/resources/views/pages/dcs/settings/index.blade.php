{{--
  DCS PAGE: DCS Settings catalogs
  FILE: resources/views/pages/dcs/settings/index.blade.php
  DEBUG: SettingsRecycleHelper; DocumentNumberSeriesHelper
--}}
<?php

/**
 * DCS file: DCS settings catalogs: document types, originators, offices, and related lists. Deleted catalog rows are hidden by SettingsRecycleHelper.
 */

use App\Helpers\OfficeIntakeHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
    use WithFileUploads;

    public string $modalKind = '';
    public ?int $editingId = null;
    public ?int $parentId = null;

    public string $docTypeName = '';
    /** @var list<array{name: string}> Optional sub-types when creating a top-level document type */
    public array $docTypeSubRows = [
        ['name' => ''],
    ];
    public string $originatorName = '';
    public string $facultyName = '';
    /** @var list<string> Multi-college membership for faculty modal */
    public array $facultyCollegeIds = [];
    public string $collegeId = '';
    public string $collegeName = '';
    public string $officeId = '';
    public string $programName = '';
    public string $programCode = '';
    /** @var list<array{code: string, name: string}> Optional programs when creating a college */
    public array $collegeProgramRows = [
        ['code' => '', 'name' => ''],
    ];
    public string $semesterName = '';
    public string $yearLevelName = '';
    public string $yearLevelOriginal = '';
    public ?int $yearLevelEditingId = null;
    public string $yearLevelScope = 'all';
    public string $yearLevelCollegeId = '';
    public string $yearLevelProgramId = '';
    public string $schoolYear = '';
    /** When saving a school year, mark it as the sole active S/Y for office intake. */
    public bool $schoolYearIsActive = false;
    public string $programId = '';
    public string $semesterId = '';
    public string $courseName = '';
    public string $courseCode = '';
    public string $courseYearLevel = '';
    public string $courseType = '';
    /** School year for the program-course form (distinct from catalog `$schoolYear` text field). */
    public string $courseSchoolYearId = '';
    /** @var list<int|string> Multi-select on the Course Names table */
    public array $selectedCourseIds = [];
    /** @var list<array{type: string, year_level: string, code: string, name: string}> */
    public array $courseRows = [
        ['type' => '', 'year_level' => '', 'code' => '', 'name' => ''],
    ];
    public string $bulkCollegeId = '';
    public string $bulkProgramId = '';
    public bool $bulkSelectionMode = false;
    public string $bulkFillSchoolYear = '';
    public string $bulkFillSemester = '';
    public string $bulkFillYear = '';
    public string $bulkFillType = '';
    /** @var list<array{id: int, semester_id: string, semester_name: string, year_level: string, course_type: string, school_year_id?: string, code: string, name: string}> */
    public array $bulkRows = [];
    public string $courseListCollegeId = '';
    public string $courseListProgramId = '';
    public string $courseListSchoolYearId = '';
    public int $courseListEpoch = 0;
    public string $copySourceSchoolYearId = '';
    public string $copyTargetSchoolYearId = '';
    public string $copyCollegeId = '';
    public string $copyProgramId = '';
    public string $copySemesterId = '';
    public bool $copySelectedOnly = false;
    public string $copyErrorMessage = '';
    /** @var list<int> Non-duplicate course IDs explicitly unselected by the user in Copy to S/Y modal */
    public array $copyExcludedCourseIds = [];
    /** Target college when importing faculty CSV (empty = read college_name from CSV column 2). */
    public string $importFacultyCollegeId = '';
    /** @var list<int|string> Multi-select on the Faculty table */
    public array $selectedFacultyIds = [];
    /** @var list<array{id: int, name: string, college_ids: list<int>}> */
    public array $bulkFacultyRows = [];
    /** @var list<int|string> Quick-assign colleges in bulk faculty edit */
    public array $bulkFacultyAssignColleges = [];
    /** Program-change guard in Add Courses modal */
    public string $confirmedProgramId = '';
    public string $pendingProgramId = '';
    public string $programChangeWarning = '';
    /** When set, Colleges section shows this college's programs (programs live under college). */
    public ?int $collegeDetailId = null;
    public $csvFile = null;

    public string $deleteTitle = '';
    public string $deleteMessage = '';
    /** @var list<string> Course/item labels displayed inside the delete confirmation modal */
    public array $deletePreviewItems = [];

    public string $sigFormKind = 'drf';
    public string $sigDocTypeKind = 'internal';
    public string $sigParentTypeId = '';
    public string $sigSubTypeId = '';
    /** @var list<int|string> Multi-select sub-types when assigning signatories */
    public array $sigSubTypeIds = [];
    /** College scope for Syllabi / TOS signatories (empty = All campuses default). */
    public string $sigCollegeId = '';
    public string $sigEffectiveFrom = '';
    public string $sigEffectiveUntil = '';
    public string $sigPreparedByName = '';
    public string $sigPreparedByDesignation = '';
    public string $sigReviewedByName = '';
    public string $sigReviewedByDesignation = '';
    public string $sigApprovedByName = '';
    public string $sigApprovedByDesignation = '';
    /** Recent list filter: all | parent:{id} | kind */
    public string $sigHistoryTab = 'all';
    /** Independent DRF / DCN chip filter for Recent signatories panel */
    public string $sigHistoryForm = 'drf';
    /** When editing a saved signatory timeline in place (e.g. fixing typos or dates). */
    public ?int $sigEditingId = null;
    public string $sigEditingDateRange = '';
    /** @var list<array{name: string}> */
    public array $sigReviewers = [['name' => '']];
    /** @var list<array{position: string, name: string}> */
    public array $sigApprovals = [['position' => '', 'name' => '']];
    public string $sigClusterCode = '';
    /** @var list<string> Multi-select clusters when creating signatory assignments */
    public array $sigClusterCodes = [];
    public string $sigOfficeId = '';
    /** Incremented after saving/resetting so Alpine & wire:ignore controls re-initialize cleanly. */
    public int $sigEditorRevision = 0;

    /**
     * Sets the active sig history tab.
     *
     * @param string $tab
     *
     * @return void
     */
    public function setSigHistoryTab(string $tab): void
    {
        $tab = trim($tab);
        $this->sigHistoryTab = $tab !== '' ? $tab : 'all';
    }

    public function setSigHistoryForm(string $form): void
    {
        $form = strtolower(trim($form)) === 'dcn' ? 'dcn' : 'drf';
        $this->sigHistoryForm = $form;
        $this->sigHistoryTab = 'all';
    }

    /**
     * Supplies view data, query collections, and metrics to the Blade template.
     * @return array
     */
    public function with(): array
    {
        return $this->catalog();
    }

    /**
     * Lifecycle hook executed after updating the sig form kind property.
     * @return void
     */
    public function updatedSigFormKind(): void
    {
        $this->sigEditingId = null;
        $this->sigEditingDateRange = '';
        $this->sigHistoryForm = $this->sigFormKind === 'dcn' ? 'dcn' : 'drf';
        $this->sigHistoryTab = 'all';
        $this->sigParentTypeId = '';
        $this->sigSubTypeId = '';
        $this->sigSubTypeIds = [];
        $this->sigCollegeId = '';
        $this->sigClusterCode = '';
        $this->sigClusterCodes = [];
        $this->sigOfficeId = '';
        $this->sigEditorRevision++;
        $this->loadSignatoryTemplateFields();
    }

    /**
     * Lifecycle hook executed after updating the sig doc type kind property.
     * @return void
     */
    public function updatedSigDocTypeKind(): void
    {
        $this->loadSignatoryTemplateFields();
    }

    /**
     * Lifecycle hook executed after updating the sig parent type id property.
     * @return void
     */
    public function updatedSigParentTypeId(): void
    {
        $this->sigSubTypeId = '';
        $this->sigSubTypeIds = [];
        $this->sigCollegeId = '';
        $this->sigClusterCode = '';
        $this->sigClusterCodes = [];
        $this->sigOfficeId = '';
        $this->syncSigDocTypeKindFromCatalog();
        $this->loadSignatoryTemplateFields();
    }

    /**
     * Lifecycle hook executed after updating the sig cluster code.
     */
    public function updatedSigClusterCode(): void
    {
        $this->sigClusterCode = OfficeIntakeHelper::normalizeClusterCode($this->sigClusterCode) ?? '';
        $this->sigClusterCodes = $this->sigClusterCode !== '' ? [$this->sigClusterCode] : [];
        // Always reset office when cluster changes to prevent mismatched cluster/office pairs.
        $this->sigOfficeId = '';
    }

    /**
     * Lifecycle hook executed after updating the sig office id.
     */
    public function updatedSigOfficeId(): void
    {
        $oid = (int) $this->sigOfficeId;
        if ($oid > 0) {
            $officeCluster = OfficeIntakeHelper::resolveOfficeClusterCode($oid);
            if ($officeCluster !== null && $this->sigClusterCode === '') {
                $this->sigClusterCode = $officeCluster;
                $this->sigClusterCodes = [$officeCluster];
            }
        }
    }

    private function resolvedSigClusterCode(): ?string
    {
        $codes = $this->resolvedSigClusterCodes();

        return count($codes) === 1 ? $codes[0] : null;
    }

    /**
     * Normalized, deduplicated list of selected cluster codes.
     *
     * @return list<string>
     */
    private function resolvedSigClusterCodes(): array
    {
        $clean = [];
        foreach ($this->sigClusterCodes as $raw) {
            $norm = OfficeIntakeHelper::normalizeClusterCode((string) $raw);
            if ($norm !== null && ! in_array($norm, $clean, true)) {
                $clean[] = $norm;
            }
        }
        if ($clean === [] && trim($this->sigClusterCode) !== '') {
            $norm = OfficeIntakeHelper::normalizeClusterCode($this->sigClusterCode);
            if ($norm !== null) {
                $clean[] = $norm;
            }
        }

        return $clean;
    }

    private function resolvedSigOfficeId(): ?int
    {
        if (count($this->resolvedSigClusterCodes()) > 1) {
            return null;
        }
        $id = (int) $this->sigOfficeId;

        return $id > 0 ? $id : null;
    }

    /**
     * Fast single-roundtrip scope sync triggered in the background by Alpine after
     * client-side instant dropdown updates (Document Type → Sub-type → Cluster → Office).
     *
     * @param  list<string|int>  $subIds
     * @param  list<string>|string  $clusterCodes
     */
    public function syncSigScopeLive(string $parentId, array $subIds, array|string $clusterCodes, string $officeId): void
    {
        $this->sigParentTypeId = trim($parentId);
        $cleanSubs = array_values(array_unique(array_filter(
            array_map(fn ($v) => (string) (int) $v, $subIds),
            fn ($v) => (int) $v > 0
        )));
        $this->sigSubTypeIds = $cleanSubs;
        $this->sigSubTypeId = count($cleanSubs) === 1 ? $cleanSubs[0] : '';

        $rawClusters = is_array($clusterCodes) ? $clusterCodes : [$clusterCodes];
        $cleanClusters = [];
        foreach ($rawClusters as $raw) {
            $norm = OfficeIntakeHelper::normalizeClusterCode((string) $raw);
            if ($norm !== null && ! in_array($norm, $cleanClusters, true)) {
                $cleanClusters[] = $norm;
            }
        }
        $this->sigClusterCodes = $cleanClusters;
        $this->sigClusterCode = count($cleanClusters) === 1 ? $cleanClusters[0] : '';
        $this->sigOfficeId = (count($cleanClusters) === 1 && (int) $officeId > 0) ? (string) (int) $officeId : '';
        $this->syncSigDocTypeKindFromCatalog();
    }

    /**
     * Lifecycle hook executed after updating the sig sub type id property.
     * @return void
     */
    public function updatedSigSubTypeId(): void
    {
        $this->sigSubTypeIds = $this->sigSubTypeId !== '' ? [(string) (int) $this->sigSubTypeId] : [];
        if (! $this->sigScopeNeedsCollege()) {
            $this->sigCollegeId = '';
        }
        $this->syncSigDocTypeKindFromCatalog();
        $this->loadSignatoryTemplateFields();
    }

    public function updatedSigSubTypeIds(): void
    {
        $clean = array_values(array_unique(array_filter(
            array_map(fn ($v) => (string) (int) $v, $this->sigSubTypeIds),
            fn ($v) => (int) $v > 0
        )));
        $this->sigSubTypeIds = $clean;
        $this->sigSubTypeId = count($clean) === 1 ? $clean[0] : '';
        if (! $this->sigScopeNeedsCollege()) {
            $this->sigCollegeId = '';
        }
        $this->syncSigDocTypeKindFromCatalog();
        if ($this->sigEditingId === null && count($clean) === 1) {
            $this->loadSignatoryTemplateFields();
        }
    }

    public function syncSigSubTypeSelection(array $ids): void
    {
        $this->sigSubTypeIds = $ids;
        $this->updatedSigSubTypeIds();
    }

    public function toggleAllSigSubTypes(): void
    {
        if ($this->sigParentTypeId === '' || ! Schema::hasTable('dcs_doc_types')) {
            return;
        }
        $q = DB::table('dcs_doc_types')->where('parent_id', (int) $this->sigParentTypeId);
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($q, 'dcs_doc_types');
        $allIds = $q->orderBy('doc_type_name')->pluck('id')->map(fn ($id) => (string) (int) $id)->all();
        if ($allIds === []) {
            $this->sigSubTypeIds = [];
            $this->sigSubTypeId = '';
            return;
        }
        $current = array_map('strval', $this->sigSubTypeIds);
        $missing = array_diff($allIds, $current);
        $this->sigSubTypeIds = $missing === [] ? [] : $allIds;
        $this->updatedSigSubTypeIds();
    }

    /**
     * Lifecycle hook executed after updating the sig college id property.
     * @return void
     */
    public function updatedSigCollegeId(): void
    {
        $this->loadSignatoryTemplateFields();
    }

    /** Syllabi / TOS sub-types require a college (or All campuses) scope. */
    private function sigScopeNeedsCollege(): bool
    {
        foreach ($this->sigSubTypeIds as $subRaw) {
            $sub = (int) $subRaw;
            if ($sub > 0 && OfficeIntakeHelper::isOfficeDrfSyllabiLike($sub)) {
                return true;
            }
        }
        $sub = (int) $this->sigSubTypeId;
        if ($sub > 0) {
            return OfficeIntakeHelper::isOfficeDrfSyllabiLike($sub);
        }

        return false;
    }

    /**
     * Resolved sig college id.
     * @return ?int
     */
    private function resolvedSigCollegeId(): ?int
    {
        if (! $this->sigScopeNeedsCollege()) {
            return null;
        }
        $id = (int) $this->sigCollegeId;

        return $id > 0 ? $id : null;
    }

    /** Align kind with catalog names so Internal/External types don't fight the Kind field. */
    private function syncSigDocTypeKindFromCatalog(): void
    {
        $id = $this->resolvedSigDocTypeId();
        if (! $id || ! Schema::hasTable('dcs_doc_types')) {
            return;
        }
        $row = DB::table('dcs_doc_types')->where('id', $id)->first(['doc_type_name', 'parent_id']);
        if (! $row) {
            return;
        }
        $label = trim((string) ($row->doc_type_name ?? ''));
        if (! empty($row->parent_id)) {
            $parent = DB::table('dcs_doc_types')->where('id', $row->parent_id)->value('doc_type_name');
            $label = trim((string) $parent.' '.$label);
        }
        $this->sigDocTypeKind = str_contains(mb_strtolower($label), 'external') ? 'external' : 'internal';
    }

    /**
     * Retrieves and populates signatory template fields data.
     * @return void
     */
    public function loadSignatoryTemplateFields(): void
    {
        // Start with clean, empty dates and signatory fields when selecting a scope.
        // Existing active/historical sets are shown in Recent Signatories (click Edit to load one).
        $this->sigEffectiveFrom = '';
        $this->sigEffectiveUntil = '';
        $this->sigPreparedByName = '';
        $this->sigPreparedByDesignation = '';
        $this->sigReviewedByName = '';
        $this->sigReviewedByDesignation = '';
        $this->sigApprovedByName = '';
        $this->sigApprovedByDesignation = '';
        $this->sigReviewers = [['name' => '']];
        $this->sigApprovals = [['position' => '', 'name' => '']];
    }

    /**
     * Creates a new sig reviewer row record.
     * @return void
     */
    public function addSigReviewerRow(): void
    {
        $this->sigReviewers[] = ['name' => ''];
    }

    /**
     * Deletes or deactivates the specified sig reviewer row.
     *
     * @param int $index
     *
     * @return void
     */
    public function removeSigReviewerRow(int $index): void
    {
        unset($this->sigReviewers[$index]);
        $this->sigReviewers = array_values($this->sigReviewers) ?: [['name' => '']];
    }

    /**
     * Creates a new sig approval row record.
     * @return void
     */
    public function addSigApprovalRow(): void
    {
        $this->sigApprovals[] = ['position' => '', 'name' => ''];
    }

    /**
     * Deletes or deactivates the specified sig approval row.
     *
     * @param int $index
     *
     * @return void
     */
    public function removeSigApprovalRow(int $index): void
    {
        unset($this->sigApprovals[$index]);
        $this->sigApprovals = array_values($this->sigApprovals) ?: [['position' => '', 'name' => '']];
    }

    /**
     * Begins new signatory assignment.
     * @return void
     */
    private function blockIfOutsideWorkingHours(): bool
    {
        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
            $this->dispatch('dcs-working-hours-blocked');
            return true;
        }
        return false;
    }

    public function beginNewSignatoryAssignment(): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        $this->sigEditingId = null;
        $this->sigEditingDateRange = '';
        $this->sigEffectiveFrom = '';
        $this->sigEffectiveUntil = '';

        // Preserve names if the user already typed new/edited signatories before clicking "Add new timeline".
        $docTypeId = $this->resolvedSigDocTypeId();
        $collegeId = $this->resolvedSigCollegeId();
        $saved = $docTypeId
            ? (OfficeIntakeHelper::signatoryTemplate(
                $this->sigFormKind,
                $this->sigDocTypeKind,
                $docTypeId,
                null,
                false,
                false,
                $collegeId,
                $this->resolvedSigClusterCode(),
                $this->resolvedSigOfficeId()
            ) ?? [])
            : [];

        $hasUserTypedChanges = false;
        if ($this->sigFormKind === 'drf') {
            $curRev = trim($this->sigReviewedByName);
            $curRevDesig = trim($this->sigReviewedByDesignation);
            $curApp = trim($this->sigApprovedByName);
            $curAppDesig = trim($this->sigApprovedByDesignation);
            $hasAny = $curRev !== '' || $curRevDesig !== '' || $curApp !== '' || $curAppDesig !== '';
            $matchesSaved = $curRev === trim((string) ($saved['reviewed_by_name'] ?? ''))
                && $curRevDesig === trim((string) ($saved['reviewed_by_designation'] ?? ''))
                && $curApp === trim((string) ($saved['approved_by_name'] ?? ''))
                && $curAppDesig === trim((string) ($saved['approved_by_designation'] ?? ''));
            $hasUserTypedChanges = $hasAny && ! $matchesSaved;
        } else {
            $curRev = collect($this->sigReviewers)->map(fn ($r) => trim((string) ($r['name'] ?? '')))->filter()->values()->all();
            $curApp = collect($this->sigApprovals)->map(fn ($r) => [trim((string) ($r['position'] ?? '')), trim((string) ($r['name'] ?? ''))])->filter(fn ($r) => $r[0] !== '' || $r[1] !== '')->values()->all();
            $savedRev = collect((array) ($saved['reviewers'] ?? []))->map(fn ($r) => trim((string) (is_array($r) ? ($r['name'] ?? '') : $r)))->filter()->values()->all();
            $savedApp = collect((array) ($saved['approvals'] ?? []))->map(fn ($r) => [trim((string) ($r['position'] ?? '')), trim((string) ($r['name'] ?? ''))])->filter(fn ($r) => $r[0] !== '' || $r[1] !== '')->values()->all();
            $hasAny = $curRev !== [] || $curApp !== [];
            $hasUserTypedChanges = $hasAny && ($curRev !== $savedRev || $curApp !== $savedApp);
        }

        if ($hasUserTypedChanges) {
            $this->flashToast('Kept your entered signatory names — pick From & Until dates for this new timeline.', 'info');

            return;
        }

        $this->sigPreparedByName = '';
        $this->sigPreparedByDesignation = '';
        $this->sigReviewedByName = '';
        $this->sigReviewedByDesignation = '';
        $this->sigApprovedByName = '';
        $this->sigApprovedByDesignation = '';
        $this->sigReviewers = [['name' => '']];
        $this->sigApprovals = [['position' => '', 'name' => '']];
        $this->flashToast('Fields cleared for a new timeline. Set From & Until dates and save when ready.', 'info');
    }

    /**
     * Loads a saved signatory timeline into the editor so typos or dates can be updated in place.
     *
     * @param int $id
     *
     * @return void
     */
    public function editSignatoryTemplate(int $id): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        \App\Helpers\RegisterQueryHelper::assertFullDcsUser('settings');

        $row = OfficeIntakeHelper::findSignatoryTemplateById($id);
        if (! $row) {
            $this->fail('Signatory timeline not found.');

            return;
        }

        $formKind = strtolower((string) ($row->form_kind ?? 'drf'));
        $this->sigFormKind = $formKind === 'dcn' ? 'dcn' : 'drf';

        $docTypeId = (int) ($row->doc_type_id ?? 0);
        if ($docTypeId > 0 && Schema::hasTable('dcs_doc_types')) {
            $dt = DB::table('dcs_doc_types')->where('id', $docTypeId)->first(['id', 'parent_id']);
            if ($dt && ! empty($dt->parent_id)) {
                $this->sigParentTypeId = (string) $dt->parent_id;
                $this->sigSubTypeId = (string) $dt->id;
                $this->sigSubTypeIds = [(string) $dt->id];
            } elseif ($dt) {
                $this->sigParentTypeId = (string) $dt->id;
                $this->sigSubTypeId = '';
                $this->sigSubTypeIds = [];
            }
        }

        $this->sigCollegeId = ! empty($row->college_id) ? (string) $row->college_id : '';
        $this->syncSigDocTypeKindFromCatalog();

        $fromRaw = data_get($row, 'effective_from');
        $untilRaw = data_get($row, 'effective_until');
        $this->sigEffectiveFrom = $fromRaw ? \Carbon\Carbon::parse((string) $fromRaw)->toDateString() : now()->toDateString();
        $this->sigEffectiveUntil = $untilRaw ? \Carbon\Carbon::parse((string) $untilRaw)->toDateString() : '';

        $payload = is_array($row->payload ?? null) ? $row->payload : [];
        $this->sigPreparedByName = (string) ($payload['prepared_by_name'] ?? '');
        $this->sigPreparedByDesignation = (string) ($payload['prepared_by_designation'] ?? '');
        $this->sigReviewedByName = (string) ($payload['reviewed_by_name'] ?? '');
        $this->sigReviewedByDesignation = (string) ($payload['reviewed_by_designation'] ?? '');
        $this->sigApprovedByName = (string) ($payload['approved_by_name'] ?? '');
        $this->sigApprovedByDesignation = (string) ($payload['approved_by_designation'] ?? '');

        $reviewers = [];
        foreach ((array) ($payload['reviewers'] ?? []) as $rev) {
            $name = trim((string) (is_array($rev) ? ($rev['name'] ?? '') : $rev));
            if ($name !== '') {
                $reviewers[] = ['name' => $name];
            }
        }
        $this->sigReviewers = $reviewers !== [] ? $reviewers : [['name' => '']];

        $approvals = [];
        foreach ((array) ($payload['approvals'] ?? []) as $apr) {
            if (! is_array($apr)) {
                continue;
            }
            $approvals[] = [
                'position' => trim((string) ($apr['position'] ?? '')),
                'name' => trim((string) ($apr['name'] ?? '')),
            ];
        }
        $this->sigApprovals = $approvals !== [] ? $approvals : [['position' => '', 'name' => '']];

        $this->sigClusterCode = OfficeIntakeHelper::normalizeClusterCode((string) ($row->cluster_code ?? '')) ?? '';
        $this->sigClusterCodes = $this->sigClusterCode !== '' ? [$this->sigClusterCode] : [];
        $this->sigOfficeId = ! empty($row->office_id) ? (string) ((int) $row->office_id) : '';
        $this->sigEditingId = $id;
        $this->sigEditingDateRange = OfficeIntakeHelper::formatSignatoryDateRange($fromRaw, $untilRaw);
        $this->sigEditorRevision++;
    }

    /**
     * Resets all signatory scope selections and input fields so a newly saved
     * document type / sub-type / cluster selection is cleared immediately.
     */
    private function resetSignatoryScopeAndFields(): void
    {
        $this->sigEditingId = null;
        $this->sigEditingDateRange = '';
        $this->sigParentTypeId = '';
        $this->sigSubTypeId = '';
        $this->sigSubTypeIds = [];
        $this->sigCollegeId = '';
        $this->sigClusterCode = '';
        $this->sigClusterCodes = [];
        $this->sigOfficeId = '';
        $this->loadSignatoryTemplateFields();
        $this->sigEditorRevision++;
    }

    /**
     * Exits in-place signatory timeline edit mode and reloads the active scope fields.
     *
     * @return void
     */
    public function cancelSignatoryEdit(): void
    {
        $this->resetSignatoryScopeAndFields();
    }

    /**
     * Submits and processes replace signatory assignment.
     * @return void
     */
    public function confirmReplaceSignatoryAssignment(): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        \App\Helpers\RegisterQueryHelper::assertFullDcsUser('settings');
        $targetClusters = $this->resolvedSigClusterCodes();
        if ($targetClusters === []) {
            $this->fail('Select at least one cluster for this signatory timeline.');

            return;
        }
        if (trim($this->sigEffectiveFrom) === '') {
            $this->fail('Select a From date for this signatory timeline.');

            return;
        }
        $effectiveOfficeId = count($targetClusters) === 1 ? $this->resolvedSigOfficeId() : null;
        $validatedPairs = [];
        try {
            foreach ($targetClusters as $clCode) {
                $validatedPairs[] = OfficeIntakeHelper::validateSignatoryClusterAndOffice(
                    $clCode,
                    $effectiveOfficeId
                );
            }
        } catch (\InvalidArgumentException $e) {
            $this->fail($e->getMessage());

            return;
        }
        $parentIdInt = (int) $this->sigParentTypeId;
        $hasSubs = $parentIdInt > 0 && Schema::hasTable('dcs_doc_types') && DB::table('dcs_doc_types')
            ->where('parent_id', $parentIdInt)
            ->when(Schema::hasColumn('dcs_doc_types', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->exists();
        $targetDocTypeIds = $hasSubs
            ? array_values(array_unique(array_filter(array_map('intval', $this->sigSubTypeIds), fn ($id) => $id > 0)))
            : array_values(array_filter([$this->resolvedSigDocTypeId()]));
        foreach ($targetDocTypeIds as $dtId) {
            $dtCollegeId = OfficeIntakeHelper::isOfficeDrfSyllabiLike($dtId)
                ? ((int) $this->sigCollegeId ?: null)
                : null;
            foreach ($validatedPairs as $scopePair) {
                $conflict = OfficeIntakeHelper::findSignatoryTimelineConflict(
                    $this->sigFormKind,
                    $dtId,
                    trim($this->sigEffectiveFrom),
                    null,
                    $dtCollegeId,
                    null,
                    true,
                    $scopePair['cluster_code'],
                    $scopePair['office_id']
                );
                if ($conflict !== null) {
                    $this->fail($conflict);

                    return;
                }
            }
        }
        if ($this->sigFormKind === 'drf') {
            if (trim($this->sigReviewedByName) === '' && trim($this->sigApprovedByName) === '') {
                $this->fail('Enter at least one signatory name (Reviewed by or Approved by) before saving.');

                return;
            }
        } else {
            $hasRev = collect($this->sigReviewers)->contains(fn ($r) => trim((string) ($r['name'] ?? '')) !== '');
            $hasApr = collect($this->sigApprovals)->contains(fn ($r) => trim((string) ($r['position'] ?? '')) !== '' || trim((string) ($r['name'] ?? '')) !== '');
            if (! $hasRev && ! $hasApr) {
                $this->fail('Enter at least one reviewer or approver before saving.');

                return;
            }
        }
        $this->resetValidation();
        $this->editingId = null;
        $this->parentId = null;
        $this->deleteTitle = 'Replace active assignment';
        $this->deleteMessage = 'Save this as the new active set? The current open assignment for this type will end.';
        $this->modalKind = 'signatory:replace';
        $this->dispatch('settings-open-modal');
    }

    /**
     * Persists signatory template changes to the database.
     * @return void
     */
    public function saveSignatoryTemplate(): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        \App\Helpers\RegisterQueryHelper::assertFullDcsUser('settings');

        if ($this->sigFormKind === 'drf') {
            $payload = [
                'prepared_by_name' => '',
                'prepared_by_designation' => '',
                'reviewed_by_name' => trim($this->sigReviewedByName),
                'reviewed_by_designation' => trim($this->sigReviewedByDesignation),
                'approved_by_name' => trim($this->sigApprovedByName),
                'approved_by_designation' => trim($this->sigApprovedByDesignation),
            ];
            if ($payload['reviewed_by_name'] === '' && $payload['approved_by_name'] === '') {
                $this->fail('Enter at least one signatory name (Reviewed by or Approved by) before saving.');

                return;
            }
        } else {
            $payload = [
                'reviewers' => collect($this->sigReviewers)
                    ->map(fn ($r) => ['name' => trim((string) ($r['name'] ?? ''))])
                    ->filter(fn ($r) => $r['name'] !== '')
                    ->values()
                    ->all(),
                'approvals' => collect($this->sigApprovals)
                    ->map(fn ($r) => [
                        'position' => trim((string) ($r['position'] ?? '')),
                        'name' => trim((string) ($r['name'] ?? '')),
                    ])
                    ->filter(fn ($r) => $r['position'] !== '' || $r['name'] !== '')
                    ->values()
                    ->all(),
            ];
            if ($payload['reviewers'] === [] && $payload['approvals'] === []) {
                $this->fail('Enter at least one reviewer or approver before saving.');

                return;
            }
        }

        try {
            $docTypeId = $this->resolvedSigDocTypeId();
            if (! $docTypeId) {
                $this->fail('Select a Document type from the catalog.');

                return;
            }
            $from = trim($this->sigEffectiveFrom);
            if ($from === '') {
                $this->fail('Select a From date for this signatory timeline.');

                return;
            }
            $targetClusters = $this->resolvedSigClusterCodes();
            if ($targetClusters === []) {
                $this->fail('Select at least one cluster for this signatory timeline.');

                return;
            }
            $effectiveOfficeId = count($targetClusters) === 1 ? $this->resolvedSigOfficeId() : null;
            $validatedPairs = [];
            foreach ($targetClusters as $clCode) {
                $validatedPairs[] = OfficeIntakeHelper::validateSignatoryClusterAndOffice(
                    $clCode,
                    $effectiveOfficeId
                );
            }

            $this->syncSigDocTypeKindFromCatalog();
            $until = trim($this->sigEffectiveUntil) !== '' ? trim($this->sigEffectiveUntil) : null;
            if ($this->sigEditingId !== null) {
                $singlePair = $validatedPairs[0];
                OfficeIntakeHelper::updateSignatoryTemplate(
                    $this->sigEditingId,
                    $this->sigFormKind,
                    $this->sigDocTypeKind,
                    $payload,
                    auth()->id(),
                    $docTypeId,
                    $from,
                    $until,
                    $this->resolvedSigCollegeId(),
                    $singlePair['cluster_code'],
                    $singlePair['office_id']
                );
                $this->flashToast('Signatory timeline updated.', 'success');
                $this->resetSignatoryScopeAndFields();
                $this->dispatch('sig-clean');

                return;
            }

            // Check if the chosen parent document type has sub-types; if so, save for every selected sub-type × cluster.
            $parentIdInt = (int) $this->sigParentTypeId;
            $hasSubs = $parentIdInt > 0 && Schema::hasTable('dcs_doc_types') && DB::table('dcs_doc_types')
                ->where('parent_id', $parentIdInt)
                ->when(Schema::hasColumn('dcs_doc_types', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
                ->exists();

            if ($hasSubs) {
                $targetDocTypeIds = array_values(array_unique(array_filter(
                    array_map('intval', $this->sigSubTypeIds),
                    fn ($id) => $id > 0
                )));
                if ($targetDocTypeIds === []) {
                    $this->fail('Select at least one sub-type.');

                    return;
                }
            } else {
                $targetDocTypeIds = [$docTypeId];
            }

            // Pre-check all selected (docType × cluster) pairs for timeline conflicts before saving any.
            foreach ($targetDocTypeIds as $targetDtId) {
                $dtCollegeId = OfficeIntakeHelper::isOfficeDrfSyllabiLike($targetDtId)
                    ? ((int) $this->sigCollegeId ?: null)
                    : null;
                foreach ($validatedPairs as $scopePair) {
                    $conflict = OfficeIntakeHelper::findSignatoryTimelineConflict(
                        $this->sigFormKind,
                        $targetDtId,
                        $from,
                        $until,
                        $dtCollegeId,
                        null,
                        $until === null,
                        $scopePair['cluster_code'],
                        $scopePair['office_id']
                    );
                    if ($conflict !== null) {
                        $this->fail($conflict);

                        return;
                    }
                }
            }

            foreach ($targetDocTypeIds as $targetDtId) {
                $dtCollegeId = OfficeIntakeHelper::isOfficeDrfSyllabiLike($targetDtId)
                    ? ((int) $this->sigCollegeId ?: null)
                    : null;
                foreach ($validatedPairs as $scopePair) {
                    OfficeIntakeHelper::saveSignatoryTemplate(
                        $this->sigFormKind,
                        $this->sigDocTypeKind,
                        $payload,
                        auth()->id(),
                        $targetDtId,
                        $from,
                        $until,
                        $dtCollegeId,
                        $scopePair['cluster_code'],
                        $scopePair['office_id']
                    );
                }
            }

            $subCount = count($targetDocTypeIds);
            $clusterCount = count($validatedPairs);
            if ($hasSubs && $subCount > 1 && $clusterCount > 1) {
                $toastMsg = "Signatory assignment saved for {$subCount} sub-types across {$clusterCount} clusters.";
            } elseif ($hasSubs && $subCount > 1) {
                $toastMsg = "Signatory assignment saved for {$subCount} sub-types.";
            } elseif ($clusterCount > 1) {
                $toastMsg = "Signatory assignment saved across {$clusterCount} clusters.";
            } else {
                $toastMsg = 'Signatory assignment saved for this scope and date window.';
            }
            $this->flashToast($toastMsg, 'success');
            $this->resetSignatoryScopeAndFields();
            $this->dispatch('sig-clean');
            if ($this->modalKind === 'signatory:replace') {
                $this->closeModal();
            }
        } catch (\Throwable $e) {
            $this->fail($e->getMessage() ?: 'Could not save signatory assignment.');
        }
    }

    /**
     * Resolved sig doc type id.
     * @return ?int
     */
    private function resolvedSigDocTypeId(): ?int
    {
        $sub = (int) $this->sigSubTypeId;
        if ($sub > 0) {
            return $sub;
        }
        $parent = (int) $this->sigParentTypeId;

        return $parent > 0 ? $parent : null;
    }

    /**
     * Closes the modal.
     * @return void
     */
    public function closeModal(): void
    {
        $this->editingId = null;
        $this->parentId = null;
        $this->modalKind = '';
        $this->reset([
            'docTypeName', 'originatorName',
            'facultyName', 'facultyCollegeIds', 'collegeId', 'collegeName', 'officeId', 'programName', 'programCode',
            'semesterName', 'yearLevelName', 'yearLevelOriginal', 'yearLevelEditingId', 'yearLevelScope', 'yearLevelCollegeId', 'yearLevelProgramId', 'schoolYear', 'schoolYearIsActive', 'programId', 'semesterId', 'courseName', 'courseCode', 'courseYearLevel', 'courseType', 'courseSchoolYearId',
            'bulkCollegeId', 'bulkProgramId', 'bulkFillSchoolYear', 'bulkFillSemester', 'bulkFillYear', 'bulkFillType',
            'copySourceSchoolYearId', 'copyTargetSchoolYearId', 'copyCollegeId', 'copyProgramId', 'copySemesterId', 'copyErrorMessage',
            'deleteTitle', 'deleteMessage',
        ]);
        $this->copySelectedOnly = false;
        $this->copyExcludedCourseIds = [];
        $this->deletePreviewItems = [];
        $this->bulkSelectionMode = false;
        $this->facultyCollegeIds = [];
        $this->schoolYearIsActive = false;
        $this->collegeProgramRows = [['code' => '', 'name' => '']];
        $this->docTypeSubRows = [['name' => '']];
        $this->courseRows = [['type' => '', 'year_level' => '', 'code' => '', 'name' => '']];
        $this->bulkRows = [];
        $this->csvFile = null;
        $this->resetValidation();
        $this->dispatch('settings-close-modal');
    }

    /**
     * Displays the doc type dialog or panel.
     *
     * @param ?int $id
     * @param ?int $parentId
     *
     * @return void
     */
    public function openDocType(?int $id = null, ?int $parentId = null): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        $this->resetFormFor('docType', $id);
        $this->parentId = $parentId;
        $this->docTypeSubRows = [['name' => '']];
        if ($id) {
            $row = DB::table('dcs_doc_types')->where('id', $id)->first();
            abort_unless($row, 404);
            $this->docTypeName = $row->doc_type_name;
            $this->parentId = $row->parent_id ? (int) $row->parent_id : null;
        }
    }

    /**
     * Displays the sub type dialog or panel.
     *
     * @param int $parentId
     *
     * @return void
     */
    public function openSubType(int $parentId): void
    {
        $this->openDocType(null, $parentId);
    }

    /**
     * Adds another blank sub-type row in the Add Document Type modal.
     */
    public function addDocTypeSubRow(): void
    {
        $this->docTypeSubRows[] = ['name' => ''];
    }

    /**
     * Removes a sub-type row from the Add Document Type modal.
     */
    public function removeDocTypeSubRow(int $index): void
    {
        if (count($this->docTypeSubRows) <= 1) {
            $this->docTypeSubRows = [['name' => '']];

            return;
        }
        unset($this->docTypeSubRows[$index]);
        $this->docTypeSubRows = array_values($this->docTypeSubRows);
    }

    /**
     * Displays the originator dialog or panel.
     *
     * @param ?int $id
     *
     * @return void
     */
    public function openOriginator(?int $id = null): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        abort_unless(Schema::hasTable('dcs_originators'), 404);
        $this->resetFormFor('originator', $id);
        if ($id) {
            $row = DB::table('dcs_originators')->where('id', $id)->first();
            abort_unless($row, 404);
            $this->originatorName = $row->originator_name;
        }
    }

    /**
     * Displays the faculty dialog or panel.
     *
     * @param ?int $id
     *
     * @return void
     */
    public function openFaculty(?int $id = null): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        $this->resetFormFor('faculty', $id);
        $this->facultyCollegeIds = [];
        if ($id) {
            $row = DB::table('dcs_faculties')->where('id', $id)->first();
            abort_unless($row, 404);
            $this->facultyName = $row->faculty_name;
            $this->facultyCollegeIds = array_map(
                'strval',
                \App\Helpers\FacultyCollegeHelper::collegeIdsFor((int) $id)
            );
        }
    }

    /**
     * Displays the college dialog or panel.
     *
     * @param ?int $id
     *
     * @return void
     */
    public function openCollege(?int $id = null): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        $this->resetFormFor('college', $id);
        $this->officeId = '';
        $this->collegeName = '';
        $this->programName = '';
        $this->programCode = '';
        $this->collegeProgramRows = [['code' => '', 'name' => '']];
        if ($id) {
            $row = DB::table('dcs_colleges')->where('id', $id)->first();
            abort_unless($row, 404);
            $this->collegeName = $row->college_name;
            $this->officeId = $row->office_id !== null ? (string) $row->office_id : '';
        }
    }

    /**
     * Adds another optional program row in the Add College modal.
     */
    public function addCollegeProgramRow(): void
    {
        $this->collegeProgramRows[] = ['code' => '', 'name' => ''];
    }

    /**
     * Removes an optional program row in the Add College modal.
     */
    public function removeCollegeProgramRow(int $index): void
    {
        if (count($this->collegeProgramRows) <= 1) {
            $this->collegeProgramRows = [['code' => '', 'name' => '']];
            return;
        }
        unset($this->collegeProgramRows[$index]);
        $this->collegeProgramRows = array_values($this->collegeProgramRows);
    }

    /**
     * Drill into a college to manage its programs.
     */
    public function openCollegePrograms(int $id): void
    {
        abort_unless(DB::table('dcs_colleges')->where('id', $id)->exists(), 404);
        $this->collegeDetailId = $id;
    }

    /**
     * Back to the colleges list.
     */
    public function closeCollegePrograms(): void
    {
        $this->collegeDetailId = null;
    }

    /**
     * Lifecycle hook executed after updating the office id property.
     *
     * @param ?string $value
     *
     * @return void
     */
    public function updatedOfficeId(?string $value): void
    {
        if ($this->modalKind !== 'college' || ! $value) {
            return;
        }
        $office = $value ? DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('id', (int) $value)->first() : null;
        $this->collegeName = $office->office_name ?? '';
    }

    /**
     * Displays the program dialog or panel.
     *
     * @param ?int $id
     *
     * @return void
     */
    /**
     * Edit an existing program, or open Add Program (optionally locked to a college).
     */
    public function openProgram(?int $id = null): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        $this->resetFormFor('program', $id);
        $this->collegeId = '';
        $this->programName = '';
        $this->programCode = '';
        if ($id) {
            $row = DB::table('dcs_programs')->where('id', $id)->first();
            abort_unless($row, 404);
            $this->collegeId = (string) $row->college_id;
            $this->programName = $row->program_name;
            $this->programCode = $row->program_code ?? '';
            $this->collegeDetailId = (int) $row->college_id;
            return;
        }

        if ($this->collegeDetailId) {
            $this->collegeId = (string) $this->collegeDetailId;
        }
    }

    /**
     * Add a program under a specific college (from the college detail page).
     */
    public function openProgramForCollege(int $collegeId): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        abort_unless(DB::table('dcs_colleges')->where('id', $collegeId)->exists(), 404);
        $this->collegeDetailId = $collegeId;
        $this->openProgram(null);
        $this->collegeId = (string) $collegeId;
    }

    /**
     * Displays the semester dialog or panel.
     *
     * @param ?int $id
     *
     * @return void
     */
    public function openSemester(?int $id = null): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        $this->resetFormFor('semester', $id);
        if ($id) {
            $row = DB::table('dcs_semesters')->where('id', $id)->first();
            abort_unless($row, 404);
            $this->semesterName = $row->semester_name;
        }
    }

    /**
     * Displays the school year dialog or panel.
     *
     * @param ?int $id
     *
     * @return void
     */
    public function openSchoolYear(?int $id = null): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        $this->resetFormFor('schoolYear', $id);
        $this->schoolYearIsActive = false;
        if ($id) {
            $row = DB::table('dcs_school_years')->where('id', $id)->first();
            abort_unless($row, 404);
            $this->schoolYear = $row->school_year;
            $this->schoolYearIsActive = Schema::hasColumn('dcs_school_years', 'is_active')
                && ! empty($row->is_active);
        }
    }

    /**
     * Make this the only active school year (used by office intake / requestors).
     */
    public function activateSchoolYear(int $id): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        if (! Schema::hasTable('dcs_school_years') || ! Schema::hasColumn('dcs_school_years', 'is_active')) {
            $this->fail('School year activation is not available yet. Run migrations first.');
            return;
        }
        $row = DB::table('dcs_school_years')->where('id', $id)->first();
        abort_unless($row, 404);
        if (Schema::hasColumn('dcs_school_years', 'deleted_at') && ! empty($row->deleted_at)) {
            $this->fail('Restore this school year from the Recycle Bin before activating it.');
            return;
        }

        DB::table('dcs_school_years')->update(['is_active' => false]);
        DB::table('dcs_school_years')->where('id', $id)->update(['is_active' => true]);
        $this->done('Active school year set to ' . $row->school_year . '. Office intake will only offer this year.');
    }

    /**
     * Displays the program course dialog or panel.
     *
     * @param ?int $id
     *
     * @return void
     */
    public function openProgramCourse(?int $id = null): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        if ($id !== null) {
            $selected = array_values(array_unique(array_filter(array_map('intval', $this->selectedCourseIds))));
            if (count($selected) > 1 && in_array($id, $selected, true)) {
                $this->openSelectedCoursesBulk();

                return;
            }
        }

        $this->resetFormFor('programCourse', $id);
        $this->courseRows = [['type' => '', 'year_level' => '', 'code' => '', 'name' => '']];
        $this->courseName = '';
        $this->courseCode = '';
        $this->programId = '';
        $this->courseSchoolYearId = '';
        $this->courseType = '';
        $this->courseYearLevel = '';
        $hasSchoolYear = Schema::hasColumn('dcs_program_courses', 'school_year_id');
        if ($id) {
            $rowQ = DB::table('dcs_program_courses')->where('id', $id);
            \App\Helpers\SettingsRecycleHelper::applyNotDeleted($rowQ, 'dcs_program_courses');
            $row = $rowQ->first();
            abort_unless($row, 404);
            $this->programId = $row->program_id !== null ? (string) $row->program_id : '';
            $this->semesterId = (string) $row->semester_id;
            $this->courseYearLevel = $row->year_level ?? '';
            $this->courseType = $row->course_type ?? '';
            $this->courseName = $row->course_name;
            $this->courseCode = $row->course_code ?? '';
            if ($hasSchoolYear && ! empty($row->school_year_id)) {
                $this->courseSchoolYearId = (string) $row->school_year_id;
            }
        } else {
            if ($this->courseListProgramId !== '') {
                // Prefill program from the Course Names list filter; leave type open.
                $this->programId = (string) $this->courseListProgramId;
            }
            if ($hasSchoolYear && Schema::hasTable('dcs_school_years') && Schema::hasColumn('dcs_school_years', 'is_active')) {
                $activeQ = DB::table('dcs_school_years')->where('is_active', true);
                \App\Helpers\SettingsRecycleHelper::applyNotDeleted($activeQ, 'dcs_school_years');
                $activeId = $activeQ->value('id');
                if ($activeId) {
                    $this->courseSchoolYearId = (string) $activeId;
                }
            }
        }
        $this->confirmedProgramId = $this->programId;
        $this->pendingProgramId = '';
        $this->programChangeWarning = '';
    }

    public function updatedProgramId(?string $value): void
    {
        if ($this->modalKind !== 'programCourse' || $this->editingId) {
            return;
        }
        $next = trim((string) $value);
        $hasInput = count($this->courseRows) > 1;
        if (! $hasInput) {
            foreach ($this->courseRows as $row) {
                if (
                    trim((string) ($row['code'] ?? '')) !== ''
                    || trim((string) ($row['name'] ?? '')) !== ''
                    || trim((string) ($row['type'] ?? '')) !== ''
                    || trim((string) ($row['year_level'] ?? '')) !== ''
                ) {
                    $hasInput = true;
                    break;
                }
            }
        }

        if ($this->confirmedProgramId !== '' && $this->confirmedProgramId !== $next && $hasInput) {
            $this->pendingProgramId = $next;
            $this->programId = $this->confirmedProgramId;
            $this->programChangeWarning = 'Changing the College / Program will clear all courses you entered below.';

            return;
        }

        $this->confirmedProgramId = $next;
        $this->pendingProgramId = '';
        $this->programChangeWarning = '';
        $this->courseRows = [['type' => '', 'year_level' => '', 'code' => '', 'name' => '']];
    }

    public function confirmProgramChange(): void
    {
        if ($this->pendingProgramId !== '') {
            $this->programId = $this->pendingProgramId;
            $this->confirmedProgramId = $this->pendingProgramId;
        }
        $this->pendingProgramId = '';
        $this->programChangeWarning = '';
        $this->courseRows = [['type' => '', 'year_level' => '', 'code' => '', 'name' => '']];
    }

    public function cancelProgramChange(): void
    {
        $this->pendingProgramId = '';
        $this->programChangeWarning = '';
    }

    public function updatedCourseType(?string $value): void
    {
        if ($this->modalKind !== 'programCourse' || ! $this->editingId) {
            return;
        }
        $progId = $this->programId !== '' ? (int) $this->programId : null;
        $allowed = \App\Helpers\CourseTypeRules::allowedYearLevelsForScope($value, null, $progId);
        if ($this->courseYearLevel !== '' && ! in_array($this->courseYearLevel, $allowed, true)) {
            $this->courseYearLevel = '';
        }
    }

    /**
     * When a bulk-add row's course type changes, clear an invalid year level.
     */
    public function updatedCourseRows(mixed $value, ?string $key = null): void
    {
        if ($this->modalKind !== 'programCourse' || $this->editingId) {
            return;
        }
        $key = (string) $key;
        if ($key === '' || ! str_ends_with($key, '.type')) {
            return;
        }
        $index = (int) explode('.', $key)[0];
        if (! isset($this->courseRows[$index])) {
            return;
        }
        $type = trim((string) ($this->courseRows[$index]['type'] ?? ''));
        $year = trim((string) ($this->courseRows[$index]['year_level'] ?? ''));
        $progId = $this->programId !== '' ? (int) $this->programId : null;
        $allowed = \App\Helpers\CourseTypeRules::allowedYearLevelsForScope($type !== '' ? $type : null, null, $progId);
        if ($year !== '' && ! in_array($year, $allowed, true)) {
            $this->courseRows[$index]['year_level'] = '';
        }
    }

    /**
     * Sets the active course list college.
     *
     * @param string $collegeId
     *
     * @return void
     */
    public function setCourseListCollege(string $collegeId = ''): void
    {
        $this->courseListCollegeId = $collegeId === 'all' ? '' : $collegeId;
        $this->courseListProgramId = '';
        $this->clearCourseSelection();
    }

    /**
     * Sets the active course list program.
     *
     * @param string $programId
     *
     * @return void
     */
    public function setCourseListProgram(string $programId = ''): void
    {
        $this->courseListProgramId = $programId === 'all' ? '' : $programId;
        $this->clearCourseSelection();
    }

    public function setCourseListSchoolYear(string $schoolYearId = ''): void
    {
        $this->courseListSchoolYearId = $schoolYearId === 'all' ? '' : $schoolYearId;
        $this->clearCourseSelection();
    }

    /**
     * Displays the program courses bulk dialog or panel.
     *
     * @param ?string $collegeId
     * @param ?string $programId
     *
     * @return void
     */
    public function openProgramCoursesBulk(?string $collegeId = null, ?string $programId = null): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        $this->resetFormFor('programCoursesBulk', null);
        $this->bulkSelectionMode = false;
        $this->bulkCollegeId = $collegeId && $collegeId !== 'all' ? (string) $collegeId : '';
        $this->bulkProgramId = $programId && $programId !== 'all' ? (string) $programId : '';
        $this->bulkFillSchoolYear = '';
        $this->bulkFillSemester = '';
        $this->bulkFillYear = '';
        $this->bulkFillType = '';
        $this->bulkRows = [];
        if ($this->bulkProgramId !== '') {
            $this->ensureBulkCollegeFromProgram();
            $this->loadBulkProgramCourses();
        }
    }

    /**
     * Lifecycle hook executed after updating the bulk college id property.
     *
     * @param ?string $value
     *
     * @return void
     */
    public function updatedBulkCollegeId(?string $value): void
    {
        if ($this->modalKind !== 'programCoursesBulk') {
            return;
        }
        $this->bulkProgramId = '';
        if (! $this->bulkSelectionMode) {
            $this->bulkRows = [];
        }
        $this->resetValidation();
    }

    /**
     * Lifecycle hook executed after updating the bulk program id property.
     *
     * @param ?string $value
     *
     * @return void
     */
    public function updatedBulkProgramId(?string $value): void
    {
        if ($this->modalKind !== 'programCoursesBulk') {
            return;
        }
        if (! $this->bulkSelectionMode) {
            $this->loadBulkProgramCourses();
        }
    }

    /**
     * Updated action.
     *
     * @param string $name
     * @param mixed $value
     *
     * @return void
     */
    public function updated(string $name, mixed $value = null): void
    {
        if (! str_starts_with($name, 'bulkRows.')) {
            return;
        }

        $this->resetErrorBag($name);
        $this->resetErrorBag('bulkRows');
    }

    /**
     * Filters and queries bulk fill based on criteria.
     *
     * @param bool $blanksOnly
     *
     * @return void
     */
    public function applyBulkFill(bool $blanksOnly = true): void
    {
        if ($this->modalKind !== 'programCoursesBulk' || $this->bulkRows === []) {
            return;
        }
        $schoolYear = trim($this->bulkFillSchoolYear);
        $semester = trim($this->bulkFillSemester);
        $year = trim($this->bulkFillYear);
        $type = trim($this->bulkFillType);
        if ($schoolYear === '' && $semester === '' && $year === '' && $type === '') {
            $this->fail('Pick a school year, semester, year level, and/or course type to apply.');
            return;
        }
        foreach ($this->bulkRows as $i => $row) {
            if ($schoolYear !== '' && (! $blanksOnly || trim((string) ($row['school_year_id'] ?? '')) === '')) {
                $this->bulkRows[$i]['school_year_id'] = $schoolYear;
                $this->resetErrorBag("bulkRows.{$i}.school_year_id");
            }
            if ($semester !== '' && (! $blanksOnly || trim((string) ($row['semester_id'] ?? '')) === '')) {
                $this->bulkRows[$i]['semester_id'] = $semester;
                $this->resetErrorBag("bulkRows.{$i}.semester_id");
            }
            if ($year !== '' && (! $blanksOnly || trim((string) ($row['year_level'] ?? '')) === '')) {
                $this->bulkRows[$i]['year_level'] = $year;
                $this->resetErrorBag("bulkRows.{$i}.year_level");
            }
            if ($type !== '' && (! $blanksOnly || trim((string) ($row['course_type'] ?? '')) === '')) {
                $this->bulkRows[$i]['course_type'] = $type;
                $this->resetErrorBag("bulkRows.{$i}.course_type");
            }
        }
        $this->resetErrorBag('bulkRows');
    }

    /**
     * Creates a new course row record.
     * @return void
     */
    public function addCourseRow(): void
    {
        $this->courseRows[] = ['type' => '', 'year_level' => '', 'code' => '', 'name' => ''];
        $this->dispatch('settings-focus-last-course-row');
    }

    /**
     * Deletes or deactivates the specified course row.
     *
     * @param int $index
     *
     * @return void
     */
    public function removeCourseRow(int $index): void
    {
        if (count($this->courseRows) <= 1) {
            $this->courseRows = [['type' => '', 'year_level' => '', 'code' => '', 'name' => '']];
            return;
        }
        unset($this->courseRows[$index]);
        $this->courseRows = array_values($this->courseRows);
    }

    /**
     * Displays the import originators dialog or panel.
     * @return void
     */
    public function openImportOriginators(): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        abort_unless(Schema::hasTable('dcs_originators'), 404);
        $this->csvFile = null;
        $this->resetFormFor('importOriginators', null);
    }

    /**
     * Displays the import faculties dialog or panel.
     * @return void
     */
    public function openImportFaculties(?string $collegeId = null): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        $this->csvFile = null;
        $this->importFacultyCollegeId = ($collegeId !== null && $collegeId !== '' && $collegeId !== 'all')
            ? (string) (int) $collegeId
            : '';
        $this->resetFormFor('importFaculties', null);
    }

    public function toggleFacultySelection(int $id): void
    {
        $selected = array_values(array_unique(array_filter(array_map('intval', $this->selectedFacultyIds))));
        if (in_array($id, $selected, true)) {
            $this->selectedFacultyIds = array_values(array_diff($selected, [$id]));
        } else {
            $selected[] = $id;
            $this->selectedFacultyIds = $selected;
        }
    }

    public function toggleSelectAllFaculties(array $visibleIds): void
    {
        $visible = array_values(array_unique(array_filter(array_map('intval', $visibleIds), fn ($id) => $id > 0)));
        if ($visible === []) {
            $this->selectedFacultyIds = [];
            return;
        }
        $selected = array_values(array_unique(array_filter(array_map('intval', $this->selectedFacultyIds))));
        $missing = array_diff($visible, $selected);
        $this->selectedFacultyIds = $missing === []
            ? array_values(array_diff($selected, $visible))
            : array_values(array_unique(array_merge($selected, $visible)));
    }

    public function openSelectedFacultiesBulk(?array $ids = null): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        \App\Helpers\RegisterQueryHelper::assertFullDcsUser('settings');
        if (is_array($ids)) {
            $this->selectedFacultyIds = $ids;
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $this->selectedFacultyIds), fn ($id) => $id > 0)));
        if ($ids === []) {
            $this->fail('Select at least one faculty record first.');
            return;
        }
        $q = DB::table('dcs_faculties')->whereIn('id', $ids)->orderBy('faculty_name');
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($q, 'dcs_faculties');
        $rows = $q->get(['id', 'faculty_name']);
        if ($rows->isEmpty()) {
            $this->selectedFacultyIds = [];
            $this->fail('Selected faculty records were not found.');
            return;
        }
        $colMap = \App\Helpers\FacultyCollegeHelper::collegeIdsByFaculty($rows->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->bulkFacultyRows = $rows->map(fn ($r) => [
            'id' => (int) $r->id,
            'name' => trim((string) $r->faculty_name),
            'college_ids' => array_map('strval', $colMap[(int) $r->id] ?? []),
        ])->values()->all();
        $this->bulkFacultyAssignColleges = [];
        $this->resetFormFor('facultiesBulk', null);
    }

    public function applyBulkFacultyColleges(string $mode = 'add'): void
    {
        $targetIds = array_values(array_unique(array_filter(array_map('strval', $this->bulkFacultyAssignColleges), fn ($v) => $v !== '')));
        if ($targetIds === []) {
            return;
        }
        foreach ($this->bulkFacultyRows as $idx => $row) {
            $current = array_map('strval', $row['college_ids'] ?? []);
            $this->bulkFacultyRows[$idx]['college_ids'] = $mode === 'replace'
                ? $targetIds
                : array_values(array_unique(array_merge($current, $targetIds)));
        }
    }

    private function saveFacultiesBulk(): void
    {
        if ($this->bulkFacultyRows === []) {
            $this->fail('No faculty rows to save.');
            return;
        }

        $rules = [
            'bulkFacultyRows' => 'required|array|min:1',
            'bulkFacultyRows.*.id' => 'required|integer',
            'bulkFacultyRows.*.name' => 'required|string|max:255',
            'bulkFacultyRows.*.college_ids' => 'required|array|min:1',
            'bulkFacultyRows.*.college_ids.*' => 'integer|exists:dcs_colleges,id',
        ];
        $this->validate($rules, [
            'bulkFacultyRows.*.name.required' => 'Faculty name is required.',
            'bulkFacultyRows.*.college_ids.required' => 'Select at least one college.',
            'bulkFacultyRows.*.college_ids.min' => 'Select at least one college.',
        ]);

        $seenNames = [];
        foreach ($this->bulkFacultyRows as $idx => $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $lower = mb_strtolower($name);
            if (isset($seenNames[$lower])) {
                $this->addError("bulkFacultyRows.{$idx}.name", 'Duplicate name in selection.');
                return;
            }
            $seenNames[$lower] = true;

            $existsQ = DB::table('dcs_faculties')
                ->whereRaw('LOWER(TRIM(faculty_name)) = ?', [$lower])
                ->where('id', '!=', (int) $row['id']);
            \App\Helpers\SettingsRecycleHelper::applyNotDeleted($existsQ, 'dcs_faculties');
            if ($existsQ->exists()) {
                $this->addError("bulkFacultyRows.{$idx}.name", 'Another faculty with this name already exists.');
                return;
            }
        }

        $now = now();
        DB::transaction(function () use ($now) {
            foreach ($this->bulkFacultyRows as $row) {
                $id = (int) $row['id'];
                $name = trim((string) $row['name']);
                $cids = array_values(array_unique(array_map('intval', $row['college_ids'] ?? [])));
                DB::table('dcs_faculties')->where('id', $id)->update([
                    'faculty_name' => $name,
                    'updated_at' => $now,
                ]);
                \App\Helpers\FacultyCollegeHelper::sync($id, $cids);
            }
        });

        $count = count($this->bulkFacultyRows);
        $this->selectedFacultyIds = [];
        $this->bulkFacultyRows = [];
        $this->dispatch('dcs-faculties-cleared');
        $this->done("Updated {$count} faculty " . ($count === 1 ? 'record' : 'records') . '.');
    }

    public function confirmDestroySelectedFaculties(?array $ids = null): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        if (! \App\Helpers\RegisterQueryHelper::isDcsSoftDeleteEnabled()) {
            $this->fail('Delete is disabled. Ask an administrator to enable it in Admin Console → System Settings → Document Control (DCS).');
            return;
        }
        if (is_array($ids)) {
            $this->selectedFacultyIds = $ids;
        }
        $ids = array_values(array_unique(array_filter(array_map('intval', $this->selectedFacultyIds), fn ($id) => $id > 0)));
        if ($ids === []) {
            $this->fail('Select at least one faculty record first.');
            return;
        }
        $q = DB::table('dcs_faculties')->whereIn('id', $ids)->orderBy('faculty_name');
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($q, 'dcs_faculties');
        $names = $q->pluck('faculty_name')->map(fn ($n) => trim((string) $n))->filter()->values()->all();
        if ($names === []) {
            $this->selectedFacultyIds = [];
            $this->fail('Selected faculty records were not found.');
            return;
        }

        $this->resetFormFor('facultiesSelected:delete', null);
        $this->deleteTitle = 'Delete Selected Faculty (' . count($names) . ')';
        $this->deleteMessage = 'Move the selected faculty records to the Admin Console Recycle Bin?';
        $this->deletePreviewItems = $names;
    }

    private function destroySelectedFaculties(): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $this->selectedFacultyIds), fn ($id) => $id > 0)));
        if ($ids === []) {
            $this->closeModal();
            return;
        }
        $deleted = 0;
        foreach ($ids as $id) {
            if (\App\Helpers\SettingsRecycleHelper::supports('dcs_faculties')) {
                \App\Helpers\SettingsRecycleHelper::softDelete('dcs_faculties', $id);
                $deleted++;
            } else {
                DB::table('dcs_faculties')->where('id', $id)->delete();
                $deleted++;
            }
        }
        $this->selectedFacultyIds = [];
        $this->dispatch('dcs-faculties-cleared');
        $this->done("Deleted {$deleted} faculty " . ($deleted === 1 ? 'record' : 'records') . '.');
    }

    /**
     * Runs csv import.
     * @return void
     */
    public function runCsvImport(): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        \App\Helpers\RegisterQueryHelper::assertFullDcsUser('settings');
        match ($this->modalKind) {
            'importOriginators' => $this->importOriginatorsFromCsv(),
            'importFaculties' => $this->importFacultiesFromCsv(),
            default => null,
        };
    }

    /**
     * Submits and processes delete.
     *
     * @param string $kind
     * @param int $id
     * @param string $title
     * @param string $message
     *
     * @return void
     */
    public function confirmDelete(string $kind, int $id, string $title, string $message): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        if (! \App\Helpers\RegisterQueryHelper::isDcsSoftDeleteEnabled()) {
            $this->fail('Delete is disabled. Ask an administrator to enable it in Admin Console → System Settings → Document Control (DCS).');

            return;
        }

        if ($kind === 'programCourse') {
            $selectedStr = array_values(array_unique(array_map('strval', $this->selectedCourseIds)));
            if (count($selectedStr) > 1 && in_array((string) $id, $selectedStr, true)) {
                $this->confirmDestroySelectedProgramCourses();

                return;
            }
        }

        $this->resetFormFor('delete', $id);
        $this->deleteTitle = $title;
        $this->deleteMessage = $message;
        $this->deletePreviewItems = [];
        $this->bulkSelectionMode = false;
        if ($kind === 'programCourse' && $id > 0 && Schema::hasTable('dcs_program_courses')) {
            $cols = ['course_name'];
            if (Schema::hasColumn('dcs_program_courses', 'course_code')) {
                $cols[] = 'course_code';
            }
            $row = DB::table('dcs_program_courses')->where('id', $id)->first($cols);
            if ($row) {
                $code = trim((string) ($row->course_code ?? ''));
                $name = trim((string) ($row->course_name ?? ''));
                $this->deletePreviewItems = [$code !== '' ? "{$code} — {$name}" : $name];
            }
        }
        $this->modalKind = $kind . ':delete';
    }

    /**
     * Saves changes to the database.
     * @return void
     */
    public function save(): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        \App\Helpers\RegisterQueryHelper::assertFullDcsUser('settings');
        match ($this->modalKind) {
            'docType' => $this->saveDocType(),
            'originator' => $this->saveOriginator(),
            'faculty' => $this->saveFaculty(),
            'facultiesBulk' => $this->saveFacultiesBulk(),
            'college' => $this->saveCollege(),
            'program' => $this->saveProgram(),
            'semester' => $this->saveSemester(),
            'yearLevel' => $this->saveYearLevel(),
            'schoolYear' => $this->saveSchoolYear(),
            'programCourse' => $this->saveProgramCourse(),
            'programCoursesBulk' => $this->saveProgramCoursesBulk(),
            'programCoursesCopySy' => $this->copyProgramCoursesToSchoolYear(),
            default => null,
        };
    }

    /**
     * Opens the Add / Edit Year Level modal.
     *
     * @param ?string $existing
     *
     * @return void
     */
    public function openYearLevel(?string $existing = null, ?int $id = null): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        $this->resetFormFor('yearLevel', $existing !== null || $id !== null ? ($id ?: 1) : null);
        $this->yearLevelEditingId = $id;
        $this->yearLevelOriginal = $existing !== null ? trim($existing) : '';
        $this->yearLevelName = $this->yearLevelOriginal;
        $this->yearLevelScope = 'all';
        $this->yearLevelCollegeId = '';
        $this->yearLevelProgramId = '';

        if ($id !== null || $this->yearLevelOriginal !== '') {
            $records = \App\Helpers\CourseTypeRules::yearLevelRecords();
            $match = null;
            foreach ($records as $rec) {
                if ($id !== null && $rec['id'] === $id) {
                    $match = $rec;
                    break;
                }
                if ($id === null && $rec['name'] === $this->yearLevelOriginal) {
                    $match = $rec;
                    break;
                }
            }
            if ($match !== null) {
                $this->yearLevelEditingId = $match['id'];
                $this->yearLevelName = $match['name'];
                $this->yearLevelOriginal = $match['name'];
                $this->yearLevelScope = $match['scope_type'];
                $this->yearLevelCollegeId = $match['college_id'] ? (string) $match['college_id'] : '';
                $this->yearLevelProgramId = $match['program_id'] ? (string) $match['program_id'] : '';
            }
        }
    }

    public function updatedYearLevelScope(): void
    {
        if ($this->yearLevelScope === 'all') {
            $this->yearLevelCollegeId = '';
            $this->yearLevelProgramId = '';
        } elseif ($this->yearLevelScope === 'college') {
            $this->yearLevelProgramId = '';
        }
    }

    private function saveYearLevel(): void
    {
        $rules = [
            'yearLevelName' => 'required|string|max:50',
            'yearLevelScope' => 'required|in:all,college,program',
        ];
        if ($this->yearLevelScope === 'college') {
            $rules['yearLevelCollegeId'] = 'required|integer|exists:dcs_colleges,id';
        } elseif ($this->yearLevelScope === 'program') {
            $rules['yearLevelProgramId'] = 'required|integer|exists:dcs_programs,id';
        }
        $this->validate($rules);

        $name = trim($this->yearLevelName);
        $orig = trim($this->yearLevelOriginal);
        $collegeId = $this->yearLevelScope === 'college'
            ? (int) $this->yearLevelCollegeId
            : ($this->yearLevelScope === 'program' && $this->yearLevelCollegeId !== '' ? (int) $this->yearLevelCollegeId : null);
        $programId = $this->yearLevelScope === 'program' ? (int) $this->yearLevelProgramId : null;
        if ($programId !== null && $collegeId === null) {
            $collegeId = (int) (DB::table('dcs_programs')->where('id', $programId)->value('college_id') ?? 0) ?: null;
        }

        $records = \App\Helpers\CourseTypeRules::yearLevelRecords();
        foreach ($records as $rec) {
            $sameId = $this->yearLevelEditingId !== null && $rec['id'] === $this->yearLevelEditingId;
            if ($sameId) {
                continue;
            }
            if (
                mb_strtolower($rec['name']) === mb_strtolower($name)
                && (int) ($rec['college_id'] ?? 0) === (int) ($collegeId ?? 0)
                && (int) ($rec['program_id'] ?? 0) === (int) ($programId ?? 0)
            ) {
                $this->addError('yearLevelName', 'This year level already exists for the selected assignment.');

                return;
            }
        }

        \App\Helpers\CourseTypeRules::saveYearLevelRecord(
            $this->yearLevelEditingId,
            $name,
            $collegeId,
            $programId
        );

        if ($orig !== '' && $orig !== $name && Schema::hasColumn('dcs_program_courses', 'year_level')) {
            $updQ = DB::table('dcs_program_courses')->where('year_level', $orig);
            if ($programId !== null) {
                $updQ->where('program_id', $programId);
            } elseif ($collegeId !== null) {
                $progIds = DB::table('dcs_programs')->where('college_id', $collegeId)->pluck('id')->all();
                if ($progIds !== []) {
                    $updQ->whereIn('program_id', $progIds);
                }
            }
            $updQ->update(['year_level' => $name]);
        }

        $this->done($this->yearLevelEditingId !== null ? 'Year level updated.' : 'Year level added.');
    }

    public function confirmDeleteYearLevel(string $label, ?int $id = null): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        \App\Helpers\RegisterQueryHelper::assertFullDcsUser('settings');
        $this->resetValidation();
        $this->editingId = $id ?: 1;
        $this->yearLevelEditingId = $id;
        $this->parentId = null;
        $this->yearLevelOriginal = trim($label);
        $this->deleteTitle = 'Remove Year Level';
        $this->deleteMessage = 'Remove "' . $this->yearLevelOriginal . '" from the year level options? Existing courses with this label keep their data.';
        $this->modalKind = 'yearLevel:delete';
        $this->dispatch('settings-open-modal');
    }

    private function destroyYearLevel(): void
    {
        $records = \App\Helpers\CourseTypeRules::yearLevelRecords();
        if (count($records) <= 1) {
            $this->closeModal();
            $this->fail('At least one year level must remain.');

            return;
        }
        \App\Helpers\CourseTypeRules::deleteYearLevelRecord($this->yearLevelEditingId, $this->yearLevelOriginal);
        $this->done('Year level removed.');
    }

    /**
     * Deletes or deactivates the record.
     * @return void
     */
    public function destroy(): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        \App\Helpers\RegisterQueryHelper::assertFullDcsUser('settings');
        if (! \App\Helpers\RegisterQueryHelper::isDcsSoftDeleteEnabled()) {
            $this->closeModal();
            $this->fail('Delete is disabled by the administrator.');

            return;
        }

        $kind = str_replace(':delete', '', $this->modalKind);
        $id = (int) $this->editingId;

        match ($kind) {
            'docType' => $this->destroyDocType($id),
            'originator' => $this->destroyOriginator($id),
            'faculty' => $this->destroyFaculty($id),
            'facultiesSelected' => $this->destroySelectedFaculties(),
            'college' => $this->destroyCollege($id),
            'program' => $this->destroyProgram($id),
            'semester' => $this->destroySemester($id),
            'yearLevel' => $this->destroyYearLevel(),
            'schoolYear' => $this->destroySchoolYear($id),
            'programCourse' => $this->destroyProgramCourse($id),
            'programCoursesSelected' => $this->destroySelectedProgramCourses(),
            default => null,
        };
    }

    /**
     * Persists doc type changes to the database.
     * @return void
     */
    private function saveDocType(): void
    {
        $this->validate(['docTypeName' => 'required|string|max:255']);
        $parentId = $this->editingId
            ? DB::table('dcs_doc_types')->where('id', $this->editingId)->value('parent_id')
            : $this->parentId;

        $exists = DB::table('dcs_doc_types')
            ->where('doc_type_name', $this->docTypeName)
            ->where('parent_id', $parentId)
            ->when($this->editingId, fn ($q) => $q->where('id', '!=', $this->editingId));
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($exists, 'dcs_doc_types');
        if ($exists->exists()) {
            $this->fail('Another entry with this name already exists at the same level.');
            return;
        }

        $payload = ['doc_type_name' => $this->docTypeName];

        if ($this->editingId) {
            DB::table('dcs_doc_types')->where('id', $this->editingId)->update($payload);

            $this->done('Updated successfully.');
            return;
        }

        // Creating a top-level type: optional sub-types in the same modal (like college + programs).
        $subRows = [];
        if ($parentId === null) {
            foreach ($this->docTypeSubRows as $i => $row) {
                $name = trim((string) ($row['name'] ?? ''));
                if ($name === '') {
                    continue;
                }
                if (mb_strlen($name) > 255) {
                    $this->addError("docTypeSubRows.{$i}.name", 'Sub-type name may not be greater than 255 characters.');
                    continue;
                }
                $subRows[] = ['index' => $i, 'name' => $name];
            }
            if ($this->getErrorBag()->isNotEmpty()) {
                return;
            }

            $namesSeen = [];
            foreach ($subRows as $entry) {
                $key = mb_strtolower($entry['name']);
                if (isset($namesSeen[$key])) {
                    $this->addError("docTypeSubRows.{$entry['index']}.name", 'Duplicate sub-type name in this list.');
                    continue;
                }
                $namesSeen[$key] = true;
            }
            if ($this->getErrorBag()->isNotEmpty()) {
                return;
            }
        }

        $newId = (int) DB::table('dcs_doc_types')->insertGetId(array_merge($payload, [
            'parent_id' => $parentId,
        ]));

        if ($parentId === null && $newId > 0 && $subRows !== []) {
            DB::table('dcs_doc_types')->insert(array_map(
                fn (array $entry) => [
                    'doc_type_name' => $entry['name'],
                    'parent_id' => $newId,
                ],
                $subRows
            ));
            $count = count($subRows);
            $this->done($count === 1
                ? 'Document type and sub-type added.'
                : "Document type and {$count} sub-types added.");

            return;
        }

        $this->done($parentId ? 'Sub-type added.' : 'Document type added.');
    }

    /**
     * Persists originator changes to the database.
     * @return void
     */
    private function saveOriginator(): void
    {
        if (! Schema::hasTable('dcs_originators')) {
            $this->fail('Originators table is not available. Run pending migrations.');
            return;
        }

        $this->validate([
            'originatorName' => 'required|string|max:500',
        ]);

        $names = \App\Helpers\RegisterPersistHelper::splitPersonNames($this->originatorName);
        if ($names === []) {
            $this->fail('Enter a valid originator name.');
            return;
        }

        if ($this->editingId) {
            if (count($names) > 1) {
                $this->fail('Enter only one originator name when editing. Add multiple originators separately.');
                return;
            }
            $name = mb_substr($names[0], 0, 255);
            $existsQ = DB::table('dcs_originators')
                ->whereRaw('LOWER(TRIM(originator_name)) = ?', [mb_strtolower($name)])
                ->where('id', '!=', $this->editingId);
            \App\Helpers\SettingsRecycleHelper::applyNotDeleted($existsQ, 'dcs_originators');
            if ($existsQ->exists()) {
                $this->fail('An originator with this name already exists.');
                return;
            }
            DB::table('dcs_originators')->where('id', $this->editingId)->update([
                'originator_name' => $name,
                'updated_at' => now(),
            ]);
            $this->done('Originator updated.');
            return;
        }

        $added = 0;
        $skipped = 0;
        $now = now();
        foreach ($names as $personName) {
            $personName = mb_substr($personName, 0, 255);
            $existsQ = DB::table('dcs_originators')
                ->whereRaw('LOWER(TRIM(originator_name)) = ?', [mb_strtolower($personName)]);
            \App\Helpers\SettingsRecycleHelper::applyNotDeleted($existsQ, 'dcs_originators');
            if ($existsQ->exists()) {
                $skipped++;
                continue;
            }
            DB::table('dcs_originators')->insert([
                'originator_name' => $personName,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $added++;
        }

        if ($added === 0) {
            $this->fail('Originator already exists.');
            return;
        }

        $msg = $added === 1 && $skipped === 0
            ? 'Originator added.'
            : ($skipped > 0
                ? "{$added} originator(s) added; {$skipped} duplicate(s) skipped."
                : "{$added} originators added.");
        $this->done($msg);
    }

    /**
     * Persists faculty changes to the database.
     * @return void
     */
    private function saveFaculty(): void
    {
        $this->validate([
            'facultyName' => 'required|string|max:500',
            'facultyCollegeIds' => 'required|array|min:1',
            'facultyCollegeIds.*' => 'integer|exists:dcs_colleges,id',
        ], [
            'facultyCollegeIds.required' => 'Select at least one college for this faculty.',
            'facultyCollegeIds.min' => 'Select at least one college for this faculty.',
        ]);

        $collegeIds = array_values(array_unique(array_map('intval', $this->facultyCollegeIds)));
        $names = \App\Helpers\RegisterPersistHelper::splitPersonNames($this->facultyName);
        if ($names === []) {
            $this->fail('Enter a valid faculty name.');
            return;
        }

        if ($this->editingId) {
            if (count($names) > 1) {
                $this->fail('Enter only one faculty name when editing. Add multiple faculty members separately.');
                return;
            }
            $name = mb_substr($names[0], 0, 255);
            $existsQ = DB::table('dcs_faculties')
                ->whereRaw('LOWER(TRIM(faculty_name)) = ?', [mb_strtolower($name)])
                ->where('id', '!=', $this->editingId);
            \App\Helpers\SettingsRecycleHelper::applyNotDeleted($existsQ, 'dcs_faculties');
            if ($existsQ->exists()) {
                $this->fail('A faculty with this name already exists. Edit that record to add colleges.');
                return;
            }
            DB::table('dcs_faculties')->where('id', $this->editingId)->update([
                'faculty_name' => $name,
                'updated_at' => now(),
            ]);
            \App\Helpers\FacultyCollegeHelper::sync((int) $this->editingId, $collegeIds);
            $this->done('Faculty updated.');
            return;
        }

        $added = 0;
        $linked = 0;
        $skipped = 0;
        $now = now();
        foreach ($names as $personName) {
            $personName = mb_substr($personName, 0, 255);
            $existsQ = DB::table('dcs_faculties')
                ->whereRaw('LOWER(TRIM(faculty_name)) = ?', [mb_strtolower($personName)]);
            \App\Helpers\SettingsRecycleHelper::applyNotDeleted($existsQ, 'dcs_faculties');
            $existingId = (int) ($existsQ->value('id') ?: 0);

            if ($existingId > 0) {
                $attachedAny = false;
                foreach ($collegeIds as $cid) {
                    if (\App\Helpers\FacultyCollegeHelper::attach($existingId, $cid)) {
                        $attachedAny = true;
                    }
                }
                if ($attachedAny) {
                    $linked++;
                } else {
                    $skipped++;
                }
                continue;
            }

            $facultyId = (int) DB::table('dcs_faculties')->insertGetId([
                'faculty_name' => $personName,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            \App\Helpers\FacultyCollegeHelper::sync($facultyId, $collegeIds);
            $added++;
        }

        if ($added === 0 && $linked === 0) {
            $this->fail('A faculty with this name already exists. Edit that record to add colleges.');
            return;
        }

        if ($added === 1 && $linked === 0 && $skipped === 0) {
            $this->done('Faculty added.');
            return;
        }

        $parts = [];
        if ($added > 0) {
            $parts[] = "{$added} faculty added";
        }
        if ($linked > 0) {
            $parts[] = "{$linked} existing linked to selected college(s)";
        }
        if ($skipped > 0) {
            $parts[] = "{$skipped} duplicate(s) skipped";
        }
        $this->done(implode('; ', $parts) . '.');
    }

    /**
     * Processes and imports originators from csv from uploaded file.
     * @return void
     */
    private function importOriginatorsFromCsv(): void
    {
        if (! Schema::hasTable('dcs_originators')) {
            $this->fail('Originators table is not available. Run pending migrations.');
            return;
        }

        $this->validate([
            'csvFile' => 'required|file|mimes:csv,txt|max:2048',
        ], [
            'csvFile.required' => 'Please choose a CSV file.',
            'csvFile.mimes' => 'Upload a .csv file.',
        ]);

        $rows = $this->readCsvRows($this->csvFile->getRealPath());
        if ($rows === []) {
            $this->fail('The CSV file is empty.');
            return;
        }

        $added = 0;
        $skipped = 0;
        $now = now();
        foreach ($rows as $cols) {
            $rawName = trim((string) ($cols[0] ?? ''));
            if ($rawName === '' || $this->isCsvHeaderValue($rawName, ['originator', 'originator_name', 'name'])) {
                continue;
            }
            foreach (\App\Helpers\RegisterPersistHelper::splitPersonNames($rawName) as $name) {
                if (mb_strlen($name) > 255) {
                    $skipped++;
                    continue;
                }
                $existsQ = DB::table('dcs_originators')
                    ->whereRaw('LOWER(TRIM(originator_name)) = ?', [mb_strtolower($name)]);
                \App\Helpers\SettingsRecycleHelper::applyNotDeleted($existsQ, 'dcs_originators');
                if ($existsQ->exists()) {
                    $skipped++;
                    continue;
                }
                DB::table('dcs_originators')->insert([
                    'originator_name' => $name,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
                $added++;
            }
        }

        if ($added === 0 && $skipped === 0) {
            $this->fail('No originator names found in the CSV.');
            return;
        }

        $this->csvFile = null;
        $this->done($this->csvImportSummary('originator', $added, $skipped));
    }

    /**
     * Processes and imports faculties from csv from uploaded file.
     * @return void
     */
    private function importFacultiesFromCsv(): void
    {
        $rules = [
            'csvFile' => 'required|file|mimes:csv,txt|max:2048',
        ];
        if ($this->importFacultyCollegeId !== '') {
            $rules['importFacultyCollegeId'] = 'integer|exists:dcs_colleges,id';
        }
        $this->validate($rules, [
            'csvFile.required' => 'Please choose a CSV file.',
            'csvFile.mimes' => 'Upload a .csv file.',
        ]);

        $rows = $this->readCsvRows($this->csvFile->getRealPath());
        if ($rows === []) {
            $this->fail('The CSV file is empty.');
            return;
        }

        $fixedCollegeId = $this->importFacultyCollegeId !== '' ? (int) $this->importFacultyCollegeId : null;

        $collegeMap = [];
        if ($fixedCollegeId === null) {
            $collegesQ = DB::table('dcs_colleges')->select('id', 'college_name', 'college_code');
            \App\Helpers\SettingsRecycleHelper::applyNotDeleted($collegesQ, 'dcs_colleges');
            foreach ($collegesQ->get() as $college) {
                $collegeMap[mb_strtolower(trim($college->college_name))] = (int) $college->id;
                $code = trim((string) ($college->college_code ?? ''));
                if ($code !== '') {
                    $collegeMap[mb_strtolower($code)] = (int) $college->id;
                }
            }
        }

        $added = 0;
        $skipped = 0;
        foreach ($rows as $cols) {
            $rawName = trim((string) ($cols[0] ?? ''));
            if ($rawName === '' || $this->isCsvHeaderValue($rawName, ['faculty', 'faculty_name', 'name', 'full name', 'fullname'])) {
                continue;
            }

            if ($fixedCollegeId !== null) {
                $collegeId = $fixedCollegeId;
            } else {
                $collegeName = trim((string) ($cols[1] ?? ''));
                if ($collegeName === '' || $this->isCsvHeaderValue($collegeName, ['college', 'college_name'])) {
                    $skipped++;
                    continue;
                }
                $collegeId = $collegeMap[mb_strtolower($collegeName)] ?? null;
                if ($collegeId === null) {
                    $skipped++;
                    continue;
                }
            }

            foreach (\App\Helpers\RegisterPersistHelper::splitPersonNames($rawName) as $name) {
                if (mb_strlen($name) > 255) {
                    $skipped++;
                    continue;
                }

                $existsQ = DB::table('dcs_faculties')
                    ->whereRaw('LOWER(TRIM(faculty_name)) = ?', [mb_strtolower($name)]);
                \App\Helpers\SettingsRecycleHelper::applyNotDeleted($existsQ, 'dcs_faculties');
                $existingId = (int) ($existsQ->value('id') ?: 0);

                try {
                    if ($existingId > 0) {
                        if (\App\Helpers\FacultyCollegeHelper::attach($existingId, (int) $collegeId)) {
                            $added++;
                        } else {
                            $skipped++;
                        }
                        continue;
                    }

                    $facultyId = (int) DB::table('dcs_faculties')->insertGetId([
                        'faculty_name' => $name,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                    \App\Helpers\FacultyCollegeHelper::sync($facultyId, [(int) $collegeId]);
                    $added++;
                } catch (\Throwable) {
                    $skipped++;
                }
            }
        }

        if ($added === 0 && $skipped === 0) {
            $this->fail('No faculty names found in the CSV.');
            return;
        }

        $this->csvFile = null;
        $this->done($this->csvImportSummary('faculty', $added, $skipped));
    }

    /** @return list<list<string>> */
    private function readCsvRows(string $path): array
    {
        $handle = fopen($path, 'r');
        if ($handle === false) {
            return [];
        }

        $rows = [];
        while (($data = fgetcsv($handle)) !== false) {
            if (! is_array($data)) {
                continue;
            }
            $cols = array_map(fn ($v) => trim((string) $v), $data);
            if (count(array_filter($cols, fn ($v) => $v !== '')) === 0) {
                continue;
            }
            $rows[] = $cols;
        }
        fclose($handle);

        return $rows;
    }

    /** @param list<string> $headers */
    private function isCsvHeaderValue(string $value, array $headers): bool
    {
        $normalized = mb_strtolower(str_replace([' ', '-'], '_', $value));

        return in_array($normalized, $headers, true);
    }

    /**
     * Csvs import summary.
     *
     * @param string $singular
     * @param int $added
     * @param int $skipped
     *
     * @return string
     */
    private function csvImportSummary(string $singular, int $added, int $skipped): string
    {
        $plural = $singular === 'faculty' ? 'faculties' : ($singular . 's');
        $msg = $added === 1 ? "1 {$singular} imported." : "{$added} {$plural} imported.";
        if ($skipped > 0) {
            $msg .= " {$skipped} skipped (duplicate, missing/unknown college, or invalid).";
        }

        return $msg;
    }

    /**
     * Persists college changes to the database.
     * @return void
     */
    private function saveCollege(): void
    {
        $officeTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office';

        $this->validate([
            'officeId' => "nullable|integer|exists:{$officeTbl},id",
            'collegeName' => [
                'required', 'string', 'max:255',
                \App\Helpers\SettingsRecycleHelper::uniqueRule('dcs_colleges', 'college_name', $this->editingId),
            ],
        ]);

        $officeId = $this->officeId !== '' ? (int) $this->officeId : null;
        $office = $officeId ? DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('id', $officeId)->first() : null;

        if ($officeId && ! $office) {
            $this->fail('That office no longer exists.');
            return;
        }

        if ($office && ! $this->officeIsActive($office) && (int) ($this->editingId ? DB::table('dcs_colleges')->where('id', $this->editingId)->value('office_id') : 0) !== (int) $office->id) {
            $this->fail('That office is inactive and cannot be used.');
            return;
        }

        if ($officeId) {
            $officeTakenQ = DB::table('dcs_colleges')
                ->where('office_id', $officeId)
                ->when($this->editingId, fn ($q) => $q->where('id', '!=', $this->editingId));
            \App\Helpers\SettingsRecycleHelper::applyNotDeleted($officeTakenQ, 'dcs_colleges');
            if ($officeTakenQ->exists()) {
                $this->fail('That office is already linked to another college.');
                return;
            }
        }

        if ($office) {
            $code = $this->collegeCodeFromOffice($office, $this->collegeName, $this->editingId);
        } elseif ($this->editingId) {
            $code = (string) (DB::table('dcs_colleges')->where('id', $this->editingId)->value('college_code') ?: $this->uniqueCollegeCode($this->collegeName, $this->editingId));
        } else {
            $code = $this->uniqueCollegeCode($this->collegeName, $this->editingId);
        }

        $payload = [
            'office_id' => $officeId,
            'college_code' => $code,
            'college_name' => $this->collegeName,
        ];

        if ($this->editingId) {
            DB::table('dcs_colleges')->where('id', $this->editingId)->update($payload);
            $this->done('College updated.');
            return;
        }

        $programRows = [];
        foreach ($this->collegeProgramRows as $i => $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $code = trim((string) ($row['code'] ?? ''));
            if ($name === '' && $code === '') {
                continue;
            }
            if ($name === '') {
                $this->addError("collegeProgramRows.{$i}.name", 'Program name is required.');
            }
            if ($code === '') {
                $this->addError("collegeProgramRows.{$i}.code", 'Program code is required.');
            }
            if (mb_strlen($name) > 255) {
                $this->addError("collegeProgramRows.{$i}.name", 'Program name may not be greater than 255 characters.');
            }
            if (mb_strlen($code) > 50) {
                $this->addError("collegeProgramRows.{$i}.code", 'Program code may not be greater than 50 characters.');
            }
            $programRows[] = ['index' => $i, 'name' => $name, 'code' => $code];
        }

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $codesSeen = [];
        foreach ($programRows as $entry) {
            $key = mb_strtolower($entry['code']);
            if (isset($codesSeen[$key])) {
                $this->addError("collegeProgramRows.{$entry['index']}.code", 'Duplicate program code in this list.');
                continue;
            }
            $codesSeen[$key] = true;
        }
        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $newId = (int) DB::table('dcs_colleges')->insertGetId($payload);
        $this->collegeDetailId = $newId > 0 ? $newId : null;

        if ($newId > 0 && $programRows !== []) {
            DB::table('dcs_programs')->insert(array_map(
                fn (array $entry) => [
                    'college_id' => $newId,
                    'program_name' => $entry['name'],
                    'program_code' => $entry['code'],
                ],
                $programRows
            ));
            $count = count($programRows);
            $this->done($count === 1
                ? 'College and program added.'
                : "College and {$count} programs added.");
            return;
        }

        $this->done('College added. Click the college name to add programs.');
    }

    /**
     * Persists program changes to the database.
     * @return void
     */
    private function saveProgram(): void
    {
        $this->validate([
            'collegeId' => 'required|integer|exists:dcs_colleges,id',
            'programName' => 'required|string|max:255',
            'programCode' => [
                'required', 'string', 'max:50',
                \App\Helpers\SettingsRecycleHelper::uniqueRule('dcs_programs', 'program_code', $this->editingId)
                    ->where(fn ($q) => $q->where('college_id', (int) $this->collegeId)),
            ],
        ]);

        $payload = [
            'college_id' => (int) $this->collegeId,
            'program_name' => $this->programName,
            'program_code' => $this->programCode,
        ];

        if ($this->editingId) {
            DB::table('dcs_programs')->where('id', $this->editingId)->update($payload);
            $this->done('Program updated.');
            return;
        }

        DB::table('dcs_programs')->insert($payload);
        $this->done('Program added.');
    }

    /**
     * Persists semester changes to the database.
     * @return void
     */
    private function saveSemester(): void
    {
        $this->validate([
            'semesterName' => [
                'required', 'string', 'max:50',
                \App\Helpers\SettingsRecycleHelper::uniqueRule('dcs_semesters', 'semester_name', $this->editingId),
            ],
        ]);

        if ($this->editingId) {
            DB::table('dcs_semesters')->where('id', $this->editingId)->update(['semester_name' => $this->semesterName]);
            $this->done('Semester updated.');
            return;
        }

        DB::table('dcs_semesters')->insert(['semester_name' => $this->semesterName]);
        $this->done('Semester added.');
    }

    /**
     * Persists school year changes to the database.
     * @return void
     */
    private function saveSchoolYear(): void
    {
        $this->validate([
            'schoolYear' => [
                'required', 'string', 'max:50',
                \App\Helpers\SettingsRecycleHelper::uniqueRule('dcs_school_years', 'school_year', $this->editingId),
            ],
        ]);

        $payload = ['school_year' => $this->schoolYear];

        if ($this->editingId) {
            DB::table('dcs_school_years')->where('id', $this->editingId)->update($payload);
        } else {
            DB::table('dcs_school_years')->insert($payload);
        }

        $this->done($this->editingId ? 'School year updated.' : 'School year added.');
    }

    /**
     * Persists program course changes to the database.
     * @return void
     */
    private function saveProgramCourse(): void
    {
        $hasCourseCode = Schema::hasColumn('dcs_program_courses', 'course_code');
        $hasYearLevel = Schema::hasColumn('dcs_program_courses', 'year_level');
        $hasCourseType = Schema::hasColumn('dcs_program_courses', 'course_type');

        if ($this->editingId) {
            $this->saveSingleProgramCourse($hasCourseCode, $hasYearLevel, $hasCourseType);
            return;
        }

        $this->saveBulkProgramCourses($hasCourseCode, $hasYearLevel, $hasCourseType);
    }

    /**
     * Persists single program course changes to the database.
     *
     * @param bool $hasCourseCode
     * @param bool $hasYearLevel
     * @param bool $hasCourseType
     *
     * @return void
     */
    private function saveSingleProgramCourse(bool $hasCourseCode, bool $hasYearLevel, bool $hasCourseType): void
    {
        $courseType = $hasCourseType ? trim($this->courseType) : null;
        $hasSchoolYear = Schema::hasColumn('dcs_program_courses', 'school_year_id');

        $rules = [
            'programId' => 'required|integer|exists:dcs_programs,id',
            'semesterId' => 'required|integer|exists:dcs_semesters,id',
            'courseName' => 'required|string|max:255',
        ];
        if ($hasSchoolYear) {
            $rules['courseSchoolYearId'] = 'required|integer|exists:dcs_school_years,id';
        }
        if ($hasYearLevel) {
            $progIdInt = $this->programId !== '' ? (int) $this->programId : null;
            $allowedYears = implode(',', \App\Helpers\CourseTypeRules::allowedYearLevelsForScope($courseType, null, $progIdInt));
            $rules['courseYearLevel'] = 'required|string|max:50|in:'.$allowedYears;
        }
        if ($hasCourseType) {
            $rules['courseType'] = 'required|string|max:50|in:GE Courses,PE Courses,NSTP,Major';
        }
        if ($hasCourseCode) {
            $rules['courseCode'] = 'required|string|max:50';
        }
        $this->validate($rules);

        if (! $this->assertCourseTypeCaps($courseType, $hasYearLevel ? $this->courseYearLevel : null, (int) $this->semesterId)) {
            return;
        }

        $editingId = (int) $this->editingId;
        if ($editingId < 1) {
            $this->fail('Could not update course. Reload and try again.');
            return;
        }

        $existing = DB::table('dcs_program_courses')->where('id', $editingId);
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($existing, 'dcs_program_courses');
        if (! $existing->exists()) {
            $this->fail('That course is no longer available. It may have been moved to the Admin Console Recycle Bin.');
            $this->bumpCourseList();
            $this->closeModal();

            return;
        }

        $yearLevel = $hasYearLevel ? $this->courseYearLevel : null;
        $programId = (int) $this->programId;
        $semesterId = (int) $this->semesterId;
        $schoolYearId = $hasSchoolYear ? (int) $this->courseSchoolYearId : null;
        $courseName = trim($this->courseName);
        $courseCode = $hasCourseCode ? trim($this->courseCode) : null;

        if ($this->programCourseNameTaken($programId, $semesterId, $courseName, $yearLevel, $hasYearLevel, $courseType, $hasCourseType, $editingId, false, $schoolYearId, $hasSchoolYear)) {
            $this->fail('This course is already listed for the selected program, school year, semester, year level, and course type.');
            return;
        }

        if ($hasCourseCode && $this->programCourseCodeTaken($programId, $semesterId, (string) $courseCode, $yearLevel, $hasYearLevel, $courseType, $hasCourseType, $editingId, false, $schoolYearId, $hasSchoolYear)) {
            $this->fail('This course code is already used for the selected program, school year, semester, year level, and course type.');
            return;
        }

        $payload = [
            'program_id' => $programId,
            'semester_id' => $semesterId,
            'course_name' => $courseName,
            'updated_at' => now(),
        ];
        if ($hasYearLevel) {
            $payload['year_level'] = $yearLevel;
        }
        if ($hasCourseType) {
            $payload['course_type'] = $courseType;
        }
        if ($hasCourseCode) {
            $payload['course_code'] = $courseCode;
        }
        if ($hasSchoolYear) {
            $payload['school_year_id'] = $schoolYearId;
        }

        try {
            DB::table('dcs_program_courses')->where('id', $editingId)->update($payload);
        } catch (\Throwable $e) {
            report($e);
            $this->fail('Could not update course. Check for a duplicate name/code (including items in the Admin Console Recycle Bin).');

            return;
        }

        // Force a clean table remount so year-group morphing does not blank the list.
        $this->bumpCourseList();
        $this->done('Course updated.');
    }

    /**
     * Persists bulk program courses changes to the database.
     *
     * @param bool $hasCourseCode
     * @param bool $hasYearLevel
     * @param bool $hasCourseType
     *
     * @return void
     */
    private function saveBulkProgramCourses(bool $hasCourseCode, bool $hasYearLevel, bool $hasCourseType): void
    {
        $hasSchoolYear = Schema::hasColumn('dcs_program_courses', 'school_year_id');

        $rules = [
            'programId' => 'required|integer|exists:dcs_programs,id',
            'semesterId' => 'required|integer|exists:dcs_semesters,id',
            'courseRows' => 'required|array|min:1',
            'courseRows.*.name' => 'nullable|string|max:255',
            'courseRows.*.code' => 'nullable|string|max:50',
            'courseRows.*.type' => 'nullable|string|max:50',
            'courseRows.*.year_level' => 'nullable|string|max:50',
        ];
        if ($hasSchoolYear) {
            $rules['courseSchoolYearId'] = 'required|integer|exists:dcs_school_years,id';
        }
        $this->validate($rules);

        $programId = (int) $this->programId;
        $semesterId = (int) $this->semesterId;
        $schoolYearId = $hasSchoolYear ? (int) $this->courseSchoolYearId : null;

        $entries = [];
        foreach ($this->courseRows as $i => $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $code = trim((string) ($row['code'] ?? ''));
            $type = trim((string) ($row['type'] ?? ''));
            $year = trim((string) ($row['year_level'] ?? ''));
            if ($name === '' && $code === '' && $type === '' && $year === '') {
                continue;
            }
            if ($hasCourseType && $type === '') {
                $this->addError("courseRows.{$i}.type", 'Course type is required.');
            } elseif ($hasCourseType && ! in_array($type, \App\Helpers\CourseTypeRules::ALL_TYPES, true)) {
                $this->addError("courseRows.{$i}.type", 'Select a valid course type.');
            }
            if ($hasYearLevel && $year === '') {
                $this->addError("courseRows.{$i}.year_level", 'Year level is required.');
            }
            if ($name === '') {
                $this->addError("courseRows.{$i}.name", 'Course name is required.');
            }
            if ($hasCourseCode && $code === '') {
                $this->addError("courseRows.{$i}.code", 'Course code is required.');
            }
            if ($this->getErrorBag()->has("courseRows.{$i}.type")
                || $this->getErrorBag()->has("courseRows.{$i}.year_level")
                || $this->getErrorBag()->has("courseRows.{$i}.name")
                || $this->getErrorBag()->has("courseRows.{$i}.code")) {
                continue;
            }
            if ($hasCourseType && $hasYearLevel && $type !== '' && $year !== '') {
                if (! \App\Helpers\CourseTypeRules::isYearLevelAllowed($type, $year)) {
                    $this->addError("courseRows.{$i}.year_level", 'Year level is not allowed for '.$type.'.');
                    continue;
                }
                $semName = (string) (DB::table('dcs_semesters')->where('id', $semesterId)->value('semester_name') ?? '');
                if ($semName !== '' && ! \App\Helpers\CourseTypeRules::isYearSemesterAllowed($type, $year, $semName)) {
                    $this->addError("courseRows.{$i}.year_level", $type.' cannot use '.$year.' / '.$semName.'.');
                    continue;
                }
            }
            $entries[] = [
                'index' => $i,
                'name' => $name,
                'code' => $code,
                'type' => $hasCourseType ? $type : null,
                'year_level' => $hasYearLevel ? $year : null,
            ];
        }

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        if ($entries === []) {
            $this->addError('courseRows.0.name', 'Add at least one course.');
            return;
        }

        $seenNames = [];
        $seenCodes = [];
        foreach ($entries as $entry) {
            $scope = mb_strtolower(($entry['type'] ?? '').'|'.($entry['year_level'] ?? ''));
            $nameKey = $scope.'|'.mb_strtolower($entry['name']);
            if (isset($seenNames[$nameKey])) {
                $this->addError("courseRows.{$entry['index']}.name", 'Duplicate course name for this type and year level in this list.');
                continue;
            }
            $seenNames[$nameKey] = true;

            if ($hasCourseCode) {
                $codeKey = $scope.'|'.mb_strtolower($entry['code']);
                if (isset($seenCodes[$codeKey])) {
                    $this->addError("courseRows.{$entry['index']}.code", 'Duplicate course code for this type and year level in this list.');
                    continue;
                }
                $seenCodes[$codeKey] = true;
            }
        }

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        foreach ($entries as $entry) {
            $rowType = $entry['type'];
            $rowYear = $entry['year_level'];
            if ($this->programCourseNameTaken($programId, $semesterId, $entry['name'], $rowYear, $hasYearLevel, $rowType, $hasCourseType, null, false, $schoolYearId, $hasSchoolYear)) {
                $this->addError(
                    "courseRows.{$entry['index']}.name",
                    'Already listed for this program, school year, semester, year level, and course type.'
                );
            }
            if ($hasCourseCode && $this->programCourseCodeTaken($programId, $semesterId, $entry['code'], $rowYear, $hasYearLevel, $rowType, $hasCourseType, null, false, $schoolYearId, $hasSchoolYear)) {
                $this->addError(
                    "courseRows.{$entry['index']}.code",
                    'Code already used for this program, school year, semester, year level, and course type.'
                );
            }
        }

        if ($this->getErrorBag()->isNotEmpty()) {
            return;
        }

        $now = now();
        foreach ($entries as $entry) {
            $payload = [
                'program_id' => $programId,
                'semester_id' => $semesterId,
                'course_name' => $entry['name'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if ($hasYearLevel) {
                $payload['year_level'] = $entry['year_level'];
            }
            if ($hasCourseType) {
                $payload['course_type'] = $entry['type'];
            }
            if ($hasCourseCode) {
                $payload['course_code'] = $entry['code'];
            }
            if ($hasSchoolYear) {
                $payload['school_year_id'] = $schoolYearId;
            }
            DB::table('dcs_program_courses')->insert($payload);
        }

        $count = count($entries);
        $this->courseRows = [['type' => '', 'year_level' => '', 'code' => '', 'name' => '']];
        $this->resetValidation();
        \App\Helpers\RegisterPersistHelper::logAdminChange(
            'DCS settings: ' . ($count === 1 ? 'Course added.' : "{$count} courses added.")
        );
        $this->flashToast(
            $count === 1
                ? 'Course added. Keep going or close when finished.'
                : "{$count} courses added. Keep going or close when finished.",
            'success'
        );
        $this->bumpCourseList();
        $this->dispatch('settings-focus-course-row');
    }

    /**
     * Ensures bulk college from program.
     * @return void
     */
    private function ensureBulkCollegeFromProgram(): void
    {
        if ($this->bulkProgramId === '') {
            return;
        }
        $collegeId = DB::table('dcs_programs')->where('id', (int) $this->bulkProgramId)->value('college_id');
        if ($collegeId) {
            $this->bulkCollegeId = (string) $collegeId;
        }
    }

    /**
     * Retrieves and populates bulk program courses data.
     * @return void
     */
    private function loadBulkProgramCourses(): void
    {
        $this->resetValidation();
        $programId = (int) $this->bulkProgramId;
        if ($programId < 1) {
            $this->bulkRows = [];
            return;
        }

        if ($this->bulkCollegeId !== '') {
            $belongs = DB::table('dcs_programs')
                ->where('id', $programId)
                ->where('college_id', (int) $this->bulkCollegeId)
                ->exists();
            if (! $belongs) {
                $this->bulkRows = [];
                return;
            }
        } else {
            $this->ensureBulkCollegeFromProgram();
        }

        $hasCourseCode = Schema::hasColumn('dcs_program_courses', 'course_code');
        $hasYearLevel = Schema::hasColumn('dcs_program_courses', 'year_level');
        $hasCourseType = Schema::hasColumn('dcs_program_courses', 'course_type');
        $hasSchoolYear = Schema::hasColumn('dcs_program_courses', 'school_year_id');
        $cols = ['pc.id', 'pc.semester_id', 'pc.course_name', 's.semester_name'];
        if ($hasYearLevel) {
            $cols[] = 'pc.year_level';
        }
        if ($hasCourseType) {
            $cols[] = 'pc.course_type';
        }
        if ($hasCourseCode) {
            $cols[] = 'pc.course_code';
        }
        if ($hasSchoolYear) {
            $cols[] = 'pc.school_year_id';
        }

        $query = DB::table('dcs_program_courses as pc')
            ->leftJoin('dcs_semesters as s', 's.id', '=', 'pc.semester_id')
            ->where('pc.program_id', $programId)
            ->orderBy('pc.semester_id');
        if ($hasYearLevel) {
            $query->orderByRaw("CASE pc.year_level
                WHEN '1st Year' THEN 1
                WHEN '2nd Year' THEN 2
                WHEN '3rd Year' THEN 3
                WHEN '4th Year' THEN 4
                WHEN '5th Year' THEN 5
                ELSE 99 END");
        }
        if ($hasCourseCode) {
            $query->orderByRaw("CASE WHEN pc.course_code IS NULL OR pc.course_code = '' THEN 1 ELSE 0 END")
                ->orderBy('pc.course_code');
        }
        $query->orderBy('pc.course_name');
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($query, 'dcs_program_courses', 'pc');

        $this->bulkRows = $query->get($cols)->map(function ($row) use ($hasSchoolYear) {
            $mapped = [
                'id' => (int) $row->id,
                'semester_id' => (string) $row->semester_id,
                'semester_name' => (string) ($row->semester_name ?? '—'),
                'year_level' => (string) ($row->year_level ?? ''),
                'course_type' => (string) ($row->course_type ?? ''),
                'code' => (string) ($row->course_code ?? ''),
                'name' => (string) ($row->course_name ?? ''),
            ];
            if ($hasSchoolYear) {
                $mapped['school_year_id'] = $row->school_year_id !== null ? (string) $row->school_year_id : '';
            }

            return $mapped;
        })->values()->all();
    }

    /**
     * Persists program courses bulk changes to the database.
     * @return void
     */
    private function saveProgramCoursesBulk(): void
    {
        $hasCourseCode = Schema::hasColumn('dcs_program_courses', 'course_code');
        $hasYearLevel = Schema::hasColumn('dcs_program_courses', 'year_level');
        $hasCourseType = Schema::hasColumn('dcs_program_courses', 'course_type');
        $hasSchoolYear = Schema::hasColumn('dcs_program_courses', 'school_year_id');
        $years = \App\Helpers\CourseTypeRules::allYearLevels();
        $types = \App\Helpers\SyllabiMonitoringHelper::COURSE_TYPES;

        // Keep a dense 0..n index list so Livewire nested models stay stable.
        $this->bulkRows = collect($this->bulkRows)
            ->filter(fn ($row) => is_array($row) && (int) ($row['id'] ?? 0) > 0)
            ->values()
            ->map(function (array $row) use ($hasSchoolYear) {
                $row['id'] = (int) ($row['id'] ?? 0);
                $row['semester_id'] = (string) ($row['semester_id'] ?? '');
                $row['year_level'] = trim((string) ($row['year_level'] ?? ''));
                $row['course_type'] = trim((string) ($row['course_type'] ?? ''));
                $row['code'] = trim((string) ($row['code'] ?? ''));
                $row['name'] = trim((string) ($row['name'] ?? ''));
                if ($hasSchoolYear) {
                    $row['school_year_id'] = (string) ($row['school_year_id'] ?? '');
                }

                return $row;
            })
            ->all();

        if ($this->bulkRows === []) {
            $this->fail('No courses loaded for this program. Pick the program again and retry.');

            return;
        }

        $rules = [
            'bulkCollegeId' => 'required|integer|exists:dcs_colleges,id',
            'bulkProgramId' => 'required|integer|exists:dcs_programs,id',
            'bulkRows' => 'required|array|min:1',
            'bulkRows.*.id' => 'required|integer',
            'bulkRows.*.semester_id' => 'required|integer|exists:dcs_semesters,id',
            'bulkRows.*.name' => 'required|string|max:255',
            'bulkRows.*.code' => $hasCourseCode ? 'required|string|max:50' : 'nullable|string|max:50',
            'bulkRows.*.year_level' => $hasYearLevel ? 'required|string|in:' . implode(',', $years) : 'nullable|string',
            'bulkRows.*.course_type' => $hasCourseType ? 'required|string|in:' . implode(',', $types) : 'nullable|string',
        ];
        if ($hasSchoolYear) {
            $rules['bulkRows.*.school_year_id'] = 'required|integer|exists:dcs_school_years,id';
        }

        try {
            $this->validate($rules);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->fail('Could not save — fill School Year, Year Level, Course Type, Code, and Name on every row.');
            throw $e;
        }

        $programId = (int) $this->bulkProgramId;
        $belongs = DB::table('dcs_programs')
            ->where('id', $programId)
            ->where('college_id', (int) $this->bulkCollegeId)
            ->exists();
        if (! $belongs) {
            $this->fail('That program does not belong to the selected college.');
            return;
        }

        $ids = collect($this->bulkRows)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $ownedQuery = DB::table('dcs_program_courses')->whereIn('id', $ids);
        if (! $this->bulkSelectionMode) {
            $ownedQuery->where('program_id', $programId);
        }
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($ownedQuery, 'dcs_program_courses');
        $owned = $ownedQuery
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();
        if (count($owned) !== count(array_unique($ids))) {
            $this->fail('One or more courses are no longer available. Reload and try again.');
            if (! $this->bulkSelectionMode) {
                $this->loadBulkProgramCourses();
            }

            return;
        }

        $seenNames = [];
        $seenCodes = [];
        foreach ($this->bulkRows as $i => $row) {
            $nameKey = mb_strtolower(trim((string) ($row['name'] ?? '')))
                . '|' . (string) ($row['semester_id'] ?? '')
                . '|' . (string) ($row['year_level'] ?? '')
                . '|' . (string) ($row['course_type'] ?? '')
                . '|' . (string) ($row['school_year_id'] ?? '');
            if (isset($seenNames[$nameKey])) {
                $this->addError("bulkRows.{$i}.name", 'Duplicate course name for this school year, semester, year, and type.');
            }
            $seenNames[$nameKey] = true;

            if ($hasCourseCode) {
                $codeKey = mb_strtolower(trim((string) ($row['code'] ?? '')))
                    . '|' . (string) ($row['semester_id'] ?? '')
                    . '|' . (string) ($row['year_level'] ?? '')
                    . '|' . (string) ($row['course_type'] ?? '')
                    . '|' . (string) ($row['school_year_id'] ?? '');
                if (isset($seenCodes[$codeKey])) {
                    $this->addError("bulkRows.{$i}.code", 'Duplicate course code for this school year, semester, year, and type.');
                }
                $seenCodes[$codeKey] = true;
            }

            $rowType = $hasCourseType ? trim((string) ($row['course_type'] ?? '')) : null;
            $rowSchoolYearId = $hasSchoolYear ? (int) ($row['school_year_id'] ?? 0) : null;
            if ($this->programCourseNameTaken(
                $programId,
                (int) $row['semester_id'],
                trim((string) $row['name']),
                $hasYearLevel ? ($row['year_level'] ?: null) : null,
                $hasYearLevel,
                $rowType,
                $hasCourseType,
                (int) $row['id'],
                false,
                $rowSchoolYearId,
                $hasSchoolYear
            )) {
                $this->addError("bulkRows.{$i}.name", 'Already used by another course in this program for the same school year, semester, year level, and type.');
            }
            if ($hasCourseCode && $this->programCourseCodeTaken(
                $programId,
                (int) $row['semester_id'],
                trim((string) $row['code']),
                $hasYearLevel ? ($row['year_level'] ?: null) : null,
                $hasYearLevel,
                $rowType,
                $hasCourseType,
                (int) $row['id'],
                false,
                $rowSchoolYearId,
                $hasSchoolYear
            )) {
                $this->addError("bulkRows.{$i}.code", 'Already used by another course in this program for the same school year, semester, year level, and type.');
            }
        }

        if ($this->getErrorBag()->isNotEmpty()) {
            $this->fail('Could not save — fix the highlighted duplicate or missing fields.');

            return;
        }

        $now = now();
        DB::transaction(function () use ($programId, $hasCourseCode, $hasYearLevel, $hasCourseType, $hasSchoolYear, $now) {
            foreach ($this->bulkRows as $row) {
                $payload = [
                    'program_id' => $programId,
                    'semester_id' => (int) $row['semester_id'],
                    'course_name' => trim((string) $row['name']),
                    'updated_at' => $now,
                ];
                if ($hasYearLevel) {
                    $payload['year_level'] = $row['year_level'];
                }
                if ($hasCourseType) {
                    $payload['course_type'] = $row['course_type'];
                }
                if ($hasCourseCode) {
                    $payload['course_code'] = trim((string) $row['code']);
                }
                if ($hasSchoolYear) {
                    $payload['school_year_id'] = (int) $row['school_year_id'];
                }
                DB::table('dcs_program_courses')->where('id', (int) $row['id'])->update($payload);
            }
        });

        $count = count($this->bulkRows);
        if ($this->bulkSelectionMode) {
            $this->clearCourseSelection();
        }
        $this->bulkSelectionMode = false;
        $this->bumpCourseList();
        $this->done($count === 1 ? 'Course updated.' : "{$count} courses updated.");
    }

    /**
     * Programs course name taken.
     *
     * @param int $programId
     * @param int $semesterId
     * @param string $courseName
     * @param ?string $yearLevel
     * @param bool $hasYearLevel
     * @param ?string $courseType
     * @param bool $hasCourseType
     * @param ?int $exceptId
     *
     * @return bool
     */
    private function assertCourseTypeCaps(?string $courseType, ?string $yearLevel, int $semesterId): bool
    {
        if ($courseType === null || $courseType === '') {
            return true;
        }
        if ($yearLevel !== null && $yearLevel !== '' && ! \App\Helpers\CourseTypeRules::isYearLevelAllowed($courseType, $yearLevel)) {
            $this->fail('Year level is not allowed for '.$courseType.'.');

            return false;
        }
        if ($semesterId > 0 && $yearLevel !== null && $yearLevel !== '') {
            $semName = (string) (DB::table('dcs_semesters')->where('id', $semesterId)->value('semester_name') ?? '');
            if ($semName !== '' && ! \App\Helpers\CourseTypeRules::isYearSemesterAllowed($courseType, $yearLevel, $semName)) {
                $this->fail($courseType.' cannot use '.$yearLevel.' / '.$semName.'.');

                return false;
            }
        }

        return true;
    }

    private function programCourseNameTaken(
        ?int $programId,
        int $semesterId,
        string $courseName,
        ?string $yearLevel,
        bool $hasYearLevel,
        ?string $courseType = null,
        bool $hasCourseType = false,
        ?int $exceptId = null,
        bool $sharedCatalog = false,
        ?int $schoolYearId = null,
        bool $hasSchoolYear = false
    ): bool {
        $q = DB::table('dcs_program_courses')
            ->where('semester_id', $semesterId)
            ->where('course_name', $courseName)
            ->when($hasYearLevel, function ($query) use ($yearLevel) {
                return $yearLevel === null || $yearLevel === ''
                    ? $query->where(fn ($inner) => $inner->whereNull('year_level')->orWhere('year_level', ''))
                    : $query->where('year_level', $yearLevel);
            })
            ->when($hasCourseType, function ($query) use ($courseType) {
                return $courseType === null || $courseType === ''
                    ? $query->where(fn ($inner) => $inner->whereNull('course_type')->orWhere('course_type', ''))
                    : $query->where('course_type', $courseType);
            })
            ->when($hasSchoolYear, function ($query) use ($schoolYearId) {
                return $schoolYearId === null || $schoolYearId < 1
                    ? $query->whereNull('school_year_id')
                    : $query->where('school_year_id', $schoolYearId);
            })
            ->when($exceptId, fn ($query) => $query->where('id', '!=', $exceptId));
        // sharedCatalog path retained for compatibility; callers pass false.
        if (! $sharedCatalog) {
            $q->when(
                $programId === null || $programId < 1,
                fn ($query) => $query->whereNull('program_id'),
                fn ($query) => $query->where('program_id', $programId)
            );
        }
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($q, 'dcs_program_courses');

        return $q->exists();
    }

    /**
     * Programs course code taken.
     *
     * @param int $programId
     * @param int $semesterId
     * @param string $courseCode
     * @param ?string $yearLevel
     * @param bool $hasYearLevel
     * @param ?string $courseType
     * @param bool $hasCourseType
     * @param ?int $exceptId
     *
     * @return bool
     */
    private function programCourseCodeTaken(
        ?int $programId,
        int $semesterId,
        string $courseCode,
        ?string $yearLevel,
        bool $hasYearLevel,
        ?string $courseType = null,
        bool $hasCourseType = false,
        ?int $exceptId = null,
        bool $sharedCatalog = false,
        ?int $schoolYearId = null,
        bool $hasSchoolYear = false
    ): bool {
        $q = DB::table('dcs_program_courses')
            ->where('semester_id', $semesterId)
            ->where('course_code', $courseCode)
            ->when($hasYearLevel, function ($query) use ($yearLevel) {
                return $yearLevel === null || $yearLevel === ''
                    ? $query->where(fn ($inner) => $inner->whereNull('year_level')->orWhere('year_level', ''))
                    : $query->where('year_level', $yearLevel);
            })
            ->when($hasCourseType, function ($query) use ($courseType) {
                return $courseType === null || $courseType === ''
                    ? $query->where(fn ($inner) => $inner->whereNull('course_type')->orWhere('course_type', ''))
                    : $query->where('course_type', $courseType);
            })
            ->when($hasSchoolYear, function ($query) use ($schoolYearId) {
                return $schoolYearId === null || $schoolYearId < 1
                    ? $query->whereNull('school_year_id')
                    : $query->where('school_year_id', $schoolYearId);
            })
            ->when($exceptId, fn ($query) => $query->where('id', '!=', $exceptId));
        // sharedCatalog path retained for compatibility; callers pass false.
        if (! $sharedCatalog) {
            $q->when(
                $programId === null || $programId < 1,
                fn ($query) => $query->whereNull('program_id'),
                fn ($query) => $query->where('program_id', $programId)
            );
        }
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($q, 'dcs_program_courses');

        return $q->exists();
    }

    /**
     * Fold legacy / program-scoped / recycle-bin GE/PE/NSTP copies into the row being edited.
     * Soft-deleted rows are included and hard-removed — they still occupy unique indexes.
     */
    private function absorbSharedCourseDuplicates(
        int $keeperId,
        string $courseType,
        int $semesterId,
        ?string $yearLevel,
        bool $hasYearLevel,
        ?string $courseCode,
        string $courseName
    ): void {
        if ($keeperId < 1 || $courseType === '') {
            return;
        }

        // Include soft-deleted rows: deleted_at does not free PostgreSQL unique indexes.
        $q = DB::table('dcs_program_courses')
            ->where('course_type', $courseType)
            ->where('semester_id', $semesterId)
            ->where('id', '!=', $keeperId);

        if ($hasYearLevel) {
            if ($yearLevel === null || $yearLevel === '') {
                $q->where(fn ($inner) => $inner->whereNull('year_level')->orWhere('year_level', ''));
            } else {
                $q->where('year_level', $yearLevel);
            }
        }

        $code = trim((string) $courseCode);
        $name = trim($courseName);
        if ($code === '' && $name === '') {
            return;
        }
        $q->where(function ($inner) use ($code, $name) {
            if ($code !== '') {
                $inner->where('course_code', $code);
            }
            if ($name !== '') {
                if ($code !== '') {
                    $inner->orWhere('course_name', $name);
                } else {
                    $inner->where('course_name', $name);
                }
            }
        });

        $dupIds = $q->pluck('id')->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->values()->all();
        if ($dupIds === []) {
            return;
        }

        if (Schema::hasTable('dcs_syllabi')) {
            DB::table('dcs_syllabi')->whereIn('course_id', $dupIds)->update(['course_id' => $keeperId]);
        }
        if (Schema::hasTable('dcs_office_intake_drf') && Schema::hasColumn('dcs_office_intake_drf', 'course_id')) {
            DB::table('dcs_office_intake_drf')->whereIn('course_id', $dupIds)->update(['course_id' => $keeperId]);
        }
        if (Schema::hasTable('dcs_program_course_faculties')) {
            DB::table('dcs_program_course_faculties')->whereIn('program_course_id', $dupIds)->delete();
        }

        // Hard delete so unique (type+sem+year+code/name) is freed for the keeper update.
        DB::table('dcs_program_courses')->whereIn('id', $dupIds)->delete();
    }

    /**
     * Deletes or deactivates the specified doc type.
     *
     * @param int $id
     *
     * @return void
     */
    private function destroyDocType(int $id): void
    {
        $activeChildren = DB::table('dcs_doc_types')->where('parent_id', $id);
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($activeChildren, 'dcs_doc_types');
        if ($activeChildren->exists()) {
            $this->fail('This document type still has sub-types under it. Remove or reassign those first.');
            return;
        }
        if ($this->docTypeIsInUse($id)) {
            $this->fail('This type is already used by one or more registered documents and cannot be deleted.');
            return;
        }
        if (\App\Helpers\SettingsRecycleHelper::supports('dcs_doc_types')) {
            \App\Helpers\SettingsRecycleHelper::softDelete('docType', $id);
            $this->done('Document type moved to the Admin Console Recycle Bin.');
            return;
        }
        DB::table('dcs_doc_types')->where('id', $id)->delete();
        $this->done('Deleted successfully.');
    }

    /**
     * Deletes or deactivates the specified originator.
     *
     * @param int $id
     *
     * @return void
     */
    private function destroyOriginator(int $id): void
    {
        if (! Schema::hasTable('dcs_originators')) {
            $this->fail('Originators table is not available. Run pending migrations.');
            return;
        }
        if (\App\Helpers\SettingsRecycleHelper::supports('dcs_originators')) {
            \App\Helpers\SettingsRecycleHelper::softDelete('originator', $id);
            $this->done('Originator moved to the Admin Console Recycle Bin.');
            return;
        }
        DB::table('dcs_originators')->where('id', $id)->delete();
        $this->done('Originator deleted.');
    }

    /**
     * Deletes or deactivates the specified faculty.
     *
     * @param int $id
     *
     * @return void
     */
    private function destroyFaculty(int $id): void
    {
        if (DB::table('dcs_syllabi_drf')->where('faculty_id', $id)->exists()) {
            $this->fail('This faculty is referenced by syllabi DRF records and cannot be deleted.');
            return;
        }
        if (\App\Helpers\SettingsRecycleHelper::supports('dcs_faculties')) {
            \App\Helpers\SettingsRecycleHelper::softDelete('faculty', $id);
            $this->done('Faculty moved to the Admin Console Recycle Bin.');
            return;
        }
        DB::table('dcs_faculties')->where('id', $id)->delete();
        $this->done('Faculty deleted.');
    }

    /**
     * Deletes or deactivates the specified college.
     *
     * @param int $id
     *
     * @return void
     */
    private function destroyCollege(int $id): void
    {
        $programs = DB::table('dcs_programs')->where('college_id', $id);
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($programs, 'dcs_programs');
        if ($programs->exists()) {
            $this->fail('This college has programs. Remove or reassign them first.');
            return;
        }
        if (\App\Helpers\SettingsRecycleHelper::supports('dcs_colleges')) {
            \App\Helpers\SettingsRecycleHelper::softDelete('college', $id);
            if ($this->collegeDetailId === $id) {
                $this->collegeDetailId = null;
            }
            $this->done('College moved to the Admin Console Recycle Bin.');
            return;
        }
        DB::table('dcs_colleges')->where('id', $id)->delete();
        if ($this->collegeDetailId === $id) {
            $this->collegeDetailId = null;
        }
        $this->done('College deleted.');
    }

    /**
     * Deletes or deactivates the specified program.
     *
     * @param int $id
     *
     * @return void
     */
    private function destroyProgram(int $id): void
    {
        $courses = DB::table('dcs_program_courses')->where('program_id', $id);
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($courses, 'dcs_program_courses');
        $inUse = $courses->exists()
            || DB::table('dcs_syllabi')->where('program_id', $id)->exists();
        if ($inUse) {
            $this->fail('This program is referenced by courses or syllabi and cannot be deleted.');
            return;
        }
        if (\App\Helpers\SettingsRecycleHelper::supports('dcs_programs')) {
            \App\Helpers\SettingsRecycleHelper::softDelete('program', $id);
            $this->done('Program moved to the Admin Console Recycle Bin.');
            return;
        }
        DB::table('dcs_programs')->where('id', $id)->delete();
        $this->done('Program deleted.');
    }

    /**
     * Deletes or deactivates the specified semester.
     *
     * @param int $id
     *
     * @return void
     */
    private function destroySemester(int $id): void
    {
        $courses = DB::table('dcs_program_courses')->where('semester_id', $id);
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($courses, 'dcs_program_courses');
        $inUse = $courses->exists()
            || DB::table('dcs_syllabi')->where('semester_id', $id)->exists();
        if ($inUse) {
            $this->fail('This semester is referenced by courses or syllabi and cannot be deleted.');
            return;
        }
        if (\App\Helpers\SettingsRecycleHelper::supports('dcs_semesters')) {
            \App\Helpers\SettingsRecycleHelper::softDelete('semester', $id);
            $this->done('Semester moved to the Admin Console Recycle Bin.');
            return;
        }
        DB::table('dcs_semesters')->where('id', $id)->delete();
        $this->done('Semester deleted.');
    }

    /**
     * Deletes or deactivates the specified school year.
     *
     * @param int $id
     *
     * @return void
     */
    private function destroySchoolYear(int $id): void
    {
        if (DB::table('dcs_syllabi')->where('school_year_id', $id)->exists()) {
            $this->fail('This school year is referenced by syllabi and cannot be deleted.');
            return;
        }
        if (Schema::hasColumn('dcs_school_years', 'is_active')) {
            DB::table('dcs_school_years')->where('id', $id)->update(['is_active' => false]);
        }
        if (\App\Helpers\SettingsRecycleHelper::supports('dcs_school_years')) {
            \App\Helpers\SettingsRecycleHelper::softDelete('schoolYear', $id);
            $this->done('School year moved to the Admin Console Recycle Bin.');
            return;
        }
        DB::table('dcs_school_years')->where('id', $id)->delete();
        $this->done('School year deleted.');
    }

    /**
     * Deletes or deactivates the specified program course.
     *
     * @param int $id
     *
     * @return void
     */
    private function destroyProgramCourse(int $id): void
    {
        if (DB::table('dcs_syllabi')->where('course_id', $id)->exists()) {
            $this->fail('This course is referenced by syllabi and cannot be deleted.');
            return;
        }
        if (\App\Helpers\SettingsRecycleHelper::supports('dcs_program_courses')) {
            \App\Helpers\SettingsRecycleHelper::softDelete('programCourse', $id);
            $this->bumpCourseList();
            $this->done('Course moved to the Admin Console Recycle Bin.');
            return;
        }
        DB::table('dcs_program_courses')->where('id', $id)->delete();
        $this->bumpCourseList();
        $this->done('Course deleted.');
    }

    public function clearCourseSelection(): void
    {
        $this->selectedCourseIds = [];
    }

    public function toggleSelectAllCourses(): void
    {
        $ids = $this->filteredProgramCourseIds();
        if ($ids === []) {
            $this->selectedCourseIds = [];

            return;
        }
        $selected = array_values(array_unique(array_map('intval', $this->selectedCourseIds)));
        $missing = array_diff($ids, $selected);
        $this->selectedCourseIds = $missing === []
            ? []
            : array_values(array_unique(array_merge($selected, $ids)));
    }

    public function openSelectedCoursesBulk(): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $this->selectedCourseIds),
            fn ($id) => $id > 0
        )));
        if ($ids === []) {
            $this->fail('Select at least one course to edit.');

            return;
        }

        $rowsQ = DB::table('dcs_program_courses')->whereIn('id', $ids);
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($rowsQ, 'dcs_program_courses');
        $rows = $rowsQ->get(['id', 'program_id']);
        if ($rows->count() !== count($ids)) {
            $this->fail('One or more selected courses are no longer available. Refresh and try again.');
            $this->clearCourseSelection();

            return;
        }

        $programIds = $rows->pluck('program_id')->map(fn ($id) => $id !== null ? (int) $id : null)->unique()->values();
        $nonNullProgramIds = $programIds->filter(fn ($id) => $id !== null && $id > 0)->values();
        if ($nonNullProgramIds->count() > 1) {
            $this->fail('Select courses from one program only (or unassigned courses).');

            return;
        }

        $programId = $nonNullProgramIds->count() === 1 ? (int) $nonNullProgramIds->first() : null;
        $this->resetFormFor('programCoursesBulk', null);
        $this->bulkSelectionMode = true;
        $this->bulkCollegeId = '';
        $this->bulkProgramId = $programId ? (string) $programId : '';
        $this->bulkFillSchoolYear = '';
        $this->bulkFillSemester = '';
        $this->bulkFillYear = '';
        $this->bulkFillType = '';
        if ($programId) {
            $this->ensureBulkCollegeFromProgram();
        }
        $this->loadBulkProgramCoursesByIds($ids);
    }

    /**
     * Count of non-deleted program courses per school_year_id.
     *
     * @return array<int, int>
     */
    private function courseCountsBySchoolYear(): array
    {
        if (! Schema::hasTable('dcs_program_courses') || ! Schema::hasColumn('dcs_program_courses', 'school_year_id')) {
            return [];
        }
        $q = DB::table('dcs_program_courses')
            ->whereNotNull('school_year_id')
            ->selectRaw('school_year_id, COUNT(*) as cnt')
            ->groupBy('school_year_id');
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($q, 'dcs_program_courses');
        $out = [];
        foreach ($q->get() as $row) {
            $syId = (int) ($row->school_year_id ?? 0);
            if ($syId > 0) {
                $out[$syId] = (int) ($row->cnt ?? 0);
            }
        }

        return $out;
    }

    /**
     * Opens the Copy Courses to School Year modal (either all/filtered courses or checked selection).
     */
    public function openCopyCoursesSchoolYear(bool $selectedOnly = false): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        \App\Helpers\RegisterQueryHelper::assertFullDcsUser('settings');

        if (! Schema::hasTable('dcs_program_courses') || ! Schema::hasColumn('dcs_program_courses', 'school_year_id')) {
            $this->fail('Course school year support is not available in the database yet.');

            return;
        }

        if ($selectedOnly) {
            $ids = array_values(array_unique(array_filter(
                array_map('intval', $this->selectedCourseIds),
                fn ($id) => $id > 0
            )));
            if ($ids === []) {
                $this->fail('Select at least one course to copy.');

                return;
            }
        }

        $this->resetFormFor('programCoursesCopySy', null);
        $this->copySelectedOnly = $selectedOnly;
        $this->copyErrorMessage = '';
        $this->copyExcludedCourseIds = [];
        $this->copyCollegeId = $selectedOnly ? '' : $this->courseListCollegeId;
        $this->copyProgramId = $selectedOnly ? '' : $this->courseListProgramId;
        $this->copySemesterId = '';
        $this->copySourceSchoolYearId = '';
        $this->copyTargetSchoolYearId = '';

        if (! $selectedOnly && $this->courseListSchoolYearId !== '') {
            $counts = $this->courseCountsBySchoolYear();
            $activeSyId = (int) $this->courseListSchoolYearId;
            if (($counts[$activeSyId] ?? 0) > 0) {
                // Current filter S/Y has courses → use as Source and auto-pick Next S/Y as Target.
                $this->copySourceSchoolYearId = (string) $activeSyId;
                $next = \App\Helpers\RegisterQueryHelper::nextSchoolYearFor($activeSyId);
                if (! empty($next['next_school_year_id'])) {
                    $this->copyTargetSchoolYearId = (string) $next['next_school_year_id'];
                }
            } else {
                // Current filter S/Y has NO courses (e.g. a future year like 2027-2028) →
                // treat it as Target and pre-select the latest earlier S/Y that has courses as Source.
                $this->copyTargetSchoolYearId = (string) $activeSyId;
                $targetLabel = (string) (DB::table('dcs_school_years')->where('id', $activeSyId)->value('school_year') ?? '');
                $targetRange = \App\Helpers\RegisterQueryHelper::parseSchoolYearRange($targetLabel);
                if ($targetRange !== null) {
                    $syQ = DB::table('dcs_school_years')->orderBy('school_year');
                    \App\Helpers\SettingsRecycleHelper::applyNotDeleted($syQ, 'dcs_school_years');
                    $bestId = 0;
                    $bestStart = -1;
                    foreach ($syQ->get(['id', 'school_year']) as $syRow) {
                        $sid = (int) $syRow->id;
                        if (($counts[$sid] ?? 0) < 1) {
                            continue;
                        }
                        $r = \App\Helpers\RegisterQueryHelper::parseSchoolYearRange((string) ($syRow->school_year ?? ''));
                        if ($r !== null && $r[0] < $targetRange[0] && $r[0] > $bestStart) {
                            $bestStart = $r[0];
                            $bestId = $sid;
                        }
                    }
                    if ($bestId > 0) {
                        $this->copySourceSchoolYearId = (string) $bestId;
                    }
                }
            }
        }
    }

    public function updatedCopyCollegeId(): void
    {
        $this->copyProgramId = '';
        $this->copyExcludedCourseIds = [];
        $this->copyErrorMessage = '';
        $this->resetValidation();
    }

    public function updatedCopySourceSchoolYearId(): void
    {
        $this->copyExcludedCourseIds = [];
        $this->copyErrorMessage = '';
        $this->resetValidation();
        if ($this->copySourceSchoolYearId !== '') {
            $next = \App\Helpers\RegisterQueryHelper::nextSchoolYearFor((int) $this->copySourceSchoolYearId);
            if (! empty($next['next_school_year_id'])) {
                $this->copyTargetSchoolYearId = (string) $next['next_school_year_id'];
            } elseif ($this->copyTargetSchoolYearId === $this->copySourceSchoolYearId) {
                $this->copyTargetSchoolYearId = '';
            }
        }
    }

    public function updatedCopyTargetSchoolYearId(): void
    {
        $this->copyExcludedCourseIds = [];
        $this->copyErrorMessage = '';
        $this->resetValidation();
    }

    public function updatedCopyProgramId(): void
    {
        $this->copyExcludedCourseIds = [];
        $this->copyErrorMessage = '';
        $this->resetValidation();
    }

    public function updatedCopySemesterId(): void
    {
        $this->copyExcludedCourseIds = [];
        $this->copyErrorMessage = '';
        $this->resetValidation();
    }

    /**
     * Toggles a single course chip between selected (will copy) and unselected (excluded).
     */
    public function toggleCopyCourse(int $courseId): void
    {
        if ($courseId < 1) {
            return;
        }
        $this->copyErrorMessage = '';
        $excluded = array_values(array_unique(array_map('intval', $this->copyExcludedCourseIds)));
        if (in_array($courseId, $excluded, true)) {
            $excluded = array_values(array_filter($excluded, fn (int $id) => $id !== $courseId));
        } else {
            $excluded[] = $courseId;
        }
        $this->copyExcludedCourseIds = $excluded;
    }

    /**
     * Selects ($include = true) or unselects ($include = false) a group of course IDs at once.
     *
     * @param  list<int|string>  $courseIds
     */
    public function toggleCopyCourseGroup(array $courseIds, bool $include): void
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $courseIds), fn (int $id) => $id > 0)));
        if ($ids === []) {
            return;
        }
        $this->copyErrorMessage = '';
        $excluded = array_values(array_unique(array_map('intval', $this->copyExcludedCourseIds)));
        if ($include) {
            $excluded = array_values(array_filter($excluded, fn (int $id) => ! in_array($id, $ids, true)));
        } else {
            $excluded = array_values(array_unique(array_merge($excluded, $ids)));
        }
        $this->copyExcludedCourseIds = $excluded;
    }

    /**
     * Queries source courses and splits them into new-to-insert vs duplicate-skipped for the target school year.
     *
     * @return array{
     *   total: int,
     *   to_copy: int,
     *   skipped: int,
     *   rows: \Illuminate\Support\Collection,
     *   error: ?string
     * }
     */
    private function computeCopyCoursesPlan(): array
    {
        $empty = [
            'total' => 0,
            'to_copy' => 0,
            'selectable_total' => 0,
            'excluded_count' => 0,
            'skipped' => 0,
            'college_count' => 0,
            'program_count' => 0,
            'all_selectable_ids' => [],
            'preview_tree' => [],
            'rows' => collect(),
            'error' => null,
        ];
        if (! Schema::hasTable('dcs_program_courses') || ! Schema::hasColumn('dcs_program_courses', 'school_year_id')) {
            return array_merge($empty, ['error' => 'Course school year column is missing.']);
        }

        $targetSyId = (int) $this->copyTargetSchoolYearId;
        $sourceSyId = (int) $this->copySourceSchoolYearId;

        if ($targetSyId < 1) {
            return $empty;
        }
        if (! $this->copySelectedOnly && $sourceSyId < 1) {
            return $empty;
        }
        if (! $this->copySelectedOnly && $sourceSyId === $targetSyId) {
            return array_merge($empty, ['error' => 'Target school year must be different from the source school year.']);
        }

        $syLabels = DB::table('dcs_school_years')->pluck('school_year', 'id')->all();
        $targetLabel = trim((string) ($syLabels[$targetSyId] ?? ''));
        $targetRange = \App\Helpers\RegisterQueryHelper::parseSchoolYearRange($targetLabel);

        if (! $this->copySelectedOnly) {
            $sourceLabel = trim((string) ($syLabels[$sourceSyId] ?? ''));
            $sourceRange = \App\Helpers\RegisterQueryHelper::parseSchoolYearRange($sourceLabel);
            if ($sourceRange !== null && $targetRange !== null && $sourceRange[0] >= $targetRange[0]) {
                return array_merge($empty, [
                    'error' => "Courses can only be copied forward from a previous school year into a later school year (cannot copy from S/Y {$sourceLabel} into S/Y {$targetLabel}).",
                ]);
            }
        }

        $hasCourseCode = Schema::hasColumn('dcs_program_courses', 'course_code');
        $hasYearLevel = Schema::hasColumn('dcs_program_courses', 'year_level');
        $hasCourseType = Schema::hasColumn('dcs_program_courses', 'course_type');
        $cols = [
            'pc.id',
            'pc.program_id',
            'pc.semester_id',
            'pc.course_name',
            'pc.school_year_id',
            'p.program_name',
            'p.program_code',
            'p.college_id',
            'c.college_name',
            'c.college_code',
            'sem.semester_name',
        ];
        if ($hasCourseCode) {
            $cols[] = 'pc.course_code';
        }
        if ($hasYearLevel) {
            $cols[] = 'pc.year_level';
        }
        if ($hasCourseType) {
            $cols[] = 'pc.course_type';
        }

        $q = DB::table('dcs_program_courses as pc')
            ->leftJoin('dcs_programs as p', 'p.id', '=', 'pc.program_id')
            ->leftJoin('dcs_colleges as c', 'c.id', '=', 'p.college_id')
            ->leftJoin('dcs_semesters as sem', 'sem.id', '=', 'pc.semester_id');
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($q, 'dcs_program_courses', 'pc');

        if ($this->copySelectedOnly) {
            $ids = array_values(array_unique(array_filter(
                array_map('intval', $this->selectedCourseIds),
                fn ($id) => $id > 0
            )));
            if ($ids === []) {
                return array_merge($empty, ['error' => 'No courses are selected.']);
            }
            $q->whereIn('pc.id', $ids);
        } else {
            $q->where('pc.school_year_id', $sourceSyId);
            if ($this->copyCollegeId !== '') {
                $q->where('p.college_id', (int) $this->copyCollegeId);
            }
            if ($this->copyProgramId !== '') {
                $q->where('pc.program_id', (int) $this->copyProgramId);
            }
            if ($this->copySemesterId !== '') {
                $q->where('pc.semester_id', (int) $this->copySemesterId);
            }
        }

        $sourceRows = $q->orderBy('c.college_name')
            ->orderBy('p.program_name')
            ->orderBy('sem.semester_name')
            ->orderBy('pc.id')
            ->get($cols);

        $total = $sourceRows->count();
        if ($total === 0) {
            return $empty;
        }

        // Guard in selected-only mode: cannot copy a course from a future school year into an earlier school year.
        if ($this->copySelectedOnly && $targetRange !== null) {
            foreach ($sourceRows as $row) {
                $rowSyId = (int) ($row->school_year_id ?? 0);
                if ($rowSyId > 0 && $rowSyId !== $targetSyId) {
                    $rowSyLabel = trim((string) ($syLabels[$rowSyId] ?? ''));
                    $rowRange = \App\Helpers\RegisterQueryHelper::parseSchoolYearRange($rowSyLabel);
                    if ($rowRange !== null && $rowRange[0] > $targetRange[0]) {
                        return array_merge($empty, [
                            'error' => "Cannot copy selected course(s) from a future school year (S/Y {$rowSyLabel}) into an earlier school year (S/Y {$targetLabel}).",
                        ]);
                    }
                }
            }
        }

        // Load existing courses already in the target school year for duplicate detection.
        $existingQ = DB::table('dcs_program_courses')
            ->where('school_year_id', $targetSyId);
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($existingQ, 'dcs_program_courses');
        $existingCols = ['program_id', 'semester_id', 'course_name'];
        if ($hasCourseCode) {
            $existingCols[] = 'course_code';
        }
        if ($hasYearLevel) {
            $existingCols[] = 'year_level';
        }
        if ($hasCourseType) {
            $existingCols[] = 'course_type';
        }
        $existingRows = $existingQ->get($existingCols);

        $buildCourseKey = static function ($pid, $sid, $yl, $ct, $code, $name): string {
            return (int) $pid
                . '|' . (int) $sid
                . '|' . mb_strtolower(trim((string) ($yl ?? '')))
                . '|' . mb_strtolower(trim((string) ($ct ?? '')))
                . '|' . mb_strtolower(trim((string) ($code ?? '')))
                . '|' . mb_strtolower(trim((string) ($name ?? '')));
        };

        $existingFullKeys = [];
        foreach ($existingRows as $ex) {
            $k = $buildCourseKey(
                $ex->program_id ?? 0,
                $ex->semester_id ?? 0,
                $hasYearLevel ? ($ex->year_level ?? '') : '',
                $hasCourseType ? ($ex->course_type ?? '') : '',
                $hasCourseCode ? ($ex->course_code ?? '') : '',
                $ex->course_name ?? ''
            );
            $existingFullKeys[$k] = true;
        }

        $toInsert = collect();
        $skipped = 0;
        $excludedCount = 0;
        $allSelectableIds = [];
        $excludedLookup = array_flip(array_map('intval', $this->copyExcludedCourseIds));
        $seenBatchKeys = [];
        $tree = [];
        $programKeys = [];
        $yearOrder = \App\Helpers\CourseTypeRules::allYearLevels();

        foreach ($sourceRows as $row) {
            $courseId = (int) ($row->id ?? 0);
            $pid = (int) ($row->program_id ?? 0);
            $sid = (int) ($row->semester_id ?? 0);
            $fullKey = $buildCourseKey(
                $pid,
                $sid,
                $hasYearLevel ? ($row->year_level ?? '') : '',
                $hasCourseType ? ($row->course_type ?? '') : '',
                $hasCourseCode ? ($row->course_code ?? '') : '',
                $row->course_name ?? ''
            );

            $isDuplicate = ($this->copySelectedOnly && (int) ($row->school_year_id ?? 0) === $targetSyId)
                || isset($existingFullKeys[$fullKey])
                || isset($seenBatchKeys[$fullKey]);

            if ($isDuplicate) {
                $skipped++;
                $status = 'skip';
            } else {
                $seenBatchKeys[$fullKey] = true;
                $allSelectableIds[] = $courseId;
                if (isset($excludedLookup[$courseId])) {
                    $excludedCount++;
                    $status = 'excluded';
                } else {
                    $status = 'copy';
                    $toInsert->push($row);
                }
            }

            $cidKey = (string) ((int) ($row->college_id ?? 0));
            $collegeLabel = trim((string) ($row->college_name ?? '')) ?: 'Unassigned College';
            $collegeCode = trim((string) ($row->college_code ?? ''));
            $pidKey = (string) $pid;
            $progName = trim((string) ($row->program_name ?? '')) ?: 'Unassigned Program';
            $progCode = trim((string) ($row->program_code ?? ''));
            $progDisplay = $progName . ($progCode !== '' ? " ({$progCode})" : '');
            $semKey = (string) $sid;
            $semLabel = trim((string) ($row->semester_name ?? '')) ?: 'Unassigned Semester';
            $ylLabel = $hasYearLevel ? (trim((string) ($row->year_level ?? '')) ?: 'Unspecified Year Level') : 'All Year Levels';
            $ylKey = mb_strtolower($ylLabel);

            if (! isset($tree[$cidKey])) {
                $tree[$cidKey] = [
                    'college_name' => $collegeLabel,
                    'college_code' => $collegeCode,
                    'selected_count' => 0,
                    'selectable_ids' => [],
                    'skip_count' => 0,
                    'programs' => [],
                ];
            }
            if (! isset($tree[$cidKey]['programs'][$pidKey])) {
                $tree[$cidKey]['programs'][$pidKey] = [
                    'program_name' => $progDisplay,
                    'selected_count' => 0,
                    'selectable_ids' => [],
                    'skip_count' => 0,
                    'semesters' => [],
                ];
                $programKeys[$cidKey . ':' . $pidKey] = true;
            }
            if (! isset($tree[$cidKey]['programs'][$pidKey]['semesters'][$semKey])) {
                $tree[$cidKey]['programs'][$pidKey]['semesters'][$semKey] = [
                    'semester_name' => $semLabel,
                    'selected_count' => 0,
                    'selectable_ids' => [],
                    'skip_count' => 0,
                    'year_levels' => [],
                ];
            }
            if (! isset($tree[$cidKey]['programs'][$pidKey]['semesters'][$semKey]['year_levels'][$ylKey])) {
                $tree[$cidKey]['programs'][$pidKey]['semesters'][$semKey]['year_levels'][$ylKey] = [
                    'year_level' => $ylLabel,
                    'selected_count' => 0,
                    'selectable_ids' => [],
                    'skip_count' => 0,
                    'courses' => [],
                ];
            }

            if ($status === 'skip') {
                $tree[$cidKey]['skip_count']++;
                $tree[$cidKey]['programs'][$pidKey]['skip_count']++;
                $tree[$cidKey]['programs'][$pidKey]['semesters'][$semKey]['skip_count']++;
                $tree[$cidKey]['programs'][$pidKey]['semesters'][$semKey]['year_levels'][$ylKey]['skip_count']++;
            } else {
                $tree[$cidKey]['selectable_ids'][] = $courseId;
                $tree[$cidKey]['programs'][$pidKey]['selectable_ids'][] = $courseId;
                $tree[$cidKey]['programs'][$pidKey]['semesters'][$semKey]['selectable_ids'][] = $courseId;
                $tree[$cidKey]['programs'][$pidKey]['semesters'][$semKey]['year_levels'][$ylKey]['selectable_ids'][] = $courseId;
                if ($status === 'copy') {
                    $tree[$cidKey]['selected_count']++;
                    $tree[$cidKey]['programs'][$pidKey]['selected_count']++;
                    $tree[$cidKey]['programs'][$pidKey]['semesters'][$semKey]['selected_count']++;
                    $tree[$cidKey]['programs'][$pidKey]['semesters'][$semKey]['year_levels'][$ylKey]['selected_count']++;
                }
            }

            $tree[$cidKey]['programs'][$pidKey]['semesters'][$semKey]['year_levels'][$ylKey]['courses'][] = [
                'id' => $courseId,
                'code' => $hasCourseCode ? trim((string) ($row->course_code ?? '')) : '',
                'name' => trim((string) ($row->course_name ?? '')),
                'course_type' => $hasCourseType ? trim((string) ($row->course_type ?? '')) : '',
                'status' => $status,
            ];
        }

        $previewTree = array_values(array_map(function (array $college) use ($yearOrder) {
            $college['programs'] = array_values(array_map(function (array $prog) use ($yearOrder) {
                $prog['semesters'] = array_values(array_map(function (array $sem) use ($yearOrder) {
                    $yls = array_values($sem['year_levels']);
                    usort($yls, function (array $a, array $b) use ($yearOrder): int {
                        $ia = array_search($a['year_level'], $yearOrder, true);
                        $ib = array_search($b['year_level'], $yearOrder, true);
                        $ia = $ia === false ? 999 : $ia;
                        $ib = $ib === false ? 999 : $ib;
                        if ($ia !== $ib) {
                            return $ia <=> $ib;
                        }

                        return strnatcasecmp($a['year_level'], $b['year_level']);
                    });
                    $sem['year_levels'] = $yls;

                    return $sem;
                }, $prog['semesters']));

                return $prog;
            }, $college['programs']));

            return $college;
        }, $tree));

        return [
            'total' => $total,
            'to_copy' => $toInsert->count(),
            'selectable_total' => count($allSelectableIds),
            'excluded_count' => $excludedCount,
            'skipped' => $skipped,
            'college_count' => count($previewTree),
            'program_count' => count($programKeys),
            'all_selectable_ids' => $allSelectableIds,
            'preview_tree' => $previewTree,
            'rows' => $toInsert,
            'error' => null,
        ];
    }

    /**
     * Copies matching courses into the target school year inside a DB transaction with full error handling.
     */
    private function copyProgramCoursesToSchoolYear(): void
    {
        $this->copyErrorMessage = '';
        $this->resetValidation();

        if (! Schema::hasTable('dcs_program_courses') || ! Schema::hasColumn('dcs_program_courses', 'school_year_id')) {
            $this->copyErrorMessage = 'Course school year support is not available in the database.';

            return;
        }

        $rules = [
            'copyTargetSchoolYearId' => 'required|integer|exists:dcs_school_years,id',
        ];
        $messages = [
            'copyTargetSchoolYearId.required' => 'Select a target school year.',
            'copyTargetSchoolYearId.exists' => 'Selected target school year does not exist.',
        ];
        if (! $this->copySelectedOnly) {
            $rules['copySourceSchoolYearId'] = 'required|integer|exists:dcs_school_years,id';
            $messages['copySourceSchoolYearId.required'] = 'Select a source school year to copy from.';
            $messages['copySourceSchoolYearId.exists'] = 'Selected source school year does not exist.';
        }
        $this->validate($rules, $messages);

        $targetSyId = (int) $this->copyTargetSchoolYearId;
        $sourceSyId = (int) $this->copySourceSchoolYearId;

        $targetSyQuery = DB::table('dcs_school_years')->where('id', $targetSyId);
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($targetSyQuery, 'dcs_school_years');
        $targetSyLabel = trim((string) ($targetSyQuery->value('school_year') ?? ''));
        if ($targetSyLabel === '') {
            $this->addError('copyTargetSchoolYearId', 'The target school year is deleted or no longer available.');

            return;
        }

        $sourceSyLabel = '';
        if (! $this->copySelectedOnly) {
            $sourceSyQuery = DB::table('dcs_school_years')->where('id', $sourceSyId);
            \App\Helpers\SettingsRecycleHelper::applyNotDeleted($sourceSyQuery, 'dcs_school_years');
            $sourceSyLabel = trim((string) ($sourceSyQuery->value('school_year') ?? ''));
            if ($sourceSyLabel === '') {
                $this->addError('copySourceSchoolYearId', 'The source school year is deleted or no longer available.');

                return;
            }
            if ($sourceSyId === $targetSyId) {
                $this->addError('copyTargetSchoolYearId', 'Target school year must be different from the source school year.');

                return;
            }
        }

        $plan = $this->computeCopyCoursesPlan();
        if (! empty($plan['error'])) {
            $this->copyErrorMessage = (string) $plan['error'];

            return;
        }
        if ($plan['total'] === 0) {
            $this->copyErrorMessage = $this->copySelectedOnly
                ? 'None of the selected courses could be found.'
                : "No courses found in S/Y {$sourceSyLabel} for the selected filters.";

            return;
        }
        if ($plan['to_copy'] === 0) {
            if (($plan['selectable_total'] ?? 0) > 0) {
                $this->copyErrorMessage = 'No courses are selected to copy. Click at least one course chip above to include it.';
            } else {
                $this->copyErrorMessage = $this->copySelectedOnly
                    ? "All {$plan['total']} selected course(s) already exist in S/Y {$targetSyLabel}. Nothing new to copy."
                    : "All {$plan['total']} matching course(s) from S/Y {$sourceSyLabel} already exist in S/Y {$targetSyLabel}. Nothing new to copy.";
            }

            return;
        }

        $hasCourseCode = Schema::hasColumn('dcs_program_courses', 'course_code');
        $hasYearLevel = Schema::hasColumn('dcs_program_courses', 'year_level');
        $hasCourseType = Schema::hasColumn('dcs_program_courses', 'course_type');
        $now = now();
        $inserted = 0;

        try {
            DB::transaction(function () use ($plan, $targetSyId, $hasCourseCode, $hasYearLevel, $hasCourseType, $now, &$inserted) {
                $batch = [];
                foreach ($plan['rows'] as $row) {
                    $payload = [
                        'program_id' => $row->program_id,
                        'semester_id' => $row->semester_id,
                        'course_name' => $row->course_name,
                        'school_year_id' => $targetSyId,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    if ($hasCourseCode) {
                        $payload['course_code'] = $row->course_code ?? null;
                    }
                    if ($hasYearLevel) {
                        $payload['year_level'] = $row->year_level ?? null;
                    }
                    if ($hasCourseType) {
                        $payload['course_type'] = $row->course_type ?? null;
                    }
                    $batch[] = $payload;
                    if (count($batch) >= 200) {
                        DB::table('dcs_program_courses')->insert($batch);
                        $inserted += count($batch);
                        $batch = [];
                    }
                }
                if ($batch !== []) {
                    DB::table('dcs_program_courses')->insert($batch);
                    $inserted += count($batch);
                }
            });
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('DCS settings: failed to copy program courses to school year', [
                'source_school_year_id' => $sourceSyId,
                'target_school_year_id' => $targetSyId,
                'selected_only' => $this->copySelectedOnly,
                'error' => $e->getMessage(),
            ]);
            $this->copyErrorMessage = 'Could not copy courses due to a database error. No partial changes were saved — please try again.';

            return;
        }

        $skipped = (int) $plan['skipped'];
        $summary = "Copied {$inserted} " . ($inserted === 1 ? 'course' : 'courses') . " to S/Y {$targetSyLabel}";
        if ($skipped > 0) {
            $summary .= " ({$skipped} duplicate" . ($skipped === 1 ? '' : 's') . ' skipped)';
        }
        $summary .= '.';

        $this->selectedCourseIds = [];
        $this->courseListSchoolYearId = (string) $targetSyId;
        $this->bumpCourseList();
        $this->done($summary);
    }

    public function confirmDestroySelectedProgramCourses(): void
    {
        if ($this->blockIfOutsideWorkingHours()) return;
        if (! \App\Helpers\RegisterQueryHelper::isDcsSoftDeleteEnabled()) {
            $this->fail('Delete is disabled. Ask an administrator to enable it in Admin Console → System Settings → Document Control (DCS).');

            return;
        }

        $ids = array_values(array_unique(array_filter(
            array_map('intval', $this->selectedCourseIds),
            fn ($id) => $id > 0
        )));
        if ($ids === []) {
            $this->fail('Select at least one course to delete.');

            return;
        }

        $count = count($ids);
        $this->resetFormFor('delete', null);
        $this->deleteTitle = $count === 1 ? 'Delete selected course' : "Delete {$count} selected courses";
        $this->deleteMessage = $count === 1
            ? 'This course will be moved to the Admin Console Recycle Bin. Courses referenced by syllabi will be skipped.'
            : 'Selected courses will be moved to the Admin Console Recycle Bin. Courses referenced by syllabi will be skipped.';
        $cols = ['id', 'course_name'];
        if (Schema::hasColumn('dcs_program_courses', 'course_code')) {
            $cols[] = 'course_code';
        }
        $this->deletePreviewItems = DB::table('dcs_program_courses')
            ->whereIn('id', $ids)
            ->orderBy('course_name')
            ->get($cols)
            ->map(function ($row) {
                $code = trim((string) ($row->course_code ?? ''));
                $name = trim((string) ($row->course_name ?? ''));

                return $code !== '' ? "{$code} — {$name}" : $name;
            })
            ->filter()
            ->values()
            ->all();
        $this->modalKind = 'programCoursesSelected:delete';
    }

    private function destroySelectedProgramCourses(): void
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $this->selectedCourseIds),
            fn ($id) => $id > 0
        )));
        if ($ids === []) {
            $this->closeModal();
            $this->fail('No courses selected.');

            return;
        }

        $deleted = 0;
        $skipped = 0;
        $supportsSoft = \App\Helpers\SettingsRecycleHelper::supports('dcs_program_courses');
        foreach ($ids as $id) {
            if (DB::table('dcs_syllabi')->where('course_id', $id)->exists()) {
                $skipped++;
                continue;
            }
            if ($supportsSoft) {
                \App\Helpers\SettingsRecycleHelper::softDelete('programCourse', $id);
            } else {
                DB::table('dcs_program_courses')->where('id', $id)->delete();
            }
            $deleted++;
        }

        $this->clearCourseSelection();
        $this->bumpCourseList();

        if ($deleted === 0) {
            $this->closeModal();
            $this->fail($skipped > 0
                ? 'None of the selected courses could be deleted — they are referenced by syllabi.'
                : 'No courses were deleted.');

            return;
        }

        $msg = $supportsSoft
            ? ($deleted === 1 ? 'Course moved to the Admin Console Recycle Bin.' : "{$deleted} courses moved to the Admin Console Recycle Bin.")
            : ($deleted === 1 ? 'Course deleted.' : "{$deleted} courses deleted.");
        if ($skipped > 0) {
            $msg .= " {$skipped} skipped (referenced by syllabi).";
        }
        $this->done($msg);
    }

    /**
     * @return list<int>
     */
    private function filteredProgramCourseIds(): array
    {
        $query = DB::table('dcs_program_courses as pc')
            ->leftJoin('dcs_programs as p', 'p.id', '=', 'pc.program_id')
            ->leftJoin('dcs_colleges as c', 'c.id', '=', 'p.college_id');
        if ($this->courseListCollegeId !== '') {
            $query->where('c.id', (int) $this->courseListCollegeId);
        }
        if ($this->courseListProgramId !== '') {
            $query->where('pc.program_id', (int) $this->courseListProgramId);
        }
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($query, 'dcs_program_courses', 'pc');

        return $query->pluck('pc.id')->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->values()->all();
    }

    /**
     * @param  list<int>  $ids
     */
    private function loadBulkProgramCoursesByIds(array $ids): void
    {
        $this->resetValidation();
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($id) => $id > 0)));
        if ($ids === []) {
            $this->bulkRows = [];

            return;
        }

        $hasCourseCode = Schema::hasColumn('dcs_program_courses', 'course_code');
        $hasYearLevel = Schema::hasColumn('dcs_program_courses', 'year_level');
        $hasCourseType = Schema::hasColumn('dcs_program_courses', 'course_type');
        $hasSchoolYear = Schema::hasColumn('dcs_program_courses', 'school_year_id');
        $cols = ['pc.id', 'pc.semester_id', 'pc.course_name', 's.semester_name'];
        if ($hasYearLevel) {
            $cols[] = 'pc.year_level';
        }
        if ($hasCourseType) {
            $cols[] = 'pc.course_type';
        }
        if ($hasCourseCode) {
            $cols[] = 'pc.course_code';
        }
        if ($hasSchoolYear) {
            $cols[] = 'pc.school_year_id';
        }

        $query = DB::table('dcs_program_courses as pc')
            ->leftJoin('dcs_semesters as s', 's.id', '=', 'pc.semester_id')
            ->whereIn('pc.id', $ids)
            ->orderBy('pc.semester_id');
        if ($hasYearLevel) {
            $query->orderByRaw("CASE pc.year_level
                WHEN '1st Year' THEN 1
                WHEN '2nd Year' THEN 2
                WHEN '3rd Year' THEN 3
                WHEN '4th Year' THEN 4
                WHEN '5th Year' THEN 5
                ELSE 99 END");
        }
        if ($hasCourseCode) {
            $query->orderByRaw("CASE WHEN pc.course_code IS NULL OR pc.course_code = '' THEN 1 ELSE 0 END")
                ->orderBy('pc.course_code');
        }
        $query->orderBy('pc.course_name');
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($query, 'dcs_program_courses', 'pc');

        $this->bulkRows = $query->get($cols)->map(function ($row) use ($hasSchoolYear) {
            $mapped = [
                'id' => (int) $row->id,
                'semester_id' => (string) $row->semester_id,
                'semester_name' => (string) ($row->semester_name ?? '—'),
                'year_level' => (string) ($row->year_level ?? ''),
                'course_type' => (string) ($row->course_type ?? ''),
                'code' => (string) ($row->course_code ?? ''),
                'name' => (string) ($row->course_name ?? ''),
            ];
            if ($hasSchoolYear) {
                $mapped['school_year_id'] = $row->school_year_id !== null ? (string) $row->school_year_id : '';
            }

            return $mapped;
        })->values()->all();
    }

    /**
     * Resets form for and clears active selections.
     *
     * @param string $kind
     * @param ?int $id
     *
     * @return void
     */
    private function resetFormFor(string $kind, ?int $id): void
    {
        $this->resetValidation();
        $this->editingId = $id;
        $this->parentId = null;
        $this->modalKind = $kind;
        $this->dispatch('settings-open-modal');
    }

    /**
     * Bumps course list.
     * @return void
     */
    private function bumpCourseList(): void
    {
        $this->courseListEpoch++;
        $this->selectedCourseIds = [];
    }

    /**
     * Dones action.
     *
     * @param string $message
     *
     * @return void
     */
    private function done(string $message): void
    {
        \App\Helpers\RegisterPersistHelper::logAdminChange('DCS settings: ' . $message);
        $this->closeModal();
        $this->flashToast($message, 'success');
    }

    /**
     * Fails action.
     *
     * @param string $message
     *
     * @return void
     */
    private function fail(string $message): void
    {
        $this->flashToast($message, 'error');
    }

    /**
     * Flashs toast.
     *
     * @param string $message
     * @param string $type
     *
     * @return void
     */
    private function flashToast(string $message, string $type = 'success'): void
    {
        $this->dispatch('dcs-toast', message: $message, type: $type);
    }

    /**
     * Catalogs action.
     * @return array
     */
    private function catalog(): array
    {
        // Opening/editing a modal should not reload faculties/originators/signatories.
        // Courses always load so the Course Names table stays populated without wire:ignore
        // (needed for Livewire checkbox selection).
        $modalLite = $this->modalKind !== '';
        $needsFaculties = ! $modalLite || in_array($this->modalKind, ['faculty', 'facultiesBulk', 'faculty:delete', 'facultiesSelected:delete', 'importFaculties'], true);
        $needsOriginators = ! $modalLite || in_array($this->modalKind, ['originator', 'importOriginators'], true);
        $needsSignatories = ! $modalLite || str_starts_with($this->modalKind, 'signatory:');
        $needsCourses = true;

        $docTypeParentsQ = DB::table('dcs_doc_types')->whereNull('parent_id')->orderBy('doc_type_name');
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($docTypeParentsQ, 'dcs_doc_types');
        $docTypeParentCols = ['id', 'doc_type_name', 'parent_id'];
        $docTypeParents = $docTypeParentsQ->get($docTypeParentCols);

        $docTypeSubsQ = DB::table('dcs_doc_types')->whereNotNull('parent_id')->orderBy('doc_type_name');
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($docTypeSubsQ, 'dcs_doc_types');
        $docTypeSubs = $docTypeSubsQ->get($docTypeParentCols)
            ->groupBy(fn ($row) => (string) $row->parent_id);

        $officeTable = Schema::hasTable('sys_office') ? 'sys_office' : 'office';
        $collegesQ = DB::table('dcs_colleges as c')
            ->leftJoin($officeTable . ' as o', 'o.id', '=', 'c.office_id')
            ->orderBy('c.college_code');
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($collegesQ, 'dcs_colleges', 'c');
        $colleges = $collegesQ->get(['c.id', 'c.college_code', 'c.college_name', 'c.office_id', 'o.office_name as office_name', 'o.office_code as office_code']);
        $linkedOfficeIds = $colleges->pluck('office_id')->filter()->map(fn ($id) => (int) $id);
        if ($this->modalKind === 'college' && $this->editingId) {
            $currentOfficeId = (int) (optional($colleges->firstWhere('id', $this->editingId))->office_id ?? 0);
            $linkedOfficeIds = $linkedOfficeIds->reject(fn ($id) => $id === $currentOfficeId);
        }
        $collegeOfficesQuery = DB::table($officeTable)->where('is_active', true);
        \App\Helpers\RegisterQueryHelper::applySelectableOfficesFilter($collegeOfficesQuery);
        if ($linkedOfficeIds->isNotEmpty()) {
            $collegeOfficesQuery->whereNotIn('id', $linkedOfficeIds->values()->all());
        }
        $collegeOffices = $collegeOfficesQuery
            ->orderBy('office_name')
            ->get(['id', 'office_name', 'office_code']);
        if ($this->modalKind === 'college' && $this->officeId !== '') {
            $selectedOffice = DB::table($officeTable)->where('id', (int) $this->officeId)->first(['id', 'office_name', 'office_code']);
            if ($selectedOffice && ! $collegeOffices->contains('id', $selectedOffice->id)) {
                $collegeOffices = $collegeOffices->prepend($selectedOffice);
            }
        }
        $programCountsQ = DB::table('dcs_programs')->select('college_id', DB::raw('count(*) as programs_count'));
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($programCountsQ, 'dcs_programs');
        $programCounts = $programCountsQ->groupBy('college_id')->pluck('programs_count', 'college_id');

        $programsQ = DB::table('dcs_programs as p')
            ->leftJoin('dcs_colleges as c', 'c.id', '=', 'p.college_id')
            ->orderBy('c.college_name')->orderBy('p.program_name');
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($programsQ, 'dcs_programs', 'p');
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($programsQ, 'dcs_colleges', 'c');
        $programs = $programsQ->get(['p.id', 'p.college_id', 'p.program_name', 'p.program_code', 'c.college_name']);

        $programCourses = collect();
        if ($needsCourses) {
            $hasCourseCode = Schema::hasColumn('dcs_program_courses', 'course_code');
            $hasYearLevel = Schema::hasColumn('dcs_program_courses', 'year_level');
            $hasCourseType = Schema::hasColumn('dcs_program_courses', 'course_type');
            $hasSchoolYear = Schema::hasColumn('dcs_program_courses', 'school_year_id');
            $courseCols = ['pc.id', 'pc.program_id', 'pc.semester_id', 'pc.course_name', 'p.program_name', 'c.id as college_id', 'c.college_name', 'c.college_code', 's.semester_name'];
            if ($hasYearLevel) {
                $courseCols[] = 'pc.year_level';
            }
            if ($hasCourseType) {
                $courseCols[] = 'pc.course_type';
            }
            if ($hasCourseCode) {
                $courseCols[] = 'pc.course_code';
            }
            if ($hasSchoolYear) {
                $courseCols[] = 'pc.school_year_id';
                $courseCols[] = 'sy.school_year';
            }

            $programCoursesQ = DB::table('dcs_program_courses as pc')
                ->leftJoin('dcs_programs as p', 'p.id', '=', 'pc.program_id')
                ->leftJoin('dcs_colleges as c', 'c.id', '=', 'p.college_id')
                ->leftJoin('dcs_semesters as s', 's.id', '=', 'pc.semester_id');
            if ($hasSchoolYear) {
                $programCoursesQ->leftJoin('dcs_school_years as sy', 'sy.id', '=', 'pc.school_year_id');
            }
            if ($this->courseListCollegeId !== '') {
                $programCoursesQ->where('c.id', (int) $this->courseListCollegeId);
            }
            if ($this->courseListProgramId !== '') {
                $programCoursesQ->where('pc.program_id', (int) $this->courseListProgramId);
            }
            if ($hasSchoolYear && $this->courseListSchoolYearId !== '') {
                $programCoursesQ->where('pc.school_year_id', (int) $this->courseListSchoolYearId);
            }
            if ($hasYearLevel) {
                $programCoursesQ->orderByRaw("CASE pc.year_level
                    WHEN '1st Year' THEN 1
                    WHEN '2nd Year' THEN 2
                    WHEN '3rd Year' THEN 3
                    WHEN '4th Year' THEN 4
                    WHEN '5th Year' THEN 5
                    ELSE 99 END");
            }
            $programCoursesQ->orderBy('c.college_name')->orderBy('p.program_name')->orderBy('pc.semester_id');
            if ($hasCourseType) {
                $programCoursesQ->orderBy('pc.course_type');
            }
            if ($hasCourseCode) {
                $programCoursesQ->orderByRaw("CASE WHEN pc.course_code IS NULL OR pc.course_code = '' THEN 1 ELSE 0 END")
                    ->orderBy('pc.course_code');
            }
            $programCoursesQ->orderBy('pc.course_name');
            \App\Helpers\SettingsRecycleHelper::applyNotDeleted($programCoursesQ, 'dcs_program_courses', 'pc');
            $programCourses = $programCoursesQ->get($courseCols);
        }

        $originators = collect();
        if ($needsOriginators && Schema::hasTable('dcs_originators')) {
            $originatorsQ = DB::table('dcs_originators')->orderBy('originator_name');
            \App\Helpers\SettingsRecycleHelper::applyNotDeleted($originatorsQ, 'dcs_originators');
            $originators = $originatorsQ->get(['id', 'originator_name']);
        }

        $faculties = collect();
        if ($needsFaculties) {
            $facultiesQ = DB::table('dcs_faculties as f')
                ->orderBy('f.faculty_name');
            \App\Helpers\SettingsRecycleHelper::applyNotDeleted($facultiesQ, 'dcs_faculties', 'f');
            $facultyRows = $facultiesQ->get(['f.id', 'f.faculty_name']);
            $collegeIdsByFaculty = \App\Helpers\FacultyCollegeHelper::collegeIdsByFaculty(
                $facultyRows->pluck('id')->map(fn ($id) => (int) $id)->all()
            );
            $collegeNameById = $colleges->keyBy('id');
            $faculties = $facultyRows->map(function ($fac) use ($collegeIdsByFaculty, $collegeNameById) {
                $ids = $collegeIdsByFaculty[(int) $fac->id] ?? [];
                $names = [];
                foreach ($ids as $cid) {
                    $college = $collegeNameById->get($cid);
                    if ($college) {
                        $names[] = $college->college_name;
                    }
                }

                return (object) [
                    'id' => $fac->id,
                    'faculty_name' => $fac->faculty_name,
                    'college_ids' => $ids,
                    'college_names' => $names,
                    'college_label' => $names !== [] ? implode(', ', $names) : '—',
                ];
            });
        }

        $semestersQ = DB::table('dcs_semesters')->orderBy('id');
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($semestersQ, 'dcs_semesters');

        $schoolYearsQ = DB::table('dcs_school_years')->orderBy('school_year');
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($schoolYearsQ, 'dcs_school_years');

        $sigHistoryTabs = [];
        $signatoryAssignmentGroups = [];
        $sigHistoryDrfCount = 0;
        $sigHistoryDcnCount = 0;
        $sigHasActiveAssignment = false;
        $sigInheritanceHint = '';
        $sigTimelineConflict = null;
        $sigClusterOptions = collect();
        $sigOfficeOptions = collect();
        $sigAllOfficeOptions = collect();
        if ($needsSignatories) {
            $liveClusters = $this->resolvedSigClusterCodes();
            $liveCluster = count($liveClusters) === 1 ? $liveClusters[0] : null;
            $liveOffice = count($liveClusters) === 1 ? $this->resolvedSigOfficeId() : null;
            $sigClusterOptions = OfficeIntakeHelper::signatoryClusterOptions();
            $sigAllOfficeOptions = OfficeIntakeHelper::signatoryOfficeOptions(null);
            $sigOfficeOptions = $liveCluster !== null
                ? $sigAllOfficeOptions->filter(fn ($o) => OfficeIntakeHelper::normalizeClusterCode((string) ($o->cluster ?? '')) === $liveCluster)->values()
                : $sigAllOfficeOptions;
            $historyForm = $this->sigHistoryForm === 'dcn' ? 'dcn' : 'drf';
            $drfTabsAll = OfficeIntakeHelper::signatoryHistoryDocTypeTabs('drf', $docTypeParents);
            $dcnTabsAll = OfficeIntakeHelper::signatoryHistoryDocTypeTabs('dcn', $docTypeParents);
            $sigHistoryDrfCount = (int) ($drfTabsAll[0]['count'] ?? 0);
            $sigHistoryDcnCount = (int) ($dcnTabsAll[0]['count'] ?? 0);
            $sigHistoryTabs = $historyForm === 'dcn' ? $dcnTabsAll : $drfTabsAll;
            $signatoryAssignmentGroups = OfficeIntakeHelper::groupedSignatoryAssignments(
                $historyForm,
                'all'
            );
            $parentIdInt = (int) $this->sigParentTypeId;
            $parentSubs = ($parentIdInt > 0 && isset($docTypeSubs[(string) $parentIdInt]))
                ? $docTypeSubs[(string) $parentIdInt]
                : collect();
            $liveDocTypeIds = $this->sigEditingId !== null
                ? array_values(array_filter([$this->resolvedSigDocTypeId()]))
                : ($parentSubs->isNotEmpty()
                    ? array_values(array_unique(array_filter(array_map('intval', $this->sigSubTypeIds), fn ($id) => $id > 0)))
                    : ($parentIdInt > 0 ? [$parentIdInt] : []));

            $clustersToCheck = $liveClusters !== [] ? $liveClusters : [null];
            $sigHasActiveAssignment = false;
            foreach ($liveDocTypeIds as $dtId) {
                $dtCollegeId = OfficeIntakeHelper::isOfficeDrfSyllabiLike($dtId)
                    ? ((int) $this->sigCollegeId ?: null)
                    : null;
                foreach ($clustersToCheck as $clCode) {
                    if (OfficeIntakeHelper::hasActiveSignatoryAssignment(
                        $this->sigFormKind,
                        $this->sigDocTypeKind,
                        $dtId,
                        $dtCollegeId,
                        $clCode,
                        $liveOffice
                    )) {
                        $sigHasActiveAssignment = true;
                        break 2;
                    }
                }
            }
            $sigInheritanceHint = count($liveClusters) <= 1
                ? OfficeIntakeHelper::signatoryInheritanceHint(
                    $this->sigFormKind,
                    $this->sigDocTypeKind,
                    $this->resolvedSigDocTypeId(),
                    $this->resolvedSigCollegeId(),
                    $liveCluster,
                    $liveOffice
                )
                : '';

            // Live timeline conflict check once the user selects a From date.
            $liveFrom = trim($this->sigEffectiveFrom);
            $liveUntil = trim($this->sigEffectiveUntil) !== '' ? trim($this->sigEffectiveUntil) : null;
            $allowReplace = $this->sigEditingId === null && $liveUntil === null;

            if ($liveFrom !== '') {
                if ($this->sigEditingId !== null) {
                    $editDocTypeId = $this->resolvedSigDocTypeId();
                    if ($editDocTypeId) {
                        $sigTimelineConflict = OfficeIntakeHelper::findSignatoryTimelineConflict(
                            $this->sigFormKind,
                            $editDocTypeId,
                            $liveFrom,
                            $liveUntil,
                            $this->resolvedSigCollegeId(),
                            $this->sigEditingId,
                            false,
                            $liveCluster,
                            $liveOffice
                        );
                    }
                } else {
                    foreach ($liveDocTypeIds as $dtId) {
                        $dtCollegeId = OfficeIntakeHelper::isOfficeDrfSyllabiLike($dtId)
                            ? ((int) $this->sigCollegeId ?: null)
                            : null;
                        foreach ($clustersToCheck as $clCode) {
                            $sigTimelineConflict = OfficeIntakeHelper::findSignatoryTimelineConflict(
                                $this->sigFormKind,
                                $dtId,
                                $liveFrom,
                                $liveUntil,
                                $dtCollegeId,
                                null,
                                $allowReplace,
                                $clCode,
                                $liveOffice
                            );
                            if ($sigTimelineConflict !== null) {
                                break 2;
                            }
                        }
                    }
                }
            }
        }

        return [
            'canSoftDelete' => \App\Helpers\RegisterQueryHelper::isDcsSoftDeleteEnabled(),
            'docTypeParents' => $docTypeParents,
            'docTypeSubs' => $docTypeSubs,
            'originators' => $originators,
            'faculties' => $faculties,
            'colleges' => $colleges,
            'collegeOffices' => $collegeOffices,
            'programCounts' => $programCounts,
            'programs' => $programs,
            'programsByCollege' => $programs->groupBy(fn ($row) => (string) $row->college_id),
            'semesters' => $semestersQ->get(['id', 'semester_name']),
            'yearLevels' => \App\Helpers\CourseTypeRules::allYearLevels(),
            'schoolYears' => $schoolYearsQ->get(
                Schema::hasColumn('dcs_school_years', 'is_active')
                    ? ['id', 'school_year', 'is_active']
                    : ['id', 'school_year']
            ),
            'copyCoursesPreview' => $this->modalKind === 'programCoursesCopySy'
                ? $this->computeCopyCoursesPlan()
                : null,
            'copySyCourseCounts' => $this->modalKind === 'programCoursesCopySy'
                ? $this->courseCountsBySchoolYear()
                : [],
            'programCourses' => $programCourses,
            'signatoryTemplatesReady' => Schema::hasTable('dcs_signatory_templates'),
            'sigHistoryTabs' => $sigHistoryTabs,
            'sigHistoryForm' => $this->sigHistoryForm,
            'sigHistoryDrfCount' => $sigHistoryDrfCount,
            'sigHistoryDcnCount' => $sigHistoryDcnCount,
            'signatoryAssignmentGroups' => $signatoryAssignmentGroups,
            // Catalog parents only (Forms/Logbooks stay out of this dropdown until Admin enables them).
            'sigParentOptions' => $docTypeParents->filter(function ($type) {
                $name = (string) ($type->doc_type_name ?? '');
                if (! OfficeIntakeHelper::isDefaultExcludedDrfParent($name)) {
                    return true;
                }

                return OfficeIntakeHelper::isOfficeDrfParentEnabled($name);
            })->values(),
            'sigSubOptions' => ($this->sigParentTypeId !== '' && isset($docTypeSubs[(string) $this->sigParentTypeId]))
                ? $docTypeSubs[(string) $this->sigParentTypeId]
                : collect(),
            'sigNeedsCollege' => $this->sigScopeNeedsCollege(),
            'sigCollegeOptions' => $colleges,
            'sigHasActiveAssignment' => $sigHasActiveAssignment,
            'sigInheritanceHint' => $sigInheritanceHint,
            'sigTimelineConflict' => $sigTimelineConflict,
            'sigClusterOptions' => $sigClusterOptions,
            'sigOfficeOptions' => $sigOfficeOptions,
            'sigAllOfficeOptions' => $sigAllOfficeOptions,
        ];
    }

    /**
     * Offices is active.
     *
     * @param object $office
     *
     * @return bool
     */
    private function officeIsActive(object $office): bool
    {
        $value = $office->is_active ?? false;
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 't', 'true', 'yes', 'on'], true);
    }

    /**
     * Colleges code from office.
     *
     * @param object $office
     * @param string $name
     * @param ?int $exceptId
     *
     * @return string
     */
    private function collegeCodeFromOffice(object $office, string $name, ?int $exceptId = null): string
    {
        $code = strtoupper(trim((string) ($office->office_code ?? '')));
        if ($code === '') {
            return $this->uniqueCollegeCode($name, $exceptId);
        }
        $takenQ = DB::table('dcs_colleges')
            ->where('college_code', $code)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId));
        \App\Helpers\SettingsRecycleHelper::applyNotDeleted($takenQ, 'dcs_colleges');
        $taken = $takenQ->exists();

        return $taken ? $this->uniqueCollegeCode($name, $exceptId) : $code;
    }

    /**
     * Uniques college code.
     *
     * @param string $name
     * @param ?int $exceptId
     *
     * @return string
     */
    private function uniqueCollegeCode(string $name, ?int $exceptId = null): string
    {
        $code = collect(explode(' ', $name))->filter(fn ($w) => strlen($w) > 0)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 2)))->join('');
        if ($code === '') {
            $code = 'CL';
        }
        $base = $code;
        $counter = 1;
        while (true) {
            $q = DB::table('dcs_colleges')->where('college_code', $code)->when($exceptId, fn ($qq) => $qq->where('id', '!=', $exceptId));
            \App\Helpers\SettingsRecycleHelper::applyNotDeleted($q, 'dcs_colleges');
            if (! $q->exists()) {
                break;
            }
            $code = $base . $counter;
            $counter++;
        }

        return $code;
    }

    /**
     * Docs type is in use.
     *
     * @param int $id
     *
     * @return bool
     */
    private function docTypeIsInUse(int $id): bool
    {
        return DB::table('dcs_document_requests')->where(fn ($q) => $q->where('doc_type_id', $id)->orWhere('sub_type_id', $id))->exists();
    }
}; ?>

<div
    id="dcsSettingsRoot"
    x-data="{
        tab: new URLSearchParams(window.location.search).get('tab') || sessionStorage.getItem('settingsActiveTab') || 'doctypes',
        syllabiSection: new URLSearchParams(window.location.search).get('section') || sessionStorage.getItem('settingsSyllabiSection') || 'colleges',
        isModalOpen: false,
        isModalLoading: false,
        sigLeaveModalOpen: false,
        sigLeaveTarget: null,
        sigLeaveBypass: false,
        sigDirty: false,
        isEditingSignatory() {
            if (this.tab !== 'signatories') return false;
            if (Number($wire.sigEditingId || 0) > 0) return true;
            return Boolean(this.sigDirty && String($wire.sigParentTypeId || '').trim() !== '');
        },
        init() {
            const legacySyllabi = {
                faculties: 'faculties',
                colleges: 'colleges',
                programs: 'colleges', // Programs now live under Colleges
                semesters: 'semesters',
                yearlevels: 'yearlevels',
                schoolyears: 'schoolyears',
                coursenames: 'coursenames',
            };
            const allowed = ['doctypes', 'signatories', 'originators', 'syllabi'];
            const allowedSections = Object.values(legacySyllabi);
            if (legacySyllabi[this.tab]) {
                this.syllabiSection = legacySyllabi[this.tab];
                this.tab = 'syllabi';
            }
            if (!allowed.includes(this.tab)) this.tab = 'doctypes';
            if (!allowedSections.includes(this.syllabiSection)) this.syllabiSection = 'colleges';
            sessionStorage.setItem('settingsActiveTab', this.tab);
            sessionStorage.setItem('settingsSyllabiSection', this.syllabiSection);
            document.documentElement.removeAttribute('data-dcs-settings-boot-tab');
            document.documentElement.removeAttribute('data-dcs-settings-boot-section');
            if (this.tab === 'signatories') $wire.loadSignatoryTemplateFields();

            window.addEventListener('sig-clean', () => {
                this.sigDirty = false;
            });

            window.addEventListener('beforeunload', (e) => {
                if (!this.sigLeaveBypass && this.isEditingSignatory()) {
                    e.preventDefault();
                    e.returnValue = '';
                }
            });

            document.addEventListener('click', (e) => {
                if (this.sigLeaveBypass || !this.isEditingSignatory()) return;
                if (e.metaKey || e.ctrlKey || e.shiftKey || e.altKey || e.button !== 0) return;
                const link = e.target && e.target.closest ? e.target.closest('a[href]') : null;
                if (!link) return;
                const rawHref = (link.getAttribute('href') || '').trim();
                if (!rawHref || rawHref.startsWith('#') || rawHref.startsWith('javascript:') || link.hasAttribute('download') || link.target === '_blank') return;
                e.preventDefault();
                e.stopPropagation();
                this.sigLeaveTarget = { kind: 'url', value: link.href };
                this.sigLeaveModalOpen = true;
            }, true);
        },
        setTab(name) {
            if (name !== this.tab && this.isEditingSignatory()) {
                this.sigLeaveTarget = { kind: 'tab', value: name };
                this.sigLeaveModalOpen = true;
                return;
            }
            this.tab = name;
            sessionStorage.setItem('settingsActiveTab', name);
            if (name === 'signatories') $wire.loadSignatoryTemplateFields();
        },
        cancelSignatoryLeave() {
            this.sigLeaveModalOpen = false;
            this.sigLeaveTarget = null;
        },
        async confirmDiscardSignatoryLeave() {
            const target = this.sigLeaveTarget;
            this.sigLeaveModalOpen = false;
            this.sigLeaveTarget = null;
            if (!target) return;
            if (target.kind === 'tab') {
                this.sigDirty = false;
                await $wire.cancelSignatoryEdit();
                this.tab = target.value;
                sessionStorage.setItem('settingsActiveTab', target.value);
                if (target.value === 'signatories') $wire.loadSignatoryTemplateFields();
            } else if (target.kind === 'url') {
                this.sigDirty = false;
                this.sigLeaveBypass = true;
                window.location.href = target.value;
            }
        },
        setSyllabiSection(name) {
            this.syllabiSection = name === 'programs' ? 'colleges' : name;
            sessionStorage.setItem('settingsSyllabiSection', this.syllabiSection);
            if (this.syllabiSection !== 'colleges') {
                $wire.closeCollegePrograms();
            }
        },
        openUi({ loading = false } = {}) {
            this.isModalOpen = true;
            this.isModalLoading = !!loading;
            document.body.style.overflow = 'hidden';
            const overlay = document.getElementById('settingsOverlay');
            if (overlay) {
                overlay.style.display = '';
                overlay.style.pointerEvents = '';
            }
        },
        closeUi() {
            this.isModalOpen = false;
            this.isModalLoading = false;
            document.body.style.overflow = '';
            const overlay = document.getElementById('settingsOverlay');
            if (overlay) {
                overlay.style.display = 'none';
                overlay.style.pointerEvents = 'none';
            }
        },
        dismiss() {
            this.closeUi();
            $wire.closeModal();
        },
        openCollegeModal(id = null) {
            // Instant shell only — hide it as soon as Livewire mounts the real overlay.
            this.openUi({ loading: true });
            id == null ? $wire.openCollege() : $wire.openCollege(id);
        }
    }"
    x-on:settings-open-modal.window="openUi({ loading: false })"
    x-on:settings-close-modal.window="closeUi()"
    x-on:settings-focus-course-row.window="$nextTick(() => document.querySelector('[data-course-first-input]')?.focus())"
    x-on:settings-focus-last-course-row.window="$nextTick(() => {
        const rows = document.querySelectorAll('.st-course-row:not(.st-course-row-head) .st-input');
        rows[rows.length - 2]?.focus();
    })"
    x-on:keydown.escape.window="isModalOpen && dismiss()"
    x-on:keydown.backspace.window="
        if (isModalOpen) return;
        const el = document.activeElement;
        if (el && (['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName) || el.isContentEditable)) return;
        if (tab === 'syllabi' && syllabiSection === 'coursenames' && ($wire.selectedCourseIds || []).length > 0) {
            $event.preventDefault();
            $wire.confirmDestroySelectedProgramCourses();
        }
    "
    x-on:keydown.delete.window="
        if (isModalOpen) return;
        const el = document.activeElement;
        if (el && (['INPUT', 'TEXTAREA', 'SELECT'].includes(el.tagName) || el.isContentEditable)) return;
        if (tab === 'syllabi' && syllabiSection === 'coursenames' && ($wire.selectedCourseIds || []).length > 0) {
            $event.preventDefault();
            $wire.confirmDestroySelectedProgramCourses();
        }
    "
>
<script>
(function () {
    const legacy = { faculties: 'faculties', colleges: 'colleges', programs: 'colleges', semesters: 'semesters', yearlevels: 'yearlevels', schoolyears: 'schoolyears', coursenames: 'coursenames' };
    const allowed = ['doctypes', 'signatories', 'originators', 'syllabi'];
    const allowedSec = ['faculties', 'colleges', 'semesters', 'yearlevels', 'schoolyears', 'coursenames'];
    const qs = new URLSearchParams(window.location.search);
    let t = qs.get('tab') || sessionStorage.getItem('settingsActiveTab') || 'doctypes';
    let s = qs.get('section') || sessionStorage.getItem('settingsSyllabiSection') || 'colleges';
    if (legacy[t]) { s = legacy[t]; t = 'syllabi'; }
    if (!allowed.includes(t)) t = 'doctypes';
    if (!allowedSec.includes(s)) s = 'colleges';
    document.documentElement.setAttribute('data-dcs-settings-boot-tab', t);
    document.documentElement.setAttribute('data-dcs-settings-boot-section', s);
})();
</script>
<main class="settings-main">
    <div class="settings-header">
        <div class="settings-header-left">
            <div class="settings-breadcrumb">Document Control System / <span>Settings</span></div>
            <h1>Settings</h1>
        </div>
    </div>

    <div class="settings-tabs">
        @foreach ([
            'doctypes' => ['fa-tags', 'Document Types'],
            'signatories' => ['fa-signature', 'Signatories'],
            'originators' => ['fa-user-pen', 'Originators'],
            'syllabi' => ['fa-book-open', 'Syllabi'],
        ] as $key => $meta)
            <button type="button" class="tab-btn" :class="tab === '{{ $key }}' && 'active'" @click="setTab('{{ $key }}')">
                <i class="fa-solid {{ $meta[0] }}"></i> {{ $meta[1] }}
            </button>
        @endforeach
    </div>

    <section class="tab-panel" data-tab-panel="doctypes" wire:key="settings-tab-doctypes" x-show="tab === 'doctypes'">
        <div class="panel-toolbar">
            <span class="panel-subtitle">Top-level types and their sub-types</span>
            <button type="button" class="btn-primary" wire:click="openDocType()"><i class="fa-solid fa-plus"></i> Add Document Type</button>
        </div>
        <div class="doctype-list">
            @forelse($docTypeParents as $type)
                <div class="doctype-group" wire:key="dt-{{ $type->id }}" data-id="{{ $type->id }}">
                    <div class="doctype-parent-row">
                        <div class="doctype-name"><i class="fa-solid fa-folder"></i><span>{{ $type->doc_type_name }}</span></div>
                        <div class="row-actions">
                            <button type="button" class="icon-btn" title="Add sub-type" wire:click="openSubType({{ $type->id }})"><i class="fa-solid fa-plus"></i></button>
                            <button type="button" class="icon-btn" title="Edit" wire:click="openDocType({{ $type->id }})"><i class="fa-solid fa-pen"></i></button>
                            @if(!empty($canSoftDelete))
                            <button type="button" class="icon-btn icon-btn-danger" title="Delete" wire:click="confirmDelete('docType', {{ $type->id }}, 'Delete Document Type', 'This document type will be moved to the Admin Console Recycle Bin.')"><i class="fa-solid fa-trash"></i></button>
                            @endif
                        </div>
                    </div>
                    @if(($docTypeSubs[(string) $type->id] ?? collect())->count())
                        <div class="doctype-subtypes">
                            @foreach($docTypeSubs[(string) $type->id] as $sub)
                                <div class="doctype-sub-row" wire:key="dts-{{ $sub->id }}" data-id="{{ $sub->id }}">
                                    <div class="doctype-name"><i class="fa-solid fa-turn-up fa-rotate-90"></i><span>{{ $sub->doc_type_name }}</span></div>
                                    <div class="row-actions">
                                        <button type="button" class="icon-btn" title="Edit" wire:click="openDocType({{ $sub->id }})"><i class="fa-solid fa-pen"></i></button>
                                        @if(!empty($canSoftDelete))
                                        <button type="button" class="icon-btn icon-btn-danger" title="Delete" wire:click="confirmDelete('docType', {{ $sub->id }}, 'Delete Document Type', 'This document type will be moved to the Admin Console Recycle Bin.')"><i class="fa-solid fa-trash"></i></button>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @empty
                <div class="empty-state"><i class="fa-solid fa-tags"></i><span>No document types yet. Add one to get started.</span></div>
            @endforelse
        </div>
    </section>

    <section class="tab-panel sig-panel" data-tab-panel="signatories" wire:key="settings-tab-signatories" x-show="tab === 'signatories'">
        <div class="panel-toolbar">
            <div>
                <h2 class="sig-panel-title">Signatory assignments</h2>
                <p class="panel-subtitle">Assign prepared / reviewed / approved names per Document Type (and sub-type). Syllabi and TOS/Rubrics are separated by college. Saving a new assignment for the same scope ends the previous one and applies the new names immediately.</p>
            </div>
        </div>
        @if(!($signatoryTemplatesReady ?? false))
            <div class="empty-state"><i class="fa-solid fa-database"></i><span>Run migrations to enable signatory assignments (<code>dcs_signatory_templates</code>).</span></div>
        @else
            @php
                $today = now()->toDateString();
                $sigSubsByParentMap = [];
                foreach (($docTypeSubs ?? collect()) as $pidKey => $subCollection) {
                    $sigSubsByParentMap[(string) $pidKey] = $subCollection->map(fn ($s) => [
                        'id' => (string) $s->id,
                        'name' => (string) $s->doc_type_name,
                    ])->values()->all();
                }
                $sigClustersList = ($sigClusterOptions ?? collect())->map(function ($cl) {
                    $code = strtoupper(trim((string) ($cl->cluster_code ?? '')));
                    $name = trim((string) ($cl->cluster_name ?? ''));
                    $head = trim((string) ($cl->cluster_head ?? ''));
                    $label = $name . ($head !== '' && strcasecmp($head, $name) !== 0 ? ' (' . $head . ')' : '');
                    return ['code' => $code, 'name' => $name, 'label' => $label];
                })->values()->all();
                $sigAllOfficesList = ($sigAllOfficeOptions ?? collect())->map(fn ($o) => [
                    'id' => (string) $o->id,
                    'name' => (string) $o->office_name,
                    'cluster' => OfficeIntakeHelper::normalizeClusterCode((string) ($o->cluster ?? '')) ?? '',
                ])->values()->all();
            @endphp
            <div class="sig-layout">
                <div
                    class="sig-editor"
                    wire:key="sig-editor-{{ $sigFormKind }}-{{ $sigEditingId ?? 'new' }}-{{ $sigEditorRevision }}"
                    x-data="{
                        editing: @js($sigEditingId !== null),
                        parentId: @js((string) $sigParentTypeId),
                        subIds: @js(array_values(array_map('strval', $sigSubTypeIds))),
                        subIdSingle: @js((string) $sigSubTypeId),
                        clusterCode: @js((string) $sigClusterCode),
                        clusterCodes: @js(array_values(array_map('strval', $sigClusterCodes !== [] ? $sigClusterCodes : ($sigClusterCode !== '' ? [$sigClusterCode] : [])))),
                        officeId: @js((string) $sigOfficeId),
                        subsByParent: @js($sigSubsByParentMap),
                        clusters: @js($sigClustersList),
                        allOffices: @js($sigAllOfficesList),
                        subOpen: false,
                        clusterOpen: false,
                        currentSubs() {
                            return this.subsByParent[this.parentId] || [];
                        },
                        hasSubs() {
                            return this.currentSubs().length > 0;
                        },
                        scopeReady() {
                            if (!this.parentId) return false;
                            if (!this.hasSubs()) return true;
                            return this.editing ? this.subIdSingle !== '' : this.subIds.length > 0;
                        },
                        activeClusterCodes() {
                            return this.editing ? (this.clusterCode ? [this.clusterCode] : []) : this.clusterCodes;
                        },
                        hasClusters() {
                            return this.activeClusterCodes().length > 0;
                        },
                        singleClusterCode() {
                            const list = this.activeClusterCodes();
                            return list.length === 1 ? list[0] : '';
                        },
                        allClustersPicked() {
                            return this.clusters.length > 0 && this.clusters.every(c => this.clusterCodes.includes(c.code));
                        },
                        clusterTriggerLabel() {
                            if (!this.scopeReady()) {
                                return 'Select document type / sub-type first';
                            }
                            const n = this.clusterCodes.length;
                            if (n === 0) return 'Select clusters…';
                            if (n === 1) {
                                const hit = this.clusters.find(c => c.code === this.clusterCodes[0]);
                                return hit ? hit.label : '1 cluster selected';
                            }
                            if (this.allClustersPicked()) return 'All clusters (' + n + ')';
                            return n + ' clusters selected';
                        },
                        filteredOffices() {
                            const code = this.singleClusterCode();
                            if (!code) return [];
                            return this.allOffices.filter(o => !o.cluster || o.cluster === code);
                        },
                        allSubsPicked() {
                            const subs = this.currentSubs();
                            return subs.length > 0 && subs.every(s => this.subIds.includes(s.id));
                        },
                        subTriggerLabel() {
                            const n = this.subIds.length;
                            if (n === 0) return 'Select sub-types…';
                            if (n === 1) {
                                const hit = this.currentSubs().find(s => s.id === this.subIds[0]);
                                return hit ? hit.name : '1 sub-type selected';
                            }
                            if (this.allSubsPicked()) return 'All sub-types (' + n + ')';
                            return n + ' sub-types selected';
                        },
                        onParentChange(val) {
                            this.parentId = String(val || '');
                            this.subIds = [];
                            this.subIdSingle = '';
                            this.clusterCode = '';
                            this.clusterCodes = [];
                            this.officeId = '';
                            this.subOpen = false;
                            this.clusterOpen = false;
                            $wire.set('sigParentTypeId', this.parentId, false);
                            $wire.set('sigSubTypeIds', [], false);
                            $wire.set('sigSubTypeId', '', false);
                            $wire.set('sigClusterCode', '', false);
                            $wire.set('sigClusterCodes', [], false);
                            $wire.set('sigOfficeId', '', false);
                        },
                        toggleSub(id) {
                            id = String(id);
                            if (this.subIds.includes(id)) {
                                this.subIds = this.subIds.filter(x => x !== id);
                            } else {
                                this.subIds = [...this.subIds, id];
                            }
                            this.subIdSingle = this.subIds.length === 1 ? this.subIds[0] : '';
                            if (!this.scopeReady()) {
                                this.clusterCode = '';
                                this.clusterCodes = [];
                                this.officeId = '';
                                this.clusterOpen = false;
                            }
                            $wire.set('sigSubTypeIds', this.subIds, false);
                            $wire.set('sigSubTypeId', this.subIdSingle, false);
                            if (this.hasClusters()) {
                                $wire.syncSigScopeLive(this.parentId, this.subIds, this.activeClusterCodes(), this.officeId);
                            } else {
                                $wire.set('sigClusterCode', '', false);
                                $wire.set('sigClusterCodes', [], false);
                                $wire.set('sigOfficeId', '', false);
                            }
                        },
                        toggleAllSubs() {
                            const subs = this.currentSubs();
                            this.subIds = this.allSubsPicked() ? [] : subs.map(s => s.id);
                            this.subIdSingle = this.subIds.length === 1 ? this.subIds[0] : '';
                            if (!this.scopeReady()) {
                                this.clusterCode = '';
                                this.clusterCodes = [];
                                this.officeId = '';
                                this.clusterOpen = false;
                            }
                            $wire.set('sigSubTypeIds', this.subIds, false);
                            $wire.set('sigSubTypeId', this.subIdSingle, false);
                            if (this.hasClusters()) {
                                $wire.syncSigScopeLive(this.parentId, this.subIds, this.activeClusterCodes(), this.officeId);
                            } else {
                                $wire.set('sigClusterCode', '', false);
                                $wire.set('sigClusterCodes', [], false);
                                $wire.set('sigOfficeId', '', false);
                            }
                        },
                        toggleCluster(code) {
                            code = String(code || '');
                            if (!code || !this.scopeReady()) return;
                            if (this.clusterCodes.includes(code)) {
                                this.clusterCodes = this.clusterCodes.filter(x => x !== code);
                            } else {
                                this.clusterCodes = [...this.clusterCodes, code];
                            }
                            this.clusterCode = this.clusterCodes.length === 1 ? this.clusterCodes[0] : '';
                            if (this.clusterCodes.length !== 1) {
                                this.officeId = '';
                            }
                            const subs = this.editing ? (this.subIdSingle ? [this.subIdSingle] : []) : this.subIds;
                            $wire.syncSigScopeLive(this.parentId, subs, this.clusterCodes, this.officeId);
                        },
                        toggleAllClusters() {
                            if (!this.scopeReady()) return;
                            this.clusterCodes = this.allClustersPicked() ? [] : this.clusters.map(c => c.code);
                            this.clusterCode = this.clusterCodes.length === 1 ? this.clusterCodes[0] : '';
                            if (this.clusterCodes.length !== 1) {
                                this.officeId = '';
                            }
                            const subs = this.editing ? (this.subIdSingle ? [this.subIdSingle] : []) : this.subIds;
                            $wire.syncSigScopeLive(this.parentId, subs, this.clusterCodes, this.officeId);
                        },
                        onClusterChange(val) {
                            this.clusterCode = String(val || '');
                            this.clusterCodes = this.clusterCode ? [this.clusterCode] : [];
                            this.officeId = '';
                            const subs = this.editing ? (this.subIdSingle ? [this.subIdSingle] : []) : this.subIds;
                            $wire.syncSigScopeLive(this.parentId, subs, this.clusterCodes, '');
                        },
                        onOfficeChange(val) {
                            this.officeId = String(val || '');
                            const subs = this.editing ? (this.subIdSingle ? [this.subIdSingle] : []) : this.subIds;
                            $wire.syncSigScopeLive(this.parentId, subs, this.activeClusterCodes(), this.officeId);
                        },
                        scopeHint() {
                            if (!this.scopeReady()) {
                                return 'Select a document type' + (this.hasSubs() ? ' and sub-type' : '') + ' above to see which offices will use these signatories.';
                            }
                            const picked = this.activeClusterCodes();
                            if (picked.length === 0) {
                                return 'Select one or more clusters above — all offices under the selected cluster(s) will share these signatories (or pick 1 cluster + a specific office override).';
                            }
                            if (picked.length > 1) {
                                if (!this.editing && this.allClustersPicked()) {
                                    return 'These signatories are for all ' + picked.length + ' clusters — all offices across every cluster will see and use these signatories.';
                                }
                                const names = picked.map(code => {
                                    const cl = this.clusters.find(c => c.code === code);
                                    return cl ? cl.name : code;
                                });
                                return 'These signatories are for ' + picked.length + ' clusters (' + names.join(', ') + ') — all offices under these clusters will see and use these signatories.';
                            }
                            const cl = this.clusters.find(c => c.code === picked[0]);
                            const clName = cl ? cl.name : picked[0];
                            const clPhrase = /cluster/i.test(clName) ? clName : (clName + ' cluster');
                            if (this.officeId) {
                                const off = this.allOffices.find(o => o.id === this.officeId);
                                const offName = off ? off.name : 'the selected office';
                                return 'These signatories apply only to ' + offName + ' (overrides the ' + clPhrase + ' default for this timeline).';
                            }
                            return 'These signatories are for the ' + clPhrase + ' — all offices under ' + clName + ' will see and use these signatories.';
                        }
                    }"
                >
                    <div class="sig-section">
                        <div class="sig-section-head">
                            <span class="sig-section-num">1</span>
                            <div>
                                <h3 class="sig-section-title">Scope</h3>
                                <p class="sig-section-hint"><strong>Document type</strong> is the catalog entry (Internal, External…). Assign per type or sub-type — whole type covers sub-types that have no assignment of their own.</p>
                            </div>
                        </div>
                        <div class="sig-scope-grid">
                            <div class="st-field sig-field">
                                <label class="st-label">Form</label>
                                <select class="st-input" wire:model.live="sigFormKind">
                                    <option value="drf">DRF</option>
                                    <option value="dcn">DCN</option>
                                </select>
                            </div>
                            <div class="st-field sig-field">
                                <label class="st-label">Document type <span class="st-optional">catalog</span></label>
                                <select class="st-input" x-model="parentId" @change="onParentChange($event.target.value)">
                                    <option value="" disabled>Select document type…</option>
                                    @foreach($sigParentOptions as $type)
                                        <option value="{{ $type->id }}">{{ $type->doc_type_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="st-field sig-field">
                                @if($sigEditingId !== null)
                                    <label class="st-label">Sub-type <span class="st-optional" x-text="hasSubs() ? 'editing' : 'none'"></span></label>
                                    <select
                                        class="st-input"
                                        wire:ignore
                                        x-model="subIdSingle"
                                        @change="$wire.set('sigSubTypeId', subIdSingle, false); $wire.set('sigSubTypeIds', subIdSingle ? [subIdSingle] : [], false);"
                                        :disabled="!parentId || !hasSubs()"
                                    >
                                        <option value="" x-text="hasSubs() ? 'Select sub-type…' : 'No sub-types'"></option>
                                        <template x-for="sub in currentSubs()" :key="sub.id">
                                            <option :value="sub.id" :selected="subIdSingle === sub.id" x-text="sub.name"></option>
                                        </template>
                                    </select>
                                @else
                                    <label class="st-label">Sub-type <span class="st-optional" x-text="hasSubs() ? 'multi-select' : 'none'"></span></label>
                                    <div
                                        class="sig-sub-dd"
                                        x-show="hasSubs()"
                                        x-cloak
                                        @click.outside="subOpen = false"
                                        @keydown.escape.window="subOpen = false"
                                    >
                                        <button
                                            type="button"
                                            class="st-input sig-sub-dd-trigger"
                                            :class="{ 'is-open': subOpen, 'is-placeholder': subIds.length === 0 }"
                                            @click="subOpen = !subOpen"
                                            aria-haspopup="listbox"
                                            :aria-expanded="subOpen ? 'true' : 'false'"
                                        >
                                            <span class="sig-sub-dd-label" x-text="subTriggerLabel()"></span>
                                            <i class="fa-solid fa-chevron-down sig-sub-dd-caret" aria-hidden="true"></i>
                                        </button>
                                        <div class="sig-sub-dd-menu" x-show="subOpen" x-cloak role="listbox" aria-multiselectable="true">
                                            <div class="sig-sub-dd-top">
                                                <span><span x-text="subIds.length"></span> of <span x-text="currentSubs().length"></span> selected</span>
                                                <button type="button" class="sig-sub-toggle-all" @click="toggleAllSubs()" x-text="allSubsPicked() ? 'Clear all' : 'Select all'"></button>
                                            </div>
                                            <div class="sig-sub-dd-list" wire:ignore>
                                                <template x-for="sub in currentSubs()" :key="sub.id">
                                                    <label class="sig-sub-dd-item">
                                                        <input type="checkbox" :checked="subIds.includes(sub.id)" @change="toggleSub(sub.id)">
                                                        <span x-text="sub.name"></span>
                                                    </label>
                                                </template>
                                            </div>
                                        </div>
                                    </div>
                                    <div x-show="!hasSubs()">
                                        <select class="st-input" disabled>
                                            <option value="">No sub-types</option>
                                        </select>
                                        <span class="sig-field-note" x-show="parentId !== ''">No sub-types — save against this document type.</span>
                                    </div>
                                @endif
                            </div>
                            <div class="st-field sig-field">
                                @if($sigEditingId !== null)
                                    <label class="st-label">Cluster <span class="st-optional">required</span></label>
                                    <select class="st-input" x-model="clusterCode" @change="onClusterChange($event.target.value)" :disabled="!scopeReady()">
                                        <option value="" disabled x-text="scopeReady() ? 'Select cluster…' : 'Select document type / sub-type first'"></option>
                                        @foreach($sigClustersList as $cl)
                                            <option value="{{ $cl['code'] }}">{{ $cl['label'] }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <label class="st-label">Cluster <span class="st-optional">multi-select · required</span></label>
                                    <div
                                        class="sig-sub-dd"
                                        @click.outside="clusterOpen = false"
                                        @keydown.escape.window="clusterOpen = false"
                                    >
                                        <button
                                            type="button"
                                            class="st-input sig-sub-dd-trigger"
                                            :class="{ 'is-open': clusterOpen, 'is-placeholder': !scopeReady() || clusterCodes.length === 0 }"
                                            :disabled="!scopeReady()"
                                            @click="if (scopeReady()) clusterOpen = !clusterOpen"
                                            aria-haspopup="listbox"
                                            :aria-expanded="clusterOpen ? 'true' : 'false'"
                                        >
                                            <span class="sig-sub-dd-label" x-text="clusterTriggerLabel()"></span>
                                            <i class="fa-solid fa-chevron-down sig-sub-dd-caret" aria-hidden="true"></i>
                                        </button>
                                        <div class="sig-sub-dd-menu" x-show="clusterOpen && scopeReady()" x-cloak role="listbox" aria-multiselectable="true">
                                            <div class="sig-sub-dd-top">
                                                <span><span x-text="clusterCodes.length"></span> of <span x-text="clusters.length"></span> selected</span>
                                                <button type="button" class="sig-sub-toggle-all" @click="toggleAllClusters()" x-text="allClustersPicked() ? 'Clear all' : 'Select all'"></button>
                                            </div>
                                            <div class="sig-sub-dd-list" wire:ignore>
                                                <template x-for="cl in clusters" :key="cl.code">
                                                    <label class="sig-sub-dd-item">
                                                        <input type="checkbox" :checked="clusterCodes.includes(cl.code)" @change="toggleCluster(cl.code)">
                                                        <span x-text="cl.label"></span>
                                                    </label>
                                                </template>
                                            </div>
                                        </div>
                                    </div>
                                @endif
                                <span class="sig-field-note" x-text="scopeReady() ? 'Pick one, several, or all clusters — offices under the selected cluster(s) will share these signatories.' : ('Select a document type' + (hasSubs() ? ' and sub-type' : '') + ' before choosing a cluster.')"></span>
                            </div>
                            <div class="st-field sig-field">
                                <label class="st-label">Office <span class="st-optional">optional</span></label>
                                <select class="st-input" wire:ignore x-model="officeId" @change="onOfficeChange($event.target.value)" :disabled="!scopeReady() || !singleClusterCode()">
                                    <option value="" x-text="!scopeReady() ? 'Select document type / sub-type first' : (!hasClusters() ? 'Select a cluster first' : (activeClusterCodes().length > 1 ? 'All offices in selected clusters' : 'All offices in this cluster'))"></option>
                                    <template x-for="off in filteredOffices()" :key="off.id">
                                        <option :value="off.id" :selected="officeId === off.id" x-text="off.name"></option>
                                    </template>
                                </select>
                                <span class="sig-field-note">Optional: pick a single cluster to override a specific office inside it.</span>
                            </div>
                            <div class="st-field sig-field">
                                <label class="st-label">From</label>
                                <input class="st-input" type="date" wire:model.live="sigEffectiveFrom">
                            </div>
                            <div class="st-field sig-field">
                                <label class="st-label">Until <span class="st-optional">blank = open</span></label>
                                <input class="st-input" type="date" wire:model.live="sigEffectiveUntil">
                                <span class="sig-field-note">Set From &amp; Until to add a historical or scheduled timeline (e.g. Nov 2025) without replacing the current active set.</span>
                            </div>
                        </div>
                    </div>

                    <div class="sig-section" wire:key="sig-people-{{ $sigFormKind }}-{{ $sigEditingId ?? 'new' }}-{{ $sigEditorRevision }}" @input="sigDirty = true">
                        <div class="sig-section-head">
                            <span class="sig-section-num">2</span>
                            <div>
                                <h3 class="sig-section-title">Signatories</h3>
                                <p class="sig-section-hint" x-text="scopeHint()"></p>
                            </div>
                        </div>

                        @if($sigFormKind === 'drf')
                            <div class="sig-people-table" role="group" aria-label="DRF signatories">
                                <div class="sig-people-head" aria-hidden="true">
                                    <span>Role</span>
                                    <span>Name</span>
                                    <span>Designation</span>
                                </div>
                                <div class="sig-people-row">
                                    <span class="sig-role">Reviewed by</span>
                                    <input class="st-input" type="text" wire:model="sigReviewedByName" placeholder="Full name" maxlength="255" aria-label="Reviewed by name">
                                    <input class="st-input" type="text" wire:model="sigReviewedByDesignation" placeholder="Position / title" maxlength="255" aria-label="Reviewed by designation">
                                </div>
                                <div class="sig-people-row">
                                    <span class="sig-role">Approved by</span>
                                    <input class="st-input" type="text" wire:model="sigApprovedByName" placeholder="Full name" maxlength="255" aria-label="Approved by name">
                                    <input class="st-input" type="text" wire:model="sigApprovedByDesignation" placeholder="Position / title" maxlength="255" aria-label="Approved by designation">
                                </div>
                            </div>
                        @else
                            <div class="sig-dcn-blocks">
                                <div class="sig-dcn-block">
                                    <div class="sig-dcn-block-head">
                                        <span>Reviewers</span>
                                        <button type="button" class="sig-link-btn" wire:click="addSigReviewerRow"><i class="fa-solid fa-plus"></i> Add</button>
                                    </div>
                                    <div class="sig-dcn-colhead" aria-hidden="true">
                                        <span></span>
                                        <span>Name</span>
                                        <span></span>
                                    </div>
                                    <div class="sig-dcn-rows">
                                        @foreach($sigReviewers as $i => $row)
                                            <div class="sig-dcn-row" wire:key="sig-rev-{{ $i }}">
                                                <span class="sig-dcn-index">{{ $i + 1 }}</span>
                                                <input class="st-input" type="text" wire:model="sigReviewers.{{ $i }}.name" placeholder="e.g. Juan Dela Cruz" maxlength="255" aria-label="Reviewer {{ $i + 1 }} name">
                                                <button type="button" class="icon-btn icon-btn-danger" wire:click="removeSigReviewerRow({{ $i }})" title="Remove" @disabled(count($sigReviewers) < 2)><i class="fa-solid fa-trash"></i></button>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                                <div class="sig-dcn-block">
                                    <div class="sig-dcn-block-head">
                                        <span>Approvals</span>
                                        <button type="button" class="sig-link-btn" wire:click="addSigApprovalRow"><i class="fa-solid fa-plus"></i> Add</button>
                                    </div>
                                    <div class="sig-dcn-colhead sig-dcn-colhead-approval" aria-hidden="true">
                                        <span></span>
                                        <span>Position</span>
                                        <span>Name</span>
                                        <span></span>
                                    </div>
                                    <div class="sig-dcn-rows">
                                        @foreach($sigApprovals as $i => $row)
                                            <div class="sig-dcn-row sig-dcn-row-approval" wire:key="sig-apr-{{ $i }}">
                                                <span class="sig-dcn-index">{{ $i + 1 }}</span>
                                                <input class="st-input" type="text" wire:model="sigApprovals.{{ $i }}.position" placeholder="e.g. College Dean" maxlength="255" aria-label="Approval {{ $i + 1 }} position">
                                                <input class="st-input" type="text" wire:model="sigApprovals.{{ $i }}.name" placeholder="e.g. Juan Dela Cruz" maxlength="255" aria-label="Approval {{ $i + 1 }} name">
                                                <button type="button" class="icon-btn icon-btn-danger" wire:click="removeSigApprovalRow({{ $i }})" title="Remove" @disabled(count($sigApprovals) < 2)><i class="fa-solid fa-trash"></i></button>
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>

                    <div class="sig-actions">
                        @if($sigParentTypeId === '')
                            <p class="sig-actions-hint">Select a Document type from the catalog to assign signatories.</p>
                        @elseif($sigClusterCodes === [] && $sigClusterCode === '' && $sigEditingId === null)
                            <p class="sig-actions-hint">Select one or more Clusters above to assign signatories for those cluster(s) (or pick 1 cluster + a specific office inside it).</p>
                        @elseif($sigEditingId !== null)
                            <div class="sig-banners-grid">
                                @if(! empty($sigTimelineConflict))
                                    <div class="sig-replace-banner sig-conflict-banner" role="alert">
                                        <strong><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> Timeline conflict</strong>
                                        <span>{{ $sigTimelineConflict }}</span>
                                    </div>
                                @endif
                                <div class="sig-replace-banner sig-edit-banner" role="status">
                                    <strong>Editing signatory timeline ({{ $sigEditingDateRange }})</strong>
                                    <span>Fix any typos in names, designations, or effective dates above, then click <em>Update timeline</em>.</span>
                                </div>
                            </div>
                            <div class="sig-actions-row">
                                <button type="button" class="btn-secondary" wire:click="cancelSignatoryEdit">
                                    Cancel edit
                                </button>
                                <button type="button" class="btn-primary" wire:click="saveSignatoryTemplate" wire:loading.attr="disabled" wire:target="saveSignatoryTemplate">
                                    <span wire:loading.remove wire:target="saveSignatoryTemplate"><i class="fa-solid fa-check"></i> Update timeline</span>
                                    <span wire:loading wire:target="saveSignatoryTemplate">Updating…</span>
                                </button>
                            </div>
                        @elseif($sigHasActiveAssignment ?? false)
                            @php
                                $isBoundedTimeline = trim((string) $sigEffectiveUntil) !== '';
                            @endphp
                            <div class="sig-banners-grid">
                                @if(! empty($sigTimelineConflict))
                                    <div class="sig-replace-banner sig-conflict-banner" role="alert">
                                        <strong><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> Timeline conflict</strong>
                                        <span>{{ $sigTimelineConflict }}</span>
                                    </div>
                                @endif
                                <div class="sig-replace-banner" role="status">
                                    <strong>Active assignment exists for this exact scope</strong>
                                    @if($isBoundedTimeline)
                                        <span>You set an <strong>Until</strong> date — clicking <em>Save timeline</em> will add this date-range signatory set alongside the current active set (for matching DRF dates).</span>
                                    @else
                                        <span>Click <em>Add new timeline</em> to add a separate date range (From &amp; Until), or save with Until blank to replace the current active set.</span>
                                    @endif
                                </div>
                            </div>
                            <div class="sig-actions-row">
                                <button type="button" class="btn-secondary sig-btn-new-timeline" wire:click="beginNewSignatoryAssignment">
                                    <i class="fa-solid fa-plus"></i> Add new timeline
                                </button>
                                @if($isBoundedTimeline)
                                    <button type="button" class="btn-primary" wire:click="saveSignatoryTemplate" wire:loading.attr="disabled" wire:target="saveSignatoryTemplate">
                                        <span wire:loading.remove wire:target="saveSignatoryTemplate"><i class="fa-solid fa-floppy-disk"></i> Save timeline</span>
                                        <span wire:loading wire:target="saveSignatoryTemplate">Saving…</span>
                                    </button>
                                @else
                                    <button type="button" class="btn-primary" wire:click="confirmReplaceSignatoryAssignment" wire:loading.attr="disabled" wire:target="confirmReplaceSignatoryAssignment, saveSignatoryTemplate">
                                        <span wire:loading.remove wire:target="confirmReplaceSignatoryAssignment, saveSignatoryTemplate"><i class="fa-solid fa-floppy-disk"></i> Replace active &amp; save</span>
                                        <span wire:loading wire:target="confirmReplaceSignatoryAssignment, saveSignatoryTemplate">Saving…</span>
                                    </button>
                                @endif
                            </div>
                        @else
                            <div class="sig-banners-grid">
                                @if(! empty($sigTimelineConflict))
                                    <div class="sig-replace-banner sig-conflict-banner" role="alert">
                                        <strong><i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i> Timeline conflict</strong>
                                        <span>{{ $sigTimelineConflict }}</span>
                                    </div>
                                @endif
                                @if(! empty($sigInheritanceHint))
                                    <div class="sig-replace-banner sig-inherit-banner" role="status">
                                        <strong>Inherited in office intake</strong>
                                        <span>{{ $sigInheritanceHint }}</span>
                                    </div>
                                @elseif(empty($sigTimelineConflict))
                                    <p class="sig-actions-hint">No active assignment for this scope yet. Pick a From date, fill the names, and save.</p>
                                @endif
                            </div>
                            <div class="sig-actions-row">
                                <button type="button" class="btn-primary" wire:click="saveSignatoryTemplate" wire:loading.attr="disabled">
                                    <span wire:loading.remove wire:target="saveSignatoryTemplate"><i class="fa-solid fa-floppy-disk"></i> Save assignment</span>
                                    <span wire:loading wire:target="saveSignatoryTemplate">Saving…</span>
                                </button>
                            </div>
                        @endif
                    </div>
                </div>

                <aside
                    class="sig-history"
                    aria-label="Recent signatories"
                    wire:key="sig-history-{{ $sigHistoryForm }}"
                    x-data="{
                        histTab: @js($sigHistoryTab !== '' ? $sigHistoryTab : 'all'),
                        tabs: @js($sigHistoryTabs ?? []),
                        activeTabObj() {
                            return this.tabs.find(t => t.key === this.histTab) || this.tabs[0] || { key: 'all', label: 'All', count: 0 };
                        },
                        selectHistTab(key) {
                            this.histTab = key;
                            $wire.set('sigHistoryTab', key, false);
                        }
                    }"
                >
                    <div class="sig-history-head">
                        <h3 class="sig-section-title">Recent signatories</h3>
                        <span class="sig-history-count" x-text="activeTabObj().count"></span>
                    </div>
                    <div class="sig-history-tabs" role="tablist" aria-label="Form filter" style="margin-bottom: 8px;">
                        <button
                            type="button"
                            role="tab"
                            class="sig-history-tab {{ ($sigHistoryForm ?? 'drf') === 'drf' ? 'is-active' : '' }}"
                            aria-selected="{{ ($sigHistoryForm ?? 'drf') === 'drf' ? 'true' : 'false' }}"
                            wire:click="setSigHistoryForm('drf')"
                        >
                            DRF <span>{{ (int) ($sigHistoryDrfCount ?? 0) }}</span>
                        </button>
                        <button
                            type="button"
                            role="tab"
                            class="sig-history-tab {{ ($sigHistoryForm ?? 'drf') === 'dcn' ? 'is-active' : '' }}"
                            aria-selected="{{ ($sigHistoryForm ?? 'drf') === 'dcn' ? 'true' : 'false' }}"
                            wire:click="setSigHistoryForm('dcn')"
                        >
                            DCN <span>{{ (int) ($sigHistoryDcnCount ?? 0) }}</span>
                        </button>
                    </div>
                    <div class="sig-history-tabs" role="tablist" aria-label="Document types">
                        @foreach(($sigHistoryTabs ?? []) as $tab)
                            <button
                                type="button"
                                role="tab"
                                class="sig-history-tab"
                                :class="{ 'is-active': histTab === @js($tab['key']) }"
                                :aria-selected="(histTab === @js($tab['key'])).toString()"
                                @click="selectHistTab(@js($tab['key']))"
                            >
                                {{ $tab['label'] }} <span>{{ (int) $tab['count'] }}</span>
                            </button>
                        @endforeach
                    </div>
                    <p class="sig-history-sub">Showing {{ strtoupper($sigHistoryForm ?? 'drf') }} · <span x-text="activeTabObj().label"></span>. Click <strong>Edit</strong> on any signatory period to fix typos or update dates.</p>
                    <div class="sig-history-list">
                        @forelse($signatoryAssignmentGroups as $parentGroup)
                            <div
                                class="sig-history-parent"
                                wire:key="sig-p-{{ $parentGroup['key'] }}"
                                x-show="histTab === 'all' || histTab === @js($parentGroup['key'])"
                            >
                                <div class="sig-history-group-parent">
                                    {{ $parentGroup['label'] }}
                                </div>
                                @foreach($parentGroup['children'] as $child)
                                    @php
                                        $scopeLabel = $child['label'];
                                        if (($child['key'] ?? '') === 'whole') {
                                            $scopeLabel = 'Whole type (all sub-types without their own set)';
                                        }
                                        $sortedItems = collect($child['items'])->sortBy(function ($row) use ($today) {
                                            $status = OfficeIntakeHelper::signatoryAssignmentStatus($row, $today);
                                            return match ($status) {
                                                'active' => 0,
                                                'scheduled' => 1,
                                                default => 2,
                                            };
                                        })->values();
                                    @endphp
                                    <div class="sig-history-group" wire:key="sig-g-{{ $parentGroup['key'] }}-{{ $child['key'] }}">
                                        <div class="sig-history-group-label">{{ $scopeLabel }}</div>
                                        @foreach($sortedItems as $row)
                                            @php
                                                $fromRaw = data_get($row, 'effective_from');
                                                $untilRaw = data_get($row, 'effective_until');
                                                $dateRange = OfficeIntakeHelper::formatSignatoryDateRange($fromRaw, $untilRaw);
                                                $status = OfficeIntakeHelper::signatoryAssignmentStatus($row, $today);
                                                $active = $status === 'active';
                                                $scheduled = $status === 'scheduled';
                                                $isBeingEdited = $sigEditingId !== null && (int) $sigEditingId === (int) $row->id;
                                                $kindLabel = ucfirst((string) ($row->doc_type_kind ?? '—'));
                                                $payloadRaw = data_get($row, 'payload');
                                                $payload = is_array($payloadRaw)
                                                    ? $payloadRaw
                                                    : (is_string($payloadRaw) ? (json_decode($payloadRaw, true) ?: []) : []);
                                                $detailRows = [];
                                                if (($row->form_kind ?? $sigFormKind) === 'dcn') {
                                                    foreach ((array) ($payload['reviewers'] ?? []) as $i => $rev) {
                                                        $n = trim((string) (is_array($rev) ? ($rev['name'] ?? '') : $rev));
                                                        if ($n !== '') {
                                                            $detailRows[] = ['role' => 'Reviewer '.($i + 1), 'name' => $n, 'designation' => ''];
                                                        }
                                                    }
                                                    foreach ((array) ($payload['approvals'] ?? []) as $i => $apr) {
                                                        if (! is_array($apr)) {
                                                            continue;
                                                        }
                                                        $n = trim((string) ($apr['name'] ?? ''));
                                                        $p = trim((string) ($apr['position'] ?? ''));
                                                        if ($n !== '' || $p !== '') {
                                                            $detailRows[] = ['role' => 'Approval '.($i + 1), 'name' => $n, 'designation' => $p];
                                                        }
                                                    }
                                                } else {
                                                    $detailRows = [
                                                        ['role' => 'Reviewed by', 'name' => trim((string) ($payload['reviewed_by_name'] ?? '')), 'designation' => trim((string) ($payload['reviewed_by_designation'] ?? ''))],
                                                        ['role' => 'Approved by', 'name' => trim((string) ($payload['approved_by_name'] ?? '')), 'designation' => trim((string) ($payload['approved_by_designation'] ?? ''))],
                                                    ];
                                                    $detailRows = array_values(array_filter($detailRows, fn ($r) => $r['name'] !== '' || $r['designation'] !== ''));
                                                }
                                                $peoplePreview = collect($detailRows)->map(function ($d) {
                                                    $name = trim((string) ($d['name'] ?? ''));
                                                    $desig = trim((string) ($d['designation'] ?? ''));
                                                    if ($name === '') {
                                                        return null;
                                                    }

                                                    return $desig !== '' ? $name.' ('.$desig.')' : $name;
                                                })->filter()->take(3)->implode(' · ');
                                                if ($peoplePreview === '') {
                                                    $peoplePreview = 'No names saved';
                                                } elseif (count($detailRows) > 3) {
                                                    $peoplePreview .= '…';
                                                }
                                                $formLabel = strtoupper((string) ($row->form_kind ?? $sigFormKind));
                                            @endphp
                                            @if($active || $scheduled)
                                                <article class="sig-history-item {{ $active ? 'is-active' : 'is-scheduled' }} {{ $isBeingEdited ? 'is-editing' : '' }}" wire:key="sig-hist-{{ $row->id }}">
                                                    <div class="sig-history-top">
                                                        <div class="sig-history-title-wrap">
                                                            <strong class="sig-history-type">{{ $dateRange }}</strong>
                                                            <span class="sig-history-meta-inline">{{ $formLabel }} · {{ $kindLabel }}</span>
                                                        </div>
                                                        <div class="sig-history-top-actions">
                                                            @if($active)
                                                                <span class="sig-pill is-active">Active</span>
                                                            @else
                                                                <span class="sig-pill is-scheduled">Scheduled</span>
                                                            @endif
                                                            <button
                                                                type="button"
                                                                class="sig-history-edit-btn {{ $isBeingEdited ? 'is-active' : '' }}"
                                                                wire:click="editSignatoryTemplate({{ $row->id }})"
                                                                title="Edit signatories or dates for this period"
                                                            >
                                                                <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                                                                <span>{{ $isBeingEdited ? 'Editing' : 'Edit' }}</span>
                                                            </button>
                                                        </div>
                                                    </div>
                                                    <ul class="sig-history-detail">
                                                        @forelse($detailRows as $d)
                                                            <li>
                                                                <span class="sig-history-detail-role">{{ $d['role'] }}</span>
                                                                <span class="sig-history-detail-name">{{ $d['name'] !== '' ? $d['name'] : '—' }}</span>
                                                                @if($d['designation'] !== '')
                                                                    <span class="sig-history-detail-desig">{{ $d['designation'] }}</span>
                                                                @endif
                                                            </li>
                                                        @empty
                                                            <li class="sig-history-empty-row">No signatories assigned</li>
                                                        @endforelse
                                                    </ul>
                                                </article>
                                            @else
                                                <article
                                                    class="sig-history-item is-timeline is-compact {{ $isBeingEdited ? 'is-editing' : '' }}"
                                                    wire:key="sig-hist-{{ $row->id }}"
                                                    x-data="{ open: @js($isBeingEdited) }"
                                                    :class="{ 'is-open': open }"
                                                >
                                                    <div class="sig-history-summary">
                                                        <div class="sig-history-summary-top">
                                                            <button
                                                                type="button"
                                                                class="sig-history-summary-toggle"
                                                                @click="open = !open"
                                                                :aria-expanded="open.toString()"
                                                            >
                                                                <span class="sig-history-summary-main">
                                                                    <span class="sig-pill is-timeline"><i class="fa-regular fa-clock" aria-hidden="true"></i> Signatories of period</span>
                                                                    <span class="sig-history-summary-dates">{{ $dateRange }}</span>
                                                                </span>
                                                            </button>
                                                            <span class="sig-history-summary-actions">
                                                                <button
                                                                    type="button"
                                                                    class="sig-history-edit-btn {{ $isBeingEdited ? 'is-active' : '' }}"
                                                                    wire:click="editSignatoryTemplate({{ $row->id }})"
                                                                    title="Edit signatories or dates for this period"
                                                                >
                                                                    <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                                                                    <span>{{ $isBeingEdited ? 'Editing' : 'Edit' }}</span>
                                                                </button>
                                                                <button
                                                                    type="button"
                                                                    class="sig-history-chevron-btn"
                                                                    @click="open = !open"
                                                                    :aria-expanded="open.toString()"
                                                                    aria-label="Toggle signatory details"
                                                                >
                                                                    <i class="fa-solid fa-chevron-down sig-history-chevron" :style="open ? 'transform:rotate(180deg)' : ''" aria-hidden="true"></i>
                                                                </button>
                                                            </span>
                                                        </div>
                                                        <span class="sig-history-summary-people" @click="open = !open">{{ $peoplePreview }}</span>
                                                    </div>
                                                    <div class="sig-history-compact-body" x-show="open" @if(!$isBeingEdited) style="display:none;" @endif>
                                                        <div class="sig-history-meta">
                                                            <span>{{ $formLabel }}</span>
                                                            <span aria-hidden="true">·</span>
                                                            <span>{{ $kindLabel }} documents</span>
                                                            <span aria-hidden="true">·</span>
                                                            <span>Auto-applied for DRF dates in this range</span>
                                                        </div>
                                                        <ul class="sig-history-detail">
                                                            @forelse($detailRows as $d)
                                                                <li>
                                                                    <span class="sig-history-detail-role">{{ $d['role'] }}</span>
                                                                    <span class="sig-history-detail-name">{{ $d['name'] !== '' ? $d['name'] : '—' }}</span>
                                                                    @if($d['designation'] !== '')
                                                                        <span class="sig-history-detail-desig">{{ $d['designation'] }}</span>
                                                                    @endif
                                                                </li>
                                                            @empty
                                                                <li><span class="sig-history-detail-name">No names saved</span></li>
                                                            @endforelse
                                                        </ul>
                                                    </div>
                                                </article>
                                            @endif
                                        @endforeach
                                    </div>
                                @endforeach
                            </div>
                        @empty
                            <div class="sig-history-empty">
                                <i class="fa-regular fa-clock"></i>
                                <span>No {{ strtoupper($sigHistoryForm ?? 'drf') }} signatories for {{ $activeHistTab['label'] ?? 'this type' }}.</span>
                            </div>
                        @endforelse
                    </div>
                </aside>
            </div>
        @endif
    </section>

    <section class="tab-panel" data-tab-panel="originators" wire:key="settings-tab-originators" x-show="tab === 'originators'">
        <div class="panel-toolbar">
            <span class="panel-subtitle">Manage document originators (authors/creators)</span>
            <div class="panel-actions">
                <button type="button" class="btn-secondary" wire:click="openImportOriginators()"><i class="fa-solid fa-file-csv"></i> Import CSV</button>
                <button type="button" class="btn-primary" wire:click="openOriginator()"><i class="fa-solid fa-plus"></i> Add Originator</button>
            </div>
        </div>
        <div class="table-wrap">
            <table class="settings-table">
                <thead><tr><th>Originator Name</th><th style="width:140px;">Actions</th></tr></thead>
                <tbody>
                    @forelse($originators as $orig)
                        <tr wire:key="og-{{ $orig->id }}" data-id="{{ $orig->id }}">
                            <td data-label="Originator">{{ $orig->originator_name }}</td>
                            <td>
                                <div class="row-actions">
                                    <button type="button" class="icon-btn" title="Edit" wire:click="openOriginator({{ $orig->id }})"><i class="fa-solid fa-pen"></i></button>
                                    @if(!empty($canSoftDelete))
                                    <button type="button" class="icon-btn icon-btn-danger" title="Delete" wire:click="confirmDelete('originator', {{ $orig->id }}, 'Delete Originator', 'This originator will be moved to the Admin Console Recycle Bin.')"><i class="fa-solid fa-trash"></i></button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="2" class="empty-cell">No originators yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>

    <section class="tab-panel" data-tab-panel="syllabi" wire:key="settings-tab-syllabi" x-show="tab === 'syllabi'">
        <div class="panel-toolbar">
            <div>
                <h2 class="sig-panel-title">Syllabi catalog</h2>
                <p class="panel-subtitle">Everything used by Syllabi / TOS-Rubrics registration — colleges (with their programs), terms, courses, and faculty — in one place.</p>
            </div>
        </div>
        <div class="settings-subtabs" role="tablist" aria-label="Syllabi settings sections">
            @foreach ([
                'colleges' => ['fa-graduation-cap', 'Colleges'],
                'semesters' => ['fa-calendar-week', 'Semesters'],
                'yearlevels' => ['fa-layer-group', 'Year Levels'],
                'schoolyears' => ['fa-calendar-days', 'School Years'],
                'coursenames' => ['fa-list-check', 'Course Names'],
                'faculties' => ['fa-chalkboard-user', 'Faculty'],
            ] as $key => $meta)
                <button
                    type="button"
                    class="settings-subtab"
                    role="tab"
                    :aria-selected="syllabiSection === '{{ $key }}'"
                    :class="syllabiSection === '{{ $key }}' && 'active'"
                    @click="setSyllabiSection('{{ $key }}')"
                >
                    <i class="fa-solid {{ $meta[0] }}"></i> {{ $meta[1] }}
                </button>
            @endforeach
        </div>

        <div class="syllabi-section" data-syllabi-section="faculties" wire:key="settings-syllabi-faculties" x-show="syllabiSection === 'faculties'">
        @php
            $facultyCountsByCollege = [];
            $facultyIdsByCollege = ['all' => []];
            foreach ($faculties as $facItem) {
                $fidInt = (int) $facItem->id;
                $facultyIdsByCollege['all'][] = $fidInt;
                foreach (($facItem->college_ids ?? []) as $cid) {
                    $k = (string) $cid;
                    $facultyCountsByCollege[$k] = ($facultyCountsByCollege[$k] ?? 0) + 1;
                    $facultyIdsByCollege[$k][] = $fidInt;
                }
            }
            $facultyCollegeNames = [];
            foreach ($colleges as $colItem) {
                $facultyCollegeNames[(string) $colItem->id] = trim((string) ($colItem->college_name ?? '')) ?: trim((string) ($colItem->college_code ?? ''));
            }
        @endphp
        <div x-data="{
            collegeFilter: 'all',
            selectedIds: [],
            counts: @js($facultyCountsByCollege),
            idsByCollege: @js($facultyIdsByCollege),
            collegeNames: @js($facultyCollegeNames),
            visibleFacultyIds() {
                return this.idsByCollege[this.collegeFilter] || [];
            },
            isSelected(id) {
                return this.selectedIds.includes(Number(id));
            },
            toggleRow(id) {
                id = Number(id);
                if (this.selectedIds.includes(id)) {
                    this.selectedIds = this.selectedIds.filter(x => x !== id);
                } else {
                    this.selectedIds = [...this.selectedIds, id];
                }
            },
            allVisibleSelected() {
                const vis = this.visibleFacultyIds();
                if (vis.length === 0) return false;
                return vis.every(id => this.selectedIds.includes(Number(id)));
            },
            toggleAllVisible() {
                const vis = this.visibleFacultyIds().map(Number);
                if (vis.length === 0) return;
                if (this.allVisibleSelected()) {
                    this.selectedIds = this.selectedIds.filter(id => !vis.includes(id));
                } else {
                    const merged = new Set([...this.selectedIds, ...vis]);
                    this.selectedIds = Array.from(merged);
                }
            }
        }" @dcs-faculties-cleared.window="selectedIds = []">
        <p class="panel-subtitle st-section-intro">One faculty record can belong to several colleges (part-timers)</p>
        <div class="st-sticky-controls">
            <div class="st-sticky-controls-row">
                @if($colleges->isNotEmpty())
                    <div class="st-college-filters" role="group" aria-label="Filter faculties by college">
                        <button type="button" class="st-college-chip" :class="{ 'is-active': collegeFilter === 'all' }" @click="collegeFilter = 'all'">All</button>
                        @foreach($colleges as $college)
                            @php
                                $chipLabel = trim((string) ($college->college_code ?? '')) ?: trim((string) ($college->college_name ?? ''));
                            @endphp
                            <button
                                type="button"
                                class="st-college-chip"
                                title="{{ $college->college_name }}"
                                :class="{ 'is-active': collegeFilter === '{{ $college->id }}' }"
                                @click="collegeFilter = '{{ $college->id }}'"
                            >{{ $chipLabel }}</button>
                        @endforeach
                    </div>
                @else
                    <span></span>
                @endif
                <div class="panel-actions">
                    <template x-if="selectedIds.length > 0">
                        <button type="button" class="btn-secondary" @click="$wire.openSelectedFacultiesBulk(selectedIds)"><i class="fa-solid fa-pen-to-square"></i> Edit selected (<span x-text="selectedIds.length"></span>)</button>
                    </template>
                    @if(!empty($canSoftDelete))
                    <template x-if="selectedIds.length > 0">
                        <button type="button" class="btn-secondary" @click="$wire.confirmDestroySelectedFaculties(selectedIds)"><i class="fa-solid fa-trash"></i> Delete selected</button>
                    </template>
                    @endif
                    <button type="button" class="btn-secondary" @click="$wire.openImportFaculties(collegeFilter)"><i class="fa-solid fa-file-csv"></i> Import CSV</button>
                    <button type="button" class="btn-primary" wire:click="openFaculty()"><i class="fa-solid fa-plus"></i> Add Faculty</button>
                </div>
            </div>
        </div>
        <div class="table-wrap">
            <table class="settings-table">
                <thead>
                    <tr>
                        <th style="width:40px;">
                            <input
                                type="checkbox"
                                title="Select all"
                                :checked="allVisibleSelected()"
                                :disabled="visibleFacultyIds().length === 0"
                                @change="toggleAllVisible()"
                            >
                        </th>
                        <th>Colleges</th>
                        <th>Faculty Name</th>
                        <th style="width:140px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($faculties as $fac)
                        @php
                            $facCollegeKeys = array_map('strval', $fac->college_ids ?? []);
                        @endphp
                        <tr
                            wire:key="fc-{{ $fac->id }}"
                            data-id="{{ $fac->id }}"
                            class="st-course-data"
                            :class="{ 'is-selected': isSelected({{ (int) $fac->id }}) }"
                            x-show="collegeFilter === 'all' || {{ json_encode(array_values($facCollegeKeys)) }}.includes(collegeFilter)"
                            @click="if (!$event.target.closest('button, a, input, label, select')) toggleRow({{ (int) $fac->id }})"
                        >
                            <td>
                                <input type="checkbox" :checked="isSelected({{ (int) $fac->id }})" @change="toggleRow({{ (int) $fac->id }})">
                            </td>
                            <td data-label="Colleges">{{ $fac->college_label }}</td>
                            <td data-label="Faculty">{{ $fac->faculty_name }}</td>
                            <td>
                                <div class="row-actions">
                                    <button type="button" class="icon-btn" title="Edit" wire:click="openFaculty({{ $fac->id }})"><i class="fa-solid fa-pen"></i></button>
                                    @if(!empty($canSoftDelete))
                                    <button type="button" class="icon-btn icon-btn-danger" title="Delete" wire:click="confirmDelete('faculty', {{ $fac->id }}, 'Delete Faculty', 'This faculty will be moved to the Admin Console Recycle Bin.')"><i class="fa-solid fa-trash"></i></button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="empty-cell">
                                <i class="fa-solid fa-user-slash" aria-hidden="true" style="margin-right:6px;opacity:0.65;"></i>
                                No faculty records yet. Click <strong>Add Faculty</strong> or <strong>Import CSV</strong> to add one.
                            </td>
                        </tr>
                    @endforelse
                    @if($faculties->isNotEmpty())
                        <tr x-show="collegeFilter !== 'all' && !(counts[collegeFilter] > 0)" x-cloak>
                            <td colspan="4" class="empty-cell">
                                <i class="fa-solid fa-user-slash" aria-hidden="true" style="margin-right:6px;opacity:0.65;"></i>
                                No faculty assigned to <strong x-text="collegeNames[collegeFilter] || 'this college'"></strong> yet.
                            </td>
                        </tr>
                    @endif
                </tbody>
            </table>
        </div>
        </div>
        </div>

        <div
            class="syllabi-section"
            data-syllabi-section="colleges"
            wire:key="settings-syllabi-colleges-{{ $collegeDetailId ?? 0 }}"
            x-show="syllabiSection === 'colleges'"
            x-data="{
                openId: {{ $collegeDetailId ? (int) $collegeDetailId : 'null' }},
                isOpen(id) { return Number(this.openId) === Number(id); },
                toggleCollege(id) {
                    id = Number(id);
                    // Local-only toggle — avoid Livewire remorph fighting the dropdown.
                    this.openId = this.isOpen(id) ? null : id;
                }
            }"
        >
            <div class="panel-toolbar">
                <span class="panel-subtitle">Add a college (office or name), then click the college name to show its programs.</span>
                <button type="button" class="btn-primary" @click="openCollegeModal()"><i class="fa-solid fa-plus"></i> Add College</button>
            </div>
            <div class="table-wrap">
                <table class="settings-table st-college-accordion">
                    <thead><tr><th>College Name</th><th>Office</th><th style="width:100px;">Programs</th><th style="width:140px;">Actions</th></tr></thead>
                    <tbody>
                        @forelse($colleges as $college)
                            @php
                                $collegePrograms = $programsByCollege[(string) $college->id] ?? collect();
                                $progCount = $collegePrograms->count();
                                $cid = (int) $college->id;
                            @endphp
                            <tr
                                wire:key="cl-{{ $cid }}"
                                data-id="{{ $cid }}"
                                class="st-college-row"
                                :class="{ 'is-open': isOpen({{ $cid }}) }"
                            >
                                <td data-label="College">
                                    <button
                                        type="button"
                                        class="st-college-link"
                                        :aria-expanded="isOpen({{ $cid }}) ? 'true' : 'false'"
                                        @click="toggleCollege({{ $cid }})"
                                    >
                                        <i
                                            class="fa-solid st-college-caret"
                                            :class="isOpen({{ $cid }}) ? 'fa-chevron-down' : 'fa-chevron-right'"
                                            aria-hidden="true"
                                        ></i>
                                        <span>{{ $college->college_name }}</span>
                                    </button>
                                </td>
                                <td data-label="Office">
                                    @if($college->office_code || $college->office_name)
                                        {{ $college->office_code ? $college->office_code : '' }}{{ $college->office_code && $college->office_name ? ' — ' : '' }}{{ $college->office_name }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td data-label="Programs">{{ $progCount }}</td>
                                <td>
                                    <div class="row-actions">
                                        <button type="button" class="icon-btn" title="Edit college" @click="openCollegeModal({{ $cid }})"><i class="fa-solid fa-pen"></i></button>
                                        @if(!empty($canSoftDelete))
                                        <button type="button" class="icon-btn icon-btn-danger" title="Delete" wire:click="confirmDelete('college', {{ $cid }}, 'Delete College', 'This college will be moved to the Admin Console Recycle Bin.')"><i class="fa-solid fa-trash"></i></button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                            <tr
                                wire:key="cl-programs-{{ $cid }}"
                                class="st-college-programs-row"
                                :class="{ 'is-visible': isOpen({{ $cid }}) }"
                            >
                                <td colspan="4">
                                    <div class="st-college-programs-panel">
                                        <div class="st-college-programs-head">
                                            <span class="st-college-programs-label">
                                                <i class="fa-solid fa-book-open" aria-hidden="true"></i>
                                                Programs
                                                <span class="program-count">({{ $progCount }})</span>
                                            </span>
                                            <button
                                                type="button"
                                                class="btn-primary st-add-program-btn"
                                                @click="openId = {{ $cid }}"
                                                wire:click="openProgramForCollege({{ $cid }})"
                                            ><i class="fa-solid fa-plus"></i> Add Program</button>
                                        </div>
                                        <table class="settings-table st-nested-programs">
                                            <thead><tr><th>Program Name</th><th style="width:120px;">Code</th><th style="width:120px;">Actions</th></tr></thead>
                                            <tbody>
                                                @forelse($collegePrograms as $prog)
                                                    <tr wire:key="pg-{{ $prog->id }}" data-id="{{ $prog->id }}">
                                                        <td data-label="Program" class="st-program-name-cell">{{ $prog->program_name }}</td>
                                                        <td data-label="Code" class="st-program-code-cell">{{ $prog->program_code ?? '—' }}</td>
                                                        <td class="st-program-actions-cell">
                                                            <div class="row-actions">
                                                                <button type="button" class="icon-btn" title="Edit" wire:click="openProgram({{ $prog->id }})"><i class="fa-solid fa-pen"></i></button>
                                                                @if(!empty($canSoftDelete))
                                                                <button type="button" class="icon-btn icon-btn-danger" title="Delete" wire:click="confirmDelete('program', {{ $prog->id }}, 'Delete Program', 'This program will be moved to the Admin Console Recycle Bin.')"><i class="fa-solid fa-trash"></i></button>
                                                                @endif
                                                            </div>
                                                        </td>
                                                    </tr>
                                                @empty
                                                    <tr><td colspan="3" class="empty-cell">No programs yet. Click Add Program.</td></tr>
                                                @endforelse
                                            </tbody>
                                        </table>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="empty-cell">No colleges yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="syllabi-section" data-syllabi-section="semesters" wire:key="settings-syllabi-semesters" x-show="syllabiSection === 'semesters'">
        <div class="panel-toolbar">
            <span class="panel-subtitle">Academic semesters</span>
            <button type="button" class="btn-primary" wire:click="openSemester()"><i class="fa-solid fa-plus"></i> Add Semester</button>
        </div>
        <div class="table-wrap">
            <table class="settings-table">
                <thead><tr><th>Semester Name</th><th style="width:140px;">Actions</th></tr></thead>
                <tbody>
                    @forelse($semesters as $sem)
                        <tr wire:key="sm-{{ $sem->id }}" data-id="{{ $sem->id }}">
                            <td data-label="Semester">{{ $sem->semester_name }}</td>
                            <td>
                                <div class="row-actions">
                                    <button type="button" class="icon-btn" title="Edit" wire:click="openSemester({{ $sem->id }})"><i class="fa-solid fa-pen"></i></button>
                                    @if(!empty($canSoftDelete))
                                    <button type="button" class="icon-btn icon-btn-danger" title="Delete" wire:click="confirmDelete('semester', {{ $sem->id }}, 'Delete Semester', 'This semester will be moved to the Admin Console Recycle Bin.')"><i class="fa-solid fa-trash"></i></button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="2" class="empty-cell">No semesters yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        </div>

        <div class="syllabi-section" data-syllabi-section="yearlevels" wire:key="settings-syllabi-yearlevels" x-show="syllabiSection === 'yearlevels'">
        <div class="panel-toolbar">
            <span class="panel-subtitle">Year levels available when adding courses and registering Syllabi / TOS (global, by college, or by program)</span>
            <button type="button" class="btn-primary" wire:click="openYearLevel()"><i class="fa-solid fa-plus"></i> Add Year Level</button>
        </div>
        @php
            $yearLevelRecords = \App\Helpers\CourseTypeRules::yearLevelRecords();
        @endphp
        <div class="table-wrap">
            <table class="settings-table">
                <thead><tr><th>Year Level</th><th>Assigned To</th><th style="width:140px;">Actions</th></tr></thead>
                <tbody>
                    @forelse($yearLevelRecords as $ylRec)
                        <tr wire:key="yl-{{ $ylRec['id'] ?? md5($ylRec['name']) }}">
                            <td data-label="Year Level"><strong>{{ $ylRec['name'] }}</strong></td>
                            <td data-label="Assigned To">
                                <span class="st-badge {{ $ylRec['scope_type'] === 'program' ? 'st-badge-program' : ($ylRec['scope_type'] === 'college' ? 'st-badge-college' : 'st-badge-all') }}">
                                    <i class="fa-solid {{ $ylRec['scope_type'] === 'program' ? 'fa-graduation-cap' : ($ylRec['scope_type'] === 'college' ? 'fa-building-columns' : 'fa-globe') }}" aria-hidden="true"></i>
                                    {{ $ylRec['scope_label'] }}
                                </span>
                            </td>
                            <td>
                                <div class="row-actions">
                                    <button type="button" class="icon-btn" title="Edit" wire:click="openYearLevel(@js($ylRec['name']), {{ $ylRec['id'] !== null ? (int) $ylRec['id'] : 'null' }})"><i class="fa-solid fa-pen"></i></button>
                                    @if(!empty($canSoftDelete) && count($yearLevelRecords) > 1)
                                    <button type="button" class="icon-btn icon-btn-danger" title="Remove" wire:click="confirmDeleteYearLevel(@js($ylRec['name']), {{ $ylRec['id'] !== null ? (int) $ylRec['id'] : 'null' }})"><i class="fa-solid fa-trash"></i></button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="empty-cell">No year levels yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        </div>

        <div class="syllabi-section" data-syllabi-section="schoolyears" wire:key="settings-syllabi-schoolyears" x-show="syllabiSection === 'schoolyears'">
        <div class="panel-toolbar">
            <span class="panel-subtitle">Academic school years</span>
            <button type="button" class="btn-primary" wire:click="openSchoolYear()"><i class="fa-solid fa-plus"></i> Add School Year</button>
        </div>
        <div class="table-wrap">
            <table class="settings-table">
                <thead><tr><th>School Year</th><th style="width:120px;">Actions</th></tr></thead>
                <tbody>
                    @forelse($schoolYears as $sy)
                        <tr wire:key="sy-{{ $sy->id }}" data-id="{{ $sy->id }}">
                            <td data-label="School Year">{{ $sy->school_year }}</td>
                            <td>
                                <div class="row-actions">
                                    <button type="button" class="icon-btn" title="Edit" wire:click="openSchoolYear({{ $sy->id }})"><i class="fa-solid fa-pen"></i></button>
                                    @if(!empty($canSoftDelete))
                                    <button type="button" class="icon-btn icon-btn-danger" title="Delete" wire:click="confirmDelete('schoolYear', {{ $sy->id }}, 'Delete School Year', 'This school year will be moved to the Admin Console Recycle Bin.')"><i class="fa-solid fa-trash"></i></button>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="2" class="empty-cell">No school years yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        </div>

        <div class="syllabi-section" data-syllabi-section="coursenames" wire:key="settings-syllabi-coursenames" x-show="syllabiSection === 'coursenames'">
        <div>
        <p class="panel-subtitle st-section-intro">GE, PE, NSTP, and Major are per program, school year, and semester. Add all types together for one program/semester, then use them to auto-fill Syllabi/TOS registration.</p>
        <div class="st-sticky-controls">
            <div class="st-sticky-controls-row">
                @if($colleges->isNotEmpty())
                    <div class="st-college-filters" role="group" aria-label="Filter courses by college">
                        <button type="button" class="st-college-chip {{ $courseListCollegeId === '' ? 'is-active' : '' }}" wire:click="setCourseListCollege('')">All</button>
                        @foreach($colleges as $college)
                            @php
                                $chipLabel = trim((string) ($college->college_code ?? '')) ?: trim((string) ($college->college_name ?? ''));
                            @endphp
                            <button
                                type="button"
                                class="st-college-chip {{ (string) $courseListCollegeId === (string) $college->id ? 'is-active' : '' }}"
                                title="{{ $college->college_name }}"
                                wire:click="setCourseListCollege('{{ $college->id }}')"
                            >{{ $chipLabel }}</button>
                        @endforeach
                    </div>
                @else
                    <span></span>
                @endif
                <div class="panel-actions">
                    @if(count($selectedCourseIds) > 0)
                        <button type="button" class="btn-secondary" wire:click="openSelectedCoursesBulk"><i class="fa-solid fa-pen-to-square"></i> Edit selected</button>
                        @if(\Illuminate\Support\Facades\Schema::hasColumn('dcs_program_courses', 'school_year_id'))
                            <button type="button" class="btn-secondary" wire:click="openCopyCoursesSchoolYear(true)"><i class="fa-solid fa-copy"></i> Copy selected to S/Y</button>
                        @endif
                        @if(!empty($canSoftDelete))
                        <button type="button" class="btn-secondary" wire:click="confirmDestroySelectedProgramCourses"><i class="fa-solid fa-trash"></i> Delete selected</button>
                        @endif
                    @endif
                    @if(\Illuminate\Support\Facades\Schema::hasColumn('dcs_program_courses', 'school_year_id'))
                        <button type="button" class="btn-secondary" wire:click="openCopyCoursesSchoolYear(false)"><i class="fa-solid fa-copy"></i> Copy to S/Y</button>
                    @endif
                    <button
                        type="button"
                        class="btn-secondary"
                        wire:click="openProgramCoursesBulk('{{ $courseListCollegeId }}', '{{ $courseListProgramId }}')"
                    ><i class="fa-solid fa-table-list"></i> Edit by program</button>
                    <button type="button" class="btn-primary" wire:click="openProgramCourse()"><i class="fa-solid fa-plus"></i> Add Course</button>
                </div>
            </div>
            @if($colleges->isNotEmpty() && $courseListCollegeId !== '')
                <div class="st-college-filters" role="group" aria-label="Filter courses by program">
                    <button type="button" class="st-college-chip {{ $courseListProgramId === '' ? 'is-active' : '' }}" wire:click="setCourseListProgram('')">All programs</button>
                    @foreach($programs as $prog)
                        @if((string) $prog->college_id === (string) $courseListCollegeId)
                            <button
                                type="button"
                                class="st-college-chip {{ (string) $courseListProgramId === (string) $prog->id ? 'is-active' : '' }}"
                                title="{{ $prog->program_name }}"
                                wire:click="setCourseListProgram('{{ $prog->id }}')"
                            >{{ $prog->program_code ?: $prog->program_name }}</button>
                        @endif
                    @endforeach
                </div>
            @endif
            @if($schoolYears->isNotEmpty() && \Illuminate\Support\Facades\Schema::hasColumn('dcs_program_courses', 'school_year_id'))
                <div class="st-college-filters st-sy-filters" role="group" aria-label="Filter courses by school year">
                    <button type="button" class="st-college-chip {{ $courseListSchoolYearId === '' ? 'is-active' : '' }}" wire:click="setCourseListSchoolYear('')">All school years</button>
                    @foreach($schoolYears as $syChip)
                        <button
                            type="button"
                            class="st-college-chip {{ (string) $courseListSchoolYearId === (string) $syChip->id ? 'is-active' : '' }}"
                            wire:click="setCourseListSchoolYear('{{ $syChip->id }}')"
                        ><i class="fa-regular fa-calendar" aria-hidden="true" style="margin-right:4px;font-size:0.72rem;opacity:0.8;"></i>{{ $syChip->school_year }}</button>
                    @endforeach
                </div>
            @endif
        </div>
        {{-- Epoch remounts the table after save so year-group row morphing cannot blank the list.
             No wire:ignore so Livewire can bind row checkboxes for multi-select. --}}
        @php
            $showSchoolYearCol = \Illuminate\Support\Facades\Schema::hasColumn('dcs_program_courses', 'school_year_id')
                && $programCourses->contains(fn ($c) => ! empty($c->school_year_id));
            $courseTableColspan = 7 + ($showSchoolYearCol ? 1 : 0);
            $visibleCourseIds = $programCourses->pluck('id')->map(fn ($id) => (int) $id)->all();
            $selectedInts = array_map('intval', $selectedCourseIds);
            $allVisibleSelected = $visibleCourseIds !== []
                && count(array_diff($visibleCourseIds, $selectedInts)) === 0;
        @endphp
        <div class="table-wrap" wire:key="course-names-{{ $courseListEpoch }}-{{ $courseListCollegeId }}-{{ $courseListProgramId }}-{{ $courseListSchoolYearId }}">
            <table class="settings-table">
                <thead>
                    <tr>
                        <th style="width:40px;">
                            <input
                                type="checkbox"
                                title="Select all"
                                wire:click.prevent="toggleSelectAllCourses"
                                @checked($allVisibleSelected)
                                @disabled($programCourses->isEmpty())
                            >
                        </th>
                        <th>College</th>
                        <th>Program</th>
                        @if($showSchoolYearCol)<th>School Year</th>@endif
                        <th>Year Level</th>
                        <th>Course Code</th>
                        <th>Course Name</th>
                        <th style="width:140px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @if($programCourses->isEmpty())
                        <tr wire:key="course-names-empty"><td colspan="{{ $courseTableColspan }}" class="empty-cell">No courses yet.</td></tr>
                    @else
                    @php
                        $knownYears = \App\Helpers\CourseTypeRules::allYearLevels();
                        $knownTypes = \App\Helpers\SyllabiMonitoringHelper::COURSE_TYPES;
                        $typeOrder = array_flip($knownTypes);
                        $coursesByYear = [];
                        foreach ($knownYears as $yearKey) {
                            $coursesByYear[$yearKey] = collect();
                        }
                        $coursesByYear[''] = collect();
                        foreach ($programCourses as $course) {
                            $yearKey = trim((string) ($course->year_level ?? ''));
                            if (! array_key_exists($yearKey, $coursesByYear)) {
                                $yearKey = '';
                            }
                            $coursesByYear[$yearKey]->push($course);
                        }
                    @endphp
                    @foreach($coursesByYear as $yearKey => $yearCourses)
                        @if($yearCourses->isEmpty())
                            @continue
                        @endif
                        @php
                            $yearLabel = $yearKey !== '' ? $yearKey : 'No year level';
                            $yearCount = $yearCourses->count();
                            $yearKeySlug = $yearKey !== '' ? \Illuminate\Support\Str::slug($yearKey) : 'none';
                        @endphp
                        <tr class="st-year-header" wire:key="year-header-{{ $yearKeySlug }}">
                            <td colspan="{{ $courseTableColspan }}">
                                <span>Year Level · {{ $yearLabel }}</span>
                                <span class="st-year-count">{{ $yearCount }} {{ $yearCount === 1 ? 'course' : 'courses' }}</span>
                            </td>
                        </tr>
                        @php
                            // Preserve query order (semester_id) via first-seen group keys.
                            $coursesBySem = $yearCourses->groupBy(fn ($c) => trim((string) ($c->semester_name ?? '')));
                        @endphp
                        @foreach($coursesBySem as $semKey => $semCourses)
                            @php
                                $semLabel = $semKey !== '' ? $semKey : 'No semester';
                                $semCount = $semCourses->count();
                                $semKeySlug = $semKey !== '' ? \Illuminate\Support\Str::slug($semKey) : 'none';
                            @endphp
                            <tr class="st-sem-header" wire:key="sem-header-{{ $yearKeySlug }}-{{ $semKeySlug }}">
                                <td colspan="{{ $courseTableColspan }}">
                                    <span>Semester · {{ $semLabel }}</span>
                                    <span class="st-year-count">{{ $semCount }} {{ $semCount === 1 ? 'course' : 'courses' }}</span>
                                </td>
                            </tr>
                            @php
                                $coursesByType = $semCourses->groupBy(fn ($c) => trim((string) ($c->course_type ?? '')));
                                $coursesByType = $coursesByType->sortBy(fn ($rows, $typeKey) => $typeOrder[$typeKey] ?? 99);
                            @endphp
                            @foreach($coursesByType as $typeKey => $typeCourses)
                                @php
                                    $typeLabel = match ($typeKey) {
                                        'Major' => 'Major Courses',
                                        'NSTP' => 'NSTP Courses',
                                        '' => 'No course type',
                                        default => $typeKey,
                                    };
                                    $typeCourses = $typeCourses->sortBy([
                                        fn ($c) => trim((string) ($c->course_code ?? '')) === '' ? 1 : 0,
                                        fn ($c) => (string) ($c->course_code ?? ''),
                                        fn ($c) => (string) ($c->course_name ?? ''),
                                    ])->values();
                                    $typeCount = $typeCourses->count();
                                    $typeKeySlug = $typeKey !== '' ? \Illuminate\Support\Str::slug($typeKey) : 'none';
                                @endphp
                                <tr class="st-type-header" wire:key="type-header-{{ $yearKeySlug }}-{{ $semKeySlug }}-{{ $typeKeySlug }}">
                                    <td colspan="{{ $courseTableColspan }}">
                                        <span>{{ $typeLabel }}</span>
                                        <span class="st-year-count">{{ $typeCount }} {{ $typeCount === 1 ? 'course' : 'courses' }}</span>
                                    </td>
                                </tr>
                                @foreach($typeCourses as $course)
                                    <tr
                                        wire:key="pc-{{ $course->id }}"
                                        class="st-course-data {{ in_array((int) $course->id, $selectedInts, true) ? 'is-selected' : '' }}"
                                        data-id="{{ $course->id }}"
                                        @click="if (!$event.target.closest('button, a, input, select, textarea, label')) { const cb = $el.querySelector('input[type=checkbox]'); if (cb) cb.click(); }"
                                    >
                                        <td data-label="Select">
                                            <input type="checkbox" value="{{ $course->id }}" wire:model.live="selectedCourseIds">
                                        </td>
                                        <td data-label="College">{{ $course->college_name ?? '—' }}</td>
                                        <td data-label="Program">{{ $course->program_name ?? '—' }}</td>
                                        @if($showSchoolYearCol)
                                            <td data-label="School Year">{{ $course->school_year ?? '—' }}</td>
                                        @endif
                                        <td data-label="Year Level">{{ $course->year_level ?? '—' }}</td>
                                        <td data-label="Code">{{ $course->course_code ?: '—' }}</td>
                                        <td data-label="Course Name">{{ $course->course_name }}</td>
                                        <td>
                                            <div class="row-actions">
                                                <button type="button" class="icon-btn" title="Edit" wire:click="openProgramCourse({{ $course->id }})"><i class="fa-solid fa-pen"></i></button>
                                                @if(!empty($canSoftDelete))
                                                <button type="button" class="icon-btn icon-btn-danger" title="Delete" wire:click="confirmDelete('programCourse', {{ $course->id }}, 'Delete Course', 'This course will be moved to the Admin Console Recycle Bin.')"><i class="fa-solid fa-trash"></i></button>
                                                @endif
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            @endforeach
                        @endforeach
                    @endforeach
                    @endif
                </tbody>
            </table>
        </div>
        </div>
        </div>
    </section>
</main>

{{-- Instant Alpine shell while Livewire loads the real modal (one overlay at a time). --}}
<div
    class="overlay"
    id="settingsOverlayLoading"
    x-show="isModalOpen && isModalLoading"
    x-cloak
    x-on:click.self="dismiss()"
    style="display: none;"
>
    <div class="modal modal--college" x-on:click.stop>
        <div class="st-modal st-modal-loading">
            <div class="st-modal-top">
                <div class="st-modal-icon"><i class="fa-solid fa-pen-to-square"></i></div>
                <button type="button" class="st-modal-close" x-on:click="dismiss()"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div class="st-modal-title">Please wait</div>
            <p class="st-faculty-hint" style="margin:0;">Loading form…</p>
        </div>
    </div>
</div>

@if($modalKind !== '')
<div
    class="overlay"
    id="settingsOverlay"
    x-show="isModalOpen"
    x-cloak
    x-on:click.self="dismiss()"
    style="display: none;"
>
    <div class="modal{{ $modalKind === 'college' ? ' modal--college' : '' }}{{ $modalKind === 'faculty' ? ' modal--faculty' : '' }}{{ ($modalKind === 'docType' && ! $editingId && ! $parentId) ? ' modal--doc-type' : '' }}{{ in_array($modalKind, ['programCourse', 'programCoursesBulk', 'programCoursesCopySy', 'facultiesBulk'], true) ? ' modal--courses' : '' }}{{ $modalKind === 'programCoursesBulk' ? ' modal--courses-bulk' : '' }}{{ $modalKind === 'programCoursesCopySy' ? ' modal--courses-copy' : '' }}" id="settingsModalBox" x-on:click.stop>
        @if(str_ends_with($modalKind, ':delete'))
            <div class="st-modal delete-modal">
                <div class="st-modal-top">
                    <div class="st-modal-icon"><i class="fa-solid fa-triangle-exclamation"></i></div>
                    <button type="button" class="st-modal-close" x-on:click="dismiss()"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <div class="delete-title">{{ $deleteTitle }}</div>
                <div class="delete-message">{{ $deleteMessage }}</div>
                @if(! empty($deletePreviewItems))
                    <div class="delete-preview-wrap">
                        <div class="delete-preview-label">
                            @php $isFacDel = str_starts_with($modalKind, 'faculties'); @endphp
                            {{ count($deletePreviewItems) === 1 ? ($isFacDel ? 'Faculty to delete' : 'Course to delete') : (($isFacDel ? 'Faculty to delete' : 'Courses to delete') . ' (' . count($deletePreviewItems) . ')') }}
                        </div>
                        <ul class="delete-preview-list">
                            @foreach($deletePreviewItems as $previewItem)
                                <li>{{ $previewItem }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                <div class="st-actions-row">
                    <button type="button" class="st-btn st-btn-ghost" x-on:click="dismiss()">Cancel</button>
                    <button type="button" class="st-btn st-btn-danger" wire:click="destroy" wire:loading.attr="disabled">
                        <i class="fa-solid fa-trash"></i> Delete
                    </button>
                </div>
            </div>
        @elseif($modalKind === 'signatory:replace')
            <div class="st-modal confirm-modal">
                <div class="st-modal-top">
                    <div class="st-modal-icon"><i class="fa-solid fa-floppy-disk"></i></div>
                    <button type="button" class="st-modal-close" x-on:click="dismiss()"><i class="fa-solid fa-xmark"></i></button>
                </div>
                <div class="confirm-title">{{ $deleteTitle }}</div>
                <div class="confirm-message">{{ $deleteMessage }}</div>
                <div class="st-actions-row">
                    <button type="button" class="st-btn st-btn-ghost" x-on:click="dismiss()">Cancel</button>
                    <button type="button" class="st-btn st-btn-primary" wire:click="saveSignatoryTemplate" wire:loading.attr="disabled" wire:target="saveSignatoryTemplate">
                        <span wire:loading.remove wire:target="saveSignatoryTemplate"><i class="fa-solid fa-check"></i> OK</span>
                        <span wire:loading wire:target="saveSignatoryTemplate">Saving…</span>
                    </button>
                </div>
            </div>
        @else
            <form class="st-modal{{ $modalKind === 'faculty' ? ' st-modal--faculty' : ($modalKind === 'facultiesBulk' ? ' st-modal--wide' : '') }}" wire:submit.prevent="{{ str_starts_with($modalKind, 'import') ? 'runCsvImport' : 'save' }}">
                <div class="st-modal-top">
                    <div class="st-modal-heading">
                        <div class="st-modal-icon"><i class="fa-solid {{ $modalKind === 'faculty' ? 'fa-chalkboard-user' : ($modalKind === 'programCoursesCopySy' ? 'fa-copy' : (str_starts_with($modalKind, 'import') ? 'fa-file-csv' : 'fa-pen-to-square')) }}"></i></div>
                        <div class="st-modal-title">
                            @if($modalKind === 'docType') {{ $editingId ? 'Edit Document Type' : ($parentId ? 'Add Sub-type' : 'Add Document Type') }}
                            @elseif($modalKind === 'originator') {{ $editingId ? 'Edit Originator' : 'Add Originator' }}
                            @elseif($modalKind === 'faculty') {{ $editingId ? 'Edit Faculty' : 'Add Faculty' }}
                            @elseif($modalKind === 'facultiesBulk') Edit Selected Faculty ({{ count($bulkFacultyRows) }})
                            @elseif($modalKind === 'importOriginators') Import Originators (CSV)
                            @elseif($modalKind === 'importFaculties') Import Faculties (CSV)
                            @elseif($modalKind === 'college') {{ $editingId ? 'Edit College' : 'Add College' }}
                            @elseif($modalKind === 'program') {{ $editingId ? 'Edit Program' : 'Add Program' }}
                            @elseif($modalKind === 'semester') {{ $editingId ? 'Edit Semester' : 'Add Semester' }}
                            @elseif($modalKind === 'yearLevel') {{ $yearLevelOriginal !== '' ? 'Edit Year Level' : 'Add Year Level' }}
                            @elseif($modalKind === 'schoolYear') {{ $editingId ? 'Edit School Year' : 'Add School Year' }}
                            @elseif($modalKind === 'programCourse') {{ $editingId ? 'Edit Course' : 'Add Courses' }}
                            @elseif($modalKind === 'programCoursesBulk') Edit courses by program
                            @elseif($modalKind === 'programCoursesCopySy') {{ $copySelectedOnly ? 'Copy Selected Courses to School Year' : 'Copy Courses to School Year' }}
                            @endif
                        </div>
                    </div>
                    <button type="button" class="st-modal-close" x-on:click="dismiss()" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
                </div>

                @if($modalKind === 'importOriginators' || $modalKind === 'importFaculties')
                    @if($modalKind === 'importFaculties')
                        <div class="st-field">
                            <label class="st-label">Target College</label>
                            <select class="st-input @error('importFacultyCollegeId') error @enderror" wire:model.live="importFacultyCollegeId">
                                <option value="">Use college column in CSV (faculty_name, college_name)</option>
                                @foreach($colleges as $col)
                                    <option value="{{ $col->id }}">{{ $col->college_code ? $col->college_code . ' — ' : '' }}{{ $col->college_name }}</option>
                                @endforeach
                            </select>
                            @error('importFacultyCollegeId') <div class="field-error">{{ $message }}</div> @enderror
                        </div>
                    @endif
                    <p class="csv-help">
                        @if($modalKind === 'importOriginators')
                            One originator name per line. Optional header: <code>originator_name</code>
                        @elseif($importFacultyCollegeId !== '')
                            One faculty name per line (no college column needed). Optional header: <code>faculty_name</code>
                        @else
                            Pick a target college above for a names-only CSV, or upload 2 columns: <code>faculty_name,college_name</code>. Optional header row is fine.
                        @endif
                    </p>
                    <div class="st-field">
                        <label class="st-label">CSV File</label>
                        <input type="file" class="st-input @error('csvFile') error @enderror" wire:model="csvFile" accept=".csv,text/csv">
                        @error('csvFile') <div class="field-error csv-error">{{ $message }}</div> @enderror
                        <div wire:loading wire:target="csvFile" class="st-faculty-hint">Uploading…</div>
                    </div>
                @elseif($modalKind === 'facultiesBulk')
                    <p class="st-faculty-hint" style="margin-top:0;">Edit faculty names and college assignments for all selected records in one save.</p>
                    @if($colleges->isNotEmpty())
                        <div class="st-bulk-fac-quick">
                            <span class="st-label" style="margin:0;">Quick-assign colleges to all selected:</span>
                            <div class="st-bulk-fac-chips">
                                @foreach($colleges as $col)
                                    <label class="st-bulk-fac-chip">
                                        <input type="checkbox" value="{{ $col->id }}" wire:model="bulkFacultyAssignColleges">
                                        <span>{{ $col->college_code ?: $col->college_name }}</span>
                                    </label>
                                @endforeach
                            </div>
                            <div class="st-bulk-fac-quick-btns">
                                <button type="button" class="st-btn st-btn-ghost" wire:click="applyBulkFacultyColleges('add')">Add to all</button>
                                <button type="button" class="st-btn st-btn-ghost" wire:click="applyBulkFacultyColleges('replace')">Replace all</button>
                            </div>
                        </div>
                    @endif
                    <div class="st-bulk-table-wrap">
                        <table class="st-bulk-table">
                            <thead>
                                <tr>
                                    <th style="width:40%;">Faculty Name</th>
                                    <th>Colleges</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($bulkFacultyRows as $idx => $fRow)
                                    <tr wire:key="bulk-fac-{{ $fRow['id'] }}-{{ $idx }}">
                                        <td>
                                            <input type="text" class="st-input @error('bulkFacultyRows.'.$idx.'.name') error @enderror" wire:model="bulkFacultyRows.{{ $idx }}.name">
                                            @error('bulkFacultyRows.'.$idx.'.name') <div class="field-error">{{ $message }}</div> @enderror
                                        </td>
                                        <td>
                                            <div class="st-bulk-fac-chips">
                                                @foreach($colleges as $col)
                                                    <label class="st-bulk-fac-chip">
                                                        <input type="checkbox" value="{{ $col->id }}" wire:model="bulkFacultyRows.{{ $idx }}.college_ids">
                                                        <span>{{ $col->college_code ?: $col->college_name }}</span>
                                                    </label>
                                                @endforeach
                                            </div>
                                            @error('bulkFacultyRows.'.$idx.'.college_ids') <div class="field-error">{{ $message }}</div> @enderror
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @elseif($modalKind === 'docType')
                    <div class="st-field">
                        <label class="st-label" for="stDocTypeName">{{ $parentId ? 'Sub-type name' : 'Document type name' }}</label>
                        <input
                            id="stDocTypeName"
                            type="text"
                            class="st-input @error('docTypeName') error @enderror"
                            wire:model="docTypeName"
                            placeholder="{{ $parentId ? 'e.g. Memo, Circular' : 'e.g. Internal, Syllabi' }}"
                        >
                        @error('docTypeName') <div class="field-error">{{ $message }}</div> @enderror
                    </div>
                    @if(! $editingId && ! $parentId)
                        <div class="st-college-program-block">
                            <div class="st-college-program-title">Sub-types <span class="st-optional">optional</span></div>
                            <p class="st-faculty-hint" style="margin-top:0;">Add one or more sub-types for this document type now, or leave blank and add them later from the list.</p>
                            <div class="st-course-rows st-doc-type-sub-rows">
                                <div class="st-course-row st-course-row-head st-doc-type-sub-head">
                                    <span>Sub-type name</span>
                                    <span></span>
                                </div>
                                @foreach($docTypeSubRows as $i => $row)
                                    <div class="st-course-row st-doc-type-sub-row" wire:key="doc-type-sub-row-{{ $i }}">
                                        <div>
                                            <input
                                                type="text"
                                                class="st-input @error('docTypeSubRows.'.$i.'.name') error @enderror"
                                                wire:model="docTypeSubRows.{{ $i }}.name"
                                                placeholder="e.g. Memo, Circular"
                                                wire:keydown.enter.prevent="addDocTypeSubRow"
                                            >
                                            @error('docTypeSubRows.'.$i.'.name') <div class="field-error">{{ $message }}</div> @enderror
                                        </div>
                                        <button
                                            type="button"
                                            class="icon-btn icon-btn-danger"
                                            title="Remove row"
                                            wire:click="removeDocTypeSubRow({{ $i }})"
                                            @disabled(count($docTypeSubRows) <= 1)
                                        >
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </div>
                                @endforeach
                            </div>
                            <button type="button" class="st-add-row-btn" wire:click="addDocTypeSubRow">
                                <i class="fa-solid fa-plus"></i> Add another sub-type
                            </button>
                            @error('docTypeSubRows') <div class="field-error">{{ $message }}</div> @enderror
                        </div>
                    @endif
                @elseif($modalKind === 'originator')
                    <div class="st-field">
                        <label class="st-label">Originator Name</label>
                        <input type="text" class="st-input @error('originatorName') error @enderror" wire:model="originatorName">
                        @error('originatorName') <div class="field-error">{{ $message }}</div> @enderror
                    </div>
                @elseif($modalKind === 'faculty')
                    <div class="st-field">
                        <label class="st-label" for="stFacultyName">Faculty name</label>
                        <input
                            id="stFacultyName"
                            type="text"
                            class="st-input @error('facultyName') error @enderror"
                            wire:model="facultyName"
                            placeholder="e.g. Juan Dela Cruz"
                            autocomplete="name"
                        >
                        @error('facultyName') <div class="field-error">{{ $message }}</div> @enderror
                    </div>
                    <div class="st-field st-field-colleges" x-data="{ q: '' }">
                        <div class="st-label-row">
                            <label class="st-label" style="margin-bottom:0;">Colleges</label>
                            @if($colleges->isNotEmpty())
                                <span class="st-faculty-count">{{ count($facultyCollegeIds) }} selected</span>
                            @endif
                        </div>
                        @if($colleges->isNotEmpty())
                            <div class="st-faculty-search">
                                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                                <input
                                    type="search"
                                    class="st-input"
                                    placeholder="Filter colleges…"
                                    x-model="q"
                                    @keydown.enter.prevent
                                    aria-label="Filter colleges"
                                >
                            </div>
                        @endif
                        <div class="st-faculty-picks @error('facultyCollegeIds') error @enderror" role="group" aria-label="Colleges">
                            @forelse($colleges as $college)
                                @php
                                    $collegeLabel = trim((string) $college->college_name);
                                    $collegeCode = trim((string) ($college->college_code ?? ''));
                                    $filterKey = mb_strtolower(trim($collegeLabel.' '.$collegeCode));
                                @endphp
                                <label
                                    class="st-faculty-pick"
                                    data-label="{{ $filterKey }}"
                                    x-show="!q.trim() || ($el.dataset.label || '').includes(q.trim().toLowerCase())"
                                >
                                    <input
                                        type="checkbox"
                                        value="{{ $college->id }}"
                                        wire:model.live="facultyCollegeIds"
                                    >
                                    <span class="st-faculty-pick-body">
                                        <span class="st-faculty-pick-name">{{ $collegeLabel !== '' ? $collegeLabel : 'Untitled college' }}</span>
                                        @if($collegeCode !== '')
                                            <span class="st-faculty-pick-code">{{ $collegeCode }}</span>
                                        @endif
                                    </span>
                                </label>
                            @empty
                                <p class="st-faculty-empty">Add colleges first, then assign this instructor.</p>
                            @endforelse
                        </div>
                        @error('facultyCollegeIds') <div class="field-error">{{ $message }}</div> @enderror
                        @error('facultyCollegeIds.*') <div class="field-error">{{ $message }}</div> @enderror
                        <p class="st-faculty-hint">Select every college where this instructor teaches (for example CAS for GE and CCS for a major course).</p>
                    </div>
                @elseif($modalKind === 'college')
                    <div class="st-field">
                        <label class="st-label">Office <span class="st-optional">optional</span></label>
                        <select class="st-input @error('officeId') error @enderror" wire:model.live="officeId">
                            <option value="">— None — not a college office</option>
                            @foreach($collegeOffices as $office)
                                <option value="{{ $office->id }}">{{ $office->office_code ? $office->office_code . ' — ' : '' }}{{ $office->office_name }}</option>
                            @endforeach
                        </select>
                        @error('officeId') <div class="field-error">{{ $message }}</div> @enderror
                        <p class="st-faculty-hint">Leave this blank for offices that are not colleges (Cashier, ICTU, RFIU, and similar). Pick an office only for college units such as CCS or CEA.</p>
                    </div>
                    <div class="st-field">
                        <label class="st-label">College Name</label>
                        <input type="text" class="st-input @error('collegeName') error @enderror" wire:model="collegeName">
                        @error('collegeName') <div class="field-error">{{ $message }}</div> @enderror
                    </div>
                    @if(! $editingId)
                        <div class="st-college-program-block">
                            <div class="st-college-program-title">Programs <span class="st-optional">optional</span></div>
                            <p class="st-faculty-hint" style="margin-top:0;">Add one or more programs for this college now, or leave blank and add them later from the list.</p>
                            <div class="st-course-rows st-college-program-rows">
                                <div class="st-course-row st-course-row-head">
                                    <span>Code</span>
                                    <span>Program name</span>
                                    <span></span>
                                </div>
                                @foreach($collegeProgramRows as $i => $row)
                                    <div class="st-course-row" wire:key="college-program-row-{{ $i }}">
                                        <div>
                                            <input
                                                type="text"
                                                class="st-input @error('collegeProgramRows.'.$i.'.code') error @enderror"
                                                wire:model="collegeProgramRows.{{ $i }}.code"
                                                placeholder="e.g. BSCS"
                                            >
                                            @error('collegeProgramRows.'.$i.'.code') <div class="field-error">{{ $message }}</div> @enderror
                                        </div>
                                        <div>
                                            <input
                                                type="text"
                                                class="st-input @error('collegeProgramRows.'.$i.'.name') error @enderror"
                                                wire:model="collegeProgramRows.{{ $i }}.name"
                                                placeholder="e.g. Bachelor of Science in Computer Science"
                                                wire:keydown.enter.prevent="addCollegeProgramRow"
                                            >
                                            @error('collegeProgramRows.'.$i.'.name') <div class="field-error">{{ $message }}</div> @enderror
                                        </div>
                                        <button
                                            type="button"
                                            class="icon-btn icon-btn-danger"
                                            title="Remove row"
                                            wire:click="removeCollegeProgramRow({{ $i }})"
                                            @disabled(count($collegeProgramRows) <= 1)
                                        >
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </div>
                                @endforeach
                            </div>
                            <button type="button" class="st-add-row-btn" wire:click="addCollegeProgramRow">
                                <i class="fa-solid fa-plus"></i> Add another program
                            </button>
                            @error('collegeProgramRows') <div class="field-error">{{ $message }}</div> @enderror
                        </div>
                    @endif
                @elseif($modalKind === 'program')
                    @php
                        $programCollegeLocked = $collegeId !== '' && $collegeDetailId && (int) $collegeId === (int) $collegeDetailId;
                        $programCollegeName = $programCollegeLocked
                            ? (string) optional($colleges->firstWhere('id', (int) $collegeId))->college_name
                            : '';
                    @endphp
                    <div class="st-field">
                        <label class="st-label">College</label>
                        @if($programCollegeLocked && $programCollegeName !== '')
                            <div class="st-input st-input-readonly">{{ $programCollegeName }}</div>
                        @else
                            <select class="st-input @error('collegeId') error @enderror" wire:model="collegeId">
                                <option value="" disabled @selected($collegeId === '')>Select college</option>
                                @foreach($colleges as $college)
                                    <option value="{{ $college->id }}">{{ $college->college_name }}</option>
                                @endforeach
                            </select>
                        @endif
                        @error('collegeId') <div class="field-error">{{ $message }}</div> @enderror
                    </div>
                    <div class="st-field">
                        <label class="st-label">Program Name</label>
                        <input type="text" class="st-input @error('programName') error @enderror" wire:model="programName">
                        @error('programName') <div class="field-error">{{ $message }}</div> @enderror
                    </div>
                    <div class="st-field">
                        <label class="st-label">Code</label>
                        <input type="text" class="st-input @error('programCode') error @enderror" wire:model="programCode">
                        @error('programCode') <div class="field-error">{{ $message }}</div> @enderror
                    </div>
                @elseif($modalKind === 'semester')
                    <div class="st-field">
                        <label class="st-label">Semester Name</label>
                        <input type="text" class="st-input @error('semesterName') error @enderror" wire:model="semesterName">
                        @error('semesterName') <div class="field-error">{{ $message }}</div> @enderror
                    </div>
                @elseif($modalKind === 'yearLevel')
                    <div class="st-field">
                        <label class="st-label">Year Level</label>
                        <input type="text" class="st-input @error('yearLevelName') error @enderror" wire:model="yearLevelName" placeholder="e.g. 5th Year">
                        @error('yearLevelName') <div class="field-error">{{ $message }}</div> @enderror
                    </div>
                    <div class="st-field">
                        <label class="st-label">Assign To</label>
                        <select class="st-input" wire:model.live="yearLevelScope">
                            <option value="all">Default (All Colleges)</option>
                            <option value="college">By College</option>
                            <option value="program">By Program</option>
                        </select>
                    </div>
                    @if($yearLevelScope === 'college' || $yearLevelScope === 'program')
                        <div class="st-field">
                            <label class="st-label">College</label>
                            <select class="st-input @error('yearLevelCollegeId') error @enderror" wire:model.live="yearLevelCollegeId">
                                <option value="">Select college{{ $yearLevelScope === 'program' ? ' (optional filter)' : '' }}</option>
                                @foreach($colleges as $col)
                                    <option value="{{ $col->id }}">{{ $col->college_code ? $col->college_code . ' — ' : '' }}{{ $col->college_name }}</option>
                                @endforeach
                            </select>
                            @error('yearLevelCollegeId') <div class="field-error">{{ $message }}</div> @enderror
                        </div>
                    @endif
                    @if($yearLevelScope === 'program')
                        <div class="st-field">
                            <label class="st-label">Program</label>
                            <select class="st-input @error('yearLevelProgramId') error @enderror" wire:model="yearLevelProgramId">
                                <option value="">Select program</option>
                                @foreach($programs as $prog)
                                    @if($yearLevelCollegeId === '' || (string) $prog->college_id === (string) $yearLevelCollegeId)
                                        <option value="{{ $prog->id }}">{{ $prog->program_code ? $prog->program_code . ' — ' : '' }}{{ $prog->program_name }}</option>
                                    @endif
                                @endforeach
                            </select>
                            @error('yearLevelProgramId') <div class="field-error">{{ $message }}</div> @enderror
                        </div>
                    @endif
                @elseif($modalKind === 'schoolYear')
                    <div class="st-field">
                        <label class="st-label">School Year</label>
                        <input type="text" class="st-input @error('schoolYear') error @enderror" wire:model="schoolYear" placeholder="e.g. 2025-2026">
                        @error('schoolYear') <div class="field-error">{{ $message }}</div> @enderror
                    </div>
                @elseif($modalKind === 'programCourse')
                    @php
                        $programOptions = $programs;
                        $semesterOptions = $semesters;
                        $selectedProgId = $programId !== '' ? (int) $programId : null;
                        $selectedColId = $selectedProgId
                            ? ((int) ($programs->firstWhere('id', $selectedProgId)?->college_id ?? 0) ?: null)
                            : null;
                        $yearLevelOptions = \App\Helpers\CourseTypeRules::allowedYearLevelsForScope(
                            $courseType !== '' ? $courseType : 'Major',
                            $selectedColId,
                            $selectedProgId
                        );
                        $hasCourseSchoolYear = \Illuminate\Support\Facades\Schema::hasColumn('dcs_program_courses', 'school_year_id');
                        // Keep the current program/semester selectable even if it was soft-filtered out of the catalog.
                        if ($editingId && $programId !== '' && ! $programOptions->contains(fn ($p) => (string) $p->id === (string) $programId)) {
                            $orphanProgram = \Illuminate\Support\Facades\DB::table('dcs_programs as p')
                                ->leftJoin('dcs_colleges as c', 'c.id', '=', 'p.college_id')
                                ->where('p.id', (int) $programId)
                                ->first(['p.id', 'p.program_name', 'p.program_code', 'p.college_id', 'c.college_name']);
                            if ($orphanProgram) {
                                $programOptions = $programOptions->prepend($orphanProgram)->values();
                            }
                        }
                        if ($editingId && $semesterId !== '' && ! $semesterOptions->contains(fn ($s) => (string) $s->id === (string) $semesterId)) {
                            $orphanSemester = \Illuminate\Support\Facades\DB::table('dcs_semesters')
                                ->where('id', (int) $semesterId)
                                ->first(['id', 'semester_name']);
                            if ($orphanSemester) {
                                $semesterOptions = $semesterOptions->prepend($orphanSemester)->values();
                            }
                        }
                    @endphp
                    <div class="st-field">
                        <label class="st-label">College / Program</label>
                        <select class="st-input @error('programId') error @enderror" wire:model.live="programId">
                            <option value="" disabled @selected($programId === '')>Select college / program</option>
                            @foreach($colleges as $college)
                                @php
                                    $collegePrograms = $programOptions
                                        ->filter(fn ($p) => (string) ($p->college_id ?? '') === (string) $college->id)
                                        ->values();
                                @endphp
                                @if($collegePrograms->isNotEmpty())
                                    <optgroup label="{{ $college->college_name }}">
                                        @foreach($collegePrograms as $prog)
                                            <option value="{{ $prog->id }}">{{ $prog->program_name }}{{ $prog->program_code ? ' (' . $prog->program_code . ')' : '' }}</option>
                                        @endforeach
                                    </optgroup>
                                @endif
                            @endforeach
                            @php
                                $collegeIds = $colleges->map(fn ($c) => (string) $c->id)->all();
                                $orphanPrograms = $programOptions->filter(
                                    fn ($p) => ! in_array((string) ($p->college_id ?? ''), $collegeIds, true)
                                );
                            @endphp
                            @if($orphanPrograms->isNotEmpty())
                                <optgroup label="Other">
                                    @foreach($orphanPrograms as $prog)
                                        <option value="{{ $prog->id }}">{{ $prog->college_name ?? '—' }} — {{ $prog->program_name }}</option>
                                    @endforeach
                                </optgroup>
                            @endif
                        </select>
                        @error('programId') <div class="field-error">{{ $message }}</div> @enderror
                        @if($programChangeWarning !== '')
                            <div class="st-program-warn" role="alert">
                                <div class="st-program-warn-msg">
                                    <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                                    <span>{{ $programChangeWarning }}</span>
                                </div>
                                <div class="st-program-warn-actions">
                                    <button type="button" class="st-btn st-btn-danger" wire:click="confirmProgramChange">Switch &amp; clear courses</button>
                                    <button type="button" class="st-btn st-btn-ghost" wire:click="cancelProgramChange">Cancel</button>
                                </div>
                            </div>
                        @endif
                    </div>
                    @if($hasCourseSchoolYear)
                    <div class="st-field">
                        <label class="st-label">School Year</label>
                        <select class="st-input @error('courseSchoolYearId') error @enderror" wire:model="courseSchoolYearId">
                            <option value="" disabled @selected($courseSchoolYearId === '')>Select school year</option>
                            @foreach($schoolYears as $sy)
                                <option value="{{ $sy->id }}">{{ $sy->school_year }}</option>
                            @endforeach
                        </select>
                        @error('courseSchoolYearId') <div class="field-error">{{ $message }}</div> @enderror
                    </div>
                    @endif
                    <div class="st-field">
                        <label class="st-label">Semester</label>
                        <select class="st-input @error('semesterId') error @enderror" wire:model="semesterId">
                            <option value="" disabled @selected($semesterId === '')>Select semester</option>
                            @foreach($semesterOptions as $sem)
                                <option value="{{ $sem->id }}">{{ $sem->semester_name }}</option>
                            @endforeach
                        </select>
                        @error('semesterId') <div class="field-error">{{ $message }}</div> @enderror
                    </div>

                    @if($editingId)
                        <div class="st-field">
                            <label class="st-label">Course Type</label>
                            <select class="st-input @error('courseType') error @enderror" wire:model.live="courseType">
                                <option value="" disabled @selected($courseType === '')>Select course type</option>
                                <option value="GE Courses">GE Courses</option>
                                <option value="PE Courses">PE Courses</option>
                                <option value="NSTP">NSTP</option>
                                <option value="Major">Major</option>
                            </select>
                            @error('courseType') <div class="field-error">{{ $message }}</div> @enderror
                        </div>
                        <div class="st-field">
                            <label class="st-label">Year Level</label>
                            <select class="st-input @error('courseYearLevel') error @enderror" wire:model="courseYearLevel">
                                <option value="" disabled @selected($courseYearLevel === '')>Select year level</option>
                                @foreach($yearLevelOptions as $yearOpt)
                                    <option value="{{ $yearOpt }}">{{ $yearOpt }}</option>
                                @endforeach
                            </select>
                            @error('courseYearLevel') <div class="field-error">{{ $message }}</div> @enderror
                        </div>
                        <div class="st-field">
                            <label class="st-label">Course Code</label>
                            <input type="text" class="st-input @error('courseCode') error @enderror" wire:model="courseCode" placeholder="e.g. CS 101">
                            @error('courseCode') <div class="field-error">{{ $message }}</div> @enderror
                        </div>
                        <div class="st-field">
                            <label class="st-label">Course Name</label>
                            <input type="text" class="st-input @error('courseName') error @enderror" wire:model="courseName">
                            @error('courseName') <div class="field-error">{{ $message }}</div> @enderror
                        </div>
                    @else
                        <div class="st-field">
                            <label class="st-label">Courses</label>
                            <p class="st-faculty-hint" style="margin-top:0;">Pick college/program{{ $hasCourseSchoolYear ? ', school year' : '' }}, and semester once. Mix GE, PE, NSTP, and Major in the same list — set type and year level on each row.</p>
                            <div class="st-course-rows st-course-rows--mixed">
                                <div class="st-course-row st-course-row--mixed st-course-row-head">
                                    <span>Type</span>
                                    <span>Year</span>
                                    <span>Code</span>
                                    <span>Course name</span>
                                    <span></span>
                                </div>
                                @foreach($courseRows as $i => $row)
                                    @php
                                        $rowType = trim((string) ($row['type'] ?? ''));
                                        $rowYearOptions = \App\Helpers\CourseTypeRules::allowedYearLevelsForScope(
                                            $rowType !== '' ? $rowType : null,
                                            $selectedColId,
                                            $selectedProgId
                                        );
                                    @endphp
                                    <div class="st-course-row st-course-row--mixed" wire:key="course-row-{{ $i }}">
                                        <div>
                                            <select
                                                class="st-input @error('courseRows.'.$i.'.type') error @enderror"
                                                wire:model.live="courseRows.{{ $i }}.type"
                                                @if($i === 0) data-course-first-input @endif
                                            >
                                                <option value="" disabled @selected($rowType === '')>Type</option>
                                                <option value="GE Courses">GE</option>
                                                <option value="PE Courses">PE</option>
                                                <option value="NSTP">NSTP</option>
                                                <option value="Major">Major</option>
                                            </select>
                                            @error('courseRows.'.$i.'.type') <div class="field-error">{{ $message }}</div> @enderror
                                        </div>
                                        <div>
                                            <select
                                                class="st-input @error('courseRows.'.$i.'.year_level') error @enderror"
                                                wire:model="courseRows.{{ $i }}.year_level"
                                                @disabled($rowType === '')
                                            >
                                                <option value="" disabled @selected(trim((string) ($row['year_level'] ?? '')) === '')>Year</option>
                                                @foreach($rowYearOptions as $yearOpt)
                                                    <option value="{{ $yearOpt }}">{{ $yearOpt }}</option>
                                                @endforeach
                                            </select>
                                            @error('courseRows.'.$i.'.year_level') <div class="field-error">{{ $message }}</div> @enderror
                                        </div>
                                        <div>
                                            <input
                                                type="text"
                                                class="st-input @error('courseRows.'.$i.'.code') error @enderror"
                                                wire:model="courseRows.{{ $i }}.code"
                                                placeholder="e.g. CS 101"
                                            >
                                            @error('courseRows.'.$i.'.code') <div class="field-error">{{ $message }}</div> @enderror
                                        </div>
                                        <div>
                                            <input
                                                type="text"
                                                class="st-input @error('courseRows.'.$i.'.name') error @enderror"
                                                wire:model="courseRows.{{ $i }}.name"
                                                placeholder="Course name"
                                                wire:keydown.enter.prevent="addCourseRow"
                                            >
                                            @error('courseRows.'.$i.'.name') <div class="field-error">{{ $message }}</div> @enderror
                                        </div>
                                        <button
                                            type="button"
                                            class="icon-btn icon-btn-danger"
                                            title="Remove row"
                                            wire:click="removeCourseRow({{ $i }})"
                                            @disabled(count($courseRows) <= 1)
                                        >
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </div>
                                @endforeach
                            </div>
                            <button type="button" class="st-add-row-btn" wire:click="addCourseRow">
                                <i class="fa-solid fa-plus"></i> Add another course
                            </button>
                            @error('courseRows') <div class="field-error">{{ $message }}</div> @enderror
                        </div>
                    @endif
                    <p class="st-faculty-hint">Add GE, PE, NSTP, and Major for this program and semester in one save. Faculty is chosen during Syllabi / TOS registration.</p>
                @elseif($modalKind === 'programCoursesBulk')
                    @php
                        $bulkHasSchoolYear = \Illuminate\Support\Facades\Schema::hasColumn('dcs_program_courses', 'school_year_id');
                    @endphp
                    <p class="st-faculty-hint" style="margin-top:0;">Pick a college and program, then set school year, semester, year level, and course type for every course in one save. Use fill blanks if most rows are still empty.</p>
                    <div class="st-bulk-filters">
                        <div class="st-field">
                            <label class="st-label">College</label>
                            <select class="st-input @error('bulkCollegeId') error @enderror" wire:model.live="bulkCollegeId">
                                <option value="" disabled @selected($bulkCollegeId === '')>Select college</option>
                                @foreach($colleges as $college)
                                    <option value="{{ $college->id }}">{{ $college->college_name }}</option>
                                @endforeach
                            </select>
                            @error('bulkCollegeId') <div class="field-error">{{ $message }}</div> @enderror
                        </div>
                        <div class="st-field">
                            <label class="st-label">Program</label>
                            <select class="st-input @error('bulkProgramId') error @enderror" wire:model.live="bulkProgramId" @disabled($bulkCollegeId === '')>
                                <option value="" disabled @selected($bulkProgramId === '')>Select program</option>
                                @foreach($programs as $prog)
                                    @if((string) $prog->college_id === (string) $bulkCollegeId)
                                        <option value="{{ $prog->id }}">{{ $prog->program_name }}{{ $prog->program_code ? ' (' . $prog->program_code . ')' : '' }}</option>
                                    @endif
                                @endforeach
                            </select>
                            @error('bulkProgramId') <div class="field-error">{{ $message }}</div> @enderror
                        </div>
                    </div>
                    @if($bulkRows !== [])
                        @php
                            $bulkColInt = $bulkCollegeId !== '' ? (int) $bulkCollegeId : null;
                            $bulkProgInt = $bulkProgramId !== '' ? (int) $bulkProgramId : null;
                            $bulkScopedYears = \App\Helpers\CourseTypeRules::allowedYearLevelsForScope(null, $bulkColInt, $bulkProgInt);
                        @endphp
                        <div class="st-bulk-apply">
                            @if($bulkHasSchoolYear)
                                <select class="st-input" wire:model="bulkFillSchoolYear">
                                    <option value="" disabled @selected($bulkFillSchoolYear === '')>School year…</option>
                                    @foreach($schoolYears as $sy)
                                        <option value="{{ $sy->id }}">{{ $sy->school_year }}</option>
                                    @endforeach
                                </select>
                            @endif
                            <select class="st-input" wire:model="bulkFillSemester">
                                <option value="" disabled @selected($bulkFillSemester === '')>Semester…</option>
                                @foreach($semesters as $sem)
                                    <option value="{{ $sem->id }}">{{ $sem->semester_name }}</option>
                                @endforeach
                            </select>
                            <select class="st-input" wire:model="bulkFillYear">
                                <option value="" disabled @selected($bulkFillYear === '')>Year level…</option>
                                @foreach($bulkScopedYears as $yl)
                                    <option value="{{ $yl }}">{{ $yl }}</option>
                                @endforeach
                            </select>
                            <select class="st-input" wire:model="bulkFillType">
                                <option value="" disabled @selected($bulkFillType === '')>Course type…</option>
                                <option value="GE Courses">GE Courses</option>
                                <option value="PE Courses">PE Courses</option>
                                <option value="NSTP">NSTP</option>
                                <option value="Major">Major</option>
                            </select>
                            <button type="button" class="st-btn st-btn-ghost" wire:click="applyBulkFill(true)">Fill blanks</button>
                            <button type="button" class="st-btn st-btn-ghost" wire:click="applyBulkFill(false)">Apply to all</button>
                        </div>
                        <div class="st-bulk-table-wrap">
                            @if($errors->has('bulkRows') || $errors->has('bulkCollegeId') || $errors->has('bulkProgramId') || collect($errors->getMessages())->keys()->contains(fn ($k) => str_starts_with((string) $k, 'bulkRows.')))
                                <div class="ofi-alert err" style="margin:0 0 12px;">
                                    Could not save. Fix the highlighted fields below
                                    (school year, year level, course type, code, and name are required on every row).
                                </div>
                            @endif
                            <table class="st-bulk-table">
                                <thead>
                                    <tr>
                                        @if($bulkHasSchoolYear)<th>School Year</th>@endif
                                        <th>Semester</th>
                                        <th>Year Level</th>
                                        <th>Course Type</th>
                                        <th>Code</th>
                                        <th>Course Name</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($bulkRows as $i => $row)
                                        <tr wire:key="bulk-course-{{ $row['id'] }}-{{ $i }}">
                                            @if($bulkHasSchoolYear)
                                            <td data-label="School Year">
                                                <select class="st-input @error('bulkRows.'.$i.'.school_year_id') error @enderror" wire:model.live="bulkRows.{{ $i }}.school_year_id">
                                                    <option value="" disabled @selected(trim((string) ($row['school_year_id'] ?? '')) === '')>School year</option>
                                                    @foreach($schoolYears as $sy)
                                                        <option value="{{ $sy->id }}">{{ $sy->school_year }}</option>
                                                    @endforeach
                                                </select>
                                                @error('bulkRows.'.$i.'.school_year_id') <div class="field-error">{{ $message }}</div> @enderror
                                            </td>
                                            @endif
                                            <td data-label="Semester">
                                                <input type="hidden" wire:model="bulkRows.{{ $i }}.id">
                                                <select class="st-input @error('bulkRows.'.$i.'.semester_id') error @enderror" wire:model.live="bulkRows.{{ $i }}.semester_id">
                                                    <option value="" disabled @selected(trim((string) ($row['semester_id'] ?? '')) === '')>Semester</option>
                                                    @foreach($semesters as $sem)
                                                        <option value="{{ $sem->id }}">{{ $sem->semester_name }}</option>
                                                    @endforeach
                                                </select>
                                                @error('bulkRows.'.$i.'.semester_id') <div class="field-error">{{ $message }}</div> @enderror
                                            </td>
                                            <td data-label="Year Level">
                                                <select class="st-input @error('bulkRows.'.$i.'.year_level') error @enderror" wire:model.live="bulkRows.{{ $i }}.year_level">
                                                    <option value="" disabled @selected(trim((string) ($row['year_level'] ?? '')) === '')>Year</option>
                                                    @foreach($bulkScopedYears as $yl)
                                                        <option value="{{ $yl }}">{{ $yl }}</option>
                                                    @endforeach
                                                </select>
                                                @error('bulkRows.'.$i.'.year_level') <div class="field-error">{{ $message }}</div> @enderror
                                            </td>
                                            <td data-label="Course Type">
                                                <select class="st-input @error('bulkRows.'.$i.'.course_type') error @enderror" wire:model.live="bulkRows.{{ $i }}.course_type">
                                                    <option value="" disabled @selected(trim((string) ($row['course_type'] ?? '')) === '')>Type</option>
                                                    <option value="GE Courses">GE Courses</option>
                                                    <option value="PE Courses">PE Courses</option>
                                                    <option value="NSTP">NSTP</option>
                                                    <option value="Major">Major</option>
                                                </select>
                                                @error('bulkRows.'.$i.'.course_type') <div class="field-error">{{ $message }}</div> @enderror
                                            </td>
                                            <td data-label="Code">
                                                <input type="text" class="st-input @error('bulkRows.'.$i.'.code') error @enderror" wire:model.blur="bulkRows.{{ $i }}.code">
                                                @error('bulkRows.'.$i.'.code') <div class="field-error">{{ $message }}</div> @enderror
                                            </td>
                                            <td data-label="Course Name">
                                                <input type="text" class="st-input @error('bulkRows.'.$i.'.name') error @enderror" wire:model.blur="bulkRows.{{ $i }}.name">
                                                @error('bulkRows.'.$i.'.name') <div class="field-error">{{ $message }}</div> @enderror
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @elseif($bulkProgramId !== '')
                        <p class="st-faculty-hint">No courses for this program yet. Use Add Courses to enter GE, PE, NSTP, and Major for a semester.</p>
                    @endif
                    @error('bulkRows') <div class="field-error">{{ $message }}</div> @enderror
                @elseif($modalKind === 'programCoursesCopySy')
                    @php
                        $copySourceLabel = '';
                        $copySourceStartYear = null;
                        if (! $copySelectedOnly && $copySourceSchoolYearId !== '') {
                            $srcObj = $schoolYears->first(fn ($s) => (string) $s->id === (string) $copySourceSchoolYearId);
                            $copySourceLabel = $srcObj ? trim((string) ($srcObj->school_year ?? '')) : '';
                            $srcRange = \App\Helpers\RegisterQueryHelper::parseSchoolYearRange($copySourceLabel);
                            $copySourceStartYear = $srcRange ? $srcRange[0] : null;
                        }
                        $anySourceWithCourses = collect($copySyCourseCounts ?? [])->contains(fn ($c) => (int) $c > 0);
                    @endphp
                    <p class="st-faculty-hint" style="margin-top:0;">
                        @if($copySelectedOnly)
                            Clone your <strong>{{ count($selectedCourseIds) }}</strong> selected course(s) forward into a later school year. Existing courses stay untouched, and duplicates in the target year are skipped automatically.
                        @else
                            Clone courses forward from a <strong>previous school year</strong> (with existing courses) into a <strong>later school year</strong> (e.g., S/Y 2025 – 2026 → S/Y 2026 – 2027). Copying backwards from a future year or from an empty year is not allowed.
                        @endif
                    </p>

                    @if($schoolYears->count() < 2 && ! $copySelectedOnly)
                        <div class="st-program-warn" role="alert" style="margin-bottom:12px;">
                            <div class="st-program-warn-msg">
                                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                                <span>Add at least two school years in <strong>School Years</strong> first before copying courses to a new school year.</span>
                            </div>
                        </div>
                    @elseif(! $copySelectedOnly && ! $anySourceWithCourses)
                        <div class="st-program-warn" role="alert" style="margin-bottom:12px;">
                            <div class="st-program-warn-msg">
                                <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                                <span>No school year has any courses yet. Add courses to a school year first before copying.</span>
                            </div>
                        </div>
                    @endif

                    @if($copyErrorMessage !== '')
                        <div class="st-program-warn" role="alert" style="margin-bottom:12px;">
                            <div class="st-program-warn-msg">
                                <i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i>
                                <span>{{ $copyErrorMessage }}</span>
                            </div>
                        </div>
                    @endif

                    <div class="st-bulk-filters">
                        @if(! $copySelectedOnly)
                            <div class="st-field">
                                <label class="st-label">Copy from Previous School Year</label>
                                <select class="st-input @error('copySourceSchoolYearId') error @enderror" wire:model.live="copySourceSchoolYearId">
                                    <option value="">Select source school year…</option>
                                    @foreach($schoolYears as $sy)
                                        @php $syCnt = (int) (($copySyCourseCounts ?? [])[(int) $sy->id] ?? 0); @endphp
                                        <option value="{{ $sy->id }}" @disabled($syCnt < 1)>
                                            {{ $sy->school_year }} ({{ $syCnt }} {{ $syCnt === 1 ? 'course' : 'courses' }}{{ $syCnt < 1 ? ' — empty' : '' }})
                                        </option>
                                    @endforeach
                                </select>
                                @error('copySourceSchoolYearId') <div class="field-error">{{ $message }}</div> @enderror
                            </div>
                        @endif

                        <div class="st-field">
                            <label class="st-label">Copy to Target School Year</label>
                            <select class="st-input @error('copyTargetSchoolYearId') error @enderror" wire:model.live="copyTargetSchoolYearId">
                                <option value="">Select target school year…</option>
                                @foreach($schoolYears as $sy)
                                    @php
                                        $tRange = \App\Helpers\RegisterQueryHelper::parseSchoolYearRange((string) ($sy->school_year ?? ''));
                                        $isNotAfterSource = ! $copySelectedOnly && $copySourceSchoolYearId !== '' && (
                                            (string) $sy->id === (string) $copySourceSchoolYearId
                                            || ($copySourceStartYear !== null && $tRange !== null && $tRange[0] <= $copySourceStartYear)
                                        );
                                    @endphp
                                    <option value="{{ $sy->id }}" @disabled($isNotAfterSource)>
                                        {{ $sy->school_year }}{{ $isNotAfterSource ? ' (must be later than source)' : '' }}
                                    </option>
                                @endforeach
                            </select>
                            @error('copyTargetSchoolYearId') <div class="field-error">{{ $message }}</div> @enderror
                        </div>
                    </div>

                    @if(! $copySelectedOnly)
                        <div class="st-bulk-filters" style="margin-top:8px;">
                            <div class="st-field">
                                <label class="st-label">College (optional)</label>
                                <select class="st-input" wire:model.live="copyCollegeId">
                                    <option value="">All colleges</option>
                                    @foreach($colleges as $college)
                                        <option value="{{ $college->id }}">{{ $college->college_name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="st-field">
                                <label class="st-label">Program (optional)</label>
                                <select class="st-input" wire:model.live="copyProgramId" @disabled($copyCollegeId === '')>
                                    <option value="">All programs</option>
                                    @foreach($programs as $prog)
                                        @if((string) $prog->college_id === (string) $copyCollegeId)
                                            <option value="{{ $prog->id }}">{{ $prog->program_name }}{{ $prog->program_code ? ' (' . $prog->program_code . ')' : '' }}</option>
                                        @endif
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <div class="st-field">
                            <label class="st-label">Semester (optional)</label>
                            <select class="st-input" wire:model.live="copySemesterId">
                                <option value="">All semesters</option>
                                @foreach($semesters as $sem)
                                    <option value="{{ $sem->id }}">{{ $sem->semester_name }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    @if($copyTargetSchoolYearId !== '' && ($copySelectedOnly || $copySourceSchoolYearId !== '') && is_array($copyCoursesPreview))
                        @if(! empty($copyCoursesPreview['error']))
                            <div class="field-error" style="margin-top:8px;">{{ $copyCoursesPreview['error'] }}</div>
                        @elseif(($copyCoursesPreview['total'] ?? 0) === 0)
                            <p class="st-faculty-hint" style="color:#b45309;margin-top:8px;">No courses found for this selection.</p>
                        @else
                            @php
                                $allCopyIds = $copyCoursesPreview['all_selectable_ids'] ?? [];
                                $selectableTotal = (int) ($copyCoursesPreview['selectable_total'] ?? 0);
                                $selectedToCopy = (int) ($copyCoursesPreview['to_copy'] ?? 0);
                                $skippedCount = (int) ($copyCoursesPreview['skipped'] ?? 0);
                            @endphp
                            <div class="st-copy-preview-box" style="margin-top:10px;border-radius:10px;border:1px solid #e2e8f0;background:#f8fafc;">
                                <div style="padding:10px 14px;background:#f1f5f9;border-bottom:1px solid #e2e8f0;display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;font-size:13px;color:#0f172a;flex-shrink:0;">
                                    <div>
                                        <strong>{{ $selectedToCopy }}</strong> of <strong>{{ $selectableTotal }}</strong> selected to copy
                                        @if($skippedCount > 0)
                                            <span style="color:#64748b;"> · {{ $skippedCount }} duplicate{{ $skippedCount === 1 ? '' : 's' }} skipped</span>
                                        @endif
                                        <span style="color:#64748b;font-size:12px;">
                                            · {{ $copyCoursesPreview['college_count'] ?? 0 }} {{ ($copyCoursesPreview['college_count'] ?? 0) === 1 ? 'college' : 'colleges' }}
                                            · {{ $copyCoursesPreview['program_count'] ?? 0 }} {{ ($copyCoursesPreview['program_count'] ?? 0) === 1 ? 'program' : 'programs' }}
                                        </span>
                                    </div>
                                    @if($selectableTotal > 0)
                                        <div style="display:flex;align-items:center;gap:6px;">
                                            <button
                                                type="button"
                                                wire:click="toggleCopyCourseGroup(@js($allCopyIds), true)"
                                                @disabled($selectedToCopy === $selectableTotal)
                                                style="padding:3px 9px;border-radius:6px;border:1px solid #cbd5e1;background:#ffffff;color:#1d4ed8;font-size:11.5px;font-weight:600;cursor:pointer;"
                                            >Select all</button>
                                            <button
                                                type="button"
                                                wire:click="toggleCopyCourseGroup(@js($allCopyIds), false)"
                                                @disabled($selectedToCopy === 0)
                                                style="padding:3px 9px;border-radius:6px;border:1px solid #cbd5e1;background:#ffffff;color:#475569;font-size:11.5px;font-weight:600;cursor:pointer;"
                                            >Unselect all</button>
                                        </div>
                                    @endif
                                </div>
                                <div style="padding:6px 14px;background:#f8fafc;border-bottom:1px solid #e2e8f0;font-size:11.5px;color:#64748b;">
                                    Click any course chip to include or exclude it. Unselected courses will not be copied.
                                </div>
                                <div class="st-copy-preview-scroll" style="padding:10px 12px;display:flex;flex-direction:column;gap:10px;">
                                    @foreach(($copyCoursesPreview['preview_tree'] ?? []) as $cGroup)
                                        @php
                                            $cIds = $cGroup['selectable_ids'] ?? [];
                                            $cAllOn = count($cIds) > 0 && (int) ($cGroup['selected_count'] ?? 0) === count($cIds);
                                        @endphp
                                        <details open style="border:1px solid #cbd5e1;border-radius:8px;background:#ffffff;">
                                            <summary style="cursor:pointer;padding:8px 12px;font-weight:600;font-size:13px;color:#0f172a;display:flex;align-items:center;justify-content:space-between;gap:8px;list-style:none;">
                                                <span>
                                                    <i class="fa-solid fa-building-columns" style="margin-right:6px;color:#2563eb;font-size:12px;" aria-hidden="true"></i>
                                                    {{ $cGroup['college_name'] }}
                                                </span>
                                                <span style="display:flex;align-items:center;gap:8px;">
                                                    <span style="font-size:11.5px;font-weight:500;color:#475569;">
                                                        {{ $cGroup['selected_count'] }}/{{ count($cIds) }} selected{{ ($cGroup['skip_count'] ?? 0) > 0 ? (' · ' . $cGroup['skip_count'] . ' skip') : '' }}
                                                    </span>
                                                    @if(count($cIds) > 0)
                                                        <button
                                                            type="button"
                                                            wire:click.stop="toggleCopyCourseGroup(@js($cIds), {{ $cAllOn ? 'false' : 'true' }})"
                                                            style="padding:2px 8px;border-radius:5px;border:1px solid #cbd5e1;background:#f8fafc;color:{{ $cAllOn ? '#475569' : '#1d4ed8' }};font-size:11px;font-weight:600;cursor:pointer;"
                                                        >{{ $cAllOn ? 'Uncopy college' : 'Copy college' }}</button>
                                                    @endif
                                                </span>
                                            </summary>
                                            <div style="border-top:1px solid #e2e8f0;padding:8px 10px;display:flex;flex-direction:column;gap:8px;">
                                                @foreach($cGroup['programs'] as $pGroup)
                                                    @php
                                                        $pIds = $pGroup['selectable_ids'] ?? [];
                                                        $pAllOn = count($pIds) > 0 && (int) ($pGroup['selected_count'] ?? 0) === count($pIds);
                                                    @endphp
                                                    <details open style="border:1px solid #e2e8f0;border-radius:7px;background:#f8fafc;">
                                                        <summary style="cursor:pointer;padding:7px 10px;font-weight:600;font-size:12.5px;color:#1e293b;display:flex;align-items:center;justify-content:space-between;gap:8px;list-style:none;">
                                                            <span>
                                                                <i class="fa-solid fa-graduation-cap" style="margin-right:6px;color:#0ea5e9;font-size:11.5px;" aria-hidden="true"></i>
                                                                {{ $pGroup['program_name'] }}
                                                            </span>
                                                            <span style="display:flex;align-items:center;gap:8px;">
                                                                <span style="font-size:11px;font-weight:500;color:#64748b;">
                                                                    {{ $pGroup['selected_count'] }}/{{ count($pIds) }} selected
                                                                </span>
                                                                @if(count($pIds) > 0)
                                                                    <button
                                                                        type="button"
                                                                        wire:click.stop="toggleCopyCourseGroup(@js($pIds), {{ $pAllOn ? 'false' : 'true' }})"
                                                                        style="padding:2px 7px;border-radius:5px;border:1px solid #cbd5e1;background:#ffffff;color:{{ $pAllOn ? '#475569' : '#1d4ed8' }};font-size:10.5px;font-weight:600;cursor:pointer;"
                                                                    >{{ $pAllOn ? 'Uncopy all' : 'Copy all' }}</button>
                                                                @endif
                                                            </span>
                                                        </summary>
                                                        <div style="border-top:1px solid #e2e8f0;padding:8px 10px;display:flex;flex-direction:column;gap:8px;background:#ffffff;border-radius:0 0 7px 7px;">
                                                            @foreach($pGroup['semesters'] as $sGroup)
                                                                @php
                                                                    $sIds = $sGroup['selectable_ids'] ?? [];
                                                                    $sAllOn = count($sIds) > 0 && (int) ($sGroup['selected_count'] ?? 0) === count($sIds);
                                                                @endphp
                                                                <div style="border:1px solid #f1f5f9;border-radius:6px;background:#f8fafc;padding:7px 9px;">
                                                                    <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:6px;">
                                                                        <span style="font-size:12px;font-weight:600;color:#334155;">
                                                                            <i class="fa-regular fa-calendar" style="margin-right:5px;color:#6366f1;font-size:11px;" aria-hidden="true"></i>
                                                                            {{ $sGroup['semester_name'] }}
                                                                        </span>
                                                                        @if(count($sIds) > 0)
                                                                            <button
                                                                                type="button"
                                                                                wire:click="toggleCopyCourseGroup(@js($sIds), {{ $sAllOn ? 'false' : 'true' }})"
                                                                                style="padding:1px 7px;border-radius:4px;border:1px solid #e2e8f0;background:#ffffff;color:{{ $sAllOn ? '#64748b' : '#1d4ed8' }};font-size:10.5px;font-weight:600;cursor:pointer;"
                                                                            >{{ $sAllOn ? 'Uncopy sem' : 'Copy sem' }}</button>
                                                                        @endif
                                                                    </div>
                                                                    <div style="display:flex;flex-direction:column;gap:7px;">
                                                                        @foreach($sGroup['year_levels'] as $yGroup)
                                                                            @php
                                                                                $yIds = $yGroup['selectable_ids'] ?? [];
                                                                                $yAllOn = count($yIds) > 0 && (int) ($yGroup['selected_count'] ?? 0) === count($yIds);
                                                                            @endphp
                                                                            <div>
                                                                                <div style="display:flex;align-items:center;justify-content:space-between;gap:6px;margin-bottom:5px;">
                                                                                    <span style="font-size:11px;font-weight:600;text-transform:uppercase;letter-spacing:0.03em;color:#64748b;">
                                                                                        {{ $yGroup['year_level'] }}
                                                                                        <span style="font-weight:500;text-transform:none;">({{ $yGroup['selected_count'] }}/{{ count($yIds) }})</span>
                                                                                    </span>
                                                                                    @if(count($yIds) > 0)
                                                                                        <button
                                                                                            type="button"
                                                                                            wire:click="toggleCopyCourseGroup(@js($yIds), {{ $yAllOn ? 'false' : 'true' }})"
                                                                                            style="padding:1px 6px;border-radius:4px;border:none;background:transparent;color:{{ $yAllOn ? '#64748b' : '#2563eb' }};font-size:10.5px;font-weight:600;cursor:pointer;"
                                                                                        >{{ $yAllOn ? 'Uncopy' : 'Copy' }}</button>
                                                                                    @endif
                                                                                </div>
                                                                                <div style="display:flex;flex-wrap:wrap;gap:6px;">
                                                                                    @foreach($yGroup['courses'] as $cItem)
                                                                                        @if($cItem['status'] === 'skip')
                                                                                            <span
                                                                                                title="Already exists in the target school year — will be skipped"
                                                                                                style="display:inline-flex;align-items:center;gap:5px;padding:4px 9px;border-radius:999px;border:1px solid #e2e8f0;background:#f1f5f9;color:#94a3b8;font-size:11.5px;line-height:1.25;cursor:not-allowed;"
                                                                                            >
                                                                                                <i class="fa-solid fa-ban" style="font-size:10px;" aria-hidden="true"></i>
                                                                                                @if($cItem['code'] !== '')<strong>{{ $cItem['code'] }}</strong>@endif
                                                                                                <span>{{ $cItem['name'] }}</span>
                                                                                                <span style="font-size:10px;opacity:0.85;">· Exists</span>
                                                                                            </span>
                                                                                        @elseif($cItem['status'] === 'copy')
                                                                                            <button
                                                                                                type="button"
                                                                                                wire:click="toggleCopyCourse({{ $cItem['id'] }})"
                                                                                                title="Selected to copy — click to exclude"
                                                                                                style="display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:999px;border:1px solid #93c5fd;background:#eff6ff;color:#1e3a8a;font-size:11.5px;line-height:1.25;cursor:pointer;text-align:left;"
                                                                                            >
                                                                                                <i class="fa-solid fa-circle-check" style="font-size:11px;color:#2563eb;" aria-hidden="true"></i>
                                                                                                @if($cItem['code'] !== '')<strong style="color:#1d4ed8;">{{ $cItem['code'] }}</strong>@endif
                                                                                                <span>{{ $cItem['name'] }}</span>
                                                                                                @if($cItem['course_type'] !== '')<span style="font-size:10px;color:#3b82f6;">· {{ $cItem['course_type'] }}</span>@endif
                                                                                            </button>
                                                                                        @else
                                                                                            <button
                                                                                                type="button"
                                                                                                wire:click="toggleCopyCourse({{ $cItem['id'] }})"
                                                                                                title="Excluded — click to include for copying"
                                                                                                style="display:inline-flex;align-items:center;gap:5px;padding:4px 10px;border-radius:999px;border:1px dashed #cbd5e1;background:#ffffff;color:#94a3b8;font-size:11.5px;line-height:1.25;cursor:pointer;text-align:left;text-decoration:line-through;"
                                                                                            >
                                                                                                <i class="fa-regular fa-circle" style="font-size:11px;color:#94a3b8;" aria-hidden="true"></i>
                                                                                                @if($cItem['code'] !== '')<strong>{{ $cItem['code'] }}</strong>@endif
                                                                                                <span>{{ $cItem['name'] }}</span>
                                                                                            </button>
                                                                                        @endif
                                                                                    @endforeach
                                                                                </div>
                                                                            </div>
                                                                        @endforeach
                                                                    </div>
                                                                </div>
                                                            @endforeach
                                                        </div>
                                                    </details>
                                                @endforeach
                                            </div>
                                        </details>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    @endif
                @endif

                <div class="st-actions-row">
                    <button type="button" class="st-btn st-btn-ghost" x-on:click="dismiss()">{{ $modalKind === 'programCourse' && ! $editingId ? 'Done' : 'Cancel' }}</button>
                    <button
                        type="submit"
                        class="st-btn st-btn-primary"
                        wire:loading.attr="disabled"
                        @disabled(
                            ($modalKind === 'programCoursesBulk' && $bulkRows === [])
                            || ($modalKind === 'programCoursesCopySy' && (($copyCoursesPreview['to_copy'] ?? 0) < 1))
                        )
                    >
                        <i class="fa-solid {{ $modalKind === 'programCoursesCopySy' ? 'fa-copy' : 'fa-check' }}"></i>
                        @if(str_starts_with($modalKind, 'import'))
                            Import
                        @elseif($modalKind === 'programCourse' && ! $editingId)
                            Save courses
                        @elseif($modalKind === 'programCoursesBulk' || $modalKind === 'facultiesBulk')
                            Save all
                        @elseif($modalKind === 'programCoursesCopySy')
                            Copy {{ $copyCoursesPreview['to_copy'] ?? 0 }} {{ ($copyCoursesPreview['to_copy'] ?? 0) === 1 ? 'course' : 'courses' }}
                        @else
                            Save
                        @endif
                    </button>
                </div>
            </form>
        @endif
    </div>
</div>
@endif

<template x-teleport="body">
<div
    class="overlay"
    x-show="sigLeaveModalOpen"
    x-cloak
    x-on:click.self="cancelSignatoryLeave()"
    style="z-index: 20050;"
>
    <div class="modal" x-on:click.stop>
        <div class="st-modal delete-modal">
            <div class="st-modal-top">
                <div class="st-modal-icon"><i class="fa-solid fa-triangle-exclamation"></i></div>
                <button type="button" class="st-modal-close" x-on:click="cancelSignatoryLeave()" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
            </div>
            <div class="delete-title">Unsaved Signatory Changes</div>
            <div class="delete-message">
                You are currently editing a signatory timeline. If you leave this page without clicking <strong>Update timeline</strong>, your changes will be lost.
            </div>
            <div class="st-actions-row">
                <button type="button" class="st-btn st-btn-ghost" x-on:click="cancelSignatoryLeave()">Stay &amp; Keep Editing</button>
                <button type="button" class="st-btn st-btn-danger" x-on:click="confirmDiscardSignatoryLeave()">
                    <i class="fa-solid fa-arrow-right-from-bracket"></i> Discard &amp; Leave
                </button>
            </div>
        </div>
    </div>
</div>
</template>

</div>

