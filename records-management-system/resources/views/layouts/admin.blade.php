<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" href="{{ asset('images/cspc.webp') }}" type="image/webp">
    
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
            if (sidebar && !document.cookie.includes('sidebarState=')) {
                document.cookie = 'sidebarState=' + encodeURIComponent(sidebar) + '; path=/; max-age=31536000; SameSite=Lax';
            }
        })();
        window.assetPaths = {
            toggleNavSection: "{{ asset('icons/toggle-nav-section.svg') }}",
            toggleNavDefault: "{{ asset('icons/toggle-nav-default.svg') }}",
        };
        window.proccedto = window.proccedto || function(url) {
            window.location.href = url;
        };
        window.showButtonSection = window.showButtonSection || function(button_target) {
            const navigation = document.getElementById('navigation');
            const pla = document.getElementById(button_target);
            if (navigation && pla && navigation.classList.contains('imup')) {
                pla.classList.toggle('show');
            }
        };
    </script>
    <!-- Google Fonts Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body, button, input, select, textarea, a, span, div, h1, h2, h3, h4, h5, h6, label {
            font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif !important;
        }
        /* Enable clean, visible scrollbars across all pages */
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
        /* Clickable toggle-switch rows in Admin Console */
        .setting-item:has(> label.switch),
        .setting-item:has(> div > label.switch) {
            cursor: pointer;
            margin-left: -12px;
            margin-right: -12px;
            padding-left: 12px !important;
            padding-right: 12px !important;
            border-radius: 10px;
            transition: background-color 0.16s ease, box-shadow 0.16s ease, border-color 0.16s ease;
        }
        .permission-toggle-item:has(label.switch),
        .status-toggle-box:has(label.switch),
        .m-metric-card:has(label.switch) {
            cursor: pointer;
            transition: background-color 0.16s ease, border-color 0.16s ease, box-shadow 0.16s ease, transform 0.14s ease;
        }
        .setting-item:has(> label.switch):hover,
        .setting-item:has(> div > label.switch):hover {
            background-color: rgba(37, 99, 235, 0.055);
            box-shadow: inset 3px 0 0 #2563eb, inset 0 0 0 1px rgba(59, 130, 246, 0.22);
        }
        .setting-item:has(> label.switch):hover .setting-title,
        .setting-item:has(> div > label.switch):hover .setting-title {
            color: #0d2a7a;
        }
        .permission-toggle-item:has(label.switch):hover,
        .status-toggle-box:has(label.switch):hover,
        .m-metric-card:has(label.switch):hover {
            background-color: rgba(37, 99, 235, 0.055);
            border-color: rgba(59, 130, 246, 0.42);
            box-shadow: 0 3px 10px rgba(15, 23, 42, 0.06);
        }
        .setting-item:has(label.switch):hover label.switch .slider,
        .permission-toggle-item:has(label.switch):hover label.switch .slider,
        .status-toggle-box:has(label.switch):hover label.switch .slider,
        .m-metric-card:has(label.switch):hover label.switch .slider {
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.2);
        }
        [data-theme="dark"] .setting-item:has(> label.switch):hover,
        [data-theme="dark"] .setting-item:has(> div > label.switch):hover {
            background-color: rgba(59, 130, 246, 0.11);
            box-shadow: inset 3px 0 0 #60a5fa, inset 0 0 0 1px rgba(96, 165, 250, 0.28);
        }
        [data-theme="dark"] .setting-item:has(> label.switch):hover .setting-title,
        [data-theme="dark"] .setting-item:has(> div > label.switch):hover .setting-title {
            color: #93c5fd;
        }
        [data-theme="dark"] .permission-toggle-item:has(label.switch):hover,
        [data-theme="dark"] .status-toggle-box:has(label.switch):hover,
        [data-theme="dark"] .m-metric-card:has(label.switch):hover {
            background-color: rgba(59, 130, 246, 0.12);
            border-color: rgba(96, 165, 250, 0.45);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.28);
        }
        [data-theme="dark"] .setting-item:has(label.switch):hover label.switch .slider,
        [data-theme="dark"] .permission-toggle-item:has(label.switch):hover label.switch .slider,
        [data-theme="dark"] .status-toggle-box:has(label.switch):hover label.switch .slider,
        [data-theme="dark"] .m-metric-card:has(label.switch):hover label.switch .slider {
            box-shadow: 0 0 0 3px rgba(96, 165, 250, 0.28);
        }
        .setting-item:has(label.switch) input:not([type="checkbox"]),
        .setting-item:has(label.switch) select,
        .setting-item:has(label.switch) textarea {
            cursor: auto;
        }
    </style>
    <x-ui-viewport-scaler />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    @vite(['resources/css/dashboard.css', 'resources/css/notifications.css', 'resources/js/dashboard.js'])
    @if(request()->routeIs('admin.dcs.settings*', 'admin.dcs.signatories*'))
        @vite(['resources/css/dcs/settings.css'])
    @endif
    @livewireStyles
    <title>CSPC - Admin Console</title>
    @stack('styles')
