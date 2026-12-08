{{--
  DCS PARTIAL: Post-Registration / Controlled Date-Only Edit Workflow (ISO Audit)
  FILE: resources/views/pages/dcs/office/partials/date-edit-workflow.blade.php
  Expected vars: $dateEditType ('drf'|'dcn'), $dateEditId (int), $dateEditState (array), optional $dateEditInSidebar (bool)
--}}
@php
    $deType = strtolower((string) ($dateEditType ?? 'drf'));
    $deId = (int) ($dateEditId ?? 0);
    $de = is_array($dateEditState ?? null) ? $dateEditState : [];
    $deLabel = $deType === 'dcn' ? 'DCN Date' : 'DRF Date';
    $deStatus = (string) ($de['status'] ?? '');
    $inSidebar = ! empty($dateEditInSidebar);
    $currentDateNice = ! empty($de['currentDateYmd'])
        ? \App\Helpers\RegisterQueryHelper::formatSmartDate($de['currentDateYmd'])
        : '—';
@endphp

@if(session('status'))
    <div class="ofi-alert ok" role="status" style="background:#f0fdf4;border-color:#bbf7d0;color:#166534;">
        <i class="fa-solid fa-circle-check" aria-hidden="true"></i>
        <div class="ofi-alert-body">
            <strong>Updated</strong>
            <span>{{ session('status') }}</span>
        </div>
    </div>
@endif

@if($errors->has('reason') || $errors->has('note') || $errors->has('newDate'))
    <div class="ofi-alert err" role="alert">
        <i class="fa-solid fa-triangle-exclamation" aria-hidden="true"></i>
        <div class="ofi-alert-body">
            <strong>Please check your input</strong>
            <span>{{ $errors->first('reason') ?: ($errors->first('note') ?: $errors->first('newDate')) }}</span>
        </div>
    </div>
@endif

