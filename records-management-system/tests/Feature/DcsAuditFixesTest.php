<?php

namespace Tests\Feature;

use App\Helpers\OfficeIntakeHelper;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class DcsAuditFixesTest extends TestCase
{
    use DatabaseTransactions;

    private int $officeRoleId;

    private int $officeUserId;

    private int $adminRoleId;

    private int $adminUserId;

    private int $adminUser2Id;

    private int $vpaaOfficeId;

    private int $rfioOfficeId;

    protected function setUp(): void
    {
        try {
            parent::setUp();
            DB::connection()->getPdo();
        } catch (\Throwable $e) {
            $this->markTestSkipped('Database unavailable: '.$e->getMessage());
        }

        if (! Schema::hasTable('dcs_office_intake_drf') || ! Schema::hasTable('dcs_office_intake_dcn')) {
            $this->markTestSkipped('Office intake tables are not migrated.');
        }

        $this->withHeader(
            'User-Agent',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36'
        );
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);

        $this->ensureDcsActive();
        $this->rfioOfficeId = $this->ensureOffice('RFIO', 'Records and Freedom of Information Unit');
        $this->vpaaOfficeId = $this->ensureOffice('VPAA', 'Vice President for Academic Affairs');

        $details = Schema::hasTable('sys_condition_details') ? 'sys_condition_details' : 'condition_details';
        $keys = Schema::hasTable('sys_condition_key') ? 'sys_condition_key' : 'condition_key';
        $account = Schema::hasTable('sys_account') ? 'sys_account' : 'account';
        $accountDetails = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';

        $base = max(
            (int) (DB::table($details)->max('key_id') ?: 0),
            (int) (DB::table($keys)->max('id') ?: 0)
        ) + 1;

        $this->officeRoleId = $base;
        $this->insertRole($this->officeRoleId, 'DCS Audit Office '.$base, [
            'can_access_dcs' => true,
            'dcs_can_office_intake' => true,
        ]);

        $this->adminRoleId = $base + 1;
        $this->insertRole($this->adminRoleId, 'DCS Audit Admin '.$base, [
            'can_access_dcs' => true,
            'dcs_can_register' => true,
            'dcs_can_review_intake' => true,
        ]);

        $this->officeUserId = $this->createUser($account, $accountDetails, 'dcs_aud_off_'.$base, $this->officeRoleId, $this->vpaaOfficeId);
        $this->adminUserId = $this->createUser($account, $accountDetails, 'dcs_aud_adm1_'.$base, $this->adminRoleId, $this->rfioOfficeId);
        $this->adminUser2Id = $this->createUser($account, $accountDetails, 'dcs_aud_adm2_'.$base, $this->adminRoleId, $this->rfioOfficeId);
    }

    private function ensureDcsActive(): void
    {
        $tbl = Schema::hasTable('sys_subsystems') ? 'sys_subsystems' : 'subsystems';
        if (Schema::hasTable($tbl)) {
            DB::table($tbl)->where('subsystem_name', 'Document Control System')->update(['is_active' => true]);
        }
    }

    private function ensureOffice(string $code, string $name): int
    {
        $tbl = Schema::hasTable('sys_office') ? 'sys_office' : 'office';
        $id = (int) (DB::table($tbl)->where('office_code', $code)->value('id') ?: 0);
        if ($id > 0) {
            return $id;
        }

        $row = [
            'office_code' => $code,
            'office_name' => $name,
        ];
        if (Schema::hasColumn($tbl, 'created_at')) {
            $row['created_at'] = now();
            $row['updated_at'] = now();
        }

        return (int) DB::table($tbl)->insertGetId($row);
    }

    /** @param array<string, bool> $flags */
    private function insertRole(int $id, string $name, array $flags): void
    {
        $keys = Schema::hasTable('sys_condition_key') ? 'sys_condition_key' : 'condition_key';
        $details = Schema::hasTable('sys_condition_details') ? 'sys_condition_details' : 'condition_details';

        $detailRow = ['key_id' => $id];
        foreach ($flags as $col => $val) {
            if (Schema::hasColumn($details, $col)) {
                $detailRow[$col] = $val;
            }
        }
        DB::table($details)->insert($detailRow);

        DB::table($keys)->insert([
            'id' => $id,
            'key_name' => $name.' '.$id,
            'key_description' => 'Audit feature test role',
            'modifier_key' => $id,
            'is_active' => true,
        ]);
    }

    private function createUser(string $account, string $details, string $username, int $roleId, int $officeId): int
    {
        $uid = (int) DB::table($account)->insertGetId([
            'username' => $username,
            'password' => bcrypt('password'),
            'account_status' => 1,
            'account_role' => $roleId,
            'account_active' => true,
            'date_created' => now(),
            'date_updated' => now(),
        ]);
        DB::table($details)->insert([
            'account_id' => $uid,
            'first_name' => 'Test',
            'last_name' => $username,
            'email' => $username.'@example.com',
            'office_id' => $officeId,
        ]);

        return $uid;
    }

    /** @return array<string, mixed> */
    private function drfPayload(string $title, ?string $token): array
    {
        $payload = [
            'drfDate' => now()->toDateString(),
            'drfTitle' => $title,
            'originatorName' => 'Audit Originator',
            'docTypeKind' => 'external',
            'descriptionReason' => 'Audit test DRF submission.',
            'distributeToOffice' => [$this->vpaaOfficeId],
            'preparedByName' => 'Prepared Name',
            'preparedByDesignation' => 'Prepared Designation',
            'reviewedByName' => 'Reviewed Name',
            'reviewedByDesignation' => 'Reviewed Designation',
            'approvedByName' => 'Approved Name',
            'approvedByDesignation' => 'Approved Designation',
            'confirmDataCorrect' => '1',
        ];
        if ($token !== null) {
            $payload['submissionToken'] = $token;
        }

        return $payload;
    }

    public function test_drf_store_fails_closed_without_submission_token(): void
    {
        $title = 'No Token DRF '.uniqid();
        $res = $this->actingAs(User::find($this->officeUserId))
            ->post(route('dcs.office.drf.store'), $this->drfPayload($title, null));

        $res->assertSessionHasErrors('submissionToken');
        $this->assertSame(0, DB::table('dcs_office_intake_drf')->where('doc_title', $title)->count());
    }

    public function test_drf_double_submit_with_same_token_creates_only_one_row(): void
    {
        $title = 'Idempotent DRF '.uniqid();
        $token = Str::uuid()->toString();
        $user = User::find($this->officeUserId);

        $first = $this->actingAs($user)->post(route('dcs.office.drf.store'), $this->drfPayload($title, $token));
        $first->assertRedirect();

        $second = $this->actingAs($user)->post(route('dcs.office.drf.store'), $this->drfPayload($title, $token));
        $second->assertRedirect();

        $this->assertSame(1, DB::table('dcs_office_intake_drf')->where('doc_title', $title)->count());
    }

    public function test_date_edit_approval_blocks_self_approval_and_allows_other_dcs_admin(): void
    {
        $fakePending = (object) [
            'date_edit_status' => 'pending',
            'date_edit_requested_by' => $this->adminUserId,
        ];

        // Requester cannot review their own request even as a DCS Admin.
        $this->actingAs(User::find($this->adminUserId));
        $this->assertFalse(OfficeIntakeHelper::canReviewDateEdit($fakePending));

        // Office user cannot review.
        $this->actingAs(User::find($this->officeUserId));
        $this->assertFalse(OfficeIntakeHelper::canReviewDateEdit($fakePending));

        // Different DCS Admin can review while pending.
        $this->actingAs(User::find($this->adminUser2Id));
        $this->assertTrue(OfficeIntakeHelper::canReviewDateEdit($fakePending));

        // Non-pending request cannot be reviewed.
        $this->assertFalse(OfficeIntakeHelper::canReviewDateEdit((object) [
            'date_edit_status' => 'approved',
            'date_edit_requested_by' => $this->adminUserId,
        ]));

        if (! Schema::hasColumn('dcs_office_intake_drf', 'date_edit_status')) {
            return;
        }

        $drfId = (int) DB::table('dcs_office_intake_drf')->insertGetId([
            'drf_date' => now()->toDateString(),
            'doc_title' => 'Date Edit Test '.uniqid(),
            'created_by' => $this->adminUserId,
            'date_edit_status' => 'pending',
            'date_edit_requested_by' => $this->adminUserId,
            'date_edit_requested_at' => now(),
            'date_edit_reason' => 'Audit date correction test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Requester cannot approve their own request even as a DCS Admin.
        $selfApprove = $this->actingAs(User::find($this->adminUserId))
            ->post(route('dcs.office.date-edit.approve', ['type' => 'drf', 'id' => $drfId]));
        $selfApprove->assertStatus(403);

        // Office user cannot approve.
        $officeApprove = $this->actingAs(User::find($this->officeUserId))
            ->post(route('dcs.office.date-edit.approve', ['type' => 'drf', 'id' => $drfId]));
        $officeApprove->assertStatus(403);

        // A different DCS Admin can approve.
        $otherApprove = $this->actingAs(User::find($this->adminUser2Id))
            ->post(route('dcs.office.date-edit.approve', ['type' => 'drf', 'id' => $drfId]));
        $otherApprove->assertRedirect();
        $this->assertSame('approved', DB::table('dcs_office_intake_drf')->where('id', $drfId)->value('date_edit_status'));

        // Re-approving a non-pending request is rejected with 422.
        $again = $this->actingAs(User::find($this->adminUser2Id))
            ->post(route('dcs.office.date-edit.approve', ['type' => 'drf', 'id' => $drfId]));
        $again->assertStatus(422);
    }

    public function test_linkify_html_escapes_scripts_and_links_https(): void
    {
        $html = OfficeIntakeHelper::linkifyHtml('<script>alert(1)</script> see https://cspc.edu.ph/doc');
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('href="https://cspc.edu.ph/doc"', $html);
    }

    public function test_view_document_rejects_path_traversal(): void
    {
        $signedUrl = URL::temporarySignedRoute('dcs.view-document', now()->addMinutes(5), [
            'path' => 'dcs_scans/../.env',
        ]);

        $res = $this->actingAs(User::find($this->adminUserId))->get($signedUrl);
        $this->assertContains($res->getStatusCode(), [403, 404]);
    }

    public function test_duplicate_report_command_runs_cleanly(): void
    {
        $this->artisan('dcs:duplicate-report')->assertExitCode(0);
    }
}
