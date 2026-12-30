<?php

use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.portal')] #[Title('RMS CSPC Portal')] class extends Component
{
    public string $userNameDisplay = '';

    public ?int $currentRoleId = null;
    public array $currentPermissions = [];
    public array $subsystemUnreadCounts = [];

    /**
     * Initializes component state, authorization gates, and default configurations.
     * @return mixed
     */
    public function mount(): mixed
    {
        if (! Auth::check()) {
            return redirect()->route('login');
        }

        $user = Auth::user();
        if ($user && $user->details) {
            $this->userNameDisplay = trim($user->details->first_name . ' ' . $user->details->last_name)
                ?: $user->username;
        }

        $this->loadSubsystemUnreadCounts();
        $this->checkRoleUpdate();

        return null;
    }

    #[On('rms-notification-updated')]
    #[On('rms-notification-ping')]
    /**
     * Retrieves and populates subsystem unread counts data.
     * @return void
     */
    public function loadSubsystemUnreadCounts(): void
    {
        $user = Auth::user();
        if (! $user) {
            $this->subsystemUnreadCounts = [];
            return;
        }

        $office = $user->details?->office;
        $officeCode = (string) ($office?->office_code ?? '');
        if ($officeCode === '') {
            $this->subsystemUnreadCounts = [];
            return;
        }

        $perms = $user->permissions;
        $allowedSubsystems = ['Profile Manager'];
        if ($perms) {
            if ($perms->is_sadm) {
                $allowedSubsystems[] = 'Document Tracking System';
                $allowedSubsystems[] = 'Records Disposition Program';
                $allowedSubsystems[] = 'Document Control System';
                $allowedSubsystems[] = 'Admin Console';
            } else {
                if ($perms->can_access_dts) {
                    $allowedSubsystems[] = 'Document Tracking System';
                }
                if ($perms->can_access_rdp) {
                    $allowedSubsystems[] = 'Records Disposition Program';
                }
                if ($perms->can_access_dcs) {
                    $allowedSubsystems[] = 'Document Control System';
                }
            }
        }
        $allowedSubsystems = \App\Helpers\RegisterQueryHelper::scopeBellSubsystemsForRequest($allowedSubsystems);

        $rawCounts = \App\Helpers\RegisterQueryHelper::countVisibleUnreadNotificationsBySubsystem(
            (int) $user->id,
            $officeCode,
            $allowedSubsystems
        );

        // Map to subsystem keys.
        // Exceptions per specification: Admin Console, Chatify, and Profile do NOT show notification badges on the portal page.
        $this->subsystemUnreadCounts = [
            'dts' => (int) ($rawCounts['Document Tracking System'] ?? 0),
            'rdp' => (int) ($rawCounts['Records Disposition Program'] ?? 0),
            'dcs' => (int) ($rawCounts['Document Control System'] ?? 0),
            'profile' => 0, // Exception: Profile does not show badge on portal
            'chatify' => 0,
            'messify' => 0,
            'admin' => 0,
        ];

        // Any dynamic subsystems in DB
        foreach ($rawCounts as $subName => $cnt) {
            $slug = \Illuminate\Support\Str::slug($subName);
            if (! isset($this->subsystemUnreadCounts[$slug])) {
                $this->subsystemUnreadCounts[$slug] = (int) $cnt;
            }
        }
    }

    /**
     * Validates and verifies role update.
     */
    public function checkRoleUpdate()
    {
        $user = Auth::user();
        if (!$user) return;
        $user = $user->fresh();
        
        $this->loadSubsystemUnreadCounts();

        $perms = $user->permissions;
        $permValues = $perms ? [
            $perms->is_sadm, $perms->can_access_dts, $perms->can_access_rdp, $perms->can_access_dcs,
            $perms->can_dts_modify_docflow, $perms->can_sadm_modify_accountlist, $perms->can_sadm_modify_pass,
            $perms->can_sadm_modify_account, $perms->can_dts_view_all_list, $perms->can_dts_view_all_archive,
            $perms->can_dts_view_all_current_trans, $perms->can_dts_create_own_flow,
            $perms->external_subsystem_access ?? []
        ] : [];

        if ($this->currentRoleId === null) {
            $this->currentRoleId = $user->account_role;
            $this->currentPermissions = $permValues;
            return;
        }

        if ($user->account_role !== $this->currentRoleId || $permValues !== $this->currentPermissions) {
            $this->js('window.location.reload();');
        }
    }

    /**
     * Handles manual session destruction.
     */
    public function logout(): void
    {
        $user = Auth::user();
        if ($user) {
            $secLogsTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_security_logs') ? 'sys_security_logs' : 'security_logs';
            $accDetailsTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';

            try {
                \Illuminate\Support\Facades\DB::table($secLogsTbl)->insert([
                    'status'      => 3, // Logout
                    'account'     => $user->id,
                    'user_ipaddr' => \App\Helpers\NetworkHelper::getClientIp(),
                    'time'        => now(),
                ]);
            } catch (\Throwable) {}

            try {
                \Illuminate\Support\Facades\DB::table($accDetailsTbl)
                    ->where('account_id', $user->id)
                    ->update([
                        'is_currently_online' => false,
                        'last_online_time'    => now(),
                    ]);
                \Illuminate\Support\Facades\DB::table('sessions')->where('user_id', $user->id)->delete();
            } catch (\Throwable) {}

            try {
                $wsPushFile = is_file(public_path('chatify/core/WsPush.php'))
                    ? public_path('chatify/core/WsPush.php')
                    : public_path('messify/core/WsPush.php');
                if (is_file($wsPushFile)) {
                    require_once $wsPushFile;
                    if (class_exists('WsPush')) {
                        \WsPush::forceDisconnect((int) $user->id, 'logged_out');
                    }
                }
            } catch (\Throwable) {}
        }

        Auth::logout();
        session()->invalidate();
        session()->regenerateToken();
        $this->redirect(route('login'));
    }

    /**
     * Supplies view data, query collections, and metrics to the Blade template.
     * @return array
     */
    public function with(): array
    {
        $activeSubsystemRows = \DB::table(\App\Helpers\SubsystemHelper::table())
            ->where('is_active', true)
            ->get()
            ->keyBy('subsystem_name');

        $activeSubsystems = $activeSubsystemRows->keys()->toArray();

        $user = Auth::user();
        $perms = $user?->permissions;

        $dtsActive = in_array('Document Tracking System', $activeSubsystems);
        $rdpActive = in_array('Records Disposition Program', $activeSubsystems);
        $dcsActive = in_array('Document Control System', $activeSubsystems);
        $adminActive = in_array('Admin Console', $activeSubsystems);
        $chatifyActive = in_array('Chatify', $activeSubsystems) || in_array('Messify', $activeSubsystems);

        // Personal / Left-side subsystems
        $personalItems = [];
        $personalItems[] = [
            'id' => 'profile',
            'route' => route('profile'),
            'label' => \App\Helpers\SubsystemHelper::resolveDisplayName($activeSubsystemRows->get('Profile Manager'), 'Profile'),
            'target' => '_self',
            'is_desktop_only' => true,
            'unread_count' => 0, // Exception: Profile does not show badge on portal
        ];
        if ($chatifyActive) {
            $chatRow = $activeSubsystemRows->get('Chatify') ?? $activeSubsystemRows->get('Messify');
            $personalItems[] = [
                'id' => 'chatify',
                'route' => '/chatify',
                'label' => \App\Helpers\SubsystemHelper::resolveDisplayName($chatRow, 'Chatify'),
                'target' => '_blank',
                'is_desktop_only' => false,
                'unread_count' => 0, // Exception: Chatify has its own floating widget
            ];
        }
        if (($perms?->is_sadm || $perms?->is_developer) && $adminActive) {
            $personalItems[] = [
                'id' => 'admin',
                'route' => '/admin/console/',
                'label' => \App\Helpers\SubsystemHelper::resolveDisplayName($activeSubsystemRows->get('Admin Console'), 'Admin Console'),
                'target' => '_self',
                'is_desktop_only' => true,
                'unread_count' => 0, // Exception: Admin Console has no user-action required
            ];
        }
        if (\App\Services\HeadConsoleService::canAccess($user)) {
            $headPendingCount = 0;
            try {
                $headOffice = \App\Services\HeadConsoleService::resolveTargetOffice($user);
                if ($headOffice && \Illuminate\Support\Facades\Schema::hasTable(\App\Services\EditAccessRequestService::TABLE)) {
                    $headPendingCount = (int) \DB::table(\App\Services\EditAccessRequestService::TABLE)
                        ->where('office_id', $headOffice->id)
                        ->where('status', 'pending')
                        ->count();
                }
            } catch (\Throwable) {}

            $personalItems[] = [
                'id' => 'head-console',
                'route' => '/head/console',
                'label' => 'Head Console',
                'target' => '_self',
                'is_desktop_only' => true,
                'unread_count' => $headPendingCount,
            ];
        }

        // Main / Right-side subsystems
        $mainItems = [];
        if (($perms?->is_sadm || $perms?->can_access_dts) && $dtsActive) {
            $mainItems[] = [
                'id' => 'dts',
                'route' => route('dts'),
                'label' => \App\Helpers\SubsystemHelper::resolveDisplayName($activeSubsystemRows->get('Document Tracking System'), 'Document Tracking System'),
                'target' => '_self',
                'is_desktop_only' => true,
                'unread_count' => (int) ($this->subsystemUnreadCounts['dts'] ?? 0),
            ];
        }
        if (($perms?->is_sadm || $perms?->can_access_rdp) && $rdpActive) {
            $mainItems[] = [
                'id' => 'rdp',
                'route' => route('rdp'),
                'label' => \App\Helpers\SubsystemHelper::resolveDisplayName($activeSubsystemRows->get('Records Disposition Program'), 'Records Disposition Program'),
                'target' => '_self',
                'is_desktop_only' => true,
                'unread_count' => (int) ($this->subsystemUnreadCounts['rdp'] ?? 0),
            ];
        }
        if (($perms?->is_sadm || $perms?->can_access_dcs) && $dcsActive) {
            $mainItems[] = [
                'id' => 'dcs',
                'route' => route('dcs'),
                'label' => \App\Helpers\SubsystemHelper::resolveDisplayName($activeSubsystemRows->get('Document Control System'), 'Document Control System'),
                'target' => '_self',
                'is_desktop_only' => true,
                'unread_count' => (int) ($this->subsystemUnreadCounts['dcs'] ?? 0),
            ];
        }

        // Dynamic / external subsystems in DB (filtered by role clearance) — always placed last
        $externalItems = [];
        $extraSubsystems = \App\Helpers\SubsystemHelper::externalSubsystems(true)
            ->filter(fn ($sub) => \App\Helpers\SubsystemHelper::canAccessExternal($sub, $user));

        foreach ($extraSubsystems as $sub) {
            $slug = \App\Helpers\SubsystemHelper::resolveSlug($sub);
            $displayLabel = \App\Helpers\SubsystemHelper::resolveDisplayName($sub);
            $rawUrl = trim((string) ($sub->url ?? ''));
            $isIframe = (bool) ($sub->is_iframe ?? false);

            if ($rawUrl !== '' && $isIframe) {
                $resolvedRoute = route('portal.subsystem', ['slug' => $slug]);
                $resolvedTarget = '_self';
            } elseif ($rawUrl !== '') {
                $resolvedRoute = $rawUrl;
                $resolvedTarget = preg_match('/^https?:\/\//i', $rawUrl) ? '_blank' : '_self';
            } else {
                $resolvedRoute = '#';
                $resolvedTarget = '_self';
            }

            $externalItems[] = [
                'id' => $slug,
                'route' => $resolvedRoute,
                'label' => $displayLabel,
                'target' => $resolvedTarget,
                'is_desktop_only' => false,
                'is_external' => true,
                'unread_count' => (int) ($this->subsystemUnreadCounts[$slug] ?? 0),
            ];
        }

        // Pair built-in main subsystems (left) with personal/admin subsystems (right)
        // for the default 2-column format, then append all external subsystems at the end.
        $internalItems = [];
        $maxPairs = max(count($mainItems), count($personalItems));
        for ($r = 0; $r < $maxPairs; $r++) {
            if (isset($mainItems[$r])) {
                $internalItems[] = $mainItems[$r];
            }
            if (isset($personalItems[$r])) {
                $internalItems[] = $personalItems[$r];
            }
        }

        $desktopItems = array_merge($internalItems, $externalItems);
        $desktopCount = count($desktopItems);

        // Default max column is 2 (1 if only a single subsystem); JS dynamically adds
        // columns if vertical overflow (scroll) would occur so all fit on one page.
        $containerClass = $desktopCount <= 1 ? 'cols-1' : 'cols-2';

        return [
            'desktopItems' => $desktopItems,
            'containerClass' => $containerClass,
            'canDtsScanner' => ($perms?->is_sadm || $perms?->can_dts_user_received) && $dtsActive,
        ];
    }
};
?>

