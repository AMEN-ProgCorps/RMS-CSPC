<?php

namespace App\Traits;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

trait WithRdpHyperMode
{
    public bool $isHyperMode = false;
    public array $hyperBoxes = [];
    public array $hyperBoxFiles = [];
    public int $activeHyperBoxIndex = 0;

    public const HYPER_MAX_BOXES = 15;

    /**
     * All serializable form properties that belong to a single Hyper Box.
     *
     * @return array<int, string>
     */
    protected function hyperBoxPropertyKeys(): array
    {
        return [
            'entryMode',
            'isBatchMode',
            'batchItems',
            'batch_start_date',
            'batch_end_date',
            'batch_start_day',
            'batch_start_month',
            'batch_start_year',
            'batch_end_day',
            'batch_end_month',
            'batch_end_year',
            'batch_volume_unit',
            'batch_default_volume',
            'batch_dropdown_expanded',
            'batch_sub_periods',
            'record_series_id',
            'selectedSeriesTitle',
            'selectedSeriesHierarchy',
            'isCustomSeries',
            'selectedSeriesTypeFilter',
            'parentSeriesTitle',
            'subsections',
            'date_covered',
            'description',
            'volume',
            'volume_amount',
            'volume_unit',
            'records_medium',
            'restriction',
            'records_location',
            'frequence_use',
            'duplication',
            'duplicate_offices',
            'duplicate_file_view',
            'spreadToDuplicateOffices',
            'collectiveOffices',
            'time_value',
            'utility_values',
            'retention_period',
            'is_permanent',
            'active_period',
            'storage_period',
            'disposition_provision',
        ];
    }

    /**
     * Build a fresh default Box snapshot for the requested tool mode ('single' | 'batch' | 'multi').
     *
     * @return array<string, mixed>
     */
    protected function makeBlankHyperBox(string $mode = 'single'): array
    {
        $mode = in_array($mode, ['single', 'batch', 'multi'], true) ? $mode : 'single';
        $defaultMedium = $this->getDefaultMediumId();
        $today = Carbon::now()->format('Y-m-d');

        $box = [
            'entryMode'                => $mode,
            'isBatchMode'              => $mode === 'multi',
            'batchItems'               => [],
            'batch_start_date'         => '',
            'batch_end_date'           => '',
            'batch_start_day'          => '',
            'batch_start_month'        => '',
            'batch_start_year'         => '',
            'batch_end_day'            => '',
            'batch_end_month'          => '',
            'batch_end_year'           => '',
            'batch_volume_unit'        => 'papers',
            'batch_default_volume'     => '',
            'batch_dropdown_expanded'  => true,
            'batch_sub_periods'        => [],
            'record_series_id'         => null,
            'selectedSeriesTitle'      => null,
            'selectedSeriesHierarchy'  => [],
            'isCustomSeries'           => false,
            'selectedSeriesTypeFilter' => null,
            'parentSeriesTitle'        => '',
            'subsections'              => [],
            'date_covered'             => $today,
            'description'              => '',
            'volume'                   => '',
            'volume_amount'            => '',
            'volume_unit'              => 'Folder',
            'records_medium'           => $defaultMedium,
            'restriction'              => 'Restricted',
            'records_location'         => '',
            'frequence_use'            => 'Annually',
            'duplication'              => null,
            'duplicate_offices'        => [],
            'duplicate_file_view'      => [],
            'spreadToDuplicateOffices' => false,
            'collectiveOffices'        => [],
            'time_value'               => 'T',
            'utility_values'           => [1],
            'retention_period'         => '',
            'is_permanent'             => false,
            'active_period'            => '',
            'storage_period'           => '',
            'disposition_provision'    => '',
        ];

        if ($mode === 'multi') {
            $box['batchItems'] = [
                $this->makeBlankHyperMultiItem($today, $defaultMedium),
                $this->makeBlankHyperMultiItem($today, $defaultMedium),
            ];
        }

        return $box;
    }

    /**
     * @return array<string, mixed>
     */
    protected function makeBlankHyperMultiItem(string $date, ?int $mediumId): array
    {
        return [
            'description'           => '',
            'date_covered'          => $date,
            'volume'                => '',
            'records_medium'        => $mediumId,
            'restriction'           => 'Restricted',
            'records_location'      => '',
            'frequence_use'         => 'Annually',
            'utility_values'        => [1],
            'time_value'            => 'T',
            'duplicate_offices'     => [],
            'duplicate_file_view'   => [],
            'duplicate_search'      => '',
            'showDuplicateDropdown' => false,
        ];
    }

