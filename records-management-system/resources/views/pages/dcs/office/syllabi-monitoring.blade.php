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

        // Default to active school year and first semester for instant visibility
        if (Schema::hasTable('dcs_school_years')) {
            $activeSy = Schema::hasColumn('dcs_school_years', 'is_active')
                ? DB::table('dcs_school_years')->where('is_active', true)->value('id')
                : null;
            $this->schoolYearId = (string) ($activeSy ?: (DB::table('dcs_school_years')->orderByDesc('id')->value('id') ?? ''));
        }
        if (Schema::hasTable('dcs_semesters')) {
            $this->semesterId = (string) (DB::table('dcs_semesters')->orderBy('id')->value('id') ?? '');
        }
    }

    public function with(): array
    {
        $schoolYearId = $this->schoolYearId !== '' ? (int) $this->schoolYearId : null;
        $semesterId = $this->semesterId !== '' ? (int) $this->semesterId : null;
        $curriculumId = $this->curriculumId !== '' ? (int) $this->curriculumId : null;
        $courseType = $this->courseType !== '' ? $this->courseType : null;

        if ($courseType && ! in_array($courseType, SyllabiMonitoringHelper::COURSE_TYPES, true)) {
            $this->courseType = '';
            $courseType = null;
        }

        $schoolYears = DB::table('dcs_school_years')->orderByDesc('school_year')->get(['id', 'school_year']);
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
            'courseTypes' => SyllabiMonitoringHelper::COURSE_TYPES,
            'remarksLabels' => SyllabiMonitoringHelper::REMARKS,
            'report' => $report,
        ];
    }
}; ?>

