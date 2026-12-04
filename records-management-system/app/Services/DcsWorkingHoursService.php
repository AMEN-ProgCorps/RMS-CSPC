<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Independent Working Hours restriction service for the Document Control System (DCS).
 * Separate from DTS working hours so Admin can configure DCS processing windows independently.
 */
class DcsWorkingHoursService
{
    public const KEY_ENABLED = 'dcs_working_hours_enabled';
    public const KEY_START = 'dcs_working_hours_start';
    public const KEY_END = 'dcs_working_hours_end';
    public const KEY_DAYS = 'dcs_working_hours_days';

    private const CACHE_KEY = 'sys_setting:dcs_working_hours_config';

    /**
     * @return array{enabled: bool, start: string, end: string, days: string}
     */
    public static function config(): array
    {
        try {
            return Cache::remember(self::CACHE_KEY, 120, function (): array {
                if (! Schema::hasTable('sys_system_settings')) {
                    return [
                        'enabled' => false,
                        'start' => '08:00',
                        'end' => '17:00',
                        'days' => 'mon-fri',
                    ];
                }

                $rows = DB::table('sys_system_settings')
                    ->whereIn('key', [self::KEY_ENABLED, self::KEY_START, self::KEY_END, self::KEY_DAYS])
                    ->pluck('value', 'key');

                $start = trim((string) ($rows[self::KEY_START] ?? '08:00'));
                $end = trim((string) ($rows[self::KEY_END] ?? '17:00'));
                $days = trim((string) ($rows[self::KEY_DAYS] ?? 'mon-fri'));

                return [
                    'enabled' => ($rows[self::KEY_ENABLED] ?? 'false') === 'true',
                    'start' => preg_match('/^\d{2}:\d{2}$/', $start) ? $start : '08:00',
                    'end' => preg_match('/^\d{2}:\d{2}$/', $end) ? $end : '17:00',
                    'days' => in_array($days, ['mon-fri', 'all'], true) ? $days : 'mon-fri',
                ];
            });
        } catch (\Throwable) {
            return [
                'enabled' => false,
                'start' => '08:00',
                'end' => '17:00',
                'days' => 'mon-fri',
            ];
        }
    }

    public static function clearCache(): void
    {
        try {
            Cache::forget(self::CACHE_KEY);
        } catch (\Throwable) {
            // Non-fatal.
        }
    }

    public static function isEnabled(): bool
    {
        return self::config()['enabled'];
    }

    public static function isWithinWorkingHours(?Carbon $time = null): bool
    {
        $cfg = self::config();
        if (! $cfg['enabled']) {
            return true;
        }

        $now = ($time ? $time->copy() : now('Asia/Manila'))->timezone('Asia/Manila');

        if ($cfg['days'] === 'mon-fri' && $now->isWeekend()) {
            return false;
        }

        [$sh, $sm] = array_map('intval', explode(':', $cfg['start']));
        [$eh, $em] = array_map('intval', explode(':', $cfg['end']));

        $currentMinutes = ($now->hour * 60) + $now->minute;
        $startMinutes = ($sh * 60) + $sm;
        $endMinutes = ($eh * 60) + $em;

        if ($endMinutes <= $startMinutes) {
            return true;
        }

        return $currentMinutes >= $startMinutes && $currentMinutes < $endMinutes;
    }

    public static function isRestrictedNow(): bool
    {
        return self::isEnabled() && ! self::isWithinWorkingHours();
    }

    public static function windowLabel(): string
    {
        $cfg = self::config();
        try {
            $startLabel = Carbon::createFromFormat('H:i', $cfg['start'])->format('g:i A');
            $endLabel = Carbon::createFromFormat('H:i', $cfg['end'])->format('g:i A');
        } catch (\Throwable) {
            $startLabel = $cfg['start'];
            $endLabel = $cfg['end'];
        }
        $daysLabel = $cfg['days'] === 'all' ? 'All Days' : 'Monday – Friday';

        return "{$startLabel} to {$endLabel} ({$daysLabel})";
    }

    public static function restrictionMessage(): string
    {
        return 'DCS document submissions and processing are only available during working hours: '
            . self::windowLabel()
            . '. You may still view documents and reports.';
    }
}