{{-- 1. Pending approval: Admin review card OR Office waiting banner --}}
@if($deStatus === 'pending')
    @if(! empty($de['canReview']))
        <div class="ofi-date-edit-card is-pending{{ $inSidebar ? ' is-sidebar' : '' }}" role="region" aria-label="Date edit approval">
            <div class="ofi-date-edit-head">
                <span class="ofi-date-edit-icon is-pending"><i class="fa-solid fa-calendar-day" aria-hidden="true"></i></span>
                <div class="ofi-date-edit-title">
                    <span class="ofi-de-pill is-pending">Pending Approval</span>
                    <strong>{{ $deLabel }} Edit Request</strong>
                    <span>Approving unlocks only the <b>{{ $deLabel }}</b> for a single-use correction.</span>
                </div>
            </div>

            <div class="ofi-de-kv-list">
                @if(! empty($de['requestedByName']))
                    <div class="ofi-de-kv">
                        <span class="ofi-de-kv-label">Requested by</span>
                        <span class="ofi-de-kv-val">{{ $de['requestedByName'] }}</span>
                    </div>
                @endif
                @if(! empty($de['requestedAt']))
                    <div class="ofi-de-kv">
                        <span class="ofi-de-kv-label">Requested on</span>
                        <span class="ofi-de-kv-val">{{ $de['requestedAt'] }}</span>
                    </div>
                @endif
                <div class="ofi-de-kv">
                    <span class="ofi-de-kv-label">Current {{ $deLabel }}</span>
                    <span class="ofi-de-kv-val">{{ $currentDateNice }}</span>
                </div>
            </div>

            <div class="ofi-date-edit-reason-box">
                <span class="ofi-date-edit-reason-lbl">Reason</span>
                <p>{{ $de['reason'] ?: '—' }}</p>
            </div>

            <div class="ofi-date-edit-actions">
                <form method="POST" action="{{ route('dcs.office.date-edit.approve', ['type' => $deType, 'id' => $deId], false) }}" style="flex:1;display:flex;">
                    @csrf
                    <button type="submit" class="ofi-de-btn ofi-de-btn-primary" style="width:100%;">
                        <i class="fa-solid fa-check"></i> Approve Date Edit
                    </button>
                </form>
                <button type="button" class="ofi-de-btn ofi-de-btn-secondary" onclick="const f=document.getElementById('ofiDateEditRejectForm'); if(f){ f.hidden=!f.hidden; if(!f.hidden){ const i=f.querySelector('textarea,input[name=note]'); if(i) i.focus(); } }">
                    <i class="fa-solid fa-xmark"></i> Reject
                </button>
            </div>

            <form method="POST" action="{{ route('dcs.office.date-edit.reject', ['type' => $deType, 'id' => $deId], false) }}" id="ofiDateEditRejectForm" hidden class="ofi-date-edit-subform">
                @csrf
                <label for="ofiRejectNote" class="ofi-date-edit-label">Reason for rejection <span class="ofi-req">*</span></label>
                <textarea id="ofiRejectNote" name="note" rows="2" required minlength="5" maxlength="1000" placeholder="Enter reason for declining this request" class="ofi-date-edit-textarea"></textarea>
                <div class="ofi-date-edit-footer">
                    <button type="button" class="ofi-de-btn ofi-de-btn-secondary" onclick="document.getElementById('ofiDateEditRejectForm').hidden = true;">Cancel</button>
                    <button type="submit" class="ofi-de-btn ofi-de-btn-danger">
                        <i class="fa-solid fa-xmark"></i> Confirm Reject
                    </button>
                </div>
            </form>
        </div>
    @else
        <div
            class="ofi-date-edit-card is-pending"
            role="status"
            wire:poll.3s
            x-data
            x-on:rms-notification-overlay-show.window="$wire.$refresh()"
        >
            <div class="ofi-date-edit-head">
                <span class="ofi-date-edit-icon is-pending"><i class="fa-solid fa-clock" aria-hidden="true"></i></span>
                <div class="ofi-date-edit-title">
                    <span class="ofi-de-pill is-pending">Pending Approval</span>
                    <strong>{{ $deLabel }} Edit Request Sent</strong>
                    <span>Waiting for DCS Admin / RFIU to approve your request.</span>
                </div>
            </div>
            <div class="ofi-date-edit-reason-box">
                <span class="ofi-date-edit-reason-lbl">Reason</span>
                <p>{{ $de['reason'] ?: '—' }}</p>
            </div>
        </div>
    @endif
@endif

{{-- 2. Approved: Inline Date-Only Editor --}}
@if($deStatus === 'approved' && ! empty($de['canApply']))
    <div class="ofi-date-edit-card is-approved" role="region" aria-label="Apply approved date edit">
        <div class="ofi-date-edit-head">
            <span class="ofi-date-edit-icon is-approved"><i class="fa-solid fa-calendar-check" aria-hidden="true"></i></span>
            <div class="ofi-date-edit-title">
                <span class="ofi-de-pill is-approved">Approved</span>
                <strong>Update {{ $deLabel }} Only</strong>
                <span>
                    Approved by DCS Admin{{ ! empty($de['reviewedByName']) ? ' (' . $de['reviewedByName'] . ')' : '' }}{{ ! empty($de['reviewedAt']) ? ' on ' . $de['reviewedAt'] : '' }}.
                    Save the corrected {{ $deLabel }} below — the controlled record will sync automatically and re-lock for reprinting.
                </span>
            </div>
        </div>
        <form method="POST" action="{{ route('dcs.office.date-edit.apply', ['type' => $deType, 'id' => $deId], false) }}" class="ofi-date-edit-subform">
            @csrf
            <div class="ofi-date-edit-inline" style="align-items:flex-end;">
                <div>
                    <label for="ofiApprovedNewDate" class="ofi-date-edit-label">Corrected {{ $deLabel }} <span class="ofi-req">*</span></label>
                    <input
                        type="date"
                        id="ofiApprovedNewDate"
                        name="newDate"
                        required
                        value="{{ old('newDate', $de['currentDateYmd'] ?? '') }}"
                        class="ofi-date-edit-input"
                        style="min-width:190px;"
                    >
                </div>
                <button type="submit" class="ofi-de-btn ofi-de-btn-primary">
                    <i class="fa-solid fa-floppy-disk"></i> Save Corrected Date
                </button>
            </div>
        </form>
    </div>
