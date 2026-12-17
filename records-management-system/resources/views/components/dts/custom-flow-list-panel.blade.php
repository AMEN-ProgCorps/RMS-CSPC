{{-- Side-by-side panel listing user-created Custom Flows inside the Custom Flow modal --}}
@php
    $cfListSearchLower = strtolower(trim($customFlowListSearch ?? ''));
    $filteredUserCustomFlows = collect($userCustomFlows ?? [])->filter(function ($cf) use ($cfListSearchLower) {
        if ($cfListSearchLower === '') {
            return true;
        }
        $nameMatch = str_contains(strtolower($cf['flow_name'] ?? ''), $cfListSearchLower);
        $stepMatch = collect($cf['steps'] ?? [])->contains(fn ($s) => str_contains(strtolower((string) $s), $cfListSearchLower));
        return $nameMatch || $stepMatch;
    })->values();
@endphp

<div class="dts-cf-flowlist-card">
    <!-- Header -->
    <div class="dts-cf-flowlist-header">
        <div style="display: flex; align-items: center; gap: 8px; min-width: 0;">
            <div class="dts-cf-flowlist-icon">
                <i class="fa-solid fa-list-check" style="font-size: 13px;"></i>
            </div>
            <div style="min-width: 0;">
                <h3 class="dts-cf-flowlist-title">My Custom Flows</h3>
                <span class="dts-cf-flowlist-sub">Select a flow to edit or remove</span>
            </div>
        </div>
        <span class="dts-cf-flowlist-count">{{ count($userCustomFlows ?? []) }}</span>
    </div>

    <!-- Search -->
    <div style="padding: 12px 16px 10px 16px; flex-shrink: 0; border-bottom: 1px solid #f1f5f9;">
        <input
            type="text"
            wire:model.live.debounce.150ms="customFlowListSearch"
            placeholder="Search your custom flows..."
            class="dts-cf-flowlist-search"
        >
    </div>

    <!-- Scrollable List -->
    <div class="dts-cf-flowlist-body">
        @forelse($filteredUserCustomFlows as $cf)
            @php
                $isEditingThis = ($editingCustomFlowId ?? null) === ($cf['id'] ?? null);
                $scopeLabel = ($cf['flow_for'] ?? 'office') === 'user' ? 'Only Me' : 'My Office';
            @endphp
            <div class="dts-cf-flowlist-item {{ $isEditingThis ? 'is-editing' : '' }}">
                <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 8px;">
                    <div style="min-width: 0; flex: 1;">
                        <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                            <span class="dts-cf-flowlist-name">{{ $cf['flow_name'] }}</span>
                            <span class="dts-cf-flowlist-scope">{{ $scopeLabel }}</span>
                            @if($isEditingThis)
                                <span class="dts-cf-flowlist-editing-pill">Editing</span>
                            @endif
                        </div>
                        <div class="dts-cf-flowlist-steps">
                            @foreach($cf['steps'] ?? [] as $sIdx => $stepCode)
                                <span class="dts-cf-flowlist-step-chip">{{ $stepCode }}</span>@if($sIdx < count($cf['steps']) - 1)<i class="fa-solid fa-arrow-right" style="font-size: 9px; color: #94a3b8;"></i>@endif
                            @endforeach
                        </div>
                    </div>

                    <div style="display: inline-flex; align-items: center; gap: 4px; flex-shrink: 0;">
                        <button
                            type="button"
                            wire:click="editCustomFlow({{ $cf['id'] }})"
                            class="dts-cf-flowlist-btn is-edit"
                            title="Edit flow"
                        >
                            <i class="fa-solid fa-pen"></i>
                        </button>
                        <button
                            type="button"
                            wire:click="deleteCustomFlow({{ $cf['id'] }})"
                            wire:confirm="Delete custom flow '{{ $cf['flow_name'] }}'?"
                            class="dts-cf-flowlist-btn is-del"
                            title="Delete flow"
                        >
                            <i class="fa-solid fa-trash-can"></i>
                        </button>
                    </div>
                </div>
            </div>
        @empty
            <div class="dts-cf-flowlist-empty">
                <i class="fa-solid fa-folder-open" style="font-size: 22px; color: #cbd5e1; margin-bottom: 8px; display: block;"></i>
                @if($cfListSearchLower !== '')
                    No custom flows match "{{ $customFlowListSearch }}".
                @else
                    You haven't created any custom flows for this document type yet.
                @endif
            </div>
        @endforelse
    </div>
</div>

