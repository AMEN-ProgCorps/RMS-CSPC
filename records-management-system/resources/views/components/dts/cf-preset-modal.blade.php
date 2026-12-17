{{-- Reusable Copy Furnished Preset Creator / Editor Modal --}}
@if($showCfPresetModal)
@php
    $presetSearchLower = strtolower(trim($cfPresetOfficeSearch ?? ''));
    $filteredPresetOffices = collect($offices ?? [])->filter(function ($off) use ($presetSearchLower) {
        $code = $off['office_code'] ?? '';
        $name = $off['office_name'] ?? '';
        if (in_array($code, ['ORIGIN', '[H]', '[HUB]', 'ALL'], true)) {
            return false;
        }
        if ($presetSearchLower === '') {
            return true;
        }
        return str_contains(strtolower($code), $presetSearchLower)
            || str_contains(strtolower($name), $presetSearchLower);
    })->values();
@endphp
<div class="dts-cf-preset-backdrop" wire:click.self="closeCfPresetModal">
    <div class="dts-cf-preset-modal">
        <!-- Header -->
        <div class="dts-cf-preset-header">
            <div style="display: flex; align-items: center; gap: 10px;">
                <div class="dts-cf-preset-icon">
                    <i class="fa-solid fa-bookmark" style="font-size: 14px;"></i>
                </div>
                <div>
                    <h3 class="dts-cf-preset-title">
                        {{ $editingCfPresetId ? 'Edit Copy Furnished Preset' : 'Create Copy Furnished Preset' }}
                    </h3>
                    <span class="dts-cf-preset-sub">
                        Save a reusable group of Copy Furnished offices for quick selection
                    </span>
                </div>
            </div>
            <button type="button" wire:click="closeCfPresetModal" class="dts-cf-preset-close" title="Close">&times;</button>
        </div>

        <!-- Body -->
        <div class="dts-cf-preset-body">
            <!-- Preset Name -->
            <div style="display: flex; flex-direction: column; gap: 5px;">
                <label class="dts-cf-preset-label">Preset Name <span style="color: #ef4444;">*</span></label>
                <input
                    type="text"
                    wire:model="cfPresetName"
                    placeholder="e.g. Academic Council, Finance & Admin Heads"
                    class="dts-cf-preset-input"
                >
                @error('cfPresetName')
                    <span style="font-size: 11.5px; color: #ef4444; font-weight: 500;">{{ $message }}</span>
                @enderror
            </div>

            <!-- Visibility Scope (matches Custom Flow setting) -->
            @if(!empty($allowCustomFlowScopeSelection))
                <div style="display: flex; flex-direction: column; gap: 5px;">
                    <label class="dts-cf-preset-label">Who can use this preset?</label>
                    <select wire:model="cfPresetFor" class="dts-cf-preset-input">
                        <option value="user">Only Me</option>
                        @if(auth()->user()?->details?->office_id)
                            <option value="office">My Office</option>
                        @endif
                    </select>
                    @error('cfPresetFor')
                        <span style="font-size: 11.5px; color: #ef4444; font-weight: 500;">{{ $message }}</span>
                    @enderror
                </div>
            @endif

            <!-- Quick-Add from Existing Clusters -->
            @if(!empty($officeClusters))
                <div style="display: flex; flex-direction: column; gap: 6px;">
                    <label class="dts-cf-preset-label" style="font-size: 11.5px;">Quick-Add from Existing Clusters (optional)</label>
                    <div style="display: flex; flex-wrap: wrap; gap: 6px;">
                        @foreach($officeClusters as $cl)
                            <button
                                type="button"
                                wire:click="addClusterToCfPreset({{ \Illuminate\Support\Js::from($cl['cluster_code']) }})"
                                class="dts-cf-preset-cluster-chip"
                                title="Add all offices in {{ $cl['cluster_name'] }}"
                            >
                                <i class="fa-solid fa-plus" style="font-size: 10px;"></i>
                                <span>{{ $cl['cluster_name'] }}</span>
                                <span class="dts-cf-preset-chip-cnt">{{ count($cl['offices'] ?? []) }}</span>
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- Office Multi-Select Picker -->
            <div style="display: flex; flex-direction: column; gap: 8px;">
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 8px;">
                    <label class="dts-cf-preset-label" style="margin: 0;">
                        Select Offices <span style="color: #ef4444;">*</span>
                    </label>
                    <div style="display: flex; align-items: center; gap: 8px;">
                        <span class="dts-cf-preset-count-pill">
                            {{ count($cfPresetSelectedOffices) }} {{ count($cfPresetSelectedOffices) === 1 ? 'office' : 'offices' }} selected
                        </span>
                        @if(count($cfPresetSelectedOffices) > 0)
                            <button type="button" wire:click="clearCfPresetOffices" style="background: none; border: none; color: #dc2626; font-size: 11.5px; font-weight: 600; cursor: pointer; text-decoration: underline; padding: 0;">
                                Clear
                            </button>
                        @endif
                    </div>
                </div>

                <input
                    type="text"
                    wire:model.live.debounce.150ms="cfPresetOfficeSearch"
                    placeholder="Filter offices by name or code..."
                    class="dts-cf-preset-input"
                    style="height: 34px; font-size: 12.5px;"
                >

                <div class="dts-cf-preset-office-list">
                    @forelse($filteredPresetOffices as $off)
                        @php
                            $oCode = $off['office_code'] ?? '';
                            $oName = $off['office_name'] ?? $oCode;
                            $isChecked = in_array($oCode, $cfPresetSelectedOffices, true);
                        @endphp
                        <div
                            wire:click="toggleCfPresetOffice({{ \Illuminate\Support\Js::from($oCode) }})"
                            class="dts-cf-preset-office-row {{ $isChecked ? 'is-checked' : '' }}"
                        >
                            <div style="display: flex; align-items: center; gap: 9px; min-width: 0;">
                                <input
                                    type="checkbox"
                                    {{ $isChecked ? 'checked' : '' }}
                                    style="pointer-events: none; width: 15px; height: 15px; accent-color: #7c3aed; flex-shrink: 0;"
                                >
                                <span class="dts-cf-preset-code-badge">{{ $oCode }}</span>
                                <span class="dts-cf-preset-office-name">{{ $oName }}</span>
                            </div>
                            <span style="font-size: 11px; font-weight: 600; flex-shrink: 0; color: {{ $isChecked ? '#7c3aed' : '#94a3b8' }};">
                                {{ $isChecked ? 'Selected' : '+ Add' }}
                            </span>
                        </div>
                    @empty
                        <div style="text-align: center; padding: 20px; font-size: 12px; color: #94a3b8;">
                            No matching offices found.
                        </div>
                    @endforelse
                </div>

                @error('cfPresetSelectedOffices')
                    <span style="font-size: 11.5px; color: #ef4444; font-weight: 500;">{{ $message }}</span>
                @enderror
            </div>
        </div>

        <!-- Footer -->
        <div class="dts-cf-preset-footer">
            <button type="button" wire:click="closeCfPresetModal" class="dts-cf-preset-btn-cancel">
                Cancel
            </button>
            <button type="button" wire:click="saveCfPreset" class="dts-cf-preset-btn-save">
                {{ $editingCfPresetId ? 'Update & Apply Preset' : 'Save & Apply Preset' }}
            </button>
        </div>
    </div>
