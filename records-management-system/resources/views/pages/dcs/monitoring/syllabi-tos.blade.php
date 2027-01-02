{{--
  DCS PAGE: Syllabi/TOS monitoring
  FILE: resources/views/pages/dcs/monitoring/syllabi-tos.blade.php
  DEBUG: SyllabiMonitoringHelper::build/saveStatus
--}}
<?php

/**
 * DCS file: Syllabi and TOS monitoring table.
 */

use App\Helpers\SyllabiMonitoringHelper;
use App\Helpers\RegisterQueryHelper;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
    public string $collegeId = '';
    public string $schoolYearId = '';
    public string $semesterId = '';
    public string $curriculumId = '';
    public string $courseType = '';

    /**
     * Persists remark changes to the database.
     *
     * @param int $programId
     * @param string $section
     * @param string $status
     *
     * @return void
     */
    public function saveRemark(int $programId, string $section, string $status): void
    {
        RegisterQueryHelper::assertFullDcsUser('reports');
        if ($this->collegeId === '' || $this->schoolYearId === '' || $this->semesterId === '') {
            return;
        }

        SyllabiMonitoringHelper::saveStatus(
            (int) $this->collegeId,
            (int) $this->schoolYearId,
            (int) $this->semesterId,
            $programId,
            $section,
            SyllabiMonitoringHelper::OVERALL_DEADLINE,
            $status
        );
    }

    /**
     * Pcts span.
     *
     * @param mixed $pct
     *
     * @return string
     */
    public function pctSpan(mixed $pct): string
    {
        $value = $pct === null || $pct === '' ? null : (float) $pct;
        $tone = 'empty';
        if ($value !== null) {
            $tone = $value >= 100 ? 'full' : ($value >= 70 ? 'good' : ($value >= 40 ? 'mid' : 'low'));
        }
        $label = $value === null ? '—' : rtrim(rtrim(number_format($value, 1), '0'), '.') . '%';

        return '<span class="mon-pct mon-pct-' . $tone . '">' . e($label) . '</span>';
    }

    /**
     * Supplies view data, query collections, and metrics to the Blade template.
     * @return array
     */
    public function with(): array
    {
        $collegeId = $this->collegeId !== '' ? (int) $this->collegeId : null;
        $schoolYearId = $this->schoolYearId !== '' ? (int) $this->schoolYearId : null;
        $semesterId = $this->semesterId !== '' ? (int) $this->semesterId : null;
        $curriculumId = $this->curriculumId !== '' ? (int) $this->curriculumId : null;
        $courseType = $this->courseType !== '' ? $this->courseType : null;

        $lookups = Cache::remember('dcs.syllabi.lookups.v2', 90, function () {
            return [
                'colleges' => DB::table('dcs_colleges')->orderBy('college_name')->get(['id', 'college_code', 'college_name']),
                'schoolYears' => DB::table('dcs_school_years')->orderBy('school_year', 'asc')->get(['id', 'school_year']),
                'semesters' => DB::table('dcs_semesters')->orderBy('id')->get(['id', 'semester_name']),
            ];
        });

        $allowedCourseTypes = $collegeId
            ? \App\Services\DcsGovernanceService::allowedCourseTypesForCollege((int) $collegeId)
            : SyllabiMonitoringHelper::COURSE_TYPES;
        if ($allowedCourseTypes === []) {
            $allowedCourseTypes = SyllabiMonitoringHelper::COURSE_TYPES;
        }

        if ($courseType && ! in_array($courseType, $allowedCourseTypes, true)) {
            $this->courseType = '';
            $courseType = null;
        }

        $contextYears = SyllabiMonitoringHelper::yearLevelsForContext($collegeId, $semesterId, $courseType, $schoolYearId);

        $curricula = collect();
        if ($collegeId && \Illuminate\Support\Facades\Schema::hasTable('dcs_program_curricula')) {
            $curricula = DB::table('dcs_program_curricula as cur')
                ->join('dcs_programs as p', 'p.id', '=', 'cur.program_id')
                ->where('p.college_id', $collegeId)
                ->whereNull('cur.deleted_at')
                ->orderBy('p.program_code')
                ->orderByRaw("CASE WHEN cur.status = 'active' THEN 0 ELSE 1 END")
                ->orderByDesc('cur.effective_year')
                ->get(['cur.id', 'cur.curriculum_name', 'cur.status']);
            if ($curriculumId && ! $curricula->contains('id', $curriculumId)) {
                $this->curriculumId = '';
                $curriculumId = null;
            }
        } else {
            $this->curriculumId = '';
            $curriculumId = null;
        }

        return [
            'colleges' => $lookups['colleges'],
            'schoolYears' => $lookups['schoolYears'],
            'semesters' => $lookups['semesters'],
            'curricula' => $curricula,
            'courseTypes' => $allowedCourseTypes,
            'contextYears' => $contextYears,
            'report' => SyllabiMonitoringHelper::build($collegeId, $schoolYearId, $semesterId, null, null, $courseType, $curriculumId),
        ];
    }
}; ?>

