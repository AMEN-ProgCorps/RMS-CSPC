{{-- RDS Hyper Mode Multi-Box Manager Strip --}}
@php
    $hyperSummary = $this->getHyperBoxesSummary();
    $hyperTotalSeries = collect($hyperSummary)->sum('series_count');
    $hyperBoxCount = count($hyperSummary);
@endphp

<div class="rds-hyper-panel">
    <!-- Top Header Bar -->
    <div class="rds-hyper-header">
        <div style="display: flex; align-items: center; gap: 10px; min-width: 0; flex-wrap: wrap;">
            <span class="rds-hyper-badge">
                <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="currentColor" stroke="none">
                    <polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"></polygon>
                </svg>
                HYPER MODE
            </span>
            <span class="rds-hyper-stats">
                <strong>{{ $hyperBoxCount }}</strong> {{ \Illuminate\Support\Str::plural('Box', $hyperBoxCount) }}
                &bull;
                <strong>{{ $hyperTotalSeries }}</strong> {{ \Illuminate\Support\Str::plural('Series', $hyperTotalSeries) }} queued
            </span>
        </div>

        <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
            <!-- Quick Add Box Buttons -->
            <button type="button" wire:click="addHyperBox('single')" class="rds-hyper-add-btn" title="Add a Single Mode Box">
                + Single Box
            </button>
            <button type="button" wire:click="addHyperBox('batch')" class="rds-hyper-add-btn is-batch" title="Add a Batch Mode Box (Shared Retention)">
                + Batch Box
            </button>
            <button type="button" wire:click="addHyperBox('multi')" class="rds-hyper-add-btn is-multi" title="Add a Multi Mode Box (Sibling Subsections)">
                + Multi Box
            </button>
            <button
                type="button"
                wire:click="exitHyperMode"
                wire:confirm="Exit Hyper Mode? Only the currently active Box (#{{ $activeHyperBoxIndex + 1 }}) will be kept in the form."
                class="rds-hyper-exit-btn"
                title="Exit Hyper Mode"
            >
                Exit Hyper
            </button>
        </div>
    </div>

    <!-- Box Cards Grid -->
    <div class="rds-hyper-grid">
        @foreach($hyperSummary as $box)
            @php
                $modeLabel = $box['mode'] === 'multi' ? 'Multi' : ($box['mode'] === 'batch' ? 'Batch' : 'Single');
                $modeClass = 'is-' . $box['mode'];
            @endphp
            <div
                wire:click="selectHyperBox({{ $box['index'] }})"
                class="rds-hyper-box-card {{ $box['is_active'] ? 'is-active' : '' }}"
            >
                <div class="rds-hyper-box-top">
                    <div style="display: flex; align-items: center; gap: 6px; min-width: 0;">
                        <span class="rds-hyper-box-num">Box #{{ $box['number'] }}</span>
                        <span class="rds-hyper-mode-pill {{ $modeClass }}">.{{ $box['mode'] }}</span>
                    </div>

                    <div style="display: inline-flex; align-items: center; gap: 2px; flex-shrink: 0;" onclick="event.stopPropagation()">
                        <button
                            type="button"
                            wire:click="cloneHyperBox({{ $box['index'] }})"
                            class="rds-hyper-icon-btn"
                            title="Clone box settings into a new box"
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                                <rect x="9" y="9" width="13" height="13" rx="2" ry="2"></rect>
                                <path d="M5 15H4a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1"></path>
                            </svg>
                        </button>
                        <button
                            type="button"
                            wire:click="removeHyperBox({{ $box['index'] }})"
                            class="rds-hyper-icon-btn is-del"
                            title="Remove Box #{{ $box['number'] }}"
                        >
                            <svg xmlns="http://www.w3.org/2000/svg" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <line x1="18" y1="6" x2="6" y2="18"></line>
                                <line x1="6" y1="6" x2="18" y2="18"></line>
                            </svg>
                        </button>
                    </div>
                </div>

                <div class="rds-hyper-box-title" title="{{ $box['title_summary'] ?: 'No Record Series entered' }}">
                    @if($box['title_summary'] !== '')
                        {{ $box['title_summary'] }}
                    @else
                        <span style="color: #d97706; font-style: italic; font-weight: 500;">Enter Record Series...</span>
                    @endif
                </div>

                <div class="rds-hyper-box-meta">
                    <span>
                        {{ $modeLabel }} &bull; {{ $box['series_count'] }} {{ \Illuminate\Support\Str::plural('series', $box['series_count']) }}
                    </span>
                    @if($box['is_active'])
                        <span class="rds-hyper-editing-tag">Active</span>
                    @elseif($box['is_ready'])
                        <span class="rds-hyper-ready-tag">Ready</span>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    <!-- Active Box Tool Switcher Bar -->
    <div class="rds-hyper-active-bar">
        <span style="font-size: 12px; font-weight: 700; color: #5b21b6;">
            Editing Box #{{ $activeHyperBoxIndex + 1 }} Tool:
        </span>
        <div style="display: inline-flex; gap: 6px; flex-wrap: wrap;">
            <button
                type="button"
                wire:click="setActiveHyperBoxTool('single')"
                class="rds-hyper-tool-pill {{ $entryMode === 'single' ? 'is-selected' : '' }}"
            >Single</button>
            <button
                type="button"
                wire:click="setActiveHyperBoxTool('batch')"
                class="rds-hyper-tool-pill {{ $entryMode === 'batch' ? 'is-selected' : '' }}"
            >Batch (Shared Retention)</button>
            <button
                type="button"
                wire:click="setActiveHyperBoxTool('multi')"
                class="rds-hyper-tool-pill {{ $entryMode === 'multi' ? 'is-selected' : '' }}"
            >Multi (Sibling Subsections)</button>
        </div>
    </div>
</div>
