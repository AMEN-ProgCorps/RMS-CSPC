{{--
  DCS PAGE: Office My DCN list
  FILE: resources/views/pages/dcs/office/dcn-index.blade.php
  DEBUG: OfficeIntakeHelper::listMyDcn; hydrateIntakeOriginators
--}}
<?php

/**
 * DCS file: My DCN list. Same print lock as My DRF.
 */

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

    /**
     * Initializes component state, authorization gates, and default configurations.
     * @return void
     */
    public function mount(): void
    {
        OfficeIntakeHelper::assertCanAccessIntake();

        if (RegisterQueryHelper::canBrowseAllOfficeIntake()) {
            $this->redirect(route('dcs.requests.index', ['filter' => 'dcn'], absolute: false));
        }

        if (! in_array($this->status, ['all', 'submitted', 'pending_approval', 'correction', 'print_ready', 'printed', 'rejected', 'registered'], true)) {
            $this->status = 'all';
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function setStatus(string $status): void
    {
        if (in_array($status, ['all', 'submitted', 'pending_approval', 'correction', 'print_ready', 'printed', 'rejected', 'registered'], true)) {
            $this->status = $status;
            $this->resetPage();
        }
    }

    /**
     * Supplies view data, query collections, and metrics to the Blade template.
     * @return array
     */
    public function with(): array
    {
        return [
            'rows' => OfficeIntakeHelper::paginateMyDcn(25, false, $this->search, $this->status),
            'counts' => OfficeIntakeHelper::officeIntakePipelineCounts('dcn'),
            'search' => $this->search,
            'status' => $this->status,
            'isLimited' => RegisterQueryHelper::isLimitedDcsUser(),
            'isReviewer' => false,
        ];
    }
}; ?>

<div class="ofi-page" wire:poll.5s.visible>
    <div class="ofi-inner ofi-inner-wide">
        <div class="ofi-header">
            <div>
                @if($isReviewer ?? false)
                    <h1>Office Document Change Notices</h1>
                    <p>Review DCN submissions from offices. Open a form to view the official print template.</p>
                @else
                    <h1>My Document Change Notices</h1>
                    <p>{{ \App\Services\DcsGovernanceService::isOfficeSelfPrintAllowed() ? 'Create a DCN and save it. You can print your saved form immediately to sign and submit to RFIU.' : 'Create a DCN and save it. Print stays locked until RFIU confirms the form and notifies you to print and sign.' }}</p>
                @endif
            </div>
        </div>


        @php
            $totalRows = method_exists($rows, 'total') ? (int) $rows->total() : (is_countable($rows) ? count($rows) : 0);
            $hasRows = $totalRows > 0 || (method_exists($rows, 'count') ? $rows->count() > 0 : false);
        @endphp

        @include('pages.dcs.office.partials.ofi-list-search', [
            'search' => $search ?? '',
            'placeholder' => 'Search by title, document no., or originator…',
        ])

        @php
            $dcnTabs = [
                ['key' => 'all', 'label' => 'All', 'count' => (int) ($counts['total'] ?? 0)],
                ['key' => 'submitted', 'label' => 'Awaiting RFIU', 'count' => (int) ($counts['submitted'] ?? 0)],
                ['key' => 'pending_approval', 'label' => 'Awaiting Approval', 'count' => (int) ($counts['pending_approval'] ?? 0)],
                ['key' => 'correction', 'label' => 'Needs Correction', 'count' => (int) ($counts['correction'] ?? 0)],
                ['key' => 'print_ready', 'label' => 'Ready to Print', 'count' => (int) ($counts['print_ready'] ?? 0)],
                ['key' => 'printed', 'label' => 'Printed', 'count' => (int) ($counts['printed'] ?? 0)],
                ['key' => 'rejected', 'label' => 'Rejected', 'count' => (int) ($counts['rejected'] ?? 0)],
                ['key' => 'registered', 'label' => 'Registered', 'count' => (int) ($counts['registered'] ?? 0)],
            ];
            $whNowRestricted = \App\Services\DcsWorkingHoursService::isRestrictedNow();
        @endphp
        <div class="ofi-status-filter-row">
            <div class="ofi-status-filter-bar" role="tablist" aria-label="Filter DCNs by status">
                @foreach($dcnTabs as $tab)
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
            @unless($isReviewer ?? false)
                @php $ofiFrozen = \App\Services\DcsGovernanceService::isIntakeFrozen(); @endphp
                <div class="ofi-header-actions ofi-filter-bar-actions">
                    <a href="{{ route('dcs.office.dcn.create', absolute: false) }}" class="ofi-btn primary {{ $ofiFrozen ? 'ofi-btn-frozen' : '' }}" @if($ofiFrozen) title="{{ \App\Services\DcsGovernanceService::intakeFreezeMessage() }}" style="opacity:0.55;" @endif>
                        <i class="fa-solid {{ $ofiFrozen ? 'fa-snowflake' : 'fa-plus' }}"></i> New DCN
                    </a>
                </div>
            @endunless
        </div>

        <div class="ofi-card ofi-list-card" style="position:relative;overflow:hidden;" wire:loading.class="is-loading" wire:target="search,status,setStatus,previousPage,nextPage,gotoPage">
            <div class="dcs-loading-overlay" wire:loading.flex wire:target="search,status,setStatus,previousPage,nextPage,gotoPage">
                <div class="dcs-loading-spinner" aria-hidden="true"></div>
                <h4>Loading DCN…</h4>
                <p>Fetching your document change notices.</p>
            </div>
            <div class="ofi-table-scroll">
                <table class="ofi-table ofi-flb-table ofi-intake-list-table{{ ($isReviewer ?? false) ? ' is-reviewer' : '' }}">
                    <colgroup>
                        <col style="width:76px;">
                        <col class="col-title">
                        <col class="col-originator">
                        @if($isReviewer ?? false)
                            <col class="col-office">
                            <col class="col-submitter">
                        @endif
                        <col class="col-status">
                        <col class="col-date">
                        <col class="col-created">
                        <col class="col-actions">
                    </colgroup>
                    <thead>
                        <tr>
                            <th style="width:76px;text-align:center;">Item No.</th>
                            <th>Title</th>
                            <th>Originator</th>
                            @if($isReviewer ?? false)
                                <th>Office</th>
                                <th>Submitted by</th>
                            @endif
                            <th class="ofi-status-col">Status</th>
                            <th class="ofi-nowrap">Date</th>
                            <th class="ofi-nowrap">Date Created</th>
                            <th class="ofi-actions-col">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $row)
                                <tr>
                                    <td style="text-align:center;font-weight:700;color:#64748b;font-variant-numeric:tabular-nums;">{{ ((int) ($rows->firstItem() ?? 1)) + $loop->index }}</td>
                                    <td class="ofi-title-cell">
                                        <a href="{{ route('dcs.office.dcn.show', $row->id, absolute: false) }}" class="ofi-title-link">
                                            {{ ($row->document_title ?? '') !== '' ? $row->document_title : 'Untitled DCN' }}
                                        </a>
                                    </td>
                                    @php $origName = trim((string) data_get($row, 'originator_name', '')); @endphp
                                    <td class="ofi-originator-cell">
                                        <span class="ofi-originator-clamp" @if($origName !== '') title="{{ $origName }}" @endif><x-dcs.originator-lines :name="$origName" /></span>
                                    </td>
                                    @if($isReviewer ?? false)
                                        <td>{{ $row->submitting_office ?? '—' }}</td>
                                        <td>{{ $row->submitter_name ?? '—' }}</td>
                                    @endif
                                    <td class="ofi-status-col">
                                        @php
                                            $nonOriginSt = strtolower(trim((string) ($row->non_origin_approval_status ?? '')));
                                            $isQueuedRow = $whNowRestricted
                                                && empty($row->is_registered)
                                                && $nonOriginSt !== 'rejected'
                                                && ! empty($row->visible_to_rfiu_at)
                                                && \Carbon\Carbon::parse($row->visible_to_rfiu_at)->isFuture();
                                        @endphp
                                        <div class="ofi-status-stack">
                                            @if(!empty($row->is_registered))
                                                <span class="ofi-status-pill is-registered">Registered</span>
                                            @elseif($nonOriginSt === 'rejected')
                                                <span class="ofi-status-pill is-rejected" title="{{ $row->non_origin_rejection_reason ?? 'Rejected by Admin' }}">Rejected</span>
                                            @elseif($nonOriginSt === 'pending')
                                                <span class="ofi-status-pill is-approval" data-status-pill data-status-watch data-intake-type="dcn" data-intake-id="{{ $row->id }}" title="Waiting for Admin approval for non-originating office revision">Awaiting approval</span>
                                            @elseif(! ($isReviewer ?? false) && ! empty($row->edit_unlocked_at))
                                                <span class="ofi-status-pill is-correction" data-status-pill data-status-watch data-intake-type="dcn" data-intake-id="{{ $row->id }}">Needs correction</span>
                                            @elseif(! empty($row->rfio_print_notified_at) && empty($row->office_printed_at))
                                                <span class="ofi-status-pill is-print-ready" data-status-pill data-status-watch data-intake-type="dcn" data-intake-id="{{ $row->id }}">Ready to print</span>
                                            @elseif(! empty($row->rfio_print_notified_at) && ! empty($row->office_printed_at))
                                                <span class="ofi-status-pill is-printed" data-status-pill data-status-watch data-intake-type="dcn" data-intake-id="{{ $row->id }}">Printed</span>
                                            @else
                                                <span class="ofi-status-pill is-pending" data-status-pill data-status-watch data-intake-type="dcn" data-intake-id="{{ $row->id }}">Awaiting RFIU</span>
                                            @endif
                                            @if($isQueuedRow)
                                                <span class="ofi-status-pill is-queued" title="Submitted outside DCS working hours; queued for RFIU on the next working day.">
                                                    <i class="fa-regular fa-clock" aria-hidden="true"></i> Queued
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                    <td class="ofi-nowrap">{{ $row->dcn_date ? \App\Helpers\RegisterQueryHelper::formatRdpPeriodDate($row->dcn_date) : '—' }}</td>
                                    <td class="ofi-nowrap">{{ $row->created_at ? \Carbon\Carbon::parse($row->created_at)->timezone('Asia/Manila')->format('M d, Y g:i A') : '—' }}</td>
                                    <td class="ofi-actions"
                                        @if(! ($isReviewer ?? false) && empty($row->is_registered) && empty($row->edit_unlocked_at))
                                            data-edit-watch
                                            data-intake-type="dcn"
                                            data-intake-id="{{ $row->id }}"
                                            data-edit-url="{{ route('dcs.office.dcn.edit', $row->id, false) }}"
                                        @endif>
                                        <a href="{{ route('dcs.office.dcn.show', $row->id, absolute: false) }}" class="ofi-icon-action" title="View">
                                            <i class="fa-solid fa-eye"></i><span>View</span>
                                        </a>
                                        @if(! ($isReviewer ?? false) && empty($row->is_registered) && ! empty($row->edit_unlocked_at))
                                            <a href="{{ route('dcs.office.dcn.edit', $row->id, absolute: false) }}" class="ofi-icon-action is-accent" data-edit-link title="Edit form">
                                                <i class="fa-solid fa-pen"></i><span>Edit</span>
                                            </a>
                                        @endif
                                        @unless($isReviewer ?? false)
                                            @if(! empty($row->linked_drf_id))
                                                <a href="{{ route('dcs.office.drf.show', $row->linked_drf_id, absolute: false) }}" class="ofi-icon-action" title="View linked DRF">
                                                    <i class="fa-solid fa-file-lines"></i><span>DRF</span>
                                                </a>
                                            @elseif(! empty($row->expects_drf))
                                                <a href="{{ route('dcs.office.drf.create', ['from_dcn' => $row->id], absolute: false) }}" class="ofi-icon-action is-accent" title="Create DRF">
                                                    <i class="fa-solid fa-file-circle-plus"></i><span>Create DRF</span>
                                                </a>
                                            @endif
                                        @endunless
                                        @if(\App\Helpers\OfficeIntakeHelper::officeMayPrintIntake($row))
                                            <a href="{{ route('dcs.office.dcn.print', $row->id, absolute: false) }}" class="ofi-icon-action" target="_blank" title="{{ ($isReviewer ?? false) ? 'Open print form' : 'Print' }}"
                                                @if(! ($isReviewer ?? false) && empty($row->is_registered))
                                                    data-print-watch data-print-locked="0" data-intake-type="dcn" data-intake-id="{{ $row->id }}" data-print-url="{{ route('dcs.office.dcn.print', $row->id, false) }}"
                                                @endif>
                                                <i class="fa-solid fa-print"></i><span>Print</span>
                                            </a>
                                        @else
                                            <span class="ofi-print-locked ofi-icon-action is-locked" data-print-watch data-print-locked="1" data-intake-type="dcn" data-intake-id="{{ $row->id }}" data-print-url="{{ route('dcs.office.dcn.print', $row->id, false) }}" title="Print stays locked until RFIU notifies you to print and sign.">
                                                <i class="fa-solid fa-print"></i><span>Locked</span>
                                            </span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ ($isReviewer ?? false) ? 9 : 7 }}" style="padding:0;border:none;">
                                        <div class="ofi-doc-empty ofi-list-empty" role="status">
                                            <i class="fa-solid fa-file-pen" aria-hidden="true"></i>
                                            @if(trim((string) ($search ?? '')) !== '')
                                                <strong>No notices match “{{ $search }}”</strong>
                                                <p>Try another title, document number, or originator, or clear the search.</p>
                                            @else
                                                <strong>{{ ($isReviewer ?? false) ? 'No office DCN submissions yet' : 'No Document Change Notices yet' }}</strong>
                                                @unless($isReviewer ?? false)
                                                    <p>Start a DCN for a registered document. You can also create the matching DRF right after save.</p>
                                                    <div class="ofi-empty-actions">
                                                        <a href="{{ route('dcs.office.dcn.create', absolute: false) }}" class="ofi-btn primary">
                                                            <i class="fa-solid fa-plus"></i> New Document Change Notice
                                                        </a>
                                                    </div>
                                                @endunless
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
