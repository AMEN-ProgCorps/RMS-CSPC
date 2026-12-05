<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sys_condition_details') && ! Schema::hasColumn('sys_condition_details', 'can_dts_logbook_view_all_offices')) {
            Schema::table('sys_condition_details', function (Blueprint $table) {
                $table->boolean('can_dts_logbook_view_all_offices')->default(false)->after('can_dts_logbook_manual_entry');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sys_condition_details') && Schema::hasColumn('sys_condition_details', 'can_dts_logbook_view_all_offices')) {
            Schema::table('sys_condition_details', function (Blueprint $table) {
                $table->dropColumn('can_dts_logbook_view_all_offices');
            });
        }
    }
};
