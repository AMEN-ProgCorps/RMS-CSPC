{{-- Hyper Mode Multi-Box Manager Strip --}}
@php
    $hyperSummary = $this->getHyperBoxesSummary();
    $hyperTotalRecords = collect($hyperSummary)->sum('record_count');
    $hyperBoxCount = count($hyperSummary);
    $hyperQueuedFiles = collect($hyperSummary)->where('has_file', true)->count();
@endphp

<div class="ia-hyper-panel">
    <!-- Top Header Bar -->
    <div class="ia-hyper-header">
        <div style="display: flex; align-items: center; gap: 10px; min-width: 0; flex-wrap: wrap;">
            <span class="ia-hyper-badge">
                <i class="fa-solid fa-bolt"></i> HYPER MODE
            </span>
            <span class="ia-hyper-stats">
                <strong>{{ $hyperBoxCount }}</strong> {{ \Illuminate\Support\Str::plural('Box', $hyperBoxCount) }}
                &bull;
                <strong>{{ $hyperTotalRecords }}</strong> {{ \Illuminate\Support\Str::plural('Record', $hyperTotalRecords) }} queued
                @if($hyperQueuedFiles > 0)
                    &bull; <span>📎 {{ $hyperQueuedFiles }} {{ \Illuminate\Support\Str::plural('file', $hyperQueuedFiles) }}</span>
                @endif
            </span>
        </div>

        <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
            <!-- Quick Add Box Buttons -->
            <button type="button" wire:click="addHyperBox('single')" class="ia-hyper-add-btn" title="Add a Single Mode Box">
                <i class="fa-solid fa-plus"></i> Single Box
            </button>
            <button type="button" wire:click="addHyperBox('batch')" class="ia-hyper-add-btn is-batch" title="Add a Batch Mode Box">
                <i class="fa-solid fa-plus"></i> Batch Box
            </button>
            <button type="button" wire:click="addHyperBox('multi')" class="ia-hyper-add-btn is-multi" title="Add a Multi Mode Box">
                <i class="fa-solid fa-plus"></i> Multi Box
            </button>
            <button
                type="button"
                wire:click="exitHyperMode"
                wire:confirm="Exit Hyper Mode? Only the currently active Box (#{{ $activeHyperBoxIndex + 1 }}) will be kept in the form."
                class="ia-hyper-exit-btn"
                title="Exit Hyper Mode"
            >
                Exit Hyper
            </button>
        </div>
    </div>

    <!-- Box Cards Grid -->
    <div class="ia-hyper-grid">
        @foreach($hyperSummary as $box)
            @php
                $modeLabel = $box['mode'] === 'multi' ? 'Multi' : ($box['mode'] === 'batch' ? 'Batch' : 'Single');
                $modeClass = 'is-' . $box['mode'];
            @endphp
            <div
                wire:click="selectHyperBox({{ $box['index'] }})"
                class="ia-hyper-box-card {{ $box['is_active'] ? 'is-active' : '' }}"
            >
                <div class="ia-hyper-box-top">
                    <div style="display: flex; align-items: center; gap: 6px; min-width: 0;">
                        <span class="ia-hyper-box-num">Box #{{ $box['number'] }}</span>
                        <span class="ia-hyper-mode-pill {{ $modeClass }}">.{{ $box['mode'] }}</span>
                        @if($box['has_file'])
                            <span title="File attached" style="font-size: 11px;">📎</span>
                        @endif
                    </div>

                    <div style="display: inline-flex; align-items: center; gap: 2px; flex-shrink: 0;" onclick="event.stopPropagation()">
                        <button
                            type="button"
                            wire:click="cloneHyperBox({{ $box['index'] }})"
                            class="ia-hyper-icon-btn"
                            title="Clone box settings into a new box"
                        >
                            <i class="fa-regular fa-copy"></i>
                        </button>
                        <button
                            type="button"
                            wire:click="removeHyperBox({{ $box['index'] }})"
                            class="ia-hyper-icon-btn is-del"
                            title="Remove Box #{{ $box['number'] }}"
                        >
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>
                </div>

                <div class="ia-hyper-box-title" title="{{ $box['series_title'] ?: 'No Record Series selected' }}">
                    @if($box['series_title'] !== '')
                        {{ $box['series_title'] }}
                    @else
                        <span style="color: #d97706; font-style: italic; font-weight: 500;">Select Record Series...</span>
                    @endif
                </div>

                <div class="ia-hyper-box-meta">
                    <span>
                        {{ $modeLabel }} &bull; {{ $box['record_count'] }} {{ \Illuminate\Support\Str::plural('record', $box['record_count']) }}@if(($box['sub_period_count'] ?? 0) > 0) ({{ $box['sub_period_count'] }} {{ \Illuminate\Support\Str::plural('period', $box['sub_period_count']) }})@endif
                    </span>
                    @if($box['is_active'])
                        <span class="ia-hyper-editing-tag">Active</span>
                    @elseif($box['is_ready'])
                        <span class="ia-hyper-ready-tag">Ready</span>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    <!-- Active Box Tool Switcher Bar -->
    <div class="ia-hyper-active-bar">
        <span style="font-size: 12px; font-weight: 700; color: #5b21b6;">
            Editing Box #{{ $activeHyperBoxIndex + 1 }} Tool:
        </span>
        <div style="display: inline-flex; gap: 6px; flex-wrap: wrap;">
            <button
                type="button"
                wire:click="setActiveHyperBoxTool('single')"
                class="ia-hyper-tool-pill {{ $entryMode === 'single' ? 'is-selected' : '' }}"
            >Single</button>
            <button
                type="button"
                wire:click="setActiveHyperBoxTool('batch')"
                class="ia-hyper-tool-pill {{ $entryMode === 'batch' ? 'is-selected' : '' }}"
            >Batch (Period)</button>
            <button
                type="button"
                wire:click="setActiveHyperBoxTool('multi')"
                class="ia-hyper-tool-pill {{ $entryMode === 'multi' ? 'is-selected' : '' }}"
            >Multi (Same Series)</button>
        </div>
    </div>
