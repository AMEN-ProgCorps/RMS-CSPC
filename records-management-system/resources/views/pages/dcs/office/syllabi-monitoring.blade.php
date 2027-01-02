{{--
  DCS OFFICE INTAKE PAGE: College Read-Only Syllabi & TOS/Rubrics Monitoring
  FILE: resources/views/pages/dcs/office/syllabi-monitoring.blade.php
--}}
<?php

use App\Helpers\RegisterQueryHelper;
use App\Helpers\SyllabiMonitoringHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.dcs')] #[Title('CSPC - College Syllabi & TOS Monitoring')] class extends Component
{
    public int $collegeId = 0;
    public string $collegeCode = '';
    public string $collegeName = '';

    public string $schoolYearId = '';
    public string $semesterId = '';
    public string $curriculumId = '';
    public string $courseType = '';

    public function mount(): void
    {
        abort_unless(
            RegisterQueryHelper::canViewCollegeSyllabiMonitoring(),
            403,
            'You do not have permission to view college Syllabi & TOS/Rubrics monitoring.'
        );

        $college = RegisterQueryHelper::currentCollege();
        abort_unless($college !== null, 403, 'Your account office is not linked to a College.');

        $this->collegeId = (int) $college->id;
        $this->collegeCode = (string) ($college->college_code ?? '');
        $this->collegeName = (string) ($college->college_name ?? '');

        // User selects Academic Year first, then Semester; Curriculum and Course Type default to All
        // (or the single allowed type when the college only manages one course type, e.g. Major).
        $allowedTypes = \App\Services\DcsGovernanceService::allowedCourseTypesForCollege($this->collegeId);
        $this->schoolYearId = '';
        $this->semesterId = '';
        $this->curriculumId = '';
        $this->courseType = count($allowedTypes) === 1 ? $allowedTypes[0] : '';
    }

    public function updatedSchoolYearId(): void
    {
        if ($this->schoolYearId === '') {
            $this->semesterId = '';
        }
    }

    public function parseCourseDisplay(string $raw): array
    {
        $raw = trim($raw);
        $curriculum = '';
        if (preg_match('/\s*\[([^\]]+)\]\s*$/', $raw, $m)) {
            $curriculum = trim($m[1]);
            $raw = trim(substr($raw, 0, -strlen($m[0])));
        }
        $code = '';
        $name = $raw;
        if (str_contains($raw, ' — ')) {
            [$cPart, $nPart] = explode(' — ', $raw, 2);
            $code = trim($cPart);
            $name = trim($nPart);
        } elseif (str_contains($raw, ' - ')) {
            [$cPart, $nPart] = explode(' - ', $raw, 2);
            $code = trim($cPart);
            $name = trim($nPart);
        }

        return [
            'code' => $code,
            'name' => $name,
            'curriculum' => $curriculum,
        ];
    }

    public function with(): array
    {
        $schoolYearId = $this->schoolYearId !== '' ? (int) $this->schoolYearId : null;
        $semesterId = $this->semesterId !== '' ? (int) $this->semesterId : null;
        $curriculumId = $this->curriculumId !== '' ? (int) $this->curriculumId : null;
        $courseType = $this->courseType !== '' ? $this->courseType : null;

        $allowedCourseTypes = \App\Services\DcsGovernanceService::allowedCourseTypesForCollege($this->collegeId);
        if (count($allowedCourseTypes) === 1) {
            $this->courseType = $allowedCourseTypes[0];
            $courseType = $allowedCourseTypes[0];
        } elseif ($courseType && ! in_array($courseType, $allowedCourseTypes, true)) {
            $this->courseType = '';
            $courseType = null;
        }

        // Earliest Academic Year first, newest/updated at the very last row.
        $schoolYears = DB::table('dcs_school_years')->orderBy('school_year', 'asc')->get(['id', 'school_year']);
        $semesters = DB::table('dcs_semesters')->orderBy('id')->get(['id', 'semester_name']);

        $curricula = collect();
        if (Schema::hasTable('dcs_program_curricula')) {
            $curricula = DB::table('dcs_program_curricula as cur')
                ->join('dcs_programs as p', 'p.id', '=', 'cur.program_id')
                ->where('p.college_id', $this->collegeId)
                ->whereNull('cur.deleted_at')
                ->orderBy('p.program_code')
                ->orderByRaw("CASE WHEN cur.status = 'active' THEN 0 ELSE 1 END")
                ->orderByDesc('cur.effective_year')
                ->get(['cur.id', 'cur.curriculum_name', 'cur.status', 'p.program_code']);
        }

        $report = SyllabiMonitoringHelper::build(
            $this->collegeId,
            $schoolYearId,
            $semesterId,
            null,
            null,
            $courseType,
            $curriculumId
        );

        return [
            'schoolYears' => $schoolYears,
            'semesters' => $semesters,
            'curricula' => $curricula,
            'courseTypes' => $allowedCourseTypes,
            'remarksLabels' => SyllabiMonitoringHelper::REMARKS,
            'report' => $report,
        ];
    }
}; ?>

