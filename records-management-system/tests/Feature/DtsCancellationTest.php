<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DtsCancellationService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class DtsCancellationTest extends TestCase
{
    use DatabaseTransactions;

    private string $tOffice;
    private string $tAccount;
    private string $tAccountDetails;
    private string $tConditionKey;
    private string $tConditionDetails;
    private string $tLogs;
    private string $tLogTypes;

    private string $officeRecords = 'TST_REC_CXL';
    private string $officeIctu = 'TST_ICTU_CXL';
    private string $officePress = 'TST_PRESS_CXL';

    private User $recordsUser;
    private User $ictuUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tOffice = Schema::hasTable('sys_office') ? 'sys_office' : 'office';
        $this->tAccount = Schema::hasTable('sys_account') ? 'sys_account' : 'account';
        $this->tAccountDetails = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
        $this->tConditionKey = Schema::hasTable('sys_condition_key') ? 'sys_condition_key' : 'condition_key';
        $this->tConditionDetails = Schema::hasTable('sys_condition_details') ? 'sys_condition_details' : 'condition_details';
        $this->tLogs = Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs';
        $this->tLogTypes = Schema::hasTable('dts_transaction_log_types') ? 'dts_transaction_log_types' : 'sub_document_tracking_system_logs_types';

        foreach ([
            $this->officeRecords => 'Test Records Unit',
            $this->officeIctu => 'Test ICT Unit',
            $this->officePress => 'Test President Office',
        ] as $code => $name) {
            DB::table($this->tOffice)->updateOrInsert(
                ['office_code' => $code],
                ['office_name' => $name, 'is_active' => true]
            );
        }

        $maxKeyId = (int) (DB::table($this->tConditionKey)->max('id') ?: 100);
        $roleId = $maxKeyId + 91;
        DB::table($this->tConditionKey)->insert([
            'id' => $roleId,
            'role_name' => 'DTS Cancel Test Staff',
            'is_active' => true,
        ]);
        DB::table($this->tConditionDetails)->insert([
            'key_id' => $roleId,
            'is_sadm' => false,
            'can_access_dts' => true,
        ]);

        $this->recordsUser = $this->createTestUser('tst_rec_cxl_' . Str::random(5), $this->officeRecords, $roleId);
        $this->ictuUser = $this->createTestUser('tst_ictu_cxl_' . Str::random(5), $this->officeIctu, $roleId);
    }

    private function createTestUser(string $username, string $officeCode, int $roleId): User
    {
        $officeId = DB::table($this->tOffice)->where('office_code', $officeCode)->value('id');
        $accId = DB::table($this->tAccount)->insertGetId([
            'username' => $username,
            'password' => bcrypt('password123'),
            'role_id' => $roleId,
            'is_active' => true,
        ]);

        $detailRow = [
            'account_id' => $accId,
            'first_name' => 'Test',
            'last_name' => $officeCode,
        ];
        if (Schema::hasColumn($this->tAccountDetails, 'office_id') && $officeId) {
            $detailRow['office_id'] = $officeId;
        }
        if (Schema::hasColumn($this->tAccountDetails, 'office_code')) {
            $detailRow['office_code'] = $officeCode;
        }
        DB::table($this->tAccountDetails)->insert($detailRow);

        return User::findOrFail($accId);
    }

    /**
     * Create a sample transaction with flow RECORDS -> ICTU -> PRESS -> RECORDS
     * forwarded to ICTU (in transit, not yet received by ICTU).
     */
    private function createForwardedTransaction(): array
    {
        $txId = 'TRANS-CXL-' . strtoupper(Str::random(8));
        $qrCode = 'QR-CXL-' . strtoupper(Str::random(8));
        $flowCode = 'FLOW-CUSTOM-CXL-' . strtoupper(Str::random(6));
        $flowId = (int) (DB::table('dts_transaction_flow')->max('id') ?: 1000) + 1;
        $controlNumber = 'INT-2026-12-' . strtoupper(Str::random(6));

        DB::table('dts_qr_code')->insert([
            'code_id' => $qrCode,
            'qr_status' => 'used',
            'created_at' => now(),
        ]);

        DB::table('dts_transaction_flow')->insert([
            'flow_code' => $flowCode,
            'flow_name' => 'Test Cancel Flow',
            'id' => $flowId,
            'added_by' => $this->recordsUser->id,
            'date_added' => now(),
            'flow_use' => 'internal',
            'is_active' => true,
        ]);

        DB::table('dts_sequence_list')->insert([
            ['control_id' => $flowId, 'sequence_ranking' => 1, 'office_code' => $this->officeRecords, 'date_in' => now(), 'date_out' => now()],
            ['control_id' => $flowId, 'sequence_ranking' => 2, 'office_code' => $this->officeIctu, 'date_in' => null, 'date_out' => null],
            ['control_id' => $flowId, 'sequence_ranking' => 3, 'office_code' => $this->officePress, 'date_in' => null, 'date_out' => null],
            ['control_id' => $flowId, 'sequence_ranking' => 4, 'office_code' => 'ORIGIN', 'date_in' => null, 'date_out' => null],
        ]);

        DB::table('dts_transactions')->insert([
            'transaction_id' => $txId,
            'enable_notif' => true,
            'trans_type' => 'internal',
            'doc_dir' => null,
            'qr_code' => $qrCode,
            'current_office' => $this->officeIctu,
            'status' => 'ongoing',
            'sequence' => 2,
        ]);

        DB::table('dts_transaction_details')->insert([
            'id' => $txId,
            'type' => 'internal',
            'created_by' => $this->recordsUser->id,
            'originated_from' => $this->officeRecords,
            'current_office_hold' => $this->officeIctu,
            'status' => 'ongoing',
            'transaction_flow' => $flowCode,
            'is_active' => true,
            'date_created' => now(),
            'control_number' => $controlNumber,
        ]);

        DB::table($this->tLogs)->insert([
            [
                'transaction_id' => $txId,
                'office_code' => $this->officeRecords,
                'type' => 'created',
                'date_in' => now(),
                'date_out' => now(),
                'notes' => 'Created at Records',
                'performed_by' => $this->recordsUser->id,
            ],
            [
                'transaction_id' => $txId,
                'office_code' => $this->officeIctu,
                'type' => 'forwarded',
                'date_in' => null,
                'date_out' => null,
                'notes' => 'Forwarded to ICTU',
                'performed_by' => $this->recordsUser->id,
            ],
        ]);

        return [
            'txId' => $txId,
            'flowId' => $flowId,
            'controlNumber' => $controlNumber,
        ];
    }

    private function loadTx(string $txId): object
    {
        return DB::table('dts_transactions as dt')
            ->join('dts_transaction_details as dtd', 'dtd.id', '=', 'dt.transaction_id')
            ->where('dt.transaction_id', $txId)
            ->select('dt.*', 'dtd.created_by', 'dtd.originated_from', 'dtd.transaction_flow', 'dtd.control_number', 'dtd.is_active')
            ->first();
    }

    private function simulateIctuReceive(string $txId, int $flowId): void
    {
        DB::table('dts_sequence_list')
            ->where('control_id', $flowId)
            ->where('sequence_ranking', 2)
            ->update(['date_in' => now()]);

        DB::table($this->tLogs)
            ->where('transaction_id', $txId)
            ->where('office_code', $this->officeIctu)
            ->whereNull('date_in')
            ->update([
                'type' => 'received',
                'date_in' => now(),
                'performed_by' => $this->ictuUser->id,
            ]);
    }

    public function test_origin_can_soft_delete_before_any_other_office_receives(): void
    {
        $ctx = $this->createForwardedTransaction();
        $tx = $this->loadTx($ctx['txId']);

        Auth::login($this->recordsUser);

        $this->assertFalse(DtsCancellationService::hasBeenReceivedByAnotherOffice($ctx['txId'], $this->officeRecords));
        $this->assertTrue(DtsCancellationService::canDelete($tx, $this->recordsUser));
        $this->assertFalse(DtsCancellationService::canCancel($tx, $this->recordsUser));

        $res = DtsCancellationService::deleteTransaction($ctx['txId'], $this->recordsUser->id, 'Wrong particulars');
        $this->assertTrue($res['success']);

        // Soft-deleted: record still exists in DB with is_active = false
        $details = DB::table('dts_transaction_details')->where('id', $ctx['txId'])->first();
        $this->assertNotNull($details);
        $this->assertFalse((bool) $details->is_active);

        $deletedLog = DB::table($this->tLogs)
            ->where('transaction_id', $ctx['txId'])
            ->where('type', 'deleted')
            ->first();
        $this->assertNotNull($deletedLog);
    }

    public function test_delete_is_blocked_once_ictu_receives_and_cancel_requires_return_to_origin(): void
    {
        $ctx = $this->createForwardedTransaction();
        $this->simulateIctuReceive($ctx['txId'], $ctx['flowId']);

        $tx = $this->loadTx($ctx['txId']);

        $this->assertTrue(DtsCancellationService::hasBeenReceivedByAnotherOffice($ctx['txId'], $this->officeRecords));
        $this->assertFalse(DtsCancellationService::canDelete($tx, $this->recordsUser));
        $this->assertFalse(DtsCancellationService::canCancel($tx, $this->recordsUser));
        $this->assertFalse(DtsCancellationService::canCancel($tx, $this->ictuUser));
        $this->assertTrue(DtsCancellationService::canReturnForCancellation($tx, $this->ictuUser));

        // Attempting to delete must throw
        $this->expectException(\Exception::class);
        DtsCancellationService::deleteTransaction($ctx['txId'], $this->recordsUser->id);
    }

    public function test_ictu_returns_to_records_then_records_permanently_cancels(): void
    {
        $ctx = $this->createForwardedTransaction();
        $this->simulateIctuReceive($ctx['txId'], $ctx['flowId']);

        // 1. ICTU returns to RECORDS for cancellation
        Auth::login($this->ictuUser);
        $retRes = DtsCancellationService::returnToOriginForCancellation(
            $ctx['txId'],
            'Requested by Records for cancellation',
            $this->ictuUser->id
        );
        $this->assertTrue($retRes['success']);
        $this->assertSame($this->officeRecords, $retRes['returned_to']);

        // 2. Back at RECORDS: delete is STILL false (immutable log shows ICTU received it), cancel is now true
        $txAtOrigin = $this->loadTx($ctx['txId']);
        $this->assertSame($this->officeRecords, $txAtOrigin->current_office);
        $this->assertTrue(DtsCancellationService::hasBeenReceivedByAnotherOffice($ctx['txId'], $this->officeRecords));
        $this->assertFalse(DtsCancellationService::canDelete($txAtOrigin, $this->recordsUser));
        $this->assertTrue(DtsCancellationService::canCancel($txAtOrigin, $this->recordsUser));

        // 3. RECORDS cancels the transaction
        Auth::login($this->recordsUser);
        $cancelRes = DtsCancellationService::cancelTransaction(
            $ctx['txId'],
            'Duplicate request superseded by new memo',
            $this->recordsUser->id
        );
        $this->assertTrue($cancelRes['success']);

        // Verify both tables updated to 'cancelled'
        $txFinal = DB::table('dts_transactions')->where('transaction_id', $ctx['txId'])->first();
        $detFinal = DB::table('dts_transaction_details')->where('id', $ctx['txId'])->first();
        $this->assertSame('cancelled', $txFinal->status);
        $this->assertSame('cancelled', $detFinal->status);
        $this->assertTrue((bool) $detFinal->is_active);

        // Verify 'cancelled' audit log inserted
        $cancelLog = DB::table($this->tLogs)
            ->where('transaction_id', $ctx['txId'])
            ->where('type', 'cancelled')
            ->first();
        $this->assertNotNull($cancelLog);
        $this->assertSame('Duplicate request superseded by new memo', $cancelLog->notes);

        // Terminal state: cannot delete or cancel again
        $txLoaded = $this->loadTx($ctx['txId']);
        $this->assertFalse(DtsCancellationService::canDelete($txLoaded, $this->recordsUser));
        $this->assertFalse(DtsCancellationService::canCancel($txLoaded, $this->recordsUser));
    }

    public function test_origin_can_revert_unreceived_forward_to_received_then_cancel(): void
    {
        $ctx = $this->createForwardedTransaction();
        $tx = $this->loadTx($ctx['txId']);

        Auth::login($this->recordsUser);

        // ICTU has not received it yet -> RECORDS can Revert, cannot Cancel yet
        $this->assertTrue(DtsCancellationService::canRevertForward($tx, $this->recordsUser));
        $this->assertFalse(DtsCancellationService::canCancel($tx, $this->recordsUser));

        $revRes = DtsCancellationService::revertForwardedTransaction(
            $ctx['txId'],
            $this->recordsUser->id,
            'Sent wrong document'
        );
        $this->assertTrue($revRes['success']);
        $this->assertSame($this->officeRecords, $revRes['reverted_to']);

        // Now back at RECORDS with a 'received' log (appears on Received Transactions) -> can Cancel This Transaction
        $txReverted = $this->loadTx($ctx['txId']);
        $this->assertSame($this->officeRecords, $txReverted->current_office);
        $this->assertSame(1, (int) $txReverted->sequence);
        $this->assertTrue(DtsCancellationService::canCancel($txReverted, $this->recordsUser));

        $cancelRes = DtsCancellationService::cancelTransaction(
            $ctx['txId'],
            'Cancelled after reverting',
            $this->recordsUser->id
        );
        $this->assertTrue($cancelRes['success']);
        $this->assertSame('cancelled', $this->loadTx($ctx['txId'])->status);
    }

    public function test_revert_is_blocked_once_destination_office_receives(): void
    {
        $ctx = $this->createForwardedTransaction();
        $this->simulateIctuReceive($ctx['txId'], $ctx['flowId']);

        $tx = $this->loadTx($ctx['txId']);
        $this->assertFalse(DtsCancellationService::canRevertForward($tx, $this->recordsUser));

        $this->expectException(\Exception::class);
        DtsCancellationService::revertForwardedTransaction($ctx['txId'], $this->recordsUser->id);
    }
}
