<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dts_cf_presets')) {
            Schema::create('dts_cf_presets', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('preset_code', 64)->unique();
                $table->string('preset_name', 150);
                $table->string('preset_for', 20)->default('office'); // 'user' | 'office' | 'system'
                $table->json('office_codes');
                $table->unsignedBigInteger('added_by')->index();
                $table->unsignedBigInteger('office_id')->nullable()->index();
                $table->boolean('is_active')->default(true)->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dts_cf_presets');
    }
};
