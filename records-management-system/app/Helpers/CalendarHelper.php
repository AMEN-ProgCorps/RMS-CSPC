<?php

namespace App\Helpers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 *
 * DCS file: CalendarHelper in app/ so Composer autoloads it.
 * DCS calendar events shown on the dashboard.
 * Do not move this class back under resources/views.
 * Public methods:
 * categories, events, storeCategory, updateCategory, storeEvent, updateEvent,
 * destroyEvent, destroyCategory, philippineHolidays, suspensionEventDates,
 * nonWorkingDatesForTimeSpent, workingMinutesBetween.
 */
class CalendarHelper
{
    private const CUSTOM_COLORS = ['#0369a1', '#7c3aed', '#be123c', '#0f766e', '#c2410c', '#4338ca'];

    /** Recognizable colors for the standard attendance/event categories. */
    private const NAMED_CATEGORY_COLORS = [
        'suspension' => '#dc2626',
        'leave' => '#16a34a',
        'wfj' => '#2563eb',
        // Keep the existing WFH category aligned with the requested WFJ color.
        'wfh' => '#2563eb',
    ];

    /**
     * Return all calendar categories as JSON (system categories first, then alphabetical).
     */
    public static function categories(): JsonResponse
    {
        return response()->json(self::categoryRows());
    }

    /**
     * Return all DCS calendar events joined with their category metadata as JSON.
     */
    public static function events(): JsonResponse
    {
        $hasExcludeCol = \Illuminate\Support\Facades\Schema::hasColumn('dcs_calendar_events', 'exclude_from_working_days');
        $cols = [
            'e.id',
            'e.category_id',
            'e.title',
            'e.event_date',
            'e.start_time',
            'e.end_time',
            'e.description',
            'c.name as category_name',
            'c.color',
        ];
        if ($hasExcludeCol) {
            $cols[] = 'e.exclude_from_working_days';
        }

        $rows = DB::table('dcs_calendar_events as e')
            ->leftJoin('dcs_calendar_categories as c', 'c.id', '=', 'e.category_id')
            ->orderBy('e.event_date')
            ->orderBy('e.start_time')
            ->get($cols)
            ->map(fn ($row) => self::formatEvent($row))
            ->values()
            ->all();

        // Document deadline/effectivity overlays are paused until the client
        // confirms how they should appear on the calendar.

        return response()->json($rows);
    }

    /**
     * Compact "today" strip for the DCS dashboard (holiday + events, else next upcoming).
     *
     * @return array{
     *   date: string,
     *   label: string,
     *   holiday: ?string,
     *   events: list<array{title: string, startTime: string, endTime: string, color: string, category_name: ?string}>,
     *   upcoming: list<array{title: string, date: string, startTime: string, color: string, category_name: ?string}>
     * }
     */
    public static function todayPeek(?string $date = null): array
    {
        $today = $date
            ? \Carbon\Carbon::parse($date, 'Asia/Manila')->toDateString()
            : now('Asia/Manila')->toDateString();
        $year = (int) substr($today, 0, 4);
        $holidays = self::philippineHolidays($year, $year + 1);
        $holiday = $holidays[$today] ?? null;

        $events = [];
        $upcoming = [];
        if (\Illuminate\Support\Facades\Schema::hasTable('dcs_calendar_events')) {
            $events = DB::table('dcs_calendar_events as e')
                ->leftJoin('dcs_calendar_categories as c', 'c.id', '=', 'e.category_id')
                ->whereDate('e.event_date', $today)
                ->orderBy('e.start_time')
                ->limit(5)
                ->get([
                    'e.title',
                    'e.start_time',
                    'e.end_time',
                    'c.name as category_name',
                    'c.color',
                ])
                ->map(fn ($row) => [
                    'title' => (string) ($row->title ?? 'Event'),
                    'startTime' => substr((string) $row->start_time, 0, 5),
                    'endTime' => substr((string) $row->end_time, 0, 5),
                    'color' => $row->color ?: '#0d2a7a',
                    'category_name' => $row->category_name,
                ])
                ->values()
                ->all();

            if ($events === [] && $holiday === null) {
                $upcoming = DB::table('dcs_calendar_events as e')
                    ->leftJoin('dcs_calendar_categories as c', 'c.id', '=', 'e.category_id')
                    ->whereDate('e.event_date', '>', $today)
                    ->whereDate('e.event_date', '<=', now('Asia/Manila')->addDays(7)->toDateString())
                    ->orderBy('e.event_date')
                    ->orderBy('e.start_time')
                    ->limit(3)
                    ->get([
                        'e.title',
                        'e.event_date',
                        'e.start_time',
                        'c.name as category_name',
                        'c.color',
                    ])
                    ->map(function ($row) {
                        $date = $row->event_date instanceof \DateTimeInterface
                            ? $row->event_date->format('Y-m-d')
                            : substr((string) $row->event_date, 0, 10);

                        return [
                            'title' => (string) ($row->title ?? 'Event'),
                            'date' => $date,
                            'startTime' => substr((string) $row->start_time, 0, 5),
                            'color' => $row->color ?: '#0d2a7a',
                            'category_name' => $row->category_name,
                        ];
                    })
                    ->values()
                    ->all();
            }
        }

        return [
            'date' => $today,
            'label' => now('Asia/Manila')->format('l, M j'),
            'holiday' => $holiday,
            'events' => $events,
            'upcoming' => $upcoming,
        ];
    }

