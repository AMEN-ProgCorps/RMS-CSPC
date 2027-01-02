<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('dcs_copy_requests') && ! Schema::hasColumn('dcs_copy_requests', 'custom_reason')) {
            Schema::table('dcs_copy_requests', function (Blueprint $table) {
                $table->string('custom_reason', 255)->nullable()->after('reason');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('dcs_copy_requests') && Schema::hasColumn('dcs_copy_requests', 'custom_reason')) {
            Schema::table('dcs_copy_requests', function (Blueprint $table) {
                $table->dropColumn('custom_reason');
            });
        }
    }
};
