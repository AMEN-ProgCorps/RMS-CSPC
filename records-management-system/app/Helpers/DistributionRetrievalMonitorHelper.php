<?php

namespace App\Helpers;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Campus-wide Distribution & Retrieval monitor (Admin DCS Monitoring).
 *
 * One family per document number, every revision, every office it was sent to.
 * Supports multi-day (3 working days) distribution batching, 3-working-day office
 * receipt deadlines, and direct in-place retrieval check-off.
 * UI: resources/views/pages/dcs/monitoring/distribution-retrieval.blade.php
 * LOCATION: app/Helpers — do not move under resources/views.
 */
class DistributionRetrievalMonitorHelper
{
    public const WORKING_DAY_WINDOW = 3;

    /** @var array<string, bool>|null */
    private static ?array $schemaCache = null;

    /**
     * Returns a consistent progress color tone based on completion percentage (0%..100%).
     * 0% = red, 1–39% = red→orange, 40–74% = orange→amber, 75–99% = lime→green, 100% = full green.
     */
    public static function progressTone(int $pct): string
    {
        if ($pct >= 100) {
            return 'pct-100';
        }
        if ($pct >= 75) {
            return 'pct-high';
        }
        if ($pct >= 40) {
            return 'pct-mid';
        }
        if ($pct > 0) {
            return 'pct-low';
        }

        return 'pct-0';
    }

    /** @return array<string, bool> */
    private static function schemaFlags(): array
    {
        if (self::$schemaCache !== null) {
            return self::$schemaCache;
        }

        $hasRet = Schema::hasTable('dcs_document_retrieval') && Schema::hasTable('dcs_retrieval_offices');
        $hasDistOff = Schema::hasTable('dcs_distribution_offices');
        $hasMl = Schema::hasTable('dcs_masterlist_registration');

        return self::$schemaCache = [
            'ml' => $hasMl,
            'dist' => Schema::hasTable('dcs_document_distribution'),
            'dist_off' => $hasDistOff,
            'sys_office' => Schema::hasTable('sys_office'),
            'sys_account_details' => Schema::hasTable('sys_account_details'),
            'doc_types' => Schema::hasTable('dcs_doc_types'),
            'ml_keywords_table' => Schema::hasTable('dcs_masterlist_keywords'),
            'ml_keywords_col' => $hasMl && Schema::hasColumn('dcs_masterlist_registration', 'keywords'),
            'ml_rev_status' => $hasMl && Schema::hasColumn('dcs_masterlist_registration', 'revision_status'),
            'ml_effectivity' => $hasMl && Schema::hasColumn('dcs_masterlist_registration', 'effectivity_date'),
            'ml_stack' => $hasMl && Schema::hasColumn('dcs_masterlist_registration', 'stack_group'),
            'ml_allows' => $hasMl && Schema::hasColumn('dcs_masterlist_registration', 'allows_revision'),
            'ml_reg_date' => $hasMl && Schema::hasColumn('dcs_masterlist_registration', 'doc_registered_date'),
            'dr_created_at' => Schema::hasColumn('dcs_document_requests', 'created_at'),
            'doff_received' => $hasDistOff && Schema::hasColumn('dcs_distribution_offices', 'office_received_at'),
            'doff_received_by' => $hasDistOff && Schema::hasColumn('dcs_distribution_offices', 'office_received_by'),
            'doff_dist_date' => $hasDistOff && Schema::hasColumn('dcs_distribution_offices', 'distribution_date'),
            'doff_dist_at' => $hasDistOff && Schema::hasColumn('dcs_distribution_offices', 'distributed_at'),
            'doff_dist_by' => $hasDistOff && Schema::hasColumn('dcs_distribution_offices', 'distributed_by'),
            'doff_sort_order' => $hasDistOff && Schema::hasColumn('dcs_distribution_offices', 'sort_order'),
            'ret' => $hasRet,
            'ret_status' => $hasRet && Schema::hasColumn('dcs_retrieval_offices', 'retrieval_status'),
            'ret_date' => $hasRet && Schema::hasColumn('dcs_retrieval_offices', 'retrieval_date'),
            'ret_by' => $hasRet && Schema::hasColumn('dcs_retrieval_offices', 'retrieved_by'),
        ];
    }

    // =====================================================================
    // SECTION: WORKING DAY UTILITIES
    // =====================================================================

    /** @var array<string, array<string, true>> */
    private static array $nonWorkingMemo = [];

    /**
     * Returns a Y-m-d => true lookup of Philippine holidays and calendar Suspension dates.
     *
     * @return array<string, true>
     */
    private static function nonWorkingDateLookup(int $fromYear, int $toYear): array
    {
        if ($fromYear > $toYear) {
            [$fromYear, $toYear] = [$toYear, $fromYear];
        }
        $key = $fromYear . '-' . $toYear;
        if (isset(self::$nonWorkingMemo[$key])) {
            return self::$nonWorkingMemo[$key];
        }

        $dates = class_exists(CalendarHelper::class)
            ? CalendarHelper::nonWorkingDatesForTimeSpent($fromYear, $toYear)
            : [];

        return self::$nonWorkingMemo[$key] = array_fill_keys($dates, true);
    }

    /**
     * Active working weekdays (1=Mon..7=Sun), defaulting to Mon–Fri.
     *
     * @return list<int>
     */
    private static function activeWeekdays(): array
    {
        try {
            $cfg = \App\Services\DcsWorkingHoursService::config();
            $days = $cfg['active_days'] ?? [1, 2, 3, 4, 5];

            return is_array($days) && $days !== [] ? $days : [1, 2, 3, 4, 5];
        } catch (\Throwable) {
            return [1, 2, 3, 4, 5];
        }
    }

    /**
     * Counts working days strictly after $from up to and including $to.
     * Excludes weekends/non-active weekdays, Philippine holidays, and calendar Suspension dates.
     * Same calendar day = 0 (Day 1 of window). Next working day = 1 (Day 2).
     */
    public static function workingDaysBetween(Carbon $from, Carbon $to): int
    {
        $start = $from->copy()->startOfDay();
        $end = $to->copy()->startOfDay();
        if ($end->lessThanOrEqualTo($start)) {
            return 0;
        }

        $excluded = self::nonWorkingDateLookup((int) $start->year, (int) $end->year);
        $activeDays = self::activeWeekdays();
        $days = 0;
        $cursor = $start->copy();
        while ($cursor->lessThan($end)) {
            $cursor->addDay();
            if (in_array((int) $cursor->dayOfWeekIso, $activeDays, true) && ! isset($excluded[$cursor->toDateString()])) {
                $days++;
            }
        }

        return $days;
    }

    /**
     * Adds $workingDays working days to $from, skipping weekends, holidays, and calendar Suspension dates.
     */
    public static function addWorkingDays(Carbon $from, int $workingDays): Carbon
    {
        $cursor = $from->copy()->startOfDay();
        if ($workingDays <= 0) {
            return $cursor;
        }

        $excluded = self::nonWorkingDateLookup((int) $cursor->year, (int) $cursor->year + 1);
        $activeDays = self::activeWeekdays();
        $added = 0;
        $guard = 0;
        while ($added < $workingDays && $guard < 366) {
            $guard++;
            $cursor->addDay();
            if (in_array((int) $cursor->dayOfWeekIso, $activeDays, true) && ! isset($excluded[$cursor->toDateString()])) {
                $added++;
            }
        }

        return $cursor;
    }

    /**
     * Cached total count of offices awaiting distribution across active latest documents
     * (used for the Monitoring / Distribution & Retrieval navigation badges).
     */
    public static function pendingDistributionOfficeCount(): int
    {
        try {
            return (int) \Illuminate\Support\Facades\Cache::remember(
                'dcs_pending_distribution_office_count_v1',
                30,
                static function (): int {
                    $data = self::monitor('', 'all', false);

                    return (int) ($data['summary']['pending_distribution'] ?? 0);
                }
            );
        } catch (\Throwable) {
            return 0;
        }
    }

    public static function clearPendingDistributionBadgeCache(): void
    {
        try {
            \Illuminate\Support\Facades\Cache::forget('dcs_pending_distribution_office_count_v1');
        } catch (\Throwable) {
            // Non-fatal.
        }
    }

    /**
     * Computes 3-working-day office receipt deadline metadata from a handover date.
     *
     * @return array{
     *   day_number: int|null,
     *   due_date: string,
     *   due_date_iso: string,
     *   days_left: int|null,
     *   overdue: bool,
     *   overdue_days: int,
     *   tone: string,
     *   label: string
     * }
     */
    public static function receiptDeadlineMeta(?string $handoverDateIso, bool $received): array
    {
        $empty = [
            'day_number' => null,
            'due_date' => '',
            'due_date_iso' => '',
            'days_left' => null,
            'overdue' => false,
            'overdue_days' => 0,
            'tone' => 'muted',
            'label' => '',
        ];

        $handoverDateIso = trim((string) $handoverDateIso);
        if ($received || $handoverDateIso === '') {
            return $empty;
        }

        try {
            $start = Carbon::parse($handoverDateIso, 'Asia/Manila')->startOfDay();
        } catch (\Throwable) {
            return $empty;
        }

        $today = Carbon::now('Asia/Manila')->startOfDay();
        $elapsed = self::workingDaysBetween($start, $today);
        $dayNum = $elapsed + 1;
        $due = self::addWorkingDays($start, self::WORKING_DAY_WINDOW - 1);
        $overdue = $elapsed >= self::WORKING_DAY_WINDOW;
        $overdueDays = $overdue ? ($elapsed - (self::WORKING_DAY_WINDOW - 1)) : 0;
        $daysLeft = $overdue ? 0 : ((self::WORKING_DAY_WINDOW - 1) - $elapsed);

        if ($overdue) {
            $label = 'Overdue · ' . $overdueDays . ' working ' . ($overdueDays === 1 ? 'day' : 'days');
            $tone = 'danger';
        } elseif ($daysLeft === 0) {
            $label = 'Due today (Day 3/3)';
            $tone = 'warn';
        } elseif ($daysLeft === 1) {
            $label = 'Day 2/3 · 1 working day left';
            $tone = 'warn';
        } else {
            $label = 'Day 1/3 · ' . $daysLeft . ' working days left';
            $tone = 'info';
        }

        return [
            'day_number' => $dayNum,
            'due_date' => $due->format('M d, Y'),
            'due_date_iso' => $due->format('Y-m-d'),
            'days_left' => $daysLeft,
            'overdue' => $overdue,
            'overdue_days' => $overdueDays,
            'tone' => $tone,
            'label' => $label,
        ];
    }

