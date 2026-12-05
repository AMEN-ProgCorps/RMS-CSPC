<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dts_logbook_entries')) {
            Schema::create('dts_logbook_entries', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->string('transaction_id', 120)->nullable()->index();
                $table->string('office_code', 64)->index();
                $table->unsignedSmallInteger('log_year')->index();
                $table->unsignedTinyInteger('log_month')->index();

                // Left NO. column status highlight: green | yellow | red | none
                $table->string('row_color', 16)->nullable();

                // Blue section: Registration (logbook-only fields)
                $table->string('file_code', 120)->nullable();
                $table->timestamp('hardcopy_received_at')->nullable();

                // Yellow section: For Approval
                $table->string('approval_forwarded_to', 160)->nullable();
                $table->string('approval_returned_to', 160)->nullable();
                $table->timestamp('approval_released_office_at')->nullable();
                $table->text('approval_remarks')->nullable();

                // Green section: With Action
                $table->timestamp('action_hardcopy_received_at')->nullable();
                $table->string('action_destination', 160)->nullable();
                $table->string('action_received_by', 160)->nullable();
                $table->timestamp('action_released_office_at')->nullable();
                $table->text('action_remarks')->nullable();

                // Red section: Date Filed (last Friday of the month)
                $table->date('date_filed')->nullable();

                // Fallback fields for manual (non-RMS) hard-copy logbook rows
                $table->string('manual_control_no', 120)->nullable();
                $table->string('manual_barcode', 120)->nullable();
                $table->string('manual_source', 180)->nullable();
                $table->text('manual_subject')->nullable();
                $table->string('manual_doc_type', 80)->nullable();

                $table->unsignedBigInteger('updated_by')->nullable();
                $table->timestamps();

                $table->unique(['transaction_id', 'office_code'], 'dts_logbook_tx_office_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dts_logbook_entries');
    }
};
