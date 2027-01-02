{{--
  DCS PAGE: Office create DCN
  FILE: resources/views/pages/dcs/office/dcn-create.blade.php
  DEBUG: OfficeIntakeHelper::storeDcn
--}}
<?php

/**
 * DCS file: Create an office DCN. The new title and the originator have no maxlength. Several originators are comma-separated in one field.
 */

use App\Helpers\OfficeIntakeHelper;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
    /** One idempotency token per page load (stable across Livewire re-renders). */
    public string $submissionToken = '';

    /**
     * Initializes component state, authorization gates, and default configurations.
     * @return void
     */
    public function mount(): void
    {
        OfficeIntakeHelper::assertCanAccessIntake();
        $this->submissionToken = (string) (old('submissionToken') ?: \Illuminate\Support\Str::uuid()->toString());
    }

    /**
     * Supplies view data, query collections, and metrics to the Blade template.
     * @return array
     */
    public function with(): array
    {
        $office = OfficeIntakeHelper::currentUserOfficeForDcn();

        $prevSignatories = ['reviewers' => [], 'approvals' => []];

        return [
            'userOfficeId' => $office['id'],
            'userOfficeCode' => $office['code'],
            'userOfficeName' => $office['name'],
            'userOfficeLabel' => $office['label'] !== '' ? $office['label'] : 'Your office',
            'prevDcnSignatories' => $prevSignatories,
        ];
    }
}; ?>

