<?php

namespace App\Helpers;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

/**
 * Soft-delete / restore catalog rows in DCS Settings (types, originators, faculty, etc.).
 *
 * UI: pages/dcs/settings/index.blade.php
 *
 * DEBUG MAP:
 *   Deleted setting still in pickers  → recycle helpers + RegisterQueryHelper selectable filters
 *   Cannot restore                    → restore methods + soft-delete columns on catalog tables
 *   Wrong entity map                  → entities() table/label map
 */
class SettingsRecycleHelper
{
    /**
     * @return array<string, array{table: string, label: string, name: string, type_label: string}>
     */
    // =====================================================================
    // SECTION: SETTINGS RECYCLE — entity map, soft-delete, restore
    // =====================================================================

    /**
     * Lists catalog entity types that Settings Recycle Bin can soft-delete/restore.
     */
    public static function entities(): array
    {
        return [
            'docType' => [
                'table' => 'dcs_doc_types',
                'label' => 'Document Type',
                'plural' => 'Document Types',
                'short' => 'DOC',
                'icon' => 'fa-folder-tree',
                'name' => 'doc_type_name',
                'type_label' => 'Settings · Document Type',
            ],
            'originator' => [
                'table' => 'dcs_originators',
                'label' => 'Originator',
                'plural' => 'Originators',
                'short' => 'ORG',
                'icon' => 'fa-user-pen',
                'name' => 'originator_name',
                'type_label' => 'Settings · Originator',
            ],
            'faculty' => [
                'table' => 'dcs_faculties',
                'label' => 'Faculty',
                'plural' => 'Faculty',
                'short' => 'FAC',
                'icon' => 'fa-chalkboard-user',
                'name' => 'faculty_name',
                'type_label' => 'Settings · Faculty',
            ],
            'college' => [
                'table' => 'dcs_colleges',
                'label' => 'College',
                'plural' => 'Colleges',
                'short' => 'COL',
                'icon' => 'fa-building-columns',
                'name' => 'college_name',
                'type_label' => 'Settings · College',
            ],
            'program' => [
                'table' => 'dcs_programs',
                'label' => 'Program',
                'plural' => 'Programs',
                'short' => 'PRG',
                'icon' => 'fa-graduation-cap',
                'name' => 'program_name',
                'type_label' => 'Settings · Program',
            ],
            'semester' => [
                'table' => 'dcs_semesters',
                'label' => 'Semester',
                'plural' => 'Semesters',
                'short' => 'SEM',
                'icon' => 'fa-calendar-days',
                'name' => 'semester_name',
                'type_label' => 'Settings · Semester',
            ],
            'schoolYear' => [
                'table' => 'dcs_school_years',
                'label' => 'School Year',
                'plural' => 'School Years',
                'short' => 'SY',
                'icon' => 'fa-calendar',
                'name' => 'school_year',
                'type_label' => 'Settings · School Year',
            ],
            'programCourse' => [
                'table' => 'dcs_program_courses',
                'label' => 'Course',
                'plural' => 'Courses',
                'short' => 'CRS',
                'icon' => 'fa-book',
                'name' => 'course_name',
                'type_label' => 'Settings · Course',
            ],
            'signatoryTemplate' => [
                'table' => 'dcs_signatory_templates',
                'label' => 'Signatory Period',
                'plural' => 'Signatories',
                'short' => 'SIG',
                'icon' => 'fa-signature',
                'name' => 'form_kind',
                'type_label' => 'Settings · Signatory',
            ],
        ];
    }

    /**
     * Helper used for supports.
     */
    public static function supports(string $table): bool
    {
        return Schema::hasTable($table) && Schema::hasColumn($table, 'deleted_at');
    }

