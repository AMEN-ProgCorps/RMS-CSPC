<?php

namespace App\Helpers;

use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Parent-child revision grouping for the Office Intake Masterlist.
 *
 * Mirrors the Admin DCS Database stacking model:
 *   - Parent row: Latest revision held by this office (or highest held revision if a newer one is still in Incoming).
 *   - Child rows: Superseded / Obsolete older revisions held by this office, collapsible under the parent row.
 *
 * UI: resources/views/pages/dcs/office/documents.blade.php
 */
class OfficeMasterlistHelper
{
    /**
     * Paginates grouped office masterlist families (parent + collapsible child revisions).
     *
     * @return array{
     *   paginator: LengthAwarePaginator,
     *   total_groups: int,
     *   total_revisions: int,
     *   groups_with_children: int
     * }
     */
    public static function paginateGrouped(
        string $groupKey = 'all',
        ?int $officeId = null,
        int $perPage = 25,
        int $page = 1,
        string $search = '',
        string $revisionStatus = 'all'
    ): array {
        $officeId = $officeId ?? RegisterQueryHelper::currentOfficeId();
        $perPage = max(10, min(100, $perPage));
        $page = max(1, $page);
        $search = trim($search);
        $revisionStatus = strtolower(trim($revisionStatus));
        if (! in_array($revisionStatus, ['all', 'latest', 'superseded', 'obsolete'], true)) {
            $revisionStatus = 'all';
        }

        if (! $officeId) {
            return [
                'paginator' => new LengthAwarePaginator([], 0, $perPage, $page, [
                    'path' => request()->url(),
                    'pageName' => 'page',
                ]),
                'total_groups' => 0,
                'total_revisions' => 0,
                'groups_with_children' => 0,
            ];
        }

        $groups = self::buildGroups($groupKey, (int) $officeId, $search, $revisionStatus);
        $totalGroups = count($groups);
        $totalRevisions = 0;
        $groupsWithChildren = 0;
        foreach ($groups as $g) {
            $childCount = count($g['children']);
            $totalRevisions += 1 + $childCount;
            if ($childCount > 0) {
                $groupsWithChildren++;
            }
        }

        $lastPage = max(1, (int) ceil(max(0, $totalGroups) / $perPage));
        $page = min($page, $lastPage);
        $offset = ($page - 1) * $perPage;
        $slice = array_slice($groups, $offset, $perPage);

        $itemNo = $offset;
        foreach ($slice as &$g) {
            $itemNo++;
            $g['item_no'] = $itemNo;
        }
        unset($g);

        $paginator = new LengthAwarePaginator(
            $slice,
            $totalGroups,
            $perPage,
            $page,
            [
                'path' => request()->url(),
                'pageName' => 'page',
            ]
        );

        return [
            'paginator' => $paginator,
            'total_groups' => $totalGroups,
            'total_revisions' => $totalRevisions,
            'groups_with_children' => $groupsWithChildren,
        ];
    }

