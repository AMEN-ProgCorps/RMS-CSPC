{{--
  DCS PAGE: Office Intake — Form & Logbook Registration Requests (List)
  FILE: resources/views/pages/dcs/office/form-requests-index.blade.php
  DEBUG: FormLogbookRequestHelper::myRequestsClientPayload / myRequestsFingerprint
--}}
<?php

use App\Helpers\FormLogbookRequestHelper;
use App\Helpers\OfficeIntakeHelper;
use App\Helpers\RegisterQueryHelper;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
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

    /**
     * Deferred client-side payload fetch.
     *
     * @return array<string, mixed>
     */
    public function fetchFormRequestsPayload(): array
    {
        return FormLogbookRequestHelper::myRequestsClientPayload();
    }

    /**
     * Lightweight change-detection check — only returns full payload if something changed.
     *
     * @return array<string, mixed>
     */
    public function syncFormRequestsIfChanged(string $clientFingerprint): array
    {
        $fp = FormLogbookRequestHelper::myRequestsFingerprint();
        if ($fp === $clientFingerprint) {
            return ['changed' => false, 'fingerprint' => $fp];
        }

        $payload = FormLogbookRequestHelper::myRequestsClientPayload();

        return [
            'changed' => true,
            'fingerprint' => $payload['fingerprint'] ?? $fp,
            'items' => $payload['items'] ?? [],
        ];
    }

    public function with(): array
    {
        return [
            'initialSearch' => $this->search,
            'initialStatus' => $this->status,
            'ofiFrozen' => \App\Services\DcsGovernanceService::isIntakeFrozen(),
            'ofiFreezeMessage' => \App\Services\DcsGovernanceService::intakeFreezeMessage(),
        ];
    }
}; ?>

<div
    class="ofi-page"
    x-data="{
        loading: true,
        allItems: [],
        fingerprint: '',
        pollTimer: null,
        search: @js($initialSearch),
        status: @js($initialStatus),
        page: 1,
        perPage: 25,
        tabs: [
            { key: 'all', label: 'All' },
            { key: 'pending', label: 'Pending Review' },
            { key: 'returned', label: 'Remarks Sent' },
            { key: 'completed', label: 'Registered' },
        ],

        async init() {
            try {
                const res = await $wire.fetchFormRequestsPayload();
                this.allItems = Array.isArray(res?.items) ? res.items : [];
                this.fingerprint = String(res?.fingerprint || '');
            } catch (e) {
                console.error('Failed to load Form & Logbook requests:', e);
            } finally {
                this.loading = false;
            }
            this.pollTimer = setInterval(() => this.pollChanges(), 15000);
        },

        destroy() {
            if (this.pollTimer) {
                clearInterval(this.pollTimer);
                this.pollTimer = null;
            }
        },

        async pollChanges() {
            if (document.visibilityState !== 'visible' || this.loading) return;
            try {
                const res = await $wire.syncFormRequestsIfChanged(this.fingerprint);
                if (res && res.changed && Array.isArray(res.items)) {
                    this.allItems = res.items;
                    this.fingerprint = String(res.fingerprint || '');
                }
            } catch (_) {}
        },

        syncUrl() {
            try {
                const url = new URL(window.location.href);
                if (this.status && this.status !== 'all') url.searchParams.set('status', this.status);
                else url.searchParams.delete('status');
                if (this.search.trim() !== '') url.searchParams.set('search', this.search.trim());
                else url.searchParams.delete('search');
                window.history.replaceState({}, '', url.toString());
            } catch (_) {}
        },

        setStatus(key) {
            this.status = key;
            this.page = 1;
            this.syncUrl();
        },

        onSearchInput() {
            this.page = 1;
            this.syncUrl();
        },

        clearSearch() {
            this.search = '';
            this.page = 1;
            this.syncUrl();
        },

        statusCount(key) {
            if (key === 'all') return this.allItems.length;
            let n = 0;
            for (let i = 0; i < this.allItems.length; i++) {
                if (this.allItems[i].status === key) n++;
            }
            return n;
        },

        get filteredItems() {
            const needle = this.search.trim().toLowerCase();
            const st = this.status;
            return this.allItems.filter(r => {
                if (st !== 'all' && r.status !== st) return false;
                if (needle !== '') {
                    return String(r.title || '').toLowerCase().includes(needle)
                        || String(r.purpose || '').toLowerCase().includes(needle)
                        || String(r.rev_no || '').toLowerCase().includes(needle)
                        || String(r.kind || '').toLowerCase().includes(needle);
                }
                return true;
            });
        },

        get totalFiltered() { return this.filteredItems.length; },
        get lastPage() { return Math.max(1, Math.ceil(this.totalFiltered / this.perPage)); },
        get safePage() { return Math.min(Math.max(1, this.page), this.lastPage); },
        get pagedItems() {
            const start = (this.safePage - 1) * this.perPage;
            return this.filteredItems.slice(start, start + this.perPage).map((r, idx) => ({
                ...r,
                item_no: start + idx + 1,
            }));
        },
        get fromItem() { return this.totalFiltered === 0 ? 0 : ((this.safePage - 1) * this.perPage) + 1; },
        get toItem() { return Math.min(this.safePage * this.perPage, this.totalFiltered); },
        get pageNumbers() {
            const start = Math.max(1, this.safePage - 2);
            const end = Math.min(this.lastPage, this.safePage + 2);
            const arr = [];
            for (let p = start; p <= end; p++) arr.push(p);
            return arr;
        }
    }"
