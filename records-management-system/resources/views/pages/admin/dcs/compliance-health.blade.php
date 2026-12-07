{{--
  ADMIN PAGE: DCS ISO Compliance Snapshot & Storage Health
  FILE: resources/views/pages/admin/dcs/compliance-health.blade.php
--}}
<?php

use App\Services\DcsGovernanceService;
use App\Services\DcsWorkingHoursService;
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
        $missingTotal = 0;
        $missing = [];
        $totalBytes = 0;

        $sources = [
            ['table' => 'dcs_masterlist_registration', 'col' => 'scanned_masterlist', 'label' => 'Masterlist'],
            ['table' => 'dcs_document_request_form', 'col' => 'scanned_drf', 'label' => 'DRF'],
            ['table' => 'dcs_document_change_notice', 'col' => 'scanned_dcn', 'label' => 'DCN'],
            ['table' => 'dcs_document_distribution', 'col' => 'scanned_distribution', 'label' => 'Distribution & Retrieval'],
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
                    $missingTotal++;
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
            'missing_count' => $missingTotal,
            'healthy_count' => max(0, $checked - $missingTotal),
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

        $activeDocs = 0;
        if (Schema::hasTable('dcs_document_requests')) {
            $q = DB::table('dcs_document_requests');
            if (Schema::hasColumn('dcs_document_requests', 'deleted_at')) {
                $q->whereNull('deleted_at');
            }
            if (Schema::hasColumn('dcs_document_requests', 'is_draft')) {
                $q->where(function ($sub) {
                    $sub->whereNull('is_draft')->orWhere('is_draft', false);
                });
            }
            $activeDocs = (int) $q->count();
        }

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
            [
                'label' => 'Active Controlled Documents',
                'count' => $activeDocs,
                'note' => 'Registered & active in DCS Masterlist',
                'icon' => 'fa-solid fa-file-shield',
                'tone' => 'brand',
                'badge' => 'Live',
            ],
            [
                'label' => 'Pending Non-Origin DCN Approvals',
                'count' => $pendingNonOrigin,
                'note' => $staleNonOrigin . ' past ' . $gov['remind_pending_approval_days'] . '-day escalation threshold',
                'icon' => 'fa-solid fa-user-check',
                'tone' => $pendingNonOrigin > 0 ? 'warn' : 'ok',
                'badge' => $pendingNonOrigin > 0 ? 'Action needed' : 'Clear',
            ],
            [
                'label' => 'Overdue Unprinted Forms',
                'count' => $unprintedForms,
                'note' => 'Unlocked more than ' . $gov['remind_unprinted_days'] . ' day(s) without printing',
                'icon' => 'fa-solid fa-print',
                'tone' => $unprintedForms > 0 ? 'warn' : 'ok',
                'badge' => $unprintedForms > 0 ? 'Follow up' : 'Clear',
            ],
            [
                'label' => 'Overdue Document Reviews',
                'count' => $overdueReviews,
                'note' => 'Overdue by more than ' . $gov['remind_overdue_review_days'] . ' day(s)',
                'icon' => 'fa-solid fa-clipboard-check',
                'tone' => $overdueReviews > 0 ? 'warn' : 'ok',
                'badge' => $overdueReviews > 0 ? 'Overdue' : 'On track',
            ],
            [
                'label' => 'Stale Registration Drafts',
                'count' => $staleDrafts,
                'note' => (int) $gov['draft_expiry_days'] > 0 ? 'Unfinished drafts older than ' . $gov['draft_expiry_days'] . ' days' : 'Draft expiry disabled',
                'icon' => 'fa-regular fa-file-lines',
                'tone' => $staleDrafts > 0 ? 'info' : 'ok',
                'badge' => $staleDrafts > 0 ? 'Review' : 'Clean',
            ],
            [
                'label' => 'Documents in DCS Recycle Bin',
                'count' => $recycleItems,
                'note' => 'Managed by Admin Console Recycle Bin retention policy',
                'icon' => 'fa-solid fa-trash-arrow-up',
                'tone' => 'neutral',
                'badge' => 'Retention',
            ],
        ];
    }

    public function with(): array
    {
        return [
            'metrics' => $this->computeMetrics(),
            'gov' => DcsGovernanceService::config(),
            'wh' => DcsWorkingHoursService::config(),
        ];
    }
}; ?>

