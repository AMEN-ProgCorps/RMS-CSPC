<?php

namespace App\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class HeadConsoleService
{
    public const SESSION_OFFICE_KEY = 'head_console_office_id';

    protected static function officeTable(): string
    {
        return Schema::hasTable('sys_office') ? 'sys_office' : 'office';
    }

    protected static function accountTable(): string
    {
        return Schema::hasTable('sys_account') ? 'sys_account' : 'account';
    }

    protected static function accountDetailsTable(): string
    {
        return Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
    }

    protected static function roleTable(): string
    {
        return Schema::hasTable('sys_condition_key') ? 'sys_condition_key' : 'condition_key';
    }

    /**
     * Check whether a user may enter the Head Console.
     * Allowed: active Office Heads, Super Admins, and Admins.
     */
    public static function canAccess(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        $perms = $user->permissions;
        if ($perms && (($perms->is_sadm ?? false) || ($perms->is_admin ?? false))) {
            return true;
        }
        return $user->isOfficeHead() && (bool) $user->officeId();
    }

    /**
     * Check whether the user is an Admin/Super Admin viewer (allowed to switch offices).
     */
    public static function isAdminViewer(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        $perms = $user->permissions;
        return (bool) ($perms && (($perms->is_sadm ?? false) || ($perms->is_admin ?? false)));
    }

    /**
     * List all active internal offices for Admin Office Switcher dropdown.
     */
    public static function getSwitchableOffices(): Collection
    {
        $officeTbl = static::officeTable();
        if (! Schema::hasTable($officeTbl)) {
            return collect();
        }

        return DB::table($officeTbl)
            ->where('is_active', true)
            ->whereNotIn('office_code', OfficeHeadService::EXCLUDED_OFFICE_CODES)
            ->orderBy('office_name', 'asc')
            ->get(['id', 'office_name', 'office_code', 'cluster']);
    }

    /**
     * Resolve the active office for the Head Console.
     * - Office Heads (non-admin) are strictly locked to their own office.
     * - Admins/Super Admins may pass a requested office ID or use the session-stored selection.
     */
    public static function resolveTargetOffice(User $user, ?int $requestedOfficeId = null): ?object
    {
        $officeTbl = static::officeTable();
        if (! Schema::hasTable($officeTbl)) {
            return null;
        }

        if (! static::isAdminViewer($user)) {
            $ownId = $user->officeId();
            if (! $ownId) {
                return null;
            }
            return DB::table($officeTbl)->where('id', $ownId)->first();
        }

        // Admin viewer: use requested ID, else session, else own office, else first active office
        $targetId = $requestedOfficeId;
        if ($targetId) {
            session([self::SESSION_OFFICE_KEY => $targetId]);
        } else {
            $targetId = session(self::SESSION_OFFICE_KEY);
        }

        if ($targetId) {
            $found = DB::table($officeTbl)->where('id', (int) $targetId)->first();
            if ($found) {
                return $found;
            }
        }

        if ($user->officeId()) {
            $own = DB::table($officeTbl)->where('id', $user->officeId())->first();
            if ($own) {
                session([self::SESSION_OFFICE_KEY => $own->id]);
                return $own;
            }
        }

        $first = DB::table($officeTbl)
            ->where('is_active', true)
            ->whereNotIn('office_code', OfficeHeadService::EXCLUDED_OFFICE_CODES)
            ->orderBy('office_name', 'asc')
            ->first();

        if ($first) {
            session([self::SESSION_OFFICE_KEY => $first->id]);
        }

        return $first;
    }

