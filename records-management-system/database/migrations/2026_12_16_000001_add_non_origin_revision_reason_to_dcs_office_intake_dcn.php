<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dcs_office_intake_dcn')) {
            return;
        }
        if (! Schema::hasColumn('dcs_office_intake_dcn', 'non_origin_revision_reason')) {
            Schema::table('dcs_office_intake_dcn', function (Blueprint $table) {
                $table->text('non_origin_revision_reason')->nullable()->after('original_office_names');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('dcs_office_intake_dcn') && Schema::hasColumn('dcs_office_intake_dcn', 'non_origin_revision_reason')) {
            Schema::table('dcs_office_intake_dcn', function (Blueprint $table) {
                $table->dropColumn('non_origin_revision_reason');
            });
        }
    }
};
