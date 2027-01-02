<?php

namespace App\Helpers;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Syllabi / TOS monitoring rows for the Monitoring screen.
 *
 * UI: pages/dcs/monitoring/syllabi-tos.blade.php
 * LOCATION: app/Helpers — do not move under resources/views.
 *
 * DEBUG MAP:
 *   Empty syllabi grid                → build(); subtypeId(); Schema syllabi tables
 *   Wrong year-level / course buckets → YEAR_LEVELS, COURSE_TYPES, yearLevelsForContext
 *   Remark/status not saving          → saveStatus, availableDeadlines, OVERALL_DEADLINE sentinel
 */
class SyllabiMonitoringHelper
{
    public const REMARKS = [
        'controlled' => 'Controlled',
        'released' => 'Released',
        'incomplete' => 'Incomplete',
        'late_submission' => 'Late submission',
    ];

    /** Sentinel date for remarks when no syllabus deadline filter is selected. */
    public const OVERALL_DEADLINE = '1900-01-01';

    public const YEAR_LEVELS = [
        '1st Year',
        '2nd Year',
        '3rd Year',
        '4th Year',
    ];

    public const COURSE_TYPES = [
        'GE Courses',
        'PE Courses',
        'NSTP',
        'Major',
    ];

    /**
     * Year levels already assigned to courses for this college / semester / course type.
     *
     * @return list<string>
     */
    // =====================================================================
    // SECTION: SYLLABI / TOS MONITORING
    // =====================================================================

    /**
     * Helper used for year levels for context.
     */
    public static function yearLevelsForContext(?int $collegeId, ?int $semesterId, ?string $courseType = null, ?int $schoolYearId = null): array
    {
        if (! $collegeId || ! $semesterId || ! Schema::hasColumn('dcs_program_courses', 'year_level')) {
            return [];
        }

        // All course types (GE/PE/NSTP/Major) are per-program under the college.
        $programIds = DB::table('dcs_programs')->where('college_id', $collegeId)->pluck('id')->all();
        if ($programIds === []) {
            return [];
        }
        $query = DB::table('dcs_program_courses')
            ->where('semester_id', $semesterId)
            ->whereNotNull('year_level')
            ->where('year_level', '!=', '')
            ->whereIn('program_id', $programIds);

        SettingsRecycleHelper::applyNotDeleted($query, 'dcs_program_courses');
        if ($schoolYearId && Schema::hasColumn('dcs_program_courses', 'school_year_id')) {
            $query->where('school_year_id', $schoolYearId);
        }

        if ($courseType && Schema::hasColumn('dcs_program_courses', 'course_type')) {
            $query->where('course_type', $courseType);
        }

        $found = $query->distinct()->pluck('year_level')->filter()->values()->all();
        if ($courseType) {
            $found = CourseTypeRules::filterYearLevelsForType($courseType, $found);
        }
        $order = array_flip(CourseTypeRules::allYearLevels());
        usort($found, function ($a, $b) use ($order) {
            return ($order[$a] ?? 99) <=> ($order[$b] ?? 99);
        });

        return array_values($found);
    }

    /**
     * Helper used for subtype id.
     */
    public static function subtypeId(string $needle): ?int
    {
        $needle = strtolower($needle);

        return DB::table('dcs_doc_types')
            ->whereNotNull('parent_id')
            ->get(['id', 'doc_type_name'])
            ->first(function ($row) use ($needle) {
                $name = strtolower((string) $row->doc_type_name);
                if ($needle === 'syllabi') {
                    return str_contains($name, 'syllab');
                }
                if ($needle === 'tos') {
                    return str_contains($name, 'tos') || str_contains($name, 'rubric');
                }

                return false;
            })?->id;
    }