    /**
     * Apply query/scope constraint: apply not deleted.
     *
     * DEBUG: wrong rows visible for office/user → check this scope.
     */
    public static function applyNotDeleted($query, string $table, ?string $alias = null)
    {
        if (! self::supports($table)) {
            return $query;
        }

        $col = ($alias ? $alias . '.' : '') . 'deleted_at';

        return $query->whereNull($col);
    }

    /**
     * Helper used for unique rule.
     */
    public static function uniqueRule(string $table, string $column, ?int $ignoreId = null): Unique
    {
        $rule = Rule::unique($table, $column);
        if ($ignoreId) {
            $rule = $rule->ignore($ignoreId, 'id');
        }
        if (self::supports($table)) {
            $rule = $rule->whereNull('deleted_at');
        }

        return $rule;
    }

    /**
     * Helper used for soft delete.
     */
    public static function softDelete(string $kind, int $id): bool
    {
        if (! RegisterQueryHelper::isDcsSoftDeleteEnabled()) {
            return false;
        }

        $meta = self::entities()[$kind] ?? null;
        if (! $meta || ! self::supports($meta['table'])) {
            return false;
        }

        $update = ['deleted_at' => now()];
        if (Schema::hasColumn($meta['table'], 'deleted_by')) {
            $update['deleted_by'] = auth()->id();
        }

        return DB::table($meta['table'])->where('id', $id)->whereNull('deleted_at')->update($update) > 0;
    }

    /**
     * Restores a soft-deleted registration from the Recycle Bin.
     *
     * DEBUG: restore fails / wrong status → this method.
     * @return array{ok: bool, message?: string}
     */
    public static function restore(string $kind, int $id): array
    {
        $meta = self::entities()[$kind] ?? null;
        if (! $meta || ! self::supports($meta['table'])) {
            return ['ok' => false, 'message' => 'This settings item cannot be restored.'];
        }

        $row = DB::table($meta['table'])->where('id', $id)->whereNotNull('deleted_at')->first();
        if (! $row) {
            return ['ok' => false, 'message' => 'Item not found in Recycle Bin.'];
        }

        $nameCol = $meta['name'];
        $name = (string) ($row->{$nameCol} ?? '');
        if ($name !== '' && $kind !== 'signatoryTemplate') {
            $conflict = DB::table($meta['table'])
                ->where($nameCol, $name)
                ->whereNull('deleted_at')
                ->where('id', '!=', $id);

            // Doc types are unique per parent level.
            if ($kind === 'docType' && Schema::hasColumn($meta['table'], 'parent_id')) {
                $conflict->where('parent_id', $row->parent_id);
            }
            if ($kind === 'faculty') {
                // Faculty names are globally unique (one person, many colleges via pivot).
            } elseif ($kind === 'program' && Schema::hasColumn($meta['table'], 'program_code')) {
                $conflict = DB::table($meta['table'])
                    ->where('program_code', $row->program_code)
                    ->where('college_id', $row->college_id)
                    ->whereNull('deleted_at')
                    ->where('id', '!=', $id);
            }
            if ($kind === 'programCourse') {
                $conflict = DB::table($meta['table'])
                    ->where('program_id', $row->program_id)
                    ->where('semester_id', $row->semester_id)
                    ->where('course_name', $row->course_name)
                    ->whereNull('deleted_at')
                    ->where('id', '!=', $id);
            }

            if ($conflict->exists()) {
                return [
                    'ok' => false,
                    'message' => 'Cannot restore: an active ' . strtolower($meta['label']) . ' with the same name already exists. Rename or remove the active one first.',
                ];
            }
        }

        $update = ['deleted_at' => null];
        if (Schema::hasColumn($meta['table'], 'deleted_by')) {
            $update['deleted_by'] = null;
        }

        $ok = DB::table($meta['table'])->where('id', $id)->whereNotNull('deleted_at')->update($update) > 0;

        return $ok
            ? ['ok' => true]
            : ['ok' => false, 'message' => 'Restore failed.'];
    }

