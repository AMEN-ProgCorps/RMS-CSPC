<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OfficeHeadService
{
    /**
     * System placeholder office codes that are excluded from Office Head requirements.
     */
    public const EXCLUDED_OFFICE_CODES = ['ORIGIN', '[H]', '[HUB]', 'HUB', 'CLUSTER_HEAD'];

    protected static function settingsTable(): string
    {
        return Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
    }

    protected static function accountTable(): string
    {
        return Schema::hasTable('sys_account') ? 'sys_account' : 'account';
    }

    protected static function accountDetailsTable(): string
    {
        return Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
    }

    protected static function officeTable(): string
    {
        return Schema::hasTable('sys_office') ? 'sys_office' : 'office';
    }

    /**
     * Check whether the "Require Office Head per Office" site setting is enabled.
     */
    public static function isOfficeHeadRequired(): bool
    {
        try {
            $tbl = static::settingsTable();
            if (! Schema::hasTable($tbl)) {
                return false;
            }
            $val = DB::table($tbl)->where('key', 'require_office_head')->value('value');
            return $val === 'true' || $val === '1' || $val === 1 || $val === true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Get all active Office Head accounts for a given office ID.
     */
    public static function getOfficeHeads(int $officeId): Collection
    {
        $accTbl = static::accountTable();
        $detTbl = static::accountDetailsTable();

        if (! Schema::hasTable($accTbl) || ! Schema::hasTable($detTbl) || ! Schema::hasColumn($detTbl, 'is_office_head')) {
            return collect();
        }

        return DB::table($detTbl . ' as ad')
            ->join($accTbl . ' as a', 'a.id', '=', 'ad.account_id')
            ->where('ad.office_id', $officeId)
            ->where('ad.is_office_head', true)
            ->where('a.account_active', true)
            ->select(
                'a.id',
                'a.username',
                'ad.first_name',
                'ad.last_name',
                'ad.email',
                'ad.position',
                'ad.office_id'
            )
            ->orderBy('ad.first_name')
            ->get();
    }

    /**
     * Check whether a given office has at least one active Office Head.
     */
    public static function officeHasHead(?int $officeId): bool
    {
        if (! $officeId) {
            return false;
        }

        $accTbl = static::accountTable();
        $detTbl = static::accountDetailsTable();

        if (! Schema::hasTable($accTbl) || ! Schema::hasTable($detTbl) || ! Schema::hasColumn($detTbl, 'is_office_head')) {
            return false;
        }

        return DB::table($detTbl . ' as ad')
            ->join($accTbl . ' as a', 'a.id', '=', 'ad.account_id')
            ->where('ad.office_id', $officeId)
            ->where('ad.is_office_head', true)
            ->where('a.account_active', true)
            ->exists();
    }

    /**
     * Return a single-query map of active Office Heads keyed by office_id.
     *
     * @return array<int, array{count: int, heads: array<int, array{id: int, name: string, position: string|null}>}>
     */
    public static function getOfficeHeadSummaryMap(): array
    {
        $accTbl = static::accountTable();
        $detTbl = static::accountDetailsTable();

        if (! Schema::hasTable($accTbl) || ! Schema::hasTable($detTbl) || ! Schema::hasColumn($detTbl, 'is_office_head')) {
            return [];
        }

        $rows = DB::table($detTbl . ' as ad')
            ->join($accTbl . ' as a', 'a.id', '=', 'ad.account_id')
            ->where('ad.is_office_head', true)
            ->where('a.account_active', true)
            ->whereNotNull('ad.office_id')
            ->select('a.id', 'ad.office_id', 'ad.first_name', 'ad.last_name', 'ad.position')
            ->orderBy('ad.first_name')
            ->get();

        $map = [];
        foreach ($rows as $r) {
            $oid = (int) $r->office_id;
            if (! isset($map[$oid])) {
                $map[$oid] = ['count' => 0, 'heads' => []];
            }
            $fullName = trim(($r->first_name ?? '') . ' ' . ($r->last_name ?? ''));
            $map[$oid]['count']++;
            $map[$oid]['heads'][] = [
                'id'       => (int) $r->id,
                'name'     => $fullName !== '' ? $fullName : 'Account #' . $r->id,
                'position' => ! empty($r->position) ? trim((string) $r->position) : null,
            ];
        }

        return $map;
    }

    /**
     * Return IDs of active internal offices that currently have no active Office Head.
     *
     * @return array<int, int>
     */
    public static function getHeadlessOfficeIds(): array
    {
        $officeTbl = static::officeTable();
        if (! Schema::hasTable($officeTbl)) {
            return [];
        }

        $headMap = static::getOfficeHeadSummaryMap();
        $activeOfficeIds = DB::table($officeTbl)
            ->where('is_active', true)
            ->whereNotIn('office_code', self::EXCLUDED_OFFICE_CODES)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        return array_values(array_filter(
            $activeOfficeIds,
            fn (int $id) => empty($headMap[$id]['count'])
        ));
    }

    /**
     * Count active internal offices missing an Office Head.
     */
    public static function getHeadlessOfficeCount(): int
    {
        return count(static::getHeadlessOfficeIds());
    }

    /**
     * Check if an office code is a system placeholder excluded from Office Head requirements.
     */
    public static function isExcludedOfficeCode(?string $officeCode): bool
    {
        if (empty($officeCode)) {
            return false;
        }
        return in_array(strtoupper(trim($officeCode)), self::EXCLUDED_OFFICE_CODES, true);
    }
}
