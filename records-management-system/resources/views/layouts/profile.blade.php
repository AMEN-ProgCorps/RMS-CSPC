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
    </style>
    <x-ui-viewport-scaler />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    @vite(['resources/css/dashboard.css', 'resources/css/notifications.css', 'resources/js/dashboard.js'])
    <title>CSPC - Profile Manager</title>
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
                        <div class="subsystem-name">Profile Manager</div>
                        <div class="subsystem-version" title="View Update Logs & Release Notes" onclick="window.dispatchEvent(new CustomEvent('open-patch-logs', { detail: { subsystem: 'PROFILE' } }))" style="cursor: pointer;">Version: {{ \App\Services\PatchNoteService::getSubsystemVersion('PROFILE') }}</div>
                    </div>
                </div>
                <hr>
                <div class="nav-list-container" onclick="resetNavProperties()">
                    <x-nav.profile />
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
    <x-rms-error />
    @stack('scripts')
    <script>
    (function () {
        let clockTimer = null;

        // Clean up any legacy or stale rms-profile storage keys
        try {
            for (let i = sessionStorage.length - 1; i >= 0; i--) {
                const k = sessionStorage.key(i);
                if (k && k.startsWith('rms-profile:')) {
                    sessionStorage.removeItem(k);
                }
            }
        } catch (e) {}

        const queryClockElements = () => {
            const root = document.querySelector('.hero-clock');
            if (!root) {
                return null;
            }
            const timeEl = root.querySelector('#currTime');
            const dateEl = root.querySelector('#currDate');
            return timeEl && dateEl ? { root, timeEl, dateEl } : null;
        };

        const renderClock = () => {
            const elements = queryClockElements();
            if (!elements) {
                return false;
            }
            const now = new Date();
            elements.timeEl.textContent = now.toLocaleTimeString([], {
                hour: '2-digit',
                minute: '2-digit',
                second: '2-digit'
            });
            elements.dateEl.textContent = now.toLocaleDateString([], {
                year: 'numeric',
                month: 'long',
                day: 'numeric'
            });
            return true;
        };

        const stopClock = () => {
            if (clockTimer !== null) {
                clearInterval(clockTimer);
                clockTimer = null;
            }
        };

        const startClock = () => {
            stopClock();
            if (!renderClock()) {
                return;
            }
            clockTimer = setInterval(() => {
                if (!renderClock()) {
                    stopClock();
                }
            }, 1000);
        };

        const initialize = () => {
            startClock();
        };

        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', initialize);
        } else {
            initialize();
        }

        document.addEventListener('livewire:navigated', startClock);
    })();
    </script>
    <x-messify.floating-widget />
    <x-dts.scanner-widget />
    <livewire:components.scanner-modal />
    @auth
    <livewire:components.session-guard />
    @endauth
</body>
</html>
