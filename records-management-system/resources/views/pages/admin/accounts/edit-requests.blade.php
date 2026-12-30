<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

new #[Layout('layouts.admin')] #[Title('Edit Access Requests Queue')] class extends Component {
    public function mount(): void
    {
        $user = auth()->user();
        $perms = $user?->permissions;
        $isAdmin = $perms && (($perms->is_sadm ?? false) || ($perms->is_admin ?? false));
        $isOfficeHead = (bool) ($user?->isOfficeHead() ?? false);

        if (!$isAdmin && !$isOfficeHead) {
            $this->redirect(route('portal'));
        }
    }
};
?>
<div style="padding: 20px 24px; max-width: 1360px; margin: 0 auto;">
    <div style="margin-bottom: 18px; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
        <div>
            <h1 style="margin: 0; font-size: 20px; font-weight: 800; color: #0f172a; display: flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-key" style="color: #0284c7;"></i>
                <span>Edit Access Requests (RDP &amp; DTS)</span>
            </h1>
            <p style="margin: 4px 0 0; font-size: 13px; color: #64748b;">
                Review and approve one-time record edit requests submitted by staff. Office Heads see their own office; Administrators see all requests including headless-office fallbacks.
            </p>
        </div>
    </div>

    @livewire('components.edit-access-queue')
</div>
