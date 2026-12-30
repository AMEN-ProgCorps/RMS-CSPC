<?php

namespace App\Helpers;

use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Field-level edit history for DCS registrations (registrars can view).
 *
 * Table: dcs_document_edit_history
 * UI: register/partials/edit-history-page.blade.php + history-by-request
 *
 * DEBUG MAP:
 *   History empty after edit          → tableReady(); callers that record field diffs on update
 *   Wrong field labels                → FIELD_LABELS
 *   Page 404 / no entries             → RegisterQueryHelper::editHistoryPage*
 */
class RegisterEditHistoryHelper
{
    /** @var array<string, string> */
    private const FIELD_LABELS = [
        'doc_no' => 'Document No.',
        'doc_title' => 'Document Title',
        'revise_no' => 'Revision No.',
        'doc_receipt_date' => 'Receipt Date',
        'doc_receipt_time' => 'Receipt Time',
        'doc_registered_date' => 'Registered Date',
        'doc_registered_time' => 'Registered Time',
        'effectivity_date' => 'Effectivity Date',
        'no_pages' => 'No. of Pages',
        'originator' => 'Originator',
        'keywords' => 'Keywords',
        'deadline' => 'Deadline',
        'time_spent' => 'Time Spent (mins)',
        'scanned_masterlist' => 'Scanned Masterlist',
        'source_offices' => 'Source Offices',
        'related_documents' => 'Related Documents',
        'approval_status' => 'Approval Status',
        'approval_body' => 'Approval Body',
        'approval_date' => 'Approval Date',
        'approval_no' => 'Approval No.',
        'drf_no' => 'DRF No.',
        'drf_date' => 'DRF Date',
        'drf_receipt_date' => 'DRF Receipt Date',
        'drf_receipt_time' => 'DRF Receipt Time',
        'drf_source_offices' => 'DRF Source Offices',
        'scanned_drf' => 'Scanned DRF',
        'dcn_no' => 'DCN No.',
        'dcn_date' => 'DCN Date',
        'dcn_receipt_date' => 'DCN Receipt Date',
        'dcn_receipt_time' => 'DCN Receipt Time',
        'dcn_brief_purpose' => 'DCN Justification',
        'dcn_source_offices' => 'DCN Source Offices',
        'scanned_dcn' => 'Scanned DCN',
        'dcn_revisions' => 'DCN Document Revisions',
        'syllabi_details' => 'Syllabi / TOS Courses',
        'retrieval_offices' => 'Retrieval Offices',
        'retrieval_office_details' => 'Retrieval Details',
        'distribution_date_actual' => 'Distribution Date',
        'distribution_time_actual' => 'Distribution Time',
        'distribution_date_file' => 'Distribution Form Date',
        'distribution_time_file' => 'Distribution Form Time',
        'distribution_time_spent' => 'Distribution Time Spent (mins)',
        'distribution_remarks' => 'Distribution Remarks',
        'scanned_distribution' => 'Scanned Distribution',
        'distribution_offices' => 'Distribution Offices',
        'distribution_office_details' => 'Distribution Office Details',
    ];

    /** @var list<string> */
    private const OFFICE_LIST_FIELDS = [
        'source_offices',
        'drf_source_offices',
        'dcn_source_offices',
        'retrieval_offices',
        'distribution_offices',
    ];

    /** @var list<string> */
    private const OFFICE_DETAIL_FIELDS = [
        'retrieval_office_details',
        'distribution_office_details',
    ];

    // =====================================================================
    // SECTION: EDIT HISTORY RECORD / READ
    // =====================================================================

    /**
     * Checks if the document edit-history table exists so callers can skip history when the migration was not run.
     */
    public static function tableReady(): bool
    {
        return Schema::hasTable('dcs_document_edit_history');
    }