    /**
     * Build office-scoped dashboard KPI metrics & time-series points for SVG graphs.
     *
     * @param string $range 'week' | 'month' | 'year'
     */
    public static function getDashboardTelemetry(int $officeId, string $officeCode, string $range = 'month'): array
    {
        $now = Carbon::now();
        $buckets = [];

        if ($range === 'week') {
            for ($i = 6; $i >= 0; $i--) {
                $d = $now->copy()->subDays($i);
                $buckets[] = [
                    'key'   => $d->format('Y-m-d'),
                    'label' => $d->format('D'),
                    'start' => $d->copy()->startOfDay(),
                    'end'   => $d->copy()->endOfDay(),
                ];
            }
        } elseif ($range === 'year') {
            for ($m = 1; $m <= 12; $m++) {
                $d = Carbon::create($now->year, $m, 1);
                $buckets[] = [
                    'key'   => $d->format('Y-m'),
                    'label' => $d->format('M'),
                    'start' => $d->copy()->startOfMonth(),
                    'end'   => $d->copy()->endOfMonth(),
                ];
            }
        } else {
            // Default: 'month' -> 4 weekly buckets across current month (last 28 days in 7 chunks of 4 days)
            for ($i = 6; $i >= 0; $i--) {
                $end = $now->copy()->subDays($i * 4)->endOfDay();
                $start = $end->copy()->subDays(3)->startOfDay();
                $buckets[] = [
                    'key'   => $start->format('m/d'),
                    'label' => $start->format('M j'),
                    'start' => $start,
                    'end'   => $end,
                ];
            }
        }

        $rangeStart = $buckets[0]['start'];
        $rangeEnd = $buckets[count($buckets) - 1]['end'];

        // Helper to bucketize an array of datetime strings
        $bucketize = function (Collection $timestamps) use ($buckets): array {
            $counts = array_fill(0, count($buckets), 0);
            foreach ($timestamps as $ts) {
                if (empty($ts)) {
                    continue;
                }
                try {
                    $c = Carbon::parse($ts);
                    foreach ($buckets as $idx => $b) {
                        if ($c->betweenIncluded($b['start'], $b['end'])) {
                            $counts[$idx]++;
                            break;
                        }
                    }
                } catch (\Throwable) {}
            }
            return $counts;
        };

        $labels = array_column($buckets, 'label');

        // 1. DTS Received / Forwarded / Completed for this office
        $dtsReceived = array_fill(0, count($buckets), 0);
        $dtsForwarded = array_fill(0, count($buckets), 0);
        $dtsCompleted = array_fill(0, count($buckets), 0);

        try {
            $logsTbl = Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs';
            if (Schema::hasTable($logsTbl)) {
                $logRows = DB::table($logsTbl)
                    ->where('office_code', $officeCode)
                    ->whereBetween('date_in', [$rangeStart, $rangeEnd])
                    ->get(['type', 'date_in']);

                // type 2 = Received, type 3 = Forwarded, type 5/6 = Completed (check log types if available)
                $receivedTs = collect();
                $forwardedTs = collect();
                $completedTs = collect();

                $logTypesTbl = Schema::hasTable('dts_transaction_log_types') ? 'dts_transaction_log_types' : 'sub_document_tracking_system_logs_types';
                $labelCol = Schema::hasColumn($logTypesTbl, 'type_label') ? 'type_label' : 'type_name';
                $typeMap = Schema::hasTable($logTypesTbl)
                    ? DB::table($logTypesTbl)->pluck($labelCol, 'type_id')->map(fn ($v) => strtolower((string) $v))->toArray()
                    : [];

                foreach ($logRows as $r) {
                    $tName = $typeMap[$r->type] ?? '';
                    if (str_contains($tName, 'receiv') || $r->type == 2) {
                        $receivedTs->push($r->date_in);
                    } elseif (str_contains($tName, 'forward') || $r->type == 3) {
                        $forwardedTs->push($r->date_in);
                    } elseif (str_contains($tName, 'complet') || str_contains($tName, 'finish')) {
                        $completedTs->push($r->date_in);
                    }
                }

                $dtsReceived = $bucketize($receivedTs);
                $dtsForwarded = $bucketize($forwardedTs);
                $dtsCompleted = $bucketize($completedTs);
            }
        } catch (\Throwable) {}

        // 2. RDP Records Encoded by this office
        $rdpEncoded = array_fill(0, count($buckets), 0);
        try {
            if (Schema::hasTable('rdp_record')) {
                $dateCol = Schema::hasColumn('rdp_record', 'date_created')
                    ? 'date_created'
                    : (Schema::hasColumn('rdp_record', 'created_at') ? 'created_at' : null);

                if ($dateCol) {
                    $rdpQ = DB::table('rdp_record')->whereBetween($dateCol, [$rangeStart, $rangeEnd]);
                    if (Schema::hasColumn('rdp_record', 'office_code')) {
                        $rdpQ->where('office_code', $officeCode);
                    } elseif (Schema::hasColumn('rdp_record', 'office')) {
                        $rdpQ->where('office', $officeCode);
                    }
                    $rdpEncoded = $bucketize($rdpQ->pluck($dateCol));
                }
            }
        } catch (\Throwable) {}

        // 3. Edit Access Requests for this office
        $editReqSeries = array_fill(0, count($buckets), 0);
        $pendingEditRequestsCount = 0;
        try {
            if (Schema::hasTable(EditAccessRequestService::TABLE)) {
                $pendingEditRequestsCount = DB::table(EditAccessRequestService::TABLE)
                    ->where('office_id', $officeId)
                    ->where('status', 'pending')
                    ->count();

                $earTs = DB::table(EditAccessRequestService::TABLE)
                    ->where('office_id', $officeId)
                    ->whereBetween('created_at', [$rangeStart, $rangeEnd])
                    ->pluck('created_at');
                $editReqSeries = $bucketize($earTs);
            }
        } catch (\Throwable) {}

        // 4. Office Tasks
        $taskSeries = array_fill(0, count($buckets), 0);
        $openTasksCount = 0;
        $overdueTasksCount = 0;
        try {
            if (Schema::hasTable(OfficeTaskService::TABLE)) {
                $openTasksCount = DB::table(OfficeTaskService::TABLE)
                    ->where('office_id', $officeId)
                    ->whereIn('status', ['pending', 'in_progress'])
                    ->count();

                $overdueTasksCount = DB::table(OfficeTaskService::TABLE)
                    ->where('office_id', $officeId)
                    ->whereIn('status', ['pending', 'in_progress'])
                    ->whereNotNull('due_date')
                    ->whereDate('due_date', '<', $now->toDateString())
                    ->count();

                $taskTs = DB::table(OfficeTaskService::TABLE)
                    ->where('office_id', $officeId)
                    ->whereBetween('created_at', [$rangeStart, $rangeEnd])
                    ->pluck('created_at');
                $taskSeries = $bucketize($taskTs);
            }
        } catch (\Throwable) {}

        return [
            'labels' => $labels,
            'cards'  => [
                [
                    'key'      => 'dts_received',
                    'title'    => 'DTS Received',
                    'value'    => array_sum($dtsReceived),
                    'subtitle' => 'Documents received by office',
                    'color'    => '#0284c7',
                    'bg'       => '#e0f2fe',
                    'icon'     => 'fa-inbox',
                    'points'   => $dtsReceived,
                ],
                [
                    'key'      => 'dts_forwarded',
                    'title'    => 'DTS Forwarded',
                    'value'    => array_sum($dtsForwarded),
                    'subtitle' => 'Documents routed onward',
                    'color'    => '#7c3aed',
                    'bg'       => '#ede9fe',
                    'icon'     => 'fa-paper-plane',
                    'points'   => $dtsForwarded,
                ],
                [
                    'key'      => 'dts_completed',
                    'title'    => 'DTS Completed',
                    'value'    => array_sum($dtsCompleted),
                    'subtitle' => 'Transactions finalized',
                    'color'    => '#059669',
                    'bg'       => '#dcfce7',
                    'icon'     => 'fa-circle-check',
                    'points'   => $dtsCompleted,
                ],
                [
                    'key'      => 'rdp_encoded',
                    'title'    => 'RDP Records Encoded',
                    'value'    => array_sum($rdpEncoded),
                    'subtitle' => 'Appraisals & records added',
                    'color'    => '#d97706',
                    'bg'       => '#fef3c7',
                    'icon'     => 'fa-folder-tree',
                    'points'   => $rdpEncoded,
                ],
                [
                    'key'      => 'edit_requests',
                    'title'    => 'Pending Edit Requests',
                    'value'    => $pendingEditRequestsCount,
                    'subtitle' => array_sum($editReqSeries) . ' submitted in period',
                    'color'    => '#dc2626',
                    'bg'       => '#fee2e2',
                    'icon'     => 'fa-key',
                    'points'   => $editReqSeries,
                    'url'      => '/head/requests',
                ],
                [
                    'key'      => 'office_tasks',
                    'title'    => 'Open Office Tasks',
                    'value'    => $openTasksCount,
                    'subtitle' => $overdueTasksCount > 0 ? "{$overdueTasksCount} overdue" : 'All tasks on track',
                    'color'    => '#0f766e',
                    'bg'       => '#ccfbf1',
                    'icon'     => 'fa-list-check',
                    'points'   => $taskSeries,
                    'url'      => '/head/tasks',
                ],
            ],
        ];
    }

