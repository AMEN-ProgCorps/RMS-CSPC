<?php
/**
 * Profile Manager - Patch Notes Volt Component
 *
 * Allows any authenticated user to browse system release notes and update logs
 * even after dismissing the floating Patch Notes widget.
 */

use App\Services\PatchNoteService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.profile')] #[Title('Profile Manager - Patch Notes')] class extends Component {
    public string $subsystemFilter = 'ALL';
    public string $search = '';

    public function mount(): void
    {
        $userId = Auth::id();
        if ($userId) {
            PatchNoteService::markLatestSeen($userId);
        }
    }

    public function setSubsystemFilter(string $code): void
    {
        $this->subsystemFilter = strtoupper(trim($code));
    }

    public function with(): array
    {
        $releases = PatchNoteService::getReleases($this->subsystemFilter === 'ALL' ? null : $this->subsystemFilter);

        if ($this->search !== '') {
            $q = strtolower(trim($this->search));
            $releases = array_values(array_filter($releases, function ($r) use ($q) {
                if (str_contains(strtolower($r['version']), $q)) return true;
                if (str_contains(strtolower($r['subsystem_code']), $q)) return true;
                if (str_contains(strtolower($r['subsystem_name']), $q)) return true;
                if (str_contains(strtolower($r['date']), $q)) return true;
                if (!empty($r['summary']) && str_contains(strtolower($r['summary']), $q)) return true;
                foreach ($r['categories'] as $cat) {
                    if (str_contains(strtolower($cat['name']), $q)) return true;
                    foreach ($cat['items'] as $item) {
                        if (
                            str_contains(strtolower($item['label'] ?? ''), $q)
                            || str_contains(strtolower($item['text'] ?? ''), $q)
                        ) {
                            return true;
                        }
                    }
                }
                return false;
            }));
        }

        return [
            'releases' => $releases,
            'latest' => PatchNoteService::getLatestRelease($this->subsystemFilter === 'ALL' ? null : $this->subsystemFilter),
        ];
    }
};
?>

