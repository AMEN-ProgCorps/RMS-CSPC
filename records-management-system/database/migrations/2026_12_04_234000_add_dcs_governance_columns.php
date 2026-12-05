<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $detailsTable = Schema::hasTable('sys_condition_details') ? 'sys_condition_details' : 'condition_details';
        if (Schema::hasTable($detailsTable)) {
            Schema::table($detailsTable, function (Blueprint $table) use ($detailsTable) {
                if (! Schema::hasColumn($detailsTable, 'dcs_can_approve_non_origin')) {
                    $table->boolean('dcs_can_approve_non_origin')->nullable();
                }
                if (! Schema::hasColumn($detailsTable, 'dcs_can_edit_documents')) {
                    $table->boolean('dcs_can_edit_documents')->nullable();
                }
                if (! Schema::hasColumn($detailsTable, 'dcs_can_delete_documents')) {
                    $table->boolean('dcs_can_delete_documents')->nullable();
                }
            });
        }

        if (Schema::hasTable('dcs_distribution_office_groups') && ! Schema::hasColumn('dcs_distribution_office_groups', 'is_locked')) {
            Schema::table('dcs_distribution_office_groups', function (Blueprint $table) {
                $table->boolean('is_locked')->default(false);
            });
        }
    }

    public function down(): void
    {
        $detailsTable = Schema::hasTable('sys_condition_details') ? 'sys_condition_details' : 'condition_details';
        if (Schema::hasTable($detailsTable)) {
            Schema::table($detailsTable, function (Blueprint $table) use ($detailsTable) {
                foreach (['dcs_can_approve_non_origin', 'dcs_can_edit_documents', 'dcs_can_delete_documents'] as $col) {
                    if (Schema::hasColumn($detailsTable, $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }

        if (Schema::hasTable('dcs_distribution_office_groups') && Schema::hasColumn('dcs_distribution_office_groups', 'is_locked')) {
            Schema::table('dcs_distribution_office_groups', function (Blueprint $table) {
                $table->dropColumn('is_locked');
            });
        }
    }
};
