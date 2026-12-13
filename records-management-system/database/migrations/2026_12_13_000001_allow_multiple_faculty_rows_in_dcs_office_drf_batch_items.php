<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dcs_office_drf_batch_items')) {
            return;
        }

        try {
            DB::statement('ALTER TABLE dcs_office_drf_batch_items DROP CONSTRAINT IF EXISTS dcs_drf_batch_items_drf_course_uq');
        } catch (\Throwable) {
            // fallback for non-PostgreSQL drivers
            try {
                Schema::table('dcs_office_drf_batch_items', function (Blueprint $table) {
                    $table->dropUnique('dcs_drf_batch_items_drf_course_uq');
                });
            } catch (\Throwable) {
                // already dropped
            }
        }

        try {
            Schema::table('dcs_office_drf_batch_items', function (Blueprint $table) {
                $table->index(['office_intake_drf_id', 'course_id'], 'dcs_drf_batch_items_drf_course_idx');
            });
        } catch (\Throwable) {
            // index already exists
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('dcs_office_drf_batch_items')) {
            return;
        }

        try {
            Schema::table('dcs_office_drf_batch_items', function (Blueprint $table) {
                $table->dropIndex('dcs_drf_batch_items_drf_course_idx');
            });
        } catch (\Throwable) {
            // ignore
        }
    }
};
