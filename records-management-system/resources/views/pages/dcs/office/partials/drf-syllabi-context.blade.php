{{--
  DCS PARTIAL: Office Intake partial (drf-syllabi-context.blade.php)
  FILE: resources/views/pages/dcs/office/partials/drf-syllabi-context.blade.php
  DEBUG: OfficeIntakeHelper + office-intake.js / office-intake.css
--}}
{{--
DCS file: Syllabi/TOS context fields on office DRF. Shown after Internal Forms + syllabi-like sub-type.
All course types require college + program (catalog is per program).
--}}
@php
    $sylOldCollege = (string) old('collegeId', (string) ($oldCollegeId ?? ''));
    $sylOldProgram = (string) old('programId', (string) ($oldProgramId ?? ''));
    $sylOldProgramIds = array_values(array_unique(array_filter(array_map('strval', (array) old('programIds', $oldProgramIds ?? [])))));
    $sylOldSemester = (string) old('semesterId', (string) ($oldSemesterId ?? ''));
    $sylOldCourse = (string) old('courseId', (string) ($oldCourseId ?? ''));
    $sylOldCourseIds = array_values(array_unique(array_filter(array_map('strval', (array) old('courseIds', $oldCourseIds ?? [])))));
    $sylOldSchoolYear = (string) old('schoolYearId', (string) ($oldSchoolYearId ?? ''));
    $sylOldCourseType = (string) old('courseType', (string) ($oldCourseType ?? ''));
    $sylAllowBatch = (bool) ($allowBatchMode ?? true);
    $sylOldMode = $sylAllowBatch
        ? strtolower(trim((string) old('syllabiMode', (string) ($oldSyllabiMode ?? 'single'))))
        : 'single';
    if (! in_array($sylOldMode, ['single', 'batch'], true)) {
        $sylOldMode = 'single';
    }
    $sylOldBatchItems = is_array($oldBatchItems ?? null) ? $oldBatchItems : (array) old('batchItems', []);
    $sylVisible = (bool) ($syllabiContextVisible ?? false);
@endphp
<div
    class="ofi-syllabi-context{{ $sylVisible ? '' : ' is-ofi-hidden' }}{{ $sylOldMode === 'batch' ? ' is-batch-mode' : '' }}"
    id="ofiDrfSyllabiContext"
    data-sub-name="{{ $subTypeName ?? '' }}"
    @if(! $sylVisible) hidden @endif
