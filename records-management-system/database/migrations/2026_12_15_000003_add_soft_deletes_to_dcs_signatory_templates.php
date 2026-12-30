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
            if (! Schema::hasColumn('dcs_signatory_templates', 'deleted_at')) {
                $table->timestamp('deleted_at')->nullable()->index();
            }
            if (! Schema::hasColumn('dcs_signatory_templates', 'deleted_by')) {
                $table->unsignedBigInteger('deleted_by')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('dcs_signatory_templates')) {
            return;
        }
        Schema::table('dcs_signatory_templates', function (Blueprint $table) {
            if (Schema::hasColumn('dcs_signatory_templates', 'deleted_by')) {
                $table->dropColumn('deleted_by');
            }
            if (Schema::hasColumn('dcs_signatory_templates', 'deleted_at')) {
                $table->dropColumn('deleted_at');
            }
        });
    }
};
