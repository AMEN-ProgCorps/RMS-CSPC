{{--
  DCS LAYOUT: Document Control System shell (sidebar, top tabs, Vite CSS/JS).
  FILE: resources/views/layouts/dcs.blade.php
  DEBUG: Wrong CSS loaded → @vite branches by route; dark bugs → css/dcs/dark.css;
         access bounce → CanAccessDcs / RequireDcsModule / EnforceDcsIntakeAllowlist.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <x-dcs-meta :title="$title ?? null" />
    <link rel="icon" href="{{ asset('images/cspc.webp') }}" type="image/webp">
    <title>{{ $title ?? 'CSPC - Document Control System' }}</title>
    <script>
        (function() {
            var forcedTheme = @json(\App\Helpers\UserPreferenceDefaultHelper::forcedTheme());
            window.RMS_FORCED_THEME = forcedTheme;
            var theme = forcedTheme || localStorage.getItem('rms-theme') || '{{ auth()->user()?->theme() ?? \App\Helpers\UserPreferenceDefaultHelper::getDefaultTheme() }}';
            document.documentElement.setAttribute('data-theme', theme);
            var modalCloseKey = localStorage.getItem('rms-modal-close-key') || '{{ auth()->user()?->modalCloseKey() ?? "Escape" }}';
            window.RMS_MODAL_CLOSE_KEY = modalCloseKey;
            var sidebarToggleKey = localStorage.getItem('rms-sidebar-toggle-key') || '{{ auth()->user()?->sidebarToggleKey() ?? "" }}';
            window.RMS_SIDEBAR_TOGGLE_KEY = sidebarToggleKey;
            var actionToggleKey = localStorage.getItem('rms-action-toggle-key') || '{{ auth()->user()?->actionToggleKey() ?? "" }}';
            window.RMS_ACTION_TOGGLE_KEY = actionToggleKey;
            var notifToggleKey = localStorage.getItem('rms-notif-toggle-key') || '{{ auth()->user()?->notificationToggleKey() ?? "" }}';
            window.RMS_NOTIF_TOGGLE_KEY = notifToggleKey;
            var messifyToggleKey = localStorage.getItem('rms-messify-toggle-key') || '{{ auth()->user()?->messifyToggleKey() ?? "" }}';
            window.RMS_MESSIFY_TOGGLE_KEY = messifyToggleKey;
            var followScrollEnabled = {{ \App\Helpers\UserPreferenceDefaultHelper::isFeatureDisabled('follow_scroll_enabled') ? 'false' : 'true' }}
                && (localStorage.getItem('rms-follow-scroll-enabled') !== null
                    ? localStorage.getItem('rms-follow-scroll-enabled') === 'true'
                    : {{ auth()->user()?->followScrollEnabled() ? 'true' : 'false' }});
            window.RMS_FOLLOW_SCROLL_ENABLED = followScrollEnabled;
            var followScrollSide = localStorage.getItem('rms-follow-scroll-side') !== null
                ? localStorage.getItem('rms-follow-scroll-side') === 'true'
                : {{ auth()->user()?->followScrollSide() ? 'true' : 'false' }};
            window.RMS_FOLLOW_SCROLL_SIDE = followScrollSide;
            var followScrollVertical = localStorage.getItem('rms-follow-scroll-vertical') !== null
                ? localStorage.getItem('rms-follow-scroll-vertical') === 'true'
                : {{ auth()->user()?->followScrollVertical() ? 'true' : 'false' }};
            window.RMS_FOLLOW_SCROLL_VERTICAL = followScrollVertical;
            var sidebar = localStorage.getItem('sidebarState');
            if (!sidebar) {
                var legacyDcs = localStorage.getItem('dcs-sidebar-collapsed');
                if (legacyDcs !== null) {
                    sidebar = legacyDcs === '1' ? 'imdown' : 'imup';
                }
            }
            // Prefer localStorage over a stale cookie so SSR and paint match.
            if (sidebar) {
                document.cookie = 'sidebarState=' + encodeURIComponent(sidebar) + '; path=/; max-age=31536000; SameSite=Lax';
            }
            document.documentElement.classList.add('dcs-sidebar-booting');
            if (sidebar === 'imdown') {
                document.documentElement.setAttribute('data-dcs-sidebar-collapsed', '1');
            } else if (sidebar === 'imup') {
                document.documentElement.removeAttribute('data-dcs-sidebar-collapsed');
            }
        })();
        window.assetPaths = {
            toggleNavSection: "{{ asset('icons/toggle-nav-section.svg') }}",
            toggleNavDefault: "{{ asset('icons/toggle-nav-default.svg') }}",
        };
        window.proccedto = window.proccedto || function(url) {
            window.location.href = url;
        };
    </script>
    <style>
        /* Avoid FOUC / expand-then-collapse flash while syncing sidebar state. */
        html.dcs-sidebar-booting .side-nav,
        html.dcs-sidebar-booting .dashboard-main,
        html.dcs-sidebar-booting .rpt-page,
        html.dcs-sidebar-booting .db-page,
        html.dcs-sidebar-booting .mf-page,
        html.dcs-sidebar-booting .rc-page,
        html.dcs-sidebar-booting .st-container,
        html.dcs-sidebar-booting .reg-container,
        html.dcs-sidebar-booting .upd-container,
        html.dcs-sidebar-booting .hst-container,
        html.dcs-sidebar-booting .drr-container,
        html.dcs-sidebar-booting .rb-container,
        html.dcs-sidebar-booting .ofi-page,
        html.dcs-sidebar-booting .settings-main,
        html.dcs-sidebar-booting .dcs-top-tabs-host {
            transition: none !important;
        }
        @media (min-width: 901px) {
            html[data-dcs-sidebar-collapsed="1"] .side-nav {
                width: var(--dcs-sidebar-collapsed, 68px) !important;
            }
            html[data-dcs-sidebar-collapsed="1"] .dashboard-main,
            html[data-dcs-sidebar-collapsed="1"] .rpt-page,
            html[data-dcs-sidebar-collapsed="1"] .db-page,
            html[data-dcs-sidebar-collapsed="1"] .mf-page,
            html[data-dcs-sidebar-collapsed="1"] .rc-page,
            html[data-dcs-sidebar-collapsed="1"] .st-container,
            html[data-dcs-sidebar-collapsed="1"] .reg-container,
            html[data-dcs-sidebar-collapsed="1"] .upd-container,
            html[data-dcs-sidebar-collapsed="1"] .hst-container,
            html[data-dcs-sidebar-collapsed="1"] .drr-container,
            html[data-dcs-sidebar-collapsed="1"] .rb-container,
            html[data-dcs-sidebar-collapsed="1"] .ofi-page,
            html[data-dcs-sidebar-collapsed="1"] .settings-main,
            html[data-dcs-sidebar-collapsed="1"] .dcs-top-tabs-host {
                left: var(--dcs-sidebar-collapsed, 68px) !important;
            }
        }
    </style>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body, button, input, select, textarea, a, span, div, h1, h2, h3, h4, h5, h6, label {
            font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif !important;
        }
        /* Clean, visible scrollbars on DCS pages/containers that actually overflow */
        * {
            scrollbar-width: thin;
            scrollbar-color: #94a3b8 rgba(0, 0, 0, 0.05);
        }
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }
        ::-webkit-scrollbar-track {
            background: rgba(0, 0, 0, 0.03);
            border-radius: 6px;
        }
        ::-webkit-scrollbar-thumb {
            background: #94a3b8;
            border-radius: 6px;
            border: 1px solid transparent;
            background-clip: content-box;
        }
        ::-webkit-scrollbar-thumb:hover {
            background: #64748b;
        }
        [data-theme="dark"] * {
            scrollbar-color: #475569 rgba(255, 255, 255, 0.05);
        }
        [data-theme="dark"] ::-webkit-scrollbar-track {
            background: rgba(255, 255, 255, 0.03);
        }
        [data-theme="dark"] ::-webkit-scrollbar-thumb {
            background: #475569;
        }
        [data-theme="dark"] ::-webkit-scrollbar-thumb:hover {
            background: #64748b;
        }
    </style>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <x-ui-viewport-scaler />
    @vite([
        'resources/css/dcs/chrome.css',
        'resources/css/dcs/floating-calendar.css',
        'resources/css/notifications.css',
        'resources/js/dashboard.js',
    ])
    @if(\App\Helpers\RegisterQueryHelper::canBrowseAllOfficeIntake())
        @vite([
            'resources/css/dcs/office-intake.css',
            'resources/js/dcs/office-intake-modal.js',
        ])
    @endif
    @if(request()->routeIs('dcs', 'dcs.dashboard'))
        @vite(['resources/css/dcs/dashboard.css'])
        @if(\App\Helpers\RegisterQueryHelper::isLimitedDcsUser())
            @vite(['resources/css/dcs/office-intake.css'])
        @endif
    @elseif(request()->routeIs('dcs.office.*'))
        @vite(['resources/css/dcs/register.css', 'resources/css/dcs/office-intake.css'])
    @elseif(request()->routeIs('dcs.requests.*'))
        @vite(['resources/css/dcs/update.css', 'resources/css/dcs/office-intake.css'])
    @elseif(request()->routeIs('dcs.settings.index'))
        @vite(['resources/css/dcs/settings.css'])
    @elseif(request()->routeIs('dcs.register.create') || request()->routeIs('dcs.register.revised'))
        @vite(['resources/css/dcs/register.css', 'resources/js/dcs/register-pdf-compare.js'])
    @elseif(request()->routeIs('dcs.register.update') || request()->routeIs('dcs.register.drafts'))
        @vite(['resources/css/dcs/update.css'])
    @elseif(request()->routeIs('dcs.register.edit'))
        @vite(['resources/css/dcs/edit.css', 'resources/css/dcs/register.css'])
    @elseif(request()->routeIs('dcs.register.history') || request()->routeIs('dcs.register.historyByRequest'))
        @vite(['resources/css/dcs/history.css', 'resources/css/dcs/register.css'])
    @elseif(request()->routeIs('dcs.recycle-bin'))
        @vite(['resources/css/dcs/recycle-bin.css', 'resources/css/dcs/update.css'])
    @elseif(request()->routeIs('dcs.review'))
        @vite(['resources/css/dcs/review.css', 'resources/js/dcs/review-pdf.js'])
    @elseif(request()->routeIs('dcs.reports.*') || request()->routeIs('dcs.monitoring*'))
        @vite(['resources/css/dcs/reports.css'])
    @elseif(request()->routeIs('dcs.stamping.index'))
        @vite(['resources/css/dcs/stamping.css'])
    @elseif(request()->routeIs('dcs.database.index'))
        {{-- Inline so inventory rows stay collapsed before Vite CSS / Alpine boot --}}
        <style>[x-cloak]{display:none!important}</style>
        @vite(['resources/css/dcs/database.css'])
    @elseif(request()->routeIs('dcs.random-check*'))
        @vite(['resources/css/dcs/random-check.css'])
    @elseif(request()->routeIs('dcs.manage-files'))
        @vite(['resources/css/dcs/manage-files.css'])
    @endif
    @stack('styles')
    @auth
        @if(!\App\Helpers\RegisterQueryHelper::isLimitedDcsUser() || request()->routeIs('dcs', 'dcs.dashboard'))
            <script src="{{ asset('js/dcs/dashboard-page.js') }}?v={{ @filemtime(public_path('js/dcs/dashboard-page.js')) ?: time() }}" data-navigate-once></script>
        @endif
    @endauth
    @livewireStyles
</head>
<body>
    @php
        $sidebarState = request()->cookie('sidebarState', 'imup');
        $isCollapsed = $sidebarState === 'imdown';
    @endphp
    <input type="checkbox" id="dcs-nav-open" class="dcs-chrome-toggle">
    <input type="checkbox" id="dcs-sidebar-collapsed" class="dcs-chrome-toggle" {{ $isCollapsed ? 'checked' : '' }} data-persist="dcs-sidebar">
    <script>
        (function () {
            // Keep collapsed state locked across Livewire navigate morphs.
            document.addEventListener('livewire:navigate', function () {
                document.documentElement.classList.add('dcs-sidebar-booting');
                if (localStorage.getItem('sidebarState') === 'imdown'
                    || localStorage.getItem('dcs-sidebar-collapsed') === '1') {
                    document.documentElement.setAttribute('data-dcs-sidebar-collapsed', '1');
                }
            });
            function persistState(isCollapsed) {
                var state = isCollapsed ? 'imdown' : 'imup';
                try {
                    localStorage.setItem('sidebarState', state);
                    localStorage.setItem('dcs-sidebar-collapsed', isCollapsed ? '1' : '0');
                } catch (e) {}
                document.cookie = 'sidebarState=' + encodeURIComponent(state) + '; path=/; max-age=31536000; SameSite=Lax';
            }

            function syncSidebarCollapse() {
                var el = document.getElementById('dcs-sidebar-collapsed');
                if (!el) return;
                var storedState = localStorage.getItem('sidebarState');
                var isCollapsed;
                if (storedState) {
                    isCollapsed = storedState === 'imdown';
                } else if (localStorage.getItem('dcs-sidebar-collapsed') !== null) {
                    isCollapsed = localStorage.getItem('dcs-sidebar-collapsed') === '1';
                } else {
                    var match = document.cookie.match(/(?:^|;\s*)sidebarState=([^;]*)/);
                    isCollapsed = match ? decodeURIComponent(match[1]) === 'imdown' : false;
                }
                el.checked = isCollapsed;
                if (isCollapsed) {
                    document.documentElement.setAttribute('data-dcs-sidebar-collapsed', '1');
                } else {
                    document.documentElement.removeAttribute('data-dcs-sidebar-collapsed');
                }
            }
            syncSidebarCollapse();
            requestAnimationFrame(function () {
                document.documentElement.classList.remove('dcs-sidebar-booting');
            });
            document.getElementById('dcs-sidebar-collapsed')?.addEventListener('change', function () {
                persistState(this.checked);
                if (this.checked) {
                    document.documentElement.setAttribute('data-dcs-sidebar-collapsed', '1');
                } else {
                    document.documentElement.removeAttribute('data-dcs-sidebar-collapsed');
                }
            });
            // On mobile/tablet (<= 900px), clicking the sidebar header toggle closes the drawer
            // instead of toggling the desktop icon-only rail state.
            document.addEventListener('click', function (e) {
                var btn = e.target.closest('#collapseBtn');
                if (!btn) return;
                if (e.target.closest('.subsystem-version')) return;
                if (window.innerWidth <= 900) {
                    e.preventDefault();
                    var navOpen = document.getElementById('dcs-nav-open');
                    if (navOpen) navOpen.checked = false;
                }
            });
            document.addEventListener('livewire:navigated', function () {
                document.documentElement.classList.add('dcs-sidebar-booting');
                syncSidebarCollapse();
                requestAnimationFrame(function () {
                    document.documentElement.classList.remove('dcs-sidebar-booting');
                });
            });
        })();
    </script>

    <script>
        window.__RMS_SERVER_NOW_MS = {{ (int) now('Asia/Manila')->valueOf() }};
        window.__RMS_SERVER_TZ = @json(config('app.timezone', 'Asia/Manila'));
        window.__RMS_PERF_ANCHOR = performance.now();
    </script>
    <header class="rms-app-header">
        <label class="mobile-nav-toggle" for="dcs-nav-open" aria-label="Open navigation">
            <i class="fa-solid fa-bars"></i>
        </label>
        <div class="cspc-logo">
            <img class="ico" src="{{ asset('images/cspc.png') }}" alt="CSPC">
        </div>
        <div class="label-container">
            <span class="subtitle">Camarines Sur Polytechnic Colleges</span>
            <span class="title">Records Management System</span>
        </div>
        <div class="rms-header-tools">
            <div class="guide-container">
                <livewire:components.page-manual />
            </div>
            @if(
                auth()->check()
                && !\App\Helpers\RegisterQueryHelper::isLimitedDcsUser()
                && !\App\Helpers\RegisterQueryHelper::isDcsPathPending()
            )
                {{-- Fallback when top tabs are off / empty (hidden via CSS if .top-nav-cal-btn exists). --}}
                <div class="dcs-calendar-trigger-host" x-data>
                    <button
                        type="button"
                        class="dcs-header-cal-btn"
                        @click.stop="$store.dcsCal?.toggle?.()"
                        :aria-expanded="($store.dcsCal?.open || false).toString()"
                        :title="($store.dcsCal?.open ? 'Hide calendar' : 'Show calendar')"
                        aria-label="Calendar"
                    >
                        <i
                            class="fa-solid"
                            :class="$store.dcsCal?.open ? 'fa-xmark' : 'fa-calendar-plus'"
                            aria-hidden="true"
                        ></i>
                    </button>
                </div>
            @endif
            <div class="notification-container">
                <livewire:components.notification.notifications />
                <livewire:components.notification.urgent-notices />
            </div>
        </div>
        <x-actions.dropdown />
    </header>

    <x-nav.dcs />

    @if(\App\Helpers\RegisterQueryHelper::canAccessOfficeIntake() && !\App\Helpers\RegisterQueryHelper::canBrowseAllOfficeIntake())
        <livewire:components.dcs.incoming-live />
    @endif

    @auth
        <livewire:components.session-guard />
    @endauth

    <div class="dcs-top-tabs-host">
        <x-nav.top-tabs system="dcs" />
    </div>

    @php
        $dcsGovLayout = \App\Services\DcsGovernanceService::config();
        if (auth()->check()) {
            \App\Services\DcsWorkingHoursService::flushDeferredRfiuNotificationsIfOpen();
            \App\Services\DcsGovernanceService::runReminderEscalationsIfDue(false);
        }
        $dcsIntakeFreezeOn = auth()->check() && \App\Services\DcsGovernanceService::isIntakeFrozen() && \App\Helpers\RegisterQueryHelper::isLimitedDcsUser();
        $dcsIntakeHoursHint = auth()->check() && \App\Helpers\RegisterQueryHelper::isLimitedDcsUser()
            ? \App\Services\DcsWorkingHoursService::intakeNoticeMessage()
            : null;
    @endphp
    <script>window.__dcsGov = @json($dcsGovLayout);</script>
    @if(empty($dcsGovLayout['pdf_compare_enabled']))
        <style>.dcs-pdf-compare-btn, #btnComparePdf, #pdfCompareBtn, [data-pdf-compare-trigger] { display: none !important; }</style>
    @endif
    @if($dcsIntakeFreezeOn)
        <div role="status" style="position:fixed;bottom:18px;left:50%;transform:translateX(-50%);z-index:9991;max-width:820px;width:calc(100% - 32px);background:linear-gradient(135deg,#f0f9ff 0%,#e0f2fe 100%);border:1.5px solid #7dd3fc;border-left:5px solid #0284c7;border-radius:12px;padding:14px 20px;box-shadow:0 10px 28px rgba(2,132,199,0.16);display:flex;align-items:center;gap:13px;font-size:14px;line-height:1.45;color:#0c4a6e;">
            <i class="fa-solid fa-snowflake" style="font-size:20px;color:#0284c7;flex-shrink:0;" aria-hidden="true"></i>
            <span><strong style="color:#0369a1;">Office Intake Submissions Paused</strong> — {{ \App\Services\DcsGovernanceService::intakeFreezeMessage() }}</span>
        </div>
        <script>
        (function () {
            if (window.__dcsFreezeInterceptorBound) return;
            window.__dcsFreezeInterceptorBound = true;
            var freezeMsg = @json(\App\Services\DcsGovernanceService::intakeFreezeMessage());
            function showFreezeModal() {
                var old = document.getElementById('dcsFreezeNoticeModal');
                if (old) old.remove();
                var ov = document.createElement('div');
                ov.id = 'dcsFreezeNoticeModal';
                ov.style.cssText = 'position:fixed;inset:0;z-index:100060;background:rgba(15,23,42,0.55);backdrop-filter:blur(2px);-webkit-backdrop-filter:blur(2px);display:flex;align-items:center;justify-content:center;padding:16px;';
                var card = document.createElement('div');
                card.style.cssText = 'width:100%;max-width:420px;background:#fff;border:1.5px solid #7dd3fc;border-radius:14px;padding:22px 24px;box-shadow:0 24px 50px -12px rgba(2,132,199,0.28);font-family:Inter,system-ui,sans-serif;';
                card.innerHTML = '<div style="width:40px;height:40px;border-radius:10px;background:#e0f2fe;color:#0284c7;border:1px solid #7dd3fc;display:flex;align-items:center;justify-content:center;font-size:17px;margin-bottom:14px;"><i class="fa-solid fa-snowflake"></i></div>'
                    + '<h3 style="margin:0 0 6px;font-size:1rem;font-weight:800;color:#0f172a;">Office Intake Submissions Paused</h3>'
                    + '<p style="margin:0 0 18px;font-size:0.86rem;line-height:1.5;color:#475569;"></p>'
                    + '<div style="display:flex;justify-content:flex-end;"><button type="button" id="dcsFreezeNoticeOk" style="height:36px;padding:0 16px;border-radius:8px;border:1px solid #0d2a7a;background:#0d2a7a;color:#fff;font-size:0.82rem;font-weight:700;cursor:pointer;">Understood</button></div>';
                card.querySelector('p').textContent = freezeMsg;
                ov.appendChild(card);
                document.body.appendChild(ov);
                var close = function () { ov.remove(); };
                ov.addEventListener('click', function (e) { if (e.target === ov) close(); });
                card.querySelector('#dcsFreezeNoticeOk').addEventListener('click', close);
            }
            document.addEventListener('click', function (e) {
                var a = e.target && e.target.closest ? e.target.closest('a[href*="/dcs/office/drf/create"], a[href*="/dcs/office/dcn/create"], .ofi-btn-frozen') : null;
                if (!a) return;
                e.preventDefault();
                e.stopImmediatePropagation();
                showFreezeModal();
            }, true);
        })();
        </script>
    @elseif($dcsIntakeHoursHint !== null)
        <div role="status" style="position:fixed;bottom:18px;left:50%;transform:translateX(-50%);z-index:9990;max-width:820px;width:calc(100% - 32px);background:#eff6ff;border:1.5px solid #bfdbfe;border-left:5px solid #0d2a7a;border-radius:12px;padding:14px 20px;box-shadow:0 10px 28px rgba(15,23,42,0.14);display:flex;align-items:center;gap:13px;font-size:14px;line-height:1.45;color:#1e3a8a;">
            <i class="fa-solid fa-clock" style="font-size:19px;color:#0d2a7a;flex-shrink:0;" aria-hidden="true"></i>
            <span>{{ $dcsIntakeHoursHint }}</span>
        </div>
    @elseif(auth()->check() && \App\Services\DcsWorkingHoursService::isRestrictedNow())
        @php
            $whCfgBanner = \App\Services\DcsWorkingHoursService::config();
            $whBannerHours = \Carbon\Carbon::createFromFormat('H:i', $whCfgBanner['start'])->format('g:i A')
                . ' – '
                . \Carbon\Carbon::createFromFormat('H:i', $whCfgBanner['end'])->format('g:i A');
            $whBannerDays = \App\Services\DcsWorkingHoursService::formatActiveDays($whCfgBanner['active_days']);
            $whBannerNext = ucfirst(\App\Services\DcsWorkingHoursService::nextWorkingDayLabel());
        @endphp
        <div role="status" style="position:fixed;bottom:18px;left:50%;transform:translateX(-50%);z-index:9990;max-width:820px;width:calc(100% - 32px);background:#fffbeb;border:1.5px solid #fde68a;border-left:5px solid #d97706;border-radius:12px;padding:14px 20px;box-shadow:0 10px 28px rgba(15,23,42,0.14);display:flex;align-items:center;gap:13px;font-size:14px;line-height:1.45;color:#92400e;">
            <i class="fa-solid fa-business-time" style="font-size:19px;color:#d97706;flex-shrink:0;" aria-hidden="true"></i>
            <span><strong>Outside DCS Working Hours ({{ \App\Services\DcsWorkingHoursService::windowLabel() }})</strong> — Viewing documents is available; RFIU registration, processing, report generation, and exports resume during working hours.</span>
        </div>
        <style>
            html.dcs-wh-modal-open .toast,
            html.dcs-wh-modal-open .rms-toast,
            html.dcs-wh-modal-open .dcs-toast,
            html.dcs-wh-modal-open [id*="toast"]:not(#dcsWhExportBlockedModal),
            html.dcs-wh-modal-open [class*="toast"]:not(#dcsWhExportBlockedModal) {
                display: none !important;
                opacity: 0 !important;
                visibility: hidden !important;
            }
        </style>
        <script>
        (function () {
            if (window.__dcsExportWhInterceptorBound) return;
            window.__dcsExportWhInterceptorBound = true;
            var whHours = @json($whBannerHours);
            var whDays = @json($whBannerDays);
            var whNext = @json($whBannerNext);
            function showExportBlockedModal() {
                document.documentElement.classList.add('dcs-wh-modal-open');
                var old = document.getElementById('dcsWhExportBlockedModal');
                if (old) old.remove();
                var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
                var cardBg = isDark ? '#0f172a' : '#ffffff';
                var cardBorder = isDark ? '#1e293b' : '#e2e8f0';
                var titleColor = isDark ? '#f8fafc' : '#0f172a';
                var bodyColor = isDark ? '#cbd5e1' : '#475569';
                var boxBg = isDark ? '#1e293b' : '#f8fafc';
                var boxBorder = isDark ? '#334155' : '#e2e8f0';
                var footerBg = isDark ? '#111827' : '#f8fafc';
                var footerBorder = isDark ? '#1e293b' : '#f1f5f9';

                var ov = document.createElement('div');
                ov.id = 'dcsWhExportBlockedModal';
                ov.style.cssText = 'position:fixed;inset:0;z-index:2147483000;background:rgba(15,23,42,0.55);backdrop-filter:blur(2px);-webkit-backdrop-filter:blur(2px);display:flex;align-items:center;justify-content:center;padding:16px;';

                var card = document.createElement('div');
                card.setAttribute('role', 'dialog');
                card.setAttribute('aria-modal', 'true');
                card.style.cssText = 'width:100%;max-width:440px;background:' + cardBg + ';border:1px solid ' + cardBorder + ';border-radius:16px;overflow:hidden;box-shadow:0 24px 50px -12px rgba(15,23,42,0.32);font-family:Inter,system-ui,sans-serif;';
                card.innerHTML = ''
                    + '<div style="padding:24px 24px 20px;">'
                    +   '<div style="display:flex;align-items:flex-start;gap:14px;margin-bottom:18px;">'
                    +     '<div style="width:44px;height:44px;border-radius:12px;background:' + (isDark ? 'rgba(217,119,6,0.16)' : '#fffbeb') + ';border:1px solid ' + (isDark ? 'rgba(251,191,36,0.35)' : '#fde68a') + ';color:#d97706;display:flex;align-items:center;justify-content:center;font-size:18px;flex-shrink:0;">'
                    +       '<i class="fa-solid fa-business-time" aria-hidden="true"></i>'
                    +     '</div>'
                    +     '<div style="min-width:0;flex:1;">'
                    +       '<span style="display:inline-block;font-size:0.68rem;font-weight:800;letter-spacing:0.06em;text-transform:uppercase;padding:3px 9px;border-radius:999px;background:' + (isDark ? 'rgba(217,119,6,0.2)' : '#fef3c7') + ';color:' + (isDark ? '#fcd34d' : '#b45309') + ';margin-bottom:8px;">Working Hours Policy</span>'
                    +       '<h3 style="margin:0 0 6px;font-size:1.08rem;font-weight:800;line-height:1.3;color:' + titleColor + ';letter-spacing:-0.015em;">Outside DCS Working Hours</h3>'
                    +       '<p style="margin:0;font-size:0.84rem;line-height:1.55;color:' + bodyColor + ';">DCS processing actions (registration, stamping, document review, random check, distribution, settings, report generation, and exports) are only available during active DCS working hours.</p>'
                    +     '</div>'
                    +   '</div>'
                    +   '<div style="background:' + boxBg + ';border:1px solid ' + boxBorder + ';border-radius:11px;padding:12px 14px;display:flex;flex-direction:column;gap:9px;font-size:0.81rem;">'
                    +     '<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;"><span style="color:#64748b;font-weight:600;display:inline-flex;align-items:center;gap:6px;"><i class="fa-regular fa-clock" style="color:#0d2a7a;"></i>Active Hours</span><strong id="dcsWhExpH" style="color:' + titleColor + ';"></strong></div>'
                    +     '<div style="height:1px;background:' + boxBorder + ';"></div>'
                    +     '<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;"><span style="color:#64748b;font-weight:600;display:inline-flex;align-items:center;gap:6px;"><i class="fa-regular fa-calendar" style="color:#0d2a7a;"></i>Active Days</span><strong id="dcsWhExpD" style="color:' + titleColor + ';"></strong></div>'
                    +     '<div style="height:1px;background:' + boxBorder + ';"></div>'
                    +     '<div style="display:flex;align-items:center;justify-content:space-between;gap:12px;"><span style="color:#64748b;font-weight:600;display:inline-flex;align-items:center;gap:6px;"><i class="fa-solid fa-play" style="color:#059669;font-size:0.7rem;"></i>Resumes</span><strong id="dcsWhExpN" style="color:#0d2a7a;"></strong></div>'
                    +   '</div>'
                    + '</div>'
                    + '<div style="padding:14px 24px;background:' + footerBg + ';border-top:1px solid ' + footerBorder + ';display:flex;justify-content:flex-end;">'
                    +   '<button type="button" id="dcsWhExpOk" style="height:36px;padding:0 20px;border-radius:8px;border:none;background:#0d2a7a;color:#ffffff;font-size:0.82rem;font-weight:700;cursor:pointer;">OK</button>'
                    + '</div>';
                card.querySelector('#dcsWhExpH').textContent = whHours;
                card.querySelector('#dcsWhExpD').textContent = whDays;
                card.querySelector('#dcsWhExpN').textContent = whNext;
                ov.appendChild(card);
                document.body.appendChild(ov);
                function close() {
                    document.removeEventListener('keydown', onKey);
                    clearRedundantWhToasts();
                    ov.remove();
                    setTimeout(function () {
                        clearRedundantWhToasts();
                        document.documentElement.classList.remove('dcs-wh-modal-open');
                    }, 50);
                }
                function onKey(e) { if (e.key === 'Escape') close(); }
                document.addEventListener('keydown', onKey);
                ov.addEventListener('click', function (e) { if (e.target === ov) close(); });
                card.querySelector('#dcsWhExpOk').addEventListener('click', close);
                card.querySelector('#dcsWhExpOk').focus();

                // Suppress any redundant red error toast behind the modal for the same working-hours block.
                var clearRedundantWhToasts = function () {
                    document.querySelectorAll('.toast, .rms-toast, .dcs-toast, [role="alert"], [id*="toast"], [class*="toast"]').forEach(function (el) {
                        if (el.id === 'dcsWhExportBlockedModal' || ov.contains(el)) return;
                        var txt = (el.textContent || '').toLowerCase();
                        if (txt.indexOf('dcs working hours') !== -1 && (txt.indexOf('error') !== -1 || txt.indexOf('only allowed') !== -1)) {
                            el.remove();
                        }
                    });
                };
                clearRedundantWhToasts();
                setTimeout(clearRedundantWhToasts, 40);
                setTimeout(clearRedundantWhToasts, 160);
                setTimeout(clearRedundantWhToasts, 350);
            }
            var settingsWhActionRe = /\b(openDocType|openSubType|openOriginator|openFaculty|openCollege|openCollegeModal|openProgram|openProgramForCollege|openSemester|openSchoolYear|activateSchoolYear|openProgramCourse|openProgramCoursesBulk|openSelectedCoursesBulk|openCopyCoursesSchoolYear|openImportOriginators|openImportFaculties|openSelectedFacultiesBulk|openYearLevel|confirmDelete|confirmDeleteYearLevel|confirmDestroySelectedFaculties|confirmDestroySelectedProgramCourses|beginNewSignatoryAssignment|editSignatoryTemplate|confirmReplaceSignatoryAssignment|saveSignatoryTemplate|runCsvImport|destroy|save)\b/;
            document.addEventListener('click', function (e) {
                var a = e.target && e.target.closest ? e.target.closest('a[href*="/dcs/reports/export"], a[href*="/dcs/reports/distribution-template"], a[href*="/dcs/random-check/"][href*="/export-"], a[href*="/dcs/random-check/"][href*="/report"], #drrAdhocRun, #drrAdhocNoticeOpen, [data-ofi-proceed], [data-ofi-receive-proceed], [data-ofi-notify-btn], [data-ofi-unlock-btn], [data-ofi-received], .ofi-non-origin-btn') : null;
                if (a) {
                    if (a.disabled) return;
                    e.preventDefault();
                    e.stopImmediatePropagation();
                    showExportBlockedModal();
                    return;
                }
                if (window.location.pathname.indexOf('/dcs/settings') === 0) {
                    var btn = e.target && e.target.closest ? e.target.closest('button, a, [role="button"]') : null;
                    if (btn && !btn.closest('#dcsWhExportBlockedModal')) {
                        var expr = (btn.getAttribute('wire:click') || '') + ' ' + (btn.getAttribute('x-on:click') || '') + ' ' + (btn.getAttribute('@click') || '');
                        if (expr.trim() !== '' && settingsWhActionRe.test(expr)) {
                            e.preventDefault();
                            e.stopImmediatePropagation();
                            showExportBlockedModal();
                            return;
                        }
                    }
                }
            }, true);

            window.addEventListener('dcs-working-hours-blocked', function () {
                showExportBlockedModal();
            });

            if (typeof window.fetch === 'function' && !window.__dcsWhFetchWrapped) {
                window.__dcsWhFetchWrapped = true;
                var origFetch = window.fetch.bind(window);
                window.fetch = function () {
                    return origFetch.apply(window, arguments).then(function (res) {
                        if (res && res.status === 423) {
                            showExportBlockedModal();
                        }
                        return res;
                    });
                };
            }
        })();
        </script>
    @endif

    {{ $slot }}

    @if(\App\Helpers\RegisterQueryHelper::canBrowseAllOfficeIntake())
        <x-dcs.office-intake-modal />
    @endif
    <x-rms-error />
    <x-dcs.toast />
    @if(!\App\Helpers\RegisterQueryHelper::isLimitedDcsUser())
        <x-dcs.floating-calendar />
    @endif
    <x-messify.floating-widget />
    <x-dts.scanner-widget />
    <livewire:components.scanner-modal />
    @auth
        @if(\App\Helpers\RegisterQueryHelper::canAccessOfficeIntake())
            @include('pages.dcs.office.partials.print-unlock-list')
        @endif
    @endauth
    @stack('scripts')
    @livewireScripts
    <script>
        (function () {
            if (window.__dcsNavPrefetchBound) return;
            window.__dcsNavPrefetchBound = true;
            var prefetched = {};
            function prefetchUrl(url) {
                if (!url || prefetched[url]) return;
                if (url === window.location.pathname + window.location.search) return;
                if (/\/(print|export|download|logout|delete)\b/i.test(url)) return;
                prefetched[url] = true;
                var link = document.createElement('link');
                link.rel = 'prefetch';
                link.as = 'document';
                link.href = url;
                document.head.appendChild(link);
            }
            function onIntent(e) {
                var a = e.target && e.target.closest ? e.target.closest('.side-nav a[href], .dcs-top-tabs-host a[href], .ofi-header-actions a[href], .ofi-nav-card[href]') : null;
                if (!a || a.target === '_blank' || a.hasAttribute('download')) return;
                if (a.classList.contains('ofi-btn-frozen')) return;
                var href = a.getAttribute('href') || '';
                if (!href || href.charAt(0) !== '/' || href.indexOf('/dcs') !== 0) return;
                prefetchUrl(href);
            }
            document.addEventListener('pointerenter', onIntent, true);
            document.addEventListener('focusin', onIntent, true);
        })();
        window.addEventListener('unhandledrejection', function (e) {
            var r = e && e.reason;
            if (r && typeof r === 'object' && r.status === null && r.body === null && r.json === null && r.errors === null) {
                e.preventDefault();
            }
        });
    </script>
</body>
</html>