@push('styles')
    @vite(['resources/css/accesspoint.css'])
    <style data-navigate-track>
        html {
            height: 100%;
        }
        body {
            background-image: url('{{ asset('images/1cw2k34d.webp') }}');
            background-repeat: no-repeat !important;
            background-size: cover !important;
            background-attachment: fixed !important;
            background-position: center !important;
            min-height: calc(100vh / var(--rms-ui-scale, 1)) !important;
            height: auto !important;
        }
        footer {
            position: fixed !important;
            bottom: 0;
            left: 0;
            right: 0;
        }
        
        /* Device Segregation Classes */
        @media (max-width: 768px) {
            body {
                min-height: 100dvh !important;
            }
            .desktop-only {
                display: none !important;
            }
        }
        @media (min-width: 769px) {
            .mobile-only {
                display: none !important;
            }
        }

        .portal-server-indicator {
            font-family: 'Manrope', 'Inter', system-ui, sans-serif;
            font-size: 13px;
            font-weight: 500;
            color: rgba(255, 255, 255, 0.9);
            background: rgba(0, 0, 0, 0.28);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            padding: 5px 18px;
            border-radius: 20px;
            border: 1px solid rgba(255, 255, 255, 0.22);
            display: inline-flex;
            align-items: center;
            gap: 6px;
            margin-top: -6px;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.18);
        }
        .portal-server-indicator .server-label-highlight {
            font-weight: 700;
            color: #FFD166;
            letter-spacing: 0.02em;
        }

        .portal-header-actions {
            position: absolute;
            top: 20px;
            right: 20px;
            display: inline-flex;
            align-items: center;
            gap: 14px;
            z-index: 100;
        }

        .portal-notif-btn-wrapper {
            position: relative;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }

        .portal-notif-btn-wrapper .notif-bell-btn {
            width: 32px;
            height: 32px;
            padding: 4px;
            border-radius: 50%;
            background-color: rgba(255, 255, 255, 0.08);
            border: 1px solid rgba(255, 255, 255, 0.18);
            transition: all 0.2s ease;
        }

        .portal-notif-btn-wrapper .notif-bell-btn:hover {
            background-color: rgba(255, 255, 255, 0.22);
            border-color: rgba(255, 255, 255, 0.4);
            transform: scale(1.06);
        }

        .portal-notif-btn-wrapper .notif-bell-svg {
            width: 20px;
            height: 20px;
            stroke: #ffffff;
        }

        .system-con {
            position: relative !important;
        }

        .subsystem-notif-badge {
            position: absolute;
            top: -7px;
            right: -7px;
            min-width: 22px;
            height: 22px;
            padding: 0 6px;
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%);
            color: #ffffff !important;
            font-family: 'Inter', system-ui, -apple-system, sans-serif !important;
            font-size: 11px !important;
            font-weight: 700 !important;
            line-height: 20px;
            text-align: center;
            border-radius: 9999px;
            border: 2px solid #ffffff;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.45), 0 0 0 1px rgba(220, 38, 38, 0.2);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            z-index: 20;
            pointer-events: none;
            box-sizing: border-box;
            user-select: none;
            animation: pulseSubsystemBadge 3s infinite ease-in-out;
        }

        @keyframes pulseSubsystemBadge {
            0%, 100% {
                transform: scale(1);
            }
            50% {
                transform: scale(1.08);
            }
        }

        @media (max-width: 768px) {
            .portal-header-actions {
                top: 14px;
                right: 14px;
                gap: 10px;
            }
            .portal-notif-btn-wrapper,
            .notif-overlay-container {
                display: none !important;
            }
        }
    </style>
