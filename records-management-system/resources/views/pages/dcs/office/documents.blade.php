{{--
  DCS PAGE: Office document inventory (Masterlist)
  FILE: resources/views/pages/dcs/office/documents.blade.php
  DEBUG: OfficeMasterlistHelper::paginateGrouped; OfficeIntakeHelper::officeDocument*
--}}
<?php

/**
 * DCS file: Controlled documents held by this office.
 * Parents are the latest revision held by this office; superseded and obsolete revisions are collapsible children.
 */

use App\Helpers\OfficeIntakeHelper;
use App\Helpers\OfficeMasterlistHelper;
use App\Helpers\RegisterQueryHelper;
use Livewire\Attributes\Layout;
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
     * Selects type and populates the details panel.
     */
    public function selectType(string $type): void
    {
        $keys = array_keys(OfficeIntakeHelper::documentGroupDefs());
        if ($type === 'all' || in_array($type, $keys, true)) {
            $this->type = $type;
            $this->resetPage();
        }
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * Supplies view data, query collections, and metrics to the Blade template.
     * @return array
     */
    public function with(): array
    {
        $groups = OfficeIntakeHelper::officeDocumentGroups(null, false, 'received');
        $total = OfficeIntakeHelper::officeDocumentTotal(null, 'received');
        $pendingTotal = OfficeIntakeHelper::officeDocumentTotal(null, 'pending');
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
        $grouped = OfficeMasterlistHelper::paginateGrouped(
            $active,
            null,
            $perPage,
            $page,
            $this->search
        );
        $rows = $grouped['paginator'];
        $activeCount = (int) $rows->total();

        return [
            'groups' => $groups,
            'total' => $total,
            'pendingTotal' => $pendingTotal,
            'activeType' => $active,
            'activeLabel' => $activeLabel,
            'activeCount' => $activeCount,
            'totalRevisions' => (int) ($grouped['total_revisions'] ?? $activeCount),
            'groupsWithChildren' => (int) ($grouped['groups_with_children'] ?? 0),
            'rows' => $rows,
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
                <h1>Masterlist</h1>
                <p>
                    Controlled documents received by <strong>{{ $officeName }}</strong> —
                    latest revisions appear as parent rows with collapsible older revisions underneath.
                </p>
            </div>
            @if(($pendingTotal ?? 0) > 0)
                <div class="ofi-header-actions">
                    <a href="{{ route('dcs.office.incoming', absolute: false) }}" class="ofi-btn primary">
                        <i class="fa-solid fa-inbox"></i>
                        {{ $pendingTotal }} to receive
                    </a>
                </div>
            @endif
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

        @php
            $pageGroups = collect($rows->items());
            $expandableKeys = $pageGroups
                ->filter(fn ($g) => ! empty($g['has_revisions']))
                ->pluck('rev_key')
                ->values()
                ->all();
            $initialExpanded = [];
            foreach ($pageGroups as $g) {
                if (! empty($g['auto_expand']) && ! empty($g['rev_key'])) {
                    $initialExpanded[$g['rev_key']] = true;
                }
            }
            $tableStateKey = 'ml-grp-' . $activeType . '-' . $rows->currentPage() . '-' . md5(implode('|', $expandableKeys) . '|' . ($search ?? ''));
        @endphp

        <div
            class="ofi-card ofi-list-card"
            style="position:relative;"
            wire:loading.class="is-loading"
            wire:key="{{ $tableStateKey }}"
            x-data="{
                expandedRevs: @js($initialExpanded),
                allRevKeys: @js($expandableKeys),
                toggleRev(key) {
                    this.expandedRevs[key] = !this.expandedRevs[key];
                },
                allExpanded() {
                    if (!this.allRevKeys.length) return false;
                    return this.allRevKeys.every(k => !!this.expandedRevs[k]);
                },
                toggleAllRevs() {
                    const next = !this.allExpanded();
                    const map = {};
                    this.allRevKeys.forEach(k => { map[k] = next; });
                    this.expandedRevs = map;
                }
            }"
        >
            <div class="dcs-loading-overlay" wire:loading.flex wire:target="selectType,search,previousPage,nextPage,gotoPage">
                <div class="dcs-loading-spinner" aria-hidden="true"></div>
                <h4>Loading masterlist…</h4>
                <p>Fetching received documents.</p>
            </div>
            <div class="ofi-doc-panel-head">
                <div style="display:flex;align-items:center;gap:10px;flex-wrap:wrap;">
                    <h2>{{ $activeLabel }}</h2>
                    <span>
                        {{ $activeCount }} {{ $activeCount === 1 ? 'document' : 'documents' }}
                        @if($totalRevisions > $activeCount)
                            <span class="ofi-ml-rev-summary">({{ $totalRevisions - $activeCount }} older {{ ($totalRevisions - $activeCount) === 1 ? 'revision' : 'revisions' }})</span>
                        @endif
                    </span>
                </div>
                @if(count($expandableKeys) > 0)
                    <button
                        type="button"
                        class="ofi-ml-expand-all-btn"
                        @click="toggleAllRevs()"
                    >
                        <i class="fa-solid" :class="allExpanded() ? 'fa-compress' : 'fa-expand'" aria-hidden="true"></i>
                        <span x-text="allExpanded() ? 'Collapse all revisions' : 'Expand all revisions'">Expand all revisions</span>
                    </button>
                @endif
            </div>

            @if($activeCount < 1)
                <div class="ofi-doc-empty ofi-list-empty" role="status">
                    <i class="fa-regular fa-folder-open" aria-hidden="true"></i>
                    @if(trim((string) ($search ?? '')) !== '')
                        <strong>No documents match “{{ $search }}”</strong>
                        <p>Try another document number or title, or clear the search.</p>
                    @elseif($total < 1)
                        <strong>No received documents yet</strong>
                        <p>Mark incoming distributions as received first. They appear here after your office confirms receipt.</p>
                    @else
                        <strong>No {{ strtolower($activeLabel) }} documents</strong>
                        <p>Your office has other received types, but none under <strong>{{ $activeLabel }}</strong>.</p>
                    @endif
                </div>
            @else
                <div class="ofi-table-wrap ofi-list-table-wrap">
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
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $group)
                                @php
                                    $parent = $group['parent'];
                                    $children = $group['children'] ?? [];
                                    $hasChildren = count($children) > 0;
                                    $revKey = $group['rev_key'];
                                    $pStatus = (string) ($parent['status'] ?? 'Latest');
                                    $pStatusClass = strtolower($pStatus);
                                @endphp
                                <tr
                                    class="ofi-ml-parent-row {{ $hasChildren ? 'has-children' : '' }}"
                                    wire:key="masterlist-parent-{{ $revKey }}"
                                >
                                    <td class="ofi-ml-item-cell">
                                        @if($hasChildren)
                                            <button
                                                type="button"
                                                class="ofi-ml-expand-btn"
                                                :class="{ 'is-expanded': !!expandedRevs['{{ $revKey }}'] }"
                                                @click.stop="toggleRev('{{ $revKey }}')"
                                                :aria-expanded="!!expandedRevs['{{ $revKey }}']"
                                                title="Show or hide {{ count($children) }} older {{ count($children) === 1 ? 'revision' : 'revisions' }}"
                                            >
                                                <span x-text="expandedRevs['{{ $revKey }}'] ? '▼' : '▶'">▶</span>
                                            </button>
                                        @endif
                                        <span class="ofi-ml-item-num">{{ (int) ($group['item_no'] ?? 0) }}</span>
                                    </td>
                                    <td class="ofi-nowrap">
                                        <div class="ofi-ml-docno-wrap">
                                            <span class="ofi-doc-no-code">{{ ($parent['doc_no'] ?? '') !== '' ? $parent['doc_no'] : '—' }}</span>
                                            @if($hasChildren)
                                                <button
                                                    type="button"
                                                    class="ofi-ml-history-pill"
                                                    @click.stop="toggleRev('{{ $revKey }}')"
                                                    title="Toggle {{ count($children) }} older {{ count($children) === 1 ? 'revision' : 'revisions' }}"
                                                >
                                                    +{{ count($children) }}
                                                </button>
                                            @endif
                                        </div>
                                    </td>
                                    <td><span class="ofi-rev-badge">Rev {{ (int) ($parent['rev_no'] ?? 0) }}</span></td>
                                    <td class="ofi-title-cell">{{ ($parent['doc_title'] ?? '') !== '' ? $parent['doc_title'] : '—' }}</td>
                                    <td style="text-align:center;">
                                        <span class="ofi-ml-status is-{{ $pStatusClass }}">{{ $pStatus }}</span>
                                    </td>
                                    <td class="ofi-nowrap">{{ $parent['effectivity_date'] ?? '—' }}</td>
                                    <td><span class="ofi-pages-pill">{{ ($parent['pages'] ?? '') !== '' ? $parent['pages'] : '—' }}</span></td>
                                </tr>

                                @foreach($children as $ci => $child)
                                    @php
                                        $cStatus = (string) ($child['status'] ?? 'Obsolete');
                                        $cStatusClass = strtolower($cStatus);
                                    @endphp
                                    <tr
                                        class="ofi-ml-child-row"
                                        wire:key="masterlist-child-{{ $revKey }}-{{ (int) ($child['request_id'] ?? 0) }}-{{ (int) ($child['ml_id'] ?? $ci) }}"
                                        x-show="!!expandedRevs['{{ $revKey }}']"
                                        x-cloak
                                    >
                                        <td class="ofi-ml-child-ind">
                                            <span class="ofi-ml-tree-branch" aria-hidden="true">↳</span>
                                        </td>
                                        <td class="ofi-nowrap">
                                            <span class="ofi-doc-no-code is-child">{{ ($child['doc_no'] ?? '') !== '' ? $child['doc_no'] : '—' }}</span>
                                        </td>
                                        <td><span class="ofi-rev-badge is-child">Rev {{ (int) ($child['rev_no'] ?? 0) }}</span></td>
                                        <td class="ofi-title-cell is-child">{{ ($child['doc_title'] ?? '') !== '' ? $child['doc_title'] : '—' }}</td>
                                        <td style="text-align:center;">
                                            <span class="ofi-ml-status is-{{ $cStatusClass }}">{{ $cStatus }}</span>
                                        </td>
                                        <td class="ofi-nowrap">{{ $child['effectivity_date'] ?? '—' }}</td>
                                        <td><span class="ofi-pages-pill">{{ ($child['pages'] ?? '') !== '' ? $child['pages'] : '—' }}</span></td>
                                    </tr>
                                @endforeach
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
