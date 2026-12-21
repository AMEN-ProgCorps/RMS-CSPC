<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('dcs_document_requests') && ! Schema::hasColumn('dcs_document_requests', 'is_historical_backfill')) {
            Schema::table('dcs_document_requests', function (Blueprint $table) {
                $table->boolean('is_historical_backfill')->default(false)->index();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('dcs_document_requests') && Schema::hasColumn('dcs_document_requests', 'is_historical_backfill')) {
            Schema::table('dcs_document_requests', function (Blueprint $table) {
                $table->dropColumn('is_historical_backfill');
            });
        }
    }
};
