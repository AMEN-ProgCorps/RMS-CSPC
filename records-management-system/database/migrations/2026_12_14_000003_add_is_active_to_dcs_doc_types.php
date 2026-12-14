<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dcs_doc_types')) {
            return;
        }

        if (! Schema::hasColumn('dcs_doc_types', 'is_active')) {
            Schema::table('dcs_doc_types', function (Blueprint $table) {
                $table->boolean('is_active')->default(true)->after('doc_type_name');
            });

            try {
                DB::statement('ALTER TABLE dcs_doc_types ALTER COLUMN is_active SET DEFAULT true');
            } catch (\Throwable) {
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('dcs_doc_types') && Schema::hasColumn('dcs_doc_types', 'is_active')) {
            Schema::table('dcs_doc_types', function (Blueprint $table) {
                $table->dropColumn('is_active');
            });
        }
    }
};
