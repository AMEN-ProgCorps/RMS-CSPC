<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $indexes = [
            // Office-scoped DRF/DCN lookup tables (eliminates sequential scans in applyOwnOfficeIntakeScope)
            ['dcs_office_drf_offices', 'dcs_ofi_drf_off_office_drf_idx', 'office_id, office_intake_drf_id', ['office_id', 'office_intake_drf_id']],
            ['dcs_office_drf_offices', 'dcs_ofi_drf_off_drf_idx', 'office_intake_drf_id', ['office_intake_drf_id']],
            ['dcs_office_dcn_offices', 'dcs_ofi_dcn_off_office_dcn_idx', 'office_id, office_intake_dcn_id', ['office_id', 'office_intake_dcn_id']],
            ['dcs_office_dcn_offices', 'dcs_ofi_dcn_off_dcn_idx', 'office_intake_dcn_id', ['office_intake_dcn_id']],

            // Own-office DRF/DCN list pagination, status filters, and linked-form lookups
            ['dcs_office_intake_drf', 'dcs_ofi_drf_created_by_id_idx', 'created_by, id DESC', ['created_by']],
            ['dcs_office_intake_drf', 'dcs_ofi_drf_reg_req_idx', 'registered_request_id', ['registered_request_id']],
            ['dcs_office_intake_drf', 'dcs_ofi_drf_src_dcn_idx', 'source_office_dcn_id', ['source_office_dcn_id']],
            ['dcs_office_intake_dcn', 'dcs_ofi_dcn_created_by_id_idx', 'created_by, id DESC', ['created_by']],
            ['dcs_office_intake_dcn', 'dcs_ofi_dcn_reg_req_idx', 'registered_request_id', ['registered_request_id']],
            ['dcs_office_intake_dcn', 'dcs_ofi_dcn_non_origin_idx', 'non_origin_approval_status', ['non_origin_approval_status']],

            // Office Incoming Documents & Received Masterlist queries (fast even with 100k+ distributions)
            ['dcs_document_distribution', 'dcs_dist_office_req_idx', 'office_id, request_id', ['office_id', 'request_id']],
            ['dcs_document_distribution', 'dcs_dist_office_rcvd_idx', 'office_id, received_at', ['office_id', 'received_at']],
        ];

        foreach ($indexes as [$table, $name, $colsSql, $reqCols]) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $ok = true;
            foreach ($reqCols as $col) {
                if (! Schema::hasColumn($table, $col)) {
                    $ok = false;
                    break;
                }
            }
            if (! $ok) {
                continue;
            }

            try {
                DB::statement("CREATE INDEX IF NOT EXISTS {$name} ON {$table} ({$colsSql})");
            } catch (\Throwable) {
                // Non-fatal if index already exists or column differs.
            }
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach ([
            'dcs_ofi_drf_off_office_drf_idx',
            'dcs_ofi_drf_off_drf_idx',
            'dcs_ofi_dcn_off_office_dcn_idx',
            'dcs_ofi_dcn_off_dcn_idx',
            'dcs_ofi_drf_created_by_id_idx',
            'dcs_ofi_drf_reg_req_idx',
            'dcs_ofi_drf_src_dcn_idx',
            'dcs_ofi_dcn_created_by_id_idx',
            'dcs_ofi_dcn_reg_req_idx',
            'dcs_ofi_dcn_non_origin_idx',
            'dcs_dist_office_req_idx',
            'dcs_dist_office_rcvd_idx',
        ] as $name) {
            try {
                DB::statement("DROP INDEX IF EXISTS {$name}");
            } catch (\Throwable) {
            }
        }
    }
};
