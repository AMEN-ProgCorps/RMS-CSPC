<?php

namespace Tests\Feature;

use App\Helpers\OfficeIntakeHelper;
use App\Helpers\OfficeMasterlistHelper;
use App\Helpers\RegisterQueryHelper;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class OfficeMasterlistRevisionGroupTest extends TestCase
{
    use DatabaseTransactions;

    private User $officeUser;
    private int $officeId;
    private int $internalDocTypeId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader(
            'User-Agent',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36'
        );

        $subTbl = \App\Helpers\SubsystemHelper::table();
        if (Schema::hasTable($subTbl)) {
            DB::table($subTbl)
                ->where('subsystem_name', 'Document Control System')
                ->update(['is_active' => true]);
        }

        // Find a non-RFIU office intake user with an assigned office.
        $accDetailsTable = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
        $candidates = DB::table($accDetailsTable . ' as ad')
            ->join('sys_account as a', 'a.id', '=', 'ad.account_id')
            ->whereNotNull('ad.office_id')
            ->where('ad.office_id', '>', 0)
            ->orderBy('a.id')
            ->limit(100)
            ->get(['a.id', 'ad.office_id']);

        $picked = null;
        foreach ($candidates as $cand) {
            $u = User::find((int) $cand->id);
            if (! $u) {
                continue;
            }
            \Illuminate\Support\Facades\Auth::login($u);
            $ok = ! RegisterQueryHelper::canBrowseAllOfficeIntake() && OfficeIntakeHelper::canAccessIntake();
            \Illuminate\Support\Facades\Auth::logout();
            if ($ok) {
                $picked = [$u, (int) $cand->office_id];
                break;
            }
        }

        if ($picked === null) {
            $this->markTestSkipped('No non-admin office intake user found in rms_testing.');
        }

        [$this->officeUser, $this->officeId] = $picked;

        DB::table($accDetailsTable)
            ->where('account_id', $this->officeUser->id)
            ->update([
                'is_currently_online' => true,
                'last_online_time' => now(),
                'force_logout_at' => null,
            ]);

        $typeMap = RegisterQueryHelper::parentTypeIdMap();
        $this->internalDocTypeId = (int) ($typeMap['internal_docs'] ?? DB::table('dcs_doc_types')->whereNull('parent_id')->value('id'));
    }

    private function seedDistributedMasterlistDoc(
        string $docNo,
        int $revNo,
        string $title,
        string $revisionStatus,
        bool $received,
        ?string $revisedFromDocNo = null
    ): int {
        $versionId = Schema::hasTable('dcs_document_versions')
            ? (int) (DB::table('dcs_document_versions')->value('id') ?: 1)
            : 1;
        $reqPayload = [
            'version_id' => $versionId,
            'doc_type_id' => $this->internalDocTypeId,
            'created_by' => $this->officeUser->id,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        if (Schema::hasColumn('dcs_document_requests', 'is_draft')) {
            $reqPayload['is_draft'] = false;
        }
        $reqId = (int) DB::table('dcs_document_requests')->insertGetId($reqPayload);

        $mlPayload = [
            'request_id' => $reqId,
            'doc_type_id' => $this->internalDocTypeId,
            'doc_no' => $docNo,
            'revise_no' => $revNo,
            'doc_title' => $title,
            'effectivity_date' => now()->toDateString(),
            'created_by' => $this->officeUser->id,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        if ($revisedFromDocNo !== null && Schema::hasColumn('dcs_masterlist_registration', 'revised_from_doc_no')) {
            $mlPayload['revised_from_doc_no'] = $revisedFromDocNo;
        }
        if (Schema::hasColumn('dcs_masterlist_registration', 'no_pages')) {
            $mlPayload['no_pages'] = 4;
        }
        if (Schema::hasColumn('dcs_masterlist_registration', 'revision_status')) {
            $mlPayload['revision_status'] = $revisionStatus;
        }
        DB::table('dcs_masterlist_registration')->insert($mlPayload);

        $distId = (int) DB::table('dcs_document_distribution')->insertGetId([
            'request_id' => $reqId,
            'doc_distribution_date_actual' => now()->toDateString(),
            'created_by' => $this->officeUser->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $doffPayload = [
            'distribution_id' => $distId,
            'office_id' => $this->officeId,
        ];
        if (Schema::hasColumn('dcs_distribution_offices', 'office_received_at')) {
            $doffPayload['office_received_at'] = $received ? now() : null;
        }
        if (Schema::hasColumn('dcs_distribution_offices', 'office_received_by')) {
            $doffPayload['office_received_by'] = $received ? $this->officeUser->id : null;
        }
        DB::table('dcs_distribution_offices')->insert($doffPayload);

        return $reqId;
    }

    public function test_existing_family_keeps_complete_revision_chain_with_latest_as_parent_while_brand_new_incoming_stays_out(): void
    {
        $docNo = 'CSPC-TEST-ML-' . random_int(10000, 99999);
        $brandNewDocNo = 'CSPC-TEST-NEW-' . random_int(10000, 99999);

        // Rev 0 was received by this office; Admin later distributed Rev 1 (now obsolete, unreceived)
        // and Rev 2 (latest, currently in Incoming / unreceived).
        $rev0ReqId = $this->seedDistributedMasterlistDoc($docNo, 0, 'Sample Quality Procedure', 'superseded', true);
        $rev1ReqId = $this->seedDistributedMasterlistDoc($docNo, 1, 'Sample Quality Procedure (Rev 1)', 'obsolete', false);
        $rev2ReqId = $this->seedDistributedMasterlistDoc($docNo, 2, 'Sample Quality Procedure (Rev 2)', 'latest', false);

        // Brand-new document with no prior received copy in its family.
        $this->seedDistributedMasterlistDoc($brandNewDocNo, 0, 'Brand New Unreceived Doc', 'latest', false);

        // 1. Existing family stays unbroken: Rev 2 (Latest) is parent, Rev 1 (Obsolete) & Rev 0 (Superseded) are children.
        $groups = OfficeMasterlistHelper::buildGroups('all', $this->officeId, $docNo, 'all');
        $this->assertCount(1, $groups);
        $this->assertSame($rev2ReqId, (int) $groups[0]['parent']['request_id']);
        $this->assertSame(2, (int) $groups[0]['parent']['rev_no']);
        $this->assertSame('Latest', $groups[0]['parent']['status']);
        $this->assertTrue($groups[0]['has_revisions']);
        $this->assertCount(2, $groups[0]['children']);
        $this->assertSame($rev1ReqId, (int) $groups[0]['children'][0]['request_id']);
        $this->assertSame('Obsolete', $groups[0]['children'][0]['status']);
        $this->assertSame($rev0ReqId, (int) $groups[0]['children'][1]['request_id']);
        $this->assertSame('Superseded', $groups[0]['children'][1]['status']);

        // 2. Brand-new document with no prior received copy does NOT appear in Masterlist yet.
        $brandNew = OfficeMasterlistHelper::buildGroups('all', $this->officeId, $brandNewDocNo, 'all');
        $this->assertEmpty($brandNew);

        // 3. Masterlist page renders HTTP 200 with parent & collapsible child markup, and without status filter bar.
        $response = $this->actingAs($this->officeUser)->get(route('dcs.office.documents', ['search' => $docNo]));
        $response->assertOk();
        $response->assertSee($docNo);
        $response->assertSee('ofi-ml-expand-btn', false);
        $response->assertSee('ofi-ml-child-row', false);
        $response->assertDontSee('ofi-ml-status-filter', false);
        $response->assertSee('Latest');
        $response->assertSee('Obsolete');
        $response->assertSee('Superseded');
    }

    public function test_renumbered_revision_nests_prior_doc_no_as_obsolete_child(): void
    {
        if (! Schema::hasColumn('dcs_masterlist_registration', 'revised_from_doc_no')) {
            $this->markTestSkipped('revised_from_doc_no column not present.');
        }

        $oldDocNo = 'CSPC-OLD-' . random_int(10000, 99999);
        $newDocNo = 'CSPC-NEW-' . random_int(10000, 99999);

        $oldReqId = $this->seedDistributedMasterlistDoc($oldDocNo, 0, 'Legacy Form', 'obsolete', true);
        $newReqId = $this->seedDistributedMasterlistDoc($newDocNo, 1, 'Renumbered Form', 'latest', true, $oldDocNo);

        $groups = OfficeMasterlistHelper::buildGroups('all', $this->officeId, '', 'all');
        $match = collect($groups)->first(fn ($g) => (int) $g['parent']['request_id'] === $newReqId);

        $this->assertNotNull($match);
        $this->assertSame($newDocNo, $match['parent']['doc_no']);
        $this->assertSame('Latest', $match['parent']['status']);
        $this->assertCount(1, $match['children']);
        $this->assertSame($oldReqId, (int) $match['children'][0]['request_id']);
        $this->assertSame($oldDocNo, $match['children'][0]['doc_no']);
        $this->assertSame('Obsolete', $match['children'][0]['status']);
    }
}