</div>
@endif

<style>
    .dts-cf-preset-backdrop {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.45);
        backdrop-filter: blur(8px);
        display: flex;
        align-items: center;
        justify-content: center;
        z-index: 9999;
        padding: 16px;
        font-family: 'Inter', sans-serif;
    }
    .dts-cf-preset-modal {
        background: #ffffff;
        border-radius: 16px;
        width: 100%;
        max-width: 600px;
        box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        display: flex;
        flex-direction: column;
        overflow: hidden;
        border: 1px solid #e2e8f0;
    }
    .dts-cf-preset-header {
        padding: 16px 22px;
        border-bottom: 1px solid #f1f5f9;
        display: flex;
        justify-content: space-between;
        align-items: center;
        background: #fafafa;
    }
    .dts-cf-preset-icon {
        width: 34px;
        height: 34px;
        border-radius: 8px;
        background: #f3e8ff;
        color: #7c3aed;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .dts-cf-preset-title {
        margin: 0;
        font-size: 15.5px;
        font-weight: 700;
        color: #0f172a;
    }
    .dts-cf-preset-sub {
        font-size: 11.5px;
        color: #64748b;
    }
    .dts-cf-preset-close {
        background: none;
        border: none;
        color: #94a3b8;
        font-size: 22px;
        cursor: pointer;
        padding: 2px 6px;
        line-height: 1;
    }
    .dts-cf-preset-close:hover {
        color: #475569;
    }
    .dts-cf-preset-body {
        padding: 20px 22px;
        display: flex;
        flex-direction: column;
        gap: 16px;
        max-height: 520px;
        overflow-y: auto;
    }
    .dts-cf-preset-label {
        font-size: 12.5px;
        font-weight: 600;
        color: #334155;
    }
    .dts-cf-preset-input {
        width: 100%;
        height: 38px;
        padding: 6px 12px;
        border: 1.5px solid #cbd5e1;
        border-radius: 8px;
        font-size: 13px;
        outline: none;
        background: #ffffff;
        color: #0f172a;
        box-sizing: border-box;
    }
    .dts-cf-preset-input:focus {
        border-color: #7c3aed;
    }
    .dts-cf-preset-cluster-chip {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 4px 9px;
        border-radius: 999px;
        border: 1px solid #bfdbfe;
        background: #eff6ff;
        color: #1d4ed8;
        font-size: 11px;
        font-weight: 600;
        cursor: pointer;
    }
    .dts-cf-preset-cluster-chip:hover {
        background: #dbeafe;
    }
    .dts-cf-preset-chip-cnt {
        background: #ffffff;
        color: #1e40af;
        padding: 0 5px;
        border-radius: 999px;
        font-size: 10px;
    }
    .dts-cf-preset-count-pill {
        font-size: 11px;
        font-weight: 600;
        padding: 2px 8px;
        border-radius: 999px;
        background: #f3e8ff;
        color: #6d28d9;
    }
    .dts-cf-preset-office-list {
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        max-height: 210px;
        overflow-y: auto;
        padding: 6px;
        display: flex;
        flex-direction: column;
        gap: 4px;
        background: #f8fafc;
    }
    .dts-cf-preset-office-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        padding: 7px 10px;
        border-radius: 7px;
        cursor: pointer;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        user-select: none;
    }
    .dts-cf-preset-office-row:hover {
        border-color: #cbd5e1;
    }
    .dts-cf-preset-office-row.is-checked {
        background: #faf5ff;
        border-color: #d8b4fe;
    }
    .dts-cf-preset-code-badge {
        font-weight: 700;
        font-size: 11px;
        color: #1e293b;
        background: #f1f5f9;
        padding: 2px 6px;
        border-radius: 4px;
        flex-shrink: 0;
    }
    .dts-cf-preset-office-name {
        font-size: 12px;
        color: #334155;
        font-weight: 500;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .dts-cf-preset-footer {
        padding: 14px 22px;
        border-top: 1px solid #f1f5f9;
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        background: #fafafa;
    }
    .dts-cf-preset-btn-cancel {
        background: #ffffff;
        border: 1.5px solid #cbd5e1;
        color: #334155;
        padding: 8px 16px;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;
    }
    .dts-cf-preset-btn-save {
        background: #7c3aed;
        border: none;
        color: #ffffff;
        padding: 8px 18px;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 600;
        cursor: pointer;
    }
    .dts-cf-preset-btn-save:hover {
        background: #6d28d9;
    }

    /* Preset Card & Dropdown Accents */
    .dts-cf-cluster-card.is-preset {
        border-color: #d8b4fe;
        background: #faf5ff;
    }
    .dts-cf-cluster-card.is-preset .dts-cf-cluster-name {
        color: #5b21b6;
    }
    .dts-cf-cluster-card.is-preset .dts-cf-cluster-count {
        background: #f3e8ff;
        color: #6d28d9;
    }
    .dts-cf-cluster-card.is-preset .dts-cf-cluster-chevron {
        color: #7c3aed;
    }
    .dts-cf-cluster-card.is-preset .dts-cf-cluster-members {
        border-top-color: #e9d5ff;
    }
    .dts-cf-preset-dd-pill {
        font-size: 10.5px;
        font-weight: 600;
        padding: 1px 6px;
        border-radius: 999px;
        background: #f3e8ff;
        color: #6d28d9;
        flex-shrink: 0;
    }
    .dts-cf-preset-scope-tag {
        font-size: 9.5px;
        font-weight: 600;
        padding: 1px 5px;
        border-radius: 4px;
        background: #f1f5f9;
        color: #64748b;
        flex-shrink: 0;
    }
    .dts-cf-preset-dd-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 4px;
        padding-right: 6px;
    }
    .dts-cf-preset-dd-row:hover {
        background: #f8fafc;
    }
    .dts-cf-preset-action-btn {
        border: none;
        background: transparent;
        color: #64748b;
        font-size: 11px;
        padding: 4px 5px;
        border-radius: 4px;
        cursor: pointer;
        flex-shrink: 0;
    }
    .dts-cf-preset-action-btn:hover {
        background: #e2e8f0;
        color: #0f172a;
    }
    .dts-cf-preset-action-btn.is-del:hover {
        background: #fee2e2;
        color: #dc2626;
    }

    /* Dark Mode Support */
    [data-theme="dark"] .dts-cf-preset-modal {
        background: #1e293b;
        border-color: #334155;
    }
    [data-theme="dark"] .dts-cf-preset-header,
    [data-theme="dark"] .dts-cf-preset-footer {
        background: #0f172a;
        border-color: #334155;
    }
    [data-theme="dark"] .dts-cf-preset-title,
    [data-theme="dark"] .dts-cf-preset-label {
        color: #f1f5f9;
    }
    [data-theme="dark"] .dts-cf-preset-sub {
        color: #94a3b8;
    }
    [data-theme="dark"] .dts-cf-preset-input {
        background: #0f172a;
        border-color: #475569;
        color: #f1f5f9;
    }
    [data-theme="dark"] .dts-cf-preset-office-list {
        background: #0f172a;
        border-color: #334155;
    }
    [data-theme="dark"] .dts-cf-preset-office-row {
        background: #1e293b;
        border-color: #334155;
    }
    [data-theme="dark"] .dts-cf-preset-office-row.is-checked {
        background: rgba(124, 58, 237, 0.2);
        border-color: rgba(167, 139, 250, 0.5);
    }
    [data-theme="dark"] .dts-cf-preset-code-badge {
        background: #0f172a;
        color: #c4b5fd;
    }
    [data-theme="dark"] .dts-cf-preset-office-name {
        color: #e2e8f0;
    }
    [data-theme="dark"] .dts-cf-preset-btn-cancel {
        background: #1e293b;
        border-color: #475569;
        color: #e2e8f0;
    }
    [data-theme="dark"] .dts-cf-cluster-card.is-preset {
        background: rgba(124, 58, 237, 0.16);
        border-color: rgba(167, 139, 250, 0.4);
    }
    [data-theme="dark"] .dts-cf-cluster-card.is-preset .dts-cf-cluster-name {
        color: #d8b4fe;
    }
    [data-theme="dark"] .dts-cf-cluster-card.is-preset .dts-cf-cluster-count {
        background: rgba(124, 58, 237, 0.35);
        color: #e9d5ff;
    }
    [data-theme="dark"] .dts-cf-preset-dd-row:hover {
        background: #1e293b;
    }
    [data-theme="dark"] .dts-cf-preset-scope-tag {
        background: #334155;
        color: #cbd5e1;
    }
</style>
