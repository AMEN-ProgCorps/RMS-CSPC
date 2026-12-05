{{--
  DCS PAGE: Office incoming docs
  FILE: resources/views/pages/dcs/office/incoming.blade.php
  DEBUG: OfficeIntakeHelper::paginateOfficeIncomingDocuments / markReceived
--}}
<?php

/**
 * DCS file: Documents sent to this office that are waiting to be received.
 */

use App\Helpers\OfficeIntakeHelper;
use App\Helpers\RegisterQueryHelper;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
    use WithPagination;

    #[Url]
    public string $type = 'all';

    #[Url]
    public string $search = '';

    public int $perPage = 25;

    /** @var array<int, string> */
    public array $selectedIds = [];

    /**
     * Initializes component state, authorization gates, and default configurations.
     * @return void
     */
    public function mount(): void
    {
        OfficeIntakeHelper::assertCanAccessIntake();

        if (RegisterQueryHelper::canBrowseAllOfficeIntake()) {
            session()->flash(
                'info',
                'Incoming distributions are handled by each receiving office.'
            );

            $this->redirect(route('dcs', absolute: false));

            return;
        }

        $keys = array_keys(OfficeIntakeHelper::documentGroupDefs());
        if ($this->type !== 'all' && ! in_array($this->type, $keys, true)) {
            $this->type = 'all';
        }
    }

    /**
     * Selects type and populates the details panel.
     *
     * @param string $type
     *
     * @return void
     */
    public function selectType(string $type): void
    {
        $keys = array_keys(OfficeIntakeHelper::documentGroupDefs());
        if ($type === 'all' || in_array($type, $keys, true)) {
            $this->type = $type;
            $this->selectedIds = [];
            $this->resetPage();
        }
    }

    public function updatedSearch(): void
    {
        $this->selectedIds = [];
        $this->resetPage();
    }

    #[On('office-incoming-refresh')]
    /**
     * Refreshes incoming data.
     * @return void
     */
    public function refreshIncoming(): void
    {
    }

    /**
     * Marks received.
     *
     * @param int $requestId
     *
     * @return void
     */
    public function markReceived(int $requestId): void
    {
        OfficeIntakeHelper::assertCanAccessIntake();
        $result = OfficeIntakeHelper::markOfficeDocumentReceived($requestId);
        $pending = OfficeIntakeHelper::officeIncomingAttentionTotal();

        $this->selectedIds = array_values(array_diff($this->selectedIds, [(string) $requestId]));
        $this->dispatch('office-incoming-count', count: $pending);
        if (empty($result['ok'])) {
            $this->dispatch('dcs-toast', message: $result['message'], type: 'error');
        } else {
            $this->dispatch('dcs-toast', message: $result['message'] ?? 'Document marked as received.', type: 'success');
        }
    }

    public function markSelectedReceived(?array $ids = null): void
    {
        OfficeIntakeHelper::assertCanAccessIntake();
        $targetIds = array_values(array_unique(array_filter(
            array_map('intval', $ids ?? $this->selectedIds),
            fn (int $id) => $id > 0
        )));

        if ($targetIds === []) {
            $this->dispatch('dcs-toast', message: 'Select at least one document to receive.', type: 'error');
            return;
        }

        $okCount = 0;
        $failCount = 0;
        foreach ($targetIds as $rid) {
            $res = OfficeIntakeHelper::markOfficeDocumentReceived($rid);
            if (! empty($res['ok'])) {
                $okCount++;
            } else {
                $failCount++;
            }
        }

        $this->selectedIds = [];
        $pending = OfficeIntakeHelper::officeIncomingAttentionTotal();
        $this->dispatch('office-incoming-count', count: $pending);

        if ($okCount > 0 && $failCount === 0) {
            $this->dispatch('dcs-toast', message: "Marked {$okCount} " . ($okCount === 1 ? 'document' : 'documents') . ' as received.', type: 'success');
        } elseif ($okCount > 0) {
            $this->dispatch('dcs-toast', message: "Marked {$okCount} as received; {$failCount} could not be updated.", type: 'info');
        } else {
            $this->dispatch('dcs-toast', message: 'Could not mark the selected documents as received.', type: 'error');
        }
    }

    /**
     * Supplies view data, query collections, and metrics to the Blade template.
     * @return array
     */
    public function with(): array
    {
        $groups = OfficeIntakeHelper::officeDocumentGroups(null, false, 'pending');
        $active = $this->type;
        $keys = array_column($groups, 'key');

        if ($active !== 'all' && ! in_array($active, $keys, true)) {
            $active = 'all';
        }

        $activeLabel = $active === 'all'
            ? 'All'
            : OfficeIntakeHelper::documentGroupLabel($active);

        $perPage = max(10, min(100, (int) $this->perPage));
        $page = max(1, (int) $this->getPage());
        $incoming = OfficeIntakeHelper::paginateOfficeIncomingDocuments(
            $active,
            null,
            $perPage,
            $page,
            $this->search
        );

        // "All" badge = every pending receipt + every awaiting-appraisal copy.
        $total = OfficeIntakeHelper::officeDocumentTotal(null, 'pending')
            + OfficeIntakeHelper::officeDocumentTotal(null, 'received_for_appraisal');

        return [
            'groups' => $groups,
            'total' => $total,
            'activeType' => $active,
            'activeLabel' => $activeLabel,
            'activeCount' => (int) ($incoming['active_count'] ?? 0),
            'rows' => $incoming['rows'],
            'search' => $this->search,
            'officeName' => auth()->user()?->details?->office?->office_name
                ?? auth()->user()?->details?->office?->office_code
                ?? 'Your office',
        ];
    }
}; ?>