    /**
     * Builds a before/after snapshot of tracked registration fields (title, dates, originator, offices, etc.) for one request.
     * @return array<string, string>
     */
    public static function snapshot(int $requestId): array
    {
        if ($requestId < 1) {
            return [];
        }

        $ml = DB::table('dcs_masterlist_registration')->where('request_id', $requestId)->first();
        if (! $ml) {
            return [];
        }

        $originator = self::originatorLabel((int) $ml->id, $ml);
        $keywords = self::keywordsLabel((int) $ml->id, $ml);

        $docReq = DB::table('dcs_document_requests')->where('id', $requestId)->first(['approval_status']);
        $approvalStatus = self::approvalStatusLabel($docReq->approval_status ?? null);
        $approval = Schema::hasTable('dcs_approval_records')
            ? DB::table('dcs_approval_records')->where('request_id', $requestId)->first()
            : null;
        $approvalBodyName = '';
        if ($approval && ! empty($approval->approval_body_id) && Schema::hasTable('dcs_approval_body')) {
            $approvalBodyName = trim((string) (DB::table('dcs_approval_body')->where('id', $approval->approval_body_id)->value('approval_name') ?? ''));
        }

        $drf = Schema::hasTable('dcs_document_request_form')
            ? DB::table('dcs_document_request_form')->where('request_id', $requestId)->first()
            : null;
        $dcn = Schema::hasTable('dcs_document_change_notice')
            ? DB::table('dcs_document_change_notice')->where('request_id', $requestId)->first()
            : null;
        $dist = Schema::hasTable('dcs_document_distribution')
            ? DB::table('dcs_document_distribution')->where('request_id', $requestId)->first()
            : null;

        return [
            'doc_no' => self::norm((string) ($ml->doc_no ?? '')),
            'doc_title' => self::norm((string) ($ml->doc_title ?? '')),
            'revise_no' => self::norm((string) ($ml->revise_no ?? '0')),
            'doc_receipt_date' => self::normDate($ml->doc_receipt_date ?? null),
            'doc_receipt_time' => self::normTime($ml->doc_receipt_time ?? null),
            'doc_registered_date' => self::normDate($ml->doc_registered_date ?? null),
            'doc_registered_time' => self::normTime($ml->doc_registered_time ?? null),
            'effectivity_date' => self::normDate($ml->effectivity_date ?? null),
            'no_pages' => self::norm((string) ($ml->no_pages ?? '')),
            'originator' => self::norm($originator),
            'keywords' => self::norm($keywords),
            'deadline' => self::normDate($ml->deadline ?? null),
            'time_spent' => self::norm((string) ($ml->time_spent ?? '')),
            'scanned_masterlist' => self::norm((string) ($ml->scanned_masterlist ?? '')),
            'source_offices' => self::sourceOfficesLabel((int) $ml->id),
            'related_documents' => self::relatedDocumentsLabel((int) $ml->id),
            'approval_status' => $approvalStatus,
            'approval_body' => self::norm($approvalBodyName),
            'approval_date' => self::normDate($approval->approval_date ?? null),
            'approval_no' => self::norm((string) ($approval->approval_no ?? '')),
            'drf_no' => self::norm((string) ($drf->drf_no ?? '')),
            'drf_date' => self::normDate($drf->drf_date ?? null),
            'drf_receipt_date' => self::normDate($drf->drf_receipt_date ?? null),
            'drf_receipt_time' => self::normTime($drf->drf_receipt_time ?? null),
            'drf_source_offices' => $drf ? self::drfOfficesLabel((int) $drf->id) : '',
            'scanned_drf' => self::norm((string) ($drf->scanned_drf ?? '')),
            'dcn_no' => self::norm((string) ($dcn->dcn_no ?? '')),
            'dcn_date' => self::normDate($dcn->dcn_date ?? null),
            'dcn_receipt_date' => self::normDate($dcn->dcn_receipt_date ?? null),
            'dcn_receipt_time' => self::normTime($dcn->dcn_receipt_time ?? null),
            'dcn_brief_purpose' => self::norm((string) ($dcn->brief_purpose ?? '')),
            'dcn_source_offices' => $dcn ? self::dcnOfficesLabel((int) $dcn->id) : '',
            'scanned_dcn' => self::norm((string) ($dcn->scanned_dcn ?? '')),
            'dcn_revisions' => $dcn ? self::dcnRevisionsLabel((int) $dcn->id) : '',
            'syllabi_details' => self::syllabiDetailsLabel($requestId),
            'retrieval_offices' => self::retrievalOfficesLabel($requestId),
            'retrieval_office_details' => self::retrievalOfficeDetailsLabel($requestId),
            'distribution_date_actual' => self::normDate($dist->doc_distribution_date_actual ?? null),
            'distribution_time_actual' => self::normTime($dist->doc_distribution_time_actual ?? null),
            'distribution_date_file' => self::normDate($dist->doc_distribution_date_file ?? null),
            'distribution_time_file' => self::normTime($dist->doc_distribution_time_file ?? null),
            'distribution_time_spent' => self::norm((string) ($dist->time_spent ?? '')),
            'distribution_remarks' => self::norm((string) ($dist->remarks ?? '')),
            'scanned_distribution' => self::norm((string) ($dist->scanned_distribution ?? '')),
            'distribution_offices' => self::distributionOfficesLabel($requestId),
            'distribution_office_details' => self::distributionOfficeDetailsLabel($requestId),
        ];
    }

    /**
     * Compares before and after snapshots and saves an edit-history entry when any tracked field changed.
     * @param  array<string, string>  $before
     * @param  array<string, string>  $after
     */
    public static function record(int $requestId, array $before, array $after, string $action = 'update'): void
    {
        if (! self::tableReady() || $requestId < 1) {
            return;
        }

        $changes = [];
        foreach (self::FIELD_LABELS as $field => $label) {
            $old = self::norm((string) ($before[$field] ?? ''));
            $new = self::norm((string) ($after[$field] ?? ''));
            if ($old === $new) {
                continue;
            }

            if (in_array($field, self::OFFICE_LIST_FIELDS, true)) {
                $officeChanges = self::officeListChanges($field, $label, $old, $new);
                if ($officeChanges !== []) {
                    array_push($changes, ...$officeChanges);
                }
                continue;
            }

            if (in_array($field, self::OFFICE_DETAIL_FIELDS, true)) {
                $detailChanges = self::officeDetailChanges($field, $label, $old, $new);
                if ($detailChanges !== []) {
                    array_push($changes, ...$detailChanges);
                }
                continue;
            }

            if (in_array($field, ['syllabi_details', 'dcn_revisions'], true)) {
                $itemChanges = self::semicolonItemChanges($field, $label, $old, $new);
                if ($itemChanges !== []) {
                    array_push($changes, ...$itemChanges);
                }
                continue;
            }

            $changes[] = [
                'field' => $field,
                'label' => $label,
                'old' => $old === '' ? '—' : $old,
                'new' => $new === '' ? '—' : $new,
            ];
        }

        if ($changes === []) {
            return;
        }

        $storedAction = in_array($action, ['update', 'register', 'draft'], true) ? $action : 'update';
        self::persist($requestId, $storedAction, $changes);
    }

