{{--
  DCS PAGE: RFIU office-intake request queue
  FILE: resources/views/pages/dcs/register/requests/index.blade.php
  DEBUG: OfficeIntakeHelper::listPendingOfficeRequests
--}}
<?php

/**
 * DCS file: Office DRF and DCN requests waiting for Admin DCS. Proceed to Registration is what links the intake to the document that gets saved.
 */

use App\Helpers\OfficeIntakeHelper;
use App\Helpers\RegisterQueryHelper;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
    #[Url]
    public string $filter = 'all';

    #[Url]
    public string $status = 'all';

    #[Url]
    public string $search = '';

    public int $page = 1;

    /**
     * Initializes component state, authorization gates, and default configurations.
     * @return void
     */
    public function mount(): void
    {
        abort_unless(RegisterQueryHelper::canBrowseAllOfficeIntake(), 403);
        if (! in_array($this->filter, ['all', 'drf', 'dcn'], true)) {
            $this->filter = 'all';
        }
        if (! in_array($this->status, ['all', 'pending', 'received', 'completed'], true)) {
            $this->status = 'all';
        }
    }

    /**
     * Lifecycle hook executed after updating the filter property.
     * @return void
     */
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

    /**
     * Gos to page.
     *
     * @param int $page
     *
     * @return void
     */
    public function goToPage(int $page): void
    {
        $this->page = max(1, $page);
    }

    /**
     * Supplies view data, query collections, and metrics to the Blade template.
     * @return array
     */
    public function with(): array
    {
        $allRows = OfficeIntakeHelper::listPendingOfficeRequests('all');
        $completedRows = OfficeIntakeHelper::listCompletedOfficeRequests('all');
        $sourceRows = $this->status === 'completed' ? $completedRows : $allRows;
        $filtered = $this->filter === 'all'
            ? $sourceRows
            : $sourceRows->filter(fn ($row) => in_array($this->filter, (array) ($row->types ?? [$row->type]), true))->values();
        if ($this->status === 'received') {
            $filtered = $filtered->where('received', true)->values();
        } elseif ($this->status === 'pending') {
            $filtered = $filtered->where('received', false)->values();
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

        return [
            'rows' => $filtered->slice(($page - 1) * $perPage, $perPage)->values(),
            'filter' => $this->filter,
            'status' => $this->status,
            'search' => $this->search,
            'page' => $page,
            'lastPage' => $lastPage,
            'filteredTotal' => $total,
            'totalCount' => $allRows->count(),
            'drfCount' => $allRows->filter(fn ($row) => in_array('drf', (array) ($row->types ?? [$row->type]), true))->count(),
            'dcnCount' => $allRows->filter(fn ($row) => in_array('dcn', (array) ($row->types ?? [$row->type]), true))->count(),
            'pendingCount' => $allRows->where('received', false)->count(),
            'receivedCount' => $allRows->where('received', true)->count(),
            'completedCount' => $completedRows->count(),
            'completedDrfCount' => $completedRows->filter(fn ($row) => in_array('drf', (array) ($row->types ?? [$row->type]), true))->count(),
            'completedDcnCount' => $completedRows->filter(fn ($row) => in_array('dcn', (array) ($row->types ?? [$row->type]), true))->count(),
        ];
    }
}; ?>

