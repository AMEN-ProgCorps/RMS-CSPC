{{--
  DCS OFFICE INTAKE PAGE: College Curriculum Versions, Courses & Equivalencies
  FILE: resources/views/pages/dcs/office/courses.blade.php
--}}
<?php

use App\Helpers\CourseTypeRules;
use App\Helpers\RegisterQueryHelper;
use App\Helpers\SettingsRecycleHelper;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.dcs')] #[Title('CSPC - Curriculum & Courses')] class extends Component
{
    public bool $isAdminMode = false;
    public int $collegeId = 0;
    public string $collegeCode = '';
    public string $collegeName = '';

    public int $selectedProgramId = 0;
    public int $selectedCurriculumId = 0;
    public string $activeSubTab = 'courses'; // courses | equivalencies

    // Course list filters
    public string $filterSemesterId = '';
    public string $filterYearLevel = '';
    public string $filterCourseType = '';
    public string $searchCourse = '';

    // Flash messages
    public string $flashSuccess = '';
    public string $flashError = '';

    // Curriculum modal state
    public bool $showCurriculumModal = false;
    public ?int $editingCurriculumId = null;
    public string $currName = '';
    public string $currEffectiveYear = '';
    public string $currStatus = 'active';
    public string $currCopyProgramId = '';
    public string $currCopyFromId = '';
    public array $currCopyCourseIds = [];
    public bool $currIsDefault = false;
    public string $currNotes = '';

    // Custom confirmation modal state (replaces native browser confirm())
    public bool $showConfirmModal = false;
    public string $confirmAction = '';
    public int $confirmTargetId = 0;
    public string $confirmTitle = '';
    public string $confirmMessage = '';
    public string $confirmItemName = '';
    public string $confirmButtonLabel = 'Delete';

    // Course modal state
    public bool $showCourseModal = false;
    public ?int $editingCourseId = null;
    public bool $editingCourseHasRefs = false;
    public string $courseSemesterId = '';
    public string $courseYearLevel = '';
    public string $courseType = 'Major';
    public string $courseCode = '';
    public string $courseName = '';

    // Bulk add courses modal state
    public bool $showBulkModal = false;
    public string $bulkSemesterId = '';
    public string $bulkYearLevel = '';
    public array $bulkRows = [];
    public string $bulkError = '';

    // Bulk edit courses modal state
    public bool $showBulkEditModal = false;
    public string $bulkEditTitle = '';
    public array $bulkEditRows = [];
    public string $bulkEditError = '';

    // Equivalency form state
    public string $equivOldCurriculumId = '';
    public string $equivOldCourseId = '';
    public string $equivNewCurriculumId = '';
    public string $equivNewCourseId = '';
    public string $equivRemarks = '';

    public function mount(bool $adminMode = false): void
    {
        if ($adminMode || request()->routeIs('dcs.curricula')) {
            abort_unless(RegisterQueryHelper::isFullDcsUser(), 403, 'You do not have permission to manage curricula and courses.');
            $this->isAdminMode = true;

            $firstCollege = $this->allColleges()->first();
            if ($firstCollege) {
                $this->collegeId = (int) $firstCollege->id;
                $this->collegeCode = (string) ($firstCollege->college_code ?? '');
                $this->collegeName = (string) ($firstCollege->college_name ?? '');
                $firstProgram = $this->collegePrograms()->first();
                if ($firstProgram) {
                    $this->selectedProgramId = (int) $firstProgram->id;
                    $this->selectDefaultCurriculumForProgram();
                }
            }

            return;
        }

        abort_unless(RegisterQueryHelper::canManageCollegeCourses(), 403, 'You do not have permission to manage college curricula and courses.');

        $college = RegisterQueryHelper::currentCollege();
        abort_unless($college !== null, 403, 'Your account office is not linked to a College.');

        $this->collegeId = (int) $college->id;
        $this->collegeCode = (string) ($college->college_code ?? '');
        $this->collegeName = (string) ($college->college_name ?? '');

        $firstProgram = $this->collegePrograms()->first();
        if ($firstProgram) {
            $this->selectedProgramId = (int) $firstProgram->id;
            $this->selectDefaultCurriculumForProgram();
        }
    }

    private function allColleges()
    {
        if (! Schema::hasTable('dcs_colleges')) {
            return collect();
        }

        $q = DB::table('dcs_colleges')
            ->orderBy('college_code')
            ->orderBy('college_name');
        SettingsRecycleHelper::applyNotDeleted($q, 'dcs_colleges');

        return $q->get(['id', 'college_code', 'college_name']);
    }

    public function selectCollege(int $collegeId): void
    {
        abort_unless($this->isAdminMode && RegisterQueryHelper::isFullDcsUser(), 403);
        $col = $this->allColleges()->firstWhere('id', $collegeId);
        if (! $col) {
            return;
        }

        $this->collegeId = (int) $col->id;
        $this->collegeCode = (string) ($col->college_code ?? '');
        $this->collegeName = (string) ($col->college_name ?? '');
        $this->flashSuccess = '';
        $this->flashError = '';
        $this->filterSemesterId = '';
        $this->filterYearLevel = '';
        $this->filterCourseType = '';
        $this->searchCourse = '';
        $this->equivOldCurriculumId = '';
        $this->equivOldCourseId = '';
        $this->equivNewCurriculumId = '';
        $this->equivNewCourseId = '';

        $firstProgram = $this->collegePrograms()->first();
        $this->selectedProgramId = $firstProgram ? (int) $firstProgram->id : 0;
        $this->selectDefaultCurriculumForProgram();
    }

    private function assertAuthorized(): void
    {
        if ($this->isAdminMode) {
            abort_unless(RegisterQueryHelper::isFullDcsUser(), 403);

            return;
        }

        abort_unless(RegisterQueryHelper::canManageCollegeCourses(), 403);
        $college = RegisterQueryHelper::currentCollege();
        abort_unless($college !== null && (int) $college->id === $this->collegeId, 403);
    }

    private function assertOwnsProgram(int $programId): void
    {
        $exists = DB::table('dcs_programs')
            ->where('id', $programId)
            ->when(! $this->isAdminMode, fn ($q) => $q->where('college_id', $this->collegeId))
            ->when(Schema::hasColumn('dcs_programs', 'deleted_at'), fn ($q) => $q->whereNull('deleted_at'))
            ->exists();
        abort_unless($exists, 403, 'Program does not belong to your college.');
    }

    private function collegePrograms()
    {
        $q = DB::table('dcs_programs')
            ->where('college_id', $this->collegeId)
            ->orderBy('program_code')
            ->orderBy('program_name');
        SettingsRecycleHelper::applyNotDeleted($q, 'dcs_programs');

        return $q->get(['id', 'program_code', 'program_name']);
    }

    private function programCurricula(int $programId)
    {
        if ($programId < 1 || ! Schema::hasTable('dcs_program_curricula')) {
            return collect();
        }

        return DB::table('dcs_program_curricula')
            ->where('program_id', $programId)
            ->whereNull('deleted_at')
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderByDesc('is_default_for_new')
            ->orderByDesc('effective_year')
            ->orderByDesc('id')
            ->get();
    }

    private function selectDefaultCurriculumForProgram(): void
    {
        $curricula = $this->programCurricula($this->selectedProgramId);
        $first = $curricula->first();
        $this->selectedCurriculumId = $first ? (int) $first->id : 0;
    }

    private function flushCaches(): void
    {
        Cache::forget('dcs.syllabi.lookups.v2');
        if (method_exists(\App\Helpers\OfficeIntakeHelper::class, 'bumpOfficeInventoryCache')) {
            \App\Helpers\OfficeIntakeHelper::bumpOfficeInventoryCache();
        }
    }

    private function courseRefCount(int $courseId): int
    {
        $count = 0;
        if (Schema::hasTable('dcs_syllabi')) {
            $count += DB::table('dcs_syllabi')->where('course_id', $courseId)->count();
        }
        if (Schema::hasTable('dcs_office_intake_drf') && Schema::hasColumn('dcs_office_intake_drf', 'course_id')) {
            $count += DB::table('dcs_office_intake_drf')->where('course_id', $courseId)->count();
        }
        if (Schema::hasTable('dcs_office_drf_batch_items')) {
            $count += DB::table('dcs_office_drf_batch_items')->where('course_id', $courseId)->count();
        }

        return $count;
    }

    private function curriculumRefCount(int $curriculumId): int
    {
        $count = 0;
        if (Schema::hasTable('dcs_syllabi') && Schema::hasColumn('dcs_syllabi', 'curriculum_id')) {
            $count += DB::table('dcs_syllabi')->where('curriculum_id', $curriculumId)->count();
        }
        if (Schema::hasTable('dcs_office_intake_drf') && Schema::hasColumn('dcs_office_intake_drf', 'curriculum_id')) {
            $count += DB::table('dcs_office_intake_drf')->where('curriculum_id', $curriculumId)->count();
        }
        $courseIds = DB::table('dcs_program_courses')
            ->where('curriculum_id', $curriculumId)
            ->pluck('id')
            ->all();
        if ($courseIds !== []) {
            if (Schema::hasTable('dcs_syllabi')) {
                $count += DB::table('dcs_syllabi')->whereIn('course_id', $courseIds)->count();
            }
            if (Schema::hasTable('dcs_office_drf_batch_items')) {
                $count += DB::table('dcs_office_drf_batch_items')->whereIn('course_id', $courseIds)->count();
            }
        }

        return $count;
    }

    public function selectProgram(int $programId): void
    {
        $this->assertAuthorized();
        $this->assertOwnsProgram($programId);
        $this->selectedProgramId = $programId;
        $this->flashSuccess = '';
        $this->flashError = '';
        $this->equivOldCurriculumId = '';
        $this->equivOldCourseId = '';
        $this->equivNewCurriculumId = '';
        $this->equivNewCourseId = '';
        $this->selectDefaultCurriculumForProgram();
    }

    public function selectCurriculum(int $curriculumId): void
    {
        $this->assertAuthorized();
        $this->selectedCurriculumId = $curriculumId;
        $this->flashSuccess = '';
        $this->flashError = '';
    }

    private function loadCopySourceCourses(int $programId, int $curriculumId)
    {
        if ($programId < 1 || $curriculumId < 1) {
            return collect();
        }
        $q = DB::table('dcs_program_courses as pc')
            ->leftJoin('dcs_semesters as s', 's.id', '=', 'pc.semester_id')
            ->where('pc.program_id', $programId)
            ->where('pc.curriculum_id', $curriculumId);
        SettingsRecycleHelper::applyNotDeleted($q, 'dcs_program_courses', 'pc');

        return $q
            ->orderByRaw("CASE pc.year_level
                WHEN '1st Year' THEN 1
                WHEN '2nd Year' THEN 2
                WHEN '3rd Year' THEN 3
                WHEN '4th Year' THEN 4
                WHEN '5th Year' THEN 5
                ELSE 99 END")
            ->orderBy('pc.semester_id')
            ->orderBy('pc.course_type')
            ->orderBy('pc.course_code')
            ->orderBy('pc.course_name')
            ->get([
                'pc.id',
                'pc.course_code',
                'pc.course_name',
                'pc.year_level',
                'pc.course_type',
                'pc.semester_id',
                's.semester_name',
            ]);
    }

    public function updatedCurrCopyProgramId(): void
    {
        $pid = (int) $this->currCopyProgramId;
        if ($pid < 1) {
            $this->currCopyFromId = '';
            $this->currCopyCourseIds = [];

            return;
        }
        $currs = $this->programCurricula($pid);
        $first = $currs->first();
        $this->currCopyFromId = $first ? (string) $first->id : '';
        $this->currCopyCourseIds = $first
            ? $this->loadCopySourceCourses($pid, (int) $first->id)->pluck('id')->map(fn ($v) => (int) $v)->all()
            : [];
    }

    public function updatedCurrCopyFromId(): void
    {
        $pid = (int) $this->currCopyProgramId;
        $cid = (int) $this->currCopyFromId;
        if ($pid < 1 || $cid < 1) {
            $this->currCopyCourseIds = [];

            return;
        }
        $this->currCopyCourseIds = $this->loadCopySourceCourses($pid, $cid)->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    public function askConfirm(string $action, int $id, string $itemName = ''): void
    {
        $this->assertAuthorized();
        $this->confirmAction = $action;
        $this->confirmTargetId = $id;
        $this->confirmItemName = trim($itemName);

        if ($action === 'deleteCurriculum') {
            $this->confirmTitle = 'Delete Curriculum Version?';
            $this->confirmMessage = 'Only unused curricula with zero syllabi or DRF records can be deleted. This action cannot be undone.';
            $this->confirmButtonLabel = 'Delete Curriculum';
        } elseif ($action === 'deleteCourse') {
            $this->confirmTitle = 'Remove Course?';
            $this->confirmMessage = 'Courses already referenced by syllabi or DRFs cannot be deleted. This action cannot be undone.';
            $this->confirmButtonLabel = 'Remove Course';
        } elseif ($action === 'deleteEquivalency') {
            $this->confirmTitle = 'Remove Equivalency Mapping?';
            $this->confirmMessage = 'This removes the old-to-new course equivalency mapping from this program.';
            $this->confirmButtonLabel = 'Remove Mapping';
        } else {
            return;
        }

        $this->showConfirmModal = true;
    }

    public function executeConfirm(): void
    {
        $action = $this->confirmAction;
        $id = $this->confirmTargetId;
        $this->showConfirmModal = false;
        $this->confirmAction = '';
        $this->confirmTargetId = 0;

        if ($action === 'deleteCurriculum' && $id > 0) {
            $this->deleteCurriculum($id);
        } elseif ($action === 'deleteCourse' && $id > 0) {
            $this->deleteCourse($id);
        } elseif ($action === 'deleteEquivalency' && $id > 0) {
            $this->deleteEquivalency($id);
        }
    }

    public function updatedCurrStatus(): void
    {
        if ($this->currStatus === 'phased_out') {
            $this->currIsDefault = false;
        }
    }

    public function openCreateCurriculum(bool $forPreviousYear = false): void
    {
        $this->assertAuthorized();
        if ($this->selectedProgramId < 1) {
            $this->flashError = 'Please select a program first.';

            return;
        }
        $this->editingCurriculumId = null;
        $prog = DB::table('dcs_programs')->where('id', $this->selectedProgramId)->first(['program_code', 'program_name']);
        $code = trim((string) ($prog->program_code ?? $prog->program_name ?? 'Program'));
        $targetYear = $forPreviousYear ? ((int) date('Y') - 1) : (int) date('Y');
        $this->currName = $code . ' Curriculum ' . $targetYear;
        $this->currEffectiveYear = (string) $targetYear;
        $this->currStatus = 'active';
        $this->currCopyProgramId = (string) $this->selectedProgramId;
        if ($forPreviousYear) {
            $this->currCopyFromId = '';
            $this->currCopyCourseIds = [];
            $this->currIsDefault = false;
        } else {
            $this->currCopyFromId = $this->selectedCurriculumId > 0 ? (string) $this->selectedCurriculumId : '';
            $this->currCopyCourseIds = $this->selectedCurriculumId > 0
                ? $this->loadCopySourceCourses($this->selectedProgramId, $this->selectedCurriculumId)->pluck('id')->map(fn ($v) => (int) $v)->all()
                : [];
            $this->currIsDefault = true;
        }
        $this->currNotes = '';
        $this->flashError = '';
        $this->showCurriculumModal = true;
    }

    public function openEditCurriculum(int $curriculumId): void
    {
        $this->assertAuthorized();
        $row = DB::table('dcs_program_curricula')
            ->where('id', $curriculumId)
            ->where('program_id', $this->selectedProgramId)
            ->whereNull('deleted_at')
            ->first();
        if (! $row) {
            return;
        }
        $this->editingCurriculumId = (int) $row->id;
        $this->currName = (string) $row->curriculum_name;
        $this->currEffectiveYear = $row->effective_year !== null ? (string) $row->effective_year : '';
        $this->currStatus = in_array((string) ($row->status ?? 'active'), ['active', 'phased_out'], true)
            ? (string) $row->status
            : 'active';
        $this->currCopyProgramId = '';
        $this->currCopyFromId = '';
        $this->currCopyCourseIds = [];
        $this->currIsDefault = (bool) $row->is_default_for_new;
        $this->currNotes = (string) ($row->notes ?? '');
        $this->flashError = '';
        $this->showCurriculumModal = true;
    }

    public function saveCurriculum(?array $selectedCopyCourseIds = null): void
    {
        $this->assertAuthorized();
        $this->assertOwnsProgram($this->selectedProgramId);

        if (is_array($selectedCopyCourseIds)) {
            $this->currCopyCourseIds = array_values(array_unique(array_filter(array_map('intval', $selectedCopyCourseIds), fn ($v) => $v > 0)));
        }

        $name = trim($this->currName);
        if ($name === '') {
            $this->flashError = 'Curriculum name is required.';

            return;
        }

        $effYear = trim($this->currEffectiveYear) !== '' ? (int) $this->currEffectiveYear : null;
        if ($effYear !== null && ($effYear < 1950 || $effYear > 2100)) {
            $this->flashError = 'Effective year must be a valid 4-digit year.';

            return;
        }

        $dupQ = DB::table('dcs_program_curricula')
            ->where('program_id', $this->selectedProgramId)
            ->whereRaw('LOWER(TRIM(curriculum_name)) = ?', [mb_strtolower($name)])
            ->whereNull('deleted_at');
        if ($this->editingCurriculumId) {
            $dupQ->where('id', '!=', $this->editingCurriculumId);
        }
        if ($dupQ->exists()) {
            $this->flashError = 'A curriculum version with that name already exists for this program.';

            return;
        }

        $now = now();
        $copiedCount = 0;

        $status = in_array($this->currStatus, ['active', 'phased_out'], true) ? $this->currStatus : 'active';
        $isDefault = $status === 'phased_out' ? false : $this->currIsDefault;

        DB::transaction(function () use ($name, $effYear, $status, $isDefault, $now, &$copiedCount) {
            if ($isDefault) {
                DB::table('dcs_program_curricula')
                    ->where('program_id', $this->selectedProgramId)
                    ->whereNull('deleted_at')
                    ->update(['is_default_for_new' => false]);
            }

            if ($this->editingCurriculumId) {
                DB::table('dcs_program_curricula')
                    ->where('id', $this->editingCurriculumId)
                    ->where('program_id', $this->selectedProgramId)
                    ->update([
                        'curriculum_name' => $name,
                        'effective_year' => $effYear,
                        'status' => $status,
                        'is_default_for_new' => $isDefault,
                        'notes' => trim($this->currNotes) ?: null,
                        'updated_at' => $now,
                    ]);
                $this->selectedCurriculumId = $this->editingCurriculumId;
            } else {
                $newId = (int) DB::table('dcs_program_curricula')->insertGetId([
                    'program_id' => $this->selectedProgramId,
                    'curriculum_name' => $name,
                    'effective_year' => $effYear,
                    'status' => $status,
                    'is_default_for_new' => $isDefault,
                    'notes' => trim($this->currNotes) ?: null,
                    'created_by' => auth()->id(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                // Optional: Copy selected courses from chosen program & curriculum
                $copyProgId = (int) ($this->currCopyProgramId ?: $this->selectedProgramId);
                $copyFromId = (int) $this->currCopyFromId;
                $selectedCopyIds = array_values(array_unique(array_filter(array_map('intval', $this->currCopyCourseIds), fn ($v) => $v > 0)));
                if ($copyProgId > 0 && $copyFromId > 0 && $selectedCopyIds !== []) {
                    $this->assertOwnsProgram($copyProgId);
                    $srcValid = DB::table('dcs_program_curricula')
                        ->where('id', $copyFromId)
                        ->where('program_id', $copyProgId)
                        ->whereNull('deleted_at')
                        ->exists();

                    if ($srcValid) {
                        $srcQ = DB::table('dcs_program_courses')
                            ->where('program_id', $copyProgId)
                            ->where('curriculum_id', $copyFromId)
                            ->whereIn('id', $selectedCopyIds);
                        SettingsRecycleHelper::applyNotDeleted($srcQ, 'dcs_program_courses');
                        $srcCourses = $srcQ->get();

                        $hasSy = Schema::hasColumn('dcs_program_courses', 'school_year_id');
                        $activeSyId = ($hasSy && Schema::hasTable('dcs_school_years'))
                            ? DB::table('dcs_school_years')->where('is_active', true)->value('id')
                            : null;

                        foreach ($srcCourses as $sc) {
                            $insert = [
                                'program_id' => $this->selectedProgramId,
                                'curriculum_id' => $newId,
                                'semester_id' => $sc->semester_id,
                                'course_name' => $sc->course_name,
                                'course_code' => $sc->course_code ?? null,
                                'year_level' => $sc->year_level ?? null,
                                'course_type' => $sc->course_type ?? 'Major',
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                            if ($hasSy) {
                                $insert['school_year_id'] = $activeSyId ?: ($sc->school_year_id ?? null);
                            }
                            DB::table('dcs_program_courses')->insert($insert);
                            $copiedCount++;
                        }
                    }
                }

                $this->selectedCurriculumId = $newId;
            }
        });

        $this->showCurriculumModal = false;
        $this->flushCaches();
        $this->flashError = '';
        $this->flashSuccess = $this->editingCurriculumId
            ? "Updated curriculum \"{$name}\"."
            : ($copiedCount > 0
                ? "Created \"{$name}\" and copied {$copiedCount} course(s) from the previous curriculum. You can now edit only the changed courses."
                : "Created curriculum \"{$name}\".");
    }

    public function toggleCurriculumStatus(int $curriculumId): void
    {
        $this->assertAuthorized();
        $this->assertOwnsProgram($this->selectedProgramId);

        $row = DB::table('dcs_program_curricula')
            ->where('id', $curriculumId)
            ->where('program_id', $this->selectedProgramId)
            ->whereNull('deleted_at')
            ->first();
        if (! $row) {
            return;
        }

        $next = ($row->status === 'phased_out') ? 'active' : 'phased_out';
        DB::table('dcs_program_curricula')
            ->where('id', $curriculumId)
            ->update([
                'status' => $next,
                'is_default_for_new' => $next === 'phased_out' ? false : $row->is_default_for_new,
                'updated_at' => now(),
            ]);

        $this->flushCaches();
        $this->flashError = '';
        $this->flashSuccess = $next === 'phased_out'
            ? "\"{$row->curriculum_name}\" marked as Phased Out (kept in database for historical records & irregular students)."
            : "\"{$row->curriculum_name}\" reactivated.";
    }

    public function setDefaultCurriculum(int $curriculumId): void
    {
        $this->assertAuthorized();
        $this->assertOwnsProgram($this->selectedProgramId);

        $row = DB::table('dcs_program_curricula')
            ->where('id', $curriculumId)
            ->where('program_id', $this->selectedProgramId)
            ->whereNull('deleted_at')
            ->first();
        if (! $row) {
            return;
        }

        DB::transaction(function () use ($curriculumId) {
            DB::table('dcs_program_curricula')
                ->where('program_id', $this->selectedProgramId)
                ->whereNull('deleted_at')
                ->update(['is_default_for_new' => false]);
            DB::table('dcs_program_curricula')
                ->where('id', $curriculumId)
                ->update(['is_default_for_new' => true, 'status' => 'active', 'updated_at' => now()]);
        });

        $this->flushCaches();
        $this->flashError = '';
        $this->flashSuccess = "\"{$row->curriculum_name}\" is now the default curriculum for new incoming students.";
    }

    public function deleteCurriculum(int $curriculumId): void
    {
        $this->assertAuthorized();
        $this->assertOwnsProgram($this->selectedProgramId);

        $row = DB::table('dcs_program_curricula')
            ->where('id', $curriculumId)
            ->where('program_id', $this->selectedProgramId)
            ->whereNull('deleted_at')
            ->first();
        if (! $row) {
            return;
        }

        $refs = $this->curriculumRefCount($curriculumId);
        if ($refs > 0) {
            $this->flashError = "Cannot delete \"{$row->curriculum_name}\" because {$refs} syllabus/DRF record(s) reference it. Mark it as Phased Out instead.";

            return;
        }

        $now = now();
        DB::transaction(function () use ($curriculumId, $now) {
            if (Schema::hasColumn('dcs_program_courses', 'deleted_at')) {
                DB::table('dcs_program_courses')
                    ->where('curriculum_id', $curriculumId)
                    ->whereNull('deleted_at')
                    ->update(['deleted_at' => $now]);
            } else {
                DB::table('dcs_program_courses')->where('curriculum_id', $curriculumId)->delete();
            }
            DB::table('dcs_program_curricula')
                ->where('id', $curriculumId)
                ->update(['deleted_at' => $now, 'is_default_for_new' => false]);
        });

        $this->selectDefaultCurriculumForProgram();
        $this->flushCaches();
        $this->flashError = '';
        $this->flashSuccess = "Deleted unused curriculum \"{$row->curriculum_name}\".";
    }

    public function openAddCourse(): void
    {
        $this->assertAuthorized();
        if ($this->selectedCurriculumId < 1) {
            $this->flashError = 'Create or select a curriculum version first before adding courses.';

            return;
        }
        $this->editingCourseId = null;
        $this->editingCourseHasRefs = false;
        $this->courseSemesterId = $this->filterSemesterId !== ''
            ? $this->filterSemesterId
            : (string) (DB::table('dcs_semesters')->orderBy('id')->value('id') ?? '');
        $this->courseYearLevel = $this->filterYearLevel !== '' ? $this->filterYearLevel : '1st Year';
        $this->courseType = $this->filterCourseType !== '' ? $this->filterCourseType : 'Major';
        $this->courseCode = '';
        $this->courseName = '';
        $this->flashError = '';
        $this->showCourseModal = true;
    }

    public function openEditCourse(int $courseId): void
    {
        $this->assertAuthorized();
        $row = DB::table('dcs_program_courses')
            ->where('id', $courseId)
            ->where('program_id', $this->selectedProgramId)
            ->where('curriculum_id', $this->selectedCurriculumId)
            ->first();
        if (! $row) {
            return;
        }
        $this->editingCourseId = (int) $row->id;
        $this->editingCourseHasRefs = $this->courseRefCount((int) $row->id) > 0;
        $this->courseSemesterId = (string) ($row->semester_id ?? '');
        $this->courseYearLevel = (string) ($row->year_level ?? '');
        $this->courseType = (string) ($row->course_type ?? 'Major');
        $this->courseCode = (string) ($row->course_code ?? '');
        $this->courseName = (string) ($row->course_name ?? '');
        $this->flashError = '';
        $this->showCourseModal = true;
    }

    public function saveCourse(): void
    {
        $this->assertAuthorized();
        $this->assertOwnsProgram($this->selectedProgramId);

        if ($this->selectedCurriculumId < 1) {
            $this->flashError = 'Select a curriculum version first.';

            return;
        }

        $semId = (int) $this->courseSemesterId;
        $yl = trim($this->courseYearLevel);
        $ct = trim($this->courseType);
        $code = trim($this->courseCode);
        $name = trim($this->courseName);

        if ($semId < 1 || $yl === '' || $ct === '' || $name === '') {
            $this->flashError = 'Semester, Year Level, Course Type, and Course Name are required.';

            return;
        }

        // Duplicate check inside this curriculum
        $dupQ = DB::table('dcs_program_courses')
            ->where('program_id', $this->selectedProgramId)
            ->where('curriculum_id', $this->selectedCurriculumId)
            ->where('semester_id', $semId)
            ->where('year_level', $yl)
            ->where('course_type', $ct)
            ->whereRaw('LOWER(TRIM(course_name)) = ?', [mb_strtolower($name)]);
        SettingsRecycleHelper::applyNotDeleted($dupQ, 'dcs_program_courses');
        if ($this->editingCourseId) {
            $dupQ->where('id', '!=', $this->editingCourseId);
        }
        if ($dupQ->exists()) {
            $this->flashError = 'That course name already exists in this curriculum for the same semester, year level, and type.';

            return;
        }

        if ($code !== '') {
            $codeDupQ = DB::table('dcs_program_courses')
                ->where('program_id', $this->selectedProgramId)
                ->where('curriculum_id', $this->selectedCurriculumId)
                ->where('semester_id', $semId)
                ->where('year_level', $yl)
                ->where('course_type', $ct)
                ->whereRaw('LOWER(TRIM(course_code)) = ?', [mb_strtolower($code)]);
            SettingsRecycleHelper::applyNotDeleted($codeDupQ, 'dcs_program_courses');
            if ($this->editingCourseId) {
                $codeDupQ->where('id', '!=', $this->editingCourseId);
            }
            if ($codeDupQ->exists()) {
                $this->flashError = "Course code \"{$code}\" already exists in this curriculum for the same semester, year level, and type.";

                return;
            }
        }

        $now = now();
        $payload = [
            'program_id' => $this->selectedProgramId,
            'curriculum_id' => $this->selectedCurriculumId,
            'semester_id' => $semId,
            'year_level' => $yl,
            'course_type' => $ct,
            'course_code' => $code !== '' ? $code : null,
            'course_name' => $name,
            'updated_at' => $now,
        ];

        if ($this->editingCourseId) {
            DB::table('dcs_program_courses')
                ->where('id', $this->editingCourseId)
                ->where('program_id', $this->selectedProgramId)
                ->update($payload);
            $this->flashSuccess = "Updated course \"{$name}\".";
        } else {
            if (Schema::hasColumn('dcs_program_courses', 'school_year_id') && Schema::hasTable('dcs_school_years')) {
                $payload['school_year_id'] = DB::table('dcs_school_years')->where('is_active', true)->value('id')
                    ?? DB::table('dcs_school_years')->orderByDesc('id')->value('id');
            }
            $payload['created_at'] = $now;
            DB::table('dcs_program_courses')->insert($payload);
            $this->flashSuccess = "Added course \"{$name}\".";
        }

        $this->showCourseModal = false;
        $this->flashError = '';
        $this->flushCaches();
    }

    public function deleteCourse(int $courseId): void
    {
        $this->assertAuthorized();
        $this->assertOwnsProgram($this->selectedProgramId);

        $row = DB::table('dcs_program_courses')
            ->where('id', $courseId)
            ->where('program_id', $this->selectedProgramId)
            ->where('curriculum_id', $this->selectedCurriculumId)
            ->first();
        if (! $row) {
            return;
        }

        $refs = $this->courseRefCount($courseId);
        if ($refs > 0) {
            $this->flashError = "Cannot delete \"{$row->course_name}\" because {$refs} syllabus/DRF record(s) reference it. Keep it in this curriculum and create a new curriculum version for changed courses.";

            return;
        }

        if (Schema::hasColumn('dcs_program_courses', 'deleted_at')) {
            DB::table('dcs_program_courses')->where('id', $courseId)->update(['deleted_at' => now()]);
        } else {
            DB::table('dcs_program_courses')->where('id', $courseId)->delete();
        }

        $this->flushCaches();
        $this->flashError = '';
        $this->flashSuccess = "Removed unused course \"{$row->course_name}\".";
    }

    public function openBulkAdd(): void
    {
        $this->assertAuthorized();
        if ($this->selectedCurriculumId < 1) {
            $this->flashError = 'Create or select a curriculum version first.';

            return;
        }
        $this->bulkSemesterId = $this->filterSemesterId !== ''
            ? $this->filterSemesterId
            : (string) (DB::table('dcs_semesters')->orderBy('id')->value('id') ?? '');
        $this->bulkYearLevel = $this->filterYearLevel !== '' ? $this->filterYearLevel : '1st Year';
        $this->bulkRows = [
            ['type' => 'Major', 'code' => '', 'name' => ''],
        ];
        $this->bulkError = '';
        $this->flashError = '';
        $this->showBulkModal = true;
    }

    public function saveBulkCourses(?array $rows = null): void
    {
        $this->assertAuthorized();
        $this->assertOwnsProgram($this->selectedProgramId);

        if (is_array($rows)) {
            $this->bulkRows = array_values($rows);
        }

        $semId = (int) $this->bulkSemesterId;
        $yl = trim($this->bulkYearLevel);
        if ($this->selectedCurriculumId < 1 || $semId < 1 || $yl === '') {
            $this->bulkError = 'Curriculum, Semester, and Year Level are required.';

            return;
        }

        $allowedTypes = CourseTypeRules::ALL_TYPES;
        $validItems = [];
        $incompleteRows = [];

        foreach ($this->bulkRows as $idx => $row) {
            $ct = trim((string) ($row['type'] ?? 'Major'));
            $code = trim((string) ($row['code'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));

            if ($code === '' && $name === '') {
                continue; // ignore completely blank rows
            }

            if (! in_array($ct, $allowedTypes, true)) {
                $ct = 'Major';
            }

            if ($code === '' || $name === '') {
                $rowNum = $idx + 1;
                $missing = $code === '' ? 'Course Code' : 'Course Name';
                $incompleteRows[] = "Row #{$rowNum} (missing {$missing})";
                continue;
            }

            $validItems[] = [
                'type' => $ct,
                'code' => $code,
                'name' => $name,
            ];
        }

        if ($incompleteRows !== []) {
            $sample = implode(', ', array_slice($incompleteRows, 0, 4));
            $more = count($incompleteRows) > 4 ? ' (+' . (count($incompleteRows) - 4) . ' more)' : '';
            $this->bulkError = "Both Course Code and Course Name are required. Please complete: {$sample}{$more}.";

            return;
        }

        if ($validItems === []) {
            $this->bulkError = 'Enter at least one course with both a Course Code and Course Name.';

            return;
        }

        $added = 0;
        $skipped = 0;
        $addedCounts = [];
        $now = now();
        $hasSy = Schema::hasColumn('dcs_program_courses', 'school_year_id');
        $activeSyId = ($hasSy && Schema::hasTable('dcs_school_years'))
            ? (DB::table('dcs_school_years')->where('is_active', true)->value('id')
                ?? DB::table('dcs_school_years')->orderByDesc('id')->value('id'))
            : null;

        foreach ($validItems as $item) {
            $ct = $item['type'];
            $code = $item['code'];
            $name = $item['name'];

            $dupQ = DB::table('dcs_program_courses')
                ->where('program_id', $this->selectedProgramId)
                ->where('curriculum_id', $this->selectedCurriculumId)
                ->where('semester_id', $semId)
                ->where('year_level', $yl)
                ->where('course_type', $ct)
                ->whereRaw('LOWER(TRIM(course_name)) = ?', [mb_strtolower($name)]);
            SettingsRecycleHelper::applyNotDeleted($dupQ, 'dcs_program_courses');
            if ($dupQ->exists()) {
                $skipped++;
                continue;
            }

            $payload = [
                'program_id' => $this->selectedProgramId,
                'curriculum_id' => $this->selectedCurriculumId,
                'semester_id' => $semId,
                'year_level' => $yl,
                'course_type' => $ct,
                'course_code' => $code,
                'course_name' => $name,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if ($hasSy) {
                $payload['school_year_id'] = $activeSyId;
            }
            DB::table('dcs_program_courses')->insert($payload);
            $added++;
            $addedCounts[$ct] = ($addedCounts[$ct] ?? 0) + 1;
        }

        $addedByType = [];
        foreach (['Major', 'GE Courses', 'PE Courses', 'NSTP'] as $t) {
            if (! empty($addedCounts[$t])) {
                $addedByType[] = "{$addedCounts[$t]} {$t}";
            }
        }

        $this->showBulkModal = false;
        $this->bulkError = '';
        $this->flushCaches();
        $this->flashError = '';
        $breakdown = $addedByType !== [] ? ' (' . implode(', ', $addedByType) . ')' : '';
        $this->flashSuccess = "Added {$added} course(s){$breakdown}" . ($skipped > 0 ? " — {$skipped} duplicate skipped." : '.');
    }

    public function openBulkEdit(?string $yearLevel = null, ?int $semesterId = null, ?string $groupLabel = null): void
    {
        $this->assertAuthorized();
        $this->assertOwnsProgram($this->selectedProgramId);
        if ($this->selectedCurriculumId < 1) {
            $this->flashError = 'Select a curriculum version first.';

            return;
        }

        $cQ = DB::table('dcs_program_courses as pc')
            ->where('pc.program_id', $this->selectedProgramId)
            ->where('pc.curriculum_id', $this->selectedCurriculumId);
        SettingsRecycleHelper::applyNotDeleted($cQ, 'dcs_program_courses', 'pc');

        if ($yearLevel !== null) {
            $cQ->where('pc.year_level', $yearLevel);
        } elseif ($this->filterYearLevel !== '') {
            $cQ->where('pc.year_level', $this->filterYearLevel);
        }

        if ($semesterId !== null && $semesterId > 0) {
            $cQ->where('pc.semester_id', $semesterId);
        } elseif ($this->filterSemesterId !== '') {
            $cQ->where('pc.semester_id', (int) $this->filterSemesterId);
        }

        if ($yearLevel === null && $semesterId === null) {
            if ($this->filterCourseType !== '') {
                $cQ->where('pc.course_type', $this->filterCourseType);
            }
            if (trim($this->searchCourse) !== '') {
                $term = '%' . mb_strtolower(trim($this->searchCourse)) . '%';
                $cQ->where(function ($q) use ($term) {
                    $q->whereRaw('LOWER(pc.course_name) LIKE ?', [$term])
                      ->orWhereRaw('LOWER(COALESCE(pc.course_code, \'\')) LIKE ?', [$term]);
                });
            }
        }

        $rows = $cQ
            ->orderByRaw("CASE pc.year_level
                WHEN '1st Year' THEN 1
                WHEN '2nd Year' THEN 2
                WHEN '3rd Year' THEN 3
                WHEN '4th Year' THEN 4
                WHEN '5th Year' THEN 5
                ELSE 99 END")
            ->orderBy('pc.semester_id')
            ->orderBy('pc.course_type')
            ->orderBy('pc.course_code')
            ->orderBy('pc.course_name')
            ->get(['pc.id', 'pc.year_level', 'pc.semester_id', 'pc.course_type', 'pc.course_code', 'pc.course_name']);

        if ($rows->isEmpty()) {
            $this->flashError = 'No courses to edit for the current selection.';

            return;
        }

        $this->bulkEditRows = $rows->map(fn ($r) => [
            'id' => (int) $r->id,
            'year_level' => (string) ($r->year_level ?? '1st Year'),
            'semester_id' => (string) ($r->semester_id ?? ''),
            'type' => (string) ($r->course_type ?? 'Major'),
            'code' => (string) ($r->course_code ?? ''),
            'name' => (string) ($r->course_name ?? ''),
        ])->values()->all();

        $this->bulkEditTitle = $groupLabel ?: 'Bulk Edit Courses';
        $this->bulkEditError = '';
        $this->flashError = '';
        $this->showBulkEditModal = true;
    }

    public function saveBulkEditCourses(array $rows): void
    {
        $this->assertAuthorized();
        $this->assertOwnsProgram($this->selectedProgramId);

        $this->bulkEditRows = array_values($rows);
        if ($this->bulkEditRows === []) {
            $this->showBulkEditModal = false;

            return;
        }

        $allowedTypes = CourseTypeRules::ALL_TYPES;
        $allowedYears = CourseTypeRules::allYearLevels();
        $validSemIds = DB::table('dcs_semesters')->pluck('id')->map(fn ($v) => (int) $v)->all();

        $ids = array_values(array_unique(array_filter(array_map(fn ($r) => (int) ($r['id'] ?? 0), $this->bulkEditRows))));
        $existingMap = DB::table('dcs_program_courses')
            ->where('program_id', $this->selectedProgramId)
            ->where('curriculum_id', $this->selectedCurriculumId)
            ->whereIn('id', $ids)
            ->get(['id', 'year_level', 'semester_id', 'course_type', 'course_code', 'course_name'])
            ->keyBy('id');

        $errors = [];
        $updates = [];

        foreach ($this->bulkEditRows as $idx => $row) {
            $id = (int) ($row['id'] ?? 0);
            $orig = $existingMap->get($id);
            if (! $orig) {
                continue;
            }

            $yl = trim((string) ($row['year_level'] ?? ''));
            $semId = (int) ($row['semester_id'] ?? 0);
            $ct = trim((string) ($row['type'] ?? ''));
            $code = trim((string) ($row['code'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));

            $rowNum = $idx + 1;
            if (! in_array($yl, $allowedYears, true) || ! in_array($semId, $validSemIds, true) || ! in_array($ct, $allowedTypes, true)) {
                $errors[] = "Row #{$rowNum} has invalid Year Level, Semester, or Course Type";
                continue;
            }
            if ($code === '' || $name === '') {
                $missing = $code === '' ? 'Course Code' : 'Course Name';
                $errors[] = "Row #{$rowNum} (missing {$missing})";
                continue;
            }

            $changed = (string) ($orig->year_level ?? '') !== $yl
                || (int) ($orig->semester_id ?? 0) !== $semId
                || (string) ($orig->course_type ?? '') !== $ct
                || (string) ($orig->course_code ?? '') !== $code
                || (string) ($orig->course_name ?? '') !== $name;

            if ($changed) {
                $updates[$id] = [
                    'year_level' => $yl,
                    'semester_id' => $semId,
                    'course_type' => $ct,
                    'course_code' => $code,
                    'course_name' => $name,
                ];
            }
        }

        if ($errors !== []) {
            $sample = implode(', ', array_slice($errors, 0, 4));
            $more = count($errors) > 4 ? ' (+' . (count($errors) - 4) . ' more)' : '';
            $this->bulkEditError = "Please fix before saving: {$sample}{$more}.";

            return;
        }

        $now = now();
        $updatedCount = 0;
        DB::transaction(function () use ($updates, $now, &$updatedCount) {
            foreach ($updates as $id => $payload) {
                $payload['updated_at'] = $now;
                DB::table('dcs_program_courses')
                    ->where('id', $id)
                    ->where('program_id', $this->selectedProgramId)
                    ->where('curriculum_id', $this->selectedCurriculumId)
                    ->update($payload);
                $updatedCount++;
            }
        });

        $this->showBulkEditModal = false;
        $this->bulkEditError = '';
        $this->flushCaches();
        $this->flashError = '';
        $this->flashSuccess = $updatedCount > 0
            ? "Updated {$updatedCount} course(s)."
            : 'No changes detected.';
    }

    public function addEquivalency(): void
    {
        $this->assertAuthorized();
        $this->assertOwnsProgram($this->selectedProgramId);

        $oldId = (int) $this->equivOldCourseId;
        $newId = (int) $this->equivNewCourseId;
        if ($oldId < 1 || $newId < 1) {
            $this->flashError = 'Select both the old course and the equivalent new course.';

            return;
        }
        if ($oldId === $newId) {
            $this->flashError = 'Old course and new course cannot be the same row.';

            return;
        }

        $validCount = DB::table('dcs_program_courses')
            ->where('program_id', $this->selectedProgramId)
            ->whereIn('id', [$oldId, $newId])
            ->count();
        if ($validCount < 2) {
            $this->flashError = 'Both courses must belong to the selected program.';

            return;
        }

        $exists = DB::table('dcs_course_equivalencies')
            ->where('old_course_id', $oldId)
            ->where('new_course_id', $newId)
            ->exists();
        if ($exists) {
            $this->flashError = 'That course equivalency mapping already exists.';

            return;
        }

        DB::table('dcs_course_equivalencies')->insert([
            'program_id' => $this->selectedProgramId,
            'old_course_id' => $oldId,
            'new_course_id' => $newId,
            'remarks' => trim($this->equivRemarks) ?: null,
            'created_by' => auth()->id(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->equivOldCourseId = '';
        $this->equivNewCourseId = '';
        $this->equivRemarks = '';
        $this->flashError = '';
        $this->flashSuccess = 'Course equivalency added.';
    }

    public function deleteEquivalency(int $id): void
    {
        $this->assertAuthorized();
        $this->assertOwnsProgram($this->selectedProgramId);

        DB::table('dcs_course_equivalencies')
            ->where('id', $id)
            ->where('program_id', $this->selectedProgramId)
            ->delete();

        $this->flashError = '';
        $this->flashSuccess = 'Removed course equivalency.';
    }

    public function with(): array
    {
        $programs = $this->collegePrograms();
        $curricula = $this->programCurricula($this->selectedProgramId);

        // Course counts per curriculum
        $courseCountsByCurriculum = [];
        if ($curricula->isNotEmpty()) {
            $cntQ = DB::table('dcs_program_courses')
                ->where('program_id', $this->selectedProgramId)
                ->whereIn('curriculum_id', $curricula->pluck('id')->all());
            SettingsRecycleHelper::applyNotDeleted($cntQ, 'dcs_program_courses');
            $courseCountsByCurriculum = $cntQ
                ->selectRaw('curriculum_id, COUNT(*) as total')
                ->groupBy('curriculum_id')
                ->pluck('total', 'curriculum_id')
                ->map(fn ($v) => (int) $v)
                ->all();
        }

        $semesters = DB::table('dcs_semesters')->orderBy('id')->get(['id', 'semester_name']);
        $yearLevels = CourseTypeRules::allYearLevels();
        $courseTypes = CourseTypeRules::ALL_TYPES;

        $courses = collect();
        if ($this->selectedProgramId > 0 && $this->selectedCurriculumId > 0) {
            $cQ = DB::table('dcs_program_courses as pc')
                ->leftJoin('dcs_semesters as s', 's.id', '=', 'pc.semester_id')
                ->where('pc.program_id', $this->selectedProgramId)
                ->where('pc.curriculum_id', $this->selectedCurriculumId);
            SettingsRecycleHelper::applyNotDeleted($cQ, 'dcs_program_courses', 'pc');

            if ($this->filterSemesterId !== '') {
                $cQ->where('pc.semester_id', (int) $this->filterSemesterId);
            }
            if ($this->filterYearLevel !== '') {
                $cQ->where('pc.year_level', $this->filterYearLevel);
            }
            if ($this->filterCourseType !== '') {
                $cQ->where('pc.course_type', $this->filterCourseType);
            }
            if (trim($this->searchCourse) !== '') {
                $term = '%' . mb_strtolower(trim($this->searchCourse)) . '%';
                $cQ->where(function ($q) use ($term) {
                    $q->whereRaw('LOWER(pc.course_name) LIKE ?', [$term])
                      ->orWhereRaw('LOWER(COALESCE(pc.course_code, \'\')) LIKE ?', [$term]);
                });
            }

            $courses = $cQ
                ->orderByRaw("CASE pc.year_level
                    WHEN '1st Year' THEN 1
                    WHEN '2nd Year' THEN 2
                    WHEN '3rd Year' THEN 3
                    WHEN '4th Year' THEN 4
                    WHEN '5th Year' THEN 5
                    ELSE 99 END")
                ->orderBy('pc.semester_id')
                ->orderBy('pc.course_type')
                ->orderBy('pc.course_code')
                ->orderBy('pc.course_name')
                ->get([
                    'pc.id',
                    'pc.course_code',
                    'pc.course_name',
                    'pc.year_level',
                    'pc.course_type',
                    'pc.semester_id',
                    's.semester_name',
                ]);
        }

        // Equivalencies list & course dropdowns by curriculum
        $equivalencies = collect();
        $oldCurrCourses = collect();
        $newCurrCourses = collect();
        if ($this->selectedProgramId > 0 && Schema::hasTable('dcs_course_equivalencies')) {
            $equivalencies = DB::table('dcs_course_equivalencies as e')
                ->join('dcs_program_courses as oc', 'oc.id', '=', 'e.old_course_id')
                ->join('dcs_program_courses as nc', 'nc.id', '=', 'e.new_course_id')
                ->leftJoin('dcs_program_curricula as ocur', 'ocur.id', '=', 'oc.curriculum_id')
                ->leftJoin('dcs_program_curricula as ncur', 'ncur.id', '=', 'nc.curriculum_id')
                ->where('e.program_id', $this->selectedProgramId)
                ->orderByDesc('e.id')
                ->get([
                    'e.id',
                    'e.remarks',
                    'oc.course_code as old_code',
                    'oc.course_name as old_name',
                    'ocur.curriculum_name as old_curriculum',
                    'nc.course_code as new_code',
                    'nc.course_name as new_name',
                    'ncur.curriculum_name as new_curriculum',
                ]);

            if ($this->equivOldCurriculumId !== '') {
                $q = DB::table('dcs_program_courses')
                    ->where('program_id', $this->selectedProgramId)
                    ->where('curriculum_id', (int) $this->equivOldCurriculumId)
                    ->orderBy('course_code')->orderBy('course_name');
                SettingsRecycleHelper::applyNotDeleted($q, 'dcs_program_courses');
                $oldCurrCourses = $q->get(['id', 'course_code', 'course_name', 'year_level']);
            }
            if ($this->equivNewCurriculumId !== '') {
                $q = DB::table('dcs_program_courses')
                    ->where('program_id', $this->selectedProgramId)
                    ->where('curriculum_id', (int) $this->equivNewCurriculumId)
                    ->orderBy('course_code')->orderBy('course_name');
                SettingsRecycleHelper::applyNotDeleted($q, 'dcs_program_courses');
                $newCurrCourses = $q->get(['id', 'course_code', 'course_name', 'year_level']);
            }
        }

        $selectedCurriculum = $curricula->firstWhere('id', $this->selectedCurriculumId);

        $activeSyRow = Schema::hasTable('dcs_school_years')
            ? (Schema::hasColumn('dcs_school_years', 'is_active')
                ? DB::table('dcs_school_years')->where('is_active', true)->first(['id', 'school_year'])
                : null) ?? DB::table('dcs_school_years')->orderByDesc('id')->first(['id', 'school_year'])
            : null;
        $activeSyLabel = (string) ($activeSyRow->school_year ?? '');
        $activeSyStart = \App\Helpers\CurriculumCohortHelper::parseSchoolYearStart($activeSyLabel);
        $activeCurriculaArr = $curricula
            ->filter(fn ($c) => ($c->status ?? 'active') === 'active')
            ->map(fn ($c) => [
                'id' => (int) $c->id,
                'effective_year' => $c->effective_year !== null ? (int) $c->effective_year : null,
                'status' => (string) ($c->status ?: 'active'),
            ])->values()->all();
        $cohortYearMap = \App\Helpers\CurriculumCohortHelper::activeYearLevelsByCurriculum($activeCurriculaArr, $activeSyStart);
        $cohortServingByCurriculum = [];
        foreach ($cohortYearMap as $cId => $levels) {
            $cohortServingByCurriculum[$cId] = \App\Helpers\CurriculumCohortHelper::formatYearLevels($levels);
        }

        $copySourceCurricula = collect();
        $copySourceCourseCounts = [];
        $copySourceCourses = collect();
        if ($this->showCurriculumModal && ! $this->editingCurriculumId) {
            $copyPid = (int) ($this->currCopyProgramId ?: $this->selectedProgramId);
            if ($copyPid > 0) {
                $copySourceCurricula = $this->programCurricula($copyPid);
                if ($copySourceCurricula->isNotEmpty()) {
                    $cCntQ = DB::table('dcs_program_courses')
                        ->where('program_id', $copyPid)
                        ->whereIn('curriculum_id', $copySourceCurricula->pluck('id')->all());
                    SettingsRecycleHelper::applyNotDeleted($cCntQ, 'dcs_program_courses');
                    $copySourceCourseCounts = $cCntQ
                        ->selectRaw('curriculum_id, COUNT(*) as total')
                        ->groupBy('curriculum_id')
                        ->pluck('total', 'curriculum_id')
                        ->map(fn ($v) => (int) $v)
                        ->all();
                }
                $copyCid = (int) $this->currCopyFromId;
                if ($copyCid > 0) {
                    $copySourceCourses = $this->loadCopySourceCourses($copyPid, $copyCid);
                }
            }
        }

        return [
            'colleges' => $this->isAdminMode ? $this->allColleges() : collect(),
            'programs' => $programs,
            'curricula' => $curricula,
            'selectedCurriculum' => $selectedCurriculum,
            'courseCountsByCurriculum' => $courseCountsByCurriculum,
            'copySourceCurricula' => $copySourceCurricula,
            'copySourceCourseCounts' => $copySourceCourseCounts,
            'copySourceCourses' => $copySourceCourses,
            'activeSyLabel' => $activeSyLabel,
            'cohortServingByCurriculum' => $cohortServingByCurriculum,
            'semesters' => $semesters,
            'yearLevels' => $yearLevels,
            'courseTypes' => $courseTypes,
            'courses' => $courses,
            'equivalencies' => $equivalencies,
            'oldCurrCourses' => $oldCurrCourses,
            'newCurrCourses' => $newCurrCourses,
        ];
    }
}; ?>

<div>
<div class="ofi-page">
<div class="ofi-inner ofi-inner-wide ofi-cur-shell">
    <header class="ofi-cur-hdr">
        <div class="ofi-cur-hdr-main">
            <h1>Curriculum Versions &amp; Course Catalog</h1>
            <p class="ofi-cur-sub">
                @if($isAdminMode)
                    Admin DCS — manage current and previous-year curricula and courses across all colleges.
                    Add historical curricula from earlier years so you can register past curricula and courses accurately.
                @else
                    Scoped to <strong>{{ $collegeCode ? $collegeCode . ' — ' : '' }}{{ $collegeName }}</strong>.
                    Never overwrite course names for a new curriculum — create a new curriculum version and copy from the old one.
                @endif
            </p>
        </div>
        @if($isAdminMode && $colleges->isNotEmpty())
            <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                <label for="adminDcsCollegeSelect" style="font-size:12px;font-weight:700;color:#475569;white-space:nowrap;">
                    <i class="fa-solid fa-building-columns"></i> College:
                </label>
                <select
                    id="adminDcsCollegeSelect"
                    class="ofi-cur-select"
                    style="min-width:240px;max-width:340px;"
                    wire:change="selectCollege($event.target.value)"
                >
                    @foreach($colleges as $col)
                        <option value="{{ (int) $col->id }}" @selected($collegeId === (int) $col->id)>
                            {{ $col->college_code ? $col->college_code . ' — ' : '' }}{{ $col->college_name }}
                        </option>
                    @endforeach
                </select>
            </div>
        @else
            <div class="ofi-cur-college-pill">
                <i class="fa-solid fa-building-columns"></i>
                <span>{{ $collegeCode ?: $collegeName }}</span>
            </div>
        @endif
    </header>

    @if($flashSuccess !== '')
        <div class="ofi-cur-alert is-ok">
            <i class="fa-solid fa-circle-check"></i>
            <span>{{ $flashSuccess }}</span>
        </div>
    @endif
    @if($flashError !== '')
        <div class="ofi-cur-alert is-err">
            <i class="fa-solid fa-triangle-exclamation"></i>
            <span>{{ $flashError }}</span>
        </div>
    @endif

    @if($programs->isEmpty())
        <div class="ofi-cur-empty-card">
            <i class="fa-solid fa-graduation-cap"></i>
            <h3>No Programs Configured Yet</h3>
            <p>Ask the System Administrator to add academic programs under <strong>{{ $collegeName }}</strong> in Admin Console → DCS Settings.</p>
        </div>
    @else
        {{-- Program Tabs --}}
        <div class="ofi-cur-prog-bar" role="tablist" aria-label="College Programs">
            @foreach($programs as $prog)
                <button
                    type="button"
                    class="ofi-cur-prog-chip {{ $selectedProgramId === (int) $prog->id ? 'is-active' : '' }}"
                    wire:click="selectProgram({{ (int) $prog->id }})"
                    title="{{ $prog->program_name }}"
                >
                    <span class="ofi-cur-prog-code">{{ $prog->program_code ?: $prog->program_name }}</span>
                    @if($prog->program_code && $prog->program_name)
                        <span class="ofi-cur-prog-name">{{ $prog->program_name }}</span>
                    @endif
                </button>
            @endforeach
        </div>

        {{-- Sub-tab switcher --}}
        <div class="ofi-cur-subtabs">
            <button
                type="button"
                class="ofi-cur-subtab {{ $activeSubTab === 'courses' ? 'is-active' : '' }}"
                wire:click="$set('activeSubTab', 'courses')"
            >
                <i class="fa-solid fa-layer-group"></i> Curriculum Versions &amp; Courses
            </button>
            <button
                type="button"
                class="ofi-cur-subtab {{ $activeSubTab === 'equivalencies' ? 'is-active' : '' }}"
                wire:click="$set('activeSubTab', 'equivalencies')"
            >
                <i class="fa-solid fa-right-left"></i> Course Equivalencies (Shifters / Transferees)
                @if($equivalencies->count() > 0)
                    <span class="ofi-cur-badge">{{ $equivalencies->count() }}</span>
                @endif
            </button>
        </div>

        @if($activeSubTab === 'courses')
            {{-- Curriculum Version Strip --}}
            <section class="ofi-cur-card">
                <div class="ofi-cur-card-head">
                    <div>
                        <h2>Curriculum Versions</h2>
                        <p>Each curriculum version holds its own courses. Old versions stay in the database for 2nd–4th year and irregular students.</p>
                    </div>
                    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;">
                        <button type="button" class="ofi-cur-btn is-secondary" wire:click="openCreateCurriculum(true)" title="Add a historical curriculum from an earlier year (e.g. 2018–2025)">
                            <i class="fa-solid fa-clock-rotate-left"></i> Add Previous-Year Curriculum
                        </button>
                        <button type="button" class="ofi-cur-btn is-primary" wire:click="openCreateCurriculum(false)">
                            <i class="fa-solid fa-plus"></i> New Curriculum Version
                        </button>
                    </div>
                </div>

                @if($curricula->isEmpty())
                    <div class="ofi-cur-inline-empty">
                        <div class="ofi-cur-empty-ico"><i class="fa-solid fa-layer-group"></i></div>
                        <div class="ofi-cur-empty-title">No curriculum versions yet for this program</div>
                        <p class="ofi-cur-empty-desc">Create a current or previous-year curriculum version (e.g. <em>BSIT Curriculum 2018</em> or <em>BSIT Curriculum {{ date('Y') }}</em>) to organize courses by year level and semester.</p>
                        <div style="display:flex;align-items:center;justify-content:center;gap:8px;flex-wrap:wrap;">
                            <button type="button" class="ofi-cur-btn is-secondary" wire:click="openCreateCurriculum(true)">
                                <i class="fa-solid fa-clock-rotate-left"></i> Add Previous-Year Curriculum
                            </button>
                            <button type="button" class="ofi-cur-btn is-primary" wire:click="openCreateCurriculum(false)">
                                <i class="fa-solid fa-plus"></i> New Curriculum Version
                            </button>
                        </div>
                    </div>
                @else
                    <div class="ofi-cur-version-grid">
                        @foreach($curricula as $cur)
                            @php
                                $isSelected = $selectedCurriculumId === (int) $cur->id;
                                $cnt = $courseCountsByCurriculum[(int) $cur->id] ?? 0;
                                $isPhasedOut = ($cur->status ?? 'active') === 'phased_out';
                            @endphp
                            <div
                                class="ofi-cur-version-card {{ $isSelected ? 'is-selected' : '' }} {{ $isPhasedOut ? 'is-phased-out' : '' }}"
                                wire:click="selectCurriculum({{ (int) $cur->id }})"
                            >
                                <div class="ofi-cur-version-top">
                                    <strong>{{ $cur->curriculum_name }}</strong>
                                    <div class="ofi-cur-version-badges">
                                        @if($cur->is_default_for_new)
                                            <span class="ofi-cur-pill is-default"><i class="fa-solid fa-star"></i> Default</span>
                                        @endif
                                        <span class="ofi-cur-pill {{ $isPhasedOut ? 'is-muted' : 'is-active' }}">
                                            {{ $isPhasedOut ? 'Phased Out' : 'Active' }}
                                        </span>
                                    </div>
                                </div>
                                <div class="ofi-cur-version-meta">
                                    @if($cur->effective_year)
                                        <span>Effective {{ $cur->effective_year }}</span>
                                        <span>&bull;</span>
                                    @endif
                                    <span>{{ $cnt }} {{ $cnt === 1 ? 'course' : 'courses' }}</span>
                                </div>
                                @if(! $isPhasedOut && $activeSyLabel !== '' && array_key_exists((int) $cur->id, $cohortServingByCurriculum))
                                    @php $servingLbl = $cohortServingByCurriculum[(int) $cur->id]; @endphp
                                    <div class="ofi-cur-cohort-line {{ $servingLbl === '' ? 'is-done' : '' }}">
                                        <i class="fa-solid {{ $servingLbl === '' ? 'fa-box-archive' : 'fa-users' }}"></i>
                                        @if($servingLbl !== '')
                                            <span>Serving <strong>{{ $servingLbl }}</strong> (S/Y {{ $activeSyLabel }})</span>
                                        @else
                                            <span>All cohorts graduated for S/Y {{ $activeSyLabel }} — auto-excluded</span>
                                        @endif
                                    </div>
                                @endif
                                <div class="ofi-cur-version-actions" wire:click.stop>
                                    <button type="button" class="ofi-cur-mini-btn" wire:click="openEditCurriculum({{ (int) $cur->id }})" title="Edit curriculum details">
                                        <i class="fa-solid fa-pen"></i> Edit
                                    </button>
                                    @if(! $isPhasedOut && ! $cur->is_default_for_new)
                                        <button type="button" class="ofi-cur-mini-btn" wire:click="setDefaultCurriculum({{ (int) $cur->id }})" title="Set as default for new students">
                                            <i class="fa-regular fa-star"></i> Set Default
                                        </button>
                                    @endif
                                    <button type="button" class="ofi-cur-mini-btn" wire:click="toggleCurriculumStatus({{ (int) $cur->id }})">
                                        <i class="fa-solid {{ $isPhasedOut ? 'fa-rotate-left' : 'fa-box-archive' }}"></i>
                                        {{ $isPhasedOut ? 'Reactivate' : 'Phase Out' }}
                                    </button>
                                    <button
                                        type="button"
                                        class="ofi-cur-mini-btn is-danger"
                                        wire:click="askConfirm('deleteCurriculum', {{ (int) $cur->id }}, {{ \Illuminate\Support\Js::from($cur->curriculum_name) }})"
                                        title="Delete curriculum version"
                                    >
                                        <i class="fa-solid fa-trash"></i>
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            {{-- Courses Table for Selected Curriculum --}}
            @if($selectedCurriculum)
                <section class="ofi-cur-card">
                    <div class="ofi-cur-card-head">
                        <div>
                            <h2>Courses in {{ $selectedCurriculum->curriculum_name }}</h2>
                            <p>Showing {{ $courses->count() }} course(s) in this curriculum version.</p>
                        </div>
                        <div class="ofi-cur-head-actions">
                            @if($courses->isNotEmpty())
                                <button type="button" class="ofi-cur-btn is-secondary" wire:click="openBulkEdit">
                                    <i class="fa-solid fa-pen-to-square"></i> Bulk Edit
                                </button>
                            @endif
                            <button type="button" class="ofi-cur-btn is-secondary" wire:click="openBulkAdd">
                                <i class="fa-solid fa-list-check"></i> Bulk Add Courses
                            </button>
                            <button type="button" class="ofi-cur-btn is-primary" wire:click="openAddCourse">
                                <i class="fa-solid fa-plus"></i> Add Course
                            </button>
                        </div>
                    </div>

                    <div class="ofi-cur-filters">
                        <input
                            type="search"
                            wire:model.live.debounce.250ms="searchCourse"
                            placeholder="Search course code or name…"
                            class="ofi-cur-input"
                        >
                        <select wire:model.live="filterSemesterId" class="ofi-cur-select">
                            <option value="">All Semesters</option>
                            @foreach($semesters as $sem)
                                <option value="{{ $sem->id }}">{{ $sem->semester_name }}</option>
                            @endforeach
                        </select>
                        <select wire:model.live="filterYearLevel" class="ofi-cur-select">
                            <option value="">All Year Levels</option>
                            @foreach($yearLevels as $yl)
                                <option value="{{ $yl }}">{{ $yl }}</option>
                            @endforeach
                        </select>
                        <select wire:model.live="filterCourseType" class="ofi-cur-select">
                            <option value="">All Course Types</option>
                            @foreach($courseTypes as $ct)
                                <option value="{{ $ct }}">{{ $ct }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="ofi-cur-table-wrap">
                        <table class="ofi-cur-table">
                            <thead>
                                <tr>
                                    <th style="width:140px;">Course Type</th>
                                    <th style="width:170px;">Course Code</th>
                                    <th>Course Name</th>
                                    <th style="width:120px;text-align:right;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @php
                                    $groupedCourses = $courses->groupBy(function ($c) {
                                        return ($c->year_level ?: 'Unassigned') . '||' . ((int) ($c->semester_id ?? 0)) . '||' . ($c->semester_name ?: 'No Semester');
                                    });
                                @endphp
                                @forelse($groupedCourses as $groupKey => $groupItems)
                                    @php
                                        [$gYear, $gSemId, $gSemName] = array_pad(explode('||', $groupKey, 3), 3, '');
                                        $gLabel = trim($gYear . ', ' . $gSemName, ', ');
                                    @endphp
                                    <tr class="ofi-cur-group-row" wire:key="course-grp-{{ md5($groupKey) }}">
                                        <td colspan="4">
                                            <div class="ofi-cur-group-bar">
                                                <div class="ofi-cur-group-left">
                                                    <span class="ofi-cur-group-title">
                                                        <i class="fa-solid fa-graduation-cap"></i>
                                                        {{ $gLabel }}
                                                    </span>
                                                    <span class="ofi-cur-group-count">{{ $groupItems->count() }} {{ $groupItems->count() === 1 ? 'course' : 'courses' }}</span>
                                                </div>
                                                <button
                                                    type="button"
                                                    class="ofi-cur-group-edit-btn"
                                                    wire:click="openBulkEdit({{ \Illuminate\Support\Js::from($gYear) }}, {{ (int) $gSemId }}, {{ \Illuminate\Support\Js::from('Bulk Edit — ' . $gLabel) }})"
                                                >
                                                    <i class="fa-solid fa-pen-to-square"></i> Bulk edit group
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                    @foreach($groupItems as $c)
                                        @php
                                            $ctClass = match ($c->course_type ?? '') {
                                                'Major' => 'is-major',
                                                'GE Courses' => 'is-ge',
                                                'PE Courses' => 'is-pe',
                                                'NSTP' => 'is-nstp',
                                                default => '',
                                            };
                                        @endphp
                                        <tr wire:key="course-row-{{ $c->id }}">
                                            <td><span class="ofi-cur-type-pill {{ $ctClass }}">{{ $c->course_type ?: '—' }}</span></td>
                                            <td class="ofi-cur-code">{{ $c->course_code ?: '—' }}</td>
                                            <td><strong>{{ $c->course_name }}</strong></td>
                                            <td style="text-align:right;white-space:nowrap;">
                                                <button type="button" class="ofi-cur-mini-btn" wire:click="openEditCourse({{ (int) $c->id }})">
                                                    <i class="fa-solid fa-pen"></i>
                                                </button>
                                                <button
                                                    type="button"
                                                    class="ofi-cur-mini-btn is-danger"
                                                    wire:click="askConfirm('deleteCourse', {{ (int) $c->id }}, {{ \Illuminate\Support\Js::from(($c->course_code ? $c->course_code . ' — ' : '') . $c->course_name) }})"
                                                    title="Remove course"
                                                >
                                                    <i class="fa-solid fa-trash"></i>
                                                </button>
                                            </td>
                                        </tr>
                                    @endforeach
                                @empty
                                    <tr>
                                        <td colspan="4" class="ofi-cur-td-empty">
                                            No courses found for this filter. Click <strong>Add Course</strong> or <strong>Bulk Add Courses</strong>.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif
        @else
            {{-- Course Equivalencies Tab --}}
            <section class="ofi-cur-card">
                <div class="ofi-cur-card-head">
                    <div>
                        <h2>Course Equivalencies (Shifters &amp; Transferees)</h2>
                        <p>Map courses from an older curriculum to their equivalent courses in a newer curriculum (e.g. Old IT 101 = New CCS 101).</p>
                    </div>
                </div>

                <div class="ofi-cur-equiv-form">
                    <div class="ofi-cur-field">
                        <label>Old Curriculum</label>
                        <select wire:model.live="equivOldCurriculumId" class="ofi-cur-select">
                            <option value="">Select old curriculum…</option>
                            @foreach($curricula as $cur)
                                <option value="{{ $cur->id }}">{{ $cur->curriculum_name }} ({{ $cur->status === 'phased_out' ? 'Phased Out' : 'Active' }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="ofi-cur-field">
                        <label>Old Course</label>
                        <select wire:model.live="equivOldCourseId" class="ofi-cur-select" @disabled($equivOldCurriculumId === '')>
                            <option value="">Select old course…</option>
                            @foreach($oldCurrCourses as $oc)
                                <option value="{{ $oc->id }}">{{ $oc->course_code ? $oc->course_code . ' — ' : '' }}{{ $oc->course_name }} ({{ $oc->year_level }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="ofi-cur-field">
                        <label>New Curriculum</label>
                        <select wire:model.live="equivNewCurriculumId" class="ofi-cur-select">
                            <option value="">Select new curriculum…</option>
                            @foreach($curricula as $cur)
                                <option value="{{ $cur->id }}">{{ $cur->curriculum_name }} ({{ $cur->status === 'phased_out' ? 'Phased Out' : 'Active' }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="ofi-cur-field">
                        <label>Equivalent New Course</label>
                        <select wire:model.live="equivNewCourseId" class="ofi-cur-select" @disabled($equivNewCurriculumId === '')>
                            <option value="">Select new course…</option>
                            @foreach($newCurrCourses as $nc)
                                <option value="{{ $nc->id }}">{{ $nc->course_code ? $nc->course_code . ' — ' : '' }}{{ $nc->course_name }} ({{ $nc->year_level }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="ofi-cur-field" style="grid-column: 1 / -1;">
                        <label>Remarks (optional)</label>
                        <div style="display:flex;gap:10px;">
                            <input type="text" wire:model="equivRemarks" class="ofi-cur-input" placeholder="e.g. Equivalent for shifters and transferees" style="flex:1;">
                            <button type="button" class="ofi-cur-btn is-primary" wire:click="addEquivalency">
                                <i class="fa-solid fa-link"></i> Add Mapping
                            </button>
                        </div>
                    </div>
                </div>

                <div class="ofi-cur-table-wrap" style="margin-top:16px;">
                    <table class="ofi-cur-table">
                        <thead>
                            <tr>
                                <th>Old Course (Old Curriculum)</th>
                                <th style="width:40px;text-align:center;">&rarr;</th>
                                <th>Equivalent New Course (New Curriculum)</th>
                                <th>Remarks</th>
                                <th style="width:70px;text-align:right;">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($equivalencies as $eq)
                                <tr wire:key="eq-row-{{ $eq->id }}">
                                    <td>
                                        <strong>{{ $eq->old_code ? $eq->old_code . ' — ' : '' }}{{ $eq->old_name }}</strong>
                                        <div class="ofi-cur-muted-sm">{{ $eq->old_curriculum }}</div>
                                    </td>
                                    <td style="text-align:center;color:#0d2a7a;font-weight:700;">=</td>
                                    <td>
                                        <strong>{{ $eq->new_code ? $eq->new_code . ' — ' : '' }}{{ $eq->new_name }}</strong>
                                        <div class="ofi-cur-muted-sm">{{ $eq->new_curriculum }}</div>
                                    </td>
                                    <td>{{ $eq->remarks ?: '—' }}</td>
                                    <td style="text-align:right;">
                                        <button
                                            type="button"
                                            class="ofi-cur-mini-btn is-danger"
                                            wire:click="askConfirm('deleteEquivalency', {{ (int) $eq->id }}, {{ \Illuminate\Support\Js::from(($eq->old_code ?: $eq->old_name) . ' = ' . ($eq->new_code ?: $eq->new_name)) }})"
                                            title="Remove equivalency mapping"
                                        >
                                            <i class="fa-solid fa-trash"></i>
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="ofi-cur-td-empty">No course equivalencies mapped yet for this program.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    @endif
</div>
</div>

    {{-- Modal: Create / Edit Curriculum Version --}}
    @if($showCurriculumModal)
        @php
            $copyCoursesSeed = $copySourceCourses->map(fn ($c) => [
                'id' => (int) $c->id,
                'code' => (string) ($c->course_code ?? ''),
                'name' => (string) ($c->course_name ?? ''),
                'year' => (string) ($c->year_level ?: 'Unassigned'),
                'sem' => (string) ($c->semester_name ?: 'No Semester'),
                'type' => (string) ($c->course_type ?: 'Major'),
                'groupKey' => ($c->year_level ?: 'Unassigned') . ', ' . ($c->semester_name ?: 'No Semester'),
            ])->values()->all();
            $copySelectedSeed = array_values(array_map('intval', $currCopyCourseIds));
        @endphp
        <div
            class="ofi-cur-modal-backdrop"
            wire:click.self="$set('showCurriculumModal', false)"
            wire:key="curr-modal-{{ $editingCurriculumId ? 'edit-' . $editingCurriculumId : 'new-' . $currCopyProgramId . '-' . $currCopyFromId }}"
            x-data="{
                allCourses: @js($copyCoursesSeed),
                selectedIds: @js($copySelectedSeed),
                search: '',
                filteredCourses() {
                    const q = this.search.trim().toLowerCase();
                    if (!q) return this.allCourses;
                    return this.allCourses.filter(c =>
                        c.code.toLowerCase().includes(q)
                        || c.name.toLowerCase().includes(q)
                        || c.type.toLowerCase().includes(q)
                        || c.groupKey.toLowerCase().includes(q)
                    );
                },
                groupedFiltered() {
                    const map = new Map();
                    this.filteredCourses().forEach(c => {
                        if (!map.has(c.groupKey)) map.set(c.groupKey, []);
                        map.get(c.groupKey).push(c);
                    });
                    return Array.from(map.entries()).map(([label, items]) => ({ label, items }));
                },
                isSelected(id) {
                    return this.selectedIds.includes(id);
                },
                toggleOne(id) {
                    const idx = this.selectedIds.indexOf(id);
                    if (idx === -1) this.selectedIds.push(id);
                    else this.selectedIds.splice(idx, 1);
                },
                isGroupAllSelected(items) {
                    return items.length > 0 && items.every(c => this.selectedIds.includes(c.id));
                },
                toggleGroup(items) {
                    if (this.isGroupAllSelected(items)) {
                        const rm = new Set(items.map(c => c.id));
                        this.selectedIds = this.selectedIds.filter(id => !rm.has(id));
                    } else {
                        items.forEach(c => {
                            if (!this.selectedIds.includes(c.id)) this.selectedIds.push(c.id);
                        });
                    }
                },
                selectAllVisible() {
                    this.filteredCourses().forEach(c => {
                        if (!this.selectedIds.includes(c.id)) this.selectedIds.push(c.id);
                    });
                },
                clearVisible() {
                    const rm = new Set(this.filteredCourses().map(c => c.id));
                    this.selectedIds = this.selectedIds.filter(id => !rm.has(id));
                }
            }"
        >
            <div class="ofi-cur-modal {{ $editingCurriculumId ? '' : 'ofi-cur-modal-wide' }}">
                <div class="ofi-cur-modal-head">
                    <div>
                        <h3>{{ $editingCurriculumId ? 'Edit Curriculum Version' : 'New Curriculum Version' }}</h3>
                        @if(! $editingCurriculumId)
                            <p class="ofi-cur-modal-sub">Create a new curriculum version and optionally pick which courses to copy from any program in your college.</p>
                        @endif
                    </div>
                    <button type="button" class="ofi-cur-modal-close" wire:click="$set('showCurriculumModal', false)">&times;</button>
                </div>
                <div class="ofi-cur-modal-body">
                    <div class="ofi-cur-grid-2">
                        <div class="ofi-cur-field">
                            <label>Curriculum Name <span class="ofi-req">*</span></label>
                            <input type="text" wire:model="currName" class="ofi-cur-input" placeholder="e.g. BSIT Curriculum 2018">
                        </div>
                        <div class="ofi-cur-field">
                            <label>Effective Year</label>
                            <input type="number" wire:model="currEffectiveYear" class="ofi-cur-input" placeholder="e.g. 2018 or {{ date('Y') }}" min="1950" max="2100">
                            <span style="font-size:11px;color:#64748b;margin-top:3px;display:block;">Enter any current or previous year (1950–2100) to register historical curricula.</span>
                        </div>
                    </div>

                    <div class="ofi-cur-field">
                        <label>Status</label>
                        <select wire:model.live="currStatus" class="ofi-cur-select">
                            <option value="active">Active (current or ongoing cohort)</option>
                            <option value="phased_out">Phased Out / Historical (previous years)</option>
                        </select>
                    </div>

                    @if(! $editingCurriculumId)
                        <div class="ofi-cur-copy-panel">
                            <div class="ofi-cur-copy-panel-head">
                                <span class="ofi-cur-copy-title"><i class="fa-solid fa-copy"></i> Copy Courses From Existing Curriculum (optional)</span>
                                <span class="ofi-cur-copy-sub">Old curriculum stays untouched.</span>
                            </div>

                            <div class="ofi-cur-grid-2">
                                <div class="ofi-cur-field">
                                    <label>Source Program</label>
                                    <select wire:model.live="currCopyProgramId" class="ofi-cur-select">
                                        @foreach($programs as $prog)
                                            <option value="{{ $prog->id }}">{{ $prog->program_code ?: $prog->program_name }}{{ $prog->program_code && $prog->program_name ? ' — ' . $prog->program_name : '' }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="ofi-cur-field">
                                    <label>Source Curriculum</label>
                                    <select wire:model.live="currCopyFromId" class="ofi-cur-select">
                                        <option value="">Start empty (do not copy)</option>
                                        @foreach($copySourceCurricula as $cur)
                                            <option value="{{ $cur->id }}">{{ $cur->curriculum_name }} ({{ $copySourceCourseCounts[(int) $cur->id] ?? 0 }} courses)</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            @if($currCopyFromId !== '' && $copySourceCourses->isNotEmpty())
                                <div class="ofi-cur-copy-picker">
                                    <div class="ofi-cur-copy-toolbar">
                                        <div class="ofi-cur-copy-search-wrap">
                                            <i class="fa-solid fa-magnifying-glass"></i>
                                            <input type="search" x-model="search" class="ofi-cur-input ofi-cur-copy-search" placeholder="Search course code, name, or year level…">
                                        </div>
                                        <div class="ofi-cur-copy-actions">
                                            <span class="ofi-cur-copy-count">
                                                <strong x-text="selectedIds.length"></strong> / <span x-text="allCourses.length"></span> selected
                                            </span>
                                            <button type="button" class="ofi-cur-mini-btn" @click="selectAllVisible()">Select all</button>
                                            <button type="button" class="ofi-cur-mini-btn" @click="clearVisible()">Clear</button>
                                        </div>
                                    </div>

                                    <div class="ofi-cur-copy-list">
                                        <template x-for="grp in groupedFiltered()" :key="grp.label">
                                            <div class="ofi-cur-copy-group">
                                                <label class="ofi-cur-copy-group-head">
                                                    <input type="checkbox" :checked="isGroupAllSelected(grp.items)" @change="toggleGroup(grp.items)">
                                                    <span class="ofi-cur-copy-group-lbl" x-text="grp.label"></span>
                                                    <span class="ofi-cur-copy-group-cnt" x-text="grp.items.length + (grp.items.length === 1 ? ' course' : ' courses')"></span>
                                                </label>
                                                <div class="ofi-cur-copy-rows">
                                                    <template x-for="c in grp.items" :key="c.id">
                                                        <label class="ofi-cur-copy-row" :class="isSelected(c.id) ? 'is-checked' : ''">
                                                            <input type="checkbox" :checked="isSelected(c.id)" @change="toggleOne(c.id)">
                                                            <span
                                                                class="ofi-cur-type-pill"
                                                                :class="{
                                                                    'is-major': c.type === 'Major',
                                                                    'is-ge': c.type === 'GE Courses',
                                                                    'is-pe': c.type === 'PE Courses',
                                                                    'is-nstp': c.type === 'NSTP'
                                                                }"
                                                                x-text="c.type"
                                                            ></span>
                                                            <span class="ofi-cur-code" x-text="c.code || '—'"></span>
                                                            <span class="ofi-cur-copy-cname" x-text="c.name"></span>
                                                        </label>
                                                    </template>
                                                </div>
                                            </div>
                                        </template>
                                        <div class="ofi-cur-copy-empty" x-show="filteredCourses().length === 0">
                                            No courses match your search.
                                        </div>
                                    </div>
                                </div>
                            @elseif($currCopyFromId !== '')
                                <div class="ofi-cur-copy-empty">This curriculum version has no courses yet.</div>
                            @endif
                        </div>
                    @endif

                    <div class="ofi-cur-field">
                        <label>Notes (optional)</label>
                        <textarea wire:model="currNotes" class="ofi-cur-input" rows="2" placeholder="CHED CMO reference or revision summary…"></textarea>
                    </div>
                    <label class="ofi-cur-check">
                        <input type="checkbox" wire:model="currIsDefault" @disabled($currStatus === 'phased_out')>
                        <span>Set as default curriculum for new incoming students{{ $currStatus === 'phased_out' ? ' (disabled for phased-out curricula)' : '' }}</span>
                    </label>
                </div>
                <div class="ofi-cur-modal-foot ofi-cur-modal-foot-between">
                    <div>
                        @if(! $editingCurriculumId && $currCopyFromId !== '' && $copySourceCourses->isNotEmpty())
                            <span class="ofi-cur-bulk-summary">
                                Will copy <strong x-text="selectedIds.length"></strong>
                                <span x-text="selectedIds.length === 1 ? 'course' : 'courses'"></span>
                            </span>
                        @endif
                    </div>
                    <div style="display:flex;gap:8px;">
                        <button type="button" class="ofi-cur-btn is-secondary" wire:click="$set('showCurriculumModal', false)">Cancel</button>
                        <button
                            type="button"
                            class="ofi-cur-btn is-primary"
                            @if($editingCurriculumId)
                                wire:click="saveCurriculum"
                            @else
                                @click="$wire.saveCurriculum(selectedIds)"
                            @endif
                        >
                            <i class="fa-solid fa-check"></i> {{ $editingCurriculumId ? 'Save Changes' : 'Create Curriculum' }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Modal: Custom Styled Confirmation Dialog --}}
    @if($showConfirmModal)
        <div
            class="ofi-cur-modal-backdrop ofi-cur-confirm-backdrop"
            wire:click.self="$set('showConfirmModal', false)"
            x-data
            @keydown.escape.window="$wire.set('showConfirmModal', false)"
        >
            <div class="ofi-cur-modal ofi-cur-confirm-modal" role="alertdialog" aria-modal="true">
                <div class="ofi-cur-confirm-body">
                    <div class="ofi-cur-confirm-ico">
                        <i class="fa-solid fa-trash-can"></i>
                    </div>
                    <div class="ofi-cur-confirm-content">
                        <h3>{{ $confirmTitle }}</h3>
                        @if($confirmItemName !== '')
                            <div class="ofi-cur-confirm-item">{{ $confirmItemName }}</div>
                        @endif
                        <p>{{ $confirmMessage }}</p>
                    </div>
                </div>
                <div class="ofi-cur-modal-foot">
                    <button type="button" class="ofi-cur-btn is-secondary" wire:click="$set('showConfirmModal', false)">Cancel</button>
                    <button type="button" class="ofi-cur-btn is-danger-solid" wire:click="executeConfirm">
                        <i class="fa-solid fa-trash-can"></i> {{ $confirmButtonLabel }}
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- Modal: Add / Edit Course --}}
    @if($showCourseModal)
        <div class="ofi-cur-modal-backdrop" wire:click.self="$set('showCourseModal', false)">
            <div class="ofi-cur-modal">
                <div class="ofi-cur-modal-head">
                    <h3>{{ $editingCourseId ? 'Edit Course' : 'Add Course' }}</h3>
                    <button type="button" class="ofi-cur-modal-close" wire:click="$set('showCourseModal', false)">&times;</button>
                </div>
                <div class="ofi-cur-modal-body">
                    @if($editingCourseHasRefs)
                        <div class="ofi-cur-warn-box">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                            <span>This course already has submitted Syllabi/DRFs. Only fix typos here — for a curriculum revision, create a <strong>New Curriculum Version</strong> instead so older student batches keep their original course name.</span>
                        </div>
                    @endif
                    <div class="ofi-cur-grid-2">
                        <div class="ofi-cur-field">
                            <label>Semester <span class="ofi-req">*</span></label>
                            <select wire:model="courseSemesterId" class="ofi-cur-select">
                                <option value="">Select semester…</option>
                                @foreach($semesters as $sem)
                                    <option value="{{ $sem->id }}">{{ $sem->semester_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="ofi-cur-field">
                            <label>Year Level <span class="ofi-req">*</span></label>
                            <select wire:model="courseYearLevel" class="ofi-cur-select">
                                <option value="">Select year level…</option>
                                @foreach($yearLevels as $yl)
                                    <option value="{{ $yl }}">{{ $yl }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="ofi-cur-grid-2">
                        <div class="ofi-cur-field">
                            <label>Course Type <span class="ofi-req">*</span></label>
                            <select wire:model="courseType" class="ofi-cur-select">
                                @foreach($courseTypes as $ct)
                                    <option value="{{ $ct }}">{{ $ct }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="ofi-cur-field">
                            <label>Course Code</label>
                            <input type="text" wire:model="courseCode" class="ofi-cur-input" placeholder="e.g. CCS 101">
                        </div>
                    </div>
                    <div class="ofi-cur-field">
                        <label>Course Name <span class="ofi-req">*</span></label>
                        <input type="text" wire:model="courseName" class="ofi-cur-input" placeholder="e.g. Introduction to Computing">
                    </div>
                </div>
                <div class="ofi-cur-modal-foot">
                    <button type="button" class="ofi-cur-btn is-secondary" wire:click="$set('showCourseModal', false)">Cancel</button>
                    <button type="button" class="ofi-cur-btn is-primary" wire:click="saveCourse">
                        <i class="fa-solid fa-check"></i> {{ $editingCourseId ? 'Save Course' : 'Add Course' }}
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- Modal: Bulk Add Courses --}}
    @if($showBulkModal)
        @php
            $bulkRowsSeed = $bulkRows ?: [
                ['type' => 'Major', 'code' => '', 'name' => ''],
            ];
        @endphp
        <div
            class="ofi-cur-modal-backdrop"
            wire:click.self="$set('showBulkModal', false)"
            x-data="{
                rows: @js($bulkRowsSeed),
                addRow(type, focusNew = true) {
                    this.rows.push({ type: type || 'Major', code: '', name: '' });
                    if (focusNew) {
                        this.$nextTick(() => {
                            const wrap = this.$refs.bulkTableWrap;
                            if (wrap) wrap.scrollTop = wrap.scrollHeight;
                            const inputs = this.$el.querySelectorAll('.ofi-bulk-code-input');
                            if (inputs.length) inputs[inputs.length - 1].focus();
                        });
                    }
                },
                removeRow(idx) {
                    if (this.rows.length <= 1) {
                        this.rows[0].code = '';
                        this.rows[0].name = '';
                        return;
                    }
                    this.rows.splice(idx, 1);
                },
                handlePaste(e, idx) {
                    const text = (e.clipboardData || window.clipboardData)?.getData('text') || '';
                    if (!text.includes('\n') && !text.includes('\t')) return;
                    e.preventDefault();
                    const baseType = this.rows[idx]?.type || 'Major';
                    const parsed = text.split(/\r?\n/).map(l => l.trim()).filter(Boolean).map(line => {
                        const parts = line.includes('\t') ? line.split('\t') : (line.includes('|') ? line.split('|') : [line, '']);
                        return { type: baseType, code: (parts[0] || '').trim(), name: (parts.slice(1).join(' ') || '').trim() };
                    });
                    if (!parsed.length) return;
                    this.rows.splice(idx, 1, ...parsed);
                },
                readyCount() {
                    return this.rows.filter(r => r.code.trim() !== '' && r.name.trim() !== '').length;
                },
                isPartial(r) {
                    const hasCode = r.code.trim() !== '';
                    const hasName = r.name.trim() !== '';
                    return (hasCode && !hasName) || (!hasCode && hasName);
                }
            }"
        >
            <div class="ofi-cur-modal ofi-cur-modal-wide">
                <div class="ofi-cur-modal-head">
                    <div>
                        <h3>Bulk Add Courses</h3>
                        <p class="ofi-cur-modal-sub">Add Major, GE, PE, and NSTP courses together in one save. Press <strong>Enter</strong> on Course Name to add another row.</p>
                    </div>
                    <button type="button" class="ofi-cur-modal-close" wire:click="$set('showBulkModal', false)">&times;</button>
                </div>
                <div class="ofi-cur-modal-body">
                    @if($bulkError !== '')
                        <div class="ofi-cur-alert is-err" style="margin-bottom:0;">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                            <span>{{ $bulkError }}</span>
                        </div>
                    @endif

                    <div class="ofi-cur-grid-2">
                        <div class="ofi-cur-field">
                            <label>Semester <span class="ofi-req">*</span></label>
                            <select wire:model="bulkSemesterId" class="ofi-cur-select">
                                @foreach($semesters as $sem)
                                    <option value="{{ $sem->id }}">{{ $sem->semester_name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="ofi-cur-field">
                            <label>Year Level <span class="ofi-req">*</span></label>
                            <select wire:model="bulkYearLevel" class="ofi-cur-select">
                                @foreach($yearLevels as $yl)
                                    <option value="{{ $yl }}">{{ $yl }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="ofi-cur-bulk-table-wrap" x-ref="bulkTableWrap">
                        <table class="ofi-cur-bulk-table">
                            <thead>
                                <tr>
                                    <th style="width:155px;">Course Type</th>
                                    <th style="width:170px;">Course Code <span class="ofi-req">*</span></th>
                                    <th>Course Name <span class="ofi-req">*</span></th>
                                    <th style="width:42px;"></th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(row, idx) in rows" :key="idx">
                                    <tr :class="isPartial(row) ? 'is-row-warn' : ''">
                                        <td>
                                            <select x-model="row.type" class="ofi-cur-bulk-select" :class="'is-type-' + row.type.toLowerCase().replace(/\s+/g, '-')">
                                                <option value="Major">Major</option>
                                                <option value="GE Courses">GE Courses</option>
                                                <option value="PE Courses">PE Courses</option>
                                                <option value="NSTP">NSTP</option>
                                            </select>
                                        </td>
                                        <td>
                                            <input
                                                type="text"
                                                x-model="row.code"
                                                @paste="handlePaste($event, idx)"
                                                class="ofi-cur-input ofi-bulk-code-input"
                                                placeholder="e.g. CCS 101"
                                            >
                                        </td>
                                        <td>
                                            <input
                                                type="text"
                                                x-model="row.name"
                                                @keydown.enter.prevent="addRow(row.type, true)"
                                                class="ofi-cur-input"
                                                placeholder="e.g. Introduction to Computing"
                                            >
                                        </td>
                                        <td style="text-align:center;">
                                            <button type="button" class="ofi-cur-bulk-rm" @click="removeRow(idx)" title="Remove row">
                                                <i class="fa-solid fa-xmark"></i>
                                            </button>
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>

                    <div class="ofi-cur-bulk-addbar">
                        <span class="ofi-cur-bulk-addlbl">Add row:</span>
                        <button type="button" class="ofi-cur-bulk-addbtn is-major" @click="addRow('Major')"><i class="fa-solid fa-plus"></i> Major</button>
                        <button type="button" class="ofi-cur-bulk-addbtn is-ge" @click="addRow('GE Courses')"><i class="fa-solid fa-plus"></i> GE Courses</button>
                        <button type="button" class="ofi-cur-bulk-addbtn is-pe" @click="addRow('PE Courses')"><i class="fa-solid fa-plus"></i> PE Courses</button>
                        <button type="button" class="ofi-cur-bulk-addbtn is-nstp" @click="addRow('NSTP')"><i class="fa-solid fa-plus"></i> NSTP</button>
                    </div>
                </div>
                <div class="ofi-cur-modal-foot ofi-cur-modal-foot-between">
                    <span class="ofi-cur-bulk-summary">
                        <strong x-text="readyCount()"></strong>
                        <span x-text="readyCount() === 1 ? 'course ready to save' : 'courses ready to save'"></span>
                        <span class="ofi-cur-bulk-subnote">(blank rows ignored)</span>
                    </span>
                    <div style="display:flex;gap:8px;">
                        <button type="button" class="ofi-cur-btn is-secondary" wire:click="$set('showBulkModal', false)">Cancel</button>
                        <button type="button" class="ofi-cur-btn is-primary" @click="$wire.saveBulkCourses(rows)">
                            <i class="fa-solid fa-check"></i> Add All Courses
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif

    {{-- Modal: Bulk Edit Courses --}}
    @if($showBulkEditModal)
        <div
            class="ofi-cur-modal-backdrop"
            wire:click.self="$set('showBulkEditModal', false)"
            x-data="{
                rows: @js($bulkEditRows),
                originals: @js($bulkEditRows),
                isChanged(idx) {
                    const r = this.rows[idx];
                    const o = this.originals[idx];
                    if (!r || !o) return false;
                    return r.year_level !== o.year_level
                        || String(r.semester_id) !== String(o.semester_id)
                        || r.type !== o.type
                        || r.code.trim() !== o.code.trim()
                        || r.name.trim() !== o.name.trim();
                },
                isInvalid(r) {
                    return r.code.trim() === '' || r.name.trim() === '';
                },
                changedCount() {
                    return this.rows.filter((_, idx) => this.isChanged(idx)).length;
                }
            }"
        >
            <div class="ofi-cur-modal ofi-cur-modal-xl">
                <div class="ofi-cur-modal-head">
                    <div>
                        <h3>{{ $bulkEditTitle ?: 'Bulk Edit Courses' }}</h3>
                        <p class="ofi-cur-modal-sub">Edit Year Level, Semester, Course Type, Course Code, and Course Name across all listed courses in one save.</p>
                    </div>
                    <button type="button" class="ofi-cur-modal-close" wire:click="$set('showBulkEditModal', false)">&times;</button>
                </div>
                <div class="ofi-cur-modal-body">
                    @if($bulkEditError !== '')
                        <div class="ofi-cur-alert is-err" style="margin-bottom:0;">
                            <i class="fa-solid fa-triangle-exclamation"></i>
                            <span>{{ $bulkEditError }}</span>
                        </div>
                    @endif

                    <div class="ofi-cur-bulk-table-wrap is-tall">
                        <table class="ofi-cur-bulk-table">
                            <thead>
                                <tr>
                                    <th style="width:120px;">Year Level</th>
                                    <th style="width:145px;">Semester</th>
                                    <th style="width:140px;">Course Type</th>
                                    <th style="width:145px;">Course Code <span class="ofi-req">*</span></th>
                                    <th>Course Name <span class="ofi-req">*</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                <template x-for="(row, idx) in rows" :key="row.id">
                                    <tr :class="isInvalid(row) ? 'is-row-warn' : (isChanged(idx) ? 'is-row-changed' : '')">
                                        <td>
                                            <select x-model="row.year_level" class="ofi-cur-select ofi-cur-compact-select">
                                                @foreach($yearLevels as $yl)
                                                    <option value="{{ $yl }}">{{ $yl }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td>
                                            <select x-model="row.semester_id" class="ofi-cur-select ofi-cur-compact-select">
                                                @foreach($semesters as $sem)
                                                    <option value="{{ $sem->id }}">{{ $sem->semester_name }}</option>
                                                @endforeach
                                            </select>
                                        </td>
                                        <td>
                                            <select x-model="row.type" class="ofi-cur-bulk-select" :class="'is-type-' + row.type.toLowerCase().replace(/\s+/g, '-')">
                                                <option value="Major">Major</option>
                                                <option value="GE Courses">GE Courses</option>
                                                <option value="PE Courses">PE Courses</option>
                                                <option value="NSTP">NSTP</option>
                                            </select>
                                        </td>
                                        <td>
                                            <input type="text" x-model="row.code" class="ofi-cur-input" placeholder="e.g. CCS 101">
                                        </td>
                                        <td>
                                            <input type="text" x-model="row.name" class="ofi-cur-input" placeholder="Course name">
                                        </td>
                                    </tr>
                                </template>
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="ofi-cur-modal-foot ofi-cur-modal-foot-between">
                    <span class="ofi-cur-bulk-summary">
                        <strong x-text="changedCount()"></strong>
                        <span x-text="changedCount() === 1 ? 'course modified' : 'courses modified'"></span>
                        <span class="ofi-cur-bulk-subnote">of {{ count($bulkEditRows) }} listed</span>
                    </span>
                    <div style="display:flex;gap:8px;">
                        <button type="button" class="ofi-cur-btn is-secondary" wire:click="$set('showBulkEditModal', false)">Cancel</button>
                        <button type="button" class="ofi-cur-btn is-primary" @click="$wire.saveBulkEditCourses(rows)">
                            <i class="fa-solid fa-check"></i> Save All Changes
                        </button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>

<style>
.ofi-cur-shell { padding-bottom: 64px; font-family: inherit; }
.ofi-cur-hdr { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; margin-bottom: 20px; flex-wrap: wrap; }
.ofi-cur-hdr-main { min-width: 0; flex: 1; }
.ofi-cur-hdr h1 { margin: 0; font-size: 1.5rem; letter-spacing: -0.015em; color: #0f172a; font-weight: 700; line-height: 1.25; }
.ofi-cur-sub { margin: 6px 0 0; font-size: 0.86rem; color: #475569; line-height: 1.5; max-width: 780px; }
.ofi-cur-college-pill { display: inline-flex; align-items: center; gap: 8px; padding: 8px 15px; border-radius: 999px; background: #eff6ff; border: 1px solid #bfdbfe; color: #0d2a7a; font-weight: 700; font-size: 0.84rem; box-shadow: 0 1px 2px rgba(13, 42, 122, 0.06); white-space: nowrap; }
.ofi-cur-alert { display: flex; align-items: center; gap: 10px; padding: 12px 15px; border-radius: 10px; font-size: 0.85rem; font-weight: 500; margin-bottom: 16px; }
.ofi-cur-alert.is-ok { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
.ofi-cur-alert.is-err { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
.ofi-cur-empty-card { background: #fff; border: 1px dashed #cbd5e1; border-radius: 14px; padding: 52px 24px; text-align: center; color: #475569; }
.ofi-cur-empty-card i { font-size: 2.2rem; color: #94a3b8; margin-bottom: 12px; display: block; }
.ofi-cur-prog-bar { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 12px; margin-bottom: 18px; }
.ofi-cur-prog-chip { position: relative; display: flex; flex-direction: column; align-items: flex-start; gap: 4px; padding: 13px 16px; border-radius: 12px; border: 1.5px solid #e2e8f0; background: #fff; cursor: pointer; transition: border-color 0.15s ease, box-shadow 0.15s ease, transform 0.15s ease, background 0.15s ease; text-align: left; box-shadow: 0 1px 2px rgba(15, 23, 42, 0.03); }
.ofi-cur-prog-chip:hover { border-color: #93c5fd; background: #f8fafc; transform: translateY(-1px); box-shadow: 0 4px 10px rgba(13, 42, 122, 0.06); }
.ofi-cur-prog-chip.is-active { border-color: #0d2a7a; background: linear-gradient(180deg, #eff6ff 0%, #ffffff 100%); box-shadow: 0 4px 12px rgba(13, 42, 122, 0.11); }
.ofi-cur-prog-chip.is-active::before { content: ''; position: absolute; left: 0; top: 10px; bottom: 10px; width: 3.5px; border-radius: 0 4px 4px 0; background: #0d2a7a; }
.ofi-cur-prog-code { font-weight: 700; font-size: 0.94rem; color: #0f172a; letter-spacing: 0.01em; }
.ofi-cur-prog-chip.is-active .ofi-cur-prog-code { color: #0d2a7a; }
.ofi-cur-prog-name { font-size: 0.76rem; color: #64748b; line-height: 1.35; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
.ofi-cur-subtabs { display: inline-flex; gap: 4px; margin-bottom: 18px; background: #f1f5f9; border: 1px solid #e2e8f0; padding: 4px; border-radius: 11px; flex-wrap: wrap; }
.ofi-cur-subtab { border: none; background: transparent; padding: 8px 15px; border-radius: 8px; font-size: 0.85rem; font-weight: 600; color: #475569; cursor: pointer; display: inline-flex; align-items: center; gap: 7px; transition: background 0.15s ease, color 0.15s ease, box-shadow 0.15s ease; }
.ofi-cur-subtab:hover:not(.is-active) { color: #0f172a; background: rgba(255, 255, 255, 0.7); }
.ofi-cur-subtab.is-active { background: #0d2a7a; color: #fff; box-shadow: 0 2px 6px rgba(13, 42, 122, 0.22); }
.ofi-cur-badge { background: rgba(255,255,255,0.22); padding: 1px 7px; border-radius: 999px; font-size: 0.72rem; font-weight: 700; }
.ofi-cur-subtab:not(.is-active) .ofi-cur-badge { background: #e2e8f0; color: #334155; }
.ofi-cur-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 20px 22px; margin-bottom: 18px; box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04); }
.ofi-cur-card-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 14px; flex-wrap: wrap; margin-bottom: 16px; padding-bottom: 14px; border-bottom: 1px solid #f1f5f9; }
.ofi-cur-card-head h2 { margin: 0; font-size: 1.06rem; font-weight: 700; color: #0f172a; }
.ofi-cur-card-head p { margin: 4px 0 0; font-size: 0.81rem; color: #64748b; }
.ofi-cur-head-actions { display: flex; gap: 8px; flex-wrap: wrap; }
.ofi-cur-version-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(290px, 1fr)); gap: 14px; }
.ofi-cur-version-card { border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 14px 16px; cursor: pointer; background: #f8fafc; transition: all 0.15s ease; display: flex; flex-direction: column; justify-content: space-between; }
.ofi-cur-version-card:hover { border-color: #93c5fd; background: #fff; box-shadow: 0 4px 10px rgba(13, 42, 122, 0.06); }
.ofi-cur-version-card.is-selected { border-color: #0d2a7a; background: #eff6ff; box-shadow: 0 4px 12px rgba(13, 42, 122, 0.1); }
.ofi-cur-version-card.is-phased-out { opacity: 0.78; }
.ofi-cur-version-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; margin-bottom: 6px; }
.ofi-cur-version-top strong { font-size: 0.94rem; color: #0f172a; }
.ofi-cur-version-badges { display: flex; gap: 4px; flex-wrap: wrap; }
.ofi-cur-pill { font-size: 0.69rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; white-space: nowrap; }
.ofi-cur-pill.is-active { background: #dcfce7; color: #166534; }
.ofi-cur-pill.is-muted { background: #e2e8f0; color: #475569; }
.ofi-cur-pill.is-default { background: #dbeafe; color: #1d4ed8; }
.ofi-cur-version-meta { font-size: 0.78rem; color: #64748b; display: flex; gap: 6px; margin-bottom: 10px; }
.ofi-cur-cohort-line { display: inline-flex; align-items: center; gap: 6px; font-size: 0.73rem; color: #1e40af; background: #eff6ff; border: 1px solid #dbeafe; padding: 4px 9px; border-radius: 7px; margin-bottom: 10px; width: fit-content; }
.ofi-cur-cohort-line.is-done { color: #92400e; background: #fffbeb; border-color: #fde68a; }
.ofi-cur-version-actions { display: flex; gap: 6px; flex-wrap: wrap; padding-top: 10px; border-top: 1px dashed #dbe2ec; }
.ofi-cur-btn { display: inline-flex; align-items: center; gap: 7px; padding: 9px 15px; border-radius: 9px; font-size: 0.84rem; font-weight: 600; cursor: pointer; border: 1px solid transparent; transition: background 0.15s ease, box-shadow 0.15s ease, transform 0.1s ease; }
.ofi-cur-btn.is-primary { background: #0d2a7a; color: #fff; box-shadow: 0 2px 6px rgba(13, 42, 122, 0.2); }
.ofi-cur-btn.is-primary:hover { background: #0a2161; box-shadow: 0 4px 10px rgba(13, 42, 122, 0.25); }
.ofi-cur-btn.is-secondary { background: #fff; color: #1e293b; border-color: #cbd5e1; }
.ofi-cur-btn.is-secondary:hover { background: #f8fafc; border-color: #94a3b8; }
.ofi-cur-mini-btn { display: inline-flex; align-items: center; gap: 5px; padding: 5px 10px; border-radius: 7px; font-size: 0.74rem; font-weight: 600; background: #fff; border: 1px solid #cbd5e1; color: #334155; cursor: pointer; transition: all 0.12s ease; }
.ofi-cur-mini-btn:hover { background: #f1f5f9; border-color: #94a3b8; }
.ofi-cur-mini-btn.is-danger { color: #b91c1c; border-color: #fecaca; }
.ofi-cur-mini-btn.is-danger:hover { background: #fef2f2; border-color: #f87171; }
.ofi-cur-filters { display: grid; grid-template-columns: 1.5fr 1fr 1fr 1fr; gap: 10px; margin-bottom: 14px; }
@media (max-width: 820px) { .ofi-cur-filters { grid-template-columns: 1fr 1fr; } }
.ofi-cur-input, .ofi-cur-select { width: 100%; padding: 9px 12px; border: 1.5px solid #cbd5e1; border-radius: 9px; font-size: 0.85rem; color: #0f172a; background: #fff; transition: border-color 0.15s ease, box-shadow 0.15s ease; }
.ofi-cur-input:focus, .ofi-cur-select:focus { outline: none; border-color: #0d2a7a; box-shadow: 0 0 0 3px rgba(13, 42, 122, 0.1); }
.ofi-cur-table-wrap { overflow-x: auto; border: 1px solid #e2e8f0; border-radius: 12px; }
.ofi-cur-table { width: 100%; border-collapse: collapse; font-size: 0.85rem; }
.ofi-cur-table th { background: #f8fafc; text-align: left; padding: 11px 14px; font-size: 0.73rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #475569; border-bottom: 1px solid #e2e8f0; }
.ofi-cur-table td { padding: 11px 14px; border-bottom: 1px solid #f1f5f9; color: #1e293b; vertical-align: middle; }
.ofi-cur-table tbody tr:last-child td { border-bottom: none; }
.ofi-cur-table tbody tr:hover { background: #f8fafc; }
.ofi-cur-code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 700; color: #0d2a7a; font-size: 0.82rem; }
.ofi-cur-tag { display: inline-block; padding: 3px 9px; border-radius: 6px; background: #eff6ff; border: 1px solid #dbeafe; font-size: 0.74rem; font-weight: 700; color: #1d4ed8; white-space: nowrap; }
.ofi-cur-td-empty { text-align: center; padding: 32px 16px; color: #64748b; font-size: 0.85rem; }
.ofi-cur-inline-empty { text-align: center; padding: 34px 20px; border: 1.5px dashed #cbd5e1; border-radius: 12px; background: #f8fafc; display: flex; flex-direction: column; align-items: center; gap: 8px; }
.ofi-cur-empty-ico { width: 44px; height: 44px; border-radius: 12px; background: #eff6ff; color: #0d2a7a; display: inline-flex; align-items: center; justify-content: center; font-size: 1.15rem; margin-bottom: 2px; }
.ofi-cur-empty-title { font-weight: 700; font-size: 0.95rem; color: #0f172a; }
.ofi-cur-empty-desc { margin: 0 0 8px; font-size: 0.82rem; color: #64748b; max-width: 480px; line-height: 1.45; }
.ofi-cur-equiv-form { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 16px; }
@media (max-width: 720px) { .ofi-cur-equiv-form { grid-template-columns: 1fr; } }
.ofi-cur-field { display: flex; flex-direction: column; gap: 6px; min-width: 0; }
.ofi-cur-field label { font-size: 0.78rem; font-weight: 600; color: #334155; line-height: 1.4; margin: 0; }
.ofi-cur-help { font-size: 0.74rem; color: #64748b; }
.ofi-cur-muted-sm { font-size: 0.74rem; color: #64748b; margin-top: 2px; }
.ofi-cur-modal-backdrop { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.56); backdrop-filter: blur(2px); display: flex; align-items: center; justify-content: center; z-index: 10050; padding: 20px; }
.ofi-cur-modal, .ofi-cur-modal * { box-sizing: border-box; }
.ofi-cur-modal { width: 100%; max-width: 560px; max-height: 90vh; display: flex; flex-direction: column; background: #fff; border-radius: 16px; box-shadow: 0 24px 60px rgba(15, 23, 42, 0.3); overflow: hidden; }
.ofi-cur-modal.ofi-cur-modal-wide { max-width: 780px; }
.ofi-cur-modal.ofi-cur-modal-xl { max-width: 1040px; }
.ofi-cur-modal-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; padding: 16px 20px; border-bottom: 1px solid #e2e8f0; flex-shrink: 0; }
.ofi-cur-modal-head h3 { margin: 0; font-size: 1.04rem; font-weight: 700; color: #0f172a; line-height: 1.3; }
.ofi-cur-modal-sub { margin: 3px 0 0; font-size: 0.79rem; color: #64748b; line-height: 1.4; }
.ofi-cur-modal-close { border: none; background: transparent; font-size: 1.45rem; line-height: 1; color: #64748b; cursor: pointer; padding: 2px 6px; border-radius: 6px; }
.ofi-cur-modal-close:hover { background: #f1f5f9; color: #0f172a; }
.ofi-cur-modal-body { padding: 18px 20px; display: flex; flex-direction: column; gap: 14px; overflow-y: auto; flex: 1 1 auto; min-height: 0; }
.ofi-cur-modal-foot { display: flex; justify-content: flex-end; gap: 8px; padding: 14px 20px; border-top: 1px solid #e2e8f0; background: #f8fafc; flex-shrink: 0; }
.ofi-cur-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; flex-shrink: 0; }
.ofi-cur-grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px; flex-shrink: 0; }
@media (max-width: 640px) { .ofi-cur-grid-2, .ofi-cur-grid-3 { grid-template-columns: 1fr; } }
.ofi-cur-modal-foot-between { justify-content: space-between; align-items: center; flex-wrap: wrap; }
.ofi-cur-group-row td { background: #eff6ff !important; border-top: 1.5px solid #bfdbfe; border-bottom: 1px solid #dbeafe; padding: 9px 14px !important; }
.ofi-cur-group-row:first-child td { border-top: none; }
.ofi-cur-group-bar { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
.ofi-cur-group-left { display: flex; align-items: center; gap: 10px; }
.ofi-cur-group-title { font-weight: 700; font-size: 0.86rem; color: #0d2a7a; display: inline-flex; align-items: center; gap: 7px; }
.ofi-cur-group-count { font-size: 0.72rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; background: #dbeafe; color: #1e40af; }
.ofi-cur-group-edit-btn { display: inline-flex; align-items: center; gap: 5px; padding: 4px 10px; border-radius: 7px; border: 1px solid #bfdbfe; background: #fff; color: #0d2a7a; font-size: 0.74rem; font-weight: 600; cursor: pointer; transition: all 0.12s ease; }
.ofi-cur-group-edit-btn:hover { background: #0d2a7a; color: #fff; border-color: #0d2a7a; }
.ofi-cur-type-pill { display: inline-block; padding: 2px 9px; border-radius: 999px; font-size: 0.73rem; font-weight: 700; background: #f1f5f9; color: #334155; white-space: nowrap; }
.ofi-cur-type-pill.is-major { background: #eff6ff; color: #1d4ed8; }
.ofi-cur-type-pill.is-ge { background: #f0fdf4; color: #166534; }
.ofi-cur-type-pill.is-pe { background: #fffbeb; color: #92400e; }
.ofi-cur-type-pill.is-nstp { background: #faf5ff; color: #6b21a8; }
.ofi-cur-bulk-table-wrap { border: 1px solid #e2e8f0; border-radius: 12px; max-height: 46vh; overflow-y: auto; overflow-x: auto; flex: 0 1 auto; }
.ofi-cur-bulk-table-wrap.is-tall { max-height: 58vh; }
.ofi-cur-bulk-table { width: 100%; border-collapse: collapse; font-size: 0.84rem; }
.ofi-cur-bulk-table th { position: sticky; top: 0; z-index: 2; background: #f8fafc; text-align: left; padding: 9px 10px; font-size: 0.72rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.04em; color: #475569; border-bottom: 1px solid #e2e8f0; }
.ofi-cur-bulk-table td { padding: 7px 8px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; background: #fff; }
.ofi-cur-bulk-table tbody tr:last-child td { border-bottom: none; }
.ofi-cur-bulk-table tbody tr.is-row-warn td { background: #fffbeb; }
.ofi-cur-bulk-table tbody tr.is-row-changed td { background: #eff6ff; }
.ofi-cur-bulk-table .ofi-cur-input { padding: 7px 10px; font-size: 0.83rem; }
.ofi-cur-compact-select { padding: 7px 9px; font-size: 0.8rem; }
.ofi-cur-bulk-select { width: 100%; padding: 7px 9px; border-radius: 8px; border: 1.5px solid #cbd5e1; font-size: 0.8rem; font-weight: 700; cursor: pointer; background: #fff; color: #0f172a; }
.ofi-cur-bulk-select.is-type-major { background: #eff6ff; border-color: #bfdbfe; color: #1d4ed8; }
.ofi-cur-bulk-select.is-type-ge-courses { background: #f0fdf4; border-color: #bbf7d0; color: #166534; }
.ofi-cur-bulk-select.is-type-pe-courses { background: #fffbeb; border-color: #fde68a; color: #92400e; }
.ofi-cur-bulk-select.is-type-nstp { background: #faf5ff; border-color: #e9d5ff; color: #6b21a8; }
.ofi-cur-bulk-rm { width: 28px; height: 28px; border-radius: 7px; border: 1px solid transparent; background: transparent; color: #94a3b8; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; transition: all 0.12s ease; }
.ofi-cur-bulk-rm:hover { background: #fef2f2; border-color: #fecaca; color: #dc2626; }
.ofi-cur-bulk-addbar { display: flex; align-items: center; gap: 7px; flex-wrap: wrap; }
.ofi-cur-bulk-addlbl { font-size: 0.77rem; font-weight: 600; color: #64748b; margin-right: 2px; }
.ofi-cur-bulk-addbtn { display: inline-flex; align-items: center; gap: 5px; padding: 6px 11px; border-radius: 8px; font-size: 0.76rem; font-weight: 700; border: 1px solid transparent; cursor: pointer; transition: filter 0.12s ease, transform 0.1s ease; }
.ofi-cur-bulk-addbtn:hover { filter: brightness(0.96); transform: translateY(-1px); }
.ofi-cur-bulk-addbtn.is-major { background: #eff6ff; border-color: #bfdbfe; color: #1d4ed8; }
.ofi-cur-bulk-addbtn.is-ge { background: #f0fdf4; border-color: #bbf7d0; color: #166534; }
.ofi-cur-bulk-addbtn.is-pe { background: #fffbeb; border-color: #fde68a; color: #92400e; }
.ofi-cur-bulk-addbtn.is-nstp { background: #faf5ff; border-color: #e9d5ff; color: #6b21a8; }
.ofi-cur-bulk-summary { font-size: 0.81rem; color: #334155; display: inline-flex; align-items: center; gap: 5px; flex-wrap: wrap; }
.ofi-cur-bulk-summary strong { color: #0d2a7a; }
.ofi-cur-bulk-subnote { font-size: 0.74rem; color: #94a3b8; }
.ofi-cur-check { display: flex; align-items: center; gap: 8px; font-size: 0.84rem; color: #1e293b; cursor: pointer; }
.ofi-cur-warn-box { display: flex; align-items: flex-start; gap: 9px; padding: 11px 13px; border-radius: 9px; background: #fffbeb; border: 1px solid #fde68a; color: #92400e; font-size: 0.8rem; line-height: 1.45; }
.ofi-req { color: #dc2626; }
.ofi-cur-btn.is-danger-solid { background: #dc2626; color: #fff; box-shadow: 0 2px 6px rgba(220, 38, 38, 0.22); }
.ofi-cur-btn.is-danger-solid:hover { background: #b91c1c; }
.ofi-cur-confirm-backdrop { z-index: 10060; }
.ofi-cur-confirm-modal { max-width: 440px; }
.ofi-cur-confirm-body { display: flex; align-items: flex-start; gap: 14px; padding: 22px 22px 18px; }
.ofi-cur-confirm-ico { width: 44px; height: 44px; border-radius: 12px; background: #fef2f2; border: 1px solid #fecaca; color: #dc2626; display: inline-flex; align-items: center; justify-content: center; font-size: 1.15rem; flex-shrink: 0; }
.ofi-cur-confirm-content { min-width: 0; flex: 1; }
.ofi-cur-confirm-content h3 { margin: 0 0 8px; font-size: 1.04rem; font-weight: 700; color: #0f172a; }
.ofi-cur-confirm-item { display: inline-block; max-width: 100%; margin: 0 0 8px; padding: 4px 10px; border-radius: 8px; background: #f8fafc; border: 1px solid #e2e8f0; color: #0f172a; font-size: 0.82rem; font-weight: 600; word-break: break-word; }
.ofi-cur-confirm-content p { margin: 0; font-size: 0.83rem; color: #475569; line-height: 1.5; }
.ofi-cur-copy-panel { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px; display: flex; flex-direction: column; gap: 12px; }
.ofi-cur-copy-panel-head { display: flex; align-items: center; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
.ofi-cur-copy-title { font-size: 0.84rem; font-weight: 700; color: #0d2a7a; display: inline-flex; align-items: center; gap: 7px; }
.ofi-cur-copy-sub { font-size: 0.74rem; color: #64748b; }
.ofi-cur-copy-picker { display: flex; flex-direction: column; gap: 8px; }
.ofi-cur-copy-toolbar { display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap; }
.ofi-cur-copy-search-wrap { position: relative; flex: 1; min-width: 180px; }
.ofi-cur-copy-search-wrap i { position: absolute; left: 10px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 0.8rem; pointer-events: none; }
.ofi-cur-copy-search { padding: 7px 10px 7px 30px !important; font-size: 0.82rem !important; }
.ofi-cur-copy-actions { display: flex; align-items: center; gap: 6px; flex-wrap: wrap; }
.ofi-cur-copy-count { font-size: 0.77rem; color: #475569; margin-right: 2px; }
.ofi-cur-copy-count strong { color: #0d2a7a; }
.ofi-cur-copy-list { border: 1px solid #e2e8f0; border-radius: 10px; background: #fff; max-height: 270px; overflow-y: auto; }
.ofi-cur-copy-group { border-bottom: 1px solid #f1f5f9; }
.ofi-cur-copy-group:last-child { border-bottom: none; }
.ofi-cur-copy-group-head { display: flex; align-items: center; gap: 8px; padding: 8px 12px; background: #eff6ff; border-bottom: 1px solid #dbeafe; cursor: pointer; position: sticky; top: 0; z-index: 1; margin: 0; }
.ofi-cur-copy-group-lbl { font-size: 0.78rem; font-weight: 700; color: #0d2a7a; flex: 1; }
.ofi-cur-copy-group-cnt { font-size: 0.7rem; font-weight: 700; padding: 1px 7px; border-radius: 999px; background: #dbeafe; color: #1e40af; }
.ofi-cur-copy-rows { display: flex; flex-direction: column; }
.ofi-cur-copy-row { display: flex; align-items: center; gap: 9px; padding: 7px 12px; border-bottom: 1px solid #f8fafc; cursor: pointer; font-size: 0.82rem; color: #1e293b; margin: 0; transition: background 0.1s ease; }
.ofi-cur-copy-row:last-child { border-bottom: none; }
.ofi-cur-copy-row:hover { background: #f8fafc; }
.ofi-cur-copy-row.is-checked { background: #f8fbff; }
.ofi-cur-copy-cname { font-weight: 600; color: #0f172a; flex: 1; min-width: 0; }
.ofi-cur-copy-empty { text-align: center; padding: 18px 12px; color: #64748b; font-size: 0.81rem; }
</style>