    /**
     * Save the currently active form fields into $this->hyperBoxes[$this->activeHyperBoxIndex].
     */
    public function snapshotActiveHyperBox(): void
    {
        if (! $this->isHyperMode) {
            return;
        }

        $snapshot = [];
        foreach ($this->hyperBoxPropertyKeys() as $prop) {
            if (property_exists($this, $prop)) {
                $snapshot[$prop] = $this->{$prop};
            }
        }

        $this->hyperBoxes[$this->activeHyperBoxIndex] = $snapshot;
        $this->hyperBoxFiles[$this->activeHyperBoxIndex] = $this->uploadedFile;
    }

    /**
     * Load a Box snapshot from $this->hyperBoxes[$index] into the active form properties.
     */
    public function hydrateHyperBox(int $index): void
    {
        if (! isset($this->hyperBoxes[$index])) {
            return;
        }

        $snapshot = $this->hyperBoxes[$index];
        foreach ($this->hyperBoxPropertyKeys() as $prop) {
            if (property_exists($this, $prop) && array_key_exists($prop, $snapshot)) {
                $this->{$prop} = $snapshot[$prop];
            }
        }

        $this->uploadedFile = $this->hyperBoxFiles[$index] ?? null;
        $this->showBatchModal = false;
        $this->showDuplicateModal = false;
        $this->showLocationDropdown = false;
        $this->showDuplicateDropdown = false;
        $this->activeHyperBoxIndex = $index;
    }

    /**
     * Activate Hyper Mode, preserving current form state as Box #1 and adding Box #2.
     */
    public function switchToHyperMode(): void
    {
        if ($this->isHyperMode) {
            return;
        }

        $this->clearMessages();
        $this->isHyperMode = true;
        $this->activeHyperBoxIndex = 0;
        $this->hyperBoxes = [];
        $this->hyperBoxFiles = [];

        // Capture current form as Box #1
        $this->snapshotActiveHyperBox();

        // Pre-seed Box #2 so the user immediately sees the multi-box workflow
        $this->hyperBoxes[] = $this->makeBlankHyperBox('single');
        $this->hyperBoxFiles[] = null;
    }

    /**
     * Exit Hyper Mode and keep the currently active Box in the standard form.
     */
    public function exitHyperMode(): void
    {
        if (! $this->isHyperMode) {
            return;
        }

        $this->snapshotActiveHyperBox();
        $this->isHyperMode = false;
        $this->hyperBoxes = [];
        $this->hyperBoxFiles = [];
        $this->activeHyperBoxIndex = 0;
    }

    /**
     * Switch the active workspace to another Hyper Box.
     */
    public function selectHyperBox(int $index): void
    {
        if (! $this->isHyperMode || ! isset($this->hyperBoxes[$index])) {
            return;
        }

        if ($index === $this->activeHyperBoxIndex) {
            return;
        }

        $this->clearMessages();
        $this->snapshotActiveHyperBox();
        $this->hydrateHyperBox($index);
    }

    /**
     * Append a new Box in the chosen tool ('single' | 'batch' | 'multi') and focus it.
     */
    public function addHyperBox(string $mode = 'single'): void
    {
        if (! $this->isHyperMode) {
            $this->switchToHyperMode();
            return;
        }

        if (count($this->hyperBoxes) >= self::HYPER_MAX_BOXES) {
            $this->errorMessage = 'Maximum of ' . self::HYPER_MAX_BOXES . ' boxes per Hyper Mode bulk submission reached.';
            return;
        }

        $this->clearMessages();
        $this->snapshotActiveHyperBox();

        $newIndex = count($this->hyperBoxes);
        $this->hyperBoxes[$newIndex] = $this->makeBlankHyperBox($mode);
        $this->hyperBoxFiles[$newIndex] = null;

        $this->hydrateHyperBox($newIndex);
    }

    /**
     * Clone an existing Box's common metadata/tool settings into a new Box and focus it.
     */
    public function cloneHyperBox(int $index): void
    {
        if (! $this->isHyperMode || ! isset($this->hyperBoxes[$index])) {
            return;
        }

        if (count($this->hyperBoxes) >= self::HYPER_MAX_BOXES) {
            $this->errorMessage = 'Maximum of ' . self::HYPER_MAX_BOXES . ' boxes per Hyper Mode bulk submission reached.';
            return;
        }

        $this->clearMessages();
        $this->snapshotActiveHyperBox();

        $source = $this->hyperBoxes[$index];
        $clone = $source;
        $clone['description'] = ! empty($source['description']) ? ($source['description'] . ' (COPY)') : '';

        $newIndex = count($this->hyperBoxes);
        $this->hyperBoxes[$newIndex] = $clone;
        $this->hyperBoxFiles[$newIndex] = null; // Files are not cloned to avoid duplicate uploads

        $this->hydrateHyperBox($newIndex);
    }

