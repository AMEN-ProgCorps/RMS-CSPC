<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $tableName = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
        if (! Schema::hasTable($tableName)) {
            return;
        }

        Schema::table($tableName, function (Blueprint $table) use ($tableName) {
            if (! Schema::hasColumn($tableName, 'position')) {
                $table->string('position', 150)->nullable()->after('office_id');
            }
            if (! Schema::hasColumn($tableName, 'is_office_head')) {
                $table->boolean('is_office_head')->default(false)->after('position');
            }
        });

        try {
            Schema::table($tableName, function (Blueprint $table) {
                $table->index(['office_id', 'is_office_head'], 'idx_account_details_office_head');
            });
        } catch (\Throwable $e) {
            // Index may already exist
        }
    }

    public function down(): void
    {
        $tableName = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
        if (! Schema::hasTable($tableName)) {
            return;
        }

        try {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropIndex('idx_account_details_office_head');
            });
        } catch (\Throwable $e) {
            // Ignore if index does not exist
        }

        Schema::table($tableName, function (Blueprint $table) use ($tableName) {
            if (Schema::hasColumn($tableName, 'is_office_head')) {
                $table->dropColumn('is_office_head');
            }
            if (Schema::hasColumn($tableName, 'position')) {
                $table->dropColumn('position');
            }
        });
    }
};