<div class="dcs-iso-page">
    <style>
        .dcs-iso-page {
            padding: 24px 28px 36px;
            max-width: 1280px;
            margin: 0 auto;
            font-family: Inter, system-ui, -apple-system, sans-serif;
        }
        .dcs-iso-head {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 16px;
            margin-bottom: 20px;
        }
        .dcs-iso-title {
            margin: 0;
            font-size: 1.4rem;
            font-weight: 800;
            color: #0f172a;
            letter-spacing: -0.02em;
        }
        .dcs-iso-sub {
            margin: 4px 0 0;
            font-size: 0.86rem;
            color: #64748b;
        }
        .dcs-iso-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .dcs-iso-btn {
            height: 38px;
            padding: 0 14px;
            border-radius: 9px;
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #1e293b;
            font-size: 0.81rem;
            font-weight: 700;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 7px;
            transition: background-color 0.15s ease, border-color 0.15s ease, box-shadow 0.15s ease;
            text-decoration: none;
        }
        .dcs-iso-btn:hover {
            background: #f8fafc;
            border-color: #94a3b8;
        }
        .dcs-iso-btn.is-primary {
            border-color: #0d2a7a;
            background: #0d2a7a;
            color: #ffffff;
            box-shadow: 0 2px 6px rgba(13, 42, 122, 0.2);
        }
        .dcs-iso-btn.is-primary:hover {
            background: #0a2263;
            border-color: #0a2263;
        }
        .dcs-iso-policy-strip {
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 11px 16px;
            margin-bottom: 18px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.03);
        }
        .dcs-iso-policy-pills {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 8px;
        }
        .dcs-iso-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 0.74rem;
            font-weight: 700;
            border: 1px solid #e2e8f0;
            background: #f8fafc;
            color: #334155;
        }
        .dcs-iso-pill.is-on {
            background: #ecfdf5;
            border-color: #a7f3d0;
            color: #047857;
        }
        .dcs-iso-pill.is-warn {
            background: #fef2f2;
            border-color: #fecaca;
            color: #b91c1c;
        }
        .dcs-iso-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 20px;
        }
        @media (max-width: 1024px) {
            .dcs-iso-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        }
        @media (max-width: 640px) {
            .dcs-iso-grid { grid-template-columns: 1fr; }
        }
        .dcs-iso-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            padding: 18px 20px;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            gap: 12px;
            transition: border-color 0.15s ease, box-shadow 0.15s ease;
        }
        .dcs-iso-card:hover {
            border-color: #cbd5e1;
            box-shadow: 0 6px 18px rgba(15, 23, 42, 0.06);
        }
        .dcs-iso-card-top {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .dcs-iso-icon {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.92rem;
            flex-shrink: 0;
        }
        .dcs-iso-icon.is-brand { background: #eff6ff; color: #0d2a7a; border: 1px solid #dbeafe; }
        .dcs-iso-icon.is-ok { background: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; }
        .dcs-iso-icon.is-warn { background: #fffbeb; color: #d97706; border: 1px solid #fde68a; }
        .dcs-iso-icon.is-info { background: #eff6ff; color: #2563eb; border: 1px solid #bfdbfe; }
        .dcs-iso-icon.is-neutral { background: #f1f5f9; color: #475569; border: 1px solid #e2e8f0; }

        .dcs-iso-badge {
            font-size: 0.69rem;
            font-weight: 700;
            padding: 3px 9px;
            border-radius: 999px;
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }
        .dcs-iso-badge.is-brand { background: #eff6ff; color: #1d4ed8; }
        .dcs-iso-badge.is-ok { background: #ecfdf5; color: #047857; }
        .dcs-iso-badge.is-warn { background: #fffbeb; color: #b45309; }
        .dcs-iso-badge.is-info { background: #eff6ff; color: #1d4ed8; }
        .dcs-iso-badge.is-neutral { background: #f1f5f9; color: #475569; }

        .dcs-iso-metric {
            font-size: 2rem;
            font-weight: 800;
            color: #0f172a;
            line-height: 1.1;
            font-variant-numeric: tabular-nums;
            letter-spacing: -0.02em;
        }
        .dcs-iso-label {
            font-size: 0.84rem;
            font-weight: 700;
            color: #1e293b;
            margin-top: 2px;
        }
        .dcs-iso-note {
            font-size: 0.76rem;
            color: #64748b;
            line-height: 1.4;
        }
        .dcs-iso-panel {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
        }
        .dcs-iso-panel-head {
            padding: 16px 20px;
            border-bottom: 1px solid #f1f5f9;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }
        .dcs-iso-panel-body {
            padding: 20px;
        }
        .dcs-iso-stat-row {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 12px;
            margin-bottom: 16px;
        }
        @media (max-width: 640px) {
            .dcs-iso-stat-row { grid-template-columns: 1fr; }
        }
        .dcs-iso-stat-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 12px 14px;
        }
        [data-theme="dark"] .dcs-iso-title,
        [data-theme="dark"] .dcs-iso-metric,
        [data-theme="dark"] .dcs-iso-label { color: #f8fafc; }
        [data-theme="dark"] .dcs-iso-sub,
        [data-theme="dark"] .dcs-iso-note { color: #94a3b8; }
        [data-theme="dark"] .dcs-iso-card,
        [data-theme="dark"] .dcs-iso-panel,
        [data-theme="dark"] .dcs-iso-policy-strip {
            background: #0f172a;
            border-color: #1e293b;
        }
        [data-theme="dark"] .dcs-iso-stat-box {
            background: #1e293b;
            border-color: #334155;
        }
        [data-theme="dark"] .dcs-iso-btn:not(.is-primary) {
            background: #1e293b;
            border-color: #334155;
            color: #e2e8f0;
        }
    </style>

    <div class="dcs-iso-head">
        <div>
            <h1 class="dcs-iso-title">ISO Compliance &amp; DCS Storage Health</h1>
            <p class="dcs-iso-sub">Real-time ISO 9001 compliance indicators, escalation diagnostics, and scanned PDF integrity checks.</p>
        </div>
        <div class="dcs-iso-actions">
            <button type="button" wire:click="runEscalationsNow" wire:loading.attr="disabled" class="dcs-iso-btn">
                <i class="fa-solid fa-bell" style="color:#d97706;"></i>
                <span wire:loading.remove wire:target="runEscalationsNow">Run Escalation Check</span>
                <span wire:loading wire:target="runEscalationsNow">Checking...</span>
            </button>
            <button type="button" wire:click="runStorageHealthScan" wire:loading.attr="disabled" class="dcs-iso-btn">
                <i class="fa-solid fa-hard-drive" style="color:#0d2a7a;"></i>
                <span wire:loading.remove wire:target="runStorageHealthScan">Run Storage Scan</span>
                <span wire:loading wire:target="runStorageHealthScan">Scanning...</span>
            </button>
            <button type="button" wire:click="exportSnapshotCsv" class="dcs-iso-btn is-primary">
                <i class="fa-solid fa-download"></i>
                <span>Export ISO Snapshot</span>
            </button>
        </div>
    </div>

    {{-- Active Governance Policies Strip --}}
    <div class="dcs-iso-policy-strip">
        <div class="dcs-iso-policy-pills">
            <span style="font-size:0.74rem; font-weight:800; color:#64748b; text-transform:uppercase; letter-spacing:0.04em; margin-right:2px;">Active Policies:</span>
            <span class="dcs-iso-pill {{ !empty($wh['enabled']) ? 'is-on' : '' }}">
                <i class="fa-solid fa-business-time"></i>
                Working Hours: {{ !empty($wh['enabled']) ? \App\Services\DcsWorkingHoursService::windowLabel() : '24/7' }}
            </span>
            <span class="dcs-iso-pill {{ !empty($gov['intake_freeze_enabled']) ? 'is-warn' : 'is-on' }}">
                <i class="fa-solid fa-snowflake"></i>
                Intake: {{ !empty($gov['intake_freeze_enabled']) ? 'Frozen' : 'Open' }}
            </span>
            <span class="dcs-iso-pill {{ !empty($gov['non_origin_dcn_allowed']) ? 'is-on' : '' }}">
                <i class="fa-solid fa-code-branch"></i>
                Non-Origin DCN: {{ !empty($gov['non_origin_dcn_allowed']) ? (!empty($gov['non_origin_approval_required']) ? 'Approval Required' : 'Allowed') : 'Disabled' }}
            </span>
            <span class="dcs-iso-pill {{ !empty($gov['ocr_enabled']) ? 'is-on' : '' }}">
                <i class="fa-solid fa-wand-magic-sparkles"></i>
                OCR: {{ !empty($gov['ocr_enabled']) ? 'On' : 'Off' }}
            </span>
        </div>
        <a href="{{ route('admin.settings.index') }}" style="font-size:0.78rem; font-weight:700; color:#0d2a7a; text-decoration:none; white-space:nowrap;">
            Configure in Settings <i class="fa-solid fa-arrow-right" style="font-size:0.7rem; margin-left:3px;"></i>
        </a>
    </div>

    @if($escalationMessage)
        <div style="margin-bottom:18px; padding:11px 16px; border-radius:10px; background:#eff6ff; border:1px solid #bfdbfe; color:#1e3a8a; font-size:0.84rem; font-weight:600; display:flex; align-items:center; gap:8px;">
            <i class="fa-solid fa-circle-info" style="color:#0d2a7a;"></i>
            <span>{{ $escalationMessage }}</span>
        </div>
    @endif

    {{-- Balanced 3x2 KPI Grid --}}
    <div class="dcs-iso-grid">
        @foreach($metrics as $m)
            <div class="dcs-iso-card">
                <div class="dcs-iso-card-top">
                    <span class="dcs-iso-icon is-{{ $m['tone'] }}" aria-hidden="true">
                        <i class="{{ $m['icon'] }}"></i>
                    </span>
                    <span class="dcs-iso-badge is-{{ $m['tone'] }}">{{ $m['badge'] }}</span>
                </div>
                <div>
                    <div class="dcs-iso-metric">{{ number_format((int) $m['count']) }}</div>
                    <div class="dcs-iso-label">{{ $m['label'] }}</div>
                </div>
                <div class="dcs-iso-note">{{ $m['note'] }}</div>
            </div>
        @endforeach
    </div>

    {{-- Scanned PDF Storage Integrity Panel --}}
    <div class="dcs-iso-panel">
        <div class="dcs-iso-panel-head">
            <div style="display:flex; align-items:center; gap:10px;">
                <span class="dcs-iso-icon is-brand" style="width:34px; height:34px; font-size:0.85rem;">
                    <i class="fa-solid fa-file-circle-check"></i>
                </span>
                <div>
                    <h2 style="margin:0; font-size:0.98rem; font-weight:800; color:#0f172a;">Scanned PDF Storage Integrity</h2>
                    <div style="font-size:0.76rem; color:#64748b;">Verifies Masterlist, DRF, and DCN scanned PDF attachments on disk</div>
                </div>
            </div>
            @if($storageReport)
                <span style="font-size:0.76rem; font-weight:600; color:#64748b; background:#f8fafc; border:1px solid #e2e8f0; padding:4px 10px; border-radius:999px;">
                    <i class="fa-regular fa-clock" style="margin-right:4px;"></i>Last scanned {{ $storageReport['scanned_at'] }}
                </span>
            @endif
        </div>

        <div class="dcs-iso-panel-body">
            @if(! $storageReport)
                <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:14px; padding:12px 16px; border-radius:10px; background:#f8fafc; border:1px dashed #cbd5e1;">
                    <div style="font-size:0.84rem; color:#475569; line-height:1.5;">
                        No storage scan has been run in this session yet. Run a quick integrity check to calculate total scanned PDF usage and detect any missing or broken file links.
                    </div>
                    <button type="button" wire:click="runStorageHealthScan" wire:loading.attr="disabled" class="dcs-iso-btn is-primary" style="flex-shrink:0;">
                        <i class="fa-solid fa-play" style="font-size:0.72rem;"></i>
                        <span wire:loading.remove wire:target="runStorageHealthScan">Start Integrity Scan</span>
                        <span wire:loading wire:target="runStorageHealthScan">Scanning...</span>
                    </button>
                </div>
            @else
                <div class="dcs-iso-stat-row">
                    <div class="dcs-iso-stat-box">
                        <div style="font-size:0.73rem; font-weight:700; color:#64748b; text-transform:uppercase;">Files Checked</div>
                        <div style="font-size:1.35rem; font-weight:800; color:#0f172a; margin-top:2px;">{{ number_format($storageReport['checked']) }}</div>
                    </div>
                    <div class="dcs-iso-stat-box">
                        <div style="font-size:0.73rem; font-weight:700; color:#64748b; text-transform:uppercase;">Total Scanned Size</div>
                        <div style="font-size:1.35rem; font-weight:800; color:#0d2a7a; margin-top:2px;">{{ $storageReport['total_mb'] }} MB</div>
                    </div>
                    <div class="dcs-iso-stat-box">
                        <div style="font-size:0.73rem; font-weight:700; color:#64748b; text-transform:uppercase;">Missing / Broken Links</div>
                        <div style="font-size:1.35rem; font-weight:800; color:{{ $storageReport['missing_count'] > 0 ? '#dc2626' : '#059669' }}; margin-top:2px;">{{ number_format($storageReport['missing_count']) }}</div>
                    </div>
                </div>

                @if($storageReport['missing_count'] > 0)
                    <div style="border:1px solid #fecaca; border-radius:10px; overflow:hidden;">
                        <table style="width:100%; border-collapse:collapse; font-size:0.81rem;">
                            <thead>
                                <tr style="background:#fef2f2; text-align:left; color:#991b1b;">
                                    <th style="padding:9px 14px;">Source</th>
                                    <th style="padding:9px 14px;">Record ID</th>
                                    <th style="padding:9px 14px;">Missing File Path</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($storageReport['missing'] as $miss)
                                    <tr style="border-top:1px solid #fee2e2;">
                                        <td style="padding:9px 14px; font-weight:700; color:#0f172a;">{{ $miss['source'] }}</td>
                                        <td style="padding:9px 14px; color:#475569;">#{{ $miss['record_id'] }}</td>
                                        <td style="padding:9px 14px; font-family:monospace; color:#b91c1c;">{{ $miss['path'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div style="padding:11px 14px; border-radius:10px; background:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; font-size:0.84rem; font-weight:600; display:flex; align-items:center; gap:8px;">
                        <i class="fa-solid fa-circle-check"></i>
                        <span>All {{ number_format($storageReport['checked']) }} checked DCS scanned PDF attachments are present and healthy on disk.</span>
                    </div>
                @endif
            @endif
        </div>
    </div>
</div>