    // =====================================================================
    // SECTION: MONITOR — families, progress, status helpers
    // =====================================================================

    /**
     * Builds the campus Distribution & Retrieval monitor families and summary counts.
     *
     * @return array{
     *     families: list<array<string, mixed>>,
     *     summary: array{
     *         documents: int,
     *         pending_distribution: int,
     *         awaiting_receipt: int,
     *         overdue_receipt: int,
     *         overdue_distribution_docs: int,
     *         previous_out: int,
     *         received: int,
     *         retrieved: int,
     *         completed_documents: int
     *     }
     * }
     */
    public static function monitor(string $search = '', string $status = 'all', bool $includeCompleted = false): array
    {
        $empty = [
            'families' => [],
            'summary' => [
                'documents' => 0,
                'pending_distribution' => 0,
                'awaiting_receipt' => 0,
                'overdue_receipt' => 0,
                'overdue_distribution_docs' => 0,
                'previous_out' => 0,
                'received' => 0,
                'retrieved' => 0,
                'completed_documents' => 0,
            ],
        ];

        $flags = self::schemaFlags();
        if (! $flags['ml'] || ! $flags['dist'] || ! $flags['dist_off']) {
            return $empty;
        }

        $rows = self::loadRows();
        $families = self::buildFamilies($rows);

        $completedCount = 0;
        foreach ($families as $fam) {
            if (! empty($fam['is_completed'])) {
                $completedCount++;
            }
        }

        if (! $includeCompleted) {
            $families = self::omitFullyClosed($families);
        }

        $families = self::filterSearch($families, $search);
        $summary = self::summarize($families, $completedCount);
        $families = self::filterStatus($families, $status);

        return [
            'families' => $families,
            'summary' => $summary,
        ];
    }

    /**
     * Compact snapshot for the DCS Admin Dashboard showing the 1st–6th latest registered
     * active documents. Accepts an optional preloaded monitor array to avoid duplicate queries.
     *
     * @param  array<string, mixed>|null  $preloadedMonitor
     * @return array{summary: array<string, int>, items: list<array<string, mixed>>}
     */
    public static function dashboardSnapshot(int $limit = 6, ?array $preloadedMonitor = null): array
    {
        $monitor = $preloadedMonitor ?? self::monitor('', 'all', false);
        $families = $monitor['families'] ?? [];

        usort($families, function (array $a, array $b) {
            $leadA = $a['revisions'][0] ?? [];
            $leadB = $b['revisions'][0] ?? [];
            $regA = (string) ($leadA['registered_sort'] ?? '');
            $regB = (string) ($leadB['registered_sort'] ?? '');
            if ($regA !== $regB) {
                return strcmp($regB, $regA);
            }

            return ((int) ($leadB['request_id'] ?? 0)) <=> ((int) ($leadA['request_id'] ?? 0));
        });

        $items = [];
        foreach (array_slice($families, 0, max(1, $limit)) as $fam) {
            $lead = $fam['revisions'][0] ?? null;
            if (! $lead) {
                continue;
            }
            $items[] = [
                'request_id' => (int) ($lead['request_id'] ?? 0),
                'doc_no' => (string) ($lead['doc_no'] ?? '—'),
                'doc_title' => (string) ($lead['doc_title'] ?? 'Untitled') ?: 'Untitled',
                'revise_no' => (int) ($lead['revise_no'] ?? 0),
                'total_offices' => (int) ($lead['total_offices'] ?? 0),
                'distributed_count' => (int) ($lead['distributed_count'] ?? 0),
                'distributed_pct' => (int) ($lead['distributed_pct'] ?? 0),
                'received_count' => (int) ($lead['received_count'] ?? 0),
                'received_pct' => (int) ($lead['received_pct'] ?? 0),
                'overdue_receipt_count' => (int) ($lead['overdue_receipt_count'] ?? 0),
                'dist_window' => $lead['dist_window'] ?? ['label' => '', 'tone' => 'muted', 'overdue' => false],
                'old_copy_total' => (int) ($fam['old_copy_total'] ?? 0),
                'old_copy_retrieved' => (int) ($fam['old_copy_retrieved'] ?? 0),
                'old_copy_pending' => (int) ($fam['old_copy_pending'] ?? 0),
            ];
        }

        return [
            'summary' => $monitor['summary'] ?? [],
            'items' => $items,
        ];
    }

    /**
     * Loads all dcs_retrieval_offices rows keyed by [request_id][office_id] so
     * retrieval statuses recorded on Rev 1 (Registration Edit) stay 100% in sync.
     *
     * @param  list<int>  $requestIds
     * @return array<int, array<int, array{retrieved: bool, retrieved_on: string, retrieved_by: string, copies: int, office_name: string, office_code: string}>>
     */
    private static function loadRetrievalsByRequest(array $requestIds): array
    {
        $requestIds = array_values(array_unique(array_filter(array_map('intval', $requestIds), fn ($id) => $id > 0)));
        if ($requestIds === []
            || ! Schema::hasTable('dcs_document_retrieval')
            || ! Schema::hasTable('dcs_retrieval_offices')) {
            return [];
        }

        $officeTbl = Schema::hasTable('sys_office') ? 'sys_office' : 'office';
        $hasStatus = Schema::hasColumn('dcs_retrieval_offices', 'retrieval_status');
        $hasDate = Schema::hasColumn('dcs_retrieval_offices', 'retrieval_date');
        $hasBy = Schema::hasColumn('dcs_retrieval_offices', 'retrieved_by');

        $select = [
            'dret.request_id',
            'ret.office_id',
            'ret.copies',
            'o.office_name',
            'o.office_code',
        ];
        if ($hasStatus) {
            $select[] = 'ret.retrieval_status';
        }
        if ($hasDate) {
            $select[] = 'ret.retrieval_date';
        }
        if ($hasBy) {
            $select[] = 'ret.retrieved_by';
        }

        $rows = DB::table(DB::raw('(SELECT DISTINCT ON (request_id) * FROM dcs_document_retrieval ORDER BY request_id, id DESC) as dret'))
            ->join('dcs_retrieval_offices as ret', 'ret.retrieval_id', '=', 'dret.id')
            ->leftJoin($officeTbl . ' as o', 'o.id', '=', 'ret.office_id')
            ->whereIn('dret.request_id', $requestIds)
            ->get($select)
            ->all();

        $names = self::accountDisplayNames($rows);
        $out = [];
        foreach ($rows as $r) {
            $reqId = (int) ($r->request_id ?? 0);
            $oid = (int) ($r->office_id ?? 0);
            if ($reqId < 1 || $oid < 1) {
                continue;
            }
            $isRet = $hasStatus && strtolower(trim((string) ($r->retrieval_status ?? ''))) === 'retrieved';
            $byId = $hasBy ? (int) ($r->retrieved_by ?? 0) : 0;
            $out[$reqId][$oid] = [
                'retrieved' => $isRet,
                'retrieved_on' => $isRet && $hasDate ? self::formatDate($r->retrieval_date ?? null) : '',
                'retrieved_by' => $byId > 0 ? ($names[$byId] ?? '') : '',
                'copies' => $r->copies !== null && $r->copies !== '' ? (int) $r->copies : 1,
                'office_name' => trim((string) ($r->office_name ?? '')) ?: ('Office #' . $oid),
                'office_code' => trim((string) ($r->office_code ?? '')),
            ];
        }

        return $out;
    }

