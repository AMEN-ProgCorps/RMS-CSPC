<?php

namespace App\Traits;

trait WithRdsHyperMode
{
    public string $entryMode = 'single'; // 'single' | 'batch' | 'multi'
    public bool $isHyperMode = false;
    public array $hyperBoxes = [];
    public int $activeHyperBoxIndex = 0;

    // Batch Mode state (multiple Record Series titles sharing one retention schedule)
    public array $batchSeriesTitles = ['', ''];
    public string $batchBulkPasteText = '';

    // Multi Mode state (multiple sibling subsections under one Parent Record Series)
    public array $multiSubsections = [];

    public const RDS_HYPER_MAX_BOXES = 15;

    /**
     * All serializable form properties that belong to a single RDS Hyper Box.
     *
     * @return array<int, string>
     */
    protected function rdsHyperBoxPropertyKeys(): array
    {
        return [
            'entryMode',
            'series_title',
            'subsections',
            'active_period',
            'storage_period',
            'total_period',
            'remarks',
            'is_permanent',
            'is_superseding',
            'batchSeriesTitles',
            'batchBulkPasteText',
            'multiSubsections',
        ];
    }

    /**
     * Build a blank sibling subsection item for Multi Mode.
     *
     * @return array<string, mixed>
     */
    protected function makeBlankMultiSubsection(): array
    {
        return [
            'title'          => '',
            'is_permanent'   => false,
            'active_period'  => '',
            'storage_period' => '',
            'remarks'        => '',
            'is_superseding' => false,
        ];
    }

    /**
     * Build a fresh default Box snapshot for the requested tool mode ('single' | 'batch' | 'multi').
     *
     * @return array<string, mixed>
     */
    protected function makeBlankRdsHyperBox(string $mode = 'single'): array
    {
        $mode = in_array($mode, ['single', 'batch', 'multi'], true) ? $mode : 'single';

        return [
            'entryMode'          => $mode,
            'series_title'       => '',
            'subsections'        => [],
            'active_period'      => '',
            'storage_period'     => '',
            'total_period'       => '',
            'remarks'            => '',
            'is_permanent'       => false,
            'is_superseding'     => false,
            'batchSeriesTitles'  => ['', ''],
            'batchBulkPasteText' => '',
            'multiSubsections'   => [
                $this->makeBlankMultiSubsection(),
                $this->makeBlankMultiSubsection(),
            ],
        ];
    }

    /**
     * Capture the current live form properties as a box snapshot array.
     *
     * @return array<string, mixed>
     */
    protected function captureCurrentBoxSnapshot(): array
    {
        $snapshot = [];
        foreach ($this->rdsHyperBoxPropertyKeys() as $prop) {
            if (property_exists($this, $prop)) {
                $snapshot[$prop] = $this->{$prop};
            }
        }

        return $snapshot;
    }

    /**
     * Save the currently active form fields into $this->hyperBoxes[$this->activeHyperBoxIndex].
     */
    public function snapshotActiveHyperBox(): void
    {
        if (! $this->isHyperMode) {
            return;
        }

        $this->hyperBoxes[$this->activeHyperBoxIndex] = $this->captureCurrentBoxSnapshot();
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
        foreach ($this->rdsHyperBoxPropertyKeys() as $prop) {
            if (property_exists($this, $prop) && array_key_exists($prop, $snapshot)) {
                $this->{$prop} = $snapshot[$prop];
            }
        }

        $this->showParentDropdown = false;
        $this->activeSubDropdownIndex = null;
        $this->activeHyperBoxIndex = $index;
    }

    /**
     * Switch the active tool ('single' | 'batch' | 'multi') both inside and outside Hyper Mode.
     */
    public function setActiveHyperBoxTool(string $mode): void
    {
        if (! in_array($mode, ['single', 'batch', 'multi'], true)) {
            return;
        }

        $this->clearMessages();
        $this->entryMode = $mode;

        if ($mode === 'batch' && count($this->batchSeriesTitles) < 1) {
            $this->batchSeriesTitles = ['', ''];
        }

        if ($mode === 'multi' && count($this->multiSubsections) < 1) {
            $this->multiSubsections = [
                $this->makeBlankMultiSubsection(),
                $this->makeBlankMultiSubsection(),
            ];
        }

        if ($this->isHyperMode) {
            $this->snapshotActiveHyperBox();
        }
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
        $this->editingSeriesId = null;
        $this->isHyperMode = true;
        $this->activeHyperBoxIndex = 0;
        $this->hyperBoxes = [];

        // Capture current form as Box #1
        $this->snapshotActiveHyperBox();

        // Pre-seed Box #2 so the user immediately sees the multi-box workflow
        $this->hyperBoxes[] = $this->makeBlankRdsHyperBox('single');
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

        $this->snapshotActiveHyperBox();
        $this->hydrateHyperBox($index);
        $this->clearMessages();
    }