    /**
     * Validate and create a new custom calendar category; returns 429 on rate limit or 422 on duplicate name.
     */
    public static function storeCategory(Request $request): JsonResponse
    {
        RegisterQueryHelper::assertFullDcsUser('settings');
        $rateCheck = \App\Services\RateLimiterService::check('dcs_action');
        if (!$rateCheck['allowed']) {
            return response()->json(['message' => $rateCheck['message']], 429);
        }
        $data = $request->validate([
            'name' => 'required|string|max:80',
            'color' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        $name = trim($data['name']);
        $exists = DB::table('dcs_calendar_categories')
            ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['name' => 'That category already exists.']);
        }

        $selectedColor = trim((string) ($data['color'] ?? ''));
        $used = DB::table('dcs_calendar_categories')->pluck('color')->all();
        $color = $selectedColor !== ''
            ? mb_strtolower($selectedColor)
            : self::colorForCategory($name, $used);

        $id = DB::table('dcs_calendar_categories')->insertGetId([
            'name' => $name,
            'color' => $color,
            'is_system' => false,
            'created_by' => auth()->id(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        RegisterPersistHelper::logAdminChange('Added calendar category — ' . $name);

        return response()->json(self::categoryRows()->firstWhere('id', $id));
    }

    /**
     * Update an existing calendar category's color and optional name, logging the admin change.
     */
    public static function updateCategory(Request $request, int $id): JsonResponse
    {
        RegisterQueryHelper::assertFullDcsUser('settings');
        $rateCheck = \App\Services\RateLimiterService::check('dcs_action');
        if (!$rateCheck['allowed']) {
            return response()->json(['message' => $rateCheck['message']], 429);
        }
        $cat = DB::table('dcs_calendar_categories')->where('id', $id)->first();
        if (!$cat) {
            abort(404);
        }

        $data = $request->validate([
            'color' => ['required', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'name' => 'nullable|string|max:80',
        ]);

        $payload = [
            'color' => mb_strtolower(trim($data['color'])),
            'updated_at' => now(),
        ];

        if (array_key_exists('name', $data) && trim((string) $data['name']) !== '') {
            $name = trim($data['name']);
            $exists = DB::table('dcs_calendar_categories')
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->where('id', '!=', $id)
                ->exists();
            if ($exists) {
                throw ValidationException::withMessages(['name' => 'That category already exists.']);
            }
            $payload['name'] = $name;
        }

        DB::table('dcs_calendar_categories')->where('id', $id)->update($payload);

        RegisterPersistHelper::logAdminChange(
            'Updated calendar category #' . $id . ' — ' . ($payload['name'] ?? $cat->name)
        );

        return response()->json(self::categoryRows()->firstWhere('id', $id));
    }

    /**
     * Validate and create a calendar event; returns the formatted event with HTTP 201.
     */
    public static function storeEvent(Request $request): JsonResponse
    {
        RegisterQueryHelper::assertFullDcsUser('settings');
        $rateCheck = \App\Services\RateLimiterService::check('dcs_action');
        if (!$rateCheck['allowed']) {
            return response()->json(['message' => $rateCheck['message']], 429);
        }
        $data = self::validatedEvent($request);

        $insert = [
            'category_id' => $data['category_id'],
            'title' => $data['title'],
            'event_date' => $data['date'],
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'description' => $data['description'],
            'created_by' => auth()->id(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('dcs_calendar_events', 'exclude_from_working_days')) {
            $insert['exclude_from_working_days'] = (bool) ($data['exclude_from_working_days'] ?? false);
        }

        $id = DB::table('dcs_calendar_events')->insertGetId($insert);

        \App\Services\DcsWorkingHoursService::clearCache();

        RegisterPersistHelper::logAdminChange(
            'Added calendar event — ' . $data['title'] . ' (' . $data['date'] . ')'
        );

        return response()->json(self::eventById($id), 201);
    }

    /**
     * Validate and update an existing calendar event by ID; aborts 404 if not found.
     */
    public static function updateEvent(Request $request, int $id): JsonResponse
    {
        RegisterQueryHelper::assertFullDcsUser('settings');
        $rateCheck = \App\Services\RateLimiterService::check('dcs_action');
        if (!$rateCheck['allowed']) {
            return response()->json(['message' => $rateCheck['message']], 429);
        }
        $existing = DB::table('dcs_calendar_events')->where('id', $id)->first();
        if (!$existing) {
            abort(404);
        }

        $data = self::validatedEvent($request);

        $update = [
            'category_id' => $data['category_id'],
            'title' => $data['title'],
            'event_date' => $data['date'],
            'start_time' => $data['start_time'],
            'end_time' => $data['end_time'],
            'description' => $data['description'],
            'updated_at' => now(),
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('dcs_calendar_events', 'exclude_from_working_days')) {
            $update['exclude_from_working_days'] = (bool) ($data['exclude_from_working_days'] ?? false);
        }

        DB::table('dcs_calendar_events')->where('id', $id)->update($update);

        \App\Services\DcsWorkingHoursService::clearCache();

        RegisterPersistHelper::logAdminChange(
            'Updated calendar event #' . $id . ' — ' . $data['title']
        );

        return response()->json(self::eventById($id));
    }

    /**
     * Delete a calendar event by ID and log the admin change; aborts 404 if missing.
     */
    public static function destroyEvent(int $id): JsonResponse
    {
        RegisterQueryHelper::assertFullDcsUser('settings');
        $rateCheck = \App\Services\RateLimiterService::check('dcs_action');
        if (!$rateCheck['allowed']) {
            return response()->json(['message' => $rateCheck['message']], 429);
        }
        $event = DB::table('dcs_calendar_events')->where('id', $id)->first();
        $deleted = DB::table('dcs_calendar_events')->where('id', $id)->delete();
        if (!$deleted) {
            abort(404);
        }

        \App\Services\DcsWorkingHoursService::clearCache();

        if ($event) {
            RegisterPersistHelper::logAdminChange(
                'Deleted calendar event #' . $id . ' — ' . ($event->title ?? 'Untitled')
            );
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Delete an unused calendar category by ID; returns 422 if any events still reference it.
     */
    public static function destroyCategory(int $id): JsonResponse
    {
        RegisterQueryHelper::assertFullDcsUser('settings');
        $rateCheck = \App\Services\RateLimiterService::check('dcs_action');
        if (!$rateCheck['allowed']) {
            return response()->json(['message' => $rateCheck['message']], 429);
        }
        $cat = DB::table('dcs_calendar_categories')->where('id', $id)->first();
        if (!$cat) {
            abort(404);
        }

        if (DB::table('dcs_calendar_events')->where('category_id', $id)->exists()) {
            return response()->json(['message' => 'This category still has events. Move or delete those events first.'], 422);
        }

        DB::table('dcs_calendar_categories')->where('id', $id)->delete();

        RegisterPersistHelper::logAdminChange(
            'Deleted calendar category #' . $id . ' — ' . ($cat->name ?? 'Unknown')
        );

        return response()->json(['ok' => true]);
    }

    /**
     * Validate and normalize calendar event request fields (HH:MM times, end_time >= start_time).
     */
    private static function validatedEvent(Request $request): array
    {
        $data = $request->validate([
            'title' => 'required|string|max:160',
            'category_id' => 'required|integer|exists:dcs_calendar_categories,id',
            'date' => 'required|date',
            'start_time' => 'required|string',
            'end_time' => 'required|string',
            'description' => 'nullable|string|max:2000',
            'exclude_from_working_days' => 'nullable|boolean',
        ]);

        $data['title'] = trim($data['title']);
        $data['description'] = isset($data['description']) ? trim($data['description']) : null;
        $data['start_time'] = substr($data['start_time'], 0, 5);
        $data['end_time'] = substr($data['end_time'], 0, 5);
        $data['exclude_from_working_days'] = (bool) ($data['exclude_from_working_days'] ?? false);

        if ($data['end_time'] < $data['start_time']) {
            throw ValidationException::withMessages(['end_time' => 'End time cannot be earlier than start time.']);
        }

        return $data;
    }

    /**
     * Query all calendar categories formatted for API responses.
     *
     * @return \Illuminate\Support\Collection<int, array{id: int, name: string, color: string, is_system: bool}>
     */
    private static function categoryRows()
    {
        return DB::table('dcs_calendar_categories')
            ->orderByDesc('is_system')
            ->orderBy('name')
            ->get(['id', 'name', 'color', 'is_system'])
            ->map(fn ($row) => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'color' => $row->color,
                'is_system' => (bool) $row->is_system,
            ]);
    }

    /**
     * Standard categories retain their meaning wherever they are created;
     * custom categories receive the next available palette color.
     */
    private static function colorForCategory(string $name, array $used): string
    {
        $key = mb_strtolower(trim($name));
        if (isset(self::NAMED_CATEGORY_COLORS[$key])) {
            return self::NAMED_CATEGORY_COLORS[$key];
        }

        return collect(self::CUSTOM_COLORS)
            ->first(fn ($color) => !in_array($color, $used, true))
            ?: self::CUSTOM_COLORS[0];
    }

    /**
     * Fetch a single calendar event with its category metadata and format it for JSON output.
     */
    private static function eventById(int $id): array
    {
        $cols = [
            'e.id',
            'e.category_id',
            'e.title',
            'e.event_date',
            'e.start_time',
            'e.end_time',
            'e.description',
            'c.name as category_name',
            'c.color',
        ];
        if (\Illuminate\Support\Facades\Schema::hasColumn('dcs_calendar_events', 'exclude_from_working_days')) {
            $cols[] = 'e.exclude_from_working_days';
        }

        $row = DB::table('dcs_calendar_events as e')
            ->leftJoin('dcs_calendar_categories as c', 'c.id', '=', 'e.category_id')
            ->where('e.id', $id)
            ->first($cols);

        return $row ? self::formatEvent($row) : [];
    }

    /**
     * Normalize a raw joined calendar event row into the frontend payload shape.
     */
    private static function formatEvent(object $row): array
    {
        $exclude = property_exists($row, 'exclude_from_working_days')
            ? (bool) $row->exclude_from_working_days
            : (mb_strtolower(trim((string) ($row->category_name ?? ''))) === 'suspension');

        return [
            'id' => (int) $row->id,
            'category_id' => (int) $row->category_id,
            'title' => $row->title,
            'date' => $row->event_date instanceof \DateTimeInterface
                ? $row->event_date->format('Y-m-d')
                : substr((string) $row->event_date, 0, 10),
            'startTime' => substr((string) $row->start_time, 0, 5),
            'endTime' => substr((string) $row->end_time, 0, 5),
            'description' => $row->description,
            'category_name' => $row->category_name,
            'color' => $row->color ?: '#0d2a7a',
            'exclude_from_working_days' => $exclude,
            'readonly' => false,
        ];
    }

    /**
     * Philippine regular holidays (fixed + movable) keyed by Y-m-d.
     *
     * @return array<string, string>
     */
    public static function philippineHolidays(int ...$years): array
    {
        if ($years === []) {
            $y = (int) now('Asia/Manila')->year;
            $years = [$y - 1, $y, $y + 1];
        }

        $holidays = [];
        foreach (array_unique($years) as $y) {
            $y = (int) $y;
            $holidays["{$y}-01-01"] = "New Year's Day";
            $holidays["{$y}-04-09"] = 'The Day of Valor';
            $holidays["{$y}-05-01"] = 'Labor Day';
            $holidays["{$y}-06-12"] = 'Independence Day';
            $holidays["{$y}-08-21"] = 'Ninoy Aquino Day';
            $heroes = \Carbon\Carbon::create($y, 8, 31, 0, 0, 0, 'Asia/Manila');
            $heroes->subDays(($heroes->dayOfWeek - \Carbon\Carbon::MONDAY + 7) % 7);
            $holidays[$heroes->toDateString()] = 'National Heroes Day';
            $holidays["{$y}-11-01"] = "All Saints' Day";
            $holidays["{$y}-11-30"] = 'Bonifacio Day';
            $holidays["{$y}-12-25"] = 'Christmas Day';
            $holidays["{$y}-12-30"] = 'Rizal Day';
            if (function_exists('easter_date')) {
                $easter = \Carbon\Carbon::createFromTimestamp(easter_date($y), 'UTC')->timezone('Asia/Manila');
                $holidays[$easter->copy()->subDays(3)->toDateString()] = 'Maundy Thursday';
                $holidays[$easter->copy()->subDays(2)->toDateString()] = 'Good Friday';
            }
        }

        return $holidays;
    }

    /** @return list<string> Y-m-d dates marked as non-working (excluded from Registration & OPCR working days) */
    public static function suspensionEventDates(): array
    {
        if (!\Illuminate\Support\Facades\Schema::hasTable('dcs_calendar_events')) {
            return [];
        }

        $query = DB::table('dcs_calendar_events as e');
        if (\Illuminate\Support\Facades\Schema::hasColumn('dcs_calendar_events', 'exclude_from_working_days')) {
            $query->where('e.exclude_from_working_days', true);
        } else {
            $query->join('dcs_calendar_categories as c', 'c.id', '=', 'e.category_id')
                ->whereRaw('LOWER(TRIM(c.name)) = ?', ['suspension']);
        }

        return $query
            ->pluck('e.event_date')
            ->map(function ($d) {
                if ($d instanceof \DateTimeInterface) {
                    return $d->format('Y-m-d');
                }

                return substr((string) $d, 0, 10);
            })
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Holidays + suspension event dates (weekends are handled separately in the calculator).
     *
     * @return list<string>
     */
    public static function nonWorkingDatesForTimeSpent(?int $fromYear = null, ?int $toYear = null): array
    {
        $now = (int) now('Asia/Manila')->year;
        $fromYear ??= $now - 5;
        $toYear ??= $now + 2;
        if ($fromYear > $toYear) {
            [$fromYear, $toYear] = [$toYear, $fromYear];
        }

        $holidayDates = array_keys(self::philippineHolidays(...range($fromYear, $toYear)));

        return array_values(array_unique(array_merge($holidayDates, self::suspensionEventDates())));
    }

    /**
     * Working minutes between two datetimes, counting only configured office working hours
     * (e.g. 08:00–17:00) on active working days. Non-working days (configured off-days such as
     * Sat/Sun, Philippine holidays, and calendar events marked "Exclude from working days")
     * contribute 0 minutes on multi-day spans. Same-day work done entirely outside working
     * hours falls back to actual elapsed minutes so overtime work is not lost.
     * Returns null when end is before start.
     */
    public static function workingMinutesBetween(\Carbon\CarbonInterface $start, \Carbon\CarbonInterface $end): ?int
    {
        if ($end->lt($start)) {
            return null;
        }

        $whCfg = \App\Services\DcsWorkingHoursService::config();
        $activeDays = $whCfg['active_days'] ?? [1, 2, 3, 4, 5];
        [$sh, $sm] = array_map('intval', explode(':', $whCfg['start'] ?? '08:00'));
        [$eh, $em] = array_map('intval', explode(':', $whCfg['end'] ?? '17:00'));
        $useWindow = (($eh * 60) + $em) > (($sh * 60) + $sm);

        $excluded = array_fill_keys(
            self::nonWorkingDatesForTimeSpent((int) $start->year, (int) $end->year),
            true
        );

        $total = 0;
        $cursor = $start->copy()->startOfDay();
        $lastDay = $end->copy()->startOfDay();

        while ($cursor->lte($lastDay)) {
            $iso = $cursor->toDateString();
            $isActiveWeekday = in_array((int) $cursor->dayOfWeekIso, $activeDays, true);
            $isWorkingDay = $isActiveWeekday && !isset($excluded[$iso]);

            if ($isWorkingDay) {
                $winStart = $useWindow
                    ? $cursor->copy()->setTime($sh, $sm, 0)
                    : $cursor->copy()->startOfDay();
                $winEnd = $useWindow
                    ? $cursor->copy()->setTime($eh, $em, 0)
                    : $cursor->copy()->addDay()->startOfDay();

                $from = $start->gt($winStart) ? $start : $winStart;
                $to = $end->lt($winEnd) ? $end : $winEnd;

                if ($to->gt($from)) {
                    $total += (int) $from->diffInMinutes($to);
                }
            }

            $cursor->addDay();
        }

        // Same-day work done entirely outside working hours / on a non-working day:
        // preserve actual elapsed minutes instead of showing 0 min.
        if ($total === 0 && $start->isSameDay($end) && $end->gt($start)) {
            $total = (int) $start->diffInMinutes($end);
        }

        return max(0, $total);
    }

    /**
     * Configured working-day length in minutes (e.g. 08:00–17:00 = 540 min, 06:00–17:00 = 660 min).
     */
    public static function dailyWorkingMinutes(): int
    {
        $whCfg = \App\Services\DcsWorkingHoursService::config();
        [$sh, $sm] = array_map('intval', explode(':', $whCfg['start'] ?? '08:00'));
        [$eh, $em] = array_map('intval', explode(':', $whCfg['end'] ?? '17:00'));
        $diff = (($eh * 60) + $em) - (($sh * 60) + $sm);

        return $diff > 0 ? $diff : 1440;
    }

    /**
     * Count active working days between two dates (exclusive of start date, inclusive of end date),
     * skipping configured off-days (e.g. Sat/Sun), Philippine holidays, and calendar events marked
     * "Exclude from working days". Same-day completion returns 0.
     */
    public static function workingDaysBetween(\Carbon\CarbonInterface $start, \Carbon\CarbonInterface $end): int
    {
        $from = $start->copy()->timezone('Asia/Manila')->startOfDay();
        $to = $end->copy()->timezone('Asia/Manila')->startOfDay();

        if ($to->lte($from)) {
            return 0;
        }

        $whCfg = \App\Services\DcsWorkingHoursService::config();
        $activeDays = $whCfg['active_days'] ?? [1, 2, 3, 4, 5];
        $excluded = array_fill_keys(
            self::nonWorkingDatesForTimeSpent((int) $from->year, (int) $to->year),
            true
        );

        $days = 0;
        $cursor = $from->copy()->addDay();
        while ($cursor->lte($to)) {
            $iso = $cursor->toDateString();
            if (in_array((int) $cursor->dayOfWeekIso, $activeDays, true) && !isset($excluded[$iso])) {
                $days++;
            }
            $cursor->addDay();
        }

        return $days;
    }
}
