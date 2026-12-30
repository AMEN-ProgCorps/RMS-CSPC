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
            if (! Schema::hasColumn('dcs_form_logbook_requests', 'assigned_doc_no')) {
                $table->string('assigned_doc_no', 150)->nullable()->after('template_link');
            }
            if (! Schema::hasColumn('dcs_form_logbook_requests', 'assigned_effectivity_date')) {
                $table->date('assigned_effectivity_date')->nullable()->after('assigned_doc_no');
            }
            if (! Schema::hasColumn('dcs_form_logbook_requests', 'assigned_revision_no')) {
                $table->string('assigned_revision_no', 40)->nullable()->after('assigned_effectivity_date');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('dcs_form_logbook_requests')) {
            return;
        }
        Schema::table('dcs_form_logbook_requests', function (Blueprint $table) {
            foreach (['assigned_doc_no', 'assigned_effectivity_date', 'assigned_revision_no'] as $col) {
                if (Schema::hasColumn('dcs_form_logbook_requests', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