@endpush

<div class="livewire-root" wire:poll.5s="checkRoleUpdate">

<header>
    <span class="office-name">{{ auth()->user()?->details?->office?->office_name ?? 'Records and Freedom of Information Office' }}</span>
</header>
<section>
    <div class="portal-header-actions">
        <div class="portal-notif-btn-wrapper desktop-only" style="display: flex; align-items: center; gap: 8px;" wire:ignore>
            <livewire:components.notification.notifications wire:key="portal-notifications" />
            <livewire:components.notification.urgent-notices wire:key="portal-urgent-notices" />
        </div>
        <button type="button" title="Logout" class="logout" wire:click="logout">
            <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4" />
                <polyline points="16 17 21 12 16 7" /><line x1="21" y1="12" x2="9" y2="12" />
            </svg>
        </button>
    </div>
    <div class="portal_header">
        <div class="ico_con">
            <img class="ico" src="{{ asset('images/cspc.png') }}" alt="CSPC">
        </div>
        <span>Welcome, {{ $userNameDisplay }}</span>
        @if(\App\Services\ServerManagementService::isMultiServerActive())
        <div class="portal-server-indicator">
            your currently at <span class="server-label-highlight">{{ \App\Services\ServerManagementService::getServerLabel() }}</span>
        </div>
        @endif
    </div>
    <div class="systems-container {{ $containerClass }}">
        @foreach($desktopItems as $item)
        <a href="{{ $item['route'] }}"
           @if(($item['target'] ?? '_self') === '_blank') target="_blank" rel="noopener noreferrer" @endif
           @if(!empty($item['is_external'])) data-external-subsystem="true" @endif
           class="system-con @if($item['is_desktop_only']) desktop-only @endif"
           id="{{ $item['id'] }}">
            <div class="display-box">
                <span>{{ $item['label'] }}</span>
            </div>
            @if(!empty($item['unread_count']) && $item['unread_count'] > 0)
                <span class="subsystem-notif-badge" title="{{ $item['unread_count'] }} unread {{ \Illuminate\Support\Str::plural('notification', $item['unread_count']) }}">
                    {{ $item['unread_count'] > 99 ? '99+' : $item['unread_count'] }}
                </span>
            @endif
        </a>
        @endforeach

        @if($canDtsScanner)
        <a href="javascript:void(0)" onclick="if(window.openScannerModal) window.openScannerModal();" class="system-con mobile-only" id="dts-scanner">
            <div class="display-box">
                <span>DTS QR Scanner</span>
            </div>
        </a>
        @endif
    </div>
