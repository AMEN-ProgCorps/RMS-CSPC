<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['sys_condition_details', 'condition_details'] as $table) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, 'is_developer')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->boolean('is_developer')->default(false);
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['sys_condition_details', 'condition_details'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'is_developer')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->dropColumn('is_developer');
                });
            }
        }
    }
};
