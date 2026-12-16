<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Volt\Volt;
use Tests\TestCase;

class RdpHyperModeTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::find(1);
        if ($admin) {
            Auth::login($admin);
        }
    }

    public function test_hyper_mode_activation_box_lifecycle_and_state_isolation(): void
    {
        $component = Volt::test('pages.rdp.add-records.inventory-and-appraisal')
            ->assertSet('isHyperMode', false)
            ->set('selectedSeriesTitle', 'HYPER SERIES A')
            ->set('description', 'Box 1 Single Desc')
            ->call('switchToHyperMode')
            ->assertSet('isHyperMode', true)
            ->assertSet('activeHyperBoxIndex', 0);

        $this->assertCount(2, $component->get('hyperBoxes'));

        // Switch to Box #2 and configure as Multi Mode with a different series
        $component
            ->call('selectHyperBox', 1)
            ->assertSet('activeHyperBoxIndex', 1)
            ->assertSet('selectedSeriesTitle', null)
            ->call('setActiveHyperBoxTool', 'multi')
            ->set('selectedSeriesTitle', 'HYPER SERIES B')
            ->set('batchItems.0.description', 'Multi Item 1')
            ->set('batchItems.1.description', 'Multi Item 2');

        // Add Box #3 directly as Batch Mode
        $component
            ->call('addHyperBox', 'batch')
            ->assertSet('activeHyperBoxIndex', 2)
            ->assertSet('entryMode', 'batch')
            ->set('selectedSeriesTitle', 'HYPER SERIES C')
            ->set('batch_start_year', '2024')
            ->set('batch_end_year', '2025');

        $this->assertCount(3, $component->get('hyperBoxes'));
        $this->assertCount(2, $component->get('batch_sub_periods'));

        // Switch back to Box #1 and verify zero state bleed-over
        $component
            ->call('selectHyperBox', 0)
            ->assertSet('entryMode', 'single')
            ->assertSet('selectedSeriesTitle', 'HYPER SERIES A')
            ->assertSet('description', 'Box 1 Single Desc');

        // Switch to Box #2 and verify Multi Mode items are intact
        $component
            ->call('selectHyperBox', 1)
            ->assertSet('entryMode', 'multi')
            ->assertSet('selectedSeriesTitle', 'HYPER SERIES B');
        $this->assertSame('Multi Item 1', $component->get('batchItems.0.description'));
        $this->assertSame('Multi Item 2', $component->get('batchItems.1.description'));

        // Clone Box #1
        $component->call('cloneHyperBox', 0);
        $this->assertCount(4, $component->get('hyperBoxes'));
        $this->assertSame('HYPER SERIES A', $component->get('selectedSeriesTitle'));
        $this->assertSame('Box 1 Single Desc (COPY)', $component->get('description'));

        // Remove cloned box and exit Hyper Mode
        $component->call('removeHyperBox', 3);
        $this->assertCount(3, $component->get('hyperBoxes'));

        $component
            ->call('exitHyperMode')
            ->assertSet('isHyperMode', false)
            ->assertSet('hyperBoxes', []);
    }

    public function test_hyper_mode_validation_focuses_failing_box_and_prevents_partial_inserts(): void
    {
        $initialCount = DB::table('rdp_record')->count();

        $component = Volt::test('pages.rdp.add-records.inventory-and-appraisal')
            ->call('switchToHyperMode')
            // Box #1 is valid
            ->set('selectedSeriesTitle', 'VALID HYPER SERIES 1')
            ->set('description', 'Valid single record')
            ->set('date_covered', '2025-01-15')
            ->set('volume_amount', '2')
            ->set('volume_unit', 'Folder')
            ->set('volume', '2 Folder')
            ->set('records_location', 'Cabinet A')
            // Box #2 is left intentionally incomplete (no series selected)
            ->call('openVerificationModal')
            ->assertSet('showVerificationModal', false)
            ->assertSet('activeHyperBoxIndex', 1);

        $this->assertStringContainsString('Box #2', (string) $component->get('errorMessage'));
        $this->assertSame($initialCount, DB::table('rdp_record')->count());
    }

    public function test_hyper_mode_bulk_creates_records_across_single_multi_and_batch_boxes(): void
    {
        $initialCount = DB::table('rdp_record')->count();

        $component = Volt::test('pages.rdp.add-records.inventory-and-appraisal')
            ->call('switchToHyperMode')
            // Box #1: Single Mode (1 record)
            ->set('selectedSeriesTitle', 'HYPER BULK SINGLE SERIES')
            ->set('description', 'Hyper Single Record')
            ->set('date_covered', '2025-02-10')
            ->set('volume_amount', '1')
            ->set('volume_unit', 'Folder')
            ->set('volume', '1 Folder')
            ->set('records_location', 'Shelf 1')
            // Box #2: Multi Mode (2 records)
            ->call('selectHyperBox', 1)
            ->call('setActiveHyperBoxTool', 'multi')
            ->set('selectedSeriesTitle', 'HYPER BULK MULTI SERIES')
            ->set('batchItems.0.description', 'Hyper Multi Record 1')
            ->set('batchItems.0.date_covered', '2025-03-01')
            ->set('batchItems.0.volume', '1 Box')
            ->set('batchItems.0.records_location', 'Shelf 2')
            ->set('batchItems.1.description', 'Hyper Multi Record 2')
            ->set('batchItems.1.date_covered', '2025-03-02')
            ->set('batchItems.1.volume', '2 Box')
            ->set('batchItems.1.records_location', 'Shelf 2')
            // Box #3: Batch Mode (2 sub-periods: 2024 & 2025 -> 1 batch record)
            ->call('addHyperBox', 'batch')
            ->set('selectedSeriesTitle', 'HYPER BULK BATCH SERIES')
            ->set('description', 'Hyper Batch Record')
            ->set('batch_start_year', '2024')
            ->set('batch_end_year', '2025')
            ->set('batch_sub_periods.0.volume', '10')
            ->set('batch_sub_periods.1.volume', '15')
            ->set('records_location', 'Shelf 3')
            // Verify modal opens with Hyper summary
            ->call('openVerificationModal')
            ->assertSet('showVerificationModal', true)
            ->assertSee('Hyper Mode Bulk Summary')
            // Confirm creation
            ->call('confirmCreateRecord')
            ->assertSet('isHyperMode', false)
            ->assertSet('showVerificationModal', false);

        $this->assertStringContainsString('Hyper Mode bulk creation succeeded!', (string) $component->get('successMessage'));
        $this->assertGreaterThanOrEqual($initialCount + 4, DB::table('rdp_record')->count());
    }

    public function test_hyper_mode_save_draft_persists_drafts_for_all_boxes(): void
    {
        $initialDraftCount = DB::table('rdp_record')->where('is_draft', true)->count();

        $component = Volt::test('pages.rdp.add-records.inventory-and-appraisal')
            ->call('switchToHyperMode')
            // Box #1
            ->set('selectedSeriesTitle', 'HYPER DRAFT SERIES 1')
            ->set('description', 'Hyper Draft 1')
            ->set('date_covered', '2025-04-01')
            ->set('volume', '1 Folder')
            ->set('records_location', 'Drawer 1')
            // Box #2
            ->call('selectHyperBox', 1)
            ->set('selectedSeriesTitle', 'HYPER DRAFT SERIES 2')
            ->set('description', 'Hyper Draft 2')
            ->set('date_covered', '2025-04-02')
            ->set('volume', '2 Folder')
            ->set('records_location', 'Drawer 2')
            ->call('confirmSaveDraft')
            ->assertSet('isHyperMode', false);

        $this->assertStringContainsString('Hyper Mode drafts saved!', (string) $component->get('successMessage'));
        $this->assertSame($initialDraftCount + 2, DB::table('rdp_record')->where('is_draft', true)->count());
    }
}
