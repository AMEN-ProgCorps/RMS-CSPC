<?php

use App\Services\HeadConsoleService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.head')] #[Title('Head Console - Office Staff Roster')] class extends Component {
    public ?int $selectedOfficeId = null;
    public string $search = '';

    public function mount(): void
    {
        $user = Auth::user();
        if (!HeadConsoleService::canAccess($user)) {
            $this->redirect(route('portal'));
            return;
        }

        $office = HeadConsoleService::resolveTargetOffice($user);
        $this->selectedOfficeId = $office?->id ? (int) $office->id : null;
    }

    public function updatedSelectedOfficeId($value): void
    {
        $user = Auth::user();
        if ($user && HeadConsoleService::isAdminViewer($user) && $value) {
            HeadConsoleService::resolveTargetOffice($user, (int) $value);
        }
    }

    public function with(): array
    {
        $user = Auth::user();
        $isAdmin = HeadConsoleService::isAdminViewer($user);
        $targetOffice = $user ? HeadConsoleService::resolveTargetOffice($user, $isAdmin ? $this->selectedOfficeId : null) : null;
        $staff = $targetOffice ? HeadConsoleService::getOfficeStaffRoster((int) $targetOffice->id, $this->search) : collect();

        return [
            'isAdmin'           => $isAdmin,
            'targetOffice'      => $targetOffice,
            'switchableOffices' => $isAdmin ? HeadConsoleService::getSwitchableOffices() : collect(),
            'staff'             => $staff,
            'onlineCount'       => $staff->where('is_currently_online', true)->count(),
        ];
    }
};
?>
<div style="padding: 20px 24px; max-width: 1380px; margin: 0 auto; display: flex; flex-direction: column; gap: 16px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
        <div>
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <h1 style="margin: 0; font-size: 20px; font-weight: 800; color: #0f172a; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-users" style="color: #0284c7;"></i>
                    <span>Office Staff Roster</span>
                </h1>
                @if($targetOffice)
                    <span style="font-size: 11.5px; font-weight: 700; padding: 3px 9px; border-radius: 999px; background: #fef3c7; color: #b45309; border: 1px solid #fcd34d;">
                        {{ $targetOffice->office_name }} ({{ $targetOffice->office_code }})
                    </span>
                @endif
            </div>
            <p style="margin: 4px 0 0; font-size: 12.5px; color: #64748b;">
                {{ count($staff) }} active personnel · {{ $onlineCount }} currently online.
            </p>
        </div>

        <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
            @if($isAdmin && $switchableOffices->isNotEmpty())
                <div style="display: flex; align-items: center; gap: 6px; background: #fffbeb; border: 1px solid #fcd34d; padding: 4px 10px; border-radius: 8px;">
                    <i class="fa-solid fa-building" style="color: #d97706; font-size: 12px;"></i>
                    <span style="font-size: 11px; font-weight: 700; color: #92400e;">Inspect Office:</span>
                    <select wire:model.live="selectedOfficeId" style="border: none; background: transparent; font-size: 12px; font-weight: 700; color: #0f172a; outline: none; cursor: pointer;">
                        @foreach($switchableOffices as $off)
                            <option value="{{ $off->id }}">{{ $off->office_name }} ({{ $off->office_code }})</option>
                        @endforeach
                    </select>
                </div>
            @endif

            <input type="text" wire:model.live.debounce.250ms="search" placeholder="Search staff name, position, email..." style="padding: 7px 11px; border-radius: 7px; border: 1px solid #cbd5e1; font-size: 12.5px; min-width: 230px;">
        </div>
    </div>

    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(310px, 1fr)); gap: 14px;">
        @forelse($staff as $member)
            @php
                $isHead = (bool) ($member->is_office_head ?? false);
                $isOnline = (bool) ($member->is_currently_online ?? false);
                $fullName = trim(($member->first_name ?? '') . ' ' . ($member->last_name ?? '')) ?: $member->username;
                $initials = strtoupper(substr($member->first_name ?: $member->username, 0, 1) . substr($member->last_name ?: '', 0, 1));
            @endphp
            <div style="background: #fff; border: 1px solid {{ $isHead ? '#fcd34d' : '#e2e8f0' }}; border-radius: 12px; padding: 15px; display: flex; flex-direction: column; gap: 10px; box-shadow: 0 1px 2px rgba(15,23,42,0.03);">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <div style="position: relative; width: 42px; height: 42px; border-radius: 50%; background: {{ $isHead ? '#d97706' : '#0284c7' }}; color: #fff; display: flex; align-items: center; justify-content: center; font-weight: 800; font-size: 14px; flex-shrink: 0;">
                        {{ $initials }}
                        <span style="position: absolute; bottom: 0; right: 0; width: 11px; height: 11px; border-radius: 50%; background: {{ $isOnline ? '#22c55e' : '#94a3b8' }}; border: 2px solid #fff;" title="{{ $isOnline ? 'Online now' : 'Offline' }}"></span>
                    </div>
                    <div style="overflow: hidden; flex: 1;">
                        <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                            <span style="font-size: 14px; font-weight: 800; color: #0f172a;">{{ $fullName }}</span>
                            @if($isHead)
                                <span style="font-size: 10px; font-weight: 800; padding: 1px 6px; border-radius: 4px; background: #fef3c7; color: #b45309; border: 1px solid #fcd34d;">
                                    Office Head
                                </span>
                            @endif
                        </div>
                        <div style="font-size: 12px; color: #475569; margin-top: 1px;">
                            {{ !empty($member->position) ? $member->position : 'Position not specified' }}
                        </div>
                        <div style="font-size: 11px; color: #94a3b8; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">
                            {{ $member->email ?: ('@' . $member->username) }}
                        </div>
                    </div>
                </div>

                <div style="display: flex; align-items: center; justify-content: space-between; padding-top: 8px; border-top: 1px solid #f1f5f9; font-size: 11.5px;">
                    <div style="display: flex; align-items: center; gap: 6px; flex-wrap: wrap;">
                        <span style="padding: 2px 8px; border-radius: 999px; background: #e0f2fe; color: #0369a1; font-weight: 700; font-size: 10.5px;">
                            {{ $member->role_name ?: 'Basic User' }}
                        </span>
                        <span style="color: {{ $isOnline ? '#16a34a' : '#64748b' }}; font-weight: 600;">
                            @if($isOnline)
                                Online
                            @elseif(!empty($member->last_online_time))
                                Seen {{ \Carbon\Carbon::parse($member->last_online_time)->diffForHumans() }}
                            @else
                                Offline
                            @endif
                        </span>
                    </div>

                    <div style="display: flex; align-items: center; gap: 8px;">
                        @if($member->open_tasks_count > 0)
                            <span style="font-size: 11px; font-weight: 700; color: #0f766e; background: #ccfbf1; padding: 2px 7px; border-radius: 999px;">
                                {{ $member->open_tasks_count }} open {{ $member->open_tasks_count === 1 ? 'task' : 'tasks' }}
                            </span>
                        @endif
                        <a href="{{ route('head.tasks', ['assign' => $member->id]) }}" style="padding: 4px 9px; border-radius: 6px; border: 1px solid #cbd5e1; background: #f8fafc; color: #0f172a; font-size: 11px; font-weight: 700; text-decoration: none;">
                            <i class="fa-solid fa-plus" style="font-size: 10px;"></i> Task
                        </a>
                    </div>
                </div>
            </div>
        @empty
            <div style="grid-column: 1 / -1; background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 36px; text-align: center; color: #94a3b8; font-size: 13px;">
                No active staff members found in this office.
            </div>
        @endforelse
    </div>
</div>