    /**
     * Builds all parent-child groups for one office + type tab + search + status filter.
     *
     * @return list<array{
     *   rev_key: string,
     *   doc_no: string,
     *   parent: array<string, mixed>,
     *   children: list<array<string, mixed>>,
     *   has_revisions: bool,
     *   obsolete_count: int,
     *   auto_expand: bool
     * }>
     */
    public static function buildGroups(
        string $groupKey,
        int $officeId,
        string $search = '',
        string $revisionStatus = 'all'
    ): array {
        // 1. Identify which masterlist rows this office has already received & appraised,
        //    and capture each request's latest received timestamp so newest received docs sort first.
        $receivedQuery = OfficeIntakeHelper::officeDocumentsFilteredQuery($groupKey, $officeId, 'received');
        $receivedMlIds = array_flip(
            $receivedQuery->select('ml.id')->pluck('ml.id')->map(fn ($id) => (int) $id)->all()
        );
        if ($receivedMlIds === []) {
            return [];
        }

        $receivedAtByReq = [];
        if (Schema::hasTable('dcs_document_distribution') && Schema::hasColumn('dcs_document_distribution', 'received_at')) {
            $distRows = DB::table('dcs_document_distribution')
                ->where('office_id', $officeId)
                ->whereNotNull('received_at')
                ->selectRaw('request_id, MAX(received_at) as latest_received_at')
                ->groupBy('request_id')
                ->get();
            foreach ($distRows as $dr) {
                $ts = strtotime((string) $dr->latest_received_at);
                if ($ts !== false) {
                    $receivedAtByReq[(int) $dr->request_id] = $ts;
                }
            }
        }

        // 2. Fetch all non-draft, non-deleted distributed rows for this office so complete families
        //    stay intact (same parent + children as Admin Database) whenever the office already holds
        //    at least one received & appraised copy in that family.
        $query = OfficeIntakeHelper::officeDocumentsFilteredQuery($groupKey, $officeId, 'all');

        $hasRequests = Schema::hasTable('dcs_document_requests');
        $hasPages = Schema::hasColumn('dcs_masterlist_registration', 'no_pages');
        $hasRequestId = Schema::hasColumn('dcs_masterlist_registration', 'request_id');
        $hasRevStatus = RegisterQueryHelper::supportsRevisionStatus();
        $hasRevisedFrom = Schema::hasColumn('dcs_masterlist_registration', 'revised_from_doc_no');
        $hasStackGroup = Schema::hasColumn('dcs_masterlist_registration', 'stack_group');

        $select = [
            'ml.id',
            'ml.doc_no',
            'ml.revise_no',
            'ml.doc_title',
            'ml.effectivity_date',
            'ml.doc_type_id as ml_doc_type_id',
        ];
        if ($hasPages) {
            $select[] = 'ml.no_pages';
        }
        if ($hasRequestId) {
            $select[] = 'ml.request_id';
        }
        if ($hasRevStatus) {
            $select[] = 'ml.revision_status';
        }
        if ($hasRevisedFrom) {
            $select[] = 'ml.revised_from_doc_no';
        }
        if ($hasStackGroup) {
            $select[] = 'ml.stack_group';
        }

        if ($hasRequests && $hasRequestId) {
            $query->leftJoin('dcs_document_requests as dr_grp', 'dr_grp.id', '=', 'ml.request_id');
            $select[] = 'dr_grp.doc_type_id as dr_doc_type_id';
            $select[] = 'dr_grp.sub_type_id as dr_sub_type_id';
        }

        $records = $query
            ->select($select)
            ->orderByDesc('ml.revise_no')
            ->orderByDesc('ml.id')
            ->get();

        if ($records->isEmpty()) {
            return [];
        }

        // Deduplicate by request_id (or ml.id) in case of multiple distribution rows for the same request.
        $byReq = [];
        foreach ($records as $rec) {
            $dedupKey = ((int) ($rec->request_id ?? 0)) > 0
                ? 'req:' . (int) $rec->request_id
                : 'ml:' . (int) $rec->id;
            if (isset($byReq[$dedupKey])) {
                continue;
            }
            $byReq[$dedupKey] = self::mapRecord($rec);
        }

        $allRows = collect(array_values($byReq));

        // Group into document families using Admin Database's inventoryStackKey.
        $grouped = $allRows->groupBy(fn (array $row) => RegisterQueryHelper::inventoryStackKey($row));

        $groups = collect();
        foreach ($grouped as $stackKey => $rows) {
            $allowsRevision = (bool) ($rows->first()['allows_revision'] ?? true);
            $sorted = $rows->sortByDesc(function (array $r) use ($allowsRevision): string {
                $status = strtolower(trim((string) ($r['revision_status'] ?? 'latest')));
                $latestRank = ($status === 'latest' || $status === '') ? 1 : 0;

                if ($allowsRevision) {
                    return sprintf('%d-%010d-%010d', $latestRank, (int) ($r['rev_no'] ?? 0), (int) ($r['ml_id'] ?? 0));
                }

                return sprintf('%d|%s|%010d', $latestRank, (string) ($r['effectivity_raw'] ?? ''), (int) ($r['ml_id'] ?? 0));
            })->values();

            $parent = $sorted->first();
            $children = $sorted
                ->slice(1)
                ->values()
                ->all();

            $groups->push([
                'stack_key' => (string) $stackKey,
                'doc_no' => $parent['doc_no'],
                'doc_type_id' => $parent['doc_type_id'],
                'sub_type_id' => $parent['sub_type_id'],
                'allows_revision' => $allowsRevision,
                'parent' => $parent,
                'children' => $children,
            ]);
        }

        // Fold renumbered document lineages (revised_from_doc_no) into their newer parent family.
        $groups = self::mergeRenumberedLineages($groups);

        // Keep only families where this office has already received & appraised at least one copy
        // (brand-new documents stay strictly in Incoming until received & appraised, while existing
        // families keep their complete revision chain with the newest revision as parent).
        $groups = $groups->filter(function (array $g) use ($receivedMlIds): bool {
            if (isset($receivedMlIds[(int) ($g['parent']['ml_id'] ?? 0)])) {
                return true;
            }
            foreach ($g['children'] ?? [] as $c) {
                if (isset($receivedMlIds[(int) ($c['ml_id'] ?? 0)])) {
                    return true;
                }
            }

            return false;
        })->values();

        // Apply search & status filter.
        $needle = mb_strtolower(trim($search));
        $filtered = [];
        foreach ($groups as $g) {
            $parent = $g['parent'];
            $children = $g['children'];

            if ($revisionStatus !== 'all') {
                $allMembers = array_merge([$parent], $children);
                $matching = array_values(array_filter(
                    $allMembers,
                    fn (array $r) => strtolower((string) ($r['status'] ?? 'latest')) === $revisionStatus
                ));
                if ($matching === []) {
                    continue;
                }
                if ($revisionStatus === 'latest') {
                    // When filtering to Latest only, keep Latest parent and hide superseded/obsolete children.
                    $parent = $matching[0];
                    $children = array_slice($matching, 1);
                } else {
                    // When filtering to Superseded or Obsolete, promote the matching rows cleanly.
                    $parent = $matching[0];
                    $children = array_slice($matching, 1);
                }
            }

            $autoExpand = false;
            if ($needle !== '') {
                $parentMatches = self::rowMatchesSearch($parent, $needle);
                $childMatches = false;
                foreach ($children as $c) {
                    if (self::rowMatchesSearch($c, $needle)) {
                        $childMatches = true;
                        break;
                    }
                }
                if (! $parentMatches && ! $childMatches) {
                    continue;
                }
                if (! $parentMatches && $childMatches) {
                    $autoExpand = true;
                }
            }

            $revKey = 'ofi-rev-' . (int) ($parent['request_id'] ?? 0) . '-' . (int) ($parent['ml_id'] ?? 0);
            $latestReceivedTs = (int) ($receivedAtByReq[(int) ($parent['request_id'] ?? 0)] ?? 0);
            foreach ($children as $c) {
                $cTs = (int) ($receivedAtByReq[(int) ($c['request_id'] ?? 0)] ?? 0);
                if ($cTs > $latestReceivedTs) {
                    $latestReceivedTs = $cTs;
                }
            }
            $filtered[] = [
                'rev_key' => $revKey,
                'doc_no' => (string) ($parent['doc_no'] ?? ''),
                'parent' => $parent,
                'children' => $children,
                'has_revisions' => $children !== [],
                'obsolete_count' => count($children),
                'auto_expand' => $autoExpand,
                '_received_ts' => $latestReceivedTs,
            ];
        }

        // Sort parent rows: most recently received document first, then newest ml_id DESC.
        usort($filtered, static function (array $a, array $b): int {
            $aTs = (int) ($a['_received_ts'] ?? 0);
            $bTs = (int) ($b['_received_ts'] ?? 0);
            if ($aTs !== $bTs) {
                return $bTs <=> $aTs;
            }
            $aId = (int) ($a['parent']['ml_id'] ?? 0);
            $bId = (int) ($b['parent']['ml_id'] ?? 0);
            if ($aId !== $bId) {
                return $bId <=> $aId;
            }

            return strnatcasecmp((string) ($a['doc_no'] ?? ''), (string) ($b['doc_no'] ?? ''));
        });

        foreach ($filtered as &$item) {
            unset($item['_received_ts']);
        }
        unset($item);

        return $filtered;
    }

