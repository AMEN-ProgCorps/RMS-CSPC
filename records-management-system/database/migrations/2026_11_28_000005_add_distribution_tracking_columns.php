<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('dcs_distribution_offices')) {
            Schema::table('dcs_distribution_offices', function (Blueprint $table) {
                if (! Schema::hasColumn('dcs_distribution_offices', 'distributed_at')) {
                    $table->timestamp('distributed_at')->nullable()->after('distribution_date');
                }
                if (! Schema::hasColumn('dcs_distribution_offices', 'distributed_by')) {
                    $table->unsignedBigInteger('distributed_by')->nullable()->after('distributed_at');
                    $table->index('distributed_by', 'dcs_dist_offices_dist_by_idx');
                }
            });
        }

        if (Schema::hasTable('dcs_retrieval_offices')) {
            Schema::table('dcs_retrieval_offices', function (Blueprint $table) {
                if (! Schema::hasColumn('dcs_retrieval_offices', 'retrieved_by')) {
                    $table->unsignedBigInteger('retrieved_by')->nullable()->after('retrieval_time');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('dcs_distribution_offices')) {
            Schema::table('dcs_distribution_offices', function (Blueprint $table) {
                if (Schema::hasColumn('dcs_distribution_offices', 'distributed_by')) {
                    $table->dropIndex('dcs_dist_offices_dist_by_idx');
                    $table->dropColumn('distributed_by');
                }
                if (Schema::hasColumn('dcs_distribution_offices', 'distributed_at')) {
                    $table->dropColumn('distributed_at');
                }
            });
        }

        if (Schema::hasTable('dcs_retrieval_offices')) {
            Schema::table('dcs_retrieval_offices', function (Blueprint $table) {
                if (Schema::hasColumn('dcs_retrieval_offices', 'retrieved_by')) {
                    $table->dropColumn('retrieved_by');
                }
            });
        }
    }
};
