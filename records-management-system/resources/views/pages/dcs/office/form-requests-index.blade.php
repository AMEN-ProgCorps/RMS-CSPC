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
        if (! in_array($this->status, ['all', 'pending', 'returned', 'approved', 'completed'], true)) {
            $this->status = 'all';
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function setStatus(string $status): void
    {
        if (in_array($status, ['all', 'pending', 'returned', 'approved', 'completed'], true)) {
            $this->status = $status;
            $this->resetPage();
        }
    }

    public function with(): array
    {
        return [
            'rows' => FormLogbookRequestHelper::paginateMyRequests(20, $this->search, $this->status),
            'counts' => FormLogbookRequestHelper::myStatusCounts(),
            'search' => $this->search,
            'status' => $this->status,
        ];
    }
}; ?>

<div class="ofi-page">
    <div class="ofi-inner ofi-inner-wide">
        <div class="ofi-header" style="display:flex;align-items:flex-end;justify-content:space-between;gap:14px;flex-wrap:wrap;">
            <div>
                <h1>Form &amp; Logbook Registration Requests</h1>
                <p>Submit proposed Forms or Logbooks with a template link for Document Controller review. No printing required.</p>
            </div>
            <a href="{{ route('dcs.office.form-requests.create', absolute: false) }}" class="reg-btn reg-btn-save" style="white-space:nowrap;">
                <i class="fa-solid fa-plus" aria-hidden="true"></i> New Form / Logbook Request
            </a>
        </div>

        @if(session('success'))
            <div class="ofi-alert ok" role="status">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="ofi-alert err" role="alert">{{ session('error') }}</div>
        @endif

        <div class="ofi-req-kpi-grid" style="margin-bottom:16px;">
            <button type="button" wire:click="setStatus('all')" class="ofi-req-kpi is-total {{ $status === 'all' ? 'is-selected' : '' }}">
                <span class="ofi-req-kpi-icon"><i class="fa-solid fa-layer-group"></i></span>
                <span class="ofi-req-kpi-body">
                    <span class="ofi-req-kpi-label">All Requests</span>
                    <strong class="ofi-req-kpi-value">{{ $counts['total'] }}</strong>
                </span>
            </button>
            <button type="button" wire:click="setStatus('pending')" class="ofi-req-kpi is-awaiting {{ $status === 'pending' ? 'is-selected' : '' }}">
                <span class="ofi-req-kpi-icon"><i class="fa-regular fa-clock"></i></span>
                <span class="ofi-req-kpi-body">
                    <span class="ofi-req-kpi-label">Pending Review</span>
                    <strong class="ofi-req-kpi-value">{{ $counts['pending'] }}</strong>
                </span>
            </button>
            <button type="button" wire:click="setStatus('returned')" class="ofi-req-kpi is-approvals {{ $status === 'returned' ? 'is-selected' : '' }}">
                <span class="ofi-req-kpi-icon"><i class="fa-solid fa-comment-dots"></i></span>
                <span class="ofi-req-kpi-body">
                    <span class="ofi-req-kpi-label">With Remarks</span>
                    <strong class="ofi-req-kpi-value">{{ $counts['returned'] }}</strong>
                </span>
            </button>
            <button type="button" wire:click="setStatus('approved')" class="ofi-req-kpi is-received {{ $status === 'approved' ? 'is-selected' : '' }}">
                <span class="ofi-req-kpi-icon"><i class="fa-solid fa-circle-check"></i></span>
                <span class="ofi-req-kpi-body">
                    <span class="ofi-req-kpi-label">Approved</span>
                    <strong class="ofi-req-kpi-value">{{ $counts['approved'] }}</strong>
                </span>
            </button>
            <button type="button" wire:click="setStatus('completed')" class="ofi-req-kpi is-completed {{ $status === 'completed' ? 'is-selected' : '' }}">
                <span class="ofi-req-kpi-icon"><i class="fa-solid fa-check-double"></i></span>
                <span class="ofi-req-kpi-body">
                    <span class="ofi-req-kpi-label">Completed</span>
                    <strong class="ofi-req-kpi-value">{{ $counts['completed'] }}</strong>
                </span>
            </button>
        </div>

        @include('pages.dcs.office.partials.ofi-list-search', [
            'search' => $search ?? '',
            'placeholder' => 'Search by proposed title, purpose, or revision no.…',
        ])

        <div class="ofi-table-card ofi-flb-table-card">
            @if($rows->isEmpty())
                <div class="ofi-empty" style="padding:44px 20px;text-align:center;">
                    <i class="fa-solid fa-clipboard-list" style="font-size:2rem;color:#94a3b8;margin-bottom:10px;display:block;"></i>
                    <p style="margin:0 0 14px;color:#475569;font-size:0.9rem;">
                        {{ trim($search) !== '' ? 'No requests match your search.' : 'No Form or Logbook registration requests submitted yet.' }}
                    </p>
                    <a href="{{ route('dcs.office.form-requests.create', absolute: false) }}" class="reg-btn reg-btn-save">
                        <i class="fa-solid fa-plus" aria-hidden="true"></i> Submit Your First Request
                    </a>
                </div>
            @else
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
                            @foreach($rows as $row)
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
                                        @elseif($st === 'approved')
                                            <span class="ofi-status-pill is-received"><i class="fa-solid fa-circle-check"></i> Approved</span>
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
                            @endforeach
                        </tbody>
                    </table>
                </div>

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
