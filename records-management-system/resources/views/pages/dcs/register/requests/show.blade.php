{{--
  DCS PAGE: RFIU review one office intake
  FILE: resources/views/pages/dcs/register/requests/show.blade.php
  DEBUG: OfficeIntakeHelper::requestReviewPayload / beginRegister
--}}
<?php

/**
 * DCS file: One office intake request. Review, then Proceed to Registration. Print-and-sign is a separate notice.
 */

use App\Helpers\OfficeIntakeHelper;
use App\Helpers\RegisterQueryHelper;
use Illuminate\Http\RedirectResponse;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
    public string $type;
    public int $id;

    /**
     * Initializes component state, authorization gates, and default configurations.
     *
     * @param string $type
     * @param mixed $id
     *
     * @return ?RedirectResponse
     */
    public function mount(string $type, $id): ?RedirectResponse
    {
        abort_unless(RegisterQueryHelper::canBrowseAllOfficeIntake(), 403);
        $this->type = strtolower($type);
        abort_unless(in_array($this->type, ['drf', 'dcn'], true), 404);
        $this->id = (int) $id;

        $payload = OfficeIntakeHelper::requestReviewPayload($this->type, $this->id, true);
        if (! $payload) {
            session()->flash('info', 'This submission was not found.');

            return new RedirectResponse(route('dcs.requests.index', absolute: false));
        }

        return null;
    }

    /**
     * Supplies view data, query collections, and metrics to the Blade template.
     * @return array
     */
    public function with(): array
    {
        $payload = OfficeIntakeHelper::requestReviewPayload($this->type, $this->id, true);
        abort_unless($payload, 404);

        $dcnPrintUrl = null;
        $drfPrintUrl = null;
        $linkedDrfId = null;
        $linkedDcnId = null;
        $previewDocs = [];

        if ($this->type === 'dcn') {
            $dcnPrintUrl = route('dcs.office.dcn.print', ['id' => $this->id, 'view' => 1], absolute: false);
            $linkedDrfId = OfficeIntakeHelper::findLinkedDrfIdForOfficeDcn($this->id);
            $previewDocs[] = [
                'key' => 'dcn',
                'label' => 'DCN',
                'url' => $dcnPrintUrl,
            ];
            if ($linkedDrfId) {
                $drfPrintUrl = route('dcs.office.drf.print', ['id' => $linkedDrfId, 'view' => 1], absolute: false);
                $previewDocs[] = [
                    'key' => 'drf',
                    'label' => 'DRF',
                    'url' => $drfPrintUrl,
                ];
            }
        } else {
            $drfPrintUrl = route('dcs.office.drf.print', ['id' => $this->id, 'view' => 1], absolute: false);
            $linkedDcnId = OfficeIntakeHelper::findSourceDcnIdForOfficeDrf($this->id);
            if ($linkedDcnId) {
                $dcnPrintUrl = route('dcs.office.dcn.print', ['id' => $linkedDcnId, 'view' => 1], absolute: false);
                $previewDocs[] = [
                    'key' => 'dcn',
                    'label' => 'DCN',
                    'url' => $dcnPrintUrl,
                ];
            }
            $previewDocs[] = [
                'key' => 'drf',
                'label' => 'DRF',
                'url' => $drfPrintUrl,
            ];
        }

        $activeKey = $this->type === 'dcn' ? 'dcn' : 'drf';
        $printUrl = $this->type === 'dcn' ? $dcnPrintUrl : $drfPrintUrl;

        $linkedPayload = null;
        $linkedType = $linkedDrfId ? 'drf' : ($linkedDcnId ? 'dcn' : null);
        $linkedId = $linkedDrfId ?: $linkedDcnId;
        if ($linkedType && $linkedId) {
            $linkedPayload = OfficeIntakeHelper::modalPayload($linkedType, (int) $linkedId);
        }

        $registerFromDcn = $this->type === 'dcn' || $linkedType === 'dcn';
        $proceedType = $registerFromDcn ? 'dcn' : $this->type;
        $proceedId = $this->type === 'dcn'
            ? $this->id
            : ($linkedType === 'dcn' ? (int) $linkedId : $this->id);
        $proceedPayload = $payload;
        if ($proceedType === 'dcn' && $this->type !== 'dcn' && $linkedPayload) {
            $proceedPayload = $linkedPayload;
        }
        $proceedUrl = $proceedPayload['registerUrl'] ?? '';

        if ($linkedPayload) {
            $primaryPanelPayload = ($payload['type'] ?? $this->type) === 'dcn' ? $payload : $linkedPayload;
            $peerPanelPayload = ($payload['type'] ?? $this->type) === 'dcn' ? $linkedPayload : $payload;
            $combinedPayload = $primaryPanelPayload;
            $combinedPayload['received'] = ! empty($primaryPanelPayload['received']) && ! empty($peerPanelPayload['received']);
            $combinedPayload['printNotified'] = ! empty($primaryPanelPayload['printNotified']) && ! empty($peerPanelPayload['printNotified']);
            $combinedPayload['editUnlocked'] = ! empty($primaryPanelPayload['editUnlocked']) || ! empty($peerPanelPayload['editUnlocked']);
            $combinedPayload['editUnlockReason'] = trim((string) ($primaryPanelPayload['editUnlockReason'] ?? '')) !== ''
                ? $primaryPanelPayload['editUnlockReason']
                : ($peerPanelPayload['editUnlockReason'] ?? '');
            $combinedPayload['editUnlockedAt'] = $primaryPanelPayload['editUnlockedAt'] ?? ($peerPanelPayload['editUnlockedAt'] ?? null);
            $combinedPayload['canRegister'] = ! empty($proceedPayload['canRegister']);

            $actionPanels = [[
                'key' => 'all',
                'payload' => $combinedPayload,
                'isPaired' => true,
                'displayLabel' => 'DCN & DRF',
                'pairType' => (string) ($peerPanelPayload['type'] ?? ''),
                'pairId' => (int) ($peerPanelPayload['id'] ?? 0),
                'pairReceived' => true,
                'pairNotified' => true,
                'pairLabel' => '',
                'proceedType' => $proceedType,
                'proceedId' => $proceedId,
                'registerUrl' => $proceedUrl,
            ]];
        } else {
            $actionPanels = [[
                'key' => $payload['type'] ?? $this->type,
                'payload' => $payload,
                'isPaired' => false,
                'displayLabel' => strtoupper((string) ($payload['type'] ?? $this->type)),
                'pairType' => '',
                'pairId' => 0,
                'pairReceived' => true,
                'pairNotified' => true,
                'pairLabel' => '',
                'proceedType' => $proceedType,
                'proceedId' => $proceedId,
                'registerUrl' => $proceedUrl,
            ]];
        }

        $rawRecord = $this->type === 'dcn'
            ? OfficeIntakeHelper::findOfficeDcn($this->id)
            : OfficeIntakeHelper::findOfficeDrf($this->id);
        $dateEditState = $rawRecord
            ? OfficeIntakeHelper::dateEditState($this->type, $rawRecord)
            : [];

        return [
            'payload' => $payload,
            'printUrl' => $printUrl,
            'previewDocs' => $previewDocs,
            'activePreviewKey' => $activeKey,
            'linkedDrfId' => $linkedDrfId,
            'linkedDcnId' => $linkedDcnId,
            'actionPanels' => $actionPanels,
            'dateEditState' => $dateEditState,
        ];
    }
}; ?>