    /**
     * Remove a Box from Hyper Mode. Exits Hyper Mode cleanly if only 1 Box remains.
     */
    public function removeHyperBox(int $index): void
    {
        if (! $this->isHyperMode || ! isset($this->hyperBoxes[$index])) {
            return;
        }

        $this->clearMessages();
        $this->snapshotActiveHyperBox();

        $previousActive = $this->activeHyperBoxIndex;

        unset($this->hyperBoxes[$index]);
        unset($this->hyperBoxFiles[$index]);

        $this->hyperBoxes = array_values($this->hyperBoxes);
        $this->hyperBoxFiles = array_values($this->hyperBoxFiles);

        if (count($this->hyperBoxes) <= 1) {
            if (isset($this->hyperBoxes[0])) {
                $this->hydrateHyperBox(0);
            }
            $this->isHyperMode = false;
            $this->hyperBoxes = [];
            $this->hyperBoxFiles = [];
            $this->activeHyperBoxIndex = 0;
            return;
        }

        if ($index < $previousActive) {
            $nextIndex = $previousActive - 1;
        } elseif ($index > $previousActive) {
            $nextIndex = $previousActive;
        } else {
            $nextIndex = min($index, count($this->hyperBoxes) - 1);
        }
        $this->hydrateHyperBox($nextIndex);
    }

    /**
     * Switch the tool ('single' | 'batch' | 'multi') of the currently active Hyper Box.
     */
    public function setActiveHyperBoxTool(string $mode): void
    {
        if ($mode === 'single') {
            $this->switchToSingleMode();
        } elseif ($mode === 'batch') {
            $this->switchToBatchMode();
        } elseif ($mode === 'multi') {
            $this->switchToMultiMode();
        }

        if ($this->isHyperMode) {
            $this->snapshotActiveHyperBox();
        }
    }

    /**
     * Return a lightweight summary of all Hyper Boxes for the UI strip & Verification Modal.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getHyperBoxesSummary(): array
    {
        if (! $this->isHyperMode) {
            return [];
        }

        // Reflect live active box state without mutating state during render
        $boxes = $this->hyperBoxes;
        $activeSnap = [];
        foreach ($this->hyperBoxPropertyKeys() as $prop) {
            if (property_exists($this, $prop)) {
                $activeSnap[$prop] = $this->{$prop};
            }
        }
        $boxes[$this->activeHyperBoxIndex] = $activeSnap;

        $summary = [];
        foreach ($boxes as $idx => $box) {
            $mode = $box['entryMode'] ?? 'single';
            $subPeriodCount = 0;
            if ($mode === 'multi') {
                $recordCount = max(1, count($box['batchItems'] ?? []));
            } elseif ($mode === 'batch') {
                $recordCount = 1;
                $subPeriodCount = count($box['batch_sub_periods'] ?? []);
            } else {
                $recordCount = 1;
            }

            $seriesTitle = trim((string) ($box['selectedSeriesTitle'] ?? ''));
            $hasFile = ($idx === $this->activeHyperBoxIndex)
                ? ! empty($this->uploadedFile)
                : ! empty($this->hyperBoxFiles[$idx]);

            $summary[] = [
                'index'            => $idx,
                'number'           => $idx + 1,
                'mode'             => $mode,
                'series_title'     => $seriesTitle,
                'description'      => trim((string) ($box['description'] ?? '')),
                'record_count'     => $recordCount,
                'sub_period_count' => $subPeriodCount,
                'has_file'         => $hasFile,
                'is_active'        => $idx === $this->activeHyperBoxIndex,
                'is_ready'         => $seriesTitle !== '',
            ];
        }

        return $summary;
    }

    /**
     * Validate every Box in Hyper Mode. On failure, focuses the failing Box and prefixes the error.
     */
    public function validateAllHyperBoxes(bool $requireLocation = true): bool
    {
        if (! $this->isHyperMode) {
            return $this->validateRecordData($requireLocation);
        }

        $this->snapshotActiveHyperBox();
        $originalIndex = $this->activeHyperBoxIndex;

        foreach ($this->hyperBoxes as $idx => $box) {
            $this->hydrateHyperBox($idx);
            if (! $this->validateRecordData($requireLocation)) {
                $boxLabel = 'Box #' . ($idx + 1);
                if (! empty($this->selectedSeriesTitle)) {
                    $boxLabel .= ' (' . $this->selectedSeriesTitle . ')';
                }
                if (! empty($this->errorMessage) && ! str_starts_with($this->errorMessage, 'Box #')) {
                    $this->errorMessage = $boxLabel . ': ' . $this->errorMessage;
                }
                $this->dispatch('scroll-to-top');
                return false;
            }
        }

        // Restore user's previously selected box when all boxes pass
        $this->hydrateHyperBox($originalIndex);
        return true;
    }

