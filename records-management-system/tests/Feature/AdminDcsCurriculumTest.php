<?php

namespace Tests\Feature;

use App\Helpers\RegisterQueryHelper;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Volt\Volt;
use Tests\TestCase;

class AdminDcsCurriculumTest extends TestCase
{
    use DatabaseTransactions;

    private User $adminUser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withHeader(
            'User-Agent',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36'
        );

        // Pick a Super Admin / full DCS user from the seeded database
        $sadmRoleIds = DB::table('sys_condition_key as k')
            ->join('sys_condition_details as d', 'd.key_id', '=', 'k.modifier_key')
            ->where('d.is_sadm', true)
            ->pluck('k.id')
            ->all();

        $this->adminUser = User::whereIn('account_role', $sadmRoleIds)->firstOrFail();

        $accDetailsTable = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
        DB::table($accDetailsTable)
            ->where('account_id', $this->adminUser->id)
            ->update([
                'is_currently_online' => true,
                'last_online_time' => now(),
                'force_logout_at' => null,
            ]);

        // Ensure DCS subsystem is active
        $subTbl = \App\Helpers\SubsystemHelper::table();
        if (Schema::hasTable($subTbl)) {
            DB::table($subTbl)
                ->where('subsystem_name', 'Document Control System')
                ->update(['is_active' => true]);
        }
    }

    public function test_admin_dcs_can_access_curricula_page_with_all_colleges_and_previous_year_button(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('dcs.curricula'));
        $response->assertOk();
        $response->assertSee('Curriculum Versions &amp; Course Catalog', false);
        $response->assertSee('Add Previous-Year Curriculum', false);
        $response->assertSee('adminDcsCollegeSelect', false);
    }

    public function test_admin_dcs_can_add_previous_year_curriculum_and_courses_without_stealing_default(): void
    {
        $program = DB::table('dcs_programs as p')
            ->join('dcs_colleges as c', 'c.id', '=', 'p.college_id')
            ->when(Schema::hasColumn('dcs_programs', 'deleted_at'), fn ($q) => $q->whereNull('p.deleted_at'))
            ->when(Schema::hasColumn('dcs_colleges', 'deleted_at'), fn ($q) => $q->whereNull('c.deleted_at'))
            ->first(['p.id as program_id', 'p.program_code', 'c.id as college_id']);

        if (! $program) {
            $this->markTestSkipped('No seeded college/program found.');
        }

        // Seed a current default curriculum first
        $currentCurrId = (int) DB::table('dcs_program_curricula')->insertGetId([
            'program_id' => $program->program_id,
            'curriculum_name' => 'Test Current Curriculum ' . date('Y'),
            'effective_year' => (int) date('Y'),
            'status' => 'active',
            'is_default_for_new' => true,
            'created_by' => $this->adminUser->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $semester = DB::table('dcs_semesters')
            ->when(Schema::hasColumn('dcs_semesters', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->first(['id']);
        $this->assertNotNull($semester);

        $this->actingAs($this->adminUser);

        // Simulate Admin DCS visiting /dcs/curricula via Volt component
        $component = Volt::test('pages.dcs.office.courses', ['adminMode' => true])
            ->call('selectCollege', (int) $program->college_id)
            ->call('selectProgram', (int) $program->program_id)
            ->call('openCreateCurriculum', true);

        // Previous-year modal defaults must not steal is_default_for_new
        $component->assertSet('currIsDefault', false);
        $component->assertSet('currEffectiveYear', (string) ((int) date('Y') - 1));

        // Create a 2018 historical (phased_out) curriculum
        $component
            ->set('currName', 'Historical Curriculum 2018')
            ->set('currEffectiveYear', '2018')
            ->set('currStatus', 'phased_out')
            ->set('currNotes', 'Historical curriculum for old syllabi registration')
            ->call('saveCurriculum', [])
            ->assertSet('showCurriculumModal', false);

        $created = DB::table('dcs_program_curricula')
            ->where('program_id', $program->program_id)
            ->where('curriculum_name', 'Historical Curriculum 2018')
            ->first();

        $this->assertNotNull($created);
        $this->assertSame(2018, (int) $created->effective_year);
        $this->assertSame('phased_out', (string) $created->status);
        $this->assertFalse((bool) $created->is_default_for_new);

        // Verify the current default curriculum stayed default
        $stillDefault = DB::table('dcs_program_curricula')
            ->where('id', $currentCurrId)
            ->value('is_default_for_new');
        $this->assertTrue((bool) $stillDefault);

        // Add a course under the 2018 previous-year curriculum
        $component
            ->call('openAddCourse')
            ->set('courseSemesterId', (string) $semester->id)
            ->set('courseYearLevel', '1st Year')
            ->set('courseType', 'Major')
            ->set('courseCode', 'HIST 101')
            ->set('courseName', 'Legacy Foundations of Computing')
            ->call('saveCourse')
            ->assertSet('showCourseModal', false);

        $course = DB::table('dcs_program_courses')
            ->where('program_id', $program->program_id)
            ->where('curriculum_id', $created->id)
            ->where('course_code', 'HIST 101')
            ->first();

        $this->assertNotNull($course);
        $this->assertSame('Legacy Foundations of Computing', $course->course_name);

        // Verify RegisterQueryHelper exposes this previous-year curriculum & course to Document Registration
        $catalog = RegisterQueryHelper::jsCatalog();
        $progCurricula = $catalog['curriculaByProgram'][(int) $program->program_id] ?? [];
        $foundCurr = collect($progCurricula)->firstWhere('id', (int) $created->id);
        $this->assertNotNull($foundCurr);
        $this->assertSame(2018, $foundCurr['effective_year']);
        $this->assertSame('phased_out', $foundCurr['status']);
    }

    public function test_dcs_register_page_renders_curriculum_selector_and_previous_year_toggle(): void
    {
        $response = $this->actingAs($this->adminUser)->get(route('dcs.register.create'));
        $response->assertOk();
        $response->assertSee('id="syllabiCurriculum"', false);
        $response->assertSee('id="syllabiIncludePhasedOut"', false);
        $response->assertSee('Include previous / phased-out', false);
    }
}
