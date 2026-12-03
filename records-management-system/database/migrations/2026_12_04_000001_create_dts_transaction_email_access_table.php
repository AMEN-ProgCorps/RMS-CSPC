<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dts_transaction_email_access')) {
            Schema::create('dts_transaction_email_access', function (Blueprint $table) {
                $table->id();
                $table->string('transaction_id');
                $table->unsignedBigInteger('email_access_id');
                $table->timestamp('created_at')->useCurrent();

                $table->unique(['transaction_id', 'email_access_id'], 'dts_tx_email_access_unique');
                $table->index('transaction_id', 'dts_tx_email_access_tx_idx');
                $table->index('email_access_id', 'dts_tx_email_access_email_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('dts_transaction_email_access');
    }
};
