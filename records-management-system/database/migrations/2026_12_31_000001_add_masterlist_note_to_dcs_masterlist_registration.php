<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dcs_masterlist_registration')) {
            return;
        }

        if (! Schema::hasColumn('dcs_masterlist_registration', 'masterlist_note')) {
            Schema::table('dcs_masterlist_registration', function (Blueprint $table) {
                $table->string('masterlist_note', 255)->nullable()->after('doc_title');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('dcs_masterlist_registration')) {
            return;
        }

        if (Schema::hasColumn('dcs_masterlist_registration', 'masterlist_note')) {
            Schema::table('dcs_masterlist_registration', function (Blueprint $table) {
                $table->dropColumn('masterlist_note');
            });
        }
    }
};
