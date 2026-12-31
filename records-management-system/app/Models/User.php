<?php

namespace App\Models;

use App\Helpers\DcsDatabaseColumns;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\HasOneThrough;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use App\Models\role_permission;
use App\Models\role_list;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    /**
     * Explicitly point to your custom table name.
     */
    protected $table = 'sys_account';

    /**
     * Since your schema uses 'id' via increments(), it defaults to auto-incrementing.
     * However, we disable standard 'created_at' and 'updated_at' timestamps 
     * because you have custom 'date_created' and 'date_updated' columns.
     */
    public $timestamps = false;

    /**
     * The attributes that are mass assignable.
     * Match these exactly with your 'account' table columns.
     */
    protected $fillable = [
        'username',
        'password',
        'account_status',
        'account_role',
        'account_active',
        'date_created',
        'date_updated',
    ];

    /**
     * The attributes that should be hidden for serialization.
     */
    protected $hidden = [
        'password',
    ];

    /**
     * The attributes that should be cast.
     */
    protected $casts = [
        'password' => 'hashed',
        'account_active' => 'boolean',
        'account_status' => 'integer',
        'account_role' => 'integer',
        'date_created' => 'datetime',
        'date_updated' => 'datetime',
    ];
    /**
     * Accessor for account_id alias (maps to the primary key id).
     */
    public function getAccountIdAttribute()
    {
        return $this->id;
    }

    public function getEmailAttribute(): ?string
    {
        return $this->details?->email;
    }

    public function getFirstNameAttribute(): ?string
    {
        return $this->details?->first_name;
    }

    public function getLastNameAttribute(): ?string
    {
        return $this->details?->last_name;
    }

    public function isOfficeHead(): bool
    {
        return (bool) ($this->details?->is_office_head ?? false);
    }

    public function positionTitle(): ?string
    {
        $pos = trim((string) ($this->details?->position ?? ''));
        return $pos !== '' ? $pos : null;
    }

    public function officeId(): ?int
    {
        return $this->details?->office_id ? (int) $this->details->office_id : null;
    }

    public function officeCode(): ?string
    {
        return $this->details?->office?->office_code ?: null;
    }

    public function details(): HasOne
    {
        return $this->hasOne(AccountDetail::class, 'account_id');
    }

    public function personalSetting(): HasOne
    {
        return $this->hasOne(PersonalSetting::class, 'user', 'id');
    }

    public function autoOpenChat(): bool
    {
        if (\App\Helpers\UserPreferenceDefaultHelper::isFeatureDisabled('auto_open_chat')) {
            return false;
        }
        $setting = $this->personalSetting;
        if ($setting && $setting->auto_open_chat !== null) {
            return (bool) $setting->auto_open_chat;
        }
        return \App\Helpers\UserPreferenceDefaultHelper::getDefault('auto_open_chat');
    }

    public function notificationSoundAlert(): bool
    {
        if (\App\Helpers\UserPreferenceDefaultHelper::isFeatureDisabled('notification_sound_alert')) {
            return false;
        }
        $setting = $this->personalSetting;
        if ($setting && $setting->notification_sound_alert !== null) {
            return (bool) $setting->notification_sound_alert;
        }
        return \App\Helpers\UserPreferenceDefaultHelper::getDefault('notification_sound_alert');
    }

    public function urgentSoundAlert(): bool
    {
        if (\App\Helpers\UserPreferenceDefaultHelper::isFeatureDisabled('urgent_sound_alert')) {
            return false;
        }
        $setting = $this->personalSetting;
        if ($setting && $setting->urgent_sound_alert !== null) {
            return (bool) $setting->urgent_sound_alert;
        }
        return \App\Helpers\UserPreferenceDefaultHelper::getDefault('urgent_sound_alert');
    }

    public function notificationSoundTone(): string
    {
        $setting = $this->personalSetting;
        return !empty($setting?->notification_sound_tone) ? $setting->notification_sound_tone : 'ping-default';
    }

    public function urgentSoundTone(): string
    {
        $setting = $this->personalSetting;
        return !empty($setting?->urgent_sound_tone) ? $setting->urgent_sound_tone : 'urgent-alarm';
    }

    public function popoutNotifications(): bool
    {
        if (\App\Helpers\UserPreferenceDefaultHelper::isFeatureDisabled('enable_popout_notifications')) {
            return false;
        }
        $setting = $this->personalSetting;
        if ($setting && $setting->enable_popout_notifications !== null) {
            return (bool) $setting->enable_popout_notifications;
        }
        return \App\Helpers\UserPreferenceDefaultHelper::getDefault('enable_popout_notifications');
    }

    /**
     * Array of notification type keys that the user has muted/filtered out from pings.
     *
     * @return array<int, string>
     */
    public function mutedNotificationTypes(): array
    {
        $setting = $this->personalSetting;
        if (!$setting || empty($setting->muted_notification_types) || !is_array($setting->muted_notification_types)) {
            return [];
        }
        return array_values(array_filter($setting->muted_notification_types, 'is_string'));
    }

    /**
     * Check if a specific notification type or category is muted by the user.
     */
    public function isNotificationMuted(string $type): bool
    {
        return in_array($type, $this->mutedNotificationTypes(), true);
    }

    public function enableTopTabs(): bool
    {
        if (\App\Helpers\UserPreferenceDefaultHelper::isFeatureDisabled('enable_top_tabs')) {
            return false;
        }
        $setting = $this->personalSetting;
        if ($setting && $setting->enable_top_tabs !== null) {
            return (bool) $setting->enable_top_tabs;
        }
        return \App\Helpers\UserPreferenceDefaultHelper::getDefault('enable_top_tabs');
    }

    public function showSiteGuides(): bool
    {
        if (\App\Helpers\UserPreferenceDefaultHelper::isFeatureDisabled('show_site_guides')) {
            return false;
        }
        return \App\Helpers\SiteGuideHelper::isEnabledForUser($this);
    }

    public function uiResponsiveScaling(): bool
    {
        if (\App\Helpers\UserPreferenceDefaultHelper::isFeatureDisabled('ui_responsive_scaling')) {
            return false;
        }
        $setting = $this->personalSetting;
        return $setting ? (bool)($setting->ui_responsive_scaling ?? true) : true;
    }

    public function theme(): string
    {
        $forced = \App\Helpers\UserPreferenceDefaultHelper::forcedTheme();
        if ($forced !== null) {
            return $forced;
        }

        $setting = $this->personalSetting;
        if ($setting && !empty($setting->theme)) {
            return \App\Helpers\UserPreferenceDefaultHelper::resolveTheme($setting->theme);
        }
        if (request()->cookie('dark_mode') === 'enabled' || request()->cookie('rms_theme') === 'dark') {
            return \App\Helpers\UserPreferenceDefaultHelper::resolveTheme('dark');
        }
        return \App\Helpers\UserPreferenceDefaultHelper::getDefaultTheme();
    }

    public function modalCloseKey(): ?string
    {
        $setting = $this->personalSetting;
        if (!$setting) return 'Escape';
        if ($setting->modal_close_key === 'none') return null;
        return $setting->modal_close_key;
    }

    public function sidebarToggleKey(): ?string
    {
        $setting = $this->personalSetting;
        return $setting ? $setting->sidebar_toggle_key : null;
    }

    public function actionToggleKey(): ?string
    {
        $setting = $this->personalSetting;
        return $setting ? $setting->action_toggle_key : null;
    }

    public function notificationToggleKey(): ?string
    {
        $setting = $this->personalSetting;
        return $setting ? $setting->notification_toggle_key : null;
    }

    public function messifyToggleKey(): ?string
    {
        $setting = $this->personalSetting;
        return $setting ? $setting->messify_toggle_key : null;
    }

    /** @return array<string, bool> */
    public function dcsDbVisibleGroups(): array
    {
        // System-wide visibility from Admin Settings → Document Control (DCS).
        return DcsDatabaseColumns::systemVisibleGroups();
    }

    public function followScrollEnabled(): bool
    {
        if (\App\Helpers\UserPreferenceDefaultHelper::isFeatureDisabled('follow_scroll_enabled')) {
            return false;
        }
        $setting = $this->personalSetting;
        if ($setting && $setting->follow_scroll_enabled !== null) {
            return (bool) $setting->follow_scroll_enabled;
        }
        return \App\Helpers\UserPreferenceDefaultHelper::getDefault('follow_scroll_enabled');
    }

    public function followScrollSide(): bool
    {
        $setting = $this->personalSetting;
        return $setting ? (bool)($setting->follow_scroll_side ?? true) : true;
    }

    public function followScrollVertical(): bool
    {
        $setting = $this->personalSetting;
        return $setting ? (bool)($setting->follow_scroll_vertical ?? false) : false;
    }

    public function permissions(): HasOneThrough
    {
        return $this->hasOneThrough(
            role_permission::class,
            role_list::class,
            'id',           // Foreign key on condition_key table (condition_key.id)
            'key_id',       // Foreign key on condition_details table (condition_details.key_id)
            'account_role', // Local key on account table (account.account_role)
            'modifier_key'  // Local key on condition_key table (condition_key.modifier_key)
        );
    }
}