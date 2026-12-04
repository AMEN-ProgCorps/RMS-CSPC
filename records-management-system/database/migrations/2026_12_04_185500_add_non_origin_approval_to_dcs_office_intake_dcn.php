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

        Schema::table('dcs_office_intake_dcn', function (Blueprint $table) {
            if (! Schema::hasColumn('dcs_office_intake_dcn', 'source_masterlist_id')) {
                $table->unsignedBigInteger('source_masterlist_id')->nullable()->index();
            }
            if (! Schema::hasColumn('dcs_office_intake_dcn', 'non_origin_approval_status')) {
                $table->string('non_origin_approval_status', 24)->nullable()->index();
            }
            if (! Schema::hasColumn('dcs_office_intake_dcn', 'non_origin_approved_at')) {
                $table->timestamp('non_origin_approved_at')->nullable();
            }
            if (! Schema::hasColumn('dcs_office_intake_dcn', 'non_origin_approved_by')) {
                $table->unsignedBigInteger('non_origin_approved_by')->nullable();
            }
            if (! Schema::hasColumn('dcs_office_intake_dcn', 'non_origin_rejection_reason')) {
                $table->text('non_origin_rejection_reason')->nullable();
            }
            if (! Schema::hasColumn('dcs_office_intake_dcn', 'original_office_names')) {
                $table->string('original_office_names', 500)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('dcs_office_intake_dcn')) {
            return;
        }

        Schema::table('dcs_office_intake_dcn', function (Blueprint $table) {
            foreach ([
                'source_masterlist_id',
                'non_origin_approval_status',
                'non_origin_approved_at',
                'non_origin_approved_by',
                'non_origin_rejection_reason',
                'original_office_names',
            ] as $col) {
                if (Schema::hasColumn('dcs_office_intake_dcn', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
