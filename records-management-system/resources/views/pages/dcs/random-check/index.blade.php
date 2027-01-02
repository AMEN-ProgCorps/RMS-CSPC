{{--
  DCS PAGE: Admin Random Check
  FILE: resources/views/pages/dcs/random-check/index.blade.php
  DEBUG: RandomCheckHelper
--}}
<?php

/**
 * DCS file: Admin Random Check schedule and results. Visits are June and December.
 */

use App\Helpers\RandomCheckHelper;
use App\Helpers\RegisterQueryHelper;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
    public bool $ready = false;

    public string $screen = 'home';

    public int $selectedYear = 0;

    public string $selectedCycle = 'june';

    public int $selectedOfficeId = 0;

    public string $selectedOfficeLabel = '';

    public ?int $checkId = null;

    /** @var list<array<string, mixed>> */
    public array $rows = [];

    public int $poolSize = 0;

    public string $conductedBy = '';

    public string $testedBy = '';

    public string $checkDate = '';

    public bool $locked = false;

    public bool $isDraft = true;

    public string $rowFilter = 'all';

    /** Offices list filter on year screen: all | finalized | draft */
    public string $officeStatusFilter = 'all';

    public bool $showSchedule = false;

    public int $scheduleYear = 0;

    public string $scheduleCycle = 'june';

    public int $scheduleOfficeId = 0;

    public string $scheduleOfficeLabel = '';

    public string $scheduleDate = '';

    public bool $scheduleNotify = true;

    public string $scheduleSearch = '';

    public bool $showCompare = false;

    public string $compareFilter = 'actions';

    public ?int $compareCheckId = null;

    public string $notice = '';

    public string $noticeType = 'info';

    public string $scheduleError = '';

    public bool $showOfficePicker = false;

    /**
     * Initializes component state, authorization gates, and default configurations.
     * @return void
     */
    public function mount(): void
    {
        RandomCheckHelper::assertCanAccess();
        $this->selectedYear = (int) now()->format('Y');
        $this->selectedCycle = RandomCheckHelper::defaultCycle($this->selectedYear);
        $this->scheduleYear = $this->selectedYear;
        $this->scheduleCycle = $this->selectedCycle;
        $this->scheduleDate = now()->addDays(RandomCheckHelper::noticeLeadDays())->format('Y-m-d');
        $this->conductedBy = RegisterQueryHelper::currentUserDisplayName();
        $this->checkDate = now()->format('Y-m-d');
    }

    /**
     * Displays the year dialog or panel.
     *
     * @param int $year
     * @param string $cycle
     *
     * @return void
     */
    public function openYear(int $year, string $cycle = ''): void
    {
        RandomCheckHelper::assertCanAccess();
        $this->selectedYear = $year;
        $this->selectedCycle = $cycle !== ''
            ? RandomCheckHelper::normalizeCycle($cycle)
            : RandomCheckHelper::defaultCycle($year);
        $this->screen = 'year';
        $this->resetWork();
        $this->notice = '';
    }

    /**
     * Selects cycle and populates the details panel.
     *
     * @param string $cycle
     *
     * @return void
     */
    public function selectCycle(string $cycle): void
    {
        $this->selectedCycle = RandomCheckHelper::normalizeCycle($cycle);
    }

    /**
     * Backs home.
     * @return void
     */
    public function backHome(): void
    {
        $this->screen = 'home';
        $this->resetWork();
        $this->notice = '';
    }

    /**
     * Backs year.
     * @return void
     */
    public function backYear(): void
    {
        $this->screen = 'year';
        $this->resetWork();
        $this->notice = '';
    }

    /**
     * Displays the office dialog or panel.
     *
     * @param int $officeId
     * @param string $label
     *
     * @return void
     */
    public function openOffice(int $officeId, string $label = ''): void
    {
        RandomCheckHelper::assertCanAccess();
        $meta = RandomCheckHelper::officeMeta($officeId);
        $this->selectedOfficeId = $officeId;
        $this->selectedOfficeLabel = $label !== '' ? $label : $meta['label'];
        $this->showCompare = false;
        $this->compareCheckId = null;
        $this->rowFilter = 'all';

        $status = RandomCheckHelper::officeStatusMap($this->selectedYear, $this->selectedCycle)[$officeId] ?? null;
        if ($status && ! empty($status['check_id'])) {
            $this->hydrateCheck((int) $status['check_id']);

            return;
        }

        $this->noticeType = 'info';
        $this->notice = 'This office is not scheduled yet for '
            . RandomCheckHelper::cycleLabel($this->selectedCycle)
            . ' ' . $this->selectedYear
            . '. Use Schedule Random Check, then pick an office.';
        $this->openSchedule();
    }

    /**
     * Displays the check dialog or panel.
     *
     * @param int $id
     *
     * @return void
     */
    public function openCheck(int $id): void
    {
        RandomCheckHelper::assertCanAccess();
        $this->hydrateCheck($id);
    }

    /**
     * Lifecycle hook executed after updating the show schedule property.
     *
     * @param mixed $value
     *
     * @return void
     */
    public function updatedShowSchedule($value): void
    {
        if ($value) {
            $this->prepareScheduleForm();
        }
    }

    /**
     * Displays the schedule dialog or panel.
     * @return void
     */
    public function openSchedule(): void
    {
        RandomCheckHelper::assertCanAccess();
        $this->prepareScheduleForm();
        $this->showSchedule = true;
    }

    /**
     * Closes or dismisses the schedule.
     * @return void
     */
    public function closeSchedule(): void
    {
        $this->showSchedule = false;
        $this->scheduleError = '';
        $this->showOfficePicker = false;
        $this->clearScheduleOffice();
    }

    /**
     * Prepares schedule form.
     * @return void
     */
    private function prepareScheduleForm(): void
    {
        $this->scheduleYear = $this->selectedYear ?: (int) now()->format('Y');
        $this->scheduleCycle = $this->selectedCycle ?: RandomCheckHelper::defaultCycle($this->scheduleYear);
        $this->scheduleDate = now()->addDays(RandomCheckHelper::noticeLeadDays())->format('Y-m-d');
        $this->scheduleSearch = '';
        $this->scheduleError = '';
        $this->showOfficePicker = false;
        $this->clearScheduleOffice();
    }

    /**
     * Resets schedule office and clears active selections.
     * @return void
     */
    public function clearScheduleOffice(): void
    {
        $this->scheduleOfficeId = 0;
        $this->scheduleOfficeLabel = '';
    }

    /**
     * Lifecycle hook executed after updating the schedule year property.
     * @return void
     */
    public function updatedScheduleYear(): void
    {
        $this->clearScheduleOffice();
    }

    /**
     * Lifecycle hook executed after updating the schedule cycle property.
     * @return void
     */
    public function updatedScheduleCycle(): void
    {
        $this->clearScheduleOffice();
    }

    /**
     * Selects schedule office and populates the details panel.
     *
     * @param int $officeId
     * @param string $label
     *
     * @return void
     */
    public function selectScheduleOffice(int $officeId, string $label): void
    {
        $this->scheduleOfficeId = $officeId;
        $this->scheduleOfficeLabel = $label;
        $this->scheduleSearch = '';
        $this->scheduleError = '';
        $this->showOfficePicker = false;
    }

    /**
     * Selects random office and populates the details panel.
     * @return void
     */
    public function pickRandomOffice(): void
    {
        RandomCheckHelper::assertCanAccess();
        $this->scheduleError = '';
        $picked = RandomCheckHelper::pickRandomOffice($this->scheduleYear, $this->scheduleCycle);
        if (! $picked) {
            $this->scheduleError = 'Every distribution office already has a '
                . RandomCheckHelper::cycleLabel($this->scheduleCycle)
                . ' for ' . $this->scheduleYear . '.';

            return;
        }
        $this->scheduleOfficeId = (int) $picked['office_id'];
        $this->scheduleOfficeLabel = (string) $picked['label'];
        $this->showOfficePicker = false;
    }

    /**
     * Submits and processes schedule.
     * @return void
     */
    public function confirmSchedule(): void
    {
        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
            $this->dispatch('dcs-working-hours-blocked');
            return;
        }
        RandomCheckHelper::assertCanAccess();
        $this->scheduleError = '';
        if ($this->scheduleOfficeId < 1) {
            $this->scheduleError = 'Pick a random office first.';

            return;
        }

        $result = RandomCheckHelper::scheduleVisit(
            $this->scheduleOfficeId,
            $this->scheduleYear,
            $this->scheduleCycle,
            $this->scheduleDate,
            $this->scheduleNotify,
            true
        );

        if (! ($result['ok'] ?? false)) {
            $this->scheduleError = (string) ($result['message'] ?? 'Could not schedule this visit.');

            return;
        }

        $this->showSchedule = false;
        $this->scheduleError = '';
        $this->showOfficePicker = false;
        $this->selectedYear = $this->scheduleYear;
        $this->selectedCycle = RandomCheckHelper::normalizeCycle($this->scheduleCycle);
        $this->noticeType = ($result['short_notice'] ?? false) ? 'info' : 'ok';
        $this->notice = (string) $result['message'];

        if (! empty($result['check_id'])) {
            $this->hydrateCheck((int) $result['check_id']);
        } else {
            $this->screen = 'year';
        }
    }

    /**
     * Persists draft changes to the database.
     * @return void
     */
    public function saveDraft(): void
    {
        $this->persist(true);
    }

    /**
     * Finalizes action.
     * @return void
     */
    public function finalize(): void
    {
        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
            $this->dispatch('dcs-working-hours-blocked');
            return;
        }
        $this->persist(false);
    }

    /**
     * Sets the active availability.
     *
     * @param int $index
     * @param string $value
     *
     * @return void
     */
    public function setAvailability(int $index, string $value): void
    {
        $this->patchRowFlag($index, 'availability', $value);
    }

    /**
     * Sets the active compliance.
     *
     * @param int $index
     * @param string $value
     *
     * @return void
     */
    public function setCompliance(int $index, string $value): void
    {
        $this->patchRowFlag($index, 'compliance_status', $value);
    }

    /**
     * Toggles the office picker setting or state.
     * @return void
     */
    public function toggleOfficePicker(): void
    {
        $this->showOfficePicker = ! $this->showOfficePicker;
    }

    /**
     * Patchs row flag.
     *
     * @param int $index
     * @param string $field
     * @param string $value
     *
     * @return void
     */
    private function patchRowFlag(int $index, string $field, string $value): void
    {
        if ($this->locked || ! isset($this->rows[$index])) {
            return;
        }

        $rows = $this->rows;
        $current = (string) ($rows[$index][$field] ?? '');
        $rows[$index][$field] = $current === $value ? '' : $value;
        $this->rows = $rows;
    }

    /**
     * Toggles the compare setting or state.
     * @return void
     */
    public function toggleCompare(): void
    {
        RandomCheckHelper::assertCanAccess();
        if ($this->selectedOfficeId < 1) {
            return;
        }
        $this->showCompare = ! $this->showCompare;
        if ($this->showCompare && ! $this->compareCheckId) {
            $prev = RandomCheckHelper::previousCheckForOffice(
                $this->selectedOfficeId,
                $this->selectedYear,
                $this->selectedCycle
            );
            $this->compareCheckId = $prev['id'] ?? null;
            if (! $this->compareCheckId) {
                $this->showCompare = false;
                $this->noticeType = 'info';
                $this->notice = 'No previous random check was found for this office.';
            }
        }
    }

    /**
     * Export finalized visit as PDF or Excel (uses the active row filter).
     *
     * @param  'pdf'|'excel'  $format
     * @param  ?string  $filter
     */
    public function exportResult(string $format = 'pdf', ?string $filter = null)
    {
        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
            $this->dispatch('dcs-working-hours-blocked');
            return null;
        }
        RandomCheckHelper::assertCanAccess();
        if (! $this->checkId) {
            return null;
        }

        $format = in_array($format, ['pdf', 'excel'], true) ? $format : 'pdf';
        $filter = in_array($filter, ['all', 'actions', 'not_complied'], true)
            ? $filter
            : (in_array($this->rowFilter, ['all', 'actions', 'not_complied'], true) ? $this->rowFilter : 'all');

        // Validate only — binary download is via GET route (avoids Livewire UTF-8 crash).
        $check = RandomCheckHelper::loadCheck((int) $this->checkId);
        if (! $check) {
            $this->noticeType = 'err';
            $this->notice = 'Random check not found.';

            return null;
        }
        if (! empty($check['is_draft'])) {
            $this->noticeType = 'err';
            $this->notice = 'Finalize the visit before exporting the result.';

            return null;
        }

        $routeName = $format === 'excel'
            ? 'dcs.random-check.export-excel'
            : 'dcs.random-check.export-pdf';

        $this->noticeType = 'ok';
        $this->notice = $format === 'excel'
            ? 'Excel downloaded.'
            : 'PDF downloaded.';

        $this->dispatch('rc-download-export', url: route($routeName, [
            'id' => (int) $this->checkId,
            'filter' => $filter,
        ]));

        return null;
    }

    /** @deprecated Use exportResult('pdf') */
    public function shareOffice(?string $filter = null)
    {
        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
            $this->dispatch('dcs-working-hours-blocked');
            return null;
        }
        return $this->exportResult('pdf', $filter);
    }

    public function loadRandomCheck(): void
    {
        $this->ready = true;
    }

    /**
     * Supplies view data, query collections, and metrics to the Blade template.
     * @return array
     */
    public function with(): array
    {
        if (! $this->ready) {
            return [
                'yearSummaries' => [],
                'clusterOffices' => [],
                'officeStatusCounts' => ['all' => 0, 'finalized' => 0, 'draft' => 0],
                'scheduleClusters' => [],
                'visibleRows' => [],
                'actionCount' => 0,
                'compare' => null,
                'activeSchedule' => null,
                'yearForWindow' => $this->selectedYear ?: (int) now()->format('Y'),
                'minNoticeDate' => now()->addDays(RandomCheckHelper::noticeLeadDays())->format('Y-m-d'),
                'scheduleWindowError' => null,
            ];
        }

        $years = RandomCheckHelper::yearSummaries();
        $clusterOffices = $this->screen === 'year'
            ? $this->filterClusterOffices(
                RandomCheckHelper::officesByCluster($this->selectedYear, $this->selectedCycle, true),
                $this->officeStatusFilter
            )
            : [];
        $officeStatusCounts = $this->screen === 'year'
            ? $this->countOfficeStatuses(
                RandomCheckHelper::officesByCluster($this->selectedYear, $this->selectedCycle, true)
            )
            : ['all' => 0, 'finalized' => 0, 'draft' => 0];

        $scheduleClusters = ($this->showSchedule && $this->showOfficePicker)
            ? $this->filterScheduleClusters(RandomCheckHelper::officesByCluster($this->scheduleYear, $this->scheduleCycle, false))
            : [];

        $visibleRows = $this->filteredRows($this->rows, $this->rowFilter);
        $actionCount = count($this->filteredRows($this->rows, 'actions'));

        $compare = null;
        if ($this->showCompare && $this->compareCheckId) {
            $compare = RandomCheckHelper::loadCheck((int) $this->compareCheckId);
            if ($compare) {
                $compare['rows'] = $this->filteredRows($compare['rows'] ?? [], $this->compareFilter);
            }
        }

        $yearForWindow = $this->selectedYear ?: (int) now()->format('Y');
        $minNoticeDate = now()->addDays(RandomCheckHelper::noticeLeadDays())->format('Y-m-d');

        return [
            'yearSummaries' => $years,
            'clusterOffices' => $clusterOffices,
            'officeStatusCounts' => $officeStatusCounts,
            'scheduleClusters' => $scheduleClusters,
            'visibleRows' => $visibleRows,
            'actionCount' => $actionCount,
            'compare' => $compare,
            'cycleLabel' => RandomCheckHelper::cycleLabel($this->selectedCycle),
            'cycleWindow' => $this->selectedYear > 0
                ? RandomCheckHelper::cycleWindow($this->selectedYear, $this->selectedCycle)
                : '',
            'juneWindow' => RandomCheckHelper::cycleWindow($yearForWindow, 'june'),
            'decemberWindow' => RandomCheckHelper::cycleWindow($yearForWindow, 'december'),
            'minNoticeDate' => $minNoticeDate,
            'reportUrlActions' => $this->checkId
                ? route('dcs.random-check.report', ['id' => $this->checkId, 'filter' => 'actions'])
                : '#',
            'reportUrlAll' => $this->checkId
                ? route('dcs.random-check.report', ['id' => $this->checkId, 'filter' => 'all'])
                : '#',
            'canAccess' => RegisterQueryHelper::canAccessDcsModule('random_check'),
        ];
    }

    /**
     * Saves changes to the database.
     *
     * @param bool $asDraft
     *
     * @return void
     */
    private function persist(bool $asDraft): void
    {
        RandomCheckHelper::assertCanAccess();
        if ($this->locked && ! $asDraft) {
            $this->noticeType = 'err';
            $this->notice = 'This random check is already finalized.';

            return;
        }
        if ($this->locked) {
            $this->noticeType = 'info';
            $this->notice = 'Finalized visits cannot be edited.';

            return;
        }

        $result = RandomCheckHelper::saveCheck(
            $this->selectedOfficeId,
            $this->rows,
            $this->checkId,
            $this->poolSize,
            $asDraft,
            $this->selectedYear,
            $this->selectedCycle,
            $this->checkDate,
            $this->conductedBy,
            $this->testedBy
        );

        if (! ($result['ok'] ?? false)) {
            $this->noticeType = 'err';
            $this->notice = (string) ($result['message'] ?? 'Save failed.');

            return;
        }

        $this->checkId = (int) ($result['id'] ?? 0);
        $this->isDraft = $asDraft;
        $this->locked = ! $asDraft;
        $this->noticeType = 'ok';
        $this->notice = (string) ($result['message'] ?? 'Saved.');
    }

    /**
     * Hydrates check.
     *
     * @param int $id
     *
     * @return void
     */
    private function hydrateCheck(int $id): void
    {
        $check = RandomCheckHelper::loadCheck($id);
        if (! $check) {
            $this->noticeType = 'err';
            $this->notice = 'Random check not found.';

            return;
        }

        $this->checkId = (int) $check['id'];
        $this->selectedOfficeId = (int) $check['office_id'];
        $this->selectedOfficeLabel = (string) $check['office_label'];
        $this->selectedYear = (int) ($check['year'] ?? $this->selectedYear);
        $this->selectedCycle = RandomCheckHelper::normalizeCycle((string) ($check['cycle'] ?? $this->selectedCycle));
        $this->poolSize = (int) ($check['pool_size'] ?? count($check['rows']));
        $this->rows = $check['rows'];
        $this->conductedBy = (string) ($check['conducted_by'] ?: RegisterQueryHelper::currentUserDisplayName());
        $this->testedBy = (string) ($check['tested_by'] ?? '');
        $this->checkDate = (string) ($check['check_date'] ?: now()->format('Y-m-d'));
        $this->isDraft = (bool) $check['is_draft'];
        $this->locked = (bool) $check['locked'];
        $this->screen = 'work';
        $this->notice = $this->locked
            ? 'This visit is locked. Previous-year results stay as they were recorded.'
            : '';
        $this->noticeType = 'info';
    }

    /**
     * Resets work and clears active selections.
     * @return void
     */
    private function resetWork(): void
    {
        $this->selectedOfficeId = 0;
        $this->selectedOfficeLabel = '';
        $this->checkId = null;
        $this->rows = [];
        $this->poolSize = 0;
        $this->locked = false;
        $this->isDraft = true;
        $this->showCompare = false;
        $this->compareCheckId = null;
        $this->testedBy = '';
        $this->conductedBy = RegisterQueryHelper::currentUserDisplayName();
        $this->checkDate = now()->format('Y-m-d');
        $this->rowFilter = 'all';
    }

    /**
     * @param  list<array<string,mixed>>  $rows
     * @return list<array<string,mixed>>
     */
    private function filteredRows(array $rows, string $filter): array
    {
        if ($filter === 'actions') {
            return array_values(array_filter(
                $rows,
                fn ($row) => trim((string) ($row['recommended_actions'] ?? '')) !== ''
            ));
        }
        if ($filter === 'not_complied') {
            return array_values(array_filter(
                $rows,
                fn ($row) => ($row['compliance_status'] ?? '') === 'not_complied'
            ));
        }

        return array_values($rows);
    }

    /**
     * @param  list<array{cluster_name?:string,offices?:list<array<string,mixed>>}>  $clusters
     * @return list<array{cluster_name?:string,offices:list<array<string,mixed>>}>
     */
    private function filterClusterOffices(array $clusters, string $statusFilter): array
    {
        if (! in_array($statusFilter, ['finalized', 'draft'], true)) {
            return $clusters;
        }

        $out = [];
        foreach ($clusters as $cluster) {
            $offices = array_values(array_filter(
                $cluster['offices'] ?? [],
                fn ($office) => ($office['status'] ?? '') === $statusFilter
            ));
            if ($offices === []) {
                continue;
            }
            $cluster['offices'] = $offices;
            $out[] = $cluster;
        }

        return $out;
    }

    /**
     * @param  list<array{offices?:list<array<string,mixed>>}>  $clusters
     * @return array{all:int,finalized:int,draft:int}
     */
    private function countOfficeStatuses(array $clusters): array
    {
        $counts = ['all' => 0, 'finalized' => 0, 'draft' => 0];
        foreach ($clusters as $cluster) {
            foreach ($cluster['offices'] ?? [] as $office) {
                $counts['all']++;
                $status = (string) ($office['status'] ?? '');
                if ($status === 'finalized') {
                    $counts['finalized']++;
                } elseif ($status === 'draft') {
                    $counts['draft']++;
                }
            }
        }

        return $counts;
    }

    /**
     * @param  list<array<string,mixed>>  $groups
     * @return list<array<string,mixed>>
     */
    private function filterScheduleClusters(array $groups): array
    {
        $needle = mb_strtolower(trim($this->scheduleSearch));
        if ($needle === '') {
            return $groups;
        }
        $out = [];
        foreach ($groups as $group) {
            $offices = array_values(array_filter(
                $group['offices'] ?? [],
                function ($office) use ($needle) {
                    $hay = mb_strtolower(($office['office_name'] ?? '') . ' ' . ($office['office_code'] ?? ''));

                    return str_contains($hay, $needle);
                }
            ));
            if ($offices !== []) {
                $group['offices'] = $offices;
                $out[] = $group;
            }
        }

        return $out;
    }
}; ?>

