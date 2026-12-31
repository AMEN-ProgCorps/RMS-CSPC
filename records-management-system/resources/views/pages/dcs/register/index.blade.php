{{--
  DCS PAGE: Document Registration create
  FILE: resources/views/pages/dcs/register/index.blade.php
  DEBUG: RegisterPersistHelper::persist; RegisterQueryHelper::jsCatalog
--}}
<?php

/**
 * DCS file: Document Registration create screen. Sub-Type stays hidden when the document type has no subtypes. Revision history and the DCN document check load together.
 */

use App\Helpers\RegisterQueryHelper;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
    /**
     * Supplies view data, query collections, and metrics to the Blade template.
     * @return array
     */
    public function with(): array
    {
        $fromFormReqId = ctype_digit((string) request()->query('from_form_request', ''))
            ? (int) request()->query('from_form_request')
            : 0;

        return [
            'catalog' => RegisterQueryHelper::jsCatalog(),
            'formRequestPrefill' => $fromFormReqId > 0
                ? \App\Helpers\FormLogbookRequestHelper::registerPrefillPayload($fromFormReqId)
                : null,
        ];
    }
}; ?>

<main class="reg-container" id="dcsRegisterRoot" wire:ignore
    x-data="{
        syllabiStep: 1,
        reviewOpen: false,
        setSyllabiStep(step) { this.syllabiStep = Number(step) === 2 ? 2 : 1; window.syllabiCurrentStep = this.syllabiStep; },
        closeReview() {
            if (document.getElementById('confirmModal')?.classList.contains('is-saving')) return;
            window.__openAppraisalAfterSave = false;
            const appraisalFlag = document.getElementById('openAppraisal');
            if (appraisalFlag) appraisalFlag.value = '0';
            this.reviewOpen = false;
            const el = document.getElementById('dcsRegisterRoot');
            if (el) el.style.overflow = '';
        },
        addSyllabiRow() { if (typeof window.addSyllabiRow === 'function') window.addSyllabiRow(); },
    }">

    <div class="reg-header">
        <div class="reg-header-text">
            <p class="reg-breadcrumb">Document Control System / Document Registration / <span>Register</span></p>
            <h1 class="reg-title">Register Document</h1>
        </div>
        @include('pages.dcs.register.partials.section-layout-trigger')
    </div>

    <form id="masterForm" enctype="multipart/form-data" method="POST" action="{{ route('dcs.register.store') }}" autocomplete="off">
        @csrf
        <input type="hidden" id="registrationMode" name="registration_mode" value="{{ request()->query('type') === 'revised' ? 'revised' : (request()->query('type') === 'recurring' ? 'recurring' : 'new') }}">
        <input type="hidden" id="revisedFromDocNo" name="revised_from_doc_no" value="">
        <input type="hidden" id="supersedeMasterlistId" name="supersede_masterlist_id" value="">
        <input type="hidden" id="insertShiftConfirmed" name="insert_shift_confirmed" value="0">
        <input type="hidden" id="allowDuplicateDocNo" name="allow_duplicate_doc_no" value="0">
        <input type="hidden" id="stackWithRequestId" name="stack_with_request_id" value="">
        <input type="hidden" id="insertShiftDocNo" name="insert_shift_doc_no" value="">
        <input type="hidden" id="insertShiftRenameLetters" name="insert_shift_rename_letters" value="0">
        <input type="hidden" id="insertShiftRequestIds" name="insert_shift_request_ids" value="">
        <input type="hidden" id="saveAsDraft" name="save_as_draft" value="0">
        <input type="hidden" id="openAppraisal" name="open_appraisal" value="0">
        <input type="hidden" id="officeIntakeType" name="office_intake_type" value="{{ in_array(request()->query('intake'), ['drf', 'dcn'], true) ? request()->query('intake') : '' }}">
        <input type="hidden" id="officeIntakeId" name="office_intake_id" value="{{ ctype_digit((string) request()->query('intake_id')) ? request()->query('intake_id') : '' }}">
        <input type="hidden" id="officeIntakePeerIds" name="office_intake_peer_ids" value="">
        <input type="hidden" id="formRequestId" name="form_request_id" value="{{ $formRequestPrefill['id'] ?? '' }}">

        @php
            $urlVersionType = request()->query('type');
            $quickActionVersion = in_array($urlVersionType, ['new', 'revised'], true);
        @endphp

        @if(!empty($formRequestPrefill))
            <div class="ofi-flb-prefill-banner" role="status">
                <div>
                    <strong>
                        <i class="fa-solid fa-clipboard-list" aria-hidden="true"></i>
                        Proceeding from {{ $formRequestPrefill['kind_label'] }} Registration Request #{{ $formRequestPrefill['id'] }}: {{ $formRequestPrefill['proposed_title'] }}
                    </strong>
                    <small>
                        Requested by {{ $formRequestPrefill['submitter_name'] }} ({{ $formRequestPrefill['office_name'] }}) ·
                        Saving this registration will automatically mark the request as Completed.
                    </small>
                </div>
                @if(!empty($formRequestPrefill['template_link']))
                    <a href="{{ $formRequestPrefill['template_link'] }}" target="_blank" rel="noopener noreferrer" class="reg-btn reg-btn-cancel" style="white-space:nowrap;">
                        <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i> Open Template Link
                    </a>
                @endif
            </div>
        @endif

        <!-- ═══ TOP SELECTION PANEL ═══ -->
        <section class="reg-panel">
            <div class="reg-panel-grid">
                <div class="reg-field">
                    <label>Version Type</label>
                    <select id="versionType" name="version_id" autocomplete="off">
                        <option value="" {{ $quickActionVersion ? '' : 'selected' }} disabled>Select version</option>
                    </select>
                </div>
                <div class="reg-field">
                    <label>Document Type</label>
                    {{-- Quick actions (?type=new|revised) render enabled so Livewire remorph cannot stick this disabled --}}
                    <select id="docType" name="doc_type_id" @if(! $quickActionVersion) disabled @endif autocomplete="off">
                        <option value="" selected disabled>Select type</option>
                    </select>
                </div>
                <div class="reg-field" id="subTypeField">
                    <label>Sub-Type Document</label>
                    <select id="subType" name="sub_type_id" disabled autocomplete="off">
                        <option value="" selected disabled>Select sub-type</option>
                    </select>
                </div>
            </div>
            <div class="reg-panel-bottom">
                <div class="reg-checklist" id="dynamicCheckboxes"></div>
            </div>
        </section>

        @include('pages.dcs.register.partials.section-layout-bar')

        <section class="reg-card" id="section-supersede" style="display: none;">
            <div class="reg-card-header">
                <span>Document to be Superseded</span>
            </div>
            <div class="reg-card-body">
                <div class="reg-supersede-finder" id="supersedeFinderBlock">
                    <div class="reg-doc-finder-wrap" id="supersedeFinderWrap">
                        <div class="reg-doc-finder-head">
                            <label class="reg-doc-finder-label" for="supersedeUnifiedSearch">
                                <i class="fa-solid fa-magnifying-glass"></i> Search Document to Supersede
                            </label>
                            <span class="reg-doc-finder-scope" id="supersedeScopeBadge" hidden></span>
                        </div>
                        <div class="reg-doc-finder-inputbox">
                            <i class="fa-solid fa-magnifying-glass reg-doc-finder-icon" aria-hidden="true"></i>
                            <input type="text" id="supersedeUnifiedSearch" placeholder="Type a Document No. or Document Title to search…" autocomplete="off">
                        </div>
                        <input type="hidden" id="supersedeDocNo" value="">
                        <input type="hidden" id="supersedeDocTitle" value="">
                        <input type="hidden" id="supersedeDocOriginator" value="">
                        <div id="supersedeDocResults" class="reg-doc-finder-dd" style="display:none;"></div>
                    </div>
                    <div class="reg-doc-picked-card" id="supersedePickedCard" hidden>
                        <div class="reg-doc-picked-left">
                            <span class="reg-doc-picked-ico"><i class="fa-solid fa-file-circle-check"></i></span>
                            <div class="reg-doc-picked-body">
                                <div class="reg-doc-picked-top">
                                    <span class="reg-doc-finder-code" id="supersedePickedNo">—</span>
                                    <span class="reg-doc-finder-rev" id="supersedePickedRev">Rev 0</span>
                                </div>
                                <div class="reg-doc-picked-title" id="supersedePickedTitle">—</div>
                                <div class="reg-doc-picked-sub" id="supersedePickedOrigin"></div>
                            </div>
                        </div>
                        <button type="button" id="supersedeReselect" class="reg-doc-reselect-btn" onclick="clearSupersedeSelection()">
                            <i class="fa-solid fa-arrow-right-arrow-left"></i> Reselect Document
                        </button>
                    </div>
                    <p id="supersedeFinderHint" class="reg-number-hint" hidden></p>
                    <p id="supersedeDocPicked" class="reg-supersede-selected-text" hidden></p>
                </div>
                <div class="reg-field reg-revision-table" id="supersedeHistoryField" hidden>
                    <div class="reg-revision-loading" id="supersedeHistoryLoading" aria-live="polite" aria-busy="false">
                        <div class="dcs-loading-spinner" aria-hidden="true"></div>
                        <p class="reg-revision-loading-text">Loading document…</p>
                        <p class="reg-revision-loading-sub">Fetching the copies that will be superseded</p>
                    </div>
                    <div class="reg-history-section-head">
                        <span class="reg-history-section-title"><i class="fa-solid fa-clock-rotate-left"></i> Previous Documents</span>
                        <span class="reg-history-section-count" id="supersedeHistoryCount" hidden></span>
                    </div>
                    <div class="reg-table-wrap">
                        <table class="reg-table">
                            <thead>
                                <tr>
                                    <th>Document No.</th>
                                    <th>Document Title</th>
                                    <th>Effectivity Date</th>
                                    <th>Revision No.</th>
                                    <th>Status</th>
                                    <th>Scanned Copy</th>
                                    <th>Brief Purpose</th>
                                </tr>
                            </thead>
                            <tbody id="supersedeHistoryBody"></tbody>
                        </table>
                    </div>
                </div>
            </div>
        </section>

        <section class="reg-card" id="section-2" style="display: none;">
            <div class="reg-card-header">
                <span>Document Change Notice</span>
            </div>
            <div class="reg-card-body">
                <div class="reg-field reg-revision-table" id="revisionTableField">
                    <div class="reg-doc-finder-wrap" id="dcnUnifiedFinderWrap">
                        <div class="reg-doc-finder-head">
                            <label class="reg-doc-finder-label" for="dcnUnifiedSearch">
                                <i class="fa-solid fa-magnifying-glass"></i> <span id="dcnFinderLabelText">Search Document for Revision</span>
                            </label>
                            <div style="display:inline-flex;align-items:center;gap:8px;">
                                <span class="reg-doc-finder-scope" id="dcnScopeBadge" hidden></span>
                                <button type="button" id="dcnCancelAddBtn" class="reg-doc-cancel-add-btn" hidden onclick="closeDcnAddDocumentSearch()">
                                    <i class="fa-solid fa-xmark"></i> Cancel
                                </button>
                            </div>
                        </div>
                        <div class="reg-doc-finder-inputbox">
                            <i class="fa-solid fa-magnifying-glass reg-doc-finder-icon" aria-hidden="true"></i>
                            <input type="text" id="dcnUnifiedSearch" placeholder="Type a Document No. or Document Title to search…" autocomplete="off">
                        </div>
                        <div id="dcnUnifiedResults" class="reg-doc-finder-dd" style="display:none;"></div>
                    </div>
                    <div class="reg-doc-picked-card" id="dcnPickedCard" hidden>
                        <div class="reg-doc-picked-left">
                            <span class="reg-doc-picked-ico"><i class="fa-solid fa-file-pen"></i></span>
                            <div class="reg-doc-picked-body">
                                <div class="reg-doc-picked-top">
                                    <span class="reg-doc-finder-code" id="dcnPickedNo">—</span>
                                    <span class="reg-doc-finder-rev" id="dcnPickedRev">Rev 0</span>
                                    <span class="reg-doc-primary-badge">Primary · Revised</span>
                                </div>
                                <div class="reg-doc-picked-title" id="dcnPickedTitle">—</div>
                                <div class="reg-doc-picked-sub" id="dcnPickedOrigin"></div>
                            </div>
                        </div>
                        <div class="reg-doc-picked-actions">
                            <button type="button" id="dcnAddAnotherBtn" class="reg-doc-add-btn" onclick="openDcnAddDocumentSearch()">
                                <i class="fa-solid fa-plus"></i> Add Document
                            </button>
                            <button type="button" id="dcnReselectBtn" class="reg-doc-reselect-btn" onclick="clearDcnUnifiedSelection()">
                                <i class="fa-solid fa-arrow-right-arrow-left"></i> Reselect
                            </button>
                        </div>
                    </div>
                    <div class="reg-revision-loading" id="revisionTableLoading" aria-live="polite" aria-busy="false">
                        <div class="dcs-loading-spinner" aria-hidden="true"></div>
                        <p class="reg-revision-loading-text">Loading document…</p>
                        <p class="reg-revision-loading-sub">Fetching revision history</p>
                    </div>
                    <div class="reg-history-section-head">
                        <span class="reg-history-section-title"><i class="fa-solid fa-list-check"></i> Selected Document &amp; Previous Revisions</span>
                        <span class="reg-history-section-count" id="dcnHistoryCount" hidden></span>
                    </div>
                    <div class="reg-table-wrap">
                        <table class="reg-table">
                            <thead>
                                <tr>
                                    <th>Document No.</th>
                                    <th>Document Title</th>
                                    <th>Effectivity Date</th>
                                    <th>Revision No.</th>
                                    <th>Status</th>
                                    <th>Scanned Copy</th>
                                    <th>Brief Purpose</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody id="revisionTableBody">
                                <tr class="reg-rev-empty-row">
                                    <td colspan="8"><div class="reg-rev-empty-state"><i class="fa-solid fa-magnifying-glass"></i><strong>No document selected yet</strong><span>Search and pick a document above to display it and its previous revisions here.</span></div></td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <button type="button" id="btnAddRevisionRow" onclick="addRevisionRow()" style="display:none;">
                        <i class="fa-solid fa-plus"></i> Add Row
                    </button>
                </div>

                <div class="reg-field">
                    <label>Justification</label>
                    <input type="text" id="dcnJustification" name="dcnJustification" placeholder="Enter justification for this change notice...">
                </div>

                <div class="reg-grid-3">
                    <div class="reg-field">
                        <label>DCN No.</label>
                        <input type="text" id="dcnNumber" name="dcnNumber" placeholder="{{ now('Asia/Manila')->format('Y-m') }}-046" autocomplete="off">
                        <span id="dcnNoHint" class="reg-number-hint" style="display:none;"></span>
                        <span id="dcnNoSuggestHint" class="reg-number-hint" style="display:none;"></span>
                    </div>
                    <div class="reg-field">
                        <label>DCN Date</label>
                        <input type="date" id="noticeDate" name="noticeDate">
                    </div>
                    <div class="reg-field">
                        <label>DCN Receipt</label>
                        <div class="reg-dual">
                            <input type="date" id="receiptDate" name="receiptDate">
                            <input type="time" id="receiptTime" name="receiptTime">
                        </div>
                    </div>
                </div>
                <div class="reg-grid-2-1">
                    <div class="reg-field">
                        <label>Upload Scanned DCN</label>
                        <label class="reg-upload">
                            <input type="file" id="dcnFile" name="dcnFile" accept=".pdf">
                            <i class="fa-solid fa-cloud-arrow-up"></i>
                            <span>Choose scanned PDF</span>
                        </label>
                        <p class="reg-scan-name-preview" data-scan-preview="dcn">
                            <strong>Will be saved as</strong>
                            <code data-scan-preview-name>—</code>
                        </p>
                    </div>
                    <div class="reg-field">
                        <label>Source Unit</label>
                        <div class="reg-reldocs" id="dcnSourceUnitWidget">
                            <div class="reg-reldocs-inputwrap">
                                <input type="text" id="dcnSourceUnitSearch" class="reg-reldocs-input"
                                    placeholder="Type to search offices..." autocomplete="off">
                                <button type="button" class="reg-reldocs-arrow-btn" id="dcnSourceArrowBtn">
                                    <i class="fa-solid fa-chevron-down"></i>
                                </button>
                            </div>
                            <div id="dcnSourceResults" class="reg-reldocs-dropdown" style="display:none;"></div>
                            <div id="dcnSourceInlineChips" class="reg-reldocs-dropdown reg-reldocs-selected-panel" style="display:none;"></div>
                        </div>
                    </div>
                </div>

            </div>
        </section>

        <!-- ═══ SECTION SYLLABI ═══ -->
        <section class="reg-card" id="section-syllabi" style="display: none;">
            <div class="reg-card-header">
                <span>Syllabi</span>
            </div>
            <div class="reg-card-body">

                <!-- ═══ CONTEXT: College → Course Type → Program(s) → Semester / Year Level / School Year ═══ -->
                <div class="reg-grid-3 reg-grid-syllabi-context">
                    <div class="reg-field">
                        <label>College</label>
                        <select id="syllabiCollege" name="college_id">
                            <option value="" selected disabled>Select college</option>
                        </select>
                    </div>
                    <div class="reg-field">
                        <label>Course Type</label>
                        <select id="syllabiCourseType" name="course_type" disabled>
                            <option value="" selected disabled>Select course type</option>
                            <option value="GE Courses">GE Courses</option>
                            <option value="PE Courses">PE Courses</option>
                            <option value="NSTP">NSTP</option>
                            <option value="Major">Major</option>
                        </select>
                    </div>
                    <div class="reg-field reg-field--programs">
                        <label>College / Program</label>
                        <div class="reg-cp-picker" id="syllabiCollegeProgramPicker">
                            <button type="button" class="reg-cp-trigger" id="syllabiCpTrigger" aria-haspopup="listbox" aria-expanded="false">
                                <span id="syllabiCpTriggerLabel">Select college / program</span>
                                <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                            </button>
                            <div class="reg-cp-panel" id="syllabiCpPanel" hidden>
                                <div class="reg-cp-colleges" id="syllabiCpColleges" role="list"></div>
                                <div class="reg-cp-programs" id="syllabiCpPrograms" role="group" aria-label="Programs">
                                    <div class="reg-cp-programs-empty">Hover or click a college</div>
                                </div>
                            </div>
                        </div>
                        <div class="reg-cp-selected" id="syllabiCpSelected" hidden></div>
                        <div id="syllabiProgramIdsHiddens"></div>
                        <select id="syllabiProgram" name="program_id" hidden aria-hidden="true" tabindex="-1">
                            <option value="" selected disabled>Select program</option>
                        </select>
                        <div id="syllabiProgramPicker" hidden aria-hidden="true"></div>
                        <select id="syllabiCollegeProgramMulti" hidden aria-hidden="true" multiple tabindex="-1"></select>
                    </div>
                    <div class="reg-field">
                        <label>Semester</label>
                        <select id="syllabiSemester" name="semester_id" disabled>
                            <option value="" selected disabled>Select semester</option>
                        </select>
                    </div>
                    <div class="reg-field reg-field--year-level">
                        <label>Year Level</label>
                        <div id="syllabiYearLevelPicker" class="reg-syllabi-years is-empty" role="group" aria-label="Year levels to include">Select college, course type, program(s), and semester</div>
                        <div id="syllabiYearLevelHiddens"></div>
                    </div>
                    <div class="reg-field">
                        <label>School Year</label>
                        <select id="syllabiSchoolYear" name="school_year_id" disabled>
                            <option value="" selected disabled>Select school year</option>
                        </select>
                    </div>
                    <div class="reg-field" id="syllabiCurriculumWrap" style="grid-column:1 / -1;">
                        <label style="display:inline-flex;align-items:center;gap:7px;font-weight:600;font-size:12px;cursor:pointer;margin:0;text-transform:none;letter-spacing:0;">
                            <input type="checkbox" id="syllabiIncludePhasedOut" style="width:15px;height:15px;margin:0;accent-color:#0d2a7a;">
                            <span>Include previous / phased-out curricula (historical or irregular students)</span>
                        </label>
                        <select id="syllabiCurriculum" name="curriculum_id" hidden aria-hidden="true" tabindex="-1">
                            <option value="">All active curricula</option>
                        </select>
                    </div>
                </div>
                <div id="syllabiContextHint" class="reg-field-hint" style="display:none; margin: -4px 0 12px;" role="status" aria-live="polite"></div>

                <!-- ═══ DOCUMENT INFO ═══ -->
                <div class="reg-field" style="margin-bottom: 16px;">
                    <label>Document Title</label>
                    <input type="text" id="syllabiDocTitle" name="syllabiDocTitle" placeholder="Enter Document Title">
                </div>

                <!-- ═══ WIZARD STEP INDICATOR ═══ -->
                <div class="reg-wizard-steps" id="syllabiStepIndicator" role="tablist" aria-label="Syllabi sections">
                    <button type="button" role="tab" class="reg-wizard-step" :class="{ 'is-active': syllabiStep === 1 }" :aria-selected="syllabiStep === 1 ? 'true' : 'false'" data-step="1" @click="setSyllabiStep(1)"><span>1</span> Course Info</button>
                    <button type="button" role="tab" class="reg-wizard-step" :class="{ 'is-active': syllabiStep === 2 }" :aria-selected="syllabiStep === 2 ? 'true' : 'false'" data-step="2" @click="setSyllabiStep(2)"><span>2</span> DRF</button>
                </div>

                <div class="reg-field">
                    <div class="reg-table-wrap">
                        <table class="reg-table reg-wizard-table" id="syllabiWizardTable" :data-active-step="syllabiStep">
                            <thead>
                                <tr>
                                    <th class="col-pinned">Course Name</th>
                                    <th class="col-pinned col-code">Course Code</th>
                                    <th class="col-step1 col-avail" id="syllabiAvailabilityHeader">Syllabi Availability</th>
                                    <th class="col-step1 col-copies">Copies</th>
                                    <th class="col-shared">Faculty</th>
                                    <th class="col-step1 col-pages">Pages</th>
                                    <th class="col-step1 col-date">Date Received</th>
                                    <th class="col-step1 col-time">Time Received</th>

                                    <th class="col-step2">DRF Availability</th>
                                    <th class="col-step2">DRF No.</th>
                                    <th class="col-step2">DRF Date</th>
                                    <th class="col-step2">DRF Received Date</th>
                                    <th class="col-step2">Scanned DRF</th>

                                    <th class="col-pinned col-actions"></th>
                                </tr>
                            </thead>
                            <tbody id="syllabiTableBody"></tbody>
                        </table>
                    </div>
                    <button type="button" id="btnAddSyllabiRow" x-show="syllabiStep === 1" @click="addSyllabiRow()">
                        <i class="fa-solid fa-plus"></i> Add Course
                    </button>
                    <div class="reg-syllabi-copies-total">
                        Total No. of Copies: <span id="totalSyllabiCopies">0</span>
                        &nbsp;·&nbsp;
                        Total No. of Pages: <span id="totalSyllabiPages">0</span>
                    </div>
                </div>

                <div class="reg-wizard-nav" x-show="syllabiStep === 2">
                    <span id="syllabiStep2Hint" class="reg-wizard-hint">
                        Scroll down and click <strong>Save and Appraise</strong> to submit.
                    </span>
                </div>
            </div>
        </section>

        <!-- ═══ SECTION 1 — DRF ═══ -->
        <section class="reg-card" id="section-1" style="display: none;">
            <div class="reg-card-header">
                <span>Document Request Form</span>
            </div>
            <div class="reg-card-body">
                <div class="reg-grid-3">
                    <div class="reg-field">
                        <label>DRF No.</label>
                        <input type="text" id="drfNo" name="drfNo" placeholder="{{ now('Asia/Manila')->format('Y') }}-001" autocomplete="off">
                        <span id="drfNoHint" class="reg-number-hint" style="display:none;"></span>
                        <span id="drfNoSuggestHint" class="reg-number-hint" style="display:none;"></span>
                    </div>
                    <div class="reg-field">
                        <label>DRF Date</label>
                        <input type="date" id="drfDate" name="drfDate">
                    </div>
                    <div class="reg-field">
                        <label>Date Receipt</label>
                        <div class="reg-dual">
                            <input type="date" id="drfReceiptDate" name="drfReceiptDate">
                            <input type="time" id="drfTime" name="drfTime">
                        </div>
                    </div>
                </div>
                <div class="reg-grid-2-1">
                    <div class="reg-field">
                        <label>Document Title</label>
                        <input type="text" id="drfTitle" name="drfTitle" placeholder="Enter document title">
                    </div>
                    <div class="reg-field">
                        <label>Source Unit</label>
                        <div class="reg-reldocs" id="drfSourceUnitWidget">
                            <div class="reg-reldocs-inputwrap">
                                <input type="text" id="drfSourceUnitSearch" class="reg-reldocs-input"
                                    placeholder="Type to search offices..." autocomplete="off">
                                <button type="button" class="reg-reldocs-arrow-btn" id="drfSourceArrowBtn">
                                    <i class="fa-solid fa-chevron-down"></i>
                                </button>
                            </div>
                            <div id="drfSourceResults" class="reg-reldocs-dropdown" style="display:none;"></div>
                            <div id="drfSourceInlineChips" class="reg-reldocs-dropdown reg-reldocs-selected-panel" style="display:none;"></div>
                        </div>
                    </div>
                </div>
                <div class="reg-field">
                    <label>Upload Scanned DRF</label>
                    <label class="reg-upload">
                        <input type="file" id="drfFile" name="drfFile" accept=".pdf">
                        <i class="fa-solid fa-cloud-arrow-up"></i>
                        <span>Choose scanned PDF</span>
                    </label>
                    <p class="reg-scan-name-preview" data-scan-preview="drf">
                        <strong>Will be saved as</strong>
                        <code data-scan-preview-name>—</code>
                    </p>
                </div>
            </div>
        </section>

        <!-- ═══ APPROVAL (before Masterlist) ═══ -->
        <section class="reg-card reg-approval-bar" id="section-approval-toggle" style="display: none;">
            <div class="reg-card-body reg-approval-bar-body">
                <div class="reg-approval-toggle">
                    <span class="reg-toggle-label">Approval</span>
                    <div class="reg-toggle-options">
                        <label class="reg-radio">
                            <input type="radio" name="approval_status" value="applicable"
                                onchange="handleApprovalToggle(true)" disabled>
                            <span>Applicable</span>
                        </label>
                        <label class="reg-radio">
                            <input type="radio" name="approval_status" value="not_applicable"
                                onchange="handleApprovalToggle(false)" checked disabled>
                            <span>Not Applicable</span>
                        </label>
                    </div>
                </div>
            </div>
        </section>

        <!-- ═══ APPROVAL DETAILS ═══ -->
        <section class="reg-card" id="section-approval" style="display: none;">
            <div class="reg-card-header">
                <span>Approval Details</span>
            </div>
            <div class="reg-card-body">
                <div class="reg-grid-3">
                    <div class="reg-field">
                        <label>Approving Body</label>
                        <select id="approvalBody" name="approvalBody">
                            <option value="" disabled selected>Select approving body</option>
                        </select>
                    </div>
                    <div class="reg-field">
                        <label>Approval Date</label>
                        <input type="date" id="approvalDate" name="approvalDate">
                    </div>
                    <div class="reg-field">
                        <label>Approval No.</label>
                        <input type="text" id="approvalNo" name="approvalNo" placeholder="Enter Approval No.">
                    </div>
                </div>
            </div>
        </section>

        <!-- ═══ SECTION 3 — MASTERLIST ═══ -->
        <section class="reg-card" id="section-3" style="display: none;">
            <div class="reg-card-header">
                <span>Masterlist Registration</span>
            </div>
            <div class="reg-card-body">
                <!-- Rows 1-2: 4-column grid, Time Spent spans 2 rows -->
                <div class="reg-ml-grid">
                    <!-- Row 1 -->
                    <div class="reg-field" id="mlFieldDocNo">
                        <label>Document No.</label>
                        <input type="text" id="masterlistDocNo" name="masterlistDocNo" placeholder="CSPC-F-YYY-XX" autocomplete="off">
                        <span id="docNoPrefixHint" style="display:none;margin-top:4px;font-size:12px;color:#475569;"></span>
                        <span id="docNoSuggestHint" class="reg-number-hint" style="display:none;"></span>
                        <span id="docNoHint" style="display:block;margin-top:4px;font-size:12px;"></span>
                    </div>
                    <div class="reg-field" id="mlFieldDeadline">
                        <label>Deadline of Submission</label>
                        <div class="reg-deadline-row">
                            <input type="date" id="deadlineOfSubmission" name="deadlineOfSubmission">
                            <label class="reg-na-check" for="deadlineNotApplicable">
                                <input type="checkbox" id="deadlineNotApplicable" name="deadlineNotApplicable" value="1">
                                N/A
                            </label>
                        </div>
                    </div>
                    <div class="reg-field reg-ml-receipt">
                        <label>Document Receipt</label>
                        <div class="reg-dual">
                            <input type="date" id="masterlistReceiptDate" name="masterlistReceiptDate" oninput="calcMasterlistTimeSpent()">
                            <input type="time" id="masterlistReceiptTime" name="masterlistReceiptTime" oninput="calcMasterlistTimeSpent()">
                        </div>
                    </div>
                    <div class="reg-field reg-ml-timespent">
                        <label>Time Spent</label>
                        <input type="text" id="masterlistTimeSpentDisplay" readonly placeholder="--"
                            style="background: #f8fafc; cursor: default; font-weight: 700; text-align: center; font-size: 18px; height: 100%; min-height: 80px;">
                        <input type="hidden" id="masterlistTimeSpent" name="masterlistTimeSpent">
                    </div>

                    <!-- Row 2 -->
                    <div class="reg-field reg-ml-title-span" id="mlFieldTitle">
                        <label>Document Title</label>
                        <input type="text" id="masterlistDocTitle" name="masterlistDocTitle" placeholder="Enter Document title">
                    </div>
                    <div class="reg-field reg-ml-registered">
                        <label>Document Registered</label>
                        <div class="reg-dual">
                            <input type="date" id="masterlistRegisteredDate" name="masterlistRegisteredDate" oninput="calcMasterlistTimeSpent()">
                            <input type="time" id="masterlistRegisteredTime" name="masterlistRegisteredTime" oninput="calcMasterlistTimeSpent()">
                        </div>
                    </div>
                </div>

                <!-- Row 3: 5-column grid -->
                <div class="reg-ml-mid">
                    <div class="reg-field" id="mlFieldEffectivity">
                        <label>Effectivity Date <span class="reg-req" aria-hidden="true">*</span></label>
                        <input type="date" id="masterlistEffectivityDate" name="masterlistEffectivityDate">
                    </div>
                    <div class="reg-field">
                        <label>Revision No.</label>
                        <input type="number" id="masterlistRevisionNo" name="masterlistRevisionNo" min="0" value="0" placeholder="0">
                        <span id="revNoHint" style="display:block;margin-top:4px;font-size:12px;"></span>
                    </div>
                    <div class="reg-field">
                        <label>No. of Pages</label>
                        <input type="number" id="masterlistNoOfPages" name="masterlistNoOfPages" min="0" placeholder="0">
                    </div>
                    <div class="reg-field">
                        <label>Originator</label>
                        <div class="reg-reldocs" id="masterlistOriginatorWidget">
                            <div class="reg-reldocs-inputwrap">
                                <input type="text" id="masterlistOriginatorSearch" class="reg-reldocs-input"
                                    placeholder="Type names, separated by a comma" autocomplete="off">
                                <button type="button" class="reg-reldocs-arrow-btn" id="masterlistOriginatorArrowBtn">
                                    <i class="fa-solid fa-chevron-down"></i>
                                </button>
                            </div>
                            <div class="reg-reldocs-summary" id="masterlistOriginatorSummary" style="display:none;"></div>
                            <div id="masterlistOriginatorResults" class="reg-reldocs-dropdown" style="display:none;"></div>
                            <div id="masterlistOriginatorInlineChips" class="reg-reldocs-dropdown reg-reldocs-selected-panel" style="display:none;"></div>
                        </div>
                    </div>
                    <div class="reg-field">
                        <label>Source Unit</label>
                        <div class="reg-reldocs" id="masterlistSourceWidget">
                            <div class="reg-reldocs-inputwrap">
                                <input type="text" id="masterlistSourceSearch" class="reg-reldocs-input"
                                    placeholder="Type office name" autocomplete="off">
                                <button type="button" class="reg-reldocs-arrow-btn" id="masterlistSourceArrowBtn">
                                    <i class="fa-solid fa-chevron-down"></i>
                                </button>
                            </div>
                            <div class="reg-reldocs-summary" id="masterlistSourceSummary" style="display:none;"></div>
                            <div id="masterlistSourceSuggestions" class="reg-reldocs-dropdown" style="display:none;"></div>
                            <div id="masterlistSourceInlineChips" class="reg-reldocs-dropdown reg-reldocs-selected-panel" style="display:none;"></div>
                        </div>
                    </div>
                </div>

                <!-- Row 4: 2-column grid -->
                <div class="reg-grid-2">
                    <div class="reg-field">
                        <label>Keywords</label>
                        <div class="reg-keywords" id="keywordsWidget" data-keywords-widget>
                            <div class="reg-keywords-box" data-keywords-box>
                                <div class="reg-keywords-chips" data-keywords-chips></div>
                                <input type="text" class="reg-keywords-entry" data-keywords-entry
                                    placeholder="Type a keyword and press Enter..."
                                    autocomplete="off">
                            </div>
                            <input type="hidden" id="keywords" name="keywords" value="">
                            <p class="reg-keywords-hint">Press Enter or comma to add. Click × to remove.</p>
                        </div>
                    </div>
                    <div class="reg-field">
                        <label>Related Documents</label>
                        <div class="reg-reldocs" id="relatedDocsWidget">
                            <div class="reg-reldocs-inputwrap">
                                <input type="text" id="relatedDocsSearch" class="reg-reldocs-input"
                                    placeholder="Type a document title, then pick from latest documents..."
                                    autocomplete="off"
                                    oninput="handleRelatedDocSearch(this)"
                                    onfocus="handleRelatedDocFocus()">
                                <button type="button" class="reg-reldocs-arrow-btn" onclick="toggleRelatedDocsSelected(event)">
                                    <i class="fa-solid fa-chevron-down" id="relatedDocsArrowIcon"></i>
                                </button>
                            </div>

                            <!-- Search results (shown while typing) -->
                            <div id="relatedDocsResults" class="reg-reldocs-dropdown" style="display:none;"></div>

                            <!-- Selected documents (shown when arrow is clicked) -->
                            <div id="relatedDocsSelectedPanel" class="reg-reldocs-dropdown reg-reldocs-selected-panel" style="display:none;">
                                <div id="relatedDocsChips" class="reg-reldocs-chips"></div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="reg-field">
                    <label for="masterlistNote">Masterlist Note</label>
                    <input type="text" id="masterlistNote" name="masterlistNote" list="masterlistNoteSuggestions" maxlength="255" placeholder="Enter note (optional)" autocomplete="off">
                    <datalist id="masterlistNoteSuggestions">
                        <option value="not in use"></option>
                        <option value="Transferred to "></option>
                    </datalist>
                </div>

                <!-- Row 5: Full width -->
                <div class="reg-field">
                    <label>Upload Scanned Copy</label>
                    <label class="reg-upload">
                        <input type="file" id="uploadScannedCopy" name="uploadScannedCopy" accept=".pdf">
                        <i class="fa-solid fa-cloud-arrow-up"></i>
                        <span>Choose scanned PDF</span>
                    </label>
                    <p class="reg-scan-name-preview" data-scan-preview="masterlist">
                        <strong>Will be saved as</strong>
                        <code data-scan-preview-name>—</code>
                    </p>
                    <div class="reg-upload-actions" id="compareRevisionWrap" style="display:none;margin-top:10px;">
                        <button type="button" id="btnCompareRevision" class="reg-btn reg-btn-save">
                            <i class="fa-solid fa-code-compare"></i> Compare Revisions (DRR)
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <!-- ═══ SECTION 4 — DOCUMENT RETRIEVAL ═══ -->
        <section class="reg-card" id="section-4" style="display: none;">
            <div class="reg-card-header">
                <span>Document Retrieval</span>
            </div>
            <div class="reg-card-body">
                    <div class="reg-field">
                        <label>Office retrieval status</label>
                            <p class="reg-field-hint">These offices come from the previous document's distribution. Mark Retrieved when the office has returned the copy, then set the retrieval date and time. Monitoring shows which offices have retrieved and which have not.</p>
                    </div>
                    <div class="reg-office-table-wrap" id="retrievalOfficeWrap" data-office-body="retrievalBody">
                        <table class="reg-dist-table">
                            <thead>
                                <tr>
                                    <th>Receiving Office(s)</th>
                                    <th class="reg-ret-status">Status</th>
                                    <th class="reg-ret-when">Retrieved date &amp; time</th>
                                    <th style="width: 110px; text-align: center;">No. of Copies</th>
                                </tr>
                            </thead>
                            <tbody id="retrievalBody">
                                <tr class="reg-empty-row">
                                    <td colspan="4">
                                        <div class="reg-empty-state">
                                            <i class="fa-solid fa-building-circle-xmark"></i>
                                            <span>No offices from the previous distribution</span>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                            <tbody id="retrievalRetrievedHidden" style="display:none;" aria-hidden="true"></tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="3">Total No. of Copies</td>
                                    <td id="totalRetrievalCopies" style="text-align: center; font-weight: 700;">0</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <button type="button" class="reg-office-see-more" id="retrievalSeeMore" data-office-wrap="retrievalOfficeWrap" onclick="toggleOfficeSeeMore(this)">
                        See more
                    </button>
            </div>
        </section>

        <!-- ═══ SECTION 5 — DOCUMENT DISTRIBUTION ═══ -->
        <section class="reg-card" id="section-5" style="display: none;">
            <div class="reg-card-header">
                <span>Document Distribution</span>
            </div>
            <div class="reg-card-body reg-split">
                <div class="reg-split-left">
                    <div class="reg-split-form-grid">
                        <div class="reg-split-form-stack">
                            <div class="reg-field">
                                <label>Distribution Form Date</label>
                                <div class="reg-dual">
                                    <input type="date" id="distributionFormDate" name="distributionFormDate" oninput="calcDistributionTimeSpent(); if (window.DCSScanNamePreview) DCSScanNamePreview.update();">
                                    <input type="time" id="distributionFormTime" name="distributionFormTime" oninput="calcDistributionTimeSpent()">
                                </div>
                            </div>
                            <div class="reg-field">
                                <label>Distribution Date & Time</label>
                                <div class="reg-dual">
                                    <input type="date" id="distributionDate" name="distributionDate" oninput="calcDistributionTimeSpent()">
                                    <input type="time" id="distributionTime" name="distributionTime" oninput="calcDistributionTimeSpent()">
                                </div>
                            </div>
                        </div>
                        <div class="reg-field">
                            <label>Time Spent/Minute(s)</label>
                            <input type="text" id="distributionTimeSpentDisplay" readonly placeholder="--" style="background: #f8fafc; cursor: default;">
                            <input type="hidden" id="distributionTimeSpent" name="distributionTimeSpent">
                        </div>
                    </div>
                    <div class="reg-field">
                        <label>Remarks</label>
                        <input type="text" id="distributionRemarks" name="distributionRemarks" placeholder="Type here...">
                    </div>
                    <div class="reg-field">
                        <label>Upload Scanned D&R</label>
                        <label class="reg-upload">
                            <input type="file" id="scanneddist" name="scanneddist" accept=".pdf">
                            <i class="fa-solid fa-cloud-arrow-up"></i>
                            <span>Choose scanned PDF</span>
                        </label>
                        <p class="reg-scan-name-preview" data-scan-preview="distribution">
                            <strong>Will be saved as</strong>
                            <code data-scan-preview-name>—</code>
                        </p>
                    </div>
                </div>
                <div class="reg-split-right">
                    <div class="reg-field" id="distOfficeSelectField">
                        <label>Select office(s) for distribution</label>
                        <p class="reg-field-hint" id="distOfficesLockedHint" hidden style="margin:0 0 8px;color:#64748b;">
                            Distribution offices come from the submitted DRF and cannot be added or removed here. You can still reorder them, set copies, and save this list as a group.
                        </p>
                        <div class="reg-cluster-chips" id="distClusterChips"></div>
                        <div class="reg-search" id="distOfficeSearchWrap">
                            <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <circle cx="11" cy="11" r="8"/>
                                <path d="M21 21l-4.35-4.35"/>
                            </svg>
                            <input type="text" id="distSearch" placeholder="Search and add office..." autocomplete="off"
                                oninput="handleSearch(this, 'distResults', 'distBody', 'totalDistCopies')">
                            <div id="distResults" class="reg-search-dropdown" style="display:none;"></div>
                        </div>
                        @include('pages.dcs.register.partials.dist-office-toolbar')
                    </div>
                    <div class="reg-office-table-wrap" id="distOfficeWrap" data-office-body="distBody">
                        <table class="reg-dist-table">
                            <thead>
                                <tr>
                                    <th class="reg-dist-check-head" style="width:36px;">
                                        <input type="checkbox" id="distSelectAllHeader" title="Select all" onchange="toggleSelectAllDistOffices()">
                                    </th>
                                    <th>Receiving Office(s)</th>
                                    <th style="width: 110px; text-align: center;">No. of Copies</th>
                                    <th style="width: 40px;"></th>
                                </tr>
                            </thead>
                            <tbody id="distBody">
                                <tr class="reg-empty-row">
                                    <td colspan="4">
                                        <div class="reg-empty-state">
                                            <i class="fa-solid fa-building-circle-xmark"></i>
                                            <span>No offices added yet</span>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td class="reg-dist-check-foot"></td>
                                    <td>Total No. of Copies</td>
                                    <td id="totalDistCopies" style="text-align: center; font-weight: 700;">0</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <button type="button" class="reg-office-see-more" id="distSeeMore" data-office-wrap="distOfficeWrap" onclick="toggleOfficeSeeMore(this)">
                        See more
                    </button>
                </div>
            </div>
        </section>

        @if(\App\Services\DcsGovernanceService::isClientNotificationsMuted())
            @php
                $isFromOfficeIntakeReg = (
                    in_array(request()->query('intake'), ['drf', 'dcn'], true)
                    && ctype_digit((string) request()->query('intake_id'))
                ) || ! empty($formRequestPrefill['id']);
            @endphp
            <section class="reg-backfill-banner{{ $isFromOfficeIntakeReg ? ' is-live' : '' }}" id="regBackfillLiveBanner">
                <input type="hidden" name="live_distribution_present" value="1">
                <div class="reg-backfill-info">
                    <i class="fa-solid {{ $isFromOfficeIntakeReg ? 'fa-bullhorn' : 'fa-clock-rotate-left' }}" id="regBackfillLiveIcon" aria-hidden="true"></i>
                    <div>
                        <span class="reg-backfill-title" id="regBackfillLiveTitle">
                            {{ $isFromOfficeIntakeReg ? 'Live Distribution Enabled (Office Request)' : 'Historical Backfill Mode Active' }}
                        </span>
                        <span class="reg-backfill-desc" id="regBackfillLiveDesc">
                            {{ $isFromOfficeIntakeReg
                                ? 'This document will notify receiving offices and appear in Office Intake Incoming immediately, even while Historical Backfill Mode is on.'
                                : 'Notifications and Office Intake Incoming are muted for historical encoding. Turn on Live Distribution if this document must be distributed to offices right now.' }}
                        </span>
                    </div>
                </div>
                <label class="reg-backfill-toggle" for="liveDistributionBypass">
                    <input type="checkbox" id="liveDistributionBypass" name="live_distribution" value="1" @checked($isFromOfficeIntakeReg)>
                    <span>Live Distribution (Notify &amp; show in Office Incoming now)</span>
                </label>
            </section>
            <script>
            (function () {
                const cb = document.getElementById('liveDistributionBypass');
                const banner = document.getElementById('regBackfillLiveBanner');
                const icon = document.getElementById('regBackfillLiveIcon');
                const title = document.getElementById('regBackfillLiveTitle');
                const desc = document.getElementById('regBackfillLiveDesc');
                if (!cb || !banner) return;
                function syncBackfillBanner() {
                    const live = !!cb.checked;
                    banner.classList.toggle('is-live', live);
                    if (icon) icon.className = 'fa-solid ' + (live ? 'fa-bullhorn' : 'fa-clock-rotate-left');
                    if (title) title.textContent = live ? 'Live Distribution Enabled' : 'Historical Backfill Mode Active';
                    if (desc) desc.textContent = live
                        ? 'This document will notify receiving offices and appear in Office Intake Incoming immediately, even while Historical Backfill Mode is on.'
                        : 'Notifications and Office Intake Incoming are muted for historical encoding. Turn on Live Distribution if this document must be distributed to offices right now.';
                }
                cb.addEventListener('change', syncBackfillBanner);
                window.__syncBackfillLiveBanner = syncBackfillBanner;
            })();
            </script>
        @endif

        <!-- ═══ FORM ACTIONS ═══ -->
        <section class="reg-actions" id="formActions" style="display: none;">
            <div class="reg-actions-left">
                <a href="{{ route('dcs.dashboard') }}" class="reg-btn reg-btn-cancel">
                    <i class="fa-solid fa-xmark"></i> Cancel
                </a>
            </div>
            <div class="reg-actions-right">
                <button type="button" id="btnGenerateDistribution" class="reg-btn reg-btn-generate" onclick="generateDistributionTemplate()" disabled title="Register the document first before generating the distribution template.">
                    <i class="fa-solid fa-file-lines"></i> Generate
                </button>
                @php
                    $dcsHoursLocked = \App\Services\DcsWorkingHoursService::isRestrictedNow();
                    $dcsHoursLockMsg = $dcsHoursLocked
                        ? (\App\Services\DcsWorkingHoursService::restrictionMessage() . ' Processing resumes ' . \App\Services\DcsWorkingHoursService::nextWorkingDayLabel() . '.')
                        : '';
                @endphp
                <button type="button" id="btnSaveDraft" class="reg-btn reg-btn-draft" onclick="confirmSaveDraft()">
                    <i class="fa-regular fa-floppy-disk"></i> Save Draft
                </button>
                <button type="button" id="btnSaveDocument" class="reg-btn reg-btn-save" onclick="{{ $dcsHoursLocked ? 'window.showDcsWorkingHoursBlockedModal()' : 'window.__openAppraisalAfterSave=false; confirmSave()' }}" title="{{ $dcsHoursLocked ? $dcsHoursLockMsg : 'Save and register without opening Appraisal — distributed offices will appraise this document.' }}">
                    <i class="fa-solid fa-floppy-disk"></i> Save
                </button>
                <button type="button" id="btnSaveAndAppraise" class="reg-btn reg-btn-appraise" onclick="{{ $dcsHoursLocked ? 'window.showDcsWorkingHoursBlockedModal()' : 'window.__openAppraisalAfterSave=true; confirmSave()' }}" title="{{ $dcsHoursLocked ? $dcsHoursLockMsg : 'Save, then open Appraisal. Every document needs appraisal.' }}">
                    <i class="fa-solid fa-clipboard-check"></i> Save and Appraise
                </button>
                @if($dcsHoursLocked)
                <script>
                window.showDcsWorkingHoursBlockedModal = function () {
                    var old = document.getElementById('dcsWhBlockedModal');
                    if (old) old.remove();
                    var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
                    var cardBg = isDark ? '#0f172a' : '#ffffff';
                    var cardBorder = isDark ? '#1e293b' : '#e2e8f0';
                    var titleColor = isDark ? '#f8fafc' : '#0f172a';
                    var bodyColor = isDark ? '#cbd5e1' : '#475569';
                    var boxBg = isDark ? '#1e293b' : '#f8fafc';
                    var boxBorder = isDark ? '#334155' : '#e2e8f0';
                    var footerBg = isDark ? '#111827' : '#f8fafc';
                    var footerBorder = isDark ? '#1e293b' : '#f1f5f9';

                    var ov = document.createElement('div');
                    ov.id = 'dcsWhBlockedModal';
                    ov.style.cssText = 'position:fixed;inset:0;z-index:100060;background:rgba(15,23,42,0.55);backdrop-filter:blur(2px);-webkit-backdrop-filter:blur(2px);display:flex;align-items:center;justify-content:center;padding:16px;';

                    var card = document.createElement('div');
                    card.setAttribute('role', 'dialog');
                    card.setAttribute('aria-modal', 'true');
                    card.style.cssText = 'width:100%;max-width:440px;background:' + cardBg + ';border:1px solid ' + cardBorder + ';border-radius:16px;overflow:hidden;box-shadow:0 24px 50px -12px rgba(15,23,42,0.32);font-family:Inter,system-ui,sans-serif;';

                    card.innerHTML = ''
                        + '<div style="padding:24px 24px 20px;">'
                        +   '<div style="display:flex;align-items:flex-start;gap:14px;margin-bottom:18px;">'
                        +     '<div style="width:44px;height:44px;border-radius:12px;background:' + (isDark ? 'rgba(217,119,6,0.16)' : '#fffbeb') + ';border:1px solid ' + (isDark ? 'rgba(251,191,36,0.35)' : '#fde68a') + ';color:#d97706;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;">'
                        +       '<i class="fa-solid fa-business-time" aria-hidden="true"></i>'
                        +     '</div>'
                        +     '<div style="min-width:0;flex:1;">'
                        +       '<span style="display:inline-block;font-size:0.68rem;font-weight:800;letter-spacing:0.06em;text-transform:uppercase;padding:3px 9px;border-radius:999px;background:' + (isDark ? 'rgba(217,119,6,0.2)' : '#fef3c7') + ';color:' + (isDark ? '#fcd34d' : '#b45309') + ';margin-bottom:8px;">Working Hours Policy</span>'
                        +       '<h3 style="margin:0 0 6px;font-size:1.08rem;font-weight:800;line-height:1.3;color:' + titleColor + ';letter-spacing:-0.015em;">Outside DCS Working Hours</h3>'
                        +       '<p style="margin:0;font-size:0.84rem;line-height:1.55;color:' + bodyColor + ';">Final registration and appraisal are only available during active DCS working hours. You can still save your progress as a draft.</p>'
                        +     '</div>'
                        +   '</div>'
                        +   '<div style="background:' + boxBg + ';border:1px solid ' + boxBorder + ';border-radius:11px;padding:12px 14px;display:flex;flex-direction:column;gap:9px;font-size:0.81rem;">'
                        +     '<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;">'
                        +       '<span style="color:#64748b;font-weight:600;display:inline-flex;align-items:center;gap:6px;"><i class="fa-regular fa-clock" style="color:#0d2a7a;"></i>Active Hours</span>'
                        +       '<strong id="dcsWhHoursText" style="color:' + titleColor + ';font-weight:700;text-align:right;"></strong>'
                        +     '</div>'
                        +     '<div style="height:1px;background:' + boxBorder + ';"></div>'
                        +     '<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;">'
                        +       '<span style="color:#64748b;font-weight:600;display:inline-flex;align-items:center;gap:6px;"><i class="fa-regular fa-calendar" style="color:#0d2a7a;"></i>Active Days</span>'
                        +       '<strong id="dcsWhDaysText" style="color:' + titleColor + ';font-weight:700;text-align:right;"></strong>'
                        +     '</div>'
                        +     '<div style="height:1px;background:' + boxBorder + ';"></div>'
                        +     '<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;">'
                        +       '<span style="color:#64748b;font-weight:600;display:inline-flex;align-items:center;gap:6px;"><i class="fa-solid fa-play" style="color:#059669;font-size:0.7rem;"></i>Resumes</span>'
                        +       '<strong id="dcsWhNextText" style="color:#0d2a7a;font-weight:700;text-align:right;"></strong>'
                        +     '</div>'
                        +   '</div>'
                        + '</div>'
                        + '<div style="padding:14px 24px;background:' + footerBg + ';border-top:1px solid ' + footerBorder + ';display:flex;align-items:center;justify-content:flex-end;gap:8px;">'
                        +   '<button type="button" id="dcsWhSaveDraftBtn" style="height:36px;padding:0 14px;border-radius:8px;border:1px solid ' + (isDark ? '#334155' : '#cbd5e1') + ';background:' + cardBg + ';color:' + titleColor + ';font-size:0.82rem;font-weight:700;cursor:pointer;display:inline-flex;align-items:center;gap:6px;"><i class="fa-regular fa-floppy-disk"></i><span>Save as Draft</span></button>'
                        +   '<button type="button" id="dcsWhBlockedOk" style="height:36px;padding:0 20px;border-radius:8px;border:none;background:#0d2a7a;color:#ffffff;font-size:0.82rem;font-weight:700;cursor:pointer;">OK</button>'
                        + '</div>';

                    @php
                        $whCfgModal = \App\Services\DcsWorkingHoursService::config();
                        $whHoursOnly = \Carbon\Carbon::createFromFormat('H:i', $whCfgModal['start'])->format('g:i A')
                            . ' – '
                            . \Carbon\Carbon::createFromFormat('H:i', $whCfgModal['end'])->format('g:i A');
                        $whDaysOnly = \App\Services\DcsWorkingHoursService::formatActiveDays($whCfgModal['active_days']);
                    @endphp
                    card.querySelector('#dcsWhHoursText').textContent = @json($whHoursOnly);
                    card.querySelector('#dcsWhDaysText').textContent = @json($whDaysOnly);
                    card.querySelector('#dcsWhNextText').textContent = @json(ucfirst(\App\Services\DcsWorkingHoursService::nextWorkingDayLabel()));
                    ov.appendChild(card);
                    document.body.appendChild(ov);

                    function close() {
                        document.removeEventListener('keydown', onKey);
                        ov.remove();
                    }
                    function onKey(e) {
                        if (e.key === 'Escape') close();
                    }
                    document.addEventListener('keydown', onKey);
                    ov.addEventListener('click', function (e) { if (e.target === ov) close(); });
                    card.querySelector('#dcsWhBlockedOk').addEventListener('click', close);
                    card.querySelector('#dcsWhSaveDraftBtn').addEventListener('click', function () {
                        close();
                        if (typeof confirmSaveDraft === 'function') confirmSaveDraft();
                    });
                    card.querySelector('#dcsWhBlockedOk').focus();
                };
                </script>
                @endif
            </div>
        </section>

    </form>

    <template x-teleport="body">
    <div class="reg-modal-overlay" id="confirmModal" :class="{ 'is-open': reviewOpen }" :aria-hidden="reviewOpen ? 'false' : 'true'" @click.self="closeReview()">
    <div class="reg-modal">
        <div class="reg-modal-header">
            <i class="fa-solid fa-clipboard-check"></i>
            <h3>Review & Confirm</h3>
            <button type="button" class="reg-modal-close" @click="closeReview()">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        <div id="regReviewSavingBanner" class="reg-review-saving-banner" hidden role="status" aria-live="polite">
            <i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
            <span>Saving document… Please wait.</span>
        </div>
        <div class="reg-modal-body" id="reviewContent">
            <!-- Populated by JS -->
        </div>
        <div class="reg-modal-footer">
            <button type="button" class="reg-btn reg-btn-cancel" @click="closeReview()">
                <i class="fa-solid fa-xmark"></i> Go Back
            </button>
            <button type="button" id="btnConfirmSaveModal" class="reg-btn reg-btn-save" onclick="submitForm()">
                <i class="fa-solid fa-check"></i> Confirm Save
            </button>
        </div>
    </div>
</div>
    </template>

    @include('pages.dcs.register.partials.draft-modals')

    <div class="reg-modal-overlay" id="docNoInsertModal" aria-hidden="true">
        <div class="reg-modal reg-modal--insert">
            <div class="reg-modal-header">
                <i class="fa-solid fa-hashtag"></i>
                <h3>Document number already exists</h3>
                <button type="button" class="reg-modal-close" id="docNoInsertClose" aria-label="Close">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="reg-modal-body">
                <p id="docNoInsertLead" class="reg-insert-lead"></p>
                <div class="reg-insert-choices" id="docNoInsertChoices">
                    <button type="button" class="reg-insert-choice" id="docNoInsertNext">
                        <strong>Use next free number</strong>
                        <span id="docNoInsertNextLabel">Use the next number in this group.</span>
                    </button>
                    <button type="button" class="reg-insert-choice" id="docNoInsertShift">
                        <strong>Free this number (renumber selected)</strong>
                        <span>Choose which registration(s) on this exact number to move. Everything else stays put.</span>
                    </button>
                    <button type="button" class="reg-insert-choice" id="docNoInsertKeep">
                        <strong>Register another copy with this number</strong>
                        <span>Keep this number as its own registration. It will not become a revision, and other numbers stay where they are.</span>
                    </button>
                </div>
                <label class="reg-insert-letters" id="docNoInsertLettersWrap" hidden>
                    <input type="checkbox" id="docNoInsertRenameLetters">
                    Also rename letter variants in this group (e.g. 11A → 12A)
                </label>
                <div id="docNoInsertPreview" class="reg-insert-preview" hidden>
                    <button type="button" class="reg-insert-back" id="docNoInsertShiftBack">Back to choices</button>
                    <div class="reg-insert-preview-head">
                        <h4 id="docNoInsertPreviewTitle">Free this number</h4>
                        <p id="docNoInsertPreviewHint">Select the registration(s) you want to renumber. Nothing is moved until you check a row and confirm.</p>
                    </div>
                    <div class="reg-insert-preview-table-wrap">
                        <table class="reg-insert-select-table">
                            <thead>
                                <tr>
                                    <th class="col-check"></th>
                                    <th>Document</th>
                                    <th>From</th>
                                    <th>To</th>
                                </tr>
                            </thead>
                            <tbody id="docNoInsertPreviewBody"></tbody>
                        </table>
                    </div>
                    <p id="docNoInsertDateWarning" class="reg-insert-error" hidden></p>
                    <p id="docNoInsertPreviewError" class="reg-insert-error" hidden></p>
                    <div class="reg-insert-preview-actions">
                        <button type="button" class="reg-btn reg-btn-save" id="docNoInsertConfirmShift">Confirm renumber</button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <template x-teleport="body">
    <div class="reg-modal-overlay" id="filePreviewModal" aria-hidden="true" onclick="if(event.target===this)closeFilePreviewModal()">
        <div class="reg-modal reg-modal--preview">
            <div class="reg-modal-header">
                <i class="fa-solid fa-file-pdf"></i>
                <h3 id="filePreviewModalTitle">File preview</h3>
                <button type="button" class="reg-modal-close" onclick="closeFilePreviewModal()">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="reg-modal-body reg-modal-body--preview">
                <div class="reg-preview-loading" id="filePreviewModalLoading" hidden>
                    <div class="dcs-loading-spinner" aria-hidden="true"></div>
                    <p>Loading document…</p>
                </div>
                <iframe id="filePreviewModalFrame" title="Uploaded file preview"></iframe>
            </div>
        </div>
    </div>
    </template>

    <template x-teleport="body">
    <div class="reg-modal-overlay reg-modal-overlay--wide" id="distributionPrintModal" aria-hidden="true" onclick="if(event.target===this)closeDistributionPrintModal()">
        <div class="reg-modal reg-modal--wide">
            <div class="reg-modal-header">
                <i class="fa-solid fa-print"></i>
                <h3>Distribution and Retrieval</h3>
                <button type="button" class="reg-modal-close" onclick="closeDistributionPrintModal()">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="reg-modal-body reg-modal-body--preview">
                <iframe id="distributionPrintFrame" title="Distribution and Retrieval"></iframe>
            </div>
            <div class="reg-modal-footer" style="justify-content:space-between;flex-wrap:wrap;gap:10px;">
                <div style="display:inline-flex;align-items:center;gap:8px;">
                    <label for="distributionPaperSize" style="font-size:0.78rem;font-weight:700;margin:0;opacity:0.85;white-space:nowrap;">
                        <i class="fa-regular fa-file-lines" aria-hidden="true"></i> Paper Size
                    </label>
                    <select id="distributionPaperSize" onchange="onDistributionPaperSizeChange(this.value)" style="height:34px;padding:0 10px;border-radius:8px;border:1px solid var(--dcs-border, #cbd5e1);background:var(--dcs-surface, #fff);color:var(--dcs-text, #0f172a);font-size:0.8rem;font-weight:600;cursor:pointer;">
                        <option value="letter">Letter / Short (8.5 × 11 in)</option>
                        <option value="a4">A4 (8.27 × 11.69 in)</option>
                        <option value="folio">Folio / Long (8.5 × 13 in)</option>
                        <option value="legal">Legal (8.5 × 14 in)</option>
                    </select>
                </div>
                <div style="display:inline-flex;align-items:center;gap:8px;">
                    <button type="button" class="reg-btn reg-btn-cancel" onclick="closeDistributionPrintModal()">
                        <i class="fa-solid fa-xmark"></i> Close
                    </button>
                    <button type="button" class="reg-btn reg-btn-save" onclick="printDistributionPreview()">
                        <i class="fa-solid fa-print"></i> Print
                    </button>
                </div>
            </div>
        </div>
    </div>
    </template>

    <template x-teleport="body">
    <div class="reg-modal-overlay reg-modal-overlay--wide" id="compareRevisionModal" aria-hidden="true" onclick="if(event.target===this)closeCompareRevisionModal()">
        <div class="reg-modal reg-modal--wide">
            <div class="reg-modal-header">
                <i class="fa-solid fa-code-compare"></i>
                <h3>Compare Revisions</h3>
                <button type="button" class="reg-modal-close" onclick="closeCompareRevisionModal()">
                    <i class="fa-solid fa-xmark"></i>
                </button>
            </div>
            <div class="reg-modal-body reg-modal-body--compare">
                <div class="reg-compare-legend" data-drr-compare-legend="1" aria-label="Highlight legend">
                    <span class="drr-legend-label">Legend:</span>
                    <span class="reg-compare-leg reg-compare-leg-del"><i class="drr-leg-swatch is-del" aria-hidden="true"></i>Removed</span>
                    <span class="reg-compare-leg reg-compare-leg-ins"><i class="drr-leg-swatch is-ins" aria-hidden="true"></i>Added</span>
                    <span class="reg-compare-leg reg-compare-leg-chg"><i class="drr-leg-swatch is-chg" aria-hidden="true"></i>Changed</span>
                </div>
                <div class="reg-compare-panels" id="registerPdfCompare">
                    <div class="reg-compare-panel">
                        <div class="reg-compare-label" id="compareRevisionPrevLabel">Previous revision</div>
                        <div class="reg-compare-pdf-stage" data-review-side="left"></div>
                        <p class="reg-compare-pdf-note" data-review-note="left"></p>
                    </div>
                    <div class="reg-compare-panel">
                        <div class="reg-compare-label" id="compareRevisionNewLabel">New upload</div>
                        <div class="reg-compare-pdf-stage" data-review-side="right"></div>
                        <p class="reg-compare-pdf-note" data-review-note="right"></p>
                    </div>
                </div>
            </div>
        </div>
    </div>
    </template>

@if(!empty($formRequestPrefill))
<script>
(function () {
    const prefill = @js($formRequestPrefill);
    if (!prefill || !prefill.id) return;

    function applyFormRequestPrefill() {
        const versionSel = document.getElementById('versionType');
        const docTypeSel = document.getElementById('docType');
        if (!versionSel || !docTypeSel || versionSel.options.length <= 1 || docTypeSel.options.length <= 1) {
            return false;
        }

        // 1. Select "New" version
        if (!versionSel.value) {
            const newOpt = Array.from(versionSel.options).find(o => /new/i.test(o.textContent || '') && !o.disabled);
            if (newOpt) {
                versionSel.value = newOpt.value;
                versionSel.dataset.lastValid = newOpt.value;
                if (typeof updateRegistrationMode === 'function') {
                    updateRegistrationMode();
                } else {
                    versionSel.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }
        }

        // 2. Select Forms or Logbooks document type using register page's native handleDocTypeChange()
        const targetId = String(prefill.doc_type_id || '');
        const matchOpt = Array.from(docTypeSel.options).find(o => String(o.value) === targetId)
            || Array.from(docTypeSel.options).find(o => {
                const txt = (o.textContent || '').trim().toLowerCase();
                return prefill.request_kind === 'logbook' ? txt === 'logbooks' : txt === 'forms';
            });

        if (matchOpt) {
            docTypeSel.disabled = false;
            docTypeSel.removeAttribute('disabled');
            docTypeSel.value = String(matchOpt.value);
            docTypeSel.dataset.lastValid = String(matchOpt.value);
            if (typeof handleDocTypeChange === 'function') {
                handleDocTypeChange();
            } else {
                docTypeSel.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        // 3. Unlock & check Masterlist Registration (checklist 3) and populate all fields
        requestAnimationFrame(() => setTimeout(() => {
            if (typeof unlockChecklist === 'function') {
                unlockChecklist();
            }
            const mlCb = document.querySelector('#dynamicCheckboxes input[name="checklists[]"][value="3"]');
            if (mlCb && !mlCb.checked) {
                mlCb.disabled = false;
                mlCb.checked = true;
                mlCb.dataset.lastChecked = 'true';
                if (typeof toggleSection === 'function') {
                    toggleSection(3, true);
                } else {
                    mlCb.dispatchEvent(new Event('change', { bubbles: true }));
                }
            }

            const mlDocNo = document.getElementById('masterlistDocNo');
            if (mlDocNo) {
                if (prefill.assigned_doc_no) {
                    mlDocNo.value = prefill.assigned_doc_no;
                    delete mlDocNo.dataset.autodocno;
                    mlDocNo.dispatchEvent(new Event('input', { bubbles: true }));
                } else {
                    // Clear any auto-suggested incomplete prefix (e.g. CSPC-F-) so it does not trigger false revision errors
                    mlDocNo.value = '';
                    delete mlDocNo.dataset.autodocno;
                    if (typeof clearDocNoAvailabilityHint === 'function') clearDocNoAvailabilityHint();
                    const revInput = document.getElementById('masterlistRevisionNo');
                    if (revInput) {
                        revInput.classList.remove('input-error', 'is-invalid');
                        revInput.style.borderColor = '';
                    }
                    const revHint = document.getElementById('revNoHint') || document.getElementById('masterlistRevHint');
                    if (revHint) revHint.innerHTML = '';
                }
            }
            const mlTitle = document.getElementById('masterlistDocTitle');
            const mlEff = document.getElementById('masterlistEffectivityDate');
            const mlRev = document.getElementById('masterlistRevisionNo');
            const drfTitle = document.getElementById('drfTitle');
            const drfPurpose = document.querySelector('textarea[name="drfPurpose"], #drfPurpose');

            if (mlTitle && prefill.proposed_title) {
                mlTitle.value = prefill.proposed_title;
                mlTitle.dispatchEvent(new Event('input', { bubbles: true }));
            }
            if (drfTitle && prefill.proposed_title) {
                drfTitle.value = prefill.proposed_title;
                drfTitle.dispatchEvent(new Event('input', { bubbles: true }));
            }
            if (mlEff && prefill.proposed_effectivity_date) {
                mlEff.value = prefill.proposed_effectivity_date;
                mlEff.dispatchEvent(new Event('change', { bubbles: true }));
            }
            if (mlRev && prefill.revision_no !== undefined && prefill.revision_no !== null) {
                mlRev.value = String(prefill.revision_no);
                mlRev.dispatchEvent(new Event('input', { bubbles: true }));
            }
            if (drfPurpose && prefill.purpose) {
                drfPurpose.value = prefill.purpose;
                drfPurpose.dispatchEvent(new Event('input', { bubbles: true }));
            }

            // 4. Seed Originator & Source Unit from the requesting office
            if (prefill.submitter_name && window.__sourceWidgets?.masterlistOriginator?.seedFromString) {
                window.__sourceWidgets.masterlistOriginator.seedFromString(prefill.submitter_name, true);
            }
            if (prefill.office_id && typeof officeIntakeSeedSource === 'function') {
                officeIntakeSeedSource('masterlist', [{
                    office_id: prefill.office_id,
                    office_name: prefill.office_name || '',
                }]);
            }
        }, 120));

        return true;
    }

    let tries = 0;
    const timer = setInterval(() => {
        tries++;
        if (applyFormRequestPrefill() || tries > 50) {
            clearInterval(timer);
        }
    }, 100);
})();
</script>
@endif
</main>

<script>
window.__registerCatalog = @json($catalog);
/* Livewire can re-inject this script via Element.replaceWith; skip redeclare. */
if (window.__dcsRegisterScriptLoaded) {
    /* already booted */
} else {
window.__dcsRegisterScriptLoaded = true;

/** Safe Alpine root state — Livewire can race ahead of Alpine init on ?type=new. */
function getRegisterAlpineData(rootId) {
    const root = document.getElementById(rootId || 'dcsRegisterRoot');
    if (!root || !window.Alpine || typeof Alpine.$data !== 'function') return null;
    try {
        const data = Alpine.$data(root);
        return data != null && typeof data === 'object' ? data : null;
    } catch (_) {
        return null;
    }
}

/**
 * Sets the register alpine prop value.
 *
 * @param {*} key
 * @param {*} value
 * @param {*} rootId
 */
function setRegisterAlpineProp(key, value, rootId) {
    const data = getRegisterAlpineData(rootId);
    if (!data) return false;
    try {
        data[key] = value;
        return true;
    } catch (_) {
        return false;
    }
}

let allOffices = [];
let allDocTypes = [];
window.allDocTypes = allDocTypes;
let allOriginators = [];
let syllabiGroupCounter = 0;
let syllabiCurrentStep = 1;
let syllabiRowUidCounter = 0;
let allFaculties = [];
let relatedDocsCache = [];
let relatedDocsSelected = window.__existingRelatedDocs || [];
let relatedDocsSelectedPanelOpen = false;
let docNoDuplicate = false;
let revNoDuplicate = false;
let revisionRowUidCounter = 0;
let revSearchCache = {};
let revSearchTimers = {};
window.__isSyllabiMode = false;
window.__syllabiModeLabel = 'Syllabi';
window.__syllabiFaculty = window.__syllabiFaculty || {};

/**
 * Checks whether syllabi like sub type condition is met.
 *
 * @param {*} subTypeId
 */
function isSyllabiLikeSubType(subTypeId) {
    const t = (allDocTypes || []).find(d => String(d.doc_type_id) === String(subTypeId));
    return !!(t && t.is_syllabi_like);
}

/**
 * Types allows revision.
 *
 * @param {*} docTypeId
 * @param {*} subTypeId
 */
function typeAllowsRevision(docTypeId, subTypeId) {
    const sid = subTypeId ? String(subTypeId) : '';
    const tid = docTypeId ? String(docTypeId) : '';
    const row = (allDocTypes || []).find(d => String(d.doc_type_id) === (sid || tid));
    if (!row) return true;
    return !row.is_syllabi_like;
}

/**
 * Currents type allows revision.
 */
function currentTypeAllowsRevision() {
    const docTypeId = document.getElementById('docType')?.value;
    const subTypeId = document.getElementById('subType')?.value;
    return typeAllowsRevision(docTypeId, subTypeId);
}


const ALLOWED_EXTENSIONS = ['pdf'];
const MAX_FILE_SIZE_MB = {{ max(1, min(200, (int) (\App\Services\DcsGovernanceService::config()['pdf_max_mb'] ?? 25))) }};
const MAX_FILE_SIZE = MAX_FILE_SIZE_MB * 1024 * 1024;
const OCR_MAX_FILE_SIZE = 10 * 1024 * 1024;

// ══════════════════════════════════════════════
// SHARED HELPERS
// (previously duplicated across upload / time / office-search code)
// ══════════════════════════════════════════════

/** Validate a File against the allowed extension / size rules. */
function checkFile(file) {
    const name = String(file?.name || '');
    const ext = name.includes('.') ? name.split('.').pop().toLowerCase() : '';
    const mime = String(file?.type || '').toLowerCase();
    const isPdf = ALLOWED_EXTENSIONS.includes(ext) && (mime === '' || mime === 'application/pdf' || mime === 'application/x-pdf');
    if (!isPdf) {
        return { valid: false, ext: ext || 'unknown', reason: 'type' };
    }
    if (file.size > MAX_FILE_SIZE) {
        return { valid: false, ext, reason: 'size', sizeMB: (file.size / (1024 * 1024)).toFixed(1) };
    }
    return { valid: true, ext };
}

/**
 * Files type error message.
 *
 * @param {*} check
 * @param {*} file
 */
function fileTypeErrorMessage(check, file) {
    return check.reason === 'type'
        ? '"' + (file?.name || check.ext) + '" is not a valid PDF file. Only scanned PDF (.pdf) files are accepted.'
        : '"' + file.name + '" is ' + check.sizeMB + ' MB. Maximum allowed PDF size is ' + MAX_FILE_SIZE_MB + ' MB.';
}

/** Set a widget's icon to the pdf glyph for the given extension. */
function setFileIcon(icon, ext) {
    icon.className = 'fa-solid fa-file-pdf';
    icon.style.color = 'var(--reg-error)';
}

/**
 * Clears and resets file icon.
 *
 * @param {*} icon
 * @param {*} label
 * @param {*} originalText
 */
function clearFileIcon(icon, label, originalText) {
    icon.className = 'fa-solid fa-cloud-arrow-up';
    icon.style.color = '';
    label.textContent = originalText;
    label.style.color = '';
    label.style.fontWeight = '';
}

window.__timeSpentNonWorkingDates = @json(\App\Helpers\CalendarHelper::nonWorkingDatesForTimeSpent());
window.__timeSpentWorkWindow = @json(\App\Services\DcsWorkingHoursService::config());
window.__timeSpentNonWorkingDateSet = Object.create(null);
(window.__timeSpentNonWorkingDates || []).forEach(function (iso) {
    window.__timeSpentNonWorkingDateSet[iso] = true;
});
window.addEventListener("dcs-calendar-events-updated", function (ev) {
    var dates = (ev && ev.detail && Array.isArray(ev.detail.nonWorkingDates)) ? ev.detail.nonWorkingDates : null;
    if (!dates) return;
    window.__timeSpentNonWorkingDates = dates;
    window.__timeSpentNonWorkingDateSet = Object.create(null);
    dates.forEach(function (iso) {
        window.__timeSpentNonWorkingDateSet[iso] = true;
    });
    if (typeof window.calcMasterlistTimeSpent === "function") window.calcMasterlistTimeSpent();
    if (typeof window.calcRetrievalTimeSpent === "function") window.calcRetrievalTimeSpent();
});

function isoDateLocal(d) {
    return d.getFullYear() + "-" + String(d.getMonth() + 1).padStart(2, "0") + "-" + String(d.getDate()).padStart(2, "0");
}

function getWorkingWindowMeta() {
    const cfg = window.__timeSpentWorkWindow || {};
    const activeDays = Array.isArray(cfg.active_days) && cfg.active_days.length ? cfg.active_days.map(Number) : [1, 2, 3, 4, 5];
    const startParts = String(cfg.start || "08:00").split(":").map(Number);
    const endParts = String(cfg.end || "17:00").split(":").map(Number);
    const sh = Number.isFinite(startParts[0]) ? startParts[0] : 8;
    const sm = Number.isFinite(startParts[1]) ? startParts[1] : 0;
    const eh = Number.isFinite(endParts[0]) ? endParts[0] : 17;
    const em = Number.isFinite(endParts[1]) ? endParts[1] : 0;
    const dailyMinutes = (eh * 60 + em) - (sh * 60 + sm);
    return {
        activeDays,
        sh, sm, eh, em,
        useWindow: dailyMinutes > 0,
        dailyMinutes: dailyMinutes > 0 ? dailyMinutes : 1440,
    };
}

function isExcludedNonWorkingDay(day) {
    const meta = getWorkingWindowMeta();
    const isoDow = day.getDay() === 0 ? 7 : day.getDay();
    if (!meta.activeDays.includes(isoDow)) return true;
    return !!(window.__timeSpentNonWorkingDateSet && window.__timeSpentNonWorkingDateSet[isoDateLocal(day)]);
}

function workingMinutesBetween(start, end) {
    const meta = getWorkingWindowMeta();
    let total = 0;
    const startDay = new Date(start.getFullYear(), start.getMonth(), start.getDate());
    const endDay = new Date(end.getFullYear(), end.getMonth(), end.getDate());
    const cur = new Date(startDay);
    while (cur <= endDay) {
        if (!isExcludedNonWorkingDay(cur)) {
            const winStart = meta.useWindow
                ? new Date(cur.getFullYear(), cur.getMonth(), cur.getDate(), meta.sh, meta.sm, 0)
                : new Date(cur.getFullYear(), cur.getMonth(), cur.getDate(), 0, 0, 0);
            const winEnd = meta.useWindow
                ? new Date(cur.getFullYear(), cur.getMonth(), cur.getDate(), meta.eh, meta.em, 0)
                : new Date(cur.getFullYear(), cur.getMonth(), cur.getDate() + 1, 0, 0, 0);
            const from = start > winStart ? start : winStart;
            const to = end < winEnd ? end : winEnd;
            if (to > from) {
                total += Math.floor((to - from) / 60000);
            }
        }
        cur.setDate(cur.getDate() + 1);
    }
    if (total === 0 && startDay.getTime() === endDay.getTime() && end > start) {
        total = Math.floor((end - start) / 60000);
    }
    return Math.max(0, total);
}

/** Compute a start→end working-hours duration in minutes; null = incomplete inputs, {invalid:true} = end before start. */
function computeDuration(startDate, startTime, endDate, endTime) {
    if (!startDate || !startTime || !endDate || !endTime) return null;
    const start = new Date(startDate + "T" + startTime);
    const end = new Date(endDate + "T" + endTime);
    const diffMs = end - start;
    if (diffMs < 0) return { invalid: true };
    return { invalid: false, totalMinutes: workingMinutesBetween(start, end) };
}

/**
 * Formats duration using configured working-day length (e.g. 9h = 1 working day).
 *
 * @param {*} totalMinutes
 */
function formatDuration(totalMinutes) {
    const dayMins = getWorkingWindowMeta().dailyMinutes || 540;
    const days = Math.floor(totalMinutes / dayMins);
    const rem = totalMinutes % dayMins;
    const hours = Math.floor(rem / 60);
    const minutes = rem % 60;
    if (days > 0) return days + "d " + hours + "hr " + minutes + "min";
    if (hours > 0) return hours + "hr " + minutes + "min";
    return minutes + " min";
}

/**
 * Offices matches query.
 *
 * @param {*} o
 * @param {*} q
 */
function officeMatchesQuery(o, q) {
    const needle = (q || '').trim().toLowerCase();
    if (!needle) return false;
    const name = (o.office_name || o[o.labelKey] || '').toLowerCase();
    const code = (o.office_code || '').toLowerCase();
    const label = (o.originator_name || '').toLowerCase();
    return name.includes(needle) || code.includes(needle) || label.includes(needle);
}

/**
 * Retrieves and returns office by label or code.
 *
 * @param {*} part
 * @param {*} list
 */
function findOfficeByLabelOrCode(part, list) {
    const n = String(part ?? '').trim().toLowerCase();
    if (!n) return null;
    const haystack = list || allOffices;
    return haystack.find(o =>
        (o.office_name || '').toLowerCase() === n ||
        (o.office_code || '').toLowerCase() === n ||
        String(o.office_id ?? o.id ?? '') === n
    ) || null;
}

/**
 * Filters offices.
 *
 * @param {*} query
 */
function filterOffices(query) {
    const q = query.trim().toLowerCase();
    if (q.length < 1) return [];
    return allOffices.filter(o => officeMatchesQuery(o, q));
}

/**
 * Empties office row html.
 *
 * @param {*} bodyId
 */
function emptyOfficeRowHTML(bodyId) {
    const cols = bodyId === 'retrievalBody' ? 4 : (bodyId === 'distBody' ? 4 : 3);
    return '<tr class="reg-empty-row">' +
                '<td colspan="' + cols + '">' +
                    '<div class="reg-empty-state">' +
                        '<i class="fa-solid fa-building-circle-xmark"></i>' +
                        '<span>No offices added yet</span>' +
                    '</div>' +
                '</td>' +
            '</tr>';
}

/**
 * Pad2s action.
 *
 * @param {*} n
 */
function pad2(n) {
    return String(n).padStart(2, '0');
}

/**
 * Locals date value.
 */
function localDateValue() {
    const d = new Date();
    return d.getFullYear() + '-' + pad2(d.getMonth() + 1) + '-' + pad2(d.getDate());
}

/**
 * Locals time value.
 */
function localTimeValue() {
    const d = new Date();
    return pad2(d.getHours()) + ':' + pad2(d.getMinutes());
}

/**
 * Retrievals when cell html.
 *
 * @param {*} dateVal
 * @param {*} timeVal
 * @param {*} visible
 */
function retrievalWhenCellHTML(dateVal, timeVal, visible) {
    const display = visible ? '' : ' style="display:none"';
    return '<td class="reg-ret-when"><div class="reg-ret-when-fields"' + display + '>' +
        '<input type="date" name="retrievalOfficeDate[]" value="' + String(dateVal || '').replace(/"/g, '') + '">' +
        '<input type="time" name="retrievalOfficeTime[]" value="' + String(timeVal || '').replace(/"/g, '') + '">' +
        '</div></td>';
}

/**
 * Renders and synchronizes retrieval when fields in the DOM.
 *
 * @param {*} tr
 * @param {*} isRetrieved
 */
function syncRetrievalWhenFields(tr, isRetrieved) {
    const wrap = tr?.querySelector('.reg-ret-when-fields');
    if (!wrap) return;
    wrap.style.display = isRetrieved ? '' : 'none';
    if (!isRetrieved) return;
    const dateInp = wrap.querySelector('input[name="retrievalOfficeDate[]"]');
    const timeInp = wrap.querySelector('input[name="retrievalOfficeTime[]"]');
    if (dateInp && !dateInp.value) dateInp.value = localDateValue();
    if (timeInp && !timeInp.value) timeInp.value = localTimeValue();
}

/**
 * Retrievals status select html.
 *
 * @param {*} status
 */
function retrievalStatusSelectHTML(status) {
    const value = status === 'retrieved' ? 'retrieved' : 'pending';
    return '<select name="retrievalStatus[]" class="reg-retrieval-status" onchange="handleRetrievalStatusChange(this)">' +
        '<option value="pending"' + (value === 'pending' ? ' selected' : '') + '>Pending</option>' +
        '<option value="retrieved"' + (value === 'retrieved' ? ' selected' : '') + '>Retrieved</option>' +
    '</select>';
}

/**
 * Dists body has office.
 *
 * @param {*} officeId
 */
function distBodyHasOffice(officeId) {
    const tbody = document.getElementById('distBody');
    if (!tbody) return false;
    return [...tbody.querySelectorAll('input[type="hidden"][name="distOffice[]"]')]
        .some(inp => String(inp.value) === String(officeId));
}

/**
 * Adds retrieved office to distribution.
 *
 * @param {*} officeId
 * @param {*} officeName
 * @param {*} copies
 */
function addRetrievedOfficeToDistribution(officeId, officeName, copies) {
    if (distBodyHasOffice(officeId)) return;
    seedOfficeRow('distBody', 'totalDistCopies', officeId, officeName, copies);
    const tbody = document.getElementById('distBody');
    const inp = [...tbody.querySelectorAll('input[type="hidden"][name="distOffice[]"]')]
        .find(i => String(i.value) === String(officeId));
    if (inp?.closest('tr')) {
        inp.closest('tr').dataset.fromRetrieval = '1';
    }
    updateTotal('totalDistCopies', 'distBody');
    if (typeof syncDistClusterChipState === 'function') syncDistClusterChipState();
}

/**
 * Removes specified retrieved office from distribution.
 *
 * @param {*} officeId
 */
function removeRetrievedOfficeFromDistribution(officeId) {
    const tbody = document.getElementById('distBody');
    if (!tbody) return;
    for (const inp of tbody.querySelectorAll('input[type="hidden"][name="distOffice[]"]')) {
        const tr = inp.closest('tr');
        if (String(inp.value) === String(officeId) && tr?.dataset.fromRetrieval === '1') {
            tr.remove();
            break;
        }
    }
    updateTotal('totalDistCopies', 'distBody');
    if (tbody.querySelectorAll('tr.reg-office-added').length === 0) {
        tbody.innerHTML = emptyOfficeRowHTML('distBody');
    }
    if (typeof syncDistClusterChipState === 'function') syncDistClusterChipState();
}

/**
 * Checks whether office in retrieved hidden condition is met.
 *
 * @param {*} officeId
 */
function isOfficeInRetrievedHidden(officeId) {
    const hidden = document.getElementById('retrievalRetrievedHidden');
    if (!hidden) return false;
    return [...hidden.querySelectorAll('input[name="retrievalOffice[]"]')]
        .some(inp => String(inp.value) === String(officeId));
}

/**
 * Removes specified office from retrieved hidden.
 *
 * @param {*} officeId
 */
function removeOfficeFromRetrievedHidden(officeId) {
    const hidden = document.getElementById('retrievalRetrievedHidden');
    if (!hidden) return 1;
    let copies = 1;
    for (const inp of hidden.querySelectorAll('input[name="retrievalOffice[]"]')) {
        if (String(inp.value) !== String(officeId)) continue;
        const row = inp.closest('tr');
        const copiesInp = row?.querySelector('input[name="retrievalCopies[]"]');
        copies = parseInt(copiesInp?.value, 10) || 1;
        row?.remove();
        break;
    }
    return copies;
}

/** Undo Mark-as-Retrieved: drop hidden retrieved row and show office as Pending again. */
function restoreOfficeToRetrievalPending(officeId, officeName, copies) {
    if (!officeId) return;
    const hiddenCopies = removeOfficeFromRetrievedHidden(officeId);
    const useCopies = parseInt(copies, 10) || hiddenCopies || 1;
    const tbody = document.getElementById('retrievalBody');
    if (!tbody) return;

    const already = [...tbody.querySelectorAll('input[type="hidden"][name="retrievalOffice[]"]')]
        .some(inp => String(inp.value) === String(officeId));
    if (!already) {
        const emptyRow = tbody.querySelector('.reg-empty-row');
        if (emptyRow) emptyRow.remove();
        const tr = document.createElement('tr');
        tr.className = 'reg-office-added';
        tr.innerHTML =
            '<td><input type="hidden" name="retrievalOffice[]" value="' + String(officeId).replace(/"/g, '') + '">' +
            '<div class="reg-office-name"><div class="reg-office-icon"><i class="fa-solid fa-building"></i></div>' +
            '<span class="reg-office-text">' + escapeHtml(officeName || 'Office') + '</span></div></td>' +
            '<td class="reg-ret-status">' + retrievalStatusSelectHTML('pending') + '</td>' +
            retrievalWhenCellHTML('', '', false) +
            '<td style="text-align:center;"><input type="number" name="retrievalCopies[]" value="' + useCopies +
            '" min="1" oninput="updateTotal(\'totalRetrievalCopies\', \'retrievalBody\')"></td>';
        tbody.appendChild(tr);
    }
    updateTotal('totalRetrievalCopies', 'retrievalBody');
    const retSection = document.getElementById('section-4');
    if (retSection && typeof isRevisedMode === 'function' && isRevisedMode() && !(typeof isRecurringMode === 'function' && isRecurringMode())) {
        retSection.style.display = 'block';
    }
}

/**
 * Maybes restore dist office to retrieval.
 *
 * @param {*} tr
 */
function maybeRestoreDistOfficeToRetrieval(tr) {
    if (!tr) return;
    const officeId = tr.querySelector('input[type="hidden"][name="distOffice[]"]')?.value;
    if (!officeId) return;
    const fromRetrieval = tr.dataset.fromRetrieval === '1' || isOfficeInRetrievedHidden(officeId);
    if (!fromRetrieval) return;
    const officeName = tr.querySelector('.reg-office-text')?.textContent?.trim() || 'Office';
    const copies = tr.querySelector('input[type="number"][name="distCopies[]"]')?.value || 1;

    // Prefer flipping the visible Retrieval row back to Pending (office stays listed).
    const retTbody = document.getElementById('retrievalBody');
    const existingInp = [...(retTbody?.querySelectorAll('input[type="hidden"][name="retrievalOffice[]"]') || [])]
        .find(inp => String(inp.value) === String(officeId));
    if (existingInp) {
        const row = existingInp.closest('tr');
        const select = row?.querySelector('.reg-retrieval-status');
        if (select) select.value = 'pending';
        removeOfficeFromRetrievedHidden(officeId);
        return;
    }
    restoreOfficeToRetrievalPending(officeId, officeName, copies);
}

/**
 * Handles retrieval status change event or response.
 *
 * @param {*} select
 */
window.handleRetrievalStatusChange = function (select) {
    const tr = select?.closest('tr');
    if (!tr) return;
    const officeId = tr.querySelector('input[type="hidden"][name="retrievalOffice[]"]')?.value;
    const officeName = tr.querySelector('.reg-office-text')?.textContent?.trim() || 'Office';
    const copies = tr.querySelector('input[type="number"][name="retrievalCopies[]"]')?.value || 1;
    if (select.value === 'retrieved') {
        addRetrievedOfficeToDistribution(officeId, officeName, copies);
        syncRetrievalWhenFields(tr, true);
        // Keep the office visible in Retrieval with status Retrieved.
        const distSection = document.getElementById('section-5');
        if (distSection) distSection.style.display = 'block';
    } else {
        removeRetrievedOfficeFromDistribution(officeId);
        syncRetrievalWhenFields(tr, false);
    }
};

/**
 * Moves retrieval row to hidden.
 *
 * @param {*} tr
 * @param {*} officeId
 * @param {*} copies
 */
function moveRetrievalRowToHidden(tr, officeId, copies) {
    const hiddenBody = document.getElementById('retrievalRetrievedHidden')
        || ensureRetrievalHiddenBody();
    if (!hiddenBody) {
        tr.remove();
        return;
    }
    const existing = [...hiddenBody.querySelectorAll('input[name="retrievalOffice[]"]')]
        .find(inp => String(inp.value) === String(officeId));
    if (!existing) {
        const dateVal = tr.querySelector('input[name="retrievalOfficeDate[]"]')?.value || '';
        const timeVal = tr.querySelector('input[name="retrievalOfficeTime[]"]')?.value || '';
        const row = document.createElement('tr');
        row.innerHTML = '<td>' +
            '<input type="hidden" name="retrievalOffice[]" value="' + String(officeId).replace(/"/g, '') + '">' +
            '<input type="hidden" name="retrievalStatus[]" value="retrieved">' +
            '<input type="hidden" name="retrievalCopies[]" value="' + String(copies).replace(/"/g, '') + '">' +
            '<input type="hidden" name="retrievalOfficeDate[]" value="' + String(dateVal).replace(/"/g, '') + '">' +
            '<input type="hidden" name="retrievalOfficeTime[]" value="' + String(timeVal).replace(/"/g, '') + '">' +
            '</td>';
        hiddenBody.appendChild(row);
    }
    const tbody = tr.closest('tbody');
    tr.remove();
    if (tbody && tbody.querySelectorAll('tr.reg-office-added').length === 0) {
        tbody.innerHTML = emptyOfficeRowHTML('retrievalBody');
    }
    updateTotal('totalRetrievalCopies', 'retrievalBody');
}

/**
 * Ensures retrieval hidden body.
 */
function ensureRetrievalHiddenBody() {
    let hidden = document.getElementById('retrievalRetrievedHidden');
    if (hidden) return hidden;
    const table = document.querySelector('#retrievalBody')?.closest('table');
    if (!table) return null;
    hidden = document.createElement('tbody');
    hidden.id = 'retrievalRetrievedHidden';
    hidden.style.display = 'none';
    hidden.setAttribute('aria-hidden', 'true');
    table.appendChild(hidden);
    return hidden;
}

/**
 * Seed retrieval office row.
 *
 * @param {*} tbodyId
 * @param {*} totalId
 * @param {*} officeId
 * @param {*} officeName
 * @param {*} copies
 * @param {*} status
 * @param {*} options
 */
function seedRetrievalOfficeRow(tbodyId, totalId, officeId, officeName, copies, status, options = {}) {
    const tbody = document.getElementById(tbodyId);
    if (!tbody) return;

    const emptyRow = tbody.querySelector('.reg-empty-row');
    if (emptyRow) emptyRow.remove();

    const existing = [...tbody.querySelectorAll('input[type="hidden"][name="retrievalOffice[]"]')]
        .find(inp => String(inp.value) === String(officeId));
    if (existing) return;

    const keepInRetrieval = !!options.keepInRetrieval;
    const tr = document.createElement('tr');
    tr.className = 'reg-office-added';
    if (keepInRetrieval) tr.dataset.fromPriorRetrieval = '1';
    tr.innerHTML = `
        <td>
            <input type="hidden" name="retrievalOffice[]" value="${officeId}">
            <div class="reg-office-name">
                <div class="reg-office-icon"><i class="fa-solid fa-building"></i></div>
                <span class="reg-office-text">${escapeHtml(officeName)}</span>
            </div>
        </td>
        <td class="reg-ret-status">${retrievalStatusSelectHTML(status || 'pending')}</td>
        ${retrievalWhenCellHTML(options.retrievalDate || '', options.retrievalTime || '', (status || 'pending') === 'retrieved')}
        <td style="text-align: center;">
            <input type="number" name="retrievalCopies[]" value="${copies}" min="1" oninput="updateTotal('${totalId}', '${tbodyId}')">
        </td>
    `;
    tbody.appendChild(tr);
    if (typeof refreshOfficeSeeMore === 'function') refreshOfficeSeeMore(tbodyId);
    if ((status || 'pending') === 'retrieved') {
        addRetrievedOfficeToDistribution(officeId, officeName, copies);
        // Retrieved offices stay visible in Retrieval.
    } else {
        removeRetrievedOfficeFromDistribution(officeId);
    }
}

/**
 * Filters items.
 *
 * @param {*} list
 * @param {*} labelKey
 * @param {*} query
 */
function filterItems(list, labelKey, query) {
    const q = query.trim().toLowerCase();
    if (q.length < 1) return [];
    return list.filter(o => {
        if ((o[labelKey] || '').toLowerCase().includes(q)) return true;
        if ((o.office_code || '').toLowerCase().includes(q)) return true;
        return false;
    });
}

/**
 * Seed office row.
 *
 * @param {*} tbodyId
 * @param {*} totalId
 * @param {*} officeId
 * @param {*} officeName
 * @param {*} copies
 */
function seedOfficeRow(tbodyId, totalId, officeId, officeName, copies) {
    if (tbodyId === 'distBody' && typeof isDistOfficesLockedFromDrf === 'function' && isDistOfficesLockedFromDrf()) {
        return;
    }
    if (tbodyId === 'retrievalBody') {
        seedRetrievalOfficeRow(tbodyId, totalId, officeId, officeName, copies, 'pending');
        return;
    }
    const tbody = document.getElementById(tbodyId);
    if (!tbody) return;

    const officeNameAttr = "distOffice[]";
    const copiesNameAttr = "distCopies[]";

    const emptyRow = tbody.querySelector(".reg-empty-row");
    if (emptyRow) emptyRow.remove();

    const existing = [...tbody.querySelectorAll('input[type="hidden"]')]
        .find(inp => inp.value == officeId);
    if (existing) return;

    const tr = document.createElement("tr");
    tr.className = "reg-office-added";
    tr.draggable = true;
    if (typeof buildDistOfficeRowHTML === 'function') {
        tr.innerHTML = buildDistOfficeRowHTML(officeId, officeName, copies, totalId);
    } else {
        tr.innerHTML = `
        <td class="reg-dist-check-cell">
            <input type="checkbox" class="dist-office-check" onchange="onDistOfficeCheckChange()" title="Select to reorder">
        </td>
        <td>
            <input type="hidden" name="${officeNameAttr}" value="${officeId}">
            <div class="reg-office-name">
                <span class="reg-dist-drag-handle" title="Drag to reorder"><i class="fa-solid fa-grip-vertical"></i></span>
                <div class="reg-office-icon"><i class="fa-solid fa-building"></i></div>
                <span class="reg-office-text">${escapeHtml(officeName)}</span>
            </div>
        </td>
        <td style="text-align: center;">
            <input type="number" name="${copiesNameAttr}" value="${copies}" min="1" oninput="updateTotal('${totalId}', '${tbodyId}')">
        </td>
        <td>
            <button type="button" class="btn-remove" onclick="removeOffice(this, '${totalId}', '${tbodyId}')">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </td>
    `;
    }
    tbody.appendChild(tr);
}

/** Returns true if the given office table has no real rows yet (only the empty placeholder). */
function tableIsEmpty(tbodyId) {
    const tbody = document.getElementById(tbodyId);
    if (!tbody) return true;
    return tbody.querySelectorAll('input[type="hidden"]').length === 0;
}

// ══════════════════════════════════════════════
// DOM READY — single consolidated handler
// ══════════════════════════════════════════════
document.addEventListener("DOMContentLoaded", async function () {
    // ── Fetch dropdown data ──
    try {
        const catalog = window.__registerCatalog || {};
        const offices = catalog.offices || [];
        const docTypes = catalog.docTypes || [];
        const versionTypes = catalog.versionTypes || [];
        const approvalBodies = catalog.approvalBodies || [];
        const originators = catalog.originators || [];

        allOffices = Array.isArray(offices) ? offices : [];
        allDocTypes = Array.isArray(docTypes) ? docTypes : [];
        window.allDocTypes = allDocTypes;
        allOriginators = Array.isArray(originators) ? originators : [];
        allFaculties = [];
        renderDistClusterChips();
        bindDistBodyDrag();
        window.DCSScanNamePreview?.update();

        const versionSelect = document.getElementById("versionType");
        versionTypes.forEach(v => versionSelect.add(new Option(v.version_name, v.version_id)));
        const urlType = new URLSearchParams(location.search).get('type');
        // Only pre-select when the URL explicitly asks (?type=new|revised).
        // Normal Register visits leave Version Type blank so the user picks first.
        if (versionSelect && urlType === 'revised') {
            const match = [...versionSelect.options].find(o => /revis/i.test(o.text));
            if (match && match.value) {
                versionSelect.value = match.value;
                versionSelect.dataset.lastValid = match.value;
            }
            const modeEl = document.getElementById('registrationMode');
            if (modeEl) modeEl.value = 'revised';
        } else if (versionSelect && urlType === 'recurring') {
            const match = [...versionSelect.options].find(o => /recur/i.test(o.text));
            if (match && match.value) {
                versionSelect.value = match.value;
                versionSelect.dataset.lastValid = match.value;
            }
            const modeEl = document.getElementById('registrationMode');
            if (modeEl) modeEl.value = 'recurring';
        } else if (versionSelect && urlType === 'new') {
            const match = [...versionSelect.options].find(o => /new/i.test(o.text) && !/revis/i.test(o.text));
            if (match && match.value) {
                versionSelect.value = match.value;
                versionSelect.dataset.lastValid = match.value;
            }
            const modeEl = document.getElementById('registrationMode');
            if (modeEl) modeEl.value = 'new';
        } else if (versionSelect) {
            versionSelect.value = '';
            versionSelect.dataset.lastValid = '';
            const modeEl = document.getElementById('registrationMode');
            if (modeEl) modeEl.value = 'new';
        }

        // Quick actions / intake land with a known mode — Version Type stays locked.
        if (versionSelect?.value && (urlType === 'new' || urlType === 'revised' || urlType === 'recurring')) {
            if (typeof lockVersionTypeSelect === 'function') {
                lockVersionTypeSelect();
            } else {
                versionSelect.disabled = true;
                versionSelect.setAttribute('disabled', 'disabled');
                versionSelect.classList.add('reg-identity-locked');
                window.__versionTypeLocked = true;
            }
        }

        // Quick actions land with ?type= set — unlock Document Type right away so it
        // isn't stuck disabled if later init work throws or Livewire remorphs the DOM.
        if (versionSelect?.value) {
            const earlyDocType = document.getElementById('docType');
            if (earlyDocType) {
                earlyDocType.disabled = false;
                earlyDocType.removeAttribute('disabled');
            }
        }

        const docTypeSelect = document.getElementById("docType");
        docTypes.filter(d => !d.parent_id).forEach(d => {
            docTypeSelect.add(new Option(d.doc_type_name, d.doc_type_id));
        });

        const approvalSelect = document.getElementById("approvalBody");
        if (approvalSelect) approvalBodies.forEach(a => approvalSelect.add(new Option(a.approval_name, a.approval_body_id)));

    } catch (err) {
        console.error("Failed to load data:", err);
    }

    initSelectProtection();
    initFileInputs();
    initKeywordsWidget();

    // ── Wire search/autofill on the initial DCN revision row ──
    const initialRevisionRow = document.querySelector('#revisionTableBody tr:not(.reg-rev-empty-row)');
    if (initialRevisionRow) bindRevisionRowSearch(initialRevisionRow);

    // ── Lock revision field for new registrations ──
    const revField = document.getElementById('masterlistRevisionNo');
    if (revField) {
        revField.addEventListener('input', function () {
            if (typeof isRecurringMode === 'function' && isRecurringMode()) {
                this.value = this.dataset.recurRev ?? this.value;
                this.dataset.userEdited = '';
                return;
            }
            this.dataset.userEdited = 'true';
            scheduleRevNoCheck();
        });
        revField.addEventListener('change', scheduleRevNoCheck);
        revField.addEventListener('blur', scheduleRevNoCheck);
    }

    // ── Document No. live lookup (both modes) ──
    initDocNoLookup(revField);
    initRevNoLookup();
    wireSyllabiMasterlistSync();
    wireApprovalDeadlineSync();
    wireDeadlineNotApplicable();
    wireCompareRevisionButton();

    // ── Apply initial version mode (including /register?type=revised or ?type=new) ──
    const versionSelectEl = document.getElementById('versionType');
    if (versionSelectEl?.value) {
        handleVersionChange();
    } else {
        applyRevisionMode();
    }

    // Livewire/Volt can restore server HTML after the first JS pass — Document Type
    // enabled but checklist chips wiped. Re-apply version unlock + checklists.
    const reassertUrlVersionUnlock = () => {
        if (window.__officeIntakeIdentityLocked) {
            lockOfficeIntakeRegistrationIdentity();
            return;
        }
        if (window.__officeIntakeDocTypeLocked) {
            lockOfficeIntakeDocTypeIdentity();
            return;
        }
        if (window.__recurIdentityLocked) {
            lockRecurRegistrationIdentity();
            return;
        }
        if (window.__reviseIdentityLocked) {
            lockReviseRegistrationIdentity();
            return;
        }
        if (window.__versionTypeLocked) {
            lockVersionTypeSelect();
        }
        const urlType = new URLSearchParams(location.search).get('type');
        if (urlType !== 'new' && urlType !== 'revised' && urlType !== 'recurring') return;

        const vs = document.getElementById('versionType');
        const dt = document.getElementById('docType');
        if (!vs?.value || !dt) return;

        lockVersionTypeSelect();

        if (dt.disabled) {
            dt.disabled = false;
            dt.removeAttribute('disabled');
        }

        const box = document.getElementById('dynamicCheckboxes');
        const hasChecks = !!box?.querySelector('input[name="checklists[]"]');
        if (hasChecks) return;

        const savedDocType = dt.value;
        const subTypeEl = document.getElementById('subType');
        const savedSubType = subTypeEl?.value || '';

        handleVersionChange();

        if (savedDocType) {
            dt.value = savedDocType;
            dt.dataset.lastValid = savedDocType;
            dt.disabled = false;
            dt.removeAttribute('disabled');
            handleDocTypeChange();
            if (savedSubType && subTypeEl) {
                subTypeEl.value = savedSubType;
                subTypeEl.dataset.lastValid = savedSubType;
                subTypeEl.disabled = false;
                subTypeEl.removeAttribute('disabled');
                validateChecklistState();
            }
        }
    };
    requestAnimationFrame(() => {
        reassertUrlVersionUnlock();
        setTimeout(reassertUrlVersionUnlock, 0);
        setTimeout(reassertUrlVersionUnlock, 100);
    });
    document.addEventListener('livewire:initialized', reassertUrlVersionUnlock, { once: true });
    document.addEventListener('livewire:navigated', reassertUrlVersionUnlock);

    // ── Auto-copy DRF title to Masterlist title ──
    const drfTitle = document.getElementById('drfTitle');
    const mlTitle = document.getElementById('masterlistDocTitle');
    if (drfTitle && mlTitle) {
        drfTitle.addEventListener('input', () => { mlTitle.value = drfTitle.value; });
        mlTitle.addEventListener('input', () => { drfTitle.value = mlTitle.value; });
    }

    createSourceUnitWidget({
        key: 'drf',
        widgetId: 'drfSourceUnitWidget',
        inputId: 'drfSourceUnitSearch',
        arrowId: 'drfSourceArrowBtn',
        resultsId: 'drfSourceResults',
        chipsId: 'drfSourceInlineChips',
        summaryId: 'drfSourceSummary',
        allowFreeText: false,
        officeFieldName: 'drfSourceUnit[]',
        nameFieldName: null,
        initial: []
    });

    createSourceUnitWidget({
        key: 'dcn',
        widgetId: 'dcnSourceUnitWidget',
        inputId: 'dcnSourceUnitSearch',
        arrowId: 'dcnSourceArrowBtn',
        resultsId: 'dcnSourceResults',
        chipsId: 'dcnSourceInlineChips',
        allowFreeText: false,
        officeFieldName: 'dcnSourceUnit[]',
        nameFieldName: null,
        initial: []
    });

    createSourceUnitWidget({
        key: 'masterlist',
        widgetId: 'masterlistSourceWidget',
        inputId: 'masterlistSourceSearch',
        arrowId: 'masterlistSourceArrowBtn',
        resultsId: 'masterlistSourceSuggestions',
        chipsId: 'masterlistSourceInlineChips',
        summaryId: 'masterlistSourceSummary',
            allowFreeText: false,
            officeFieldName: 'masterlistOfficeIds[]',
            nameFieldName: 'masterlistOriginatorNames[]',
        initial: []
    });

    createSourceUnitWidget({
        key: 'masterlistOriginator',
        widgetId: 'masterlistOriginatorWidget',
        inputId: 'masterlistOriginatorSearch',
        arrowId: 'masterlistOriginatorArrowBtn',
        resultsId: 'masterlistOriginatorResults',
        chipsId: 'masterlistOriginatorInlineChips',
        summaryId: 'masterlistOriginatorSummary',
            allowFreeText: true,
            fieldName: 'masterlistOriginator',
        dataListGetter: () => allOriginators,
        idKey: 'originator_id',
        labelKey: 'originator_name',
        itemLabelPlural: 'originators',
        overlayTitle: 'Originator',
        initial: []
    });

    // Office intake → Register handoff (?intake=drf|dcn&intake_id=…).
    // Only this registration page may carry the pending form. A later,
    // unrelated document must not inherit it and notify that office.
    try {
        const intakeParams = new URLSearchParams(location.search);
        const urlIntake = (intakeParams.get('intake') || '').toLowerCase();
        const urlId = intakeParams.get('intake_id') || '';
        if ((urlIntake === 'drf' || urlIntake === 'dcn') && urlId) {
            const pending = JSON.parse(sessionStorage.getItem('dcs_office_intake_pending') || 'null');
            if (pending?.type === urlIntake && String(pending?.id) === String(urlId)) {
                const typeEl = document.getElementById('officeIntakeType');
                const idEl = document.getElementById('officeIntakeId');
                if (typeEl && !typeEl.value) typeEl.value = pending.type;
                if (idEl && !idEl.value) idEl.value = String(pending.id);
            }
        }
    } catch (_) { /* ignore */ }

    setTimeout(() => {
        if (typeof applyOfficeIntakePrefillFromUrl === 'function') {
            applyOfficeIntakePrefillFromUrl();
        }
        if (typeof applyInventoryRevisePrefillFromUrl === 'function') {
            applyInventoryRevisePrefillFromUrl();
        }
        if (typeof applyInventoryRecurPrefillFromUrl === 'function') {
            applyInventoryRecurPrefillFromUrl();
        }
    }, 120);
});

/**
 * Prefill Revised registration from Inventory (?type=revised&from_id=&from_doc_no=&doc_type_id=&sub_type_id=).
 */
async function applyInventoryRevisePrefillFromUrl() {
    const params = new URLSearchParams(location.search);
    if ((params.get('type') || '').toLowerCase() !== 'revised') {
        return;
    }
    const fromId = params.get('from_id');
    const fromDocNo = (params.get('from_doc_no') || '').trim();
    const docTypeId = params.get('doc_type_id');
    const subTypeId = params.get('sub_type_id');
    if (!fromId && !fromDocNo) {
        return;
    }
    if (window.__inventoryRevisePrefillApplied) {
        return;
    }
    window.__inventoryRevisePrefillApplied = true;
    window.__inventoryRevisePrefill = true;
    window.__reviseIdentityLocked = true;

    try {
        const dt = document.getElementById('docType');
        if (dt && docTypeId) {
            dt.disabled = false;
            dt.removeAttribute('disabled');
            const opt = [...dt.options].find((o) => String(o.value) === String(docTypeId));
            if (opt) {
                dt.value = String(docTypeId);
                dt.dataset.lastValid = String(docTypeId);
                if (typeof handleDocTypeChange === 'function') {
                    handleDocTypeChange();
                }
            }
        }

        const st = document.getElementById('subType');
        if (st && subTypeId) {
            st.disabled = false;
            st.removeAttribute('disabled');
            const opt = [...st.options].find((o) => String(o.value) === String(subTypeId));
            if (opt) {
                st.value = String(subTypeId);
                st.dataset.lastValid = String(subTypeId);
                st.dispatchEvent(new Event('change', { bubbles: true }));
                if (typeof validateChecklistState === 'function') {
                    validateChecklistState();
                }
            }
        }

        if (typeof officeIntakeCheckChecklist === 'function') {
            officeIntakeCheckChecklist(2);
        }

        let row = null;
        for (let i = 0; i < 25; i++) {
            row = document.querySelector('#revisionTableBody tr:not(.reg-rev-empty-row)') || createEditableRevisionRow(document.getElementById('revisionTableBody'));
            if (row) {
                break;
            }
            await new Promise((resolve) => setTimeout(resolve, 80));
        }
        lockReviseRegistrationIdentity();
        if (!row) {
            return;
        }
        if (typeof bindRevisionRowSearch === 'function') {
            bindRevisionRowSearch(row);
        }

        const doc = {
            request_id: fromId ? Number(fromId) : null,
            doc_no: fromDocNo,
        };
        if (typeof applyRevisionDocumentPick === 'function') {
            await applyRevisionDocumentPick(row, doc);
        }
        lockReviseRegistrationIdentity();
    } catch (err) {
        console.warn('Inventory revise prefill failed:', err);
        window.__inventoryRevisePrefillApplied = false;
    }
}

/**
 * Applies inventory recur prefill from url.
 */
async function applyInventoryRecurPrefillFromUrl() {
    const params = new URLSearchParams(location.search);
    if ((params.get('type') || '').toLowerCase() !== 'recurring') {
        return;
    }
    const fromId = params.get('from_id');
    const fromDocNo = (params.get('from_doc_no') || '').trim();
    const docTypeId = params.get('doc_type_id');
    const subTypeId = params.get('sub_type_id');
    if (!fromId && !fromDocNo) {
        return;
    }
    if (window.__inventoryRecurPrefillApplied) {
        return;
    }
    window.__inventoryRecurPrefillApplied = true;

    try {
        const dt = document.getElementById('docType');
        if (dt && docTypeId) {
            dt.disabled = false;
            dt.removeAttribute('disabled');
            const opt = [...dt.options].find((o) => String(o.value) === String(docTypeId));
            if (opt) {
                dt.value = String(docTypeId);
                dt.dataset.lastValid = String(docTypeId);
                if (typeof handleDocTypeChange === 'function') handleDocTypeChange();
            }
        }
        const st = document.getElementById('subType');
        if (st && subTypeId) {
            st.disabled = false;
            st.removeAttribute('disabled');
            const opt = [...st.options].find((o) => String(o.value) === String(subTypeId));
            if (opt) {
                st.value = String(subTypeId);
                st.dataset.lastValid = String(subTypeId);
                if (typeof validateChecklistState === 'function') validateChecklistState();
            }
        } else if (typeof unlockChecklist === 'function') {
            unlockChecklist();
        }
        window.__recurFromDatabase = true;
        if (typeof syncRecurFinder === 'function') syncRecurFinder();
        if (typeof setSupersedeLoading === 'function') setSupersedeLoading(true);

        let picked = {
            request_id: fromId ? Number(fromId) : null,
            doc_no: fromDocNo,
        };
        const familyPromise = fromId && typeof loadSupersedeFamily === 'function'
            ? loadSupersedeFamily(picked)
            : Promise.resolve([]);
        const [rows] = await Promise.all([familyPromise]);
        const match = (rows || []).find((row) => String(row.request_id) === String(fromId)) || (rows || [])[0];
        if (match) picked = match;
        const revRow = document.querySelector('#revisionTableBody tr input[name="documentNo[]"]');
        if (revRow) revRow.value = picked.doc_no || fromDocNo;
        const fromInput = document.getElementById('revisedFromDocNo');
        if (fromInput) fromInput.value = picked.doc_no || fromDocNo;
        const idInput = document.getElementById('supersedeMasterlistId');
        if (idInput) idInput.value = picked.masterlist_id ? String(picked.masterlist_id) : '';
        if (typeof fillSupersedeFinder === 'function') fillSupersedeFinder(picked);
        if (typeof applyRecurPickToMasterlist === 'function') {
            await applyRecurPickToMasterlist(picked);
        }
        if (typeof showSupersedeDocumentHistory === 'function') {
            await showSupersedeDocumentHistory(picked, { revisions: rows && rows.length ? rows : [picked] });
        }
        if (typeof lockSupersedeFinderInputs === 'function') lockSupersedeFinderInputs(true);
        if (typeof unlockChecklist === 'function') unlockChecklist();
        lockRecurRegistrationIdentity();
    } catch (err) {
        console.warn('Inventory recur prefill failed:', err);
        window.__inventoryRecurPrefillApplied = false;
    } finally {
        if (typeof setSupersedeLoading === 'function') setSupersedeLoading(false);
    }
}

/**
 * Locks revise registration identity.
 */
function lockReviseRegistrationIdentity() {
    window.__reviseIdentityLocked = true;
    window.__versionTypeLocked = true;
    const versionEl = document.getElementById('versionType');
    if (versionEl) {
        const reviseOpt = [...versionEl.options].find((opt) => /revis/i.test(opt.textContent || ''));
        if (reviseOpt && versionEl.value !== reviseOpt.value) {
            versionEl.value = reviseOpt.value;
            versionEl.dataset.lastValid = reviseOpt.value;
            if (typeof handleVersionChange === 'function') handleVersionChange();
        }
    }
    const form = document.getElementById('masterForm');
    ['versionType', 'docType', 'subType'].forEach((id) => {
        const el = document.getElementById(id);
        if (!el) return;
        if (id === 'subType' && (el.closest('#subTypeField')?.hidden || el.options.length < 2)) return;
        el.disabled = true;
        el.setAttribute('disabled', 'disabled');
        el.classList.add('reg-identity-locked');
        const name = el.getAttribute('name');
        if (!name || !form) return;
        let hidden = form.querySelector('input[type="hidden"][data-lock-for="' + id + '"]');
        if (!hidden) {
            hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = name;
            hidden.dataset.lockFor = id;
            form.appendChild(hidden);
        }
        hidden.value = el.value || '';
    });
}

/**
 * Locks recur registration identity.
 */
function lockRecurRegistrationIdentity() {
    window.__recurIdentityLocked = true;
    window.__versionTypeLocked = true;
    const form = document.getElementById('masterForm');
    ['versionType', 'docType', 'subType'].forEach((id) => {
        const el = document.getElementById(id);
        if (!el) return;
        el.disabled = true;
        el.setAttribute('disabled', 'disabled');
        el.classList.add('reg-identity-locked');
        const name = el.getAttribute('name');
        if (!name || !form) return;
        let hidden = form.querySelector('input[type="hidden"][data-lock-for="' + id + '"]');
        if (!hidden) {
            hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = name;
            hidden.dataset.lockFor = id;
            form.appendChild(hidden);
        }
        hidden.value = el.value || '';
    });
}

/**
 * Prefill New/DCN registration from an office intake submission.
 * Runs after version/type widgets exist (?type=new|revised&intake=…&intake_id=…).
 */
async function applyOfficeIntakePrefillFromUrl() {
    const params = new URLSearchParams(location.search);
    const intake = (params.get('intake') || '').toLowerCase();
    const intakeId = params.get('intake_id');
    if (!intakeId || (intake !== 'drf' && intake !== 'dcn')) {
        return;
    }
    if (window.__officeIntakePrefillApplied) {
        return;
    }
    window.__officeIntakePrefillApplied = true;

    try {
        const response = await fetch(
            '/dcs/api/office-intake/' + encodeURIComponent(intake) + '/' + encodeURIComponent(intakeId),
            {
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            }
        );
        if (!response.ok) {
            throw new Error('Failed to load intake');
        }
        const data = await response.json();
        if (!data?.registerPrefill) {
            return;
        }
        await applyOfficeIntakePrefill(data.registerPrefill);
    } catch (err) {
        console.warn('Office intake prefill failed:', err);
        window.__officeIntakePrefillApplied = false;
    }
}

/**
 * Offices intake seed source.
 *
 * @param {*} widgetKey
 * @param {*} offices
 */
function officeIntakeSeedSource(widgetKey, offices) {
    const widget = window.__sourceWidgets?.[widgetKey];
    if (!widget || !Array.isArray(offices) || !offices.length) {
        return;
    }
    const labels = offices
        .map((o) => (o.office_code || o.office_name || o.code || o.name || '').trim())
        .filter(Boolean);
    if (labels.length) {
        widget.seedFromString(labels.join(', '), true);
        return;
    }
    const items = offices
        .filter((o) => (o.office_id || o.id) && (o.office_name || o.name))
        .map((o) => ({
            type: 'office',
            id: o.office_id || o.id,
            label: o.office_name || o.name,
        }));
    if (items.length && typeof widget.setSelectedItems === 'function') {
        widget.setSelectedItems(items);
    }
}

/**
 * Offices intake check checklist.
 *
 * @param {*} id
 */
function officeIntakeCheckChecklist(id) {
    const cb = document.querySelector(
        '#dynamicCheckboxes input[name="checklists[]"][value="' + id + '"]'
    );
    if (!cb) {
        return;
    }
    cb.dataset.lastChecked = 'true';
    cb.checked = true;
    if (parseInt(id, 10) === 3) {
        if (typeof lockMasterlistChecklistOn === 'function') {
            lockMasterlistChecklistOn();
        } else {
            toggleSection(3, true);
        }
        return;
    }
    toggleSection(parseInt(id, 10), true);
}

/**
 * Lock Version Type + Document Type (+ subtype) for office intake.
 * @param {'new'|'revised'|null} forceMode  Keep current mode when null; use for New vs DCN.
 */
function lockOfficeIntakeRegistrationIdentity(forceMode = null) {
    window.__officeIntakeIdentityLocked = true;
    window.__versionTypeLocked = true;
    const form = document.getElementById('masterForm');
    const mode = document.getElementById('registrationMode');
    const versionSelect = document.getElementById('versionType');
    const wanted = String(forceMode || mode?.value || '').toLowerCase();
    if (versionSelect && wanted) {
        let match = null;
        if (wanted === 'recurring') {
            match = [...versionSelect.options].find((opt) => /recur/i.test(opt.text || ''));
        } else if (wanted === 'revised') {
            match = [...versionSelect.options].find((opt) => /revis/i.test(opt.text || ''));
        } else if (wanted === 'new') {
            match = [...versionSelect.options].find((opt) => /new/i.test(opt.text || '') && !/revis/i.test(opt.text || ''));
        }
        if (match?.value) {
            versionSelect.value = match.value;
            versionSelect.dataset.lastValid = match.value;
        }
        if (mode && (wanted === 'new' || wanted === 'revised' || wanted === 'recurring')) {
            mode.value = wanted;
        }
    }
    ['versionType', 'docType', 'subType'].forEach((id) => {
        const el = document.getElementById(id);
        if (!el) return;
        el.disabled = true;
        el.setAttribute('disabled', 'disabled');
        el.classList.add('reg-identity-locked');
        const name = el.getAttribute('name');
        if (!name) return;
        let hidden = form?.querySelector(`input[type="hidden"][data-lock-for="${id}"]`);
        if (!hidden && form) {
            hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = name;
            hidden.dataset.lockFor = id;
            form.appendChild(hidden);
        }
        if (hidden) hidden.value = el.value || '';
    });
}

/**
 * Applies office intake prefill.
 *
 * @param {*} prefill
 */
async function applyOfficeIntakePrefill(prefill) {
    if (!prefill || typeof prefill !== 'object') {
        return;
    }

    window.__officeIntakePrefill = prefill;

    // Force Version Type from office intake (Recurring DRF → Recurring, DCN → Revised).
    const versionEl = document.getElementById('versionType');
    const modeEl = document.getElementById('registrationMode');
    const wantedVersion = String(prefill.versionType || '').toLowerCase();
    if (versionEl && wantedVersion) {
        let match = null;
        if (wantedVersion === 'recurring') {
            match = [...versionEl.options].find((o) => /recur/i.test(o.textContent || ''));
            if (modeEl) modeEl.value = 'recurring';
        } else if (wantedVersion === 'revised') {
            match = [...versionEl.options].find((o) => /revis/i.test(o.textContent || ''));
            if (modeEl) modeEl.value = 'revised';
        } else if (wantedVersion === 'new') {
            match = [...versionEl.options].find((o) => /new/i.test(o.textContent || '') && !/revis/i.test(o.textContent || ''));
            if (modeEl) modeEl.value = 'new';
        }
        if (match && match.value) {
            versionEl.value = match.value;
            versionEl.dataset.lastValid = match.value;
            if (typeof handleVersionChange === 'function') {
                handleVersionChange();
            } else if (typeof updateRegistrationMode === 'function') {
                updateRegistrationMode();
            }
        }
    }

    // Document type (Internal / External) when intake specified a kind.
    const docTypeEl = document.getElementById('docType');
    if (docTypeEl && prefill.docTypeId) {
        const opt = [...docTypeEl.options].find(
            (o) => String(o.value) === String(prefill.docTypeId)
        );
        if (opt) {
            docTypeEl.value = String(prefill.docTypeId);
            docTypeEl.dataset.lastValid = String(prefill.docTypeId);
            docTypeEl.disabled = false;
            docTypeEl.removeAttribute('disabled');
            if (typeof handleDocTypeChange === 'function') {
                handleDocTypeChange();
            }
            const subTypeEl = document.getElementById('subType');
            if (subTypeEl && prefill.subTypeId) {
                const subOpt = [...subTypeEl.options].find(
                    (o) => String(o.value) === String(prefill.subTypeId)
                );
                if (subOpt) {
                    subTypeEl.disabled = false;
                    subTypeEl.removeAttribute('disabled');
                    subTypeEl.value = String(prefill.subTypeId);
                    subTypeEl.dataset.lastValid = String(prefill.subTypeId);
                    if (typeof validateChecklistState === 'function') {
                        validateChecklistState();
                    }
                }
            } else if (subTypeEl && !subTypeEl.disabled && [...subTypeEl.options].length > 1 && typeof unlockChecklist === 'function') {
                unlockChecklist();
            }
        }
    } else if (typeof unlockChecklist === 'function') {
        // Version already set via ?type= — unlock default checklists if type not set.
        const versionEl = document.getElementById('versionType');
        if (versionEl?.value) {
            unlockChecklist();
        }
    }

    await new Promise((r) => requestAnimationFrame(() => setTimeout(r, 40)));

    applyOfficeIntakeChecklistAndFields(prefill);

    if (prefill.versionType === 'recurring' && prefill.revisionRequestId && prefill.revisionDocNo) {
        window.__recurFromDatabase = true;
        if (typeof syncRecurFinder === 'function') syncRecurFinder();
        if (typeof setSupersedeLoading === 'function') setSupersedeLoading(true);
        try {
            const picked = {
                request_id: prefill.revisionRequestId,
                doc_no: prefill.revisionDocNo,
                doc_title: prefill.revisionDocTitle || prefill.masterlistDocTitle || prefill.drfTitle || '',
                revise_no: prefill.revisionReviseNo || 0,
                masterlist_id: prefill.supersedeMasterlistId || null,
                originator_name: prefill.originatorName || '',
            };
            const familyPromise = typeof loadSupersedeFamily === 'function'
                ? loadSupersedeFamily(picked)
                : Promise.resolve([picked]);
            const [rows] = await Promise.all([familyPromise]);
            const match = (rows || []).find((row) => String(row.request_id) === String(picked.request_id))
                || (rows || []).find((row) => String(row.masterlist_id || '') === String(picked.masterlist_id || ''))
                || (rows || [])[0]
                || picked;
            if (match.doc_title && !picked.doc_title) picked.doc_title = match.doc_title;
            if (match.originator_name && !picked.originator_name) picked.originator_name = match.originator_name;
            if (match.masterlist_id && !picked.masterlist_id) picked.masterlist_id = match.masterlist_id;
            if (match.revise_no != null && picked.revise_no == null) picked.revise_no = match.revise_no;

            const revNoInput = document.querySelector('#revisionTableBody tr input[name="documentNo[]"]');
            if (revNoInput) revNoInput.value = picked.doc_no || '';
            const fromInput = document.getElementById('revisedFromDocNo');
            if (fromInput) fromInput.value = picked.doc_no || prefill.reviseFromDocNo || '';
            const idInput = document.getElementById('supersedeMasterlistId');
            if (idInput && picked.masterlist_id) idInput.value = String(picked.masterlist_id);
            if (typeof fillSupersedeFinder === 'function') fillSupersedeFinder(picked);
            if (typeof applyRecurPickToMasterlist === 'function') {
                await applyRecurPickToMasterlist(picked);
            }
            // Populate Previous documents immediately (same as inventory Recur) — do not wait for refresh.
            if (typeof showSupersedeDocumentHistory === 'function') {
                await showSupersedeDocumentHistory(picked, {
                    revisions: rows && rows.length ? rows : [picked],
                });
            }
            if (typeof lockSupersedeFinderInputs === 'function') lockSupersedeFinderInputs(true);
            if (typeof unlockChecklist === 'function') unlockChecklist();
            const setAfter = (id, value) => {
                if (value === null || value === undefined || value === '') return;
                const el = document.getElementById(id);
                if (el) el.value = value;
            };
            if (!(prefill.isSyllabiLike && prefill.syllabi)) {
                setAfter('masterlistDocTitle', prefill.masterlistDocTitle || prefill.drfTitle || prefill.documentTitle || picked.doc_title);
                setAfter('drfTitle', prefill.drfTitle);
            }
            if (!(prefill.isSyllabiLike && prefill.syllabi)
                && prefill.originatorName
                && window.__sourceWidgets?.masterlistOriginator
            ) {
                if (typeof window.__sourceWidgets.masterlistOriginator.reset === 'function') {
                    window.__sourceWidgets.masterlistOriginator.reset();
                }
                window.__sourceWidgets.masterlistOriginator.seedFromString(prefill.originatorName, true);
            }
            const sources = Array.isArray(prefill.sourceOffices) ? prefill.sourceOffices : [];
            if (sources.length && typeof officeIntakeSeedSource === 'function') {
                if (!(prefill.isSyllabiLike && prefill.syllabi)) {
                    officeIntakeSeedSource('drf', sources);
                }
                officeIntakeSeedSource('masterlist', sources);
            }
        } finally {
            if (typeof setSupersedeLoading === 'function') setSupersedeLoading(false);
        }
    } else if (prefill.revisionRequestId && prefill.revisionDocNo && typeof applyRevisionDocumentPick === 'function') {
        const revRow = document.querySelector('#revisionTableBody tr:not(.reg-rev-empty-row)') || createEditableRevisionRow(document.getElementById('revisionTableBody'));
        if (revRow) {
            await applyRevisionDocumentPick(revRow, {
                request_id: prefill.revisionRequestId,
                doc_no: prefill.revisionDocNo,
                doc_title: prefill.revisionDocTitle || '',
                revise_no: prefill.revisionReviseNo || 0,
            }, { latestOnly: false });
            const setAfter = (id, value) => {
                if (value === null || value === undefined || value === '') return;
                const el = document.getElementById(id);
                if (el) el.value = value;
            };
            if (!(prefill.isSyllabiLike && prefill.syllabi)) {
                setAfter('masterlistDocTitle', prefill.masterlistDocTitle || prefill.documentTitle);
            }
            setAfter('dcnJustification', prefill.dcnJustification);
            if (!(prefill.isSyllabiLike && prefill.syllabi)
                && prefill.originatorName
                && window.__sourceWidgets?.masterlistOriginator
            ) {
                if (typeof window.__sourceWidgets.masterlistOriginator.reset === 'function') {
                    window.__sourceWidgets.masterlistOriginator.reset();
                }
                window.__sourceWidgets.masterlistOriginator.seedFromString(prefill.originatorName, true);
            }
            const sources = Array.isArray(prefill.sourceOffices) ? prefill.sourceOffices : [];
            if (sources.length && typeof officeIntakeSeedSource === 'function') {
                if (!(prefill.isSyllabiLike && prefill.syllabi)) {
                    officeIntakeSeedSource(prefill.intake === 'dcn' ? 'dcn' : 'drf', sources);
                }
                officeIntakeSeedSource('masterlist', sources);
            }
        }
    }

    if (typeof showFormActions === 'function') {
        showFormActions();
    } else {
        const actions = document.getElementById('formActions');
        if (actions) {
            actions.style.display = '';
        }
    }

    const intakeTypeEl = document.getElementById('officeIntakeType');
    const intakeIdEl = document.getElementById('officeIntakeId');
    if (intakeTypeEl && prefill.intake) {
        intakeTypeEl.value = prefill.intake;
    }
    if (intakeIdEl && prefill.intakeId) {
        intakeIdEl.value = String(prefill.intakeId);
    }
    try {
        if (prefill.intake && prefill.intakeId) {
            sessionStorage.setItem(
                'dcs_office_intake_pending',
                JSON.stringify({ type: prefill.intake, id: Number(prefill.intakeId) })
            );
        }
    } catch (_) { /* ignore */ }

    // Version Type is fixed by the request shape and must stay locked:
    // no DCN → New, DCN → Revised, Recurring DRF → Recurring.
    if (prefill.versionType === 'recurring') {
        lockRecurRegistrationIdentity();
    } else if (prefill.intake === 'dcn' || prefill.versionType === 'revised') {
        lockOfficeIntakeRegistrationIdentity('revised');
    } else {
        // New DRF (no DCN): lock New + office-chosen document type/subtype.
        lockOfficeIntakeRegistrationIdentity('new');
    }
}

/**
 * Disable Version Type and mirror value in a hidden input so disabled selects still POST.
 * Used once the registration mode is known (New / Revised / Recurring).
 */
function lockVersionTypeSelect() {
    window.__versionTypeLocked = true;
    const form = document.getElementById('masterForm');
    const el = document.getElementById('versionType');
    if (!el) return;
    el.disabled = true;
    el.setAttribute('disabled', 'disabled');
    el.classList.add('reg-identity-locked');
    const name = el.getAttribute('name');
    if (!name || !form) return;
    let hidden = form.querySelector('input[type="hidden"][data-lock-for="versionType"]');
    if (!hidden) {
        hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = name;
        hidden.dataset.lockFor = 'versionType';
        form.appendChild(hidden);
    }
    hidden.value = el.value || '';
}

/** Lock only Document Type / Sub-type from office intake (legacy helper; prefer full identity lock). */
function lockOfficeIntakeDocTypeIdentity() {
    window.__officeIntakeDocTypeLocked = true;
    const form = document.getElementById('masterForm');
    ['docType', 'subType'].forEach((id) => {
        const el = document.getElementById(id);
        if (!el) return;
        if (id === 'subType' && (el.closest('#subTypeField')?.hidden || el.options.length < 2) && !el.value) {
            return;
        }
        el.disabled = true;
        el.setAttribute('disabled', 'disabled');
        el.classList.add('reg-identity-locked');
        const name = el.getAttribute('name');
        if (!name || !form) return;
        let hidden = form.querySelector(`input[type="hidden"][data-lock-for="${id}"]`);
        if (!hidden) {
            hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = name;
            hidden.dataset.lockFor = id;
            form.appendChild(hidden);
        }
        hidden.value = el.value || '';
    });
}

/** Apply checklist visibility + DCN/DRF/masterlist fields from office intake (safe to re-run after type/subtype change). */
function applyOfficeIntakeChecklistAndFields(prefill) {
    if (!prefill || typeof prefill !== 'object') {
        return;
    }

    const checklistIds = Array.isArray(prefill.checklistIds)
        ? prefill.checklistIds.map((id) => parseInt(id, 10)).filter((id) => !Number.isNaN(id))
        : [];
    // From office Request the sections are already defined — check and lock them.
    if (checklistIds.length) {
        const wanted = new Set(checklistIds);
        document.querySelectorAll('#dynamicCheckboxes input[name="checklists[]"]').forEach((cb) => {
            const id = parseInt(cb.value, 10);
            const on = wanted.has(id);
            cb.dataset.lastChecked = on ? 'true' : 'false';
            cb.checked = on;
            toggleSection(id, on);
        });
    }
    if (typeof lockOfficeIntakeChecklistsOn === 'function') {
        lockOfficeIntakeChecklistsOn();
    }

    const setVal = (id, value) => {
        if (value === null || value === undefined || value === '') {
            return;
        }
        const el = document.getElementById(id);
        if (el) {
            el.value = value;
        }
    };

    // Syllabi office DRF → fill #section-syllabi. Do not copy request title into admin registration title.
    if (prefill.isSyllabiLike && prefill.syllabi) {
        if (typeof applyOfficeIntakeSyllabiPrefill === 'function') {
            applyOfficeIntakeSyllabiPrefill(prefill);
        }
    } else {
        setVal('drfTitle', prefill.drfTitle);
        setVal('drfDate', prefill.drfDate);
        document.getElementById('drfDate')?.dispatchEvent(new Event('change', { bubbles: true }));
        setVal('masterlistDocTitle', prefill.masterlistDocTitle || prefill.drfTitle || prefill.documentTitle);
    }
    setVal('masterlistDocNo', prefill.masterlistDocNo || prefill.documentNo);
    if (prefill.reviseFromDocNo) {
        const fromInput = document.getElementById('revisedFromDocNo');
        if (fromInput) fromInput.value = prefill.reviseFromDocNo;
        window.__revisedFromDocNo = prefill.reviseFromDocNo;
    }
    setVal('dcnJustification', prefill.dcnJustification);
    setVal('noticeDate', prefill.noticeDate);
    document.getElementById('noticeDate')?.dispatchEvent(new Event('change', { bubbles: true }));

    const revRow = document.querySelector('#revisionTableBody tr:not(.reg-rev-empty-row)') || createEditableRevisionRow(document.getElementById('revisionTableBody'));
    if (revRow && !prefill.revisionRequestId) {
        const noInput = revRow.querySelector('input[name="documentNo[]"]');
        const titleInput = revRow.querySelector('input[name="documentTitle[]"]');
        if (noInput && prefill.documentNo) {
            noInput.value = prefill.documentNo;
        }
        if (titleInput && (prefill.documentTitle || prefill.masterlistDocTitle)) {
            titleInput.value = prefill.documentTitle || prefill.masterlistDocTitle;
        }
    }

    // Syllabi/TOS: request originator goes to course Faculty, not Masterlist Originator.
    if (!(prefill.isSyllabiLike && prefill.syllabi)
        && prefill.originatorName
        && window.__sourceWidgets?.masterlistOriginator
    ) {
        window.__sourceWidgets.masterlistOriginator.seedFromString(prefill.originatorName, true);
    }

    const sources = Array.isArray(prefill.sourceOffices) ? prefill.sourceOffices : [];
    // Seed Masterlist Source Unit from the requestor's office (including Syllabi/TOS).
    if (sources.length) {
        if (prefill.isSyllabiLike && prefill.syllabi) {
            officeIntakeSeedSource('masterlist', sources);
        } else if (prefill.intake === 'dcn') {
            officeIntakeSeedSource('dcn', sources);
            officeIntakeSeedSource('masterlist', sources);
        } else {
            officeIntakeSeedSource('drf', sources);
            officeIntakeSeedSource('masterlist', sources);
        }
    }

    const distOffices = Array.isArray(prefill.distributeOffices) ? prefill.distributeOffices : [];
    window.__seedingDrfDistOffices = true;
    try {
        distOffices.forEach((o) => {
            let officeId = o.office_id || o.id || null;
            let officeName = o.office_name || o.name || '';
            if (!officeId) {
                const code = (o.office_code || o.code || '').trim();
                const match =
                    (typeof findOfficeByLabelOrCode === 'function'
                        ? findOfficeByLabelOrCode(code || officeName, allOffices || [])
                        : null) ||
                    (allOffices || []).find(
                        (x) =>
                            (code &&
                                String(x.office_code || '').toLowerCase() === code.toLowerCase()) ||
                            (officeName &&
                                String(x.office_name || '').toLowerCase() === officeName.toLowerCase())
                    );
                if (match) {
                    officeId = match.office_id ?? match.id;
                    officeName = match.office_name || officeName;
                }
            }
            if (officeId && typeof window.addOffice === 'function') {
                const distBody = document.getElementById('distBody');
                const already =
                    distBody &&
                    [...distBody.querySelectorAll('input[name="distOffice[]"]')].some(
                        (inp) => String(inp.value) === String(officeId)
                    );
                if (!already) {
                    window.addOffice(
                        officeId,
                        officeName || String(officeId),
                        'distBody',
                        'totalDistCopies',
                        'distResults'
                    );
                }
            }
        });
    } finally {
        window.__seedingDrfDistOffices = false;
    }

    if (prefill.lockDistributeOffices && distOffices.length > 0) {
        lockDistOfficesFromDrfIntake();
    }
}

/** Lock distribution office add/remove when registering from a DRF that already selected offices.
 *  Reorder (select / drag / up-down) and Save group remain available. */
function lockDistOfficesFromDrfIntake() {
    window.__distOfficesLockedFromDrf = true;
    const field = document.getElementById('distOfficeSelectField');
    if (field) field.classList.add('is-drf-dist-locked');

    const hint = document.getElementById('distOfficesLockedHint');
    if (hint) {
        hint.hidden = false;
        hint.textContent = 'Distribution offices come from the submitted DRF and cannot be added or removed here. You can still reorder them, set copies, and save this list as a group.';
    }

    const search = document.getElementById('distSearch');
    if (search) {
        search.disabled = true;
        search.placeholder = 'Offices locked from DRF';
        search.value = '';
    }
    const searchWrap = document.getElementById('distOfficeSearchWrap');
    if (searchWrap) searchWrap.style.display = 'none';

    const chips = document.getElementById('distClusterChips');
    if (chips) chips.style.display = 'none';

    // Keep toolbar (select / reorder / save group). Hide only "apply saved group" chips
    // so locked DRF offices cannot be replaced by another group.
    const groups = document.getElementById('distOfficeGroups');
    if (groups) groups.style.display = 'none';

    document.querySelectorAll('#distBody tr.reg-office-added').forEach((tr) => {
        tr.dataset.fromDrf = '1';
        tr.draggable = true;
        const removeBtn = tr.querySelector('.btn-remove');
        if (removeBtn) removeBtn.remove();
        // Keep drag handle + checkboxes for multi-select reorder
        const check = tr.querySelector('.dist-office-check');
        if (check) check.disabled = false;
    });
    const selectAll = document.getElementById('distSelectAllHeader');
    if (selectAll) selectAll.disabled = false;
}

/**
 * Checks whether dist offices locked from drf condition is met.
 */
function isDistOfficesLockedFromDrf() {
    return (!!window.__distOfficesLockedFromDrf || !!window.__distOfficesLockedFromRecur)
        && !window.__seedingDrfDistOffices;
}

/**
 * Locks dist offices from recur.
 */
function lockDistOfficesFromRecur() {
    window.__distOfficesLockedFromRecur = true;
    window.__distOfficesLockMessage = 'Distribution offices are the same as the previous document and cannot be added.';
    const field = document.getElementById('distOfficeSelectField');
    if (field) field.classList.add('is-drf-dist-locked');
    const hint = document.getElementById('distOfficesLockedHint');
    if (hint) {
        hint.hidden = false;
        hint.dataset.lockSource = 'recur';
        hint.textContent = window.__distOfficesLockMessage;
    }
    const search = document.getElementById('distSearch');
    if (search) {
        search.disabled = true;
        search.value = '';
        search.placeholder = 'Offices locked from the previous document';
    }
    const searchWrap = document.getElementById('distOfficeSearchWrap') || search?.closest('.reg-search');
    if (searchWrap) searchWrap.style.display = 'none';
    const chips = document.getElementById('distClusterChips');
    if (chips) chips.style.display = 'none';
    const groups = document.getElementById('distOfficeGroups');
    if (groups) groups.style.display = 'none';
    document.querySelectorAll('#distBody tr.reg-office-added .btn-remove').forEach((btn) => btn.remove());
}

/**
 * Unlocks recur distribution offices.
 */
function unlockRecurDistributionOffices() {
    if (!window.__distOfficesLockedFromRecur) return;
    window.__distOfficesLockedFromRecur = false;
    window.__distOfficesLockMessage = '';
    const hint = document.getElementById('distOfficesLockedHint');
    if (hint && hint.dataset.lockSource === 'recur') {
        hint.hidden = true;
        hint.textContent = '';
        delete hint.dataset.lockSource;
    }
    const search = document.getElementById('distSearch');
    if (search) {
        search.disabled = false;
        search.placeholder = 'Search and add office...';
    }
    const searchWrap = document.getElementById('distOfficeSearchWrap') || search?.closest('.reg-search');
    if (searchWrap) searchWrap.style.display = '';
    const chips = document.getElementById('distClusterChips');
    if (chips) chips.style.display = '';
    const groups = document.getElementById('distOfficeGroups');
    if (groups) groups.style.display = '';
}

/**
 * Displays the checklist section overlay or dialog.
 *
 * @param {*} id
 */
function openChecklistSection(id) {
    const cb = document.querySelector('#dynamicCheckboxes input[name="checklists[]"][value="' + id + '"]');
    const section = document.getElementById('section-' + id);
    if (cb) {
        cb.checked = true;
        cb.dataset.lastChecked = 'true';
        if (!cb.disabled && typeof toggleSection === 'function') {
            toggleSection(id, true);
            return;
        }
    }
    if (section) section.style.display = 'block';
}

/**
 * Seed revised distribution offices.
 *
 * @param {*} offices
 * @param {*} bodyId
 * @param {*} totalId
 */
function seedRevisedDistributionOffices(offices, bodyId, totalId) {
    const list = Array.isArray(offices) ? offices : [];
    if (!list.length || !tableIsEmpty(bodyId || 'distBody')) return;
    window.__seedingDrfDistOffices = true;
    try {
        list.forEach((o) => {
            if (!o || !o.office_id) return;
            seedOfficeRow(bodyId || 'distBody', totalId || 'totalDistCopies', o.office_id, o.office_name || 'Office', o.copies || 1);
        });
        updateTotal(totalId || 'totalDistCopies', bodyId || 'distBody');
        if (typeof refreshOfficeSeeMore === 'function') refreshOfficeSeeMore(bodyId || 'distBody');
    } finally {
        window.__seedingDrfDistOffices = false;
    }
    openChecklistSection(5);
}

/**
 * Seed recur distribution offices.
 *
 * @param {*} offices
 */
function seedRecurDistributionOffices(offices) {
    const list = Array.isArray(offices) ? offices : [];
    window.__seedingDrfDistOffices = true;
    window.__distOfficesLockedFromRecur = false;
    try {
        const tbody = document.getElementById('distBody');
        if (tbody) {
            tbody.querySelectorAll('tr.reg-office-added').forEach((tr) => tr.remove());
            if (!tbody.querySelector('tr')) {
                tbody.innerHTML = emptyOfficeRowHTML('distBody');
            }
        }
        list.forEach((o) => {
            if (!o || !o.office_id) return;
            seedOfficeRow('distBody', 'totalDistCopies', o.office_id, o.office_name || 'Office', o.copies || 1);
        });
        updateTotal('totalDistCopies', 'distBody');
        if (typeof refreshOfficeSeeMore === 'function') refreshOfficeSeeMore('distBody');
    } finally {
        window.__seedingDrfDistOffices = false;
    }
    lockDistOfficesFromRecur();
}

/**
 * Restores office intake prefill if needed.
 */
function restoreOfficeIntakePrefillIfNeeded() {
    if (!window.__officeIntakePrefill || typeof applyOfficeIntakeChecklistAndFields !== 'function') {
        return;
    }
    applyOfficeIntakeChecklistAndFields(window.__officeIntakePrefill);
}

/**
 * Prefill Register syllabi section from an office Syllabi/TOS DRF.
 * Lands in #section-syllabi (syllabi DRF pack), not #section-1.
 */
function lockSyllabiContextDropdowns() {
    // Office-request context is fixed except Year Level.
    // Include the visible College/Program combo (hidden college/program mirrors alone are not enough).
    ['syllabiCollege', 'syllabiProgram', 'syllabiSemester', 'syllabiCourseType', 'syllabiSchoolYear'].forEach((id) => {
        const el = document.getElementById(id);
        if (!el) return;
        const name = el.getAttribute('name');
        if (name) {
            let hidden = document.getElementById(id + '__locked');
            if (!hidden) {
                hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.id = id + '__locked';
                el.insertAdjacentElement('afterend', hidden);
            }
            hidden.name = name;
            hidden.value = el.value;
            el.removeAttribute('name');
        }
        el.disabled = true;
        el.setAttribute('disabled', 'disabled');
        el.classList.add('reg-field-locked');
    });
    const cpTrigger = document.getElementById('syllabiCpTrigger');
    if (cpTrigger) {
        cpTrigger.disabled = true;
        cpTrigger.setAttribute('disabled', 'disabled');
        cpTrigger.classList.add('reg-field-locked');
        if (typeof setSyllabiCpOpen === 'function') setSyllabiCpOpen(false);
    }
    const ylPicker = document.getElementById('syllabiYearLevelPicker');
    if (ylPicker) {
        ylPicker.classList.add('reg-field-locked');
        ylPicker.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
            cb.disabled = true;
            cb.setAttribute('disabled', 'disabled');
        });
    }
    const titleInput = document.getElementById('syllabiDocTitle');
    if (titleInput) {
        titleInput.readOnly = true;
        titleInput.classList.add('reg-field-locked');
    }
    const currWrap = document.getElementById('syllabiCurriculumWrap');
    if (currWrap) currWrap.style.display = 'none';
    const incPhased = document.getElementById('syllabiIncludePhasedOut');
    if (incPhased) incPhased.disabled = true;
}

/**
 * Unlocks syllabi context dropdowns.
 */
function unlockSyllabiContextDropdowns() {
    // Office-intake / registered packs stay locked.
    if (window.__officeIntakeSyllabiLocked) {
        lockSyllabiContextDropdowns();
        return;
    }
    if (window.__recurSyllabiLocked) {
        lockRecurSyllabiContextDropdowns();
    setTimeout(() => {
        if (window.__recurSyllabiLocked) lockRecurSyllabiContextDropdowns();
    }, 150);
    setTimeout(() => {
        if (window.__recurSyllabiLocked) lockRecurSyllabiContextDropdowns();
    }, 450);
        return;
    }

    ['syllabiCollege', 'syllabiProgram', 'syllabiSemester', 'syllabiCourseType', 'syllabiSchoolYear'].forEach((id) => {
        const el = document.getElementById(id);
        const hidden = document.getElementById(id + '__locked');
        if (el) {
            if (hidden && hidden.name) {
                el.setAttribute('name', hidden.name);
                hidden.remove();
            }
            el.classList.remove('reg-field-locked');
        }
    });

    const collegeSel = document.getElementById('syllabiCollege');
    const courseTypeSel = document.getElementById('syllabiCourseType');
    const semSel = document.getElementById('syllabiSemester');
    const sySel = document.getElementById('syllabiSchoolYear');
    const cpTrigger = document.getElementById('syllabiCpTrigger');

    if (collegeSel) {
        collegeSel.disabled = false;
        collegeSel.removeAttribute('disabled');
    }
    if (courseTypeSel) {
        // Course type unlocks after college.
        courseTypeSel.disabled = !(collegeSel && collegeSel.value);
        if (!courseTypeSel.disabled) courseTypeSel.removeAttribute('disabled');
    }
    if (cpTrigger) {
        cpTrigger.classList.remove('reg-field-locked');
        if (typeof setSyllabiCpTriggerEnabled === 'function') {
            setSyllabiCpTriggerEnabled(typeof syllabiCollegeProgramReady === 'function' && syllabiCollegeProgramReady());
        } else {
            const ready = typeof syllabiCollegeProgramReady === 'function' && syllabiCollegeProgramReady();
            cpTrigger.disabled = !ready;
            if (!cpTrigger.disabled) cpTrigger.removeAttribute('disabled');
        }
    }
    if (typeof applySyllabiCourseTypeLayout === 'function') {
        applySyllabiCourseTypeLayout(courseTypeSel?.value || '');
    }
    if (typeof syncSyllabiContextCascade === 'function') {
        syncSyllabiContextCascade();
    } else {
        const hasPrograms = typeof getSelectedSyllabiProgramIds === 'function'
            && getSelectedSyllabiProgramIds().length > 0;
        if (semSel) {
            semSel.disabled = !hasPrograms;
            if (!semSel.disabled) semSel.removeAttribute('disabled');
        }
        if (sySel) {
            sySel.disabled = !(semSel && semSel.value);
            if (!sySel.disabled) sySel.removeAttribute('disabled');
        }
    }
    const titleInput = document.getElementById('syllabiDocTitle');
    if (titleInput) {
        titleInput.readOnly = false;
        titleInput.classList.remove('reg-field-locked');
    }
}

/**
 * Retrieves and returns syllabi row for intake course.
 *
 * @param {*} prefill
 */
function findSyllabiRowForIntakeCourse(prefill) {
    const syl = prefill?.syllabi || {};
    const courseId = String(syl.course_id || '').trim();
    const courseName = String(syl.course_name || '').trim().toLowerCase();
    const rows = [...document.querySelectorAll('#syllabiTableBody tr[data-is-first="true"]')];
    if (!rows.length) return null;
    if (courseId) {
        const byId = rows.find((tr) => String(tr.dataset.courseId || '') === courseId);
        if (byId) return byId;
    }
    if (courseName) {
        const byName = rows.find((tr) => {
            const name = String(tr.querySelector('.syllabi-merged-course')?.value || '').trim().toLowerCase();
            return name === courseName;
        });
        if (byName) return byName;
    }
    return null;
}

/**
 * Ensures syllabi row for intake course.
 *
 * @param {*} prefill
 */
function ensureSyllabiRowForIntakeCourse(prefill) {
    let row = findSyllabiRowForIntakeCourse(prefill);
    if (row) return row;
    const syl = prefill?.syllabi || {};
    const courseId = String(syl.course_id || '').trim();
    const courseName = String(syl.course_name || '').trim().toLowerCase();
    if (!courseId && !courseName) return null;
    const catalog = typeof catalogCoursesForContext === 'function' ? catalogCoursesForContext() : [];
    const match = catalog.find((c) =>
        (courseId && String(c.id) === courseId)
        || (courseName && String(c.course_name || '').trim().toLowerCase() === courseName)
    );
    if (!match || typeof appendSyllabiCatalogCourseRow !== 'function') return null;
    return appendSyllabiCatalogCourseRow(match);
}

/**
 * Resolve display name for an office-originator faculty stamp.
 *
 * @param {string} name
 * @returns {string}
 */
function resolveSyllabiFacultyStampLabel(name) {
    const label = String(name || '').trim();
    if (!label) return '';
    const match = (typeof getFacultyCandidates === 'function' ? getFacultyCandidates() : [])
        .find((f) => String(f.faculty_name || '').toLowerCase() === label.toLowerCase())
        || (Array.isArray(window.allFaculties)
            ? window.allFaculties.find((f) => String(f.faculty_name || '').toLowerCase() === label.toLowerCase())
            : null)
        || (Array.isArray(allFaculties)
            ? allFaculties.find((f) => String(f.faculty_name || '').toLowerCase() === label.toLowerCase())
            : null);
    return match ? String(match.faculty_name || label) : label;
}

/**
 * Whether a course-group row already has this faculty selected.
 *
 * @param {string} uid
 * @param {string} label
 * @returns {boolean}
 */
function syllabiRowHasFaculty(uid, label) {
    const want = String(label || '').trim().toLowerCase();
    if (!want || !uid) return false;
    const state = window.__syllabiFaculty?.[uid];
    if (state?.selected?.some((s) => String(s.label || '').toLowerCase() === want)) {
        return true;
    }
    const hidden = document.getElementById('syllabiFacultyHidden_' + uid);
    const raw = String(hidden?.value || '').toLowerCase();
    return raw !== '' && (raw === want || raw.split(/[,;|]/).map((p) => p.trim()).includes(want));
}

/**
 * Seed syllabi faculty from originator — append, never replace.
 * 1 copy (multi): add onto the shared row (max 2).
 * 2+ copies: place on the first empty copy row; leave filled rows alone.
 *
 * @param {*} name
 * @param {*} row  First/group row for the intake course
 */
function seedSyllabiFacultyFromOriginator(name, row) {
    const label = resolveSyllabiFacultyStampLabel(name);
    if (!label || !row) return;

    const groupId = row.dataset.group;
    const groupRows = groupId
        ? [...document.querySelectorAll(`#syllabiTableBody tr[data-group="${groupId}"]`)]
            .sort((a, b) => (parseInt(a.dataset.copyNo, 10) || 0) - (parseInt(b.dataset.copyNo, 10) || 0))
        : [row];
    const firstRow = groupRows[0] || row;
    const copies = Math.max(1, parseInt(firstRow.querySelector('.syllabi-merged-copies')?.value
        || firstRow.querySelector('input[name="syllabiCopies[]"]')?.value
        || String(groupRows.length), 10) || 1);

    // Already present on any copy of this course — no-op.
    if (groupRows.some((tr) => syllabiRowHasFaculty(tr.dataset.uid, label))) {
        return;
    }

    if (copies <= 1) {
        const uid = firstRow.dataset.uid;
        if (!uid) return;
        if (typeof ensureFacultyState === 'function') ensureFacultyState(uid);
        if (typeof setSyllabiFacultyMode === 'function') setSyllabiFacultyMode(uid, 'multi');
        const state = window.__syllabiFaculty[uid];
        if (!state) return;
        if (typeof window.addSyllabiFaculty === 'function') {
            window.addSyllabiFaculty(uid, label, false);
        } else {
            state.selected.push({ label });
            if (typeof syncSyllabiFacultyInputDisplay === 'function') {
                syncSyllabiFacultyInputDisplay(uid, { force: true });
            }
        }
        if (typeof setSyllabiFacultyRowEnabled === 'function') {
            setSyllabiFacultyRowEnabled(firstRow, true);
        }
        return;
    }

    // Split copies: one faculty per row — use first empty copy.
    const empty = groupRows.find((tr) => {
        const uid = tr.dataset.uid;
        if (!uid) return false;
        if (typeof ensureFacultyState === 'function') ensureFacultyState(uid);
        const state = window.__syllabiFaculty[uid];
        return !(state?.selected?.length) && !syllabiRowHasFaculty(uid, label);
    });
    if (!empty) return;
    const uid = empty.dataset.uid;
    if (typeof ensureFacultyState === 'function') ensureFacultyState(uid);
    if (typeof setSyllabiFacultyMode === 'function') setSyllabiFacultyMode(uid, 'single');
    if (typeof window.addSyllabiFaculty === 'function') {
        window.addSyllabiFaculty(uid, label, false);
    } else {
        const state = window.__syllabiFaculty[uid];
        if (state) {
            state.selected = [{ label }];
            if (typeof syncSyllabiFacultyInputDisplay === 'function') {
                syncSyllabiFacultyInputDisplay(uid, { force: true });
            }
        }
    }
    if (typeof setSyllabiFacultyRowEnabled === 'function') {
        setSyllabiFacultyRowEnabled(empty, true);
    }
}

/**
 * Originator names to stamp for this office intake (self + peer pending DRFs).
 *
 * @param {*} prefill
 * @returns {string[]}
 */
function officeIntakeSyllabiOriginatorNames(prefill) {
    const names = [];
    const seen = new Set();
    const push = (raw) => {
        const n = String(raw || '').trim();
        if (!n) return;
        const key = n.toLowerCase();
        if (seen.has(key)) return;
        seen.add(key);
        names.push(n);
    };
    const parsedNames = prefill?.syllabi?.originator_names;
    if (Array.isArray(parsedNames) && parsedNames.length) {
        parsedNames.forEach(push);
    } else {
        push(prefill?.originatorName);
    }
    const peers = prefill?.syllabi?.peer_originators;
    if (Array.isArray(peers)) {
        peers.forEach(push);
    }
    return names;
}

/**
 * Persist peer intake ids so save can mark them registered with this pack.
 *
 * @param {*} prefill
 */
function seedOfficeIntakePeerIds(prefill) {
    const el = document.getElementById('officeIntakePeerIds');
    if (!el) return;
    const ids = Array.isArray(prefill?.peerIntakeIds)
        ? prefill.peerIntakeIds
        : (Array.isArray(prefill?.syllabi?.peer_intake_ids) ? prefill.syllabi.peer_intake_ids : []);
    const clean = [...new Set(ids.map((id) => parseInt(id, 10)).filter((id) => id > 0))];
    el.value = clean.join(',');
}

/**
 * Applies office intake syllabi drf defaults.
 *
 * @param {*} prefill
 */
function applyOfficeIntakeSyllabiDrfDefaults(prefill) {
    const syl = prefill?.syllabi || {};
    const drfDate = String(syl.drf_date || prefill?.drfDate || '').trim();
    const originators = officeIntakeSyllabiOriginatorNames(prefill);
    seedOfficeIntakePeerIds(prefill);

    const requestedCourseIds = Array.isArray(syl.course_ids) && syl.course_ids.length
        ? syl.course_ids.map((id) => String(id)).filter(Boolean)
        : (syl.course_id ? [String(syl.course_id)] : []);

    const matchedEntries = [];
    const seenTr = new Set();
    if (requestedCourseIds.length > 0) {
        requestedCourseIds.forEach((cid) => {
            const subPrefill = { ...prefill, syllabi: { ...syl, course_id: cid } };
            const r = ensureSyllabiRowForIntakeCourse(subPrefill) || findSyllabiRowForIntakeCourse(subPrefill);
            if (r && !seenTr.has(r)) {
                seenTr.add(r);
                matchedEntries.push({ tr: r, courseId: cid });
            }
        });
    } else {
        const single = ensureSyllabiRowForIntakeCourse(prefill) || findSyllabiRowForIntakeCourse(prefill);
        if (single) matchedEntries.push({ tr: single, courseId: syl.course_id ? String(syl.course_id) : '' });
    }
    if (!matchedEntries.length) return;

    const perCourseOriginators = (syl.course_originators && typeof syl.course_originators === 'object')
        ? syl.course_originators
        : null;
    const perCourseCopies = (syl.course_originator_copies && typeof syl.course_originator_copies === 'object')
        ? syl.course_originator_copies
        : null;

    function seedSyllabiIntakeCopyGroups(firstRow, copyGroups) {
        if (!firstRow || !Array.isArray(copyGroups) || !copyGroups.length) return;
        const groupId = firstRow.dataset.group;
        const getRows = () => groupId
            ? [...document.querySelectorAll(`#syllabiTableBody tr[data-group="${groupId}"]`)]
                .sort((a, b) => (parseInt(a.dataset.copyNo, 10) || 0) - (parseInt(b.dataset.copyNo, 10) || 0))
            : [firstRow];

        const rowNames = (tr) => {
            const uid = tr.dataset.uid;
            if (!uid) return [];
            const st = window.__syllabiFaculty?.[uid];
            if (st?.selected?.length) {
                return st.selected.map((s) => String(s.label || '').trim().toLowerCase()).filter(Boolean);
            }
            const hiddenVal = String(document.getElementById('syllabiFacultyHidden_' + uid)?.value || '').trim();
            return hiddenVal ? hiddenVal.split(',').map((s) => s.trim().toLowerCase()).filter(Boolean) : [];
        };

        let rows = getRows();
        const existingSignatures = rows
            .map((r) => rowNames(r).slice().sort().join('|'))
            .filter(Boolean);

        // Only add copy groups that are not already present on an existing copy row.
        const pendingGroups = copyGroups
            .map((grp) => (Array.isArray(grp) ? grp : [grp])
                .map((n) => resolveSyllabiFacultyStampLabel(n))
                .filter(Boolean))
            .filter((grp) => {
                if (!grp.length) return false;
                const sig = grp.map((n) => n.toLowerCase()).slice().sort().join('|');
                return !existingSignatures.includes(sig);
            });

        if (!pendingGroups.length) return;

        const emptyCount = rows.filter((r) => rowNames(r).length === 0).length;
        const shortfall = pendingGroups.length - emptyCount;
        if (shortfall > 0) {
            const copiesInput = firstRow.querySelector('.syllabi-merged-copies')
                || firstRow.querySelector('input[name="syllabiCopies[]"]');
            if (copiesInput && typeof handleCopiesChange === 'function') {
                const nextCopies = Math.max(rows.length + shortfall, pendingGroups.length);
                copiesInput.value = String(nextCopies);
                handleCopiesChange(copiesInput);
                rows = getRows();
            }
        }

        const emptyRows = rows.filter((r) => rowNames(r).length === 0);
        pendingGroups.forEach((grp, i) => {
            const targetRow = emptyRows[i];
            if (!targetRow) {
                grp.forEach((name) => seedSyllabiFacultyFromOriginator(name, firstRow));
                return;
            }
            const uid = targetRow.dataset.uid;
            if (!uid) return;
            if (typeof ensureFacultyState === 'function') ensureFacultyState(uid);
            if (typeof setSyllabiFacultyMode === 'function') {
                setSyllabiFacultyMode(uid, grp.length > 1 || rows.length <= 1 ? 'multi' : 'single');
            }
            grp.forEach((label) => {
                if (typeof window.addSyllabiFaculty === 'function') {
                    window.addSyllabiFaculty(uid, label, false);
                } else {
                    const st = window.__syllabiFaculty?.[uid];
                    if (st) {
                        st.selected.push({ label });
                        if (typeof syncSyllabiFacultyInputDisplay === 'function') {
                            syncSyllabiFacultyInputDisplay(uid, { force: true });
                        }
                    }
                }
            });
            if (typeof setSyllabiFacultyRowEnabled === 'function') {
                setSyllabiFacultyRowEnabled(targetRow, true);
            }
        });
    }

    // Stamp only the office request's selected course(s) — never cascade to unrelated rows.
    window.__syllabiIntakeStampLock = true;
    try {
        matchedEntries.forEach(({ tr }) => { tr.dataset.intakeCourse = '1'; });

        // Uncheck empty DRF rows that are not part of this request (keep prior registered DRF data).
        document.querySelectorAll('#syllabiTableBody tr[data-is-first="true"]').forEach((other) => {
            if (seenTr.has(other)) return;
            const cb = other.querySelector('.syllabi-drf-availability');
            if (!cb || !cb.checked) return;
            const date = String(other.querySelector('input[name="syllabiDrfDate[]"]')?.value || '').trim();
            const fac = String(document.getElementById('syllabiFacultyHidden_' + other.dataset.uid)?.value || '').trim();
            if (date || fac) return;
            cb.checked = false;
            if (typeof window.syncSyllabiDrfRow === 'function') window.syncSyllabiDrfRow(other);
        });

        matchedEntries.forEach(({ tr, courseId }) => {
            // Keep Syllabi / TOS Availability unchecked by default on intake prefill;
            // only DRF Availability is auto-checked below.
            const availCb = tr.querySelector('.syllabi-merged-availability');
            if (availCb) {
                availCb.checked = false;
                if (typeof window.syncSyllabiMergedFields === 'function') {
                    window.syncSyllabiMergedFields(tr.dataset.group);
                }
                if (typeof window.syncSyllabiAvailability === 'function') {
                    window.syncSyllabiAvailability(tr.dataset.group);
                }
            }

            const checkbox = tr.querySelector('.syllabi-drf-availability');
            if (checkbox) {
                checkbox.checked = true;
                if (typeof window.syncSyllabiDrfRow === 'function') {
                    window.syncSyllabiDrfRow(tr);
                }
            }
            if (drfDate) {
                const dateInput = tr.querySelector('input[name="syllabiDrfDate[]"]');
                if (dateInput) {
                    dateInput.disabled = false;
                    dateInput.readOnly = false;
                    dateInput.classList.remove('is-locked');
                    dateInput.value = drfDate;
                }
            }
            const copyGroups = (perCourseCopies && courseId && Array.isArray(perCourseCopies[courseId]) && perCourseCopies[courseId].length)
                ? perCourseCopies[courseId]
                : null;
            if (copyGroups) {
                seedSyllabiIntakeCopyGroups(tr, copyGroups);
            } else {
                const rowOriginators = (perCourseOriginators && courseId && Array.isArray(perCourseOriginators[courseId]) && perCourseOriginators[courseId].length)
                    ? perCourseOriginators[courseId]
                    : originators;
                if (rowOriginators.length) {
                    seedSyllabiIntakeCopyGroups(tr, [rowOriginators]);
                }
            }
        });
    } finally {
        window.__syllabiIntakeStampLock = false;
    }
}

/**
 * Applies office intake syllabi prefill.
 *
 * @param {*} prefill
 */
async function applyOfficeIntakeSyllabiPrefill(prefill) {
    const syl = prefill?.syllabi;
    if (!syl || typeof syl !== 'object') return;

    const collegeSel = document.getElementById('syllabiCollege');
    const programSel = document.getElementById('syllabiProgram');
    const semSel = document.getElementById('syllabiSemester');
    const courseTypeSel = document.getElementById('syllabiCourseType');
    const sySel = document.getElementById('syllabiSchoolYear');
    if (!collegeSel) return;

    const wait = (ms) => new Promise((r) => setTimeout(r, ms));
    const fireChange = (el) => {
        if (!el) return;
        el.dispatchEvent(new Event('change', { bubbles: true }));
    };

    if (typeof loadSyllabiContextDropdowns === 'function') {
        loadSyllabiContextDropdowns();
    }

    const courseType = String(syl.course_type || '').trim();
    if (syl.college_id) {
        collegeSel.value = String(syl.college_id);
        if (courseTypeSel) courseTypeSel.disabled = false;
        fireChange(collegeSel);
        await wait(40);
    }
    if (courseType && courseTypeSel) {
        courseTypeSel.value = courseType;
        fireChange(courseTypeSel);
        await wait(40);
    }
    const targetProgIds = Array.isArray(syl.program_ids) && syl.program_ids.length
        ? syl.program_ids.map((id) => String(id)).filter(Boolean)
        : (syl.program_id ? [String(syl.program_id)] : []);
    if ((syl.program_college_id || syl.college_id) && targetProgIds.length) {
        refreshSyllabiProgramPicker(String(syl.program_college_id || syl.college_id), targetProgIds);
        syncSyllabiProgramIdsHiddens();
        syncSyllabiProgramIdMirror();
        await wait(40);
    }
    if (syl.semester_id && semSel) {
        semSel.disabled = false;
        semSel.value = String(syl.semester_id);
        fireChange(semSel);
        await wait(40);
    }
    if (typeof refreshSyllabiYearLevelDisplay === 'function') {
        const fromCourses = typeof yearLevelsFromCourses === 'function'
            ? yearLevelsFromCourses(typeof catalogCoursesForContext === 'function' ? catalogCoursesForContext() : [])
            : [];
        const allowed = typeof allowedYearLevelsForCourseType === 'function'
            ? allowedYearLevelsForCourseType(courseType)
            : [];
        const reqYears = Array.isArray(syl.year_levels) && syl.year_levels.length
            ? syl.year_levels.map((y) => String(y)).filter(Boolean)
            : (syl.year_level ? [String(syl.year_level)] : []);
        const allYears = [...new Set([...allowed, ...fromCourses, ...reqYears])]
            .filter(Boolean)
            .sort((a, b) => yearLevelSortIndex(a) - yearLevelSortIndex(b));
        // Include all year levels for this registration pack so future requests for other year levels merge cleanly.
        refreshSyllabiYearLevelDisplay(allYears, null);
    }
    if (syl.school_year_id && sySel) {
        sySel.disabled = false;
        sySel.value = String(syl.school_year_id);
        fireChange(sySel);
        await wait(120);
    }

    // Never copy office request title into admin registration title — keep updateSyllabiTitle format.
    if (typeof syllabiTitleManuallyEdited !== 'undefined') {
        syllabiTitleManuallyEdited = false;
    }
    if (typeof updateSyllabiTitle === 'function') {
        updateSyllabiTitle();
    }

    // Lock request context (year level stays editable).
    lockSyllabiContextDropdowns();
    window.__officeIntakeSyllabiLocked = true;

    // Wait for auto-populated course rows, then stamp only the request course.
    await wait(200);
    applyOfficeIntakeSyllabiDrfDefaults(prefill);
    if (typeof updateSyllabiTitle === 'function') updateSyllabiTitle();
    // Rows may populate a moment later after school-year change.
    setTimeout(() => {
        applyOfficeIntakeSyllabiDrfDefaults(prefill);
        if (typeof updateSyllabiTitle === 'function') updateSyllabiTitle();
        if (window.__officeIntakeSyllabiLocked) lockSyllabiContextDropdowns();
    }, 400);
    setTimeout(() => {
        applyOfficeIntakeSyllabiDrfDefaults(prefill);
        if (typeof updateSyllabiTitle === 'function') updateSyllabiTitle();
        if (window.__officeIntakeSyllabiLocked) lockSyllabiContextDropdowns();
    }, 900);
}

// ══════════════════════════════════════════════
// DOCUMENT NO. LOOKUP
// ══════════════════════════════════════════════
function isRevisedDocNoReady(hintEl) {
    const valid = hintEl?.dataset?.valid || '';
    return valid === 'true' || valid === 'renumbered';
}

/**
 * Retrieves and returns revised from doc no.
 */
function getRevisedFromDocNo() {
    const fromInput = document.getElementById('revisedFromDocNo');
    return (fromInput?.value || window.__revisedFromDocNo || '').trim();
}

/**
 * Initializes and sets up doc no lookup.
 *
 * @param {*} revField
 */
function initDocNoLookup(revField) {
    const docNoInput = document.getElementById('masterlistDocNo');
    const hintEl = document.getElementById('docNoHint');
    if (!docNoInput) return;

    let docNoTimer = null;

    docNoInput.addEventListener('input', () => {
        clearTimeout(docNoTimer);
        const docNo = docNoInput.value.trim();

        if (!docNo) {
            handleEmptyDocNo(hintEl, revField);
            return;
        }

        // Revised mode: after linking (via DCN or Masterlist), allow keeping or changing
        // the document number (e.g. CSPC-12 → CSPC-F-13) without losing the link.
        const fromNo = getRevisedFromDocNo();
        if (isRevisedMode() && fromNo) {
            window.__revisedFromDocNo = fromNo;
            if (docNo.toLowerCase() !== fromNo.toLowerCase()) {
                if (hintEl) {
                    hintEl.innerHTML = '<span style="color:#475569"><i class="fa-solid fa-spinner fa-spin"></i> Checking new document number...</span>';
                    hintEl.style.color = '';
                    hintEl.dataset.valid = '';
                }
                setSaveEnabled(false);
                docNoTimer = setTimeout(() => runRenumberedDocNoCheck(docNo, fromNo, hintEl), 500);
                return;
            }
        }

        if (hintEl) {
            hintEl.innerHTML = '<span style="color:#475569"><i class="fa-solid fa-spinner fa-spin"></i> Checking document...</span>';
            hintEl.style.color = '';
            hintEl.dataset.valid = '';
        }

        setSaveEnabled(false);

        docNoTimer = setTimeout(() => runDocNoLookup(docNo, hintEl, revField), 160);
    });
}

/**
 * Handles empty doc no event or response.
 *
 * @param {*} hintEl
 * @param {*} revField
 */
function handleEmptyDocNo(hintEl, revField) {
    window.__revisedComparePreviousUrl = null;
    window.__revisedComparePreviousRev = null;
    window.__revisedFamilyScans = [];
    refreshCompareRevisionButton();

    const preservedFrom = getRevisedFromDocNo();
    if (preservedFrom) {
        window.__revisedFromDocNo = preservedFrom;
    } else {
        window.__revisedFromDocNo = null;
        clearRevisedApprovalContext();
        const fromInput = document.getElementById('revisedFromDocNo');
        if (fromInput) fromInput.value = '';
        if (typeof window.handleApprovalToggle === 'function') {
            window.handleApprovalToggle(false);
        }
    }

    if (isRevisedMode()) {
        if (hintEl) {
            if (preservedFrom) {
                hintEl.innerHTML = '<span style="color:#475569"><i class="fa-solid fa-circle-info"></i> Enter the document number for this revision (linked from <strong>' +
                    escapeHtml(preservedFrom) + '</strong> — keep the same number or assign a new one)</span>';
            } else {
                hintEl.innerHTML = '<span style="color:#475569"><i class="fa-solid fa-circle-info"></i> Pick a document in Documents for Revision (DCN) or enter its number here. You may keep the same number or assign a new one.</span>';
            }
            hintEl.style.color = '';
            hintEl.dataset.valid = '';
        }
        if (revField) {
            revField.value = '';
            revField.readOnly = false;
            revField.style.background = '';
            revField.style.cursor = '';
        }
        setSaveEnabled(false);
    } else {
        docNoDuplicate = false;
        if (hintEl) {
            hintEl.innerHTML = '';
            hintEl.dataset.valid = '';
        }
        setSaveEnabled(true);
    }
}

// NOTE: kept the exact original markup/coloring rules per-branch below,
// since the hint styling differs subtly (span-wrapped vs colored <i> line) between states.
async function runRenumberedDocNoCheck(docNo, fromNo, hintEl) {
    try {
        const docTypeId = document.getElementById('docType').value;
        const subTypeId = document.getElementById('subType').value;
        const excludeRequestId = document.getElementById('requestId')?.value
            || (window.__draftRequestId ? String(window.__draftRequestId) : '');
        const url = '/dcs/register/check-docno?doc_no=' + encodeURIComponent(docNo) +
                    (docTypeId ? '&doc_type_id=' + docTypeId : '') +
                    (subTypeId ? '&sub_type_id=' + subTypeId : '') +
                    '&related_from=' + encodeURIComponent(fromNo) +
                    (excludeRequestId ? '&exclude_request_id=' + encodeURIComponent(excludeRequestId) : '');
        const res = await fetch(url);
        const data = await res.json();
        const revField = document.getElementById('masterlistRevisionNo');

        if (data.exists) {
            // Same lineage (e.g. return to original 2024-323 while linked from 2024-323-2):
            // allowed — uniqueness is per (doc_no, revise_no), not doc_no alone.
            if (data.same_family !== false) {
                applyRevisedDocumentContext(data, { hintEl, revField, forceNextRev: true });
                const docNoInput = document.getElementById('masterlistDocNo');
                if (docNoInput) docNoInput.value = docNo;
                window.__revisedFromDocNo = fromNo;
                const fromInput = document.getElementById('revisedFromDocNo');
                if (fromInput) fromInput.value = fromNo;

                if (hintEl) {
                    hintEl.innerHTML = '<i class="fa-solid fa-circle-check"></i> Using existing number <strong>' +
                        escapeHtml(docNo) + '</strong> (linked from <strong>' +
                        escapeHtml(fromNo) + '</strong>). Suggested Rev ' +
                        escapeHtml(String(data.next_rev ?? '')) + '.';
                    hintEl.style.color = '#16a34a';
                    hintEl.dataset.valid = 'renumbered';
                }
                setSaveEnabled(true);
                scheduleRevNoCheck();
                return;
            }

            if (hintEl) {
                hintEl.innerHTML = '<i class="fa-solid fa-circle-exclamation"></i> Document number <strong>' +
                    escapeHtml(docNo) + '</strong> is already registered under a different document family. Choose a different number for this revision.';
                hintEl.style.color = '#dc2626';
                hintEl.dataset.valid = 'duplicate';
            }
            setSaveEnabled(false);
            return;
        }

        if (hintEl) {
            hintEl.innerHTML = '<i class="fa-solid fa-circle-check"></i> Changed from <strong>' +
                escapeHtml(fromNo) + '</strong> to <strong>' + escapeHtml(docNo) + '</strong>.' +
                '<br><span style="font-weight:400;font-size:11px;">Previous details kept; original number stays linked.</span>';
            hintEl.style.color = '#16a34a';
            hintEl.dataset.valid = 'renumbered';
        }
        setSaveEnabled(true);
        scheduleRevNoCheck();
    } catch (e) {
        console.error('Renumbered doc-no check failed:', e);
        if (hintEl) {
            hintEl.innerHTML = '<i class="fa-solid fa-circle-info"></i> Document number changed from <strong>' +
                escapeHtml(fromNo) + '</strong>. Save will use the new number for this revision.';
            hintEl.style.color = '#0369a1';
            hintEl.dataset.valid = 'renumbered';
        }
        setSaveEnabled(true);
        scheduleRevNoCheck();
    }
}

/**
 * Runs doc no lookup.
 *
 * @param {*} docNo
 * @param {*} hintEl
 * @param {*} revField
 */
async function runDocNoLookup(docNo, hintEl, revField) {
    try {
        const docTypeId = document.getElementById('docType').value;
        const subTypeId = document.getElementById('subType').value;
        const excludeRequestId = document.getElementById('requestId')?.value
            || (window.__draftRequestId ? String(window.__draftRequestId) : '');
        const duplicateOnly = !isRevisedMode() ? '&duplicate_only=1' : '';
        const url = '/dcs/register/check-docno?doc_no=' + encodeURIComponent(docNo) +
                    (docTypeId ? '&doc_type_id=' + docTypeId : '') +
                    (subTypeId ? '&sub_type_id=' + subTypeId : '') +
                    (excludeRequestId ? '&exclude_request_id=' + encodeURIComponent(excludeRequestId) : '') +
                    duplicateOnly;
        const res = await fetch(url);
        const data = await res.json();

        if (isRevisedMode()) {
            applyRevisedModeLookupResult(data, hintEl, revField);
        } else {
            applyNewModeLookupResult(data, hintEl, revField);
        }
    } catch (e) {
        console.error('DocNo lookup failed:', e);
        if (!isRevisedMode()) setSaveEnabled(true);
    }
}

/**
 * Applies revised document context.
 *
 * @param {*} data
 * @param {*} options
 */
function applyRevisedDocumentContext(data, options = {}) {
    const { docNo, hintEl, revField } = options;
    const revFieldEl = revField || document.getElementById('masterlistRevisionNo');
    const hint = hintEl !== undefined ? hintEl : document.getElementById('docNoHint');

    if (docNo !== undefined && docNo !== null) {
        const docNoInput = document.getElementById('masterlistDocNo');
        if (docNoInput) docNoInput.value = docNo;
        window.__revisedFromDocNo = docNo;
        const fromInput = document.getElementById('revisedFromDocNo');
        if (fromInput) fromInput.value = docNo;
    }

    const effectiveDocNo = (docNo ?? document.getElementById('masterlistDocNo')?.value ?? '').trim();

    if (revFieldEl) {
        if (isRecurringMode()) {
            const keep = data.latest_rev ?? data.revise_no ?? 0;
            lockRecurRevisionField(keep);
        } else {
        // Keep a manually typed Rev; only suggest next when the field is empty / not user-pinned.
        const userPinned = revFieldEl.dataset.userEdited === 'true'
            && String(revFieldEl.value || '').trim() !== '';
        if (!userPinned && (options.forceNextRev || !String(revFieldEl.value || '').trim())) {
            revFieldEl.value = data.next_rev;
            revFieldEl.dataset.userEdited = '';
        }
        revFieldEl.readOnly = false;
        revFieldEl.style.background = '';
        revFieldEl.style.cursor = '';
        revFieldEl.removeAttribute('min');
        revFieldEl.setAttribute('title', 'Suggested: Rev ' + data.next_rev + ' (family latest is ' + data.latest_rev + '). Gap fills are allowed only if that Rev is unused in the family.');
        }
        scheduleRevNoCheck();
    }

    const titleField = document.getElementById('masterlistDocTitle');
    const isRecurringSyllabi = isRecurringMode() && window.__isSyllabiMode && !!data.recurring_syllabi;
    if (titleField && data.latest_title && !isRecurringSyllabi) {
        titleField.value = data.latest_title;
        titleField.readOnly = false;
    }
    const drfTitleField = document.getElementById('drfTitle');
    if (drfTitleField && data.latest_title && !String(drfTitleField.value || '').trim()) {
        drfTitleField.value = data.latest_title;
    }

    // Non-date masterlist fields from previous revision
    const pagesField = document.getElementById('masterlistNoOfPages');
    if (pagesField && (data.latest_no_pages !== null && data.latest_no_pages !== undefined)
        && !String(pagesField.value || '').trim()) {
        pagesField.value = data.latest_no_pages;
    }

    // Keywords are NOT copied on revise — user enters new keywords for this revision

    window.__syncingSourceUnits = true;
    try {
        if (window.__sourceWidgets.masterlist) {
            window.__sourceWidgets.masterlist.reset();
            if (data.latest_source_unit) {
                window.__sourceWidgets.masterlist.seedFromString(data.latest_source_unit, true);
            }
        }

        if (window.__sourceWidgets.masterlistOriginator) {
            window.__sourceWidgets.masterlistOriginator.reset();
            if (data.latest_originator) {
                window.__sourceWidgets.masterlistOriginator.seedFromString(data.latest_originator, true);
            }
        }
    } finally {
        window.__syncingSourceUnits = false;
    }

    if (window.__sourceWidgets.masterlist) {
        syncSourceUnitsAcrossSections([...window.__sourceWidgets.masterlist.selected], 'masterlist');
    }

    if (data.latest_related_documents && data.latest_related_documents.length > 0 && relatedDocsSelected.length === 0) {
        relatedDocsSelected = data.latest_related_documents.slice();
        renderRelatedDocsChips();
    }

    window.__revisedFamilyScans = Array.isArray(data.revision_scans) ? data.revision_scans : [];
    resolveRevisedComparePrevious();

    if (isRecurringMode()) {
        seedRecurDistributionOffices(data.latest_distribution_offices || []);
    } else if (data.latest_distribution_offices && data.latest_distribution_offices.length > 0) {
        // The new revision is distributed to the same offices. Retrieval is not required first.
        seedRevisedDistributionOffices(data.latest_distribution_offices, 'distBody', 'totalDistCopies');
        if (tableIsEmpty('retrievalBody')) {
            data.latest_distribution_offices.forEach(o => {
                seedRetrievalOfficeRow('retrievalBody', 'totalRetrievalCopies', o.office_id, o.office_name, o.copies, 'pending');
            });
            updateTotal('totalRetrievalCopies', 'retrievalBody');
        }
    }

    // Offices retrieved on a prior cycle but not on latest distribution still need a Pending row.
    if (!isRecurringMode() && data.already_retrieved_offices && data.already_retrieved_offices.length > 0) {
        data.already_retrieved_offices.forEach(o => {
            seedRetrievalOfficeRow(
                'retrievalBody', 'totalRetrievalCopies',
                o.office_id, o.office_name, o.copies || 1, 'pending'
            );
        });
        updateTotal('totalRetrievalCopies', 'retrievalBody');
    }

    // Prefill only applies in Revise mode — open Retrieval when offices were seeded.
    if (isRevisedMode() && !isRecurringMode() && !tableIsEmpty('retrievalBody')) {
        const retCb = document.querySelector('#dynamicCheckboxes input[name="checklists[]"][value="4"]');
        if (retCb) {
            retCb.checked = true;
            retCb.dataset.lastChecked = 'true';
            if (!retCb.disabled) toggleSection(4, true);
            else {
                const retSection = document.getElementById('section-4');
                if (retSection) retSection.style.display = 'block';
            }
        } else {
            const retSection = document.getElementById('section-4');
            if (retSection) retSection.style.display = 'block';
        }
    }

    applyRevisedApprovalFromPrevious(data);

    if (hint) {
        hint.innerHTML = '<i class="fa-solid fa-circle-check"></i> Document found. Keep <strong>' +
            escapeHtml(effectiveDocNo) + '</strong> or renumber — details prefilled (dates blank).';
        hint.style.color = '#16a34a';
        hint.dataset.valid = 'true';
    }

    document.getElementById('uploadScannedCopy')?.dispatchEvent(new Event('change'));
    window.DCSScanNamePreview?.update();

    if (isRecurringMode() && data.recurring_syllabi && typeof applyRecurringSyllabiContext === 'function') {
        applyRecurringSyllabiContext(data.recurring_syllabi);
    }
}

function setRecurSyllabiBanner(message, isError) {
    const section = document.getElementById('section-syllabi');
    const body = section ? (section.querySelector('.reg-card-body') || section) : null;
    if (!body) return;
    let banner = document.getElementById('recurSyllabiBanner');
    if (!message) {
        if (banner) banner.remove();
        return;
    }
    if (!banner) {
        banner = document.createElement('div');
        banner.id = 'recurSyllabiBanner';
        banner.style.cssText = 'margin:0 0 12px;padding:10px 14px;border-radius:8px;font-size:13px;line-height:1.45;border:1px solid;';
        body.prepend(banner);
    }
    if (isError) {
        banner.style.background = '#fef2f2';
        banner.style.borderColor = '#fecaca';
        banner.style.color = '#991b1b';
    } else {
        banner.style.background = '#eff6ff';
        banner.style.borderColor = '#bfdbfe';
        banner.style.color = '#1e40af';
    }
    banner.textContent = message;
}

function lockRecurSyllabiContextDropdowns() {
    ['syllabiCollege', 'syllabiCourseType', 'syllabiSemester', 'syllabiSchoolYear'].forEach((id) => {
        const el = document.getElementById(id);
        if (!el) return;
        const name = el.getAttribute('name');
        let hidden = document.getElementById(id + '__locked');
        if (name) {
            if (!hidden) {
                hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.id = id + '__locked';
                el.insertAdjacentElement('afterend', hidden);
            }
            hidden.name = name;
            hidden.value = el.value;
            el.removeAttribute('name');
        } else if (hidden) {
            hidden.value = el.value;
        }
        el.disabled = true;
        el.setAttribute('disabled', 'disabled');
        el.classList.add('reg-field-locked');
    });
    window.__recurSyllabiLocked = true;
    if (window.__officeIntakeSyllabiLocked && typeof lockSyllabiContextDropdowns === 'function') {
        lockSyllabiContextDropdowns();
    }
}

function clearRecurringSyllabiLock() {
    window.__recurSyllabiLocked = false;
    setRecurSyllabiBanner('', false);
    if (!window.__officeIntakeSyllabiLocked) {
        ['syllabiCollege', 'syllabiCourseType', 'syllabiSemester', 'syllabiSchoolYear'].forEach((id) => {
            const el = document.getElementById(id);
            const hidden = document.getElementById(id + '__locked');
            if (el) {
                if (hidden && hidden.name) {
                    el.setAttribute('name', hidden.name);
                    hidden.remove();
                }
                el.classList.remove('reg-field-locked');
                el.disabled = false;
                el.removeAttribute('disabled');
            }
        });
        if (typeof syncSyllabiContextCascade === 'function') {
            syncSyllabiContextCascade();
        }
    }
}

async function applyRecurringSyllabiContext(recurSyl) {
    if (!recurSyl || typeof recurSyl !== 'object') return;
    if (window.__officeIntakeSyllabiLocked) return;

    if (recurSyl.missing_next_school_year_message) {
        setRecurSyllabiBanner(String(recurSyl.missing_next_school_year_message), true);
        if (typeof setSaveEnabled === 'function') setSaveEnabled(false);
        const hint = document.getElementById('docNoHint');
        if (hint) {
            hint.textContent = String(recurSyl.missing_next_school_year_message);
            hint.style.color = '#dc2626';
            hint.dataset.valid = 'false';
        }
        return;
    }

    const collegeSel = document.getElementById('syllabiCollege');
    const courseTypeSel = document.getElementById('syllabiCourseType');
    const semSel = document.getElementById('syllabiSemester');
    const sySel = document.getElementById('syllabiSchoolYear');
    if (!collegeSel) return;

    const wait = (ms) => new Promise((r) => setTimeout(r, ms));
    const fireChange = (el) => {
        if (!el) return;
        el.dispatchEvent(new Event('change', { bubbles: true }));
    };

    clearRecurringSyllabiLock();
    if (typeof loadSyllabiContextDropdowns === 'function') {
        loadSyllabiContextDropdowns();
    }

    if (recurSyl.college_id) {
        collegeSel.disabled = false;
        collegeSel.value = String(recurSyl.college_id);
        fireChange(collegeSel);
        await wait(30);
    }
    if (recurSyl.course_type && courseTypeSel) {
        courseTypeSel.disabled = false;
        courseTypeSel.value = String(recurSyl.course_type);
        fireChange(courseTypeSel);
        await wait(30);
    }
    const targetProgIds = Array.isArray(recurSyl.program_ids)
        ? recurSyl.program_ids.map((id) => String(id)).filter(Boolean)
        : [];
    if (recurSyl.college_id && targetProgIds.length && typeof refreshSyllabiProgramPicker === 'function') {
        refreshSyllabiProgramPicker(String(recurSyl.college_id), targetProgIds);
        if (typeof syncSyllabiProgramIdsHiddens === 'function') syncSyllabiProgramIdsHiddens();
        if (typeof syncSyllabiProgramIdMirror === 'function') syncSyllabiProgramIdMirror();
        await wait(30);
    }
    if (recurSyl.semester_id && semSel) {
        semSel.disabled = false;
        semSel.value = String(recurSyl.semester_id);
        fireChange(semSel);
        await wait(30);
    }
    if (recurSyl.next_school_year_id && sySel) {
        sySel.disabled = false;
        sySel.value = String(recurSyl.next_school_year_id);
        fireChange(sySel);
        await wait(80);
    }

    lockRecurSyllabiContextDropdowns();
    setTimeout(() => {
        if (window.__recurSyllabiLocked) lockRecurSyllabiContextDropdowns();
    }, 150);
    setTimeout(() => {
        if (window.__recurSyllabiLocked) lockRecurSyllabiContextDropdowns();
    }, 450);

    if (typeof syllabiTitleManuallyEdited !== 'undefined') {
        syllabiTitleManuallyEdited = false;
    }
    if (typeof updateSyllabiTitle === 'function') {
        updateSyllabiTitle();
    }
    const prevSy = String(recurSyl.school_year || '').trim();
    const nextSy = String(recurSyl.next_school_year || recurSyl.expected_next_school_year || '').trim();
    setRecurSyllabiBanner(
        'Recurring from S/Y ' + (prevSy || 'previous') + ' → S/Y ' + (nextSy || 'next')
        + '. College, course type, semester, and next school year are locked; only courses for S/Y ' + (nextSy || 'the next school year') + ' are shown.',
        false
    );
}

/**
 * Sync Approval radios + Approval Details section from the previous registration.
 * - Previous Applicable  → Applicable checked, Approval Details shown (body/no filled, date blank)
 * - Previous Not Applicable / unknown → Not Applicable, Approval Details hidden
 * User may still switch Applicable ↔ Not Applicable manually after that.
 */
function applyRevisedApprovalFromPrevious(data) {
    if (!data) return;

    window.__revisedApprovalContext = {
        latest_approval_status: data.latest_approval_status ?? null,
        latest_approval_body_id: data.latest_approval_body_id ?? null,
        latest_approval_no: data.latest_approval_no ?? null,
    };

    const status = String(data.latest_approval_status || '').toLowerCase();
    const isApplicable = status === 'applicable';

    const applicableRadio = document.querySelector('input[name="approval_status"][value="applicable"]');
    const notApplicableRadio = document.querySelector('input[name="approval_status"][value="not_applicable"]');
    if (!applicableRadio || !notApplicableRadio) return;

    applicableRadio.disabled = false;
    notApplicableRadio.disabled = false;

    applicableRadio.checked = isApplicable;
    notApplicableRadio.checked = !isApplicable;

    if (typeof window.handleApprovalToggle === 'function') {
        window.handleApprovalToggle(isApplicable);
    } else {
        const approval = document.getElementById('section-approval');
        if (approval) approval.style.display = isApplicable ? 'block' : 'none';
    }

    const bodySelect = document.getElementById('approvalBody');
    const approvalNo = document.getElementById('approvalNo');
    const approvalDate = document.getElementById('approvalDate');

    if (isApplicable) {
        if (bodySelect && data.latest_approval_body_id != null && data.latest_approval_body_id !== '') {
            const want = String(data.latest_approval_body_id);
            // Ensure option exists before selecting
            const hasOption = Array.from(bodySelect.options).some(o => String(o.value) === want);
            if (hasOption) {
                bodySelect.value = want;
                bodySelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }
        if (approvalNo && data.latest_approval_no) {
            approvalNo.value = data.latest_approval_no;
        }
        // Never carry over previous approval date
        if (approvalDate) approvalDate.value = '';
    } else {
        if (bodySelect) bodySelect.selectedIndex = 0;
        if (approvalNo) approvalNo.value = '';
        if (approvalDate) approvalDate.value = '';
    }
}

/**
 * Clears and resets revised approval context.
 */
function clearRevisedApprovalContext() {
    window.__revisedApprovalContext = null;
}

/**
 * Applies revised mode lookup result.
 *
 * @param {*} data
 * @param {*} hintEl
 * @param {*} revField
 */
function applyRevisedModeLookupResult(data, hintEl, revField) {
    if (data.exists) {
        setSaveEnabled(true);
        const lookedUpNo = (document.getElementById('masterlistDocNo')?.value || '').trim();
        applyRevisedDocumentContext(data, { docNo: lookedUpNo, hintEl, revField, forceNextRev: true });
    } else {
        setSaveEnabled(false);
        window.__revisedComparePreviousUrl = null;
        window.__revisedComparePreviousRev = null;
        window.__revisedFamilyScans = [];
        refreshCompareRevisionButton();
        window.__revisedFromDocNo = null;
        clearRevisedApprovalContext();
        const fromInput = document.getElementById('revisedFromDocNo');
        if (fromInput) fromInput.value = '';

        // Hide Approval Details until a valid previous document is linked
        const applicableRadio = document.querySelector('input[name="approval_status"][value="applicable"]');
        const notApplicableRadio = document.querySelector('input[name="approval_status"][value="not_applicable"]');
        if (notApplicableRadio) notApplicableRadio.checked = true;
        if (applicableRadio) applicableRadio.checked = false;
        if (typeof window.handleApprovalToggle === 'function') {
            window.handleApprovalToggle(false);
        } else {
            const approval = document.getElementById('section-approval');
            if (approval) approval.style.display = 'none';
        }

        if (revField && isRecurringMode()) {
            lockRecurRevisionField();
        } else if (revField) {
            revField.value = '';
            revField.readOnly = false;
            revField.classList.remove('reg-rev-locked');
            revField.style.background = '';
            revField.style.cursor = '';
        }

        if (hintEl) {
            const icon = data.wrong_type ? 'fa-triangle-exclamation' : 'fa-circle-exclamation';
            const color = data.wrong_type ? '#d97706' : '#dc2626';
            hintEl.innerHTML = '<i class="fa-solid ' + icon + '"></i> ' + escapeHtml(data.message || '') +
                '<br><span style="font-weight:400;font-size:11px;">You cannot save until you enter a valid document number.</span>';
            hintEl.style.color = color;
            hintEl.dataset.valid = data.wrong_type ? 'wrong_type' : 'not_found';
        }
    }
}

/**
 * Checks whether shared syllabi form condition is met.
 */
function isSharedSyllabiForm() {
    if (window.__isSyllabiMode) return true;
    const subTypeId = document.getElementById('subType')?.value;
    if (subTypeId && typeof isSyllabiLikeSubType === 'function' && isSyllabiLikeSubType(subTypeId)) return true;
    const typed = String(document.getElementById('masterlistDocNo')?.value || '').trim();
    return /^CSPC-F-COL-13$/i.test(typed) || /^CSPC-F-COL-16$/i.test(typed);
}

/**
 * Applies new mode lookup result.
 *
 * @param {*} data
 * @param {*} hintEl
 * @param {*} revField
 */
function applyNewModeLookupResult(data, hintEl, revField) {
    const allowDup = document.getElementById('allowDuplicateDocNo')?.value === '1';
    // User already chose "Keep this number anyway" — never reopen the draft/duplicate modal.
    if (allowDup && (data.exists || data.draft_exists || data.draft_only)) {
        docNoDuplicate = false;
        revNoDuplicate = false;
        setSaveEnabled(true);
        if (typeof syncRevisionNumberEditable === 'function') syncRevisionNumberEditable();
        if (hintEl) {
            hintEl.innerHTML = '<i class="fa-solid fa-circle-check"></i> This number will be saved as another registration, not a revision.';
            hintEl.style.color = '#16a34a';
            hintEl.dataset.valid = 'duplicate-copy';
        }
        if (revField && (revField.value === '' || revField.value == null)) {
            revField.value = '0';
        }
        return;
    }
    if (data.exists || data.draft_exists || data.draft_only) {
        docNoDuplicate = true;
        setSaveEnabled(false);
        const revHint = document.getElementById('revNoHint');
        if (revHint) {
            revHint.innerHTML = '';
            revHint.style.color = '';
            revHint.dataset.valid = '';
        }

        const draftOnly = !!(data.draft_only || (data.draft_exists && !data.exists));
        if (hintEl) {
            hintEl.innerHTML = '<i class="fa-solid fa-circle-exclamation"></i> ' +
                (draftOnly
                    ? 'This document number is already used in a draft. Choose the next free number, open that draft, or keep this number as another copy.'
                    : 'This document number is already registered. Choose the next free number, insert into this group, or register another copy.') +
                '<br><span style="font-weight:400;font-size:11px;">You cannot save until you pick an option or enter a unique number.</span>';
            hintEl.style.color = '#dc2626';
            hintEl.dataset.valid = draftOnly ? 'draft_duplicate' : 'duplicate';
        }
        if (typeof window.openDocNoInsertModal === 'function') {
            window.openDocNoInsertModal(data);
        }
        /**
         * Marks doc no insert ready.
         */
        window.markDocNoInsertReady = function () {
            docNoDuplicate = false;
            setSaveEnabled(true);
            if (typeof syncRevisionNumberEditable === 'function') syncRevisionNumberEditable();
        };
    } else if (data.wrong_type) {
        docNoDuplicate = false;
        setSaveEnabled(true);
        if (hintEl) {
            hintEl.innerHTML = '<i class="fa-solid fa-triangle-exclamation"></i> ' + escapeHtml(data.message || '') +
                '<br><span style="font-weight:400;font-size:11px;">This number is registered under a different document type. You may continue.</span>';
            hintEl.style.color = '#d97706';
            hintEl.dataset.valid = 'different_type';
        }
    } else {
        docNoDuplicate = false;
        setSaveEnabled(true);
        if (hintEl) {
            hintEl.innerHTML = '<i class="fa-solid fa-circle-check"></i> Document number is available.';
            hintEl.style.color = '#16a34a';
            hintEl.dataset.valid = 'available';
        }
        // Number is free — clear any stale "Rev 0 is taken" from a previous number.
        if (typeof clearRevNoHint === 'function') {
            clearRevNoHint();
        }
        if (typeof syncRevisionNumberEditable === 'function') {
            syncRevisionNumberEditable();
        }
        if (typeof scheduleRevNoCheck === 'function') {
            scheduleRevNoCheck();
        }
    }
}

/** Revision No. stays editable except Recurring (keeps the selected document's Rev). */
function syncRevisionNumberEditable() {
    const revField = document.getElementById('masterlistRevisionNo');
    if (!revField || revField.disabled) return;

    if (typeof isRecurringMode === 'function' && isRecurringMode()) {
        if (typeof lockRecurRevisionField === 'function') lockRecurRevisionField();
        return;
    }

    revField.readOnly = false;
    revField.classList.remove('reg-rev-locked');
    revField.style.background = '';
    revField.style.cursor = '';
    if (revField.value === '' || revField.value == null) {
        revField.value = '0';
    }
}

// ══════════════════════════════════════════════
// REVISION MODE HELPERS
// ══════════════════════════════════════════════
function isRecurringMode() {
    const hidden = document.getElementById('registrationMode');
    return hidden && hidden.value === 'recurring';
}

/**
 * Checks whether revised mode condition is met.
 */
function isRevisedMode() {
    const hidden = document.getElementById('registrationMode');
    return hidden && (hidden.value === 'revised' || hidden.value === 'recurring');
}

/** CSPC + type-code prefixes (dept/control # left for the user). Manuals/Policy skipped. */
const DOC_NO_PREFIX_BY_NAME = {
    'forms': 'CSPC-F-',
    'logbooks': 'CSPC-LB-',
    'work instructions': 'CSPC-WI-',
    'quality objectives': 'CSPC-QO-',
    'fmea': 'CSPC-FMEA-',
};

/**
 * Resolves selected doc type name.
 */
function resolveSelectedDocTypeName() {
    const subTypeId = document.getElementById('subType')?.value;
    const docTypeId = document.getElementById('docType')?.value;
    if (subTypeId) {
        const sub = (allDocTypes || []).find(d => String(d.doc_type_id) === String(subTypeId));
        return (sub?.doc_type_name || '').trim();
    }
    if (!docTypeId) return '';
    const hasChildren = (allDocTypes || []).some(d => String(d.parent_id) === String(docTypeId));
    if (hasChildren) return '';
    const parent = (allDocTypes || []).find(d => String(d.doc_type_id) === String(docTypeId));
    return (parent?.doc_type_name || '').trim();
}

const SYLLABI_FORM_DOC_NO = 'CSPC-F-COL-13';
const TOS_FORM_DOC_NO = 'CSPC-F-COL-16';

/**
 * Checks whether fixed form doc no condition is met.
 *
 * @param {*} value
 */
function isFixedFormDocNo(value) {
    const text = String(value || '').trim().toUpperCase();
    return text === SYLLABI_FORM_DOC_NO || text === TOS_FORM_DOC_NO;
}

/**
 * Docs no prefix for selection.
 */
function docNoPrefixForSelection() {
    const name = resolveSelectedDocTypeName().toLowerCase();
    if (name.includes('tos') || name.includes('rubric')) return TOS_FORM_DOC_NO;
    const subTypeId = document.getElementById('subType')?.value;
    if (subTypeId && typeof isSyllabiLikeSubType === 'function' && isSyllabiLikeSubType(subTypeId)) {
        return SYLLABI_FORM_DOC_NO;
    }
    if (!name) return null;
    if (name.includes('syllab')) return SYLLABI_FORM_DOC_NO;
    return DOC_NO_PREFIX_BY_NAME[name] || null;
}

/**
 * Renders and synchronizes document number lock in the DOM.
 */
function syncDocumentNumberLock() {
    const input = document.getElementById('masterlistDocNo');
    if (!input) return;
    // Syllabi / TOS / other types: Document No. stays editable (prefix may still autofill).
    input.readOnly = false;
    input.style.background = '';
    input.style.cursor = '';
}

/**
 * Renders and synchronizes doc no prefix hint in the DOM.
 */
function updateDocNoPrefixHint() {
    const hint = document.getElementById('docNoPrefixHint');
    if (!hint) return;
    hint.textContent = '';
    hint.style.display = 'none';
}

/**
 * Clears and resets doc no availability hint.
 */
function clearDocNoAvailabilityHint() {
    const hintEl = document.getElementById('docNoHint');
    if (!hintEl) return;
    hintEl.innerHTML = '';
    hintEl.style.color = '';
    hintEl.dataset.valid = '';
    docNoDuplicate = false;
}

/**
 * Checks whether autofill doc no condition is met.
 */
function canAutofillDocNo() {
    if (isRevisedMode()) return false;
    if (window.__requireDraftForDocNoAutofill) return !!window.__isDraftDoc;
    return true;
}

/**
 * Maybes autofill doc no.
 */
function maybeAutofillDocNo() {
    if (!canAutofillDocNo()) return;
    const finish = () => {
        syncDocumentNumberLock();
        if (typeof window.refreshDocNoSuggestion === 'function') window.refreshDocNoSuggestion();
    };
    const input = document.getElementById('masterlistDocNo');
    if (!input) return;

    const prefix = docNoPrefixForSelection();
    const current = input.value.trim();
    const priorAuto = (input.dataset.autodocno || '').trim();
    const canOverwrite = current === '' || (priorAuto !== '' && current === priorAuto);

    if (!prefix) {
        // Type/subtype has no auto prefix — clear leftover auto value + availability message.
        if (canOverwrite) {
            if (current !== '' || priorAuto) {
                input.value = '';
                delete input.dataset.autodocno;
                updateDocNoPrefixHint('');
            }
            clearDocNoAvailabilityHint();
        } else if (current === '') {
            clearDocNoAvailabilityHint();
        }
        finish();
        return;
    }

    if (!canOverwrite) {
        finish();
        return;
    }

    input.value = prefix;
    input.dataset.autodocno = prefix;
    updateDocNoPrefixHint(prefix);
    if (isFixedFormDocNo(prefix)) {
        input.dispatchEvent(new Event('input'));
        finish();
        return;
    }
    // Incomplete prefix only — clear stale availability; don't run check-docno yet.
    clearDocNoAvailabilityHint();
    finish();
}

/** Checklist 4 = Document Retrieval — only for revised documents.
 *  Checklist 2 = DCN — only when the selected type/subtype allows revision.
 */
function filterChecklistsForMode(checklists) {
    let list = Array.isArray(checklists) ? checklists : [];
    if (isRecurringMode()) {
        const names = {
            1: 'Document Request Form',
            3: 'Masterlist Registration',
            5: 'Document Distribution',
        };
        const byId = {};
        list.forEach(c => { byId[parseInt(c.checklist_id, 10)] = c; });
        return [1, 3, 5].map(id => byId[id] || { checklist_id: id, checklist_name: names[id] });
    }
    if (!isRevisedMode()) {
        list = list.filter(c => parseInt(c.checklist_id, 10) !== 4);
    }
    return list;
}

/** External / Forms / Logbooks (parent types with no sub-type). */
function isLeafExternalFormsLogbookDocType() {
    const docTypeId = document.getElementById('docType')?.value;
    if (!docTypeId) return false;
    const t = (allDocTypes || []).find(d => String(d.doc_type_id) === String(docTypeId));
    if (!t || t.parent_id) return false;
    const name = String(t.doc_type_name || '').trim().toLowerCase();
    return name === 'external' || name.startsWith('external')
        || name === 'forms' || name.startsWith('form')
        || name === 'logbooks' || name.includes('logbook');
}

/**
 * Visible checklist set:
 * - New External/Forms/Logbooks: DRF (optional), Masterlist, Distribution
 * - Revised External/Forms/Logbooks: DCN, DRF (unchecked), Masterlist, Retrieval, Distribution
 * - Other types: version list (Retrieval only when revised)
 */
function filterChecklistsForDocType(checklists) {
    let list = filterChecklistsForMode(checklists);
    if (isRecurringMode()) {
        const order = { 1: 0, 3: 1, 5: 2 };
        return list.slice().sort((a, b) =>
            (order[parseInt(a.checklist_id, 10)] ?? 99) - (order[parseInt(b.checklist_id, 10)] ?? 99)
        );
    }
    if (!isLeafExternalFormsLogbookDocType()) return list;
    const allowed = isRevisedMode()
        ? new Set([1, 2, 3, 4, 5])
        : new Set([1, 3, 5]);
    list = list.filter(c => allowed.has(parseInt(c.checklist_id, 10)));
    if (isRevisedMode()) {
        // Revised leaf order: DCN → DRF → Masterlist → Retrieval → Distribution
        const order = { 2: 0, 1: 1, 3: 2, 4: 3, 5: 4 };
        list = list.slice().sort((a, b) =>
            (order[parseInt(a.checklist_id, 10)] ?? 99) - (order[parseInt(b.checklist_id, 10)] ?? 99)
        );
    }
    return list;
}

/** Version type is chosen by the user for every document type. */
function syncNonRevisableTypeUi() {
    return;
}

/**
 * Clears and resets retrieval section.
 */
function clearRetrievalSection() {
    const section = document.getElementById('section-4');
    if (section) section.style.display = 'none';

    ['retrievalFormDate', 'retrievalFormTime', 'retrievalDate', 'retrievalTime',
        'retrievalTimeSpentDisplay', 'retrievalTimeSpent', 'retrievalRemarks'].forEach(id => {
        const el = document.getElementById(id);
        if (!el) return;
        if (el.type === 'file') {
            el.value = '';
            return;
        }
        el.value = '';
    });

    const body = document.getElementById('retrievalBody');
    if (body) body.innerHTML = emptyOfficeRowHTML('retrievalBody');
    const hidden = document.getElementById('retrievalRetrievedHidden');
    if (hidden) hidden.innerHTML = '';
    const total = document.getElementById('totalRetrievalCopies');
    if (total) total.textContent = '0';
}

/**
 * Renders and synchronizes retrieval for mode in the DOM.
 */
function syncRetrievalForMode() {
    const docTypeSelected = String(document.getElementById('docType')?.value || '').trim() !== '';

    if (!isRevisedMode()) {
        clearRetrievalSection();
        // Drop retrieval checkbox if it was rendered for a prior version selection.
        document.querySelectorAll('#dynamicCheckboxes input[name="checklists[]"][value="4"]').forEach(cb => {
            cb.checked = false;
            cb.dataset.lastChecked = 'false';
            const label = cb.closest('label');
            if (label) label.remove();
        });
        return;
    }

    // Version just changed and Document Type was cleared — refresh checklist
    // options only. Do NOT re-show form sections from a prior selection.
    if (!docTypeSelected) {
        if (window.__lastVersionChecklists && window.__lastVersionChecklists.length) {
            const container = document.getElementById('dynamicCheckboxes');
            const hasRetrieval = container?.querySelector('input[name="checklists[]"][value="4"]');
            if (!hasRetrieval) {
                renderChecklists(window.__lastVersionChecklists, true);
            }
        }
        clearRetrievalSection();
        return;
    }

    // Re-include retrieval checklist when switching into revised mode.
    if (window.__lastVersionChecklists && window.__lastVersionChecklists.length) {
        const container = document.getElementById('dynamicCheckboxes');
        const hasRetrieval = container?.querySelector('input[name="checklists[]"][value="4"]');
        if (!hasRetrieval) {
            const wasEnabled = !!container?.querySelector('input[type="checkbox"]:not([disabled])');
            const checkedIds = [...(container?.querySelectorAll('input[name="checklists[]"]:checked') || [])]
                .map(cb => parseInt(cb.value, 10));
            renderChecklists(window.__lastVersionChecklists, !wasEnabled);
            container?.querySelectorAll('input[name="checklists[]"]').forEach(cb => {
                const id = parseInt(cb.value, 10);
                const on = checkedIds.includes(id);
                cb.checked = on;
                cb.dataset.lastChecked = on ? 'true' : 'false';
                if (wasEnabled) cb.disabled = false;
                toggleSection(id, on);
            });
        }
    }
}

/**
 * Renders and synchronizes registration mode in the DOM.
 */
function updateRegistrationMode() {
    const sel = document.getElementById('versionType');
    const hidden = document.getElementById('registrationMode');
    if (!sel || !hidden) return;

    if (!String(sel.value || '').trim()) {
        hidden.value = 'new';
        applyRevisionMode();
        return;
    }

    const text = sel.options[sel.selectedIndex]?.text?.toLowerCase() || '';
    let mode = 'new';
    if (text.includes('recur')) {
        mode = 'recurring';
    } else if (text.includes('revised') || text.includes('revision') || text.includes('revise')) {
        mode = 'revised';
    }

    hidden.value = mode;
    applyRevisionMode();
}

/**
 * Applies revision mode.
 */
function applyRevisionMode() {
    syncRecurFinder();
    const revField = document.getElementById('masterlistRevisionNo');
    const hintEl = document.getElementById('docNoHint');

    if (isRecurringMode()) {
        lockRecurRevisionField();
        if (hintEl && !String(document.getElementById('masterlistDocNo')?.value || '').trim()) {
            hintEl.innerHTML = '';
            hintEl.style.color = '';
            hintEl.dataset.valid = '';
        }
        syncRecurFinder();
        setSaveEnabled(false);
        const docNo = document.getElementById('masterlistDocNo')?.value.trim();
        if (docNo) {
            runDocNoLookup(docNo, hintEl, revField);
        }
        return;
    }

    if (isRevisedMode()) {
        unlockRecurDistributionOffices();
        if (revField) {
            revField.value = '';
            revField.dataset.userEdited = '';
            delete revField.dataset.recurRev;
            revField.readOnly = false;
            revField.classList.remove('reg-rev-locked');
            revField.style.background = '';
            revField.style.cursor = '';
            revField.removeAttribute('min');
            revField.removeAttribute('title');
        }
        if (hintEl) {
            hintEl.innerHTML = '<span style="color:#475569"><i class="fa-solid fa-circle-info"></i> Required: pick the document being revised under Documents for Revision (DCN). Then enter/confirm the document number for this new revision.</span>';
            hintEl.style.color = '';
            hintEl.dataset.valid = '';
        }
        setSaveEnabled(false);
        const docNoInput = document.getElementById('masterlistDocNo')
            || document.getElementById('masterlistDocNo');
        const docNo = docNoInput?.value.trim();
        if (docNo) {
            runDocNoLookup(docNo, hintEl, revField);
        }
    } else {
        unlockRecurDistributionOffices();
        docNoDuplicate = false;
        window.__revisedFromDocNo = null;
        clearRevisedApprovalContext();
        const fromInput = document.getElementById('revisedFromDocNo');
        if (fromInput) fromInput.value = '';
        if (revField) {
            revField.value = 0;
            delete revField.dataset.recurRev;
            revField.removeAttribute('min');
            revField.setAttribute('title', 'Suggested: 0 for new documents');
        }
        if (typeof syncRevisionNumberEditable === 'function') {
            syncRevisionNumberEditable();
        }
        if (hintEl) {
            hintEl.innerHTML = '';
            hintEl.dataset.valid = '';
        }
        setSaveEnabled(true);
    }

    syncRetrievalForMode();

    // External / Forms / Logbooks: New vs Revised use different checklist sets — refresh if type already chosen.
    const docTypeSelected = String(document.getElementById('docType')?.value || '').trim() !== '';
    const formUnlocked = !!document.querySelector('#dynamicCheckboxes input[type="checkbox"]:not([disabled])')
        || !!document.querySelector('#dynamicCheckboxes label.reg-check-locked');
    if (docTypeSelected && formUnlocked && typeof unlockChecklist === 'function') {
        unlockChecklist();
    }
}

/**
 * Sets the save enabled value.
 *
 * @param {*} enabled
 */
function setSaveEnabled(enabled) {
    // Don't re-enable if duplicate is detected
    if (enabled && (docNoDuplicate || revNoDuplicate || window.drfNoDuplicate || window.syllabiContextTaken)) return;

    ['btnSaveDocument', 'btnSaveAndAppraise'].forEach((id) => {
        const saveBtn = document.getElementById(id);
        if (!saveBtn) return;

        if (enabled) {
            saveBtn.disabled = false;
            saveBtn.removeAttribute('disabled');
            saveBtn.style.opacity = '';
            saveBtn.style.cursor = '';
            saveBtn.style.pointerEvents = '';
            saveBtn.style.filter = '';
        } else {
            saveBtn.disabled = true;
            saveBtn.setAttribute('disabled', 'disabled');
            saveBtn.style.opacity = '0.4';
            saveBtn.style.cursor = 'not-allowed';
            saveBtn.style.pointerEvents = 'none';
            saveBtn.style.filter = 'grayscale(1)';
        }
    });
}

// ══════════════════════════════════════════════
// REVISION NO. LIVE DUPLICATE CHECK
// ══════════════════════════════════════════════
let revNoTimer = null;
let revCheckSeq = 0;

/**
 * Accepts duplicate doc no copy.
 */
window.acceptDuplicateDocNoCopy = function () {
    revCheckSeq++;
    clearTimeout(revNoTimer);
    docNoDuplicate = false;
    revNoDuplicate = false;
    setSaveEnabled(true);
};

/**
 * Retrieves and returns active doc no for rev check.
 */
function getActiveDocNoForRevCheck() {
    if (window.__isSyllabiMode) {
        return (document.getElementById('masterlistDocNo')?.value || '').trim();
    }
    return (document.getElementById('masterlistDocNo')?.value || '').trim();
}

/**
 * Clears and resets rev no hint.
 */
function clearRevNoHint() {
    revNoDuplicate = false;
    const hint = document.getElementById('revNoHint');
    const revField = document.getElementById('masterlistRevisionNo');
    if (hint) {
        hint.innerHTML = '';
        hint.style.color = '';
        hint.dataset.valid = '';
    }
    if (revField) {
        revField.style.borderColor = '';
        revField.classList.remove('reg-input-invalid');
    }
}

/**
 * Initializes and sets up rev no lookup.
 */
function initRevNoLookup() {
    // Re-check when type/subtype or doc no changes.
    document.getElementById('docType')?.addEventListener('change', scheduleRevNoCheck);
    document.getElementById('subType')?.addEventListener('change', scheduleRevNoCheck);
    document.getElementById('masterlistDocNo')?.addEventListener('input', scheduleRevNoCheck);
}

/**
 * Schedules rev no check.
 */
function scheduleRevNoCheck() {
    clearTimeout(revNoTimer);
    const seq = ++revCheckSeq;
    const hint = document.getElementById('revNoHint');
    const docNo = getActiveDocNoForRevCheck();
    const revField = document.getElementById('masterlistRevisionNo');
    if (!revField) return;

    if (!docNo) {
        clearRevNoHint();
        return;
    }

    if (hint) {
        hint.innerHTML = '<span style="color:#475569"><i class="fa-solid fa-spinner fa-spin"></i> Checking revision…</span>';
        hint.style.color = '';
        hint.dataset.valid = '';
    }

    revNoTimer = setTimeout(() => runRevNoCheck(seq), 400);
}

/**
 * Runs rev no check.
 *
 * @param {*} seq
 */
async function runRevNoCheck(seq) {
    const revField = document.getElementById('masterlistRevisionNo');
    const hint = document.getElementById('revNoHint');
    const docNo = getActiveDocNoForRevCheck();
    if (!revField || !docNo) {
        clearRevNoHint();
        return;
    }

    if (isRecurringMode()) {
        lockRecurRevisionField();
        revNoDuplicate = false;
        const picked = (document.getElementById('revisedFromDocNo')?.value || '').trim()
            || revField.dataset.recurRev;
        if (hint) {
            hint.innerHTML = '';
            hint.style.color = '';
            hint.dataset.valid = picked ? 'true' : '';
        }
        if (!docNoDuplicate) {
            const docHint = document.getElementById('docNoHint');
            const docOk = isRevisedDocNoReady(docHint) || docHint?.dataset?.valid === 'true';
            if (docOk) setSaveEnabled(true);
        }
        return;
    }

    // Keep Revision No. editable (including Syllabi / TOS / non-revisable types).
    revField.readOnly = false;
    revField.classList.remove('reg-rev-locked');
    revField.style.background = '';
    revField.style.cursor = '';

    const reviseNo = revField.value === '' ? '0' : revField.value;
    const docTypeId = document.getElementById('docType')?.value || '';
    const subTypeId = document.getElementById('subType')?.value || '';
    const excludeRequestId = document.getElementById('requestId')?.value
        || (window.__draftRequestId ? String(window.__draftRequestId) : '');
    const insertShift = document.getElementById('insertShiftConfirmed')?.value === '1' ? '1' : '0';
    const allowDuplicate = document.getElementById('allowDuplicateDocNo')?.value === '1' ? '1' : '0';

    try {
        const url = '/dcs/register/check-revno?doc_no=' + encodeURIComponent(docNo) +
            '&revise_no=' + encodeURIComponent(reviseNo) +
            (docTypeId ? '&doc_type_id=' + encodeURIComponent(docTypeId) : '') +
            (subTypeId ? '&sub_type_id=' + encodeURIComponent(subTypeId) : '') +
            (excludeRequestId ? '&exclude_request_id=' + encodeURIComponent(excludeRequestId) : '') +
            '&insert_shift_confirmed=' + encodeURIComponent(insertShift) +
            '&allow_duplicate_doc_no=' + encodeURIComponent(allowDuplicate);
        const res = await fetch(url);
        const data = await res.json();
        if (seq !== revCheckSeq) return;

        if (document.getElementById('allowDuplicateDocNo')?.value === '1') {
            docNoDuplicate = false;
            revNoDuplicate = false;
            revField.style.borderColor = '';
            revField.classList.remove('reg-input-invalid');
            if (hint) {
                hint.innerHTML = '';
                hint.style.color = '';
                hint.dataset.valid = 'true';
            }
            setSaveEnabled(true);
            return;
        }

        if (data.needs_doc_no || data.needs_doc_type) {
            clearRevNoHint();
            return;
        }

        if (data.allows_revision === false && !isRevisedMode()) {
            revNoDuplicate = false;
            if (revField.value === '' || revField.value == null) revField.value = '0';
            revField.readOnly = false;
            revField.classList.remove('reg-rev-locked');
            revField.style.background = '';
            revField.style.borderColor = '';
            revField.classList.remove('reg-input-invalid');
            if (hint) {
                // No Rev-0 stacking hint — keep the field quiet for syllabi/TOS-like types.
                hint.innerHTML = '';
                hint.style.color = '';
                hint.dataset.valid = docNoDuplicate ? '' : 'stackable';
            }
            if (!docNoDuplicate) setSaveEnabled(true);
            return;
        }

        if (data.insert_shift || insertShift === '1') {
            revNoDuplicate = false;
            revField.value = '0';
            revField.style.borderColor = '';
            revField.classList.remove('reg-input-invalid');
            if (hint) {
                hint.innerHTML = '<i class="fa-solid fa-circle-check"></i> ' +
                    escapeHtml(data.message || 'New document at Rev 0. Existing numbers will shift when you save.');
                hint.style.color = '#16a34a';
                hint.dataset.valid = 'insert';
            }
            if (!docNoDuplicate) setSaveEnabled(true);
            return;
        }

        if (data.taken) {
            revNoDuplicate = true;
            if (hint) {
                hint.innerHTML = '<i class="fa-solid fa-circle-exclamation"></i> ' +
                    escapeHtml(data.message || 'This revision already exists.');
                hint.style.color = '#dc2626';
                hint.dataset.valid = 'duplicate';
            }
            revField.style.borderColor = '#dc2626';
            revField.classList.add('reg-input-invalid');
            setSaveEnabled(false);
            resolveRevisedComparePrevious();
            return;
        }

        revNoDuplicate = false;
        if (hint) {
            if (Array.isArray(data.taken_revs) && data.taken_revs.length > 0) {
                hint.innerHTML = '<i class="fa-solid fa-circle-check"></i> ' + escapeHtml(data.message || 'Revision available.');
                hint.style.color = '#16a34a';
                hint.dataset.valid = 'true';
            } else {
                hint.innerHTML = '';
                hint.style.color = '';
                hint.dataset.valid = 'true';
            }
        }
        revField.style.borderColor = '';
        revField.classList.remove('reg-input-invalid');
        resolveRevisedComparePrevious();
        // Re-enable save only if doc-no side is also OK
        if (!docNoDuplicate) {
            const docHint = document.getElementById('docNoHint');
            const docOk = !isRevisedMode()
                || isRevisedDocNoReady(docHint)
                || (docHint?.dataset?.valid === 'true');
            if (!isRevisedMode() || docOk) {
                setSaveEnabled(true);
            }
        }
    } catch (e) {
        console.error('RevNo check failed:', e);
        clearRevNoHint();
        resolveRevisedComparePrevious();
    }
}

window.scheduleRevNoCheck = scheduleRevNoCheck;

// ══════════════════════════════════════════════
// DCN — REVISION TABLE: DOCUMENT SEARCH + AUTOFILL
// ══════════════════════════════════════════════
function getOrCreateRevSearchDropdown(key) {
    let dd = document.getElementById('revSearchDropdown_' + key);
    if (!dd) {
        dd = document.createElement('div');
        dd.id = 'revSearchDropdown_' + key;
        dd.className = 'reg-reldocs-dropdown';
        dd.style.display = 'none';
        document.body.appendChild(dd);
    }
    return dd;
}

/**
 * Closes or dismisses the rev search dropdown.
 *
 * @param {*} key
 */
function closeRevSearchDropdown(key) {
    const dd = document.getElementById('revSearchDropdown_' + key);
    if (dd) dd.style.display = 'none';
}

/**
 * Removes specified rev search dropdown.
 *
 * @param {*} key
 */
function removeRevSearchDropdown(key) {
    const dd = document.getElementById('revSearchDropdown_' + key);
    if (dd) dd.remove();
}

/**
 * Takens revision doc nos.
 *
 * @param {*} exceptInput
 */
function takenRevisionDocNos(exceptInput) {
    const taken = new Set();
    document.querySelectorAll('#revisionTableBody tr').forEach(function (tr) {
        const input = tr.querySelector('input[name="documentNo[]"]');
        if (!input || input === exceptInput) return;
        const id = String(tr.dataset.linkedMasterlist || '').trim();
        const no = String(input.value || '').trim().toLowerCase();
        const title = String(tr.querySelector('input[name="documentTitle[]"]')?.value || '').trim().toLowerCase();
        if (id) taken.add('id:' + id);
        if (no && title) taken.add('nt:' + no + '|' + title);
    });
    return taken;
}

/**
 * Revisions doc is taken.
 *
 * @param {*} doc
 * @param {*} taken
 */
function revisionDocIsTaken(doc, taken) {
    const id = String(doc?.masterlist_id || '').trim();
    const no = String(doc?.doc_no || '').trim().toLowerCase();
    const title = String(doc?.doc_title || '').trim().toLowerCase();
    if (id && taken.has('id:' + id)) return true;
    if (no && title && taken.has('nt:' + no + '|' + title)) return true;
    return false;
}

/**
 * Handles revision search input event or response.
 *
 * @param {*} input
 * @param {*} key
 * @param {*} field
 */
function handleRevisionSearchInput(input, key, field) {
    if (input.readOnly) return;

    clearTimeout(revSearchTimers[key]);
    const dd = getOrCreateRevSearchDropdown(key);
    const q = input.value.trim();
    if (q.length < 1) { dd.style.display = 'none'; return; }

    const docTypeId = document.getElementById('docType')?.value;
    const subTypeId = document.getElementById('subType')?.value;
    const hasChildren = allDocTypes.some(d => String(d.parent_id) === String(docTypeId));

    if (!docTypeId) {
        dd.innerHTML = '<div class="reg-reldocs-noresult">Select a Document Type first</div>';
        positionFixedDropdown(dd, input);
        dd.style.display = 'block';
        return;
    }
    if (hasChildren && !subTypeId) {
        dd.innerHTML = '<div class="reg-reldocs-noresult">Select a Sub-Type first</div>';
        positionFixedDropdown(dd, input);
        dd.style.display = 'block';
        return;
    }

    dd.innerHTML = '<div class="reg-reldocs-noresult">Searching…</div>';
    positionFixedDropdown(dd, input);
    dd.style.display = 'block';

    revSearchTimers[key] = setTimeout(async () => {
        try {
            const params = new URLSearchParams({
                q,
                field: field || '',
                doc_type_id: docTypeId,
                for_revision: '1',
            });
            if (subTypeId) params.set('sub_type_id', subTypeId);
            const excludeId = document.getElementById('requestId')?.value;
            if (excludeId) params.set('exclude_request_id', excludeId);

            const raw = await fetch('/dcs/api/documents/search?' + params.toString()).then(r => r.json());
            const taken = takenRevisionDocNos(input);
            let data = (Array.isArray(raw) ? raw : []).filter(function (doc) {
                return !revisionDocIsTaken(doc, taken);
            });
            if (isRecurringMode()) {
                data = data.filter(function (doc) {
                    const status = String(doc.revision_status || 'latest').toLowerCase();
                    return status === 'latest' || status === '';
                });
            }
            revSearchCache[key] = data;

            dd.innerHTML = data.length === 0
                ? '<div class="reg-reldocs-noresult">' + (taken.size && Array.isArray(raw) && raw.length
                    ? 'That document is already in Documents for Revision.'
                    : 'No matching documents. Save the New registration first, then search the full Document No.') + '</div>'
                : data.map((d, idx) => `<div onmousedown="pickRevisionDocument('${key}', ${idx})">${escapeHtml(d.label)}</div>`).join('');

            positionFixedDropdown(dd, input);
            dd.style.display = 'block';
        } catch (e) {
            console.error('Revision doc search failed:', e);
        }
    }, 300);
}

/**
 * Populates revision row from doc in the interface.
 *
 * @param {*} row
 * @param {*} doc
 */
function populateRevisionRowFromDoc(row, doc) {
    if (!row || !doc) return;

    const titleInput   = row.querySelector('input[name="documentTitle[]"]');
    const noInput      = row.querySelector('input[name="documentNo[]"]');
    const effField     = row.querySelector('input[name="effectiveDate[]"]');
    const revField     = row.querySelector('input[name="revisionNo[]"]');
    const pathInput    = row.querySelector('input[name="revisionScannedPath[]"]');
    const purposeField = row.querySelector('input[name="revisionPurpose[]"]');
    const purposeText  = row.querySelector('.reg-rev-purpose-text');

    if (titleInput) titleInput.value = doc.doc_title || '';
    if (noInput) noInput.value = doc.doc_no || '';
    row.dataset.revisionStatus = String(doc.revision_status || '').toLowerCase();
    if (effField) effField.value = doc.effectivity_date || '';
    if (revField) revField.value = (doc.revise_no !== null && doc.revise_no !== undefined) ? doc.revise_no : '';
    if (pathInput) pathInput.value = doc.scanned_copy_path || '';

    // Rev 0 has no DCN → no Brief Purpose. Later revs use DCN justification only.
    const reviseNo = Number(doc.revise_no ?? 0);
    const purpose = reviseNo > 0 ? String(doc.brief_purpose || '').trim() : '';
    if (purposeField) purposeField.value = purpose;
    if (purposeText) {
        purposeText.textContent = purpose || '—';
        purposeText.classList.toggle('is-wrap', purpose.length > 42);
    }
    const docNoChip = row.querySelector('.reg-rev-docno-chip');
    if (docNoChip) docNoChip.textContent = String(doc.doc_no || '').trim() || '—';
    const effText = row.querySelector('.reg-rev-eff-text');
    if (effText) effText.textContent = formatShortMonthDate(doc.effectivity_date || doc.effectivity_date_label || doc.effectivity) || '—';
    const revPill = row.querySelector('.reg-rev-no-pill');
    if (revPill) revPill.textContent = (doc.revise_no !== null && doc.revise_no !== undefined && doc.revise_no !== '') ? ('Rev ' + doc.revise_no) : '—';
    const statusPill = row.querySelector('.reg-rev-status');
    if (statusPill) {
        const stLabel = typeof revisionStatusText === 'function'
            ? revisionStatusText(doc.status || doc.revision_status)
            : 'Latest';
        statusPill.textContent = stLabel;
        statusPill.className = 'reg-rev-status is-' + stLabel.toLowerCase();
    }
    const titleText = row.querySelector('.reg-rev-title-text');
    if (titleText) {
        const title = String(doc.doc_title || '').trim();
        titleText.textContent = title || '—';
        titleText.classList.toggle('is-wrap', title.length > 28);
    }

    lockRevisionRowFields(row);
    lockRevisionScannedCopyCell(row, doc.scanned_copy_url);
}

/**
 * Clears and resets linked rows for document.
 *
 * @param {*} tbody
 * @param {*} docNo
 * @param {*} exceptRow
 * @param {*} familyKey
 */
function clearLinkedRowsForDocument(tbody, docNo, exceptRow, familyKey) {
    if (!tbody || !docNo) return;
    [...tbody.querySelectorAll('tr')].forEach(tr => {
        if (tr === exceptRow) return;
        const sameFamily = familyKey && (tr.dataset.linkedFamily || '') === familyKey;
        const sameNumber = !familyKey && (tr.dataset.linkedDocNo || '') === docNo;
        if (!sameFamily && !sameNumber) return;
        removeRevisionRowDropdowns(tr);
        tr.remove();
    });
}

/**
 * Locks revision history row.
 *
 * @param {*} tr
 */
function lockRevisionHistoryRow(tr) {
    if (!tr) return;
    tr.dataset.historyLocked = 'true';
    tr.classList.add('reg-rev-row-history');
    const btn = tr.querySelector('.reg-row-del');
    if (btn) btn.remove();
}

/**
 * Others linked revision documents.
 *
 * @param {*} exceptDocNo
 */
function otherLinkedRevisionDocuments(exceptDocNo) {
    const except = String(exceptDocNo || '').trim().toLowerCase();
    let found = false;
    document.querySelectorAll('#revisionTableBody tr').forEach(tr => {
        const no = (tr.dataset.linkedDocNo || '').trim().toLowerCase();
        if (no && no !== except) found = true;
    });
    return found;
}

/**
 * Revisions history rows for dcn.
 *
 * @param {*} docs
 * @param {*} latestRev
 */
function revisionHistoryRowsForDcn(docs, latestRev) {
    const list = Array.isArray(docs) ? docs.slice() : [];
    const cap = latestRev !== null && latestRev !== undefined && latestRev !== ''
        ? Number(latestRev)
        : NaN;
    let rows = Number.isFinite(cap)
        ? list.filter((d) => Number(d?.revise_no) <= cap)
        : list.slice();
    if (!rows.length && list.length) {
        const first = { ...list[0] };
        if (Number.isFinite(cap)) first.revise_no = cap;
        rows = [first];
    }
    return rows;
}

/**
 * Populates revision table with document history in the interface.
 *
 * @param {*} anchorRow
 * @param {*} docs
 * @param {*} options
 */
async function fillRevisionTableWithDocumentHistory(anchorRow, docs, options = {}) {
    const tbody = document.getElementById('revisionTableBody');
    if (!tbody || !anchorRow || !docs.length) return;

    const pickedDocNo = String((options.docNo || docs[0].doc_no) || '').trim().toLowerCase();

    // Current published rev first — never the next unused number from a leftover draft.
    let rowsToFill = revisionHistoryRowsForDcn(docs, options.latestRev);
    if (options.latestOnly || (typeof isRecurringMode === 'function' && isRecurringMode())) {
        const current = rowsToFill.filter(function (row) {
            const status = String(row?.revision_status || 'latest').toLowerCase();
            return status === 'latest' || status === '';
        });
        const pool = current.length ? current : rowsToFill;
        const latest = pool.reduce(function (best, row) {
            if (!best) return row;
            return Number(row?.revise_no ?? -1) >= Number(best?.revise_no ?? -1) ? row : best;
        }, null);
        rowsToFill = latest ? [latest] : pool.slice(0, 1);
    }

    const familyKey = String(rowsToFill[0].masterlist_id || rowsToFill[0].request_id || pickedDocNo);
    clearLinkedRowsForDocument(tbody, pickedDocNo, anchorRow, familyKey);

    populateRevisionRowFromDoc(anchorRow, rowsToFill[0]);
    anchorRow.dataset.linked = 'true';
    anchorRow.dataset.linkedDocNo = pickedDocNo;
    anchorRow.dataset.linkedFamily = familyKey;
    anchorRow.dataset.linkedMasterlist = String(rowsToFill[0].masterlist_id || '');
    delete anchorRow.dataset.historyLocked;

    let insertAfter = anchorRow;
    for (let i = 1; i < rowsToFill.length; i++) {
        const tr = document.createElement('tr');
        tr.innerHTML = revisionRowCellsHTML();
        insertAfter.after(tr);
        bindRevisionRowSearch(tr);
        populateRevisionRowFromDoc(tr, rowsToFill[i]);
        tr.dataset.linked = 'true';
        tr.dataset.linkedDocNo = pickedDocNo;
        tr.dataset.linkedFamily = familyKey;
        tr.dataset.linkedMasterlist = String(rowsToFill[i].masterlist_id || '');
        lockRevisionHistoryRow(tr);
        insertAfter = tr;
    }
    suggestRevisionForSources();
    if (typeof updateDcnRevisionCount === 'function') updateDcnRevisionCount();
}

/**
 * Applies revision document pick.
 * Renders full revision history immediately when revisions resolve without
 * blocking on the slower /check-docno masterlist bridge.
 *
 * @param {*} row
 * @param {*} doc
 * @param {*} options
 */
async function applyRevisionDocumentPick(row, doc, options = {}) {
    if (!row || !doc) {
        return;
    }
    populateRevisionRowFromDoc(row, doc);
    const reqKey = String(doc.request_id || '');
    const hasWarmRev = !!(reqKey && window.__dcsRevisionCache && window.__dcsRevisionCache[reqKey]);
    if (!hasWarmRev) setRevisionTableLoading(true);

    const pickedNo = String(doc.doc_no || '').trim().toLowerCase();
    const revisionPromise = doc.request_id
        ? fetchDcsRevisionsCached(doc).catch(() => [])
        : Promise.resolve([]);
    const shouldBridge = !options.skipMasterlistBridge && isRevisedMode() && doc.doc_no;
    const checkPromise = shouldBridge
        ? bridgeDcnPickToMasterlist(doc.doc_no).catch(() => null)
        : Promise.resolve(null);

    try {
        const revisionPayload = await revisionPromise;
        let revisions = Array.isArray(revisionPayload) ? revisionPayload : [];
        if (!revisions.length) revisions = [doc];
        await fillRevisionTableWithDocumentHistory(row, revisions, {
            docNo: pickedNo,
            latestRev: doc.revise_no,
            latestOnly: !!options.latestOnly || (typeof isRecurringMode === 'function' && isRecurringMode()),
        });
    } finally {
        setRevisionTableLoading(false);
    }

    if (shouldBridge) {
        checkPromise.then(() => {
            suggestRevisionForSources();
        });
    }
}

/**
 * Picks revision document.
 *
 * @param {*} key
 * @param {*} idx
 */
window.pickRevisionDocument = async function (key, idx) {
    const doc = (revSearchCache[key] || [])[idx];
    if (!doc) return;

    const uid = key.split('_')[0];
    const row = document.querySelector(`#revisionTableBody tr[data-uid="${uid}"]`);
    if (!row) return;

    closeRevSearchDropdown(key);
    await applyRevisionDocumentPick(row, doc);
};

/**
 * Sets the revision table loading value.
 *
 * @param {*} on
 */
function setRevisionTableLoading(on) {
    const field = document.getElementById('revisionTableField')
        || document.querySelector('#section-2 .reg-revision-table');
    const overlay = document.getElementById('revisionTableLoading');
    if (field) field.classList.toggle('is-loading', !!on);
    if (overlay) overlay.setAttribute('aria-busy', on ? 'true' : 'false');
}

/**
 * Bridges dcn pick to masterlist.
 *
 * @param {*} docNo
 * @param {*} options
 */
async function bridgeDcnPickToMasterlist(docNo, options = {}) {
    const hintEl = document.getElementById('docNoHint');
    const revField = document.getElementById('masterlistRevisionNo');
    try {
        const docTypeId = document.getElementById('docType').value;
        const subTypeId = document.getElementById('subType').value;
        const params = new URLSearchParams({ include_drafts: '1' });
        if (docNo) params.set('doc_no', docNo);
        if (options.requestId) params.set('request_id', String(options.requestId));
        if (options.masterlistId) params.set('masterlist_id', String(options.masterlistId));
        if (docTypeId) params.set('doc_type_id', docTypeId);
        if (subTypeId) params.set('sub_type_id', subTypeId);
        const res = await fetch('/dcs/register/check-docno?' + params.toString());
        const data = await res.json();
        if (data.exists && (!docNo || !otherLinkedRevisionDocuments(docNo))) {
            setSaveEnabled(true);
            applyRevisedDocumentContext(data, { docNo: docNo || '', hintEl, revField, forceNextRev: true });
            if (options.masterlistId) {
                const idInput = document.getElementById('supersedeMasterlistId');
                if (idInput && !idInput.value) idInput.value = String(options.masterlistId);
            }
        }
        return data;
    } catch (e) {
        console.error('DCN pick check-docno failed:', e);
        return null;
    }
}

/** Fill Masterlist from a Recur/Revised pick even when the source has no document number. */
async function applyRecurPickToMasterlist(doc) {
    if (!doc) return null;
    const title = String(doc.doc_title || doc.title || '').trim();
    const originator = String(doc.originator_name || '').trim();
    const effectivity = doc.effectivity_date || doc.effectivity || '';
    const titleField = document.getElementById('masterlistDocTitle');
    if (titleField && title && !window.__isSyllabiMode) titleField.value = title;
    const effectivityField = document.getElementById('masterlistEffectivityDate');
    if (effectivityField && effectivity) {
        const raw = String(effectivity);
        effectivityField.value = /^\d{4}-\d{2}-\d{2}/.test(raw)
            ? raw.slice(0, 10)
            : (typeof formatDateInputValue === 'function' ? formatDateInputValue(raw) : raw);
    }
    const revField = document.getElementById('masterlistRevisionNo');
    if (revField && (doc.revise_no !== undefined && doc.revise_no !== null)) {
        if (typeof isRecurringMode === 'function' && isRecurringMode() && typeof lockRecurRevisionField === 'function') {
            lockRecurRevisionField(doc.revise_no);
        } else if (!String(revField.value || '').trim()) {
            revField.value = String(doc.revise_no);
        }
    }
    if (originator && window.__sourceWidgets?.masterlistOriginator) {
        window.__sourceWidgets.masterlistOriginator.reset();
        window.__sourceWidgets.masterlistOriginator.seedFromString(originator, true);
    }
    const idInput = document.getElementById('supersedeMasterlistId');
    if (idInput && doc.masterlist_id) idInput.value = String(doc.masterlist_id);
    const fromInput = document.getElementById('revisedFromDocNo');
    if (fromInput) fromInput.value = doc.doc_no || '';
    setSaveEnabled(true);
    return bridgeDcnPickToMasterlist(doc.doc_no || '', {
        requestId: doc.request_id,
        masterlistId: doc.masterlist_id,
    });
}

/**
 * Locks revision populated field.
 *
 * @param {*} el
 */
function lockRevisionPopulatedField(el) {
    if (!el) return;
    el.readOnly = true;
    el.classList.add('reg-revrow-locked');
    el.style.background = '#f8fafc';
    el.style.cursor = 'not-allowed';
    el.style.color = '#475569';
}

/** Show full title as wrapping text (no horizontal scroll) while keeping form value. */
function lockRevisionTitleAsWrap(row) {
    const input = row.querySelector('input[name="documentTitle[]"]');
    if (!input || input.type === 'hidden') return;
    const cell = input.closest('td');
    if (!cell) return;

    const title = String(input.value || '').trim();
    input.type = 'hidden';
    input.value = title;
    input.classList.remove('reg-revrow-locked');
    input.removeAttribute('style');

    cell.classList.add('reg-rev-title-cell');
    let span = cell.querySelector('.reg-rev-title-text');
    if (!span) {
        span = document.createElement('span');
        span.className = 'reg-rev-title-text';
        cell.appendChild(span);
    }
    span.textContent = title || '—';
    span.classList.toggle('is-wrap', title.length > 28);
}

/** Locks auto-filled revision fields after a document is picked. */
function lockRevisionRowFields(row) {
    row.dataset.linked = "true";
    lockRevisionTitleAsWrap(row);
    row.querySelectorAll(
        'input[name="documentNo[]"], input[name="effectiveDate[]"], input[name="revisionNo[]"], input[name="revisionPurpose[]"]'
    ).forEach((el) => {
        if (el.type !== 'hidden') lockRevisionPopulatedField(el);
    });
}

/**
 * Checks whether dcs scan pdf url condition is met.
 *
 * @param {*} urlOrPath
 */
function isDcsScanPdfUrl(urlOrPath) {
    const s = String(urlOrPath || '');
    if (!s) return true;
    try {
        const u = new URL(s, window.location.origin);
        const pathParam = (u.searchParams.get('path') || '').toLowerCase();
        if (pathParam.endsWith('.pdf') || pathParam.includes('.pdf')) return true;
    } catch (_) { /* relative / plain path */ }
    // Signed URLs end with &signature=… — look for .pdf in the string, not only the suffix.
    return /\.pdf(?:$|[?#&])/i.test(s) || s.toLowerCase().includes('.pdf');
}

/**
 * Locks revision scanned copy cell.
 *
 * @param {*} row
 * @param {*} scannedCopyUrl
 */
function lockRevisionScannedCopyCell(row, scannedCopyUrl) {
    const cell = row.querySelector('.reg-rev-scan-cell');
    if (!cell) return;

    if (scannedCopyUrl) {
        // DCS revision scanned copies are PDF-only — always use the red PDF icon.
        cell.style.textAlign = 'center';
        cell.innerHTML = `
            <button type="button" class="reg-revrow-viewfile reg-revrow-viewfile-pdf" onclick="window.open('${scannedCopyUrl}', '_blank')" title="View PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </button>
        `;
    } else {
        cell.style.textAlign = 'center';
        cell.innerHTML = `
            <div class="reg-file-error" style="margin:0;">
                <i class="fa-solid fa-circle-exclamation"></i> No scanned copy on file
            </div>
        `;
    }
}

/**
 * Binds and registers revision search input event listeners.
 *
 * @param {*} input
 * @param {*} uid
 * @param {*} field
 */
function bindRevisionSearchInput(input, uid, field) {
    if (!input || input.dataset.searchBound) return;
    input.dataset.searchBound = 'true';

    const key = uid + '_' + field;
    if (!input.id) input.id = 'revSearchInput_' + key;

    input.addEventListener('input', () => handleRevisionSearchInput(input, key, field));
    input.addEventListener('focus', () => {
        if (!input.readOnly && input.value.trim().length >= 1) handleRevisionSearchInput(input, key, field);
    });

    const reposition = () => {
        const dd = document.getElementById('revSearchDropdown_' + key);
        if (dd && dd.style.display === 'block') positionFixedDropdown(dd, input);
    };
    window.addEventListener('scroll', reposition, true);
    window.addEventListener('resize', reposition);
}

/** Assigns a uid to a revision row (if it doesn't have one yet) and wires both its search fields. */
function bindRevisionRowSearch(tr) {
    if (!tr.dataset.uid) tr.dataset.uid = ++revisionRowUidCounter;
    const uid = tr.dataset.uid;
    bindRevisionSearchInput(tr.querySelector('input[name="documentNo[]"]'), uid, 'no');
    bindRevisionSearchInput(tr.querySelector('input[name="documentTitle[]"]'), uid, 'title');
    if (tr.dataset.linked === 'true') lockRevisionRowFields(tr);
}

/** Clean up both body-attached dropdowns for a row before it's removed. */
function removeRevisionRowDropdowns(tr) {
    if (!tr.dataset.uid) return;
    removeRevSearchDropdown(tr.dataset.uid + '_title');
    removeRevSearchDropdown(tr.dataset.uid + '_no');
}

/**
 * Suggests revision for sources.
 */
function suggestRevisionForSources() {
    const revField = document.getElementById('masterlistRevisionNo');
    const master = (document.getElementById('masterlistDocNo')?.value || '').trim().toLowerCase();
    if (!revField || !master || !isRevisedMode()) return;
    const byDoc = {};
    document.querySelectorAll('#revisionTableBody tr').forEach(tr => {
        const no = (tr.querySelector('input[name="documentNo[]"]')?.value || '').trim();
        if (!no) return;
        const rev = parseInt(tr.querySelector('input[name="revisionNo[]"]')?.value || '0', 10) || 0;
        const key = no.toLowerCase();
        if (!Object.prototype.hasOwnProperty.call(byDoc, key) || rev > byDoc[key]) byDoc[key] = rev;
    });
    if (isRecurringMode()) {
        if (Object.prototype.hasOwnProperty.call(byDoc, master)) {
            revField.value = String(byDoc[master]);
            revField.readOnly = true;
        }
        return;
    }
    const userPinned = revField.dataset.userEdited === 'true' && String(revField.value || '').trim() !== '';
    if (!userPinned) {
        revField.value = Object.prototype.hasOwnProperty.call(byDoc, master) ? String(byDoc[master] + 1) : '0';
    }
}

/**
 * Ensures blank revision row.
 *
 * @param {*} tbody
 */
function ensureBlankRevisionRow(tbody) {
    if (!tbody || tbody.querySelector('tr:not(.reg-rev-empty-row)')) return;
    if (tbody.querySelector('tr.reg-rev-empty-row')) return;
    const tr = document.createElement('tr');
    tr.className = 'reg-rev-empty-row';
    tr.innerHTML = '<td colspan="8"><div class="reg-rev-empty-state"><i class="fa-solid fa-magnifying-glass"></i><strong>No document selected yet</strong><span>Search and pick a document above to display it and its previous revisions here.</span></div></td>';
    tbody.appendChild(tr);
    window.__dcnAddMode = false;
    window.__dcnPrimaryDoc = null;
    const card = document.getElementById('dcnPickedCard');
    const wrap = document.getElementById('dcnUnifiedFinderWrap');
    const cancelBtn = document.getElementById('dcnCancelAddBtn');
    const labelText = document.getElementById('dcnFinderLabelText');
    const cntEl = document.getElementById('dcnHistoryCount');
    if (card) card.hidden = true;
    if (wrap) wrap.hidden = false;
    if (cancelBtn) cancelBtn.hidden = true;
    if (labelText) labelText.textContent = 'Search Document for Revision';
    if (cntEl) cntEl.hidden = true;
}

function createEditableRevisionRow(tbody) {
    if (!tbody) return null;
    tbody.querySelectorAll('tr.reg-rev-empty-row').forEach(function (r) { r.remove(); });
    const tr = document.createElement('tr');
    tr.innerHTML = revisionRowCellsHTML();
    tbody.appendChild(tr);
    bindTableFileInput(tr.querySelector('input[type="file"]'));
    bindRevisionRowSearch(tr);
    return tr;
}

/**
 * Removes specified revision row.
 *
 * @param {*} btn
 */
window.removeRevisionRow = function (btn) {
    const tr = btn.closest('tr');
    if (!tr || tr.dataset.historyLocked === 'true') return;
    const wasPrimary = tr.dataset.primaryDoc === 'true';
    const family = tr.dataset.linkedFamily || '';
    const docNo = tr.dataset.linkedDocNo || '';
    const tbody = tr.parentElement;
    if (tbody && (family || docNo)) {
        [...tbody.querySelectorAll('tr')].forEach(row => {
            if (family) {
                if ((row.dataset.linkedFamily || '') !== family) return;
            } else if ((row.dataset.linkedDocNo || '') !== docNo) {
                return;
            }
            removeRevisionRowDropdowns(row);
            row.remove();
        });
    } else {
        removeRevisionRowDropdowns(tr);
        tr.remove();
    }
    const remainingAnchor = tbody ? tbody.querySelector('tr:not(.reg-rev-empty-row):not([data-history-locked="true"])') : null;
    if (!remainingAnchor) {
        ensureBlankRevisionRow(tbody);
        return;
    }
    if (wasPrimary) {
        remainingAnchor.dataset.primaryDoc = 'true';
        delete remainingAnchor.dataset.combinedDoc;
        const promotedDoc = {
            doc_no: remainingAnchor.querySelector('input[name="documentNo[]"]')?.value || '',
            doc_title: remainingAnchor.querySelector('input[name="documentTitle[]"]')?.value || '',
            revise_no: remainingAnchor.querySelector('input[name="revisionNo[]"]')?.value || 0,
            originator_name: remainingAnchor.dataset.originatorName || '',
        };
        window.__dcnPrimaryDoc = promotedDoc;
        if (typeof showDcnPickedCard === 'function') showDcnPickedCard(promotedDoc);
        if (isRevisedMode() && promotedDoc.doc_no) {
            bridgeDcnPickToMasterlist(promotedDoc.doc_no).then(() => suggestRevisionForSources());
        }
    } else {
        suggestRevisionForSources();
    }
    if (typeof updateDcnRevisionCount === 'function') updateDcnRevisionCount();
};

// Close any open revision-search dropdown on outside click
document.addEventListener('click', function (e) {
    document.querySelectorAll('[id^="revSearchDropdown_"]').forEach(dd => {
        const key = dd.id.replace('revSearchDropdown_', '');
        const input = document.getElementById('revSearchInput_' + key);
        if (dd.style.display === 'block' && !dd.contains(e.target) && e.target !== input) {
            dd.style.display = 'none';
        }
    });
});

// ══════════════════════════════════════════════
// SHARED SOURCE UNIT WIDGET FACTORY
// Used identically by DRF and Masterlist — one implementation, no duplication.
// ══════════════════════════════════════════════
window.__sourceWidgets = {};
window.__syncingSourceUnits = false;

const SYNCED_SOURCE_UNIT_KEYS = ['drf', 'dcn', 'masterlist'];

/**
 * Checks whether synced source unit key condition is met.
 *
 * @param {*} key
 */
function isSyncedSourceUnitKey(key) {
    return SYNCED_SOURCE_UNIT_KEYS.includes(key);
}

/**
 * Sources section is open.
 *
 * @param {*} key
 */
function sourceSectionIsOpen(key) {
    const ids = { drf: 'section-1', dcn: 'section-2', masterlist: 'section-3' };
    const el = document.getElementById(ids[key] || '');
    return !!el && el.style.display !== 'none';
}

/**
 * Renders and synchronizes source units across sections in the DOM.
 *
 * @param {*} selection
 * @param {*} sourceKey
 */
function syncSourceUnitsAcrossSections(selection, sourceKey) {
    if (window.__syncingSourceUnits || !isSyncedSourceUnitKey(sourceKey)) return;

    window.__syncingSourceUnits = true;
    try {
        const items = selection.map(i => ({ type: i.type, id: i.id, label: i.label }));
        SYNCED_SOURCE_UNIT_KEYS.forEach(key => {
            if (key === sourceKey) return;
            if (!sourceSectionIsOpen(key)) return;
            const widget = window.__sourceWidgets[key];
            if (widget?.setSelectedItems) widget.setSelectedItems(items);
        });
    } finally {
        window.__syncingSourceUnits = false;
    }
}

/**
 * Creates source unit widget.
 *
 * @param {*} opts
 */
function createSourceUnitWidget(opts) {

    let selected = opts.initial || [];
    let idCounter = 0;
    let panelOpen = false;
    let scrollResizeHandler = null;

    const idKey = opts.idKey || 'office_id';
    const labelKey = opts.labelKey || 'office_name';
    const getList = opts.dataListGetter || (() => allOffices);
    const itemLabelPlural = opts.itemLabelPlural || 'offices';

    /**
     * Checks whether office selected condition is met.
     *
     * @param {*} itemId
     */
    function isOfficeSelected(itemId) {
        return selected.some(i => i.type === 'office' && String(i.id) === String(itemId));
    }

    /**
     * Adds office.
     *
     * @param {*} itemId
     */
    function addOffice(itemId) {
        const item = getList().find(o => o[idKey] == itemId);
        if (!item) return;
        if (opts.singleSelect) selected = [];
        else if (isOfficeSelected(itemId)) return;
        selected.push({ type: 'office', id: item[idKey], label: item[labelKey] });
        render();
        maybeSyncSourceUnits();
    }

    /**
     * Adds free text.
     *
     * @param {*} val
     */
    function addFreeText(val) {
        if (!opts.allowFreeText || !val) return;
        if (opts.singleSelect) selected = [];
        else if (selected.some(i => i.label.toLowerCase() === val.toLowerCase())) return;
        idCounter++;
        selected.push({ type: 'name', id: 'n' + idCounter, label: val });
        render();
        maybeSyncSourceUnits();
    }

    /**
     * Removes specified item.
     *
     * @param {*} type
     * @param {*} id
     */
    function removeItem(type, id) {
        selected = selected.filter(i => !(i.type === type && String(i.id) === String(id)));
        render();
        maybeSyncSourceUnits();
    }

    /**
     * Maybes sync source units.
     */
    function maybeSyncSourceUnits() {
        if (isSyncedSourceUnitKey(opts.key)) {
            syncSourceUnitsAcrossSections(selected.slice(), opts.key);
        }
    }

    // Writes the comma-joined selected labels back into the input, with a
    // trailing ", " (multi-select) so typing can continue for the next entry.
    // Input height/box size is untouched — text just scrolls inside it.
    function syncInputText() {
        const inputEl = document.getElementById(opts.inputId);
        if (!inputEl) return;
        if (selected.length === 0) {
            inputEl.value = '';
            return;
        }
        const joined = selected.map(i => i.label).join(', ');
        inputEl.value = opts.singleSelect ? joined : joined + ', ';

        const len = inputEl.value.length;
        inputEl.setSelectionRange(len, len);
    }

    /**
     * Synchronizes DOM state.
     */
    function render() {
        const widget = document.getElementById(opts.widgetId);
        widget.querySelectorAll('input[data-source-hidden]').forEach(el => el.remove());
        selected.forEach(item => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.dataset.sourceHidden = 'true';
            let name = opts.fieldName || (item.type === 'office' ? opts.officeFieldName : opts.nameFieldName);
            if (opts.fieldName && name && !String(name).endsWith('[]')) name = name + '[]';
            input.name = name;
            input.value = opts.fieldName ? item.label : (item.type === 'office' ? item.id : item.label);
            widget.appendChild(input);
        });

        // This chips panel (toggled by the arrow button) IS the "view all" —
        // no separate summary element needed.
        const chipsEl = document.getElementById(opts.chipsId);
        if (chipsEl) {
            const isOrig = opts.key === 'masterlistOriginator';
            const panelTitle = isOrig ? 'Selected originators' : 'Selected source units';
            const itemIcon = isOrig ? 'fa-regular fa-user' : 'fa-regular fa-building';
            if (selected.length === 0) {
                chipsEl.innerHTML = '<div class="reg-selected-empty"><i class="' + itemIcon + '" aria-hidden="true"></i><span>Nothing selected yet</span></div>';
            } else {
                const headHtml = '<div class="reg-office-sugg-head">'
                    + '<span>' + panelTitle + '</span>'
                    + '<span class="reg-office-sugg-count">' + selected.length + ' selected</span>'
                    + '</div>';
                const rowsHtml = selected.map(item => `
                    <div class="reg-selected-item-row">
                        <span class="reg-selected-item-left">
                            <span class="reg-selected-item-icon" aria-hidden="true"><i class="${itemIcon}"></i></span>
                            <span class="reg-selected-item-label">${escapeHtml(item.label)}</span>
                        </span>
                        <button type="button" class="reg-selected-item-remove" title="Remove" aria-label="Remove ${escapeHtml(item.label)}" onclick="event.stopPropagation(); window.__sourceWidgets['${opts.key}'].removeItem('${escapeHtml(item.type)}','${escapeHtml(item.id)}')"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>
                    </div>
                `).join('');
                chipsEl.innerHTML = headHtml + '<div class="reg-selected-item-list">' + rowsHtml + '</div>';
            }
        }

        const arrowBtn = opts.arrowId ? document.getElementById(opts.arrowId) : null;
        if (arrowBtn) {
            let badge = arrowBtn.querySelector('.reg-reldocs-count-badge');
            if (selected.length > 0) {
                if (!badge) {
                    badge = document.createElement('span');
                    badge.className = 'reg-reldocs-count-badge';
                    arrowBtn.insertBefore(badge, arrowBtn.firstChild);
                }
                badge.textContent = String(selected.length);
                arrowBtn.classList.add('has-count');
                arrowBtn.title = selected.length + ' selected — click to view';
            } else {
                if (badge) badge.remove();
                arrowBtn.classList.remove('has-count');
                arrowBtn.title = 'View selected';
            }
        }

        if (window.__sourceOverlayConfigs[opts.key] && document.getElementById('universalSourceOverlay')) {
            refreshSourceOverlay(window.__sourceOverlayConfigs[opts.key]);
        }
    }

    // Everything after the last comma is the "in-progress" search segment;
    // everything before it is already-committed selections shown as text.
    function getCurrentQuery(input) {
        const raw = input.value;
        const lastComma = raw.lastIndexOf(',');
        return (lastComma === -1 ? raw : raw.slice(lastComma + 1)).trim();
    }

    /**
     * Handles search event or response.
     *
     * @param {*} input
     */
    function handleSearch(input) {
        const dropdown = document.getElementById(opts.resultsId);
        const q = opts.singleSelect ? input.value.trim() : getCurrentQuery(input);
        if (q.length < 1) { dropdown.style.display = 'none'; return; }
        const filtered = filterItems(getList(), labelKey, q).filter(o => !isOfficeSelected(o[idKey]));
        if (filtered.length === 0) {
            dropdown.innerHTML = opts.allowFreeText
                ? `<div class="reg-reldocs-noresult">No matching ${itemLabelPlural} found — press Enter to add "${q.replace(/"/g, '&quot;')}"</div>`
                : `<div class="reg-reldocs-noresult">No matching ${itemLabelPlural} found</div>`;
            dropdown.style.display = 'block';
            return;
        }
        const isOriginatorWidget = opts.key === 'masterlistOriginator';
        const escRe = (s) => String(s || '').replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        const hlMatch = (text) => {
            const str = String(text || '');
            if (!q) return escapeHtml(str);
            const re = new RegExp('(' + escRe(q) + ')', 'ig');
            return str.split(re).map((part, idx) => (
                idx % 2 === 1
                    ? '<mark class="reg-office-sugg-mark">' + escapeHtml(part) + '</mark>'
                    : escapeHtml(part)
            )).join('');
        };
        const headHtml = '<div class="reg-office-sugg-head">'
            + '<span>' + (isOriginatorWidget ? 'Suggested originators' : 'Suggested source units') + '</span>'
            + '<span class="reg-office-sugg-count">' + filtered.length + ' ' + (filtered.length === 1 ? 'match' : 'matches') + '</span>'
            + '</div>';
        const itemsHtml = filtered.map(o => {
            if (!isOriginatorWidget) {
                const showCode = o.office_code && String(o.office_code).trim().toLowerCase() !== String(o[labelKey] || '').trim().toLowerCase();
                const codeHtml = showCode ? '<span class="reg-office-sugg-code">' + hlMatch(o.office_code) + '</span>' : '';
                return `<button type="button" class="reg-office-sugg-item" onmousedown="event.preventDefault(); window.__sourceWidgets['${opts.key}'].pick(${o[idKey]})">`
                    + `<span class="reg-office-sugg-left">`
                    + `<span class="reg-office-sugg-icon" aria-hidden="true"><i class="fa-regular fa-building"></i></span>`
                    + `<span class="reg-office-sugg-name">${hlMatch(o[labelKey])}</span>`
                    + `</span>`
                    + `<span class="reg-office-sugg-right">${codeHtml}<span class="reg-office-sugg-add" aria-hidden="true"><i class="fa-solid fa-plus"></i></span></span>`
                    + `</button>`;
            }
            const safeVal = escapeHtml(o[labelKey]).replace(/'/g, '&#39;');
            return `<div class="reg-reldocs-sugg-row">`
                + `<button type="button" class="reg-office-sugg-item" onmousedown="event.preventDefault(); window.__sourceWidgets['${opts.key}'].pick(${o[idKey]})">`
                + `<span class="reg-office-sugg-left">`
                + `<span class="reg-office-sugg-icon" aria-hidden="true"><i class="fa-regular fa-user"></i></span>`
                + `<span class="reg-office-sugg-name">${hlMatch(o[labelKey])}</span>`
                + `</span>`
                + `</button>`
                + `<button type="button" class="reg-reldocs-sugg-remove" title="Remove suggestion" aria-label="Remove suggestion ${safeVal}" onmousedown="event.preventDefault(); event.stopPropagation(); window.__dismissAdminOriginator('${safeVal}', '${opts.inputId}')"><i class="fa-solid fa-xmark" aria-hidden="true"></i></button>`
                + `</div>`;
        }).join('');
        dropdown.innerHTML = headHtml + '<div class="reg-office-sugg-list">' + itemsHtml + '</div>';
        dropdown.style.display = 'block';
    }

    if (opts.key === 'masterlistOriginator' && !window.__dismissAdminOriginator) {
        window.__dismissAdminOriginator = function (name, inputId) {
            const target = String(name || '').trim().toLowerCase();
            if (!target) return;
            for (let i = allOriginators.length - 1; i >= 0; i--) {
                if (String(allOriginators[i]?.originator_name || '').trim().toLowerCase() === target) {
                    allOriginators.splice(i, 1);
                }
            }
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content')
                || document.querySelector('input[name="_token"]')?.value
                || '';
            fetch('/dcs/office/suggestions/dismiss', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrf,
                },
                body: JSON.stringify({ kind: 'originator', value: name }),
                credentials: 'same-origin',
            }).catch(() => {});
            const inp = document.getElementById(inputId);
            if (inp) {
                handleSearch(inp);
                inp.focus();
            }
        };
    }

    /**
     * Handles keydown event or response.
     *
     * @param {*} e
     * @param {*} input
     */
    function handleKeydown(e, input) {
        if (e.key !== 'Enter' && e.key !== ',') return;
        e.preventDefault();
        const q = opts.singleSelect ? input.value.trim() : getCurrentQuery(input);
        if (!q) return;

        const exactOffice = getList().find(o =>
            !isOfficeSelected(o[idKey]) && (
                o[labelKey].toLowerCase() === q.toLowerCase() ||
                (o.office_code || '').toLowerCase() === q.toLowerCase()
            )
        );
        if (exactOffice) {
            pick(exactOffice[idKey]);
            return;
        }

        if (opts.allowFreeText) {
            addFreeText(q);
            if (opts.singleSelect) {
                input.value = '';
            } else {
                const raw = input.value;
                const lastComma = raw.lastIndexOf(',');
                input.value = lastComma === -1 ? '' : raw.slice(0, lastComma + 1) + ' ';
            }
            syncInputText();
            document.getElementById(opts.resultsId).style.display = 'none';
        }
    }

    /**
     * Picks action.
     *
     * @param {*} itemId
     */
    function pick(itemId) {
        addOffice(itemId);
        const inputEl = document.getElementById(opts.inputId);
        if (inputEl) inputEl.focus();
        syncInputText();
        document.getElementById(opts.resultsId).style.display = 'none';
    }

    /**
     * Positions panel.
     *
     * @param {*} panelEl
     * @param {*} anchorEl
     */
    function getPanelZoomScale(el) {
        let scale = 1;
        let cur = el || document.body;
        while (cur && cur.nodeType === 1) {
            const z = parseFloat(window.getComputedStyle(cur).zoom);
            if (Number.isFinite(z) && z > 0 && z !== 1) scale *= z;
            cur = cur.parentElement;
        }
        return scale || 1;
    }

    function positionPanel(panelEl, anchorEl) {
        if (!panelEl || !anchorEl) return;
        const rect = anchorEl.getBoundingClientRect();
        const z = getPanelZoomScale(panelEl);
        panelEl.style.position = 'fixed';
        panelEl.style.top = (rect.bottom / z + 6) + 'px';
        panelEl.style.left = (rect.left / z) + 'px';
        panelEl.style.width = (rect.width / z) + 'px';
        panelEl.style.zIndex = 80;
    }

    /**
     * Toggles or switches panel.
     *
     * @param {*} e
     */
    function togglePanel(e) {
        if (e) e.stopPropagation();
        document.getElementById(opts.resultsId).style.display = 'none';
        panelOpen = !panelOpen;
        const chipsEl = document.getElementById(opts.chipsId);
        if (!chipsEl) return;

        if (panelOpen) {
            document.body.appendChild(chipsEl);
            positionPanel(chipsEl, document.getElementById(opts.widgetId));
            chipsEl.style.display = 'block';

            scrollResizeHandler = () => positionPanel(chipsEl, document.getElementById(opts.widgetId));
            window.addEventListener('scroll', scrollResizeHandler, true);
            window.addEventListener('resize', scrollResizeHandler);
        } else {
            chipsEl.style.display = 'none';
            if (scrollResizeHandler) {
                window.removeEventListener('scroll', scrollResizeHandler, true);
                window.removeEventListener('resize', scrollResizeHandler);
                scrollResizeHandler = null;
            }
        }
    }

    /**
     * Closes or dismisses the panel.
     */
    function closePanel() {
        panelOpen = false;
        const chipsEl = document.getElementById(opts.chipsId);
        if (chipsEl) chipsEl.style.display = 'none';
        if (scrollResizeHandler) {
            window.removeEventListener('scroll', scrollResizeHandler, true);
            window.removeEventListener('resize', scrollResizeHandler);
            scrollResizeHandler = null;
        }
    }

    /**
     * Resets state.
     */
    function reset() {
        selected = [];
        const inputEl = document.getElementById(opts.inputId);
        if (inputEl) inputEl.value = '';
        render();
        maybeSyncSourceUnits();
    }

    /**
     * Removes specified item and sync.
     *
     * @param {*} type
     * @param {*} id
     */
    function removeItemAndSync(type, id) {
        removeItem(type, id);
        syncInputText();
    }

    /**
     * Sets the selected items value.
     *
     * @param {*} items
     */
    function setSelectedItems(items) {
        selected = items.map(i => ({ type: i.type, id: i.id, label: i.label }));
        render();
        syncInputText();
    }

    /**
     * Seed from string.
     *
     * @param {*} str
     * @param {*} force
     */
    function seedFromString(str, force) {
        if (!str) return;
        if (!force && selected.length > 0) return;
        if (force) selected = [];
        str.split(',').map(s => s.trim()).filter(Boolean).forEach(part => {
            const office = findOfficeByLabelOrCode(part, getList())
                || getList().find(o => o[labelKey].toLowerCase() === part.toLowerCase());
            if (office) selected.push({ type: 'office', id: office[idKey], label: office[labelKey] });
            else if (opts.allowFreeText) {
                idCounter++;
                selected.push({ type: 'name', id: 'n' + idCounter, label: part });
            }
        });
        render();
        syncInputText();
        maybeSyncSourceUnits();
    }

    const inputEl = document.getElementById(opts.inputId);
    const arrowEl = document.getElementById(opts.arrowId);
    inputEl.addEventListener('input', function () { closePanel(); handleSearch(this); });
    inputEl.addEventListener('keydown', function (e) { handleKeydown(e, this); });

    /**
     * Jumps caret to end.
     */
    function jumpCaretToEnd() {
        setTimeout(() => {
            const len = inputEl.value.length;
            inputEl.setSelectionRange(len, len);
        }, 0);
    }
    inputEl.addEventListener('focus', jumpCaretToEnd);
    inputEl.addEventListener('click', jumpCaretToEnd);
    arrowEl.addEventListener('click', togglePanel);

    document.addEventListener('click', function (e) {
        const widget = document.getElementById(opts.widgetId);
        const chipsEl = document.getElementById(opts.chipsId);
        const insideWidget = widget && widget.contains(e.target);
        const insidePanel = chipsEl && chipsEl.contains(e.target);
        if (!insideWidget && !insidePanel) {
            document.getElementById(opts.resultsId).style.display = 'none';
            closePanel();
        }
    });

    /**
     * Commits pending query.
     */
    function commitPendingQuery() {
        if (!inputEl || opts.singleSelect || !opts.allowFreeText) return;
        const q = getCurrentQuery(inputEl);
        if (!q) return;
        const already = selected.some(i => String(i.label).toLowerCase() === q.toLowerCase());
        if (already) return;
        addFreeText(q);
        syncInputText();
        render();
    }
    const parentForm = inputEl ? inputEl.closest('form') : null;
    if (parentForm) parentForm.addEventListener('submit', commitPendingQuery);

    render();

    const api = {
        pick, removeItem: removeItemAndSync, reset, seedFromString, setSelectedItems, commitPendingQuery,
        openPanel: togglePanel, get selected() { return selected; }
    };
    window.__sourceWidgets[opts.key] = api;
    return api;
}

// ══════════════════════════════════════════════
// UNIVERSAL SOURCE UNIT OVERLAY (fixed, never clipped)
// ══════════════════════════════════════════════
window.__sourceOverlayConfigs = window.__sourceOverlayConfigs || {};

/**
 * Closes or dismisses the source overlay.
 */
function closeSourceOverlay() {
    const overlay = document.getElementById('universalSourceOverlay');
    const backdrop = document.getElementById('universalSourceBackdrop');
    if (overlay) overlay.remove();
    if (backdrop) backdrop.remove();
    document.removeEventListener('keydown', handleSourceOverlayEsc);
}
window.closeSourceOverlay = closeSourceOverlay;

/**
 * Handles source overlay esc event or response.
 *
 * @param {*} e
 */
function handleSourceOverlayEsc(e) {
    if (e.key === 'Escape') closeSourceOverlay();
}

/**
 * Displays the source overlay overlay or dialog.
 *
 * @param {*} config
 */
function openSourceOverlay(config) {
    closeSourceOverlay();
    window.__sourceOverlayConfigs[config.key] = config;

    const backdrop = document.createElement('div');
    backdrop.id = 'universalSourceBackdrop';
    backdrop.className = 'drf-overlay-backdrop';
    backdrop.onclick = closeSourceOverlay;
    document.body.appendChild(backdrop);

    const overlay = document.createElement('div');
    overlay.id = 'universalSourceOverlay';
    overlay.innerHTML = `
        <div class="drf-overlay-header">
            <span>${config.title}</span>
            <button type="button" onclick="closeSourceOverlay()"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div class="drf-overlay-search">
            <div class="reg-search">
                <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <circle cx="11" cy="11" r="8"/><path d="M21 21l-4.35-4.35"/>
                </svg>
                <input type="text" id="universalSourceOverlaySearch" placeholder="${config.searchPlaceholder}" autocomplete="off">
            </div>
        </div>
        <div id="universalSourceOverlaySuggestions" class="drf-overlay-suggestions"></div>
        <div class="drf-overlay-selected">
            <div class="drf-overlay-selected-label">Selected (<span id="universalSourceOverlayCount">0</span>)</div>
            <div id="universalSourceOverlayChips" class="drf-overlay-chips"></div>
        </div>
    `;
    document.body.appendChild(overlay);

    const searchInput = document.getElementById('universalSourceOverlaySearch');
    searchInput.addEventListener('input', () => handleSourceOverlaySearch(config, searchInput));

    document.addEventListener('keydown', handleSourceOverlayEsc);
    searchInput.focus();
    refreshSourceOverlay(config);
}

/**
 * Renders and synchronizes source overlay in the DOM.
 *
 * @param {*} config
 */
function refreshSourceOverlay(config) {
    const container = document.getElementById('universalSourceOverlayChips');
    const countEl = document.getElementById('universalSourceOverlayCount');
    if (!container) return;
    const items = config.getSelected();
    countEl.textContent = items.length;

    container.innerHTML = items.length === 0
        ? '<div class="drf-overlay-empty">No offices selected yet</div>'
        : items.map(item => `
            <div class="drf-overlay-chip">
                <i class="fa-solid fa-building"></i>
                <span>${escapeHtml(item.label)}</span>
                <button type="button" onclick="removeSourceOverlayItem('${escapeHtml(config.key)}', '${escapeHtml(item.id)}')"><i class="fa-solid fa-xmark"></i></button>
            </div>
        `).join('');

    if (config.onChange) config.onChange();
}

/**
 * Handles source overlay search event or response.
 *
 * @param {*} config
 * @param {*} input
 */
function handleSourceOverlaySearch(config, input) {
    const dropdown = document.getElementById('universalSourceOverlaySuggestions');
    const q = input.value.trim();
    if (q.length < 1) { dropdown.style.display = 'none'; return; }

    const selectedIds = config.getSelected()
        .map(i => i.id.split(':').pop());
    const filtered = filterItems(config.getList(), config.labelKey, q)
        .filter(o => !selectedIds.includes(String(o[config.idKey])));

    if (filtered.length === 0) {
        dropdown.innerHTML = `<div class="drf-overlay-noresult">No matching ${config.itemLabelPlural} found</div>`;
        dropdown.style.display = 'block';
        return;
    }

    dropdown.innerHTML = filtered.map(o =>
        `<div onmousedown="pickSourceOverlayOffice('${config.key}', ${o[config.idKey]})">${o[config.labelKey]}</div>`
    ).join('');
    dropdown.style.display = 'block';
}

/**
 * Picks source overlay office.
 *
 * @param {*} key
 * @param {*} officeId
 */
window.pickSourceOverlayOffice = function (key, officeId) {
    const config = window.__sourceOverlayConfigs[key];
    if (!config) return;
    config.addOffice(officeId);
    document.getElementById('universalSourceOverlaySearch').value = '';
    document.getElementById('universalSourceOverlaySuggestions').style.display = 'none';
    refreshSourceOverlay(config);
};

/**
 * Removes specified source overlay item.
 *
 * @param {*} key
 * @param {*} id
 */
window.removeSourceOverlayItem = function (key, id) {
    const config = window.__sourceOverlayConfigs[key];
    if (!config) return;
    config.removeItem(id);
    refreshSourceOverlay(config);
};

document.addEventListener('DOMContentLoaded', renderRelatedDocsChips);

/**
 * Related docs query.
 *
 * @param {*} input
 */
function relatedDocsQuery(input) {
    const raw = String(input?.value || '');
    const lastComma = raw.lastIndexOf(',');
    return (lastComma === -1 ? raw : raw.slice(lastComma + 1)).trim();
}

/**
 * Renders and synchronizes related docs input in the DOM.
 */
function syncRelatedDocsInput() {
    const input = document.getElementById('relatedDocsSearch');
    if (!input) return;
    if (relatedDocsSelected.length === 0) {
        input.value = '';
        return;
    }
    input.value = relatedDocsSelected.map(d => d.doc_title || d.doc_no || '').join(', ') + ', ';
    const len = input.value.length;
    try { input.setSelectionRange(len, len); } catch (e) {}
}

/**
 * Handles related doc focus event or response.
 *
 * @param {*} input
 */
window.handleRelatedDocFocus = function (input) {
    closeRelatedDocsSelectedPanel();
    syncRelatedDocsInput();
};

/**
 * Handles related doc search event or response.
 *
 * @param {*} input
 */
window.handleRelatedDocSearch = function (input) {
    clearTimeout(window.__relatedDocsTimer);
    if (window.__relatedDocsAbort) {
        try { window.__relatedDocsAbort.abort(); } catch (e) {}
    }
    const q = relatedDocsQuery(input);
    const dropdown = document.getElementById('relatedDocsResults');

    closeRelatedDocsSelectedPanel();

    if (q.length < 1) { dropdown.style.display = 'none'; return; }

    window.__relatedDocsTimer = setTimeout(async () => {
        const abort = new AbortController();
        window.__relatedDocsAbort = abort;
        try {
            const excludeId = document.getElementById('requestId')?.value || '';
            const url = '/dcs/api/documents/search?latest_only=1&q=' + encodeURIComponent(q)
                + (excludeId ? '&exclude_request_id=' + excludeId : '');
            const res = await fetch(url, { signal: abort.signal, headers: { 'Accept': 'application/json' } });
            if (!res.ok) {
                dropdown.innerHTML = '<div class="reg-reldocs-noresult">Could not search documents. Try again.</div>';
                dropdown.style.display = 'block';
                return;
            }
            const data = await res.json();
            relatedDocsCache = (Array.isArray(data) ? data : []).filter(d => !relatedDocsSelected.some(s => s.masterlist_id === d.masterlist_id));

            if (relatedDocsCache.length === 0) {
                dropdown.innerHTML = '<div class="reg-reldocs-noresult">No latest document matches "' + escapeHtml(q) + '".</div>';
                dropdown.style.display = 'block';
                return;
            }
            dropdown.innerHTML = relatedDocsCache
                .map(d => `<div onmousedown="pickRelatedDoc(${Number(d.masterlist_id)})">${escapeHtml(d.label || d.doc_title || '')}</div>`)
                .join('');
            dropdown.style.display = 'block';
        } catch (e) {
            if (e && e.name === 'AbortError') return;
            dropdown.innerHTML = '<div class="reg-reldocs-noresult">Could not search documents. Try again.</div>';
            dropdown.style.display = 'block';
        }
    }, 80);
};

/**
 * Picks related doc.
 *
 * @param {*} id
 */
window.pickRelatedDoc = function (id) {
    const doc = relatedDocsCache.find(d => d.masterlist_id === id);
    if (!doc || relatedDocsSelected.some(d => d.masterlist_id === id)) return;
    relatedDocsSelected.push(doc);
    renderRelatedDocsChips();
    syncRelatedDocsInput();
    document.getElementById('relatedDocsResults').style.display = 'none';
    if (typeof window.__regEditMarkDirty === 'function') window.__regEditMarkDirty();
};

/**
 * Removes specified related doc.
 *
 * @param {*} id
 * @param {*} event
 */
window.removeRelatedDoc = function (id, event) {
    if (event) event.stopPropagation();
    relatedDocsSelected = relatedDocsSelected.filter(d => d.masterlist_id !== id);
    renderRelatedDocsChips();
    syncRelatedDocsInput();
    if (typeof window.__regEditMarkDirty === 'function') window.__regEditMarkDirty();
};

/**
 * Toggles or switches related docs selected.
 *
 * @param {*} e
 */
window.toggleRelatedDocsSelected = function (e) {
    if (e) e.stopPropagation();
    document.getElementById('relatedDocsResults').style.display = 'none';

    relatedDocsSelectedPanelOpen = !relatedDocsSelectedPanelOpen;
    const panel = document.getElementById('relatedDocsSelectedPanel');
    const icon = document.getElementById('relatedDocsArrowIcon');
    panel.style.display = relatedDocsSelectedPanelOpen ? 'block' : 'none';
    icon.style.transform = relatedDocsSelectedPanelOpen ? 'rotate(180deg)' : '';
};

/**
 * Closes or dismisses the related docs selected panel.
 */
function closeRelatedDocsSelectedPanel() {
    relatedDocsSelectedPanelOpen = false;
    const panel = document.getElementById('relatedDocsSelectedPanel');
    const icon = document.getElementById('relatedDocsArrowIcon');
    if (panel) panel.style.display = 'none';
    if (icon) icon.style.transform = '';
}

/**
 * Renders and synchronizes related docs chips in the DOM.
 */
function renderRelatedDocsChips() {
    const container = document.getElementById('relatedDocsChips');
    if (!container) return;

    const widgetEl = document.getElementById('relatedDocsWidget');
    const arrowBtn = widgetEl ? widgetEl.querySelector('.reg-reldocs-arrow-btn') : null;
    if (arrowBtn) {
        let badge = arrowBtn.querySelector('.reg-reldocs-count-badge');
        if (relatedDocsSelected.length > 0) {
            if (!badge) {
                badge = document.createElement('span');
                badge.className = 'reg-reldocs-count-badge';
                arrowBtn.insertBefore(badge, arrowBtn.firstChild);
            }
            badge.textContent = String(relatedDocsSelected.length);
            arrowBtn.classList.add('has-count');
            arrowBtn.title = relatedDocsSelected.length + ' selected — click to view';
        } else {
            if (badge) badge.remove();
            arrowBtn.classList.remove('has-count');
            arrowBtn.title = 'View selected';
        }
    }

    const panelEl = document.getElementById('relatedDocsSelectedPanel');
    if (panelEl) {
        let head = panelEl.querySelector('.reg-office-sugg-head');
        if (relatedDocsSelected.length > 0) {
            if (!head) {
                head = document.createElement('div');
                head.className = 'reg-office-sugg-head';
                panelEl.insertBefore(head, panelEl.firstChild);
            }
            head.innerHTML = '<span>Selected related documents</span>'
                + '<span class="reg-office-sugg-count">' + relatedDocsSelected.length + ' selected</span>';
        } else if (head) {
            head.remove();
        }
    }

    if (relatedDocsSelected.length === 0) {
        container.innerHTML = '<div class="reg-reldocs-empty">No documents selected yet</div>';
        return;
    }

    container.innerHTML = relatedDocsSelected.map(d => `
        <div class="reg-reldocs-chip">
            <input type="hidden" name="relatedDocumentIds[]" value="${d.masterlist_id}">
            <span class="reg-reldocs-chip-title">${escapeHtml(d.doc_title || '')}</span>
            <span class="reg-reldocs-chip-no">${escapeHtml(d.doc_no || '')}</span>
            <button type="button" onclick="removeRelatedDoc(${d.masterlist_id}, event)"><i class="fa-solid fa-xmark"></i></button>
        </div>`).join('');
    syncRelatedDocsInput();
}

document.addEventListener('click', function (e) {
    const widget = document.getElementById('relatedDocsWidget');
    if (widget && !widget.contains(e.target)) {
        document.getElementById('relatedDocsResults').style.display = 'none';
        closeRelatedDocsSelectedPanel();
    }
});

// ══════════════════════════════════════════════
// KEYWORDS CHIP INPUT
// ══════════════════════════════════════════════
function initKeywordsWidget(root = document) {
    root.querySelectorAll('[data-keywords-widget]').forEach((widget) => {
        if (widget.dataset.bound === '1') return;
        widget.dataset.bound = '1';

        const chipsEl = widget.querySelector('[data-keywords-chips]');
        const entry = widget.querySelector('[data-keywords-entry]');
        const hidden = widget.querySelector('input[type="hidden"][name="keywords"]');
        const box = widget.querySelector('[data-keywords-box]');
        if (!chipsEl || !entry || !hidden) return;

        const normalize = (raw) => String(raw || '')
            .split(/[,;\n]+/)
            .map((part) => part.trim())
            .filter(Boolean);

        const uniquePush = (list, value) => {
            const exists = list.some((item) => item.toLowerCase() === value.toLowerCase());
            if (!exists) list.push(value);
            return list;
        };

        const readTokens = () => normalize(hidden.value);

        const writeTokens = (tokens) => {
            hidden.value = tokens.join(', ');
            chipsEl.innerHTML = tokens.map((token) => (
                '<span class="reg-keyword-chip">' +
                    '<span title="' + escapeHtml(token) + '">' + escapeHtml(token) + '</span>' +
                    '<button type="button" aria-label="Remove keyword" data-keyword-remove="' + escapeHtml(token) + '">' +
                        '<i class="fa-solid fa-xmark"></i>' +
                    '</button>' +
                '</span>'
            )).join('');
        };

        const addTokens = (raw) => {
            const next = readTokens();
            normalize(raw).forEach((token) => uniquePush(next, token));
            writeTokens(next);
            entry.value = '';
        };

        const removeToken = (token) => {
            writeTokens(readTokens().filter((item) => item.toLowerCase() !== String(token).toLowerCase()));
        };

        writeTokens(readTokens());
        widget.__seedKeywords = (raw) => {
            writeTokens(normalize(raw));
        };

        box?.addEventListener('click', (e) => {
            if (e.target.closest('[data-keyword-remove]')) return;
            entry.focus();
        });

        chipsEl.addEventListener('click', (e) => {
            const btn = e.target.closest('[data-keyword-remove]');
            if (!btn) return;
            e.preventDefault();
            removeToken(btn.getAttribute('data-keyword-remove') || '');
            entry.focus();
        });

        entry.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ',' || e.key === 'Tab') {
                if (!entry.value.trim()) {
                    if (e.key === ',') e.preventDefault();
                    return;
                }
                e.preventDefault();
                addTokens(entry.value);
                return;
            }
            if (e.key === 'Backspace' && !entry.value) {
                const tokens = readTokens();
                if (!tokens.length) return;
                tokens.pop();
                writeTokens(tokens);
            }
        });

        entry.addEventListener('blur', () => {
            if (entry.value.trim()) addTokens(entry.value);
        });

        entry.addEventListener('paste', (e) => {
            const text = e.clipboardData?.getData('text') || '';
            if (!text.includes(',') && !text.includes(';') && !text.includes('\n')) return;
            e.preventDefault();
            addTokens(text);
        });
    });
}

// ══════════════════════════════════════════════
// SELECT PROTECTION
// (guards against selects being changed by anything other than a real user gesture)
// ══════════════════════════════════════════════
function initSelectProtection() {
    const selects = {
        versionType: { el: document.getElementById("versionType"), handler: handleVersionChange },
        docType: { el: document.getElementById("docType"), handler: handleDocTypeChange },
        subType: { el: document.getElementById("subType"), handler: validateChecklistState },
    };

    const userTouched = {};

    Object.keys(selects).forEach(key => {
        userTouched[key] = false;
        const { el, handler } = selects[key];

        el.addEventListener("pointerdown", () => { userTouched[key] = true; });
        el.addEventListener("keydown", () => { userTouched[key] = true; });

        el.addEventListener("change", function (event) {
            if (!userTouched[key] && !event.isTrusted) {
                this.value = this.dataset.lastValid || "";
                return;
            }
            userTouched[key] = false;
            this.dataset.lastValid = this.value;
            handler();
        });

        el.addEventListener("input", function () {
            if (!userTouched[key]) {
                this.value = this.dataset.lastValid || "";
            }
        });
    });
}

// ══════════════════════════════════════════════
// FILE INPUTS
// ══════════════════════════════════════════════
function assignDroppedFiles(input, files) {
    if (!input || !files || files.length === 0) return false;
    try {
        input.files = files;
    } catch (err) {
        try {
            const dt = new DataTransfer();
            dt.items.add(files[0]);
            input.files = dt.files;
        } catch (err2) {
            return false;
        }
    }
    return !!(input.files && input.files.length > 0);
}

/**
 * Initializes and sets up file inputs.
 */
function initFileInputs() {
    document.querySelectorAll('.reg-upload').forEach(container => {
        const input = container.querySelector('input[type="file"]');
        if (!input || input.dataset.bound) return;
        input.setAttribute('accept', '.pdf');
        input.dataset.bound = "true";

        const icon = container.querySelector('i');
        const label = container.querySelector('span');
        const originalText = label ? label.textContent : 'Choose scanned PDF';
        if (!container.querySelector('.reg-upload-limit-pill')) {
            const pill = document.createElement('em');
            pill.className = 'reg-upload-limit-pill';
            pill.textContent = 'PDF · Max ' + MAX_FILE_SIZE_MB + ' MB';
            container.appendChild(pill);
        }

        input.addEventListener('change', function () {
            processUploadAreaFile(this, container, icon, label, originalText);
        });

        container.addEventListener('dragover', function (e) {
            e.preventDefault();
            container.classList.add('reg-upload-drag');
        });

        container.addEventListener('dragleave', function () {
            container.classList.remove('reg-upload-drag');
        });

        container.addEventListener('drop', function (e) {
            e.preventDefault();
            container.classList.remove('reg-upload-drag');
            if (assignDroppedFiles(input, e.dataTransfer.files)) {
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });
    });

    document.querySelectorAll('.reg-upload-cell').forEach(cell => {
        const input = cell.querySelector('input[type="file"]');
        if (!input || input.dataset.bound) return;
        input.setAttribute('accept', '.pdf');
        input.dataset.bound = "true";

        input.addEventListener('change', function () {
            processUploadCellFile(this, cell);
        });
    });

    document.querySelectorAll('#revisionTableBody input[type="file"]').forEach(input => {
        if (input.dataset.bound) return;
        input.setAttribute('accept', '.pdf');
        input.dataset.bound = "true";
        input.addEventListener('change', function () {
            validateTableFile(this);
        });
    });
}

/**
 * Process upload area file.
 *
 * @param {*} input
 * @param {*} container
 * @param {*} icon
 * @param {*} label
 * @param {*} originalText
 */
function processUploadAreaFile(input, container, icon, label, originalText) {
    container.classList.remove('reg-upload-success', 'reg-upload-error', 'reg-upload-drag');
    removeExistingError(container);
    removeUploadFieldActions(container);

    if (!input.files || !input.files[0]) {
        resetUploadArea(container, icon, label, originalText);
        return;
    }

    const file = input.files[0];
    const check = checkFile(file);

    if (!check.valid) {
        const errMsg = fileTypeErrorMessage(check, file);
        showUploadFieldError(container, errMsg);
        container.classList.add('reg-upload-error');
        if (icon) {
            icon.className = 'fa-solid fa-circle-exclamation';
            icon.style.color = '#dc2626';
        }
        if (label) {
            label.textContent = errMsg;
            label.style.color = '#b91c1c';
            label.style.fontWeight = '600';
        }
        input.value = '';
        return;
    }

    container.classList.add('reg-upload-success');

    setFileIcon(icon, check.ext);
    label.textContent = file.name;
    label.style.color = 'var(--reg-success)';
    label.style.fontWeight = '600';

    attachUploadFieldActions(container, input, file, icon, label, originalText);

    if (check.ext === 'pdf' && file.size <= OCR_MAX_FILE_SIZE && (input.id === 'drfFile' || input.id === 'scanneddist')) {
        triggerScanExtraction(input, file, input.id === 'scanneddist' ? 'distribution' : 'drf');
    }
}

/**
 * Triggers scan extraction.
 *
 * @param {*} input
 * @param {*} file
 * @param {*} section
 */
function triggerScanExtraction(input, file, section) {
    section = section || 'drf';
    const formData = new FormData();
    formData.append('scan', file);
    formData.append('section', section);
    formData.append('_token', document.querySelector('meta[name="csrf-token"]')?.content
        || document.querySelector('input[name="_token"]')?.value);

    const container = input.closest('.reg-upload');
    const label = container?.querySelector('span');
    const originalLabelText = label ? label.textContent : '';
    if (label) label.textContent = 'Reading scanned document...';

    // OCR is best-effort: never treat failure as a failed upload.
    fetch('/dcs/register/extract-scan', { method: 'POST', body: formData })
        .then(async r => {
            const data = await r.json().catch(() => ({}));
            if (label) label.textContent = originalLabelText;
            container?.classList.remove('reg-upload-error');
            container?.classList.add('reg-upload-success');

            if (data.extracted) {
                const fields = data.fields || {};
                const filled = section === 'distribution'
                    ? applyDistributionOffices(fields)
                    : (autofillDrfFields(fields) || applyDistributionOffices(fields));
                if (filled) {
                    removeExistingError(container);
                    return;
                }
                if (fields.drfNo || fields.drfTitle || fields.drfDate
                    || (fields.distributionOffices || []).length
                    || (fields.sourceOffices || []).length) {
                    removeExistingError(container);
                    return;
                }
            }

            if (data.diagnostics) {
                console.warn('[DRF OCR diagnostics]', data.diagnostics);
            }
            showOcrSoftHint(
                container,
                formatDrfOcrHint(data)
            );
        })
        .catch(err => {
            if (label) label.textContent = originalLabelText;
            container?.classList.remove('reg-upload-error');
            container?.classList.add('reg-upload-success');
            showOcrSoftHint(
                container,
                'Could not auto-fill DRF fields from this scan. Upload kept — fill them in manually.'
            );
            console.error('Extraction request failed:', err);
        });
}

/**
 * Autofills drf fields.
 *
 * @param {*} fields
 */
function autofillDrfFields(fields) {
    let filled = false;
    const map = {
        drfNo: 'drfNo',
        drfDate: 'drfDate',
        drfTitle: 'drfTitle',
    };
    Object.entries(map).forEach(([fieldKey, elId]) => {
        const value = fields[fieldKey];
        const el = document.getElementById(elId);
        if (value && el && (!el.value || el.classList.contains('reg-autofilled'))) {
            el.value = value;
            el.classList.add('reg-autofilled');
            filled = true;
            if (elId === 'drfTitle') {
                const ml = document.getElementById('masterlistDocTitle');
                if (ml) ml.value = value;
            }
        }
    });
    if (window.__sourceWidgets?.drf) {
        // Active offices only — never invent chips for inactive/unknown codes.
        try {
            const items = resolveActiveSourceUnitItems(fields);
            if (items.length > 0) {
                window.__sourceWidgets.drf.setSelectedItems(items);
                syncSourceUnitsAcrossSections(items, 'drf');
                filled = true;
            }
        } catch (err) {
            console.error('Source Unit autofill failed:', err);
        }
    }
    window.DCSScanNamePreview?.update();
    return filled;
}

/**
 * Reveals distribution section.
 */
function revealDistributionSection() {
    const cb = document.querySelector('#dynamicCheckboxes input[name="checklists[]"][value="5"]');
    if (cb && !cb.checked) {
        cb.checked = true;
        cb.dataset.lastChecked = 'true';
    }
    if (typeof toggleSection === 'function') toggleSection(5, true);
    const section = document.getElementById('section-5');
    if (section) section.style.display = 'block';
}

/**
 * Applies distribution offices.
 *
 * @param {*} fields
 */
function applyDistributionOffices(fields) {
    const offices = Array.isArray(fields?.distributionOffices) ? fields.distributionOffices : [];
    if (!offices.length || typeof addOffice !== 'function') return false;
    revealDistributionSection();
    let added = false;
    offices.forEach((office) => {
        const id = office?.id ?? office?.office_id;
        const name = office?.office_name || office?.office_code;
        if (!id || !name) return;
        addOffice(id, name, 'distBody', 'distTotal', 'distResults');
        added = true;
    });
    if (typeof syncDistClusterChipState === 'function') syncDistClusterChipState();
    return added;
}

/** Map OCR office payload → active catalog offices only (no free-text / inactive). */
function resolveActiveSourceUnitItems(fields) {
    const items = [];
    const seen = new Set();
    const pushFromCatalog = (office) => {
        if (!office) return;
        const id = office.office_id ?? office.id;
        const key = String(id);
        if (!key || seen.has(key)) return;
        seen.add(key);
        items.push({ type: 'office', id: office.office_id ?? office.id, label: office.office_name });
    };
    const findActive = (needle) => findOfficeByLabelOrCode(needle, allOffices)
        || allOffices.find(o => String(o.office_id) === String(needle));

    const offices = Array.isArray(fields.sourceOffices) ? fields.sourceOffices : [];
    offices.forEach((office) => {
        const id = office?.id ?? office?.sourceOfficeId;
        const code = office?.office_code || office?.office_name;
        pushFromCatalog(findActive(id) || (code ? findActive(code) : null));
    });

    if (items.length === 0 && Array.isArray(fields.sourceOfficeCodes)) {
        fields.sourceOfficeCodes.forEach((code) => pushFromCatalog(findActive(code)));
    }
    if (items.length === 0 && fields.sourceOfficeId) {
        pushFromCatalog(findActive(fields.sourceOfficeId));
    }
    if (items.length === 0 && (fields.sourceOfficeCode || fields.sourceUnit)) {
        String(fields.sourceOfficeCode || fields.sourceUnit)
            .split(/[,;\/|]+/)
            .map(s => s.trim())
            .filter(Boolean)
            .forEach((part) => pushFromCatalog(findActive(part)));
    }
    return items;
}

/**
 * Removes specified upload field actions.
 *
 * @param {*} container
 */
function removeUploadFieldActions(container) {
    if (!container) return;
    const actions = container.querySelector('.reg-upload-field-actions');
    if (actions?.dataset.blobUrl) {
        URL.revokeObjectURL(actions.dataset.blobUrl);
    }
    actions?.remove();
    container.querySelectorAll('.reg-file-remove').forEach(el => el.remove());
    container.classList.remove('reg-upload-has-file');
}

/**
 * Removes specified existing preview.
 *
 * @param {*} container
 */
function removeExistingPreview(container) {
    removeUploadFieldActions(container);
    const host = container?.closest('.reg-field') || container?.closest('td') || container?.parentElement;
    if (!host) return;
    host.querySelectorAll('.reg-upload-preview-actions').forEach(el => {
        if (el.dataset.blobUrl) {
            URL.revokeObjectURL(el.dataset.blobUrl);
        }
        el.remove();
    });
}

/**
 * Binds and registers upload field actions event listeners.
 *
 * @param {*} container
 * @param {*} input
 * @param {*} file
 * @param {*} icon
 * @param {*} label
 * @param {*} originalText
 */
function attachUploadFieldActions(container, input, file, icon, label, originalText) {
    removeUploadFieldActions(container);
    if (!container || !file) return;

    const check = checkFile(file);
    if (!check.valid) return;

    container.classList.add('reg-upload-has-file');

    const actions = document.createElement('div');
    actions.className = 'reg-upload-field-actions';

    if (check.ext === 'pdf') {
        const url = URL.createObjectURL(file);
        actions.dataset.blobUrl = url;
        actions.innerHTML =
            '<button type="button" class="reg-upload-view-btn">' +
                '<i class="fa-solid fa-eye"></i> View' +
            '</button>' +
            '<button type="button" class="reg-upload-clear" title="Remove file">' +
                '<i class="fa-solid fa-xmark"></i>' +
            '</button>';
        actions.querySelector('.reg-upload-view-btn')?.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            openFilePreviewModal(url, file.name);
        });
    } else {
        actions.innerHTML =
            '<button type="button" class="reg-upload-clear" title="Remove file">' +
                '<i class="fa-solid fa-xmark"></i>' +
            '</button>';
    }

    actions.querySelector('.reg-upload-clear')?.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        input.value = '';
        resetUploadArea(container, icon, label, originalText);
        if (input.id === 'uploadScannedCopy') {
            input.dispatchEvent(new Event('change'));
        }
    });

    container.appendChild(actions);
}

/**
 * Displays the file preview modal.
 *
 * @param {*} url
 * @param {*} title
 */
function openFilePreviewModal(url, title) {
    const overlay = document.getElementById('filePreviewModal');
    const frame = document.getElementById('filePreviewModalFrame');
    const titleEl = document.getElementById('filePreviewModalTitle');
    const loading = document.getElementById('filePreviewModalLoading');
    if (!overlay || !frame) return;

    if (loading) loading.hidden = false;
    frame.onload = () => { if (loading) loading.hidden = true; };
    frame.onerror = () => { if (loading) loading.hidden = true; };
    frame.src = url;
    if (titleEl) titleEl.textContent = title || 'File preview';
    overlay.classList.add('is-open');
    overlay.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
}

/**
 * Closes and hides the file preview modal.
 */
function closeFilePreviewModal() {
    const overlay = document.getElementById('filePreviewModal');
    const frame = document.getElementById('filePreviewModalFrame');
    const loading = document.getElementById('filePreviewModalLoading');
    if (!overlay) return;

    overlay.classList.remove('is-open');
    overlay.setAttribute('aria-hidden', 'true');
    if (loading) loading.hidden = true;
    if (frame) {
        frame.onload = null;
        frame.onerror = null;
        frame.src = 'about:blank';
    }
    document.body.style.overflow = '';
}

/**
 * Displays the compare revision modal.
 */
function openCompareRevisionModal() {
    resolveRevisedComparePrevious();
    const upload = document.getElementById('uploadScannedCopy');
    const prevUrl = window.__revisedComparePreviousUrl;
    const prevRev = window.__revisedComparePreviousRev;
    const overlay = document.getElementById('compareRevisionModal');
    const prevLabel = document.getElementById('compareRevisionPrevLabel');
    const newLabel = document.getElementById('compareRevisionNewLabel');

    if (!upload?.files?.[0]) {
        alert('Upload a new scanned copy before comparing revisions.');
        return;
    }
    if (!prevUrl) {
        const nextRev = document.getElementById('masterlistRevisionNo')?.value?.trim() || '?';
        alert('No scanned copy found for the previous revision before Rev ' + nextRev + '.');
        return;
    }
    if (!overlay) return;

    if (window.__compareRevisionNewBlobUrl) {
        URL.revokeObjectURL(window.__compareRevisionNewBlobUrl);
    }
    window.__compareRevisionNewBlobUrl = URL.createObjectURL(upload.files[0]);

    if (prevLabel) prevLabel.textContent = 'Previous revision' + (prevRev ? ' (Rev ' + prevRev + ')' : '');
    if (newLabel) {
        const nextRev = document.getElementById('masterlistRevisionNo')?.value?.trim();
        newLabel.textContent = 'New upload' + (nextRev ? ' (Rev ' + nextRev + ')' : '');
    }

    overlay.classList.add('is-open');
    overlay.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';

    if (typeof window.runRegisterPdfCompare === 'function') {
        window.runRegisterPdfCompare(prevUrl, window.__compareRevisionNewBlobUrl, {
            rightFile: upload.files[0],
        }).catch(() => {});
    }
}

/**
 * Closes and hides the compare revision modal.
 */
function closeCompareRevisionModal() {
    const overlay = document.getElementById('compareRevisionModal');
    const root = document.getElementById('registerPdfCompare');
    if (!overlay) return;

    overlay.classList.remove('is-open');
    overlay.setAttribute('aria-hidden', 'true');
    // Keep rendered compare DOM when possible; only clear volatile blob URL.
    // Re-open restores from local/session cache using file hash (not blob URL).
    if (window.__compareRevisionNewBlobUrl) {
        URL.revokeObjectURL(window.__compareRevisionNewBlobUrl);
        window.__compareRevisionNewBlobUrl = null;
    }
    document.body.style.overflow = '';
}

/**
 * Displays the upload preview overlay or dialog.
 *
 * @param {*} container
 * @param {*} file
 */
function showUploadPreview(container, file) {
    const input = container?.querySelector('input[type="file"]');
    if (!input) return;
    const icon = container.querySelector('i');
    const label = container.querySelector('span');
    const originalText = label?.dataset.originalText || 'Choose scanned PDF';
    attachUploadFieldActions(container, input, file, icon, label, originalText);
}

/**
 * Displays the upload field error overlay or dialog.
 *
 * @param {*} container
 * @param {*} message
 */
function showUploadFieldError(container, message) {
    removeExistingError(container);

    const err = document.createElement('div');
    err.className = 'reg-file-error';
    err.setAttribute('role', 'alert');
    err.innerHTML = '<i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> <span>' + escapeHtml(message) + '</span>';

    if (container && container.parentElement) {
        container.insertAdjacentElement('afterend', err);
    } else {
        const parent = container?.closest('.reg-field') || container?.parentElement;
        if (parent) parent.appendChild(err);
    }

    if (container) {
        container.style.animation = 'none';
        container.offsetHeight;
        container.style.animation = 'shake 0.4s ease';
    }
}

/** Soft OCR hint — does not mark the upload as failed. */
function showOcrSoftHint(container, message) {
    removeExistingError(container);
    const parent = container?.closest('.reg-field') || container?.parentElement;
    if (!parent) return;
    const hint = document.createElement('div');
    hint.className = 'reg-ocr-hint';
    hint.innerHTML = '<i class="fa-solid fa-circle-info"></i> ' + escapeHtml(message);
    parent.appendChild(hint);
}

/** Prefer server message; append missing-tool hints from diagnostics (no SSH needed). */
function formatDrfOcrHint(data) {
    let msg = data?.message
        || 'Could not auto-fill DRF fields from this scan. Upload kept — fill them in manually.';
    const stack = data?.diagnostics?.stack;
    if (!stack || typeof stack !== 'object') return msg;
    const missing = [];
    if (!stack.ghostscript) missing.push('Ghostscript');
    if (!stack.pdftoppm) missing.push('pdftoppm');
    if (!stack.imagick_ext) missing.push('Imagick');
    if (missing.length) {
        msg += ' Missing on server: ' + missing.join(', ') + '.';
    }
    return msg;
}

/**
 * Clears and resets upload area.
 *
 * @param {*} container
 * @param {*} icon
 * @param {*} label
 * @param {*} originalText
 */
function resetUploadArea(container, icon, label, originalText) {
    container.classList.remove('reg-upload-success', 'reg-upload-error', 'reg-upload-drag', 'reg-upload-has-file');
    container.style.borderColor = '';
    container.style.background = '';
    container.style.borderStyle = '';
    container.style.animation = '';

    clearFileIcon(icon, label, originalText);

    removeUploadFieldActions(container);
    removeExistingError(container);
}

/**
 * Removes specified existing error.
 *
 * @param {*} container
 */
function removeExistingError(container) {
    if (!container) return;
    container.querySelectorAll('.reg-file-error, .reg-ocr-hint').forEach(el => el.remove());
    const parent = container.closest('.reg-field') || container.parentElement;
    parent?.querySelectorAll(':scope > .reg-file-error, :scope > .reg-ocr-hint').forEach(el => el.remove());
}

/**
 * Clears and resets upload cell.
 *
 * @param {*} cell
 * @param {*} icon
 * @param {*} label
 * @param {*} originalText
 */
function resetUploadCell(cell, icon, label, originalText) {
    cell.classList.remove('reg-upload-cell-success', 'reg-upload-cell-error');
    cell.style.borderColor = '';
    cell.style.background = '';
    clearFileIcon(icon, label, originalText);
    removeExistingError(cell);
    removeExistingPreview(cell);
}

/**
 * Process upload cell file.
 *
 * @param {*} input
 * @param {*} cell
 */
function processUploadCellFile(input, cell) {
    const label = cell.querySelector('span');
    const icon = cell.querySelector('i');
    const originalText = 'No file chosen';

    resetUploadCell(cell, icon, label, originalText);

    if (!input.files || !input.files[0]) return;

    const file = input.files[0];
    const check = checkFile(file);

    if (!check.valid) {
        showUploadFieldError(cell, fileTypeErrorMessage(check, file));
        clearFileIcon(icon, label, originalText);
        input.value = '';
        return;
    }

    cell.classList.add('reg-upload-cell-success');
    cell.style.borderColor = 'var(--reg-success-border)';
    cell.style.background = 'var(--reg-success-bg)';
    setFileIcon(icon, check.ext);
    label.textContent = file.name;
    label.style.color = 'var(--reg-success)';
    label.style.fontWeight = '600';
    showUploadPreview(cell, file);
}

/**
 * Validates and verifies table file.
 *
 * @param {*} input
 */
function validateTableFile(input) {
    const td = input.closest('td');
    removeExistingError(td);
    removeExistingPreview(td);

    if (!input.files || !input.files[0]) return;

    const file = input.files[0];
    const check = checkFile(file);

    if (!check.valid) {
        const errDiv = document.createElement('div');
        errDiv.className = 'reg-file-error';
        errDiv.innerHTML = '<i class="fa-solid fa-circle-exclamation"></i> ' +
            escapeHtml(fileTypeErrorMessage(check, file));
        td.appendChild(errDiv);
        input.value = '';
        return;
    }

    showUploadPreview(td, file);
}

// ══════════════════════════════════════════════
// VERSION CHANGE
// ══════════════════════════════════════════════
async function handleVersionChange() {
    if (window.__officeIntakeIdentityLocked) {
        lockOfficeIntakeRegistrationIdentity();
        return;
    }
    if (window.__recurIdentityLocked) {
        lockRecurRegistrationIdentity();
        return;
    }
    if (window.__reviseIdentityLocked) {
        lockReviseRegistrationIdentity();
        return;
    }
    const versionSelect = document.getElementById("versionType");
    const versionId = versionSelect.value;
    const docTypeSelect = document.getElementById("docType");
    const subTypeSelect = document.getElementById("subType");

    // Unlock Document Type immediately when a version is set. Must happen before
    // the heavy form reset below — if anything throws (or Livewire rehydrates),
    // quick-action loads (?type=new|revised) were leaving Document Type stuck disabled.
    const hasVersion = String(versionId ?? "").trim() !== "";
    if (docTypeSelect) {
        docTypeSelect.disabled = !hasVersion;
        if (hasVersion) {
            docTypeSelect.removeAttribute("disabled");
        } else {
            docTypeSelect.setAttribute("disabled", "disabled");
        }
    }

    // Changing version invalidates the previous Document Type / form state.
    window.__isSyllabiMode = false;
    window.__syllabiModeLabel = 'Syllabi';
    window.__lastSubTypeId = null;
    window.__revisedFromDocNo = null;
    syllabiTitleManuallyEdited = false;
    docNoDuplicate = false;
    clearRevNoHint();

    const fromInput = document.getElementById('revisedFromDocNo');
    if (fromInput) fromInput.value = '';
    clearRevisedApprovalContext();

    ["section-1", "section-2", "section-3", "section-4", "section-5", "section-approval", "section-approval-toggle", "section-syllabi", "formActions"].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.style.display = "none";
            resetTextLikeInputs(el);
            resetFileWidgetsIn(el);
        }
    });

    ['masterlistTimeSpentDisplay', 'retrievalTimeSpentDisplay', 'distributionTimeSpentDisplay'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.value = '--';
            el.style.color = '';
        }
    });
    ['masterlistTimeSpent', 'retrievalTimeSpent', 'distributionTimeSpent'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });

    ['drf', 'dcn', 'masterlist', 'masterlistOriginator'].forEach(key => {
        if (window.__sourceWidgets?.[key]) window.__sourceWidgets[key].reset();
    });
    ['drfSourceUnitSearch', 'dcnSourceUnitSearch', 'masterlistSourceSearch', 'masterlistOriginatorSearch'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });

    relatedDocsSelected = [];
    if (typeof renderRelatedDocsChips === 'function') renderRelatedDocsChips();

    ['retrievalBody', 'distBody'].forEach(tbodyId => {
        const tbody = document.getElementById(tbodyId);
        if (tbody) tbody.innerHTML = emptyOfficeRowHTML(tbodyId);
    });
    ['totalRetrievalCopies', 'totalDistCopies'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.textContent = '0';
    });

    const revisionBody = document.getElementById('revisionTableBody');
    if (revisionBody) {
        revisionBody.querySelectorAll('tr[data-uid]').forEach(tr => removeRevisionRowDropdowns(tr));
        revisionBody.innerHTML = '';
        ensureBlankRevisionRow(revisionBody);
        const newRow = revisionBody.querySelector('tr');
        bindTableFileInput(newRow.querySelector('input[type="file"]'));
        bindRevisionRowSearch(newRow);
    }

    if (typeof resetSyllabiSection === 'function') resetSyllabiSection();
    if (typeof resetMasterlistNoOfPagesField === 'function') resetMasterlistNoOfPagesField();
    if (typeof setSyllabiStep === 'function') setSyllabiStep(1);

    const hintEl = document.getElementById('docNoHint');
    if (hintEl) {
        hintEl.innerHTML = '';
        hintEl.style.color = '';
        hintEl.dataset.valid = '';
    }

    if (docTypeSelect) {
        docTypeSelect.value = "";
        docTypeSelect.dataset.lastValid = "";
        // Re-assert after resets (some paths may re-apply disabled).
        docTypeSelect.disabled = !hasVersion;
        if (hasVersion) {
            docTypeSelect.removeAttribute("disabled");
        } else {
            docTypeSelect.setAttribute("disabled", "disabled");
        }
    }
    if (subTypeSelect) {
        subTypeSelect.innerHTML = '<option value="" selected disabled>Select sub-type</option>';
        subTypeSelect.disabled = true;
        subTypeSelect.setAttribute("disabled", "disabled");
        subTypeSelect.dataset.lastValid = "";
    }
    syncSubTypeField("");
    disableApproval();
    clearValidation();

    // Mode first (New vs Revised), then checklists — never restore sections
    // from a prior Document Type while version is being changed.
    updateRegistrationMode();
    resetSupersedeFinder();

    if (!versionId) {
        renderChecklists([
            { checklist_id: 1, checklist_name: "Document Request Form" },
            { checklist_id: 2, checklist_name: "Document Change Notice" },
            { checklist_id: 3, checklist_name: "Masterlist Registration" },
            { checklist_id: 4, checklist_name: "Document Retrieval" },
            { checklist_id: 5, checklist_name: "Document Distribution" },
        ], true);
        lockChecklist();
        return;
    }

    try {
        const byVersion = (window.__registerCatalog && window.__registerCatalog.checklistsByVersion) || {};
        const checklists = byVersion[String(versionId)] || [];
        renderChecklists(checklists, true);
        lockChecklist();
    } catch (err) {
        console.error("Failed to load checklists:", err);
        lockChecklist();
    }

    // Final unlock — Livewire/Volt hydration can restore server HTML (disabled)
    // after the first pass when landing from dashboard quick actions.
    if (docTypeSelect && hasVersion) {
        docTypeSelect.disabled = false;
        docTypeSelect.removeAttribute("disabled");
    }

    // Manual Register: leave Version Type editable so the user can switch
    // New / Revised / Recurring. Quick actions (?type=…) and office intake
    // still call lockVersionTypeSelect() on their own paths.
}

// ══════════════════════════════════════════════
// DOC TYPE CHANGE
// ══════════════════════════════════════════════
function resetTextLikeInputs(el) {
    el.querySelectorAll('input[type="text"], input[type="number"], input[type="date"], input[type="time"], textarea').forEach(input => {
        input.value = '';
    });
    el.querySelectorAll('select').forEach(sel => { sel.selectedIndex = 0; });
}

/**
 * Clears and resets file widgets in.
 *
 * @param {*} el
 */
function resetFileWidgetsIn(el) {
    el.querySelectorAll('input[type="file"]').forEach(file => {
        file.value = '';
        const container = file.closest('.reg-upload');
        if (container) {
            const icon = container.querySelector('i');
            const label = container.querySelector('span');
            if (icon && label) resetUploadArea(container, icon, label, 'Choose scanned PDF');
        }
    });

    el.querySelectorAll('.reg-upload-cell').forEach(cell => {
        const icon = cell.querySelector('i');
        const label = cell.querySelector('span');
        if (icon && label) resetUploadCell(cell, icon, label, 'No file chosen');
    });
}

/** Clear DRF/DCN/masterlist/distribution section inputs (keeps Version / Doc Type / Sub-Type). */
function resetRegisterSectionInputs() {
    const hintEl = document.getElementById('docNoHint');
    if (hintEl) {
        hintEl.innerHTML = '';
        hintEl.style.color = '';
        hintEl.dataset.valid = '';
    }

    ["section-1", "section-2", "section-3", "section-4", "section-5", "section-approval", "section-approval-toggle", "formActions"].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.style.display = "none";
            resetTextLikeInputs(el);
            resetFileWidgetsIn(el);
        }
    });

    ['masterlistTimeSpentDisplay', 'retrievalTimeSpentDisplay', 'distributionTimeSpentDisplay'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.value = '--';
            el.style.color = '';
        }
    });
    ['masterlistTimeSpent', 'retrievalTimeSpent', 'distributionTimeSpent'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });

    ['drf', 'dcn', 'masterlist', 'masterlistOriginator'].forEach(key => {
        if (window.__sourceWidgets?.[key]) window.__sourceWidgets[key].reset();
    });
    ['drfSourceUnitSearch', 'dcnSourceUnitSearch', 'masterlistSourceSearch', 'masterlistOriginatorSearch'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });

    relatedDocsSelected = [];
    if (typeof renderRelatedDocsChips === 'function') renderRelatedDocsChips();

    ['retrievalBody', 'distBody'].forEach(tbodyId => {
        const tbody = document.getElementById(tbodyId);
        if (tbody) tbody.innerHTML = emptyOfficeRowHTML(tbodyId);
    });
    ['totalRetrievalCopies', 'totalDistCopies'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.textContent = '0';
    });

    const revisionBody = document.getElementById('revisionTableBody');
    if (revisionBody) {
        revisionBody.querySelectorAll('tr[data-uid]').forEach(tr => removeRevisionRowDropdowns(tr));
        revisionBody.innerHTML = '';
        ensureBlankRevisionRow(revisionBody);
        const newRow = revisionBody.querySelector('tr');
        bindTableFileInput(newRow.querySelector('input[type="file"]'));
        bindRevisionRowSearch(newRow);
    }

    if (typeof resetSyllabiSection === 'function') resetSyllabiSection();
    if (typeof resetMasterlistNoOfPagesField === 'function') resetMasterlistNoOfPagesField();
    if (typeof setSyllabiStep === 'function') setSyllabiStep(1);

    disableApproval();
    clearValidation();
    docNoDuplicate = false;
    if (typeof clearRevNoHint === 'function') clearRevNoHint();
    setSaveEnabled(true);
}

/**
 * Renders and synchronizes sub type field in the DOM.
 *
 * @param {*} docTypeId
 */
function syncSubTypeField(docTypeId) {
    const field = document.getElementById("subTypeField");
    if (!field) return;
    const tid = String(docTypeId || "").trim();
    if (!tid) {
        field.hidden = false;
        field.style.display = "";
        return;
    }
    const children = (typeof allDocTypes !== "undefined" ? allDocTypes : []).filter(
        (d) => String(d.parent_id) === tid
    );
    const show = children.length > 0;
    field.hidden = !show;
    field.style.display = show ? "" : "none";
}

/**
 * Handles doc type change event or response.
 */
function handleDocTypeChange() {
    const lockedTypeId = document.getElementById("docType")?.value || "";
    if (window.__officeIntakeIdentityLocked) {
        syncSubTypeField(lockedTypeId);
        lockOfficeIntakeRegistrationIdentity();
        return;
    }
    window.__isSyllabiMode = false;
    window.__syllabiModeLabel = 'Syllabi';
    window.__lastSubTypeId = null;
    syllabiTitleManuallyEdited = false;
    const docTypeSelect = document.getElementById("docType");
    const docTypeId = parseInt(docTypeSelect.value);
    const subTypeSelect = document.getElementById("subType");
    const syllabiSection = document.getElementById("section-syllabi");

    subTypeSelect.innerHTML = '<option value="" selected disabled>Select sub-type</option>';
    subTypeSelect.disabled = true;

    if (syllabiSection) syllabiSection.style.display = "none";

    // Office intake / Inventory revise already filled DCN/DRF/masterlist — don't wipe on type pick.
    if (!window.__officeIntakePrefill && !window.__inventoryRevisePrefill) {
        resetRegisterSectionInputs();
    }

    if (!docTypeId) {
        syncSubTypeField("");
        lockChecklist();
        resetSupersedeFinder();
        syncRecurFinder();
        return;
    }

    const children = allDocTypes.filter(d => String(d.parent_id) === String(docTypeId));
    syncSubTypeField(docTypeId);

    if (children.length > 0) {
        children.forEach(c => subTypeSelect.add(new Option(c.doc_type_name, c.doc_type_id)));
        subTypeSelect.disabled = false;
        subTypeSelect.removeAttribute("disabled");
        if (window.__officeIntakePrefill) {
            // Keep intake DCN/DRF sections visible while Sub-Type is chosen.
            restoreOfficeIntakePrefillIfNeeded();
        } else {
            lockChecklist();
        }
        maybeAutofillDocNo();
    } else {
        unlockChecklist();
        maybeAutofillDocNo();
        restoreOfficeIntakePrefillIfNeeded();
    }
    resetSupersedeFinder();
    syncRecurFinder();
    syncNonRevisableTypeUi();
    if (typeof syncRevisionNumberEditable === 'function') {
        syncRevisionNumberEditable();
    }
    if (typeof syncDocumentNumberLock === 'function') {
        syncDocumentNumberLock();
    }
    window.DCSScanNamePreview?.update();
    if (typeof window.regSyncSectionLayout === 'function') {
        window.regSyncSectionLayout(true);
    }
}

/**
 * Binds and registers table file input event listeners.
 *
 * @param {*} fileInput
 */
function bindTableFileInput(fileInput) {
    if (!fileInput) return;
    fileInput.dataset.bound = "true";
    fileInput.addEventListener('change', function () { validateTableFile(this); });
}

/** Clears every Syllabi/TOS-Rubrics field and table row. Shared by handleDocTypeChange()
 *  (doc type switch) and validateChecklistState() (sub-type switch, e.g. Syllabi → TOS/Rubrics),
 *  since either change can leave stale input behind otherwise. */
function resetMasterlistNoOfPagesField() {
    const mlPages = document.getElementById('masterlistNoOfPages');
    if (!mlPages) return;
    mlPages.readOnly = false;
    mlPages.style.background = '';
    mlPages.style.cursor = '';
}

/**
 * Clears and resets syllabi section.
 */
function resetSyllabiSection() {
    const syllabiBody = document.getElementById('syllabiTableBody');
    if (syllabiBody) {
        syllabiBody.querySelectorAll('tr[data-uid]').forEach(tr => removeSyllabiFacultyPicker(tr.dataset.uid));
        syllabiBody.innerHTML = '';
        syllabiGroupCounter = 0;
    }

    ['syllabiDocTitle'].forEach(id => {
        const el = document.getElementById(id);
        if (el) {
            el.value = '';
            el.readOnly = false;
            el.classList.remove('reg-field-locked');
        }
    });

    syllabiTitleManuallyEdited = false;
    // Fresh admin registration is editable (office-intake lock is set only when prefilling).
    if (!window.__officeIntakePrefill) {
        window.__officeIntakeSyllabiLocked = false;
    }

    const collegeSel = document.getElementById('syllabiCollege');
    const programSel = document.getElementById('syllabiProgram');
    const comboSel = document.getElementById('syllabiCollegeProgramCombo');
    const semSel = document.getElementById('syllabiSemester');
    const courseTypeSel = document.getElementById('syllabiCourseType');
    const sySel = document.getElementById('syllabiSchoolYear');
    const cpTrigger = document.getElementById('syllabiCpTrigger');

    // College is first in the cascade — keep it enabled for new Syllabi / TOS registration.
    if (collegeSel) {
        collegeSel.selectedIndex = 0;
        collegeSel.disabled = false;
        collegeSel.removeAttribute('disabled');
        collegeSel.classList.remove('reg-field-locked');
    }
    if (courseTypeSel) {
        courseTypeSel.selectedIndex = 0;
        courseTypeSel.disabled = true;
        courseTypeSel.classList.remove('reg-field-locked');
    }
    if (comboSel) { comboSel.selectedIndex = 0; comboSel.value = ''; }
    if (programSel) { programSel.innerHTML = '<option value="" selected disabled>Select program</option>'; programSel.disabled = true; }
    if (semSel) { semSel.selectedIndex = 0; semSel.disabled = true; }
    if (sySel) { sySel.selectedIndex = 0; sySel.disabled = true; }
    if (cpTrigger) {
        cpTrigger.disabled = true;
        cpTrigger.classList.remove('reg-field-locked');
        const labelEl = document.getElementById('syllabiCpTriggerLabel');
        if (labelEl) labelEl.textContent = 'Select college first';
    }
    if (typeof refreshSyllabiProgramPicker === 'function') {
        refreshSyllabiProgramPicker('', []);
    }
    if (typeof setSyllabiCpOpen === 'function') {
        setSyllabiCpOpen(false);
    }
    if (typeof applySyllabiCourseTypeLayout === 'function') applySyllabiCourseTypeLayout('');
    if (typeof refreshSyllabiYearLevelDisplay === 'function') refreshSyllabiYearLevelDisplay([]);
    if (typeof syncSyllabiContextCascade === 'function') syncSyllabiContextCascade();

    if (typeof setSyllabiContextTaken === 'function') {
        setSyllabiContextTaken(false);
    } else if (typeof setSyllabiContextHint === 'function') {
        setSyllabiContextHint('', false);
    } else {
        const hint = document.getElementById('syllabiContextHint');
        if (hint) {
            hint.style.display = 'none';
            hint.textContent = '';
            hint.classList.remove('is-error', 'is-ok');
        }
    }

    if (typeof updateSyllabiTotals === 'function') updateSyllabiTotals();
}

// ══════════════════════════════════════════════
// SUB-TYPE CHANGE
// ══════════════════════════════════════════════
function validateChecklistState() {
    const subTypeSelect = document.getElementById("subType");
    const subTypeId = subTypeSelect.value;
    const subTypeData = allDocTypes.find(d => d.doc_type_id == subTypeId);

    const syllabiSection = document.getElementById("section-syllabi");
    if (syllabiSection) syllabiSection.style.display = "none";

    if (!subTypeId) {
        window.__isSyllabiMode = false;
        window.__syllabiModeLabel = 'Syllabi';
        lockChecklist();
        resetSupersedeFinder();
        syncRecurFinder();
        maybeAutofillDocNo();
        return;
    }

    const isSyllabiLike = isSyllabiLikeSubType(subTypeId);
    const subTypeChanged = String(subTypeId) !== String(window.__lastSubTypeId ?? '');

    // Changing sub-type must clear section inputs so data from the previous
    // sub-type (e.g. Curriculum → Manuals/Policy) does not carry over.
    // Office intake prefill must survive the first type/subtype choice.
    if (!window.__officeIntakePrefill) {
        if (subTypeChanged && window.__lastSubTypeId != null && String(window.__lastSubTypeId) !== '') {
            resetRegisterSectionInputs();
            resetSupersedeFinder();
            if (syllabiSection) syllabiSection.style.display = "none";
        } else if (subTypeChanged) {
            resetSyllabiSection();
            resetSupersedeFinder();
        }
    }

    window.__lastSubTypeId = subTypeId;

    window.__isSyllabiMode = isSyllabiLike;
    window.__syllabiModeLabel = subTypeData ? subTypeData.doc_type_name : 'Syllabi';

    unlockChecklist();
    maybeAutofillDocNo();
    restoreOfficeIntakePrefillIfNeeded();

    // Enforce New / Rev 0 when subtype does not allow revision; hide DCN.
    syncNonRevisableTypeUi();
    if (!currentTypeAllowsRevision()) {
        if (typeof updateRegistrationMode === 'function') {
            updateRegistrationMode();
        }
    }
    if (typeof syncRevisionNumberEditable === 'function') {
        syncRevisionNumberEditable();
    }
    if (typeof syncDocumentNumberLock === 'function') {
        syncDocumentNumberLock();
    }

    if (!isSyllabiLike) {
        resetMasterlistNoOfPagesField();
        if (typeof window.regSyncSectionLayout === 'function') {
            window.regSyncSectionLayout(true);
        }
        return;
    }

    if (!syllabiSection) {
        if (typeof window.regSyncSectionLayout === 'function') {
            window.regSyncSectionLayout(true);
        }
        return;
    }

    applySyllabiSectionLabel();
    syllabiSection.style.display = "block";
    if (typeof window.regSyncSectionLayout === 'function') {
        window.regSyncSectionLayout(true);
    }
    setSyllabiStep(1);
    syncSyllabiToMasterlistFields();
    loadSyllabiContextDropdowns();
    // Ensure College (and College/Program picker) are selectable for new registrations.
    if (!window.__officeIntakeSyllabiLocked && !window.__recurSyllabiLocked && typeof unlockSyllabiContextDropdowns === 'function') {
        unlockSyllabiContextDropdowns();
    }
    if (typeof syncSyllabiContextCascade === 'function') {
        syncSyllabiContextCascade();
    }
    if (typeof restoreSyllabiContextSelection === 'function') {
        restoreSyllabiContextSelection();
    }
    if (document.getElementById("syllabiTableBody").children.length === 0) {
        addSyllabiRow();
    }
    setTimeout(() => {
        syllabiSection.querySelectorAll('.reg-upload-cell').forEach(cell => {
            const input = cell.querySelector('input[type="file"]');
            if (input && !input.dataset.bound) {
                input.setAttribute('accept', '.pdf');
                input.dataset.bound = "true";
                input.addEventListener('change', function () {
                    processUploadCellFile(this, cell);
                });
            }
        });
    }, 50);
}

/** Updates the visible "Syllabi" card header/placeholder to reflect whichever
 *  syllabi-like sub-type (Syllabi or TOS/Rubrics) is currently selected. */
function applySyllabiSectionLabel() {
    const label = window.__syllabiModeLabel || 'Syllabi';
    const header = document.querySelector('#section-syllabi .reg-card-header span');
    if (header) header.textContent = label;

    const availHeader = document.getElementById('syllabiAvailabilityHeader');
    if (availHeader) {
        availHeader.textContent = /tos|rubric/i.test(label) ? (label + ' Availability') : 'Syllabi Availability';
    }

    document.querySelectorAll('#syllabiTableBody textarea[name="syllabiCourseName[]"], #syllabiTableBody input[name="syllabiCourseName[]"]').forEach(inp => {
        inp.placeholder = /tos/i.test(label) ? 'Enter course/exam name' : 'Enter course name';
    });
}

// ══════════════════════════════════════════════
// CHECKLIST
// ══════════════════════════════════════════════
/** Re-render version checklists when the box was wiped (quick-action / Livewire remorph). */
function ensureVersionChecklistsRendered() {
    const container = document.getElementById("dynamicCheckboxes");
    if (container?.querySelector('input[name="checklists[]"]')) {
        return true;
    }

    const versionId = document.getElementById("versionType")?.value;
    if (!String(versionId ?? "").trim()) {
        return false;
    }

    const byVersion = (window.__registerCatalog && window.__registerCatalog.checklistsByVersion) || {};
    let checklists = byVersion[String(versionId)] || [];
    if (!checklists.length && window.__lastVersionChecklists?.length) {
        checklists = window.__lastVersionChecklists;
    }
    if (!checklists.length) {
        return false;
    }

    renderChecklists(checklists, true);
    return !!container?.querySelector('input[name="checklists[]"]');
}

/**
 * Renders and synchronizes checklists in the DOM.
 *
 * @param {*} checklists
 * @param {*} disabled
 */
function renderChecklists(checklists, disabled) {
    const container = document.getElementById("dynamicCheckboxes");
    container.innerHTML = "";

    window.__lastVersionChecklists = Array.isArray(checklists) ? checklists.slice() : [];
    const visible = filterChecklistsForDocType(window.__lastVersionChecklists);

    visible.forEach(c => {
        const label = document.createElement("label");
        label.className = "reg-check-item";

        const cb = document.createElement("input");
        cb.type = "checkbox";
        cb.name = "checklists[]";
        cb.value = c.checklist_id;
        cb.autocomplete = "off";
        const isMasterlist = parseInt(c.checklist_id, 10) === 3;
        // While the form is locked (no type yet), Masterlist looks like every other disabled box.
        // After unlock, lockMasterlistChecklistOn() keeps it always-on with the native accent check.
        if (disabled) {
            cb.disabled = true;
        } else if (isMasterlist) {
            cb.disabled = false;
        }

        const span = document.createElement("span");
        span.textContent = c.checklist_name;

        label.appendChild(cb);
        label.appendChild(span);

        let userTouched = false;

        label.addEventListener("pointerdown", function (e) {
            if (e.target.disabled) return;
            userTouched = true;
        });

        label.addEventListener("keydown", function () {
            if (cb.disabled) return;
            userTouched = true;
        });

        cb.addEventListener("change", function () {
            const id = parseInt(this.value, 10);
            // Locked from office Request (or always-on Masterlist) — cannot uncheck.
            if (this.dataset.officeIntakeLocked === '1' || id === 3) {
                this.checked = true;
                this.dataset.lastChecked = "true";
                toggleSection(id, true);
                if (id === 3) syncMasterlistChecklistHidden();
                syncOfficeIntakeChecklistHiddens();
                return;
            }
            if (!userTouched) {
                this.checked = (this.dataset.lastChecked === "true");
                return;
            }
            userTouched = false;
            this.dataset.lastChecked = this.checked ? "true" : "false";
            toggleSection(id, this.checked);
        });

        container.appendChild(label);
    });

    if (!isRevisedMode()) {
        clearRetrievalSection();
    }
    syncRecurFinder();

    if (!disabled) {
        lockMasterlistChecklistOn();
    }
}

/** Masterlist (id 3) is always required — keep checked + submit via hidden when disabled. */
function syncMasterlistChecklistHidden() {
    const container = document.getElementById("dynamicCheckboxes");
    if (!container) return;
    container.querySelectorAll('input[type="hidden"][data-masterlist-checklist]').forEach(el => el.remove());
    const cb = container.querySelector('input[type="checkbox"][value="3"]');
    if (!cb || !cb.checked) return;
    // Enabled checkboxes already post; hidden is for the disabled locked case.
    if (!cb.disabled) return;
    const hidden = document.createElement('input');
    hidden.type = 'hidden';
    hidden.name = 'checklists[]';
    hidden.value = '3';
    hidden.dataset.masterlistChecklist = 'true';
    container.appendChild(hidden);
}

/** Hidden posts for office-Request locked checklists if a box is disabled. */
function syncOfficeIntakeChecklistHiddens() {
    const container = document.getElementById("dynamicCheckboxes");
    if (!container) return;
    container.querySelectorAll('input[type="hidden"][data-office-intake-checklist]').forEach((el) => el.remove());
    container.querySelectorAll('input[name="checklists[]"][data-office-intake-locked="1"]').forEach((cb) => {
        if (!cb.checked) return;
        // Enabled locked boxes already post with the form.
        if (!cb.disabled) return;
        const hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'checklists[]';
        hidden.value = String(cb.value);
        hidden.dataset.officeIntakeChecklist = 'true';
        container.appendChild(hidden);
    });
}

/**
 * From office Request: DRF / Masterlist / Distribution are already defined —
 * keep them checked and non-interactive (same lock look as Masterlist).
 */
function lockOfficeIntakeChecklistsOn() {
    if (!window.__officeIntakePrefill) return;
    const container = document.getElementById("dynamicCheckboxes");
    if (!container) return;

    const raw = Array.isArray(window.__officeIntakePrefill.checklistIds)
        ? window.__officeIntakePrefill.checklistIds.map((id) => parseInt(id, 10)).filter((id) => !Number.isNaN(id))
        : [];
    const wanted = new Set(raw.length ? raw : [1, 3, 5]);

    container.querySelectorAll('input[name="checklists[]"]').forEach((cb) => {
        const id = parseInt(cb.value, 10);
        if (!wanted.has(id)) {
            delete cb.dataset.officeIntakeLocked;
            return;
        }
        cb.checked = true;
        cb.disabled = false;
        cb.removeAttribute('disabled');
        cb.dataset.lastChecked = 'true';
        cb.dataset.officeIntakeLocked = '1';
        cb.closest('label')?.classList.add('reg-check-locked');
        toggleSection(id, true);
    });
    syncMasterlistChecklistHidden();
    syncOfficeIntakeChecklistHiddens();
}

/**
 * Locks masterlist checklist on.
 */
function lockMasterlistChecklistOn() {
    const container = document.getElementById("dynamicCheckboxes");
    if (!container) return;
    // Office Request locks the whole defined checklist set (DRF + Masterlist + Distribution).
    if (window.__officeIntakePrefill) {
        lockOfficeIntakeChecklistsOn();
        return;
    }
    const cb = container.querySelector('input[type="checkbox"][value="3"]');
    if (!cb) return;
    cb.checked = true;
    // Keep enabled so the check matches Distribution (native accent-color).
    cb.disabled = false;
    cb.dataset.lastChecked = "true";
    cb.closest("label")?.classList.add("reg-check-locked");
    toggleSection(3, true);
    syncMasterlistChecklistHidden();
}

/**
 * Locks checklist.
 */
function lockChecklist() {
    const container = document.getElementById("dynamicCheckboxes");
    container.querySelectorAll("input[type='checkbox']").forEach(cb => {
        cb.disabled = true;
        cb.checked = false;
        cb.dataset.lastChecked = "false";
        delete cb.dataset.officeIntakeLocked;
        cb.closest("label")?.classList.remove("reg-check-locked");
        toggleSection(parseInt(cb.value), false);
    });
    container.querySelectorAll('input[type="hidden"][data-masterlist-checklist]').forEach(el => el.remove());
    container.querySelectorAll('input[type="hidden"][data-office-intake-checklist]').forEach(el => el.remove());
    hideFormActions();
    disableApproval();

    const syllabiSection = document.getElementById("section-syllabi");
    if (syllabiSection) syllabiSection.style.display = "none";
}

/**
 * Unlocks checklist.
 */
function unlockChecklist() {
    // Quick actions can leave #dynamicCheckboxes empty after Livewire remorph.
    // Types without sub-types (Forms / External / Logbooks) call unlock immediately
    // and would otherwise show only Cancel/Save with no DRF/Masterlist sections.
    ensureVersionChecklistsRendered();

    const container = document.getElementById("dynamicCheckboxes");
    if (!container) return;

    // Re-render so leaf External/Forms/Logbooks show the right checklist set for New vs Revised.
    if (window.__lastVersionChecklists && window.__lastVersionChecklists.length) {
        renderChecklists(window.__lastVersionChecklists, false);
    }

    const suggested = suggestedChecklistIdsForCurrentDocType();

    container.querySelectorAll("input[type='checkbox']").forEach(cb => {
        const id = parseInt(cb.value, 10);
        const isMasterlist = id === 3;
        cb.disabled = false;
        cb.removeAttribute('disabled');
        // External / Forms / Logbooks:
        //   New → Masterlist + Distribution (DRF optional)
        //   Revised → DCN + Masterlist + Retrieval + Distribution
        // Other types: check all (existing behavior).
        cb.checked = suggested ? suggested.has(id) : true;
        if (isMasterlist) cb.checked = true;
        cb.dataset.lastChecked = cb.checked ? "true" : "false";
        toggleSection(id, cb.checked);
    });
    lockMasterlistChecklistOn();
    if (window.__officeIntakePrefill && typeof lockOfficeIntakeChecklistsOn === 'function') {
        lockOfficeIntakeChecklistsOn();
    }
    showFormActions();
    enableApproval();
    setTimeout(initFileInputs, 100);
    syncNonRevisableTypeUi();
    syncRecurFinder();

    ['btnSaveDocument', 'btnSaveAndAppraise'].forEach((id) => {
        const saveBtn = document.getElementById(id);
        if (saveBtn) saveBtn.style.display = "";
    });
}

/** Default checklist set for leaf parent types External / Forms / Logbooks. */
function recurFinderReady() {
    if (typeof isRecurringMode !== 'function' || !isRecurringMode()) return false;
    const docTypeId = document.getElementById('docType')?.value;
    if (!docTypeId) return false;
    const hasChildren = (allDocTypes || []).some(d => String(d.parent_id) === String(docTypeId));
    if (!hasChildren) return true;
    return !!(document.getElementById('subType')?.value);
}

/**
 * Locks recur revision field.
 *
 * @param {*} rev
 */
function lockRecurRevisionField(rev) {
    const revField = document.getElementById('masterlistRevisionNo');
    if (!revField) return;
    if (rev !== undefined && rev !== null && String(rev) !== '') {
        revField.dataset.recurRev = String(rev);
    }
    const keep = revField.dataset.recurRev ?? (revField.value === '' ? '0' : revField.value);
    revField.value = keep;
    revField.readOnly = true;
    revField.classList.add('reg-rev-locked');
    revField.classList.remove('reg-input-invalid');
    revField.style.background = '#f1f5f9';
    revField.style.borderColor = '';
    revField.style.cursor = 'default';
    revField.removeAttribute('title');
}

/**
 * Renders and synchronizes recur finder in the DOM.
 */
function syncRecurFinder() {
    const panel = document.getElementById('section-supersede');
    const on = recurFinderReady();
    if (panel) panel.style.display = on ? 'block' : 'none';
    if (on) {
        const dcn = document.getElementById('section-2');
        if (dcn) dcn.style.display = 'none';
        const retrieval = document.getElementById('section-4');
        if (retrieval) retrieval.style.display = 'none';
        bindSupersedeFinder();
    }
}

/**
 * Supersedes finder parts.
 */
function supersedeFinderParts() {
    return {
        no: (document.getElementById('supersedeDocNo')?.value || '').trim(),
        title: (document.getElementById('supersedeDocTitle')?.value || '').trim(),
        originator: (document.getElementById('supersedeDocOriginator')?.value || '').trim(),
    };
}

/**
 * Supersedes doc matches.
 *
 * @param {*} doc
 * @param {*} parts
 */
function supersedeDocMatches(doc, parts) {
    const no = String(doc.doc_no || '').toLowerCase();
    const title = String(doc.doc_title || '').toLowerCase();
    const origin = String(doc.originator_name || '').toLowerCase();
    if (parts.no && !no.includes(parts.no.toLowerCase())) return false;
    if (parts.title && !title.includes(parts.title.toLowerCase())) return false;
    if (parts.originator && !origin.includes(parts.originator.toLowerCase())) return false;
    return true;
}

/**
 * Supersedes result html.
 *
 * @param {*} doc
 * @param {*} index
 */
function formatShortMonthDate(raw) {
    const str = String(raw || '').trim();
    if (!str || str === '—') return '';
    const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    const isoFull = str.match(/^(\d{4})-(\d{1,2})-(\d{1,2})/);
    if (isoFull) {
        const y = isoFull[1];
        const m = parseInt(isoFull[2], 10);
        const d = parseInt(isoFull[3], 10);
        if (m >= 1 && m <= 12 && d >= 1 && d <= 31) {
            return months[m - 1] + ' ' + d + ', ' + y;
        }
    }
    const isoYm = str.match(/^(\d{4})-(\d{1,2})$/);
    if (isoYm) {
        const y = isoYm[1];
        const m = parseInt(isoYm[2], 10);
        if (m >= 1 && m <= 12) return months[m - 1] + ' ' + y;
    }
    return str;
}

function unifiedDocSuggestionHtml(doc, index, attrName) {
    const docNo = String(doc.doc_no || '').trim() || 'No Document No.';
    const docTitle = String(doc.doc_title || '').trim() || 'Untitled';
    const origin = String(doc.originator_name || '').trim() || 'No originator';
    const rev = (doc.revise_no !== null && doc.revise_no !== undefined) ? doc.revise_no : 0;
    const eff = formatShortMonthDate(doc.effectivity_date || doc.effectivity_date_label || doc.effectivity);
    return '<div class="reg-doc-finder-item" ' + attrName + '="' + index + '">'
        + '<div class="reg-doc-finder-item-top">'
        + '<span class="reg-doc-finder-item-title">' + escapeHtml(docTitle) + '</span>'
        + '<span class="reg-doc-finder-item-badges">'
        + '<span class="reg-doc-finder-code">' + escapeHtml(docNo) + '</span>'
        + '<span class="reg-doc-finder-rev">Rev ' + escapeHtml(String(rev)) + '</span>'
        + '</span>'
        + '</div>'
        + '<div class="reg-doc-finder-meta">'
        + '<span class="reg-doc-finder-meta-item"><i class="fa-solid fa-user"></i> ' + escapeHtml(origin) + '</span>'
        + (eff ? '<span class="reg-doc-finder-meta-item"><i class="fa-regular fa-calendar"></i> Eff. ' + escapeHtml(eff) + '</span>' : '')
        + '</div>'
        + '</div>';
}

function supersedeResultHtml(doc, index) {
    return unifiedDocSuggestionHtml(doc, index, 'data-supersede-idx');
}

/**
 * Revisions status text.
 *
 * @param {*} status
 */
function revisionStatusText(status) {
    const key = String(status || 'latest').toLowerCase();
    if (key === 'superseded') return 'Superseded';
    if (key === 'obsolete') return 'Obsolete';
    if (key === 'archived') return 'Archived';
    if (key === 'latest' || key === '') return 'Latest';
    // Already-formatted labels from the server (e.g. "Superseded").
    if (key === 'superseded' || status === 'Superseded') return 'Superseded';
    if (status === 'Obsolete') return 'Obsolete';
    if (status === 'Archived') return 'Archived';
    if (status === 'Latest') return 'Latest';
    return 'Latest';
}

/**
 * Sets the supersede loading value.
 *
 * @param {*} on
 */
function setSupersedeLoading(on) {
    const field = document.getElementById('supersedeHistoryField');
    const overlay = document.getElementById('supersedeHistoryLoading');
    if (field) {
        field.hidden = false;
        field.classList.toggle('is-loading', !!on);
    }
    if (overlay) overlay.setAttribute('aria-busy', on ? 'true' : 'false');
}

/**
 * Renders and synchronizes supersede selected bar in the DOM.
 */
function syncSupersedeSelectedBar() {
    const picked = document.getElementById('supersedeDocPicked');
    const card = document.getElementById('supersedePickedCard');
    const wrap = document.getElementById('supersedeFinderWrap');
    const reselect = document.getElementById('supersedeReselect');
    const hasPick = !!(picked && (picked.textContent || '').trim());
    if (picked) picked.hidden = true;
    if (card) card.hidden = !hasPick;
    if (wrap) wrap.hidden = hasPick;
    if (reselect) reselect.hidden = !!window.__recurFromDatabase || !hasPick;
}

/**
 * Locks supersede finder inputs.
 *
 * @param {*} locked
 */
function lockSupersedeFinderInputs(locked) {
    const section = document.getElementById('section-supersede');
    if (section) section.classList.toggle('is-finder-locked', !!locked);
    ['supersedeUnifiedSearch', 'supersedeDocNo', 'supersedeDocTitle', 'supersedeDocOriginator'].forEach(function (id) {
        const el = document.getElementById(id);
        if (!el) return;
        el.readOnly = !!locked;
        el.disabled = !!locked;
        if (locked) {
            el.setAttribute('tabindex', '-1');
            el.blur();
        } else {
            el.removeAttribute('tabindex');
        }
    });
    const hint = document.getElementById('supersedeFinderHint');
    if (hint) {
        hint.hidden = !!locked;
        hint.textContent = locked
            ? ''
            : 'Search by Document No. or Document Title (filtered by the selected Document Type above).';
    }
    syncSupersedeSelectedBar();
    if (locked) {
        const reselect = document.getElementById('supersedeReselect');
        if (reselect) reselect.hidden = !!window.__recurFromDatabase;
    }
}

/**
 * Retrieves and returns supersede family.
 *
 * @param {*} doc
 */
async function loadSupersedeFamily(doc) {
    if (!doc || !doc.request_id) return doc ? [doc] : [];
    const raw = await fetchDcsRevisionsCached(doc);

    let rows = Array.isArray(raw) && raw.length ? raw : (doc ? [doc] : []);
    const pickId = String(doc.masterlist_id || '');
    const pickReq = String(doc.request_id || '');
    const pickTitle = String(doc.doc_title || doc.title || '').trim().toLowerCase();
    rows = rows.filter(function (row) {
        if (pickReq && String(row.request_id || '') === pickReq) return true;
        if (pickId && String(row.masterlist_id || '') === pickId) return true;
        const rowTitle = String(row.doc_title || row.title || '').trim().toLowerCase();
        if (pickTitle !== '' && rowTitle === pickTitle) return true;
        return false;
    });
    return rows.length ? rows : (doc ? [doc] : []);
}

/**
 * Supersedes history text cell.
 *
 * @param {*} value
 * @param {*} cellClass
 */
function supersedeHistoryTextCell(value, cellClass) {
    const text = String(value || '').trim();
    const wrap = text.length > 28 ? ' is-wrap' : '';
    return '<td class="' + (cellClass || '') + '"><span class="reg-rev-title-text' + wrap + '">' + escapeHtml(text || '—') + '</span></td>';
}

/**
 * Displays the supersede document history overlay or dialog.
 *
 * @param {*} doc
 * @param {*} options
 */
async function showSupersedeDocumentHistory(doc, options) {
    options = options || {};
    const field = document.getElementById('supersedeHistoryField');
    const body = document.getElementById('supersedeHistoryBody');
    const idInput = document.getElementById('supersedeMasterlistId');
    const reselect = document.getElementById('supersedeReselect');
    if (idInput && !options.keepMasterlistId) {
        idInput.value = doc && doc.masterlist_id ? String(doc.masterlist_id) : '';
    }
    if (!field || !body || !doc) return;

    let revisions = Array.isArray(options.revisions) ? options.revisions.slice() : [];
    if (!revisions.length) {
        try {
            revisions = await loadSupersedeFamily(doc);
        } catch (e) {
            revisions = [];
        }
    }
    if (!revisions.length) revisions = [doc];
    const pickId = String(doc.masterlist_id || '');
    const pickReq = String(doc.request_id || '');
    const pickTitle = String(doc.doc_title || doc.title || '').trim().toLowerCase();
    if (pickReq || pickId || pickTitle) {
        revisions = revisions.filter(function (row) {
            if (pickReq && String(row.request_id || '') === pickReq) return true;
            if (pickId && String(row.masterlist_id || '') === pickId) return true;
            const rowTitle = String(row.doc_title || row.title || '').trim().toLowerCase();
            return pickTitle !== '' && rowTitle === pickTitle;
        });
        if (!revisions.length) revisions = [doc];
    }
    if (!options.excludeRequestId) {
        const openId = document.getElementById('requestId')?.value;
        if (openId) options.excludeRequestId = openId;
    }
    if (options.excludeRequestId) {
        const currentId = String(options.excludeRequestId);
        revisions = revisions.filter(function (row) {
            return String(row.request_id || '') !== currentId;
        });
    }
    if (options.hideLatest) {
        revisions = revisions.filter(function (row) {
            return revisionStatusText(row.revision_status) !== 'Latest';
        });
    }
    if (!revisions.length && doc && (doc.doc_no || doc.doc_title || doc.masterlist_id)) {
        revisions = [doc];
    }

    const selectedId = String(doc.masterlist_id || '');
    body.innerHTML = revisions.map(function (row) {
        const status = revisionStatusText(row.status || row.revision_status);
        const isTarget = selectedId !== '' && String(row.masterlist_id || '') === selectedId;
        const purpose = String(row.brief_purpose || '').trim();
        const title = String(row.doc_title || row.title || '').trim();
        const effectivity = formatShortMonthDate(row.effectivity_date || row.effectivity_date_label || row.effectivity) || '—';
        const scan = row.scanned_copy_url
            ? '<button type="button" class="reg-revrow-viewfile reg-revrow-viewfile-pdf" data-scan-url="' + escapeHtml(row.scanned_copy_url) + '" title="View PDF"><i class="fa-solid fa-file-pdf"></i></button>'
            : '<span class="reg-rev-title-text">—</span>';
        return '<tr' + (isTarget ? ' class="is-supersede-target"' : ' class="reg-rev-row-history"') + '>'
            + '<td><span class="reg-rev-docno-chip">' + escapeHtml(row.doc_no || '—') + '</span></td>'
            + supersedeHistoryTextCell(title || '—')
            + '<td style="white-space:nowrap;">' + escapeHtml(effectivity) + '</td>'
            + '<td class="reg-supersede-rev"><span class="reg-rev-no-pill">Rev ' + escapeHtml(String(row.revise_no ?? 0)) + '</span></td>'
            + '<td style="text-align:center;"><span class="reg-rev-status is-' + status.toLowerCase() + '">' + escapeHtml(status) + '</span></td>'
            + '<td style="text-align:center;">' + scan + '</td>'
            + supersedeHistoryTextCell(purpose || '—')
            + '</tr>';
    }).join('');
    const cntEl = document.getElementById('supersedeHistoryCount');
    if (cntEl) {
        cntEl.textContent = revisions.length + (revisions.length === 1 ? ' revision' : ' revisions');
        cntEl.hidden = revisions.length === 0;
    }
    field.hidden = revisions.length === 0;
    if (typeof syncSupersedeSelectedBar === 'function') {
        syncSupersedeSelectedBar();
    } else if (reselect) {
        reselect.hidden = !!window.__recurFromDatabase;
    }
    if (options.markSuperseded) {
        body.querySelectorAll('.reg-rev-status.is-latest').forEach(function (badge) {
            badge.textContent = 'Superseded';
            badge.classList.remove('is-latest');
            badge.classList.add('is-superseded');
        });
    }
}

/**
 * Clears and resets supersede finder.
 */
function resetSupersedeFinder() {
    if (window.__suppressSupersedeReset) return;
    ['supersedeUnifiedSearch', 'supersedeDocNo', 'supersedeDocTitle', 'supersedeDocOriginator', 'supersedeMasterlistId', 'revisedFromDocNo'].forEach(function (id) {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });
    const picked = document.getElementById('supersedeDocPicked');
    if (picked) {
        picked.hidden = true;
        picked.textContent = '';
    }
    const field = document.getElementById('supersedeHistoryField');
    const body = document.getElementById('supersedeHistoryBody');
    if (field) {
        field.hidden = true;
        field.classList.remove('is-loading');
    }
    if (body) body.innerHTML = '';
    const results = document.getElementById('supersedeDocResults');
    if (results) {
        results.style.display = 'none';
        results.innerHTML = '';
    }
    const reselect = document.getElementById('supersedeReselect');
    if (reselect) reselect.hidden = true;
    if (typeof lockSupersedeFinderInputs === 'function') lockSupersedeFinderInputs(false);
    window.__supersedeSearch = [];
}

/**
 * Clears and resets supersede selection.
 */
function clearSupersedeSelection() {
    ['supersedeUnifiedSearch', 'supersedeDocNo', 'supersedeDocTitle', 'supersedeDocOriginator', 'supersedeMasterlistId', 'revisedFromDocNo'].forEach(function (id) {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });
    const picked = document.getElementById('supersedeDocPicked');
    if (picked) {
        picked.hidden = true;
        picked.textContent = '';
    }
    const field = document.getElementById('supersedeHistoryField');
    const body = document.getElementById('supersedeHistoryBody');
    if (field) field.hidden = true;
    if (body) body.innerHTML = '';
    const card = document.getElementById('supersedePickedCard');
    const wrap = document.getElementById('supersedeFinderWrap');
    if (card) card.hidden = true;
    if (wrap) wrap.hidden = false;
    const reselect = document.getElementById('supersedeReselect');
    if (reselect) reselect.hidden = true;
    window.__recurSelectionLocked = false;
    lockSupersedeFinderInputs(false);
    clearRecurPickedDetails();
    document.getElementById('supersedeUnifiedSearch')?.focus();
}

/**
 * Clears and resets recur picked details.
 */
function clearRecurPickedDetails() {
    ['section-1', 'section-3', 'section-5'].forEach(function (id) {
        const el = document.getElementById(id);
        if (!el) return;
        if (typeof resetTextLikeInputs === 'function') resetTextLikeInputs(el);
        if (typeof resetFileWidgetsIn === 'function') resetFileWidgetsIn(el);
    });
    ['masterlistTimeSpentDisplay', 'distributionTimeSpentDisplay'].forEach(function (id) {
        const el = document.getElementById(id);
        if (el) {
            el.value = '--';
            el.style.color = '';
        }
    });
    ['masterlistTimeSpent', 'distributionTimeSpent'].forEach(function (id) {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });
    ['drf', 'masterlist', 'masterlistOriginator'].forEach(function (key) {
        if (window.__sourceWidgets?.[key]) window.__sourceWidgets[key].reset();
    });
    ['drfSourceUnitSearch', 'masterlistSourceSearch', 'masterlistOriginatorSearch'].forEach(function (id) {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });
    if (typeof relatedDocsSelected !== 'undefined') {
        relatedDocsSelected = [];
        if (typeof renderRelatedDocsChips === 'function') renderRelatedDocsChips();
    }
    if (typeof unlockRecurDistributionOffices === 'function') unlockRecurDistributionOffices();
    if (typeof clearRecurringSyllabiLock === 'function') clearRecurringSyllabiLock();
    const distBody = document.getElementById('distBody');
    if (distBody && typeof emptyOfficeRowHTML === 'function') {
        distBody.innerHTML = emptyOfficeRowHTML('distBody');
    }
    const distTotal = document.getElementById('totalDistCopies');
    if (distTotal) distTotal.textContent = '0';
    const revRow = document.querySelector('#revisionTableBody tr input[name="documentNo[]"]');
    if (revRow) revRow.value = '';
    const revField = document.getElementById('masterlistRevisionNo');
    if (revField && typeof isRecurringMode === 'function' && isRecurringMode()) {
        delete revField.dataset.recurRev;
        revField.value = '';
        revField.readOnly = true;
        revField.classList.add('reg-rev-locked');
    }
    const hint = document.getElementById('docNoHint');
    if (hint) {
        hint.innerHTML = '';
        hint.style.color = '';
        hint.dataset.valid = '';
    }
    if (typeof clearRevisedApprovalContext === 'function') clearRevisedApprovalContext();
    const notApplicable = document.querySelector('input[name="approval_status"][value="not_applicable"]');
    if (notApplicable) {
        notApplicable.checked = true;
        if (typeof window.handleApprovalToggle === 'function') window.handleApprovalToggle(false);
    }
    ['approvalNo', 'approvalDate'].forEach(function (id) {
        const el = document.getElementById(id);
        if (el) el.value = '';
    });
    const approvalBody = document.getElementById('approvalBody');
    if (approvalBody) approvalBody.selectedIndex = 0;
    [1, 3, 5].forEach(function (id) {
        const cb = document.querySelector('#dynamicCheckboxes input[name="checklists[]"][value="' + id + '"]');
        if (cb && cb.checked && typeof toggleSection === 'function') toggleSection(id, true);
    });
    if (typeof window.DCSScanNamePreview?.update === 'function') window.DCSScanNamePreview.update();
}

/**
 * Populates supersede finder in the interface.
 *
 * @param {*} doc
 */
function fillSupersedeFinder(doc) {
    const unified = document.getElementById('supersedeUnifiedSearch');
    const no = document.getElementById('supersedeDocNo');
    const title = document.getElementById('supersedeDocTitle');
    const origin = document.getElementById('supersedeDocOriginator');
    const dNo = (doc.doc_no || '').trim();
    const dTitle = (doc.doc_title || '').trim();
    const originLabel = (doc.originator_name || '').trim() || 'No originator';
    if (no) no.value = dNo;
    if (title) title.value = dTitle;
    if (origin) origin.value = doc.originator_name || '';
    if (unified) unified.value = dNo && dTitle ? (dNo + ' — ' + dTitle) : (dNo || dTitle);
    const picked = document.getElementById('supersedeDocPicked');
    if (picked) {
        picked.hidden = true;
        picked.textContent = dNo + ' — ' + (dTitle || 'Untitled') + ' · ' + originLabel + ' (Rev ' + (doc.revise_no ?? 0) + ')';
    }
    const card = document.getElementById('supersedePickedCard');
    const wrap = document.getElementById('supersedeFinderWrap');
    const pNo = document.getElementById('supersedePickedNo');
    const pRev = document.getElementById('supersedePickedRev');
    const pTitle = document.getElementById('supersedePickedTitle');
    const pOrig = document.getElementById('supersedePickedOrigin');
    if (pNo) pNo.textContent = dNo || 'No Document No.';
    if (pRev) pRev.textContent = 'Rev ' + (doc.revise_no ?? 0);
    if (pTitle) pTitle.textContent = dTitle || 'Untitled';
    if (pOrig) pOrig.innerHTML = '<span><i class="fa-solid fa-user"></i> ' + escapeHtml(originLabel) + '</span>';
    if (card) card.hidden = false;
    if (wrap) wrap.hidden = true;
    const reselect = document.getElementById('supersedeReselect');
    if (reselect) reselect.hidden = !!window.__recurFromDatabase;
    syncSupersedeSelectedBar();
}

/**
 * Binds and registers supersede finder event listeners.
 */
window.__dcsFinderCatalogCache = window.__dcsFinderCatalogCache || {};
window.__dcsFinderCatalogPromises = window.__dcsFinderCatalogPromises || {};
window.__dcsRevisionCache = window.__dcsRevisionCache || {};
window.__dcsRevisionPromises = window.__dcsRevisionPromises || {};

function dcsFinderScopeKey(docTypeId, subTypeId) {
    return String(docTypeId || '') + ':' + String(subTypeId || '');
}

function preloadDcsFinderCatalog(docTypeId, subTypeId) {
    if (!docTypeId) return Promise.resolve([]);
    const hasChildren = (allDocTypes || []).some(d => String(d.parent_id) === String(docTypeId));
    if (hasChildren && !subTypeId) return Promise.resolve([]);
    const key = dcsFinderScopeKey(docTypeId, subTypeId);
    if (Array.isArray(window.__dcsFinderCatalogCache[key])) {
        return Promise.resolve(window.__dcsFinderCatalogCache[key]);
    }
    if (window.__dcsFinderCatalogPromises[key]) {
        return window.__dcsFinderCatalogPromises[key];
    }
    const params = new URLSearchParams({
        q: '',
        preload: '1',
        field: 'supersede',
        doc_type_id: String(docTypeId),
        for_revision: '1',
    });
    if (subTypeId) params.set('sub_type_id', String(subTypeId));
    const p = fetch('/dcs/api/documents/search?' + params.toString())
        .then(r => r.json())
        .then(raw => {
            const list = (Array.isArray(raw) ? raw : []).filter(function (doc) {
                const status = String(doc.revision_status || 'latest').toLowerCase();
                return status === 'latest' || status === '';
            });
            window.__dcsFinderCatalogCache[key] = list;
            delete window.__dcsFinderCatalogPromises[key];
            return list;
        })
        .catch(() => {
            delete window.__dcsFinderCatalogPromises[key];
            return [];
        });
    window.__dcsFinderCatalogPromises[key] = p;
    return p;
}

function fetchDcsRevisionsCached(doc) {
    if (!doc || !doc.request_id) return Promise.resolve(doc ? [doc] : []);
    const key = String(doc.request_id);
    if (Array.isArray(window.__dcsRevisionCache[key])) {
        return Promise.resolve(window.__dcsRevisionCache[key]);
    }
    if (window.__dcsRevisionPromises[key]) {
        return window.__dcsRevisionPromises[key];
    }
    const params = new URLSearchParams({ request_id: key });
    if (doc.doc_no) params.set('doc_no', doc.doc_no);
    const p = fetch('/dcs/api/documents/revisions?' + params.toString())
        .then(r => r.json())
        .then(raw => {
            const list = Array.isArray(raw) && raw.length ? raw : [doc];
            window.__dcsRevisionCache[key] = list;
            delete window.__dcsRevisionPromises[key];
            return list;
        })
        .catch(() => {
            delete window.__dcsRevisionPromises[key];
            return [doc];
        });
    window.__dcsRevisionPromises[key] = p;
    return p;
}

function filterCachedDocs(list, rawQuery) {
    const qLow = String(rawQuery || '').trim().toLowerCase();
    if (!qLow) return list.slice(0, 40);
    const tokens = qLow.split(/\s+/).filter(Boolean);
    return list.filter(function (doc) {
        const hay = (String(doc.doc_no || '') + ' ' + String(doc.doc_title || '') + ' ' + String(doc.originator_name || '')).toLowerCase();
        return tokens.every(tok => hay.includes(tok));
    }).slice(0, 40);
}

function bindDcnUnifiedFinder() {
    const input = document.getElementById('dcnUnifiedSearch');
    const dd = document.getElementById('dcnUnifiedResults');
    if (!input || !dd || input.dataset.bound === '1') return;
    input.dataset.bound = '1';

    async function runDcnSearch(rawQuery) {
        const qTrim = String(rawQuery || '').trim();
        if (qTrim.length < 1) {
            dd.style.display = 'none';
            dd.innerHTML = '';
            return;
        }
        const docTypeId = document.getElementById('docType')?.value;
        const subTypeId = document.getElementById('subType')?.value;
        const hasChildren = (allDocTypes || []).some(d => String(d.parent_id) === String(docTypeId));
        if (!docTypeId || (hasChildren && !subTypeId)) {
            dd.innerHTML = '<div class="reg-doc-finder-status is-empty"><i class="fa-solid fa-circle-info"></i><span>Select the Document Type above first.</span></div>';
            dd.style.display = 'block';
            return;
        }
        const key = dcsFinderScopeKey(docTypeId, subTypeId);
        let catalog = window.__dcsFinderCatalogCache[key];
        if (!Array.isArray(catalog)) {
            dd.innerHTML = '<div class="reg-doc-finder-status"><i class="fa-solid fa-circle-notch fa-spin"></i><span>Loading documents…</span></div>';
            dd.style.display = 'block';
            catalog = await preloadDcsFinderCatalog(docTypeId, subTypeId);
        }
        const taken = window.__dcnAddMode ? takenRevisionDocNos(null) : new Set();
        const data = filterCachedDocs(catalog, qTrim).filter(function (doc) {
            return !window.__dcnAddMode || !revisionDocIsTaken(doc, taken);
        });
        window.__dcnUnifiedSearch = data;
        dd.innerHTML = data.length
            ? '<div class="reg-doc-finder-dd-head"><span>Matching Latest Documents</span><span>' + data.length + ' found</span></div>'
                + data.map(function (doc, i) { return unifiedDocSuggestionHtml(doc, i, 'data-dcn-unified-idx'); }).join('')
            : '<div class="reg-doc-finder-status is-empty"><i class="fa-regular fa-folder-open"></i><span>No registered latest document matches for the selected document type.</span></div>';
        dd.style.display = 'block';
    }

    input.addEventListener('input', function () {
        runDcnSearch(input.value);
    });
    input.addEventListener('focus', function () {
        warmCurrentTypeCatalog();
        if (input.value.trim().length >= 1) runDcnSearch(input.value);
    });
    dd.addEventListener('mouseover', function (e) {
        const btn = e.target.closest('[data-dcn-unified-idx]');
        if (!btn) return;
        const doc = (window.__dcnUnifiedSearch || [])[Number(btn.dataset.dcnUnifiedIdx)];
        if (doc && doc.request_id) fetchDcsRevisionsCached(doc);
    });
    document.addEventListener('click', function (e) {
        const wrap = document.getElementById('dcnUnifiedFinderWrap');
        if (wrap && !wrap.contains(e.target)) dd.style.display = 'none';
    });
    dd.addEventListener('click', async function (e) {
        const btn = e.target.closest('[data-dcn-unified-idx]');
        if (!btn) return;
        const doc = (window.__dcnUnifiedSearch || [])[Number(btn.dataset.dcnUnifiedIdx)];
        if (!doc) return;
        dd.style.display = 'none';
        input.value = '';
        const tbody = document.getElementById('revisionTableBody');
        if (!tbody) return;

        if (window.__dcnAddMode) {
            const taken = takenRevisionDocNos(null);
            if (revisionDocIsTaken(doc, taken)) {
                closeDcnAddDocumentSearch();
                return;
            }
            const tr = createEditableRevisionRow(tbody);
            if (!tr) return;
            tr.dataset.combinedDoc = 'true';
            tr.dataset.originatorName = String(doc.originator_name || '');
            closeDcnAddDocumentSearch();
            await applyRevisionDocumentPick(tr, doc, { skipMasterlistBridge: true });
            return;
        }

        tbody.innerHTML = '';
        const tr = createEditableRevisionRow(tbody);
        if (!tr) return;
        tr.dataset.primaryDoc = 'true';
        tr.dataset.originatorName = String(doc.originator_name || '');
        window.__dcnPrimaryDoc = doc;
        showDcnPickedCard(doc);
        await applyRevisionDocumentPick(tr, doc);
    });

    function updateDocFinderScopeBadges() {
        const dtSel = document.getElementById('docType');
        const stSel = document.getElementById('subType');
        const dtLabel = dtSel && dtSel.value ? (dtSel.options[dtSel.selectedIndex]?.text || '').trim() : '';
        const stLabel = stSel && stSel.value ? (stSel.options[stSel.selectedIndex]?.text || '').trim() : '';
        const text = dtLabel ? (stLabel ? (dtLabel + ' › ' + stLabel) : dtLabel) : '';
        ['dcnScopeBadge', 'supersedeScopeBadge'].forEach(function (id) {
            const el = document.getElementById(id);
            if (!el) return;
            el.textContent = text ? ('Scope: ' + text) : '';
            el.hidden = !text;
        });
    }
    function warmCurrentTypeCatalog() {
        const dt = document.getElementById('docType')?.value;
        const st = document.getElementById('subType')?.value;
        if (dt) preloadDcsFinderCatalog(dt, st);
    }
    document.getElementById('docType')?.addEventListener('change', function () {
        updateDocFinderScopeBadges();
        if (dd) { dd.style.display = 'none'; dd.innerHTML = ''; }
        warmCurrentTypeCatalog();
    });
    document.getElementById('subType')?.addEventListener('change', function () {
        updateDocFinderScopeBadges();
        if (dd) { dd.style.display = 'none'; dd.innerHTML = ''; }
        warmCurrentTypeCatalog();
    });
    updateDocFinderScopeBadges();
    warmCurrentTypeCatalog();
}

function showDcnPickedCard(doc) {
    const card = document.getElementById('dcnPickedCard');
    const wrap = document.getElementById('dcnUnifiedFinderWrap');
    const pNo = document.getElementById('dcnPickedNo');
    const pRev = document.getElementById('dcnPickedRev');
    const pTitle = document.getElementById('dcnPickedTitle');
    const pOrig = document.getElementById('dcnPickedOrigin');
    const dNo = String(doc?.doc_no || '').trim();
    const dTitle = String(doc?.doc_title || '').trim();
    const orig = String(doc?.originator_name || '').trim() || 'No originator';
    if (pNo) pNo.textContent = dNo || 'No Document No.';
    if (pRev) pRev.textContent = 'Rev ' + (doc?.revise_no ?? 0);
    if (pTitle) pTitle.textContent = dTitle || 'Untitled';
    if (pOrig) pOrig.innerHTML = '<span><i class="fa-solid fa-user"></i> ' + escapeHtml(orig) + '</span>';
    if (card) card.hidden = false;
    if (wrap) wrap.hidden = true;
}

window.openDcnAddDocumentSearch = function () {
    window.__dcnAddMode = true;
    const wrap = document.getElementById('dcnUnifiedFinderWrap');
    const cancelBtn = document.getElementById('dcnCancelAddBtn');
    const labelText = document.getElementById('dcnFinderLabelText');
    const inp = document.getElementById('dcnUnifiedSearch');
    const dd = document.getElementById('dcnUnifiedResults');
    if (labelText) labelText.textContent = 'Add Another Document to Combine in this Revision';
    if (cancelBtn) cancelBtn.hidden = false;
    if (wrap) wrap.hidden = false;
    if (dd) { dd.style.display = 'none'; dd.innerHTML = ''; }
    if (inp) { inp.value = ''; inp.focus(); }
};

window.closeDcnAddDocumentSearch = function () {
    window.__dcnAddMode = false;
    const wrap = document.getElementById('dcnUnifiedFinderWrap');
    const card = document.getElementById('dcnPickedCard');
    const cancelBtn = document.getElementById('dcnCancelAddBtn');
    const labelText = document.getElementById('dcnFinderLabelText');
    const dd = document.getElementById('dcnUnifiedResults');
    const inp = document.getElementById('dcnUnifiedSearch');
    if (labelText) labelText.textContent = 'Search Document for Revision';
    if (cancelBtn) cancelBtn.hidden = true;
    if (dd) { dd.style.display = 'none'; dd.innerHTML = ''; }
    if (inp) inp.value = '';
    if (wrap && card && !card.hidden) wrap.hidden = true;
};

function updateDcnRevisionCount() {
    const tbody = document.getElementById('revisionTableBody');
    const cntEl = document.getElementById('dcnHistoryCount');
    if (!tbody) return;
    const rows = [...tbody.querySelectorAll('tr:not(.reg-rev-empty-row)')];
    const anchors = rows.filter(r => r.dataset.historyLocked !== 'true');
    const multi = anchors.length > 1;
    anchors.forEach(function (row) {
        const wrap = row.querySelector('.reg-rev-docno-wrap');
        if (!wrap) return;
        let pill = wrap.querySelector('.reg-rev-role-pill');
        if (!multi) {
            if (pill) pill.remove();
            return;
        }
        if (!pill) {
            pill = document.createElement('span');
            wrap.appendChild(pill);
        }
        const isPrimary = row.dataset.primaryDoc === 'true';
        pill.className = 'reg-rev-role-pill ' + (isPrimary ? 'is-primary' : 'is-combined');
        pill.textContent = isPrimary ? 'Primary · Revised' : 'Included';
    });
    if (cntEl) {
        if (!rows.length) {
            cntEl.hidden = true;
        } else {
            cntEl.textContent = multi
                ? (anchors.length + ' documents · ' + rows.length + ' revisions')
                : (rows.length + (rows.length === 1 ? ' revision' : ' revisions'));
            cntEl.hidden = false;
        }
    }
}

window.clearDcnUnifiedSelection = function () {
    window.__dcnAddMode = false;
    window.__dcnPrimaryDoc = null;
    const tbody = document.getElementById('revisionTableBody');
    if (tbody) {
        tbody.innerHTML = '';
        ensureBlankRevisionRow(tbody);
    }
    const card = document.getElementById('dcnPickedCard');
    const wrap = document.getElementById('dcnUnifiedFinderWrap');
    const cancelBtn = document.getElementById('dcnCancelAddBtn');
    const labelText = document.getElementById('dcnFinderLabelText');
    if (card) card.hidden = true;
    if (wrap) wrap.hidden = false;
    if (cancelBtn) cancelBtn.hidden = true;
    if (labelText) labelText.textContent = 'Search Document for Revision';
    const inp = document.getElementById('dcnUnifiedSearch');
    if (inp) { inp.value = ''; inp.focus(); }
};

function bindSupersedeFinder() {
    bindDcnUnifiedFinder();
    const unifiedInput = document.getElementById('supersedeUnifiedSearch');
    const noInput = document.getElementById('supersedeDocNo');
    const dd = document.getElementById('supersedeDocResults');
    if (!unifiedInput || !dd || unifiedInput.dataset.bound === '1') return;
    unifiedInput.dataset.bound = '1';
    let timer = null;

    async function runSearch(activeValue) {
        if (unifiedInput.readOnly || window.__recurSelectionLocked || window.__recurFromDatabase) {
            dd.style.display = 'none';
            dd.innerHTML = '';
            return;
        }
        const qTrim = String(activeValue ?? unifiedInput.value ?? '').trim();
        if (qTrim.length < 1) {
            dd.style.display = 'none';
            dd.innerHTML = '';
            return;
        }
        const docTypeId = document.getElementById('docType')?.value;
        const subTypeId = document.getElementById('subType')?.value;
        const hasChildren = (allDocTypes || []).some(d => String(d.parent_id) === String(docTypeId));
        if (!docTypeId || (hasChildren && !subTypeId)) {
            dd.innerHTML = '<div class="reg-doc-finder-status is-empty"><i class="fa-solid fa-circle-info"></i><span>Select the Document Type above first.</span></div>';
            dd.style.display = 'block';
            return;
        }
        const key = dcsFinderScopeKey(docTypeId, subTypeId);
        let catalog = window.__dcsFinderCatalogCache[key];
        if (!Array.isArray(catalog)) {
            dd.innerHTML = '<div class="reg-doc-finder-status"><i class="fa-solid fa-circle-notch fa-spin"></i><span>Loading documents…</span></div>';
            dd.style.display = 'block';
            catalog = await preloadDcsFinderCatalog(docTypeId, subTypeId);
        }
        if (unifiedInput.readOnly || window.__recurSelectionLocked) {
            dd.style.display = 'none';
            return;
        }
        const data = filterCachedDocs(catalog, activeValue ?? unifiedInput.value);
        window.__supersedeSearch = data;
        dd.innerHTML = data.length
            ? '<div class="reg-doc-finder-dd-head"><span>Matching Latest Documents</span><span>' + data.length + ' found</span></div>'
                + data.map(function (doc, i) { return supersedeResultHtml(doc, i); }).join('')
            : '<div class="reg-doc-finder-status is-empty"><i class="fa-regular fa-folder-open"></i><span>No registered latest document matches for the selected document type.</span></div>';
        dd.style.display = 'block';
    }

    unifiedInput.addEventListener('input', function () {
        if (unifiedInput.readOnly || window.__recurSelectionLocked || window.__recurFromDatabase) {
            dd.style.display = 'none';
            return;
        }
        runSearch(unifiedInput.value);
    });
    unifiedInput.addEventListener('focus', function () {
        if (unifiedInput.readOnly || window.__recurSelectionLocked || window.__recurFromDatabase) {
            dd.style.display = 'none';
            return;
        }
        const dt = document.getElementById('docType')?.value;
        const st = document.getElementById('subType')?.value;
        if (dt) preloadDcsFinderCatalog(dt, st);
        if (unifiedInput.value.trim().length >= 1) runSearch(unifiedInput.value);
    });
    dd.addEventListener('mouseover', function (e) {
        const btn = e.target.closest('[data-supersede-idx]');
        if (!btn) return;
        const doc = (window.__supersedeSearch || [])[Number(btn.dataset.supersedeIdx)];
        if (doc && doc.request_id) fetchDcsRevisionsCached(doc);
    });
    dd.addEventListener('click', async function (e) {
        const btn = e.target.closest('[data-supersede-idx]');
        if (!btn) return;
        const doc = (window.__supersedeSearch || [])[Number(btn.dataset.supersedeIdx)];
        if (!doc) return;
        dd.style.display = 'none';
        fillSupersedeFinder(doc);
        const warmRevs = window.__dcsRevisionCache && window.__dcsRevisionCache[String(doc.request_id || '')];
        if (!warmRevs) setSupersedeLoading(true);
        try {
            const revisions = await loadSupersedeFamily(doc);
            const revRow = document.querySelector('#revisionTableBody tr input[name="documentNo[]"]');
            if (revRow) revRow.value = doc.doc_no || '';
            const fromInput = document.getElementById('revisedFromDocNo');
            if (fromInput) fromInput.value = doc.doc_no || '';
            const idInput = document.getElementById('supersedeMasterlistId');
            if (idInput) idInput.value = doc.masterlist_id ? String(doc.masterlist_id) : '';
            fillSupersedeFinder(doc);
            await showSupersedeDocumentHistory(doc, { revisions: revisions });
            lockSupersedeFinderInputs(true);
            if (typeof applyRecurPickToMasterlist === 'function') {
                applyRecurPickToMasterlist(doc);
            }
        } finally {
            setSupersedeLoading(false);
        }
    });
    const historyBody = document.getElementById('supersedeHistoryBody');
    if (historyBody && historyBody.dataset.bound !== '1') {
        historyBody.dataset.bound = '1';
        historyBody.addEventListener('click', function (e) {
            const scan = e.target.closest('[data-scan-url]');
            if (!scan) return;
            const url = scan.getAttribute('data-scan-url');
            if (url) window.open(url, '_blank', 'noopener');
        });
    }
    const reselect = document.getElementById('supersedeReselect');
    if (reselect && reselect.dataset.bound !== '1') {
        reselect.dataset.bound = '1';
        reselect.addEventListener('click', clearSupersedeSelection);
    }
}

/**
 * Suggested checklist ids for current doc type.
 */
function suggestedChecklistIdsForCurrentDocType() {
    if (isRecurringMode()) return new Set([1, 3, 5]);
    if (!isLeafExternalFormsLogbookDocType()) return null;
    if (isRevisedMode() && currentTypeAllowsRevision()) {
        // DCN + Masterlist + Retrieval + Distribution (DRF stays visible but unchecked)
        return new Set([2, 3, 4, 5]);
    }
    if (isRevisedMode()) {
        // Non-revisable should not reach revised mode; fall back without DCN.
        return new Set([3, 4, 5]);
    }
    return new Set([3, 5]); // Masterlist + Distribution
}

/**
 * Checks whether masterlist scanned copy condition is met.
 */
function hasMasterlistScannedCopy() {
    const file = document.getElementById('uploadScannedCopy');
    if (file && file.files && file.files.length > 0) return true;
    if (document.querySelector('#section-3 .reg-current-file')) return true;
    return false;
}

/**
 * Masterlists filled fields.
 */
function masterlistFilledFields() {
    const docNo = (document.getElementById('masterlistDocNo')?.value || '').trim();
    const title = (
        document.getElementById('masterlistDocTitle')?.value
        || document.getElementById('drfTitle')?.value
        || document.getElementById('syllabiDocTitle')?.value
        || ''
    ).trim();
    const effectivity = (document.getElementById('masterlistEffectivityDate')?.value || '').trim();
    const pages = (document.getElementById('masterlistNoOfPages')?.value || '').trim();
    const keywords = (document.getElementById('keywords')?.value || '').trim();
    const deadline = (document.getElementById('deadlineOfSubmission')?.value || '').trim();
    const receiptDate = (document.getElementById('masterlistReceiptDate')?.value || '').trim();
    const hasOriginator = !!(window.__sourceWidgets?.masterlistOriginator?.selected?.length);
    const hasSource = !!(window.__sourceWidgets?.masterlist?.selected?.length);

    return {
        docNo: !!docNo,
        title: !!title,
        effectivity: !!effectivity,
        pages: !!(pages && pages !== '0'),
        keywords: !!keywords,
        deadline: !!deadline,
        receiptDate: !!receiptDate,
        originator: hasOriginator,
        sourceUnit: hasSource,
        scannedCopy: hasMasterlistScannedCopy(),
    };
}

/**
 * Masterlists has data.
 */
function masterlistHasData() {
    const f = masterlistFilledFields();
    return Object.values(f).some(Boolean);
}

/** Drafts need more than Document No alone — at least one other masterlist input. */
function masterlistHasDraftSubstance() {
    const f = masterlistFilledFields();
    const filledCount = Object.values(f).filter(Boolean).length;
    if (filledCount < 2) return false;
    // Document No by itself is not enough even if somehow counted twice.
    if (f.docNo && filledCount === 1) return false;
    return true;
}

/** Masterlist is always on — require some substance. Scanned copy is optional on save. */
function validateMasterlistRequired(errors, { requireScan = false, forDraft = false } = {}) {
    if (forDraft) {
        if (!masterlistHasDraftSubstance()) {
            errors.push({
                field: 'masterlistDocTitle',
                message: 'To save a draft, fill Document No plus at least one other masterlist field (e.g. Title, Effectivity Date, Pages, Keywords, Originator, or Source Unit).',
            });
            return;
        }
    } else if (!masterlistHasData()) {
        errors.push({
            field: 'masterlistDocNo',
            message: 'Masterlist Registration needs data (Document No, Title, Effectivity Date, or a scanned master copy).',
        });
        return;
    }
    if (requireScan && !window.__isSyllabiMode && !hasMasterlistScannedCopy()) {
        errors.push({
            field: 'uploadScannedCopy',
            message: 'Upload the scanned master copy in Masterlist Registration before saving.',
            type: 'file',
        });
    }
    if (!forDraft) {
        const effectivity = (document.getElementById('masterlistEffectivityDate')?.value || '').trim();
        if (!effectivity) {
            errors.push({
                field: 'masterlistEffectivityDate',
                message: 'Effectivity Date is required.',
            });
        }
    }
}

// ══════════════════════════════════════════════
// TOGGLE SECTIONS
// ══════════════════════════════════════════════
window.toggleSection = function (checklistId, show) {
    const sectionMap = { 1: "section-1", 2: "section-2", 3: "section-3", 4: "section-4", 5: "section-5" };
    const sectionId = sectionMap[checklistId];
    if (!sectionId) return;

    // Syllabi DRF lives on each course row, not in the standalone DRF section.
    if (checklistId === 1 && window.__isSyllabiMode) {
        const drfSection = document.getElementById("section-1");
        if (drfSection) drfSection.style.display = "none";
        return;
    }

    // Retrieval (checklist 4) is only for a Revise registration, not New or Recur.
    if (checklistId === 4 && (isRecurringMode() || !isRevisedMode())) {
        clearRetrievalSection();
        return;
    }

    const el = document.getElementById(sectionId);
    if (!el) return;

    el.style.display = show ? "block" : "none";
    if (show) setTimeout(initFileInputs, 50);

    if (checklistId === 3) {
        const toggleBar = document.getElementById("section-approval-toggle");
        if (toggleBar) toggleBar.style.display = show ? "block" : "none";
        if (!show) {
            const approval = document.getElementById("section-approval");
            if (approval) approval.style.display = "none";
        } else {
            const applicable = document.querySelector('input[name="approval_status"][value="applicable"]');
            if (applicable?.checked) {
                const approval = document.getElementById("section-approval");
                if (approval) approval.style.display = "block";
            }
        }
    }

    if (checklistId === 3 && window.__isSyllabiMode) {
        const syllabiSection = document.getElementById("section-syllabi");
        if (syllabiSection) syllabiSection.style.display = show ? "block" : "none";
    }
};

// ══════════════════════════════════════════════
// FORM ACTIONS
// ══════════════════════════════════════════════
function showFormActions() {
    const el = document.getElementById("formActions");
    if (el) el.style.display = "flex";
}

/**
 * Closes or dismisses the form actions.
 */
function hideFormActions() {
    const el = document.getElementById("formActions");
    if (el) el.style.display = "none";
}

// ══════════════════════════════════════════════
// AUTO TIME SPENT CALCULATION
// ══════════════════════════════════════════════
function calcTimeDiff(startDateId, startTimeId, endDateId, endTimeId, displayId, hiddenId) {
    const startDateEl = document.getElementById(startDateId);
    const startTimeEl = document.getElementById(startTimeId);
    const endDateEl = document.getElementById(endDateId);
    const endTimeEl = document.getElementById(endTimeId);
    const display = document.getElementById(displayId);
    const hidden = document.getElementById(hiddenId);
    if (!startDateEl || !startTimeEl || !endDateEl || !endTimeEl || !display || !hidden) return;

    const startDate = startDateEl.value;
    const startTime = startTimeEl.value;
    const endDate = endDateEl.value;
    const endTime = endTimeEl.value;

    const result = computeDuration(startDate, startTime, endDate, endTime);

    if (!result) {
        display.value = "--";
        display.style.color = "";
        hidden.value = "";
        return;
    }
    if (result.invalid) {
        display.value = "Invalid";
        display.style.color = "var(--reg-error)";
        hidden.value = "";
        return;
    }

    display.style.color = "";
    display.value = formatDuration(result.totalMinutes);
    hidden.value = String(result.totalMinutes);
}

/**
 * Calcs retrieval time spent.
 */
window.calcRetrievalTimeSpent = function () {
    calcTimeDiff("retrievalFormDate", "retrievalFormTime", "retrievalDate", "retrievalTime", "retrievalTimeSpentDisplay", "retrievalTimeSpent");
};

/**
 * Calcs distribution time spent.
 */
window.calcDistributionTimeSpent = function () {
    // Receipt (Masterlist) → Distribution date/time
    calcTimeDiff("masterlistReceiptDate", "masterlistReceiptTime", "distributionDate", "distributionTime", "distributionTimeSpentDisplay", "distributionTimeSpent");
};

/**
 * Shows a distribution-template validation notice (toast + focus office picker).
 */
function notifyDistributionTemplateBlocked(message, focusOffices) {
    if (typeof window.dcsShowToast === 'function') {
        window.dcsShowToast(message, 'error', 'Distribution template');
    } else if (typeof showToast === 'function') {
        showToast(message, 'error');
    }
    if (!focusOffices) return;
    const section = document.getElementById('section-5');
    const wrap = document.getElementById('distOfficeWrap');
    const search = document.getElementById('distSearch');
    if (section) section.scrollIntoView({ behavior: 'smooth', block: 'center' });
    if (wrap) {
        wrap.classList.add('is-attention');
        clearTimeout(wrap.__attentionTimer);
        wrap.__attentionTimer = setTimeout(() => wrap.classList.remove('is-attention'), 2200);
    }
    if (search) {
        try { search.focus({ preventScroll: true }); } catch (_) { search.focus(); }
    }
}

/**
 * Generates distribution template.
 */
window.generateDistributionTemplate = function () {
    const btn = document.getElementById('btnGenerateDistribution');
    if (btn?.disabled || window.__isDraftDoc) {
        notifyDistributionTemplateBlocked('Register the document first before generating the distribution template.', false);
        return;
    }
    const offices = [];
    const copies = [];
    document.querySelectorAll('#distBody tr.reg-office-added').forEach((tr) => {
        const name = tr.querySelector('.reg-office-text')?.textContent.trim() || '';
        if (!name) return;
        const copyVal = tr.querySelector('input[name="distCopies[]"]')?.value || '';
        offices.push(name);
        copies.push(copyVal);
    });
    if (offices.length === 0) {
        notifyDistributionTemplateBlocked('Add at least one receiving office before generating the distribution template.', true);
        return;
    }
    // Always use Masterlist Registration fields for the printed form header/footer.
    const docTitle = (document.getElementById('masterlistDocTitle')?.value || '').trim()
        || (document.getElementById('syllabiDocTitle')?.value || '').trim();
    const effectivityDate = (document.getElementById('masterlistEffectivityDate')?.value || '').trim();
    const revisionNo = (document.getElementById('masterlistRevisionNo')?.value || '').trim()
        || (document.querySelector('input[name="masterlistRevisionNo"]')?.value || '').trim();

    const params = new URLSearchParams();
    params.set('date', document.getElementById('distributionDate')?.value || '');
    params.set('document_title', docTitle);
    params.set('effectivity_date', effectivityDate);
    params.set('revision_no', revisionNo);
    offices.forEach((name) => params.append('offices[]', name));
    copies.forEach((n) => params.append('copies[]', n));
    openDistributionPrintModal(params);
};

/**
 * Displays the distribution print modal.
 *
 * @param {*} params
 */
window.onDistributionPaperSizeChange = function (sizeKey) {
    const clean = ['letter', 'a4', 'folio', 'legal'].includes(String(sizeKey || '').toLowerCase())
        ? String(sizeKey).toLowerCase()
        : 'letter';
    try { localStorage.setItem('dcs_dist_paper_size', clean); } catch (_) {}
    const frame = document.getElementById('distributionPrintFrame');
    try {
        if (frame && frame.contentWindow && typeof frame.contentWindow.setDistributionPaperSize === 'function') {
            frame.contentWindow.setDistributionPaperSize(clean);
        }
    } catch (_) {}
};

window.openDistributionPrintModal = function (params) {
    const overlay = document.getElementById('distributionPrintModal');
    const frame = document.getElementById('distributionPrintFrame');
    if (!overlay || !frame) return;
    let savedPaper = 'letter';
    try {
        const stored = localStorage.getItem('dcs_dist_paper_size');
        if (stored && ['letter', 'a4', 'folio', 'legal'].includes(stored)) savedPaper = stored;
    } catch (_) {}
    const paperSel = document.getElementById('distributionPaperSize');
    if (paperSel) paperSel.value = savedPaper;
    params.set('embed', '1');
    params.set('paper', savedPaper);
    frame.onload = function () {
        frame.onload = null;
        try {
            if (frame.contentWindow && typeof frame.contentWindow.setDistributionPaperSize === 'function') {
                frame.contentWindow.setDistributionPaperSize(savedPaper);
            }
        } catch (_) {}
    };
    frame.src = '{{ route('dcs.reports.distributionTemplate') }}?' + params.toString();
    overlay.classList.add('is-open');
    overlay.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
};

/**
 * Closes and hides the distribution print modal.
 */
window.closeDistributionPrintModal = function () {
    const overlay = document.getElementById('distributionPrintModal');
    const frame = document.getElementById('distributionPrintFrame');
    if (overlay) {
        overlay.classList.remove('is-open');
        overlay.setAttribute('aria-hidden', 'true');
    }
    if (frame) {
        frame.onload = null;
        frame.src = 'about:blank';
    }
    document.body.style.overflow = '';
};

/**
 * Prints distribution preview.
 */
window.printDistributionPreview = function () {
    const frame = document.getElementById('distributionPrintFrame');
    try {
        frame?.contentWindow?.focus();
        frame?.contentWindow?.print();
    } catch (e) {
        alert('Could not open the print dialog.');
    }
};

/**
 * Renders and synchronizes dist cluster chips in the DOM.
 */
function renderDistClusterChips() {
    const wrap = document.getElementById('distClusterChips');
    if (!wrap) return;
    const clusters = (window.__registerCatalog || {}).clusters || [];
    wrap.innerHTML = clusters.map((c) => (
        '<button type="button" class="reg-cluster-chip" data-cluster="' + escapeHtml(c.cluster_code) + '" data-cluster-name="' + escapeHtml(c.cluster_name) + '">' +
        'Select all ' + escapeHtml(c.cluster_name) + '</button>'
    )).join('');
    wrap.querySelectorAll('.reg-cluster-chip').forEach((btn) => {
        btn.addEventListener('click', () => toggleOfficesByCluster(btn.getAttribute('data-cluster')));
    });
    syncDistClusterChipState();
}

/**
 * Retrieves and returns selected office ids.
 *
 * @param {*} bodyId
 */
function getSelectedOfficeIds(bodyId) {
    const tbody = document.getElementById(bodyId);
    if (!tbody) return [];
    return [...tbody.querySelectorAll('input[type="hidden"][name="distOffice[]"], input[type="hidden"][name="retrievalOffice[]"]')]
        .map((inp) => String(inp.value))
        .filter(Boolean);
}

/**
 * Clusters offices.
 *
 * @param {*} clusterCode
 */
function clusterOffices(clusterCode) {
    return allOffices.filter((o) => String(o.cluster) === String(clusterCode));
}

/**
 * Checks whether cluster fully selected condition is met.
 *
 * @param {*} clusterCode
 */
function isClusterFullySelected(clusterCode) {
    const offices = clusterOffices(clusterCode);
    if (!offices.length) return false;
    const selected = new Set(getSelectedOfficeIds('distBody'));
    return offices.every((o) => selected.has(String(o.office_id)));
}

/**
 * Adds offices by cluster.
 *
 * @param {*} clusterCode
 */
function addOfficesByCluster(clusterCode) {
    if (typeof isDistOfficesLockedFromDrf === 'function' && isDistOfficesLockedFromDrf()) {
        return;
    }
    clusterOffices(clusterCode).forEach((o) => {
        addOffice(o.office_id, o.office_name, 'distBody', 'totalDistCopies', 'distResults');
    });
    syncDistClusterChipState();
}

/**
 * Removes specified offices by cluster.
 *
 * @param {*} clusterCode
 */
function removeOfficesByCluster(clusterCode) {
    if (typeof isDistOfficesLockedFromDrf === 'function' && isDistOfficesLockedFromDrf()) {
        return;
    }
    const tbody = document.getElementById('distBody');
    if (!tbody) return;

    const ids = new Set(clusterOffices(clusterCode).map((o) => String(o.office_id)));
    tbody.querySelectorAll('tr.reg-office-added').forEach((tr) => {
        const inp = tr.querySelector('input[type="hidden"][name="distOffice[]"]');
        if (inp && ids.has(String(inp.value))) {
            maybeRestoreDistOfficeToRetrieval(tr);
            tr.remove();
        }
    });

    updateTotal('totalDistCopies', 'distBody');
    if (tbody.querySelectorAll('tr.reg-office-added').length === 0) {
        tbody.innerHTML = emptyOfficeRowHTML('distBody');
    }
    syncDistClusterChipState();
}

/**
 * Toggles or switches offices by cluster.
 *
 * @param {*} clusterCode
 */
function toggleOfficesByCluster(clusterCode) {
    if (isClusterFullySelected(clusterCode)) {
        removeOfficesByCluster(clusterCode);
    } else {
        addOfficesByCluster(clusterCode);
    }
    syncDistClusterChipState();
}

/**
 * Renders and synchronizes dist cluster chip state in the DOM.
 */
function syncDistClusterChipState() {
    const selected = new Set(getSelectedOfficeIds('distBody'));
    document.querySelectorAll('#distClusterChips .reg-cluster-chip').forEach((btn) => {
        const offices = clusterOffices(btn.getAttribute('data-cluster'));
        const hits = offices.filter((office) => selected.has(String(office.office_id))).length;
        const complete = offices.length > 0 && hits === offices.length;
        const name = btn.getAttribute('data-cluster-name') || 'cluster';
        btn.classList.toggle('is-active', complete);
        btn.classList.remove('is-partial');
        btn.textContent = (complete ? 'Remove ' : 'Select all ') + name;
    });
}

/**
 * Binds and registers dist body drag event listeners.
 */
function bindDistBodyDrag() {
    const tbody = document.getElementById('distBody');
    if (!tbody || tbody.dataset.dragBound) return;
    tbody.dataset.dragBound = 'true';
    let dragEl = null;
    tbody.addEventListener('mousedown', (e) => {
        const tr = e.target.closest('tr.reg-office-added');
        if (!tr) return;
        tr.draggable = !e.target.closest('input, button');
    });
    tbody.addEventListener('dragstart', (e) => {
        const tr = e.target.closest('tr.reg-office-added');
        if (!tr) return;
        dragEl = tr;
        tr.classList.add('is-dragging');
        e.dataTransfer.effectAllowed = 'move';
    });
    tbody.addEventListener('dragend', () => {
        if (dragEl) dragEl.classList.remove('is-dragging');
        dragEl = null;
    });
    tbody.addEventListener('dragover', (e) => {
        e.preventDefault();
        const tr = e.target.closest('tr.reg-office-added');
        if (!tr || !dragEl || tr === dragEl) return;
        const rect = tr.getBoundingClientRect();
        const after = (e.clientY - rect.top) > (rect.height / 2);
        tr.parentNode.insertBefore(dragEl, after ? tr.nextSibling : tr);
    });
}

/**
 * Calcs masterlist time spent.
 */
window.calcMasterlistTimeSpent = function () {
    calcTimeDiff("masterlistReceiptDate", "masterlistReceiptTime", "masterlistRegisteredDate", "masterlistRegisteredTime", "masterlistTimeSpentDisplay", "masterlistTimeSpent");
    // Distribution time spent also starts from masterlist document receipt.
    if (typeof window.calcDistributionTimeSpent === 'function') {
        window.calcDistributionTimeSpent();
    }
};

// ══════════════════════════════════════════════
// FORM VALIDATION
// ══════════════════════════════════════════════
function clearValidation() {
    document.querySelectorAll(".reg-input-error").forEach(el => el.classList.remove("reg-input-error"));
    document.querySelectorAll(".reg-field-error").forEach(el => el.remove());
}

/**
 * Marks field error.
 *
 * @param {*} fieldId
 * @param {*} message
 */
function markFieldError(fieldId, message) {
    // Fix 1: also search by [name] so dynamic hidden inputs are found
    const field = fieldId
        ? (document.getElementById(fieldId) || document.querySelector('[name="' + fieldId + '"]'))
        : null;

    if (field) {
        field.classList.add("reg-input-error");
        const parent = field.closest(".reg-field") || field.closest("td") || field.parentElement;
        if (parent && !parent.querySelector(".reg-field-error")) {
            const err = document.createElement("div");
            err.className = "reg-field-error";
            err.innerHTML = '<i class="fa-solid fa-circle-exclamation"></i> ' + escapeHtml(message);
            parent.appendChild(err);
        }
    } else {
        // Fix 2: use appendChild — .reg-table-wrap is nested, not a direct child of #section-syllabi
        const syllabiSection = document.getElementById("section-syllabi");
        if (syllabiSection && !syllabiSection.querySelector('.reg-field-error')) {
            const err = document.createElement("div");
            err.className = "reg-field-error";
            err.innerHTML = '<i class="fa-solid fa-circle-exclamation"></i> ' + escapeHtml(message);
            syllabiSection.appendChild(err);
        }
    }
}

/**
 * Marks table error.
 *
 * @param {*} tableId
 * @param {*} message
 */
function markTableError(tableId, message) {
    const table = document.getElementById(tableId);
    if (!table) return;

    const parent = table.closest(".reg-field") || table.closest(".reg-table-wrap")?.parentElement;
    if (parent && !parent.querySelector(".reg-field-error")) {
        const err = document.createElement("div");
        err.className = "reg-field-error";
        err.innerHTML = '<i class="fa-solid fa-circle-exclamation"></i> ' + escapeHtml(message);
        parent.appendChild(err);
    }
}

/**
 * Marks search error.
 *
 * @param {*} inputId
 * @param {*} message
 */
function markSearchError(inputId, message) {
    const field = document.getElementById(inputId);
    if (!field) return;

    field.classList.add("reg-input-error");

    const parent = field.closest(".reg-search")?.parentElement;
    if (parent && !parent.querySelector(".reg-field-error")) {
        const err = document.createElement("div");
        err.className = "reg-field-error";
        err.innerHTML = '<i class="fa-solid fa-circle-exclamation"></i> ' + escapeHtml(message);
        parent.appendChild(err);
    }
}

/**
 * Marks checklist error.
 *
 * @param {*} message
 */
function markChecklistError(message) {
    const container = document.getElementById("dynamicCheckboxes");
    if (!container) return;

    const parent = container.closest(".reg-panel-bottom") || container.parentElement;
    if (parent && !parent.querySelector(".reg-field-error")) {
        const err = document.createElement("div");
        err.className = "reg-field-error";
        err.innerHTML = '<i class="fa-solid fa-circle-exclamation"></i> ' + escapeHtml(message);
        parent.appendChild(err);
    }
}

/**
 * Sections visible.
 *
 * @param {*} id
 */
function sectionVisible(id) {
    const el = document.getElementById(id);
    return el && el.style.display !== "none";
}

// ══════════════════════════════════════════════
// FORM VALIDATION — structural only; content fields are optional
// ══════════════════════════════════════════════
function syllabiSelectionErrors() {
    if (!window.__isSyllabiMode) return [];
    const courseType = document.getElementById('syllabiCourseType')?.value
        || document.getElementById('syllabiCourseTypeHidden')?.value
        || '';
    const institutional = typeof isInstitutionalSyllabiCourseType === 'function'
        && isInstitutionalSyllabiCourseType(courseType);
    const required = [
        ['syllabiCollege', 'College'],
        ['syllabiProgram', 'Program'],
        ['syllabiSemester', 'Semester'],
        ['syllabiCourseType', 'Course type'],
        ['syllabiSchoolYear', 'School year'],
    ];
    return required.flatMap(([id, label]) => {
        if (id === 'syllabiProgram' && typeof getSelectedSyllabiProgramIds === 'function' && getSelectedSyllabiProgramIds().length > 0) {
            return [];
        }
        const el = document.getElementById(id);
        const hidden = document.getElementById(id + 'Hidden') || document.getElementById(id + '__locked');
        const value = (el && String(el.value || '').trim())
            || (hidden && String(hidden.value || '').trim())
            || '';
        if (value !== '') return [];
        return [{ field: id, message: label + ' is required before registering.' }];
    });
}

/**
 * Syllabis registration has courses.
 */
function syllabiRegistrationHasCourses() {
    return [...document.querySelectorAll('#syllabiTableBody .syllabi-merged-course, #syllabiTableBody [name="syllabiCourseName[]"]')]
        .some((el) => String(el.value || '').trim() !== '');
}

/**
 * Syllabis courses missing from settings.
 */
function syllabiCoursesMissingFromSettings() {
    const known = new Set(
        catalogCoursesForContext()
            .map((c) => String(c.course_name || '').trim().toLowerCase())
            .filter(Boolean)
    );
    return [...document.querySelectorAll('#syllabiTableBody .syllabi-merged-course, #syllabiTableBody [name="syllabiCourseName[]"]')]
        .map((el) => String(el.value || '').trim())
        .filter(Boolean)
        .filter((name) => !known.has(name.toLowerCase()));
}

/**
 * Validates and verifies form.
 */
function validateForm() {
    clearValidation();
    const errors = [];

    if (window.drfNoDuplicate) {
        errors.push({ field: "drfNo", message: "This DRF number is already used. Please enter a unique DRF number." });
        return errors;
    }

    if (window.__isSyllabiMode && window.syllabiContextTaken) {
        const hint = document.getElementById('syllabiContextHint');
        errors.push({
            field: "syllabiSchoolYear",
            message: (hint && hint.textContent.trim())
                || "This semester and school year are already registered. You cannot save another copy.",
        });
        return errors;
    }

    if (window.__isSyllabiMode) {
        const selectionErrors = syllabiSelectionErrors();
        if (selectionErrors.length) return selectionErrors;
    }

    if (window.__isSyllabiMode && !catalogCoursesForContext().length) {
        const institutional = typeof isInstitutionalSyllabiCourseType === 'function'
            && isInstitutionalSyllabiCourseType(document.getElementById('syllabiCourseType')?.value || '');
        errors.push({
            field: "btnAddSyllabiRow",
            message: institutional
                ? "There are no institutional course names in Settings for this semester and course type. Add them in Settings before registering."
                : "There are no course names in Settings for this program, semester, and course type. Add them in Settings before registering.",
        });
        return errors;
    }

    if (window.__isSyllabiMode && !syllabiRegistrationHasCourses()) {
        errors.push({
            field: "btnAddSyllabiRow",
            message: "Add at least one course from Settings before registering this document.",
        });
        return errors;
    }

    if (window.__isSyllabiMode) {
        const missingCourses = syllabiCoursesMissingFromSettings();
        if (missingCourses.length) {
            errors.push({
                field: "btnAddSyllabiRow",
                message: "Course names must come from Settings. These are not in Settings for this selection: " + missingCourses.join(", ") + ".",
            });
            return errors;
        }
    }

    if (!document.getElementById("versionType").value) {
        errors.push({ field: "versionType", message: "Version Type is required." });
    }
    if (!document.getElementById("docType").value) {
        errors.push({ field: "docType", message: "Document Type is required." });
    }

    if (errors.length > 0) return errors;

    const hasChildren = allDocTypes.some(d => d.parent_id == document.getElementById("docType").value);
    if (hasChildren && !document.getElementById("subType").value) {
        errors.push({ field: "subType", message: "Sub-Type is required." });
        return errors;
    }

    if (isRecurringMode()) {
        const linked = [...document.querySelectorAll('#revisionTableBody tr')]
            .some(row => row.dataset.linked === 'true');
        const fromNo = (document.getElementById('revisedFromDocNo')?.value || '').trim();
        const supersedeId = (document.getElementById('supersedeMasterlistId')?.value || '').trim();
        if (!linked && !fromNo && !supersedeId) {
            errors.push({
                field: 'supersedeDocNo',
                message: 'Select the document to be superseded.',
            });
        }
    } else if (isRevisedMode()) {
        const fieldId = 'masterlistDocNo';
        const docNo = document.getElementById(fieldId)?.value.trim()
            || document.getElementById('masterlistDocNo')?.value.trim();
        const hintEl = document.getElementById('docNoHint');
        const linkedFrom = getRevisedFromDocNo();
        if (!docNo || !isRevisedDocNoReady(hintEl)) {
            errors.push({
                field: fieldId,
                message: linkedFrom
                    ? "Enter the document number for this revision (keep the same number or assign a new one)."
                    : "Pick a document in Documents for Revision (DCN) or enter a registered document number before revising.",
            });
        }
        if (!window.__isSyllabiMode) {
            validateRevisedRequiresDocumentsForRevision(errors);
        }
    }

    const checkedBoxes = document.querySelectorAll("#dynamicCheckboxes input[type='checkbox']:checked");
    if (checkedBoxes.length === 0) {
        errors.push({ field: "dynamicCheckboxes", message: "Please check at least one checklist to proceed.", type: "checklist" });
        return errors;
    }

    // ── Time Spent must never be logically invalid (end before start) ──
    // this blocks saving outright — it's a data-integrity error, not a missing value.
    validateTimeSpentFields(errors);

    // ── DCN revision rows must reference an actual registered document ──
    validateRevisionRowsLinked(errors);

    // Masterlist always on — require substance. Scanned copy is optional and
    // surfaced in the review modal (confirm-anyway) instead of blocking save.
    validateMasterlistRequired(errors, { requireScan: false });

    // Content fields are otherwise optional — missing values are
    // surfaced in the review modal instead, with a confirm-anyway step.
    return errors;
}

/** Blocks save if any visible Time Spent calculation shows "Invalid". */
function validateTimeSpentFields(errors) {
    if (sectionVisible("section-3")) {
        const ml = document.getElementById("masterlistTimeSpentDisplay");
        if (ml && ml.value === "Invalid") {
            errors.push({
                field: "masterlistRegisteredDate",
                message: "Masterlist: Document Registered must be after Document Receipt."
            });
            ["masterlistReceiptDate", "masterlistReceiptTime", "masterlistRegisteredDate", "masterlistRegisteredTime"]
                .forEach(id => document.getElementById(id)?.classList.add("reg-input-error"));
        }
    }

    if (sectionVisible("section-5")) {
        const dist = document.getElementById("distributionTimeSpentDisplay");
        if (dist && dist.value === "Invalid") {
            errors.push({
                field: "distributionDate",
                message: "Distribution: Distribution Date/Time must be after Masterlist Document Receipt."
            });
            ["masterlistReceiptDate", "masterlistReceiptTime", "distributionDate", "distributionTime"]
                .forEach(id => document.getElementById(id)?.classList.add("reg-input-error"));
        }
    }
}

/** Blocks save if a "Documents for Revision" row has typed text but was never
 *  linked to a real registered document via the search suggestions. */
function validateRevisionRowsLinked(errors) {
    if (!sectionVisible("section-2")) return;

    document.querySelectorAll("#revisionTableBody tr").forEach((row, idx) => {
        const titleInput = row.querySelector('input[name="documentTitle[]"]');
        const noInput = row.querySelector('input[name="documentNo[]"]');
        const hasTypedText = (titleInput && titleInput.value.trim()) || (noInput && noInput.value.trim());
        const isLinked = row.dataset.linked === "true";

        if (hasTypedText && !isLinked) {
            errors.push({
                field: "revisionTableBody",
                message: "DCN Row " + (idx + 1) + ": Please select an existing registered document from the suggestions — this document is not registered.",
                type: "table"
            });
            row.querySelectorAll('input[name="documentTitle[]"], input[name="documentNo[]"]')
                .forEach(el => el.classList.add("reg-input-error"));
        }
    });
}

/** Revised registrations must pick the document being revised in DCN. */
function validateRevisedRequiresDocumentsForRevision(errors) {
    if (!sectionVisible("section-2")) {
        errors.push({
            field: "dynamicCheckboxes",
            message: "DCN is required for revised documents. Check Document Change Notice and select the document being revised under Documents for Revision.",
            type: "checklist",
        });
        return;
    }

    const hasLinked = [...document.querySelectorAll("#revisionTableBody tr")]
        .some(row => row.dataset.linked === "true");
    if (hasLinked) return;

    errors.push({
        field: "revisionTableBody",
        message: "Select the document being revised under Documents for Revision (DCN). This is required before saving a revised document.",
        type: "table",
    });
    document.querySelectorAll("#revisionTableBody tr").forEach(row => {
        row.querySelectorAll('input[name="documentTitle[]"], input[name="documentNo[]"]')
            .forEach(el => el.classList.add("reg-input-error"));
    });
}

/** Collects a human-readable list of fields left blank, per visible section.
 *  Used only for the review modal's "missing information" summary — never blocks saving. */
function collectMissingFields() {
    const missing = [];

    const checkText = (sectionLabel, id, label) => {
        const el = document.getElementById(id);
        if (!el) return;
        if (!el.value || !el.value.trim()) missing.push(sectionLabel + ": " + label);
    };

    const sectionSyllabi = document.getElementById("section-syllabi");
    if (sectionSyllabi && sectionSyllabi.style.display !== "none") {
        const institutional = typeof isInstitutionalSyllabiCourseType === 'function'
            && isInstitutionalSyllabiCourseType(document.getElementById('syllabiCourseType')?.value || '');
        checkText("Syllabi", "syllabiCollege", "College");
        if (!institutional) checkText("Syllabi", "syllabiProgram", "Program");
        checkText("Syllabi", "syllabiSemester", "Semester");
        checkText("Syllabi", "syllabiCourseType", "Course Type");
        checkText("Syllabi", "syllabiSchoolYear", "School Year");
        checkText("Syllabi", "syllabiDocTitle", "Document Title");

        const contextHint = document.getElementById('syllabiContextHint');
        if (contextHint && contextHint.classList.contains('is-error') && contextHint.textContent.trim()) {
            missing.push("Syllabi: " + contextHint.textContent.trim());
        }

        const syllabiRows = document.querySelectorAll("#syllabiTableBody tr[data-is-first='true']");
        if (syllabiRows.length === 0) {
            missing.push("Syllabi: At least one course row");
        }

        // ── Group-level fields — only when Syllabi Availability is checked ──
        syllabiRows.forEach((row) => {
            const groupId = row.dataset.group;
            const syllabiOn = !!row.querySelector('.syllabi-merged-availability')?.checked;
            const anyDrfOn = [...document.querySelectorAll(
                `#syllabiTableBody tr[data-group="${groupId}"] .syllabi-hidden-toggle[name="syllabiDrfAvailability[]"]`
            )].some((h) => h.value === 'available');

            // Unchecked syllabi + unchecked DRF → skip this course entirely
            if (!syllabiOn && !anyDrfOn) return;

            const courseInput = row.querySelector('.syllabi-merged-course');
            const courseVal = courseInput ? courseInput.value.trim() : '';
            const groupLabel = courseVal || ("Syllabi — Course " + (groupId || ''));

            if (!courseVal) missing.push("Syllabi: Course Name (" + (groupId || 'unnamed') + ")");
            if (courseVal && !(row.querySelector('.syllabi-merged-year')?.value || '').trim()) {
                missing.push(groupLabel + ": Year Level");
            }

            if (syllabiOn) {
                const pages = row.querySelector('.syllabi-merged-pages');
                if (!pages || !pages.value) missing.push(groupLabel + ": No. of Pages");
            }
        });

        // ── Per-row fields — only for checked Syllabi / DRF availability ──
        document.querySelectorAll("#syllabiTableBody tr[data-uid]").forEach((row) => {
            const group = row.dataset.group;
            const firstRow = document.querySelector(
                `#syllabiTableBody tr[data-group="${group}"][data-is-first="true"]`
            );
            const syllabiOn = !!firstRow?.querySelector('.syllabi-merged-availability')?.checked;
            const drfAvail = row.querySelector('.syllabi-hidden-toggle[name="syllabiDrfAvailability[]"]');
            const drfAvailable = drfAvail && drfAvail.value === 'available';

            if (!syllabiOn && !drfAvailable) return;

            const copyNo = row.dataset.copyNo || "1";
            const courseInput = firstRow?.querySelector('.syllabi-merged-course');
            const courseVal = courseInput ? courseInput.value.trim() : '';
            if (!courseVal) return;

            const rowLabel = courseVal + " (Copy " + copyNo + ")";

            if (syllabiOn) {
                const dateReceived = row.querySelector('input[name="syllabiDateReceived[]"]');
                if (!dateReceived || !dateReceived.value) missing.push(rowLabel + ": Date Received");

                const timeReceived = row.querySelector('input[name="syllabiTimeReceived[]"]');
                if (!timeReceived || !timeReceived.value) missing.push(rowLabel + ": Time Received");

                const facultyHidden = document.getElementById('syllabiFacultyHidden_' + row.dataset.uid);
                if (!facultyHidden || !facultyHidden.value.trim()) missing.push(rowLabel + ": Faculty");
            }

            if (drfAvailable) {
                const drfNo = row.querySelector('input[name="syllabiDrfNo[]"]');
                if (!drfNo || !drfNo.value.trim()) missing.push(rowLabel + ": DRF No.");

                const drfDate = row.querySelector('input[name="syllabiDrfDate[]"]');
                if (!drfDate || !drfDate.value) missing.push(rowLabel + ": DRF Date");

                const drfReceived = row.querySelector('input[name="syllabiDrfReceived[]"]');
                if (!drfReceived || !drfReceived.value) missing.push(rowLabel + ": DRF Received Date");

                const scannedDrf = row.querySelector('input[name="syllabiScannedDrf[]"]');
                if (!scannedDrf || !scannedDrf.files || scannedDrf.files.length === 0) missing.push(rowLabel + ": Scanned DRF");
            }
        });
    }

    if (sectionVisible("section-1")) {
        checkText("DRF", "drfNo", "DRF No.");
        checkText("DRF", "drfDate", "DRF Date");
        checkText("DRF", "drfReceiptDate", "Date Receipt");
        checkText("DRF", "drfTime", "Time Receipt");
        checkText("DRF", "drfTitle", "Document Title");
        if (!window.__sourceWidgets.drf || window.__sourceWidgets.drf.selected.length === 0) {
            missing.push("DRF: Source Unit");
        }
    }

    if (sectionVisible("section-2")) {
        checkText("DCN", "dcnNumber", "DCN No.");
        checkText("DCN", "noticeDate", "DCN Date");
        checkText("DCN", "receiptDate", "DCN Receipt Date");
        checkText("DCN", "receiptTime", "DCN Receipt Time");
        if (!window.__sourceWidgets.dcn || window.__sourceWidgets.dcn.selected.length === 0) {
            missing.push("DCN: Source Unit");
        }
        let hasRevision = false;
        document.querySelectorAll("#revisionTableBody tr").forEach(row => {
            const title = row.querySelector('input[name="documentTitle[]"]');
            const no = row.querySelector('input[name="documentNo[]"]');
            if ((title && title.value.trim()) || (no && no.value.trim())) hasRevision = true;
        });
        if (!hasRevision) missing.push("Document Change Notice: At least one revision document");
    }

    if (sectionVisible("section-3")) {
        if (!window.__isSyllabiMode) {
            // Document No. stays optional for New and Recur (and Revised of a no-number source).
            checkText("Masterlist", "masterlistDocTitle", "Document Title");
        }
        if (typeof isRecurringMode === 'function' && isRecurringMode()) {
            const supersedeId = (document.getElementById('supersedeMasterlistId')?.value || '').trim();
            const fromNo = (document.getElementById('revisedFromDocNo')?.value || '').trim();
            const hasRevisionRow = [...document.querySelectorAll('#revisionTableBody tr')].some((row) => {
                const title = row.querySelector('input[name="documentTitle[]"]');
                const no = row.querySelector('input[name="documentNo[]"]');
                return (title && title.value.trim()) || (no && no.value.trim());
            });
            if (!supersedeId && !fromNo && !hasRevisionRow) {
                missing.push('Recur: pick the document to continue');
            }
        }
        checkText("Masterlist", "masterlistEffectivityDate", "Effectivity Date");
        checkText("Masterlist", "masterlistReceiptDate", "Document Receipt Date");
        checkText("Masterlist", "masterlistReceiptTime", "Document Receipt Time");
        checkText("Masterlist", "masterlistRegisteredDate", "Document Registered Date");
        checkText("Masterlist", "masterlistRegisteredTime", "Document Registered Time");
        checkText("Masterlist", "masterlistNoOfPages", "No. of Pages");
        // Keywords are optional (search aid only) — never flag as missing.
        if (!window.__sourceWidgets.masterlistOriginator || window.__sourceWidgets.masterlistOriginator.selected.length === 0) {
            missing.push("Masterlist: Originator");
        }
        if (!window.__sourceWidgets.masterlist || window.__sourceWidgets.masterlist.selected.length === 0) {
            missing.push("Masterlist: Source Unit");
        }
        if (!window.__isSyllabiMode && !hasMasterlistScannedCopy()) {
            missing.push("Masterlist: Scanned Copy");
        }
    }

    if (sectionVisible("section-4")) {
        if (document.querySelectorAll("#retrievalBody input[type='hidden']").length === 0) {
            missing.push("Retrieval: At least one office");
        }
    }

    if (sectionVisible("section-5")) {
        checkText("Distribution", "distributionFormDate", "Distribution Form Date");
        checkText("Distribution", "distributionFormTime", "Distribution Form Time");
        checkText("Distribution", "distributionDate", "Distribution Date");
        checkText("Distribution", "distributionTime", "Distribution Time");
        checkText("Distribution", "distributionRemarks", "Remarks");
        if (document.querySelectorAll("#distBody input[type='hidden']").length === 0) {
            missing.push("Document Distribution: At least one office");
        }
    }

    return missing;
}

/**
 * Displays the validation errors overlay or dialog.
 *
 * @param {*} errors
 */
function showValidationErrors(errors) {
    errors.forEach(err => {
        if (err.type === "table") markTableError(err.field, err.message);
        else if (err.type === "search") markSearchError(err.field, err.message);
        else if (err.type === "checklist") markChecklistError(err.message);
        else markFieldError(err.field, err.message);
    });

    scrollToField(errors[0].field);
}

/**
 * Scrolls to field.
 *
 * @param {*} fieldId
 */
window.scrollToField = function (fieldId) {
    const field = document.getElementById(fieldId);
    if (!field) return;

    const section = field.closest(".reg-card");
    if (section && section.style.display === "none") return;

    field.scrollIntoView({ behavior: "smooth", block: "center" });

    setTimeout(() => {
        if (field.tagName === "SELECT" || field.tagName === "INPUT") field.focus();
    }, 400);
};

document.addEventListener("input", function (e) {
    if (e.target.classList.contains("reg-input-error")) {
        e.target.classList.remove("reg-input-error");
        const errDiv = e.target.closest(".reg-field")?.querySelector(".reg-field-error");
        if (errDiv) errDiv.remove();
    }
});

document.addEventListener("change", function (e) {
    if (e.target.classList.contains("reg-input-error")) {
        e.target.classList.remove("reg-input-error");
        const errDiv = e.target.closest(".reg-field")?.querySelector(".reg-field-error");
        if (errDiv) errDiv.remove();
    }

    if (e.target.type === "file") {
        const parent = e.target.closest(".reg-field") || e.target.closest(".reg-upload-cell") || e.target.closest("td");
        if (parent) {
            const err = parent.querySelector(".reg-file-error");
            if (err) err.remove();
        }
        const container = e.target.closest(".reg-upload");
        if (container) {
            const field = container.closest(".reg-field");
            if (field) {
                const err = field.querySelector(".reg-file-error");
                if (err) err.remove();
            }
        }
    }
});

// ══════════════════════════════════════════════
// CONFIRM SAVE / REVIEW
// ══════════════════════════════════════════════
function getInputVal(id) {
    const el = document.getElementById(id);
    return el ? el.value.trim() : "";
}

/**
 * Retrieves and returns select text.
 *
 * @param {*} id
 */
function getSelectText(id) {
    const el = document.getElementById(id);
    if (!el || el.selectedIndex < 0) return "";
    const opt = el.options[el.selectedIndex];
    if (!opt || opt.disabled || opt.value === "") return "";
    return opt.text || "";
}

/**
 * Formats, parses, or sanitizes smart date value.
 *
 * @param {*} val
 */
function formatSmartDateValue(val) {
    if (!val) return "";
    const date = new Date(val + "T00:00:00");
    if (isNaN(date.getTime())) return val;
    const months = ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"];
    const mon = months[date.getMonth()];
    const day = date.getDate();
    const yyyy = date.getFullYear();
    // Day 1 → "Jan 2020"; other days → "Feb 20, 2020"
    if (day === 1) return mon + " " + yyyy;
    return mon + " " + day + ", " + yyyy;
}

/**
 * Formats, parses, or sanitizes input date.
 *
 * @param {*} id
 */
function formatInputDate(id) {
    return formatSmartDateValue(getInputVal(id));
}

/**
 * Fmts date value.
 *
 * @param {*} val
 */
function fmtDateValue(val) {
    return formatSmartDateValue(val);
}

/**
 * Checks whether deadline not applicable condition is met.
 */
function isDeadlineNotApplicable() {
    return !!document.getElementById("deadlineNotApplicable")?.checked;
}

/**
 * Retrieves and returns office list.
 *
 * @param {*} tbodyId
 */
function getOfficeList(tbodyId) {
    const tbody = document.getElementById(tbodyId);
    if (!tbody) return [];
    const offices = [];
    tbody.querySelectorAll("tr").forEach(row => {
        const name = row.querySelector(".reg-office-text")?.textContent?.trim();
        const copies = row.querySelector('input[type="number"]')?.value || "1";
        if (name) offices.push({ name, copies: String(copies) });
    });
    return offices;
}

/**
 * Adds review section.
 *
 * @param {*} container
 * @param {*} title
 * @param {*} fields
 */
/** Optional review labels — shown when empty, but never counted as missing. */
const REVIEW_OPTIONAL_LABELS = new Set(['Keywords', 'Related Docs']);

function isReviewPlaceholderEmpty(raw) {
    return raw === '' || raw === '--' || raw === '—' || raw === '-' || raw === '–';
}

function addReviewSection(container, title, fields) {
    if (fields.length === 0) return;

    const section = document.createElement("div");
    section.className = "review-section";

    let html = '<div class="review-section-title">' + escapeHtml(title) + '</div>';
    fields.forEach(f => {
        const raw = f.value == null ? "" : String(f.value).trim();
        const unavailable = /^not\s*available$/i.test(raw);
        const naValue = /^n\/a$/i.test(raw);
        const optional = !!f.optional || REVIEW_OPTIONAL_LABELS.has(f.label);
        const empty = isReviewPlaceholderEmpty(raw);
        // Placeholders like "--" count as empty; N/A is intentional (not missing).
        let rowClass = '';
        if (unavailable) rowClass = ' review-row-unavailable';
        else if (empty && !optional) rowClass = ' review-row-empty';
        html += '<div class="review-row' + rowClass + '">';
        html += '<span class="review-label">' + escapeHtml(f.label) + '</span>';
        if (unavailable) {
            html += '<span class="review-value review-value-missing"><i class="fa-solid fa-circle-minus"></i> Not available</span>';
        } else if (naValue) {
            html += '<span class="review-value">N/A</span>';
        } else if (!empty) {
            html += f.isFile
                ? '<span class="review-value review-file"><i class="fa-solid fa-paperclip"></i> ' + escapeHtml(f.value) + '</span>'
                : '<span class="review-value">' + escapeHtml(String(f.value)) + '</span>';
        } else if (optional) {
            html += '<span class="review-value">—</span>';
        } else {
            html += '<span class="review-value review-value-missing"><i class="fa-solid fa-circle-minus"></i> Not provided</span>';
        }
        html += '</div>';
    });

    section.innerHTML = html;
    container.appendChild(section);
}

/**
 * Builds missing-info chips from every "Not provided" row in the review.
 */
function collectMissingFromReview(container) {
    const missing = [];
    if (!container) return missing;
    container.querySelectorAll('.review-section').forEach((section) => {
        const title = section.querySelector('.review-section-title')?.textContent?.trim() || 'Other';
        section.querySelectorAll('.review-row-empty').forEach((row) => {
            const label = row.querySelector('.review-label')?.textContent?.trim();
            if (!label || REVIEW_OPTIONAL_LABELS.has(label)) return;
            missing.push(title + ': ' + label);
        });
    });
    return missing;
}

/** Combine date + time for review; empty pair → null (Not provided). */
function reviewDateTime(dateId, timeId) {
    const d = formatInputDate(dateId);
    const t = getInputVal(timeId);
    if (!d && !t) return null;
    return (d + ' ' + t).trim();
}

/**
 * Adds review list.
 *
 * @param {*} container
 * @param {*} title
 * @param {*} items
 */
function addReviewList(container, title, items) {
    const section = document.createElement("div");
    section.className = "review-section";

    let html = '<div class="review-section-title">' + escapeHtml(title) + '</div><ul class="review-list">';
    items.forEach(item => { html += '<li>' + escapeHtml(item) + '</li>'; });
    html += '</ul>';

    section.innerHTML = html;
    container.appendChild(section);
}

/**
 * Adds review office list.
 *
 * @param {*} container
 * @param {*} title
 * @param {*} offices
 */
function addReviewOfficeList(container, title, offices) {
    const section = document.createElement("div");
    section.className = "review-section";

    let html = '<div class="review-section-title">' + escapeHtml(title) + '</div>';
    html += '<div class="review-office-table">';
    html += '<div class="review-office-head"><span>Office</span><span>Copies</span></div>';
    offices.forEach((office) => {
        const count = Number(office.copies) || 1;
        const label = count === 1 ? '1 copy' : (count + ' copies');
        html += '<div class="review-office-row">';
        html += '<span class="review-office-name">' + escapeHtml(office.name) + '</span>';
        html += '<span class="review-office-copies">' + escapeHtml(label) + '</span>';
        html += '</div>';
    });
    html += '</div>';

    section.innerHTML = html;
    container.appendChild(section);
}

/**
 * Confirms save.
 */
window.confirmSave = function () {
    if (window.__isSyllabiMode && window.syllabiContextTaken) {
        scrollToField('syllabiSchoolYear');
        document.getElementById('syllabiSchoolYear')?.focus();
        showValidationErrors([{
            field: "syllabiSchoolYear",
            message: (document.getElementById('syllabiContextHint')?.textContent || '').trim()
                || "This semester and school year are already registered. You cannot save another copy.",
        }]);
        return;
    }
    if (window.drfNoDuplicate) {
        scrollToField('drfNo');
        document.getElementById('drfNo')?.focus();
        return;
    }
    if (docNoDuplicate && document.getElementById('allowDuplicateDocNo')?.value !== '1') {
        const fieldId = 'masterlistDocNo';
        scrollToField(fieldId);
        document.getElementById(fieldId)?.focus();
        return;
    }
    if (revNoDuplicate) {
        scrollToField('masterlistRevisionNo');
        document.getElementById('masterlistRevisionNo')?.focus();
        return;
    }
    const errors = validateForm();

    if (errors.length > 0) {
        showValidationErrors(errors);
        return;
    }

    clearValidation();

    const confirmBtn = document.getElementById('btnConfirmSaveModal');
    if (confirmBtn) {
        confirmBtn.innerHTML = window.__openAppraisalAfterSave
            ? '<i class="fa-solid fa-clipboard-check"></i> Confirm Save and Appraise'
            : '<i class="fa-solid fa-check"></i> Confirm Save';
    }

    const reviewContent = document.getElementById("reviewContent");
    reviewContent.innerHTML = "";

    buildSyllabiInfoReview(reviewContent);
    buildSyllabiRowsReview(reviewContent);
    appendControlledFormReviews(reviewContent);
    buildApprovalReview(reviewContent);
    buildMasterlistReview(reviewContent);
    buildRetrievalReview(reviewContent);
    buildDistributionReview(reviewContent);

    if (!reviewContent.children.length) {
        reviewContent.innerHTML = '<div class="review-empty">No data to review.</div>';
    }

    // Prefer review rows so the banner matches Not provided in the modal body.
    // Only keep form-only structural items (e.g. "At least one office") to avoid duplicate chips.
    const fromReview = collectMissingFromReview(reviewContent);
    const coveredFields = new Set(fromReview.map((m) => {
        const i = m.indexOf(':');
        return (i > -1 ? m.slice(i + 1) : m).trim().toLowerCase();
    }));
    const reviewedSections = new Set(
        [...reviewContent.querySelectorAll('.review-section-title')]
            .map((el) => el.textContent.trim().toLowerCase())
    );
    const sectionAlias = {
        drf: 'document request form',
        dcn: 'document change notice',
        masterlist: 'masterlist',
        distribution: 'document distribution',
    };
    const fromForm = collectMissingFields().filter((m) => {
        const i = m.indexOf(':');
        const rawSec = (i > -1 ? m.slice(0, i) : '').trim().toLowerCase();
        const field = (i > -1 ? m.slice(i + 1) : m).trim();
        if (/^keywords$/i.test(field)) return false;
        if (/at least one|pick the document|context/i.test(field)) return true;
        const canonicalSec = sectionAlias[rawSec] || rawSec;
        if (reviewedSections.has(canonicalSec)) return false;
        return !coveredFields.has(field.toLowerCase());
    });
    const missing = [...new Set([...fromReview, ...fromForm])];
    renderMissingFieldsWarning(reviewContent, missing);

    const root = document.getElementById("dcsRegisterRoot");
    if (root) root.style.overflow = "hidden";
    if (!setRegisterAlpineProp('reviewOpen', true)) {
        // Alpine still booting — retry briefly so the confirm modal can open.
        [0, 30, 100].forEach((ms) => setTimeout(() => setRegisterAlpineProp('reviewOpen', true), ms));
    }
};

/** Shows a redesigned warning card + a required "save anyway" checkbox when fields are blank.
 *  Confirm Save button stays disabled until the checkbox is ticked (only when needed). */
function renderMissingFieldsWarning(container, missing) {
    const confirmBtn = document.getElementById("btnConfirmSaveModal");

    if (missing.length === 0) {
        if (confirmBtn) { confirmBtn.disabled = false; confirmBtn.style.opacity = ''; confirmBtn.style.cursor = ''; }
        return;
    }

    // Group "Section: Field" strings by their section for a cleaner layout
    const grouped = {};
    missing.forEach(m => {
        const idx = m.indexOf(":");
        const section = idx > -1 ? m.slice(0, idx).trim() : "Other";
        const field = idx > -1 ? m.slice(idx + 1).trim() : m;
        if (!grouped[section]) grouped[section] = [];
        grouped[section].push(field);
    });

    const groupsHtml = Object.entries(grouped).map(([section, fields]) => `
        <div class="missing-group">
            <div class="missing-group-title">${section}</div>
            <div class="missing-group-chips">
                ${fields.map(f => `<span class="missing-chip"><i class="fa-solid fa-circle-minus"></i>${f}</span>`).join('')}
            </div>
        </div>
    `).join('');

    const warn = document.createElement("div");
    warn.className = "review-missing-warning";
    warn.innerHTML = `
        <div class="review-missing-header">
            <div class="review-missing-icon"><i class="fa-solid fa-triangle-exclamation"></i></div>
            <div class="review-missing-heading">
                <span class="review-missing-title">Missing Information</span>
                <span class="review-missing-count">${missing.length} field${missing.length === 1 ? '' : 's'} left blank</span>
            </div>
        </div>
        <div class="review-missing-body">
            ${groupsHtml}
        </div>
    `;
    container.appendChild(warn);

    const confirmWrap = document.createElement("label");
    confirmWrap.className = "review-missing-confirm";
    confirmWrap.innerHTML = `
        <input type="checkbox" id="confirmSaveAnyway" onchange="handleConfirmSaveAnywayToggle(this)">
        <span>I have reviewed the entries above. Some required information is still missing, and I want to proceed with saving anyway.</span>
    `;
    container.appendChild(confirmWrap);

    if (confirmBtn) {
        confirmBtn.disabled = true;
        confirmBtn.setAttribute('aria-disabled', 'true');
        confirmBtn.style.opacity = '0.5';
        confirmBtn.style.cursor = 'not-allowed';
        confirmBtn.style.pointerEvents = 'none';
    }
}

/** Fully syncs the Confirm Save button's enabled state AND its visual style
 *  to the "save anyway" checkbox — fixes the bug where the button became
 *  clickable but still looked greyed-out/disabled after checking the box. */
window.handleConfirmSaveAnywayToggle = function (checkbox) {
    const confirmBtn = document.getElementById('btnConfirmSaveModal');
    if (!confirmBtn) return;

    confirmBtn.disabled = !checkbox.checked;
    confirmBtn.setAttribute('aria-disabled', checkbox.checked ? 'false' : 'true');

    if (checkbox.checked) {
        confirmBtn.style.opacity = '';
        confirmBtn.style.cursor = '';
        confirmBtn.style.pointerEvents = '';
    } else {
        confirmBtn.style.opacity = '0.5';
        confirmBtn.style.cursor = 'not-allowed';
        confirmBtn.style.pointerEvents = 'none';
    }
};

/**
 * Builds syllabi info review.
 *
 * @param {*} reviewContent
 */
function buildSyllabiInfoReview(reviewContent) {
    const ss = document.getElementById("section-syllabi");
    if (!ss || ss.style.display === "none") return;

    const courseType = getSelectText("syllabiCourseType");
    const institutional = typeof isInstitutionalSyllabiCourseType === 'function'
        && isInstitutionalSyllabiCourseType(document.getElementById('syllabiCourseType')?.value || '');
    const infoRows = [
        { label: "College", value: getSelectText("syllabiCollege") },
    ];
    if (!institutional) {
        infoRows.push({ label: "Program", value: getSelectText("syllabiProgram") });
    }
    infoRows.push(
        { label: "Semester", value: getSelectText("syllabiSemester") },
        { label: "Course Type", value: courseType },
        { label: "Year Level", value: (typeof getSelectedSyllabiYearLevels === 'function' ? getSelectedSyllabiYearLevels() : []).join(', ') || (document.getElementById("syllabiYearLevelPicker")?.textContent || "").trim() },
        { label: "School Year", value: getSelectText("syllabiSchoolYear") },
        { label: "Document Title", value: getInputVal("syllabiDocTitle") },
    );
    addReviewSection(reviewContent, "Syllabi — Document Info", infoRows);
}

/**
 * Builds syllabi rows review.
 *
 * @param {*} reviewContent
 */
function buildSyllabiRowsReview(reviewContent) {
    const ss = document.getElementById("section-syllabi");
    if (!ss || ss.style.display === "none") return;

    document.querySelectorAll("#syllabiTableBody tr[data-is-first='true']").forEach((r) => {
        const course = r.querySelector('textarea.syllabi-merged-course, input[name="syllabiCourseName[]"]');
        if (!course || !course.value.trim()) return;

        const pages = r.querySelector('.syllabi-merged-pages');
        const copies = r.querySelector('.syllabi-merged-copies');
        const availHidden = r.querySelector('.syllabi-merged-availability-hidden');
        const drfAvail = r.querySelector('.syllabi-hidden-toggle[name="syllabiDrfAvailability[]"]');
        const drfNo = r.querySelector('input[name="syllabiDrfNo[]"]');
        const drfDate = r.querySelector('input[name="syllabiDrfDate[]"]');
        const drfReceived = r.querySelector('input[name="syllabiDrfReceived[]"]');

        const group = r.dataset.group;
        const facultyNames = [...document.querySelectorAll(`#syllabiTableBody tr[data-group="${group}"]`)]
            .map(row => document.getElementById('syllabiFacultyHidden_' + row.dataset.uid)?.value)
            .filter(Boolean)
            .join('; ');

        addReviewSection(reviewContent, "Syllabi — " + course.value.trim(), [
            { label: "Course Code", value: r.querySelector('.syllabi-merged-code')?.value || "" },
            { label: "Year Level", value: r.querySelector('.syllabi-merged-year')?.value || "" },
            { label: "No. of Copies", value: copies?.value || "1" },
            { label: "No. of Pages", value: pages?.value || "" },
            { label: "Faculty", value: facultyNames || null },
            { label: "Syllabi Availability", value: availHidden?.value === 'available' ? 'Available' : 'Not Available' },
            { label: "DRF Availability", value: drfAvail?.value === 'available' ? 'Available' : 'Not Available' },
            { label: "DRF No.", value: drfNo?.value?.trim() || "" },
            { label: "DRF Date", value: fmtDateValue(drfDate?.value) },
            { label: "DRF Received", value: fmtDateValue(drfReceived?.value) },
        ]);
    });
}

/**
 * Appends controlled form reviews.
 *
 * @param {*} reviewContent
 */
function appendControlledFormReviews(reviewContent) {
    if (typeof isRecurringMode === 'function' && isRecurringMode()) {
        const picked = document.getElementById('supersedeDocPicked');
        addReviewSection(reviewContent, 'Document to be Superseded', [
            { label: 'Document', value: picked && !picked.hidden ? picked.textContent : getInputVal('revisedFromDocNo') },
        ]);
        buildDrfReview(reviewContent);
        return;
    }
    const revised = typeof isRevisedMode === 'function' && isRevisedMode();
    if (revised) {
        buildDcnReview(reviewContent);
        buildDrfReview(reviewContent);
        return;
    }
    buildDrfReview(reviewContent);
    buildDcnReview(reviewContent);
}

/**
 * Builds drf review.
 *
 * @param {*} reviewContent
 */
function buildDrfReview(reviewContent) {
    const s1 = document.getElementById("section-1");
    if (!s1 || s1.style.display === "none") return;

    const f = document.getElementById("drfFile").files;
    addReviewSection(reviewContent, "Document Request Form", [
        { label: "DRF No.", value: getInputVal("drfNo") },
        { label: "DRF Date", value: formatInputDate("drfDate") },
        { label: "Receipt", value: formatInputDate("drfReceiptDate") + " " + getInputVal("drfTime") },
        { label: "Title", value: getInputVal("drfTitle") },
        { label: "Source Unit", value: window.__sourceWidgets.drf?.selected.length > 0 ? window.__sourceWidgets.drf.selected.map(o => o.label).join(', ') : null },
        { label: "File", value: f.length > 0 ? f[0].name : null, isFile: true },
    ]);
}

/**
 * Builds dcn review.
 *
 * @param {*} reviewContent
 */
function buildDcnReview(reviewContent) {
    const s2 = document.getElementById("section-2");
    if (!s2 || s2.style.display === "none") return;

    const f = document.getElementById("dcnFile").files;
    addReviewSection(reviewContent, "Document Change Notice", [
        { label: "DCN No.", value: getInputVal("dcnNumber") },
        { label: "DCN Date", value: formatInputDate("noticeDate") },
        { label: "Receipt", value: formatInputDate("receiptDate") + " " + getInputVal("receiptTime") },
        { label: "Source Unit", value: window.__sourceWidgets.dcn?.selected.length > 0 ? window.__sourceWidgets.dcn.selected.map(i => i.label).join(', ') : null },
        { label: "File", value: f.length > 0 ? f[0].name : null, isFile: true },
    ]);

    const rev = [];
    document.querySelectorAll("#revisionTableBody tr").forEach((r, i) => {
        const t = r.querySelector('input[name="documentTitle[]"]');
        const n = r.querySelector('input[name="documentNo[]"]');
        const no = n && n.value.trim() ? n.value.trim() : '';
        const title = t && t.value.trim() ? t.value.trim() : '';
        const label = (no ? no + ' — ' : '') + title;
        if (!label) return;
        const revField = r.querySelector('input[name="revisionNo[]"]');
        const revNo = revField && String(revField.value).trim() !== '' ? String(revField.value).trim() : String(i);
        rev.push('Rev ' + revNo + ': ' + label);
    });
    if (rev.length) addReviewList(reviewContent, "Revisions", rev);
}

/**
 * Builds masterlist review.
 *
 * @param {*} reviewContent
 */
function buildMasterlistReview(reviewContent) {
    const s3 = document.getElementById("section-3");
    if (!s3 || s3.style.display === "none") return;

    const f = document.getElementById("uploadScannedCopy").files;
    const scannedCopyVal = f.length > 0
        ? f[0].name
        : (typeof hasMasterlistScannedCopy === 'function' && hasMasterlistScannedCopy() ? 'Existing file attached' : null);
    addReviewSection(reviewContent, "Masterlist", [
        { label: "Doc No.", value: getInputVal("masterlistDocNo") },
        { label: "Title", value: getInputVal("masterlistDocTitle") },
        { label: "Deadline", value: isDeadlineNotApplicable() ? "N/A" : (formatInputDate("deadlineOfSubmission") || null) },
        { label: "Receipt", value: reviewDateTime("masterlistReceiptDate", "masterlistReceiptTime") },
        { label: "Registered", value: reviewDateTime("masterlistRegisteredDate", "masterlistRegisteredTime") },
        { label: "Time Spent", value: document.getElementById("masterlistTimeSpentDisplay").value || null },
        { label: "Effectivity", value: formatInputDate("masterlistEffectivityDate") || null },
        { label: "Revision No.", value: getInputVal("masterlistRevisionNo") || "0" },
        { label: "No. of Pages", value: getInputVal("masterlistNoOfPages") },
        { label: "Originator", value: window.__sourceWidgets.masterlistOriginator?.selected.length > 0 ? window.__sourceWidgets.masterlistOriginator.selected.map(o => o.label).join(', ') : null },
        { label: "Source Unit", value: window.__sourceWidgets.masterlist?.selected.length > 0 ? window.__sourceWidgets.masterlist.selected.map(i => i.label).join(', ') : null },
        { label: "Keywords", value: getInputVal("keywords"), optional: true },
        { label: "Related Docs", value: relatedDocsSelected.length > 0 ? relatedDocsSelected.map(d => d.doc_title).join(', ') : null, optional: true },
        { label: "Scanned Copy", value: scannedCopyVal, isFile: true },
    ]);
}

/**
 * Builds approval review.
 *
 * @param {*} reviewContent
 */
function buildApprovalReview(reviewContent) {
    const sa = document.getElementById("section-approval");
    if (!sa || sa.style.display === "none") return;

    addReviewSection(reviewContent, "Approval Details", [
        { label: "Body", value: getSelectText("approvalBody") },
        { label: "Date", value: formatInputDate("approvalDate") },
        { label: "No.", value: getInputVal("approvalNo") },
    ]);
}

/**
 * Builds retrieval review.
 *
 * @param {*} reviewContent
 */
function buildRetrievalReview(reviewContent) {
    const s4 = document.getElementById("section-4");
    if (!s4 || s4.style.display === "none") return;
    const off = getOfficeList("retrievalBody");
    if (off.length) addReviewOfficeList(reviewContent, "Receiving Offices (Retrieval)", off);
}

/**
 * Builds distribution review.
 *
 * @param {*} reviewContent
 */
function buildDistributionReview(reviewContent) {
    const s5 = document.getElementById("section-5");
    if (!s5 || s5.style.display === "none") return;

    const f = document.getElementById("scanneddist").files;
    addReviewSection(reviewContent, "Document Distribution", [
        { label: "Form Date", value: reviewDateTime("distributionFormDate", "distributionFormTime") },
        { label: "Distribution Date", value: reviewDateTime("distributionDate", "distributionTime") },
        { label: "Time Spent", value: document.getElementById("distributionTimeSpentDisplay").value || null },
        { label: "Remarks", value: getInputVal("distributionRemarks") || null },
        { label: "File", value: f.length > 0 ? f[0].name : null, isFile: true },
    ]);
    const off = getOfficeList("distBody");
    if (off.length) addReviewOfficeList(reviewContent, "Receiving Offices (Distribution)", off);
}

/**
 * Closes and hides the confirm modal.
 */
window.closeConfirmModal = function () {
    if (document.getElementById('confirmModal')?.classList.contains('is-saving')) return;
    const root = document.getElementById("dcsRegisterRoot");
    setRegisterAlpineProp('reviewOpen', false);
    if (root) root.style.overflow = "";
};

document.addEventListener("keydown", function (e) {
    if (e.key !== "Escape") return;
    const data = getRegisterAlpineData();
    if (data?.reviewOpen) closeConfirmModal();
});

/**
 * Submits and sends form request.
 */
window.submitForm = function () {
    if (window.__isSyllabiMode && window.syllabiContextTaken) {
        showValidationErrors([{
            field: "syllabiSchoolYear",
            message: (document.getElementById('syllabiContextHint')?.textContent || '').trim()
                || "This semester and school year are already registered. You cannot save another copy.",
        }]);
        return;
    }
    if (typeof unlockSyllabiContextForSubmit === 'function') unlockSyllabiContextForSubmit();
    const ack = document.getElementById('confirmSaveAnyway');
    if (ack && !ack.checked) {
        alert('Please confirm that you reviewed the missing information before saving.');
        return;
    }
    const draftFlag = document.getElementById('saveAsDraft');
    if (draftFlag) draftFlag.value = '0';
    const appraisalFlag = document.getElementById('openAppraisal');
    if (appraisalFlag) appraisalFlag.value = window.__openAppraisalAfterSave ? '1' : '0';
    window.__regFormSubmitting = true;
    try {
        const intakeParams = new URLSearchParams(location.search);
        const urlIntake = (intakeParams.get('intake') || '').toLowerCase();
        const urlId = intakeParams.get('intake_id') || '';
        if ((urlIntake === 'drf' || urlIntake === 'dcn') && urlId) {
            const pending = JSON.parse(sessionStorage.getItem('dcs_office_intake_pending') || 'null');
            if (pending?.type === urlIntake && String(pending?.id) === String(urlId)) {
                const typeEl = document.getElementById('officeIntakeType');
                const idEl = document.getElementById('officeIntakeId');
                if (typeEl) typeEl.value = pending.type;
                if (idEl) idEl.value = String(pending.id);
            }
            sessionStorage.removeItem('dcs_office_intake_pending');
        }
    } catch (_) { /* ignore */ }
    showSavingDocumentOverlay();
    if (typeof clearSyllabiContextSelectionStorage === 'function') {
        clearSyllabiContextSelectionStorage();
    }
    const form = document.getElementById("masterForm");
    if (form && typeof sanitizeFormFields === 'function') sanitizeFormFields(form);
    form.submit();
};

/**
 * Displays the saving document overlay overlay or dialog.
 */
function showSavingDocumentOverlay() {
    const modal = document.getElementById('confirmModal');
    const banner = document.getElementById('regReviewSavingBanner');
    const confirmBtn = document.getElementById('btnConfirmSaveModal');
    const isUpdate = !!document.getElementById('btnUpdateDocument');
    const label = isUpdate ? 'Updating document…' : 'Saving document…';

    if (modal?.classList.contains('is-open')) {
        modal.classList.add('is-saving');
        if (banner) {
            const text = banner.querySelector('span');
            if (text) text.textContent = label + ' Please wait.';
            banner.hidden = false;
        }
        modal.querySelectorAll('.reg-modal-close, .reg-modal-footer .reg-btn-cancel').forEach((el) => {
            el.disabled = true;
            el.setAttribute('aria-disabled', 'true');
        });
        if (confirmBtn) {
            confirmBtn.disabled = true;
            confirmBtn.setAttribute('aria-disabled', 'true');
            confirmBtn.innerHTML = '<i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i> '
                + (isUpdate ? 'Updating…' : 'Saving…');
        }
        return;
    }

    let overlay = document.getElementById('regSavingOverlay');
    if (!overlay) {
        overlay = document.createElement('div');
        overlay.id = 'regSavingOverlay';
        overlay.className = 'reg-saving-overlay';
        overlay.setAttribute('role', 'status');
        overlay.setAttribute('aria-live', 'polite');
        overlay.innerHTML = `
            <div class="reg-saving-card">
                <i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
                <div>
                    <strong></strong>
                    <p>Please wait while your document is being written.</p>
                </div>
            </div>
        `;
        document.body.appendChild(overlay);
    }
    const title = overlay.querySelector('strong');
    if (title) title.textContent = label;
    overlay.classList.add('is-visible');
    if (confirmBtn) {
        confirmBtn.disabled = true;
        confirmBtn.setAttribute('aria-disabled', 'true');
    }
}

/**
 * Unlocks syllabi context for submit.
 */
function unlockSyllabiContextForSubmit() {
    ['syllabiCollege', 'syllabiProgram', 'syllabiSemester', 'syllabiCourseType', 'syllabiSchoolYear']
        .forEach((id) => {
            const el = document.getElementById(id);
            if (el) el.disabled = false;
        });
}

/**
 * Prepares draft submit defaults.
 */
function prepareDraftSubmitDefaults() {
    unlockSyllabiContextForSubmit();
    if (typeof persistSyllabiContextSelection === 'function') {
        persistSyllabiContextSelection();
    }
    const approvalChecked = document.querySelector('input[name="approval_status"]:checked');
    if (!approvalChecked) {
        const na = document.querySelector('input[name="approval_status"][value="not_applicable"]');
        if (na) na.checked = true;
    }
}

/**
 * Syllabis registration has progress.
 */
function syllabiRegistrationHasProgress() {
    if (!window.__isSyllabiMode) return false;
    const ids = ['syllabiDocTitle', 'syllabiCollege', 'syllabiProgram', 'syllabiSemester', 'syllabiCourseType', 'syllabiSchoolYear'];
    if (ids.some((id) => (document.getElementById(id)?.value || '').trim() !== '')) return true;
    return [...document.querySelectorAll('#syllabiTableBody .syllabi-merged-course, #syllabiTableBody .syllabi-merged-code')]
        .some((el) => (el.value || '').trim() !== '');
}

/**
 * Registrations has user progress.
 */
function registrationHasUserProgress() {
    const form = document.getElementById('masterForm');
    if (!form) return false;
    if (syllabiRegistrationHasProgress()) return true;

    // Real form content (masterlist / widgets) counts — shell selectors do not.
    if (typeof masterlistHasData === 'function' && masterlistHasData()) return true;

    if (window.__sourceWidgets) {
        for (const widget of Object.values(window.__sourceWidgets)) {
            if (Array.isArray(widget?.selected) && widget.selected.length > 0) {
                return true;
            }
        }
    }

    // Version / Document Type / Sub-Type / Approval alone are navigation setup, not "unsaved work".
    const ignoreIds = new Set([
        'versionType',
        'docType',
        'subType',
        'registrationMode',
        'revisedFromDocNo',
        'saveAsDraft',
        'officeIntakeType',
        'officeIntakeId',
        'draftLeaveTo',
        'confirmSaveAnyway',
    ]);
    const ignoreNames = new Set([
        'version_id',
        'doc_type_id',
        'sub_type_id',
        'registration_mode',
        'revised_from_doc_no',
        'save_as_draft',
        'office_intake_type',
        'office_intake_id',
        'draft_leave_to',
        'approval_status',
        '_token',
        'checklists[]',
    ]);

    const fields = form.querySelectorAll(
        'input:not([type="hidden"]):not([type="checkbox"]):not([type="radio"]), textarea, select'
    );
    for (const el of fields) {
        if (el.disabled || el.readOnly) continue;
        if (ignoreIds.has(el.id) || ignoreNames.has(el.name)) continue;
        if (el.type === 'file') {
            if (el.files && el.files.length) return true;
            continue;
        }
        const val = (el.value || '').trim();
        if (!val || val === '0') continue;
        return true;
    }
    return false;
}

/**
 * Regs draft can save.
 */
window.__regDraftCanSave = function () {
    if (typeof syncSyllabiToMasterlistFields === 'function') syncSyllabiToMasterlistFields();
    if (window.__isSyllabiMode && typeof maybeAutofillDocNo === 'function') maybeAutofillDocNo();
    if (window.__isSyllabiMode && window.syllabiContextTaken) return false;
    const version = document.getElementById('versionType')?.value;
    const docType = document.getElementById('docType')?.value;
    if (!version || !docType) return false;
    const draftErrors = [];
    validateMasterlistRequired(draftErrors, { requireScan: false, forDraft: true });
    return draftErrors.length === 0;
};

/**
 * Regs draft has progress.
 */
window.__regDraftHasProgress = function () {
    return registrationHasUserProgress();
};

/**
 * Regs draft should autosave on leave.
 */
window.__regDraftShouldAutosaveOnLeave = function () {
    return true; // create page
};

/**
 * Regs draft prepare submit.
 */
window.__regDraftPrepareSubmit = function () {
    prepareDraftSubmitDefaults();
};

/**
 * Regs draft show errors.
 *
 * @param {*} message
 */
window.__regDraftShowErrors = function (message) {
    const draftErrors = [];
    validateMasterlistRequired(draftErrors, { requireScan: false, forDraft: true });
    if (draftErrors.length > 0) {
        showValidationErrors(draftErrors);
        if (window.__regDraftHighlightErrors) return;
        if (typeof window.showDraftNoticeModal === 'function') {
            window.showDraftNoticeModal(draftErrors[0].message);
            return;
        }
        if (window.dcsShowToast) {
            window.dcsShowToast(draftErrors[0].message, 'error');
            return;
        }
    }
    if (window.__regDraftHighlightErrors) return;
    if (typeof window.showDraftNoticeModal === 'function') {
        window.showDraftNoticeModal(message || 'Unable to save draft.');
        return;
    }
    if (window.dcsShowToast) {
        window.dcsShowToast(message || 'Unable to save draft.', 'error');
        return;
    }
};

// ══════════════════════════════════════════════
// APPROVAL
// ══════════════════════════════════════════════
window.handleApprovalToggle = function (applicable) {
    const approval = document.getElementById("section-approval");
    if (approval) approval.style.display = applicable ? "block" : "none";
};

/**
 * Applies deadline not applicable state.
 */
function applyDeadlineNotApplicableState() {
    const deadline = document.getElementById('deadlineOfSubmission');
    const na = document.getElementById('deadlineNotApplicable');
    if (!deadline || !na) return;
    if (na.checked) {
        deadline.value = '';
        deadline.disabled = true;
    } else {
        deadline.disabled = false;
    }
}

/**
 * Wires deadline not applicable.
 */
function wireDeadlineNotApplicable() {
    const na = document.getElementById('deadlineNotApplicable');
    if (!na || na.dataset.bound === '1') return;
    na.dataset.bound = '1';
    na.addEventListener('change', applyDeadlineNotApplicableState);
    applyDeadlineNotApplicableState();
}

/**
 * Wires approval deadline sync.
 */
function wireApprovalDeadlineSync() {
    const approval = document.getElementById('approvalDate');
    const deadline = document.getElementById('deadlineOfSubmission');
    const na = document.getElementById('deadlineNotApplicable');
    if (!approval || !deadline) return;
    let syncing = false;
    approval.addEventListener('change', () => {
        if (syncing || na?.checked) return;
        syncing = true;
        deadline.value = approval.value;
        syncing = false;
    });
    deadline.addEventListener('change', () => {
        if (syncing || na?.checked) return;
        syncing = true;
        approval.value = deadline.value;
        syncing = false;
    });
}

/**
 * DRR left side = scanned copy of the highest family rev strictly below the new Rev No.
 * e.g. entering Rev 5 with family 1–4,7 → compare against Rev 4 (not Latest 7).
 */
function resolveRevisedComparePrevious() {
    const scans = Array.isArray(window.__revisedFamilyScans) ? window.__revisedFamilyScans : [];
    const revRaw = document.getElementById('masterlistRevisionNo')?.value;
    const newRev = revRaw === '' || revRaw === null || revRaw === undefined
        ? null
        : Number(revRaw);

    window.__revisedComparePreviousUrl = null;
    window.__revisedComparePreviousRev = null;

    if (newRev === null || Number.isNaN(newRev) || scans.length === 0) {
        refreshCompareRevisionButton();
        return;
    }

    let best = null;
    for (const row of scans) {
        const r = Number(row?.revise_no);
        if (Number.isNaN(r) || r >= newRev) continue;
        if (!row?.scanned_copy_url) continue;
        if (!best || r > Number(best.revise_no)) {
            best = row;
        }
    }

    if (best) {
        window.__revisedComparePreviousUrl = best.scanned_copy_url;
        window.__revisedComparePreviousRev = Number(best.revise_no);
    }

    refreshCompareRevisionButton();
}

/**
 * Renders and synchronizes compare revision button in the DOM.
 */
function refreshCompareRevisionButton() {
    const upload = document.getElementById('uploadScannedCopy');
    const wrap = document.getElementById('compareRevisionWrap');
    if (!wrap) return;
    const show = isRevisedMode()
        && (upload?.files?.length > 0)
        && !!window.__revisedComparePreviousUrl;
    wrap.style.display = show ? 'block' : 'none';
}

/**
 * Wires compare revision button.
 */
function wireCompareRevisionButton() {
    const upload = document.getElementById('uploadScannedCopy');
    const wrap = document.getElementById('compareRevisionWrap');
    const btn = document.getElementById('btnCompareRevision');
    if (!upload || !wrap || !btn) return;

    btn.addEventListener('click', (e) => {
        e.preventDefault();
        resolveRevisedComparePrevious();
        openCompareRevisionModal();
    });
    upload.addEventListener('change', () => {
        resolveRevisedComparePrevious();
    });
    document.getElementById('masterlistDocNo')?.addEventListener('input', refreshCompareRevisionButton);
    document.getElementById('masterlistRevisionNo')?.addEventListener('input', resolveRevisedComparePrevious);
    document.getElementById('masterlistRevisionNo')?.addEventListener('change', resolveRevisedComparePrevious);
    refreshCompareRevisionButton();
}

/**
 * Enables approval.
 */
function enableApproval() {
    document.querySelectorAll('input[name="approval_status"]').forEach(r => r.disabled = false);
    // After checklist unlock, re-sync Approval Details from the linked previous document
    if (isRevisedMode() && window.__revisedApprovalContext) {
        applyRevisedApprovalFromPrevious(window.__revisedApprovalContext);
    }
}

/**
 * Disables approval.
 */
function disableApproval() {
    document.querySelectorAll('input[name="approval_status"]').forEach(r => {
        r.disabled = true;
        r.checked = r.value === "not_applicable";
    });
    const approval = document.getElementById("section-approval");
    if (approval) approval.style.display = "none";
    const toggleBar = document.getElementById("section-approval-toggle");
    if (toggleBar) toggleBar.style.display = "none";
}

// ══════════════════════════════════════════════
// REVISION TABLE
// ══════════════════════════════════════════════
function revisionRowCellsHTML() {
    return `
        <td>
            <input type="hidden" name="documentNo[]" value="">
            <input type="hidden" name="revisionScannedPath[]" value="">
            <span class="reg-rev-docno-wrap">
                <span class="reg-rev-docno-chip">—</span>
            </span>
        </td>
        <td>
            <input type="hidden" name="documentTitle[]" value="">
            <span class="reg-rev-title-text">—</span>
        </td>
        <td style="white-space:nowrap;">
            <input type="hidden" name="effectiveDate[]" value="">
            <span class="reg-rev-eff-text">—</span>
        </td>
        <td style="text-align:center;">
            <input type="hidden" name="revisionNo[]" value="">
            <span class="reg-rev-no-pill">—</span>
        </td>
        <td style="text-align:center;">
            <span class="reg-rev-status is-latest">Latest</span>
        </td>
        <td class="reg-rev-scan-cell" style="text-align:center;color:#475569;">—</td>
        <td class="reg-rev-purpose-cell">
            <input type="hidden" name="revisionPurpose[]" value="">
            <span class="reg-rev-purpose-text">—</span>
        </td>
        <td><button type="button" class="reg-row-del" onclick="removeRevisionRow(this)" title="Remove document"><i class="fa-solid fa-trash-can"></i></button></td>
    `;
}

/**
 * Adds revision row.
 */
window.addRevisionRow = function () {
    const tbody = document.getElementById("revisionTableBody");
    if (!tbody) return;
    createEditableRevisionRow(tbody);
};

// ══════════════════════════════════════════════
// SYLLABI — AUTO-GENERATED DOCUMENT TITLE
// ══════════════════════════════════════════════
let syllabiTitleManuallyEdited = false;

/**
 * Formats, parses, or sanitizes school year text.
 *
 * @param {*} text
 */
function formatSchoolYearText(text) {
    if (!text) return '';
    const m = text.match(/^(\d{4})\s*-\s*(\d{4})$/);
    if (m) return 'S/Y ' + m[1] + ' – ' + m[2];
    return /^s\/y/i.test(text) ? text : 'S/Y ' + text;
}

/**
 * Syllabis course type title phrase.
 *
 * @param {*} raw
 */
function syllabiCourseTypeTitlePhrase(raw) {
    const v = String(raw || '').trim();
    if (v === 'PE Courses') return 'P.E Courses';
    if (v === 'GE Courses') return 'GE Courses';
    if (v === 'NSTP') return 'NSTP';
    if (v === 'Major') return 'Major Courses';
    return v;
}

/**
 * Renders and synchronizes syllabi title in the DOM.
 */
function getSyllabiForCollegeTitlePhrase() {
    // "for …" uses college(s) from College / Program selections, not the first College field.
    const names = [];
    const seen = new Set();
    (window.__syllabiSelectedPrograms || new Map()).forEach((p) => {
        const name = String(p.college_name || '').trim();
        if (!name) return;
        const key = name.toLowerCase();
        if (seen.has(key)) return;
        seen.add(key);
        names.push(name);
    });
    return names.join(', ');
}

function updateSyllabiTitle() {
    const titleInput = document.getElementById('syllabiDocTitle');
    if (!titleInput || syllabiTitleManuallyEdited) return;

    // Lead college = first College (syllabi source).
    // "for …" college = College / Program selection(s).
    const college  = getSelectText('syllabiCollege');
    const forCollege = getSyllabiForCollegeTitlePhrase();
    const semester = getSelectText('syllabiSemester');
    const schoolYr = getSelectText('syllabiSchoolYear');
    const rawType = document.getElementById('syllabiCourseType')?.value || '';
    const courseType = syllabiCourseTypeTitlePhrase(rawType);
    const label    = window.__syllabiModeLabel || 'Syllabi';

    if (!college || !forCollege || !semester || !schoolYr || !courseType) {
        titleInput.value = '';
        syncSyllabiToMasterlistFields();
        return;
    }

    titleInput.value = college + ' ' + label + ' in ' + courseType + ' for ' + forCollege + ', ' + semester + ', ' + formatSchoolYearText(schoolYr);
    syncSyllabiToMasterlistFields();
}

/** Keep masterlist title in sync when in syllabi / TOS-Rubrics mode.
 *  Doc No / Effectivity / Deadline live only on Masterlist now. */
function syncSyllabiToMasterlistFields() {
    if (!window.__isSyllabiMode) return;

    const titleInput = document.getElementById('syllabiDocTitle');
    const mlTitle = document.getElementById('masterlistDocTitle');
    if (titleInput && mlTitle) mlTitle.value = titleInput.value;
}

/**
 * Wires syllabi masterlist sync.
 */
function wireSyllabiMasterlistSync() {
    const titleInput = document.getElementById('syllabiDocTitle');
    if (titleInput) {
        titleInput.addEventListener('input', () => {
            if (window.__isSyllabiMode) syncSyllabiToMasterlistFields();
        });
    }
}

// ══════════════════════════════════════════════
// SYLLABI CONTEXT DROPDOWNS
// ══════════════════════════════════════════════
async function loadSyllabiContextDropdowns() {
    try {
        const catalog = window.__registerCatalog || {};
        const colleges = catalog.colleges || [];
        const semesters = catalog.semesters || [];
        const schoolYears = catalog.schoolYears || [];

        const collegeSel = document.getElementById("syllabiCollege");
        const semSel = document.getElementById("syllabiSemester");
        const sySel = document.getElementById("syllabiSchoolYear");

        if (collegeSel && collegeSel.options.length <= 1) {
            colleges.forEach(c => collegeSel.add(new Option(c.college_name, c.college_id)));
        }
        if (semSel && semSel.options.length <= 1) {
            semesters.forEach(s => semSel.add(new Option(s.semester_name, s.semester_id)));
        }
        if (sySel && sySel.options.length <= 1) {
            schoolYears.forEach(y => sySel.add(new Option(y.school_year, y.school_year_id)));
        }
    } catch (err) {
        console.error("Failed to load syllabi context dropdowns:", err);
    }
}

const SYLLABI_YEAR_LEVELS = @json(\App\Helpers\CourseTypeRules::allYearLevels());
const SYLLABI_SERVICING_COLLEGE_MAP = @json(\App\Services\DcsGovernanceService::courseTypeServicingMap());
const SYLLABI_SELF_CONTAINED_COLLEGES = @json(\App\Services\DcsGovernanceService::selfContainedCollegeIds());

/**
 * Years level sort index.
 *
 * @param {*} year
 */
function yearLevelSortIndex(year) {
    const i = SYLLABI_YEAR_LEVELS.indexOf(year);
    return i === -1 ? 99 : i;
}

/**
 * Syllabis year level options html.
 *
 * @param {*} selected
 */
function syllabiYearLevelOptionsHtml(selected) {
    const sel = String(selected || '');
    const courseType = document.getElementById('syllabiCourseType')?.value || '';
    const fromCatalog = yearLevelsFromCourses(catalogCoursesForContext());
    const capped = allowedYearLevelsForCourseType(courseType);
    const levels = [...new Set([...fromCatalog.filter((y) => capped.includes(y)), ...capped.filter((y) => fromCatalog.includes(y) || fromCatalog.length === 0)])]
        .filter((y) => capped.includes(y))
        .sort((a, b) => yearLevelSortIndex(a) - yearLevelSortIndex(b));
    const opts = levels.length ? levels : capped;
    return '<option value="" disabled' + (sel === '' ? ' selected' : '') + '>Year</option>' + opts.map((y) =>
        `<option value="${y}"${y === sel ? ' selected' : ''}>${y}</option>`
    ).join('');
}

function allowedYearLevelsForCourseType(type) {
    if (type === 'PE Courses') return SYLLABI_YEAR_LEVELS.filter((y) => ['1st Year', '2nd Year'].includes(y));
    if (type === 'NSTP') return SYLLABI_YEAR_LEVELS.filter((y) => y === '1st Year');
    return [...SYLLABI_YEAR_LEVELS];
}

function isInstitutionalSyllabiCourseType(type) {
    return false;
}

/** @type {Map<string, {program_id: string, program_name: string, program_code: string, college_id: string, college_name: string}>} */
window.__syllabiSelectedPrograms = window.__syllabiSelectedPrograms || new Map();
window.__syllabiCpActiveCollegeId = window.__syllabiCpActiveCollegeId || '';

function getSelectedSyllabiProgramIds() {
    return [...(window.__syllabiSelectedPrograms || new Map()).keys()];
}

function syncSyllabiProgramIdsHiddens() {
    const host = document.getElementById('syllabiProgramIdsHiddens');
    if (!host) return;
    const ids = getSelectedSyllabiProgramIds();
    host.innerHTML = ids.map((id) =>
        `<input type="hidden" name="program_ids[]" value="${escapeHtml(id)}">`
    ).join('');
}

function syncSyllabiProgramIdMirror() {
    const programSel = document.getElementById('syllabiProgram');
    if (!programSel) return;
    const ids = getSelectedSyllabiProgramIds();
    const first = ids[0] || '';
    const meta = first ? window.__syllabiSelectedPrograms.get(first) : null;
    const collegeId = meta?.college_id || document.getElementById('syllabiCollege')?.value || '';
    if (first && ![...programSel.options].some((o) => String(o.value) === String(first))) {
        fillSyllabiProgramsForCollege(collegeId, first);
    }
    programSel.value = first;
}

function getSyllabiProgramsTitlePhrase() {
    return getSelectedSyllabiProgramIds().map((id) => {
        const p = window.__syllabiSelectedPrograms.get(id);
        if (!p) return '';
        return String(p.program_name || '') + (p.program_code ? ` (${p.program_code})` : '');
    }).filter(Boolean).join(', ');
}

function catalogCollegesList() {
    return ((window.__registerCatalog || {}).colleges || []).slice();
}

function catalogProgramsForCollege(collegeId) {
    return ((window.__registerCatalog || {}).programsByCollege || {})[String(collegeId)] || [];
}

function collegeNameById(collegeId) {
    const hit = catalogCollegesList().find((c) => String(c.college_id) === String(collegeId));
    return hit ? String(hit.college_name || '') : '';
}

function setSyllabiCpOpen(open) {
    const panel = document.getElementById('syllabiCpPanel');
    const trigger = document.getElementById('syllabiCpTrigger');
    if (!panel || !trigger) return;
    panel.hidden = !open;
    trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
    trigger.classList.toggle('is-open', open);
}

/** Prefer the college of current program selections when opening the picker. */
function syllabiCpPreferredCollegeId() {
    return getSyllabiSelectedProgramCollegeId()
        || window.__syllabiCpActiveCollegeId
        || document.getElementById('syllabiCollege')?.value
        || '';
}

function setSyllabiCpTriggerEnabled(enabled) {
    const trigger = document.getElementById('syllabiCpTrigger');
    if (!trigger || window.__officeIntakeSyllabiLocked) return;
    if (enabled) {
        trigger.disabled = false;
        trigger.removeAttribute('disabled');
        trigger.classList.remove('reg-field-locked');
    } else {
        trigger.disabled = true;
        setSyllabiCpOpen(false);
    }
}

function updateSyllabiCpTriggerLabel() {
    const labelEl = document.getElementById('syllabiCpTriggerLabel');
    const selectedWrap = document.getElementById('syllabiCpSelected');
    if (!labelEl) return;
    const selected = [...(window.__syllabiSelectedPrograms || new Map()).values()];
    // Chips stay hidden — unselect only via checkboxes inside the dropdown.
    if (selectedWrap) {
        selectedWrap.hidden = true;
        selectedWrap.innerHTML = '';
    }
    if (!selected.length) {
        labelEl.textContent = 'Select college / program';
        labelEl.title = '';
        return;
    }
    const text = selected.length === 1
        ? `${selected[0].college_name || 'College'} — ${selected[0].program_name || 'Program'}`
        : selected.map((p) => (String(p.program_code || '').trim() || String(p.program_name || '').trim() || 'Program')).join(', ');
    labelEl.textContent = text;
    labelEl.title = selected.map((p) => `${p.college_name || 'College'} — ${p.program_name || 'Program'}`).join(', ');
}

function renderSyllabiCpPrograms(collegeId) {
    const host = document.getElementById('syllabiCpPrograms');
    if (!host) return;
    window.__syllabiCpActiveCollegeId = String(collegeId || '');
    const programs = catalogProgramsForCollege(collegeId);
    const collegeName = collegeNameById(collegeId);
    if (!collegeId) {
        host.innerHTML = '<div class="reg-cp-programs-empty">Hover or click a college</div>';
        return;
    }
    const lockedCollegeId = getSyllabiSelectedProgramCollegeId();
    const lockedOut = !!(lockedCollegeId && String(collegeId) !== String(lockedCollegeId));
    const lockedName = lockedOut
        ? ([...window.__syllabiSelectedPrograms.values()].find((p) => String(p.college_id) === lockedCollegeId)?.college_name
            || collegeNameById(lockedCollegeId)
            || 'another college')
        : '';

    const allSelected = programs.length > 0
        && programs.every((p) => window.__syllabiSelectedPrograms.has(String(p.program_id)));
    const actionsHtml = programs.length
        ? `<span class="reg-cp-head-actions"><button type="button" data-cp-act="${allSelected ? 'clear' : 'all'}"${!allSelected && lockedOut ? ' disabled' : ''}>${allSelected ? 'Clear' : 'All'}</button></span>`
        : '';
    const note = lockedOut
        ? `<div class="reg-cp-lock-warn" role="alert"><span><i class="fa-solid fa-circle-exclamation" aria-hidden="true"></i> Programs are already selected from ${escapeHtml(lockedName)}. Uncheck them first to pick from ${escapeHtml(collegeName || 'this college')}.</span><button type="button" class="reg-cp-lock-clear-btn" data-cp-act="clear-locked">Clear selected</button></div>`
        : '';

    if (!programs.length) {
        host.innerHTML = `<div class="reg-cp-programs-heading"><span>${escapeHtml(collegeName || 'Programs')}</span></div>${note}<div class="reg-cp-programs-empty">No programs for this college</div>`;
    } else {
        host.innerHTML = `<div class="reg-cp-programs-heading"><span>${escapeHtml(collegeName || 'Programs')}</span>${actionsHtml}</div>${note}` + programs.map((p) => {
            const id = String(p.program_id);
            const isChecked = window.__syllabiSelectedPrograms.has(id);
            const checked = isChecked ? 'checked' : '';
            const label = String(p.program_name || '') + (p.program_code ? ` (${p.program_code})` : '');
            return `<label class="reg-cp-program${isChecked ? ' is-checked' : ''}${lockedOut ? ' is-locked-out' : ''}">
                <input type="checkbox" value="${escapeHtml(id)}" data-college-id="${escapeHtml(String(collegeId))}" data-college-name="${escapeHtml(collegeName)}" data-program-name="${escapeHtml(p.program_name || '')}" data-program-code="${escapeHtml(p.program_code || '')}" ${checked}>
                <span>${escapeHtml(label)}</span>
            </label>`;
        }).join('');
    }

    const allBtn = host.querySelector('button[data-cp-act="all"]');
    if (allBtn) {
        allBtn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            if (lockedOut) {
                syllabiNotifyOneCollegeOnly(lockedName);
                return;
            }
            programs.forEach((p) => {
                const id = String(p.program_id);
                window.__syllabiSelectedPrograms.set(id, {
                    program_id: id,
                    program_name: p.program_name || '',
                    program_code: p.program_code || '',
                    college_id: String(collegeId),
                    college_name: collegeName || collegeNameById(collegeId),
                });
            });
            onSyllabiProgramToggle();
        });
    }

    const clearBtn = host.querySelector('button[data-cp-act="clear"]');
    if (clearBtn) {
        clearBtn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            programs.forEach((p) => {
                window.__syllabiSelectedPrograms.delete(String(p.program_id));
            });
            onSyllabiProgramToggle();
        });
    }

    const clearLockedBtn = host.querySelector('button[data-cp-act="clear-locked"]');
    if (clearLockedBtn) {
        clearLockedBtn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            window.__syllabiSelectedPrograms.clear();
            onSyllabiProgramToggle();
        });
    }

    host.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
        cb.addEventListener('change', () => {
            toggleSyllabiProgramSelection(cb.value, cb.checked, {
                program_id: cb.value,
                program_name: cb.dataset.programName || '',
                program_code: cb.dataset.programCode || '',
                college_id: cb.dataset.collegeId || '',
                college_name: cb.dataset.collegeName || '',
            });
        });
    });
}

function renderSyllabiCpColleges(preferCollegeId = '') {
    const host = document.getElementById('syllabiCpColleges');
    if (!host) return;
    const allColleges = catalogCollegesList();
    const courseType = String(document.getElementById('syllabiCourseType')?.value || '').trim();
    const selectedCollegeId = String(document.getElementById('syllabiCollege')?.value || '').trim();
    const colleges = (courseType === 'Major' && selectedCollegeId)
        ? allColleges.filter((c) => String(c.college_id) === selectedCollegeId)
        : allColleges;
    if (!colleges.length) {
        host.innerHTML = '<div class="reg-cp-programs-empty">No colleges found</div>';
        return;
    }
    const active = (courseType === 'Major' && selectedCollegeId)
        ? selectedCollegeId
        : String(preferCollegeId || window.__syllabiCpActiveCollegeId || selectedCollegeId || colleges[0].college_id || '');
    host.innerHTML = colleges.map((c) => {
        const id = String(c.college_id);
        const colProgs = catalogProgramsForCollege(id);
        const count = colProgs.length;
        const selectedInCol = colProgs.filter((p) => window.__syllabiSelectedPrograms.has(String(p.program_id))).length;
        const isActive = id === String(active) ? ' is-active' : '';
        const hasPicked = selectedInCol > 0 ? ' has-picked' : '';
        const countLabel = selectedInCol > 0 ? `${selectedInCol}/${count}` : String(count);
        return `<button type="button" class="reg-cp-college${isActive}${hasPicked}" data-college-id="${escapeHtml(id)}">
            <span>${escapeHtml(c.college_name || ('College #' + id))}</span>
            <span class="reg-cp-college-count">${escapeHtml(countLabel)}</span>
            <i class="fa-solid fa-chevron-right" aria-hidden="true"></i>
        </button>`;
    }).join('');

    host.querySelectorAll('.reg-cp-college').forEach((btn) => {
        const id = btn.getAttribute('data-college-id');
        const activate = () => {
            host.querySelectorAll('.reg-cp-college').forEach((b) => b.classList.remove('is-active'));
            btn.classList.add('is-active');
            renderSyllabiCpPrograms(id);
        };
        btn.addEventListener('mouseenter', activate);
        btn.addEventListener('focus', activate);
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            activate();
        });
    });

    if (active) renderSyllabiCpPrograms(active);
    else {
        const programsHost = document.getElementById('syllabiCpPrograms');
        if (programsHost) programsHost.innerHTML = '<div class="reg-cp-programs-empty">Hover or click a college</div>';
    }
}

function getSyllabiSelectedProgramCollegeId() {
    for (const p of (window.__syllabiSelectedPrograms || new Map()).values()) {
        const cid = String(p.college_id || '').trim();
        if (cid) return cid;
    }
    return '';
}

function syllabiNotifyOneCollegeOnly(collegeName) {
    const msg = collegeName
        ? `Programs can only be selected from one college. Uncheck programs from ${collegeName} first.`
        : 'Programs can only be selected from one college.';
    if (typeof window.dcsShowToast === 'function') {
        window.dcsShowToast(msg, 'error', 'College / Program');
    } else if (typeof showToast === 'function') {
        showToast(msg, 'error');
    }
}

function toggleSyllabiProgramSelection(programId, selected, meta = null) {
    const id = String(programId || '');
    if (!id) return;
    if (!selected) {
        window.__syllabiSelectedPrograms.delete(id);
        onSyllabiProgramToggle();
        return;
    }

    const info = meta || window.__syllabiSelectedPrograms.get(id);
    if (!info) return;

    const nextCollegeId = String(info.college_id || '').trim();
    const lockedCollegeId = getSyllabiSelectedProgramCollegeId();
    if (lockedCollegeId && nextCollegeId && lockedCollegeId !== nextCollegeId) {
        const lockedName = [...window.__syllabiSelectedPrograms.values()]
            .find((p) => String(p.college_id) === lockedCollegeId)?.college_name
            || collegeNameById(lockedCollegeId)
            || 'another college';
        syllabiNotifyOneCollegeOnly(lockedName);
        // Keep checkbox unchecked in the open panel.
        const host = document.getElementById('syllabiCpPrograms');
        host?.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
            if (String(cb.value) === id) cb.checked = false;
        });
        return;
    }

    window.__syllabiSelectedPrograms.set(id, {
        program_id: id,
        program_name: info.program_name || '',
        program_code: info.program_code || '',
        college_id: nextCollegeId,
        college_name: info.college_name || collegeNameById(info.college_id),
    });
    onSyllabiProgramToggle();
}

function refreshSyllabiProgramPicker(collegeId, selectedIds = null) {
    if (Array.isArray(selectedIds)) {
        const next = new Map();
        let keepCollegeId = '';
        selectedIds.map(String).filter(Boolean).forEach((id) => {
            let meta = window.__syllabiSelectedPrograms.get(id) || null;
            if (!meta) {
                const colleges = catalogCollegesList();
                for (const c of colleges) {
                    const hit = catalogProgramsForCollege(c.college_id).find((p) => String(p.program_id) === id);
                    if (hit) {
                        meta = {
                            program_id: id,
                            program_name: hit.program_name || '',
                            program_code: hit.program_code || '',
                            college_id: String(c.college_id),
                            college_name: c.college_name || '',
                        };
                        break;
                    }
                }
            }
            if (!meta) return;
            const cid = String(meta.college_id || '');
            if (!keepCollegeId && cid) keepCollegeId = cid;
            if (keepCollegeId && cid && cid !== keepCollegeId) return; // one college only
            next.set(id, meta);
        });
        window.__syllabiSelectedPrograms = next;
    } else if (collegeId) {
        // Keep selections that still exist; drop orphans after college catalog refresh.
        const keep = new Map();
        let keepCollegeId = '';
        window.__syllabiSelectedPrograms.forEach((meta, id) => {
            const stillThere = catalogProgramsForCollege(meta.college_id || collegeId)
                .some((p) => String(p.program_id) === id);
            if (!stillThere) return;
            const cid = String(meta.college_id || '');
            if (!keepCollegeId && cid) keepCollegeId = cid;
            if (keepCollegeId && cid && cid !== keepCollegeId) return;
            keep.set(id, meta);
        });
        window.__syllabiSelectedPrograms = keep;
    }

    setSyllabiCpTriggerEnabled(syllabiCollegeProgramReady());

    renderSyllabiCpColleges(collegeId || syllabiCpPreferredCollegeId());
    updateSyllabiCpTriggerLabel();
    syncSyllabiProgramIdsHiddens();
    syncSyllabiProgramIdMirror();
    wireSyllabiCpPickerOnce();
}

function wireSyllabiCpPickerOnce() {
    const trigger = document.getElementById('syllabiCpTrigger');
    const picker = document.getElementById('syllabiCollegeProgramPicker');
    if (!trigger || !picker || trigger.dataset.bound === '1') return;
    trigger.dataset.bound = '1';
    trigger.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        if (trigger.disabled || !syllabiCollegeProgramReady()) return;
        const panel = document.getElementById('syllabiCpPanel');
        const willOpen = !!(panel && panel.hidden);
        if (willOpen) {
            // Open on the college of already-selected programs so user can uncheck/add.
            renderSyllabiCpColleges(syllabiCpPreferredCollegeId());
        }
        setSyllabiCpOpen(willOpen);
    });
    document.addEventListener('click', (e) => {
        if (!picker.contains(e.target)) setSyllabiCpOpen(false);
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') setSyllabiCpOpen(false);
    });
}

function syllabiRowHasUserEntry(firstRow) {
    if (!firstRow) return false;
    const avail = firstRow.querySelector('.syllabi-merged-availability');
    if (avail && avail.checked) return true;
    const copies = Number(firstRow.querySelector('.syllabi-merged-copies')?.value || 1);
    if (copies > 1) return true;
    const groupId = firstRow.dataset.group;
    const rows = groupId
        ? [...document.querySelectorAll(`#syllabiTableBody tr[data-group="${groupId}"]`)]
        : [firstRow];
    return rows.some((tr) => {
        const fac = (tr.querySelector('input[name="syllabiFaculty[]"]')?.value || '').trim();
        const pages = Number(tr.querySelector('input[name="syllabiNoPages[]"]')?.value || 0);
        const dateRec = (tr.querySelector('input[name="syllabiDateReceived[]"]')?.value || '').trim();
        const timeRec = (tr.querySelector('input[name="syllabiTimeReceived[]"]')?.value || '').trim();
        const drfAvail = !!tr.querySelector('.syllabi-drf-availability')?.checked;
        const drfNo = (tr.querySelector('input[name="syllabiDrfNo[]"]')?.value || '').trim();
        const drfDate = (tr.querySelector('input[name="syllabiDrfDate[]"]')?.value || '').trim();
        const drfRecv = (tr.querySelector('input[name="syllabiDrfReceived[]"]')?.value || '').trim();
        const scan = (tr.querySelector('input[name="syllabiExistingScannedDrf[]"]')?.value || '').trim();
        return !!(fac || pages > 0 || dateRec || timeRec || drfAvail || drfNo || drfDate || drfRecv || scan);
    });
}

function pruneUnselectedProgramSyllabiRows() {
    const tbody = document.getElementById('syllabiTableBody');
    if (!tbody) return;
    const selectedSet = new Set(getSelectedSyllabiProgramIds().map(String));
    [...tbody.querySelectorAll('tr[data-is-first="true"]')].forEach((row) => {
        const pid = String(row.dataset.programId || '').trim();
        if (!pid || selectedSet.has(pid)) return;
        if (syllabiRowHasUserEntry(row)) return;
        const groupId = row.dataset.group;
        if (groupId && typeof window.removeSyllabiGroup === 'function') {
            document.querySelectorAll(`#syllabiTableBody tr[data-group="${groupId}"]`).forEach((r) => {
                if (typeof removeSyllabiFacultyPicker === 'function') removeSyllabiFacultyPicker(r.dataset.uid);
                r.remove();
            });
        } else {
            row.remove();
        }
    });
}

let __syllabiProgramToggleRaf = 0;
let __syllabiProgramToggleTimer = 0;

function onSyllabiProgramToggle() {
    // 1. Instant UI paint (picker checkboxes, college pill count, trigger label, hidden inputs)
    syncSyllabiProgramIdsHiddens();
    syncSyllabiProgramIdMirror();
    updateSyllabiCpTriggerLabel();
    setSyllabiCpTriggerEnabled(syllabiCollegeProgramReady());
    if (window.__syllabiCpActiveCollegeId) {
        renderSyllabiCpColleges(window.__syllabiCpActiveCollegeId);
    }

    // 2. Defer heavy downstream table/faculty/context sync until after the paint frame
    if (__syllabiProgramToggleRaf) cancelAnimationFrame(__syllabiProgramToggleRaf);
    if (__syllabiProgramToggleTimer) clearTimeout(__syllabiProgramToggleTimer);
    __syllabiProgramToggleRaf = requestAnimationFrame(() => {
        __syllabiProgramToggleRaf = 0;
        __syllabiProgramToggleTimer = setTimeout(() => {
            __syllabiProgramToggleTimer = 0;
            const semSel = document.getElementById('syllabiSemester');
            const hasPrograms = getSelectedSyllabiProgramIds().length > 0;
            if (semSel && !window.__officeIntakeSyllabiLocked) {
                semSel.disabled = !hasPrograms;
                if (!hasPrograms) semSel.value = '';
            }
            syncSyllabiContextCascade();
            refreshSyllabiYearLevelDisplay(yearLevelsFromCourses(catalogCoursesForContext()));
            updateSyllabiTitle();
            persistSyllabiContextSelection();
            window.__facultiesCacheKey = null;
            reloadFacultiesForCollege();
            if (!hasPrograms) {
                clearSyllabiCourseRows();
                return;
            }
            pruneUnselectedProgramSyllabiRows();
            if (!window.__officeIntakeSyllabiLocked && typeof syllabiContextComplete === 'function' && syllabiContextComplete()) {
                const tbody = document.getElementById('syllabiTableBody');
                const hasExistingRows = !!(tbody && tbody.querySelector('tr[data-is-first="true"]'));
                if (!hasExistingRows && typeof autoPopulateSyllabiCourses === 'function') {
                    autoPopulateSyllabiCourses();
                } else if (typeof applySyllabiYearLevelFilterToTable === 'function') {
                    applySyllabiYearLevelFilterToTable();
                }
            }
        }, 0);
    });
}

function syllabiCollegeProgramReady() {
    const collegeId = document.getElementById('syllabiCollege')?.value || '';
    const courseType = document.getElementById('syllabiCourseType')?.value || '';
    return !!(collegeId && courseType) && catalogCollegesList().length > 0;
}

function syncSyllabiContextCascade() {
    const collegeSel = document.getElementById('syllabiCollege');
    const courseTypeSel = document.getElementById('syllabiCourseType');
    const semSel = document.getElementById('syllabiSemester');
    const sySel = document.getElementById('syllabiSchoolYear');
    const hasCollege = !!(collegeSel && collegeSel.value);
    const hasType = !!(courseTypeSel && courseTypeSel.value);
    const hasPrograms = getSelectedSyllabiProgramIds().length > 0;
    const hasSemester = !!(semSel && semSel.value);
    if (courseTypeSel && !window.__officeIntakeSyllabiLocked && !window.__recurSyllabiLocked) {
        courseTypeSel.disabled = !hasCollege;
        if (!courseTypeSel.disabled) courseTypeSel.removeAttribute('disabled');
    }
    if (!window.__officeIntakeSyllabiLocked) {
        // Stay enabled after selecting programs — never lock just because programs are chosen.
        const ready = syllabiCollegeProgramReady();
        setSyllabiCpTriggerEnabled(ready);
        const labelEl = document.getElementById('syllabiCpTriggerLabel');
        if (labelEl && !getSelectedSyllabiProgramIds().length) {
            if (!hasCollege) labelEl.textContent = 'Select college first';
            else if (!hasType) labelEl.textContent = 'Select course type first';
            else labelEl.textContent = 'Select college / program';
        }
    }
    if (semSel && !window.__officeIntakeSyllabiLocked && !window.__recurSyllabiLocked) {
        semSel.disabled = !hasPrograms;
        if (!semSel.disabled) semSel.removeAttribute('disabled');
    }
    if (sySel && !window.__officeIntakeSyllabiLocked && !window.__recurSyllabiLocked) {
        sySel.disabled = !hasSemester;
        if (!sySel.disabled) sySel.removeAttribute('disabled');
    }
}

const SYLLABI_CTX_STORAGE_KEY = 'dcs_reg_syllabi_ctx_v1';

const __isSyllabiPageReload = (() => {
    try {
        const nav = performance.getEntriesByType?.('navigation')?.[0];
        return nav ? nav.type === 'reload' : (performance.navigation?.type === 1);
    } catch (_) {
        return false;
    }
})();
const __hasDraftParamOnLoad = (() => {
    try {
        const qs = new URLSearchParams(window.location.search);
        return !!(qs.get('draft') || qs.get('draft_id'));
    } catch (_) {
        return false;
    }
})();

// Clear any stale Syllabi dropdown state on page load or refresh (unless resuming a draft)
// so Register Document always starts blank after refreshing.
if (!__hasDraftParamOnLoad) {
    try {
        sessionStorage.removeItem(SYLLABI_CTX_STORAGE_KEY);
    } catch (_) {
        // ignore
    }
}

function clearSyllabiContextSelectionStorage() {
    try {
        sessionStorage.removeItem(SYLLABI_CTX_STORAGE_KEY);
    } catch (_) {
        // ignore
    }
}

function persistSyllabiContextSelection() {
    if (window.__officeIntakeSyllabiLocked) return;
    try {
        const programs = [...(window.__syllabiSelectedPrograms || new Map()).values()];
        const payload = {
            college_id: document.getElementById('syllabiCollege')?.value || '',
            course_type: document.getElementById('syllabiCourseType')?.value || '',
            semester_id: document.getElementById('syllabiSemester')?.value || '',
            school_year_id: document.getElementById('syllabiSchoolYear')?.value || '',
            year_levels: typeof getSelectedSyllabiYearLevels === 'function' ? getSelectedSyllabiYearLevels() : [],
            programs,
            title: document.getElementById('syllabiDocTitle')?.value || '',
            title_manual: !!window.syllabiTitleManuallyEdited,
            sub_type_id: document.getElementById('subType')?.value || '',
        };
        sessionStorage.setItem(SYLLABI_CTX_STORAGE_KEY, JSON.stringify(payload));
    } catch (_) {
        // ignore quota / private mode
    }
}

async function restoreSyllabiContextSelection() {
    if (window.__officeIntakeSyllabiLocked || window.__officeIntakePrefill) return false;
    if (!__hasDraftParamOnLoad && !window.activeDraftId) return false;
    let raw = null;
    try {
        raw = sessionStorage.getItem(SYLLABI_CTX_STORAGE_KEY);
    } catch (_) {
        return false;
    }
    if (!raw) return false;
    let data = null;
    try {
        data = JSON.parse(raw);
    } catch (_) {
        return false;
    }
    if (!data || typeof data !== 'object') return false;

    const subType = document.getElementById('subType')?.value || '';
    if (data.sub_type_id && subType && String(data.sub_type_id) !== String(subType)) {
        return false;
    }

    if (typeof loadSyllabiContextDropdowns === 'function') {
        await loadSyllabiContextDropdowns();
    }

    const collegeSel = document.getElementById('syllabiCollege');
    const courseTypeSel = document.getElementById('syllabiCourseType');
    const semSel = document.getElementById('syllabiSemester');
    const sySel = document.getElementById('syllabiSchoolYear');
    const titleInput = document.getElementById('syllabiDocTitle');

    if (collegeSel && data.college_id) {
        collegeSel.disabled = false;
        collegeSel.value = String(data.college_id);
    }
    if (courseTypeSel && data.course_type) {
        courseTypeSel.disabled = !(collegeSel && collegeSel.value);
        courseTypeSel.value = String(data.course_type);
    }

    const programIds = Array.isArray(data.programs)
        ? data.programs.map((p) => String(p.program_id || '')).filter(Boolean)
        : [];
    if (Array.isArray(data.programs)) {
        window.__syllabiSelectedPrograms = new Map();
        let keepCollegeId = '';
        data.programs.forEach((p) => {
            const id = String(p.program_id || '');
            if (!id) return;
            const cid = String(p.college_id || '');
            if (!keepCollegeId && cid) keepCollegeId = cid;
            if (keepCollegeId && cid && cid !== keepCollegeId) return; // one college only
            window.__syllabiSelectedPrograms.set(id, {
                program_id: id,
                program_name: p.program_name || '',
                program_code: p.program_code || '',
                college_id: cid,
                college_name: p.college_name || '',
            });
        });
    }
    refreshSyllabiProgramPicker(collegeSel?.value || '', programIds);
    syncSyllabiContextCascade();

    if (semSel && data.semester_id && programIds.length) {
        semSel.disabled = false;
        semSel.value = String(data.semester_id);
    }
    if (sySel && data.school_year_id && semSel?.value) {
        sySel.disabled = false;
        sySel.value = String(data.school_year_id);
    }
    if (semSel && data.semester_id && programIds.length) {
        refreshSyllabiYearLevelDisplay(
            yearLevelsFromCourses(catalogCoursesForContext()),
            Array.isArray(data.year_levels) ? data.year_levels : null
        );
    }
    if (titleInput && data.title) {
        titleInput.value = String(data.title);
        if (data.title_manual) {
            syllabiTitleManuallyEdited = true;
        } else {
            syllabiTitleManuallyEdited = false;
            updateSyllabiTitle();
        }
    }
    syncSyllabiProgramIdsHiddens();
    syncSyllabiProgramIdMirror();
    updateSyllabiCpTriggerLabel();
    if (sySel?.value && typeof autoPopulateSyllabiCourses === 'function') {
        autoPopulateSyllabiCourses();
    }
    return true;
}

/**
 * Catalogs courses for context.
 */
function compareSyllabiCourseCode(a, b) {
    const ca = String(a || '');
    const cb = String(b || '');
    return ca.localeCompare(cb, undefined, { numeric: true, sensitivity: 'base' });
}

function catalogCoursesForContext() {
    const semesterId = document.getElementById('syllabiSemester')?.value;
    const courseType = document.getElementById('syllabiCourseType')?.value || '';
    const schoolYearId = (typeof syllabiContextFieldValue === 'function' ? syllabiContextFieldValue('syllabiSchoolYear') : '')
        || document.getElementById('syllabiSchoolYear')?.value
        || '';
    const programIds = getSelectedSyllabiProgramIds();
    if (!semesterId || !programIds.length) return [];
    const byKey = ((window.__registerCatalog || {}).coursesByProgramSemester || {});
    const merged = [];
    const seen = new Set();
    programIds.forEach((programId) => {
        const meta = (window.__syllabiSelectedPrograms || new Map()).get(String(programId)) || {};
        const list = byKey[programId + ':' + semesterId] || [];
        list.forEach((c) => {
            const dedupe = String(c.id || '') + '|' + String(c.course_name || '').toLowerCase() + '|' + String(programId);
            if (seen.has(dedupe)) return;
            seen.add(dedupe);
            if (courseType && String(c.course_type || '') !== courseType) return;
            // Curriculum-versioned courses apply across school years; legacy courses require a matching school_year_id.
            const courseCurrId = Number(c.curriculum_id || 0);
            const selectedCurrId = Number(document.getElementById('syllabiCurriculum')?.value || 0);
            const includePhased = !!document.getElementById('syllabiIncludePhasedOut')?.checked;
            if (courseCurrId > 0) {
                if (selectedCurrId > 0) {
                    if (courseCurrId !== selectedCurrId) return;
                } else if (!includePhased && String(c.curriculum_status || 'active') === 'phased_out') {
                    return;
                }
            } else {
                if (selectedCurrId > 0) return;
                const courseSy = Number(c.school_year_id || 0);
                if (courseSy <= 0) return;
                if (schoolYearId && String(courseSy) !== String(schoolYearId)) return;
            }
            merged.push({
                ...c,
                program_id: String(programId),
                program_name: meta.program_name || c.program_name || '',
                program_code: meta.program_code || c.program_code || '',
            });
        });
    });
    // Selection order → year level → course code (sequential), not course name.
    merged.sort((a, b) => {
        const ai = programIds.indexOf(String(a.program_id));
        const bi = programIds.indexOf(String(b.program_id));
        if (ai !== bi) return ai - bi;
        const yi = yearLevelSortIndex(String(a.year_level || '').trim()) - yearLevelSortIndex(String(b.year_level || '').trim());
        if (yi !== 0) return yi;
        const byCode = compareSyllabiCourseCode(a.course_code, b.course_code);
        if (byCode !== 0) return byCode;
        return String(a.course_name || '').localeCompare(String(b.course_name || ''), undefined, { sensitivity: 'base' });
    });
    return merged;
}

/**
 * Years levels from courses.
 *
 * @param {*} courses
 */
function yearLevelsFromCourses(courses) {
    const seen = new Set();
    (courses || []).forEach((c) => {
        const y = String(c.year_level || '').trim();
        if (y) seen.add(y);
    });
    return [...seen].sort((a, b) => yearLevelSortIndex(a) - yearLevelSortIndex(b));
}

/**
 * Collects syllabi year levels from rows.
 */
function collectSyllabiYearLevelsFromRows() {
    const years = new Set();
    document.querySelectorAll('#syllabiTableBody .syllabi-merged-year').forEach((sel) => {
        const y = (sel.value || '').trim();
        if (y) years.add(y);
    });
    return [...years].sort((a, b) => yearLevelSortIndex(a) - yearLevelSortIndex(b));
}

/**
 * Retrieves and returns selected syllabi year levels.
 */
function getSelectedSyllabiYearLevels() {
    return [...document.querySelectorAll('#syllabiYearLevelPicker input[type="checkbox"]:checked')]
        .map((cb) => String(cb.value || '').trim())
        .filter(Boolean)
        .sort((a, b) => yearLevelSortIndex(a) - yearLevelSortIndex(b));
}

/**
 * Renders and synchronizes syllabi year level hiddens in the DOM.
 */
function syncSyllabiYearLevelHiddens() {
    const host = document.getElementById('syllabiYearLevelHiddens');
    if (!host) return;
    const list = getSelectedSyllabiYearLevels();
    host.innerHTML = list.map((y) =>
        `<input type="hidden" name="year_levels[]" value="${escapeHtml(y)}">`
    ).join('');
}

/** @param {string[]} available @param {string[]|null} selected null = select all available */
function refreshSyllabiYearLevelDisplay(available, selected = null) {
    const picker = document.getElementById('syllabiYearLevelPicker');
    if (!picker) return;

    const years = Array.isArray(available) ? available.filter(Boolean) : [];
    if (!years.length) {
        picker.classList.add('is-empty');
        const type = document.getElementById('syllabiCourseType')?.value || '';
        const hasScope = getSelectedSyllabiProgramIds().length > 0;
        picker.innerHTML = hasScope
            && document.getElementById('syllabiSemester')?.value
            && type
            ? 'No year levels in Settings for the selected program(s) yet'
            : 'Select college, course type, program(s), and semester';
        syncSyllabiYearLevelHiddens();
        return;
    }

    const previous = getSelectedSyllabiYearLevels();
    let chosen;
    if (Array.isArray(selected)) {
        chosen = selected.filter((y) => years.includes(y));
        if (!chosen.length) chosen = years.slice();
    } else if (previous.length) {
        chosen = previous.filter((y) => years.includes(y));
        if (!chosen.length) chosen = years.slice();
    } else {
        chosen = years.slice();
    }
    const chosenSet = new Set(chosen);

    const lockYears = !!window.__officeIntakeSyllabiLocked;
    picker.classList.remove('is-empty');
    picker.classList.toggle('reg-field-locked', lockYears);
    picker.innerHTML = years.map((y) => `
        <label class="reg-syllabi-year-chip${lockYears ? ' is-locked' : ''}">
            <input type="checkbox" value="${escapeHtml(y)}" ${chosenSet.has(y) ? 'checked' : ''} ${lockYears ? 'disabled' : ''}>
            <span>${escapeHtml(y)}</span>
        </label>
    `).join('');

    picker.querySelectorAll('input[type="checkbox"]').forEach((cb) => {
        cb.addEventListener('change', onSyllabiYearLevelToggle);
    });
    syncSyllabiYearLevelHiddens();
}

/**
 * Handles syllabi year level toggle event or response.
 */
function onSyllabiYearLevelToggle() {
    if (window.__officeIntakeSyllabiLocked) return;
    syncSyllabiYearLevelHiddens();
    applySyllabiYearLevelFilterToTable();
    persistSyllabiContextSelection();
}

/**
 * Locks syllabi year from settings.
 *
 * @param {*} sel
 */
function lockSyllabiYearFromSettings(sel) {
    if (!sel) return;
    const value = String(sel.value || '').trim();
    if (!value) return;
    sel.disabled = true;
    sel.removeAttribute('name');
    sel.classList.add('is-locked');
    const cell = sel.parentElement;
    if (!cell) return;
    let hidden = cell.querySelector('input.syllabi-year-posted');
    if (!hidden) {
        hidden = document.createElement('input');
        hidden.type = 'hidden';
        hidden.name = 'syllabiYearLevel[]';
        hidden.className = 'syllabi-year-posted';
        cell.appendChild(hidden);
    }
    hidden.value = value;
}

/**
 * Appends syllabi catalog course row.
 *
 * @param {*} c
 */
function appendSyllabiCatalogCourseRow(c) {
    const tbody = document.getElementById('syllabiTableBody');
    if (!tbody || !c) return null;

    tbody.querySelectorAll('tr.syllabi-empty-hint').forEach((tr) => tr.remove());

    syllabiGroupCounter++;
    const groupId = 'g' + syllabiGroupCounter;
    const newRow = buildSyllabiGroupFirstRow(groupId, 1);
    tbody.appendChild(newRow);

    if (c.id != null && c.id !== '') {
        newRow.dataset.courseId = String(c.id);
    }
    if (c.program_id != null && c.program_id !== '') {
        newRow.dataset.programId = String(c.program_id);
        newRow.dataset.programName = String(c.program_name || '');
        newRow.dataset.programCode = String(c.program_code || '');
        const pidHidden = newRow.querySelector('.syllabi-merged-program-id');
        if (pidHidden) pidHidden.value = String(c.program_id);
    }
    fillSyllabiCatalogCourseFields(newRow, c);
    const yearSel = newRow.querySelector('.syllabi-merged-year');
    if (yearSel) {
        yearSel.value = c.year_level || '';
        lockSyllabiYearFromSettings(yearSel);
    }

    if (typeof cascadeDrfToNewRow === 'function') cascadeDrfToNewRow(newRow);
    syncSyllabiMergedFields(groupId);
    syncSyllabiAvailability(groupId);
    return newRow;
}

/** Write catalog course name/code into both the visible display and posted hidden inputs. */
function fillSyllabiCatalogCourseFields(row, c) {
    if (!row || !c) return;
    const name = String(c.course_name || c.name || '').trim();
    const code = String(c.course_code || c.code || '').trim();
    const courseHidden = row.querySelector('.syllabi-merged-course');
    const courseDisplay = row.querySelector('.syllabi-merged-course-display');
    const codeHidden = row.querySelector('.syllabi-merged-code');
    const codeDisplay = row.querySelector('.syllabi-merged-code-display');
    if (courseHidden) {
        courseHidden.value = name;
        courseHidden.dataset.autoFilled = 'true';
    }
    if (courseDisplay) {
        courseDisplay.value = name;
        courseDisplay.setAttribute('value', name);
        courseDisplay.title = name || 'From Settings → Course Names';
    }
    if (codeHidden) codeHidden.value = code;
    if (codeDisplay) {
        codeDisplay.value = code;
        codeDisplay.setAttribute('value', code);
        codeDisplay.title = code || 'Code';
    }
}

/** Hide/show a course group by year-level checkbox without destroying entered data. */
function setSyllabiGroupExcludedByYear(groupId, excluded) {
    if (!groupId) return;
    const rows = [...document.querySelectorAll(`#syllabiTableBody tr[data-group="${groupId}"]`)];
    rows.forEach((tr) => {
        if (excluded) {
            tr.classList.add('is-year-filtered-out');
            tr.hidden = true;
            if (tr.dataset.uid && typeof removeSyllabiFacultyPicker === 'function') {
                removeSyllabiFacultyPicker(tr.dataset.uid);
            }
            tr.querySelectorAll('input, select, textarea').forEach((el) => {
                if (el.dataset.yearFilterNameSaved !== undefined) return;
                el.dataset.yearFilterWasDisabled = el.disabled ? '1' : '0';
                if (el.name) {
                    el.dataset.yearFilterNameSaved = el.name;
                    el.removeAttribute('name');
                }
                el.disabled = true;
            });
            return;
        }
        tr.classList.remove('is-year-filtered-out');
        tr.hidden = false;
        tr.querySelectorAll('input, select, textarea').forEach((el) => {
            if (el.dataset.yearFilterNameSaved !== undefined) {
                el.setAttribute('name', el.dataset.yearFilterNameSaved);
                delete el.dataset.yearFilterNameSaved;
            }
            if (el.dataset.yearFilterWasDisabled === '0') {
                el.disabled = false;
                el.removeAttribute('disabled');
            }
            delete el.dataset.yearFilterWasDisabled;
        });
        const yearSel = tr.querySelector('.syllabi-merged-year');
        if (yearSel && yearSel.classList.contains('is-locked') && typeof lockSyllabiYearFromSettings === 'function') {
            lockSyllabiYearFromSettings(yearSel);
        }
    });
}

/**
 * Applies syllabi year level filter to table.
 */
function applySyllabiYearLevelFilterToTable() {
    const selected = new Set(getSelectedSyllabiYearLevels());
    const tbody = document.getElementById('syllabiTableBody');
    if (!tbody) return;

    // Keep course rows in the DOM — only exclude unchecked year levels from view/submit.
    [...tbody.querySelectorAll('tr[data-is-first="true"]')].forEach((row) => {
        const year = (row.querySelector('.syllabi-merged-year')?.value || '').trim();
        const groupId = row.dataset.group;
        if (!groupId) return;
        setSyllabiGroupExcludedByYear(groupId, !!(year && !selected.has(year)));
    });

    const existingKeys = new Set(
        [...tbody.querySelectorAll('tr[data-is-first="true"]')].map((row) => {
            const programId = String(row.dataset.programId || '').trim();
            const name = (row.querySelector('.syllabi-merged-course')?.value || '').trim().toLowerCase();
            const code = (row.querySelector('.syllabi-merged-code')?.value || '').trim().toLowerCase();
            const year = (row.querySelector('.syllabi-merged-year')?.value || '').trim();
            return `${programId}|${name}|${code}|${year}`;
        })
    );

    const toAdd = catalogCoursesForContext()
        .filter((c) => {
            const year = String(c.year_level || '').trim();
            if (!year || !selected.has(year)) return false;
            const pid = String(c.program_id || '').trim();
            const name = String(c.course_name || '').trim().toLowerCase();
            const code = String(c.course_code || '').trim().toLowerCase();
            const key = `${pid}|${name}|${code}|${year}`;
            const legacyKey = `|${name}|${code}|${year}`;
            return !existingKeys.has(key) && !existingKeys.has(legacyKey);
        })
        .sort((a, b) => {
            const yi = yearLevelSortIndex(String(a.year_level || '').trim()) - yearLevelSortIndex(String(b.year_level || '').trim());
            if (yi !== 0) return yi;
            return String(a.course_name || '').localeCompare(String(b.course_name || ''), undefined, { sensitivity: 'base' });
        });

    toAdd.forEach((c) => appendSyllabiCatalogCourseRow(c));

    tbody.querySelectorAll('tr.syllabi-empty-hint').forEach((tr) => tr.remove());
    const visibleFirst = tbody.querySelectorAll('tr[data-is-first="true"]:not(.is-year-filtered-out)');
    if (!visibleFirst.length) {
        if (selected.size === 0 && yearLevelsFromCourses(catalogCoursesForContext()).length) {
            const hint = document.createElement('tr');
            hint.className = 'syllabi-empty-hint';
            hint.innerHTML = '<td colspan="16">Select at least one year level above to include courses in this registration.</td>';
            tbody.appendChild(hint);
        } else if (!catalogCoursesForContext().length && !tbody.querySelector('tr[data-is-first="true"]')) {
            showSyllabiEmptyCatalogHint();
        }
    }

    refreshSyllabiYearSectionHeaders();
    if (typeof updateSyllabiTotals === 'function') updateSyllabiTotals();
    if (typeof applySyllabiSectionLabel === 'function') applySyllabiSectionLabel();
}

/**
 * Renders and synchronizes syllabi year levels from rows in the DOM.
 */
function refreshSyllabiYearLevelsFromRows() {
    // Context year checkboxes are the source of truth — keep them, only refresh table headers.
    syncSyllabiYearLevelHiddens();
    refreshSyllabiYearSectionHeaders();
}

/**
 * Handles syllabi row year changed event or response.
 *
 * @param {*} selectEl
 */
function onSyllabiRowYearChanged(selectEl) {
    if (!selectEl) return;
    selectEl.disabled = false;
    const groupId = selectEl.closest('tr')?.dataset.group;
    if (groupId) syncSyllabiMergedFields(groupId);
    const year = (selectEl.value || '').trim();
    if (year) {
        const box = document.querySelector('#syllabiYearLevelPicker input[type="checkbox"][value="' + CSS.escape(year) + '"]');
        if (box && !box.checked) {
            box.checked = true;
            syncSyllabiYearLevelHiddens();
        }
    }
    refreshSyllabiYearSectionHeaders();
}

/**
 * Syllabis table colspan.
 */
function syllabiTableColspan() {
    const ths = document.querySelectorAll('#syllabiWizardTable thead th');
    return ths.length || 16;
}

/**
 * Builds syllabi year header row.
 *
 * @param {*} year
 */
function buildSyllabiYearHeaderRow(year) {
    const tr = document.createElement('tr');
    tr.className = 'syllabi-year-header';
    tr.dataset.yearHeader = year || 'unassigned';
    const semSel = document.getElementById('syllabiSemester');
    const semRaw = (semSel && semSel.selectedIndex >= 0 && semSel.value)
        ? String(semSel.options[semSel.selectedIndex]?.text || '').trim()
        : '';
    const semShort = semRaw.replace(/\bSemester\b/i, 'Sem').trim();
    const yearLabel = year || 'No year level';
    const label = semShort ? `${yearLabel}, ${semShort}` : yearLabel;
    tr.innerHTML = `<td colspan="${syllabiTableColspan()}">${escapeHtml(label)}</td>`;
    return tr;
}

function buildSyllabiProgramHeaderRow(programId, programName, programCode) {
    const tr = document.createElement('tr');
    tr.className = 'syllabi-program-header';
    tr.dataset.programHeader = programId || 'unassigned';
    const name = String(programName || '').trim() || 'Program';
    const code = String(programCode || '').trim();
    const label = code ? `${name} (${code})` : name;
    tr.innerHTML = `<td colspan="${syllabiTableColspan()}">Program · ${escapeHtml(label)}</td>`;
    return tr;
}

/**
 * Renders section headers: Program → Year Level, courses ordered by course code.
 */
function refreshSyllabiYearSectionHeaders() {
    const tbody = document.getElementById('syllabiTableBody');
    if (!tbody) return;
    tbody.querySelectorAll('tr.syllabi-year-header, tr.syllabi-program-header').forEach((tr) => tr.remove());

    const firstRows = [...tbody.querySelectorAll('tr[data-is-first="true"]:not(.is-year-filtered-out)')];
    if (!firstRows.length) return;

    const selectedProgramIds = getSelectedSyllabiProgramIds();
    const groups = firstRows.map((first) => {
        const year = (first.querySelector('.syllabi-merged-year')?.value || '').trim();
        const code = (first.querySelector('.syllabi-merged-code')?.value || '').trim();
        const name = (first.querySelector('.syllabi-merged-course')?.value || '').trim();
        const programId = String(first.dataset.programId || '');
        const programName = String(first.dataset.programName || '');
        const programCode = String(first.dataset.programCode || '');
        const groupId = first.dataset.group;
        const rows = [...tbody.querySelectorAll(`tr[data-group="${groupId}"]`)]
            .sort((a, b) => (parseInt(a.dataset.copyNo, 10) || 0) - (parseInt(b.dataset.copyNo, 10) || 0));
        return { year, code, name, programId, programName, programCode, rows };
    });

    groups.sort((a, b) => {
        const ai = selectedProgramIds.indexOf(a.programId);
        const bi = selectedProgramIds.indexOf(b.programId);
        const aOrd = ai === -1 ? 9999 : ai;
        const bOrd = bi === -1 ? 9999 : bi;
        if (aOrd !== bOrd) return aOrd - bOrd;
        if (a.programName !== b.programName) {
            return a.programName.localeCompare(b.programName, undefined, { sensitivity: 'base' });
        }
        const yi = yearLevelSortIndex(a.year) - yearLevelSortIndex(b.year);
        if (yi !== 0) return yi;
        const byCode = compareSyllabiCourseCode(a.code, b.code);
        if (byCode !== 0) return byCode;
        return a.name.localeCompare(b.name, undefined, { sensitivity: 'base' });
    });

    const multiProgram = selectedProgramIds.length > 1
        || new Set(groups.map((g) => g.programId).filter(Boolean)).size > 1;
    let lastProgram = null;
    let lastYear = null;
    groups.forEach((g) => {
        const programKey = g.programId || g.programName || '';
        if (multiProgram && programKey !== lastProgram) {
            tbody.appendChild(buildSyllabiProgramHeaderRow(g.programId, g.programName, g.programCode));
            lastProgram = programKey;
            lastYear = null;
        }
        if (g.year !== lastYear) {
            tbody.appendChild(buildSyllabiYearHeaderRow(g.year));
            lastYear = g.year;
        }
        g.rows.forEach((row) => tbody.appendChild(row));
    });
}

/**
 * Syllabis context field value.
 *
 * @param {*} id
 */
function syllabiContextFieldValue(id) {
    const el = document.getElementById(id);
    if (el && String(el.value || '').trim() !== '') return String(el.value).trim();
    const locked = document.getElementById(id + '__locked');
    return locked ? String(locked.value || '').trim() : '';
}

/**
 * Syllabis context complete.
 */
function syllabiContextComplete() {
    const courseType = syllabiContextFieldValue('syllabiCourseType')
        || (document.getElementById('syllabiCourseType')?.value || '');
    const programsOk = getSelectedSyllabiProgramIds().length > 0
        || !!syllabiContextFieldValue('syllabiProgram');
    return syllabiContextFieldValue('syllabiCollege')
        && programsOk
        && syllabiContextFieldValue('syllabiSemester')
        && courseType
        && syllabiContextFieldValue('syllabiSchoolYear');
}

/**
 * Sets the syllabi context hint value.
 *
 * @param {*} message
 * @param {*} isError
 */
function setSyllabiContextHint(message, isError) {
    const hint = document.getElementById('syllabiContextHint');
    if (!hint) return;
    if (!message) {
        hint.style.display = 'none';
        hint.textContent = '';
        hint.classList.remove('is-error', 'is-ok');
        return;
    }
    hint.style.display = 'block';
    hint.textContent = message;
    hint.classList.toggle('is-error', !!isError);
    hint.classList.toggle('is-ok', !isError);
}

/**
 * Sets the syllabi context taken value.
 *
 * @param {*} taken
 * @param {*} message
 */
function setSyllabiContextTaken(taken, message) {
    window.syllabiContextTaken = !!taken;
    if (taken) {
        setSyllabiContextHint(message || 'This semester and school year are already registered.', true);
        setSaveEnabled(false);
        const draftBtn = document.getElementById('btnSaveDraft');
        if (draftBtn) {
            draftBtn.disabled = true;
            draftBtn.setAttribute('disabled', 'disabled');
            draftBtn.style.opacity = '0.4';
            draftBtn.style.cursor = 'not-allowed';
            draftBtn.style.pointerEvents = 'none';
        }
        return;
    }
    setSyllabiContextHint('', false);
    const draftBtn = document.getElementById('btnSaveDraft');
    if (draftBtn) {
        draftBtn.disabled = false;
        draftBtn.removeAttribute('disabled');
        draftBtn.style.opacity = '';
        draftBtn.style.cursor = '';
        draftBtn.style.pointerEvents = '';
    }
    setSaveEnabled(true);
}

/**
 * Validates and verifies syllabi context taken.
 */
async function checkSyllabiContextTaken() {
    if (!syllabiContextComplete()) {
        setSyllabiContextTaken(false);
        return false;
    }

    const collegeEl = document.getElementById('syllabiCollege');
    const programEl = document.getElementById('syllabiProgram');
    const semesterEl = document.getElementById('syllabiSemester');
    const schoolYearEl = document.getElementById('syllabiSchoolYear');
    const courseTypeEl = document.getElementById('syllabiCourseType');
    const programIds = typeof getSelectedSyllabiProgramIds === 'function' ? getSelectedSyllabiProgramIds() : [];
    const legacyProgram = programEl?.value || document.getElementById('syllabiProgram__locked')?.value || '';
    const program_id = programIds[0] || legacyProgram;
    const params = new URLSearchParams({
        college_id: collegeEl?.value || document.getElementById('syllabiCollege__locked')?.value || '',
        program_id,
        semester_id: semesterEl?.value || document.getElementById('syllabiSemester__locked')?.value || '',
        school_year_id: schoolYearEl?.value || document.getElementById('syllabiSchoolYear__locked')?.value || '',
        course_type: courseTypeEl?.value || document.getElementById('syllabiCourseType__locked')?.value || '',
    });
    programIds.forEach((id) => params.append('program_ids[]', id));
    const subType = document.getElementById('subType')?.value;
    if (subType) params.set('sub_type_id', subType);
    if (window.__excludeSyllabiRequestId) {
        params.set('exclude_request_id', String(window.__excludeSyllabiRequestId));
    }

    try {
        const data = await fetch('/dcs/register/check-syllabi-context?' + params.toString(), {
            headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
        }).then((r) => r.json());

        if (data.taken) {
            const existingId = Number(data.request_id || 0);
            const intakeType = document.getElementById('officeIntakeType')?.value || '';
            const intakeId = document.getElementById('officeIntakeId')?.value || '';
            // Same college/program/semester/S/Y (+ course type): open the existing syllabi
            // registration instead of starting a duplicate New registration.
            if (existingId > 0 && !window.__syllabiContextRedirecting) {
                window.__syllabiContextRedirecting = true;
                const url = new URL('/dcs/register/' + existingId + '/edit', window.location.origin);
                if (intakeType && intakeId) {
                    url.searchParams.set('intake', intakeType);
                    url.searchParams.set('intake_id', String(intakeId));
                }
                const appendIds = (typeof getSelectedSyllabiProgramIds === 'function' ? getSelectedSyllabiProgramIds() : [])
                    .filter((id) => id && String(id) !== String(program_id));
                if (appendIds.length) {
                    url.searchParams.set('append_program_ids', appendIds.join(','));
                }
                setSyllabiContextHint(
                    data.message || 'This context is already registered. Opening it so you can add more programs…',
                    false
                );
                window.location.href = url.pathname + url.search;
                return true;
            }
            setSyllabiContextTaken(true, data.message || 'This semester and school year are already registered.');
            clearSyllabiCourseRows();
            return true;
        }

        setSyllabiContextTaken(false);
        return false;
    } catch (err) {
        console.error('Failed to check syllabi context:', err);
        setSyllabiContextTaken(false);
        return false;
    }
}

/**
 * Autos populate syllabi courses.
 */
async function autoPopulateSyllabiCourses() {
    if (!syllabiContextComplete()) return;

    const taken = await checkSyllabiContextTaken();
    if (taken) return;

    try {
        // catalogCoursesForContext already orders by program → year → course code.
        const allCourses = catalogCoursesForContext().slice();
        const availableYears = yearLevelsFromCourses(allCourses);
        refreshSyllabiYearLevelDisplay(availableYears, getSelectedSyllabiYearLevels());
        const selected = new Set(getSelectedSyllabiYearLevels());
        const courses = allCourses.filter((c) => {
            const year = String(c.year_level || '').trim();
            return !year || selected.has(year);
        });

        const tbody = document.getElementById('syllabiTableBody');
        if (!tbody) return;

        const hasManualData = [...tbody.querySelectorAll('.syllabi-merged-course')]
            .some(inp => inp.value.trim() !== '' && inp.dataset.autoFilled !== 'true');
        const hasIntakeStamp = !!tbody.querySelector('tr[data-intake-course="1"]');
        // Never rebuild over an office-intake stamp or rows the user already filled.
        if (hasManualData || hasIntakeStamp || window.__officeIntakeSyllabiLocked) {
            if (typeof applySyllabiYearLevelFilterToTable === 'function') {
                applySyllabiYearLevelFilterToTable();
            }
            return;
        }

        if (!allCourses || allCourses.length === 0) {
            showSyllabiEmptyCatalogHint();
            return;
        }

        tbody.querySelectorAll('tr[data-uid]').forEach(tr => removeSyllabiFacultyPicker(tr.dataset.uid));
        tbody.innerHTML = '';
        syllabiGroupCounter = 0;

        if (!courses.length) {
            tbody.innerHTML = '<tr class="syllabi-empty-hint"><td colspan="16">Select at least one year level above to include courses in this registration.</td></tr>';
            updateSyllabiTotals();
            applySyllabiSectionLabel();
            refreshSyllabiYearSectionHeaders();
            return;
        }

        courses.forEach((c) => appendSyllabiCatalogCourseRow(c));

        updateSyllabiTotals();
        applySyllabiSectionLabel();
        refreshSyllabiYearLevelsFromRows();
        if (window.__officeIntakeSyllabiLocked && typeof lockSyllabiContextDropdowns === 'function') {
            lockSyllabiContextDropdowns();
        }
        if (window.__officeIntakePrefill && typeof applyOfficeIntakeSyllabiDrfDefaults === 'function') {
            applyOfficeIntakeSyllabiDrfDefaults(window.__officeIntakePrefill);
        }
    } catch (err) {
        console.error('Failed to auto-populate syllabi courses:', err);
    }
}

/**
 * Displays the syllabi empty catalog hint overlay or dialog.
 */
function showSyllabiEmptyCatalogHint() {
    const tbody = document.getElementById('syllabiTableBody');
    if (!tbody) return;
    tbody.querySelectorAll('tr[data-uid]').forEach(tr => removeSyllabiFacultyPicker(tr.dataset.uid));
    tbody.innerHTML = '<tr class="syllabi-empty-hint"><td colspan="16">No courses in Settings for the selected program(s), semester, and course type. Add them under Settings → Course Names, or click Add Course.</td></tr>';
    refreshSyllabiYearLevelDisplay(yearLevelsFromCourses(catalogCoursesForContext()));
    syllabiGroupCounter = 0;
    if (typeof updateSyllabiTotals === 'function') updateSyllabiTotals();
}

/**
 * Applies catalog faculties to row.
 *
 * @param {*} row
 * @param {*} faculties
 * @param {*} options
 */
function applyCatalogFacultiesToRow(row, faculties, options = {}) {
    if (!row || !Array.isArray(faculties) || faculties.length === 0) return;
    const names = faculties.map(f => f.faculty_name || f.name).filter(Boolean);
    if (!names.length) return;
    row.dataset.catalogFaculty = JSON.stringify(names);
    row.dataset.catalogSplit = options.splitCopies ? '1' : '0';
    restoreCatalogFaculties(row);
}

/**
 * Clears and resets syllabi course rows.
 */
function clearSyllabiCourseRows() {
    if (window.__officeIntakeSyllabiLocked) return;
    const tbody = document.getElementById('syllabiTableBody');
    if (!tbody) return;
    tbody.querySelectorAll('tr[data-uid]').forEach(tr => removeSyllabiFacultyPicker(tr.dataset.uid));
    tbody.innerHTML = '';
    syllabiGroupCounter = 0;
    updateSyllabiTotals();
}

/** @deprecated Alias — institutional GE/PE/NSTP (no program). */
function isSharedSyllabiCourseType(type) {
    return isInstitutionalSyllabiCourseType(type);
}

function populateSyllabiCollegeOnlyCombo() {
    const combo = document.getElementById('syllabiCollegeProgramCombo');
    if (!combo) return;
    const colleges = (window.__registerCatalog || {}).colleges || [];
    combo.innerHTML = '<option value="" selected disabled>Select college</option>';
    colleges.forEach((c) => {
        const opt = new Option(c.college_name || ('College #' + c.college_id), String(c.college_id));
        opt.dataset.collegeId = String(c.college_id);
        opt.dataset.programId = '';
        combo.appendChild(opt);
    });
}

function populateSyllabiCollegeProgramCombo() {
    const combo = document.getElementById('syllabiCollegeProgramCombo');
    if (!combo) return;
    const catalog = window.__registerCatalog || {};
    const colleges = catalog.colleges || [];
    const byCollege = catalog.programsByCollege || {};
    combo.innerHTML = '<option value="" selected disabled>Select college / program</option>';
    colleges.forEach((c) => {
        const programs = byCollege[String(c.college_id)] || [];
        if (!programs.length) return;
        const group = document.createElement('optgroup');
        group.label = c.college_name || ('College #' + c.college_id);
        programs.forEach((p) => {
            const opt = new Option(p.program_name, String(c.college_id) + '|' + String(p.program_id));
            opt.dataset.collegeId = String(c.college_id);
            opt.dataset.programId = String(p.program_id);
            opt.dataset.code = p.program_code || '';
            group.appendChild(opt);
        });
        combo.appendChild(group);
    });
}

function fillSyllabiProgramsForCollege(collegeId, selectedProgramId = '') {
    const programSel = document.getElementById('syllabiProgram');
    if (!programSel) return;
    programSel.innerHTML = '<option value="" selected disabled>Select program</option>';
    const programs = ((window.__registerCatalog || {}).programsByCollege || {})[String(collegeId)] || [];
    programs.forEach((p) => {
        const opt = new Option(p.program_name, p.program_id);
        opt.dataset.code = p.program_code || '';
        if (String(p.program_id) === String(selectedProgramId)) opt.selected = true;
        programSel.add(opt);
    });
    programSel.disabled = !collegeId;
}

async function syncSyllabiCollegeProgramFromCombo() {
    const combo = document.getElementById('syllabiCollegeProgramCombo');
    const collegeSel = document.getElementById('syllabiCollege');
    const programSel = document.getElementById('syllabiProgram');
    const opt = combo?.selectedOptions?.[0];
    const collegeId = opt?.dataset?.collegeId || (isInstitutionalSyllabiCourseType(getSyllabiCourseType()) ? (combo?.value || '') : '');
    const programId = opt?.dataset?.programId || '';
    if (!collegeSel || !programSel) return;

    if (collegeSel.options.length <= 1) {
        await loadSyllabiContextDropdowns();
    }
    if (collegeId) {
        collegeSel.value = collegeId;
        collegeSel.disabled = false;
        if (isInstitutionalSyllabiCourseType(getSyllabiCourseType())) {
            programSel.innerHTML = '<option value="" selected>All programs</option>';
            programSel.value = '';
            programSel.disabled = true;
        } else {
            fillSyllabiProgramsForCollege(collegeId, programId);
            if (programId) {
                programSel.value = programId;
                programSel.disabled = false;
            }
        }
        allFaculties = [];
        window.__facultiesCacheKey = null;
        await reloadFacultiesForCollege();
    } else {
        collegeSel.value = '';
        programSel.innerHTML = '<option value="" selected disabled>Select program</option>';
        programSel.disabled = true;
    }
}

function applySyllabiCourseTypeLayout(courseType) {
    const collegeId = document.getElementById('syllabiCollege')?.value || '';
    refreshSyllabiProgramPicker(collegeId, getSelectedSyllabiProgramIds());
    syncSyllabiContextCascade();
    void courseType;
}

document.addEventListener("DOMContentLoaded", () => {
    const collegeSel = document.getElementById("syllabiCollege");
    const semSel = document.getElementById("syllabiSemester");
    const courseTypeSel = document.getElementById("syllabiCourseType");
    const sySel = document.getElementById("syllabiSchoolYear");
    const titleInput = document.getElementById("syllabiDocTitle");

    if (titleInput) {
        titleInput.addEventListener("input", () => { syllabiTitleManuallyEdited = true; });
    }

  if (typeof loadSyllabiContextDropdowns === 'function') {
        loadSyllabiContextDropdowns();
    }
    if (typeof refreshSyllabiProgramPicker === 'function') {
        refreshSyllabiProgramPicker(collegeSel?.value || '', getSelectedSyllabiProgramIds());
    }
    if (typeof wireSyllabiCpPickerOnce === 'function') {
        wireSyllabiCpPickerOnce();
    }

    function resetDownstreamFrom(level) {
        if (window.__officeIntakeSyllabiLocked) return;
        if (level <= 1) {
            if (collegeSel) collegeSel.value = '';
            if (courseTypeSel) {
                courseTypeSel.value = '';
                courseTypeSel.disabled = true;
            }
        }
        if (level <= 2 && courseTypeSel && level > 1) {
            courseTypeSel.value = '';
        }
        if (level <= 3) {
            refreshSyllabiProgramPicker(collegeSel?.value || '', []);
            setSyllabiCpOpen(false);
        }
        if (level <= 4 && semSel) { semSel.value = ''; semSel.disabled = true; }
        if (level <= 5 && sySel) { sySel.value = ''; sySel.disabled = true; }
        if (level <= 3) {
            syllabiTitleManuallyEdited = false;
            if (titleInput) titleInput.value = '';
        }
        syncSyllabiContextCascade();
        updateSyllabiTitle();
        clearSyllabiCourseRows();
        refreshSyllabiYearLevelDisplay([]);
        setSyllabiContextHint('', false);
    }

    if (collegeSel) {
        collegeSel.addEventListener('change', async function () {
            resetDownstreamFrom(2);
    if (courseTypeSel) {
                courseTypeSel.disabled = !this.value;
                if (!this.value) courseTypeSel.value = '';
            }
            refreshSyllabiProgramPicker(this.value, []);
            syncSyllabiContextCascade();
            persistSyllabiContextSelection();
            window.__facultiesCacheKey = null;
            if (this.value) await reloadFacultiesForCollege();
        });
    }

    if (courseTypeSel) {
        courseTypeSel.addEventListener('change', function () {
            const chosenType = String(this.value || '').trim();
            if (chosenType && chosenType.toLowerCase() !== 'major' && collegeSel) {
                const curCid = Number(collegeSel.value || 0);
                const isSelfContained = Array.isArray(SYLLABI_SELF_CONTAINED_COLLEGES)
                    && SYLLABI_SELF_CONTAINED_COLLEGES.map(Number).includes(curCid);
                if (!isSelfContained && SYLLABI_SERVICING_COLLEGE_MAP && typeof SYLLABI_SERVICING_COLLEGE_MAP === 'object') {
                    const matchedKey = Object.keys(SYLLABI_SERVICING_COLLEGE_MAP).find(
                        (k) => k.toLowerCase() === chosenType.toLowerCase()
                    );
                    const servicingCid = matchedKey ? Number(SYLLABI_SERVICING_COLLEGE_MAP[matchedKey] || 0) : 0;
                    if (servicingCid > 0 && String(collegeSel.value || '') !== String(servicingCid)) {
                        const hasOpt = [...collegeSel.options].some((o) => String(o.value) === String(servicingCid));
                        if (hasOpt) {
                            collegeSel.value = String(servicingCid);
                        }
                    }
                }
            }
            resetDownstreamFrom(3);
            refreshSyllabiProgramPicker(collegeSel?.value || '', []);
            syncSyllabiContextCascade();
            persistSyllabiContextSelection();
            window.__facultiesCacheKey = null;
        });
    }

    if (semSel) {
        semSel.addEventListener("change", function () {
            resetDownstreamFrom(5);
            if (sySel) sySel.disabled = !this.value;
            refreshSyllabiYearLevelDisplay(yearLevelsFromCourses(catalogCoursesForContext()));
            if (typeof window.refreshSyllabiCurriculumPicker === 'function') {
                window.refreshSyllabiCurriculumPicker();
            }
            syncSyllabiContextCascade();
            persistSyllabiContextSelection();
            window.__facultiesCacheKey = null;
            reloadFacultiesForCollege();
        });
    }

    const currSel = document.getElementById('syllabiCurriculum');
    const includePhasedChk = document.getElementById('syllabiIncludePhasedOut');

    window.refreshSyllabiCurriculumPicker = function () {
        if (!currSel) return;
        const programIds = getSelectedSyllabiProgramIds();
        const currMap = ((window.__registerCatalog || {}).curriculaByProgram || {});
        const includePhased = !!(includePhasedChk && includePhasedChk.checked);
        const prevVal = currSel.value;

        currSel.innerHTML = '';
        const allOpt = document.createElement('option');
        allOpt.value = '';
        allOpt.textContent = includePhased ? 'All curricula (incl. previous / phased out)' : 'All active curricula';
        currSel.appendChild(allOpt);

        const seen = new Set();
        programIds.forEach((pid) => {
            const list = currMap[pid] || currMap[String(pid)] || [];
            list.forEach((cur) => {
                const cid = Number(cur.id || 0);
                if (!cid || seen.has(cid)) return;
                const isPhased = String(cur.status || 'active') === 'phased_out';
                if (isPhased && !includePhased) return;
                seen.add(cid);
                const opt = document.createElement('option');
                opt.value = String(cid);
                const yr = cur.effective_year ? ' [' + cur.effective_year + ']' : '';
                opt.textContent = (cur.curriculum_name || ('Curriculum #' + cid)) + yr + (isPhased ? ' (Phased Out)' : '');
                currSel.appendChild(opt);
            });
        });

        if (prevVal && [...currSel.options].some((o) => o.value === prevVal)) {
            currSel.value = prevVal;
        } else {
            currSel.value = '';
        }
    };

    if (includePhasedChk) {
        includePhasedChk.addEventListener('change', function () {
            if (typeof window.refreshSyllabiCurriculumPicker === 'function') {
                window.refreshSyllabiCurriculumPicker();
            }
            refreshSyllabiYearLevelDisplay(yearLevelsFromCourses(catalogCoursesForContext()));
            if (typeof autoPopulateSyllabiCourses === 'function') {
                autoPopulateSyllabiCourses();
            }
        });
    }

    if (currSel) {
        currSel.addEventListener('change', function () {
            refreshSyllabiYearLevelDisplay(yearLevelsFromCourses(catalogCoursesForContext()));
            if (typeof autoPopulateSyllabiCourses === 'function') {
                autoPopulateSyllabiCourses();
            }
        });
    }

    if (sySel) {
        sySel.addEventListener("change", function () {
            if (typeof window.refreshSyllabiCurriculumPicker === 'function') {
                window.refreshSyllabiCurriculumPicker();
            }
            updateSyllabiTitle();
            persistSyllabiContextSelection();
            autoPopulateSyllabiCourses();
        });
    }

    if (typeof window.refreshSyllabiCurriculumPicker === 'function') {
        window.refreshSyllabiCurriculumPicker();
    }

    syncSyllabiContextCascade();
});

/**
 * Retrieves and returns select text with code.
 *
 * @param {*} id
 */
function getSelectTextWithCode(id) {
    const el = document.getElementById(id);
    if (!el || el.selectedIndex < 0) return "";
    const opt = el.options[el.selectedIndex];
    if (!opt || opt.disabled || opt.value === "") return "";
    const text = opt.text || "";
    const code = opt.dataset ? opt.dataset.code : "";
    return code ? `${text} (${code})` : text;
}

// ══════════════════════════════════════════════
// SYLLABI WIZARD — STEP NAVIGATION
// ══════════════════════════════════════════════
function setSyllabiStep(step) {
    step = Number(step) === 2 ? 2 : 1;
    syllabiCurrentStep = step;
    window.syllabiCurrentStep = step;
    if (setRegisterAlpineProp('syllabiStep', step)) return;
    // Quick-action ?type=new calls this before Alpine finishes binding the root.
    const retry = () => setRegisterAlpineProp('syllabiStep', step);
    document.addEventListener('alpine:initialized', retry, { once: true });
    queueMicrotask(retry);
    setTimeout(retry, 0);
    setTimeout(retry, 50);
}

/**
 * Syllabis step next.
 */
window.syllabiStepNext = function () {
    if (syllabiCurrentStep < 2) {
        setSyllabiStep(syllabiCurrentStep + 1);
    }
};

/**
 * Syllabis step back.
 */
window.syllabiStepBack = function () {
    if (syllabiCurrentStep > 1) setSyllabiStep(syllabiCurrentStep - 1);
};

// ══════════════════════════════════════════════
// SYLLABI — FACULTY PICKER (per row, single or multi depending on copies)
// ══════════════════════════════════════════════
function bindSyllabiFacultyReposition() {
    if (window.__syllabiFacultyRepositionBound) return;
    window.__syllabiFacultyRepositionBound = true;
    const repositionOpen = () => {
        document.querySelectorAll('[id^="syllabiFacultyDropdown_"]').forEach(dd => {
            if (dd.style.display !== 'block') return;
            const uid = dd.id.replace('syllabiFacultyDropdown_', '');
            const input = document.getElementById('syllabiFacultyInput_' + uid);
            if (input) positionFixedDropdown(dd, input);
        });
    };
    window.addEventListener('scroll', repositionOpen, true);
    window.addEventListener('resize', repositionOpen);
}

/**
 * Builds syllabi faculty cell html.
 *
 * @param {*} uid
 */
function buildSyllabiFacultyCellHTML(uid) {
    return `
        <div class="syllabi-faculty-wrap" id="syllabiFacultyWrap_${uid}" style="position:relative;">
            <input type="hidden" name="syllabiFaculty[]" id="syllabiFacultyHidden_${uid}">
            <input type="text" id="syllabiFacultyInput_${uid}" class="syllabi-faculty-input"
                placeholder="Search faculty name" autocomplete="off">
        </div>
    `;
}

/** mode: 'single' (copies > 1) or 'multi' (copies === 1, shared syllabi) */
function initSyllabiFacultyPicker(uid, mode, rootEl) {
    window.__syllabiFaculty[uid] = { mode, selected: [] };
    bindSyllabiFacultyInput(uid, rootEl);
    renderSyllabiFacultyChips(uid);
}

/**
 * Sets the syllabi faculty mode value.
 *
 * @param {*} uid
 * @param {*} mode
 */
function setSyllabiFacultyMode(uid, mode) {
    const rootEl = document.querySelector(`#syllabiTableBody tr[data-uid="${uid}"]`);
    if (!window.__syllabiFaculty[uid]) {
        initSyllabiFacultyPicker(uid, mode, rootEl);
        return;
    }
    window.__syllabiFaculty[uid].mode = mode;
    if (mode === 'single' && window.__syllabiFaculty[uid].selected.length > 1) {
        window.__syllabiFaculty[uid].selected = window.__syllabiFaculty[uid].selected.slice(0, 1);
    }
    bindSyllabiFacultyInput(uid, rootEl);
    renderSyllabiFacultyChips(uid);
}

/**
 * Retrieves and returns syllabi college id.
 */
function getSyllabiCollegeId() {
    const hidden = document.getElementById('syllabiCollegeHidden');
    if (hidden && hidden.value) return hidden.value;
    const select = document.getElementById('syllabiCollege');
    return select && select.value ? select.value : '';
}

/**
 * Retrieves and returns syllabi course type.
 */
function getSyllabiCourseType() {
    const hidden = document.getElementById('syllabiCourseTypeHidden');
    if (hidden && hidden.value) return hidden.value.trim();
    const select = document.getElementById('syllabiCourseType');
    return (select && select.value ? select.value : '').trim();
}

/**
 * Cas college id.
 */
function casCollegeId() {
    const colleges = (window.__registerCatalog || {}).colleges || [];
    const cas = colleges.find((c) => {
        const code = String(c.college_code || '').toUpperCase();
        const name = String(c.college_name || '');
        return code === 'CAS'
            || /college of arts and sciences/i.test(name)
            || /arts\s*&\s*sciences/i.test(name);
    });
    return cas ? String(cas.college_id) : '';
}

/**
 * Reloads faculties for college.
 */
async function reloadFacultiesForCollege() {
    window.__facultiesCacheKey = null;
    allFaculties = ((window.__registerCatalog || {}).faculties || []).slice();
    window.__facultiesCacheKey = 'all';
}

/**
 * Ensures faculty state.
 *
 * @param {*} uid
 */
function ensureFacultyState(uid) {
    if (window.__syllabiFaculty[uid]) return;
    const row = document.querySelector(`#syllabiTableBody tr[data-uid="${uid}"]`);
    let mode = 'multi';
    if (row) {
        const group = row.dataset.group;
        const firstRow = document.querySelector(`#syllabiTableBody tr[data-group="${group}"][data-is-first="true"]`);
        const copies = parseInt(firstRow?.querySelector('.syllabi-merged-copies')?.value || '1', 10);
        mode = copies > 1 ? 'single' : 'multi';
    }
    initSyllabiFacultyPicker(uid, mode, row);
}

/**
 * Ensures faculties loaded.
 */
async function ensureFacultiesLoaded() {
    if (window.__facultiesCacheKey === 'all' && Array.isArray(allFaculties) && allFaculties.length > 0) {
        return;
    }
    await reloadFacultiesForCollege();
}

/**
 * Faculties belongs to college.
 *
 * @param {*} f
 * @param {*} collegeId
 */
function facultyBelongsToCollege(f, collegeId) {
    if (!collegeId) return false;
    const want = String(collegeId);
    if (Array.isArray(f.college_ids) && f.college_ids.length) {
        return f.college_ids.some((id) => String(id) === want);
    }
    return String(f.college_id || '') === want;
}

/**
 * Retrieves and returns faculty candidates.
 */
function getFacultyCandidates() {
    if (!Array.isArray(allFaculties)) return [];
    const type = getSyllabiCourseType();
    if (type === 'GE Courses') {
        const casId = casCollegeId();
        const collegeId = getSyllabiCollegeId();
        // CAS owns GE, but faculty may also belong to the destination college.
        return allFaculties.filter((f) =>
            (casId && facultyBelongsToCollege(f, casId))
            || (collegeId && facultyBelongsToCollege(f, collegeId))
        );
    }
    if (type === 'PE Courses' || type === 'NSTP' || type === 'Major') {
        const collegeId = getSyllabiCollegeId();
        if (!collegeId) return [];
        return allFaculties.filter((f) => facultyBelongsToCollege(f, collegeId));
    }
    return allFaculties;
}

/**
 * Faculties empty message.
 */
function facultyEmptyMessage() {
    const type = getSyllabiCourseType();
    if (type === 'GE Courses') {
        if (!casCollegeId()) return 'CAS faculty list is not set up yet';
        return 'No matching faculty in CAS or this college';
    }
    if (type === 'PE Courses' || type === 'NSTP' || type === 'Major') {
        return getSyllabiCollegeId()
            ? 'No matching faculty for this college'
            : 'Select a college first';
    }
    return 'No matching faculty';
}

/**
 * Formats, parses, or sanitizes html.
 *
 * @param {*} str
 */
function escapeHtml(str) {
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
}

/**
 * Formats, parses, or sanitizes form fields.
 *
 * @param {*} form
 */
function sanitizeFormFields(form) {
    if (!form) return;
    form.querySelectorAll('input, textarea').forEach(function (el) {
        const type = String(el.type || '').toLowerCase();
        if (el.disabled || typeof el.value !== 'string') return;
        if (['password', 'hidden', 'file', 'checkbox', 'radio', 'submit', 'button'].includes(type)) return;
        const stripped = String(el.value).replace(/[<>]/g, '');
        const next = el.tagName === 'TEXTAREA'
            ? stripped.replace(/\r\n|\r/g, '\n').replace(/[ \t]+/g, ' ').replace(/\n{3,}/g, '\n\n').trim()
            : stripped.replace(/\s+/g, ' ').trim();
        if (next !== el.value) el.value = next;
    });
}

/**
 * Retrieves and returns or create syllabi faculty dropdown.
 *
 * @param {*} uid
 */
function getOrCreateSyllabiFacultyDropdown(uid) {
    let dd = document.getElementById('syllabiFacultyDropdown_' + uid);
    if (!dd) {
        dd = document.createElement('div');
        dd.id = 'syllabiFacultyDropdown_' + uid;
        dd.className = 'reg-reldocs-dropdown syllabi-faculty-dropdown';
        dd.style.display = 'none';
        document.body.appendChild(dd);
    }
    return dd;
}

/**
 * Checks whether add more syllabi faculty condition is met.
 *
 * @param {*} state
 */
function canAddMoreSyllabiFaculty(state) {
    if (!state) return false;
    if (state.mode === 'single') return state.selected.length < 1;
    return true;
}

/**
 * Retrieves and returns syllabi faculty display value.
 *
 * @param {*} state
 */
function getSyllabiFacultyDisplayValue(state) {
    return state.selected.map(s => s.label).join(', ');
}

/**
 * Retrieves and returns syllabi faculty search query.
 *
 * @param {*} input
 * @param {*} state
 */
function getSyllabiFacultySearchQuery(input, state) {
    if (!input || !state) return '';

    const val = input.value;
    if (state.mode === 'multi' && state.selected.length > 0) {
        const display = getSyllabiFacultyDisplayValue(state);
        if (val.trim() === display) return '';
        if (display && val.startsWith(display + ',')) {
            return val.slice(display.length + 1).trim();
        }
        const lastComma = val.lastIndexOf(',');
        if (lastComma >= 0) return val.slice(lastComma + 1).trim();
        return val.trim();
    }

    return val.trim();
}

/**
 * Renders and synchronizes syllabi faculty input display in the DOM.
 *
 * @param {*} uid
 * @param {*} force
 */
function syncSyllabiFacultyInputDisplay(uid, { focusForNext = false, force = false } = {}) {
    const state = window.__syllabiFaculty[uid];
    const hidden = document.getElementById('syllabiFacultyHidden_' + uid);
    const input = document.getElementById('syllabiFacultyInput_' + uid);
    if (!state || !hidden || !input) return;

    const display = getSyllabiFacultyDisplayValue(state);
    hidden.value = display;
    input.placeholder = state.mode === 'multi'
        ? 'Search faculty (shared copy)'
        : 'Search faculty name';

    if (focusForNext && canAddMoreSyllabiFaculty(state) && state.mode === 'multi' && state.selected.length > 0) {
        input.value = display ? `${display}, ` : '';
        input.focus();
        input.setSelectionRange(input.value.length, input.value.length);
        return;
    }

    if (force || document.activeElement !== input) {
        input.value = display;
    }
}

/**
 * Upserts a faculty into the in-memory catalog after Settings create/link.
 *
 * @param {*} faculty
 */
function upsertLocalFaculty(faculty) {
    if (!faculty || !faculty.faculty_name) return;
    if (!Array.isArray(allFaculties)) allFaculties = [];
    const id = faculty.id != null ? String(faculty.id) : '';
    const idx = allFaculties.findIndex((f) =>
        (id && String(f.id) === id)
        || String(f.faculty_name || '').toLowerCase() === String(faculty.faculty_name).toLowerCase()
    );
    const row = {
        id: faculty.id,
        faculty_name: faculty.faculty_name,
        college_ids: Array.isArray(faculty.college_ids) ? faculty.college_ids : [],
    };
    if (idx >= 0) {
        allFaculties[idx] = { ...allFaculties[idx], ...row };
    } else {
        allFaculties.push(row);
    }
    if (window.__registerCatalog) {
        window.__registerCatalog.faculties = allFaculties.slice();
    }
}

/**
 * Creates or links faculty in Settings for the selected college.
 *
 * @param {*} name
 */
async function ensureFacultyInSettings(name) {
    const want = String(name || '').trim();
    if (want.length < 2) {
        if (typeof showToast === 'function') showToast('Enter at least 2 characters for the faculty name.', 'error');
        return null;
    }
    const collegeId = getSyllabiCollegeId();
    if (!collegeId) {
        if (typeof showToast === 'function') showToast('Select a college first.', 'error');
        return null;
    }
    const token = document.querySelector('meta[name="csrf-token"]')?.content
        || document.querySelector('input[name="_token"]')?.value
        || '';
    const res = await fetch('/dcs/register/ensure-faculty', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': token,
        },
        credentials: 'same-origin',
        body: JSON.stringify({
            faculty_name: want,
            college_id: Number(collegeId),
            course_type: getSyllabiCourseType() || '',
        }),
    });
    const data = await res.json().catch(() => ({}));
    if (!res.ok || !data.ok || !data.faculty) {
        if (typeof showToast === 'function') {
            showToast(data.message || 'Could not save faculty to Settings.', 'error');
        }
        return null;
    }
    upsertLocalFaculty(data.faculty);
    if (typeof showToast === 'function' && data.created) {
        showToast('Faculty added to Settings.', 'success');
    }
    return data.faculty;
}

/**
 * Ensures faculty exists in Settings, then selects it on the row.
 *
 * @param {*} uid
 * @param {*} name
 * @param {*} focusNext
 */
async function ensureAndAddSyllabiFaculty(uid, name, focusNext) {
    const want = String(name || '').trim();
    if (!want) return;
    const known = getFacultyCandidates().find((f) => f.faculty_name.toLowerCase() === want.toLowerCase())
        || (Array.isArray(allFaculties)
            ? allFaculties.find((f) => String(f.faculty_name || '').toLowerCase() === want.toLowerCase())
            : null);
    if (!known) {
        const saved = await ensureFacultyInSettings(want);
        if (!saved) return;
        addSyllabiFaculty(uid, saved.faculty_name || want, focusNext);
        return;
    }
    // Existing name but maybe missing this college — still ensure link.
    if (!getFacultyCandidates().some((f) => f.faculty_name.toLowerCase() === known.faculty_name.toLowerCase())) {
        await ensureFacultyInSettings(known.faculty_name);
    }
    addSyllabiFaculty(uid, known.faculty_name, focusNext);
}

/**
 * Picks syllabi faculty from query.
 *
 * @param {*} uid
 * @param {*} query
 */
async function pickSyllabiFacultyFromQuery(uid, query) {
    const candidates = getFacultyCandidates();
    const q = String(query || '').trim().toLowerCase();
    const state = window.__syllabiFaculty[uid];
    if (!state || !q) return;

    const exact = candidates.find(f => f.faculty_name.toLowerCase() === q);
    if (exact) {
        addSyllabiFaculty(uid, exact.faculty_name, true);
        return;
    }

    const partial = candidates.filter(f =>
        f.faculty_name.toLowerCase().includes(q) &&
        !state.selected.some(s => s.label.toLowerCase() === f.faculty_name.toLowerCase())
    );
    if (partial.length === 1) {
        addSyllabiFaculty(uid, partial[0].faculty_name, true);
        return;
    }

    // No catalog match — create in Settings and use the typed name.
    await ensureAndAddSyllabiFaculty(uid, query, true);
}

/**
 * Binds and registers syllabi faculty input event listeners.
 *
 * @param {*} uid
 * @param {*} rootEl
 */
function bindSyllabiFacultyInput(uid, rootEl) {
    const input = (rootEl && rootEl.querySelector('#syllabiFacultyInput_' + uid))
        || document.getElementById('syllabiFacultyInput_' + uid);
    if (!input || input.dataset.bound) return;
    input.dataset.bound = 'true';

    input.addEventListener('input', () => {
        ensureFacultyState(uid);
        const state = window.__syllabiFaculty[uid];
        if (!state) return;

        if (input.value.trim() === '') {
            state.selected = [];
            syncSyllabiFacultyInputDisplay(uid);
            closeSyllabiFacultyDropdown(uid);
            return;
        }

        renderSyllabiFacultyDropdown(uid, input);
    });

    input.addEventListener('focus', () => {
        ensureFacultyState(uid);
        const state = window.__syllabiFaculty[uid];
        if (!state) return;

        if (canAddMoreSyllabiFaculty(state) && state.mode === 'multi' && state.selected.length > 0) {
            const display = getSyllabiFacultyDisplayValue(state);
            if (input.value.trim() === display) {
                input.value = `${display}, `;
                input.setSelectionRange(input.value.length, input.value.length);
            }
        }

        renderSyllabiFacultyDropdown(uid, input);
    });

    input.addEventListener('blur', () => {
        setTimeout(() => syncSyllabiFacultyInputDisplay(uid), 150);
    });

    input.addEventListener('keydown', (e) => {
        ensureFacultyState(uid);
        const state = window.__syllabiFaculty[uid];
        if (!state) return;

        if (e.key === 'Backspace') {
            const atEnd = input.selectionStart === input.value.length && input.selectionEnd === input.value.length;
            const query = getSyllabiFacultySearchQuery(input, state);
            if (state.selected.length > 0 && atEnd && !query) {
                e.preventDefault();
                if (state.mode === 'multi' && state.selected.length > 1) {
                    state.selected.pop();
                } else {
                    state.selected = [];
                }
                syncSyllabiFacultyInputDisplay(uid, {
                    focusForNext: state.mode === 'multi' && state.selected.length > 0,
                });
                closeSyllabiFacultyDropdown(uid);
                return;
            }
        }

        if (e.key !== 'Enter' && e.key !== ',') return;
        if (!canAddMoreSyllabiFaculty(state)) return;
        e.preventDefault();
        const val = getSyllabiFacultySearchQuery(input, state);
        if (!val) return;
        pickSyllabiFacultyFromQuery(uid, val);
    });

    bindSyllabiFacultyReposition();
}

/**
 * Renders and synchronizes syllabi faculty dropdown in the DOM.
 *
 * @param {*} uid
 * @param {*} input
 */
async function renderSyllabiFacultyDropdown(uid, input) {
    ensureFacultyState(uid);
    const state = window.__syllabiFaculty[uid];
    if (!state || !canAddMoreSyllabiFaculty(state)) {
        closeSyllabiFacultyDropdown(uid);
        return;
    }

    const dd = getOrCreateSyllabiFacultyDropdown(uid);
    const q = getSyllabiFacultySearchQuery(input, state).toLowerCase();
    if (q.length < 1) {
        dd.style.display = 'none';
        return;
    }

    positionFixedDropdown(dd, input);
    dd.style.zIndex = '100000';
    dd.innerHTML = '<div class="reg-reldocs-noresult">Loading faculty...</div>';
    dd.style.display = 'block';

    await ensureFacultiesLoaded();

    const usedOnSiblings = siblingFacultyNames(uid);
    const candidates = getFacultyCandidates();
    const matches = candidates.filter(f =>
        f.faculty_name.toLowerCase().includes(q) &&
        !state.selected.some(s => s.label.toLowerCase() === f.faculty_name.toLowerCase()) &&
        !usedOnSiblings.has(f.faculty_name.toLowerCase())
    );

    const typed = getSyllabiFacultySearchQuery(input, state).trim();
    const hasExact = matches.some((f) => f.faculty_name.toLowerCase() === typed.toLowerCase());
    let html = matches.map((f) =>
        `<div data-faculty-name="${escapeHtml(f.faculty_name)}">${escapeHtml(f.faculty_name)}</div>`
    ).join('');
    if (typed.length >= 2 && !hasExact && !usedOnSiblings.has(typed.toLowerCase())) {
        html += `<div class="reg-reldocs-add" data-add-faculty="${escapeHtml(typed)}">Add “${escapeHtml(typed)}” to Settings</div>`;
    }
    if (!html) {
        html = `<div class="reg-reldocs-noresult">${facultyEmptyMessage()}</div>`;
    }
    dd.innerHTML = html;

    dd.querySelectorAll('[data-faculty-name]').forEach(el => {
        el.addEventListener('mousedown', (ev) => {
            ev.preventDefault();
            addSyllabiFaculty(uid, el.dataset.facultyName, true);
        });
    });
    dd.querySelectorAll('[data-add-faculty]').forEach((el) => {
        el.addEventListener('mousedown', (ev) => {
            ev.preventDefault();
            ensureAndAddSyllabiFaculty(uid, el.dataset.addFaculty, true);
        });
    });

    positionFixedDropdown(dd, input);
    dd.style.display = 'block';
}

/**
 * Closes or dismisses the syllabi faculty dropdown.
 *
 * @param {*} uid
 */
function closeSyllabiFacultyDropdown(uid) {
    const dd = document.getElementById('syllabiFacultyDropdown_' + uid);
    if (dd) dd.style.display = 'none';
}

/**
 * Adds syllabi faculty.
 *
 * @param {*} uid
 * @param {*} name
 * @param {*} focusNext
 */
window.addSyllabiFaculty = function (uid, name, focusNext) {
    const state = window.__syllabiFaculty[uid];
    if (!state || !name) return;
    const row = document.querySelector(`#syllabiTableBody tr[data-uid="${uid}"]`);
    const want = String(name).trim();
    if (!want) return;

    // Prefer college-scoped candidates, then full catalog, then free-text (office originator).
    const match = getFacultyCandidates().find(f => f.faculty_name.toLowerCase() === want.toLowerCase())
        || (Array.isArray(allFaculties)
            ? allFaculties.find(f => String(f.faculty_name || '').toLowerCase() === want.toLowerCase())
            : null);
    const facultyName = match ? match.faculty_name : want;
    if (siblingFacultyNames(uid).has(facultyName.toLowerCase())) {
        if (typeof showToast === 'function') {
            showToast('This faculty is already assigned to another copy of this syllabi.', 'error');
        }
        return;
    }
    if (state.mode === 'single') {
        state.selected = [{ label: facultyName }];
    } else {
        if (!state.selected.some(s => s.label.toLowerCase() === facultyName.toLowerCase())) {
            state.selected.push({ label: facultyName });
        }
    }

    closeSyllabiFacultyDropdown(uid);

    const focusForNext = !!focusNext && state.mode === 'multi' && canAddMoreSyllabiFaculty(state);
    syncSyllabiFacultyInputDisplay(uid, { focusForNext, force: true });
    if (row) fillReceivedFromGroup(row);
};

/**
 * Siblings faculty names.
 *
 * @param {*} uid
 */
function siblingFacultyNames(uid) {
    const used = new Set();
    const row = document.querySelector(`#syllabiTableBody tr[data-uid="${uid}"]`);
    if (!row) return used;
    const firstRow = document.querySelector(`#syllabiTableBody tr[data-group="${row.dataset.group}"][data-is-first="true"]`);
    const copies = parseInt(firstRow?.querySelector('.syllabi-merged-copies')?.value || '1', 10);
    if (copies < 2) return used;
    document.querySelectorAll(`#syllabiTableBody tr[data-group="${row.dataset.group}"]`).forEach(tr => {
        if (String(tr.dataset.uid) === String(uid)) return;
        const state = window.__syllabiFaculty[tr.dataset.uid];
        (state?.selected || []).forEach(s => {
            if (s.label) used.add(s.label.toLowerCase());
        });
    });
    return used;
}

/**
 * Renders and synchronizes syllabi faculty chips in the DOM.
 *
 * @param {*} uid
 */
function renderSyllabiFacultyChips(uid) {
    syncSyllabiFacultyInputDisplay(uid);
}

/**
 * Removes specified syllabi faculty picker.
 *
 * @param {*} uid
 */
function removeSyllabiFacultyPicker(uid) {
    delete window.__syllabiFaculty[uid];
    const dd = document.getElementById('syllabiFacultyDropdown_' + uid);
    if (dd) dd.remove();
}

// Close faculty dropdowns on outside click
document.addEventListener('mousedown', function (e) {
    document.querySelectorAll('[id^="syllabiFacultyDropdown_"]').forEach(dd => {
        const uid = dd.id.replace('syllabiFacultyDropdown_', '');
        const wrap = document.getElementById('syllabiFacultyWrap_' + uid);
        const input = document.getElementById('syllabiFacultyInput_' + uid);
        const inside = (wrap && wrap.contains(e.target)) || dd.contains(e.target) || e.target === input;
        if (dd.style.display === 'block' && !inside) {
            dd.style.display = 'none';
        }
    });
});

// Faculty is now its own cell builder, separate from the rest of the per-row cells
function buildSyllabiFacultyTd(uid, mirrorHiddenHTML = '') {
    return `
        <td class="col-shared">
            ${mirrorHiddenHTML}
            ${buildSyllabiFacultyCellHTML(uid)}
        </td>
    `;
}

/**
 * Renders and synchronizes syllabi drf row in the DOM.
 *
 * @param {*} tr
 */
window.syncSyllabiDrfRow = function (tr) {
    if (!tr) return;
    const checkbox = tr.querySelector('.syllabi-drf-availability')
        || tr.querySelector('td.col-step2.syllabi-check-cell input[type="checkbox"]');
    const hidden = tr.querySelector('.syllabi-hidden-toggle[name="syllabiDrfAvailability[]"]');
    if (!checkbox || !hidden) return;

    hidden.value = checkbox.checked ? 'available' : 'not available';
    const enabled = checkbox.checked;

    // Use readOnly (not disabled) so empty DRF fields still POST and keep
    // syllabiDrfDate[] / syllabiDrfNo[] indexes aligned with course rows.
    tr.querySelectorAll('input[name="syllabiDrfNo[]"], input[name="syllabiDrfDate[]"], input[name="syllabiDrfReceived[]"]').forEach(el => {
        el.disabled = false;
        el.readOnly = !enabled;
        el.classList.toggle('is-locked', !enabled);
        if (!enabled) el.value = '';
    });

    const uploadCell = tr.querySelector('.reg-upload-cell');
    const fileInput = tr.querySelector('input[name="syllabiScannedDrf[]"]');
    if (fileInput) {
        fileInput.disabled = false;
        if (!enabled) {
            fileInput.value = '';
            if (uploadCell) {
                uploadCell.classList.remove('reg-upload-cell-success');
                const span = uploadCell.querySelector('span');
                const icon = uploadCell.querySelector('i');
                if (span) span.textContent = 'No file chosen';
                if (icon) icon.className = 'fa-solid fa-cloud-arrow-up';
            }
        }
    }

    if (enabled) {
        const peer = findFirstFilledDrf(tr);
        if (peer) {
            stampEmpty(tr.querySelector('input[name="syllabiDrfDate[]"]'), peer.drfDate);
            stampEmpty(tr.querySelector('input[name="syllabiDrfReceived[]"]'), peer.drfReceived);
            propagateDrfToEmptyRows();
        }
    }
};

// buildSyllabiPerRowCells — per-copy date/time/pages fields
function buildSyllabiPerRowCells(uid) {
    return `
        <td class="col-step1 col-pages"><input type="number" name="syllabiNoPages[]" min="0" placeholder="0" class="syllabi-row-pages" oninput="updateSyllabiTotals()"></td>
        <td class="col-step1 col-date"><input type="date" name="syllabiDateReceived[]" oninput="cascadeSyllabiReceived(this, 'syllabiDateReceived[]')" onchange="cascadeSyllabiReceived(this, 'syllabiDateReceived[]')"></td>
        <td class="col-step1 col-time"><input type="time" name="syllabiTimeReceived[]" oninput="cascadeSyllabiReceived(this, 'syllabiTimeReceived[]')" onchange="cascadeSyllabiReceived(this, 'syllabiTimeReceived[]')"></td>

        <td class="col-step2 syllabi-check-cell">
            <input type="hidden" name="syllabiDrfAvailability[]" value="not available" class="syllabi-hidden-toggle">
            <input type="checkbox" class="syllabi-drf-availability" onchange="syncSyllabiDrfRow(this.closest('tr'))">
        </td>
        <td class="col-step2"><input type="text" name="syllabiDrfNo[]" placeholder="Enter DRF No." readonly class="is-locked"></td>
        <td class="col-step2"><input type="date" name="syllabiDrfDate[]" oninput="cascadeSyllabiField(this, 'syllabiDrfDate[]')" readonly class="is-locked"></td>
        <td class="col-step2"><input type="date" name="syllabiDrfReceived[]" oninput="cascadeSyllabiField(this, 'syllabiDrfReceived[]')" readonly class="is-locked"></td>
        <td class="col-step2">
            <label class="reg-upload-cell">
                <input type="file" name="syllabiScannedDrf[]" accept=".pdf">
                <i class="fa-solid fa-cloud-arrow-up"></i>
                <span>No file chosen</span>
            </label>
        </td>
    `;
}

/** Positions a fixed-position dropdown directly under its input. Since it lives
 *  in document.body, no transformed/filtered ancestor can hijack the fixed positioning. */
function positionFixedDropdown(dropdownEl, inputEl) {
    if (!dropdownEl || !inputEl) return;
    const rect = inputEl.getBoundingClientRect();
    let z = 1;
    let cur = dropdownEl;
    while (cur && cur.nodeType === 1) {
        const cz = parseFloat(window.getComputedStyle(cur).zoom);
        if (Number.isFinite(cz) && cz > 0 && cz !== 1) z *= cz;
        cur = cur.parentElement;
    }
    dropdownEl.style.position = 'fixed';
    dropdownEl.style.top = (rect.bottom / z + 4) + 'px';
    dropdownEl.style.left = (rect.left / z) + 'px';
    dropdownEl.style.width = Math.max(rect.width / z, 160) + 'px';
    dropdownEl.style.maxHeight = '220px';
    dropdownEl.style.overflowY = 'auto';
    dropdownEl.style.zIndex = 9999;
}

// ══════════════════════════════════════════════
// SYLLABI — DATE/TIME + DRF CASCADE (empty-only)
// ══════════════════════════════════════════════

function isCompleteSyllabiDate(val) {
    return /^(19|20|21)\d{2}-\d{2}-\d{2}$/.test(String(val || '').trim());
}
function isCompleteSyllabiTime(val) {
    return /^\d{2}:\d{2}(:\d{2})?$/.test(String(val || '').trim());
}

/** Set value when empty (or previously auto-synced when allowAutoSynced is true). Never overwrites user-edited values. */
function stampEmpty(el, value, allowAutoSynced = false) {
    if (!el || el.disabled || el.readOnly) return false;
    const cur = (el.value || '').trim();
    if (cur !== '' && !(allowAutoSynced && el.dataset.autoSynced === '1')) return false;
    if (value == null || String(value).trim() === '') return false;
    if (el.type === 'date' && !isCompleteSyllabiDate(value)) return false;
    if (el.type === 'time' && !isCompleteSyllabiTime(value)) return false;
    el.value = value;
    el.dataset.autoSynced = '1';
    return true;
}

/**
 * Retrieves and returns first filled received.
 *
 * @param {*} excludeRow
 */
function findFirstFilledReceived(excludeRow) {
    const tbody = document.getElementById('syllabiTableBody');
    if (!tbody) return null;
    for (const tr of tbody.querySelectorAll('tr[data-uid]')) {
        if (excludeRow && tr === excludeRow) continue;
        const date = (tr.querySelector('input[name="syllabiDateReceived[]"]')?.value || '').trim();
        const time = (tr.querySelector('input[name="syllabiTimeReceived[]"]')?.value || '').trim();
        if (date || time) return { date, time, row: tr };
    }
    return null;
}

/**
 * Retrieves and returns first filled drf.
 *
 * @param {*} excludeRow
 */
function findFirstFilledDrf(excludeRow) {
    const tbody = document.getElementById('syllabiTableBody');
    if (!tbody) return null;
    for (const tr of tbody.querySelectorAll('tr[data-uid]')) {
        if (excludeRow && tr === excludeRow) continue;
        const drfDate = (tr.querySelector('input[name="syllabiDrfDate[]"]')?.value || '').trim();
        const drfReceived = (tr.querySelector('input[name="syllabiDrfReceived[]"]')?.value || '').trim();
        if (drfDate || drfReceived) return { drfDate, drfReceived, row: tr };
    }
    return null;
}

/**
 * Propagates received to empty rows.
 *
 * @param {*} source
 */
function propagateReceivedToEmptyRows(source) {
    const filled = source && (source.date || source.time)
        ? source
        : findFirstFilledReceived(source?.row || null);
    if (!filled || (!filled.date && !filled.time)) return;

    const tbody = document.getElementById('syllabiTableBody');
    if (!tbody) return;

    const allowAuto = !!filled.allowAutoSynced;
    tbody.querySelectorAll('tr[data-uid]').forEach(tr => {
        if (filled.row && tr === filled.row) return;
        if (!syllabiGroupIsAvailable(tr.dataset.group)) return;
        if (filled.date && isCompleteSyllabiDate(filled.date)) {
            stampEmpty(tr.querySelector('input[name="syllabiDateReceived[]"]'), filled.date, allowAuto);
        }
        if (filled.time && isCompleteSyllabiTime(filled.time)) {
            stampEmpty(tr.querySelector('input[name="syllabiTimeReceived[]"]'), filled.time, allowAuto);
        }
    });
}

/**
 * Propagates drf to empty rows.
 *
 * @param {*} source
 */
function propagateDrfToEmptyRows(source) {
    // Office-intake stamp must not spill DRF date onto other courses.
    if (window.__syllabiIntakeStampLock) return;
    const filled = source && (source.drfDate || source.drfReceived)
        ? source
        : findFirstFilledDrf(source?.row || null);
    if (!filled || (!filled.drfDate && !filled.drfReceived)) return;

    const tbody = document.getElementById('syllabiTableBody');
    if (!tbody) return;

    tbody.querySelectorAll('tr[data-uid]').forEach(tr => {
        if (filled.row && tr === filled.row) return;
        const cb = tr.querySelector('.syllabi-drf-availability');
        if (cb && !cb.checked) return;
        if (filled.drfDate) stampEmpty(tr.querySelector('input[name="syllabiDrfDate[]"]'), filled.drfDate);
        if (filled.drfReceived) stampEmpty(tr.querySelector('input[name="syllabiDrfReceived[]"]'), filled.drfReceived);
    });
}

/**
 * Stamps group received from peer.
 *
 * @param {*} groupId
 */
function stampGroupReceivedFromPeer(groupId) {
    stampAvailableRowsFromFirstFilled();
}

/**
 * Stamps available rows from first filled.
 */
function stampAvailableRowsFromFirstFilled() {
    const peer = findFirstFilledReceived();
    const date = (peer?.date || '').trim();
    const time = (peer?.time || '').trim();
    if (!date && !time) return;

    const tbody = document.getElementById('syllabiTableBody');
    if (!tbody) return;
    tbody.querySelectorAll('tr[data-uid]').forEach(tr => {
        if (peer.row && tr === peer.row) return;
        if (!syllabiGroupIsAvailable(tr.dataset.group)) return;
        if (date) stampEmpty(tr.querySelector('input[name="syllabiDateReceived[]"]'), date);
        if (time) stampEmpty(tr.querySelector('input[name="syllabiTimeReceived[]"]'), time);
    });
}

/** When any row's DRF Date / Received changes, copy complete values into empty or auto-synced enabled rows. */
window.cascadeSyllabiField = function (input, fieldName) {
    const sourceRow = input?.closest('tr');
    if (!sourceRow) return;
    input.dataset.autoSynced = '0';
    const val = (input.value || '').trim();
    if (!val) return;
    if (input.type === 'date' && !isCompleteSyllabiDate(val)) return;

    const tbody = document.getElementById('syllabiTableBody');
    if (!tbody) return;

    tbody.querySelectorAll('tr[data-uid]').forEach(tr => {
        if (tr === sourceRow) return;
        const cb = tr.querySelector('.syllabi-drf-availability');
        if (cb && !cb.checked) return;
        stampEmpty(tr.querySelector(`input[name="${fieldName}"]`), val, true);
    });
};

/** When adding a new row, fill empty DRF Date/Received from the first filled peer. */
function cascadeDrfToNewRow(newRow) {
    if (!newRow) return;
    const peer = findFirstFilledDrf(newRow);
    if (!peer) return;
    stampEmpty(newRow.querySelector('input[name="syllabiDrfDate[]"]'), peer.drfDate);
    stampEmpty(newRow.querySelector('input[name="syllabiDrfReceived[]"]'), peer.drfReceived);
}

/**
 * Syllabis group is available.
 *
 * @param {*} groupId
 */
function syllabiGroupIsAvailable(groupId) {
    const firstRow = document.querySelector(`#syllabiTableBody tr[data-group="${groupId}"][data-is-first="true"]`);
    return !!firstRow?.querySelector('.syllabi-merged-availability')?.checked;
}

/**
 * Syllabis row has faculty.
 *
 * @param {*} tr
 */
function syllabiRowHasFaculty(tr) {
    const uid = tr?.dataset?.uid;
    const state = uid && window.__syllabiFaculty[uid];
    return !!(state && state.selected && state.selected.length > 0);
}

/**
 * Clears and resets syllabi faculty row.
 *
 * @param {*} tr
 */
function clearSyllabiFacultyRow(tr) {
    const uid = tr.dataset.uid;
    if (!window.__syllabiFaculty[uid]) return;
    window.__syllabiFaculty[uid].selected = [];
    syncSyllabiFacultyInputDisplay(uid, { force: true });
}

/**
 * Sets the syllabi faculty row enabled value.
 *
 * @param {*} tr
 * @param {*} enabled
 */
function setSyllabiFacultyRowEnabled(tr, enabled) {
    const input = tr.querySelector('.syllabi-faculty-input');
    if (input) {
        input.readOnly = false;
        if (tr.dataset.uid) syncSyllabiFacultyInputDisplay(tr.dataset.uid, { force: true });
    }
    tr.querySelectorAll('input[name="syllabiDateReceived[]"], input[name="syllabiTimeReceived[]"]').forEach(el => {
        el.readOnly = !enabled;
        el.classList.toggle('is-locked', !enabled);
        if (!enabled) el.value = '';
    });
}

/**
 * Restores catalog faculties.
 *
 * @param {*} firstRow
 */
function restoreCatalogFaculties(firstRow) {
    if (!firstRow) return;
    let names = [];
    try { names = JSON.parse(firstRow.dataset.catalogFaculty || '[]'); } catch (e) { names = []; }
    if (!names.length) return;

    const copiesInput = firstRow.querySelector('input[name="syllabiCopies[]"]');
    const copies = Math.max(1, parseInt(copiesInput?.value || '1', 10));
    const group = firstRow.dataset.group;

    // Prefer split layout when catalog asks for it, or when copies already > 1.
    const preferSplit = firstRow.dataset.catalogSplit === '1' || copies > 1;

    if (preferSplit && names.length >= 2) {
        const needed = Math.min(Math.max(copies, names.length > 2 ? names.length : 2), names.length);
        if (copiesInput && (parseInt(copiesInput.value, 10) || 1) !== needed) {
            copiesInput.value = String(needed);
            handleCopiesChange(copiesInput);
            return;
        }
        assignSyllabiFacultiesToGroup(group, names, needed);
        return;
    }

    // 1 copy + up to 2 faculty (shared syllabi)
    if (!syllabiRowHasFaculty(firstRow)) {
        ensureFacultyState(firstRow.dataset.uid);
        setSyllabiFacultyMode(firstRow.dataset.uid, 'multi');
        names.slice(0, 2).forEach(name => addSyllabiFaculty(firstRow.dataset.uid, name, false));
    }
}

/** Collect faculty labels currently selected across a course group (preserves order). */
function collectSyllabiGroupFacultyNames(groupId) {
    const names = [];
    const seen = new Set();
    [...document.querySelectorAll(`#syllabiTableBody tr[data-group="${groupId}"]`)]
        .sort((a, b) => parseInt(a.dataset.copyNo) - parseInt(b.dataset.copyNo))
        .forEach(tr => {
            const state = window.__syllabiFaculty[tr.dataset.uid];
            (state?.selected || []).forEach(s => {
                const label = (s.label || '').trim();
                if (!label) return;
                const key = label.toLowerCase();
                if (seen.has(key)) return;
                seen.add(key);
                names.push(label);
            });
        });

    if (names.length) return names;

    const firstRow = document.querySelector(`#syllabiTableBody tr[data-group="${groupId}"][data-is-first="true"]`);
    try {
        return JSON.parse(firstRow?.dataset.catalogFaculty || '[]').filter(Boolean);
    } catch (e) {
        return [];
    }
}

/** Apply faculty to a group: 1 copy = multi (shared), 2+ copies = 1 faculty per row. */
function assignSyllabiFacultiesToGroup(groupId, names, copies) {
    const rows = [...document.querySelectorAll(`#syllabiTableBody tr[data-group="${groupId}"]`)]
        .sort((a, b) => parseInt(a.dataset.copyNo) - parseInt(b.dataset.copyNo));
    if (!rows.length) return;

    const list = (names || []).map(n => String(n).trim()).filter(Boolean);
    const mode = copies <= 1 ? 'multi' : 'single';

    rows.forEach(tr => {
        ensureFacultyState(tr.dataset.uid);
        const state = window.__syllabiFaculty[tr.dataset.uid];
        if (state) state.selected = [];
        setSyllabiFacultyMode(tr.dataset.uid, mode);
    });

    if (mode === 'multi') {
        list.slice(0, 2).forEach(name => addSyllabiFaculty(rows[0].dataset.uid, name, false));
        return;
    }

    rows.forEach((tr, i) => {
        if (list[i]) addSyllabiFaculty(tr.dataset.uid, list[i], false);
    });
}

/**
 * Renders and synchronizes syllabi availability in the DOM.
 *
 * @param {*} groupId
 */
window.syncSyllabiAvailability = function (groupId) {
    const firstRow = document.querySelector(`#syllabiTableBody tr[data-group="${groupId}"][data-is-first="true"]`);
    if (!firstRow) return;
    const enabled = syllabiGroupIsAvailable(groupId);
    restoreCatalogFaculties(firstRow);
    document.querySelectorAll(`#syllabiTableBody tr[data-group="${groupId}"]`).forEach(tr => {
        setSyllabiFacultyRowEnabled(tr, enabled);
    });
    if (enabled) {
        stampAvailableRowsFromFirstFilled();
    }
};

/** When a date/time changes, copy complete values into empty or previously auto-synced available rows. */
window.cascadeSyllabiReceived = function (input, fieldName) {
    const sourceRow = input?.closest('tr');
    if (!sourceRow) return;
    input.dataset.autoSynced = '0';
    const isDate = fieldName === 'syllabiDateReceived[]' || input.name === 'syllabiDateReceived[]';
    const isTime = fieldName === 'syllabiTimeReceived[]' || input.name === 'syllabiTimeReceived[]';
    const val = (input.value || '').trim();
    if (isDate) {
        if (!isCompleteSyllabiDate(val)) return;
        propagateReceivedToEmptyRows({ date: val, time: '', row: sourceRow, allowAutoSynced: true });
        return;
    }
    if (isTime) {
        if (!isCompleteSyllabiTime(val)) return;
        propagateReceivedToEmptyRows({ date: '', time: val, row: sourceRow, allowAutoSynced: true });
        return;
    }
    const date = (sourceRow.querySelector('input[name="syllabiDateReceived[]"]')?.value || '').trim();
    const time = (sourceRow.querySelector('input[name="syllabiTimeReceived[]"]')?.value || '').trim();
    propagateReceivedToEmptyRows({
        date: isCompleteSyllabiDate(date) ? date : '',
        time: isCompleteSyllabiTime(time) ? time : '',
        row: sourceRow,
        allowAutoSynced: true,
    });
};

/**
 * Populates received from group in the interface.
 *
 * @param {*} tr
 */
function fillReceivedFromGroup(tr) {
    if (!tr || !syllabiGroupIsAvailable(tr.dataset.group)) return;
    stampAvailableRowsFromFirstFilled();
}

/** Update the total copies AND total pages display below the syllabi table. */
function updateSyllabiTotals() {
    let totalCopies = 0;
    document.querySelectorAll('#syllabiTableBody tr:not(.is-year-filtered-out) .syllabi-merged-copies').forEach(inp => {
        totalCopies += parseInt(inp.value) || 0;
    });
    const copiesEl = document.getElementById('totalSyllabiCopies');
    if (copiesEl) copiesEl.textContent = totalCopies;

    let totalPages = 0;
    document.querySelectorAll('#syllabiTableBody tr:not(.is-year-filtered-out) .syllabi-row-pages, #syllabiTableBody tr:not(.is-year-filtered-out) .syllabi-merged-pages').forEach(inp => {
        totalPages += parseInt(inp.value) || 0;
    });
    const pagesEl = document.getElementById('totalSyllabiPages');
    if (pagesEl) pagesEl.textContent = totalPages;

    // NEW: feed the total into the Masterlist "No. of Pages" field
    if (window.__isSyllabiMode) {
        const mlPages = document.getElementById('masterlistNoOfPages');
        if (mlPages) {
            mlPages.value = totalPages;
            mlPages.readOnly = true;
            mlPages.style.background = '#f8fafc';
            mlPages.style.cursor = 'not-allowed';
        }
    }
}

/**
 * Binds and registers syllabi row file inputs event listeners.
 *
 * @param {*} tr
 */
function bindSyllabiRowFileInputs(tr) {
    tr.querySelectorAll('.reg-upload-cell input[type="file"]').forEach(fileInput => {
        const cell = fileInput.closest('.reg-upload-cell');
        fileInput.dataset.bound = "true";
        fileInput.addEventListener('change', function () {
            processUploadCellFile(this, cell);
            if (this.files && this.files[0]) {
                const cb = tr.querySelector('.syllabi-drf-availability');
                if (cb && !cb.checked) {
                    cb.checked = true;
                    syncSyllabiDrfRow(tr);
                }
            }
        });
    });
    syncSyllabiDrfRow(tr);
}

/** First row of a course group — holds the merged (rowspan) Course/Availability/Copies cells. */
function buildSyllabiGroupFirstRow(groupId, rowspan) {
    const tr = document.createElement("tr");
    tr.style.animation = "fadeSlideUp 0.25s ease";
    tr.dataset.group = groupId;
    tr.dataset.copyNo = 1;
    tr.dataset.isFirst = "true";
    const uid = ++syllabiRowUidCounter;
    tr.dataset.uid = uid;

    tr.innerHTML = `
        <td class="col-pinned" rowspan="${rowspan}">
            <input type="text" class="syllabi-merged-course-display" readonly disabled tabindex="-1"
                placeholder="Course name" title="From Settings → Course Names">
            <input type="hidden" name="syllabiCourseName[]" class="syllabi-merged-course"
                oninput="syncSyllabiMergedFields('${groupId}')">
            <input type="hidden" name="syllabiRowProgramId[]" class="syllabi-merged-program-id" value="">
            <select name="syllabiYearLevel[]" class="syllabi-merged-year" hidden aria-hidden="true" tabindex="-1"
                onchange="onSyllabiRowYearChanged(this)">
                ${syllabiYearLevelOptionsHtml('')}
            </select>
        </td>
        <td class="col-pinned col-code" rowspan="${rowspan}">
            <input type="text" class="syllabi-merged-code-display" readonly disabled tabindex="-1" placeholder="Code">
            <input type="hidden" name="syllabiCourseCode[]" class="syllabi-merged-code"
                oninput="syncSyllabiMergedFields('${groupId}')">
        </td>
        <td class="col-step1 col-avail" rowspan="${rowspan}">
            <input type="hidden" name="syllabiAvailability[]" value="not available" class="syllabi-merged-availability-hidden">
            <label class="reg-checkbox-wrap">
                <input type="checkbox" class="syllabi-merged-availability" onchange="syncSyllabiMergedFields('${groupId}'); syncSyllabiAvailability('${groupId}')">
            </label>
        </td>
        <td class="col-step1 col-copies" rowspan="${rowspan}">
            <input type="number" name="syllabiCopies[]" min="1" value="1"
                class="syllabi-merged-copies" oninput="handleCopiesChange(this)">
        </td>
        ${buildSyllabiFacultyTd(uid)}
        ${buildSyllabiPerRowCells(uid)}
        <td class="col-pinned col-actions" rowspan="${rowspan}">
            <button type="button" class="reg-row-del" onclick="removeSyllabiGroup('${groupId}')" title="Remove course">
                <i class="fa-solid fa-trash-can"></i>
            </button>
        </td>
    `;

    bindSyllabiRowFileInputs(tr);
    initSyllabiFacultyPicker(uid, 'multi', tr);
    setSyllabiFacultyRowEnabled(tr, false);
    return tr;
}

/**
 * Builds syllabi continuation row.
 *
 * @param {*} groupId
 * @param {*} copyNo
 */
function buildSyllabiContinuationRow(groupId, copyNo) {
    const tr = document.createElement("tr");
    tr.style.animation = "fadeSlideUp 0.25s ease";
    tr.dataset.group = groupId;
    tr.dataset.copyNo = copyNo;
    const uid = ++syllabiRowUidCounter;
    tr.dataset.uid = uid;

    const mirrors = `
        <input type="hidden" name="syllabiCourseName[]" class="syllabi-mirror-course">
        <input type="hidden" name="syllabiRowProgramId[]" class="syllabi-mirror-program-id">
        <input type="hidden" name="syllabiCourseCode[]" class="syllabi-mirror-code">
        <input type="hidden" name="syllabiYearLevel[]" class="syllabi-mirror-year">
        <input type="hidden" name="syllabiAvailability[]" value="0" class="syllabi-mirror-availability">
        <input type="hidden" name="syllabiCopies[]" class="syllabi-mirror-copies">
    `;

    tr.innerHTML = buildSyllabiFacultyTd(uid, mirrors) + buildSyllabiPerRowCells(uid);
    bindSyllabiRowFileInputs(tr);
    initSyllabiFacultyPicker(uid, 'single', tr);
    setSyllabiFacultyRowEnabled(tr, false);
    return tr;
}

/**
 * Autosizes syllabi course.
 *
 * @param {*} el
 */
function autosizeSyllabiCourse(el) {
    el.style.height = 'auto';
    el.style.height = el.scrollHeight + 'px';
}

/**
 * Renders and synchronizes syllabi merged fields in the DOM.
 *
 * @param {*} groupId
 */
window.syncSyllabiMergedFields = function (groupId) {
    const firstRow = document.querySelector(`#syllabiTableBody tr[data-group="${groupId}"][data-is-first="true"]`);
    if (!firstRow) return;

    const courseVal = firstRow.querySelector('.syllabi-merged-course')?.value || firstRow.querySelector('.syllabi-merged-course-display')?.value || '';
    const programIdVal = firstRow.querySelector('.syllabi-merged-program-id')?.value || firstRow.dataset.programId || '';
    const codeVal = firstRow.querySelector('.syllabi-merged-code')?.value || firstRow.querySelector('.syllabi-merged-code-display')?.value || '';
    const yearVal = firstRow.querySelector('.syllabi-merged-year')?.value || '';
    const pidHidden = firstRow.querySelector('.syllabi-merged-program-id');
    if (pidHidden && programIdVal) pidHidden.value = programIdVal;
    const availCheckbox = firstRow.querySelector('.syllabi-merged-availability');
    const availHidden = firstRow.querySelector('.syllabi-merged-availability-hidden');
    availHidden.value = availCheckbox.checked ? 'available' : 'not available';
    const copiesVal = firstRow.querySelector('.syllabi-merged-copies').value;

    // Keep the visible readonly fields in sync with posted hiddens.
    const courseDisplay = firstRow.querySelector('.syllabi-merged-course-display');
    const codeDisplay = firstRow.querySelector('.syllabi-merged-code-display');
    if (courseDisplay && courseVal) {
        courseDisplay.value = courseVal;
        courseDisplay.setAttribute('value', courseVal);
        courseDisplay.title = courseVal;
    }
    if (codeDisplay && codeVal) {
        codeDisplay.value = codeVal;
        codeDisplay.setAttribute('value', codeVal);
        codeDisplay.title = codeVal;
    }

    document.querySelectorAll(`#syllabiTableBody tr[data-group="${groupId}"]:not([data-is-first="true"])`)
        .forEach(row => {
            const mc = row.querySelector('.syllabi-mirror-course');
            const mpid = row.querySelector('.syllabi-mirror-program-id');
            const mcode = row.querySelector('.syllabi-mirror-code');
            const my = row.querySelector('.syllabi-mirror-year');
            const ma = row.querySelector('.syllabi-mirror-availability');
            const mp = row.querySelector('.syllabi-mirror-copies');
            if (mc) mc.value = courseVal;
            if (mpid) mpid.value = programIdVal;
            if (mcode) mcode.value = codeVal;
            if (my) my.value = yearVal;
            if (ma) ma.value = availHidden.value;
            if (mp) mp.value = copiesVal;
        });

    updateSyllabiTotals();
};

/**
 * Adds syllabi row.
 */
window.addSyllabiRow = function () {
    const tbody = document.getElementById("syllabiTableBody");
    if (!tbody) return;
    tbody.querySelectorAll('tr.syllabi-empty-hint').forEach(tr => tr.remove());
    syllabiGroupCounter++;
    const newRow = buildSyllabiGroupFirstRow("g" + syllabiGroupCounter, 1);
    tbody.appendChild(newRow);
    cascadeDrfToNewRow(newRow);
    syncSyllabiAvailability(newRow.dataset.group);
    updateSyllabiTotals();
    applySyllabiSectionLabel();
    refreshSyllabiYearLevelsFromRows();
};

/**
 * Removes specified syllabi group.
 *
 * @param {*} groupId
 */
window.removeSyllabiGroup = function (groupId) {
    document.querySelectorAll(`#syllabiTableBody tr[data-group="${groupId}"]`).forEach(r => {
        removeSyllabiFacultyPicker(r.dataset.uid);
        r.remove();
    });
    updateSyllabiTotals();
    refreshSyllabiYearLevelsFromRows();
};

// ══════════════════════════════════════════════
// COPY SPLITTING — driven only by the No. Copies field
// ══════════════════════════════════════════════
window.handleCopiesChange = function (input) {
    const firstRow = input.closest("tr");
    const group = firstRow.dataset.group;
    const desired = Math.max(1, parseInt(input.value) || 1);
    input.value = desired;

    // Keep current faculty list before rows/modes are rebuilt.
    const preservedFaculty = collectSyllabiGroupFacultyNames(group);

    let groupRows = [...document.querySelectorAll(`#syllabiTableBody tr[data-group="${group}"]`)]
        .sort((a, b) => parseInt(a.dataset.copyNo) - parseInt(b.dataset.copyNo));

    if (desired > groupRows.length) {
        let lastRow = groupRows[groupRows.length - 1];
        for (let i = groupRows.length + 1; i <= desired; i++) {
            const newRow = buildSyllabiContinuationRow(group, i);
            lastRow.after(newRow);
            cascadeDrfToNewRow(newRow);
            lastRow = newRow;
        }
    } else if (desired < groupRows.length) {
        for (let i = groupRows.length; i > desired; i--) {
            removeSyllabiFacultyPicker(groupRows[i - 1].dataset.uid);
            groupRows[i - 1].remove();
        }
    }

    firstRow.querySelectorAll('[rowspan]').forEach(td => td.setAttribute('rowspan', desired));

    // 1 copy → shared multi-faculty; 2+ copies → one faculty per row
    firstRow.dataset.catalogSplit = desired > 1 ? '1' : '0';
    assignSyllabiFacultiesToGroup(group, preservedFaculty, desired);

    syncSyllabiMergedFields(group);
    syncSyllabiAvailability(group);
    updateSyllabiTotals();
};

// ══════════════════════════════════════════════
// OFFICE SEARCH (Retrieval / Distribution)
// ══════════════════════════════════════════════
window.handleSearch = function (input, resultsId, bodyId, totalId) {
    const dropdown = document.getElementById(resultsId);
    if (!dropdown) return;

    const rawQ = String(input.value || '').trim();
    const selected = new Set(getSelectedOfficeIds(bodyId));
    const filtered = filterOffices(rawQ)
        .filter((o) => !selected.has(String(o.office_id)));

    if (rawQ.length < 1) {
        dropdown.style.display = "none";
        return;
    }

    if (filtered.length === 0) {
        dropdown.innerHTML = '<div class="reg-office-sugg-empty"><i class="fa-regular fa-building" aria-hidden="true"></i><span>No matching offices found</span></div>';
        dropdown.style.display = "block";
        return;
    }

    const escRe = (s) => String(s || '').replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    const highlight = (text) => {
        const str = String(text || '');
        if (!rawQ) return escapeHtml(str);
        const re = new RegExp('(' + escRe(rawQ) + ')', 'ig');
        return str.split(re).map((part, idx) => (
            idx % 2 === 1
                ? '<mark class="reg-office-sugg-mark">' + escapeHtml(part) + '</mark>'
                : escapeHtml(part)
        )).join('');
    };

    const headHtml = '<div class="reg-office-sugg-head">'
        + '<span>Suggested offices</span>'
        + '<span class="reg-office-sugg-count">' + filtered.length + ' ' + (filtered.length === 1 ? 'match' : 'matches') + '</span>'
        + '</div>';

    const itemsHtml = filtered.map((o) => {
        const safeJsName = escapeHtml(o.office_name).replace(/'/g, '&#39;');
        const codeHtml = o.office_code
            ? '<span class="reg-office-sugg-code">' + highlight(o.office_code) + '</span>'
            : '';
        return '<button type="button" class="reg-office-sugg-item" onmousedown="event.preventDefault(); addOffice(' + Number(o.office_id) + ", '" + safeJsName + "', '" + bodyId + "', '" + totalId + "', '" + resultsId + "')\">"
            + '<span class="reg-office-sugg-left">'
            + '<span class="reg-office-sugg-icon" aria-hidden="true"><i class="fa-regular fa-building"></i></span>'
            + '<span class="reg-office-sugg-name">' + highlight(o.office_name) + '</span>'
            + '</span>'
            + '<span class="reg-office-sugg-right">'
            + codeHtml
            + '<span class="reg-office-sugg-add" aria-hidden="true"><i class="fa-solid fa-plus"></i></span>'
            + '</span>'
            + '</button>';
    }).join('');

    dropdown.innerHTML = headHtml + '<div class="reg-office-sugg-list">' + itemsHtml + '</div>';
    dropdown.style.display = "block";
};

/**
 * Adds office.
 *
 * @param {*} officeId
 * @param {*} officeName
 * @param {*} bodyId
 * @param {*} totalId
 * @param {*} resultsId
 */
window.addOffice = function (officeId, officeName, bodyId, totalId, resultsId) {
    if (bodyId === 'distBody' && typeof isDistOfficesLockedFromDrf === 'function' && isDistOfficesLockedFromDrf()) {
        if (typeof showToast === 'function') {
            showToast(window.__distOfficesLockMessage || 'Distribution offices from the DRF cannot be changed.', 'warning');
        }
        return;
    }
    const tbody = document.getElementById(bodyId);
    const dropdown = document.getElementById(resultsId);
    if (!tbody) return;

    const isRetrieval = bodyId === "retrievalBody";
    const officeNameAttr = isRetrieval ? "retrievalOffice[]" : "distOffice[]";
    const copiesNameAttr = isRetrieval ? "retrievalCopies[]" : "distCopies[]";

    const emptyRow = tbody.querySelector(".reg-empty-row");
    if (emptyRow) emptyRow.remove();

    const existingInputs = tbody.querySelectorAll('input[type="hidden"]');
    for (const inp of existingInputs) {
        if (inp.value == officeId) {
            if (dropdown) {
                dropdown.style.display = "none";
                dropdown.parentElement.querySelector("input[type='text']").value = "";
            }
            const existingRow = inp.closest("tr");
            existingRow.style.animation = "none";
            existingRow.offsetHeight;
            existingRow.style.animation = "flashRow 0.6s ease";
            return;
        }
    }

    if (isRetrieval) {
        seedRetrievalOfficeRow(bodyId, totalId, officeId, officeName, 1, 'pending');
        updateTotal(totalId, bodyId);
        if (dropdown) {
            dropdown.style.display = "none";
            const searchInput = dropdown.parentElement?.querySelector("input[type='text']");
            if (searchInput) searchInput.value = "";
        }
        refreshOfficeSeeMore(bodyId);
        return;
    }

    const tr = document.createElement("tr");
    tr.className = "reg-office-added";
    if (!isRetrieval) tr.draggable = true;
    if (!isRetrieval && typeof buildDistOfficeRowHTML === 'function') {
        tr.innerHTML = buildDistOfficeRowHTML(officeId, officeName, 1, totalId);
    } else {
        tr.innerHTML = `
        ${!isRetrieval ? `<td class="reg-dist-check-cell">
            <input type="checkbox" class="dist-office-check" onchange="onDistOfficeCheckChange()" title="Select to reorder">
        </td>` : ''}
        <td>
            <input type="hidden" name="${officeNameAttr}" value="${officeId}">
            <div class="reg-office-name">
                ${!isRetrieval ? '<span class="reg-dist-drag-handle" title="Drag to reorder"><i class="fa-solid fa-grip-vertical"></i></span>' : ''}
                <div class="reg-office-icon"><i class="fa-solid fa-building"></i></div>
                <span class="reg-office-text">${escapeHtml(officeName)}</span>
            </div>
        </td>
        <td style="text-align: center;">
            <input type="number" name="${copiesNameAttr}" value="1" min="1" oninput="updateTotal('${totalId}')">
        </td>
        <td>
            <button type="button" class="btn-remove" onclick="removeOffice(this, '${totalId}', '${bodyId}')">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </td>
    `;
    }
    tbody.appendChild(tr);

    updateTotal(totalId, bodyId);
    if (dropdown) {
        dropdown.style.display = "none";
        const searchInput = dropdown.parentElement?.querySelector("input[type='text']");
        if (searchInput) searchInput.value = "";
    }
    if (bodyId === 'distBody') syncDistClusterChipState();
    refreshOfficeSeeMore(bodyId);
};

/**
 * Removes specified office.
 *
 * @param {*} btn
 * @param {*} totalId
 * @param {*} bodyId
 */
window.removeOffice = function (btn, totalId, bodyId) {
    if (bodyId === 'retrievalBody') {
        return;
    }
    if (bodyId === 'distBody' && typeof isDistOfficesLockedFromDrf === 'function' && isDistOfficesLockedFromDrf()) {
        if (typeof showToast === 'function') {
            showToast(window.__distOfficesLockMessage || 'Distribution offices from the DRF cannot be removed.', 'warning');
        }
        return;
    }
    const tr = btn.closest("tr");
    if (bodyId === 'distBody') {
        maybeRestoreDistOfficeToRetrieval(tr);
    }
    tr.style.opacity = "0";
    tr.style.transform = "translateX(20px)";
    tr.style.transition = "all 0.2s ease";

    setTimeout(() => {
        tr.remove();
        updateTotal(totalId, bodyId);
        const tbody = document.getElementById(bodyId);
        if (tbody && tbody.querySelectorAll("tr").length === 0) {
            tbody.innerHTML = emptyOfficeRowHTML(bodyId);
        }
        if (bodyId === 'distBody') syncDistClusterChipState();
        refreshOfficeSeeMore(bodyId);
    }, 200);
};

/**
 * Renders and synchronizes total in the DOM.
 *
 * @param {*} totalId
 * @param {*} bodyId
 */
window.updateTotal = function (totalId, bodyId) {
    const totalEl = document.getElementById(totalId);
    if (!totalEl) return;

    let sum = 0;
    if (bodyId) {
        const tbody = document.getElementById(bodyId);
        if (tbody) {
            tbody.querySelectorAll('input[type="number"]').forEach(input => {
                sum += parseInt(input.value) || 0;
            });
        }
    } else {
        const table = totalEl.closest("table");
        if (table) {
            table.querySelectorAll('tbody input[type="number"]').forEach(input => {
                sum += parseInt(input.value) || 0;
            });
        }
    }
    totalEl.textContent = sum;
};

// ══════════════════════════════════════════════
// OFFICE TABLE SEE MORE (Distribution / Retrieval)
// ══════════════════════════════════════════════
const OFFICE_SEE_MORE_MIN = 2;

/**
 * Offices see more btn for body.
 *
 * @param {*} bodyId
 */
function officeSeeMoreBtnForBody(bodyId) {
    if (bodyId === 'distBody') return document.getElementById('distSeeMore');
    if (bodyId === 'retrievalBody') return document.getElementById('retrievalSeeMore');
    return null;
}

/**
 * Offices wrap for body.
 *
 * @param {*} bodyId
 */
function officeWrapForBody(bodyId) {
    if (bodyId === 'distBody') return document.getElementById('distOfficeWrap');
    if (bodyId === 'retrievalBody') return document.getElementById('retrievalOfficeWrap');
    return null;
}

/**
 * Renders and synchronizes office see more in the DOM.
 *
 * @param {*} bodyId
 */
window.refreshOfficeSeeMore = function (bodyId) {
    const bodies = bodyId ? [bodyId] : ['distBody', 'retrievalBody'];
    bodies.forEach((id) => {
        const tbody = document.getElementById(id);
        const wrap = officeWrapForBody(id);
        const btn = officeSeeMoreBtnForBody(id);
        if (!tbody || !wrap || !btn) return;
        const count = tbody.querySelectorAll('tr.reg-office-added').length;
        if (count > OFFICE_SEE_MORE_MIN) {
            btn.classList.add('is-visible');
            const expanded = wrap.classList.contains('is-expanded');
            if (!expanded) wrap.classList.add('is-collapsed');
            btn.innerHTML = expanded
                ? '<i class="fa-solid fa-chevron-up"></i> See less'
                : ('<i class="fa-solid fa-chevron-down"></i> See more (' + (count - OFFICE_SEE_MORE_MIN) + ' more)');
        } else {
            btn.classList.remove('is-visible');
            wrap.classList.remove('is-collapsed', 'is-expanded');
            btn.innerHTML = 'See more';
        }
    });
};

/**
 * Toggles or switches office see more.
 *
 * @param {*} btn
 */
window.toggleOfficeSeeMore = function (btn) {
    const wrapId = btn.getAttribute('data-office-wrap');
    const wrap = document.getElementById(wrapId);
    if (!wrap) return;
    const bodyId = wrap.getAttribute('data-office-body');
    if (wrap.classList.contains('is-expanded')) {
        wrap.classList.remove('is-expanded');
        wrap.classList.add('is-collapsed');
    } else {
        wrap.classList.add('is-expanded');
        wrap.classList.remove('is-collapsed');
    }
    refreshOfficeSeeMore(bodyId);
};

document.addEventListener('DOMContentLoaded', function () {
    refreshOfficeSeeMore();
});
} /* end __dcsRegisterScriptLoaded guard */
</script>
@include('pages.dcs.register.partials.dist-office-groups-script')
@include('pages.dcs.register.partials.scan-name-preview')
<script src="{{ asset('js/dcs/register-draft-guard.js') }}?v={{ filemtime(public_path('js/dcs/register-draft-guard.js')) }}"></script>
<script src="{{ asset('js/dcs/register-drf-no-unique.js') }}"></script>
<script src="{{ asset('js/dcs/register-number-suggest.js') }}?v={{ filemtime(public_path('js/dcs/register-number-suggest.js')) }}"></script>