    /**
     * Loads distribution & retrieval rows across all non-deleted registered documents.
     */
    private static function loadRows(): array
    {
        $f = self::schemaFlags();
        $officeTbl = $f['sys_office'] ? 'sys_office' : 'office';
        $hasReceived = $f['doff_received'];
        $hasReceivedBy = $f['doff_received_by'];
        $hasDistDate = $f['doff_dist_date'];
        $hasDistAt = $f['doff_dist_at'];
        $hasDistBy = $f['doff_dist_by'];
        $hasRet = $f['ret'];
        $hasRetStatus = $f['ret_status'];
        $hasRetDate = $f['ret_date'];
        $hasRetBy = $f['ret_by'];
        $hasRevStatus = $f['ml_rev_status'];
        $hasEffectivity = $f['ml_effectivity'];
        $hasStack = $f['ml_stack'];
        $hasAllows = $f['ml_allows'];
        $hasSortOrder = $f['doff_sort_order'];
        $hasDrCreatedAt = $f['dr_created_at'];
        $hasMlRegDate = $f['ml_reg_date'];
        $select = [
            'ml.request_id',
            'ml.doc_no',
            'ml.doc_title',
            'ml.revise_no',
            'dist.id as distribution_id',
            'dist.doc_distribution_date_actual',
            'doff.id as dist_office_row_id',
            'doff.office_id',
            'doff.copies',
            'o.office_code',
            'o.office_name',
        ];
        if ($hasDrCreatedAt) {
            $select[] = 'dr.created_at as request_created_at';
        }
        if ($hasMlRegDate) {
            $select[] = 'ml.doc_registered_date';
        }
        if ($hasSortOrder) {
            $select[] = 'doff.sort_order';
        }
        if ($f['ml_keywords_col']) {
            $select[] = 'ml.keywords';
        } elseif ($f['ml_keywords_table']) {
            $select[] = DB::raw(RegisterQueryHelper::masterlistKeywordsSql('ml') . ' as keywords');
        }
        $hasTypes = $f['doc_types'];
        if ($hasTypes) {
            $select[] = 'dt.doc_type_name';
            $select[] = 'rdt.doc_type_name as req_type_name';
            $select[] = 'st.doc_type_name as sub_type_name';
        }
        if ($hasRevStatus) {
            $select[] = 'ml.revision_status';
        }
        if ($hasStack) {
            $select[] = 'ml.stack_group';
        }
        if ($hasAllows) {
            $select[] = 'ml.allows_revision';
        }
        if ($hasEffectivity) {
            $select[] = 'ml.effectivity_date';
        }
        if ($hasDistDate) {
            $select[] = 'doff.distribution_date';
        }
        if ($hasDistAt) {
            $select[] = 'doff.distributed_at';
        }
        if ($hasDistBy) {
            $select[] = 'doff.distributed_by';
        }
        if ($hasReceived) {
            $select[] = 'doff.office_received_at';
        }
        if ($hasReceivedBy) {
            $select[] = 'doff.office_received_by';
        }
        if ($hasRetStatus) {
            $select[] = 'ret.retrieval_status';
        }
        if ($hasRetDate) {
            $select[] = 'ret.retrieval_date';
        }
        if ($hasRetBy) {
            $select[] = 'ret.retrieved_by';
        }

        $query = DB::table(DB::raw('(SELECT DISTINCT ON (request_id) * FROM dcs_masterlist_registration ORDER BY request_id, id DESC) as ml'))
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->join(DB::raw('(SELECT DISTINCT ON (request_id) * FROM dcs_document_distribution ORDER BY request_id, id DESC) as dist'), 'dist.request_id', '=', 'ml.request_id')
            ->join('dcs_distribution_offices as doff', 'doff.distribution_id', '=', 'dist.id')
            ->leftJoin($officeTbl . ' as o', 'o.id', '=', 'doff.office_id');

        if ($hasTypes) {
            $query->leftJoin('dcs_doc_types as dt', 'dt.id', '=', 'ml.doc_type_id')
                ->leftJoin('dcs_doc_types as rdt', 'rdt.id', '=', 'dr.doc_type_id')
                ->leftJoin('dcs_doc_types as st', 'st.id', '=', 'dr.sub_type_id');
        }

        if ($hasRet) {
            $query->leftJoin(DB::raw('(SELECT DISTINCT ON (request_id) * FROM dcs_document_retrieval ORDER BY request_id, id DESC) as dret'), 'dret.request_id', '=', 'ml.request_id')
                ->leftJoin('dcs_retrieval_offices as ret', function ($join) {
                    $join->on('ret.retrieval_id', '=', 'dret.id')
                        ->on('ret.office_id', '=', 'doff.office_id');
                });
        }

        RegisterQueryHelper::applyNotDeleted($query, 'dr');
        RegisterQueryHelper::applyExcludeDrafts($query, 'dr');
        RegisterQueryHelper::applyExcludeOfficeIntakeRequests($query, 'dr');

        return $query->get($select)->all();
    }

