{{--
  DCS PAGE: Review / compare
  FILE: resources/views/pages/dcs/review/index.blade.php
  DEBUG: RegisterQueryHelper::reviewList/reviewCompare; review-pdf.js
--}}
<?php

/**
 * DCS file: Review queue for scans and registrations before they are fully controlled.
 */

use App\Helpers\RegisterQueryHelper;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
    public bool $ready = false;

    #[Url]
    public string $search = '';

    #[Url]
    public string $docTypeId = 'all';

    public int $page = 1;

    public int $perPage = 15;

    public string $selectedDocNo = '';

    public string $leftId = '';

    public string $rightId = '';

    public string $pairSelection = '';

    public string $tab = 'masterlist';

    public function loadReviewList(): void
    {
        $this->ready = true;
    }

    /**
     * Supplies view data, query collections, and metrics to the Blade template.
     * @return array
     */
    public function with(): array
    {
        if (! $this->ready && $this->selectedDocNo === '') {
            return [
                'docTypes' => RegisterQueryHelper::parentDocTypes(),
                'list' => [
                    'rows' => [],
                    'total' => 0,
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => $this->pageSize(),
                    'filtered' => false,
                ],
                'compare' => [],
                'pair' => null,
                'activeTab' => $this->tab,
                'pairOptions' => [],
            ];
        }

        $pdfCompareEnabled = \App\Services\DcsGovernanceService::isPdfCompareEnabled();

        $compare = ($this->selectedDocNo !== '' && $pdfCompareEnabled)
            ? RegisterQueryHelper::reviewCompare(
                $this->selectedDocNo,
                $this->leftId !== '' ? (int) $this->leftId : null,
                $this->rightId !== '' ? (int) $this->rightId : null
            )
            : [
                'docNo' => $this->selectedDocNo,
                'docTitle' => '',
                'options' => [],
                'pair_options' => [],
                'prior_options' => [],
                'left_id' => null,
                'right_id' => null,
                'latest_id' => null,
                'latest_revise_no' => null,
                'tabs' => [],
                'pairs' => [],
                'can_compare' => false,
                'can_view' => false,
                'error' => ($this->selectedDocNo !== '' && ! $pdfCompareEnabled)
                    ? 'Side-by-Side PDF Comparison is currently disabled by Admin Console policy.'
                    : null,
                'left_label' => 'Older revision',
                'right_label' => 'Newer revision',
            ];

        if (($compare['right_id'] ?? null) && (string) $compare['right_id'] !== $this->rightId) {
            $this->rightId = (string) $compare['right_id'];
        }
        if (($compare['left_id'] ?? null) && (string) $compare['left_id'] !== $this->leftId) {
            $this->leftId = (string) $compare['left_id'];
        }
        if ($this->pairSelection !== 'custom') {
            $this->pairSelection = !empty($compare['is_consecutive_pair'])
                ? (string) ($compare['pair_key'] ?? ($this->leftId . ':' . $this->rightId))
                : 'custom';
        }

        $tabKeys = array_column($compare['tabs'], 'key');
        $activeTab = in_array($this->tab, $tabKeys, true) ? $this->tab : ($tabKeys[0] ?? $this->tab);
        $pair = $compare['pairs'][$activeTab] ?? null;
        $isViewingDoc = $this->selectedDocNo !== '';

        return [
            'docTypes' => $isViewingDoc ? [] : RegisterQueryHelper::parentDocTypes(),
            'list' => $isViewingDoc
                ? [
                    'rows' => [],
                    'total' => 0,
                    'current_page' => 1,
                    'last_page' => 1,
                    'per_page' => $this->pageSize(),
                    'filtered' => false,
                ]
                : RegisterQueryHelper::reviewList($this->search, $this->docTypeId, $this->page, $this->pageSize()),
            'compare' => $compare,
            'pair' => $pair,
            'activeTab' => $activeTab,
            'pairOptions' => $compare['pair_options'] ?? [],
        ];
    }

    /**
     * Lifecycle hook executed after updating the search property.
     * @return void
     */
    public function updatedSearch(): void
    {
        $this->page = 1;
    }

    /**
     * Lifecycle hook executed after updating the doc type id property.
     * @return void
     */
    public function updatedDocTypeId(): void
    {
        $this->page = 1;
    }

    /**
     * Lifecycle hook executed after updating the per page property.
     * @return void
     */
    public function updatedPerPage(): void
    {
        $this->page = 1;
    }

    /**
     * Resets filters and clears active selections.
     * @return void
     */
    public function clearFilters(): void
    {
        $this->search = '';
        $this->docTypeId = 'all';
        $this->page = 1;
    }

    /**
     * Gos to page.
     *
     * @param int $page
     *
     * @return void
     */
    public function goToPage(int $page): void
    {
        $this->page = max(1, $page);
    }

    /**
     * Selects document and populates the details panel.
     *
     * @param string $docNo
     *
     * @return void
     */
    public function selectDocument(string $docNo): void
    {
        if (\App\Services\DcsWorkingHoursService::isRestrictedNow()) {
            $this->dispatch('dcs-working-hours-blocked');
            return;
        }
        $docNo = trim($docNo);
        if ($docNo === '' || strcasecmp($docNo, 'N/A') === 0) {
            $this->selectedDocNo = '';
            $this->leftId = '';
            $this->rightId = '';

            return;
        }

        $this->selectedDocNo = $docNo;
        // Let with() resolve the default tip consecutive pair in a single query pass.
        $this->leftId = '';
        $this->rightId = '';
        $this->pairSelection = '';
        $this->tab = 'masterlist';
    }

    /**
     * Resets document and clears active selections.
     * @return void
     */
    public function clearDocument(): void
    {
        $this->selectedDocNo = '';
        $this->leftId = '';
        $this->rightId = '';
        $this->pairSelection = '';
        $this->tab = 'masterlist';
    }

    /**
     * Lifecycle hook executed after updating the quick pair selection.
     * @return void
     */
    public function updatedPairSelection(): void
    {
        if ($this->pairSelection === 'custom' || $this->pairSelection === '') {
            return;
        }
        $this->selectPair($this->pairSelection);
    }

    /**
     * Selects a document type filter pill.
     */
    public function setDocType(string $id): void
    {
        $this->docTypeId = $id;
        $this->page = 1;
    }

    /**
     * Lifecycle hook executed after updating the left id property.
     * @return void
     */
    public function updatedLeftId(): void
    {
        // Free pick — reviewCompare orders sides and accepts any two revisions.
        if ($this->leftId !== '' && $this->leftId === $this->rightId) {
            $this->rightId = '';
        }
    }

    /**
     * Lifecycle hook executed after updating the right id property.
     * @return void
     */
    public function updatedRightId(): void
    {
        if ($this->rightId !== '' && $this->rightId === $this->leftId) {
            $this->leftId = '';
        }
    }

    /**
     * Selects pair and populates the details panel.
     *
     * @param string $key
     *
     * @return void
     */
    public function selectPair(string $key): void
    {
        if ($this->selectedDocNo === '' || $key === '') {
            return;
        }
        [$left, $right] = array_pad(explode(':', $key, 2), 2, '');
        if ($left === '' || $right === '' || $left === $right) {
            return;
        }
        $this->pairSelection = $key;
        $this->leftId = $left;
        $this->rightId = $right;
    }

    /**
     * Sets the active tab.
     *
     * @param string $tab
     *
     * @return void
     */
    public function setTab(string $tab): void
    {
        $this->tab = $tab;
    }

    /**
     * Pages size.
     * @return int
     */
    private function pageSize(): int
    {
        return in_array($this->perPage, [10, 15, 25, 50, 100], true) ? $this->perPage : 15;
    }
}; ?>