>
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

        <div class="ofi-list-search">
            <label class="ofi-list-search-field" for="ofiListSearch">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input
                    type="text"
                    id="ofiListSearch"
                    class="ofi-list-search-input"
                    x-model="search"
                    @input="onSearchInput()"
                    placeholder="Search by proposed title, purpose, or revision no.…"
                    autocomplete="off"
                    aria-label="Search by proposed title, purpose, or revision no.…"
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

        <div class="ofi-status-filter-row">
            <div class="ofi-status-filter-bar" role="tablist" aria-label="Filter Form & Logbook requests by status">
                <template x-for="tab in tabs" :key="tab.key">
                    <button
                        type="button"
                        role="tab"
                        class="ofi-status-filter-pill"
                        :class="{ 'is-active': status === tab.key }"
                        :aria-selected="status === tab.key ? 'true' : 'false'"
                        @click="setStatus(tab.key)"
                    >
                        <span x-text="tab.label"></span>
                        <span class="ofi-status-filter-count" x-text="loading ? '…' : statusCount(tab.key)">…</span>
                    </button>
                </template>
            </div>
            <div class="ofi-header-actions ofi-filter-bar-actions">
                <a href="{{ route('dcs.office.form-requests.create', absolute: false) }}" class="ofi-btn primary {{ $ofiFrozen ? 'ofi-btn-frozen' : '' }}" @if($ofiFrozen) title="{{ $ofiFreezeMessage }}" style="opacity:0.55;" @endif>
                    <i class="fa-solid {{ $ofiFrozen ? 'fa-snowflake' : 'fa-plus' }}"></i> New Request
                </a>
            </div>
        </div>

        <div class="ofi-card ofi-list-card" style="position:relative;overflow:hidden;">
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

                    @include('pages.dcs.office.partials.ofi-ghost-rows', [
                        'cols' => ['32px', '56px', '72%', '34px', '92px', '104px', '120px', '126px'],
                        'rows' => 6,
                    ])

                    <tbody x-show="!loading" x-cloak>
                        <template x-if="totalFiltered < 1">
                            <tr>
                                <td colspan="8" style="padding:0;border:none;">
                                    <div class="ofi-doc-empty ofi-list-empty" role="status">
                                        <i class="fa-solid fa-clipboard-list" aria-hidden="true"></i>
                                        <template x-if="search.trim() !== ''">
                                            <div>
                                                <strong x-text="'No requests match “' + search.trim() + '”'"></strong>
                                                <p>Try another title, purpose, or revision no., or clear the search.</p>
                                            </div>
                                        </template>
                                        <template x-if="search.trim() === ''">
                                            <div>
                                                <strong>No Form or Logbook requests yet</strong>
                                                <p>Submit a proposed Form or Logbook with its template link so the Document Controller can review and register it.</p>
                                                <div class="ofi-empty-actions">
                                                    <a href="{{ route('dcs.office.form-requests.create', absolute: false) }}" class="ofi-btn primary">
                                                        <i class="fa-solid fa-plus"></i> New Form / Logbook Request
                                                    </a>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                </td>
                            </tr>
                        </template>

                        <template x-for="row in pagedItems" :key="'flb-' + row.id">
                            <tr>
                                <td style="text-align:center;font-weight:700;color:#64748b;font-variant-numeric:tabular-nums;" x-text="row.item_no"></td>
                                <td>
                                    <span
                                        class="ofi-type-pill"
                                        :class="row.kind === 'logbook' ? 'is-logbook' : 'is-form-req'"
                                        x-text="row.kind_label"
                                    ></span>
                                </td>
                                <td class="ofi-title-cell">
                                    <a :href="row.show_url" class="ofi-title-link" x-text="row.title"></a>
                                    <div x-show="row.admin_remarks" style="margin-top:4px;font-size:0.75rem;color:#b45309;display:flex;align-items:center;gap:5px;">
                                        <i class="fa-solid fa-comment-dots" aria-hidden="true"></i>
                                        <span x-text="row.admin_remarks"></span>
                                    </div>
                                </td>
                                <td style="text-align:center;font-weight:700;color:#334155;" x-text="row.rev_no"></td>
                                <td class="ofi-nowrap" x-text="row.effectivity_date"></td>
                                <td>
                                    <span x-show="row.status === 'completed'" class="ofi-status-pill is-registered"><i class="fa-solid fa-circle-check"></i> Registered</span>
                                    <span x-show="row.status !== 'completed' && row.proceeded" class="ofi-status-pill is-received"><i class="fa-solid fa-spinner"></i> Processing</span>
                                    <span x-show="row.status === 'returned' && !row.proceeded" class="ofi-status-pill is-date-edit"><i class="fa-solid fa-comment-dots"></i> Remarks Sent</span>
                                    <span x-show="row.status !== 'completed' && row.status !== 'returned' && !row.proceeded" class="ofi-status-pill is-pending"><i class="fa-regular fa-clock"></i> Pending Review</span>
                                </td>
                                <td class="ofi-nowrap" x-text="row.submitted_at"></td>
                                <td class="ofi-actions">
                                    <a :href="row.show_url" class="ofi-icon-action" title="View details">
                                        <i class="fa-solid fa-eye"></i><span>View</span>
                                    </a>
                                    <a x-show="row.edit_url" :href="row.edit_url" class="ofi-icon-action is-accent" :title="row.status === 'returned' ? 'Edit and resubmit' : 'Edit request'">
                                        <i class="fa-solid fa-pen"></i><span x-text="row.edit_label"></span>
                                    </a>
                                    <a x-show="row.template_link" :href="row.template_link" target="_blank" rel="noopener noreferrer" class="ofi-icon-action" title="Open template link">
                                        <i class="fa-solid fa-arrow-up-right-from-square"></i><span>Link</span>
                                    </a>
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
                            <button type="button" class="dcs-pg" @click="page = safePage - 1">Prev</button>
                        </template>
                        <template x-for="p in pageNumbers" :key="p">
                            <button
                                type="button"
                                class="dcs-pg"
                                :class="{ 'is-active': p === safePage }"
                                :disabled="p === safePage"
                                @click="page = p"
                                x-text="p"
                            ></button>
                        </template>
                        <template x-if="safePage < lastPage">
                            <button type="button" class="dcs-pg" @click="page = safePage + 1">Next</button>
                        </template>
                    </div>
                </div>
            </template>
        </div>
    </div>
</div>
