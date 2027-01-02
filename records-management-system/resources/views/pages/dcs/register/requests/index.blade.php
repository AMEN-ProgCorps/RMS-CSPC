{{--
  DCS PAGE: RFIU office-intake request queue
  FILE: resources/views/pages/dcs/register/requests/index.blade.php
  DEBUG: OfficeIntakeHelper::listPendingOfficeRequests
--}}
<?php

/**
 * DCS file: Office DRF and DCN requests waiting for Admin DCS. Proceed to Registration is what links the intake to the document that gets saved.
 */

use App\Helpers\FormLogbookRequestHelper;
use App\Helpers\OfficeIntakeHelper;
use App\Helpers\RegisterQueryHelper;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
    public bool $ready = false;

    #[Url]
    public string $filter = 'all';

    #[Url]
    public string $status = 'all';

    #[Url]
    public string $search = '';

    public int $page = 1;

    public function mount(): void
    {
        abort_unless(RegisterQueryHelper::canBrowseAllOfficeIntake(), 403);
        if (! in_array($this->filter, ['all', 'drf', 'dcn', 'form_request'], true)) {
            $this->filter = 'all';
        }
        if (! in_array($this->status, ['all', 'approvals', 'pending', 'received', 'completed'], true)) {
            $this->status = 'all';
        }
    }

    public function updatedFilter(): void
    {
        $this->page = 1;
    }

    public function updatedStatus(): void
    {
        $this->page = 1;
    }

    public function updatedSearch(): void
    {
        $this->page = 1;
    }

    public function goToPage(int $page): void
    {
        $this->page = max(1, $page);
    }

    public function loadQueue(): void
    {
        $this->ready = true;
    }

    public function with(): array
    {
        if (! $this->ready) {
            return [
                'rows' => collect(),
                'filter' => $this->filter,
                'status' => $this->status,
                'search' => $this->search,
                'page' => 1,
                'lastPage' => 1,
                'filteredTotal' => 0,
                'totalCount' => 0,
                'approvalsCount' => 0,
                'drfCount' => 0,
                'dcnCount' => 0,
                'formReqCount' => 0,
                'pendingCount' => 0,
                'receivedCount' => 0,
                'completedCount' => 0,
                'completedDrfCount' => 0,
                'completedDcnCount' => 0,
                'completedFormReqCount' => 0,
            ];
        }

        $allRows = OfficeIntakeHelper::listPendingOfficeRequests('all')
            ->concat(FormLogbookRequestHelper::listPendingForAdminQueue())
            ->sortByDesc(fn ($row) => $row->created_at ? strtotime((string) $row->created_at) : 0)
            ->values();
        $completedRows = OfficeIntakeHelper::listCompletedOfficeRequests('all')
            ->concat(FormLogbookRequestHelper::listCompletedForAdminQueue())
            ->sortByDesc(fn ($row) => $row->created_at ? strtotime((string) $row->created_at) : 0)
            ->values();

        $isApprovalRow = static fn ($row): bool =>
            ($row->date_edit_status ?? '') === 'pending'
            || ($row->non_origin_approval_status ?? '') === 'pending';

        $sourceRows = $this->status === 'completed' ? $completedRows : $allRows;
        $filtered = $this->filter === 'all'
            ? $sourceRows
            : $sourceRows->filter(fn ($row) => in_array($this->filter, (array) ($row->types ?? [$row->type]), true))->values();

        if ($this->status === 'approvals') {
            $filtered = $filtered->filter($isApprovalRow)->values();
        } elseif ($this->status === 'received') {
            $filtered = $filtered->filter(fn ($row) => ! empty($row->received) && ($row->date_edit_status ?? '') !== 'pending')->values();
        } elseif ($this->status === 'pending') {
            $filtered = $filtered->filter(fn ($row) => empty($row->received) && ! $isApprovalRow($row))->values();
        }

        $search = trim($this->search);
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $filtered = $filtered->filter(function ($row) use ($needle) {
                $haystacks = [
                    (string) ($row->title ?? ''),
                    (string) ($row->submitter_name ?? ''),
                    (string) ($row->submitting_office ?? ''),
                    (string) ($row->type ?? ''),
                    implode(' ', (array) ($row->types ?? [])),
                ];
                foreach ($haystacks as $hay) {
                    if ($hay !== '' && mb_stripos($hay, $needle) !== false) {
                        return true;
                    }
                }

                return false;
            })->values();
        }

        $perPage = 20;
        $total = $filtered->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $this->page), $lastPage);

        $approvalsCount = $allRows->filter($isApprovalRow)->count();
        $receivedCount = $allRows->filter(fn ($row) => ! empty($row->received) && ($row->date_edit_status ?? '') !== 'pending')->count();
        $awaitingCount = $allRows->filter(fn ($row) => empty($row->received) && ! $isApprovalRow($row))->count();

        return [
            'rows' => $filtered->slice(($page - 1) * $perPage, $perPage)->values(),
            'filter' => $this->filter,
            'status' => $this->status,
            'search' => $this->search,
            'page' => $page,
            'lastPage' => $lastPage,
            'filteredTotal' => $total,
            'totalCount' => $allRows->count(),
            'approvalsCount' => $approvalsCount,
            'drfCount' => $allRows->filter(fn ($row) => in_array('drf', (array) ($row->types ?? [$row->type]), true))->count(),
            'dcnCount' => $allRows->filter(fn ($row) => in_array('dcn', (array) ($row->types ?? [$row->type]), true))->count(),
            'formReqCount' => $allRows->filter(fn ($row) => ($row->type ?? '') === 'form_request')->count(),
            'pendingCount' => $awaitingCount,
            'receivedCount' => $receivedCount,
            'completedCount' => $completedRows->count(),
            'completedDrfCount' => $completedRows->filter(fn ($row) => in_array('drf', (array) ($row->types ?? [$row->type]), true))->count(),
            'completedDcnCount' => $completedRows->filter(fn ($row) => in_array('dcn', (array) ($row->types ?? [$row->type]), true))->count(),
            'completedFormReqCount' => $completedRows->filter(fn ($row) => ($row->type ?? '') === 'form_request')->count(),
        ];
    }
}; ?>