    /**
     * Permanently deletes a recycled registration and its related files/rows.
     *
     * DEBUG: permanent delete blocked → canPermanentlyDeleteDcsDocuments.
     */
    public static function permanentDestroy(string $kind, int $id): bool
    {
        $meta = self::entities()[$kind] ?? null;
        if (! $meta || ! Schema::hasTable($meta['table'])) {
            return false;
        }

        $query = DB::table($meta['table'])->where('id', $id);
        if (self::supports($meta['table'])) {
            $query->whereNotNull('deleted_at');
        }

        if ($kind === 'docType') {
            // Soft-deleted children should already be gone; hard-delete any leftover children first.
            DB::table('dcs_doc_types')->where('parent_id', $id)->delete();
        } elseif ($kind === 'signatoryTemplate' && Schema::hasTable('dcs_signatory_template_fields')) {
            DB::table('dcs_signatory_template_fields')->where('template_id', $id)->delete();
        }

        return $query->delete() > 0;
    }

    /**
     * Lists soft-deleted documents in the Recycle Bin.
     * @return array{rows: list<array<string, mixed>>, total: int, current_page: int, last_page: int, per_page: int, retention_years: int}
     */
    public static function recycleBinList(string $search, int $page, int $perPage = 15, string $kindFilter = 'all'): array
    {
        self::purgeExpired();

        $entities = self::entities();
        $countsByKind = [];
        $rows = collect();
        foreach ($entities as $kind => $meta) {
            if (! self::supports($meta['table'])) {
                $countsByKind[$kind] = 0;
                continue;
            }

            $nameCol = $meta['name'];
            $select = ['id', $nameCol . ' as item_name', 'deleted_at'];
            if (Schema::hasColumn($meta['table'], 'deleted_by')) {
                $select[] = 'deleted_by';
            }
            if ($kind === 'signatoryTemplate') {
                foreach (['doc_type_kind', 'effective_from', 'effective_until'] as $extraCol) {
                    if (Schema::hasColumn($meta['table'], $extraCol)) {
                        $select[] = $extraCol;
                    }
                }
            }

            $query = DB::table($meta['table'])->whereNotNull('deleted_at')->select($select);
            $items = $query->get()->map(function ($row) use ($kind, $meta) {
                $title = (string) ($row->item_name ?? 'N/A');
                if ($kind === 'signatoryTemplate') {
                    $form = strtoupper(trim((string) ($row->item_name ?? 'DRF')));
                    $docKind = ucfirst(trim((string) ($row->doc_type_kind ?? '')));
                    $range = OfficeIntakeHelper::formatSignatoryDateRange(
                        $row->effective_from ?? null,
                        $row->effective_until ?? null
                    );
                    $names = Schema::hasTable('dcs_signatory_template_fields')
                        ? DB::table('dcs_signatory_template_fields')
                            ->where('template_id', (int) $row->id)
                            ->pluck('name')
                            ->map(fn ($n) => trim((string) $n))
                            ->filter()
                            ->unique()
                            ->take(3)
                            ->implode(', ')
                        : '';
                    $title = trim("{$form}" . ($docKind !== '' ? " · {$docKind}" : '') . " ({$range})" . ($names !== '' ? " — {$names}" : ''));
                }

                return [
                    'kind' => $kind,
                    'short' => (string) ($meta['short'] ?? 'SET'),
                    'id' => (int) $row->id,
                    'title' => $title,
                    'doc_no' => '—',
                    'doc_type' => $meta['type_label'],
                    'rev_no' => '—',
                    'deleted_at_raw' => $row->deleted_at,
                    'deleted_by_id' => isset($row->deleted_by) ? (int) $row->deleted_by : null,
                ];
            });
            $countsByKind[$kind] = $items->count();
            $rows = $rows->concat($items);
        }

        $allTotal = $rows->count();
        $categories = [];
        foreach ($entities as $kind => $meta) {
            $cnt = (int) ($countsByKind[$kind] ?? 0);
            if ($cnt > 0 || $kindFilter === $kind) {
                $categories[] = [
                    'key' => $kind,
                    'label' => (string) ($meta['plural'] ?? $meta['label']),
                    'short' => (string) ($meta['short'] ?? 'SET'),
                    'icon' => (string) ($meta['icon'] ?? 'fa-sliders'),
                    'count' => $cnt,
                ];
            }
        }

        $kindFilter = trim($kindFilter);
        if ($kindFilter !== '' && $kindFilter !== 'all' && isset($entities[$kindFilter])) {
            $rows = $rows->filter(fn (array $row) => $row['kind'] === $kindFilter)->values();
        }

        $search = trim($search);
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $rows = $rows->filter(function (array $row) use ($needle) {
                return str_contains(mb_strtolower($row['title']), $needle)
                    || str_contains(mb_strtolower($row['doc_type']), $needle);
            })->values();
        }