</section>
<footer>
    <div class="copy-right">Copyright 2026. All Rights Reserved.</div>
</footer>

</div>

@push('scripts')
<script>
    (function () {
        var CARD_WIDTH = 300;
        var CARD_HEIGHT = 80;
        var GAP = 15;
        var DEFAULT_MAX_COLS = 2;
        var MOBILE_BREAKPOINT = 768;
        var rafId = null;

        function computePortalColumns(instant) {
            var container = document.querySelector('.systems-container');
            if (!container) return;

            var root = document.documentElement;
            var viewportWidth = window.innerWidth || root.clientWidth || 1280;

            if (viewportWidth <= MOBILE_BREAKPOINT) {
                root.style.removeProperty('--portal-cols');
                container.removeAttribute('data-cols');
                return;
            }

            var cards = container.querySelectorAll('.system-con:not(.mobile-only)');
            var count = cards.length;
            if (count <= 1) {
                root.style.setProperty('--portal-cols', '1');
                container.setAttribute('data-cols', '1');
                return;
            }

            var firstCard = cards[0];
            var cardWidth = (firstCard && firstCard.offsetWidth > 0) ? firstCard.offsetWidth : CARD_WIDTH;
            var cardHeight = (firstCard && firstCard.offsetHeight > 0) ? firstCard.offsetHeight : CARD_HEIGHT;

            var computedStyle = window.getComputedStyle(container);
            var gap = parseFloat(computedStyle.rowGap || computedStyle.gap) || GAP;

            var header = document.querySelector('header');
            var portalHeader = document.querySelector('.portal_header');
            var footer = document.querySelector('footer');
            var section = document.querySelector('section');

            // All measurements are in zoomed CSS pixel coordinates (consistent with ui-viewport-scaler)
            var visibleHeight = root.clientHeight;
            var usedTop = (header ? header.offsetHeight : 0) + (portalHeader ? portalHeader.offsetHeight : 0);
            var footerHeight = footer ? footer.offsetHeight : 24;
            var bottomClearance = footerHeight + 24;
            var availableHeight = Math.max(cardHeight, visibleHeight - usedTop - bottomClearance);

            var maxRowsThatFit = Math.max(1, Math.floor((availableHeight + gap) / (cardHeight + gap)));

            var availableWidth = ((section ? section.clientWidth : root.clientWidth) || root.clientWidth) - 40;
            var maxHorizontalCols = Math.max(DEFAULT_MAX_COLS, Math.floor((availableWidth + gap) / (cardWidth + gap)));

            // Default max column is 2 with unlimited rows while fitting on one page;
            // if 2 columns would trigger vertical scroll, add columns to fit all in one page.
            var cols = DEFAULT_MAX_COLS;
            var rowsAtDefault = Math.ceil(count / DEFAULT_MAX_COLS);
            if (rowsAtDefault > maxRowsThatFit) {
                var neededCols = Math.ceil(count / maxRowsThatFit);
                cols = Math.min(count, maxHorizontalCols, Math.max(DEFAULT_MAX_COLS, neededCols));
            }

            if (instant) {
                var prevTransition = container.style.transition;
                container.style.transition = 'none';
                root.style.setProperty('--portal-cols', String(cols));
                container.setAttribute('data-cols', String(cols));
                void container.offsetWidth;
                container.style.transition = prevTransition;
            } else {
                root.style.setProperty('--portal-cols', String(cols));
                container.setAttribute('data-cols', String(cols));
            }
        }

        function scheduleRecalc(instant) {
            if (rafId !== null) {
                cancelAnimationFrame(rafId);
            }
            rafId = requestAnimationFrame(function () {
                rafId = null;
                computePortalColumns(!!instant);
            });
        }

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', function () {
                computePortalColumns(true);
            }, { once: true });
        } else {
            computePortalColumns(true);
        }

        if (!window.__rmsPortalLayoutBound) {
            window.__rmsPortalLayoutBound = true;
            window.addEventListener('load', function () { scheduleRecalc(true); });
            window.addEventListener('resize', function () { scheduleRecalc(false); }, { passive: true });
            window.addEventListener('rms-viewport-scale-toggled', function () { scheduleRecalc(false); });
            document.addEventListener('livewire:navigated', function () { scheduleRecalc(true); });
            document.addEventListener('livewire:init', function () {
                if (window.Livewire && typeof window.Livewire.hook === 'function') {
                    window.Livewire.hook('morph.updated', function () {
                        scheduleRecalc(false);
                    });
                }
            });
        }
    })();
</script>
@endpush
