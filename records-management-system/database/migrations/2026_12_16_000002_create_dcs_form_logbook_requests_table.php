<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dcs_form_logbook_requests')) {
            Schema::create('dcs_form_logbook_requests', function (Blueprint $table) {
                $table->id();
                $table->string('request_kind', 24)->default('form'); // form | logbook
                $table->string('proposed_title', 500);
                $table->date('proposed_effectivity_date');
                $table->string('revision_no', 40)->default('0');
                $table->text('purpose');
                $table->string('template_link', 2048);
                $table->string('status', 24)->default('pending')->index(); // pending | returned | approved | completed
                $table->text('admin_remarks')->nullable();
                $table->timestamp('remarks_sent_at')->nullable();
                $table->unsignedBigInteger('remarks_sent_by')->nullable();
                $table->timestamp('approved_at')->nullable();
                $table->unsignedBigInteger('approved_by')->nullable();
                $table->timestamp('completed_at')->nullable();
                $table->unsignedBigInteger('completed_by')->nullable();
                $table->timestamp('resubmitted_at')->nullable();
                $table->unsignedInteger('resubmission_count')->default(0);
                $table->unsignedBigInteger('office_id')->nullable()->index();
                $table->unsignedBigInteger('created_by')->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('dcs_form_logbook_request_logs')) {
            Schema::create('dcs_form_logbook_request_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('form_request_id')->index();
                $table->string('action', 32); // submitted | remarks_sent | resubmitted | approved | completed
                $table->text('message')->nullable();
                $table->unsignedBigInteger('actor_id')->nullable();
                $table->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dcs_form_logbook_request_logs');
        Schema::dropIfExists('dcs_form_logbook_requests');
    }
};
