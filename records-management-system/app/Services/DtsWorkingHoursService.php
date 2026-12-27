<?php

namespace App\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class DtsWorkingHoursService
{
    protected static ?bool $cachedEnabled = null;
    protected static ?string $cachedStart = null;
    protected static ?string $cachedEnd = null;
    protected static ?string $cachedDays = null;
    protected static ?string $cachedElapsedDaysMode = null;

    /**
     * Clear the in-memory cache for working hours settings.
     *
     * Resets cached values for enabled flag, start hour, end hour, working days,
     * and elapsed days mode to force fresh queries from the database on subsequent calls.
     *
     * @return void
     */
    public static function clearCache(): void
    {
        self::$cachedEnabled = null;
        self::$cachedStart = null;
        self::$cachedEnd = null;
        self::$cachedDays = null;
        self::$cachedElapsedDaysMode = null;
    }

    /**
     * Retrieve the active system settings table name.
     *
     * Supports both prefixed ('sys_system_settings') and non-prefixed ('system_settings') schemas.
     *
     * @return string Database table name.
     */
    protected static function getSettingsTable(): string
    {
        return Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
    }

    /**
     * Check if the DTS working hours restriction policy is enabled in system settings.
     *
     * When disabled, transactions can be processed 24/7 without station action restrictions.
     *
     * @return bool True if restriction is enabled; false otherwise.
     */
    public static function isEnabled(): bool
    {
        if (self::$cachedEnabled !== null) {
            return self::$cachedEnabled;
        }

        try {
            $val = DB::table(self::getSettingsTable())
                ->where('key', 'dts_working_hours_enabled')
                ->value('value');
            self::$cachedEnabled = ($val === 'true');
        } catch (\Throwable) {
            self::$cachedEnabled = false;
        }

        return self::$cachedEnabled;
    }

    /**
     * Get the configured start time for the daily working hours window in HH:mm format.
     *
     * Defaults to '06:00' (6:00 AM) if unconfigured or on failure.
     *
     * @return string 24-hour time string in HH:mm format.
     */
    public static function getStartHour(): string
    {
        if (self::$cachedStart !== null) {
            return self::$cachedStart;
        }

        try {
            $val = DB::table(self::getSettingsTable())
                ->where('key', 'dts_working_hours_start')
                ->value('value');
            self::$cachedStart = !empty($val) ? trim($val) : '06:00';
        } catch (\Throwable) {
            self::$cachedStart = '06:00';
        }

        return self::$cachedStart;
    }

    /**
     * Get the configured end time for the daily working hours window in HH:mm format.
     *
     * Defaults to '17:00' (5:00 PM) if unconfigured or on failure.
     *
     * @return string 24-hour time string in HH:mm format.
     */
    public static function getEndHour(): string
    {
        if (self::$cachedEnd !== null) {
            return self::$cachedEnd;
        }

        try {
            $val = DB::table(self::getSettingsTable())
                ->where('key', 'dts_working_hours_end')
                ->value('value');
            self::$cachedEnd = !empty($val) ? trim($val) : '17:00';
        } catch (\Throwable) {
            self::$cachedEnd = '17:00';
        }

        return self::$cachedEnd;
    }

    /**
     * Get the configured working days policy: 'mon-fri' (workdays only) or 'all' (every day).
     *
     * Defaults to 'mon-fri' if unconfigured or invalid.
     *
     * @return string 'mon-fri' or 'all'.
     */
    public static function getWorkingDays(): string
    {
        if (self::$cachedDays !== null) {
            return self::$cachedDays;
        }

        try {
            $val = DB::table(self::getSettingsTable())
                ->where('key', 'dts_working_hours_days')
                ->value('value');
            $trimmed = strtolower(trim((string) ($val ?? '')));
            if ($trimmed === 'mon-fri' || $trimmed === 'all') {
                self::$cachedDays = $trimmed;
            } elseif ($trimmed !== '' && preg_match('/^[1-7](?:\s*,\s*[1-7])*$/', $trimmed)) {
                self::$cachedDays = implode(',', DcsWorkingHoursService::parseActiveDays($trimmed));
            } else {
                self::$cachedDays = 'mon-fri';
            }
        } catch (\Throwable) {
            self::$cachedDays = 'mon-fri';
        }

        return self::$cachedDays;
    }

