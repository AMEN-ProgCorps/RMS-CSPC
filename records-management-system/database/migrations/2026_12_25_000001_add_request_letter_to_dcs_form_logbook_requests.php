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
            if (! Schema::hasColumn('dcs_form_logbook_requests', 'request_letter_path')) {
                $table->string('request_letter_path', 512)->nullable()->after('template_link');
            }
            if (! Schema::hasColumn('dcs_form_logbook_requests', 'request_letter_original_name')) {
                $table->string('request_letter_original_name', 255)->nullable()->after('request_letter_path');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('dcs_form_logbook_requests')) {
            return;
        }
        Schema::table('dcs_form_logbook_requests', function (Blueprint $table) {
            if (Schema::hasColumn('dcs_form_logbook_requests', 'request_letter_original_name')) {
                $table->dropColumn('request_letter_original_name');
            }
            if (Schema::hasColumn('dcs_form_logbook_requests', 'request_letter_path')) {
                $table->dropColumn('request_letter_path');
            }
        });
    }
};
