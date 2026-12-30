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
use App\Services\DcsWorkingHoursService;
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

        if (DcsWorkingHoursService::isRestrictedNow()) {
            $this->dispatch(
                'dcs-toast',
                message: 'Marking documents as received is only allowed during working hours (' . DcsWorkingHoursService::windowLabel() . ').',
                type: 'error'
            );
            return;
        }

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
        $firstError = null;
        foreach ($targetIds as $rid) {
            $res = OfficeIntakeHelper::markOfficeDocumentReceived($rid);
            if (! empty($res['ok'])) {
                $okCount++;
            } else {
                $failCount++;
                if ($firstError === null && ! empty($res['message'])) {
                    $firstError = (string) $res['message'];
                }
            }
        }

        if ($okCount > 0) {
            $this->selectedIds = [];
            $pending = OfficeIntakeHelper::officeIncomingAttentionTotal();
            $this->dispatch('office-incoming-count', count: $pending);
        }

        if ($okCount > 0 && $failCount === 0) {
            $this->dispatch('dcs-toast', message: "Marked {$okCount} " . ($okCount === 1 ? 'document' : 'documents') . ' as received.', type: 'success');
        } elseif ($okCount > 0) {
            $this->dispatch('dcs-toast', message: "Marked {$okCount} as received; {$failCount} could not be updated.", type: 'info');
        } else {
            $this->dispatch('dcs-toast', message: $firstError ?: 'Could not mark the selected documents as received.', type: 'error');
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
            'workingHoursRestricted' => DcsWorkingHoursService::isRestrictedNow(),
            'workingHoursWindow' => DcsWorkingHoursService::windowLabel(),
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

        <div class="ofi-incoming-controls-row">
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
        </div>

        <div class="ofi-card ofi-list-card" style="position:relative;" wire:loading.class="is-loading" wire:target="selectType,search,previousPage,nextPage,gotoPage">
            <div class="dcs-loading-overlay" wire:loading.flex wire:target="selectType,search,previousPage,nextPage,gotoPage">
                <div class="dcs-loading-spinner" aria-hidden="true"></div>
                <h4>Loading incoming…</h4>
                <p>Fetching documents awaiting receipt.</p>
            </div>
            @php
                $pageItems = collect($rows->items());
                $receivableIds = $pageItems
                    ->filter(fn ($r) => ! empty($r['can_receive']) && (int) ($r['request_id'] ?? 0) > 0)
                    ->map(fn ($r) => (int) $r['request_id'])
                    ->values()
                    ->all();
                $receivableCount = count($receivableIds);
                $appraisalCountOnPage = $pageItems
                    ->filter(fn ($r) => empty($r['can_receive']) && (! empty($r['appraisal_url']) || ! empty($r['awaiting_appraisal'])))
                    ->count();
                $bulkWrapKey = 'incoming-bulk-' . $activeType . '-' . $rows->currentPage() . '-' . md5(implode(',', $receivableIds));
            @endphp
            <div
                class="ofi-incoming-wrap"
                wire:key="{{ $bulkWrapKey }}"
                x-data="{
                    selected: [],
                    allIds: @js($receivableIds),
                    toggle(id) {
                        const s = String(id);
                        const idx = this.selected.indexOf(s);
                        if (idx === -1) this.selected.push(s);
                        else this.selected.splice(idx, 1);
                    },
                    selectAll() {
                        this.selected = this.allIds.map(String);
                    },
                    clearSelection() {
                        this.selected = [];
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
                        await $wire.markSelectedReceived(ids);
                    }
                }"
                x-on:office-incoming-count.window="selected = []"
            >
            <div class="ofi-doc-panel-head">
                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                    <h2>{{ $activeLabel }}</h2>
                    <span>{{ $activeCount }} {{ $activeCount === 1 ? 'document' : 'documents' }}</span>
                    @if($receivableCount > 0 || $appraisalCountOnPage > 0)
                        <div class="ofi-incoming-head-pills">
                            @if($receivableCount > 0)
                                <span class="ofi-incoming-head-pill is-pending">{{ $receivableCount }} to receive</span>
                            @endif
                            @if($appraisalCountOnPage > 0)
                                <span class="ofi-incoming-head-pill is-appraisal">{{ $appraisalCountOnPage }} for appraisal</span>
                            @endif
                        </div>
                    @endif
                </div>
            </div>

            @if($receivableCount > 0)
                <div
                    class="ofi-incoming-select-bar"
                    :class="{ 'has-selection': selected.length > 0 }"
                >
                    <div class="ofi-incoming-select-info">
                        <template x-if="selected.length === 0">
                            <div class="ofi-incoming-select-hint">
                                <i class="fa-regular fa-square-check" aria-hidden="true"></i>
                                <span>
                                    Click any row awaiting receipt to select it for bulk receive.
                                    @if($appraisalCountOnPage > 0)
                                        <span class="ofi-incoming-select-sub">(Rows marked <i class="fa-solid fa-circle-check" aria-hidden="true"></i> are already received and waiting for Appraisal.)</span>
                                    @endif
                                </span>
                            </div>
                        </template>
                        <template x-if="selected.length > 0">
                            <div class="ofi-incoming-select-summary">
                                <span class="ofi-incoming-select-count">
                                    <strong x-text="selected.length"></strong> of <strong>{{ $receivableCount }}</strong> awaiting receipt selected
                                </span>
                            </div>
                        </template>
                    </div>
                    <div class="ofi-incoming-bulk-bar">
                        <button
                            type="button"
                            class="ofi-btn ofi-btn-sm"
                            x-show="selected.length > 0"
                            x-cloak
                            @click="clearSelection()"
                        >
                            <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                            Clear
                        </button>
                        <button
                            type="button"
                            class="ofi-btn ofi-btn-sm"
                            x-show="selected.length < allIds.length"
                            @click="selectAll()"
                        >
                            <i class="fa-solid fa-list-check" aria-hidden="true"></i>
                            Select all awaiting receipt ({{ $receivableCount }})
                        </button>
                        <button
                            type="button"
                            class="ofi-btn ofi-btn-sm primary"
                            x-show="selected.length > 0"
                            x-cloak
                            @click="receiveSelected()"
                            wire:loading.attr="disabled"
                            wire:target="markSelectedReceived"
                            @if($workingHoursRestricted)
                                title="Receiving is paused outside working hours ({{ $workingHoursWindow }})"
                            @endif
                        >
                            <i class="fa-solid fa-check-double" aria-hidden="true"></i>
                            <span>Mark <span x-text="selected.length"></span> as received</span>
                        </button>
                    </div>
                </div>
                @if($workingHoursRestricted)
                    <div class="ofi-incoming-hours-note" role="status">
                        <i class="fa-solid fa-clock" aria-hidden="true"></i>
                        <span>
                            <strong>Outside working hours ({{ $workingHoursWindow }}):</strong>
                            Marking incoming documents as received is temporarily paused and will resume during working hours.
                        </span>
                    </div>
                @endif
            @endif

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
                                @if($receivableCount > 0)
                                    <th style="width:44px;text-align:center;">
                                        <input
                                            type="checkbox"
                                            class="ofi-incoming-chk"
                                            :checked="allIds.length > 0 && selected.length === allIds.length"
                                            x-effect="$el.indeterminate = selected.length > 0 && selected.length < allIds.length"
                                            @change="toggleAll()"
                                            title="Select all documents awaiting receipt on this page"
                                            aria-label="Select all documents awaiting receipt on this page"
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
                                @php
                                    $rowReqId = (int) ($row['request_id'] ?? 0);
                                    $rowCanReceive = ! empty($row['can_receive']) && $rowReqId > 0;
                                    $rowAlreadyReceived = ! $rowCanReceive && (! empty($row['appraisal_url']) || ! empty($row['awaiting_appraisal']));
                                @endphp
                                <tr
                                    wire:key="incoming-{{ $rowReqId }}"
                                    @if($rowCanReceive)
                                        class="ofi-incoming-row-selectable"
                                        :class="{ 'is-selected': selected.includes('{{ $rowReqId }}') }"
                                        @click="if (!$event.target.closest('button, a, input, label')) toggle({{ $rowReqId }})"
                                    @endif
                                >
                                    @if($receivableCount > 0)
                                        <td style="text-align:center;">
                                            @if($rowCanReceive)
                                                <input
                                                    type="checkbox"
                                                    class="ofi-incoming-chk"
                                                    value="{{ $rowReqId }}"
                                                    :checked="selected.includes('{{ $rowReqId }}')"
                                                    @change="toggle({{ $rowReqId }})"
                                                    aria-label="Select {{ $row['doc_no'] !== '' ? $row['doc_no'] : 'document' }}"
                                                >
                                            @elseif($rowAlreadyReceived)
                                                <span
                                                    class="ofi-incoming-received-dot"
                                                    title="Already received — waiting for Appraisal"
                                                    aria-label="Already received"
                                                >
                                                    <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                                                </span>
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
