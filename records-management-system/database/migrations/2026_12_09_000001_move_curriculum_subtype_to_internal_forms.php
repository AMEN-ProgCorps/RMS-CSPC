<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dcs_doc_types')) {
            return;
        }

        $internalFormsId = DB::table('dcs_doc_types')
            ->whereNull('parent_id')
            ->whereRaw('LOWER(TRIM(doc_type_name)) = ?', ['internal forms'])
            ->value('id');

        if (! $internalFormsId) {
            return;
        }

        DB::table('dcs_doc_types')
            ->whereRaw('LOWER(TRIM(doc_type_name)) = ?', ['curriculum'])
            ->whereNotNull('parent_id')
            ->update(['parent_id' => (int) $internalFormsId]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('dcs_doc_types')) {
            return;
        }

        $internalId = DB::table('dcs_doc_types')
            ->whereNull('parent_id')
            ->whereRaw('LOWER(TRIM(doc_type_name)) = ?', ['internal'])
            ->value('id');

        if (! $internalId) {
            return;
        }

        DB::table('dcs_doc_types')
            ->whereRaw('LOWER(TRIM(doc_type_name)) = ?', ['curriculum'])
            ->whereNotNull('parent_id')
            ->update(['parent_id' => (int) $internalId]);
    }
};