    /**
     * Get the configured timezone for working hours operations.
     *
     * Defaults to 'Asia/Manila' (Philippine Standard Time, UTC+8) for CSPC,
     * or the application's configured timezone.
     *
     * @return string Timezone identifier.
     */
    public static function getTimezone(): string
    {
        $tz = env('APP_TIMEZONE') ?: (function_exists('app') && app()->has('config') ? config('app.timezone') : 'Asia/Manila');
        return (!empty($tz) && $tz !== 'UTC') ? $tz : 'Asia/Manila';
    }

    /**
     * Resolve a reference timestamp to a Carbon instance in the working hours timezone.
     *
     * @param \Carbon\Carbon|string|null $time
     * @return \Carbon\Carbon
     */
    public static function resolveTime(Carbon|string|null $time = null): Carbon
    {
        $tz = self::getTimezone();

        if ($time === null) {
            return Carbon::hasTestNow() ? Carbon::now()->timezone($tz) : Carbon::now($tz);
        }

        if ($time instanceof Carbon) {
            return $time->copy()->timezone($tz);
        }

        return Carbon::parse($time, $tz)->timezone($tz);
    }

    /**
     * Determine if a given date is considered an active working day under current policy.
     *
     * Under 'all', every calendar day is considered a working day.
     * Under 'mon-fri', Saturdays and Sundays are excluded.
     *
     * @param \Carbon\Carbon|string|null $date The date to check; defaults to current time if null.
     * @return bool True if the date is a working day; false otherwise.
     */
    public static function isWorkingDay(Carbon|string|null $date = null): bool
    {
        $c = self::resolveTime($date);
        $activeDays = DcsWorkingHoursService::parseActiveDays(self::getWorkingDays());

        if (!in_array((int) $c->dayOfWeekIso, $activeDays, true)) {
            return false;
        }

        return !DcsWorkingHoursService::isCalendarNonWorkingDate($c);
    }

    /**
     * Check if a given timestamp falls within active working hours.
     *
     * Evaluates both the working day calendar rule and the daily time window (start to end hour).
     * If the working hours restriction is disabled, this always returns true (24/7 operation).
     *
     * @param \Carbon\Carbon|string|null $time The timestamp to check; defaults to current time if null.
     * @return bool True if within allowed working hours or policy is disabled; false otherwise.
     */
    public static function isWithinWorkingHours(Carbon|string|null $time = null): bool
    {
        if (!self::isEnabled()) {
            return true;
        }

        $now = self::resolveTime($time);

        if (!self::isWorkingDay($now)) {
            return false;
        }

        $startParts = explode(':', self::getStartHour());
        $endParts = explode(':', self::getEndHour());

        $startToday = $now->copy()->setTime((int) ($startParts[0] ?? 6), (int) ($startParts[1] ?? 0), 0);
        $endToday = $now->copy()->setTime((int) ($endParts[0] ?? 17), (int) ($endParts[1] ?? 0), 0);

        return $now->betweenIncluded($startToday, $endToday);
    }

    /**
     * Security gate for station processing actions (Receive, Forward, Return for Revision, Complete).
     *
     * Users may view documents anytime, but mutation actions are blocked outside working hours.
     *
     * @param \Carbon\Carbon|null $time Optional timestamp to test; defaults to now.
     * @return bool True if station actions are currently permitted; false if restricted.
     */
    public static function canProcessStationAction(?Carbon $time = null): bool
    {
        return self::isWithinWorkingHours($time);
    }