@push('styles')
<style>
    .ppn-container {
        padding: 24px 32px;
        max-width: 1200px;
        margin: 0 auto;
        display: flex;
        flex-direction: column;
        gap: 20px;
        font-family: 'Inter', system-ui, -apple-system, sans-serif;
    }

    .ppn-header {
        display: flex;
        justify-content: space-between;
        align-items: flex-start;
        flex-wrap: wrap;
        gap: 14px;
    }

    .ppn-title-area h1 {
        font-size: 1.5rem;
        font-weight: 700;
        color: #0f172a;
        display: flex;
        align-items: center;
        gap: 10px;
        margin: 0 0 4px 0;
    }

    .ppn-title-area p {
        font-size: 0.88rem;
        color: #64748b;
        margin: 0;
    }

    .ppn-meta-summary {
        display: flex;
        align-items: center;
        gap: 12px;
        font-size: 0.84rem;
        color: #64748b;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        padding: 8px 14px;
        border-radius: 10px;
    }

    .ppn-actions-bar {
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
        flex-wrap: wrap;
    }

    .ppn-filter-group {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }

    .ppn-filter-pill {
        border: 1px solid #cbd5e1;
        background: #ffffff;
        color: #475569;
        font-size: 0.78rem;
        font-weight: 600;
        padding: 6px 13px;
        border-radius: 99px;
        cursor: pointer;
        transition: all 0.15s ease;
    }

    .ppn-filter-pill:hover {
        background: #f1f5f9;
        border-color: #94a3b8;
    }

    .ppn-filter-pill.active {
        background: #003699;
        color: #ffffff;
        border-color: #003699;
    }

    .ppn-search-box {
        position: relative;
        min-width: 260px;
        max-width: 380px;
        flex: 1;
    }

    .ppn-search-box input {
        width: 100%;
        padding: 9px 12px 9px 36px;
        border: 1.5px solid #cbd5e1;
        border-radius: 8px;
        font-size: 0.85rem;
        color: #0f172a;
        outline: none;
        background: #ffffff;
        box-sizing: border-box;
        transition: border-color 0.15s;
    }

    .ppn-search-box input:focus {
        border-color: #003699;
        box-shadow: 0 0 0 3px rgba(0, 54, 153, 0.08);
    }

    .ppn-search-icon {
        position: absolute;
        left: 12px;
        top: 50%;
        transform: translateY(-50%);
        color: #94a3b8;
        font-size: 0.85rem;
    }

    .ppn-releases-grid {
        display: flex;
        flex-direction: column;
        gap: 18px;
    }

    .ppn-release-card {
        background: #ffffff;
        border-radius: 14px;
        border: 1px solid #e2e8f0;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.03);
        overflow: hidden;
    }

    .ppn-release-header {
        background: #f8fafc;
        padding: 14px 20px;
        border-bottom: 1px solid #e2e8f0;
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
    }

    .ppn-ver-group {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }

    .ppn-sub-tag {
        font-size: 0.72rem;
        font-weight: 700;
        padding: 3px 8px;
        border-radius: 6px;
        letter-spacing: 0.04em;
        background: #ecfdf5;
        color: #065f46;
    }
    .ppn-sub-tag.sub-dts { background: #e0e7ff; color: #3730a3; }
    .ppn-sub-tag.sub-rdp { background: #e0f2fe; color: #0369a1; }
    .ppn-sub-tag.sub-dcs { background: #f3e8ff; color: #6b21a8; }
    .ppn-sub-tag.sub-admin { background: #f1f5f9; color: #334155; }
    .ppn-sub-tag.sub-profile { background: #fef3c7; color: #92400e; }
    .ppn-sub-tag.sub-chatify { background: #ccfbf1; color: #115e59; }

    .ppn-ver-tag {
        font-size: 1.05rem;
        font-weight: 800;
        color: #0f172a;
        font-family: monospace;
    }

    .ppn-latest-badge {
        background: #10b981;
        color: #ffffff;
        font-size: 0.7rem;
        font-weight: 700;
        text-transform: uppercase;
        padding: 3px 8px;
        border-radius: 99px;
        letter-spacing: 0.05em;
    }

    .ppn-date-tag {
        font-size: 0.82rem;
        color: #64748b;
        display: flex;
        align-items: center;
        gap: 6px;
    }

    .ppn-release-body {
        padding: 18px 22px;
        display: flex;
        flex-direction: column;
        gap: 16px;
    }

    .ppn-release-summary {
        font-size: 0.88rem;
        color: #334155;
        line-height: 1.5;
        background: #eff6ff;
        border-left: 3px solid #3b82f6;
        padding: 10px 14px;
        border-radius: 6px;
    }

    .ppn-categories-list {
        display: flex;
        flex-direction: column;
        gap: 14px;
    }

    .ppn-cat-block {
        display: flex;
        flex-direction: column;
        gap: 8px;
    }

    .ppn-cat-chip {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        padding: 3px 9px;
        border-radius: 6px;
        letter-spacing: 0.04em;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }

    .ppn-cat-chip.added { background: #dcfce7; color: #15803d; }
    .ppn-cat-chip.fixed { background: #fef3c7; color: #b45309; }
    .ppn-cat-chip.changed { background: #e0f2fe; color: #0369a1; }
    .ppn-cat-chip.security { background: #f3e8ff; color: #7e22ce; }
    .ppn-cat-chip.deprecated { background: #fee2e2; color: #b91c1c; }
    .ppn-cat-chip.removed { background: #f1f5f9; color: #475569; }
    .ppn-cat-chip.info { background: #f1f5f9; color: #334155; }

    .ppn-items-list {
        list-style: none;
        padding: 0;
        margin: 0;
        display: flex;
        flex-direction: column;
        gap: 6px;
    }

    .ppn-item-row {
        display: flex;
        align-items: flex-start;
        gap: 8px;
        font-size: 0.85rem;
        color: #1e293b;
        line-height: 1.5;
    }

    .ppn-item-dot {
        color: #94a3b8;
    }

    .ppn-item-label {
        font-weight: 700;
        color: #0f172a;
    }

    .ppn-empty-card {
        background: #ffffff;
        border-radius: 12px;
        border: 1.5px dashed #cbd5e1;
        padding: 48px;
        text-align: center;
        color: #64748b;
    }

    /* Dark Mode */
    [data-theme="dark"] .ppn-title-area h1,
    [data-theme="dark"] .ppn-ver-tag,
    [data-theme="dark"] .ppn-item-label {
        color: #f8fafc;
    }

    [data-theme="dark"] .ppn-title-area p,
    [data-theme="dark"] .ppn-date-tag,
    [data-theme="dark"] .ppn-meta-summary {
        color: #94a3b8;
    }

    [data-theme="dark"] .ppn-meta-summary {
        background: #1e293b;
        border-color: #334155;
    }

    [data-theme="dark"] .ppn-filter-pill {
        background: #1e293b;
        border-color: #334155;
        color: #cbd5e1;
    }

    [data-theme="dark"] .ppn-filter-pill:hover {
        background: #334155;
    }

    [data-theme="dark"] .ppn-filter-pill.active {
        background: #2563eb;
        border-color: #3b82f6;
        color: #ffffff;
    }

    [data-theme="dark"] .ppn-search-box input {
        background: #1e293b;
        border-color: #334155;
        color: #f8fafc;
    }

    [data-theme="dark"] .ppn-release-card,
    [data-theme="dark"] .ppn-empty-card {
        background: #1e293b;
        border-color: #334155;
    }

    [data-theme="dark"] .ppn-release-header {
        background: #162032;
        border-bottom-color: #334155;
    }

    [data-theme="dark"] .ppn-item-row {
        color: #cbd5e1;
    }

    [data-theme="dark"] .ppn-release-summary {
        background: rgba(59, 130, 246, 0.14);
        border-left-color: #60a5fa;
        color: #bfdbfe;
    }
</style>
@endpush

<div class="ppn-container">
    <div class="ppn-header">
        <div class="ppn-title-area">
            <h1>
                <i class="fa-solid fa-sparkles" style="color: #003699;"></i>
                System Patch Notes &amp; Release History
            </h1>
            <p>Browse all updates, new features, improvements, and bug fixes across every RMS subsystem.</p>
        </div>

        <div class="ppn-meta-summary">
            <span>Releases: <strong>{{ count($releases) }}</strong></span>
            @if($latest)
                <span>&bull;</span>
                <span>Latest: <strong style="color: #10b981;">[{{ $latest['subsystem_code'] }} {{ $latest['version'] }}]</strong></span>
            @endif
        </div>
    </div>

    <div class="ppn-actions-bar">
        <div class="ppn-filter-group">
            <button type="button" class="ppn-filter-pill {{ $subsystemFilter === 'ALL' ? 'active' : '' }}" wire:click="setSubsystemFilter('ALL')">All Subsystems</button>
            <button type="button" class="ppn-filter-pill {{ $subsystemFilter === 'DTS' ? 'active' : '' }}" wire:click="setSubsystemFilter('DTS')">DTS</button>
            <button type="button" class="ppn-filter-pill {{ $subsystemFilter === 'RDP' ? 'active' : '' }}" wire:click="setSubsystemFilter('RDP')">RDP</button>
            <button type="button" class="ppn-filter-pill {{ $subsystemFilter === 'DCS' ? 'active' : '' }}" wire:click="setSubsystemFilter('DCS')">DCS</button>
            <button type="button" class="ppn-filter-pill {{ $subsystemFilter === 'ADMIN' ? 'active' : '' }}" wire:click="setSubsystemFilter('ADMIN')">Admin</button>
            <button type="button" class="ppn-filter-pill {{ $subsystemFilter === 'PROFILE' ? 'active' : '' }}" wire:click="setSubsystemFilter('PROFILE')">Profile</button>
            <button type="button" class="ppn-filter-pill {{ $subsystemFilter === 'CHATIFY' ? 'active' : '' }}" wire:click="setSubsystemFilter('CHATIFY')">Chatify</button>
        </div>

        <div class="ppn-search-box">
            <i class="fa-solid fa-magnifying-glass ppn-search-icon"></i>
            <input
                type="text"
                wire:model.live.debounce.250ms="search"
                placeholder="Search versions, features, or bug fixes..."
            >
        </div>
    </div>

    <div class="ppn-releases-grid">
        @forelse($releases as $rel)
            <div class="ppn-release-card">
                <div class="ppn-release-header">
                    <div class="ppn-ver-group">
                        <span class="ppn-sub-tag sub-{{ strtolower($rel['subsystem_code']) }}">
                            {{ $rel['subsystem_name'] }}
                        </span>
                        <span class="ppn-ver-tag">{{ $rel['version'] }}</span>
                        @if($rel['is_latest'])
                            <span class="ppn-latest-badge">Latest</span>
                        @endif
                    </div>
                    <div class="ppn-date-tag">
                        <i class="fa-regular fa-calendar"></i>
                        <span>{{ $rel['date'] ?: 'Current Release' }}</span>
                    </div>
                </div>

                <div class="ppn-release-body">
                    @if(!empty($rel['summary']))
                        <div class="ppn-release-summary">
                            {{ $rel['summary'] }}
                        </div>
                    @endif

                    <div class="ppn-categories-list">
                        @foreach($rel['categories'] as $cat)
                            <div class="ppn-cat-block">
                                <div>
                                    <span class="ppn-cat-chip {{ $cat['type'] }}">
                                        @if($cat['type'] === 'added') <i class="fa-solid fa-plus"></i>
                                        @elseif($cat['type'] === 'fixed') <i class="fa-solid fa-wrench"></i>
                                        @elseif($cat['type'] === 'changed') <i class="fa-solid fa-arrows-rotate"></i>
                                        @elseif($cat['type'] === 'security') <i class="fa-solid fa-shield"></i>
                                        @endif
                                        {{ $cat['name'] }}
                                    </span>
                                </div>
                                <ul class="ppn-items-list">
                                    @foreach($cat['items'] as $item)
                                        <li class="ppn-item-row">
                                            <span class="ppn-item-dot">&bull;</span>
                                            <div>
                                                @if(!empty($item['label']))
                                                    <strong class="ppn-item-label">{{ $item['label'] }}:</strong>
                                                @endif
                                                <span>{{ $item['text'] }}</span>
                                            </div>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        @empty
            <div class="ppn-empty-card">
                <i class="fa-solid fa-code-commit" style="font-size: 2rem; color: #94a3b8; margin-bottom: 12px;"></i>
                <p style="margin: 0; font-weight: 600;">No patch notes match your filter or search.</p>
            </div>
        @endforelse
    </div>
</div>