<div class="ofi-page">
    <div class="ofi-inner ofi-inner-wide">
        <div class="ofi-header">
            <div>
                <h1>Incoming Documents</h1>
                <p>
                    Controlled documents distributed to
                    <strong>{{ $officeName }}</strong>
                    that are waiting to be marked received.
                    After receipt, each office must finish Appraisal — the document stays here until then, then moves to the
                    <a href="{{ route('dcs.office.documents', ['type' => 'all'], absolute: false) }}">Masterlist</a>.
                </p>
            </div>
        </div>

        @unless(auth()->user()?->enableTopTabs() ?? true)
        <nav class="ofi-doc-nav" aria-label="Document types">
            <button
                type="button"
                class="ofi-doc-nav-item is-all {{ $activeType === 'all' ? 'active' : '' }}"
                wire:click="selectType('all')"
                wire:loading.attr="disabled"
                wire:target="selectType"
            >
                <span>All</span>
                <span class="ofi-doc-nav-count">{{ $total }}</span>
            </button>
            @foreach($groups as $group)
                <button
                    type="button"
                    class="ofi-doc-nav-item is-{{ str_replace('_', '-', $group['key']) }} {{ $activeType === $group['key'] ? 'active' : '' }} {{ $group['count'] < 1 ? 'is-empty' : '' }}"
                    wire:click="selectType('{{ $group['key'] }}')"
                    wire:loading.attr="disabled"
                    wire:target="selectType"
                >
                    <span>{{ $group['label'] }}</span>
                    <span class="ofi-doc-nav-count">{{ $group['count'] }}</span>
                </button>
            @endforeach
        </nav>
        @endunless

        @include('pages.dcs.office.partials.ofi-list-search', [
            'search' => $search ?? '',
            'placeholder' => 'Search by document no. or title…',
        ])

        <div class="ofi-card ofi-list-card" style="position:relative;" wire:loading.class="is-loading" wire:target="selectType,search,previousPage,nextPage,gotoPage">
            <div class="dcs-loading-overlay" wire:loading.flex wire:target="selectType,search,previousPage,nextPage,gotoPage">
                <div class="dcs-loading-spinner" aria-hidden="true"></div>
                <h4>Loading incoming…</h4>
                <p>Fetching documents awaiting receipt.</p>
            </div>
            @php
                $receivableIds = collect($rows->items())
                    ->filter(fn ($r) => ! empty($r['can_receive']) && (int) ($r['request_id'] ?? 0) > 0)
                    ->map(fn ($r) => (int) $r['request_id'])
                    ->values()
                    ->all();
                $selectedCount = count(array_intersect(
                    array_map('intval', $selectedIds ?? []),
                    $receivableIds
                ));
            @endphp
            <div
                class="ofi-incoming-wrap"
                x-data="{
                    selected: [],
                    allIds: @js($receivableIds),
                    toggle(id) {
                        const s = String(id);
                        const idx = this.selected.indexOf(s);
                        if (idx === -1) this.selected.push(s);
                        else this.selected.splice(idx, 1);
                    },
                    toggleAll() {
                        if (this.selected.length === this.allIds.length) {
                            this.selected = [];
                        } else {
                            this.selected = this.allIds.map(String);
                        }
                    },
                    async receiveSelected() {
                        if (!this.selected.length) return;
                        const ids = this.selected.map(Number);
                        this.selected = [];
                        await $wire.markSelectedReceived(ids);
                    },
                    async receiveAll() {
                        if (!this.allIds.length) return;
                        const ids = this.allIds.map(Number);
                        this.selected = [];
                        await $wire.markSelectedReceived(ids);
                    }
                }"
                x-on:office-incoming-count.window="selected = []"
            >
            <div class="ofi-doc-panel-head">
                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                    <h2>{{ $activeLabel }}</h2>
                    <span>{{ $activeCount }} {{ $activeCount === 1 ? 'document' : 'documents' }}</span>
                </div>
                @if(count($receivableIds) > 0)
                    <div class="ofi-incoming-bulk-bar">
                        <button
                            type="button"
                            class="ofi-btn ofi-btn-sm primary"
                            x-show="selected.length > 0"
                            x-cloak
                            @click="receiveSelected()"
                            wire:loading.attr="disabled"
                            wire:target="markSelectedReceived"
                        >
                            <i class="fa-solid fa-check-double" aria-hidden="true"></i>
                            <span>Receive selected (<span x-text="selected.length"></span>)</span>
                        </button>
                        @if(count($receivableIds) > 1)
                            <button
                                type="button"
                                class="ofi-btn ofi-btn-sm"
                                @click="receiveAll()"
                                wire:loading.attr="disabled"
                                wire:target="markSelectedReceived"
                            >
                                <i class="fa-solid fa-inbox" aria-hidden="true"></i>
                                Receive all on page ({{ count($receivableIds) }})
                            </button>
                        @endif
                    </div>
                @endif
            </div>

            @if($activeCount < 1)
                <div class="ofi-doc-empty ofi-list-empty" role="status">
                    <i class="fa-solid fa-inbox" aria-hidden="true"></i>
                    @if(trim((string) ($search ?? '')) !== '')
                        <strong>No documents match “{{ $search }}”</strong>
                        <p>Try another document number or title, or clear the search.</p>
                    @else
                        <strong>Nothing waiting to receive</strong>
                        <p>When Document Control distributes a document to your office, it will appear here.</p>
                    @endif
                </div>
            @else
                <div class="ofi-table-wrap">
                    <table class="ofi-table">
                        <thead>
                            <tr>
                                @if(count($receivableIds) > 0)
                                    <th style="width:40px;text-align:center;">
                                        <input
                                            type="checkbox"
                                            class="ofi-incoming-chk"
                                            :checked="allIds.length > 0 && selected.length === allIds.length"
                                            @change="toggleAll()"
                                            aria-label="Select all documents on this page"
                                        >
                                    </th>
                                @endif
                                <th style="width:160px;">Document No.</th>
                                <th style="width:72px;">Rev.</th>
                                <th>Document Title</th>
                                <th style="width:140px;">Effectivity Date</th>
                                <th style="width:100px;">Pages</th>
                                <th style="width:180px;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $row)
                                @php $rowCanReceive = ! empty($row['can_receive']) && (int) ($row['request_id'] ?? 0) > 0; @endphp
                                <tr wire:key="incoming-{{ (int) ($row['request_id'] ?? 0) }}">
                                    @if(count($receivableIds) > 0)
                                        <td style="text-align:center;">
                                            @if($rowCanReceive)
                                                <input
                                                    type="checkbox"
                                                    class="ofi-incoming-chk"
                                                    value="{{ (int) $row['request_id'] }}"
                                                    :checked="selected.includes('{{ (int) $row['request_id'] }}')"
                                                    @change="toggle({{ (int) $row['request_id'] }})"
                                                    aria-label="Select {{ $row['doc_no'] !== '' ? $row['doc_no'] : 'document' }}"
                                                >
                                            @endif
                                        </td>
                                    @endif
                                    <td><span class="ofi-doc-no-code">{{ $row['doc_no'] !== '' ? $row['doc_no'] : '—' }}</span></td>
                                    <td><span class="ofi-rev-badge">Rev {{ $row['rev_no'] }}</span></td>
                                    <td>{{ $row['doc_title'] !== '' ? $row['doc_title'] : '—' }}</td>
                                    <td>{{ $row['effectivity_date'] ?? '—' }}</td>
                                    <td>{{ ($row['pages'] ?? '') !== '' ? $row['pages'] : '—' }}</td>
                                    <td class="ofi-receive-cell">
                                        @if(!empty($row['appraisal_url']) && empty($row['can_receive']))
                                            <a href="{{ $row['appraisal_url'] }}" class="ofi-btn ofi-btn-sm primary">Appraisal</a>
                                        @elseif(!empty($row['awaiting_appraisal']) && empty($row['can_receive']))
                                            <span class="ofi-status-pill is-pending" title="Received — waiting for an RDP-capable user in this office to finish Appraisal.">Awaiting Appraisal</span>
                                        @elseif(!empty($row['can_receive']) && (int) ($row['request_id'] ?? 0) > 0)
                                            <button
                                                type="button"
                                                class="ofi-btn ofi-btn-sm primary"
                                                wire:click="markReceived({{ (int) $row['request_id'] }})"
                                                wire:loading.attr="disabled"
                                                wire:target="markReceived({{ (int) $row['request_id'] }})"
                                            >
                                                Mark as received
                                            </button>
                                        @else
                                            —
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
</div>
