<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['sys_condition_details', 'condition_details'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            Schema::table($table, function (Blueprint $t) use ($table) {
                if (! Schema::hasColumn($table, 'dcs_can_manage_school_years')) {
                    if (Schema::hasColumn($table, 'dcs_can_manage_programs')) {
                        $t->boolean('dcs_can_manage_school_years')->default(false)->after('dcs_can_manage_programs');
                    } else {
                        $t->boolean('dcs_can_manage_school_years')->default(false);
                    }
                }
                if (! Schema::hasColumn($table, 'dcs_can_delete_curricula')) {
                    if (Schema::hasColumn($table, 'dcs_can_manage_school_years')) {
                        $t->boolean('dcs_can_delete_curricula')->default(false)->after('dcs_can_manage_school_years');
                    } else {
                        $t->boolean('dcs_can_delete_curricula')->default(false);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['sys_condition_details', 'condition_details'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $drop = array_values(array_filter(
                ['dcs_can_manage_school_years', 'dcs_can_delete_curricula'],
                fn ($col) => Schema::hasColumn($table, $col)
            ));
            if ($drop !== []) {
                Schema::table($table, function (Blueprint $t) use ($drop) {
                    $t->dropColumn($drop);
                });
            }
        }
    }
};
