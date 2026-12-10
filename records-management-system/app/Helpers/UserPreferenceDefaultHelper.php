<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class UserPreferenceDefaultHelper
{
    private const CACHE_PREFIX = 'sys_setting:user_pref_default:';
    private const DISABLED_CACHE_PREFIX = 'sys_setting:user_pref_disabled:';
    private const DISABLED_SETTING_PREFIX = 'pref_disabled_';

    public const THEME_DEFAULT_KEY = 'pref_default_theme';
    public const DARK_MODE_DISABLED_KEY = 'pref_disabled_dark_mode';
    public const LIGHT_MODE_DISABLED_KEY = 'pref_disabled_light_mode';
    private const THEME_DEFAULT_CACHE_KEY = 'sys_setting:pref_default_theme';
    private const DARK_MODE_DISABLED_CACHE_KEY = 'sys_setting:pref_disabled_dark_mode';
    private const LIGHT_MODE_DISABLED_CACHE_KEY = 'sys_setting:pref_disabled_light_mode';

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
     * Resolve the active system settings table name.
     */
    private static function settingsTable(): ?string
    {
        return Schema::hasTable('sys_system_settings')
            ? 'sys_system_settings'
            : (Schema::hasTable('system_settings') ? 'system_settings' : null);
    }

    /**
     * Whether a preference feature has been administratively disabled/locked system-wide
     * (e.g., due to a bug). When disabled, users cannot turn the feature on in Profile Settings
     * and the feature evaluates as off everywhere.
     */
    public static function isFeatureDisabled(string $column): bool
    {
        $defs = self::definitions();
        if (! isset($defs[$column])) {
            return false;
        }

        $settingKey = self::DISABLED_SETTING_PREFIX . $column;

        try {
            return (bool) Cache::remember(self::DISABLED_CACHE_PREFIX . $column, 300, function () use ($settingKey): bool {
                $table = self::settingsTable();
                if (! $table) {
                    return false;
                }

                $value = DB::table($table)->where('key', $settingKey)->value('value');
                if ($value === null) {
                    return false;
                }

                return $value === 'true' || $value === '1';
            });
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Administratively disable (lock off) or re-enable a preference feature system-wide.
     */
    public static function setFeatureDisabled(string $column, bool $disabled): void
    {
        $defs = self::definitions();
        if (! isset($defs[$column])) {
            throw new \InvalidArgumentException("Unsupported user preference column: {$column}");
        }

        $table = self::settingsTable();
        if ($table) {
            DB::table($table)->updateOrInsert(
                ['key' => self::DISABLED_SETTING_PREFIX . $column],
                [
                    'value'      => $disabled ? 'true' : 'false',
                    'updated_at' => now(),
                ]
            );
        }

        self::clearCache($column);
    }

    /**
     * Map of all preference columns to their system-wide disabled/locked state.
     *
     * @return array<string, bool>
     */
    public static function disabledFeatureMap(): array
    {
        $map = [];
        foreach (array_keys(self::definitions()) as $col) {
            $map[$col] = self::isFeatureDisabled($col);
        }
        return $map;
    }

    /**
     * Get the system default theme ('light' or 'dark').
     */
    public static function getDefaultTheme(): string
    {
        try {
            $theme = (string) Cache::remember(self::THEME_DEFAULT_CACHE_KEY, 300, function (): string {
                $table = self::settingsTable();
                if (! $table) {
                    return 'light';
                }

                $value = DB::table($table)->where('key', self::THEME_DEFAULT_KEY)->value('value');
                return in_array($value, ['light', 'dark'], true) ? $value : 'light';
            });
        } catch (\Throwable) {
            $theme = 'light';
        }

        return in_array($theme, ['light', 'dark'], true) ? $theme : 'light';
    }

    /**
     * Save the system default theme ('light' or 'dark').
     */
    public static function setDefaultTheme(string $theme): void
    {
        $theme = in_array($theme, ['light', 'dark'], true) ? $theme : 'light';

        $table = self::settingsTable();
        if ($table) {
            DB::table($table)->updateOrInsert(
                ['key' => self::THEME_DEFAULT_KEY],
                [
                    'value'      => $theme,
                    'updated_at' => now(),
                ]
            );
        }

        self::clearThemeCache();
    }

    /**
     * Whether Dark Mode is administratively disabled system-wide.
     */
    public static function isDarkModeDisabled(): bool
    {
        try {
            return (bool) Cache::remember(self::DARK_MODE_DISABLED_CACHE_KEY, 300, function (): bool {
                $table = self::settingsTable();
                if (! $table) {
                    return false;
                }

                $value = DB::table($table)->where('key', self::DARK_MODE_DISABLED_KEY)->value('value');
                return $value === 'true' || $value === '1';
            });
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Whether Light Mode is administratively disabled system-wide.
     */
    public static function isLightModeDisabled(): bool
    {
        try {
            return (bool) Cache::remember(self::LIGHT_MODE_DISABLED_CACHE_KEY, 300, function (): bool {
                $table = self::settingsTable();
                if (! $table) {
                    return false;
                }

                $value = DB::table($table)->where('key', self::LIGHT_MODE_DISABLED_KEY)->value('value');
                return $value === 'true' || $value === '1';
            });
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * Disable or re-enable Dark Mode system-wide.
     * Disabling Dark Mode automatically re-enables Light Mode so a valid theme always remains active.
     */
    public static function setDarkModeDisabled(bool $disabled): void
    {
        $table = self::settingsTable();
        if ($table) {
            DB::table($table)->updateOrInsert(
                ['key' => self::DARK_MODE_DISABLED_KEY],
                [
                    'value'      => $disabled ? 'true' : 'false',
                    'updated_at' => now(),
                ]
            );

            if ($disabled) {
                DB::table($table)->updateOrInsert(
                    ['key' => self::LIGHT_MODE_DISABLED_KEY],
                    [
                        'value'      => 'false',
                        'updated_at' => now(),
                    ]
                );
            }
        }

        self::clearThemeCache();
    }

    /**
     * Disable or re-enable Light Mode system-wide.
     * Disabling Light Mode automatically re-enables Dark Mode so a valid theme always remains active.
     */
    public static function setLightModeDisabled(bool $disabled): void
    {
        $table = self::settingsTable();
        if ($table) {
            DB::table($table)->updateOrInsert(
                ['key' => self::LIGHT_MODE_DISABLED_KEY],
                [
                    'value'      => $disabled ? 'true' : 'false',
                    'updated_at' => now(),
                ]
            );

            if ($disabled) {
                DB::table($table)->updateOrInsert(
                    ['key' => self::DARK_MODE_DISABLED_KEY],
                    [
                        'value'      => 'false',
                        'updated_at' => now(),
                    ]
                );
            }
        }

        self::clearThemeCache();
    }

    /**
     * Returns the forced theme ('light' or 'dark') when one mode is disabled, or null if both are allowed.
     */
    public static function forcedTheme(): ?string
    {
        if (self::isDarkModeDisabled()) {
            return 'light';
        }
        if (self::isLightModeDisabled()) {
            return 'dark';
        }
        return null;
    }

    /**
     * Resolve the effective theme given a user's preferred theme, honoring any system-wide lock.
     */
    public static function resolveTheme(?string $preferred = null): string
    {
        $forced = self::forcedTheme();
        if ($forced !== null) {
            return $forced;
        }

        if (in_array($preferred, ['light', 'dark'], true)) {
            return $preferred;
        }

        return self::getDefaultTheme();
    }

    /**
     * Apply a theme ('light' or 'dark') to ALL user accounts and set it as the system default.
     */
    public static function applyThemeToAllUsers(string $theme): int
    {
        $theme = in_array($theme, ['light', 'dark'], true) ? $theme : 'light';
        self::setDefaultTheme($theme);

        $personalTable = Schema::hasTable('sys_personal_settings')
            ? 'sys_personal_settings'
            : (Schema::hasTable('personal_settings') ? 'personal_settings' : null);

        if (! $personalTable || ! Schema::hasColumn($personalTable, 'theme')) {
            return 0;
        }

        return (int) DB::table($personalTable)->update([
            'theme'      => $theme,
            'updated_at' => now(),
        ]);
    }

    /**
     * Clear cached theme default and lock settings.
     */
    public static function clearThemeCache(): void
    {
        try {
            Cache::forget(self::THEME_DEFAULT_CACHE_KEY);
            Cache::forget(self::DARK_MODE_DISABLED_CACHE_KEY);
            Cache::forget(self::LIGHT_MODE_DISABLED_CACHE_KEY);
        } catch (\Throwable) {
            // Ignore cache driver failures
        }
    }

    /**
     * Clear cached default and disabled-lock state for one or all preferences.
     */
    public static function clearCache(?string $column = null): void
    {
        try {
            if ($column === null) {
                UiScalingHelper::clearCache();
                SiteGuideHelper::clearCache();
                self::clearThemeCache();
                foreach (array_keys(self::definitions()) as $col) {
                    Cache::forget(self::CACHE_PREFIX . $col);
                    Cache::forget(self::DISABLED_CACHE_PREFIX . $col);
                }
                return;
            }

            Cache::forget(self::DISABLED_CACHE_PREFIX . $column);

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
