<?php

namespace App\View\Components\Dcs;

use App\Helpers\RegisterQueryHelper;
use App\Helpers\ReportHelper;
use App\Services\DcsCustomReportService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Renderless;

/**
 * Shared Livewire report-browser state for Generate Report and Monitoring.
 *
 * Table markup: resources/views/pages/dcs/partials/report-browser.blade.php
 * Data: ReportHelper::payload/data. Do not move this trait into a Blade file.
 *
 * DEBUG MAP:
 *   Filters not affecting table       → $category/$period/$asOf props → ReportHelper
 *   Export columns empty              → $exportColumns / exportOpen wiring
 *   Cache stale after save            → Cache bump keys in trait methods
 */
trait InteractsWithDcsReport
{
    public string $category = 'masterlist';
    public string $sub = '';
    public string $period = 'annually';
    public string $asOf = '';
    public string $dateFrom = '';
    public string $dateTo = '';
    public string $originator = '';
    public string $sourceUnit = '';
    public string $revisionStatus = 'all';
    public string $revNo = '';
    public array $subTypeIds = [];
    public string $monitoringDocType = '';
    public array $monitoringSubTypeIds = [];
    public string $formYear = '';
    public string $sortBy = 'effectivity_date';
    public string $sortDir = 'asc';
    public bool $exportOpen = false;
    public bool $filterOpen = false;
    public array $filterSnapshot = [];
    public bool $columnsOpen = false;
    public array $exportColumns = [];
    public array $selectedMlIds = [];
    public string $error = '';
    public array $result = [];
    public int $previewPage = 1;
    /** Server cache key for the full row set. The browser only receives the current page. */
    public string $reportCacheKey = '';
    /** Masterlist ids for select-all. Kept separate so the row payload stays off the page. */
    public array $allMlIds = [];

    /**
     * Supports DCS maintainability for: mount.
     */
    public function mount(): void
    {
        $this->asOf = now('Asia/Manila')->toDateString();
        $this->category = match (request()->route()?->getName()) {
            'dcs.reports.opcr' => 'opcr',
            'dcs.reports.others' => 'others',
            default => 'masterlist',
        };
        // Masterlist / Monitoring / OPCR default to all-time so older registration
        // dates (common for External docs) are not hidden by the annual window.
        if (in_array($this->category, ['masterlist', 'monitoring', 'opcr', 'others'], true)) {
            $this->period = 'all';
        }
        if (in_array($this->category, ['opcr', 'monitoring'], true)) {
            $this->revisionStatus = 'all';
        }
        if ($this->category === 'others') {
            $this->loadReport();
        }
    }

    /**
     * Supports DCS maintainability for: go preview page.
     */
    public function goPreviewPage(int $page): void
    {
        $this->previewPage = max(1, $page);
    }

