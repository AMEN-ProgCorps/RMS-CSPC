{{--
  DCS PAGE: Office Controlled Copy Requests & Secure Soft-Copy Access
  FILE: resources/views/pages/dcs/office/copy-requests.blade.php
  DEBUG: DcsCopyRequestService::officeRequestsPayload / submitRequest / revealPassword / confirmHardCopyReceipt
--}}
<?php

use App\Helpers\OfficeIntakeHelper;
use App\Helpers\RegisterQueryHelper;
use App\Services\DcsCopyRequestService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts.dcs')] #[Title('CSPC - Document Control System')] class extends Component {
    use WithFileUploads;

    #[Url(as: 'doc')]
    public ?int $preselectDoc = null;

    public mixed $incidentAttachment = null;

    public function mount(): void
    {
        OfficeIntakeHelper::assertCanAccessIntake();

        if (RegisterQueryHelper::canBrowseAllOfficeIntake()) {
            $this->redirect(route('dcs.reports.copyRequests', absolute: false));
            return;
        }
    }

    /** @return array<string, mixed> */
    public function fetchPayload(): array
    {
        return DcsCopyRequestService::officeRequestsPayload();
    }

    /** @return array{ok: bool, message: string, payload?: array<string, mixed>} */
    public function submitCopyRequest(
        int $registrationId,
        string $reason,
        string $customReason,
        string $copyFormat,
        string $incidentDetails
    ): array {
        try {
            $allowUpload = \App\Services\DcsGovernanceService::isCopyRequestAttachmentUploadEnabled();
            if ($allowUpload && $this->incidentAttachment) {
                $this->validate([
                    'incidentAttachment' => 'file|max:5120|mimes:pdf,jpg,jpeg,png',
                ]);
            }

            DcsCopyRequestService::submitRequest([
                'registration_id' => $registrationId,
                'reason' => $reason,
                'custom_reason' => $customReason,
                'copy_format' => $copyFormat,
                'incident_details' => $incidentDetails,
                'incident_attachment' => $allowUpload ? $this->incidentAttachment : null,
            ]);

            $this->incidentAttachment = null;

            return [
                'ok' => true,
                'message' => 'Controlled copy request submitted to RFIU for approval.',
                'payload' => DcsCopyRequestService::officeRequestsPayload(),
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /** @return array{ok: bool, password?: string, message?: string, payload?: array<string, mixed>} */
    public function revealPassword(int $id): array
    {
        try {
            $pwd = DcsCopyRequestService::revealPassword($id);

            return [
                'ok' => true,
                'password' => $pwd,
                'payload' => DcsCopyRequestService::officeRequestsPayload(),
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /** @return array{ok: bool, message: string, payload?: array<string, mixed>} */
    public function confirmReceipt(int $id, string $remarks = ''): array
    {
        try {
            DcsCopyRequestService::confirmHardCopyReceipt($id, $remarks);

            return [
                'ok' => true,
                'message' => 'Hard copy receipt confirmed. Chain of custody is now complete.',
                'payload' => DcsCopyRequestService::officeRequestsPayload(),
            ];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    public function with(): array
    {
        return [
            'officeName' => auth()->user()?->details?->office?->office_name
                ?? auth()->user()?->details?->office?->office_code
                ?? 'Your office',
            'reasonOptions' => DcsCopyRequestService::reasonLabels(),
            'preselectDocId' => $this->preselectDoc,
            'allowAttachmentUpload' => \App\Services\DcsGovernanceService::isCopyRequestAttachmentUploadEnabled(),
        ];
    }
}; ?>

<div
    class="ofi-page"
    x-data="{
        loading: true,
        requests: [],
        eligibleDocs: [],
        counts: { total: 0, pending: 0, active: 0, completed: 0 },
        search: '',
        statusFilter: 'all',
        docSearch: '',
        docDropdownOpen: false,
        docLocked: false,
        showCreateModal: false,
        submitting: false,
        formError: '',
        formRegId: '',
        formReason: 'lost',
        formCustomReason: '',
        formFormat: 'soft',
        formDetails: '',
        toastMsg: '',
        toastType: 'success',

        // Password reveal modal state
        pwdModal: { open: false, refNo: '', docNo: '', password: '', copied: false, secondsLeft: 30, timer: null },

        // Hard-copy receipt confirmation modal
        receiptModal: { open: false, id: null, refNo: '', docNo: '', remarks: '', saving: false },

        pollTimer: null,

        async init() {
            try {
                const res = await $wire.fetchPayload();
                this.applyPayload(res);
                const pre = @js($preselectDocId);
                const preDoc = pre ? this.eligibleDocs.find(d => d.registration_id === Number(pre)) : null;
                if (preDoc) {
                    this.formRegId = String(preDoc.registration_id);
                    this.docLocked = true;
                    this.formFormat = preDoc.has_pdf ? 'soft' : 'hard';
                    this.showCreateModal = true;
                }
            } catch (e) {
                console.error('Failed to load copy requests:', e);
                this.notify('Could not load copy requests. Please refresh the page.', 'error');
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
            if (this.showCreateModal || this.pwdModal.open || this.receiptModal.open) return;
            try {
                const res = await $wire.fetchPayload();
                this.applyPayload(res);
            } catch (_) {}
        },

        applyPayload(res) {
            this.requests = Array.isArray(res?.requests) ? res.requests : [];
            this.eligibleDocs = Array.isArray(res?.eligible_documents) ? res.eligible_documents : [];
            this.counts = res?.counts || { total: 0, pending: 0, active: 0, completed: 0 };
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

        get closedCount() {
            return this.requests.filter(r => ['rejected', 'revoked', 'expired'].includes(r.effective_status)).length;
        },

        get filteredDocs() {
            const q = this.docSearch.trim().toLowerCase();
            if (!q) return this.eligibleDocs;
            return this.eligibleDocs.filter(d =>
                (d.doc_no || '').toLowerCase().includes(q) ||
                (d.doc_title || '').toLowerCase().includes(q)
            );
        },

        get selectedDocObj() {
            const id = Number(this.formRegId || 0);
            if (!id) return null;
            return this.eligibleDocs.find(d => d.registration_id === id) || null;
        },

        get filteredRequests() {
            const q = this.search.trim().toLowerCase();
            return this.requests.filter(r => {
                if (this.statusFilter !== 'all') {
                    if (this.statusFilter === 'active' && r.effective_status !== 'released') return false;
                    if (this.statusFilter === 'pending' && r.effective_status !== 'pending') return false;
                    if (this.statusFilter === 'completed' && r.effective_status !== 'completed') return false;
                    if (this.statusFilter === 'closed' && !['rejected', 'revoked', 'expired'].includes(r.effective_status)) return false;
                }
                if (!q) return true;
                return (r.reference_no || '').toLowerCase().includes(q)
                    || (r.document_no || '').toLowerCase().includes(q)
                    || (r.document_title || '').toLowerCase().includes(q)
                    || (r.requested_by_name || '').toLowerCase().includes(q);
            });
        },

        statusPillClass(status) {
            if (status === 'pending') return 'ccr-pill-pending';
            if (status === 'released') return 'ccr-pill-released';
            if (status === 'completed') return 'ccr-pill-completed';
            return 'ccr-pill-closed';
        },

        openCreate() {
            this.formError = '';
            this.docSearch = '';
            this.docDropdownOpen = false;
            this.docLocked = false;
            this.formRegId = '';
            this.formReason = 'lost';
            this.formCustomReason = '';
            this.formFormat = 'soft';
            this.formDetails = '';
            this.showCreateModal = true;
            try {
                const url = new URL(window.location.href);
                if (url.searchParams.has('doc')) {
                    url.searchParams.delete('doc');
                    window.history.replaceState({}, '', url.toString());
                }
            } catch (_) {}
        },

        selectDoc(doc) {
            this.formRegId = String(doc.registration_id);
            this.docSearch = '';
            this.docDropdownOpen = false;
            if (!doc.has_pdf && this.formFormat === 'soft') {
                this.formFormat = 'hard';
            }
        },

        clearSelectedDoc() {
            if (this.docLocked) return;
            this.formRegId = '';
            this.docSearch = '';
            this.docDropdownOpen = true;
        },

        async handleSubmit() {
            this.formError = '';
            if (!Number(this.formRegId || 0)) {
                this.formError = 'Please select a controlled document from your Masterlist.';
                return;
            }
            if (this.formReason === 'other' && this.formCustomReason.trim().length < 3) {
                this.formError = 'Please specify your reason when selecting Other Valid Reason.';
                return;
            }
            if (this.formFormat === 'soft' && this.selectedDocObj && !this.selectedDocObj.has_pdf) {
                this.formError = 'No digital PDF scan is attached to this document. Please choose Hard Copy instead.';
                return;
            }
            if (this.formDetails.trim().length < 5) {
                this.formError = 'Please provide a brief explanation / incident details.';
                return;
            }
            this.submitting = true;
            try {
                const res = await $wire.submitCopyRequest(
                    Number(this.formRegId),
                    this.formReason,
                    this.formCustomReason,
                    this.formFormat,
                    this.formDetails
                );
                if (res?.ok) {
                    if (res.payload) this.applyPayload(res.payload);
                    this.formRegId = '';
                    this.docLocked = false;
                    this.formReason = 'lost';
                    this.formCustomReason = '';
                    this.formFormat = 'soft';
                    this.formDetails = '';
                    if (this.$refs.incidentFileInput) this.$refs.incidentFileInput.value = '';
                    this.showCreateModal = false;
                    this.notify(res.message || 'Copy request submitted.');
                } else {
                    this.formError = res?.message || 'Failed to submit copy request.';
                }
            } catch (e) {
                this.formError = 'An unexpected error occurred while submitting.';
            } finally {
                this.submitting = false;
            }
        },

        async openRevealPassword(req) {
            try {
                const res = await $wire.revealPassword(req.id);
                if (!res?.ok) {
                    this.notify(res?.message || 'Unable to reveal password.', 'error');
                    return;
                }
                if (res.payload) this.applyPayload(res.payload);
                if (this.pwdModal.timer) clearInterval(this.pwdModal.timer);
                this.pwdModal = {
                    open: true,
                    refNo: req.reference_no,
                    docNo: req.document_no,
                    password: res.password,
                    copied: false,
                    secondsLeft: 30,
                    timer: null,
                };
                this.pwdModal.timer = setInterval(() => {
                    this.pwdModal.secondsLeft--;
                    if (this.pwdModal.secondsLeft <= 0) {
                        this.closePwdModal();
                    }
                }, 1000);
            } catch (e) {
                this.notify('Unable to reveal password.', 'error');
            }
        },

        closePwdModal() {
            if (this.pwdModal.timer) clearInterval(this.pwdModal.timer);
            this.pwdModal.open = false;
            this.pwdModal.password = '';
            this.pwdModal.timer = null;
        },

        async copyPwd() {
            try {
                await navigator.clipboard.writeText(this.pwdModal.password);
                this.pwdModal.copied = true;
                setTimeout(() => { this.pwdModal.copied = false; }, 2000);
            } catch (_) {}
        },

        openReceiptModal(req) {
            this.receiptModal = {
                open: true,
                id: req.id,
                refNo: req.reference_no,
                docNo: req.document_no,
                remarks: '',
                saving: false,
            };
        },

        async submitReceipt() {
            this.receiptModal.saving = true;
            try {
                const res = await $wire.confirmReceipt(this.receiptModal.id, this.receiptModal.remarks);
                if (res?.ok) {
                    if (res.payload) this.applyPayload(res.payload);
                    this.receiptModal.open = false;
                    this.notify(res.message || 'Receipt confirmed.');
                } else {
                    this.notify(res?.message || 'Failed to confirm receipt.', 'error');
                }
            } finally {
                this.receiptModal.saving = false;
            }
        }
    }"
>
    <div class="ofi-inner ofi-inner-wide">
        <div class="ofi-header">
            <div>
                <h1>Controlled Copy Requests</h1>
                <p>
                    Request replacement hard copies or password-protected soft copies for lost or damaged controlled documents held by <strong>{{ $officeName }}</strong>.
                </p>
            </div>
        </div>

        {{-- Toast Banner --}}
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

        {{-- Search Input --}}
        <div class="ofi-list-search">
            <label class="ofi-list-search-field" for="ccrOfficeSearch">
                <i class="fa-solid fa-magnifying-glass" aria-hidden="true"></i>
                <input
                    type="text"
                    id="ccrOfficeSearch"
                    class="ofi-list-search-input"
                    x-model="search"
                    placeholder="Search by Ref No., Document No., title, or requester…"
                    autocomplete="off"
                >
                <button
                    type="button"
                    class="ofi-list-search-clear"
                    x-show="search.trim() !== ''"
                    x-cloak
                    @click="search = ''"
                    title="Clear search"
                    aria-label="Clear search"
                >
                    <i class="fa-solid fa-xmark" aria-hidden="true"></i>
                </button>
            </label>
        </div>

        {{-- Native Office Intake Filter Pills + Primary Action Button --}}
        <div class="ofi-status-filter-row">
            <div class="ofi-status-filter-bar" role="tablist" aria-label="Filter copy requests by status">
                <button type="button" role="tab" class="ofi-status-filter-pill" :class="{ 'is-active': statusFilter === 'all' }" @click="statusFilter = 'all'">
                    <span>All</span>
                    <span class="ofi-status-filter-count" x-text="loading ? '…' : counts.total">…</span>
                </button>
                <button type="button" role="tab" class="ofi-status-filter-pill" :class="{ 'is-active': statusFilter === 'pending' }" @click="statusFilter = 'pending'">
                    <span>Pending</span>
                    <span class="ofi-status-filter-count" x-text="loading ? '…' : counts.pending">…</span>
                </button>
                <button type="button" role="tab" class="ofi-status-filter-pill" :class="{ 'is-active': statusFilter === 'active' }" @click="statusFilter = 'active'">
                    <span>Issued / Ready</span>
                    <span class="ofi-status-filter-count" x-text="loading ? '…' : counts.active">…</span>
                </button>
                <button type="button" role="tab" class="ofi-status-filter-pill" :class="{ 'is-active': statusFilter === 'completed' }" @click="statusFilter = 'completed'">
                    <span>Received</span>
                    <span class="ofi-status-filter-count" x-text="loading ? '…' : counts.completed">…</span>
                </button>
                <button type="button" role="tab" class="ofi-status-filter-pill" :class="{ 'is-active': statusFilter === 'closed' }" @click="statusFilter = 'closed'">
                    <span>Rejected / Expired</span>
                    <span class="ofi-status-filter-count" x-text="loading ? '…' : closedCount">…</span>
                </button>
            </div>
            <div class="ofi-header-actions ofi-filter-bar-actions">
                <button type="button" class="ofi-btn primary" @click="openCreate()">
                    <i class="fa-solid fa-plus" aria-hidden="true"></i>
                    <span>Request Replacement Copy</span>
                </button>
            </div>
        </div>

        {{-- Requests Table Card (wire:ignore protects Alpine <template x-for> from Livewire file-upload morphs) --}}
        <div class="ofi-card ofi-list-card" style="position:relative;" wire:ignore>
            <div class="ofi-doc-panel-head" style="margin:0;border-radius:12px 12px 0 0;">
                <h2>Copy Request History</h2>
                <span x-show="!loading" x-cloak x-text="filteredRequests.length + ' ' + (filteredRequests.length === 1 ? 'request' : 'requests')"></span>
                <span x-show="loading" class="ofi-ghost-bar ofi-ghost-on-navy" style="width:76px;height:12px;"></span>
            </div>

            <div class="ofi-doc-empty ofi-list-empty" x-show="!loading && filteredRequests.length < 1" x-cloak>
                <i class="fa-regular fa-copy" aria-hidden="true"></i>
                <div>
                    <strong>No copy requests found</strong>
                    <p>Lost or damaged a received controlled document? Click <strong>Request Replacement Copy</strong> above to submit an ISO-logged request to RFIU.</p>
                </div>
            </div>

            <div class="ofi-table-scroll" x-show="loading || filteredRequests.length > 0">
                <table class="ofi-table">
                    <thead>
                        <tr>
                            <th style="width:140px;">Ref No.</th>
                            <th>Document</th>
                            <th style="width:140px;">Reason</th>
                            <th style="width:110px;">Format</th>
                            <th style="width:140px;">Requested</th>
                            <th style="width:140px;text-align:center;">Status</th>
                            <th style="width:230px;text-align:right;">Access / Action</th>
                        </tr>
                    </thead>

                    @include('pages.dcs.office.partials.ofi-ghost-rows', [
                        'cols' => ['96px', '70%', '92px', '76px', '92px', '84px', '140px'],
                        'rows' => 5,
                    ])

                    <tbody x-show="!loading && filteredRequests.length > 0" x-cloak>
                        <template x-for="req in filteredRequests" :key="req.id">
                            <tr>
                                <td class="ofi-nowrap">
                                    <span class="ofi-doc-no-code" x-text="req.reference_no"></span>
                                    <div class="ccr-muted" style="margin-top:2px;" x-text="req.requested_by_name"></div>
                                </td>
                                <td>
                                    <div class="ccr-doc-main" x-text="req.document_no + ' (Rev ' + req.revision_no + ')'"></div>
                                    <div class="ccr-doc-sub" x-text="req.document_title"></div>
                                    <div x-show="req.admin_remarks" class="ccr-note-info">
                                        <strong>RFIU Note:</strong> <span x-text="req.admin_remarks"></span>
                                    </div>
                                    <div x-show="req.revoke_reason" class="ccr-note-danger">
                                        <strong>Revoked:</strong> <span x-text="req.revoke_reason"></span>
                                    </div>
                                </td>
                                <td>
                                    <span
                                        class="ccr-pill"
                                        :class="req.reason === 'lost' ? 'ccr-pill-lost' : 'ccr-pill-neutral'"
                                        x-text="req.reason_label"
                                    ></span>
                                </td>
                                <td class="ofi-nowrap">
                                    <span style="font-size:12px;font-weight:600;" x-text="req.copy_format_label"></span>
                                    <div x-show="req.copy_format === 'hard' && req.hard_copy_no" class="ccr-muted" x-text="req.hard_copy_no"></div>
                                    <div x-show="req.copy_format === 'soft' && req.status === 'released'" class="ccr-muted">
                                        <span x-text="req.download_count + (req.max_downloads ? '/' + req.max_downloads : '') + ' dl'"></span>
                                    </div>
                                </td>
                                <td class="ofi-nowrap ccr-muted">
                                    <div x-text="req.created_date_short"></div>
                                    <div x-show="req.released_at" class="ccr-note-ok" x-text="'Issued: ' + req.released_date_short"></div>
                                </td>
                                <td style="text-align:center;">
                                    <span class="ccr-pill" :class="statusPillClass(req.effective_status)" x-text="req.status_label"></span>
                                    <div x-show="req.copy_format === 'soft' && req.effective_status === 'released' && req.expires_at" class="ccr-muted" style="font-size:10.5px;margin-top:3px;" x-text="'Exp: ' + req.expires_at"></div>
                                </td>
                                <td style="text-align:right;">
                                    {{-- Approved Soft Copy Actions --}}
                                    <template x-if="req.copy_format === 'soft' && req.effective_status === 'released'">
                                        <div style="display:inline-flex;flex-direction:column;align-items:flex-end;gap:6px;">
                                            <template x-if="req.can_access_soft">
                                                <div style="display:inline-flex;gap:6px;flex-wrap:wrap;justify-content:flex-end;">
                                                    <button
                                                        type="button"
                                                        class="ccr-btn ccr-btn-sm"
                                                        @click="openRevealPassword(req)"
                                                        title="Reveal PDF open password (logged)"
                                                    >
                                                        <i class="fa-solid fa-key" aria-hidden="true"></i> Password
                                                    </button>
                                                    <a
                                                        :href="'/dcs/office/copy-requests/' + req.id + '/download'"
                                                        class="ccr-btn ccr-btn-sm ccr-btn-blue"
                                                        :style="(req.downloads_remaining !== null && req.downloads_remaining <= 0) ? 'opacity:0.45;pointer-events:none;' : ''"
                                                    >
                                                        <i class="fa-solid fa-file-shield" aria-hidden="true"></i> Download PDF
                                                    </a>
                                                </div>
                                            </template>
                                            <template x-if="!req.can_access_soft">
                                                <span class="ccr-muted" title="Restricted to the requesting user only">
                                                    <i class="fa-solid fa-lock" aria-hidden="true"></i> Requester only
                                                </span>
                                            </template>
                                        </div>
                                    </template>

                                    {{-- Released Hard Copy Receipt Confirmation --}}
                                    <template x-if="req.can_confirm_hard_receipt">
                                        <button
                                            type="button"
                                            class="ccr-btn ccr-btn-sm ccr-btn-green"
                                            @click="openReceiptModal(req)"
                                        >
                                            <i class="fa-solid fa-check-double" aria-hidden="true"></i> Confirm Receipt
                                        </button>
                                    </template>

                                    <template x-if="req.effective_status === 'completed'">
                                        <span class="ccr-note-ok" x-text="'Received ' + (req.received_at || '')"></span>
                                    </template>

                                    <template x-if="req.effective_status === 'pending'">
                                        <span class="ccr-muted">Awaiting RFIU</span>
                                    </template>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- Modal: Request Replacement Copy (teleported to <body> so it sits above header & sidenav) --}}
    <template x-teleport="body">
        <div
            x-show="showCreateModal"
            x-cloak
            class="ccr-backdrop"
            @keydown.escape.window="showCreateModal = false"
        >
            <div class="ccr-modal" @click.outside="showCreateModal = false">
                <div class="ccr-modal-head">
                    <div>
                        <h3>Request Replacement Controlled Copy</h3>
                        <p>ISO 9001:2015 Clause 7.5.3 — Only LATEST received documents are eligible.</p>
                    </div>
                    <button type="button" class="ccr-modal-close" @click="showCreateModal = false" aria-label="Close">&times;</button>
                </div>

                <form @submit.prevent="handleSubmit()" class="ccr-modal-body">
                    <div x-show="formError" x-cloak class="ccr-toast is-err" style="margin:0;" x-text="formError"></div>

                    {{-- Document Selector (Locked from Masterlist OR Searchable Single-Select Combobox) --}}
                    <div>
                        <label class="ccr-field-label">Controlled Document <span style="color:#ef4444;">*</span></label>

                        {{-- State A: Locked from Masterlist --}}
                        <template x-if="docLocked && selectedDocObj">
                            <div class="ccr-doc-selected is-locked">
                                <div style="min-width:0;">
                                    <div class="ccr-doc-main" x-text="(selectedDocObj.doc_no || '—') + ' (Rev ' + selectedDocObj.revise_no + ')'"></div>
                                    <div class="ccr-doc-sub" x-text="selectedDocObj.doc_title + (selectedDocObj.has_pdf ? '' : ' · Hard Copy Only')"></div>
                                </div>
                                <span class="ccr-lock-tag" title="Selected from Masterlist">
                                    <i class="fa-solid fa-lock" aria-hidden="true"></i> Locked
                                </span>
                            </div>
                        </template>

                        {{-- State B: Selected from Copy Requests page (unlocked, can change) --}}
                        <template x-if="!docLocked && selectedDocObj">
                            <div class="ccr-doc-selected">
                                <div style="min-width:0;">
                                    <div class="ccr-doc-main" x-text="(selectedDocObj.doc_no || '—') + ' (Rev ' + selectedDocObj.revise_no + ')'"></div>
                                    <div class="ccr-doc-sub" x-text="selectedDocObj.doc_title + (selectedDocObj.has_pdf ? '' : ' · Hard Copy Only')"></div>
                                </div>
                                <button type="button" class="ccr-btn ccr-btn-sm" @click="clearSelectedDoc()">Change</button>
                            </div>
                        </template>

                        {{-- State C: Searchable single-select combobox --}}
                        <template x-if="!selectedDocObj">
                            <div class="ccr-combo" @click.outside="docDropdownOpen = false">
                                <input
                                    type="text"
                                    class="ccr-input"
                                    x-model="docSearch"
                                    @focus="docDropdownOpen = true"
                                    @input="docDropdownOpen = true"
                                    placeholder="Search & select 1 received LATEST document (by Doc No. or title)…"
                                    autocomplete="off"
                                    style="width:100%;"
                                >
                                <div x-show="docDropdownOpen" x-cloak class="ccr-combo-list">
                                    <template x-if="filteredDocs.length < 1">
                                        <div class="ccr-combo-empty">No matching received LATEST documents found.</div>
                                    </template>
                                    <template x-for="doc in filteredDocs" :key="doc.registration_id">
                                        <button type="button" class="ccr-combo-item" @click="selectDoc(doc)">
                                            <span style="font-size:12.5px;font-weight:700;" x-text="(doc.doc_no || '—') + ' (Rev ' + doc.revise_no + ')' + (doc.has_pdf ? '' : ' [Hard Copy Only]')"></span>
                                            <span class="ccr-muted" x-text="doc.doc_title"></span>
                                        </button>
                                    </template>
                                </div>
                            </div>
                        </template>
                    </div>

                    {{-- Reason + Format --}}
                    <div class="ccr-grid-2">
                        <div>
                            <label class="ccr-field-label">Reason for Request <span style="color:#ef4444;">*</span></label>
                            <select class="ccr-select" x-model="formReason" style="width:100%;">
                                @foreach($reasonOptions as $val => $lbl)
                                    <option value="{{ $val }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="ccr-field-label">Requested Format <span style="color:#ef4444;">*</span></label>
                            <select class="ccr-select" x-model="formFormat" style="width:100%;">
                                <option value="soft">Soft Copy (Password-Protected PDF)</option>
                                <option value="hard">Hard Copy (Physical Pickup)</option>
                            </select>
                        </div>
                    </div>

                    {{-- Specify Reason when "Other Valid Reason" is selected --}}
                    <div x-show="formReason === 'other'" x-cloak>
                        <label class="ccr-field-label">Specify Reason <span style="color:#ef4444;">*</span></label>
                        <input
                            type="text"
                            class="ccr-input"
                            x-model="formCustomReason"
                            maxlength="255"
                            placeholder="e.g., Typhoon / flood water damage made the document wet or unreadable…"
                            style="width:100%;"
                        >
                    </div>

                    <div x-show="formFormat === 'soft' && selectedDocObj && !selectedDocObj.has_pdf" x-cloak class="ccr-warn-box">
                        <i class="fa-solid fa-triangle-exclamation"></i> This document has no digital PDF scan uploaded yet. Switch to <strong>Hard Copy</strong>.
                    </div>

                    {{-- Incident Details --}}
                    <div>
                        <label class="ccr-field-label">Incident Details / Justification <span style="color:#ef4444;">*</span></label>
                        <textarea
                            class="ccr-textarea"
                            x-model="formDetails"
                            rows="3"
                            placeholder="Briefly explain what happened to the original copy or why a replacement copy is needed…"
                            style="width:100%;resize:vertical;"
                        ></textarea>
                    </div>

                    @if($allowAttachmentUpload)
                        {{-- Optional Incident Report Upload (toggled in Admin Console → Settings) --}}
                        <div>
                            <label class="ccr-field-label">
                                Incident / Loss Report Attachment <span class="ccr-muted" style="font-weight:500;">(Optional · PDF/JPG/PNG, max 5MB)</span>
                            </label>
                            <input x-ref="incidentFileInput" type="file" wire:model="incidentAttachment" accept=".pdf,.jpg,.jpeg,.png" class="ccr-file-input">
                        </div>
                    @endif

                    <div class="ccr-modal-foot">
                        <button type="button" class="ccr-btn" @click="showCreateModal = false">Cancel</button>
                        <button type="submit" class="ccr-btn ccr-btn-blue" :disabled="submitting">
                            <span x-show="!submitting">Submit Request</span>
                            <span x-show="submitting">Submitting…</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </template>

    {{-- Modal: Reveal Soft-Copy Password --}}
    <template x-teleport="body">
        <div x-show="pwdModal.open" x-cloak class="ccr-backdrop">
            <div class="ccr-modal is-sm">
                <div class="ccr-modal-head">
                    <div>
                        <h3><i class="fa-solid fa-key" style="color:#3b82f6;"></i> Protected PDF Password</h3>
                        <p>Use this password to open <strong x-text="pwdModal.docNo"></strong> (<span x-text="pwdModal.refNo"></span>).</p>
                    </div>
                    <button type="button" class="ccr-modal-close" @click="closePwdModal()" aria-label="Close">&times;</button>
                </div>
                <div class="ccr-modal-body">
                    <div class="ccr-pwd-box">
                        <code class="ccr-pwd-code" x-text="pwdModal.password"></code>
                        <button type="button" class="ccr-btn ccr-btn-sm ccr-btn-blue" @click="copyPwd()">
                            <span x-text="pwdModal.copied ? 'Copied!' : 'Copy'">Copy</span>
                        </button>
                    </div>
                    <div style="display:flex;align-items:center;justify-content:space-between;" class="ccr-muted">
                        <span>This reveal has been logged for ISO audit.</span>
                        <span>Auto-hides in <strong x-text="pwdModal.secondsLeft + 's'"></strong></span>
                    </div>
                </div>
            </div>
        </div>
    </template>

    {{-- Modal: Confirm Hard-Copy Receipt --}}
    <template x-teleport="body">
        <div x-show="receiptModal.open" x-cloak class="ccr-backdrop">
            <div class="ccr-modal is-sm">
                <div class="ccr-modal-head">
                    <div>
                        <h3>Confirm Hard Copy Receipt</h3>
                        <p><strong x-text="receiptModal.docNo"></strong> (<span x-text="receiptModal.refNo"></span>)</p>
                    </div>
                    <button type="button" class="ccr-modal-close" @click="receiptModal.open = false" aria-label="Close">&times;</button>
                </div>
                <div class="ccr-modal-body">
                    <p style="margin:0;font-size:12.5px;" class="ccr-doc-sub">
                        Confirm that your office has physically received the replacement hard copy.
                    </p>
                    <textarea
                        class="ccr-textarea"
                        x-model="receiptModal.remarks"
                        rows="2"
                        placeholder="Optional receipt remarks (e.g., Received in good condition)…"
                        style="width:100%;"
                    ></textarea>
                    <div class="ccr-modal-foot">
                        <button type="button" class="ccr-btn" @click="receiptModal.open = false">Cancel</button>
                        <button type="button" class="ccr-btn ccr-btn-green" @click="submitReceipt()" :disabled="receiptModal.saving">
                            <span x-show="!receiptModal.saving">Confirm Received</span>
                            <span x-show="receiptModal.saving">Saving…</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </template>
</div>