    /**
     * Maps a raw DB masterlist record into a normalized row array.
     *
     * @return array<string, mixed>
     */
    private static function mapRecord(object $rec): array
    {
        $docTypeId = (int) ($rec->dr_doc_type_id ?? $rec->ml_doc_type_id ?? 0);
        $subTypeId = (int) ($rec->dr_sub_type_id ?? 0);
        $allowsRevision = RegisterQueryHelper::effectiveTypeAllowsRevision(
            $docTypeId > 0 ? $docTypeId : null,
            $subTypeId > 0 ? $subTypeId : null
        );

        $rawStatus = strtolower(trim((string) ($rec->revision_status ?? '')));
        $statusLabel = match ($rawStatus) {
            'superseded' => 'Superseded',
            'obsolete' => 'Obsolete',
            'archived' => 'Archived',
            default => 'Latest',
        };

        $pagesRaw = $rec->no_pages ?? null;
        $pages = ($pagesRaw !== null && $pagesRaw !== '')
            ? (string) (int) $pagesRaw
            : '';

        return [
            'ml_id' => (int) $rec->id,
            'request_id' => (int) ($rec->request_id ?? 0),
            'doc_no' => trim((string) ($rec->doc_no ?? '')),
            'rev_no' => (int) ($rec->revise_no ?? 0),
            'doc_title' => trim((string) ($rec->doc_title ?? '')),
            'title' => trim((string) ($rec->doc_title ?? '')),
            'pages' => $pages,
            'effectivity_raw' => $rec->effectivity_date ? (string) $rec->effectivity_date : '',
            'effectivity_date' => $rec->effectivity_date
                ? RegisterQueryHelper::formatRdpPeriodDate($rec->effectivity_date)
                : null,
            'revision_status' => $rawStatus !== '' ? $rawStatus : 'latest',
            'status' => $statusLabel,
            'doc_type_id' => $docTypeId,
            'sub_type_id' => $subTypeId,
            'allows_revision' => $allowsRevision,
            'revised_from_doc_no' => trim((string) ($rec->revised_from_doc_no ?? '')),
            'stack_group' => trim((string) ($rec->stack_group ?? '')),
        ];
    }

