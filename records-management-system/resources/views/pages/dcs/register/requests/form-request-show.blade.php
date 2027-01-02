{{--
  DCS PAGE: Admin DCS Review — Form & Logbook Registration Request
  FILE: resources/views/pages/dcs/register/requests/form-request-show.blade.php
  DEBUG: FormLogbookRequestHelper::sendRemarks / registerPrefillPayload
--}}
<?php

use App\Helpers\FormLogbookRequestHelper;
use App\Helpers\RegisterQueryHelper;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
    #[Locked]
    public int $id;

    public function mount($id): void
    {
        abort_unless(RegisterQueryHelper::canBrowseAllOfficeIntake(), 403);
        $this->id = (int) $id;
        abort_unless(FormLogbookRequestHelper::findAccessible($this->id, true), 404);
    }

    public function with(): array
    {
        $req = FormLogbookRequestHelper::findAccessible($this->id, true);
        abort_unless($req, 404);

        $logs = FormLogbookRequestHelper::logsFor($this->id);
        $actionLabels = [
            'submitted' => 'Submitted by office',
            'remarks_sent' => 'Remarks sent to office',
            'resubmitted' => 'Office revised & resubmitted',
            'updated' => 'Office updated request',
            'proceeded' => 'Proceeded to registration',
            'approved' => 'Approved by Document Controller',
            'completed' => 'Completed & registered',
        ];
        $eventTypeMap = [
            'remarks_sent' => 'returned_for_correction',
            'resubmitted' => 'correction_applied',
            'proceeded' => 'proceeded_to_registration',
            'completed' => 'registered',
        ];
        $trail = $logs->map(function ($log) use ($actionLabels, $eventTypeMap) {
            $formattedAt = $log->created_at
                ? \Carbon\Carbon::parse($log->created_at)->timezone('Asia/Manila')->format('M d, Y g:i A')
                : '';
            $action = (string) ($log->action ?? '');
            return [
                'event_type' => $eventTypeMap[$action] ?? $action,
                'action' => $action,
                'label' => $actionLabels[$action] ?? ucfirst($action),
                'actor_name' => $log->actor_name,
                'created_at' => $formattedAt,
                'reason' => trim((string) ($log->message ?? '')),
                'changes' => [],
            ];
        })->values()->all();

        return [
            'req' => $req,
            'trail' => $trail,
            'submitter' => FormLogbookRequestHelper::submitterSummary($req),
            'docNoSuggestion' => FormLogbookRequestHelper::suggestDocumentNo($req),
        ];
    }
}; ?>

@php
    $st = strtolower(trim((string) ($req->status ?? 'pending')));
    $kind = strtolower(trim((string) ($req->request_kind ?? 'form')));
    $kindLabel = $kind === 'logbook' ? 'Logbook' : 'Form';
@endphp

