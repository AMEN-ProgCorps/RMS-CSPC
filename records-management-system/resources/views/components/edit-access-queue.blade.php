<?php

use App\Services\EditAccessRequestService;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new class extends Component {
    use WithPagination;

    public ?int $forcedOfficeId = null;
    public string $statusFilter = 'pending'; // 'pending' | 'approved' | 'consumed' | 'rejected' | 'all'
    public string $subsystemFilter = 'all';  // 'all' | 'rdp' | 'dts'
    public bool $onlyAdminFallback = false;
    public string $search = '';

    public ?int $reviewingRequestId = null;
    public string $reviewAction = ''; // 'approve' | 'reject'
    public string $reviewRemarks = '';

    public string $feedbackMessage = '';
    public bool $feedbackIsError = false;

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatusFilter(): void
    {
        $this->resetPage();
    }

    public function updatingSubsystemFilter(): void
    {
        $this->resetPage();
    }

    public function startReview(int $requestId, string $action): void
    {
        $this->reviewingRequestId = $requestId;
        $this->reviewAction = $action;
        $this->reviewRemarks = '';
        $this->feedbackMessage = '';
        $this->feedbackIsError = false;
    }

    public function cancelReview(): void
    {
        $this->reviewingRequestId = null;
        $this->reviewAction = '';
        $this->reviewRemarks = '';
    }

    public function confirmReview(): void
    {
        $user = Auth::user();
        if (!$user || !$this->reviewingRequestId) {
            return;
        }

        $res = $this->reviewAction === 'approve'
            ? EditAccessRequestService::approveRequest($this->reviewingRequestId, $user, $this->reviewRemarks)
            : EditAccessRequestService::rejectRequest($this->reviewingRequestId, $user, $this->reviewRemarks);

        $this->feedbackMessage = $res['message'];
        $this->feedbackIsError = !$res['ok'];
        $this->cancelReview();
    }

    public function quickApprove(int $requestId): void
    {
        $user = Auth::user();
        if (!$user) {
            return;
        }
        $res = EditAccessRequestService::approveRequest($requestId, $user, null);
        $this->feedbackMessage = $res['message'];
        $this->feedbackIsError = !$res['ok'];
    }

    public function with(): array
    {
        $user = Auth::user();
        $perms = $user?->permissions;
        $isAdmin = (bool) ($perms && (($perms->is_sadm ?? false) || ($perms->is_admin ?? false)));

        $baseFilters = [
            'status'              => $this->statusFilter,
            'subsystem'           => $this->subsystemFilter,
            'only_admin_fallback' => $this->onlyAdminFallback,
            'search'              => $this->search,
        ];
        if ($this->forcedOfficeId) {
            $baseFilters['office_id'] = $this->forcedOfficeId;
        }

        $hasTable = \Illuminate\Support\Facades\Schema::hasTable(EditAccessRequestService::TABLE);

        $requests = ($user && $hasTable)
            ? EditAccessRequestService::queryForReviewer($user, $baseFilters)->paginate(15)
            : collect();

        $pendingFilters = ['status' => 'pending'];
        if ($this->forcedOfficeId) {
            $pendingFilters['office_id'] = $this->forcedOfficeId;
        }

        $pendingCount = ($user && $hasTable)
            ? EditAccessRequestService::queryForReviewer($user, $pendingFilters)->count()
            : 0;

        return [
            'requests'     => $requests,
            'pendingCount' => $pendingCount,
            'isAdmin'      => $isAdmin,
            'isOfficeHead' => (bool) ($user?->isOfficeHead() ?? false),
        ];
    }
};
?>
<div style="display: flex; flex-direction: column; gap: 14px;">
    @if($feedbackMessage !== '')
        <div style="padding: 10px 14px; border-radius: 8px; font-size: 13px; font-weight: 600; background: {{ $feedbackIsError ? '#fef2f2' : '#ecfdf5' }}; color: {{ $feedbackIsError ? '#b91c1c' : '#065f46' }}; border: 1px solid {{ $feedbackIsError ? '#fecaca' : '#a7f3d0' }}; display: flex; align-items: center; justify-content: space-between;">
            <span>{{ $feedbackMessage }}</span>
            <button type="button" wire:click="$set('feedbackMessage', '')" style="background: none; border: none; color: inherit; cursor: pointer; font-size: 14px;">&times;</button>
        </div>
    @endif

    <!-- Filter Bar -->
    <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; background: #ffffff; padding: 12px 14px; border-radius: 10px; border: 1px solid #e2e8f0;">
        <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
            @foreach(['pending' => 'Pending', 'approved' => 'Approved', 'consumed' => 'Completed', 'rejected' => 'Rejected', 'all' => 'All'] as $key => $label)
                <button type="button" wire:click="$set('statusFilter', '{{ $key }}')" style="padding: 5px 11px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer; border: 1px solid {{ $statusFilter === $key ? '#0284c7' : '#cbd5e1' }}; background: {{ $statusFilter === $key ? '#0284c7' : '#f8fafc' }}; color: {{ $statusFilter === $key ? '#ffffff' : '#475569' }};">
                    {{ $label }}
                    @if($key === 'pending' && $pendingCount > 0)
                        <span style="margin-left: 4px; padding: 1px 6px; border-radius: 999px; font-size: 10.5px; background: {{ $statusFilter === 'pending' ? 'rgba(255,255,255,0.25)' : '#fef3c7' }}; color: {{ $statusFilter === 'pending' ? '#fff' : '#b45309' }};">{{ $pendingCount }}</span>
                    @endif
                </button>
            @endforeach
        </div>

        <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
            <select wire:model.live="subsystemFilter" style="padding: 6px 10px; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 12px; background: #fff;">
                <option value="all">All Subsystems</option>
                <option value="rdp">RDP Only</option>
                <option value="dts">DTS Only</option>
            </select>

            @if($isAdmin)
                <label style="display: inline-flex; align-items: center; gap: 5px; font-size: 12px; color: #92400e; background: #fffbeb; border: 1px solid #fcd34d; padding: 5px 9px; border-radius: 6px; cursor: pointer; font-weight: 600;">
                    <input type="checkbox" wire:model.live="onlyAdminFallback" style="accent-color: #d97706;">
                    <span>Admin Fallback Only</span>
                </label>
            @endif

            <input type="text" wire:model.live.debounce.250ms="search" placeholder="Search record, user, reason..." style="padding: 6px 10px; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 12px; min-width: 210px;">
        </div>
    </div>

    <!-- Requests Table -->
    <div style="background: #ffffff; border-radius: 10px; border: 1px solid #e2e8f0; overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse; font-size: 12.5px;">
            <thead>
                <tr style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; text-align: left; color: #475569; font-size: 11px; text-transform: uppercase;">
                    <th style="padding: 10px 12px;">Subsystem / Record</th>
                    <th style="padding: 10px 12px;">Requester &amp; Office</th>
                    <th style="padding: 10px 12px;">Reason</th>
                    <th style="padding: 10px 12px;">Status</th>
                    <th style="padding: 10px 12px; text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($requests as $req)
                    @php
                        $reqName = trim(($req->requester_first_name ?? '') . ' ' . ($req->requester_last_name ?? '')) ?: ($req->requester_username ?? 'User #' . $req->requester_id);
                        $revName = trim(($req->reviewer_first_name ?? '') . ' ' . ($req->reviewer_last_name ?? ''));
                        $statusStyles = [
                            'pending'  => 'background: #fef3c7; color: #b45309; border: 1px solid #fcd34d;',
                            'approved' => 'background: #dcfce7; color: #15803d; border: 1px solid #86efac;',
                            'consumed' => 'background: #e0f2fe; color: #0369a1; border: 1px solid #7dd3fc;',
                            'rejected' => 'background: #fee2e2; color: #b91c1c; border: 1px solid #fca5a5;',
                        ];
                    @endphp
                    <tr style="border-bottom: 1px solid #f1f5f9;" wire:key="ear-{{ $req->id }}">
                        <td style="padding: 10px 12px; vertical-align: top;">
                            <div style="display: flex; align-items: center; gap: 6px; margin-bottom: 3px;">
                                <span style="font-size: 10px; font-weight: 800; padding: 2px 6px; border-radius: 4px; background: {{ $req->subsystem === 'rdp' ? '#ede9fe' : '#e0f2fe' }}; color: {{ $req->subsystem === 'rdp' ? '#6d28d9' : '#0369a1' }};">
                                    {{ strtoupper($req->subsystem) }}
                                </span>
                                @if($req->routed_to_admin)
                                    <span style="font-size: 10px; font-weight: 700; padding: 2px 6px; border-radius: 4px; background: #fffbeb; color: #b45309; border: 1px solid #fcd34d;" title="Office had no active Office Head when requested">
                                        <i class="fa-solid fa-triangle-exclamation"></i> Admin Fallback
                                    </span>
                                @endif
                            </div>
                            <div style="font-weight: 700; color: #0f172a;">{{ $req->record_label ?: ('Record #' . $req->record_id) }}</div>
                            <div style="font-size: 11px; color: #64748b;">{{ $req->record_type }} · ID: {{ $req->record_id }}</div>
                        </td>
                        <td style="padding: 10px 12px; vertical-align: top;">
                            <div style="font-weight: 700; color: #0f172a;">{{ $reqName }}</div>
                            @if(!empty($req->requester_position))
                                <div style="font-size: 11px; color: #475569;">{{ $req->requester_position }}</div>
                            @endif
                            <div style="font-size: 11px; color: #64748b;">{{ $req->office_name ?: ($req->office_code ?: 'No Office') }}</div>
                        </td>
                        <td style="padding: 10px 12px; vertical-align: top; max-width: 320px;">
                            <div style="color: #334155; line-height: 1.4;">{{ $req->reason }}</div>
                            <div style="font-size: 10.5px; color: #94a3b8; margin-top: 4px;">
                                Requested {{ \Carbon\Carbon::parse($req->created_at)->diffForHumans() }}
                            </div>
                            @if(!empty($req->review_remarks))
                                <div style="font-size: 11px; color: #475569; margin-top: 4px; padding: 4px 7px; background: #f8fafc; border-radius: 4px; border: 1px solid #e2e8f0;">
                                    <strong>Remarks:</strong> {{ $req->review_remarks }}
                                </div>
                            @endif
                        </td>
                        <td style="padding: 10px 12px; vertical-align: top;">
                            <span style="display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; text-transform: capitalize; {{ $statusStyles[$req->status] ?? '' }}">
                                {{ $req->status === 'consumed' ? 'Used / Re-locked' : $req->status }}
                            </span>
                            @if($revName !== '')
                                <div style="font-size: 10.5px; color: #64748b; margin-top: 4px;">by {{ $revName }}</div>
                            @endif
                        </td>
                        <td style="padding: 10px 12px; vertical-align: top; text-align: right; white-space: nowrap;">
                            @if($req->status === 'pending')
                                @if($reviewingRequestId === (int) $req->id)
                                    <div style="display: flex; flex-direction: column; gap: 6px; min-width: 210px; text-align: left;">
                                        <input type="text" wire:model="reviewRemarks" placeholder="Optional remarks..." style="padding: 5px 8px; border-radius: 5px; border: 1px solid #cbd5e1; font-size: 11.5px;">
                                        <div style="display: flex; gap: 6px; justify-content: flex-end;">
                                            <button type="button" wire:click="cancelReview" style="padding: 4px 9px; border-radius: 5px; border: 1px solid #cbd5e1; background: #fff; color: #475569; font-size: 11px; cursor: pointer;">Cancel</button>
                                            <button type="button" wire:click="confirmReview" style="padding: 4px 10px; border-radius: 5px; border: none; background: {{ $reviewAction === 'approve' ? '#16a34a' : '#dc2626' }}; color: #fff; font-size: 11px; font-weight: 700; cursor: pointer;">
                                                Confirm {{ ucfirst($reviewAction) }}
                                            </button>
                                        </div>
                                    </div>
                                @else
                                    <div style="display: inline-flex; gap: 6px;">
                                        <button type="button" wire:click="startReview({{ $req->id }}, 'approve')" style="padding: 5px 10px; border-radius: 6px; border: 1px solid #86efac; background: #dcfce7; color: #15803d; font-size: 11.5px; font-weight: 700; cursor: pointer;">
                                            <i class="fa-solid fa-check"></i> Approve
                                        </button>
                                        <button type="button" wire:click="startReview({{ $req->id }}, 'reject')" style="padding: 5px 10px; border-radius: 6px; border: 1px solid #fca5a5; background: #fee2e2; color: #b91c1c; font-size: 11.5px; font-weight: 700; cursor: pointer;">
                                            <i class="fa-solid fa-xmark"></i> Reject
                                        </button>
                                    </div>
                                @endif
                            @else
                                <span style="font-size: 11px; color: #94a3b8;">—</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" style="padding: 28px; text-align: center; color: #94a3b8; font-size: 13px;">
                            No edit access requests match your current filter.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if(method_exists($requests, 'links'))
        <div>{{ $requests->links() }}</div>
    @endif
</div>
