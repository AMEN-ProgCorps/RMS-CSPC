<?php

namespace App\Helpers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class UiScalingHelper
{
    public const SETTING_KEY = 'ui_responsive_scaling_enabled';
    private const CACHE_KEY = 'sys_setting:ui_responsive_scaling_enabled';

    /**
     * Whether responsive desktop viewport auto-scaling is enabled in System Settings.
     * Defaults to true when not yet explicitly stored.
     */
    public static function isEnabled(): bool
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
     * Whether responsive viewport auto-scaling is active for a specific user.
     * Admin System Settings acts as the master switch; when enabled, each user
     * can still disable it in their Personal Preferences (/profile/settings).
     */
    public static function isEnabledForUser(?\App\Models\User $user = null): bool
    {
        if (! self::isEnabled() || UserPreferenceDefaultHelper::isFeatureDisabled('ui_responsive_scaling')) {
            return false;
        }

        if ($user) {
            return $user->uiResponsiveScaling();
        }

        return true;
    }

    /**
     * Clear the cached responsive scaling setting after an admin update.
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