<div class="ofi-page ofi-request-review-page">
    <div class="ofi-request-review-shell">
        <header class="ofi-request-review-top">
            <a href="{{ route('dcs.requests.index', absolute: false) }}" class="ofi-request-back">
                <i class="fa-solid fa-arrow-left"></i>
                <span>Back to Request</span>
            </a>

            <div class="ofi-request-review-heading">
                <div class="ofi-request-review-badges">
                    <span class="ofi-type-pill {{ $kind === 'logbook' ? 'is-logbook' : 'is-form-req' }}">
                        {{ $kind === 'logbook' ? 'LOGBOOK' : 'FORM' }}
                    </span>
                    @if($st === 'completed')
                        <span class="ofi-status-pill is-registered" id="flbHeaderStatusPill"><i class="fa-solid fa-check-double"></i> Registered</span>
                    @elseif($st === 'returned')
                        <span class="ofi-status-pill is-date-edit" id="flbHeaderStatusPill"><i class="fa-solid fa-comment-dots"></i> Remarks Sent</span>
                    @else
                        <span class="ofi-status-pill is-pending" id="flbHeaderStatusPill"><i class="fa-regular fa-clock"></i> Pending Review</span>
                    @endif
                    @if(((int) ($req->resubmission_count ?? 0)) > 0)
                        <span class="ofi-correction-applied-pill">
                            <i class="fa-solid fa-rotate" aria-hidden="true"></i>
                            Resubmitted ({{ (int) $req->resubmission_count }})
                        </span>
                    @endif
                </div>
                <h1>{{ $req->proposed_title }}</h1>
                <p>Submitted by <strong>{{ $submitter['name'] }}</strong> ({{ $submitter['office'] }}) · {{ $kindLabel }} Registration Request.</p>
            </div>
        </header>

        <div class="ofi-flb-review-grid">
            <section class="ofi-flb-panel">
                <div class="ofi-flb-panel-head">
                    <span class="ofi-flb-panel-title">
                        <i class="fa-solid fa-clipboard-list" aria-hidden="true"></i>
                        <span>{{ $kindLabel }} Request Details</span>
                    </span>
                    <span class="ofi-flb-panel-badge">{{ strtoupper($kindLabel) }} · #{{ $req->id }}</span>
                </div>
                <div class="ofi-flb-panel-body">
                    <div class="ofi-flb-title-block">
                        <span class="ofi-flb-meta-label">Proposed Title</span>
                        <div class="ofi-flb-title-val">{{ $req->proposed_title }}</div>
                    </div>

                    <div class="ofi-flb-meta-grid is-three">
                        <div class="ofi-flb-meta-cell">
                            <span class="ofi-flb-meta-label">Revision No.</span>
                            <div class="ofi-flb-meta-val">{{ $req->revision_no }}</div>
                        </div>
                        <div class="ofi-flb-meta-cell">
                            <span class="ofi-flb-meta-label">Proposed Effectivity Date</span>
                            <div class="ofi-flb-meta-val">{{ $req->proposed_effectivity_date ? \App\Helpers\RegisterQueryHelper::formatRdpPeriodDate($req->proposed_effectivity_date) : '—' }}</div>
                        </div>
                        <div class="ofi-flb-meta-cell">
                            <span class="ofi-flb-meta-label">Submitted On</span>
                            <div class="ofi-flb-meta-val">{{ $req->created_at ? \Carbon\Carbon::parse($req->created_at)->timezone('Asia/Manila')->format('M d, Y g:i A') : '—' }}</div>
                        </div>
                    </div>

                    <div class="ofi-flb-purpose-block">
                        <span class="ofi-flb-meta-label">Purpose</span>
                        <div class="ofi-flb-purpose-val">{{ $req->purpose }}</div>
                    </div>

                    <div class="ofi-flb-link-card">
                        <div style="min-width:0;flex:1;">
                            <span class="ofi-flb-link-kicker">
                                <i class="fa-solid fa-link" aria-hidden="true"></i> Template Link (Open to Review &amp; Comment)
                            </span>
                            <a href="{{ $req->template_link }}" target="_blank" rel="noopener noreferrer" class="ofi-flb-link-url">
                                {{ $req->template_link }}
                            </a>
                        </div>
                        <div class="ofi-flb-link-actions">
                            <button
                                type="button"
                                class="ofi-flb-link-btn is-copy"
                                onclick="navigator.clipboard?.writeText(@js($req->template_link)).then(() => { this.innerHTML = '<i class=\'fa-solid fa-check\'></i> Copied'; setTimeout(() => { this.innerHTML = '<i class=\'fa-regular fa-copy\'></i> Copy'; }, 1600); })"
                                title="Copy template URL"
                            >
                                <i class="fa-regular fa-copy" aria-hidden="true"></i> Copy
                            </button>
                            <a href="{{ $req->template_link }}" target="_blank" rel="noopener noreferrer" class="ofi-flb-link-btn is-open">
                                <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i> Open Template
                            </a>
                        </div>
                    </div>

                    @if(!empty($req->request_letter_path))
                        <div class="ofi-flb-link-card" style="margin-top:12px;">
                            <div style="min-width:0;flex:1;">
                                <span class="ofi-flb-link-kicker">
                                    <i class="fa-regular fa-file-pdf" aria-hidden="true"></i> Request Letter / Memo (PDF)
                                </span>
                                <div style="font-size:0.86rem;font-weight:600;word-break:break-word;margin-top:2px;">
                                    {{ $req->request_letter_original_name ?: basename((string) $req->request_letter_path) }}
                                </div>
                            </div>
                            <div class="ofi-flb-link-actions">
                                <a href="{{ route('dcs.office.form-requests.request-letter', ['id' => $req->id, 'download' => 1], absolute: false) }}" class="ofi-flb-link-btn is-copy">
                                    <i class="fa-solid fa-download" aria-hidden="true"></i> Download
                                </a>
                                <a href="{{ route('dcs.office.form-requests.request-letter', $req->id, absolute: false) }}" target="_blank" rel="noopener noreferrer" class="ofi-flb-link-btn is-open">
                                    <i class="fa-regular fa-eye" aria-hidden="true"></i> View PDF
                                </a>
                            </div>
                        </div>
                    @endif
                </div>
            </section>

            @php
                $isProceeded = !empty($req->proceeded_at) && $st !== 'completed';
                $completedAtVal = $req->completed_at ?? $req->registered_at ?? $req->updated_at ?? null;
            @endphp
            <aside class="ofi-request-actions {{ $isProceeded ? 'is-locked-overlay' : '' }}" id="flbActionsAside" style="align-self:start;position:relative;">
                <div class="ofi-request-actions-head">
                    @if($st === 'completed')
                        <h2>Request completed</h2>
                        <p>This {{ strtolower($kindLabel) }} request has already been registered and controlled.</p>
                    @else
                        <h2>{{ $kindLabel }} actions</h2>
                        <p>Review the template link, send remarks to <strong>{{ $submitter['office'] }}</strong> if revisions are needed, or proceed to registration once ready.</p>
                    @endif
                </div>

                @if($st === 'completed')
                    <div class="ofi-completed-summary-card" role="status">
                        <div class="ofi-completed-summary-head">
                            <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                            <strong>Already Registered &amp; Controlled</strong>
                        </div>
                        @if(! empty($completedAtVal))
                            <p class="ofi-completed-summary-meta">
                                Registered on {{ \Carbon\Carbon::parse($completedAtVal)->timezone('Asia/Manila')->format('M d, Y g:i A') }}
                            </p>
                        @endif
                    </div>
                @endif

                @include('pages.dcs.office.partials.request-trail-card', [
                    'trail' => $trail,
                    'open' => false,
                ])

                @if(!empty($req->template_link))
                    @php
                        $reviewHost = strtolower((string) (parse_url($req->template_link, PHP_URL_HOST) ?? ''));
                        $reviewSource = match (true) {
                            str_contains($reviewHost, 'docs.google.com') => 'Google Docs',
                            str_contains($reviewHost, 'drive.google.com') => 'Google Drive',
                            str_contains($reviewHost, 'onedrive') || str_contains($reviewHost, 'sharepoint') => 'OneDrive',
                            $reviewHost !== '' => preg_replace('/^www\./', '', $reviewHost),
                            default => 'External link',
                        };
                    @endphp
                    <div class="ofi-review-link-card">
                        <div class="ofi-review-link-head">
                            <span class="ofi-review-link-title">
                                <i class="fa-solid fa-link" aria-hidden="true"></i>
                                <span>Template link for review</span>
                            </span>
                            <span class="ofi-review-link-host">{{ $reviewSource }}</span>
                        </div>
                        <a
                            href="{{ $req->template_link }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="ofi-review-link-url"
                            title="{{ $req->template_link }}"
                        >
                            {{ $req->template_link }}
                        </a>
                        <div class="ofi-review-link-actions">
                            <a
                                href="{{ $req->template_link }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="ofi-review-link-btn is-open"
                            >
                                <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                                <span>Open template</span>
                            </a>
                            @if($st !== 'completed')
                                <button
                                    type="button"
                                    class="ofi-review-link-btn is-insert"
                                    onclick="(function(url){ var ta = document.getElementById('flbAdminRemarks'); if (!ta || ta.disabled) return; var cur = ta.value.trim(); ta.value = cur ? (cur + ' ' + url) : ('Please see attached comments: ' + url); ta.focus(); ta.dispatchEvent(new Event('input', { bubbles: true })); })(@js($req->template_link))"
                                >
                                    <i class="fa-solid fa-reply" aria-hidden="true"></i>
                                    <span>Insert in remarks</span>
                                </button>
                            @endif
                        </div>
                    </div>
                @endif

                @if($st !== 'completed')
                    @php
                        $isSentState = $st === 'returned';
                        $rawAdminRem = trim((string) ($req->admin_remarks ?? ''));
                        $adminRemParts = $rawAdminRem !== '' ? preg_split('/\R{1,2}Notes:\R/u', $rawAdminRem, 2) : ['', ''];
                        $adminMainRemark = trim((string) ($adminRemParts[0] ?? ''));
                        $adminExtraNotes = trim((string) ($adminRemParts[1] ?? ''));
                    @endphp
                    <div class="ofi-request-step ofi-unlock-block">
                        <div class="ofi-request-step-num" aria-hidden="true">1</div>
                        <div class="ofi-request-step-body">
                            <label class="ofi-unlock-label" for="flbAssignedDocNo">Assign control details &amp; send remarks</label>
                            <div class="ofi-flb-assign-grid">
                                <div class="ofi-flb-assign-field is-full">
                                    <label for="flbAssignedDocNo">Assigned Document No.</label>
                                    <input
                                        type="text"
                                        id="flbAssignedDocNo"
                                        class="ofi-flb-assign-input"
                                        maxlength="150"
                                        autocomplete="off"
                                        placeholder="{{ !empty($docNoSuggestion['suggested']) ? ('e.g. ' . $docNoSuggestion['suggested']) : 'Enter assigned document no.' }}"
                                        value="{{ $req->assigned_doc_no ?? '' }}"
                                        @disabled($isSentState)
                                    >
                                    @if(!empty($docNoSuggestion['suggested']))
                                        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-top:6px;padding:6px 9px;border-radius:8px;border:1px solid #bfdbfe;background:#eff6ff;font-size:0.75rem;color:#1e3a8a;">
                                            <span style="min-width:0;line-height:1.35;">
                                                Suggested: <strong>{{ $docNoSuggestion['suggested'] }}</strong>
                                                <span style="color:#475569;">
                                                    ({{ (int) ($docNoSuggestion['office_count'] ?? 0) }} controlled {{ (int) ($docNoSuggestion['office_count'] ?? 0) === 1 ? rtrim((string) ($docNoSuggestion['kind_plural'] ?? 'forms'), 's') : ($docNoSuggestion['kind_plural'] ?? 'forms') }} in {{ $docNoSuggestion['office_label'] ?? 'office' }})
                                                </span>
                                            </span>
                                            @unless($isSentState)
                                                <button
                                                    type="button"
                                                    style="flex-shrink:0;padding:3px 9px;border-radius:6px;border:1px solid #2563eb;background:#2563eb;color:#ffffff;font-size:0.72rem;font-weight:700;cursor:pointer;"
                                                    onclick="(function(val){ var inp = document.getElementById('flbAssignedDocNo'); if (!inp || inp.disabled) return; inp.value = val; inp.focus(); inp.dispatchEvent(new Event('input', { bubbles: true })); })(@js($docNoSuggestion['suggested']))"
                                                >
                                                    Use
                                                </button>
                                            @endunless
                                        </div>
                                    @endif
                                </div>
                                <div class="ofi-flb-assign-field">
                                    <label for="flbAssignedEffDate">Effectivity Date</label>
                                    <input
                                        type="date"
                                        id="flbAssignedEffDate"
                                        class="ofi-flb-assign-input"
                                        value="{{ ($req->assigned_effectivity_date ?? '') !== '' ? $req->assigned_effectivity_date : ($req->proposed_effectivity_date ?? '') }}"
                                        @disabled($isSentState)
                                    >
                                </div>
                                <div class="ofi-flb-assign-field">
                                    <label for="flbAssignedRevNo">Revision No.</label>
                                    <input
                                        type="text"
                                        id="flbAssignedRevNo"
                                        class="ofi-flb-assign-input"
                                        maxlength="40"
                                        value="{{ ($req->assigned_revision_no ?? '') !== '' ? $req->assigned_revision_no : ($req->revision_no ?? '0') }}"
                                        placeholder="0"
                                        @disabled($isSentState)
                                    >
                                </div>
                            </div>
                            <label class="ofi-flb-assign-sublabel" for="flbAdminRemarks">Remarks to office <span class="ofi-req">*</span></label>
                            <textarea
                                id="flbAdminRemarks"
                                class="ofi-unlock-reason ofi-flb-assign-textarea"
                                rows="3"
                                maxlength="3000"
                                placeholder="Describe what needs to be revised or insert the template link above…"
                                @disabled($isSentState)
                            >{{ $isSentState ? $adminMainRemark : '' }}</textarea>
                            <label class="ofi-flb-assign-sublabel" for="flbAdminNotes" style="margin-top:8px;">Additional notes / message for office (optional)</label>
                            <textarea
                                id="flbAdminNotes"
                                class="ofi-unlock-reason ofi-flb-assign-textarea"
                                rows="3"
                                maxlength="3000"
                                placeholder="Write additional instructions, comments, or paragraphs for the office…"
                                @disabled($isSentState)
                            >{{ $isSentState ? $adminExtraNotes : '' }}</textarea>
                            <div id="flbActionErr" class="ofi-alert err ofi-unlock-error" hidden role="alert"></div>
                            <button type="button" class="ofi-unlock-btn {{ $isSentState ? 'is-sent' : '' }}" id="flbSendRemarksBtn" @disabled($isSentState)>
                                <i class="fa-solid {{ $isSentState ? 'fa-lock' : 'fa-paper-plane' }}" id="flbSendRemarksIcon" aria-hidden="true"></i>
                                <span id="flbSendRemarksLabel">{{ $isSentState ? 'Remarks sent to office' : 'Send remarks to office' }}</span>
                            </button>
                            <div class="ofi-unlock-sent" id="flbRemarksSentBox" role="status" @if(! $isSentState) hidden @endif>
                                <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                                <div class="ofi-unlock-sent-body">
                                    <strong>Remarks already sent to the office</strong>
                                    <span id="flbRemarksSentDetail">
                                        Waiting for the office to revise and resubmit.
                                        @if(!empty($req->remarks_sent_at))
                                            Sent {{ \Carbon\Carbon::parse($req->remarks_sent_at)->timezone('Asia/Manila')->format('M d, Y g:i A') }}.
                                        @endif
                                    </span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="ofi-request-step is-final">
                        <div class="ofi-request-step-num" aria-hidden="true">2</div>
                        <div class="ofi-request-step-body">
                            <p class="ofi-request-step-label">Proceed to registration</p>
                            <div id="flbProceedWrap">
                                @if($isSentState)
                                    <button type="button" class="ofi-receive-proceed" disabled>
                                        Proceed to Registration
                                        <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                                    </button>
                                @else
                                    <button
                                        type="button"
                                        id="flbProceedBtn"
                                        class="ofi-receive-proceed"
                                    >
                                        Proceed to Registration
                                        <i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
                                    </button>
                                @endif
                            </div>
                            <p class="ofi-request-step-hint" id="flbProceedHint">
                                @if($isSentState)
                                    Waiting for the office to revise and resubmit based on your remarks before proceeding to registration.
                                @else
                                    Opens Document Registration prefilled with this {{ strtolower($kindLabel) }}'s details. Saving automatically completes this request.
                                @endif
                            </p>
                        </div>
                    </div>
                @endif

                @if($st !== 'completed')
                <div class="ofi-actions-lock-overlay" id="flbLockOverlay" @if(! $isProceeded) hidden @endif role="status">
                    <div class="ofi-actions-lock-card">
                        <div class="ofi-actions-lock-ico" aria-hidden="true"><i class="fa-solid fa-lock"></i></div>
                        <strong>Already Proceeded to Registration</strong>
                        <p id="flbLockMsg">This request has already been proceeded to registration. Finish it in the open registration tab or continue it from Drafts.</p>
                        <div class="ofi-actions-lock-btns">
                            <a href="{{ route('dcs.register.drafts', absolute: false) }}" class="ofi-actions-lock-link">
                                <i class="fa-solid fa-file-pen"></i> Open Drafts
                            </a>
                            <button type="button" class="ofi-actions-lock-refresh" onclick="window.location.reload()">
                                <i class="fa-solid fa-rotate-right"></i> Refresh
                            </button>
                        </div>
                    </div>
                </div>
                @endif
            </aside>
        </div>
    </div>