    /**
     * Calculate the next timestamp when the working hours window begins.
     *
     * If called during a working day before the start hour, returns today's start hour.
     * Otherwise advances day by day until the next working day's start hour is found.
     *
     * @param \Carbon\Carbon|string|null $from The reference timestamp; defaults to now.
     * @return \Carbon\Carbon Timestamp when working hours next begin.
     */
    public static function getNextWorkingHoursStart(Carbon|string|null $from = null): Carbon
    {
        $current = self::resolveTime($from);
        $startParts = explode(':', self::getStartHour());
        $startHour = (int) ($startParts[0] ?? 6);
        $startMin = (int) ($startParts[1] ?? 0);

        $endParts = explode(':', self::getEndHour());
        $endHour = (int) ($endParts[0] ?? 17);
        $endMin = (int) ($endParts[1] ?? 0);

        $candidate = $current->copy()->setTime($startHour, $startMin, 0);

        // If today is a working day and current time is before start time, it starts today
        if (self::isWorkingDay($current) && $current->lessThan($candidate)) {
            return $candidate;
        }

        // Otherwise look forward day by day until next working day
        $next = $current->copy()->addDay()->setTime($startHour, $startMin, 0);
        while (!self::isWorkingDay($next)) {
            $next->addDay();
        }

        return $next;
    }

    /**
     * Retrieve formatted human-readable working hours window notice.
     *
     * Example output: "6:00 AM to 5:00 PM (Monday – Friday)".
     *
     * @return string Formatted window string.
     */
    public static function getWorkingHoursWindowNotice(): string
    {
        $startFmt = Carbon::createFromFormat('H:i', self::getStartHour())->format('g:i A');
        $endFmt = Carbon::createFromFormat('H:i', self::getEndHour())->format('g:i A');
        $daysFmt = self::getWorkingDays() === 'all' ? 'All Days' : 'Monday – Friday';

        return "{$startFmt} to {$endFmt} ({$daysFmt})";
    }

    /**
     * Formatted notice for display on transaction creation forms when accessed outside working hours.
     *
     * Informs the user that the document will be saved but dispatched starting in working hours.
     *
     * @return string Notice banner text.
     */
    public static function getCreationNoticeBanner(): string
    {
        $window = self::getWorkingHoursWindowNotice();
        return "Notice: You are attempting to create a transaction outside of working hours ({$window}). This transaction may be created, but it will be sent starting in the working hours.";
    }

    /**
     * Formatted restriction notice when attempting station actions outside working hours.
     *
     * @return string Restriction message describing prohibited actions and working window.
     */
    public static function getStationActionRestrictionNotice(): string
    {
        $window = self::getWorkingHoursWindowNotice();
        return "Station processing actions (Receive, Forward, Proceed, Complete, Return) are restricted outside of configured working hours ({$window}). You may view documents, but transactions cannot be processed until working hours commence.";
    }

    /**
     * Calculate active working seconds elapsed between two timestamps.
     *
     * Iterates through days in the span. For each active working day, calculates the
     * intersection between [start, end] and [dayStartHour, dayEndHour].
     * When the working hours restriction is disabled, returns 24/7 calendar elapsed seconds.
     *
     * @param \Carbon\Carbon|string|null $startDate Start timestamp.
     * @param \Carbon\Carbon|string|null $endDate End timestamp; defaults to now.
     * @return int Active working seconds elapsed.
     */
    public static function calculateWorkingSeconds(Carbon|string|null $startDate, Carbon|string|null $endDate = null): int
    {
        if (!$startDate) {
            return 0;
        }

        $start = self::resolveTime($startDate);
        $end = $endDate ? self::resolveTime($endDate) : self::resolveTime();

        if ($end->lessThanOrEqualTo($start)) {
            return 0;
        }

        if (!self::isEnabled()) {
            return (int) $start->diffInSeconds($end);
        }

        $startParts = explode(':', self::getStartHour());
        $endParts = explode(':', self::getEndHour());
        $startH = (int) ($startParts[0] ?? 6);
        $startM = (int) ($startParts[1] ?? 0);
        $endH = (int) ($endParts[0] ?? 17);
        $endM = (int) ($endParts[1] ?? 0);

        $totalSeconds = 0;
        $dayCursor = $start->copy()->startOfDay();
        $endDay = $end->copy()->startOfDay();

        while ($dayCursor->lessThanOrEqualTo($endDay)) {
            if (self::isWorkingDay($dayCursor)) {
                $winStart = $dayCursor->copy()->setTime($startH, $startM, 0);
                $winEnd = $dayCursor->copy()->setTime($endH, $endM, 0);

                if ($winEnd->greaterThan($winStart)) {
                    $effectiveStart = $start->greaterThan($winStart) ? $start->copy() : $winStart;
                    $effectiveEnd = $end->lessThan($winEnd) ? $end->copy() : $winEnd;

                    if ($effectiveEnd->greaterThan($effectiveStart)) {
                        $totalSeconds += $effectiveStart->diffInSeconds($effectiveEnd);
                    }
                }
            }
            $dayCursor->addDay();
        }

        return $totalSeconds;
    }

