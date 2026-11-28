@props([
    'show' => false,
    'contained' => false,
    'mode' => 'confirm', // 'popout' (click option to initiate immediately) or 'confirm' (radio selection + Confirm button)
    'target' => 'start',
    'requestorSequence' => null,
    'requestorOffice' => null,
    'controlNumber' => '',
    'wireClose' => 'closeRevisionResubmitModal',
    'wireConfirm' => 'confirmRevisionResubmit',
])

@if($show)
@php
    $canFastTrack = (!empty($requestorSequence) && (int) $requestorSequence > 1) || (empty($requestorSequence) && !empty($requestorOffice));
    $reqOfficeLabel = $requestorOffice ?: 'Revision Requestor';
@endphp

@if($contained)
<div class="dts-rev-resubmit-pane" style="position: absolute; top: 46px; left: 0; right: 0; bottom: 0; background: rgba(15, 23, 42, 0.52); backdrop-filter: blur(3px); z-index: 75; display: flex; align-items: center; justify-content: center; padding: 14px 16px;" wire:click="{{ $wireClose }}">
    <div style="background: #ffffff; width: 480px; max-width: 100%; border-radius: 14px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.25); border: 1px solid #e2e8f0; overflow: hidden; font-family: 'Inter', system-ui, sans-serif;" onclick="event.stopPropagation()">
@else
<div class="dts-rev-resubmit-backdrop" style="position: fixed; inset: 0; z-index: 10050; background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(4px); display: flex; align-items: center; justify-content: center; padding: 16px;" wire:click="{{ $wireClose }}">
    <div style="background: #ffffff; width: 100%; max-width: 480px; border-radius: 16px; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.2), 0 8px 10px -6px rgba(0,0,0,0.1); border: 1px solid #e2e8f0; overflow: hidden; font-family: 'Inter', system-ui, sans-serif;" onclick="event.stopPropagation()">
