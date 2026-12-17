{{--
  ADMIN PAGE: DCS Audit & Edit History Explorer
  FILE: resources/views/pages/admin/dcs/audit-history.blade.php
--}}
<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

new #[Layout('layouts.admin')] #[Title('Admin Console - DCS Audit & Edit History')] class extends Component {
    public string $search = '';
    public string $dateFrom = '';
    public string $dateTo = '';
    public ?int $expandedId = null;

    public function mount(): void
    {
        $this->assertAdmin();
    }

    private function assertAdmin(): void
    {
        $perms = auth()->user()?->permissions;
        if (! $perms || (! $perms->is_sadm && ! ($perms->can_access_dcs_admin ?? false))) {
            abort(403, 'You do not have clearance to view DCS Audit & Edit History.');
        }
    }

    public function toggleExpand(int $id): void
    {
        $this->expandedId = $this->expandedId === $id ? null : $id;
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->expandedId = null;
    }

    public function exportCsv(): StreamedResponse
    {
        $this->assertAdmin();
        $data = $this->loadDataset(500);
        $rows = $data['entries'];
        $changesByHistory = $data['changesByHistory'];
        $userNames = $data['userNames'];

        return response()->streamDownload(function () use ($rows, $changesByHistory, $userNames) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['History ID', 'Edited At', 'Editor', 'Document No', 'Document Title', 'Field Changed', 'Old Value', 'New Value']);
            foreach ($rows as $row) {
                $editor = $userNames[(int) ($row->user_id ?? 0)] ?? 'System';
                $changes = $changesByHistory[(int) $row->id] ?? [];
                if (empty($changes)) {
                    fputcsv($out, [
                        $row->id,
                        $row->created_at ?? '',
                        $editor,
                        $row->doc_no ?? '',
                        $row->doc_title ?? '',
                        '',
                        '',
                        '',
                    ]);
                } else {
                    foreach ($changes as $ch) {
                        fputcsv($out, [
                            $row->id,
                            $row->created_at ?? '',
                            $editor,
                            $row->doc_no ?? '',
                            $row->doc_title ?? '',
                            $ch['label'] ?: $ch['field'],
                            $ch['old'],
                            $ch['new'],
                        ]);
                    }
                }
            }
            fclose($out);
        }, 'dcs-audit-edit-history-' . now('Asia/Manila')->format('Y-m-d_His') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function resolveUserDisplayNames(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $detailsTable = Schema::hasTable('sys_account_details') ? 'sys_account_details' : 'account_details';
        $accountTable = Schema::hasTable('sys_accounts') ? 'sys_accounts' : 'accounts';
        $out = [];

        if (Schema::hasTable($detailsTable) && Schema::hasColumn($detailsTable, 'account_id')) {
            $rows = DB::table($detailsTable)->whereIn('account_id', $userIds)->get(['account_id', 'first_name', 'last_name']);
            foreach ($rows as $row) {
                $name = trim(trim((string) ($row->first_name ?? '')) . ' ' . trim((string) ($row->last_name ?? '')));
                if ($name !== '') {
                    $out[(int) $row->account_id] = $name;
                }
            }
        }

        $missing = array_values(array_filter($userIds, fn ($id) => ! isset($out[$id])));
        if ($missing !== [] && Schema::hasTable($accountTable)) {
            $users = DB::table($accountTable)->whereIn('id', $missing)->get(['id', 'username']);
            foreach ($users as $u) {
                $out[(int) $u->id] = trim((string) ($u->username ?? '')) ?: ('User #' . $u->id);
            }
        }

        return $out;
    }

    private function loadDataset(int $limit = 60): array
    {
        if (! Schema::hasTable('dcs_document_edit_history')) {
            return [
                'entries' => collect(),
                'changesByHistory' => [],
                'userNames' => [],
                'totalChangesCount' => 0,
                'uniqueDocsCount' => 0,
            ];
        }

        $q = DB::table('dcs_document_edit_history as h');
        $select = ['h.*'];

        $hasMl = Schema::hasTable('dcs_masterlist_registration');
        $hasDocNo = $hasMl && Schema::hasColumn('dcs_masterlist_registration', 'doc_no');
        $hasDocTitle = $hasMl && Schema::hasColumn('dcs_masterlist_registration', 'doc_title');

        if ($hasMl) {
            $q->leftJoin('dcs_masterlist_registration as ml', 'ml.request_id', '=', 'h.request_id');
            if ($hasDocNo) {
                $select[] = 'ml.doc_no';
            }
            if ($hasDocTitle) {
                $select[] = 'ml.doc_title';
            }
        }

        $q->select($select)->orderByDesc('h.id');

        if (Schema::hasColumn('dcs_document_edit_history', 'action')) {
            $q->where('h.action', 'update');
        }

        $term = trim($this->search);
        if ($term !== '' && ($hasDocNo || $hasDocTitle)) {
            $like = '%' . mb_strtolower($term) . '%';
            $q->where(function ($w) use ($like, $hasDocNo, $hasDocTitle) {
                if ($hasDocNo) {
                    $w->orWhereRaw("LOWER(COALESCE(ml.doc_no, '')) LIKE ?", [$like]);
                }
                if ($hasDocTitle) {
                    $w->orWhereRaw("LOWER(COALESCE(ml.doc_title, '')) LIKE ?", [$like]);
                }
            });
        }

        if ($this->dateFrom !== '' && Schema::hasColumn('dcs_document_edit_history', 'created_at')) {
            $q->whereDate('h.created_at', '>=', $this->dateFrom);
        }
        if ($this->dateTo !== '' && Schema::hasColumn('dcs_document_edit_history', 'created_at')) {
            $q->whereDate('h.created_at', '<=', $this->dateTo);
        }

        $entries = $q->limit($limit)->get();

        $userIds = $entries->pluck('user_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        $userNames = $this->resolveUserDisplayNames($userIds);

        // Load field-level diffs from child table (history_id) or legacy JSON column
        $changesByHistory = [];
        $historyIds = $entries->pluck('id')->map(fn ($id) => (int) $id)->all();
        if (! empty($historyIds) && Schema::hasTable('dcs_document_edit_history_changes')) {
            $fkCol = Schema::hasColumn('dcs_document_edit_history_changes', 'history_id') ? 'history_id' : null;
            if ($fkCol) {
                $cQuery = DB::table('dcs_document_edit_history_changes')->whereIn($fkCol, $historyIds);
                if (Schema::hasColumn('dcs_document_edit_history_changes', 'sort_order')) {
                    $cQuery->orderBy('sort_order');
                }
                foreach ($cQuery->orderBy('id')->get() as $ch) {
                    $changesByHistory[(int) $ch->{$fkCol}][] = [
                        'field' => (string) ($ch->field ?? ''),
                        'label' => (string) ($ch->label ?? $ch->field ?? 'Field'),
                        'old' => (string) ($ch->old_value ?? ''),
                        'new' => (string) ($ch->new_value ?? ''),
                    ];
                }
            }
        }

        $hasJson = Schema::hasColumn('dcs_document_edit_history', 'changes');
        if ($hasJson) {
            foreach ($entries as $entry) {
                $hid = (int) $entry->id;
                if (! isset($changesByHistory[$hid]) && ! empty($entry->changes)) {
                    $decoded = json_decode((string) $entry->changes, true);
                    if (is_array($decoded)) {
                        foreach ($decoded as $item) {
                            $changesByHistory[$hid][] = [
                                'field' => (string) ($item['field'] ?? ''),
                                'label' => (string) ($item['label'] ?? $item['field'] ?? 'Field'),
                                'old' => (string) ($item['old'] ?? $item['old_value'] ?? ''),
                                'new' => (string) ($item['new'] ?? $item['new_value'] ?? ''),
                            ];
                        }
                    }
                }
            }
        }

        // Expand legacy semicolon-joined Syllabi / DCN blobs into compact per-item diffs
        foreach ($changesByHistory as $hid => $list) {
            $compact = [];
            foreach ($list as $item) {
                $f = (string) ($item['field'] ?? '');
                if (in_array($f, ['syllabi_details', 'dcn_revisions'], true)
                    && (str_contains((string) $item['old'], '; ') || str_contains((string) $item['new'], '; '))
                ) {
                    $expanded = \App\Helpers\RegisterEditHistoryHelper::semicolonItemChanges(
                        $f,
                        (string) ($item['label'] ?? $f),
                        (string) ($item['old'] === '—' ? '' : $item['old']),
                        (string) ($item['new'] === '—' ? '' : $item['new'])
                    );
                    if ($expanded !== []) {
                        array_push($compact, ...$expanded);
                        continue;
                    }
                }
                $compact[] = $item;
            }
            $changesByHistory[$hid] = $compact;
        }

        $totalChangesCount = 0;
        foreach ($changesByHistory as $list) {
            $totalChangesCount += count($list);
        }
        $uniqueDocsCount = $entries->pluck('request_id')->filter()->unique()->count();

        return [
            'entries' => $entries,
            'changesByHistory' => $changesByHistory,
            'userNames' => $userNames,
            'totalChangesCount' => $totalChangesCount,
            'uniqueDocsCount' => $uniqueDocsCount,
        ];
    }

    public function with(): array
    {
        return $this->loadDataset(60);
    }
}; ?>

