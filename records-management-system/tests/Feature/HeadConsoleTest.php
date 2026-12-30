<?php

namespace Tests\Feature;

use App\Models\AccountDetail;
use App\Models\User;
use App\Services\HeadConsoleService;
use App\Services\OfficeTaskService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class HeadConsoleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
        ]);
        DB::purge('sqlite');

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
            $table->dateTime('last_online_time')->nullable();
        });

        (require database_path('migrations/2026_12_29_000002_create_edit_access_requests_table.php'))->up();
        (require database_path('migrations/2026_12_29_000003_create_office_tasks_table.php'))->up();

        $staffPermId = DB::table('sys_condition_details')->insertGetId(['is_sadm' => false, 'is_admin' => false]);
        $adminPermId = DB::table('sys_condition_details')->insertGetId(['is_sadm' => false, 'is_admin' => true]);
        DB::table('sys_condition_key')->insert([
            ['id' => 1, 'key_name' => 'Staff', 'modifier_key' => $staffPermId, 'is_active' => true],
            ['id' => 2, 'key_name' => 'Admin', 'modifier_key' => $adminPermId, 'is_active' => true],
        ]);

        DB::table('sys_office')->insert([
            ['id' => 1, 'office_name' => 'College of Computer Studies', 'office_code' => 'CCS', 'is_active' => true],
            ['id' => 2, 'office_name' => 'Registrar Office', 'office_code' => 'REG', 'is_active' => true],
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

    public function test_head_console_access_and_office_scoping(): void
    {
        $staff = $this->createUser(1, 'ccs_staff', 1, 1, 'Clerk', false);
        $head = $this->createUser(2, 'ccs_head', 1, 1, 'Dean', true);
        $admin = $this->createUser(3, 'sys_admin', 2, null, 'Administrator', false);

        $this->assertFalse(HeadConsoleService::canAccess($staff));
        $this->assertTrue(HeadConsoleService::canAccess($head));
        $this->assertTrue(HeadConsoleService::canAccess($admin));

        // Office Head is strictly locked to own office even if requesting another office ID
        $resolvedForHead = HeadConsoleService::resolveTargetOffice($head, 2);
        $this->assertEquals(1, $resolvedForHead->id);

        // Admin can switch to any office
        $resolvedForAdmin = HeadConsoleService::resolveTargetOffice($admin, 2);
        $this->assertEquals(2, $resolvedForAdmin->id);
    }

    public function test_office_task_assignment_and_staff_completion(): void
    {
        $ccsHead = $this->createUser(10, 'ccs_head', 1, 1, 'Dean', true);
        $ccsStaff = $this->createUser(11, 'ccs_staff', 1, 1, 'Clerk', false);
        $regStaff = $this->createUser(12, 'reg_staff', 1, 2, 'Clerk', false);

        // Cannot assign task to staff in another office
        $crossOffice = OfficeTaskService::createTask($ccsHead, 1, [
            'title'       => 'Cross-office test',
            'assigned_to' => $regStaff->id,
        ]);
        $this->assertFalse($crossOffice['ok']);

        // Valid assignment within own office
        $created = OfficeTaskService::createTask($ccsHead, 1, [
            'title'         => 'Prepare NAP Form 1',
            'assigned_to'   => $ccsStaff->id,
            'priority'      => 'high',
            'subsystem_ref' => 'rdp',
        ]);
        $this->assertTrue($created['ok']);

        // Staff in another office cannot update the task
        $unauth = OfficeTaskService::updateStatus($created['task_id'], $regStaff, 'done');
        $this->assertFalse($unauth['ok']);

        // Assigned staff marks In Progress -> Done
        $inProg = OfficeTaskService::updateStatus($created['task_id'], $ccsStaff, 'in_progress', 'Working on it');
        $this->assertTrue($inProg['ok']);

        $done = OfficeTaskService::updateStatus($created['task_id'], $ccsStaff, 'done', 'Finished');
        $this->assertTrue($done['ok']);

        // Staff Roster reflects office members only
        $roster = HeadConsoleService::getOfficeStaffRoster(1);
        $this->assertCount(2, $roster);
    }
}
