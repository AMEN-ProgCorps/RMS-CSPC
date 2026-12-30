<?php
/**
 * Shared Header Notification Bell and Dropdown Volt Component
 */

use Livewire\Volt\Component;
use Livewire\Attributes\On;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

new class extends Component {
    /** @var mixed Holds the collection of active notifications for display */
    public $notifications = [];

    /** @var int Tracks total count of unread notifications */
    public $unreadCount = 0;

    /** @var bool Controlled via Alpine.js, keeps sync of dropdown state */
    public $showDropdown = false;

    /** @var bool Tracks whether initial mount load completed */
    public bool $hasMounted = false;

    /** @var bool Tracks whether popout notifications are enabled for the current user */
    public bool $popoutNotificationsEnabled = true;

    /** @var string Active subsystem tab filter: all|dcs|dts|rdp */
    public string $activeTab = 'all';

    /** @var array<int, string> Subsystem tab keys the user may see (account access, not page-scoped) */
    public array $accessibleTabs = ['all'];

    /**
     * Component mount hook.
     */
    public function mount()
    {
        $user = Auth::user();
        $this->popoutNotificationsEnabled = $user ? $user->popoutNotifications() : true;
        $this->accessibleTabs = $this->resolveAccessibleTabs();
        $this->loadNotifications();
    }

    /**
     * @return list<string>
     */
    private function resolveAccessibleTabs(): array
    {
        $tabs = ['all'];
        $perms = Auth::user()?->permissions;
        if (! $perms) {
            return $tabs;
        }

        if (! empty($perms->is_sadm) || ! empty($perms->can_access_dcs)) {
            $tabs[] = 'dcs';
        }
        if (! empty($perms->is_sadm) || ! empty($perms->can_access_dts)) {
            $tabs[] = 'dts';
        }
        if (! empty($perms->is_sadm) || ! empty($perms->can_access_rdp)) {
            $tabs[] = 'rdp';
        }

        return array_values(array_unique($tabs));
    }

    public function setTab(string $tab): void
    {
        if (! in_array($tab, $this->accessibleTabs, true)) {
            $this->activeTab = 'all';

            return;
        }
        $this->activeTab = $tab;
    }

    /**
     * Loads notifications for the current authenticated user and office scope,
     * restricted by accessible subsystems.
     */
    public function loadNotifications()
    {
        $userId = Auth::id();
        if (!$userId) {
            $this->notifications = collect();
            $this->unreadCount = 0;
            return;
        }

        $user = Auth::user();
        $perms = $user?->permissions;

        // Cache table name lookups (Schema::hasTable hits the DB each call).
        $accDetailsTbl = \Illuminate\Support\Facades\Cache::remember('tbl_acc_details', 3600, fn () =>
            \Illuminate\Support\Facades\Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details'
        );
        $officeTbl = \Illuminate\Support\Facades\Cache::remember('tbl_office', 3600, fn () =>
            \Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office'
        );
        $notifTbl = \Illuminate\Support\Facades\Cache::remember('tbl_notifications', 3600, fn () =>
            \Illuminate\Support\Facades\Schema::hasTable('sys_notifications') ? 'sys_notifications' : 'notifications'
        );
        $notifContentTbl = \Illuminate\Support\Facades\Cache::remember('tbl_notif_content', 3600, fn () =>
            \Illuminate\Support\Facades\Schema::hasTable('sys_notif_content') ? 'sys_notif_content' : 'notif_content'
        );
        $subsystemsTbl = \Illuminate\Support\Facades\Cache::remember('tbl_subsystems', 3600, fn () =>
            \Illuminate\Support\Facades\Schema::hasTable('sys_subsystems') ? 'sys_subsystems' : 'subsystems'
        );
        $notifDivTbl = \Illuminate\Support\Facades\Cache::remember('tbl_notification_div', 3600, fn () =>
            \Illuminate\Support\Facades\Schema::hasTable('sys_notification_div') ? 'sys_notification_div' : 'notification_div'
        );

        // Get user's office details to restrict notifications scoping
        $office = DB::table($accDetailsTbl)
            ->join($officeTbl, "{$accDetailsTbl}.office_id", '=', "{$officeTbl}.id")
            ->where("{$accDetailsTbl}.account_id", $userId)
            ->select("{$officeTbl}.office_code")
            ->first();

        if (!$office) {
            $this->notifications = collect();
            $this->unreadCount = 0;
            return;
        }

        // Determine accessible subsystems based on role permissions
        $allowedSubsystems = ['Profile Manager']; // Default accessible subsystem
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

        // Do not page-scope the bell list here. Tabs (All / DCS / DTS / RDP) need the full
        // accessible set; scoping via Livewire Referer caused the badge to flicker (e.g. 64↔22).

        // Fetch notifications list, combining with read/unread statuses in notification_div table
        $sessionId = session()->getId();
        $hasReadAtSession = \Illuminate\Support\Facades\Cache::remember(
            "col_{$notifDivTbl}_read_at_session",
            3600,
            fn () => \Illuminate\Support\Facades\Schema::hasColumn($notifDivTbl, 'read_at_session')
        );
        $this->notifications = \App\Helpers\RegisterQueryHelper::bellNotificationsBaseQuery(
            (int) $userId,
            (string) $office->office_code,
            $allowedSubsystems
        )
            ->where(function ($query) use ($notifDivTbl, $sessionId, $hasReadAtSession) {
                $query->whereNull("{$notifDivTbl}.status")
                      ->orWhere("{$notifDivTbl}.status", '!=', 'read');
                if ($hasReadAtSession) {
                    $query->orWhere(function ($subQuery) use ($notifDivTbl, $sessionId) {
                        $subQuery->where("{$notifDivTbl}.status", '=', 'read')
                                 ->where("{$notifDivTbl}.read_at_session", '=', $sessionId);
                    });
                }
            })
            ->orderBy("{$notifTbl}.created_at", 'desc')
            ->select(
                "{$notifTbl}.id",
                "{$subsystemsTbl}.subsystem_name",
                "{$notifContentTbl}.content",
                "{$notifContentTbl}.redirect_url",
                "{$notifTbl}.created_at",
                DB::raw("COALESCE({$notifDivTbl}.status, 'unread') as status")
            )
            ->get();

        $this->notifications = \App\Helpers\RegisterQueryHelper::filterBellNotifications($this->notifications);

        // Honor Notification Manager mute preferences in the header bell inbox.
        $mutedMap = \App\Helpers\NotificationFilterHelper::getUserMutedMap((int) $userId);
        if (! empty($mutedMap)) {
            $this->notifications = collect($this->notifications)
                ->reject(fn ($n) => \App\Helpers\NotificationFilterHelper::isMuted(
                    (string) ($n->content ?? ''),
                    (string) ($n->subsystem_name ?? ''),
                    $mutedMap,
                    $n->created_at ?? null
                ))
                ->values();
        }

        $previousCount = $this->unreadCount;
        $this->unreadCount = $this->notifications->where('status', 'unread')->count();

        // If unread count increases while viewing the page, trigger the popout overlay if enabled
        if ($this->hasMounted && $this->unreadCount > $previousCount && $this->popoutNotificationsEnabled) {
            $latest = $this->notifications->first(fn ($n) => $n->status === 'unread');
            if ($latest) {
                $this->dispatchBrowserOverlay([
                    'id' => (int) $latest->id,
                    'subsystem_name' => (string) ($latest->subsystem_name ?? 'RMS Notification'),
                    'content' => (string) ($latest->content ?? ''),
                    'redirect_url' => $latest->redirect_url ? (string) $latest->redirect_url : null,
                    'time' => \Carbon\Carbon::parse($latest->created_at)->diffForHumans(),
                ]);
            }
        }
        $this->hasMounted = true;
    }

    /**
     * Reload when Notification Manager mute preferences change.
     */
    #[On('rms-notification-updated')]
    public function onNotificationPreferencesUpdated(): void
    {
        $this->loadNotifications();
    }

    /**
     * Fire the popout via window CustomEvent (same shape as Messify unread-count).
     * Livewire's $this->dispatch(name, [array]) wraps the payload so Alpine
     * receives detail as [{...}] and the overlay never opens.
     *
     * @param  array<string, mixed>  $payload
     */
    private function dispatchBrowserOverlay(array $payload): void
    {
        if (empty($payload['content'])) {
            return;
        }

        $json = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT);
        if ($json === false) {
            return;
        }

        // Sound is played by the Alpine overlay handler (triggerOverlay).
        $this->js(
            'window.dispatchEvent(new CustomEvent("rms-notification-overlay-show", { detail: '.$json.' }));'
        );
    }

    /**
     * Listener for popout notification settings change.
     */
    #[On('rms-popout-setting-changed')]
    public function onPopoutSettingChanged($enabled = true): void
    {
        $this->popoutNotificationsEnabled = (bool) $enabled;
    }

    /**
     * Listener for notification ping events from the floating widget or background pollers.
     */
    #[On('rms-notification-ping')]
    public function onNotificationPing($notification = null)
    {
        $this->loadNotifications();
        if (!$this->popoutNotificationsEnabled) {
            return;
        }

        $userId = Auth::id();
        $mutedMap = \App\Helpers\NotificationFilterHelper::getUserMutedMap($userId ? (int) $userId : null);

        if ($notification && !empty($notification['id'])) {
            if (!\App\Helpers\NotificationFilterHelper::isMuted(
                (string) ($notification['content'] ?? ''),
                (string) ($notification['subsystem_name'] ?? ''),
                $mutedMap,
                $notification['created_at'] ?? now()
            )) {
                $this->dispatchBrowserOverlay([
                    'id' => (int) ($notification['id'] ?? 0),
                    'subsystem_name' => (string) ($notification['subsystem_name'] ?? 'RMS Notification'),
                    'content' => (string) ($notification['content'] ?? ''),
                    'redirect_url' => ! empty($notification['redirect_url']) ? (string) $notification['redirect_url'] : null,
                    'time' => (string) ($notification['time'] ?? 'Just now'),
                ]);
            }
        } else {
            $latest = $this->notifications->first(function ($n) use ($mutedMap) {
                return $n->status === 'unread' && !\App\Helpers\NotificationFilterHelper::isMuted(
                    (string) ($n->content ?? ''),
                    (string) ($n->subsystem_name ?? ''),
                    $mutedMap,
                    $n->created_at ?? null
                );
            });
            if ($latest) {
                $this->dispatchBrowserOverlay([
                    'id' => (int) $latest->id,
                    'subsystem_name' => (string) ($latest->subsystem_name ?? 'RMS Notification'),
                    'content' => (string) ($latest->content ?? ''),
                    'redirect_url' => $latest->redirect_url ? (string) $latest->redirect_url : null,
                    'time' => \Carbon\Carbon::parse($latest->created_at)->diffForHumans(),
                ]);
            }
        }
    }

    /**
     * Handles notification message click: marks it as read and redirects if redirect_url is populated.
     */
    public function handleNotificationClick($notificationId)
    {
        $notifTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_notifications') ? 'sys_notifications' : 'notifications';
        $notifContentTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_notif_content') ? 'sys_notif_content' : 'notif_content';

        $notification = DB::table($notifTbl)
            ->join($notifContentTbl, "{$notifTbl}.contents", '=', "{$notifContentTbl}.id")
            ->where("{$notifTbl}.id", $notificationId)
            ->select("{$notifContentTbl}.redirect_url", "{$notifContentTbl}.content")
            ->first();

        $this->markAsRead($notificationId);

        // 2. Office intake submissions / correction unlocks
        if ($notification && $notification->redirect_url) {
            $intake = \App\Helpers\OfficeIntakeHelper::parseIntakeNotificationUrl($notification->redirect_url);
            if ($intake) {
                $this->showDropdown = false;
                $this->dispatch('close-notifications');

                // Office correction unlock → open the editable form directly
                if (! empty($intake['edit'])) {
                    $this->redirect(
                        route(
                            $intake['type'] === 'dcn' ? 'dcs.office.dcn.edit' : 'dcs.office.drf.edit',
                            $intake['id'],
                            absolute: false
                        ),
                        navigate: false
                    );

                    return;
                }

                if (\App\Helpers\RegisterQueryHelper::canBrowseAllOfficeIntake()) {
                    $notifQuery = (string) (parse_url((string) $notification->redirect_url, PHP_URL_QUERY) ?? '');
                    parse_str($notifQuery, $notifQueryParams);
                    $isDateEditNotif = ! empty($notifQueryParams['date_edit'])
                        || str_contains(strtolower((string) ($notification->content ?? '')), 'date edit')
                        || str_contains(strtolower((string) ($notification->content ?? '')), 'edit the drf date')
                        || str_contains(strtolower((string) ($notification->content ?? '')), 'edit the dcn date');
                    if ($isDateEditNotif) {
                        $this->redirect(
                            route('dcs.requests.show', ['type' => $intake['type'], 'id' => $intake['id']], absolute: false),
                            navigate: false
                        );

                        return;
                    }
                    $this->redirect(
                        \App\Helpers\OfficeIntakeHelper::rfioOpenIntakeUrl($intake['type'], $intake['id']),
                        navigate: false
                    );

                    return;
                }

                // Office user: open their submitted form (view/show — edit if unlocked)
                $this->redirect(
                    route(
                        $intake['type'] === 'dcn' ? 'dcs.office.dcn.show' : 'dcs.office.drf.show',
                        $intake['id'],
                        absolute: false
                    ),
                    navigate: false
                );

                return;
            }

            // Limited intake users must never be sent to register/stamping/etc.
            // Registered-success links (/dcs/office/...?registered=1) open the form show page.
            if (\App\Helpers\RegisterQueryHelper::isLimitedDcsUser()) {
                $this->showDropdown = false;
                $this->dispatch('close-notifications');

                $path = ltrim((string) (parse_url((string) $notification->redirect_url, PHP_URL_PATH) ?? ''), '/');
                if (preg_match('#^dcs/office/(drf|dcn)/(\d+)$#', $path, $matches)) {
                    $this->redirect(
                        route(
                            $matches[1] === 'dcn' ? 'dcs.office.dcn.show' : 'dcs.office.drf.show',
                            (int) $matches[2],
                            absolute: false
                        ),
                        navigate: false
                    );

                    return;
                }

                // Incoming / Masterlist / other office intake pages keep their target URL.
                if (
                    $path === 'dcs/office/incoming'
                    || str_starts_with($path, 'dcs/office/incoming/')
                    || $path === 'dcs/office/documents'
                    || str_starts_with($path, 'dcs/office/documents')
                    || $path === 'dcs/office/drf'
                    || $path === 'dcs/office/dcn'
                    || str_starts_with($path, 'dcs/office/')
                ) {
                    $this->redirectNotificationUrl((string) $notification->redirect_url);

                    return;
                }

                $this->redirectNotificationUrl(route('dcs.office.incoming', absolute: false));

                return;
            }

            $path = ltrim((string) (parse_url((string) $notification->redirect_url, PHP_URL_PATH) ?? ''), '/');
            $receivedCopy = preg_match('#^dcs/register/(\d+)/edit$#', $path, $receivedMatch) === 1
                && preg_match('/\breceived\b/i', (string) ($notification->content ?? ''))
                && str_contains(strtolower((string) ($notification->content ?? '')), 'marked by');
            if ($receivedCopy) {
                $this->redirect(
                    '/dcs/monitoring/distribution-retrieval?doc=' . (int) $receivedMatch[1],
                    navigate: false
                );

                return;
            }

            $this->redirectNotificationUrl((string) $notification->redirect_url);
        }
    }

    /**
     * Redirect from a notification click.
     * Cross-subsystem targets (DCS ↔ DTS ↔ RDP ↔ Admin) always full-load so layout
     * CSS/headers do not stack (e.g. DCS yellow logo over DTS branding).
     */
    private function redirectNotificationUrl(string $url): void
    {
        $this->redirect($url, navigate: ! $this->notificationNeedsFullPageLoad($url));
    }

    /**
     * True when the notification target uses a different app layout/CSS bundle
     * than the page the user is currently on.
     */
    private function notificationNeedsFullPageLoad(string $redirectUrl): bool
    {
        $targetPath = ltrim((string) (parse_url($redirectUrl, PHP_URL_PATH) ?? ''), '/');
        $targetSystem = $this->subsystemFromPath($targetPath);
        $currentSystem = $this->currentSubsystem();

        if ($targetSystem !== null && $currentSystem !== null && $targetSystem !== $currentSystem) {
            return true;
        }

        // Same-system pages that still ship a different stylesheet/header treatment.
        if (
            $targetPath === 'dcs/monitoring/distribution-retrieval'
            || str_starts_with($targetPath, 'dcs/monitoring/distribution-retrieval')
        ) {
            return true;
        }

        return false;
    }

    private function currentSubsystem(): ?string
    {
        $candidates = [
            (string) request()->headers->get('referer'),
            (string) url()->previous(),
            (string) request()->url(),
        ];

        foreach ($candidates as $url) {
            if ($url === '') {
                continue;
            }
            $path = ltrim((string) (parse_url($url, PHP_URL_PATH) ?? ''), '/');
            // Livewire update posts are not useful for layout detection.
            if ($path === 'livewire/update' || str_starts_with($path, 'livewire/')) {
                continue;
            }
            $system = $this->subsystemFromPath($path);
            if ($system !== null) {
                return $system;
            }
        }

        return null;
    }

    private function subsystemFromPath(string $path): ?string
    {
        $path = ltrim($path, '/');
        if ($path === 'dcs' || str_starts_with($path, 'dcs/')) {
            return 'dcs';
        }
        if ($path === 'dts' || str_starts_with($path, 'dts/')) {
            return 'dts';
        }
        if ($path === 'rdp' || str_starts_with($path, 'rdp/')) {
            return 'rdp';
        }
        if ($path === 'admin' || str_starts_with($path, 'admin/')) {
            return 'admin';
        }
        if ($path === 'portal' || str_starts_with($path, 'portal/')) {
            return 'portal';
        }
        if ($path === 'profile' || str_starts_with($path, 'profile/')) {
            return 'profile';
        }

        return null;
    }

    /**
     * Detect whether the user is currently viewing a DCS page.
     * Livewire updates use /livewire/update, so check the referer / previous URL.
     */
    private function isOnDcsPage(): bool
    {
        return $this->currentSubsystem() === 'dcs';
    }

    /**
     * Marks an active notification as read.
     * 
     * @param int $notificationId The ID of the notification
     */
    public function markAsRead($notificationId)
    {
        $notifTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_notifications') ? 'sys_notifications' : 'notifications';
        $notifDivTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_notification_div') ? 'sys_notification_div' : 'notification_div';

        $exists = DB::table($notifTbl)->where('id', $notificationId)->exists();
        if (!$exists) {
            $this->loadNotifications();
            return;
        }

        $userId = Auth::id();
        $payload = [
            'status' => 'read',
            'processed_on' => now(),
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn($notifDivTbl, 'read_at_session')) {
            $payload['read_at_session'] = session()->getId();
        }
        DB::table($notifDivTbl)->updateOrInsert(
            [
                'id' => $notificationId,
                'account_rec' => $userId
            ],
            $payload
        );
        $this->loadNotifications();
        $this->dispatch('rms-notification-updated');
    }

    /**
     * Marks all unread notifications visible to the user as read.
     */
    public function markAllAsRead()
    {
        $notifTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_notifications') ? 'sys_notifications' : 'notifications';
        $notifDivTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_notification_div') ? 'sys_notification_div' : 'notification_div';

        $userId = Auth::id();
        $unreadItems = $this->notifications->where('status', 'unread');
        $sessionId = session()->getId();
        $hasReadAtSession = \Illuminate\Support\Facades\Schema::hasColumn($notifDivTbl, 'read_at_session');
        
        foreach ($unreadItems as $item) {
            $exists = DB::table($notifTbl)->where('id', $item->id)->exists();
            if ($exists) {
                $payload = [
                    'status' => 'read',
                    'processed_on' => now(),
                ];
                if ($hasReadAtSession) {
                    $payload['read_at_session'] = $sessionId;
                }
                DB::table($notifDivTbl)->updateOrInsert(
                    [
                        'id' => $item->id,
                        'account_rec' => $userId
                    ],
                    $payload
                );
            }
        }
        $this->loadNotifications();
        $this->dispatch('rms-notification-updated');
    }

    /**
     * Clears a single notification from the dropdown modal (sets is_dismissed to true).
     *
     * @param int $notificationId The ID of the notification
     */
    public function clearNotification($notificationId)
    {
        $this->dismissNotification($notificationId);
    }

    /**
     * Dismisses a single notification from the dropdown modal (sets is_dismissed to true).
     *
     * @param int $notificationId The ID of the notification
     */
    public function dismissNotification($notificationId)
    {
        $notifTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_notifications') ? 'sys_notifications' : 'notifications';
        $notifDivTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_notification_div') ? 'sys_notification_div' : 'notification_div';

        $exists = DB::table($notifTbl)->where('id', $notificationId)->exists();
        if (!$exists) {
            $this->loadNotifications();
            return;
        }

        $userId = Auth::id();
        $payload = [
            'status' => 'read',
            'processed_on' => now(),
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn($notifDivTbl, 'is_dismissed')) {
            $payload['is_dismissed'] = true;
        }
        if (\Illuminate\Support\Facades\Schema::hasColumn($notifDivTbl, 'read_at_session')) {
            $payload['read_at_session'] = session()->getId();
        }
        DB::table($notifDivTbl)->updateOrInsert(
            [
                'id' => $notificationId,
                'account_rec' => $userId
            ],
            $payload
        );
        $this->loadNotifications();
        $this->dispatch('rms-notification-updated');
    }

    /**
     * Mass dismisses all currently visible notifications in the dropdown modal.
     */
    public function clearAllNotifications()
    {
        $notifTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_notifications') ? 'sys_notifications' : 'notifications';
        $notifDivTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_notification_div') ? 'sys_notification_div' : 'notification_div';

        $userId = Auth::id();
        $hasDismissed = \Illuminate\Support\Facades\Schema::hasColumn($notifDivTbl, 'is_dismissed');
        $hasReadAtSession = \Illuminate\Support\Facades\Schema::hasColumn($notifDivTbl, 'read_at_session');
        foreach ($this->notifications as $item) {
            $exists = DB::table($notifTbl)->where('id', $item->id)->exists();
            if ($exists) {
                $payload = [
                    'status' => 'read',
                    'processed_on' => now(),
                ];
                if ($hasDismissed) {
                    $payload['is_dismissed'] = true;
                }
                if ($hasReadAtSession) {
                    $payload['read_at_session'] = session()->getId();
                }
                DB::table($notifDivTbl)->updateOrInsert(
                    [
                        'id' => $item->id,
                        'account_rec' => $userId
                    ],
                    $payload
                );
            }
        }
        $this->loadNotifications();
        $this->dispatch('rms-notification-updated');
    }

    /**
     * Deletes a notification from user list (sets is_in_user_list to false).
     * 
     * @param int $notificationId The ID of the notification
     */
    public function deleteNotification($notificationId)
    {
        $notifTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_notifications') ? 'sys_notifications' : 'notifications';
        $notifDivTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_notification_div') ? 'sys_notification_div' : 'notification_div';

        $exists = DB::table($notifTbl)->where('id', $notificationId)->exists();
        if (!$exists) {
            $this->loadNotifications();
            return;
        }

        $userId = Auth::id();
        DB::table($notifDivTbl)->updateOrInsert(
            [
                'id' => $notificationId,
                'account_rec' => $userId
            ],
            [
                'is_in_user_list' => false,
                'processed_on' => now()
            ]
        );
        $this->loadNotifications();
        $this->dispatch('rms-notification-updated');
    }

    /**
     * Tab counts for the dropdown. Filtering itself is Alpine/CSS so tab clicks
     * do not remorph the open dropdown (that flicker came from Livewire setTab).
     */
    public function with(): array
    {
        $all = collect($this->notifications);

        $tabCounts = [
            'all' => $all->count(),
            'dcs' => $all->filter(fn ($n) => strcasecmp((string) ($n->subsystem_name ?? ''), 'Document Control System') === 0)->count(),
            'dts' => $all->filter(fn ($n) => strcasecmp((string) ($n->subsystem_name ?? ''), 'Document Tracking System') === 0)->count(),
            'rdp' => $all->filter(fn ($n) => strcasecmp((string) ($n->subsystem_name ?? ''), 'Records Disposition Program') === 0)->count(),
        ];

        return [
            'filteredNotifications' => $all->values(),
            'tabCounts' => $tabCounts,
            'accessibleTabs' => $this->accessibleTabs,
        ];
    }
};
?>

