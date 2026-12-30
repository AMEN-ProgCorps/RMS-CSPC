{{--
  DCS PAGE: Office edit DCN
  FILE: resources/views/pages/dcs/office/dcn-edit.blade.php
  DEBUG: OfficeIntakeHelper::updateDcn
--}}
<?php

/**
 * DCS file: Edit an office DCN while it is still editable.
 */

use App\Helpers\OfficeIntakeHelper;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
    #[Locked]
    public int $id;

    /**
     * Initializes component state, authorization gates, and default configurations.
     *
     * @param mixed $id
     *
     * @return void
     */
    public function mount($id): void
    {
        OfficeIntakeHelper::assertCanAccessIntake();
        $this->id = (int) $id;
        abort_unless(OfficeIntakeHelper::canOfficeEditIntake('dcn', $this->id), 403, OfficeIntakeHelper::IMMUTABLE_MESSAGE);
    }

    /**
     * Supplies view data, query collections, and metrics to the Blade template.
     * @return array
     */
    public function with(): array
    {
        abort_unless(OfficeIntakeHelper::canOfficeEditIntake('dcn', $this->id), 403, OfficeIntakeHelper::IMMUTABLE_MESSAGE);
        $dcn = OfficeIntakeHelper::findOfficeDcn($this->id);
        abort_unless($dcn, 404);

        $dept = OfficeIntakeHelper::parseDepartmentDate($dcn);
        $office = OfficeIntakeHelper::currentUserOfficeForDcn();

        $lockedPrevDocNo = trim((string) ($dcn->previous_document_no ?: $dcn->document_no ?: ''));
        $lockedDocNo = trim((string) ($dcn->document_no ?: $lockedPrevDocNo));
        $selectedDoc = [
            'document_no' => $lockedPrevDocNo !== '' ? $lockedPrevDocNo : '—',
            'new_document_no' => ($lockedDocNo !== '' && strcasecmp($lockedDocNo, $lockedPrevDocNo) !== 0) ? $lockedDocNo : '',
            'title' => trim((string) ($dcn->document_title ?? '')) ?: '—',
            'originator' => trim((string) ($dcn->originator_name ?? '')) ?: '—',
            'doc_type' => '—',
            'revise_no' => null,
            'file_url' => null,
            'file_name' => null,
        ];
        if (
            $lockedPrevDocNo !== ''
            && \Illuminate\Support\Facades\Schema::hasTable('dcs_masterlist_registration')
            && \Illuminate\Support\Facades\Schema::hasTable('dcs_document_requests')
        ) {
            $originDisplay = \App\Helpers\RegisterQueryHelper::masterlistOriginatorNameSql('ml');
            $mlQuery = \Illuminate\Support\Facades\DB::table('dcs_masterlist_registration as ml')
                ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                ->leftJoin('dcs_doc_types as dt', 'dt.id', '=', 'dr.doc_type_id')
                ->leftJoin('dcs_doc_types as st', 'st.id', '=', 'dr.sub_type_id')
                ->whereRaw('LOWER(TRIM(ml.doc_no)) = ?', [mb_strtolower($lockedPrevDocNo)]);
            \App\Helpers\RegisterQueryHelper::applyNotDeleted($mlQuery, 'dr');
            \App\Helpers\RegisterQueryHelper::applyExcludeDrafts($mlQuery, 'dr');
            \App\Helpers\RegisterQueryHelper::applyExcludeOfficeIntakeRequests($mlQuery, 'dr');
            $ml = $mlQuery
                ->orderByDesc('ml.revise_no')
                ->orderByDesc('ml.id')
                ->first([
                    'ml.doc_no',
                    'ml.doc_title',
                    'ml.revise_no',
                    'ml.scanned_masterlist',
                    \Illuminate\Support\Facades\DB::raw($originDisplay . ' as originator_label'),
                    'dt.doc_type_name as doc_type_name',
                    'st.doc_type_name as sub_type_name',
                ]);
            if ($ml) {
                if (trim((string) ($ml->doc_title ?? '')) !== '') {
                    $selectedDoc['title'] = trim((string) $ml->doc_title);
                }
                if (trim((string) ($ml->originator_label ?? '')) !== '') {
                    $selectedDoc['originator'] = trim((string) $ml->originator_label);
                }
                $typeParts = array_values(array_filter([
                    trim((string) ($ml->doc_type_name ?? '')),
                    trim((string) ($ml->sub_type_name ?? '')),
                ]));
                if ($typeParts !== []) {
                    $selectedDoc['doc_type'] = implode(' · ', $typeParts);
                }
                if ($ml->revise_no !== null && $ml->revise_no !== '') {
                    $selectedDoc['revise_no'] = (int) $ml->revise_no;
                }
                $scanPath = trim((string) ($ml->scanned_masterlist ?? ''));
                if ($scanPath !== '') {
                    $scanUrl = \App\Helpers\RegisterQueryHelper::scanUrl($scanPath);
                    if ($scanUrl) {
                        $selectedDoc['file_url'] = $scanUrl;
                        $selectedDoc['file_name'] = basename(str_replace('\\', '/', $scanPath));
                    }
                }
            }
        }

        $linkedDrfId = OfficeIntakeHelper::findLinkedDrfIdForOfficeDcn((int) $dcn->id);
        $canEditLinkedDrf = $linkedDrfId && OfficeIntakeHelper::canOfficeEditIntake('drf', (int) $linkedDrfId);

        return [
            'dcn' => $dcn,
            'selectedDoc' => $selectedDoc,
            'linkedDrfId' => $linkedDrfId,
            'canEditLinkedDrf' => $canEditLinkedDrf,
            'userOfficeId' => $office['id'],
            'userOfficeCode' => $office['code'],
            'userOfficeName' => $office['name'],
            'userOfficeLabel' => $office['label'] !== '' ? $office['label'] : 'Your office',
            'departmentDate' => old('departmentDate', $dept['date_iso'] ?? ''),
            'editReason' => trim((string) ($dcn->edit_unlock_reason ?? '')),
        ];
    }
}; ?>