<main class="rpt-page" id="rptPage" x-data="{
    openSyllabi: false,
    openSyllabiDrf: false,
    openTos: false,
    openTosDrf: false,
    expandedLacking: {},
    cols(open, full) { return open ? full : 1; },
    hasLeaf() { return this.openSyllabi || this.openSyllabiDrf || this.openTos || this.openTosDrf; },
    allOpen() { return this.openSyllabi && this.openSyllabiDrf && this.openTos && this.openTosDrf; },
    toggleAllGroups() {
        const next = !this.allOpen();
        this.openSyllabi = next;
        this.openSyllabiDrf = next;
        this.openTos = next;
        this.openTosDrf = next;
    },
    toggleLacking(key) {
        this.expandedLacking = { ...this.expandedLacking, [key]: !this.expandedLacking[key] };
    },
    groupRowspan(open) { return open ? 1 : (this.hasLeaf() ? 2 : 1); },
    remarkRowspan() { return this.hasLeaf() ? 2 : 1; },
    syllabiSpan() { return this.cols(this.openSyllabi, 8) + this.cols(this.openSyllabiDrf, 6) + 1; },
    tosSpan() { return this.cols(this.openTos, 8) + this.cols(this.openTosDrf, 6) + 1; },
}">
    <header class="rpt-hdr">
        <div>
            <div class="rpt-crumb">Document Control System / Monitoring / <span>Syllabi &amp; TOS/Rubrics</span></div>
            <h1>Monitoring of Syllabi &amp; TOS/Rubrics Submission</h1>
        </div>
    </header>

    <section class="rpt-inline-filters">
        <div class="rpt-inline-filters-grid">
            <div class="rpt-filter-group">
                <label>College</label>
                <select wire:model.live="collegeId">
                    <option value="" disabled @selected(empty($collegeId))>Select college</option>
                    @foreach($colleges as $college)
                        <option value="{{ $college->id }}">{{ $college->college_code }} — {{ $college->college_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="rpt-filter-group">
                <label>Academic Year</label>
                <select wire:model.live="schoolYearId">
                    <option value="" disabled @selected(empty($schoolYearId))>Select academic year</option>
                    @foreach($schoolYears as $year)
                        <option value="{{ $year->id }}">{{ $year->school_year }}</option>
                    @endforeach
                </select>
            </div>
            <div class="rpt-filter-group">
                <label>Semester</label>
                <select wire:model.live="semesterId">
                    <option value="" disabled @selected(empty($semesterId))>Select semester</option>
                    @foreach($semesters as $semester)
                        <option value="{{ $semester->id }}">{{ $semester->semester_name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="rpt-filter-group">
                <label>Curriculum</label>
                <select wire:model.live="curriculumId" @disabled($collegeId === '')>
                    <option value="">All active curricula</option>
                    @foreach($curricula as $cur)
                        <option value="{{ $cur->id }}">{{ $cur->curriculum_name }}{{ $cur->status === 'phased_out' ? ' (Phased Out)' : '' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="rpt-filter-group">
                <label>Course Type</label>
                <select wire:model.live="courseType">
                    <option value="">All course types</option>
                    @foreach($courseTypes as $type)
                        <option value="{{ $type }}">{{ $type }}</option>
                    @endforeach
                </select>
            </div>
            <div class="rpt-filter-group rpt-filter-group--years">
                <label>Year Level</label>
                @php
                    $yearsLabel = $collegeId === '' || $semesterId === ''
                        ? 'Select college, semester, and course type'
                        : ($contextYears === []
                            ? 'No year levels in Settings for this selection yet'
                            : implode(', ', $contextYears));
                @endphp
                <div class="rpt-syllabi-years {{ $contextYears === [] ? 'is-empty' : '' }}" title="{{ $yearsLabel }}">
                    {{ $yearsLabel }}
                </div>
            </div>
        </div>
    </section>

    <div class="rpt-body-slot">
        @php
            $hasCol = $collegeId !== '';
            $hasSy = $schoolYearId !== '';
            $hasSem = $semesterId !== '';
            if ($hasCol && $hasSy && $hasSem) {
                $adminSylLoadingTarget = 'collegeId,schoolYearId,semesterId,curriculumId,courseType';
            } elseif ($hasCol && $hasSy) {
                $adminSylLoadingTarget = 'semesterId';
            } elseif ($hasCol && $hasSem) {
                $adminSylLoadingTarget = 'schoolYearId';
            } elseif ($hasSy && $hasSem) {
                $adminSylLoadingTarget = 'collegeId';
            } else {
                $adminSylLoadingTarget = '__none__';
            }
        @endphp
        <div
            wire:loading
            wire:target="{{ $adminSylLoadingTarget }}"
            style="width:100%;"
            aria-hidden="true"
        >
            <section class="mon-kpi-strip">
                @for($k = 0; $k < 4; $k++)
                    <div class="mon-kpi-card" style="gap:12px;">
                        <span class="ofi-ghost-bar" style="width:40px;height:40px;border-radius:10px;flex-shrink:0;"></span>
                        <div class="mon-kpi-body" style="display:flex;flex-direction:column;gap:8px;flex:1;">
                            <span class="ofi-ghost-bar" style="width:55%;height:11px;"></span>
                            <span class="ofi-ghost-bar" style="width:42%;height:22px;"></span>
                            <span class="ofi-ghost-bar" style="width:74%;height:10px;"></span>
                        </div>
                    </div>
                @endfor
            </section>
            <section class="rpt-results">
                <div class="rpt-results-head">
                    <div class="rpt-results-meta">
                        <span class="ofi-ghost-bar" style="width:280px;height:15px;"></span>
                        <span class="ofi-ghost-bar" style="width:140px;height:11px;"></span>
                    </div>
                    <span class="ofi-ghost-bar" style="width:132px;height:32px;border-radius:8px;"></span>
                </div>
                <div class="rpt-table-scroll mon-table-wrap mon-table-wrap--simple is-all-collapsed">
                    <table class="rpt-table mon-table mon-table--simple">
                        <thead>
                            <tr class="mon-head-primary">
                                <th class="mon-sticky" rowspan="2">Programs</th>
                                <th colspan="3">SYLLABI</th>
                                <th class="mon-section-gap" rowspan="2" aria-hidden="true"></th>
                                <th colspan="3">TOS/RUBRICS</th>
                            </tr>
                            <tr class="mon-head-secondary">
                                <th class="mon-group-cell is-collapsed">▶ Syllabi</th>
                                <th class="mon-group-cell is-collapsed">▶ DRF</th>
                                <th class="mon-remark-head">Remarks</th>
                                <th class="mon-group-cell is-collapsed">▶ TOS</th>
                                <th class="mon-group-cell is-collapsed">▶ DRF</th>
                                <th class="mon-remark-head">Remarks</th>
                            </tr>
                        </thead>
                        <tbody class="ofi-ghost-tbody">
                            @for($gr = 0; $gr < 6; $gr++)
                                <tr class="ofi-ghost-row">
                                    <td class="mon-sticky"><span class="ofi-ghost-bar" style="width:{{ $gr % 2 === 0 ? '74%' : '58%' }};"></span></td>
                                    <td style="text-align:center;"><span class="ofi-ghost-bar" style="width:58px;"></span></td>
                                    <td style="text-align:center;"><span class="ofi-ghost-bar" style="width:48px;"></span></td>
                                    <td style="text-align:center;"><span class="ofi-ghost-bar" style="width:92px;height:26px;border-radius:7px;"></span></td>
                                    <td class="mon-section-gap" aria-hidden="true"></td>
                                    <td style="text-align:center;"><span class="ofi-ghost-bar" style="width:58px;"></span></td>
                                    <td style="text-align:center;"><span class="ofi-ghost-bar" style="width:48px;"></span></td>
                                    <td style="text-align:center;"><span class="ofi-ghost-bar" style="width:92px;height:26px;border-radius:7px;"></span></td>
                                </tr>
                            @endfor
                        </tbody>
                    </table>
                </div>
            </section>
        </div>

        <div wire:loading.remove wire:target="{{ $adminSylLoadingTarget }}">
    @if(! $report['ready'])
        <section
            class="rpt-state-pick"
            wire:loading.class="is-dimmed"
            wire:target="collegeId,schoolYearId,semesterId,courseType"
        >
            <p class="rpt-template-status">Select a college, academic year, and semester to load the monitoring table.</p>
        </section>
    @else
        @php
            $tSylActual = (int) ($report['totals']['syllabi_actual'] ?? 0);
            $tSylTarget = (int) ($report['totals']['syllabi_target'] ?? 0);
            $tSylPct = $tSylTarget > 0 ? round(($tSylActual / $tSylTarget) * 100, 1) : 0;
            $tTosActual = (int) ($report['totals']['tos_actual'] ?? 0);
            $tTosTarget = (int) ($report['totals']['tos_target'] ?? 0);
            $tTosPct = $tTosTarget > 0 ? round(($tTosActual / $tTosTarget) * 100, 1) : 0;
            $tTotalLacking = max(0, $tSylTarget - $tSylActual) + max(0, $tTosTarget - $tTosActual);
        @endphp
        <section
            class="mon-kpi-strip"
            aria-label="Submission summary"
            wire:loading.class="is-dimmed"
            wire:target="collegeId,schoolYearId,semesterId,courseType,saveRemark"
        >
            <div class="mon-kpi-card">
                <span class="mon-kpi-icon" aria-hidden="true"><i class="fa-solid fa-graduation-cap"></i></span>
                <div class="mon-kpi-body">
                    <span class="mon-kpi-label">Programs</span>
                    <strong class="mon-kpi-val">{{ count($report['rows']) }}</strong>
                    <span class="mon-kpi-sub">{{ $report['meta']['semester'] }} · {{ $report['meta']['school_year'] }}</span>
                </div>
            </div>
            <div class="mon-kpi-card is-syllabi">
                <span class="mon-kpi-icon" aria-hidden="true"><i class="fa-solid fa-book-open"></i></span>
                <div class="mon-kpi-body">
                    <span class="mon-kpi-label">Syllabi Progress</span>
                    <div class="mon-kpi-row">
                        <strong class="mon-kpi-val">{{ $tSylActual }} / {{ $tSylTarget }}</strong>
                        <span class="mon-kpi-pct">{{ rtrim(rtrim(number_format($tSylPct, 1), '0'), '.') }}%</span>
                    </div>
                    <div class="mon-kpi-bar"><span style="width: {{ min(100, $tSylPct) }}%"></span></div>
                </div>
            </div>
            <div class="mon-kpi-card is-tos">
                <span class="mon-kpi-icon" aria-hidden="true"><i class="fa-solid fa-clipboard-check"></i></span>
                <div class="mon-kpi-body">
                    <span class="mon-kpi-label">TOS / Rubrics Progress</span>
                    <div class="mon-kpi-row">
                        <strong class="mon-kpi-val">{{ $tTosActual }} / {{ $tTosTarget }}</strong>
                        <span class="mon-kpi-pct">{{ rtrim(rtrim(number_format($tTosPct, 1), '0'), '.') }}%</span>
                    </div>
                    <div class="mon-kpi-bar"><span style="width: {{ min(100, $tTosPct) }}%"></span></div>
                </div>
            </div>
            <div class="mon-kpi-card {{ $tTotalLacking > 0 ? 'is-lacking' : 'is-complete' }}">
                <span class="mon-kpi-icon" aria-hidden="true"><i class="fa-solid {{ $tTotalLacking > 0 ? 'fa-triangle-exclamation' : 'fa-circle-check' }}"></i></span>
                <div class="mon-kpi-body">
                    <span class="mon-kpi-label">Total Lacking</span>
                    <strong class="mon-kpi-val">{{ $tTotalLacking }}</strong>
                    <span class="mon-kpi-sub">{{ $tTotalLacking > 0 ? 'Syllabi + TOS pending' : 'All targets met' }}</span>
                </div>
            </div>
        </section>

        <section
            class="rpt-results"
            wire:loading.class="is-dimmed"
            wire:target="collegeId,schoolYearId,semesterId,courseType,saveRemark"
        >
            <div class="rpt-results-head">
                <div class="rpt-results-meta">
                    <h3>
                        {{ $report['meta']['college'] }} · {{ $report['meta']['school_year'] }} · {{ $report['meta']['semester'] }}
                        @if($contextYears !== [])
                            · {{ implode(', ', $contextYears) }}
                        @endif
                        @if(!empty($report['meta']['course_type']))
                            · {{ $report['meta']['course_type'] }}
                        @endif
                    </h3>
                    <span class="rpt-results-count">
                        {{ count($report['rows']) }} programs
                        @if($contextYears !== [])
                            · {{ implode(', ', $contextYears) }}
                        @endif
                        @if(!empty($report['meta']['course_type']))
                            · {{ $report['meta']['course_type'] }}
                        @else
                            · All course types
                        @endif
                    </span>
                </div>
                <button type="button" class="mon-expand-all-btn" @click="toggleAllGroups()">
                    <i class="fa-solid" :class="allOpen() ? 'fa-compress' : 'fa-expand'" aria-hidden="true"></i>
                    <span x-text="allOpen() ? 'Collapse details' : 'Expand all details'"></span>
                </button>
            </div>

            <div class="rpt-table-scroll mon-table-wrap mon-table-wrap--simple" :class="{ 'is-all-collapsed': !hasLeaf() }">
                <table class="rpt-table mon-table mon-table--simple">
                    <thead>
                        <tr class="mon-head-primary">
                            <th class="mon-sticky" :rowspan="hasLeaf() ? 3 : 2">Programs</th>
                            <th :colspan="syllabiSpan()">SYLLABI</th>
                            <th class="mon-section-gap" :rowspan="hasLeaf() ? 3 : 2" aria-hidden="true"></th>
                            <th :colspan="tosSpan()">TOS/RUBRICS</th>
                        </tr>
                        <tr class="mon-head-secondary">
                            <th
                                class="mon-group-cell"
                                :class="{ 'is-collapsed': !openSyllabi }"
                                :colspan="cols(openSyllabi, 8)"
                                :rowspan="groupRowspan(openSyllabi)"
                                @click="openSyllabi = !openSyllabi"
                            >
                                <span class="mon-group-toggle">
                                    <span x-text="openSyllabi ? '▼' : '▶'"></span>
                                    <span>Syllabi</span>
                                </span>
                            </th>
                            <th
                                class="mon-group-cell"
                                :class="{ 'is-collapsed': !openSyllabiDrf }"
                                :colspan="cols(openSyllabiDrf, 6)"
                                :rowspan="groupRowspan(openSyllabiDrf)"
                                @click="openSyllabiDrf = !openSyllabiDrf"
                            >
                                <span class="mon-group-toggle">
                                    <span x-text="openSyllabiDrf ? '▼' : '▶'"></span>
                                    <span>DRF</span>
                                </span>
                            </th>
                            <th class="mon-remark-head" :rowspan="remarkRowspan()">Remarks</th>
                            <th
                                class="mon-group-cell"
                                :class="{ 'is-collapsed': !openTos }"
                                :colspan="cols(openTos, 8)"
                                :rowspan="groupRowspan(openTos)"
                                @click="openTos = !openTos"
                            >
                                <span class="mon-group-toggle">
                                    <span x-text="openTos ? '▼' : '▶'"></span>
                                    <span>TOS</span>
                                </span>
                            </th>
                            <th
                                class="mon-group-cell"
                                :class="{ 'is-collapsed': !openTosDrf }"
                                :colspan="cols(openTosDrf, 6)"
                                :rowspan="groupRowspan(openTosDrf)"
                                @click="openTosDrf = !openTosDrf"
                            >
                                <span class="mon-group-toggle">
                                    <span x-text="openTosDrf ? '▼' : '▶'"></span>
                                    <span>DRF</span>
                                </span>
                            </th>
                            <th class="mon-remark-head" :rowspan="remarkRowspan()">Remarks</th>
                        </tr>
                        <tr class="mon-leaf" x-show="hasLeaf()" x-cloak>
                            <th x-show="openSyllabi">Syllabi</th>
                            <th x-show="openSyllabi">Actual</th>
                            <th x-show="openSyllabi">Target</th>
                            <th x-show="openSyllabi">Percentage</th>
                            <th x-show="openSyllabi">Lacking</th>
                            <th x-show="openSyllabi">Submission Dates</th>
                            <th x-show="openSyllabi">Effectivity Date</th>
                            <th x-show="openSyllabi">Released Date</th>
                            <th x-show="openSyllabiDrf">DRF</th>
                            <th x-show="openSyllabiDrf">Actual</th>
                            <th x-show="openSyllabiDrf">Target</th>
                            <th x-show="openSyllabiDrf">Percentage</th>
                            <th x-show="openSyllabiDrf">Lacking</th>
                            <th x-show="openSyllabiDrf">Received Date</th>
                            <th x-show="openTos">TOS</th>
                            <th x-show="openTos">Actual</th>
                            <th x-show="openTos">Target</th>
                            <th x-show="openTos">Percentage</th>
                            <th x-show="openTos">Lacking</th>
                            <th x-show="openTos">Submission Dates</th>
                            <th x-show="openTos">Effectivity Date</th>
                            <th x-show="openTos">Released Date</th>
                            <th x-show="openTosDrf">DRF</th>
                            <th x-show="openTosDrf">Actual</th>
                            <th x-show="openTosDrf">Target</th>
                            <th x-show="openTosDrf">Percentage</th>
                            <th x-show="openTosDrf">Lacking</th>
                            <th x-show="openTosDrf">Received Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($report['rows'] as $row)
                            @php
                                $syllabiDone = $row['syllabi_target'] > 0 && $row['syllabi_actual'] * 2 >= $row['syllabi_target'];
                                $drfDone = $row['drf_target'] > 0 && $row['drf_actual'] * 2 >= $row['drf_target'];
                                $tosDone = $row['tos_target'] > 0 && $row['tos_actual'] * 2 >= $row['tos_target'];
                                $tosDrfDone = $row['tos_drf_target'] > 0 && $row['tos_drf_actual'] * 2 >= $row['tos_drf_target'];
                            @endphp
                            <tr>
                                <td class="mon-sticky mon-program" title="{{ $row['program_name'] }}">{{ $row['program_code'] }}</td>

                                {{-- Syllabi --}}
                                <td class="mon-summary-col" x-show="!openSyllabi" x-cloak>
                                    <div class="mon-summary-cell">
                                        <span class="mon-check {{ $syllabiDone ? 'is-checked' : '' }}" aria-hidden="true"></span>
                                        <span class="mon-ratio">{{ $row['syllabi_label'] }}</span>
                                    </div>
                                </td>
                                <td class="mon-ratio" x-show="openSyllabi" x-cloak>{{ $row['syllabi_label'] }}</td>
                                <td x-show="openSyllabi" x-cloak>{{ $row['syllabi_actual'] }}</td>
                                <td x-show="openSyllabi" x-cloak>{{ $row['syllabi_target'] }}</td>
                                <td x-show="openSyllabi" x-cloak>{!! $this->pctSpan($row['syllabi_pct']) !!}</td>
                                <td x-show="openSyllabi" x-cloak class="mon-list">
                                    @if(count($row['syllabi_lacking_groups']) > 0)
                                        <div class="mon-lack-groups">
                                            @foreach($row['syllabi_lacking_groups'] as $grp)
                                                <div class="mon-lack-group">
                                                    <div class="mon-lack-year">{{ $grp['year'] }}</div>
                                                    <ul class="mon-lack-list">
                                                        @foreach($grp['courses'] as $course)
                                                            <li>{{ $course }}</li>
                                                        @endforeach
                                                    </ul>
                                                </div>
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="rpt-na">—</span>
                                    @endif
                                </td>
                                <td x-show="openSyllabi" x-cloak>{{ $row['submission_dates'] !== '' ? $row['submission_dates'] : '—' }}</td>
                                <td x-show="openSyllabi" x-cloak>{{ $row['effectivity_date'] !== '' ? $row['effectivity_date'] : '—' }}</td>
                                <td x-show="openSyllabi" x-cloak>{{ $row['released_date'] !== '' ? $row['released_date'] : '—' }}</td>

                                {{-- Syllabi DRF --}}
                                <td class="mon-summary-col" x-show="!openSyllabiDrf" x-cloak>
                                    <div class="mon-summary-cell">
                                        <span class="mon-check {{ $drfDone ? 'is-checked' : '' }}" aria-hidden="true"></span>
                                        <span class="mon-ratio">{{ $row['drf_label'] }}</span>
                                    </div>
                                </td>
                                <td class="mon-ratio" x-show="openSyllabiDrf" x-cloak>{{ $row['drf_label'] }}</td>
                                <td x-show="openSyllabiDrf" x-cloak>{{ $row['drf_actual'] }}</td>
                                <td x-show="openSyllabiDrf" x-cloak>{{ $row['drf_target'] }}</td>
                                <td x-show="openSyllabiDrf" x-cloak>{!! $this->pctSpan($row['drf_pct']) !!}</td>
                                <td x-show="openSyllabiDrf" x-cloak class="mon-list">
                                    @if(count($row['drf_lacking_groups']) > 0)
                                        <div class="mon-lack-groups">
                                            @foreach($row['drf_lacking_groups'] as $grp)
                                                <div class="mon-lack-group">
                                                    <div class="mon-lack-year">{{ $grp['year'] }}</div>
                                                    <ul class="mon-lack-list">
                                                        @foreach($grp['courses'] as $course)
                                                            <li>{{ $course }}</li>
                                                        @endforeach
                                                    </ul>
                                                </div>
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="rpt-na">—</span>
                                    @endif
                                </td>
                                <td x-show="openSyllabiDrf" x-cloak>{{ $row['drf_received'] !== '' ? $row['drf_received'] : '—' }}</td>

                                {{-- Syllabi Remarks (always visible) --}}
                                <td class="mon-remark-cell" wire:key="remark-syllabi-{{ $row['program_id'] }}-overall">
                                    <select
                                        class="mon-remark mon-remark-{{ $row['syllabi_status'] ?: 'empty' }}"
                                        wire:change="saveRemark({{ $row['program_id'] }}, 'syllabi', $event.target.value)"
                                    >
                                        <option value="" disabled>Select</option>
                                        @foreach(\App\Helpers\SyllabiMonitoringHelper::REMARKS as $value => $label)
                                            <option value="{{ $value }}" @selected($row['syllabi_status'] === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </td>

                                <td class="mon-section-gap" aria-hidden="true"></td>

                                {{-- TOS --}}
                                <td class="mon-summary-col" x-show="!openTos" x-cloak>
                                    <div class="mon-summary-cell">
                                        <span class="mon-check {{ $tosDone ? 'is-checked' : '' }}" aria-hidden="true"></span>
                                        <span class="mon-ratio">{{ $row['tos_label'] }}</span>
                                    </div>
                                </td>
                                <td class="mon-ratio" x-show="openTos" x-cloak>{{ $row['tos_label'] }}</td>
                                <td x-show="openTos" x-cloak>{{ $row['tos_actual'] }}</td>
                                <td x-show="openTos" x-cloak>{{ $row['tos_target'] }}</td>
                                <td x-show="openTos" x-cloak>{!! $this->pctSpan($row['tos_pct']) !!}</td>
                                <td x-show="openTos" x-cloak class="mon-list">
                                    @if(count($row['tos_lacking_groups']) > 0)
                                        <div class="mon-lack-groups">
                                            @foreach($row['tos_lacking_groups'] as $grp)
                                                <div class="mon-lack-group">
                                                    <div class="mon-lack-year">{{ $grp['year'] }}</div>
                                                    <ul class="mon-lack-list">
                                                        @foreach($grp['courses'] as $course)
                                                            <li>{{ $course }}</li>
                                                        @endforeach
                                                    </ul>
                                                </div>
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="rpt-na">—</span>
                                    @endif
                                </td>
                                <td x-show="openTos" x-cloak>{{ $row['tos_submission_dates'] !== '' ? $row['tos_submission_dates'] : '—' }}</td>
                                <td x-show="openTos" x-cloak>{{ $row['tos_effectivity_date'] !== '' ? $row['tos_effectivity_date'] : '—' }}</td>
                                <td x-show="openTos" x-cloak>{{ $row['tos_released_date'] !== '' ? $row['tos_released_date'] : '—' }}</td>

                                {{-- TOS DRF --}}
                                <td class="mon-summary-col" x-show="!openTosDrf" x-cloak>
                                    <div class="mon-summary-cell">
                                        <span class="mon-check {{ $tosDrfDone ? 'is-checked' : '' }}" aria-hidden="true"></span>
                                        <span class="mon-ratio">{{ $row['tos_drf_label'] }}</span>
                                    </div>
                                </td>
                                <td class="mon-ratio" x-show="openTosDrf" x-cloak>{{ $row['tos_drf_label'] }}</td>
                                <td x-show="openTosDrf" x-cloak>{{ $row['tos_drf_actual'] }}</td>
                                <td x-show="openTosDrf" x-cloak>{{ $row['tos_drf_target'] }}</td>
                                <td x-show="openTosDrf" x-cloak>{!! $this->pctSpan($row['tos_drf_pct']) !!}</td>
                                <td x-show="openTosDrf" x-cloak class="mon-list">
                                    @if(count($row['tos_drf_lacking_groups']) > 0)
                                        <div class="mon-lack-groups">
                                            @foreach($row['tos_drf_lacking_groups'] as $grp)
                                                <div class="mon-lack-group">
                                                    <div class="mon-lack-year">{{ $grp['year'] }}</div>
                                                    <ul class="mon-lack-list">
                                                        @foreach($grp['courses'] as $course)
                                                            <li>{{ $course }}</li>
                                                        @endforeach
                                                    </ul>
                                                </div>
                                            @endforeach
                                        </div>
                                    @else
                                        <span class="rpt-na">—</span>
                                    @endif
                                </td>
                                <td x-show="openTosDrf" x-cloak>{{ $row['tos_drf_received'] !== '' ? $row['tos_drf_received'] : '—' }}</td>

                                {{-- TOS Remarks (always visible) --}}
                                <td class="mon-remark-cell" wire:key="remark-tos-{{ $row['program_id'] }}-overall">
                                    <select
                                        class="mon-remark mon-remark-{{ $row['tos_status'] ?: 'empty' }}"
                                        wire:change="saveRemark({{ $row['program_id'] }}, 'tos', $event.target.value)"
                                    >
                                        <option value="" disabled>Select</option>
                                        @foreach(\App\Helpers\SyllabiMonitoringHelper::REMARKS as $value => $label)
                                            <option value="{{ $value }}" @selected($row['tos_status'] === $value)>{{ $label }}</option>
                                        @endforeach
                                    </select>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="rpt-na">No programs found for this college.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if(count($report['rows']) > 0)
                        <tfoot>
                            <tr>
                                <td class="mon-sticky">Total</td>
                                <td class="mon-summary-col" x-show="!openSyllabi" x-cloak>
                                    <span class="mon-ratio">{{ $report['totals']['syllabi_actual'] }} / {{ $report['totals']['syllabi_target'] }}</span>
                                </td>
                                <td class="mon-ratio" x-show="openSyllabi" x-cloak>{{ $report['totals']['syllabi_actual'] }} / {{ $report['totals']['syllabi_target'] }}</td>
                                <td x-show="openSyllabi" x-cloak>{{ $report['totals']['syllabi_actual'] }}</td>
                                <td x-show="openSyllabi" x-cloak>{{ $report['totals']['syllabi_target'] }}</td>
                                <td x-show="openSyllabi" x-cloak>{!! $this->pctSpan($report['totals']['syllabi_pct']) !!}</td>
                                <td x-show="openSyllabi" x-cloak>{{ $report['totals']['syllabi_lacking'] }}</td>
                                <td x-show="openSyllabi" x-cloak colspan="3"></td>
                                <td class="mon-summary-col" x-show="!openSyllabiDrf" x-cloak>
                                    <span class="mon-ratio">{{ $report['totals']['drf_actual'] }} / {{ $report['totals']['drf_target'] }}</span>
                                </td>
                                <td class="mon-ratio" x-show="openSyllabiDrf" x-cloak>{{ $report['totals']['drf_actual'] }} / {{ $report['totals']['drf_target'] }}</td>
                                <td x-show="openSyllabiDrf" x-cloak>{{ $report['totals']['drf_actual'] }}</td>
                                <td x-show="openSyllabiDrf" x-cloak>{{ $report['totals']['drf_target'] }}</td>
                                <td x-show="openSyllabiDrf" x-cloak>{!! $this->pctSpan($report['totals']['drf_pct']) !!}</td>
                                <td x-show="openSyllabiDrf" x-cloak>{{ $report['totals']['drf_lacking'] }}</td>
                                <td x-show="openSyllabiDrf" x-cloak></td>
                                <td class="mon-remark-cell"></td>
                                <td class="mon-section-gap" aria-hidden="true"></td>
                                <td class="mon-summary-col" x-show="!openTos" x-cloak>
                                    <span class="mon-ratio">{{ $report['totals']['tos_actual'] }} / {{ $report['totals']['tos_target'] }}</span>
                                </td>
                                <td class="mon-ratio" x-show="openTos" x-cloak>{{ $report['totals']['tos_actual'] }} / {{ $report['totals']['tos_target'] }}</td>
                                <td x-show="openTos" x-cloak>{{ $report['totals']['tos_actual'] }}</td>
                                <td x-show="openTos" x-cloak>{{ $report['totals']['tos_target'] }}</td>
                                <td x-show="openTos" x-cloak>{!! $this->pctSpan($report['totals']['tos_pct']) !!}</td>
                                <td x-show="openTos" x-cloak>{{ $report['totals']['tos_lacking'] }}</td>
                                <td x-show="openTos" x-cloak colspan="3"></td>
                                <td class="mon-summary-col" x-show="!openTosDrf" x-cloak>
                                    <span class="mon-ratio">{{ $report['totals']['tos_drf_actual'] }} / {{ $report['totals']['tos_drf_target'] }}</span>
                                </td>
                                <td class="mon-ratio" x-show="openTosDrf" x-cloak>{{ $report['totals']['tos_drf_actual'] }} / {{ $report['totals']['tos_drf_target'] }}</td>
                                <td x-show="openTosDrf" x-cloak>{{ $report['totals']['tos_drf_actual'] }}</td>
                                <td x-show="openTosDrf" x-cloak>{{ $report['totals']['tos_drf_target'] }}</td>
                                <td x-show="openTosDrf" x-cloak>{!! $this->pctSpan($report['totals']['tos_drf_pct']) !!}</td>
                                <td x-show="openTosDrf" x-cloak>{{ $report['totals']['tos_drf_lacking'] }}</td>
                                <td x-show="openTosDrf" x-cloak></td>
                                <td class="mon-remark-cell"></td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </section>
    @endif
        </div>
    </div>
</main>
