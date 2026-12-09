<?php

use App\Services\PatchNoteService;
use Livewire\Volt\Component;

new class extends Component {
    public bool $open = false;
    public bool $showFab = false;
    public int $unseenCount = 0;
    public string $selectedSubsystem = '';
    public string $subsystemFilter = 'ALL';
    public array $widgetReleaseKeys = [];

    public function mount(): void
    {
        $userId = auth()->id();
        if ($userId) {
            $unseen = PatchNoteService::getUnseenReleases($userId);
            $this->unseenCount = count($unseen);
            $this->showFab = PatchNoteService::shouldShowWidgetFab($userId);

            if (!empty($unseen)) {
                $this->widgetReleaseKeys = array_values(array_filter(array_column($unseen, 'release_key')));
                session(['rms_patch_widget_session_release_keys' => $this->widgetReleaseKeys]);
            } else {
                $sessionKeys = session('rms_patch_widget_session_release_keys', []);
                $this->widgetReleaseKeys = is_array($sessionKeys) ? array_values($sessionKeys) : [];

                // Ensure the newest release (e.g. a newly added DCS release) is never hidden by stale session keys
                $latest = PatchNoteService::getLatestRelease();
                if (!empty($latest['release_key']) && !in_array($latest['release_key'], $this->widgetReleaseKeys, true)) {
                    array_unshift($this->widgetReleaseKeys, $latest['release_key']);
                    session(['rms_patch_widget_session_release_keys' => $this->widgetReleaseKeys]);
                }
            }
        }

        if (empty($this->widgetReleaseKeys)) {
            $latest = PatchNoteService::getLatestRelease();
            if (!empty($latest['release_key'])) {
                $this->widgetReleaseKeys = [$latest['release_key']];
            }
        }
    }

    public function selectSubsystem(string $code): void
    {
        $this->selectedSubsystem = strtoupper(trim($code));
    }

    public function setSubsystem(string $code): void
    {
        $code = strtoupper(trim($code));
        $this->subsystemFilter = 'ALL';
        $matching = PatchNoteService::getReleases($code === 'ALL' ? null : $code);
        if (!empty($matching)) {
            $key = $matching[0]['release_key'];
            if (!in_array($key, $this->widgetReleaseKeys, true)) {
                array_unshift($this->widgetReleaseKeys, $key);
            }
            $this->selectedSubsystem = $matching[0]['subsystem_code'] ?: 'ALL';
        }
    }

    public function markSeen(): void
    {
        $userId = auth()->id();
        if ($userId && $this->unseenCount > 0) {
            PatchNoteService::markLatestSeen($userId);
            session([
                'rms_patch_widget_session_active' => true,
                'rms_patch_widget_session_release_keys' => $this->widgetReleaseKeys,
            ]);
            $this->unseenCount = 0;
            $this->showFab = true;
        }
    }

    public function with(): array
    {
        $allReleases = PatchNoteService::getReleases($this->subsystemFilter === 'ALL' ? null : $this->subsystemFilter);

        if (!empty($this->widgetReleaseKeys)) {
            $allowed = array_flip($this->widgetReleaseKeys);
            $releases = array_values(array_filter(
                $allReleases,
                fn($r) => isset($allowed[$r['release_key'] ?? ''])
            ));
        } else {
            $releases = !empty($allReleases) ? [$allReleases[0]] : [];
        }

        $subsystemTabs = [];
        foreach ($releases as $r) {
            $code = strtoupper(trim((string) ($r['subsystem_code'] ?? 'ALL'))) ?: 'ALL';
            if (!isset($subsystemTabs[$code])) {
                $subsystemTabs[$code] = [
                    'code' => $code,
                    'name' => (string) ($r['subsystem_name'] ?? $code),
                    'latest_version' => (string) ($r['version'] ?? ''),
                    'count' => 0,
                    'has_latest' => false,
                    'releases' => [],
                ];
            }
            $subsystemTabs[$code]['releases'][] = $r;
            $subsystemTabs[$code]['count']++;
            if (!empty($r['is_latest'])) {
                $subsystemTabs[$code]['has_latest'] = true;
            }
        }

        if ($this->selectedSubsystem === '' || !isset($subsystemTabs[$this->selectedSubsystem])) {
            $firstTab = array_key_first($subsystemTabs);
            $this->selectedSubsystem = $firstTab !== null ? (string) $firstTab : '';
        }

        $activeReleases = $this->selectedSubsystem !== '' && isset($subsystemTabs[$this->selectedSubsystem])
            ? $subsystemTabs[$this->selectedSubsystem]['releases']
            : [];

        return [
            'releases' => $releases,
            'subsystemTabs' => $subsystemTabs,
            'activeReleases' => $activeReleases,
        ];
    }
};
?>

