<?php

use App\Services\HeadConsoleService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.head')] #[Title('Head Console - Edit Access Requests')] class extends Component {
    public ?int $selectedOfficeId = null;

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

        return [
            'isAdmin'           => $isAdmin,
            'targetOffice'      => $targetOffice,
            'switchableOffices' => $isAdmin ? HeadConsoleService::getSwitchableOffices() : collect(),
        ];
    }
};
?>
<div style="padding: 20px 24px; max-width: 1380px; margin: 0 auto; display: flex; flex-direction: column; gap: 16px;">
    <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
        <div>
            <div style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                <h1 style="margin: 0; font-size: 20px; font-weight: 800; color: #0f172a; display: flex; align-items: center; gap: 8px;">
                    <i class="fa-solid fa-key" style="color: #0284c7;"></i>
                    <span>Office Edit Access Requests</span>
                </h1>
                @if($targetOffice)
                    <span style="font-size: 11.5px; font-weight: 700; padding: 3px 9px; border-radius: 999px; background: #fef3c7; color: #b45309; border: 1px solid #fcd34d;">
                        {{ $targetOffice->office_name }} ({{ $targetOffice->office_code }})
                    </span>
                @endif
            </div>
            <p style="margin: 4px 0 0; font-size: 12.5px; color: #64748b;">
                Approve or reject one-time edit access requests submitted by staff in your office for RDP records and DTS transactions.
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

    @if($targetOffice)
        @livewire('components.edit-access-queue', ['forcedOfficeId' => (int) $targetOffice->id], key('head-ear-' . $targetOffice->id))
    @else
        <div style="background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 32px; text-align: center; color: #64748b;">
            No active office is assigned to your account.
        </div>
    @endif
</div>