    /**
     * On-screen tables show one page so a large report does not freeze the browser.
     * Export and print still use the full result.
     * /
     * @param  list<array<string, mixed>>  $rows
     * @return array{rows: list<array<string, mixed>>, page: int, last: int, total: int, from: int}
     */
    public function slicePreviewRows(array $rows): array
    {
        $rows = array_values($rows);
        $perPage = 40;
        $total = count($rows);
        $last = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $this->previewPage), $last);
        $slice = array_slice($rows, ($page - 1) * $perPage, $perPage);

        return [
            'rows' => $slice,
            'page' => $page,
            'last' => $last,
            'total' => $total,
            'from' => $total === 0 ? 0 : (($page - 1) * $perPage) + 1,
        ];
    }

    /**
     * Supports DCS maintainability for: with.
     */
    public function with(): array
    {
        $filters = Cache::remember('dcs.report.filter-options.v4', 30, function () {
            $originators = collect();
            if (Schema::hasTable('dcs_originators')) {
                $hiddenNames = [];
                try {
                    if (Schema::hasTable('dcs_office_hidden_suggestions')
                        && Schema::hasColumn('dcs_office_hidden_suggestions', 'kind')
                        && Schema::hasColumn('dcs_office_hidden_suggestions', 'value_key')
                    ) {
                        $hiddenNames = DB::table('dcs_office_hidden_suggestions')
                            ->whereIn('kind', ['originator', 'admin_originator'])
                            ->pluck('value_key')
                            ->map(fn ($v) => mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $v)) ?? ''))
                            ->filter()
                            ->values()
                            ->all();
                    }
                } catch (\Throwable) {
                    $hiddenNames = [];
                }

                $q = DB::table('dcs_originators as o')
                    ->where(function ($w) {
                        if (Schema::hasTable('dcs_masterlist_originators')) {
                            $w->whereExists(function ($sub) {
                                $sub->select(DB::raw(1))
                                    ->from('dcs_masterlist_originators as mo')
                                    ->join('dcs_masterlist_registration as ml', 'ml.id', '=', 'mo.masterlist_id')
                                    ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                                    ->whereColumn('mo.originator_id', 'o.id')
                                    ->whereNull('dr.deleted_at')
                                    ->where(function ($d) {
                                        if (Schema::hasColumn('dcs_document_requests', 'is_draft')) {
                                            $d->whereNull('dr.is_draft')->orWhere('dr.is_draft', false);
                                        }
                                    });
                            });
                        }
                        if (Schema::hasColumn('dcs_masterlist_registration', 'originator_id')) {
                            $w->orWhereExists(function ($sub) {
                                $sub->select(DB::raw(1))
                                    ->from('dcs_masterlist_registration as ml')
                                    ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                                    ->whereColumn('ml.originator_id', 'o.id')
                                    ->whereNull('dr.deleted_at')
                                    ->where(function ($d) {
                                        if (Schema::hasColumn('dcs_document_requests', 'is_draft')) {
                                            $d->whereNull('dr.is_draft')->orWhere('dr.is_draft', false);
                                        }
                                    });
                            });
                        }
                    })
                    ->orderBy('o.originator_name')
                    ->get();

                $originators = $q->filter(function ($row) use ($hiddenNames) {
                    $name = preg_replace('/\s+/', ' ', trim((string) ($row->originator_name ?? ''))) ?? '';
                    if ($name === '' || ctype_digit($name)) {
                        return false;
                    }

                    return ! in_array(mb_strtolower($name), $hiddenNames, true);
                })->values();
            }

            return [
                'originators' => $originators,
                'offices' => \App\Helpers\RegisterQueryHelper::applySelectableOfficesFilter(
                    DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_office') ? 'sys_office' : 'office')->where('is_active', true)
                )->orderBy('office_name')->get(),
                'revisionNos' => DB::table('dcs_masterlist_registration')
                    ->whereNotNull('revise_no')
                    ->distinct()
                    ->orderBy('revise_no')
                    ->pluck('revise_no'),
                'allDocTypes' => DB::table('dcs_doc_types')->orderBy('id')->get(['id', 'doc_type_name', 'parent_id']),
            ];
        });
        $allDocTypes = $filters['allDocTypes'];
        $parentId = RegisterQueryHelper::parentTypeIdMap()[$this->sub] ?? null;
        $childTypes = $parentId
            ? $allDocTypes->filter(fn ($d) => (string) $d->parent_id === (string) $parentId)->values()
            : collect();

        return [
            'originators' => $filters['originators'],
            'offices' => $filters['offices'],
            'revisionNos' => $filters['revisionNos'],
            'allDocTypes' => $allDocTypes,
            'childTypes' => $childTypes,
            'isOpcr' => $this->category === 'opcr',
            'isMonitoring' => $this->category === 'monitoring',
            'isOthers' => $this->category === 'others',
            'customReportCatalog' => $this->category === 'others' ? DcsCustomReportService::catalog() : null,
            'formYears' => $this->category === 'monitoring' && $this->sub !== ''
                ? RegisterQueryHelper::monitoringReportYears($this->sub)
                : [],
            'pageTitle' => match ($this->category) {
                'monitoring' => 'Monitoring Reports',
                'opcr' => 'OPCR Targets',
                'others' => 'General Report',
                default => 'Document Masterlist',
            },
            'periodWindow' => $this->periodWindow(),
            'awaitingSubType' => $this->category === 'monitoring'
                && $this->sub !== ''
                && $childTypes->isNotEmpty()
                && $this->subTypeIds === [],
        ];
    }

    /**
     * Supports DCS maintainability for: period window.
     */
    public function periodWindow(): array
    {
        $asOf = $this->asOf !== '' ? $this->asOf : now('Asia/Manila')->toDateString();
        $end = \Carbon\Carbon::parse($asOf)->startOfDay();

        if ($this->period === 'custom') {
            $from = $this->dateFrom !== '' ? $this->dateFrom : null;
            $to = $this->dateTo !== '' ? $this->dateTo : null;
            $fromLabel = $from ? \App\Helpers\RegisterQueryHelper::formatSmartDate($from) : '…';
            $toLabel = $to ? \App\Helpers\RegisterQueryHelper::formatSmartDate($to) : '…';

            return [
                'from' => $from,
                'to' => $to,
                'label' => $fromLabel.' – '.$toLabel,
                'dateLabel' => 'Dates',
            ];
        }

        if ($this->period === 'all') {
            return [
                'from' => null,
                'to' => $end->toDateString(),
                'label' => 'Everything dated on or before '.\App\Helpers\RegisterQueryHelper::formatSmartDate($end),
                'dateLabel' => 'Up to',
            ];
        }

        if ($this->period === 'sem1') {
            $start = $end->copy()->setMonth(1)->startOfMonth();
            $semEnd = $end->copy()->setMonth(6)->endOfMonth()->startOfDay();

            return [
                'from' => $start->toDateString(),
                'to' => $semEnd->toDateString(),
                'label' => '1st Semester ' . $end->year . ' (' . \App\Helpers\RegisterQueryHelper::formatSmartDate($start) . ' – ' . \App\Helpers\RegisterQueryHelper::formatSmartDate($semEnd) . ')',
                'dateLabel' => 'Reference year',
            ];
        }

        if ($this->period === 'sem2') {
            $start = $end->copy()->setMonth(7)->startOfMonth();
            $semEnd = $end->copy()->setMonth(12)->endOfMonth()->startOfDay();

            return [
                'from' => $start->toDateString(),
                'to' => $semEnd->toDateString(),
                'label' => '2nd Semester ' . $end->year . ' (' . \App\Helpers\RegisterQueryHelper::formatSmartDate($start) . ' – ' . \App\Helpers\RegisterQueryHelper::formatSmartDate($semEnd) . ')',
                'dateLabel' => 'Reference year',
            ];
        }

        $start = match ($this->period) {
            'weekly' => $end->copy()->startOfWeek(\Carbon\Carbon::MONDAY),
            'monthly' => $end->copy()->startOfMonth(),
            'quarterly' => $end->copy()->firstOfQuarter(),
            default => $end->copy()->startOfYear(),
        };

        return [
            'from' => $start->toDateString(),
            'to' => $end->toDateString(),
            'label' => \App\Helpers\RegisterQueryHelper::formatSmartDate($start).' – '.\App\Helpers\RegisterQueryHelper::formatSmartDate($end),
            'dateLabel' => match ($this->period) {
                'weekly' => 'Week ending',
                'monthly' => 'Month ending',
                'quarterly' => 'Quarter ending',
                default => 'Year ending',
            },
        ];
    }

    /**
     * Supports DCS maintainability for: select sub.
     */
    public function selectSub(string $sub): void
    {
        $this->exportColumns = [];
        $this->selectedMlIds = [];
        $this->sub = $sub;
        $parentId = RegisterQueryHelper::parentTypeIdMap()[$sub] ?? null;
        $childIds = $parentId
            ? DB::table('dcs_doc_types')
                ->where('parent_id', $parentId)
                ->pluck('id')
                ->map(fn ($id) => (string) $id)
                ->all()
            : [];
        if ($this->category === 'monitoring') {
            $this->monitoringDocType = match ($sub) {
                'internal_docs' => 'Internal',
                'external_docs' => 'External',
                'internal_forms' => 'Internal Forms',
                'forms' => 'Forms',
                'logbooks' => 'Logbooks',
                default => '',
            };
            $this->monitoringSubTypeIds = [];
            $years = RegisterQueryHelper::monitoringReportYears($sub);
            if ($this->formYear !== '' && ! in_array($this->formYear, $years, true)) {
                $this->formYear = '';
            }
            if ($childIds !== []) {
                $this->subTypeIds = [];
                $this->result = [];
                $this->error = '';
                $this->reportCacheKey = '';
                $this->allMlIds = [];

                return;
            }
        }
        $this->subTypeIds = $childIds;
        $this->loadReport();
    }

    /**
     * Supports DCS maintainability for: select sub type.
     */
    public function selectSubType(string $id): void
    {
        $parentId = RegisterQueryHelper::parentTypeIdMap()[$this->sub] ?? null;
        $allIds = $parentId
            ? DB::table('dcs_doc_types')
                ->where('parent_id', $parentId)
                ->pluck('id')
                ->map(fn ($id) => (string) $id)
                ->all()
            : ($this->category === 'others'
                ? DB::table('dcs_doc_types')->whereNotNull('parent_id')->pluck('id')->map(fn ($v) => (string) $v)->all()
                : []);
        $this->subTypeIds = $id === 'all' ? $allIds : [$id];
        $this->loadReport();
    }

    /**
     * Toggle a single sub-type chip on/off outside the filter drawer (Masterlist / OPCR / Others).
     */
    public function toggleSubType(string $id): void
    {
        $id = (string) $id;
        $current = array_values(array_unique(array_map('strval', $this->subTypeIds)));
        if (in_array($id, $current, true)) {
            $next = array_values(array_filter($current, fn (string $v) => $v !== $id));
        } else {
            $next = array_values(array_unique(array_merge($current, [$id])));
        }
        $this->subTypeIds = $next;
        $this->loadReport();
    }

    /**
     * Supports DCS maintainability for: open filters.
     */
    public function openFilters(): void
    {
        $this->columnsOpen = false;
        $this->filterSnapshot = [
            'period' => $this->period,
            'asOf' => $this->asOf,
            'dateFrom' => $this->dateFrom,
            'dateTo' => $this->dateTo,
            'originator' => $this->originator,
            'sourceUnit' => $this->sourceUnit,
            'revisionStatus' => $this->revisionStatus,
            'sortBy' => $this->sortBy,
            'formYear' => $this->formYear,
        ];
        $this->filterOpen = true;
    }

    /**
     * Supports DCS maintainability for: close filters.
     * Restores the snapshot taken on open so clicking outside discards unapplied edits.
     */
    public function closeFilters(): void
    {
        if ($this->filterSnapshot !== []) {
            foreach ($this->filterSnapshot as $prop => $val) {
                if (property_exists($this, $prop)) {
                    $this->{$prop} = $val;
                }
            }
            $this->filterSnapshot = [];
        }
        $this->filterOpen = false;
    }

    /**
     * Apply query/scope constraint: apply filters.
     *
     * DEBUG: wrong rows visible for office/user → check this scope.
     */
    public function applyFilters(): void
    {
        $this->filterSnapshot = [];
        $this->filterOpen = false;
        $this->loadReport();
    }

    /**
     * Updates existing data for updated.
     */
    public function updated($name): void
    {
        if ($this->category === 'others' && in_array($name, ['originator', 'sourceUnit', 'revisionStatus', 'revNo', 'subTypeIds'], true)) {
            $this->loadReport();
        }
    }

    /**
     * Supports DCS maintainability for: toggle sort dir.
     */
    public function toggleSortDir(): void
    {
        $this->sortDir = $this->sortDir === 'asc' ? 'desc' : 'asc';
        $this->loadReport();
    }

    /**
     * Supports DCS maintainability for: select all sub types.
     */
    public function selectAllSubTypes(): void
    {
        if ($this->category === 'monitoring' && $this->sub !== '') {
            $this->selectSubType('all');

            return;
        }
        $this->selectSub($this->sub);
    }

    /**
     * Removes or clears data for clear sub types.
     */
    public function clearSubTypes(): void
    {
        $this->selectAllSubTypes();
    }

    /**
     * Supports DCS maintainability for: reset filters.
     */
    public function resetFilters(): void
    {
        $this->filterSnapshot = [];
        $this->period = in_array($this->category, ['masterlist', 'monitoring', 'opcr', 'others'], true) ? 'all' : 'annually';
        $this->asOf = now('Asia/Manila')->toDateString();
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->originator = '';
        $this->sourceUnit = '';
        $this->revisionStatus = 'all';
        $this->revNo = '';
        $this->monitoringSubTypeIds = [];
        $this->formYear = '';
        $this->sortBy = 'effectivity_date';
        $this->sortDir = 'asc';
        if ($this->sub !== '') {
            $this->selectAllSubTypes();
        } else {
            $this->subTypeIds = [];
            $this->loadReport();
        }
        $this->filterOpen = false;
    }

    /**
     * Clear a single active filter chip without resetting other filters.
     */
    public function clearFilter(string $key): void
    {
        match ($key) {
            'originator' => $this->originator = '',
            'sourceUnit' => $this->sourceUnit = '',
            'revisionStatus' => $this->revisionStatus = 'all',
            'period' => (function () {
                $this->period = in_array($this->category, ['masterlist', 'monitoring', 'opcr', 'others'], true) ? 'all' : 'annually';
                $this->dateFrom = '';
                $this->dateTo = '';
                $this->asOf = now('Asia/Manila')->toDateString();
            })(),
            'formYear' => $this->formYear = '',
            'sortBy' => $this->sortBy = 'effectivity_date',
            default => null,
        };
        $this->loadReport();
    }

    /**
     * Loads or finds data for load report.
     */
    public function loadReport(): void
    {
        $this->previewPage = 1;
        $this->error = '';
        $input = $this->queryInput();
        if (($this->category !== 'others') && $this->sub === '') {
            return;
        }
        $parentId = RegisterQueryHelper::parentTypeIdMap()[$this->sub] ?? null;
        if ($this->category === 'monitoring' && $parentId && $this->subTypeIds === []) {
            $hasChildren = DB::table('dcs_doc_types')->where('parent_id', $parentId)->exists();
            if ($hasChildren) {
                return;
            }
        }
        $payload = ReportHelper::payload($input);
        $rows = $payload['rows'] ?? [];
        if ($rows instanceof \Illuminate\Support\Collection) {
            $rows = $rows->values()->all();
        }
        $rows = array_values(is_array($rows) ? $rows : []);
        unset($payload['rows']);
        $payload['total_rows'] = count($rows);
        $this->storeReportRows($rows);
        $this->allMlIds = [];
        if ($this->category === 'masterlist') {
            foreach ($rows as $row) {
                $id = (int) ($row['ml_id'] ?? 0);
                if ($id > 0) {
                    $this->allMlIds[] = (string) $id;
                }
            }
        }
        $this->result = $payload;
        if (! empty($this->result['error'])) {
            $this->error = $this->result['error'];
            $this->result['columns'] = $this->result['columns'] ?? [];
        }
        $this->syncExportColumns();
    }

    /**
     * Full report rows live in cache. The Livewire snapshot keeps columns and the visible page only.
     * /
     * @return list<array<string, mixed>>
     */
    public function reportRows(): array
    {
        if ($this->reportCacheKey !== '') {
            $cached = Cache::get($this->reportCacheKey);
            if (is_array($cached)) {
                return $cached;
            }
            if (($this->result['columns'] ?? []) !== []) {
                try {
                    $payload = ReportHelper::payload($this->queryInput());
                    $rows = $payload['rows'] ?? [];
                    if ($rows instanceof \Illuminate\Support\Collection) {
                        $rows = $rows->values()->all();
                    }
                    $rows = array_values(is_array($rows) ? $rows : []);
                    $this->storeReportRows($rows);

                    return $rows;
                } catch (\Throwable) {
                    return [];
                }
            }
        }

        return [];
    }

    /**
     * Saves data for store report rows.
     *
     * DEBUG: save failures / wrong DB rows → step through this write path.
     */
    private function storeReportRows(array $rows): void
    {
        if ($this->reportCacheKey === '') {
            $this->reportCacheKey = 'dcs.report.rows.'.sha1((string) (auth()->id() ?? 'guest').'|'.uniqid('', true));
        }
        Cache::put($this->reportCacheKey, array_values($rows), now()->addMinutes(20));
    }

    /**
     * Updates existing data for update cached report row.
     */
    private function updateCachedReportRow(int $requestId, callable $mutate): void
    {
        $rows = $this->reportRows();
        foreach ($rows as $i => $row) {
            if ((int) ($row['request_id'] ?? 0) !== $requestId) {
                continue;
            }
            $rows[$i] = $mutate($row);
            break;
        }
        $this->storeReportRows($rows);
    }

    /**
     * Supports DCS maintainability for: open columns.
     */
    public function openColumns(): void
    {
        $this->columnsOpen = true;
    }

    /**
     * Supports DCS maintainability for: open excel export.
     */
    public function openExcelExport(): void
    {
        $this->filterOpen = false;
        $this->syncExportColumns();
        $this->columnsOpen = true;
    }

    /**
     * Supports DCS maintainability for: close columns.
     */
    public function closeColumns(): void
    {
        $this->columnsOpen = false;
    }

    /**
     * Supports DCS maintainability for: select all export columns.
     */
    public function selectAllExportColumns(): void
    {
        $this->exportColumns = array_keys($this->result['columns'] ?? []);
    }

    /**
     * Saves data for sync export columns.
     */
    public function syncExportColumns(): void
    {
        $keys = array_keys($this->result['columns'] ?? []);
        if ($keys === []) {
            $this->exportColumns = [];

            return;
        }
        if ($this->exportColumns === []) {
            $this->exportColumns = $keys;

            return;
        }
        $kept = array_values(array_intersect($this->exportColumns, $keys));
        $this->exportColumns = $kept !== [] ? $kept : $keys;
    }

    /**
     * Supports DCS maintainability for: preview url.
     */
    public function previewUrl(): string
    {
        return route('dcs.reports.export', array_merge($this->queryInput(), [
            'format' => 'html',
            'embed' => 1,
        ]));
    }

    /**
     * Saves data for save rating field.
     */
    public function saveRatingField(int $requestId, string $field, $value = null): void
    {
        $allowed = ['rating_q', 'rating_e', 'rating_t', 'rating_a', 'remarks'];
        if (! in_array($field, $allowed, true) || $this->sub === '') {
            return;
        }

        // Normalize Livewire/JS payloads (string "5", int 5, or empty).
        if (is_array($value) && array_key_exists('value', $value)) {
            $value = $value['value'];
        }
        if (is_string($value)) {
            $value = trim($value);
        }

        $saved = app(ReportHelper::class)->saveOpcrRatingField(
            $requestId,
            $this->sub,
            $field === 'remarks' ? 'remarks_override' : $field,
            $value === '' ? null : $value
        );

        $this->updateCachedReportRow($requestId, function (array $row) use ($field, $saved) {
            if ($field === 'remarks') {
                $row['remarks'] = $saved;
                $row['remarks_override'] = $saved;
            } else {
                $row[$field] = $saved;
            }

            return $row;
        });
    }

    /**
     * Saves data for save monitoring remark.
     */
    public function saveMonitoringRemark(int $requestId, $value = null): void
    {
        if ($requestId < 1) {
            return;
        }
        if (is_array($value) && array_key_exists('value', $value)) {
            $value = $value['value'];
        }
        if (is_string($value)) {
            $value = trim($value);
        }
        $saved = app(ReportHelper::class)->saveMonitoringRemark($requestId, $value === '' ? null : $value);
        $this->updateCachedReportRow($requestId, function (array $row) use ($saved) {
            $row['remarks'] = $saved;

            return $row;
        });
    }

    /**
     * Saves data for save monitoring forwarded drr.
     */
    public function saveMonitoringForwardedDrr(int $requestId, $value = null): void
    {
        if ($requestId < 1) {
            return;
        }
        if (is_array($value) && array_key_exists('value', $value)) {
            $value = $value['value'];
        }
        $checked = filter_var($value, FILTER_VALIDATE_BOOLEAN);
        $saved = app(ReportHelper::class)->saveMonitoringForwardedDrr($requestId, $checked);
        $this->updateCachedReportRow($requestId, function (array $row) use ($saved) {
            $row['forwarded_drr'] = $saved;

            return $row;
        });
    }

    /**
     * Supports DCS maintainability for: toggle masterlist selection.
     */
    public function toggleMasterlistSelection(array $ids): void
    {
        $ids = array_values(array_filter(array_map('strval', $ids), fn ($id) => $id !== '' && $id !== '0'));
        $current = array_map('strval', $this->selectedMlIds);
        $allOn = $ids !== [] && array_diff($ids, $current) === [];
        $this->selectedMlIds = $allOn
            ? array_values(array_diff($current, $ids))
            : array_values(array_unique(array_merge($current, $ids)));
    }

    /**
     * Supports DCS maintainability for: export url.
     */
    public function exportUrl(string $format): string
    {
        $query = $this->queryInput(forExport: true);
        if ($format !== 'xlsx') {
            unset($query['columns']);
        }
        // Print opens the same HTML letterhead as the on-screen preview.
        // PDF downloads a real .pdf (Chromium/Puppeteer for masterlist).
        if ($format === 'print') {
            $query['format'] = 'html';
            $query['autoPrint'] = 1;
        } else {
            $query['format'] = $format;
        }

        return route('dcs.reports.export', $query);
    }

    /**
     * Supports DCS maintainability for: query input.
     */
    private function queryInput(bool $forExport = false): array
    {
        $input = [
            'category' => $this->category,
            'sub' => $this->sub,
            'period' => $this->period,
            'as_of' => $this->asOf,
            'originator' => $this->originator,
            'source_unit' => $this->sourceUnit,
            'revision_status' => $this->revisionStatus,
            'rev_no' => $this->revNo,
            'form_year' => $this->formYear,
            'sort' => $this->sortBy,
            'sort_dir' => $this->sortDir,
        ];
        if ($this->period === 'custom') {
            $input['date_from'] = $this->dateFrom;
            $input['date_to'] = $this->dateTo;
        }
        if ($this->category === 'masterlist' && $this->selectedMlIds !== []) {
            $input['ml_ids'] = implode(',', array_map('intval', $this->selectedMlIds));
        }
        if ($forExport && $this->category === 'monitoring' && $this->exportColumns !== []) {
            $input['columns'] = implode(',', $this->exportColumns);
        }
        $parentId = RegisterQueryHelper::parentTypeIdMap()[$this->sub] ?? null;
        $allIds = DB::table('dcs_doc_types')
            ->when($parentId, fn ($q) => $q->where('parent_id', $parentId))
            ->pluck('id')
            ->map(fn ($id) => (string) $id)
            ->all();
        if ($parentId && $allIds !== []) {
            $selected = $this->subTypeIds !== [] ? $this->subTypeIds : $allIds;
            if (count($selected) < count($allIds)) {
                $input['sub_type_ids'] = implode(',', $selected);
            }
        }

        return array_filter($input, fn ($v) => $v !== '' && $v !== null);
    }

    /**
     * Collect active filters on Generate Report → Others for Custom Report preview/export.
     *
     * @return array<string, mixed>
     */
    private function customReportFilters(): array
    {
        $window = $this->periodWindow();

        return [
            'dateFrom' => $this->period === 'custom' ? $this->dateFrom : ($window['from'] ?? ''),
            'dateTo' => $this->period === 'custom' ? $this->dateTo : ($window['to'] ?? ''),
            'periodLabel' => $window['label'] ?? '',
            'originator' => $this->originator,
            'sourceUnit' => $this->sourceUnit,
            'revisionStatus' => $this->revisionStatus,
            'revNo' => $this->revNo,
            'subTypeIds' => $this->subTypeIds,
        ];
    }

    #[Renderless]
    public function loadCustomReportPreview(array $config = []): array
    {
        RegisterQueryHelper::assertFullDcsUser('reports');

        return DcsCustomReportService::buildPayload($this->customReportFilters(), $config, 60);
    }

    #[Renderless]
    public function exportCustomReport(string $format, array $config = [])
    {
        RegisterQueryHelper::assertFullDcsUser('reports');

        return DcsCustomReportService::export($format, $this->customReportFilters(), $config);
    }
}
