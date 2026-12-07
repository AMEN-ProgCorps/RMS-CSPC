<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['sys_personal_settings', 'personal_settings'] as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'show_site_guides')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->boolean('show_site_guides')->nullable()->default(null);
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['sys_personal_settings', 'personal_settings'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'show_site_guides')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->dropColumn('show_site_guides');
                });
            }
        }
    }
};