    /**
     * Execute atomic bulk creation across all Hyper Boxes inside one DB transaction.
     */
    protected function executeHyperCreate(): void
    {
        $rateCheck = \App\Services\RateLimiterService::check('rdp_create');
        if (! $rateCheck['allowed']) {
            $this->errorMessage = $rateCheck['message'];
            $this->dispatch('scroll-to-top');
            return;
        }

        if (! $this->validateAllHyperBoxes()) {
            return;
        }

        $this->clearMessages();
        $this->snapshotActiveHyperBox();

        $boxCount = count($this->hyperBoxes);
        $totalRecords = 0;
        $failingBoxNum = 1;

        try {
            DB::beginTransaction();

            foreach ($this->hyperBoxes as $idx => $box) {
                $failingBoxNum = $idx + 1;
                $this->hydrateHyperBox($idx);
                $mode = $this->entryMode;
                $boxRecords = $mode === 'multi'
                    ? count(array_filter($this->batchItems, fn ($i) => trim((string) ($i['description'] ?? '')) !== ''))
                    : 1;

                $this->createRecord(true);
                $totalRecords += max(1, $boxRecords);
            }

            DB::commit();

            $this->isHyperMode = false;
            $this->hyperBoxes = [];
            $this->hyperBoxFiles = [];
            $this->activeHyperBoxIndex = 0;
            $this->resetFormFields();

            $this->successMessage = "Hyper Mode bulk creation succeeded! {$totalRecords} "
                . \Illuminate\Support\Str::plural('record', $totalRecords)
                . " created across {$boxCount} "
                . \Illuminate\Support\Str::plural('box', $boxCount) . '.';
            $this->dispatch('scroll-to-top');
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->errorMessage = "Hyper Mode bulk creation failed on Box #{$failingBoxNum}: " . $e->getMessage();
            $this->dispatch('scroll-to-top');
        }
    }

    /**
     * Execute atomic bulk draft saving across all Hyper Boxes (1 draft per Box).
     */
    protected function executeHyperSaveDraft(): void
    {
        $rateCheck = \App\Services\RateLimiterService::check('rdp_create');
        if (! $rateCheck['allowed']) {
            $this->isSavingDraft = false;
            $this->errorMessage = $rateCheck['message'];
            $this->dispatch('scroll-to-top');
            return;
        }

        if (! $this->validateAllHyperBoxes()) {
            $this->isSavingDraft = false;
            return;
        }

        $this->clearMessages();
        $this->snapshotActiveHyperBox();

        $boxCount = count($this->hyperBoxes);
        $failingBoxNum = 1;

        try {
            DB::beginTransaction();

            foreach ($this->hyperBoxes as $idx => $box) {
                $failingBoxNum = $idx + 1;
                $this->hydrateHyperBox($idx);
                $this->saveDraft(true);
            }

            DB::commit();

            $this->showVerificationModal = false;
            $this->isHyperMode = false;
            $this->hyperBoxes = [];
            $this->hyperBoxFiles = [];
            $this->activeHyperBoxIndex = 0;
            $this->resetFormFields();

            $this->successMessage = "Hyper Mode drafts saved! {$boxCount} "
                . \Illuminate\Support\Str::plural('draft', $boxCount)
                . ' saved successfully.';
            $this->dispatch('scroll-to-top');
        } catch (\Throwable $e) {
            DB::rollBack();
            $this->errorMessage = "Failed to save Hyper Mode drafts on Box #{$failingBoxNum}: " . $e->getMessage();
            $this->dispatch('scroll-to-top');
        } finally {
            $this->isSavingDraft = false;
        }
    }
}