@endif

{{-- 3. Rejected notice --}}
@if($deStatus === 'rejected')
    <div class="ofi-alert err" role="status">
        <i class="fa-solid fa-circle-xmark" aria-hidden="true"></i>
        <div class="ofi-alert-body">
            <strong>{{ $deLabel }} edit request declined by DCS Admin</strong>
            <span>{{ $de['reviewNote'] ?: 'Your previous date edit request was declined.' }}</span>
        </div>
    </div>
@endif

{{-- 4. Inline Date Edit Request Form (Reason only, toggled from toolbar button) --}}
@if(! empty($de['canRequest']))
    <div class="ofi-date-edit-card is-request" id="ofiDateEditRequestPanel" @unless($errors->has('reason')) hidden @endunless>
        <div class="ofi-date-edit-head">
            <span class="ofi-date-edit-icon is-request"><i class="fa-solid fa-calendar-day" aria-hidden="true"></i></span>
            <div class="ofi-date-edit-title">
                <strong>Request {{ $deLabel }} Edit Approval</strong>
                <span>This form is already controlled. State your reason below so DCS Admin can approve a one-time {{ $deLabel }} correction.</span>
            </div>
        </div>
        <form method="POST" action="{{ route('dcs.office.date-edit.request', ['type' => $deType, 'id' => $deId], false) }}" class="ofi-date-edit-subform">
            @csrf
            <label for="ofiReqDateReason" class="ofi-date-edit-label">Reason <span class="ofi-req">*</span></label>
            <textarea
                id="ofiReqDateReason"
                name="reason"
                rows="2"
                required
                minlength="5"
                maxlength="1000"
                placeholder="Enter reason for requesting a date edit"
                class="ofi-date-edit-textarea"
            >{{ old('reason') }}</textarea>
            <div class="ofi-date-edit-footer">
                <button type="button" class="ofi-de-btn ofi-de-btn-secondary" onclick="document.getElementById('ofiDateEditRequestPanel').hidden = true;">Cancel</button>
                <button type="submit" class="ofi-de-btn ofi-de-btn-primary">
                    <i class="fa-solid fa-paper-plane"></i> Submit Request
                </button>
            </div>
        </form>
    </div>
@endif

<style>
.ofi-btn-date-edit {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 8px 14px;
    border-radius: 8px;
    border: 1px solid #fcd34d;
    background: #fffbeb;
    color: #92400e;
    font-family: inherit;
    font-size: 0.84rem;
    font-weight: 600;
    line-height: 1.2;
    cursor: pointer;
    text-decoration: none;
    transition: background-color 0.14s ease, border-color 0.14s ease, color 0.14s ease, box-shadow 0.14s ease;
}
.ofi-btn-date-edit:hover {
    background: #fef3c7;
    border-color: #f59e0b;
    color: #78350f;
    box-shadow: 0 2px 6px rgba(217, 119, 6, 0.14);
}
.ofi-btn-date-edit i {
    color: #d97706;
    font-size: 0.84rem;
}

.ofi-btn-duplicate-sy {
    display: inline-flex;
    align-items: center;
    gap: 7px;
    padding: 8px 14px;
    border-radius: 8px;
    border: 1px solid #93c5fd;
    background: #eff6ff;
    color: #1d4ed8;
    font-family: inherit;
    font-size: 0.84rem;
    font-weight: 600;
    line-height: 1.2;
    cursor: pointer;
    text-decoration: none;
    transition: background-color 0.14s ease, border-color 0.14s ease, color 0.14s ease, box-shadow 0.14s ease;
}
.ofi-btn-duplicate-sy:hover {
    background: #dbeafe;
    border-color: #3b82f6;
    color: #1e40af;
    box-shadow: 0 2px 6px rgba(37, 99, 235, 0.14);
}
.ofi-btn-duplicate-sy i {
    color: #2563eb;
    font-size: 0.84rem;
}