<div>
<div
    x-data="{
        isOpen: @entangle('open'),
        isMaximized: false,
        unseenCount: @entangle('unseenCount'),
        searchQuery: '',
        fabRight: 160,
        computeFabPosition() {
            const hasMessify = !!document.getElementById('messify-global-widget');
            const hasScanner = !!document.getElementById('rms-scanner-fab-btn');
            const count = (hasMessify ? 1 : 0) + (hasScanner ? 1 : 0);
            this.fabRight = 24 + (count * 68);
        },
        init() {
            this.computeFabPosition();
            setTimeout(() => this.computeFabPosition(), 350);
            this.$watch('isOpen', val => {
                if (val) {
                    document.body.classList.add('patch-widget-open');
                    window.dispatchEvent(new CustomEvent('rms-widget-opened', { detail: { widget: 'patch-logs' } }));
                    if (typeof window.closeMessifyWidget === 'function') {
                        window.closeMessifyWidget();
                    }
                    if (this.unseenCount > 0) {
                        this.unseenCount = 0;
                        $wire.markSeen();
                    }
                } else {
                    document.body.classList.remove('patch-widget-open');
                    window.dispatchEvent(new CustomEvent('rms-widget-closed', { detail: { widget: 'patch-logs' } }));
                }
            });
        },
        toggleWidget() {
            this.isOpen = !this.isOpen;
        },
        toggleMaximize() {
            this.isMaximized = !this.isMaximized;
        },
        closeWidget() {
            this.isOpen = false;
            this.isMaximized = false;
        },
        matchesSearch(text, label) {
            if (!this.searchQuery || this.searchQuery.trim() === '') return true;
            var q = this.searchQuery.toLowerCase().trim();
            var hay = ((label || '') + ' ' + (text || '')).toLowerCase();
            return hay.indexOf(q) !== -1;
        },
        categoryHasMatches(items) {
            if (!this.searchQuery || this.searchQuery.trim() === '') return true;
            if (!Array.isArray(items) || items.length === 0) return false;
            return items.some(it => this.matchesSearch(it.text || '', it.label || ''));
        },
        releaseHasMatches(categories) {
            if (!this.searchQuery || this.searchQuery.trim() === '') return true;
            if (!Array.isArray(categories) || categories.length === 0) return false;
            return categories.some(cat => this.categoryHasMatches(cat.items || []));
        }
    }"
    x-on:open-patch-logs.window="
        isOpen = true;
        if ($event.detail && $event.detail.subsystem) {
            $wire.setSubsystem($event.detail.subsystem);
        }
    "
    x-on:rms-open-patch-logs.window="
        isOpen = true;
        if ($event.detail && $event.detail.subsystem) {
            $wire.setSubsystem($event.detail.subsystem);
        }
    "
    x-on:rms-widget-opened.window="if ($event.detail && ($event.detail.widget || (Array.isArray($event.detail) ? $event.detail[0]?.widget : null)) !== 'patch-logs' && isOpen) { isOpen = false; }"
    x-on:scanner-modal-opened.window="if (isOpen) { isOpen = false; }"
