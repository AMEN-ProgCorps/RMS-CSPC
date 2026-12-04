{{--
  ADMIN PAGE: DCS ISO Compliance Snapshot & Storage Health
  FILE: resources/views/pages/admin/dcs/compliance-health.blade.php
--}}
<?php

use App\Services\DcsGovernanceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

new #[Layout('layouts.admin')] #[Title('Admin Console - DCS Compliance & Storage Health')] class extends Component {
    public ?array $storageReport = null;
    public string $escalationMessage = '';

    public function mount(): void
    {
        $this->assertAdmin();
    }

    public function runEscalationsNow(): void
    {
        $this->assertAdmin();
        $res = DcsGovernanceService::runReminderEscalationsIfDue(true);
        $total = (int) $res['unprinted_sent'] + (int) $res['approval_sent'] + (int) $res['review_sent'];
        $this->escalationMessage = $total > 0
            ? "Escalation check completed: sent {$res['unprinted_sent']} unprinted reminder(s), {$res['approval_sent']} non-originating approval escalation(s), and {$res['review_sent']} overdue review notice(s)."
            : 'Escalation check completed: no new reminders or escalations due (items already notified within the last 24 hours are skipped).';
    }

    private function assertAdmin(): void
    {
        $perms = auth()->user()?->permissions;
        if (! $perms || (! $perms->is_sadm && ! ($perms->can_access_dcs_admin ?? false))) {
            abort(403, 'You do not have clearance to view DCS Compliance & Storage Health.');
        }
    }

    public function runStorageHealthScan(): void
    {
        $this->assertAdmin();
        $checked = 0;
        $missing = [];
        $totalBytes = 0;

        $sources = [
            ['table' => 'dcs_masterlist_registration', 'col' => 'scanned_copy', 'label' => 'Masterlist'],
            ['table' => 'dcs_document_request_form', 'col' => 'scanned_drf', 'label' => 'DRF'],
            ['table' => 'dcs_document_change_notice', 'col' => 'scanned_dcn', 'label' => 'DCN'],
        ];

        $disk = Storage::disk('public');

        foreach ($sources as $src) {
            if (! Schema::hasTable($src['table']) || ! Schema::hasColumn($src['table'], $src['col'])) {
                continue;
            }
            $rows = DB::table($src['table'])
                ->whereNotNull($src['col'])
                ->where($src['col'], '!=', '')
                ->limit(1000)
                ->get(['id', $src['col']]);

            foreach ($rows as $r) {
                $path = ltrim((string) $r->{$src['col']}, '/');
                $checked++;
                if ($disk->exists($path)) {
                    try {
                        $totalBytes += (int) $disk->size($path);
                    } catch (\Throwable) {
                    }
                } elseif (is_file(public_path('storage/' . $path))) {
                    $totalBytes += (int) filesize(public_path('storage/' . $path));
                } else {
                    if (count($missing) < 50) {
                        $missing[] = [
                            'source' => $src['label'],
                            'record_id' => $r->id,
                            'path' => $path,
                        ];
                    }
                }
            }
        }

        $this->storageReport = [
            'scanned_at' => now('Asia/Manila')->format('M d, Y g:i:s A'),
            'checked' => $checked,
            'missing_count' => count($missing),
            'total_mb' => round($totalBytes / (1024 * 1024), 2),
            'missing' => $missing,
        ];
    }

    public function exportSnapshotCsv(): StreamedResponse
    {
        $this->assertAdmin();
        $metrics = $this->computeMetrics();

        return response()->streamDownload(function () use ($metrics) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Metric', 'Count', 'Policy Threshold / Notes']);
            foreach ($metrics as $m) {
                fputcsv($out, [$m['label'], $m['count'], $m['note']]);
            }
            fclose($out);
        }, 'dcs-iso-compliance-snapshot-' . now('Asia/Manila')->format('Y-m-d_His') . '.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function computeMetrics(): array
    {
        $gov = DcsGovernanceService::config();
        $unprintedCutoff = now()->subDays((int) $gov['remind_unprinted_days']);
        $approvalCutoff = now()->subDays((int) $gov['remind_pending_approval_days']);
        $draftCutoff = (int) $gov['draft_expiry_days'] > 0 ? now()->subDays((int) $gov['draft_expiry_days']) : null;

        $pendingNonOrigin = 0;
        $staleNonOrigin = 0;
        if (Schema::hasTable('dcs_office_intake_dcn') && Schema::hasColumn('dcs_office_intake_dcn', 'non_origin_approval_status')) {
            $pendingNonOrigin = DB::table('dcs_office_intake_dcn')
                ->whereRaw("LOWER(TRIM(COALESCE(non_origin_approval_status, ''))) = 'pending'")
                ->count();
            $staleNonOrigin = DB::table('dcs_office_intake_dcn')
                ->whereRaw("LOWER(TRIM(COALESCE(non_origin_approval_status, ''))) = 'pending'")
                ->where('created_at', '<=', $approvalCutoff)
                ->count();
        }

        $unprintedForms = 0;
        foreach (['dcs_office_intake_drf', 'dcs_office_intake_dcn'] as $tbl) {
            if (Schema::hasTable($tbl) && Schema::hasColumn($tbl, 'rfio_print_notified_at') && Schema::hasColumn($tbl, 'office_printed_at')) {
                $q = DB::table($tbl)
                    ->whereNotNull('rfio_print_notified_at')
                    ->whereNull('office_printed_at')
                    ->where('rfio_print_notified_at', '<=', $unprintedCutoff);
                if (Schema::hasColumn($tbl, 'rfio_registered_at')) {
                    $q->whereNull('rfio_registered_at');
                }
                $unprintedForms += $q->count();
            }
        }

        $staleDrafts = 0;
        $recycleItems = 0;
        if (Schema::hasTable('dcs_document_requests')) {
            if ($draftCutoff && Schema::hasColumn('dcs_document_requests', 'is_draft')) {
                $staleDrafts = DB::table('dcs_document_requests')
                    ->where('is_draft', true)
                    ->where('updated_at', '<=', $draftCutoff)
                    ->count();
            }
            if (Schema::hasColumn('dcs_document_requests', 'deleted_at')) {
                $recycleItems = DB::table('dcs_document_requests')
                    ->whereNotNull('deleted_at')
                    ->count();
            }
        }

        $overdueReviews = DcsGovernanceService::countOverdueReviews((int) $gov['remind_overdue_review_days']);

        return [
            ['label' => 'Pending Non-Originating DCN Approvals', 'count' => $pendingNonOrigin, 'note' => $staleNonOrigin . ' past ' . $gov['remind_pending_approval_days'] . '-day escalation threshold', 'tone' => $pendingNonOrigin > 0 ? 'warn' : 'ok'],
            ['label' => 'Overdue Unprinted "Ready to Print" Forms', 'count' => $unprintedForms, 'note' => 'Unlocked more than ' . $gov['remind_unprinted_days'] . ' day(s) ago without printing', 'tone' => $unprintedForms > 0 ? 'warn' : 'ok'],
            ['label' => 'Overdue Document Reviews', 'count' => $overdueReviews, 'note' => 'Overdue by more than ' . $gov['remind_overdue_review_days'] . ' day(s)', 'tone' => $overdueReviews > 0 ? 'warn' : 'ok'],
            ['label' => 'Stale Registration Drafts', 'count' => $staleDrafts, 'note' => (int) $gov['draft_expiry_days'] > 0 ? 'Older than ' . $gov['draft_expiry_days'] . ' days' : 'Auto-expiry disabled', 'tone' => $staleDrafts > 0 ? 'info' : 'ok'],
            ['label' => 'Documents in DCS Recycle Bin', 'count' => $recycleItems, 'note' => 'Managed by Admin Console Recycle Bin retention policy', 'tone' => 'info'],
        ];
    }

    public function with(): array
    {
        return [
            'metrics' => $this->computeMetrics(),
            'gov' => DcsGovernanceService::config(),
        ];
    }
}; ?>