<div class="ofi-page">
    <div class="ofi-inner">
        <div class="ofi-toolbar">
            <a href="{{ route('dcs.office.dcn.index', absolute: false) }}" class="reg-btn reg-btn-cancel">
                <i class="fa-solid fa-arrow-left"></i> Back to list
            </a>
            <p class="ofi-toolbar-hint">Select the document to revise, fill out the Document Change Notice ({{ \App\Helpers\DcsPrintTemplateHelper::get('office_dcn')->form_code ?? 'CSPC-F-DCC-01' }}), and save to submit to RFIU. Print unlocks once RFIU reviews and notifies you.</p>
        </div>

        @if($errors->any())
            <div class="ofi-alert err">
                <ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" action="{{ route('dcs.office.dcn.store', absolute: false) }}" id="ofiDcnForm">
            @csrf
            <input type="hidden" name="submissionToken" value="{{ $submissionToken }}">
            @php
                $dcnDocConfirmed = old('documentNoConfirmed') === '1';
            @endphp
            @include('pages.dcs.office.partials.dcn-docno-fields', [
                'initialDocNo' => old('documentNo', ''),
                'initialDocTitle' => old('documentTitle', ''),
                'initialReviseNo' => null,
            ])
            <div id="ofiDcnDocGateBanner" class="ofi-doc-gate-banner" role="status" @if($dcnDocConfirmed) hidden @endif>
                <i class="fa-solid fa-lock" aria-hidden="true"></i>
                <div>
                    <strong>Select a document first</strong>
                    <span>Search and select the registered document above before filling out the Document Change Notice.</span>
                </div>
            </div>
            <fieldset id="ofiDcnFormFieldset" class="ofi-doc-gate-fieldset" @if(! $dcnDocConfirmed) disabled inert @endif>
            <section class="reg-card ofi-dcn-card">
                <div class="reg-card-header">
                    <span>Document Change Notice</span>
                    <span class="ofi-form-code-badge">{{ \App\Helpers\DcsPrintTemplateHelper::get('office_dcn')->form_code ?? 'CSPC-F-DCC-01' }}</span>
                </div>
                <div class="reg-card-body ofi-dcn-form">
                    <div class="ofi-dcn-box">
                        @include('pages.dcs.office.partials.dcn-change-desc-fields', [
                            'changeFromValue' => old('changeFrom', ''),
                            'changeToValue' => old('changeTo', ''),
                        ])

                        <div class="ofi-dcn-box-section">
                            <div class="reg-field">
                                <label for="dcnDocumentTitle">New document title <span class="ofi-req">*</span></label>
                                <input type="text" id="dcnDocumentTitle" name="documentTitle"
                                    value="{{ old('documentTitle') }}"
                                    required
                                    placeholder="New document title"
                                    autocomplete="off">
                                <div id="dcnSuggestTitle" class="ofi-suggest" hidden></div>
                            </div>
                        </div>

                        <div class="ofi-dcn-box-section">
                            <label class="ofi-dcn-section-label" for="dcnJustification">Justification of Change: <span class="ofi-req">*</span></label>
                            <div class="reg-field">
                                <textarea id="dcnJustification" name="dcnJustification" rows="3" required maxlength="5000" placeholder="Enter justification for this change…">{{ old('dcnJustification') }}</textarea>
                            </div>
                        </div>

                        <div class="ofi-dcn-box-section">
                            @include('pages.dcs.office.partials.review-link-field', ['value' => old('reviewDocumentLink', '')])
                        </div>

                        <div class="ofi-dcn-box-section">
                            <div class="reg-field">
                                <label for="originatorName">Originator <span class="ofi-req">*</span></label>
                                <input type="text" id="originatorName" name="originatorName" value="{{ old('originatorName') }}" required placeholder="Separate multiple originators with a comma">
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
                                    <input type="date" id="departmentDate" name="departmentDate" value="{{ old('departmentDate') }}" required>
                                </div>
                            </div>
                            @php
                                $prevDcn = $prevDcnSignatories ?? ['reviewers' => [], 'approvals' => []];
                                $oldNames = old('reviewedByName');
                                $oldDates = old('reviewedByOn');
                                $reviewerRows = [];
                                if (is_array($oldNames) || is_array($oldDates)) {
                                    $oldNames = is_array($oldNames) ? $oldNames : [];
                                    $oldDates = is_array($oldDates) ? $oldDates : [];
                                    $count = max(count($oldNames), count($oldDates), 1);
                                    for ($i = 0; $i < $count; $i++) {
                                        $reviewerRows[] = [
                                            'name' => $oldNames[$i] ?? '',
                                            'date' => $oldDates[$i] ?? '',
                                        ];
                                    }
                                } else {
                                    // Legacy single fields from older form posts
                                    $n1 = old('reviewedByName');
                                    $d1 = old('reviewedByOn');
                                    $n2 = old('reviewedByName2');
                                    $d2 = old('reviewedByOn2');
                                    if ($n1 !== null || $d1 !== null || $n2 !== null || $d2 !== null) {
                                        $reviewerRows[] = ['name' => (string) ($n1 ?? ''), 'date' => (string) ($d1 ?? '')];
                                        if (trim((string) ($n2 ?? '')) !== '' || trim((string) ($d2 ?? '')) !== '') {
                                            $reviewerRows[] = ['name' => (string) ($n2 ?? ''), 'date' => (string) ($d2 ?? '')];
                                        }
                                    } else {
                                        $reviewerRows = [['name' => '', 'date' => '']];
                                    }
                                }
                            @endphp
                            @if(! empty($prevDcn['reviewers']))
                                <div class="ofi-suggest" id="dcnPrevReviewersSuggest">
                                    <p class="ofi-suggest-label">Press Tab in an empty Reviewer name to use your last DCN reviewers.</p>
                                </div>
                            @endif
                            @include('pages.dcs.office.partials.dcn-reviewers-fields', [
                                'reviewerRows' => $reviewerRows,
                                'prevReviewerPlaceholder' => $prevDcn['reviewers'][0]['name'] ?? '',
                            ])
                            @php
                                $oldPositions = old('approvalPosition');
                                $oldApprNames = old('approvalName');
                                $oldDates = old('approvalDate');
                                $approvalRows = [];
                                if (is_array($oldPositions) || is_array($oldApprNames) || is_array($oldDates)) {
                                    $oldPositions = is_array($oldPositions) ? $oldPositions : [];
                                    $oldApprNames = is_array($oldApprNames) ? $oldApprNames : [];
                                    $oldDates = is_array($oldDates) ? $oldDates : [];
                                    $count = max(count($oldPositions), count($oldApprNames), count($oldDates), 1);
                                    for ($i = 0; $i < $count; $i++) {
                                        $approvalRows[] = [
                                            'position' => $oldPositions[$i] ?? '',
                                            'name' => $oldApprNames[$i] ?? '',
                                            'date' => $oldDates[$i] ?? '',
                                        ];
                                    }
                                } else {
                                    $approvalRows = [['position' => '', 'name' => '', 'date' => '']];
                                }
                            @endphp
                            @if(! empty($prevDcn['approvals']))
                                <div class="ofi-suggest" id="dcnPrevApprovalsSuggest">
                                    <p class="ofi-suggest-label">Press Tab in an empty Position to use your last DCN approvals.</p>
                                </div>
                            @endif
                            @include('pages.dcs.office.partials.dcn-approvals-fields', [
                                'approvalRows' => $approvalRows,
                                'prevApprovalPositionPlaceholder' => $prevDcn['approvals'][0]['position'] ?? '',
                                'prevApprovalNamePlaceholder' => $prevDcn['approvals'][0]['name'] ?? '',
                            ])
                        </div>
                    </div>
                </div>
            </section>

            <div class="ofi-confirm-block">
                <label class="ofi-confirm-check">
                    <input type="checkbox" id="ofiConfirmData" name="confirmDataCorrect" value="1" required>
                    <span>I am confirming all the inputted data are correct.</span>
                </label>
                <label class="ofi-confirm-check ofi-also-drf-check">
                    <input type="checkbox" id="ofiAlsoCreateDrf" name="alsoCreateDrf" value="1" @checked(old('alsoCreateDrf'))>
                    <span>Also create a Document Request Form (DRF) for this change after save</span>
                </label>
                <p class="ofi-also-drf-hint" id="ofiAlsoCreateDrfHint" hidden>
                    After save you will continue straight to a prefilled New DRF for this change. RFIU is notified once both forms are submitted.
                </p>
            </div>

            <div class="reg-form-actions ofi-reg-actions">
                <button type="submit" id="ofiDcnPreviewBtn" class="reg-btn ofi-btn-preview" formnovalidate formtarget="_blank" formaction="{{ route('dcs.office.dcn.preview', absolute: false) }}">
                    <i class="fa-solid fa-eye" aria-hidden="true"></i> Preview form
                </button>
                <button type="submit" id="ofiDcnSaveBtn" class="reg-btn reg-btn-save" disabled>
                    <i class="fa-solid fa-lock"></i> <span id="ofiDcnSaveLabel">Save (cannot edit later)</span>
                </button>
            </div>
            </fieldset>
        </form>
    </div>