.ofi-de-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 7px;
    padding: 9px 15px;
    border-radius: 8px;
    border: 1px solid transparent;
    font-family: inherit;
    font-size: 0.84rem;
    font-weight: 600;
    line-height: 1.2;
    cursor: pointer;
    text-decoration: none;
    transition: background-color 0.14s ease, border-color 0.14s ease, color 0.14s ease, box-shadow 0.14s ease;
}
.ofi-de-btn-primary {
    background: #0d2a7a;
    border-color: #0d2a7a;
    color: #ffffff;
}
.ofi-de-btn-primary:hover {
    background: #0a205e;
    border-color: #0a205e;
    box-shadow: 0 3px 10px rgba(13, 42, 122, 0.22);
}
.ofi-de-btn-secondary {
    background: #ffffff;
    border-color: #cbd5e1;
    color: #334155;
}
.ofi-de-btn-secondary:hover {
    background: #f8fafc;
    border-color: #94a3b8;
    color: #0f172a;
}
.ofi-de-btn-danger {
    background: #dc2626;
    border-color: #dc2626;
    color: #ffffff;
}
.ofi-de-btn-danger:hover {
    background: #b91c1c;
    border-color: #b91c1c;
}

.ofi-date-edit-card {
    margin: 0 0 14px;
    padding: 16px 18px;
    border-radius: 12px;
    border: 1px solid #dbe4f0;
    border-left: 4px solid #0d2a7a;
    background: #ffffff;
    box-shadow: 0 4px 14px rgba(15, 23, 42, 0.05);
}
.ofi-date-edit-card.is-sidebar {
    margin: 12px 0 0;
    padding: 15px;
    box-shadow: none;
}
.ofi-date-edit-card.is-pending {
    border-color: #fde68a;
    border-left-color: #d97706;
    background: #fffdf5;
    color: #78350f;
}
.ofi-date-edit-card.is-approved {
    border-color: #bbf7d0;
    border-left-color: #16a34a;
    background: #f6fef9;
    color: #14532d;
}
.ofi-date-edit-card.is-request {
    border-color: #cbd5e1;
    border-left-color: #0d2a7a;
    background: #ffffff;
    color: #0f172a;
}

.ofi-date-edit-head {
    display: flex;
    align-items: flex-start;
    gap: 11px;
}
.ofi-date-edit-icon {
    width: 34px;
    height: 34px;
    border-radius: 9px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 0.92rem;
    flex-shrink: 0;
}
.ofi-date-edit-icon.is-request {
    background: #eff6ff;
    color: #0d2a7a;
    border: 1px solid #dbeafe;
}
.ofi-date-edit-icon.is-pending {
    background: #fef3c7;
    color: #d97706;
    border: 1px solid #fde68a;
}
.ofi-date-edit-icon.is-approved {
    background: #dcfce7;
    color: #15803d;
    border: 1px solid #bbf7d0;
}
.ofi-de-pill {
    display: inline-flex;
    align-items: center;
    padding: 2px 8px;
    margin-bottom: 4px;
    border-radius: 999px;
    font-size: 0.68rem;
    font-weight: 700;
    letter-spacing: 0.03em;
    text-transform: uppercase;
}
.ofi-de-pill.is-pending {
    background: #fef3c7;
    color: #b45309;
    border: 1px solid #fcd34d;
}
.ofi-de-pill.is-approved {
    background: #dcfce7;
    color: #15803d;
    border: 1px solid #86efac;
}
.ofi-date-edit-title {
    min-width: 0;
    flex: 1;
}
.ofi-date-edit-title > strong {
    display: block;
    font-size: 0.92rem;
    font-weight: 700;
    color: #0f172a;
    line-height: 1.3;
}
.ofi-date-edit-title > span:not(.ofi-de-pill) {
    display: block;
    margin-top: 3px;
    font-size: 0.8rem;
    color: #475569;
    line-height: 1.45;
}
.ofi-date-edit-title > span b {
    font-weight: 700;
    color: #0f172a;
}

