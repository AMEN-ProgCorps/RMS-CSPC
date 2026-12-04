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

    private function loadDataset(int $limit = 60): array
    {
        if (! Schema::hasTable('dcs_document_edit_history')) {
            return ['entries' => collect(), 'changesByHistory' => [], 'userNames' => []];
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

        // Resolve editor display names safely
        $userNames = [];
        $userIds = $entries->pluck('user_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();
        if (! empty($userIds)) {
            $uTable = Schema::hasTable('sys_users') ? 'sys_users' : (Schema::hasTable('users') ? 'users' : null);
            if ($uTable) {
                $uCols = ['id'];
                foreach (['first_name', 'last_name', 'name', 'username', 'email'] as $c) {
                    if (Schema::hasColumn($uTable, $c)) {
                        $uCols[] = $c;
                    }
                }
                foreach (DB::table($uTable)->whereIn('id', $userIds)->get($uCols) as $u) {
                    $full = trim(((string) ($u->first_name ?? '')) . ' ' . ((string) ($u->last_name ?? '')));
                    $userNames[(int) $u->id] = $full !== '' ? $full : ((string) ($u->name ?? $u->username ?? $u->email ?? ('User #' . $u->id)));
                }
            }
        }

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

        return [
            'entries' => $entries,
            'changesByHistory' => $changesByHistory,
            'userNames' => $userNames,
        ];
    }

    public function with(): array
    {
        return $this->loadDataset(60);
    }
}; ?>

<div style="padding: 24px; max-width: 1260px; margin: 0 auto; font-family: Inter, system-ui, sans-serif;">
    <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; margin-bottom:20px;">
        <div>
            <h1 style="margin:0; font-size:1.35rem; font-weight:800; color:#0f172a;">DCS Audit &amp; Edit History Explorer</h1>
            <p style="margin:4px 0 0; font-size:0.86rem; color:#64748b;">Searchable field-level audit trail across all registered DCS documents, exportable for ISO 9001 audits.</p>
        </div>
        <button type="button" wire:click="exportCsv" style="height:38px; padding:0 16px; border-radius:8px; border:none; background:#0d2a7a; color:#fff; font-size:0.82rem; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:6px;">
            <i class="fa-solid fa-file-csv"></i> Export CSV
        </button>
    </div>

    <div style="background:#fff; border:1px solid #e2e8f0; border-radius:12px; padding:14px 16px; margin-bottom:16px; display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
        <input type="text" wire:model.live.debounce.250ms="search" placeholder="Search document no. or title..." style="flex:1 1 260px; height:36px; border:1px solid #cbd5e1; border-radius:8px; padding:0 12px; font-size:0.84rem;">
        <input type="date" wire:model.live="dateFrom" style="height:36px; border:1px solid #cbd5e1; border-radius:8px; padding:0 10px; font-size:0.82rem;">
        <span style="font-size:0.8rem; color:#64748b;">to</span>
        <input type="date" wire:model.live="dateTo" style="height:36px; border:1px solid #cbd5e1; border-radius:8px; padding:0 10px; font-size:0.82rem;">
    </div>

    <div style="background:#fff; border:1px solid #e2e8f0; border-radius:12px; overflow:hidden;">
        <table style="width:100%; border-collapse:collapse; font-size:0.84rem;">
            <thead>
                <tr style="background:#f8fafc; border-bottom:1px solid #e2e8f0; text-align:left; color:#475569; font-size:0.74rem; text-transform:uppercase;">
                    <th style="padding:11px 14px;">Date &amp; Time</th>
                    <th style="padding:11px 14px;">Document</th>
                    <th style="padding:11px 14px;">Edited By</th>
                    <th style="padding:11px 14px;">Changes</th>
                    <th style="padding:11px 14px; text-align:right;">Details</th>
                </tr>
            </thead>
            <tbody>
                @forelse($entries as $entry)
                    @php
                        $changes = $changesByHistory[(int) $entry->id] ?? [];
                        $isOpen = $expandedId === (int) $entry->id;
                        $editor = $userNames[(int) ($entry->user_id ?? 0)] ?? 'System';
                    @endphp
                    <tr style="border-bottom:1px solid #f1f5f9;">
                        <td style="padding:11px 14px; white-space:nowrap; color:#475569;">
                            {{ ! empty($entry->created_at) ? \Carbon\Carbon::parse($entry->created_at)->timezone('Asia/Manila')->format('M d, Y g:i A') : '—' }}
                        </td>
                        <td style="padding:11px 14px;">
                            <div style="font-weight:700; color:#0f172a;">{{ ! empty($entry->doc_no) ? $entry->doc_no : ('Request #' . ($entry->request_id ?? '?')) }}</div>
                            <div style="font-size:0.76rem; color:#64748b;">{{ \Illuminate\Support\Str::limit($entry->doc_title ?? '', 70) }}</div>
                        </td>
                        <td style="padding:11px 14px; color:#334155; font-weight:600;">{{ $editor }}</td>
                        <td style="padding:11px 14px;">
                            <span style="font-size:0.74rem; font-weight:700; padding:2px 8px; border-radius:999px; background:#eff6ff; color:#1d4ed8;">{{ count($changes) }} field(s)</span>
                        </td>
                        <td style="padding:11px 14px; text-align:right;">
                            <button type="button" wire:click="toggleExpand({{ $entry->id }})" style="height:28px; padding:0 10px; border-radius:6px; border:1px solid #cbd5e1; background:#fff; font-size:0.75rem; font-weight:600; cursor:pointer;">
                                {{ $isOpen ? 'Hide' : 'Inspect' }}
                            </button>
                        </td>
                    </tr>
                    @if($isOpen)
                        <tr style="background:#f8fafc; border-bottom:1px solid #e2e8f0;">
                            <td colspan="5" style="padding:14px 18px;">
                                @if(! empty($changes))
                                    <div style="display:flex; flex-direction:column; gap:6px;">
                                        @foreach($changes as $ch)
                                            <div style="background:#fff; border:1px solid #e2e8f0; border-radius:8px; padding:8px 12px; font-size:0.8rem;">
                                                <strong style="color:#0f172a;">{{ $ch['label'] }}:</strong>
                                                <span style="color:#b91c1c; text-decoration:line-through; margin:0 6px;">{{ $ch['old'] !== '' ? $ch['old'] : '(empty)' }}</span>
                                                <span style="color:#64748b;">→</span>
                                                <span style="color:#047857; font-weight:600; margin-left:6px;">{{ $ch['new'] !== '' ? $ch['new'] : '(empty)' }}</span>
                                            </div>
                                        @endforeach
                                    </div>
                                @else
                                    <div style="font-size:0.8rem; color:#64748b;">No field-level diff recorded for this entry.</div>
                                @endif
                            </td>
                        </tr>
                    @endif
                @empty
                    <tr>
                        <td colspan="5" style="padding:32px; text-align:center; color:#64748b;">No DCS edit history entries found matching your filters.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
