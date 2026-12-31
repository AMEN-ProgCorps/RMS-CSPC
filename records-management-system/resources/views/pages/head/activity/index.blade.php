<?php

use App\Services\HeadConsoleService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithPagination;

new #[Layout('layouts.head')] #[Title('Head Console - Office Activity Logs')] class extends Component {
    use WithPagination;

    public ?int $selectedOfficeId = null;
    public string $logTab = 'dts'; // 'dts' | 'rdp' | 'dcs' | 'logins'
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
            $this->resetPage();
        }
    }

    public function setLogTab(string $tab): void
    {
        if (in_array($tab, ['dts', 'rdp', 'dcs', 'logins'], true)) {
            $this->logTab = $tab;
            $this->resetPage();
        }
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function with(): array
    {
        $user = Auth::user();
        $isAdmin = HeadConsoleService::isAdminViewer($user);
        $targetOffice = $user ? HeadConsoleService::resolveTargetOffice($user, $isAdmin ? $this->selectedOfficeId : null) : null;

        $logs = $targetOffice
            ? HeadConsoleService::getOfficeActivityLogs(
                (int) $targetOffice->id,
                (string) $targetOffice->office_code,
                $this->logTab,
                $this->search,
                20
            )
            : collect();

        return [
            'isAdmin'           => $isAdmin,
            'targetOffice'      => $targetOffice,
            'switchableOffices' => $isAdmin ? HeadConsoleService::getSwitchableOffices() : collect(),
            'logs'              => $logs,
        ];
    }
};
?>
<div style="padding: 20px 24px; max-width: 1380px; margin: 0 auto; display: flex; flex-direction: column; gap: 16px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
        <div>
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <h1 style="margin: 0; font-size: 20px; font-weight: 800; color: #0f172a; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-clock-rotate-left" style="color: #0284c7;"></i>
                    <span>Office Activity Logs</span>
                </h1>
                @if($targetOffice)
                    <span style="font-size: 11.5px; font-weight: 700; padding: 3px 9px; border-radius: 999px; background: #fef3c7; color: #b45309; border: 1px solid #fcd34d;">
                        {{ $targetOffice->office_name }} ({{ $targetOffice->office_code }})
                    </span>
                @endif
            </div>
            <p style="margin: 4px 0 0; font-size: 12.5px; color: #64748b;">
                Audit trail strictly filtered to transactions, records, and logins belonging to your office.
            </p>
        </div>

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
    </div>

    <!-- Tabs & Search -->
    <div style="display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; background: #fff; padding: 12px 14px; border-radius: 10px; border: 1px solid #e2e8f0;">
        <div style="display: flex; gap: 6px; flex-wrap: wrap;">
            @foreach(['dts' => 'DTS Transactions', 'rdp' => 'RDP Activity', 'dcs' => 'DCS Activity', 'logins' => 'Staff Logins'] as $tabKey => $tabLabel)
                <button type="button" wire:click="setLogTab('{{ $tabKey }}')" style="padding: 6px 12px; border-radius: 7px; font-size: 12px; font-weight: 700; cursor: pointer; border: 1px solid {{ $logTab === $tabKey ? '#0284c7' : '#cbd5e1' }}; background: {{ $logTab === $tabKey ? '#0284c7' : '#f8fafc' }}; color: {{ $logTab === $tabKey ? '#fff' : '#475569' }};">
                    {{ $tabLabel }}
                </button>
            @endforeach
        </div>

        <input type="text" wire:model.live.debounce.250ms="search" placeholder="Search logs, staff, control no..." style="padding: 6px 10px; border-radius: 6px; border: 1px solid #cbd5e1; font-size: 12px; min-width: 220px;">
    </div>

    <!-- Logs Table -->
    <div style="background: #fff; border-radius: 10px; border: 1px solid #e2e8f0; overflow-x: auto;">
        <table style="width: 100%; border-collapse: collapse; font-size: 12.5px;">
            <thead>
                <tr style="background: #f8fafc; border-bottom: 1px solid #e2e8f0; text-align: left; color: #475569; font-size: 11px; text-transform: uppercase;">
                    <th style="padding: 10px 12px;">Timestamp</th>
                    <th style="padding: 10px 12px;">Staff Member</th>
                    <th style="padding: 10px 12px;">Action</th>
                    <th style="padding: 10px 12px;">Reference / Details</th>
                </tr>
            </thead>
            <tbody>
                @forelse($logs as $log)
                    @php
                        $actor = trim(($log->first_name ?? '') . ' ' . ($log->last_name ?? '')) ?: 'System / Staff';
                    @endphp
                    <tr style="border-bottom: 1px solid #f1f5f9;">
                        <td style="padding: 10px 12px; white-space: nowrap; color: #64748b; font-size: 12px;">
                            {{ !empty($log->logged_at) ? \Carbon\Carbon::parse($log->logged_at)->format('M j, Y · g:i A') : '—' }}
                        </td>
                        <td style="padding: 10px 12px; font-weight: 700; color: #0f172a;">{{ $actor }}</td>
                        <td style="padding: 10px 12px;">
                            <span style="display: inline-block; padding: 2px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; background: #e0f2fe; color: #0369a1; border: 1px solid #bae6fd;">
                                {{ $log->action_label ?: 'Activity' }}
                            </span>
                        </td>
                        <td style="padding: 10px 12px; color: #334155;">
                            @if(!empty($log->ref_code))
                                <span style="font-family: monospace; font-weight: 700; color: #0284c7; margin-right: 6px;">{{ $log->ref_code }}</span>
                            @endif
                            <span>{{ $log->description ?: '—' }}</span>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" style="padding: 32px; text-align: center; color: #94a3b8; font-size: 13px;">
                            No {{ strtoupper($logTab) }} activity logs found for this office.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if(method_exists($logs, 'links'))
        <div>{{ $logs->links() }}</div>
    @endif
</div>