>
    <div class="ofi-syllabi-head">
        <div class="ofi-syllabi-head-title">
            <span class="ofi-syllabi-head-icon"><i class="fa-solid fa-book-open"></i></span>
            <div>
                <strong id="ofiDrfSyllabiHeading">Syllabi Course Details</strong>
                <span class="ofi-syllabi-head-sub">
                    @if($sylAllowBatch)
                        Single creates 1 DRF; Batch creates a separate DRF per selected course (with its own title and originator, sharing one description).
                    @else
                        Course context for this Syllabi / TOS-Rubrics request.
                    @endif
                </span>
            </div>
        </div>
        @if($sylAllowBatch)
            <div class="ofi-mode-switch" id="ofiDrfSyllabiModeSwitch" role="tablist" aria-label="Request mode">
                <button type="button" class="ofi-mode-btn{{ $sylOldMode === 'single' ? ' is-active' : '' }}" data-syllabi-mode="single" role="tab" aria-selected="{{ $sylOldMode === 'single' ? 'true' : 'false' }}">
                    <i class="fa-regular fa-file"></i> Single
                </button>
                <button type="button" class="ofi-mode-btn{{ $sylOldMode === 'batch' ? ' is-active' : '' }}" data-syllabi-mode="batch" role="tab" aria-selected="{{ $sylOldMode === 'batch' ? 'true' : 'false' }}">
                    <i class="fa-solid fa-layer-group"></i> Batch
                </button>
            </div>
        @endif
        <input type="hidden" id="ofiDrfSyllabiMode" name="syllabiMode" value="{{ $sylOldMode }}" @disabled(! $sylVisible)>
    </div>
    <p id="ofiDrfRecurSyllabiHint" class="ofi-hint" hidden style="margin:0 0 10px;"></p>
    <div id="ofiDrfNewSylGuard" class="ofi-alert err" hidden style="margin:0 0 12px;align-items:flex-start;justify-content:space-between;gap:12px;">
        <div>
            <strong id="ofiDrfNewSylGuardTitle">Use Recurring DRF instead</strong>
            <p id="ofiDrfNewSylGuardText" style="margin:4px 0 0;"></p>
        </div>
        <a id="ofiDrfNewSylGuardLink" href="{{ route('dcs.office.drf.create', ['mode' => 'recurring'], false) }}" class="reg-btn reg-btn-save" style="white-space:nowrap;flex-shrink:0;">
            <i class="fa-solid fa-rotate" aria-hidden="true"></i> Switch to Recurring DRF
        </a>
    </div>

    @if(! empty($isNonCollegeOffice))
        <div id="ofiDrfNonCollegeErr" class="ofi-non-college-err" role="alert">
            <div class="ofi-non-college-err-ico" aria-hidden="true">
                <i class="fa-solid fa-ban"></i>
            </div>
            <div class="ofi-non-college-err-body">
                @if(! empty($isCollegeMissingClearance))
                    <strong>Not Allowed — College Syllabi Clearance Required</strong>
                    <p>Requesting <strong>Syllabi</strong> or <strong>TOS / Rubrics</strong> requires College Records Custodian clearance (Curriculum &amp; Courses or Syllabi &amp; TOS Monitoring). Your account in <strong>{{ $userOfficeName ?: 'Current Office' }}</strong> does not have this clearance. Please ask your administrator to grant it or select a different Document Type / Sub-Type.</p>
                @else
                    <strong>Not Allowed — Academic Colleges Only</strong>
                    <p>Only academic colleges can request <strong>Syllabi</strong> or <strong>TOS / Rubrics</strong>. Your office (<strong>{{ $userOfficeName ?: 'Current Office' }}</strong>) is not registered as an academic college. Please choose a different Document Type / Sub-Type.</p>
                @endif
            </div>
        </div>
    @endif

    <div class="reg-grid-3 ofi-syllabi-grid"@if(! empty($isNonCollegeOffice)) hidden style="display:none;"@endif>
        <div class="reg-field" style="margin:0;" id="ofiDrfCollegeWrap">
            <label for="ofiDrfCollegeId">College <span class="ofi-req">*</span></label>
            <select id="ofiDrfCollegeId" name="collegeId" data-locked-college-id="{{ (int) ($lockedCollegeId ?? 0) }}" @disabled(! $sylVisible || ! empty($isNonCollegeOffice)) @required($sylVisible && empty($isNonCollegeOffice))>
                <option value="" disabled selected hidden>Select college…</option>
            </select>
            @if((int) ($lockedCollegeId ?? 0) > 0)
                <input type="hidden" id="ofiDrfLockedCollegeHidden" name="collegeId" value="{{ (int) $lockedCollegeId }}" @disabled(! $sylVisible)>
            @endif
        </div>
        <div class="reg-field" style="margin:0;" id="ofiDrfCourseTypeWrap">
            <div class="ofi-ct-label-row">
                <label for="ofiDrfCourseType">Course type <span class="ofi-req">*</span></label>
                <button type="button" id="ofiDrfCourseTypeAllBtn" class="ofi-ct-all-btn" hidden>All</button>
            </div>
            <select id="ofiDrfCourseType" name="courseType" @disabled(! $sylVisible || $sylOldCollege === '') @required($sylVisible)>
                <option value="" disabled selected hidden>Select course type…</option>
                @foreach (\App\Helpers\CourseTypeRules::ALL_TYPES as $type)
                    <option value="{{ $type }}" @selected($sylOldCourseType === $type)>{{ $type }}</option>
                @endforeach
            </select>
            <div id="ofiDrfCourseTypeMulti" class="ofi-ct-multi" hidden></div>
            <div id="ofiDrfCourseTypesHiddens"></div>
            <span id="ofiDrfCourseTypeMultiHint" class="ofi-ct-multi-hint" hidden>Multiple selected — will auto-save as 1 separate ISO-compliant DRF per course type.</span>
        </div>
        <div class="reg-field" style="margin:0;" id="ofiDrfProgramWrap">
            <label for="ofiDrfMultiProgramTrigger">College / Program <span class="ofi-req">*</span></label>
            <select id="ofiDrfProgramId" name="programId" class="is-ofi-hidden" hidden aria-hidden="true" tabindex="-1" @disabled(! $sylVisible)>
                <option value="" disabled selected hidden>Select program…</option>
            </select>
            <div class="ofi-mp-picker ofi-cp-picker" id="ofiDrfMultiProgramPicker">
                <button type="button" class="ofi-mp-trigger ofi-cp-trigger" id="ofiDrfMultiProgramTrigger" disabled aria-haspopup="listbox" aria-expanded="false">
                    <span class="ofi-mp-label" id="ofiDrfMultiProgramLabel">Select college / program</span>
                    <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                </button>
                <div class="ofi-cp-panel" id="ofiDrfMultiProgramPanel" hidden>
                    <div class="ofi-cp-colleges" id="ofiDrfCpColleges" role="list"></div>
                    <div class="ofi-cp-programs" id="ofiDrfCpPrograms" role="group" aria-label="Programs">
                        <div class="ofi-cp-programs-empty">Hover or click a college</div>
                    </div>
                </div>
                <div id="ofiDrfProgramIdsHiddens"></div>
            </div>
        </div>
        <div class="reg-field" style="margin:0;">
            <label for="ofiDrfSemesterId">Semester <span class="ofi-req">*</span></label>
            <select id="ofiDrfSemesterId" name="semesterId" @disabled(! $sylVisible || $sylOldProgram === '') @required($sylVisible)>
                <option value="" disabled selected hidden>Select semester…</option>
            </select>
        </div>
        <div class="reg-field" style="margin:0;">
            <label for="ofiDrfSchoolYearId">School year <span class="ofi-req">*</span></label>
            <select id="ofiDrfSchoolYearId" name="schoolYearId" @disabled(! $sylVisible || $sylOldSemester === '') @required($sylVisible)>
                <option value="" disabled selected hidden>Select school year…</option>
            </select>
        </div>
        <div class="reg-field{{ $sylOldMode === 'batch' ? ' is-ofi-hidden' : '' }}" style="margin:0;" id="ofiDrfSingleCourseWrap" @if($sylOldMode === 'batch') hidden @endif>
            <label for="ofiDrfCourseId">Course name <span class="ofi-req">*</span></label>
            <select id="ofiDrfCourseId" name="courseId" @disabled(! $sylVisible || $sylOldSchoolYear === '' || $sylOldMode === 'batch') @required($sylVisible && $sylOldMode !== 'batch')>
                <option value="" disabled selected hidden>Select course…</option>
            </select>
        </div>
    </div>

    <div class="ofi-year-level-bar is-ofi-hidden" id="ofiDrfCurriculumWrap" hidden style="margin-bottom:8px;padding:11px 14px;">
        <div class="ofi-year-level-head" style="align-items:center;justify-content:flex-start;gap:8px 12px;margin-bottom:0;">
            <label style="display:inline-flex;align-items:center;gap:8px;font-size:0.82rem;color:#334155;font-weight:700;cursor:pointer;margin:0;text-transform:none;letter-spacing:0;line-height:1.35;">
                <input type="checkbox" id="ofiDrfIncludePhasedOut" style="accent-color:#0d2a7a;width:15px;height:15px;margin:0;flex-shrink:0;">
                <span>Include phased-out curricula (irregular / returning students)</span>
            </label>
            <span class="ofi-year-level-hint" style="line-height:1.35;">Active curricula are matched automatically per year level — check only when requesting a subject from an older/phased-out curriculum.</span>
        </div>
        <select id="ofiDrfCurriculumId" name="curriculumId" hidden aria-hidden="true" tabindex="-1">
            <option value="">All active curricula</option>
        </select>
    </div>

    <div class="ofi-year-level-bar is-ofi-hidden" id="ofiDrfYearLevelWrap" hidden>
        <div class="ofi-year-level-head">
            <label style="margin:0;">Year level</label>
            <span class="ofi-year-level-hint">Filter courses by year level (e.g. select 1st &amp; 2nd Year now, then request 3rd &amp; 4th Year later)</span>
        </div>
        <div class="ofi-year-level-pills" id="ofiDrfYearLevelPicker"></div>
    </div>

    <div class="ofi-add-faculty-bar" id="ofiDrfAddFacultyWrap"@if(! empty($isNonCollegeOffice)) hidden style="display:none;"@endif>
        <label class="ofi-add-faculty-toggle">
            <input type="checkbox" id="ofiDrfAllowAdditionalFaculty" name="allowAdditionalFaculty" value="1" @checked(old('allowAdditionalFaculty'))>
            <span class="ofi-add-faculty-icon" aria-hidden="true">
                <i class="fa-solid fa-user-plus"></i>
            </span>
            <span class="ofi-add-faculty-copy">
                <span class="ofi-add-faculty-title-row">
                    <strong>Allow additional faculty submission</strong>
                    <span class="ofi-add-faculty-badge">Extra / Late Faculty</span>
                </span>
                <span class="ofi-add-faculty-sub">Show already requested or registered courses so another faculty (or a late submission) can submit a separate syllabus for the same course.</span>
            </span>
        </label>
    </div>

    <div class="ofi-batch-courses{{ $sylOldMode === 'batch' ? '' : ' is-ofi-hidden' }}" id="ofiDrfBatchCoursesWrap" @if($sylOldMode !== 'batch') hidden @endif>
        <div class="ofi-batch-courses-bar">
            <div class="ofi-batch-courses-title">
                <label class="ofi-batch-section-label" style="margin:0;">Courses in this batch <span class="ofi-req">*</span></label>
                <span class="ofi-batch-count" id="ofiDrfBatchCount">0 selected</span>
            </div>
            <div class="ofi-batch-courses-actions">
                <span class="ofi-batch-search-wrap">
                    <i class="fa-solid fa-magnifying-glass ofi-batch-search-icon" aria-hidden="true"></i>
                    <input type="search" id="ofiDrfBatchSearch" class="ofi-batch-search" placeholder="Search course code or name…" autocomplete="off">
                </span>
                <button type="button" class="ofi-batch-action-btn" id="ofiDrfBatchSelectAll">Select all</button>
            </div>
        </div>
        <div class="ofi-batch-program-tabs is-ofi-hidden" id="ofiDrfBatchProgramTabs" role="tablist" aria-label="Selected programs" hidden></div>
        <div class="ofi-batch-courses-list" id="ofiDrfBatchCoursesList">
            <div class="ofi-batch-empty">Select course type, college, program(s), semester, and school year to load courses.</div>
        </div>
    </div>

    <div class="ofi-batch-drfs{{ $sylOldMode === 'batch' ? '' : ' is-ofi-hidden' }}" id="ofiDrfBatchDrfsWrap" @if($sylOldMode !== 'batch') hidden @endif>
        <div class="ofi-batch-drfs-head">
            <div>
                <strong>Individual DRFs to create</strong>
                <span class="ofi-batch-drfs-sub" id="ofiDrfBatchDrfsSub">Select courses above — each course gets its own DRF with a separate title and originator (all share the Description below).</span>
            </div>
        </div>
        <div class="ofi-batch-drf-cards" id="ofiDrfBatchDrfCards"></div>
    </div>

    <input type="hidden" id="ofiDrfSyllabiSeed" value="{{ $sylOldCourseType }},{{ $sylOldCollege }},{{ $sylOldProgram }},{{ $sylOldSemester }},{{ $sylOldCourse }},{{ $sylOldSchoolYear }}">
    <input type="hidden" id="ofiDrfProgramIdsSeed" value="{{ implode(',', $sylOldProgramIds) }}">
    <input type="hidden" id="ofiDrfBatchCoursesSeed" value="{{ implode(',', $sylOldCourseIds) }}">
    <script type="application/json" id="ofiDrfBatchItemsSeed">@json($sylOldBatchItems)</script>