<style>
    .dts-custom-flow-dual-wrap {
        display: flex;
        align-items: stretch;
        justify-content: center;
        gap: 16px;
        width: 100%;
        max-width: 1020px;
        max-height: 90vh;
    }
    .dts-cf-flowlist-card {
        background: #ffffff;
        border-radius: 16px;
        width: 360px;
        max-width: 100%;
        box-shadow: 0 20px 25px -5px rgba(0, 0, 0, 0.1), 0 10px 10px -5px rgba(0, 0, 0, 0.04);
        display: flex;
        flex-direction: column;
        overflow: hidden;
        border: 1px solid #e2e8f0;
        animation: modalEnter 0.3s ease-out;
        flex-shrink: 0;
    }
    .dts-cf-flowlist-header {
        padding: 18px 20px;
        border-bottom: 1px solid #f1f5f9;
        display: flex;
        justify-content: space-between;
        align-items: center;
        background: #fafafa;
        flex-shrink: 0;
    }
    .dts-cf-flowlist-icon {
        width: 32px;
        height: 32px;
        border-radius: 8px;
        background: #eff6ff;
        color: #2563eb;
        display: flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }
    .dts-cf-flowlist-title {
        margin: 0;
        font-size: 15px;
        font-weight: 700;
        color: #0f172a;
    }
    .dts-cf-flowlist-sub {
        font-size: 11px;
        color: #64748b;
    }
    .dts-cf-flowlist-count {
        font-size: 11.5px;
        font-weight: 700;
        padding: 2px 9px;
        border-radius: 999px;
        background: #dbeafe;
        color: #1d4ed8;
        flex-shrink: 0;
    }
    .dts-cf-flowlist-search {
        width: 100%;
        height: 34px;
        padding: 6px 10px;
        border: 1.5px solid #cbd5e1;
        border-radius: 8px;
        font-size: 12.5px;
        outline: none;
        background: #ffffff;
        color: #0f172a;
        box-sizing: border-box;
    }
    .dts-cf-flowlist-search:focus {
        border-color: #3b82f6;
    }
    .dts-cf-flowlist-body {
        padding: 12px 16px 16px 16px;
        display: flex;
        flex-direction: column;
        gap: 8px;
        overflow-y: auto;
        flex: 1;
        min-height: 0;
        max-height: 490px;
    }
    .dts-cf-flowlist-item {
        padding: 10px 12px;
        border-radius: 10px;
        border: 1.5px solid #e2e8f0;
        background: #ffffff;
        transition: border-color 0.15s, background 0.15s;
    }
    .dts-cf-flowlist-item:hover {
        border-color: #93c5fd;
        background: #f8fafc;
    }
    .dts-cf-flowlist-item.is-editing {
        border-color: #2563eb;
        background: #eff6ff;
    }
    .dts-cf-flowlist-name {
        font-size: 13px;
        font-weight: 700;
        color: #1e293b;
        word-break: break-word;
    }
    .dts-cf-flowlist-scope {
        font-size: 10px;
        font-weight: 600;
        padding: 1px 6px;
        border-radius: 4px;
        background: #f1f5f9;
        color: #64748b;
    }
    .dts-cf-flowlist-editing-pill {
        font-size: 10px;
        font-weight: 700;
        padding: 1px 6px;
        border-radius: 999px;
        background: #2563eb;
        color: #ffffff;
    }
    .dts-cf-flowlist-steps {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 4px;
        margin-top: 6px;
    }
    .dts-cf-flowlist-step-chip {
        font-size: 10.5px;
        font-weight: 600;
        padding: 1px 6px;
        border-radius: 4px;
        background: #f1f5f9;
        color: #334155;
    }
    .dts-cf-flowlist-btn {
        border: none;
        background: transparent;
        width: 26px;
        height: 26px;
        border-radius: 6px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 11.5px;
        cursor: pointer;
        transition: background 0.15s, color 0.15s;
    }
    .dts-cf-flowlist-btn.is-edit {
        color: #2563eb;
    }
    .dts-cf-flowlist-btn.is-edit:hover {
        background: #dbeafe;
    }
    .dts-cf-flowlist-btn.is-del {
        color: #ef4444;
    }
    .dts-cf-flowlist-btn.is-del:hover {
        background: #fee2e2;
    }
    .dts-cf-flowlist-empty {
        text-align: center;
        padding: 36px 16px;
        border: 2px dashed #e2e8f0;
        border-radius: 12px;
        color: #94a3b8;
        font-size: 12.5px;
        line-height: 1.5;
    }
    @media (max-width: 960px) {
        .dts-custom-flow-dual-wrap {
            flex-direction: column;
            align-items: center;
            overflow-y: auto;
        }
        .dts-cf-flowlist-card {
            width: 100%;
            max-width: 620px;
        }
    }
    [data-theme="dark"] .dts-cf-flowlist-card {
        background: #1e293b;
        border-color: #334155;
    }
    [data-theme="dark"] .dts-cf-flowlist-header {
        background: #0f172a;
        border-bottom-color: #334155;
    }
    [data-theme="dark"] .dts-cf-flowlist-title,
    [data-theme="dark"] .dts-cf-flowlist-name {
        color: #f1f5f9;
    }
    [data-theme="dark"] .dts-cf-flowlist-sub {
        color: #94a3b8;
    }
    [data-theme="dark"] .dts-cf-flowlist-search {
        background: #0f172a;
        border-color: #475569;
        color: #f1f5f9;
    }
    [data-theme="dark"] .dts-cf-flowlist-item {
        background: #0f172a;
        border-color: #334155;
    }
    [data-theme="dark"] .dts-cf-flowlist-item.is-editing {
        background: rgba(37, 99, 235, 0.18);
        border-color: #3b82f6;
    }
    [data-theme="dark"] .dts-cf-flowlist-step-chip,
    [data-theme="dark"] .dts-cf-flowlist-scope {
        background: #1e293b;
        color: #cbd5e1;
    }
</style>
