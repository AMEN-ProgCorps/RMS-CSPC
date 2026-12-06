<?php

use App\Helpers\RegisterPersistHelper;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->cleanOriginators();
        $this->cleanFaculties();
    }

    private function cleanOriginators(): void
    {
        if (! Schema::hasTable('dcs_originators')) {
            return;
        }

        $now = now();
        $hasDeletedAt = Schema::hasColumn('dcs_originators', 'deleted_at');
        $hasLegacyMlCol = Schema::hasTable('dcs_masterlist_registration')
            && Schema::hasColumn('dcs_masterlist_registration', 'originator_id');

        $junctionTables = array_values(array_filter([
            Schema::hasTable('dcs_masterlist_originators')
                ? ['table' => 'dcs_masterlist_originators', 'owner' => 'masterlist_id']
                : null,
            Schema::hasTable('dcs_office_drf_originators')
                ? ['table' => 'dcs_office_drf_originators', 'owner' => 'office_intake_drf_id']
                : null,
            Schema::hasTable('dcs_office_dcn_originators')
                ? ['table' => 'dcs_office_dcn_originators', 'owner' => 'office_intake_dcn_id']
                : null,
        ]));

        $findOrCreateOriginator = static function (string $name) use ($hasDeletedAt, $now): int {
            $trimmed = trim($name);
            $q = DB::table('dcs_originators')
                ->whereRaw('LOWER(TRIM(originator_name)) = ?', [mb_strtolower($trimmed)])
                ->orderBy('id');
            if ($hasDeletedAt) {
                $q->whereNull('deleted_at');
            }
            $existingId = (int) ($q->value('id') ?: 0);
            if ($existingId > 0) {
                return $existingId;
            }

            return (int) DB::table('dcs_originators')->insertGetId([
                'originator_name' => mb_substr($trimmed, 0, 255),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        };

        $relinkOriginator = static function (int $oldId, array $newIds) use ($junctionTables, $hasLegacyMlCol): void {
            $newIds = array_values(array_unique(array_filter(array_map('intval', $newIds), fn ($id) => $id > 0)));
            if ($newIds === []) {
                return;
            }

            foreach ($junctionTables as $jt) {
                $table = $jt['table'];
                $ownerCol = $jt['owner'];
                $links = DB::table($table)->where('originator_id', $oldId)->get();
                foreach ($links as $link) {
                    $ownerId = (int) $link->{$ownerCol};
                    $baseSort = (int) ($link->sort_order ?? 0);

                    foreach ($newIds as $offset => $targetId) {
                        $exists = DB::table($table)
                            ->where($ownerCol, $ownerId)
                            ->where('originator_id', $targetId)
                            ->exists();
                        if (! $exists) {
                            DB::table($table)->insert([
                                $ownerCol => $ownerId,
                                'originator_id' => $targetId,
                                'sort_order' => $baseSort + $offset,
                            ]);
                        }
                    }

                    DB::table($table)
                        ->where($ownerCol, $ownerId)
                        ->where('originator_id', $oldId)
                        ->delete();
                }
            }

            if ($hasLegacyMlCol) {
                DB::table('dcs_masterlist_registration')
                    ->where('originator_id', $oldId)
                    ->update(['originator_id' => $newIds[0]]);
            }
        };

        // 1. Split multi-person comma-separated originator rows while preserving name extensions.
        $commaQ = DB::table('dcs_originators')->where('originator_name', 'like', '%,%')->orderBy('id');
        if ($hasDeletedAt) {
            $commaQ->whereNull('deleted_at');
        }
        foreach ($commaQ->get(['id', 'originator_name']) as $row) {
            $oldId = (int) $row->id;
            $names = RegisterPersistHelper::splitPersonNames((string) $row->originator_name);
            if (count($names) <= 1) {
                // Single person with a name extension/credential (e.g. "Juan Cruz, Jr.") — keep intact.
                continue;
            }

            $targetIds = [];
            foreach ($names as $personName) {
                $targetIds[] = $findOrCreateOriginator($personName);
            }

            $relinkOriginator($oldId, $targetIds);
            DB::table('dcs_originators')->where('id', $oldId)->delete();
        }

        // 2. Remove any orphaned extension-only originator rows (e.g. "Jr.", "PhD", "MNE").
        $extQ = DB::table('dcs_originators')->orderBy('id');
        if ($hasDeletedAt) {
            $extQ->whereNull('deleted_at');
        }
        foreach ($extQ->get(['id', 'originator_name']) as $row) {
            if (! RegisterPersistHelper::isExtensionOnlyName((string) $row->originator_name)) {
                continue;
            }
            $id = (int) $row->id;
            foreach ($junctionTables as $jt) {
                DB::table($jt['table'])->where('originator_id', $id)->delete();
            }
            DB::table('dcs_originators')->where('id', $id)->delete();
        }

        // 3. Deduplicate remaining case-insensitive / whitespace duplicate originators.
        $allQ = DB::table('dcs_originators')->orderBy('id');
        if ($hasDeletedAt) {
            $allQ->whereNull('deleted_at');
        }
        $byLower = [];
        foreach ($allQ->get(['id', 'originator_name']) as $row) {
            $key = mb_strtolower(trim((string) $row->originator_name));
            if ($key === '') {
                continue;
            }
            $byLower[$key][] = (int) $row->id;
        }

        foreach ($byLower as $ids) {
            if (count($ids) < 2) {
                continue;
            }
            $keepId = array_shift($ids);
            foreach ($ids as $dupId) {
                $relinkOriginator($dupId, [$keepId]);
                DB::table('dcs_originators')->where('id', $dupId)->delete();
            }
        }
    }

    private function cleanFaculties(): void
    {
        if (! Schema::hasTable('dcs_faculties')) {
            return;
        }

        $now = now();
        $hasDeletedAt = Schema::hasColumn('dcs_faculties', 'deleted_at');
        $hasLegacyCollege = Schema::hasColumn('dcs_faculties', 'college_id');
        $hasPivot = Schema::hasTable('dcs_faculty_colleges');
        $hasDrf = Schema::hasTable('dcs_syllabi_drf');
        $hasDrfFacultyName = $hasDrf && Schema::hasColumn('dcs_syllabi_drf', 'faculty_name');

        $attachColleges = static function (int $facultyId, array $collegeIds) use ($hasPivot, $hasLegacyCollege, $now): void {
            $collegeIds = array_values(array_unique(array_filter(array_map('intval', $collegeIds), fn ($id) => $id > 0)));
            if ($collegeIds === []) {
                return;
            }
            if ($hasPivot) {
                foreach ($collegeIds as $cid) {
                    $exists = DB::table('dcs_faculty_colleges')
                        ->where('faculty_id', $facultyId)
                        ->where('college_id', $cid)
                        ->exists();
                    if (! $exists) {
                        DB::table('dcs_faculty_colleges')->insert([
                            'faculty_id' => $facultyId,
                            'college_id' => $cid,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                }
            }
            if ($hasLegacyCollege) {
                $current = DB::table('dcs_faculties')->where('id', $facultyId)->value('college_id');
                if (empty($current)) {
                    DB::table('dcs_faculties')->where('id', $facultyId)->update(['college_id' => $collegeIds[0]]);
                }
            }
        };

        $collegeIdsFor = static function (int $facultyId) use ($hasPivot, $hasLegacyCollege): array {
            $ids = [];
            if ($hasPivot) {
                $ids = DB::table('dcs_faculty_colleges')
                    ->where('faculty_id', $facultyId)
                    ->pluck('college_id')
                    ->map(fn ($id) => (int) $id)
                    ->all();
            }
            if ($hasLegacyCollege) {
                $legacy = (int) (DB::table('dcs_faculties')->where('id', $facultyId)->value('college_id') ?? 0);
                if ($legacy > 0) {
                    $ids[] = $legacy;
                }
            }

            return array_values(array_unique(array_filter($ids)));
        };

        $findOrCreateFaculty = static function (string $name) use ($hasDeletedAt, $now): array {
            $trimmed = trim($name);
            $q = DB::table('dcs_faculties')
                ->whereRaw('LOWER(TRIM(faculty_name)) = ?', [mb_strtolower($trimmed)])
                ->orderBy('id');
            if ($hasDeletedAt) {
                $q->whereNull('deleted_at');
            }
            $existing = $q->first(['id', 'faculty_name']);
            if ($existing) {
                return ['id' => (int) $existing->id, 'name' => trim((string) $existing->faculty_name)];
            }

            $id = (int) DB::table('dcs_faculties')->insertGetId([
                'faculty_name' => mb_substr($trimmed, 0, 255),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return ['id' => $id, 'name' => $trimmed];
        };

        // 1. Split multi-person comma-separated faculty rows while preserving name extensions.
        $commaQ = DB::table('dcs_faculties')->where('faculty_name', 'like', '%,%')->orderBy('id');
        if ($hasDeletedAt) {
            $commaQ->whereNull('deleted_at');
        }
        foreach ($commaQ->get(['id', 'faculty_name']) as $row) {
            $oldId = (int) $row->id;
            $names = RegisterPersistHelper::splitPersonNames((string) $row->faculty_name);
            if (count($names) <= 1) {
                // Single person with a name extension/credential (e.g. "Juan Cruz, Jr.") — keep intact.
                continue;
            }

            $cids = $collegeIdsFor($oldId);
            $resolved = [];
            foreach ($names as $personName) {
                $single = $findOrCreateFaculty($personName);
                $attachColleges($single['id'], $cids);
                $resolved[] = $single;
            }

            if ($hasDrf && $resolved !== []) {
                $drfRows = DB::table('dcs_syllabi_drf')->where('faculty_id', $oldId)->get();
                foreach ($drfRows as $drf) {
                    $first = $resolved[0];
                    $update = ['faculty_id' => $first['id'], 'updated_at' => $now];
                    if ($hasDrfFacultyName) {
                        $update['faculty_name'] = $first['name'];
                    }
                    DB::table('dcs_syllabi_drf')->where('id', $drf->id)->update($update);

                    for ($idx = 1; $idx < count($resolved); $idx++) {
                        $extra = $resolved[$idx];
                        $dupExists = DB::table('dcs_syllabi_drf')
                            ->where('syllabi_id', $drf->syllabi_id)
                            ->where('faculty_id', $extra['id'])
                            ->exists();
                        if ($dupExists) {
                            continue;
                        }
                        $clone = (array) $drf;
                        unset($clone['id']);
                        $clone['faculty_id'] = $extra['id'];
                        if ($hasDrfFacultyName) {
                            $clone['faculty_name'] = $extra['name'];
                        }
                        $clone['created_at'] = $drf->created_at ?? $now;
                        $clone['updated_at'] = $now;
                        DB::table('dcs_syllabi_drf')->insert($clone);
                    }
                }
            }

            if ($hasPivot) {
                DB::table('dcs_faculty_colleges')->where('faculty_id', $oldId)->delete();
            }
            DB::table('dcs_faculties')->where('id', $oldId)->delete();
        }

        // 2. Remove any orphaned extension-only faculty rows (e.g. "RM, MAN", "MNE", "MSPH").
        $extQ = DB::table('dcs_faculties')->orderBy('id');
        if ($hasDeletedAt) {
            $extQ->whereNull('deleted_at');
        }
        foreach ($extQ->get(['id', 'faculty_name']) as $row) {
            if (! RegisterPersistHelper::isExtensionOnlyName((string) $row->faculty_name)) {
                continue;
            }
            $id = (int) $row->id;
            if ($hasDrf) {
                DB::table('dcs_syllabi_drf')->where('faculty_id', $id)->delete();
            }
            if ($hasPivot) {
                DB::table('dcs_faculty_colleges')->where('faculty_id', $id)->delete();
            }
            DB::table('dcs_faculties')->where('id', $id)->delete();
        }

        // 3. Deduplicate remaining case-insensitive duplicate faculty rows.
        $allQ = DB::table('dcs_faculties')->orderBy('id');
        if ($hasDeletedAt) {
            $allQ->whereNull('deleted_at');
        }
        $byLower = [];
        foreach ($allQ->get(['id', 'faculty_name']) as $fac) {
            $key = mb_strtolower(trim((string) $fac->faculty_name));
            if ($key === '') {
                continue;
            }
            $byLower[$key][] = (int) $fac->id;
        }

        foreach ($byLower as $ids) {
            if (count($ids) < 2) {
                continue;
            }
            $keepId = array_shift($ids);
            foreach ($ids as $dupId) {
                $attachColleges($keepId, $collegeIdsFor($dupId));
                if ($hasDrf) {
                    DB::table('dcs_syllabi_drf')
                        ->where('faculty_id', $dupId)
                        ->update(['faculty_id' => $keepId, 'updated_at' => $now]);
                }
                if ($hasPivot) {
                    DB::table('dcs_faculty_colleges')->where('faculty_id', $dupId)->delete();
                }
                DB::table('dcs_faculties')->where('id', $dupId)->delete();
            }
        }
    }

    public function down(): void
    {
        // Data cleanup migration; not reversible.
    }
};