<div class="rc-root" wire:init="loadRandomCheck">
<main class="rc-page">
    <header class="rc-header">
        <div class="rc-header-left">
            <div class="rc-breadcrumb">
                Document Control System /
                @if($screen === 'home')
                    <span>Random Check</span>
                @else
                    <button type="button" class="rc-crumb-link" wire:click="backHome">Random Check</button>
                    @if($screen === 'year' || $screen === 'work')
                        /
                        @if($screen === 'work')
                            <button type="button" class="rc-crumb-link" wire:click="backYear">{{ $selectedYear }} Random Checking</button>
                            / <span>{{ $selectedOfficeLabel }}</span>
                        @else
                            <span>{{ $selectedYear }} Random Checking</span>
                        @endif
                    @endif
                @endif
            </div>
            <h1>
                @if($screen === 'home')
                    Random Check
                @elseif($screen === 'year')
                    {{ $selectedYear }} Random Checking
                @else
                    {{ $cycleLabel }} · {{ $selectedOfficeLabel }}
                @endif
            </h1>
            <p class="rc-subtitle">
                @if($screen === 'home')
                    Open this year, or a previous year below, to see the June and December office visits.
                @elseif($screen === 'year')
                    {{ $cycleWindow }}
                @elseif($locked)
                    Finalized visit — this snapshot will not change if the document is revised later.
                @else
                    Record availability, remarks, recommended actions, and compliance. Save a draft until the visit is done.
                @endif
            </p>
        </div>
        <div class="rc-header-right">
            @if($screen === 'year')
                <button type="button" class="rc-btn-ghost" wire:click="backHome">
                    <i class="fa-solid fa-arrow-left"></i>
                    Back
                </button>
            @elseif($screen === 'work')
                <button type="button" class="rc-btn-ghost" wire:click="backYear">
                    <i class="fa-solid fa-arrow-left"></i>
                    Back
                </button>
            @endif
            @if($screen === 'work')
                <span class="rc-count-badge">{{ count($rows) }} document{{ count($rows) === 1 ? '' : 's' }}</span>
                @if($locked)
                    <span class="rc-lock-badge"><i class="fa-solid fa-lock"></i> Locked</span>
                @endif
            @endif
            @if($screen !== 'home')
            <button
                type="button"
                class="rc-btn-secondary"
                wire:click="openSchedule"
                wire:loading.attr="disabled"
                wire:target="openSchedule"
            >
                <i class="fa-regular fa-calendar" wire:loading.remove wire:target="openSchedule"></i>
                <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="openSchedule"></i>
                Schedule Random Check
            </button>
            @endif
            @if($screen === 'work' && ! $locked)
                <button type="button" class="rc-btn-ghost" wire:click="saveDraft" wire:loading.attr="disabled">
                    <i class="fa-regular fa-floppy-disk"></i>
                    Save draft
                </button>
                <button type="button" class="rc-btn-primary" wire:click="finalize" wire:loading.attr="disabled">
                    <i class="fa-solid fa-check"></i>
                    Finalize visit
                </button>
            @endif
        </div>
    </header>

    @if($notice !== '')
        <div class="rc-banner rc-banner-{{ $noticeType }}" role="status">{{ $notice }}</div>
    @endif

    <div
        wire:loading
        wire:target="openYear,backYear,selectCycle"
        style="width:100%;"
        aria-hidden="true"
    >
        <section class="rc-cycle-row" style="margin-bottom:16px;">
            @for($gc = 0; $gc < 2; $gc++)
                <div class="rc-cycle-card" style="pointer-events:none;display:flex;flex-direction:column;gap:8px;padding:16px 18px;">
                    <span class="ofi-ghost-bar" style="width:160px;height:15px;"></span>
                    <span class="ofi-ghost-bar" style="width:210px;height:12px;"></span>
                    <span class="ofi-ghost-bar" style="width:140px;height:11px;"></span>
                </div>
            @endfor
        </section>
        <section class="rc-panel" style="padding:18px;">
            <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;">
                <span class="ofi-ghost-bar" style="width:220px;height:16px;"></span>
                <div style="display:flex;gap:8px;">
                    <span class="ofi-ghost-bar" style="width:62px;height:26px;border-radius:999px;"></span>
                    <span class="ofi-ghost-bar" style="width:82px;height:26px;border-radius:999px;"></span>
                    <span class="ofi-ghost-bar" style="width:68px;height:26px;border-radius:999px;"></span>
                </div>
            </div>
            <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:12px;">
                @for($go = 0; $go < 6; $go++)
                    <div class="rc-office-card" style="pointer-events:none;padding:14px;display:flex;flex-direction:column;gap:8px;">
                        <span class="ofi-ghost-bar" style="width:{{ $go % 2 === 0 ? '78%' : '64%' }};height:14px;"></span>
                        <span class="ofi-ghost-bar" style="width:46%;height:11px;"></span>
                        <span class="ofi-ghost-bar" style="width:62%;height:11px;"></span>
                    </div>
                @endfor
            </div>
        </section>
    </div>

    <div
        wire:loading
        wire:target="openOffice,openCheck,toggleCompare"
        style="width:100%;"
        aria-hidden="true"
    >
        <section class="rc-meta-bar" style="pointer-events:none;">
            <label>
                <span class="rc-meta-label">Visit date</span>
                <span class="ofi-ghost-bar" style="width:190px;height:38px;border-radius:8px;"></span>
            </label>
            <label>
                <span class="rc-meta-label">Conducted by</span>
                <span class="ofi-ghost-bar" style="width:190px;height:38px;border-radius:8px;"></span>
            </label>
            <label>
                <span class="rc-meta-label">Tested by <span class="rc-required">*</span></span>
                <span class="ofi-ghost-bar" style="width:190px;height:38px;border-radius:8px;"></span>
            </label>
            <div class="rc-meta-actions">
                <span class="ofi-ghost-bar" style="width:154px;height:36px;border-radius:8px;"></span>
            </div>
        </section>

        <section class="rc-panel">
            <div class="rc-panel-head">
                <h2><i class="fa-solid fa-clipboard-check"></i> Documents checked</h2>
                <div class="rc-filter-pills">
                    <span class="ofi-ghost-bar" style="width:42px;height:28px;border-radius:999px;"></span>
                    <span class="ofi-ghost-bar" style="width:180px;height:28px;border-radius:999px;"></span>
                    <span class="ofi-ghost-bar" style="width:94px;height:28px;border-radius:999px;"></span>
                </div>
            </div>
            <div class="rc-table-wrap">
                <table class="rc-table rc-table-wide">
                    <thead>
                        <tr>
                            <th style="width:70px;">Item No.</th>
                            <th style="width:200px;">Document No.</th>
                            <th style="width:70px;">Rev No.</th>
                            <th style="width:120px;">Effectivity Date</th>
                            <th style="width:150px;">Availability</th>
                            <th>Remarks</th>
                            <th>Recommended Actions</th>
                            <th class="col-comp">Status of Compliance</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody class="ofi-ghost-tbody">
                        @for($gr = 0; $gr < 6; $gr++)
                            <tr class="ofi-ghost-row">
                                <td style="text-align:center;"><span class="ofi-ghost-bar" style="width:18px;"></span></td>
                                <td>
                                    <div style="display:flex;flex-direction:column;gap:6px;">
                                        <span class="ofi-ghost-bar" style="width:118px;height:13px;"></span>
                                        <span class="ofi-ghost-bar" style="width:146px;height:10px;"></span>
                                    </div>
                                </td>
                                <td style="text-align:center;"><span class="ofi-ghost-bar" style="width:16px;"></span></td>
                                <td><span class="ofi-ghost-bar" style="width:82px;"></span></td>
                                <td>
                                    <div style="display:flex;gap:6px;">
                                        <span class="ofi-ghost-bar" style="width:54px;height:32px;border-radius:8px;"></span>
                                        <span class="ofi-ghost-bar" style="width:50px;height:32px;border-radius:8px;"></span>
                                    </div>
                                </td>
                                <td><span class="ofi-ghost-bar" style="width:100%;height:46px;border-radius:8px;"></span></td>
                                <td><span class="ofi-ghost-bar" style="width:100%;height:46px;border-radius:8px;"></span></td>
                                <td>
                                    <div style="display:flex;gap:6px;">
                                        <span class="ofi-ghost-bar" style="width:82px;height:32px;border-radius:8px;"></span>
                                        <span class="ofi-ghost-bar" style="width:52px;height:32px;border-radius:8px;"></span>
                                    </div>
                                </td>
                                <td><span class="ofi-ghost-bar" style="width:100%;height:46px;border-radius:8px;"></span></td>
                            </tr>
                        @endfor
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <div
        wire:loading
        wire:target="backHome"
        style="width:100%;"
        aria-hidden="true"
    >
        <section class="rc-home">
            <article class="rc-current-year">
                <div class="rc-current-head">
                    <div>
                        <p class="rc-kicker">This year</p>
                        <h2>{{ now()->format('Y') }} Random Checking</h2>
                    </div>
                    <span class="ofi-ghost-bar" style="width:96px;height:36px;border-radius:8px;"></span>
                </div>
                <div class="rc-cycle-stats">
                    @foreach(['June', 'December'] as $gCycleName)
                        <div class="rc-stat" style="pointer-events:none;">
                            <strong>{{ $gCycleName }}</strong>
                            <span class="rc-stat-num"><span class="ofi-ghost-bar" style="width:42px;height:28px;"></span></span>
                            <span><span class="ofi-ghost-bar" style="width:82px;height:12px;"></span></span>
                            <span class="rc-year-meta" style="margin-top:4px;"><span class="ofi-ghost-bar" style="width:144px;height:11px;"></span></span>
                        </div>
                    @endforeach
                </div>
            </article>
        </section>
    </div>

    <div wire:loading.remove wire:target="openYear,openOffice,openCheck,backHome,backYear,selectCycle,toggleCompare">
    @if(! $ready)
        <section class="rc-home" aria-hidden="true">
            <article class="rc-current-year">
                <div class="rc-current-head">
                    <div>
                        <p class="rc-kicker">This year</p>
                        <h2>{{ now()->format('Y') }} Random Checking</h2>
                    </div>
                    <span class="ofi-ghost-bar" style="width:96px;height:36px;border-radius:8px;"></span>
                </div>
                <div class="rc-cycle-stats">
                    @foreach(['June', 'December'] as $gCycleName)
                        <div class="rc-stat" style="pointer-events:none;">
                            <strong>{{ $gCycleName }}</strong>
                            <span class="rc-stat-num"><span class="ofi-ghost-bar" style="width:42px;height:28px;"></span></span>
                            <span><span class="ofi-ghost-bar" style="width:82px;height:12px;"></span></span>
                            <span class="rc-year-meta" style="margin-top:4px;"><span class="ofi-ghost-bar" style="width:144px;height:11px;"></span></span>
                        </div>
                    @endforeach
                </div>
            </article>

            <section class="rc-summary">
                <div class="rc-empty rc-empty-compact" style="display:flex;flex-direction:column;align-items:center;gap:10px;">
                    <span class="ofi-ghost-bar" style="width:32px;height:32px;border-radius:8px;"></span>
                    <span class="ofi-ghost-bar" style="width:180px;height:15px;"></span>
                    <span class="ofi-ghost-bar" style="width:320px;max-width:80%;height:12px;"></span>
                </div>
            </section>
        </section>
    @elseif($screen === 'home')
        @php
            $homeCurrentYear = (int) now()->format('Y');
            $homeCurrent = collect($yearSummaries)->firstWhere('year', $homeCurrentYear);
            $homePrevious = collect($yearSummaries)->filter(fn ($year) => (int) $year['year'] < $homeCurrentYear)->values();
        @endphp
        <section class="rc-home">
            @if($homeCurrent)
                <article class="rc-current-year">
                    <div class="rc-current-head">
                        <div>
                            <p class="rc-kicker">This year</p>
                            <h2>{{ $homeCurrent['label'] }}</h2>
                        </div>
                        <button type="button" class="rc-btn-primary" wire:click="openYear({{ $homeCurrent['year'] }})">
                            Open year
                        </button>
                    </div>
                    <div class="rc-cycle-stats">
                        @foreach(['june' => 'June', 'december' => 'December'] as $cycleKey => $cycleName)
                            @php $sum = $homeCurrent[$cycleKey]; @endphp
                            <button type="button" class="rc-stat" wire:click="openYear({{ $homeCurrent['year'] }}, '{{ $cycleKey }}')">
                                <strong>{{ $cycleName }}</strong>
                                <span class="rc-stat-num">{{ (int) $sum['offices'] }}</span>
                                <span>office visit{{ (int) $sum['offices'] === 1 ? '' : 's' }}</span>
                                <span class="rc-year-meta">{{ (int) $sum['finalized'] }} finalized · {{ (int) $sum['drafts'] }} draft{{ (int) $sum['drafts'] === 1 ? '' : 's' }}</span>
                            </button>
                        @endforeach
                    </div>
                </article>
            @endif

            @if($homePrevious->isEmpty())
                <section class="rc-summary">
                    <div class="rc-empty rc-empty-compact">
                        <i class="fa-regular fa-calendar"></i>
                        <h3>No previous years yet</h3>
                        <p>When a year before {{ $homeCurrentYear }} has a recorded visit, it appears here as its own year.</p>
                    </div>
                </section>
            @else
                <div class="rc-history-grid">
                    @foreach($homePrevious as $year)
                        <button type="button" class="rc-year-box" wire:click="openYear({{ $year['year'] }})">
                            <strong>{{ $year['year'] }} Random Checking</strong>
                            <span>June · {{ (int) $year['june']['offices'] }} office{{ (int) $year['june']['offices'] === 1 ? '' : 's' }} · {{ (int) $year['june']['finalized'] }} done</span>
                            <span>December · {{ (int) $year['december']['offices'] }} office{{ (int) $year['december']['offices'] === 1 ? '' : 's' }} · {{ (int) $year['december']['finalized'] }} done</span>
                        </button>
                    @endforeach
                </div>
            @endif
        </section>
    @endif

    @if($screen === 'year')
        <section class="rc-cycle-row" aria-label="Random check cycles">
            @foreach(['june' => 'June Random Check', 'december' => 'December Random Check'] as $key => $label)
                @php
                    $yearRow = collect($yearSummaries)->firstWhere('year', $selectedYear) ?? [];
                    $sum = $yearRow[$key] ?? [];
                @endphp
                <button
                    type="button"
                    class="rc-cycle-card {{ $selectedCycle === $key ? 'active' : '' }}"
                    wire:click="selectCycle('{{ $key }}')"
                >
                    <strong>{{ $label }}</strong>
                    <span>{{ $key === 'december' ? $decemberWindow : $juneWindow }}</span>
                    <span class="rc-year-meta">
                        {{ (int) ($sum['offices'] ?? 0) }} office{{ (int) ($sum['offices'] ?? 0) === 1 ? '' : 's' }}
                        · {{ (int) ($sum['finalized'] ?? 0) }} finalized
                        · {{ (int) ($sum['drafts'] ?? 0) }} draft{{ (int) ($sum['drafts'] ?? 0) === 1 ? '' : 's' }}
                    </span>
                </button>
            @endforeach
        </section>

        <section class="rc-panel">
            <div class="rc-panel-head">
                <h2><i class="fa-solid fa-building"></i> Offices that were random checked</h2>
                <div class="rc-panel-head-right">
                    <div class="rc-status-pills" role="tablist" aria-label="Office status">
                        <button type="button" class="{{ $officeStatusFilter === 'all' ? 'active' : '' }}" wire:click="$set('officeStatusFilter', 'all')">
                            All <span>{{ (int) ($officeStatusCounts['all'] ?? 0) }}</span>
                        </button>
                        <button type="button" class="{{ $officeStatusFilter === 'finalized' ? 'active' : '' }}" wire:click="$set('officeStatusFilter', 'finalized')">
                            Finalized <span>{{ (int) ($officeStatusCounts['finalized'] ?? 0) }}</span>
                        </button>
                        <button type="button" class="{{ $officeStatusFilter === 'draft' ? 'active' : '' }}" wire:click="$set('officeStatusFilter', 'draft')">
                            Draft <span>{{ (int) ($officeStatusCounts['draft'] ?? 0) }}</span>
                        </button>
                    </div>
                    <span class="rc-panel-count">By cluster · {{ $cycleLabel }}</span>
                </div>
            </div>
            @if(count($clusterOffices) < 1)
                <div class="rc-empty">
                    <i class="fa-solid fa-building"></i>
                    <h3>
                        @if($officeStatusFilter === 'finalized')
                            No finalized offices yet
                        @elseif($officeStatusFilter === 'draft')
                            No draft visits
                        @else
                            No offices in this cycle yet
                        @endif
                    </h3>
                    <p>
                        @if($officeStatusFilter === 'all')
                            Schedule a visit. Offices appear here after they are scheduled or checked.
                        @else
                            Switch to All to see every office in this cycle.
                        @endif
                    </p>
                </div>
            @else
                <div class="rc-cluster-list">
                    @foreach($clusterOffices as $cluster)
                        <details class="rc-cluster" open>
                            <summary>{{ $cluster['cluster_name'] }} <span>{{ count($cluster['offices']) }}</span></summary>
                            <div class="rc-office-grid">
                                @foreach($cluster['offices'] as $office)
                                    <button
                                        type="button"
                                        class="rc-office-card is-{{ $office['status'] ?? 'open' }}"
                                        wire:click="openOffice({{ $office['office_id'] }}, @js($office['label']))"
                                    >
                                        <strong>{{ $office['office_name'] }}</strong>
                                        @if(($office['office_code'] ?? '') !== '')
                                            <em>{{ $office['office_code'] }}</em>
                                        @endif
                                        <span>
                                            @if(($office['status'] ?? '') === 'finalized')
                                                Finalized{{ !empty($office['check_date']) ? ' · '.$office['check_date'] : '' }}
                                            @elseif(($office['status'] ?? '') === 'draft')
                                                Draft in progress
                                            @else
                                                Scheduled{{ !empty($office['scheduled_date']) ? ' · '.$office['scheduled_date'] : '' }}
                                            @endif
                                        </span>
                                    </button>
                                @endforeach
                            </div>
                        </details>
                    @endforeach
                </div>
            @endif
        </section>
    @endif

    @if($screen === 'work')
        <section class="rc-meta-bar">
            <label>
                <span class="rc-meta-label">Visit date</span>
                <input type="date" wire:model="checkDate" @disabled($locked)>
            </label>
            <label>
                <span class="rc-meta-label">Conducted by</span>
                <input type="text" wire:model.blur="conductedBy" placeholder="Who conducted" @disabled($locked)>
            </label>
            <label>
                <span class="rc-meta-label">Tested by <span class="rc-required" title="Required">*</span></span>
                <input type="text" wire:model.blur="testedBy" placeholder="Office counterpart" required @disabled($locked)>
            </label>
            <div class="rc-meta-actions">
                <button type="button" class="rc-btn-ghost" wire:click="toggleCompare">
                    <i class="fa-solid fa-table-columns"></i>
                    {{ $showCompare ? 'Hide previous result' : 'View previous year' }}
                </button>
                @if($checkId && $locked)
                    <button type="button" class="rc-btn-secondary" wire:click="exportResult('pdf')">
                        <i class="fa-solid fa-file-pdf"></i>
                        Export PDF
                    </button>
                    <button type="button" class="rc-btn-secondary" wire:click="exportResult('excel')">
                        <i class="fa-solid fa-file-excel"></i>
                        Export Excel
                    </button>
                @endif
            </div>
        </section>

        <div class="rc-work {{ $showCompare ? 'has-compare' : '' }}">
            <section class="rc-panel">
                <div class="rc-panel-head">
                    <h2><i class="fa-solid fa-clipboard-check"></i> Documents checked</h2>
                    <div class="rc-filter-pills">
                        <button type="button" class="{{ $rowFilter === 'all' ? 'active' : '' }}" wire:click="$set('rowFilter', 'all')">All</button>
                        <button type="button" class="{{ $rowFilter === 'actions' ? 'active' : '' }}" wire:click="$set('rowFilter', 'actions')">With recommended actions ({{ $actionCount }})</button>
                        <button type="button" class="{{ $rowFilter === 'not_complied' ? 'active' : '' }}" wire:click="$set('rowFilter', 'not_complied')">Not complied</button>
                    </div>
                </div>
                @if(count($rows) < 1)
                    <div class="rc-empty">
                        <i class="fa-regular fa-folder-open"></i>
                        <h3>No distributed documents</h3>
                        <p>This office has no document copies on Document Distribution.</p>
                    </div>
                @else
                    <div class="rc-table-wrap">
                        <table class="rc-table rc-table-wide">
                            <thead>
                                <tr>
                                    <th class="col-item">Item No.</th>
                                    <th class="col-doc">Document No.</th>
                                    <th class="col-rev">Rev No.</th>
                                    <th class="col-date">Effectivity Date</th>
                                    <th class="col-avail">Availability</th>
                                    <th class="col-remarks">Remarks</th>
                                    <th class="col-notes">Recommended actions</th>
                                    <th class="col-comp">Status of compliance</th>
                                    <th class="col-notes">Notes</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($rows as $index => $row)
                                    @php
                                        $show = $rowFilter === 'all'
                                            || ($rowFilter === 'actions' && trim((string) ($row['recommended_actions'] ?? '')) !== '')
                                            || ($rowFilter === 'not_complied' && ($row['compliance_status'] ?? '') === 'not_complied');
                                    @endphp
                                    @if($show)
                                        <tr wire:key="rc-row-{{ $row['masterlist_id'] ?? $index }}-{{ $index }}">
                                            <td class="col-item">{{ $row['item_no'] ?? ($index + 1) }}</td>
                                            <td class="col-doc">
                                                <span class="rc-doc-no">{{ ($row['doc_no'] ?? '') !== '' ? $row['doc_no'] : '—' }}</span>
                                                <small>{{ ($row['doc_title'] ?? '') !== '' ? $row['doc_title'] : '' }}</small>
                                            </td>
                                            <td class="col-rev"><span class="rc-rev">{{ $row['rev_no'] ?? 0 }}</span></td>
                                            <td class="col-date">{{ $row['effectivity_date'] ?? '—' }}</td>
                                            <td class="col-avail">
                                                <div class="rc-yn-wrap" role="group" aria-label="Availability item {{ $index + 1 }}">
                                                    <button
                                                        type="button"
                                                        class="rc-checkbtn {{ ($row['availability'] ?? '') === 'yes' ? 'is-on' : '' }}"
                                                        wire:click="setAvailability({{ $index }}, 'yes')"
                                                        @disabled($locked)
                                                    >
                                                        <span class="rc-check-box" aria-hidden="true"></span>
                                                        Yes
                                                    </button>
                                                    <button
                                                        type="button"
                                                        class="rc-checkbtn is-no {{ ($row['availability'] ?? '') === 'no' ? 'is-on' : '' }}"
                                                        wire:click="setAvailability({{ $index }}, 'no')"
                                                        @disabled($locked)
                                                    >
                                                        <span class="rc-check-box" aria-hidden="true"></span>
                                                        No
                                                    </button>
                                                </div>
                                            </td>
                                            <td class="col-remarks">
                                                <textarea class="rc-field-textarea" rows="2" wire:model.blur="rows.{{ $index }}.remarks" placeholder="What’s wrong / what’s missing…" @disabled($locked)></textarea>
                                            </td>
                                            <td class="col-notes">
                                                <textarea class="rc-field-textarea" rows="2" wire:model.blur="rows.{{ $index }}.recommended_actions" placeholder="Recommended actions…" @disabled($locked)></textarea>
                                            </td>
                                            <td class="col-comp">
                                                <div class="rc-yn-wrap" role="group" aria-label="Compliance item {{ $index + 1 }}">
                                                    <button
                                                        type="button"
                                                        class="rc-checkbtn {{ ($row['compliance_status'] ?? '') === 'complied' ? 'is-on' : '' }}"
                                                        wire:click="setCompliance({{ $index }}, 'complied')"
                                                        @disabled($locked)
                                                    >
                                                        <span class="rc-check-box" aria-hidden="true"></span>
                                                        Complied
                                                    </button>
                                                    <button
                                                        type="button"
                                                        class="rc-checkbtn is-no {{ ($row['compliance_status'] ?? '') === 'not_complied' ? 'is-on' : '' }}"
                                                        wire:click="setCompliance({{ $index }}, 'not_complied')"
                                                        @disabled($locked)
                                                    >
                                                        <span class="rc-check-box" aria-hidden="true"></span>
                                                        Not
                                                    </button>
                                                </div>
                                            </td>
                                            <td class="col-notes">
                                                <textarea class="rc-field-textarea" rows="2" wire:model.blur="rows.{{ $index }}.notes" placeholder="Notes…" @disabled($locked)></textarea>
                                            </td>
                                        </tr>
                                    @endif
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            @if($showCompare && $compare)
                <aside class="rc-panel rc-compare">
                    <div class="rc-panel-head">
                        <h2><i class="fa-solid fa-clock-rotate-left"></i> {{ $compare['year'] ?? '' }} result</h2>
                        <div class="rc-filter-pills">
                            <button type="button" class="{{ $compareFilter === 'all' ? 'active' : '' }}" wire:click="$set('compareFilter', 'all')">All</button>
                            <button type="button" class="{{ $compareFilter === 'actions' ? 'active' : '' }}" wire:click="$set('compareFilter', 'actions')">With actions</button>
                            <button type="button" class="{{ $compareFilter === 'not_complied' ? 'active' : '' }}" wire:click="$set('compareFilter', 'not_complied')">Not complied</button>
                        </div>
                    </div>
                    <p class="rc-compare-lead">
                        Frozen snapshot from {{ $compare['cycle_label'] ?? 'previous visit' }}.
                        Use this to see if last year’s recommended actions were complied.
                    </p>
                    <div class="rc-table-wrap">
                        <table class="rc-table">
                            <thead>
                                <tr>
                                    <th>Doc. No.</th>
                                    <th>Rev</th>
                                    <th>Avail.</th>
                                    <th>Actions / compliance</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($compare['rows'] as $prev)
                                    <tr>
                                        <td>
                                            <span class="rc-doc-no">{{ $prev['doc_no'] ?: '—' }}</span>
                                            <small>{{ $prev['doc_title'] ?? '' }}</small>
                                        </td>
                                        <td>{{ $prev['rev_no'] ?? 0 }}</td>
                                        <td>{{ strtoupper($prev['availability'] ?: '—') }}</td>
                                        <td>
                                            <div>{{ $prev['recommended_actions'] ?: '—' }}</div>
                                            <small>
                                                {{ ($prev['compliance_status'] ?? '') === 'complied' ? 'Complied' : (($prev['compliance_status'] ?? '') === 'not_complied' ? 'Not complied' : 'No status') }}
                                            </small>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4">No matching previous rows.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </aside>
            @endif
        </div>
    @endif
    </div>
