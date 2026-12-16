<?php

use App\Helpers\NetworkHelper;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Volt\Component;

new class extends Component {
    public int $idleTimeoutMinutes = 15;
    public int $navSeq = 0;
    public int $userId = 0;
    public string $tabSessionKey = '';

    public function mount(): void
    {
        $this->idleTimeoutMinutes = $this->configuredIdleTimeoutMinutes();
        $this->navSeq = (int) (request()->attributes->get('rms_nav_seq') ?? session('rms_nav_seq', 0));
        $this->userId = (int) (Auth::id() ?? 0);
    }

    public function activeHeartbeat(): void
    {
        $user = Auth::user();
        if (! $user) {
            return;
        }

        $accDetailsTbl = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
        try {
            DB::table($accDetailsTbl)
                ->where('account_id', $user->id)
                ->update([
                    'is_currently_online' => true,
                    'last_online_time' => now(),
                ]);
        } catch (\Throwable) {}
    }

    public function stay(): void
    {
        $this->activeHeartbeat();
    }

    public function logoutNow()
    {
        $user = Auth::user();
        if ($user) {
            $secLogsTbl = Schema::hasTable('sys_security_logs') ? 'sys_security_logs' : 'security_logs';
            $secStatusTbl = Schema::hasTable('sys_security_status') ? 'sys_security_status' : 'security_status';
            $accDetailsTbl = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';

            $statusId = 3;
            try {
                if (DB::table($secStatusTbl)->where('status_id', 8)->exists()) {
                    $statusId = 8;
                }
            } catch (\Throwable) {}

            try {
                DB::table($secLogsTbl)->insert([
                    'status' => $statusId, // Session Timeout (8) or Logout (3)
                    'account' => $user->id,
                    'user_ipaddr' => NetworkHelper::getClientIp(),
                    'time' => now(),
                ]);
            } catch (\Throwable) {}

            try {
                DB::table($accDetailsTbl)
                    ->where('account_id', $user->id)
                    ->update([
                        'is_currently_online' => false,
                        'last_online_time' => now(),
                    ]);
                DB::table('sessions')->where('user_id', $user->id)->delete();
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

        \Illuminate\Support\Facades\Cookie::queue(
            cookie('rms_logout_reason', 'inactivity', 5, '/', null, false, false, false, 'Lax')
        );

        $this->redirect(route('login', ['reason' => 'inactivity']));
    }

    private function configuredIdleTimeoutMinutes(): int
    {
        $minutes = 15;
        try {
            $table = Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
            if (Schema::hasTable($table)) {
                $settingVal = DB::table($table)->where('key', 'tab_close_idle_timeout_minutes')->value('value');
                if ($settingVal !== null && is_numeric($settingVal) && (int) $settingVal > 0) {
                    $minutes = (int) $settingVal;
                }
            }
        } catch (\Throwable) {}

        return max(1, $minutes);
    }
};
?>

<div
    wire:ignore
    x-data="{
        userId: {{ (int) $userId }},
        lastActive: Date.now(),
        lastPing: Date.now(),
        warn: false,
        left: 60,
        // Configured minutes = idle time before the warning modal appears.
        idleMs: {{ (int) $idleTimeoutMinutes }} * 60 * 1000,
        // After the modal appears, give a fixed grace period before logout.
        warningMs: 60 * 1000,
        // Total session lifetime used for the activity cookie (idle + grace).
        timeoutMs: {{ (int) $idleTimeoutMinutes }} * 60 * 1000 + 60 * 1000,
        pingIntervalMs: 2 * 60 * 1000,
        refreshToken: '{{ \App\Helpers\SubsystemHelper::refreshToken() }}',
        refreshing: false,
        checkInFlight: false,

        sharedLastActive() {
            let shared = this.lastActive;
            try {
                const raw = localStorage.getItem('rms_last_active_' + this.userId);
                const parsed = raw ? Number(raw) : 0;
                if (parsed > shared) shared = parsed;
            } catch (_) {}
            return shared;
        },

        onUserActivity() {
            const now = Date.now();
            this.lastActive = now;
            window.__rmsLastActive = now;
            try {
                if (this.userId) localStorage.setItem('rms_last_active_' + this.userId, String(now));
            } catch (_) {}
            document.cookie = 'rms_client_active=' + now + '; path=/; max-age=' + Math.ceil(this.timeoutMs / 1000) + '; SameSite=Lax';
            if (this.warn) {
                this.warn = false;
                $wire.stay();
                this.lastPing = Date.now();
            } else if (Date.now() - this.lastPing > this.pingIntervalMs) {
                this.lastPing = Date.now();
                $wire.activeHeartbeat();
            }
        },

        tick() {
            const effectiveLast = this.sharedLastActive();
            if (effectiveLast > this.lastActive) {
                this.lastActive = effectiveLast;
            }
            const elapsed = Date.now() - effectiveLast;

            // Wait the full idle period, then show the modal. Activity in ANY tab
            // resets sharedLastActive so background tabs never log out an active user.
            if (elapsed >= this.idleMs + this.warningMs) {
                this.warn = false;
                $wire.logoutNow();
            } else if (elapsed >= this.idleMs) {
                this.warn = true;
                this.left = Math.max(1, Math.ceil((this.idleMs + this.warningMs - elapsed) / 1000));
            } else {
                this.warn = false;
            }
        },

        stay() {
            const now = Date.now();
            this.lastActive = now;
            this.lastPing = now;
            this.warn = false;
            try {
                if (this.userId) localStorage.setItem('rms_last_active_' + this.userId, String(now));
            } catch (_) {}
            $wire.stay();
        },

        checkSystemRefresh() {
            if (this.refreshing || this.checkInFlight) return;
            this.checkInFlight = true;
            fetch('{{ url('/api/systems/refresh-token') }}', { headers: { 'Accept': 'application/json' } })
                .then(async (r) => {
                    if (r.status === 401) {
                        const err = await r.json().catch(() => null);
                        const target = (err && err.redirect) ? err.redirect : '{{ route('login') }}';
                        this.refreshing = true;
                        window.location.replace(target);
                        return null;
                    }
                    return r.ok ? r.json() : null;
                })
                .then((data) => {
                    if (!data || !data.token) return;
                    if (!this.refreshToken) {
                        this.refreshToken = data.token;
                        return;
                    }
                    if (data.token !== this.refreshToken) {
                        this.refreshing = true;
                        window.location.reload();
                    }
                })
                .catch(() => {})
                .finally(() => {
                    this.checkInFlight = false;
                });
        },

        applySystemRefreshToken(detail) {
            const token = typeof detail === 'string' ? detail : (detail && detail.token);
            if (token) this.refreshToken = token;
        }
    }"
    x-init="
        setInterval(() => tick(), 1000);
        setInterval(() => checkSystemRefresh(), 30000);
        // Camera / barcode-scanner usage is real activity even when the user
        // never touches the mouse or keyboard — without this, a camera-only
        // scanning session would hit the inactivity logout mid-use.
        window.__rmsLastActive = Date.now();
        try {
            if (userId) localStorage.setItem('rms_last_active_' + userId, String(window.__rmsLastActive));
        } catch (_) {}
        window.addEventListener('storage', (e) => {
            if (userId && e.key === 'rms_last_active_' + userId && e.newValue) {
                const ts = Number(e.newValue);
                if (ts > lastActive) {
                    lastActive = ts;
                    warn = false;
                }
            }
        });
        document.cookie = 'rms_client_active=' + window.__rmsLastActive + '; path=/; max-age=' + Math.ceil(timeoutMs / 1000) + '; SameSite=Lax';
        window.addEventListener('message', (event) => {
            if (event.origin !== window.location.origin) return;
            if (!event.data || event.data.type !== 'rms-user-activity') return;
            onUserActivity();
        });
        window.addEventListener('scanner-activity', () => onUserActivity());
        const applyRefreshToken = (e) => applySystemRefreshToken(e && e.detail !== undefined ? e.detail : e);
        document.addEventListener('system-refresh-token-changed', applyRefreshToken);
        window.addEventListener('system-refresh-token-changed', applyRefreshToken);
        if (window.Livewire && typeof window.Livewire.on === 'function') {
            window.Livewire.on('system-refresh-token-changed', (e) => applySystemRefreshToken(e && e.detail !== undefined ? e.detail : e));
        }
        // Intercept 401 Livewire / fetch responses carrying X-Livewire-Redirect (e.g. admin updated role/office)
        if (!window.__rmsForcedLogoutHooked) {
            window.__rmsForcedLogoutHooked = true;
            const origFetch = window.fetch;
            window.fetch = function (...args) {
                return origFetch.apply(this, args).then((resp) => {
                    if (resp && resp.status === 401) {
                        const redir = resp.headers && resp.headers.get('X-Livewire-Redirect');
                        if (redir) {
                            window.location.replace(redir);
                        }
                    }
                    return resp;
                });
            };
        }
    "
    @mousemove.window.passive="onUserActivity()"
    @mousedown.window.passive="onUserActivity()"
    @keydown.window.passive="onUserActivity()"
    @touchstart.window.passive="onUserActivity()"
    @scroll.window.passive="onUserActivity()"
>
    <div class="inactivity-modal" x-show="warn" x-cloak style="z-index: 99999;">
        <div class="inactivity-overlay"></div>
        <div class="inactivity-box">
            <div class="inactivity-icon">
                <i class="fa-solid fa-clock-rotate-left"></i>
            </div>
            <h3>Are you still there?</h3>
            <p>You will be logged out in <span x-text="left">60</span> seconds due to inactivity.</p>
            <button type="button" class="btn-stay" @click="stay()">Stay Logged In</button>
        </div>
    </div>

    <script>
        (function () {
            const userId = {{ (int) $userId }};
            const navSeq = {{ (int) $navSeq }};
            const tabClosedUrl = '{{ url('/api/session/tab-closed') }}';
            const csrfToken = '{{ csrf_token() }}';

            if (!userId) return;

            // Track THIS tab's exact server-issued navigation sequence.
            // Never read another tab's sequence from localStorage on pagehide —
            // otherwise reloading (F5) or navigating in another tab would make a
            // stale pagehide beacon impersonate the newest nav_seq and log out!
            window.__rmsCurrentNavSeq = navSeq;

            // Bind tab-close lifecycle listeners once per browser window/tab
            if (window.__rmsTabCloseGuardBound) {
                return;
            }
            window.__rmsTabCloseGuardBound = true;

            let isInternalNavigation = false;
            let navResetTimer = null;
            let beaconSent = false;

            const markInternalNavigation = () => {
                isInternalNavigation = true;
                if (navResetTimer) clearTimeout(navResetTimer);
                navResetTimer = setTimeout(() => {
                    isInternalNavigation = false;
                }, 1500);
            };

            // Track open tabs for this user so closing ONE tab while another tab
            // is still open never terminates the active session.
            const tabsKey = 'rms_open_tabs_' + userId;
            const myTabId = 'tab_' + Date.now() + '_' + Math.random().toString(36).slice(2, 8);
            const TAB_TTL_MS = 25000;

            const readOpenTabs = () => {
                try {
                    const raw = localStorage.getItem(tabsKey);
                    const obj = raw ? JSON.parse(raw) : {};
                    if (!obj || typeof obj !== 'object') return {};
                    const cutoff = Date.now() - TAB_TTL_MS;
                    const clean = {};
                    Object.keys(obj).forEach((k) => {
                        if (Number(obj[k]) >= cutoff) clean[k] = Number(obj[k]);
                    });
                    return clean;
                } catch (_) {
                    return {};
                }
            };

            const touchMyTab = () => {
                try {
                    const tabs = readOpenTabs();
                    tabs[myTabId] = Date.now();
                    localStorage.setItem(tabsKey, JSON.stringify(tabs));
                } catch (_) {}
            };

            const unregisterMyTabAndCountOthers = () => {
                try {
                    const tabs = readOpenTabs();
                    delete tabs[myTabId];
                    localStorage.setItem(tabsKey, JSON.stringify(tabs));
                    return Object.keys(tabs).length;
                } catch (_) {
                    return 0;
                }
            };

            touchMyTab();
            setInterval(touchMyTab, 8000);

            document.addEventListener('visibilitychange', () => {
                if (document.visibilityState === 'visible') {
                    beaconSent = false;
                    touchMyTab();
                }
            });

            // Same-origin in-tab link clicks are navigation, not tab closure
            // (bubble phase so preventDefault() from Livewire/Alpine/JS handlers is respected)
            document.addEventListener('click', (event) => {
                if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
                    return;
                }
                const anchor = event.target && event.target.closest ? event.target.closest('a[href]') : null;
                if (!anchor) return;
                if (anchor.hasAttribute('wire:click') || anchor.hasAttribute('wire:click.prevent') || anchor.hasAttribute('wire:navigate')) {
                    return;
                }
                const href = anchor.getAttribute('href') || '';
                if (!href || href.startsWith('#') || href.startsWith('javascript:') || href.startsWith('mailto:') || href.startsWith('tel:')) {
                    return;
                }
                const target = (anchor.getAttribute('target') || '').toLowerCase();
                if (target && target !== '_self') return;
                if (anchor.hasAttribute('download')) return;

                try {
                    const url = new URL(anchor.href, window.location.href);
                    if (url.origin === window.location.origin) {
                        markInternalNavigation();
                    }
                } catch (e) {}
            }, false);

            // Same-origin in-tab form submissions are navigation, not tab closure
            document.addEventListener('submit', (event) => {
                if (event.defaultPrevented) return;
                const form = event.target;
                if (!form || form.tagName !== 'FORM') return;
                const target = (form.getAttribute('target') || '').toLowerCase();
                if (target && target !== '_self') return;
                try {
                    const action = form.getAttribute('action') || window.location.href;
                    const url = new URL(action, window.location.href);
                    if (url.origin === window.location.origin) {
                        markInternalNavigation();
                    }
                } catch (e) {}
            }, false);

            // Never show a bfcache-restored authenticated page without revalidating with the server
            window.addEventListener('pageshow', (event) => {
                if (event.persisted) {
                    window.location.reload();
                }
            });

            window.addEventListener('pagehide', (event) => {
                if (event.persisted) return;
                if (isInternalNavigation) {
                    unregisterMyTabAndCountOthers();
                    return;
                }
                if (beaconSent) return;
                const remainingTabs = unregisterMyTabAndCountOthers();
                // Another tab for this account is still open — do NOT terminate the session!
                if (remainingTabs > 0) {
                    return;
                }
                beaconSent = true;

                // Clear activity cookie immediately (last tab closed)
                document.cookie = 'rms_client_active=; path=/; max-age=0; SameSite=Lax';

                const effectiveNavSeq = Number(window.__rmsCurrentNavSeq || navSeq || 0);

                const payload = new URLSearchParams();
                payload.set('nav_seq', String(effectiveNavSeq));
                payload.set('_token', csrfToken);

                if (navigator.sendBeacon) {
                    navigator.sendBeacon(tabClosedUrl, payload);
                } else {
                    try {
                        fetch(tabClosedUrl, {
                            method: 'POST',
                            body: payload,
                            credentials: 'same-origin',
                            keepalive: true,
                        });
                    } catch (e) {}
                }
            });
        })();
    </script>