<div style="padding: 24px; max-width: 1220px; margin: 0 auto; font-family: Inter, system-ui, sans-serif;">
    <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px; margin-bottom:20px;">
        <div>
            <h1 style="margin:0; font-size:1.35rem; font-weight:800; color:#0f172a;">ISO Compliance &amp; DCS Storage Health</h1>
            <p style="margin:4px 0 0; font-size:0.86rem; color:#64748b;">Real-time ISO 9001 compliance indicators and scanned PDF integrity diagnostics.</p>
        </div>
        <div style="display:flex; gap:8px; flex-wrap:wrap;">
            <button type="button" wire:click="runEscalationsNow" wire:loading.attr="disabled" style="height:38px; padding:0 14px; border-radius:8px; border:1px solid #cbd5e1; background:#fff; color:#0f172a; font-size:0.82rem; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:6px;">
                <i class="fa-solid fa-bell"></i> <span wire:loading.remove wire:target="runEscalationsNow">Run Escalation Check</span><span wire:loading wire:target="runEscalationsNow">Checking...</span>
            </button>
            <button type="button" wire:click="runStorageHealthScan" wire:loading.attr="disabled" style="height:38px; padding:0 14px; border-radius:8px; border:1px solid #cbd5e1; background:#fff; color:#0f172a; font-size:0.82rem; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:6px;">
                <i class="fa-solid fa-hard-drive"></i> <span wire:loading.remove wire:target="runStorageHealthScan">Run Storage Scan</span><span wire:loading wire:target="runStorageHealthScan">Scanning...</span>
            </button>
            <button type="button" wire:click="exportSnapshotCsv" style="height:38px; padding:0 16px; border-radius:8px; border:none; background:#0d2a7a; color:#fff; font-size:0.82rem; font-weight:700; cursor:pointer; display:inline-flex; align-items:center; gap:6px;">
                <i class="fa-solid fa-download"></i> Export ISO Snapshot
            </button>
        </div>
    </div>

    @if($escalationMessage)
        <div style="margin-bottom:16px; padding:10px 14px; border-radius:8px; background:#eff6ff; border:1px solid #bfdbfe; color:#1e3a8a; font-size:0.84rem; font-weight:600;">
            <i class="fa-solid fa-circle-info" style="margin-right:6px;"></i>{{ $escalationMessage }}
        </div>
    @endif

    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(250px, 1fr)); gap:14px; margin-bottom:22px;">
        @foreach($metrics as $m)
            <div style="background:#fff; border:1px solid #e2e8f0; border-radius:12px; padding:18px; border-left:4px solid {{ $m['tone'] === 'warn' ? '#d97706' : ($m['tone'] === 'ok' ? '#059669' : '#0d2a7a') }};">
                <div style="font-size:0.78rem; font-weight:700; color:#475569; text-transform:uppercase; letter-spacing:0.03em;">{{ $m['label'] }}</div>
                <div style="font-size:2rem; font-weight:800; color:#0f172a; margin:6px 0 4px;">{{ $m['count'] }}</div>
                <div style="font-size:0.78rem; color:#64748b;">{{ $m['note'] }}</div>
            </div>
        @endforeach
    </div>

    <div style="background:#fff; border:1px solid #e2e8f0; border-radius:12px; padding:20px;">
        <div style="display:flex; align-items:center; justify-content:space-between; margin-bottom:12px;">
            <h2 style="margin:0; font-size:1rem; font-weight:700; color:#0f172a;"><i class="fa-solid fa-file-circle-check" style="color:#0d2a7a; margin-right:6px;"></i>Scanned PDF Storage Integrity</h2>
            @if($storageReport)
                <span style="font-size:0.76rem; color:#64748b;">Last scanned: {{ $storageReport['scanned_at'] }}</span>
            @endif
        </div>

        @if(! $storageReport)
            <p style="margin:0; font-size:0.85rem; color:#64748b;">Click <strong>Run Storage Scan</strong> above to verify scanned Masterlist, DRF, and DCN PDF attachments on disk and detect missing or broken file links.</p>
        @else
            <div style="display:flex; gap:18px; flex-wrap:wrap; margin-bottom:14px; font-size:0.86rem;">
                <span><strong>Files Checked:</strong> {{ $storageReport['checked'] }}</span>
                <span><strong>Total Size:</strong> {{ $storageReport['total_mb'] }} MB</span>
                <span style="color:{{ $storageReport['missing_count'] > 0 ? '#b91c1c' : '#047857' }};"><strong>Missing / Broken Links:</strong> {{ $storageReport['missing_count'] }}</span>
            </div>
            @if($storageReport['missing_count'] > 0)
                <div style="border:1px solid #fecaca; border-radius:8px; overflow:hidden;">
                    <table style="width:100%; border-collapse:collapse; font-size:0.8rem;">
                        <thead>
                            <tr style="background:#fef2f2; text-align:left; color:#991b1b;">
                                <th style="padding:8px 12px;">Source</th>
                                <th style="padding:8px 12px;">Record ID</th>
                                <th style="padding:8px 12px;">Missing Path</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($storageReport['missing'] as $miss)
                                <tr style="border-top:1px solid #fee2e2;">
                                    <td style="padding:8px 12px; font-weight:600;">{{ $miss['source'] }}</td>
                                    <td style="padding:8px 12px;">#{{ $miss['record_id'] }}</td>
                                    <td style="padding:8px 12px; font-family:monospace; color:#b91c1c;">{{ $miss['path'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div style="padding:10px 14px; border-radius:8px; background:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; font-size:0.84rem; font-weight:600;">
                    All checked DCS scanned PDF attachments are present and healthy on disk.
                </div>
            @endif
        @endif
    </div>
</div>