    /**
     * Add a new Hyper Box using the specified tool mode and switch to it.
     */
    public function addHyperBox(string $mode = 'single'): void
    {
        if (! $this->isHyperMode) {
            $this->switchToHyperMode();
        }

        if (count($this->hyperBoxes) >= self::RDS_HYPER_MAX_BOXES) {
            $this->errorMessage = 'Maximum of ' . self::RDS_HYPER_MAX_BOXES . ' boxes reached in Hyper Mode.';
            return;
        }

        $this->snapshotActiveHyperBox();
        $this->hyperBoxes[] = $this->makeBlankRdsHyperBox($mode);
        $newIndex = count($this->hyperBoxes) - 1;
        $this->hydrateHyperBox($newIndex);
        $this->clearMessages();
    }

    /**
     * Clone an existing Hyper Box into a new box and switch to it.
     */
    public function cloneHyperBox(int $index): void
    {
        if (! $this->isHyperMode || ! isset($this->hyperBoxes[$index])) {
            return;
        }

        if (count($this->hyperBoxes) >= self::RDS_HYPER_MAX_BOXES) {
            $this->errorMessage = 'Maximum of ' . self::RDS_HYPER_MAX_BOXES . ' boxes reached in Hyper Mode.';
            return;
        }

        $this->snapshotActiveHyperBox();
        $cloned = $this->hyperBoxes[$index];
        $this->hyperBoxes[] = $cloned;
        $newIndex = count($this->hyperBoxes) - 1;
        $this->hydrateHyperBox($newIndex);
        $this->clearMessages();
    }

    /**
     * Remove a Hyper Box by index. Exits Hyper Mode if the last box is removed.
     */
    public function removeHyperBox(int $index): void
    {
        if (! $this->isHyperMode || ! isset($this->hyperBoxes[$index])) {
            return;
        }

        $this->snapshotActiveHyperBox();

        if (count($this->hyperBoxes) <= 1) {
            $this->exitHyperMode();
            return;
        }

        unset($this->hyperBoxes[$index]);
        $this->hyperBoxes = array_values($this->hyperBoxes);

        $targetIndex = $this->activeHyperBoxIndex;
        if ($index < $this->activeHyperBoxIndex) {
            $targetIndex = max(0, $this->activeHyperBoxIndex - 1);
        } elseif ($targetIndex >= count($this->hyperBoxes)) {
            $targetIndex = count($this->hyperBoxes) - 1;
        }

        $this->hydrateHyperBox($targetIndex);
        $this->clearMessages();
    }

    /**
     * Reset only the currently active Hyper Box to blank defaults (preserving its tool mode).
     */
    public function resetActiveHyperBox(): void
    {
        if (! $this->isHyperMode) {
            $this->clearForm();
            return;
        }

        $blank = $this->makeBlankRdsHyperBox($this->entryMode);
        $this->hyperBoxes[$this->activeHyperBoxIndex] = $blank;
        $this->hydrateHyperBox($this->activeHyperBoxIndex);
        $this->clearMessages();
    }

    // ─── Batch Mode Row Helpers ──────────────────────────────────────────

    public function addBatchSeriesRow(): void
    {
        $this->batchSeriesTitles[] = '';
        if ($this->isHyperMode) {
            $this->snapshotActiveHyperBox();
        }
    }

    public function removeBatchSeriesRow(int $index): void
    {
        if (isset($this->batchSeriesTitles[$index])) {
            unset($this->batchSeriesTitles[$index]);
            $this->batchSeriesTitles = array_values($this->batchSeriesTitles);
        }

        if (empty($this->batchSeriesTitles)) {
            $this->batchSeriesTitles = [''];
        }

        if ($this->isHyperMode) {
            $this->snapshotActiveHyperBox();
        }
    }

    /**
     * Parse newline-separated titles from $batchBulkPasteText and append them to $batchSeriesTitles.
     */
    public function applyBatchBulkPaste(): void
    {
        $raw = trim($this->batchBulkPasteText);
        if ($raw === '') {
            return;
        }

        $lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
        $parsed = [];
        foreach ($lines as $line) {
            $clean = trim($line);
            if ($clean !== '') {
                $parsed[] = $clean;
            }
        }

        if (empty($parsed)) {
            return;
        }

        // Keep existing non-empty rows, then append parsed titles
        $existing = array_values(array_filter(
            $this->batchSeriesTitles,
            fn ($t) => trim((string) $t) !== ''
        ));

        $this->batchSeriesTitles = array_values(array_merge($existing, $parsed));
        $this->batchBulkPasteText = '';

        if ($this->isHyperMode) {
            $this->snapshotActiveHyperBox();
        }
    }

    // ─── Multi Mode Sibling Subsection Helpers ───────────────────────────

    public function addMultiSubsection(): void
    {
        $this->multiSubsections[] = $this->makeBlankMultiSubsection();
        if ($this->isHyperMode) {
            $this->snapshotActiveHyperBox();
        }
    }

    public function cloneMultiSubsection(int $index): void
    {
        if (! isset($this->multiSubsections[$index])) {
            return;
        }

        $copy = $this->multiSubsections[$index];
        $copy['title'] = '';
        $this->multiSubsections[] = $copy;

        if ($this->isHyperMode) {
            $this->snapshotActiveHyperBox();
        }
    }

