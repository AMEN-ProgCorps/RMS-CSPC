{{--
  DCS PAGE: Office Intake — Create Form & Logbook Registration Request
  FILE: resources/views/pages/dcs/office/form-requests-create.blade.php
  DEBUG: FormLogbookRequestHelper::store
--}}
<?php

use App\Helpers\OfficeIntakeHelper;
use App\Helpers\RegisterQueryHelper;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
    public function mount(): void
    {
        OfficeIntakeHelper::assertCanAccessIntake();
        if (RegisterQueryHelper::canBrowseAllOfficeIntake()) {
            $this->redirect(route('dcs.requests.index', ['filter' => 'form_request'], absolute: false));
        }
    }
}; ?>

@php $kindOld = old('requestKind', 'form'); @endphp

<div class="ofi-page">
    <div class="ofi-inner">
        <div class="ofi-toolbar">
            <a href="{{ route('dcs.office.form-requests.index', absolute: false) }}" class="reg-btn reg-btn-cancel">
                <i class="fa-solid fa-arrow-left"></i> Back to list
            </a>
            <p class="ofi-toolbar-hint">Submit your proposed Form or Logbook template link directly to the Document Controller for review. No printing required.</p>
        </div>

        @if(session('error'))
            <div class="ofi-alert err" role="alert">{{ session('error') }}</div>
        @endif
        @if($errors->any())
            <div class="ofi-alert err" role="alert">
                <ul>@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        <form method="POST" action="{{ route('dcs.office.form-requests.store', absolute: false) }}" enctype="multipart/form-data" class="ofi-flb-form">
            @csrf
            <section class="reg-card ofi-flb-card">
                <div class="reg-card-header">
                    <span style="display:inline-flex;align-items:center;gap:8px;">
                        <i class="fa-solid fa-clipboard-list" aria-hidden="true"></i>
                        <span>Form &amp; Logbook Registration Request</span>
                    </span>
                    <span class="ofi-form-code-badge"><i class="fa-solid fa-cloud" aria-hidden="true"></i> Digital Review · No Print</span>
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
                        <input
                            type="text"
                            id="flbProposedTitle"
                            name="proposedTitle"
                            class="ofi-flb-input"
                            value="{{ old('proposedTitle') }}"
                            maxlength="500"
                            required
                            placeholder="e.g., Equipment Borrowing Logbook / Student Clearance Form"
                        >
                    </div>

                    <div class="ofi-flb-two-col">
                        <div class="ofi-flb-field">
                            <label class="ofi-flb-label" for="flbEffDate">Proposed Effectivity Date <span class="ofi-req">*</span></label>
                            <input
                                type="date"
                                id="flbEffDate"
                                name="proposedEffectivityDate"
                                class="ofi-flb-input"
                                value="{{ old('proposedEffectivityDate') }}"
                                required
                            >
                        </div>
                        <div class="ofi-flb-field">
                            <label class="ofi-flb-label" for="flbRevNo">Revision No. <span class="ofi-req">*</span></label>
                            <input
                                type="text"
                                id="flbRevNo"
                                name="revisionNo"
                                class="ofi-flb-input"
                                value="{{ old('revisionNo', '0') }}"
                                maxlength="40"
                                required
                                placeholder="e.g., 0"
                            >
                        </div>
                    </div>

                    <div class="ofi-flb-field">
                        <label class="ofi-flb-label" for="flbPurpose">Purpose <span class="ofi-req">*</span></label>
                        <textarea
                            id="flbPurpose"
                            name="purpose"
                            class="ofi-flb-textarea"
                            rows="4"
                            maxlength="5000"
                            required
                            placeholder="Explain the purpose of this proposed form or logbook and how your office will use it…"
                        >{{ old('purpose') }}</textarea>
                    </div>

                    @include('pages.dcs.office.partials.review-link-field', [
                        'value' => old('templateLink'),
                        'inputId' => 'flbTemplateLink',
                        'inputName' => 'templateLink',
                        'label' => 'Template link for review',
                        'subtitle' => 'Share a Google Docs / Drive / Sheets link so the Document Controller can review and comment on your proposed form or logbook.',
                        'required' => true,
                    ])

                    @if(\App\Services\DcsGovernanceService::isFormRequestLetterUploadEnabled())
                        @include('pages.dcs.office.partials.request-letter-field', [
                            'inputId' => 'flbRequestLetter',
                        ])
                    @endif
                </div>
            </section>

            <div class="reg-form-actions ofi-reg-actions" style="margin-top:16px;">
                <a href="{{ route('dcs.office.form-requests.index', absolute: false) }}" class="reg-btn reg-btn-cancel">Cancel</a>
                <button type="submit" class="reg-btn reg-btn-save">
                    <i class="fa-solid fa-paper-plane" aria-hidden="true"></i> Submit Request
                </button>
            </div>
        </form>
    </div>
</div>