    /**
     * Merges renumbered document families when a newer revision's revised_from_doc_no matches an older group's doc_no.
     *
     * @param  \Illuminate\Support\Collection<int, array<string, mixed>>  $groups
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private static function mergeRenumberedLineages($groups)
    {
        $indexed = $groups->values()->all();
        $byDocNo = [];
        foreach ($indexed as $i => $g) {
            $docNo = strtolower(trim((string) ($g['doc_no'] ?? '')));
            if ($docNo !== '' && ! isset($byDocNo[$docNo])) {
                $byDocNo[$docNo] = $i;
            }
        }

        $absorbed = [];
        foreach ($indexed as $i => $g) {
            if (isset($absorbed[$i])) {
                continue;
            }
            $allMembers = array_merge([$g['parent']], $g['children']);
            $priorDocNos = [];
            foreach ($allMembers as $m) {
                $from = strtolower(trim((string) ($m['revised_from_doc_no'] ?? '')));
                if ($from !== '' && $from !== strtolower(trim((string) ($g['doc_no'] ?? '')))) {
                    $priorDocNos[] = $from;
                }
            }
            $priorDocNos = array_values(array_unique($priorDocNos));
            if ($priorDocNos === []) {
                continue;
            }

            $extraChildren = [];
            $visited = [$i => true];
            $queue = $priorDocNos;
            while ($queue !== []) {
                $priorNo = array_shift($queue);
                if (! isset($byDocNo[$priorNo])) {
                    continue;
                }
                $pIdx = $byDocNo[$priorNo];
                if (isset($visited[$pIdx]) || isset($absorbed[$pIdx])) {
                    continue;
                }
                $visited[$pIdx] = true;
                $absorbed[$pIdx] = true;

                $priorGroup = $indexed[$pIdx];
                foreach (array_merge([$priorGroup['parent']], $priorGroup['children']) as $pm) {
                    $extraChildren[] = $pm;
                    $nextFrom = strtolower(trim((string) ($pm['revised_from_doc_no'] ?? '')));
                    if ($nextFrom !== '' && isset($byDocNo[$nextFrom]) && ! isset($visited[$byDocNo[$nextFrom]])) {
                        $queue[] = $nextFrom;
                    }
                }
            }

            if ($extraChildren !== []) {
                $stack = array_merge([$indexed[$i]['parent']], $indexed[$i]['children'], $extraChildren);
                usort($stack, static function (array $a, array $b): int {
                    $aLatest = strtolower((string) ($a['revision_status'] ?? 'latest')) === 'latest' ? 1 : 0;
                    $bLatest = strtolower((string) ($b['revision_status'] ?? 'latest')) === 'latest' ? 1 : 0;
                    if ($aLatest !== $bLatest) {
                        return $bLatest <=> $aLatest;
                    }
                    $revCmp = ((int) ($b['rev_no'] ?? 0)) <=> ((int) ($a['rev_no'] ?? 0));
                    if ($revCmp !== 0) {
                        return $revCmp;
                    }

                    return ((int) ($b['ml_id'] ?? 0)) <=> ((int) ($a['ml_id'] ?? 0));
                });
                $indexed[$i]['parent'] = $stack[0];
                $indexed[$i]['doc_no'] = $stack[0]['doc_no'];
                $indexed[$i]['children'] = array_slice($stack, 1);
            }
        }

        $out = [];
        foreach ($indexed as $i => $g) {
            if (! isset($absorbed[$i])) {
                $out[] = $g;
            }
        }

        return collect($out);
    }

    /**
     * Compact JSON payload for client-side Masterlist filtering, tabbing, search, and pagination.
     *
     * @return array{
     *   groups: list<array<string, mixed>>,
     *   group_defs: array<string, string>,
     *   pending_total: int
     * }
     */
    public static function clientPayload(?int $officeId = null): array
    {
        $officeId = $officeId ?? RegisterQueryHelper::currentOfficeId();
        $groupDefs = OfficeIntakeHelper::documentGroupDefs();

        if (! $officeId) {
            return [
                'groups' => [],
                'group_defs' => $groupDefs,
                'pending_total' => 0,
            ];
        }

        $typeIdToGroup = [];
        foreach (array_keys($groupDefs) as $gk) {
            foreach (OfficeIntakeHelper::docTypeIdsForGroup($gk) as $tid) {
                $typeIdToGroup[(int) $tid] = $gk;
            }
        }

        $rawGroups = self::buildGroups('all', (int) $officeId, '', 'all');
        $compact = [];
        foreach ($rawGroups as $g) {
            $parent = $g['parent'];
            $pTypeId = (int) ($parent['doc_type_id'] ?? 0);
            $pSubId = (int) ($parent['sub_type_id'] ?? 0);
            $gk = $typeIdToGroup[$pSubId] ?? $typeIdToGroup[$pTypeId] ?? 'internal_docs';

            $slimRow = static fn (array $r): array => [
                'ml_id' => (int) ($r['ml_id'] ?? 0),
                'request_id' => (int) ($r['request_id'] ?? 0),
                'doc_no' => (string) ($r['doc_no'] ?? ''),
                'rev_no' => (int) ($r['rev_no'] ?? 0),
                'doc_title' => (string) ($r['doc_title'] ?? ''),
                'status' => (string) ($r['status'] ?? 'Latest'),
                'status_class' => strtolower((string) ($r['status'] ?? 'latest')),
                'effectivity_date' => $r['effectivity_date'] ?? '—',
                'pages' => (string) ($r['pages'] ?? ''),
            ];

            $children = array_map($slimRow, (array) ($g['children'] ?? []));
            $compact[] = [
                'rev_key' => (string) ($g['rev_key'] ?? ''),
                'group_key' => $gk,
                'parent' => $slimRow($parent),
                'children' => $children,
                'has_revisions' => $children !== [],
            ];
        }

        return [
            'groups' => $compact,
            'group_defs' => $groupDefs,
            'pending_total' => (int) OfficeIntakeHelper::officeDocumentTotal((int) $officeId, 'pending'),
        ];
    }

    /**
     * Checks whether a single row matches the search needle.
     */
    private static function rowMatchesSearch(array $row, string $needle): bool
    {
        if ($needle === '') {
            return true;
        }
        $docNo = mb_strtolower((string) ($row['doc_no'] ?? ''));
        $title = mb_strtolower((string) ($row['doc_title'] ?? ''));

        return str_contains($docNo, $needle) || str_contains($title, $needle);
    }
}
