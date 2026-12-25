{{--
  DCS PAGE: Office Intake — Edit & Resubmit Form & Logbook Registration Request
  FILE: resources/views/pages/dcs/office/form-requests-edit.blade.php
  DEBUG: FormLogbookRequestHelper::update
--}}
<?php

use App\Helpers\FormLogbookRequestHelper;
use App\Helpers\OfficeIntakeHelper;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
    #[Locked]
    public int $id;

    public function mount($id): void
    {
        OfficeIntakeHelper::assertCanAccessIntake();
        $this->id = (int) $id;
        $req = FormLogbookRequestHelper::findAccessible($this->id, false);
        abort_unless($req, 404);
        abort_unless(FormLogbookRequestHelper::canOfficeEdit($req), 403, 'This request can no longer be edited.');
    }

    public function with(): array
    {
        $req = FormLogbookRequestHelper::findAccessible($this->id, false);
        abort_unless($req, 404);

        return ['req' => $req];
    }
}; ?>

@php
    $st = strtolower(trim((string) ($req->status ?? 'pending')));
    $kindOld = old('requestKind', $req->request_kind ?? 'form');
@endphp

<div class="ofi-page">
    <div class="ofi-inner">
        <div class="ofi-toolbar">
            <a href="{{ route('dcs.office.form-requests.show', $req->id, absolute: false) }}" class="reg-btn reg-btn-cancel">
                <i class="fa-solid fa-arrow-left"></i> Back
            </a>
            <p class="ofi-toolbar-hint">
                {{ $st === 'returned' ? 'Update your details or template link based on the Document Controller\'s remarks and resubmit.' : 'Update your Form or Logbook registration request.' }}
            </p>
        </div>

        @if(!empty($req->admin_remarks) && $st === 'returned')
            @php
                $rawRem = trim((string) $req->admin_remarks);
                $remParts = preg_split('/\R{1,2}Notes:\R/u', $rawRem, 2);
                $mainRemark = trim((string) ($remParts[0] ?? ''));
                $extraNotes = trim(preg_replace('/\R{2,}Notes:\R.*$/su', '', (string) ($remParts[1] ?? '')));
            @endphp
            <section class="ofi-flb-office-remarks-card" role="status">
                <div class="ofi-flb-office-remarks-head">
                    <div class="ofi-flb-office-remarks-title">
                        <span class="ofi-flb-office-remarks-ico" aria-hidden="true"><i class="fa-solid fa-comment-dots"></i></span>
                        <div>
                            <strong>Document Controller Remarks</strong>
                            <span class="ofi-flb-office-remarks-pill">Action Required</span>
                        </div>
                    </div>
                    @if(!empty($req->remarks_sent_at))
                        <span class="ofi-flb-office-remarks-time">
                            <i class="fa-regular fa-clock" aria-hidden="true"></i>
                            {{ \Carbon\Carbon::parse($req->remarks_sent_at)->timezone('Asia/Manila')->format('M d, Y g:i A') }}
                        </span>
                    @endif
                </div>
                <div class="ofi-flb-office-remarks-body">
                    @if(!empty($req->assigned_doc_no) || !empty($req->assigned_effectivity_date) || ($req->assigned_revision_no ?? '') !== '')
                        <div class="ofi-flb-assigned-strip" style="margin:0;">
                            @if(!empty($req->assigned_doc_no))
                                <div class="ofi-flb-assigned-chip">
                                    <span>Assigned Document No.</span>
                                    <strong>{{ $req->assigned_doc_no }}</strong>
                                </div>
                            @endif
                            @if(!empty($req->assigned_effectivity_date))
                                <div class="ofi-flb-assigned-chip">
                                    <span>Effectivity Date</span>
                                    <strong>{{ \App\Helpers\RegisterQueryHelper::formatRdpPeriodDate($req->assigned_effectivity_date) }}</strong>
                                </div>
                            @endif
                            @if(($req->assigned_revision_no ?? '') !== '')
                                <div class="ofi-flb-assigned-chip">
                                    <span>Revision No.</span>
                                    <strong>{{ $req->assigned_revision_no }}</strong>
                                </div>
                            @endif
                        </div>
                    @endif
                    @if($mainRemark !== '')
                        <div class="ofi-flb-remark-box">
                            <span class="ofi-flb-remark-kicker">Remarks</span>
                            <div class="ofi-flb-remark-text">{!! \App\Helpers\OfficeIntakeHelper::linkifyHtml($mainRemark) !!}</div>
                        </div>
                    @endif
                    @if($extraNotes !== '')
                        <div class="ofi-flb-remark-box">
                            <span class="ofi-flb-remark-kicker">Additional Notes</span>
                            <div class="ofi-flb-remark-text">{!! \App\Helpers\OfficeIntakeHelper::linkifyHtml($extraNotes) !!}</div>
                        </div>
                    @endif
                </div>
            </section>
        @endif

        @if($errors->any())
            <div class="ofi-alert err" role="alert">
                <ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" action="{{ route('dcs.office.form-requests.update', $req->id, absolute: false) }}" enctype="multipart/form-data" class="ofi-flb-form">
            @csrf
            @method('PUT')
            <section class="reg-card ofi-flb-card">
                <div class="reg-card-header">
                    <span style="display:inline-flex;align-items:center;gap:8px;">
                        <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                        <span>{{ $st === 'returned' ? 'Revise & Resubmit Request #' . $req->id : 'Edit Request #' . $req->id }}</span>
                    </span>
                    <span class="ofi-form-code-badge"><i class="fa-solid fa-cloud" aria-hidden="true"></i> Digital Review</span>
                </div>
                <div class="reg-card-body ofi-flb-body">
                    <div class="ofi-flb-field">
                        <label class="ofi-flb-label">Request Type <span class="ofi-req">*</span></label>
                        <div class="ofi-flb-kind-grid">
                            <label class="ofi-flb-kind-card">
                                <input type="radio" name="requestKind" value="form" @checked($kindOld === 'form') required>
                                <span class="ofi-flb-kind-inner">
                                    <span class="ofi-flb-kind-icon is-form"><i class="fa-regular fa-file-lines" aria-hidden="true"></i></span>
                                    <span class="ofi-flb-kind-copy">
                                        <strong>Form</strong>
                                        <small>Operational, administrative, or request form</small>
                                    </span>
                                    <span class="ofi-flb-kind-check" aria-hidden="true"><i class="fa-solid fa-circle-check"></i></span>
                                </span>
                            </label>
                            <label class="ofi-flb-kind-card">
                                <input type="radio" name="requestKind" value="logbook" @checked($kindOld === 'logbook') required>
                                <span class="ofi-flb-kind-inner">
                                    <span class="ofi-flb-kind-icon is-logbook"><i class="fa-solid fa-book" aria-hidden="true"></i></span>
                                    <span class="ofi-flb-kind-copy">
                                        <strong>Logbook</strong>
                                        <small>Controlled office tracking or monitoring logbook</small>
                                    </span>
                                    <span class="ofi-flb-kind-check" aria-hidden="true"><i class="fa-solid fa-circle-check"></i></span>
                                </span>
                            </label>
                        </div>
                    </div>

                    <div class="ofi-flb-field">
                        <label class="ofi-flb-label" for="flbProposedTitle">Proposed Title <span class="ofi-req">*</span></label>
                        <input type="text" id="flbProposedTitle" name="proposedTitle" class="ofi-flb-input" value="{{ old('proposedTitle', $req->proposed_title) }}" maxlength="500" required>
                    </div>

                    <div class="ofi-flb-two-col">
                        <div class="ofi-flb-field">
                            <label class="ofi-flb-label" for="flbEffDate">Proposed Effectivity Date <span class="ofi-req">*</span></label>
                            <input type="date" id="flbEffDate" name="proposedEffectivityDate" class="ofi-flb-input" value="{{ old('proposedEffectivityDate', $req->proposed_effectivity_date) }}" required>
                        </div>
                        <div class="ofi-flb-field">
                            <label class="ofi-flb-label" for="flbRevNo">Revision No. <span class="ofi-req">*</span></label>
                            <input type="text" id="flbRevNo" name="revisionNo" class="ofi-flb-input" value="{{ old('revisionNo', $req->revision_no) }}" maxlength="40" required>
                        </div>
                    </div>

                    <div class="ofi-flb-field">
                        <label class="ofi-flb-label" for="flbPurpose">Purpose <span class="ofi-req">*</span></label>
                        <textarea id="flbPurpose" name="purpose" class="ofi-flb-textarea" rows="4" maxlength="5000" required>{{ old('purpose', $req->purpose) }}</textarea>
                    </div>

                    @include('pages.dcs.office.partials.review-link-field', [
                        'value' => old('templateLink', $req->template_link),
                        'inputId' => 'flbTemplateLink',
                        'inputName' => 'templateLink',
                        'label' => 'Template link for review',
                        'subtitle' => 'Share a Google Docs / Drive / Sheets link so the Document Controller can review and comment on your proposed form or logbook.',
                        'required' => true,
                    ])

                    @if(\App\Services\DcsGovernanceService::isFormRequestLetterUploadEnabled())
                        @include('pages.dcs.office.partials.request-letter-field', [
                            'inputId' => 'flbRequestLetter',
                            'existingPath' => $req->request_letter_path ?? null,
                            'existingName' => $req->request_letter_original_name ?? null,
                            'viewUrl' => !empty($req->request_letter_path)
                                ? route('dcs.office.form-requests.request-letter', $req->id, absolute: false)
                                : null,
                        ])
                    @endif

                    @if($st === 'returned')
                        <div class="ofi-flb-field">
                            <label class="ofi-flb-label" for="flbOfficeNote">Note to Document Controller (optional)</label>
                            <textarea id="flbOfficeNote" name="officeNote" class="ofi-flb-textarea" rows="2" maxlength="1500" placeholder="Briefly summarize the updates you made…">{{ old('officeNote') }}</textarea>
                        </div>
                    @endif
                </div>
            </section>

            <div class="reg-form-actions ofi-reg-actions" style="margin-top:16px;">
                <a href="{{ route('dcs.office.form-requests.show', $req->id, absolute: false) }}" class="reg-btn reg-btn-cancel">Cancel</a>
                <button type="submit" class="reg-btn reg-btn-save">
                    <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                    {{ $st === 'returned' ? 'Save & Resubmit' : 'Save Changes' }}
                </button>
            </div>
        </form>
    </div>
</div>
