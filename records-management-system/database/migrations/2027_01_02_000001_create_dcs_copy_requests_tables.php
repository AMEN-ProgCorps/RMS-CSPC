<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dcs_copy_requests')) {
            Schema::create('dcs_copy_requests', function (Blueprint $table) {
                $table->id();
                $table->string('reference_no', 32)->unique();
                $table->unsignedBigInteger('registration_id')->index();
                $table->string('document_no', 120)->index();
                $table->string('document_title', 500);
                $table->string('revision_no', 40)->default('0');
                $table->string('document_type_label', 120)->nullable();
                $table->string('scanned_path_snapshot', 1000)->nullable();

                $table->unsignedBigInteger('office_id')->index();
                $table->string('office_code', 60)->nullable()->index();
                $table->string('office_name', 255)->nullable();

                $table->unsignedBigInteger('requested_by_user_id')->index();
                $table->string('requested_by_name', 255);
                $table->string('requested_by_email', 255)->nullable();

                $table->string('reason', 40)->default('lost')->index(); // lost | damaged | additional_copy | staff_turnover | other
                $table->text('incident_details');
                $table->string('incident_attachment_path', 1000)->nullable();
                $table->string('incident_attachment_name', 255)->nullable();

                $table->string('copy_format', 16)->default('soft')->index(); // soft | hard
                $table->string('status', 24)->default('pending')->index(); // pending | released | completed | rejected | revoked

                // Soft-copy protection & access controls
                $table->string('access_scope', 24)->default('requester_only'); // requester_only | office
                $table->text('password_encrypted')->nullable();
                $table->boolean('allow_print')->default(true);
                $table->timestamp('expires_at')->nullable()->index();
                $table->unsignedInteger('max_downloads')->nullable()->default(5);
                $table->unsignedInteger('download_count')->default(0);
                $table->unsignedInteger('password_reveal_count')->default(0);
                $table->timestamp('last_downloaded_at')->nullable();
                $table->unsignedBigInteger('last_downloaded_by_user_id')->nullable();

                // Hard-copy handover controls
                $table->string('hard_copy_no', 120)->nullable();
                $table->unsignedInteger('hard_copy_pages')->nullable();

                // Admin processing
                $table->unsignedBigInteger('processed_by_user_id')->nullable();
                $table->string('processed_by_name', 255)->nullable();
                $table->timestamp('processed_at')->nullable();
                $table->text('admin_remarks')->nullable();

                // Release, Receipt & Revocation
                $table->timestamp('released_at')->nullable()->index();
                $table->timestamp('received_at')->nullable();
                $table->unsignedBigInteger('received_by_user_id')->nullable();
                $table->string('received_by_name', 255)->nullable();
                $table->text('receipt_remarks')->nullable();
                $table->timestamp('revoked_at')->nullable();
                $table->unsignedBigInteger('revoked_by_user_id')->nullable();
                $table->string('revoked_by_name', 255)->nullable();
                $table->text('revoke_reason')->nullable();

                $table->timestamps();
            });
        }

        if (! Schema::hasTable('dcs_copy_request_logs')) {
            Schema::create('dcs_copy_request_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('copy_request_id')->index();
                $table->string('action', 40)->index(); // submitted | approved | rejected | released | password_revealed | downloaded | received | revoked | password_regenerated
                $table->string('fingerprint_code', 32)->nullable()->index();
                $table->string('fingerprint_token', 160)->nullable()->index();
                $table->unsignedBigInteger('actor_user_id')->nullable()->index();
                $table->string('actor_name', 255)->nullable();
                $table->string('actor_office', 255)->nullable();
                $table->string('ip_address', 64)->nullable();
                $table->string('user_agent', 500)->nullable();
                $table->text('details')->nullable();
                $table->timestamp('created_at')->useCurrent()->index();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dcs_copy_request_logs');
        Schema::dropIfExists('dcs_copy_requests');
    }
};
