<?php

namespace App\Helpers;

/**
 * Cohort-based curriculum progression resolver.
 *
 * Given a program's active curriculum versions (each with an optional effective_year)
 * and a target school year (e.g. "2026-2027" -> start year 2026):
 *   - 1st Year cohort entered in 2026 -> newest active curriculum with effective_year <= 2026
 *   - 2nd Year cohort entered in 2025 -> newest active curriculum with effective_year <= 2025
 *   - 3rd Year cohort entered in 2024 -> newest active curriculum with effective_year <= 2024
 *   - 4th Year cohort entered in 2023 -> newest active curriculum with effective_year <= 2023
 *
 * When a cohort's entry year predates all active curricula with effective_year set,
 * it falls back to the oldest active curriculum (baseline).
 * When an older curriculum has 0 active year levels remaining for a school year,
 * it is effectively phased out for that school year automatically.
 */
class CurriculumCohortHelper
{
    public static function parseSchoolYearStart(?string $label): ?int
    {
        if (! is_string($label) || trim($label) === '') {
            return null;
        }
        if (preg_match('/(\d{4})\s*[-–—]\s*(\d{4})/', $label, $m)) {
            return (int) $m[1];
        }
        if (preg_match('/\b(20\d{2}|19\d{2})\b/', $label, $m)) {
            return (int) $m[1];
        }

        return null;
    }

    public static function yearLevelNumber(?string $yearLevel): ?int
    {
        $raw = strtolower(trim((string) $yearLevel));
        if ($raw === '') {
            return null;
        }
        if (preg_match('/^([1-6])/', $raw, $m)) {
            return (int) $m[1];
        }

        return match ($raw) {
            'first year' => 1,
            'second year' => 2,
            'third year' => 3,
            'fourth year' => 4,
            'fifth year' => 5,
            'sixth year' => 6,
            default => null,
        };
    }

    /**
     * Returns the ordered list of year level labels for a program duration (2..6 years).
     *
     * @return list<string>
     */
    public static function yearLevelsForDuration(int $years): array
    {
        $all = ['1st Year', '2nd Year', '3rd Year', '4th Year', '5th Year', '6th Year'];
        $clamped = max(1, min(6, $years));

        return array_slice($all, 0, $clamped);
    }

    /**
     * Resolves which active curriculum ID serves a given year level in the selected school year.
     * Returns null when cohort scoping cannot be determined (e.g. <2 active curricula with effective_year),
     * signaling callers to keep all active curricula for that program.
     *
     * @param  list<array{id:int,effective_year:?int,status?:string}>  $activeCurricula
     */
    public static function resolveCurriculumForYearLevel(array $activeCurricula, ?int $syStartYear, string $yearLevel): ?int
    {
        if ($syStartYear === null || count($activeCurricula) < 2) {
            return null;
        }

        // At least one active curriculum must have an effective_year; undated baseline curricula
        // are treated as effective_year = 0 so they serve older cohorts until graduated.
        $hasDated = false;
        foreach ($activeCurricula as $c) {
            if (isset($c['effective_year']) && (int) $c['effective_year'] > 0) {
                $hasDated = true;
                break;
            }
        }
        if (! $hasDated) {
            return null;
        }

        $ylNum = self::yearLevelNumber($yearLevel);
        if ($ylNum === null) {
            return null;
        }

        $entryYear = $syStartYear - ($ylNum - 1);

        // Sort descending by effective_year (newest dated first, undated baseline = 0 last), tie-break by id desc
        $sorted = array_values($activeCurricula);
        usort($sorted, static function ($a, $b): int {
            $ea = isset($a['effective_year']) && (int) $a['effective_year'] > 0 ? (int) $a['effective_year'] : 0;
            $eb = isset($b['effective_year']) && (int) $b['effective_year'] > 0 ? (int) $b['effective_year'] : 0;
            $cmp = $eb <=> $ea;

            return $cmp !== 0 ? $cmp : ((int) $b['id'] <=> (int) $a['id']);
        });

        foreach ($sorted as $cur) {
            $eff = isset($cur['effective_year']) && (int) $cur['effective_year'] > 0 ? (int) $cur['effective_year'] : 0;
            if ($eff <= $entryYear) {
                return (int) $cur['id'];
            }
        }

        // Entry year predates all curricula: fall back to the oldest curriculum (baseline).
        $oldest = $sorted[count($sorted) - 1];

        return (int) $oldest['id'];
    }

    /**
     * Returns a map of curriculum_id => list of year levels it actively serves in $syStartYear.
     *
     * @param  list<array{id:int,effective_year:?int,status?:string}>  $activeCurricula
     * @param  list<string>  $yearLevels
     * @return array<int, list<string>>
     */
    public static function activeYearLevelsByCurriculum(
        array $activeCurricula,
        ?int $syStartYear,
        array $yearLevels = ['1st Year', '2nd Year', '3rd Year', '4th Year']
    ): array {
        $map = [];
        foreach ($activeCurricula as $c) {
            $map[(int) $c['id']] = [];
        }

        if ($activeCurricula === []) {
            return $map;
        }

        if ($syStartYear === null || count($activeCurricula) === 1) {
            foreach ($activeCurricula as $c) {
                $map[(int) $c['id']] = $yearLevels;
            }

            return $map;
        }

        $datedCount = count(array_filter(
            $activeCurricula,
            fn ($c) => isset($c['effective_year']) && (int) $c['effective_year'] > 0
        ));
        if ($datedCount < 1) {
            foreach ($activeCurricula as $c) {
                $map[(int) $c['id']] = $yearLevels;
            }

            return $map;
        }

        foreach ($yearLevels as $yl) {
            $chosen = self::resolveCurriculumForYearLevel($activeCurricula, $syStartYear, $yl);
            if ($chosen !== null && array_key_exists($chosen, $map)) {
                $map[$chosen][] = $yl;
            }
        }

        return $map;
    }

    /**
     * Formats a list of year levels into a concise human label (e.g. "2nd–4th Year", "1st Year").
     *
     * @param  list<string>  $levels
     */
    public static function formatYearLevels(array $levels): string
    {
        if ($levels === []) {
            return '';
        }
        if (count($levels) === 1) {
            return $levels[0];
        }
        $nums = array_map(fn ($l) => self::yearLevelNumber($l), $levels);
        if (! in_array(null, $nums, true)) {
            $contiguous = true;
            for ($i = 1; $i < count($nums); $i++) {
                if ($nums[$i] !== $nums[$i - 1] + 1) {
                    $contiguous = false;
                    break;
                }
            }
            if ($contiguous) {
                $first = preg_replace('/\s+Year$/i', '', $levels[0]);

                return $first . '–' . $levels[count($levels) - 1];
            }
        }

        return implode(', ', $levels);
    }
}