@php
    $p = $payload;
    $isReceived = ! empty($p['received']);
@endphp

<div class="ofi-page ofi-request-review-page">
    <div class="ofi-request-review-shell">
        <header class="ofi-request-review-top">
            <a href="{{ route('dcs.requests.index', absolute: false) }}" class="ofi-request-back">
                <i class="fa-solid fa-arrow-left"></i>
                <span>Back to Request</span>
            </a>

            <div class="ofi-request-review-heading">
                @php $hasPairedForm = !empty($linkedDrfId) || !empty($linkedDcnId); @endphp
                <div class="ofi-request-review-badges">
                    @if($hasPairedForm)
                        <span class="ofi-type-pill is-dcn">DCN</span>
                        <span class="ofi-type-pill is-drf">DRF</span>
                    @else
                        <span class="ofi-type-pill is-{{ $type }}">{{ strtoupper($type) }}</span>
                    @endif
                    @php
                        $headerNonOriginStatus = (string) ($actionPanels[0]['payload']['nonOriginStatus'] ?? '');
                        $headerDateEditStatus = strtolower(trim((string) ($dateEditState['status'] ?? '')));
                    @endphp
                    @if($headerNonOriginStatus === 'pending')
                        <span class="ofi-status-pill is-pending">Non-originating · Needs approval</span>
                    @elseif($headerNonOriginStatus === 'approved')
                        <span class="ofi-status-pill is-received">Non-originating · Approved</span>
                    @elseif($headerNonOriginStatus === 'rejected')
                        <span class="ofi-status-pill is-correction">Non-originating · Rejected</span>
                    @endif
                    @if($headerDateEditStatus === 'pending')
                        <span class="ofi-status-pill is-date-edit"><i class="fa-regular fa-calendar-check" aria-hidden="true"></i> Date Edit Pending</span>
                    @elseif($headerDateEditStatus === 'approved')
                        <span class="ofi-status-pill is-date-edit-approved"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i> Date Edit Unlocked</span>
                    @elseif(!empty($p['completed']))
                        <span class="ofi-status-pill is-registered">Registered</span>
                    @elseif($isReceived)
                        <span class="ofi-status-pill is-received">Received</span>
                    @else
                        <span class="ofi-status-pill is-pending">Awaiting receive</span>
                    @endif
                </div>
                <h1>{{ $hasPairedForm ? 'Office DCN & DRF Submission' : ($p['title'] ?? 'Office submission') }}</h1>
                <p>{{ $p['subtitle'] ?? 'Review the submitted form, confirm receipt, then proceed to registration.' }}</p>
            </div>
        </header>

        <div class="ofi-request-review-layout">
            <section class="ofi-request-preview-panel" aria-label="Form preview">
                <div class="ofi-request-preview-bar">
                    <span><i class="fa-regular fa-file-lines"></i> Print preview</span>
                    <div class="ofi-request-preview-bar-right">
                        @if(count($previewDocs) > 1)
                            <div class="ofi-preview-switch" role="tablist" aria-label="Preview form">
                                @foreach($previewDocs as $doc)
                                    <button
                                        type="button"
                                        class="ofi-preview-switch-btn{{ ($doc['key'] ?? '') === $activePreviewKey ? ' is-active' : '' }}"
                                        role="tab"
                                        aria-selected="{{ ($doc['key'] ?? '') === $activePreviewKey ? 'true' : 'false' }}"
                                        data-ofi-preview-key="{{ $doc['key'] }}"
                                        data-ofi-preview-url="{{ $doc['url'] }}"
                                    >{{ $doc['label'] }}</button>
                                @endforeach
                            </div>
                        @endif
                        <span class="ofi-request-preview-hint">View only</span>
                    </div>
                </div>
                <div class="ofi-request-preview-wrap">
                    <iframe
                        id="ofiRequestPreviewFrame"
                        class="ofi-request-preview"
                        title="Form preview"
                        src="{{ $printUrl }}"
                    ></iframe>
                </div>
            </section>

            @if(! empty($payload['isDateEditReview']))
                <aside class="ofi-request-actions">
                    <div class="ofi-request-actions-head">
                        <h2>Date edit approval</h2>
                        <p>Review the office's reason alongside the print preview, then approve or decline the one-time {{ strtoupper($type) }} date correction.</p>
                    </div>
                    @include('pages.dcs.office.partials.date-edit-workflow', [
                        'dateEditType' => $type,
                        'dateEditId' => $id,
                        'dateEditState' => $dateEditState ?? [],
                        'dateEditInSidebar' => true,
                    ])
                    @include('pages.dcs.office.partials.request-trail-card', [
                        'trail' => $payload['trail'] ?? [],
                        'highlightLatestCorrection' => false,
                    ])
                </aside>
            @elseif(! empty($payload['isCompleted']))
                <aside class="ofi-request-actions">
                    <div class="ofi-request-actions-head">
                        <h2>Request completed</h2>
                        <p>This {{ strtoupper($type) }} has already proceeded to document registration.</p>
                    </div>
                    <div class="ofi-completed-summary-card" role="status">
                        <div class="ofi-completed-summary-head">
                            <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                            <strong>{{ ! empty($payload['isRegistered']) ? 'Already Registered & Controlled' : 'Proceeded to Registration' }}</strong>
                        </div>
                        @if(! empty($payload['completedAt']))
                            <p class="ofi-completed-summary-meta">
                                {{ ! empty($payload['isRegistered']) ? 'Registered' : 'Proceeded' }} on
                                {{ \Carbon\Carbon::parse($payload['completedAt'])->timezone('Asia/Manila')->format('M d, Y g:i A') }}
                            </p>
                        @endif
                        @if(empty($payload['isRegistered']) && \App\Helpers\OfficeIntakeHelper::isIntakeClaimedPending($type, $id))
                            <a href="{{ \App\Helpers\OfficeIntakeHelper::registerContinueUrl($type, $id) }}" class="ofi-receive-proceed" style="text-decoration:none;margin-top:8px;">
                                Resume Registration <i class="fa-solid fa-arrow-right"></i>
                            </a>
                        @endif
                    </div>
                    @include('pages.dcs.office.partials.request-trail-card', [
                        'trail' => $payload['trail'] ?? [],
                        'highlightLatestCorrection' => false,
                    ])
                </aside>
            @else
            @foreach($actionPanels as $panel)
                @php
                    $ap = $panel['payload'];
                    $panelType = (string) ($ap['type'] ?? $panel['key']);
                    $panelIsPaired = ! empty($panel['isPaired']);
                    $panelDisplayLabel = (string) ($panel['displayLabel'] ?? strtoupper($panelType));
                    $panelPairType = (string) ($panel['pairType'] ?? '');
                    $panelPairId = (int) ($panel['pairId'] ?? 0);
                    $panelReceived = ! empty($ap['received']);
                    $panelNotified = ! empty($ap['printNotified']);
                    $panelSelfPrintActive = \App\Services\DcsGovernanceService::isOfficeSelfPrintAllowed();
                    $panelPrintGateMet = $panelNotified || $panelSelfPrintActive;
                    $panelEditUnlocked = ! empty($ap['editUnlocked']);
                    $panelNonOriginStatus = (string) ($ap['nonOriginStatus'] ?? '');
                    $panelNonOriginPending = $panelNonOriginStatus === 'pending';
                    $panelNonOriginApproved = $panelNonOriginStatus === 'approved';
                    $panelNonOriginRejected = $panelNonOriginStatus === 'rejected';
                    $panelNonOriginBlocked = $panelNonOriginPending || $panelNonOriginRejected;
                    $panelNonOriginDcnId = $panelType === 'dcn' ? (int) ($ap['id'] ?? 0) : ($panelPairType === 'dcn' ? $panelPairId : 0);
                    $panelPairPending = empty($panel['pairReceived']) && ($panel['pairLabel'] ?? '') !== '';
                    $panelPairNotifyPending = ! $panelSelfPrintActive && empty($panel['pairNotified']) && ($panel['pairLabel'] ?? '') !== '';
                    $panelCanProceed = ! $panelNonOriginBlocked && $panelReceived && $panelPrintGateMet && ! $panelEditUnlocked && ! $panelPairPending && ! $panelPairNotifyPending && ! empty($ap['canRegister']) && ! empty($panel['registerUrl']);
                @endphp
                <aside class="ofi-request-actions" data-ofi-actions data-preview-key="{{ $panel['key'] }}"
                    @if($panel['key'] !== 'all' && $panel['key'] !== $activePreviewKey) hidden @endif
                    data-type="{{ $panelType }}"
                    data-id="{{ (int) ($ap['id'] ?? 0) }}"
                    data-pair-type="{{ $panelPairType }}"
                    data-pair-id="{{ $panelPairId > 0 ? $panelPairId : '' }}"
                    data-display-label="{{ $panelDisplayLabel }}"
                    data-proceed-type="{{ $panel['proceedType'] }}"
                    data-proceed-id="{{ (int) $panel['proceedId'] }}"
                    data-register-url="{{ $panel['registerUrl'] ?? '' }}"
                    data-can-register="{{ !empty($ap['canRegister']) ? '1' : '0' }}"
                    data-received="{{ $panelReceived ? '1' : '0' }}"
                    data-pair-received="{{ $panelPairPending ? '0' : '1' }}"
                    data-pair-notified="{{ $panelPairNotifyPending ? '0' : '1' }}"
                    data-pair-label="{{ $panel['pairLabel'] ?? '' }}"
                    data-print-notified="{{ $panelPrintGateMet ? '1' : '0' }}"
                    data-edit-unlocked="{{ $panelEditUnlocked ? '1' : '0' }}"
                >
                    <div class="ofi-request-actions-head">
                        <h2>{{ $panelDisplayLabel }} actions</h2>
                        @if($panelSelfPrintActive)
                            <p>Office Self-Print is enabled. Confirm you have the signed hard {{ $panelIsPaired ? 'copies' : 'copy' }}, then proceed directly to registration.</p>
                        @else
                            <p>Notify the office when {{ $panelIsPaired ? 'these forms are' : 'this ' . $panelDisplayLabel . ' is' }} correct, confirm you have the signed hard {{ $panelIsPaired ? 'copies' : 'copy' }}, then proceed to registration.</p>
                        @endif
                    </div>
                    @php
                        $panelTrail = \App\Helpers\OfficeIntakeHelper::getIntakeTrail($panelType, (int) ($ap['id'] ?? $id));
                    @endphp
                    @include('pages.dcs.office.partials.request-trail-card', [
                        'trail' => $panelTrail,
                        'highlightLatestCorrection' => ! $panelEditUnlocked,
                    ])
                    @if(! empty($dateEditState['status']))
                        @include('pages.dcs.office.partials.date-edit-workflow', [
                            'dateEditType' => $type,
                            'dateEditId' => $id,
                            'dateEditState' => $dateEditState ?? [],
                            'dateEditInSidebar' => true,
                        ])
                    @endif

                    @php
                        $panelReviewLinks = array_values(array_unique(array_filter([
                            \App\Helpers\OfficeIntakeHelper::intakeReviewLink($panelType, (int) ($ap['id'] ?? 0)),
                            ($panelPairType !== '' && $panelPairId > 0) ? \App\Helpers\OfficeIntakeHelper::intakeReviewLink($panelPairType, $panelPairId) : '',
                        ])));
                    @endphp
                    @foreach($panelReviewLinks as $panelReviewLink)
                        @php
                            $reviewHost = strtolower((string) (parse_url($panelReviewLink, PHP_URL_HOST) ?? ''));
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
                                    <span>Document link for review</span>
                                </span>
                                <span class="ofi-review-link-host">{{ $reviewSource }}</span>
                            </div>
                            <a
                                href="{{ $panelReviewLink }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="ofi-review-link-url"
                                title="{{ $panelReviewLink }}"
                            >
                                {{ $panelReviewLink }}
                            </a>
                            <div class="ofi-review-link-actions">
                                <a
                                    href="{{ $panelReviewLink }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="ofi-review-link-btn is-open"
                                >
                                    <i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i>
                                    <span>Open document</span>
                                </a>
                                <button
                                    type="button"
                                    class="ofi-review-link-btn is-insert"
                                    onclick="(function(btn, url){ var aside = btn.closest('[data-ofi-actions]'); var ta = aside && aside.querySelector('[data-ofi-unlock-reason]'); if (!ta || ta.disabled) return; var cur = ta.value.trim(); ta.value = cur ? (cur + ' ' + url) : ('Please see attached comments: ' + url); ta.focus(); ta.dispatchEvent(new Event('input', { bubbles: true })); })(this, @js($panelReviewLink))"
                                >
                                    <i class="fa-solid fa-reply" aria-hidden="true"></i>
                                    <span>Insert in return</span>
                                </button>
                            </div>
                        </div>
                    @endforeach

                    @if($panelNonOriginStatus !== '' && $panelNonOriginDcnId > 0)
                        <div class="ofi-non-origin-card {{ $panelNonOriginRejected ? 'is-rejected' : ($panelNonOriginApproved ? 'is-approved' : '') }}">
                            <div class="ofi-non-origin-head">
                                <span class="ofi-non-origin-icon" aria-hidden="true">
                                    <i class="fa-solid fa-{{ $panelNonOriginRejected ? 'xmark' : ($panelNonOriginApproved ? 'check' : 'shield-halved') }}"></i>
                                </span>
                                <span>
                                    @if($panelNonOriginPending)
                                        Non-originating revision · Approval required
                                    @elseif($panelNonOriginApproved)
                                        Non-originating revision approved
                                    @else
                                        Non-originating revision rejected
                                    @endif
                                </span>
                            </div>
                            <p class="ofi-non-origin-copy">
                                @if(!empty($ap['nonOriginOriginalOffices']))
                                    Originally created by <strong>{{ $ap['nonOriginOriginalOffices'] }}</strong>.
                                @else
                                    Submitted by a non-originating office.
                                @endif
                                @if($panelNonOriginPending)
                                    Approve or reject before unlocking print &amp; sign.
                                @elseif($panelNonOriginApproved)
                                    Approved
                                    @if(!empty($ap['nonOriginApprovedAt'])) on {{ $ap['nonOriginApprovedAt'] }} @endif
                                    @if(!empty($ap['nonOriginApprovedBy'])) by {{ $ap['nonOriginApprovedBy'] }} @endif.
                                @elseif(!empty($ap['nonOriginRejectionReason']))
                                    <br><strong>Rejection reason:</strong> {{ $ap['nonOriginRejectionReason'] }}
                                @endif
                            </p>
                            @if(!empty($ap['nonOriginRevisionReason']))
                                <div class="ofi-non-origin-submitted-reason">
                                    <span class="ofi-non-origin-submitted-reason-label">OFFICE'S REASON FOR REVISION</span>
                                    <p>{{ $ap['nonOriginRevisionReason'] }}</p>
                                </div>
                            @endif
                            @if($panelNonOriginPending)
                                <div id="ofiNonOriginErr" class="ofi-alert err" hidden role="alert"></div>
                                <textarea
                                    id="ofiNonOriginRejectReason"
                                    class="ofi-unlock-reason"
                                    rows="2"
                                    maxlength="1000"
                                    placeholder="Required only if rejecting — explain why…"
                                ></textarea>
                                <div class="ofi-non-origin-actions">
                                    <button
                                        type="button"
                                        class="ofi-non-origin-btn is-approve"
                                        onclick="(async function(btn){ btn.disabled = true; var err = document.getElementById('ofiNonOriginErr'); if (err) err.hidden = true; try { var res = await fetch(@js(route('dcs.api.office-intake.dcn.approve-non-origin', $panelNonOriginDcnId, false)), { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' }); var data = await res.json().catch(function(){ return {}; }); if (!res.ok) { if (err) { err.textContent = data.message || 'Could not approve.'; err.hidden = false; } btn.disabled = false; return; } window.location.reload(); } catch (e) { if (err) { err.textContent = 'Network error. Try again.'; err.hidden = false; } btn.disabled = false; } })(this)"
                                    >
                                        <i class="fa-solid fa-check"></i> Approve
                                    </button>
                                    <button
                                        type="button"
                                        class="ofi-non-origin-btn is-reject"
                                        onclick="(async function(btn){ var ta = document.getElementById('ofiNonOriginRejectReason'); var reason = (ta ? ta.value : '').trim(); var err = document.getElementById('ofiNonOriginErr'); if (!reason) { if (err) { err.textContent = 'Please enter a reason before rejecting.'; err.hidden = false; } if (ta) ta.focus(); return; } btn.disabled = true; if (err) err.hidden = true; try { var res = await fetch(@js(route('dcs.api.office-intake.dcn.reject-non-origin', $panelNonOriginDcnId, false)), { method: 'POST', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '', 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin', body: JSON.stringify({ reason: reason }) }); var data = await res.json().catch(function(){ return {}; }); if (!res.ok) { if (err) { err.textContent = data.message || 'Could not reject.'; err.hidden = false; } btn.disabled = false; return; } window.location.href = @js(route('dcs.requests.index', absolute: false)); } catch (e) { if (err) { err.textContent = 'Network error. Try again.'; err.hidden = false; } btn.disabled = false; } })(this)"
                                    >
                                        <i class="fa-solid fa-xmark"></i> Reject
                                    </button>
                                </div>
                            @endif
                        </div>
                    @endif

                    @unless($panelSelfPrintActive)
                    <div class="ofi-request-step" data-ofi-notify-block>
                        <div class="ofi-request-step-num" aria-hidden="true">1</div>
                        <div class="ofi-request-step-body">
                            <p class="ofi-request-step-label">Notify office — ready to print &amp; sign</p>
                            <p class="ofi-request-step-hint">
                                Tell the submitting office {{ $panelIsPaired ? 'both DCN & DRF look' : 'this ' . $panelDisplayLabel . ' looks' }} correct so they can print, sign, and bring the hard {{ $panelIsPaired ? 'copies' : 'copy' }} to the Records Office.
                            </p>
                            <textarea
                                data-ofi-notify-remarks
                                class="ofi-unlock-reason"
                                rows="2"
                                maxlength="1000"
                                placeholder="Optional remarks for the office (leave blank to omit)…"
                                @disabled($panelEditUnlocked || $panelNonOriginBlocked)
                            >{{ $ap['printNotifyRemarks'] ?? '' }}</textarea>
                            <button type="button" class="ofi-notify-print-btn" data-ofi-notify-btn
                                @disabled($panelEditUnlocked || $panelNonOriginBlocked)
                                title="{{ $panelNonOriginBlocked ? 'Approve the non-originating office revision request first.' : ($panelEditUnlocked ? 'Wait for the office to edit and resubmit before notifying them to print and sign.' : '') }}">
                                <i class="fa-regular fa-bell"></i>
                                <span data-ofi-notify-label>{{ $panelNotified ? 'Resend print & sign notice' : 'Notify client to print & sign' }}</span>
                            </button>
                            <p class="ofi-receive-meta" data-ofi-notify-wait @if(! $panelEditUnlocked) hidden @endif>
                                Waiting for office resubmit — notify unlocks after they edit and save again.
                            </p>
                            <p class="ofi-receive-meta" data-ofi-notify-meta @if(! $panelNotified || $panelEditUnlocked) hidden @endif>
                                @if($panelNotified)
                                    Client notified
                                    @if(!empty($ap['printNotifiedAt'])) on {{ $ap['printNotifiedAt'] }} @endif
                                    @if(!empty($ap['printNotifiedBy'])) by {{ $ap['printNotifiedBy'] }} @endif
                                @endif
                            </p>
                        </div>
                    </div>
                    @endunless

                    <div class="ofi-request-step" data-ofi-receive-block>
                        <div class="ofi-request-step-num" aria-hidden="true">{{ $panelSelfPrintActive ? '1' : '2' }}</div>
                        <div class="ofi-request-step-body">
                            <label class="ofi-receive-check {{ (! $panelPrintGateMet || $panelEditUnlocked || $panelNonOriginBlocked) ? 'is-disabled' : '' }}" data-ofi-receive-label>
                                <input
                                    type="checkbox"
                                    data-ofi-received
                                    @checked($panelReceived)
                                    @disabled(! $panelPrintGateMet || $panelEditUnlocked || $panelNonOriginBlocked)
                                >
                                <span>I have received the signed {{ $panelDisplayLabel }} and verified that the data matches this submission.</span>
                            </label>
                            <p class="ofi-receive-meta" data-ofi-receive-meta @if(! $panelReceived) hidden @endif>
                                @if($panelReceived)
                                    {{ $panelDisplayLabel }} received
                                    @if(!empty($ap['receivedAt'])) on {{ $ap['receivedAt'] }} @endif
                                    @if(!empty($ap['receivedBy'])) by {{ $ap['receivedBy'] }} @endif
                                @endif
                            </p>
                        </div>
                    </div>

                    <div class="ofi-request-step ofi-unlock-block" data-ofi-unlock-block @if($panelReceived || $panelPrintGateMet) hidden @endif>
                        <div class="ofi-request-step-num" aria-hidden="true">{{ $panelSelfPrintActive ? '2' : '3' }}</div>
                        <div class="ofi-request-step-body">
                            <label class="ofi-unlock-label">Return for correction</label>
                            <textarea
                                data-ofi-unlock-reason
                                class="ofi-unlock-reason"
                                rows="3"
                                maxlength="1000"
                                placeholder="Describe what is wrong so the office can fix it…"
                                @disabled($panelNotified || !empty($ap['editUnlocked']))
                            >{{ $ap['editUnlockReason'] ?? '' }}</textarea>
                            <div class="ofi-alert err ofi-unlock-error" data-ofi-unlock-error hidden role="alert"></div>
                            <button type="button" class="ofi-unlock-btn {{ !empty($ap['editUnlocked']) && ! $panelNotified ? 'is-sent' : '' }}" data-ofi-unlock-btn
                                @disabled($panelNotified || !empty($ap['editUnlocked']))
                                title="{{ $panelNotified ? 'Not available after notifying the office that the form is correct.' : (!empty($ap['editUnlocked']) ? 'Correction was already sent to the office.' : '') }}">
                                <i class="fa-solid fa-{{ $panelNotified || !empty($ap['editUnlocked']) ? 'lock' : 'unlock' }}"></i>
                                <span data-ofi-unlock-btn-label>{{ !empty($ap['editUnlocked']) && ! $panelNotified ? 'Edit enabled for office' : 'Enable edit for office' }}</span>
                            </button>
                            <div
                                class="ofi-unlock-sent"
                                data-ofi-unlock-sent
                                role="status"
                                @if(empty($ap['editUnlocked']) || $panelNotified) hidden @endif
                            >
                                <i class="fa-solid fa-paper-plane" aria-hidden="true"></i>
                                <div class="ofi-unlock-sent-body">
                                    <strong>Correction already sent to the office</strong>
                                    <span data-ofi-unlock-sent-detail>
                                        They can edit and resubmit this form.
                                        @if(!empty($ap['editUnlockedAt']))
                                            Sent {{ $ap['editUnlockedAt'] }}.
                                        @endif
                                    </span>
                                </div>
                            </div>
                            <p class="ofi-receive-meta" data-ofi-unlock-meta @if(! $panelNotified) hidden @endif>
                                @if($panelNotified)
                                    Locked — office was already notified that this submission is correct.
                                @endif
                            </p>
                        </div>
                    </div>

                    <div class="ofi-request-step is-final" data-ofi-final-step>
                        <div class="ofi-request-step-num" aria-hidden="true">3</div>
                        <div class="ofi-request-step-body">
                            <p class="ofi-request-step-label">Proceed to registration</p>
                            <div class="ofi-alert err" data-ofi-action-error hidden></div>
                            <div data-ofi-proceed-wrap>
                            <button type="button" class="ofi-receive-proceed" data-ofi-proceed
                                @disabled(! $panelCanProceed)>
                                Proceed to Registration
                                <i class="fa-solid fa-arrow-right"></i>
                            </button>
                            </div>
                            <p class="ofi-request-step-hint" data-ofi-proceed-hint @if($panelCanProceed) hidden @endif>
                                @if($panelEditUnlocked)
                                    Wait for the submitting office to edit and resubmit this {{ strtoupper($panelType) }} before registration.
                                @elseif(! $panelNotified)
                                    Notify the submitting office that this {{ strtoupper($panelType) }} is correct before registration.
                                @elseif($panelPairNotifyPending)
                                    Notify the office for the linked {{ $panel['pairLabel'] }} as well — one notice is sent when both are confirmed.
                                @elseif(! $panelReceived)
                                    Confirm receipt of the signed {{ strtoupper($panelType) }} first to unlock registration.
                                @elseif($panelPairPending)
                                    Switch to the {{ $panel['pairLabel'] }} preview and confirm receipt of that signed form before registration.
                                @elseif(empty($ap['canRegister']))
                                    Your account cannot open Document Registration for this intake.
                                @elseif(empty($panel['registerUrl']))
                                    Registration link is missing. Refresh this page and try again.
                                @else
                                    Complete the steps above to unlock registration.
                                @endif
                            </p>
                        </div>
                    </div>
                    <div class="ofi-actions-lock-overlay" data-ofi-lock-overlay hidden role="status">
                        <div class="ofi-actions-lock-card">
                            <div class="ofi-actions-lock-ico" aria-hidden="true"><i class="fa-solid fa-lock"></i></div>
                            <strong data-ofi-lock-title>Already Proceeded to Registration</strong>
                            <p data-ofi-lock-msg>This request has already been proceeded to registration in another tab.</p>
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
                </aside>
            @endforeach
            @endif
        </div>
    </div>

    <div class="ofi-confirm-dialog-overlay" id="ofiConfirmDialog" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="ofiConfirmDialogTitle">
        <div class="ofi-confirm-dialog">
            <div class="ofi-confirm-dialog-header">
                <span class="ofi-confirm-dialog-icon" aria-hidden="true"><i class="fa-solid fa-bell"></i></span>
                <h3 id="ofiConfirmDialogTitle">Resend notification?</h3>
            </div>
            <div class="ofi-confirm-dialog-body" id="ofiConfirmDialogMessage">
                Resend the print &amp; sign notification to the submitting office?
            </div>
            <div class="ofi-confirm-dialog-footer">
                <button type="button" class="ofi-confirm-dialog-btn ofi-confirm-dialog-btn-cancel" data-ofi-confirm-cancel>Cancel</button>
                <button type="button" class="ofi-confirm-dialog-btn ofi-confirm-dialog-btn-ok" data-ofi-confirm-ok>Resend</button>
            </div>
        </div>
    </div>
