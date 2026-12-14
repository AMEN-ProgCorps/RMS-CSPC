<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ auth()->check() ? (auth()->user()?->theme() ?? 'light') : 'light' }}">
<head>
    <title>{{ $title ?? 'RMS CSPC' }}</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="rms-portal" content="true">
    @auth
    <meta name="rms-portal-auth" content="true">
    @endauth
    <link rel="icon" href="{{ asset('images/cspc.webp') }}" type="image/webp">
    <script>
        (function() {
            // Public portal pages (login / track) stay light. Authenticated portal
            // respects the user's RMS theme so widgets like DTS Scanner dark-mode.
            var forcedTheme = @json(\App\Helpers\UserPreferenceDefaultHelper::forcedTheme());
            window.RMS_FORCED_THEME = forcedTheme;
            var isAuthedPortal = !!document.querySelector('meta[name="rms-portal-auth"]');
            if (!isAuthedPortal) {
                document.documentElement.setAttribute('data-theme', 'light');
            } else {
                var theme = forcedTheme || 'light';
                if (!forcedTheme) {
                    try { theme = localStorage.getItem('rms-theme') || '{{ auth()->user()?->theme() ?? \App\Helpers\UserPreferenceDefaultHelper::getDefaultTheme() }}'; } catch (e) {}
                }
                document.documentElement.setAttribute('data-theme', theme === 'dark' ? 'dark' : 'light');
            }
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

    @if(request()->routeIs('portal') || request()->is('portal'))
    <x-ui-viewport-scaler />
    @endif
    @vite(['resources/css/dashboard.css', 'resources/css/notifications.css', 'resources/js/dashboard.js'])
    @stack('styles')

    @livewireStyles
</head>
<body>
    {{ $slot }}

    @auth
        <livewire:components.patch-logs />
    @endauth

    @livewireScripts
    @stack('scripts')

    @auth
    @if(\Illuminate\Support\Facades\Cache::remember('rms_page_prewarming_enabled', 300, fn () => \DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings')->where('key', 'page_prewarming_enabled')->value('value') === 'true'))
        @php
            $prewarmUrls = ['/portal', '/profile', '/profile/security-logs', '/profile/notification-manager', '/profile/patch-notes'];
            $perms = auth()->user()?->permissions;
            if ($perms) {
                if ($perms->is_sadm || $perms->can_access_dts) {
                    $prewarmUrls[] = '/dts';
                    if ($perms->is_sadm || $perms->can_dts_user_received) {
                        $prewarmUrls[] = '/dts/receive';
                    }
                    if ($perms->is_sadm || $perms->can_dts_use_internal) {
                        $prewarmUrls[] = '/dts/create/internal';
                        $prewarmUrls[] = '/dts/list/internal';
                    }
                    if ($perms->is_sadm || $perms->can_dts_use_external) {
                        $prewarmUrls[] = '/dts/create/external';
                        $prewarmUrls[] = '/dts/list/external';
                    }
                    if ($perms->is_sadm || $perms->can_dts_use_application) {
                        $prewarmUrls[] = '/dts/create/application-letters';
                        $prewarmUrls[] = '/dts/list/application-letters';
                    }
                    if ($perms->is_sadm || $perms->can_dts_use_issuance) {
                        $prewarmUrls[] = '/dts/create/issuances';
                        $prewarmUrls[] = '/dts/list/issuances';
                    }
                }
                if ($perms->is_sadm || $perms->can_access_rdp) {
                    $prewarmUrls[] = '/rdp';
                    $prewarmUrls[] = '/rdp/add-records/inventory-and-appraisal';
                    $prewarmUrls[] = '/rdp/add-records/records-and-disposition-schedule';
                    $prewarmUrls[] = '/rdp/reports/nap-form-1';
                    $prewarmUrls[] = '/rdp/reports/nap-form-2';
                    $prewarmUrls[] = '/rdp/reports/nap-form-3';
                    $prewarmUrls[] = '/rdp/reports/master-lifecycle';
                }
                if ($perms->is_sadm || $perms->can_access_dcs) {
                    $prewarmUrls[] = '/dcs';
                    if (\App\Helpers\RegisterQueryHelper::isLimitedDcsUser()) {
                        if (\App\Helpers\RegisterQueryHelper::canAccessOfficeIntake()) {
                            $prewarmUrls[] = '/dcs/office/incoming';
                            $prewarmUrls[] = '/dcs/office/drf';
                            $prewarmUrls[] = '/dcs/office/dcn';
                            $prewarmUrls[] = '/dcs/office/documents';
                        }
                    } elseif (! \App\Helpers\RegisterQueryHelper::isDcsPathPending()) {
                        $prewarmUrls[] = '/dcs/register';
                        $prewarmUrls[] = '/dcs/register/update';
                        $prewarmUrls[] = '/dcs/reports/masterlist';
                        $prewarmUrls[] = '/dcs/monitoring';
                        $prewarmUrls[] = '/dcs/reports/opcr';
                        $prewarmUrls[] = '/dcs/reports/others';
                        $prewarmUrls[] = '/dcs/stamping';
                        $prewarmUrls[] = '/dcs/database';
                        $prewarmUrls[] = '/dcs/settings';
                    }
                }
                if ($perms->is_sadm || $perms->is_admin) {
                    $prewarmUrls[] = '/admin/console';
                    $prewarmUrls[] = '/admin/accounts/users';
                    $prewarmUrls[] = '/admin/accounts/roles';
                    $prewarmUrls[] = '/admin/accounts/offices';
                    $prewarmUrls[] = '/admin/activity/logins';
                    $prewarmUrls[] = '/admin/activity/account-changes';
                    $prewarmUrls[] = '/admin/activity/notifications';
                    $prewarmUrls[] = '/admin/dts/transaction-logs';
                    $prewarmUrls[] = '/admin/dts/update-logs';
                    $prewarmUrls[] = '/admin/dts/transaction-flows';
                    $prewarmUrls[] = '/admin/rdp/records-logs';
                    $prewarmUrls[] = '/admin/rdp/update-logs';
                    $prewarmUrls[] = '/admin/subsystems/add';
                    $prewarmUrls[] = '/admin/subsystems/activate';
                    $prewarmUrls[] = '/admin/subsystems/deactivate';
                    $prewarmUrls[] = '/admin/subsystems/changes-logs';
                    $prewarmUrls[] = '/admin/subsystems/patch-notes';
                    $prewarmUrls[] = '/admin/subsystems/manuals';
                }
            }
        @endphp
    <script>
        document.addEventListener("DOMContentLoaded", () => {
            const userId = "{{ auth()->id() }}";
            const prewarmKey = 'rms_prewarmed_' + userId;
            if (sessionStorage.getItem(prewarmKey)) {
                return;
            }

            const urls = {!! json_encode($prewarmUrls) !!};

            let index = 0;
            const prewarmNext = () => {
                if (index >= urls.length) {
                    sessionStorage.setItem(prewarmKey, 'true');
                    console.log('RMS Application pre-warming/health-checkup completed successfully.');
                    return;
                }
                const url = urls[index++];
                fetch(url, { priority: 'low', headers: { 'X-RMS-Prewarm': '1' } })
                    .then(() => {
                        setTimeout(prewarmNext, 300);
                    })
                    .catch(() => {
                        setTimeout(prewarmNext, 300);
                    });
            };

            setTimeout(prewarmNext, 2000);
        });
    </script>
    @endif
    @endauth
    <x-rms-error />
    <x-messify.floating-widget />
    <x-dts.scanner-widget />
    @auth
    <livewire:components.scanner-modal />
    <livewire:components.session-guard />
    @endauth
</body>
</html>