    /**
     * Builds the Syllabi/TOS monitoring grid for the Monitoring screen.
     */
    public static function build(?int $collegeId, ?int $schoolYearId, ?int $semesterId, ?string $deadline, ?string $yearLevel = null, ?string $courseType = null, ?int $curriculumId = null): array
    {
        $empty = [
            'ready' => false,
            'rows' => [],
            'totals' => self::emptyTotals(),
            'meta' => [],
            'deadlines' => [],
            'remarks_enabled' => false,
        ];

        if (! $collegeId || ! $schoolYearId || ! $semesterId) {
            return $empty;
        }

        $college = DB::table('dcs_colleges')->where('id', $collegeId)->first();
        $schoolYear = DB::table('dcs_school_years')->where('id', $schoolYearId)->first();
        $semester = DB::table('dcs_semesters')->where('id', $semesterId)->first();
        if (! $college || ! $schoolYear || ! $semester) {
            return $empty;
        }

        $hasYearLevel = Schema::hasColumn('dcs_program_courses', 'year_level');
        if ($yearLevel !== null && $yearLevel !== '') {
            if (! $hasYearLevel || ! in_array($yearLevel, CourseTypeRules::allYearLevels(), true)) {
                $yearLevel = null;
            }
        } else {
            $yearLevel = null;
        }

        $hasCourseType = Schema::hasColumn('dcs_program_courses', 'course_type');
        if ($courseType !== null && $courseType !== '') {
            if (! $hasCourseType || ! in_array($courseType, self::COURSE_TYPES, true)) {
                $courseType = null;
            }
        } else {
            $courseType = null;
        }

        $deadlines = self::availableDeadlines($collegeId, $schoolYearId, $semesterId, $yearLevel, $courseType);
        // Only accept a deadline that exists on syllabi masterlist rows for this filter set.
        if ($deadline && ! in_array($deadline, $deadlines, true)) {
            $deadline = null;
        }

        $programs = DB::table('dcs_programs')
            ->where('college_id', $collegeId)
            ->orderBy('program_code')
            ->get(['id', 'program_code', 'program_name']);

        $hasCurriculum = Schema::hasColumn('dcs_program_courses', 'curriculum_id') && Schema::hasTable('dcs_program_curricula');
        $courseColumns = ['pc.id', 'pc.program_id', 'pc.course_name'];
        if (Schema::hasColumn('dcs_program_courses', 'course_code')) {
            $courseColumns[] = 'pc.course_code';
        }
        if ($hasYearLevel) {
            $courseColumns[] = 'pc.year_level';
        }
        if ($hasCourseType) {
            $courseColumns[] = 'pc.course_type';
        }
        if ($hasCurriculum) {
            $courseColumns[] = 'pc.curriculum_id';
            $courseColumns[] = 'cur.curriculum_name';
        }
        $ids = $programs->pluck('id')->all() ?: [0];
        $coursesQ = DB::table('dcs_program_courses as pc')
            ->where('pc.semester_id', $semesterId)
            ->whereIn('pc.program_id', $ids);
        SettingsRecycleHelper::applyNotDeleted($coursesQ, 'dcs_program_courses', 'pc');
        if ($hasCurriculum) {
            $coursesQ->leftJoin('dcs_program_curricula as cur', 'cur.id', '=', 'pc.curriculum_id');
            if ($curriculumId !== null && $curriculumId > 0) {
                $coursesQ->where('pc.curriculum_id', $curriculumId);
            } else {
                $coursesQ->where(function ($q) use ($schoolYearId) {
                    $q->where(function ($qActive) {
                        $qActive->whereNotNull('pc.curriculum_id')
                            ->where('cur.status', 'active')
                            ->whereNull('cur.deleted_at');
                    });
                    if (Schema::hasColumn('dcs_program_courses', 'school_year_id')) {
                        $q->orWhere(function ($qLegacy) use ($schoolYearId) {
                            $qLegacy->whereNull('pc.curriculum_id')
                                ->where('pc.school_year_id', $schoolYearId);
                        });
                    }
                });
            }
        } elseif (Schema::hasColumn('dcs_program_courses', 'school_year_id')) {
            $coursesQ->where('pc.school_year_id', $schoolYearId);
        }
        if ($hasYearLevel && $yearLevel) {
            $coursesQ->where('pc.year_level', $yearLevel);
        }
        if ($hasCourseType && $courseType) {
            $coursesQ->where('pc.course_type', $courseType);
        }
        if ($hasYearLevel) {
            $coursesQ->orderByRaw("CASE pc.year_level
                WHEN '1st Year' THEN 1
                WHEN '2nd Year' THEN 2
                WHEN '3rd Year' THEN 3
                WHEN '4th Year' THEN 4
                WHEN '5th Year' THEN 5
                ELSE 99 END");
        }
        if (Schema::hasColumn('dcs_program_courses', 'course_code')) {
            $coursesQ->orderBy('pc.course_code');
        }
        $courses = $coursesQ->orderBy('pc.course_name')->orderBy('pc.id')->get($courseColumns);

        // Cohort-based curriculum progression when viewing "All active curricula":
        // Each year level only counts courses from the active curriculum serving that cohort in this S/Y.
        if ($hasCurriculum && ($curriculumId === null || $curriculumId <= 0) && $hasYearLevel) {
            $syStartYear = CurriculumCohortHelper::parseSchoolYearStart((string) ($schoolYear->school_year ?? ''));
            if ($syStartYear !== null) {
                $activeCurriculaByProg = [];
                $curRows = DB::table('dcs_program_curricula')
                    ->whereIn('program_id', $ids)
                    ->where('status', 'active')
                    ->whereNull('deleted_at')
                    ->get(['id', 'program_id', 'effective_year', 'status']);
                foreach ($curRows as $cr) {
                    $activeCurriculaByProg[(int) $cr->program_id][] = [
                        'id' => (int) $cr->id,
                        'effective_year' => $cr->effective_year !== null ? (int) $cr->effective_year : null,
                        'status' => (string) ($cr->status ?: 'active'),
                    ];
                }
                $courses = $courses->filter(function ($c) use ($activeCurriculaByProg, $syStartYear) {
                    $cCurrId = (int) ($c->curriculum_id ?? 0);
                    if ($cCurrId < 1) {
                        return true;
                    }
                    $pid = (int) ($c->program_id ?? 0);
                    $progCurrs = $activeCurriculaByProg[$pid] ?? [];
                    $resolved = CurriculumCohortHelper::resolveCurriculumForYearLevel(
                        $progCurrs,
                        $syStartYear,
                        (string) ($c->year_level ?? '')
                    );

                    return $resolved === null || $resolved === $cCurrId;
                })->values();
            }
        }

        // Flexible course-type servicing college filter (GE Courses, PE Courses, NSTP):
        // - Self-contained campuses/colleges (e.g., Buhi Campus) manage their own Major, GE, PE, and NSTP
        //   independently from Main Campus servicing colleges (CAS / CTDE).
        // - Main Campus colleges:
        //   * Non-servicing colleges (e.g., CCS) exclude GE/PE/NSTP assigned to a servicing college.
        //   * Servicing colleges (e.g., CAS for GE, CTDE for PE/NSTP) automatically pull in SHARED
        //     (program_id IS NULL) courses + any courses of that type from other Main Campus colleges
        //     (excluding self-contained campuses), grouped into a virtual "Shared / Serviced Courses" bucket.
        $servicingMap = \App\Services\DcsGovernanceService::courseTypeServicingMap();
        $selfContainedIds = \App\Services\DcsGovernanceService::selfContainedCollegeIds();
        $isSelfContained = in_array((int) $collegeId, $selfContainedIds, true);

        if ($hasCourseType && ! $isSelfContained && ! empty(array_filter($servicingMap))) {
            $courses = $courses->filter(function ($c) use ($servicingMap, $collegeId) {
                $ct = trim((string) ($c->course_type ?? ''));
                if ($ct === '') {
                    return true;
                }
                foreach ($servicingMap as $key => $ownerCollegeId) {
                    if ($ownerCollegeId !== null && $ownerCollegeId > 0 && strcasecmp($key, $ct) === 0) {
                        return (int) $ownerCollegeId === (int) $collegeId;
                    }
                }

                return true;
            })->values();
        }

        // Determine which shared/serviced course types should be pulled into this college's monitoring:
        // - Main Campus servicing college: types explicitly assigned to this college in $servicingMap.
        // - Self-contained campus (e.g., Buhi Campus): NEVER pulls Main Campus shared/other-college courses;
        //   it strictly monitors only the courses under its own programs.
        $servicedTypesForThisCollege = [];
        if ($hasCourseType && ! $isSelfContained) {
            foreach ($servicingMap as $key => $ownerCollegeId) {
                if ($ownerCollegeId !== null && (int) $ownerCollegeId === (int) $collegeId) {
                    if (! $courseType || strcasecmp($courseType, $key) === 0) {
                        $servicedTypesForThisCollege[] = $key;
                    }
                }
            }
        }

        $servicedExternalColleges = [];
        if ($hasCourseType && ! $isSelfContained && $servicedTypesForThisCollege !== []) {
            $existingNormKeys = [];
            foreach ($courses as $ec) {
                $ePid = $ec->program_id === null ? 0 : (int) $ec->program_id;
                $ek = $ePid . '|' . mb_strtolower(trim((string) ($ec->course_code ?? '')) . '|' . trim((string) ($ec->course_name ?? '')));
                $existingNormKeys[$ek] = true;
            }

            $sharedQ = DB::table('dcs_program_courses as pc')
                ->leftJoin('dcs_programs as p', 'p.id', '=', 'pc.program_id')
                ->leftJoin('dcs_colleges as oc', 'oc.id', '=', 'p.college_id')
                ->where('pc.semester_id', $semesterId)
                ->whereIn('pc.course_type', $servicedTypesForThisCollege);
            SettingsRecycleHelper::applyNotDeleted($sharedQ, 'dcs_program_courses', 'pc');
            if ($hasCurriculum) {
                $sharedQ->leftJoin('dcs_program_curricula as cur', 'cur.id', '=', 'pc.curriculum_id');
            }
            if ($hasYearLevel && $yearLevel) {
                $sharedQ->where('pc.year_level', $yearLevel);
            }
            // Main Campus servicing college pulls SHARED (program_id IS NULL) + other Main Campus colleges'
            // courses of that type, strictly excluding self-contained campuses (e.g., Buhi Campus).
            $sharedQ->where(function ($q) use ($collegeId, $selfContainedIds) {
                $q->whereNull('pc.program_id')
                    ->orWhere(function ($qOther) use ($collegeId, $selfContainedIds) {
                        $qOther->whereNotNull('p.college_id')
                            ->where('p.college_id', '!=', $collegeId);
                        if ($selfContainedIds !== []) {
                            $qOther->whereNotIn('p.college_id', $selfContainedIds);
                        }
                    });
            });
            $sharedQ->where(function ($q) use ($hasCurriculum, $schoolYearId) {
                if ($hasCurriculum) {
                    $q->whereNull('pc.curriculum_id')
                        ->orWhere(function ($qa) {
                            $qa->where('cur.status', 'active')->whereNull('cur.deleted_at');
                        });
                } elseif (Schema::hasColumn('dcs_program_courses', 'school_year_id')) {
                    $q->whereNull('pc.school_year_id')->orWhere('pc.school_year_id', $schoolYearId);
                }
            });

            $sharedCols = array_merge($courseColumns, [
                'p.college_id as _ext_college_id',
                'p.program_code as _ext_program_code',
                'p.program_name as _ext_program_name',
                'oc.college_code as _ext_college_code',
                'oc.college_name as _ext_college_name',
            ]);
            $extraCourses = $sharedQ
                ->orderBy('oc.college_code')
                ->orderBy('p.program_code')
                ->orderBy('pc.course_name')
                ->orderBy('pc.id')
                ->get($sharedCols);

            $servicedTypesText = implode(', ', $servicedTypesForThisCollege);
            foreach ($extraCourses as $xc) {
                $extPid = $xc->program_id !== null ? (int) $xc->program_id : 0;
                $extCid = (int) ($xc->_ext_college_id ?? 0);
                $xk = $extPid . '|' . mb_strtolower(trim((string) ($xc->course_code ?? '')) . '|' . trim((string) ($xc->course_name ?? '')));
                if (isset($existingNormKeys[$xk])) {
                    continue;
                }
                $existingNormKeys[$xk] = true;

                if ($extCid > 0 && $extPid > 0) {
                    $syntheticId = -$extCid; // 1 row per serviced college; View Courses groups by Course Type · Program · Year
                    $xc->program_id = $syntheticId;
                    $pCode = trim((string) ($xc->_ext_program_code ?? ''));
                    $pName = trim((string) ($xc->_ext_program_name ?? ''));
                    $xc->_serviced_program_label = $pCode !== '' ? $pCode : ($pName !== '' ? $pName : "Program #{$extPid}");
                    $xc->_is_serviced_row = true;
                    if (! isset($servicedExternalColleges[$extCid])) {
                        $cCode = trim((string) ($xc->_ext_college_code ?? ''));
                        $cName = trim((string) ($xc->_ext_college_name ?? ''));
                        $displayCode = $cCode !== '' ? $cCode : ($cName !== '' ? $cName : "College #{$extCid}");
                        $displayName = $cName !== '' ? $cName : $displayCode;
                        if ($servicedTypesText !== '') {
                            $displayName .= " — Serviced: {$servicedTypesText}";
                        }
                        $servicedExternalColleges[$extCid] = (object) [
                            'id' => $syntheticId,
                            'program_code' => $displayCode,
                            'program_name' => $displayName,
                        ];
                    }
                } else {
                    $xc->program_id = null; // Legacy unassigned shared catalog row (id = 0)
                    $xc->_is_serviced_row = true;
                }
                $courses->push($xc);
            }
        }

        foreach ($servicedExternalColleges as $extCol) {
            $programs->push($extCol);
        }

        $coursesByProgram = $courses->groupBy(fn ($c) => $c->program_id === null ? 0 : (int) $c->program_id);
        if ($coursesByProgram->has(0) && $coursesByProgram->get(0)->isNotEmpty()) {
            $servicedLabel = $servicedTypesForThisCollege !== []
                ? 'Unassigned / General Shared (' . implode(', ', $servicedTypesForThisCollege) . ')'
                : 'Unassigned / General Shared Courses';
            $programs->push((object) [
                'id' => 0,
                'program_code' => 'SHARED',
                'program_name' => $servicedLabel,
            ]);
        }

        $syllabiTypeId = self::subtypeId('syllabi');
        $tosTypeId = self::subtypeId('tos');

        $allCatalogCourseIds = $courses->pluck('id')->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->unique()->values()->all();
        $submissions = self::loadSubmissions($collegeId, $schoolYearId, $semesterId, $deadline, $yearLevel, $courseType, $allCatalogCourseIds);
        // Remarks work for the loaded college/year/semester; scoped to the
        // selected deadline, or to OVERALL_DEADLINE when viewing all.
        $remarksEnabled = true;
        $statusDeadline = $deadline ?: self::OVERALL_DEADLINE;
        $savedByProgram = self::savedStatusMap($collegeId, $schoolYearId, $semesterId, $statusDeadline);

        $rows = [];
        $totals = self::emptyTotals();

        foreach ($programs as $program) {
            $catalog = $coursesByProgram->get((int) $program->id, collect());
            $catalogIds = $catalog->pluck('id')->all();

            $syllabiSubs = $submissions
                ->filter(fn ($row) => (int) $program->id === 0
                    ? ((int) ($row->program_id ?? 0) === 0 || in_array((int) ($row->course_id ?? 0), $catalogIds, true))
                    : ($catalogIds !== []
                        ? in_array((int) ($row->course_id ?? 0), $catalogIds, true)
                        : (int) ($row->program_id ?? 0) === (int) $program->id))
                ->where('sub_type_id', $syllabiTypeId);
            $tosSubs = $submissions
                ->filter(fn ($row) => (int) $program->id === 0
                    ? ((int) ($row->program_id ?? 0) === 0 || in_array((int) ($row->course_id ?? 0), $catalogIds, true))
                    : ($catalogIds !== []
                        ? in_array((int) ($row->course_id ?? 0), $catalogIds, true)
                        : (int) ($row->program_id ?? 0) === (int) $program->id))
                ->where('sub_type_id', $tosTypeId);

            $syllabiActualIds = $syllabiSubs->pluck('course_id')->unique()->filter()->values();
            $tosActualIds = $tosSubs->pluck('course_id')->unique()->filter()->values();

            $target = count($catalogIds);
            $syllabiActual = $syllabiActualIds->intersect($catalogIds)->count();
            if ($target === 0) {
                $syllabiActual = $syllabiActualIds->count();
            }
            $syllabiLacking = max(0, $target - $syllabiActual);
            $lackingNames = self::lackingCourseLabels($catalog, $syllabiActualIds);
            $lackingGroups = self::lackingCoursesByYear($catalog, $syllabiActualIds);
            $syllabiLackingDetailedGroups = self::detailedCoursesByYear($catalog, $syllabiActualIds, false);
            $syllabiControlledGroups = self::detailedCoursesByYear($catalog, $syllabiActualIds, true);

            $tosTarget = $target;
            $tosActual = $tosActualIds->intersect($catalogIds)->count();
            if ($tosTarget === 0) {
                $tosActual = $tosActualIds->count();
            }

            $drfCourseIds = $syllabiSubs
                ->filter(fn ($row) => (int) $row->drf_actual > 0)
                ->pluck('course_id')
                ->unique()
                ->filter()
                ->values();
            $drfActual = $drfCourseIds->intersect($catalogIds)->count();
            if ($target === 0) {
                $drfActual = $drfCourseIds->count();
            }
            $drfLackingNames = self::lackingCourseLabels($catalog, $drfCourseIds);
            $drfLackingGroups = self::lackingCoursesByYear($catalog, $drfCourseIds);
            $tosDrfCourseIds = $tosSubs
                ->filter(fn ($row) => (int) $row->drf_actual > 0)
                ->pluck('course_id')
                ->unique()
                ->filter()
                ->values();
            $tosDrfActual = $tosDrfCourseIds->intersect($catalogIds)->count();
            if ($tosTarget === 0) {
                $tosDrfActual = $tosDrfCourseIds->count();
            }
            $tosLacking = max(0, $tosTarget - $tosActual);
            $tosLackingNames = self::lackingCourseLabels($catalog, $tosActualIds);
            $tosLackingGroups = self::lackingCoursesByYear($catalog, $tosActualIds);
            $tosLackingDetailedGroups = self::detailedCoursesByYear($catalog, $tosActualIds, false);
            $tosControlledGroups = self::detailedCoursesByYear($catalog, $tosActualIds, true);
            $tosDrfLackingNames = self::lackingCourseLabels($catalog, $tosDrfCourseIds);
            $tosDrfLackingGroups = self::lackingCoursesByYear($catalog, $tosDrfCourseIds);

            $saved = $savedByProgram[(int) $program->id] ?? [];
            $syllabiStatus = $saved['syllabi'] ?? self::suggestStatus($syllabiActual, $target, $syllabiSubs, $deadline);
            $tosStatus = $saved['tos'] ?? self::suggestStatus($tosActual, $tosTarget, $tosSubs, $deadline);

            $row = [
                'program_id' => (int) $program->id,
                'program_code' => $program->program_code,
                'program_name' => $program->program_name,
                'syllabi_label' => $syllabiActual . ' / ' . $target,
                'syllabi_target' => $target,
                'syllabi_actual' => $syllabiActual,
                'syllabi_pct' => self::pct($syllabiActual, $target),
                'syllabi_lacking' => $syllabiLacking,
                'syllabi_lacking_names' => $lackingNames,
                'syllabi_lacking_groups' => $lackingGroups,
                'syllabi_lacking_detailed_groups' => $syllabiLackingDetailedGroups,
                'syllabi_controlled_groups' => $syllabiControlledGroups,
                'tos_controlled_groups' => $tosControlledGroups,
                'tos_lacking_detailed_groups' => $tosLackingDetailedGroups,
                'submission_dates' => self::uniqueDates($syllabiSubs, 'date_received'),
                'effectivity_date' => self::uniqueDates($syllabiSubs, 'effectivity_date'),
                'released_date' => self::uniqueDates($syllabiSubs, 'released_date'),
                'drf_label' => $drfActual . ' / ' . $target,
                'drf_target' => $target,
                'drf_actual' => $drfActual,
                'drf_pct' => self::pct($drfActual, $target),
                'drf_lacking' => count($drfLackingNames),
                'drf_lacking_names' => $drfLackingNames,
                'drf_lacking_groups' => $drfLackingGroups,
                'drf_received' => self::uniqueDates($syllabiSubs, 'drf_received_date'),
                'syllabi_status' => $syllabiStatus,
                'tos_courses' => $catalog
                    ->filter(fn ($c) => $tosActualIds->contains($c->id))
                    ->map(fn ($c) => self::courseLabel($c))
                    ->values()
                    ->all(),
                'tos_target' => $tosTarget,
                'tos_actual' => $tosActual,
                'tos_pct' => self::pct($tosActual, $tosTarget),
                'tos_label' => $tosActual . ' / ' . $tosTarget,
                'tos_lacking' => $tosLacking,
                'tos_lacking_names' => $tosLackingNames,
                'tos_lacking_groups' => $tosLackingGroups,
                'tos_submission_dates' => self::uniqueDates($tosSubs, 'date_received'),
                'tos_effectivity_date' => self::uniqueDates($tosSubs, 'effectivity_date'),
                'tos_released_date' => self::uniqueDates($tosSubs, 'released_date'),
                'tos_drf_label' => $tosDrfActual . ' / ' . $tosTarget,
                'tos_drf_target' => $tosTarget,
                'tos_drf_actual' => $tosDrfActual,
                'tos_drf_pct' => self::pct($tosDrfActual, $tosTarget),
                'tos_drf_lacking' => count($tosDrfLackingNames),
                'tos_drf_lacking_names' => $tosDrfLackingNames,
                'tos_drf_lacking_groups' => $tosDrfLackingGroups,
                'tos_drf_received' => self::uniqueDates($tosSubs, 'drf_received_date'),
                'tos_status' => $tosStatus,
            ];

            $rows[] = $row;
            $totals['syllabi_target'] += $target;
            $totals['syllabi_actual'] += $syllabiActual;
            $totals['syllabi_lacking'] += $syllabiLacking;
            $totals['drf_target'] += $target;
            $totals['drf_actual'] += $drfActual;
            $totals['drf_lacking'] += count($drfLackingNames);
            $totals['tos_target'] += $tosTarget;
            $totals['tos_actual'] += $tosActual;
            $totals['tos_lacking'] += $tosLacking;
            $totals['tos_drf_target'] += $tosTarget;
            $totals['tos_drf_actual'] += $tosDrfActual;
            $totals['tos_drf_lacking'] += count($tosDrfLackingNames);
        }

        $totals['syllabi_pct'] = self::pct($totals['syllabi_actual'], $totals['syllabi_target']);
        $totals['drf_pct'] = self::pct($totals['drf_actual'], $totals['drf_target']);
        $totals['tos_pct'] = self::pct($totals['tos_actual'], $totals['tos_target']);
        $totals['tos_drf_pct'] = self::pct($totals['tos_drf_actual'], $totals['tos_drf_target']);

        return [
            'ready' => true,
            'rows' => $rows,
            'totals' => $totals,
            'deadlines' => $deadlines,
            'remarks_enabled' => $remarksEnabled,
            'meta' => [
                'college' => $college->college_name,
                'college_code' => $college->college_code,
                'school_year' => $schoolYear->school_year,
                'semester' => $semester->semester_name,
                'year_level' => $yearLevel,
                'course_type' => $courseType,
                'deadline' => $deadline ? self::formatDate($deadline) : null,
            ],
        ];
    }

    /**
     * Distinct masterlist deadlines from syllabi registrations for this college/year/semester.
     * @return list<string> Y-m-d dates
     */
    public static function availableDeadlines(int $collegeId, int $schoolYearId, int $semesterId, ?string $yearLevel = null, ?string $courseType = null): array
    {
        $query = DB::table('dcs_syllabi as s')
            ->join('dcs_masterlist_registration as ml', 'ml.request_id', '=', 's.request_id')
            ->where('s.college_id', $collegeId)
            ->where('s.school_year_id', $schoolYearId)
            ->where('s.semester_id', $semesterId)
            ->whereNotNull('ml.deadline');

        $needsCourseJoin = ($yearLevel && Schema::hasColumn('dcs_program_courses', 'year_level'))
            || ($courseType && Schema::hasColumn('dcs_program_courses', 'course_type'));
        if ($needsCourseJoin) {
            $query->join('dcs_program_courses as pc', 'pc.id', '=', 's.course_id');
            if ($yearLevel && Schema::hasColumn('dcs_program_courses', 'year_level')) {
                $query->where('pc.year_level', $yearLevel);
            }
            if ($courseType && Schema::hasColumn('dcs_program_courses', 'course_type')) {
                $query->where('pc.course_type', $courseType);
            }
        }

        if (Schema::hasColumn('dcs_document_requests', 'deleted_at')) {
            $query->join('dcs_document_requests as dr', 'dr.id', '=', 's.request_id')
                ->whereNull('dr.deleted_at');
        }

        if (Schema::hasColumn('dcs_masterlist_registration', 'revision_status')) {
            $query->where('ml.revision_status', '!=', 'obsolete');
        }

        return $query
            ->orderBy('ml.deadline')
            ->distinct()
            ->pluck('ml.deadline')
            ->map(fn ($d) => Carbon::parse($d)->format('Y-m-d'))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Loads or finds data for load submissions.
     */
    private static function loadSubmissions(int $collegeId, int $schoolYearId, int $semesterId, ?string $deadline, ?string $yearLevel = null, ?string $courseType = null, array $catalogCourseIds = [])
    {
        $query = DB::table('dcs_syllabi as s')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 's.request_id')
            ->leftJoin(DB::raw('(SELECT DISTINCT ON (request_id) * FROM dcs_masterlist_registration ORDER BY request_id, id DESC) as ml'), 'ml.request_id', '=', 's.request_id')
            ->leftJoin(DB::raw('(SELECT DISTINCT ON (request_id) * FROM dcs_document_distribution ORDER BY request_id, id DESC) as dist'), 'dist.request_id', '=', 's.request_id')
            ->leftJoin('dcs_program_courses as pc', 'pc.id', '=', 's.course_id')
            ->where(function ($q) use ($collegeId, $catalogCourseIds) {
                $q->where('s.college_id', $collegeId);
                if ($catalogCourseIds !== []) {
                    $q->orWhereIn('s.course_id', $catalogCourseIds);
                }
            })
            ->where('s.school_year_id', $schoolYearId)
            ->where('s.semester_id', $semesterId)
            ->where('s.is_available', true);

        if (Schema::hasColumn('dcs_document_requests', 'deleted_at')) {
            $query->whereNull('dr.deleted_at');
        }
        RegisterQueryHelper::applyExcludeDrafts($query, 'dr');

        if ($yearLevel && Schema::hasColumn('dcs_program_courses', 'year_level')) {
            $query->where('pc.year_level', $yearLevel);
        }
        if ($courseType && Schema::hasColumn('dcs_program_courses', 'course_type')) {
            $query->where('pc.course_type', $courseType);
        }

        if ($deadline) {
            $query->whereDate('ml.deadline', $deadline);
        }

        if (Schema::hasColumn('dcs_masterlist_registration', 'revision_status')) {
            $query->where(function ($q) {
                $q->whereNull('ml.revision_status')
                    ->orWhere('ml.revision_status', '!=', 'obsolete');
            });
        }

        $rows = $query->get([
            's.id',
            's.program_id',
            's.course_id',
            's.no_copies',
            's.date_received',
            'pc.course_name',
            'dr.sub_type_id',
            'ml.effectivity_date',
            'ml.deadline',
            'dist.doc_distribution_date_actual as released_date',
            'dist.remarks',
        ]);

        $drfBySyllabi = collect();
        if ($rows->isNotEmpty() && Schema::hasTable('dcs_syllabi_drf')) {
            $drfBySyllabi = DB::table('dcs_syllabi_drf')
                ->whereIn('syllabi_id', $rows->pluck('id')->all())
                ->get(['syllabi_id', 'is_drf_available', 'drf_received_date'])
                ->groupBy('syllabi_id');
        }

        return $rows->map(function ($row) use ($drfBySyllabi) {
            $drfs = $drfBySyllabi->get($row->id, collect());
            $row->drf_rows = $drfs->count();
            $row->drf_actual = $drfs->where('is_drf_available', true)->count();
            $row->drf_received_date = $drfs->pluck('drf_received_date')->filter()->unique()->implode(',');

            return $row;
        });
    }

    /**
     * Saves a monitoring remark/status for a syllabi/TOS row.
     */
    public static function saveStatus(
        int $collegeId,
        int $schoolYearId,
        int $semesterId,
        int $programId,
        string $section,
        ?string $deadline,
        string $status
    ): void {
        if (! Schema::hasTable('dcs_syllabi_monitoring_status')) {
            return;
        }
        if (! isset(self::REMARKS[$status]) && $status !== '') {
            return;
        }

        // Scope remarks to the selected deadline, or overall when none picked.
        $deadline = $deadline ? Carbon::parse($deadline)->format('Y-m-d') : self::OVERALL_DEADLINE;
        if ($deadline !== self::OVERALL_DEADLINE) {
            $allowed = self::availableDeadlines($collegeId, $schoolYearId, $semesterId);
            if (! in_array($deadline, $allowed, true)) {
                return;
            }
        }

        $keys = [
            'college_id' => $collegeId,
            'school_year_id' => $schoolYearId,
            'semester_id' => $semesterId,
            'program_id' => $programId,
            'section' => $section === 'tos' ? 'tos' : 'syllabi',
            'deadline' => $deadline,
        ];

        $existing = DB::table('dcs_syllabi_monitoring_status')->where($keys)->first();
        $now = now();
        if ($status === '') {
            if ($existing) {
                DB::table('dcs_syllabi_monitoring_status')->where('id', $existing->id)->delete();
                RegisterPersistHelper::logAdminChange(
                    'Cleared syllabi monitoring — program #' . $programId . ' ' . $keys['section']
                );
            }
            return;
        }

        if ($existing) {
            DB::table('dcs_syllabi_monitoring_status')->where('id', $existing->id)->update([
                'status' => $status,
                'updated_at' => $now,
            ]);
            RegisterPersistHelper::logAdminChange(
                'Updated syllabi monitoring — program #' . $programId . ' ' . $keys['section'] . ': ' . $status
            );
            return;
        }

        DB::table('dcs_syllabi_monitoring_status')->insert($keys + [
            'status' => $status,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        RegisterPersistHelper::logAdminChange(
            'Set syllabi monitoring — program #' . $programId . ' ' . $keys['section'] . ': ' . $status
        );
    }

    /**
     * Saves data for saved status map.
     */
    private static function savedStatusMap(int $collegeId, int $schoolYearId, int $semesterId, string $deadline): array
    {
        if (! Schema::hasTable('dcs_syllabi_monitoring_status')) {
            return [];
        }

        $map = [];
        $rows = DB::table('dcs_syllabi_monitoring_status')
            ->where('college_id', $collegeId)
            ->where('school_year_id', $schoolYearId)
            ->where('semester_id', $semesterId)
            ->whereDate('deadline', $deadline)
            ->get(['program_id', 'section', 'status']);
        foreach ($rows as $row) {
            $map[(int) $row->program_id][(string) $row->section] = $row->status;
        }

        return $map;
    }

    /**
     * Helper used for suggest status.
     */
    private static function suggestStatus(int $actual, int $target, $subs, ?string $deadline): string
    {
        if ($target > 0 && $actual < $target) {
            return 'incomplete';
        }
        if ($deadline) {
            foreach ($subs as $row) {
                if (! empty($row->date_received) && Carbon::parse($row->date_received)->gt(Carbon::parse($deadline)->endOfDay())) {
                    return 'late_submission';
                }
            }
        }
        $released = 0;
        foreach ($subs as $row) {
            if (! empty($row->released_date)) {
                $released++;
            }
        }
        if ($actual > 0 && $released >= $actual) {
            return 'released';
        }
        if ($target > 0 && $actual >= $target) {
            return 'controlled';
        }

        return '';
    }

    /**
     * Helper used for course label.
     */
    private static function courseLabel(object $course): string
    {
        $code = trim((string) ($course->course_code ?? ''));
        $name = trim((string) ($course->course_name ?? ''));
        $year = trim((string) ($course->year_level ?? ''));
        $base = $code !== '' ? $code : $name;
        if ($year !== '') {
            return $base . ' (' . $year . ')';
        }

        return $base;
    }

    /**
     * Helper used for lacking course labels.
     * @param \Illuminate\Support\Collection<int, object> $catalog
     * @param \Illuminate\Support\Collection<int, mixed> $submittedIds
     * @return list<string>
     */
    private static function lackingCourseLabels($catalog, $submittedIds): array
    {
        return $catalog
            ->reject(fn ($c) => $submittedIds->contains($c->id))
            ->map(fn ($c) => self::courseLabel($c))
            ->values()
            ->all();
    }

    /**
     * Groups controlled or lacking courses by year level with full course code, name, and curriculum tag.
     *
     * @param \Illuminate\Support\Collection<int, object> $catalog
     * @param \Illuminate\Support\Collection<int, mixed> $submittedIds
     * @return list<array{year: string, courses: list<string>}>
     */
    private static function detailedCoursesByYear($catalog, $submittedIds, bool $controlled): array
    {
        $byYear = [];
        $subByYear = [];
        $filtered = $controlled
            ? $catalog->filter(fn ($c) => $submittedIds->contains($c->id))
            : $catalog->reject(fn ($c) => $submittedIds->contains($c->id));

        foreach ($filtered as $course) {
            $year = trim((string) ($course->year_level ?? ''));
            $yearKey = $year !== '' ? $year : 'Unspecified';
            $progLbl = trim((string) ($course->_serviced_program_label ?? ''));
            $ctLbl = ! empty($course->_is_serviced_row) ? trim((string) ($course->course_type ?? '')) : '';
            $groupKey = $ctLbl !== '' ? ($ctLbl . ' · ' . $yearKey) : $yearKey;
            $code = trim((string) ($course->course_code ?? ''));
            $name = trim((string) ($course->course_name ?? ''));
            $curr = trim((string) ($course->curriculum_name ?? ''));
            $label = $code !== '' && $name !== '' ? ($code . ' — ' . $name) : ($code !== '' ? $code : $name);
            if ($label === '') {
                continue;
            }
            if ($curr !== '') {
                $label .= ' [' . $curr . ']';
            }
            $byYear[$groupKey][] = $label;
            if ($progLbl !== '') {
                $subByYear[$groupKey][$progLbl][] = $label;
            }
        }

        $order = array_flip(CourseTypeRules::allYearLevels());
        $ctOrder = ['Major' => 1, 'GE Courses' => 2, 'PE Courses' => 3, 'NSTP' => 4];
        uksort($byYear, static function (string $a, string $b) use ($order, $ctOrder): int {
            $aParts = explode(' · ', $a);
            $bParts = explode(' · ', $b);
            $aYear = array_pop($aParts);
            $bYear = array_pop($bParts);
            $pa = $aParts[0] ?? '';
            $pb = $bParts[0] ?? '';
            if ($pa !== '' || $pb !== '') {
                $ca = $ctOrder[$pa] ?? 99;
                $cb = $ctOrder[$pb] ?? 99;
                if ($ca !== $cb) {
                    return $ca <=> $cb;
                }
                $cmp = strcasecmp($pa, $pb);
                if ($cmp !== 0) {
                    return $cmp;
                }
            }
            $oa = $order[$aYear] ?? ($aYear === 'Unspecified' ? 999 : 500);
            $ob = $order[$bYear] ?? ($bYear === 'Unspecified' ? 999 : 500);

            return $oa !== $ob ? ($oa <=> $ob) : strcasecmp($aYear, $bYear);
        });

        $groups = [];
        foreach ($byYear as $year => $courses) {
            $subgroups = [];
            if (! empty($subByYear[$year])) {
                $subMap = $subByYear[$year];
                uksort($subMap, static fn (string $a, string $b): int => strcasecmp($a, $b));
                foreach ($subMap as $pLbl => $pCourses) {
                    $subgroups[] = ['label' => $pLbl, 'courses' => $pCourses];
                }
            }
            $groups[] = [
                'year' => $year,
                'courses' => $courses,
                'subgroups' => $subgroups,
            ];
        }

        return $groups;
    }

    /**
     * Groups lacking courses by year level for structured vertical display.
     *
     * @param \Illuminate\Support\Collection<int, object> $catalog
     * @param \Illuminate\Support\Collection<int, mixed> $submittedIds
     * @return list<array{year: string, courses: list<string>}>
     */
    private static function lackingCoursesByYear($catalog, $submittedIds): array
    {
        $byYear = [];
        foreach ($catalog->reject(fn ($c) => $submittedIds->contains($c->id)) as $course) {
            $year = trim((string) ($course->year_level ?? ''));
            $yearKey = $year !== '' ? $year : 'Unspecified';
            $code = trim((string) ($course->course_code ?? ''));
            $name = trim((string) ($course->course_name ?? ''));
            $label = $code !== '' ? $code : $name;
            if ($label === '') {
                continue;
            }
            $byYear[$yearKey][] = $label;
        }

        if ($byYear === []) {
            return [];
        }

        $order = array_flip(CourseTypeRules::allYearLevels());
        uksort($byYear, function (string $a, string $b) use ($order): int {
            $oa = $order[$a] ?? ($a === 'Unspecified' ? 999 : 500);
            $ob = $order[$b] ?? ($b === 'Unspecified' ? 999 : 500);

            return $oa !== $ob ? ($oa <=> $ob) : strcasecmp($a, $b);
        });

        $groups = [];
        foreach ($byYear as $year => $courses) {
            $groups[] = [
                'year' => $year,
                'courses' => array_values($courses),
            ];
        }

        return $groups;
    }

    /**
     * Helper used for pct.
     */
    private static function pct(int $actual, int $target): ?float
    {
        if ($target <= 0) {
            return null;
        }

        return round(($actual / $target) * 100, 1);
    }

    /**
     * Helper used for unique dates.
     */
    private static function uniqueDates($subs, string $field): string
    {
        $dates = [];
        foreach ($subs as $row) {
            $raw = $row->{$field} ?? null;
            if ($field === 'drf_received_date' && is_string($raw) && str_contains($raw, ',')) {
                foreach (explode(',', $raw) as $part) {
                    $formatted = self::formatDate(trim($part));
                    if ($formatted) {
                        $dates[$formatted] = true;
                    }
                }
                continue;
            }
            $formatted = $field === 'effectivity_date'
                ? (RegisterQueryHelper::formatSmartDate($raw) ?: null)
                : self::formatDate($raw);
            if ($formatted) {
                $dates[$formatted] = true;
            }
        }

        return implode(', ', array_keys($dates));
    }

    /**
     * Helper used for unique text.
     */
    private static function uniqueText($subs, string $field): string
    {
        $values = [];
        foreach ($subs as $row) {
            $text = trim((string) ($row->{$field} ?? ''));
            if ($text !== '') {
                $values[$text] = true;
            }
        }

        return implode('; ', array_keys($values));
    }

    /**
     * Builds or formats data for format date.
     */
    private static function formatDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return Carbon::parse($value)->format('m/d/Y');
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Helper used for empty totals.
     */
    private static function emptyTotals(): array
    {
        return [
            'syllabi_target' => 0,
            'syllabi_actual' => 0,
            'syllabi_pct' => null,
            'syllabi_lacking' => 0,
            'drf_target' => 0,
            'drf_actual' => 0,
            'drf_pct' => null,
            'drf_lacking' => 0,
            'tos_target' => 0,
            'tos_actual' => 0,
            'tos_pct' => null,
            'tos_lacking' => 0,
            'tos_drf_target' => 0,
            'tos_drf_actual' => 0,
            'tos_drf_pct' => null,
            'tos_drf_lacking' => 0,
        ];
    }
}