    /**
     * Groups rows into document families, computes multi-day distribution & receipt metrics.
     *
     * @param  list<object>  $rows
     * @return list<array<string, mixed>>
     */
    private static function buildFamilies(array $rows): array
    {
        $names = self::accountDisplayNames($rows);
        $revisions = [];

        foreach ($rows as $row) {
            $requestId = (int) ($row->request_id ?? 0);
            $officeId = (int) ($row->office_id ?? 0);
            if ($requestId < 1 || $officeId < 1) {
                continue;
            }

            $docNo = trim((string) ($row->doc_no ?? ''));
            $title = trim((string) ($row->doc_title ?? ''));
            $stackGroup = property_exists($row, 'stack_group') ? trim((string) $row->stack_group) : '';
            $allowsRevision = ! property_exists($row, 'allows_revision') || self::isEnabled($row->allows_revision);
            if ($stackGroup !== '') {
                $familyKey = 'stack:' . mb_strtolower($stackGroup);
            } elseif (! $allowsRevision && $title !== '' && $docNo !== '') {
                $familyKey = 'copy:' . mb_strtolower($docNo) . '|' . mb_strtolower($title);
            } else {
                $familyKey = $docNo !== '' ? mb_strtolower($docNo) : 'request:' . $requestId;
            }
            $revKey = $familyKey . '|' . $requestId;

            if (! isset($revisions[$revKey])) {
                $regSort = '';
                if (property_exists($row, 'request_created_at') && ! empty($row->request_created_at)) {
                    try {
                        $regSort = Carbon::parse($row->request_created_at)->format('Y-m-d H:i:s');
                    } catch (\Throwable) {
                        $regSort = '';
                    }
                }
                if ($regSort === '' && property_exists($row, 'doc_registered_date') && ! empty($row->doc_registered_date)) {
                    $regSort = self::sortDate($row->doc_registered_date) . ' 00:00:00';
                }

                $revisions[$revKey] = [
                    'family_key' => $familyKey,
                    'request_id' => $requestId,
                    'distribution_id' => (int) ($row->distribution_id ?? 0),
                    'doc_no' => $docNo !== '' ? $docNo : '—',
                    'doc_title' => $title,
                    'revise_no' => (int) ($row->revise_no ?? 0),
                    'revision_status' => strtolower(trim((string) ($row->revision_status ?? 'latest'))) ?: 'latest',
                    'effectivity' => self::formatDate(property_exists($row, 'effectivity_date') ? $row->effectivity_date : null),
                    'effectivity_sort' => self::sortDate(property_exists($row, 'effectivity_date') ? $row->effectivity_date : null),
                    'registered_sort' => $regSort,
                    'distributed_on' => self::formatDate($row->doc_distribution_date_actual ?? ($row->distribution_date ?? null)),
                    'doc_type_name' => self::typeName($row),
                    'sub_type_name' => trim((string) ($row->sub_type_name ?? '')),
                    'keywords' => trim((string) ($row->keywords ?? '')),
                    'stack_group' => $stackGroup,
                    'offices' => [],
                ];
            }

            $receivedAt = $row->office_received_at ?? null;
            $isReceived = $receivedAt !== null && trim((string) $receivedAt) !== '';

            $rawDistDate = property_exists($row, 'distribution_date') ? ($row->distribution_date ?? null) : null;
            $rawDistAt = property_exists($row, 'distributed_at') ? ($row->distributed_at ?? null) : null;
            $distDateIso = self::sortDate($rawDistDate);
            if ($distDateIso === '' && $rawDistAt) {
                $distDateIso = self::sortDate($rawDistAt);
            }

            $isDistributed = $distDateIso !== '' || $isReceived;
            if ($isDistributed && $distDateIso === '') {
                $distDateIso = self::sortDate($row->doc_distribution_date_actual ?? $receivedAt);
            }

            $retrieved = strtolower(trim((string) ($row->retrieval_status ?? ''))) === 'retrieved';
            $distById = property_exists($row, 'distributed_by') ? (int) ($row->distributed_by ?? 0) : 0;
            $retById = property_exists($row, 'retrieved_by') ? (int) ($row->retrieved_by ?? 0) : 0;

            $office = $revisions[$revKey]['offices'][$officeId] ?? null;
            $next = [
                'row_id' => (int) ($row->dist_office_row_id ?? 0),
                'sort_order' => property_exists($row, 'sort_order') && $row->sort_order !== null ? (int) $row->sort_order : PHP_INT_MAX,
                'office_id' => $officeId,
                'office_code' => trim((string) ($row->office_code ?? '')),
                'office_name' => trim((string) ($row->office_name ?? '')) ?: ('Office #' . $officeId),
                'copies' => $row->copies !== null && $row->copies !== '' ? (int) $row->copies : 1,
                'distributed' => $isDistributed,
                'distributed_date_iso' => $distDateIso,
                'distributed_date' => $distDateIso !== '' ? self::formatDate($distDateIso) : '',
                'distributed_at' => self::formatDateTime($rawDistAt),
                'distributed_by' => $distById > 0 ? ($names[$distById] ?? '') : '',
                'received' => $isReceived,
                'received_at' => self::formatDateTime($receivedAt),
                'received_by' => $names[(int) ($row->office_received_by ?? 0)] ?? '',
                'retrieved' => $retrieved,
                'retrieved_on' => $retrieved ? self::formatDate($row->retrieval_date ?? null) : '',
                'retrieved_by' => $retById > 0 ? ($names[$retById] ?? '') : '',
            ];

            if ($office === null) {
                $revisions[$revKey]['offices'][$officeId] = $next;
                continue;
            }

            $office['distributed'] = $office['distributed'] || $next['distributed'];
            if ($office['distributed_date_iso'] === '' && $next['distributed_date_iso'] !== '') {
                $office['distributed_date_iso'] = $next['distributed_date_iso'];
                $office['distributed_date'] = $next['distributed_date'];
                $office['distributed_at'] = $next['distributed_at'];
                $office['distributed_by'] = $next['distributed_by'];
            }
            $office['received'] = $office['received'] || $next['received'];
            if ($office['received_at'] === '' && $next['received_at'] !== '') {
                $office['received_at'] = $next['received_at'];
                $office['received_by'] = $next['received_by'];
            }
            $office['retrieved'] = $office['retrieved'] || $next['retrieved'];
            if ($office['retrieved_on'] === '' && $next['retrieved_on'] !== '') {
                $office['retrieved_on'] = $next['retrieved_on'];
                $office['retrieved_by'] = $next['retrieved_by'];
            }
            $revisions[$revKey]['offices'][$officeId] = $office;
        }

        $byFamily = [];
        $allReqIds = [];
        foreach ($revisions as $revision) {
            $byFamily[$revision['family_key']][] = $revision;
            $allReqIds[] = (int) $revision['request_id'];
        }

        $retrievalsByReq = self::loadRetrievalsByRequest($allReqIds);
        $today = Carbon::now('Asia/Manila')->startOfDay();
        $families = [];

        foreach ($byFamily as $familyRevs) {
            usort($familyRevs, function ($a, $b) {
                $rev = ((int) $b['revise_no']) <=> ((int) $a['revise_no']);
                if ($rev !== 0) {
                    return $rev;
                }
                $date = strcmp((string) ($b['effectivity_sort'] ?? ''), (string) ($a['effectivity_sort'] ?? ''));

                return $date !== 0 ? $date : ((int) $b['request_id']) <=> ((int) $a['request_id']);
            });

            $leadReqId = (int) ($familyRevs[0]['request_id'] ?? 0);
            $leadRetMap = $retrievalsByReq[$leadReqId] ?? [];

            // Collect per-office retrieval status across older revisions AND Rev 1's own dcs_retrieval_offices.
            $oldRequestIds = [];
            $oldCopyByOffice = [];
            foreach (array_slice($familyRevs, 1) as $pastRev) {
                $pastReqId = (int) $pastRev['request_id'];
                $oldRequestIds[] = $pastReqId;
                $pastRetMap = $retrievalsByReq[$pastReqId] ?? [];
                foreach ($pastRev['offices'] as $oid => $o) {
                    $oid = (int) $oid;
                    $retOnLead = ! empty($leadRetMap[$oid]['retrieved']);
                    $retOnPast = ! empty($o['retrieved']) || ! empty($pastRetMap[$oid]['retrieved']);
                    $isRet = $retOnLead || $retOnPast;
                    $retOn = $retOnLead
                        ? (string) ($leadRetMap[$oid]['retrieved_on'] ?? '')
                        : ((string) ($o['retrieved_on'] ?? '') ?: (string) ($pastRetMap[$oid]['retrieved_on'] ?? ''));
                    $retBy = $retOnLead
                        ? (string) ($leadRetMap[$oid]['retrieved_by'] ?? '')
                        : ((string) ($o['retrieved_by'] ?? '') ?: (string) ($pastRetMap[$oid]['retrieved_by'] ?? ''));

                    if (! isset($oldCopyByOffice[$oid])) {
                        $oldCopyByOffice[$oid] = [
                            'office_id' => $oid,
                            'office_name' => $o['office_name'],
                            'office_code' => $o['office_code'],
                            'copies' => (int) ($o['copies'] ?? 1),
                            'sort_order' => (int) ($o['sort_order'] ?? PHP_INT_MAX),
                            'row_id' => (int) ($o['row_id'] ?? 0),
                            'retrieved' => $isRet,
                            'retrieved_on' => $retOn,
                            'retrieved_by' => $retBy,
                            'old_request_ids' => [$pastReqId],
                        ];
                    } else {
                        $oldCopyByOffice[$oid]['old_request_ids'][] = $pastReqId;
                        // Pending if ANY older revision copy for this office is still unretrieved
                        if (! $isRet) {
                            $oldCopyByOffice[$oid]['retrieved'] = false;
                        }
                        if ($oldCopyByOffice[$oid]['retrieved_on'] === '' && $retOn !== '') {
                            $oldCopyByOffice[$oid]['retrieved_on'] = $retOn;
                            $oldCopyByOffice[$oid]['retrieved_by'] = $retBy;
                        }
                    }
                }
            }

            // Also include any offices listed directly in Rev 1's own dcs_retrieval_offices
            if (count($familyRevs) > 1 || $leadRetMap !== []) {
                foreach ($leadRetMap as $oid => $lr) {
                    $oid = (int) $oid;
                    if (! isset($oldCopyByOffice[$oid])) {
                        $oldCopyByOffice[$oid] = [
                            'office_id' => $oid,
                            'office_name' => $lr['office_name'],
                            'office_code' => $lr['office_code'],
                            'copies' => (int) ($lr['copies'] ?? 1),
                            'retrieved' => ! empty($lr['retrieved']),
                            'retrieved_on' => (string) ($lr['retrieved_on'] ?? ''),
                            'retrieved_by' => (string) ($lr['retrieved_by'] ?? ''),
                            'old_request_ids' => $oldRequestIds,
                        ];
                    }
                }
            }

            $officeRevs = [];
            $maxRev = (int) ($familyRevs[0]['revise_no'] ?? 0);
            foreach ($familyRevs as $revision) {
                foreach ($revision['offices'] as $officeId => $office) {
                    $oid = (int) $officeId;
                    $isRetCombined = ! empty($office['retrieved']) || ! empty($leadRetMap[$oid]['retrieved']);
                    $officeRevs[$oid][] = [
                        'request_id' => $revision['request_id'],
                        'revise_no' => $revision['revise_no'],
                        'retrieved' => $isRetCombined,
                        'retrieved_on' => $office['retrieved_on'] ?: (string) ($leadRetMap[$oid]['retrieved_on'] ?? ''),
                    ];
                }
            }

            foreach ($familyRevs as $revIdx => &$revision) {
                $isLeadRev = $revIdx === 0;
                $totalOffices = count($revision['offices']);

                // Day 1 starts from the revision's registration/effectivity date (or earliest distribution date if earlier).
                $firstDistIso = '';
                foreach ($revision['offices'] as $office) {
                    if (! empty($office['distributed']) && $office['distributed_date_iso'] !== '') {
                        if ($firstDistIso === '' || strcmp($office['distributed_date_iso'], $firstDistIso) < 0) {
                            $firstDistIso = $office['distributed_date_iso'];
                        }
                    }
                }
                $firstDistCarbon = $firstDistIso !== '' ? Carbon::parse($firstDistIso, 'Asia/Manila')->startOfDay() : null;

                $regAnchorIso = '';
                $regSortRaw = trim((string) ($revision['registered_sort'] ?? ''));
                if (preg_match('/^\d{4}-\d{2}-\d{2}/', $regSortRaw, $m)) {
                    $regAnchorIso = $m[0];
                } elseif (! empty($revision['effectivity_sort'])) {
                    $regAnchorIso = (string) $revision['effectivity_sort'];
                }
                $regAnchorCarbon = $regAnchorIso !== '' ? Carbon::parse($regAnchorIso, 'Asia/Manila')->startOfDay() : null;

                if ($regAnchorCarbon && $firstDistCarbon) {
                    $distAnchorCarbon = $regAnchorCarbon->lt($firstDistCarbon) ? $regAnchorCarbon : $firstDistCarbon;
                } else {
                    $distAnchorCarbon = $regAnchorCarbon ?? $firstDistCarbon;
                }

                $distCount = 0;
                $recvCount = 0;
                $retCount = 0;
                $overdueReceiptCount = 0;
                $dayCounts = ['day1' => 0, 'day2' => 0, 'day3' => 0, 'day4plus' => 0, 'pending' => 0];

                foreach ($revision['offices'] as $officeId => &$office) {
                    $peers = $officeRevs[$officeId] ?? [];
                    $newerOut = (int) $revision['revise_no'] < $maxRev;
                    $hasOlder = false;
                    $olderStillOut = false;
                    $olderPendingRequestIds = [];
                    $olderRetrievedOn = '';

                    foreach ($peers as $peer) {
                        if ((int) $peer['request_id'] === (int) $revision['request_id']) {
                            continue;
                        }
                        if ((int) $peer['revise_no'] < (int) $revision['revise_no']) {
                            $hasOlder = true;
                            if (empty($peer['retrieved'])) {
                                $olderStillOut = true;
                                $olderPendingRequestIds[] = (int) $peer['request_id'];
                            } elseif ($olderRetrievedOn === '' && ($peer['retrieved_on'] ?? '') !== '') {
                                $olderRetrievedOn = (string) $peer['retrieved_on'];
                            }
                        }
                    }

                    $office['old_copy'] = ! $hasOlder ? 'none' : ($olderStillOut ? 'pending' : 'retrieved');
                    $office['old_copy_request_ids'] = $olderPendingRequestIds;
                    $office['old_copy_retrieved_on'] = $olderRetrievedOn;

                    // Multi-day distribution day number (Day 1, Day 2, Day 3, Day 4+ = Overdue, excluding holidays & suspensions)
                    $distDay = null;
                    $distOverdue = false;
                    $distOverdueDays = 0;
                    if (! empty($office['distributed'])) {
                        $distCount++;
                        if ($distAnchorCarbon && $office['distributed_date_iso'] !== '') {
                            $dCarbon = Carbon::parse($office['distributed_date_iso'], 'Asia/Manila')->startOfDay();
                            $distDay = self::workingDaysBetween($distAnchorCarbon, $dCarbon) + 1;
                        } else {
                            $distDay = 1;
                        }
                        if ($distDay > self::WORKING_DAY_WINDOW) {
                            $distOverdue = true;
                            $distOverdueDays = $distDay - self::WORKING_DAY_WINDOW;
                        }
                        if ($distDay === 1) {
                            $dayCounts['day1']++;
                        } elseif ($distDay === 2) {
                            $dayCounts['day2']++;
                        } elseif ($distDay === 3) {
                            $dayCounts['day3']++;
                        } else {
                            $dayCounts['day4plus']++;
                        }
                    } else {
                        $dayCounts['pending']++;
                        if ($distAnchorCarbon !== null) {
                            $pendingElapsed = self::workingDaysBetween($distAnchorCarbon, $today);
                            if ($pendingElapsed >= self::WORKING_DAY_WINDOW) {
                                $distOverdue = true;
                                $distOverdueDays = $pendingElapsed - (self::WORKING_DAY_WINDOW - 1);
                            }
                        }
                    }
                    $office['dist_day'] = $distDay;
                    $office['dist_overdue'] = $distOverdue;
                    $office['dist_overdue_days'] = $distOverdueDays;

                    $office['receipt_deadline'] = self::receiptDeadlineMeta(null, true);
                    $office['receipt_overdue'] = false;

                    if (! empty($office['received'])) {
                        $recvCount++;
                    }
                    if (! empty($office['retrieved'])) {
                        $retCount++;
                    }

                    $status = self::officeStatus(
                        ! empty($office['distributed']),
                        ! empty($office['received']),
                        ! empty($office['retrieved']),
                        $newerOut,
                        $olderStillOut,
                        $office['receipt_overdue']
                    );
                    $office['status'] = $status;
                    $office['status_label'] = self::statusLabel($status);
                    $office['status_short'] = self::statusShort($status);
                }
                unset($office);

                $revision['offices'] = array_values($revision['offices']);
                usort($revision['offices'], function ($a, $b) {
                    // Pending offices at the top; already distributed/done offices at the bottom.
                    $doneA = ! empty($a['distributed']) ? 1 : 0;
                    $doneB = ! empty($b['distributed']) ? 1 : 0;
                    if ($doneA !== $doneB) {
                        return $doneA <=> $doneB;
                    }
                    $s = ((int) ($a['sort_order'] ?? PHP_INT_MAX)) <=> ((int) ($b['sort_order'] ?? PHP_INT_MAX));
                    if ($s !== 0) {
                        return $s;
                    }
                    $r = ((int) ($a['row_id'] ?? 0)) <=> ((int) ($b['row_id'] ?? 0));

                    return $r !== 0 ? $r : strcasecmp((string) $a['office_name'], (string) $b['office_name']);
                });

                // Distribution 3-working-day window summary for this revision
                $distPct = $totalOffices > 0 ? (int) round(($distCount / $totalOffices) * 100) : 0;
                $recvPct = $totalOffices > 0 ? (int) round(($recvCount / $totalOffices) * 100) : 0;
                $retPct = $totalOffices > 0 ? (int) round(($retCount / $totalOffices) * 100) : 0;

                $windowStatus = 'not_started';
                $windowLabel = 'Not started';
                $windowTone = 'muted';
                $windowOverdue = false;
                $windowDueDate = '';

                if ($totalOffices > 0 && $distCount >= $totalOffices) {
                    if ($dayCounts['day4plus'] > 0) {
                        $windowStatus = 'overdue';
                        $windowLabel = 'Distributed · Overdue (' . $dayCounts['day4plus'] . ' late)';
                        $windowTone = 'danger';
                        $windowOverdue = true;
                    } else {
                        $windowStatus = 'complete';
                        $windowLabel = 'All distributed';
                        $windowTone = 'ok';
                    }
                } elseif ($distAnchorCarbon !== null) {
                    $elapsed = self::workingDaysBetween($distAnchorCarbon, $today);
                    $dueCarbon = self::addWorkingDays($distAnchorCarbon, self::WORKING_DAY_WINDOW - 1);
                    $windowDueDate = $dueCarbon->format('M d, Y');
                    if ($elapsed >= self::WORKING_DAY_WINDOW) {
                        $over = $elapsed - (self::WORKING_DAY_WINDOW - 1);
                        $windowStatus = 'overdue';
                        $windowLabel = 'Overdue · ' . $over . ' working ' . ($over === 1 ? 'day' : 'days');
                        $windowTone = 'danger';
                        $windowOverdue = true;
                    } elseif ($elapsed === self::WORKING_DAY_WINDOW - 1) {
                        $windowStatus = 'day3';
                        $windowLabel = 'Day 3/3 · Due today';
                        $windowTone = 'warn';
                    } else {
                        $dayNum = $elapsed + 1;
                        $left = (self::WORKING_DAY_WINDOW - 1) - $elapsed;
                        $windowStatus = 'day' . $dayNum;
                        $windowLabel = 'Day ' . $dayNum . '/3 · ' . $left . ' working ' . ($left === 1 ? 'day' : 'days') . ' left';
                        $windowTone = $dayNum === 2 ? 'warn' : 'info';
                    }
                }

                $revision['is_lead'] = $isLeadRev;
                $revision['total_offices'] = $totalOffices;
                $revision['distributed_count'] = $distCount;
                $revision['pending_distribution_count'] = max(0, $totalOffices - $distCount);
                $revision['received_count'] = $recvCount;
                $revision['awaiting_receipt_count'] = max(0, $distCount - $recvCount);
                $revision['overdue_receipt_count'] = $overdueReceiptCount;
                $revision['retrieved_count'] = $retCount;
                $revision['pending_retrieval_count'] = max(0, $totalOffices - $retCount);
                $revision['distributed_pct'] = $distPct;
                $revision['received_pct'] = $recvPct;
                $revision['retrieved_pct'] = $retPct;
                $revision['first_dist_date'] = $firstDistIso !== '' ? self::formatDate($firstDistIso) : '';
                $revision['first_dist_date_iso'] = $firstDistIso;
                $revision['day_counts'] = $dayCounts;
                $revision['dist_window'] = [
                    'status' => $windowStatus,
                    'label' => $windowLabel,
                    'tone' => $windowTone,
                    'overdue' => $windowOverdue,
                    'due_date' => $windowDueDate,
                ];
            }
            unset($revision);

            // Determine whether the entire document family is completed:
            // Lead revision must be 100% distributed & 100% received,
            // AND every office's old copy (if revised) must be retrieved.
            $lead = $familyRevs[0];
            $leadDone = ($lead['total_offices'] ?? 0) > 0
                && ($lead['distributed_count'] ?? 0) >= ($lead['total_offices'] ?? 0)
                && ($lead['received_count'] ?? 0) >= ($lead['total_offices'] ?? 0);

            $oldCopyTotal = count($oldCopyByOffice);
            $oldCopyRetrievedTotal = 0;
            $oldCopyPendingTotal = 0;
            foreach ($oldCopyByOffice as $oc) {
                if (! empty($oc['retrieved'])) {
                    $oldCopyRetrievedTotal++;
                } else {
                    $oldCopyPendingTotal++;
                }
            }

            // Build unified Rev 1 office roster:
            // Every office in Rev 1's distribution list PLUS every office holding an older revision copy
            // (since offices with the obsolete copy must also receive the revised document).
            $unifiedByOffice = [];
            foreach ($lead['offices'] as $lo) {
                $oid = (int) $lo['office_id'];
                $oc = $oldCopyByOffice[$oid] ?? null;
                $lo['in_lead_dist'] = true;
                if ($oc !== null) {
                    $lo['old_copy'] = ! empty($oc['retrieved']) ? 'retrieved' : 'pending';
                    $lo['old_copy_request_ids'] = array_values(array_unique($oc['old_request_ids']));
                    $lo['old_copy_retrieved_on'] = (string) ($oc['retrieved_on'] ?? '');
                    $lo['old_copy_retrieved_by'] = (string) ($oc['retrieved_by'] ?? '');
                } else {
                    $lo['old_copy'] = 'none';
                    $lo['old_copy_request_ids'] = [];
                    $lo['old_copy_retrieved_on'] = '';
                    $lo['old_copy_retrieved_by'] = '';
                }
                $unifiedByOffice[$oid] = $lo;
            }
            $addedPendingFromOld = 0;
            foreach ($oldCopyByOffice as $oid => $oc) {
                if (isset($unifiedByOffice[$oid])) {
                    continue;
                }
                $addedPendingFromOld++;
                $unifiedByOffice[$oid] = [
                    'row_id' => (int) ($oc['row_id'] ?? 0),
                    'sort_order' => (int) ($oc['sort_order'] ?? PHP_INT_MAX),
                    'office_id' => $oid,
                    'office_code' => $oc['office_code'],
                    'office_name' => $oc['office_name'],
                    'copies' => (int) ($oc['copies'] ?? 1),
                    'in_lead_dist' => true,
                    'distributed' => false,
                    'distributed_date_iso' => '',
                    'distributed_date' => '',
                    'distributed_at' => '',
                    'distributed_by' => '',
                    'dist_day' => null,
                    'received' => false,
                    'received_at' => '',
                    'received_by' => '',
                    'receipt_deadline' => self::receiptDeadlineMeta(null, true),
                    'receipt_overdue' => false,
                    'retrieved' => ! empty($oc['retrieved']),
                    'retrieved_on' => (string) ($oc['retrieved_on'] ?? ''),
                    'retrieved_by' => (string) ($oc['retrieved_by'] ?? ''),
                    'old_copy' => ! empty($oc['retrieved']) ? 'retrieved' : 'pending',
                    'old_copy_request_ids' => array_values(array_unique($oc['old_request_ids'])),
                    'old_copy_retrieved_on' => (string) ($oc['retrieved_on'] ?? ''),
                    'old_copy_retrieved_by' => (string) ($oc['retrieved_by'] ?? ''),
                    'status' => 'pending_distribution',
                    'status_label' => self::statusLabel('pending_distribution'),
                    'status_short' => self::statusShort('pending_distribution'),
                ];
            }
            $unifiedOffices = array_values($unifiedByOffice);
            usort($unifiedOffices, function ($a, $b) use ($oldCopyTotal) {
                // Pending offices (not yet distributed OR old copy still pending retrieval) at the top;
                // fully distributed & retrieved offices at the bottom, preserving draggable sort_order within each group.
                $aDone = ! empty($a['distributed']) && ($oldCopyTotal === 0 || ($a['old_copy'] ?? 'none') !== 'pending') ? 1 : 0;
                $bDone = ! empty($b['distributed']) && ($oldCopyTotal === 0 || ($b['old_copy'] ?? 'none') !== 'pending') ? 1 : 0;
                if ($aDone !== $bDone) {
                    return $aDone <=> $bDone;
                }
                $s = ((int) ($a['sort_order'] ?? PHP_INT_MAX)) <=> ((int) ($b['sort_order'] ?? PHP_INT_MAX));
                if ($s !== 0) {
                    return $s;
                }
                $r = ((int) ($a['row_id'] ?? 0)) <=> ((int) ($b['row_id'] ?? 0));

                return $r !== 0 ? $r : strcasecmp((string) $a['office_name'], (string) $b['office_name']);
            });

            // Recalculate lead revision totals across the unified office roster so
            // Distributed & Received fractions reflect ALL offices needing the revised copy.
            if ($addedPendingFromOld > 0) {
                $uTotal = count($unifiedOffices);
                $uDist = (int) ($familyRevs[0]['distributed_count'] ?? 0);
                $uRecv = (int) ($familyRevs[0]['received_count'] ?? 0);
                $familyRevs[0]['total_offices'] = $uTotal;
                $familyRevs[0]['pending_distribution_count'] = max(0, $uTotal - $uDist);
                $familyRevs[0]['distributed_pct'] = $uTotal > 0 ? (int) round(($uDist / $uTotal) * 100) : 0;
                $familyRevs[0]['received_pct'] = $uTotal > 0 ? (int) round(($uRecv / $uTotal) * 100) : 0;
                $familyRevs[0]['day_counts']['pending'] = max(0, $uTotal - $uDist);

                // Recompute 3-working-day distribution window since distribution is not yet complete
                $firstIso = (string) ($familyRevs[0]['first_dist_date_iso'] ?? '');
                if ($firstIso !== '') {
                    $firstCarbon = Carbon::parse($firstIso, 'Asia/Manila')->startOfDay();
                    $elapsed = self::workingDaysBetween($firstCarbon, $today);
                    $dueCarbon = self::addWorkingDays($firstCarbon, self::WORKING_DAY_WINDOW - 1);
                    if ($elapsed >= self::WORKING_DAY_WINDOW) {
                        $over = $elapsed - (self::WORKING_DAY_WINDOW - 1);
                        $familyRevs[0]['dist_window'] = [
                            'status' => 'overdue',
                            'label' => 'Overdue · ' . $over . ' working ' . ($over === 1 ? 'day' : 'days'),
                            'tone' => 'danger',
                            'overdue' => true,
                            'due_date' => $dueCarbon->format('M d, Y'),
                        ];
                    } elseif ($elapsed === self::WORKING_DAY_WINDOW - 1) {
                        $familyRevs[0]['dist_window'] = [
                            'status' => 'day3',
                            'label' => 'Day 3/3 · Due today',
                            'tone' => 'warn',
                            'overdue' => false,
                            'due_date' => $dueCarbon->format('M d, Y'),
                        ];
                    } else {
                        $dayNum = $elapsed + 1;
                        $left = (self::WORKING_DAY_WINDOW - 1) - $elapsed;
                        $familyRevs[0]['dist_window'] = [
                            'status' => 'day' . $dayNum,
                            'label' => 'Day ' . $dayNum . '/3 · ' . $left . ' working ' . ($left === 1 ? 'day' : 'days') . ' left',
                            'tone' => $dayNum === 2 ? 'warn' : 'info',
                            'overdue' => false,
                            'due_date' => $dueCarbon->format('M d, Y'),
                        ];
                    }
                }
            }

            $familyRevs[0]['unified_offices'] = $unifiedOffices;
            $familyRevs[0]['old_request_ids'] = array_values(array_unique($oldRequestIds));
            $familyRevs[0]['old_copy_total'] = $oldCopyTotal;
            $familyRevs[0]['old_copy_retrieved'] = $oldCopyRetrievedTotal;
            $familyRevs[0]['old_copy_pending'] = $oldCopyPendingTotal;

            $lead = $familyRevs[0];
            $leadDone = ($lead['total_offices'] ?? 0) > 0
                && ($lead['distributed_count'] ?? 0) >= ($lead['total_offices'] ?? 0)
                && ($lead['received_count'] ?? 0) >= ($lead['total_offices'] ?? 0);
            $isCompleted = $leadDone && $oldCopyPendingTotal === 0;

            $families[] = [
                'doc_no' => $lead['doc_no'],
                'doc_title' => $lead['doc_title'] !== '' ? $lead['doc_title'] : 'Untitled',
                'latest_rev' => (int) $lead['revise_no'],
                'is_completed' => $isCompleted,
                'old_copy_total' => $oldCopyTotal,
                'old_copy_retrieved' => $oldCopyRetrievedTotal,
                'old_copy_pending' => $oldCopyPendingTotal,
                'revisions' => $familyRevs,
            ];
        }

        usort($families, fn ($a, $b) => strnatcasecmp((string) $a['doc_no'], (string) $b['doc_no']));

        return $families;
    }

