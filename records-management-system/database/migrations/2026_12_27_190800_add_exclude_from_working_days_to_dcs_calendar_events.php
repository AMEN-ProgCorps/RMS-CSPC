<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('dcs_calendar_events')) {
            return;
        }

        if (!Schema::hasColumn('dcs_calendar_events', 'exclude_from_working_days')) {
            Schema::table('dcs_calendar_events', function (Blueprint $table) {
                $table->boolean('exclude_from_working_days')->default(false)->after('description');
            });

            if (Schema::hasTable('dcs_calendar_categories')) {
                $suspensionIds = DB::table('dcs_calendar_categories')
                    ->whereRaw('LOWER(TRIM(name)) = ?', ['suspension'])
                    ->pluck('id')
                    ->all();

                if ($suspensionIds !== []) {
                    DB::table('dcs_calendar_events')
                        ->whereIn('category_id', $suspensionIds)
                        ->update(['exclude_from_working_days' => true]);
                }
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('dcs_calendar_events') && Schema::hasColumn('dcs_calendar_events', 'exclude_from_working_days')) {
            Schema::table('dcs_calendar_events', function (Blueprint $table) {
                $table->dropColumn('exclude_from_working_days');
            });
        }
    }
};
