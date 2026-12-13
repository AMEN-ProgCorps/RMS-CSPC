<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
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
        })();
        window.proccedto = window.proccedto || function(url) {
            window.location.href = url;
        };
    </script>

    <!-- Google Fonts Inter -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        html, body {
            height: 100%;
            margin: 0;
            padding: 0;
            overflow: hidden;
        }
        body {
            display: flex;
            flex-direction: column;
            background: #f1f5f9;
        }
        [data-theme="dark"] body {
            background: #0b1120;
        }
        body, button, input, select, textarea, a, span, div, h1, h2, h3, h4, h5, h6, label {
            font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif !important;
        }
        header.rms-external-header {
            flex-shrink: 0;
        }
        main.rms-external-main {
            flex: 1 1 auto;
            min-height: 0;
            width: 100%;
            display: flex;
            flex-direction: column;
            position: relative;
            overflow: hidden;
        }
    </style>

    <x-ui-viewport-scaler />
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    @vite(['resources/css/dashboard.css', 'resources/css/notifications.css', 'resources/js/dashboard.js'])
    @livewireStyles
    <title>{{ $title ?? 'CSPC - RMS Subsystem' }}</title>
    @stack('styles')
</head>
<body data-gramm="false" data-gramm_editor="false" data-enable-grammarly="false">
    <header class="rms-external-header">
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

    <main class="rms-external-main">
        {{ $slot }}
    </main>

    <x-messify.floating-widget />
    <x-dts.scanner-widget />
    <livewire:components.scanner-modal />
    @auth
    <livewire:components.session-guard />
    @endauth
    <x-rms-error />

    @livewireScripts
    @stack('scripts')
</body>
</html>
