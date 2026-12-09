<?php
/**
 * Profile Manager - Preferences & Settings Volt Component
 * 
 * This component provides an interface for users to manage their personal
 * preferences, communication settings, and future user customizations.
 */

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Illuminate\Support\Facades\Auth;
use App\Models\PersonalSetting;

new #[Layout('layouts.profile')] #[Title('Profile Manager - Preferences & Settings')] class extends Component {
    /** @var bool Personal preference for auto-opening Messify widget upon login */
    public bool $autoOpenChat = true;

    /** @var bool Personal preference for notification sound alerts (SFX) */
    public bool $notificationSoundAlert = true;

    /** @var bool Personal preference for urgent/notice sound alerts */
    public bool $urgentSoundAlert = true;

    /** @var string Sound tone choice for regular notifications */
    public string $notificationSoundTone = 'ping-default';

    /** @var string Sound tone choice for urgent action notices */
    public string $urgentSoundTone = 'urgent-alarm';

    /** @var bool Personal preference for popout overlay notifications */
    public bool $enablePopoutNotifications = true;

    /** @var bool Personal preference for DTS and RDP top navigation tabs */
    public bool $enableTopTabs = true;

    /** @var bool Personal preference for responsive desktop viewport auto-scaling */
    public bool $uiResponsiveScaling = true;

    /** @var bool Whether responsive viewport auto-scaling is enabled system-wide by admin */
    public bool $systemUiScalingEnabled = true;

    /** @var array<string, bool> Map of preference features administratively disabled system-wide */
    public array $disabledFeatures = [];

    /** @var bool Whether Dark Mode is administratively disabled system-wide */
    public bool $darkModeDisabled = false;

    /** @var bool Whether Light Mode is administratively disabled system-wide */
    public bool $lightModeDisabled = false;

    /** @var bool Personal preference for Sites (Form Section Guides) */
    public bool $showSiteGuides = true;

    /** @var string Personal theme preference ('light' or 'dark') */
    public string $theme = 'light';

    /** @var string|null Personal preference for closing modal keyboard shortcut */
    public ?string $modalCloseKey = 'Escape';

    /** @var string|null Personal preference for sidebar navigation toggle shortcut */
    public ?string $sidebarToggleKey = null;

    /** @var string|null Personal preference for actions menu toggle shortcut */
    public ?string $actionToggleKey = null;

    /** @var string|null Personal preference for notification center toggle shortcut */
    public ?string $notificationToggleKey = null;

    /** @var string|null Personal preference for messify widget toggle shortcut */
    public ?string $messifyToggleKey = null;

    /** @var string|null Feedback notification message */
    public ?string $feedbackMessage = null;

    /** @var bool Personal preference for universal edge follow scroll */
    public bool $followScrollEnabled = false;

    /** @var bool Personal preference for horizontal (side) edge follow scroll */
    public bool $followScrollSide = true;

    /** @var bool Personal preference for vertical (up/down) edge follow scroll */
    public bool $followScrollVertical = false;

    public ?int $currentRoleId = null;
    public array $currentPermissions = [];

    /**
     * Component Mount hook - populates user preferences.
     */
    public function mount(): void
    {
        $this->refreshSettings();
        $this->checkRoleUpdate();
    }

    /**
     * Refreshes settings data.
     * @return void
     */
    public function refreshSettings(): void
    {
        $user = Auth::user();
        if ($user) {
            $user = $user->fresh();
            $this->autoOpenChat = $user->autoOpenChat();
            $this->notificationSoundAlert = $user->notificationSoundAlert();
            $this->urgentSoundAlert = $user->urgentSoundAlert();
            $this->notificationSoundTone = $user->notificationSoundTone();
            $this->urgentSoundTone = $user->urgentSoundTone();
            $this->enablePopoutNotifications = $user->popoutNotifications();
            $this->enableTopTabs = $user->enableTopTabs();
            $this->uiResponsiveScaling = $user->uiResponsiveScaling();
            $this->disabledFeatures = \App\Helpers\UserPreferenceDefaultHelper::disabledFeatureMap();
            $this->darkModeDisabled = \App\Helpers\UserPreferenceDefaultHelper::isDarkModeDisabled();
            $this->lightModeDisabled = \App\Helpers\UserPreferenceDefaultHelper::isLightModeDisabled();
            $this->systemUiScalingEnabled = \App\Helpers\UiScalingHelper::isEnabled() && !($this->disabledFeatures['ui_responsive_scaling'] ?? false);
            $this->showSiteGuides = $user->showSiteGuides();
            $this->theme = $user->theme();
            $this->modalCloseKey = $user->modalCloseKey();
            $this->sidebarToggleKey = $user->sidebarToggleKey();
            $this->actionToggleKey = $user->actionToggleKey();
            $this->notificationToggleKey = $user->notificationToggleKey();
            $this->messifyToggleKey = $user->messifyToggleKey();
            $this->followScrollEnabled = $user->followScrollEnabled();
            $this->followScrollSide = $user->followScrollSide();
            $this->followScrollVertical = $user->followScrollVertical();
        }
    }

    /**
     * Toggles the auto open chat setting or state.
     * @return void
     */
    public function toggleAutoOpenChat(): void
    {
        if (\App\Helpers\UserPreferenceDefaultHelper::isFeatureDisabled('auto_open_chat')) {
            $this->disabledFeatures['auto_open_chat'] = true;
            $this->autoOpenChat = false;
            $this->feedbackMessage = 'This feature is currently disabled system-wide by the administrator.';
            return;
        }
        $user = Auth::user();
        if ($user) {
            $setting = PersonalSetting::firstOrCreate(
                ['user' => $user->id],
                ['auto_open_chat' => true, 'notification_sound_alert' => true, 'enable_top_tabs' => true, 'theme' => 'light', 'modal_close_key' => 'Escape']
            );
            $setting->auto_open_chat = !$setting->auto_open_chat;
            $setting->save();
            $this->autoOpenChat = (bool) $setting->auto_open_chat;
            $this->feedbackMessage = 'Preference updated: Messify auto-open ' . ($this->autoOpenChat ? 'enabled' : 'disabled') . '.';
            $this->dispatch('rms-settings-changed', type: 'profile_preference', message: 'Messify auto-open preference updated.');
        }
    }

    /**
     * Toggles the notification sound alert setting or state.
     * @return void
     */
    public function toggleNotificationSoundAlert(): void
    {
        if (\App\Helpers\UserPreferenceDefaultHelper::isFeatureDisabled('notification_sound_alert')) {
            $this->disabledFeatures['notification_sound_alert'] = true;
            $this->notificationSoundAlert = false;
            $this->feedbackMessage = 'This feature is currently disabled system-wide by the administrator.';
            return;
        }
        $user = Auth::user();
        if ($user) {
            $setting = PersonalSetting::firstOrCreate(
                ['user' => $user->id],
                ['auto_open_chat' => true, 'notification_sound_alert' => true, 'enable_popout_notifications' => true, 'enable_top_tabs' => true, 'theme' => 'light', 'modal_close_key' => 'Escape']
            );
            $setting->notification_sound_alert = !((bool)($setting->notification_sound_alert ?? true));
            $setting->save();
            $this->notificationSoundAlert = (bool) $setting->notification_sound_alert;
            $this->feedbackMessage = 'Preference updated: Notification sound alerts ' . ($this->notificationSoundAlert ? 'enabled' : 'disabled') . '.';
            $this->dispatch('rms-sound-setting-changed', enabled: $this->notificationSoundAlert);
            $this->dispatch('rms-settings-changed', type: 'profile_preference', message: 'Notification sound alerts preference updated.');
        }
    }

    /**
     * Toggles the urgent notice sound alert setting.
     * @return void
     */
    public function toggleUrgentSoundAlert(): void
    {
        if (\App\Helpers\UserPreferenceDefaultHelper::isFeatureDisabled('urgent_sound_alert')) {
            $this->disabledFeatures['urgent_sound_alert'] = true;
            $this->urgentSoundAlert = false;
            $this->feedbackMessage = 'This feature is currently disabled system-wide by the administrator.';
            return;
        }
        $user = Auth::user();
        if ($user) {
            $setting = PersonalSetting::firstOrCreate(
                ['user' => $user->id],
                ['auto_open_chat' => true, 'notification_sound_alert' => true, 'urgent_sound_alert' => true, 'enable_popout_notifications' => true, 'enable_top_tabs' => true, 'theme' => 'light', 'modal_close_key' => 'Escape']
            );
            $setting->urgent_sound_alert = !((bool)($setting->urgent_sound_alert ?? true));
            $setting->save();
            $this->urgentSoundAlert = (bool) $setting->urgent_sound_alert;
            $this->feedbackMessage = 'Preference updated: Urgent notice sound alerts ' . ($this->urgentSoundAlert ? 'enabled' : 'disabled') . '.';
            $this->dispatch('rms-urgent-sound-setting-changed', enabled: $this->urgentSoundAlert);
            $this->dispatch('rms-settings-changed', type: 'profile_preference', message: 'Urgent notice sound alerts preference updated.');
        }
    }

    /**
     * Updates the regular notification sound tone effect.
     * @param string $tone
     * @return void
     */
    public function setNotificationSoundTone(string $tone): void
    {
        $user = Auth::user();
        if ($user) {
            $valid = ['ping-default', 'chime-soft', 'bell-ding', 'bubble-pop'];
            if (!in_array($tone, $valid, true)) {
                $tone = 'ping-default';
            }
            $setting = PersonalSetting::firstOrCreate(
                ['user' => $user->id],
                ['auto_open_chat' => true, 'notification_sound_alert' => true, 'urgent_sound_alert' => true, 'enable_popout_notifications' => true, 'enable_top_tabs' => true, 'theme' => 'light', 'modal_close_key' => 'Escape']
            );
            $setting->notification_sound_tone = $tone;
            $setting->save();
            $this->notificationSoundTone = $tone;
            $this->feedbackMessage = 'Preference updated: Standard notification sound tone updated.';
            $this->dispatch('rms-notif-tone-changed', tone: $tone);
        }
    }

    /**
     * Updates the Notice/Urgent sound effect tone.
     * @param string $tone
     * @return void
     */
    public function setUrgentSoundTone(string $tone): void
    {
        $user = Auth::user();
        if ($user) {
            $valid = ['urgent-alarm', 'warning-beep', 'radar-pulse', 'siren-alert'];
            if (!in_array($tone, $valid, true)) {
                $tone = 'urgent-alarm';
            }
            $setting = PersonalSetting::firstOrCreate(
                ['user' => $user->id],
                ['auto_open_chat' => true, 'notification_sound_alert' => true, 'urgent_sound_alert' => true, 'enable_popout_notifications' => true, 'enable_top_tabs' => true, 'theme' => 'light', 'modal_close_key' => 'Escape']
            );
            $setting->urgent_sound_tone = $tone;
            $setting->save();
            $this->urgentSoundTone = $tone;
            $this->feedbackMessage = 'Preference updated: Notice/Urgent sound effect tone updated.';
            $this->dispatch('rms-urgent-tone-changed', tone: $tone);
        }
    }

    /**
     * Toggles the enable popout notifications setting or state.
     * @return void
     */
    public function toggleEnablePopoutNotifications(): void
    {
        if (\App\Helpers\UserPreferenceDefaultHelper::isFeatureDisabled('enable_popout_notifications')) {
            $this->disabledFeatures['enable_popout_notifications'] = true;
            $this->enablePopoutNotifications = false;
            $this->feedbackMessage = 'This feature is currently disabled system-wide by the administrator.';
            return;
        }
        $user = Auth::user();
        if ($user) {
            $setting = PersonalSetting::firstOrCreate(
                ['user' => $user->id],
                ['auto_open_chat' => true, 'notification_sound_alert' => true, 'enable_popout_notifications' => true, 'enable_top_tabs' => true, 'theme' => 'light', 'modal_close_key' => 'Escape']
            );
            $setting->enable_popout_notifications = !((bool)($setting->enable_popout_notifications ?? true));
            $setting->save();
            $this->enablePopoutNotifications = (bool) $setting->enable_popout_notifications;
            $this->feedbackMessage = 'Preference updated: Popout notification alerts ' . ($this->enablePopoutNotifications ? 'enabled' : 'disabled') . '.';
            $this->dispatch('rms-popout-setting-changed', enabled: $this->enablePopoutNotifications);
            $this->dispatch('rms-settings-changed', type: 'profile_preference', message: 'Popout notification alerts preference updated.');
        }
    }

    /**
     * Toggles the enable top tabs setting or state.
     * @return void
     */
    public function toggleEnableTopTabs(): void
    {
        if (\App\Helpers\UserPreferenceDefaultHelper::isFeatureDisabled('enable_top_tabs')) {
            $this->disabledFeatures['enable_top_tabs'] = true;
            $this->enableTopTabs = false;
            $this->feedbackMessage = 'This feature is currently disabled system-wide by the administrator.';
            return;
        }
        $user = Auth::user();
        if ($user) {
            $setting = PersonalSetting::firstOrCreate(
                ['user' => $user->id],
                ['auto_open_chat' => true, 'notification_sound_alert' => true, 'enable_top_tabs' => true, 'theme' => 'light', 'modal_close_key' => 'Escape']
            );
            $setting->enable_top_tabs = !((bool)($setting->enable_top_tabs ?? true));
            $setting->save();
            $this->enableTopTabs = (bool) $setting->enable_top_tabs;
            $this->feedbackMessage = 'Preference updated: Top Navigation Tabs ' . ($this->enableTopTabs ? 'enabled' : 'disabled') . '.';
            $this->dispatch('rms-settings-changed', type: 'profile_preference', message: 'Admin, DTS, RDP & DCS Top Navigation Tabs preference updated.');
        }
    }

    /**
     * Toggles personal responsive desktop viewport auto-scaling preference.
     * @return void
     */
    public function toggleUiResponsiveScaling(): void
    {
        if (!\App\Helpers\UiScalingHelper::isEnabled() || \App\Helpers\UserPreferenceDefaultHelper::isFeatureDisabled('ui_responsive_scaling')) {
            $this->disabledFeatures['ui_responsive_scaling'] = true;
            $this->systemUiScalingEnabled = false;
            $this->uiResponsiveScaling = false;
            $this->feedbackMessage = 'Responsive Viewport Auto-Scaling is currently disabled system-wide by the administrator.';
            return;
        }
        $user = Auth::user();
        if ($user) {
            $setting = PersonalSetting::firstOrCreate(
                ['user' => $user->id],
                ['auto_open_chat' => true, 'notification_sound_alert' => true, 'enable_top_tabs' => true, 'ui_responsive_scaling' => true, 'theme' => 'light', 'modal_close_key' => 'Escape']
            );
            $setting->ui_responsive_scaling = !((bool)($setting->ui_responsive_scaling ?? true));
            $setting->save();
            $this->uiResponsiveScaling = (bool) $setting->ui_responsive_scaling;
            $this->systemUiScalingEnabled = \App\Helpers\UiScalingHelper::isEnabled();
            $effective = ($this->systemUiScalingEnabled && $this->uiResponsiveScaling) ? 'true' : 'false';
            $this->feedbackMessage = 'Preference updated: Responsive Viewport Auto-Scaling ' . ($this->uiResponsiveScaling ? 'enabled' : 'disabled') . '.';
            $this->js("window.dispatchEvent(new CustomEvent('rms-viewport-scale-toggled', { detail: { enabled: {$effective} } }));");
            $this->dispatch('rms-settings-changed', type: 'profile_preference', message: 'Responsive viewport auto-scaling preference updated.');
        }
    }

    /**
     * Toggles personal Sites (Form Section Guides) preference.
     */
    public function toggleSiteGuides(): void
    {
        if (\App\Helpers\UserPreferenceDefaultHelper::isFeatureDisabled('show_site_guides')) {
            $this->disabledFeatures['show_site_guides'] = true;
            $this->showSiteGuides = false;
            $this->feedbackMessage = 'This feature is currently disabled system-wide by the administrator.';
            return;
        }
        $user = Auth::user();
        if ($user) {
            $setting = PersonalSetting::firstOrCreate(
                ['user' => $user->id],
                ['auto_open_chat' => true, 'notification_sound_alert' => true, 'enable_top_tabs' => true, 'ui_responsive_scaling' => true, 'theme' => 'light', 'modal_close_key' => 'Escape']
            );
            $current = $setting->show_site_guides !== null
                ? (bool) $setting->show_site_guides
                : \App\Helpers\SiteGuideHelper::isDefaultEnabled();
            $setting->show_site_guides = ! $current;
            $setting->save();
            $this->showSiteGuides = (bool) $setting->show_site_guides;
            $this->feedbackMessage = 'Preference updated: Sites (Form Section Guides) ' . ($this->showSiteGuides ? 'enabled' : 'disabled') . '.';
            $this->dispatch('rms-settings-changed', type: 'profile_preference', message: 'Sites (Form Section Guides) preference updated.');
        }
    }

    /**
     * Sets the active theme.
     *
     * @param string $theme
     *
     * @return void
     */
    public function setTheme(string $theme): void
    {
        $theme = in_array($theme, ['light', 'dark']) ? $theme : 'light';
        $this->darkModeDisabled = \App\Helpers\UserPreferenceDefaultHelper::isDarkModeDisabled();
        $this->lightModeDisabled = \App\Helpers\UserPreferenceDefaultHelper::isLightModeDisabled();

        if ($theme === 'dark' && $this->darkModeDisabled) {
            $this->theme = 'light';
            $this->feedbackMessage = 'Dark Mode is currently disabled system-wide by the administrator.';
            $this->js("document.documentElement.setAttribute('data-theme', 'light');");
            return;
        }
        if ($theme === 'light' && $this->lightModeDisabled) {
            $this->theme = 'dark';
            $this->feedbackMessage = 'Light Mode is currently disabled system-wide by the administrator.';
            $this->js("document.documentElement.setAttribute('data-theme', 'dark');");
            return;
        }

        $user = Auth::user();
        if ($user) {
            $setting = PersonalSetting::firstOrCreate(
                ['user' => $user->id],
                ['auto_open_chat' => true, 'notification_sound_alert' => true, 'enable_top_tabs' => true, 'theme' => 'light', 'modal_close_key' => 'Escape']
            );
            $setting->theme = $theme;
            $setting->save();
            $this->theme = $theme;
            $this->feedbackMessage = 'Theme preference updated to ' . ucfirst($theme) . ' Mode.';
            $this->js("localStorage.setItem('rms-theme', '{$theme}'); document.documentElement.setAttribute('data-theme', '{$theme}'); document.cookie = 'rms_theme={$theme}; path=/; max-age=31536000; SameSite=Lax'; document.cookie = 'dark_mode=" . ($theme === 'dark' ? 'enabled' : 'disabled') . "; path=/; max-age=31536000; SameSite=Lax';");
            $this->dispatch('rms-settings-changed', type: 'theme_change', message: 'Theme updated to ' . ucfirst($theme) . ' Mode.');
        }
    }

    /**
     * Toggles the follow scroll setting or state.
     * @return void
     */
    public function toggleFollowScroll(): void
    {
        if (\App\Helpers\UserPreferenceDefaultHelper::isFeatureDisabled('follow_scroll_enabled')) {
            $this->disabledFeatures['follow_scroll_enabled'] = true;
            $this->followScrollEnabled = false;
            $this->feedbackMessage = 'This feature is currently disabled system-wide by the administrator.';
            return;
        }
        $user = Auth::user();
        if ($user) {
            $setting = PersonalSetting::firstOrCreate(
                ['user' => $user->id],
                ['auto_open_chat' => true, 'notification_sound_alert' => true, 'enable_top_tabs' => true, 'theme' => 'light', 'modal_close_key' => 'Escape']
            );
            $setting->follow_scroll_enabled = !((bool)($setting->follow_scroll_enabled ?? false));
            $setting->save();
            $this->followScrollEnabled = (bool) $setting->follow_scroll_enabled;
            $val = $this->followScrollEnabled ? 'true' : 'false';
            $this->feedbackMessage = 'Preference updated: Follow Scroll ' . ($this->followScrollEnabled ? 'enabled' : 'disabled') . '.';
            $this->js("localStorage.setItem('rms-follow-scroll-enabled', '{$val}'); window.RMS_FOLLOW_SCROLL_ENABLED = {$val}; window.dispatchEvent(new CustomEvent('rms-follow-scroll-changed', { detail: { enabled: {$val} } }));");
            $this->dispatch('rms-settings-changed', type: 'profile_preference', message: 'Follow Scroll preference updated.');
        }
    }

    /**
     * Toggles the follow scroll side setting or state.
     * @return void
     */
    public function toggleFollowScrollSide(): void
    {
        $user = Auth::user();
        if ($user) {
            $setting = PersonalSetting::firstOrCreate(
                ['user' => $user->id],
                ['auto_open_chat' => true, 'notification_sound_alert' => true, 'enable_top_tabs' => true, 'theme' => 'light', 'modal_close_key' => 'Escape']
            );
            $setting->follow_scroll_side = !((bool)($setting->follow_scroll_side ?? true));
            $setting->save();
            $this->followScrollSide = (bool) $setting->follow_scroll_side;
            $val = $this->followScrollSide ? 'true' : 'false';
            $this->feedbackMessage = 'Preference updated: Side Follow Scroll ' . ($this->followScrollSide ? 'enabled' : 'disabled') . '.';
            $this->js("localStorage.setItem('rms-follow-scroll-side', '{$val}'); window.RMS_FOLLOW_SCROLL_SIDE = {$val}; window.dispatchEvent(new CustomEvent('rms-follow-scroll-changed', { detail: { side: {$val} } }));");
            $this->dispatch('rms-settings-changed', type: 'profile_preference', message: 'Side Follow Scroll preference updated.');
        }
    }

    /**
     * Toggles the follow scroll vertical setting or state.
     * @return void
     */
    public function toggleFollowScrollVertical(): void
    {
        $user = Auth::user();
        if ($user) {
            $setting = PersonalSetting::firstOrCreate(
                ['user' => $user->id],
                ['auto_open_chat' => true, 'notification_sound_alert' => true, 'enable_top_tabs' => true, 'theme' => 'light', 'modal_close_key' => 'Escape']
            );
            $setting->follow_scroll_vertical = !((bool)($setting->follow_scroll_vertical ?? false));
            $setting->save();
            $this->followScrollVertical = (bool) $setting->follow_scroll_vertical;
            $val = $this->followScrollVertical ? 'true' : 'false';
            $this->feedbackMessage = 'Preference updated: Up/Down Follow Scroll ' . ($this->followScrollVertical ? 'enabled' : 'disabled') . '.';
            $this->js("localStorage.setItem('rms-follow-scroll-vertical', '{$val}'); window.RMS_FOLLOW_SCROLL_VERTICAL = {$val}; window.dispatchEvent(new CustomEvent('rms-follow-scroll-changed', { detail: { vertical: {$val} } }));");
            $this->dispatch('rms-settings-changed', type: 'profile_preference', message: 'Up/Down Follow Scroll preference updated.');
        }
    }

    /**
     * Assigns key setting.
     *
     * @param string $targetField
     * @param ?string $key
     * @param string $targetLabel
     *
     * @return void
     */
    private function assignKeySetting(string $targetField, ?string $key, string $targetLabel): void
    {
        $key = trim((string)$key);
        if (empty($key) || strtolower($key) === 'none') {
            $key = null;
        } elseif (strlen($key) > 50) {
            $key = substr($key, 0, 50);
        }

        $user = Auth::user();
        if (!$user) return;

        $setting = PersonalSetting::firstOrCreate(
            ['user' => $user->id],
            [
                'auto_open_chat' => true, 
                'notification_sound_alert' => true, 
                'enable_top_tabs' => true, 
                'theme' => 'light', 
                'modal_close_key' => 'Escape', 
                'sidebar_toggle_key' => null,
                'action_toggle_key' => null,
                'notification_toggle_key' => null,
                'messify_toggle_key' => null,
            ]
        );

        $conflictNames = [];
        $keyMap = [
            'modal_close_key' => ['prop' => 'modalCloseKey', 'name' => 'Modal Close', 'storage' => 'rms-modal-close-key', 'event' => 'rms-modal-key-changed', 'window' => 'RMS_MODAL_CLOSE_KEY'],
            'sidebar_toggle_key' => ['prop' => 'sidebarToggleKey', 'name' => 'Sidebar Navigation', 'storage' => 'rms-sidebar-toggle-key', 'event' => 'rms-sidebar-key-changed', 'window' => 'RMS_SIDEBAR_TOGGLE_KEY'],
            'action_toggle_key' => ['prop' => 'actionToggleKey', 'name' => 'Actions Menu', 'storage' => 'rms-action-toggle-key', 'event' => 'rms-action-key-changed', 'window' => 'RMS_ACTION_TOGGLE_KEY'],
            'notification_toggle_key' => ['prop' => 'notificationToggleKey', 'name' => 'Notification Center', 'storage' => 'rms-notif-toggle-key', 'event' => 'rms-notif-key-changed', 'window' => 'RMS_NOTIF_TOGGLE_KEY'],
            'messify_toggle_key' => ['prop' => 'messifyToggleKey', 'name' => 'Messify Widget', 'storage' => 'rms-messify-toggle-key', 'event' => 'rms-messify-key-changed', 'window' => 'RMS_MESSIFY_TOGGLE_KEY'],
        ];

        if ($key !== null) {
            foreach ($keyMap as $field => $meta) {
                if ($field !== $targetField) {
                    $prop = $meta['prop'];
                    if (!empty($this->{$prop}) && strcasecmp($this->{$prop}, $key) === 0) {
                        $setting->{$field} = null;
                        $this->{$prop} = null;
                        $conflictNames[] = $meta['name'];
                        $this->js("localStorage.setItem('{$meta['storage']}', 'none'); window.{$meta['window']} = ''; window.dispatchEvent(new CustomEvent('{$meta['event']}', { detail: 'none' }));");
                    }
                }
            }
        }

        $setting->{$targetField} = $key;
        $setting->save();
        $targetProp = $keyMap[$targetField]['prop'];
        $this->{$targetProp} = $key;

        $targetMeta = $keyMap[$targetField];
        $displayKey = $key ? ($key === 'Escape' ? 'Esc' : $key) : 'None (Disabled)';
        if (!empty($conflictNames)) {
            $unassignedList = implode(', ', $conflictNames);
            $this->feedbackMessage = "Assigned '{$displayKey}' to {$targetLabel} (unassigned from {$unassignedList} to avoid duplicate key).";
        } else {
            $this->feedbackMessage = "Preference updated: {$targetLabel} set to {$displayKey}.";
        }

        $jsKey = $key ? $key : 'none';
        $this->js("localStorage.setItem('{$targetMeta['storage']}', '{$jsKey}'); window.{$targetMeta['window']} = '{$key}'; window.dispatchEvent(new CustomEvent('{$targetMeta['event']}', { detail: '{$jsKey}' }));");
        $this->dispatch('rms-settings-changed', type: 'profile_preference', message: "{$targetLabel} updated.");
    }

    /**
     * Sets the active modal close key.
     *
     * @param ?string $key
     *
     * @return void
     */
    public function setModalCloseKey(?string $key): void
    {
        $this->assignKeySetting('modal_close_key', $key, 'Modal Close Shortcut');
    }

    /**
     * Resets modal close key and clears active selections.
     * @return void
     */
    public function resetModalCloseKey(): void
    {
        $this->setModalCloseKey('Escape');
    }

    /**
     * Resets modal close key and clears active selections.
     * @return void
     */
    public function clearModalCloseKey(): void
    {
        $this->setModalCloseKey(null);
    }

    /**
     * Sets the active sidebar toggle key.
     *
     * @param ?string $key
     *
     * @return void
     */
    public function setSidebarToggleKey(?string $key): void
    {
        $this->assignKeySetting('sidebar_toggle_key', $key, 'Sidebar Navigation Panel Toggle');
    }

    /**
     * Resets sidebar toggle key and clears active selections.
     * @return void
     */
    public function resetSidebarToggleKey(): void
    {
        $this->setSidebarToggleKey(null);
    }

    /**
     * Sets the active action toggle key.
     *
     * @param ?string $key
     *
     * @return void
     */
    public function setActionToggleKey(?string $key): void
    {
        $this->assignKeySetting('action_toggle_key', $key, 'Actions Menu Toggle');
    }

    /**
     * Resets action toggle key and clears active selections.
     * @return void
     */
    public function resetActionToggleKey(): void
    {
        $this->setActionToggleKey(null);
    }

    /**
     * Sets the active notification toggle key.
     *
     * @param ?string $key
     *
     * @return void
     */
    public function setNotificationToggleKey(?string $key): void
    {
        $this->assignKeySetting('notification_toggle_key', $key, 'Notification Center Toggle');
    }

    /**
     * Resets notification toggle key and clears active selections.
     * @return void
     */
    public function resetNotificationToggleKey(): void
    {
        $this->setNotificationToggleKey(null);
    }

    /**
     * Sets the active messify toggle key.
     *
     * @param ?string $key
     *
     * @return void
     */
    public function setMessifyToggleKey(?string $key): void
    {
        $this->assignKeySetting('messify_toggle_key', $key, 'Messify Messaging Widget Toggle');
    }

    /**
     * Resets messify toggle key and clears active selections.
     * @return void
     */
    public function resetMessifyToggleKey(): void
    {
        $this->setMessifyToggleKey(null);
    }

    /**
     * Validates and verifies role update.
     * @return void
     */
    public function checkRoleUpdate(): void
    {
        $user = Auth::user();
        if (!$user) return;
        $user = $user->fresh();
        
        $perms = $user->permissions;
        $permValues = $perms ? [
            $perms->is_sadm, $perms->can_access_dts, $perms->can_access_rdp, $perms->can_access_dcs,
            $perms->can_dts_modify_docflow, $perms->can_sadm_modify_accountlist, $perms->can_sadm_modify_pass,
            $perms->can_sadm_modify_account, $perms->can_dts_view_all_list, $perms->can_dts_view_all_archive,
            $perms->can_dts_view_all_current_trans, $perms->can_dts_create_own_flow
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
};
?>

@push('styles')
    @vite('resources/css/profile/personal_details.css')
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        .personal-details-container .grid-layout {
            display: flex;
            flex-direction: column;
            gap: 24px;
            width: 100%;
        }

        .settings-block-row {
            display: flex;
            flex-direction: column;
            padding: 18px 0;
            border-bottom: 1px solid #f1f5f9;
            gap: 8px;
        }
        .settings-block-row:last-child {
            border-bottom: none;
            padding-bottom: 4px;
        }
        .settings-block-row:first-of-type {
            padding-top: 4px;
        }
        [data-theme="dark"] .settings-block-row {
            border-bottom-color: #1e293b !important;
        }

        .settings-row-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            width: 100%;
        }

        .settings-info-title {
            font-size: 15px;
            font-weight: 600;
            color: #1e293b;
            display: flex;
            align-items: center;
            font-family: 'Inter', sans-serif;
        }
        [data-theme="dark"] .settings-info-title {
            color: #f1f5f9 !important;
        }

        .settings-info-desc {
            font-size: 13px;
            color: #64748b;
            display: block;
            margin-top: 2px;
            font-family: 'Inter', sans-serif;
            line-height: 1.5;
            width: 100%;
        }
        [data-theme="dark"] .settings-info-desc {
            color: #94a3b8 !important;
        }

        .dcs-db-cols-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin: 4px 0 8px;
        }

        .dcs-db-cols-actions .theme-option-btn {
            padding: 8px 14px;
            border: 1px solid #cbd5e1;
            border-radius: 9px;
            background: #fff;
            cursor: pointer;
            font-weight: 600;
            font-size: 13px;
            color: #0f172a;
        }

        .dcs-db-cols-actions .theme-option-btn:hover {
            border-color: #93c5fd;
            background: #eff6ff;
            color: #1d4ed8;
        }

        .dcs-db-cols-list .settings-block-row {
            padding: 14px 0;
        }

        .dcs-db-cols-list .settings-block-row:first-of-type {
            padding-top: 8px;
        }

        .dcs-db-access-badge {
            display: inline-flex;
            align-items: center;
            margin-left: 10px;
            padding: 3px 9px;
            border-radius: 999px;
            background: #eff6ff;
            color: #1d4ed8;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.02em;
            vertical-align: middle;
        }

        [data-theme="dark"] .dcs-db-cols-actions .theme-option-btn {
            background: #0f172a;
            border-color: #334155;
            color: #e2e8f0;
        }

        [data-theme="dark"] .dcs-db-cols-actions .theme-option-btn:hover {
            background: #1e293b;
            border-color: #475569;
            color: #93c5fd;
        }

        [data-theme="dark"] .dcs-db-access-badge {
            background: rgba(37, 99, 235, 0.22);
            color: #93c5fd;
        }

        .settings-toast {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 18px;
            border-radius: 10px;
            background: #ecfdf5;
            border: 1px solid #a7f3d0;
            color: #065f46;
            font-size: 13px;
            font-weight: 500;
            margin-bottom: 18px;
            animation: fadeIn 0.25s ease-out;
        }
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(-4px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .settings-clarification-badge {
            display: flex;
            align-items: flex-start;
            gap: 8px;
            margin-top: 6px;
            font-size: 12px;
            line-height: 1.5;
            color: #475569;
            background: rgba(37, 99, 235, 0.07);
            padding: 8px 14px;
            border-radius: 8px;
            border: 1px solid rgba(37, 99, 235, 0.18);
            width: 100%;
            box-sizing: border-box;
        }
        [data-theme="dark"] .settings-clarification-badge {
            background: rgba(37, 99, 235, 0.12) !important;
            border-color: rgba(37, 99, 235, 0.3) !important;
            color: #cbd5e1 !important;
        }
        [data-theme="dark"] .settings-clarification-badge strong {
            color: #60a5fa !important;
        }

        .settings-controls-bar {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
            margin-top: 6px;
            width: 100%;
        }

        .theme-selector-container {
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            box-shadow: inset 0 1px 2px rgba(0,0,0,0.04);
        }
        [data-theme="dark"] .theme-selector-container {
            background: #090d16 !important;
            border: 1px solid #1e293b !important;
            box-shadow: inset 0 1px 3px rgba(0,0,0,0.4) !important;
        }

        .theme-option-btn {
            background: transparent;
            color: #64748b;
        }
        .theme-option-btn:hover {
            color: #1e293b;
            background: rgba(0, 0, 0, 0.03);
        }
        [data-theme="dark"] .theme-option-btn {
            color: #94a3b8;
        }
        [data-theme="dark"] .theme-option-btn:hover {
            color: #f8fafc;
            background: rgba(255, 255, 255, 0.06);
        }

        .theme-option-btn--active-light {
            background: #ffffff !important;
            color: #043899 !important;
            border-color: #cbd5e1 !important;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.08), 0 1px 2px rgba(0, 0, 0, 0.04) !important;
        }
        [data-theme="dark"] .theme-option-btn--active-light {
            background: #ffffff !important;
            color: #0f172a !important;
            border-color: #ffffff !important;
            box-shadow: 0 2px 8px rgba(255, 255, 255, 0.25) !important;
        }

        .theme-option-btn--active-dark {
            background: #1e293b !important;
            color: #60a5fa !important;
            border-color: #334155 !important;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.15) !important;
        }
        [data-theme="dark"] .theme-option-btn--active-dark {
            background: #2563eb !important;
            color: #ffffff !important;
            border-color: #3b82f6 !important;
            box-shadow: 0 2px 10px rgba(37, 99, 235, 0.45) !important;
        }
        .theme-option-btn--active-dark i {
            color: #818cf8;
        }
        [data-theme="dark"] .theme-option-btn--active-dark i {
            color: #ffffff !important;
        }

        /* Modal Close Shortcut Key Configuration UI */
        .shortcut-badge-container {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #f1f5f9;
            border: 1px solid #e2e8f0;
            padding: 5px 12px;
            border-radius: 9px;
        }
        [data-theme="dark"] .shortcut-badge-container {
            background: #090d16 !important;
            border-color: #1e293b !important;
        }

        .shortcut-key-label {
            font-size: 12px;
            color: #64748b;
            font-weight: 500;
        }
        [data-theme="dark"] .shortcut-key-label {
            color: #94a3b8 !important;
        }

        .shortcut-kbd-badge {
            display: inline-block;
            padding: 3px 8px;
            font-size: 12px;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-weight: 700;
            line-height: 1.2;
            color: #1e293b;
            background: #ffffff;
            border: 1px solid #cbd5e1;
            border-bottom-width: 2px;
            border-radius: 6px;
            box-shadow: 0 1px 2px rgba(0, 0, 0, 0.05);
        }
        [data-theme="dark"] .shortcut-kbd-badge {
            color: #60a5fa !important;
            background: #1e293b !important;
            border-color: #334155 !important;
            border-bottom-color: #475569 !important;
        }

        .shortcut-select-wrapper {
            position: relative;
            display: inline-block;
        }

        .shortcut-select-dropdown {
            appearance: none;
            -webkit-appearance: none;
            background: #ffffff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%2364748b' stroke-width='2'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' d='M19 9l-7 7-7-7'%3E%3C/path%3E%3C/svg%3E") no-repeat right 10px center;
            background-size: 14px;
            border: 1px solid #cbd5e1;
            color: #334155;
            font-size: 12.5px;
            font-weight: 600;
            padding: 7px 32px 7px 12px;
            border-radius: 8px;
            cursor: pointer;
            outline: none;
            transition: all 0.2s ease;
        }
        .shortcut-select-dropdown:hover {
            border-color: #94a3b8;
        }
        .shortcut-select-dropdown:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.15);
        }
        .shortcut-select-dropdown option {
            background-color: #ffffff;
            color: #1e293b;
            padding: 6px 10px;
        }
        [data-theme="dark"] .shortcut-select-dropdown {
            background-color: #1e293b !important;
            background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' fill='none' viewBox='0 0 24 24' stroke='%2394a3b8' stroke-width='2'%3E%3Cpath stroke-linecap='round' stroke-linejoin='round' d='M19 9l-7 7-7-7'%3E%3C/path%3E%3C/svg%3E") !important;
            border-color: #334155 !important;
            color: #f8fafc !important;
        }
        [data-theme="dark"] .shortcut-select-dropdown option {
            background-color: #1e293b !important;
            color: #f8fafc !important;
        }
        [data-theme="dark"] .shortcut-select-dropdown option:checked {
            background-color: #2563eb !important;
            color: #ffffff !important;
        }

        .shortcut-record-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 13px;
            background: #eff6ff;
            border: 1px solid #bfdbfe;
            color: #2563eb;
            font-size: 12.5px;
            font-weight: 600;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s ease;
            outline: none;
        }
        .shortcut-record-btn:hover {
            background: #dbeafe;
            border-color: #93c5fd;
        }
        [data-theme="dark"] .shortcut-record-btn {
            background: rgba(37, 99, 235, 0.15) !important;
            border-color: rgba(37, 99, 235, 0.35) !important;
            color: #93c5fd !important;
        }
        [data-theme="dark"] .shortcut-record-btn:hover {
            background: rgba(37, 99, 235, 0.25) !important;
        }

        .shortcut-record-btn--active {
            background: #fef2f2 !important;
            border-color: #fecaca !important;
            color: #dc2626 !important;
            animation: recordingPulse 1.2s infinite ease-in-out;
        }
        [data-theme="dark"] .shortcut-record-btn--active {
            background: rgba(220, 38, 38, 0.2) !important;
            border-color: rgba(220, 38, 38, 0.5) !important;
            color: #f87171 !important;
        }

        @keyframes recordingPulse {
            0% { transform: scale(1); box-shadow: 0 0 0 0 rgba(239, 68, 68, 0.4); }
            50% { transform: scale(1.02); box-shadow: 0 0 0 6px rgba(239, 68, 68, 0); }
            100% { transform: scale(1); box-shadow: 0 0 0 0 rgba(239, 68, 68, 0); }
        }

        .shortcut-reset-btn {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 7px 11px;
            background: #f8fafc;
            border: 1px solid #cbd5e1;
            color: #64748b;
            font-size: 12px;
            font-weight: 500;
            border-radius: 8px;
            cursor: pointer;
            transition: all 0.2s ease;
            outline: none;
        }
        .shortcut-reset-btn:hover {
            background: #f1f5f9;
            color: #1e293b;
            border-color: #94a3b8;
        }
        [data-theme="dark"] .shortcut-reset-btn {
            background: #0f172a !important;
            border-color: #334155 !important;
            color: #94a3b8 !important;
        }
        [data-theme="dark"] .shortcut-reset-btn:hover {
            background: #1e293b !important;
            color: #f8fafc !important;
        }

        /* Follow Scroll Styles */
        .follow-scroll-subbox {
            margin-top: 12px;
            display: flex;
            flex-direction: column;
            gap: 12px;
            padding: 14px 16px;
            background: rgba(37, 99, 235, 0.04);
            border: 1px solid rgba(37, 99, 235, 0.15);
            border-radius: 10px;
            transition: all 0.25s ease;
        }
        .follow-scroll-subbox--disabled {
            background: rgba(148, 163, 184, 0.06) !important;
            border-color: rgba(203, 213, 225, 0.6) !important;
            opacity: 0.6;
        }
        [data-theme="dark"] .follow-scroll-subbox {
            background: rgba(30, 41, 59, 0.45) !important;
            border-color: #334155 !important;
        }
        [data-theme="dark"] .follow-scroll-subbox--disabled {
            background: rgba(15, 23, 42, 0.4) !important;
            border-color: #1e293b !important;
        }
        .follow-scroll-subtext {
            font-size: 13.5px;
            font-weight: 600;
            color: #1e293b;
            display: flex;
            align-items: center;
            gap: 6px;
            font-family: 'Inter', sans-serif;
        }
        [data-theme="dark"] .follow-scroll-subtext {
            color: #f1f5f9 !important;
        }
        .follow-scroll-divider {
            height: 1px;
            background: rgba(37, 99, 235, 0.1);
        }
        [data-theme="dark"] .follow-scroll-divider {
            background: rgba(51, 65, 85, 0.6) !important;
        }
    </style>