<main class="ofi-mon-page" x-data="{ openRow: {} }">
    <header class="ofi-mon-hdr">
        <div>
            <div class="ofi-mon-crumb">Document Control System / Office Intake / <span>Syllabi &amp; TOS/Rubrics Monitoring</span></div>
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
            <label>Academic Year</label>
            <select wire:model.live="schoolYearId">
                <option value="">Select academic year…</option>
                @foreach($schoolYears as $sy)
                    <option value="{{ $sy->id }}">{{ $sy->school_year }}</option>
                @endforeach
            </select>
        </div>
        <div class="ofi-mon-filter-field">
            <label>Semester</label>
            <select wire:model.live="semesterId">
                <option value="">Select semester…</option>
                @foreach($semesters as $sem)
                    <option value="{{ $sem->id }}">{{ $sem->semester_name }}</option>
                @endforeach
            </select>
        </div>
        <div class="ofi-mon-filter-field">
            <label>Curriculum Version</label>
            <select wire:model.live="curriculumId">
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
            <select wire:model.live="courseType">
                <option value="">All course types</option>
                @foreach($courseTypes as $ct)
                    <option value="{{ $ct }}">{{ $ct }}</option>
                @endforeach
            </select>
        </div>
    </section>

    @if(! ($report['ready'] ?? false))
        <div class="ofi-mon-empty">
            <i class="fa-solid fa-chart-column"></i>
            <p>Select an Academic Year and Semester above to view your college's Syllabi &amp; TOS/Rubrics monitoring.</p>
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
        @endphp

        <section class="ofi-mon-kpis">
            <div class="ofi-mon-kpi">
                <span class="ofi-mon-kpi-lbl">Total Courses (Target)</span>
                <strong class="ofi-mon-kpi-val">{{ $sylTarget }}</strong>
            </div>
            <div class="ofi-mon-kpi is-ok">
                <span class="ofi-mon-kpi-lbl">Syllabi Controlled</span>
                <strong class="ofi-mon-kpi-val">{{ $sylActual }}</strong>
            </div>
            <div class="ofi-mon-kpi is-warn">
                <span class="ofi-mon-kpi-lbl">Syllabi Lacking</span>
                <strong class="ofi-mon-kpi-val">{{ $sylLacking }}</strong>
            </div>
            <div class="ofi-mon-kpi is-ok">
                <span class="ofi-mon-kpi-lbl">TOS / Rubrics Controlled</span>
                <strong class="ofi-mon-kpi-val">{{ $tosActual }}</strong>
            </div>
            <div class="ofi-mon-kpi is-warn">
                <span class="ofi-mon-kpi-lbl">TOS / Rubrics Lacking</span>
                <strong class="ofi-mon-kpi-val">{{ $tosLacking }}</strong>
            </div>
        </section>

        <section class="ofi-mon-card">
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
                            <th style="width:150px;text-align:right;">Courses Breakdown</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $r)
                            @php
                                $pid = (int) $r['program_id'];
                                $sylPct = $r['syllabi_pct'];
                                $tosPct = $r['tos_pct'];
                                $sylStatusKey = (string) ($r['syllabi_status'] ?? '');
                                $tosStatusKey = (string) ($r['tos_status'] ?? '');
                            @endphp
                            <tr wire:key="mon-prog-{{ $pid }}">
                                <td>
                                    <strong>{{ $r['program_code'] ?: $r['program_name'] }}</strong>
                                    @if($r['program_code'] && $r['program_name'])
                                        <div class="ofi-mon-muted">{{ $r['program_name'] }}</div>
                                    @endif
                                </td>
                                <td>
                                    <span class="ofi-mon-count-ok">{{ $r['syllabi_actual'] }}</span> / {{ $r['syllabi_target'] }}
                                    @if($r['syllabi_lacking'] > 0)
                                        <span class="ofi-mon-lacking-pill">{{ $r['syllabi_lacking'] }} lacking</span>
                                    @endif
                                </td>
                                <td>{{ $sylPct === null ? '—' : rtrim(rtrim(number_format((float) $sylPct, 1), '0'), '.') . '%' }}</td>
                                <td>
                                    <span class="ofi-mon-status is-{{ $sylStatusKey ?: 'none' }}">
                                        {{ $remarksLabels[$sylStatusKey] ?? 'Pending' }}
                                    </span>
                                </td>
                                <td>
                                    <span class="ofi-mon-count-ok">{{ $r['tos_actual'] }}</span> / {{ $r['tos_target'] }}
                                    @if($r['tos_lacking'] > 0)
                                        <span class="ofi-mon-lacking-pill">{{ $r['tos_lacking'] }} lacking</span>
                                    @endif
                                </td>
                                <td>{{ $tosPct === null ? '—' : rtrim(rtrim(number_format((float) $tosPct, 1), '0'), '.') . '%' }}</td>
                                <td>
                                    <span class="ofi-mon-status is-{{ $tosStatusKey ?: 'none' }}">
                                        {{ $remarksLabels[$tosStatusKey] ?? 'Pending' }}
                                    </span>
                                </td>
                                <td style="text-align:right;">
                                    <button
                                        type="button"
                                        class="ofi-mon-toggle-btn"
                                        @click="openRow[{{ $pid }}] = !openRow[{{ $pid }}]"
                                    >
                                        <span x-text="openRow[{{ $pid }}] ? 'Hide courses' : 'View courses'"></span>
                                        <i class="fa-solid fa-chevron-down" :style="openRow[{{ $pid }}] ? 'transform:rotate(180deg)' : ''"></i>
                                    </button>
                                </td>
                            </tr>
                            <tr x-show="openRow[{{ $pid }}]" x-cloak class="ofi-mon-detail-row">
                                <td colspan="8">
                                    <div class="ofi-mon-detail-grid">
                                        {{-- Syllabi Controlled --}}
                                        <div class="ofi-mon-box is-ok">
                                            <h4><i class="fa-solid fa-circle-check"></i> Syllabi — Controlled ({{ $r['syllabi_actual'] }})</h4>
                                            @forelse($r['syllabi_controlled_groups'] ?? [] as $grp)
                                                <div class="ofi-mon-yr-group">
                                                    <span class="ofi-mon-yr-lbl">{{ $grp['year'] }}</span>
                                                    <ul>
                                                        @foreach($grp['courses'] as $cName)
                                                            <li>{{ $cName }}</li>
                                                        @endforeach
                                                    </ul>
                                                </div>
                                            @empty
                                                <p class="ofi-mon-none">No controlled syllabi yet.</p>
                                            @endforelse
                                        </div>

                                        {{-- Syllabi Lacking --}}
                                        <div class="ofi-mon-box is-warn">
                                            <h4><i class="fa-solid fa-clock"></i> Syllabi — Lacking ({{ $r['syllabi_lacking'] }})</h4>
                                            @forelse($r['syllabi_lacking_groups'] ?? [] as $grp)
                                                <div class="ofi-mon-yr-group">
                                                    <span class="ofi-mon-yr-lbl">{{ $grp['year'] }}</span>
                                                    <ul>
                                                        @foreach($grp['courses'] as $cName)
                                                            <li>{{ $cName }}</li>
                                                        @endforeach
                                                    </ul>
                                                </div>
                                            @empty
                                                <p class="ofi-mon-none">All syllabi submitted!</p>
                                            @endforelse
                                        </div>

                                        {{-- TOS Controlled --}}
                                        <div class="ofi-mon-box is-ok">
                                            <h4><i class="fa-solid fa-circle-check"></i> TOS / Rubrics — Controlled ({{ $r['tos_actual'] }})</h4>
                                            @forelse($r['tos_controlled_groups'] ?? [] as $grp)
                                                <div class="ofi-mon-yr-group">
                                                    <span class="ofi-mon-yr-lbl">{{ $grp['year'] }}</span>
                                                    <ul>
                                                        @foreach($grp['courses'] as $cName)
                                                            <li>{{ $cName }}</li>
                                                        @endforeach
                                                    </ul>
                                                </div>
                                            @empty
                                                <p class="ofi-mon-none">No controlled TOS / Rubrics yet.</p>
                                            @endforelse
                                        </div>

                                        {{-- TOS Lacking --}}
                                        <div class="ofi-mon-box is-warn">
                                            <h4><i class="fa-solid fa-clock"></i> TOS / Rubrics — Lacking ({{ $r['tos_lacking'] }})</h4>
                                            @forelse($r['tos_lacking_groups'] ?? [] as $grp)
                                                <div class="ofi-mon-yr-group">
                                                    <span class="ofi-mon-yr-lbl">{{ $grp['year'] }}</span>
                                                    <ul>
                                                        @foreach($grp['courses'] as $cName)
                                                            <li>{{ $cName }}</li>
                                                        @endforeach
                                                    </ul>
                                                </div>
                                            @empty
                                                <p class="ofi-mon-none">All TOS / Rubrics submitted!</p>
                                            @endforelse
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" style="text-align:center;padding:28px;color:#64748b;">No programs found under your college.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif
</main>

