<?php

namespace Tests\Feature;

use App\Models\role_permission;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DeveloperClearanceTest extends TestCase
{
    use DatabaseTransactions;

    private function createDeveloperUser(): User
    {
        $roleTable = Schema::hasTable('sys_condition_key') ? 'sys_condition_key' : 'condition_key';
        $roleDetails = Schema::hasTable('sys_condition_details') ? 'sys_condition_details' : 'condition_details';
        $tAccount = Schema::hasTable('sys_account') ? 'sys_account' : 'account';
        $tAccountDetails = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
        $tOffice = Schema::hasTable('sys_office') ? 'sys_office' : 'office';

        $roleId = (int) (DB::table($roleTable)->max('id') ?: 400) + 1;

        DB::table($roleDetails)->insert([
            'key_id' => $roleId,
            'is_sadm' => false,
            'is_admin' => false,
            'is_developer' => true,
            'can_access_subsystems' => false,
            'can_access_activity_logs' => false,
            'can_access_settings' => false,
            'can_access_recycle_bin' => false,
        ]);

        DB::table($roleTable)->insert([
            'id' => $roleId,
            'key_name' => 'Developer Test Role ' . $roleId,
            'key_description' => 'Developer clearance only',
            'modifier_key' => $roleId,
            'is_active' => true,
        ]);

        $officeId = DB::table($tOffice)->where('is_active', true)->value('id')
            ?: DB::table($tOffice)->insertGetId([
                'office_name' => 'Dev Office ' . $roleId,
                'office_code' => 'DEV_' . $roleId,
                'is_active' => true,
            ]);

        $userId = DB::table($tAccount)->insertGetId([
            'username' => 'dev_tester_' . $roleId,
            'password' => bcrypt('password'),
            'account_status' => 1,
            'account_role' => $roleId,
            'account_active' => true,
            'date_created' => now(),
            'date_updated' => now(),
        ]);

        DB::table($tAccountDetails)->insert([
            'account_id' => $userId,
            'first_name' => 'Dev',
            'last_name' => 'Tester',
            'office_id' => $officeId,
            'email' => 'dev_' . $roleId . '@cspc.edu.ph',
        ]);

        return User::findOrFail($userId);
    }

    public function test_role_permission_model_supports_is_developer(): void
    {
        $perm = new role_permission();
        $this->assertContains('is_developer', $perm->getFillable());
        $this->assertEquals('boolean', $perm->getCasts()['is_developer'] ?? null);
    }

    public function test_developer_can_access_developer_admin_routes_and_nav(): void
    {
        $dev = $this->createDeveloperUser();
        Auth::login($dev);

        $this->actingAs($dev)->get('/admin/console')->assertOk();
        $this->actingAs($dev)->get('/admin/subsystems/add')->assertOk();
        $this->actingAs($dev)->get('/admin/activity/logins')->assertOk();
        $this->actingAs($dev)->get('/admin/nas')->assertOk();
        $this->actingAs($dev)->get('/admin/server-settings/current-server')->assertOk();
        $this->actingAs($dev)->get('/admin/tickets')->assertOk();
    }

    public function test_developer_sidebar_shows_only_developer_sections(): void
    {
        $dev = $this->createDeveloperUser();
        Auth::login($dev);

        $response = $this->actingAs($dev)->get('/admin/console');
        $response->assertOk();
        $response->assertSee('Subsystems');
        $response->assertSee('Activity Logs');
        $response->assertSee('NAS Storage');
        $response->assertSee('Server Settings');
        $response->assertSee('Error Tickets');
        $response->assertDontSee('id="admin-accounts-id"', false);
        $response->assertDontSee('id="admin-settings-id"', false);
        $response->assertDontSee('id="admin-recycle-bin-id"', false);
        $response->assertSee('Security & Audit Logs', false);
        $response->assertDontSee('User Accounts');
        $response->assertDontSee('Roles & Clearances', false);
        $response->assertDontSee('Backup & Recovery', false);
        $response->assertDontSee('System Settings');
        $response->assertDontSee('Recycle Bin');
    }
}