@endpush

<div class="container personal-details-container" wire:poll.5s="checkRoleUpdate">
    <!-- Hero Banner -->
    <div class="profile-hero-banner">
        <div class="hero-left">
            <div class="avatar-circle">
                <i class="fa-solid fa-sliders" style="font-size: 24px;"></i>
            </div>
            <div class="hero-user-info">
                <span class="hero-greeting">Profile Manager</span>
                <h1 class="hero-name">Preferences & Settings</h1>
            </div>
        </div>
        <div class="hero-right">
            <div class="hero-clock" wire:ignore>
                <span id="currTime" class="clock-time">--:--:--</span>
                <span id="currDate" class="clock-date">--</span>
            </div>
        </div>
    </div>

    <!-- Settings Feedback Alert -->
    @if($feedbackMessage)
        <div class="settings-toast" x-data="{ show: true }" x-show="show" x-init="setTimeout(() => show = false, 4000)">
            <i class="fa-solid fa-circle-check" style="font-size: 15px; color: #10b981;"></i>
            <span>{{ $feedbackMessage }}</span>
        </div>
    @endif

    <!-- Settings Layout Grid (Vertical Stacking) -->
    <div class="grid-layout">
        <!-- Communication & Widget Settings -->
        @php
            $lockAutoOpenChat = (bool) ($disabledFeatures['auto_open_chat'] ?? false);
            $lockNotifSound = (bool) ($disabledFeatures['notification_sound_alert'] ?? false);
            $lockUrgentSound = (bool) ($disabledFeatures['urgent_sound_alert'] ?? false);
            $lockPopout = (bool) ($disabledFeatures['enable_popout_notifications'] ?? false);
            $hasVisibleCommSettings = !$lockAutoOpenChat || !$lockNotifSound || !$lockUrgentSound || !$lockPopout;
        @endphp
        @if($hasVisibleCommSettings)
        <div class="profile-card">
            <h2 class="card-title">
                <i class="fa-solid fa-comments"></i> Communication & Messaging
            </h2>

            @if(!$lockAutoOpenChat)
            <!-- Auto-open Messify / Chatify -->
            <div class="settings-block-row">
                <div class="settings-row-header">
                    <span class="settings-info-title">
                        <i class="fa-solid fa-message" style="color: #2563eb; margin-right: 8px; font-size: 14px;"></i>
                        Auto-open Chatify upon login
                    </span>
                    <button type="button" wire:click="toggleAutoOpenChat" role="switch" aria-checked="{{ $autoOpenChat ? 'true' : 'false' }}"
                        style="position: relative; display: inline-flex; width: 48px; height: 26px; border: none; cursor: pointer; background-color: {{ $autoOpenChat ? '#2563eb' : '#cbd5e1' }}; transition: background-color 0.25s ease; border-radius: 26px; padding: 0; outline: none; flex-shrink: 0;">
                        <span style="position: absolute; top: 3px; left: {{ $autoOpenChat ? '25px' : '3px' }}; width: 20px; height: 20px; background-color: #ffffff; border-radius: 50%; transition: left 0.25s ease; box-shadow: 0 1px 3px rgba(0,0,0,0.2);"></span>
                    </button>
                </div>
                <span class="settings-info-desc">
                    Automatically pop up the floating Chatify messaging widget whenever you sign into your RMS account.
                </span>
            </div>
            @endif

            @if(!$lockNotifSound)
            <!-- Notification Sound Alerts -->
            <div class="settings-block-row">
                <div class="settings-row-header">
                    <span class="settings-info-title">
                        <i class="fa-solid fa-volume-high" style="color: #2563eb; margin-right: 8px; font-size: 14px;"></i>
                        Standard Notification Sound Alerts
                    </span>
                    <button type="button" wire:click="toggleNotificationSoundAlert" role="switch" aria-checked="{{ $notificationSoundAlert ? 'true' : 'false' }}"
                        style="position: relative; display: inline-flex; width: 48px; height: 26px; border: none; cursor: pointer; background-color: {{ $notificationSoundAlert ? '#2563eb' : '#cbd5e1' }}; transition: background-color 0.25s ease; border-radius: 26px; padding: 0; outline: none; flex-shrink: 0;">
                        <span style="position: absolute; top: 3px; left: {{ $notificationSoundAlert ? '25px' : '3px' }}; width: 20px; height: 20px; background-color: #ffffff; border-radius: 50%; transition: left 0.25s ease; box-shadow: 0 1px 3px rgba(0,0,0,0.2);"></span>
                    </button>
                </div>
                <span class="settings-info-desc">
                    Play audio sound effects (SFX) whenever new unread messages or important general notifications arrive.
                </span>

                @if($notificationSoundAlert)
                <div style="margin-top: 10px; display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <label style="font-size: 12px; font-weight: 700; color: #475569; min-width: 140px;">Ping Sound Tone:</label>
                    <select wire:model.live="notificationSoundTone" wire:change="setNotificationSoundTone($event.target.value)"
                            style="height: 36px; padding: 0 12px; border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: 13px; font-weight: 600; color: #0f172a; background: #ffffff;">
                        <option value="ping-default">Default Ping Message</option>
                        <option value="chime-soft">Soft Chime</option>
                        <option value="bell-ding">Classic Bell Ding</option>
                        <option value="bubble-pop">Modern Bubble Pop</option>
                    </select>
                    <button type="button"
                            onclick="window.playRMSTonePreview('notif', this.previousElementSibling.value || '{{ $notificationSoundTone }}')"
                            style="display: inline-flex; align-items: center; gap: 6px; height: 36px; padding: 0 14px; background: #eff6ff; color: #2563eb; border: 1.5px solid #bfdbfe; border-radius: 8px; font-size: 12px; font-weight: 700; cursor: pointer; transition: all 0.2s;"
                            title="Listen to this notification sound">
                        <i class="fa-solid fa-play" style="font-size: 11px;"></i>
                        <span>Preview Sound</span>
                    </button>
                </div>
                @endif
            </div>
            @endif

            @if(!$lockUrgentSound)
            <!-- Notice / Urgent Sound Alerts -->
            <div class="settings-block-row" style="border-top: 1px solid var(--border-color, #e2e8f0); padding-top: 18px; margin-top: 14px;">
                <div class="settings-row-header">
                    <span class="settings-info-title">
                        <i class="fa-solid fa-triangle-exclamation" style="color: #ef4444; margin-right: 8px; font-size: 14px;"></i>
                        Notice / Urgent Action Sound Alerts
                    </span>
                    <button type="button" wire:click="toggleUrgentSoundAlert" role="switch" aria-checked="{{ $urgentSoundAlert ? 'true' : 'false' }}"
                        style="position: relative; display: inline-flex; width: 48px; height: 26px; border: none; cursor: pointer; background-color: {{ $urgentSoundAlert ? '#ef4444' : '#cbd5e1' }}; transition: background-color 0.25s ease; border-radius: 26px; padding: 0; outline: none; flex-shrink: 0;">
                        <span style="position: absolute; top: 3px; left: {{ $urgentSoundAlert ? '25px' : '3px' }}; width: 20px; height: 20px; background-color: #ffffff; border-radius: 50%; transition: left 0.25s ease; box-shadow: 0 1px 3px rgba(0,0,0,0.2);"></span>
                    </button>
                </div>
                <span class="settings-info-desc">
                    Play a distinctive urgent ping sound effect whenever a transaction reaches the warning threshold or exceeds the admin-set elapsed time limit (needs urgent action).
                </span>

                @if($urgentSoundAlert)
                <div style="margin-top: 10px; display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                    <label style="font-size: 12px; font-weight: 700; color: #991b1b; min-width: 140px;">Urgent Sound Tone:</label>
                    <select wire:model.live="urgentSoundTone" wire:change="setUrgentSoundTone($event.target.value)"
                            style="height: 36px; padding: 0 12px; border: 1.5px solid #fecaca; border-radius: 8px; font-size: 13px; font-weight: 600; color: #0f172a; background: #ffffff;">
                        <option value="urgent-alarm">Urgent Alarm Pulse (Default)</option>
                        <option value="warning-beep">Double Warning Beep</option>
                        <option value="radar-pulse">High Priority Radar</option>
                        <option value="siren-alert">Critical Siren Tone</option>
                    </select>
                    <button type="button"
                            onclick="window.playRMSTonePreview('urgent', this.previousElementSibling.value || '{{ $urgentSoundTone }}')"
                            style="display: inline-flex; align-items: center; gap: 6px; height: 36px; padding: 0 14px; background: #fef2f2; color: #dc2626; border: 1.5px solid #fecaca; border-radius: 8px; font-size: 12px; font-weight: 700; cursor: pointer; transition: all 0.2s;"
                            title="Listen to this urgent sound effect">
                        <i class="fa-solid fa-play" style="font-size: 11px;"></i>
                        <span>Preview Sound</span>
                    </button>
                </div>
                @endif
            </div>
            @endif

            @if(!$lockPopout)
            <!-- Popout Notification Alerts -->
            <div class="settings-block-row">
                <div class="settings-row-header">
                    <span class="settings-info-title">
                        <i class="fa-solid fa-bell" style="color: #2563eb; margin-right: 8px; font-size: 14px;"></i>
                        Popout Notification Alerts
                    </span>
                    <button type="button" wire:click="toggleEnablePopoutNotifications" role="switch" aria-checked="{{ $enablePopoutNotifications ? 'true' : 'false' }}"
                        style="position: relative; display: inline-flex; width: 48px; height: 26px; border: none; cursor: pointer; background-color: {{ $enablePopoutNotifications ? '#2563eb' : '#cbd5e1' }}; transition: background-color 0.25s ease; border-radius: 26px; padding: 0; outline: none; flex-shrink: 0;">
                        <span style="position: absolute; top: 3px; left: {{ $enablePopoutNotifications ? '25px' : '3px' }}; width: 20px; height: 20px; background-color: #ffffff; border-radius: 50%; transition: left 0.25s ease; box-shadow: 0 1px 3px rgba(0,0,0,0.2);"></span>
                    </button>
                </div>
                <span class="settings-info-desc">
                    Display an interactive popout overlay card at the bottom of the screen when new notifications or transaction updates arrive.
                </span>
            </div>
            @endif
        </div>
        @endif

        <!-- Personal Customizations Card -->
        @php
            $lockTopTabs = (bool) ($disabledFeatures['enable_top_tabs'] ?? false);
            $lockUiScaling = (bool) ($disabledFeatures['ui_responsive_scaling'] ?? false);
            $lockSiteGuides = (bool) ($disabledFeatures['show_site_guides'] ?? false);
            $lockTheme = $darkModeDisabled || $lightModeDisabled;
            $lockFollowScroll = (bool) ($disabledFeatures['follow_scroll_enabled'] ?? false);
        @endphp
        <div class="profile-card">
            <h2 class="card-title">
                <i class="fa-solid fa-wand-magic-sparkles"></i> Personal Customizations
            </h2>

            @if(!$lockTopTabs)
            <!-- Enable Top Navigation Tabs -->
            <div class="settings-block-row">
                <div class="settings-row-header">
                    <span class="settings-info-title">
                        <i class="fa-solid fa-table-columns" style="color: #2563eb; margin-right: 8px; font-size: 14px;"></i>
                        Enable Top Navigation Tabs
                    </span>
                    <button type="button" wire:click="toggleEnableTopTabs" role="switch" aria-checked="{{ $enableTopTabs ? 'true' : 'false' }}"
                        style="position: relative; display: inline-flex; width: 48px; height: 26px; border: none; cursor: pointer; background-color: {{ $enableTopTabs ? '#2563eb' : '#cbd5e1' }}; transition: background-color 0.25s ease; border-radius: 26px; padding: 0; outline: none; flex-shrink: 0;">
                        <span style="position: absolute; top: 3px; left: {{ $enableTopTabs ? '25px' : '3px' }}; width: 20px; height: 20px; background-color: #ffffff; border-radius: 50%; transition: left 0.25s ease; box-shadow: 0 1px 3px rgba(0,0,0,0.2);"></span>
                    </button>
                </div>
                <span class="settings-info-desc">
                    Display horizontal quick-toggle tabs above views for fast section switching.
                </span>
                <div class="settings-clarification-badge">
                    <i class="fa-solid fa-circle-info" style="color: #2563eb; margin-top: 2px;"></i>
                    <span><strong>Clarification:</strong> Top Navigation Tabs are currently supported across <strong>Admin Console</strong>, <strong>Document Tracking System (DTS)</strong>, <strong>Records Disposition Program (RDP)</strong>, and <strong>Document Control System (DCS)</strong>.</span>
                </div>
            </div>
            @endif

            @if(!$lockUiScaling)
            <!-- Responsive Viewport Auto-Scaling -->
            <div class="settings-block-row">
                <div class="settings-row-header">
                    <span class="settings-info-title">
                        <i class="fa-solid fa-up-right-and-down-left-from-center" style="color: #2563eb; margin-right: 8px; font-size: 14px;"></i>
                        Responsive Viewport Auto-Scaling
                    </span>
                    <button type="button" wire:click="toggleUiResponsiveScaling" role="switch"
                        @disabled(!$systemUiScalingEnabled)
                        aria-checked="{{ ($systemUiScalingEnabled && $uiResponsiveScaling) ? 'true' : 'false' }}"
                        style="position: relative; display: inline-flex; width: 48px; height: 26px; border: none; cursor: {{ $systemUiScalingEnabled ? 'pointer' : 'not-allowed' }}; opacity: {{ $systemUiScalingEnabled ? '1' : '0.55' }}; background-color: {{ ($systemUiScalingEnabled && $uiResponsiveScaling) ? '#2563eb' : '#cbd5e1' }}; transition: background-color 0.25s ease; border-radius: 26px; padding: 0; outline: none; flex-shrink: 0;">
                        <span style="position: absolute; top: 3px; left: {{ ($systemUiScalingEnabled && $uiResponsiveScaling) ? '25px' : '3px' }}; width: 20px; height: 20px; background-color: #ffffff; border-radius: 50%; transition: left 0.25s ease; box-shadow: 0 1px 3px rgba(0,0,0,0.2);"></span>
                    </button>
                </div>
                <span class="settings-info-desc">
                    Automatically adjusts desktop interface and font scaling on smaller laptop/desktop screens (e.g., 1366×768, 1440×900) to match the 1920×1080 layout. Turn off if you prefer larger native 100% text. Automatically disabled on phones, tablets, and print views.
                </span>
                @if(!$systemUiScalingEnabled)
                    <div class="settings-clarification-badge">
                        <i class="fa-solid fa-circle-info" style="color: #d97706; margin-top: 2px;"></i>
                        <span><strong>System Policy:</strong> Responsive Viewport Auto-Scaling is currently disabled system-wide by the administrator in System Settings.</span>
                    </div>
                @endif
            </div>
            @endif

            @if(!$lockSiteGuides)
            <!-- Sites (Form Section Guides) -->
            <div class="settings-block-row">
                <div class="settings-row-header">
                    <span class="settings-info-title">
                        <i class="fa-solid fa-layer-group" style="color: #2563eb; margin-right: 8px; font-size: 14px;"></i>
                        Sites (Form Section Guides)
                    </span>
                    <button type="button" wire:click="toggleSiteGuides" role="switch" aria-checked="{{ $showSiteGuides ? 'true' : 'false' }}"
                        style="position: relative; display: inline-flex; width: 48px; height: 26px; border: none; cursor: pointer; background-color: {{ $showSiteGuides ? '#2563eb' : '#cbd5e1' }}; transition: background-color 0.25s ease; border-radius: 26px; padding: 0; outline: none; flex-shrink: 0;">
                        <span style="position: absolute; top: 3px; left: {{ $showSiteGuides ? '25px' : '3px' }}; width: 20px; height: 20px; background-color: #ffffff; border-radius: 50%; transition: left 0.25s ease; box-shadow: 0 1px 3px rgba(0,0,0,0.2);"></span>
                    </button>
                </div>
                <span class="settings-info-desc">
                    Show numbered section header cards and helper descriptions (e.g., Control Number, Requestor Information, Document Details) on transaction creation forms. Turn off for a more compact layout.
                </span>
            </div>
            @endif

            @if(!$lockTheme)
            <!-- Theme Appearance (Light / Dark) -->
            <div class="settings-block-row">
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap;">
                    <!-- Left Column: Title and Description -->
                    <div style="flex: 1; min-width: 260px;">
                        <span class="settings-info-title">
                            <i class="fa-solid fa-circle-half-stroke" style="color: #2563eb; margin-right: 8px; font-size: 14px;"></i>
                            Theme Appearance
                        </span>
                        <span class="settings-info-desc" style="margin-top: 3px;">
                            Switch between Light and Dark interface modes.
                        </span>
                    </div>

                    <!-- Right Column: Buttons on the side, vertically centered -->
                    <div style="display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap; justify-content: flex-end; flex-shrink: 0;">
                        <div class="theme-selector-container" 
                             x-data="{
                                 activeTheme: @entangle('theme'),
                                 init() {
                                     const domTheme = document.documentElement.getAttribute('data-theme') || localStorage.getItem('rms-theme');
                                     if (domTheme && (domTheme === 'light' || domTheme === 'dark')) {
                                         if (this.activeTheme !== domTheme) {
                                             this.activeTheme = domTheme;
                                             $wire.setTheme(domTheme);
                                         }
                                     }
                                 }
                             }"
                             style="display: inline-flex; align-items: center; padding: 4px; border-radius: 12px; gap: 4px; box-sizing: border-box;">
                            <button type="button"
                                @click="activeTheme = 'light'; $wire.setTheme('light')"
                                class="theme-option-btn"
                                :class="{ 'theme-option-btn--active-light': activeTheme === 'light' }"
                                style="display: inline-flex; align-items: center; gap: 7px; padding: 7px 18px; font-size: 13px; font-weight: 600; border-radius: 9px; cursor: pointer; transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1); outline: none; border: 1px solid transparent; font-family: 'Inter', sans-serif;">
                                <i class="fa-solid fa-sun" style="color: #f59e0b; font-size: 14px;"></i>
                                <span>Light</span>
                            </button>
                            <button type="button"
                                @click="activeTheme = 'dark'; $wire.setTheme('dark')"
                                class="theme-option-btn"
                                :class="{ 'theme-option-btn--active-dark': activeTheme === 'dark' }"
                                style="display: inline-flex; align-items: center; gap: 7px; padding: 7px 18px; font-size: 13px; font-weight: 600; border-radius: 9px; cursor: pointer; transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1); outline: none; border: 1px solid transparent; font-family: 'Inter', sans-serif;">
                                <i class="fa-solid fa-moon" style="font-size: 13px;"></i>
                                <span>Dark</span>
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Full-width Clarification Badge -->
                <div class="settings-clarification-badge" style="margin-top: 6px;">
                    <i class="fa-solid fa-circle-info" style="color: #2563eb; margin-top: 2px;"></i>
                    <span><strong>Clarification:</strong> Dark Mode is currently supported across <strong>Admin Console</strong>, <strong>Profile Manager</strong>, <strong>Document Tracking System (DTS)</strong>, <strong>Records Disposition Program (RDP)</strong>, and <strong>Document Control System (DCS)</strong>.</span>
                </div>
            </div>
            @endif

            @if(!$lockFollowScroll)
            <!-- Follow Scroll (Universal Edge Auto-Scroll) -->
            <div class="settings-block-row" style="border-top: 1px solid var(--border-color, #f1f5f9); padding-top: 18px; margin-top: 14px;">
                <div class="settings-row-header">
                    <span class="settings-info-title">
                        <i class="fa-solid fa-arrows-up-down-left-right" style="color: #2563eb; margin-right: 8px; font-size: 14px;"></i>
                        Follow Scroll (Edge Auto-Scroll)
                    </span>
                    <button type="button" wire:click="toggleFollowScroll" role="switch" aria-checked="{{ $followScrollEnabled ? 'true' : 'false' }}"
                        style="position: relative; display: inline-flex; width: 48px; height: 26px; border: none; cursor: pointer; background-color: {{ $followScrollEnabled ? '#2563eb' : '#cbd5e1' }}; transition: background-color 0.25s ease; border-radius: 26px; padding: 0; outline: none; flex-shrink: 0;">
                        <span style="position: absolute; top: 3px; left: {{ $followScrollEnabled ? '25px' : '3px' }}; width: 20px; height: 20px; background-color: #ffffff; border-radius: 50%; transition: left 0.25s ease; box-shadow: 0 1px 3px rgba(0,0,0,0.2);"></span>
                    </button>
                </div>
                <span class="settings-info-desc">
                    Automatically scroll pages and wide data tables when moving your mouse cursor near the screen edges and corners. Useful for navigating wide tables and content when scrollbars are hidden.
                </span>

                <!-- Sub-options for Follow Scroll (active when Follow Scroll is enabled) -->
                <div class="follow-scroll-subbox {{ !$followScrollEnabled ? 'follow-scroll-subbox--disabled' : '' }}">
                    
                    <!-- Side (Horizontal) Auto-Scroll Toggle -->
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                        <div>
                            <span class="follow-scroll-subtext">
                                <i class="fa-solid fa-arrows-left-right" style="color: #2563eb; font-size: 13px;"></i>
                                Side (Horizontal) Auto-Scroll
                                <span style="font-size: 11px; padding: 2px 7px; background: #e0f2fe; color: #0369a1; border-radius: 6px; font-weight: 500;">Default ON</span>
                            </span>
                            <span class="settings-info-desc" style="font-size: 12.5px; margin-top: 2px;">
                                Auto-scroll left and right when moving your cursor to the sides of wide data tables and views.
                            </span>
                        </div>
                        <button type="button" wire:click="toggleFollowScrollSide" role="switch" @disabled(!$followScrollEnabled) aria-checked="{{ $followScrollSide ? 'true' : 'false' }}"
                            style="position: relative; display: inline-flex; width: 44px; height: 24px; border: none; cursor: {{ $followScrollEnabled ? 'pointer' : 'not-allowed' }}; background-color: {{ $followScrollSide && $followScrollEnabled ? '#2563eb' : '#cbd5e1' }}; transition: background-color 0.25s ease; border-radius: 24px; padding: 0; outline: none; flex-shrink: 0;">
                            <span style="position: absolute; top: 2px; left: {{ $followScrollSide && $followScrollEnabled ? '22px' : '2px' }}; width: 20px; height: 20px; background-color: #ffffff; border-radius: 50%; transition: left 0.25s ease; box-shadow: 0 1px 3px rgba(0,0,0,0.2);"></span>
                        </button>
                    </div>

                    <div class="follow-scroll-divider"></div>

                    <!-- Up / Down (Vertical) Auto-Scroll Toggle -->
                    <div style="display: flex; align-items: center; justify-content: space-between; gap: 12px;">
                        <div>
                            <span class="follow-scroll-subtext">
                                <i class="fa-solid fa-arrows-up-down" style="color: #2563eb; font-size: 13px;"></i>
                                Up / Down (Vertical) Auto-Scroll
                                <span style="font-size: 11px; padding: 2px 7px; background: #f1f5f9; color: #64748b; border-radius: 6px; font-weight: 500;">Default OFF</span>
                            </span>
                            <span class="settings-info-desc" style="font-size: 12.5px; margin-top: 2px;">
                                Auto-scroll vertically when hovering near the bottom or top of the page (below the header).
                            </span>
                        </div>
                        <button type="button" wire:click="toggleFollowScrollVertical" role="switch" @disabled(!$followScrollEnabled) aria-checked="{{ $followScrollVertical ? 'true' : 'false' }}"
                            style="position: relative; display: inline-flex; width: 44px; height: 24px; border: none; cursor: {{ $followScrollEnabled ? 'pointer' : 'not-allowed' }}; background-color: {{ $followScrollVertical && $followScrollEnabled ? '#2563eb' : '#cbd5e1' }}; transition: background-color 0.25s ease; border-radius: 24px; padding: 0; outline: none; flex-shrink: 0;">
                            <span style="position: absolute; top: 2px; left: {{ $followScrollVertical && $followScrollEnabled ? '22px' : '2px' }}; width: 20px; height: 20px; background-color: #ffffff; border-radius: 50%; transition: left 0.25s ease; box-shadow: 0 1px 3px rgba(0,0,0,0.2);"></span>
                        </button>
                    </div>
                </div>

                <!-- Full-width Clarification Badge -->
                <div class="settings-clarification-badge" style="margin-top: 8px;">
                    <i class="fa-solid fa-circle-info" style="color: #2563eb; margin-top: 2px;"></i>
                    <span><strong>Clarification:</strong> Follow Scroll is <strong>disabled by default</strong>. When active, scrolling speed scales smoothly with edge proximity (closer to the edge or corner = faster scroll). Upward auto-scroll is disabled while hovering over the top header bar to protect navigation and controls. Supported across Admin Console, DTS, RDP, and Document Control System (DCS).</span>
                </div>
            </div>
            @endif
        </div>

        <!-- Key Binds Card -->
        <div class="profile-card">
            <h2 class="card-title">
                <i class="fa-solid fa-keyboard"></i> Key Binds
            </h2>

            <!-- Modal Close Shortcut Key Configuration -->
            <div class="settings-block-row"
                 x-data="{
                     isRecording: false,
                     currentKey: @entangle('modalCloseKey'),
                     startRecording() {
                         this.isRecording = true;
                         const handleKey = (e) => {
                             e.preventDefault();
                             e.stopPropagation();
                             let pressedKey = e.key;
                             if (pressedKey === ' ' || e.code === 'Space') pressedKey = 'Space';
                             if (pressedKey === 'Escape' || pressedKey === 'Esc') pressedKey = 'Escape';
                             $wire.setModalCloseKey(pressedKey);
                             this.isRecording = false;
                             window.removeEventListener('keydown', handleKey, true);
                         };
                         window.addEventListener('keydown', handleKey, true);
                         setTimeout(() => {
                             if (this.isRecording) {
                                 this.isRecording = false;
                                 window.removeEventListener('keydown', handleKey, true);
                             }
                         }, 10000);
                     }
                 }">
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap;">
                    <!-- Left Column: Keybind Name and Description -->
                    <div style="flex: 1; min-width: 260px;">
                        <span class="settings-info-title">
                            <i class="fa-solid fa-window-restore" style="color: #2563eb; margin-right: 8px; font-size: 14px;"></i>
                            Modal Close Shortcut Key
                        </span>
                        <span class="settings-info-desc" style="margin-top: 3px;">
                            Choose or record a keyboard shortcut key to instantly close open modals and dialogs.
                        </span>
                    </div>

                    <!-- Right Column: Buttons centered vertically relative to Name + Description -->
                    <div style="display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap; justify-content: flex-end; flex-shrink: 0;">
                        <!-- Key Badge Display -->
                        <div class="shortcut-badge-container">
                            <span class="shortcut-key-label">Active Key:</span>
                            <kbd class="shortcut-kbd-badge" 
                                 :style="!currentKey || currentKey === 'none' ? 'color: #94a3b8; font-weight: 500;' : ''" 
                                 x-text="!currentKey || currentKey === 'none' ? 'None' : (currentKey === 'Escape' ? 'Esc' : currentKey)">{{ empty($modalCloseKey) || $modalCloseKey === 'none' ? 'None' : ($modalCloseKey === 'Escape' ? 'Esc' : $modalCloseKey) }}</kbd>
                        </div>

                        <!-- Quick Preset Dropdown -->
                        <div class="shortcut-select-wrapper">
                            <select class="shortcut-select-dropdown"
                                    @change="$wire.setModalCloseKey($event.target.value)"
                                    :value="!currentKey || currentKey === 'none' ? 'none' : (['Escape', 'F2', 'F4', 'F8', 'F9', 'F12', '`', 'q', 'x'].includes(currentKey) ? currentKey : 'custom')">
                                <option value="none">None (Disabled)</option>
                                <option value="Escape">Esc (Default)</option>
                                <option value="F2">F2 Key</option>
                                <option value="F4">F4 Key</option>
                                <option value="F8">F8 Key</option>
                                <option value="F9">F9 Key</option>
                                <option value="F12">F12 Key</option>
                                <option value="`">Backquote ( ` / ~ )</option>
                                <option value="q">Q Key</option>
                                <option value="x">X Key</option>
                                <option value="custom" x-show="currentKey && currentKey !== 'none' && !['Escape', 'F2', 'F4', 'F8', 'F9', 'F12', '`', 'q', 'x'].includes(currentKey)" x-text="'Custom Key (' + (currentKey === ' ' ? 'Space' : currentKey) + ')'">Custom Key ({{ $modalCloseKey }})</option>
                            </select>
                        </div>

                        <!-- Record Key Button -->
                        <button type="button" 
                                @click="startRecording()" 
                                :class="{ 'shortcut-record-btn--active': isRecording }"
                                class="shortcut-record-btn"
                                title="Click to press any key on your keyboard to set as close shortcut">
                            <i class="fa-solid fa-record-vinyl" :style="isRecording ? 'color: #ef4444; animation: recordingPulse 1s infinite;' : ''"></i>
                            <span x-text="isRecording ? 'Press key now...' : 'Record Key'">Record Key</span>
                        </button>

                        <!-- Reset to Esc Button (visible when not Esc) -->
                        <button type="button" 
                                wire:click="resetModalCloseKey"
                                class="shortcut-reset-btn"
                                x-show="currentKey !== 'Escape'"
                                title="Reset shortcut back to default Escape (Esc)">
                            <i class="fa-solid fa-arrow-rotate-left"></i>
                            <span>Reset (Esc)</span>
                        </button>

                        <!-- Clear Button (visible when a key is assigned) -->
                        <button type="button" 
                                wire:click="clearModalCloseKey"
                                class="shortcut-reset-btn"
                                x-show="currentKey && currentKey !== 'none'"
                                title="Clear shortcut and disable modal close keybind">
                            <i class="fa-solid fa-trash-can"></i>
                            <span>Clear</span>
                        </button>
                    </div>
                </div>

                <!-- Full-width Clarification Badge -->
                <div class="settings-clarification-badge" style="margin-top: 6px;">
                    <i class="fa-solid fa-circle-info" style="color: #2563eb; margin-top: 2px;"></i>
                    <span><strong>Clarification:</strong> By default, this is set to <strong>Escape (Esc)</strong>. When pressed, it closes any active modal across all subsystems (except Action menu, notification dropdown, and Messify widget). Set to <strong>None</strong> to disable the keyboard shortcut.</span>
                </div>
            </div>

            <!-- Sidebar Navigation Toggle Shortcut Key Configuration -->
            <div class="settings-block-row"
                 style="border-top: 1px solid var(--border-color, #e2e8f0); padding-top: 18px; margin-top: 14px;"
                 x-data="{
                     isRecording: false,
                     currentKey: @entangle('sidebarToggleKey'),
                     startRecording() {
                         this.isRecording = true;
                         const handleKey = (e) => {
                             e.preventDefault();
                             e.stopPropagation();
                             let pressedKey = e.key;
                             if (pressedKey === ' ' || e.code === 'Space') pressedKey = 'Space';
                             if (pressedKey === 'Escape' || pressedKey === 'Esc') pressedKey = 'Escape';
                             $wire.setSidebarToggleKey(pressedKey);
                             this.isRecording = false;
                             window.removeEventListener('keydown', handleKey, true);
                         };
                         window.addEventListener('keydown', handleKey, true);
                         setTimeout(() => {
                             if (this.isRecording) {
                                 this.isRecording = false;
                                 window.removeEventListener('keydown', handleKey, true);
                             }
                         }, 10000);
                     }
                 }">
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap;">
                    <!-- Left Column: Keybind Name and Description -->
                    <div style="flex: 1; min-width: 260px;">
                        <span class="settings-info-title">
                            <i class="fa-solid fa-bars-staggered" style="color: #2563eb; margin-right: 8px; font-size: 14px;"></i>
                            Sidebar Navigation Panel Toggle
                        </span>
                        <span class="settings-info-desc" style="margin-top: 3px;">
                            Choose or record a keyboard shortcut key to toggle open and close the sidebar navigation panel.
                        </span>
                    </div>

                    <!-- Right Column: Buttons centered vertically relative to Name + Description -->
                    <div style="display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap; justify-content: flex-end; flex-shrink: 0;">
                        <!-- Key Badge Display -->
                        <div class="shortcut-badge-container">
                            <span class="shortcut-key-label">Active Key:</span>
                            <kbd class="shortcut-kbd-badge" 
                                 :style="!currentKey || currentKey === 'none' ? 'color: #94a3b8; font-weight: 500;' : ''" 
                                 x-text="!currentKey || currentKey === 'none' ? 'None' : currentKey">{{ empty($sidebarToggleKey) ? 'None' : $sidebarToggleKey }}</kbd>
                        </div>

                        <!-- Quick Preset Dropdown -->
                        <div class="shortcut-select-wrapper">
                            <select class="shortcut-select-dropdown"
                                    @change="$wire.setSidebarToggleKey($event.target.value)"
                                    :value="!currentKey || currentKey === 'none' ? 'none' : (['\\', '[', ']', 'F1', 'F3', 'b', 'm', 'n'].includes(currentKey) ? currentKey : 'custom')">
                                <option value="none">None (Disabled)</option>
                                <option value="\">Backslash ( \ )</option>
                                <option value="[">Left Bracket ( [ )</option>
                                <option value="]">Right Bracket ( ] )</option>
                                <option value="F1">F1 Key</option>
                                <option value="F3">F3 Key</option>
                                <option value="b">B Key</option>
                                <option value="m">M Key</option>
                                <option value="n">N Key</option>
                                <option value="custom" x-show="currentKey && currentKey !== 'none' && !['\\', '[', ']', 'F1', 'F3', 'b', 'm', 'n'].includes(currentKey)" x-text="'Custom Key (' + (currentKey === ' ' ? 'Space' : currentKey) + ')'">Custom Key ({{ $sidebarToggleKey }})</option>
                            </select>
                        </div>

                        <!-- Record Key Button -->
                        <button type="button" 
                                @click="startRecording()" 
                                :class="{ 'shortcut-record-btn--active': isRecording }"
                                class="shortcut-record-btn"
                                title="Click to press any key on your keyboard to set as sidebar toggle shortcut">
                            <i class="fa-solid fa-record-vinyl" :style="isRecording ? 'color: #ef4444; animation: recordingPulse 1s infinite;' : ''"></i>
                            <span x-text="isRecording ? 'Press key now...' : 'Record Key'">Record Key</span>
                        </button>

                        <!-- Clear / Reset Button (visible when a key is set) -->
                        <button type="button" 
                                wire:click="resetSidebarToggleKey"
                                class="shortcut-reset-btn"
                                x-show="currentKey && currentKey !== 'none'"
                                title="Clear shortcut and disable sidebar toggle keybind">
                            <i class="fa-solid fa-trash-can"></i>
                            <span>Clear</span>
                        </button>
                    </div>
                </div>

                <!-- Full-width Clarification Badge -->
                <div class="settings-clarification-badge" style="margin-top: 6px;">
                    <i class="fa-solid fa-circle-info" style="color: #2563eb; margin-top: 2px;"></i>
                    <span><strong>Clarification:</strong> By default, this is <strong>Unassigned (None)</strong>. When assigned to any key, pressing it will quickly collapse or expand the navigation sidebar across all subsystems.</span>
                </div>
            </div>

            <!-- Actions Menu Toggle Shortcut Key Configuration -->
            <div class="settings-block-row"
                 style="border-top: 1px solid var(--border-color, #e2e8f0); padding-top: 18px; margin-top: 14px;"
                 x-data="{
                     isRecording: false,
                     currentKey: @entangle('actionToggleKey'),
                     startRecording() {
                         this.isRecording = true;
                         const handleKey = (e) => {
                             e.preventDefault();
                             e.stopPropagation();
                             let pressedKey = e.key;
                             if (pressedKey === ' ' || e.code === 'Space') pressedKey = 'Space';
                             if (pressedKey === 'Escape' || pressedKey === 'Esc') pressedKey = 'Escape';
                             $wire.setActionToggleKey(pressedKey);
                             this.isRecording = false;
                             window.removeEventListener('keydown', handleKey, true);
                         };
                         window.addEventListener('keydown', handleKey, true);
                         setTimeout(() => {
                             if (this.isRecording) {
                                 this.isRecording = false;
                                 window.removeEventListener('keydown', handleKey, true);
                             }
                         }, 10000);
                     }
                 }">
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap;">
                    <!-- Left Column: Keybind Name and Description -->
                    <div style="flex: 1; min-width: 260px;">
                        <span class="settings-info-title">
                            <i class="fa-solid fa-bolt" style="color: #2563eb; margin-right: 8px; font-size: 14px;"></i>
                            Actions Menu Toggle
                        </span>
                        <span class="settings-info-desc" style="margin-top: 3px;">
                            Choose or record a keyboard shortcut key to toggle open and close the Actions dropdown menu.
                        </span>
                    </div>

                    <!-- Right Column: Buttons centered vertically relative to Name + Description -->
                    <div style="display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap; justify-content: flex-end; flex-shrink: 0;">
                        <!-- Key Badge Display -->
                        <div class="shortcut-badge-container">
                            <span class="shortcut-key-label">Active Key:</span>
                            <kbd class="shortcut-kbd-badge" 
                                 :style="!currentKey || currentKey === 'none' ? 'color: #94a3b8; font-weight: 500;' : ''" 
                                 x-text="!currentKey || currentKey === 'none' ? 'None' : currentKey">{{ empty($actionToggleKey) ? 'None' : $actionToggleKey }}</kbd>
                        </div>

                        <!-- Quick Preset Dropdown -->
                        <div class="shortcut-select-wrapper">
                            <select class="shortcut-select-dropdown"
                                    @change="$wire.setActionToggleKey($event.target.value)"
                                    :value="!currentKey || currentKey === 'none' ? 'none' : (['a', 'e', 'o', 'F4', 'Alt'].includes(currentKey) ? currentKey : 'custom')">
                                <option value="none">None (Disabled)</option>
                                <option value="a">A Key</option>
                                <option value="e">E Key</option>
                                <option value="o">O Key</option>
                                <option value="F4">F4 Key</option>
                                <option value="Alt">Alt Key</option>
                                <option value="custom" x-show="currentKey && currentKey !== 'none' && !['a', 'e', 'o', 'F4', 'Alt'].includes(currentKey)" x-text="'Custom Key (' + (currentKey === ' ' ? 'Space' : currentKey) + ')'">Custom Key ({{ $actionToggleKey }})</option>
                            </select>
                        </div>

                        <!-- Record Key Button -->
                        <button type="button" 
                                @click="startRecording()" 
                                :class="{ 'shortcut-record-btn--active': isRecording }"
                                class="shortcut-record-btn"
                                title="Click to press any key on your keyboard to set as actions toggle shortcut">
                            <i class="fa-solid fa-record-vinyl" :style="isRecording ? 'color: #ef4444; animation: recordingPulse 1s infinite;' : ''"></i>
                            <span x-text="isRecording ? 'Press key now...' : 'Record Key'">Record Key</span>
                        </button>

                        <!-- Clear Button -->
                        <button type="button" 
                                wire:click="resetActionToggleKey"
                                class="shortcut-reset-btn"
                                x-show="currentKey && currentKey !== 'none'"
                                title="Clear shortcut and disable actions toggle keybind">
                            <i class="fa-solid fa-trash-can"></i>
                            <span>Clear</span>
                        </button>
                    </div>
                </div>

                <!-- Full-width Clarification Badge -->
                <div class="settings-clarification-badge" style="margin-top: 6px;">
                    <i class="fa-solid fa-circle-info" style="color: #2563eb; margin-top: 2px;"></i>
                    <span><strong>Clarification:</strong> By default, this is <strong>Unassigned (None)</strong>. When assigned to any key, pressing it will open or dismiss the top Actions quick-access menu.</span>
                </div>
            </div>

            <!-- Notification Center Toggle Shortcut Key Configuration -->
            <div class="settings-block-row"
                 style="border-top: 1px solid var(--border-color, #e2e8f0); padding-top: 18px; margin-top: 14px;"
                 x-data="{
                     isRecording: false,
                     currentKey: @entangle('notificationToggleKey'),
                     startRecording() {
                         this.isRecording = true;
                         const handleKey = (e) => {
                             e.preventDefault();
                             e.stopPropagation();
                             let pressedKey = e.key;
                             if (pressedKey === ' ' || e.code === 'Space') pressedKey = 'Space';
                             if (pressedKey === 'Escape' || pressedKey === 'Esc') pressedKey = 'Escape';
                             $wire.setNotificationToggleKey(pressedKey);
                             this.isRecording = false;
                             window.removeEventListener('keydown', handleKey, true);
                         };
                         window.addEventListener('keydown', handleKey, true);
                         setTimeout(() => {
                             if (this.isRecording) {
                                 this.isRecording = false;
                                 window.removeEventListener('keydown', handleKey, true);
                             }
                         }, 10000);
                     }
                 }">
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap;">
                    <!-- Left Column: Keybind Name and Description -->
                    <div style="flex: 1; min-width: 260px;">
                        <span class="settings-info-title">
                            <i class="fa-solid fa-bell" style="color: #2563eb; margin-right: 8px; font-size: 14px;"></i>
                            Notification Center Toggle
                        </span>
                        <span class="settings-info-desc" style="margin-top: 3px;">
                            Choose or record a keyboard shortcut key to toggle open and close the Notification Center.
                        </span>
                    </div>

                    <!-- Right Column: Buttons centered vertically relative to Name + Description -->
                    <div style="display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap; justify-content: flex-end; flex-shrink: 0;">
                        <!-- Key Badge Display -->
                        <div class="shortcut-badge-container">
                            <span class="shortcut-key-label">Active Key:</span>
                            <kbd class="shortcut-kbd-badge" 
                                 :style="!currentKey || currentKey === 'none' ? 'color: #94a3b8; font-weight: 500;' : ''" 
                                 x-text="!currentKey || currentKey === 'none' ? 'None' : currentKey">{{ empty($notificationToggleKey) ? 'None' : $notificationToggleKey }}</kbd>
                        </div>

                        <!-- Quick Preset Dropdown -->
                        <div class="shortcut-select-wrapper">
                            <select class="shortcut-select-dropdown"
                                    @change="$wire.setNotificationToggleKey($event.target.value)"
                                    :value="!currentKey || currentKey === 'none' ? 'none' : (['n', 'i', 'h', 'F6'].includes(currentKey) ? currentKey : 'custom')">
                                <option value="none">None (Disabled)</option>
                                <option value="n">N Key</option>
                                <option value="i">I Key</option>
                                <option value="h">H Key</option>
                                <option value="F6">F6 Key</option>
                                <option value="custom" x-show="currentKey && currentKey !== 'none' && !['n', 'i', 'h', 'F6'].includes(currentKey)" x-text="'Custom Key (' + (currentKey === ' ' ? 'Space' : currentKey) + ')'">Custom Key ({{ $notificationToggleKey }})</option>
                            </select>
                        </div>

                        <!-- Record Key Button -->
                        <button type="button" 
                                @click="startRecording()" 
                                :class="{ 'shortcut-record-btn--active': isRecording }"
                                class="shortcut-record-btn"
                                title="Click to press any key on your keyboard to set as notification toggle shortcut">
                            <i class="fa-solid fa-record-vinyl" :style="isRecording ? 'color: #ef4444; animation: recordingPulse 1s infinite;' : ''"></i>
                            <span x-text="isRecording ? 'Press key now...' : 'Record Key'">Record Key</span>
                        </button>

                        <!-- Clear Button -->
                        <button type="button" 
                                wire:click="resetNotificationToggleKey"
                                class="shortcut-reset-btn"
                                x-show="currentKey && currentKey !== 'none'"
                                title="Clear shortcut and disable notification toggle keybind">
                            <i class="fa-solid fa-trash-can"></i>
                            <span>Clear</span>
                        </button>
                    </div>
                </div>

                <!-- Full-width Clarification Badge -->
                <div class="settings-clarification-badge" style="margin-top: 6px;">
                    <i class="fa-solid fa-circle-info" style="color: #2563eb; margin-top: 2px;"></i>
                    <span><strong>Clarification:</strong> By default, this is <strong>Unassigned (None)</strong>. When assigned to any key, pressing it will open or dismiss the notifications popover.</span>
                </div>
            </div>

            <!-- Messify Messaging Widget Toggle Shortcut Key Configuration -->
            <div class="settings-block-row"
                 style="border-top: 1px solid var(--border-color, #e2e8f0); padding-top: 18px; margin-top: 14px;"
                 x-data="{
                     isRecording: false,
                     currentKey: @entangle('messifyToggleKey'),
                     startRecording() {
                         this.isRecording = true;
                         const handleKey = (e) => {
                             e.preventDefault();
                             e.stopPropagation();
                             let pressedKey = e.key;
                             if (pressedKey === ' ' || e.code === 'Space') pressedKey = 'Space';
                             if (pressedKey === 'Escape' || pressedKey === 'Esc') pressedKey = 'Escape';
                             $wire.setMessifyToggleKey(pressedKey);
                             this.isRecording = false;
                             window.removeEventListener('keydown', handleKey, true);
                         };
                         window.addEventListener('keydown', handleKey, true);
                         setTimeout(() => {
                             if (this.isRecording) {
                                 this.isRecording = false;
                                 window.removeEventListener('keydown', handleKey, true);
                             }
                         }, 10000);
                     }
                 }">
                <div style="display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap;">
                    <!-- Left Column: Keybind Name and Description -->
                    <div style="flex: 1; min-width: 260px;">
                        <span class="settings-info-title">
                            <i class="fa-solid fa-comment-dots" style="color: #2563eb; margin-right: 8px; font-size: 14px;"></i>
                            Chatify Messaging Widget Toggle
                        </span>
                        <span class="settings-info-desc" style="margin-top: 3px;">
                            Choose or record a keyboard shortcut key to quickly open and minimize the floating Chatify messenger.
                        </span>
                    </div>

                    <!-- Right Column: Buttons centered vertically relative to Name + Description -->
                    <div style="display: inline-flex; align-items: center; gap: 8px; flex-wrap: wrap; justify-content: flex-end; flex-shrink: 0;">
                        <!-- Key Badge Display -->
                        <div class="shortcut-badge-container">
                            <span class="shortcut-key-label">Active Key:</span>
                            <kbd class="shortcut-kbd-badge" 
                                 :style="!currentKey || currentKey === 'none' ? 'color: #94a3b8; font-weight: 500;' : ''" 
                                 x-text="!currentKey || currentKey === 'none' ? 'None' : currentKey">{{ empty($messifyToggleKey) ? 'None' : $messifyToggleKey }}</kbd>
                        </div>

                        <!-- Quick Preset Dropdown -->
                        <div class="shortcut-select-wrapper">
                            <select class="shortcut-select-dropdown"
                                    @change="$wire.setMessifyToggleKey($event.target.value)"
                                    :value="!currentKey || currentKey === 'none' ? 'none' : (['c', 'm', 'j', 'F7'].includes(currentKey) ? currentKey : 'custom')">
                                <option value="none">None (Disabled)</option>
                                <option value="c">C Key</option>
                                <option value="m">M Key</option>
                                <option value="j">J Key</option>
                                <option value="F7">F7 Key</option>
                                <option value="custom" x-show="currentKey && currentKey !== 'none' && !['c', 'm', 'j', 'F7'].includes(currentKey)" x-text="'Custom Key (' + (currentKey === ' ' ? 'Space' : currentKey) + ')'">Custom Key ({{ $messifyToggleKey }})</option>
                            </select>
                        </div>

                        <!-- Record Key Button -->
                        <button type="button" 
                                @click="startRecording()" 
                                :class="{ 'shortcut-record-btn--active': isRecording }"
                                class="shortcut-record-btn"
                                title="Click to press any key on your keyboard to set as Chatify toggle shortcut">
                            <i class="fa-solid fa-record-vinyl" :style="isRecording ? 'color: #ef4444; animation: recordingPulse 1s infinite;' : ''"></i>
                            <span x-text="isRecording ? 'Press key now...' : 'Record Key'">Record Key</span>
                        </button>

                        <!-- Clear Button -->
                        <button type="button" 
                                wire:click="resetMessifyToggleKey"
                                class="shortcut-reset-btn"
                                x-show="currentKey && currentKey !== 'none'"
                                title="Clear shortcut and disable Chatify toggle keybind">
                            <i class="fa-solid fa-trash-can"></i>
                            <span>Clear</span>
                        </button>
                    </div>
                </div>

                <!-- Full-width Clarification Badge -->
                <div class="settings-clarification-badge" style="margin-top: 6px;">
                    <i class="fa-solid fa-circle-info" style="color: #2563eb; margin-top: 2px;"></i>
                    <span><strong>Clarification:</strong> By default, this is <strong>Unassigned (None)</strong>. When assigned to any key, pressing it will expand or minimize the floating Chatify messenger widget from any screen.</span>
                </div>
            </div>
        </div>
    </div>

    <script>
        (function() {
            function getAudioContext() {
                if (!window.__rmsAudioCtx) {
                    const AudioCtx = window.AudioContext || window.webkitAudioContext;
                    if (AudioCtx) {
                        window.__rmsAudioCtx = new AudioCtx();
                    }
                }
                if (window.__rmsAudioCtx && window.__rmsAudioCtx.state === 'suspended') {
                    window.__rmsAudioCtx.resume();
                }
                return window.__rmsAudioCtx;
            }

            window.playRMSTonePreview = function(category, tone) {
                if (category === 'notif' && tone === 'ping-default') {
                    try {
                        const audio = new Audio("{{ asset('sfx/ping-message.mp3') }}");
                        audio.volume = 0.8;
                        const p = audio.play();
                        if (p && typeof p.catch === 'function') {
                            p.catch(function() {
                                synthesizeAudioTone(tone);
                            });
                        }
                        return;
                    } catch (e) {
                        // Fall back to synthesized tone
                    }
                }

                if (category === 'urgent' && (tone === 'urgent-alarm' || tone === 'warning-beep')) {
                    try {
                        const filename = tone === 'warning-beep' ? 'warning-beep.wav' : 'urgent-alarm.wav';
                        const audio = new Audio("{{ asset('sfx') }}/" + filename);
                        audio.volume = 0.85;
                        const p = audio.play();
                        if (p && typeof p.catch === 'function') {
                            p.catch(function() {
                                synthesizeAudioTone(tone);
                            });
                        }
                        return;
                    } catch (e) {}
                }

                synthesizeAudioTone(tone);
            };

            function synthesizeAudioTone(tone) {
                try {
                    const ctx = getAudioContext();
                    if (!ctx) return;
                    const now = ctx.currentTime;

                    if (tone === 'urgent-alarm' || tone === 'siren-alert') {
                        const osc = ctx.createOscillator();
                        const gain = ctx.createGain();
                        osc.type = 'sawtooth';
                        osc.frequency.setValueAtTime(880, now);
                        osc.frequency.exponentialRampToValueAtTime(440, now + 0.15);
                        osc.frequency.exponentialRampToValueAtTime(880, now + 0.3);
                        gain.gain.setValueAtTime(0.28, now);
                        gain.gain.linearRampToValueAtTime(0.01, now + 0.45);
                        osc.connect(gain);
                        gain.connect(ctx.destination);
                        osc.start(now);
                        osc.stop(now + 0.45);
                    } else if (tone === 'warning-beep') {
                        [0, 0.16].forEach(function(delay) {
                            const osc = ctx.createOscillator();
                            const gain = ctx.createGain();
                            osc.type = 'triangle';
                            osc.frequency.setValueAtTime(659.25, now + delay);
                            gain.gain.setValueAtTime(0.28, now + delay);
                            gain.gain.exponentialRampToValueAtTime(0.01, now + delay + 0.12);
                            osc.connect(gain);
                            gain.connect(ctx.destination);
                            osc.start(now + delay);
                            osc.stop(now + delay + 0.12);
                        });
                    } else if (tone === 'radar-pulse') {
                        const osc = ctx.createOscillator();
                        const gain = ctx.createGain();
                        osc.type = 'sine';
                        osc.frequency.setValueAtTime(1046.5, now);
                        gain.gain.setValueAtTime(0.35, now);
                        gain.gain.exponentialRampToValueAtTime(0.001, now + 0.35);
                        osc.connect(gain);
                        gain.connect(ctx.destination);
                        osc.start(now);
                        osc.stop(now + 0.35);
                    } else if (tone === 'chime-soft') {
                        [523.25, 659.25, 783.99].forEach(function(freq, i) {
                            const osc = ctx.createOscillator();
                            const gain = ctx.createGain();
                            osc.type = 'sine';
                            osc.frequency.setValueAtTime(freq, now + (i * 0.08));
                            gain.gain.setValueAtTime(0.22, now + (i * 0.08));
                            gain.gain.exponentialRampToValueAtTime(0.001, now + (i * 0.08) + 0.35);
                            osc.connect(gain);
                            gain.connect(ctx.destination);
                            osc.start(now + (i * 0.08));
                            osc.stop(now + (i * 0.08) + 0.35);
                        });
                    } else if (tone === 'bell-ding') {
                        const osc = ctx.createOscillator();
                        const gain = ctx.createGain();
                        osc.type = 'sine';
                        osc.frequency.setValueAtTime(987.77, now);
                        gain.gain.setValueAtTime(0.3, now);
                        gain.gain.exponentialRampToValueAtTime(0.001, now + 0.5);
                        osc.connect(gain);
                        gain.connect(ctx.destination);
                        osc.start(now);
                        osc.stop(now + 0.5);
                    } else if (tone === 'bubble-pop') {
                        const osc = ctx.createOscillator();
                        const gain = ctx.createGain();
                        osc.type = 'sine';
                        osc.frequency.setValueAtTime(400, now);
                        osc.frequency.exponentialRampToValueAtTime(1200, now + 0.08);
                        gain.gain.setValueAtTime(0.3, now);
                        gain.gain.exponentialRampToValueAtTime(0.01, now + 0.1);
                        osc.connect(gain);
                        gain.connect(ctx.destination);
                        osc.start(now);
                        osc.stop(now + 0.1);
                    } else {
                        const osc = ctx.createOscillator();
                        const gain = ctx.createGain();
                        osc.type = 'sine';
                        osc.frequency.setValueAtTime(800, now);
                        gain.gain.setValueAtTime(0.28, now);
                        gain.gain.exponentialRampToValueAtTime(0.01, now + 0.2);
                        osc.connect(gain);
                        gain.connect(ctx.destination);
                        osc.start(now);
                        osc.stop(now + 0.2);
                    }
                } catch(e) {
                    console.warn('Audio tone play error:', e);
                }
            }
        })();
    </script>
</div>


