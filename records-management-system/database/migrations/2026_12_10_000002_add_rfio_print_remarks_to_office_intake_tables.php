<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['dcs_office_intake_drf', 'dcs_office_intake_dcn'] as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'rfio_print_remarks')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->text('rfio_print_remarks')->nullable();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (['dcs_office_intake_drf', 'dcs_office_intake_dcn'] as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'rfio_print_remarks')) {
                Schema::table($table, function (Blueprint $t) {
                    $t->dropColumn('rfio_print_remarks');
                });
            }
        }
    }
};
