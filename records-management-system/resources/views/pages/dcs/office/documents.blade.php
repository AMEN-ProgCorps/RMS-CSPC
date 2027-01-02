{{--
  DCS PAGE: Office document inventory (Masterlist)
  FILE: resources/views/pages/dcs/office/documents.blade.php
  DEBUG: OfficeMasterlistHelper::clientPayload; OfficeIntakeHelper::officeDocument*
--}}
<?php

/**
 * DCS file: Controlled documents held by this office.
 * Deferred client-side loading with ghost skeleton + 0ms client-side search, tab switching, revision expand, and pagination.
 */

use App\Helpers\OfficeIntakeHelper;
use App\Helpers\OfficeMasterlistHelper;
use App\Helpers\RegisterQueryHelper;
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
                'Office masterlists are available to each office. RFIU can browse the full inventory in Database and Reports.'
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
     * Deferred client-side fetch — runs after initial shell paint so navigation is instant.
     *
     * @return array<string, mixed>
     */
    public function fetchMasterlistPayload(): array
    {
        return OfficeMasterlistHelper::clientPayload();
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
        ];
    }
}; ?>

<div
    class="ofi-page"
    x-data="{
        loading: true,
        allGroups: [],
        groupDefs: @js($groupDefs),
        pendingTotal: 0,
        activeType: @js($initialType),
        search: @js($initialSearch),
        page: 1,
        perPage: 25,
        expandedRevs: {},

        async init() {
            try {
                const res = await $wire.fetchMasterlistPayload();
                this.allGroups = Array.isArray(res?.groups) ? res.groups : [];
                this.pendingTotal = Number(res?.pending_total || 0);
            } catch (e) {
                console.error('Failed to load office masterlist:', e);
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

        typeCount(key) {
            if (key === 'all') return this.allGroups.length;
            let n = 0;
            for (let i = 0; i < this.allGroups.length; i++) {
                if (this.allGroups[i].group_key === key) n++;
            }
            return n;
        },

        get activeLabel() {
            if (this.activeType === 'all') return 'All';
            const hit = this.groupDefs.find(g => g.key === this.activeType);
            return hit ? hit.label : 'All';
        },

        rowMatches(r, needle) {
            if (!needle) return true;
            return String(r.doc_no || '').toLowerCase().includes(needle)
                || String(r.doc_title || '').toLowerCase().includes(needle);
        },

        get filteredGroups() {
            const needle = this.search.trim().toLowerCase();
            const type = this.activeType;
            const out = [];
            for (let i = 0; i < this.allGroups.length; i++) {
                const g = this.allGroups[i];
                if (type !== 'all' && g.group_key !== type) continue;
                if (needle !== '') {
                    const pMatch = this.rowMatches(g.parent, needle);
                    const cMatch = (g.children || []).some(c => this.rowMatches(c, needle));
                    if (!pMatch && !cMatch) continue;
                    out.push({ ...g, auto_expand: !pMatch && cMatch });
                } else {
                    out.push({ ...g, auto_expand: false });
                }
            }
            return out;
        },

        get totalFiltered() {
            return this.filteredGroups.length;
        },

        get totalRevisions() {
            let n = 0;
            const list = this.filteredGroups;
            for (let i = 0; i < list.length; i++) {
                n += 1 + ((list[i].children || []).length);
            }
            return n;
        },

        get lastPage() {
            return Math.max(1, Math.ceil(this.totalFiltered / this.perPage));
        },

        get safePage() {
            return Math.min(Math.max(1, this.page), this.lastPage);
        },

        get pagedGroups() {
            const start = (this.safePage - 1) * this.perPage;
            return this.filteredGroups.slice(start, start + this.perPage).map((g, idx) => ({
                ...g,
                item_no: start + idx + 1,
            }));
        },

        get fromItem() {
            return this.totalFiltered === 0 ? 0 : ((this.safePage - 1) * this.perPage) + 1;
        },

        get toItem() {
            return Math.min(this.safePage * this.perPage, this.totalFiltered);
        },

        get pageNumbers() {
            const start = Math.max(1, this.safePage - 2);
            const end = Math.min(this.lastPage, this.safePage + 2);
            const arr = [];
            for (let p = start; p <= end; p++) arr.push(p);
            return arr;
        },

        get expandableKeysOnPage() {
            return this.pagedGroups.filter(g => g.has_revisions).map(g => g.rev_key);
        },

        isExpanded(g) {
            if (Object.prototype.hasOwnProperty.call(this.expandedRevs, g.rev_key)) {
                return !!this.expandedRevs[g.rev_key];
            }
            return !!g.auto_expand;
        },

        toggleRev(g) {
            this.expandedRevs[g.rev_key] = !this.isExpanded(g);
        },

        allExpanded() {
            const keys = this.expandableKeysOnPage;
            if (!keys.length) return false;
            return keys.every(k => !!this.expandedRevs[k]);
        },

        toggleAllRevs() {
            const next = !this.allExpanded();
            const map = { ...this.expandedRevs };
            this.expandableKeysOnPage.forEach(k => { map[k] = next; });
            this.expandedRevs = map;
        }
    }"
>
    <div class="ofi-inner ofi-inner-wide">
        <div class="ofi-header">
            <div>
                <h1>Masterlist</h1>
                <p>
                    Controlled documents received by <strong>{{ $officeName }}</strong> —
                    latest revisions appear as parent rows with collapsible older revisions underneath.
                </p>
            </div>
            <div class="ofi-header-actions" x-show="!loading && pendingTotal > 0" x-cloak>
                <a href="{{ route('dcs.office.incoming', absolute: false) }}" class="ofi-btn primary">
                    <i class="fa-solid fa-inbox"></i>
                    <span x-text="pendingTotal + ' to receive'"></span>
                </a>
            </div>
        </div>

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

        <div class="ofi-card ofi-list-card" style="position:relative;">
            <div class="ofi-doc-panel-head">
                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                    <h2 x-text="activeLabel">{{ $initialType === 'all' ? 'All' : \App\Helpers\OfficeIntakeHelper::documentGroupLabel($initialType) }}</h2>
                    <span x-show="!loading" x-cloak>
                        <span x-text="totalFiltered + ' ' + (totalFiltered === 1 ? 'document' : 'documents')"></span>
                        <span class="ofi-ml-rev-summary" x-show="totalRevisions > totalFiltered" x-text="'(' + (totalRevisions - totalFiltered) + ' older ' + ((totalRevisions - totalFiltered) === 1 ? 'revision' : 'revisions') + ')'"></span>
                    </span>
                    <span x-show="loading" class="ofi-ghost-bar ofi-ghost-on-navy" style="width:86px;height:12px;"></span>
                </div>
                <button
                    type="button"
                    class="ofi-ml-expand-all-btn"
                    x-show="!loading && expandableKeysOnPage.length > 0"
                    x-cloak
                    @click="toggleAllRevs()"
                >
                    <i class="fa-solid" :class="allExpanded() ? 'fa-compress' : 'fa-expand'" aria-hidden="true"></i>
                    <span x-text="allExpanded() ? 'Collapse all revisions' : 'Expand all revisions'">Expand all revisions</span>
                </button>
            </div>

            <div class="ofi-doc-empty ofi-list-empty" role="status" x-show="!loading && totalFiltered < 1" x-cloak>
                <i class="fa-regular fa-folder-open" aria-hidden="true"></i>
                <template x-if="search.trim() !== ''">
                    <div>
                        <strong x-text="'No documents match “' + search.trim() + '”'"></strong>
                        <p>Try another document number or title, or clear the search.</p>
                    </div>
                </template>
                <template x-if="search.trim() === '' && allGroups.length < 1">
                    <div>
                        <strong>No received documents yet</strong>
                        <p>Mark incoming distributions as received first. They appear here after your office confirms receipt.</p>
                    </div>
                </template>
                <template x-if="search.trim() === '' && allGroups.length > 0">
                    <div>
                        <strong x-text="'No ' + activeLabel.toLowerCase() + ' documents'"></strong>
                        <p>Your office has other received types, but none under <strong x-text="activeLabel"></strong>.</p>
                    </div>
                </template>
            </div>

            <div class="ofi-table-wrap ofi-list-table-wrap" x-show="loading || totalFiltered > 0">
                <table class="ofi-table ofi-ml-table">
                    <thead>
                        <tr>
                            <th style="width:92px;">Item No.</th>
                            <th style="width:185px;">Document No.</th>
                            <th style="width:80px;">Rev.</th>
                            <th>Document Title</th>
                            <th style="width:118px;text-align:center;">Status</th>
                            <th style="width:140px;">Effectivity Date</th>
                            <th style="width:92px;">Pages</th>
                            <th style="width:128px;text-align:center;">Action</th>
                        </tr>
                    </thead>

                    @include('pages.dcs.office.partials.ofi-ghost-rows', [
                        'cols' => ['42px', '132px', '50px', '72%', '74px', '96px', '38px', '84px'],
                        'rows' => 7,
                    ])

                    <template x-for="group in pagedGroups" :key="group.rev_key">
                        <tbody x-show="!loading && totalFiltered > 0" x-cloak>
                            <tr class="ofi-ml-parent-row" :class="{ 'has-children': group.has_revisions }">
                                <td class="ofi-ml-item-cell">
                                    <button
                                        type="button"
                                        class="ofi-ml-expand-btn"
                                        x-show="group.has_revisions"
                                        :class="{ 'is-expanded': isExpanded(group) }"
                                        @click.stop="toggleRev(group)"
                                        :aria-expanded="isExpanded(group)"
                                        :title="'Show or hide ' + group.children.length + ' older ' + (group.children.length === 1 ? 'revision' : 'revisions')"
                                    >
                                        <span x-text="isExpanded(group) ? '▼' : '▶'">▶</span>
                                    </button>
                                    <span class="ofi-ml-item-num" x-text="group.item_no"></span>
                                </td>
                                <td class="ofi-nowrap">
                                    <div class="ofi-ml-docno-wrap">
                                        <span class="ofi-doc-no-code" x-text="group.parent.doc_no || '—'"></span>
                                        <button
                                            type="button"
                                            class="ofi-ml-history-pill"
                                            x-show="group.has_revisions"
                                            @click.stop="toggleRev(group)"
                                            :title="'Toggle ' + group.children.length + ' older ' + (group.children.length === 1 ? 'revision' : 'revisions')"
                                            x-text="'+' + group.children.length"
                                        ></button>
                                    </div>
                                </td>
                                <td><span class="ofi-rev-badge" x-text="'Rev ' + group.parent.rev_no"></span></td>
                                <td class="ofi-title-cell" x-text="group.parent.doc_title || '—'"></td>
                                <td style="text-align:center;">
                                    <span class="ofi-ml-status" :class="'is-' + group.parent.status_class" x-text="group.parent.status"></span>
                                </td>
                                <td class="ofi-nowrap" x-text="group.parent.effectivity_date || '—'"></td>
                                <td><span class="ofi-pages-pill" x-text="group.parent.pages || '—'"></span></td>
                                <td style="text-align:center;">
                                    <a
                                        x-show="group.parent.status_class === 'latest'"
                                        :href="'{{ route('dcs.office.copy-requests.index', absolute: false) }}?doc=' + group.parent.ml_id"
                                        class="ofi-ml-copy-btn"
                                        title="Request a replacement hard or password-protected soft copy"
                                    >
                                        <i class="fa-regular fa-copy" aria-hidden="true"></i>
                                        <span>Request Copy</span>
                                    </a>
                                    <span x-show="group.parent.status_class !== 'latest'" style="font-size:11px;color:#94a3b8;">—</span>
                                </td>
                            </tr>
                            <template x-for="(child, ci) in group.children" :key="group.rev_key + '-c-' + child.ml_id + '-' + ci">
                                <tr class="ofi-ml-child-row" x-show="isExpanded(group)" x-cloak>
                                    <td class="ofi-ml-child-ind">
                                        <span class="ofi-ml-tree-branch" aria-hidden="true">↳</span>
                                    </td>
                                    <td class="ofi-nowrap">
                                        <span class="ofi-doc-no-code is-child" x-text="child.doc_no || '—'"></span>
                                    </td>
                                    <td><span class="ofi-rev-badge is-child" x-text="'Rev ' + child.rev_no"></span></td>
                                    <td class="ofi-title-cell is-child" x-text="child.doc_title || '—'"></td>
                                    <td style="text-align:center;">
                                        <span class="ofi-ml-status" :class="'is-' + child.status_class" x-text="child.status"></span>
                                    </td>
                                    <td class="ofi-nowrap" x-text="child.effectivity_date || '—'"></td>
                                    <td><span class="ofi-pages-pill" x-text="child.pages || '—'"></span></td>
                                    <td style="text-align:center;"><span style="font-size:11px;color:#94a3b8;">—</span></td>
                                </tr>
                            </template>
                        </tbody>
                    </template>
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