    /**
     * Calculate duration of a single daily working window in seconds.
     *
     * E.g. 06:00 to 17:00 is 11 hours = 39,600 seconds.
     *
     * @return int Total seconds in one working day.
     */
    public static function getDailyWorkingSeconds(): int
    {
        $startParts = explode(':', self::getStartHour());
        $endParts = explode(':', self::getEndHour());
        $startH = (int) ($startParts[0] ?? 6);
        $startM = (int) ($startParts[1] ?? 0);
        $endH = (int) ($endParts[0] ?? 17);
        $endM = (int) ($endParts[1] ?? 0);

        $dummy = self::resolveTime();
        $wStart = $dummy->copy()->setTime($startH, $startM, 0);
        $wEnd = $dummy->copy()->setTime($endH, $endM, 0);

        $diff = (int) $wStart->diffInSeconds($wEnd);
        return $diff > 0 ? $diff : 86400;
    }

    /**
     * Calculate active elapsed working days between two timestamps.
     *
     * When working hours restriction is enabled, 1 day = 1 full daily working window.
     * When disabled, calculates standard calendar days.
     *
     * @param \Carbon\Carbon|string|null $startDate Start timestamp.
     * @param \Carbon\Carbon|string|null $endDate End timestamp; defaults to now.
     * @return int Number of elapsed working days.
     */
    public static function calculateWorkingDays(Carbon|string|null $startDate, Carbon|string|null $endDate = null): int
    {
        if (!$startDate) {
            return 0;
        }

        if (!self::isEnabled()) {
            $s = self::resolveTime($startDate);
            $e = $endDate ? self::resolveTime($endDate) : self::resolveTime();
            return (int) abs($s->diffInDays($e));
        }

        $seconds = self::calculateWorkingSeconds($startDate, $endDate);
        $dailySecs = self::getDailyWorkingSeconds();

        return (int) floor($seconds / $dailySecs);
    }

    /**
     * Get the configured Elapsed Days calculation mode from system settings.
     *
     * Available modes:
     * - 'total_lifetime': Counts elapsed business days from the initial creation of the transaction.
     * - 'current_stage': Counts elapsed business days only from when the active Current Office received the document.
     *
     * Cached in-memory per request to prevent redundant database queries during table rendering.
     *
     * @return string 'total_lifetime' or 'current_stage'
     */
    public static function getElapsedDaysMode(): string
    {
        if (self::$cachedElapsedDaysMode !== null) {
            return self::$cachedElapsedDaysMode;
        }

        try {
            $table = self::getSettingsTable();
            $val = DB::table($table)->where('key', 'dts_elapsed_days_mode')->value('value');
            self::$cachedElapsedDaysMode = in_array($val, ['total_lifetime', 'current_stage'], true) ? $val : 'total_lifetime';
        } catch (\Throwable $e) {
            self::$cachedElapsedDaysMode = 'total_lifetime';
        }

        return self::$cachedElapsedDaysMode;
    }

