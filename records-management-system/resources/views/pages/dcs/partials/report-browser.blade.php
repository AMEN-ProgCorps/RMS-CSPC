{{--
  DCS PAGE: Shared report table partial
  FILE: resources/views/pages/dcs/partials/report-browser.blade.php
  DEBUG: InteractsWithDcsReport
--}}
{{--
DCS file: On-screen Generate Report and Monitoring table. Masterlist originators use x-dcs.originator-lines. Document number, revision, title, and effectivity date use the center alignment class.
--}}
<main class="rpt-page" id="rptPage">
    <template x-teleport="body">
    <div class="rpt-filter-layer">
    @if($isMonitoring)
    <div class="rpt-filter-portal" x-bind:data-open="$wire.columnsOpen ? '1' : null" @if($columnsOpen) data-open="1" @endif>
        <div
            class="rpt-filter-overlay {{ $columnsOpen ? 'visible' : '' }}"
            wire:click="closeColumns"
            @if(!$columnsOpen) style="pointer-events:none;" @endif
        ></div>
        <aside
            class="rpt-filter-panel {{ $columnsOpen ? 'open' : '' }}"
            x-bind:class="{ open: $wire.columnsOpen }"
            role="dialog"
            aria-modal="true"
            aria-label="Export columns"
            @if(!$columnsOpen) aria-hidden="true" @endif
        >
            <div class="rpt-filter-panel-head">
                <h3><i class="fa-solid fa-file-excel"></i> Excel columns</h3>
                <button type="button" class="rpt-filter-close" wire:click="closeColumns" aria-label="Close columns">&times;</button>
            </div>
            <div class="rpt-filter-form">
                <p class="rpt-filter-hint">Choose the columns to include in the Excel file. The table on this page still shows all columns.</p>
                <div class="rpt-subtype-block">
                    <div class="rpt-subtype-head">
                        <span class="rpt-subtype-title">Columns</span>
                        <button type="button" class="rpt-link-btn" wire:click="selectAllExportColumns">Select all</button>
                    </div>
                    <div class="rpt-col-list">
                        @foreach(($result['columns'] ?? []) as $colKey => $colLabel)
                            <label class="rpt-col-item">
                                <input type="checkbox" value="{{ $colKey }}" wire:model="exportColumns">
                                <span>{{ trim(preg_replace('/\s+/', ' ', strip_tags(str_replace(['<br>', '<br/>', '<br />'], ' ', (string) $colLabel)))) }}</span>
                            </label>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="rpt-filter-panel-foot">
                <button type="button" class="rpt-btn rpt-btn-outline" wire:click="closeColumns">Cancel</button>
                <a class="rpt-btn rpt-btn-primary" href="{{ $this->exportUrl('xlsx') }}">Download Excel</a>
            </div>
        </aside>
    </div>
    @endif
    <div class="rpt-filter-portal" x-bind:data-open="$wire.filterOpen ? '1' : null" @if($filterOpen) data-open="1" @endif>
        <div
            class="rpt-filter-overlay {{ $filterOpen ? 'visible' : '' }}"
            x-bind:class="{ visible: $wire.filterOpen }"
            x-on:click="$wire.closeFilters()"
            @if(!$filterOpen) style="pointer-events:none;" @endif
        ></div>
        <aside
            class="rpt-filter-panel {{ $filterOpen ? 'open' : '' }}"
            x-bind:class="{ open: $wire.filterOpen }"
            id="rptFilterPanel"
            role="dialog"
            aria-modal="true"
            aria-label="Report filters"
            @if(!$filterOpen) aria-hidden="true" @endif
        >
            <div class="rpt-filter-panel-head">
                <div class="rpt-filter-head-copy">
                    <h3><i class="fa-solid fa-sliders"></i> Report Filters</h3>
                    <span>Refine the records included in the preview and export.</span>
                </div>
                <button type="button" class="rpt-filter-close" wire:click="closeFilters" aria-label="Close filters">&times;</button>
            </div>
            @php
                $defaultRevStatus = 'all';
                $defaultPeriod = in_array($category, ['masterlist', 'monitoring', 'opcr', 'others'], true) ? 'all' : 'annually';
                $activeChips = [];
                if ($period !== $defaultPeriod) {
                    $activeChips[] = ['key' => 'period', 'label' => 'Period: ' . $periodWindow['label']];
                }
                if ($revisionStatus !== $defaultRevStatus) {
                    $activeChips[] = ['key' => 'revisionStatus', 'label' => 'Revision: ' . ucfirst($revisionStatus)];
                }
                if ($originator !== '') {
                    $activeChips[] = ['key' => 'originator', 'label' => 'Originator: ' . $originator];
                }
                if ($sourceUnit !== '') {
                    $srcOfficeName = collect($offices)->firstWhere('id', (int) $sourceUnit)?->office_name ?? $sourceUnit;
                    $activeChips[] = ['key' => 'sourceUnit', 'label' => 'Office: ' . $srcOfficeName];
                }
                if ($isMonitoring && $formYear !== '') {
                    $activeChips[] = ['key' => 'formYear', 'label' => 'Year: ' . $formYear];
                }
                if ($sortBy !== 'effectivity_date') {
                    $sortChipLabel = match ($sortBy) {
                        'office' => 'Office (Grouped)',
                        'doc_no' => 'Doc. No.',
                        'doc_title' => 'Title',
                        'originator' => 'Originator',
                        'rev_no' => 'Rev. No.',
                        'registered' => 'Date registered',
                        default => $sortBy,
                    };
                    $activeChips[] = ['key' => 'sortBy', 'label' => 'Sort: ' . $sortChipLabel];
                }
                $activeFilterCount = count($activeChips);
            @endphp
            @if($activeFilterCount > 0)
                <div class="rpt-drawer-active-chips" aria-label="Active filters">
                    <div class="rpt-drawer-active-head">
                        <span>Active filters ({{ $activeFilterCount }})</span>
                        <button type="button" class="rpt-active-chips-clear" wire:click="resetFilters">Clear all</button>
                    </div>
                    <div class="rpt-drawer-chips-list">
                        @foreach($activeChips as $chip)
                            <span class="rpt-active-chip" title="{{ $chip['label'] }}">
                                <span class="rpt-active-chip-text">{{ $chip['label'] }}</span>
                                <button
                                    type="button"
                                    wire:click="clearFilter('{{ $chip['key'] }}')"
                                    aria-label="Remove {{ $chip['label'] }}"
                                    title="Remove filter"
                                >&times;</button>
                            </span>
                        @endforeach
                    </div>
                </div>
            @endif
            <div class="rpt-filter-form">
                <div class="rpt-filter-section">
                    <div class="rpt-filter-section-title"><i class="fa-regular fa-calendar" aria-hidden="true"></i> Date Range</div>
                    <div class="rpt-filter-group">
                        <label>Period</label>
                        <select wire:model.live="period">
                            @if(in_array($category, ['masterlist', 'monitoring', 'opcr', 'others'], true))
                                <option value="all">Up to a date (As of)</option>
                            @endif
                            <option value="weekly">Weekly (Mon–ending date)</option>
                            <option value="monthly">Monthly (1st–ending date)</option>
                            <option value="quarterly">Quarterly (start–ending date)</option>
                            <option value="sem1">1st Semester (Jan 1 – Jun 30)</option>
                            <option value="sem2">2nd Semester (Jul 1 – Dec 31)</option>
                            <option value="annually">Annually (Jan 1–ending date)</option>
                            <option value="custom">Custom dates</option>
                        </select>
                        <span class="rpt-filter-hint">{{ $periodWindow['label'] }}</span>
                    </div>
                    @if($period === 'custom')
                        <div class="rpt-filter-two-col">
                            <div class="rpt-filter-group">
                                <label>From</label>
                                <input type="date" wire:model="dateFrom">
                            </div>
                            <div class="rpt-filter-group">
                                <label>To</label>
                                <input type="date" wire:model="dateTo">
                            </div>
                        </div>
                    @else
                        <div class="rpt-filter-group">
                            <label>{{ $periodWindow['dateLabel'] }}</label>
                            <input type="date" wire:model="asOf">
                        </div>
                    @endif
                    @if($isMonitoring && $formYears !== [])
                        <div class="rpt-filter-group">
                            <label>Year</label>
                            <select wire:model="formYear">
                                <option value="">All years</option>
                                @foreach($formYears as $year)
                                    <option value="{{ $year }}">{{ $year }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                </div>

                <div class="rpt-filter-section" x-data="{ rev: @entangle('revisionStatus') }">
                    <div class="rpt-filter-section-title"><i class="fa-solid fa-layer-group" aria-hidden="true"></i> Revision Status</div>
                    <div class="rpt-filter-group">
                        <div class="rpt-rev-segment" role="radiogroup" aria-label="Revision status">
                            @foreach(['all' => 'All', 'latest' => 'Latest', 'superseded' => 'Superseded', 'obsolete' => 'Obsolete'] as $revVal => $revLbl)
                                <button
                                    type="button"
                                    role="radio"
                                    class="rpt-rev-seg-btn"
                                    :class="{ 'is-active': rev === '{{ $revVal }}' }"
                                    :aria-checked="(rev === '{{ $revVal }}').toString()"
                                    @click="rev = '{{ $revVal }}'"
                                >{{ $revLbl }}</button>
                            @endforeach
                        </div>
                        <span class="rpt-filter-hint">Blank Item No. = older revision of the row above.</span>
                    </div>
                </div>

                <div class="rpt-filter-section">
                    <div class="rpt-filter-section-title"><i class="fa-solid fa-building-user" aria-hidden="true"></i> Scope &amp; Sorting</div>
                    @php
                        $origOptions = collect($originators)->map(fn ($o) => (string) $o->originator_name)->filter()->values()->all();
                        $officeOptions = collect($offices)->map(fn ($o) => ['id' => (string) $o->id, 'name' => (string) $o->office_name])->values()->all();
                    @endphp
                    <div
                        class="rpt-filter-group rpt-combo"
                        x-data="{
                            open: false,
                            q: '',
                            val: @entangle('originator'),
                            items: @js($origOptions),
                            filtered() {
                                const s = this.q.trim().toLowerCase();
                                return s === '' ? this.items : this.items.filter(n => n.toLowerCase().includes(s));
                            },
                            pick(v) { this.val = v; this.q = ''; this.open = false; }
                        }"
                        @click.outside="open = false"
                    >
                        <label>Originator</label>
                        <button type="button" class="rpt-combo-trigger" @click="open = !open" :aria-expanded="open">
                            <span class="rpt-combo-val" :class="{ 'is-placeholder': !val }" x-text="val || 'All Originators'"></span>
                            <span class="rpt-combo-icons">
                                <span x-show="val" x-cloak class="rpt-combo-clear" @click.stop="pick('')" title="Clear originator">&times;</span>
                                <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                            </span>
                        </button>
                        <div class="rpt-combo-menu" x-show="open" x-cloak>
                            <div class="rpt-combo-search">
                                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                                <input type="text" x-model="q" placeholder="Search originator..." autocomplete="off">
                            </div>
                            <div class="rpt-combo-list">
                                <button type="button" class="rpt-combo-opt" :class="{ 'is-selected': !val }" @click="pick('')">All Originators</button>
                                <template x-for="name in filtered()" :key="name">
                                    <button type="button" class="rpt-combo-opt" :class="{ 'is-selected': val === name }" @click="pick(name)" x-text="name"></button>
                                </template>
                                <div class="rpt-combo-empty" x-show="filtered().length === 0">No matching originators</div>
                            </div>
                        </div>
                    </div>

                    <div
                        class="rpt-filter-group rpt-combo"
                        x-data="{
                            open: false,
                            q: '',
                            val: @entangle('sourceUnit'),
                            items: @js($officeOptions),
                            label() {
                                const found = this.items.find(o => String(o.id) === String(this.val));
                                return found ? found.name : '';
                            },
                            filtered() {
                                const s = this.q.trim().toLowerCase();
                                return s === '' ? this.items : this.items.filter(o => o.name.toLowerCase().includes(s));
                            },
                            pick(id) { this.val = String(id); this.q = ''; this.open = false; }
                        }"
                        @click.outside="open = false"
                    >
                        <label>Source Office</label>
                        <button type="button" class="rpt-combo-trigger" @click="open = !open" :aria-expanded="open">
                            <span class="rpt-combo-val" :class="{ 'is-placeholder': !val }" x-text="label() || 'All Offices'"></span>
                            <span class="rpt-combo-icons">
                                <span x-show="val" x-cloak class="rpt-combo-clear" @click.stop="pick('')" title="Clear source office">&times;</span>
                                <i class="fa-solid fa-chevron-down" aria-hidden="true"></i>
                            </span>
                        </button>
                        <div class="rpt-combo-menu" x-show="open" x-cloak>
                            <div class="rpt-combo-search">
                                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                                <input type="text" x-model="q" placeholder="Search office..." autocomplete="off">
                            </div>
                            <div class="rpt-combo-list">
                                <button type="button" class="rpt-combo-opt" :class="{ 'is-selected': !val }" @click="pick('')">All Offices</button>
                                <template x-for="o in filtered()" :key="o.id">
                                    <button type="button" class="rpt-combo-opt" :class="{ 'is-selected': String(val) === String(o.id) }" @click="pick(o.id)" x-text="o.name"></button>
                                </template>
                                <div class="rpt-combo-empty" x-show="filtered().length === 0">No matching offices</div>
                            </div>
                        </div>
                    </div>

                    <div class="rpt-filter-group">
                        <label>Sort &amp; Grouping</label>
                        <select wire:model="sortBy">
                            <option value="effectivity_date">Effectivity date</option>
                            <option value="office">Office / Source Unit (Grouped)</option>
                            <option value="doc_no">Doc. No.</option>
                            <option value="doc_title">Document title</option>
                            <option value="originator">Originator</option>
                            <option value="rev_no">Rev. No.</option>
                            <option value="registered">Date registered</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="rpt-filter-panel-foot">
                <button type="button" class="rpt-btn rpt-btn-outline" wire:click="resetFilters">Reset</button>
                <button type="button" class="rpt-btn rpt-btn-primary" wire:click="applyFilters">Apply Filters</button>
            </div>
        </aside>
    </div>
    </div>
    </template>

    <header class="rpt-hdr">
        <div>
            <div class="rpt-crumb">Document Control System / {{ $isMonitoring ? 'Monitoring' : 'Generate Report' }} / <span>{{ $pageTitle }}</span></div>
            <h1>{{ $pageTitle }}</h1>
        </div>
    </header>

    @if($category !== 'others')
        <nav class="rpt-subs visible" aria-label="Report types" wire:loading.class="is-busy">
            @if($category === 'opcr')
                <button class="rpt-sub {{ $sub === 'update_masterlist' ? 'active' : '' }}" type="button" wire:click="selectSub('update_masterlist')" wire:loading.attr="disabled" wire:target="selectSub">Updating of Masterlist</button>
                <button class="rpt-sub {{ $sub === 'issuance_internal' ? 'active' : '' }}" type="button" wire:click="selectSub('issuance_internal')" wire:loading.attr="disabled" wire:target="selectSub">Issuance of Internal</button>
                <button class="rpt-sub {{ $sub === 'control_internal_forms' ? 'active' : '' }}" type="button" wire:click="selectSub('control_internal_forms')" wire:loading.attr="disabled" wire:target="selectSub">Controlling of Internal Forms</button>
                <button class="rpt-sub {{ $sub === 'issuance_external' ? 'active' : '' }}" type="button" wire:click="selectSub('issuance_external')" wire:loading.attr="disabled" wire:target="selectSub">Issuance of External</button>
                <button class="rpt-sub {{ $sub === 'control_forms' ? 'active' : '' }}" type="button" wire:click="selectSub('control_forms')" wire:loading.attr="disabled" wire:target="selectSub">Controlling of Forms</button>
                <button class="rpt-sub {{ $sub === 'control_logbooks' ? 'active' : '' }}" type="button" wire:click="selectSub('control_logbooks')" wire:loading.attr="disabled" wire:target="selectSub">Controlling of Logbooks</button>
            @else
                <button class="rpt-sub {{ $sub === 'internal_docs' ? 'active' : '' }}" type="button" wire:click="selectSub('internal_docs')" wire:loading.attr="disabled" wire:target="selectSub">Internal</button>
                <button class="rpt-sub {{ $sub === 'internal_forms' ? 'active' : '' }}" type="button" wire:click="selectSub('internal_forms')" wire:loading.attr="disabled" wire:target="selectSub">Internal Forms</button>
                <button class="rpt-sub {{ $sub === 'external_docs' ? 'active' : '' }}" type="button" wire:click="selectSub('external_docs')" wire:loading.attr="disabled" wire:target="selectSub">External</button>
                <button class="rpt-sub {{ $sub === 'forms' ? 'active' : '' }}" type="button" wire:click="selectSub('forms')" wire:loading.attr="disabled" wire:target="selectSub">Forms</button>
                <button class="rpt-sub {{ $sub === 'logbooks' ? 'active' : '' }}" type="button" wire:click="selectSub('logbooks')" wire:loading.attr="disabled" wire:target="selectSub">Logbooks</button>
                @if($category === 'monitoring')
                    <button class="rpt-sub {{ $sub === 'drf' ? 'active' : '' }}" type="button" wire:click="selectSub('drf')" wire:loading.attr="disabled" wire:target="selectSub">DRF</button>
                    <button class="rpt-sub {{ $sub === 'dcn' ? 'active' : '' }}" type="button" wire:click="selectSub('dcn')" wire:loading.attr="disabled" wire:target="selectSub">DCN</button>
                @endif
            @endif
        </nav>
        @if($isMonitoring && $sub !== '' && $childTypes->isNotEmpty())
            <nav class="rpt-subs rpt-subs-secondary visible" aria-label="Document sub-types">
                <button class="rpt-sub {{ $subTypeIds !== [] && count($subTypeIds) === $childTypes->count() ? 'active' : '' }}" type="button" wire:click="selectSubType('all')" wire:loading.attr="disabled" wire:target="selectSubType">All</button>
                @foreach($childTypes as $child)
                    <button class="rpt-sub {{ $subTypeIds === [(string) $child->id] ? 'active' : '' }}" type="button" wire:click="selectSubType('{{ $child->id }}')" wire:loading.attr="disabled" wire:target="selectSubType">{{ $child->doc_type_name }}</button>
                @endforeach
            </nav>
        @elseif(! $isMonitoring && $sub !== '' && $childTypes->isNotEmpty())
            @php
                $selectedSubIds = array_map('strval', $subTypeIds ?? []);
                $allSubsActive = $selectedSubIds === [] || count($selectedSubIds) === $childTypes->count();
            @endphp
            <div class="rpt-outside-subtypes" aria-label="Document sub-types">
                <span class="rpt-outside-subtypes-label"><i class="fa-solid fa-tags" aria-hidden="true"></i> Sub-types</span>
                <div class="rpt-outside-subtypes-list">
                    <button
                        type="button"
                        class="rpt-sub-chip {{ $allSubsActive ? 'is-active' : '' }}"
                        wire:click="selectSubType('all')"
                        wire:loading.attr="disabled"
                        wire:target="selectSubType,toggleSubType"
                    >
                        <i class="fa-solid fa-check" aria-hidden="true"></i>
                        <span>All ({{ $childTypes->count() }})</span>
                    </button>
                    @foreach($childTypes as $child)
                        @php $isSubChecked = in_array((string) $child->id, $selectedSubIds, true); @endphp
                        <button
                            type="button"
                            class="rpt-sub-chip {{ $isSubChecked ? 'is-active' : '' }}"
                            wire:click="toggleSubType('{{ $child->id }}')"
                            wire:loading.attr="disabled"
                            wire:target="selectSubType,toggleSubType"
                        >
                            <i class="fa-solid {{ $isSubChecked ? 'fa-check' : 'fa-plus' }}" aria-hidden="true"></i>
                            <span>{{ $child->doc_type_name }}</span>
                        </button>
                    @endforeach
                </div>
            </div>
        @endif
    @elseif($childTypes->isNotEmpty())
        @php
            $selectedSubIds = array_map('strval', $subTypeIds ?? []);
            $allSubsActive = $selectedSubIds === [] || count($selectedSubIds) === $childTypes->count();
        @endphp
        <div class="rpt-outside-subtypes" aria-label="Document sub-types">
            <span class="rpt-outside-subtypes-label"><i class="fa-solid fa-tags" aria-hidden="true"></i> Sub-types</span>
            <div class="rpt-outside-subtypes-list">
                <button
                    type="button"
                    class="rpt-sub-chip {{ $allSubsActive ? 'is-active' : '' }}"
                    wire:click="selectSubType('all')"
                    wire:loading.attr="disabled"
                    wire:target="selectSubType,toggleSubType"
                >
                    <i class="fa-solid fa-check" aria-hidden="true"></i>
                    <span>All</span>
                </button>
                @foreach($childTypes as $child)
                    @php $isSubChecked = in_array((string) $child->id, $selectedSubIds, true); @endphp
                    <button
                        type="button"
                        class="rpt-sub-chip {{ $isSubChecked ? 'is-active' : '' }}"
                        wire:click="toggleSubType('{{ $child->id }}')"
                        wire:loading.attr="disabled"
                        wire:target="selectSubType,toggleSubType"
                    >
                        <i class="fa-solid {{ $isSubChecked ? 'fa-check' : 'fa-plus' }}" aria-hidden="true"></i>
                        <span>{{ $child->doc_type_name }}</span>
                    </button>
                @endforeach
            </div>
        </div>
    @endif

    @php
        $rptSkeletonTargets = 'selectSubType,toggleSubType,applyFilters,resetFilters,clearFilter,loadReport,selectAllSubTypes,clearSubTypes,formYear,toggleSortDir,goPreviewPage';
        if ($isMonitoring) {
            $parentMap = \App\Helpers\RegisterQueryHelper::parentTypeIdMap();
            $parentIdsWithChildren = \Illuminate\Support\Facades\DB::table('dcs_doc_types')
                ->whereNotNull('parent_id')
                ->distinct()
                ->pluck('parent_id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $directSubs = ['drf', 'dcn'];
            foreach (['internal_docs', 'internal_forms', 'external_docs', 'forms', 'logbooks'] as $subKey) {
                $pid = (int) ($parentMap[$subKey] ?? 0);
                if ($pid === 0 || ! in_array($pid, $parentIdsWithChildren, true)) {
                    $directSubs[] = $subKey;
                }
            }
            $rptSkeletonTargets = implode(',', array_map(fn ($s) => "selectSub('{$s}')", $directSubs)) . ',' . $rptSkeletonTargets;
        } else {
            $rptSkeletonTargets = 'selectSub,' . $rptSkeletonTargets;
        }
    @endphp
    <div
        class="rpt-body-slot"
        wire:loading.class="is-skeleton-loading"
        wire:target="{{ $rptSkeletonTargets }}"
    >
        <section class="rpt-results rpt-ghost-card" aria-hidden="true">
            <div class="rpt-results-head">
                <div class="rpt-results-meta" style="display:flex;align-items:center;gap:12px;">
                    <span class="rpt-ghost-bar" style="width:180px;height:18px;"></span>
                    <span class="rpt-ghost-bar" style="width:240px;height:12px;"></span>
                </div>
                <div class="rpt-results-actions">
                    <span class="rpt-ghost-bar is-btn" style="width:68px;"></span>
                    <span class="rpt-ghost-bar is-btn" style="width:76px;"></span>
                    <span class="rpt-ghost-bar is-btn" style="width:88px;"></span>
                </div>
            </div>
            @php
                $opcrWithTimes = true;
                $opcrColWidths12 = [
                    'no' => '3.5%',
                    'control_number' => '21%',
                    'doc_number' => '21%',
                    'doc_no' => '21%',
                    'date_received' => '7.5%',
                    'time_received' => '6%',
                    'date_registered' => '8%',
                    'time_registered' => '6%',
                    'date_released' => '8%',
                    'time_released' => '6%',
                    'days_diff' => '4.5%',
                    'rating_q' => '4.25%',
                    'rating_e' => '4.25%',
                    'rating_t' => '4.25%',
                    'rating_a' => '4.25%',
                    'remarks' => '26.5%',
                ];
                $opcrColWidths10 = [
                    'no' => '3.5%',
                    'control_number' => '24%',
                    'doc_number' => '24%',
                    'doc_no' => '24%',
                    'date_received' => '11%',
                    'date_released' => '11%',
                    'days_diff' => '5%',
                    'rating_q' => '4.5%',
                    'rating_e' => '4.5%',
                    'rating_t' => '4.5%',
                    'rating_a' => '4.5%',
                    'remarks' => '27.5%',
                ];
                $mlColWidths = [
                    'item_no' => '5.5%',
                    'no' => '5.5%',
                    'doc_no' => '14%',
                    'control_number' => '14%',
                    'rev_no' => '6%',
                    'doc_title' => '30%',
                    'effectivity_date' => '12%',
                    'originator' => '21%',
                    'source_unit' => '21%',
                    'pages' => '8%',
                ];
            @endphp
            <div class="rpt-ghost-table-wrap">
                <table class="rpt-table rpt-ghost-table">
                    @if($isOpcr)
                        @if($opcrWithTimes)
                            <colgroup>
                                <col style="width:3.5%;">
                                <col style="width:21%;">
                                <col style="width:7.5%;">
                                <col style="width:6%;">
                                <col style="width:8%;">
                                <col style="width:6%;">
                                <col style="width:4.5%;">
                                <col style="width:4.25%;">
                                <col style="width:4.25%;">
                                <col style="width:4.25%;">
                                <col style="width:4.25%;">
                                <col style="width:26.5%;">
                            </colgroup>
                            <thead>
                                <tr>
                                    <th rowspan="2"><span class="rpt-ghost-th" style="width:22px;"></span></th>
                                    <th rowspan="2"><span class="rpt-ghost-th" style="width:110px;"></span></th>
                                    <th colspan="2"><span class="rpt-ghost-th" style="width:64px;"></span></th>
                                    <th colspan="2"><span class="rpt-ghost-th" style="width:110px;"></span></th>
                                    <th rowspan="2"><span class="rpt-ghost-th" style="width:32px;"></span></th>
                                    <th colspan="4"><span class="rpt-ghost-th" style="width:58px;"></span></th>
                                    <th rowspan="2"><span class="rpt-ghost-th" style="width:72px;"></span></th>
                                </tr>
                                <tr>
                                    <th><span class="rpt-ghost-th is-sub" style="width:32px;"></span></th>
                                    <th><span class="rpt-ghost-th is-sub" style="width:28px;"></span></th>
                                    <th><span class="rpt-ghost-th is-sub" style="width:32px;"></span></th>
                                    <th><span class="rpt-ghost-th is-sub" style="width:28px;"></span></th>
                                    <th><span class="rpt-ghost-th is-sub" style="width:12px;"></span></th>
                                    <th><span class="rpt-ghost-th is-sub" style="width:12px;"></span></th>
                                    <th><span class="rpt-ghost-th is-sub" style="width:12px;"></span></th>
                                    <th><span class="rpt-ghost-th is-sub" style="width:12px;"></span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @for($rg = 0; $rg < 9; $rg++)
                                    <tr>
                                        <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:16px;"></span></td>
                                        <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:{{ $rg % 2 === 0 ? '68%' : '56%' }};"></span></td>
                                        <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:78%;"></span></td>
                                        <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:74%;"></span></td>
                                        <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:78%;"></span></td>
                                        <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:74%;"></span></td>
                                        <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:18px;"></span></td>
                                        <td style="text-align:center;"><span class="rpt-ghost-bar is-input"></span></td>
                                        <td style="text-align:center;"><span class="rpt-ghost-bar is-input"></span></td>
                                        <td style="text-align:center;"><span class="rpt-ghost-bar is-input"></span></td>
                                        <td style="text-align:center;"><span class="rpt-ghost-bar is-input"></span></td>
                                        <td><span class="rpt-ghost-bar is-remark"></span></td>
                                    </tr>
                                @endfor
                            </tbody>
                        @else
                            <colgroup>
                                <col style="width:3.5%;">
                                <col style="width:24%;">
                                <col style="width:11%;">
                                <col style="width:11%;">
                                <col style="width:5%;">
                                <col style="width:4.5%;">
                                <col style="width:4.5%;">
                                <col style="width:4.5%;">
                                <col style="width:4.5%;">
                                <col style="width:27.5%;">
                            </colgroup>
                            <thead>
                                <tr>
                                    <th rowspan="2"><span class="rpt-ghost-th" style="width:22px;"></span></th>
                                    <th rowspan="2"><span class="rpt-ghost-th" style="width:110px;"></span></th>
                                    <th rowspan="2"><span class="rpt-ghost-th" style="width:74px;"></span></th>
                                    <th rowspan="2"><span class="rpt-ghost-th" style="width:74px;"></span></th>
                                    <th rowspan="2"><span class="rpt-ghost-th" style="width:32px;"></span></th>
                                    <th colspan="4"><span class="rpt-ghost-th" style="width:58px;"></span></th>
                                    <th rowspan="2"><span class="rpt-ghost-th" style="width:72px;"></span></th>
                                </tr>
                                <tr>
                                    <th><span class="rpt-ghost-th is-sub" style="width:12px;"></span></th>
                                    <th><span class="rpt-ghost-th is-sub" style="width:12px;"></span></th>
                                    <th><span class="rpt-ghost-th is-sub" style="width:12px;"></span></th>
                                    <th><span class="rpt-ghost-th is-sub" style="width:12px;"></span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @for($rg = 0; $rg < 9; $rg++)
                                    <tr>
                                        <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:16px;"></span></td>
                                        <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:{{ $rg % 2 === 0 ? '68%' : '56%' }};"></span></td>
                                        <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:72%;"></span></td>
                                        <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:72%;"></span></td>
                                        <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:18px;"></span></td>
                                        <td style="text-align:center;"><span class="rpt-ghost-bar is-input"></span></td>
                                        <td style="text-align:center;"><span class="rpt-ghost-bar is-input"></span></td>
                                        <td style="text-align:center;"><span class="rpt-ghost-bar is-input"></span></td>
                                        <td style="text-align:center;"><span class="rpt-ghost-bar is-input"></span></td>
                                        <td><span class="rpt-ghost-bar is-remark"></span></td>
                                    </tr>
                                @endfor
                            </tbody>
                        @endif
                    @elseif($isMonitoring)
                        <colgroup>
                            <col style="width:3.5%;">
                            <col style="width:6.5%;">
                            <col style="width:7%;">
                            <col style="width:6%;">
                            <col style="width:7%;">
                            <col style="width:6%;">
                            <col style="width:6%;">
                            <col style="width:11%;">
                            <col style="width:14%;">
                            <col style="width:12%;">
                            <col style="width:21%;">
                        </colgroup>
                        <thead>
                            <tr>
                                <th rowspan="2"><span class="rpt-ghost-th" style="width:20px;"></span></th>
                                <th colspan="3"><span class="rpt-ghost-th" style="width:86px;"></span></th>
                                <th colspan="3"><span class="rpt-ghost-th" style="width:130px;"></span></th>
                                <th rowspan="2"><span class="rpt-ghost-th" style="width:52px;"></span></th>
                                <th rowspan="2"><span class="rpt-ghost-th" style="width:68px;"></span></th>
                                <th rowspan="2"><span class="rpt-ghost-th" style="width:94px;"></span></th>
                                <th rowspan="2"><span class="rpt-ghost-th" style="width:104px;"></span></th>
                            </tr>
                            <tr>
                                <th><span class="rpt-ghost-th is-sub" style="width:26px;"></span></th>
                                <th><span class="rpt-ghost-th is-sub" style="width:56px;"></span></th>
                                <th><span class="rpt-ghost-th is-sub" style="width:30px;"></span></th>
                                <th><span class="rpt-ghost-th is-sub" style="width:32px;"></span></th>
                                <th><span class="rpt-ghost-th is-sub" style="width:30px;"></span></th>
                                <th><span class="rpt-ghost-th is-sub" style="width:56px;"></span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @for($rg = 0; $rg < 9; $rg++)
                                <tr>
                                    <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:16px;"></span></td>
                                    <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:52px;"></span></td>
                                    <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:64px;"></span></td>
                                    <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:46px;"></span></td>
                                    <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:64px;"></span></td>
                                    <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:46px;"></span></td>
                                    <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:24px;"></span></td>
                                    <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:68%;"></span></td>
                                    <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:74%;"></span></td>
                                    <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:78%;"></span></td>
                                    <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:{{ $rg % 2 === 0 ? '80%' : '62%' }};"></span></td>
                                </tr>
                            @endfor
                        </tbody>
                    @else
                        <colgroup>
                            @if($category === 'masterlist')
                                <col style="width:3.5%;">
                            @endif
                            <col style="width:5.5%;">
                            <col style="width:14%;">
                            <col style="width:6%;">
                            <col style="width:30%;">
                            <col style="width:12%;">
                            <col style="width:21%;">
                            <col style="width:8%;">
                        </colgroup>
                        <thead>
                            <tr>
                                @if($category === 'masterlist')
                                    <th><span class="rpt-ghost-th" style="width:14px;"></span></th>
                                @endif
                                <th><span class="rpt-ghost-th" style="width:34px;"></span></th>
                                <th><span class="rpt-ghost-th" style="width:78px;"></span></th>
                                <th><span class="rpt-ghost-th" style="width:34px;"></span></th>
                                <th><span class="rpt-ghost-th" style="width:130px;"></span></th>
                                <th><span class="rpt-ghost-th" style="width:88px;"></span></th>
                                <th><span class="rpt-ghost-th" style="width:90px;"></span></th>
                                <th><span class="rpt-ghost-th" style="width:48px;"></span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @for($rg = 0; $rg < 9; $rg++)
                                <tr>
                                    @if($category === 'masterlist')
                                        <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:14px;height:14px;border-radius:3px;"></span></td>
                                    @endif
                                    <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:18px;"></span></td>
                                    <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:74%;"></span></td>
                                    <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:16px;"></span></td>
                                    <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:{{ $rg % 2 === 0 ? '72%' : '54%' }};"></span></td>
                                    <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:72%;"></span></td>
                                    <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:{{ $rg % 3 === 0 ? '68%' : '56%' }};"></span></td>
                                    <td style="text-align:center;"><span class="rpt-ghost-bar" style="width:24px;"></span></td>
                                </tr>
                            @endfor
                        </tbody>
                    @endif
                </table>
            </div>
        </section>
    @if($awaitingSubType)
        <div class="rpt-state rpt-state-pick">
            <div class="rpt-state-icon"><i class="fa-solid fa-layer-group"></i></div>
            <h4>Select a sub-type</h4>
            <p>Choose a document sub-type above to open the monitoring table.</p>
        </div>
    @elseif($isOthers && !empty($customReportCatalog))
        @include('pages.dcs.partials.custom-report-inline', ['customReportCatalog' => $customReportCatalog])
    @elseif($sub !== '')
        <section class="rpt-results">
            <div class="rpt-results-head">
                <div class="rpt-results-meta">
                    <h3>{{ $result['title'] ?? 'Report Preview' }}</h3>
                    <span class="rpt-results-count">
                        {{ $result['total_rows'] ?? 0 }} records
                        @if($isMonitoring && $formYear !== '')
                            · {{ $formYear }}
                        @endif
                        · {{ $periodWindow['label'] }}
                        · {{ match(true) {
                            $sub === 'drf' => 'DRF date',
                            $sub === 'dcn' => 'DCN date',
                            $sortBy === 'office' => 'Office (Grouped)',
                            $sortBy === 'doc_no' => 'Doc. No.',
                            $sortBy === 'doc_title' => 'Title',
                            $sortBy === 'originator' => 'Originator',
                            $sortBy === 'rev_no' => 'Rev. No.',
                            $sortBy === 'registered' => 'Date registered',
                            default => 'Effectivity date',
                        } }} {{ $sortDir === 'desc' ? '↓' : '↑' }}
                    </span>
                </div>
                <div class="rpt-results-actions">
                    <button type="button" class="rpt-btn rpt-btn-outline" wire:click="toggleSortDir" wire:loading.attr="disabled" wire:target="toggleSortDir" title="{{ $sortDir === 'asc' ? 'Ascending' : 'Descending' }}">
                        <i class="fa-solid {{ $sortDir === 'asc' ? 'fa-arrow-up-wide-short' : 'fa-arrow-down-wide-short' }}" wire:loading.remove wire:target="toggleSortDir"></i>
                        <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="toggleSortDir"></i>
                        {{ $sortDir === 'asc' ? 'Asc' : 'Desc' }}
                    </button>
                    @if($isOthers)
                        <button type="button" class="rpt-btn rpt-btn-primary" @click="$dispatch('open-db-custom-report')" title="Choose columns and generate a PDF or Excel report">
                            <i class="fa-solid fa-file-export"></i> Custom Report
                        </button>
                    @endif
                    <button type="button" class="rpt-btn rpt-btn-outline {{ $activeFilterCount > 0 ? 'has-active-filters' : '' }}" wire:click="openFilters" x-on:click.prevent="$wire.openFilters()">
                        <i class="fa-solid fa-sliders"></i> Filter
                        @if($activeFilterCount > 0)
                            <span class="rpt-filter-count-badge">{{ $activeFilterCount }}</span>
                        @endif
                    </button>
                    <div class="rpt-export-wrap" :class="{ open: open }" x-data="{ open: false }" @click.outside="open = false">
                        <button class="rpt-btn rpt-btn-outline" type="button" @click="open = !open">
                            <i class="fa-solid fa-download"></i> Export
                            <i class="fa-solid fa-chevron-down rpt-chevron"></i>
                        </button>
                        <div class="rpt-export-menu" :class="{ open: open }">
                            <a class="rpt-export-item" data-format="pdf" href="{{ $this->exportUrl('pdf') }}" target="_blank" rel="noopener">
                                <i class="fa-solid fa-file-pdf"></i>
                                <span>Download as PDF</span>
                            </a>
                            @if($isMonitoring)
                                <button type="button" class="rpt-export-item" data-format="xlsx" wire:click="openExcelExport">
                                    <i class="fa-solid fa-file-excel"></i>
                                    <span>Download as Excel</span>
                                </button>
                            @elseif($isOpcr || $isOthers)
                                <a class="rpt-export-item" data-format="csv" href="{{ $this->exportUrl('csv') }}">
                                    <i class="fa-solid fa-file-csv"></i>
                                    <span>Download as CSV</span>
                                </a>
                            @else
                                <a class="rpt-export-item" data-format="csv" href="{{ $this->exportUrl('csv') }}">
                                    <i class="fa-solid fa-file-csv"></i>
                                    <span>Download as CSV</span>
                                </a>
                                <div class="rpt-export-sep"></div>
                                <a class="rpt-export-item" data-format="print" href="{{ $this->exportUrl('print') }}" target="_blank" rel="noopener">
                                    <i class="fa-solid fa-print"></i>
                                    <span>Print Report</span>
                                </a>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <div class="rpt-preview-shell {{ ($isOpcr || $isMonitoring || $isOthers || $category === 'masterlist') ? 'rpt-preview-shell--table' : 'rpt-preview-shell--frame' }}">
                @php
                    $preview = $this->slicePreviewRows($this->reportRows());
                @endphp
                @if($error)
                    <div class="rpt-state">
                        <div class="rpt-state-icon state-error"><i class="fa-solid fa-circle-exclamation"></i></div>
                        <h4>Error</h4>
                        <p>{{ $error }}</p>
                    </div>
                @elseif($isOpcr)
                    @php
                        $cols = $result['columns'] ?? [];
                        $rows = $preview['rows'];
                        $groups = $result['group_headers'] ?? [];
                        $keys = array_keys($cols);
                        $splitKeys = \App\Helpers\ReportHelper::reportSplitKeys($keys);
                        $withSplit = static function (string $key, string $class = '') use ($splitKeys): string {
                            return trim($class.(in_array($key, $splitKeys, true) ? ' rpt-split' : ''));
                        };
                        $opcrColClass = static function (string $key): string {
                            $dateKeys = ['date_received', 'date_registered', 'date_released'];
                            $timeKeys = ['time_received', 'time_registered', 'time_released'];
                            $controlKeys = ['control_number', 'doc_number', 'doc_no'];
                            if (in_array($key, $dateKeys, true)) {
                                return 'mon-col-date';
                            }
                            if (in_array($key, $timeKeys, true)) {
                                return 'mon-col-time';
                            }
                            if (in_array($key, $controlKeys, true)) {
                                return 'rpt-doc-no mon-col-control';
                            }
                            if (in_array($key, ['rating_q', 'rating_e', 'rating_t', 'rating_a'], true)) {
                                return 'opcr-rating-th';
                            }

                            return '';
                        };
                    @endphp
                    <div class="rpt-table-scroll">
                            @php
                                $activeOpcrWidths = count($keys) >= 12 ? $opcrColWidths12 : $opcrColWidths10;
                            @endphp
                            <table class="rpt-table rpt-opcr-table">
                                <colgroup>
                                    @foreach($keys as $key)
                                        <col @if(isset($activeOpcrWidths[$key])) style="width:{{ $activeOpcrWidths[$key] }};" @endif>
                                    @endforeach
                                </colgroup>
                                <thead>
                                    @php
                                        $hasGroups = collect($groups)->contains(fn ($g) => $g !== null && $g !== '');
                                    @endphp
                                    @if($hasGroups)
                                        <tr>
                                            @php $i = 0; @endphp
                                            @while($i < count($keys))
                                                @php
                                                    $key = $keys[$i];
                                                    $group = $groups[$key] ?? null;
                                                @endphp
                                                @if($group === null || $group === '')
                                                    <th rowspan="2" class="{{ $withSplit($key, $opcrColClass($key)) }}">{{ $cols[$key] }}</th>
                                                    @php $i++; @endphp
                                                @else
                                                    @php
                                                        $span = 1;
                                                        while ($i + $span < count($keys) && ($groups[$keys[$i + $span]] ?? null) === $group) {
                                                            $span++;
                                                        }
                                                        $groupClass = in_array($keys[$i + $span - 1], $splitKeys, true) ? 'rpt-split' : '';
                                                    @endphp
                                                    <th colspan="{{ $span }}" class="{{ $groupClass }}">{{ $group }}</th>
                                                    @php $i += $span; @endphp
                                                @endif
                                            @endwhile
                                        </tr>
                                        <tr>
                                            @foreach($keys as $key)
                                                @if(($groups[$key] ?? null) !== null && ($groups[$key] ?? null) !== '')
                                                    <th class="{{ $withSplit($key, $opcrColClass($key)) }}">{{ $cols[$key] }}</th>
                                                @endif
                                            @endforeach
                                        </tr>
                                    @else
                                        <tr>
                                            @foreach($keys as $key)
                                                <th class="{{ $withSplit($key, $opcrColClass($key)) }}">{{ $cols[$key] }}</th>
                                            @endforeach
                                        </tr>
                                    @endif
                                </thead>
                                <tbody>
                                    @forelse($rows as $row)
                                        <tr>
                                            @foreach($keys as $key)
                                                @if(in_array($key, ['rating_q', 'rating_e', 'rating_t', 'rating_a'], true))
                                                    <td class="opcr-rating-td {{ $withSplit($key) }}">
                                                        <input type="number" class="opcr-rating-input" min="1" max="5" step="1" inputmode="numeric"
                                                            wire:key="opcr-{{ (int) $row['request_id'] }}-{{ $key }}"
                                                            value="{{ $row[$key] !== null && $row[$key] !== '' ? (int) $row[$key] : '' }}"
                                                            x-on:change="$wire.saveRatingField({{ (int) $row['request_id'] }}, '{{ $key }}', $event.target.value)"
                                                            x-on:blur="$wire.saveRatingField({{ (int) $row['request_id'] }}, '{{ $key }}', $event.target.value)">
                                                    </td>
                                                @elseif($key === 'days_diff')
                                                    @php
                                                        $dType = (string) ($row['days_type'] ?? '');
                                                        $dVal = $row[$key] ?? null;
                                                        $dClass = match ($dType) {
                                                            'advanced' => 'opcr-days-advanced',
                                                            'delayed' => 'opcr-days-delayed',
                                                            default => 'opcr-days-zero',
                                                        };
                                                        $dTitle = $dVal === null ? '' : match ($dType) {
                                                            'advanced' => abs((int) $dVal) . ' day(s) ahead of deadline',
                                                            'delayed' => abs((int) $dVal) . ' day(s) past deadline',
                                                            'on_time' => 'On time',
                                                            'elapsed' => abs((int) $dVal) . ' day(s) elapsed (no deadline set)',
                                                            default => '',
                                                        };
                                                    @endphp
                                                    <td class="opcr-days-td {{ $withSplit($key) }} {{ $dClass }}" @if($dTitle !== '') title="{{ $dTitle }}" @endif>
                                                        {{ $dVal === null ? '—' : abs((int) $dVal) }}
                                                    </td>
                                                @elseif($key === 'remarks')
                                                    <td class="opcr-remarks-td {{ $withSplit($key) }}">
                                                        <input type="text" class="opcr-remarks-input" placeholder="Enter remarks"
                                                            wire:key="opcr-{{ (int) $row['request_id'] }}-remarks"
                                                            value="{{ $row['remarks_override'] ?? ($row[$key] ?? '') }}"
                                                            x-on:change="$wire.saveRatingField({{ (int) $row['request_id'] }}, 'remarks', $event.target.value)"
                                                            x-on:blur="$wire.saveRatingField({{ (int) $row['request_id'] }}, 'remarks', $event.target.value)">
                                                    </td>
                                                @elseif(in_array($key, ['item_no', 'no'], true))
                                                    <td class="{{ $withSplit($key) }}">{{ ($row[$key] ?? '') !== '' && ($row[$key] ?? null) !== null ? $row[$key] : '' }}</td>
                                                @elseif(in_array($key, ['doc_no', 'control_number', 'doc_number', 'drf_no', 'dcn_no'], true))
                                                    <td class="{{ $withSplit($key, $opcrColClass($key)) }}"><strong>{{ ($row[$key] ?? '') !== '' && ($row[$key] ?? null) !== null ? $row[$key] : '' }}</strong></td>
                                                @elseif($key === 'originator')
                                                    <td class="rpt-originator {{ $withSplit($key, $opcrColClass($key)) }}"><x-dcs.originator-lines :name="$row[$key] ?? ''" /></td>
                                                @else
                                                    <td class="{{ $withSplit($key, $opcrColClass($key)) }}">{{ $row[$key] ?: '—' }}</td>
                                                @endif
                                            @endforeach
                                        </tr>
                                    @empty
                                        <tr><td colspan="{{ max(count($keys), 1) }}"><div class="rpt-state"><h4>No records found</h4></div></td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                    </div>
                @elseif($isMonitoring || $isOthers)
                    @php
                        $cols = $result['columns'] ?? [];
                        $rows = $preview['rows'];
                        $groups = $result['group_headers'] ?? [];
                        $keys = array_keys($cols);
                        $splitKeys = \App\Helpers\ReportHelper::reportSplitKeys($keys);
                        $withSplit = static function (string $key, string $class = '') use ($splitKeys): string {
                            return trim($class.(in_array($key, $splitKeys, true) ? ' rpt-split' : ''));
                        };
                        $monColClass = static function (string $key): string {
                            $dateKeys = ['date_received', 'date_registered', 'effectivity_date', 'deadline', 'date_released', 'ml_reg_date'];
                            $timeKeys = ['time_received', 'time_registered', 'time_released', 'ml_reg_time'];
                            $controlKeys = ['control_number', 'doc_number', 'doc_no', 'drf_no', 'dcn_no'];
                            $subjectKeys = ['subject_matter', 'description'];
                            if (in_array($key, $dateKeys, true)) {
                                return 'mon-col-date';
                            }
                            if (in_array($key, $timeKeys, true)) {
                                return 'mon-col-time';
                            }
                            if ($key === 'source') {
                                return 'mon-col-source';
                            }
                            if ($key === 'in_charge') {
                                return 'mon-col-incharge';
                            }
                            if (in_array($key, $controlKeys, true)) {
                                return 'rpt-doc-no mon-col-control';
                            }
                            if (in_array($key, $subjectKeys, true)) {
                                return 'mon-col-subject';
                            }

                            return '';
                        };
                    @endphp
                    <div class="rpt-table-scroll">
                        <table class="rpt-table">
                            <thead>
                                @php
                                    $hasGroups = collect($groups)->contains(fn ($g) => $g !== null && $g !== '');
                                @endphp
                                @if($hasGroups)
                                    <tr>
                                        @php $i = 0; @endphp
                                        @while($i < count($keys))
                                            @php
                                                $key = $keys[$i];
                                                $group = $groups[$key] ?? null;
                                            @endphp
                                            @if($group === null || $group === '')
                                                <th rowspan="2" class="{{ $withSplit($key, $monColClass($key)) }}">{!! $cols[$key] !!}</th>
                                                @php $i++; @endphp
                                            @else
                                                @php
                                                    $span = 1;
                                                    while ($i + $span < count($keys) && ($groups[$keys[$i + $span]] ?? null) === $group) {
                                                        $span++;
                                                    }
                                                    $groupClass = in_array($keys[$i + $span - 1], $splitKeys, true) ? 'rpt-split' : '';
                                                @endphp
                                                <th colspan="{{ $span }}" class="{{ $groupClass }}">{!! $group !!}</th>
                                                @php $i += $span; @endphp
                                            @endif
                                        @endwhile
                                    </tr>
                                    <tr>
                                        @foreach($keys as $key)
                                            @if(($groups[$key] ?? null) !== null && ($groups[$key] ?? null) !== '')
                                                <th class="{{ $withSplit($key, $monColClass($key)) }}">{!! $cols[$key] !!}</th>
                                            @endif
                                        @endforeach
                                    </tr>
                                @else
                                    <tr>
                                        @foreach($keys as $key)
                                            <th class="{{ $withSplit($key, $monColClass($key)) }}">{!! $cols[$key] !!}</th>
                                        @endforeach
                                    </tr>
                                @endif
                            </thead>
                            <tbody>
                                @forelse($rows as $row)
                                    <tr>
                                        @foreach($keys as $key)
                                            @if($key === 'pdf_path')
                                                <td class="{{ $withSplit($key) }}">
                                                    @if(!empty($row[$key]))
                                                        <a href="{{ $row[$key] }}" target="_blank" rel="noopener">View</a>
                                                    @else
                                                        —
                                                    @endif
                                                </td>
                                            @elseif(in_array($key, ['item_no', 'no'], true))
                                                <td class="{{ $withSplit($key) }}">{{ ($row[$key] ?? '') !== '' && ($row[$key] ?? null) !== null ? $row[$key] : '' }}</td>
                                            @elseif(in_array($key, ['doc_no', 'control_number', 'doc_number', 'drf_no', 'dcn_no'], true))
                                                <td class="{{ $withSplit($key, $monColClass($key)) }}"><strong>{{ ($row[$key] ?? '') !== '' && ($row[$key] ?? null) !== null ? $row[$key] : '' }}</strong></td>
                                            @elseif($key === 'originator')
                                                <td class="rpt-originator {{ $withSplit($key, $monColClass($key)) }}"><x-dcs.originator-lines :name="$row[$key] ?? ''" /></td>
                                            @elseif($key === 'forwarded_drr')
                                                <td class="mon-drr-td {{ $withSplit($key) }}">
                                                    <input type="checkbox" class="mon-drr-check"
                                                        @checked(!empty($row['forwarded_drr']))
                                                        @if(!empty($row['request_id']))
                                                            wire:key="mon-drr-{{ (int) $row['request_id'] }}"
                                                            x-on:change="$wire.saveMonitoringForwardedDrr({{ (int) $row['request_id'] }}, $event.target.checked)"
                                                        @endif>
                                                </td>
                                            @elseif($key === 'remarks')
                                                <td class="mon-remarks-td {{ $withSplit($key) }}">
                                                    <textarea
                                                        class="mon-remarks-input"
                                                        rows="2"
                                                        placeholder="Enter remarks"
                                                        wire:key="mon-remark-{{ (int) ($row['request_id'] ?? 0) }}"
                                                        @if(!empty($row['request_id']))
                                                            x-data
                                                            x-init="$nextTick(() => { $el.style.height = 'auto'; $el.style.height = $el.scrollHeight + 'px' })"
                                                            x-on:input="$el.style.height = 'auto'; $el.style.height = $el.scrollHeight + 'px'"
                                                            x-on:blur="$wire.saveMonitoringRemark({{ (int) $row['request_id'] }}, $event.target.value)"
                                                        @endif
                                                    >{{ $row['remarks'] ?? '' }}</textarea>
                                                </td>
                                            @else
                                                <td class="{{ $withSplit($key, $monColClass($key)) }}">{{ $row[$key] ?: '—' }}</td>
                                            @endif
                                        @endforeach
                                    </tr>
                                @empty
                                    <tr><td colspan="{{ max(count($keys), 1) }}"><div class="rpt-state"><h4>No records found</h4></div></td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                @else
                    @php
                        $cols = collect($result['columns'] ?? [])->except(['pdf_path'])->all();
                        $rows = \App\Helpers\ReportHelper::withOriginatorRowspans($preview['rows'])->all();
                        $keys = array_keys($cols);
                        $previewKey = 'preview-'.$category.'-'.$sub.'-'.$period.'-'.$asOf.'-'.$dateFrom.'-'.$dateTo.'-'.$sortBy.'-'.$sortDir.'-'.md5(json_encode([$originator, $sourceUnit, $revisionStatus, $revNo, $subTypeIds, $monitoringDocType, $monitoringSubTypeIds]));
                    @endphp
                    @php
                        $mlIdsOnPage = $allMlIds;
                        $allMlSelected = $mlIdsOnPage !== [] && count(array_intersect($mlIdsOnPage, array_map('strval', $selectedMlIds))) === count($mlIdsOnPage);
                    @endphp
                    @if($selectedMlIds !== [])
                        <p class="rpt-select-note">
                            {{ count($selectedMlIds) }} selected. Preview, print, PDF, and CSV use only these rows.
                        </p>
                    @endif
                    <div class="rpt-table-scroll">
                        <table class="rpt-table rpt-ml-table">
                            <colgroup>
                                <col style="width:3.5%;">
                                @foreach($keys as $key)
                                    <col @if(isset($mlColWidths[$key])) style="width:{{ $mlColWidths[$key] }};" @endif>
                                @endforeach
                            </colgroup>
                            <thead>
                                <tr>
                                    <th class="rpt-select-col">
                                        <input type="checkbox" aria-label="Select all documents" @checked($allMlSelected) wire:click="toggleMasterlistSelection(@js($mlIdsOnPage))">
                                    </th>
                                    @foreach($keys as $key)
                                        <th>{!! $cols[$key] !!}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($rows as $row)
                                    <tr>
                                        <td class="rpt-select-col">
                                            @if(!empty($row['ml_id']))
                                                <input type="checkbox" aria-label="Include {{ $row['doc_no'] ?? 'document' }}" value="{{ $row['ml_id'] }}" wire:model.live="selectedMlIds">
                                            @endif
                                        </td>
                                        @foreach($keys as $key)
                                            @if($key === 'originator')
                                                @if(empty($row['originator_skip']))
                                                    @php $origSpan = max(1, (int) ($row['originator_rowspan'] ?? 1)); @endphp
                                                    <td class="rpt-originator rpt-originator-span" @if($origSpan > 1) rowspan="{{ $origSpan }}" @endif>
                                                        <x-dcs.originator-lines :name="$row[$key] ?? ''" />
                                                    </td>
                                                @endif
                                            @elseif($key === 'doc_title')
                                                @php
                                                    $mlTitleCell = ($row[$key] ?? '') !== '' && ($row[$key] ?? null) !== null ? $row[$key] : '—';
                                                    $mlNoteRaw = trim((string) ($row['masterlist_note'] ?? ''));
                                                    $mlNoteFormatted = $mlNoteRaw !== ''
                                                        ? ((str_starts_with($mlNoteRaw, '(') && str_ends_with($mlNoteRaw, ')')) ? $mlNoteRaw : '(' . $mlNoteRaw . ')')
                                                        : '';
                                                @endphp
                                                <td class="rpt-ml-center">{{ $mlTitleCell }}@if($mlNoteFormatted !== '') <span style="color:#dc2626;font-size:9pt;font-weight:400;">{{ $mlNoteFormatted }}</span>@endif</td>
                                            @else
                                                <td class="{{ in_array($key, ['doc_no', 'rev_no', 'doc_title', 'effectivity_date'], true) ? 'rpt-ml-center' : '' }}">{{ ($row[$key] ?? '') !== '' && ($row[$key] ?? null) !== null ? $row[$key] : '—' }}</td>
                                            @endif
                                        @endforeach
                                    </tr>
                                @empty
                                    <tr><td colspan="{{ max(count($keys), 1) + 1 }}"><div class="rpt-state"><h4>No records found</h4></div></td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                    <div
                        class="rpt-print-preview"
                        x-data="{
                            open: false,
                            loading: true,
                            fitFrame() {
                                const frame = this.$refs.previewFrame;
                                if (!frame) return;
                                try {
                                    const doc = frame.contentDocument;
                                    if (!doc) return;
                                    const h = Math.max(
                                        doc.documentElement.scrollHeight,
                                        doc.body ? doc.body.scrollHeight : 0
                                    );
                                    frame.style.height = Math.max(h, 640) + 'px';
                                } catch (e) {}
                            }
                        }"
                    >
                        @php $rptHoursLocked = \App\Services\DcsWorkingHoursService::isRestrictedNow(); @endphp
                        <button type="button" class="rpt-btn rpt-btn-outline" style="margin: 16px 0 16px 16px;" @click="{{ $rptHoursLocked ? "window.dispatchEvent(new CustomEvent('dcs-working-hours-blocked'))" : 'open = true; loading = true' }}">
                            <i class="fa-solid fa-print"></i>
                            <span>Show print preview</span>
                        </button>
                        <template x-teleport="body">
                            <div class="rpt-preview-modal" x-show="open" x-cloak @keydown.escape.window="open = false">
                                <div class="rpt-preview-modal-backdrop" @click="open = false"></div>
                                <div class="rpt-preview-dialog" role="dialog" aria-modal="true" aria-label="Print preview">
                                    <div class="rpt-preview-dialog-head">
                                        <h3>Print preview</h3>
                                        <button type="button" class="rpt-preview-dialog-close" @click="open = false" aria-label="Close preview">&times;</button>
                                    </div>
                                    <div class="rpt-preview-frame-wrap" wire:key="{{ $previewKey }}">
                                        <div class="rpt-preview-loading" x-show="loading" x-cloak>
                                            <div class="rpt-loading-card">
                                                <div class="rpt-loading-spinner" aria-hidden="true"></div>
                                                <h4>Loading print preview</h4>
                                                <p>Preparing the page as it will look when printed.</p>
                                            </div>
                                        </div>
                                        <iframe
                                            class="rpt-preview-frame"
                                            title="Print preview"
                                            :src="open ? @js($this->previewUrl()) : ''"
                                            x-ref="previewFrame"
                                            :class="{ 'is-loading': loading }"
                                            @load="loading = false; fitFrame()"
                                        ></iframe>
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                @endif
                @if(empty($error) && ($preview['total'] ?? 0) > 0)
                    @php
                        $pg = (int) ($preview['page'] ?? 1);
                        $pgLast = max(1, (int) ($preview['last'] ?? 1));
                        $pgFrom = (int) ($preview['from'] ?? 0);
                        $pgTo = $pgFrom + max(0, count($preview['rows'] ?? []) - 1);
                        $pgTotal = (int) ($preview['total'] ?? 0);
                        $pgWindow = [];
                        $start = max(1, $pg - 2);
                        $end = min($pgLast, $start + 4);
                        $start = max(1, $end - 4);
                        for ($p = $start; $p <= $end; $p++) {
                            $pgWindow[] = $p;
                        }
                    @endphp
                    <div class="rpt-preview-pager" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;padding:12px 16px;border-top:1px solid #e2e8f0;">
                        <span style="font-size:13px;color:#475569;margin-right:auto;">Showing {{ $pgFrom }}–{{ $pgTo }} of {{ $pgTotal }}. Download and print still include every row.</span>
                        @if($pgLast > 1)
                            <div style="display:flex;align-items:center;gap:6px;flex-wrap:wrap;">
                                <button type="button" class="rpt-btn rpt-btn-outline" wire:click="goPreviewPage({{ max(1, $pg - 1) }})" @disabled($pg <= 1)>Previous</button>
                                @foreach($pgWindow as $p)
                                    <button type="button" class="rpt-btn {{ $p === $pg ? '' : 'rpt-btn-outline' }}" wire:click="goPreviewPage({{ $p }})" @disabled($p === $pg)>{{ $p }}</button>
                                @endforeach
                                <button type="button" class="rpt-btn rpt-btn-outline" wire:click="goPreviewPage({{ min($pgLast, $pg + 1) }})" @disabled($pg >= $pgLast)>Next</button>
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        </section>
    @elseif($category !== 'others')
        <div class="rpt-state rpt-state-pick">
            <div class="rpt-state-icon"><i class="fa-solid fa-file-lines"></i></div>
            <h4>Select a document type</h4>
            <p>{{ $isMonitoring ? 'Choose Internal, External, Forms, DRF, or DCN. If the type has sub-types, pick one next. Export Excel after choosing columns.' : ($isOpcr ? 'Choose a target type above to open the table.' : 'Choose Internal, External, Forms, or another type above to preview and print the report.') }}</p>
        </div>
    @endif
    </div>