        $rows = $rows->sortByDesc(fn (array $row) => (string) $row['deleted_at_raw'])->values();
        $total = $rows->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $lastPage);
        $slice = $rows->slice(($page - 1) * $perPage, $perPage)->values();

        $deletedByIds = $slice->pluck('deleted_by_id')->filter()->unique()->all();
        $accDetailsTbl = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
        $deletedByNames = $deletedByIds
            ? DB::table($accDetailsTbl)
                ->whereIn('account_id', $deletedByIds)
                ->get()
                ->mapWithKeys(fn ($d) => [(int) $d->account_id => trim($d->first_name . ' ' . $d->last_name)])
            : collect();

        $now = Carbon::now();
        $mapped = $slice->map(function (array $row) use ($deletedByNames, $now) {
            $deletedAt = $row['deleted_at_raw'] ? Carbon::parse($row['deleted_at_raw']) : null;
            $expiresAt = $deletedAt ? RegisterQueryHelper::recycleBinExpiresAt($deletedAt) : null;
            $daysLeft = $expiresAt ? (int) $now->diffInDays($expiresAt, false) : null;

            return [
                'kind' => $row['kind'],
                'short' => $row['short'] ?? 'SET',
                'id' => $row['id'],
                'request_id' => $row['id'],
                'title' => $row['title'],
                'doc_no' => $row['doc_no'],
                'doc_type' => $row['doc_type'],
                'rev_no' => $row['rev_no'],
                'deleted_at' => $deletedAt ? $deletedAt->format('M d, Y h:i A') : '—',
                'deleted_by' => $row['deleted_by_id']
                    ? ($deletedByNames[$row['deleted_by_id']] ?? null)
                    : null,
                'expires_at' => $expiresAt ? RegisterQueryHelper::formatSmartDate($expiresAt) : '—',
                'days_left' => $daysLeft,
                'is_settings' => true,
            ];
        })->all();

        return [
            'rows' => $mapped,
            'total' => $total,
            'all_total' => $allTotal,
            'categories' => $categories,
            'current_page' => $page,
            'last_page' => $lastPage,
            'per_page' => $perPage,
            'retention_years' => RegisterQueryHelper::RECYCLE_BIN_RETENTION_YEARS,
        ];
    }

    /**
     * Removes or clears data for purge expired.
     */
    public static function purgeExpired(): int
    {
        $cutoff = now()->subYears(RegisterQueryHelper::RECYCLE_BIN_RETENTION_YEARS);
        $purged = 0;

        foreach (self::entities() as $kind => $meta) {
            if (! self::supports($meta['table'])) {
                continue;
            }

            $ids = DB::table($meta['table'])
                ->whereNotNull('deleted_at')
                ->where('deleted_at', '<=', $cutoff)
                ->pluck('id');

            foreach ($ids as $id) {
                if (self::permanentDestroy($kind, (int) $id)) {
                    $purged++;
                }
            }
        }

        return $purged;
    }
}