</div>

<script>
window.__ofiPrevDcnSignatories = @json($prevDcnSignatories ?? ['reviewers' => [], 'approvals' => []]);
(function () {
    const form = document.getElementById('ofiDcnForm');
    const confirmBox = document.getElementById('ofiConfirmData');
    const saveBtn = document.getElementById('ofiDcnSaveBtn');
    const saveLabel = document.getElementById('ofiDcnSaveLabel');
    const alsoDrf = document.getElementById('ofiAlsoCreateDrf');
    const alsoHint = document.getElementById('ofiAlsoCreateDrfHint');
    const confirmed = document.getElementById('dcnDocNoConfirmed');
    if (!form || !confirmBox || !saveBtn) return;

    /**
     * Renders and synchronizes also drf in the DOM.
     */
    function syncAlsoDrf() {
        const on = !!(alsoDrf && alsoDrf.checked);
        if (alsoHint) alsoHint.hidden = !on;
        if (saveLabel) {
            saveLabel.textContent = on
                ? 'Save DCN, then continue to DRF'
                : 'Save (cannot edit later)';
        }
    }

    /**
     * Renders and synchronizes confirm in the DOM.
     */
    function syncConfirm() {
        const blocked = !!(form.dataset.openRequestMessage && form.dataset.openRequestMessage.trim() !== '');
        const disabled = !confirmBox.checked || blocked;
        saveBtn.disabled = disabled;
        saveBtn.setAttribute('aria-disabled', disabled ? 'true' : 'false');
    }

    confirmBox.addEventListener('change', syncConfirm);
    window.addEventListener('dcn-open-request-changed', syncConfirm);
    if (alsoDrf) alsoDrf.addEventListener('change', syncAlsoDrf);
    syncConfirm();
    syncAlsoDrf();

    // Enter in date/text fields would implicit-submit via the first submit button (Preview).
    form.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') return;
        const t = e.target;
        if (!t || t.tagName === 'TEXTAREA') return;
        if (t.tagName === 'BUTTON') return;
        if (t.tagName === 'INPUT' && (t.type === 'submit' || t.type === 'button')) return;
        e.preventDefault();
    });

    let isSubmitting = false;
    window.addEventListener('pageshow', function (e) {
        if (e.persisted) {
            isSubmitting = false;
            syncConfirm();
            syncAlsoDrf();
        }
    });

    form.addEventListener('submit', function (e) {
        if (e.submitter && e.submitter.id === 'ofiDcnPreviewBtn') return;
        if (isSubmitting) {
            e.preventDefault();
            e.stopImmediatePropagation();
            return;
        }
        if (e.defaultPrevented) return;
        if (!confirmBox.checked) {
            e.preventDefault();
            alert('Please confirm that all the inputted data are correct before saving.');
            return;
        }
        if (confirmed && confirmed.value !== '1') {
            e.preventDefault();
            alert('Find the registered document before saving.');
            const docNo = document.getElementById('finderDocumentNo');
            if (docNo) docNo.focus();
            return;
        }
        if (form.dataset.openRequestMessage) {
            e.preventDefault();
            return;
        }
        if (!form.checkValidity()) {
            e.preventDefault();
            form.reportValidity();
            return;
        }
        const continueDrf = !!(alsoDrf && alsoDrf.checked);
        isSubmitting = true;
        saveBtn.disabled = true;
        saveBtn.innerHTML = continueDrf
            ? '<i class="fa-solid fa-spinner fa-spin"></i> Saving DCN…'
            : '<i class="fa-solid fa-spinner fa-spin"></i> Saving…';
    });
})();
</script>
@include('pages.dcs.office.partials.dcn-docno-script')
@include('pages.dcs.office.partials.dcn-reviewers-script')
@include('pages.dcs.office.partials.dcn-approvals-script')
<script>
(function () {
    const prev = window.__ofiPrevDcnSignatories || { reviewers: [], approvals: [] };

    /**
     * Populates reviewers in the interface.
     *
     * @param {*} rows
     */
    function fillReviewers(rows) {
        const list = document.getElementById('ofiReviewersList');
        const addBtn = document.getElementById('ofiAddReviewer');
        const tpl = document.getElementById('ofiReviewerRowTpl');
        if (!list || !tpl || !Array.isArray(rows) || !rows.length) return;
        list.innerHTML = '';
        rows.forEach(function (row) {
            const node = tpl.content.cloneNode(true);
            const input = node.querySelector('input[name="reviewedByName[]"]');
            if (input) input.value = (row && row.name) ? String(row.name) : '';
            list.appendChild(node);
        });
        const items = Array.from(list.querySelectorAll('[data-reviewer-row]'));
        items.forEach(function (row, i) {
            const badge = row.querySelector('[data-reviewer-index]');
            if (badge) badge.textContent = String(i + 1);
            const remove = row.querySelector('[data-reviewer-remove]');
            if (remove) remove.hidden = i === 0 || items.length < 2;
            const nameInput = row.querySelector('input[name="reviewedByName[]"]');
            if (nameInput) nameInput.required = true;
        });
        if (addBtn) addBtn.hidden = items.length >= 9;
    }

    /**
     * Populates approvals in the interface.
     *
     * @param {*} rows
     */
    function fillApprovals(rows) {
        const list = document.getElementById('ofiApprovalsList');
        const addBtn = document.getElementById('ofiAddApproval');
        const tpl = document.getElementById('ofiApprovalRowTpl');
        if (!list || !tpl || !Array.isArray(rows) || !rows.length) return;
        list.innerHTML = '';
        rows.forEach(function (row) {
            const node = tpl.content.cloneNode(true);
            const pos = node.querySelector('input[name="approvalPosition[]"]');
            const name = node.querySelector('input[name="approvalName[]"]');
            if (pos) pos.value = (row && row.position) ? String(row.position) : '';
            if (name) name.value = (row && row.name) ? String(row.name) : '';
            list.appendChild(node);
        });
        const items = Array.from(list.querySelectorAll('[data-approval-row]'));
        items.forEach(function (row) {
            const remove = row.querySelector('[data-approval-remove]');
            if (remove) remove.hidden = items.length < 2;
        });
        if (addBtn) addBtn.hidden = items.length >= 9;
    }

    document.getElementById('ofiReviewersList')?.addEventListener('keydown', function (e) {
        if (e.key !== 'Tab' || e.shiftKey) return;
        const input = e.target;
        if (!input || !input.matches || !input.matches('input[name="reviewedByName[]"]')) return;
        if (input.value.trim() !== '' || !prev.reviewers.length) return;
        e.preventDefault();
        fillReviewers(prev.reviewers);
    });

    document.getElementById('ofiApprovalsList')?.addEventListener('keydown', function (e) {
        if (e.key !== 'Tab' || e.shiftKey) return;
        const input = e.target;
        if (!input || !input.matches || !input.matches('input[name="approvalPosition[]"]')) return;
        if (input.value.trim() !== '' || !prev.approvals.length) return;
        e.preventDefault();
        fillApprovals(prev.approvals);
    });
})();
</script>
@include('pages.dcs.office.partials.originator-autocomplete-script')
