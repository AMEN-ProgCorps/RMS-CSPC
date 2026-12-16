<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DtsCfPresetService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Volt\Volt;
use Tests\TestCase;

class DtsCfPresetTest extends TestCase
{
    use DatabaseTransactions;

    private string $sysTable;
    private string $officeTable;
    private string $detailsTable;
    private string $condDetailsTable;

    private int $officeAId;
    private string $officeACode;
    private int $officeBId;
    private string $officeBCode;
    private string $officeCCode;

    private User $userA1;
    private User $userA2;
    private User $userB1;
    private User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sysTable = Schema::hasTable('sys_system_settings') ? 'sys_system_settings' : 'system_settings';
        $this->officeTable = Schema::hasTable('sys_office') ? 'sys_office' : 'office';
        $this->detailsTable = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
        $this->condDetailsTable = Schema::hasTable('sys_condition_details') ? 'sys_condition_details' : 'condition_details';

        // Ensure dts_cf_presets table exists for the test run
        if (! Schema::hasTable('dts_cf_presets')) {
            $migration = require database_path('migrations/2026_12_16_000001_create_dts_cf_presets_table.php');
            $migration->up();
        }

        // Ensure at least 3 active offices exist
        $activeOffices = DB::table($this->officeTable)
            ->where('is_active', true)
            ->whereNotIn('office_code', ['ORIGIN', '[H]', '[HUB]'])
            ->limit(3)
            ->get();

        if ($activeOffices->count() < 3) {
            foreach (['TST-OFF-A', 'TST-OFF-B', 'TST-OFF-C'] as $code) {
                DB::table($this->officeTable)->updateOrInsert(
                    ['office_code' => $code],
                    ['office_name' => 'Test Office ' . $code, 'is_active' => true]
                );
            }
            $activeOffices = DB::table($this->officeTable)
                ->where('is_active', true)
                ->whereNotIn('office_code', ['ORIGIN', '[H]', '[HUB]'])
                ->limit(3)
                ->get();
        }

        $this->officeAId = (int) $activeOffices[0]->id;
        $this->officeACode = (string) $activeOffices[0]->office_code;
        $this->officeBId = (int) $activeOffices[1]->id;
        $this->officeBCode = (string) $activeOffices[1]->office_code;
        $this->officeCCode = (string) $activeOffices[2]->office_code;

        // Role 1: Super Admin, Role 2: Regular DTS user
        DB::table($this->condDetailsTable)->updateOrInsert(
            ['key_id' => 1],
            [
                'is_sadm' => true,
                'can_access_dts' => true,
                'can_dts_use_internal' => true,
                'can_dts_use_external' => true,
                'can_dts_use_application' => true,
                'can_dts_use_issuance' => true,
            ]
        );

        DB::table($this->condDetailsTable)->updateOrInsert(
            ['key_id' => 2],
            [
                'is_sadm' => false,
                'can_access_dts' => true,
                'can_dts_use_internal' => true,
                'can_dts_use_external' => true,
                'can_dts_use_application' => true,
                'can_dts_use_issuance' => true,
            ]
        );

