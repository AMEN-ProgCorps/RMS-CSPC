<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class UserPreferenceDefaultHelper
{
    private const CACHE_PREFIX = 'sys_setting:user_pref_default:';

    /**
     * Supported non-keybind boolean user preferences.
     *
     * @return array<string, array{setting_key: string, default: bool, label: string, description: string}>
     */
    public static function definitions(): array
    {
        return [
            'ui_responsive_scaling' => [
                'setting_key' => UiScalingHelper::SETTING_KEY,
                'default'     => true,
                'label'       => 'Responsive Viewport Auto-Scaling',
                'description' => 'Master switch for automatic desktop interface and font scaling on smaller laptop/desktop screens (e.g., 1366×768, 1440×900) to match the 1920×1080 layout. Automatically disabled on phones, tablets, and print views.',
            ],
            'show_site_guides' => [
                'setting_key' => SiteGuideHelper::SETTING_KEY,
                'default'     => true,
                'label'       => 'Sites (Form Section Guides)',
                'description' => 'Controls whether numbered form section headers and helper guides (e.g., Control Number, Requestor Information, Document Details) are shown on transaction creation forms.',
            ],
            'enable_top_tabs' => [
                'setting_key' => 'pref_default_enable_top_tabs',
                'default'     => true,
                'label'       => 'Top Navigation Tabs',
                'description' => 'Displays horizontal quick-toggle tabs above views for fast section switching across Admin Console, DTS, RDP, and DCS.',
            ],
            'auto_open_chat' => [
                'setting_key' => 'pref_default_auto_open_chat',
                'default'     => true,
                'label'       => 'Auto-Open Messify Chat on Login',
                'description' => 'Automatically opens the Messify chat widget when a user signs in to the system.',
            ],
            'enable_popout_notifications' => [
                'setting_key' => 'pref_default_enable_popout_notifications',
                'default'     => true,
                'label'       => 'Popout Overlay Notifications',
                'description' => 'Shows floating toast/popout alerts when new notifications or transaction updates arrive.',
            ],
            'notification_sound_alert' => [
                'setting_key' => 'pref_default_notification_sound_alert',
                'default'     => true,
                'label'       => 'Notification Sound Alerts (SFX)',
                'description' => 'Plays an audio chime when regular system or transaction notifications are received.',
            ],
            'urgent_sound_alert' => [
                'setting_key' => 'pref_default_urgent_sound_alert',
                'default'     => true,
                'label'       => 'Urgent Notice Sound Alerts',
                'description' => 'Plays a distinct alert tone for high-priority and urgent transaction notices.',
            ],
            'follow_scroll_enabled' => [
                'setting_key' => 'pref_default_follow_scroll_enabled',
                'default'     => false,
                'label'       => 'Universal Edge Follow Scroll',
                'description' => 'Enables automatic scrolling when hovering the cursor near the edges of wide tables and pages.',
            ],
        ];
    }

    /**
     * Get the system default boolean value for a preference column.
     */
    public static function getDefault(string $column): bool
    {
        $defs = self::definitions();
        if (! isset($defs[$column])) {
            return false;
        }

        if ($column === 'ui_responsive_scaling') {
            return UiScalingHelper::isEnabled();
        }
        if ($column === 'show_site_guides') {
            return SiteGuideHelper::isDefaultEnabled();
        }

        $settingKey = $defs[$column]['setting_key'];
        $fallback = $defs[$column]['default'];

        try {
            return (bool) Cache::remember(self::CACHE_PREFIX . $column, 300, function () use ($settingKey, $fallback): bool {
                $table = Schema::hasTable('sys_system_settings')
                    ? 'sys_system_settings'
                    : (Schema::hasTable('system_settings') ? 'system_settings' : null);

                if (! $table) {
                    return $fallback;
                }

                $value = DB::table($table)->where('key', $settingKey)->value('value');
                if ($value === null) {
                    return $fallback;
                }

                return $value !== 'false' && $value !== '0';
            });
        } catch (\Throwable) {
            return $fallback;
        }
    }

    /**
     * Save the system default boolean value for a preference column.
     */
    public static function setDefault(string $column, bool $enabled): void
    {
        $defs = self::definitions();
        if (! isset($defs[$column])) {
            return;
        }

        $table = Schema::hasTable('sys_system_settings')
            ? 'sys_system_settings'
            : (Schema::hasTable('system_settings') ? 'system_settings' : null);

        if ($table) {
            DB::table($table)->updateOrInsert(
                ['key' => $defs[$column]['setting_key']],
                [
                    'value'      => $enabled ? 'true' : 'false',
                    'updated_at' => now(),
                ]
            );
        }

        self::clearCache($column);
    }

    /**
     * Apply enabled/disabled state to ALL user accounts (updates default + all sys_personal_settings rows).
     */
    public static function applyToAllUsers(string $column, bool $enabled): int
    {
        $defs = self::definitions();
        if (! isset($defs[$column])) {
            throw new \InvalidArgumentException("Unsupported user preference column: {$column}");
        }

        self::setDefault($column, $enabled);

        $personalTable = Schema::hasTable('sys_personal_settings')
            ? 'sys_personal_settings'
            : (Schema::hasTable('personal_settings') ? 'personal_settings' : null);

        if (! $personalTable || ! Schema::hasColumn($personalTable, $column)) {
            return 0;
        }

        return (int) DB::table($personalTable)->update([
            $column      => $enabled,
            'updated_at' => now(),
        ]);
    }

    /**
     * Clear cached default for one or all preferences.
     */
    public static function clearCache(?string $column = null): void
    {
        try {
            if ($column === null) {
                UiScalingHelper::clearCache();
                SiteGuideHelper::clearCache();
                foreach (array_keys(self::definitions()) as $col) {
                    Cache::forget(self::CACHE_PREFIX . $col);
                }
                return;
            }

            if ($column === 'ui_responsive_scaling') {
                UiScalingHelper::clearCache();
            } elseif ($column === 'show_site_guides') {
                SiteGuideHelper::clearCache();
            } else {
                Cache::forget(self::CACHE_PREFIX . $column);
            }
        } catch (\Throwable) {
            // Ignore cache driver failures
        }
    }
}
