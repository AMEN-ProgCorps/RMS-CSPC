{{--
  DCS PAGE: Office My DRF list
  FILE: resources/views/pages/dcs/office/drf-index.blade.php
  DEBUG: OfficeIntakeHelper::myDrfClientPayload / intakeListFingerprint
--}}
<?php

/**
 * DCS file: My DRF list for the signed-in office.
 * Deferred client-side loading with ghost skeleton, 0ms search/status/pagination, and lightweight 15s fingerprint sync.
 */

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
            $this->redirect(route('dcs.requests.index', ['filter' => 'drf'], absolute: false));
        }

        if (! in_array($this->status, ['all', 'submitted', 'correction', 'print_ready', 'printed', 'registered'], true)) {
            $this->status = 'all';
        }
    }

    /**
     * Deferred client-side payload fetch.
     *
     * @return array<string, mixed>
     */
    public function fetchDrfPayload(): array
    {
        return OfficeIntakeHelper::myDrfClientPayload();
    }

    /**
     * Lightweight change-detection check — only returns full payload if something changed.
     *
     * @return array<string, mixed>
     */
    public function syncDrfIfChanged(string $clientFingerprint): array
    {
        $fp = OfficeIntakeHelper::intakeListFingerprint('drf');
        if ($fp === $clientFingerprint) {
            return ['changed' => false, 'fingerprint' => $fp];
        }

        $payload = OfficeIntakeHelper::myDrfClientPayload();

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
            'selfPrintAllowed' => \App\Services\DcsGovernanceService::isOfficeSelfPrintAllowed(),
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
            { key: 'submitted', label: 'Awaiting RFIU' },
            { key: 'correction', label: 'Needs Correction' },
            { key: 'print_ready', label: 'Ready to Print' },
            { key: 'printed', label: 'Printed' },
            { key: 'registered', label: 'Registered' },
        ],

        async init() {
            try {
                const res = await $wire.fetchDrfPayload();
                this.allItems = Array.isArray(res?.items) ? res.items : [];
                this.fingerprint = String(res?.fingerprint || '');
            } catch (e) {
                console.error('Failed to load DRF list:', e);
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
                const res = await $wire.syncDrfIfChanged(this.fingerprint);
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
                if (this.allItems[i].status_key === key) n++;
            }
            return n;
        },

        get filteredItems() {
            const needle = this.search.trim().toLowerCase();
            const st = this.status;
            return this.allItems.filter(r => {
                if (st !== 'all' && r.status_key !== st) return false;
                if (needle !== '') {
                    return String(r.title || '').toLowerCase().includes(needle)
                        || String(r.drf_no || '').toLowerCase().includes(needle)
                        || String(r.doc_no || '').toLowerCase().includes(needle)
                        || String(r.originator || '').toLowerCase().includes(needle);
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
                <h1>My Document Request Forms</h1>
                <p>{{ $selfPrintAllowed ? 'Create a DRF and save it. You can print your saved form immediately to sign and submit to RFIU.' : 'Create a DRF and save it. Print stays locked until RFIU confirms the form and notifies you to print and sign.' }}</p>
            </div>
        </div>

        <div class="ofi-list-search">
            <label class="ofi-list-search-field" for="ofiListSearch">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input
                    type="text"
                    id="ofiListSearch"
                    class="ofi-list-search-input"
                    x-model="search"
                    @input="onSearchInput()"
                    placeholder="Search by title, DRF no., document no., or originator…"
                    autocomplete="off"
                    aria-label="Search by title, DRF no., document no., or originator…"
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
            <div class="ofi-status-filter-bar" role="tablist" aria-label="Filter DRFs by status">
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
                <a href="{{ route('dcs.office.drf.create', absolute: false) }}" class="ofi-btn primary {{ $ofiFrozen ? 'ofi-btn-frozen' : '' }}" @if($ofiFrozen) title="{{ $ofiFreezeMessage }}" style="opacity:0.55;" @endif>
                    <i class="fa-solid {{ $ofiFrozen ? 'fa-snowflake' : 'fa-plus' }}"></i> New DRF
                </a>
                <a href="{{ route('dcs.office.drf.create', ['mode' => 'recurring'], absolute: false) }}" class="ofi-btn {{ $ofiFrozen ? 'ofi-btn-frozen' : '' }}" title="{{ $ofiFrozen ? $ofiFreezeMessage : 'Revise a registered document with a recurring DRF' }}" @if($ofiFrozen) style="opacity:0.55;" @endif>
                    <i class="fa-solid {{ $ofiFrozen ? 'fa-snowflake' : 'fa-rotate' }}"></i> Recurring DRF
                </a>
            </div>
        </div>

        <div class="ofi-card ofi-list-card" style="position:relative;overflow:hidden;">
            <div class="ofi-table-scroll">
                <table class="ofi-table ofi-flb-table ofi-intake-list-table">
                    <colgroup>
                        <col style="width:76px;">
                        <col class="col-title">
                        <col class="col-originator">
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
                            <th class="ofi-status-col">Status</th>
                            <th class="ofi-nowrap">Date</th>
                            <th class="ofi-nowrap">Date Created</th>
                            <th class="ofi-actions-col">Actions</th>
                        </tr>
                    </thead>

                    @include('pages.dcs.office.partials.ofi-ghost-rows', [
                        'cols' => ['32px', '74%', '64%', '92px', '88px', '120px', '118px'],
                        'rows' => 6,
                    ])

                    <tbody x-show="!loading" x-cloak>
                        <template x-if="totalFiltered < 1">
                            <tr>
                                <td colspan="7" style="padding:0;border:none;">
                                    <div class="ofi-doc-empty ofi-list-empty" role="status">
                                        <i class="fa-regular fa-file-lines" aria-hidden="true"></i>
                                        <template x-if="search.trim() !== ''">
                                            <div>
                                                <strong x-text="'No forms match “' + search.trim() + '”'"></strong>
                                                <p>Try another title, DRF number, or originator, or clear the search.</p>
                                            </div>
                                        </template>
                                        <template x-if="search.trim() === ''">
                                            <div>
                                                <strong>No Document Request Forms yet</strong>
                                                <p>Create a DRF for RFIU, or continue from a saved DCN that still needs its request form.</p>
                                                <div class="ofi-empty-actions">
                                                    <a href="{{ route('dcs.office.drf.create', absolute: false) }}" class="ofi-btn primary">
                                                        <i class="fa-solid fa-plus"></i> New Document Request Form
                                                    </a>
                                                    <a href="{{ route('dcs.office.drf.create', ['mode' => 'recurring'], absolute: false) }}" class="ofi-btn">
                                                        <i class="fa-solid fa-rotate"></i> Recurring DRF
                                                    </a>
                                                </div>
                                            </div>
                                        </template>
                                    </div>
                                </td>
                            </tr>
                        </template>

                        <template x-for="row in pagedItems" :key="'drf-' + row.id">
                            <tr>
                                <td style="text-align:center;font-weight:700;color:#64748b;font-variant-numeric:tabular-nums;" x-text="row.item_no"></td>
                                <td class="ofi-title-cell">
                                    <a :href="row.show_url" class="ofi-title-link" x-text="row.title"></a>
                                </td>
                                <td class="ofi-originator-cell">
                                    <span class="ofi-originator-clamp" :title="row.originator || ''" x-text="row.originator || '—'"></span>
                                </td>
                                <td class="ofi-status-col">
                                    <div class="ofi-status-stack">
                                        <span class="ofi-status-pill" :class="row.status_class" x-text="row.status_label"></span>
                                        <span class="ofi-status-pill is-queued" x-show="row.is_queued" title="Submitted outside DCS working hours; queued for RFIU on the next working day.">
                                            <i class="fa-regular fa-clock" aria-hidden="true"></i> Queued
                                        </span>
                                    </div>
                                </td>
                                <td class="ofi-nowrap" x-text="row.date"></td>
                                <td class="ofi-nowrap" x-text="row.created_at"></td>
                                <td class="ofi-actions">
                                    <a :href="row.show_url" class="ofi-icon-action" title="View">
                                        <i class="fa-solid fa-eye"></i><span>View</span>
                                    </a>
                                    <a x-show="row.edit_url" :href="row.edit_url" class="ofi-icon-action is-accent" title="Edit form">
                                        <i class="fa-solid fa-pen"></i><span>Edit</span>
                                    </a>
                                    <a x-show="row.print_url" :href="row.print_url" class="ofi-icon-action" target="_blank" title="Print">
                                        <i class="fa-solid fa-print"></i><span>Print</span>
                                    </a>
                                    <span x-show="!row.print_url" class="ofi-print-locked ofi-icon-action is-locked" title="Print stays locked until RFIU notifies you to print and sign.">
                                        <i class="fa-solid fa-print"></i><span>Locked</span>
                                    </span>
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
