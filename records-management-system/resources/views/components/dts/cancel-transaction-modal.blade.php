@props([
    'wireConfirm' => 'confirmCancelAction',
    'errorMessage' => '',
])

<div
    x-data="{
        open: false,
        mode: 'cancel',
        transactionId: '',
        controlNumber: '',
        originOffice: '',
        reason: '',
        localError: '',
        submitting: false,
        openModal(detail) {
            this.mode = (detail && detail.mode) ? detail.mode : 'cancel';
            this.transactionId = (detail && detail.transactionId) ? detail.transactionId : '';
            this.controlNumber = (detail && detail.controlNumber) ? detail.controlNumber : '';
            this.originOffice = (detail && detail.originOffice) ? detail.originOffice : '';
            this.reason = '';
            this.localError = '';
            this.submitting = false;
            this.open = true;
        },
        closeModal() {
            if (this.submitting) return;
            this.open = false;
            this.reason = '';
            this.localError = '';
        },
        get isRevert() { return this.mode === 'revert'; },
        get isDelete() { return this.mode === 'delete'; },
        get isReturn() { return this.mode === 'return_for_cancel'; },
        get isCancel() { return this.mode === 'cancel'; },
        get isAmber() { return this.isRevert || this.isReturn; },
        get title() {
            if (this.isRevert) return 'Revert Forwarded Transaction';
            if (this.isDelete) return 'Delete Transaction';
            if (this.isReturn) return 'Return to Origin for Cancellation';
            return 'Cancel This Transaction';
        },
        get subtitle() {
            const cn = this.controlNumber || 'this transaction';
            if (this.isRevert) return 'Pull ' + cn + ' back to your Received Transactions';
            if (this.isDelete) return 'Remove ' + cn + ' before any other office receives it';
            if (this.isReturn) return 'Send ' + cn + ' back to ' + (this.originOffice || 'Originating Office') + ' for cancellation';
            return 'Permanently cancel ' + cn;
        },
        get confirmLabel() {
            if (this.isRevert) return 'Confirm Revert';
            if (this.isDelete) return 'Confirm Delete';
            if (this.isReturn) return 'Return to Origin';
            return 'Cancel This Transaction';
        },
        get iconClass() {
            if (this.isRevert) return 'fa-rotate-left';
            if (this.isDelete) return 'fa-trash-can';
            if (this.isReturn) return 'fa-arrow-rotate-left';
            return 'fa-ban';
        },
        get placeholder() {
            if (this.isRevert) return 'Optional remarks (e.g., sent wrong document, need to cancel)...';
            if (this.isDelete) return 'Optional remarks for deleting this transaction...';
            if (this.isReturn) return 'Explain why this transaction is being returned to the originating office for cancellation...';
            return 'Enter the reason for cancelling this transaction...';
        },
        async submitAction() {
            this.localError = '';
            if ((this.isCancel || this.isReturn) && !(this.reason || '').trim()) {
                this.localError = this.isReturn
                    ? 'Please provide a reason for returning this transaction for cancellation.'
                    : 'Please provide a reason for cancelling this transaction.';
                return;
            }
            this.submitting = true;
            try {
                await $wire.{{ $wireConfirm }}(this.mode, this.reason, this.transactionId);
            } finally {
                this.submitting = false;
            }
        }
    }"
    x-on:open-dts-cancel-modal.window="openModal($event.detail)"
    x-on:close-dts-cancel-modal.window="submitting = false; open = false; reason = ''; localError = '';"
    x-on:dts-cancel-modal-error.window="submitting = false; localError = ($event.detail && $event.detail.message) ? $event.detail.message : 'Action failed.';"
    x-on:keydown.escape.window="if (open) closeModal()"
    x-show="open"
    x-cloak
    style="display: none; position: fixed; inset: 0; z-index: 10060; background: rgba(15, 23, 42, 0.62); backdrop-filter: blur(4px); align-items: center; justify-content: center; padding: 16px;"
    :style="open ? 'display: flex;' : 'display: none;'"
    x-on:click="closeModal()"