    /**
     * Build the auto-populated "Needs Attention" feed for an office.
     */
    public static function getNeedsAttentionFeed(int $officeId, string $officeCode): array
    {
        $items = [];

        // 1. Pending Edit Access Requests
        try {
            if (Schema::hasTable(EditAccessRequestService::TABLE)) {
                $detTbl = static::accountDetailsTable();
                $pendingReqs = DB::table(EditAccessRequestService::TABLE . ' as ear')
                    ->leftJoin($detTbl . ' as ad', 'ad.account_id', '=', 'ear.requester_id')
                    ->where('ear.office_id', $officeId)
                    ->where('ear.status', 'pending')
                    ->orderByDesc('ear.created_at')
                    ->limit(8)
                    ->get([
                        'ear.id',
                        'ear.subsystem',
                        'ear.record_label',
                        'ear.record_id',
                        'ear.reason',
                        'ear.created_at',
                        'ad.first_name',
                        'ad.last_name',
                    ]);

                foreach ($pendingReqs as $r) {
                    $who = trim(($r->first_name ?? '') . ' ' . ($r->last_name ?? '')) ?: 'Staff';
                    $items[] = [
                        'category'  => 'edit_request',
                        'badge'     => strtoupper($r->subsystem) . ' Edit Request',
                        'badge_bg'  => '#fef3c7',
                        'badge_fg'  => '#b45309',
                        'title'     => $r->record_label ?: ('Record #' . $r->record_id),
                        'meta'      => "Requested by {$who}: " . mb_strimwidth((string) $r->reason, 0, 80, '...'),
                        'timestamp' => $r->created_at,
                        'url'       => '/head/requests',
                    ];
                }
            }
        } catch (\Throwable) {}

        // 2. Overdue or Due-Soon Office Tasks
        try {
            if (Schema::hasTable(OfficeTaskService::TABLE)) {
                $detTbl = static::accountDetailsTable();
                $dueLimit = Carbon::now()->addDays(2)->toDateString();
                $urgentTasks = DB::table(OfficeTaskService::TABLE . ' as t')
                    ->leftJoin($detTbl . ' as ad', 'ad.account_id', '=', 't.assigned_to')
                    ->where('t.office_id', $officeId)
                    ->whereIn('t.status', ['pending', 'in_progress'])
                    ->where(function ($q) use ($dueLimit) {
                        $q->where('t.priority', 'urgent')
                          ->orWhere(function ($q2) use ($dueLimit) {
                              $q2->whereNotNull('t.due_date')->whereDate('t.due_date', '<=', $dueLimit);
                          });
                    })
                    ->orderBy('t.due_date', 'asc')
                    ->limit(6)
                    ->get([
                        't.id',
                        't.title',
                        't.priority',
                        't.due_date',
                        't.created_at',
                        'ad.first_name',
                        'ad.last_name',
                    ]);

                foreach ($urgentTasks as $t) {
                    $assignee = trim(($t->first_name ?? '') . ' ' . ($t->last_name ?? '')) ?: 'Assignee';
                    $isOverdue = $t->due_date && Carbon::parse($t->due_date)->lt(Carbon::today());
                    $items[] = [
                        'category'  => 'task',
                        'badge'     => $isOverdue ? 'Overdue Task' : 'Urgent / Due Soon',
                        'badge_bg'  => $isOverdue ? '#fee2e2' : '#ffedd5',
                        'badge_fg'  => $isOverdue ? '#b91c1c' : '#c2410c',
                        'title'     => $t->title,
                        'meta'      => "Assigned to {$assignee}" . ($t->due_date ? ' · Due ' . Carbon::parse($t->due_date)->format('M j, Y') : ''),
                        'timestamp' => $t->created_at,
                        'url'       => '/head/tasks',
                    ];
                }
            }
        } catch (\Throwable) {}

        // 3. Incoming DTS Transactions waiting at this office
        try {
            if (Schema::hasTable('dts_transactions') && Schema::hasTable('dts_transaction_details')) {
                $pendingDts = DB::table('dts_transactions as dt')
                    ->join('dts_transaction_details as dtd', 'dtd.id', '=', 'dt.transaction_id')
                    ->where('dtd.current_office_hold', $officeCode)
                    ->whereIn('dt.status', ['pending', 'in_progress', 'ongoing', 'in-progress'])
                    ->orderByDesc('dtd.id')
                    ->limit(6)
                    ->get(['dtd.id', 'dtd.control_number', 'dtd.subject', 'dt.status']);

                foreach ($pendingDts as $d) {
                    $items[] = [
                        'category'  => 'dts',
                        'badge'     => 'DTS At Office',
                        'badge_bg'  => '#e0f2fe',
                        'badge_fg'  => '#0369a1',
                        'title'     => ($d->control_number ?: ('TX #' . $d->id)) . ($d->subject ? ' — ' . mb_strimwidth($d->subject, 0, 50, '...') : ''),
                        'meta'      => 'Currently held by ' . $officeCode . ' (' . ucfirst((string) $d->status) . ')',
                        'timestamp' => null,
                        'url'       => '/dts',
                    ];
                }
            }
        } catch (\Throwable) {}

        return $items;
    }