</head>
<body data-gramm="false" data-gramm_editor="false" data-enable-grammarly="false">
    <header>
        <div class="cspc-logo">
            <img class="ico" src="{{ asset('images/cspc.png') }}" alt="CSPC">
        </div>
        <div class="label-container">
            <span class="subtitle">Camarines Sur Polytechnic Colleges</span>
            <span class="title">Records Management System</span>
        </div>
        <div class="guide-container">
            <livewire:components.page-manual />
            <livewire:components.patch-logs />
        </div>
        <div class="notification-container">
            <livewire:components.notification.notifications />
            <livewire:components.notification.urgent-notices />
        </div>
        <x-actions.dropdown />
    </header>
    @php
        $sidebarState = request()->cookie('sidebarState', 'imup');
        $isCollapsed = $sidebarState === 'imdown';
    @endphp
    <section>
        <div class="navigation {{ $isCollapsed ? 'imdown' : 'imup' }}" id="navigation">
            <div class="nav">
                <div class="nav-header-container">
                    <div class="toggle-btn" onclick="toggleNavProperties()">
                        <img id="nav-main-icon" src="{{ asset($isCollapsed ? 'icons/toggle-nav-section.svg' : 'icons/toggle-nav-default.svg') }}" alt="Toggle Icon">
                    </div>
                    <div id="nav-contexts" class="subsystem-indicator">
                        <div class="subsystem-name">Admin Console</div>
                        <div class="subsystem-version" title="View Update Logs & Release Notes" onclick="window.dispatchEvent(new CustomEvent('open-patch-logs', { detail: { subsystem: 'ADMIN' } }))" style="cursor: pointer;">Version: {{ \App\Services\PatchNoteService::getSubsystemVersion('ADMIN') }}</div>
                    </div>
                </div>
                <hr>
                <div class="nav-list-container" onclick="resetNavProperties()">
                    <x-nav.admin />
                </div>
                <div class="account-container">
                    <div class="account-label">
                        @if(\App\Services\ServerManagementService::isMultiServerActive())
                            <span class="account-server-label">{{ \App\Services\ServerManagementService::getServerLabel() }}</span>
                        @endif
                        <span class="account-email">{{ auth()->user()?->details?->email }}</span>
                        <span class="account-office" title="{{ auth()->user()?->details?->office?->office_name ?? 'Records and Freedom of Information Office' }}">{{ auth()->user()?->details?->office?->office_name ?? 'Records and Freedom of Information Office' }}</span>
                    </div>
                </div>
            </div>
        </div>
        <div id="article-container" class="article-container {{ $isCollapsed ? 'imup' : 'imdown' }}">
            <x-nav.top-tabs system="admin" />
            {{ $slot }}
        </div>
    </section>
    <x-messify.floating-widget />
    <x-dts.scanner-widget />
    <livewire:components.scanner-modal />
    @auth
    <livewire:components.session-guard />
    @endauth
    <x-rms-error />
    @stack('scripts')
    <script>
    (function () {
        if (window.__adminSwitchRowClickBound) return;
        window.__adminSwitchRowClickBound = true;

        const INTERACTIVE_SELECTOR = 'label.switch, input, select, textarea, button, a, summary, [contenteditable="true"], [role="button"], [data-no-row-toggle]';
        const ROW_SELECTOR = '.setting-item, .permission-toggle-item, .status-toggle-box, .m-metric-card, .toggle-row, .toggle-card, .pref-toggle-row';

        document.addEventListener('click', function (e) {
            if (e.defaultPrevented || e.button !== 0) return;
            const target = e.target;
            if (!(target instanceof Element)) return;
            if (target.closest(INTERACTIVE_SELECTOR)) return;

            const sel = window.getSelection ? String(window.getSelection() || '').trim() : '';
            if (sel.length > 0) return;

            let container = target.closest(ROW_SELECTOR);
            if (!container) {
                let p = target.parentElement;
                for (let depth = 0; depth < 3 && p; depth++, p = p.parentElement) {
                    const directSwitches = p.querySelectorAll(':scope > label.switch');
                    if (directSwitches.length === 1) {
                        container = p;
                        break;
                    }
                }
            }
            if (!container) return;

            const switches = container.querySelectorAll('label.switch input[type="checkbox"]');
            if (switches.length !== 1) return;

            const checkbox = switches[0];
            if (!checkbox || checkbox.disabled) return;

            checkbox.click();
        });
    })();
    </script>
    @livewireScripts
</body>
</html>
