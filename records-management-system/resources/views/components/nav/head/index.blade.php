@php
    $headUser = auth()->user();
    $targetOffice = $headUser ? \App\Services\HeadConsoleService::resolveTargetOffice($headUser) : null;
    $targetOfficeId = $targetOffice?->id ? (int) $targetOffice->id : null;

    $pendingReqCount = 0;
    $openTaskCount = 0;

    if ($targetOfficeId) {
        try {
            if (\Illuminate\Support\Facades\Schema::hasTable(\App\Services\EditAccessRequestService::TABLE)) {
                $pendingReqCount = \DB::table(\App\Services\EditAccessRequestService::TABLE)
                    ->where('office_id', $targetOfficeId)
                    ->where('status', 'pending')
                    ->count();
            }
        } catch (\Throwable) {}

        try {
            if (\Illuminate\Support\Facades\Schema::hasTable(\App\Services\OfficeTaskService::TABLE)) {
                $openTaskCount = \DB::table(\App\Services\OfficeTaskService::TABLE)
                    ->where('office_id', $targetOfficeId)
                    ->whereIn('status', ['pending', 'in_progress'])
                    ->count();
            }
        } catch (\Throwable) {}
    }
@endphp

{{-- 1. Dashboard --}}
<div id="head-dashboard-id" class="button-section-container">
    <div class="button-container {{ request()->routeIs('head.console') ? 'force-active' : '' }}" onclick="proccedto('{{ route('head.console') }}')">
        <div class="button-icon">
            <i class="fa-solid fa-chart-line" style="font-size: 18px; color: #4F4F4F;"></i>
        </div>
        <div class="button-label">
            <span>Dashboard</span>
        </div>
    </div>
</div>

{{-- 2. Edit Access Requests --}}
<div id="head-requests-id" class="button-section-container">
    <div class="button-container {{ request()->routeIs('head.requests') ? 'force-active' : '' }}" onclick="proccedto('{{ route('head.requests') }}')">
        <div class="button-icon">
            <i class="fa-solid fa-key" style="font-size: 18px; color: #4F4F4F;"></i>
        </div>
        <div class="button-label" style="display: flex; align-items: center; justify-content: space-between; width: 100%; padding-right: 8px;">
            <span>Requests</span>
            @if($pendingReqCount > 0)
                <span style="background: #f59e0b; color: #fff; font-size: 10px; font-weight: 800; padding: 1px 6px; border-radius: 999px; line-height: 1.4;">
                    {{ $pendingReqCount > 99 ? '99+' : $pendingReqCount }}
                </span>
            @endif
        </div>
    </div>
</div>

{{-- 3. Assigned Tasks --}}
<div id="head-tasks-id" class="button-section-container">
    <div class="button-container {{ request()->routeIs('head.tasks') ? 'force-active' : '' }}" onclick="proccedto('{{ route('head.tasks') }}')">
        <div class="button-icon">
            <i class="fa-solid fa-list-check" style="font-size: 18px; color: #4F4F4F;"></i>
        </div>
        <div class="button-label" style="display: flex; align-items: center; justify-content: space-between; width: 100%; padding-right: 8px;">
            <span>Assigned Tasks</span>
            @if($openTaskCount > 0)
                <span style="background: #0284c7; color: #fff; font-size: 10px; font-weight: 800; padding: 1px 6px; border-radius: 999px; line-height: 1.4;">
                    {{ $openTaskCount > 99 ? '99+' : $openTaskCount }}
                </span>
            @endif
        </div>
    </div>
</div>

{{-- 4. Activity Logs --}}
<div id="head-activity-id" class="button-section-container">
    <div class="button-container {{ request()->routeIs('head.activity') ? 'force-active' : '' }}" onclick="proccedto('{{ route('head.activity') }}')">
        <div class="button-icon">
            <i class="fa-solid fa-clock-rotate-left" style="font-size: 18px; color: #4F4F4F;"></i>
        </div>
        <div class="button-label">
            <span>Activity Logs</span>
        </div>
    </div>
</div>

{{-- 5. Office Staff Roster --}}
<div id="head-staff-id" class="button-section-container">
    <div class="button-container {{ request()->routeIs('head.staff') ? 'force-active' : '' }}" onclick="proccedto('{{ route('head.staff') }}')">
        <div class="button-icon">
            <i class="fa-solid fa-users" style="font-size: 18px; color: #4F4F4F;"></i>
        </div>
        <div class="button-label">
            <span>Office Staff</span>
        </div>
    </div>
</div>
