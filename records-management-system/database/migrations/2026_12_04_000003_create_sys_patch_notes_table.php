<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sys_patch_notes')) {
            Schema::create('sys_patch_notes', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('release_key', 120)->unique();
                $table->string('subsystem_code', 32)->index();
                $table->string('subsystem_name', 120);
                $table->string('version', 64);
                $table->string('clean_version', 64);
                $table->string('release_date', 32)->nullable();
                $table->text('summary')->nullable();
                $table->json('categories');
                $table->text('raw_markdown')->nullable();
                $table->unsignedInteger('sort_order')->default(0)->index();
                $table->string('source_hash', 64)->nullable()->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('sys_patch_note_reads')) {
            Schema::create('sys_patch_note_reads', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('account_id')->unique();
                $table->string('last_seen_release_key', 120)->nullable()->index();
                $table->timestamp('seen_at')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sys_patch_note_reads');
        Schema::dropIfExists('sys_patch_notes');
    }
};