</main>

@if($showSchedule)
<div
    class="rc-modal is-open"
    style="display:flex; position:fixed; inset:0; z-index:1000001;"
    wire:key="rc-schedule-modal"
    wire:click.self="closeSchedule"
    role="dialog"
    aria-modal="true"
    aria-labelledby="rc-schedule-title"
>
    <div class="rc-modal-card">
        <div
            class="rc-modal-loading"
            wire:loading.flex
            wire:target="confirmSchedule,pickRandomOffice"
        >
            <div class="dcs-loading-spinner" aria-hidden="true"></div>
            <h4 wire:loading wire:target="confirmSchedule">Generating document list…</h4>
            <h4 wire:loading.remove wire:target="confirmSchedule">Picking an office…</h4>
            <p>Please wait. This can take a few seconds.</p>
        </div>
        <header>
            <h2 id="rc-schedule-title">Schedule Random Checking of Documents</h2>
            <p>Pick a random office, set the visit date (1 week ahead), then generate the distributed document list as a draft.</p>
        </header>
        @if($scheduleError !== '')
            <div class="rc-banner rc-banner-err" role="alert">{{ $scheduleError }}</div>
        @endif
        <div class="rc-modal-grid">
            <label>
                Year
                <input type="number" min="2020" max="2100" wire:model.live="scheduleYear">
            </label>
            <label>
                Cycle
                <select wire:model.live="scheduleCycle">
                    <option value="june">June Random Check</option>
                    <option value="december">December Random Check</option>
                </select>
            </label>
            <label>
                Visit date
                <input type="date" wire:model="scheduleDate">
                <small>Recommended on or after {{ \App\Helpers\RegisterQueryHelper::formatSmartDate($minNoticeDate) }}</small>
            </label>
        </div>

        <div class="rc-office-slot {{ $scheduleOfficeId > 0 ? 'has-office' : 'is-empty' }}">
            @if($scheduleOfficeId < 1)
                <div class="rc-office-empty">
                    <i class="fa-solid fa-building-circle-arrow-right"></i>
                    <strong>No office selected</strong>
                    <span>Click Pick a random office. DCS will draw one that is not yet scheduled this cycle.</span>
                </div>
            @else
                <div class="rc-office-picked">
                    <span class="rc-office-picked-label">Drawn office</span>
                    <strong>{{ $scheduleOfficeLabel }}</strong>
                    <button type="button" class="rc-btn-ghost rc-btn-tiny" wire:click="clearScheduleOffice">Clear</button>
                </div>
            @endif
            <button
                type="button"
                class="rc-btn-primary rc-btn-draw"
                wire:click="pickRandomOffice"
                wire:loading.attr="disabled"
                wire:target="pickRandomOffice,confirmSchedule"
            >
                <i class="fa-solid fa-shuffle"></i>
                {{ $scheduleOfficeId > 0 ? 'Draw another office' : 'Pick a random office' }}
            </button>
        </div>

        <button type="button" class="rc-linkish" wire:click="toggleOfficePicker">
            {{ $showOfficePicker ? 'Hide office list' : 'Or choose a specific office' }}
        </button>

        @if($showOfficePicker)
            <div class="rc-schedule-office">
                <div class="rc-search-wrap">
                    <i class="fa-solid fa-magnifying-glass"></i>
                    <input type="search" placeholder="Search offices…" wire:model.live.debounce.250ms="scheduleSearch">
                </div>
                <div class="rc-cluster-list rc-cluster-list-compact">
                    @foreach($scheduleClusters as $cluster)
                        <details class="rc-cluster" {{ $scheduleSearch !== '' ? 'open' : '' }}>
                            <summary>{{ $cluster['cluster_name'] }} <span>{{ count($cluster['offices']) }}</span></summary>
                            <div class="rc-office-grid">
                                @foreach($cluster['offices'] as $office)
                                    <button
                                        type="button"
                                        class="rc-office-card is-{{ $office['status'] ?? 'open' }} {{ $scheduleOfficeId === $office['office_id'] ? 'is-picked' : '' }}"
                                        wire:click="selectScheduleOffice({{ $office['office_id'] }}, @js($office['label']))"
                                    >
                                        <strong>{{ $office['office_name'] }}</strong>
                                        <span>{{ ($office['status'] ?? 'open') === 'open' ? 'Not yet this cycle' : ucfirst($office['status']) }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </details>
                    @endforeach
                </div>
            </div>
        @endif

        <label class="rc-check-line">
            <input type="checkbox" wire:model="scheduleNotify">
            Notify the office now
        </label>
        <footer>
            <button type="button" class="rc-btn-ghost" wire:click="closeSchedule">Cancel</button>
            <button
                type="button"
                class="rc-btn-primary"
                wire:click="confirmSchedule"
                wire:loading.attr="disabled"
                wire:target="confirmSchedule,pickRandomOffice"
                @disabled($scheduleOfficeId < 1)
            >
                <span wire:loading.remove wire:target="confirmSchedule">Schedule and generate list</span>
                <span wire:loading wire:target="confirmSchedule">Generating list…</span>
            </button>
        </footer>
    </div>
</div>
@endif
</div>

@script
<script>
    const downloadExport = (payload) => {
        const url = payload?.url || payload?.[0]?.url;
        if (!url) return;
        const a = document.createElement('a');
        a.href = url;
        a.rel = 'noopener';
        a.download = '';
        document.body.appendChild(a);
        a.click();
        a.remove();
    };
    $wire.on('rc-download-export', downloadExport);
    $wire.on('rc-download-pdf', downloadExport);
</script>
@endscript
