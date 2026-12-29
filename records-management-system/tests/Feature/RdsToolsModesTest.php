<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Volt\Volt;
use Tests\TestCase;

class RdsToolsModesTest extends TestCase
{
    private const VERIFIED_PARENT = 'TEST RDS TOOLS VERIFIED PARENT';
    private int $retentionId = 0;
    private int $verifiedParentId = 0;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::find(1);
        if ($admin) {
            Auth::login($admin);
        }

        $this->cleanup();

        $this->retentionId = DB::table('rdp_retention_period')->insertGetId([
            'active_period'  => '3 Years',
            'storage_period' => '2 Years',
            'total_period'   => '5 Years',
            'created_at'     => now(),
            'updated_at'     => now(),
        ]);

        $this->verifiedParentId = DB::table('rdp_record_series')->insertGetId([
            'series_title'                  => self::VERIFIED_PARENT,
            'retention_period'              => $this->retentionId,
            'is_retention_period_permanent' => false,
            'is_verified'                   => true,
            'is_active'                     => true,
            'created_at'                    => now(),
            'updated_at'                    => now(),
        ]);
    }

    protected function tearDown(): void
    {
        $this->cleanup();
        parent::tearDown();
    }

    private function cleanup(): void
    {
        $ids = DB::table('rdp_record_series')
            ->where('series_title', 'like', 'TEST RDS TOOLS%')
            ->pluck('id');

        if ($ids->isNotEmpty()) {
            $retIds = DB::table('rdp_record_series')
                ->whereIn('id', $ids)
                ->whereNotNull('retention_period')
                ->pluck('retention_period');

            // Delete children before parents
            DB::table('rdp_record_series')->whereIn('id', $ids)->whereNotNull('parent_id')->delete();
            DB::table('rdp_record_series')->whereIn('id', $ids)->delete();

            if ($retIds->isNotEmpty()) {
                DB::table('rdp_retention_period')->whereIn('id', $retIds)->delete();
            }
        }

        if ($this->retentionId > 0) {
            DB::table('rdp_retention_period')->where('id', $this->retentionId)->delete();
        }
    }

    public function test_batch_mode_creates_multiple_series_with_shared_retention_and_review_modal(): void
    {
        Volt::test('pages.rdp.add-records.records-and-disposition-schedule')
            ->call('setActiveHyperBoxTool', 'batch')
            ->assertSet('entryMode', 'batch')
            ->set('batchBulkPasteText', "TEST RDS TOOLS BATCH A\nTEST RDS TOOLS BATCH B\nTEST RDS TOOLS BATCH C")
            ->call('applyBatchBulkPaste')
            ->set('active_period', '2 Years')
            ->set('storage_period', '3 Years')
            ->set('remarks', 'Dispose after audit.')
            ->set('is_superseding', true)
            ->call('openVerificationModal')
            ->assertSet('errorMessage', '')
            ->assertSet('showVerificationModal', true)
            ->assertCount('verificationPreviewEntries', 3)
            ->call('submitToNapForm2')
            ->assertSet('errorMessage', '')
            ->assertSet('showVerificationModal', false)
            ->assertSet('successMessage', fn ($msg) => str_contains($msg, '3 Record Series schedules'));

        foreach (['TEST RDS TOOLS BATCH A', 'TEST RDS TOOLS BATCH B', 'TEST RDS TOOLS BATCH C'] as $title) {
            $row = DB::table('rdp_record_series')->where('series_title', $title)->first();
            $this->assertNotNull($row, "Expected {$title} to be created.");
            $this->assertFalse((bool) $row->is_verified);
            $this->assertTrue((bool) $row->is_superseding);

            $ret = DB::table('rdp_retention_period')->where('id', $row->retention_period)->first();
            $this->assertSame('2 Years', $ret->active_period);
            $this->assertSame('3 Years', $ret->storage_period);
            $this->assertSame('5 Years', $ret->total_period);
        }
    }

    public function test_multi_mode_creates_sibling_subsections_under_verified_parent(): void
    {
        Volt::test('pages.rdp.add-records.records-and-disposition-schedule')
            ->call('setActiveHyperBoxTool', 'multi')
            ->assertSet('entryMode', 'multi')
            ->set('series_title', self::VERIFIED_PARENT)
            ->set('multiSubsections.0.title', 'TEST RDS TOOLS MULTI SUB 1')
            ->set('multiSubsections.0.active_period', '1 Year')
            ->set('multiSubsections.0.storage_period', '2 Years')
            ->set('multiSubsections.0.remarks', 'Temporary copy')
            ->set('multiSubsections.1.title', 'TEST RDS TOOLS MULTI SUB 2')
            ->set('multiSubsections.1.is_permanent', true)
            ->call('toggleMultiPermanent', 1)
            ->set('multiSubsections.1.remarks', 'Keep permanently')
            ->call('openVerificationModal')
            ->assertSet('errorMessage', '')
            ->assertSet('showVerificationModal', true)
            ->assertCount('verificationPreviewEntries', 2)
            ->call('submitToNapForm2')
            ->assertSet('errorMessage', '')
            ->assertSet('successMessage', fn ($msg) => str_contains($msg, '2 Record Series schedules'));

        // Parent remains verified
        $parent = DB::table('rdp_record_series')->where('id', $this->verifiedParentId)->first();
        $this->assertTrue((bool) $parent->is_verified);

        $sub1 = DB::table('rdp_record_series')
            ->where('parent_id', $this->verifiedParentId)
            ->where('series_title', 'TEST RDS TOOLS MULTI SUB 1')
            ->first();
        $this->assertNotNull($sub1);
        $this->assertFalse((bool) $sub1->is_verified);
        $this->assertFalse((bool) $sub1->is_retention_period_permanent);

        $sub2 = DB::table('rdp_record_series')
            ->where('parent_id', $this->verifiedParentId)
            ->where('series_title', 'TEST RDS TOOLS MULTI SUB 2')
            ->first();
        $this->assertNotNull($sub2);
        $this->assertFalse((bool) $sub2->is_verified);
        $this->assertTrue((bool) $sub2->is_retention_period_permanent);
    }

    public function test_hyper_mode_combines_single_batch_and_multi_boxes_atomically(): void
    {
        Volt::test('pages.rdp.add-records.records-and-disposition-schedule')
            // Fill Box #1 (Single Mode)
            ->set('series_title', 'TEST RDS TOOLS HYPER SINGLE')
            ->set('active_period', '1 Year')
            ->set('storage_period', '1 Year')
            // Switch to Hyper Mode (Box #1 captured, Box #2 seeded)
            ->call('switchToHyperMode')
            ->assertSet('isHyperMode', true)
            ->assertCount('hyperBoxes', 2)
            // Switch to Box #2 and make it Batch Mode
            ->call('selectHyperBox', 1)
            ->call('setActiveHyperBoxTool', 'batch')
            ->set('batchSeriesTitles.0', 'TEST RDS TOOLS HYPER BATCH 1')
            ->set('batchSeriesTitles.1', 'TEST RDS TOOLS HYPER BATCH 2')
            ->set('is_permanent', true)
            // Add Box #3 as Multi Mode
            ->call('addHyperBox', 'multi')
            ->assertCount('hyperBoxes', 3)
            ->set('series_title', self::VERIFIED_PARENT)
            ->set('multiSubsections.0.title', 'TEST RDS TOOLS HYPER MULTI 1')
            ->set('multiSubsections.0.active_period', '6 Months')
            ->set('multiSubsections.1.title', '')
            // Switch back to Box #1 to verify snapshot/hydration integrity
            ->call('selectHyperBox', 0)
            ->assertSet('series_title', 'TEST RDS TOOLS HYPER SINGLE')
            // Open Review Modal & Submit all 4 queued series
            ->call('openVerificationModal')
            ->assertSet('errorMessage', '')
            ->assertSet('showVerificationModal', true)
            ->assertCount('verificationPreviewEntries', 4)
            ->call('submitToNapForm2')
            ->assertSet('errorMessage', '')
            ->assertSet('isHyperMode', false)
            ->assertSet('successMessage', fn ($msg) => str_contains($msg, '4 Record Series schedules'));

        $this->assertNotNull(DB::table('rdp_record_series')->where('series_title', 'TEST RDS TOOLS HYPER SINGLE')->first());
        $this->assertNotNull(DB::table('rdp_record_series')->where('series_title', 'TEST RDS TOOLS HYPER BATCH 1')->first());
        $this->assertNotNull(DB::table('rdp_record_series')->where('series_title', 'TEST RDS TOOLS HYPER BATCH 2')->first());
        $this->assertNotNull(
            DB::table('rdp_record_series')
                ->where('parent_id', $this->verifiedParentId)
                ->where('series_title', 'TEST RDS TOOLS HYPER MULTI 1')
                ->first()
        );
    }

    public function test_bulk_mode_blocks_verified_series_without_partial_writes(): void
    {
        Volt::test('pages.rdp.add-records.records-and-disposition-schedule')
            ->call('setActiveHyperBoxTool', 'batch')
            ->set('batchSeriesTitles.0', 'TEST RDS TOOLS SHOULD NOT SAVE')
            ->set('batchSeriesTitles.1', self::VERIFIED_PARENT)
            ->set('active_period', '2 Years')
            ->call('openVerificationModal')
            ->assertSet('showVerificationModal', false)
            ->assertSet('errorMessage', fn ($msg) => str_contains($msg, 'already an officially verified record series'));

        $this->assertNull(
            DB::table('rdp_record_series')->where('series_title', 'TEST RDS TOOLS SHOULD NOT SAVE')->first()
        );
    }

    public function test_batch_mode_can_save_drafts_without_retention_period(): void
    {
        Volt::test('pages.rdp.add-records.records-and-disposition-schedule')
            ->call('setActiveHyperBoxTool', 'batch')
            ->set('batchSeriesTitles.0', 'TEST RDS TOOLS DRAFT 1')
            ->set('batchSeriesTitles.1', 'TEST RDS TOOLS DRAFT 2')
            ->call('saveDraft')
            ->assertSet('errorMessage', '')
            ->assertSet('successMessage', fn ($msg) => str_contains($msg, '2 Record Series schedules saved as draft'));

        $this->assertNotNull(DB::table('rdp_record_series')->where('series_title', 'TEST RDS TOOLS DRAFT 1')->first());
        $this->assertNotNull(DB::table('rdp_record_series')->where('series_title', 'TEST RDS TOOLS DRAFT 2')->first());
    }
}
