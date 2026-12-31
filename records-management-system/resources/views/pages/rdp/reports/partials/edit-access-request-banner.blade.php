{{-- Shared Edit Access Request Banner & Inline Form for RDP & DTS Modals --}}
@php
    $reqAction = $requestSubmitAction ?? 'submitRecordEditRequest';
    $canPermanentEdit = $hasPermanentEdit ?? false;
@endphp

@if($hasApprovedEditGrant)
    <div style="margin: 10px 0; padding: 9px 12px; border-radius: 8px; background: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46; font-size: 12px; display: flex; align-items: center; gap: 8px;">
        <i class="fa-solid fa-unlock-keyhole" style="color: #059669; font-size: 13px;"></i>
        <span><strong>One-Time Edit Access Approved:</strong> You may edit and save this record once. Saving will automatically re-lock it.</span>
    </div>
@elseif(!$canPermanentEdit)
    <div style="margin: 10px 0; padding: 10px 12px; border-radius: 8px; background: #f8fafc; border: 1px solid #e2e8f0; display: flex; flex-direction: column; gap: 8px;">
        @if($editRequestFeedback !== '')
            <div style="padding: 7px 10px; border-radius: 6px; font-size: 11.5px; font-weight: 600; background: {{ $editRequestFeedbackIsError ? '#fef2f2' : '#ecfdf5' }}; color: {{ $editRequestFeedbackIsError ? '#b91c1c' : '#065f46' }}; border: 1px solid {{ $editRequestFeedbackIsError ? '#fecaca' : '#a7f3d0' }};">
                {{ $editRequestFeedback }}
            </div>
        @endif

        @if($editRequestStatus === 'pending')
            <div style="display: flex; align-items: flex-start; gap: 8px; font-size: 12px; color: #92400e; background: #fffbeb; border: 1px solid #fcd34d; padding: 8px 10px; border-radius: 6px;">
                <i class="fa-solid fa-clock" style="margin-top: 2px; color: #d97706;"></i>
                <div>
                    <strong>Edit Access Request Pending</strong>
                    <div style="font-size: 11px; margin-top: 2px; color: #78350f;">
                        @if($editRequestRoutedToAdmin)
                            Your office currently has no assigned Office Head. This request has been routed to <strong>System Administrators</strong> for approval.
                        @else
                            Waiting for your <strong>Office Head</strong> to review and approve your request.
                        @endif
                    </div>
                </div>
            </div>
        @elseif($showEditRequestForm)
            @if(!$userOfficeHasHead)
                <div style="padding: 6px 9px; border-radius: 6px; background: #fffbeb; border: 1px solid #fcd34d; color: #92400e; font-size: 11px; display: flex; align-items: center; gap: 6px;">
                    <i class="fa-solid fa-triangle-exclamation" style="color: #d97706;"></i>
                    <span>No Office Head is assigned to your office — this request will be routed to <strong>System Administrators</strong> as fallback.</span>
                </div>
            @endif
            <label style="font-size: 11.5px; font-weight: 700; color: #334155;">Reason for Edit Access Request <span style="color: #dc2626;">*</span></label>
            <textarea wire:model="editRequestReason" rows="2" placeholder="Briefly explain what needs to be corrected..." style="width: 100%; padding: 7px 10px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 12px; box-sizing: border-box; resize: vertical;"></textarea>
            <div style="display: flex; justify-content: flex-end; gap: 8px;">
                <button type="button" wire:click="cancelEditRequestForm" style="padding: 5px 11px; border-radius: 6px; border: 1px solid #cbd5e1; background: #fff; color: #475569; font-size: 11.5px; font-weight: 600; cursor: pointer;">Cancel</button>
                <button type="button" wire:click="{{ $reqAction }}" wire:loading.attr="disabled" style="padding: 5px 12px; border-radius: 6px; border: none; background: #0284c7; color: #fff; font-size: 11.5px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 5px;">
                    <i class="fa-solid fa-paper-plane" style="font-size: 10.5px;"></i> Submit Request
                </button>
            </div>
        @else
            <div style="display: flex; align-items: center; justify-content: space-between; gap: 10px; flex-wrap: wrap;">
                <div style="font-size: 11.5px; color: #475569; display: flex; align-items: center; gap: 6px;">
                    <i class="fa-solid fa-lock" style="color: #94a3b8;"></i>
                    <span>Editing is locked for your role. Need to correct this record?</span>
                </div>
                <button type="button" wire:click="openEditRequestForm" style="padding: 5px 11px; border-radius: 6px; border: 1px solid #0284c7; background: #eff6ff; color: #0369a1; font-size: 11.5px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 5px;">
                    <i class="fa-solid fa-key" style="font-size: 10.5px;"></i> Request Edit Access
                </button>
            </div>
        @endif
    </div>
@endif
