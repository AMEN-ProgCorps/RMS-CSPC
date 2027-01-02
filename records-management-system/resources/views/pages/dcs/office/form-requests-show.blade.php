{{--
  DCS PAGE: Office Intake — View Form & Logbook Registration Request
  FILE: resources/views/pages/dcs/office/form-requests-show.blade.php
  DEBUG: FormLogbookRequestHelper::findAccessible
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
        abort_unless(FormLogbookRequestHelper::findAccessible($this->id, false), 404);
    }

    public function with(): array
    {
        $req = FormLogbookRequestHelper::findAccessible($this->id, false);
        abort_unless($req, 404);

        return [
            'req' => $req,
            'logs' => FormLogbookRequestHelper::logsFor($this->id),
            'canEdit' => FormLogbookRequestHelper::canOfficeEdit($req),
            'submitter' => FormLogbookRequestHelper::submitterSummary($req),
        ];
    }
}; ?>

@php
    $st = strtolower(trim((string) ($req->status ?? 'pending')));
    $kind = strtolower(trim((string) ($req->request_kind ?? 'form')));
@endphp

<div class="ofi-page">
    <div class="ofi-inner">
        <div class="ofi-toolbar" style="justify-content:space-between;">
            <a href="{{ route('dcs.office.form-requests.index', absolute: false) }}" class="reg-btn reg-btn-cancel">
                <i class="fa-solid fa-arrow-left"></i> Back to list
            </a>
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                @if($canEdit)
                    <a href="{{ route('dcs.office.form-requests.edit', $req->id, absolute: false) }}" class="reg-btn reg-btn-save">
                        <i class="fa-solid fa-pen" aria-hidden="true"></i>
                        {{ $st === 'returned' ? 'Edit & Resubmit' : 'Edit Request' }}
                    </a>
                @endif
            </div>
        </div>

        @if(session('success'))
            <div class="ofi-alert ok" role="status">{{ session('success') }}</div>
        @endif

        <div class="ofi-lock-banner {{ $st === 'completed' ? 'is-registered' : ($st === 'returned' ? 'is-edit' : '') }}" role="status" style="margin-bottom:14px;">
            @if($st === 'completed')
                <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                <div class="ofi-lock-banner-body">
                    <strong>Registered by Document Controller</strong>
                    <span>This {{ $kind === 'logbook' ? 'logbook' : 'form' }} request has been registered and controlled.</span>
                </div>
            @elseif($st === 'returned')
                <i class="fa-solid fa-unlock" aria-hidden="true"></i>
                <div class="ofi-lock-banner-body">
                    <strong>Revisions requested</strong>
                    <span>Review the Document Controller's remarks below, update your template, and resubmit.</span>
                </div>
            @else
                <i class="fa-regular fa-clock" aria-hidden="true"></i>
                <div class="ofi-lock-banner-body">
                    <strong>Pending Document Controller review</strong>
                    <span>Your {{ $kind === 'logbook' ? 'logbook' : 'form' }} request has been submitted and is waiting for review.</span>
                </div>
            @endif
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
                    @if(!empty($req->admin_template_link))
                        <div class="ofi-flb-link-card" style="background:#ffffff;border-color:#fcd34d;">
                            <div style="min-width:0;flex:1;">
                                <span class="ofi-flb-link-kicker" style="color:#92400e;">
                                    <i class="fa-solid fa-link" aria-hidden="true"></i> Template Link from Document Controller
                                </span>
                                <a href="{{ $req->admin_template_link }}" target="_blank" rel="noopener noreferrer" class="ofi-flb-link-url">
                                    {{ $req->admin_template_link }}
                                </a>
                            </div>
                            <a href="{{ $req->admin_template_link }}" target="_blank" rel="noopener noreferrer" class="ofi-flb-link-btn is-open">
                                <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i> Open Template
                            </a>
                        </div>
                    @endif
                </div>

                @if($canEdit)
                    <div class="ofi-flb-office-remarks-footer">
                        <p>Once you have updated your template based on the remarks above, confirm below to notify the Document Controller and unlock registration.</p>
                        <div class="ofi-flb-office-remarks-actions">
                            <a href="{{ route('dcs.office.form-requests.edit', $req->id, absolute: false) }}" class="ofi-flb-link-btn is-copy">
                                <i class="fa-solid fa-pen" aria-hidden="true"></i> Edit Details
                            </a>
                            <form method="POST" action="{{ route('dcs.office.form-requests.resubmit', $req->id, absolute: false) }}" style="margin:0;">
                                @csrf
                                <button type="submit" class="ofi-flb-resubmit-btn">
                                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                                    <span>Revisions Applied — Resubmit to Document Controller</span>
                                </button>
                            </form>
                        </div>
                    </div>
                @endif
            </section>
        @elseif($st === 'approved')
            <div class="ofi-alert ok" role="status">
                <strong><i class="fa-solid fa-circle-check"></i> Approved by Document Controller</strong>
                @if(!empty($req->admin_remarks))
                    <div style="margin-top:6px;white-space:pre-wrap;">{{ $req->admin_remarks }}</div>
                @endif
            </div>
        @endif

        <section class="reg-card ofi-show-card">
            <div class="reg-card-header" style="display:flex;align-items:center;justify-content:space-between;gap:12px;">
                <span style="display:inline-flex;align-items:center;gap:8px;">
                    <i class="fa-solid {{ $kind === 'logbook' ? 'fa-book' : 'fa-file-lines' }}" aria-hidden="true"></i>
                    <span>{{ $kind === 'logbook' ? 'Logbook' : 'Form' }}</span>
                </span>
                <span>
                    @if($st === 'completed')
                        <span class="ofi-status-pill is-registered"><i class="fa-solid fa-check-double"></i> Completed</span>
                    @elseif($st === 'approved')
                        <span class="ofi-status-pill is-received"><i class="fa-solid fa-circle-check"></i> Approved</span>
                    @elseif($st === 'returned')
                        <span class="ofi-status-pill is-date-edit"><i class="fa-solid fa-comment-dots"></i> Remarks Sent</span>
                    @else
                        <span class="ofi-status-pill is-pending"><i class="fa-regular fa-clock"></i> Pending Review</span>
                    @endif
                </span>
            </div>
            <div class="reg-card-body ofi-drf-form ofi-show-form">
                <div class="reg-field">
                    <label>Proposed Title</label>
                    <div class="ofi-show-value" style="font-size:0.95rem;font-weight:700;">{{ $req->proposed_title }}</div>
                </div>

                <div style="display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;">
                    <div class="reg-field">
                        <label>Proposed Effectivity Date</label>
                        <div class="ofi-show-value">{{ $req->proposed_effectivity_date ? \App\Helpers\RegisterQueryHelper::formatRdpPeriodDate($req->proposed_effectivity_date) : '—' }}</div>
                    </div>
                    <div class="reg-field">
                        <label>Revision No.</label>
                        <div class="ofi-show-value">{{ $req->revision_no }}</div>
                    </div>
                </div>

                <div class="reg-field">
                    <label>Purpose</label>
                    <div class="ofi-show-value is-multiline">{{ $req->purpose }}</div>
                </div>

                <div class="reg-field">
                    <label>Template Link</label>
                    <div class="ofi-flb-link-card" style="padding:10px 14px;">
                        <div style="min-width:0;flex:1;">
                            <a href="{{ $req->template_link }}" target="_blank" rel="noopener noreferrer" class="ofi-flb-link-url">
                                {{ $req->template_link }}
                            </a>
                        </div>
                        <a href="{{ $req->template_link }}" target="_blank" rel="noopener noreferrer" class="reg-btn reg-btn-save" style="white-space:nowrap;">
                            <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i> Open Template
                        </a>
                    </div>
                </div>

                @if(!empty($req->request_letter_path))
                    <div class="reg-field">
                        <label>Request Letter / Memo (PDF)</label>
                        <div class="ofi-flb-link-card" style="padding:10px 14px;">
                            <div style="min-width:0;flex:1;display:flex;align-items:center;gap:10px;">
                                <i class="fa-regular fa-file-pdf" style="font-size:1.15rem;color:#dc2626;" aria-hidden="true"></i>
                                <span style="font-size:0.86rem;font-weight:600;word-break:break-word;">{{ $req->request_letter_original_name ?: basename((string) $req->request_letter_path) }}</span>
                            </div>
                            <div class="ofi-flb-link-actions">
                                <a href="{{ route('dcs.office.form-requests.request-letter', $req->id, absolute: false) }}" target="_blank" rel="noopener noreferrer" class="ofi-flb-link-btn is-open">
                                    <i class="fa-regular fa-eye" aria-hidden="true"></i> View PDF
                                </a>
                                <a href="{{ route('dcs.office.form-requests.request-letter', ['id' => $req->id, 'download' => 1], absolute: false) }}" class="ofi-flb-link-btn is-copy">
                                    <i class="fa-solid fa-download" aria-hidden="true"></i> Download
                                </a>
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </section>
    </div>
</div>