</div>
<style>
#ofiDrfSyllabiContext.ofi-syllabi-context {
    margin-top: 14px;
    padding: 16px 18px;
    border: 1.5px solid #dbe6f7;
    border-radius: 12px;
    background: linear-gradient(180deg, #f8fbff 0%, #ffffff 100%);
    box-shadow: 0 2px 8px rgba(13, 42, 122, 0.04);
}
#ofiDrfSyllabiContext.is-ofi-hidden,
#ofiDrfSyllabiContext [hidden],
#ofiDrfSyllabiContext .is-ofi-hidden {
    display: none !important;
}
#ofiDrfSyllabiContext .ofi-mp-picker {
    position: relative;
}
#ofiDrfSyllabiContext .ofi-mp-trigger {
    width: 100%;
    height: 40px;
    min-height: 40px;
    padding: 0 11px;
    box-sizing: border-box;
    border: 1.5px solid #cbd5e1;
    border-radius: 8px;
    background: #ffffff;
    color: #0f172a;
    font-size: 0.85rem;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    cursor: pointer;
    text-align: left;
}
#ofiDrfSyllabiContext .ofi-mp-trigger:disabled {
    background: #f1f5f9;
    color: #94a3b8;
    cursor: not-allowed;
}
#ofiDrfSyllabiContext .ofi-mp-label {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    min-width: 0;
    flex: 1 1 auto;
}
#ofiDrfSyllabiContext .ofi-mp-panel {
    position: absolute;
    left: 0;
    right: 0;
    top: calc(100% + 4px);
    z-index: 40;
    background: #ffffff;
    border: 1.5px solid #cbd5e1;
    border-radius: 10px;
    box-shadow: 0 10px 28px rgba(15, 23, 42, 0.14);
    overflow: hidden;
}
#ofiDrfSyllabiContext .ofi-mp-panel-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    padding: 8px 11px;
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
    font-size: 0.72rem;
    font-weight: 700;
    color: #475569;
    text-transform: uppercase;
}
#ofiDrfSyllabiContext .ofi-mp-panel-actions {
    display: flex;
    gap: 6px;
}
#ofiDrfSyllabiContext .ofi-mp-panel-actions button {
    border: 1px solid #cbd5e1;
    background: #fff;
    color: #0d2a7a;
    border-radius: 6px;
    padding: 2px 8px;
    font-size: 0.72rem;
    font-weight: 700;
    cursor: pointer;
}
#ofiDrfSyllabiContext .ofi-mp-list {
    max-height: 220px;
    overflow-y: auto;
    padding: 6px;
    display: flex;
    flex-direction: column;
    gap: 3px;
}
#ofiDrfSyllabiContext #ofiDrfCourseTypeMultiList {
    flex-direction: row;
    flex-wrap: wrap;
    gap: 6px;
    padding: 9px 10px;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-mp-panel-actions button {
    background: #0f172a;
    border-color: #475569;
    color: #93c5fd;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-mp-panel-actions button:hover {
    background: #1d4ed8;
    border-color: #3b82f6;
    color: #ffffff;
}
#ofiDrfSyllabiContext .ofi-mp-item {
    display: flex;
    align-items: center;
    gap: 8px;
    padding: 6px 8px;
    border-radius: 7px;
    cursor: pointer;
    font-size: 0.82rem;
    color: #0f172a;
}
#ofiDrfSyllabiContext .ofi-mp-item:hover {
    background: #f1f5f9;
}
#ofiDrfSyllabiContext .ofi-mp-item.is-checked {
    background: #eff6ff;
    color: #0d2a7a;
    font-weight: 600;
}
#ofiDrfSyllabiContext .ofi-mp-item input {
    margin: 0;
    accent-color: #0d2a7a;
}
#ofiDrfSyllabiContext .ofi-mp-code {
    margin-left: auto;
    padding: 1px 7px;
    border-radius: 999px;
    background: #e2e8f0;
    color: #334155;
    font-size: 0.7rem;
    font-weight: 700;
    flex-shrink: 0;
}
#ofiDrfSyllabiContext .ofi-batch-section-label {
    font-size: 0.72rem !important;
    font-weight: 700 !important;
    color: #334155 !important;
    text-transform: uppercase !important;
    letter-spacing: 0.04em !important;
}
#ofiDrfSyllabiContext .ofi-batch-search-wrap {
    position: relative;
    display: inline-flex;
    align-items: center;
}
#ofiDrfSyllabiContext .ofi-batch-search-icon {
    position: absolute;
    left: 11px;
    color: #0d2a7a;
    font-size: 0.78rem;
    pointer-events: none;
}
#ofiDrfSyllabiContext .ofi-batch-search {
    min-width: 225px;
    padding: 6px 11px 6px 31px !important;
    border: 1.5px solid #94a3b8 !important;
    border-radius: 8px !important;
    background: #ffffff !important;
    color: #0f172a !important;
    font-size: 0.8rem !important;
    font-weight: 500 !important;
    box-shadow: 0 1px 2px rgba(15, 23, 42, 0.05) !important;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}