</div>

<style>
    .ia-hyper-panel {
        background: linear-gradient(135deg, #faf5ff 0%, #eff6ff 100%);
        border: 1.5px solid #d8b4fe;
        border-radius: 12px;
        padding: 14px 16px;
        margin-bottom: 22px;
        display: flex;
        flex-direction: column;
        gap: 12px;
    }
    .ia-hyper-header {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
    }
    .ia-hyper-badge {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        background: linear-gradient(135deg, #7c3aed, #4f46e5);
        color: #ffffff;
        font-size: 11px;
        font-weight: 800;
        letter-spacing: 0.04em;
        padding: 4px 10px;
        border-radius: 999px;
    }
    .ia-hyper-stats {
        font-size: 12px;
        color: #4c1d95;
        font-weight: 500;
    }
    .ia-hyper-add-btn {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 5px 10px;
        border-radius: 7px;
        border: 1px solid #c4b5fd;
        background: #ffffff;
        color: #5b21b6;
        font-size: 11.5px;
        font-weight: 700;
        cursor: pointer;
        transition: all 0.15s ease;
    }
    .ia-hyper-add-btn:hover {
        background: #f3e8ff;
        border-color: #7c3aed;
    }
    .ia-hyper-add-btn.is-batch {
        color: #0369a1;
        border-color: #bae6fd;
    }
    .ia-hyper-add-btn.is-batch:hover {
        background: #e0f2fe;
    }
    .ia-hyper-add-btn.is-multi {
        color: #15803d;
        border-color: #bbf7d0;
    }
    .ia-hyper-add-btn.is-multi:hover {
        background: #dcfce7;
    }
    .ia-hyper-exit-btn {
        padding: 5px 10px;
        border-radius: 7px;
        border: 1px solid #fecaca;
        background: #fef2f2;
        color: #b91c1c;
        font-size: 11.5px;
        font-weight: 700;
        cursor: pointer;
    }
    .ia-hyper-exit-btn:hover {
        background: #fee2e2;
    }
    .ia-hyper-grid {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(210px, 1fr));
        gap: 8px;
    }
    .ia-hyper-box-card {
        background: #ffffff;
        border: 1.5px solid #e2e8f0;
        border-radius: 9px;
        padding: 9px 11px;
        cursor: pointer;
        transition: all 0.15s ease;
        display: flex;
        flex-direction: column;
        gap: 5px;
    }
    .ia-hyper-box-card:hover {
        border-color: #a78bfa;
        box-shadow: 0 2px 6px rgba(124, 58, 237, 0.1);
    }
    .ia-hyper-box-card.is-active {
        border-color: #7c3aed;
        background: #f5f3ff;
        box-shadow: 0 0 0 2px rgba(124, 58, 237, 0.18);
    }
    .ia-hyper-box-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 6px;
    }
    .ia-hyper-box-num {
        font-size: 11.5px;
        font-weight: 800;
        color: #1e293b;
    }
    .ia-hyper-mode-pill {
        font-size: 10px;
        font-weight: 700;
        padding: 1px 6px;
        border-radius: 4px;
        background: #f1f5f9;
        color: #475569;
    }
    .ia-hyper-mode-pill.is-batch {
        background: #e0f2fe;
        color: #0369a1;
    }
    .ia-hyper-mode-pill.is-multi {
        background: #dcfce7;
        color: #15803d;
    }
    .ia-hyper-box-title {
        font-size: 12px;
        font-weight: 700;
        color: #0f172a;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .ia-hyper-box-meta {
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-size: 10.5px;
        color: #64748b;
    }
    .ia-hyper-editing-tag {
        font-weight: 700;
        color: #ffffff;
        background: #7c3aed;
        padding: 1px 6px;
        border-radius: 999px;
        font-size: 9.5px;
    }
    .ia-hyper-ready-tag {
        font-weight: 700;
        color: #15803d;
        background: #dcfce7;
        padding: 1px 6px;
        border-radius: 999px;
        font-size: 9.5px;
    }
    .ia-hyper-icon-btn {
        border: none;
        background: transparent;
        color: #64748b;
        width: 22px;
        height: 22px;
        border-radius: 5px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 11px;
        cursor: pointer;
    }
    .ia-hyper-icon-btn:hover {
        background: #e2e8f0;
        color: #0f172a;
    }
    .ia-hyper-icon-btn.is-del:hover {
        background: #fee2e2;
        color: #dc2626;
    }
    .ia-hyper-active-bar {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
        padding-top: 8px;
        border-top: 1px dashed #d8b4fe;
    }
    .ia-hyper-tool-pill {
        padding: 4px 11px;
        border-radius: 999px;
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #334155;
        font-size: 11.5px;
        font-weight: 600;
        cursor: pointer;
    }
    .ia-hyper-tool-pill.is-selected {
        background: #7c3aed;
        border-color: #7c3aed;
        color: #ffffff;
    }
    [data-theme="dark"] .ia-hyper-panel {
        background: linear-gradient(135deg, rgba(124, 58, 237, 0.16), rgba(37, 99, 235, 0.14));
        border-color: rgba(167, 139, 250, 0.4);
    }
    [data-theme="dark"] .ia-hyper-stats {
        color: #e9d5ff;
    }
    [data-theme="dark"] .ia-hyper-box-card {
        background: #1e293b;
        border-color: #334155;
    }
    [data-theme="dark"] .ia-hyper-box-card.is-active {
        background: rgba(124, 58, 237, 0.25);
        border-color: #a78bfa;
    }
    [data-theme="dark"] .ia-hyper-box-num,
    [data-theme="dark"] .ia-hyper-box-title {
        color: #f1f5f9;
    }
    [data-theme="dark"] .ia-hyper-add-btn,
    [data-theme="dark"] .ia-hyper-tool-pill {
        background: #0f172a;
        border-color: #475569;
        color: #e2e8f0;
    }
    [data-theme="dark"] .ia-hyper-tool-pill.is-selected {
        background: #7c3aed;
        border-color: #7c3aed;
        color: #ffffff;
    }
</style>
