<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sys_edit_access_requests')) {
            return;
        }

        Schema::create('sys_edit_access_requests', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('subsystem', 20);              // 'rdp' | 'dts'
            $table->string('record_type', 50);            // 'rdp_record' | 'rdp_record_series' | 'dts_internal' | 'dts_external' | 'dts_application' | 'dts_issuance'
            $table->string('record_id', 100);             // Supports int IDs (RDP) and string/numeric IDs (DTS)
            $table->string('record_label', 255)->nullable();
            $table->unsignedInteger('requester_id');
            $table->unsignedInteger('office_id')->nullable();
            $table->string('office_code', 50)->nullable();
            $table->text('reason');
            $table->string('status', 20)->default('pending'); // 'pending' | 'approved' | 'rejected' | 'consumed' | 'revoked'
            $table->boolean('routed_to_admin')->default(false);
            $table->unsignedInteger('reviewed_by')->nullable();
            $table->text('review_remarks')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->index(['subsystem', 'record_type', 'record_id', 'requester_id', 'status'], 'idx_ear_lookup');
            $table->index(['office_id', 'status'], 'idx_ear_office_status');
            $table->index(['routed_to_admin', 'status'], 'idx_ear_admin_fallback');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sys_edit_access_requests');
    }
};