    /**
     * Calculate elapsed working days for a transaction based on the configured mode.
     *
     * =========================================================================================
     * INSTITUTIONAL DEVELOPER / DEBUGGING GUIDE:
     * =========================================================================================
     * This function determines whether the "Elapsed Day" column calculates:
     *   A) TOTAL LIFETIME: Cumulative business days from initial document creation across all offices.
     *   B) CURRENT STAGE: Business days only while in the custody of the active Current Office.
     *
     * HOW THIS FUNCTION OPERATES:
     * 1. Reads the system setting `dts_elapsed_days_mode` (configured via Admin Settings -> DTS).
     * 2. When mode is 'current_stage':
     *    - Determines the start date as the date the active CURRENT office received the transaction
     *      ($currentOfficeLog->date_in, with fallback to $currentOfficeLog->date_out or $dateCreated).
     *    - Calculates working days between that station receipt timestamp and now.
     * 3. When mode is 'total_lifetime' (or unconfigured default):
     *    - Determines the start date as the transaction's initial creation / first log date
     *      ($firstLogDateIn, with fallback to $dateCreated).
     *    - Calculates working days across the entire lifetime of the document.
     * 4. Respects institutional working hours / days if DTS Working Hours policy is enabled.
     *
     * @param \Carbon\Carbon|string|null $dateCreated Document creation timestamp
     * @param \Carbon\Carbon|string|null $firstLogDateIn Timestamp when the first office received/created the transaction
     * @param object|null $currentOfficeLog The log record for the current active office (contains date_in and date_out)
     * @return int Number of working days elapsed
     */
    public static function calculateTransactionElapsedDays(
        Carbon|string|null $dateCreated,
        Carbon|string|null $firstLogDateIn = null,
        ?object $currentOfficeLog = null
    ): int {
        $mode = self::getElapsedDaysMode();

        if ($mode === 'current_stage' && $currentOfficeLog) {
            // Stage mode: Count working days since the active current office received the document
            $startDate = $currentOfficeLog->date_in 
                ?? $currentOfficeLog->date_out 
                ?? $dateCreated;

            return self::calculateWorkingDays($startDate);
        }

        // Lifetime mode (default): Count working days since the transaction was created
        $startDate = $firstLogDateIn ?? $dateCreated;
        return self::calculateWorkingDays($startDate);
    }

    /**
     * Calculate active elapsed working minutes between two timestamps.
     *
     * @param \Carbon\Carbon|string|null $startDate Start timestamp.
     * @param \Carbon\Carbon|string|null $endDate End timestamp; defaults to now.
     * @return int Number of elapsed working minutes (rounded).
     */
    public static function calculateWorkingMinutes(Carbon|string|null $startDate, Carbon|string|null $endDate = null): int
    {
        $seconds = self::calculateWorkingSeconds($startDate, $endDate);
        return (int) round($seconds / 60);
    }

    /**
     * Format elapsed active working time into a human-readable duration string.
     *
     * E.g. "2 days 4 hours 12 minutes", "3 hours 20 minutes", or "less than a minute".
     *
     * @param \Carbon\Carbon|string|null $startDate Start timestamp.
     * @param \Carbon\Carbon|string|null $endDate End timestamp; defaults to now.
     * @return string Human-readable duration string.
     */
    public static function calculateDurationString(Carbon|string|null $startDate, Carbon|string|null $endDate = null): string
    {
        if (!$startDate) {
            return 'N/A';
        }

        $seconds = self::calculateWorkingSeconds($startDate, $endDate);
        if ($seconds < 60) {
            return 'less than a minute';
        }

        if (self::isEnabled()) {
            $dailySecs = self::getDailyWorkingSeconds();
            $days = (int) floor($seconds / $dailySecs);
            $remaining = $seconds % $dailySecs;
            $hours = (int) floor($remaining / 3600);
            $mins = (int) floor(($remaining % 3600) / 60);
        } else {
            $days = (int) floor($seconds / 86400);
            $remaining = $seconds % 86400;
            $hours = (int) floor($remaining / 3600);
            $mins = (int) floor(($remaining % 3600) / 60);
        }

        $parts = [];
        if ($days > 0) {
            $parts[] = $days . ' ' . Str::plural('day', $days);
        }
        if ($hours > 0) {
            $parts[] = $hours . ' ' . Str::plural('hour', $hours);
        }
        if ($mins > 0) {
            $parts[] = $mins . ' ' . Str::plural('minute', $mins);
        }

        return empty($parts) ? 'less than a minute' : implode(' ', $parts);
    }

