<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sys_office_tasks')) {
            return;
        }

        Schema::create('sys_office_tasks', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('office_id');
            $table->string('office_code', 50)->nullable();
            $table->string('title', 200);
            $table->text('description')->nullable();
            $table->unsignedInteger('assigned_to');
            $table->unsignedInteger('assigned_by');
            $table->string('priority', 20)->default('normal'); // low | normal | high | urgent
            $table->string('status', 20)->default('pending');  // pending | in_progress | done | cancelled
            $table->string('subsystem_ref', 20)->nullable();   // dts | rdp | dcs | general
            $table->string('reference_code', 120)->nullable();
            $table->date('due_date')->nullable();
            $table->text('staff_notes')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['office_id', 'status'], 'idx_office_tasks_office_status');
            $table->index(['assigned_to', 'status'], 'idx_office_tasks_assignee_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sys_office_tasks');
    }
};
