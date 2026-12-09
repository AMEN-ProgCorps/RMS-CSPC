<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $tableName = Schema::hasTable('sys_subsystems') ? 'sys_subsystems' : 'subsystems';

        if (Schema::hasTable($tableName)) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                if (! Schema::hasColumn($tableName, 'display_name')) {
                    $table->string('display_name', 255)->nullable()->after('subsystem_name');
                }
                if (! Schema::hasColumn($tableName, 'url_slug')) {
                    $table->string('url_slug', 120)->nullable()->after('display_name');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        $tableName = Schema::hasTable('sys_subsystems') ? 'sys_subsystems' : 'subsystems';

        if (Schema::hasTable($tableName)) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $drop = [];
                if (Schema::hasColumn($tableName, 'url_slug')) {
                    $drop[] = 'url_slug';
                }
                if (Schema::hasColumn($tableName, 'display_name')) {
                    $drop[] = 'display_name';
                }
                if (! empty($drop)) {
                    $table->dropColumn($drop);
                }
            });
        }
    }
};
