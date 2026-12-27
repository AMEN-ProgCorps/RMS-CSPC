<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Independent Working Hours restriction service for the Document Control System (DCS).
 * Supports customizable start/end times, customizable active days of the week,
 * non-blocking after-hours intake hints, and deferred RFIU notifications until the next working day.
 */
class DcsWorkingHoursService
{
    public const KEY_ENABLED = 'dcs_working_hours_enabled';
    public const KEY_START = 'dcs_working_hours_start';
    public const KEY_END = 'dcs_working_hours_end';
    public const KEY_DAYS = 'dcs_working_hours_days';
    public const KEY_DEFERRED_NOTIFS = 'dcs_deferred_rfiu_notifications';

    private const CACHE_KEY = 'sys_setting:dcs_working_hours_config:v3';

    /** @var array{enabled: bool, start: string, end: string, days: string, active_days: list<int>}|null */
    private static ?array $configMemo = null;

    /** @var array<string, bool>|null */
    private static ?array $nonWorkingDatesMemo = null;

    /** @var array<int, string> */
    private const DAY_SHORT = [
        1 => 'Mon',
        2 => 'Tue',
        3 => 'Wed',
        4 => 'Thu',
        5 => 'Fri',
        6 => 'Sat',
        7 => 'Sun',
    ];

    /**
     * Parse stored days string ('mon-fri', 'all', or '1,2,3,4,5') into sorted ISO weekday ints (1=Mon..7=Sun).
     *
     * @return list<int>
     */
    public static function parseActiveDays(string $raw): array
    {
        $raw = strtolower(trim($raw));
        if ($raw === 'all') {
            return [1, 2, 3, 4, 5, 6, 7];
        }
        if ($raw === '' || $raw === 'mon-fri') {
            return [1, 2, 3, 4, 5];
        }
        $parts = array_filter(array_map('trim', explode(',', $raw)), fn ($v) => ctype_digit($v));
        $days = array_values(array_unique(array_filter(array_map('intval', $parts), fn ($d) => $d >= 1 && $d <= 7)));
        sort($days);

        return $days !== [] ? $days : [1, 2, 3, 4, 5];
    }

    /**
     * Format ISO weekday array into a clean human-readable label.
     *
     * @param  list<int>  $days
     */
    public static function formatActiveDays(array $days): string
    {
        $days = array_values(array_unique(array_filter(array_map('intval', $days), fn ($d) => $d >= 1 && $d <= 7)));
        sort($days);
        if ($days === [1, 2, 3, 4, 5, 6, 7]) {
            return 'All 7 Days';
        }
        if ($days === [1, 2, 3, 4, 5]) {
            return 'Monday – Friday';
        }
        if ($days === [1, 2, 3, 4, 5, 6]) {
            return 'Monday – Saturday';
        }
        if ($days === []) {
            return 'Monday – Friday';
        }

        return implode(', ', array_map(fn ($d) => self::DAY_SHORT[$d] ?? '', $days));
    }

