<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('dcs_programs') && ! Schema::hasColumn('dcs_programs', 'duration_years')) {
            Schema::table('dcs_programs', function (Blueprint $table) {
                $table->unsignedSmallInteger('duration_years')->default(4)->after('program_name');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('dcs_programs') && Schema::hasColumn('dcs_programs', 'duration_years')) {
            Schema::table('dcs_programs', function (Blueprint $table) {
                $table->dropColumn('duration_years');
            });
        }
    }
};
