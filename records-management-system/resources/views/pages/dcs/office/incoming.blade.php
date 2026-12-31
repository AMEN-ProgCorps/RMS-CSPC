{{--
  DCS PAGE: Office Incoming Documents (to mark received / finish appraisal)
  FILE: resources/views/pages/dcs/office/incoming.blade.php
  DEBUG: OfficeIntakeHelper::incomingClientPayload / markOfficeDocumentReceived
--}}
<?php

/**
 * DCS file: Controlled documents distributed to this office that are awaiting receipt or appraisal.
 * Deferred client-side loading with ghost skeleton + 0ms client-side search, tab switching, bulk selection, and pagination.
 */

use App\Helpers\OfficeIntakeHelper;
use App\Helpers\RegisterQueryHelper;
use App\Services\DcsWorkingHoursService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
    #[Url]
    public string $type = 'all';

    #[Url]
    public string $search = '';

    public function mount(): void
    {
        OfficeIntakeHelper::assertCanAccessIntake();

        if (RegisterQueryHelper::canBrowseAllOfficeIntake()) {
            session()->flash(
                'info',
                'Incoming receipts are handled by each receiving office. RFIU tracks delivery status in Monitoring.'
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
     * Deferred client-side payload fetch.
     *
     * @return array<string, mixed>
     */
    public function fetchIncomingPayload(): array
    {
        return OfficeIntakeHelper::incomingClientPayload();
    }

    /**
     * Marks a single incoming document as received on the server and returns fresh payload.
     *
     * @return array<string, mixed>
     */
    public function markReceived(int $requestId): array
    {
        $res = OfficeIntakeHelper::markOfficeDocumentReceived($requestId);

        if (! empty($res['ok'])) {
            $pending = OfficeIntakeHelper::officeIncomingAttentionTotal();
            $this->dispatch('office-incoming-count', count: $pending);
            $this->dispatch('dcs-toast', message: (string) ($res['message'] ?? 'Marked as received.'), type: 'success');
        } else {
            $this->dispatch('dcs-toast', message: (string) ($res['message'] ?? 'Could not mark as received.'), type: 'error');
        }

        return [
            'ok' => ! empty($res['ok']),
            'payload' => OfficeIntakeHelper::incomingClientPayload(),
        ];
    }

    /**
     * Marks multiple selected incoming documents as received and returns fresh payload.
     *
     * @param  array<int, mixed>  $ids
     * @return array<string, mixed>
     */
    public function markSelectedReceived(array $ids = []): array
    {
        $targetIds = collect($ids)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($targetIds === []) {
            $this->dispatch('dcs-toast', message: 'Select at least one document to receive.', type: 'error');

            return ['ok' => false, 'payload' => null];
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

        return [
            'ok' => $okCount > 0,
            'payload' => OfficeIntakeHelper::incomingClientPayload(),
        ];
    }

    public function with(): array
    {
        $defs = OfficeIntakeHelper::documentGroupDefs();
        $groups = [];
        foreach ($defs as $k => $lbl) {
            $groups[] = ['key' => $k, 'label' => $lbl];
        }

        return [
            'groupDefs' => $groups,
            'initialType' => $this->type,
            'initialSearch' => $this->search,
            'officeName' => auth()->user()?->details?->office?->office_name
                ?? auth()->user()?->details?->office?->office_code
                ?? 'Your office',
            'workingHoursRestricted' => DcsWorkingHoursService::isRestrictedNow(),
            'workingHoursWindow' => DcsWorkingHoursService::windowLabel(),
        ];
    }
}; ?>

<div
    class="ofi-page"
    x-data="{
        loading: true,
        busyId: null,
        bulkBusy: false,
        allItems: [],
        groupDefs: @js($groupDefs),
        activeType: @js($initialType),
        search: @js($initialSearch),
        page: 1,
        perPage: 25,
        selected: [],

        async init() {
            try {
                const res = await $wire.fetchIncomingPayload();
                this.allItems = Array.isArray(res?.items) ? res.items : [];
            } catch (e) {
                console.error('Failed to load incoming documents:', e);
            } finally {
                this.loading = false;
            }
        },

        syncUrl() {
            try {
                const url = new URL(window.location.href);
                if (this.activeType && this.activeType !== 'all') url.searchParams.set('type', this.activeType);
                else url.searchParams.delete('type');
                if (this.search.trim() !== '') url.searchParams.set('search', this.search.trim());
                else url.searchParams.delete('search');
                window.history.replaceState({}, '', url.toString());
            } catch (_) {}
        },

        selectType(key) {
            this.activeType = key;
            this.page = 1;
            this.selected = [];
            this.syncUrl();
        },

        onSearchInput() {
            this.page = 1;
            this.selected = [];
            this.syncUrl();
        },

        clearSearch() {
            this.search = '';
            this.page = 1;
            this.selected = [];
            this.syncUrl();
        },

        typeCount(key) {
            if (key === 'all') return this.allItems.length;
            let n = 0;
            for (let i = 0; i < this.allItems.length; i++) {
                if (this.allItems[i].group_key === key) n++;
            }
            return n;
        },

        get activeLabel() {
            if (this.activeType === 'all') return 'All';
            const hit = this.groupDefs.find(g => g.key === this.activeType);
            return hit ? hit.label : 'All';
        },

        get filteredItems() {
            const needle = this.search.trim().toLowerCase();
            const type = this.activeType;
            return this.allItems.filter(r => {
                if (type !== 'all' && r.group_key !== type) return false;
                if (needle !== '') {
                    return String(r.doc_no || '').toLowerCase().includes(needle)
                        || String(r.doc_title || '').toLowerCase().includes(needle);
                }
                return true;
            });
        },

        get totalFiltered() { return this.filteredItems.length; },
        get lastPage() { return Math.max(1, Math.ceil(this.totalFiltered / this.perPage)); },
        get safePage() { return Math.min(Math.max(1, this.page), this.lastPage); },
        get pagedItems() {
            const start = (this.safePage - 1) * this.perPage;
            return this.filteredItems.slice(start, start + this.perPage);
        },
        get fromItem() { return this.totalFiltered === 0 ? 0 : ((this.safePage - 1) * this.perPage) + 1; },
        get toItem() { return Math.min(this.safePage * this.perPage, this.totalFiltered); },
        get pageNumbers() {
            const start = Math.max(1, this.safePage - 2);
            const end = Math.min(this.lastPage, this.safePage + 2);
            const arr = [];
            for (let p = start; p <= end; p++) arr.push(p);
            return arr;
        },

        get pageReceivableIds() {
            return this.pagedItems.filter(r => r.can_receive && r.request_id > 0).map(r => String(r.request_id));
        },
        get receivableCount() { return this.pageReceivableIds.length; },
        get appraisalCountOnPage() {
            return this.pagedItems.filter(r => !r.can_receive && (r.appraisal_url || r.awaiting_appraisal)).length;
        },

        toggle(id) {
            const s = String(id);
            const idx = this.selected.indexOf(s);
            if (idx === -1) this.selected.push(s);
            else this.selected.splice(idx, 1);
        },
        selectAll() { this.selected = [...this.pageReceivableIds]; },
        clearSelection() { this.selected = []; },
        toggleAll() {
            if (this.selected.length === this.pageReceivableIds.length) this.selected = [];
            else this.selected = [...this.pageReceivableIds];
        },

        async receiveOne(reqId) {
            if (this.busyId !== null || this.bulkBusy) return;
            this.busyId = reqId;
            try {
                const res = await $wire.markReceived(reqId);
                if (res?.payload?.items) {
                    this.allItems = res.payload.items;
                    this.selected = this.selected.filter(id => id !== String(reqId));
                }
            } finally {
                this.busyId = null;
            }
        },

        async receiveSelected() {
            if (!this.selected.length || this.bulkBusy) return;
            this.bulkBusy = true;
            try {
                const ids = this.selected.map(Number);
                const res = await $wire.markSelectedReceived(ids);
                if (res?.payload?.items) {
                    this.allItems = res.payload.items;
                    this.selected = [];
                }
            } finally {
                this.bulkBusy = false;
            }
        }
    }"
>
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
                    class="ofi-doc-nav-item is-all {{ $initialType === 'all' ? 'active' : '' }}"
                    :class="{ 'active': activeType === 'all' }"
                    @click="selectType('all')"
                >
                    <span>All</span>
                    <span class="ofi-doc-nav-count" x-text="loading ? '…' : typeCount('all')">…</span>
                </button>
                <template x-for="group in groupDefs" :key="group.key">
                    <button
                        type="button"
                        class="ofi-doc-nav-item"
                        :class="[
                            'is-' + group.key.replace('_', '-'),
                            activeType === group.key ? 'active' : '',
                            (!loading && typeCount(group.key) < 1) ? 'is-empty' : ''
                        ]"
                        @click="selectType(group.key)"
                    >
                        <span x-text="group.label"></span>
                        <span class="ofi-doc-nav-count" x-text="loading ? '…' : typeCount(group.key)">…</span>
                    </button>
                </template>
            </nav>
            @endunless

            <div class="ofi-list-search">
                <label class="ofi-list-search-field" for="ofiListSearch">
                    <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                    <input
                        type="text"
                        id="ofiListSearch"
                        class="ofi-list-search-input"
                        x-model="search"
                        @input="onSearchInput()"
                        placeholder="Search by document no. or title…"
                        autocomplete="off"
                        aria-label="Search by document no. or title…"
                    >
                    <button
                        type="button"
                        class="ofi-list-search-clear"
                        x-show="search.trim() !== ''"
                        x-cloak
                        @click="clearSearch()"
                        title="Clear search"
                        aria-label="Clear search"
                    >
                        <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                    </button>
                </label>
            </div>
        </div>

        <div class="ofi-card ofi-list-card" style="position:relative;">
            <div class="ofi-incoming-wrap">
                <div class="ofi-doc-panel-head">
                    <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                        <h2 x-text="activeLabel">{{ $initialType === 'all' ? 'All' : \App\Helpers\OfficeIntakeHelper::documentGroupLabel($initialType) }}</h2>
                        <span x-show="!loading" x-cloak x-text="totalFiltered + ' ' + (totalFiltered === 1 ? 'document' : 'documents')"></span>
                        <span x-show="loading" class="ofi-ghost-bar ofi-ghost-on-navy" style="width:76px;height:12px;"></span>
                        <span x-show="loading" class="ofi-ghost-bar ofi-ghost-on-navy" style="width:84px;height:20px;border-radius:999px;"></span>
                        <div class="ofi-incoming-head-pills" x-show="!loading && (receivableCount > 0 || appraisalCountOnPage > 0)" x-cloak>
                            <span class="ofi-incoming-head-pill is-pending" x-show="receivableCount > 0" x-text="receivableCount + ' to receive'"></span>
                            <span class="ofi-incoming-head-pill is-appraisal" x-show="appraisalCountOnPage > 0" x-text="appraisalCountOnPage + ' for appraisal'"></span>
                        </div>
                    </div>
                </div>

                {{-- Ghost bulk-select bar so table doesn't jump when data loads --}}
                <div class="ofi-incoming-select-bar" x-show="loading" aria-hidden="true">
                    <div class="ofi-incoming-select-info">
                        <span class="ofi-ghost-bar" style="width:16px;height:16px;border-radius:4px;"></span>
                        <span class="ofi-ghost-bar" style="width:280px;max-width:60%;height:13px;"></span>
                    </div>
                    <div class="ofi-incoming-bulk-bar">
                        <span class="ofi-ghost-bar" style="width:176px;height:30px;border-radius:8px;"></span>
                    </div>
                </div>

                <div
                    class="ofi-incoming-select-bar"
                    x-show="!loading && receivableCount > 0"
                    x-cloak
                    :class="{ 'has-selection': selected.length > 0 }"
                >
                    <div class="ofi-incoming-select-info">
                        <template x-if="selected.length === 0">
                            <div class="ofi-incoming-select-hint">
                                <i class="fa-regular fa-square-check" aria-hidden="true"></i>
                                <span>
                                    Click any row awaiting receipt to select it for bulk receive.
                                    <span class="ofi-incoming-select-sub" x-show="appraisalCountOnPage > 0">(Rows marked <i class="fa-solid fa-circle-check" aria-hidden="true"></i> are already received and waiting for Appraisal.)</span>
                                </span>
                            </div>
                        </template>
                        <template x-if="selected.length > 0">
                            <div class="ofi-incoming-select-summary">
                                <span class="ofi-incoming-select-count">
                                    <strong x-text="selected.length"></strong> of <strong x-text="receivableCount"></strong> awaiting receipt selected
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
                            x-show="selected.length < pageReceivableIds.length"
                            @click="selectAll()"
                        >
                            <i class="fa-solid fa-list-check" aria-hidden="true"></i>
                            <span x-text="'Select all awaiting receipt (' + receivableCount + ')'"></span>
                        </button>
                        <button
                            type="button"
                            class="ofi-btn ofi-btn-sm primary"
                            x-show="selected.length > 0"
                            x-cloak
                            :disabled="bulkBusy"
                            @click="receiveSelected()"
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
                    <div class="ofi-incoming-hours-note" role="status" x-show="!loading && receivableCount > 0" x-cloak>
                        <i class="fa-solid fa-clock" aria-hidden="true"></i>
                        <span>
                            <strong>Outside working hours ({{ $workingHoursWindow }}):</strong>
                            Marking incoming documents as received is temporarily paused and will resume during working hours.
                        </span>
                    </div>
                @endif

                <div class="ofi-doc-empty ofi-list-empty" role="status" x-show="!loading && totalFiltered < 1" x-cloak>
                    <i class="fa-solid fa-inbox" aria-hidden="true"></i>
                    <template x-if="search.trim() !== ''">
                        <div>
                            <strong x-text="'No documents match “' + search.trim() + '”'"></strong>
                            <p>Try another document number or title, or clear the search.</p>
                        </div>
                    </template>
                    <template x-if="search.trim() === ''">
                        <div>
                            <strong>Nothing waiting to receive</strong>
                            <p>When Document Control distributes a document to your office, it will appear here.</p>
                        </div>
                    </template>
                </div>

                <div class="ofi-table-wrap" x-show="loading || totalFiltered > 0">
                    <table class="ofi-table">
                        <thead>
                            <tr>
                                <th style="width:44px;text-align:center;" x-show="loading || receivableCount > 0">
                                    <input
                                        type="checkbox"
                                        class="ofi-incoming-chk"
                                        x-show="!loading && receivableCount > 0"
                                        :checked="pageReceivableIds.length > 0 && selected.length === pageReceivableIds.length"
                                        x-effect="$el.indeterminate = selected.length > 0 && selected.length < pageReceivableIds.length"
                                        @change="toggleAll()"
                                        title="Select all documents awaiting receipt on this page"
                                        aria-label="Select all documents awaiting receipt on this page"
                                    >
                                </th>
                                <th style="width:160px;">Document No.</th>
                                <th style="width:72px;">Rev.</th>
                                <th>Document Title</th>
                                <th style="width:140px;">Effectivity Date</th>
                                <th style="width:100px;">Pages</th>
                                <th style="width:180px;">Action</th>
                            </tr>
                        </thead>

                        @include('pages.dcs.office.partials.ofi-ghost-rows', [
                            'cols' => ['18px', '126px', '48px', '72%', '96px', '38px', '118px'],
                            'rows' => 6,
                        ])

                        <tbody x-show="!loading && totalFiltered > 0" x-cloak>
                            <template x-for="row in pagedItems" :key="'inc-' + row.request_id + '-' + row.doc_no">
                                <tr
                                    :class="{
                                        'ofi-incoming-row-selectable': row.can_receive,
                                        'is-selected': row.can_receive && selected.includes(String(row.request_id))
                                    }"
                                    @click="if (row.can_receive && !$event.target.closest('button, a, input, label')) toggle(row.request_id)"
                                >
                                    <td style="text-align:center;" x-show="receivableCount > 0">
                                        <input
                                            type="checkbox"
                                            class="ofi-incoming-chk"
                                            x-show="row.can_receive"
                                            :value="row.request_id"
                                            :checked="selected.includes(String(row.request_id))"
                                            @change="toggle(row.request_id)"
                                            :aria-label="'Select ' + (row.doc_no || 'document')"
                                        >
                                        <span
                                            class="ofi-incoming-received-dot"
                                            x-show="!row.can_receive && row.awaiting_appraisal"
                                            title="Already received — waiting for Appraisal"
                                            aria-label="Already received"
                                        >
                                            <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
                                        </span>
                                    </td>
                                    <td><span class="ofi-doc-no-code" x-text="row.doc_no || '—'"></span></td>
                                    <td><span class="ofi-rev-badge" x-text="'Rev ' + row.rev_no"></span></td>
                                    <td x-text="row.doc_title || '—'"></td>
                                    <td x-text="row.effectivity_date || '—'"></td>
                                    <td x-text="row.pages || '—'"></td>
                                    <td class="ofi-receive-cell">
                                        <a
                                            x-show="!row.can_receive && row.appraisal_url"
                                            :href="row.appraisal_url"
                                            class="ofi-btn ofi-btn-sm primary"
                                        >Appraisal</a>
                                        <span
                                            x-show="!row.can_receive && !row.appraisal_url && row.awaiting_appraisal"
                                            class="ofi-status-pill is-pending"
                                            title="Received — waiting for an RDP-capable user in this office to finish Appraisal."
                                        >Awaiting Appraisal</span>
                                        <button
                                            type="button"
                                            class="ofi-btn ofi-btn-sm primary"
                                            x-show="row.can_receive"
                                            :disabled="busyId === row.request_id || bulkBusy"
                                            @click.stop="receiveOne(row.request_id)"
                                            x-text="busyId === row.request_id ? 'Receiving…' : 'Mark as received'"
                                        >Mark as received</button>
                                        <span x-show="!row.can_receive && !row.appraisal_url && !row.awaiting_appraisal">—</span>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                <template x-if="loading">
                    <div class="dcs-pagination" aria-hidden="true">
                        <span class="ofi-ghost-bar" style="width:110px;height:13px;"></span>
                        <div class="dcs-pagination-links">
                            <span class="ofi-ghost-bar" style="width:32px;height:32px;border-radius:8px;"></span>
                        </div>
                    </div>
                </template>

                <template x-if="!loading && totalFiltered > 0">
                    <div class="dcs-pagination">
                        <div class="dcs-pagination-info" x-text="'Showing ' + fromItem + '–' + toItem + ' of ' + totalFiltered"></div>
                        <div class="dcs-pagination-links">
                            <template x-if="safePage > 1">
                                <button type="button" class="dcs-pg" @click="page = safePage - 1; selected = []">Prev</button>
                            </template>
                            <template x-for="p in pageNumbers" :key="p">
                                <button
                                    type="button"
                                    class="dcs-pg"
                                    :class="{ 'is-active': p === safePage }"
                                    :disabled="p === safePage"
                                    @click="page = p; selected = []"
                                    x-text="p"
                                ></button>
                            </template>
                            <template x-if="safePage < lastPage">
                                <button type="button" class="dcs-pg" @click="page = safePage + 1; selected = []">Next</button>
                            </template>
                        </div>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>