    // =====================================================================
    // SECTION: BATCH ACTIONS (DISTRIBUTE & RETRIEVE FROM MONITORING)
    // =====================================================================

    /**
     * Marks selected offices on a document revision as distributed on $date (default today).
     *
     * @param  list<int>  $officeIds
     * @return array{ok: bool, count: int, message: string}
     */
    public static function markOfficesDistributed(
        int $requestId,
        array $officeIds,
        ?string $date = null,
        ?int $userId = null
    ): array {
        $officeIds = array_values(array_unique(array_filter(array_map('intval', $officeIds), fn ($id) => $id > 0)));
        if ($requestId < 1 || $officeIds === []) {
            return ['ok' => false, 'count' => 0, 'message' => 'Select at least one office to mark as distributed.'];
        }

        $dist = DB::table('dcs_document_distribution')
            ->where('request_id', $requestId)
            ->orderByDesc('id')
            ->first();
        if (! $dist) {
            return ['ok' => false, 'count' => 0, 'message' => 'Distribution record not found for this document.'];
        }

        $dateIso = self::sortDate($date) ?: Carbon::now('Asia/Manila')->format('Y-m-d');
        $now = Carbon::now('Asia/Manila');
        $actorId = $userId ?: (int) (auth()->id() ?? 0);

        $update = [];
        if (Schema::hasColumn('dcs_distribution_offices', 'distribution_date')) {
            $update['distribution_date'] = $dateIso;
        }
        if (Schema::hasColumn('dcs_distribution_offices', 'distributed_at')) {
            $update['distributed_at'] = $now;
        }
        if (Schema::hasColumn('dcs_distribution_offices', 'distributed_by') && $actorId > 0) {
            $update['distributed_by'] = $actorId;
        }

        if ($update === []) {
            return ['ok' => false, 'count' => 0, 'message' => 'Distribution tracking columns are not available yet.'];
        }

        $updated = 0;
        $hasSortOrder = Schema::hasColumn('dcs_distribution_offices', 'sort_order');
        $maxSort = $hasSortOrder
            ? (int) (DB::table('dcs_distribution_offices')->where('distribution_id', $dist->id)->max('sort_order') ?? 0)
            : 0;

        $existingIds = DB::table('dcs_distribution_offices')
            ->where('distribution_id', $dist->id)
            ->whereIn('office_id', $officeIds)
            ->pluck('office_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($existingIds !== []) {
            $updated += DB::table('dcs_distribution_offices')
                ->where('distribution_id', $dist->id)
                ->whereIn('office_id', $existingIds)
                ->update($update);
        }

        // For revised documents: if an office from the prior revision isn't yet in Rev 1's
        // dcs_distribution_offices, insert it now so it is officially distributed & tracked!
        $missingIds = array_values(array_diff($officeIds, $existingIds));
        foreach ($missingIds as $oid) {
            $maxSort++;
            $insertRow = array_merge($update, [
                'distribution_id' => $dist->id,
                'office_id' => $oid,
                'copies' => 1,
            ]);
            if ($hasSortOrder) {
                $insertRow['sort_order'] = $maxSort;
            }
            DB::table('dcs_distribution_offices')->insert($insertRow);
            $updated++;
        }

        if (empty($dist->doc_distribution_date_actual)) {
            DB::table('dcs_document_distribution')
                ->where('id', $dist->id)
                ->update([
                    'doc_distribution_date_actual' => $dateIso,
                    'doc_distribution_time_actual' => $dist->doc_distribution_time_actual ?: $now->format('H:i:s'),
                ]);
        }

        OfficeIntakeHelper::bumpOfficeInventoryCache();
        self::clearPendingDistributionBadgeCache();

        $label = $updated === 1 ? '1 office' : "{$updated} offices";

        return [
            'ok' => true,
            'count' => (int) $updated,
            'message' => "Marked {$label} as distributed on " . self::formatDate($dateIso) . '.',
        ];
    }