</div>

<script src="{{ asset('js/dcs/office-request-review.js') }}?v={{ @filemtime(public_path('js/dcs/office-request-review.js')) ?: time() }}"></script>
<script>
(function () {
    const frame = document.getElementById('ofiRequestPreviewFrame');
    if (!frame) return;

    /**
     * Fits preview.
     */
    function fitPreview() {
        let doc;
        try { doc = frame.contentDocument; } catch (e) { return; }
        if (!doc) return;
        const sheet = doc.querySelector('.sheet');
        const toolbar = doc.querySelector('.print-toolbar');
        let height = 0;
        if (toolbar) height += Math.ceil(toolbar.getBoundingClientRect().height);
        if (sheet) height += Math.ceil(sheet.getBoundingClientRect().height);
        if (height > 80) frame.style.height = (height + 8) + 'px';
    }

    frame.addEventListener('load', fitPreview);

    const switchRoot = document.querySelector('.ofi-preview-switch');
    if (!switchRoot) return;

    switchRoot.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-ofi-preview-url]');
        if (!btn || !switchRoot.contains(btn)) return;
        const url = btn.getAttribute('data-ofi-preview-url') || '';
        if (!url) return;

        frame.src = url;
        const key = btn.getAttribute('data-ofi-preview-key') || '';
        switchRoot.querySelectorAll('.ofi-preview-switch-btn').forEach(function (el) {
            const on = el === btn;
            el.classList.toggle('is-active', on);
            el.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        document.querySelectorAll('[data-ofi-actions]').forEach(function (panel) {
            const pKey = panel.getAttribute('data-preview-key');
            panel.hidden = pKey !== 'all' && pKey !== key;
        });
    });
})();
</script>