.ofi-de-kv-list {
    margin-top: 12px;
    padding: 10px 12px;
    border-radius: 9px;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    display: flex;
    flex-direction: column;
    gap: 6px;
}
.ofi-de-kv {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    gap: 10px;
    font-size: 0.8rem;
}
.ofi-de-kv-label {
    color: #64748b;
    font-weight: 500;
    flex-shrink: 0;
}
.ofi-de-kv-val {
    color: #0f172a;
    font-weight: 600;
    text-align: right;
}

.ofi-date-edit-reason-box {
    margin-top: 10px;
    padding: 10px 12px;
    border-radius: 9px;
    background: #ffffff;
    border: 1px solid #fde68a;
}
.ofi-date-edit-reason-lbl {
    display: block;
    font-size: 0.69rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.04em;
    color: #b45309;
    margin-bottom: 3px;
}
.ofi-date-edit-reason-box p {
    margin: 0;
    font-size: 0.84rem;
    color: #0f172a;
    line-height: 1.45;
    white-space: pre-wrap;
}

.ofi-date-edit-actions {
    margin-top: 14px;
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}
.ofi-date-edit-subform {
    margin-top: 14px;
    padding-top: 12px;
    border-top: 1px solid #e2e8f0;
}
.ofi-date-edit-label {
    display: block;
    font-size: 0.74rem;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.03em;
    color: #475569;
    margin-bottom: 6px;
}
.ofi-date-edit-input,
.ofi-date-edit-textarea {
    width: 100%;
    box-sizing: border-box;
    padding: 9px 12px;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    background: #ffffff;
    color: #0f172a;
    font-family: inherit;
    font-size: 0.85rem;
    line-height: 1.45;
    transition: border-color 0.14s ease, box-shadow 0.14s ease;
}
.ofi-date-edit-textarea {
    resize: vertical;
    min-height: 64px;
}
.ofi-date-edit-input:focus,
.ofi-date-edit-textarea:focus {
    outline: none;
    border-color: #2563eb;
    box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.12);
}
.ofi-date-edit-inline {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
    align-items: center;
}
.ofi-date-edit-footer {
    margin-top: 10px;
    display: flex;
    justify-content: flex-end;
    gap: 8px;
}

[data-theme="dark"] .ofi-btn-date-edit {
    background: rgba(180, 83, 9, 0.2);
    border-color: rgba(245, 158, 11, 0.45);
    color: #fde68a;
}
[data-theme="dark"] .ofi-btn-duplicate-sy {
    background: rgba(37, 99, 235, 0.2);
    border-color: rgba(96, 165, 250, 0.45);
    color: #93c5fd;
}
[data-theme="dark"] .ofi-date-edit-card {
    background: #0f172a;
    border-color: #334155;
    color: #f1f5f9;
}
[data-theme="dark"] .ofi-date-edit-title > strong,
[data-theme="dark"] .ofi-de-kv-val,
[data-theme="dark"] .ofi-date-edit-reason-box p {
    color: #f1f5f9;
}
[data-theme="dark"] .ofi-de-kv-list,
[data-theme="dark"] .ofi-date-edit-reason-box {
    background: #1e293b;
    border-color: #334155;
}
[data-theme="dark"] .ofi-date-edit-input,
[data-theme="dark"] .ofi-date-edit-textarea,
[data-theme="dark"] .ofi-de-btn-secondary {
    background: #1e293b;
    border-color: #334155;
    color: #f1f5f9;
}
</style>