<div @if(! $ready && $selectedDocNo === '') wire:init="loadReviewList" @endif>
{{-- Full-viewport overlay (outside .drr-container so fixed covers header + sidenav) --}}
@if($selectedDocNo === '')
    <div
        class="drr-page-loading"
        wire:loading.flex
        wire:target="selectDocument"
        aria-live="polite"
        aria-busy="true"
    >
        <div class="drr-page-loading-card">
            <div class="drr-page-spinner" aria-hidden="true"></div>
            <h4>Opening review…</h4>
            <p>Loading revisions and scanned copies.</p>
        </div>
    </div>
@endif
<div class="drr-container main-content">
    <div class="drr-header">
        <div>
            <div class="drr-breadcrumb">Document Control System / <span>Document Review</span></div>
            <h1 class="drr-title">Document Review</h1>
            @if($selectedDocNo === '')
                <p class="drr-lead">Quick-compare any two PDFs, or open a registered document below to review consecutive revisions.</p>
            @endif
        </div>
        @if($selectedDocNo !== '')
            <div class="drr-header-actions">
                <button type="button" class="drr-btn-ghost" wire:click="clearDocument" data-drr-stop-all="1">
                    <i class="fa-solid fa-arrow-left"></i> Back to documents
                </button>
            </div>
        @endif
    </div>

    @if($selectedDocNo === '')
        <section class="drr-adhoc-card" id="drrAdhocCard" aria-labelledby="drrAdhocHeading"
            wire:loading.class="is-dimmed"
            wire:target="selectDocument"
        >
            <div class="drr-adhoc-head">
                <div class="drr-adhoc-head-left">
                    <span class="drr-adhoc-badge" aria-hidden="true">
                        <i class="fa-solid fa-file-pdf"></i>
                    </span>
                    <div>
                        <h2 id="drrAdhocHeading" class="drr-adhoc-title">Quick Compare</h2>
                        <p class="drr-adhoc-desc">Drop any two PDFs to highlight differences side-by-side — no registration required.</p>
                    </div>
                </div>
            </div>
            <div class="drr-adhoc-fields">
                <label class="drr-drop" id="drrAdhocLeftDrop" for="drrAdhocLeftFile">
                    <input type="file" id="drrAdhocLeftFile" class="drr-drop-input" accept="application/pdf,.pdf">
                    <span class="drr-drop-icon" aria-hidden="true"><i class="fa-solid fa-file-arrow-up"></i></span>
                    <div class="drr-drop-meta">
                        <span class="drr-drop-label">Older / original</span>
                        <span class="drr-drop-hint">Click or drop a PDF</span>
                        <span class="drr-drop-name" id="drrAdhocLeftName">No file chosen</span>
                    </div>
                </label>
                <div class="drr-adhoc-vs" aria-hidden="true">
                    <i class="fa-solid fa-arrow-right-arrow-left"></i>
                </div>
                <label class="drr-drop" id="drrAdhocRightDrop" for="drrAdhocRightFile">
                    <input type="file" id="drrAdhocRightFile" class="drr-drop-input" accept="application/pdf,.pdf">
                    <span class="drr-drop-icon" aria-hidden="true"><i class="fa-solid fa-file-arrow-up"></i></span>
                    <div class="drr-drop-meta">
                        <span class="drr-drop-label">Newer / revised</span>
                        <span class="drr-drop-hint">Click or drop a PDF</span>
                        <span class="drr-drop-name" id="drrAdhocRightName">No file chosen</span>
                    </div>
                </label>
                <button type="button" class="drr-btn-review drr-adhoc-run" id="drrAdhocRun" disabled>
                    <i class="fa-solid fa-code-compare" aria-hidden="true"></i> Compare files
                </button>
            </div>
            <p class="drr-adhoc-error" id="drrAdhocError" hidden role="alert"></p>
            <div class="drr-adhoc-notice" id="drrAdhocNotice" hidden role="status" aria-live="polite">
                <span class="drr-adhoc-notice-icon" aria-hidden="true">
                    <i class="fa-solid fa-circle-check"></i>
                </span>
                <span class="drr-adhoc-notice-text" id="drrAdhocNoticeText">Comparison complete. Your results are ready.</span>
                <button type="button" class="drr-adhoc-notice-open" id="drrAdhocNoticeOpen">
                    <i class="fa-solid fa-eye" aria-hidden="true"></i> View comparison
                </button>
                <button type="button" class="drr-adhoc-notice-dismiss" id="drrAdhocNoticeDismiss" aria-label="Dismiss notice">
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </div>
        </section>

        <section class="drr-list-block" aria-labelledby="drrListHeading"
            wire:loading.class="is-dimmed"
            wire:target="selectDocument"
        >
            <div class="drr-list-head">
                <div>
                    <h2 id="drrListHeading" class="drr-list-title">Registered Documents</h2>
                    <p class="drr-list-sub">Documents with at least two revisions available to compare. Open any document to pick revisions or switch consecutive pairs.</p>
                </div>
                <span class="drr-count-pill">
                    <i class="fa-regular fa-file-lines" aria-hidden="true"></i>
                    {{ $list['total'] ?? 0 }} {{ ($list['total'] ?? 0) === 1 ? 'document' : 'documents' }}
                </span>
            </div>

            <div class="drr-toolbar">
                <div class="drr-search-row">
                    <div class="drr-search-wrapper">
                        <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                        <input type="text" class="drr-search-input" wire:model.live.debounce.400ms="search"
                            placeholder="Search by title, document no., or keywords..." autocomplete="off" aria-label="Search documents">
                    </div>
                    @if($search !== '' || $docTypeId !== 'all')
                        <button type="button" class="drr-btn-clear" wire:click="clearFilters" title="Reset filters">
                            <i class="fa-solid fa-xmark"></i> Clear
                        </button>
                    @endif
                </div>

                @if(count($docTypes) > 0)
                    <div class="drr-type-pills" role="tablist" aria-label="Filter by document type">
                        <button
                            type="button"
                            class="drr-type-pill @if($docTypeId === 'all') is-active @endif"
                            wire:click="setDocType('all')"
                        >All</button>
                        @foreach($docTypes as $type)
                            <button
                                type="button"
                                class="drr-type-pill @if((string) $docTypeId === (string) $type->id) is-active @endif"
                                wire:click="setDocType('{{ $type->id }}')"
                            >{{ $type->doc_type_name }}</button>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="drr-table-card">
                <div class="drr-table-scroll" @if($ready && count($list['rows']) === 0) style="display:none" @endif>
                    <table class="drr-table">
                        <thead>
                            <tr>
                                <th style="width:140px;">Doc Type</th>
                                <th>Document Title</th>
                                <th style="width:190px;">Document No.</th>
                                <th style="width:110px;">Latest Rev</th>
                                <th style="width:105px;">Revisions</th>
                                <th style="width:130px; text-align:right;">Action</th>
                            </tr>
                        </thead>
                        <tbody class="ofi-ghost-tbody" @if($ready) wire:loading wire:target="search,docTypeId,setDocType,clearFilters,goToPage,perPage" @endif aria-hidden="true">
                            @for($gr = 0; $gr < 7; $gr++)
                                <tr class="ofi-ghost-row">
                                    <td><span class="ofi-ghost-bar" style="width:86px;height:20px;border-radius:999px;"></span></td>
                                    <td><span class="ofi-ghost-bar" style="width:{{ $gr % 2 === 0 ? '74%' : '58%' }};"></span></td>
                                    <td><span class="ofi-ghost-bar" style="width:124px;"></span></td>
                                    <td><span class="ofi-ghost-bar" style="width:52px;height:20px;border-radius:999px;"></span></td>
                                    <td><span class="ofi-ghost-bar" style="width:48px;"></span></td>
                                    <td style="text-align:right;"><span class="ofi-ghost-bar" style="width:84px;height:30px;border-radius:8px;"></span></td>
                                </tr>
                            @endfor
                        </tbody>
                        @if($ready)
                        <tbody wire:loading.remove wire:target="search,docTypeId,setDocType,clearFilters,goToPage,perPage">
                            @foreach($list['rows'] as $doc)
                                <tr class="drr-row" wire:key="drr-row-{{ $doc['doc_no'] }}">
                                    <td>
                                        <span class="drr-type-badge">{{ $doc['doc_type'] }}</span>
                                    </td>
                                    <td class="drr-doc-title" title="{{ $doc['title'] }}">{{ $doc['title'] }}</td>
                                    <td class="drr-doc-no">{{ $doc['doc_no'] }}</td>
                                    <td><span class="drr-rev-pill">Rev {{ $doc['rev_no'] }}</span></td>
                                    <td class="drr-rev-count">{{ $doc['rev_count'] }} {{ (int) $doc['rev_count'] === 1 ? 'rev' : 'revs' }}</td>
                                    <td class="drr-action-cell">
                                        <button
                                            type="button"
                                            class="drr-btn-review"
                                            wire:click="selectDocument(@js($doc['doc_no']))"
                                            wire:loading.attr="disabled"
                                            wire:target="selectDocument"
                                        >
                                            <span class="drr-btn-inner" wire:loading.remove.delay wire:target="selectDocument">
                                                <i class="fa-solid fa-code-compare" aria-hidden="true"></i>
                                                <span>Review</span>
                                            </span>
                                            <span class="drr-btn-inner" wire:loading.delay wire:target="selectDocument">
                                                <i class="fa-solid fa-spinner fa-spin" aria-hidden="true"></i>
                                                <span>Opening…</span>
                                            </span>
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        @endif
                    </table>
                </div>
                <div class="drr-empty" @if(! $ready || count($list['rows']) > 0) style="display:none" @endif>
                    <i class="fa-solid fa-folder-open" aria-hidden="true"></i>
                    @if($list['filtered'])
                        <p>No documents match these filters.</p>
                        <span>Try another title or document number, or clear the filters.</span>
                    @else
                        <p>No documents are available to review.</p>
                        <span>Register a document to start reviewing scanned masterlist copies.</span>
                    @endif
                </div>
                @php
                    $drrPg = (int) ($list['current_page'] ?? 1);
                    $drrLast = (int) ($list['last_page'] ?? 1);
                    $drrTotal = (int) ($list['total'] ?? 0);
                    $drrSize = (int) ($list['per_page'] ?? 15);
                    $drrFrom = $drrTotal === 0 ? 0 : (($drrPg - 1) * $drrSize) + 1;
                    $drrTo = min($drrTotal, $drrPg * $drrSize);
                @endphp
                @include('pages.dcs.partials.list-pagination', [
                    'from' => $drrFrom,
                    'to' => $drrTo,
                    'total' => $drrTotal,
                    'page' => $drrPg,
                    'lastPage' => $drrLast,
                ])
            </div>
        </section>
    @else
        @php
            $reviewErrors = [
                'no_doc_no' => 'This record has no document number, so its revisions cannot be reviewed.',
                'not_found' => 'This document could not be found. It may have been removed.',
                'need_scan' => 'This document has no masterlist scan to review.',
                'same_revision' => 'Pick two different revisions to compare.',
            ];
            $reviewError = $reviewErrors[$compare['error'] ?? ''] ?? null;
            $olderLabel = $compare['left_label'] ?? 'Older revision';
            $newerLabel = $compare['right_label'] ?? 'Newer revision';
            $revOptions = $compare['options'] ?? [];
            $pairOptions = $compare['pair_options'] ?? ($pairOptions ?? []);
            $pairKey = (string) ($compare['pair_key'] ?? ($leftId . ':' . $rightId));
            $isConsecutivePair = !empty($compare['is_consecutive_pair']);
            $canCompare = !empty($compare['can_compare']);
            $canView = !empty($compare['can_view']) || $canCompare;
        @endphp
        <div class="drr-panel">
            <div class="drr-doc">
                <span class="drr-info-label">Document</span>
                <p class="drr-doc-heading" title="{{ $compare['docTitle'] ?: $selectedDocNo }}">{{ $compare['docTitle'] ?: $selectedDocNo }}</p>
                <span class="drr-docno">{{ $compare['docNo'] ?: $selectedDocNo }}</span>
                @if(($compare['latest_revise_no'] ?? null) !== null)
                    <span class="drr-latest-pill">Latest · Rev {{ $compare['latest_revise_no'] }}</span>
                @endif
            </div>

            @if($reviewError)
                <div class="drr-alert" role="alert">
                    <i class="fa-solid fa-triangle-exclamation"></i>
                    <div>
                        <p>{{ $reviewError }}</p>
                        <span>Choose any older and newer revision below, or use a quick consecutive pair (e.g. Rev 0→1).</span>
                    </div>
                </div>
            @endif

            @php
                $isCustomPick = ($pairSelection === 'custom' || count($pairOptions) < 1);
                $revLabelMap = [];
                foreach ($revOptions as $opt) {
                    $revLabelMap[(string) $opt['id']] = (string) $opt['label'];
                }
                $leftOptionLabel = isset($revLabelMap[(string) $leftId])
                    ? $revLabelMap[(string) $leftId] . ' · left'
                    : $olderLabel;
                $rightOptionLabel = isset($revLabelMap[(string) $rightId])
                    ? $revLabelMap[(string) $rightId] . ' · right'
                    : $newerLabel;
            @endphp
            <div
                class="drr-rev-bar"
                x-data="{
                    mode: @js($isCustomPick ? 'custom' : $pairSelection),
                    leftId: @js((string) $leftId),
                    rightId: @js((string) $rightId),
                    labels: @js($revLabelMap),
                    onPairChange(val) {
                        this.mode = val;
                        if (val === 'custom') {
                            $wire.set('pairSelection', 'custom', false);
                            return;
                        }
                        const parts = String(val).split(':');
                        if (parts.length === 2) {
                            this.leftId = parts[0];
                            this.rightId = parts[1];
                        }
                        $wire.selectPair(val);
                    },
                    leftText() {
                        return (this.labels[this.leftId] || @js($olderLabel)) + ' · left';
                    },
                    rightText() {
                        return (this.labels[this.rightId] || @js($newerLabel)) + ' · right';
                    }
                }"
            >
                <label class="drr-rev-select">
                    Quick pair
                    <select
                        x-model="mode"
                        x-on:change="onPairChange($event.target.value)"
                        data-drr-pair-control="1"
                        @disabled(count($pairOptions) < 1)
                        aria-label="Quick consecutive pair"
                    >
                        <option value="custom">Custom · pick sides →</option>
                        @forelse($pairOptions as $po)
                            <option value="{{ $po['key'] }}">{{ $po['label'] }}</option>
                        @empty
                            <option value="custom">No consecutive pairs</option>
                        @endforelse
                    </select>
                </label>

                <div class="drr-rev-select drr-rev-side">
                    <span>Older (left)</span>
                    <select
                        class="drr-side-select"
                        wire:model.live="leftId"
                        data-drr-pair-control="1"
                        x-show="mode === 'custom'"
                        @if(!$isCustomPick) style="display:none;" @endif
                        @disabled(count($revOptions) < 2)
                        aria-label="Older revision on the left"
                    >
                        @forelse($revOptions as $opt)
                            <option value="{{ $opt['id'] }}" @selected((string) $opt['id'] === (string) $leftId)>
                                {{ $opt['label'] }}{{ (string) $opt['id'] === (string) $leftId ? ' · left' : '' }}
                            </option>
                        @empty
                            <option value="">No revisions</option>
                        @endforelse
                    </select>
                    <div
                        class="drr-latest-value"
                        aria-label="Older revision on the left"
                        x-show="mode !== 'custom'"
                        @if($isCustomPick) style="display:none;" @endif
                        x-text="leftText()"
                    >
                        {{ $leftOptionLabel }}
                    </div>
                </div>

                <div class="drr-pair-arrow" aria-hidden="true">
                    <i class="fa-solid fa-arrow-right" wire:loading.remove wire:target="selectPair,leftId,rightId"></i>
                    <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="selectPair,leftId,rightId"></i>
                </div>

                <div class="drr-rev-select drr-rev-side">
                    <span>Newer (right)</span>
                    <select
                        class="drr-side-select is-newer"
                        wire:model.live="rightId"
                        data-drr-pair-control="1"
                        x-show="mode === 'custom'"
                        @if(!$isCustomPick) style="display:none;" @endif
                        @disabled(count($revOptions) < 2)
                        aria-label="Newer revision on the right"
                    >
                        @forelse($revOptions as $opt)
                            <option value="{{ $opt['id'] }}" @selected((string) $opt['id'] === (string) $rightId)>
                                {{ $opt['label'] }}{{ (string) $opt['id'] === (string) $rightId ? ' · right' : '' }}
                            </option>
                        @empty
                            <option value="">No revisions</option>
                        @endforelse
                    </select>
                    <div
                        class="drr-latest-value is-newer"
                        aria-label="Newer revision on the right"
                        x-show="mode !== 'custom'"
                        @if($isCustomPick) style="display:none;" @endif
                        x-text="rightText()"
                    >
                        {{ $rightOptionLabel }}
                    </div>
                </div>

                <div class="drr-legend" data-drr-compare-legend="1" aria-label="Highlight legend">
                    <span class="drr-legend-label">Legend:</span>
                    <span class="drr-leg drr-leg-del"><i class="drr-leg-swatch is-del" aria-hidden="true"></i>Removed</span>
                    <span class="drr-leg drr-leg-ins"><i class="drr-leg-swatch is-ins" aria-hidden="true"></i>Added</span>
                    <span class="drr-leg drr-leg-chg"><i class="drr-leg-swatch is-chg" aria-hidden="true"></i>Changed</span>
                </div>
            </div>

            @if(!$canView)
                @if(!$reviewError)
                    <div class="drr-empty">
                        <i class="fa-solid fa-code-compare"></i>
                        <p>Nothing to review for this document.</p>
                    </div>
                @endif
            @elseif(count($compare['tabs']) === 0)
                <div class="drr-empty">
                    <p>This document has no masterlist scan to compare.</p>
                </div>
            @else
                @if($pair)
                    <div class="drr-section" wire:key="pair-{{ $tab }}-{{ $leftId }}-{{ $rightId }}">
                        <h2 class="drr-section-title">
                            Masterlist — Scanned PDF
                            @if($canCompare)
                                Comparison
                            @else
                                (Latest)
                            @endif
                        </h2>

                        <div
                            class="drr-scans @if(!$canCompare) drr-scans-single @endif"
                            id="drr-pdf-compare"
                            data-left-url="{{ $canCompare && !empty($pair['left_scan']['is_pdf']) ? ($pair['left_scan']['url'] ?? '') : '' }}"
                            data-right-url="{{ $canCompare && !empty($pair['right_scan']['is_pdf']) ? ($pair['right_scan']['url'] ?? '') : '' }}"
                            data-left-img=""
                            data-right-img="{{ !$canCompare && !empty($pair['right_scan']['url']) && empty($pair['right_scan']['is_pdf']) ? ($pair['right_scan']['url'] ?? '') : '' }}"
                            wire:key="scans-{{ $tab }}-{{ $leftId }}-{{ $rightId }}"
                        >
                            @if($canCompare)
                                @php $scanStatus = $pair['scan_status'] ?? 'none'; @endphp
                                <div class="drr-scan is-{{ $scanStatus }}">
                                    <div class="drr-scan-label">
                                        <span class="drr-scan-role">{{ $olderLabel }}</span>
                                        @if(!empty($pair['left_scan']['name']))
                                            <span class="drr-scan-file" title="{{ $pair['left_scan']['name'] }}">{{ $pair['left_scan']['name'] }}</span>
                                        @endif
                                    </div>
                                    @if($pair['left_scan']['url'] && $pair['left_scan']['is_pdf'])
                                        <div class="drr-pdf-stage" data-review-side="left" wire:ignore></div>
                                        <p class="drr-pdf-note" data-review-note="left"></p>
                                    @elseif($pair['left_scan']['url'])
                                        <img class="drr-scan-img" src="{{ $pair['left_scan']['url'] }}" alt="{{ $olderLabel }} scan">
                                        <p class="drr-muted">This file is not a PDF, so words cannot be highlighted on the page.</p>
                                    @else
                                        <div class="drr-scan-empty">No masterlist scan on this revision</div>
                                    @endif
                                </div>

                                <div class="drr-scan is-{{ $scanStatus }}">
                                    <div class="drr-scan-label">
                                        <span class="drr-scan-role">{{ $newerLabel }}</span>
                                        @if(!empty($pair['right_scan']['name']))
                                            <span class="drr-scan-file" title="{{ $pair['right_scan']['name'] }}">{{ $pair['right_scan']['name'] }}</span>
                                        @endif
                                    </div>
                                    @if($pair['right_scan']['url'] && $pair['right_scan']['is_pdf'])
                                        <div class="drr-pdf-stage" data-review-side="right" wire:ignore></div>
                                        <p class="drr-pdf-note" data-review-note="right"></p>
                                    @elseif($pair['right_scan']['url'])
                                        <img class="drr-scan-img" src="{{ $pair['right_scan']['url'] }}" alt="{{ $newerLabel }} scan">
                                        <p class="drr-muted">This file is not a PDF, so words cannot be highlighted on the page.</p>
                                    @else
                                        <div class="drr-scan-empty">No masterlist scan on this revision</div>
                                    @endif
                                </div>
                            @else
                                {{-- View-only: show whichever scan exists; compare needs both PDFs --}}
                                @php
                                    $viewScan = !empty($pair['right_scan']['url']) ? $pair['right_scan'] : $pair['left_scan'];
                                    $viewLabel = !empty($pair['right_scan']['url']) ? $newerLabel : $olderLabel;
                                @endphp
                                <div class="drr-scan is-same">
                                    <div class="drr-scan-label">
                                        <span class="drr-scan-role">{{ $viewLabel }}</span>
                                        @if(!empty($viewScan['name']))
                                            <span class="drr-scan-file" title="{{ $viewScan['name'] }}">{{ $viewScan['name'] }}</span>
                                        @endif
                                    </div>
                                    @if(!empty($viewScan['url']) && !empty($viewScan['is_pdf']))
                                        <div class="drr-pdf-stage" data-review-side="right" wire:ignore></div>
                                        <p class="drr-pdf-note" data-review-note="right"></p>
                                    @elseif(!empty($viewScan['url']))
                                        <img class="drr-scan-img" src="{{ $viewScan['url'] }}" alt="scan">
                                    @else
                                        <div class="drr-scan-empty">No masterlist scan on this revision</div>
                                    @endif
                                    @if(empty($pair['left_scan']['url']) || empty($pair['right_scan']['url']))
                                        <p class="drr-muted" style="padding:8px 12px;">
                                            @if(!empty($pair['left_scan']['missing']) || !empty($pair['right_scan']['missing']))
                                                The masterlist still lists a scan for
                                                @if(!empty($pair['left_scan']['missing']))
                                                    the older revision{{ !empty($pair['left_scan']['name']) ? ' ('.$pair['left_scan']['name'].')' : '' }}
                                                @endif
                                                @if(!empty($pair['left_scan']['missing']) && !empty($pair['right_scan']['missing']))
                                                    and
                                                @endif
                                                @if(!empty($pair['right_scan']['missing']))
                                                    the latest
                                                @endif
                                                , but that PDF is no longer in storage, so the pages cannot be compared.
                                            @else
                                                Comparison needs a masterlist PDF on <strong>both</strong> the older revision and the latest.
                                                @if(empty($pair['right_scan']['url']))
                                                    Latest (Rev {{ $compare['latest_revise_no'] ?? '—' }}) has no scanned masterlist yet.
                                                @endif
                                            @endif
                                        </p>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                @endif
            @endif
        </div>
    @endif
