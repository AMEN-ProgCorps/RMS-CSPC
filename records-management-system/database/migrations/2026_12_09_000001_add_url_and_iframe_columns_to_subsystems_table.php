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
                if (! Schema::hasColumn($tableName, 'url')) {
                    $table->string('url', 2048)->nullable()->after('subsystem_version');
                }
                if (! Schema::hasColumn($tableName, 'is_iframe')) {
                    $table->boolean('is_iframe')->default(false)->after('url');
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
                if (Schema::hasColumn($tableName, 'is_iframe')) {
                    $drop[] = 'is_iframe';
                }
                if (Schema::hasColumn($tableName, 'url')) {
                    $drop[] = 'url';
                }
                if (! empty($drop)) {
                    $table->dropColumn($drop);
                }
            });
        }
    }
};