@php
    $statusLabels = [
        'approvals' => 'Needs Approval',
        'pending' => 'Awaiting Receive',
        'received' => 'Received',
        'completed' => 'Completed',
    ];
@endphp

<div class="upd-container main-content ofi-request-page ofi-req-overhaul" wire:init="loadQueue" wire:poll.15s.visible>
    <div class="ofi-req-header">
        <div>
            <div class="upd-breadcrumb">Document Control System / Document Registration / <span>Request</span></div>
            <h1 class="ofi-req-title">Office Requests</h1>
            <p class="ofi-req-subtitle">Review incoming DRF &amp; DCN submissions, handle approval requests, and proceed to registration.</p>
        </div>
        <div class="ofi-req-header-pills">
            @if($approvalsCount > 0)
                <button type="button" wire:click="$set('status', 'approvals')" class="ofi-req-alert-pill" title="Filter requests awaiting Admin approval">
                    <i class="fa-solid fa-bell" aria-hidden="true"></i>
                    <span>{{ $approvalsCount }} Needs Approval</span>
                </button>
            @endif
            <span class="ofi-req-pending-pill">
                <span class="ofi-req-live-dot" aria-hidden="true"></span>
                {{ $totalCount }} Pending
            </span>
        </div>
    </div>

    <div class="ofi-req-kpi-grid">
        <button type="button" wire:click="$set('filter', 'all'); $set('status', 'all')" class="ofi-req-kpi is-total {{ $filter === 'all' && $status === 'all' ? 'is-selected' : '' }}">
            <span class="ofi-req-kpi-icon" aria-hidden="true"><i class="fa-solid fa-layer-group"></i></span>
            <span class="ofi-req-kpi-body">
                <span class="ofi-req-kpi-label">Total Pending</span>
                <strong class="ofi-req-kpi-value">{{ $totalCount }}</strong>
            </span>
        </button>

        <button type="button" wire:click="$set('status', '{{ $status === 'approvals' ? 'all' : 'approvals' }}')" class="ofi-req-kpi is-approvals {{ $status === 'approvals' ? 'is-selected' : '' }}">
            <span class="ofi-req-kpi-icon" aria-hidden="true"><i class="fa-solid fa-shield-halved"></i></span>
            <span class="ofi-req-kpi-body">
                <span class="ofi-req-kpi-label">Needs Approval</span>
                <strong class="ofi-req-kpi-value">{{ $approvalsCount }}</strong>
            </span>
        </button>

        <button type="button" wire:click="$set('status', '{{ $status === 'pending' ? 'all' : 'pending' }}')" class="ofi-req-kpi is-awaiting {{ $status === 'pending' ? 'is-selected' : '' }}">
            <span class="ofi-req-kpi-icon" aria-hidden="true"><i class="fa-regular fa-clock"></i></span>
            <span class="ofi-req-kpi-body">
                <span class="ofi-req-kpi-label">Awaiting Receive</span>
                <strong class="ofi-req-kpi-value">{{ $pendingCount }}</strong>
            </span>
        </button>

        <button type="button" wire:click="$set('status', '{{ $status === 'received' ? 'all' : 'received' }}')" class="ofi-req-kpi is-received {{ $status === 'received' ? 'is-selected' : '' }}">
            <span class="ofi-req-kpi-icon" aria-hidden="true"><i class="fa-solid fa-circle-check"></i></span>
            <span class="ofi-req-kpi-body">
                <span class="ofi-req-kpi-label">Received</span>
                <strong class="ofi-req-kpi-value">{{ $receivedCount }}</strong>
            </span>
        </button>

        <button type="button" wire:click="$set('status', '{{ $status === 'completed' ? 'all' : 'completed' }}')" class="ofi-req-kpi is-completed {{ $status === 'completed' ? 'is-selected' : '' }}">
            <span class="ofi-req-kpi-icon" aria-hidden="true"><i class="fa-solid fa-check-double"></i></span>
            <span class="ofi-req-kpi-body">
                <span class="ofi-req-kpi-label">Completed</span>
                <strong class="ofi-req-kpi-value">{{ $completedCount }}</strong>
            </span>
        </button>
    </div>

    <div class="ofi-req-toolbar">
        <div class="ofi-req-toolbar-left">
            <div class="ofi-req-segmented" role="tablist" aria-label="Filter by form type">
                <button type="button" role="tab" aria-selected="{{ $filter === 'all' ? 'true' : 'false' }}" wire:click="$set('filter', 'all')" class="ofi-req-seg-btn {{ $filter === 'all' ? 'is-active' : '' }}">
                    All <span class="ofi-req-seg-count">{{ $status === 'completed' ? $completedCount : $totalCount }}</span>
                </button>
                <button type="button" role="tab" aria-selected="{{ $filter === 'drf' ? 'true' : 'false' }}" wire:click="$set('filter', 'drf')" class="ofi-req-seg-btn {{ $filter === 'drf' ? 'is-active' : '' }}">
                    DRF <span class="ofi-req-seg-count">{{ $status === 'completed' ? $completedDrfCount : $drfCount }}</span>
                </button>
                <button type="button" role="tab" aria-selected="{{ $filter === 'dcn' ? 'true' : 'false' }}" wire:click="$set('filter', 'dcn')" class="ofi-req-seg-btn {{ $filter === 'dcn' ? 'is-active' : '' }}">
                    DCN <span class="ofi-req-seg-count">{{ $status === 'completed' ? $completedDcnCount : $dcnCount }}</span>
                </button>
                <button type="button" role="tab" aria-selected="{{ $filter === 'form_request' ? 'true' : 'false' }}" wire:click="$set('filter', 'form_request')" class="ofi-req-seg-btn {{ $filter === 'form_request' ? 'is-active' : '' }}">
                    Forms &amp; Logbooks <span class="ofi-req-seg-count">{{ $status === 'completed' ? $completedFormReqCount : $formReqCount }}</span>
                </button>
            </div>
            @if($status !== 'all')
                <button type="button" wire:click="$set('status', 'all')" class="ofi-req-active-chip" title="Clear status filter">
                    <span>{{ $statusLabels[$status] ?? ucfirst($status) }}</span>
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            @endif
        </div>

        <div class="ofi-list-search ofi-request-search">
            <label class="ofi-list-search-field ofi-req-search-field" for="ofiRequestSearch">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input
                    type="text"
                    id="ofiRequestSearch"
                    class="ofi-list-search-input"
                    wire:model.live.debounce.350ms="search"
                    placeholder="Search by title, requestor, or office…"
                    autocomplete="off"
                    aria-label="Search by title, requestor, or office"
                >
                @if(trim((string) ($search ?? '')) !== '')
                    <button
                        type="button"
                        class="ofi-list-search-clear"
                        wire:click="$set('search', '')"
                        wire:loading.attr="disabled"
                        wire:target="search"
                        title="Clear search"
                        aria-label="Clear search"
                    >
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                @endif
            </label>
        </div>
    </div>

    <div class="upd-table-card ofi-request-card ofi-req-table-card" style="position:relative;">
        <div class="upd-table-scroll">
            <table class="upd-table ofi-request-table ofi-req-table">
                <thead>
                    <tr>
                        <th style="width:50px;text-align:center;">No.</th>
                        <th style="width:86px;">Type</th>
                        <th style="width:230px;">Requestor</th>
                        <th>Document Title</th>
                        <th style="width:124px;">Form Date</th>
                        <th class="ofi-status-col" style="width:190px;">Status</th>
                        <th style="width:145px;">Submitted</th>
                        <th style="width:118px;text-align:right;">Action</th>
                    </tr>
                </thead>
                <tbody class="ofi-ghost-tbody" @if($ready) wire:loading wire:target="filter,status,search,goToPage" @endif aria-hidden="true">
                    @for($gr = 0; $gr < 7; $gr++)
                        <tr class="ofi-ghost-row">
                            <td style="text-align:center;"><span class="ofi-ghost-bar" style="width:22px;"></span></td>
                            <td><span class="ofi-ghost-bar" style="width:52px;height:20px;border-radius:999px;"></span></td>
                            <td><span class="ofi-ghost-bar" style="width:82%;"></span></td>
                            <td><span class="ofi-ghost-bar" style="width:{{ $gr % 2 === 0 ? '74%' : '58%' }};"></span></td>
                            <td><span class="ofi-ghost-bar" style="width:88px;"></span></td>
                            <td><span class="ofi-ghost-bar" style="width:108px;height:20px;border-radius:999px;"></span></td>
                            <td><span class="ofi-ghost-bar" style="width:106px;"></span></td>
                            <td style="text-align:right;"><span class="ofi-ghost-bar" style="width:76px;height:28px;border-radius:7px;"></span></td>
                        </tr>
                    @endfor
                </tbody>
                @if($ready)
                <tbody wire:loading.remove wire:target="filter,status,search,goToPage">
                    @forelse($rows as $row)
                        @php
                            $isFormRequest = ($row->type ?? '') === 'form_request';
                            $rowUrl = $isFormRequest
                                ? route('dcs.requests.form-request.show', $row->id, absolute: false)
                                : route('dcs.requests.show', [$row->type, $row->id], absolute: false);
                            $isDateEditPending = ($row->date_edit_status ?? '') === 'pending';
                            $isNonOriginPending = ($row->non_origin_approval_status ?? '') === 'pending';
                            $needsReviewAction = $isDateEditPending || $isNonOriginPending || empty($row->completed);
                            $nameParts = preg_split('/\s+/', trim((string) ($row->submitter_name ?? ''))) ?: [];
                            $initials = mb_strtoupper(
                                mb_substr($nameParts[0] ?? '?', 0, 1)
                                . (count($nameParts) > 1 ? mb_substr($nameParts[count($nameParts) - 1], 0, 1) : '')
                            );
                            $submittedCarbon = !empty($row->created_at)
                                ? \Carbon\Carbon::parse($row->created_at)->timezone('Asia/Manila')
                                : null;
                        @endphp
                        <tr class="ofi-req-row {{ $isDateEditPending || $isNonOriginPending ? 'is-priority' : '' }}">
                            <td class="ofi-req-num">{{ (((int) ($page ?? 1) - 1) * 20) + $loop->iteration }}</td>
                            <td>
                                <div class="ofi-type-pill-group">
                                    @if($isFormRequest)
                                        @php $fk = ($row->request_kind ?? 'form') === 'logbook' ? 'logbook' : 'form'; @endphp
                                        <span class="ofi-type-pill {{ $fk === 'logbook' ? 'is-logbook' : 'is-form-req' }}">
                                            {{ $fk === 'logbook' ? 'LOGBOOK' : 'FORM' }}
                                        </span>
                                    @else
                                        @foreach((array) ($row->types ?? [$row->type]) as $badgeType)
                                            <span class="ofi-type-pill is-{{ $badgeType }}">{{ strtoupper($badgeType) }}</span>
                                        @endforeach
                                    @endif
                                </div>
                            </td>
                            <td class="ofi-requestor">
                                <div class="ofi-req-person">
                                    <span class="ofi-req-avatar" aria-hidden="true">{{ $initials }}</span>
                                    <div class="ofi-req-person-meta">
                                        <div class="ofi-requestor-name">{{ $row->submitter_name }}</div>
                                        <div class="ofi-requestor-unit">{{ $row->submitting_office }}</div>
                                    </div>
                                </div>
                            </td>
                            <td class="upd-doc-title">
                                <a class="ofi-request-title-link" href="{{ $rowUrl }}">
                                    {{ $row->title }}
                                </a>
                                @if((!empty($row->has_correction_applied) && empty($row->completed)) || !empty($row->is_after_hours))
                                    <div class="ofi-req-title-tags">
                                        @if(!empty($row->has_correction_applied) && empty($row->completed))
                                            <span class="ofi-correction-applied-pill" title="Office applied corrections and resubmitted this request">
                                                <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                                                Correction applied{{ !empty($row->correction_changes_count) ? ' (' . $row->correction_changes_count . ')' : '' }}
                                            </span>
                                        @endif
                                        @if(!empty($row->is_after_hours))
                                            <span class="ofi-req-afterhours-pill" title="Submitted outside DCS working hours — RFIU notification queued for next working day">
                                                <i class="fa-regular fa-clock" aria-hidden="true"></i> After-hours
                                            </span>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="ofi-req-date-cell">
                                {{ !empty($row->form_date) ? \App\Helpers\RegisterQueryHelper::formatRdpPeriodDate($row->form_date) : '—' }}
                            </td>
                            <td class="ofi-status-col">
                                @if($isFormRequest)
                                    @php $flbSt = (string) ($row->form_request_status ?? 'pending'); @endphp
                                    @if($flbSt === 'completed')
                                        <span class="ofi-status-pill is-registered"><i class="fa-solid fa-circle-check"></i> Registered</span>
                                    @elseif(!empty($row->completed))
                                        <span class="ofi-status-pill is-registered"><i class="fa-solid fa-circle-check"></i> Proceeded</span>
                                    @elseif($flbSt === 'returned')
                                        <span class="ofi-status-pill is-date-edit" title="Remarks sent to office — waiting for revision"><i class="fa-solid fa-comment-dots"></i> Remarks Sent</span>
                                    @else
                                        <span class="ofi-status-pill is-pending"><i class="fa-regular fa-clock"></i> Pending</span>
                                    @endif
                                @elseif($isDateEditPending)
                                    <span class="ofi-status-pill is-date-edit" title="Office requested Admin approval to edit the DRF date">
                                        <i class="fa-regular fa-calendar-check" aria-hidden="true"></i> Date Edit Approval
                                    </span>
                                @elseif($isNonOriginPending)
                                    <span class="ofi-status-pill is-non-origin" title="Non-originating office revision — requires Admin approval before print &amp; sign">
                                        <i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Non-Originating
                                    </span>
                                @elseif(!empty($row->completed))
                                    <span class="ofi-status-pill is-registered" title="Proceeded to registration">
                                        <i class="fa-solid fa-circle-check" aria-hidden="true"></i> {{ !empty($row->registered) ? 'Registered' : 'Proceeded' }}
                                    </span>
                                @elseif(!empty($row->edit_unlocked))
                                    <span class="ofi-status-pill is-correction" title="Returned to office for correction — waiting for resubmit">
                                        <i class="fa-solid fa-rotate-left" aria-hidden="true"></i> Returned
                                    </span>
                                @elseif(!empty($row->received))
                                    <span class="ofi-status-pill is-received">
                                        <i class="fa-solid fa-check" aria-hidden="true"></i> Received
                                    </span>
                                @else
                                    <span class="ofi-status-pill is-pending">
                                        <i class="fa-regular fa-clock" aria-hidden="true"></i> Pending
                                    </span>
                                @endif
                            </td>
                            <td class="ofi-req-submitted-cell">
                                @if($submittedCarbon)
                                    <div class="ofi-req-sub-date">{{ \App\Helpers\RegisterQueryHelper::formatRdpPeriodDate($submittedCarbon) }}</div>
                                    <div class="ofi-req-sub-time">{{ $submittedCarbon->format('g:i A') }}</div>
                                @else
                                    —
                                @endif
                            </td>
                            <td style="text-align:right;">
                                <div class="upd-actions" style="justify-content:flex-end;">
                                    <a
                                        class="ofi-req-action-btn {{ $needsReviewAction ? 'is-review' : 'is-view' }}"
                                        href="{{ $rowUrl }}"
                                        title="{{ $needsReviewAction ? 'Review request' : 'View completed request' }}"
                                    >
                                        <i class="fa-solid {{ $needsReviewAction ? 'fa-arrow-right' : 'fa-eye' }}" aria-hidden="true"></i>
                                        <span>{{ $needsReviewAction ? 'Review' : 'View' }}</span>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="ofi-empty">
                                <div class="ofi-request-empty">
                                    <i class="fa-regular fa-inbox"></i>
                                    @if(trim((string) ($search ?? '')) !== '')
                                        <p>No requests match “{{ $search }}”{{ $filter !== 'all' ? ' in ' . strtoupper($filter) : '' }}.</p>
                                    @else
                                        <p>No {{ $status === 'completed' ? 'completed' : ($status === 'approvals' ? 'approval' : 'pending') }} office requests{{ $filter !== 'all' ? ' for ' . strtoupper($filter) : '' }}.</p>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @endif
            </table>
        </div>
        @php
            $pg = (int) ($page ?? 1);
            $pgLast = (int) ($lastPage ?? 1);
            $pgTotal = (int) ($filteredTotal ?? 0);
            $pgSize = 20;
            $pgFrom = $pgTotal === 0 ? 0 : (($pg - 1) * $pgSize) + 1;
            $pgTo = min($pgTotal, $pg * $pgSize);
        @endphp
        @include('pages.dcs.partials.list-pagination', [
            'from' => $pgFrom,
            'to' => $pgTo,
            'total' => $pgTotal,
            'page' => $pg,
            'lastPage' => $pgLast,
        ])
    </div>
</div>