<div class="ofi-page">
<div class="ofi-inner ofi-inner-wide ofi-mon-shell" x-data="{ openRow: {}, rowTab: {} }">
    <header class="ofi-mon-hdr">
        <div class="ofi-mon-hdr-main">
            <h1>Syllabi &amp; TOS/Rubrics Monitoring</h1>
            <p class="ofi-mon-sub">
                Read-only compliance summary of <strong>controlled</strong> and <strong>lacking</strong> courses for
                <strong>{{ $collegeCode ? $collegeCode . ' — ' : '' }}{{ $collegeName }}</strong>.
            </p>
        </div>
        <div class="ofi-mon-college-badge">
            <i class="fa-solid fa-building-columns"></i>
            <span>{{ $collegeCode ?: $collegeName }}</span>
            <span class="ofi-mon-ro-tag">Read-only</span>
        </div>
    </header>

    <section class="ofi-mon-filters">
        <div class="ofi-mon-filter-field">
            <label><span class="ofi-mon-step-dot">1</span> Academic Year</label>
            <select wire:model.live="schoolYearId">
                <option value="">Select academic year…</option>
                @foreach($schoolYears as $sy)
                    <option value="{{ $sy->id }}">{{ $sy->school_year }}</option>
                @endforeach
            </select>
        </div>
        <div class="ofi-mon-filter-field">
            <label><span class="ofi-mon-step-dot">2</span> Semester</label>
            <select wire:model.live="semesterId" @disabled($schoolYearId === '')>
                <option value="">{{ $schoolYearId === '' ? 'Select academic year first…' : 'Select semester…' }}</option>
                @foreach($semesters as $sem)
                    <option value="{{ $sem->id }}">{{ $sem->semester_name }}</option>
                @endforeach
            </select>
        </div>
        <div class="ofi-mon-filter-field">
            <label>Curriculum Version</label>
            <select wire:model.live="curriculumId" @disabled($schoolYearId === '' || $semesterId === '')>
                <option value="">All active curricula</option>
                @foreach($curricula as $cur)
                    <option value="{{ $cur->id }}">
                        {{ $cur->curriculum_name }}{{ $cur->status === 'phased_out' ? ' (Phased Out)' : '' }}
                    </option>
                @endforeach
            </select>
        </div>
        <div class="ofi-mon-filter-field">
            <label>Course Type</label>
            <select wire:model.live="courseType" @disabled($schoolYearId === '' || $semesterId === '')>
                @if(count($courseTypes) > 1)
                    <option value="">All course types</option>
                @endif
                @foreach($courseTypes as $ct)
                    <option value="{{ $ct }}">{{ $ct }}</option>
                @endforeach
            </select>
        </div>
    </section>

    {{-- Ghost skeleton shown only when a report is actually loading (after Semester is selected) --}}
    @php
        $monLoadingTarget = $semesterId !== ''
            ? 'schoolYearId,semesterId,curriculumId,courseType'
            : 'semesterId,curriculumId,courseType';
    @endphp
    <div wire:loading wire:target="{{ $monLoadingTarget }}" style="width:100%;" aria-hidden="true">
        <section class="ofi-mon-ghost-grid">
            @for($k = 0; $k < 5; $k++)
                <div class="ofi-mon-ghost-kpi">
                    <span class="ofi-ghost-bar" style="width:62%;height:11px;"></span>
                    <span class="ofi-ghost-bar" style="width:42%;height:24px;"></span>
                    <span class="ofi-ghost-bar" style="width:78%;height:10px;"></span>
                </div>
            @endfor
        </section>
        <section class="ofi-mon-card">
            <div class="ofi-mon-card-bar">
                <span class="ofi-mon-card-title">PROGRAM COMPLIANCE SUMMARY</span>
                <span class="ofi-mon-card-count">Loading…</span>
            </div>
            <div class="ofi-mon-table-wrap">
                <table class="ofi-mon-table">
                    <thead>
                        <tr>
                            <th>Program</th>
                            <th>Syllabi (Controlled / Target)</th>
                            <th>Syllabi %</th>
                            <th>Syllabi Status</th>
                            <th>TOS/Rubrics (Controlled / Target)</th>
                            <th>TOS/Rubrics %</th>
                            <th>TOS Status</th>
                            <th style="width:155px;text-align:right;">Courses Breakdown</th>
                        </tr>
                    </thead>
                    <tbody class="ofi-ghost-tbody">
                        @for($gr = 0; $gr < 6; $gr++)
                            <tr class="ofi-ghost-row">
                                <td><span class="ofi-ghost-bar" style="width:{{ $gr % 2 === 0 ? '72%' : '58%' }};"></span></td>
                                <td><span class="ofi-ghost-bar" style="width:64px;"></span></td>
                                <td><span class="ofi-ghost-bar" style="width:52px;"></span></td>
                                <td><span class="ofi-ghost-bar" style="width:74px;"></span></td>
                                <td><span class="ofi-ghost-bar" style="width:64px;"></span></td>
                                <td><span class="ofi-ghost-bar" style="width:52px;"></span></td>
                                <td><span class="ofi-ghost-bar" style="width:74px;"></span></td>
                                <td style="text-align:right;"><span class="ofi-ghost-bar" style="width:96px;"></span></td>
                            </tr>
                        @endfor
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <div wire:loading.remove wire:target="{{ $monLoadingTarget }}">
    @if(! ($report['ready'] ?? false))
        <div class="ofi-mon-empty">
            <div class="ofi-mon-empty-ico"><i class="fa-solid fa-chart-column"></i></div>
            <h3>Select Academic Year &amp; Semester</h3>
            <p>Choose an <strong>Academic Year</strong> first, then a <strong>Semester</strong> above to view your college's Syllabi &amp; TOS/Rubrics compliance breakdown. Curriculum Version and Course Type default to <strong>All</strong>.</p>
        </div>
    @else
        @php
            $totals = $report['totals'] ?? [];
            $rows = $report['rows'] ?? [];
            $sylTarget = (int) ($totals['syllabi_target'] ?? 0);
            $sylActual = (int) ($totals['syllabi_actual'] ?? 0);
            $sylLacking = (int) ($totals['syllabi_lacking'] ?? 0);
            $tosTarget = (int) ($totals['tos_target'] ?? 0);
            $tosActual = (int) ($totals['tos_actual'] ?? 0);
            $tosLacking = (int) ($totals['tos_lacking'] ?? 0);
            $sylOverallPct = $sylTarget > 0 ? round(($sylActual / $sylTarget) * 100, 1) : 0;
            $tosOverallPct = $tosTarget > 0 ? round(($tosActual / $tosTarget) * 100, 1) : 0;
        @endphp

        <section class="ofi-mon-kpis">
            <div class="ofi-mon-kpi is-navy">
                <div class="ofi-mon-kpi-top">
                    <span class="ofi-mon-kpi-lbl">Total Courses (Target)</span>
                    <span class="ofi-mon-kpi-ico"><i class="fa-solid fa-book"></i></span>
                </div>
                <strong class="ofi-mon-kpi-val">{{ $sylTarget }}</strong>
                <span class="ofi-mon-kpi-sub">Across {{ count($rows) }} {{ count($rows) === 1 ? 'program' : 'programs' }}</span>
            </div>
            <div class="ofi-mon-kpi is-ok">
                <div class="ofi-mon-kpi-top">
                    <span class="ofi-mon-kpi-lbl">Syllabi Controlled</span>
                    <span class="ofi-mon-kpi-ico"><i class="fa-solid fa-circle-check"></i></span>
                </div>
                <strong class="ofi-mon-kpi-val">{{ $sylActual }}</strong>
                <div class="ofi-mon-kpi-bar"><span style="width: {{ min(100, $sylOverallPct) }}%;"></span></div>
                <span class="ofi-mon-kpi-sub">{{ $sylOverallPct }}% complete</span>
            </div>
            <div class="ofi-mon-kpi is-warn">
                <div class="ofi-mon-kpi-top">
                    <span class="ofi-mon-kpi-lbl">Syllabi Lacking</span>
                    <span class="ofi-mon-kpi-ico"><i class="fa-solid fa-clock"></i></span>
                </div>
                <strong class="ofi-mon-kpi-val">{{ $sylLacking }}</strong>
                <span class="ofi-mon-kpi-sub">{{ $sylLacking === 0 ? 'All submitted' : 'Pending submission' }}</span>
            </div>
            <div class="ofi-mon-kpi is-ok">
                <div class="ofi-mon-kpi-top">
                    <span class="ofi-mon-kpi-lbl">TOS / Rubrics Controlled</span>
                    <span class="ofi-mon-kpi-ico"><i class="fa-solid fa-file-circle-check"></i></span>
                </div>
                <strong class="ofi-mon-kpi-val">{{ $tosActual }}</strong>
                <div class="ofi-mon-kpi-bar"><span style="width: {{ min(100, $tosOverallPct) }}%;"></span></div>
                <span class="ofi-mon-kpi-sub">{{ $tosOverallPct }}% complete</span>
            </div>
            <div class="ofi-mon-kpi is-warn">
                <div class="ofi-mon-kpi-top">
                    <span class="ofi-mon-kpi-lbl">TOS / Rubrics Lacking</span>
                    <span class="ofi-mon-kpi-ico"><i class="fa-solid fa-triangle-exclamation"></i></span>
                </div>
                <strong class="ofi-mon-kpi-val">{{ $tosLacking }}</strong>
                <span class="ofi-mon-kpi-sub">{{ $tosLacking === 0 ? 'All submitted' : 'Pending submission' }}</span>
            </div>
        </section>

        <section class="ofi-mon-card">
            <div class="ofi-mon-card-bar">
                <span class="ofi-mon-card-title">PROGRAM COMPLIANCE SUMMARY</span>
                <span class="ofi-mon-card-count">{{ count($rows) }} {{ count($rows) === 1 ? 'program' : 'programs' }}</span>
            </div>
            <div class="ofi-mon-table-wrap">
                <table class="ofi-mon-table">
                    <thead>
                        <tr>
                            <th>Program</th>
                            <th>Syllabi (Controlled / Target)</th>
                            <th>Syllabi %</th>
                            <th>Syllabi Status</th>
                            <th>TOS/Rubrics (Controlled / Target)</th>
                            <th>TOS/Rubrics %</th>
                            <th>TOS Status</th>
                            <th style="width:155px;text-align:right;">Courses Breakdown</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $r)
                            @php
                                $pid = (int) $r['program_id'];
                                $sylPct = $r['syllabi_pct'];
                                $tosPct = $r['tos_pct'];
                                $sylPctNum = $sylPct === null ? 0 : min(100, max(0, (float) $sylPct));
                                $tosPctNum = $tosPct === null ? 0 : min(100, max(0, (float) $tosPct));
                                $sylStatusKey = (string) ($r['syllabi_status'] ?? '');
                                $tosStatusKey = (string) ($r['tos_status'] ?? '');
                            @endphp
                            <tr wire:key="mon-prog-{{ $pid }}" :class="openRow[{{ $pid }}] ? 'is-expanded-row' : ''">
                                <td>
                                    <div class="ofi-mon-prog-cell">
                                        <span class="ofi-mon-prog-code">{{ $r['program_code'] ?: $r['program_name'] }}</span>
                                        @if($r['program_code'] && $r['program_name'])
                                            <div class="ofi-mon-muted">{{ $r['program_name'] }}</div>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <span class="ofi-mon-count-ok">{{ $r['syllabi_actual'] }}</span>
                                    <span class="ofi-mon-count-sep">/</span>
                                    <span class="ofi-mon-count-tot">{{ $r['syllabi_target'] }}</span>
                                    @if($r['syllabi_lacking'] > 0)
                                        <span class="ofi-mon-lacking-pill">{{ $r['syllabi_lacking'] }} lacking</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="ofi-mon-pct-cell">
                                        <strong>{{ $sylPct === null ? '—' : rtrim(rtrim(number_format((float) $sylPct, 1), '0'), '.') . '%' }}</strong>
                                        <div class="ofi-mon-mini-bar">
                                            <span class="{{ $sylPctNum >= 100 ? 'is-full' : ($sylPctNum >= 70 ? 'is-good' : 'is-low') }}" style="width: {{ $sylPctNum }}%;"></span>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="ofi-mon-status is-{{ $sylStatusKey ?: 'none' }}">
                                        {{ $remarksLabels[$sylStatusKey] ?? 'Pending' }}
                                    </span>
                                </td>
                                <td>
                                    <span class="ofi-mon-count-ok">{{ $r['tos_actual'] }}</span>
                                    <span class="ofi-mon-count-sep">/</span>
                                    <span class="ofi-mon-count-tot">{{ $r['tos_target'] }}</span>
                                    @if($r['tos_lacking'] > 0)
                                        <span class="ofi-mon-lacking-pill">{{ $r['tos_lacking'] }} lacking</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="ofi-mon-pct-cell">
                                        <strong>{{ $tosPct === null ? '—' : rtrim(rtrim(number_format((float) $tosPct, 1), '0'), '.') . '%' }}</strong>
                                        <div class="ofi-mon-mini-bar">
                                            <span class="{{ $tosPctNum >= 100 ? 'is-full' : ($tosPctNum >= 70 ? 'is-good' : 'is-low') }}" style="width: {{ $tosPctNum }}%;"></span>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <span class="ofi-mon-status is-{{ $tosStatusKey ?: 'none' }}">
                                        {{ $remarksLabels[$tosStatusKey] ?? 'Pending' }}
                                    </span>
                                </td>
                                <td style="text-align:right;">
                                    <button
                                        type="button"
                                        class="ofi-mon-toggle-btn"
                                        :class="openRow[{{ $pid }}] ? 'is-open' : ''"
                                        @click="openRow[{{ $pid }}] = !openRow[{{ $pid }}]; if (!rowTab[{{ $pid }}]) rowTab[{{ $pid }}] = 'all';"
                                    >
                                        <span x-text="openRow[{{ $pid }}] ? 'Hide courses' : 'View courses'"></span>
                                        <i class="fa-solid fa-chevron-down" :style="openRow[{{ $pid }}] ? 'transform:rotate(180deg)' : ''"></i>
                                    </button>
                                </td>
                            </tr>
                            <tr x-show="openRow[{{ $pid }}]" x-cloak class="ofi-mon-detail-row">
                                <td colspan="8">
                                    <div class="ofi-mon-drawer">
                                        <div class="ofi-mon-drawer-bar">
                                            <div class="ofi-mon-drawer-title">
                                                <i class="fa-solid fa-layer-group"></i>
                                                <span>{{ $r['program_code'] ?: $r['program_name'] }} — Course Compliance Breakdown</span>
                                            </div>
                                            <div class="ofi-mon-drawer-tabs" role="tablist">
                                                <button type="button" :class="(rowTab[{{ $pid }}] || 'all') === 'all' ? 'is-active' : ''" @click="rowTab[{{ $pid }}] = 'all'">All</button>
                                                <button type="button" :class="rowTab[{{ $pid }}] === 'syllabi' ? 'is-active' : ''" @click="rowTab[{{ $pid }}] = 'syllabi'">Syllabi ({{ $r['syllabi_actual'] }}/{{ $r['syllabi_target'] }})</button>
                                                <button type="button" :class="rowTab[{{ $pid }}] === 'tos' ? 'is-active' : ''" @click="rowTab[{{ $pid }}] = 'tos'">TOS / Rubrics ({{ $r['tos_actual'] }}/{{ $r['tos_target'] }})</button>
                                            </div>
                                        </div>

                                        <div class="ofi-mon-detail-grid" x-show="(rowTab[{{ $pid }}] || 'all') === 'all' || rowTab[{{ $pid }}] === 'syllabi'">
                                            {{-- Syllabi Controlled --}}
                                            <div class="ofi-mon-box is-ok">
                                                <div class="ofi-mon-box-head">
                                                    <h4><i class="fa-solid fa-circle-check"></i> Syllabi — Controlled</h4>
                                                    <span class="ofi-mon-box-badge is-ok">{{ $r['syllabi_actual'] }}</span>
                                                </div>
                                                <div class="ofi-mon-box-body">
                                                    @forelse($r['syllabi_controlled_groups'] ?? [] as $grp)
                                                        <div class="ofi-mon-yr-group">
                                                            <div class="ofi-mon-yr-head">
                                                                <span class="ofi-mon-yr-lbl">{{ $grp['year'] }}</span>
                                                                <span class="ofi-mon-yr-cnt">{{ count($grp['courses']) }} {{ count($grp['courses']) === 1 ? 'course' : 'courses' }}</span>
                                                            </div>
                                                            @if(! empty($grp['subgroups']))
                                                                <div class="ofi-mon-subprog-wrap">
                                                                    @foreach($grp['subgroups'] as $sub)
                                                                        <div class="ofi-mon-subprog-block">
                                                                            <div class="ofi-mon-subprog-lbl">{{ $sub['label'] }}</div>
                                                                            <div class="ofi-mon-course-list">
                                                                                @foreach($sub['courses'] as $cName)
                                                                                    @php $parsed = $this->parseCourseDisplay((string) $cName); @endphp
                                                                                    <div class="ofi-mon-course-item is-ok">
                                                                                        <div class="ofi-mon-course-main">
                                                                                            @if($parsed['code'] !== '')
                                                                                                <span class="ofi-mon-code-chip">{{ $parsed['code'] }}</span>
                                                                                            @endif
                                                                                            <span class="ofi-mon-course-name">{{ $parsed['name'] }}</span>
                                                                                        </div>
                                                                                        @if($parsed['curriculum'] !== '')
                                                                                            <span class="ofi-mon-curr-chip">{{ $parsed['curriculum'] }}</span>
                                                                                        @endif
                                                                                    </div>
                                                                                @endforeach
                                                                            </div>
                                                                        </div>
                                                                    @endforeach
                                                                </div>
                                                            @else
                                                                <div class="ofi-mon-course-list">
                                                                    @foreach($grp['courses'] as $cName)
                                                                        @php $parsed = $this->parseCourseDisplay((string) $cName); @endphp
                                                                        <div class="ofi-mon-course-item is-ok">
                                                                            <div class="ofi-mon-course-main">
                                                                                @if($parsed['code'] !== '')
                                                                                    <span class="ofi-mon-code-chip">{{ $parsed['code'] }}</span>
                                                                                @endif
                                                                                <span class="ofi-mon-course-name">{{ $parsed['name'] }}</span>
                                                                            </div>
                                                                            @if($parsed['curriculum'] !== '')
                                                                                <span class="ofi-mon-curr-chip">{{ $parsed['curriculum'] }}</span>
                                                                            @endif
                                                                        </div>
                                                                    @endforeach
                                                                </div>
                                                            @endif
                                                        </div>
                                                    @empty
                                                        <div class="ofi-mon-none-box">No controlled syllabi yet.</div>
                                                    @endforelse
                                                </div>
                                            </div>

                                            {{-- Syllabi Lacking --}}
                                            <div class="ofi-mon-box is-warn">
                                                <div class="ofi-mon-box-head">
                                                    <h4><i class="fa-solid fa-clock"></i> Syllabi — Lacking</h4>
                                                    <span class="ofi-mon-box-badge is-warn">{{ $r['syllabi_lacking'] }}</span>
                                                </div>
                                                <div class="ofi-mon-box-body">
                                                    @forelse($r['syllabi_lacking_detailed_groups'] ?? $r['syllabi_lacking_groups'] ?? [] as $grp)
                                                        <div class="ofi-mon-yr-group">
                                                            <div class="ofi-mon-yr-head">
                                                                <span class="ofi-mon-yr-lbl">{{ $grp['year'] }}</span>
                                                                <span class="ofi-mon-yr-cnt">{{ count($grp['courses']) }} {{ count($grp['courses']) === 1 ? 'course' : 'courses' }}</span>
                                                            </div>
                                                            @if(! empty($grp['subgroups']))
                                                                <div class="ofi-mon-subprog-wrap">
                                                                    @foreach($grp['subgroups'] as $sub)
                                                                        <div class="ofi-mon-subprog-block">
                                                                            <div class="ofi-mon-subprog-lbl">{{ $sub['label'] }}</div>
                                                                            <div class="ofi-mon-course-list">
                                                                                @foreach($sub['courses'] as $cName)
                                                                                    @php $parsed = $this->parseCourseDisplay((string) $cName); @endphp
                                                                                    <div class="ofi-mon-course-item is-warn">
                                                                                        <div class="ofi-mon-course-main">
                                                                                            @if($parsed['code'] !== '')
                                                                                                <span class="ofi-mon-code-chip is-warn">{{ $parsed['code'] }}</span>
                                                                                            @endif
                                                                                            <span class="ofi-mon-course-name">{{ $parsed['name'] }}</span>
                                                                                        </div>
                                                                                        @if($parsed['curriculum'] !== '')
                                                                                            <span class="ofi-mon-curr-chip">{{ $parsed['curriculum'] }}</span>
                                                                                        @endif
                                                                                    </div>
                                                                                @endforeach
                                                                            </div>
                                                                        </div>
                                                                    @endforeach
                                                                </div>
                                                            @else
                                                                <div class="ofi-mon-course-list">
                                                                    @foreach($grp['courses'] as $cName)
                                                                        @php $parsed = $this->parseCourseDisplay((string) $cName); @endphp
                                                                        <div class="ofi-mon-course-item is-warn">
                                                                            <div class="ofi-mon-course-main">
                                                                                @if($parsed['code'] !== '')
                                                                                    <span class="ofi-mon-code-chip is-warn">{{ $parsed['code'] }}</span>
                                                                                @endif
                                                                                <span class="ofi-mon-course-name">{{ $parsed['name'] }}</span>
                                                                            </div>
                                                                            @if($parsed['curriculum'] !== '')
                                                                                <span class="ofi-mon-curr-chip">{{ $parsed['curriculum'] }}</span>
                                                                            @endif
                                                                        </div>
                                                                    @endforeach
                                                                </div>
                                                            @endif
                                                        </div>
                                                    @empty
                                                        <div class="ofi-mon-none-box is-done"><i class="fa-solid fa-check-double"></i> All syllabi submitted!</div>
                                                    @endforelse
                                                </div>
                                            </div>
                                        </div>

                                        <div class="ofi-mon-detail-grid" x-show="(rowTab[{{ $pid }}] || 'all') === 'all' || rowTab[{{ $pid }}] === 'tos'" style="margin-top: 12px;">
                                            {{-- TOS Controlled --}}
                                            <div class="ofi-mon-box is-ok">
                                                <div class="ofi-mon-box-head">
                                                    <h4><i class="fa-solid fa-file-circle-check"></i> TOS / Rubrics — Controlled</h4>
                                                    <span class="ofi-mon-box-badge is-ok">{{ $r['tos_actual'] }}</span>
                                                </div>
                                                <div class="ofi-mon-box-body">
                                                    @forelse($r['tos_controlled_groups'] ?? [] as $grp)
                                                        <div class="ofi-mon-yr-group">
                                                            <div class="ofi-mon-yr-head">
                                                                <span class="ofi-mon-yr-lbl">{{ $grp['year'] }}</span>
                                                                <span class="ofi-mon-yr-cnt">{{ count($grp['courses']) }} {{ count($grp['courses']) === 1 ? 'course' : 'courses' }}</span>
                                                            </div>
                                                            @if(! empty($grp['subgroups']))
                                                                <div class="ofi-mon-subprog-wrap">
                                                                    @foreach($grp['subgroups'] as $sub)
                                                                        <div class="ofi-mon-subprog-block">
                                                                            <div class="ofi-mon-subprog-lbl">{{ $sub['label'] }}</div>
                                                                            <div class="ofi-mon-course-list">
                                                                                @foreach($sub['courses'] as $cName)
                                                                                    @php $parsed = $this->parseCourseDisplay((string) $cName); @endphp
                                                                                    <div class="ofi-mon-course-item is-ok">
                                                                                        <div class="ofi-mon-course-main">
                                                                                            @if($parsed['code'] !== '')
                                                                                                <span class="ofi-mon-code-chip">{{ $parsed['code'] }}</span>
                                                                                            @endif
                                                                                            <span class="ofi-mon-course-name">{{ $parsed['name'] }}</span>
                                                                                        </div>
                                                                                        @if($parsed['curriculum'] !== '')
                                                                                            <span class="ofi-mon-curr-chip">{{ $parsed['curriculum'] }}</span>
                                                                                        @endif
                                                                                    </div>
                                                                                @endforeach
                                                                            </div>
                                                                        </div>
                                                                    @endforeach
                                                                </div>
                                                            @else
                                                                <div class="ofi-mon-course-list">
                                                                    @foreach($grp['courses'] as $cName)
                                                                        @php $parsed = $this->parseCourseDisplay((string) $cName); @endphp
                                                                        <div class="ofi-mon-course-item is-ok">
                                                                            <div class="ofi-mon-course-main">
                                                                                @if($parsed['code'] !== '')
                                                                                    <span class="ofi-mon-code-chip">{{ $parsed['code'] }}</span>
                                                                                @endif
                                                                                <span class="ofi-mon-course-name">{{ $parsed['name'] }}</span>
                                                                            </div>
                                                                            @if($parsed['curriculum'] !== '')
                                                                                <span class="ofi-mon-curr-chip">{{ $parsed['curriculum'] }}</span>
                                                                            @endif
                                                                        </div>
                                                                    @endforeach
                                                                </div>
                                                            @endif
                                                        </div>
                                                    @empty
                                                        <div class="ofi-mon-none-box">No controlled TOS / Rubrics yet.</div>
                                                    @endforelse
                                                </div>
                                            </div>

                                            {{-- TOS Lacking --}}
                                            <div class="ofi-mon-box is-warn">
                                                <div class="ofi-mon-box-head">
                                                    <h4><i class="fa-solid fa-clock"></i> TOS / Rubrics — Lacking</h4>
                                                    <span class="ofi-mon-box-badge is-warn">{{ $r['tos_lacking'] }}</span>
                                                </div>
                                                <div class="ofi-mon-box-body">
                                                    @forelse($r['tos_lacking_detailed_groups'] ?? $r['tos_lacking_groups'] ?? [] as $grp)
                                                        <div class="ofi-mon-yr-group">
                                                            <div class="ofi-mon-yr-head">
                                                                <span class="ofi-mon-yr-lbl">{{ $grp['year'] }}</span>
                                                                <span class="ofi-mon-yr-cnt">{{ count($grp['courses']) }} {{ count($grp['courses']) === 1 ? 'course' : 'courses' }}</span>
                                                            </div>
                                                            @if(! empty($grp['subgroups']))
                                                                <div class="ofi-mon-subprog-wrap">
                                                                    @foreach($grp['subgroups'] as $sub)
                                                                        <div class="ofi-mon-subprog-block">
                                                                            <div class="ofi-mon-subprog-lbl">{{ $sub['label'] }}</div>
                                                                            <div class="ofi-mon-course-list">
                                                                                @foreach($sub['courses'] as $cName)
                                                                                    @php $parsed = $this->parseCourseDisplay((string) $cName); @endphp
                                                                                    <div class="ofi-mon-course-item is-warn">
                                                                                        <div class="ofi-mon-course-main">
                                                                                            @if($parsed['code'] !== '')
                                                                                                <span class="ofi-mon-code-chip is-warn">{{ $parsed['code'] }}</span>
                                                                                            @endif
                                                                                            <span class="ofi-mon-course-name">{{ $parsed['name'] }}</span>
                                                                                        </div>
                                                                                        @if($parsed['curriculum'] !== '')
                                                                                            <span class="ofi-mon-curr-chip">{{ $parsed['curriculum'] }}</span>
                                                                                        @endif
                                                                                    </div>
                                                                                @endforeach
                                                                            </div>
                                                                        </div>
                                                                    @endforeach
                                                                </div>
                                                            @else
                                                                <div class="ofi-mon-course-list">
                                                                    @foreach($grp['courses'] as $cName)
                                                                        @php $parsed = $this->parseCourseDisplay((string) $cName); @endphp
                                                                        <div class="ofi-mon-course-item is-warn">
                                                                            <div class="ofi-mon-course-main">
                                                                                @if($parsed['code'] !== '')
                                                                                    <span class="ofi-mon-code-chip is-warn">{{ $parsed['code'] }}</span>
                                                                                @endif
                                                                                <span class="ofi-mon-course-name">{{ $parsed['name'] }}</span>
                                                                            </div>
                                                                            @if($parsed['curriculum'] !== '')
                                                                                <span class="ofi-mon-curr-chip">{{ $parsed['curriculum'] }}</span>
                                                                            @endif
                                                                        </div>
                                                                    @endforeach
                                                                </div>
                                                            @endif
                                                        </div>
                                                    @empty
                                                        <div class="ofi-mon-none-box is-done"><i class="fa-solid fa-check-double"></i> All TOS / Rubrics submitted!</div>
                                                    @endforelse
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" style="text-align:center;padding:32px;color:#64748b;">No programs found under your college.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif
    </div>