    /**
     * Build a concise, human-readable summary of field-level changes for Admin Activity Logs.
     *
     * @param  array<string, string>  $before
     * @param  array<string, string>  $after
     */
    public static function summarizeDiff(array $before, array $after, int $maxItems = 4): string
    {
        $items = [];
        foreach (self::FIELD_LABELS as $field => $label) {
            $old = self::norm((string) ($before[$field] ?? ''));
            $new = self::norm((string) ($after[$field] ?? ''));
            if ($old === $new) {
                continue;
            }
            $oldShort = $old === '' ? '—' : mb_strimwidth($old, 0, 42, '…');
            $newShort = $new === '' ? '—' : mb_strimwidth($new, 0, 42, '…');
            $items[] = "{$label}: {$oldShort} → {$newShort}";
        }

        if ($items === []) {
            return '';
        }

        $total = count($items);
        $shown = array_slice($items, 0, max(1, $maxItems));
        $summary = implode(' | ', $shown);
        if ($total > count($shown)) {
            $summary .= ' | +' . ($total - count($shown)) . ' more';
        }

        return $summary;
    }

    /**
     * Saves the first history entry when a document is newly registered or drafted (no previous values).
     * @param  array<string, string>  $after
     */
    public static function recordBaseline(int $requestId, array $after, string $action = 'register'): void
    {
        if (! self::tableReady() || $requestId < 1 || $after === []) {
            return;
        }

        $changes = [];
        foreach (self::FIELD_LABELS as $field => $label) {
            $new = self::norm((string) ($after[$field] ?? ''));
            if ($new === '') {
                continue;
            }
            $changes[] = [
                'field' => $field,
                'label' => $label,
                'old' => '—',
                'new' => $new,
            ];
        }

        if ($changes === []) {
            return;
        }

        self::persist($requestId, $action === 'draft' ? 'draft' : 'register', $changes);
    }

    /**
     * Returns edit-history entries for one registration, for the History / Edit History UI.
     * @return list<array{id:int,request_id:int,action:string,user_name:string,edited_by:string,created_at:string,created_at_raw:string,changes:list<array{field:string,label:string,old:string,new:string}>}>
     */
    public static function listForRequest(int $requestId): array
    {
        return self::listForRequests([$requestId], 100);
    }

