<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SiteGuideHelper
{
    public const SETTING_KEY = 'site_guides_default_enabled';
    private const CACHE_KEY = 'sys_setting:site_guides_default_enabled';

    /**
     * Whether Site Section Guides are enabled by default in Admin System Settings.
     * Defaults to true when not yet explicitly stored.
     */
    public static function isDefaultEnabled(): bool
    {
        try {
            return (bool) Cache::remember(self::CACHE_KEY, 300, function (): bool {
                $table = Schema::hasTable('sys_system_settings')
                    ? 'sys_system_settings'
                    : (Schema::hasTable('system_settings') ? 'system_settings' : null);

                if (! $table) {
                    return true;
                }

                $value = DB::table($table)
                    ->where('key', self::SETTING_KEY)
                    ->value('value');

                if ($value === null) {
                    return true;
                }

                return $value !== 'false' && $value !== '0';
            });
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * Whether Site Section Guides are enabled for a specific user (or current auth user).
     * Uses the user's personal preference if explicitly set; otherwise inherits the Admin default.
     */
    public static function isEnabledForUser(?\App\Models\User $user = null): bool
    {
        if (UserPreferenceDefaultHelper::isFeatureDisabled('show_site_guides')) {
            return false;
        }

        $user = $user ?: Auth::user();

        if ($user) {
            try {
                $setting = $user->personalSetting;
                if ($setting && $setting->show_site_guides !== null) {
                    return (bool) $setting->show_site_guides;
                }
            } catch (\Throwable) {
                // Fall back to system default if column/table is not migrated yet
            }
        }

        return self::isDefaultEnabled();
    }

    /**
     * Save the default setting in Admin System Settings.
     */
    public static function setDefaultEnabled(bool $enabled): void
    {
        $table = Schema::hasTable('sys_system_settings')
            ? 'sys_system_settings'
            : (Schema::hasTable('system_settings') ? 'system_settings' : null);

        if ($table) {
            DB::table($table)->updateOrInsert(
                ['key' => self::SETTING_KEY],
                [
                    'value' => $enabled ? 'true' : 'false',
                    'updated_at' => now(),
                ]
            );
        }

        self::clearCache();
    }

    /**
     * Apply enabled/disabled state to ALL users (updates default + all existing personal settings rows).
     */
    public static function applyToAllUsers(bool $enabled): int
    {
        self::setDefaultEnabled($enabled);

        $personalTable = Schema::hasTable('sys_personal_settings')
            ? 'sys_personal_settings'
            : (Schema::hasTable('personal_settings') ? 'personal_settings' : null);

        if (! $personalTable || ! Schema::hasColumn($personalTable, 'show_site_guides')) {
            return 0;
        }

        return (int) DB::table($personalTable)->update([
            'show_site_guides' => $enabled,
            'updated_at' => now(),
        ]);
    }

    /**
     * Clear the cached default setting after an admin update.
     */
    public static function clearCache(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable) {
            // Ignore cache driver failures
        }
    }
}