</div>
</div>

<style>
[x-cloak] { display: none !important; }
.ofi-mon-shell { padding-bottom: 64px; font-family: inherit; }
.ofi-mon-hdr { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; }
.ofi-mon-hdr-main { min-width: 0; flex: 1; }
.ofi-mon-hdr h1 { margin: 0; font-size: 1.5rem; letter-spacing: -0.02em; color: #0f172a; font-weight: 800; line-height: 1.25; }
.ofi-mon-sub { margin: 6px 0 0; font-size: 0.86rem; color: #475569; line-height: 1.5; }
.ofi-mon-college-badge { display: inline-flex; align-items: center; gap: 8px; padding: 8px 15px; border-radius: 999px; background: #eff6ff; border: 1px solid #bfdbfe; color: #0d2a7a; font-weight: 700; font-size: 0.84rem; box-shadow: 0 1px 2px rgba(13, 42, 122, 0.06); white-space: nowrap; }
.ofi-mon-ro-tag { font-size: 0.67rem; text-transform: uppercase; letter-spacing: 0.04em; padding: 2px 8px; border-radius: 999px; background: #dbeafe; color: #1e40af; font-weight: 700; }

/* Filter bar */
.ofi-mon-filters { display: grid; grid-template-columns: repeat(4, minmax(170px, 1fr)); gap: 14px; background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 16px 18px; margin-bottom: 18px; box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03); }
@media (max-width: 900px) { .ofi-mon-filters { grid-template-columns: 1fr 1fr; } }
.ofi-mon-filter-field { display: flex; flex-direction: column; gap: 6px; }
.ofi-mon-filter-field label { display: inline-flex; align-items: center; gap: 6px; font-size: 0.73rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #475569; }
.ofi-mon-step-dot { display: inline-flex; align-items: center; justify-content: center; width: 17px; height: 17px; border-radius: 999px; background: #0d2a7a; color: #fff; font-size: 0.66rem; font-weight: 800; }
.ofi-mon-filter-field select { padding: 9px 12px; border: 1.5px solid #cbd5e1; border-radius: 9px; font-size: 0.85rem; color: #0f172a; background: #fff; transition: border-color 0.15s ease, box-shadow 0.15s ease, background-color 0.15s ease; }
.ofi-mon-filter-field select:focus { outline: none; border-color: #0d2a7a; box-shadow: 0 0 0 3px rgba(13, 42, 122, 0.1); }
.ofi-mon-filter-field select:disabled { background: #f8fafc; color: #94a3b8; cursor: not-allowed; border-color: #e2e8f0; }

/* Empty state */
.ofi-mon-empty { background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%); border: 1.5px dashed #cbd5e1; border-radius: 16px; padding: 54px 24px; text-align: center; color: #64748b; }
.ofi-mon-empty-ico { width: 54px; height: 54px; margin: 0 auto 14px; border-radius: 14px; background: #eff6ff; color: #0d2a7a; display: inline-flex; align-items: center; justify-content: center; font-size: 1.5rem; }
.ofi-mon-empty h3 { margin: 0 0 6px; font-size: 1.05rem; font-weight: 700; color: #0f172a; }
.ofi-mon-empty p { margin: 0 auto; max-width: 520px; font-size: 0.86rem; line-height: 1.55; }

/* KPI cards */
.ofi-mon-kpis { display: grid; grid-template-columns: repeat(5, 1fr); gap: 14px; margin-bottom: 18px; }
@media (max-width: 1024px) { .ofi-mon-kpis { grid-template-columns: repeat(3, 1fr); } }
@media (max-width: 640px) { .ofi-mon-kpis { grid-template-columns: repeat(2, 1fr); } }
.ofi-mon-kpi { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 15px 17px; box-shadow: 0 2px 6px rgba(15, 23, 42, 0.03); transition: transform 0.15s ease, box-shadow 0.15s ease; display: flex; flex-direction: column; }
.ofi-mon-kpi:hover { transform: translateY(-1px); box-shadow: 0 6px 16px rgba(15, 23, 42, 0.06); }
.ofi-mon-kpi.is-navy { border-top: 3px solid #0d2a7a; }
.ofi-mon-kpi.is-ok { border-top: 3px solid #16a34a; }
.ofi-mon-kpi.is-warn { border-top: 3px solid #d97706; }
.ofi-mon-kpi-top { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 6px; }
.ofi-mon-kpi-lbl { font-size: 0.74rem; color: #64748b; font-weight: 600; line-height: 1.3; }
.ofi-mon-kpi-ico { width: 30px; height: 30px; border-radius: 9px; display: inline-flex; align-items: center; justify-content: center; font-size: 0.82rem; flex-shrink: 0; }
.ofi-mon-kpi.is-navy .ofi-mon-kpi-ico { background: #eff6ff; color: #0d2a7a; }
.ofi-mon-kpi.is-ok .ofi-mon-kpi-ico { background: #dcfce7; color: #15803d; }
.ofi-mon-kpi.is-warn .ofi-mon-kpi-ico { background: #fef3c7; color: #b45309; }
.ofi-mon-kpi-val { display: block; font-size: 1.7rem; font-weight: 800; color: #0f172a; line-height: 1.1; }
.ofi-mon-kpi-bar { height: 5px; border-radius: 999px; background: #e2e8f0; overflow: hidden; margin-top: 8px; }
.ofi-mon-kpi-bar span { display: block; height: 100%; border-radius: 999px; background: #16a34a; transition: width 0.3s ease; }
.ofi-mon-kpi-sub { font-size: 0.72rem; color: #64748b; margin-top: 6px; font-weight: 500; }

/* Program summary table */
.ofi-mon-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; overflow: hidden; box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04); }
.ofi-mon-card-bar { background: linear-gradient(90deg, #0d2a7a 0%, #163b9e 100%); color: #fff; padding: 13px 18px; display: flex; align-items: center; justify-content: space-between; gap: 12px; }
.ofi-mon-card-title { font-size: 0.78rem; font-weight: 800; letter-spacing: 0.06em; }
.ofi-mon-card-count { font-size: 0.76rem; font-weight: 600; padding: 3px 10px; border-radius: 999px; background: rgba(255, 255, 255, 0.16); color: #fff; }
.ofi-mon-table-wrap { overflow-x: auto; }
.ofi-mon-table { width: 100%; border-collapse: collapse; font-size: 0.85rem; }
.ofi-mon-table th { background: #f8fafc; text-align: left; padding: 12px 15px; font-size: 0.71rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #475569; border-bottom: 1px solid #e2e8f0; white-space: nowrap; }
.ofi-mon-table td { padding: 14px 15px; border-bottom: 1px solid #f1f5f9; color: #1e293b; vertical-align: middle; }
.ofi-mon-table tbody tr:not(.ofi-mon-detail-row):hover { background: #f8fafc; }
.ofi-mon-table tbody tr.is-expanded-row { background: #f8fbff; }
.ofi-mon-prog-code { font-weight: 800; color: #0f172a; font-size: 0.9rem; }
.ofi-mon-muted { font-size: 0.75rem; color: #64748b; margin-top: 2px; }
.ofi-mon-count-ok { font-weight: 800; color: #15803d; }
.ofi-mon-count-sep { color: #94a3b8; margin: 0 2px; }
.ofi-mon-count-tot { font-weight: 600; color: #334155; }
.ofi-mon-lacking-pill { display: inline-block; margin-left: 6px; padding: 2px 8px; border-radius: 999px; background: #fef3c7; color: #92400e; font-size: 0.71rem; font-weight: 700; }
.ofi-mon-pct-cell { display: flex; flex-direction: column; gap: 4px; min-width: 72px; }
.ofi-mon-pct-cell strong { font-size: 0.82rem; font-weight: 700; color: #0f172a; }
.ofi-mon-mini-bar { width: 72px; height: 5px; border-radius: 999px; background: #e2e8f0; overflow: hidden; }
.ofi-mon-mini-bar span { display: block; height: 100%; border-radius: 999px; }
.ofi-mon-mini-bar span.is-full { background: #16a34a; }
.ofi-mon-mini-bar span.is-good { background: #2563eb; }
.ofi-mon-mini-bar span.is-low { background: #f59e0b; }
.ofi-mon-status { display: inline-block; padding: 4px 10px; border-radius: 999px; font-size: 0.72rem; font-weight: 700; }
.ofi-mon-status.is-controlled, .ofi-mon-status.is-released { background: #dcfce7; color: #166534; }
.ofi-mon-status.is-incomplete, .ofi-mon-status.is-late_submission { background: #fef3c7; color: #92400e; }
.ofi-mon-status.is-none { background: #f1f5f9; color: #64748b; }
.ofi-mon-toggle-btn { display: inline-flex; align-items: center; gap: 7px; padding: 7px 13px; border-radius: 9px; border: 1px solid #cbd5e1; background: #fff; font-size: 0.78rem; font-weight: 700; color: #0d2a7a; cursor: pointer; transition: all 0.15s ease; white-space: nowrap; }
.ofi-mon-toggle-btn:hover, .ofi-mon-toggle-btn.is-open { background: #eff6ff; border-color: #93c5fd; }
.ofi-mon-toggle-btn i { transition: transform 0.2s ease; font-size: 0.7rem; }

/* Expanded Course Breakdown Drawer */
.ofi-mon-detail-row td { background: #f1f5f9; padding: 16px 18px 20px; border-bottom: 2px solid #e2e8f0; }
.ofi-mon-drawer { display: flex; flex-direction: column; }
.ofi-mon-drawer-bar { display: flex; align-items: center; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 12px; }
.ofi-mon-drawer-title { display: inline-flex; align-items: center; gap: 8px; font-size: 0.84rem; font-weight: 700; color: #0f172a; }
.ofi-mon-drawer-title i { color: #0d2a7a; }
.ofi-mon-drawer-tabs { display: inline-flex; gap: 4px; background: #e2e8f0; padding: 3px; border-radius: 9px; }
.ofi-mon-drawer-tabs button { border: none; background: transparent; padding: 5px 12px; border-radius: 7px; font-size: 0.75rem; font-weight: 700; color: #475569; cursor: pointer; transition: all 0.15s ease; }
.ofi-mon-drawer-tabs button.is-active { background: #fff; color: #0d2a7a; box-shadow: 0 1px 3px rgba(15, 23, 42, 0.1); }
.ofi-mon-detail-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
@media (max-width: 860px) { .ofi-mon-detail-grid { grid-template-columns: 1fr; } }

.ofi-mon-box { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; overflow: hidden; box-shadow: 0 1px 4px rgba(15, 23, 42, 0.04); display: flex; flex-direction: column; }
.ofi-mon-box.is-ok { border-top: 3px solid #16a34a; }
.ofi-mon-box.is-warn { border-top: 3px solid #d97706; }
.ofi-mon-box-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 12px 15px; border-bottom: 1px solid #f1f5f9; background: #fafcff; }
.ofi-mon-box-head h4 { margin: 0; font-size: 0.84rem; font-weight: 700; color: #0f172a; display: flex; align-items: center; gap: 8px; }
.ofi-mon-box.is-ok .ofi-mon-box-head h4 i { color: #16a34a; }
.ofi-mon-box.is-warn .ofi-mon-box-head h4 i { color: #d97706; }
.ofi-mon-box-badge { font-size: 0.74rem; font-weight: 800; padding: 2px 9px; border-radius: 999px; }
.ofi-mon-box-badge.is-ok { background: #dcfce7; color: #166534; }
.ofi-mon-box-badge.is-warn { background: #fef3c7; color: #92400e; }
.ofi-mon-box-body { padding: 12px 15px 14px; max-height: 360px; overflow-y: auto; display: flex; flex-direction: column; gap: 12px; }

.ofi-mon-yr-group { display: flex; flex-direction: column; gap: 6px; }
.ofi-mon-yr-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
.ofi-mon-yr-lbl { display: inline-flex; align-items: center; font-size: 0.7rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.04em; color: #1e40af; background: #eff6ff; border: 1px solid #dbeafe; padding: 2px 9px; border-radius: 6px; }
.ofi-mon-yr-cnt { font-size: 0.71rem; font-weight: 600; color: #64748b; }

.ofi-mon-course-list { display: flex; flex-direction: column; gap: 6px; }
.ofi-mon-course-item { display: flex; align-items: flex-start; justify-content: space-between; gap: 10px; padding: 8px 10px; border-radius: 8px; border: 1px solid #e2e8f0; background: #ffffff; transition: border-color 0.15s ease, background-color 0.15s ease; }
.ofi-mon-course-item:hover { background: #f8fafc; border-color: #cbd5e1; }
.ofi-mon-course-main { display: flex; align-items: baseline; gap: 8px; flex-wrap: wrap; min-width: 0; flex: 1; }
.ofi-mon-code-chip,
.ofi-mon-code-chip.is-warn { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 0.75rem; font-weight: 700; padding: 2px 7px; border-radius: 5px; background: #eff6ff; color: #0d2a7a; white-space: nowrap; flex-shrink: 0; }
.ofi-mon-course-name { font-size: 0.81rem; font-weight: 600; color: #0f172a; line-height: 1.35; word-break: break-word; }
.ofi-mon-curr-chip { font-size: 0.68rem; font-weight: 600; color: #1e40af; background: #eff6ff; border: 1px solid #dbeafe; padding: 2px 8px; border-radius: 999px; white-space: nowrap; flex-shrink: 0; }
.ofi-mon-none-box { padding: 14px 12px; border-radius: 8px; background: #f8fafc; color: #64748b; font-size: 0.8rem; font-style: italic; text-align: center; }
.ofi-mon-none-box.is-done { background: #f0fdf4; color: #15803d; font-style: normal; font-weight: 600; display: flex; align-items: center; justify-content: center; gap: 6px; }

/* Dark mode */
[data-theme="dark"] .ofi-mon-hdr h1 { color: #f8fafc; }
[data-theme="dark"] .ofi-mon-sub { color: #94a3b8; }
[data-theme="dark"] .ofi-mon-sub strong { color: #e2e8f0; }
[data-theme="dark"] .ofi-mon-college-badge { background: #131c2e; border-color: #1e3a5f; color: #93c5fd; box-shadow: none; }
[data-theme="dark"] .ofi-mon-ro-tag { background: rgba(59, 130, 246, 0.2); color: #bfdbfe; }

[data-theme="dark"] .ofi-mon-filters { background: #0f172a; border-color: #1e293b; box-shadow: none; }
[data-theme="dark"] .ofi-mon-filter-field label { color: #94a3b8; }
[data-theme="dark"] .ofi-mon-step-dot { background: #2563eb; color: #fff; }
[data-theme="dark"] .ofi-mon-filter-field select { background: #0b0f19; border-color: #334155; color: #f8fafc; }
[data-theme="dark"] .ofi-mon-filter-field select:focus { border-color: #3b82f6; box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.2); }
[data-theme="dark"] .ofi-mon-filter-field select:disabled { background: #111827; color: #64748b; border-color: #1e293b; }

[data-theme="dark"] .ofi-mon-empty { background: linear-gradient(180deg, #0f172a 0%, #0b1120 100%); border-color: #334155; color: #94a3b8; }
[data-theme="dark"] .ofi-mon-empty-ico { background: rgba(37, 99, 235, 0.16); border: 1px solid rgba(59, 130, 246, 0.28); color: #93c5fd; }
[data-theme="dark"] .ofi-mon-empty h3 { color: #f8fafc; }
[data-theme="dark"] .ofi-mon-empty strong { color: #e2e8f0; }

[data-theme="dark"] .ofi-mon-kpi { background: #0f172a; border-color: #1e293b; box-shadow: none; }
[data-theme="dark"] .ofi-mon-kpi:hover { box-shadow: 0 8px 20px rgba(0, 0, 0, 0.35); }
[data-theme="dark"] .ofi-mon-kpi.is-navy { border-top-color: #3b82f6; }
[data-theme="dark"] .ofi-mon-kpi-lbl,
[data-theme="dark"] .ofi-mon-kpi-sub { color: #94a3b8; }
[data-theme="dark"] .ofi-mon-kpi-val { color: #f8fafc; }
[data-theme="dark"] .ofi-mon-kpi-bar { background: #1e293b; }
[data-theme="dark"] .ofi-mon-kpi.is-navy .ofi-mon-kpi-ico { background: rgba(37, 99, 235, 0.2); color: #93c5fd; }
[data-theme="dark"] .ofi-mon-kpi.is-ok .ofi-mon-kpi-ico { background: rgba(22, 163, 74, 0.2); color: #86efac; }
[data-theme="dark"] .ofi-mon-kpi.is-warn .ofi-mon-kpi-ico { background: rgba(217, 119, 6, 0.2); color: #fcd34d; }

[data-theme="dark"] .ofi-mon-card { background: #0f172a; border-color: #1e293b; box-shadow: none; }
[data-theme="dark"] .ofi-mon-card-bar { background: #0d2a7a; }
[data-theme="dark"] .ofi-mon-table th { background: #111827; color: #94a3b8; border-bottom-color: #1e293b; }
[data-theme="dark"] .ofi-mon-table td { border-bottom-color: #1e293b; color: #e2e8f0; }
[data-theme="dark"] .ofi-mon-table tbody tr:not(.ofi-mon-detail-row):hover { background: rgba(30, 41, 59, 0.55); }
[data-theme="dark"] .ofi-mon-table tbody tr.is-expanded-row { background: rgba(30, 58, 138, 0.2); }
[data-theme="dark"] .ofi-mon-prog-code,
[data-theme="dark"] .ofi-mon-pct-cell strong { color: #f8fafc; }
[data-theme="dark"] .ofi-mon-muted,
[data-theme="dark"] .ofi-mon-count-sep { color: #94a3b8; }
[data-theme="dark"] .ofi-mon-count-ok { color: #4ade80; }
[data-theme="dark"] .ofi-mon-count-tot { color: #cbd5e1; }
[data-theme="dark"] .ofi-mon-lacking-pill { background: rgba(217, 119, 6, 0.22); color: #fcd34d; }
[data-theme="dark"] .ofi-mon-mini-bar { background: #1e293b; }
[data-theme="dark"] .ofi-mon-status.is-controlled,
[data-theme="dark"] .ofi-mon-status.is-released { background: rgba(22, 163, 74, 0.2); color: #86efac; }
[data-theme="dark"] .ofi-mon-status.is-incomplete,
[data-theme="dark"] .ofi-mon-status.is-late_submission { background: rgba(217, 119, 6, 0.2); color: #fcd34d; }
[data-theme="dark"] .ofi-mon-status.is-none { background: #1e293b; color: #94a3b8; }
[data-theme="dark"] .ofi-mon-toggle-btn { background: #111827; border-color: #334155; color: #93c5fd; }
[data-theme="dark"] .ofi-mon-toggle-btn:hover,
[data-theme="dark"] .ofi-mon-toggle-btn.is-open { background: rgba(37, 99, 235, 0.2); border-color: #3b82f6; color: #bfdbfe; }

[data-theme="dark"] .ofi-mon-detail-row td { background: #0b1120; border-bottom-color: #1e293b; }
[data-theme="dark"] .ofi-mon-drawer-title { color: #f8fafc; }
[data-theme="dark"] .ofi-mon-drawer-title i { color: #60a5fa; }
[data-theme="dark"] .ofi-mon-drawer-tabs { background: #1e293b; }
[data-theme="dark"] .ofi-mon-drawer-tabs button { color: #94a3b8; }
[data-theme="dark"] .ofi-mon-drawer-tabs button.is-active { background: #0f172a; color: #93c5fd; box-shadow: none; }

[data-theme="dark"] .ofi-mon-box { background: #0f172a; border-color: #1e293b; box-shadow: none; }
[data-theme="dark"] .ofi-mon-box-head { background: #111827; border-bottom-color: #1e293b; }
[data-theme="dark"] .ofi-mon-box-head h4 { color: #f8fafc; }
[data-theme="dark"] .ofi-mon-box-badge.is-ok { background: rgba(22, 163, 74, 0.2); color: #86efac; }
[data-theme="dark"] .ofi-mon-box-badge.is-warn { background: rgba(217, 119, 6, 0.2); color: #fcd34d; }
[data-theme="dark"] .ofi-mon-yr-lbl { background: rgba(37, 99, 235, 0.18); border-color: rgba(96, 165, 250, 0.3); color: #93c5fd; }
[data-theme="dark"] .ofi-mon-yr-cnt { background: rgba(59, 130, 246, 0.25); color: #bfdbfe; padding: 1px 8px; border-radius: 999px; font-weight: 700; }
[data-theme="dark"] .ofi-mon-course-item,
[data-theme="dark"] .ofi-mon-course-item.is-ok,
[data-theme="dark"] .ofi-mon-course-item.is-warn { background: #162032; border-color: #263449; }
[data-theme="dark"] .ofi-mon-course-item:hover { background: #1e293b; border-color: #334155; }
[data-theme="dark"] .ofi-mon-code-chip,
[data-theme="dark"] .ofi-mon-code-chip.is-warn { background: rgba(59, 130, 246, 0.2); color: #93c5fd; }
[data-theme="dark"] .ofi-mon-course-name { color: #f1f5f9; }
[data-theme="dark"] .ofi-mon-curr-chip { background: rgba(59, 130, 246, 0.16); border-color: rgba(96, 165, 250, 0.3); color: #93c5fd; }
[data-theme="dark"] .ofi-mon-none-box { background: #111827; color: #94a3b8; }
[data-theme="dark"] .ofi-mon-none-box.is-done { background: rgba(22, 163, 74, 0.15); color: #86efac; }
.ofi-mon-subprog-wrap { display: flex; flex-direction: column; gap: 10px; padding-left: 6px; border-left: 2px solid #e2e8f0; margin-left: 4px; }
.ofi-mon-subprog-block { display: flex; flex-direction: column; gap: 5px; }
.ofi-mon-subprog-lbl { font-size: 0.74rem; font-weight: 800; color: #334155; letter-spacing: 0.03em; text-transform: uppercase; padding-left: 2px; }
[data-theme="dark"] .ofi-mon-subprog-wrap { border-left-color: #334155; }
[data-theme="dark"] .ofi-mon-subprog-lbl { color: #cbd5e1; }
</style>
