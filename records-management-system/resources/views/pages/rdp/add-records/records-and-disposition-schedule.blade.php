<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;

new #[Layout('layouts.rdp')] #[Title('Records and Disposition Schedule')] class extends Component {
    use \App\Traits\WithRdsHyperMode;

    // Record Series Form Fields
    public ?int $editingSeriesId = null;
    public ?string $item_number = null;
    public string $series_title = '';
    public ?int $parent_id = null;
    public string $active_period = '';
    public string $storage_period = '';
    public string $total_period = '';
    public string $remarks = '';
    public bool $is_permanent = false;
    public bool $is_superseding = false;

    public string $successMessage = '';
    public string $errorMessage = '';

    // Subsections & Hierarchy State
    public array $subsections = [];
    public bool $showParentDropdown = false;
    public ?int $activeSubDropdownIndex = null;

    // Bulk Review / Verification Modal State
    public bool $showVerificationModal = false;
    public array $verificationPreviewEntries = [];

    /**
     * Initializes component state and authorization gates.
     * @return void
     */
    public function mount(): void
    {
        $perms = Auth::user()?->permissions;
        if (!$perms || (!(bool)($perms->is_sadm ?? false) && (!(bool)($perms->can_access_rdp ?? true) || !(bool)($perms->can_rdp_access_add_records ?? true)))) {
            $this->redirectRoute('rdp');
            return;
        }

        if (empty($this->multiSubsections)) {
            $this->multiSubsections = [
                $this->makeBlankMultiSubsection(),
                $this->makeBlankMultiSubsection(),
            ];
        }
    }

    /**
     * Restricts record series queries so verified series are visible to all offices,
     * while unverified series are only visible to the originating office that created them.
     */
    protected function applySeriesVisibilityScope($query, string $table = 'rdp_record_series'): void
    {
        $user = Auth::user();
        $userOfficeCode = $user?->details?->office?->office_code ?? $user?->details?->office_code ?? null;

        $query->where("{$table}.is_active", true);
        $query->where(function ($q) use ($table, $userOfficeCode, $user) {
            $q->where("{$table}.is_verified", true)
              ->orWhere(function ($unverifiedQ) use ($table, $userOfficeCode, $user) {
                  $unverifiedQ->where(function ($vQ) use ($table) {
                      $vQ->where("{$table}.is_verified", false)
                         ->orWhereNull("{$table}.is_verified");
                  });
                  if (!empty($userOfficeCode)) {
                      $unverifiedQ->where("{$table}.recorded_at_office", $userOfficeCode);
                  } elseif ($user?->id) {
                      $unverifiedQ->where("{$table}.created_by", $user->id);
                  } else {
                      $unverifiedQ->whereRaw('1 = 0');
                  }
              });
        });
    }

    /**
     * Resolves an arbitrary uppercase title hierarchy path against rdp_record_series.
     *
     * @param  array<int, string>  $allTitles
     * @return array{exists: bool, is_verified: bool, leaf: ?object}
     */
    public function resolvePathStatus(array $allTitles): array
    {
        $cleaned = [];
        foreach ($allTitles as $title) {
            $t = mb_strtoupper(trim((string) $title));
            if ($t !== '') {
                $cleaned[] = $t;
            }
        }

        if (empty($cleaned)) {
            return [
                'exists' => false,
                'is_verified' => false,
                'leaf' => null,
            ];
        }

        $currentParentId = null;
        $matchedRecord = null;

        foreach ($cleaned as $idx => $t) {
            $q = DB::table('rdp_record_series')
                ->where('series_title', 'ilike', $t);
            $this->applySeriesVisibilityScope($q);

            if ($idx === 0) {
                $q->whereNull('parent_id');
            } else {
                if (!$currentParentId) {
                    return [
                        'exists' => false,
                        'is_verified' => false,
                        'leaf' => null,
                    ];
                }
                $q->where('parent_id', $currentParentId);
            }

            $matchedRecord = $q->first();
            if (!$matchedRecord) {
                return [
                    'exists' => false,
                    'is_verified' => false,
                    'leaf' => null,
                ];
            }
            $currentParentId = $matchedRecord->id;
        }

        return [
            'exists' => true,
            'is_verified' => (bool) ($matchedRecord->is_verified ?? false),
            'leaf' => $matchedRecord,
        ];
    }

    /**
     * Resolves the target leaf record based on the current series_title and subsections.
     * Returns an array with:
     * - 'exists': bool, true if record exists in the database
     * - 'is_verified': bool, true if matched record has is_verified == true
     * - 'leaf': the database record if matched, or null
     */
    public function resolveCurrentSeriesStatus(): array
    {
        $parentTitle = mb_strtoupper(trim($this->series_title));
        if (empty($parentTitle)) {
            return [
                'exists' => false,
                'is_verified' => false,
                'leaf' => null,
            ];
        }

        $allTitles = [$parentTitle];
        foreach ($this->subsections as $sub) {
            $t = mb_strtoupper(trim((string)$sub));
            if (!empty($t)) {
                $allTitles[] = $t;
            }
        }

        return $this->resolvePathStatus($allTitles);
    }

    /**
     * Synchronizes form inputs when an existing verified record series is selected.
     */
    public function syncSeriesStatus(): void
    {
        $this->clearMessages();
        $status = $this->resolveCurrentSeriesStatus();
        
        if ($status['is_verified'] && $status['leaf']) {
            $leaf = $status['leaf'];
            if ($leaf->retention_period) {
                $ret = DB::table('rdp_retention_period')->where('id', $leaf->retention_period)->first();
                $this->active_period = $ret->active_period ?? '';
                $this->storage_period = $ret->storage_period ?? '';
                $this->total_period = $ret->total_period ?? '';
                $this->is_permanent = (bool)($leaf->is_retention_period_permanent ?? false) || strtolower($this->total_period) === 'permanent';
            } else {
                $this->active_period = '';
                $this->storage_period = '';
                $this->total_period = '';
                $this->is_permanent = (bool)($leaf->is_retention_period_permanent ?? false);
            }
            $this->remarks = \App\Services\RdpRemarksService::textFor($leaf->remarks) ?? '';
            $this->is_superseding = (bool)($leaf->is_superseding ?? false);
        }
    }

    /**
     * Selects parent suggestion and populates the details panel.
     *
     * @param string $title
     *
     * @return void
     */
    public function selectParentSuggestion(string $title): void
    {
        $this->series_title = trim($title);
        $this->showParentDropdown = false;
        $this->syncSeriesStatus();
    }

    /**
     * Selects sub suggestion and populates the details panel.
     *
     * @param int $index
     * @param string $title
     *
     * @return void
     */
    public function selectSubSuggestion(int $index, string $title): void
    {
        if (isset($this->subsections[$index])) {
            $this->subsections[$index] = trim($title);
        }
        $this->activeSubDropdownIndex = null;
        $this->syncSeriesStatus();
    }

    /**
     * Retrieves and populates sub suggestions data based on hierarchical ancestry.
     *
     * @param int $index
     *
     * @return \Illuminate\Support\Collection
     */
    public function getSubSuggestions(int $index): \Illuminate\Support\Collection
    {
        $parentTitle = mb_strtoupper(trim($this->series_title));
        if (empty($parentTitle)) {
            return collect();
        }

        $allTitles = [$parentTitle];
        for ($i = 0; $i < $index; $i++) {
            $t = mb_strtoupper(trim((string)($this->subsections[$i] ?? '')));
            if (empty($t)) {
                return collect();
            }
            $allTitles[] = $t;
        }

        $currentParentId = null;
        foreach ($allTitles as $idx => $t) {
            $q = DB::table('rdp_record_series')
                ->where('series_title', 'ilike', $t);
            $this->applySeriesVisibilityScope($q);

            if ($idx === 0) {
                $q->whereNull('parent_id');
            } else {
                if (!$currentParentId) {
                    return collect();
                }
                $q->where('parent_id', $currentParentId);
            }

            $rec = $q->first();
            if (!$rec) {
                return collect();
            }
            $currentParentId = $rec->id;
        }

        if (!$currentParentId) {
            return collect();
        }

        $query = DB::table('rdp_record_series')
            ->leftJoin('rdp_record_series_type', 'rdp_record_series.series_type', '=', 'rdp_record_series_type.id')
            ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office') . ' as office', 'rdp_record_series.recorded_at_office', '=', 'office.office_code')
            ->select([
                'rdp_record_series.id',
                'rdp_record_series.series_title',
                'rdp_record_series.recorded_at_office',
                'rdp_record_series.is_verified',
                'rdp_record_series_type.shorted_type',
                'office.office_name as recorded_office_name',
            ])
            ->where('rdp_record_series.parent_id', $currentParentId);
        $this->applySeriesVisibilityScope($query);

        $currentSubInput = trim((string)($this->subsections[$index] ?? ''));
        if (!empty($currentSubInput)) {
            $query->where('rdp_record_series.series_title', 'ilike', '%' . $currentSubInput . '%');
        }

        return $query->distinct()->orderBy('rdp_record_series.series_title', 'asc')->limit(10)->get();
    }

    /**
     * Creates a new subsection record.
     * @return void
     */
    public function addSubsection(): void
    {
        if (empty(trim($this->series_title))) {
            $this->errorMessage = 'Please enter a Record Series Title first before adding a subsection.';
            return;
        }

        if (!empty($this->subsections)) {
            $lastSub = end($this->subsections);
            if (empty(trim((string)$lastSub))) {
                $this->errorMessage = 'Please fill in the current subsection before adding another one.';
                return;
            }
        }

        $this->subsections[] = '';
        $this->activeSubDropdownIndex = count($this->subsections) - 1;
        $this->syncSeriesStatus();
    }

    /**
     * Deletes or deactivates the specified subsection.
     *
     * @param int $index
     *
     * @return void
     */
    public function removeSubsection(int $index): void
    {
        if (isset($this->subsections[$index])) {
            unset($this->subsections[$index]);
            $this->subsections = array_values($this->subsections);
        }
        $this->syncSeriesStatus();
    }

    /**
     * Computes total period.
     *
     * @param ?string $active
     * @param ?string $storage
     * @param bool $isPermanent
     *
     * @return string
     */
    public function computeTotalPeriod(?string $active, ?string $storage, bool $isPermanent): string
    {
        if ($isPermanent) {
            return 'Permanent';
        }

        $active = trim($active ?? '');
        $storage = trim($storage ?? '');

        if (empty($active) && empty($storage)) {
            return '';
        }

        if (empty($active)) {
            return $storage;
        }

        if (empty($storage)) {
            return $active;
        }

        $parseTime = function(string $str) {
            $years = 0;
            $months = 0;
            if (preg_match('/(\d+)\s*(?:year|yr|y)s?/i', $str, $m)) {
                $years = (int)$m[1];
            }
            if (preg_match('/(\d+)\s*(?:month|mo|m)s?/i', $str, $m)) {
                $months = (int)$m[1];
            }
            return [$years, $months];
        };

        [$aYears, $aMonths] = $parseTime($active);
        [$sYears, $sMonths] = $parseTime($storage);

        if (($aYears > 0 || $aMonths > 0) && ($sYears > 0 || $sMonths > 0)) {
            $totalMonths = ($aYears * 12 + $aMonths) + ($sYears * 12 + $sMonths);
            $tYears = intdiv($totalMonths, 12);
            $remMonths = $totalMonths % 12;

            $parts = [];
            if ($tYears > 0) {
                $parts[] = $tYears . ' ' . ($tYears === 1 ? 'Year' : 'Years');
            }
            if ($remMonths > 0) {
                $parts[] = $remMonths . ' ' . ($remMonths === 1 ? 'Month' : 'Months');
            }
            return implode(' ', $parts);
        }

        return $active . ' + ' . $storage;
    }

    /**
     * Lifecycle hook executed after updating the is permanent property.
     *
     * @param mixed $val
     *
     * @return void
     */
    public function updatedIsPermanent($val): void
    {
        if ($val) {
            $this->active_period = '';
            $this->storage_period = '';
            $this->total_period = 'Permanent';
        } else {
            $this->total_period = $this->computeTotalPeriod($this->active_period, $this->storage_period, false);
        }
    }

    /**
     * Lifecycle hook executed after updating the series title property.
     * @return void
     */
    public function updatedSeriesTitle(): void
    {
        $this->showParentDropdown = true;
        $this->syncSeriesStatus();
    }

    /**
     * Lifecycle hook executed after updating the subsections property.
     */
    public function updatedSubsections(): void
    {
        $this->syncSeriesStatus();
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
     * Resets form and clears active selections.
     * @return void
     */
    public function clearForm(): void
    {
        $this->editingSeriesId = null;
        $this->item_number = null;
        $this->series_title = '';
        $this->parent_id = null;
        $this->active_period = '';
        $this->storage_period = '';
        $this->total_period = '';
        $this->remarks = '';
        $this->is_permanent = false;
        $this->is_superseding = false;
        $this->subsections = [];
        $this->batchSeriesTitles = ['', ''];
        $this->batchBulkPasteText = '';
        $this->multiSubsections = [
            $this->makeBlankMultiSubsection(),
            $this->makeBlankMultiSubsection(),
        ];
        $this->showVerificationModal = false;
        $this->verificationPreviewEntries = [];

        if ($this->isHyperMode) {
            $this->isHyperMode = false;
            $this->hyperBoxes = [];
            $this->activeHyperBoxIndex = 0;
        }
    }

    /**
     * Collects, normalizes, and validates all queued Record Series entries across
     * Single, Batch, Multi, or Hyper Mode.
     *
     * @return array{entries: array<int, array<string, mixed>>, error: ?string}
     */
    protected function buildNormalizedEntries(bool $isDraft): array
    {
        $boxes = [];
        if ($this->isHyperMode) {
            foreach ($this->hyperBoxes as $idx => $box) {
                $boxes[] = [
                    'box_number' => $idx + 1,
                    'data'       => ($idx === $this->activeHyperBoxIndex)
                        ? $this->captureCurrentBoxSnapshot()
                        : $box,
                ];
            }
        } else {
            $boxes[] = [
                'box_number' => null,
                'data'       => $this->captureCurrentBoxSnapshot(),
            ];
        }

        $entries = [];
        $seenPaths = [];

        foreach ($boxes as $boxWrapper) {
            $boxNum = $boxWrapper['box_number'];
            $prefix = $boxNum !== null ? "Box #{$boxNum}: " : '';
            $box = $boxWrapper['data'];
            $mode = $box['entryMode'] ?? 'single';

            if ($mode === 'batch') {
                $parentTitle = mb_strtoupper(trim((string) ($box['series_title'] ?? '')));
                $parentPath = [];
                if ($parentTitle !== '') {
                    $parentPath[] = $parentTitle;
                    foreach ((array) ($box['subsections'] ?? []) as $subIdx => $sub) {
                        $trimmedSub = mb_strtoupper(trim((string) $sub));
                        if ($trimmedSub === '') {
                            return ['entries' => [], 'error' => "{$prefix}Please enter a title for parent subsection #" . ($subIdx + 1) . ' or remove it.'];
                        }
                        $parentPath[] = $trimmedSub;
                    }
                }

                $rawTitles = (array) ($box['batchSeriesTitles'] ?? []);
                $cleanTitles = [];
                foreach ($rawTitles as $t) {
                    $upper = mb_strtoupper(trim((string) $t));
                    if ($upper !== '') {
                        $cleanTitles[] = $upper;
                    }
                }

                if (empty($cleanTitles)) {
                    return ['entries' => [], 'error' => "{$prefix}Please enter at least one Record Series Title in Batch Mode."];
                }

                $isPerm = (bool) ($box['is_permanent'] ?? false);
                $active = trim((string) ($box['active_period'] ?? ''));
                $storage = trim((string) ($box['storage_period'] ?? ''));
                if (! $isDraft && ! $isPerm && $active === '' && $storage === '') {
                    return ['entries' => [], 'error' => "{$prefix}Please enter a shared Active Period or Storage Period (or check Permanent Record Series)."];
                }

                $total = $this->computeTotalPeriod($active, $storage, $isPerm);
                $remarks = (string) ($box['remarks'] ?? '');
                $isSuperseding = (bool) ($box['is_superseding'] ?? false);

                foreach ($cleanTitles as $rowIdx => $title) {
                    $fullPath = array_merge($parentPath, [$title]);
                    $pathKey = implode(' > ', $fullPath);
                    if (isset($seenPaths[$pathKey])) {
                        return ['entries' => [], 'error' => "{$prefix}Duplicate Record Series path detected: '{$pathKey}'."];
                    }
                    $seenPaths[$pathKey] = true;

                    $status = $this->resolvePathStatus($fullPath);
                    if ($status['is_verified']) {
                        $actionLabel = $isDraft ? 'save draft' : 'submit';
                        return ['entries' => [], 'error' => "{$prefix}Cannot {$actionLabel}: '{$status['leaf']->series_title}' (Row #" . ($rowIdx + 1) . ') is already an officially verified record series.'];
                    }

                    $entries[] = [
                        'box_number'     => $boxNum,
                        'mode'           => 'batch',
                        'titles'         => $fullPath,
                        'path_display'   => implode(' › ', $fullPath),
                        'is_permanent'   => $isPerm,
                        'active_period'  => $isPerm ? 'Permanent' : $active,
                        'storage_period' => $isPerm ? 'Permanent' : $storage,
                        'total_period'   => $total,
                        'remarks'        => $remarks,
                        'is_superseding' => $isSuperseding,
                    ];
                }
            } elseif ($mode === 'multi') {
                $parentTitle = mb_strtoupper(trim((string) ($box['series_title'] ?? '')));
                if ($parentTitle === '') {
                    return ['entries' => [], 'error' => "{$prefix}Parent Record Series Title is required in Multi Mode."];
                }

                $parentPath = [$parentTitle];
                foreach ((array) ($box['subsections'] ?? []) as $subIdx => $sub) {
                    $trimmedSub = mb_strtoupper(trim((string) $sub));
                    if ($trimmedSub === '') {
                        return ['entries' => [], 'error' => "{$prefix}Please enter a title for parent subsection #" . ($subIdx + 1) . ' or remove it.'];
                    }
                    $parentPath[] = $trimmedSub;
                }

                $items = (array) ($box['multiSubsections'] ?? []);
                $filledItems = [];
                foreach ($items as $itemIdx => $item) {
                    $title = mb_strtoupper(trim((string) ($item['title'] ?? '')));
                    if ($title === '') {
                        continue;
                    }
                    $filledItems[] = ['idx' => $itemIdx, 'item' => $item, 'title' => $title];
                }

                if (empty($filledItems)) {
                    return ['entries' => [], 'error' => "{$prefix}Please enter at least one Sibling Subsection title in Multi Mode."];
                }

                foreach ($filledItems as $entryItem) {
                    $rowNum = $entryItem['idx'] + 1;
                    $item = $entryItem['item'];
                    $title = $entryItem['title'];
                    $isPerm = (bool) ($item['is_permanent'] ?? false);
                    $active = trim((string) ($item['active_period'] ?? ''));
                    $storage = trim((string) ($item['storage_period'] ?? ''));

                    if (! $isDraft && ! $isPerm && $active === '' && $storage === '') {
                        return ['entries' => [], 'error' => "{$prefix}Subsection #{$rowNum} ('{$title}') requires an Active Period, Storage Period, or Permanent flag."];
                    }

                    $fullPath = array_merge($parentPath, [$title]);
                    $pathKey = implode(' > ', $fullPath);
                    if (isset($seenPaths[$pathKey])) {
                        return ['entries' => [], 'error' => "{$prefix}Duplicate Record Series path detected: '{$pathKey}'."];
                    }
                    $seenPaths[$pathKey] = true;

                    $status = $this->resolvePathStatus($fullPath);
                    if ($status['is_verified']) {
                        $actionLabel = $isDraft ? 'save draft' : 'submit';
                        return ['entries' => [], 'error' => "{$prefix}Cannot {$actionLabel}: '{$status['leaf']->series_title}' (Subsection #{$rowNum}) is already an officially verified record series."];
                    }

                    $entries[] = [
                        'box_number'     => $boxNum,
                        'mode'           => 'multi',
                        'titles'         => $fullPath,
                        'path_display'   => implode(' › ', $fullPath),
                        'is_permanent'   => $isPerm,
                        'active_period'  => $isPerm ? 'Permanent' : $active,
                        'storage_period' => $isPerm ? 'Permanent' : $storage,
                        'total_period'   => $this->computeTotalPeriod($active, $storage, $isPerm),
                        'remarks'        => (string) ($item['remarks'] ?? ''),
                        'is_superseding' => (bool) ($item['is_superseding'] ?? false),
                    ];
                }
            } else {
                // Single mode (inside Hyper Mode or standalone)
                $parentTitle = mb_strtoupper(trim((string) ($box['series_title'] ?? '')));
                if ($parentTitle === '') {
                    return ['entries' => [], 'error' => "{$prefix}Record Series Title is required."];
                }

                $fullPath = [$parentTitle];
                foreach ((array) ($box['subsections'] ?? []) as $subIdx => $sub) {
                    $trimmedSub = mb_strtoupper(trim((string) $sub));
                    if ($trimmedSub === '') {
                        $level = ($subIdx === 0) ? 'Subsection' : 'Sub-subsection';
                        return ['entries' => [], 'error' => "{$prefix}Please enter a title for {$level} or remove it before proceeding."];
                    }
                    $fullPath[] = $trimmedSub;
                }

                $pathKey = implode(' > ', $fullPath);
                if (isset($seenPaths[$pathKey])) {
                    return ['entries' => [], 'error' => "{$prefix}Duplicate Record Series path detected: '{$pathKey}'."];
                }
                $seenPaths[$pathKey] = true;

                $status = $this->resolvePathStatus($fullPath);
                if ($status['is_verified']) {
                    $actionLabel = $isDraft ? 'save draft' : 'submit';
                    return ['entries' => [], 'error' => "{$prefix}Cannot {$actionLabel}: '{$status['leaf']->series_title}' is already an officially verified record series."];
                }

                $isPerm = (bool) ($box['is_permanent'] ?? false);
                $active = trim((string) ($box['active_period'] ?? ''));
                $storage = trim((string) ($box['storage_period'] ?? ''));

                if (! $isDraft && ! $isPerm && $active === '' && $storage === '') {
                    return ['entries' => [], 'error' => "{$prefix}Please enter at least an Active Period or a Storage Period (or check Permanent Record Series)."];
                }

                $entries[] = [
                    'box_number'     => $boxNum,
                    'mode'           => 'single',
                    'titles'         => $fullPath,
                    'path_display'   => implode(' › ', $fullPath),
                    'is_permanent'   => $isPerm,
                    'active_period'  => $isPerm ? 'Permanent' : $active,
                    'storage_period' => $isPerm ? 'Permanent' : $storage,
                    'total_period'   => $this->computeTotalPeriod($active, $storage, $isPerm),
                    'remarks'        => (string) ($box['remarks'] ?? ''),
                    'is_superseding' => (bool) ($box['is_superseding'] ?? false),
                ];
            }
        }

        return ['entries' => $entries, 'error' => null];
    }

    /**
     * Validates all queued bulk entries and opens the NAP Form 2 Review Modal.
     */
    public function openVerificationModal(): void
    {
        $this->clearMessages();

        if ($this->isHyperMode) {
            $this->snapshotActiveHyperBox();
        }

        $result = $this->buildNormalizedEntries(false);
        if ($result['error'] !== null) {
            $this->errorMessage = $result['error'];
            return;
        }

        $this->verificationPreviewEntries = $result['entries'];
        $this->showVerificationModal = true;
    }

    /**
     * Closes the NAP Form 2 Review Modal.
     */
    public function closeVerificationModal(): void
    {
        $this->showVerificationModal = false;
    }

    /**
     * Persists a validated array of normalized series entries atomically.
     *
     * @param  array<int, array<string, mixed>>  $entries
     */
    protected function persistNormalizedEntries(array $entries): int
    {
        $user = Auth::user();
        $userOfficeCode = $user?->details?->office?->office_code ?? $user?->details?->office_code ?? null;
        $savedCount = 0;

        DB::beginTransaction();
        try {
            foreach ($entries as $entry) {
                $allTitles = $entry['titles'];
                $isPerm = (bool) $entry['is_permanent'];
                $activePeriod = $isPerm ? 'Permanent' : (trim((string) $entry['active_period']) ?: null);
                $storagePeriod = $isPerm ? 'Permanent' : (trim((string) $entry['storage_period']) ?: null);
                $totalPeriod = trim((string) $entry['total_period']) ?: null;

                $retentionId = null;
                if (! empty($activePeriod) || ! empty($storagePeriod) || ! empty($totalPeriod)) {
                    $retentionId = DB::table('rdp_retention_period')->insertGetId([
                        'active_period'  => $activePeriod,
                        'storage_period' => $storagePeriod,
                        'total_period'   => $totalPeriod,
                        'created_at'     => now(),
                        'updated_at'     => now(),
                    ]);
                }

                $currentParentId = null;

                foreach ($allTitles as $idx => $t) {
                    $isLeaf = ($idx === count($allTitles) - 1);

                    $existingQuery = DB::table('rdp_record_series')
                        ->where('series_title', 'ilike', $t);
                    if ($currentParentId === null) {
                        $existingQuery->whereNull('parent_id');
                    } else {
                        $existingQuery->where('parent_id', $currentParentId);
                    }
                    $this->applySeriesVisibilityScope($existingQuery);
                    $existing = $existingQuery->first();

                    // Protect officially verified ancestors by reusing their id
                    if ($existing && (bool) ($existing->is_verified ?? false)) {
                        $currentParentId = $existing->id;
                        continue;
                    }

                    if (! $isLeaf && $existing) {
                        // Reuse existing unverified parent without clobbering its own retention
                        $currentParentId = $existing->id;
                        continue;
                    }

                    $seriesData = [
                        'series_title'                  => $t,
                        'parent_id'                     => $currentParentId,
                        'retention_period'              => $isLeaf ? $retentionId : null,
                        'is_retention_period_permanent' => $isLeaf ? $isPerm : false,
                        'is_superseding'                => $isLeaf ? (bool) $entry['is_superseding'] : false,
                        'recorded_at_office'            => $userOfficeCode,
                        'created_by'                    => $user?->id,
                        'is_verified'                   => false,
                        'is_active'                     => true,
                        'updated_at'                    => now(),
                    ];

                    if ($existing) {
                        DB::table('rdp_record_series')->where('id', $existing->id)->update($seriesData);
                        $currentParentId = $existing->id;
                    } else {
                        $seriesData['created_at'] = now();
                        $currentParentId = DB::table('rdp_record_series')->insertGetId($seriesData);
                    }

                    if ($isLeaf) {
                        \App\Services\RdpRemarksService::saveForSeries($currentParentId, (string) ($entry['remarks'] ?? ''));
                    }
                }

                $savedCount++;
            }

            DB::commit();
            return $savedCount;
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /**
     * Persists draft changes to the database.
     * @return void
     */
    public function saveDraft(): void
    {
        $rateCheck = \App\Services\RateLimiterService::check('rdp_create');
        if (!$rateCheck['allowed']) {
            $this->errorMessage = $rateCheck['message'];
            return;
        }

        $this->clearMessages();

        // Bulk modes (Batch, Multi, Hyper) use the unified atomic pipeline
        if ($this->isHyperMode || $this->entryMode !== 'single') {
            if ($this->isHyperMode) {
                $this->snapshotActiveHyperBox();
            }

            $result = $this->buildNormalizedEntries(true);
            if ($result['error'] !== null) {
                $this->errorMessage = $result['error'];
                return;
            }

            try {
                $count = $this->persistNormalizedEntries($result['entries']);
                $label = $count === 1 ? 'Record Series schedule' : "{$count} Record Series schedules";
                $this->successMessage = "{$label} saved as draft successfully! You can view and manage them in Draft Records & Disposition Schedule.";
                $this->clearForm();
            } catch (\Exception $e) {
                $this->errorMessage = 'Error saving drafts: ' . $e->getMessage();
            }
            return;
        }

        $parentTitle = mb_strtoupper(trim($this->series_title));
        if (empty($parentTitle)) {
            $this->errorMessage = 'Record Series Title is required to save draft.';
            return;
        }

        foreach ($this->subsections as $idx => $sub) {
            if (empty(trim((string)$sub))) {
                $level = ($idx === 0) ? 'Subsection' : 'Sub-subsection';
                $this->errorMessage = "Please enter a title for {$level} or remove it before saving.";
                return;
            }
        }

        $status = $this->resolveCurrentSeriesStatus();
        if ($status['is_verified']) {
            $this->errorMessage = "Cannot save draft: '{$status['leaf']->series_title}' is already an officially verified record series.";
            return;
        }

        $allTitles = [$parentTitle];
        foreach ($this->subsections as $sub) {
            $trimmed = mb_strtoupper(trim($sub));
            if (!empty($trimmed)) {
                $allTitles[] = $trimmed;
            }
        }

        try {
            DB::beginTransaction();

            $user = Auth::user();
            $userOfficeCode = $user?->details?->office?->office_code ?? $user?->details?->office_code ?? null;

            $retentionId = null;
            $computedTotal = $this->computeTotalPeriod($this->active_period, $this->storage_period, $this->is_permanent);
            $activePeriod = $this->is_permanent ? 'Permanent' : (trim($this->active_period) ?: null);
            $storagePeriod = $this->is_permanent ? 'Permanent' : (trim($this->storage_period) ?: null);
            $totalPeriod = $computedTotal ?: null;

            if (!empty($activePeriod) || !empty($storagePeriod) || !empty($totalPeriod)) {
                $retentionId = DB::table('rdp_retention_period')->insertGetId([
                    'active_period'  => $activePeriod ?: null,
                    'storage_period' => $storagePeriod ?: null,
                    'total_period'   => $totalPeriod ?: null,
                    'created_at'     => now(),
                    'updated_at'     => now(),
                ]);
            }

            $currentParentId = null;

            foreach ($allTitles as $idx => $t) {
                $isLeaf = ($idx === count($allTitles) - 1);

                $existingQuery = DB::table('rdp_record_series')
                    ->where('series_title', 'ilike', $t)
                    ->where('parent_id', $currentParentId);
                $this->applySeriesVisibilityScope($existingQuery);
                $existing = $existingQuery->first();

                // If ancestor node is officially verified, protect it and reuse its id
                if ($existing && (bool)($existing->is_verified ?? false)) {
                    $currentParentId = $existing->id;
                    continue;
                }

                $seriesData = [
                    'series_title'                  => $t,
                    'parent_id'                     => $currentParentId,
                    'retention_period'              => $isLeaf ? $retentionId : null,
                    'is_retention_period_permanent'  => $isLeaf ? $this->is_permanent : false,
                    'is_superseding'                => $isLeaf ? $this->is_superseding : false,
                    'recorded_at_office'            => $userOfficeCode,
                    'created_by'                    => $user?->id,
                    'is_verified'                   => false,
                    'is_active'                     => true,
                    'updated_at'                    => now(),
                ];

                if ($existing) {
                    DB::table('rdp_record_series')->where('id', $existing->id)->update($seriesData);
                    $currentParentId = $existing->id;
                } else {
                    $seriesData['created_at'] = now();
                    $currentParentId = DB::table('rdp_record_series')->insertGetId($seriesData);
                }

                if ($isLeaf) {
                    \App\Services\RdpRemarksService::saveForSeries($currentParentId, $this->remarks);
                }
            }

            DB::commit();

            $this->successMessage = "Record Series schedule saved as draft successfully! You can view and manage this in Draft Records & Disposition Schedule.";
            $this->clearForm();

        } catch (\Exception $e) {
            DB::rollBack();
            $this->errorMessage = 'Error saving draft: ' . $e->getMessage();
        }
    }

    /**
     * Submits and stages the proposed Record Series schedule into NAP Form 2.
     * @return void
     */
    public function submitToNapForm2(): void
    {
        $rateCheck = \App\Services\RateLimiterService::check('rdp_create');
        if (!$rateCheck['allowed']) {
            $this->errorMessage = $rateCheck['message'];
            return;
        }

        $this->clearMessages();

        // Bulk modes (Batch, Multi, Hyper) use the unified atomic pipeline
        if ($this->isHyperMode || $this->entryMode !== 'single') {
            if ($this->isHyperMode) {
                $this->snapshotActiveHyperBox();
            }

            $result = $this->buildNormalizedEntries(false);
            if ($result['error'] !== null) {
                $this->showVerificationModal = false;
                $this->errorMessage = $result['error'];
                return;
            }

            try {
                $count = $this->persistNormalizedEntries($result['entries']);
                $label = $count === 1 ? 'Record Series schedule' : "{$count} Record Series schedules";
                $this->successMessage = "{$label} successfully saved and recorded in NAP Form 2! They will be reviewed in the evaluation & approval pipeline before joining the official Record Series catalog.";
                $this->clearForm();
            } catch (\Exception $e) {
                $this->showVerificationModal = false;
                $this->errorMessage = 'Error submitting Record Series: ' . $e->getMessage();
            }
            return;
        }

        $parentTitle = mb_strtoupper(trim($this->series_title));
        if (empty($parentTitle)) {
            $this->errorMessage = 'Record Series Title is required.';
            return;
        }

        foreach ($this->subsections as $idx => $sub) {
            if (empty(trim((string)$sub))) {
                $level = ($idx === 0) ? 'Subsection' : 'Sub-subsection';
                $this->errorMessage = "Please enter a title for {$level} or remove it before submitting.";
                return;
            }
        }

        $status = $this->resolveCurrentSeriesStatus();
        if ($status['is_verified']) {
            $this->errorMessage = "Cannot submit: '{$status['leaf']->series_title}' is already an officially verified record series in the catalog.";
            return;
        }

        if (!$this->is_permanent && empty(trim($this->active_period)) && empty(trim($this->storage_period))) {
            $this->errorMessage = 'Please enter at least an Active Period or a Storage Period (or check Permanent Record Series).';
            return;
        }

        $allTitles = [$parentTitle];
        foreach ($this->subsections as $sub) {
            $trimmed = mb_strtoupper(trim($sub));
            if (!empty($trimmed)) {
                $allTitles[] = $trimmed;
            }
        }

        try {
            DB::beginTransaction();

            $user = Auth::user();
            $userOfficeCode = $user?->details?->office?->office_code ?? $user?->details?->office_code ?? null;

            $retentionId = null;
            $computedTotal = $this->computeTotalPeriod($this->active_period, $this->storage_period, $this->is_permanent);
            $activePeriod = $this->is_permanent ? 'Permanent' : (trim($this->active_period) ?: null);
            $storagePeriod = $this->is_permanent ? 'Permanent' : (trim($this->storage_period) ?: null);
            $totalPeriod = $computedTotal ?: null;

            if ($this->editingSeriesId && count($allTitles) === 1) {
                $existingSeries = DB::table('rdp_record_series')->where('id', $this->editingSeriesId)->first();
                if ($existingSeries && !(bool)($existingSeries->is_verified ?? false)) {
                    $retentionId = $existingSeries->retention_period;
                }
            }

            if (!empty($activePeriod) || !empty($storagePeriod) || !empty($totalPeriod)) {
                $retentionData = [
                    'active_period'  => $activePeriod ?: null,
                    'storage_period' => $storagePeriod ?: null,
                    'total_period'   => $totalPeriod ?: null,
                    'updated_at'     => now(),
                ];

                if ($retentionId) {
                    DB::table('rdp_retention_period')->where('id', $retentionId)->update($retentionData);
                } else {
                    $retentionData['created_at'] = now();
                    $retentionId = DB::table('rdp_retention_period')->insertGetId($retentionData);
                }
            }

            $currentParentId = null;

            foreach ($allTitles as $idx => $t) {
                $isLeaf = ($idx === count($allTitles) - 1);

                if ($idx === 0 && $this->editingSeriesId) {
                    $existing = DB::table('rdp_record_series')->where('id', $this->editingSeriesId)->first();
                } else {
                    $existingQuery = DB::table('rdp_record_series')
                        ->where('series_title', 'ilike', $t)
                        ->where('parent_id', $currentParentId);
                    $this->applySeriesVisibilityScope($existingQuery);
                    $existing = $existingQuery->first();
                }

                // If ancestor is officially verified, protect it!
                if ($existing && (bool)($existing->is_verified ?? false)) {
                    $currentParentId = $existing->id;
                    continue;
                }

                $seriesData = [
                    'series_title'                  => $t,
                    'parent_id'                     => $currentParentId,
                    'retention_period'              => $isLeaf ? $retentionId : null,
                    'is_retention_period_permanent'  => $isLeaf ? $this->is_permanent : false,
                    'is_superseding'                => $isLeaf ? $this->is_superseding : false,
                    'recorded_at_office'            => $userOfficeCode,
                    'created_by'                    => $user?->id,
                    'is_verified'                   => false, // Always false for new proposals staged for NAP Form 2!
                    'is_active'                     => true,
                    'updated_at'                    => now(),
                ];

                if ($existing) {
                    DB::table('rdp_record_series')->where('id', $existing->id)->update($seriesData);
                    $currentParentId = $existing->id;
                } else {
                    $seriesData['created_at'] = now();
                    $currentParentId = DB::table('rdp_record_series')->insertGetId($seriesData);
                }

                if ($isLeaf) {
                    \App\Services\RdpRemarksService::saveForSeries($currentParentId, $this->remarks);
                }
            }

            DB::commit();

            $this->successMessage = "Record Series schedule successfully saved and recorded in NAP Form 2! It will be reviewed in the evaluation & approval pipeline before joining the official Record Series catalog.";
            $this->clearForm();

        } catch (\Exception $e) {
            DB::rollBack();
            $this->errorMessage = 'Error submitting Record Series: ' . $e->getMessage();
        }
    }

    /**
     * Persists record series changes to the database (routes to submitToNapForm2).
     * @return void
     */
    public function saveRecordSeries(): void
    {
        $this->submitToNapForm2();
    }

    /**
     * Supplies view data, query collections, and metrics to the Blade template.
     * @return array
     */
    public function with(): array
    {
        $term = strtolower(trim($this->series_title));

        $parentSuggestionsQuery = DB::table('rdp_record_series')
            ->leftJoin('rdp_record_series_type', 'rdp_record_series.series_type', '=', 'rdp_record_series_type.id')
            ->leftJoin((\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office') . ' as office', 'rdp_record_series.recorded_at_office', '=', 'office.office_code')
            ->select([
                'rdp_record_series.id',
                'rdp_record_series.series_title',
                'rdp_record_series.recorded_at_office',
                'rdp_record_series.is_verified',
                'rdp_record_series_type.shorted_type',
                'office.office_name as recorded_office_name',
            ])
            ->whereNull('rdp_record_series.parent_id');
        $this->applySeriesVisibilityScope($parentSuggestionsQuery);

        if (!empty($term)) {
            $searchTerm = '%' . $term . '%';
            $allMatching = $parentSuggestionsQuery->where('rdp_record_series.series_title', 'ilike', $searchTerm)
                ->limit(50)
                ->get();

            $sorted = $allMatching->sort(function ($a, $b) use ($term) {
                $titleA = strtolower($a->series_title ?? '');
                $titleB = strtolower($b->series_title ?? '');

                $getPriority = function ($title) use ($term) {
                    if ($title === $term) return 1;
                    if (str_starts_with($title, $term)) return 2;
                    if (str_contains($title, ' ' . $term)) return 3;
                    return 4;
                };

                $pA = $getPriority($titleA);
                $pB = $getPriority($titleB);

                if ($pA !== $pB) {
                    return $pA <=> $pB;
                }

                return strcmp($titleA, $titleB);
            })->values();

            $parentSuggestions = $sorted->slice(0, 10);
        } else {
            $parentSuggestions = $parentSuggestionsQuery->orderBy('rdp_record_series.series_title', 'asc')->limit(10)->get();
        }

        return [
            'parentSuggestions' => $parentSuggestions,
        ];
    }
}; ?>

<div class="schedule-form-page" style="padding: 24px; max-width: 1200px; margin: 0 auto;">
    @push('styles')
        @vite(['resources/css/rdp/records-and-disposition-schedule.css'])
    @endpush

    <!-- Premium Header -->
    <div class="rds-page-header">
        <div>
            <h2>Records and Disposition Schedule — Add Series</h2>
            <p>Define and configure Record Series retention schedules</p>
        </div>
        @if($editingSeriesId)
            <button type="button" wire:click="clearForm" class="rds-header-action">
                + Add New Record Series Instead
            </button>
        @endif
    </div>

    <!-- Alert Messages -->
    @if ($successMessage)
        <div class="rds-alert rds-alert-success">
            <span>✅ {{ $successMessage }}</span>
            <button type="button" wire:click="clearMessages" class="rds-alert-close">✕</button>
        </div>
    @endif
    @if ($errorMessage)
        <div class="rds-alert rds-alert-error">
            <span>❌ {{ $errorMessage }}</span>
            <button type="button" wire:click="clearMessages" class="rds-alert-close">✕</button>
        </div>
    @endif

    @php
        $seriesStatus = $this->resolveCurrentSeriesStatus();
        $isLeafVerified = ($entryMode === 'single' && !$isHyperMode) ? (bool)($seriesStatus['is_verified'] ?? false) : false;
        $isSingleLeafVerified = (bool)($seriesStatus['is_verified'] ?? false);
        $hasTitle = !empty(trim($series_title));
        $lastSubVal = !empty($subsections) ? end($subsections) : null;
        $canAddSub = $hasTitle && (empty($subsections) || !empty(trim((string)$lastSubVal)));
        $isBulkWorkflow = $isHyperMode || $entryMode !== 'single';
        $queuedSeriesCount = $this->getTotalQueuedSeriesCount();
    @endphp

    <!-- Main Form Card -->
    <div class="rds-form-card" style="overflow: visible;">
        <!-- Mode Header Bar & Tools Split Dropdown (mirrors Inventory & Appraisal) -->
        <div class="rds-mode-bar">
            <div class="rds-mode-info">
                @if($isHyperMode)
                    <span class="rds-mode-pill is-hyper">
                        HYPER MODE ({{ count($hyperBoxes) }} {{ \Illuminate\Support\Str::plural('BOX', count($hyperBoxes)) }})
                    </span>
                    <span class="rds-mode-desc">
                        Bulk multi-box creation combining Single, Batch, and Multi tools
                    </span>
                @elseif($entryMode === 'multi')
                    <span class="rds-mode-pill is-multi">
                        MULTI ENTRY MODE ({{ count($multiSubsections) }} SUBSECTIONS)
                    </span>
                    <span class="rds-mode-desc">
                        Add multiple sibling subsections under the same Parent Record Series
                    </span>
                @elseif($entryMode === 'batch')
                    <span class="rds-mode-pill is-batch">
                        BATCH ENTRY MODE ({{ count($batchSeriesTitles) }} TITLES)
                    </span>
                    <span class="rds-mode-desc">
                        Add multiple Record Series sharing the same retention period &amp; remarks
                    </span>
                @else
                    <span class="rds-mode-pill is-single">
                        SINGLE ENTRY MODE
                    </span>
                    <span class="rds-mode-desc">
                        Add an individual Record Series retention schedule
                    </span>
                @endif
            </div>

            @if(!$editingSeriesId)
                <div class="rds-mode-actions">
                    {{-- Entry Mode / Tools Split Dropdown Button --}}
                    <div x-data="{ modeOpen: false }" @click.outside="modeOpen = false" style="position: relative; display: inline-flex; vertical-align: middle; z-index: 50;">
                        @php
                            $isHyper = (bool) $isHyperMode;
                            $isSingle = !$isHyper && $entryMode === 'single';
                            $isBatch = !$isHyper && $entryMode === 'batch';
                            $isMulti = !$isHyper && $entryMode === 'multi';

                            if ($isHyper) {
                                $btnBg = '#6d28d9';
                                $btnLabel = 'Hyper Mode (' . count($hyperBoxes) . ' ' . \Illuminate\Support\Str::plural('Box', count($hyperBoxes)) . ')';
                            } elseif ($isBatch) {
                                $btnBg = '#059669';
                                $btnLabel = 'Batch Mode';
                            } elseif ($isMulti) {
                                $btnBg = '#7c3aed';
                                $btnLabel = 'Multi Mode';
                            } else {
                                $btnBg = '#2563eb';
                                $btnLabel = 'Single Mode';
                            }
                        @endphp

                        <!-- Main Mode Action Button -->
                        <button type="button"
                                @click="modeOpen = !modeOpen"
                                style="padding: 7px 14px; font-weight: 700; background: {{ $btnBg }}; color: #ffffff; border: none; border-top-left-radius: 6px; border-bottom-left-radius: 6px; border-top-right-radius: 0; border-bottom-right-radius: 0; cursor: pointer; font-size: 12.5px; border-right: 1px solid rgba(255,255,255,0.25); display: inline-flex; align-items: center; gap: 7px; box-shadow: 0 1px 3px rgba(0,0,0,0.12); transition: background-color 0.15s ease;"
                                title="Current tool: {{ $btnLabel }} (Click to switch tool)">
                            @if($isHyper)
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon>
                                </svg>
                            @elseif($isBatch)
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <line x1="8" y1="6" x2="21" y2="6"></line>
                                    <line x1="8" y1="12" x2="21" y2="12"></line>
                                    <line x1="8" y1="18" x2="21" y2="18"></line>
                                    <line x1="3" y1="6" x2="3.01" y2="6"></line>
                                    <line x1="3" y1="12" x2="3.01" y2="12"></line>
                                    <line x1="3" y1="18" x2="3.01" y2="18"></line>
                                </svg>
                            @elseif($isMulti)
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                                    <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                                </svg>
                            @else
                                <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                    <polyline points="14 2 14 8 20 8"></polyline>
                                    <line x1="16" y1="13" x2="8" y2="13"></line>
                                    <line x1="16" y1="17" x2="8" y2="17"></line>
                                </svg>
                            @endif
                            <span>{{ $btnLabel }}</span>
                        </button>

                        <!-- Right Chevron Toggle Button -->
                        <button type="button"
                                @click="modeOpen = !modeOpen"
                                style="padding: 7px 10px; background: {{ $btnBg }}; color: #ffffff; border: none; border-top-right-radius: 6px; border-bottom-right-radius: 6px; border-top-left-radius: 0; border-bottom-left-radius: 0; cursor: pointer; font-size: 11px; display: inline-flex; align-items: center; justify-content: center; box-shadow: 0 1px 3px rgba(0,0,0,0.12); transition: background-color 0.15s ease;"
                                title="Choose Entry Tool">
                            <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" :style="modeOpen ? 'transform: rotate(180deg);' : ''" style="transition: transform 0.15s ease;">
                                <polyline points="6 9 12 15 18 9"></polyline>
                            </svg>
                        </button>

                        <!-- Mode Selector Dropdown Menu -->
                        <div class="rds-mode-menu" x-show="modeOpen" x-cloak>
                            <button type="button"
                                    class="rds-mode-option is-single {{ $isSingle ? 'is-active' : '' }}"
                                    wire:click="setActiveHyperBoxTool('single')"
                                    @click="modeOpen = false">
                                <span class="rds-mode-option-main">
                                    <span class="rds-mode-option-icon" aria-hidden="true">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                                            <polyline points="14 2 14 8 20 8"></polyline>
                                            <line x1="16" y1="13" x2="8" y2="13"></line>
                                            <line x1="16" y1="17" x2="8" y2="17"></line>
                                        </svg>
                                    </span>
                                    <span class="rds-mode-option-copy">
                                        <span class="rds-mode-option-title">
                                            <span>Single Mode</span>
                                            @if($isSingle)
                                                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                            @endif
                                        </span>
                                        <span class="rds-mode-option-desc">Individual series (Default)</span>
                                    </span>
                                </span>
                                <span class="rds-mode-option-tag">.single</span>
                            </button>

                            <button type="button"
                                    class="rds-mode-option is-batch {{ $isBatch ? 'is-active' : '' }}"
                                    wire:click="setActiveHyperBoxTool('batch')"
                                    @click="modeOpen = false">
                                <span class="rds-mode-option-main">
                                    <span class="rds-mode-option-icon" aria-hidden="true">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                            <line x1="8" y1="6" x2="21" y2="6"></line>
                                            <line x1="8" y1="12" x2="21" y2="12"></line>
                                            <line x1="8" y1="18" x2="21" y2="18"></line>
                                            <line x1="3" y1="6" x2="3.01" y2="6"></line>
                                            <line x1="3" y1="12" x2="3.01" y2="12"></line>
                                            <line x1="3" y1="18" x2="3.01" y2="18"></line>
                                        </svg>
                                    </span>
                                    <span class="rds-mode-option-copy">
                                        <span class="rds-mode-option-title">
                                            <span>Batch Mode</span>
                                            @if($isBatch)
                                                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                            @endif
                                        </span>
                                        <span class="rds-mode-option-desc">Multiple titles with shared retention</span>
                                    </span>
                                </span>
                                <span class="rds-mode-option-tag">.batch</span>
                            </button>

                            <button type="button"
                                    class="rds-mode-option is-multi {{ $isMulti ? 'is-active' : '' }}"
                                    wire:click="setActiveHyperBoxTool('multi')"
                                    @click="modeOpen = false">
                                <span class="rds-mode-option-main">
                                    <span class="rds-mode-option-icon" aria-hidden="true">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                            <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                                            <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                                        </svg>
                                    </span>
                                    <span class="rds-mode-option-copy">
                                        <span class="rds-mode-option-title">
                                            <span>Multi Mode</span>
                                            @if($isMulti)
                                                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                            @endif
                                        </span>
                                        <span class="rds-mode-option-desc">Multiple sibling subsections under parent</span>
                                    </span>
                                </span>
                                <span class="rds-mode-option-tag">.multi</span>
                            </button>

                            <button type="button"
                                    class="rds-mode-option is-hyper {{ $isHyper ? 'is-active' : '' }}"
                                    wire:click="switchToHyperMode"
                                    @click="modeOpen = false">
                                <span class="rds-mode-option-main">
                                    <span class="rds-mode-option-icon" aria-hidden="true" style="color: #7c3aed;">
                                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                            <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon>
                                        </svg>
                                    </span>
                                    <span class="rds-mode-option-copy">
                                        <span class="rds-mode-option-title">
                                            <span>Hyper Mode</span>
                                            @if($isHyper)
                                                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                            @endif
                                        </span>
                                        <span class="rds-mode-option-desc">Bulk multi-box creation combining all tools</span>
                                    </span>
                                </span>
                                <span class="rds-mode-option-tag" style="color: #7c3aed; background: #ede9fe;">.hyper</span>
                            </button>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        <div style="padding: 28px 32px;">
            @if($isHyperMode)
                @include('pages.rdp.add-records.partials.rds-hyper-mode-bar')
            @endif

            {{-- ════════════════════════════════════════════════════════════════
                 MODE 1: SINGLE MODE (Default)
                 ════════════════════════════════════════════════════════════════ --}}
            @if($entryMode === 'single')
            <!-- Parent Record Series Title -->
            <div class="rds-form-row" style="position: relative;" wire:click.outside="$set('showParentDropdown', false)">
                <span class="rds-label rds-label-required">Record Series Title</span>
                <div style="flex: 1; position: relative;">
                    <input type="text"
                           class="rds-input"
                           wire:model.live.debounce.150ms="series_title"
                           wire:focus="$set('showParentDropdown', true)"
                           placeholder="E.G. GATE PASSES, RECEIPTS, FINANCIAL STATEMENTS"
                           style="width: 100%; font-weight: 700;"
                           autocomplete="off">

                    @if($showParentDropdown && count($parentSuggestions) > 0)
                        <div class="rds-autocomplete-dropdown" style="top: 100%; left: 0; right: 0; z-index: 1050;">
                            @foreach($parentSuggestions as $suggestion)
                                <div wire:click="selectParentSuggestion('{{ addslashes($suggestion->series_title) }}')" class="rds-autocomplete-item" style="display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 8px 12px;">
                                    <div style="display: flex; align-items: center; gap: 8px;">
                                        @if(!empty($suggestion->shorted_type))
                                            <span style="font-size: 10.5px; font-weight: 800; background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; padding: 2px 6px; border-radius: 4px; letter-spacing: 0.5px; text-transform: uppercase;">{{ $suggestion->shorted_type }}</span>
                                        @endif
                                        @if(!(bool)($suggestion->is_verified ?? false))
                                            <span style="font-size: 10.5px; font-weight: 800; background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; padding: 2px 6px; border-radius: 4px; letter-spacing: 0.5px; text-transform: uppercase;">UNVERIFIED</span>
                                        @endif
                                        <span style="font-weight: 700; color: {{ !(bool)($suggestion->is_verified ?? false) ? '#b91c1c' : '#0f172a' }};">{{ $suggestion->series_title }}</span>
                                    </div>
                                    @if(!empty($suggestion->recorded_at_office))
                                        <span style="font-size: 10px; font-weight: 700; color: #64748b; background: #f1f5f9; border: 1px solid #cbd5e1; padding: 2px 6px; border-radius: 4px; text-transform: uppercase;">
                                            {{ $suggestion->recorded_office_name ?? $suggestion->recorded_at_office }}
                                        </span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <!-- Subsections with Tree Hierarchy -->
            @foreach($subsections as $index => $sub)
                @php
                    $parentLabel = ($index === 0) 
                        ? ($series_title ? trim($series_title) : 'Parent Series') 
                        : (!empty($subsections[$index - 1]) ? trim($subsections[$index - 1]) : ('Subsection #' . $index));
                @endphp
                <div class="rds-subsection-block"
                     wire:click.outside="$set('activeSubDropdownIndex', null)"
                     style="margin-left: {{ 220 + min($index * 24, 72) }}px; margin-bottom: 14px; position: relative; z-index: {{ max(40 - $index, 10) }};">
                    <!-- Hierarchy context label -->
                    <div style="display: flex; align-items: center; gap: 6px; margin-bottom: 5px; padding-left: 28px; font-size: 11.5px;">
                        <span style="font-weight: 700; color: {{ $index === 0 ? '#2563eb' : '#7c3aed' }};">
                            {{ $index === 0 ? 'Subsection' : 'Sub-subsection #' . ($index + 1) }}
                        </span>
                        <span style="color: #64748b; font-weight: 500;">
                            under <strong style="font-weight: 700; color: #1e293b;">{{ $parentLabel }}</strong>
                        </span>
                    </div>

                    <!-- Row with L-tree connector, input, and remove button -->
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <div style="display: flex; align-items: center; justify-content: center; width: 20px; height: 38px; flex-shrink: 0;" title="{{ $index === 0 ? 'Subsection' : 'Sub-subsection' }}">
                            <svg width="20" height="38" viewBox="0 0 20 38" fill="none">
                                <path d="M 5 0 L 5 19 L 18 19" stroke="{{ $index === 0 ? '#3b82f6' : '#8b5cf6' }}" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" fill="none" />
                            </svg>
                        </div>

                        <div style="flex: 1; position: relative;">
                            <input type="text"
                                   class="rds-input"
                                   wire:model.live="subsections.{{ $index }}"
                                   wire:focus="$set('activeSubDropdownIndex', {{ $index }})"
                                   placeholder="{{ $index === 0 ? 'SUBSECTION TITLE...' : 'SUB-SUBSECTION TITLE...' }}"
                                   style="width: 100%; font-weight: 600;"
                                   autocomplete="off">

                            @php
                                $currentSubSuggestions = $this->getSubSuggestions($index);
                            @endphp

                            @if($activeSubDropdownIndex === $index && count($currentSubSuggestions) > 0)
                                <div class="rds-autocomplete-dropdown" style="top: 100%; left: 0; right: 0; z-index: 1050;">
                                    @foreach($currentSubSuggestions as $suggestion)
                                        <div wire:click="selectSubSuggestion({{ $index }}, '{{ addslashes($suggestion->series_title) }}')" class="rds-autocomplete-item" style="display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 8px 12px;">
                                            <div style="display: flex; align-items: center; gap: 8px;">
                                                @if(!empty($suggestion->shorted_type))
                                                    <span style="font-size: 10.5px; font-weight: 800; background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; padding: 2px 6px; border-radius: 4px; letter-spacing: 0.5px; text-transform: uppercase;">{{ $suggestion->shorted_type }}</span>
                                                @endif
                                                @if(!(bool)($suggestion->is_verified ?? false))
                                                    <span style="font-size: 10.5px; font-weight: 800; background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; padding: 2px 6px; border-radius: 4px; letter-spacing: 0.5px; text-transform: uppercase;">UNVERIFIED</span>
                                                @endif
                                                <span style="font-weight: 700; color: {{ !(bool)($suggestion->is_verified ?? false) ? '#b91c1c' : '#0f172a' }};">{{ $suggestion->series_title }}</span>
                                            </div>
                                            @if(!empty($suggestion->recorded_at_office))
                                                <span style="font-size: 10px; font-weight: 700; color: #64748b; background: #f1f5f9; border: 1px solid #cbd5e1; padding: 2px 6px; border-radius: 4px; text-transform: uppercase;">
                                                    {{ $suggestion->recorded_office_name ?? $suggestion->recorded_at_office }}
                                                </span>
                                            @endif
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        <button type="button" wire:click="removeSubsection({{ $index }})" class="rds-btn rds-btn-danger" style="padding: 0 12px; height: 38px; line-height: 1;" title="Remove this subsection">&times;</button>
                    </div>
                </div>
            @endforeach

            <!-- Add Subsection Button with Restriction Check -->
            <div style="margin-left: {{ 220 + min(count($subsections) * 24, 72) }}px; margin-top: 6px; margin-bottom: 22px;">
                <button type="button" wire:click="addSubsection" class="rds-btn rds-btn-ghost"
                        @if(!$canAddSub) disabled style="opacity: 0.55; cursor: not-allowed;" title="Please enter a title for the current subsection before adding another." @endif>
                    <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M12 5v14M5 12h14"/></svg>
                    {{ count($subsections) === 0 ? '+ Add Subsection (Child)' : '+ Add Sub-subsection (Level ' . (count($subsections) + 2) . ')' }}
                </button>
            </div>

            <!-- Hierarchy Status Notice: Officially Verified (Locked) vs. Proposed for NAP Form 2 -->
            @if($hasTitle && $isSingleLeafVerified)
                <div style="margin-left: 220px; margin-bottom: 24px; background: #eff6ff; border: 1px solid #bfdbfe; border-left: 4px solid #2563eb; border-radius: 8px; padding: 12px 16px; display: flex; align-items: flex-start; gap: 12px;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#2563eb" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink: 0; margin-top: 2px;">
                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                    </svg>
                    <div>
                        <div style="font-size: 13px; font-weight: 700; color: #1e40af; margin-bottom: 3px; display: flex; align-items: center; gap: 8px;">
                            <span>Officially Verified Record Series</span>
                            <span style="font-size: 10px; font-weight: 800; background: #2563eb; color: #ffffff; padding: 2px 7px; border-radius: 9999px; text-transform: uppercase; letter-spacing: 0.5px;">LOCKED</span>
                        </div>
                        <div style="font-size: 12px; color: #1e3a8a; line-height: 1.5;">
                            This Record Series is already officially verified in the catalog. Its retention schedule is strictly enforced and cannot be modified or overwritten from this page.
                        </div>
                    </div>
                </div>
            @elseif($hasTitle && !$isSingleLeafVerified)
                <div style="margin-left: 220px; margin-bottom: 24px; background: #fffbeb; border: 1px solid #fef3c7; border-left: 4px solid #f59e0b; border-radius: 8px; padding: 12px 16px; display: flex; align-items: flex-start; gap: 12px;">
                    <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#d97706" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink: 0; margin-top: 2px;">
                        <circle cx="12" cy="12" r="10"></circle>
                        <line x1="12" y1="8" x2="12" y2="12"></line>
                        <line x1="12" y1="16" x2="12.01" y2="16"></line>
                    </svg>
                    <div>
                        <div style="font-size: 13px; font-weight: 700; color: #92400e; margin-bottom: 3px;">
                            Recorded in NAP Form 2
                        </div>
                        <div style="font-size: 12px; color: #b45309; line-height: 1.5;">
                            This Record Series you chose will be recorded in <strong>NAP Form 2 (Records Disposition Schedule)</strong> as a proposed schedule awaiting evaluation and verification before joining the official catalog.
                        </div>
                    </div>
                </div>
            @endif

            <!-- Permanent Record Toggle -->
            <div class="rds-form-row">
                <span class="rds-label">Permanent Record</span>
                <div style="flex: 1; display: flex; align-items: center; gap: 8px;">
                    <label class="rds-permanent-label" @if($isSingleLeafVerified) style="opacity: 0.7; cursor: not-allowed;" @endif>
                        <input type="checkbox" wire:model.live="is_permanent" {{ $isSingleLeafVerified ? 'disabled' : '' }}>
                        Permanent Record Series
                    </label>
                    <span class="rds-permanent-hint">(Disables period inputs and sets retention to Permanent)</span>
                </div>
            </div>

            <!-- Active Period -->
            <div class="rds-form-row {{ ($is_permanent || $isSingleLeafVerified) ? 'rds-row-disabled' : '' }}">
                <span class="rds-label">Active Period</span>
                <input type="text" class="rds-input" wire:model.live.debounce.200ms="active_period" placeholder="E.G. 6 MONTHS, 1 YEAR" {{ ($is_permanent || $isSingleLeafVerified) ? 'disabled' : '' }}>
            </div>

            <!-- Storage Period -->
            <div class="rds-form-row {{ ($is_permanent || $isSingleLeafVerified) ? 'rds-row-disabled' : '' }}">
                <span class="rds-label">Storage Period</span>
                <input type="text" class="rds-input" wire:model.live.debounce.200ms="storage_period" placeholder="E.G. 1 YEAR, 4 YEARS" {{ ($is_permanent || $isSingleLeafVerified) ? 'disabled' : '' }}>
            </div>

            <!-- Total Period (Computed) -->
            <div class="rds-form-row {{ $is_permanent ? 'rds-row-disabled' : '' }}">
                <span class="rds-label">Total Period</span>
                <div class="rds-computed-box">
                    {{ $this->computeTotalPeriod($active_period, $storage_period, $is_permanent) ?: '— (Auto-calculated)' }}
                </div>
            </div>

            <!-- Remarks -->
            <div class="rds-form-row" style="align-items: flex-start;">
                <span class="rds-label" style="margin-top: 10px;">Remarks</span>
                <textarea class="rds-input" wire:model="remarks" rows="3" placeholder="Enter disposition instructions or remarks..." style="font-family: inherit; text-transform: none !important;" {{ $isSingleLeafVerified ? 'disabled' : '' }}></textarea>
            </div>

            <!-- Auto-Supersede Toggle -->
            <div class="rds-form-row" style="align-items: center;">
                <span class="rds-label">Supersede Policy</span>
                <div style="flex: 1; display: flex; align-items: center; gap: 8px;">
                    <label style="display: flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600; color: #1e3a8a; cursor: {{ $isSingleLeafVerified ? 'not-allowed' : 'pointer' }}; opacity: {{ $isSingleLeafVerified ? '0.7' : '1' }};">
                        <input type="checkbox" wire:model="is_superseding" style="width: 16px; height: 16px; accent-color: #2563eb;" {{ $isSingleLeafVerified ? 'disabled' : '' }}>
                        Auto-Supersede Prior Edition (revises older active records when a newer edition is added)
                    </label>
                </div>
            </div>

            {{-- ════════════════════════════════════════════════════════════════
                 MODE 2: BATCH MODE (Multiple Series Titles + Shared Retention)
                 ════════════════════════════════════════════════════════════════ --}}
            @elseif($entryMode === 'batch')
            <div class="rds-section-title">
                <span class="rds-section-icon">📋</span>
                <span>1. Record Series Titles (Batch List)</span>
            </div>

            <!-- Optional Parent Series Context -->
            <div class="rds-form-row" style="position: relative;" wire:click.outside="$set('showParentDropdown', false)">
                <span class="rds-label">Parent Series <span style="font-weight: 500; color: #64748b;">(Optional)</span></span>
                <div style="flex: 1; position: relative;">
                    <input type="text"
                           class="rds-input"
                           wire:model.live.debounce.150ms="series_title"
                           wire:focus="$set('showParentDropdown', true)"
                           placeholder="LEAVE BLANK FOR TOP-LEVEL SERIES, OR SELECT A PARENT SERIES"
                           style="width: 100%; font-weight: 700;"
                           autocomplete="off">

                    @if($showParentDropdown && count($parentSuggestions) > 0)
                        <div class="rds-autocomplete-dropdown" style="top: 100%; left: 0; right: 0; z-index: 1050;">
                            @foreach($parentSuggestions as $suggestion)
                                <div wire:click="selectParentSuggestion('{{ addslashes($suggestion->series_title) }}')" class="rds-autocomplete-item" style="display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 8px 12px;">
                                    <div style="display: flex; align-items: center; gap: 8px;">
                                        @if(!empty($suggestion->shorted_type))
                                            <span style="font-size: 10.5px; font-weight: 800; background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; padding: 2px 6px; border-radius: 4px; text-transform: uppercase;">{{ $suggestion->shorted_type }}</span>
                                        @endif
                                        @if(!(bool)($suggestion->is_verified ?? false))
                                            <span style="font-size: 10.5px; font-weight: 800; background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; padding: 2px 6px; border-radius: 4px; text-transform: uppercase;">UNVERIFIED</span>
                                        @endif
                                        <span style="font-weight: 700; color: {{ !(bool)($suggestion->is_verified ?? false) ? '#b91c1c' : '#0f172a' }};">{{ $suggestion->series_title }}</span>
                                    </div>
                                    @if(!empty($suggestion->recorded_at_office))
                                        <span style="font-size: 10px; font-weight: 700; color: #64748b; background: #f1f5f9; border: 1px solid #cbd5e1; padding: 2px 6px; border-radius: 4px; text-transform: uppercase;">
                                            {{ $suggestion->recorded_office_name ?? $suggestion->recorded_at_office }}
                                        </span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <!-- Batch Series Titles Rows -->
            <div class="rds-form-row" style="align-items: flex-start;">
                <span class="rds-label rds-label-required" style="margin-top: 10px;">Series Titles</span>
                <div style="flex: 1; display: flex; flex-direction: column; gap: 10px;">
                    @foreach($batchSeriesTitles as $bIdx => $bTitle)
                        @php
                            $bPath = [];
                            if (trim($series_title) !== '') {
                                $bPath[] = trim($series_title);
                            }
                            if (trim((string) $bTitle) !== '') {
                                $bPath[] = trim((string) $bTitle);
                            }
                            $bStatus = !empty($bPath) && trim((string) $bTitle) !== '' ? $this->resolvePathStatus($bPath) : ['is_verified' => false];
                        @endphp
                        <div class="rds-batch-row" wire:key="rds-batch-row-{{ $bIdx }}">
                            <span class="rds-batch-index">#{{ $bIdx + 1 }}</span>
                            <div style="flex: 1; display: flex; flex-direction: column; gap: 4px;">
                                <input type="text"
                                       class="rds-input"
                                       wire:model.live.debounce.200ms="batchSeriesTitles.{{ $bIdx }}"
                                       placeholder="ENTER RECORD SERIES TITLE #{{ $bIdx + 1 }}"
                                       style="width: 100%; font-weight: 600;"
                                       autocomplete="off">
                                @if($bStatus['is_verified'])
                                    <span style="font-size: 11px; font-weight: 700; color: #b91c1c;">
                                        Already officially verified in catalog — cannot overwrite.
                                    </span>
                                @endif
                            </div>
                            <button type="button" wire:click="removeBatchSeriesRow({{ $bIdx }})" class="rds-btn rds-btn-danger" style="padding: 0 12px; height: 38px; line-height: 1;" title="Remove row">&times;</button>
                        </div>
                    @endforeach

                    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;" x-data="{ showPaste: false }">
                        <button type="button" wire:click="addBatchSeriesRow" class="rds-btn rds-btn-ghost">
                            + Add Series Row
                        </button>
                        <button type="button" @click="showPaste = !showPaste" class="rds-btn rds-btn-secondary" style="font-size: 11.5px; padding: 7px 12px;">
                            Paste Multiple Lines
                        </button>

                        <div x-show="showPaste" x-cloak class="rds-paste-box" style="width: 100%;">
                            <div style="font-size: 11.5px; font-weight: 700; color: #334155; margin-bottom: 6px;">
                                Paste Record Series Titles (one per line):
                            </div>
                            <textarea class="rds-input" wire:model="batchBulkPasteText" rows="3" placeholder="e.g.&#10;TRAVEL ORDERS&#10;ITINERARY OF TRAVEL&#10;CERTIFICATE OF APPEARANCE" style="width: 100%; font-family: inherit;"></textarea>
                            <div style="display: flex; justify-content: flex-end; gap: 8px; margin-top: 8px;">
                                <button type="button" @click="showPaste = false" class="rds-btn rds-btn-secondary" style="padding: 6px 12px; font-size: 11.5px;">Cancel</button>
                                <button type="button" wire:click="applyBatchBulkPaste" @click="showPaste = false" class="rds-btn rds-btn-primary" style="padding: 6px 14px; font-size: 11.5px;">Add Lines to Batch</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="rds-section-title" style="margin-top: 26px;">
                <span class="rds-section-icon">⏱️</span>
                <span>2. Shared Retention Schedule (Applied to All Series Above)</span>
            </div>

            <!-- Shared Permanent Toggle -->
            <div class="rds-form-row">
                <span class="rds-label">Permanent Record</span>
                <div style="flex: 1; display: flex; align-items: center; gap: 8px;">
                    <label class="rds-permanent-label">
                        <input type="checkbox" wire:model.live="is_permanent">
                        Permanent Record Series
                    </label>
                    <span class="rds-permanent-hint">(Applies Permanent retention to all titles in this batch)</span>
                </div>
            </div>

            <!-- Shared Active Period -->
            <div class="rds-form-row {{ $is_permanent ? 'rds-row-disabled' : '' }}">
                <span class="rds-label">Active Period</span>
                <input type="text" class="rds-input" wire:model.live.debounce.200ms="active_period" placeholder="E.G. 6 MONTHS, 1 YEAR" {{ $is_permanent ? 'disabled' : '' }}>
            </div>

            <!-- Shared Storage Period -->
            <div class="rds-form-row {{ $is_permanent ? 'rds-row-disabled' : '' }}">
                <span class="rds-label">Storage Period</span>
                <input type="text" class="rds-input" wire:model.live.debounce.200ms="storage_period" placeholder="E.G. 1 YEAR, 4 YEARS" {{ $is_permanent ? 'disabled' : '' }}>
            </div>

            <!-- Shared Total Period -->
            <div class="rds-form-row {{ $is_permanent ? 'rds-row-disabled' : '' }}">
                <span class="rds-label">Total Period</span>
                <div class="rds-computed-box">
                    {{ $this->computeTotalPeriod($active_period, $storage_period, $is_permanent) ?: '— (Auto-calculated)' }}
                </div>
            </div>

            <!-- Shared Remarks -->
            <div class="rds-form-row" style="align-items: flex-start;">
                <span class="rds-label" style="margin-top: 10px;">Remarks</span>
                <textarea class="rds-input" wire:model="remarks" rows="3" placeholder="Shared disposition instructions or remarks..." style="font-family: inherit; text-transform: none !important;"></textarea>
            </div>

            <!-- Shared Auto-Supersede Toggle -->
            <div class="rds-form-row" style="align-items: center;">
                <span class="rds-label">Supersede Policy</span>
                <div style="flex: 1; display: flex; align-items: center; gap: 8px;">
                    <label style="display: flex; align-items: center; gap: 6px; font-size: 13px; font-weight: 600; color: #1e3a8a; cursor: pointer;">
                        <input type="checkbox" wire:model="is_superseding" style="width: 16px; height: 16px; accent-color: #2563eb;">
                        Auto-Supersede Prior Edition (applies to all titles in this batch)
                    </label>
                </div>
            </div>

            {{-- ════════════════════════════════════════════════════════════════
                 MODE 3: MULTI MODE (Shared Parent + Multiple Sibling Subsections)
                 ════════════════════════════════════════════════════════════════ --}}
            @elseif($entryMode === 'multi')
            <div class="rds-section-title">
                <span class="rds-section-icon">🗂️</span>
                <span>1. Shared Parent Record Series</span>
            </div>

            <!-- Required Parent Record Series Title -->
            <div class="rds-form-row" style="position: relative;" wire:click.outside="$set('showParentDropdown', false)">
                <span class="rds-label rds-label-required">Parent Record Series</span>
                <div style="flex: 1; position: relative;">
                    <input type="text"
                           class="rds-input"
                           wire:model.live.debounce.150ms="series_title"
                           wire:focus="$set('showParentDropdown', true)"
                           placeholder="E.G. STUDENT RECORDS, FINANCIAL REPORTS"
                           style="width: 100%; font-weight: 700;"
                           autocomplete="off">

                    @if($showParentDropdown && count($parentSuggestions) > 0)
                        <div class="rds-autocomplete-dropdown" style="top: 100%; left: 0; right: 0; z-index: 1050;">
                            @foreach($parentSuggestions as $suggestion)
                                <div wire:click="selectParentSuggestion('{{ addslashes($suggestion->series_title) }}')" class="rds-autocomplete-item" style="display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 8px 12px;">
                                    <div style="display: flex; align-items: center; gap: 8px;">
                                        @if(!empty($suggestion->shorted_type))
                                            <span style="font-size: 10.5px; font-weight: 800; background: #eff6ff; color: #1d4ed8; border: 1px solid #bfdbfe; padding: 2px 6px; border-radius: 4px; text-transform: uppercase;">{{ $suggestion->shorted_type }}</span>
                                        @endif
                                        @if(!(bool)($suggestion->is_verified ?? false))
                                            <span style="font-size: 10.5px; font-weight: 800; background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; padding: 2px 6px; border-radius: 4px; text-transform: uppercase;">UNVERIFIED</span>
                                        @endif
                                        <span style="font-weight: 700; color: {{ !(bool)($suggestion->is_verified ?? false) ? '#b91c1c' : '#0f172a' }};">{{ $suggestion->series_title }}</span>
                                    </div>
                                    @if(!empty($suggestion->recorded_at_office))
                                        <span style="font-size: 10px; font-weight: 700; color: #64748b; background: #f1f5f9; border: 1px solid #cbd5e1; padding: 2px 6px; border-radius: 4px; text-transform: uppercase;">
                                            {{ $suggestion->recorded_office_name ?? $suggestion->recorded_at_office }}
                                        </span>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>

            <div class="rds-section-title" style="margin-top: 24px;">
                <span class="rds-section-icon">📑</span>
                <span>2. Sibling Subsections (Individual Retention &amp; Remarks)</span>
            </div>

            <div style="display: flex; flex-direction: column; gap: 14px;">
                @foreach($multiSubsections as $mIdx => $mItem)
                    @php
                        $mTitle = trim((string) ($mItem['title'] ?? ''));
                        $mPerm = !empty($mItem['is_permanent']);
                        $mActive = (string) ($mItem['active_period'] ?? '');
                        $mStorage = (string) ($mItem['storage_period'] ?? '');
                        $mTotal = $this->computeTotalPeriod($mActive, $mStorage, $mPerm);
                        $mStatus = ($hasTitle && $mTitle !== '')
                            ? $this->resolvePathStatus([trim($series_title), $mTitle])
                            : ['is_verified' => false];
                    @endphp
                    <div class="rds-multi-card" wire:key="rds-multi-card-{{ $mIdx }}">
                        <div class="rds-multi-card-header">
                            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                                <span class="rds-multi-badge">Subsection #{{ $mIdx + 1 }}</span>
                                @if($hasTitle)
                                    <span style="font-size: 11.5px; color: #64748b;">
                                        under <strong>{{ mb_strtoupper(trim($series_title)) }}</strong>
                                    </span>
                                @endif
                                @if($mStatus['is_verified'])
                                    <span style="font-size: 10.5px; font-weight: 800; background: #fee2e2; color: #b91c1c; padding: 2px 7px; border-radius: 999px;">
                                        VERIFIED — LOCKED
                                    </span>
                                @endif
                            </div>
                            <div style="display: inline-flex; align-items: center; gap: 6px;">
                                <button type="button" wire:click="cloneMultiSubsection({{ $mIdx }})" class="rds-btn rds-btn-secondary" style="padding: 4px 10px; font-size: 11px;" title="Clone retention &amp; remarks into a new sibling row">
                                    Clone Settings
                                </button>
                                <button type="button" wire:click="removeMultiSubsection({{ $mIdx }})" class="rds-btn rds-btn-danger" style="padding: 4px 10px; font-size: 12px;" title="Remove subsection">&times;</button>
                            </div>
                        </div>

                        <div class="rds-multi-grid">
                            <!-- Title -->
                            <div style="grid-column: 1 / -1;">
                                <label class="rds-multi-field-label">Subsection Title <span style="color: #dc2626;">*</span></label>
                                <input type="text"
                                       class="rds-input"
                                       wire:model.live.debounce.200ms="multiSubsections.{{ $mIdx }}.title"
                                       placeholder="E.G. TRANSCRIPT OF RECORDS, GRADE SHEETS"
                                       style="width: 100%; font-weight: 700;"
                                       autocomplete="off">
                            </div>

                            <!-- Permanent + Supersede Checkboxes -->
                            <div style="grid-column: 1 / -1; display: flex; align-items: center; gap: 20px; flex-wrap: wrap;">
                                <label class="rds-permanent-label" style="font-size: 12.5px;">
                                    <input type="checkbox" wire:model.live="multiSubsections.{{ $mIdx }}.is_permanent" wire:change="toggleMultiPermanent({{ $mIdx }})">
                                    Permanent Record Series
                                </label>
                                <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; font-weight: 600; color: #1e3a8a; cursor: pointer;">
                                    <input type="checkbox" wire:model="multiSubsections.{{ $mIdx }}.is_superseding" style="width: 15px; height: 15px; accent-color: #2563eb;">
                                    Auto-Supersede Prior Edition
                                </label>
                            </div>

                            <!-- Active / Storage / Total -->
                            <div class="{{ $mPerm ? 'rds-row-disabled' : '' }}">
                                <label class="rds-multi-field-label">Active Period</label>
                                <input type="text" class="rds-input" wire:model.live.debounce.200ms="multiSubsections.{{ $mIdx }}.active_period" placeholder="E.G. 1 YEAR" style="width: 100%;" {{ $mPerm ? 'disabled' : '' }}>
                            </div>

                            <div class="{{ $mPerm ? 'rds-row-disabled' : '' }}">
                                <label class="rds-multi-field-label">Storage Period</label>
                                <input type="text" class="rds-input" wire:model.live.debounce.200ms="multiSubsections.{{ $mIdx }}.storage_period" placeholder="E.G. 4 YEARS" style="width: 100%;" {{ $mPerm ? 'disabled' : '' }}>
                            </div>

                            <div>
                                <label class="rds-multi-field-label">Total Period</label>
                                <div class="rds-computed-box" style="padding: 9px 12px; font-size: 13px;">
                                    {{ $mTotal ?: '—' }}
                                </div>
                            </div>

                            <!-- Remarks -->
                            <div style="grid-column: 1 / -1;">
                                <label class="rds-multi-field-label">Remarks</label>
                                <textarea class="rds-input" wire:model="multiSubsections.{{ $mIdx }}.remarks" rows="2" placeholder="Disposition instructions or remarks for this subsection..." style="width: 100%; min-height: 54px; font-family: inherit; text-transform: none !important;"></textarea>
                            </div>
                        </div>
                    </div>
                @endforeach

                <div>
                    <button type="button" wire:click="addMultiSubsection" class="rds-btn rds-btn-ghost">
                        + Add Sibling Subsection
                    </button>
                </div>
            </div>
            @endif
        </div>

        <!-- ═══════ ACTIONS BAR ═══════ -->
        <div class="rds-actions-bar">
            @if($isHyperMode)
                <button type="button" wire:click="resetActiveHyperBox" class="rds-btn rds-btn-secondary">RESET BOX #{{ $activeHyperBoxIndex + 1 }}</button>
            @else
                <button type="button" wire:click="clearForm" class="rds-btn rds-btn-secondary">CLEAR FORM</button>
            @endif

            @if($isLeafVerified)
                <button type="button" disabled class="rds-btn rds-btn-secondary" style="opacity: 0.65; cursor: not-allowed; display: inline-flex; align-items: center; gap: 8px; background: #f1f5f9; color: #475569; border: 1.5px solid #cbd5e1;" title="Officially verified record series cannot be modified here.">
                    <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                        <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
                    </svg>
                    RECORD SERIES LOCKED (VERIFIED)
                </button>
            @elseif($isBulkWorkflow)
                <button type="button" wire:click="saveDraft" class="rds-btn rds-btn-secondary">
                    SAVE ALL DRAFTS
                </button>
                <button type="button" wire:click="openVerificationModal" class="rds-btn rds-btn-primary rds-btn-lg">
                    <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M9 11l3 3L22 4"/><path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"/></svg>
                    REVIEW &amp; SUBMIT TO NAP FORM 2 ({{ $queuedSeriesCount }} {{ \Illuminate\Support\Str::plural('SERIES', $queuedSeriesCount) }})
                </button>
            @else
                <button type="button" wire:click="saveDraft" class="rds-btn rds-btn-secondary">SAVE DRAFT</button>
                <button type="button" wire:click="submitToNapForm2" class="rds-btn rds-btn-primary rds-btn-lg">
                    <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>
                    SUBMIT TO NAP FORM 2
                </button>
            @endif
        </div>
    </div>

    {{-- ════════════════════════════════════════════════════════════════
         NAP FORM 2 BULK REVIEW / VERIFICATION MODAL
         ════════════════════════════════════════════════════════════════ --}}
    @if($showVerificationModal)
        <div class="rds-modal-overlay" wire:click.self="closeVerificationModal">
            <div class="rds-modal-card" role="dialog" aria-modal="true" aria-labelledby="rds-review-modal-title">
                <div class="rds-modal-header">
                    <div>
                        <h3 id="rds-review-modal-title" class="rds-modal-title">
                            Review &amp; Verify NAP Form 2 Submission
                        </h3>
                        <p style="margin: 3px 0 0 0; font-size: 12px; color: #64748b;">
                            Please confirm the {{ count($verificationPreviewEntries) }} {{ \Illuminate\Support\Str::plural('Record Series schedule', count($verificationPreviewEntries)) }} below before recording into NAP Form 2.
                        </p>
                    </div>
                    <button type="button" wire:click="closeVerificationModal" class="rds-modal-close" title="Close">&times;</button>
                </div>

                <div class="rds-modal-body">
                    @if($isHyperMode)
                        @php
                            $verHyperSummary = $this->getHyperBoxesSummary();
                            $verHyperTotal = collect($verHyperSummary)->sum('series_count');
                        @endphp
                        <div class="rds-modal-hyper-summary">
                            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 10px; gap: 8px; flex-wrap: wrap;">
                                <div style="font-size: 13px; font-weight: 800; color: #5b21b6; display: flex; align-items: center; gap: 6px;">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="currentColor"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon></svg>
                                    Hyper Mode Bulk Summary ({{ count($verHyperSummary) }} {{ \Illuminate\Support\Str::plural('Box', count($verHyperSummary)) }} &bull; {{ $verHyperTotal }} Total {{ \Illuminate\Support\Str::plural('Series', $verHyperTotal) }})
                                </div>
                                <span style="font-size: 11px; color: #6d28d9; font-weight: 600;">All boxes will be saved together atomically</span>
                            </div>
                            <table class="rds-preview-table" style="margin-bottom: 0;">
                                <thead>
                                    <tr>
                                        <th>Box</th>
                                        <th>Tool</th>
                                        <th>Record Series Summary</th>
                                        <th style="text-align: right;">Series</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($verHyperSummary as $hBox)
                                        <tr>
                                            <td style="font-weight: 700;">Box #{{ $hBox['number'] }}</td>
                                            <td style="text-transform: uppercase; font-size: 11px; font-weight: 700; color: #6d28d9;">.{{ $hBox['mode'] }}</td>
                                            <td style="font-weight: 600;">{{ $hBox['title_summary'] ?: '—' }}</td>
                                            <td style="text-align: right; font-weight: 700;">{{ $hBox['series_count'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    <div style="overflow-x: auto;">
                        <table class="rds-preview-table">
                            <thead>
                                <tr>
                                    <th style="width: 42px; text-align: center;">#</th>
                                    @if($isHyperMode)
                                        <th style="width: 72px;">Box</th>
                                    @endif
                                    <th>Record Series Title &amp; Hierarchy</th>
                                    <th style="width: 100px;">Active</th>
                                    <th style="width: 100px;">Storage</th>
                                    <th style="width: 110px;">Total</th>
                                    <th>Remarks</th>
                                    <th style="width: 90px; text-align: center;">Supersede</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($verificationPreviewEntries as $eIdx => $entry)
                                    <tr>
                                        <td style="text-align: center; font-weight: 700;">{{ $eIdx + 1 }}</td>
                                        @if($isHyperMode)
                                            <td style="font-weight: 700; color: #6d28d9;">Box #{{ $entry['box_number'] }}</td>
                                        @endif
                                        <td style="font-weight: 700;">{{ $entry['path_display'] }}</td>
                                        <td>{{ $entry['active_period'] ?: '—' }}</td>
                                        <td>{{ $entry['storage_period'] ?: '—' }}</td>
                                        <td style="font-weight: 700; color: #1d4ed8;">{{ $entry['total_period'] ?: '—' }}</td>
                                        <td style="font-size: 12px;">{{ trim((string) ($entry['remarks'] ?? '')) !== '' ? $entry['remarks'] : '—' }}</td>
                                        <td style="text-align: center;">
                                            @if(!empty($entry['is_superseding']))
                                                <span style="font-size: 10.5px; font-weight: 700; background: #dbeafe; color: #1d4ed8; padding: 2px 7px; border-radius: 999px;">Yes</span>
                                            @else
                                                <span style="color: #94a3b8;">No</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="rds-modal-footer">
                    <button type="button" wire:click="closeVerificationModal" class="rds-btn rds-btn-secondary">
                        Back to Edit
                    </button>
                    <button type="button" wire:click="submitToNapForm2" wire:loading.attr="disabled" class="rds-btn rds-btn-primary rds-btn-lg">
                        <span wire:loading.remove wire:target="submitToNapForm2">
                            Confirm &amp; Submit All to NAP Form 2 ({{ count($verificationPreviewEntries) }})
                        </span>
                        <span wire:loading wire:target="submitToNapForm2">
                            Submitting...
                        </span>
                    </button>
                </div>
            </div>
        </div>
    @endif
</div>