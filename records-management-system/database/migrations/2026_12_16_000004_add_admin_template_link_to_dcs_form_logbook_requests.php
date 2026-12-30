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
        if (! Schema::hasColumn('dcs_form_logbook_requests', 'admin_template_link')) {
            Schema::table('dcs_form_logbook_requests', function (Blueprint $table) {
                $table->string('admin_template_link', 2048)->nullable()->after('assigned_revision_no');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('dcs_form_logbook_requests') && Schema::hasColumn('dcs_form_logbook_requests', 'admin_template_link')) {
            Schema::table('dcs_form_logbook_requests', function (Blueprint $table) {
                $table->dropColumn('admin_template_link');
            });
        }
    }
};
