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
    public string $currCopyFromId = '';
    public bool $currIsDefault = false;
    public string $currNotes = '';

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
    public string $bulkCourseType = 'Major';
    public string $bulkLines = '';

    // Equivalency form state
    public string $equivOldCurriculumId = '';
    public string $equivOldCourseId = '';
    public string $equivNewCurriculumId = '';
    public string $equivNewCourseId = '';
    public string $equivRemarks = '';

    public function mount(): void
    {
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

    private function assertAuthorized(): void
    {
        abort_unless(RegisterQueryHelper::canManageCollegeCourses(), 403);
        $college = RegisterQueryHelper::currentCollege();
        abort_unless($college !== null && (int) $college->id === $this->collegeId, 403);
    }

    private function assertOwnsProgram(int $programId): void
    {
        $exists = DB::table('dcs_programs')
            ->where('id', $programId)
            ->where('college_id', $this->collegeId)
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

    public function openCreateCurriculum(): void
    {
        $this->assertAuthorized();
        if ($this->selectedProgramId < 1) {
            $this->flashError = 'Please select a program first.';

            return;
        }
        $this->editingCurriculumId = null;
        $prog = DB::table('dcs_programs')->where('id', $this->selectedProgramId)->first(['program_code', 'program_name']);
        $code = trim((string) ($prog->program_code ?? $prog->program_name ?? 'Program'));
        $this->currName = $code . ' Curriculum ' . date('Y');
        $this->currEffectiveYear = (string) date('Y');
        $this->currCopyFromId = $this->selectedCurriculumId > 0 ? (string) $this->selectedCurriculumId : '';
        $this->currIsDefault = true;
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
        $this->currCopyFromId = '';
        $this->currIsDefault = (bool) $row->is_default_for_new;
        $this->currNotes = (string) ($row->notes ?? '');
        $this->flashError = '';
        $this->showCurriculumModal = true;
    }

    public function saveCurriculum(): void
    {
        $this->assertAuthorized();
        $this->assertOwnsProgram($this->selectedProgramId);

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

        DB::transaction(function () use ($name, $effYear, $now, &$copiedCount) {
            if ($this->currIsDefault) {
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
                        'is_default_for_new' => $this->currIsDefault,
                        'notes' => trim($this->currNotes) ?: null,
                        'updated_at' => $now,
                    ]);
                $this->selectedCurriculumId = $this->editingCurriculumId;
            } else {
                $newId = (int) DB::table('dcs_program_curricula')->insertGetId([
                    'program_id' => $this->selectedProgramId,
                    'curriculum_name' => $name,
                    'effective_year' => $effYear,
                    'status' => 'active',
                    'is_default_for_new' => $this->currIsDefault,
                    'notes' => trim($this->currNotes) ?: null,
                    'created_by' => auth()->id(),
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                // Optional: Copy all courses from selected old curriculum
                $copyFromId = (int) $this->currCopyFromId;
                if ($copyFromId > 0) {
                    $srcValid = DB::table('dcs_program_curricula')
                        ->where('id', $copyFromId)
                        ->where('program_id', $this->selectedProgramId)
                        ->whereNull('deleted_at')
                        ->exists();

                    if ($srcValid) {
                        $srcQ = DB::table('dcs_program_courses')
                            ->where('program_id', $this->selectedProgramId)
                            ->where('curriculum_id', $copyFromId);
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
        $this->bulkCourseType = $this->filterCourseType !== '' ? $this->filterCourseType : 'Major';
        $this->bulkLines = '';
        $this->flashError = '';
        $this->showBulkModal = true;
    }

    public function saveBulkCourses(): void
    {
        $this->assertAuthorized();
        $this->assertOwnsProgram($this->selectedProgramId);

        $semId = (int) $this->bulkSemesterId;
        $yl = trim($this->bulkYearLevel);
        $ct = trim($this->bulkCourseType);
        if ($this->selectedCurriculumId < 1 || $semId < 1 || $yl === '' || $ct === '') {
            $this->flashError = 'Curriculum, Semester, Year Level, and Course Type are required.';

            return;
        }

        $lines = preg_split('/\r\n|\r|\n/', trim($this->bulkLines)) ?: [];
        $added = 0;
        $skipped = 0;
        $now = now();
        $hasSy = Schema::hasColumn('dcs_program_courses', 'school_year_id');
        $activeSyId = ($hasSy && Schema::hasTable('dcs_school_years'))
            ? (DB::table('dcs_school_years')->where('is_active', true)->value('id')
                ?? DB::table('dcs_school_years')->orderByDesc('id')->value('id'))
            : null;

        foreach ($lines as $raw) {
            $line = trim($raw);
            if ($line === '') {
                continue;
            }
            $code = '';
            $name = $line;
            if (str_contains($line, '|')) {
                [$cPart, $nPart] = array_pad(explode('|', $line, 2), 2, '');
                $code = trim($cPart);
                $name = trim($nPart);
            } elseif (str_contains($line, "\t")) {
                [$cPart, $nPart] = array_pad(explode("\t", $line, 2), 2, '');
                $code = trim($cPart);
                $name = trim($nPart);
            }
            if ($name === '') {
                $skipped++;
                continue;
            }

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
                'course_code' => $code !== '' ? $code : null,
                'course_name' => $name,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if ($hasSy) {
                $payload['school_year_id'] = $activeSyId;
            }
            DB::table('dcs_program_courses')->insert($payload);
            $added++;
        }

        $this->showBulkModal = false;
        $this->flushCaches();
        $this->flashError = '';
        $this->flashSuccess = "Added {$added} course(s)" . ($skipped > 0 ? " ({$skipped} duplicate/empty skipped)." : '.');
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

        return [
            'programs' => $programs,
            'curricula' => $curricula,
            'selectedCurriculum' => $selectedCurriculum,
            'courseCountsByCurriculum' => $courseCountsByCurriculum,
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

<main class="ofi-cur-page">
    <header class="ofi-cur-hdr">
        <div>
            <div class="ofi-cur-crumb">Document Control System / Office Intake / <span>Curriculum &amp; Courses</span></div>
            <h1>Curriculum Versions &amp; Course Catalog</h1>
            <p class="ofi-cur-sub">
                Scoped to <strong>{{ $collegeCode ? $collegeCode . ' — ' : '' }}{{ $collegeName }}</strong>.
                Never overwrite course names for a new curriculum — create a new curriculum version and copy from the old one.
            </p>
        </div>
        <div class="ofi-cur-college-pill">
            <i class="fa-solid fa-building-columns"></i>
            <span>{{ $collegeCode ?: $collegeName }}</span>
        </div>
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
                    <button type="button" class="ofi-cur-btn is-primary" wire:click="openCreateCurriculum">
                        <i class="fa-solid fa-plus"></i> New Curriculum Version
                    </button>
                </div>

                @if($curricula->isEmpty())
                    <div class="ofi-cur-inline-empty">
                        No curriculum versions yet for this program. Click <strong>New Curriculum Version</strong> to create one.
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
                                        wire:click="deleteCurriculum({{ (int) $cur->id }})"
                                        wire:confirm="Delete this curriculum version? Only unused curricula with zero syllabi/DRF records can be deleted."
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
                                    <th>Year Level</th>
                                    <th>Semester</th>
                                    <th>Course Type</th>
                                    <th>Course Code</th>
                                    <th>Course Name</th>
                                    <th style="width:120px;text-align:right;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($courses as $c)
                                    <tr wire:key="course-row-{{ $c->id }}">
                                        <td><span class="ofi-cur-tag">{{ $c->year_level ?: '—' }}</span></td>
                                        <td>{{ $c->semester_name ?: '—' }}</td>
                                        <td>{{ $c->course_type ?: '—' }}</td>
                                        <td class="ofi-cur-code">{{ $c->course_code ?: '—' }}</td>
                                        <td><strong>{{ $c->course_name }}</strong></td>
                                        <td style="text-align:right;white-space:nowrap;">
                                            <button type="button" class="ofi-cur-mini-btn" wire:click="openEditCourse({{ (int) $c->id }})">
                                                <i class="fa-solid fa-pen"></i>
                                            </button>
                                            <button
                                                type="button"
                                                class="ofi-cur-mini-btn is-danger"
                                                wire:click="deleteCourse({{ (int) $c->id }})"
                                                wire:confirm="Remove this course? Courses already referenced by syllabi or DRFs cannot be deleted."
                                            >
                                                <i class="fa-solid fa-trash"></i>
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="6" class="ofi-cur-td-empty">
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
                                        <button type="button" class="ofi-cur-mini-btn is-danger" wire:click="deleteEquivalency({{ (int) $eq->id }})" wire:confirm="Remove this equivalency mapping?">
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

    {{-- Modal: Create / Edit Curriculum Version --}}
    @if($showCurriculumModal)
        <div class="ofi-cur-modal-backdrop" wire:click.self="$set('showCurriculumModal', false)">
            <div class="ofi-cur-modal">
                <div class="ofi-cur-modal-head">
                    <h3>{{ $editingCurriculumId ? 'Edit Curriculum Version' : 'New Curriculum Version' }}</h3>
                    <button type="button" class="ofi-cur-modal-close" wire:click="$set('showCurriculumModal', false)">&times;</button>
                </div>
                <div class="ofi-cur-modal-body">
                    <div class="ofi-cur-field">
                        <label>Curriculum Name <span class="ofi-req">*</span></label>
                        <input type="text" wire:model="currName" class="ofi-cur-input" placeholder="e.g. BSIT Curriculum 2024">
                    </div>
                    <div class="ofi-cur-field">
                        <label>Effective Year</label>
                        <input type="number" wire:model="currEffectiveYear" class="ofi-cur-input" placeholder="e.g. 2024" min="1950" max="2100">
                    </div>
                    @if(! $editingCurriculumId && $curricula->isNotEmpty())
                        <div class="ofi-cur-field">
                            <label>Copy Courses From Old Curriculum (recommended)</label>
                            <select wire:model="currCopyFromId" class="ofi-cur-select">
                                <option value="">Start empty (do not copy)</option>
                                @foreach($curricula as $cur)
                                    <option value="{{ $cur->id }}">{{ $cur->curriculum_name }} ({{ $courseCountsByCurriculum[(int) $cur->id] ?? 0 }} courses)</option>
                                @endforeach
                            </select>
                            <small class="ofi-cur-help">Clones all courses into the new version so you only edit the renamed/changed courses. The old curriculum stays untouched.</small>
                        </div>
                    @endif
                    <div class="ofi-cur-field">
                        <label>Notes (optional)</label>
                        <textarea wire:model="currNotes" class="ofi-cur-input" rows="2" placeholder="CHED CMO reference or revision summary…"></textarea>
                    </div>
                    <label class="ofi-cur-check">
                        <input type="checkbox" wire:model="currIsDefault">
                        <span>Set as default curriculum for new incoming students</span>
                    </label>
                </div>
                <div class="ofi-cur-modal-foot">
                    <button type="button" class="ofi-cur-btn is-secondary" wire:click="$set('showCurriculumModal', false)">Cancel</button>
                    <button type="button" class="ofi-cur-btn is-primary" wire:click="saveCurriculum">
                        <i class="fa-solid fa-check"></i> {{ $editingCurriculumId ? 'Save Changes' : 'Create Curriculum' }}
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
        <div class="ofi-cur-modal-backdrop" wire:click.self="$set('showBulkModal', false)">
            <div class="ofi-cur-modal">
                <div class="ofi-cur-modal-head">
                    <h3>Bulk Add Courses</h3>
                    <button type="button" class="ofi-cur-modal-close" wire:click="$set('showBulkModal', false)">&times;</button>
                </div>
                <div class="ofi-cur-modal-body">
                    <div class="ofi-cur-grid-3">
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
                        <div class="ofi-cur-field">
                            <label>Course Type <span class="ofi-req">*</span></label>
                            <select wire:model="bulkCourseType" class="ofi-cur-select">
                                @foreach($courseTypes as $ct)
                                    <option value="{{ $ct }}">{{ $ct }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="ofi-cur-field">
                        <label>Courses (one per line: <code>CODE | Course Name</code> or just <code>Course Name</code>)</label>
                        <textarea wire:model="bulkLines" class="ofi-cur-input" rows="7" placeholder="CCS 101 | Introduction to Computing&#10;CCS 102 | Computer Programming 1"></textarea>
                    </div>
                </div>
                <div class="ofi-cur-modal-foot">
                    <button type="button" class="ofi-cur-btn is-secondary" wire:click="$set('showBulkModal', false)">Cancel</button>
                    <button type="button" class="ofi-cur-btn is-primary" wire:click="saveBulkCourses">
                        <i class="fa-solid fa-check"></i> Add All
                    </button>
                </div>
            </div>
        </div>
    @endif
</main>

<style>
.ofi-cur-page { padding: 24px 28px; max-width: 1320px; margin: 0 auto; font-family: inherit; }
.ofi-cur-hdr { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; margin-bottom: 18px; flex-wrap: wrap; }
.ofi-cur-crumb { font-size: 0.78rem; color: #64748b; margin-bottom: 4px; }
.ofi-cur-crumb span { color: #0d2a7a; font-weight: 600; }
.ofi-cur-hdr h1 { margin: 0; font-size: 1.45rem; color: #0f172a; font-weight: 700; }
.ofi-cur-sub { margin: 4px 0 0; font-size: 0.85rem; color: #475569; }
.ofi-cur-college-pill { display: inline-flex; align-items: center; gap: 8px; padding: 8px 14px; border-radius: 999px; background: #eff6ff; border: 1px solid #bfdbfe; color: #0d2a7a; font-weight: 700; font-size: 0.85rem; }
.ofi-cur-alert { display: flex; align-items: center; gap: 10px; padding: 11px 14px; border-radius: 10px; font-size: 0.85rem; font-weight: 500; margin-bottom: 14px; }
.ofi-cur-alert.is-ok { background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; }
.ofi-cur-alert.is-err { background: #fef2f2; border: 1px solid #fecaca; color: #991b1b; }
.ofi-cur-empty-card { background: #fff; border: 1px dashed #cbd5e1; border-radius: 14px; padding: 48px 24px; text-align: center; color: #475569; }
.ofi-cur-empty-card i { font-size: 2rem; color: #94a3b8; margin-bottom: 10px; }
.ofi-cur-prog-bar { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 14px; }
.ofi-cur-prog-chip { display: flex; flex-direction: column; align-items: flex-start; padding: 10px 15px; border-radius: 10px; border: 1.5px solid #e2e8f0; background: #fff; cursor: pointer; transition: all 0.15s ease; text-align: left; }
.ofi-cur-prog-chip:hover { border-color: #93c5fd; background: #f8fafc; }
.ofi-cur-prog-chip.is-active { border-color: #0d2a7a; background: #eff6ff; box-shadow: 0 2px 6px rgba(13, 42, 122, 0.08); }
.ofi-cur-prog-code { font-weight: 700; font-size: 0.9rem; color: #0f172a; }
.ofi-cur-prog-chip.is-active .ofi-cur-prog-code { color: #0d2a7a; }
.ofi-cur-prog-name { font-size: 0.74rem; color: #64748b; max-width: 240px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.ofi-cur-subtabs { display: flex; gap: 8px; margin-bottom: 14px; border-bottom: 1px solid #e2e8f0; padding-bottom: 8px; }
.ofi-cur-subtab { border: none; background: transparent; padding: 8px 14px; border-radius: 8px; font-size: 0.86rem; font-weight: 600; color: #475569; cursor: pointer; display: inline-flex; align-items: center; gap: 7px; }
.ofi-cur-subtab.is-active { background: #0d2a7a; color: #fff; }
.ofi-cur-badge { background: rgba(255,255,255,0.22); padding: 1px 7px; border-radius: 999px; font-size: 0.72rem; }
.ofi-cur-subtab:not(.is-active) .ofi-cur-badge { background: #e2e8f0; color: #334155; }
.ofi-cur-card { background: #fff; border: 1px solid #e2e8f0; border-radius: 14px; padding: 18px 20px; margin-bottom: 16px; box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04); }
.ofi-cur-card-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
.ofi-cur-card-head h2 { margin: 0; font-size: 1.05rem; color: #0f172a; }
.ofi-cur-card-head p { margin: 3px 0 0; font-size: 0.8rem; color: #64748b; }
.ofi-cur-head-actions { display: flex; gap: 8px; flex-wrap: wrap; }
.ofi-cur-version-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(270px, 1fr)); gap: 12px; }
.ofi-cur-version-card { border: 1.5px solid #e2e8f0; border-radius: 12px; padding: 13px 14px; cursor: pointer; background: #f8fafc; transition: all 0.15s ease; }
.ofi-cur-version-card:hover { border-color: #93c5fd; background: #fff; }
.ofi-cur-version-card.is-selected { border-color: #0d2a7a; background: #eff6ff; box-shadow: 0 2px 8px rgba(13, 42, 122, 0.08); }
.ofi-cur-version-card.is-phased-out { opacity: 0.78; }
.ofi-cur-version-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; margin-bottom: 6px; }
.ofi-cur-version-top strong { font-size: 0.92rem; color: #0f172a; }
.ofi-cur-version-badges { display: flex; gap: 4px; flex-wrap: wrap; }
.ofi-cur-pill { font-size: 0.68rem; font-weight: 700; padding: 2px 8px; border-radius: 999px; white-space: nowrap; }
.ofi-cur-pill.is-active { background: #dcfce7; color: #166534; }
.ofi-cur-pill.is-muted { background: #e2e8f0; color: #475569; }
.ofi-cur-pill.is-default { background: #dbeafe; color: #1d4ed8; }
.ofi-cur-version-meta { font-size: 0.78rem; color: #64748b; display: flex; gap: 6px; margin-bottom: 10px; }
.ofi-cur-version-actions { display: flex; gap: 6px; flex-wrap: wrap; }
.ofi-cur-btn { display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px; border-radius: 8px; font-size: 0.84rem; font-weight: 600; cursor: pointer; border: 1px solid transparent; }
.ofi-cur-btn.is-primary { background: #0d2a7a; color: #fff; }
.ofi-cur-btn.is-primary:hover { background: #0a2161; }
.ofi-cur-btn.is-secondary { background: #f1f5f9; color: #1e293b; border-color: #cbd5e1; }
.ofi-cur-btn.is-secondary:hover { background: #e2e8f0; }
.ofi-cur-mini-btn { display: inline-flex; align-items: center; gap: 4px; padding: 4px 9px; border-radius: 6px; font-size: 0.74rem; font-weight: 600; background: #fff; border: 1px solid #cbd5e1; color: #334155; cursor: pointer; }
.ofi-cur-mini-btn:hover { background: #f1f5f9; }
.ofi-cur-mini-btn.is-danger { color: #b91c1c; border-color: #fecaca; }
.ofi-cur-mini-btn.is-danger:hover { background: #fef2f2; }
.ofi-cur-filters { display: grid; grid-template-columns: 1.4fr 1fr 1fr 1fr; gap: 10px; margin-bottom: 14px; }
@media (max-width: 820px) { .ofi-cur-filters { grid-template-columns: 1fr 1fr; } }
.ofi-cur-input, .ofi-cur-select { width: 100%; padding: 8px 11px; border: 1.5px solid #cbd5e1; border-radius: 8px; font-size: 0.85rem; color: #0f172a; background: #fff; }
.ofi-cur-input:focus, .ofi-cur-select:focus { outline: none; border-color: #0d2a7a; }
.ofi-cur-table-wrap { overflow-x: auto; border: 1px solid #e2e8f0; border-radius: 10px; }
.ofi-cur-table { width: 100%; border-collapse: collapse; font-size: 0.85rem; }
.ofi-cur-table th { background: #f8fafc; text-align: left; padding: 10px 12px; font-size: 0.74rem; text-transform: uppercase; letter-spacing: 0.03em; color: #475569; border-bottom: 1px solid #e2e8f0; }
.ofi-cur-table td { padding: 10px 12px; border-bottom: 1px solid #f1f5f9; color: #1e293b; }
.ofi-cur-table tbody tr:hover { background: #f8fafc; }
.ofi-cur-code { font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-weight: 600; color: #0d2a7a; }
.ofi-cur-tag { display: inline-block; padding: 2px 8px; border-radius: 6px; background: #f1f5f9; font-size: 0.75rem; font-weight: 600; color: #334155; }
.ofi-cur-td-empty, .ofi-cur-inline-empty { text-align: center; padding: 28px 16px; color: #64748b; font-size: 0.85rem; }
.ofi-cur-equiv-form { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px; padding: 14px; }
@media (max-width: 720px) { .ofi-cur-equiv-form { grid-template-columns: 1fr; } }
.ofi-cur-field { display: flex; flex-direction: column; gap: 5px; }
.ofi-cur-field label { font-size: 0.78rem; font-weight: 600; color: #334155; }
.ofi-cur-help { font-size: 0.74rem; color: #64748b; }
.ofi-cur-muted-sm { font-size: 0.74rem; color: #64748b; margin-top: 2px; }
.ofi-cur-modal-backdrop { position: fixed; inset: 0; background: rgba(15, 23, 42, 0.5); display: flex; align-items: center; justify-content: center; z-index: 1200; padding: 16px; }
.ofi-cur-modal { width: 100%; max-width: 560px; background: #fff; border-radius: 14px; box-shadow: 0 20px 50px rgba(15, 23, 42, 0.25); overflow: hidden; }
.ofi-cur-modal-head { display: flex; align-items: center; justify-content: space-between; padding: 14px 18px; border-bottom: 1px solid #e2e8f0; }
.ofi-cur-modal-head h3 { margin: 0; font-size: 1rem; color: #0f172a; }
.ofi-cur-modal-close { border: none; background: transparent; font-size: 1.4rem; line-height: 1; color: #64748b; cursor: pointer; }
.ofi-cur-modal-body { padding: 16px 18px; display: flex; flex-direction: column; gap: 12px; }
.ofi-cur-modal-foot { display: flex; justify-content: flex-end; gap: 8px; padding: 12px 18px; border-top: 1px solid #e2e8f0; background: #f8fafc; }
.ofi-cur-grid-2 { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
.ofi-cur-grid-3 { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 10px; }
.ofi-cur-check { display: flex; align-items: center; gap: 8px; font-size: 0.84rem; color: #1e293b; cursor: pointer; }
.ofi-cur-warn-box { display: flex; align-items: flex-start; gap: 9px; padding: 10px 12px; border-radius: 8px; background: #fffbeb; border: 1px solid #fde68a; color: #92400e; font-size: 0.79rem; }
.ofi-req { color: #dc2626; }
</style>
