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
            var theme = localStorage.getItem('rms-theme') || '{{ auth()->user()?->theme() ?? "light" }}';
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
            var followScrollEnabled = localStorage.getItem('rms-follow-scroll-enabled') !== null
                ? localStorage.getItem('rms-follow-scroll-enabled') === 'true'
                : {{ auth()->user()?->followScrollEnabled() ? 'true' : 'false' }};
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

    @if(auth()->check() && \App\Services\DcsWorkingHoursService::isRestrictedNow())
        <div role="status" style="position:fixed;bottom:16px;left:50%;transform:translateX(-50%);z-index:9990;max-width:680px;width:calc(100% - 32px);background:#fffbeb;border:1.5px solid #fde68a;border-left:4px solid #d97706;border-radius:10px;padding:10px 14px;box-shadow:0 8px 24px rgba(15,23,42,0.12);display:flex;align-items:center;gap:10px;font-size:12.5px;color:#92400e;">
            <i class="fa-solid fa-business-time" style="font-size:15px;color:#d97706;flex-shrink:0;" aria-hidden="true"></i>
            <span><strong>Outside DCS Working Hours ({{ \App\Services\DcsWorkingHoursService::windowLabel() }})</strong> — Viewing documents and reports is available; submissions and processing resume during working hours.</span>
        </div>
    @endif

    {{ $slot }}

    @if(\App\Helpers\RegisterQueryHelper::canBrowseAllOfficeIntake())
        <x-dcs.office-intake-modal />
    @endif
    <x-rms-error />
    <x-dcs.toast />
    <x-dcs.floating-calendar />
    <x-messify.floating-widget />
    <x-dts.scanner-widget />
    <livewire:components.scanner-modal />
    @auth
        <script src="{{ asset('js/dcs/dashboard-page.js') }}?v={{ @filemtime(public_path('js/dcs/dashboard-page.js')) ?: time() }}"></script>
        @if(\App\Helpers\RegisterQueryHelper::canAccessOfficeIntake())
            @include('pages.dcs.office.partials.print-unlock-list')
        @endif
    @endauth
    @stack('scripts')
    @livewireScripts
    <script>
        window.addEventListener('unhandledrejection', function (e) {
            var r = e && e.reason;
            if (r && typeof r === 'object' && r.status === null && r.body === null && r.json === null && r.errors === null) {
                e.preventDefault();
            }
        });
    </script>
</body>
</html>