#ofiDrfSyllabiContext .ofi-batch-search::placeholder {
    color: #64748b !important;
    font-weight: 500;
}
#ofiDrfSyllabiContext .ofi-batch-search:focus {
    outline: none !important;
    border-color: #0d2a7a !important;
    box-shadow: 0 0 0 3px rgba(13, 42, 122, 0.12) !important;
}
#ofiDrfSyllabiContext .ofi-batch-program-tabs {
    display: flex;
    flex-wrap: wrap;
    gap: 6px;
    padding: 8px 10px;
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
}
#ofiDrfSyllabiContext .ofi-batch-prog-tab {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 6px 12px;
    border-radius: 8px;
    border: 1px solid #cbd5e1;
    background: #ffffff;
    color: #334155;
    font-size: 0.78rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.14s ease;
}
#ofiDrfSyllabiContext .ofi-batch-prog-tab:hover {
    border-color: #93c5fd;
    color: #0d2a7a;
}
#ofiDrfSyllabiContext .ofi-batch-prog-tab.is-active {
    background: #0d2a7a;
    border-color: #0d2a7a;
    color: #ffffff;
}
#ofiDrfSyllabiContext .ofi-batch-prog-tab-count {
    padding: 1px 7px;
    border-radius: 999px;
    font-size: 0.69rem;
    font-weight: 700;
    background: #e2e8f0;
    color: #334155;
}
#ofiDrfSyllabiContext .ofi-batch-prog-tab.is-active .ofi-batch-prog-tab-count {
    background: rgba(255, 255, 255, 0.22);
    color: #ffffff;
}
#ofiDrfSyllabiContext .ofi-batch-year-head {
    padding: 5px 10px;
    margin-top: 4px;
    border-left: 3px solid #0d2a7a;
    background: #f1f5f9;
    color: #334155;
    font-size: 0.71rem;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    border-radius: 0 6px 6px 0;
}
#ofiDrfSyllabiContext .ofi-batch-year-head:first-child {
    margin-top: 0;
}
#ofiDrfSyllabiContext .ofi-batch-program-head {
    padding: 7px 11px;
    margin-top: 6px;
    border-radius: 8px;
    background: #eff6ff;
    border: 1px solid #dbeafe;
    color: #0d2a7a;
    font-size: 0.76rem;
    font-weight: 800;
    letter-spacing: 0.02em;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
}
#ofiDrfSyllabiContext .ofi-batch-program-head:first-child {
    margin-top: 0;
}
#ofiDrfSyllabiContext .ofi-year-level-bar {
    margin-top: 12px;
    padding: 10px 13px;
    border: 1px solid #dbe6f7;
    border-radius: 10px;
    background: #ffffff;
}
#ofiDrfSyllabiContext .ofi-year-level-head {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 8px;
}
#ofiDrfSyllabiContext .ofi-year-level-head label {
    font-size: 0.72rem;
    font-weight: 700;
    color: #334155;
    text-transform: uppercase;
    letter-spacing: 0.04em;
}
#ofiDrfSyllabiContext .ofi-year-level-hint {
    font-size: 0.74rem;
    color: #64748b;
}
#ofiDrfSyllabiContext .ofi-year-level-pills {
    display: flex;
    flex-wrap: wrap;
    gap: 7px;
}
#ofiDrfSyllabiContext .ofi-year-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 5px 11px;
    border-radius: 999px;
    border: 1px solid #cbd5e1;
    background: #f8fafc;
    color: #334155;
    font-size: 0.78rem;
    font-weight: 600;
    cursor: pointer;
    user-select: none;
    transition: all 0.14s ease;
}
#ofiDrfSyllabiContext .ofi-year-pill.is-checked {
    border-color: #0d2a7a;
    background: #e8f0fe;
    color: #0d2a7a;
}
#ofiDrfSyllabiContext .ofi-year-pill input {
    margin: 0;
    accent-color: #0d2a7a;
    cursor: pointer;
}
#ofiDrfSyllabiContext .ofi-syllabi-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;
    flex-wrap: wrap;
    padding-bottom: 12px;
    margin-bottom: 14px;
    border-bottom: 1px solid #e2ecf8;
}
#ofiDrfSyllabiContext .ofi-syllabi-head-title {
    display: flex;
    align-items: center;
    gap: 10px;
    min-width: 0;
}
#ofiDrfSyllabiContext .ofi-syllabi-head-icon {
    width: 34px;
    height: 34px;
    border-radius: 9px;
    background: #e8f0fe;
    color: #0d2a7a;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.9rem;
    flex-shrink: 0;
}
#ofiDrfSyllabiContext .ofi-syllabi-head-title strong {
    display: block;
    font-size: 0.88rem;
    font-weight: 700;
    color: #0f172a;
    line-height: 1.25;
}
#ofiDrfSyllabiContext .ofi-syllabi-head-sub {
    display: block;
    font-size: 0.74rem;
    color: #64748b;
    margin-top: 2px;
}
#ofiDrfSyllabiContext .ofi-mode-switch {
    display: inline-flex;
    align-items: center;
    padding: 3px;
    border-radius: 9px;
    background: #e9eff8;
    border: 1px solid #d5e0f2;
    gap: 3px;
    flex-shrink: 0;
}
#ofiDrfSyllabiContext .ofi-mode-btn {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 13px;
    border: none;
    border-radius: 7px;
    background: transparent;
    color: #475569;
    font-size: 0.76rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.15s ease;
}
#ofiDrfSyllabiContext .ofi-mode-btn:hover {
    color: #0d2a7a;
}
#ofiDrfSyllabiContext .ofi-mode-btn.is-active {
    background: #0d2a7a;
    color: #ffffff;
    box-shadow: 0 2px 6px rgba(13, 42, 122, 0.22);
}
#ofiDrfSyllabiContext .ofi-syllabi-grid {
    display: grid;
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px 16px;
}
#ofiDrfSyllabiContext .ofi-syllabi-grid > .reg-field {
    min-width: 0;
}
#ofiDrfSyllabiContext .ofi-syllabi-grid > .reg-field label {
    font-size: 0.7rem;
    font-weight: 700;
    letter-spacing: 0.04em;
    color: #334155;
    margin-bottom: 5px;
}
#ofiDrfSyllabiContext .ofi-syllabi-grid > .reg-field select {
    width: 100%;
    min-width: 0;
    height: 40px;
    border-radius: 8px;
    border: 1.5px solid #cbd5e1;
    background-color: #ffffff;
    font-size: 0.84rem;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}
