<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Database-level guards against duplicate DRF / DCN creation.
 *
 * Unlike 2026_09_25_000003 this migration FAILS LOUDLY when duplicates already exist,
 * so the guard can never be skipped silently. Run `php artisan dcs:duplicate-report`
 * first, resolve the listed rows, then migrate.
 */
return new class extends Migration
{
    /**
     * @return array<int, array{table: string, column: string, index: string, expr: string, where: string}>
     */
    private function guards(): array
    {
        return [
            // One office DRF per source office DCN.
            [
                'table' => 'dcs_office_intake_drf',
                'column' => 'source_office_dcn_id',
                'index' => 'dcs_ofi_drf_source_dcn_uq',
                'expr' => 'source_office_dcn_id',
                'where' => 'source_office_dcn_id IS NOT NULL AND source_office_dcn_id <> 0',
            ],
            // Register DRF numbers (re-applies the index the older migration may have skipped).
            [
                'table' => 'dcs_document_request_form',
                'column' => 'drf_no',
                'index' => 'dcs_document_request_form_drf_no_unique',
                'expr' => 'LOWER(TRIM(drf_no))',
                'where' => "drf_no IS NOT NULL AND TRIM(drf_no) <> ''",
            ],
            // Register DCN numbers (previously had no unique index at all).
            [
                'table' => 'dcs_document_change_notice',
                'column' => 'dcn_no',
                'index' => 'dcs_document_change_notice_dcn_no_unique',
                'expr' => 'LOWER(TRIM(dcn_no))',
                'where' => "dcn_no IS NOT NULL AND TRIM(dcn_no) <> ''",
            ],
        ];
    }

    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }

        $problems = [];
        foreach ($this->guards() as $g) {
            if (! Schema::hasTable($g['table']) || ! Schema::hasColumn($g['table'], $g['column'])) {
                continue;
            }
            $dupes = DB::table($g['table'])
                ->selectRaw($g['expr'].' as k')
                ->whereRaw($g['where'])
                ->groupByRaw($g['expr'])
                ->havingRaw('COUNT(*) > 1')
                ->count();
            if ($dupes > 0) {
                $problems[] = "{$g['table']}.{$g['column']}: {$dupes} duplicated value(s)";
            }
        }

        if ($problems !== []) {
            throw new RuntimeException(
                "Cannot add DCS unique guards; duplicates exist:\n - ".implode("\n - ", $problems)
                ."\nRun `php artisan dcs:duplicate-report`, resolve them, then re-run migrate."
            );
        }

        foreach ($this->guards() as $g) {
            if (! Schema::hasTable($g['table']) || ! Schema::hasColumn($g['table'], $g['column'])) {
                continue;
            }
            DB::statement(
                "CREATE UNIQUE INDEX IF NOT EXISTS {$g['index']} ON {$g['table']} ({$g['expr']}) WHERE {$g['where']}"
            );
        }
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'pgsql') {
            return;
        }
        // The drf_no index belongs to the earlier migration; only drop what this one introduced.
        DB::statement('DROP INDEX IF EXISTS dcs_ofi_drf_source_dcn_uq');
        DB::statement('DROP INDEX IF EXISTS dcs_document_change_notice_dcn_no_unique');
    }
};