    /**
     * @return array{enabled: bool, start: string, end: string, days: string, active_days: list<int>}
     */
    public static function config(): array
    {
        if (self::$configMemo !== null) {
            return self::$configMemo;
        }

        try {
            return self::$configMemo = Cache::remember(self::CACHE_KEY, 120, function (): array {
                if (! Schema::hasTable('sys_system_settings')) {
                    return [
                        'enabled' => false,
                        'start' => '08:00',
                        'end' => '17:00',
                        'days' => '1,2,3,4,5',
                        'active_days' => [1, 2, 3, 4, 5],
                    ];
                }

                $rows = DB::table('sys_system_settings')
                    ->whereIn('key', [
                        'dts_working_hours_enabled',
                        'dts_working_hours_start',
                        'dts_working_hours_end',
                        'dts_working_hours_days',
                        self::KEY_ENABLED,
                        self::KEY_START,
                        self::KEY_END,
                        self::KEY_DAYS,
                    ])
                    ->pluck('value', 'key');

                // Unified Working Hours: prefer shared `dts_working_hours_*` keys, falling back to legacy `dcs_working_hours_*`.
                $enabledRaw = $rows['dts_working_hours_enabled'] ?? $rows[self::KEY_ENABLED] ?? 'false';
                $start = trim((string) ($rows['dts_working_hours_start'] ?? $rows[self::KEY_START] ?? '08:00'));
                $end = trim((string) ($rows['dts_working_hours_end'] ?? $rows[self::KEY_END] ?? '17:00'));
                $rawDays = trim((string) ($rows['dts_working_hours_days'] ?? $rows[self::KEY_DAYS] ?? '1,2,3,4,5'));
                $activeDays = self::parseActiveDays($rawDays);

                return [
                    'enabled' => ($enabledRaw === 'true'),
                    'start' => preg_match('/^\d{2}:\d{2}$/', $start) ? $start : '08:00',
                    'end' => preg_match('/^\d{2}:\d{2}$/', $end) ? $end : '17:00',
                    'days' => implode(',', $activeDays),
                    'active_days' => $activeDays,
                ];
            });
        } catch (\Throwable) {
            return [
                'enabled' => false,
                'start' => '08:00',
                'end' => '17:00',
                'days' => '1,2,3,4,5',
                'active_days' => [1, 2, 3, 4, 5],
            ];
        }
    }

    public static function clearCache(): void
    {
        self::$configMemo = null;
        self::$nonWorkingDatesMemo = null;
        try {
            Cache::forget(self::CACHE_KEY);
            Cache::forget('sys_setting:dcs_working_hours_config');
        } catch (\Throwable) {
            // Non-fatal.
        }
    }

    /**
     * Returns true when the given date is a Philippine holiday or a calendar event
     * marked "Exclude from working days".
     */
    public static function isCalendarNonWorkingDate(Carbon $date): bool
    {
        $iso = $date->copy()->timezone('Asia/Manila')->toDateString();
        if (self::$nonWorkingDatesMemo === null) {
            try {
                $y = (int) now('Asia/Manila')->year;
                $dates = \App\Helpers\CalendarHelper::nonWorkingDatesForTimeSpent($y - 1, $y + 2);
                self::$nonWorkingDatesMemo = array_fill_keys($dates, true);
            } catch (\Throwable) {
                self::$nonWorkingDatesMemo = [];
            }
        }

        return isset(self::$nonWorkingDatesMemo[$iso]);
    }

    /**
     * Returns true when the given date is both an active configured weekday
     * (e.g. Mon–Fri, excluding Sat/Sun) and not a holiday or excluded calendar event.
     */
    public static function isActiveWorkingDate(Carbon $date): bool
    {
        $cfg = self::config();
        $local = $date->copy()->timezone('Asia/Manila');

        if (! in_array($local->dayOfWeekIso, $cfg['active_days'], true)) {
            return false;
        }

        return ! self::isCalendarNonWorkingDate($local);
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

        if (! self::isActiveWorkingDate($now)) {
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

    public static function isApproachingEnd(int $minutesBefore = 60, ?Carbon $time = null): bool
    {
        $cfg = self::config();
        if (! $cfg['enabled']) {
            return false;
        }
        if (! self::isWithinWorkingHours($time)) {
            return false;
        }

        $now = ($time ? $time->copy() : now('Asia/Manila'))->timezone('Asia/Manila');
        [$eh, $em] = array_map('intval', explode(':', $cfg['end']));
        $currentMinutes = ($now->hour * 60) + $now->minute;
        $endMinutes = ($eh * 60) + $em;

        return $endMinutes > $currentMinutes && ($endMinutes - $currentMinutes) <= max(5, $minutesBefore);
    }

    public static function nextWorkingOpenAt(?Carbon $time = null): Carbon
    {
        $cfg = self::config();
        $now = ($time ? $time->copy() : now('Asia/Manila'))->timezone('Asia/Manila');
        [$sh, $sm] = array_map('intval', explode(':', $cfg['start']));
        $currentMinutes = ($now->hour * 60) + $now->minute;
        $startMinutes = ($sh * 60) + $sm;

        if (self::isActiveWorkingDate($now) && $currentMinutes < $startMinutes) {
            return $now->copy()->setTime($sh, $sm, 0);
        }

        $next = $now->copy()->addDay()->setTime($sh, $sm, 0);
        for ($i = 0; $i < 21; $i++) {
            if (self::isActiveWorkingDate($next)) {
                break;
            }
            $next->addDay();
        }

        return $next;
    }

    private static bool $visibilityColumnsEnsured = false;

    public static function ensureVisibilityColumns(): void
    {
        if (self::$visibilityColumnsEnsured) {
            return;
        }
        self::$visibilityColumnsEnsured = true;
        try {
            foreach (['dcs_office_intake_drf', 'dcs_office_intake_dcn'] as $table) {
                if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'visible_to_rfiu_at')) {
                    Schema::table($table, function ($blueprint) {
                        $blueprint->timestamp('visible_to_rfiu_at')->nullable();
                    });
                }
            }
        } catch (\Throwable) {
            // Non-fatal.
        }
    }