</div>

{{-- Ad-hoc compare: two local PDFs, no registration required --}}
<div class="drr-adhoc-overlay" id="drrAdhocModal" aria-hidden="true" hidden wire:ignore>
    <div class="drr-adhoc-modal" role="dialog" aria-modal="true" aria-labelledby="drrAdhocModalTitle">
        <div class="drr-adhoc-modal-head">
            <h3 id="drrAdhocModalTitle"><i class="fa-solid fa-code-compare"></i> Compare two files</h3>
            <button type="button" class="drr-adhoc-modal-close" id="drrAdhocClose" aria-label="Close comparison window">
                <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                <span>Close</span>
            </button>
        </div>
        <div class="drr-adhoc-modal-body">
            <div class="drr-legend drr-adhoc-legend" aria-label="Highlight legend">
                <span class="drr-legend-label">Legend:</span>
                <span class="drr-leg drr-leg-del"><i class="drr-leg-swatch is-del" aria-hidden="true"></i>Removed</span>
                <span class="drr-leg drr-leg-ins"><i class="drr-leg-swatch is-ins" aria-hidden="true"></i>Added</span>
                <span class="drr-leg drr-leg-chg"><i class="drr-leg-swatch is-chg" aria-hidden="true"></i>Changed</span>
            </div>
            <div class="drr-scans" id="drr-adhoc-pdf-compare">
                <div class="drr-scan is-changed">
                    <div class="drr-scan-label" id="drrAdhocLeftLabel">
                        <span class="drr-scan-role">Older / original</span>
                    </div>
                    <div class="drr-pdf-stage" data-review-side="left"></div>
                    <p class="drr-pdf-note" data-review-note="left"></p>
                </div>
                <div class="drr-scan is-changed">
                    <div class="drr-scan-label" id="drrAdhocRightLabel">
                        <span class="drr-scan-role">Newer / revised</span>
                    </div>
                    <div class="drr-pdf-stage" data-review-side="right"></div>
                    <p class="drr-pdf-note" data-review-note="right"></p>
                </div>
            </div>
        </div>
    </div>
</div>
</div>