    /**
     * Clears distributed status for selected offices that have NOT yet been received.
     *
     * @param  list<int>  $officeIds
     * @return array{ok: bool, count: int, message: string}
     */
    public static function unmarkOfficesDistributed(int $requestId, array $officeIds): array
    {
        $officeIds = array_values(array_unique(array_filter(array_map('intval', $officeIds), fn ($id) => $id > 0)));
        if ($requestId < 1 || $officeIds === []) {
            return ['ok' => false, 'count' => 0, 'message' => 'Select at least one office.'];
        }

        $dist = DB::table('dcs_document_distribution')
            ->where('request_id', $requestId)
            ->orderByDesc('id')
            ->first();
        if (! $dist) {
            return ['ok' => false, 'count' => 0, 'message' => 'Distribution record not found.'];
        }

        $update = [];
        if (Schema::hasColumn('dcs_distribution_offices', 'distribution_date')) {
            $update['distribution_date'] = null;
        }
        if (Schema::hasColumn('dcs_distribution_offices', 'distributed_at')) {
            $update['distributed_at'] = null;
        }
        if (Schema::hasColumn('dcs_distribution_offices', 'distributed_by')) {
            $update['distributed_by'] = null;
        }

        $q = DB::table('dcs_distribution_offices')
            ->where('distribution_id', $dist->id)
            ->whereIn('office_id', $officeIds);
        if (Schema::hasColumn('dcs_distribution_offices', 'office_received_at')) {
            $q->whereNull('office_received_at');
        }

        $updated = $q->update($update);

        return [
            'ok' => true,
            'count' => (int) $updated,
            'message' => $updated > 0
                ? 'Reverted ' . ($updated === 1 ? '1 office' : "{$updated} offices") . ' to pending distribution.'
                : 'No unreceived offices were changed.',
        ];
    }

