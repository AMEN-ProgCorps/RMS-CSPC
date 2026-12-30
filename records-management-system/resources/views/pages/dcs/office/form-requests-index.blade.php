{{--
  DCS PAGE: Office Intake — Form & Logbook Registration Requests (List)
  FILE: resources/views/pages/dcs/office/form-requests-index.blade.php
  DEBUG: FormLogbookRequestHelper::paginateMyRequests
--}}
<?php

use App\Helpers\FormLogbookRequestHelper;
use App\Helpers\OfficeIntakeHelper;
use App\Helpers\RegisterQueryHelper;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $status = 'all';

    public function mount(): void
    {
        OfficeIntakeHelper::assertCanAccessIntake();
        if (RegisterQueryHelper::canBrowseAllOfficeIntake()) {
            $this->redirect(route('dcs.requests.index', ['filter' => 'form_request'], absolute: false));
        }
        if (! in_array($this->status, ['all', 'pending', 'returned', 'completed'], true)) {
            $this->status = 'all';
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function setStatus(string $status): void
    {
        if (in_array($status, ['all', 'pending', 'returned', 'completed'], true)) {
            $this->status = $status;
            $this->resetPage();
        }
    }

    public function with(): array
    {
        return [
            'rows' => FormLogbookRequestHelper::paginateMyRequests(25, $this->search, $this->status),
            'counts' => FormLogbookRequestHelper::myStatusCounts(),
            'search' => $this->search,
            'status' => $this->status,
        ];
    }
}; ?>

<div class="ofi-page" wire:poll.5s.visible>
    <div class="ofi-inner ofi-inner-wide">
        <div class="ofi-header">
            <div>
                <h1>Form &amp; Logbook Registration Requests</h1>
                <p>Submit proposed Forms or Logbooks with a template link for Document Controller review and registration.</p>
            </div>
        </div>

        @if(session('success'))
            <div class="ofi-alert ok" role="status">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="ofi-alert err" role="alert">{{ session('error') }}</div>
        @endif

        @php
            $totalRows = method_exists($rows, 'total') ? (int) $rows->total() : (is_countable($rows) ? count($rows) : 0);
            $hasRows = $totalRows > 0 || (method_exists($rows, 'count') ? $rows->count() > 0 : false);
            $flbTabs = [
                ['key' => 'all', 'label' => 'All', 'count' => (int) ($counts['total'] ?? 0)],
                ['key' => 'pending', 'label' => 'Pending Review', 'count' => (int) ($counts['pending'] ?? 0)],
                ['key' => 'returned', 'label' => 'Remarks Sent', 'count' => (int) ($counts['returned'] ?? 0)],
                ['key' => 'completed', 'label' => 'Registered', 'count' => (int) ($counts['completed'] ?? 0)],
            ];
            $ofiFrozen = \App\Services\DcsGovernanceService::isIntakeFrozen();
        @endphp

        @include('pages.dcs.office.partials.ofi-list-search', [
            'search' => $search ?? '',
            'placeholder' => 'Search by proposed title, purpose, or revision no.…',
        ])

        <div class="ofi-status-filter-row">
            <div class="ofi-status-filter-bar" role="tablist" aria-label="Filter Form & Logbook requests by status">
                @foreach($flbTabs as $tab)
                    <button
                        type="button"
                        role="tab"
                        class="ofi-status-filter-pill {{ ($status ?? 'all') === $tab['key'] ? 'is-active' : '' }}"
                        aria-selected="{{ ($status ?? 'all') === $tab['key'] ? 'true' : 'false' }}"
                        wire:click="setStatus('{{ $tab['key'] }}')"
                    >
                        <span>{{ $tab['label'] }}</span>
                        <span class="ofi-status-filter-count">{{ $tab['count'] }}</span>
                    </button>
                @endforeach
            </div>
            <div class="ofi-header-actions ofi-filter-bar-actions">
                <a href="{{ route('dcs.office.form-requests.create', absolute: false) }}" class="ofi-btn primary {{ $ofiFrozen ? 'ofi-btn-frozen' : '' }}" @if($ofiFrozen) title="{{ \App\Services\DcsGovernanceService::intakeFreezeMessage() }}" style="opacity:0.55;" @endif>
                    <i class="fa-solid {{ $ofiFrozen ? 'fa-snowflake' : 'fa-plus' }}"></i> New Request
                </a>
            </div>
        </div>

        <div class="ofi-card ofi-list-card" style="position:relative;overflow:hidden;" wire:loading.class="is-loading" wire:target="search,status,setStatus,previousPage,nextPage,gotoPage">
            <div class="dcs-loading-overlay" wire:loading.flex wire:target="search,status,setStatus,previousPage,nextPage,gotoPage">
                <div class="dcs-loading-spinner" aria-hidden="true"></div>
                <h4>Loading requests…</h4>
                <p>Fetching your Form &amp; Logbook registration requests.</p>
            </div>
            <div class="ofi-table-scroll">
                <table class="ofi-table ofi-flb-table">
                    <thead>
                        <tr>
                            <th style="width:76px;text-align:center;">Item No.</th>
                            <th style="width:92px;">Kind</th>
                            <th>Proposed Title</th>
                            <th style="width:86px;text-align:center;">Rev No.</th>
                            <th style="width:130px;">Effectivity Date</th>
                            <th style="width:160px;">Status</th>
                            <th style="width:155px;">Submitted</th>
                            <th style="width:170px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $row)
                                @php
                                    $st = strtolower(trim((string) ($row->status ?? 'pending')));
                                    $kind = strtolower(trim((string) ($row->request_kind ?? 'form')));
                                @endphp
                                <tr>
                                    <td style="text-align:center;font-weight:700;color:#64748b;font-variant-numeric:tabular-nums;">{{ ((int) ($rows->firstItem() ?? 1)) + $loop->index }}</td>
                                    <td>
                                        <span class="ofi-type-pill {{ $kind === 'logbook' ? 'is-logbook' : 'is-form-req' }}">
                                            {{ $kind === 'logbook' ? 'LOGBOOK' : 'FORM' }}
                                        </span>
                                    </td>
                                    <td class="ofi-title-cell">
                                        <a href="{{ route('dcs.office.form-requests.show', $row->id, absolute: false) }}" class="ofi-title-link">
                                            {{ $row->proposed_title }}
                                        </a>
                                        @if(!empty($row->admin_remarks) && $st === 'returned')
                                            <div style="margin-top:4px;font-size:0.75rem;color:#b45309;display:flex;align-items:center;gap:5px;">
                                                <i class="fa-solid fa-comment-dots" aria-hidden="true"></i>
                                                <span>{{ \Illuminate\Support\Str::limit($row->admin_remarks, 90) }}</span>
                                            </div>
                                        @endif
                                    </td>
                                    <td style="text-align:center;font-weight:700;color:#334155;">{{ $row->revision_no }}</td>
                                    <td class="ofi-nowrap">{{ $row->proposed_effectivity_date ? \App\Helpers\RegisterQueryHelper::formatRdpPeriodDate($row->proposed_effectivity_date) : '—' }}</td>
                                    <td>
                                        @if($st === 'completed')
                                            <span class="ofi-status-pill is-registered"><i class="fa-solid fa-circle-check"></i> Registered</span>
                                        @elseif(!empty($row->proceeded_at))
                                            <span class="ofi-status-pill is-received"><i class="fa-solid fa-spinner"></i> Processing</span>
                                        @elseif($st === 'returned')
                                            <span class="ofi-status-pill is-date-edit"><i class="fa-solid fa-comment-dots"></i> Remarks Sent</span>
                                        @else
                                            <span class="ofi-status-pill is-pending"><i class="fa-regular fa-clock"></i> Pending Review</span>
                                        @endif
                                    </td>
                                    <td class="ofi-nowrap">{{ $row->created_at ? \Carbon\Carbon::parse($row->created_at)->timezone('Asia/Manila')->format('M d, Y g:i A') : '—' }}</td>
                                    <td class="ofi-actions">
                                        <a href="{{ route('dcs.office.form-requests.show', $row->id, absolute: false) }}" class="ofi-icon-action" title="View details">
                                            <i class="fa-solid fa-eye"></i><span>View</span>
                                        </a>
                                        @if(\App\Helpers\FormLogbookRequestHelper::canOfficeEdit($row))
                                            <a href="{{ route('dcs.office.form-requests.edit', $row->id, absolute: false) }}" class="ofi-icon-action is-accent" title="{{ $st === 'returned' ? 'Edit and resubmit' : 'Edit request' }}">
                                                <i class="fa-solid fa-pen"></i><span>{{ $st === 'returned' ? 'Revise' : 'Edit' }}</span>
                                            </a>
                                        @endif
                                        @if(!empty($row->template_link))
                                            <a href="{{ $row->template_link }}" target="_blank" rel="noopener noreferrer" class="ofi-icon-action" title="Open template link">
                                                <i class="fa-solid fa-arrow-up-right-from-square"></i><span>Link</span>
                                            </a>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="8" style="padding:0;border:none;">
                                        <div class="ofi-doc-empty ofi-list-empty" role="status">
                                            <i class="fa-solid fa-clipboard-list" aria-hidden="true"></i>
                                            @if(trim((string) ($search ?? '')) !== '')
                                                <strong>No requests match “{{ $search }}”</strong>
                                                <p>Try another title, purpose, or revision no., or clear the search.</p>
                                            @else
                                                <strong>No Form or Logbook requests yet</strong>
                                                <p>Submit a proposed Form or Logbook with its template link so the Document Controller can review and register it.</p>
                                                <div class="ofi-empty-actions">
                                                    <a href="{{ route('dcs.office.form-requests.create', absolute: false) }}" class="ofi-btn primary">
                                                        <i class="fa-solid fa-plus"></i> New Form / Logbook Request
                                                    </a>
                                                </div>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                @if($hasRows)
                    @include('pages.dcs.partials.list-pagination', [
                        'from' => (int) $rows->firstItem(),
                        'to' => (int) $rows->lastItem(),
                        'total' => (int) $rows->total(),
                        'page' => (int) $rows->currentPage(),
                        'lastPage' => (int) $rows->lastPage(),
                        'goToMethod' => 'gotoPage',
                    ])
                @endif
        </div>
    </div>
</div>