</div>

<style>
    [x-cloak] { display: none !important; }
    .inactivity-overlay {
        position: fixed;
        inset: 0;
        background: rgba(0, 0, 0, 0.65);
        backdrop-filter: blur(4px);
        z-index: 99998;
    }
    .inactivity-box {
        position: fixed;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        background: #ffffff;
        padding: 32px 40px;
        border-radius: 16px;
        text-align: center;
        z-index: 99999;
        box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.35);
        max-width: 420px;
        width: 90%;
        animation: inactivityPop 0.2s ease-out;
    }
    @keyframes inactivityPop {
        from { transform: translate(-50%, -46%) scale(0.95); opacity: 0; }
        to { transform: translate(-50%, -50%) scale(1); opacity: 1; }
    }
    .inactivity-icon {
        font-size: 2.5rem;
        color: #f59e0b;
        margin-bottom: 12px;
    }
    .inactivity-box h3 {
        margin: 0 0 8px;
        font-size: 1.35rem;
        font-weight: 700;
        color: #1e293b;
    }
    .inactivity-box p {
        margin: 0 0 24px;
        color: #64748b;
        font-size: 0.95rem;
        line-height: 1.5;
    }
    .inactivity-box span {
        font-weight: 700;
        color: #ef4444;
        font-size: 1.15rem;
    }
    .btn-stay {
        background: #2563eb;
        color: #ffffff;
        border: none;
        padding: 12px 28px;
        border-radius: 10px;
        font-weight: 600;
        font-size: 0.95rem;
        cursor: pointer;
        transition: all 0.2s ease;
        box-shadow: 0 4px 6px -1px rgba(37, 99, 235, 0.2);
    }
    .btn-stay:hover {
        background: #1d4ed8;
        transform: translateY(-1px);
        box-shadow: 0 6px 12px -2px rgba(37, 99, 235, 0.3);
    }
</style>