<div
    class="notif-wrapper"
    wire:poll.3s.visible="loadNotifications"
    data-notif-sound-url="{{ asset('sfx/ping-message.mp3') }}"
    data-notif-tone="{{ Auth::user()?->notificationSoundTone() ?? 'ping-default' }}"
    x-data="{
        dropdownOpen: $wire.entangle('showDropdown'),
        popoutEnabled: $wire.entangle('popoutNotificationsEnabled'),
        activeTab: 'all',
        overlayVisible: false,
        overlayData: null,
        overlayTimer: null,
        unseenQueueCount: 0,
        lastSoundAt: 0,
        setNotifTab(tab) {
            this.activeTab = tab || 'all';
        },
        tabSysKey(name) {
            const n = String(name || '').toLowerCase();
            if (n.includes('document control')) return 'dcs';
            if (n.includes('document tracking')) return 'dts';
            if (n.includes('records disposition')) return 'rdp';
            return 'other';
        },
        triggerOverlay(data) {
            // Livewire used to dispatch params as [{...}]; unwrap if needed.
            if (Array.isArray(data)) {
                data = data.length === 1 ? data[0] : (data[0] || null);
            }
            if (!this.popoutEnabled || !data || !data.content) return;
            if (this.overlayVisible) {
                this.unseenQueueCount++;
            } else {
                this.unseenQueueCount = 0;
            }
            this.overlayData = data;
            this.overlayVisible = true;
            this.startOverlayTimer();
            // Play sound with the popout (skip offline catch-up welcome banner).
            if (!data.is_catchup) {
                this.playOverlaySound();
            }
        },
        playOverlaySound() {
            const now = Date.now();
            if (now - this.lastSoundAt < 800) return;
            this.lastSoundAt = now;
            try {
                const tone = $el.getAttribute('data-notif-tone') || 'ping-default';
                if (typeof window.playRMSTonePreview === 'function') {
                    window.playRMSTonePreview('notif', tone);
                    return;
                }
                if (typeof window.playRMSNotificationSound === 'function' && tone === 'ping-default') {
                    window.playRMSNotificationSound();
                    return;
                }
                // Fallback when Messify widget (sound helper) is not on the page.
                if (!window.__rmsNotifFallbackAudio) {
                    const url = $el.getAttribute('data-notif-sound-url') || '';
                    if (!url) return;
                    window.__rmsNotifFallbackAudio = new Audio(url);
                    window.__rmsNotifFallbackAudio.preload = 'auto';
                    window.__rmsNotifFallbackAudio.volume = 0.8;
                }
                window.__rmsNotifFallbackAudio.currentTime = 0;
                window.__rmsNotifFallbackAudio.play().catch(() => {});
            } catch (e) {}
        },
        startOverlayTimer() {
            clearTimeout(this.overlayTimer);
            this.overlayTimer = setTimeout(() => {
                this.closeOverlay();
            }, 10000);
        },
        pauseOverlayTimer() {
            clearTimeout(this.overlayTimer);
        },
        closeOverlay() {
            this.overlayVisible = false;
            this.unseenQueueCount = 0;
            clearTimeout(this.overlayTimer);
        },
        handleOverlayClick() {
            if (!this.overlayData) return;
            if (this.overlayData.is_catchup) {
                this.dropdownOpen = true;
                this.closeOverlay();
                return;
            }
            if (this.overlayData.id) {
                const id = this.overlayData.id;
                this.closeOverlay();
                $wire.handleNotificationClick(id);
            } else if (this.overlayData.redirect_url) {
                const url = this.overlayData.redirect_url;
                this.closeOverlay();
                window.location.href = url;
            } else {
                this.dropdownOpen = true;
                this.closeOverlay();
            }
        }
    }"
    @click.outside="dropdownOpen = false"
    @close-notifications.window="dropdownOpen = false"
    @keydown.escape.window="dropdownOpen = false"
    @rms-popout-setting-changed.window="popoutEnabled = !!($event.detail?.enabled ?? $event.detail)"
    @rms-notification-overlay-show.window="triggerOverlay($event.detail)"