        $this->userA1 = $this->makeTestUser('cf_preset_a1', 2, $this->officeAId);
        $this->userA2 = $this->makeTestUser('cf_preset_a2', 2, $this->officeAId);
        $this->userB1 = $this->makeTestUser('cf_preset_b1', 2, $this->officeBId);
        $this->adminUser = $this->makeTestUser('cf_preset_sadm', 1, $this->officeBId);
    }

    private function makeTestUser(string $username, int $roleId, int $officeId): User
    {
        $user = User::firstOrCreate(
            ['username' => $username],
            [
                'password' => bcrypt('password'),
                'account_role' => $roleId,
                'is_active' => true,
            ]
        );

        DB::table($this->detailsTable)->updateOrInsert(
            ['account_id' => $user->id],
            [
                'office_id' => $officeId,
                'first_name' => $username,
                'last_name' => 'Tester',
                'email' => $username . '@example.com',
            ]
        );

        return $user->fresh(['details', 'permissions']);
    }

    private function getActiveOfficesArray(): array
    {
        return DB::table($this->officeTable)
            ->where('is_active', true)
            ->whereNotIn('office_code', ['ORIGIN', '[H]', '[HUB]'])
            ->get()
            ->map(fn ($o) => (array) $o)
            ->toArray();
    }

    public function test_service_sanitizes_office_codes_and_rejects_empty_sets(): void
    {
        $sanitized = DtsCfPresetService::sanitizeOfficeCodes([
            'ORIGIN',
            '[H]',
            '[HUB]',
            'ALL',
            $this->officeBCode,
            $this->officeBCode,
            $this->officeCCode,
            '  ',
        ]);

        $this->assertSame([$this->officeBCode, $this->officeCCode], $sanitized);

        $this->expectException(\InvalidArgumentException::class);
        DtsCfPresetService::savePreset($this->userA1, 'Invalid Preset', ['ORIGIN', 'ALL', '[HUB]'], 'office');
    }

    public function test_visibility_scoping_respects_admin_setting_and_office_boundaries(): void
    {
        // When scope selection is disabled, saving forces 'office'
        DB::table($this->sysTable)->updateOrInsert(
            ['key' => 'dts_allow_custom_flow_scope_selection'],
            ['value' => 'false', 'updated_at' => now()]
        );

        $officePreset = DtsCfPresetService::savePreset(
            $this->userA1,
            'Office A Shared Preset',
            [$this->officeBCode, $this->officeCCode],
            'user'
        );
        $this->assertSame('office', $officePreset['preset_for']);

        // When scope selection is enabled, 'user' stays private
        DB::table($this->sysTable)->updateOrInsert(
            ['key' => 'dts_allow_custom_flow_scope_selection'],
            ['value' => 'true', 'updated_at' => now()]
        );

        $privatePreset = DtsCfPresetService::savePreset(
            $this->userA1,
            'User A1 Private Preset',
            [$this->officeBCode],
            'user'
        );
        $this->assertSame('user', $privatePreset['preset_for']);

        $offices = $this->getActiveOfficesArray();

        // Creator sees both presets and can manage both
        $a1Presets = collect(DtsCfPresetService::getPresetsForUser($this->userA1, $offices));
        $this->assertTrue($a1Presets->contains('cluster_code', $officePreset['preset_code']));
        $this->assertTrue($a1Presets->contains('cluster_code', $privatePreset['preset_code']));
        $this->assertTrue($a1Presets->firstWhere('cluster_code', $officePreset['preset_code'])['can_manage']);

        // Same-office colleague sees office preset (not private), cannot manage it
        $a2Presets = collect(DtsCfPresetService::getPresetsForUser($this->userA2, $offices));
        $this->assertTrue($a2Presets->contains('cluster_code', $officePreset['preset_code']));
        $this->assertFalse($a2Presets->contains('cluster_code', $privatePreset['preset_code']));
        $this->assertFalse($a2Presets->firstWhere('cluster_code', $officePreset['preset_code'])['can_manage']);

        // Different office user sees neither
        $b1Presets = collect(DtsCfPresetService::getPresetsForUser($this->userB1, $offices));
        $this->assertFalse($b1Presets->contains('cluster_code', $officePreset['preset_code']));
        $this->assertFalse($b1Presets->contains('cluster_code', $privatePreset['preset_code']));
    }

    public function test_authorization_on_edit_and_delete(): void
    {
        DB::table($this->sysTable)->updateOrInsert(
            ['key' => 'dts_allow_custom_flow_scope_selection'],
            ['value' => 'false', 'updated_at' => now()]
        );

        $preset = DtsCfPresetService::savePreset(
            $this->userA1,
            'Initial Preset',
            [$this->officeBCode],
            'office'
        );

        // Colleague cannot edit
        try {
            DtsCfPresetService::savePreset($this->userA2, 'Hacked Name', [$this->officeCCode], 'office', $preset['id']);
            $this->fail('Expected permission exception when colleague edits preset.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('permission', strtolower($e->getMessage()));
        }

        // Colleague cannot delete
        try {
            DtsCfPresetService::deletePreset($this->userA2, $preset['id']);
            $this->fail('Expected permission exception when colleague deletes preset.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('permission', strtolower($e->getMessage()));
        }

        // Creator can edit
        $updated = DtsCfPresetService::savePreset(
            $this->userA1,
            'Renamed Preset',
            [$this->officeBCode, $this->officeCCode],
            'office',
            $preset['id']
        );
        $this->assertSame('Renamed Preset', $updated['preset_name']);
        $this->assertCount(2, $updated['office_codes']);

        // Super admin can delete
        $deletedCode = DtsCfPresetService::deletePreset($this->adminUser, $preset['id']);
        $this->assertSame($preset['preset_code'], $deletedCode);
        $this->assertFalse(
            DB::table('dts_cf_presets')->where('id', $preset['id'])->value('is_active') == true
        );
    }

    public function test_volt_create_pages_support_creating_and_applying_cf_presets(): void
    {
        $this->actingAs($this->userA1);

        DB::table($this->sysTable)->updateOrInsert(
            ['key' => 'dts_allow_custom_flow_scope_selection'],
            ['value' => 'true', 'updated_at' => now()]
        );

        // Create a preset on Internal page using prefill from selected offices
        $component = Volt::test('pages.dts.create.internal')
            ->set('cf_selected_offices', [$this->officeBCode])
            ->call('openCfPresetCreator', true)
            ->assertSet('showCfPresetModal', true)
            ->assertSet('cfPresetSelectedOffices', [$this->officeBCode])
            ->call('toggleCfPresetOffice', $this->officeCCode)
            ->set('cfPresetName', 'Cross-Page Test Preset')
            ->set('cfPresetFor', 'office')
            ->call('saveCfPreset')
            ->assertHasNoErrors()
            ->assertSet('showCfPresetModal', false)
            ->assertDispatched('cf-preset-saved');

        $selected = $component->get('cf_selected_offices');
        $this->assertContains($this->officeBCode, $selected);
        $this->assertContains($this->officeCCode, $selected);

        // Verify the same preset automatically loads on External, Application Letters, and Issuances
        foreach (['pages.dts.create.external', 'pages.dts.create.application-letters', 'pages.dts.create.issuances'] as $page) {
            $otherPage = Volt::test($page);
            $presets = collect($otherPage->get('cfPresets'));
            $this->assertTrue(
                $presets->contains('cluster_name', 'Cross-Page Test Preset'),
                "Expected preset to be available on {$page}"
            );
        }
    }
}