#ofiDrfSyllabiContext .ofi-syllabi-grid > .reg-field select:focus {
    border-color: #0d2a7a;
    box-shadow: 0 0 0 3px rgba(13, 42, 122, 0.1);
}
#ofiDrfSyllabiContext .ofi-syllabi-grid > .reg-field select:disabled {
    background-color: #f1f5f9;
    color: #94a3b8;
    border-color: #e2e8f0;
}
#ofiDrfSyllabiContext .ofi-batch-courses {
    margin-top: 14px;
    padding: 12px 14px;
    border-radius: 10px;
    border: 1.5px solid #dbe6f7;
    background: #ffffff;
}
#ofiDrfSyllabiContext .ofi-batch-courses-bar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 10px;
}
#ofiDrfSyllabiContext .ofi-batch-courses-title {
    display: flex;
    align-items: center;
    gap: 8px;
}
#ofiDrfSyllabiContext .ofi-batch-count {
    display: inline-flex;
    align-items: center;
    padding: 2px 9px;
    border-radius: 999px;
    font-size: 0.7rem;
    font-weight: 700;
    background: #f1f5f9;
    color: #64748b;
}
#ofiDrfSyllabiContext .ofi-batch-count.has-items {
    background: #dbeafe;
    color: #1d4ed8;
}
#ofiDrfSyllabiContext .ofi-batch-count.is-error {
    background: #fee2e2;
    color: #dc2626;
}
#ofiDrfSyllabiContext .ofi-batch-courses-actions {
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
}
#ofiDrfSyllabiContext .ofi-batch-search {
    height: 30px;
    width: 170px;
    padding: 0 10px;
    border-radius: 7px;
    border: 1px solid #cbd5e1;
    font-size: 0.76rem;
    color: #0f172a;
    background: #f8fafc;
}
#ofiDrfSyllabiContext .ofi-batch-search:focus {
    outline: none;
    border-color: #0d2a7a;
    background: #fff;
}
#ofiDrfSyllabiContext .ofi-batch-action-btn {
    height: 30px;
    padding: 0 10px;
    border-radius: 7px;
    border: 1px solid #cbd5e1;
    background: #fff;
    color: #334155;
    font-size: 0.72rem;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.15s ease;
}
#ofiDrfSyllabiContext .ofi-batch-action-btn:hover {
    border-color: #0d2a7a;
    color: #0d2a7a;
    background: #eff6ff;
}
#ofiDrfSyllabiContext .ofi-batch-courses-list {
    max-height: 240px;
    overflow-y: auto;
    display: flex;
    flex-direction: column;
    gap: 5px;
    padding-right: 2px;
}
#ofiDrfSyllabiContext .ofi-batch-row {
    display: flex;
    align-items: center;
    gap: 9px;
    padding: 8px 11px;
    border-radius: 8px;
    border: 1px solid #e2e8f0;
    background: #f8fafc;
    cursor: pointer;
    font-size: 0.81rem;
    transition: all 0.14s ease;
}
#ofiDrfSyllabiContext .ofi-batch-row:hover:not(.is-blocked) {
    border-color: #93c5fd;
    background: #eff6ff;
}
#ofiDrfSyllabiContext .ofi-batch-row.is-checked {
    border-color: #2563eb;
    background: #eff6ff;
}
#ofiDrfSyllabiContext .ofi-batch-row.is-blocked {
    opacity: 0.6;
    cursor: not-allowed;
    background: #f1f5f9;
}
#ofiDrfSyllabiContext .ofi-batch-row input[type="checkbox"] {
    width: 15px;
    height: 15px;
    accent-color: #0d2a7a;
    flex-shrink: 0;
    cursor: pointer;
}
#ofiDrfSyllabiContext .ofi-batch-code {
    display: inline-flex;
    align-items: center;
    padding: 2px 7px;
    border-radius: 5px;
    background: #e2e8f0;
    color: #1e293b;
    font-size: 0.7rem;
    font-weight: 700;
    flex-shrink: 0;
}
#ofiDrfSyllabiContext .ofi-batch-row.is-checked .ofi-batch-code {
    background: #dbeafe;
    color: #1e40af;
}
#ofiDrfSyllabiContext .ofi-batch-name {
    flex: 1;
    min-width: 0;
    color: #0f172a;
    font-weight: 600;
}
#ofiDrfSyllabiContext .ofi-batch-year {
    font-size: 0.69rem;
    font-weight: 700;
    color: #475569;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    padding: 2px 7px;
    border-radius: 999px;
    flex-shrink: 0;
}
#ofiDrfSyllabiContext .ofi-batch-taken {
    font-size: 0.68rem;
    font-weight: 700;
    color: #b45309;
    background: #fef3c7;
    padding: 2px 7px;
    border-radius: 999px;
    flex-shrink: 0;
}
#ofiDrfSyllabiContext .ofi-batch-empty {
    padding: 16px 12px;
    text-align: center;
    font-size: 0.78rem;
    color: #64748b;
    background: #f8fafc;
    border-radius: 8px;
    border: 1px dashed #cbd5e1;
}
#ofiDrfSyllabiContext .ofi-batch-drfs {
    margin-top: 14px;
    padding-top: 14px;
    border-top: 1px solid #dbe6f7;
}
#ofiDrfSyllabiContext .ofi-batch-drfs-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    flex-wrap: wrap;
    margin-bottom: 10px;
}
#ofiDrfSyllabiContext .ofi-batch-drfs-head strong {
    display: block;
    font-size: 0.84rem;
    font-weight: 700;
    color: #0f172a;
}
#ofiDrfSyllabiContext .ofi-batch-drfs-sub {
    display: block;
    font-size: 0.74rem;
    color: #64748b;
    margin-top: 2px;
}
#ofiDrfSyllabiContext .ofi-batch-drf-cards {
    display: flex;
    flex-direction: column;
    gap: 12px;
}
#ofiDrfSyllabiContext .ofi-batch-drf-card {
    border: 1.5px solid #cbd9ee;
    border-left: 4px solid #0d2a7a;
    border-radius: 10px;
    background: #ffffff;
    padding: 13px 15px;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
}
#ofiDrfSyllabiContext .ofi-batch-drf-card-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    flex-wrap: wrap;
    padding-bottom: 9px;
    margin-bottom: 10px;
    border-bottom: 1px solid #edf2f7;
}
#ofiDrfSyllabiContext .ofi-batch-drf-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 3px 9px;
    border-radius: 999px;
    background: #e8f0fe;
    color: #0d2a7a;
    font-size: 0.7rem;
    font-weight: 800;
    letter-spacing: 0.02em;
    text-transform: uppercase;
}
#ofiDrfSyllabiContext .ofi-batch-drf-course {
    font-size: 0.83rem;
    font-weight: 700;
    color: #0f172a;
    flex: 1;
    min-width: 0;
}
#ofiDrfSyllabiContext .ofi-batch-drf-fields {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 10px 14px;
}
#ofiDrfSyllabiContext .ofi-batch-drf-fields .ofi-batch-drf-full {
    grid-column: 1 / -1;
}
#ofiDrfSyllabiContext .ofi-batch-drf-fields label {
    display: block;
    font-size: 0.69rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #334155;
    margin-bottom: 4px;
}
#ofiDrfSyllabiContext .ofi-batch-drf-fields input,
#ofiDrfSyllabiContext .ofi-batch-drf-fields textarea {
    width: 100%;
    border: 1.5px solid #cbd5e1;
    border-radius: 8px;
    padding: 8px 11px;
    font-size: 0.83rem;
    color: #0f172a;
    background: #ffffff;
    box-sizing: border-box;
}
#ofiDrfSyllabiContext .ofi-batch-drf-fields input:focus,
#ofiDrfSyllabiContext .ofi-batch-drf-fields textarea:focus {
    outline: none;
    border-color: #0d2a7a;
    box-shadow: 0 0 0 3px rgba(13, 42, 122, 0.1);
}
@media (max-width: 720px) {
    #ofiDrfSyllabiContext .ofi-batch-drf-fields {
        grid-template-columns: 1fr;
    }
}
@media (max-width: 900px) {
    #ofiDrfSyllabiContext .ofi-syllabi-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }
}
@media (max-width: 600px) {
    #ofiDrfSyllabiContext .ofi-syllabi-grid {
        grid-template-columns: 1fr;
    }
}
#ofiDrfSyllabiContext .ofi-add-faculty-bar {
    margin: 12px 0;
    padding: 12px 14px;
    border-radius: 10px;
    border: 1.5px solid #93c5fd;
    border-left: 4px solid #0d2a7a;
    background: linear-gradient(180deg, #eff6ff 0%, #f8fbff 100%);
    transition: background-color 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease;
}
#ofiDrfSyllabiContext .ofi-add-faculty-bar:hover {
    border-color: #3b82f6;
    background: #e0ecff;
}
#ofiDrfSyllabiContext .ofi-add-faculty-bar:has(input:checked) {
    border-color: #0d2a7a;
    background: #dbeafe;
    box-shadow: 0 0 0 3px rgba(13, 42, 122, 0.12);
}
#ofiDrfSyllabiContext .ofi-add-faculty-toggle {
    display: flex;
    align-items: flex-start;
    gap: 11px;
    cursor: pointer;
    margin: 0;
}
#ofiDrfSyllabiContext .ofi-add-faculty-toggle input[type="checkbox"] {
    width: 18px;
    height: 18px;
    margin-top: 2px;
    flex-shrink: 0;
    accent-color: #0d2a7a;
    cursor: pointer;
}
#ofiDrfSyllabiContext .ofi-add-faculty-icon {
    width: 30px;
    height: 30px;
    border-radius: 8px;
    background: #0d2a7a;
    color: #ffffff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 13px;
    flex-shrink: 0;
}
#ofiDrfSyllabiContext .ofi-add-faculty-copy {
    display: flex;
    flex-direction: column;
    gap: 3px;
    min-width: 0;
}
#ofiDrfSyllabiContext .ofi-add-faculty-title-row {
    display: inline-flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    color: #0f172a;
    font-size: 0.88rem;
}
#ofiDrfSyllabiContext .ofi-add-faculty-badge {
    display: inline-flex;
    align-items: center;
    padding: 2px 8px;
    border-radius: 999px;
    background: #1d4ed8;
    color: #ffffff;
    font-size: 0.68rem;
    font-weight: 700;
    letter-spacing: 0.03em;
    text-transform: uppercase;
}
#ofiDrfSyllabiContext .ofi-add-faculty-sub {
    font-size: 0.8rem;
    color: #334155;
    line-height: 1.4;
}
#ofiDrfSyllabiContext .ofi-syllabi-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr)) !important;
    align-items: start !important;
}
#ofiDrfSyllabiContext .ofi-syllabi-grid > .reg-field:not(.is-ofi-hidden):not([hidden]) {
    display: flex !important;
    flex-direction: column !important;
    gap: 6px !important;
    min-width: 0 !important;
}
#ofiDrfSyllabiContext.is-batch-mode #ofiDrfSingleCourseWrap,
#ofiDrfSyllabiContext .ofi-syllabi-grid > #ofiDrfSingleCourseWrap.is-ofi-hidden,
#ofiDrfSyllabiContext .ofi-syllabi-grid > #ofiDrfSingleCourseWrap[hidden] {
    display: none !important;
}
#ofiDrfSyllabiContext .ofi-syllabi-grid > .reg-field select,
#ofiDrfSyllabiContext .ofi-mp-trigger,
#ofiDrfSyllabiContext .ofi-ct-multi {
    width: 100% !important;
    height: 40px !important;
    min-height: 40px !important;
    max-height: 40px !important;
    border-radius: 8px !important;
    box-sizing: border-box !important;
}
#ofiDrfSyllabiContext .ofi-syllabi-grid > .reg-field > label,
#ofiDrfSyllabiContext .ofi-ct-label-row {
    margin: 0 !important;
    min-height: 18px;
    line-height: 18px;
}
#ofiDrfSyllabiContext .ofi-ct-label-row {
    position: relative;
    display: flex;
    align-items: center;
    padding-right: 48px;
}
#ofiDrfSyllabiContext .ofi-ct-label-row label {
    margin: 0 !important;
    line-height: 18px;
    text-transform: uppercase;
}
#ofiDrfSyllabiContext .ofi-ct-all-btn {
    position: absolute;
    right: 0;
    top: 50%;
    transform: translateY(-50%);
    border: 1px solid #cbd5e1;
    background: #f8fafc;
    color: #0d2a7a;
    border-radius: 999px;
    padding: 1px 8px;
    font-size: 0.66rem;
    font-weight: 700;
    cursor: pointer;
    line-height: 1.3;
}
#ofiDrfSyllabiContext .ofi-ct-all-btn:hover {
    background: #eff6ff;
    border-color: #93c5fd;
}
#ofiDrfSyllabiContext .ofi-ct-multi {
    display: flex;
    flex-wrap: nowrap;
    gap: 5px;
    padding: 0 7px;
    border: 1.5px solid #cbd5e1;
    border-radius: 8px;
    background: #ffffff;
    height: 40px;
    min-height: 40px;
    box-sizing: border-box;
    align-items: center;
    overflow-x: auto;
    scrollbar-width: none;
}
#ofiDrfSyllabiContext .ofi-ct-multi::-webkit-scrollbar {
    display: none;
}
#ofiDrfSyllabiContext .ofi-ct-pill {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    padding: 3px 8px;
    border-radius: 999px;
    border: 1px solid #cbd5e1;
    background: #f8fafc;
    color: #334155;
    font-size: 0.72rem;
    font-weight: 600;
    cursor: pointer;
    user-select: none;
    line-height: 1.2;
    white-space: nowrap;
    flex-shrink: 0;
    transition: all 0.12s ease;
}
#ofiDrfSyllabiContext .ofi-ct-pill:hover {
    border-color: #93c5fd;
    background: #eff6ff;
}
#ofiDrfSyllabiContext .ofi-ct-pill.is-active {
    background: #0d2a7a;
    border-color: #0d2a7a;
    color: #ffffff;
}
#ofiDrfSyllabiContext .ofi-ct-multi-hint {
    display: block;
    margin-top: 4px;
    font-size: 0.73rem;
    color: #1d4ed8;
    font-weight: 600;
}
#ofiDrfSyllabiContext .ofi-ct-card-badge {
    display: inline-flex;
    align-items: center;
    padding: 2px 8px;
    border-radius: 999px;
    background: #e0f2fe;
    color: #0369a1;
    font-size: 0.7rem;
    font-weight: 700;
}
[data-theme="dark"] #ofiDrfSyllabiContext.ofi-syllabi-context {
    background: #0f172a;
    border-color: #1e293b;
    box-shadow: none;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-syllabi-head {
    border-bottom-color: #1e293b;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-syllabi-head-icon {
    background: rgba(59, 130, 246, 0.16);
    color: #60a5fa;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-syllabi-head-title strong,
[data-theme="dark"] #ofiDrfSyllabiContext .reg-field label,
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-section-label {
    color: #f1f5f9;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-syllabi-head-sub,
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-year-level-hint {
    color: #94a3b8;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-mode-switch {
    background: #1e293b;
    border-color: #334155;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-mode-btn {
    color: #94a3b8;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-mode-btn.is-active {
    background: #1d4ed8;
    color: #ffffff;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-mp-trigger,
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-ct-multi {
    background: #131c2e !important;
    border: 1.5px solid #1e293b !important;
    color: #f8fafc !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-mp-trigger:disabled {
    background: #111827 !important;
    border-color: #1e293b !important;
    color: #64748b !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-mp-panel,
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-cp-panel {
    background: #0f172a;
    border-color: #334155;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-mp-panel-head,
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-cp-colleges {
    background: #1e293b;
    border-color: #334155;
    color: #cbd5e1;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-mp-item,
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-cp-college-item,
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-cp-prog-item {
    color: #e2e8f0;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-mp-item:hover,
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-cp-college-item:hover,
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-cp-prog-item:hover {
    background: #1e293b;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-add-faculty-bar {
    background: rgba(30, 58, 138, 0.18);
    border-color: #1e3a8a;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-add-faculty-bar:hover {
    background: rgba(30, 58, 138, 0.28);
    border-color: #2563eb;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-add-faculty-bar:has(input:checked) {
    background: rgba(37, 99, 235, 0.24) !important;
    border-color: #3b82f6 !important;
    box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.2);
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-add-faculty-toggle {
    background: transparent;
    border-color: transparent;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-add-faculty-icon {
    background: #1d4ed8;
    color: #ffffff;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-add-faculty-title-row strong {
    color: #f1f5f9;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-add-faculty-sub {
    color: #94a3b8;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-ct-all-btn {
    background: #1e293b;
    border-color: #334155;
    color: #93c5fd;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-ct-all-btn:hover {
    background: #273549;
    border-color: #3b82f6;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-ct-multi-hint {
    color: #60a5fa;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-year-level-bar,
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-courses {
    background: #111827;
    border-color: #1e293b;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-ct-pill {
    background: #1e293b;
    border-color: #334155;
    color: #cbd5e1;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-ct-pill.is-active {
    background: #1d4ed8;
    border-color: #1d4ed8;
    color: #ffffff;
}
#ofiDrfSyllabiContext .ofi-syllabi-grid {
    align-items: end;
}
#ofiDrfSyllabiContext .ofi-ct-label-row {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 8px;
    margin-bottom: 6px;
}
#ofiDrfSyllabiContext .ofi-ct-label-row label {
    margin: 0 !important;
    line-height: 1.25;
}
#ofiDrfSyllabiContext .ofi-ct-multi {
    min-height: 44px;
    padding: 5px 8px;
    box-sizing: border-box;
    align-items: center;
}
#ofiDrfSyllabiContext .ofi-non-college-err {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 14px 16px;
    border-radius: 10px;
    background: #fef2f2;
    border: 1.5px solid #fca5a5;
    border-left: 4px solid #dc2626;
    color: #991b1b;
    margin-bottom: 4px;
}
#ofiDrfSyllabiContext .ofi-non-college-err-ico {
    width: 34px;
    height: 34px;
    border-radius: 9px;
    background: #fee2e2;
    color: #dc2626;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 1rem;
    flex-shrink: 0;
}
#ofiDrfSyllabiContext .ofi-non-college-err-body > strong {
    display: block;
    font-size: 0.9rem;
    color: #991b1b;
    margin-bottom: 3px;
}
#ofiDrfSyllabiContext .ofi-non-college-err-body p strong {
    display: inline;
    font-weight: 700;
}
#ofiDrfSyllabiContext .ofi-non-college-err-body p {
    margin: 0;
    font-size: 0.82rem;
    line-height: 1.45;
    color: #7f1d1d;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-non-college-err {
    background: rgba(239, 68, 68, 0.14);
    border-color: rgba(248, 113, 113, 0.4);
    border-left-color: #ef4444;
    color: #fecaca;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-non-college-err-ico {
    background: rgba(239, 68, 68, 0.22);
    color: #fca5a5;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-non-college-err-body strong { color: #fecaca; }
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-non-college-err-body p { color: #fca5a5; }
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-courses-title label { color: #e2e8f0 !important; }
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-count {
    background: #1e293b !important;
    border: 1px solid #475569 !important;
    color: #93c5fd !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-search-wrap i { color: #94a3b8 !important; }
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-search {
    background: #0f172a !important;
    border: 1.5px solid #475569 !important;
    color: #f1f5f9 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-search::placeholder { color: #64748b !important; }
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-select-all {
    background: #1e293b !important;
    border: 1.5px solid #475569 !important;
    color: #e2e8f0 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-select-all:hover {
    background: #263449 !important;
    border-color: #60a5fa !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-list {
    background: #0f172a !important;
    border-color: #334155 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-empty {
    background: #0f172a !important;
    border: 1px dashed #334155 !important;
    color: #94a3b8 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-year-head,
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-program-head {
    background: #1e293b !important;
    color: #93c5fd !important;
    border-color: #334155 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-course-row {
    background: #162032 !important;
    border-color: #334155 !important;
    color: #e2e8f0 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-course-row:hover {
    background: #1e293b !important;
    border-color: #60a5fa !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-drfs {
    border-top-color: #334155 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-drfs-head strong { color: #f1f5f9 !important; }
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-drfs-sub { color: #94a3b8 !important; }
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-drf-card {
    background: #162032 !important;
    border-color: #334155 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-drf-course { color: #f1f5f9 !important; }
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-drf-fields label { color: #cbd5e1 !important; }
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-drf-fields input,
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-drf-fields textarea {
    background: #0f172a !important;
    border-color: #475569 !important;
    color: #f1f5f9 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-action-btn {
    background: #1e293b !important;
    border-color: #475569 !important;
    color: #e2e8f0 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-action-btn:hover {
    background: #273549 !important;
    border-color: #60a5fa !important;
    color: #ffffff !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-program-tabs {
    background: #0f172a !important;
    border-color: #334155 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-prog-tab {
    background: #1e293b !important;
    border-color: #334155 !important;
    color: #cbd5e1 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-prog-tab:hover {
    background: #273549 !important;
    border-color: #60a5fa !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-prog-tab.is-active {
    background: #1d4ed8 !important;
    border-color: #2563eb !important;
    color: #ffffff !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-prog-tab-count {
    background: rgba(15, 23, 42, 0.55) !important;
    color: #94a3b8 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-prog-tab.is-active .ofi-batch-prog-tab-count {
    background: rgba(255, 255, 255, 0.2) !important;
    color: #ffffff !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-courses-list {
    background: #0b1120 !important;
    border-color: #334155 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-row {
    background: #162032 !important;
    border-color: #273549 !important;
    color: #e2e8f0 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-row:hover {
    background: #1e293b !important;
    border-color: #3b82f6 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-row.is-checked {
    background: rgba(29, 78, 216, 0.22) !important;
    border-color: #3b82f6 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-row.is-blocked {
    background: #0f172a !important;
    border-color: #1e293b !important;
    color: #64748b !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-code {
    background: #1e293b !important;
    border: 1px solid #334155 !important;
    color: #93c5fd !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-name {
    color: #f1f5f9 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext [class*="ofi-batch-curr"] {
    background: rgba(30, 58, 138, 0.32) !important;
    border-color: #1e40af !important;
    color: #93c5fd !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-drf-card-head {
    border-bottom-color: #334155 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-drf-badge {
    background: rgba(37, 99, 235, 0.24) !important;
    border: 1px solid #2563eb !important;
    color: #93c5fd !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-year {
    background: #1e293b !important;
    border: 1px solid #475569 !important;
    color: #cbd5e1 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-faculty-num {
    background: rgba(109, 40, 217, 0.26) !important;
    color: #c4b5fd !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-ct-card-badge {
    background: rgba(2, 132, 199, 0.22) !important;
    color: #7dd3fc !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-add-faculty-btn {
    background: rgba(37, 99, 235, 0.18) !important;
    border-color: #2563eb !important;
    color: #93c5fd !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-add-faculty-btn:hover {
    background: #1d4ed8 !important;
    border-color: #3b82f6 !important;
    color: #ffffff !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-rm-faculty-btn {
    background: rgba(185, 28, 28, 0.2) !important;
    border-color: rgba(239, 68, 68, 0.45) !important;
    color: #fca5a5 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-rm-faculty-btn:hover {
    background: #dc2626 !important;
    border-color: #ef4444 !important;
    color: #ffffff !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-year-level-head label {
    color: #cbd5e1 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-year-pill {
    background: #1e293b !important;
    border-color: #334155 !important;
    color: #cbd5e1 !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-year-pill:hover {
    background: #273549 !important;
    border-color: #60a5fa !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-year-pill.is-checked {
    background: rgba(29, 78, 216, 0.28) !important;
    border-color: #3b82f6 !important;
    color: #93c5fd !important;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-year-pill input {
    accent-color: #3b82f6 !important;
}
#ofiDrfSyllabiContext .is-ofi-hidden,
#ofiDrfSyllabiContext [hidden] {
    display: none !important;
}
#ofiDrfSyllabiContext .ofi-batch-ctype-pill {
    display: inline-flex;
    align-items: center;
    padding: 2px 9px;
    border-radius: 999px;
    font-size: 0.7rem;
    font-weight: 700;
    white-space: nowrap;
    flex-shrink: 0;
    border: 1px solid #cbd5e1;
    background: #f1f5f9;
    color: #334155;
}
#ofiDrfSyllabiContext .ofi-batch-ctype-pill.is-major {
    background: #eff6ff;
    border-color: #bfdbfe;
    color: #1d4ed8;
}
#ofiDrfSyllabiContext .ofi-batch-ctype-pill.is-ge {
    background: #f0fdf4;
    border-color: #bbf7d0;
    color: #166534;
}
#ofiDrfSyllabiContext .ofi-batch-ctype-pill.is-pe {
    background: #fffbeb;
    border-color: #fde68a;
    color: #92400e;
}
#ofiDrfSyllabiContext .ofi-batch-ctype-pill.is-nstp {
    background: #faf5ff;
    border-color: #e9d5ff;
    color: #6b21a8;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-ctype-pill {
    background: #334155;
    border-color: #475569;
    color: #e2e8f0;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-ctype-pill.is-major {
    background: rgba(59, 130, 246, 0.2);
    border-color: rgba(96, 165, 250, 0.45);
    color: #93c5fd;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-ctype-pill.is-ge {
    background: rgba(16, 185, 129, 0.18);
    border-color: rgba(52, 211, 153, 0.45);
    color: #6ee7b7;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-ctype-pill.is-pe {
    background: rgba(245, 158, 11, 0.18);
    border-color: rgba(251, 191, 36, 0.45);
    color: #fcd34d;
}
[data-theme="dark"] #ofiDrfSyllabiContext .ofi-batch-ctype-pill.is-nstp {
    background: rgba(168, 85, 247, 0.2);
    border-color: rgba(192, 132, 252, 0.45);
    color: #d8b4fe;
}
</style>