>
    <style>
        .notif-badge {
            position: absolute;
            top: -5px !important;
            right: -6px !important;
            min-width: 18px !important;
            height: 18px !important;
            padding: 0 4px !important;
            background: linear-gradient(135deg, #ef4444 0%, #dc2626 100%) !important;
            color: #ffffff !important;
            font-family: 'Inter', system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif !important;
            font-size: 10px !important;
            font-weight: 700 !important;
            line-height: 14px !important;
            text-align: center !important;
            border-radius: 9999px !important;
            border: 2px solid #003699 !important;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.35) !important;
            display: inline-flex;
            align-items: center !important;
            justify-content: center !important;
            box-sizing: border-box !important;
            pointer-events: none !important;
            z-index: 5 !important;
        }
        .notif-badge[style*="display: none"],
        .notif-badge[style*="display:none"],
        .notif-badge:empty {
            display: none !important;
        }
    </style>

    <!-- Bell Button -->
    <button
        class="notif-bell-btn"
        @click="
            dropdownOpen = !dropdownOpen;
            if (dropdownOpen) {
                $wire.loadNotifications();
                window.dispatchEvent(new CustomEvent('close-urgent-notices'));
                window.closeActionsDropdown ? window.closeActionsDropdown() : (typeof closeActionsDropdown !== 'undefined' ? closeActionsDropdown() : null);
            }
        "
        type="button"
        aria-label="Toggle notifications menu"
    >
        <svg class="notif-bell-svg" viewBox="0 0 24 24" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
            <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
        </svg>
        <span
            id="header-notif-badge"
            class="notif-badge"
            data-system-unread="{{ (int) $unreadCount }}"
            @if($unreadCount < 1) style="display: none !important;" @endif
        >{{ $unreadCount > 99 ? '99+' : ($unreadCount > 0 ? $unreadCount : '') }}</span>
    </button>

    <!-- Dropdown Menu -->
    <div class="notif-dropdown" x-show="dropdownOpen" x-transition.opacity.scale x-cloak>
        <div class="notif-dropdown-header">
            <h3>Notifications</h3>
            <div class="notif-header-actions">
                @if ($unreadCount >= 2)
                    <button class="notif-mark-all-btn" wire:click="markAllAsRead" type="button">
                        Mark all as read
                    </button>
                @endif
                @if (count($notifications) > 0)
                    <button class="notif-clear-all-btn" wire:click="clearAllNotifications" type="button">
                        Clear all notification
                    </button>
                @endif
            </div>
        </div>

        @if(count($accessibleTabs) > 1)
        <div class="notif-subsystem-tabs" role="tablist" aria-label="Filter by subsystem">
            <button type="button" role="tab" class="notif-subsystem-tab" :class="{ 'is-active': activeTab === 'all' }" @click="setNotifTab('all')" :aria-selected="activeTab === 'all' ? 'true' : 'false'">
                All @if(($tabCounts['all'] ?? 0) > 0)<span>{{ $tabCounts['all'] }}</span>@endif
            </button>
            @if(in_array('dcs', $accessibleTabs, true))
            <button type="button" role="tab" class="notif-subsystem-tab" :class="{ 'is-active': activeTab === 'dcs' }" @click="setNotifTab('dcs')" :aria-selected="activeTab === 'dcs' ? 'true' : 'false'">
                DCS @if(($tabCounts['dcs'] ?? 0) > 0)<span>{{ $tabCounts['dcs'] }}</span>@endif
            </button>
            @endif
            @if(in_array('dts', $accessibleTabs, true))
            <button type="button" role="tab" class="notif-subsystem-tab" :class="{ 'is-active': activeTab === 'dts' }" @click="setNotifTab('dts')" :aria-selected="activeTab === 'dts' ? 'true' : 'false'">
                DTS @if(($tabCounts['dts'] ?? 0) > 0)<span>{{ $tabCounts['dts'] }}</span>@endif
            </button>
            @endif
            @if(in_array('rdp', $accessibleTabs, true))
            <button type="button" role="tab" class="notif-subsystem-tab" :class="{ 'is-active': activeTab === 'rdp' }" @click="setNotifTab('rdp')" :aria-selected="activeTab === 'rdp' ? 'true' : 'false'">
                RDP @if(($tabCounts['rdp'] ?? 0) > 0)<span>{{ $tabCounts['rdp'] }}</span>@endif
            </button>
            @endif
        </div>
        @endif

        <div class="notif-dropdown-body" :data-active-tab="activeTab">
            @forelse ($filteredNotifications as $notification)
                @php
                    $sysName = (string) ($notification->subsystem_name ?? '');
                    $sysKey = match (true) {
                        str_contains(mb_strtolower($sysName), 'document control') => 'dcs',
                        str_contains(mb_strtolower($sysName), 'document tracking') => 'dts',
                        str_contains(mb_strtolower($sysName), 'records disposition') => 'rdp',
                        default => 'other',
                    };
                @endphp
                <div class="notif-item" data-sys="{{ $sysKey }}" wire:key="notif-{{ $notification->id }}">
                    <!-- Status dot indicator -->
                    @if ($notification->status === 'unread')
                        <div class="notif-unread-dot" title="Unread"></div>
                    @else
                        <div class="notif-read-placeholder"></div>
                    @endif

                    <!-- Content -->
                    <div class="notif-content-wrapper" wire:click="handleNotificationClick({{ $notification->id }})" style="cursor: pointer; flex-grow: 1;">
                        <p class="notif-message">{{ $notification->content }}</p>
                        <span class="notif-time">{{ \Carbon\Carbon::parse($notification->created_at)->diffForHumans() }}</span>
                    </div>

                    <!-- Item Actions Menu -->
                    <div class="notif-menu-wrapper" x-data="{ menuOpen: false }" @click.outside="menuOpen = false">
                        <button class="notif-actions-btn" @click.stop="menuOpen = !menuOpen" type="button" aria-label="Notification actions">
                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <circle cx="12" cy="12" r="1"></circle>
                                <circle cx="19" cy="12" r="1"></circle>
                                <circle cx="5" cy="12" r="1"></circle>
                            </svg>
                        </button>
                        <div class="notif-actions-menu" x-show="menuOpen" x-transition x-cloak>
                            @if ($notification->status === 'unread')
                                <button class="notif-action-item" wire:click="markAsRead({{ $notification->id }}); menuOpen = false" type="button">
                                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink: 0;"><polyline points="20 6 9 17 4 12"></polyline></svg>
                                    <span>Mark as Read</span>
                                </button>
                            @endif
                            <button class="notif-action-item delete" wire:click="clearNotification({{ $notification->id }}); menuOpen = false" type="button">
                                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" style="flex-shrink: 0;"><path d="M18 6L6 18M6 6l12 12"></path></svg>
                                <span>Clear</span>
                            </button>
                        </div>
                    </div>
                </div>
            @empty
                <div class="notif-empty-state notif-empty-all">
                    <svg class="notif-empty-icon" style="margin: 0 auto 12px auto; display: block;" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                        <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                    </svg>
                    <p>No notification currently at this session..</p>
                </div>
            @endforelse
            <div class="notif-empty-state notif-empty-filtered" x-cloak>
                <svg class="notif-empty-icon" style="margin: 0 auto 12px auto; display: block;" width="32" height="32" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path>
                    <path d="M13.73 21a2 2 0 0 1-3.46 0"></path>
                </svg>
                <p>No <span x-text="String(activeTab || '').toUpperCase()"></span> notifications right now.</p>
            </div>
        </div>
    </div>

    <!-- Bottom Popout Notification Overlay & Dual-Slot Side Stack -->
    <div id="rms-side-alert-stack" class="rms-side-alert-stack">
        <div
            id="rms-side-notif-container"
            class="notif-overlay-container"
            x-show="overlayVisible"
            x-transition:enter="notif-overlay-transition-enter"
            x-transition:enter-start="notif-overlay-transition-enter-start"
            x-transition:enter-end="notif-overlay-transition-enter-end"
            x-transition:leave="notif-overlay-transition-leave"
            x-transition:leave-start="notif-overlay-transition-leave-start"
            x-transition:leave-end="notif-overlay-transition-leave-end"
            @mouseenter="pauseOverlayTimer(); if (window.rmsPromoteSideCard) window.rmsPromoteSideCard('notif');"
            @mouseleave="startOverlayTimer()"
            @click="if (window.rmsPromoteSideCard) window.rmsPromoteSideCard('notif');"
            x-cloak
            style="order: 2;"
        >
            <div
                class="notif-overlay-card"
                @click="handleOverlayClick()"
                role="button"
                tabindex="0"
            >
                <div class="notif-overlay-header">
                    <div class="notif-overlay-badge-wrap">
                        <span class="notif-overlay-dot"></span>
                        <span class="notif-overlay-subsystem" x-text="overlayData ? overlayData.subsystem_name : 'RMS Notification'"></span>
                        <template x-if="unseenQueueCount > 0">
                            <span
                                class="notif-overlay-more-badge"
                                @click.stop="dropdownOpen = true; closeOverlay()"
                                title="Multiple new notifications arrived! Click to view all in notification bell"
                            >
                                +<span x-text="unseenQueueCount"></span> more
                            </span>
                        </template>
                    </div>
                    <button
                        type="button"
                        class="notif-overlay-close-btn"
                        @click.stop="closeOverlay()"
                        aria-label="Close notification"
                        title="Close"
                    >
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                            <line x1="18" y1="6" x2="6" y2="18"></line>
                            <line x1="6" y1="6" x2="18" y2="18"></line>
                        </svg>
                    </button>
                </div>

                <div class="notif-overlay-body">
                    <p class="notif-overlay-message" x-text="overlayData ? overlayData.content : ''"></p>
                    <div class="notif-overlay-footer">
                        <span class="notif-overlay-time" x-text="overlayData ? overlayData.time : 'Just now'"></span>
                        <span class="notif-overlay-action-hint">
                            <span>Click to view</span>
                            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                <line x1="5" y1="12" x2="19" y2="12"></line>
                                <polyline points="12 5 19 12 12 19"></polyline>
                            </svg>
                        </span>
                    </div>
                </div>

                <div class="notif-overlay-progress-bar"></div>
            </div>
        </div>
    </div>
</div>