<div class="dcs-audit-page">
    <style>
        .dcs-audit-page {
            padding: 24px 28px 36px;
            max-width: 1280px;
            margin: 0 auto;
            font-family: Inter, system-ui, -apple-system, sans-serif;
        }
        .dcs-audit-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
            margin-bottom: 20px;
        }
        .dcs-audit-title {
            margin: 0;
            font-size: 1.4rem;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: -0.02em;
        }
        .dcs-audit-sub {
            margin: 4px 0 0;
            font-size: 0.86rem;
            color: #64748b;
        }
        .dcs-audit-export {
            height: 38px;
            padding: 0 16px;
            border-radius: 9px;
            border: 1px solid #0d2a7a;
            background: #0d2a7a;
            color: #ffffff;
            font-size: 0.82rem;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 7px;
            box-shadow: 0 2px 6px rgba(13, 42, 122, 0.2);
            transition: background-color 0.15s ease;
        }
        .dcs-audit-export:hover {
            background: #0a2263;
        }
        .dcs-audit-kpis {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 14px;
            margin-bottom: 18px;
        }
        @media (max-width: 720px) {
            .dcs-audit-kpis { grid-template-columns: 1fr; }
        }
        .dcs-audit-kpi {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 14px 18px;
            display: flex;
            align-items: center;
            gap: 14px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
        }
        .dcs-audit-kpi-icon {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            background: #eff6ff;
            border: 1px solid #dbeafe;
            color: #0d2a7a;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.92rem;
            flex-shrink: 0;
        }
        .dcs-audit-kpi-val {
            font-size: 1.4rem;
            font-weight: 800;
            color: #0f172a;
            line-height: 1.1;
            font-variant-numeric: tabular-nums;
        }
        .dcs-audit-kpi-lbl {
            font-size: 0.76rem;
            font-weight: 600;
            color: #64748b;
            margin-top: 2px;
        }
        .dcs-audit-toolbar {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 12px 16px;
            margin-bottom: 16px;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            align-items: center;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
        }
        .dcs-audit-search-wrap {
            position: relative;
            flex: 1 1 280px;
        }
        .dcs-audit-search-wrap i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 0.82rem;
            pointer-events: none;
        }
        .dcs-audit-input {
            width: 100%;
            height: 38px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 0 12px 0 34px;
            font-size: 0.84rem;
            color: #0f172a;
            background: #ffffff;
            outline: none;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .dcs-audit-input:focus,
        .dcs-audit-date:focus {
            border-color: #0d2a7a;
            box-shadow: 0 0 0 3px rgba(13, 42, 122, 0.1);
        }
        .dcs-audit-date {
            height: 38px;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 0 10px;
            font-size: 0.82rem;
            color: #334155;
            background: #ffffff;
            outline: none;
        }
        .dcs-audit-clear {
            height: 38px;
            padding: 0 12px;
            border-radius: 8px;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            color: #475569;
            font-size: 0.78rem;
            font-weight: 700;
            cursor: pointer;
        }
        .dcs-audit-clear:hover {
            background: #f1f5f9;
            color: #0f172a;
        }
        .dcs-audit-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
        }
        .dcs-audit-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 0.84rem;
        }
        .dcs-audit-table thead th {
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            padding: 12px 16px;
            text-align: left;
            color: #64748b;
            font-size: 0.71rem;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        .dcs-audit-row {
            border-bottom: 1px solid #f1f5f9;
            transition: background-color 0.12s ease;
        }
        .dcs-audit-row:hover {
            background: #f8fafc;
        }
        .dcs-audit-row.is-open {
            background: #f8fafc;
        }
        .dcs-audit-row td {
            padding: 13px 16px;
            vertical-align: middle;
        }
        .dcs-audit-code {
            display: inline-block;
            font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
            font-size: 0.77rem;
            font-weight: 700;
            color: #0d2a7a;
            background: #eff6ff;
            border: 1px solid #dbeafe;
            padding: 2px 8px;
            border-radius: 6px;
            margin-bottom: 3px;
        }
        .dcs-audit-doc-title {
            font-size: 0.8rem;
            color: #475569;
            line-height: 1.35;
        }
        .dcs-audit-editor {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            font-weight: 600;
            color: #1e293b;
        }
        .dcs-audit-avatar {
            width: 26px;
            height: 26px;
            border-radius: 999px;
            background: #e2e8f0;
            color: #334155;
            font-size: 0.7rem;
            font-weight: 800;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }
        .dcs-audit-count-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 0.74rem;
            font-weight: 700;
            padding: 3px 10px;
            border-radius: 999px;
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #dbeafe;
        }
        .dcs-audit-inspect-btn {
            height: 32px;
            padding: 0 12px;
            border-radius: 8px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #1e293b;
            font-size: 0.76rem;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: background-color 0.12s ease, border-color 0.12s ease;
        }
        .dcs-audit-inspect-btn:hover {
            background: #f1f5f9;
            border-color: #94a3b8;
        }
        .dcs-audit-inspect-btn.is-active {
            background: #0d2a7a;
            border-color: #0d2a7a;
            color: #ffffff;
        }
        .dcs-audit-diff-row {
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
        }
        .dcs-audit-diff-table {
            width: 100%;
            border-collapse: collapse;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            overflow: hidden;
            font-size: 0.8rem;
        }
        .dcs-audit-diff-table th {
            background: #f1f5f9;
            padding: 8px 12px;
            text-align: left;
            font-size: 0.7rem;
            font-weight: 800;
            text-transform: uppercase;
            color: #475569;
            letter-spacing: 0.04em;
        }
        .dcs-audit-diff-table td {
            padding: 9px 12px;
            border-top: 1px solid #f1f5f9;
            vertical-align: top;
        }
        .dcs-diff-old {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 6px;
            background: #fef2f2;
            color: #b91c1c;
            text-decoration: line-through;
            word-break: break-word;
        }
        .dcs-diff-new {
            display: inline-block;
            padding: 2px 8px;
            border-radius: 6px;
            background: #ecfdf5;
            color: #047857;
            font-weight: 600;
            word-break: break-word;
        }
        [data-theme="dark"] .dcs-audit-title,
        [data-theme="dark"] .dcs-audit-kpi-val,
        [data-theme="dark"] .dcs-audit-editor { color: #f8fafc; }
        [data-theme="dark"] .dcs-audit-sub,
        [data-theme="dark"] .dcs-audit-kpi-lbl,
        [data-theme="dark"] .dcs-audit-doc-title { color: #94a3b8; }
        [data-theme="dark"] .dcs-audit-kpi,
        [data-theme="dark"] .dcs-audit-toolbar,
        [data-theme="dark"] .dcs-audit-card,
        [data-theme="dark"] .dcs-audit-diff-table {
            background: #0f172a;
            border-color: #1e293b;
        }
        [data-theme="dark"] .dcs-audit-table thead th,
        [data-theme="dark"] .dcs-audit-row:hover,
        [data-theme="dark"] .dcs-audit-row.is-open,
        [data-theme="dark"] .dcs-audit-diff-row {
            background: #111827;
            border-color: #1e293b;
        }
        [data-theme="dark"] .dcs-audit-input,
        [data-theme="dark"] .dcs-audit-date,
        [data-theme="dark"] .dcs-audit-inspect-btn:not(.is-active) {
            background: #1e293b;
            border-color: #334155;
            color: #e2e8f0;
        }
    </style>

    <div class="dcs-audit-head">
        <div>
            <h1 class="dcs-audit-title">DCS Audit &amp; Edit History Explorer</h1>
            <p class="dcs-audit-sub">Searchable field-level audit trail across all registered DCS documents, exportable for ISO 9001 audits.</p>
        </div>
        <button type="button" wire:click="exportCsv" class="dcs-audit-export">
            <i class="fa-solid fa-file-csv"></i>
            <span>Export CSV</span>
        </button>
    </div>

    <div class="dcs-audit-kpis">
        <div class="dcs-audit-kpi">
            <span class="dcs-audit-kpi-icon"><i class="fa-solid fa-clock-rotate-left"></i></span>
            <div>
                <div class="dcs-audit-kpi-val">{{ number_format($entries->count()) }}</div>
                <div class="dcs-audit-kpi-lbl">Logged Edit Events (Shown)</div>
            </div>
        </div>
        <div class="dcs-audit-kpi">
            <span class="dcs-audit-kpi-icon"><i class="fa-solid fa-pen-to-square"></i></span>
            <div>
                <div class="dcs-audit-kpi-val">{{ number_format($totalChangesCount) }}</div>
                <div class="dcs-audit-kpi-lbl">Tracked Field Changes</div>
            </div>
        </div>
        <div class="dcs-audit-kpi">
            <span class="dcs-audit-kpi-icon"><i class="fa-solid fa-file-lines"></i></span>
            <div>
                <div class="dcs-audit-kpi-val">{{ number_format($uniqueDocsCount) }}</div>
                <div class="dcs-audit-kpi-lbl">Documents Modified</div>
            </div>
        </div>
    </div>

    <div class="dcs-audit-toolbar">
        <div class="dcs-audit-search-wrap">
            <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
            <input type="text" wire:model.live.debounce.250ms="search" placeholder="Search by document no. or title..." class="dcs-audit-input">
        </div>
        <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
            <input type="date" wire:model.live="dateFrom" class="dcs-audit-date" title="From date">
            <span style="font-size:0.78rem; font-weight:600; color:#94a3b8;">to</span>
            <input type="date" wire:model.live="dateTo" class="dcs-audit-date" title="To date">
            @if($search !== '' || $dateFrom !== '' || $dateTo !== '')
                <button type="button" wire:click="clearFilters" class="dcs-audit-clear">
                    <i class="fa-solid fa-xmark" style="margin-right:4px;"></i>Clear
                </button>
            @endif
        </div>
    </div>

    <div class="dcs-audit-card">
        <table class="dcs-audit-table">
            <thead>
                <tr>
                    <th style="width:180px;">Date &amp; Time</th>
                    <th>Document</th>
                    <th style="width:200px;">Edited By</th>
                    <th style="width:130px;">Changes</th>
                    <th style="width:120px; text-align:right;">Details</th>
                </tr>
            </thead>
            <tbody>
                @forelse($entries as $entry)
                    @php
                        $changes = $changesByHistory[(int) $entry->id] ?? [];
                        $changeCount = count($changes);
                        $isOpen = $expandedId === (int) $entry->id;
                        $editor = $userNames[(int) ($entry->user_id ?? 0)] ?? 'System';
                        $initials = collect(explode(' ', trim($editor)))->filter()->take(2)->map(fn ($p) => strtoupper(mb_substr($p, 0, 1)))->implode('') ?: 'SY';
                    @endphp
                    <tr class="dcs-audit-row {{ $isOpen ? 'is-open' : '' }}">
                        <td style="white-space:nowrap;">
                            @if(! empty($entry->created_at))
                                @php $dt = \Carbon\Carbon::parse($entry->created_at)->timezone('Asia/Manila'); @endphp
                                <div style="font-weight:700; color:#0f172a; font-size:0.82rem;">{{ $dt->format('M d, Y') }}</div>
                                <div style="font-size:0.74rem; color:#64748b;">{{ $dt->format('g:i A') }}</div>
                            @else
                                <span style="color:#94a3b8;">—</span>
                            @endif
                        </td>
                        <td>
                            <div>
                                <span class="dcs-audit-code">{{ ! empty($entry->doc_no) ? $entry->doc_no : ('Request #' . ($entry->request_id ?? '?')) }}</span>
                            </div>
                            @if(! empty($entry->doc_title))
                                <div class="dcs-audit-doc-title">{{ \Illuminate\Support\Str::limit($entry->doc_title, 78) }}</div>
                            @endif
                        </td>
                        <td>
                            <span class="dcs-audit-editor">
                                <span class="dcs-audit-avatar">{{ $initials }}</span>
                                <span>{{ $editor }}</span>
                            </span>
                        </td>
                        <td>
                            <span class="dcs-audit-count-pill">
                                <i class="fa-solid fa-pen" style="font-size:0.65rem;"></i>
                                {{ $changeCount }} {{ $changeCount === 1 ? 'field' : 'fields' }}
                            </span>
                        </td>
                        <td style="text-align:right;">
                            <button type="button" wire:click="toggleExpand({{ $entry->id }})" class="dcs-audit-inspect-btn {{ $isOpen ? 'is-active' : '' }}">
                                <span>{{ $isOpen ? 'Hide' : 'Inspect' }}</span>
                                <i class="fa-solid {{ $isOpen ? 'fa-chevron-up' : 'fa-chevron-down' }}" style="font-size:0.68rem;"></i>
                            </button>
                        </td>
                    </tr>
                    @if($isOpen)
                        <tr class="dcs-audit-diff-row">
                            <td colspan="5" style="padding:14px 20px 18px;">
                                @if(! empty($changes))
                                    <table class="dcs-audit-diff-table">
                                        <thead>
                                            <tr>
                                                <th style="width:24%;">Field</th>
                                                <th style="width:38%;">Previous Value</th>
                                                <th style="width:38%;">Updated Value</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($changes as $ch)
                                                <tr>
                                                    <td style="font-weight:700; color:#0f172a;">{{ $ch['label'] }}</td>
                                                    <td>
                                                        <span class="dcs-diff-old">{{ $ch['old'] !== '' ? $ch['old'] : '(empty)' }}</span>
                                                    </td>
                                                    <td>
                                                        <span class="dcs-diff-new">{{ $ch['new'] !== '' ? $ch['new'] : '(empty)' }}</span>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                @else
                                    <div style="font-size:0.82rem; color:#64748b; padding:6px 0;">No field-level diff recorded for this entry.</div>
                                @endif
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr>
                        <td colspan="5" style="padding:40px 20px; text-align:center; color:#64748b;">
                            <i class="fa-solid fa-clock-rotate-left" style="font-size:1.5rem; color:#cbd5e1; margin-bottom:8px; display:block;"></i>
                            No DCS edit history entries found matching your filters.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