>
    <div style="background: #ffffff; width: 100%; max-width: 470px; border-radius: 16px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.22), 0 8px 10px -6px rgba(0,0,0,0.12); border: 1px solid #e2e8f0; overflow: hidden; font-family: 'Inter', system-ui, sans-serif;" x-on:click.stop>
        <!-- Header -->
        <div
            style="padding: 16px 20px; display: flex; align-items: center; justify-content: space-between; gap: 12px;"
            :style="'background: ' + (isAmber ? '#fffbeb' : '#fef2f2') + '; border-bottom: 1px solid ' + (isAmber ? '#fde68a' : '#fecaca') + ';'"
        >
            <div style="display: flex; align-items: center; gap: 10px;">
                <div
                    style="width: 38px; height: 38px; border-radius: 10px; display: flex; align-items: center; justify-content: center; font-size: 16px; flex-shrink: 0;"
                    :style="'background: ' + (isAmber ? '#fef3c7' : '#fee2e2') + '; color: ' + (isAmber ? '#d97706' : '#dc2626') + '; border: 1px solid ' + (isAmber ? '#fcd34d' : '#fca5a5') + ';'"
                >
                    <i class="fa-solid" :class="iconClass"></i>
                </div>
                <div>
                    <h3 style="margin: 0; font-size: 15px; font-weight: 700;" :style="'color: ' + (isAmber ? '#92400e' : '#991b1b')" x-text="title"></h3>
                    <div style="font-size: 11.5px; margin-top: 2px;" :style="'color: ' + (isAmber ? '#b45309' : '#b91c1c')" x-text="subtitle"></div>
                </div>
            </div>
            <button type="button" x-on:click="closeModal()" style="background: transparent; border: none; font-size: 20px; line-height: 1; width: 30px; height: 30px; border-radius: 8px; cursor: pointer; display: flex; align-items: center; justify-content: center;" :style="'color: ' + (isAmber ? '#92400e' : '#991b1b')" title="Close">&times;</button>
        </div>

        <!-- Body -->
        <div style="padding: 18px 20px; display: flex; flex-direction: column; gap: 12px;">
            <template x-if="isRevert">
                <div style="padding: 12px 14px; border-radius: 10px; background: #fffbeb; border: 1px solid #fde68a; color: #78350f; font-size: 12.5px; line-height: 1.5;">
                    The destination office has not received this transaction yet. Reverting will recall it back to your <strong>Received Transactions</strong> page, where you can re-forward it or use <strong>Cancel This Transaction</strong>.
                </div>
            </template>

            <template x-if="isDelete">
                <div style="padding: 12px 14px; border-radius: 10px; background: #fef2f2; border: 1px solid #fecaca; color: #7f1d1d; font-size: 12.5px; line-height: 1.5;">
                    No other office has received this transaction yet. Deleting it will remove it from active DTS queues, scanners, and public tracking while preserving an archived audit record in the database.
                </div>
            </template>

            <template x-if="isReturn">
                <div style="padding: 12px 14px; border-radius: 10px; background: #fffbeb; border: 1px solid #fde68a; color: #78350f; font-size: 12.5px; line-height: 1.5;">
                    Because your office has already received this transaction, it can no longer be deleted or reverted. Returning it sends it back to <strong x-text="originOffice || 'the originating office'"></strong> so they can cancel it from their Received Transactions page.
                </div>
            </template>

            <template x-if="isCancel">
                <div style="padding: 12px 14px; border-radius: 10px; background: #fef2f2; border: 1px solid #fecaca; color: #7f1d1d; font-size: 12.5px; line-height: 1.5;">
                    <strong>Permanent Action:</strong> Cancelling this transaction marks it as <strong>Cancelled</strong> across DTS and public tracking. Once cancelled, it cannot be deleted, forwarded, edited, or restored to active.
                </div>
            </template>

            <div>
                <label style="display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px;">
                    <span x-text="isRevert ? 'Reason for Reverting' : (isDelete ? 'Reason for Deletion' : (isReturn ? 'Reason for Returning for Cancellation' : 'Reason for Cancellation'))"></span>
                    <span x-show="isRevert || isDelete" style="font-weight: 500; color: #94a3b8;">(Optional)</span>
                    <span x-show="isReturn || isCancel" style="color: #dc2626;">*</span>
                </label>
                <textarea
                    x-model="reason"
                    rows="3"
                    :placeholder="placeholder"
                    style="width: 100%; border-radius: 8px; border: 1px solid #cbd5e1; padding: 10px 12px; font-size: 13px; color: #0f172a; background: #ffffff; resize: vertical; box-sizing: border-box;"
                ></textarea>
            </div>

            <div x-show="localError" style="padding: 9px 12px; border-radius: 8px; background: #fef2f2; border: 1px solid #fca5a5; color: #b91c1c; font-size: 12px; font-weight: 600; display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-circle-exclamation"></i>
                <span x-text="localError"></span>
            </div>
        </div>

        <!-- Footer -->
        <div style="padding: 12px 20px; background: #f8fafc; border-top: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: flex-end; gap: 8px;">
            <button type="button" x-on:click="closeModal()" :disabled="submitting" style="padding: 8px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #ffffff; color: #475569; font-size: 12.5px; font-weight: 600; cursor: pointer;">
                Close
            </button>
            <button
                type="button"
                x-on:click="submitAction()"
                :disabled="submitting"
                style="padding: 8px 16px; border-radius: 8px; border: none; color: #ffffff; font-size: 12.5px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 2px 6px rgba(0, 0, 0, 0.16);"
                :style="'background: ' + (isAmber ? '#d97706' : '#dc2626') + '; opacity: ' + (submitting ? '0.7' : '1') + ';'"
            >
                <i class="fa-solid" :class="submitting ? 'fa-spinner fa-spin' : iconClass"></i>
                <span x-text="submitting ? 'Processing...' : confirmLabel"></span>
            </button>
        </div>
    </div>
</div>
