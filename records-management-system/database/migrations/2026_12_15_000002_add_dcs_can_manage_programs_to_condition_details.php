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
            if (! Schema::hasColumn($table, 'dcs_can_manage_programs')) {
                Schema::table($table, function (Blueprint $t) use ($table) {
                    if (Schema::hasColumn($table, 'dcs_can_manage_courses')) {
                        $t->boolean('dcs_can_manage_programs')->default(false)->after('dcs_can_manage_courses');
                    } else {
                        $t->boolean('dcs_can_manage_programs')->default(false);
                    }
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['sys_condition_details', 'condition_details'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'dcs_can_manage_programs')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropColumn('dcs_can_manage_programs');
                });
            }
        }
    }
};
