<?php

namespace Tests\Feature;

use App\Models\AccountDetail;
use App\Models\User;
use App\Services\EditAccessRequestService;
use App\Services\OfficeHeadService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OfficeHeadEditAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Use an isolated in-memory SQLite database so tests run reliably even without external DB service
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

        Schema::create('sys_system_settings', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->text('value')->nullable();
            $table->timestamps();
        });

        Schema::create('sys_condition_details', function (Blueprint $table) {
            $table->increments('key_id');
            $table->boolean('is_sadm')->default(false);
            $table->boolean('is_admin')->default(false);
        });

        Schema::create('sys_condition_key', function (Blueprint $table) {
            $table->increments('id');
            $table->string('key_name');
            $table->unsignedInteger('modifier_key');
            $table->boolean('is_active')->default(true);
        });

        Schema::create('sys_office', function (Blueprint $table) {
            $table->increments('id');
            $table->string('office_name');
            $table->string('office_code', 50);
            $table->boolean('is_active')->default(true);
            $table->string('cluster')->nullable();
        });

        Schema::create('sys_account', function (Blueprint $table) {
            $table->increments('id');
            $table->string('username')->unique();
            $table->string('password');
            $table->unsignedInteger('account_status')->default(1);
            $table->unsignedInteger('account_role')->nullable();
            $table->boolean('account_active')->default(true);
            $table->dateTime('date_created')->nullable();
            $table->dateTime('date_updated')->nullable();
        });

        Schema::create('sys_account_details', function (Blueprint $table) {
            $table->unsignedInteger('account_id')->primary();
            $table->string('first_name');
            $table->string('last_name');
            $table->unsignedInteger('office_id')->nullable();
            $table->string('position', 150)->nullable();
            $table->boolean('is_office_head')->default(false);
            $table->string('email')->unique();
            $table->boolean('is_currently_online')->default(false);
        });

        // Run our new edit access requests migration directly
        $migration = require database_path('migrations/2026_12_29_000002_create_edit_access_requests_table.php');
        $migration->up();

        // Seed roles
        $normalPermId = DB::table('sys_condition_details')->insertGetId(['is_sadm' => false, 'is_admin' => false]);
        $adminPermId = DB::table('sys_condition_details')->insertGetId(['is_sadm' => false, 'is_admin' => true]);
        DB::table('sys_condition_key')->insert([
            ['id' => 1, 'key_name' => 'Staff', 'modifier_key' => $normalPermId, 'is_active' => true],
            ['id' => 2, 'key_name' => 'Admin', 'modifier_key' => $adminPermId, 'is_active' => true],
        ]);

        // Seed offices
        DB::table('sys_office')->insert([
            ['id' => 1, 'office_name' => 'College of Computer Studies', 'office_code' => 'CCS', 'is_active' => true],
            ['id' => 2, 'office_name' => 'Registrar Office', 'office_code' => 'REG', 'is_active' => true],
            ['id' => 3, 'office_name' => 'Origin Placeholder', 'office_code' => 'ORIGIN', 'is_active' => true],
        ]);
    }

    private function createUser(int $id, string $username, int $roleId, ?int $officeId, ?string $position = null, bool $isHead = false): User
    {
        DB::table('sys_account')->insert([
            'id'             => $id,
            'username'       => $username,
            'password'       => bcrypt('secret'),
            'account_role'   => $roleId,
            'account_active' => true,
        ]);

        AccountDetail::create([
            'account_id'     => $id,
            'first_name'     => ucfirst($username),
            'last_name'      => 'User',
            'office_id'      => $officeId,
            'position'       => $position,
            'is_office_head' => $isHead,
            'email'          => "{$username}@cspc.edu.ph",
        ]);

        return User::with(['details', 'permissions'])->findOrFail($id);
    }

    public function test_office_head_detection_and_require_setting(): void
    {
        $this->assertFalse(OfficeHeadService::isOfficeHeadRequired());

        DB::table('sys_system_settings')->insert(['key' => 'require_office_head', 'value' => 'true']);
        $this->assertTrue(OfficeHeadService::isOfficeHeadRequired());

        // Initially both CCS and REG are headless (ORIGIN is excluded)
        $this->assertEquals(2, OfficeHeadService::getHeadlessOfficeCount());

        // Assign an Office Head to CCS
        $head = $this->createUser(10, 'dean_ccs', 1, 1, 'College Dean', true);
        $this->assertTrue($head->isOfficeHead());
        $this->assertEquals('College Dean', $head->positionTitle());
        $this->assertTrue(OfficeHeadService::officeHasHead(1));
        $this->assertFalse(OfficeHeadService::officeHasHead(2));
        $this->assertEquals(1, OfficeHeadService::getHeadlessOfficeCount());

        $summary = OfficeHeadService::getOfficeHeadSummaryMap();
        $this->assertEquals(1, $summary[1]['count']);
        $this->assertEquals('College Dean', $summary[1]['heads'][0]['position']);
    }

    public function test_rdp_and_dts_edit_access_request_approval_and_one_time_consumption(): void
    {
        $ccsHead = $this->createUser(10, 'ccs_head', 1, 1, 'Dean', true);
        $ccsStaff = $this->createUser(11, 'ccs_staff', 1, 1, 'Clerk', false);
        $regHead = $this->createUser(12, 'reg_head', 1, 2, 'Registrar', true);

        // 1. Staff in CCS submits RDP edit access request -> routed to CCS Office Head
        $res = EditAccessRequestService::submitRequest($ccsStaff, 'rdp', 'rdp_record', '42', 'NAP Form 1: Student Records', 'Typo in volume');
        $this->assertTrue($res['ok']);
        $this->assertFalse($res['routed_to_admin']);

        // Duplicate pending request is blocked
        $dup = EditAccessRequestService::submitRequest($ccsStaff, 'rdp', 'rdp_record', '42', 'NAP Form 1: Student Records', 'Another reason');
        $this->assertFalse($dup['ok']);

        // Office Head from another office (REG) CANNOT approve CCS request
        $wrongOffice = EditAccessRequestService::approveRequest($res['request_id'], $regHead, 'Trying cross-office');
        $this->assertFalse($wrongOffice['ok']);

        // CCS Office Head approves it
        $approved = EditAccessRequestService::approveRequest($res['request_id'], $ccsHead, 'Approved for correction');
        $this->assertTrue($approved['ok']);
        $this->assertTrue(EditAccessRequestService::hasApprovedEditAccess($ccsStaff->id, 'rdp', 'rdp_record', '42'));

        // Consuming one-time grant re-locks access
        EditAccessRequestService::consumeApprovedAccess($ccsStaff->id, 'rdp', 'rdp_record', '42');
        $this->assertFalse(EditAccessRequestService::hasApprovedEditAccess($ccsStaff->id, 'rdp', 'rdp_record', '42'));
    }

    public function test_headless_office_routes_to_admin_fallback(): void
    {
        $regStaff = $this->createUser(20, 'reg_staff', 1, 2, 'Records Clerk', false);
        $admin = $this->createUser(21, 'sys_admin', 2, null, 'System Administrator', false);

        // REG has no Office Head -> DTS edit request routes to Admin fallback
        $res = EditAccessRequestService::submitRequest($regStaff, 'dts', 'dts_internal', '999', 'DTS Internal: INT-2026-001', 'Fix subject typo');
        $this->assertTrue($res['ok']);
        $this->assertTrue($res['routed_to_admin']);

        // Admin can approve fallback request
        $approved = EditAccessRequestService::approveRequest($res['request_id'], $admin, 'Approved via fallback');
        $this->assertTrue($approved['ok']);
        $this->assertTrue(EditAccessRequestService::hasApprovedEditAccess($regStaff->id, 'dts', 'dts_internal', '999'));
    }
}
