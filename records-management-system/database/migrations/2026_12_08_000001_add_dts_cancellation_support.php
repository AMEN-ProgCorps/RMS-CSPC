<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $logTypesTable = Schema::hasTable('dts_transaction_log_types')
            ? 'dts_transaction_log_types'
            : (Schema::hasTable('sub_document_tracking_system_logs_types') ? 'sub_document_tracking_system_logs_types' : null);

        if ($logTypesTable) {
            $now = now();
            $types = [
                [
                    'type_id' => 'cancelled',
                    'type_label' => 'Cancelled',
                    'description' => 'The transaction has been cancelled by the originating office.',
                ],
                [
                    'type_id' => 'deleted',
                    'type_label' => 'Deleted',
                    'description' => 'The transaction was soft-deleted by the originating office before any other office received it.',
                ],
            ];

            foreach ($types as $t) {
                DB::table($logTypesTable)->updateOrInsert(
                    ['type_id' => $t['type_id']],
                    [
                        'type_label' => $t['type_label'],
                        'description' => $t['description'],
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );
            }
        }

        if (Schema::hasTable('dts_transaction_details')) {
            Schema::table('dts_transaction_details', function (Blueprint $table) {
                if (!Schema::hasColumn('dts_transaction_details', 'cancelled_by')) {
                    $table->unsignedInteger('cancelled_by')->nullable()->after('status');
                }
                if (!Schema::hasColumn('dts_transaction_details', 'cancelled_at')) {
                    $table->timestamp('cancelled_at')->nullable()->after('cancelled_by');
                }
                if (!Schema::hasColumn('dts_transaction_details', 'cancellation_reason')) {
                    $table->text('cancellation_reason')->nullable()->after('cancelled_at');
                }
                if (!Schema::hasColumn('dts_transaction_details', 'deleted_by')) {
                    $table->unsignedInteger('deleted_by')->nullable()->after('is_active');
                }
                if (!Schema::hasColumn('dts_transaction_details', 'deleted_at')) {
                    $table->timestamp('deleted_at')->nullable()->after('deleted_by');
                }
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('dts_transaction_details')) {
            Schema::table('dts_transaction_details', function (Blueprint $table) {
                $cols = array_values(array_filter(
                    ['cancelled_by', 'cancelled_at', 'cancellation_reason', 'deleted_by', 'deleted_at'],
                    fn ($col) => Schema::hasColumn('dts_transaction_details', $col)
                ));
                if (!empty($cols)) {
                    $table->dropColumn($cols);
                }
            });
        }
    }
};