>
    @auth
    @if($showFab)
    @unless(request()->routeIs('login', 'track-document', 'tracked') || request()->is('/', 'track-document', 'tracked'))
        <!-- Floating Patch Notes Launcher FAB (Docked beside Scanner & Chatify) -->
        <div
            id="rms-patch-fab-wrap"
            class="rms-patch-fab-wrap"
            :style="'right: ' + fabRight + 'px;'"
        >
            <span
                x-show="unseenCount > 0"
                x-cloak
                class="rms-patch-fab-badge"
                x-text="unseenCount > 99 ? '99+' : unseenCount"
            ></span>

            <button
                type="button"
                id="rms-patch-fab-btn"
                class="rms-patch-fab"
                :class="{ 'is-active': isOpen }"
                @click.stop="toggleWidget()"
                aria-label="Toggle Patch Notes"
                :title="isOpen ? 'Close Patch Notes' : (unseenCount > 0 ? unseenCount + ' new release note(s)' : 'Patch Notes & Release Updates')"
            >
                <span class="rms-patch-fab-icon" aria-hidden="true">
                    <!-- Release Notes / Sparkles Icon -->
                    <svg x-show="!isOpen" xmlns="http://www.w3.org/2000/svg" width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.1" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                        <polyline points="14 2 14 8 20 8"></polyline>
                        <line x1="16" y1="13" x2="8" y2="13"></line>
                        <line x1="16" y1="17" x2="8" y2="17"></line>
                        <polyline points="10 9 9 9 8 9"></polyline>
                    </svg>
                    <!-- Close Icon -->
                    <svg x-show="isOpen" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="display: none;">
                        <line x1="18" y1="6" x2="6" y2="18"></line>
                        <line x1="6" y1="6" x2="18" y2="18"></line>
                    </svg>
                </span>
            </button>
        </div>
    @endunless
    @endif
    @endauth

    <!-- Patch Notes Card (anchored above bottom-right FABs) -->
    <div
        x-show="isOpen"
        x-cloak
        class="rms-pw"
        :class="{ 'is-maximized': isMaximized }"
        role="dialog"
        aria-modal="true"
        aria-labelledby="rms-patch-title"
        @click.outside="closeWidget()"
        @keydown.escape.window="if (isOpen) closeWidget()"
    >
        <!-- Header -->
        <div class="rms-pw-head">
            <div class="rms-pw-head-icon">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 3l1.9 5.1L19 10l-5.1 1.9L12 17l-1.9-5.1L5 10l5.1-1.9L12 3z"/>
                    <path d="M19 3v4M21 5h-4M5 17v4M7 19H3"/>
                </svg>
            </div>
            <div class="rms-pw-head-text">
                <h3 id="rms-patch-title">What's New</h3>
                <p>{{ count($releases) }} {{ \Illuminate\Support\Str::plural('release', count($releases)) }} &middot; updates, fixes &amp; improvements</p>
            </div>
            <div style="display: flex; align-items: center; gap: 6px; flex-shrink: 0;">
                <button type="button" @click="toggleMaximize()" :title="isMaximized ? 'Restore Normal Size' : 'Expand Patch Notes'" class="rms-pw-x" :aria-label="isMaximized ? 'Restore Normal Size' : 'Expand Patch Notes'">
                    <svg x-show="!isMaximized" width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M4 8V4m0 0h4M4 4l5 5m11-5h-4m4 0v4m0-4l-5 5M4 16v4m0 0h4m-4 0l5-5m11 5l-5-5m5 5v-4m0 4h-4"/></svg>
                    <svg x-show="isMaximized" x-cloak width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.2" d="M9 3H5a2 2 0 00-2 2v4m0 6v4a2 2 0 002 2h4m6 0h4a2 2 0 002-2v-4m0-6V5a2 2 0 00-2-2h-4"/></svg>
                </button>
                <button type="button" @click="closeWidget()" title="Close" class="rms-pw-x" aria-label="Close">
                    <svg width="14" height="14" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>
        </div>

        <!-- Subsystem picker + search -->
        <div class="rms-pw-toolbar">
            <div class="rms-pw-versions">
                @forelse($subsystemTabs as $tab)
                    <button
                        type="button"
                        class="rms-pw-ver {{ $selectedSubsystem === $tab['code'] ? 'is-active' : '' }}"
                        wire:click="selectSubsystem('{{ $tab['code'] }}')"
                        title="{{ $tab['name'] }} ({{ $tab['latest_version'] }})"
                    >
                        <span class="rms-pw-ver-sub">{{ $tab['code'] }}</span>
                        @if(!empty($tab['latest_version']))
                            <span>{{ $tab['latest_version'] }}</span>
                        @endif
                        @if($tab['count'] > 1)
                            <span class="rms-pw-ver-count" title="{{ $tab['count'] }} releases">{{ $tab['count'] }}</span>
                        @endif
                        @if($tab['has_latest'])<span class="rms-pw-dot" title="Latest"></span>@endif
                    </button>
                @empty
                    <span class="rms-pw-muted">No new releases.</span>
                @endforelse
            </div>
            <label class="rms-pw-search">
                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" style="flex-shrink: 0;">
                    <circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/>
                </svg>
                <input type="text" x-model="searchQuery" placeholder="Search changes...">
                <button type="button" x-show="searchQuery.length > 0" x-cloak @click.prevent="searchQuery = ''" aria-label="Clear search">&times;</button>
            </label>
        </div>

        <!-- Body (all unseen versions for selected subsystem on one scrollable page) -->
        <div class="rms-pw-body">
            @forelse($activeReleases as $relIdx => $rel)
                <div
                    wire:key="pw-rel-{{ $rel['release_key'] }}"
                    x-data="{ expanded: {{ $relIdx === 0 ? 'true' : 'false' }} }"
                    class="rms-pw-release-block {{ $relIdx > 0 ? 'has-divider' : '' }}"
                    x-show="releaseHasMatches(@js($rel['categories']))"
                >
                    <button
                        type="button"
                        class="rms-pw-hero is-collapsible"
                        @click="expanded = !expanded"
                        :aria-expanded="(expanded || (searchQuery && searchQuery.trim() !== '')).toString()"
                    >
                        <div class="rms-pw-hero-top">
                            <span class="rms-pw-sub sub-{{ strtolower($rel['subsystem_code']) }}">{{ $rel['subsystem_name'] }}</span>
                            @if($rel['is_latest'])<span class="rms-pw-latest">Latest</span>@endif
                            <span class="rms-pw-chevron" :class="{ 'is-open': expanded || (searchQuery && searchQuery.trim() !== '') }" aria-hidden="true">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round">
                                    <polyline points="6 9 12 15 18 9"></polyline>
                                </svg>
                            </span>
                        </div>
                        <div class="rms-pw-hero-row">
                            <span class="rms-pw-hero-ver">{{ $rel['version'] }}</span>
                            <span class="rms-pw-hero-date" style="display: inline-flex; align-items: center; gap: 5px;">
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/><line x1="16" y1="2" x2="16" y2="6"/><line x1="8" y1="2" x2="8" y2="6"/><line x1="3" y1="10" x2="21" y2="10"/>
                                </svg>
                                {{ $rel['date'] ?: 'Current version' }}
                            </span>
                        </div>
                        @if(!empty($rel['summary']))
                            <p class="rms-pw-hero-summary">{{ $rel['summary'] }}</p>
                        @endif
                    </button>

                    <div class="rms-pw-release-content" x-show="expanded || (searchQuery && searchQuery.trim() !== '')" x-cloak>
                    @forelse($rel['categories'] as $cat)
                        <div class="rms-pw-section" x-show="categoryHasMatches(@js($cat['items']))">
                            <div class="rms-pw-section-head {{ $cat['type'] }}">
                                <span class="rms-pw-section-ico">
                                    @if($cat['type'] === 'added')
                                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                    @elseif($cat['type'] === 'fixed')
                                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76z"/></svg>
                                    @elseif($cat['type'] === 'changed')
                                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="23 4 23 10 17 10"/><polyline points="1 20 1 14 7 14"/><path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"/></svg>
                                    @elseif($cat['type'] === 'security')
                                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
                                    @elseif($cat['type'] === 'removed')
                                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="5" y1="12" x2="19" y2="12"/></svg>
                                    @else
                                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/></svg>
                                    @endif
                                </span>
                                <span class="rms-pw-section-name">{{ $cat['name'] }}</span>
                                <span class="rms-pw-section-count">{{ count($cat['items']) }}</span>
                            </div>
                            <ul class="rms-pw-list {{ $cat['type'] }}">
                                @foreach($cat['items'] as $item)
                                    <li x-show="matchesSearch(@js($item['text']), @js($item['label']))">
                                        @if(!empty($item['label']))<strong>{{ $item['label'] }}</strong>@endif
                                        <span>{{ $item['text'] }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @empty
                        <div class="rms-pw-empty">No itemized changes in this release.</div>
                    @endforelse
                    </div>
                </div>
            @empty
                <div class="rms-pw-empty">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M22 19a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h5l2 3h9a2 2 0 0 1 2 2z"/>
                    </svg>
                    <span>No release notes available.</span>
                </div>
            @endforelse
        </div>

        <!-- Footer -->
        <div class="rms-pw-foot">
            @auth
                <a href="{{ route('profile.patch-notes') }}" class="rms-pw-link" @click="closeWidget()">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l3 2"/>
                    </svg>
                    Full history
                </a>
            @else
                <span class="rms-pw-muted">System release notes</span>
            @endauth
            <button type="button" @click="closeWidget()" class="rms-pw-done">Done</button>
        </div>
    </div>
</div>
</div>

<style>
    /* Floating Launcher FAB */
    .rms-patch-fab-wrap {
        position: fixed;
        bottom: 24px;
        right: 160px;
        z-index: 1000000;
        pointer-events: auto;
        transition: right 0.25s ease, bottom 0.35s cubic-bezier(0.34, 1.25, 0.64, 1);
    }

    body.patch-widget-open header,
    body.patch-widget-open header.rms-app-header,
    body.patch-widget-open .guide-container {
        z-index: 1000020 !important;
    }

    .rms-patch-fab-badge {
        position: absolute;
        top: -4px;
        right: -4px;
        background: #ef4444;
        color: #ffffff;
        font-size: 11px;
        font-weight: 700;
        min-width: 22px;
        height: 22px;
        border-radius: 11px;
        padding: 0 6px;
        box-shadow: 0 4px 10px rgba(239, 68, 68, 0.5), 0 0 0 2px #ffffff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        z-index: 10;
        pointer-events: none;
        animation: rmsPatchBadgePop 0.3s ease-out;
    }

    @keyframes rmsPatchBadgePop {
        0% { transform: scale(0.5); opacity: 0; }
        70% { transform: scale(1.15); }
        100% { transform: scale(1); opacity: 1; }
    }

    .rms-patch-fab {
        height: 56px;
        min-width: 56px;
        width: 56px;
        border-radius: 999px;
        border: 1px solid rgba(255, 255, 255, 0.2);
        background: linear-gradient(135deg, #4f46e5 0%, #6366f1 100%);
        color: #ffffff;
        box-shadow: 0 10px 28px rgba(79, 70, 229, 0.4), 0 0 0 1px rgba(255, 255, 255, 0.2);
        cursor: pointer;
        pointer-events: auto;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        padding: 0;
        transition: transform 0.2s cubic-bezier(0.4, 0, 0.2, 1), box-shadow 0.2s ease;
    }

    .rms-patch-fab:hover {
        transform: translateY(-2px) scale(1.04);
        box-shadow: 0 14px 32px rgba(79, 70, 229, 0.52), 0 0 0 1px rgba(255, 255, 255, 0.3);
    }

    .rms-patch-fab.is-active {
        background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
        box-shadow: 0 10px 24px rgba(15, 23, 42, 0.45);
    }

    .rms-patch-fab-icon {
        display: inline-flex;
        align-items: center;
        justify-content: center;
    }

    @media print {
        .rms-patch-fab-wrap,
        .rms-patch-widget-card {
            display: none !important;
        }
    }

    /* ===== Patch Notes card ===== */
    .rms-pw {
        --pw-bg: #ffffff;
        --pw-surface: #f6f7fb;
        --pw-border: #e6e9f0;
        --pw-text: #1b2233;
        --pw-muted: #6b7489;
        --pw-accent: #4f46e5;
        --pw-accent-soft: #eef0ff;
        --pw-hero: linear-gradient(135deg, #eef0ff 0%, #f3f8ff 100%);

        position: fixed;
        right: 24px;
        bottom: 92px;
        width: 430px;
        max-width: calc(100vw - 32px);
        height: 600px;
        max-height: calc(100vh - 120px);
        background: var(--pw-bg);
        color: var(--pw-text);
        border-radius: 20px;
        box-shadow: 0 24px 60px -12px rgba(20, 28, 58, 0.35), 0 0 0 1px rgba(20, 28, 58, 0.06);
        z-index: 1000020;
        display: flex;
        flex-direction: column;
        overflow: hidden;
        pointer-events: auto;
        font-family: 'Inter', system-ui, -apple-system, sans-serif;
        animation: rmsPatchSlideUp 0.25s cubic-bezier(0.16, 1, 0.3, 1);
        transition: top 0.2s ease, left 0.2s ease, right 0.2s ease, bottom 0.2s ease, border-radius 0.2s ease;
    }

    .rms-pw.is-maximized {
        top: 24px !important;
        left: 24px !important;
        right: 24px !important;
        bottom: 92px !important;
        width: auto !important;
        height: auto !important;
        max-width: none !important;
        max-height: none !important;
        border-radius: 16px !important;
        z-index: 1000030 !important;
    }

    @keyframes rmsPatchSlideUp {
        from { opacity: 0; transform: translateY(14px) scale(0.97); }
        to { opacity: 1; transform: translateY(0) scale(1); }
    }

    /* Header */
    .rms-pw-head {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 16px 18px 12px;
        flex-shrink: 0;
    }
    .rms-pw-head-icon {
        width: 38px;
        height: 38px;
        border-radius: 12px;
        background: linear-gradient(135deg, #6366f1, #4f46e5);
        color: #fff;
        display: grid;
        place-items: center;
        font-size: 15px;
        box-shadow: 0 6px 14px rgba(79, 70, 229, 0.35);
        flex-shrink: 0;
    }
    .rms-pw-head-text { flex: 1; min-width: 0; }
    .rms-pw-head-text h3 { margin: 0; font-size: 16px; font-weight: 700; letter-spacing: -0.01em; color: var(--pw-text); }
    .rms-pw-head-text p { margin: 2px 0 0; font-size: 11.5px; color: var(--pw-muted); }
    .rms-pw-x {
        width: 30px; height: 30px;
        border: none; border-radius: 9px;
        background: var(--pw-surface);
        color: var(--pw-muted);
        display: grid; place-items: center;
        cursor: pointer;
        transition: background .15s, color .15s;
    }
    .rms-pw-x:hover { background: var(--pw-border); color: var(--pw-text); }

    /* Filters */
    .rms-pw-filters {
        display: flex;
        gap: 6px;
        padding: 0 18px 10px;
        overflow-x: auto;
        scrollbar-width: none;
        flex-shrink: 0;
    }
    .rms-pw-filters::-webkit-scrollbar { display: none; }
    .rms-pw-filter {
        border: none;
        background: transparent;
        color: var(--pw-muted);
        font-size: 12px;
        font-weight: 600;
        padding: 5px 11px;
        border-radius: 99px;
        cursor: pointer;
        white-space: nowrap;
        transition: background .15s, color .15s;
    }
    .rms-pw-filter:hover { background: var(--pw-surface); color: var(--pw-text); }
    .rms-pw-filter.is-active { background: var(--pw-accent); color: #fff; }

    /* Toolbar */
    .rms-pw-toolbar {
        padding: 0 18px 12px;
        display: flex;
        flex-direction: column;
        gap: 8px;
        border-bottom: 1px solid var(--pw-border);
        flex-shrink: 0;
    }
    .rms-pw-versions { display: flex; gap: 6px; overflow-x: auto; scrollbar-width: thin; padding-bottom: 2px; }
    .rms-pw-ver {
        display: inline-flex; align-items: center; gap: 6px;
        border: 1px solid var(--pw-border);
        background: var(--pw-bg);
        color: var(--pw-text);
        font-size: 12px; font-weight: 600;
        padding: 5px 11px;
        border-radius: 10px;
        cursor: pointer;
        white-space: nowrap;
        transition: border-color .15s, background .15s;
    }
    .rms-pw-ver:hover { border-color: var(--pw-accent); }
    .rms-pw-ver.is-active { background: var(--pw-accent-soft); border-color: var(--pw-accent); color: var(--pw-accent); }
    .rms-pw-ver-sub { font-size: 10px; font-weight: 700; opacity: .65; letter-spacing: .04em; }
    .rms-pw-ver-count {
        font-size: 10px;
        font-weight: 700;
        line-height: 1;
        padding: 2px 6px;
        border-radius: 99px;
        background: var(--pw-surface);
        color: var(--pw-muted);
    }
    .rms-pw-ver.is-active .rms-pw-ver-count {
        background: rgba(79, 70, 229, 0.16);
        color: var(--pw-accent);
    }
    .rms-pw-release-block {
        display: flex;
        flex-direction: column;
        gap: 14px;
    }
    .rms-pw-release-block.has-divider {
        padding-top: 16px;
        border-top: 1px dashed var(--pw-border);
    }
    .rms-pw-dot { width: 6px; height: 6px; border-radius: 50%; background: #10b981; box-shadow: 0 0 0 3px rgba(16,185,129,.18); }
    .rms-pw-search {
        display: flex; align-items: center; gap: 8px;
        background: var(--pw-surface);
        border-radius: 10px;
        padding: 7px 12px;
        color: var(--pw-muted);
        font-size: 12px;
        cursor: text;
    }
    .rms-pw-search input { flex: 1; border: none; outline: none; background: transparent; color: var(--pw-text); font-size: 12.5px; min-width: 0; }
    .rms-pw-search button { border: none; background: none; color: var(--pw-muted); cursor: pointer; font-size: 15px; line-height: 1; }
    .rms-pw-muted { font-size: 12px; color: var(--pw-muted); }

    /* Body */
    .rms-pw-body {
        flex: 1;
        overflow-y: auto;
        padding: 14px 18px 18px;
        display: flex;
        flex-direction: column;
        gap: 16px;
    }

    .rms-pw-hero {
        background: var(--pw-hero);
        border: 1px solid var(--pw-border);
        border-radius: 14px;
        padding: 13px 15px;
        display: flex;
        flex-direction: column;
        gap: 8px;
        width: 100%;
        text-align: left;
    }
    .rms-pw-hero.is-collapsible {
        cursor: pointer;
        transition: border-color .15s ease, filter .15s ease;
    }
    .rms-pw-hero.is-collapsible:hover {
        border-color: var(--pw-accent);
    }
    .rms-pw-hero-top { display: flex; align-items: center; gap: 8px; width: 100%; }
    .rms-pw-chevron {
        margin-left: auto;
        width: 24px;
        height: 24px;
        border-radius: 7px;
        display: grid;
        place-items: center;
        color: var(--pw-muted);
        background: rgba(100, 116, 139, 0.08);
        transition: transform .18s ease, color .15s ease;
        flex-shrink: 0;
    }
    .rms-pw-chevron.is-open {
        transform: rotate(180deg);
        color: var(--pw-accent);
    }
    .rms-pw-release-content {
        display: flex;
        flex-direction: column;
        gap: 14px;
        width: 100%;
        text-align: left;
    }
    .rms-pw-sub {
        font-size: 10.5px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase;
        padding: 3px 8px; border-radius: 6px;
        background: #ecfdf5; color: #047857;
    }
    .rms-pw-sub.sub-dts { background: #e0e7ff; color: #3730a3; }
    .rms-pw-sub.sub-rdp { background: #e0f2fe; color: #0369a1; }
    .rms-pw-sub.sub-dcs { background: #f3e8ff; color: #6b21a8; }
    .rms-pw-sub.sub-admin { background: #e8ecf3; color: #334155; }
    .rms-pw-sub.sub-profile { background: #fef3c7; color: #92400e; }
    .rms-pw-sub.sub-chatify { background: #ccfbf1; color: #115e59; }
    .rms-pw-latest {
        font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .05em;
        padding: 3px 8px; border-radius: 99px; background: #10b981; color: #fff;
    }
    .rms-pw-hero-row { display: flex; align-items: baseline; justify-content: space-between; gap: 10px; width: 100%; }
    .rms-pw-hero-ver { font-size: 24px; font-weight: 800; letter-spacing: -0.02em; color: var(--pw-text); }
    .rms-pw-hero-date { font-size: 12px; color: var(--pw-muted); display: inline-flex; align-items: center; gap: 5px; white-space: nowrap; }
    .rms-pw-hero-summary { margin: 0; font-size: 12.5px; line-height: 1.5; color: var(--pw-muted); }

    /* Sections */
    .rms-pw-section { display: flex; flex-direction: column; align-items: stretch !important; gap: 8px; width: 100%; text-align: left !important; }
    .rms-pw-section-head { display: flex; align-items: center; justify-content: flex-start !important; gap: 8px; width: 100%; --c: #64748b; --cs: #eef1f6; }
    .rms-pw-section-head.added, .rms-pw-list.added { --c: #16a34a; --cs: #dcfce7; }
    .rms-pw-section-head.fixed, .rms-pw-list.fixed { --c: #d97706; --cs: #fef3c7; }
    .rms-pw-section-head.changed, .rms-pw-list.changed { --c: #0284c7; --cs: #e0f2fe; }
    .rms-pw-section-head.security, .rms-pw-list.security { --c: #9333ea; --cs: #f3e8ff; }
    .rms-pw-section-head.deprecated, .rms-pw-list.deprecated,
    .rms-pw-section-head.removed, .rms-pw-list.removed { --c: #dc2626; --cs: #fee2e2; }
    .rms-pw-section-ico {
        width: 22px; height: 22px; border-radius: 7px;
        background: var(--cs); color: var(--c);
        display: grid; place-items: center; font-size: 10px;
    }
    .rms-pw-section-name { font-size: 12px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--c); }
    .rms-pw-section-count { margin-left: 0; font-size: 11px; color: var(--pw-muted); background: var(--pw-surface); padding: 1px 8px; border-radius: 99px; font-weight: 600; }

    .rms-pw-list {
        list-style: none; margin: 0; padding: 0 0 0 11px;
        border-left: 2px solid var(--cs);
        margin-left: 10px;
        display: flex; flex-direction: column; gap: 10px;
        text-align: left !important;
        --c: #64748b; --cs: #e6e9f0;
    }
    .rms-pw-list li { font-size: 12.5px; line-height: 1.5; color: var(--pw-muted); }
    .rms-pw-list li strong { display: block; color: var(--pw-text); font-weight: 650; font-size: 12.8px; margin-bottom: 1px; }

    .rms-pw-empty {
        display: flex; flex-direction: column; align-items: center; gap: 8px;
        padding: 36px 12px; color: var(--pw-muted); font-size: 13px; text-align: center;
    }
    .rms-pw-empty i { font-size: 26px; opacity: .6; }

    /* Footer */
    .rms-pw-foot {
        display: flex; align-items: center; justify-content: space-between; gap: 10px;
        padding: 11px 18px;
        border-top: 1px solid var(--pw-border);
        background: var(--pw-bg);
        flex-shrink: 0;
    }
    .rms-pw-link {
        font-size: 12px; font-weight: 600; color: var(--pw-accent);
        text-decoration: none; display: inline-flex; align-items: center; gap: 6px;
    }
    .rms-pw-link:hover { text-decoration: underline; }
    .rms-pw-done {
        border: none; background: var(--pw-accent); color: #fff;
        font-size: 12.5px; font-weight: 600;
        padding: 7px 18px; border-radius: 10px; cursor: pointer;
        transition: filter .15s, transform .1s;
    }
    .rms-pw-done:hover { filter: brightness(1.1); }
    .rms-pw-done:active { transform: scale(.97); }

    /* Dark mode */
    [data-theme="dark"] .rms-pw {
        --pw-bg: #151b2b;
        --pw-surface: #1e2639;
        --pw-border: #2a3450;
        --pw-text: #eef1f8;
        --pw-muted: #97a1b8;
        --pw-accent: #7c83ff;
        --pw-accent-soft: rgba(124, 131, 255, .16);
        --pw-hero: linear-gradient(135deg, rgba(99,102,241,.16) 0%, rgba(56,189,248,.08) 100%);
        box-shadow: 0 24px 60px -12px rgba(0, 0, 0, 0.7), 0 0 0 1px rgba(148, 163, 184, 0.14);
    }
    [data-theme="dark"] .rms-pw-done { color: #0f1424; }
    [data-theme="dark"] .rms-pw-filter.is-active { color: #0f1424; }
    [data-theme="dark"] .rms-pw-section-head.added, [data-theme="dark"] .rms-pw-list.added { --c: #4ade80; --cs: rgba(74,222,128,.16); }
    [data-theme="dark"] .rms-pw-section-head.fixed, [data-theme="dark"] .rms-pw-list.fixed { --c: #fbbf24; --cs: rgba(251,191,36,.16); }
    [data-theme="dark"] .rms-pw-section-head.changed, [data-theme="dark"] .rms-pw-list.changed { --c: #38bdf8; --cs: rgba(56,189,248,.16); }
    [data-theme="dark"] .rms-pw-section-head.security, [data-theme="dark"] .rms-pw-list.security { --c: #c084fc; --cs: rgba(192,132,252,.16); }
    [data-theme="dark"] .rms-pw-sub { background: rgba(16,185,129,.18); color: #6ee7b7; }
    [data-theme="dark"] .rms-pw-sub.sub-dts { background: rgba(99,102,241,.2); color: #a5b4fc; }
    [data-theme="dark"] .rms-pw-sub.sub-rdp { background: rgba(14,165,233,.2); color: #7dd3fc; }
    [data-theme="dark"] .rms-pw-sub.sub-dcs { background: rgba(168,85,247,.2); color: #d8b4fe; }
    [data-theme="dark"] .rms-pw-sub.sub-admin { background: rgba(148,163,184,.2); color: #cbd5e1; }
    [data-theme="dark"] .rms-pw-sub.sub-profile { background: rgba(245,158,11,.2); color: #fcd34d; }
    [data-theme="dark"] .rms-pw-sub.sub-chatify { background: rgba(20,184,166,.2); color: #5eead4; }
    [data-theme="dark"] .rms-patch-fab-badge { box-shadow: 0 4px 10px rgba(239, 68, 68, 0.55), 0 0 0 2px #151b2b; }

    @media print { .rms-pw { display: none !important; } }

    /* Subsystem version interactive trigger styling */
    .subsystem-version {
        cursor: pointer;
        transition: all 0.15s ease;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        user-select: none;
    }

    .subsystem-version:hover {
        color: #38bdf8 !important;
        text-decoration: underline;
    }

    .subsystem-version:hover::after {
        content: ' ðŸš€';
        font-size: 10px;
    }
</style>
