<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $details = Schema::hasTable('sys_condition_details')
            ? 'sys_condition_details'
            : 'condition_details';

        if (! Schema::hasTable($details)) {
            return;
        }

        Schema::table($details, function (Blueprint $table) use ($details) {
            if (! Schema::hasColumn($details, 'dcs_can_manage_courses')) {
                $after = Schema::hasColumn($details, 'dcs_can_office_intake')
                    ? 'dcs_can_office_intake'
                    : null;
                if ($after) {
                    $table->boolean('dcs_can_manage_courses')->default(false)->after($after);
                } else {
                    $table->boolean('dcs_can_manage_courses')->default(false);
                }
            }

            if (! Schema::hasColumn($details, 'dcs_can_view_syllabi_monitoring')) {
                $after = Schema::hasColumn($details, 'dcs_can_manage_courses')
                    ? 'dcs_can_manage_courses'
                    : (Schema::hasColumn($details, 'dcs_can_office_intake') ? 'dcs_can_office_intake' : null);
                if ($after) {
                    $table->boolean('dcs_can_view_syllabi_monitoring')->default(false)->after($after);
                } else {
                    $table->boolean('dcs_can_view_syllabi_monitoring')->default(false);
                }
            }
        });

        try {
            DB::statement("ALTER TABLE {$details} ALTER COLUMN dcs_can_manage_courses SET DEFAULT false");
            DB::statement("ALTER TABLE {$details} ALTER COLUMN dcs_can_view_syllabi_monitoring SET DEFAULT false");
        } catch (\Throwable) {
            // Non-pgsql drivers
        }
    }

    public function down(): void
    {
        $details = Schema::hasTable('sys_condition_details')
            ? 'sys_condition_details'
            : 'condition_details';

        if (! Schema::hasTable($details)) {
            return;
        }

        Schema::table($details, function (Blueprint $table) use ($details) {
            foreach (['dcs_can_manage_courses', 'dcs_can_view_syllabi_monitoring'] as $col) {
                if (Schema::hasColumn($details, $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