    public function removeMultiSubsection(int $index): void
    {
        if (isset($this->multiSubsections[$index])) {
            unset($this->multiSubsections[$index]);
            $this->multiSubsections = array_values($this->multiSubsections);
        }

        if (empty($this->multiSubsections)) {
            $this->multiSubsections = [$this->makeBlankMultiSubsection()];
        }

        if ($this->isHyperMode) {
            $this->snapshotActiveHyperBox();
        }
    }

    public function toggleMultiPermanent(int $index): void
    {
        if (! isset($this->multiSubsections[$index])) {
            return;
        }

        $isPerm = ! empty($this->multiSubsections[$index]['is_permanent']);
        if ($isPerm) {
            $this->multiSubsections[$index]['active_period'] = '';
            $this->multiSubsections[$index]['storage_period'] = '';
        }

        if ($this->isHyperMode) {
            $this->snapshotActiveHyperBox();
        }
    }

    // ─── Summary Helpers for Hyper Bar & Action Labels ───────────────────

    /**
     * Compute how many series entries a box snapshot represents and whether it looks ready.
     *
     * @param  array<string, mixed>  $box
     * @return array{title_summary: string, series_count: int, is_ready: bool}
     */
    protected function summarizeRdsBox(array $box): array
    {
        $mode = $box['entryMode'] ?? 'single';
        $parentTitle = trim((string) ($box['series_title'] ?? ''));

        if ($mode === 'batch') {
            $titles = array_values(array_filter(
                (array) ($box['batchSeriesTitles'] ?? []),
                fn ($t) => trim((string) $t) !== ''
            ));
            $count = count($titles);
            $hasRetention = ! empty($box['is_permanent'])
                || trim((string) ($box['active_period'] ?? '')) !== ''
                || trim((string) ($box['storage_period'] ?? '')) !== '';

            $summary = $parentTitle !== ''
                ? $parentTitle . ' (' . $count . ' ' . ($count === 1 ? 'child' : 'children') . ')'
                : ($count > 0 ? $titles[0] . ($count > 1 ? ' +' . ($count - 1) . ' more' : '') : '');

            return [
                'title_summary' => $summary,
                'series_count'  => $count,
                'is_ready'      => $count > 0 && $hasRetention,
            ];
        }

        if ($mode === 'multi') {
            $items = (array) ($box['multiSubsections'] ?? []);
            $filled = array_values(array_filter(
                $items,
                fn ($item) => trim((string) ($item['title'] ?? '')) !== ''
            ));
            $count = count($filled);
            $allHaveRetention = $count > 0 && collect($filled)->every(function ($item) {
                return ! empty($item['is_permanent'])
                    || trim((string) ($item['active_period'] ?? '')) !== ''
                    || trim((string) ($item['storage_period'] ?? '')) !== '';
            });

            return [
                'title_summary' => $parentTitle,
                'series_count'  => $count,
                'is_ready'      => $parentTitle !== '' && $allHaveRetention,
            ];
        }

        // Single mode
        $subs = array_values(array_filter(
            (array) ($box['subsections'] ?? []),
            fn ($s) => trim((string) $s) !== ''
        ));
        $fullLabel = $parentTitle !== ''
            ? implode(' › ', array_merge([$parentTitle], $subs))
            : '';
        $hasRetention = ! empty($box['is_permanent'])
            || trim((string) ($box['active_period'] ?? '')) !== ''
            || trim((string) ($box['storage_period'] ?? '')) !== '';

        return [
            'title_summary' => $fullLabel,
            'series_count'  => $parentTitle !== '' ? 1 : 0,
            'is_ready'      => $parentTitle !== '' && $hasRetention,
        ];
    }

    /**
     * Build display metadata for every box in Hyper Mode.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getHyperBoxesSummary(): array
    {
        if (! $this->isHyperMode) {
            return [];
        }

        $summary = [];
        foreach ($this->hyperBoxes as $idx => $box) {
            $effectiveBox = ($idx === $this->activeHyperBoxIndex)
                ? $this->captureCurrentBoxSnapshot()
                : $box;

            $meta = $this->summarizeRdsBox($effectiveBox);

            $summary[] = [
                'index'         => $idx,
                'number'        => $idx + 1,
                'mode'          => $effectiveBox['entryMode'] ?? 'single',
                'title_summary' => $meta['title_summary'],
                'series_count'  => $meta['series_count'],
                'is_active'     => $idx === $this->activeHyperBoxIndex,
                'is_ready'      => $meta['is_ready'],
            ];
        }

        return $summary;
    }

    /**
     * Count total Record Series entries queued in the current mode (or across all Hyper Boxes).
     */
    public function getTotalQueuedSeriesCount(): int
    {
        if ($this->isHyperMode) {
            return (int) collect($this->getHyperBoxesSummary())->sum('series_count');
        }

        $meta = $this->summarizeRdsBox($this->captureCurrentBoxSnapshot());
        return $meta['series_count'];
    }
}