    /**
     * Fetch active staff roster for the given office with positions, roles, online status & open task counts.
     */
    public static function getOfficeStaffRoster(int $officeId, string $search = ''): Collection
    {
        $accTbl = static::accountTable();
        $detTbl = static::accountDetailsTable();
        $roleTbl = static::roleTable();

        if (! Schema::hasTable($accTbl) || ! Schema::hasTable($detTbl)) {
            return collect();
        }

        $q = DB::table($detTbl . ' as ad')
            ->join($accTbl . ' as a', 'a.id', '=', 'ad.account_id')
            ->where('ad.office_id', $officeId)
            ->where('a.account_active', true);

        if (Schema::hasTable($roleTbl)) {
            $q->leftJoin($roleTbl . ' as r', 'r.id', '=', 'a.account_role');
            $roleSelect = 'r.key_name as role_name';
        } else {
            $roleSelect = DB::raw("'' as role_name");
        }

        $selects = [
            'a.id',
            'a.username',
            'ad.first_name',
            'ad.last_name',
            'ad.email',
            'ad.is_currently_online',
            'ad.last_online_time',
            $roleSelect,
        ];

        if (Schema::hasColumn($detTbl, 'position')) {
            $selects[] = 'ad.position';
        } else {
            $selects[] = DB::raw("NULL as position");
        }

        if (Schema::hasColumn($detTbl, 'is_office_head')) {
            $selects[] = 'ad.is_office_head';
        } else {
            $selects[] = DB::raw('0 as is_office_head');
        }

        if (trim($search) !== '') {
            $like = '%' . trim($search) . '%';
            $q->where(function ($sub) use ($like, $detTbl) {
                $sub->where('ad.first_name', 'ilike', $like)
                    ->orWhere('ad.last_name', 'ilike', $like)
                    ->orWhere('ad.email', 'ilike', $like)
                    ->orWhere('a.username', 'ilike', $like);
                if (Schema::hasColumn($detTbl, 'position')) {
                    $sub->orWhere('ad.position', 'ilike', $like);
                }
            });
        }

        $staff = $q->select($selects)
            ->orderByDesc(Schema::hasColumn($detTbl, 'is_office_head') ? 'ad.is_office_head' : 'ad.first_name')
            ->orderBy('ad.first_name', 'asc')
            ->get();

        // Attach open task counts per staff member in a single query
        $taskCounts = [];
        if (Schema::hasTable(OfficeTaskService::TABLE)) {
            $taskCounts = DB::table(OfficeTaskService::TABLE)
                ->where('office_id', $officeId)
                ->whereIn('status', ['pending', 'in_progress'])
                ->groupBy('assigned_to')
                ->selectRaw('assigned_to, count(*) as cnt')
                ->pluck('cnt', 'assigned_to')
                ->toArray();
        }

        return $staff->map(function ($s) use ($taskCounts) {
            $s->open_tasks_count = (int) ($taskCounts[$s->id] ?? 0);
            return $s;
        });
    }