</main>

@push('scripts')
<script>
(function () {
    /**
     * Pins report subhead.
     */
    function pinReportSubhead() {
        document.querySelectorAll('.rpt-table').forEach(function (table) {
            var row = table.querySelector('thead tr:first-child');
            var sub = table.querySelector('thead tr:nth-child(2)');
            if (!row || !sub) {
                table.style.removeProperty('--rpt-head-row1');
                return;
            }
            // Rowspan cells stretch across both header rows, so their height is the whole header.
            // Measure the gap after clearing the sticky offset, then pull the sub-header up to close it.
            var subCell = sub.querySelector('th');
            var band = null;
            var cells = row.querySelectorAll('th');
            for (var i = 0; i < cells.length; i++) {
                if (parseInt(cells[i].getAttribute('rowspan') || '1', 10) > 1) continue;
                band = cells[i];
                break;
            }
            if (!subCell || !band) {
                table.style.removeProperty('--rpt-head-row1');
                return;
            }
            // Clear any previous offset first. A sticky top that is too large
            // pushes this row down, and measuring that pushed row repeats the gap.
            table.style.setProperty('--rpt-head-row1', '0px');
            var natural = sub.offsetTop - row.offsetTop;
            if (!(natural > 0)) natural = band.offsetHeight || 0;
            var top = Math.max(0, Math.round(natural));
            table.style.setProperty('--rpt-head-row1', top + 'px');
            var gap = subCell.getBoundingClientRect().top - band.getBoundingClientRect().bottom;
            if (gap > 0.5) {
                table.style.setProperty('--rpt-head-row1', Math.max(0, Math.round(top - gap)) + 'px');
            }
        });
    }

    pinReportSubhead();
    window.addEventListener('resize', pinReportSubhead);

    var root = document.querySelector('.rpt-page');
    if (root && window.MutationObserver) {
        new MutationObserver(function () { pinReportSubhead(); }).observe(root, { childList: true, subtree: true });
    }
})();
</script>
@endpush
