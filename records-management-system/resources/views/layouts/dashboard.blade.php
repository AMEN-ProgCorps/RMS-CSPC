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
        function persistSidebarState(state) {
            try {
                localStorage.setItem('sidebarState', state);
            } catch (e) {}
            document.cookie = 'sidebarState=' + encodeURIComponent(state) + '; path=/; max-age=31536000; SameSite=Lax';
        }
        function toggleDropdown() {
            const dropdownIcon = document.getElementById('dropdown-icon');
            const dropdown = document.getElementById('dropdown');
            if (!dropdown?.classList.contains('show')) {
                window.dispatchEvent(new CustomEvent('close-notifications'));
                window.dispatchEvent(new CustomEvent('close-urgent-notices'));
            }
            if (dropdownIcon?.classList.contains('rotate')) {
                dropdownIcon.classList.remove('rotate');
                dropdownIcon.classList.toggle('revert');
            } else {
                if (dropdownIcon?.classList.contains('revert')) {
                    dropdownIcon.classList.remove('revert');
                }
                dropdownIcon?.classList.add('rotate');
            }
            dropdown?.classList.toggle('show');
        }
        function closeActionsDropdown() {
            const dropdown = document.getElementById('dropdown');
            const dropdownIcon = document.getElementById('dropdown-icon');
            if (dropdown?.classList.contains('show')) {
                dropdown.classList.remove('show');
                if (dropdownIcon?.classList.contains('rotate')) {
                    dropdownIcon.classList.remove('rotate');
                    dropdownIcon.classList.add('revert');
                }
            }
        }
        function toggleNavProperties() {
            const navigation = document.getElementById('navigation');
            const navMainIcon = document.getElementById('nav-main-icon');
            const articleContainer = document.getElementById('article-container');
            const toggleNavSection = window.assetPaths?.toggleNavSection ?? "{{ asset('icons/toggle-nav-section.svg') }}";
            const toggleNavDefault = window.assetPaths?.toggleNavDefault ?? "{{ asset('icons/toggle-nav-default.svg') }}";
            if (!navigation || !articleContainer) return;
            if (navigation.classList.contains('imup')) {
                navigation.classList.remove('imup');
                navigation.classList.add('imdown');
                articleContainer.classList.remove('imdown');
                articleContainer.classList.add('imup');
                if (navMainIcon) navMainIcon.src = toggleNavSection;
                persistSidebarState('imdown');
            } else {
                navigation.classList.remove('imdown');
                navigation.classList.add('imup');
                articleContainer.classList.remove('imup');
                articleContainer.classList.add('imdown');
                if (navMainIcon) navMainIcon.src = toggleNavDefault;
                persistSidebarState('imup');
            }
        }
        function resetNavProperties() {
            const navigation = document.getElementById('navigation');
            const navMainIcon = document.getElementById('nav-main-icon');
            const articleContainer = document.getElementById('article-container');
            const toggleNavDefault = window.assetPaths?.toggleNavDefault ?? "{{ asset('icons/toggle-nav-default.svg') }}";
            if (!navigation || !articleContainer) return;
            navigation.classList.remove('imdown');
            navigation.classList.add('imup');
            articleContainer.classList.remove('imup');
            articleContainer.classList.add('imdown');
            if (navMainIcon) navMainIcon.src = toggleNavDefault;
            persistSidebarState('imup');
        }
        function showButtonSection(button_target) {
            const navigation = document.getElementById('navigation');
            let pla = document.getElementById(button_target);
            if (navigation && navigation.classList.contains('imup') && pla) {
                if (pla.classList.contains('show')) {
                    pla.classList.remove('show');
                } else {
                    document.querySelectorAll('.button-section-container.show').forEach(container => {
                        if (container.id !== button_target) {
                            container.classList.remove('show');
                        }
                    });
                    pla.classList.add('show');
                }
            }
        }
        function proccedto(url) {
            window.location.href = url;
        }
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
    </style>
    <x-ui-viewport-scaler />

    @vite(['resources/css/dashboard.css', 'resources/css/notifications.css', 'resources/js/dashboard.js'])
    <title>CSPC - Document Tracking System</title>
    @stack('styles')
</head>
<body>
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
        <div class="actions-container">
            <button class="action_button" onclick="toggleDropdown()">
                <span>ACTIONS</span>
                <img id="dropdown-icon" src="{{ asset('icons/dropdown-icon.svg') }}" alt="Dropdown Icon">
            </button>
            <div class="drop_down-container" id="dropdown">
                <span>Move To</span>
                @if(auth()->user()?->permissions?->is_sadm || auth()->user()?->permissions?->is_admin || auth()->user()?->permissions?->is_developer)
                <button class="subSystem" onclick="window.location.href='/admin/console/'">
                    <img src="{{ asset('icons/user-admin.svg') }}" alt="Admin Console Icon">
                    <span>Admin Console</span>
                </button>
                @endif
                @if(auth()->user()?->permissions?->is_sadm || auth()->user()?->permissions?->can_access_dts)
                <button class="subSystem" onclick="window.location.href='/dts'">
                    <img src="{{ asset('icons/dts.svg') }}" alt="Document Control Icon">
                    <span>Document Tracking</span>
                </button>
                @endif
                @if(auth()->user()?->permissions?->is_sadm || auth()->user()?->permissions?->can_access_rdp)
                <button class="subSystem" onclick="window.location.href='/rdp'">
                    <img src="{{ asset('icons/rdp.svg') }}" alt="Records Disposition Icon">
                    <span>Records Disposition</span>
                </button>
                @endif
                <hr>
                <button class="subSystem" onclick="window.location.href='/profile'">
                    <img src="{{ asset('icons/profile.svg') }}" alt="Profile Icon">
                    <span>Profile</span>
                </button>
                <button class="subSystem subSystem--logout" onclick="window.location.href='/logout'">
                    <img src="{{ asset('icons/logout.svg') }}" alt="Logout Icon">
                    <span>LOGOUT</span>
                </button>
            </div>
        </div>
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
                        <div class="subsystem-name">{{ $subsystem }}</div>
                        <div class="subsystem-version" title="View Update Logs & Release Notes" onclick="window.dispatchEvent(new CustomEvent('open-patch-logs'))" style="cursor: pointer;">Version: {{ $subsystem }}</div>
                    </div>
                </div>
                <hr>
                <div class="nav-list-container" onclick="resetNavProperties()">
                    {{ $navigation ?? '' }}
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
</body>
</html>