    /**
     * Query office-scoped activity logs by tab: 'dts' | 'rdp' | 'dcs' | 'logins'.
     */
    public static function getOfficeActivityLogs(
        int $officeId,
        string $officeCode,
        string $tab = 'dts',
        string $search = '',
        int $perPage = 15
    ) {
        $accTbl = static::accountTable();
        $detTbl = static::accountDetailsTable();
        $officeAccountIds = DB::table($detTbl)->where('office_id', $officeId)->pluck('account_id')->all();
        $like = trim($search) !== '' ? '%' . trim($search) . '%' : null;

        if ($tab === 'dts') {
            $logsTbl = Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs';
            $typesTbl = Schema::hasTable('dts_transaction_log_types') ? 'dts_transaction_log_types' : 'sub_document_tracking_system_logs_types';
            if (! Schema::hasTable($logsTbl)) {
                return collect();
            }

            $labelCol = Schema::hasColumn($typesTbl, 'type_label') ? 'type_label' : 'type_name';
            $q = DB::table($logsTbl . ' as l')
                ->leftJoin($typesTbl . ' as lt', 'l.type', '=', 'lt.type_id')
                ->leftJoin($detTbl . ' as ad', 'ad.account_id', '=', 'l.performed_by')
                ->leftJoin('dts_transaction_details as dtd', 'dtd.id', '=', 'l.transaction_id')
                ->where('l.office_code', $officeCode)
                ->select(
                    'l.id',
                    'l.date_in as logged_at',
                    "lt.{$labelCol} as action_label",
                    'dtd.control_number as ref_code',
                    'dtd.subject as description',
                    'ad.first_name',
                    'ad.last_name'
                );

            if ($like) {
                $q->where(function ($sub) use ($like, $labelCol) {
                    $sub->where('dtd.control_number', 'ilike', $like)
                        ->orWhere('dtd.subject', 'ilike', $like)
                        ->orWhere("lt.{$labelCol}", 'ilike', $like)
                        ->orWhere('ad.first_name', 'ilike', $like)
                        ->orWhere('ad.last_name', 'ilike', $like);
                });
            }

            return $q->orderByDesc('l.id')->paginate($perPage);
        }

        if ($tab === 'rdp') {
            $adminLogsTbl = Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : 'admin_logs';
            if (! Schema::hasTable($adminLogsTbl)) {
                return collect();
            }

            $q = DB::table($adminLogsTbl . ' as l')
                ->leftJoin($detTbl . ' as ad', 'ad.account_id', '=', 'l.admin_id')
                ->where('l.what_system', 2)
                ->whereIn('l.admin_id', empty($officeAccountIds) ? [-1] : $officeAccountIds)
                ->select(
                    'l.id',
                    'l.when_changes as logged_at',
                    DB::raw("'RDP Activity' as action_label"),
                    DB::raw("'' as ref_code"),
                    'l.changes as description',
                    'ad.first_name',
                    'ad.last_name'
                );

            if ($like) {
                $q->where(function ($sub) use ($like) {
                    $sub->where('l.changes', 'ilike', $like)
                        ->orWhere('ad.first_name', 'ilike', $like)
                        ->orWhere('ad.last_name', 'ilike', $like);
                });
            }

            return $q->orderByDesc('l.id')->paginate($perPage);
        }

        if ($tab === 'dcs') {
            $adminLogsTbl = Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : 'admin_logs';
            if (! Schema::hasTable($adminLogsTbl)) {
                return collect();
            }

            $subsystemsTbl = Schema::hasTable('sys_subsystems') ? 'sys_subsystems' : 'subsystems';
            $dcsId = Schema::hasTable($subsystemsTbl)
                ? (int) DB::table($subsystemsTbl)->where('subsystem_name', 'Document Control System')->value('subsystem_id')
                : 4;

            $q = DB::table($adminLogsTbl . ' as l')
                ->leftJoin($detTbl . ' as ad', 'ad.account_id', '=', 'l.admin_id')
                ->where('l.what_system', $dcsId ?: 4)
                ->whereIn('l.admin_id', empty($officeAccountIds) ? [-1] : $officeAccountIds)
                ->select(
                    'l.id',
                    'l.when_changes as logged_at',
                    DB::raw("'DCS Activity' as action_label"),
                    DB::raw("'' as ref_code"),
                    'l.changes as description',
                    'ad.first_name',
                    'ad.last_name'
                );

            if ($like) {
                $q->where(function ($sub) use ($like) {
                    $sub->where('l.changes', 'ilike', $like)
                        ->orWhere('ad.first_name', 'ilike', $like)
                        ->orWhere('ad.last_name', 'ilike', $like);
                });
            }

            return $q->orderByDesc('l.id')->paginate($perPage);
        }

        // 'logins' -> sys_security_logs for office accounts
        $secLogsTbl = Schema::hasTable('sys_security_logs') ? 'sys_security_logs' : 'security_logs';
        $secStatusTbl = Schema::hasTable('sys_security_status') ? 'sys_security_status' : 'security_status';
        if (! Schema::hasTable($secLogsTbl)) {
            return collect();
        }

        $q = DB::table($secLogsTbl . ' as sl')
            ->leftJoin($detTbl . ' as ad', 'ad.account_id', '=', 'sl.account')
            ->leftJoin($accTbl . ' as a', 'a.id', '=', 'sl.account')
            ->whereIn('sl.account', empty($officeAccountIds) ? [-1] : $officeAccountIds);

        if (Schema::hasTable($secStatusTbl)) {
            $q->leftJoin($secStatusTbl . ' as ss', 'ss.status_id', '=', 'sl.status');
            $statusLabel = 'ss.status_name as action_label';
        } else {
            $statusLabel = DB::raw("CAST(sl.status AS TEXT) as action_label");
        }

        $q->select(
            'sl.id',
            'sl.time as logged_at',
            $statusLabel,
            'sl.user_ipaddr as ref_code',
            'a.username as description',
            'ad.first_name',
            'ad.last_name'
        );

        if ($like) {
            $q->where(function ($sub) use ($like) {
                $sub->where('ad.first_name', 'ilike', $like)
                    ->orWhere('ad.last_name', 'ilike', $like)
                    ->orWhere('a.username', 'ilike', $like)
                    ->orWhere('sl.user_ipaddr', 'ilike', $like);
            });
        }

        return $q->orderByDesc('sl.id')->paginate($perPage);
    }
}