@endif
        <!-- Header -->
        <div style="padding: 16px 20px; background: #fffbeb; border-bottom: 1px solid #fde68a; display: flex; align-items: center; justify-content: space-between; gap: 12px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <div style="width: 36px; height: 36px; border-radius: 10px; background: #fef3c7; color: #d97706; border: 1px solid #fcd34d; display: flex; align-items: center; justify-content: center; font-size: 16px; flex-shrink: 0;">
                    <i class="fa-solid fa-route"></i>
                </div>
                <div>
                    <h3 style="margin: 0; font-size: 14.5px; font-weight: 700; color: #92400e;">
                        Revision Resubmission Path Selection
                    </h3>
                    <div style="font-size: 11.5px; color: #b45309; margin-top: 1px;">
                        @if($mode === 'popout')
                            Select an option below to immediately forward {{ $controlNumber ?: 'this revised document' }}
                        @else
                            Confirm resubmission routing for {{ $controlNumber ?: 'this revised document' }}
                        @endif
                    </div>
                </div>
            </div>
            <button type="button" wire:click="{{ $wireClose }}" style="background: transparent; border: none; color: #92400e; font-size: 20px; line-height: 1; width: 30px; height: 30px; border-radius: 8px; cursor: pointer; display: flex; align-items: center; justify-content: center;" title="Close">&times;</button>
        </div>

        <!-- Body -->
        <div style="padding: 18px 20px; display: flex; flex-direction: column; gap: 10px;">
            @if($mode === 'popout')
                <!-- Popout Action Cards (Click to Initiate Immediately) -->
                <button type="button"
                        wire:click="{{ $wireConfirm }}('start')"
                        wire:loading.attr="disabled"
                        style="width: 100%; text-align: left; padding: 12px 14px; border-radius: 10px; border: 1.5px solid #cbd5e1; background: #f8fafc; cursor: pointer; display: flex; align-items: center; justify-content: space-between; gap: 12px; transition: all 0.15s ease;"
                        onmouseover="this.style.borderColor='#2563eb'; this.style.background='#eff6ff';"
                        onmouseout="this.style.borderColor='#cbd5e1'; this.style.background='#f8fafc';">
                    <div style="display: flex; align-items: flex-start; gap: 10px;">
                        <div style="width: 30px; height: 30px; border-radius: 8px; background: #e2e8f0; color: #0f172a; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 12px; flex-shrink: 0; margin-top: 1px;">A</div>
                        <div>
                            <div style="font-size: 13px; font-weight: 700; color: #0f172a;">Option A: Standard Re-route (Return to Sequence 1)</div>
                            <div style="font-size: 11.5px; color: #64748b; margin-top: 2px; line-height: 1.4;">Document will start from Sequence 1 and circulate through all intervening offices again.</div>
                        </div>
                    </div>
                    <i class="fa-solid fa-paper-plane" style="color: #2563eb; font-size: 13px; flex-shrink: 0;"></i>
                </button>

                @if($canFastTrack)
                    <button type="button"
                            wire:click="{{ $wireConfirm }}('requestor')"
                            wire:loading.attr="disabled"
                            style="width: 100%; text-align: left; padding: 12px 14px; border-radius: 10px; border: 1.5px solid #93c5fd; background: #eff6ff; cursor: pointer; display: flex; align-items: center; justify-content: space-between; gap: 12px; transition: all 0.15s ease;"
                            onmouseover="this.style.borderColor='#1d4ed8'; this.style.background='#dbeafe';"
                            onmouseout="this.style.borderColor='#93c5fd'; this.style.background='#eff6ff';">
                        <div style="display: flex; align-items: flex-start; gap: 10px;">
                            <div style="width: 30px; height: 30px; border-radius: 8px; background: #2563eb; color: #ffffff; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 12px; flex-shrink: 0; margin-top: 1px;">B</div>
                            <div>
                                <div style="font-size: 13px; font-weight: 700; color: #1d4ed8;">Option B: Fast-Track to Revision Requestor</div>
                                <div style="font-size: 11.5px; color: #475569; margin-top: 2px; line-height: 1.4;">Bypass prior steps and send directly back to <strong>{{ $reqOfficeLabel }}</strong>.</div>
                            </div>
                        </div>
                        <i class="fa-solid fa-bolt" style="color: #2563eb; font-size: 14px; flex-shrink: 0;"></i>
                    </button>
                @endif
            @else
                <!-- Re-Confirmation Selection Mode -->
                <label style="display: flex; align-items: flex-start; gap: 10px; cursor: pointer; padding: 12px 14px; border-radius: 10px; border: 1.5px solid {{ $target === 'start' ? '#2563eb' : '#e2e8f0' }}; background: {{ $target === 'start' ? '#eff6ff' : '#f8fafc' }}; transition: all 0.15s ease;">
                    <input type="radio" wire:model.live="resubmitTarget" value="start" style="margin-top: 3px; accent-color: #2563eb;">
                    <div>
                        <div style="font-size: 13px; font-weight: 700; color: #0f172a;">Option A: Standard Re-route (Return to Sequence 1)</div>
                        <div style="font-size: 11.5px; color: #64748b; margin-top: 2px; line-height: 1.4;">Document will start from Sequence 1 and circulate through all intervening offices again.</div>
                    </div>
                </label>

                @if($canFastTrack)
                    <label style="display: flex; align-items: flex-start; gap: 10px; cursor: pointer; padding: 12px 14px; border-radius: 10px; border: 1.5px solid {{ $target === 'requestor' ? '#2563eb' : '#e2e8f0' }}; background: {{ $target === 'requestor' ? '#eff6ff' : '#f8fafc' }}; transition: all 0.15s ease;">
                        <input type="radio" wire:model.live="resubmitTarget" value="requestor" style="margin-top: 3px; accent-color: #2563eb;">
                        <div>
                            <div style="font-size: 13px; font-weight: 700; color: #2563eb;">Option B: Fast-Track to Revision Requestor</div>
                            <div style="font-size: 11.5px; color: #64748b; margin-top: 2px; line-height: 1.4;">Bypass prior steps and send directly back to <strong>{{ $reqOfficeLabel }}</strong>.</div>
                        </div>
                    </label>
                @endif
            @endif
        </div>

        <!-- Footer -->
        <div style="padding: 12px 20px; background: #f8fafc; border-top: 1px solid #e2e8f0; display: flex; align-items: center; justify-content: flex-end; gap: 8px;">
            <button type="button" wire:click="{{ $wireClose }}" style="padding: 7px 14px; border-radius: 8px; border: 1px solid #cbd5e1; background: #ffffff; color: #475569; font-size: 12.5px; font-weight: 600; cursor: pointer;">
                Cancel
            </button>
            @if($mode !== 'popout')
                <button type="button" wire:click="{{ $wireConfirm }}" wire:loading.attr="disabled" style="padding: 7px 16px; border-radius: 8px; border: none; background: #16a34a; color: #ffffff; font-size: 12.5px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px; box-shadow: 0 2px 6px rgba(22, 163, 74, 0.25);">
                    <i class="fa-solid fa-paper-plane"></i>
                    <span>Confirm &amp; Forward</span>
                </button>
            @endif
        </div>
    </div>
</div>
@endif