    /**
     * Dispatches any transactions that were created outside working hours
     * once active working hours commence.
     *
     * @return int Number of transactions dispatched.
     */
    public static function dispatchPendingOutsideWorkingHoursTransactions(): int
    {
        if (!self::isWithinWorkingHours()) {
            return 0;
        }

        // Column added by 2026_11_17_000001_add_working_hours_settings_and_columns.
        // Skip quietly if the migration has not been applied yet.
        if (!Schema::hasColumn('dts_transactions', 'pending_working_hours_dispatch')) {
            return 0;
        }

        // Find transactions marked with pending working hours dispatch
        $pendingTrans = DB::table('dts_transactions as dt')
            ->leftJoin('dts_transaction_details as dtd', 'dtd.id', '=', 'dt.transaction_id')
            ->where('dt.pending_working_hours_dispatch', true)
            ->whereNotIn('dt.status', ['completed', 'cancelled'])
            ->select('dt.*', 'dtd.transaction_flow', 'dtd.control_number')
            ->get();

        $dispatchedCount = 0;

        foreach ($pendingTrans as $trans) {
            // Check if auto-forward is enabled
            $autoFwdSetting = DB::table(self::getSettingsTable())
                ->where('key', 'dts_auto_forward_created_transaction')
                ->value('value');

            if ($autoFwdSetting !== 'false') {
                // Get flow and sequence
                $flow = DB::table('dts_transaction_flow')
                    ->where('flow_code', $trans->transaction_flow)
                    ->first();

                if ($flow) {
                    $steps = DB::table('dts_sequence_list')
                        ->where('control_id', $flow->id)
                        ->orderBy('sequence_ranking', 'asc')
                        ->get();

                    if ($steps->count() > 1 && $trans->sequence === 1) {
                        $nextStep = $steps->get(1);
                        $nextOffice = $nextStep ? $nextStep->office_code : $trans->current_office;

                        // Advance sequence to step 2
                        DB::table('dts_transactions')
                            ->where('transaction_id', $trans->transaction_id)
                            ->update([
                                'sequence' => 2,
                                'current_office' => $nextOffice,
                                'pending_working_hours_dispatch' => false,
                            ]);

                        // Record Step 1 completion timestamp on the sequence list
                        $firstStep = $steps->first();
                        $step1Update = ['date_out' => now()];
                        if ($firstStep && is_null($firstStep->date_in)) {
                            $step1Update['date_in'] = now();
                        }
                        if ($firstStep && Schema::hasColumn('dts_sequence_list', 'account_forwarded') && !empty($firstStep->account_received)) {
                            $step1Update['account_forwarded'] = $firstStep->account_received;
                        }
                        DB::table('dts_sequence_list')
                            ->where('control_id', $flow->id)
                            ->where('sequence_ranking', 1)
                            ->whereNull('date_out')
                            ->update($step1Update);

                        // Add log entry
                        $logTable = Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs';
                        DB::table($logTable)->insert([
                            'transaction_id' => $trans->transaction_id,
                            'office_code' => $trans->current_office,
                            'notes' => 'Dispatched automatically at start of working hours',
                            'type' => 'forwarded',
                            'date_in' => now(),
                            'date_out' => now(),
                            'performed_by' => 1,
                        ]);

                        $dispatchedCount++;
                        continue;
                    }
                }
            }

            // Unflag even if not forwarded
            DB::table('dts_transactions')
                ->where('transaction_id', $trans->transaction_id)
                ->update(['pending_working_hours_dispatch' => false]);
        }

        return $dispatchedCount;
    }
}
