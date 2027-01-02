{{--
  DCS PAGE: Admin Monitoring — Controlled Copy Requests & Secure File Sharing
  FILE: resources/views/pages/dcs/monitoring/copy-requests.blade.php
  DEBUG: DcsCopyRequestService::adminMonitoringPayload / approveSoftCopy / approveHardCopy / traceLeakedPdf
--}}
<?php

use App\Services\DcsCopyRequestService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
    use WithFileUploads;

    public mixed $tracePdfFile = null;

    /** @return array<string, mixed> */
    public function fetchMonitoringPayload(): array
    {
        return DcsCopyRequestService::adminMonitoringPayload();
    }

    /** @return list<array<string, mixed>> */
    public function fetchRequestLogs(int $id): array
    {
        return DcsCopyRequestService::logsForRequest($id);
    }

    public function generateRandomPwd(): string
    {
        return DcsCopyRequestService::randomStrongPassword();
    }

    /** @return array{ok: bool, message: string, payload?: array<string, mixed>} */
    public function approveSoft(
        int $id,
        string $password,
        string $accessScope,
        ?int $expiryDays,
        ?int $maxDownloads,
        bool $allowPrint,
        string $remarks
    ): array {
        try {
            DcsCopyRequestService::approveSoftCopy($id, [
                'password' => $password,
                'access_scope' => $accessScope,
                'expiry_days' => $expiryDays,
                'max_downloads' => $maxDownloads,
                'allow_print' => $allowPrint,
                'admin_remarks' => $remarks,
            ]);

            return [
                'ok' => true,
                'message' => 'Soft copy approved & password-protected access unlocked for the requester.',
                'payload' => DcsCopyRequestService::adminMonitoringPayload(),
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /** @return array{ok: bool, message: string, payload?: array<string, mixed>} */
    public function approveHard(int $id, string $copyNo, ?int $pages, string $remarks): array
    {
        try {
            DcsCopyRequestService::approveHardCopy($id, [
                'hard_copy_no' => $copyNo,
                'hard_copy_pages' => $pages,
                'admin_remarks' => $remarks,
            ]);

            return [
                'ok' => true,
                'message' => 'Hard copy approved and marked Ready for Pickup. Office has been notified.',
                'payload' => DcsCopyRequestService::adminMonitoringPayload(),
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /** @return array{ok: bool, message: string, payload?: array<string, mixed>} */
    public function rejectCopyRequest(int $id, string $remarks): array
    {
        try {
            DcsCopyRequestService::rejectRequest($id, $remarks);

            return [
                'ok' => true,
                'message' => 'Copy request rejected and office notified.',
                'payload' => DcsCopyRequestService::adminMonitoringPayload(),
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /** @return array{ok: bool, message: string, payload?: array<string, mixed>, logs?: list<array<string, mixed>>} */
    public function revokeAccess(int $id, string $reason): array
    {
        try {
            DcsCopyRequestService::revokeSoftCopy($id, $reason);

            return [
                'ok' => true,
                'message' => 'Soft-copy download & password access revoked immediately.',
                'payload' => DcsCopyRequestService::adminMonitoringPayload(),
                'logs' => DcsCopyRequestService::logsForRequest($id),
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /** @return array{ok: bool, message: string, new_password?: string, logs?: list<array<string, mixed>>} */
    public function resetPassword(int $id, string $customPassword = ''): array
    {
        try {
            $newPwd = DcsCopyRequestService::regeneratePassword($id, $customPassword);

            return [
                'ok' => true,
                'message' => 'Soft-copy password updated.',
                'new_password' => $newPwd,
                'logs' => DcsCopyRequestService::logsForRequest($id),
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /** @return array{ok: bool, result?: array<string, mixed>|null, message?: string} */
    public function runLeakTrace(string $manualCode = '', string $pdfPassword = ''): array
    {
        try {
            $filePath = null;
            if ($this->tracePdfFile) {
                $this->validate(['tracePdfFile' => 'file|max:20480|mimes:pdf']);
                $filePath = $this->tracePdfFile->getRealPath();
            }

            if (! $filePath && trim($manualCode) === '') {
                return ['ok' => false, 'message' => 'Upload a suspected leaked PDF or enter the 8-character corner trace code.'];
            }

            $res = DcsCopyRequestService::traceLeakedPdf($filePath, $manualCode, $pdfPassword);
            $this->tracePdfFile = null;

            if ($res === null) {
                return [
                    'ok' => true,
                    'result' => ['found' => false, 'extracted_code' => trim($manualCode) ?: null],
                ];
            }

            return ['ok' => true, 'result' => $res];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    public function with(): array
    {
        return [
            'reasonOptions' => DcsCopyRequestService::reasonLabels(),
        ];
    }
}; ?>

<div
    class="rpt-page"
    x-data="{
        loading: true,
        requests: [],
        offices: [],
        repeatLoss: [],
        stats: { pending: 0, lost_this_year: 0, active_soft: 0, completed_or_released: 0, total: 0 },

        search: '',
        officeFilter: '',
        reasonFilter: '',
        formatFilter: '',
        statusFilter: '',

        toastMsg: '',
        toastType: 'success',

        // Approve Soft Copy modal
        softModal: {
            open: false, req: null, password: '', accessScope: 'requester_only',
            expiryDays: '14', customExpiryDays: '1', maxDownloads: '5', customMaxDownloads: '1', allowPrint: true, remarks: '', saving: false, error: ''
        },

        // Approve Hard Copy modal
        hardModal: {
            open: false, req: null, copyNo: '', pages: '', remarks: '', saving: false, error: ''
        },

        // Reject modal
        rejectModal: { open: false, req: null, remarks: '', saving: false, error: '' },

        // Audit Trail & Revoke drawer
        auditModal: { open: false, req: null, logs: [], loadingLogs: false, revokeReason: '', customPwd: '', saving: false },

        // Forensic Leak Trace modal
        traceModal: { open: false, manualCode: '', pdfPassword: '', running: false, error: '', result: null },

        pollTimer: null,

        async init() {
            try {
                const res = await $wire.fetchMonitoringPayload();
                this.applyPayload(res);
            } catch (e) {
                console.error('Failed to load copy requests monitoring:', e);
                this.notify('Could not load copy requests monitoring.', 'error');
            } finally {
                this.loading = false;
            }
            this.pollTimer = setInterval(() => this.syncLive(), 10000);
        },

        destroy() {
            if (this.pollTimer) {
                clearInterval(this.pollTimer);
                this.pollTimer = null;
            }
        },

        async syncLive() {
            if (document.visibilityState !== 'visible' || this.loading) return;
            if (this.softModal.open || this.hardModal.open || this.rejectModal.open || this.traceModal.open) return;
            try {
                const res = await $wire.fetchMonitoringPayload();
                this.applyPayload(res);
            } catch (_) {}
        },

        applyPayload(res) {
            this.requests = Array.isArray(res?.requests) ? res.requests : [];
            this.offices = Array.isArray(res?.offices) ? res.offices : [];
            this.repeatLoss = Array.isArray(res?.repeat_loss_offices) ? res.repeat_loss_offices : [];
            this.stats = res?.stats || { pending: 0, lost_this_year: 0, active_soft: 0, completed_or_released: 0, total: 0 };
        },

        notify(msg, type = 'success') {
            if (typeof window.dcsShowToast === 'function') {
                window.dcsShowToast(msg, type === 'error' ? 'error' : 'success');
                return;
            }
            this.toastMsg = msg;
            this.toastType = type;
            setTimeout(() => { if (this.toastMsg === msg) this.toastMsg = ''; }, 4500);
        },

        statusPillClass(status) {
            if (status === 'pending') return 'ccr-pill-pending';
            if (status === 'released') return 'ccr-pill-released';
            if (status === 'completed') return 'ccr-pill-completed';
            return 'ccr-pill-closed';
        },

        get filtered() {
            const q = this.search.trim().toLowerCase();
            return this.requests.filter(r => {
                if (this.officeFilter && String(r.office_id) !== String(this.officeFilter)) return false;
                if (this.reasonFilter && r.reason !== this.reasonFilter) return false;
                if (this.formatFilter && r.copy_format !== this.formatFilter) return false;
                if (this.statusFilter && r.effective_status !== this.statusFilter) return false;
                if (!q) return true;
                return (r.reference_no || '').toLowerCase().includes(q)
                    || (r.document_no || '').toLowerCase().includes(q)
                    || (r.document_title || '').toLowerCase().includes(q)
                    || (r.requested_by_name || '').toLowerCase().includes(q)
                    || (r.office_name || '').toLowerCase().includes(q)
                    || (r.office_code || '').toLowerCase().includes(q);
            });
        },

        clearFilters() {
            this.search = '';
            this.officeFilter = '';
            this.reasonFilter = '';
            this.formatFilter = '';
            this.statusFilter = '';
        },

        openSoftApprove(req) {
            this.softModal = {
                open: true,
                req,
                password: req.suggested_password || '',
                accessScope: 'requester_only',
                expiryDays: '14',
                customExpiryDays: '1',
                maxDownloads: '5',
                customMaxDownloads: '1',
                allowPrint: true,
                remarks: '',
                saving: false,
                error: '',
            };
        },

        async fillRandomPwd() {
            this.softModal.password = await $wire.generateRandomPwd();
        },

        fillClientFormatPwd() {
            this.softModal.password = this.softModal.req?.suggested_password || '';
        },

        async submitSoftApprove() {
            this.softModal.error = '';
            let exp = null;
            if (this.softModal.expiryDays === 'custom') {
                exp = Number(this.softModal.customExpiryDays || 0);
                if (!exp || exp < 1) {
                    this.softModal.error = 'Please enter a valid custom expiry (at least 1 day).';
                    return;
                }
            } else if (this.softModal.expiryDays !== '' && this.softModal.expiryDays !== null) {
                exp = Number(this.softModal.expiryDays);
            }

            let maxD = null;
            if (this.softModal.maxDownloads === 'custom') {
                maxD = Number(this.softModal.customMaxDownloads || 0);
                if (!maxD || maxD < 1) {
                    this.softModal.error = 'Please enter a valid custom download limit (at least 1).';
                    return;
                }
            } else if (this.softModal.maxDownloads !== '' && this.softModal.maxDownloads !== null) {
                maxD = Number(this.softModal.maxDownloads);
            }

            this.softModal.saving = true;
            try {
                const res = await $wire.approveSoft(
                    this.softModal.req.id,
                    this.softModal.password,
                    this.softModal.accessScope,
                    exp,
                    maxD,
                    !!this.softModal.allowPrint,
                    this.softModal.remarks
                );
                if (res?.ok) {
                    if (res.payload) this.applyPayload(res.payload);
                    this.softModal.open = false;
                    this.notify(res.message);
                } else {
                    this.softModal.error = res?.message || 'Approval failed.';
                }
            } finally {
                this.softModal.saving = false;
            }
        },

        openHardApprove(req) {
            this.hardModal = {
                open: true,
                req,
                copyNo: 'Replacement Copy',
                pages: '',
                remarks: '',
                saving: false,
                error: '',
            };
        },

        async submitHardApprove() {
            this.hardModal.error = '';
            this.hardModal.saving = true;
            try {
                const pages = this.hardModal.pages === '' ? null : Number(this.hardModal.pages);
                const res = await $wire.approveHard(
                    this.hardModal.req.id,
                    this.hardModal.copyNo,
                    pages,
                    this.hardModal.remarks
                );
                if (res?.ok) {
                    if (res.payload) this.applyPayload(res.payload);
                    this.hardModal.open = false;
                    this.notify(res.message);
                } else {
                    this.hardModal.error = res?.message || 'Approval failed.';
                }
            } finally {
                this.hardModal.saving = false;
            }
        },

        openReject(req) {
            this.rejectModal = { open: true, req, remarks: '', saving: false, error: '' };
        },

        async submitReject() {
            this.rejectModal.error = '';
            this.rejectModal.saving = true;
            try {
                const res = await $wire.rejectCopyRequest(this.rejectModal.req.id, this.rejectModal.remarks);
                if (res?.ok) {
                    if (res.payload) this.applyPayload(res.payload);
                    this.rejectModal.open = false;
                    this.notify(res.message);
                } else {
                    this.rejectModal.error = res?.message || 'Rejection failed.';
                }
            } finally {
                this.rejectModal.saving = false;
            }
        },

        async openAudit(req) {
            this.auditModal = { open: true, req, logs: [], loadingLogs: true, revokeReason: '', customPwd: '', saving: false };
            try {
                this.auditModal.logs = await $wire.fetchRequestLogs(req.id);
            } finally {
                this.auditModal.loadingLogs = false;
            }
        },

        async submitRevoke() {
            if (!this.auditModal.req) return;
            this.auditModal.saving = true;
            try {
                const res = await $wire.revokeAccess(this.auditModal.req.id, this.auditModal.revokeReason);
                if (res?.ok) {
                    if (res.payload) this.applyPayload(res.payload);
                    if (res.logs) this.auditModal.logs = res.logs;
                    const updated = this.requests.find(r => r.id === this.auditModal.req.id);
                    if (updated) this.auditModal.req = updated;
                    this.auditModal.revokeReason = '';
                    this.notify(res.message);
                } else {
                    this.notify(res?.message || 'Revoke failed.', 'error');
                }
            } finally {
                this.auditModal.saving = false;
            }
        },

        async submitResetPwd() {
            if (!this.auditModal.req) return;
            this.auditModal.saving = true;
            try {
                const res = await $wire.resetPassword(this.auditModal.req.id, this.auditModal.customPwd);
                if (res?.ok) {
                    if (res.logs) this.auditModal.logs = res.logs;
                    this.auditModal.customPwd = '';
                    this.notify('Password updated to: ' + res.new_password);
                } else {
                    this.notify(res?.message || 'Password reset failed.', 'error');
                }
            } finally {
                this.auditModal.saving = false;
            }
        },

        openTrace() {
            this.traceModal = { open: true, manualCode: '', pdfPassword: '', running: false, error: '', result: null };
            if (this.$refs.traceFileInput) this.$refs.traceFileInput.value = '';
        },

        async submitTrace() {
            this.traceModal.error = '';
            this.traceModal.result = null;
            this.traceModal.running = true;
            try {
                const res = await $wire.runLeakTrace(this.traceModal.manualCode, this.traceModal.pdfPassword);
                if (res?.ok) {
                    this.traceModal.result = res.result;
                    if (this.$refs.traceFileInput) this.$refs.traceFileInput.value = '';
                } else {
                    this.traceModal.error = res?.message || 'Trace failed.';
                }
            } finally {
                this.traceModal.running = false;
            }
        }
    }"
>
    <div class="ccr-wrap">
        {{-- Header --}}
        <div class="ccr-head">
            <div>
                <div class="ccr-crumb">Monitoring / Controlled Copy Requests &amp; Secure Sharing</div>
                <h1 class="ccr-title">Copy Requests &amp; File Sharing</h1>
                <p class="ccr-sub">
                    ISO 9001:2015 Clause 7.5.3 register of replacement hard copies, password-protected soft copies, and lost-document incidents.
                </p>
            </div>
            <div class="ccr-actions">
                <button type="button" class="ccr-btn" @click="openTrace()">
                    <i class="fa-solid fa-magnifying-glass-chart" style="color:#ef4444;"></i>
                    <span>Trace Leaked File</span>
                </button>
                <a href="{{ route('dcs.reports.copyRequests.export', ['format' => 'csv'], false) }}" class="ccr-btn">
                    <i class="fa-solid fa-file-csv" style="color:#10b981;"></i>
                    <span>Export CSV</span>
                </a>
                <a href="{{ route('dcs.reports.copyRequests.export', ['format' => 'print'], false) }}" target="_blank" class="ccr-btn ccr-btn-primary">
                    <i class="fa-solid fa-print"></i>
                    <span>Print ISO Register</span>
                </a>
            </div>
        </div>

        {{-- Toast --}}
        <div
            x-show="toastMsg !== ''"
            x-cloak
            class="ccr-toast"
            :class="toastType === 'error' ? 'is-err' : 'is-ok'"
            role="status"
        >
            <span x-text="toastMsg"></span>
            <button type="button" class="ccr-toast-close" @click="toastMsg = ''" aria-label="Close">&times;</button>
        </div>

        {{-- Dynamic region protected by wire:ignore from Livewire file-upload morphs --}}
        <div wire:ignore>
            {{-- KPI Strip --}}
            <div class="ccr-kpis">
                <div class="ccr-kpi">
                    <div class="ccr-kpi-label is-amber">Pending Requests</div>
                    <div class="ccr-kpi-val" x-show="!loading" x-text="stats.pending">0</div>
                    <div x-show="loading" class="ofi-ghost-bar" style="width:48px;height:26px;margin-top:6px;"></div>
                </div>
                <div class="ccr-kpi">
                    <div class="ccr-kpi-label is-red">Lost Copy Incidents ({{ date('Y') }})</div>
                    <div class="ccr-kpi-val is-red" x-show="!loading" x-text="stats.lost_this_year">0</div>
                    <div x-show="loading" class="ofi-ghost-bar" style="width:48px;height:26px;margin-top:6px;"></div>
                </div>
                <div class="ccr-kpi">
                    <div class="ccr-kpi-label is-blue">Active Soft-Copy Shares</div>
                    <div class="ccr-kpi-val is-blue" x-show="!loading" x-text="stats.active_soft">0</div>
                    <div x-show="loading" class="ofi-ghost-bar" style="width:48px;height:26px;margin-top:6px;"></div>
                </div>
                <div class="ccr-kpi">
                    <div class="ccr-kpi-label is-green">Issued / Completed</div>
                    <div class="ccr-kpi-val is-green" x-show="!loading" x-text="stats.completed_or_released">0</div>
                    <div x-show="loading" class="ofi-ghost-bar" style="width:48px;height:26px;margin-top:6px;"></div>
                </div>
            </div>

            {{-- Repeat-Loss ISO Alert Bar --}}
            <div x-show="!loading && repeatLoss.length > 0" x-cloak class="ccr-alert-bar">
                <span>
                    <i class="fa-solid fa-triangle-exclamation"></i> Repeat Lost-Document Alert ({{ date('Y') }}):
                </span>
                <template x-for="o in repeatLoss" :key="o.office_id">
                    <button
                        type="button"
                        class="ccr-alert-chip"
                        @click="officeFilter = String(o.office_id); reasonFilter = 'lost'"
                        x-text="(o.office_code || o.office_name) + ' (' + o.count + ' lost)'"
                    ></button>
                </template>
            </div>

            {{-- Filters Bar --}}
            <div class="ccr-filters">
                <input
                    type="text"
                    class="ccr-input"
                    x-model="search"
                    placeholder="Search Ref No., Doc No., requester, office…"
                    style="flex:1;min-width:210px;"
                >
                <select class="ccr-select" x-model="officeFilter">
                    <option value="">All Offices</option>
                    <template x-for="o in offices" :key="o.id">
                        <option :value="String(o.id)" x-text="(o.code ? o.code + ' — ' : '') + o.name"></option>
                    </template>
                </select>
                <select class="ccr-select" x-model="reasonFilter">
                    <option value="">All Reasons</option>
                    @foreach($reasonOptions as $val => $lbl)
                        <option value="{{ $val }}">{{ $lbl }}</option>
                    @endforeach
                </select>
                <select class="ccr-select" x-model="formatFilter">
                    <option value="">All Formats</option>
                    <option value="soft">Soft Copy</option>
                    <option value="hard">Hard Copy</option>
                </select>
                <select class="ccr-select" x-model="statusFilter">
                    <option value="">All Statuses</option>
                    <option value="pending">Pending Review</option>
                    <option value="released">Issued / Active</option>
                    <option value="completed">Received / Completed</option>
                    <option value="rejected">Rejected</option>
                    <option value="revoked">Revoked</option>
                    <option value="expired">Expired</option>
                </select>
                <button
                    type="button"
                    class="ccr-btn ccr-btn-sm"
                    x-show="search || officeFilter || reasonFilter || formatFilter || statusFilter"
                    x-cloak
                    @click="clearFilters()"
                >
                    &times; Clear
                </button>
            </div>

            {{-- Table Card --}}
            <div class="ccr-card">
                <div class="ccr-table-scroll">
                    <table class="ccr-table">
                        <thead>
                            <tr>
                                <th>Ref No. / Date</th>
                                <th>Requester &amp; Office</th>
                                <th>Document</th>
                                <th>Reason &amp; Details</th>
                                <th>Format</th>
                                <th>Date Given / By</th>
                                <th>Status &amp; Usage</th>
                                <th style="text-align:right;">Actions</th>
                            </tr>
                        </thead>

                        <tbody x-show="loading">
                            @for($i = 0; $i < 6; $i++)
                                <tr>
                                    <td><span class="ofi-ghost-bar" style="width:92px;height:13px;"></span></td>
                                    <td><span class="ofi-ghost-bar" style="width:130px;height:13px;"></span></td>
                                    <td><span class="ofi-ghost-bar" style="width:160px;height:13px;"></span></td>
                                    <td><span class="ofi-ghost-bar" style="width:140px;height:13px;"></span></td>
                                    <td><span class="ofi-ghost-bar" style="width:68px;height:13px;"></span></td>
                                    <td><span class="ofi-ghost-bar" style="width:96px;height:13px;"></span></td>
                                    <td><span class="ofi-ghost-bar" style="width:80px;height:13px;"></span></td>
                                    <td style="text-align:right;"><span class="ofi-ghost-bar" style="width:110px;height:24px;display:inline-block;"></span></td>
                                </tr>
                            @endfor
                        </tbody>

                        <tbody x-show="!loading && filtered.length < 1" x-cloak>
                            <tr>
                                <td colspan="8" style="padding:40px 16px;text-align:center;" class="ccr-muted">
                                    No controlled copy requests match the current filters.
                                </td>
                            </tr>
                        </tbody>

                        <tbody x-show="!loading && filtered.length > 0" x-cloak>
                            <template x-for="r in filtered" :key="r.id">
                                <tr>
                                    <td>
                                        <div class="ccr-ref-code" x-text="r.reference_no"></div>
                                        <div class="ccr-muted" style="margin-top:2px;" x-text="r.created_at"></div>
                                    </td>
                                    <td>
                                        <div class="ccr-doc-main" x-text="r.requested_by_name"></div>
                                        <div class="ccr-doc-sub" x-text="r.office_name || r.office_code"></div>
                                        <div class="ccr-muted" x-text="r.requested_by_email"></div>
                                    </td>
                                    <td style="max-width:240px;">
                                        <div class="ccr-doc-main" x-text="r.document_no + ' (Rev ' + r.revision_no + ')'"></div>
                                        <div class="ccr-doc-sub" x-text="r.document_title"></div>
                                    </td>
                                    <td style="max-width:220px;">
                                        <span
                                            class="ccr-pill"
                                            :class="r.reason === 'lost' ? 'ccr-pill-lost' : 'ccr-pill-neutral'"
                                            style="margin-bottom:4px;"
                                            x-text="r.reason_label"
                                        ></span>
                                        <div class="ccr-doc-sub" x-text="r.incident_details"></div>
                                        <a
                                            x-show="r.has_incident_attachment"
                                            :href="'/dcs/monitoring/copy-requests/' + r.id + '/incident'"
                                            target="_blank"
                                            class="ccr-attach-link"
                                        >
                                            <i class="fa-solid fa-paperclip"></i> <span x-text="r.incident_attachment_name || 'Incident Report'"></span>
                                        </a>
                                    </td>
                                    <td style="white-space:nowrap;">
                                        <span style="font-weight:700;" x-text="r.copy_format_label"></span>
                                        <div x-show="r.copy_format === 'soft' && r.status !== 'pending'" class="ccr-muted" style="margin-top:2px;">
                                            <span x-text="r.access_scope === 'office' ? 'Same Office' : 'Requester Only'"></span>
                                        </div>
                                        <div x-show="r.copy_format === 'hard' && r.hard_copy_no" class="ccr-muted" style="margin-top:2px;" x-text="r.hard_copy_no"></div>
                                    </td>
                                    <td style="white-space:nowrap;">
                                        <div x-show="r.released_at" style="font-weight:600;" x-text="r.released_at"></div>
                                        <div x-show="!r.released_at" class="ccr-muted">—</div>
                                        <div x-show="r.processed_by_name" class="ccr-muted" style="margin-top:2px;" x-text="'By: ' + r.processed_by_name"></div>
                                    </td>
                                    <td style="white-space:nowrap;">
                                        <span class="ccr-pill" :class="statusPillClass(r.effective_status)" x-text="r.status_label"></span>
                                        <div x-show="r.copy_format === 'soft' && r.status !== 'pending'" class="ccr-muted" style="margin-top:4px;">
                                            <span x-text="r.download_count + (r.max_downloads ? '/' + r.max_downloads : '') + ' dl'"></span>
                                            &middot;
                                            <span x-text="r.password_reveal_count + ' pwd views'"></span>
                                        </div>
                                        <div x-show="r.copy_format === 'hard' && r.received_at" class="ccr-note-ok" style="margin-top:4px;" x-text="'Rcvd: ' + r.received_at"></div>
                                    </td>
                                    <td style="text-align:right;white-space:nowrap;">
                                        <div style="display:inline-flex;align-items:center;gap:6px;flex-wrap:nowrap;justify-content:flex-end;">
                                            <template x-if="r.effective_status === 'pending'">
                                                <div style="display:inline-flex;align-items:center;gap:6px;flex-wrap:nowrap;">
                                                    <button type="button" x-show="r.copy_format === 'soft' && r.has_pdf_scan" @click="openSoftApprove(r)" class="ccr-btn ccr-btn-sm ccr-btn-blue" title="Approve as password-protected Soft Copy">Approve Soft Copy</button>
                                                    <button type="button" x-show="r.copy_format === 'hard'" @click="openHardApprove(r)" class="ccr-btn ccr-btn-sm ccr-btn-green" title="Approve & release Hard Copy">Approve Hard Copy</button>
                                                    <button type="button" @click="openReject(r)" class="ccr-btn ccr-btn-sm ccr-btn-danger-outline">Reject</button>
                                                </div>
                                            </template>
                                            <button type="button" @click="openAudit(r)" class="ccr-btn ccr-btn-sm">
                                                <i class="fa-solid fa-clock-rotate-left"></i> Audit
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    {{-- Modal 1: Approve Soft Copy (teleported to <body> above header & sidenav) --}}
    <template x-teleport="body">
        <div x-show="softModal.open" x-cloak class="ccr-backdrop" @keydown.escape.window="softModal.open = false">
        <div class="ccr-modal" @click.outside="softModal.open = false">
            <div class="ccr-modal-head">
                <div>
                    <h3>Approve Password-Protected Soft Copy</h3>
                    <p><strong x-text="softModal.req?.reference_no"></strong> &middot; <span x-text="softModal.req?.document_no"></span> &middot; <strong x-text="softModal.req?.requested_by_name"></strong> (<span x-text="softModal.req?.office_code || softModal.req?.office_name"></span>)</p>
                </div>
                <button type="button" class="ccr-modal-close" @click="softModal.open = false" aria-label="Close">&times;</button>
            </div>

            <div class="ccr-modal-body">
                <div x-show="softModal.error" x-cloak class="ccr-toast is-err" style="margin:0;" x-text="softModal.error"></div>

                <div>
                    <label class="ccr-field-label">PDF Open Password (Encrypted)</label>
                    <div style="display:flex;gap:6px;flex-wrap:wrap;">
                        <input type="text" class="ccr-input" x-model="softModal.password" style="flex:1;min-width:190px;font-family:ui-monospace,monospace;font-weight:700;">
                        <button type="button" class="ccr-btn ccr-btn-sm" @click="fillClientFormatPwd()" title="First 7 chars of email + Office Code + Request Date">Client Format</button>
                        <button type="button" class="ccr-btn ccr-btn-sm ccr-btn-soft-blue" @click="fillRandomPwd()">Random</button>
                    </div>
                    <div class="ccr-muted" style="margin-top:4px;">Stored encrypted at rest. Every download also embeds a covert random leak-tracking fingerprint.</div>
                </div>

                <div class="ccr-grid-2">
                    <div>
                        <label class="ccr-field-label">Access Scope</label>
                        <select class="ccr-select" x-model="softModal.accessScope" style="width:100%;">
                            <option value="requester_only">Requesting User Only (Recommended)</option>
                            <option value="office">All Users in the Same Office</option>
                        </select>
                    </div>
                    <div>
                        <label class="ccr-field-label">Access Expiry</label>
                        <select class="ccr-select" x-model="softModal.expiryDays" style="width:100%;">
                            <option value="1">1 Day</option>
                            <option value="3">3 Days</option>
                            <option value="7">7 Days</option>
                            <option value="14">14 Days (Default)</option>
                            <option value="30">30 Days</option>
                            <option value="custom">Custom (Days)…</option>
                            <option value="">No Expiry (Manual Revoke)</option>
                        </select>
                        <input
                            x-show="softModal.expiryDays === 'custom'"
                            x-cloak
                            type="number"
                            min="1"
                            max="365"
                            class="ccr-input"
                            x-model="softModal.customExpiryDays"
                            placeholder="Enter days (e.g. 1)"
                            style="width:100%;margin-top:6px;"
                        >
                    </div>
                </div>

                <div class="ccr-grid-2" style="align-items:start;">
                    <div>
                        <label class="ccr-field-label">Max Downloads</label>
                        <select class="ccr-select" x-model="softModal.maxDownloads" style="width:100%;">
                            <option value="1">1 Download</option>
                            <option value="3">3 Downloads</option>
                            <option value="5">5 Downloads (Default)</option>
                            <option value="10">10 Downloads</option>
                            <option value="custom">Custom…</option>
                            <option value="">Unlimited until expiry</option>
                        </select>
                        <input
                            x-show="softModal.maxDownloads === 'custom'"
                            x-cloak
                            type="number"
                            min="1"
                            max="100"
                            class="ccr-input"
                            x-model="softModal.customMaxDownloads"
                            placeholder="Enter max downloads (e.g. 2)"
                            style="width:100%;margin-top:6px;"
                        >
                    </div>
                    <label style="display:flex;align-items:center;gap:8px;font-size:12.5px;font-weight:600;margin-top:26px;cursor:pointer;">
                        <input type="checkbox" x-model="softModal.allowPrint">
                        <span>Allow Printing (Editing always blocked)</span>
                    </label>
                </div>

                <div>
                    <label class="ccr-field-label">Admin Remarks (Optional)</label>
                    <textarea class="ccr-textarea" x-model="softModal.remarks" rows="2" placeholder="Optional note for the requesting office…" style="width:100%;"></textarea>
                </div>

                <div class="ccr-modal-foot">
                    <button type="button" class="ccr-btn" @click="softModal.open = false">Cancel</button>
                    <button type="button" class="ccr-btn ccr-btn-blue" @click="submitSoftApprove()" :disabled="softModal.saving">
                        <span x-show="!softModal.saving">Approve &amp; Share Soft Copy</span>
                        <span x-show="softModal.saving">Approving…</span>
                    </button>
                </div>
            </div>
        </div>
        </div>
    </template>

    {{-- Modal 2: Approve Hard Copy --}}
    <template x-teleport="body">
        <div x-show="hardModal.open" x-cloak class="ccr-backdrop" @keydown.escape.window="hardModal.open = false">
        <div class="ccr-modal is-sm" @click.outside="hardModal.open = false">
            <div class="ccr-modal-head">
                <div>
                    <h3>Approve &amp; Release Hard Copy</h3>
                    <p><strong x-text="hardModal.req?.reference_no"></strong> &middot; <span x-text="hardModal.req?.document_no"></span></p>
                </div>
                <button type="button" class="ccr-modal-close" @click="hardModal.open = false" aria-label="Close">&times;</button>
            </div>
            <div class="ccr-modal-body">
                <div x-show="hardModal.error" x-cloak class="ccr-toast is-err" style="margin:0;" x-text="hardModal.error"></div>
                <div>
                    <label class="ccr-field-label">Copy No. / Control Label</label>
                    <input type="text" class="ccr-input" x-model="hardModal.copyNo" placeholder="e.g., Copy #2 (Replacement)" style="width:100%;">
                </div>
                <div>
                    <label class="ccr-field-label">No. of Pages (Optional)</label>
                    <input type="number" min="1" class="ccr-input" x-model="hardModal.pages" style="width:100%;">
                </div>
                <div>
                    <label class="ccr-field-label">Pickup / Handover Remarks</label>
                    <textarea class="ccr-textarea" x-model="hardModal.remarks" rows="2" placeholder="e.g., Ready for pickup at RFIU Window 1" style="width:100%;"></textarea>
                </div>
                <div class="ccr-modal-foot">
                    <button type="button" class="ccr-btn" @click="hardModal.open = false">Cancel</button>
                    <button type="button" class="ccr-btn ccr-btn-green" @click="submitHardApprove()" :disabled="hardModal.saving">
                        <span x-show="!hardModal.saving">Approve &amp; Release</span>
                        <span x-show="hardModal.saving">Saving…</span>
                    </button>
                </div>
            </div>
        </div>
        </div>
    </template>

    {{-- Modal 3: Reject --}}
    <template x-teleport="body">
        <div x-show="rejectModal.open" x-cloak class="ccr-backdrop" @keydown.escape.window="rejectModal.open = false">
        <div class="ccr-modal is-sm" @click.outside="rejectModal.open = false">
            <div class="ccr-modal-head">
                <div>
                    <h3 style="color:#ef4444;">Reject Copy Request</h3>
                    <p><strong x-text="rejectModal.req?.reference_no"></strong> &middot; <span x-text="rejectModal.req?.document_no"></span></p>
                </div>
                <button type="button" class="ccr-modal-close" @click="rejectModal.open = false" aria-label="Close">&times;</button>
            </div>
            <div class="ccr-modal-body">
                <div x-show="rejectModal.error" x-cloak class="ccr-toast is-err" style="margin:0;" x-text="rejectModal.error"></div>
                <textarea class="ccr-textarea" x-model="rejectModal.remarks" rows="3" placeholder="Provide reason for rejection (sent to requesting office)…" style="width:100%;"></textarea>
                <div class="ccr-modal-foot">
                    <button type="button" class="ccr-btn" @click="rejectModal.open = false">Cancel</button>
                    <button type="button" class="ccr-btn ccr-btn-danger" @click="submitReject()" :disabled="rejectModal.saving">
                        <span x-show="!rejectModal.saving">Reject Request</span>
                        <span x-show="rejectModal.saving">Rejecting…</span>
                    </button>
                </div>
            </div>
        </div>
        </div>
    </template>

    {{-- Modal 4: Audit Trail & Soft-Copy Controls --}}
    <template x-teleport="body">
        <div x-show="auditModal.open" x-cloak class="ccr-backdrop" @keydown.escape.window="auditModal.open = false">
        <div class="ccr-modal is-lg" @click.outside="auditModal.open = false">
            <div class="ccr-modal-head">
                <div>
                    <h3>ISO Audit Trail &amp; Access Controls</h3>
                    <p x-text="(auditModal.req?.reference_no || '') + ' · ' + (auditModal.req?.document_no || '')"></p>
                </div>
                <button type="button" class="ccr-modal-close" @click="auditModal.open = false" aria-label="Close">&times;</button>
            </div>

            <div class="ccr-modal-body">
                {{-- Active Soft-Copy Management --}}
                <template x-if="auditModal.req && auditModal.req.copy_format === 'soft' && auditModal.req.effective_status === 'released'">
                    <div class="ccr-panel-box">
                        <div class="ccr-doc-main">Active Soft-Copy Controls</div>
                        <div style="display:flex;gap:8px;flex-wrap:wrap;">
                            <input type="text" class="ccr-input" x-model="auditModal.customPwd" placeholder="New password (leave blank for random)" style="flex:1;min-width:180px;">
                            <button type="button" class="ccr-btn ccr-btn-sm ccr-btn-soft-blue" @click="submitResetPwd()" :disabled="auditModal.saving">Reset Password</button>
                        </div>
                        <div style="display:flex;gap:8px;flex-wrap:wrap;">
                            <input type="text" class="ccr-input" x-model="auditModal.revokeReason" placeholder="Reason for revoking access…" style="flex:1;min-width:180px;">
                            <button type="button" class="ccr-btn ccr-btn-sm ccr-btn-danger" @click="submitRevoke()" :disabled="auditModal.saving">Revoke Access</button>
                        </div>
                    </div>
                </template>

                <div x-show="auditModal.loadingLogs" class="ccr-muted" style="padding:20px;text-align:center;">Loading audit timeline…</div>
                <div x-show="!auditModal.loadingLogs" style="display:flex;flex-direction:column;gap:10px;">
                    <template x-for="log in auditModal.logs" :key="log.id">
                        <div class="ccr-log-item">
                            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px;">
                                <span class="ccr-ref-code" style="font-size:12px;text-transform:uppercase;" x-text="log.action.replaceAll('_', ' ')"></span>
                                <span class="ccr-muted" x-text="log.created_at"></span>
                            </div>
                            <div class="ccr-doc-sub" style="margin-top:3px;">
                                <strong x-text="log.actor_name"></strong>
                                <span x-show="log.actor_office" x-text="' (' + log.actor_office + ')'"></span>
                                <span x-show="log.ip_address" class="ccr-muted" x-text="' · IP ' + log.ip_address"></span>
                            </div>
                            <div x-show="log.fingerprint_code" class="ccr-trace-badge">
                                Trace Code: <strong x-text="log.fingerprint_code"></strong>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
        </div>
        </div>
    </template>

    {{-- Modal 5: Forensic Leak Trace --}}
    <template x-teleport="body">
        <div x-show="traceModal.open" x-cloak class="ccr-backdrop" @keydown.escape.window="traceModal.open = false">
        <div class="ccr-modal" @click.outside="traceModal.open = false">
            <div class="ccr-modal-head">
                <div>
                    <h3><i class="fa-solid fa-magnifying-glass-chart" style="color:#ef4444;"></i> Trace Leaked Soft Copy</h3>
                    <p>Upload a suspected leaked PDF or enter the 8-character corner code (e.g. <code>9F4A-2C8E</code>).</p>
                </div>
                <button type="button" class="ccr-modal-close" @click="traceModal.open = false" aria-label="Close">&times;</button>
            </div>

            <div class="ccr-modal-body">
                <div x-show="traceModal.error" x-cloak class="ccr-toast is-err" style="margin:0;" x-text="traceModal.error"></div>

                <div>
                    <label class="ccr-field-label">Option A: Upload Suspected Leaked PDF</label>
                    <input x-ref="traceFileInput" type="file" wire:model="tracePdfFile" accept=".pdf" class="ccr-file-input">
                    <input type="text" class="ccr-input" x-model="traceModal.pdfPassword" placeholder="PDF password (optional, only if file is still locked)" style="width:100%;margin-top:6px;">
                </div>
                <div style="text-align:center;font-size:11px;font-weight:700;" class="ccr-muted">— OR —</div>
                <div>
                    <label class="ccr-field-label">Option B: Enter 8-Character Trace Micro-Code</label>
                    <input type="text" class="ccr-input" x-model="traceModal.manualCode" placeholder="e.g., 9F4A-2C8E" style="width:100%;font-family:ui-monospace,monospace;font-size:14px;text-transform:uppercase;">
                </div>

                <div class="ccr-modal-foot">
                    <button type="button" class="ccr-btn" @click="traceModal.open = false">Close</button>
                    <button type="button" class="ccr-btn ccr-btn-danger" @click="submitTrace()" :disabled="traceModal.running">
                        <span x-show="!traceModal.running">Run Forensic Trace</span>
                        <span x-show="traceModal.running">Tracing…</span>
                    </button>
                </div>

                {{-- Trace Result --}}
                <template x-if="traceModal.result && traceModal.result.found">
                    <div class="ccr-trace-match">
                        <div style="font-size:13px;font-weight:800;margin-bottom:6px;">
                            <i class="fa-solid fa-circle-check"></i> Match Identified (<span x-text="traceModal.result.matched_via"></span>)
                        </div>
                        <div style="font-size:12.5px;line-height:1.6;">
                            <div><strong>Trace Code:</strong> <code x-text="traceModal.result.fingerprint_code"></code></div>
                            <div><strong>Downloaded By:</strong> <span x-text="traceModal.result.actor_name"></span> (<span x-text="traceModal.result.actor_office"></span>)</div>
                            <div><strong>Timestamp:</strong> <span x-text="traceModal.result.downloaded_at"></span> <span x-show="traceModal.result.download_no" x-text="'(Download #' + traceModal.result.download_no + ')'"></span></div>
                            <div><strong>IP Address:</strong> <span x-text="traceModal.result.ip_address"></span></div>
                            <template x-if="traceModal.result.request">
                                <div style="margin-top:6px;padding-top:6px;border-top:1px solid rgba(248,113,113,0.4);">
                                    <div><strong>Request Ref:</strong> <span x-text="traceModal.result.request.reference_no"></span></div>
                                    <div><strong>Document:</strong> <span x-text="traceModal.result.request.document_no + ' (Rev ' + traceModal.result.request.revision_no + ') — ' + traceModal.result.request.document_title"></span></div>
                                    <div><strong>Reason:</strong> <span x-text="traceModal.result.request.reason_label"></span></div>
                                    <div x-show="traceModal.result.scan_url" style="margin-top:8px;">
                                        <a :href="traceModal.result.scan_url" target="_blank" class="ccr-btn ccr-btn-sm ccr-btn-blue">
                                            <i class="fa-solid fa-file-pdf"></i> View Master PDF to Confirm
                                        </a>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>
                <template x-if="traceModal.result && !traceModal.result.found">
                    <div class="ccr-trace-miss">
                        No matching DCS forensic fingerprint was found for that file or code.
                    </div>
                </template>
            </div>
        </div>
        </div>
    </template>
</div>
