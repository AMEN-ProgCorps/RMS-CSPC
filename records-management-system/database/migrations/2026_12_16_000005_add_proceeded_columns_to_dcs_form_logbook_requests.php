<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dcs_form_logbook_requests')) {
            return;
        }
        Schema::table('dcs_form_logbook_requests', function (Blueprint $table) {
            if (! Schema::hasColumn('dcs_form_logbook_requests', 'proceeded_at')) {
                $table->timestamp('proceeded_at')->nullable()->after('completed_by')->index();
            }
            if (! Schema::hasColumn('dcs_form_logbook_requests', 'registered_request_id')) {
                $table->unsignedBigInteger('registered_request_id')->nullable()->after('proceeded_at')->index();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('dcs_form_logbook_requests')) {
            return;
        }
        Schema::table('dcs_form_logbook_requests', function (Blueprint $table) {
            foreach (['proceeded_at', 'registered_request_id'] as $col) {
                if (Schema::hasColumn('dcs_form_logbook_requests', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
