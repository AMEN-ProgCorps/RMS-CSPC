<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('dcs_office_intake_trails')) {
            return;
        }

        Schema::create('dcs_office_intake_trails', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('intake_type', 16);
            $table->unsignedBigInteger('intake_id');
            $table->string('event_type', 48);
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name', 160)->nullable();
            $table->text('reason')->nullable();
            $table->longText('changes_json')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['intake_type', 'intake_id', 'id'], 'idx_dcs_ofi_trails_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dcs_office_intake_trails');
    }
};