    public static function nextWorkingDayLabel(?Carbon $time = null): string
    {
        $cfg = self::config();
        $now = ($time ? $time->copy() : now('Asia/Manila'))->timezone('Asia/Manila');
        try {
            $startLabel = Carbon::createFromFormat('H:i', $cfg['start'])->format('g:i A');
        } catch (\Throwable) {
            $startLabel = $cfg['start'];
        }

        [$sh, $sm] = array_map('intval', explode(':', $cfg['start']));
        $currentMinutes = ($now->hour * 60) + $now->minute;
        $startMinutes = ($sh * 60) + $sm;

        // If today is an active working day and we haven't reached start time yet, next opening is today.
        if (self::isActiveWorkingDate($now) && $currentMinutes < $startMinutes) {
            return 'today at ' . $startLabel;
        }

        $next = $now->copy()->addDay();
        for ($i = 0; $i < 21; $i++) {
            if (self::isActiveWorkingDate($next)) {
                break;
            }
            $next->addDay();
        }

        if ($next->isSameDay($now->copy()->addDay())) {
            return 'tomorrow at ' . $startLabel;
        }

        if ($now->copy()->startOfDay()->diffInDays($next->copy()->startOfDay()) > 6) {
            return $next->format('M j') . ' at ' . $startLabel;
        }

        return $next->format('l') . ' at ' . $startLabel;
    }

    public static function intakeNoticeMessage(?Carbon $time = null): ?string
    {
        $cfg = self::config();
        if (! $cfg['enabled']) {
            return null;
        }

        $nextLabel = self::nextWorkingDayLabel($time);
        try {
            $endLabel = Carbon::createFromFormat('H:i', $cfg['end'])->format('g:i A');
        } catch (\Throwable) {
            $endLabel = $cfg['end'];
        }

        if (! self::isWithinWorkingHours($time)) {
            return 'Outside DCS working hours (' . self::windowLabel() . '). You can still submit your DRF/DCN request now — RFIU will be notified and process it ' . $nextLabel . '.';
        }

        if (self::isApproachingEnd(60, $time)) {
            return 'DCS working hours are about to end (closes at ' . $endLabel . '). You can still submit your request now — RFIU will be notified ' . $nextLabel . ' if not processed today.';
        }

        return null;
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

        return "{$startLabel} to {$endLabel} (" . self::formatActiveDays($cfg['active_days']) . ')';
    }

    public static function restrictionMessage(): string
    {
        return 'RFIU registration, processing, report generation, and exports are only allowed during DCS working hours: ' . self::windowLabel() . '.';
    }

