<?php

namespace App\Helpers;

use App\Services\DocumentStorageService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Document Registration READS — Register / Update / Edit / History / Inventory / search.
 *
 * LOCATION: app/Helpers/RegisterQueryHelper.php (Composer-autoloaded). Do not move under resources/views.
 * PK on these tables is always `id`. Soft-delete + revision_status drive Update list and Recycle Bin.
 *
 * DEBUG MAP (symptom → start here):
 *   403 / cannot open Register module      → canAccessDcsModule, isFullDcsUser, assertFullDcsUser
 *   Office user sees wrong campus docs     → applyOfficeScope, canViewAllDocuments, visibleRequestIds
 *   Office Intake missing from nav         → canAccessOfficeIntake, isLimitedDcsUser
 *   Update list groups wrong / merged      → updateList, mergeUpdateListLineageGroups, buildLineageMergeEdges
 *   Search miss / wrong hit                → searchDocuments, applyLooseColumnSearch, hydrate*
 *   Originator blank on list/show          → attachOriginatorNames, masterlistOriginatorNameSql
 *   Bell notices wrong for limited user    → filterBellNotifications, isAllowedNotificationForLimitedDcs
 *   Recycle Bin / restore issues           → recycleBinList, supportsSoftDelete, recycleBinExpiresAt
 *   Doc-no / revise-no validation          → checkDocNo, checkRevNo, checkSyllabiContext
 *   Edit form empty / wrong prefill        → editPayload, hydrateRequests, hydrateMasterlists
 *
 * Related writers: RegisterPersistHelper::persist, RegisterUpdateHelper::update/destroy.
 * Office forms: OfficeIntakeHelper (separate tables; excluded via applyExcludeOfficeIntake*).
*/
class RegisterQueryHelper
{
    /** Soft-deleted DCS documents are kept in the Recycle Bin for this many years (same as Admin Console). */
    public const RECYCLE_BIN_RETENTION_YEARS = 1;

    /** DTS routing placeholders — hidden in Admin Offices management and all DCS office pickers. */
    public const SYSTEM_OFFICE_CODES = ['ORIGIN', '[H]', '[HUB]', 'HUB'];

    /** @var array<string, bool> In-request schema capability memo */
    private static array $schemaMemo = [];

    /**
     * Cached self::hasTableCached() check (in-memory + 5-min file cache) to avoid repeated
     * pg_catalog round-trips on hot endpoints like dashboard document search.
     */
    private static function hasTableCached(string $table): bool
    {
        $key = 't:' . $table;
        if (array_key_exists($key, self::$schemaMemo)) {
            return self::$schemaMemo[$key];
        }

        try {
            $val = (bool) Cache::store('file')->remember(
                'dcs_schema_tbl_v1:' . $table,
                300,
                fn () => Schema::hasTable($table)
            );
        } catch (\Throwable) {
            $val = Schema::hasTable($table);
        }

        return self::$schemaMemo[$key] = $val;
    }

    /**
     * Cached Schema::hasColumn() check (in-memory + 5-min file cache).
     */
    private static function hasColumnCached(string $table, string $column): bool
    {
        $key = 'c:' . $table . '.' . $column;
        if (array_key_exists($key, self::$schemaMemo)) {
            return self::$schemaMemo[$key];
        }

        try {
            $val = (bool) Cache::store('file')->remember(
                'dcs_schema_col_v1:' . $table . ':' . $column,
                300,
                fn () => Schema::hasColumn($table, $column)
            );
        } catch (\Throwable) {
            $val = Schema::hasColumn($table, $column);
        }

        return self::$schemaMemo[$key] = $val;
    }

    /**
     * Keep only real offices (same set Admin shows in Offices management).
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     * @param  \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder  $query
     * @return \Illuminate\Database\Query\Builder|\Illuminate\Database\Eloquent\Builder
     */
    // =====================================================================
    // SECTION: OFFICES & SOFT-DELETE BASICS
    // =====================================================================
    
    public static function applySelectableOfficesFilter($query, string $officeCodeColumn = 'office_code')
    {
        return $query->whereNotIn($officeCodeColumn, self::SYSTEM_OFFICE_CODES);
    }

    /**
     * Helper used for recycle bin expires at.
     */
    public static function recycleBinExpiresAt(\DateTimeInterface|string $deletedAt): Carbon
    {
        return Carbon::parse($deletedAt)->addYears(self::RECYCLE_BIN_RETENTION_YEARS);
    }

    /**
     * Helper used for scan url.
     */
    public static function scanUrl(?string $path, bool $verifyExists = true): ?string
    {
        return DocumentStorageService::dcsScanUrl($path, 60, $verifyExists);
    }

    /**
     * Helper used for pg bool.
     */
    public static function pgBool(mixed $val): bool
    {
        if (is_bool($val)) {
            return $val;
        }
        if (is_int($val) || is_float($val)) {
            return (bool) $val;
        }

        return in_array(strtolower(trim((string) $val)), ['1', 't', 'true', 'yes', 'on'], true);
    }

    /**
     * Loads or finds data for find document request.
     */
    public static function findDocumentRequest(int $id): ?object
    {
        $query = DB::table('dcs_document_requests')->where('id', $id);
        if (self::hasColumnCached('dcs_document_requests', 'deleted_at')) {
            $query->whereNull('deleted_at');
        }

        return $query->first();
    }

    /**
     * Loads or finds data for find trashed document request.
     */
    public static function findTrashedDocumentRequest(int $id): ?object
    {
        if (!self::hasColumnCached('dcs_document_requests', 'deleted_at')) {
            return null;
        }

        return DB::table('dcs_document_requests')->where('id', $id)->whereNotNull('deleted_at')->first();
    }

    /**
     * Helper used for supports soft delete.
     */
    public static function supportsSoftDelete(): bool
    {
        return self::hasColumnCached('dcs_document_requests', 'deleted_at');
    }

    /**
     * Helper used for supports revision status.
     */
    public static function supportsRevisionStatus(): bool
    {
        return self::hasColumnCached('dcs_masterlist_registration', 'revision_status');
    }

    /**
     * Legacy DCS code sometimes "heals" rows where revision_status = 'archived'
     * (then recomputes latest/obsolete).
     * On Postgres when revision_status is an ENUM type that does NOT include the
     * label 'archived', the SQL comparison `revision_status = 'archived'`
     * throws an invalid-enum-label error even if there are zero archived rows.
     */
    public static function supportsArchivedRevisionStatus(): bool
    {
        if (! self::supportsRevisionStatus()) {
            return false;
        }

        $driver = Schema::getConnection()->getDriverName();
        if ($driver !== 'pgsql') {
            // MySQL/SQLite/etc: revision_status is typically a string-like column;
            // querying for 'archived' is safe.
            return true;
        }

        $row = DB::selectOne(
            '
            SELECT t.typtype, a.atttypid
            FROM pg_attribute a
            JOIN pg_class c ON c.oid = a.attrelid
            JOIN pg_type t ON t.oid = a.atttypid
            WHERE c.relname = ?
              AND a.attname = ?
            LIMIT 1
            ',
            ['dcs_masterlist_registration', 'revision_status']
        );

        if (!$row) {
            // Unknown column type: err on the side of allowing the legacy query.
            return true;
        }

        // Postgres ENUM types have typtype = 'e'.
        if (($row->typtype ?? null) !== 'e') {
            return true;
        }

        $enumOid = (int) ($row->atttypid ?? 0);
        if ($enumOid <= 0) {
            return false;
        }

        $exists = DB::selectOne(
            'SELECT 1 FROM pg_enum WHERE enumtypid = ? AND enumlabel = ? LIMIT 1',
            [$enumOid, 'archived']
        );

        return $exists !== null;
    }

    /**
     * Helper used for supports revised from doc no.
     */
    public static function supportsRevisedFromDocNo(): bool
    {
        return self::hasColumnCached('dcs_masterlist_registration', 'revised_from_doc_no');
    }

    /**
     * Prefer non-obsolete masterlist rows (latest / null / empty).
     * No-op when revision_status column is missing (treat all as latest).
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     */
    public static function applyLatestRevisionStatus($query, string $alias = 'ml')
    {
        if (! self::supportsRevisionStatus()) {
            return $query;
        }

        return $query->where(function ($q) use ($alias) {
            $q->whereNull("{$alias}.revision_status")
                ->orWhere("{$alias}.revision_status", '')
                ->orWhere("{$alias}.revision_status", 'latest');
        });
    }

    /**
     * Applies a query filter/scope: apply live revision statuses.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     */
    public static function applyLiveRevisionStatuses($query, string $alias = 'ml')
    {
        if (! self::supportsRevisionStatus()) {
            return $query;
        }

        return $query->whereIn("{$alias}.revision_status", ['latest', 'obsolete', 'superseded']);
    }

    /**
     * Tells whether is syllabi like name — used for access and UI decisions.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function isSyllabiLikeName(?string $name): bool
    {
        if ($name === null) {
            return false;
        }
        $n = mb_strtolower($name);

        return str_contains($n, 'syllab') || str_contains($n, 'tos') || str_contains($n, 'rubric');
    }

    /**
     * Fixed college form numbers shared across syllabi / TOS packs
     * (college + program + course type keep each registration separate).
     */
    public static function isSharedFormDocNo(?string $docNo): bool
    {
        $n = strtoupper(trim((string) $docNo));

        return $n === 'CSPC-F-COL-13' || $n === 'CSPC-F-COL-16';
    }

    /**
     * Helper used for search tokens.
     */
    public static function searchTokens(string $search): array
    {
        $parts = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower(trim($search))) ?: [];
        $tokens = [];
        foreach ($parts as $part) {
            $part = trim((string) $part);
            if ($part !== '' && mb_strlen($part) >= 2) {
                $tokens[$part] = $part;
            }
        }

        return array_values($tokens);
    }

    /**
     * Helper used for loose search score.
     */
    public static function looseSearchScore(string $search, string $haystack): int
    {
        $hay = mb_strtolower(trim($haystack));
        $query = mb_strtolower(trim($search));
        if ($query === '' || $hay === '') {
            return 0;
        }

        $tokens = self::searchTokens($query);
        if ($tokens === []) {
            return str_contains($hay, $query) ? 100 : 0;
        }

        $positions = [];
        foreach ($tokens as $token) {
            $pos = mb_strpos($hay, $token);
            if ($pos === false) {
                return 0;
            }
            $positions[] = $pos;
        }

        $score = 100 * count($tokens);
        if (str_contains($hay, $query)) {
            $score += 500;
        }

        $ordered = true;
        for ($i = 1, $n = count($positions); $i < $n; $i++) {
            if ($positions[$i] < $positions[$i - 1]) {
                $ordered = false;
                break;
            }
        }
        if ($ordered) {
            $score += 200;
        }

        $span = max($positions) - min($positions);
        $score += max(0, 180 - (int) $span);
        if (str_starts_with($hay, $tokens[0])) {
            $score += 40;
        }

        return $score;
    }

    /**
     * Helper used for inventory stack key.
     */
    public static function inventoryStackKey(array $row): string
    {
        $type = (int) ($row['doc_type_id'] ?? 0) . '||' . (int) ($row['sub_type_id'] ?? 0);
        $syllabi = trim((string) ($row['syllabi_stack'] ?? ''));
        if ($syllabi !== '') {
            return 'syl||' . $syllabi . '||' . $type;
        }

        $stackGroup = trim((string) ($row['stack_group'] ?? ''));
        if ($stackGroup !== '') {
            return 'rel||' . $stackGroup . '||' . $type;
        }

        $allowsRevision = array_key_exists('allows_revision', $row)
            ? (bool) $row['allows_revision']
            : self::effectiveTypeAllowsRevision($row['doc_type_id'] ?? null, $row['sub_type_id'] ?? null);
        if (! $allowsRevision) {
            $title = mb_strtolower(trim((string) ($row['title'] ?? '')));
            $docNo = strtolower(trim((string) ($row['doc_no'] ?? '')));
            if ($title !== '' && $title !== 'n/a' && $docNo !== '' && $docNo !== 'n/a') {
                return 'copy||' . $docNo . '||' . $title . '||' . $type;
            }

            return 'solo||' . (int) ($row['request_id'] ?? 0);
        }

        $docNo = trim((string) ($row['doc_no'] ?? ''));
        if ($docNo === '' || strcasecmp($docNo, 'N/A') === 0) {
            return 'no_ml_' . (int) ($row['request_id'] ?? 0);
        }

        return strtolower($docNo) . '||' . $type;
    }

    /**
     * An obsolete or superseded copy with no stack still belongs to the family
     * that already has the same document number and title. A different latest
     * that only shares the number stays its own group.
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $groups
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    public static function foldOrphanStatusCopies(Collection $groups): Collection
    {
        $families = [];
        $rest = [];
        foreach ($groups as $group) {
            if (self::groupHasLatest($group)) {
                $families[] = $group;
            } else {
                $rest[] = $group;
            }
        }

        $kept = [];
        foreach ($rest as $orphan) {
            if (! self::groupIsClosedHistory($orphan)) {
                $kept[] = $orphan;
                continue;
            }
            $matchIndexes = [];
            foreach ($families as $index => $family) {
                if (self::groupsShareSyllabiStack($family, $orphan) || self::groupsShareTitle($family, $orphan)) {
                    $matchIndexes[] = $index;
                }
            }
            $attached = false;
            if (count($matchIndexes) === 1) {
                $index = $matchIndexes[0];
                $family = $families[$index];
                $members = array_merge([$orphan['parent']], $orphan['children'] ?? []);
                foreach ($members as $member) {
                    $family['children'][] = $member;
                }
                $family['children'] = array_values($family['children']);
                $family['has_revisions'] = $family['children'] !== [];
                $family['revision_count'] = 1 + count($family['children']);
                $family['obsolete_count'] = count($family['children']);
                $families[$index] = $family;
                $attached = true;
            }
            if (! $attached) {
                $kept[] = $orphan;
            }
        }

        return collect($families)->concat($kept)->values();
    }

    /**
     * Helper used for family groups match.
     */
    public static function familyGroupsMatch(array $left, array $right): bool
    {
        if (self::groupsShareSyllabiStack($left, $right)) {
            return true;
        }

        $leftStack = self::firstStack($left);
        $rightStack = self::firstStack($right);
        if ($leftStack !== '' && $rightStack !== '' && strcasecmp($leftStack, $rightStack) === 0) {
            return true;
        }

        if (self::groupsShareRevisedFrom($left, $right)) {
            return true;
        }

        return self::groupsShareTitle($left, $right);
    }

    /**
     * Checks whether two groups belong to the same recurring Syllabi / TOS stack
     * (same college, semester, course type, and document/sub-type).
     */
    private static function groupsShareSyllabiStack(array $left, array $right): bool
    {
        $leftSyl = self::firstSyllabiStack($left);
        $rightSyl = self::firstSyllabiStack($right);

        return $leftSyl !== '' && $rightSyl !== '' && strcasecmp($leftSyl, $rightSyl) === 0;
    }

    private static function firstSyllabiStack(array $group): string
    {
        foreach (array_merge([$group['parent'] ?? []], $group['children'] ?? []) as $row) {
            $syl = trim((string) ($row['syllabi_stack'] ?? ''));
            if ($syl !== '') {
                $type = (int) ($row['doc_type_id'] ?? 0) . '||' . (int) ($row['sub_type_id'] ?? 0);

                return $syl . '||' . $type;
            }
        }

        return '';
    }

    /**
     * Recur/Revise may change the number. Unrelated documents that only share a type
     * or a missing revision gap must not join the family.
     * @param  array<string, array<string, true>>  $edges
     * @param  array<string, array<string, mixed>>  $groupsByKey
     * @return array<string, array<string, true>>
     */
    public static function dropLineageEdgesBetweenUnrelatedGroups(array $edges, array $groupsByKey): array
    {
        foreach ($edges as $winner => $absorbed) {
            if (! isset($groupsByKey[$winner])) {
                unset($edges[$winner]);
                continue;
            }
            foreach (array_keys($absorbed) as $absorbedKey) {
                if (! isset($groupsByKey[$absorbedKey])
                    || ! self::familyGroupsMatch($groupsByKey[$winner], $groupsByKey[$absorbedKey])) {
                    unset($edges[$winner][$absorbedKey]);
                }
            }
            if (($edges[$winner] ?? []) === []) {
                unset($edges[$winner]);
            }
        }

        return $edges;
    }

    /**
     * Helper used for first stack.
     */
    private static function firstStack(array $group): string
    {
        foreach (array_merge([$group['parent'] ?? []], $group['children'] ?? []) as $row) {
            $stack = trim((string) ($row['stack_group'] ?? ''));
            if ($stack !== '') {
                return $stack;
            }
        }

        return '';
    }

    /**
     * Helper used for group has latest.
     */
    private static function groupHasLatest(array $group): bool
    {
        foreach (array_merge([$group['parent'] ?? []], $group['children'] ?? []) as $row) {
            $status = strtolower(trim((string) ($row['status'] ?? $row['revision_status'] ?? '')));
            if (in_array($status, ['', 'latest'], true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Helper used for group is closed history.
     */
    private static function groupIsClosedHistory(array $group): bool
    {
        $rows = array_merge([$group['parent'] ?? []], $group['children'] ?? []);
        if ($rows === []) {
            return false;
        }
        foreach ($rows as $row) {
            $status = strtolower(trim((string) ($row['status'] ?? $row['revision_status'] ?? '')));
            if (! in_array($status, ['obsolete', 'superseded'], true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Updates existing data for update group is closed history.
     */
    private static function updateGroupIsClosedHistory(array $group): bool
    {
        $rows = array_merge([$group['parent'] ?? []], $group['children'] ?? []);
        if ($rows === []) {
            return true;
        }

        $sawLive = false;
        $sawClosed = false;
        foreach ($rows as $row) {
            if (! empty($row['is_draft'])) {
                continue;
            }
            $status = strtolower(trim((string) ($row['revision_status'] ?? $row['status'] ?? '')));
            if ($status === '' || $status === 'latest') {
                $sawLive = true;
                continue;
            }
            if (in_array($status, ['obsolete', 'superseded'], true)) {
                $sawClosed = true;
            }
        }

        return $sawClosed && ! $sawLive;
    }

    /**
     * Helper used for groups share title.
     */
    private static function groupsShareTitle(array $family, array $orphan): bool
    {
        $familyNo = strtolower(trim((string) ($family['doc_no'] ?? $family['parent']['doc_no'] ?? '')));
        $orphanNo = strtolower(trim((string) ($orphan['doc_no'] ?? $orphan['parent']['doc_no'] ?? '')));
        if ($familyNo === '' || $orphanNo === '' || $familyNo !== $orphanNo) {
            return false;
        }
        $titles = [];
        foreach (array_merge([$family['parent'] ?? []], $family['children'] ?? []) as $row) {
            $title = mb_strtolower(trim((string) ($row['title'] ?? '')));
            if ($title !== '') {
                $titles[$title] = true;
            }
        }
        foreach (array_merge([$orphan['parent'] ?? []], $orphan['children'] ?? []) as $row) {
            $title = mb_strtolower(trim((string) ($row['title'] ?? '')));
            if ($title !== '' && isset($titles[$title])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Helper used for groups share revised from.
     */
    private static function groupsShareRevisedFrom(array $left, array $right): bool
    {
        $leftNos = self::groupDocNos($left);
        $rightNos = self::groupDocNos($right);
        if ($leftNos === [] || $rightNos === []) {
            return false;
        }

        foreach (self::groupRevisedFromNos($left) as $from) {
            if (isset($rightNos[$from])) {
                return true;
            }
        }
        foreach (self::groupRevisedFromNos($right) as $from) {
            if (isset($leftNos[$from])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Helper used for group doc nos.
     */
    private static function groupDocNos(array $group): array
    {
        $nos = [];
        $parentNo = strtolower(trim((string) ($group['doc_no'] ?? $group['parent']['doc_no'] ?? '')));
        if ($parentNo !== '' && $parentNo !== 'n/a') {
            $nos[$parentNo] = true;
        }
        foreach (array_merge([$group['parent'] ?? []], $group['children'] ?? []) as $row) {
            $no = strtolower(trim((string) ($row['doc_no'] ?? '')));
            if ($no !== '' && $no !== 'n/a') {
                $nos[$no] = true;
            }
        }

        return $nos;
    }

    /**
     * Helper used for group revised from nos.
     */
    private static function groupRevisedFromNos(array $group): array
    {
        $froms = [];
        foreach (array_merge([$group['parent'] ?? []], $group['children'] ?? []) as $row) {
            $from = strtolower(trim((string) ($row['revised_from_doc_no'] ?? $row['revised_from'] ?? '')));
            if ($from !== '') {
                $froms[] = $from;
            }
        }

        return $froms;
    }

    /**
     * college|semester|course type for each syllabi registration so recurring
     * school years (e.g. S/Y 2025-2026 → S/Y 2026-2027) stack under the latest copy.
     * @param  list<int>  $requestIds
     * @return array<int, string>
     */
    public static function syllabiStackByRequest(array $requestIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $requestIds))));
        if ($ids === [] || ! self::hasTableCached('dcs_syllabi')) {
            return [];
        }

        $select = ['s.request_id', 's.college_id', 's.semester_id'];
        $hasType = self::hasColumnCached('dcs_program_courses', 'course_type');
        if ($hasType) {
            $select[] = 'pc.course_type';
        }

        $rows = DB::table('dcs_syllabi as s')
            ->leftJoin('dcs_program_courses as pc', 'pc.id', '=', 's.course_id')
            ->whereIn('s.request_id', $ids)
            ->orderBy('s.id')
            ->get($select);

        $out = [];
        foreach ($rows as $row) {
            $rid = (int) $row->request_id;
            if (isset($out[$rid])) {
                continue;
            }
            $out[$rid] = (int) ($row->college_id ?? 0)
                . '|' . (int) ($row->semester_id ?? 0)
                . '|' . mb_strtolower(trim((string) ($row->course_type ?? '')));
        }

        return $out;
    }

    /**
     * Parses a school year label like "2025-2026" or "S/Y 2025 – 2026" into [startYear, endYear].
     *
     * @return array{0: int, 1: int}|null
     */
    public static function parseSchoolYearRange(string $label): ?array
    {
        if (preg_match('/(\d{4})\s*[-–—]\s*(\d{4})/u', trim($label), $m)) {
            $start = (int) $m[1];
            $end = (int) $m[2];
            if ($start > 1900 && $end >= $start) {
                return [$start, $end];
            }
        }

        return null;
    }

    /**
     * Resolves the immediate next school year (e.g. 2025 – 2026 → 2026 – 2027) from Settings.
     *
     * @return array{
     *   source_school_year_id: int,
     *   source_school_year: string,
     *   expected_label: ?string,
     *   next_school_year_id: ?int,
     *   next_school_year: ?string,
     *   missing_message: ?string
     * }
     */
    public static function nextSchoolYearFor(int $schoolYearId): array
    {
        $base = [
            'source_school_year_id' => $schoolYearId,
            'source_school_year' => '',
            'expected_label' => null,
            'next_school_year_id' => null,
            'next_school_year' => null,
            'missing_message' => null,
        ];
        if ($schoolYearId < 1 || ! self::hasTableCached('dcs_school_years')) {
            return $base;
        }

        $sourceLabel = trim((string) (DB::table('dcs_school_years')->where('id', $schoolYearId)->value('school_year') ?? ''));
        $base['source_school_year'] = $sourceLabel;
        $range = self::parseSchoolYearRange($sourceLabel);
        if ($range === null) {
            return $base;
        }

        [$start, $end] = $range;
        $nextStart = $start + 1;
        $nextEnd = $end + 1;
        $expectedLabel = $nextStart . ' – ' . $nextEnd;
        $base['expected_label'] = $expectedLabel;

        $q = DB::table('dcs_school_years')->orderBy('school_year');
        SettingsRecycleHelper::applyNotDeleted($q, 'dcs_school_years');
        $rows = $q->get(['id', 'school_year']);
        foreach ($rows as $row) {
            $rowRange = self::parseSchoolYearRange((string) ($row->school_year ?? ''));
            if ($rowRange !== null && $rowRange[0] === $nextStart && $rowRange[1] === $nextEnd) {
                $base['next_school_year_id'] = (int) $row->id;
                $base['next_school_year'] = trim((string) ($row->school_year ?? ''));

                return $base;
            }
        }

        $base['missing_message'] = "The next school year (S/Y {$expectedLabel}) is not yet configured in Settings. Please ask the administrator to add S/Y {$expectedLabel} in Settings before creating this recurring registration.";

        return $base;
    }

    /**
     * Loads the Syllabi / TOS context from a registered request and computes its required
     * next school year for recurring registration (same college, course type, semester → next S/Y).
     *
     * @return array{
     *   request_id: int,
     *   college_id: int,
     *   college_name: string,
     *   course_type: string,
     *   semester_id: int,
     *   semester_name: string,
     *   school_year_id: int,
     *   school_year: string,
     *   program_ids: list<int>,
     *   next_school_year_id: ?int,
     *   next_school_year: ?string,
     *   expected_next_school_year: ?string,
     *   missing_next_school_year_message: ?string
     * }|null
     */
    public static function recurringSyllabiContextForRequest(int $requestId): ?array
    {
        if ($requestId < 1 || ! self::hasTableCached('dcs_syllabi')) {
            return null;
        }

        $hasCourseType = self::hasColumnCached('dcs_program_courses', 'course_type');
        $select = [
            's.college_id',
            's.program_id',
            's.semester_id',
            's.school_year_id',
        ];
        if ($hasCourseType) {
            $select[] = 'pc.course_type';
        }

        $rows = DB::table('dcs_syllabi as s')
            ->leftJoin('dcs_program_courses as pc', 'pc.id', '=', 's.course_id')
            ->where('s.request_id', $requestId)
            ->orderBy('s.id')
            ->get($select);

        if ($rows->isEmpty()) {
            return null;
        }

        $first = $rows->first();
        $collegeId = (int) ($first->college_id ?? 0);
        $semesterId = (int) ($first->semester_id ?? 0);
        $schoolYearId = (int) ($first->school_year_id ?? 0);
        if ($collegeId < 1 || $semesterId < 1 || $schoolYearId < 1) {
            return null;
        }

        $courseType = '';
        if ($hasCourseType) {
            foreach ($rows as $r) {
                $ct = trim((string) ($r->course_type ?? ''));
                if ($ct !== '') {
                    $courseType = $ct;
                    break;
                }
            }
        }

        $programIds = $rows
            ->pluck('program_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        $collegeName = self::hasTableCached('dcs_colleges')
            ? trim((string) (DB::table('dcs_colleges')->where('id', $collegeId)->value('college_name') ?? ''))
            : '';
        $semesterName = self::hasTableCached('dcs_semesters')
            ? trim((string) (DB::table('dcs_semesters')->where('id', $semesterId)->value('semester_name') ?? ''))
            : '';
        $nextSy = self::nextSchoolYearFor($schoolYearId);

        return [
            'request_id' => $requestId,
            'college_id' => $collegeId,
            'college_name' => $collegeName,
            'course_type' => $courseType,
            'semester_id' => $semesterId,
            'semester_name' => $semesterName,
            'school_year_id' => $schoolYearId,
            'school_year' => $nextSy['source_school_year'],
            'program_ids' => $programIds,
            'next_school_year_id' => $nextSy['next_school_year_id'],
            'next_school_year' => $nextSy['next_school_year'],
            'expected_next_school_year' => $nextSy['expected_label'],
            'missing_next_school_year_message' => $nextSy['missing_message'],
        ];
    }

    /**
     * Checks whether the next school year for a recurring Syllabi / TOS source request
     * still has remaining (unregistered / unrequested) courses in Settings.
     *
     * @return array{total: int, done: int, remaining: int, all_completed: bool}
     */
    public static function recurringSyllabiNextYearCompletion(int $sourceRequestId, int $subTypeId): array
    {
        $open = ['total' => 0, 'done' => 0, 'remaining' => 1, 'all_completed' => false];
        if ($sourceRequestId < 1 || $subTypeId < 1 || ! self::hasTableCached('dcs_program_courses')) {
            return $open;
        }
        $ctx = self::recurringSyllabiContextForRequest($sourceRequestId);
        if ($ctx === null || empty($ctx['next_school_year_id'])) {
            return $open;
        }

        $collegeId = (int) ($ctx['college_id'] ?? 0);
        $semesterId = (int) ($ctx['semester_id'] ?? 0);
        $nextSyId = (int) ($ctx['next_school_year_id'] ?? 0);
        $courseType = trim((string) ($ctx['course_type'] ?? ''));
        if ($collegeId < 1 || $semesterId < 1 || $nextSyId < 1) {
            return $open;
        }

        $q = DB::table('dcs_program_courses as pc')
            ->join('dcs_programs as p', 'p.id', '=', 'pc.program_id')
            ->where('p.college_id', $collegeId)
            ->where('pc.semester_id', $semesterId);
        if (self::hasColumnCached('dcs_program_courses', 'school_year_id')) {
            $q->where('pc.school_year_id', $nextSyId);
        }
        if ($courseType !== '' && self::hasColumnCached('dcs_program_courses', 'course_type')) {
            $q->where('pc.course_type', $courseType);
        }
        SettingsRecycleHelper::applyNotDeleted($q, 'dcs_program_courses', 'pc');
        SettingsRecycleHelper::applyNotDeleted($q, 'dcs_programs', 'p');

        $courses = $q->get(['pc.id', 'pc.program_id']);
        $total = $courses->count();
        if ($total === 0) {
            return $open;
        }

        $registered = OfficeIntakeHelper::officeDrfSyllabiRegisteredSchoolYearsByCourse();
        $taken = OfficeIntakeHelper::officeDrfSyllabiTakenSchoolYearsByCourse();
        $done = 0;
        foreach ($courses as $c) {
            $cid = (int) ($c->id ?? 0);
            $pid = (int) ($c->program_id ?? 0);
            $key = $collegeId . ':' . $pid . ':' . $semesterId . ':' . $cid . ':' . $subTypeId;
            if (
                in_array($nextSyId, $registered[$key] ?? [], true)
                || in_array($nextSyId, $taken[$key] ?? [], true)
            ) {
                $done++;
            }
        }
        $remaining = max(0, $total - $done);

        return [
            'total' => $total,
            'done' => $done,
            'remaining' => $remaining,
            'all_completed' => $remaining === 0,
        ];
    }

    /**
     * Phrase match, or every word present in any order across the given columns.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     * @param  list<string>  $columns
     */
    public static function applyLooseColumnSearch($query, string $search, array $columns): void
    {
        $search = trim($search);
        if ($search === '' || $columns === []) {
            return;
        }

        $tokens = self::searchTokens($search);
        $phrase = '%' . $search . '%';
        $query->where(function ($outer) use ($phrase, $tokens, $columns) {
            $outer->where(function ($q) use ($phrase, $columns) {
                foreach ($columns as $i => $col) {
                    $method = $i === 0 ? 'where' : 'orWhere';
                    $q->{$method}($col, 'ilike', $phrase);
                }
            });
            if (count($tokens) > 1) {
                $outer->orWhere(function ($all) use ($tokens, $columns) {
                    foreach ($tokens as $token) {
                        $like = '%' . $token . '%';
                        $all->where(function ($one) use ($like, $columns) {
                            foreach ($columns as $i => $col) {
                                $method = $i === 0 ? 'where' : 'orWhere';
                                $one->{$method}($col, 'ilike', $like);
                            }
                        });
                    }
                });
            }
        });
    }

    /**
     * Helper used for type allows revision.
     */
    public static function typeAllowsRevision(?object $typeRow): bool
    {
        if (! $typeRow) {
            return true;
        }

        // Legacy doc_types.allows_revision was removed. Syllabi / TOS / rubric stay Rev 0;
        // Recurring filings use version_type instead of a catalog flag.
        return ! self::isSyllabiLikeName($typeRow->doc_type_name ?? null);
    }

    /**
     * Effective revision stacking for a registration: prefer subtype, else parent type.
     */
    public static function effectiveTypeAllowsRevision(mixed $docTypeId, mixed $subTypeId = null): bool
    {
        $subId = $subTypeId !== null && $subTypeId !== '' ? (int) $subTypeId : 0;
        $typeId = $docTypeId !== null && $docTypeId !== '' ? (int) $docTypeId : 0;
        $id = $subId > 0 ? $subId : $typeId;
        if ($id < 1) {
            return true;
        }

        $row = DB::table('dcs_doc_types')->where('id', $id)->first(['id', 'doc_type_name']);

        return self::typeAllowsRevision($row);
    }

    /**
     * Helper used for supports allows revision column.
     */
    public static function supportsAllowsRevisionColumn(): bool
    {
        return self::hasColumnCached('dcs_masterlist_registration', 'allows_revision');
    }

    /**
     * Helper used for parent type id map.
     */
    public static function parentTypeIdMap(): array
    {
        static $map = null;
        if ($map !== null) {
            return $map;
        }

        $byName = DB::table('dcs_doc_types')
            ->whereNull('parent_id')
            ->get(['id', 'doc_type_name'])
            ->mapWithKeys(fn ($row) => [mb_strtolower(trim($row->doc_type_name)) => (int) $row->id]);

        $map = [
            'internal_docs' => $byName['internal'] ?? 1,
            'internal_forms' => $byName['internal forms'] ?? 2,
            'external_docs' => $byName['external'] ?? 3,
            'forms' => $byName['forms'] ?? 4,
            'logbooks' => $byName['logbooks'] ?? 5,
        ];

        return $map;
    }

    /**
     * Helper used for request ids with same doc type.
     */
    public static function requestIdsWithSameDocType(object $docRequest): array
    {
        $query = DB::table('dcs_document_requests')
            ->where('doc_type_id', $docRequest->doc_type_id);

        if ($docRequest->sub_type_id === null || $docRequest->sub_type_id === '') {
            $query->whereNull('sub_type_id');
        } else {
            $query->where('sub_type_id', $docRequest->sub_type_id);
        }

        return $query->pluck('id')->all();
    }

    /**
     * Builds or formats data for format date.
     */
    public static function formatDate(mixed $val): string
    {
        if (!$val) {
            return '';
        }

        return Carbon::parse($val)->format('Y-m-d');
    }

    /**
     * DCS display dates: 1st of month → "Jan 2020"; other days → "Feb 20, 2020".
     * Storage and date inputs stay Y-m-d.
     * $longMonth is kept for callers; display always uses the month-name style above.
     */
    public static function formatSmartDate(mixed $val, string $empty = '', bool $longMonth = false): string
    {
        unset($longMonth); // kept for call-site compatibility; display is always month-name style

        if (! $val) {
            return $empty;
        }

        try {
            $date = $val instanceof Carbon ? $val : Carbon::parse($val);
        } catch (\Throwable $e) {
            return trim((string) $val);
        }

        $day = (int) $date->format('j');
        $lastDay = (int) $date->format('t');
        if ($day === 1 || $day === $lastDay) {
            return $date->format('M Y');
        }

        return $date->format('M j, Y');
    }

    /**
     * Builds or formats data for format rdp period date.
     */
    public static function formatRdpPeriodDate(mixed $val, string $empty = '—'): string
    {
        return self::formatSmartDate($val, $empty, true);
    }

    /**
     * Builds or formats data for format time.
     */
    public static function formatTime(mixed $val): string
    {
        if (!$val) {
            return '';
        }

        return Carbon::parse($val)->format('H:i');
    }

    /**
     * Builds or formats data for format display date.
     */
    public static function formatDisplayDate(mixed $val, string $empty = ''): string
    {
        return self::formatSmartDate($val, $empty);
    }

    /**
     * Builds or formats data for format display time.
     */
    public static function formatDisplayTime(mixed $val, string $empty = ''): string
    {
        if (! $val) {
            return $empty;
        }

        try {
            return Carbon::parse($val)->format('g:i A');
        } catch (\Throwable $e) {
            return trim((string) $val);
        }
    }

    /**
     * Helper used for parent doc types.
     */
    public static function parentDocTypes()
    {
        $q = DB::table('dcs_doc_types')
            ->whereNull('parent_id')
            ->orderBy('id');
        SettingsRecycleHelper::applyNotDeleted($q, 'dcs_doc_types');
        if (self::hasColumnCached('dcs_doc_types', 'is_active')) {
            $q->where('is_active', true);
        }

        return $q->get(['id', 'doc_type_name']);
    }

    /**
     * Tells whether is latest revision status — used for access and UI decisions.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function isLatestRevisionStatus(?string $status): bool
    {
        return strtolower(trim((string) $status)) !== 'obsolete';
    }

    /**
     * Helper used for int ids.
     */
    public static function intIds($ids): array
    {
        return collect($ids)->map(fn ($id) => (int) $id)->filter()->unique()->values()->all();
    }

    /**
     * One child row per request (highest id). Avoids join fan-out when a request
     * has more than one masterlist, DRF, DCN, or distribution row.
     * @param  \Illuminate\Database\Query\Builder  $query
     */
    public static function joinLatestByRequest($query, string $table, string $alias, string $parentAlias = 'dr', string $parentKey = 'id', ?array $columns = null)
    {
        $table = preg_replace('/[^a-z0-9_]/', '', $table) ?: $table;
        $alias = preg_replace('/[^a-z0-9_]/', '', $alias) ?: $alias;
        $parentAlias = preg_replace('/[^a-z0-9_]/', '', $parentAlias) ?: $parentAlias;
        $parentKey = preg_replace('/[^a-z0-9_]/', '', $parentKey) ?: $parentKey;

        if ($columns === null) {
            $selectList = '*';
        } else {
            $selectList = 'request_id';
            foreach ($columns as $column) {
                $column = preg_replace('/[^a-z0-9_]/', '', (string) $column);
                if ($column === '' || $column === 'request_id') {
                    continue;
                }
                $selectList .= ', '.$column;
            }
        }

        $derived = "(SELECT DISTINCT ON (request_id) {$selectList} FROM {$table} ORDER BY request_id, id DESC) as {$alias}";

        return $query->leftJoin(DB::raw($derived), "{$alias}.request_id", '=', "{$parentAlias}.{$parentKey}");
    }

    /**
     * Applies a query filter/scope: apply not deleted.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     */
    public static function applyNotDeleted($query, string $alias = 'dr')
    {
        if (self::hasColumnCached('dcs_document_requests', 'deleted_at')) {
            $query->whereNull($alias . '.deleted_at');
        }

        return $query;
    }

    /**
     * Inventory / campus-wide DCS scope: Super Admin or Admin DCS clearance
     * (role-based; office assignment does not matter).
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    // =====================================================================
    // SECTION: ACCESS CONTROL — full vs limited DCS, RFIU, office intake, modules
    // =====================================================================
    
    public static function canViewAllDocuments(): bool
    {
        return self::isFullDcsUser();
    }

    /**
     * Helper used for current office code.
     */
    public static function currentOfficeCode(): ?string
    {
        $code = auth()->user()?->details?->office?->office_code ?? null;

        return $code !== null && $code !== '' ? strtoupper(trim((string) $code)) : null;
    }

    /**
     * office_own / recorded_at_office value that satisfies the sys_office FK.
     * Prefer the account's office_id row; otherwise match a candidate code exactly as stored.
     */
    public static function rdpOfficeOwnCode(?string $preferred = null): ?string
    {
        $details = auth()->user()?->details;
        $officeId = (int) ($details?->office_id ?? $details?->office?->id ?? 0);
        if ($officeId > 0) {
            $fromId = self::resolveSysOfficeCode(null, $officeId);
            if ($fromId !== null) {
                return $fromId;
            }
        }

        foreach ([$preferred, self::currentOfficeCode(), $details?->office?->office_code ?? null] as $candidate) {
            $exact = self::resolveSysOfficeCode($candidate);
            if ($exact !== null) {
                return $exact;
            }
        }

        return null;
    }

    /**
     * Exact sys_office.office_code for FK columns (office_own, rdp_duplication_section, …).
     * Never uppercase a code before insert — PostgreSQL FK match is case-sensitive.
     */
    public static function resolveSysOfficeCode(?string $codeOrName = null, ?int $officeId = null): ?string
    {
        $officeTable = self::hasTableCached('sys_office') ? 'sys_office' : 'office';
        if ($officeId !== null && $officeId > 0) {
            $fromId = DB::table($officeTable)->where('id', $officeId)->value('office_code');
            if (is_string($fromId) && trim($fromId) !== '') {
                return trim($fromId);
            }
        }

        $candidate = trim((string) $codeOrName);
        if ($candidate === '') {
            return null;
        }

        $exact = DB::table($officeTable)
            ->whereRaw('UPPER(TRIM(office_code)) = ?', [mb_strtoupper($candidate)])
            ->value('office_code');
        if (is_string($exact) && trim($exact) !== '') {
            return trim($exact);
        }

        $byName = DB::table($officeTable)
            ->whereRaw('UPPER(TRIM(office_name)) = ?', [mb_strtoupper($candidate)])
            ->value('office_code');
        if (is_string($byName) && trim($byName) !== '') {
            return trim($byName);
        }

        return null;
    }

    /**
     * Parses or normalizes values used by resolve sys office codes.
     * @param  list<string|null>  $codes
     * @return list<string>
     */
    public static function resolveSysOfficeCodes(array $codes): array
    {
        $out = [];
        $seen = [];
        foreach ($codes as $code) {
            $exact = self::resolveSysOfficeCode(is_string($code) ? $code : null);
            if ($exact === null) {
                continue;
            }
            $key = mb_strtoupper($exact);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $exact;
        }

        return $out;
    }

    /**
     * Helper used for rfio office codes.
     */
    public static function rfioOfficeCodes(): array
    {
        return ['RFIO', 'RFOIU'];
    }

    /**
     * Tells whether is rfio office — used for access and UI decisions.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function isRfioOffice(): bool
    {
        $code = self::currentOfficeCode();

        return $code !== null && in_array($code, self::rfioOfficeCodes(), true);
    }

    /**
     * Office code to notify for RFIU intake review — matches the row that exists in sys_office.
     */
    public static function rfioNotificationOfficeCode(): string
    {
        static $resolved = null;
        if ($resolved !== null) {
            return $resolved;
        }

        $officeTable = self::hasTableCached('sys_office') ? 'sys_office' : 'office';
        foreach (self::rfioOfficeCodes() as $code) {
            if (DB::table($officeTable)->whereRaw('UPPER(TRIM(office_code)) = ?', [$code])->exists()) {
                return $resolved = $code;
            }
        }

        return $resolved = 'RFOIU';
    }

    /**
     * Helper used for dcs module columns.
     */
    public static function dcsModuleColumns(): array
    {
        return [
            'register' => 'dcs_can_register',
            'settings' => 'dcs_can_settings',
            'recycle_bin' => 'dcs_can_recycle_bin',
            'review_intake' => 'dcs_can_review_intake',
            'reports' => 'dcs_can_reports',
            'review' => 'dcs_can_review',
            'stamping' => 'dcs_can_stamping',
            'database' => 'dcs_can_database',
            'manage_files' => 'dcs_can_manage_files',
            'random_check' => 'dcs_can_random_check',
        ];
    }

    /**
     * Helper used for dcs admin module columns.
     */
    public static function dcsAdminModuleColumns(): array
    {
        $columns = self::dcsModuleColumns();
        unset($columns['recycle_bin']);

        return $columns;
    }

    /**
     * Tells whether has dcs admin access — used for access and UI decisions.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function hasDcsAdminAccess(?object $perms = null): bool
    {
        $perms ??= auth()->user()?->permissions;
        if (!$perms) {
            return false;
        }
        foreach (self::dcsAdminModuleColumns() as $column) {
            if (!empty($perms->{$column})) {
                return true;
            }
        }

        return false;
    }

    /**
     * Tells whether has any dcs module flag — used for access and UI decisions.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function hasAnyDcsModuleFlag(?object $perms = null): bool
    {
        return self::hasDcsAdminAccess($perms);
    }

    /**
     * Tells whether the user may open Office Intake modules.
     *
     * DEBUG: office nav missing → role flags checked here.
     */
    public static function canAccessOfficeIntake(): bool
    {
        static $memo = [];
        $uid = (int) auth()->id();
        if ($uid > 0 && array_key_exists($uid, $memo)) {
            return $memo[$uid];
        }

        $perms = auth()->user()?->permissions;
        if (!$perms) {
            return $uid > 0 ? ($memo[$uid] = false) : false;
        }
        if (!empty($perms->is_sadm) || self::isFullDcsUser()) {
            return $uid > 0 ? ($memo[$uid] = true) : true;
        }
        if (empty($perms->can_access_dcs)) {
            return $uid > 0 ? ($memo[$uid] = false) : false;
        }
        $details = self::hasTableCached('sys_condition_details') ? 'sys_condition_details' : 'condition_details';
        if (self::hasColumnCached($details, 'dcs_can_office_intake')) {
            $res = !empty($perms->dcs_can_office_intake);
            return $uid > 0 ? ($memo[$uid] = $res) : $res;
        }

        $res = self::isLimitedDcsUser();
        return $uid > 0 ? ($memo[$uid] = $res) : $res;
    }

    /**
     * Resolves the DCS College linked to the authenticated user's office (via dcs_colleges.office_id,
     * with automatic fallback matching by college_code or normalized college_name).
     * Non-college offices return null.
     */
    public static function currentCollege(): ?object
    {
        static $memo = [];
        $officeId = self::currentOfficeId();
        if (! $officeId || ! self::hasTableCached('dcs_colleges')) {
            return null;
        }
        if (array_key_exists($officeId, $memo)) {
            return $memo[$officeId];
        }

        $hasOfficeIdCol = self::hasColumnCached('dcs_colleges', 'office_id');
        $office = auth()->user()?->details?->office;
        $officeCode = strtoupper(trim((string) ($office->office_code ?? '')));
        $officeName = trim((string) ($office->office_name ?? ''));
        if ($officeCode === '' && $officeName === '') {
            $officeTable = self::hasTableCached('sys_office') ? 'sys_office' : 'office';
            if (self::hasTableCached($officeTable)) {
                $oRow = DB::table($officeTable)->where('id', $officeId)->first(['office_code', 'office_name']);
                $officeCode = strtoupper(trim((string) ($oRow->office_code ?? '')));
                $officeName = trim((string) ($oRow->office_name ?? ''));
            }
        }

        $normalize = static function (string $s): string {
            $s = mb_strtolower(trim($s));
            $s = str_replace('&', ' and ', $s);
            $s = (string) preg_replace('/[^a-z0-9]+/u', ' ', $s);

            return trim($s);
        };
        $normOfficeName = $normalize($officeName);

        // Prefer exact college_code or normalized college_name match first so a stale/swapped
        // dcs_colleges.office_id can never route a college (e.g. CAS) to another college (e.g. CTDE).
        if ($officeCode !== '' || $normOfficeName !== '') {
            $allQ = DB::table('dcs_colleges');
            SettingsRecycleHelper::applyNotDeleted($allQ, 'dcs_colleges');
            $cols = $hasOfficeIdCol ? ['id', 'office_id', 'college_code', 'college_name'] : ['id', 'college_code', 'college_name'];
            foreach ($allQ->get($cols) as $col) {
                $cCode = strtoupper(trim((string) ($col->college_code ?? '')));
                $cNorm = $normalize((string) ($col->college_name ?? ''));
                $matched = ($officeCode !== '' && $cCode !== '' && $cCode === $officeCode)
                    || ($normOfficeName !== '' && $cNorm !== '' && $cNorm === $normOfficeName);
                if ($matched) {
                    if ($hasOfficeIdCol && (int) ($col->office_id ?? 0) !== $officeId) {
                        try {
                            DB::table('dcs_colleges')->where('id', (int) $col->id)->update(['office_id' => $officeId]);
                            $col->office_id = $officeId;
                        } catch (\Throwable) {
                            // non-fatal
                        }
                    }

                    return $memo[$officeId] = $col;
                }
            }
        }

        if ($hasOfficeIdCol) {
            $q = DB::table('dcs_colleges')->where('office_id', $officeId);
            SettingsRecycleHelper::applyNotDeleted($q, 'dcs_colleges');
            $direct = $q->first(['id', 'office_id', 'college_code', 'college_name']);
            if ($direct) {
                return $memo[$officeId] = $direct;
            }
        }

        return $memo[$officeId] = null;
    }

    /**
     * Whether the current Office Intake user can manage curricula & courses for their own college.
     * Requires: Office Intake + dcs_can_manage_courses clearance + user's office mapped in dcs_colleges.
     */
    public static function canManageCollegeCourses(): bool
    {
        if (! self::canAccessOfficeIntake()) {
            return false;
        }
        if (self::currentCollege() === null) {
            return false;
        }
        $perms = auth()->user()?->permissions;
        if (! $perms) {
            return false;
        }
        if (! empty($perms->is_sadm)) {
            return true;
        }
        $details = self::hasTableCached('sys_condition_details') ? 'sys_condition_details' : 'condition_details';
        if (! self::hasColumnCached($details, 'dcs_can_manage_courses')) {
            return false;
        }

        return ! empty($perms->dcs_can_manage_courses);
    }

    /**
     * Whether the current user can add/manage academic programs for a college in Curriculum & Courses.
     * Full DCS users / Super Admins always have access; Office Intake users require the
     * dedicated `dcs_can_manage_programs` clearance plus a mapped college.
     */
    public static function canManageCollegePrograms(): bool
    {
        $perms = auth()->user()?->permissions;
        if (! $perms) {
            return false;
        }
        if (! empty($perms->is_sadm) || self::isFullDcsUser()) {
            return true;
        }
        if (! self::canAccessOfficeIntake() || self::currentCollege() === null) {
            return false;
        }
        $details = self::hasTableCached('sys_condition_details') ? 'sys_condition_details' : 'condition_details';
        if (! self::hasColumnCached($details, 'dcs_can_manage_programs')) {
            return false;
        }

        return ! empty($perms->dcs_can_manage_programs);
    }

    /**
     * Whether the current user can add school years in Curriculum & Courses.
     * Full DCS users / Super Admins always have access; Office Intake users require
     * the dedicated `dcs_can_manage_school_years` clearance.
     */
    public static function canManageSchoolYears(): bool
    {
        $perms = auth()->user()?->permissions;
        if (! $perms) {
            return false;
        }
        if (self::isFullDcsUser()) {
            return true;
        }
        if (! self::canAccessOfficeIntake()) {
            return false;
        }
        $details = self::hasTableCached('sys_condition_details') ? 'sys_condition_details' : 'condition_details';
        if (! self::hasColumnCached($details, 'dcs_can_manage_school_years')) {
            return false;
        }

        return ! empty($perms->dcs_can_manage_school_years);
    }

    /**
     * Whether the current user can delete curricula in Curriculum & Courses.
     * Full DCS users / Super Admins always have access; Office Intake users require
     * the dedicated `dcs_can_delete_curricula` clearance (OFF by default).
     */
    public static function canDeleteCurricula(): bool
    {
        $perms = auth()->user()?->permissions;
        if (! $perms) {
            return false;
        }
        if (self::isFullDcsUser()) {
            return true;
        }
        if (! self::canAccessOfficeIntake() || self::currentCollege() === null) {
            return false;
        }
        $details = self::hasTableCached('sys_condition_details') ? 'sys_condition_details' : 'condition_details';
        if (! self::hasColumnCached($details, 'dcs_can_delete_curricula')) {
            return false;
        }

        return ! empty($perms->dcs_can_delete_curricula);
    }

    /**
     * Whether the current Office Intake user can view read-only Syllabi & TOS/Rubrics monitoring for their college.
     * Requires: Office Intake + dcs_can_view_syllabi_monitoring clearance + user's office mapped in dcs_colleges.
     */
    public static function canViewCollegeSyllabiMonitoring(): bool
    {
        if (! self::canAccessOfficeIntake()) {
            return false;
        }
        if (self::currentCollege() === null) {
            return false;
        }
        $perms = auth()->user()?->permissions;
        if (! $perms) {
            return false;
        }
        if (! empty($perms->is_sadm)) {
            return true;
        }
        $details = self::hasTableCached('sys_condition_details') ? 'sys_condition_details' : 'condition_details';
        if (! self::hasColumnCached($details, 'dcs_can_view_syllabi_monitoring')) {
            return false;
        }

        return ! empty($perms->dcs_can_view_syllabi_monitoring);
    }

    /**
     * Whether the current user may submit Syllabi / TOS / Rubrics DRFs.
     * Full DCS users / Super Admins always have access.
     * Office Intake users must belong to an academic college AND have College Records Custodian
     * syllabi/course clearance (`dcs_can_manage_courses` or `dcs_can_view_syllabi_monitoring`).
     */
    public static function canRequestSyllabiTos(): bool
    {
        if (self::isFullDcsUser()) {
            return true;
        }
        if (! self::canAccessOfficeIntake() || self::currentCollege() === null) {
            return false;
        }

        return self::canManageCollegeCourses() || self::canViewCollegeSyllabiMonitoring();
    }

    /**
     * Tells whether the user is a full Admin DCS user (not office-only).
     *
     * DEBUG: wrongly treated as office-only → isLimitedDcsUser vs this.
     */
    public static function isFullDcsUser(): bool
    {
        static $memo = [];
        $uid = (int) auth()->id();
        if ($uid > 0 && array_key_exists($uid, $memo)) {
            return $memo[$uid];
        }

        $perms = auth()->user()?->permissions;
        if (!$perms) {
            return $uid > 0 ? ($memo[$uid] = false) : false;
        }
        if (!empty($perms->is_sadm)) {
            return $uid > 0 ? ($memo[$uid] = true) : true;
        }
        if (empty($perms->can_access_dcs)) {
            return $uid > 0 ? ($memo[$uid] = false) : false;
        }
        $details = self::hasTableCached('sys_condition_details') ? 'sys_condition_details' : 'condition_details';
        if (self::hasColumnCached($details, 'dcs_can_office_intake') && ! empty($perms->dcs_can_office_intake)) {
            return $uid > 0 ? ($memo[$uid] = false) : false;
        }

        $res = self::hasDcsAdminAccess($perms);
        return $uid > 0 ? ($memo[$uid] = $res) : $res;
    }

    /**
     * Tells whether the user is office-intake-only (allowlist applies).
     *
     * DEBUG: Admin DCS blocked for staff → this returning true unexpectedly.
     */
    public static function isLimitedDcsUser(): bool
    {
        $perms = auth()->user()?->permissions;
        if (!$perms) {
            return false;
        }
        if (!empty($perms->is_sadm)) {
            return false;
        }
        if (empty($perms->can_access_dcs)) {
            return false;
        }

        return !self::isFullDcsUser();
    }

    /**
     * Access DCS is on, but neither Office Intake nor Document Controller (Admin DCS)
     * clearances were granted — user can open DCS shell only.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function isDcsPathPending(): bool
    {
        $perms = auth()->user()?->permissions;
        if (! $perms || ! empty($perms->is_sadm)) {
            return false;
        }
        if (empty($perms->can_access_dcs)) {
            return false;
        }

        return ! self::isFullDcsUser() && ! self::canAccessOfficeIntake();
    }

    /**
     * Tells whether the user’s role may open a DCS module (register, review, etc.).
     *
     * DEBUG: module 403 → RequireDcsModule + this flag check.
     */
    public static function canAccessDcsModule(string $module): bool
    {
        $perms = auth()->user()?->permissions;
        if (!$perms) {
            return false;
        }

        $columns = self::dcsModuleColumns();
        if (! isset($columns[$module])) {
            return false;
        }

        if ($module === 'recycle_bin') {
            return self::canAccessAdminRecycleBin();
        }

        if (! empty($perms->is_sadm)) {
            return true;
        }

        if (! self::isFullDcsUser()) {
            return false;
        }

        $col = $columns[$module];
        $details = self::hasTableCached('sys_condition_details') ? 'sys_condition_details' : 'condition_details';
        if (self::hasColumnCached($details, $col)) {
            return ! empty($perms->{$col});
        }

        return true;
    }

    /**
     * Granular DCS clearance: approve/reject cross-office (non-originating) DCN revision requests.
     */
    public static function canApproveNonOriginatingDcn(): bool
    {
        return self::checkGranularDcsClearance('dcs_can_approve_non_origin');
    }

    /**
     * Granular DCS clearance: edit registered documents and view edit history.
     */
    public static function canEditDcsDocuments(): bool
    {
        return self::checkGranularDcsClearance('dcs_can_edit_documents');
    }

    /**
     * Granular DCS clearance: soft-delete registered documents to the DCS Recycle Bin.
     */
    public static function canDeleteDcsDocuments(): bool
    {
        return self::checkGranularDcsClearance('dcs_can_delete_documents');
    }

    private static function checkGranularDcsClearance(string $column): bool
    {
        $perms = auth()->user()?->permissions;
        if (! $perms) {
            return false;
        }
        if (! empty($perms->is_sadm)) {
            return true;
        }
        if (! self::isFullDcsUser()) {
            return false;
        }
        \App\Services\DcsGovernanceService::ensureGranularClearanceColumns();
        $details = self::hasTableCached('sys_condition_details') ? 'sys_condition_details' : 'condition_details';
        if (self::hasColumnCached($details, $column) && $perms->{$column} !== null) {
            return (bool) $perms->{$column};
        }

        return true;
    }

    /**
     * Intake-only DCS users may see their own office DRF/DCN links (and plain /dcs).
     * RFIU processing notices (/dcs/register/requests/…, /dcs/requests/…) stay
     * Document Controller only — even when both roles share the RFOIU office.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function isAllowedNotificationForLimitedDcs(?string $redirectUrl): bool
    {
        $url = trim((string) $redirectUrl);
        if ($url === '' || $url === '/dcs' || $url === '/dcs/') {
            return true;
        }

        $path = ltrim((string) (parse_url($url, PHP_URL_PATH) ?? $url), '/');
        if ($path === 'dcs' || str_starts_with($path, 'dcs/office/')) {
            return true;
        }

        return false;
    }

    /**
     * True when the notice points at a specific office DRF/DCN the current user created.
     * Office-wide links (/dcs/office/documents, indexes) return null (= not form-specific).
     */
    public static function officeIntakeFormOwnerId(?string $redirectUrl): ?int
    {
        $url = trim((string) $redirectUrl);
        if ($url === '') {
            return null;
        }

        $path = ltrim((string) (parse_url($url, PHP_URL_PATH) ?? $url), '/');
        if (! preg_match('#^dcs/office/(drf|dcn)/(\d+)(?:/edit)?$#', $path, $matches)) {
            return null;
        }

        $type = $matches[1];
        $id = (int) $matches[2];
        $record = $type === 'dcn'
            ? OfficeIntakeHelper::findOfficeDcn($id)
            : OfficeIntakeHelper::findOfficeDrf($id);

        if (! $record) {
            return 0;
        }

        return (int) ($record->created_by ?? 0);
    }

    /**
     * Limited intake users only see form-specific notices for DRF/DCN they created
     * (same rule as My DRF / My DCN). Shared office codes (e.g. RFOIU) must not
     * surface a colleague's "Your DRF was registered" success notice.
     */
    public static function limitedUserOwnsOfficeIntakeNotice(?string $redirectUrl, ?int $userId = null): bool
    {
        // Registered success is office-wide (notification already scoped to the creating office).
        if (self::isOfficeIntakeRegisteredSuccessNotice($redirectUrl)) {
            return true;
        }

        $ownerId = self::officeIntakeFormOwnerId($redirectUrl);
        if ($ownerId === null) {
            // Not a form-specific link (documents list, /dcs, etc.).
            return true;
        }

        $userId = $userId ?? (int) (auth()->id() ?? 0);
        if ($userId < 1 || $ownerId < 1) {
            return false;
        }

        return $ownerId === $userId;
    }

    /**
     * Tells whether is office intake registered success notice — used for access and UI decisions.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function isOfficeIntakeRegisteredSuccessNotice(?string $redirectUrl): bool
    {
        $url = trim((string) $redirectUrl);
        if ($url === '') {
            return false;
        }

        $path = ltrim((string) (parse_url($url, PHP_URL_PATH) ?? $url), '/');
        $query = parse_url($url, PHP_URL_QUERY);
        $params = [];
        if (is_string($query) && $query !== '') {
            parse_str($query, $params);
        }

        return preg_match('#^dcs/office/(drf|dcn)/\d+#', $path) === 1
            && ! empty($params['registered']);
    }

    /**
     * Client-office intake notices (print/sign, correction return, registered success).
     * Document Controllers in the same RFOIU office must not see these.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function isOfficeIntakeSubmitterSuccessNotice(?string $redirectUrl, ?string $content = null): bool
    {
        $url = trim((string) $redirectUrl);
        if ($url !== '') {
            $path = ltrim((string) (parse_url($url, PHP_URL_PATH) ?? $url), '/');
            $query = parse_url($url, PHP_URL_QUERY);
            $params = [];
            if (is_string($query) && $query !== '') {
                parse_str($query, $params);
            }

            if (
                preg_match('#^dcs/office/(drf|dcn)/\d+#', $path)
                && ! empty($params['registered'])
            ) {
                return true;
            }
        }

        $content = trim((string) $content);
        if ($content === '') {
            return false;
        }

        // Print & sign / correction / registered — all addressed to the submitting office.
        if (
            str_starts_with($content, 'Your Document Request Form')
            || str_starts_with($content, 'Your Document Change Notice')
            || str_starts_with($content, 'RFIU returned your ')
            || str_starts_with($content, 'RFIO returned your ')
            || str_starts_with($content, 'I have reviewed your request')
        ) {
            return true;
        }

        return str_contains($content, 'You can now print and sign');
    }

    /**
     * HEAD-only notice: Document Controllers in RFOIU must not see edit-request
     * queue alerts they themselves (or peers) triggered for HEAD Admin review.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function isEditRequestHeadNotice(?string $redirectUrl): bool
    {
        $path = ltrim((string) (parse_url(trim((string) $redirectUrl), PHP_URL_PATH) ?? ''), '/');

        return $path === 'dcs/edit-requests' || str_starts_with($path, 'dcs/edit-requests/');
    }

    /**
     * Approve/deny notices are for the requesting Document Controller only
     * (office-wide RFOIU would otherwise show them to HEAD Admin too).
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function isEditRequestDecisionNotice(?string $redirectUrl, ?string $content = null): bool
    {
        $content = trim((string) $content);
        if ($content !== '' && str_starts_with($content, 'Your edit request for')) {
            return true;
        }

        $url = trim((string) $redirectUrl);
        if ($url === '') {
            return false;
        }

        $query = (string) (parse_url($url, PHP_URL_QUERY) ?? '');
        parse_str($query, $params);

        return isset($params['edit_for']) && (int) $params['edit_for'] > 0;
    }

    /**
     * Filters bell notifications so limited/office users only see what they should.
     *
     * DEBUG: wrong notices for office user → this filter.
     * @param  \Illuminate\Support\Collection<int, object>  $rows
     * @return \Illuminate\Support\Collection<int, object>
     */
    // =====================================================================
    // SECTION: NOTIFICATION BELL — visibility filters for limited / office users
    // =====================================================================
    
    public static function filterBellNotifications($rows)
    {
        $rows = collect($rows);

        if (self::isLimitedDcsUser()) {
            $userId = (int) (auth()->id() ?? 0);
            $rows = $rows
                ->filter(fn ($row) => self::isAllowedNotificationForLimitedDcs($row->redirect_url ?? null))
                ->filter(fn ($row) => self::limitedUserOwnsOfficeIntakeNotice(
                    $row->redirect_url ?? null,
                    $userId
                ))
                ->values();
        } elseif (self::canBrowseAllOfficeIntake()) {
            // RFIU / Document Controllers share the RFIU office with limited intake staff.
            // Hide client-office submitter success & office-incoming notices from controllers only.
            $rows = $rows
                ->filter(fn ($row) => ! self::isOfficeIntakeSubmitterSuccessNotice(
                    $row->redirect_url ?? null,
                    $row->content ?? null
                ))
                ->filter(fn ($row) => ! OfficeIntakeHelper::isIncomingNoticeUrl($row->redirect_url ?? null))
                ->values();
        }

        // Hide leftover notices from the retired edit-request workflow.
        $rows = $rows
            ->filter(fn ($row) => ! self::isEditRequestHeadNotice($row->redirect_url ?? null))
            ->filter(fn ($row) => ! self::isEditRequestDecisionNotice($row->redirect_url ?? null, $row->content ?? null))
            ->values();

        // Receipt acknowledgements are for other users in the same office.
        $rows = $rows
            ->filter(function ($row) {
                $query = (string) (parse_url((string) ($row->redirect_url ?? ''), PHP_URL_QUERY) ?? '');
                parse_str($query, $params);
                $ackBy = (int) ($params['ack_by'] ?? 0);

                return $ackBy < 1 || $ackBy !== (int) (auth()->id() ?? 0);
            })
            ->values();

        return $rows
            ->filter(function ($row) {
                $intake = OfficeIntakeHelper::parseIntakeNotificationUrl($row->redirect_url ?? null);
                if (! $intake) {
                    return true;
                }

                return ! OfficeIntakeHelper::isIntakeRegistered($intake['type'], $intake['id']);
            })
            ->filter(function ($row) {
                if (! OfficeIntakeHelper::isIncomingNoticeUrl($row->redirect_url ?? null)) {
                    return true;
                }

                return OfficeIntakeHelper::incomingNoticeStillOpen($row->redirect_url ?? null);
            })
            ->values();
    }

    /**
     * Shared visibility for the header bell and /chat/unread-count.
     * Excludes removed / dismissed notices so the red dot matches an empty inbox.
     * @param  list<string>  $allowedSubsystems
     * @return \Illuminate\Database\Query\Builder
     */
    public static function bellNotificationsBaseQuery(int $userId, string $officeCode, array $allowedSubsystems)
    {
        $notifTbl = self::hasTableCached('sys_notifications') ? 'sys_notifications' : 'notifications';
        $notifContentTbl = self::hasTableCached('sys_notif_content') ? 'sys_notif_content' : 'notif_content';
        $subsystemsTbl = self::hasTableCached('sys_subsystems') ? 'sys_subsystems' : 'subsystems';
        $notifDivTbl = self::hasTableCached('sys_notification_div') ? 'sys_notification_div' : 'notification_div';

        $officeCodes = [];
        $pushOffice = static function (?string $code) use (&$officeCodes): void {
            $code = trim((string) $code);
            if ($code === '') {
                return;
            }
            $resolved = \App\Services\DcsNotificationService::resolveOfficeCode($code) ?? $code;
            foreach ([$resolved, $code] as $candidate) {
                $candidate = trim((string) $candidate);
                if ($candidate === '') {
                    continue;
                }
                foreach ($officeCodes as $existing) {
                    if (strcasecmp($existing, $candidate) === 0) {
                        continue 2;
                    }
                }
                $officeCodes[] = $candidate;
            }
        };

        $pushOffice($officeCode);
        // Admin DCS / Super Admin may be assigned outside RFOIU — still surface RFIU queue notices
        // (e.g. office marked a distributed document received).
        if (self::isFullDcsUser()) {
            $pushOffice(self::rfioNotificationOfficeCode());
            foreach (self::rfioOfficeCodes() as $alias) {
                $pushOffice($alias);
            }
        }

        $query = DB::table($notifTbl)
            ->join($notifContentTbl, $notifTbl . '.contents', '=', $notifContentTbl . '.id')
            ->join($subsystemsTbl, $notifContentTbl . '.system', '=', $subsystemsTbl . '.subsystem_id')
            ->leftJoin($notifDivTbl, function ($join) use ($userId, $notifTbl, $notifDivTbl) {
                $join->on($notifTbl . '.id', '=', $notifDivTbl . '.id')
                    ->where($notifDivTbl . '.account_rec', '=', $userId);
            })
            ->whereIn($notifTbl . '.office', $officeCodes !== [] ? $officeCodes : [trim($officeCode)])
            ->whereIn($subsystemsTbl . '.subsystem_name', $allowedSubsystems)
            ->where(function ($q) use ($notifDivTbl) {
                $q->whereNull($notifDivTbl . '.is_in_user_list')
                    ->orWhere($notifDivTbl . '.is_in_user_list', 1);
            });

        if (self::hasColumnCached($notifDivTbl, 'is_dismissed')) {
            $query->where(function ($q) use ($notifDivTbl) {
                $q->whereNull($notifDivTbl . '.is_dismissed')
                    ->orWhere($notifDivTbl . '.is_dismissed', false);
            });
        }

        return $query;
    }

    /**
     * Helper used for count visible unread notifications.
     */
    public static function countVisibleUnreadNotifications(int $userId, string $officeCode, array $allowedSubsystems, bool $excludeMuted = false): int
    {
        $notifTbl = self::hasTableCached('sys_notifications') ? 'sys_notifications' : 'notifications';
        $notifContentTbl = self::hasTableCached('sys_notif_content') ? 'sys_notif_content' : 'notif_content';
        $notifDivTbl = self::hasTableCached('sys_notification_div') ? 'sys_notification_div' : 'notification_div';
        $subsystemsTbl = self::hasTableCached('sys_subsystems') ? 'sys_subsystems' : 'subsystems';

        $query = self::bellNotificationsBaseQuery($userId, $officeCode, $allowedSubsystems)
            ->where(function ($q) use ($notifDivTbl) {
                $q->whereNull($notifDivTbl . '.status')
                    ->orWhere($notifDivTbl . '.status', 'unread');
            })
            ->select(
                $notifTbl . '.id',
                $subsystemsTbl . '.subsystem_name',
                $notifContentTbl . '.redirect_url',
                $notifContentTbl . '.content',
                $notifTbl . '.created_at'
            );

        $list = self::filterBellNotifications($query->get());
        if ($excludeMuted) {
            $mutedMap = \App\Helpers\NotificationFilterHelper::getUserMutedMap($userId);
            if (!empty($mutedMap)) {
                $list = $list->reject(fn ($item) => \App\Helpers\NotificationFilterHelper::isMuted(
                    (string) ($item->content ?? ''),
                    (string) ($item->subsystem_name ?? ''),
                    $mutedMap,
                    $item->created_at ?? null
                ));
            }
        }

        return $list->count();
    }

    /**
     * Helper used for count visible unread notifications by subsystem.
     * @param  array<int, string>  $allowedSubsystems
     * @return array<string, int>
     */
    public static function countVisibleUnreadNotificationsBySubsystem(int $userId, string $officeCode, array $allowedSubsystems): array
    {
        $notifTbl = self::hasTableCached('sys_notifications') ? 'sys_notifications' : 'notifications';
        $notifContentTbl = self::hasTableCached('sys_notif_content') ? 'sys_notif_content' : 'notif_content';
        $notifDivTbl = self::hasTableCached('sys_notification_div') ? 'sys_notification_div' : 'notification_div';
        $subsystemsTbl = self::hasTableCached('sys_subsystems') ? 'sys_subsystems' : 'subsystems';

        $query = self::bellNotificationsBaseQuery($userId, $officeCode, $allowedSubsystems)
            ->where(function ($q) use ($notifDivTbl) {
                $q->whereNull($notifDivTbl . '.status')
                    ->orWhere($notifDivTbl . '.status', 'unread');
            })
            ->select(
                $notifTbl . '.id',
                $subsystemsTbl . '.subsystem_name',
                $notifContentTbl . '.redirect_url',
                $notifContentTbl . '.content',
                $notifTbl . '.created_at'
            );

        $list = self::filterBellNotifications($query->get());
        $mutedMap = \App\Helpers\NotificationFilterHelper::getUserMutedMap($userId);
        if (! empty($mutedMap)) {
            $list = $list->reject(fn ($item) => \App\Helpers\NotificationFilterHelper::isMuted(
                (string) ($item->content ?? ''),
                (string) ($item->subsystem_name ?? ''),
                $mutedMap,
                $item->created_at ?? null
            ));
        }
        $counts = [];
        foreach ($list as $item) {
            $name = trim((string) ($item->subsystem_name ?? ''));
            if ($name !== '') {
                $counts[$name] = ($counts[$name] ?? 0) + 1;
            }
        }

        return $counts;
    }

    /**
     * Latest unread system notice formatted for the popout notification overlay.
     * @param  array<int, string>  $allowedSubsystems
     * @return array<string, mixed>|null
     */
    public static function latestVisibleUnreadNotification(int $userId, string $officeCode, array $allowedSubsystems, bool $excludeMuted = true): ?array
    {
        $notifTbl = self::hasTableCached('sys_notifications') ? 'sys_notifications' : 'notifications';
        $notifContentTbl = self::hasTableCached('sys_notif_content') ? 'sys_notif_content' : 'notif_content';
        $notifDivTbl = self::hasTableCached('sys_notification_div') ? 'sys_notification_div' : 'notification_div';
        $subsystemsTbl = self::hasTableCached('sys_subsystems') ? 'sys_subsystems' : 'subsystems';

        $query = self::bellNotificationsBaseQuery($userId, $officeCode, $allowedSubsystems)
            ->where(function ($q) use ($notifDivTbl) {
                $q->whereNull($notifDivTbl . '.status')
                    ->orWhere($notifDivTbl . '.status', 'unread');
            })
            ->orderBy($notifTbl . '.created_at', 'desc')
            ->select(
                $notifTbl . '.id',
                $subsystemsTbl . '.subsystem_name',
                $notifContentTbl . '.redirect_url',
                $notifContentTbl . '.content',
                $notifTbl . '.created_at'
            );

        $filtered = self::filterBellNotifications($query->take(20)->get());
        if ($excludeMuted) {
            $mutedMap = \App\Helpers\NotificationFilterHelper::getUserMutedMap($userId);
            if (!empty($mutedMap)) {
                $filtered = $filtered->reject(fn ($item) => \App\Helpers\NotificationFilterHelper::isMuted(
                    (string) ($item->content ?? ''),
                    (string) ($item->subsystem_name ?? ''),
                    $mutedMap,
                    $item->created_at ?? null
                ));
            }
        }
        $latest = $filtered->first();
        if (!$latest) {
            return null;
        }

        return [
            'id' => (int) $latest->id,
            'subsystem_name' => (string) ($latest->subsystem_name ?? 'RMS Notification'),
            'content' => (string) ($latest->content ?? ''),
            'redirect_url' => $latest->redirect_url ? (string) $latest->redirect_url : null,
            'time' => \Carbon\Carbon::parse($latest->created_at)->diffForHumans(),
        ];
    }

    /**
     * When browsing DCS, the bell only lists Document Control System notices
     * (same behavior as the Livewire notification component).
     * @param  array<int, string>  $allowedSubsystems
     * @return array<int, string>
     */
    public static function scopeBellSubsystemsForRequest(array $allowedSubsystems, ?string $pathHint = null): array
    {
        if (! in_array('Document Control System', $allowedSubsystems, true)) {
            return $allowedSubsystems;
        }

        $path = ltrim((string) ($pathHint ?? ''), '/');
        if ($path === '') {
            $path = ltrim((string) request()->path(), '/');
        }
        // Livewire polls and chat unread-count run under API paths — resolve the real page from Referer.
        if (
            $path === ''
            || $path === 'chat/unread-count'
            || $path === 'livewire/update'
            || str_starts_with($path, 'livewire/')
        ) {
            $referer = (string) request()->headers->get('referer', '');
            $path = ltrim((string) (parse_url($referer, PHP_URL_PATH) ?? ''), '/');
        }

        if ($path === 'dcs' || str_starts_with($path, 'dcs/') || str_starts_with($path, 'dcs')) {
            return ['Document Control System'];
        }

        return $allowedSubsystems;
    }

    /**
     * Stops the request if a required condition fails (assert full dcs user).
     *
     * DEBUG: unexpected 403 / abort → check this guard.
     */
    public static function assertFullDcsUser(?string $module = null): void
    {
        if ($module !== null) {
            abort_unless(
                self::canAccessDcsModule($module),
                403,
                'You do not have clearance for this Document Control System module.'
            );

            return;
        }

        abort_unless(self::isFullDcsUser(), 403, 'Full Document Control System access is required.');
    }

    /**
     * Legacy alias — now unified with Admin Console Recycle Bin clearance (Super Admin or can_access_recycle_bin).
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function isDocumentControlHead(): bool
    {
        return self::canAccessAdminRecycleBin();
    }

    /**
     * Permanent delete from Recycle Bin — Super Admin or Admin Recycle Bin access.
     * Soft-delete still available to regular DCS admins; Delete forever needs the secret code in Admin Recycle Bin.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function canPermanentlyDeleteDcsDocuments(): bool
    {
        return self::canAccessAdminRecycleBin();
    }

    /**
     * Admin Console Recycle Bin access (Super Admin or can_access_recycle_bin).
     */
    public static function canAccessAdminRecycleBin(): bool
    {
        $perms = auth()->user()?->permissions;

        return (bool) ($perms && ($perms->is_sadm || ! empty($perms->can_access_recycle_bin)));
    }

    /**
     * Whether DCS soft-delete is allowed (Admin Settings → DCS).
     * Covers Update documents and Settings catalogs (types, courses, etc.).
     * Default off — admins must enable delete explicitly.
     */
    public static function isDocumentDeleteEnabled(): bool
    {
        try {
            $table = self::hasTableCached('sys_system_settings')
                ? 'sys_system_settings'
                : (self::hasTableCached('system_settings') ? 'system_settings' : null);
            if ($table === null) {
                return false;
            }

            return DB::table($table)->where('key', 'dcs_document_delete_enabled')->value('value') === 'true';
        } catch (\Throwable) {
            return false;
        }
    }

    /** Alias — same Admin toggle as isDocumentDeleteEnabled(). */
    public static function isDcsSoftDeleteEnabled(): bool
    {
        return self::isDocumentDeleteEnabled();
    }

    /**
     * Tells whether is draft document — used for access and UI decisions.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function isDraftDocument(?object $docRequest): bool
    {
        return self::supportsDrafts() && ! empty($docRequest?->is_draft);
    }

    /**
     * Tells whether  edit document — used for access and UI decisions.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function canEditDocument(int $requestId, ?object $docRequest = null): bool
    {
        $docRequest ??= self::findDocumentRequest($requestId);
        if (! $docRequest) {
            return false;
        }
        if (! self::userCanAccessRequest($requestId)) {
            return false;
        }

        return self::isFullDcsUser();
    }

    /**
     * Stops the request if a required condition fails (assert can edit document).
     *
     * DEBUG: unexpected 403 / abort → check this guard.
     */
    public static function assertCanEditDocument(int $requestId, ?object $docRequest = null): void
    {
        abort_unless(
            self::canEditDocument($requestId, $docRequest),
            403,
            'You do not have permission to edit this document.'
        );
    }

    /**
     * Tells whether RFIU/Admin may browse all offices’ intake forms.
     *
     * DEBUG: RFIU only sees own office → this should be true for RFIU.
     */
    public static function canBrowseAllOfficeIntake(): bool
    {
        $perms = auth()->user()?->permissions;
        if (! empty($perms?->is_sadm)) {
            return true;
        }

        return self::isFullDcsUser() && self::isRfioOffice();
    }

    // =====================================================================
    // SECTION: ORIGINATORS — attach names, filter, match current user
    // =====================================================================
    
    /**
     * Parses or normalizes values used by normalized originator name.
     */
    public static function normalizedOriginatorName(?string $name = null): string
    {
        $name ??= self::currentUserDisplayName();

        return mb_strtolower(trim((string) $name));
    }

    /**
     * Helper used for visible originator request ids.
     */
    public static function visibleOriginatorRequestIds(): array
    {
        $userId = (int) auth()->id();
        $selfName = self::normalizedOriginatorName();

        $query = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id');
        self::applyNotDeleted($query, 'dr');

        $query->where(function ($q) use ($userId, $selfName) {
            $hasAccount = self::hasColumnCached('dcs_masterlist_registration', 'originator_account_id');
            if ($userId > 0 && $hasAccount) {
                $q->where('ml.originator_account_id', $userId);
            }

            if ($selfName !== '' && $selfName !== '—') {
                $method = ($userId > 0 && $hasAccount) ? 'orWhere' : 'where';
                $q->{$method}(function ($legacy) use ($selfName, $hasAccount) {
                    if ($hasAccount) {
                        $legacy->whereNull('ml.originator_account_id');
                    }
                    self::applyMasterlistOriginatorFilter($legacy, 'ml', $selfName, true, false, true);
                });
            } elseif ($userId < 1) {
                $q->whereRaw('1 = 0');
            }
        });

        return self::intIds($query->pluck('ml.request_id'));
    }

    /**
     * Helper used for masterlist originator name sql.
     */
    public static function masterlistOriginatorNameSql(string $mlAlias = 'ml'): string
    {
        $alias = preg_replace('/[^A-Za-z0-9_]/', '', $mlAlias) ?: 'ml';
        if (self::hasTableCached('dcs_masterlist_originators') && self::hasTableCached('dcs_originators')) {
            return '(SELECT string_agg(og_n.originator_name, \', \' ORDER BY mo_n.sort_order, mo_n.id)'
                .' FROM dcs_masterlist_originators mo_n'
                .' INNER JOIN dcs_originators og_n ON og_n.id = mo_n.originator_id'
                .' WHERE mo_n.masterlist_id = '.$alias.'.id)';
        }
        if (self::hasColumnCached('dcs_masterlist_registration', 'originator_id') && self::hasTableCached('dcs_originators')) {
            $lookup = '(SELECT og_fb.originator_name FROM dcs_originators og_fb WHERE og_fb.id = '.$alias.'.originator_id)';
            if (self::hasColumnCached('dcs_masterlist_registration', 'originator_name')) {
                return 'COALESCE(NULLIF('.$alias.'.originator_name, \'\'), '.$lookup.')';
            }

            return $lookup;
        }
        if (self::hasColumnCached('dcs_masterlist_registration', 'originator_name')) {
            return $alias.'.originator_name';
        }

        return 'NULL';
    }

    /**
     * Helper used for masterlist keywords sql.
     */
    public static function masterlistKeywordsSql(string $mlAlias = 'ml'): string
    {
        $alias = preg_replace('/[^A-Za-z0-9_]/', '', $mlAlias) ?: 'ml';
        if (self::hasTableCached('dcs_masterlist_keywords')) {
            return '(SELECT string_agg(kw_n.keyword, \', \' ORDER BY kw_n.sort_order, kw_n.id)'
                .' FROM dcs_masterlist_keywords kw_n'
                .' WHERE kw_n.masterlist_id = '.$alias.'.id)';
        }
        if (self::hasColumnCached('dcs_masterlist_registration', 'keywords')) {
            return $alias.'.keywords';
        }

        return 'NULL';
    }

    /**
     * Applies a query filter/scope: apply masterlist originator filter.
     *
     * DEBUG: blank/missing originator or Undefined property → check here.
     */
    public static function applyMasterlistOriginatorFilter(
        $query,
        string $mlAlias,
        string $value,
        bool $exact = true,
        bool $or = false,
        bool $caseInsensitive = false
    ): void {
        $alias = preg_replace('/[^A-Za-z0-9_]/', '', $mlAlias) ?: 'ml';
        $method = $or ? 'orWhereExists' : 'whereExists';
        if (self::hasTableCached('dcs_masterlist_originators') && self::hasTableCached('dcs_originators')) {
            $query->{$method}(function ($sub) use ($alias, $value, $exact, $caseInsensitive) {
                $sub->select(DB::raw(1))
                    ->from('dcs_masterlist_originators as mo')
                    ->join('dcs_originators as og', 'og.id', '=', 'mo.originator_id')
                    ->whereColumn('mo.masterlist_id', $alias.'.id');
                self::constrainOriginatorValue($sub, $value, $exact, $caseInsensitive);
            });

            return;
        }
        if (self::hasColumnCached('dcs_masterlist_registration', 'originator_id') && self::hasTableCached('dcs_originators')) {
            $query->{$method}(function ($sub) use ($alias, $value, $exact, $caseInsensitive) {
                $sub->select(DB::raw(1))
                    ->from('dcs_originators as og')
                    ->whereColumn('og.id', $alias.'.originator_id');
                self::constrainOriginatorValue($sub, $value, $exact, $caseInsensitive);
            });

            return;
        }
        if (! self::hasColumnCached('dcs_masterlist_registration', 'originator_name')) {
            return;
        }
        $column = $alias.'.originator_name';
        $cmp = $or ? 'orWhere' : 'where';
        if ($exact && $caseInsensitive) {
            $raw = $or ? 'orWhereRaw' : 'whereRaw';
            $query->{$raw}('LOWER(TRIM(COALESCE('.$column.', \'\'))) = ?', [mb_strtolower(trim($value))]);

            return;
        }
        if ($exact) {
            $query->{$cmp}($column, $value);

            return;
        }
        $query->{$cmp}($column, 'ilike', $value);
    }

    /**
     * Adds originator display names onto masterlist/request rows for the UI.
     *
     * DEBUG: blank originator on Register lists → this + junction tables.
     */
    public static function attachOriginatorNames(iterable $rows): void
    {
        $list = $rows instanceof Collection ? $rows : collect($rows);
        if ($list->isEmpty()) {
            return;
        }

        $byMasterlist = [];
        if (self::hasTableCached('dcs_masterlist_originators') && self::hasTableCached('dcs_originators')) {
            $ids = $list
                ->map(fn ($row) => is_object($row) ? self::masterlistIdOf($row) : 0)
                ->filter(fn (int $id) => $id > 0)
                ->unique()
                ->values();
            if ($ids->isNotEmpty()) {
                $links = DB::table('dcs_masterlist_originators as mo')
                    ->join('dcs_originators as og', 'og.id', '=', 'mo.originator_id')
                    ->whereIn('mo.masterlist_id', $ids->all())
                    ->orderBy('mo.sort_order')
                    ->orderBy('mo.id')
                    ->get(['mo.masterlist_id', 'og.originator_name']);
                foreach ($links as $link) {
                    $byMasterlist[(int) $link->masterlist_id][] = (string) $link->originator_name;
                }
            }
        }

        $legacyIds = [];
        foreach ($list as $row) {
            if (! is_object($row)) {
                continue;
            }
            $masterlistId = self::masterlistIdOf($row);
            if ($masterlistId > 0 && isset($byMasterlist[$masterlistId])) {
                continue;
            }
            $originatorId = (int) ($row->originator_id ?? 0);
            if ($originatorId > 0 && trim((string) ($row->originator_name ?? '')) === '') {
                $legacyIds[] = $originatorId;
            }
        }
        $legacyNames = ($legacyIds !== [] && self::hasTableCached('dcs_originators'))
            ? DB::table('dcs_originators')->whereIn('id', array_values(array_unique($legacyIds)))->pluck('originator_name', 'id')
            : collect();

        foreach ($list as $row) {
            if (! is_object($row)) {
                continue;
            }
            $masterlistId = self::masterlistIdOf($row);
            if ($masterlistId > 0 && isset($byMasterlist[$masterlistId])) {
                $row->originator_name = implode(', ', $byMasterlist[$masterlistId]);

                continue;
            }
            $stored = trim((string) ($row->originator_name ?? ''));
            if ($stored !== '') {
                continue;
            }
            $originatorId = (int) ($row->originator_id ?? 0);
            $row->originator_name = $originatorId > 0 ? ($legacyNames[$originatorId] ?? null) : null;
        }
    }

    /**
     * Fills extra fields onto rows for the UI (attach masterlist keywords).
     *
     * DEBUG: blank/missing fields on list/show → check this hydrator.
     */
    public static function attachMasterlistKeywords(iterable $rows): void
    {
        $list = $rows instanceof Collection ? $rows : collect($rows);
        if ($list->isEmpty() || ! self::hasTableCached('dcs_masterlist_keywords')) {
            return;
        }

        $ids = $list
            ->map(fn ($row) => is_object($row) ? self::masterlistIdOf($row) : 0)
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values();
        if ($ids->isEmpty()) {
            return;
        }

        $byMasterlist = [];
        $links = DB::table('dcs_masterlist_keywords')
            ->whereIn('masterlist_id', $ids->all())
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['masterlist_id', 'keyword']);
        foreach ($links as $link) {
            $byMasterlist[(int) $link->masterlist_id][] = (string) $link->keyword;
        }
        foreach ($list as $row) {
            if (! is_object($row)) {
                continue;
            }
            $masterlistId = self::masterlistIdOf($row);
            if ($masterlistId > 0 && isset($byMasterlist[$masterlistId])) {
                $row->keywords = implode(', ', $byMasterlist[$masterlistId]);
            }
        }
    }

    /**
     * Helper used for masterlist id of.
     */
    private static function masterlistIdOf(object $row): int
    {
        if (property_exists($row, 'masterlist_id') && (int) $row->masterlist_id > 0) {
            return (int) $row->masterlist_id;
        }

        return (int) ($row->id ?? 0);
    }

    /**
     * Helper used for constrain originator value.
     */
    private static function constrainOriginatorValue($query, string $value, bool $exact, bool $caseInsensitive): void
    {
        if ($exact && $caseInsensitive) {
            $query->whereRaw('LOWER(TRIM(COALESCE(og.originator_name, \'\'))) = ?', [mb_strtolower(trim($value))]);

            return;
        }
        if ($exact) {
            $query->where('og.originator_name', $value);

            return;
        }
        $query->where('og.originator_name', 'ilike', $value);
    }

    /**
     * OR-match masterlist keywords for an already-joined ml alias.
     * Call inside a document search where(function...) group so keywords work
     * the same way as Dashboard search across Update / Database / Stamp / etc.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     */
    public static function applyMasterlistKeywordSearch($query, string $search, string $mlAlias = 'ml'): void
    {
        $alias = preg_replace('/[^A-Za-z0-9_]/', '', $mlAlias) ?: 'ml';
        $search = trim($search);
        if ($search === '') {
            return;
        }

        $hasColumn = self::hasColumnCached('dcs_masterlist_registration', 'keywords');
        $hasTable = self::hasTableCached('dcs_masterlist_keywords');
        if (! $hasColumn && ! $hasTable) {
            return;
        }

        $tokens = self::searchTokens($search);
        $phrase = '%'.$search.'%';

        $query->orWhere(function ($outer) use ($alias, $phrase, $tokens, $hasColumn, $hasTable) {
            if ($hasColumn) {
                $outer->where($alias.'.keywords', 'ilike', $phrase);
                if (count($tokens) > 1) {
                    $outer->orWhere(function ($all) use ($alias, $tokens) {
                        foreach ($tokens as $token) {
                            $all->where($alias.'.keywords', 'ilike', '%'.$token.'%');
                        }
                    });
                }
            }

            if ($hasTable) {
                $outer->orWhereExists(function ($sub) use ($alias, $phrase) {
                    $sub->select(DB::raw(1))
                        ->from('dcs_masterlist_keywords as kw')
                        ->whereColumn('kw.masterlist_id', $alias.'.id')
                        ->where('kw.keyword', 'ilike', $phrase);
                });
                if (count($tokens) > 1) {
                    $outer->orWhere(function ($all) use ($alias, $tokens) {
                        foreach ($tokens as $token) {
                            $all->whereExists(function ($sub) use ($alias, $token) {
                                $sub->select(DB::raw(1))
                                    ->from('dcs_masterlist_keywords as kw')
                                    ->whereColumn('kw.masterlist_id', $alias.'.id')
                                    ->where('kw.keyword', 'ilike', '%'.$token.'%');
                            });
                        }
                    });
                }
            }
        });
    }

    /**
     * Parses or normalizes values used by resolve originator account id for name.
     */
    public static function resolveOriginatorAccountIdForName(?string $originatorName): ?int
    {
        if (self::originatorMatchesCurrentUser($originatorName)) {
            $userId = (int) auth()->id();

            return $userId > 0 ? $userId : null;
        }

        return null;
    }

    /**
     * Helper used for originator matches current user.
     */
    public static function originatorMatchesCurrentUser(?string $originatorName, ?int $originatorAccountId = null): bool
    {
        $userId = (int) auth()->id();
        if ($userId > 0 && $originatorAccountId && (int) $originatorAccountId === $userId) {
            return true;
        }

        $a = self::normalizedOriginatorName($originatorName);
        $b = self::normalizedOriginatorName();

        return $a !== '' && $b !== '' && $b !== '—' && $a === $b;
    }

    /**
     * Stops the request if a required condition fails (assert can access scan path).
     *
     * DEBUG: missing/wrong scan path → check upload/naming here.
     */
    public static function assertCanAccessScanPath(string $path): void
    {
        self::assertFullDcsUser();

        $normalized = DocumentStorageService::normalizeDcsScanPath($path);
        abort_unless($normalized, 404);

        $requestId = DocumentStorageService::resolveRequestIdForScanPath($normalized);
        if ($requestId !== null) {
            self::assertCanAccessRequest($requestId);

            return;
        }

        abort_unless(
            self::userCanAccessGeneratedReportPath($normalized),
            404,
            'Document file not found.'
        );
    }

    /**
     * Helper used for user can access generated report path.
     */
    private static function userCanAccessGeneratedReportPath(string $path): bool
    {
        if (! self::hasTableCached('dcs_generated_reports')) {
            return false;
        }

        $report = DB::table('dcs_generated_reports')->where('file_path', $path)->first();
        if (!$report) {
            return false;
        }

        if (self::canViewAllDocuments()) {
            return true;
        }

        $userOffice = self::currentOfficeCode();
        $reportOffice = strtoupper(trim((string) ($report->office_code ?: \App\Services\DocumentStorageService::resolveOfficeFromPath($path))));
        if ($userOffice && $reportOffice && $userOffice === $reportOffice) {
            return true;
        }

        return (int) ($report->generated_by ?? 0) === (int) auth()->id();
    }

    /**
     * Helper used for map search result for audience.
     */
    private static function mapSearchResultForAudience(array $row): array
    {
        if (! self::isLimitedDcsUser()) {
            return $row;
        }

        unset($row['scanned_copy_path'], $row['scanned_copy_url'], $row['keywords']);
        $row['edit_url'] = null;
        $row['stamp_url'] = null;
        $row['inventory_url'] = null;
        $row['checklists'] = [
            'drf' => false,
            'dcn' => false,
            'masterlist' => true,
            'approval' => false,
            'distribution' => false,
            'retrieval' => false,
            'file' => false,
        ];

        return $row;
    }

    /**
     * Helper used for map revision result for audience.
     */
    private static function mapRevisionResultForAudience(array $row): array
    {
        if (! self::isLimitedDcsUser()) {
            return $row;
        }

        unset($row['scanned_copy_path'], $row['scanned_copy_url']);

        return $row;
    }

    /**
     * Helper used for current user display name.
     */
    public static function currentUserDisplayName(): string
    {
        $d = auth()->user()?->details;
        if (!$d) {
            return auth()->user()?->username ?? 'User';
        }
        $parts = array_filter([
            trim((string) ($d->first_name ?? '')),
            trim((string) ($d->middle_name ?? '')),
            trim((string) ($d->last_name ?? '')),
        ]);

        return $parts !== [] ? implode(' ', $parts) : (auth()->user()?->username ?? 'User');
    }

    /**
     * Helper used for current office name.
     */
    public static function currentOfficeName(): string
    {
        return trim((string) (auth()->user()?->details?->office?->office_name ?? '')) ?: '—';
    }

    /**
     * Helper used for current office id.
     */
    public static function currentOfficeId(): ?int
    {
        $id = auth()->user()?->details?->office_id ?? auth()->user()?->details?->office?->id ?? null;

        return $id ? (int) $id : null;
    }

    /**
     * Limits document queries to the current office unless the user sees campus-wide.
     *
     * DEBUG: office sees campus docs (or empty) → this scope.
     */
    // =====================================================================
    // SECTION: OFFICE SCOPE & REQUEST VISIBILITY — who sees which request ids
    // =====================================================================
    
    public static function applyOfficeScope($query, string $drAlias = 'dr')
    {
        if (self::canViewAllDocuments()) {
            return $query;
        }

        $officeId = self::currentOfficeId();
        if (!$officeId) {
            $query->whereRaw('1 = 0');

            return $query;
        }

        $query->where(function ($q) use ($drAlias, $officeId) {
            $q->whereExists(function ($sub) use ($drAlias, $officeId) {
                $sub->select(DB::raw(1))
                    ->from('dcs_masterlist_registration as ml_os')
                    ->join('dcs_masterlist_source_offices as so_os', 'so_os.masterlist_id', '=', 'ml_os.id')
                    ->whereColumn('ml_os.request_id', $drAlias . '.id')
                    ->where('so_os.office_id', $officeId);
            })->orWhereExists(function ($sub) use ($drAlias, $officeId) {
                $sub->select(DB::raw(1))
                    ->from('dcs_document_request_form as drf_os')
                    ->join('dcs_drf_offices as drfo_os', 'drfo_os.document_request_form_id', '=', 'drf_os.id')
                    ->whereColumn('drf_os.request_id', $drAlias . '.id')
                    ->where('drfo_os.office_id', $officeId);
            })->orWhereExists(function ($sub) use ($drAlias, $officeId) {
                $sub->select(DB::raw(1))
                    ->from('dcs_document_distribution as dist_os')
                    ->join('dcs_distribution_offices as disto_os', 'disto_os.distribution_id', '=', 'dist_os.id')
                    ->whereColumn('dist_os.request_id', $drAlias . '.id')
                    ->where('disto_os.office_id', $officeId);
            })->orWhereExists(function ($sub) use ($drAlias, $officeId) {
                $sub->select(DB::raw(1))
                    ->from('dcs_document_retrieval as ret_os')
                    ->join('dcs_retrieval_offices as reto_os', 'reto_os.retrieval_id', '=', 'ret_os.id')
                    ->whereColumn('ret_os.request_id', $drAlias . '.id')
                    ->where('reto_os.office_id', $officeId);
            })->orWhereExists(function ($sub) use ($drAlias, $officeId) {
                $sub->select(DB::raw(1))
                    ->from((self::hasTableCached('sys_account_details') ? 'sys_account_details' : 'account_details') . ' as ad_os')
                    ->whereColumn('ad_os.account_id', $drAlias . '.created_by')
                    ->where('ad_os.office_id', $officeId);
            });
        });

        return $query;
    }

    /**
     * Office intake DRF/DCN are pre-registration forms only — never part of RFIU inventory.
     * Once RFIU has registered them (rfio_registered_at set), they must NOT hide the
     * controlled dcs_document_requests row from Update / Database.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     */
    public static function isOfficeIntakeRequestId(int $requestId): bool
    {
        if ($requestId < 1) {
            return false;
        }

        if (self::hasColumnCached('dcs_document_request_form', 'is_office_intake')) {
            $drfQ = DB::table('dcs_document_request_form')
                ->where('request_id', $requestId)
                ->where('is_office_intake', true);
            if (self::hasColumnCached('dcs_document_request_form', 'rfio_registered_at')) {
                $drfQ->whereNull('rfio_registered_at');
            }
            if ($drfQ->exists()) {
                return true;
            }
        }

        if (self::hasColumnCached('dcs_document_change_notice', 'is_office_intake')) {
            $dcnQ = DB::table('dcs_document_change_notice')
                ->where('request_id', $requestId)
                ->where('is_office_intake', true);
            if (self::hasColumnCached('dcs_document_change_notice', 'rfio_registered_at')) {
                $dcnQ->whereNull('rfio_registered_at');
            }
            if ($dcnQ->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Applies a query filter/scope: apply exclude office intake requests.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     */
    public static function applyExcludeOfficeIntakeRequests($query, string $drAlias = 'dr'): void
    {
        $hasDrfIntake = self::hasColumnCached('dcs_document_request_form', 'is_office_intake');
        $hasDcnIntake = self::hasColumnCached('dcs_document_change_notice', 'is_office_intake');
        if (! $hasDrfIntake && ! $hasDcnIntake) {
            return;
        }

        $hasDrfReg = $hasDrfIntake && self::hasColumnCached('dcs_document_request_form', 'rfio_registered_at');
        $hasDcnReg = $hasDcnIntake && self::hasColumnCached('dcs_document_change_notice', 'rfio_registered_at');

        $query->where(function ($q) use ($drAlias, $hasDrfIntake, $hasDcnIntake, $hasDrfReg, $hasDcnReg) {
            if ($hasDrfIntake) {
                $q->whereNotExists(function ($sub) use ($drAlias, $hasDrfReg) {
                    $sub->select(DB::raw(1))
                        ->from('dcs_document_request_form as oi_drf')
                        ->whereColumn('oi_drf.request_id', $drAlias . '.id')
                        ->where('oi_drf.is_office_intake', true);
                    if ($hasDrfReg) {
                        $sub->whereNull('oi_drf.rfio_registered_at');
                    }
                });
            }
            if ($hasDcnIntake) {
                $q->whereNotExists(function ($sub) use ($drAlias, $hasDcnReg) {
                    $sub->select(DB::raw(1))
                        ->from('dcs_document_change_notice as oi_dcn')
                        ->whereColumn('oi_dcn.request_id', $drAlias . '.id')
                        ->where('oi_dcn.is_office_intake', true);
                    if ($hasDcnReg) {
                        $sub->whereNull('oi_dcn.rfio_registered_at');
                    }
                });
            }
        });
    }

    /**
     * Applies a query filter/scope: apply exclude office intake drf.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     */
    public static function applyExcludeOfficeIntakeDrf($query, string $drfAlias = 'drf'): void
    {
        if (! self::hasColumnCached('dcs_document_request_form', 'is_office_intake')) {
            return;
        }

        $query->where(function ($q) use ($drfAlias) {
            $q->whereNull($drfAlias . '.is_office_intake')
                ->orWhere($drfAlias . '.is_office_intake', false);
        });
    }

    /**
     * Applies a query filter/scope: apply exclude office intake dcn.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     */
    public static function applyExcludeOfficeIntakeDcn($query, string $dcnAlias = 'dcn'): void
    {
        if (! self::hasColumnCached('dcs_document_change_notice', 'is_office_intake')) {
            return;
        }

        $query->where(function ($q) use ($dcnAlias) {
            $q->whereNull($dcnAlias . '.is_office_intake')
                ->orWhere($dcnAlias . '.is_office_intake', false);
        });
    }

    /**
     * Applies a query filter/scope: apply registered document scope.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     */
    public static function applyRegisteredDocumentScope($query, string $drAlias = 'dr'): void
    {
        self::applyOfficeScope($query, $drAlias);
        self::applyExcludeOfficeIntakeRequests($query, $drAlias);
        self::applyExcludeDrafts($query, $drAlias);
    }

    /**
     * Helper used for consolidated drf years.
     */
    public static function consolidatedDrfYears(): array
    {
        if (! self::hasTableCached('dcs_document_request_form') || ! self::hasTableCached('dcs_document_requests')) {
            return [];
        }

        $query = DB::table('dcs_document_request_form as drf')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'drf.request_id')
            ->whereNotNull('drf.drf_date');
        self::applyExcludeOfficeIntakeDrf($query, 'drf');
        self::applyNotDeleted($query, 'dr');
        self::applyRegisteredDocumentScope($query, 'dr');

        return self::distinctYears($query, 'drf.drf_date');
    }

    /**
     * Helper used for consolidated dcn years.
     */
    public static function consolidatedDcnYears(): array
    {
        if (! self::hasTableCached('dcs_document_change_notice') || ! self::hasTableCached('dcs_document_requests')) {
            return [];
        }

        $query = DB::table('dcs_document_change_notice as dcn')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'dcn.request_id')
            ->whereNotNull('dcn.dcn_date');
        self::applyExcludeOfficeIntakeDcn($query, 'dcn');
        self::applyNotDeleted($query, 'dr');
        self::applyRegisteredDocumentScope($query, 'dr');

        return self::distinctYears($query, 'dcn.dcn_date');
    }

    /**
     * Calendar years available for a monitoring tab (form date / registration date).
     * @return list<string>
     */
    public static function monitoringReportYears(string $sub): array
    {
        if ($sub === 'drf') {
            return self::consolidatedDrfYears();
        }
        if ($sub === 'dcn') {
            return self::consolidatedDcnYears();
        }

        $docTypeName = match ($sub) {
            'internal_docs' => 'Internal',
            'external_docs' => 'External',
            'internal_forms' => 'Internal Forms',
            'forms' => 'Forms',
            'logbooks' => 'Logbooks',
            default => null,
        };
        if ($docTypeName === null || ! self::hasTableCached('dcs_document_request_form') || ! self::hasTableCached('dcs_document_requests')) {
            return [];
        }

        $query = DB::table('dcs_document_request_form as drf')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'drf.request_id')
            ->whereNotNull('drf.drf_date')
            ->whereExists(function ($q) use ($docTypeName) {
                $q->select(DB::raw(1))->from('dcs_doc_types as dt')
                    ->whereColumn('dt.id', 'dr.doc_type_id')
                    ->where('dt.doc_type_name', $docTypeName);
            });
        self::applyExcludeOfficeIntakeDrf($query, 'drf');
        self::applyNotDeleted($query, 'dr');
        self::applyRegisteredDocumentScope($query, 'dr');

        return self::distinctYears($query, 'drf.drf_date');
    }

    /**
     * Helper used for distinct years.
     */
    private static function distinctYears($query, string $column): array
    {
        if (! preg_match('/^[a-z0-9_]+\.[a-z0-9_]+$/i', $column)) {
            return [];
        }

        return $query
            ->selectRaw("DISTINCT to_char({$column}::date, 'YYYY') as yr")
            ->whereNotNull($column)
            ->orderBy('yr')
            ->pluck('yr')
            ->map(fn ($year) => (string) $year)
            ->filter(fn ($year) => $year !== '')
            ->values()
            ->all();
    }

    /**
     * Helper used for years from dates.
     */
    private static function yearsFromDates($dates): array
    {
        return $dates
            ->map(function ($date) {
                try {
                    return \Carbon\Carbon::parse($date)->format('Y');
                } catch (\Throwable) {
                    return null;
                }
            })
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Helper used for supports drafts.
     */
    public static function supportsDrafts(): bool
    {
        return self::hasColumnCached('dcs_document_requests', 'is_draft');
    }

    /**
     * Applies a query filter/scope: apply exclude drafts.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     */
    public static function applyExcludeDrafts($query, string $drAlias = 'dr'): void
    {
        if (! self::supportsDrafts()) {
            return;
        }
        $query->where(function ($q) use ($drAlias) {
            $q->whereNull($drAlias . '.is_draft')
                ->orWhere($drAlias . '.is_draft', false);
        });
    }

    /**
     * Helper used for draft request ids.
     */
    public static function draftRequestIds(): array
    {
        if (! self::supportsDrafts()) {
            return [];
        }
        $q = DB::table('dcs_document_requests as dr')->where('dr.is_draft', true);
        self::applyNotDeleted($q, 'dr');
        self::applyOfficeScope($q, 'dr');
        self::applyExcludeOfficeIntakeRequests($q, 'dr');

        return self::intIds($q->pluck('dr.id'));
    }

    /**
     * Newest open draft for this document number, type, subtype, and syllabi context.
     * Syllabi drafts that differ by college, program, course type, semester, or school year stay separate.
     * @param  array{college_id?: int, program_id?: int, semester_id?: int, school_year_id?: int, course_type?: string}|null  $syllabiContext
     */
    public static function findExistingDraftRequestId(
        string $docNo,
        int $docTypeId,
        ?int $subTypeId = null,
        int $excludeRequestId = 0,
        ?array $syllabiContext = null
    ): ?int {
        if (! self::supportsDrafts()) {
            return null;
        }

        $docNo = trim($docNo);
        if ($docNo === '' || $docTypeId < 1) {
            return null;
        }

        $query = DB::table('dcs_document_requests as dr')
            ->join('dcs_masterlist_registration as ml', 'ml.request_id', '=', 'dr.id')
            ->where('dr.is_draft', true)
            ->where('dr.doc_type_id', $docTypeId)
            ->where('ml.doc_no', $docNo);
        self::applyNotDeleted($query, 'dr');
        self::applyOfficeScope($query, 'dr');
        self::applyExcludeOfficeIntakeRequests($query, 'dr');

        if ($subTypeId) {
            $query->where('dr.sub_type_id', $subTypeId);
        } else {
            $query->whereNull('dr.sub_type_id');
        }

        if ($syllabiContext !== null) {
            $collegeId = (int) ($syllabiContext['college_id'] ?? 0);
            $programId = (int) ($syllabiContext['program_id'] ?? 0);
            $semesterId = (int) ($syllabiContext['semester_id'] ?? 0);
            $schoolYearId = (int) ($syllabiContext['school_year_id'] ?? 0);
            $courseType = trim((string) ($syllabiContext['course_type'] ?? ''));
            if ($collegeId > 0) {
                $query->whereExists(function ($q) use ($collegeId, $semesterId, $schoolYearId, $courseType) {
                    $q->select(DB::raw(1))
                        ->from('dcs_syllabi as s')
                        ->leftJoin('dcs_program_courses as pc', 'pc.id', '=', 's.course_id')
                        ->whereColumn('s.request_id', 'dr.id')
                        ->where('s.college_id', $collegeId);
                    if ($semesterId > 0) {
                        $q->where('s.semester_id', $semesterId);
                    }
                    if ($schoolYearId > 0) {
                        $q->where('s.school_year_id', $schoolYearId);
                    }
                    if ($courseType !== '' && self::hasColumnCached('dcs_program_courses', 'course_type')) {
                        $q->where('pc.course_type', $courseType);
                    }
                });
            } else {
                $query->whereNotExists(function ($q) {
                    $q->select(DB::raw(1))
                        ->from('dcs_syllabi as s')
                        ->whereColumn('s.request_id', 'dr.id');
                });
            }
        }

        if ($excludeRequestId > 0) {
            $query->where('dr.id', '!=', $excludeRequestId);
        }

        $id = $query->orderByDesc('dr.updated_at')->orderByDesc('dr.id')->value('dr.id');

        return $id ? (int) $id : null;
    }

    /**
     * Helper used for user can access request.
     */
    public static function userCanAccessRequest(int $requestId): bool
    {
        if (self::isOfficeIntakeRequestId($requestId)) {
            return false;
        }

        if (self::canViewAllDocuments()) {
            return true;
        }

        $q = DB::table('dcs_document_requests as dr')->where('dr.id', $requestId);
        self::applyOfficeScope($q, 'dr');

        return $q->exists();
    }

    /**
     * Stops the request if a required condition fails (assert can access request).
     *
     * DEBUG: unexpected 403 / abort → check this guard.
     */
    public static function assertCanAccessRequest(int $requestId): void
    {
        abort_unless(self::userCanAccessRequest($requestId), 403, 'You do not have access to this document.');
    }

    /**
     * Helper used for bump document list cache.
     */
    public static function bumpDocumentListCache(): void
    {
        try {
            $version = (int) \Illuminate\Support\Facades\Cache::get('dcs.document-lists.version', 1);
            \Illuminate\Support\Facades\Cache::forever('dcs.document-lists.version', $version + 1);
        } catch (\Throwable) {
            // A missed bump only keeps the previous list until its short TTL ends.
        }
    }

    /**
     * Helper used for document list cache version.
     */
    public static function documentListCacheVersion(): int
    {
        try {
            return (int) \Illuminate\Support\Facades\Cache::get('dcs.document-lists.version', 1);
        } catch (\Throwable) {
            return 1;
        }
    }

    /**
     * Helper used for visible request ids.
     */
    public static function visibleRequestIds(): array
    {
        $mlIds = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id');
        self::applyNotDeleted($mlIds, 'dr');
        self::applyRegisteredDocumentScope($mlIds, 'dr');
        $mlIds = $mlIds->pluck('ml.request_id');

        $noMlIds = DB::table('dcs_document_requests as dr')
            ->leftJoin('dcs_masterlist_registration as ml', 'ml.request_id', '=', 'dr.id')
            ->whereNull('ml.id');
        self::applyNotDeleted($noMlIds, 'dr');
        self::applyRegisteredDocumentScope($noMlIds, 'dr');
        $noMlIds = $noMlIds->pluck('dr.id');

        return self::intIds($mlIds->merge($noMlIds));
    }

    /**
     * Helper used for latest editable request ids.
     */
    public static function latestEditableRequestIds(): array
    {
        $latestIds = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id');
        self::applyLatestRevisionStatus($latestIds, 'ml');
        self::applyNotDeleted($latestIds, 'dr');
        self::applyRegisteredDocumentScope($latestIds, 'dr');
        $latestIds = $latestIds->pluck('ml.request_id');

        $noMlIds = DB::table('dcs_document_requests as dr')
            ->leftJoin('dcs_masterlist_registration as ml', 'ml.request_id', '=', 'dr.id')
            ->where(function ($q) {
                $q->whereNull('ml.id')
                    ->orWhereNull('ml.doc_no')
                    ->orWhere('ml.doc_no', '');
            });
        self::applyNotDeleted($noMlIds, 'dr');
        self::applyRegisteredDocumentScope($noMlIds, 'dr');
        $noMlIds = $noMlIds->pluck('dr.id');

        return self::intIds($latestIds->merge($noMlIds));
    }

    /**
     * Helper used for document search params.
     */
    public static function documentSearchParams(object $row): array
    {
        $docNo = trim((string) ($row->doc_no ?? ''));
        $title = trim((string) ($row->doc_title ?? ''));
        $requestId = (int) ($row->request_id ?? 0);
        $search = $docNo !== '' ? $docNo : ($title !== '' ? $title : (string) $requestId);
        $params = ['search' => $search];
        if ($docNo === '' && $requestId > 0) {
            $params['request_id'] = $requestId;
        }

        return $params;
    }

    /**
     * Helper used for doc family group key.
     */
    private static function docFamilyGroupKey(string $docNo, int $docTypeId, int $subTypeId): string
    {
        return strtolower(trim($docNo)) . '||' . $docTypeId . '||' . $subTypeId;
    }

    /**
     * Score tip rows for lineage merge (higher revise_no wins; request_id breaks ties).
     * @return array<string, array{doc_no: string, doc_type_id: int, sub_type_id: int, rev_no: int, request_id: int, revised_from: string, score: int}>
     */
    private static function lineageGroupTipsFromParents(array $parentsByKey): array
    {
        $tips = [];
        foreach ($parentsByKey as $key => $p) {
            if (($p['doc_no'] ?? 'N/A') === 'N/A') {
                continue;
            }
            $rev = (int) ($p['rev_no'] ?? 0);
            $rid = (int) ($p['request_id'] ?? 0);
            $tips[$key] = [
                'doc_no' => (string) $p['doc_no'],
                'doc_type_id' => (int) ($p['doc_type_id'] ?? 0),
                'sub_type_id' => (int) ($p['sub_type_id'] ?? 0),
                'rev_no' => $rev,
                'request_id' => $rid,
                'revised_from' => trim((string) ($p['revised_from_doc_no'] ?? '')),
                'score' => ($rev * 1_000_000_000) + $rid,
                'is_active' => !empty($p['is_active']),
            ];
        }

        return $tips;
    }

    /**
     * Builds or formats data for build lineage merge edges.
     * @param array<string, array{doc_no: string, doc_type_id: int, sub_type_id: int, rev_no: int, request_id: int, revised_from: string, score: int}> $groupTips
     * @param list<int> $visibleIds
     * @return array<string, array<string, true>> winnerKey => absorbed group keys
     */
    // =====================================================================
    // SECTION: REVISION LINEAGE — merge edges for Update list family groups
    // =====================================================================
    
    public static function buildLineageMergeEdges(array $groupTips, array $visibleIds = []): array
    {
        if ($groupTips === []) {
            return [];
        }

        $needsLineage = false;
        foreach ($groupTips as $meta) {
            $from = trim((string) ($meta['revised_from'] ?? ''));
            if ((int) ($meta['rev_no'] ?? 0) > 0 || ($from !== '' && strcasecmp($from, (string) ($meta['doc_no'] ?? '')) !== 0)) {
                $needsLineage = true;
                break;
            }
        }
        if (! $needsLineage) {
            return [];
        }

        $pickWinner = static function (array $candidates) use ($groupTips): ?string {
            $active = [];
            foreach ($candidates as $key => $score) {
                if (!empty($groupTips[$key]['is_active'])) {
                    $active[$key] = $score;
                }
            }
            if ($active === []) {
                return null;
            }
            arsort($active);

            return (string) array_key_first($active);
        };

        $fromKeys = [];
        foreach ($groupTips as $key => $meta) {
            $fromKeys[$key] = $meta['doc_no'];
            $fromNo = $meta['revised_from'];
            if ($fromNo === '' || strcasecmp($fromNo, $meta['doc_no']) === 0) {
                continue;
            }
            $fromKey = self::docFamilyGroupKey(
                $fromNo,
                (int) $meta['doc_type_id'],
                (int) $meta['sub_type_id']
            );
            $fromKeys[$fromKey] = $fromNo;
        }

        $edges = [];
        foreach ($fromKeys as $fromKey => $fromDocNo) {
            if (!isset($groupTips[$fromKey])) {
                continue;
            }

            $candidates = [];
            if (isset($groupTips[$fromKey])) {
                $candidates[$fromKey] = (int) $groupTips[$fromKey]['score'];
            }
            foreach ($groupTips as $key => $meta) {
                if (strcasecmp($meta['revised_from'], $fromDocNo) === 0) {
                    $candidates[$key] = max($candidates[$key] ?? 0, (int) $meta['score']);
                }
            }

            if (count($candidates) < 2) {
                continue;
            }

            $winner = $pickWinner($candidates);
            if ($winner === null) {
                continue;
            }

            if ($winner !== $fromKey) {
                $edges[$winner][$fromKey] = true;
            }

            foreach ($groupTips as $key => $meta) {
                if ($key === $winner || empty($meta['is_active'])) {
                    continue;
                }
                if (strcasecmp($meta['revised_from'], $fromDocNo) === 0
                    && strcasecmp($meta['doc_no'], $fromDocNo) !== 0) {
                    $edges[$winner][$key] = true;
                }
            }
        }

        // Same lineage root (shared revised_from): keep one family when renumber left stale links.
        $byRoot = [];
        foreach ($groupTips as $key => $meta) {
            if (empty($meta['is_active'])) {
                continue;
            }
            $from = $meta['revised_from'];
            if ($from === '' || strcasecmp($from, $meta['doc_no']) === 0) {
                continue;
            }
            $bucket = (int) $meta['doc_type_id'] . '||' . (int) $meta['sub_type_id'] . '||' . strtolower($from);
            $byRoot[$bucket][$key] = (int) $meta['score'];
        }

        foreach ($byRoot as $members) {
            if (count($members) < 2) {
                continue;
            }
            $winner = $pickWinner($members);
            if ($winner === null) {
                continue;
            }
            foreach (array_keys($members) as $key) {
                if ($key !== $winner && !empty($groupTips[$key]['is_active'])) {
                    $edges[$winner][$key] = true;
                }
            }
        }

        if ($visibleIds !== []) {
            $linked = [];
            foreach ($groupTips as $key => $meta) {
                $from = trim((string) ($meta['revised_from'] ?? ''));
                $rev = (int) ($meta['rev_no'] ?? 0);
                if ($rev > 0 || ($from !== '' && strcasecmp($from, (string) ($meta['doc_no'] ?? '')) !== 0)) {
                    $linked[$key] = $meta;
                }
            }
            if ($linked !== []) {
                self::applyDcnLineageMergeEdges($linked, $edges);
                self::applyRevisionFamilyMergeEdges($linked, $edges, $visibleIds);
            }
        }

        return $edges;
    }

    /**
     * Fold lower-rev groups referenced in the winner's DCN "Documents for Revision" rows.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     * @param array<string, array{doc_no: string, doc_type_id: int, sub_type_id: int, rev_no: int, request_id: int, revised_from: string, score: int, is_active?: bool}> $groupTips
     * @param array<string, array<string, true>> $edges
     */
    private static function applyDcnLineageMergeEdges(array $groupTips, array &$edges): void
    {
        foreach ($groupTips as $winnerKey => $winner) {
            if (empty($winner['is_active'])) {
                continue;
            }

            $winnerRev = (int) ($winner['rev_no'] ?? 0);
            $requestId = (int) ($winner['request_id'] ?? 0);
            if ($requestId < 1) {
                continue;
            }

            $typeId = (int) ($winner['doc_type_id'] ?? 0);
            $subId = (int) ($winner['sub_type_id'] ?? 0);

            foreach (self::dcnReferencedDocNosForRequest($requestId) as $refDocNo) {
                $refKey = self::docFamilyGroupKey($refDocNo, $typeId, $subId);
                if ($refKey === $winnerKey || !isset($groupTips[$refKey])) {
                    continue;
                }

                $refMeta = $groupTips[$refKey];
                if (empty($refMeta['is_active'])) {
                    continue;
                }
                if ((int) ($refMeta['rev_no'] ?? 0) >= $winnerRev) {
                    continue;
                }

                $edges[$winnerKey][$refKey] = true;
            }
        }
    }

    /**
     * Fold every lower-rev doc-no group in the same revision family under the family tip.
     *
     * DEBUG: wrong rows visible → check this scope/filter.
     * @param array<string, array{doc_no: string, doc_type_id: int, sub_type_id: int, rev_no: int, request_id: int, revised_from: string, score: int}> $groupTips
     * @param array<string, array<string, true>> $edges
     * @param list<int> $visibleIds
     */
    private static function applyRevisionFamilyMergeEdges(array $groupTips, array &$edges, array $visibleIds): void
    {
        foreach ($groupTips as $winnerKey => $winner) {
            if (empty($winner['is_active'])) {
                continue;
            }
            $typeId = (int) ($winner['doc_type_id'] ?? 0);
            $subId = (int) ($winner['sub_type_id'] ?? 0) ?: null;

            $familyNos = self::revisionFamilyDocNos(
                (string) $winner['doc_no'],
                $typeId,
                $subId,
                $visibleIds
            );
            if ($familyNos === []) {
                continue;
            }

            if (!self::isRevisionFamilyTip($winnerKey, $winner, $groupTips, $familyNos, $typeId, $subId, $visibleIds)) {
                continue;
            }

            $familyLookup = [];
            foreach ($familyNos as $no) {
                $familyLookup[strtolower($no)] = true;
            }

            $winnerRev = (int) ($winner['rev_no'] ?? 0);
            foreach ($groupTips as $key => $meta) {
                if ($key === $winnerKey || empty($meta['is_active'])) {
                    continue;
                }
                if ((int) ($meta['doc_type_id'] ?? 0) !== $typeId) {
                    continue;
                }
                if (((int) ($meta['sub_type_id'] ?? 0) ?: null) !== ($subId ?: null)) {
                    continue;
                }
                if ((int) ($meta['rev_no'] ?? 0) >= $winnerRev) {
                    continue;
                }
                if (!isset($familyLookup[strtolower((string) ($meta['doc_no'] ?? ''))])) {
                    continue;
                }
                $edges[$winnerKey][$key] = true;
            }
        }
    }

    /**
     * Tells whether is revision family tip — used for access and UI decisions.
     *
     * DEBUG: unexpected allow/deny → check this predicate.
     * @param array<string, array{doc_no: string, doc_type_id: int, sub_type_id: int, rev_no: int, request_id: int, revised_from: string, score: int}> $groupTips
     * @param list<string> $familyNos
     */
    private static function isRevisionFamilyTip(
        string $winnerKey,
        array $winner,
        array $groupTips,
        array $familyNos,
        int $docTypeId,
        ?int $subTypeId,
        array $visibleIds
    ): bool {
        $winnerRev = (int) ($winner['rev_no'] ?? 0);
        $familyLookup = [];
        foreach ($familyNos as $no) {
            $familyLookup[strtolower($no)] = true;
        }

        foreach ($groupTips as $key => $meta) {
            if ($key === $winnerKey || empty($meta['is_active'])) {
                continue;
            }
            if ((int) ($meta['doc_type_id'] ?? 0) !== $docTypeId) {
                continue;
            }
            if (((int) ($meta['sub_type_id'] ?? 0) ?: null) !== ($subTypeId ?: null)) {
                continue;
            }

            $otherRev = (int) ($meta['rev_no'] ?? 0);
            $otherNo = (string) ($meta['doc_no'] ?? '');
            $otherInFamily = isset($familyLookup[strtolower($otherNo)]);

            if (!$otherInFamily) {
                $otherFamily = self::revisionFamilyDocNos($otherNo, $docTypeId, $subTypeId, $visibleIds);
                $otherInFamily = in_array(strtolower((string) ($winner['doc_no'] ?? '')), array_map('strtolower', $otherFamily), true);
            }

            if ($otherInFamily && $otherRev > $winnerRev) {
                return false;
            }
        }

        return true;
    }

    /**
     * Helper used for revise nos present for doc nos.
     */
    private static function reviseNosPresentForDocNos(
        array $docNos,
        int $docTypeId,
        ?int $subTypeId,
        array $visibleIds
    ): array {
        if ($docNos === []) {
            return [];
        }

        $query = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->whereIn('ml.request_id', $visibleIds)
            ->whereIn('ml.doc_no', $docNos)
            ->where('dr.doc_type_id', $docTypeId);

        if ($subTypeId) {
            $query->where('dr.sub_type_id', $subTypeId);
        } else {
            $query->whereNull('dr.sub_type_id');
        }
        if (self::hasColumnCached('dcs_document_requests', 'deleted_at')) {
            $query->whereNull('dr.deleted_at');
        }

        return $query
            ->pluck('ml.revise_no')
            ->map(fn ($n) => (int) $n)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * All doc numbers in a revision family (renumber chain + gap-filled renumbered revisions).
     * @return list<string>
     */
    public static function revisionFamilyDocNos(
        string $docNo,
        int $docTypeId,
        ?int $subTypeId,
        array $requestIds,
        bool $includeTrashed = false
    ): array {
        $docNo = trim($docNo);
        if ($docNo === '') {
            return [];
        }

        $sample = count($requestIds);
        $step = max(1, intdiv(max(count($requestIds), 1), 24));
        for ($i = 0, $n = count($requestIds); $i < $n; $i += $step) {
            $sample = ($sample * 131 + (int) $requestIds[$i]) & 0x7fffffff;
        }
        $memoKey = strtolower($docNo).'|'.$docTypeId.'|'.(int) ($subTypeId ?? 0).'|'.(int) $includeTrashed.'|'.$sample;
        static $memo = [];
        if (isset($memo[$memoKey])) {
            return $memo[$memoKey];
        }

        $seen = [];
        foreach (self::docNosForRevisionLookup($docNo, $docTypeId, $subTypeId, $requestIds, $includeTrashed) as $no) {
            $seen[strtolower($no)] = $no;
        }

        $maxRev = 0;
        if ($seen !== []) {
            $maxRevQuery = DB::table('dcs_masterlist_registration as ml')
                ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                ->whereIn('ml.request_id', $requestIds)
                ->where(function ($q) use ($seen, $docNo) {
                    $q->whereIn('ml.doc_no', array_values($seen))
                        ->orWhere('ml.doc_no', $docNo);
                })
                ->where('dr.doc_type_id', $docTypeId);
            if ($subTypeId) {
                $maxRevQuery->where('dr.sub_type_id', $subTypeId);
            } else {
                $maxRevQuery->whereNull('dr.sub_type_id');
            }
            if (!$includeTrashed) {
                self::applyNotDeleted($maxRevQuery, 'dr');
            }
            $maxRev = (int) ($maxRevQuery->max('ml.revise_no') ?? 0);
        }

        if ($maxRev < 1) {
            return $memo[$memoKey] = array_values($seen);
        }

        $presentRevs = self::reviseNosPresentForDocNos(array_values($seen), $docTypeId, $subTypeId, $requestIds);
        $changed = true;
        while ($changed) {
            $changed = false;
            for ($rev = 0; $rev < $maxRev; $rev++) {
                if (in_array($rev, $presentRevs, true)) {
                    continue;
                }

                $candidateQuery = DB::table('dcs_masterlist_registration as ml')
                    ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                    ->whereIn('ml.request_id', $requestIds)
                    ->where('ml.revise_no', $rev)
                    ->where('dr.doc_type_id', $docTypeId);
                if ($subTypeId) {
                    $candidateQuery->where('dr.sub_type_id', $subTypeId);
                } else {
                    $candidateQuery->whereNull('dr.sub_type_id');
                }
                self::applyNotDeleted($candidateQuery, 'dr');

                $candidates = $candidateQuery
                    ->distinct()
                    ->pluck('ml.doc_no')
                    ->map(fn ($no) => trim((string) $no))
                    ->filter(fn ($no) => $no !== '' && !isset($seen[strtolower($no)]))
                    ->values()
                    ->all();

                if ($candidates === []) {
                    continue;
                }

                // Never absorb a lone same-type Rev N doc just because it is the only
                // visible candidate (e.g. New "CSC-23" Rev 0 under unrelated "CSPC-F-COL"
                // Rev 1 when the real prior is a draft / out of scope). Require an actual
                // revised_from or DCN/predecessor lineage link.
                $picked = self::pickGapFillDocNo(
                    $candidates,
                    array_values($seen),
                    $requestIds,
                    $docTypeId,
                    $subTypeId,
                    $includeTrashed
                );

                if ($picked === null) {
                    continue;
                }

                $seen[strtolower($picked)] = $picked;
                $presentRevs[] = $rev;
                $changed = true;

                foreach (self::docNosForRevisionLookup($picked, $docTypeId, $subTypeId, $requestIds, $includeTrashed) as $extra) {
                    $seen[strtolower($extra)] = $extra;
                }
            }
        }

        return $memo[$memoKey] = array_values($seen);
    }

    /**
     * Helper used for pick gap fill doc no.
     */
    private static function pickGapFillDocNo(
        array $candidates,
        array $familyNos,
        array $requestIds,
        int $docTypeId,
        ?int $subTypeId,
        bool $includeTrashed = false
    ): ?string {
        $familyLookup = [];
        foreach ($familyNos as $no) {
            $familyLookup[strtolower($no)] = true;
        }

        $linked = [];
        if (self::supportsRevisedFromDocNo()) {
            foreach ($candidates as $docNo) {
                $from = trim((string) (DB::table('dcs_masterlist_registration')
                    ->where('doc_no', $docNo)
                    ->whereNotNull('revised_from_doc_no')
                    ->orderByDesc('revise_no')
                    ->value('revised_from_doc_no') ?? ''));
                if ($from !== '' && isset($familyLookup[strtolower($from)])) {
                    $linked[] = $docNo;
                }
            }
        }

        if (count($linked) === 1) {
            return $linked[0];
        }

        $predecessors = [];
        if (self::supportsRevisedFromDocNo()) {
            foreach ($candidates as $docNo) {
                $predQuery = DB::table('dcs_masterlist_registration as ml')
                    ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                    ->whereIn('ml.request_id', $requestIds)
                    ->where('dr.doc_type_id', $docTypeId)
                    ->whereIn('ml.doc_no', $familyNos)
                    ->whereRaw('LOWER(TRIM(ml.revised_from_doc_no)) = ?', [strtolower(trim($docNo))]);
                if ($subTypeId) {
                    $predQuery->where('dr.sub_type_id', $subTypeId);
                } else {
                    $predQuery->whereNull('dr.sub_type_id');
                }
                if (!$includeTrashed) {
                    self::applyNotDeleted($predQuery, 'dr');
                }
                if ($predQuery->exists()) {
                    $predecessors[] = $docNo;
                }
            }
        }

        if (count($predecessors) === 1) {
            return $predecessors[0];
        }

        // No revised_from / predecessor evidence — do not invent a family link.
        // (A lone same-type Rev N doc is often an unrelated New registration.)
        return null;
    }

    /**
     * Fold prior doc-no families under one tip via revised_from_doc_no.
     * Each prior family is absorbed at most once (prevents duplicate obsolete rows
     * under unrelated documents after delete → renumber → restore).
     * @param \Illuminate\Support\Collection<int, array<string, mixed>> $groups
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    public static function mergeUpdateListLineageGroups(Collection $groups, array $visibleIds): Collection
    {
        if ($groups->isEmpty()
            || !self::hasColumnCached('dcs_masterlist_registration', 'revised_from_doc_no')) {
            return $groups;
        }

        $isStandalone = function ($g): bool {
            return empty($g['allows_revision'])
                || trim((string) ($g['parent']['syllabi_stack'] ?? '')) !== '';
        };
        $standalone = $groups->filter($isStandalone)->values();
        $groups = $groups->reject($isStandalone)->values();
        if ($groups->isEmpty()) {
            return $standalone;
        }

        $byKey = [];
        foreach ($groups as $g) {
            $p = $g['parent'];
            if (($p['doc_no'] ?? 'N/A') === 'N/A') {
                continue;
            }
            $byKey[self::docFamilyGroupKey(
                (string) $p['doc_no'],
                (int) $p['doc_type_id'],
                (int) ($p['sub_type_id'] ?? 0)
            )] = $g;
        }

        if ($byKey === []) {
            return $groups->concat($standalone)->values();
        }

        $parentIds = $groups
            ->pluck('parent.request_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $fromByRequest = DB::table('dcs_masterlist_registration')
            ->whereIn('request_id', $parentIds)
            ->pluck('revised_from_doc_no', 'request_id');

        $parentsByKey = [];
        foreach ($byKey as $key => $g) {
            $p = $g['parent'];
            $p['revised_from_doc_no'] = trim((string) ($fromByRequest[(int) ($p['request_id'] ?? 0)] ?? ''));
            $p['is_active'] = true;
            $parentsByKey[$key] = $p;
        }

        $edges = self::buildLineageMergeEdges(self::lineageGroupTipsFromParents($parentsByKey), $visibleIds);
        $edges = self::dropLineageEdgesBetweenUnrelatedGroups($edges, $byKey);

        if ($edges === []) {
            return $groups->concat($standalone)->values();
        }

        $absorbedAsTopLevel = [];
        foreach ($edges as $priors) {
            foreach (array_keys($priors) as $fromKey) {
                $absorbedAsTopLevel[$fromKey] = true;
            }
        }

        $globallyMergedFrom = [];
        $merged = collect();

        foreach ($groups as $g) {
            $p = $g['parent'];
            if (($p['doc_no'] ?? 'N/A') === 'N/A') {
                $merged->push($g);
                continue;
            }
            $key = self::docFamilyGroupKey(
                (string) $p['doc_no'],
                (int) $p['doc_type_id'],
                (int) ($p['sub_type_id'] ?? 0)
            );
            if (isset($absorbedAsTopLevel[$key])) {
                continue;
            }

            $children = $g['children'];
            $memberIds = $g['member_ids'];
            $seen = [$key => true];
            $queue = array_keys($edges[$key] ?? []);

            while ($queue !== []) {
                $fromKey = array_shift($queue);
                if (isset($seen[$fromKey]) || !isset($byKey[$fromKey])) {
                    continue;
                }
                if (isset($globallyMergedFrom[$fromKey])) {
                    continue;
                }
                $seen[$fromKey] = true;
                $globallyMergedFrom[$fromKey] = $key;

                $prior = $byKey[$fromKey];
                $priorParent = $prior['parent'];
                $priorStatus = strtolower(trim((string) ($priorParent['revision_status'] ?? 'latest')));
                $priorParent['is_latest'] = false;
                if (! in_array($priorStatus, ['superseded', 'obsolete', 'draft'], true)) {
                    $priorParent['revision_status'] = 'obsolete';
                }
                $priorParent['can_delete'] = false;
                $children[] = $priorParent;
                foreach ($prior['children'] as $c) {
                    $children[] = $c;
                }
                $memberIds = array_merge($memberIds, $prior['member_ids']);

                foreach (array_keys($edges[$fromKey] ?? []) as $nextFrom) {
                    $queue[] = $nextFrom;
                }
            }

            usort($children, fn ($a, $b) => ($b['rev_no'] <=> $a['rev_no']) ?: ($b['request_id'] <=> $a['request_id']));

            $stack = array_merge([$g['parent']], $children);
            usort($stack, function ($a, $b) {
                $aLatest = in_array(strtolower(trim((string) ($a['revision_status'] ?? 'latest'))), ['', 'latest'], true) ? 1 : 0;
                $bLatest = in_array(strtolower(trim((string) ($b['revision_status'] ?? 'latest'))), ['', 'latest'], true) ? 1 : 0;
                if ($aLatest !== $bLatest) {
                    return $bLatest <=> $aLatest;
                }

                return ($b['rev_no'] <=> $a['rev_no']) ?: ($b['request_id'] <=> $a['request_id']);
            });
            $tip = $stack[0];
            $stackAllowsRevision = (bool) ($tip['allows_revision'] ?? $g['allows_revision'] ?? true);
            foreach ($stack as &$member) {
                $status = strtolower(trim((string) ($member['revision_status'] ?? 'latest')));
                if ($status === '' || $status === 'draft') {
                    $status = $status === 'draft' ? 'draft' : 'latest';
                }
                $member['revision_status'] = $status;
                $member['is_latest'] = $status === 'latest';
                $member['can_delete'] = $status === 'latest' && self::isDocumentDeleteEnabled();
            }
            unset($member);

            $g['parent'] = $tip;
            $g['children'] = array_values(array_filter(
                $stack,
                fn ($r) => (int) $r['request_id'] !== (int) $tip['request_id']
            ));
            $g['has_revisions'] = $g['children'] !== [];
            $g['revision_count'] = 1 + count($g['children']);
            $g['member_ids'] = array_values(array_unique($memberIds));
            $g['sort_id'] = $tip['request_id'];
            $g['allows_revision'] = $stackAllowsRevision;
            $merged->push($g);
        }

        return self::splitUnrelatedUpdateChildren($merged->concat($standalone)->values());
    }

    /**
     * A merged Update row may only keep older copies of the same document.
     * Related docs, other logbooks, or a coincidental revision number stay their own families.
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $groups
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    public static function splitUnrelatedUpdateChildren(Collection $groups): Collection
    {
        $out = collect();
        foreach ($groups as $group) {
            $keep = [];
            $split = [];
            $parentOnly = [
                'doc_no' => $group['doc_no'] ?? ($group['parent']['doc_no'] ?? ''),
                'parent' => $group['parent'] ?? [],
                'children' => [],
            ];
            foreach ($group['children'] ?? [] as $child) {
                $probe = [
                    'doc_no' => $child['doc_no'] ?? '',
                    'parent' => $child,
                    'children' => [],
                ];
                if (self::familyGroupsMatch($parentOnly, $probe)) {
                    $keep[] = $child;
                } else {
                    $split[] = $child;
                }
            }

            $group['children'] = $keep;
            $group['has_revisions'] = $keep !== [];
            $group['revision_count'] = 1 + count($keep);
            $memberIds = [(int) ($group['parent']['request_id'] ?? 0)];
            foreach ($keep as $child) {
                $memberIds[] = (int) ($child['request_id'] ?? 0);
            }
            $group['member_ids'] = array_values(array_filter($memberIds));
            $out->push($group);

            foreach ($split as $child) {
                $out->push([
                    'doc_no' => $child['doc_no'] ?? 'N/A',
                    'parent' => $child,
                    'children' => [],
                    'has_revisions' => false,
                    'revision_count' => 1,
                    'sort_id' => (int) ($child['request_id'] ?? 0),
                    'member_ids' => [(int) ($child['request_id'] ?? 0)],
                    'allows_revision' => (bool) ($child['allows_revision'] ?? $group['allows_revision'] ?? true),
                ]);
            }
        }

        return $out->values();
    }

    /**
     * Promote the active tip for each revision family at most once.
     * Prevents dual "Latest" rows when renumbered families were not folded yet.
     * @param \Illuminate\Support\Collection<int, array<string, mixed>> $groups
     * @param list<int> $visibleIds
     */
    public static function promoteLatestForLineageGroups(Collection $groups, array $visibleIds): void
    {
        if ($groups->isEmpty()) {
            return;
        }

        $promotedFamilies = [];
        $promotedDocNos = [];
        $sortedGroups = $groups->sortByDesc(fn ($g) => (int) (($g['parent']['rev_no'] ?? 0)))->values();

        foreach ($sortedGroups as $g) {
            $p = $g['parent'] ?? null;
            if (!$p || ($p['doc_no'] ?? 'N/A') === 'N/A') {
                continue;
            }

            // Non-revisable stacks keep every registration as latest — never promote/obsolesce.
            if (array_key_exists('allows_revision', $p) && ! $p['allows_revision']) {
                continue;
            }
            if (array_key_exists('allows_revision', $g) && ! $g['allows_revision']) {
                continue;
            }

            $docTypeId = (int) ($p['doc_type_id'] ?? 0);
            $subTypeId = !empty($p['sub_type_id']) ? (int) $p['sub_type_id'] : null;
            $docNo = (string) $p['doc_no'];

            if (! self::effectiveTypeAllowsRevision($docTypeId, $subTypeId)) {
                continue;
            }

            $familyNos = self::revisionFamilyDocNos($docNo, $docTypeId, $subTypeId, $visibleIds, true);
            if ($familyNos === []) {
                $familyNos = [$docNo];
            }

            $alreadyPromoted = false;
            foreach ($familyNos as $no) {
                if (isset($promotedDocNos[strtolower(trim($no))])) {
                    $alreadyPromoted = true;
                    break;
                }
            }
            if ($alreadyPromoted) {
                continue;
            }

            $familyKey = strtolower(implode("\0", array_map(
                static fn ($no) => strtolower(trim($no)),
                $familyNos
            )));
            if (isset($promotedFamilies[$familyKey])) {
                continue;
            }

            $familyLookup = [];
            foreach ($familyNos as $no) {
                $familyLookup[strtolower($no)] = true;
            }

            $bestDocNo = $docNo;
            $bestRev = (int) ($p['rev_no'] ?? 0);
            if (!empty($p['is_deleted'])) {
                $bestRev = -1;
            }

            foreach ($sortedGroups as $other) {
                $op = $other['parent'] ?? null;
                if (!$op || ($op['doc_no'] ?? 'N/A') === 'N/A') {
                    continue;
                }
                if (!empty($op['is_deleted'])) {
                    continue;
                }

                $otherNo = strtolower((string) $op['doc_no']);
                $otherRev = (int) ($op['rev_no'] ?? 0);
                $inSameFamily = isset($familyLookup[$otherNo]);
                if (!$inSameFamily) {
                    $otherFamily = self::revisionFamilyDocNos(
                        (string) $op['doc_no'],
                        (int) ($op['doc_type_id'] ?? 0),
                        !empty($op['sub_type_id']) ? (int) $op['sub_type_id'] : null,
                        $visibleIds,
                        true
                    );
                    $inSameFamily = (bool) array_intersect(
                        array_map('strtolower', $familyNos),
                        array_map('strtolower', $otherFamily ?: [(string) $op['doc_no']])
                    );
                }

                if (!$inSameFamily) {
                    $requestId = (int) ($op['request_id'] ?? 0);
                    if ($requestId > 0) {
                        foreach (self::dcnReferencedDocNosForRequest($requestId) as $refNo) {
                            if (isset($familyLookup[strtolower($refNo)])) {
                                $inSameFamily = true;
                                break;
                            }
                        }
                    }
                }

                if ($inSameFamily && $otherRev > $bestRev) {
                    $bestRev = $otherRev;
                    $bestDocNo = (string) $op['doc_no'];
                }
            }

            $promotedFamilies[$familyKey] = true;
            RegisterPersistHelper::promoteLatestForDoc($bestDocNo, $docTypeId, $subTypeId);

            $expandedFamily = self::revisionFamilyDocNos($bestDocNo, $docTypeId, $subTypeId, $visibleIds, true);
            foreach ($expandedFamily ?: [$bestDocNo] as $no) {
                $promotedDocNos[strtolower(trim($no))] = true;
            }
        }
    }

    // =====================================================================
    // SECTION: LIST PAGES — Update / Drafts / Recycle Bin / Review / History
    // =====================================================================
    
    /**
     * Builds the Update module’s document family groups for the current user.
     *
     * DEBUG: wrong grouping/merging on Update → lineage helpers + this method.
     */
    public static function updateList(string $search, string $docTypeId, int $page, int $perPage = 15): array
    {
        $empty = [
            'rows' => [],
            'total' => 0,
            'current_page' => 1,
            'last_page' => 1,
            'per_page' => $perPage,
        ];

        $groups = self::rememberUpdateListGroups($docTypeId);
        $search = trim($search);
        if ($search !== '') {
            $matchedIds = self::updateListSearchIds($search, $docTypeId);
            if ($matchedIds === []) {
                return $empty;
            }
            $matchSet = array_flip($matchedIds);
            $groups = $groups->filter(function ($g) use ($matchSet) {
                foreach ($g['member_ids'] as $id) {
                    if (isset($matchSet[(int) $id])) {
                        return true;
                    }
                }

                return false;
            })->values();
            $groups = $groups->sortByDesc(function ($g) use ($search) {
                $bits = [
                    $g['parent']['doc_no'] ?? '',
                    $g['parent']['title'] ?? '',
                    $g['parent']['doc_type'] ?? '',
                ];
                foreach ($g['children'] ?? [] as $child) {
                    $bits[] = ($child['doc_no'] ?? '') . ' ' . ($child['title'] ?? '');
                }

                return self::looseSearchScore($search, implode(' ', $bits));
            })->values();
        }

        $total = $groups->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $lastPage);
        $pageGroups = $groups->slice(($page - 1) * $perPage, $perPage)->values()->all();
        // Re-apply after cache — admin may toggle delete without bumping list version.
        $pageGroups = self::applyDocumentDeletePermissionToUpdateGroups($pageGroups);

        return [
            'rows' => $pageGroups,
            'total' => $total,
            'current_page' => $page,
            'last_page' => $lastPage,
            'per_page' => $perPage,
        ];
    }

    /**
     * Overlay Admin "document delete enabled" onto Update list rows (cache-safe).
     *
     * @param  list<array<string, mixed>>  $groups
     * @return list<array<string, mixed>>
     */
    private static function applyDocumentDeletePermissionToUpdateGroups(array $groups): array
    {
        $enabled = self::isDocumentDeleteEnabled();
        foreach ($groups as &$group) {
            if (isset($group['parent']) && is_array($group['parent'])) {
                $status = strtolower(trim((string) ($group['parent']['revision_status'] ?? 'latest')));
                $group['parent']['can_delete'] = $enabled && ($status === 'latest' || $status === '');
            }
            if (! empty($group['children']) && is_array($group['children'])) {
                foreach ($group['children'] as $i => $child) {
                    if (! is_array($child)) {
                        continue;
                    }
                    $status = strtolower(trim((string) ($child['revision_status'] ?? '')));
                    $group['children'][$i]['can_delete'] = $enabled && $status === 'latest';
                }
            }
        }
        unset($group);

        return $groups;
    }

    /**
     * Grouped Update inventory. Cached per user so paging and repeat visits
     * do not rebuild every revision family.
     */
    private static function rememberUpdateListGroups(string $docTypeId): \Illuminate\Support\Collection
    {
        $key = 'dcs.update-groups.'
            . self::documentListCacheVersion()
            . '.' . (int) auth()->id()
            . '.' . ($docTypeId === '' ? 'all' : $docTypeId);
        try {
            $cached = \Illuminate\Support\Facades\Cache::get($key);
            if (is_array($cached)) {
                return collect($cached);
            }
        } catch (\Throwable) {
            $cached = null;
        }

        $groups = self::buildUpdateListGroups($docTypeId)->values();
        try {
            \Illuminate\Support\Facades\Cache::put($key, $groups->all(), 90);
        } catch (\Throwable) {
            // The list still returns; the next request rebuilds it.
        }

        return $groups;
    }

    /**
     * Updates existing data for update list search ids.
     */
    private static function updateListSearchIds(string $search, string $docTypeId): array
    {
        $query = self::updateListBaseQuery($docTypeId);
        $like = '%' . $search . '%';
        $tokens = self::searchTokens($search);
        $query->where(function ($q) use ($search, $like, $tokens) {
            $q->where(function ($phrase) use ($like) {
                $phrase->whereRaw('dr.id::text ilike ?', [$like])
                    ->orWhere('ml.doc_no', 'ilike', $like)
                    ->orWhere('ml.doc_title', 'ilike', $like)
                    ->orWhere('drf.drf_no', 'ilike', $like)
                    ->orWhere('drf.doc_title', 'ilike', $like)
                    ->orWhere('dcn.dcn_no', 'ilike', $like);
            });
            if (count($tokens) > 1) {
                $q->orWhere(function ($all) use ($tokens) {
                    foreach ($tokens as $token) {
                        $tokenLike = '%' . $token . '%';
                        $all->where(function ($one) use ($tokenLike) {
                            $one->where('ml.doc_no', 'ilike', $tokenLike)
                                ->orWhere('ml.doc_title', 'ilike', $tokenLike)
                                ->orWhere('drf.drf_no', 'ilike', $tokenLike)
                                ->orWhere('drf.doc_title', 'ilike', $tokenLike)
                                ->orWhere('dcn.dcn_no', 'ilike', $tokenLike)
                                ->orWhereRaw('dr.id::text ilike ?', [$tokenLike]);
                        });
                    }
                });
            }
            self::applyMasterlistKeywordSearch($q, $search);
        });

        return $query->pluck('dr.id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Updates existing data for update list base query.
     */
    private static function updateListBaseQuery(string $docTypeId)
    {
        $query = DB::table('dcs_document_requests as dr')
            ->leftJoin('dcs_doc_types as dt', 'dt.id', '=', 'dr.doc_type_id');
        $mlColumns = ['id', 'doc_no', 'doc_title', 'revise_no'];
        if (self::supportsRevisionStatus()) {
            $mlColumns[] = 'revision_status';
        }
        if (self::supportsAllowsRevisionColumn()) {
            $mlColumns[] = 'allows_revision';
        }
        if (self::hasColumnCached('dcs_masterlist_registration', 'stack_group')) {
            $mlColumns[] = 'stack_group';
        }
        if (self::supportsRevisedFromDocNo()) {
            $mlColumns[] = 'revised_from_doc_no';
        }
        if (self::hasColumnCached('dcs_masterlist_registration', 'effectivity_date')) {
            $mlColumns[] = 'effectivity_date';
        }
        self::joinLatestByRequest($query, 'dcs_masterlist_registration', 'ml', 'dr', 'id', $mlColumns);
        self::joinLatestByRequest($query, 'dcs_document_request_form', 'drf', 'dr', 'id', ['id', 'doc_title', 'drf_no']);
        self::joinLatestByRequest($query, 'dcs_document_change_notice', 'dcn', 'dr', 'id', ['id', 'dcn_no']);
        self::applyNotDeleted($query, 'dr');
        self::applyRegisteredDocumentScope($query, 'dr');
        $select = [
            'dr.id',
            'dr.doc_type_id',
            'dr.sub_type_id',
            'dt.doc_type_name',
            'ml.id as ml_id',
            'ml.doc_no',
            'ml.doc_title as ml_title',
            'ml.revise_no',
            'drf.doc_title as drf_title',
            'drf.id as drf_id',
            'dcn.id as dcn_id',
        ];
        if (self::supportsRevisionStatus()) {
            $select[] = 'ml.revision_status';
        }
        if (self::supportsAllowsRevisionColumn()) {
            $select[] = 'ml.allows_revision';
        }
        if (self::hasColumnCached('dcs_masterlist_registration', 'stack_group')) {
            $select[] = 'ml.stack_group';
        }
        if (self::supportsRevisedFromDocNo()) {
            $select[] = 'ml.revised_from_doc_no';
        }
        if (self::hasColumnCached('dcs_masterlist_registration', 'effectivity_date')) {
            $select[] = 'ml.effectivity_date';
        }
        if (self::supportsDrafts()) {
            $select[] = 'dr.is_draft';
        }
        $query->select($select);
        if ($docTypeId !== '' && $docTypeId !== 'all') {
            $query->where('dr.doc_type_id', (int) $docTypeId);
        }

        return $query;
    }

    /**
     * Builds or formats data for build update list groups.
     */
    private static function buildUpdateListGroups(string $docTypeId): \Illuminate\Support\Collection
    {
        $query = self::updateListBaseQuery($docTypeId);

        $documents = $query->orderByDesc('dr.id')->get();
        $viewerCanEdit = self::isFullDcsUser();

        $mapRow = function ($doc) use ($viewerCanEdit): array {
            $docNo = trim((string) ($doc->doc_no ?? ''));
            $title = $doc->ml_title ?: ($doc->drf_title ?: 'N/A');
            $isDraft = self::supportsDrafts() && !empty($doc->is_draft);
            $status = strtolower(trim((string) ($doc->revision_status ?? '')));
            if ($isDraft) {
                $status = 'draft';
            } elseif ($status === '') {
                $status = 'latest';
            }
            $allowsRevision = self::supportsAllowsRevisionColumn()
                ? (bool) ($doc->allows_revision ?? true)
                : self::effectiveTypeAllowsRevision($doc->doc_type_id ?? null, $doc->sub_type_id ?? null);

            return [
                'request_id' => (int) $doc->id,
                'doc_type_id' => (int) ($doc->doc_type_id ?? 0),
                'sub_type_id' => $doc->sub_type_id ? (int) $doc->sub_type_id : 0,
                'doc_no' => $docNo !== '' ? $docNo : 'N/A',
                'title' => $title,
                'rev_no' => (int) ($doc->revise_no ?? 0),
                'doc_type' => $doc->doc_type_name ?? 'N/A',
                'revision_status' => $status,
                'stack_group' => trim((string) ($doc->stack_group ?? '')),
                'revised_from_doc_no' => trim((string) ($doc->revised_from_doc_no ?? '')),
                'effectivity_sort' => ! empty($doc->effectivity_date)
                    ? \Carbon\Carbon::parse($doc->effectivity_date)->format('Y-m-d')
                    : '',
                'allows_revision' => $allowsRevision,
                'is_draft' => $isDraft,
                'is_latest' => $status === 'latest' || $status === '',
                'edit_url' => route('dcs.register.edit', $doc->id),
                'history_url' => $isDraft ? null : self::editHistoryUrlForRow((int) $doc->id, $docNo),
                'can_delete' => self::isDocumentDeleteEnabled() && ($status === 'latest' || $status === ''),
                'can_edit' => $viewerCanEdit || self::canEditDocument((int) $doc->id, $doc),
            ];
        };

        $rows = $documents->map($mapRow);
        $allRequestIds = $rows
            ->pluck('request_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->values()
            ->all();
        $stacks = self::syllabiStackByRequest($allRequestIds);
        $rows = $rows->map(function (array $row) use ($stacks) {
            $row['syllabi_stack'] = $stacks[(int) $row['request_id']] ?? '';

            return $row;
        });

        $grouped = $rows->groupBy(fn ($row) => self::inventoryStackKey($row));

        $groups = collect();
        foreach ($grouped as $family) {
            $allowsRevision = (bool) ($family->first()['allows_revision'] ?? true);
            $sorted = $family->sortByDesc(function ($r) {
                $status = strtolower(trim((string) ($r['revision_status'] ?? 'latest')));
                $latestRank = ($status === 'latest' || $status === '') ? 1 : 0;

                return sprintf('%d-%010d-%010d', $latestRank, (int) ($r['rev_no'] ?? 0), (int) ($r['request_id'] ?? 0));
            })->values();

            $parent = $sorted->first() ?? $family->first();
            $children = $family
                ->filter(fn ($r) => $r['request_id'] !== $parent['request_id'])
                ->sortByDesc($allowsRevision ? 'rev_no' : 'request_id')
                ->values()
                ->all();

            $groups->push([
                'doc_no' => $parent['doc_no'],
                'parent' => $parent,
                'children' => $children,
                'has_revisions' => $children !== [],
                'revision_count' => $family->count(),
                'sort_id' => $parent['request_id'],
                'member_ids' => $family->pluck('request_id')->all(),
                'allows_revision' => $allowsRevision,
            ]);
        }


        // Ids already loaded for this list. Avoid a second full-table scan.
        $visibleIds = $documents->pluck('id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $groups = self::mergeUpdateListLineageGroups($groups, $visibleIds);
        $groups = self::splitUnrelatedUpdateChildren($groups);
        $groups = $groups->reject(fn (array $group) => self::updateGroupIsClosedHistory($group))->values();

        return $groups->sortByDesc('sort_id')->values();
    }

    /**
     * Aggregated document counts by revision status and parent document type
     * for the Admin DCS dashboard.
     *
     * @return array{stats: array<string, int>, typeIds: array<string, int>}
     */
    public static function adminDashboardStats(): array
    {
        $typeIds = self::parentTypeIdMap();
        $hasRevStatus = self::supportsRevisionStatus();

        $counts = DB::table('dcs_document_requests as dr');
        self::joinLatestByRequest($counts, 'dcs_masterlist_registration', 'ml');
        $counts->whereIn('dr.approval_status', ['applicable', 'not_applicable']);
        self::applyNotDeleted($counts, 'dr');
        self::applyRegisteredDocumentScope($counts, 'dr');
        $counts->groupBy('dr.doc_type_id')
            ->select('dr.doc_type_id')
            ->selectRaw('COUNT(*)::int as total');

        if ($hasRevStatus) {
            $counts->selectRaw("COUNT(*) FILTER (WHERE COALESCE(NULLIF(TRIM(ml.revision_status::text), ''), 'latest') = 'latest')::int as latest")
                ->selectRaw("COUNT(*) FILTER (WHERE ml.revision_status = 'superseded')::int as superseded")
                ->selectRaw("COUNT(*) FILTER (WHERE ml.revision_status = 'obsolete')::int as obsolete")
                ->selectRaw("COUNT(*) FILTER (WHERE ml.revision_status IS NULL OR TRIM(ml.revision_status::text) = '' OR ml.revision_status = 'latest')::int as current");
        } else {
            $counts->selectRaw('COUNT(*)::int as latest')
                ->selectRaw('0::int as superseded')
                ->selectRaw('0::int as obsolete')
                ->selectRaw('COUNT(*)::int as current');
        }

        $byTypeId = $counts->get()->keyBy(fn ($row) => (int) $row->doc_type_id);
        $countFor = function (string $key) use ($byTypeId, $typeIds): int {
            $row = $byTypeId->get((int) ($typeIds[$key] ?? 0));

            return (int) ($row->current ?? 0);
        };

        return [
            'stats' => [
                'totalDocuments' => (int) $byTypeId->sum('total'),
                'latestCount' => (int) $byTypeId->sum('latest'),
                'supersededCount' => (int) $byTypeId->sum('superseded'),
                'obsoleteCount' => (int) $byTypeId->sum('obsolete'),
                'internalCount' => $countFor('internal_docs'),
                'internalFormsCount' => $countFor('internal_forms'),
                'externalCount' => $countFor('external_docs'),
                'formsCount' => $countFor('forms'),
                'logbooksCount' => $countFor('logbooks'),
            ],
            'typeIds' => $typeIds,
        ];
    }

    /**
     * Recent registration drafts for the admin DCS dashboard (lean, no search UI extras).
     * @return array{total: int, items: list<array{title: string, doc_no: string, doc_type: string, href: string, updated_at: ?string}>}
     */
    public static function dashboardRecentDrafts(int $limit = 5): array
    {
        $limit = max(1, min(10, $limit));
        $empty = ['total' => 0, 'items' => []];
        if (! self::supportsDrafts() || ! self::canAccessDcsModule('register')) {
            return $empty;
        }

        $query = DB::table('dcs_document_requests as dr')
            ->leftJoin('dcs_doc_types as dt', 'dt.id', '=', 'dr.doc_type_id')
            ->where('dr.is_draft', true);
        self::joinLatestByRequest($query, 'dcs_masterlist_registration', 'ml', 'dr', 'id', ['doc_no', 'doc_title']);
        self::joinLatestByRequest($query, 'dcs_document_request_form', 'drf', 'dr', 'id', ['doc_title']);
        self::applyNotDeleted($query, 'dr');
        self::applyOfficeScope($query, 'dr');
        self::applyExcludeOfficeIntakeRequests($query, 'dr');

        $total = (int) (clone $query)->count('dr.id');
        $rows = $query
            ->orderByDesc('dr.updated_at')
            ->orderByDesc('dr.id')
            ->limit($limit)
            ->get([
                'dr.id',
                'dr.updated_at',
                'dt.doc_type_name',
                'ml.doc_no',
                'ml.doc_title as ml_title',
                'drf.doc_title as drf_title',
            ]);

        $items = $rows->map(function ($doc) {
            $docNo = trim((string) ($doc->doc_no ?? ''));
            $title = trim((string) ($doc->ml_title ?: ($doc->drf_title ?: 'Untitled draft')));

            return [
                'title' => $title !== '' ? $title : 'Untitled draft',
                'doc_no' => $docNo !== '' ? $docNo : '—',
                'doc_type' => (string) ($doc->doc_type_name ?? 'Draft'),
                'href' => route('dcs.register.edit', (int) $doc->id, absolute: false),
                'updated_at' => $doc->updated_at
                    ? \Carbon\Carbon::parse($doc->updated_at)->timezone('Asia/Manila')->format('M d, Y g:i A')
                    : null,
            ];
        })->values()->all();

        return [
            'total' => $total,
            'items' => $items,
        ];
    }

    /**
     * Lists draft registrations visible to the current user.
     */
    public static function draftList(string $search, string $docTypeId, int $page, int $perPage = 15): array
    {
        $empty = [
            'rows' => [],
            'total' => 0,
            'current_page' => 1,
            'last_page' => 1,
            'per_page' => $perPage,
        ];

        if (! self::supportsDrafts()) {
            return $empty;
        }

        // Collapse runs on save. A page view only sweeps leftovers occasionally,
        // so opening Drafts does not scan and delete on every request.
        try {
            if (\Illuminate\Support\Facades\Cache::add('dcs.collapse-duplicate-drafts', 1, now()->addMinutes(10))) {
                RegisterUpdateHelper::collapseDuplicateDrafts();
            }
        } catch (\Throwable) {
        }

        $query = DB::table('dcs_document_requests as dr')
            ->leftJoin('dcs_doc_types as dt', 'dt.id', '=', 'dr.doc_type_id')
            ->where('dr.is_draft', true);
        $mlDraftCols = ['id', 'doc_no', 'doc_title', 'revise_no'];
        if (self::hasColumnCached('dcs_masterlist_registration', 'keywords')) {
            $mlDraftCols[] = 'keywords';
        }
        self::joinLatestByRequest($query, 'dcs_masterlist_registration', 'ml', 'dr', 'id', $mlDraftCols);
        self::joinLatestByRequest($query, 'dcs_document_request_form', 'drf', 'dr', 'id', ['doc_title', 'drf_no']);
        self::joinLatestByRequest($query, 'dcs_document_change_notice', 'dcn', 'dr', 'id', ['dcn_no']);
        self::applyNotDeleted($query, 'dr');
        self::applyOfficeScope($query, 'dr');
        self::applyExcludeOfficeIntakeRequests($query, 'dr');
        $select = [
            'dr.id',
            'dr.doc_type_id',
            'dr.sub_type_id',
            'dr.updated_at',
            'dt.doc_type_name',
            'ml.doc_no',
            'ml.doc_title as ml_title',
            'ml.revise_no',
            'drf.doc_title as drf_title',
        ];
        if (self::supportsDrafts()) {
            $select[] = 'dr.is_draft';
        }
        $query->select($select);

        if ($docTypeId !== '' && $docTypeId !== 'all') {
            $query->where('dr.doc_type_id', (int) $docTypeId);
        }

        $search = trim($search);
        if ($search !== '') {
            $like = '%' . $search . '%';
            $tokens = self::searchTokens($search);
            $query->where(function ($q) use ($search, $like, $tokens) {
                self::applyLooseColumnSearch($q, $search, [
                    'ml.doc_no',
                    'ml.doc_title',
                    'drf.doc_title',
                    'drf.drf_no',
                    'dcn.dcn_no',
                ]);
                $q->orWhereRaw('dr.id::text ilike ?', [$like]);
                if (count($tokens) > 1) {
                    $q->orWhere(function ($all) use ($tokens) {
                        foreach ($tokens as $token) {
                            $all->whereRaw('dr.id::text ilike ?', ['%' . $token . '%']);
                        }
                    });
                }
                self::applyMasterlistKeywordSearch($q, $search);
            });
        }

        $total = (int) (clone $query)->count('dr.id');
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $lastPage);

        $documents = $query
            ->orderByDesc('dr.updated_at')
            ->orderByDesc('dr.id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage)
            ->get();
        $requestIds = $documents->pluck('id')->map(fn ($id) => (int) $id)->filter()->values()->all();
        // Repair drafts saved from office intake before linking was added.
        OfficeIntakeHelper::backfillDraftIntakeLinks(
            $documents->map(fn ($doc) => [
                'request_id' => (int) $doc->id,
                'title' => (string) ($doc->ml_title ?: ($doc->drf_title ?: '')),
                'doc_no' => trim((string) ($doc->doc_no ?? '')),
            ])->all()
        );
        $intakeLinked = OfficeIntakeHelper::requestIdsLinkedToOfficeIntake($requestIds);

        $rows = $documents->map(function ($doc) use ($intakeLinked) {
            $docNo = trim((string) ($doc->doc_no ?? ''));
            $title = $doc->ml_title ?: ($doc->drf_title ?: 'Untitled draft');
            $requestId = (int) $doc->id;

            return [
                'request_id' => $requestId,
                'doc_type_id' => (int) ($doc->doc_type_id ?? 0),
                'doc_no' => $docNo !== '' ? $docNo : '—',
                'title' => $title,
                'rev_no' => (int) ($doc->revise_no ?? 0),
                'doc_type' => $doc->doc_type_name ?? 'N/A',
                'revision_status' => 'draft',
                'is_draft' => true,
                'edit_url' => route('dcs.register.edit', $doc->id),
                'updated_at' => $doc->updated_at ?? null,
                // Drafts created from an office DRF/DCN request stay until finalized.
                'can_delete' => ! isset($intakeLinked[$requestId]),
            ];
        })->values();

        return [
            'rows' => $rows->all(),
            'total' => $total,
            'current_page' => $page,
            'last_page' => $lastPage,
            'per_page' => $perPage,
        ];
    }

    /**
     * Lists soft-deleted documents in the Recycle Bin.
     *
     * @param  bool  $scopeByOffice  When false (Admin Console), list all soft-deleted docs.
     */
    public static function recycleBinList(string $search, int $page, int $perPage = 15, bool $scopeByOffice = true): array
    {
        if (!self::hasColumnCached('dcs_document_requests', 'deleted_at')) {
            return [
                'rows' => [],
                'total' => 0,
                'current_page' => 1,
                'last_page' => 1,
                'per_page' => $perPage,
                'retention_years' => self::RECYCLE_BIN_RETENTION_YEARS,
            ];
        }

        // Drop items past the 1-year retention window (same policy as Admin Console).
        RegisterUpdateHelper::purgeExpiredRecycleBin();

        $query = DB::table('dcs_document_requests as dr')
            ->leftJoin('dcs_doc_types as dt', 'dt.id', '=', 'dr.doc_type_id')
            ->leftJoin('dcs_masterlist_registration as ml', 'ml.request_id', '=', 'dr.id')
            ->leftJoin('dcs_document_request_form as drf', 'drf.request_id', '=', 'dr.id')
            ->whereNotNull('dr.deleted_at')
            ->orderByDesc('dr.deleted_at');
        if ($scopeByOffice) {
            self::applyOfficeScope($query, 'dr');
        }

        $select = [
            'dr.id',
            'dr.deleted_at',
            'dt.doc_type_name',
            'ml.doc_no',
            'ml.doc_title as ml_title',
            'ml.revise_no',
            'drf.doc_title as drf_title',
        ];
        if (self::hasColumnCached('dcs_document_requests', 'deleted_by')) {
            $select[] = 'dr.deleted_by';
        }
        if (self::hasColumnCached('dcs_document_requests', 'deleted_reason')) {
            $select[] = 'dr.deleted_reason';
        }

        $query->select($select);

        $search = trim($search);
        if ($search !== '') {
            $like = '%' . $search . '%';
            $tokens = self::searchTokens($search);
            $query->where(function ($q) use ($search, $like, $tokens) {
                self::applyLooseColumnSearch($q, $search, [
                    'ml.doc_no',
                    'ml.doc_title',
                    'drf.doc_title',
                ]);
                $q->orWhereRaw('dr.id::text ilike ?', [$like]);
                if (count($tokens) > 1) {
                    $q->orWhere(function ($all) use ($tokens) {
                        foreach ($tokens as $token) {
                            $all->whereRaw('dr.id::text ilike ?', ['%' . $token . '%']);
                        }
                    });
                }
                self::applyMasterlistKeywordSearch($q, $search);
            });
            $matched = $query->get()->sortByDesc(function ($doc) use ($search) {
                $title = $doc->ml_title ?: ($doc->drf_title ?: '');

                return self::looseSearchScore(
                    $search,
                    trim(($doc->doc_no ?? '') . ' ' . $title . ' ' . ($doc->doc_type_name ?? '') . ' ' . ($doc->keywords ?? ''))
                );
            })->values();
            $total = $matched->count();
            $lastPage = max(1, (int) ceil($total / $perPage));
            $page = min(max(1, $page), $lastPage);
            $documents = $matched->slice(($page - 1) * $perPage, $perPage)->values();
        } else {
            $total = (clone $query)->count();
            $lastPage = max(1, (int) ceil($total / $perPage));
            $page = min(max(1, $page), $lastPage);
            $documents = $query->skip(($page - 1) * $perPage)->take($perPage)->get();
        }

        $deletedByIds = $documents->pluck('deleted_by')->filter()->unique()->all();
        $accDetailsTbl = self::hasTableCached('sys_account_details') ? 'sys_account_details' : 'account_details';
        $deletedByNames = $deletedByIds && self::hasColumnCached('dcs_document_requests', 'deleted_by')
            ? DB::table($accDetailsTbl)
                ->whereIn('account_id', $deletedByIds)
                ->get()
                ->mapWithKeys(fn ($d) => [(int) $d->account_id => trim($d->first_name . ' ' . $d->last_name)])
            : collect();

        $now = Carbon::now();
        $rows = $documents->map(function ($doc) use ($deletedByNames, $now) {
            $title = $doc->ml_title ?: ($doc->drf_title ?: 'N/A');
            $deletedBy = isset($doc->deleted_by) && $doc->deleted_by
                ? ($deletedByNames[(int) $doc->deleted_by] ?? null)
                : null;
            $deletedAt = $doc->deleted_at ? Carbon::parse($doc->deleted_at) : null;
            $expiresAt = $deletedAt ? self::recycleBinExpiresAt($deletedAt) : null;
            $daysLeft = $expiresAt ? (int) $now->diffInDays($expiresAt, false) : null;

            return [
                'request_id' => $doc->id,
                'doc_no' => $doc->doc_no ?: 'N/A',
                'title' => $title,
                'rev_no' => (int) ($doc->revise_no ?? 0),
                'doc_type' => $doc->doc_type_name ?? 'N/A',
                'deleted_at' => $deletedAt
                    ? $deletedAt->format('M d, Y h:i A')
                    : '—',
                'deleted_by' => $deletedBy,
                'deleted_reason' => trim((string) ($doc->deleted_reason ?? '')) ?: null,
                'expires_at' => $expiresAt ? self::formatSmartDate($expiresAt) : '—',
                'days_left' => $daysLeft,
            ];
        })->all();

        return [
            'rows' => $rows,
            'total' => $total,
            'current_page' => $page,
            'last_page' => $lastPage,
            'per_page' => $perPage,
            'retention_years' => self::RECYCLE_BIN_RETENTION_YEARS,
        ];
    }

    /**
     * Lists documents available in the Review module.
     */
    public static function reviewList(string $search, string $docTypeId, int $page, int $perPage = 15): array
    {
        $empty = [
            'rows' => [],
            'total' => 0,
            'current_page' => 1,
            'last_page' => 1,
            'per_page' => $perPage,
            'filtered' => trim($search) !== '' || ($docTypeId !== '' && $docTypeId !== 'all'),
        ];

        // Latest row per document number, scoped in SQL so the page does not load every id first.
        $latestMl = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->whereNotNull('ml.doc_no')
            ->where('ml.doc_no', '!=', '');
        self::applyNotDeleted($latestMl, 'dr');
        self::applyRegisteredDocumentScope($latestMl, 'dr');
        self::applyLatestRevisionStatus($latestMl, 'ml');
        $latestMl = $latestMl
            ->select('ml.doc_no', DB::raw('MAX(ml.id) as ml_id'))
            ->groupBy('ml.doc_no');

        $revCounts = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->whereNotNull('ml.doc_no')
            ->where('ml.doc_no', '!=', '');
        self::applyNotDeleted($revCounts, 'dr');
        self::applyRegisteredDocumentScope($revCounts, 'dr');
        if (self::supportsRevisionStatus()) {
            $revCounts->where(function ($q) {
                $q->whereNull('ml.revision_status')
                    ->orWhere('ml.revision_status', '')
                    ->orWhereIn('ml.revision_status', ['latest', 'obsolete', 'superseded']);
            });
        }
        if (self::hasColumnCached('dcs_masterlist_registration', 'scanned_masterlist')) {
            $revCounts->whereNotNull('ml.scanned_masterlist')
                ->where('ml.scanned_masterlist', '!=', '');
        }
        // One count per revision number. A superseded copy's file still counts when
        // the latest row of that same revision has no scan of its own.
        $revCounts = $revCounts
            ->select('ml.doc_no', DB::raw('COUNT(DISTINCT ml.revise_no) as rev_count'))
            ->groupBy('ml.doc_no');

        $query = DB::table('dcs_masterlist_registration as ml')
            ->joinSub($latestMl, 'latest', function ($join) {
                $join->on('ml.id', '=', 'latest.ml_id');
            })
            ->joinSub($revCounts, 'rc', function ($join) {
                $join->on('rc.doc_no', '=', 'ml.doc_no');
            })
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->leftJoin('dcs_doc_types as dt', 'dt.id', '=', 'dr.doc_type_id');
        self::applyNotDeleted($query, 'dr');
        self::applyRegisteredDocumentScope($query, 'dr');
        $query->where('rc.rev_count', '>=', 2);
        $query->orderByDesc('ml.revise_no')
            ->orderByDesc('ml.id')
            ->select([
                'dr.id as request_id',
                'ml.doc_no',
                'ml.doc_title',
                'ml.revise_no',
                'dr.doc_type_id',
                'dr.sub_type_id',
                'dt.doc_type_name',
                'rc.rev_count',
                DB::raw('(select id from dcs_document_request_form where request_id = dr.id limit 1) as drf_id'),
                DB::raw('(select id from dcs_document_change_notice where request_id = dr.id limit 1) as dcn_id'),
                DB::raw('(select id from dcs_document_retrieval where request_id = dr.id limit 1) as ret_id'),
                DB::raw('(select id from dcs_document_distribution where request_id = dr.id limit 1) as dist_id'),
            ]);

        if ($docTypeId !== '' && $docTypeId !== 'all') {
            $query->where('dr.doc_type_id', (int) $docTypeId);
        }

        $search = trim($search);
        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                self::applyLooseColumnSearch($q, $search, [
                    'ml.doc_no',
                    'ml.doc_title',
                ]);
                self::applyMasterlistKeywordSearch($q, $search);
            });
        }

        $perPage = max(1, $perPage);
        $total = (clone $query)->count();
        $lastPage = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, $page), $lastPage);
        $documents = (clone $query)->offset(($page - 1) * $perPage)->limit($perPage)->get();

        $checklistNames = [
            1 => 'Document Request Form',
            2 => 'Document Change Notice',
            3 => 'Masterlist',
            4 => 'Retrieval',
            5 => 'Distribution',
        ];
        foreach (DB::table('dcs_checklist_types')->get(['id', 'checklist_name']) as $row) {
            $checklistNames[$row->id] = $row->checklist_name;
        }

        $rows = $documents->map(function ($doc) use ($checklistNames) {
            $revCount = (int) ($doc->rev_count ?? 0);
            $canCompare = $revCount >= 2;
            $checklists = [];
            if (!empty($doc->drf_id)) {
                $checklists[] = $checklistNames[1] ?? 'DRF';
            }
            if (!empty($doc->dcn_id)) {
                $checklists[] = $checklistNames[2] ?? 'DCN';
            }
            $checklists[] = $checklistNames[3] ?? 'Masterlist';
            if (!empty($doc->ret_id)) {
                $checklists[] = $checklistNames[4] ?? 'Retrieval';
            }
            if (!empty($doc->dist_id)) {
                $checklists[] = $checklistNames[5] ?? 'Distribution';
            }

            return [
                'request_id' => (int) $doc->request_id,
                'doc_no' => (string) $doc->doc_no,
                'title' => $doc->doc_title ?: $doc->doc_no,
                'rev_no' => (int) ($doc->revise_no ?? 0),
                'rev_count' => $revCount,
                'can_compare' => $canCompare,
                'reason' => null,
                'doc_type' => $doc->doc_type_name ?? 'N/A',
                'checklists' => $checklists,
            ];
        })->all();

        return [
            'rows' => $rows,
            'total' => $total,
            'current_page' => $page,
            'last_page' => $lastPage,
            'per_page' => $perPage,
            'filtered' => $empty['filtered'],
        ];
    }

    /**
     * Lists documents for the History module.
     */
    public static function history(string $docNo): array
    {
        $docNo = trim($docNo);
        if ($docNo === '') {
            abort(404, 'Document not found.');
        }

        $anchor = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->where('ml.doc_no', $docNo);
        self::applyNotDeleted($anchor, 'dr');
        self::applyOfficeScope($anchor, 'dr');
        $anchor = $anchor
            ->orderByDesc('ml.revise_no')
            ->orderByDesc('ml.id')
            ->select('ml.doc_no', 'ml.doc_title', 'dr.doc_type_id', 'dr.sub_type_id')
            ->first();

        if (!$anchor) {
            abort(404, 'Document not found.');
        }

        $visibleIds = self::visibleRequestIds();
        $docTypeId = (int) $anchor->doc_type_id;
        $subTypeId = $anchor->sub_type_id ? (int) $anchor->sub_type_id : null;
        $familyNos = self::expandRenumberFamily($docNo, $docTypeId, $subTypeId, $visibleIds);
        if ($familyNos === []) {
            $familyNos = self::buildRenumberChain($docNo, $docTypeId, $subTypeId, $visibleIds);
        }
        if ($familyNos === []) {
            $familyNos = [$docNo];
        }

        $mls = collect();
        foreach ($familyNos as $chainDocNo) {
            $query = DB::table('dcs_masterlist_registration as ml')
                ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                ->whereIn('ml.request_id', $visibleIds)
                ->where('ml.doc_no', $chainDocNo)
                ->where('dr.doc_type_id', $docTypeId);

            if ($subTypeId) {
                $query->where('dr.sub_type_id', $subTypeId);
            } else {
                $query->whereNull('dr.sub_type_id');
            }

            self::applyNotDeleted($query, 'dr');

            foreach ($query
                ->orderByDesc('ml.revise_no')
                ->orderByDesc('ml.id')
                ->get([
                    'ml.*',
                    'dr.version_id as request_version_id',
                    'dr.approval_status',
                    'dr.created_at as request_created_at',
                    'dr.created_by as request_created_by',
                ]) as $row) {
                $mls->push($row);
            }
        }

        $mls = $mls
            ->unique(fn ($row) => (int) $row->request_id)
            ->sort(function ($a, $b) {
                $revCmp = ((int) ($b->revise_no ?? 0)) <=> ((int) ($a->revise_no ?? 0));
                if ($revCmp !== 0) {
                    return $revCmp;
                }

                return ((int) ($b->id ?? 0)) <=> ((int) ($a->id ?? 0));
            })
            ->values();

        if ($mls->isEmpty()) {
            abort(404, 'Document not found.');
        }

        self::attachOriginatorNames($mls);

        $tipRequestId = (int) $mls->first()->request_id;

        $requestIds = self::intIds($mls->pluck('request_id'));
        $docs = self::hydrateRequests(
            DB::table('dcs_document_requests')->whereIn('id', $requestIds)->get()
        )->keyBy(fn ($d) => (int) $d->id);

        $drfIds = $docs->map(fn ($d) => $d->documentRequestForm->id ?? null)->filter()->values()->all();
        $drfOffices = $drfIds
            ? DB::table('dcs_drf_offices as d')
                ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office') . ' as o', 'o.id', '=', 'd.office_id')
                ->whereIn('d.document_request_form_id', $drfIds)
                ->get(['d.document_request_form_id', 'o.office_name'])
                ->groupBy('document_request_form_id')
            : collect();

        $dcnIds = $docs->map(fn ($d) => $d->documentChangeNotice->id ?? null)->filter()->values()->all();
        $dcnOffices = $dcnIds
            ? DB::table('dcs_dcn_offices as d')
                ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office') . ' as o', 'o.id', '=', 'd.office_id')
                ->whereIn('d.dcn_id', $dcnIds)
                ->get(['d.dcn_id', 'o.office_name'])
                ->groupBy('dcn_id')
            : collect();

        foreach ($docs as $doc) {
            if ($doc->documentRequestForm) {
                $doc->documentRequestForm->offices = $drfOffices->get($doc->documentRequestForm->id, collect());
            }
            if ($doc->documentChangeNotice) {
                $doc->documentChangeNotice->offices = $dcnOffices->get($doc->documentChangeNotice->id, collect());
            }
        }

        $lookups = [
            'versions' => DB::table('dcs_version_type')->pluck('version_name', 'id'),
            'approvals' => DB::table('dcs_approval_body')->pluck('approval_name', 'id'),
            'colleges' => DB::table('dcs_colleges')->pluck('college_name', 'id'),
            'programs' => DB::table('dcs_programs')->pluck('program_name', 'id'),
            'semesters' => DB::table('dcs_semesters')->pluck('semester_name', 'id'),
            'years' => DB::table('dcs_school_years')->pluck('school_year', 'id'),
            'creators' => collect(),
        ];

        $creatorIds = $mls->pluck('request_created_by')->merge($mls->pluck('created_by'))->filter()->unique()->all();
        if ($creatorIds) {
            $accDetailsTbl = self::hasTableCached('sys_account_details') ? 'sys_account_details' : 'account_details';
            $lookups['creators'] = DB::table($accDetailsTbl)
                ->whereIn('account_id', $creatorIds)
                ->get()
                ->mapWithKeys(fn ($d) => [(int) $d->account_id => trim($d->first_name . ' ' . $d->last_name)]);
        }

        $revisions = [];
        foreach ($mls as $ml) {
            $doc = $docs->get((int) $ml->request_id);
            $isTip = (int) $ml->request_id === $tipRequestId;
            $rev = self::buildHistoryRevision($ml, $doc, $lookups, $isTip);
            $rev['is_latest'] = $isTip;
            $rev['revision_status'] = strtolower(trim((string) ($ml->revision_status ?? 'latest')));
            $revisions[] = $rev;
        }

        $lineageDocNos = $mls->pluck('doc_no')->filter()->unique()->values()->all();

        $noiseKeys = ['revise_no', 'registered_at', 'registered_by'];
        $summaryKeys = ['doc_type', 'sub_type', 'originator', 'effectivity', 'pages', 'purpose', 'deadline', 'drf_no', 'dcn_no'];

        for ($i = 0; $i < count($revisions); $i++) {
            $older = $revisions[$i + 1] ?? null;
            $changes = [];
            foreach ($revisions[$i]['sections'] as $s => $section) {
                $olderRows = [];
                if ($older) {
                    foreach ($older['sections'] as $os) {
                        if ($os['key'] === $section['key']) {
                            foreach ($os['rows'] as $or) {
                                $olderRows[$or['key']] = $or;
                            }
                        }
                    }
                }
                $sectionChanged = false;
                foreach ($section['rows'] as $r => $row) {
                    $prev = $olderRows[$row['key']] ?? null;
                    $isChanged = $older !== null
                        && ($prev === null || ($prev['compare'] ?? '') !== ($row['compare'] ?? ''));
                    $revisions[$i]['sections'][$s]['rows'][$r]['changed'] = $isChanged;
                    $revisions[$i]['sections'][$s]['rows'][$r]['previous'] = $isChanged
                        ? ($prev['value'] ?? '—')
                        : null;
                    if ($isChanged && !in_array($row['key'], $noiseKeys, true)) {
                        $changes[] = $revisions[$i]['sections'][$s]['rows'][$r];
                        $sectionChanged = true;
                    }
                }
                $revisions[$i]['sections'][$s]['changed'] = $sectionChanged;
                if (($section['key'] ?? '') === 'syllabi') {
                    $revisions[$i]['sections'][$s]['table'] = self::hstSyllabiTableFromRows(
                        $revisions[$i]['sections'][$s]['rows']
                    );
                }
            }
            $revisions[$i]['is_initial'] = $older === null;
            $revisions[$i]['changes'] = $changes;
            $revisions[$i]['changed_count'] = count($changes);
            $revisions[$i]['summary'] = self::hstPickRows($revisions[$i]['sections'], $summaryKeys);
        }

        return [
            'docNo' => $docNo,
            'docTitle' => $mls->first()->doc_title ?: $docNo,
            'lineageDocNos' => $lineageDocNos,
            'revisions' => $revisions,
        ];
    }

    /**
     * Helper used for review compare.
     */
    public static function reviewCompare(string $docNo, ?int $leftId = null, ?int $rightId = null, ?string $extractTab = null): array
    {
        $empty = [
            'docNo' => trim($docNo),
            'docTitle' => '',
            'options' => [],
            'pair_options' => [],
            'prior_options' => [],
            'left_id' => null,
            'right_id' => null,
            'latest_id' => null,
            'latest_revise_no' => null,
            'tabs' => [],
            'pairs' => [],
            'can_compare' => false,
            'can_view' => false,
            'error' => null,
            'left_label' => 'Older revision',
            'right_label' => 'Newer revision',
        ];

        $docNo = trim($docNo);
        if ($docNo === '' || strcasecmp($docNo, 'N/A') === 0) {
            return array_merge($empty, ['error' => 'no_doc_no']);
        }

        $authUser = \Illuminate\Support\Facades\Auth::user();
        $scopeKey = 'u' . (int) ($authUser?->id ?? 0)
            . '_o' . (int) ($authUser?->office_id ?? 0);
        $historyCacheKey = 'dcs.review.history.' . $scopeKey . '.' . md5($docNo);
        $history = \Illuminate\Support\Facades\Cache::get($historyCacheKey);
        if (!is_array($history)) {
            if (!DB::table('dcs_masterlist_registration')->where('doc_no', $docNo)->exists()) {
                return array_merge($empty, ['error' => 'not_found']);
            }
            $history = self::history($docNo);
            \Illuminate\Support\Facades\Cache::put($historyCacheKey, $history, now()->addSeconds(60));
        }
        $revs = array_values(array_filter($history['revisions'], function ($rev) {
            $status = strtolower(trim((string) ($rev['revision_status'] ?? 'latest')));

            return $status === '' || $status === 'latest' || $status === 'obsolete';
        }));
        $byId = [];
        foreach ($revs as $rev) {
            $byId[(int) $rev['id']] = $rev;
        }

        $options = [];
        foreach ($revs as $rev) {
            $label = 'Rev ' . $rev['revise_no'];
            if (!empty($rev['is_latest'])) {
                $label .= ' · current';
            }
            if (!empty($rev['doc_no']) && $rev['doc_no'] !== $history['docNo']) {
                $label .= ' · ' . $rev['doc_no'];
            }
            $options[] = [
                'id' => (int) $rev['id'],
                'revise_no' => (int) $rev['revise_no'],
                'is_latest' => (bool) $rev['is_latest'],
                'doc_no' => $rev['doc_no'] ?? null,
                'created_label' => $rev['created_label'] ?? '',
                'label' => $label,
            ];
        }

        $latest = $revs[0] ?? null;
        $latestId = $latest ? (int) $latest['id'] : null;

        // Ascending by revise_no → consecutive neighbors (0→1, 3→5 when 4 missing, …).
        $asc = array_values(array_reverse($revs));
        $pairOptions = [];
        for ($i = 0; $i < count($asc) - 1; $i++) {
            $older = $asc[$i];
            $newer = $asc[$i + 1];
            $pairOptions[] = [
                'left_id' => (int) $older['id'],
                'right_id' => (int) $newer['id'],
                'left_rev' => (int) $older['revise_no'],
                'right_rev' => (int) $newer['revise_no'],
                'label' => 'Rev ' . (int) $older['revise_no'] . ' → Rev ' . (int) $newer['revise_no'],
                'key' => (int) $older['id'] . ':' . (int) $newer['id'],
            ];
        }

        $base = [
            'docNo' => $history['docNo'],
            'docTitle' => $history['docTitle'],
            'options' => $options,
            'pair_options' => $pairOptions,
            'prior_options' => [],
            'left_id' => null,
            'right_id' => null,
            'latest_id' => $latestId,
            'latest_revise_no' => $latest ? (int) $latest['revise_no'] : null,
            'tabs' => [],
            'pairs' => [],
            'can_compare' => false,
            'can_view' => false,
            'error' => null,
            'left_label' => 'Older revision',
            'right_label' => 'Newer revision',
        ];

        if (!$latest) {
            return array_merge($base, ['error' => 'not_found']);
        }

        if (count($revs) < 2) {
            $pair = self::reviewPairSection(null, $byId[$latestId], 'masterlist');
            $hasScan = !empty($pair['right_scan']['url']);

            return array_merge($base, [
                'right_id' => $latestId,
                'tabs' => $hasScan ? [['key' => 'masterlist', 'label' => 'Masterlist']] : [],
                'pairs' => $hasScan ? ['masterlist' => $pair] : [],
                'can_view' => $hasScan,
                'can_compare' => false,
                'right_label' => 'Rev ' . (int) $latest['revise_no'] . ( !empty($latest['is_latest']) ? ' · current' : ''),
                'error' => $hasScan ? null : 'need_scan',
            ]);
        }

        $resolved = self::resolveRevisionPair($asc, $byId, $pairOptions, $leftId, $rightId);
        $left = $resolved['left'];
        $right = $resolved['right'];

        $leftLabel = 'Rev ' . (int) $left['revise_no']
            . (!empty($left['doc_no']) && $left['doc_no'] !== $history['docNo'] ? ' · ' . $left['doc_no'] : '')
            . ' · older';
        $rightLabel = 'Rev ' . (int) $right['revise_no']
            . (!empty($right['is_latest']) ? ' · current' : '')
            . ' · newer';

        $pair = self::reviewPairSection($left, $right, 'masterlist');
        $pair['left_scan'] = self::reviewScanOrFamily($pair['left_scan'], $left, $history['revisions']);
        $pair['right_scan'] = self::reviewScanOrFamily($pair['right_scan'], $right, $history['revisions']);
        $leftHasScan = !empty($pair['left_scan']['url']);
        $rightHasScan = !empty($pair['right_scan']['url']);
        $hasScan = $leftHasScan || $rightHasScan;
        $bothPdf = !empty($pair['left_scan']['is_pdf']) && !empty($pair['right_scan']['is_pdf'])
            && $leftHasScan && $rightHasScan;

        $newerOptions = [];
        foreach ($pairOptions as $po) {
            $newerOptions[] = [
                'id' => $po['right_id'],
                'left_id' => $po['left_id'],
                'revise_no' => $po['right_rev'],
                'label' => 'Rev ' . $po['right_rev'] . ($po['right_id'] === $latestId ? ' · current' : ''),
                'pair_label' => $po['label'],
            ];
        }

        $pairKey = (int) $left['id'] . ':' . (int) $right['id'];
        $isConsecutive = false;
        foreach ($pairOptions as $po) {
            if (($po['key'] ?? '') === $pairKey) {
                $isConsecutive = true;
                break;
            }
        }

        return [
            'docNo' => $history['docNo'],
            'docTitle' => $history['docTitle'],
            'options' => $options,
            'pair_options' => $pairOptions,
            'prior_options' => $newerOptions,
            'left_id' => (int) $left['id'],
            'right_id' => (int) $right['id'],
            'latest_id' => $latestId,
            'latest_revise_no' => (int) $latest['revise_no'],
            'tabs' => $hasScan ? [['key' => 'masterlist', 'label' => 'Masterlist']] : [],
            'pairs' => $hasScan ? ['masterlist' => $pair] : [],
            'can_compare' => $bothPdf,
            'can_view' => $hasScan,
            'is_consecutive_pair' => $isConsecutive,
            'pair_key' => $pairKey,
            'error' => $resolved['error'] ?? ($hasScan ? null : 'need_scan'),
            'left_label' => $leftLabel,
            'right_label' => $rightLabel,
        ];
    }

    /**
     * Resolve any two revisions for compare. Prefers the requested IDs (auto-swaps
     * so left is older), then nearest neighbor, then the tip consecutive pair.
     * @param  list<array<string,mixed>>  $asc  Revisions ascending by revise_no
     * @param  array<int,array<string,mixed>>  $byId
     * @param  list<array{left_id:int,right_id:int,left_rev:int,right_rev:int,label:string,key:string}>  $pairOptions
     * @return array{left:array<string,mixed>,right:array<string,mixed>,error:?string}
     */
    private static function resolveRevisionPair(
        array $asc,
        array $byId,
        array $pairOptions,
        ?int $leftId,
        ?int $rightId
    ): array {
        $fallback = $pairOptions !== []
            ? $pairOptions[count($pairOptions) - 1]
            : null;

        $left = ($leftId && isset($byId[$leftId])) ? $byId[$leftId] : null;
        $right = ($rightId && isset($byId[$rightId])) ? $byId[$rightId] : null;

        if ($left && $right && (int) $left['id'] === (int) $right['id']) {
            if ($fallback) {
                return [
                    'left' => $byId[(int) $fallback['left_id']],
                    'right' => $byId[(int) $fallback['right_id']],
                    'error' => null,
                ];
            }

            return ['left' => $left, 'right' => $right, 'error' => 'same_revision'];
        }

        if ($left && $right) {
            if (! self::reviewRevIsOlder($left, $right)) {
                [$left, $right] = [$right, $left];
            }

            return ['left' => $left, 'right' => $right, 'error' => null];
        }

        // Only newer chosen → pair with nearest older revision.
        if ($right && ! $left) {
            $idx = null;
            foreach ($asc as $i => $rev) {
                if ((int) $rev['id'] === (int) $right['id']) {
                    $idx = $i;
                    break;
                }
            }
            if ($idx !== null && $idx > 0) {
                return ['left' => $asc[$idx - 1], 'right' => $right, 'error' => null];
            }
            if ($fallback && (int) $fallback['right_id'] === (int) $right['id']) {
                return [
                    'left' => $byId[(int) $fallback['left_id']],
                    'right' => $right,
                    'error' => null,
                ];
            }
        }

        // Only older chosen → pair with nearest newer revision.
        if ($left && ! $right) {
            $idx = null;
            foreach ($asc as $i => $rev) {
                if ((int) $rev['id'] === (int) $left['id']) {
                    $idx = $i;
                    break;
                }
            }
            if ($idx !== null && $idx < count($asc) - 1) {
                return ['left' => $left, 'right' => $asc[$idx + 1], 'error' => null];
            }
        }

        if ($fallback) {
            return [
                'left' => $byId[(int) $fallback['left_id']],
                'right' => $byId[(int) $fallback['right_id']],
                'error' => null,
            ];
        }

        return [
            'left' => $asc[0],
            'right' => $asc[count($asc) - 1],
            'error' => null,
        ];
    }

    /**
     * Helper used for review rev is older.
     */
    private static function reviewRevIsOlder(array $left, array $right): bool
    {
        $leftRev = (int) ($left['revise_no'] ?? 0);
        $rightRev = (int) ($right['revise_no'] ?? 0);
        if ($leftRev !== $rightRev) {
            return $leftRev < $rightRev;
        }

        return strcmp((string) ($left['created_at'] ?? ''), (string) ($right['created_at'] ?? '')) <= 0;
    }

    /**
     * Helper used for review pair section.
     */
    private static function reviewPairSection(?array $left, ?array $right, string $key): array
    {
        $leftSection = self::reviewSectionByKey($left, $key);
        $rightSection = self::reviewSectionByKey($right, $key);
        $skip = ['scanned_ml', 'drf_scan', 'dcn_scan', 'dist_scan', 'ret_scan'];

        $rows = [];
        if ($key !== 'syllabi') {
            $leftMap = self::reviewRowMap($leftSection);
            $rightMap = self::reviewRowMap($rightSection);
            $order = [];
            foreach (array_merge(array_keys($leftMap), array_keys($rightMap)) as $rowKey) {
                if (in_array($rowKey, $skip, true) || isset($order[$rowKey])) {
                    continue;
                }
                $order[$rowKey] = true;
            }
            foreach (array_keys($order) as $rowKey) {
                $l = $leftMap[$rowKey] ?? null;
                $r = $rightMap[$rowKey] ?? null;
                if (($l['kind'] ?? $r['kind'] ?? '') === 'offices' || in_array($rowKey, ['sources', 'drf_offices', 'dcn_offices', 'dist_offices', 'ret_offices'], true)) {
                    $rows[] = self::reviewOfficePair($l, $r);
                    continue;
                }
                $leftVal = $l['value'] ?? '—';
                $rightVal = $r['value'] ?? '—';
                $rows[] = array_merge(self::reviewInlineDiff($leftVal, $rightVal), [
                    'key' => $rowKey,
                    'label' => $l['label'] ?? $r['label'] ?? $rowKey,
                ]);
            }
        }

        $syllabi = null;
        if ($key === 'syllabi') {
            $leftTable = $leftSection['table'] ?? self::hstSyllabiTableFromRows($leftSection['rows'] ?? []);
            $rightTable = $rightSection['table'] ?? self::hstSyllabiTableFromRows($rightSection['rows'] ?? []);
            $meta = [];
            $leftMeta = self::reviewRowMap(['rows' => $leftTable['meta'] ?? []]);
            $rightMeta = self::reviewRowMap(['rows' => $rightTable['meta'] ?? []]);
            foreach (['syl_college', 'syl_program', 'syl_sem', 'syl_sy'] as $metaKey) {
                if (!isset($leftMeta[$metaKey]) && !isset($rightMeta[$metaKey])) {
                    continue;
                }
                $l = $leftMeta[$metaKey] ?? null;
                $r = $rightMeta[$metaKey] ?? null;
                $meta[] = array_merge(self::reviewInlineDiff($l['value'] ?? '—', $r['value'] ?? '—'), [
                    'key' => $metaKey,
                    'label' => $l['label'] ?? $r['label'] ?? $metaKey,
                ]);
            }

            $fields = ['course', 'avail', 'copies', 'pages', 'received', 'faculty', 'drf'];
            $leftCourses = [];
            foreach ($leftTable['courses'] ?? [] as $course) {
                $name = $course['course']['compare'] ?? mb_strtolower($course['course']['value'] ?? '');
                $leftCourses[$name !== '' ? $name : uniqid('l.', true)] = $course;
            }
            $rightCourses = [];
            foreach ($rightTable['courses'] ?? [] as $course) {
                $name = $course['course']['compare'] ?? mb_strtolower($course['course']['value'] ?? '');
                $rightCourses[$name !== '' ? $name : uniqid('r.', true)] = $course;
            }
            $names = array_unique(array_merge(array_keys($leftCourses), array_keys($rightCourses)));
            $courses = [];
            foreach ($names as $name) {
                $lc = $leftCourses[$name] ?? null;
                $rc = $rightCourses[$name] ?? null;
                $cells = [];
                $rowStatus = 'same';
                foreach ($fields as $field) {
                    $diff = self::reviewInlineDiff($lc[$field]['value'] ?? '—', $rc[$field]['value'] ?? '—');
                    $cells[$field] = $diff;
                    if ($diff['status'] !== 'same' && $rowStatus === 'same') {
                        $rowStatus = $diff['status'];
                    } elseif ($diff['status'] !== 'same' && $diff['status'] !== $rowStatus) {
                        $rowStatus = 'changed';
                    }
                }
                $courses[] = ['status' => $rowStatus, 'cells' => $cells];
            }
            $syllabi = ['meta' => $meta, 'courses' => $courses];
        }

        $leftScan = self::reviewScanPayload($leftSection);
        $rightScan = self::reviewScanPayload($rightSection);
        $textDiff = self::reviewScanDiff($leftScan, $rightScan);

        return [
            'title' => $leftSection['title'] ?? $rightSection['title'] ?? ucfirst($key),
            'rows' => $rows,
            'syllabi' => $syllabi,
            'left_scan' => $leftScan,
            'right_scan' => $rightScan,
            'text_diff' => $textDiff,
            'scan_status' => $textDiff['status'] ?? 'none',
        ];
    }

    /**
     * Helper used for review section by key.
     */
    private static function reviewSectionByKey(?array $rev, string $key): ?array
    {
        if (!$rev) {
            return null;
        }
        foreach ($rev['sections'] as $section) {
            if (($section['key'] ?? '') === $key) {
                return $section;
            }
        }

        return null;
    }

    /**
     * Helper used for review row map.
     */
    private static function reviewRowMap(?array $section): array
    {
        $map = [];
        foreach ($section['rows'] ?? [] as $row) {
            $map[$row['key']] = $row;
        }

        return $map;
    }

    /**
     * Helper used for review office pair.
     */
    private static function reviewOfficePair(?array $left, ?array $right): array
    {
        $leftMap = self::reviewOfficeItemMap($left);
        $rightMap = self::reviewOfficeItemMap($right);
        $withCopies = (bool) ($left['with_copies'] ?? $right['with_copies'] ?? false);
        if (!$withCopies) {
            foreach (array_merge($leftMap, $rightMap) as $item) {
                if (($item['copies'] ?? null) !== null) {
                    $withCopies = true;
                    break;
                }
            }
        }

        $names = array_unique(array_merge(array_keys($leftMap), array_keys($rightMap)));
        sort($names, SORT_NATURAL | SORT_FLAG_CASE);

        $offices = [];
        $status = 'same';
        foreach ($names as $key) {
            $l = $leftMap[$key] ?? null;
            $r = $rightMap[$key] ?? null;
            $name = $l['name'] ?? $r['name'] ?? $key;
            $leftCopies = $l['copies'] ?? null;
            $rightCopies = $r['copies'] ?? null;
            $leftPresent = $l !== null;
            $rightPresent = $r !== null;

            if ($leftPresent && $rightPresent) {
                if ($withCopies && (string) $leftCopies !== (string) $rightCopies) {
                    $rowStatus = 'changed';
                    $leftHtml = '<span class="drr-chg">' . e((string) $leftCopies) . '</span>';
                    $rightHtml = '<span class="drr-chg">' . e((string) $rightCopies) . '</span>';
                } else {
                    $rowStatus = 'same';
                    $leftHtml = $withCopies ? e((string) ($leftCopies ?? '1')) : 'Present';
                    $rightHtml = $withCopies ? e((string) ($rightCopies ?? '1')) : 'Present';
                }
            } elseif ($leftPresent) {
                $rowStatus = 'removed';
                $leftHtml = $withCopies
                    ? '<span class="drr-del">' . e((string) ($leftCopies ?? '1')) . '</span>'
                    : '<span class="drr-del">Present</span>';
                $rightHtml = '<span class="drr-del">Removed</span>';
            } else {
                $rowStatus = 'added';
                $leftHtml = '—';
                $rightHtml = $withCopies
                    ? '<span class="drr-ins">' . e((string) ($rightCopies ?? '1')) . '</span>'
                    : '<span class="drr-ins">Present</span>';
            }

            if ($rowStatus !== 'same' && $status === 'same') {
                $status = $rowStatus;
            } elseif ($rowStatus !== 'same' && $rowStatus !== $status) {
                $status = 'changed';
            }

            $offices[] = [
                'name' => $name,
                'status' => $rowStatus,
                'left_html' => $leftHtml,
                'right_html' => $rightHtml,
            ];
        }

        return [
            'key' => $left['key'] ?? $right['key'] ?? 'offices',
            'label' => $left['label'] ?? $right['label'] ?? 'Offices',
            'kind' => 'offices',
            'with_copies' => $withCopies,
            'status' => $status,
            'offices' => $offices,
            'left_html' => '',
            'right_html' => '',
        ];
    }

    /**
     * Helper used for review office item map.
     */
    private static function reviewOfficeItemMap(?array $row): array
    {
        if (!$row) {
            return [];
        }

        $map = [];
        foreach ($row['items'] ?? [] as $item) {
            $name = trim((string) ($item['name'] ?? ''));
            if ($name === '') {
                continue;
            }
            $map[mb_strtolower($name)] = [
                'name' => $name,
                'copies' => $item['copies'] ?? null,
            ];
        }
        if ($map !== []) {
            return $map;
        }

        $value = trim((string) ($row['value'] ?? ''));
        if ($value === '' || $value === '—') {
            return [];
        }

        foreach (preg_split('/\s*,\s*/', $value) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $copies = null;
            $name = $part;
            if (preg_match('/^(.*)\s+\((\d+)\)\s*$/u', $part, $match)) {
                $name = trim($match[1]);
                $copies = $match[2];
            }
            if ($name === '') {
                continue;
            }
            $map[mb_strtolower($name)] = [
                'name' => $name,
                'copies' => $copies,
            ];
        }

        return $map;
    }

    /**
     * Use this revision's PDF. When the latest row has no file, use the superseded
     * copy of the same revision number that still has one.
     *
     * DEBUG: missing/wrong scan path → check upload/naming here.
     * @param  list<array<string, mixed>>  $revisions
     */
    private static function reviewScanOrFamily(array $scan, array $rev, array $revisions): array
    {
        if (! empty($scan['url'])) {
            return $scan;
        }

        $reviseNo = (int) ($rev['revise_no'] ?? -1);
        $docNo = strtolower(trim((string) ($rev['doc_no'] ?? '')));
        foreach ($revisions as $candidate) {
            if ((int) ($candidate['revise_no'] ?? -1) !== $reviseNo) {
                continue;
            }
            $candidateNo = strtolower(trim((string) ($candidate['doc_no'] ?? '')));
            if ($docNo !== '' && $candidateNo !== '' && $candidateNo !== $docNo) {
                continue;
            }
            $payload = self::reviewScanPayload(self::reviewSectionByKey($candidate, 'masterlist'));
            if (! empty($payload['url'])) {
                return $payload;
            }
            if (empty($scan['path']) && ! empty($payload['path'])) {
                $scan = $payload;
            }
        }

        if (! empty($scan['path']) && empty($scan['url'])) {
            $scan['missing'] = true;
        }

        return $scan;
    }

    /**
     * Helper used for review scan payload.
     */
    private static function reviewScanPayload(?array $section): array
    {
        $path = $section['scan_path'] ?? null;
        $url = $section['scan_url'] ?? null;
        $ext = $path ? strtolower(pathinfo($path, PATHINFO_EXTENSION)) : '';

        return [
            'path' => $path,
            'url' => $url,
            'name' => $path ? basename($path) : null,
            'is_pdf' => $ext === 'pdf',
            'text' => '',
            'has_text' => false,
        ];
    }

    /**
     * Helper used for review scan diff.
     */
    private static function reviewScanDiff(array $leftScan, array $rightScan): array
    {
        $leftHas = (bool) ($leftScan['url'] ?? null);
        $rightHas = (bool) ($rightScan['url'] ?? null);
        $leftText = (string) ($leftScan['text'] ?? '');
        $rightText = (string) ($rightScan['text'] ?? '');

        if (!$leftHas && !$rightHas) {
            return [
                'status' => 'none',
                'left_html' => '',
                'right_html' => '',
                'has_text' => false,
                'note' => null,
            ];
        }

        if ($leftText !== '' || $rightText !== '') {
            $diff = self::reviewLineDiff($leftText, $rightText);
            $diff['has_text'] = true;
            $diff['note'] = null;

            return $diff;
        }

        $status = 'same';
        if ($leftHas && !$rightHas) {
            $status = 'removed';
        } elseif (!$leftHas && $rightHas) {
            $status = 'added';
        } elseif (($leftScan['path'] ?? '') !== ($rightScan['path'] ?? '')) {
            $status = 'changed';
        }

        return [
            'status' => $status,
            'left_html' => '',
            'right_html' => '',
            'has_text' => false,
            'note' => 'No extractable text on these scans. Only file presence could be compared.',
        ];
    }

    /**
     * Helper used for review line diff.
     */
    private static function reviewLineDiff(string $old, string $new): array
    {
        $oldLines = preg_split("/\r\n|\r|\n/", $old) ?: [];
        $newLines = preg_split("/\r\n|\r|\n/", $new) ?: [];
        $oldLines = array_slice($oldLines, 0, 250);
        $newLines = array_slice($newLines, 0, 250);

        if (implode("\n", $oldLines) === implode("\n", $newLines)) {
            $html = e($old !== '' ? $old : '—');

            return [
                'status' => 'same',
                'left_html' => $html,
                'right_html' => $html,
            ];
        }

        $ops = self::reviewLcsOps($oldLines, $newLines);
        $left = '';
        $right = '';
        foreach ($ops as $op) {
            $line = (string) $op['t'];
            if ($op['k'] === 'eq') {
                $left .= e($line) . "\n";
                $right .= e($line) . "\n";
            } elseif ($op['k'] === 'del') {
                $left .= '<span class="drr-del">' . e($line) . "</span>\n";
            } else {
                $right .= '<span class="drr-ins">' . e($line) . "</span>\n";
            }
        }

        $status = 'changed';
        if (trim($old) === '') {
            $status = 'added';
        } elseif (trim($new) === '') {
            $status = 'removed';
        }

        return [
            'status' => $status,
            'left_html' => rtrim($left),
            'right_html' => rtrim($right),
        ];
    }

    /**
     * Helper used for review inline diff.
     */
    private static function reviewInlineDiff(string $old, string $new): array
    {
        $oldPlain = $old === '—' ? '' : $old;
        $newPlain = $new === '—' ? '' : $new;

        if ($oldPlain === $newPlain) {
            $safe = e($old !== '' ? $old : '—');

            return [
                'status' => 'same',
                'left_html' => $safe,
                'right_html' => $safe,
                'left' => $old !== '' ? $old : '—',
                'right' => $new !== '' ? $new : '—',
            ];
        }

        if ($oldPlain === '' && $newPlain !== '') {
            return [
                'status' => 'added',
                'left_html' => '—',
                'right_html' => '<span class="drr-ins">' . e($new) . '</span>',
                'left' => '—',
                'right' => $new,
            ];
        }

        if ($newPlain === '' && $oldPlain !== '') {
            return [
                'status' => 'removed',
                'left_html' => '<span class="drr-del">' . e($old) . '</span>',
                'right_html' => '—',
                'left' => $old,
                'right' => '—',
            ];
        }

        [$leftHtml, $rightHtml] = self::reviewTokenDiffHtml($oldPlain, $newPlain);

        return [
            'status' => 'changed',
            'left_html' => $leftHtml,
            'right_html' => $rightHtml,
            'left' => $old,
            'right' => $new,
        ];
    }

    /**
     * Helper used for review token diff html.
     */
    private static function reviewTokenDiffHtml(string $old, string $new): array
    {
        $a = self::reviewTokens($old);
        $b = self::reviewTokens($new);
        $a = array_slice($a, 0, 800);
        $b = array_slice($b, 0, 800);
        $ops = self::reviewLcsOps($a, $b);

        $left = '';
        $right = '';
        foreach ($ops as $op) {
            $token = e($op['t']);
            if ($op['k'] === 'eq') {
                $left .= $token;
                $right .= $token;
            } elseif ($op['k'] === 'del') {
                $left .= '<span class="drr-del">' . $token . '</span>';
            } else {
                $right .= '<span class="drr-ins">' . $token . '</span>';
            }
        }

        return [trim($left), trim($right)];
    }

    /**
     * Helper used for review tokens.
     */
    private static function reviewTokens(string $text): array
    {
        $parts = preg_split('/(\s+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE);

        return array_values(array_filter($parts === false ? [] : $parts, fn ($part) => $part !== ''));
    }

    /**
     * Helper used for review lcs ops.
     */
    private static function reviewLcsOps(array $a, array $b): array
    {
        $n = count($a);
        $m = count($b);
        $dp = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = 1; $i <= $n; $i++) {
            for ($j = 1; $j <= $m; $j++) {
                $dp[$i][$j] = $a[$i - 1] === $b[$j - 1]
                    ? $dp[$i - 1][$j - 1] + 1
                    : max($dp[$i - 1][$j], $dp[$i][$j - 1]);
            }
        }

        $ops = [];
        $i = $n;
        $j = $m;
        while ($i > 0 || $j > 0) {
            if ($i > 0 && $j > 0 && $a[$i - 1] === $b[$j - 1]) {
                $ops[] = ['k' => 'eq', 't' => $a[$i - 1]];
                $i--;
                $j--;
            } elseif ($j > 0 && ($i === 0 || $dp[$i][$j - 1] >= $dp[$i - 1][$j])) {
                $ops[] = ['k' => 'ins', 't' => $b[$j - 1]];
                $j--;
            } else {
                $ops[] = ['k' => 'del', 't' => $a[$i - 1]];
                $i--;
            }
        }

        return array_reverse($ops);
    }

    /**
     * Helper used for hst row.
     */
    private static function hstRow(string $key, string $label, mixed $value, array $extra = []): array
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') {
            $text = '—';
        }

        return array_merge([
            'key' => $key,
            'label' => $label,
            'value' => $text,
            'compare' => mb_strtolower($text === '—' ? '' : $text),
        ], $extra);
    }

    /**
     * Helper used for hst date.
     */
    private static function hstDate(mixed $val): string
    {
        return self::formatSmartDate($val, '—');
    }

    /**
     * Helper used for hst date time.
     */
    private static function hstDateTime(mixed $val): string
    {
        return $val ? Carbon::parse($val)->format('M d, Y · h:i A') : '—';
    }

    /**
     * Helper used for hst time.
     */
    private static function hstTime(mixed $val): string
    {
        return $val ? Carbon::parse($val)->format('h:i A') : '—';
    }

    /**
     * Helper used for hst file.
     */
    private static function hstFile(mixed $path): string
    {
        return $path ? basename((string) $path) : '—';
    }

    /**
     * Helper used for hst office items.
     */
    private static function hstOfficeItems($rows, bool $withCopies = false): array
    {
        if (!$rows || (method_exists($rows, 'isEmpty') && $rows->isEmpty())) {
            return [];
        }

        $items = [];
        foreach (collect($rows) as $row) {
            $name = trim((string) ($row->office->office_name ?? $row->office_name ?? ''));
            if ($name === '') {
                continue;
            }
            $key = mb_strtolower($name);
            $items[$key] = [
                'name' => $name,
                'copies' => $withCopies ? (string) max(1, (int) ($row->copies ?? 1)) : null,
            ];
        }

        return array_values($items);
    }

    /**
     * Helper used for hst office row.
     */
    private static function hstOfficeRow(string $key, string $label, $rows, bool $withCopies = false): array
    {
        $items = self::hstOfficeItems($rows, $withCopies);
        $value = $items === []
            ? '—'
            : collect($items)->map(function ($item) {
                return $item['copies'] !== null ? $item['name'] . ' (' . $item['copies'] . ')' : $item['name'];
            })->implode(', ');

        return self::hstRow($key, $label, $value, [
            'kind' => 'offices',
            'items' => $items,
            'with_copies' => $withCopies,
        ]);
    }

    /**
     * Helper used for hst filled rows.
     */
    private static function hstFilledRows(array $rows): array
    {
        return array_values(array_filter($rows, function ($row) {
            $value = trim((string) ($row['value'] ?? ''));

            return $value !== '' && $value !== '—';
        }));
    }

    /**
     * Helper used for hst scan meta.
     */
    private static function hstScanMeta(?string $path): array
    {
        $path = $path ? trim($path) : '';
        if ($path === '') {
            return ['scan_path' => null, 'scan_url' => null];
        }

        return [
            'scan_path' => $path,
            'scan_url' => self::scanUrl($path),
        ];
    }

    /**
     * Helper used for hst push section.
     */
    private static function hstPushSection(array &$sections, string $key, string $title, array $rows, array $extra = []): void
    {
        $rows = self::hstFilledRows($rows);
        if ($rows === [] && empty($extra['scan_path'])) {
            return;
        }

        $sections[] = array_merge([
            'key' => $key,
            'title' => $title,
            'rows' => $rows,
            'scan_path' => null,
            'scan_url' => null,
        ], $extra);
    }

    /**
     * Builds or formats data for build history revision.
     */
    private static function buildHistoryRevision(object $ml, ?object $doc, array $lookups, bool $isLatestFlag): array
    {
        $isLatest = ($ml->revision_status ?? '') === 'latest'
            || (($ml->revision_status ?? null) === null && $isLatestFlag);

        $mlHydrated = $doc->masterlistRegistration ?? $ml;
        $drf = $doc->documentRequestForm ?? null;
        $dcn = $doc->documentChangeNotice ?? null;
        $dist = $doc->documentDistribution ?? null;
        $ret = $doc->documentRetrieval ?? null;
        $approvals = $doc->approvalRecords ?? collect();
        $syllabi = $doc->syllabi ?? collect();

        $versionId = $ml->request_version_id ?? $doc->version_id ?? null;
        $creatorId = $ml->request_created_by ?? $ml->created_by ?? null;

        $sections = [];

        self::hstPushSection($sections, 'masterlist', 'Masterlist', [
            self::hstRow('title', 'Title', $ml->doc_title),
            self::hstRow('doc_type', 'Document type', $doc->docType->doc_type_name ?? null),
            self::hstRow('sub_type', 'Sub type', $doc->subType->doc_type_name ?? null),
            self::hstRow('version', 'Version', $lookups['versions'][$versionId] ?? null),
            self::hstRow('revise_no', 'Revision no.', $ml->revise_no === null ? null : (string) $ml->revise_no),
            self::hstRow('registered_at', 'Registered', self::hstDateTime($ml->request_created_at ?? $ml->created_at)),
            self::hstRow('registered_by', 'Registered by', $lookups['creators'][(int) $creatorId] ?? null),
            self::hstRow('originator', 'Originator', $ml->originator_name ?? ($mlHydrated->originator_name ?? null)),
            self::hstOfficeRow('sources', 'Source offices', $mlHydrated->sourceOffices ?? collect()),
            self::hstRow('effectivity', 'Effectivity', self::formatSmartDate($ml->effectivity_date, '—')),
            self::hstRow('deadline', 'Deadline', $ml->deadline ? self::formatSmartDate($ml->deadline) : 'N/A'),
            self::hstRow('pages', 'Pages', $ml->no_pages === null ? null : (string) $ml->no_pages),
            self::hstRow('receipt_date', 'Date received', self::hstDate($ml->doc_receipt_date)),
            self::hstRow('receipt_time', 'Time received', self::hstTime($ml->doc_receipt_time)),
            self::hstRow('reg_date', 'Date registered', self::hstDate($ml->doc_registered_date)),
            self::hstRow('reg_time', 'Time registered', self::hstTime($ml->doc_registered_time)),
            self::hstRow('time_spent', 'Time spent', $ml->time_spent === null ? null : (string) $ml->time_spent),
            self::hstRow('related', 'Related documents', collect($mlHydrated->relatedList ?? [])
                ->map(fn ($r) => trim(($r->doc_title ?? '') . ($r->doc_no ? ' (' . $r->doc_no . ')' : '')))
                ->filter()
                ->unique()
                ->implode(', ')),
            self::hstRow('scanned_ml', 'Scanned masterlist', self::hstFile($ml->scanned_masterlist)),
        ], self::hstScanMeta($ml->scanned_masterlist));

        if ($drf) {
            self::hstPushSection($sections, 'drf', 'Document Request Form', [
                self::hstRow('drf_no', 'DRF no.', $drf->drf_no ?? null),
                self::hstRow('drf_date', 'DRF date', self::hstDate($drf->drf_date ?? null)),
                self::hstRow('drf_receipt_date', 'DRF received date', self::hstDate($drf->drf_receipt_date ?? null)),
                self::hstRow('drf_receipt_time', 'DRF received time', self::hstTime($drf->drf_receipt_time ?? null)),
                self::hstOfficeRow('drf_offices', 'DRF offices', $drf->offices ?? collect()),
                self::hstRow('drf_scan', 'Scanned DRF', self::hstFile($drf->scanned_drf ?? null)),
            ], self::hstScanMeta($drf->scanned_drf ?? null));
        }

        if ($dcn) {
            $dcnRevisionRows = collect($dcn->revisions ?? [])->map(function ($rev) {
                return [
                    'document_no' => $rev->document_no ?: '—',
                    'title' => $rev->title ?: '—',
                    'revision_no' => $rev->revision_no !== null ? (string) $rev->revision_no : '—',
                    'effectivity_date' => self::formatSmartDate($rev->effectivity_date, '—'),
                    'brief_purpose' => $rev->brief_purpose ?: '—',
                ];
            })->all();

            $dcnRevText = collect($dcn->revisions ?? [])->map(function ($rev) {
                $bits = array_filter([
                    $rev->title ?: null,
                    $rev->document_no ? 'No. ' . $rev->document_no : null,
                    $rev->revision_no !== null ? 'Rev ' . $rev->revision_no : null,
                    $rev->effectivity_date ? self::formatSmartDate($rev->effectivity_date) : null,
                    $rev->brief_purpose ?: null,
                ]);

                return implode(' · ', $bits);
            })->filter()->implode("\n");

            self::hstPushSection($sections, 'dcn', 'Document Change Notice', [
                self::hstRow('dcn_no', 'DCN no.', $dcn->dcn_no ?? null),
                self::hstRow('dcn_date', 'DCN date', self::hstDate($dcn->dcn_date ?? null)),
                self::hstRow('dcn_receipt_date', 'DCN received date', self::hstDate($dcn->dcn_receipt_date ?? null)),
                self::hstRow('dcn_receipt_time', 'DCN received time', self::hstTime($dcn->dcn_receipt_time ?? null)),
                self::hstOfficeRow('dcn_offices', 'DCN offices', $dcn->offices ?? collect()),
                self::hstRow('dcn_scan', 'Scanned DCN', self::hstFile($dcn->scanned_dcn ?? null)),
                self::hstRow('dcn_revs', 'Change items', $dcnRevText),
            ], array_merge(self::hstScanMeta($dcn->scanned_dcn ?? null), [
                'revisions' => $dcnRevisionRows,
            ]));
        }

        if ($dist) {
            self::hstPushSection($sections, 'distribution', 'Distribution', [
                self::hstRow('dist_date_actual', 'Actual date', self::hstDate($dist->doc_distribution_date_actual ?? null)),
                self::hstRow('dist_time_actual', 'Actual time', self::hstTime($dist->doc_distribution_time_actual ?? null)),
                self::hstRow('dist_date_file', 'File date', self::hstDate($dist->doc_distribution_date_file ?? null)),
                self::hstRow('dist_time_file', 'File time', self::hstTime($dist->doc_distribution_time_file ?? null)),
                self::hstRow('dist_spent', 'Time spent', $dist->time_spent ?? null),
                self::hstOfficeRow('dist_offices', 'Offices / copies', $dist->offices ?? collect(), true),
                self::hstRow('dist_remarks', 'Remarks', $dist->remarks ?? null),
                self::hstRow('dist_scan', 'Scanned copy', self::hstFile($dist->scanned_distribution ?? null)),
            ], self::hstScanMeta($dist->scanned_distribution ?? null));
        }

        if ($ret) {
            self::hstPushSection($sections, 'retrieval', 'Retrieval', [
                self::hstOfficeRow('ret_offices', 'Offices / copies', $ret->offices ?? collect(), true),
            ]);
        }

        $approvalText = collect($approvals)->map(function ($a) use ($lookups) {
            $body = $lookups['approvals'][$a->approval_body_id] ?? null;
            $bits = array_filter([
                $body,
                $a->approval_no ? 'No. ' . $a->approval_no : null,
                $a->approval_date ? self::hstDate($a->approval_date) : null,
            ]);

            return implode(' · ', $bits);
        })->filter()->implode('; ');

        self::hstPushSection($sections, 'approval', 'Approval', [
            self::hstRow('approval_status', 'Approval status', $ml->approval_status ?? $doc->approval_status ?? null),
            self::hstRow('approval_records', 'Approval records', $approvalText),
        ]);

        if ($syllabi->isNotEmpty()) {
            $first = $syllabi->first();
            $metaRows = self::hstFilledRows([
                self::hstRow('syl_college', 'College', $lookups['colleges'][$first->college_id] ?? null),
                self::hstRow('syl_program', 'Program', $lookups['programs'][$first->program_id] ?? null),
                self::hstRow('syl_sem', 'Semester', $lookups['semesters'][$first->semester_id] ?? null),
                self::hstRow('syl_sy', 'School year', $lookups['years'][$first->school_year_id] ?? null),
            ]);

            $courseRows = [];
            foreach ($syllabi as $idx => $syl) {
                $code = $syl->course->course_code ?? $syl->course_code ?? '';
                $name = $syl->course->course_name ?? $syl->course_name ?? '';
                $label = trim($code . ' ' . $name) ?: ('Course ' . ($idx + 1));
                $prefix = 'syl.' . ($syl->course_id ?? $syl->id);
                $faculties = collect($syl->drfs ?? [])->map(fn ($d) => $d->faculty_name ?? null)->filter()->unique()->implode(', ');
                $drfBits = collect($syl->drfs ?? [])->map(function ($d) {
                    if (!self::pgBool($d->is_drf_available ?? false)) {
                        return null;
                    }
                    $faculty = trim((string) ($d->faculty_name ?? ''));

                    return trim(($faculty !== '' ? $faculty . ': ' : '') . ($d->drf_no ?: 'DRF') .
                        ($d->drf_date ? ' (' . self::hstDate($d->drf_date) . ')' : ''));
                })->filter()->implode('; ');

                $recv = [];
                if ($syl->date_received) {
                    $recv[] = self::hstDate($syl->date_received);
                }
                if ($syl->time_received) {
                    $recv[] = self::hstTime($syl->time_received);
                }

                $courseRows[] = self::hstRow($prefix . '.course', 'Course', $label);
                $courseRows[] = self::hstRow($prefix . '.avail', 'Available', self::pgBool($syl->is_available) ? 'Yes' : 'No');
                $courseRows[] = self::hstRow($prefix . '.copies', 'Copies', (string) ($syl->no_copies ?? 1));
                $courseRows[] = self::hstRow($prefix . '.pages', 'Pages', $syl->no_pages === null ? null : (string) $syl->no_pages);
                $courseRows[] = self::hstRow($prefix . '.received', 'Received', implode(' ', $recv));
                $courseRows[] = self::hstRow($prefix . '.faculty', 'Faculty', $faculties);
                $courseRows[] = self::hstRow($prefix . '.drf', 'DRF', $drfBits);
            }

            $sections[] = [
                'key' => 'syllabi',
                'title' => 'Syllabi',
                'rows' => array_merge($metaRows, $courseRows),
                'table' => ['meta' => $metaRows, 'courses' => []],
                'scan_path' => null,
                'scan_url' => null,
            ];
        }

        $tabLabels = [
            'masterlist' => 'Masterlist',
            'drf' => 'DRF',
            'dcn' => 'DCN',
            'distribution' => 'Distribution',
            'retrieval' => 'Retrieval',
            'approval' => 'Approval',
            'syllabi' => 'Syllabi',
        ];
        $checklists = [];
        foreach ($sections as $section) {
            if (isset($tabLabels[$section['key']])) {
                $checklists[] = [
                    'key' => $section['key'],
                    'label' => $tabLabels[$section['key']],
                ];
            }
        }

        return [
            'id' => (int) $ml->request_id,
            'doc_no' => $ml->doc_no ?: null,
            'revise_no' => (int) ($ml->revise_no ?? 0),
            'is_latest' => $isLatest,
            'created_at' => $ml->request_created_at ?? $ml->created_at,
            'created_label' => self::hstDateTime($ml->request_created_at ?? $ml->created_at),
            'checklists' => $checklists,
            'sections' => $sections,
            'summary' => [],
            'changes' => [],
        ];
    }

    /**
     * History link for Update list rows — keyed by request_id so stacked children
     * and older revisions sharing the same Document No. open their own edit history.
     */
    public static function editHistoryUrlForRow(int $requestId, string $docNo): ?string
    {
        if ($requestId < 1) {
            return null;
        }

        return route('dcs.register.historyByRequest', $requestId);
    }

    /**
     * Field-level edit history for a specific registration request_id.
     * @return array{docNo:string,docTitle:string,lineageDocNos:list<string>,latestRequestId:?int,canEdit:bool,entries:list<array<string,mixed>>}
     */
    public static function editHistoryPageByRequest(int $requestId): array
    {
        if ($requestId < 1) {
            abort(404, 'Document not found.');
        }

        $visibleIds = self::visibleRequestIds();
        if (! in_array($requestId, $visibleIds, true)) {
            abort(404, 'Document not found.');
        }

        $ml = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->where('ml.request_id', $requestId);
        self::applyNotDeleted($ml, 'dr');
        $ml = $ml
            ->orderByDesc('ml.revise_no')
            ->orderByDesc('ml.id')
            ->first([
                'ml.request_id',
                'ml.doc_no',
                'ml.doc_title',
                'ml.revise_no',
            ]);

        if (! $ml) {
            abort(404, 'Document not found.');
        }

        $docNo = trim((string) ($ml->doc_no ?? ''));

        $entries = self::filterEditHistoryEntries(
            RegisterEditHistoryHelper::listForRequest($requestId),
            $requestId,
            (int) ($ml->revise_no ?? 0),
            $docNo !== '' ? $docNo : 'N/A',
            true
        );

        return [
            'docNo' => $docNo !== '' ? $docNo : 'N/A',
            'docTitle' => (string) ($ml->doc_title ?: 'Untitled'),
            'lineageDocNos' => [],
            'latestRequestId' => $requestId,
            'canEdit' => self::canEditDocument($requestId),
            'entries' => $entries,
        ];
    }

    /**
     * Field-level edit history page for a document number (lineage-aware).
     * @return array{docNo:string,docTitle:string,lineageDocNos:list<string>,latestRequestId:?int,canEdit:bool,entries:list<array<string,mixed>>}
     */
    public static function editHistoryPage(string $docNo): array
    {
        $docNo = trim($docNo);
        if ($docNo === '' || strcasecmp($docNo, 'N/A') === 0) {
            abort(404, 'Document not found.');
        }

        $anchor = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->where('ml.doc_no', $docNo);
        self::applyNotDeleted($anchor, 'dr');
        self::applyOfficeScope($anchor, 'dr');
        $anchor = $anchor
            ->orderByDesc('ml.revise_no')
            ->orderByDesc('ml.id')
            ->select('ml.doc_no', 'ml.doc_title', 'dr.doc_type_id', 'dr.sub_type_id')
            ->first();

        if (! $anchor) {
            abort(404, 'Document not found.');
        }

        $visibleIds = self::visibleRequestIds();
        $docTypeId = (int) $anchor->doc_type_id;
        $subTypeId = $anchor->sub_type_id ? (int) $anchor->sub_type_id : null;
        $familyNos = self::expandRenumberFamily($docNo, $docTypeId, $subTypeId, $visibleIds);
        if ($familyNos === []) {
            $familyNos = self::buildRenumberChain($docNo, $docTypeId, $subTypeId, $visibleIds);
        }
        if ($familyNos === []) {
            $familyNos = [$docNo];
        }

        $mls = collect();
        foreach ($familyNos as $chainDocNo) {
            $query = DB::table('dcs_masterlist_registration as ml')
                ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                ->whereIn('ml.request_id', $visibleIds)
                ->where('ml.doc_no', $chainDocNo)
                ->where('dr.doc_type_id', $docTypeId);

            if ($subTypeId) {
                $query->where('dr.sub_type_id', $subTypeId);
            } else {
                $query->whereNull('dr.sub_type_id');
            }

            self::applyNotDeleted($query, 'dr');

            foreach ($query
                ->orderByDesc('ml.revise_no')
                ->orderByDesc('ml.id')
                ->get([
                    'ml.request_id',
                    'ml.doc_no',
                    'ml.doc_title',
                    'ml.revise_no',
                ]) as $row) {
                $mls->push($row);
            }
        }

        $mls = $mls
            ->unique(fn ($row) => (int) $row->request_id)
            ->sort(function ($a, $b) {
                $revCmp = ((int) ($b->revise_no ?? 0)) <=> ((int) ($a->revise_no ?? 0));
                if ($revCmp !== 0) {
                    return $revCmp;
                }

                return ((int) ($b->request_id ?? 0)) <=> ((int) ($a->request_id ?? 0));
            })
            ->values();

        if ($mls->isEmpty()) {
            abort(404, 'Document not found.');
        }

        // Edit History is for field changes on the current revision only —
        // do not mix other revise_no rows into this page.
        $latestReviseNo = (int) ($mls->first()->revise_no ?? 0);
        $currentRevisionRows = $mls
            ->filter(fn ($row) => (int) ($row->revise_no ?? 0) === $latestReviseNo)
            ->values();

        $byRequest = [];
        foreach ($currentRevisionRows as $ml) {
            $byRequest[(int) $ml->request_id] = [
                'revise_no' => (int) ($ml->revise_no ?? 0),
                'doc_no' => (string) ($ml->doc_no ?? ''),
            ];
        }

        $latestRequestId = (int) $currentRevisionRows->first()->request_id;
        $entries = self::filterEditHistoryEntries(
            RegisterEditHistoryHelper::listForRequests(array_keys($byRequest), 300),
            $latestRequestId,
            $latestReviseNo,
            null,
            true,
            $byRequest
        );

        return [
            'docNo' => $docNo,
            'docTitle' => (string) ($currentRevisionRows->first()->doc_title ?: $docNo),
            'lineageDocNos' => $currentRevisionRows->pluck('doc_no')->filter()->unique()->values()->all(),
            'latestRequestId' => $latestRequestId,
            'canEdit' => self::canEditDocument($latestRequestId),
            'entries' => $entries,
        ];
    }

    /**
     * Keep only real document field edits (action=update). Registration/draft
     * baselines and other revisions stay out of the Edit History page.
     * @param  list<array<string, mixed>>  $entries
     * @param  array<int, array{revise_no:int, doc_no:string}>|null  $byRequest
     * @return list<array<string, mixed>>
     */
    private static function filterEditHistoryEntries(
        array $entries,
        int $latestRequestId,
        int $reviseNo,
        ?string $fallbackDocNo = null,
        bool $markLatest = true,
        ?array $byRequest = null
    ): array {
        $out = [];
        foreach ($entries as $entry) {
            $action = strtolower(trim((string) ($entry['action'] ?? '')));
            // Only field-level edits — not the initial register/draft snapshot.
            if ($action !== 'update') {
                continue;
            }

            $requestId = (int) ($entry['request_id'] ?? 0);
            $meta = $byRequest[$requestId] ?? null;
            $entry['revise_no'] = $meta['revise_no'] ?? $reviseNo;
            $entry['doc_no'] = $meta['doc_no'] ?? $fallbackDocNo;
            $entry['is_latest'] = $markLatest && $requestId === $latestRequestId;
            $out[] = $entry;
        }

        return $out;
    }

    /**
     * Helper used for hst syllabi table from rows.
     */
    private static function hstSyllabiTableFromRows(array $rows): array
    {
        $byKey = [];
        foreach ($rows as $row) {
            $byKey[$row['key']] = $row;
        }

        $meta = [];
        foreach (['syl_college', 'syl_program', 'syl_sem', 'syl_sy'] as $key) {
            if (isset($byKey[$key])) {
                $meta[] = $byKey[$key];
            }
        }

        $prefixes = [];
        foreach ($rows as $row) {
            if (preg_match('/^(syl\.[^.]+)\./', $row['key'] ?? '', $match)) {
                $prefixes[$match[1]] = true;
            }
        }

        $fields = ['course', 'avail', 'copies', 'pages', 'received', 'faculty', 'drf'];
        $empty = ['value' => '—', 'changed' => false, 'previous' => null];
        $courses = [];
        foreach (array_keys($prefixes) as $prefix) {
            $course = [];
            foreach ($fields as $field) {
                $course[$field] = $byKey[$prefix . '.' . $field] ?? $empty;
            }
            $courses[] = $course;
        }

        return [
            'meta' => $meta,
            'courses' => $courses,
        ];
    }

    /**
     * Helper used for hst pick rows.
     */
    private static function hstPickRows(array $sections, array $keys): array
    {
        $found = [];
        foreach ($sections as $section) {
            foreach ($section['rows'] as $row) {
                $found[$row['key']] = $row;
            }
        }

        $picked = [];
        foreach ($keys as $key) {
            if (isset($found[$key])) {
                $picked[] = $found[$key];
            }
        }

        return $picked;
    }

    // =====================================================================
    // SECTION: SEARCH & REVISION STACK — dashboard search + documentRevisions
    // =====================================================================
    
    /**
     * Runs Dashboard / Register document search.
     *
     * DEBUG: search miss / wrong hit → loose search + hydrate path here.
     */
    public static function searchDocuments(Request $request)
    {
        $q = trim($request->input('q', ''));
        $isPreload = $request->boolean('preload') && $request->input('field') === 'supersede' && $request->filled('doc_type_id');
        if (! $isPreload && mb_strlen($q) < 1) {
            return [];
        }
        // Dashboard typeahead: ignore 1-character noise queries.
        if ($request->boolean('dashboard') && mb_strlen($q) < 2) {
            return [];
        }

        $visibleIds = [];
        $field = $request->input('field');
        $docTypeId = $request->input('doc_type_id');
        $subTypeId = $request->input('sub_type_id');
        $allRevisions = $request->boolean('all_revisions');
        $hasKeywordColumn = self::hasColumnCached('dcs_masterlist_registration', 'keywords');
        $hasKeywords = $hasKeywordColumn || self::hasTableCached('dcs_masterlist_keywords');
        $dashboardSearch = $request->boolean('dashboard')
            || (! $allRevisions && ($field === null || $field === ''));
        $latestOnly = $request->boolean('latest_only') || $dashboardSearch;

        $query = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->leftJoin('dcs_doc_types as dt', 'dt.id', '=', 'dr.doc_type_id')
            ->leftJoin('dcs_doc_types as st', 'st.id', '=', 'dr.sub_type_id');

        if (self::isLimitedDcsUser()) {
            abort_unless(
                $request->boolean('originator_self'),
                403,
                'Document search is limited to your own originator records.'
            );
            $visibleIds = self::visibleOriginatorRequestIds();
            if ($visibleIds === []) {
                return [];
            }
            $query->whereIn('ml.request_id', $visibleIds);
        } else {
            self::applyNotDeleted($query, 'dr');
            self::applyRegisteredDocumentScope($query, 'dr');
        }

        if ($request->boolean('originator_self')) {
            $userId = (int) auth()->id();
            $selfName = mb_strtolower(trim(self::currentUserDisplayName()));
            if ($userId < 1 && ($selfName === '' || $selfName === '—')) {
                return [];
            }
            $query->where(function ($q) use ($userId, $selfName) {
                $hasAccount = self::hasColumnCached('dcs_masterlist_registration', 'originator_account_id');
                if ($userId > 0 && $hasAccount) {
                    $q->where('ml.originator_account_id', $userId);
                }
                if ($selfName !== '' && $selfName !== '—') {
                    $method = ($userId > 0 && $hasAccount) ? 'orWhere' : 'where';
                    $q->{$method}(function ($legacy) use ($selfName, $hasAccount) {
                        if ($hasAccount) {
                            $legacy->whereNull('ml.originator_account_id');
                        }
                        self::applyMasterlistOriginatorFilter($legacy, 'ml', $selfName, true, false, true);
                    });
                }
            });
        }

        if ($latestOnly || (!$allRevisions && !$dashboardSearch)) {
            self::applyLatestRevisionStatus($query, 'ml');
        }

        $revisionPick = $request->boolean('for_revision') || in_array($field, ['no', 'title', 'supersede'], true);
        if ($revisionPick && self::supportsDrafts()) {
            $query->where(function ($draft) {
                $draft->where('dr.is_draft', false)->orWhereNull('dr.is_draft');
            });
        }

        if ($docTypeId) {
            $query->where('dr.doc_type_id', $docTypeId);
            if ($subTypeId) {
                $query->where('dr.sub_type_id', $subTypeId);
            }
        }

        if (! $isPreload) {
            $query->where(function ($qr) use ($q, $field, $hasKeywordColumn) {
                if ($field === 'no') {
                    self::applyLooseColumnSearch($qr, $q, ['ml.doc_no']);
                } elseif ($field === 'title') {
                    self::applyLooseColumnSearch($qr, $q, ['ml.doc_title']);
                } elseif ($field === 'supersede') {
                    self::applyLooseColumnSearch($qr, $q, ['ml.doc_no', 'ml.doc_title']);
                    self::applyMasterlistOriginatorFilter($qr, 'ml', '%'.$q.'%', false, true, false);
                } else {
                    $columns = ['ml.doc_title', 'ml.doc_no'];
                    self::applyLooseColumnSearch($qr, $q, $columns);
                    // Match legacy ml.keywords column and/or normalized dcs_masterlist_keywords rows.
                    self::applyMasterlistKeywordSearch($qr, $q);
                }
            });
        }

        if ($request->filled('exclude_request_id')) {
            $query->where('ml.request_id', '!=', $request->exclude_request_id);
        }

        if ($dashboardSearch) {
            // Dashboard typeahead: lean select (skip originator subquery & scan path checks).
            $select = [
                'ml.id',
                'ml.request_id',
                'ml.doc_no',
                'ml.doc_title',
                'ml.revise_no',
                'ml.effectivity_date',
                'dr.doc_type_id',
                'dr.sub_type_id',
                'dt.doc_type_name as type_name',
                'st.doc_type_name as sub_type_name',
            ];
            if (self::supportsRevisionStatus()) {
                $select[] = 'ml.revision_status';
            }
            if ($hasKeywords) {
                $select[] = $hasKeywordColumn
                    ? 'ml.keywords'
                    : DB::raw(self::masterlistKeywordsSql('ml').' as keywords');
            }
        } else {
            $select = [
                'ml.id',
                'ml.request_id',
                'ml.doc_no',
                'ml.doc_title',
                'ml.revise_no',
                'ml.effectivity_date',
                'ml.scanned_masterlist',
                DB::raw(self::masterlistOriginatorNameSql('ml').' as originator_name'),
                'dr.doc_type_id',
                'dr.sub_type_id',
                'dt.doc_type_name as type_name',
                'st.doc_type_name as sub_type_name',
            ];
            if (self::supportsRevisionStatus()) {
                $select[] = 'ml.revision_status';
            }
            if ($hasKeywords) {
                $select[] = $hasKeywordColumn
                    ? 'ml.keywords'
                    : DB::raw(self::masterlistKeywordsSql('ml').' as keywords');
            }
            if (self::supportsRevisedFromDocNo()) {
                $select[] = 'ml.revised_from_doc_no';
            }
            if (self::supportsAllowsRevisionColumn()) {
                $select[] = 'ml.allows_revision';
            }
            if (self::hasColumnCached('dcs_masterlist_registration', 'stack_group')) {
                $select[] = 'ml.stack_group';
            }
        }

        $fetchLimit = $isPreload
            ? 250
            : ($dashboardSearch
                ? 40
                : (count(self::searchTokens($q)) > 1 ? 80 : ($allRevisions ? 50 : 20)));

        if ($dashboardSearch) {
            $prefixLike = $q . '%';
            $query->orderByRaw(
                'CASE WHEN ml.doc_no ILIKE ? THEN 0 WHEN ml.doc_title ILIKE ? THEN 1 ELSE 2 END',
                [$prefixLike, $prefixLike]
            );
        }

        $rows = $query->orderByDesc('ml.revise_no')
            ->orderBy('ml.doc_no')
            ->orderBy('ml.doc_title')
            ->limit($fetchLimit)
            ->get($select);

        $forRevision = $request->boolean('for_revision') || in_array($field, ['no', 'title', 'supersede'], true);
        if ($rows->isEmpty() && $forRevision && $docTypeId) {
            $rows = self::searchRevisionDocumentsFallback(
                $q,
                (string) $field,
                (int) $docTypeId,
                $subTypeId ? (int) $subTypeId : null,
                (int) $request->input('exclude_request_id', 0),
                $select
            );
        }

        if ($rows->isEmpty()) {
            return [];
        }

        if ($dashboardSearch) {
            // Keep every registration (stacked same doc_no copies included).
            // Dedupe only identical request rows, not by document number.
            $seen = [];
            $rows = $rows->filter(function ($m) use (&$seen) {
                $key = (int) ($m->request_id ?? 0) ?: ('ml:' . (int) ($m->id ?? 0));
                if (isset($seen[$key])) {
                    return false;
                }
                $seen[$key] = true;

                return true;
            })->values();
        } elseif ($latestOnly) {
            $seen = [];
            $rows = $rows->filter(function ($m) use (&$seen) {
                $key = strtolower(trim((string) ($m->doc_no ?? ''))) . '|'
                    . (int) ($m->doc_type_id ?? 0) . '|'
                    . (int) ($m->sub_type_id ?? 0);
                if (isset($seen[$key])) {
                    return false;
                }
                $seen[$key] = true;

                return true;
            })->values();
        } elseif ($forRevision && !$allRevisions) {
            // Documents for Revision must show the published current rev, not a
            // leftover revision draft or the next unused number.
            if ($visibleIds === [] && ! self::isLimitedDcsUser()) {
                $visibleIds = self::visibleRequestIds();
            }
            $rows = self::resolveRevisionSearchHits($rows, $visibleIds, $hasKeywords);
        } elseif (!$allRevisions) {
            $seen = [];
            $rows = $rows->filter(function ($m) use (&$seen) {
                $key = strtolower(trim((string) ($m->doc_no ?? ''))) . '|'
                    . (int) ($m->doc_type_id ?? 0) . '|'
                    . (int) ($m->sub_type_id ?? 0);
                if (isset($seen[$key])) {
                    return false;
                }
                $seen[$key] = true;

                return true;
            })->values();
        }

        if (! $isPreload) {
            $rows = $rows->map(function ($m) use ($q) {
                $m->_search_score = self::looseSearchScore(
                    $q,
                    trim(($m->doc_no ?? '') . ' ' . ($m->doc_title ?? '') . ' ' . ($m->keywords ?? '') . ' ' . ($m->type_name ?? '') . ' ' . ($m->sub_type_name ?? ''))
                );

                return $m;
            })
                // Drop SQL false-positives that do not actually contain the query tokens.
                ->filter(fn ($m) => (int) ($m->_search_score ?? 0) > 0)
                ->sortByDesc(fn ($m) => (int) ($m->_search_score ?? 0))
                ->values();
        }

        $rows = $rows->take($isPreload ? 250 : ($dashboardSearch ? 20 : 15));

        $requestIds = $rows->pluck('request_id')->all();
        // Dashboard typeahead and finder preloads skip checklist existence probes & S3 scanUrl checks.
        $leanPayload = $dashboardSearch || $isPreload;
        if ($leanPayload) {
            $drfIds = collect();
            $dcnIds = collect();
            $distIds = collect();
            $retIds = collect();
            $approvalIds = collect();
        } else {
            $drfIds = DB::table('dcs_document_request_form')->whereIn('request_id', $requestIds)->pluck('request_id')->flip();
            $dcnIds = DB::table('dcs_document_change_notice')->whereIn('request_id', $requestIds)->pluck('request_id')->flip();
            $distIds = DB::table('dcs_document_distribution')->whereIn('request_id', $requestIds)->pluck('request_id')->flip();
            $retIds = DB::table('dcs_document_retrieval')->whereIn('request_id', $requestIds)->pluck('request_id')->flip();
            $approvalIds = DB::table('dcs_document_requests')
                ->whereIn('id', $requestIds)
                ->where('approval_status', 'applicable')
                ->pluck('id')
                ->flip();
        }

        return $rows->map(function ($m) use ($drfIds, $dcnIds, $distIds, $retIds, $approvalIds, $leanPayload) {
            $docNo = $m->doc_no ?: 'No number';
            $title = $m->doc_title ?: 'Untitled';
            $isObsolete = strtolower(trim((string) ($m->revision_status ?? ''))) === 'obsolete';
            $isSuperseded = strtolower(trim((string) ($m->revision_status ?? ''))) === 'superseded';

            return self::mapSearchResultForAudience([
                'masterlist_id' => $m->id,
                'request_id' => $m->request_id,
                'doc_no' => $m->doc_no,
                'doc_title' => $m->doc_title,
                'type_name' => $m->type_name,
                'sub_type_name' => $m->sub_type_name,
                'revise_no' => $m->revise_no,
                'revision_status' => $m->revision_status ?? null,
                'effectivity_date' => $m->effectivity_date ? Carbon::parse($m->effectivity_date)->format('Y-m-d') : null,
                // Brief Purpose is DCN justification only — never masterlist keywords.
                'brief_purpose' => null,
                'originator_name' => $m->originator_name ?? null,
                'keywords' => $m->keywords ?? null,
                'scanned_copy_url' => (! $leanPayload && ! empty($m->scanned_masterlist)) ? self::scanUrl($m->scanned_masterlist, false) : null,
                'scanned_copy_path' => $leanPayload ? null : ($m->scanned_masterlist ?? null),
                'label' => $docNo . ' — ' . $title . ' (Rev ' . (int) $m->revise_no . ')'
                    . ($isObsolete ? ' (Obsolete)' : '')
                    . ($isSuperseded ? ' (Superseded)' : ''),
                'checklists' => $leanPayload ? [
                    'masterlist' => true,
                    'file' => true,
                ] : [
                    'drf' => isset($drfIds[$m->request_id]),
                    'dcn' => isset($dcnIds[$m->request_id]),
                    'masterlist' => true,
                    'approval' => isset($approvalIds[$m->request_id]),
                    'distribution' => isset($distIds[$m->request_id]),
                    'retrieval' => isset($retIds[$m->request_id]),
                    'file' => true,
                ],
                'edit_url' => route('dcs.register.edit', $m->request_id, false),
                'stamp_url' => route('dcs.stamping.index', self::documentSearchParams($m), false),
                'inventory_url' => route('dcs.database.index', self::documentSearchParams($m), false),
                'match_request_id' => isset($m->match_request_id) ? (int) $m->match_request_id : (int) $m->request_id,
                'match_revise_no' => isset($m->match_revise_no) ? (int) $m->match_revise_no : (int) ($m->revise_no ?? 0),
                'match_masterlist_id' => isset($m->match_masterlist_id) ? (int) $m->match_masterlist_id : (int) $m->id,
                'lineage_request_id' => isset($m->lineage_request_id) ? (int) $m->lineage_request_id : (int) $m->request_id,
            ]);
        })
            ->values()
            ->all();
    }

    /**
     * Revision picker fallback: same parent type, optional subtype, include drafts,
     * and do not require revision_status = latest. Used when the strict search misses
     * a just-saved New registration the user is trying to revise.
     */
    private static function searchRevisionDocumentsFallback(
        string $q,
        string $field,
        int $docTypeId,
        ?int $subTypeId,
        int $excludeRequestId,
        array $select
    ): Collection {
        $query = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->leftJoin('dcs_doc_types as dt', 'dt.id', '=', 'dr.doc_type_id')
            ->leftJoin('dcs_doc_types as st', 'st.id', '=', 'dr.sub_type_id')
            ->where(function ($q) use ($docTypeId) {
                $q->where('dr.doc_type_id', $docTypeId)
                    ->orWhere('dr.sub_type_id', $docTypeId)
                    ->orWhereIn('dr.doc_type_id', function ($sub) use ($docTypeId) {
                        $sub->select('id')->from('dcs_doc_types')->where('parent_id', $docTypeId);
                    })
                    ->orWhereIn('dr.sub_type_id', function ($sub) use ($docTypeId) {
                        $sub->select('id')->from('dcs_doc_types')->where('parent_id', $docTypeId);
                    });
            })
            ->whereNotNull('ml.doc_no')
            ->where('ml.doc_no', '!=', '');

        self::applyNotDeleted($query, 'dr');
        self::applyExcludeOfficeIntakeRequests($query, 'dr');
        if (self::supportsDrafts()) {
            $query->where(function ($draft) {
                $draft->where('dr.is_draft', false)->orWhereNull('dr.is_draft');
            });
        }

        if ($excludeRequestId > 0) {
            $query->where('ml.request_id', '!=', $excludeRequestId);
        }

        $query->where(function ($qr) use ($q, $field) {
            if ($field === 'title') {
                self::applyLooseColumnSearch($qr, $q, ['ml.doc_title']);
            } else {
                self::applyLooseColumnSearch($qr, $q, ['ml.doc_no', 'ml.doc_title']);
            }
        });

        if ($subTypeId) {
            $query->orderByRaw('CASE WHEN dr.sub_type_id = ? THEN 0 ELSE 1 END', [$subTypeId]);
        }
        if (self::supportsDrafts()) {
            $query->orderByRaw('CASE WHEN dr.is_draft = true THEN 1 ELSE 0 END');
        }
        if (self::supportsRevisionStatus()) {
            $query->orderByRaw("CASE WHEN ml.revision_status = 'latest' OR ml.revision_status IS NULL OR ml.revision_status = '' THEN 0 ELSE 1 END");
        }
        $query->orderByDesc('ml.revise_no')->orderBy('ml.doc_no');

        return $query->limit(30)->get($select);
    }

    /**
     * Parses or normalizes values used by resolve dashboard search hits.
     */
    private static function resolveDashboardSearchHits(Collection $rows, array $visibleIds, bool $hasKeywords, string $q): Collection
    {
        $out = collect();
        $seenKeys = [];

        foreach ($rows as $hit) {
            if (self::searchHitMatchedOnKeywords($hit, $q, $hasKeywords)) {
                $key = 'ml:' . (int) $hit->id;
                if (isset($seenKeys[$key])) {
                    continue;
                }
                $seenKeys[$key] = true;

                // Keep the revision that owns these keywords (obsolete or latest).
                $hit->match_request_id = (int) $hit->request_id;
                $hit->match_revise_no = (int) ($hit->revise_no ?? 0);
                $hit->match_masterlist_id = (int) $hit->id;

                // Still expose the lineage tip so the detail modal can load the full chain.
                $tip = self::resolveLineageTipMasterlist($hit, $visibleIds);
                $hit->lineage_request_id = $tip
                    ? (int) $tip->request_id
                    : (int) $hit->request_id;

                $out->push($hit);
                continue;
            }

            $tip = self::resolveLineageTipMasterlist($hit, $visibleIds);
            if (!$tip) {
                continue;
            }

            $key = strtolower(trim((string) ($tip->doc_no ?? ''))) . '|'
                . (int) ($tip->doc_type_id ?? 0) . '|'
                . (int) ($tip->sub_type_id ?? 0);
            if (isset($seenKeys[$key])) {
                continue;
            }
            $seenKeys[$key] = true;

            $enriched = self::loadSearchDocumentRow((int) $tip->id, $hasKeywords);
            if ($enriched) {
                $enriched->match_request_id = (int) $hit->request_id;
                $enriched->match_revise_no = (int) ($hit->revise_no ?? 0);
                $enriched->match_masterlist_id = (int) $hit->id;
                $out->push($enriched);
            }
        }

        return $out->values();
    }

    /**
     * Helper used for search hit matched on keywords.
     */
    private static function searchHitMatchedOnKeywords(object $hit, string $q, bool $hasKeywords): bool
    {
        if (!$hasKeywords || $q === '') {
            return false;
        }
        $keywords = trim((string) ($hit->keywords ?? ''));
        if ($keywords === '') {
            return false;
        }

        return mb_stripos($keywords, $q) !== false;
    }

    /**
     * Parses or normalizes values used by resolve search hits to lineage tips.
     * @deprecated Kept for callers; dashboard search uses resolveDashboardSearchHits().
     */
    private static function resolveSearchHitsToLineageTips(Collection $rows, array $visibleIds, bool $hasKeywords): Collection
    {
        return self::resolveDashboardSearchHits($rows, $visibleIds, $hasKeywords, '');
    }

    /**
     * Parses or normalizes values used by resolve lineage tip masterlist.
     */
    private static function resolveLineageTipMasterlist(object $hit, array $visibleIds): ?object
    {
        $docTypeId = (int) ($hit->doc_type_id ?? 0);
        $subTypeId = !empty($hit->sub_type_id) ? (int) $hit->sub_type_id : null;
        $docNo = trim((string) ($hit->doc_no ?? ''));
        if ($docNo === '' || $docTypeId < 1) {
            return null;
        }

        $familyNos = self::docNosForRevisionLookup($docNo, $docTypeId, $subTypeId, $visibleIds);
        if ($familyNos === []) {
            $familyNos = [$docNo];
        }

        $tip = null;
        $bestScore = -1;
        foreach ($familyNos as $familyNo) {
            $latest = self::latestMasterlistForDocNo($familyNo, $docTypeId, $subTypeId, $visibleIds);
            if (!$latest) {
                continue;
            }
            $score = ((int) ($latest->revise_no ?? 0) * 1_000_000_000) + (int) ($latest->id ?? 0);
            if ($score > $bestScore) {
                $bestScore = $score;
                $tip = $latest;
            }
        }

        if ($tip) {
            $tip->doc_type_id = $docTypeId;
            $tip->sub_type_id = $subTypeId;
        }

        return $tip;
    }

    /**
     * Copies that share a document number but are different documents
     * (allows_revision is off) must stay as their own search hits.
     */
    private static function searchRowIsSeparateCopy(object $row): bool
    {
        if (! isset($row->allows_revision)) {
            return false;
        }

        return $row->allows_revision === false
            || $row->allows_revision === 0
            || $row->allows_revision === '0'
            || $row->allows_revision === 'f';
    }

    /**
     * Helper used for revision search identity.
     */
    private static function revisionSearchIdentity(object $row): string
    {
        $docNo = strtolower(trim((string) ($row->doc_no ?? '')));
        $type = (int) ($row->doc_type_id ?? 0).'|'.(int) ($row->sub_type_id ?? 0);
        $stack = trim((string) ($row->stack_group ?? ''));
        if ($stack !== '') {
            return $docNo.'|'.$type.'|stack|'.$stack;
        }
        if (self::searchRowIsSeparateCopy($row)) {
            $title = mb_strtolower(trim((string) ($row->doc_title ?? '')));
            $origin = mb_strtolower(trim((string) ($row->originator_name ?? '')));

            return $docNo.'|'.$type.'|copy|'.$title.'|'.$origin;
        }

        return $docNo.'|'.$type;
    }

    /**
     * Previous copies of the picked document only.
     * Another registration that only shares the document number stays out,
     * including after a Recur renames the new row.
     *
     * @param  list<array<string, mixed>>  $merged
     * @param  array<string, mixed>  $anchor
     * @return list<array<string, mixed>>
     */
    /**
     * Recur and Revised previous-documents include every copy that shares the
     * picked document's stack, including older numbers in that chain.
     * @param  list<array<string, mixed>>  $merged
     * @param  list<int>  $visibleIds
     * @return list<array<string, mixed>>
     */
    private static function expandRevisionsToStack(array $merged, int $docTypeId, ?int $subTypeId, array $visibleIds): array
    {
        if ($merged === [] || ! self::hasColumnCached('dcs_masterlist_registration', 'stack_group')) {
            return $merged;
        }

        $stacks = [];
        foreach ($merged as $row) {
            $stack = trim((string) ($row['stack_group'] ?? ''));
            if ($stack !== '') {
                $stacks[$stack] = true;
            }
        }
        if ($stacks === []) {
            return $merged;
        }

        $docNos = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->whereIn('ml.request_id', $visibleIds)
            ->where('dr.doc_type_id', $docTypeId)
            ->whereIn('ml.stack_group', array_keys($stacks))
            ->distinct()
            ->pluck('ml.doc_no');

        foreach ($docNos as $docNo) {
            $docNo = trim((string) $docNo);
            if ($docNo === '') {
                continue;
            }
            foreach (self::masterlistRevisionsForDocNo($docNo, $docTypeId, $subTypeId, $visibleIds) as $row) {
                $merged[] = $row;
            }
        }

        $seen = [];
        $unique = [];
        foreach ($merged as $row) {
            $id = (int) ($row['masterlist_id'] ?? 0);
            if ($id < 1 || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $unique[] = $row;
        }

        usort($unique, function (array $a, array $b) {
            $rev = ((int) ($b['revise_no'] ?? 0)) <=> ((int) ($a['revise_no'] ?? 0));
            if ($rev !== 0) {
                return $rev;
            }

            return ((int) ($b['masterlist_id'] ?? 0)) <=> ((int) ($a['masterlist_id'] ?? 0));
        });

        return $unique;
    }

    /**
     * Helper used for filter revisions to anchor document.
     */
    private static function filterRevisionsToAnchorDocument(array $merged, array $anchor): array
    {
        $anchorRequestId = (int) ($anchor['request_id'] ?? 0);
        $anchorStack = trim((string) ($anchor['stack_group'] ?? ''));
        $anchorNo = mb_strtolower(trim((string) ($anchor['doc_no'] ?? '')));
        $anchorTitle = mb_strtolower(trim((string) ($anchor['doc_title'] ?? '')));
        $anchorRev = (int) ($anchor['revise_no'] ?? 0);

        return array_values(array_filter($merged, function (array $row) use ($anchorRequestId, $anchorStack, $anchorNo, $anchorTitle, $anchorRev) {
            if ((int) ($row['request_id'] ?? 0) === $anchorRequestId) {
                return true;
            }
            $rowStack = trim((string) ($row['stack_group'] ?? ''));
            $sameStack = $anchorStack !== '' && $rowStack !== '' && strcasecmp($rowStack, $anchorStack) === 0;
            if ($sameStack) {
                return true;
            }
            $rowNo = mb_strtolower(trim((string) ($row['doc_no'] ?? '')));
            $rowTitle = mb_strtolower(trim((string) ($row['doc_title'] ?? '')));
            $sameDocument = $anchorNo !== '' && $rowNo === $anchorNo && $anchorTitle !== '' && $rowTitle === $anchorTitle;
            $status = strtolower(trim((string) ($row['revision_status'] ?? '')));
            if ($sameDocument && $rowStack === '' && in_array($status, ['obsolete', 'superseded'], true)) {
                return true;
            }
            // A renamed Recur keeps the selected copy only. Another registration
            // that merely shares the document number stays out.
            if ($anchorStack !== '' || $rowStack !== '') {
                return false;
            }
            if (! $sameDocument) {
                return false;
            }

            return (int) ($row['revise_no'] ?? 0) <= $anchorRev;
        }));
    }

    /**
     * Revision picker: one row per document, always the published current rev.
     * A leftover revision draft (next unused Rev) must not win over Latest.
     * Several latest documents may share one number; each one stays in the list.
     */
    private static function resolveRevisionSearchHits(Collection $rows, array $visibleIds, bool $hasKeywords): Collection
    {
        $out = collect();
        $seenKeys = [];

        foreach ($rows as $hit) {
            $separateCopy = self::searchRowIsSeparateCopy($hit);
            $tip = $separateCopy ? null : self::resolveLineageTipMasterlist($hit, $visibleIds);
            $source = $tip ?: $hit;
            $key = self::revisionSearchIdentity($source);
            if ($key === '|0|0' || isset($seenKeys[$key])) {
                continue;
            }
            $seenKeys[$key] = true;

            if ($tip) {
                $enriched = self::loadSearchDocumentRow((int) $tip->id, $hasKeywords);
                if ($enriched) {
                    $enriched->originator_name = $enriched->originator_name ?? ($hit->originator_name ?? null);
                    $out->push($enriched);
                    continue;
                }
            }

            $out->push($hit);
        }

        return $out->values();
    }

    /**
     * Loads or finds data for load search document row.
     */
    private static function loadSearchDocumentRow(int $masterlistId, bool $hasKeywords): ?object
    {
        $select = [
            'ml.id',
            'ml.request_id',
            'ml.doc_no',
            'ml.doc_title',
            'ml.revise_no',
            'ml.effectivity_date',
            'ml.scanned_masterlist',
            DB::raw(self::masterlistOriginatorNameSql('ml').' as originator_name'),
            'dr.doc_type_id',
            'dr.sub_type_id',
            'dt.doc_type_name as type_name',
            'st.doc_type_name as sub_type_name',
        ];
        if (self::supportsRevisionStatus()) {
            $select[] = 'ml.revision_status';
        }
        if ($hasKeywords) {
            $select[] = self::hasColumnCached('dcs_masterlist_registration', 'keywords')
                ? 'ml.keywords'
                : DB::raw(self::masterlistKeywordsSql('ml').' as keywords');
        }

        return DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->leftJoin('dcs_doc_types as dt', 'dt.id', '=', 'dr.doc_type_id')
            ->leftJoin('dcs_doc_types as st', 'st.id', '=', 'dr.sub_type_id')
            ->where('ml.id', $masterlistId)
            ->select($select)
            ->first();
    }

    /**
     * Loads the revision stack for one document family.
     */
    public static function documentRevisions(Request $request): array
    {
        $requestId = (int) $request->input('request_id');
        if ($requestId < 1) {
            return [];
        }

        $visibleIds = self::isLimitedDcsUser()
            ? self::visibleOriginatorRequestIds()
            : self::visibleRequestIds();
        if (! in_array($requestId, $visibleIds, true)) {
            $draftAnchor = DB::table('dcs_masterlist_registration as ml')
                ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                ->where('ml.request_id', $requestId)
                ->select('ml.doc_no', 'ml.revise_no', 'dr.doc_type_id', 'dr.sub_type_id')
                ->first();
            $tip = $draftAnchor && trim((string) ($draftAnchor->doc_no ?? '')) !== ''
                ? self::latestMasterlistForDocNo(
                    trim((string) $draftAnchor->doc_no),
                    (int) $draftAnchor->doc_type_id,
                    $draftAnchor->sub_type_id ? (int) $draftAnchor->sub_type_id : null,
                    $visibleIds
                )
                : null;
            if ($tip && in_array((int) $tip->request_id, $visibleIds, true)) {
                $requestId = (int) $tip->request_id;
            } else {
                abort(403, 'You do not have access to this document revision.');
            }
        }

        $anchorSelect = ['ml.id as masterlist_id', 'ml.doc_no', 'ml.revise_no', 'dr.doc_type_id', 'dr.sub_type_id'];
        if (self::hasColumnCached('dcs_masterlist_registration', 'stack_group')) {
            $anchorSelect[] = 'ml.stack_group';
        }
        $anchor = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->where('ml.request_id', $requestId)
            ->select($anchorSelect)
            ->first();

        if (! $anchor) {
            return [];
        }

        $docNo = trim((string) $request->input('doc_no', ''));
        if ($docNo === '') {
            $docNo = trim((string) ($anchor->doc_no ?? ''));
        }

        $docTypeId = (int) $anchor->doc_type_id;
        $subTypeId = $anchor->sub_type_id ? (int) $anchor->sub_type_id : null;
        $merged = [];

        if ($docNo !== '') {
            $chain = self::revisionFamilyDocNos($docNo, $docTypeId, $subTypeId, $visibleIds);
            foreach ($chain as $chainDocNo) {
                foreach (self::masterlistRevisionsForDocNo($chainDocNo, $docTypeId, $subTypeId, $visibleIds) as $row) {
                    $merged[] = $row;
                }
            }
        } else {
            // No document number: resolve the family by stack / this request.
            $stack = trim((string) ($anchor->stack_group ?? ''));
            $query = DB::table('dcs_masterlist_registration as ml')
                ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                ->whereIn('ml.request_id', $visibleIds)
                ->where('dr.doc_type_id', $docTypeId);
            if ($subTypeId) {
                $query->where('dr.sub_type_id', $subTypeId);
            } else {
                $query->whereNull('dr.sub_type_id');
            }
            $query->where(function ($family) use ($stack, $requestId, $anchor) {
                $family->where('ml.request_id', $requestId);
                if ($stack !== '') {
                    $family->orWhere('ml.stack_group', $stack);
                }
                $family->orWhere('ml.id', (int) ($anchor->masterlist_id ?? 0));
            });
            self::applyNotDeleted($query, 'dr');
            $cols = [
                'ml.id as masterlist_id',
                'ml.request_id',
                'ml.doc_no',
                'ml.doc_title',
                'ml.revise_no',
                'ml.effectivity_date',
                'ml.scanned_masterlist',
            ];
            if (self::supportsRevisionStatus()) {
                $cols[] = 'ml.revision_status';
            }
            if (self::hasColumnCached('dcs_masterlist_registration', 'originator_name')) {
                $cols[] = 'ml.originator_name';
            }
            if (self::hasColumnCached('dcs_masterlist_registration', 'stack_group')) {
                $cols[] = 'ml.stack_group';
            }
            $rows = $query->orderByDesc('ml.revise_no')->orderByDesc('ml.id')->get($cols);
            self::attachOriginatorNames($rows);
            foreach ($rows as $row) {
                $merged[] = self::mapDocumentRevisionRow($row);
            }
        }

        $anchorRow = null;
        foreach ($merged as $row) {
            if ((int) ($row['request_id'] ?? 0) === $requestId) {
                $anchorRow = $row;
                break;
            }
        }
        // Registration's previous-documents table asks for the whole recurred
        // chain. The revision picker keeps the single document.
        // Always filter to the anchor family afterward so same-number copies
        // (Register another copy) do not appear in another document's history.
        if ($request->boolean('lineage')) {
            $merged = self::expandRevisionsToStack($merged, $docTypeId, $subTypeId, $visibleIds);
        }
        if ($anchorRow) {
            $merged = self::filterRevisionsToAnchorDocument($merged, $anchorRow);
        }

        $merged = self::attachChecklistPresenceToRevisions($merged);

        return array_map(fn (array $row) => self::mapRevisionResultForAudience($row), $merged);
    }

    /**
     * Which checklist sections actually exist for each request (only checked/saved ones).
     * @param  list<int>  $requestIds
     * @return array<int, array{drf: bool, dcn: bool, masterlist: bool, approval: bool, distribution: bool, retrieval: bool}>
     */
    // =====================================================================
    // SECTION: CHECKLIST / DOC-NO FAMILY / RENUMBER HEALS
    // =====================================================================
    
    public static function checklistPresenceForRequests(array $requestIds): array
    {
        $requestIds = array_values(array_unique(array_filter(array_map('intval', $requestIds))));
        if ($requestIds === []) {
            return [];
        }

        $out = [];
        foreach ($requestIds as $id) {
            $out[$id] = [
                'drf' => false,
                'dcn' => false,
                'masterlist' => false,
                'approval' => false,
                'distribution' => false,
                'retrieval' => false,
                'file' => false,
            ];
        }

        foreach (DB::table('dcs_document_request_form')->whereIn('request_id', $requestIds)->pluck('request_id') as $id) {
            $out[(int) $id]['drf'] = true;
        }
        foreach (DB::table('dcs_document_change_notice')->whereIn('request_id', $requestIds)->pluck('request_id') as $id) {
            $out[(int) $id]['dcn'] = true;
        }
        foreach (DB::table('dcs_masterlist_registration')->whereIn('request_id', $requestIds)->pluck('request_id') as $id) {
            $out[(int) $id]['masterlist'] = true;
            // Document Information tab is available for every registered masterlist.
            $out[(int) $id]['file'] = true;
        }
        foreach (DB::table('dcs_document_distribution')->whereIn('request_id', $requestIds)->pluck('request_id') as $id) {
            $out[(int) $id]['distribution'] = true;
        }
        foreach (DB::table('dcs_document_retrieval')->whereIn('request_id', $requestIds)->pluck('request_id') as $id) {
            $out[(int) $id]['retrieval'] = true;
        }
        foreach (
            DB::table('dcs_document_requests')
                ->whereIn('id', $requestIds)
                ->where('approval_status', 'applicable')
                ->pluck('id') as $id
        ) {
            $out[(int) $id]['approval'] = true;
        }

        return $out;
    }

    /**
     * Fills extra fields onto rows for the UI (attach checklist presence to revisions).
     *
     * DEBUG: blank/missing fields on list/show → check this hydrator.
     * @param  list<array<string, mixed>>  $revisions
     * @return list<array<string, mixed>>
     */
    private static function attachChecklistPresenceToRevisions(array $revisions): array
    {
        $presence = self::checklistPresenceForRequests(
            array_map(fn ($row) => (int) ($row['request_id'] ?? 0), $revisions)
        );

        foreach ($revisions as &$row) {
            $id = (int) ($row['request_id'] ?? 0);
            $row['checklists'] = $presence[$id] ?? [
                'drf' => false,
                'dcn' => false,
                'masterlist' => true,
                'approval' => false,
                'distribution' => false,
                'retrieval' => false,
                'file' => true,
            ];
        }
        unset($row);

        return $revisions;
    }

    /**
     * Doc nos to load revision rows for: backward renumber chain plus forward renames
     * (older revision renumbered while a higher revision kept the original number).
     * @return list<string>
     */
    public static function docNosForRevisionLookup(
        string $docNo,
        int $docTypeId,
        ?int $subTypeId,
        array $requestIds,
        bool $includeTrashed = false
    ): array {
        $backward = self::buildRenumberChain($docNo, $docTypeId, $subTypeId, $requestIds, $includeTrashed);
        $seen = [];
        $all = [];

        foreach ($backward as $no) {
            $key = strtolower($no);
            if (!isset($seen[$key])) {
                $seen[$key] = true;
                $all[] = $no;
            }

            foreach (self::forwardRenumberDocNos($no, $docTypeId, $subTypeId, $requestIds, $includeTrashed) as $forwardNo) {
                $forwardKey = strtolower($forwardNo);
                if (!isset($seen[$forwardKey])) {
                    $seen[$forwardKey] = true;
                    $all[] = $forwardNo;
                }
            }
        }

        foreach (self::lineageRootsForDocNos($all, $docTypeId, $subTypeId, $requestIds, $includeTrashed) as $root) {
            foreach (self::peerDocNosWithLineageRoot($root, $docTypeId, $subTypeId, $requestIds, $includeTrashed) as $peerNo) {
                $peerKey = strtolower($peerNo);
                if (!isset($seen[$peerKey])) {
                    $seen[$peerKey] = true;
                    $all[] = $peerNo;
                }
            }
        }

        return self::expandDocNosWithDcnReferences($all, $docTypeId, $subTypeId, $requestIds);
    }

    /**
     * Helper used for primary dcn revision doc no.
     */
    public static function primaryDcnRevisionDocNo(int $requestId): ?string
    {
        if ($requestId < 1 || !self::hasTableCached('dcs_doc_revision')) {
            return null;
        }

        $dcnId = DB::table('dcs_document_change_notice')
            ->where('request_id', $requestId)
            ->value('id');
        if (!$dcnId) {
            return null;
        }

        $row = DB::table('dcs_doc_revision')
            ->where('dcn_id', $dcnId)
            ->whereNotNull('document_no')
            ->where('document_no', '!=', '')
            ->orderBy('revision_no')
            ->orderBy('id')
            ->first(['document_no']);

        $docNo = trim((string) ($row->document_no ?? ''));

        return $docNo !== '' ? $docNo : null;
    }

    /**
     * Doc numbers listed on this registration's DCN revision table.
     * @return list<string>
     */
    public static function dcnReferencedDocNosForRequest(int $requestId): array
    {
        static $memo = [];
        if (array_key_exists($requestId, $memo)) {
            return $memo[$requestId];
        }
        if ($requestId < 1 || !self::hasTableCached('dcs_doc_revision')) {
            return $memo[$requestId] = [];
        }

        $dcnId = DB::table('dcs_document_change_notice')
            ->where('request_id', $requestId)
            ->value('id');
        if (!$dcnId) {
            return $memo[$requestId] = [];
        }

        $nos = [];
        foreach (
            DB::table('dcs_doc_revision')
                ->where('dcn_id', $dcnId)
                ->orderBy('revision_no')
                ->orderBy('id')
                ->pluck('document_no') as $no
        ) {
            $no = trim((string) $no);
            if ($no !== '') {
                $nos[strtolower($no)] = $no;
            }
        }

        return $memo[$requestId] = array_values($nos);
    }

    /**
     * After deleting the tip, align revised_from_doc_no on live rows from DCN picks.
     */
    public static function healRevisedFromFromDcnForActiveFamily(
        string $anchorDocNo,
        int $docTypeId,
        ?int $subTypeId
    ): void {
        if (!self::hasColumnCached('dcs_masterlist_registration', 'revised_from_doc_no')) {
            return;
        }

        $anchorDocNo = trim($anchorDocNo);
        if ($anchorDocNo === '') {
            return;
        }

        $requestIds = self::requestIdsWithSameDocType((object) [
            'doc_type_id' => $docTypeId,
            'sub_type_id' => $subTypeId,
        ]);
        if ($requestIds === []) {
            return;
        }

        $familyNos = self::revisionFamilyDocNos($anchorDocNo, $docTypeId, $subTypeId, $requestIds, true);
        if ($familyNos === []) {
            $familyNos = [$anchorDocNo];
        }

        $rows = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->whereIn('ml.request_id', $requestIds)
            ->whereIn('ml.doc_no', $familyNos)
            ->whereNull('dr.deleted_at')
            ->select('ml.id', 'ml.request_id', 'ml.doc_no', 'ml.revised_from_doc_no')
            ->get();

        foreach ($rows as $row) {
            $currentNo = trim((string) ($row->doc_no ?? ''));
            $dcnFrom = self::primaryDcnRevisionDocNo((int) $row->request_id);
            if ($dcnFrom === null || strcasecmp($dcnFrom, $currentNo) === 0) {
                continue;
            }

            $existingFrom = trim((string) ($row->revised_from_doc_no ?? ''));
            if (strcasecmp($existingFrom, $dcnFrom) === 0) {
                continue;
            }

            DB::table('dcs_masterlist_registration')
                ->where('id', $row->id)
                ->update([
                    'revised_from_doc_no' => $dcnFrom,
                    'updated_at' => now(),
                ]);
        }
    }

    /**
     * Include DCN "Documents for Revision" picks in a renumber/revision family.
     * @param list<string> $seed
     * @param list<int> $requestIds
     * @return list<string>
     */
    private static function expandDocNosWithDcnReferences(
        array $seed,
        int $docTypeId,
        ?int $subTypeId,
        array $requestIds
    ): array {
        if ($seed === [] || $requestIds === [] || !self::hasTableCached('dcs_doc_revision')) {
            return $seed;
        }

        $seen = [];
        foreach ($seed as $no) {
            $trimmed = trim($no);
            if ($trimmed !== '') {
                $seen[strtolower($trimmed)] = $trimmed;
            }
        }

        $links = self::dcnRevisionLinkMap($requestIds, $docTypeId, $subTypeId);
        $queue = array_values($seen);
        while ($queue !== []) {
            $no = array_shift($queue);
            $noKey = strtolower($no);

            foreach ($links['refs'] as $requestId => $refs) {
                $holderNos = $links['doc_nos'][$requestId] ?? [];
                if (! isset($holderNos[$noKey])) {
                    continue;
                }
                foreach ($refs as $refNo) {
                    $refKey = strtolower($refNo);
                    if (! isset($seen[$refKey])) {
                        $seen[$refKey] = $refNo;
                        $queue[] = $refNo;
                    }
                }
            }

            foreach ($links['by_ref'][$noKey] ?? [] as $requestId) {
                $holderNo = $links['latest_doc_no'][$requestId] ?? '';
                if ($holderNo === '') {
                    continue;
                }
                $holderKey = strtolower($holderNo);
                if (! isset($seen[$holderKey])) {
                    $seen[$holderKey] = $holderNo;
                    $queue[] = $holderNo;
                }
            }
        }

        return array_values($seen);
    }

    /**
     * DCN revision links for a document type, loaded once instead of once per request.
     * @param  list<int>  $requestIds
     * @return array{refs: array<int, list<string>>, by_ref: array<string, list<int>>, doc_nos: array<int, array<string, string>>, latest_doc_no: array<int, string>}
     */
    private static function dcnRevisionLinkMap(array $requestIds, int $docTypeId, ?int $subTypeId): array
    {
        $empty = ['refs' => [], 'by_ref' => [], 'doc_nos' => [], 'latest_doc_no' => []];
        if ($requestIds === [] || ! self::hasTableCached('dcs_doc_revision') || ! self::hasTableCached('dcs_document_change_notice')) {
            return $empty;
        }

        $sample = count($requestIds);
        $step = max(1, intdiv(max(count($requestIds), 1), 24));
        for ($i = 0, $n = count($requestIds); $i < $n; $i += $step) {
            $sample = ($sample * 131 + (int) $requestIds[$i]) & 0x7fffffff;
        }
        $memoKey = $docTypeId.'|'.(int) ($subTypeId ?? 0).'|'.$sample;
        static $memo = [];
        if (isset($memo[$memoKey])) {
            return $memo[$memoKey];
        }

        $base = DB::table('dcs_doc_revision as rev')
            ->join('dcs_document_change_notice as dcn', 'dcn.id', '=', 'rev.dcn_id')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'dcn.request_id')
            ->join('dcs_masterlist_registration as ml', 'ml.request_id', '=', 'dr.id')
            ->where('dr.doc_type_id', $docTypeId)
            ->whereNotNull('rev.document_no')
            ->where('rev.document_no', '!=', '');
        if ($subTypeId) {
            $base->where('dr.sub_type_id', $subTypeId);
        } else {
            $base->whereNull('dr.sub_type_id');
        }

        $rows = collect();
        foreach (array_chunk($requestIds, 2000) as $chunk) {
            $rows = $rows->concat(
                (clone $base)->whereIn('dr.id', $chunk)->orderBy('ml.id')->get([
                    'dr.id as request_id',
                    'ml.doc_no',
                    'rev.document_no',
                ])
            );
        }

        $refs = [];
        $byRef = [];
        $docNos = [];
        $latest = [];
        foreach ($rows as $row) {
            $requestId = (int) $row->request_id;
            $holder = trim((string) ($row->doc_no ?? ''));
            $ref = trim((string) ($row->document_no ?? ''));
            if ($holder !== '') {
                $docNos[$requestId][strtolower($holder)] = $holder;
                $latest[$requestId] = $holder;
            }
            if ($ref === '') {
                continue;
            }
            $refs[$requestId][strtolower($ref)] = $ref;
            $byRef[strtolower($ref)][$requestId] = $requestId;
        }
        foreach ($refs as $requestId => $set) {
            $refs[$requestId] = array_values($set);
        }
        foreach ($byRef as $key => $set) {
            $byRef[$key] = array_values($set);
        }

        return $memo[$memoKey] = [
            'refs' => $refs,
            'by_ref' => $byRef,
            'doc_nos' => $docNos,
            'latest_doc_no' => $latest,
        ];
    }

    /**
     * Distinct non-empty revised_from values on registrations for these doc numbers.
     * @param  list<string>  $docNos
     * @return list<string>
     */
    private static function lineageRootsForDocNos(
        array $docNos,
        int $docTypeId,
        ?int $subTypeId,
        array $requestIds,
        bool $includeTrashed = false
    ): array {
        if ($docNos === []
            || !self::hasColumnCached('dcs_masterlist_registration', 'revised_from_doc_no')) {
            return [];
        }

        $query = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->whereIn('ml.request_id', $requestIds)
            ->whereIn('ml.doc_no', $docNos)
            ->whereNotNull('ml.revised_from_doc_no')
            ->where('ml.revised_from_doc_no', '!=', '')
            ->where('dr.doc_type_id', $docTypeId);

        if ($subTypeId) {
            $query->where('dr.sub_type_id', $subTypeId);
        } else {
            $query->whereNull('dr.sub_type_id');
        }
        if (!$includeTrashed) {
            self::applyNotDeleted($query, 'dr');
        }

        $roots = [];
        foreach ($query->distinct()->pluck('ml.revised_from_doc_no') as $root) {
            $root = trim((string) $root);
            if ($root !== '') {
                $roots[strtolower($root)] = $root;
            }
        }

        return array_values($roots);
    }

    /**
     * Doc numbers whose tip row shares the same lineage root (revised_from).
     * @return list<string>
     */
    private static function peerDocNosWithLineageRoot(
        string $lineageRoot,
        int $docTypeId,
        ?int $subTypeId,
        array $requestIds,
        bool $includeTrashed = false
    ): array {
        $lineageRoot = trim($lineageRoot);
        if ($lineageRoot === ''
            || !self::hasColumnCached('dcs_masterlist_registration', 'revised_from_doc_no')) {
            return [];
        }

        $query = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->whereIn('ml.request_id', $requestIds)
            ->where('ml.revised_from_doc_no', $lineageRoot)
            ->where('dr.doc_type_id', $docTypeId);

        if ($subTypeId) {
            $query->where('dr.sub_type_id', $subTypeId);
        } else {
            $query->whereNull('dr.sub_type_id');
        }
        if (!$includeTrashed) {
            self::applyNotDeleted($query, 'dr');
        }

        $docNos = $query
            ->distinct()
            ->pluck('ml.doc_no')
            ->map(fn ($no) => trim((string) $no))
            ->filter(fn ($no) => $no !== '')
            ->values()
            ->all();

        $docNos[] = $lineageRoot;

        $unique = [];
        foreach ($docNos as $no) {
            $unique[strtolower($no)] = $no;
        }

        return array_values($unique);
    }

    /**
     * Doc numbers an older revision moved to after masterlist renumber (not new higher revisions).
     * @return list<string>
     */
    private static function forwardRenumberDocNos(
        string $fromDocNo,
        int $docTypeId,
        ?int $subTypeId,
        array $requestIds,
        bool $includeTrashed = false
    ): array {
        $fromDocNo = trim($fromDocNo);
        if ($fromDocNo === ''
            || !self::hasColumnCached('dcs_masterlist_registration', 'revised_from_doc_no')) {
            return [];
        }

        $maxRevQuery = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->whereIn('ml.request_id', $requestIds)
            ->where('ml.doc_no', $fromDocNo)
            ->where('dr.doc_type_id', $docTypeId);
        if ($subTypeId) {
            $maxRevQuery->where('dr.sub_type_id', $subTypeId);
        } else {
            $maxRevQuery->whereNull('dr.sub_type_id');
        }
        if (!$includeTrashed) {
            self::applyNotDeleted($maxRevQuery, 'dr');
        }

        $maxRev = (int) ($maxRevQuery->max('ml.revise_no') ?? 0);

        $childQuery = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->whereIn('ml.request_id', $requestIds)
            ->where('ml.revised_from_doc_no', $fromDocNo)
            ->where('ml.doc_no', '!=', $fromDocNo)
            ->where('ml.revise_no', '<', $maxRev)
            ->where('dr.doc_type_id', $docTypeId);

        if ($subTypeId) {
            $childQuery->where('dr.sub_type_id', $subTypeId);
        } else {
            $childQuery->whereNull('dr.sub_type_id');
        }
        if (!$includeTrashed) {
            self::applyNotDeleted($childQuery, 'dr');
        }

        return $childQuery
            ->distinct()
            ->pluck('ml.doc_no')
            ->map(fn ($no) => trim((string) $no))
            ->filter(fn ($no) => $no !== '')
            ->values()
            ->all();
    }

    /**
     * Builds or formats data for build renumber chain.
     */
    private static function buildRenumberChain(string $docNo, int $docTypeId, ?int $subTypeId, array $requestIds, bool $includeTrashed = false): array
    {
        $docNo = trim($docNo);
        if ($docNo === '') {
            return [];
        }

        $chain = [];
        $seen = [];
        $current = $docNo;

        while ($current !== '' && !isset($seen[strtolower($current)])) {
            $seen[strtolower($current)] = true;
            $chain[] = $current;

            if (!self::hasColumnCached('dcs_masterlist_registration', 'revised_from_doc_no')) {
                break;
            }

            // Prefer any family member with a lineage link (not only Latest tip).
            $fromQuery = DB::table('dcs_masterlist_registration as ml')
                ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                ->whereIn('ml.request_id', $requestIds)
                ->where('ml.doc_no', $current)
                ->where('dr.doc_type_id', $docTypeId)
                ->whereNotNull('ml.revised_from_doc_no')
                ->where('ml.revised_from_doc_no', '!=', '');

            if ($subTypeId) {
                $fromQuery->where('dr.sub_type_id', $subTypeId);
            } else {
                $fromQuery->whereNull('dr.sub_type_id');
            }
            if (!$includeTrashed) {
                self::applyNotDeleted($fromQuery, 'dr');
            }

            $from = trim((string) ($fromQuery
                ->orderByDesc('ml.revise_no')
                ->orderByDesc('ml.id')
                ->value('ml.revised_from_doc_no') ?? ''));

            if ($from === '' || strcasecmp($from, $current) === 0) {
                break;
            }

            $current = $from;
        }

        return $chain;
    }

    /**
     * Helper used for doc nos share lineage.
     */
    private static function docNosShareLineage(string $docNoA, string $docNoB, int $docTypeId, ?int $subTypeId): bool
    {
        $a = trim($docNoA);
        $b = trim($docNoB);
        if ($a === '' || $b === '') {
            return false;
        }
        if (strcasecmp($a, $b) === 0) {
            return true;
        }

        $visibleIds = self::visibleRequestIds();
        $family = array_map('strtolower', self::expandRenumberFamily($a, $docTypeId, $subTypeId, $visibleIds));

        return in_array(strtolower($b), $family, true);
    }

    /**
     * All doc nos in a renumber family (walk revised_from backward and forward).
     * @return list<string>
     */
    public static function expandRenumberFamily(string $docNo, int $docTypeId, ?int $subTypeId, array $visibleIds): array
    {
        $docNo = trim($docNo);
        if ($docNo === '') {
            return [];
        }

        $family = [];
        $seen = [];
        $queue = [$docNo];

        while ($queue !== []) {
            $current = trim((string) array_shift($queue));
            $key = strtolower($current);
            if ($current === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $family[] = $current;

            foreach (self::buildRenumberChain($current, $docTypeId, $subTypeId, $visibleIds) as $prior) {
                if (!isset($seen[strtolower($prior)])) {
                    $queue[] = $prior;
                }
            }

            if (!self::hasColumnCached('dcs_masterlist_registration', 'revised_from_doc_no')) {
                continue;
            }

            $childQuery = DB::table('dcs_masterlist_registration as ml')
                ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
                ->whereIn('ml.request_id', $visibleIds)
                ->where('ml.revised_from_doc_no', $current)
                ->where('dr.doc_type_id', $docTypeId);

            if ($subTypeId) {
                $childQuery->where('dr.sub_type_id', $subTypeId);
            } else {
                $childQuery->whereNull('dr.sub_type_id');
            }

            foreach ($childQuery->distinct()->pluck('ml.doc_no') as $childNo) {
                $child = trim((string) $childNo);
                if ($child !== '' && !isset($seen[strtolower($child)])) {
                    $queue[] = $child;
                }
            }
        }

        return $family;
    }

    /**
     * Active revise_no values across the whole renumber family for a doc no.
     * @return list<int>
     */
    public static function familyReviseNumbers(
        string $docNo,
        int $docTypeId,
        ?int $subTypeId,
        array $visibleIds,
        int $excludeRequestId = 0
    ): array {
        $family = self::expandRenumberFamily($docNo, $docTypeId, $subTypeId, $visibleIds);
        if ($family === []) {
            $family = [trim($docNo)];
        }

        $query = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->whereIn('ml.request_id', $visibleIds)
            ->whereIn('ml.doc_no', $family)
            ->where('dr.doc_type_id', $docTypeId);

        if ($subTypeId) {
            $query->where('dr.sub_type_id', $subTypeId);
        } else {
            $query->whereNull('dr.sub_type_id');
        }

        if (self::hasColumnCached('dcs_masterlist_registration', 'revision_status')) {
            $query->whereIn('ml.revision_status', ['latest', 'obsolete', 'superseded']);
        }
        // Drafts use revision_status=obsolete — never treat them as occupying a Rev.
        if (self::hasColumnCached('dcs_document_requests', 'is_draft')) {
            $query->where(function ($q) {
                $q->where('dr.is_draft', false)->orWhereNull('dr.is_draft');
            });
        }
        if ($excludeRequestId > 0) {
            $query->where('ml.request_id', '!=', $excludeRequestId);
        }

        return $query
            ->orderBy('ml.revise_no')
            ->pluck('ml.revise_no')
            ->map(fn ($n) => (int) $n)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Family revisions with scanned masterlist URLs (for DRR: previous vs new upload).
     *
     * DEBUG: missing/wrong scan path → check upload/naming here.
     * @return list<array{revise_no:int,doc_no:string,scanned_copy_url:?string}>
     */
    public static function familyRevisionScans(
        string $docNo,
        int $docTypeId,
        ?int $subTypeId,
        array $visibleIds,
        int $excludeRequestId = 0
    ): array {
        $family = self::expandRenumberFamily($docNo, $docTypeId, $subTypeId, $visibleIds);
        if ($family === []) {
            $family = [trim($docNo)];
        }

        $query = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->whereIn('ml.request_id', $visibleIds)
            ->whereIn('ml.doc_no', $family)
            ->where('dr.doc_type_id', $docTypeId);

        if ($subTypeId) {
            $query->where('dr.sub_type_id', $subTypeId);
        } else {
            $query->whereNull('dr.sub_type_id');
        }

        if (self::hasColumnCached('dcs_masterlist_registration', 'revision_status')) {
            $query->whereIn('ml.revision_status', ['latest', 'obsolete', 'superseded']);
        }
        if (self::hasColumnCached('dcs_document_requests', 'is_draft')) {
            $query->where(function ($q) {
                $q->where('dr.is_draft', false)->orWhereNull('dr.is_draft');
            });
        }
        if ($excludeRequestId > 0) {
            $query->where('ml.request_id', '!=', $excludeRequestId);
        }

        return $query
            ->orderBy('ml.revise_no')
            ->orderByDesc('ml.id')
            ->get(['ml.revise_no', 'ml.doc_no', 'ml.scanned_masterlist'])
            ->unique(fn ($row) => (int) $row->revise_no)
            ->values()
            ->map(fn ($row) => [
                'revise_no' => (int) $row->revise_no,
                'doc_no' => (string) $row->doc_no,
                'scanned_copy_url' => $row->scanned_masterlist
                    ? self::scanUrl($row->scanned_masterlist, false)
                    : null,
            ])
            ->all();
    }

    /**
     * Helper used for latest masterlist for doc no.
     */
    private static function latestMasterlistForDocNo(
        string $docNo,
        int $docTypeId,
        ?int $subTypeId,
        array $visibleIds
    ): ?object {
        $query = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->whereIn('ml.request_id', $visibleIds)
            ->where('ml.doc_no', $docNo)
            ->where('dr.doc_type_id', $docTypeId);

        if ($subTypeId) {
            $query->where('dr.sub_type_id', $subTypeId);
        } else {
            $query->whereNull('dr.sub_type_id');
        }
        if (self::supportsDrafts()) {
            $query->where(function ($draft) {
                $draft->where('dr.is_draft', false)->orWhereNull('dr.is_draft');
            });
        }

        return $query
            ->orderByDesc('ml.revise_no')
            ->orderByDesc('ml.id')
            ->select('ml.*')
            ->first();
    }

    /**
     * Helper used for masterlist revisions for doc no.
     */
    private static function masterlistRevisionsForDocNo(
        string $docNo,
        int $docTypeId,
        ?int $subTypeId,
        array $visibleIds
    ): array {
        $query = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->whereIn('ml.request_id', $visibleIds)
            ->where('ml.doc_no', $docNo)
            ->where('dr.doc_type_id', $docTypeId);

        if ($subTypeId) {
            $query->where('dr.sub_type_id', $subTypeId);
        } else {
            $query->whereNull('dr.sub_type_id');
        }

        $cols = [
            'ml.id as masterlist_id',
            'ml.request_id',
            'ml.doc_no',
            'ml.doc_title',
            'ml.revise_no',
            'ml.effectivity_date',
            'ml.scanned_masterlist',
        ];
        if (self::supportsRevisionStatus()) {
            $cols[] = 'ml.revision_status';
        }
        if (self::hasColumnCached('dcs_masterlist_registration', 'originator_name')) {
            $cols[] = 'ml.originator_name';
        }
        if (self::supportsAllowsRevisionColumn()) {
            $cols[] = 'ml.allows_revision';
        }
        if (self::hasColumnCached('dcs_masterlist_registration', 'stack_group')) {
            $cols[] = 'ml.stack_group';
        }

        $rows = $query
            ->orderByDesc('ml.revise_no')
            ->orderByDesc('ml.id')
            ->get($cols);
        self::attachOriginatorNames($rows);

        $purposeByRequest = [];
        if (self::hasColumnCached('dcs_document_change_notice', 'brief_purpose')) {
            $purposeIds = $rows
                ->filter(fn ($row) => (int) ($row->revise_no ?? 0) > 0)
                ->pluck('request_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
            if ($purposeIds !== []) {
                $purposeByRequest = DB::table('dcs_document_change_notice')
                    ->whereIn('request_id', $purposeIds)
                    ->pluck('brief_purpose', 'request_id')
                    ->all();
            }
        }

        return $rows
            ->map(function ($row) use ($purposeByRequest) {
                $purpose = $purposeByRequest[(int) $row->request_id] ?? null;
                $row->brief_purpose = $purpose !== null && trim((string) $purpose) !== ''
                    ? trim((string) $purpose)
                    : null;

                return self::mapDocumentRevisionRow($row);
            })
            ->values()
            ->all();
    }

    /**
     * Helper used for map document revision row.
     */
    private static function mapDocumentRevisionRow(object $row): array
    {
        return [
            'masterlist_id' => $row->masterlist_id,
            'request_id' => $row->request_id,
            'doc_no' => $row->doc_no,
            'doc_title' => $row->doc_title,
            'revise_no' => (int) $row->revise_no,
            'revision_status' => ($row->revision_status ?? null) ?: 'latest',
            'originator_name' => property_exists($row, 'originator_name') ? ($row->originator_name ?? null) : null,
            'stack_group' => property_exists($row, 'stack_group') ? ($row->stack_group ?? null) : null,
            'allows_revision' => property_exists($row, 'allows_revision') ? $row->allows_revision : null,
            'effectivity_date' => $row->effectivity_date
                ? Carbon::parse($row->effectivity_date)->format('Y-m-d')
                : null,
            'effectivity_date_label' => $row->effectivity_date
                ? self::formatDisplayDate($row->effectivity_date)
                : null,
            'brief_purpose' => $row->brief_purpose ?? null,
            'scanned_copy_url' => $row->scanned_masterlist
                ? self::scanUrl($row->scanned_masterlist, false)
                : null,
            'scanned_copy_path' => $row->scanned_masterlist,
            'label' => ($row->doc_no ?: 'No number') . ' — Rev ' . (int) $row->revise_no
                . (($row->revision_status ?? '') === 'obsolete' ? ' (Obsolete)' : ''),
        ];
    }

    // =====================================================================
    // SECTION: PREVIEW PAYLOADS — checklist / edit history / checksum
    // =====================================================================
    
    /**
     * Helper used for document checklist preview.
     */
    public static function documentChecklistPreview(int $requestId, string $type): array
    {
        self::assertFullDcsUser();

        $allowed = ['drf', 'dcn', 'masterlist', 'approval', 'distribution', 'retrieval', 'file'];
        if (!in_array($type, $allowed, true)) {
            abort(404);
        }

        $visibleIds = self::visibleRequestIds();
        if (!in_array((int) $requestId, $visibleIds, true)) {
            abort(404);
        }

        $preview = match ($type) {
            'drf' => self::previewDrf($requestId),
            'dcn' => self::previewDcn($requestId),
            'masterlist' => self::previewMasterlist($requestId),
            'approval' => self::previewApproval($requestId),
            'distribution' => self::previewDistribution($requestId),
            'retrieval' => self::previewRetrieval($requestId),
            'file' => self::previewFile($requestId),
        };

        $preview['fields'] = array_merge(self::previewTypeFields($requestId), $preview['fields'] ?? []);

        return $preview;
    }

    /**
     * Field-level edit history for a registration (newest first).
     * @return array{title:string,type:string,entries:list<array<string,mixed>>,fields:list<array{label:string,value:string}>,sections:list<mixed>}
     */
    public static function documentEditHistory(int $requestId, bool $assertAccess = true): array
    {
        if ($assertAccess) {
            self::assertFullDcsUser();

            $visibleIds = self::visibleRequestIds();
            if (! in_array((int) $requestId, $visibleIds, true)) {
                abort(404);
            }
        }

        if (! DB::table('dcs_masterlist_registration')->where('request_id', $requestId)->exists()) {
            abort(404);
        }

        $reviseNo = (int) (DB::table('dcs_masterlist_registration')
            ->where('request_id', $requestId)
            ->value('revise_no') ?? 0);
        $entries = self::filterEditHistoryEntries(
            RegisterEditHistoryHelper::listForRequest($requestId),
            $requestId,
            $reviseNo,
            null,
            true
        );

        return [
            'title' => 'Edit History',
            'type' => 'edit_history',
            'entries' => $entries,
            'fields' => [],
            'sections' => [],
        ];
    }

    /**
     * Re-hash the masterlist scan for a registration and compare to the stored checksum.
     * @return array{ok: bool, match: bool|null, checksum: string|null, stored: string|null, message: string}
     */
    public static function verifyMasterlistChecksum(int $requestId): array
    {
        self::assertFullDcsUser();

        $visibleIds = self::visibleRequestIds();
        if (! in_array($requestId, $visibleIds, true)) {
            abort(404);
        }

        $ml = DB::table('dcs_masterlist_registration')->where('request_id', $requestId)->first();
        if (! $ml) {
            abort(404);
        }

        $path = trim((string) ($ml->scanned_masterlist ?? ''));
        $stored = self::hasColumnCached('dcs_masterlist_registration', 'file_checksum')
            ? (string) ($ml->file_checksum ?? '')
            : '';
        $algo = self::hasColumnCached('dcs_masterlist_registration', 'file_checksum_algo')
            ? (string) ($ml->file_checksum_algo ?? 'sha256')
            : 'sha256';

        return DocumentStorageService::verifyScanChecksum($path, $stored, $algo);
    }

    /**
     * Helper used for preview type fields.
     */
    private static function previewTypeFields(int $requestId): array
    {
        $row = DB::table('dcs_document_requests as dr')
            ->leftJoin('dcs_doc_types as dt', 'dt.id', '=', 'dr.doc_type_id')
            ->leftJoin('dcs_doc_types as st', 'st.id', '=', 'dr.sub_type_id')
            ->where('dr.id', $requestId)
            ->first(['dt.doc_type_name as type_name', 'st.doc_type_name as sub_type_name']);

        $fields = [];
        if (!empty($row?->type_name)) {
            $fields[] = self::previewField('Document Type', $row->type_name);
        }
        if (!empty($row?->sub_type_name)) {
            $fields[] = self::previewField('Sub Type', $row->sub_type_name);
        }

        return $fields;
    }

    /**
     * Helper used for preview field.
     */
    private static function previewField(string $label, mixed $value): array
    {
        if ($value === null || $value === '') {
            return ['label' => $label, 'value' => '—'];
        }

        return ['label' => $label, 'value' => (string) $value];
    }

    /**
     * Helper used for preview office rows.
     * @param  iterable<object|array>  $rows  each with office_name and optional copies
     * @return list<array{office:string,copies:?int}>
     */
    private static function previewOfficeRows(iterable $rows, bool $withCopies = false): array
    {
        $out = [];
        foreach ($rows as $row) {
            $name = is_array($row)
                ? (string) ($row['office_name'] ?? $row['name'] ?? '')
                : (string) ($row->office_name ?? '');
            $name = trim($name);
            if ($name === '') {
                continue;
            }
            $copies = null;
            if ($withCopies) {
                $raw = is_array($row) ? ($row['copies'] ?? 1) : ($row->copies ?? 1);
                $copies = max(1, (int) $raw);
            }
            $out[] = ['office' => $name, 'copies' => $copies];
        }

        return $out;
    }

    /**
     * Helper used for preview offices section.
     * @param  list<array{office:string,copies:?int}>  $offices
     * @return array{heading:string,offices:list<array{office:string,copies:?int}>,with_copies:bool}|null
     */
    private static function previewOfficesSection(string $heading, array $offices, bool $withCopies = false): ?array
    {
        if ($offices === []) {
            return null;
        }

        return [
            'heading' => $heading,
            'offices' => $offices,
            'with_copies' => $withCopies,
        ];
    }

    /**
     * Builds the print/preview data for an office DRF without saving.
     */
    private static function previewDrf(int $requestId): array
    {
        $drf = DB::table('dcs_document_request_form')->where('request_id', $requestId)->first();
        if (!$drf) {
            abort(404);
        }

        $offices = self::previewOfficeRows(
            DB::table('dcs_drf_offices as d')
                ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office') . ' as o', 'o.id', '=', 'd.office_id')
                ->where('d.document_request_form_id', $drf->id)
                ->get(['o.office_name'])
        );

        return [
            'title' => 'Document Request Form',
            'type' => 'drf',
            'doc_no' => null,
            'doc_title' => $drf->doc_title,
            'fields' => [
                self::previewField('DRF No.', $drf->drf_no),
                self::previewField('DRF Date', self::formatDisplayDate($drf->drf_date)),
                self::previewField('Receipt Date', self::formatDisplayDate($drf->drf_receipt_date)),
                self::previewField('Receipt Time', self::formatDisplayTime($drf->drf_receipt_time)),
                self::previewField('Document Title', $drf->doc_title),
            ],
            'sections' => array_values(array_filter([
                self::previewOfficesSection('Source Offices', $offices),
            ])),
        ];
    }

    /**
     * Builds the print/preview data for an office DCN without saving.
     */
    private static function previewDcn(int $requestId): array
    {
        $dcn = DB::table('dcs_document_change_notice')->where('request_id', $requestId)->first();
        if (!$dcn) {
            abort(404);
        }

        $offices = self::previewOfficeRows(
            DB::table('dcs_dcn_offices as d')
                ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office') . ' as o', 'o.id', '=', 'd.office_id')
                ->where('d.dcn_id', $dcn->id)
                ->get(['o.office_name'])
        );

        $justification = self::hasColumnCached('dcs_document_change_notice', 'brief_purpose')
            ? trim((string) ($dcn->brief_purpose ?? ''))
            : '';
        if ($justification === '' && self::hasTableCached('dcs_doc_revision')) {
            // Fall back to the first non-empty revision purpose (not shown as a section).
            $revPurpose = DB::table('dcs_doc_revision')
                ->where('dcn_id', $dcn->id)
                ->orderBy('id')
                ->pluck('brief_purpose')
                ->map(fn ($p) => trim((string) $p))
                ->first(fn ($p) => $p !== '');
            if (is_string($revPurpose) && $revPurpose !== '') {
                $justification = $revPurpose;
            }
        }

        return [
            'title' => 'Document Change Notice',
            'type' => 'dcn',
            'doc_no' => $dcn->dcn_no,
            'doc_title' => null,
            'fields' => [
                self::previewField('DCN No.', $dcn->dcn_no),
                self::previewField('DCN Date', self::formatDisplayDate($dcn->dcn_date)),
                self::previewField('Receipt Date', self::formatDisplayDate($dcn->dcn_receipt_date)),
                self::previewField('Receipt Time', self::formatDisplayTime($dcn->dcn_receipt_time)),
                self::previewField('Justification of Change', $justification !== '' ? $justification : null),
            ],
            'sections' => array_values(array_filter([
                self::previewOfficesSection('Offices', $offices),
            ])),
        ];
    }

    /**
     * Helper used for preview masterlist.
     */
    private static function previewMasterlist(int $requestId): array
    {
        $ml = DB::table('dcs_masterlist_registration')->where('request_id', $requestId)->first();
        if (!$ml) {
            abort(404);
        }
        self::attachOriginatorNames([$ml]);

        $offices = self::previewOfficeRows(
            DB::table('dcs_masterlist_source_offices as s')
                ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office') . ' as o', 'o.id', '=', 's.office_id')
                ->where('s.masterlist_id', $ml->id)
                ->get(['o.office_name'])
        );

        return [
            'title' => 'Masterlist Registration',
            'type' => 'masterlist',
            'doc_no' => $ml->doc_no,
            'doc_title' => $ml->doc_title,
            'fields' => [
                self::previewField('Document No.', $ml->doc_no),
                self::previewField('Document Title', $ml->doc_title),
                self::previewField('Revision No.', $ml->revise_no),
                self::previewField('Receipt Date', self::formatDisplayDate($ml->doc_receipt_date)),
                self::previewField('Receipt Time', self::formatDisplayTime($ml->doc_receipt_time)),
                self::previewField('Registered Date', self::formatDisplayDate($ml->doc_registered_date)),
                self::previewField('Registered Time', self::formatDisplayTime($ml->doc_registered_time)),
                self::previewField('Effectivity Date', self::formatDisplayDate($ml->effectivity_date)),
                self::previewField('No. of Pages', $ml->no_pages),
                self::previewField('Originator', $ml->originator_name ?? null),
                self::previewField('Deadline', $ml->deadline ? self::formatDisplayDate($ml->deadline) : 'N/A'),
                self::previewField('Time Spent (mins)', $ml->time_spent),
            ],
            'sections' => array_values(array_filter([
                self::previewOfficesSection('Source Offices', $offices),
            ])),
        ];
    }

    /**
     * Helper used for preview file.
     */
    private static function previewFile(int $requestId): array
    {
        $ml = DB::table('dcs_masterlist_registration')->where('request_id', $requestId)->first();
        if (! $ml) {
            abort(404);
        }
        self::attachOriginatorNames([$ml]);
        self::attachMasterlistKeywords([$ml]);

        $path = trim((string) ($ml->scanned_masterlist ?? ''));
        $previewUrl = $path !== '' ? self::scanUrl($path, false) : null;
        $checksum = self::hasColumnCached('dcs_masterlist_registration', 'file_checksum')
            ? trim((string) ($ml->file_checksum ?? ''))
            : '';
        $algo = self::hasColumnCached('dcs_masterlist_registration', 'file_checksum_algo')
            ? trim((string) ($ml->file_checksum_algo ?? 'sha256'))
            : 'sha256';
        $size = self::hasColumnCached('dcs_masterlist_registration', 'file_size')
            ? (int) ($ml->file_size ?? 0)
            : 0;
        // Older registrations (and some revises) store the scan path but never
        // filled file_size / checksum. Resolve from disk so Documented Information is truthful.
        if ($size <= 0 && $path !== '') {
            $size = DocumentStorageService::dcsPathFileSize($path);
            if (
                $size > 0
                && self::hasColumnCached('dcs_masterlist_registration', 'file_size')
                && ! empty($ml->id)
            ) {
                try {
                    DB::table('dcs_masterlist_registration')
                        ->where('id', (int) $ml->id)
                        ->where(function ($q) {
                            $q->whereNull('file_size')->orWhere('file_size', 0);
                        })
                        ->update(['file_size' => $size]);
                } catch (\Throwable) {
                    // Display still works even if backfill fails.
                }
            }
        }
        if ($checksum === '' && $path !== '' && self::hasColumnCached('dcs_masterlist_registration', 'file_checksum')) {
            $scanBytes = DocumentStorageService::getFileContent($path, true);
            if (is_string($scanBytes) && $scanBytes !== '') {
                $checksum = hash('sha256', $scanBytes);
                $algo = 'sha256';
                if (! empty($ml->id)) {
                    try {
                        $patch = [
                            'file_checksum' => $checksum,
                            'file_checksum_algo' => 'sha256',
                        ];
                        if (self::hasColumnCached('dcs_masterlist_registration', 'file_mime')) {
                            $existingMime = trim((string) ($ml->file_mime ?? ''));
                            if ($existingMime === '') {
                                $patch['file_mime'] = 'application/pdf';
                            }
                        }
                        DB::table('dcs_masterlist_registration')
                            ->where('id', (int) $ml->id)
                            ->where(function ($q) {
                                $q->whereNull('file_checksum')->orWhere('file_checksum', '');
                            })
                            ->update($patch);
                    } catch (\Throwable) {
                        // Display still works even if backfill fails.
                    }
                }
            }
        }
        $mime = self::hasColumnCached('dcs_masterlist_registration', 'file_mime')
            ? trim((string) ($ml->file_mime ?? ''))
            : '';
        if ($mime === '' && $path !== '') {
            $mime = 'application/pdf';
        }

        $registrant = null;
        $creatorId = (int) ($ml->created_by ?? 0);
        if ($creatorId < 1) {
            $creatorId = (int) (DB::table('dcs_document_requests')->where('id', $requestId)->value('created_by') ?? 0);
        }
        if ($creatorId > 0) {
            $detailsTable = self::hasTableCached('sys_account_details') ? 'sys_account_details' : 'account_details';
            if (self::hasTableCached($detailsTable)) {
                $details = DB::table($detailsTable)->where('account_id', $creatorId)->first(['first_name', 'last_name']);
                $registrant = trim(trim((string) ($details->first_name ?? '')) . ' ' . trim((string) ($details->last_name ?? '')));
            }
            if ($registrant === null || $registrant === '') {
                $accountTable = self::hasTableCached('sys_accounts') ? 'sys_accounts' : 'accounts';
                if (self::hasTableCached($accountTable)) {
                    $registrant = trim((string) (DB::table($accountTable)->where('id', $creatorId)->value('username') ?? ''));
                }
            }
        }

        $keywords = $ml->keywords ?? null;
        $modified = null;
        if (! empty($ml->updated_at)) {
            $modified = self::formatDisplayDate($ml->updated_at);
            try {
                $modified .= ' ' . \Carbon\Carbon::parse($ml->updated_at)->format('h:i A');
            } catch (\Throwable) {
            }
        }

        $checksumStatus = $path === ''
            ? 'No scanned file'
            : ($checksum !== '' ? 'Saved' : 'Missing');
        $checksumDisplay = $checksum !== ''
            ? strtoupper($algo !== '' ? $algo : 'sha256') . ' ' . $checksum
            : '—';

        $fields = [
            self::previewField('Document Title', $ml->doc_title),
            self::previewField('Keywords', $keywords),
            self::previewField('Author / Creator', $ml->originator_name ?? null),
            self::previewField('Receipt Date', self::formatDisplayDate($ml->doc_receipt_date)),
            self::previewField('Registered Date', self::formatDisplayDate($ml->doc_registered_date)),
            self::previewField('Effectivity Date', self::formatDisplayDate($ml->effectivity_date)),
            self::previewField('Last Modified', $modified),
            self::previewField('File Format', $path !== '' ? ($mime !== '' ? $mime : 'application/pdf') : null),
            self::previewField('File Size', $size > 0 ? self::formatFileSize($size) : null),
            self::previewField('Storage Path', $path !== '' ? $path : null),
            self::previewField('Registrant', $registrant !== '' ? $registrant : null),
        ];
        // Integrity metadata for the scanned masterlist (detect replaced/corrupt files).
        if ($path !== '') {
            $fields[] = self::previewField('Checksum', $checksumDisplay);
            $fields[] = self::previewField('Checksum Status', $checksumStatus);
        }

        return [
            'title' => 'Documented Information',
            'type' => 'file',
            'doc_no' => $ml->doc_no,
            'doc_title' => $ml->doc_title,
            'preview_url' => $previewUrl,
            'can_verify' => $checksum !== '' && $path !== '',
            'checksum_status' => $path !== '' ? $checksumStatus : 'No scanned file',
            'has_file' => $path !== '',
            'fields' => $fields,
            'sections' => $path === ''
                ? [[
                    'heading' => 'Scanned copy',
                    'items' => ['No scanned masterlist PDF is attached to this registration.'],
                ]]
                : [],
        ];
    }

    /**
     * Builds or formats data for format file size.
     */
    private static function formatFileSize(int $bytes): string
    {
        if ($bytes < 1024) {
            return $bytes . ' B';
        }
        if ($bytes < 1048576) {
            return round($bytes / 1024, 1) . ' KB';
        }

        return round($bytes / 1048576, 2) . ' MB';
    }

    /**
     * Helper used for preview approval.
     */
    private static function previewApproval(int $requestId): array
    {
        $doc = DB::table('dcs_document_requests')->where('id', $requestId)->first();
        if (!$doc || ($doc->approval_status ?? '') !== 'applicable') {
            abort(404);
        }

        $approval = DB::table('dcs_approval_records as ar')
            ->leftJoin('dcs_approval_body as ab', 'ab.id', '=', 'ar.approval_body_id')
            ->where('ar.request_id', $requestId)
            ->first(['ab.approval_name', 'ar.approval_date', 'ar.approval_no']);

        return [
            'title' => 'Approving Body',
            'type' => 'approval',
            'doc_no' => null,
            'doc_title' => null,
            'fields' => [
                self::previewField('Approving Body', $approval?->approval_name),
                self::previewField('Approval Date', self::formatDisplayDate($approval?->approval_date)),
                self::previewField('Approval No.', $approval?->approval_no),
            ],
            'sections' => [],
        ];
    }

    /**
     * Helper used for preview distribution.
     */
    private static function previewDistribution(int $requestId): array
    {
        $dist = DB::table('dcs_document_distribution')->where('request_id', $requestId)->first();
        if (!$dist) {
            abort(404);
        }

        $offices = self::previewOfficeRows(
            DB::table('dcs_distribution_offices as d')
                ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office') . ' as o', 'o.id', '=', 'd.office_id')
                ->where('d.distribution_id', $dist->id)
                ->orderBy('o.office_name')
                ->get(['o.office_name', 'd.copies']),
            true
        );

        return [
            'title' => 'Document Distribution',
            'type' => 'distribution',
            'doc_no' => null,
            'doc_title' => null,
            'fields' => [
                self::previewField('Distribution Date (Actual)', self::formatDisplayDate($dist->doc_distribution_date_actual)),
                self::previewField('Distribution Time (Actual)', self::formatDisplayTime($dist->doc_distribution_time_actual)),
                self::previewField('Distribution Date (File)', self::formatDisplayDate($dist->doc_distribution_date_file)),
                self::previewField('Distribution Time (File)', self::formatDisplayTime($dist->doc_distribution_time_file)),
                self::previewField('Time Spent (mins)', $dist->time_spent),
                self::previewField('Remarks', $dist->remarks),
            ],
            'sections' => array_values(array_filter([
                self::previewOfficesSection('Distribution Offices', $offices, true),
            ])),
        ];
    }

    /**
     * Helper used for preview retrieval.
     */
    private static function previewRetrieval(int $requestId): array
    {
        $ret = DB::table('dcs_document_retrieval')->where('request_id', $requestId)->first();
        if (!$ret) {
            abort(404);
        }

        $offices = self::previewOfficeRows(
            DB::table('dcs_retrieval_offices as r')
                ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office') . ' as o', 'o.id', '=', 'r.office_id')
                ->where('r.retrieval_id', $ret->id)
                ->orderBy('o.office_name')
                ->get(['o.office_name', 'r.copies']),
            true
        );

        return [
            'title' => 'Document Retrieval',
            'type' => 'retrieval',
            'doc_no' => null,
            'doc_title' => null,
            'fields' => [],
            'sections' => array_values(array_filter([
                self::previewOfficesSection('Retrieval Offices', $offices, true),
            ])),
        ];
    }

    // =====================================================================
    // SECTION: LIVE VALIDATION — checkDocNo / checkRevNo / checkSyllabiContext / checkDrfNo
    // =====================================================================
    
    /**
     * Checks whether a document number is free or conflicts with existing docs.
     *
     * DEBUG: doc-no validation wrong → DocumentNumberSeriesHelper + this.
     */
    public static function checkDocNo(Request $request)
    {
        $docNo = trim((string) $request->input('doc_no'));
        $docTypeId = (int) $request->input('doc_type_id');
        $subTypeId = $request->input('sub_type_id');
        $excludeRequestId = (int) $request->input('exclude_request_id', 0);
        $relatedFrom = trim((string) $request->input('related_from', ''));

        if ($docNo === '') {
            $requestId = (int) $request->input('request_id');
            $masterlistId = (int) $request->input('masterlist_id');
            $latest = null;
            if ($masterlistId > 0) {
                $latest = DB::table('dcs_masterlist_registration')->where('id', $masterlistId)->first();
            } elseif ($requestId > 0) {
                $latest = DB::table('dcs_masterlist_registration')
                    ->where('request_id', $requestId)
                    ->orderByDesc('revise_no')
                    ->orderByDesc('id')
                    ->first();
            }
            if (! $latest) {
                return ['exists' => false, 'message' => 'No document number provided.'];
            }
            $resolvedNo = trim((string) ($latest->doc_no ?? ''));
            if ($resolvedNo !== '') {
                $request->merge(['doc_no' => $resolvedNo]);

                return self::checkDocNo($request);
            }

            self::attachOriginatorNames([$latest]);
            $sourceOffices = DB::table('dcs_masterlist_source_offices as s')
                ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office').' as o', 'o.id', '=', 's.office_id')
                ->where('s.masterlist_id', $latest->id)
                ->get(['o.office_name']);
            $latestDistribution = DB::table('dcs_document_distribution')
                ->where('request_id', $latest->request_id)
                ->first();
            $latestDistributionOffices = [];
            if ($latestDistribution) {
                $latestDistributionOffices = DB::table('dcs_distribution_offices as d')
                    ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office').' as o', 'o.id', '=', 'd.office_id')
                    ->where('d.distribution_id', $latestDistribution->id)
                    ->orderBy('d.sort_order')
                    ->orderBy('d.id')
                    ->get(['d.office_id', 'o.office_name', 'd.copies'])
                    ->map(fn ($o) => [
                        'office_id' => $o->office_id,
                        'office_name' => $o->office_name ?? 'Unknown Office',
                        'copies' => $o->copies ?? 1,
                    ])
                    ->values();
            }

            return [
                'exists' => true,
                'allows_revision' => self::effectiveTypeAllowsRevision(
                    $docTypeId,
                    $subTypeId ? (int) $subTypeId : null
                ),
                'same_family' => true,
                'message' => 'Document found.',
                'next_rev' => ((int) ($latest->revise_no ?? 0)) + 1,
                'latest_rev' => (int) ($latest->revise_no ?? 0),
                'taken_revs' => [(int) ($latest->revise_no ?? 0)],
                'revision_scans' => [],
                'latest_scanned_copy_url' => $latest->scanned_masterlist
                    ? self::scanUrl($latest->scanned_masterlist, false)
                    : null,
                'existing_request_id' => (int) $latest->request_id,
                'copies' => [[
                    'request_id' => (int) $latest->request_id,
                    'doc_title' => $latest->doc_title,
                    'revise_no' => (int) ($latest->revise_no ?? 0),
                    'originator_name' => $latest->originator_name ?? null,
                    'revision_status' => strtolower(trim((string) ($latest->revision_status ?? 'latest'))),
                    'effectivity_date' => $latest->effectivity_date
                        ? Carbon::parse($latest->effectivity_date)->format('m-d-Y')
                        : null,
                ]],
                'revision_status' => strtolower(trim((string) ($latest->revision_status ?? 'latest'))),
                'latest_title' => $latest->doc_title,
                'latest_originator' => $latest->originator_name ?? null,
                'revision_count' => 1,
                'latest_distribution_offices' => $latestDistributionOffices,
                'already_retrieved_offices' => [],
                'latest_source_unit' => $sourceOffices->pluck('office_name')->filter()->implode(', '),
                'latest_effectivity_date' => $latest->effectivity_date
                    ? Carbon::parse($latest->effectivity_date)->format('Y-m-d')
                    : null,
                'latest_no_pages' => $latest->no_pages,
                'latest_deadline' => $latest->deadline
                    ? Carbon::parse($latest->deadline)->format('Y-m-d')
                    : null,
                'latest_brief_purpose' => null,
                'latest_keywords' => $latest->keywords ?? null,
                'latest_related_documents' => [],
                'latest_approval_status' => null,
                'latest_approval_body_id' => null,
                'latest_approval_no' => null,
                'masterlist_id' => (int) $latest->id,
                'recurring_syllabi' => self::recurringSyllabiContextForRequest((int) $latest->request_id),
            ];
        }

        $result = RegisterPersistHelper::findMatchingRegistrationRows(
            $docNo,
            $docTypeId,
            $subTypeId ? (int) $subTypeId : null
        );
        if (
            ! ($result['found'] ?? false)
            && $request->boolean('include_drafts')
            && in_array($result['reason'] ?? '', ['wrong_subtype', 'wrong_type'], true)
        ) {
            $result = RegisterPersistHelper::findMatchingRegistrationRows(
                $docNo,
                $docTypeId,
                $subTypeId ? (int) $subTypeId : null,
                true
            );
        }

        if ($result['found']) {
            $matches = $result['matches'];
            $draftMatches = collect();
            if (self::supportsDrafts()) {
                $draftMatches = $matches->filter(fn ($row) => ! empty($row->is_draft))->values();
                if ($excludeRequestId > 0) {
                    $draftMatches = $draftMatches->filter(fn ($row) => (int) $row->id !== $excludeRequestId)->values();
                }
            }
            // Draft rows must not make a Doc No look "already registered" while still being edited.
            if (self::supportsDrafts() && ! $request->boolean('include_drafts')) {
                $matches = $matches->filter(fn ($row) => empty($row->is_draft))->values();
            }
            if ($excludeRequestId > 0) {
                $matches = $matches->filter(fn ($row) => (int) $row->id !== $excludeRequestId)->values();
            }
            if ($matches->isEmpty()) {
                // Only other drafts use this number — warn so New registration does not silently collide.
                if ($draftMatches->isNotEmpty()) {
                    $draft = $draftMatches->first();
                    $draftMl = DB::table('dcs_masterlist_registration')
                        ->where('request_id', (int) $draft->id)
                        ->orderByDesc('revise_no')
                        ->orderByDesc('id')
                        ->first();

                    return [
                        'exists' => false,
                        'draft_exists' => true,
                        'draft_only' => true,
                        'draft_request_id' => (int) $draft->id,
                        'draft_title' => $draftMl->doc_title ?? null,
                        'existing_request_id' => (int) $draft->id,
                        'latest_title' => $draftMl->doc_title ?? null,
                        'message' => 'This document number is already used in a draft'
                            .(! empty($draftMl->doc_title) ? ' ("'.$draftMl->doc_title.'")' : '')
                            .'. Choose another number, open that draft, or register another copy.',
                        'next_rev' => null,
                    ];
                }

                return [
                    'exists' => false,
                    'is_self' => true,
                    'message' => 'This is the current document number.',
                    'next_rev' => null,
                ];
            }
            $result['matches'] = $matches;
            $matchIds = $matches->pluck('id');
            $publishedIds = $matches->filter(fn ($row) => empty($row->is_draft))->pluck('id');
            $latest = DB::table('dcs_masterlist_registration')
                ->whereIn('request_id', $publishedIds->isNotEmpty() ? $publishedIds : $matchIds)
                ->where('doc_no', $docNo)
                ->orderByDesc('revise_no')
                ->first();
            $result['latest'] = $latest;
            if ($request->boolean('duplicate_only')) {
                return [
                    'exists' => true,
                    'message' => 'Document number already exists.',
                    'existing_request_id' => (int) ($latest->request_id ?? 0),
                    'latest_title' => $latest->doc_title ?? null,
                    'draft_exists' => $draftMatches->isNotEmpty(),
                ];
            }
            if ($latest) {
                self::attachOriginatorNames([$latest]);
                $visibleIds = self::visibleRequestIds();
                $familyRevs = self::familyReviseNumbers(
                    $docNo,
                    $docTypeId,
                    $subTypeId ? (int) $subTypeId : null,
                    $visibleIds,
                    $excludeRequestId
                );
                $revisionScans = self::familyRevisionScans(
                    $docNo,
                    $docTypeId,
                    $subTypeId ? (int) $subTypeId : null,
                    $visibleIds,
                    $excludeRequestId
                );
                // Tip of the whole renumber family (e.g. 2024-323 → … → 2024-323-223 Rev 6).
                $latestRev = $familyRevs !== []
                    ? max($familyRevs)
                    : (int) $latest->revise_no;
                $registrations = DB::table('dcs_masterlist_registration')
                    ->whereIn('request_id', $result['matches']->pluck('id'))
                    ->where('doc_no', $docNo)
                    ->orderByDesc('revise_no')
                    ->get();
                self::attachOriginatorNames($registrations);

                $latestDistribution = DB::table('dcs_document_distribution')
                    ->where('request_id', $latest->request_id)
                    ->first();
                $latestDistributionOffices = [];
                if ($latestDistribution) {
                    $latestDistributionOffices = DB::table('dcs_distribution_offices as d')
                        ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office') . ' as o', 'o.id', '=', 'd.office_id')
                        ->where('d.distribution_id', $latestDistribution->id)
                        ->orderBy('d.sort_order')
                        ->orderBy('d.id')
                        ->get([
                            'd.office_id',
                            'o.office_name',
                            'd.copies',
                        ])
                        ->map(fn ($o) => [
                            'office_id' => $o->office_id,
                            'office_name' => $o->office_name ?? 'Unknown Office',
                            'copies' => $o->copies ?? 1,
                        ])
                        ->values();
                }

                $sourceOffices = DB::table('dcs_masterlist_source_offices as s')
                    ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office') . ' as o', 'o.id', '=', 's.office_id')
                    ->where('s.masterlist_id', $latest->id)
                    ->get(['o.office_name']);
                $latestSourceUnit = $sourceOffices->pluck('office_name')->filter()->implode(', ');

                $relatedIds = DB::table('dcs_masterlist_related_docs')
                    ->where('masterlist_id', $latest->id)
                    ->pluck('related_doc_id');
                $relatedQuery = DB::table('dcs_masterlist_registration as rel')
                    ->join('dcs_document_requests as rdr', 'rdr.id', '=', 'rel.request_id')
                    ->whereIn('rel.id', $relatedIds);
                self::applyLatestRevisionStatus($relatedQuery, 'rel');
                self::applyExcludeDrafts($relatedQuery, 'rdr');
                $latestRelatedDocs = $relatedQuery
                    ->get(['rel.id', 'rel.doc_no', 'rel.doc_title'])
                    ->map(fn ($d) => [
                        'masterlist_id' => $d->id,
                        'doc_no' => $d->doc_no,
                        'doc_title' => $d->doc_title,
                    ])
                    ->values();

                $prevRequest = DB::table('dcs_document_requests')
                    ->where('id', $latest->request_id)
                    ->first(['approval_status']);
                $prevApproval = DB::table('dcs_approval_records')
                    ->where('request_id', $latest->request_id)
                    ->orderByDesc('id')
                    ->first(['approval_body_id', 'approval_no']);

                // Prefer explicit status; if missing but an approval record exists, treat as applicable
                $prevApprovalStatus = $prevRequest?->approval_status ?? null;
                if (!$prevApprovalStatus && $prevApproval) {
                    $prevApprovalStatus = 'applicable';
                }

                $alreadyRetrieved = self::priorRetrievedOfficesForDocNo(
                    $docNo,
                    $docTypeId,
                    $subTypeId ? (int) $subTypeId : null,
                    null,
                    null
                );

                $sameFamily = $relatedFrom === ''
                    ? true
                    : self::docNosShareLineage(
                        $docNo,
                        $relatedFrom,
                        $docTypeId,
                        $subTypeId ? (int) $subTypeId : null
                    );

                $allowsRevision = self::effectiveTypeAllowsRevision(
                    $docTypeId,
                    $subTypeId ? (int) $subTypeId : null
                );

                return [
                    'exists' => true,
                    'allows_revision' => $allowsRevision,
                    'same_family' => $sameFamily,
                    'message' => 'Document found.',
                    'next_rev' => $latestRev + 1,
                    'latest_rev' => $latestRev,
                    'taken_revs' => $familyRevs,
                    'revision_scans' => $revisionScans,
                    'latest_scanned_copy_url' => $latest->scanned_masterlist
                        ? self::scanUrl($latest->scanned_masterlist, false)
                        : null,
                    'existing_request_id' => (int) $latest->request_id,
                    'copies' => (function () use ($registrations) {
                        $live = $registrations->filter(function ($row) {
                            $status = strtolower(trim((string) ($row->revision_status ?? 'latest')));

                            return ! in_array($status, ['obsolete', 'archived', 'draft'], true);
                        });
                        $pool = $live->isNotEmpty() ? $live : $registrations;

                        return $pool->map(function ($row) {
                            $date = $row->effectivity_date ?? null;

                            return [
                                'request_id' => (int) $row->request_id,
                                'doc_title' => $row->doc_title,
                                'revise_no' => (int) ($row->revise_no ?? 0),
                                'originator_name' => $row->originator_name ?? null,
                                'revision_status' => strtolower(trim((string) ($row->revision_status ?? 'latest'))),
                                'effectivity_date' => $date ? self::formatSmartDate($date) : null,
                            ];
                        })->values();
                    })(),
                    'revision_status' => strtolower(trim((string) ($latest->revision_status ?? 'latest'))),
                    'latest_title' => $latest->doc_title,
                    'latest_originator' => $latest->originator_name ?? null,
                    'revision_count' => $registrations->count(),
                    'latest_distribution_offices' => $latestDistributionOffices,
                    'already_retrieved_offices' => $alreadyRetrieved,
                    'latest_source_unit' => $latestSourceUnit,
                    'latest_effectivity_date' => $latest->effectivity_date ? Carbon::parse($latest->effectivity_date)->format('Y-m-d') : null,
                    'latest_no_pages' => $latest->no_pages,
                    'latest_deadline' => $latest->deadline ? Carbon::parse($latest->deadline)->format('Y-m-d') : null,
                    'latest_brief_purpose' => null,
                    'latest_keywords' => $latest->keywords ?? null,
                    'latest_related_documents' => $latestRelatedDocs,
                    // Carry previous approval into revised: show Approval Details only if applicable
                    'latest_approval_status' => $prevApprovalStatus,
                    'latest_approval_body_id' => $prevApproval?->approval_body_id ?? null,
                    'latest_approval_no' => $prevApproval?->approval_no ?? null,
                    'recurring_syllabi' => (function () use ($request, $latest) {
                        $pickedReqId = (int) $request->input('request_id', 0);
                        if ($pickedReqId < 1) {
                            $pickedMlId = (int) $request->input('masterlist_id', 0);
                            if ($pickedMlId > 0) {
                                $pickedReqId = (int) (DB::table('dcs_masterlist_registration')->where('id', $pickedMlId)->value('request_id') ?? 0);
                            }
                        }

                        return self::recurringSyllabiContextForRequest($pickedReqId > 0 ? $pickedReqId : (int) $latest->request_id);
                    })(),
                ];
            }
        }

        if (($result['reason'] ?? '') === 'not_registered') {
            $hasSubType = $subTypeId && (int) $subTypeId > 0;
            $message = 'This document number is not registered';
            if ($hasSubType) {
                $subType = RegisterPersistHelper::dcsDocType($subTypeId);
                $message .= ' under "' . ($subType ? $subType->doc_type_name : 'this sub-type') . '"';
            } elseif ($docTypeId) {
                $type = RegisterPersistHelper::dcsDocType($docTypeId);
                $message .= ' under "' . ($type ? $type->doc_type_name : 'this document type') . '"';
            }
            $message .= '. Please register it as a New Document first.';

            return ['exists' => false, 'message' => $message, 'next_rev' => null];
        }

        $existingDr = $result['existing_dr'] ?? null;
        if (($result['reason'] ?? '') === 'wrong_subtype') {
            $existingSubType = RegisterPersistHelper::dcsDocType($existingDr->sub_type_id ?? null);

            return [
                'exists' => false,
                'wrong_subtype' => true,
                'existing_subtype_name' => $existingSubType ? $existingSubType->doc_type_name : 'Unknown',
                'message' => RegisterPersistHelper::mismatchErrorMessageFromRow($docNo, $result),
                'next_rev' => null,
            ];
        }

        $existingType = RegisterPersistHelper::dcsDocType($existingDr->doc_type_id ?? null);

        return [
            'exists' => false,
            'wrong_type' => true,
            'existing_type_name' => $existingType ? $existingType->doc_type_name : 'Unknown',
            'message' => RegisterPersistHelper::mismatchErrorMessageFromRow($docNo, $result),
            'next_rev' => null,
        ];
    }

    /**
     * Live check: is this revise_no already taken for doc_no + type (active rows only)?
     */
    public static function checkRevNo(Request $request): array
    {
        $docNo = trim((string) $request->input('doc_no', ''));
        $rawRev = $request->input('revise_no');
        $docTypeId = (int) $request->input('doc_type_id');
        $subTypeId = $request->input('sub_type_id');
        $excludeRequestId = (int) $request->input('exclude_request_id', 0);

        if ($request->boolean('insert_shift_confirmed')) {
            return [
                'taken' => false,
                'insert_shift' => true,
                'revise_no' => 0,
                'taken_revs' => [],
                'next_rev' => 0,
                'message' => 'Insert confirmed. This is a new document at Rev 0. Existing numbers in this group will shift when you save.',
            ];
        }

        if ($request->boolean('allow_duplicate_doc_no')) {
            return [
                'taken' => false,
                'duplicate_copy' => true,
                'revise_no' => 0,
                'taken_revs' => [],
                'next_rev' => 0,
                'message' => 'Same number kept as a new registration. Other numbers will not move.',
            ];
        }

        if ($docNo === '') {
            return [
                'taken' => false,
                'needs_doc_no' => true,
                'message' => 'Enter a document number first.',
            ];
        }

        if ($docTypeId < 1) {
            return [
                'taken' => false,
                'needs_doc_type' => true,
                'message' => 'Select a document type first.',
            ];
        }

        $reviseNo = ($rawRev === null || $rawRev === '') ? 0 : (int) $rawRev;
        if ($reviseNo < 0) {
            return [
                'taken' => true,
                'revise_no' => $reviseNo,
                'message' => 'Revision number cannot be negative.',
            ];
        }

        // Non-revisable types stack many Rev 0 latest rows — revise_no is never "taken".
        $allowsRevision = self::effectiveTypeAllowsRevision(
            $docTypeId,
            $subTypeId ? (int) $subTypeId : null
        );
        if (! $allowsRevision) {
            return [
                'taken' => false,
                'allows_revision' => false,
                'revise_no' => 0,
                'taken_revs' => [],
                'next_rev' => 0,
                'message' => '',
            ];
        }

        $result = RegisterPersistHelper::findMatchingRegistrationRows(
            $docNo,
            $docTypeId,
            $subTypeId ? (int) $subTypeId : null
        );

        if (! ($result['found'] ?? false)) {
            return [
                'taken' => false,
                'revise_no' => $reviseNo,
                'taken_revs' => [],
                'next_rev' => $reviseNo,
                'message' => 'Revision ' . $reviseNo . ' is available for this document number.',
            ];
        }

        // Same rules as checkDocNo: drafts and the row being edited do not occupy a Rev.
        $matches = $result['matches'] ?? collect();
        if (self::supportsDrafts()) {
            $matches = $matches->filter(fn ($row) => empty($row->is_draft))->values();
        }
        if ($excludeRequestId > 0) {
            $matches = $matches->filter(fn ($row) => (int) $row->id !== $excludeRequestId)->values();
        }
        if ($matches->isEmpty()) {
            return [
                'taken' => false,
                'revise_no' => $reviseNo,
                'taken_revs' => [],
                'next_rev' => $reviseNo,
                'message' => 'Revision ' . $reviseNo . ' is available for this document number.',
            ];
        }

        // Only published rows for THIS exact document number occupy revise numbers.
        // Do not pull renumber-family siblings into the live New-registration check —
        // that was marking Rev 0 taken for numbers that were not registered yet.
        $takenQuery = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->whereIn('ml.request_id', $matches->pluck('id')->all())
            ->where('ml.doc_no', $docNo);
        if (self::hasColumnCached('dcs_masterlist_registration', 'revision_status')) {
            $takenQuery->whereIn('ml.revision_status', ['latest', 'obsolete', 'superseded']);
        }
        if (self::hasColumnCached('dcs_document_requests', 'is_draft')) {
            $takenQuery->where(function ($q) {
                $q->where('dr.is_draft', false)->orWhereNull('dr.is_draft');
            });
        }
        if (self::hasColumnCached('dcs_document_requests', 'deleted_at')) {
            $takenQuery->whereNull('dr.deleted_at');
        }

        $takenRevs = $takenQuery
            ->orderBy('ml.revise_no')
            ->pluck('ml.revise_no')
            ->map(fn ($n) => (int) $n)
            ->unique()
            ->values()
            ->all();

        $taken = in_array($reviseNo, $takenRevs, true);
        $familyLatest = $takenRevs !== [] ? max($takenRevs) : null;
        $suggestedNext = $familyLatest === null ? $reviseNo : ($familyLatest + 1);

        return [
            'taken' => $taken,
            'revise_no' => $reviseNo,
            'taken_revs' => $takenRevs,
            'latest_rev' => $familyLatest,
            'next_rev' => $suggestedNext,
            'message' => $taken
                ? 'Revision ' . $reviseNo . ' is taken. Use Rev ' . $suggestedNext . '.'
                : (
                    $familyLatest !== null && $reviseNo <= $familyLatest
                        ? 'Revision ' . $reviseNo . ' is available (gap). Latest is Rev ' . $familyLatest . '.'
                        : 'Revision ' . $reviseNo . ' is available.'
                ),
        ];
    }

    /**
     * Live check: syllabi/TOS context already registered for this semester + school year?
     */
    public static function checkSyllabiContext(Request $request): array
    {
        $collegeId = (int) $request->input('college_id', 0);
        $programId = (int) $request->input('program_id', 0);
        $semesterId = (int) $request->input('semester_id', 0);
        $schoolYearId = (int) $request->input('school_year_id', 0);
        $courseType = trim((string) $request->input('course_type', ''));
        $subTypeId = $request->input('sub_type_id') ? (int) $request->input('sub_type_id') : null;
        $excludeRequestId = (int) $request->input('exclude_request_id', 0);

        if ($collegeId < 1 || $semesterId < 1 || $schoolYearId < 1 || $courseType === ''
            || $programId < 1) {
            return [
                'taken' => false,
                'incomplete' => true,
                'message' => 'Select college, program, semester, course type, and school year first.',
            ];
        }

        $duplicate = RegisterPersistHelper::findSyllabiContextDuplicate(
            $collegeId,
            0,
            $semesterId,
            $schoolYearId,
            $courseType,
            $subTypeId,
            $excludeRequestId > 0 ? $excludeRequestId : null
        );

        if (! $duplicate) {
            return [
                'taken' => false,
                'message' => 'This semester and school year are available for registration.',
            ];
        }

        $sy = DB::table('dcs_school_years')->where('id', $schoolYearId)->value('school_year');
        $sem = DB::table('dcs_semesters')->where('id', $semesterId)->value('semester_name');
        $college = (string) (DB::table('dcs_colleges')->where('id', $collegeId)->value('college_name') ?? 'this college');

        return [
            'taken' => true,
            'request_id' => (int) ($duplicate->request_id ?? 0),
            'message' => "Already registered for {$college}, {$courseType}, {$sem}, S/Y {$sy}. "
                . 'Open the existing registration to add more programs.',
        ];
    }

    // =====================================================================
    // SECTION: EDIT / RECUR PREFILL — editPayload + previous documents
    // =====================================================================
    
    /**
     * Builds the full Edit form data for an existing registration.
     *
     * DEBUG: edit form empty/wrong → hydrateRequests + this payload.
     */
    public static function editPayload(int $id): array
    {
        $docRequest = self::findDocumentRequest($id);
        abort_unless($docRequest, 404);
        self::assertCanAccessRequest($id);

        $canEdit = self::canEditDocument($id, $docRequest);
        $readOnly = ! $canEdit;

        $ml = DB::table('dcs_masterlist_registration')->where('request_id', $id)->first();
        if ($ml) {
            self::attachOriginatorNames([$ml]);
            self::attachMasterlistKeywords([$ml]);
        }
        // Obsolete revisions are editable; Update list groups them under the latest tip.

        $drf = DB::table('dcs_document_request_form')->where('request_id', $id)->first();
        $drfOffices = $drf
            ? DB::table('dcs_drf_offices as d')
                ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office') . ' as o', 'o.id', '=', 'd.office_id')
                ->where('d.document_request_form_id', $drf->id)
                ->get(['d.office_id', 'o.office_name'])
            : collect();

        $dcn = DB::table('dcs_document_change_notice')->where('request_id', $id)->first();
        $dcnOffices = $dcn
            ? DB::table('dcs_dcn_offices as d')
                ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office') . ' as o', 'o.id', '=', 'd.office_id')
                ->where('d.dcn_id', $dcn->id)
                ->get(['d.office_id', 'o.office_name'])
            : collect();
        $revisions = $dcn
            ? DB::table('dcs_doc_revision')->where('dcn_id', $dcn->id)->get()
            : collect();
        // DCN revision rows often lack scanned_copy (create only allowed prior
        // revision paths). Fall back to the matching prior masterlist scan so
        // Update DOCUMENT REVISIONS matches Database obsolete/latest PDFs.
        $revisions = $revisions->map(function ($rev) use ($docRequest) {
            if (! empty($rev->scanned_copy)) {
                return $rev;
            }
            $fallback = RegisterPersistHelper::masterlistScanPathForRevision(
                (string) ($rev->document_no ?? ''),
                $rev->revision_no ?? null,
                (int) ($docRequest->doc_type_id ?? 0) ?: null,
                ! empty($docRequest->sub_type_id) ? (int) $docRequest->sub_type_id : null
            );
            if ($fallback) {
                $rev->scanned_copy = $fallback;
            }

            return $rev;
        });

        $retrieval = DB::table('dcs_document_retrieval')->where('request_id', $id)->orderByDesc('id')->first();
        $retrievalOfficeColumns = ['r.office_id', 'r.copies', 'o.office_name'];
        if (self::hasColumnCached('dcs_retrieval_offices', 'retrieval_status')) {
            $retrievalOfficeColumns[] = 'r.retrieval_status';
        }
        if (self::hasColumnCached('dcs_retrieval_offices', 'retrieval_date')) {
            $retrievalOfficeColumns[] = 'r.retrieval_date';
        }
        if (self::hasColumnCached('dcs_retrieval_offices', 'retrieval_time')) {
            $retrievalOfficeColumns[] = 'r.retrieval_time';
        }
        $retrievalOffices = $retrieval
            ? DB::table('dcs_retrieval_offices as r')
                ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office') . ' as o', 'o.id', '=', 'r.office_id')
                ->where('r.retrieval_id', $retrieval->id)
                ->get($retrievalOfficeColumns)
            : collect();

        // Retrieved offices stay visible in Retrieval (status = Retrieved) and are
        // also merged into Distribution on this form.
        $ownRetrieved = $retrievalOffices
            ->filter(fn ($o) => strtolower((string) ($o->retrieval_status ?? 'pending')) === 'retrieved')
            ->values();

        $priorRetrieved = ($ml && !empty($ml->doc_no))
            ? self::priorRetrievedOfficesForDocNo(
                (string) $ml->doc_no,
                (int) $docRequest->doc_type_id,
                $docRequest->sub_type_id ? (int) $docRequest->sub_type_id : null,
                isset($ml->revise_no) ? (int) $ml->revise_no : null,
                (int) $id
            )
            : [];

        $distribution = DB::table('dcs_document_distribution')->where('request_id', $id)->first();
        $distributionOfficeColumns = ['d.office_id', 'd.copies', 'o.office_name'];
        if (self::hasColumnCached('dcs_distribution_offices', 'distribution_date')) {
            $distributionOfficeColumns[] = 'd.distribution_date';
        }
        if (self::hasColumnCached('dcs_distribution_offices', 'office_received_at')) {
            $distributionOfficeColumns[] = 'd.office_received_at';
            $distributionOfficeColumns[] = 'd.office_received_by';
        }
        $distributionOffices = $distribution
            ? DB::table('dcs_distribution_offices as d')
                ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office') . ' as o', 'o.id', '=', 'd.office_id')
                ->where('d.distribution_id', $distribution->id)
                ->orderBy('d.sort_order')
                ->orderBy('d.id')
                ->get($distributionOfficeColumns)
            : collect();
        $distributionOffices = self::hydrateDistributionReceiptNames($distributionOffices);

        // Next revision: offices from THIS distribution (and prior-retrieved fallback)
        // start as Pending in Retrieval — new copies to pull back.
        $seedForPendingRetrieval = [];
        foreach ($distributionOffices as $row) {
            $seedForPendingRetrieval[(int) $row->office_id] = [
                'office_id' => (int) $row->office_id,
                'office_name' => $row->office_name ?? 'Unknown Office',
                'copies' => max(1, (int) ($row->copies ?? 1)),
            ];
        }
        $priorRetrievedByOffice = [];
        foreach ($priorRetrieved as $row) {
            $oid = (int) ($row['office_id'] ?? 0);
            if ($oid <= 0) {
                continue;
            }
            $priorRetrievedByOffice[$oid] = $row;
            if (! isset($seedForPendingRetrieval[$oid])) {
                $seedForPendingRetrieval[$oid] = [
                    'office_id' => $oid,
                    'office_name' => $row['office_name'],
                    'copies' => $row['copies'],
                ];
            }
        }

        // If an office is already marked Retrieved on the prior revision, reflect that on any pending row here too.
        $retrievalOffices = $retrievalOffices->map(function ($ro) use ($priorRetrievedByOffice) {
            $oid = (int) ($ro->office_id ?? 0);
            $st = strtolower((string) ($ro->retrieval_status ?? 'pending'));
            if ($st !== 'retrieved' && isset($priorRetrievedByOffice[$oid])) {
                $ro->retrieval_status = 'retrieved';
                if (empty($ro->retrieval_date) && ! empty($priorRetrievedByOffice[$oid]['retrieval_date'])) {
                    $ro->retrieval_date = $priorRetrievedByOffice[$oid]['retrieval_date'];
                }
                if (empty($ro->retrieval_time) && ! empty($priorRetrievedByOffice[$oid]['retrieval_time'])) {
                    $ro->retrieval_time = $priorRetrievedByOffice[$oid]['retrieval_time'];
                }
            }

            return $ro;
        });

        $ownRetrievedIds = $ownRetrieved->pluck('office_id')->map(fn ($id) => (int) $id)->all();
        $havePending = $retrievalOffices->pluck('office_id')->map(fn ($id) => (int) $id)->all();
        foreach ($seedForPendingRetrieval as $oid => $row) {
            if ($oid <= 0 || in_array($oid, $havePending, true) || in_array($oid, $ownRetrievedIds, true)) {
                continue;
            }
            $priorHit = $priorRetrievedByOffice[$oid] ?? null;
            $retrievalOffices->push((object) [
                'office_id' => $oid,
                'office_name' => $row['office_name'],
                'copies' => $row['copies'],
                'retrieval_status' => $priorHit ? 'retrieved' : 'pending',
                'retrieval_date' => $priorHit['retrieval_date'] ?? null,
                'retrieval_time' => $priorHit['retrieval_time'] ?? null,
            ]);
            $havePending[] = $oid;
        }
        $retrievalOffices = $retrievalOffices->values();

        // Only THIS form's retrieved offices belong on Distribution automatically.
        $distributionOffices = self::mergeRetrievedIntoDistribution(
            $distributionOffices,
            $ownRetrieved,
            []
        );

        $approval = DB::table('dcs_approval_records')->where('request_id', $id)->first();

        $sourceOffices = collect();
        if ($ml) {
            $sourceOffices = DB::table('dcs_masterlist_source_offices as s')
                ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office') . ' as o', 'o.id', '=', 's.office_id')
                ->where('s.masterlist_id', $ml->id)
                ->get(['s.office_id', 'o.office_name']);
        }

        $syllabiSelect = [
            's.*',
            'pc.course_name',
        ];
        if (self::hasColumnCached('dcs_program_courses', 'course_code')) {
            $syllabiSelect[] = 'pc.course_code';
        }
        if (self::hasColumnCached('dcs_program_courses', 'year_level')) {
            $syllabiSelect[] = 'pc.year_level';
        }
        if (self::hasColumnCached('dcs_program_courses', 'course_type')) {
            $syllabiSelect[] = 'pc.course_type';
        }
        $hasCourseSchoolYear = self::hasColumnCached('dcs_program_courses', 'school_year_id');
        if ($hasCourseSchoolYear) {
            $syllabiSelect[] = 'pc.school_year_id as course_school_year_id';
        }

        $syllabi = DB::table('dcs_syllabi as s')
            ->leftJoin('dcs_program_courses as pc', 'pc.id', '=', 's.course_id')
            ->where('s.request_id', $id)
            ->orderBy('s.id')
            ->get($syllabiSelect);

        $syllabiGroupsSeed = $syllabi->map(function ($syl) use ($hasCourseSchoolYear) {
            $drfs = DB::table('dcs_syllabi_drf as sd')
                ->leftJoin('dcs_faculties as f', 'f.id', '=', 'sd.faculty_id')
                ->where('sd.syllabi_id', $syl->id)
                ->orderBy('sd.id')
                ->get(['sd.*', 'f.faculty_name']);
            $copies = max(1, (int) $syl->no_copies);
            $rows = [];
            if ($copies === 1) {
                $firstDrf = $drfs->first();
                $rows[] = [
                    'faculty' => $drfs->pluck('faculty_name')->filter()->implode(', '),
                    'date_received' => self::formatDate($syl->date_received),
                    'time_received' => self::formatTime($syl->time_received),
                    'drf_available' => self::pgBool($firstDrf->is_drf_available ?? false),
                    'drf_no' => $firstDrf->drf_no ?? null,
                    'drf_date' => self::formatDate($firstDrf->drf_date ?? null),
                    'drf_received_date' => self::formatDate($firstDrf->drf_received_date ?? null),
                    'scanned_drf' => $firstDrf->scanned_drf ?? null,
                    'scanned_drf_name' => !empty($firstDrf->scanned_drf ?? null) ? basename($firstDrf->scanned_drf) : null,
                ];
            } else {
                foreach ($drfs->take($copies) as $drf) {
                    $rows[] = [
                        'faculty' => $drf->faculty_name,
                        'date_received' => self::formatDate($syl->date_received),
                        'time_received' => self::formatTime($syl->time_received),
                        'drf_available' => self::pgBool($drf->is_drf_available),
                        'drf_no' => $drf->drf_no,
                        'drf_date' => self::formatDate($drf->drf_date),
                        'drf_received_date' => self::formatDate($drf->drf_received_date),
                        'scanned_drf' => $drf->scanned_drf,
                        'scanned_drf_name' => $drf->scanned_drf ? basename($drf->scanned_drf) : null,
                    ];
                }
            }

            return [
                'course_id' => (int) ($syl->course_id ?? 0) ?: null,
                'course_name' => $syl->course_name ?? '',
                'course_code' => $syl->course_code ?? '',
                'year_level' => $syl->year_level ?? '',
                'course_type' => $syl->course_type ?? '',
                'course_school_year_id' => $hasCourseSchoolYear ? (int) ($syl->course_school_year_id ?? 0) : 0,
                'availability' => self::pgBool($syl->is_available),
                'no_pages' => $syl->no_pages,
                'copies' => $copies,
                'college_id' => $syl->college_id,
                'program_id' => $syl->program_id,
                'semester_id' => $syl->semester_id,
                'school_year_id' => $syl->school_year_id,
                'rows' => $rows,
            ];
        })->values();

        $dcnOfficesSeed = $dcnOffices->map(fn ($o) => [
            'id' => $o->office_id,
            'label' => $o->office_name ?? 'Unknown',
        ])->values();

        $relatedDocsData = collect();
        if ($ml) {
            $relatedIds = DB::table('dcs_masterlist_related_docs')
                ->where('masterlist_id', $ml->id)
                ->pluck('related_doc_id');
            $relatedDocsData = DB::table('dcs_masterlist_registration')
                ->whereIn('id', $relatedIds)
                ->get(['id', 'doc_no', 'doc_title'])
                ->map(fn ($m) => [
                    'masterlist_id' => $m->id,
                    'doc_no' => $m->doc_no,
                    'doc_title' => $m->doc_title,
                    'label' => $m->doc_title . ($m->doc_no ? ' (' . $m->doc_no . ')' : ''),
                ]);
        }

        return [
            'blocked' => false,
            'can_edit' => $canEdit,
            'read_only' => $readOnly,
            'docRequest' => $docRequest,
            'drf' => $drf,
            'dcn' => $dcn,
            'revisions' => $revisions,
            'masterlist' => $ml,
            'retrieval' => $retrieval,
            'retrievalOffices' => $retrievalOffices,
            'retrievedOfficesHidden' => collect(),
            'distribution' => $distribution,
            'distributionOffices' => $distributionOffices,
            'approval' => $approval,
            'drfOfficesSeed' => $drfOffices->map(fn ($o) => [
                'id' => $o->office_id,
                'label' => $o->office_name ?? 'Unknown',
            ])->values(),
            'dcnOfficesSeed' => $dcnOfficesSeed,
            'masterlistSourceSeed' => $sourceOffices->map(fn ($o) => [
                'type' => 'office',
                'id' => $o->office_id,
                'label' => $o->office_name ?? 'Unknown',
            ])->filter(fn ($o) => $o['id'])->values(),
            'masterlistOriginatorSeed' => RegisterPersistHelper::originatorSeedFromMasterlist(
                $ml ? (int) $ml->id : 0,
                $ml?->originator_name ?? null,
                $ml?->originator_id ?? null
            ),
            'syllabiGroupsSeed' => $syllabiGroupsSeed,
            'syllabiContextSeed' => $syllabi->first(),
            'isSyllabiLikeEdit' => RegisterPersistHelper::isSyllabiLikeSubTypeRow(
                RegisterPersistHelper::dcsDocType($docRequest->sub_type_id)
            ),
            'relatedDocsData' => $relatedDocsData,
            'recurPreviousDocuments' => self::recurPreviousDocuments($ml, $docRequest),
        ];
    }

    /**
     * Copies this saved Recur replaced. The open registration stays out of the list.
     * Another registration that only shares the document number (Register another copy)
     * stays out — Previous documents is this recur chain only.
     *
     * @return list<array<string, mixed>>
     */
    public static function recurPreviousDocuments(?object $ml, ?object $docRequest): array
    {
        if (! $ml || ! $docRequest) {
            return [];
        }
        $versionName = strtolower((string) DB::table('dcs_version_type')->where('id', $docRequest->version_id ?? 0)->value('version_name'));
        if (! str_contains($versionName, 'recur')) {
            return [];
        }

        $docNo = trim((string) ($ml->doc_no ?? ''));
        $title = trim((string) ($ml->doc_title ?? ''));
        $stack = trim((string) ($ml->stack_group ?? ''));
        $fromNo = trim((string) ($ml->revised_from_doc_no ?? ''));
        $docTypeId = (int) $docRequest->doc_type_id;
        $subTypeId = ! empty($docRequest->sub_type_id) ? (int) $docRequest->sub_type_id : null;
        $visibleIds = self::isLimitedDcsUser()
            ? self::visibleOriginatorRequestIds()
            : self::visibleRequestIds();
        $familyNos = $docNo !== ''
            ? self::revisionFamilyDocNos($docNo, $docTypeId, $subTypeId, $visibleIds)
            : [];
        if ($fromNo !== '' && strcasecmp($fromNo, $docNo) !== 0) {
            foreach (self::revisionFamilyDocNos($fromNo, $docTypeId, $subTypeId, $visibleIds) as $olderNo) {
                $familyNos[] = $olderNo;
            }
        }
        $seenNos = [];
        foreach ($familyNos as $familyNo) {
            $familyNo = trim((string) $familyNo);
            if ($familyNo === '') {
                continue;
            }
            $seenNos[mb_strtolower($familyNo)] = $familyNo;
        }
        $familyNos = array_values($seenNos);
        if ($familyNos === [] && $stack === '' && $title === '' && $fromNo === '') {
            return [];
        }

        // Never match on document number alone — that pulls unrelated same-number copies.
        $query = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->where('dr.doc_type_id', $docTypeId)
            ->where('ml.request_id', '!=', (int) $docRequest->id)
            ->where(function ($draft) {
                $draft->where('dr.is_draft', false)->orWhereNull('dr.is_draft');
            })
            ->where(function ($family) use ($stack, $docNo, $title, $familyNos, $fromNo) {
                if ($stack !== '') {
                    $family->where('ml.stack_group', $stack);
                    if ($title !== '' && $familyNos !== []) {
                        $family->orWhere(function ($older) use ($title, $familyNos) {
                            $older->whereIn('ml.doc_no', $familyNos)
                                ->whereRaw('LOWER(TRIM(ml.doc_title)) = ?', [mb_strtolower($title)])
                                ->where(function ($empty) {
                                    $empty->whereNull('ml.stack_group')->orWhere('ml.stack_group', '');
                                })
                                ->whereIn('ml.revision_status', ['obsolete', 'superseded']);
                        });
                    }

                    return;
                }

                if ($fromNo !== '') {
                    $family->where(function ($older) use ($fromNo, $title) {
                        $older->whereRaw('LOWER(TRIM(ml.doc_no)) = ?', [mb_strtolower($fromNo)]);
                        if ($title !== '') {
                            $older->whereRaw('LOWER(TRIM(ml.doc_title)) = ?', [mb_strtolower($title)]);
                        }
                    });
                }

                if ($docNo !== '' && $title !== '') {
                    $clause = function ($older) use ($docNo, $title, $familyNos) {
                        $older->whereRaw('LOWER(TRIM(ml.doc_title)) = ?', [mb_strtolower($title)]);
                        if ($familyNos !== []) {
                            $older->whereIn('ml.doc_no', $familyNos);
                        } else {
                            $older->whereRaw('LOWER(TRIM(ml.doc_no)) = ?', [mb_strtolower($docNo)]);
                        }
                        $older->where(function ($empty) {
                            $empty->whereNull('ml.stack_group')->orWhere('ml.stack_group', '');
                        })->whereIn('ml.revision_status', ['obsolete', 'superseded']);
                    };
                    $fromNo !== '' ? $family->orWhere($clause) : $family->where($clause);
                } elseif ($docNo === '' && $title !== '') {
                    $clause = function ($older) use ($title) {
                        $older->whereRaw('LOWER(TRIM(ml.doc_title)) = ?', [mb_strtolower($title)])
                            ->where(function ($empty) {
                                $empty->whereNull('ml.doc_no')->orWhere('ml.doc_no', '');
                            })
                            ->whereIn('ml.revision_status', ['obsolete', 'superseded', 'latest']);
                    };
                    $fromNo !== '' ? $family->orWhere($clause) : $family->where($clause);
                } elseif ($fromNo === '' && $familyNos !== [] && $title !== '') {
                    // Last resort without stack: same title within the number family only.
                    $family->whereIn('ml.doc_no', $familyNos)
                        ->whereRaw('LOWER(TRIM(ml.doc_title)) = ?', [mb_strtolower($title)]);
                }
            });
        self::applyNotDeleted($query, 'dr');

        $purposeByRequest = [];
        $select = [
            'ml.id as masterlist_id',
            'ml.request_id',
            'ml.doc_no',
            'ml.doc_title',
            'ml.revise_no',
            'ml.revision_status',
            'ml.effectivity_date',
            'ml.scanned_masterlist',
        ];
        if (self::hasColumnCached('dcs_masterlist_registration', 'stack_group')) {
            $select[] = 'ml.stack_group';
        }
        $rows = $query
            ->orderByDesc('ml.revise_no')
            ->orderByDesc('ml.effectivity_date')
            ->orderByDesc('ml.id')
            ->get($select);
        self::attachOriginatorNames($rows);

        // Belt-and-suspenders: drop unrelated same-number copies (e.g. TEST 2 vs TESTRING).
        $anchorTitle = mb_strtolower($title);
        $rows = $rows->filter(function ($row) use ($stack, $anchorTitle) {
            $rowStack = trim((string) ($row->stack_group ?? ''));
            if ($stack !== '' && $rowStack !== '' && strcasecmp($stack, $rowStack) === 0) {
                return true;
            }
            if ($anchorTitle === '') {
                return $stack === '' || $rowStack === '';
            }

            return mb_strtolower(trim((string) ($row->doc_title ?? ''))) === $anchorTitle;
        })->values();

        if (self::hasColumnCached('dcs_document_change_notice', 'brief_purpose')) {
            $purposeIds = $rows->filter(fn ($row) => (int) $row->revise_no > 0)->pluck('request_id')->all();
            if ($purposeIds !== []) {
                $purposeByRequest = DB::table('dcs_document_change_notice')
                    ->whereIn('request_id', $purposeIds)
                    ->pluck('brief_purpose', 'request_id')
                    ->all();
            }
        }

        return $rows->map(function ($row) use ($purposeByRequest) {
            $status = strtolower(trim((string) ($row->revision_status ?? 'latest')));
            $label = match ($status) {
                'obsolete' => 'Obsolete',
                'superseded' => 'Superseded',
                'archived' => 'Archived',
                default => 'Latest',
            };

            return [
                'masterlist_id' => (int) $row->masterlist_id,
                'request_id' => (int) $row->request_id,
                'doc_no' => (string) $row->doc_no,
                'doc_title' => (string) $row->doc_title,
                'revise_no' => (int) $row->revise_no,
                'status' => $label,
                'status_class' => strtolower($label),
                'effectivity' => self::formatDisplayDate($row->effectivity_date, '—'),
                'originator_name' => (string) ($row->originator_name ?? ''),
                'brief_purpose' => trim((string) ($purposeByRequest[$row->request_id] ?? '')),
                'scanned_copy_url' => $row->scanned_masterlist ? self::scanUrl($row->scanned_masterlist, false) : null,
            ];
        })->values()->all();
    }

    /**
     * Offices marked retrieved on lower revise_no rows of the same doc family.
     * Used when editing a higher obsolete revision or starting a new revised registration.
     * @return list<array{office_id:int,office_name:string,copies:int,retrieval_status:string}>
     */
    public static function priorRetrievedOfficesForDocNo(
        string $docNo,
        int $docTypeId,
        ?int $subTypeId,
        ?int $beforeReviseNo,
        ?int $excludeRequestId
    ): array {
        if ($docNo === '' || $docTypeId < 1 || !self::hasTableCached('dcs_retrieval_offices')) {
            return [];
        }
        if (!self::hasColumnCached('dcs_retrieval_offices', 'retrieval_status')) {
            return [];
        }

        $mlQuery = DB::table('dcs_masterlist_registration as ml')
            ->join('dcs_document_requests as dr', 'dr.id', '=', 'ml.request_id')
            ->where('ml.doc_no', $docNo)
            ->where('dr.doc_type_id', $docTypeId);

        if ($subTypeId) {
            $mlQuery->where('dr.sub_type_id', $subTypeId);
        } else {
            $mlQuery->whereNull('dr.sub_type_id');
        }

        if (self::hasColumnCached('dcs_document_requests', 'deleted_at')) {
            $mlQuery->whereNull('dr.deleted_at');
        }
        if (self::hasColumnCached('dcs_masterlist_registration', 'revision_status')) {
            $mlQuery->whereIn('ml.revision_status', ['latest', 'obsolete', 'superseded']);
        }
        if ($beforeReviseNo !== null) {
            $mlQuery->where('ml.revise_no', '<', $beforeReviseNo);
        }
        if ($excludeRequestId) {
            $mlQuery->where('ml.request_id', '!=', $excludeRequestId);
        }

        $priorRequestIds = $mlQuery->pluck('ml.request_id')->unique()->filter()->values()->all();
        if ($priorRequestIds === []) {
            return [];
        }

        $priorCols = ['r.office_id', 'o.office_name', 'r.copies'];
        if (self::hasColumnCached('dcs_retrieval_offices', 'retrieval_date')) {
            $priorCols[] = 'r.retrieval_date';
        }
        if (self::hasColumnCached('dcs_retrieval_offices', 'retrieval_time')) {
            $priorCols[] = 'r.retrieval_time';
        }

        $rows = DB::table('dcs_retrieval_offices as r')
            ->join('dcs_document_retrieval as ret', 'ret.id', '=', 'r.retrieval_id')
            ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office') . ' as o', 'o.id', '=', 'r.office_id')
            ->whereIn('ret.request_id', $priorRequestIds)
            ->whereRaw('LOWER(r.retrieval_status) = ?', ['retrieved'])
            ->whereNotNull('r.office_id')
            ->orderByDesc('ret.id')
            ->orderByDesc('r.id')
            ->get($priorCols);

        $byOffice = [];
        foreach ($rows as $row) {
            $oid = (int) $row->office_id;
            if ($oid <= 0 || isset($byOffice[$oid])) {
                continue;
            }
            $byOffice[$oid] = [
                'office_id' => $oid,
                'office_name' => $row->office_name ?? 'Unknown Office',
                'copies' => max(1, (int) ($row->copies ?? 1)),
                'retrieval_status' => 'retrieved',
                'retrieval_date' => property_exists($row, 'retrieval_date') ? $row->retrieval_date : null,
                'retrieval_time' => property_exists($row, 'retrieval_time') ? $row->retrieval_time : null,
            ];
        }

        return array_values($byOffice);
    }

    /**
     * Fills extra fields onto rows for the UI (hydrate distribution receipt names).
     *
     * DEBUG: blank/missing originator or Undefined property → check here.
     */
    private static function hydrateDistributionReceiptNames(Collection $distributionOffices): Collection
    {
        if ($distributionOffices->isEmpty() || ! self::hasColumnCached('dcs_distribution_offices', 'office_received_by')) {
            return $distributionOffices;
        }

        $receiverIds = $distributionOffices
            ->pluck('office_received_by')
            ->filter(fn ($id) => $id !== null && (int) $id > 0)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $names = [];
        if ($receiverIds !== []) {
            $accDetailsTbl = self::hasTableCached('sys_account_details') ? 'sys_account_details' : 'account_details';
            $names = DB::table($accDetailsTbl)
                ->whereIn('account_id', $receiverIds)
                ->get(['account_id', 'first_name', 'last_name'])
                ->mapWithKeys(fn ($d) => [
                    (int) $d->account_id => trim(trim((string) ($d->first_name ?? '')) . ' ' . trim((string) ($d->last_name ?? ''))),
                ])
                ->all();
        }

        foreach ($distributionOffices as $row) {
            $rid = (int) ($row->office_received_by ?? 0);
            $row->received_by_name = $rid > 0 ? trim((string) ($names[$rid] ?? '')) : '';
        }

        return $distributionOffices;
    }

    /**
     * Put retrieved offices onto Distribution (not Retrieval).
     * Own request retrieved + prior-revision retrieved.
     */
    private static function mergeRetrievedIntoDistribution(
        Collection $distributionOffices,
        Collection $ownRetrieved,
        array $priorRetrieved
    ): Collection {
        $have = $distributionOffices->pluck('office_id')->map(fn ($id) => (int) $id)->filter()->all();

        $toAdd = [];
        foreach ($ownRetrieved as $row) {
            $toAdd[] = [
                'office_id' => (int) ($row->office_id ?? 0),
                'office_name' => $row->office_name ?? 'Unknown Office',
                'copies' => max(1, (int) ($row->copies ?? 1)),
            ];
        }
        foreach ($priorRetrieved as $row) {
            $toAdd[] = [
                'office_id' => (int) ($row['office_id'] ?? 0),
                'office_name' => $row['office_name'] ?? 'Unknown Office',
                'copies' => max(1, (int) ($row['copies'] ?? 1)),
            ];
        }

        foreach ($toAdd as $row) {
            $oid = (int) $row['office_id'];
            if ($oid <= 0 || in_array($oid, $have, true)) {
                continue;
            }
            $distributionOffices->push((object) [
                'office_id' => $oid,
                'office_name' => $row['office_name'],
                'copies' => $row['copies'],
            ]);
            $have[] = $oid;
        }

        return $distributionOffices->values();
    }

    /**
     * Attaches child rows (DRF/DCN/offices/etc.) onto request objects for the UI.
     *
     * DEBUG: blank/missing originator or Undefined property → check here.
     * @param  list<string>|null  $only
     */
    // =====================================================================
    // SECTION: HYDRATE — attach child rows for list/show (requests & masterlists)
    // =====================================================================
    
    public static function hydrateRequests(Collection $docs, ?array $only = null): Collection
    {
        if ($docs->isEmpty()) {
            return $docs;
        }

        $want = static function (string $part) use ($only): bool {
            return $only === null || in_array($part, $only, true);
        };

        $ids = $docs->pluck('id')->all();
        $typeIds = $want('types')
            ? $docs->pluck('doc_type_id')->merge($docs->pluck('sub_type_id'))->filter()->unique()->all()
            : [];
        $types = $typeIds
            ? DB::table('dcs_doc_types')->whereIn('id', $typeIds)->get()->keyBy('id')
            : collect();

        $mls = $want('masterlist') || $want('sourceOffices') || $want('relatedDocs')
            ? DB::table('dcs_masterlist_registration')->whereIn('request_id', $ids)->orderBy('id')->get()
            : collect();
        if ($mls->isNotEmpty()) {
            self::attachOriginatorNames($mls);
            self::attachMasterlistKeywords($mls);
        }
        $mls = $mls->keyBy('request_id');
        $mlIds = $mls->pluck('id')->all();

        $sourceByMl = collect();
        $relatedByMl = collect();
        if ($mlIds && ($want('sourceOffices') || $only === null)) {
            $sourceByMl = DB::table('dcs_masterlist_source_offices as so')
                ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office') . ' as o', 'o.id', '=', 'so.office_id')
                ->whereIn('so.masterlist_id', $mlIds)
                ->get(['so.masterlist_id', 'so.office_id', 'o.office_name', 'o.office_code'])
                ->groupBy('masterlist_id')
                ->map(fn ($rows) => $rows->map(function ($row) {
                    $row->office = (object) [
                        'office_name' => $row->office_name,
                        'office_code' => $row->office_code ?? null,
                    ];

                    return $row;
                }));
        }

        if ($mlIds && ($want('relatedDocs') || $only === null)) {
                $relatedA = DB::table('dcs_masterlist_related_docs as rd')
                    ->join('dcs_masterlist_registration as rel', 'rel.id', '=', 'rd.related_doc_id')
                    ->whereIn('rd.masterlist_id', $mlIds)
                    ->get(['rd.masterlist_id', 'rel.doc_no', 'rel.doc_title']);
                $relatedB = DB::table('dcs_masterlist_related_docs as rd')
                    ->join('dcs_masterlist_registration as rel', 'rel.id', '=', 'rd.masterlist_id')
                    ->whereIn('rd.related_doc_id', $mlIds)
                    ->get(['rd.related_doc_id as masterlist_id', 'rel.doc_no', 'rel.doc_title']);
            $relatedByMl = $relatedA->concat($relatedB)->groupBy('masterlist_id');
        }

        $drfs = ($want('drf') || $only === null)
            ? DB::table('dcs_document_request_form')->whereIn('request_id', $ids)->orderBy('id')->get()->keyBy('request_id')
            : collect();
        $dcns = ($want('dcn') || $only === null)
            ? DB::table('dcs_document_change_notice')->whereIn('request_id', $ids)->orderBy('id')->get()->keyBy('request_id')
            : collect();
        $dcnIds = $dcns->pluck('id')->all();
        $revsByDcn = $dcnIds
            ? DB::table('dcs_doc_revision')->whereIn('dcn_id', $dcnIds)->orderBy('id')->get()->groupBy('dcn_id')
            : collect();

        $dists = ($want('distribution') || $only === null)
            ? DB::table('dcs_document_distribution')
                ->whereIn('request_id', $ids)
                ->orderBy('id')
                ->get()
                ->keyBy('request_id') // last row per request = latest distribution
            : collect();
        $distIds = $dists->pluck('id')->all();
        $distOfficeSelect = ['dof.distribution_id', 'dof.office_id', 'dof.copies', 'o.office_name'];
        if (self::hasColumnCached('dcs_distribution_offices', 'office_received_at')) {
            $distOfficeSelect[] = 'dof.office_received_at';
        }
        $distOffices = $distIds
            ? DB::table('dcs_distribution_offices as dof')
                ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office') . ' as o', 'o.id', '=', 'dof.office_id')
                ->whereIn('dof.distribution_id', $distIds)
                ->orderBy('dof.sort_order')
                ->orderBy('dof.id')
                ->get($distOfficeSelect)
                ->groupBy('distribution_id')
                ->map(fn ($rows) => $rows->map(function ($row) {
                    $row->office = (object) ['office_name' => $row->office_name];

                    return $row;
                }))
            : collect();

        $rets = ($want('retrieval') || $only === null)
            ? DB::table('dcs_document_retrieval')->whereIn('request_id', $ids)->orderBy('id')->get()->keyBy('request_id')
            : collect();
        $retIds = $rets->pluck('id')->all();
        $retOfficeSelect = ['rof.retrieval_id', 'rof.office_id', 'rof.copies', 'o.office_name'];
        if (self::hasColumnCached('dcs_retrieval_offices', 'retrieval_status')) {
            $retOfficeSelect[] = 'rof.retrieval_status';
        }
        $retOffices = $retIds
            ? DB::table('dcs_retrieval_offices as rof')
                ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office') . ' as o', 'o.id', '=', 'rof.office_id')
                ->whereIn('rof.retrieval_id', $retIds)
                ->get($retOfficeSelect)
                ->groupBy('retrieval_id')
                ->map(fn ($rows) => $rows->map(function ($row) {
                    $row->office = (object) ['office_name' => $row->office_name];

                    return $row;
                }))
            : collect();

        $approvals = ($want('approvals') || $only === null)
            ? DB::table('dcs_approval_records')->whereIn('request_id', $ids)->get()->groupBy('request_id')
            : collect();
        $stamps = ($want('stamps') || $only === null)
            ? DB::table('dcs_document_stamps')->whereIn('document_request_id', $ids)->get()->groupBy('document_request_id')
            : collect();

        $historySyllabiSelect = ['s.*', 'c.course_name', 'p.program_name', 'p.program_code'];
        if (($want('syllabi') || $only === null) && self::hasColumnCached('dcs_program_courses', 'course_code')) {
            $historySyllabiSelect[] = 'c.course_code';
        }
        if (($want('syllabi') || $only === null) && self::hasColumnCached('dcs_program_courses', 'course_type')) {
            $historySyllabiSelect[] = 'c.course_type';
        }

        $syllabi = ($want('syllabi') || $only === null)
            ? DB::table('dcs_syllabi as s')
                ->leftJoin('dcs_program_courses as c', 'c.id', '=', 's.course_id')
                ->leftJoin('dcs_programs as p', 'p.id', '=', DB::raw('COALESCE(s.program_id, c.program_id)'))
                ->whereIn('s.request_id', $ids)
                ->get($historySyllabiSelect)
            : collect();
        $sylIds = $syllabi->pluck('id')->all();
        $drfsBySyl = $sylIds
            ? DB::table('dcs_syllabi_drf as sd')
                ->leftJoin('dcs_faculties as f', 'f.id', '=', 'sd.faculty_id')
                ->whereIn('sd.syllabi_id', $sylIds)
                ->get(['sd.*', 'f.faculty_name'])
                ->groupBy('syllabi_id')
            : collect();
        $syllabiByReq = $syllabi->groupBy('request_id')->map(fn ($rows) => $rows->map(function ($row) use ($drfsBySyl) {
            $row->course = (object) [
                'course_name' => $row->course_name,
                'course_code' => $row->course_code ?? null,
                'course_type' => $row->course_type ?? null,
            ];
            $row->drfs = $drfsBySyl->get($row->id, collect());

            return $row;
        }));

        foreach ($docs as $doc) {
            $doc->docType = $types->get($doc->doc_type_id);
            $doc->subType = $types->get($doc->sub_type_id);
            $ml = $mls->get($doc->id);
            if ($ml) {
                $ml->sourceOffices = $sourceByMl->get($ml->id, collect());
                $ml->relatedList = $relatedByMl->get($ml->id, collect())->unique(fn ($r) => $r->doc_no . '|' . $r->doc_title)->values();
            }
            $doc->masterlistRegistration = $ml;
            $doc->documentRequestForm = $drfs->get($doc->id);
            $dcn = $dcns->get($doc->id);
            if ($dcn) {
                $dcn->revisions = $revsByDcn->get($dcn->id, collect());
            }
            $doc->documentChangeNotice = $dcn;
            $dist = $dists->get($doc->id);
            if ($dist) {
                $dist->offices = $distOffices->get($dist->id, collect());
            }
            $doc->documentDistribution = $dist;
            $ret = $rets->get($doc->id);
            if ($ret) {
                $ret->offices = $retOffices->get($ret->id, collect());
            }
            $doc->documentRetrieval = $ret;
            $doc->approvalRecords = $approvals->get($doc->id, collect());
            $doc->stamps = $stamps->get($doc->id, collect());
            $doc->syllabi = $syllabiByReq->get($doc->id, collect());
        }

        return $docs;
    }

    /**
     * Attaches related data onto masterlist objects for the UI.
     *
     * DEBUG: blank/missing originator or Undefined property → check here.
     */
    public static function hydrateMasterlists(Collection $records, ?array $only = null): Collection
    {
        if ($records->isEmpty()) {
            return $records;
        }

        $requestIds = $records->pluck('request_id')->filter()->unique()->all();
        $requestOnly = $only === null ? null : array_values(array_unique(array_merge($only, ['types'])));
        $requests = $requestIds
            ? self::hydrateRequests(
                DB::table('dcs_document_requests')->whereIn('id', $requestIds)->get(['id', 'doc_type_id', 'sub_type_id', 'approval_status', 'deleted_at']),
                $requestOnly
            )->keyBy(fn ($row) => (int) $row->id)
            : collect();
        $typeIds = $records->pluck('doc_type_id')->filter()->unique()->all();
        $types = $typeIds
            ? DB::table('dcs_doc_types')->whereIn('id', $typeIds)->get()->keyBy('id')
            : collect();
        $mlIds = $records->pluck('id')->all();
        $loadSources = $only === null || in_array('sourceOffices', $only, true);
        $sourceByMl = ($loadSources && $mlIds !== [])
            ? DB::table('dcs_masterlist_source_offices as so')
                ->leftJoin((self::hasTableCached('sys_office') ? 'sys_office' : 'office') . ' as o', 'o.id', '=', 'so.office_id')
                ->whereIn('so.masterlist_id', $mlIds)
                ->get(['so.masterlist_id', 'so.office_id', 'o.office_name', 'o.office_code'])
                ->groupBy('masterlist_id')
                ->map(fn ($rows) => $rows->map(function ($row) {
                    $row->office = (object) [
                        'office_name' => $row->office_name,
                        'office_code' => $row->office_code ?? null,
                    ];

                    return $row;
                }))
            : collect();

        self::attachOriginatorNames($records);
        self::attachMasterlistKeywords($records);

        foreach ($records as $ml) {
            $ml->request = $requests->get((int) $ml->request_id);
            $ml->docType = $types->get($ml->doc_type_id);
            $ml->sourceOffices = $sourceByMl->get($ml->id, collect());
        }

        return $records;
    }

    /**
     * Helper used for js catalog.
     */
    public static function jsCatalog(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        $docTypesQ = DB::table('dcs_doc_types')->orderBy('id');
        SettingsRecycleHelper::applyNotDeleted($docTypesQ, 'dcs_doc_types');
        if (self::hasColumnCached('dcs_doc_types', 'is_active')) {
            $docTypesQ->where('is_active', true);
        }
        $docTypeCols = ['id', 'parent_id', 'doc_type_name'];
        if (self::hasColumnCached('dcs_doc_types', 'allows_revision')) {
            $docTypeCols[] = 'allows_revision';
        }
        $docTypes = $docTypesQ
            ->get($docTypeCols)
            ->map(fn ($d) => [
                'doc_type_id' => $d->id,
                'parent_id' => $d->parent_id,
                'doc_type_name' => $d->doc_type_name,
                'is_syllabi_like' => self::isSyllabiLikeName($d->doc_type_name),
                'allows_revision' => self::typeAllowsRevision($d),
            ])
            ->values()
            ->all();

        $checklistsByVersion = [];
        $rows = DB::table('dcs_checklist_version as cv')
            ->join('dcs_checklist_types as ct', 'ct.id', '=', 'cv.checklist_id')
            ->orderBy('ct.id')
            ->get([
                'cv.version_id',
                'ct.id as checklist_id',
                'ct.checklist_name',
            ]);

        foreach ($rows as $row) {
            $checklistsByVersion[(string) $row->version_id][] = [
                'checklist_id' => $row->checklist_id,
                'checklist_name' => $row->checklist_name,
            ];
        }

        $programsByCollege = [];
        $programsQ = DB::table('dcs_programs')->orderBy('program_name');
        SettingsRecycleHelper::applyNotDeleted($programsQ, 'dcs_programs');
        foreach ($programsQ->get(['id', 'college_id', 'program_name', 'program_code']) as $p) {
            $programsByCollege[(string) $p->college_id][] = [
                'program_id' => $p->id,
                'program_name' => $p->program_name,
                'program_code' => $p->program_code,
            ];
        }

        $courseColumns = ['id', 'program_id', 'semester_id', 'course_name'];
        if (self::hasColumnCached('dcs_program_courses', 'course_code')) {
            $courseColumns[] = 'course_code';
        }
        if (self::hasColumnCached('dcs_program_courses', 'year_level')) {
            $courseColumns[] = 'year_level';
        }
        if (self::hasColumnCached('dcs_program_courses', 'course_type')) {
            $courseColumns[] = 'course_type';
        }
        $hasCourseSchoolYear = self::hasColumnCached('dcs_program_courses', 'school_year_id');
        if ($hasCourseSchoolYear) {
            $courseColumns[] = 'school_year_id';
        }
        $hasCourseCurriculum = self::hasColumnCached('dcs_program_courses', 'curriculum_id');
        if ($hasCourseCurriculum) {
            $courseColumns[] = 'curriculum_id';
        }

        $curriculaByProgram = [];
        $curriculumMetaById = [];
        if (self::hasTableCached('dcs_program_curricula')) {
            $currQ = DB::table('dcs_program_curricula')
                ->whereNull('deleted_at')
                ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
                ->orderByDesc('is_default_for_new')
                ->orderByDesc('effective_year')
                ->orderByDesc('id');
            foreach ($currQ->get(['id', 'program_id', 'curriculum_name', 'effective_year', 'status', 'is_default_for_new']) as $cur) {
                $row = [
                    'id' => (int) $cur->id,
                    'program_id' => (int) $cur->program_id,
                    'curriculum_name' => (string) $cur->curriculum_name,
                    'effective_year' => $cur->effective_year !== null ? (int) $cur->effective_year : null,
                    'status' => (string) ($cur->status ?: 'active'),
                    'is_default_for_new' => (bool) ($cur->is_default_for_new ?? false),
                ];
                $curriculaByProgram[(int) $cur->program_id][] = $row;
                $curriculumMetaById[(int) $cur->id] = $row;
            }
        }

        $coursesByProgramSemester = [];
        // Shared institutional catalog is retired; keep empty map for older JS readers.
        $coursesBySharedSemester = [];
        $coursesQ = DB::table('dcs_program_courses')->whereNotNull('program_id');
        if ($hasCourseCurriculum) {
            $coursesQ->where(function ($q) use ($hasCourseSchoolYear) {
                $q->whereNotNull('curriculum_id')->where('curriculum_id', '>', 0);
                if ($hasCourseSchoolYear) {
                    $q->orWhere(function ($q2) {
                        $q2->whereNotNull('school_year_id')->where('school_year_id', '>', 0);
                    });
                }
            });
        } elseif ($hasCourseSchoolYear) {
            $coursesQ->whereNotNull('school_year_id')
                ->where('school_year_id', '>', 0);
        }
        if (self::hasColumnCached('dcs_program_courses', 'year_level')) {
            $coursesQ->orderByRaw("CASE year_level
                WHEN '1st Year' THEN 1
                WHEN '2nd Year' THEN 2
                WHEN '3rd Year' THEN 3
                WHEN '4th Year' THEN 4
                WHEN '5th Year' THEN 5
                ELSE 99 END");
        }
        if (self::hasColumnCached('dcs_program_courses', 'course_type')) {
            $coursesQ->orderByRaw("CASE course_type
                WHEN 'GE Courses' THEN 1
                WHEN 'PE Courses' THEN 2
                WHEN 'NSTP' THEN 3
                WHEN 'Major' THEN 4
                ELSE 99 END");
        }
        if (self::hasColumnCached('dcs_program_courses', 'course_code')) {
            $coursesQ->orderBy('course_code');
        }
        $coursesQ->orderBy('course_name')->orderBy('id');
        SettingsRecycleHelper::applyNotDeleted($coursesQ, 'dcs_program_courses');
        foreach ($coursesQ->get($courseColumns) as $c) {
            $currId = $hasCourseCurriculum ? (int) ($c->curriculum_id ?? 0) : 0;
            $currMeta = $currId > 0 ? ($curriculumMetaById[$currId] ?? null) : null;
            $payload = [
                'id' => $c->id,
                'program_id' => (int) $c->program_id,
                'curriculum_id' => $currId,
                'curriculum_name' => $currMeta['curriculum_name'] ?? '',
                'curriculum_status' => $currMeta['status'] ?? 'active',
                'course_name' => $c->course_name,
                'course_code' => $c->course_code ?? '',
                'year_level' => $c->year_level ?? '',
                'course_type' => $c->course_type ?? '',
                'school_year_id' => $hasCourseSchoolYear ? (int) ($c->school_year_id ?? 0) : 0,
                // Faculty is chosen during Syllabi / TOS-Rubrics registration (college-scoped).
                'faculties' => [],
            ];
            $coursesByProgramSemester[$c->program_id.':'.$c->semester_id][] = $payload;
        }

        return $cache = [
            'offices' => self::applySelectableOfficesFilter(
                DB::table(self::hasTableCached('sys_office') ? 'sys_office' : 'office')
                    ->where('is_active', true)
            )
                ->orderBy('office_name')
                ->get(['id', 'office_name', 'office_code', 'cluster'])
                ->map(fn ($o) => [
                    'office_id' => $o->id,
                    'office_name' => $o->office_name,
                    'office_code' => $o->office_code,
                    'cluster' => $o->cluster,
                ])
                ->values()
                ->all(),
            'clusters' => DB::table(self::hasTableCached('sys_cluster') ? 'sys_cluster' : 'cluster')
                ->where('is_active', true)
                ->orderBy('cluster_name')
                ->get(['id', 'cluster_name', 'cluster_code'])
                ->map(fn ($c) => [
                    'cluster_id' => $c->id,
                    'cluster_name' => $c->cluster_name,
                    'cluster_code' => $c->cluster_code,
                ])
                ->values()
                ->all(),
            'distributionOfficeGroups' => \App\Helpers\DistributionOfficeGroupHelper::listForCatalog(),
            'docTypes' => $docTypes,
            'versionTypes' => DB::table('dcs_version_type')
                ->orderBy('version_name')
                ->get(['id', 'version_name'])
                ->map(fn ($v) => [
                    'version_id' => $v->id,
                    'version_name' => $v->version_name,
                ])
                ->values()
                ->all(),
            'approvalBodies' => DB::table('dcs_approval_body')
                ->orderBy('approval_name')
                ->get(['id', 'approval_name'])
                ->map(fn ($a) => [
                    'approval_body_id' => $a->id,
                    'approval_name' => $a->approval_name,
                ])
                ->values()
                ->all(),
            'originators' => (function () {
                $hidden = class_exists(\App\Helpers\OfficeIntakeHelper::class)
                    ? \App\Helpers\OfficeIntakeHelper::hiddenSuggestionKeys('originator')
                    : [];
                $seen = [];
                $list = [];
                $push = static function (?string $raw, int $id = 0) use (&$seen, &$list, $hidden): void {
                    $name = trim((string) $raw);
                    if ($name === '') {
                        return;
                    }
                    $key = mb_strtolower($name);
                    if (isset($hidden[$key]) || isset($seen[$key])) {
                        return;
                    }
                    $seen[$key] = true;
                    $list[] = [
                        'originator_id' => $id,
                        'originator_name' => $name,
                    ];
                };

                // Pull originators actually used in Masterlist registrations first
                if (self::hasTableCached('dcs_masterlist_originators') && self::hasTableCached('dcs_originators')) {
                    $usedRows = DB::table('dcs_masterlist_originators as mo')
                        ->join('dcs_originators as og', 'og.id', '=', 'mo.originator_id')
                        ->when(self::hasColumnCached('dcs_originators', 'deleted_at'), fn ($q) => $q->whereNull('og.deleted_at'))
                        ->distinct()
                        ->orderBy('og.originator_name')
                        ->get(['og.id', 'og.originator_name']);
                    foreach ($usedRows as $o) {
                        $push($o->originator_name, (int) $o->id);
                    }
                }
                if (self::hasTableCached('dcs_masterlist_registration') && self::hasColumnCached('dcs_masterlist_registration', 'originator_name')) {
                    $mlNames = DB::table('dcs_masterlist_registration')
                        ->whereNotNull('originator_name')
                        ->where('originator_name', '!=', '')
                        ->distinct()
                        ->pluck('originator_name');
                    foreach ($mlNames as $n) {
                        foreach (preg_split('/\s*,\s*/', (string) $n) ?: [] as $part) {
                            $push($part, 0);
                        }
                    }
                }
                // Include any remaining non-deleted catalog originators as suggestions
                if (self::hasTableCached('dcs_originators')) {
                    $catQ = DB::table('dcs_originators')->orderBy('originator_name');
                    SettingsRecycleHelper::applyNotDeleted($catQ, 'dcs_originators');
                    foreach ($catQ->get(['id', 'originator_name']) as $o) {
                        $push($o->originator_name, (int) $o->id);
                    }
                }

                usort($list, static fn ($a, $b) => strcasecmp($a['originator_name'], $b['originator_name']));

                return $list;
            })(),
            'checklistsByVersion' => $checklistsByVersion,
            'colleges' => tap(DB::table('dcs_colleges')->orderBy('college_name'), fn ($q) => SettingsRecycleHelper::applyNotDeleted($q, 'dcs_colleges'))
                ->get(array_values(array_filter([
                    'id',
                    'college_name',
                    self::hasColumnCached('dcs_colleges', 'college_code') ? 'college_code' : null,
                ])))
                ->map(fn ($c) => [
                    'college_id' => $c->id,
                    'college_name' => $c->college_name,
                    'college_code' => $c->college_code ?? null,
                ])
                ->values()
                ->all(),
            'semesters' => tap(DB::table('dcs_semesters')->orderBy('id'), fn ($q) => SettingsRecycleHelper::applyNotDeleted($q, 'dcs_semesters'))
                ->get(['id', 'semester_name'])
                ->map(fn ($s) => [
                    'semester_id' => $s->id,
                    'semester_name' => $s->semester_name,
                ])
                ->values()
                ->all(),
            'schoolYears' => tap(DB::table('dcs_school_years')->orderBy('school_year'), fn ($q) => SettingsRecycleHelper::applyNotDeleted($q, 'dcs_school_years'))
                ->get(['id', 'school_year'])
                ->map(fn ($y) => [
                    'school_year_id' => $y->id,
                    'school_year' => $y->school_year,
                ])
                ->values()
                ->all(),
            'programsByCollege' => $programsByCollege,
            'curriculaByProgram' => $curriculaByProgram,
            'coursesByProgramSemester' => $coursesByProgramSemester,
            'coursesBySharedSemester' => $coursesBySharedSemester,
            'faculties' => (function () {
                $q = DB::table('dcs_faculties')->orderBy('faculty_name');
                SettingsRecycleHelper::applyNotDeleted($q, 'dcs_faculties');
                $rows = $q->get(['id', 'faculty_name']);
                $collegeMap = \App\Helpers\FacultyCollegeHelper::collegeIdsByFaculty(
                    $rows->pluck('id')->map(fn ($id) => (int) $id)->all()
                );

                return $rows->map(fn ($f) => [
                    'id' => $f->id,
                    'faculty_name' => $f->faculty_name,
                    'college_ids' => $collegeMap[(int) $f->id] ?? [],
                    // Legacy single-college key for older cached front-end code.
                    'college_id' => ($collegeMap[(int) $f->id][0] ?? null),
                ])->values()->all();
            })(),
        ];
    }

    /**
     * Helper used for check drf no.
     */
    public static function checkDrfNo(Request $request): array
    {
        $drfNo = RegisterPersistHelper::normalizeDrfNo($request->input('drf_no'));
        $excludeRequestId = (int) $request->input('exclude_request_id', 0);
        if ($drfNo === '') {
            return ['exists' => false, 'message' => ''];
        }

        if (RegisterPersistHelper::drfNoTaken($drfNo, $excludeRequestId)) {
            return [
                'exists' => true,
                'message' => 'DRF No. "' . $drfNo . '" is already used. Please enter a unique DRF number.',
            ];
        }

        return ['exists' => false, 'message' => 'DRF number is available.'];
    }
}
