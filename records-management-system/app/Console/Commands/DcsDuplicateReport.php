<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * READ-ONLY report of duplicate DRF / DCN rows. Changes nothing.
 * Resolve what it lists before running the 2026_12_11_000001 unique-guard migration.
 */
class DcsDuplicateReport extends Command
{
    protected $signature = 'dcs:duplicate-report';

    protected $description = 'List duplicate office-intake / register DRF and DCN rows (read-only)';

    public function handle(): int
    {
        $found = 0;

        $found += $this->section(
            'Office DRFs linked to the same source DCN (blocks unique index)',
            'dcs_office_intake_drf',
            ['source_office_dcn_id'],
            fn () => DB::table('dcs_office_intake_drf')
                ->selectRaw('source_office_dcn_id as key, COUNT(*) as n, STRING_AGG(id::text, \', \' ORDER BY id) as ids')
                ->whereNotNull('source_office_dcn_id')->where('source_office_dcn_id', '<>', 0)
                ->groupBy('source_office_dcn_id')->havingRaw('COUNT(*) > 1')->get()
        );

        $found += $this->section(
            'Register DRF numbers used more than once (blocks unique index)',
            'dcs_document_request_form',
            ['drf_no'],
            fn () => DB::table('dcs_document_request_form')
                ->selectRaw('LOWER(TRIM(drf_no)) as key, COUNT(*) as n, STRING_AGG(id::text, \', \' ORDER BY id) as ids')
                ->whereNotNull('drf_no')->whereRaw("TRIM(drf_no) <> ''")
                ->groupByRaw('LOWER(TRIM(drf_no))')->havingRaw('COUNT(*) > 1')->get()
        );

        $found += $this->section(
            'Register DCN numbers used more than once (blocks unique index)',
            'dcs_document_change_notice',
            ['dcn_no'],
            fn () => DB::table('dcs_document_change_notice')
                ->selectRaw('LOWER(TRIM(dcn_no)) as key, COUNT(*) as n, STRING_AGG(id::text, \', \' ORDER BY id) as ids')
                ->whereNotNull('dcn_no')->whereRaw("TRIM(dcn_no) <> ''")
                ->groupByRaw('LOWER(TRIM(dcn_no))')->havingRaw('COUNT(*) > 1')->get()
        );

        $found += $this->section(
            'Open (unregistered) office DRFs with the same title + originator (informational)',
            'dcs_office_intake_drf',
            ['doc_title', 'originator_name'],
            fn () => $this->open('dcs_office_intake_drf')
                ->selectRaw("LOWER(TRIM(doc_title)) || ' | ' || LOWER(TRIM(COALESCE(originator_name, ''))) as key, COUNT(*) as n, STRING_AGG(id::text, ', ' ORDER BY id) as ids")
                ->groupByRaw("LOWER(TRIM(doc_title)) || ' | ' || LOWER(TRIM(COALESCE(originator_name, '')))")
                ->havingRaw('COUNT(*) > 1')->get()
        );

        $found += $this->section(
            'Open office DCNs for the same masterlist document (informational)',
            'dcs_office_intake_dcn',
            ['source_masterlist_id'],
            fn () => $this->open('dcs_office_intake_dcn')
                ->selectRaw("source_masterlist_id as key, COUNT(*) as n, STRING_AGG(id::text, ', ' ORDER BY id) as ids")
                ->where('source_masterlist_id', '>', 0)
                ->groupBy('source_masterlist_id')->havingRaw('COUNT(*) > 1')->get()
        );

        if (Schema::hasTable('dcs_office_drf_batch_items')) {
            $found += $this->section(
                'Courses included in more than one open syllabi DRF (informational)',
                'dcs_office_intake_drf',
                ['id'],
                fn () => DB::table('dcs_office_drf_batch_items as b')
                    ->whereIn('b.office_intake_drf_id', $this->open('dcs_office_intake_drf')->select('id'))
                    ->selectRaw("b.course_id as key, COUNT(DISTINCT b.office_intake_drf_id) as n, STRING_AGG(DISTINCT b.office_intake_drf_id::text, ', ') as ids")
                    ->groupBy('b.course_id')->havingRaw('COUNT(DISTINCT b.office_intake_drf_id) > 1')->get()
            );
        }

        $this->newLine();
        $found === 0
            ? $this->info('No duplicates found. Safe to run: php artisan migrate')
            : $this->warn("{$found} duplicate group(s) found. Nothing was changed. Resolve them, then run: php artisan migrate");

        return self::SUCCESS;
    }

    private function open(string $table)
    {
        $q = DB::table($table);
        if (Schema::hasColumn($table, 'rfio_registered_at')) {
            $q->whereNull('rfio_registered_at');
        }
        if (Schema::hasColumn($table, 'registered_request_id')) {
            $q->where(fn ($w) => $w->whereNull('registered_request_id')->orWhere('registered_request_id', 0));
        }

        return $q;
    }

    /**
     * @param  array<int, string>  $columns
     */
    private function section(string $title, string $table, array $columns, callable $query): int
    {
        $this->newLine();
        $this->line("<comment>== {$title}</comment>");
        if (! Schema::hasTable($table)) {
            $this->line('  (table missing, skipped)');

            return 0;
        }
        foreach ($columns as $c) {
            if (! Schema::hasColumn($table, $c)) {
                $this->line("  (column {$c} missing, skipped)");

                return 0;
            }
        }
        $rows = $query();
        if ($rows->isEmpty()) {
            $this->line('  none');

            return 0;
        }
        $this->table(['Key', 'Count', 'Row IDs'], $rows->map(fn ($r) => [(string) $r->key, (int) $r->n, (string) $r->ids])->all());

        return $rows->count();
    }
}