</div>

<script>
(function () {
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const remarksEl = document.getElementById('flbAdminRemarks');
    const notesEl = document.getElementById('flbAdminNotes');
    const docNoEl = document.getElementById('flbAssignedDocNo');
    const effDateEl = document.getElementById('flbAssignedEffDate');
    const revNoEl = document.getElementById('flbAssignedRevNo');
    const errEl = document.getElementById('flbActionErr');
    const okEl = document.getElementById('flbActionOk');
    const remarksBtn = document.getElementById('flbSendRemarksBtn');

    function showErr(msg) {
        if (okEl) okEl.hidden = true;
        if (errEl) { errEl.textContent = msg; errEl.hidden = false; }
    }
    function showOk(msg) {
        if (errEl) errEl.hidden = true;
        if (okEl) { okEl.textContent = msg; okEl.hidden = false; }
    }

    if (remarksEl) {
        remarksEl.addEventListener('input', () => {
            if (errEl && !errEl.hidden) errEl.hidden = true;
        });
    }

    if (remarksBtn) {
        remarksBtn.addEventListener('click', async () => {
            const remarks = (remarksEl ? remarksEl.value : '').trim();
            if (remarks.length < 2) {
                showErr('Please enter remarks before sending back to the office.');
                if (remarksEl) remarksEl.focus();
                return;
            }
            if (errEl) errEl.hidden = true;
            if (okEl) okEl.hidden = true;
            remarksBtn.disabled = true;
            try {
                const res = await fetch(@js(route('dcs.api.form-requests.remarks', $req->id, false)), {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        remarks,
                        additionalNotes: (notesEl ? notesEl.value : '').trim(),
                        assignedDocNo: (docNoEl ? docNoEl.value : '').trim(),
                        assignedEffectivityDate: (effDateEl ? effDateEl.value : '').trim(),
                        assignedRevisionNo: (revNoEl ? revNoEl.value : '').trim(),
                    }),
                });
                const data = await res.json().catch(() => ({}));
                if (!res.ok) {
                    showErr(data.message || 'Could not send remarks. Please try again.');
                    remarksBtn.disabled = false;
                    return;
                }
                // Update UI instantaneously in place (no page reload)
                remarksBtn.classList.add('is-sent');
                remarksBtn.disabled = true;
                const iconEl = document.getElementById('flbSendRemarksIcon');
                const lblEl = document.getElementById('flbSendRemarksLabel');
                if (iconEl) iconEl.className = 'fa-solid fa-lock';
                if (lblEl) lblEl.textContent = 'Remarks sent to office';

                [remarksEl, notesEl, docNoEl, effDateEl, revNoEl].forEach((el) => {
                    if (el) el.disabled = true;
                });

                const sentBox = document.getElementById('flbRemarksSentBox');
                const sentDetail = document.getElementById('flbRemarksSentDetail');
                if (sentBox) sentBox.hidden = false;
                if (sentDetail) sentDetail.textContent = 'Waiting for the office to revise and resubmit. Sent just now.';

                const proceedWrap = document.getElementById('flbProceedWrap');
                const proceedHint = document.getElementById('flbProceedHint');
                if (proceedWrap) {
                    proceedWrap.innerHTML = '<button type="button" class="ofi-receive-proceed" disabled>Proceed to Registration <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></button>';
                }
                if (proceedHint) {
                    proceedHint.textContent = 'Waiting for the office to revise and resubmit based on your remarks before proceeding to registration.';
                }

                const statusPill = document.getElementById('flbHeaderStatusPill');
                if (statusPill) {
                    statusPill.className = 'ofi-status-pill is-date-edit';
                    statusPill.innerHTML = '<i class="fa-solid fa-comment-dots"></i> Remarks Sent';
                }
            } catch (e) {
                showErr('Network error. Please try again.');
                remarksBtn.disabled = false;
            }
        });
    }

    const proceedBtn = document.getElementById('flbProceedBtn');
    const lockOverlay = document.getElementById('flbLockOverlay');
    const lockMsg = document.getElementById('flbLockMsg');
    const asideEl = document.getElementById('flbActionsAside');
    const lockStorageKey = 'dcs_req_locked_form_request_' + @js((int) $req->id);
    const lockStatusUrl = @js(route('dcs.api.requests.lock-status', ['type' => 'form_request', 'id' => $req->id], false));
    let lockPollTimer = null;

    function applyLiveLockOverlay(titleText, messageText) {
        if (lockOverlay) {
            const titleEl = lockOverlay.querySelector('strong');
            if (titleEl && titleText) titleEl.textContent = titleText;
            if (lockMsg && messageText) lockMsg.textContent = messageText;
            lockOverlay.hidden = false;
        }
        if (asideEl) asideEl.classList.add('is-locked-overlay');
        if (proceedBtn) proceedBtn.disabled = true;
        if (lockPollTimer) {
            clearInterval(lockPollTimer);
            lockPollTimer = null;
        }
    }

    async function checkLiveLockStatus() {
        if (!lockOverlay || !lockOverlay.hidden) return;
        if (document.visibilityState === 'hidden') return;
        try {
            const res = await fetch(lockStatusUrl, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
            });
            if (!res.ok) return;
            const data = await res.json().catch(() => ({}));
            if (data && data.locked) {
                applyLiveLockOverlay(data.title || 'Already Proceeded to Registration', data.message || 'This request has already been proceeded to registration.');
            }
        } catch (_) {}
    }

    const isAlreadyCompleted = @js($st === 'completed');

    if (!isAlreadyCompleted && lockOverlay && lockOverlay.hidden) {
        lockPollTimer = setInterval(checkLiveLockStatus, 3000);
        document.addEventListener('visibilitychange', () => {
            if (document.visibilityState === 'visible') checkLiveLockStatus();
        });
        window.addEventListener('storage', (e) => {
            if (e.key === lockStorageKey && e.newValue) {
                applyLiveLockOverlay('Already Proceeded to Registration', 'This request has already been proceeded to registration in another tab.');
            }
        });
    }

    if (proceedBtn) {
        proceedBtn.addEventListener('click', async () => {
            proceedBtn.disabled = true;
            try {
                const res = await fetch(@js(route('dcs.api.form-requests.begin-register', $req->id, false)), {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': csrf,
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        assignedDocNo: (docNoEl ? docNoEl.value : '').trim(),
                        assignedEffectivityDate: (effDateEl ? effDateEl.value : '').trim(),
                        assignedRevisionNo: (revNoEl ? revNoEl.value : '').trim(),
                    }),
                });
                const data = await res.json().catch(() => ({}));
                if (res.status === 409 || data.already_proceeded) {
                    applyLiveLockOverlay('Already Proceeded to Registration', data.message || 'This request has already been proceeded to registration.');
                    return;
                }
                if (!res.ok || !data.registerUrl) {
                    showErr(data.message || 'Could not proceed to registration.');
                    proceedBtn.disabled = false;
                    return;
                }
                try { localStorage.setItem(lockStorageKey, String(Date.now())); } catch (_) {}
                window.location.href = data.registerUrl;
            } catch (e) {
                showErr('Network error. Please try again.');
                proceedBtn.disabled = false;
            }
        });
    }
})();
</script>
