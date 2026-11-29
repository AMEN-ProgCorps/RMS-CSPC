<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dcs_signatory_templates')) {
            return;
        }

        Schema::table('dcs_signatory_templates', function (Blueprint $table) {
            if (! Schema::hasColumn('dcs_signatory_templates', 'cluster_code')) {
                $table->string('cluster_code', 50)->nullable()->after('college_id');
            }
            if (! Schema::hasColumn('dcs_signatory_templates', 'office_id')) {
                $table->unsignedBigInteger('office_id')->nullable()->after('cluster_code');
            }
            $table->index(['form_kind', 'doc_type_id', 'cluster_code', 'office_id'], 'dcs_sig_scope_idx');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('dcs_signatory_templates')) {
            return;
        }

        Schema::table('dcs_signatory_templates', function (Blueprint $table) {
            try {
                $table->dropIndex('dcs_sig_scope_idx');
            } catch (\Throwable) {
            }
            if (Schema::hasColumn('dcs_signatory_templates', 'office_id')) {
                $table->dropColumn('office_id');
            }
            if (Schema::hasColumn('dcs_signatory_templates', 'cluster_code')) {
                $table->dropColumn('cluster_code');
            }
        });
    }
};