    /**
     * Returns edit-history entries for many registrations at once (batch load for list pages).
     * @param  list<int>  $requestIds
     * @return list<array{id:int,request_id:int,action:string,user_name:string,edited_by:string,created_at:string,created_at_raw:string,changes:list<array{field:string,label:string,old:string,new:string}>}>
     */
    public static function listForRequests(array $requestIds, int $limit = 200): array
    {
        if (! self::tableReady()) {
            return [];
        }

        $requestIds = array_values(array_unique(array_filter(array_map('intval', $requestIds))));
        if ($requestIds === []) {
            return [];
        }

        $rows = DB::table('dcs_document_edit_history')
            ->whereIn('request_id', $requestIds)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(max(1, min(500, $limit)))
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $userIds = $rows->pluck('user_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $names = self::userDisplayNames($userIds);

        $childByHistory = [];
        if (Schema::hasTable('dcs_document_edit_history_changes')) {
            $historyIds = $rows->pluck('id')->map(fn ($id) => (int) $id)->all();
            $childRows = DB::table('dcs_document_edit_history_changes')
                ->whereIn('history_id', $historyIds)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get();
            foreach ($childRows as $child) {
                $childByHistory[(int) $child->history_id][] = [
                    'field' => (string) ($child->field ?? ''),
                    'label' => (string) ($child->label ?? ''),
                    'old' => (string) ($child->old_value ?? '—'),
                    'new' => (string) ($child->new_value ?? '—'),
                ];
            }
        }
        $hasJson = Schema::hasColumn('dcs_document_edit_history', 'changes');

        $out = [];
        foreach ($rows as $row) {
            $historyId = (int) $row->id;
            if (isset($childByHistory[$historyId])) {
                $changes = $childByHistory[$historyId];
            } elseif ($hasJson) {
                $changes = json_decode((string) ($row->changes ?? '[]'), true);
                if (! is_array($changes)) {
                    $changes = [];
                }
            } else {
                $changes = [];
            }
            $uid = (int) ($row->user_id ?? 0);
            $created = (string) ($row->created_at ?? '');
            $userName = $names[$uid] ?? 'Unknown user';
            $out[] = [
                'id' => (int) $row->id,
                'request_id' => (int) ($row->request_id ?? 0),
                'action' => (string) ($row->action ?? 'update'),
                'user_name' => $userName,
                'edited_by' => $userName,
                'created_at' => self::formatDisplayDateTime($created),
                'created_at_raw' => $created,
                'changes' => array_values(array_map(static function ($c) {
                    return [
                        'field' => (string) ($c['field'] ?? ''),
                        'label' => (string) ($c['label'] ?? ($c['field'] ?? '')),
                        'old' => (string) ($c['old'] ?? '—'),
                        'new' => (string) ($c['new'] ?? '—'),
                    ];
                }, $changes)),
            ];
        }

        return $out;
    }

    /**
     * Turns office-list diffs into short “office added/removed” change lines instead of rewriting the whole list.
     * @return list<array{field:string,label:string,old:string,new:string}>
     */
    private static function officeListChanges(string $field, string $label, string $old, string $new): array
    {
        $oldNames = self::splitOfficeNames($old);
        $newNames = self::splitOfficeNames($new);
        $oldSet = array_fill_keys(array_map('mb_strtolower', $oldNames), true);
        $newSet = array_fill_keys(array_map('mb_strtolower', $newNames), true);

        $added = [];
        foreach ($newNames as $name) {
            if (! isset($oldSet[mb_strtolower($name)])) {
                $added[] = $name;
            }
        }
        $removed = [];
        foreach ($oldNames as $name) {
            if (! isset($newSet[mb_strtolower($name)])) {
                $removed[] = $name;
            }
        }

        $scope = $label !== '' ? $label : 'Offices';
        $out = [];
        if ($added !== []) {
            $count = count($added);
            $out[] = [
                'field' => $field,
                'label' => $scope,
                'summary' => true,
                'old' => '',
                'new' => $count === 1
                    ? 'Office added: '.$added[0]
                    : $count.' offices added: '.implode(', ', $added),
            ];
        }
        if ($removed !== []) {
            $count = count($removed);
            $out[] = [
                'field' => $field,
                'label' => $scope,
                'summary' => true,
                'old' => '',
                'new' => $count === 1
                    ? 'Office removed: '.$removed[0]
                    : $count.' offices removed: '.implode(', ', $removed),
            ];
        }

        // Fallback: still summarize instead of dumping both full lists.
        if ($out === [] && ($old !== '' || $new !== '')) {
            if ($old === '' && $new !== '') {
                $names = self::splitOfficeNames($new);
                $count = count($names);
                $out[] = [
                    'field' => $field,
                    'label' => $scope,
                    'summary' => true,
                    'old' => '',
                    'new' => $count <= 1
                        ? ('Office added'.(($names[0] ?? '') !== '' ? ': '.$names[0] : ''))
                        : $count.' offices added',
                ];
            } elseif ($new === '' && $old !== '') {
                $names = self::splitOfficeNames($old);
                $count = count($names);
                $out[] = [
                    'field' => $field,
                    'label' => $scope,
                    'summary' => true,
                    'old' => '',
                    'new' => $count <= 1
                        ? ('Office removed'.(($names[0] ?? '') !== '' ? ': '.$names[0] : ''))
                        : $count.' offices removed',
                ];
            } else {
                $out[] = [
                    'field' => $field,
                    'label' => $scope,
                    'summary' => true,
                    'old' => '',
                    'new' => 'Office list updated ('.count(self::splitOfficeNames($old)).' → '.count(self::splitOfficeNames($new)).')',
                ];
            }
        }

        return $out;
    }

    /**
     * Splits a comma-separated office label string into individual office names.
     * @return list<string>
     */
    private static function splitOfficeNames(string $csv): array
    {
        if (trim($csv) === '') {
            return [];
        }

        return array_values(array_filter(array_map(
            static fn ($part) => trim((string) $part),
            preg_split('/\s*,\s*/u', $csv) ?: []
        )));
    }

    /**
     * Writes one edit-history header row and its field-change child rows to the database.
     *
     * DEBUG: registration save fails / wrong rows → step through persist() first.
     * @param  list<array{field: string, label: string, old: string, new: string}>  $changes
     */
    private static function persist(int $requestId, string $action, array $changes): void
    {
        try {
            $row = [
                'request_id' => $requestId,
                'user_id' => Auth::id(),
                'action' => $action,
                'created_at' => now(),
            ];
            if (Schema::hasColumn('dcs_document_edit_history', 'changes')) {
                $row['changes'] = json_encode($changes);
            }
            $historyId = (int) DB::table('dcs_document_edit_history')->insertGetId($row);
            if ($historyId < 1 || ! Schema::hasTable('dcs_document_edit_history_changes')) {
                return;
            }
            foreach (array_values($changes) as $index => $change) {
                $field = mb_substr(trim((string) ($change['field'] ?? '')), 0, 64);
                if ($field === '') {
                    continue;
                }
                DB::table('dcs_document_edit_history_changes')->insert([
                    'history_id' => $historyId,
                    'sort_order' => $index,
                    'field' => $field,
                    'label' => mb_substr(trim((string) ($change['label'] ?? $field)), 0, 255),
                    'old_value' => (string) ($change['old'] ?? '—'),
                    'new_value' => (string) ($change['new'] ?? '—'),
                ]);
            }
        } catch (\Throwable) {
            // Non-fatal — registration must not fail because history logging failed.
        }
    }

    /**
     * Builds the display originator text for a masterlist row (junction names or legacy column).
     */
    private static function originatorLabel(int $masterlistId, object $ml): string
    {
        if ($masterlistId > 0 && Schema::hasTable('dcs_masterlist_originators') && Schema::hasTable('dcs_originators')) {
            $names = DB::table('dcs_masterlist_originators as mo')
                ->join('dcs_originators as og', 'og.id', '=', 'mo.originator_id')
                ->where('mo.masterlist_id', $masterlistId)
                ->orderBy('mo.sort_order')
                ->orderBy('mo.id')
                ->pluck('og.originator_name')
                ->map(fn ($name) => trim((string) $name))
                ->filter()
                ->values()
                ->all();
            if ($names !== []) {
                return implode(', ', $names);
            }
        }
        if (Schema::hasColumn('dcs_masterlist_registration', 'originator_name')) {
            $stored = trim((string) ($ml->originator_name ?? ''));
            if ($stored !== '') {
                return $stored;
            }
        }
        if (! empty($ml->originator_id) && Schema::hasTable('dcs_originators')) {
            return trim((string) (DB::table('dcs_originators')->where('id', $ml->originator_id)->value('originator_name') ?? ''));
        }

        return '';
    }

    /**
     * Builds the display keywords text for a masterlist row.
     */
    private static function keywordsLabel(int $masterlistId, object $ml): string
    {
        if ($masterlistId > 0 && Schema::hasTable('dcs_masterlist_keywords')) {
            $keywords = DB::table('dcs_masterlist_keywords')
                ->where('masterlist_id', $masterlistId)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->pluck('keyword')
                ->map(fn ($keyword) => trim((string) $keyword))
                ->filter()
                ->values()
                ->all();
            if ($keywords !== []) {
                return implode(', ', $keywords);
            }
        }
        if (Schema::hasColumn('dcs_masterlist_registration', 'keywords')) {
            return trim((string) ($ml->keywords ?? ''));
        }

        return '';
    }

    /**
     * Builds the comma-separated source-office label for a masterlist.
     */
    private static function sourceOfficesLabel(int $masterlistId): string
    {
        if ($masterlistId < 1 || ! Schema::hasTable('dcs_masterlist_source_offices')) {
            return '';
        }
        $officeTable = Schema::hasTable('sys_office') ? 'sys_office' : 'office';
        $names = DB::table('dcs_masterlist_source_offices as s')
            ->leftJoin($officeTable.' as o', 'o.id', '=', 's.office_id')
            ->where('s.masterlist_id', $masterlistId)
            ->orderBy('o.office_name')
            ->pluck('o.office_name')
            ->map(fn ($n) => trim((string) $n))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return implode(', ', $names);
    }

    /**
     * Builds the comma-separated distribution-office label for a request.
     */
    private static function distributionOfficesLabel(int $requestId): string
    {
        if ($requestId < 1 || ! Schema::hasTable('dcs_document_distribution') || ! Schema::hasTable('dcs_distribution_offices')) {
            return '';
        }
        $officeTable = Schema::hasTable('sys_office') ? 'sys_office' : 'office';
        $names = DB::table('dcs_distribution_offices as d')
            ->join('dcs_document_distribution as dist', 'dist.id', '=', 'd.distribution_id')
            ->leftJoin($officeTable.' as o', 'o.id', '=', 'd.office_id')
            ->where('dist.request_id', $requestId)
            ->orderBy('o.office_name')
            ->pluck('o.office_name')
            ->map(fn ($n) => trim((string) $n))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return implode(', ', $names);
    }

    /**
     * Emits per-office detail diffs (copies, status, date, time) only for offices
     * present in both snapshots so adding/removing an office is handled solely by
     * the corresponding *_offices list field without duplicate rows.
     *
     * @return list<array{field:string,label:string,old:string,new:string}>
     */
    private static function officeDetailChanges(string $field, string $label, string $old, string $new): array
    {
        $oldMap = self::parseOfficeDetailMap($old);
        $newMap = self::parseOfficeDetailMap($new);

        $changes = [];
        foreach ($newMap as $key => $newEntry) {
            if (! isset($oldMap[$key])) {
                continue;
            }
            $oldEntry = $oldMap[$key];
            if ($oldEntry['display'] === $newEntry['display']) {
                continue;
            }
            $changes[] = [
                'field' => $field,
                'label' => $label,
                'old' => $oldEntry['display'],
                'new' => $newEntry['display'],
            ];
        }

        return $changes;
    }

    /**
     * Parses a semicolon-delimited "Office Name (details)" string into a map keyed by lowercase office name.
     *
     * @return array<string, array{name:string,display:string}>
     */
    private static function parseOfficeDetailMap(string $encoded): array
    {
        if (trim($encoded) === '') {
            return [];
        }
        $out = [];
        foreach (explode('; ', $encoded) as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $parenPos = strpos($part, ' (');
            $name = $parenPos !== false ? trim(substr($part, 0, $parenPos)) : $part;
            if ($name === '') {
                continue;
            }
            $out[mb_strtolower($name)] = [
                'name' => $name,
                'display' => $part,
            ];
        }

        return $out;
    }

    /**
     * Formats approval_status into a readable label.
     */
    private static function approvalStatusLabel(mixed $status): string
    {
        $raw = strtolower(trim((string) ($status ?? '')));

        return match ($raw) {
            'applicable' => 'Applicable',
            'not_applicable' => 'Not Applicable',
            default => '',
        };
    }

    /**
     * Builds the comma-separated related-documents label for a masterlist row.
     */
    private static function relatedDocumentsLabel(int $masterlistId): string
    {
        if ($masterlistId < 1 || ! Schema::hasTable('dcs_masterlist_related_docs')) {
            return '';
        }

        $relatedIds = DB::table('dcs_masterlist_related_docs')
            ->where('masterlist_id', $masterlistId)
            ->pluck('related_doc_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($relatedIds === []) {
            return '';
        }

        $rows = DB::table('dcs_masterlist_registration')
            ->whereIn('id', $relatedIds)
            ->orderBy('doc_no')
            ->orderBy('doc_title')
            ->get(['doc_no', 'doc_title']);

        $labels = [];
        foreach ($rows as $row) {
            $no = trim((string) ($row->doc_no ?? ''));
            $title = trim((string) ($row->doc_title ?? ''));
            if ($no !== '' && $title !== '') {
                $labels[] = $no.' — '.$title;
            } elseif ($no !== '') {
                $labels[] = $no;
            } elseif ($title !== '') {
                $labels[] = $title;
            }
        }

        return implode('; ', $labels);
    }

    /**
     * Builds the comma-separated DRF source-office label.
     */
    private static function drfOfficesLabel(int $drfId): string
    {
        if ($drfId < 1 || ! Schema::hasTable('dcs_drf_offices')) {
            return '';
        }
        $officeTable = Schema::hasTable('sys_office') ? 'sys_office' : 'office';
        $names = DB::table('dcs_drf_offices as d')
            ->leftJoin($officeTable.' as o', 'o.id', '=', 'd.office_id')
            ->where('d.document_request_form_id', $drfId)
            ->orderBy('o.office_name')
            ->pluck('o.office_name')
            ->map(fn ($n) => trim((string) $n))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return implode(', ', $names);
    }

    /**
     * Builds the comma-separated DCN source-office label.
     */
    private static function dcnOfficesLabel(int $dcnId): string
    {
        if ($dcnId < 1 || ! Schema::hasTable('dcs_dcn_offices')) {
            return '';
        }
        $officeTable = Schema::hasTable('sys_office') ? 'sys_office' : 'office';
        $names = DB::table('dcs_dcn_offices as d')
            ->leftJoin($officeTable.' as o', 'o.id', '=', 'd.office_id')
            ->where('d.dcn_id', $dcnId)
            ->orderBy('o.office_name')
            ->pluck('o.office_name')
            ->map(fn ($n) => trim((string) $n))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return implode(', ', $names);
    }

    /**
     * Builds a deterministic summary of DCN document revision rows.
     */
    private static function dcnRevisionsLabel(int $dcnId): string
    {
        if ($dcnId < 1 || ! Schema::hasTable('dcs_doc_revision')) {
            return '';
        }
        $rows = DB::table('dcs_doc_revision')
            ->where('dcn_id', $dcnId)
            ->orderBy('id')
            ->get();

        $parts = [];
        foreach ($rows as $row) {
            $docNo = self::norm((string) ($row->document_no ?? ''));
            $title = self::norm((string) ($row->title ?? ''));
            $rev = self::norm((string) ($row->revision_no ?? ''));
            $eff = self::normDate($row->effectivity_date ?? null);
            $purpose = self::norm((string) ($row->brief_purpose ?? ''));
            $scan = self::norm((string) ($row->scanned_copy ?? ''));

            $head = trim($docNo.($docNo !== '' && $title !== '' ? ' — ' : '').$title);
            $meta = array_filter([
                $rev !== '' ? 'Rev '.$rev : '',
                $eff !== '' ? 'Eff '.$eff : '',
                $purpose !== '' ? $purpose : '',
                $scan !== '' ? basename($scan) : '',
            ]);
            if ($head !== '' || $meta !== []) {
                $parts[] = $head.($meta !== [] ? ' ('.implode(', ', $meta).')' : '');
            }
        }

        return implode('; ', $parts);
    }

    /**
     * Builds a deterministic summary of Syllabi / TOS course rows for a request.
     */
    private static function syllabiDetailsLabel(int $requestId): string
    {
        if ($requestId < 1 || ! Schema::hasTable('dcs_syllabi')) {
            return '';
        }

        $rows = DB::table('dcs_syllabi as s')
            ->leftJoin('dcs_program_courses as pc', 'pc.id', '=', 's.course_id')
            ->where('s.request_id', $requestId)
            ->orderBy('s.id')
            ->get([
                's.id',
                's.is_available',
                's.no_copies',
                's.no_pages',
                's.date_received',
                's.time_received',
                'pc.course_code',
                'pc.course_name',
            ]);

        if ($rows->isEmpty()) {
            return '';
        }

        $syllabiIds = $rows->pluck('id')->map(fn ($id) => (int) $id)->all();
        $drfsBySyllabi = [];
        if (Schema::hasTable('dcs_syllabi_drf')) {
            $drfRows = DB::table('dcs_syllabi_drf as sd')
                ->leftJoin('dcs_faculties as f', 'f.id', '=', 'sd.faculty_id')
                ->whereIn('sd.syllabi_id', $syllabiIds)
                ->orderBy('sd.id')
                ->get(['sd.*', 'f.faculty_name as joined_faculty_name']);
            foreach ($drfRows as $drfRow) {
                $drfsBySyllabi[(int) $drfRow->syllabi_id][] = $drfRow;
            }
        }

        $parts = [];
        foreach ($rows as $row) {
            $course = self::norm(trim((string) ($row->course_code ?? '').' '.(string) ($row->course_name ?? '')));
            if ($course === '') {
                $course = 'Course #'.$row->id;
            }
            $meta = [
                ! empty($row->is_available) ? 'Available' : 'Not available',
                ((int) ($row->no_copies ?? 1)).' '.(((int) ($row->no_copies ?? 1)) === 1 ? 'copy' : 'copies'),
            ];
            if ($row->no_pages !== null && (string) $row->no_pages !== '') {
                $meta[] = ((int) $row->no_pages).'p';
            }
            $dateRec = self::normDate($row->date_received ?? null);
            $timeRec = self::normTime($row->time_received ?? null);
            if ($dateRec !== '' || $timeRec !== '') {
                $meta[] = trim('Rec '.$dateRec.' '.$timeRec);
            }
            $drfSummaries = [];
            foreach ($drfsBySyllabi[(int) $row->id] ?? [] as $d) {
                $fac = self::norm((string) (($d->faculty_name ?? '') !== '' ? $d->faculty_name : ($d->joined_faculty_name ?? '')));
                $drfNo = self::norm((string) ($d->drf_no ?? ''));
                $drfDate = self::normDate($d->drf_date ?? null);
                $drfRec = self::normDate($d->drf_received_date ?? null);
                $drfScan = self::norm((string) ($d->scanned_drf ?? ''));
                $sub = array_filter([
                    $fac,
                    ! empty($d->is_drf_available) ? 'DRF avail' : '',
                    $drfNo !== '' ? 'DRF '.$drfNo : '',
                    $drfDate,
                    $drfRec !== '' ? 'DRF rec '.$drfRec : '',
                    $drfScan !== '' ? basename($drfScan) : '',
                ]);
                if ($sub !== []) {
                    $drfSummaries[] = implode('/', $sub);
                }
            }
            if ($drfSummaries !== []) {
                $meta[] = implode(' | ', $drfSummaries);
            }
            $parts[] = $course.' ('.implode(', ', $meta).')';
        }

        return implode('; ', $parts);
    }

    /**
     * Builds the comma-separated retrieval-office label for a request.
     */
    private static function retrievalOfficesLabel(int $requestId): string
    {
        if ($requestId < 1 || ! Schema::hasTable('dcs_document_retrieval') || ! Schema::hasTable('dcs_retrieval_offices')) {
            return '';
        }
        $officeTable = Schema::hasTable('sys_office') ? 'sys_office' : 'office';
        $names = DB::table('dcs_retrieval_offices as r')
            ->join('dcs_document_retrieval as ret', 'ret.id', '=', 'r.retrieval_id')
            ->leftJoin($officeTable.' as o', 'o.id', '=', 'r.office_id')
            ->where('ret.request_id', $requestId)
            ->orderBy('o.office_name')
            ->pluck('o.office_name')
            ->map(fn ($n) => trim((string) $n))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return implode(', ', $names);
    }

    /**
     * Builds per-office retrieval details (copies, status, date, time) for a request.
     */
    private static function retrievalOfficeDetailsLabel(int $requestId): string
    {
        if ($requestId < 1 || ! Schema::hasTable('dcs_document_retrieval') || ! Schema::hasTable('dcs_retrieval_offices')) {
            return '';
        }
        $officeTable = Schema::hasTable('sys_office') ? 'sys_office' : 'office';
        $hasStatus = Schema::hasColumn('dcs_retrieval_offices', 'retrieval_status');
        $hasDate = Schema::hasColumn('dcs_retrieval_offices', 'retrieval_date');
        $hasTime = Schema::hasColumn('dcs_retrieval_offices', 'retrieval_time');

        $select = ['o.office_name', 'r.copies'];
        if ($hasStatus) {
            $select[] = 'r.retrieval_status';
        }
        if ($hasDate) {
            $select[] = 'r.retrieval_date';
        }
        if ($hasTime) {
            $select[] = 'r.retrieval_time';
        }

        $rows = DB::table('dcs_retrieval_offices as r')
            ->join('dcs_document_retrieval as ret', 'ret.id', '=', 'r.retrieval_id')
            ->leftJoin($officeTable.' as o', 'o.id', '=', 'r.office_id')
            ->where('ret.request_id', $requestId)
            ->orderBy('o.office_name')
            ->get($select);

        $parts = [];
        foreach ($rows as $row) {
            $name = self::norm((string) ($row->office_name ?? ''));
            if ($name === '') {
                continue;
            }
            $copies = (int) ($row->copies ?? 1);
            $meta = [$copies.' '.($copies === 1 ? 'copy' : 'copies')];
            if ($hasStatus) {
                $st = self::norm((string) ($row->retrieval_status ?? ''));
                if ($st !== '') {
                    $meta[] = ucfirst($st);
                }
            }
            if ($hasDate) {
                $dt = self::normDate($row->retrieval_date ?? null);
                if ($dt !== '') {
                    $meta[] = $dt;
                }
            }
            if ($hasTime) {
                $tm = self::normTime($row->retrieval_time ?? null);
                if ($tm !== '') {
                    $meta[] = $tm;
                }
            }
            $parts[] = $name.' ('.implode(', ', $meta).')';
        }

        return implode('; ', $parts);
    }

    /**
     * Builds per-office distribution details (copies, distribution date) for a request.
     */
    private static function distributionOfficeDetailsLabel(int $requestId): string
    {
        if ($requestId < 1 || ! Schema::hasTable('dcs_document_distribution') || ! Schema::hasTable('dcs_distribution_offices')) {
            return '';
        }
        $officeTable = Schema::hasTable('sys_office') ? 'sys_office' : 'office';
        $hasDistDate = Schema::hasColumn('dcs_distribution_offices', 'distribution_date');

        $select = ['o.office_name', 'd.copies'];
        if ($hasDistDate) {
            $select[] = 'd.distribution_date';
        }

        $rows = DB::table('dcs_distribution_offices as d')
            ->join('dcs_document_distribution as dist', 'dist.id', '=', 'd.distribution_id')
            ->leftJoin($officeTable.' as o', 'o.id', '=', 'd.office_id')
            ->where('dist.request_id', $requestId)
            ->orderBy('o.office_name')
            ->get($select);

        $parts = [];
        foreach ($rows as $row) {
            $name = self::norm((string) ($row->office_name ?? ''));
            if ($name === '') {
                continue;
            }
            $copies = (int) ($row->copies ?? 1);
            $meta = [$copies.' '.($copies === 1 ? 'copy' : 'copies')];
            if ($hasDistDate) {
                $dt = self::normDate($row->distribution_date ?? null);
                if ($dt !== '') {
                    $meta[] = $dt;
                }
            }
            $parts[] = $name.' ('.implode(', ', $meta).')';
        }

        return implode('; ', $parts);
    }

    /**
     * Maps account ids to display names for history “edited by” labels.
     * @param  list<int>  $userIds
     * @return array<int, string>
     */
    private static function userDisplayNames(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $detailsTable = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
        $accountTable = Schema::hasTable('sys_accounts') ? 'sys_accounts' : 'accounts';
        $out = [];

        if (Schema::hasTable($detailsTable)) {
            $rows = DB::table($detailsTable)->whereIn('account_id', $userIds)->get(['account_id', 'first_name', 'last_name']);
            foreach ($rows as $row) {
                $name = trim(trim((string) ($row->first_name ?? '')).' '.trim((string) ($row->last_name ?? '')));
                if ($name !== '') {
                    $out[(int) $row->account_id] = $name;
                }
            }
        }

        $missing = array_values(array_filter($userIds, fn ($id) => ! isset($out[$id])));
        if ($missing !== [] && Schema::hasTable($accountTable)) {
            $users = DB::table($accountTable)->whereIn('id', $missing)->get(['id', 'username']);
            foreach ($users as $u) {
                $out[(int) $u->id] = trim((string) ($u->username ?? '')) ?: ('User #'.$u->id);
            }
        }

        return $out;
    }

    /**
     * Normalizes a string value for fair before/after comparison (trim / empty handling).
     */
    private static function norm(string $value): string
    {
        return trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
    }

    /**
     * Normalizes a date value to a comparable Y-m-d string for history diffs.
     */
    private static function normDate(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            return self::norm((string) $value);
        }
    }

