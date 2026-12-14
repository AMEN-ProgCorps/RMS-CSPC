<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('dcs_program_curricula')) {
            Schema::create('dcs_program_curricula', function (Blueprint $table) {
                $table->id();
                $table->foreignId('program_id')
                    ->constrained('dcs_programs')
                    ->cascadeOnDelete();
                $table->string('curriculum_name', 160);
                $table->unsignedSmallInteger('effective_year')->nullable();
                $table->string('status', 20)->default('active'); // active | phased_out
                $table->boolean('is_default_for_new')->default(false);
                $table->text('notes')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->softDeletes();
                $table->timestamps();

                $table->index(['program_id', 'status'], 'dcs_prog_curricula_prog_status_idx');
            });

            if (Schema::getConnection()->getDriverName() === 'pgsql') {
                DB::statement(
                    'CREATE UNIQUE INDEX dcs_prog_curricula_name_uq
                     ON dcs_program_curricula (program_id, LOWER(TRIM(curriculum_name)))
                     WHERE deleted_at IS NULL'
                );
            } else {
                Schema::table('dcs_program_curricula', function (Blueprint $table) {
                    $table->unique(['program_id', 'curriculum_name'], 'dcs_prog_curricula_name_uq');
                });
            }
        }

        if (! Schema::hasTable('dcs_course_equivalencies')) {
            Schema::create('dcs_course_equivalencies', function (Blueprint $table) {
                $table->id();
                $table->foreignId('program_id')
                    ->constrained('dcs_programs')
                    ->cascadeOnDelete();
                $table->foreignId('old_course_id')
                    ->constrained('dcs_program_courses')
                    ->cascadeOnDelete();
                $table->foreignId('new_course_id')
                    ->constrained('dcs_program_courses')
                    ->cascadeOnDelete();
                $table->string('remarks', 255)->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();

                $table->unique(['old_course_id', 'new_course_id'], 'dcs_course_equiv_old_new_uq');
                $table->index('program_id', 'dcs_course_equiv_prog_idx');
            });
        }

        if (Schema::hasTable('dcs_program_courses')) {
            if (! Schema::hasColumn('dcs_program_courses', 'curriculum_id')) {
                Schema::table('dcs_program_courses', function (Blueprint $table) {
                    $table->foreignId('curriculum_id')
                        ->nullable()
                        ->after('program_id')
                        ->constrained('dcs_program_curricula')
                        ->nullOnDelete();
                    $table->index(['program_id', 'curriculum_id'], 'dcs_prog_courses_prog_curr_idx');
                });
            }

            $this->backfillCurriculaFromExistingCourses();
            $this->rebuildCourseUniqueIndexes();
        }

        if (Schema::hasTable('dcs_office_intake_drf')) {
            if (! Schema::hasColumn('dcs_office_intake_drf', 'curriculum_id')) {
                Schema::table('dcs_office_intake_drf', function (Blueprint $table) {
                    $table->unsignedBigInteger('curriculum_id')->nullable()->after('program_id');
                    $table->foreign('curriculum_id', 'dcs_ofi_drf_curriculum_fk')
                        ->references('id')->on('dcs_program_curricula')->nullOnDelete();
                    $table->index('curriculum_id', 'dcs_ofi_drf_curriculum_idx');
                });
            }

            if (Schema::hasColumn('dcs_office_intake_drf', 'course_id') && Schema::hasColumn('dcs_program_courses', 'curriculum_id')) {
                DB::statement(
                    'UPDATE dcs_office_intake_drf AS d
                     SET curriculum_id = c.curriculum_id
                     FROM dcs_program_courses AS c
                     WHERE d.course_id = c.id
                       AND d.curriculum_id IS NULL
                       AND c.curriculum_id IS NOT NULL'
                );
            }
        }

        if (Schema::hasTable('dcs_syllabi')) {
            if (! Schema::hasColumn('dcs_syllabi', 'curriculum_id')) {
                Schema::table('dcs_syllabi', function (Blueprint $table) {
                    $table->unsignedBigInteger('curriculum_id')->nullable()->after('program_id');
                    $table->foreign('curriculum_id', 'dcs_syllabi_curriculum_fk')
                        ->references('id')->on('dcs_program_curricula')->nullOnDelete();
                    $table->index('curriculum_id', 'dcs_syllabi_curriculum_idx');
                });
            }

            if (Schema::hasColumn('dcs_syllabi', 'course_id') && Schema::hasColumn('dcs_program_courses', 'curriculum_id')) {
                DB::statement(
                    'UPDATE dcs_syllabi AS s
                     SET curriculum_id = c.curriculum_id
                     FROM dcs_program_courses AS c
                     WHERE s.course_id = c.id
                       AND s.curriculum_id IS NULL
                       AND c.curriculum_id IS NOT NULL'
                );
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('dcs_syllabi') && Schema::hasColumn('dcs_syllabi', 'curriculum_id')) {
            Schema::table('dcs_syllabi', function (Blueprint $table) {
                try {
                    $table->dropForeign('dcs_syllabi_curriculum_fk');
                } catch (\Throwable) {
                }
                $table->dropColumn('curriculum_id');
            });
        }

        if (Schema::hasTable('dcs_office_intake_drf') && Schema::hasColumn('dcs_office_intake_drf', 'curriculum_id')) {
            Schema::table('dcs_office_intake_drf', function (Blueprint $table) {
                try {
                    $table->dropForeign('dcs_ofi_drf_curriculum_fk');
                } catch (\Throwable) {
                }
                $table->dropColumn('curriculum_id');
            });
        }

        if (Schema::hasTable('dcs_program_courses')) {
            $this->dropIndexIfExists('dcs_program_courses', 'program_courses_curriculum_name_unique');
            $this->dropIndexIfExists('dcs_program_courses', 'program_courses_curriculum_code_unique');

            if (Schema::hasColumn('dcs_program_courses', 'curriculum_id')) {
                Schema::table('dcs_program_courses', function (Blueprint $table) {
                    $table->dropConstrainedForeignId('curriculum_id');
                });
            }
        }

        Schema::dropIfExists('dcs_course_equivalencies');
        Schema::dropIfExists('dcs_program_curricula');
    }

    private function backfillCurriculaFromExistingCourses(): void
    {
        $hasSy = Schema::hasColumn('dcs_program_courses', 'school_year_id');
        $programs = DB::table('dcs_programs')->get(['id', 'program_code', 'program_name'])->keyBy('id');
        $schoolYears = Schema::hasTable('dcs_school_years')
            ? DB::table('dcs_school_years')->get(['id', 'school_year'])->keyBy('id')
            : collect();

        $groupsQ = DB::table('dcs_program_courses')
            ->whereNotNull('program_id')
            ->whereNull('curriculum_id')
            ->select($hasSy ? ['program_id', 'school_year_id'] : ['program_id'])
            ->distinct();

        $groups = $groupsQ->get();
        $now = now();
        $latestByProgram = [];

        foreach ($groups as $g) {
            $pid = (int) $g->program_id;
            if ($pid < 1 || ! $programs->has($pid)) {
                continue;
            }
            $prog = $programs->get($pid);
            $progLabel = trim((string) ($prog->program_code ?: $prog->program_name ?: 'Program'));
            $syId = $hasSy ? ($g->school_year_id !== null ? (int) $g->school_year_id : null) : null;
            $syLabel = ($syId && $schoolYears->has($syId))
                ? trim((string) $schoolYears->get($syId)->school_year)
                : '';

            $effYear = null;
            if ($syLabel !== '' && preg_match('/\b(20\d{2}|19\d{2})\b/', $syLabel, $m)) {
                $effYear = (int) $m[1];
            }

            $currName = $syLabel !== ''
                ? "{$progLabel} Curriculum ({$syLabel})"
                : "{$progLabel} Curriculum (Baseline)";

            $existingId = DB::table('dcs_program_curricula')
                ->where('program_id', $pid)
                ->whereRaw('LOWER(TRIM(curriculum_name)) = ?', [mb_strtolower(trim($currName))])
                ->whereNull('deleted_at')
                ->value('id');

            if (! $existingId) {
                $existingId = DB::table('dcs_program_curricula')->insertGetId([
                    'program_id' => $pid,
                    'curriculum_name' => $currName,
                    'effective_year' => $effYear,
                    'status' => 'active',
                    'is_default_for_new' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            $upd = DB::table('dcs_program_courses')
                ->where('program_id', $pid)
                ->whereNull('curriculum_id');
            if ($hasSy) {
                if ($syId !== null) {
                    $upd->where('school_year_id', $syId);
                } else {
                    $upd->whereNull('school_year_id');
                }
            }
            $upd->update(['curriculum_id' => (int) $existingId]);

            $sortKey = ($effYear ?? 0) * 1000000 + (int) $existingId;
            if (! isset($latestByProgram[$pid]) || $sortKey > $latestByProgram[$pid]['sort']) {
                $latestByProgram[$pid] = ['id' => (int) $existingId, 'sort' => $sortKey];
            }
        }

        // Mark latest backfilled curriculum per program as default if none is set yet
        foreach ($latestByProgram as $pid => $meta) {
            $hasDefault = DB::table('dcs_program_curricula')
                ->where('program_id', $pid)
                ->where('is_default_for_new', true)
                ->whereNull('deleted_at')
                ->exists();
            if (! $hasDefault) {
                DB::table('dcs_program_curricula')
                    ->where('id', $meta['id'])
                    ->update(['is_default_for_new' => true]);
            }
        }
    }

    private function rebuildCourseUniqueIndexes(): void
    {
        foreach ([
            'program_courses_program_sy_type_unique',
            'program_courses_program_sy_code_unique',
            'program_courses_curriculum_name_unique',
            'program_courses_curriculum_code_unique',
        ] as $idx) {
            $this->dropIndexIfExists('dcs_program_courses', $idx);
        }

        $hasYear = Schema::hasColumn('dcs_program_courses', 'year_level');
        $hasCode = Schema::hasColumn('dcs_program_courses', 'course_code');
        $hasType = Schema::hasColumn('dcs_program_courses', 'course_type');
        $hasDel = Schema::hasColumn('dcs_program_courses', 'deleted_at');
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'pgsql') {
            $yearCol = $hasYear ? ', year_level' : '';
            $typeCol = $hasType ? ', course_type' : '';
            $delCond = $hasDel ? ' AND deleted_at IS NULL' : '';

            DB::statement(
                "CREATE UNIQUE INDEX program_courses_curriculum_name_unique
                 ON dcs_program_courses (program_id, curriculum_id, semester_id{$yearCol}{$typeCol}, LOWER(TRIM(course_name)))
                 WHERE program_id IS NOT NULL AND curriculum_id IS NOT NULL{$delCond}"
            );

            if ($hasCode) {
                DB::statement(
                    "CREATE UNIQUE INDEX program_courses_curriculum_code_unique
                     ON dcs_program_courses (program_id, curriculum_id, semester_id{$yearCol}{$typeCol}, LOWER(TRIM(course_code)))
                     WHERE program_id IS NOT NULL
                       AND curriculum_id IS NOT NULL
                       AND course_code IS NOT NULL
                       AND TRIM(course_code) <> ''{$delCond}"
                );
            }
        }
    }

    private function dropIndexIfExists(string $table, string $indexName): void
    {
        $tableSql = '"'.str_replace('"', '""', $table).'"';
        $nameSql = '"'.str_replace('"', '""', $indexName).'"';
        try {
            DB::statement("ALTER TABLE {$tableSql} DROP CONSTRAINT IF EXISTS {$nameSql}");
        } catch (\Throwable) {
        }
        try {
            DB::statement("DROP INDEX IF EXISTS {$nameSql}");
        } catch (\Throwable) {
        }
    }
};
