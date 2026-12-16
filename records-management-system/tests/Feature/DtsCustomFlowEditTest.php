<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Volt\Volt;
use Tests\TestCase;

class DtsCustomFlowEditTest extends TestCase
{
    use DatabaseTransactions;

    private User $creator;
    private User $otherUser;
    private string $officeACode;
    private string $officeBCode;

    protected function setUp(): void
    {
        parent::setUp();

        $officeTable = Schema::hasTable('sys_office') ? 'sys_office' : 'office';
        $detailsTable = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
        $condDetailsTable = Schema::hasTable('sys_condition_details') ? 'sys_condition_details' : 'condition_details';

        $offices = DB::table($officeTable)
            ->where('is_active', true)
            ->whereNotIn('office_code', ['ORIGIN', '[H]', '[HUB]'])
            ->limit(2)
            ->get();

        $officeAId = (int) $offices[0]->id;
        $this->officeACode = (string) $offices[0]->office_code;
        $this->officeBCode = (string) $offices[1]->office_code;

        DB::table($condDetailsTable)->updateOrInsert(
            ['key_id' => 2],
            [
                'is_sadm' => false,
                'can_access_dts' => true,
                'can_dts_use_internal' => true,
                'can_dts_use_external' => true,
                'can_dts_use_application' => true,
                'can_dts_use_issuance' => true,
                'can_dts_create_own_flow' => true,
            ]
        );

        $this->creator = User::firstOrCreate(
            ['username' => 'cf_flow_creator'],
            ['password' => bcrypt('password'), 'account_role' => 2, 'is_active' => true]
        );
        DB::table($detailsTable)->updateOrInsert(
            ['account_id' => $this->creator->id],
            ['office_id' => $officeAId, 'first_name' => 'Flow', 'last_name' => 'Creator', 'email' => 'flow_creator@example.com']
        );

        $this->otherUser = User::firstOrCreate(
            ['username' => 'cf_flow_other'],
            ['password' => bcrypt('password'), 'account_role' => 2, 'is_active' => true]
        );
        DB::table($detailsTable)->updateOrInsert(
            ['account_id' => $this->otherUser->id],
            ['office_id' => $officeAId, 'first_name' => 'Flow', 'last_name' => 'Other', 'email' => 'flow_other@example.com']
        );

        $this->creator = $this->creator->fresh(['details', 'permissions']);
        $this->otherUser = $this->otherUser->fresh(['details', 'permissions']);
    }

    public function test_creator_can_list_edit_and_delete_custom_flow_in_modal(): void
    {
        $this->actingAs($this->creator);

        // 1. Create a custom flow via the modal on Internal
        $component = Volt::test('pages.dts.create.internal')
            ->call('openCustomFlowCreator')
            ->assertSet('showCustomFlowModal', true)
            ->assertSee('My Custom Flows')
            ->set('customFlowDocType', 'My Original Flow')
            ->set('customFlowSequence', ['ORIGIN', $this->officeACode])
            ->call('saveCustomFlow')
            ->assertHasNoErrors()
            ->assertSet('showCustomFlowModal', false);

        $createdFlow = DB::table('dts_transaction_flow')
            ->where('flow_name', 'My Original Flow')
            ->where('added_by', $this->creator->id)
            ->first();

        $this->assertNotNull($createdFlow);

        // 2. Re-open modal, confirm it appears in userCustomFlows, edit it, and update
        $component
            ->call('openCustomFlowCreator')
            ->assertSee('My Original Flow')
            ->call('editCustomFlow', (int) $createdFlow->id)
            ->assertSet('editingCustomFlowId', (int) $createdFlow->id)
            ->assertSet('customFlowDocType', 'My Original Flow')
            ->assertSet('customFlowSequence', ['ORIGIN', $this->officeACode])
            ->set('customFlowDocType', 'My Updated Flow')
            ->set('customFlowSequence', ['ORIGIN', $this->officeACode, $this->officeBCode])
            ->call('saveCustomFlow')
            ->assertHasNoErrors()
            ->assertSet('editingCustomFlowId', null)
            ->assertSet('showCustomFlowModal', false);

        $updatedFlow = DB::table('dts_transaction_flow')->where('id', $createdFlow->id)->first();
        $this->assertSame('My Updated Flow', $updatedFlow->flow_name);

        $updatedSteps = DB::table('dts_sequence_list')
            ->where('control_id', $createdFlow->id)
            ->orderBy('sequence_ranking')
            ->pluck('office_code')
            ->toArray();
        $this->assertSame(['ORIGIN', $this->officeACode, $this->officeBCode], $updatedSteps);

        // 3. Another user cannot edit or delete creator's flow
        $this->actingAs($this->otherUser);
        Volt::test('pages.dts.create.internal')
            ->call('openCustomFlowCreator')
            ->call('editCustomFlow', (int) $createdFlow->id)
            ->assertSet('editingCustomFlowId', null)
            ->call('deleteCustomFlow', (int) $createdFlow->id);

        $this->assertTrue((bool) DB::table('dts_transaction_flow')->where('id', $createdFlow->id)->value('is_active'));

        // 4. Creator can delete their own flow
        $this->actingAs($this->creator);
        Volt::test('pages.dts.create.internal')
            ->call('openCustomFlowCreator')
            ->call('deleteCustomFlow', (int) $createdFlow->id);

        $this->assertFalse((bool) DB::table('dts_transaction_flow')->where('id', $createdFlow->id)->value('is_active'));
    }
}