    /**
     * Marks selected offices on a document revision (typically an older/obsolete revision) as Retrieved.
     * Creates dcs_document_retrieval + dcs_retrieval_offices rows as needed so controllers never have
     * to reopen the Registration Edit screen for each returned copy.
     *
     * @param  list<int>  $officeIds
     * @return array{ok: bool, count: int, message: string}
     */
    public static function markOfficesRetrieved(
        int $requestId,
        array $officeIds,
        ?string $date = null,
        ?int $userId = null
    ): array {
        $officeIds = array_values(array_unique(array_filter(array_map('intval', $officeIds), fn ($id) => $id > 0)));
        if ($requestId < 1 || $officeIds === []) {
            return ['ok' => false, 'count' => 0, 'message' => 'Select at least one office to mark as retrieved.'];
        }

        if (! Schema::hasTable('dcs_document_retrieval') || ! Schema::hasTable('dcs_retrieval_offices')) {
            return ['ok' => false, 'count' => 0, 'message' => 'Retrieval tables are not available.'];
        }

        $dateIso = self::sortDate($date) ?: Carbon::now('Asia/Manila')->format('Y-m-d');
        $now = Carbon::now('Asia/Manila');
        $timeStr = $now->format('H:i:s');
        $actorId = $userId ?: (int) (auth()->id() ?? 0);

        $retHeader = DB::table('dcs_document_retrieval')
            ->where('request_id', $requestId)
            ->orderByDesc('id')
            ->first();

        if (! $retHeader) {
            $creatorId = $actorId > 0
                ? $actorId
                : (int) (DB::table('dcs_document_requests')->where('id', $requestId)->value('created_by') ?? 0);
            if ($creatorId < 1) {
                $accTbl = Schema::hasTable('sys_account') ? 'sys_account' : 'account';
                $creatorId = (int) (DB::table($accTbl)->orderBy('id')->value('id') ?? 1);
            }
            $insertHeader = ['request_id' => $requestId];
            if (Schema::hasColumn('dcs_document_retrieval', 'created_by')) {
                $insertHeader['created_by'] = $creatorId;
            }
            if (Schema::hasColumn('dcs_document_retrieval', 'created_at')) {
                $insertHeader['created_at'] = $now;
            }
            if (Schema::hasColumn('dcs_document_retrieval', 'updated_at')) {
                $insertHeader['updated_at'] = $now;
            }
            $retId = (int) DB::table('dcs_document_retrieval')->insertGetId($insertHeader);
        } else {
            $retId = (int) $retHeader->id;
        }

        // Pull distributed copy counts so new retrieval rows preserve copies accurately
        $dist = DB::table('dcs_document_distribution')
            ->where('request_id', $requestId)
            ->orderByDesc('id')
            ->first();
        $copiesByOffice = $dist
            ? DB::table('dcs_distribution_offices')
                ->where('distribution_id', $dist->id)
                ->whereIn('office_id', $officeIds)
                ->pluck('copies', 'office_id')
                ->all()
            : [];

        $hasStatus = Schema::hasColumn('dcs_retrieval_offices', 'retrieval_status');
        $hasDate = Schema::hasColumn('dcs_retrieval_offices', 'retrieval_date');
        $hasTime = Schema::hasColumn('dcs_retrieval_offices', 'retrieval_time');
        $hasBy = Schema::hasColumn('dcs_retrieval_offices', 'retrieved_by');
        $hasCreated = Schema::hasColumn('dcs_retrieval_offices', 'created_at');
        $hasUpdated = Schema::hasColumn('dcs_retrieval_offices', 'updated_at');

        $count = 0;
        foreach ($officeIds as $officeId) {
            $existing = DB::table('dcs_retrieval_offices')
                ->where('retrieval_id', $retId)
                ->where('office_id', $officeId)
                ->first();

            $payload = [];
            if ($hasStatus) {
                $payload['retrieval_status'] = 'retrieved';
            }
            if ($hasDate) {
                $payload['retrieval_date'] = $dateIso;
            }
            if ($hasTime) {
                $payload['retrieval_time'] = $timeStr;
            }
            if ($hasBy && $actorId > 0) {
                $payload['retrieved_by'] = $actorId;
            }
            if ($hasUpdated) {
                $payload['updated_at'] = $now;
            }

            if ($existing) {
                DB::table('dcs_retrieval_offices')
                    ->where('id', $existing->id)
                    ->update($payload);
            } else {
                $payload['retrieval_id'] = $retId;
                $payload['office_id'] = $officeId;
                $payload['copies'] = max(1, (int) ($copiesByOffice[$officeId] ?? 1));
                if ($hasCreated) {
                    $payload['created_at'] = $now;
                }
                DB::table('dcs_retrieval_offices')->insert($payload);
            }
            $count++;
        }

        $label = $count === 1 ? '1 office' : "{$count} offices";

        return [
            'ok' => true,
            'count' => $count,
            'message' => "Marked {$label} as retrieved on " . self::formatDate($dateIso) . '.',
        ];
    }

    /**
     * Marks or reverts retrieval for selected offices across BOTH the revised document (Rev 1)
     * and its older revision(s) (Rev 0), so Registration Edit's Document Retrieval section
     * reflects the exact status immediately.
     *
     * @param  list<int>  $oldRequestIds
     * @param  list<int>  $officeIds
     * @return array{ok: bool, count: int, message: string}
     */
    public static function syncRetrievalForFamily(
        int $leadRequestId,
        array $oldRequestIds,
        array $officeIds,
        bool $markRetrieved,
        ?string $date = null,
        ?int $userId = null
    ): array {
        $targetReqIds = array_values(array_unique(array_filter(
            array_map('intval', array_merge([$leadRequestId], $oldRequestIds)),
            fn ($id) => $id > 0
        )));
        if ($targetReqIds === []) {
            return ['ok' => false, 'count' => 0, 'message' => 'No target revision found for retrieval.'];
        }

        $totalUpdated = 0;
        foreach ($targetReqIds as $reqId) {
            $res = $markRetrieved
                ? self::markOfficesRetrieved($reqId, $officeIds, $date, $userId)
                : self::unmarkOfficesRetrieved($reqId, $officeIds);
            if (empty($res['ok'])) {
                return $res;
            }
            $totalUpdated += (int) ($res['count'] ?? 0);
        }

        return ['ok' => true, 'count' => $totalUpdated, 'message' => 'Updated retrieval records.'];
    }