<div class="upd-container main-content ofi-request-page" wire:poll.5s.visible>
    <div class="upd-header">
        <div>
            <div class="upd-breadcrumb">Document Control System / Document Registration / <span>Request</span></div>
            <div class="upd-title">Request</div>
        </div>
        <div class="upd-header-stats">
            <span class="upd-count">{{ $totalCount }} Pending</span>
        </div>
    </div>

    <div class="ofi-request-stats">
        <button type="button" wire:click="$set('filter', 'all'); $set('status', 'all')" class="ofi-request-stat {{ $filter === 'all' && $status === 'all' ? 'is-selected' : '' }}">
            <span class="ofi-request-stat-icon" aria-hidden="true"><i class="fa-solid fa-layer-group"></i></span>
            <span class="ofi-request-stat-copy">
                <span class="ofi-request-stat-label">Total pending</span>
                <strong>{{ $totalCount }}</strong>
            </span>
        </button>
        <button type="button" wire:click="$set('filter', 'drf'); $set('status', 'all')" class="ofi-request-stat is-drf {{ $filter === 'drf' && $status === 'all' ? 'is-selected' : '' }}">
            <span class="ofi-request-stat-icon" aria-hidden="true"><i class="fa-regular fa-file-lines"></i></span>
            <span class="ofi-request-stat-copy">
                <span class="ofi-request-stat-label">DRF</span>
                <strong>{{ $drfCount }}</strong>
            </span>
        </button>
        <button type="button" wire:click="$set('filter', 'dcn'); $set('status', 'all')" class="ofi-request-stat is-dcn {{ $filter === 'dcn' && $status === 'all' ? 'is-selected' : '' }}">
            <span class="ofi-request-stat-icon" aria-hidden="true"><i class="fa-solid fa-file-pen"></i></span>
            <span class="ofi-request-stat-copy">
                <span class="ofi-request-stat-label">DCN</span>
                <strong>{{ $dcnCount }}</strong>
            </span>
        </button>
        <button type="button" wire:click="$set('status', '{{ $status === 'received' ? 'all' : 'received' }}')" class="ofi-request-stat is-received {{ $status === 'received' ? 'is-selected' : '' }}">
            <span class="ofi-request-stat-icon" aria-hidden="true"><i class="fa-solid fa-circle-check"></i></span>
            <span class="ofi-request-stat-copy">
                <span class="ofi-request-stat-label">Received</span>
                <strong>{{ $receivedCount }}</strong>
            </span>
        </button>
        <button type="button" wire:click="$set('status', '{{ $status === 'pending' ? 'all' : 'pending' }}')" class="ofi-request-stat is-awaiting {{ $status === 'pending' ? 'is-selected' : '' }}">
            <span class="ofi-request-stat-icon" aria-hidden="true"><i class="fa-regular fa-clock"></i></span>
            <span class="ofi-request-stat-copy">
                <span class="ofi-request-stat-label">Awaiting receive</span>
                <strong>{{ $pendingCount }}</strong>
            </span>
        </button>
        <button type="button" wire:click="$set('status', '{{ $status === 'completed' ? 'all' : 'completed' }}')" class="ofi-request-stat is-completed {{ $status === 'completed' ? 'is-selected' : '' }}">
            <span class="ofi-request-stat-icon" aria-hidden="true"><i class="fa-solid fa-check-double"></i></span>
            <span class="ofi-request-stat-copy">
                <span class="ofi-request-stat-label">Completed</span>
                <strong>{{ $completedCount }}</strong>
            </span>
        </button>
    </div>

    <div class="upd-search-bar ofi-request-toolbar">
        <div class="ofi-request-filters">
            <button type="button" wire:click="$set('filter', 'all')" class="ofi-request-filter {{ $filter === 'all' ? 'is-active' : '' }}">
                All <span>{{ $status === 'completed' ? $completedCount : $totalCount }}</span>
            </button>
            <button type="button" wire:click="$set('filter', 'drf')" class="ofi-request-filter {{ $filter === 'drf' ? 'is-active' : '' }}">
                DRF <span>{{ $status === 'completed' ? $completedDrfCount : $drfCount }}</span>
            </button>
            <button type="button" wire:click="$set('filter', 'dcn')" class="ofi-request-filter {{ $filter === 'dcn' ? 'is-active' : '' }}">
                DCN <span>{{ $status === 'completed' ? $completedDcnCount : $dcnCount }}</span>
            </button>
            @if($status !== 'all')
                <button type="button" wire:click="$set('status', 'all')" class="ofi-request-filter is-status-pill" title="Clear status filter">
                    Status: {{ ucfirst($status) }} <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            @endif
        </div>
        <div class="ofi-list-search ofi-request-search">
            <label class="ofi-list-search-field" for="ofiRequestSearch">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input
                    type="text"
                    id="ofiRequestSearch"
                    class="ofi-list-search-input"
                    wire:model.live.debounce.400ms="search"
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

    <div class="upd-table-card ofi-request-card" style="position:relative;" wire:loading.class="is-loading" wire:target="filter,status,search">
        {{-- Overlay only on intentional filter/search changes — silent on wire:poll background refresh --}}
        <div class="dcs-loading-overlay" wire:loading.flex wire:target="filter,status,search">
            <div class="dcs-loading-spinner" aria-hidden="true"></div>
            <h4>Loading requests…</h4>
            <p>Fetching records and preparing the list.</p>
        </div>
        <div class="upd-table-scroll">
            <table class="upd-table ofi-request-table">
                <thead>
                    <tr>
                        <th style="width:52px;text-align:center;">No.</th>
                        <th>Type</th>
                        <th>Requestor</th>
                        <th>Title</th>
                        <th>Form Date</th>
                        <th class="ofi-status-col">Status</th>
                        <th>Submitted</th>
                        <th style="width:130px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr>
                            <td style="text-align:center;font-weight:600;color:#64748b;font-variant-numeric:tabular-nums;">{{ (((int) ($page ?? 1) - 1) * 20) + $loop->iteration }}</td>
                            <td>
                                <div class="ofi-type-pill-group">
                                    @foreach((array) ($row->types ?? [$row->type]) as $badgeType)
                                        <span class="ofi-type-pill is-{{ $badgeType }}">{{ strtoupper($badgeType) }}</span>
                                    @endforeach
                                </div>
                            </td>
                            <td class="ofi-requestor">
                                <div class="ofi-requestor-name">{{ $row->submitter_name }}</div>
                                <div class="ofi-requestor-unit">{{ $row->submitting_office }}</div>
                            </td>
                            <td class="upd-doc-title">
                                <a class="ofi-request-title-link" href="{{ route('dcs.requests.show', [$row->type, $row->id], absolute: false) }}">
                                    {{ $row->title }}
                                </a>
                            </td>
                            <td>{{ !empty($row->form_date) ? \App\Helpers\RegisterQueryHelper::formatRdpPeriodDate($row->form_date) : '—' }}</td>
                            <td class="ofi-status-col">
                                @if(!empty($row->completed))
                                    <span class="ofi-status-pill is-registered" title="Proceeded to registration">
                                        {{ !empty($row->registered) ? 'Registered' : 'Proceeded to Registration' }}
                                    </span>
                                @elseif(($row->date_edit_status ?? '') === 'pending')
                                    <span class="ofi-status-pill is-pending" title="Office requested Admin approval to edit the form date">Date edit approval</span>
                                @elseif(($row->non_origin_approval_status ?? '') === 'pending')
                                    <span class="ofi-status-pill is-pending" title="Non-originating office revision — requires Admin approval before print & sign">Needs approval</span>
                                @elseif(!empty($row->edit_unlocked))
                                    <span class="ofi-status-pill is-correction" title="Returned to office for correction — waiting for resubmit">Returned for correction</span>
                                @elseif(!empty($row->received))
                                    <span class="ofi-status-pill is-received">Received</span>
                                @else
                                    <span class="ofi-status-pill is-pending">Pending</span>
                                @endif
                                @if(!empty($row->has_correction_applied) && empty($row->completed))
                                    <span class="ofi-correction-applied-pill" title="Office applied corrections and resubmitted this request">
                                        <i class="fa-solid fa-pen-to-square" aria-hidden="true"></i>
                                        Correction applied{{ !empty($row->correction_changes_count) ? ' (' . $row->correction_changes_count . ')' : '' }}
                                    </span>
                                @endif
                                @if(!empty($row->is_after_hours))
                                    <span title="Submitted outside DCS working hours — RFIU notification queued for next working day" style="display:inline-flex;align-items:center;gap:4px;margin-left:4px;padding:2px 8px;border-radius:999px;background:#eff6ff;border:1px solid #bfdbfe;color:#1d4ed8;font-size:0.7rem;font-weight:700;vertical-align:middle;white-space:nowrap;">
                                        <i class="fa-regular fa-clock" style="font-size:0.65rem;"></i> After-hours
                                    </span>
                                @endif
                            </td>
                            <td>{{ $row->created_at ? \App\Helpers\RegisterQueryHelper::formatRdpPeriodDate(\Carbon\Carbon::parse($row->created_at)->timezone('Asia/Manila')) . ' ' . \Carbon\Carbon::parse($row->created_at)->timezone('Asia/Manila')->format('g:i A') : '—' }}</td>
                            <td>
                                <div class="upd-actions">
                                    <a class="ofi-request-review-btn" href="{{ route('dcs.requests.show', [$row->type, $row->id], absolute: false) }}" title="{{ !empty($row->completed) ? 'View completed request' : 'Review' }}">
                                        <i class="fa-solid fa-eye"></i> {{ !empty($row->completed) ? 'View' : 'Review' }}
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
                                        <p>No {{ $status === 'completed' ? 'completed' : 'pending' }} office requests{{ $filter !== 'all' ? ' for ' . strtoupper($filter) : '' }}.</p>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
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