<style>
[x-cloak] { display: none !important; }
.ofi-mon-page { padding: 24px 28px; max-width: 1320px; margin: 0 auto; }
.ofi-mon-hdr { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap; margin-bottom: 18px; }
.ofi-mon-crumb { font-size: 0.78rem; color: #64748b; margin-bottom: 4px; }
.ofi-mon-crumb span { color: #0d2a7a; font-weight: 600; }
.ofi-mon-hdr h1 { margin: 0; font-size: 1.45rem; color: #0f172a; font-weight: 700; }
.ofi-mon-sub { margin: 4px 0 0; font-size: 0.85rem; color: #475569; }
.ofi-mon-college-badge { display: inline-flex; align-items: center; gap: 8px; padding: 8px 14px; border-radius: 999px; background: #eff6ff; border: 1px solid #bfdbfe; color: #0d2a7a; font-weight: 700; font-size: 0.85rem; }
.ofi-mon-ro-tag { font-size: 0.68rem; text-transform: uppercase; padding: 2px 7px; border-radius: 999px; background: #e2e8f0; color: #475569; font-weight: 700; }
.ofi-mon-filters { display: grid; grid-template-columns: repeat(4, minmax(170px, 1fr)); gap: 12px; background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px 16px; margin-bottom: 16px; }
@media (max-width: 860px) { .ofi-mon-filters { grid-template-columns: 1fr 1fr; } }
.ofi-mon-filter-field { display: flex; flex-direction: column; gap: 5px; }
.ofi-mon-filter-field label { font-size: 0.76rem; font-weight: 600; color: #475569; }
.ofi-mon-filter-field select { padding: 8px 10px; border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: 0.85rem; color: #0f172a; background: #fff; }
.ofi-mon-empty { background: #fff; border: 1px dashed #cbd5e1; border-radius: 12px; padding: 48px 24px; text-align: center; color: #64748b; }
.ofi-mon-empty i { font-size: 2rem; color: #94a3b8; margin-bottom: 10px; }
.ofi-mon-kpis { display: grid; grid-template-columns: repeat(5, 1fr); gap: 12px; margin-bottom: 16px; }
@media (max-width: 900px) { .ofi-mon-kpis { grid-template-columns: repeat(2, 1fr); } }
.ofi-mon-kpi { background: #fff; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px 16px; }
.ofi-mon-kpi.is-ok { border-left: 4px solid #16a34a; }
.ofi-mon-kpi.is-warn { border-left: 4px solid #d97706; }
.ofi-mon-kpi-lbl { display: block; font-size: 0.74rem; color: #64748b; font-weight: 600; margin-bottom: 4px; }
.ofi-mon-kpi-val { font-size: 1.4rem; color: #0f172a; }
.ofi-mon-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; overflow: hidden; box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04); }
.ofi-mon-table-wrap { overflow-x: auto; }
.ofi-mon-table { width: 100%; border-collapse: collapse; font-size: 0.85rem; }
.ofi-mon-table th { background: #f8fafc; text-align: left; padding: 11px 13px; font-size: 0.73rem; text-transform: uppercase; letter-spacing: 0.03em; color: #475569; border-bottom: 1px solid #e2e8f0; }
.ofi-mon-table td { padding: 11px 13px; border-bottom: 1px solid #f1f5f9; color: #1e293b; vertical-align: middle; }
.ofi-mon-muted { font-size: 0.74rem; color: #64748b; }
.ofi-mon-count-ok { font-weight: 700; color: #15803d; }
.ofi-mon-lacking-pill { display: inline-block; margin-left: 6px; padding: 1px 7px; border-radius: 999px; background: #fef3c7; color: #92400e; font-size: 0.72rem; font-weight: 700; }
.ofi-mon-status { display: inline-block; padding: 2px 9px; border-radius: 999px; font-size: 0.74rem; font-weight: 700; }
.ofi-mon-status.is-controlled, .ofi-mon-status.is-released { background: #dcfce7; color: #166534; }
.ofi-mon-status.is-incomplete, .ofi-mon-status.is-late_submission { background: #fef3c7; color: #92400e; }
.ofi-mon-status.is-none { background: #f1f5f9; color: #64748b; }
.ofi-mon-toggle-btn { display: inline-flex; align-items: center; gap: 6px; padding: 6px 11px; border-radius: 8px; border: 1px solid #cbd5e1; background: #fff; font-size: 0.78rem; font-weight: 600; color: #0d2a7a; cursor: pointer; }
.ofi-mon-toggle-btn:hover { background: #eff6ff; border-color: #93c5fd; }
.ofi-mon-detail-row td { background: #f8fafc; padding: 14px 16px; }
.ofi-mon-detail-grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 12px; }
@media (max-width: 820px) { .ofi-mon-detail-grid { grid-template-columns: 1fr; } }
.ofi-mon-box { background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; }
.ofi-mon-box.is-ok { border-top: 3px solid #16a34a; }
.ofi-mon-box.is-warn { border-top: 3px solid #d97706; }
.ofi-mon-box h4 { margin: 0 0 8px; font-size: 0.84rem; color: #0f172a; display: flex; align-items: center; gap: 6px; }
.ofi-mon-box.is-ok h4 i { color: #16a34a; }
.ofi-mon-box.is-warn h4 i { color: #d97706; }
.ofi-mon-yr-group { margin-bottom: 8px; }
.ofi-mon-yr-lbl { display: inline-block; font-size: 0.72rem; font-weight: 700; color: #475569; background: #f1f5f9; padding: 1px 7px; border-radius: 5px; margin-bottom: 4px; }
.ofi-mon-yr-group ul { margin: 0; padding-left: 18px; font-size: 0.8rem; color: #334155; }
.ofi-mon-yr-group li { margin: 2px 0; }
.ofi-mon-none { margin: 0; font-size: 0.8rem; color: #64748b; font-style: italic; }
</style>