    /**
     * Normalizes a time value to a comparable string for history diffs.
     */
    private static function normTime(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }
        $raw = trim((string) $value);
        if ($raw === '') {
            return '';
        }
        try {
            return Carbon::parse($raw)->format('H:i');
        } catch (\Throwable) {
            return self::norm($raw);
        }
    }

    /**
     * Formats a stored timestamp for the edit-history UI.
     */
    private static function formatDisplayDateTime(string $value): string
    {
        if ($value === '') {
            return '—';
        }
        try {
            return Carbon::parse($value)->format('M j, Y g:i A');
        } catch (\Throwable) {
            return $value;
        }
    }

    /**
     * Diffs semicolon-separated item lists (e.g. Syllabi / TOS Courses or DCN Document Revisions)
     * so only added, removed, or modified items are emitted instead of dumping the full paragraph.
     *
     * @return list<array{field: string, label: string, old: string, new: string}>
     */
    public static function semicolonItemChanges(string $field, string $label, string $old, string $new): array
    {
        $parse = static function (string $raw): array {
            $raw = trim($raw);
            if ($raw === '' || $raw === '—') {
                return [];
            }
            $parts = array_values(array_filter(array_map('trim', explode('; ', $raw)), fn ($p) => $p !== ''));
            $map = [];
            $seenCounts = [];
            foreach ($parts as $part) {
                $parenPos = strpos($part, ' (');
                if ($parenPos !== false && str_ends_with($part, ')')) {
                    $baseKey = trim(substr($part, 0, $parenPos));
                    $detail = trim(substr($part, $parenPos + 2, -1));
                } else {
                    $baseKey = $part;
                    $detail = $part;
                }
                $seenCounts[$baseKey] = ($seenCounts[$baseKey] ?? 0) + 1;
                $uniqueKey = $seenCounts[$baseKey] > 1 ? ($baseKey . ' #' . $seenCounts[$baseKey]) : $baseKey;
                $map[$uniqueKey] = $detail !== '' ? $detail : $part;
            }

            return $map;
        };

        $oldMap = $parse($old);
        $newMap = $parse($new);
        $allKeys = array_values(array_unique(array_merge(array_keys($oldMap), array_keys($newMap))));
        $prefix = $field === 'syllabi_details' ? 'Course' : ($field === 'dcn_revisions' ? 'DCN Revision' : $label);

        $out = [];
        foreach ($allKeys as $key) {
            $oVal = $oldMap[$key] ?? null;
            $nVal = $newMap[$key] ?? null;
            if ($oVal === $nVal) {
                continue;
            }
            if ($oVal === null) {
                $out[] = [
                    'field' => $field,
                    'label' => "{$prefix} Added: {$key}",
                    'old' => '—',
                    'new' => (string) $nVal,
                ];
            } elseif ($nVal === null) {
                $out[] = [
                    'field' => $field,
                    'label' => "{$prefix} Removed: {$key}",
                    'old' => (string) $oVal,
                    'new' => '—',
                ];
            } else {
                $out[] = [
                    'field' => $field,
                    'label' => "{$prefix}: {$key}",
                    'old' => (string) $oVal,
                    'new' => (string) $nVal,
                ];
            }
        }

        return $out;
    }
}