    /**
     * Reverts selected offices on a revision back to Pending retrieval.
     *
     * @param  list<int>  $officeIds
     * @return array{ok: bool, count: int, message: string}
     */
    public static function unmarkOfficesRetrieved(int $requestId, array $officeIds): array
    {
        $officeIds = array_values(array_unique(array_filter(array_map('intval', $officeIds), fn ($id) => $id > 0)));
        if ($requestId < 1 || $officeIds === []) {
            return ['ok' => false, 'count' => 0, 'message' => 'Select at least one office.'];
        }

        $retHeader = DB::table('dcs_document_retrieval')
            ->where('request_id', $requestId)
            ->orderByDesc('id')
            ->first();
        if (! $retHeader) {
            return ['ok' => true, 'count' => 0, 'message' => 'No retrieval record to revert.'];
        }

        $payload = [];
        if (Schema::hasColumn('dcs_retrieval_offices', 'retrieval_status')) {
            $payload['retrieval_status'] = 'pending';
        }
        if (Schema::hasColumn('dcs_retrieval_offices', 'retrieval_date')) {
            $payload['retrieval_date'] = null;
        }
        if (Schema::hasColumn('dcs_retrieval_offices', 'retrieval_time')) {
            $payload['retrieval_time'] = null;
        }
        if (Schema::hasColumn('dcs_retrieval_offices', 'retrieved_by')) {
            $payload['retrieved_by'] = null;
        }

        $updated = DB::table('dcs_retrieval_offices')
            ->where('retrieval_id', $retHeader->id)
            ->whereIn('office_id', $officeIds)
            ->update($payload);

        return [
            'ok' => true,
            'count' => (int) $updated,
            'message' => $updated > 0
                ? 'Reverted ' . ($updated === 1 ? '1 office' : "{$updated} offices") . ' to pending retrieval.'
                : 'No retrieval rows were changed.',
        ];
    }

    // =====================================================================
    // SECTION: STATUS, CLOSING, FILTERING, SUMMARY
    // =====================================================================

    /**
     * Compute the canonical per-office distribution/retrieval status key from lifecycle flags.
     */
    private static function officeStatus(
        bool $distributed,
        bool $received,
        bool $retrieved,
        bool $newerOut,
        bool $olderStillOut,
        bool $receiptOverdue
    ): string {
        if ($retrieved) {
            return 'retrieved';
        }
        if ($newerOut) {
            return 'still_out';
        }
        if (! $distributed) {
            return 'pending_distribution';
        }
        if ($receiptOverdue && ! $received) {
            return 'overdue_receipt';
        }
        if ($olderStillOut) {
            return $received ? 'received_previous_out' : 'awaiting_previous_out';
        }

        return $received ? 'received' : 'awaiting';
    }

    /**
     * Map an internal office status key to a short badge label for tables/cards.
     */
    public static function statusShort(string $status): string
    {
        return match ($status) {
            'retrieved' => 'Retrieved',
            'still_out' => 'Pending return',
            'pending_distribution' => 'Not yet distributed',
            'overdue_receipt' => 'Overdue receipt',
            'received_previous_out', 'awaiting_previous_out' => 'Old copy still out',
            'received' => 'Received',
            default => 'Waiting receipt',
        };
    }

    /**
     * Map an internal office status key to a descriptive tooltip/status sentence.
     */
    public static function statusLabel(string $status): string
    {
        return match ($status) {
            'retrieved' => 'Retrieved',
            'still_out' => 'Pending return — old copy not yet retrieved',
            'pending_distribution' => 'Not yet distributed by Admin DCS',
            'overdue_receipt' => 'Overdue — past 3 working days without office receipt',
            'received_previous_out' => 'Received — previous copy not yet retrieved',
            'awaiting_previous_out' => 'Waiting receipt — previous copy not yet retrieved',
            'received' => 'Received',
            default => 'Distributed — waiting for office receipt',
        };
    }

    /**
     * Removes document families that are 100% distributed & received on their latest revision
     * AND have 0 pending retrievals on any older revision.
     * When a document is later revised, the new revision has un-distributed/un-received offices
     * and the older revision has pending retrievals, so it automatically re-appears.
     *
     * @param  list<array<string, mixed>>  $families
     * @return list<array<string, mixed>>
     */
    private static function omitFullyClosed(array $families): array
    {
        return array_values(array_filter($families, fn (array $family) => empty($family['is_completed'])));
    }

    /**
     * @param  list<array<string, mixed>>  $families
     * @return list<array<string, mixed>>
     */
    private static function filterSearch(array $families, string $search): array
    {
        $search = trim($search);
        if ($search === '') {
            return $families;
        }
        $needle = mb_strtolower($search);

        return array_values(array_filter($families, function (array $family) use ($needle) {
            $hay = mb_strtolower($family['doc_no'] . ' ' . $family['doc_title']);
            if (str_contains($hay, $needle)) {
                return true;
            }
            foreach ($family['revisions'] as $revision) {
                $typeHay = mb_strtolower(
                    trim((string) ($revision['doc_type_name'] ?? ''))
                    . ' '
                    . trim((string) ($revision['sub_type_name'] ?? ''))
                    . ' '
                    . trim((string) ($revision['keywords'] ?? ''))
                );
                if (trim($typeHay) !== '' && str_contains($typeHay, $needle)) {
                    return true;
                }
                foreach ($revision['offices'] as $office) {
                    $officeHay = mb_strtolower($office['office_code'] . ' ' . $office['office_name']);
                    if (str_contains($officeHay, $needle)) {
                        return true;
                    }
                }
            }

            return false;
        }));
    }

    /**
     * @param  list<array<string, mixed>>  $families
     * @return list<array<string, mixed>>
     */
    private static function filterStatus(array $families, string $status): array
    {
        $status = strtolower(trim($status));
        if ($status === '' || $status === 'all') {
            return $families;
        }

        return array_values(array_filter($families, function (array $family) use ($status) {
            $lead = $family['revisions'][0] ?? null;
            if (! $lead) {
                return false;
            }

            return match ($status) {
                'pending_distribution' => (int) ($lead['pending_distribution_count'] ?? 0) > 0,
                'overdue_distribution' => ! empty($lead['dist_window']['overdue']),
                'awaiting' => (int) ($lead['awaiting_receipt_count'] ?? 0) > 0,
                'overdue_receipt' => (int) ($lead['overdue_receipt_count'] ?? 0) > 0,
                'previous_out' => (int) ($family['old_copy_pending'] ?? 0) > 0,
                'completed' => ! empty($family['is_completed']),
                default => true,
            };
        }));
    }

    /**
     * @param  list<array<string, mixed>>  $families
     */
    private static function summarize(array $families, int $completedCount = 0): array
    {
        $summary = [
            'documents' => count($families),
            'pending_distribution' => 0,
            'awaiting_receipt' => 0,
            'overdue_receipt' => 0,
            'overdue_distribution_docs' => 0,
            'previous_out' => 0,
            'received' => 0,
            'retrieved' => 0,
            'completed_documents' => $completedCount,
        ];

        foreach ($families as $family) {
            $lead = $family['revisions'][0] ?? null;
            if ($lead) {
                $summary['pending_distribution'] += (int) ($lead['pending_distribution_count'] ?? 0);
                $summary['awaiting_receipt'] += (int) ($lead['awaiting_receipt_count'] ?? 0);
                $summary['overdue_receipt'] += (int) ($lead['overdue_receipt_count'] ?? 0);
                $summary['received'] += (int) ($lead['received_count'] ?? 0);
                if (! empty($lead['dist_window']['overdue'])) {
                    $summary['overdue_distribution_docs']++;
                }
            }
            $summary['previous_out'] += (int) ($family['old_copy_pending'] ?? 0);
            $summary['retrieved'] += (int) ($family['old_copy_retrieved'] ?? 0);
        }

        return $summary;
    }

    /**
     * Resolve full display names keyed by account ID for office_received_by, distributed_by, and retrieved_by columns.
     *
     * @param  array<int, object>  $rows
     * @return array<int, string>
     */
    private static function accountDisplayNames(array $rows): array
    {
        $ids = [];
        foreach ($rows as $row) {
            foreach (['office_received_by', 'distributed_by', 'retrieved_by'] as $col) {
                $id = property_exists($row, $col) ? (int) ($row->{$col} ?? 0) : 0;
                if ($id > 0) {
                    $ids[$id] = $id;
                }
            }
        }
        if ($ids === []) {
            return [];
        }

        $table = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
        $names = [];
        foreach (DB::table($table)->whereIn('account_id', array_values($ids))->get(['account_id', 'first_name', 'last_name']) as $row) {
            $names[(int) $row->account_id] = trim(trim((string) ($row->first_name ?? '')) . ' ' . trim((string) ($row->last_name ?? '')));
        }

        return $names;
    }

    /**
     * Return the document type name from a joined row, falling back to req_type_name or 'Unclassified'.
     */
    private static function typeName(object $row): string
    {
        $name = trim((string) ($row->doc_type_name ?? ''));
        if ($name === '') {
            $name = trim((string) ($row->req_type_name ?? ''));
        }

        return $name !== '' ? $name : 'Unclassified';
    }

    /**
     * Interpret mixed DB boolean/flag values (bool, 't'/'f', '1'/'0', 'yes'/'no') as a strict boolean.
     */
    private static function isEnabled(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return ! in_array(strtolower(trim((string) $value)), ['', '0', 'f', 'false', 'no'], true);
    }

    /**
     * Normalize a date-like value to Y-m-d for lexicographic sorting; returns empty string if invalid.
     */
    private static function sortDate(mixed $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Format a date-like value using RegisterQueryHelper::formatSmartDate(), returning '' on invalid input.
     */
    private static function formatDate(mixed $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        try {
            return RegisterQueryHelper::formatSmartDate($value);
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Format a timestamp in Asia/Manila timezone ('M d, Y g:i A'), returning '' on invalid input.
     */
    private static function formatDateTime(mixed $value): string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        try {
            return Carbon::parse($value)->timezone('Asia/Manila')->format('M d, Y g:i A');
        } catch (\Throwable) {
            return '';
        }
    }
}
