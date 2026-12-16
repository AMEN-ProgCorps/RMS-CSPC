<?php

namespace Tests\Feature;

use App\Services\DtsCancellationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class DtsUnreceivedAutoHandleTest extends TestCase
{
    use DatabaseTransactions;

    private string $tSettings;
    private string $tOffice;
    private string $tLogs;
    private string $tNotif;
    private string $tNotifContent;

    private string $officeOrigin = 'TST_AUTO_ORIG';
    private string $officeDest = 'TST_AUTO_DEST';
    private string $officeThird = 'TST_AUTO_THIRD';

    protected function setUp(): void
    {
        parent::setUp();

        $this->tSettings = Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
        $this->tOffice = Schema::hasTable('sys_office') ? 'sys_office' : 'office';
        $this->tLogs = Schema::hasTable('dts_transaction_logs') ? 'dts_transaction_logs' : 'sub_document_tracking_system_logs';
        $this->tNotif = Schema::hasTable('sys_notifications') ? 'sys_notifications' : 'notifications';
        $this->tNotifContent = Schema::hasTable('sys_notif_content') ? 'sys_notif_content' : 'notif_content';

        foreach ([
            $this->officeOrigin => 'Test Auto Origin Office',
            $this->officeDest => 'Test Auto Dest Office',
            $this->officeThird => 'Test Auto Third Office',
        ] as $code => $name) {
            DB::table($this->tOffice)->updateOrInsert(
                ['office_code' => $code],
                ['office_name' => $name, 'is_active' => true]
            );
        }

        DtsCancellationService::clearUnreceivedAutoHandleConfigCache();
    }

    private function setAutoHandleSettings(array $overrides = []): void
    {
        $values = array_merge([
            'dts_unreceived_auto_handle_enabled' => 'true',
            'dts_unreceived_auto_handle_action' => 'revert',
            'dts_unreceived_auto_handle_days' => '1',
            'dts_unreceived_auto_handle_day_mode' => 'calendar',
            'dts_unreceived_auto_handle_scope' => 'all',
        ], $overrides);

        foreach ($values as $key => $val) {
            DB::table($this->tSettings)->updateOrInsert(
                ['key' => $key],
                ['value' => (string) $val, 'updated_at' => now()]
            );
        }

        DtsCancellationService::clearUnreceivedAutoHandleConfigCache();
    }

    private function createUnreceivedForwardedTransaction(
        Carbon $forwardedAt,
        int $currentSequence = 2,
        bool $destinationReceived = false
    ): array {
        $txId = 'TRANS-AUTO-' . strtoupper(Str::random(8));
        $qrCode = 'QR-AUTO-' . strtoupper(Str::random(8));
        $flowCode = 'FLOW-AUTO-' . strtoupper(Str::random(6));
        $flowId = (int) (DB::table('dts_transaction_flow')->max('id') ?: 2000) + 1;
        $controlNumber = 'INT-2026-AUTO-' . strtoupper(Str::random(5));

        DB::table('dts_qr_code')->insert([
            'code_id' => $qrCode,
            'qr_status' => 'used',
            'created_at' => $forwardedAt,
        ]);

        $accountTbl = Schema::hasTable('sys_account') ? 'sys_account' : 'account';
        $actorId = (int) (DB::table($accountTbl)->value('id') ?: 1);

        DB::table('dts_transaction_flow')->insert([
            'id' => $flowId,
            'flow_code' => $flowCode,
            'flow_name' => 'Test Auto Handle Flow',
            'added_by' => $actorId,
            'date_added' => $forwardedAt,
            'flow_use' => 'internal',
            'is_active' => true,
        ]);

        $currentOffice = $currentSequence === 3 ? $this->officeThird : $this->officeDest;

        DB::table('dts_sequence_list')->insert([
            [
                'control_id' => $flowId,
                'sequence_ranking' => 1,
                'office_code' => $this->officeOrigin,
                'date_in' => $forwardedAt->copy()->subMinutes(10),
                'date_out' => $forwardedAt,
            ],
            [
                'control_id' => $flowId,
                'sequence_ranking' => 2,
                'office_code' => $this->officeDest,
                'date_in' => $currentSequence === 3 ? $forwardedAt->copy()->subMinutes(5) : ($destinationReceived ? $forwardedAt->copy()->addMinutes(5) : null),
                'date_out' => $currentSequence === 3 ? $forwardedAt : null,
            ],
            [
                'control_id' => $flowId,
                'sequence_ranking' => 3,
                'office_code' => $this->officeThird,
                'date_in' => null,
                'date_out' => null,
            ],
        ]);

        $txData = [
            'transaction_id' => $txId,
            'enable_notif' => true,
            'trans_type' => 'internal',
            'doc_dir' => null,
            'qr_code' => $qrCode,
            'current_office' => $currentOffice,
            'sequence' => $currentSequence,
            'status' => 'ongoing',
        ];
        if (Schema::hasColumn('dts_transactions', 'pending_working_hours_dispatch')) {
            $txData['pending_working_hours_dispatch'] = false;
        }
        DB::table('dts_transactions')->insert($txData);

        $detailData = [
            'id' => $txId,
            'type' => 'internal',
            'created_by' => $actorId,
            'control_number' => $controlNumber,
            'transaction_flow' => $flowCode,
            'originated_from' => $this->officeOrigin,
            'current_office_hold' => $currentOffice,
            'status' => 'ongoing',
            'is_active' => true,
            'date_created' => $forwardedAt->copy()->subMinutes(10),
        ];
        DB::table('dts_transaction_details')->insert($detailData);

        // Sender forwarded log
        $senderOffice = $currentSequence === 3 ? $this->officeDest : $this->officeOrigin;
        DB::table($this->tLogs)->insert([
            'transaction_id' => $txId,
            'office_code' => $senderOffice,
            'type' => 'forwarded',
            'date_in' => $forwardedAt->copy()->subMinutes(10),
            'date_out' => $forwardedAt,
            'notes' => 'Forwarded for testing',
        ]);

        if ($destinationReceived) {
            DB::table($this->tLogs)->insert([
                'transaction_id' => $txId,
                'office_code' => $currentOffice,
                'type' => 'received',
                'date_in' => $forwardedAt->copy()->addMinutes(5),
                'date_out' => null,
                'notes' => 'Received by destination',
            ]);
        } else {
            DB::table($this->tLogs)->insert([
                'transaction_id' => $txId,
                'office_code' => $currentOffice,
                'type' => 'forwarded',
                'date_in' => null,
                'date_out' => null,
                'notes' => 'Pending receipt',
            ]);
        }

        return [
            'transaction_id' => $txId,
            'control_number' => $controlNumber,
            'flow_id' => $flowId,
        ];
    }

    public function test_disabled_toggle_skips_stale_unreceived_transactions(): void
    {
        $this->setAutoHandleSettings(['dts_unreceived_auto_handle_enabled' => 'false']);

        $now = Carbon::parse('2026-12-15 10:00:00');
        $tx = $this->createUnreceivedForwardedTransaction($now->copy()->subDays(5));

        $res = DtsCancellationService::processStaleUnreceivedTransactions($now);

        $this->assertSame(0, $res['processed']);
        $row = DB::table('dts_transactions')->where('transaction_id', $tx['transaction_id'])->first();
        $this->assertSame($this->officeDest, $row->current_office);
        $this->assertSame(2, (int) $row->sequence);
        $this->assertSame('ongoing', $row->status);
    }

    public function test_auto_revert_returns_stale_unreceived_transaction_to_sender_received_queue(): void
    {
        $this->setAutoHandleSettings([
            'dts_unreceived_auto_handle_enabled' => 'true',
            'dts_unreceived_auto_handle_action' => 'revert',
            'dts_unreceived_auto_handle_days' => '1',
            'dts_unreceived_auto_handle_day_mode' => 'calendar',
            'dts_unreceived_auto_handle_scope' => 'all',
        ]);

        $now = Carbon::parse('2026-12-15 10:00:00');
        $stale = $this->createUnreceivedForwardedTransaction($now->copy()->subDays(2));
        $fresh = $this->createUnreceivedForwardedTransaction($now->copy()->subHours(6));
        $received = $this->createUnreceivedForwardedTransaction($now->copy()->subDays(3), 2, true);

        $res = DtsCancellationService::processStaleUnreceivedTransactions($now);

        $this->assertContains($stale['transaction_id'], $res['transaction_ids']);
        $this->assertNotContains($fresh['transaction_id'], $res['transaction_ids']);
        $this->assertNotContains($received['transaction_id'], $res['transaction_ids']);

        // Stale transaction reverted to origin office at sequence 1
        $staleTx = DB::table('dts_transactions')->where('transaction_id', $stale['transaction_id'])->first();
        $this->assertSame($this->officeOrigin, $staleTx->current_office);
        $this->assertSame(1, (int) $staleTx->sequence);
        $this->assertSame('ongoing', $staleTx->status);

        // Step 1 reopened in dts_sequence_list
        $step1 = DB::table('dts_sequence_list')
            ->where('control_id', $stale['flow_id'])
            ->where('sequence_ranking', 1)
            ->first();
        $this->assertNull($step1->date_out);

        // Destination pending log removed and sender received log inserted
        $destPending = DB::table($this->tLogs)
            ->where('transaction_id', $stale['transaction_id'])
            ->where('office_code', $this->officeDest)
            ->whereNull('date_in')
            ->exists();
        $this->assertFalse($destPending);

        $senderLog = DB::table($this->tLogs)
            ->where('transaction_id', $stale['transaction_id'])
            ->where('office_code', $this->officeOrigin)
            ->where('type', 'received')
            ->orderByDesc('id')
            ->first();
        $this->assertNotNull($senderLog);
        $this->assertStringContainsString('Auto-reverted by system', (string) $senderLog->notes);

        // Fresh & already-received transactions untouched
        $freshTx = DB::table('dts_transactions')->where('transaction_id', $fresh['transaction_id'])->first();
        $this->assertSame($this->officeDest, $freshTx->current_office);

        $receivedTx = DB::table('dts_transactions')->where('transaction_id', $received['transaction_id'])->first();
        $this->assertSame($this->officeDest, $receivedTx->current_office);
    }

    public function test_auto_cancel_permanently_cancels_stale_unreceived_transaction(): void
    {
        $this->setAutoHandleSettings([
            'dts_unreceived_auto_handle_enabled' => 'true',
            'dts_unreceived_auto_handle_action' => 'cancel',
            'dts_unreceived_auto_handle_days' => '2',
            'dts_unreceived_auto_handle_day_mode' => 'calendar',
            'dts_unreceived_auto_handle_scope' => 'all',
        ]);

        $now = Carbon::parse('2026-12-15 10:00:00');
        $stale = $this->createUnreceivedForwardedTransaction($now->copy()->subDays(3));

        $res = DtsCancellationService::processStaleUnreceivedTransactions($now);

        $this->assertContains($stale['transaction_id'], $res['transaction_ids']);

        $staleTx = DB::table('dts_transactions')->where('transaction_id', $stale['transaction_id'])->first();
        $this->assertSame('cancelled', $staleTx->status);
        $this->assertSame($this->officeOrigin, $staleTx->current_office);

        $staleDetail = DB::table('dts_transaction_details')->where('id', $stale['transaction_id'])->first();
        $this->assertSame('cancelled', $staleDetail->status);

        $summary = DtsCancellationService::getCancellationSummary($staleDetail);
        $this->assertNotNull($summary);
        $this->assertSame('System (Auto-Cancelled)', $summary['cancelled_by']);
        $this->assertStringContainsString('Auto-cancelled by system', $summary['reason']);
    }

    public function test_initial_only_scope_ignores_later_station_forwards(): void
    {
        $this->setAutoHandleSettings([
            'dts_unreceived_auto_handle_enabled' => 'true',
            'dts_unreceived_auto_handle_action' => 'revert',
            'dts_unreceived_auto_handle_days' => '1',
            'dts_unreceived_auto_handle_day_mode' => 'calendar',
            'dts_unreceived_auto_handle_scope' => 'initial_only',
        ]);

        $now = Carbon::parse('2026-12-15 10:00:00');
        $step2Stale = $this->createUnreceivedForwardedTransaction($now->copy()->subDays(2), 2);
        $step3Stale = $this->createUnreceivedForwardedTransaction($now->copy()->subDays(2), 3);

        $res = DtsCancellationService::processStaleUnreceivedTransactions($now);

        $this->assertContains($step2Stale['transaction_id'], $res['transaction_ids']);
        $this->assertNotContains($step3Stale['transaction_id'], $res['transaction_ids']);

        $step3Row = DB::table('dts_transactions')->where('transaction_id', $step3Stale['transaction_id'])->first();
        $this->assertSame($this->officeThird, $step3Row->current_office);
        $this->assertSame(3, (int) $step3Row->sequence);
    }

    public function test_end_of_day_cutoff_with_pre_trigger_warning_and_min_hours(): void
    {
        $this->setAutoHandleSettings([
            'dts_unreceived_auto_handle_enabled' => 'true',
            'dts_unreceived_auto_handle_action' => 'revert',
            'dts_unreceived_auto_handle_trigger_mode' => 'end_of_day',
            'dts_unreceived_auto_handle_day_mode' => 'calendar',
            'dts_unreceived_auto_handle_eod_time' => '17:00',
            'dts_unreceived_auto_handle_eod_min_hours' => '5',
            'dts_unreceived_auto_handle_warn_hours' => '5',
            'dts_unreceived_auto_handle_scope' => 'all',
        ]);

        // Forwarded at 09:00 -> eligible for 17:00 cutoff (8h >= 5h min wait)
        $morningTx = $this->createUnreceivedForwardedTransaction(Carbon::parse('2026-12-15 09:00:00'));
        // Forwarded at 14:00 -> only 3h before 17:00 (< 5h min wait), so rolls to next day 17:00
        $afternoonTx = $this->createUnreceivedForwardedTransaction(Carbon::parse('2026-12-15 14:00:00'));

        // At 12:30 (4.5h before 17:00 cutoff -> inside 5h warning window): morningTx should warn once, not revert
        $warnRes = DtsCancellationService::processStaleUnreceivedTransactions(Carbon::parse('2026-12-15 12:30:00'));
        $this->assertNotContains($morningTx['transaction_id'], $warnRes['transaction_ids']);
        $this->assertNotContains($afternoonTx['transaction_id'], $warnRes['transaction_ids']);
        $this->assertContains($morningTx['transaction_id'], $warnRes['warned_ids']);
        $this->assertNotContains($afternoonTx['transaction_id'], $warnRes['warned_ids']);

        // Second check at 12:45 should NOT duplicate the warning
        $warnRes2 = DtsCancellationService::processStaleUnreceivedTransactions(Carbon::parse('2026-12-15 12:45:00'));
        $this->assertNotContains($morningTx['transaction_id'], $warnRes2['warned_ids']);

        // At 17:05 (past cutoff): morningTx reverts, afternoonTx stays untouched until next day
        $cutoffRes = DtsCancellationService::processStaleUnreceivedTransactions(Carbon::parse('2026-12-15 17:05:00'));
        $this->assertContains($morningTx['transaction_id'], $cutoffRes['transaction_ids']);
        $this->assertNotContains($afternoonTx['transaction_id'], $cutoffRes['transaction_ids']);
    }

    public function test_hours_duration_mode_triggers_after_configured_hours(): void
    {
        $this->setAutoHandleSettings([
            'dts_unreceived_auto_handle_enabled' => 'true',
            'dts_unreceived_auto_handle_action' => 'revert',
            'dts_unreceived_auto_handle_trigger_mode' => 'duration',
            'dts_unreceived_auto_handle_days' => '5',
            'dts_unreceived_auto_handle_unit' => 'hours',
            'dts_unreceived_auto_handle_day_mode' => 'calendar',
            'dts_unreceived_auto_handle_warn_hours' => '0',
            'dts_unreceived_auto_handle_scope' => 'all',
        ]);

        $now = Carbon::parse('2026-12-15 15:00:00');
        $stale6h = $this->createUnreceivedForwardedTransaction($now->copy()->subHours(6));
        $fresh3h = $this->createUnreceivedForwardedTransaction($now->copy()->subHours(3));

        $res = DtsCancellationService::processStaleUnreceivedTransactions($now);

        $this->assertContains($stale6h['transaction_id'], $res['transaction_ids']);
        $this->assertNotContains($fresh3h['transaction_id'], $res['transaction_ids']);
    }

    public function test_artisan_command_runs_successfully(): void
    {
        $this->setAutoHandleSettings(['dts_unreceived_auto_handle_enabled' => 'false']);

        $this->artisan('dts:handle-unreceived-transactions')
            ->assertExitCode(0);
    }
}