    /**
     * Send an RFIU intake notification immediately during working hours, or defer it
     * until the next working window opens when outside DCS working hours.
     *
     * @param  list<mixed>  $args
     */
    public static function dispatchOrDeferRfiuNotification(string $method, array $args): void
    {
        $allowed = [
            'notifyOfficeDrfSubmitted',
            'notifyOfficeDcnSubmitted',
            'notifyOfficeDcnWithDrfSubmitted',
        ];
        if (! in_array($method, $allowed, true)) {
            return;
        }

        if (! self::isRestrictedNow()) {
            try {
                \App\Services\DcsNotificationService::{$method}(...$args);
            } catch (\Throwable) {
            }
            return;
        }

        // Outside working hours: queue notification for the next working day.
        try {
            if (! Schema::hasTable('sys_system_settings')) {
                return;
            }
            $raw = DB::table('sys_system_settings')->where('key', self::KEY_DEFERRED_NOTIFS)->value('value');
            $queue = is_string($raw) ? json_decode($raw, true) : [];
            if (! is_array($queue)) {
                $queue = [];
            }
            $queue[] = [
                'method' => $method,
                'args' => $args,
                'queued_at' => now('Asia/Manila')->toIso8601String(),
            ];
            // Cap queue to 300 entries to prevent unbounded growth.
            if (count($queue) > 300) {
                $queue = array_slice($queue, -300);
            }
            DB::table('sys_system_settings')->updateOrInsert(
                ['key' => self::KEY_DEFERRED_NOTIFS],
                ['value' => json_encode($queue), 'updated_at' => now()]
            );
        } catch (\Throwable) {
            // Non-fatal.
        }
    }

    /**
     * Flush any deferred RFIU intake notifications once DCS working hours are open.
     * Guarded by a 60-second cache lock so it adds negligible overhead.
     */
    public static function flushDeferredRfiuNotificationsIfOpen(): void
    {
        if (self::isRestrictedNow()) {
            return;
        }
        try {
            if (! Cache::add('dcs_deferred_rfiu_notif_flush_lock', 1, 60)) {
                return;
            }
            // Release any after-hours queued DRF/DCN records immediately once working hours are open.
            self::ensureVisibilityColumns();
            $released = 0;
            foreach (['dcs_office_intake_drf', 'dcs_office_intake_dcn'] as $tbl) {
                if (Schema::hasTable($tbl) && Schema::hasColumn($tbl, 'visible_to_rfiu_at')) {
                    $released += DB::table($tbl)
                        ->whereNotNull('visible_to_rfiu_at')
                        ->update(['visible_to_rfiu_at' => null]);
                }
            }
            if ($released > 0) {
                \App\Helpers\OfficeIntakeHelper::bumpOfficeInventoryCache();
            }

            if (! Schema::hasTable('sys_system_settings')) {
                return;
            }
            $raw = DB::table('sys_system_settings')->where('key', self::KEY_DEFERRED_NOTIFS)->value('value');
            $queue = is_string($raw) ? json_decode($raw, true) : [];
            if (! is_array($queue) || $queue === []) {
                return;
            }
            DB::table('sys_system_settings')->where('key', self::KEY_DEFERRED_NOTIFS)->update([
                'value' => '[]',
                'updated_at' => now(),
            ]);
            $allowed = [
                'notifyOfficeDrfSubmitted',
                'notifyOfficeDcnSubmitted',
                'notifyOfficeDcnWithDrfSubmitted',
            ];
            foreach ($queue as $item) {
                $method = (string) ($item['method'] ?? '');
                $args = is_array($item['args'] ?? null) ? $item['args'] : [];
                if (in_array($method, $allowed, true)) {
                    try {
                        \App\Services\DcsNotificationService::{$method}(...$args);
                    } catch (\Throwable) {
                    }
                }
            }
        } catch (\Throwable) {
            // Non-fatal.
        }
    }
}
