<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $table = Schema::hasTable('sys_personal_settings')
            ? 'sys_personal_settings'
            : (Schema::hasTable('personal_settings') ? 'personal_settings' : null);

        if ($table && ! Schema::hasColumn($table, 'ui_responsive_scaling')) {
            Schema::table($table, function (Blueprint $table) {
                $table->boolean('ui_responsive_scaling')->default(true)->after('enable_top_tabs');
            });
        }
    }

    public function down(): void
    {
        $table = Schema::hasTable('sys_personal_settings')
            ? 'sys_personal_settings'
            : (Schema::hasTable('personal_settings') ? 'personal_settings' : null);

        if ($table && Schema::hasColumn($table, 'ui_responsive_scaling')) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('ui_responsive_scaling');
            });
        }
    }
};