<div class="ofi-page">
    <div class="ofi-inner">
        <div class="ofi-toolbar">
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <a href="{{ route('dcs.office.dcn.show', $dcn->id, absolute: false) }}" class="reg-btn reg-btn-cancel">
                    <i class="fa-solid fa-arrow-left"></i> Back
                </a>
                @if(!empty($linkedDrfId))
                    @if(!empty($canEditLinkedDrf))
                        <a href="{{ route('dcs.office.drf.edit', $linkedDrfId, absolute: false) }}" class="reg-btn reg-btn-save">
                            <i class="fa-solid fa-pen"></i> Edit linked DRF
                        </a>
                    @else
                        <a href="{{ route('dcs.office.drf.show', $linkedDrfId, absolute: false) }}" class="reg-btn reg-btn-cancel">
                            <i class="fa-solid fa-file-lines"></i> View linked DRF
                        </a>
                    @endif
                @endif
            </div>
            <p class="ofi-toolbar-hint">Update the flagged fields below and save to resubmit to RFIU. Editing will lock again after saving.</p>
        </div>

        @php
            $nonOriginRejReason = trim((string) ($dcn->non_origin_rejection_reason ?? ''));
            $isNonOriginRejected = strtolower(trim((string) ($dcn->non_origin_approval_status ?? ''))) === 'rejected';
        @endphp
        @if($isNonOriginRejected && $nonOriginRejReason !== '')
            <div class="ofi-review-callout is-rejected" role="status">
                <div class="ofi-review-callout-icon">
                    <i class="fa-solid fa-circle-xmark" aria-hidden="true"></i>
                </div>
                <div class="ofi-review-callout-body">
                    <div class="ofi-review-callout-head">
                        <strong>Non-Originating Revision Rejected</strong>
                    </div>
                    <p>{!! \App\Helpers\OfficeIntakeHelper::linkifyHtml($nonOriginRejReason) !!}</p>
                </div>
            </div>
        @endif
        @if($editReason !== '')
            <div class="ofi-review-callout is-correction" role="status">
                <div class="ofi-review-callout-icon">
                    <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
                </div>
                <div class="ofi-review-callout-body">
                    <div class="ofi-review-callout-head">
                        <strong>RFIU Requested Corrections</strong>
                        @if(! empty($dcn->edit_unlocked_at))
                            <span class="ofi-review-callout-time">
                                <i class="fa-regular fa-clock" aria-hidden="true"></i>
                                {{ \Carbon\Carbon::parse($dcn->edit_unlocked_at)->timezone('Asia/Manila')->format('M d, Y g:i A') }}
                            </span>
                        @endif
                    </div>
                    <p>{!! \App\Helpers\OfficeIntakeHelper::linkifyHtml($editReason) !!}</p>
                </div>
            </div>
        @endif

        @if($errors->any())
            <div class="ofi-alert err">
                <ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" action="{{ route('dcs.office.dcn.update', $dcn->id, absolute: false) }}" id="ofiDcnForm" data-except-dcn="{{ (int) $dcn->id }}">
            @csrf
            @method('PUT')
            @php
                $lockedPrevDocNo = trim((string) ($dcn->previous_document_no ?: $dcn->document_no ?: ''));
                $lockedDocNo = trim((string) ($dcn->document_no ?: $lockedPrevDocNo));
            @endphp
            <input type="hidden" name="documentNo" value="{{ old('documentNo', $lockedDocNo) }}">
            <section class="reg-card ofi-dcn-locked-doc-card">
                <div class="reg-card-header">
                    <span>Document being revised</span>
                    <span class="ofi-form-code-badge"><i class="fa-solid fa-lock" aria-hidden="true"></i> Locked</span>
                </div>
                <div class="reg-card-body">
                    <div class="ofi-revised-doc-grid">
                        <div class="reg-field">
                            <label><i class="fa-solid fa-hashtag" aria-hidden="true"></i> Document No.</label>
                            <div class="ofi-show-value is-code">
                                {{ $selectedDoc['document_no'] }}
                                @if(($selectedDoc['new_document_no'] ?? '') !== '')
                                    <span class="ofi-locked-doc-arrow"><i class="fa-solid fa-arrow-right"></i> {{ $selectedDoc['new_document_no'] }}</span>
                                @endif
                            </div>
                        </div>
                        <div class="reg-field">
                            <label><i class="fa-regular fa-file-lines" aria-hidden="true"></i> Document Title</label>
                            <div class="ofi-show-value">{{ $selectedDoc['title'] }}</div>
                        </div>
                        <div class="reg-field">
                            <label><i class="fa-regular fa-user" aria-hidden="true"></i> Originator</label>
                            <div class="ofi-show-value">{{ $selectedDoc['originator'] }}</div>
                        </div>
                        <div class="reg-field">
                            <label><i class="fa-solid fa-code-branch" aria-hidden="true"></i> Revision</label>
                            <div class="ofi-show-value">
                                <span class="ofi-locked-doc-rev">{{ $selectedDoc['revise_no'] !== null ? 'Rev ' . $selectedDoc['revise_no'] : 'Latest' }}</span>
                            </div>
                        </div>
                        <div class="reg-field">
                            <label><i class="fa-regular fa-folder-open" aria-hidden="true"></i> Document Type</label>
                            <div class="ofi-show-value">{{ $selectedDoc['doc_type'] ?? '—' }}</div>
                        </div>
                        @if(! empty($selectedDoc['file_url']))
                            <div class="reg-field">
                                <label><i class="fa-regular fa-file-pdf" aria-hidden="true"></i> Document</label>
                                <div class="ofi-show-value">
                                    <a href="{{ $selectedDoc['file_url'] }}" target="_blank" rel="noopener noreferrer" class="ofi-locked-doc-pdf-btn" style="padding:4px 10px;font-size:0.78rem;" title="Open registered document PDF">
                                        <i class="fa-solid fa-file-pdf" aria-hidden="true"></i>
                                        <span>View PDF</span>
                                    </a>
                                </div>
                            </div>
                        @endif
                    </div>
                    @php
                        $editNonOriginSt = strtolower(trim((string) ($dcn->non_origin_approval_status ?? '')));
                        $showNonOriginEditReason = in_array($editNonOriginSt, ['pending', 'rejected'], true);
                    @endphp
                    @if($showNonOriginEditReason)
                        <div class="ofi-non-origin-reason-box" style="margin-top:14px;">
                            <div class="ofi-non-origin-reason-head">
                                <span class="ofi-non-origin-reason-icon" aria-hidden="true">
                                    <i class="fa-solid fa-shield-halved"></i>
                                </span>
                                <div>
                                    <div class="ofi-non-origin-reason-title">
                                        Non-Originating Office Revision
                                        <span class="ofi-non-origin-reason-pill">Document Controller Approval Required</span>
                                    </div>
                                    <p class="ofi-non-origin-reason-sub">
                                        Originally created by <strong>{{ trim((string) ($dcn->original_office_names ?? '')) ?: 'another office' }}</strong>.
                                        Update your reason below before resubmitting for Document Controller approval.
                                    </p>
                                </div>
                            </div>
                            <div class="reg-field" style="margin:0;">
                                <label for="dcnNonOriginRevisionReason">Reason for non-originating revision <span class="ofi-req">*</span></label>
                                <textarea
                                    id="dcnNonOriginRevisionReason"
                                    name="nonOriginRevisionReason"
                                    rows="3"
                                    maxlength="2000"
                                    required
                                    placeholder="Explain why your office is requesting this revision…"
                                >{{ old('nonOriginRevisionReason', $dcn->non_origin_revision_reason ?? '') }}</textarea>
                            </div>
                        </div>
                    @endif
                </div>
            </section>
            <section class="reg-card ofi-dcn-card">
                <div class="reg-card-header">
                    <span>Document Change Notice</span>
                    <span class="ofi-form-code-badge">{{ \App\Helpers\DcsPrintTemplateHelper::get('office_dcn')->form_code ?? 'CSPC-F-DCC-01' }}</span>
                </div>
                <div class="reg-card-body ofi-dcn-form">
                    <div class="ofi-dcn-box">
                        @include('pages.dcs.office.partials.dcn-change-desc-fields', [
                            'changeFromValue' => old('changeFrom', $dcn->change_from),
                            'changeToValue' => old('changeTo', $dcn->change_to),
                        ])

                        <div class="ofi-dcn-box-section">
                            <div class="reg-field">
                                <label for="dcnDocumentTitle">New document title <span class="ofi-req">*</span></label>
                                <input type="text" id="dcnDocumentTitle" name="documentTitle"
                                    value="{{ old('documentTitle', $dcn->document_title) }}"
                                    required
                                    placeholder="New document title"
                                    autocomplete="off">
                                <div id="dcnSuggestTitle" class="ofi-suggest" hidden></div>
                            </div>
                        </div>

                        <div class="ofi-dcn-box-section">
                            <label class="ofi-dcn-section-label" for="dcnJustification">Justification of Change: <span class="ofi-req">*</span></label>
                            <div class="reg-field">
                                <textarea id="dcnJustification" name="dcnJustification" rows="3" required maxlength="5000" placeholder="Enter justification for this change…">{{ old('dcnJustification', $dcn->brief_purpose) }}</textarea>
                            </div>
                        </div>

                        <div class="ofi-dcn-box-section">
                            @include('pages.dcs.office.partials.review-link-field', ['value' => old('reviewDocumentLink', \App\Helpers\OfficeIntakeHelper::intakeReviewLink('dcn', (int) $dcn->id))])
                        </div>

                        <div class="ofi-dcn-box-section">
                            <div class="reg-field">
                                <label for="originatorName">Originator <span class="ofi-req">*</span></label>
                                <input type="text" id="originatorName" name="originatorName" value="{{ old('originatorName', $dcn->originator_name) }}" required placeholder="Separate multiple originators with a comma">
                                <div id="dcnSuggestOriginator" class="ofi-suggest" hidden></div>
                            </div>
                            <div class="reg-grid-2-1">
                                @include('pages.dcs.office.partials.dcn-department-field', [
                                    'departmentFieldLabel' => 'Source unit',
                                    'userOfficeId' => $userOfficeId ?? 0,
                                    'userOfficeCode' => $userOfficeCode ?? '',
                                    'userOfficeName' => $userOfficeName ?? '',
                                    'userOfficeLabel' => $userOfficeLabel ?? '',
                                ])
                                <div class="reg-field">
                                    <label for="departmentDate">Date <span class="ofi-req">*</span></label>
                                    <input type="date" id="departmentDate" name="departmentDate" value="{{ $departmentDate }}" required>
                                </div>
                            </div>
                            @php
                                $oldNames = old('reviewedByName');
                                $oldDates = old('reviewedByOn');
                                if (is_array($oldNames) || is_array($oldDates)) {
                                    $oldNames = is_array($oldNames) ? $oldNames : [];
                                    $oldDates = is_array($oldDates) ? $oldDates : [];
                                    $reviewerRows = [];
                                    $count = max(count($oldNames), count($oldDates), 1);
                                    for ($i = 0; $i < $count; $i++) {
                                        $reviewerRows[] = [
                                            'name' => $oldNames[$i] ?? '',
                                            'date' => $oldDates[$i] ?? '',
                                        ];
                                    }
                                } else {
                                    $loaded = \App\Helpers\OfficeIntakeHelper::loadDcnReviewers((int) $dcn->id, $dcn);
                                    if ($loaded === []) {
                                        $reviewerRows = [['name' => '', 'date' => '']];
                                    } else {
                                        $reviewerRows = array_map(function ($row) {
                                            return [
                                                'name' => $row['name'] ?? '',
                                                'date' => $row['date'] ?? '',
                                            ];
                                        }, $loaded);
                                    }
                                }
                            @endphp
                            @include('pages.dcs.office.partials.dcn-reviewers-fields', ['reviewerRows' => $reviewerRows])
                            @php
                                $oldPositions = old('approvalPosition');
                                $oldNames = old('approvalName');
                                $oldDates = old('approvalDate');
                                if (is_array($oldPositions) || is_array($oldNames) || is_array($oldDates)) {
                                    $oldPositions = is_array($oldPositions) ? $oldPositions : [];
                                    $oldNames = is_array($oldNames) ? $oldNames : [];
                                    $oldDates = is_array($oldDates) ? $oldDates : [];
                                    $approvalRows = [];
                                    $count = max(count($oldPositions), count($oldNames), count($oldDates), 1);
                                    for ($i = 0; $i < $count; $i++) {
                                        $approvalRows[] = [
                                            'position' => $oldPositions[$i] ?? '',
                                            'name' => $oldNames[$i] ?? '',
                                            'date' => $oldDates[$i] ?? '',
                                        ];
                                    }
                                } else {
                                    $approvalRows = \App\Helpers\OfficeIntakeHelper::loadDcnApprovals((int) $dcn->id);
                                    if ($approvalRows === []) {
                                        $approvalRows = [['position' => '', 'name' => '', 'date' => '']];
                                    } else {
                                        $approvalRows = array_map(function ($row) {
                                            return [
                                                'position' => $row['position'] ?? '',
                                                'name' => $row['name'] ?? '',
                                                'date' => $row['date'] ?? '',
                                            ];
                                        }, $approvalRows);
                                    }
                                }
                            @endphp
                            @include('pages.dcs.office.partials.dcn-approvals-fields', ['approvalRows' => $approvalRows])
                        </div>
                    </div>
                </div>
            </section>

            <div class="ofi-confirm-block">
                <label class="ofi-confirm-check">
                    <input type="checkbox" id="ofiConfirmData" name="confirmDataCorrect" value="1" required>
                    <span>I am confirming all the inputted data are correct.</span>
                </label>
            </div>

            <div class="reg-form-actions ofi-reg-actions">
                <button type="submit" id="ofiDcnPreviewBtn" class="reg-btn ofi-btn-preview" formnovalidate formtarget="_blank" formaction="{{ route('dcs.office.dcn.preview', absolute: false) }}">
                    <i class="fa-solid fa-eye" aria-hidden="true"></i> Preview form
                </button>
                <button type="submit" id="ofiDcnSaveBtn" class="reg-btn reg-btn-save" disabled>
                    @if(!empty($canEditLinkedDrf))
                        <i class="fa-solid fa-arrow-right"></i> Correction applied &amp; edit linked DRF
                    @else
                        <i class="fa-solid fa-circle-check"></i> Correction applied &amp; resubmit
                    @endif
                </button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    const form = document.getElementById('ofiDcnForm');
    const confirmBox = document.getElementById('ofiConfirmData');
    const saveBtn = document.getElementById('ofiDcnSaveBtn');
    if (!form || !confirmBox || !saveBtn) return;

    /**
     * Renders and synchronizes confirm in the DOM.
     */
    function syncConfirm() {
        saveBtn.disabled = !confirmBox.checked;
        saveBtn.setAttribute('aria-disabled', confirmBox.checked ? 'false' : 'true');
    }

    confirmBox.addEventListener('change', syncConfirm);
    syncConfirm();

    // Enter in date/text fields would implicit-submit via the first submit button (Preview).
    form.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') return;
        const t = e.target;
        if (!t || t.tagName === 'TEXTAREA') return;
        if (t.tagName === 'BUTTON') return;
        if (t.tagName === 'INPUT' && (t.type === 'submit' || t.type === 'button')) return;
        e.preventDefault();
    });

    form.addEventListener('submit', function (e) {
        if (e.submitter && e.submitter.id === 'ofiDcnPreviewBtn') return;
        if (!confirmBox.checked) {
            e.preventDefault();
            alert('Please confirm that all the inputted data are correct before saving.');
            return;
        }
        if (!form.checkValidity()) {
            e.preventDefault();
            form.reportValidity();
        }
    });
})();
</script>
@include('pages.dcs.office.partials.dcn-reviewers-script')
@include('pages.dcs.office.partials.dcn-approvals-script')
@include('pages.dcs.office.partials.originator-autocomplete-script')
