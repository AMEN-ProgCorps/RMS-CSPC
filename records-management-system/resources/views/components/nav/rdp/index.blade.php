@php
    $refTypes = \Illuminate\Support\Facades\DB::table('rdp_record_series_type')
        ->where('is_active', true)
        ->orderBy('id', 'asc')
        ->get();

    $perms = auth()->user()?->permissions;
    $isSadm = (bool)($perms->is_sadm ?? false);

    $canReceivedDocs = $isSadm || (bool)($perms->can_rdp_access_received_docs ?? true);
    $canAddRecords   = $isSadm || (bool)($perms->can_rdp_access_add_records ?? true);
    $canDrafts       = $isSadm || (bool)($perms->can_rdp_access_drafts ?? true);
    $canPendingList  = $isSadm || (bool)($perms->can_rdp_access_pending ?? true);
    $canForApproval  = $isSadm || (bool)($perms->can_rdp_access_for_approval ?? false);
    $canReferences   = $isSadm || (bool)($perms->can_rdp_access_references ?? true);
    $canReports      = $isSadm || (bool)($perms->can_rdp_access_reports ?? true);
    $canManageFiles  = $isSadm || (bool)($perms->can_rdp_access_manage_files ?? true);

    $enableTopTabs = auth()->user()?->enableTopTabs() ?? true;

    $defaultReceivedDocsRoute = route('rdp.received-documents.dts');
    $defaultAddRecordsRoute = route('rdp.add-records.inventory-and-appraisal');
    $defaultDraftRoute = route('rdp.draft.inventory-and-appraisal');
    $defaultPendingRoute = $canPendingList ? route('rdp.pending.list') : ($canForApproval ? route('rdp.pending.for-approval') : route('rdp'));
    $defaultRefRoute = $refTypes->first() ? route('rdp.references.show', ['type' => strtolower($refTypes->first()->shorted_type)]) : route('rdp');
    $defaultReportsRoute = route('rdp.reports.nap-form-1');

    $navGuides = \App\Services\ManualService::getNavGuides();
@endphp

<div id="rdp-dashboard-id" class="button-section-container">
    <div class="button-container {{ request()->routeIs('rdp') ? 'force-active' : '' }}" 
         data-nav-guide="{{ $navGuides['Dashboard'] ?? 'Overview of records disposition schedules, queues, and statistics' }}"
         onclick="proccedto('{{ route('rdp') }}')">
        <div class="button-icon">
            <svg xmlns="http://www.w3.org/2000/svg" width="29" height="29" viewBox="0 0 29 29" fill="none">
                <path d="M4.83333 15.7083H13.2917V4.83331H4.83333V15.7083ZM4.83333 24.1666H13.2917V17.9166H4.83333V24.1666ZM15.7083 24.1666H24.1667V13.2916H15.7083V24.1666ZM15.7083 4.83331V11.0833H24.1667V4.83331H15.7083Z" fill="#4F4F4F"/>
            </svg>
        </div>
        <div class="button-label">
            <span>Dashboard</span>
        </div>
    </div>
</div>

@if($canReceivedDocs)
<div id="rdp-received-documents-id" class="button-section-container {{ (request()->routeIs('rdp.received-documents.*') && !$enableTopTabs) ? 'show' : '' }}">
    <div class="button-container {{ request()->routeIs('rdp.received-documents.*') ? 'force-active' : '' }}" 
         data-nav-guide="{{ $navGuides['Received Documents'] ?? 'View incoming archived files transferred from DTS, DCS, and record requests' }}"
         onclick="{{ $enableTopTabs ? "proccedto('{$defaultReceivedDocsRoute}')" : "showButtonSection('rdp-received-documents-id')" }}">
        <div class="button-icon">
            <svg xmlns="http://www.w3.org/2000/svg" width="29" height="29" viewBox="0 0 24 24" fill="none">
                <path d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-7 14.5l-4.5-4.5 1.41-1.41L11 13.67V7h2v6.67l2.09-2.08 1.41 1.41L12 17.5z" fill="#4F4F4F"/>
            </svg>
        </div>
        <div class="button-label">
            <span>Received Documents</span>
        </div>
        @if(!$enableTopTabs)
        <div class="show-arrow">
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="11" viewBox="0 0 18 11" fill="none">
                <path d="M2.03223 9.76953L2.20898 9.59277L8.8125 2.98828L15.418 9.59375L15.5947 9.77148L15.7715
                9.59375L17.0967 8.26758L17.2734 8.09082L17.0967 7.91406L9.875 0.69043H9.87402C9.73533 0.551169
                9.57112 0.439765 9.38965 0.364258C9.20774 0.28857 9.01246 0.250036 8.81543 0.25C8.61847 0.25
                8.42308 0.28866 8.24121 0.364258C8.05943 0.439892 7.89373 0.550835 7.75488 0.69043L0.530273
                7.91406L0.353516 8.09082L2.03223 9.76953Z" fill="#646464" stroke="#646464" stroke-width="0.5"/>
            </svg>
        </div>
        @endif
    </div>
    <div class="functions-container">
        <div class="function-button {{ request()->routeIs('rdp.received-documents.dts') ? 'force-active' : '' }}" onclick="proccedto('{{ route('rdp.received-documents.dts') }}')">Document Tracking System</div>
        <div class="function-button {{ request()->routeIs('rdp.received-documents.dcs') ? 'force-active' : '' }}" onclick="proccedto('{{ route('rdp.received-documents.dcs') }}')">Document Control System</div>
        <div class="function-button {{ request()->routeIs('rdp.received-documents.record-requests') ? 'force-active' : '' }}" onclick="proccedto('{{ route('rdp.received-documents.record-requests') }}')">Record Requests</div>
    </div>
</div>
@endif

@if($canAddRecords)
<div id="rdp-add-records-id" class="button-section-container {{ (request()->routeIs('rdp.add-records.*') && !$enableTopTabs) ? 'show' : '' }}">
    <div class="button-container {{ request()->routeIs('rdp.add-records.*') ? 'force-active' : '' }}" 
         data-nav-guide="{{ $navGuides['Add Records'] ?? 'Appraise and encode record items for official NAP disposition schedules' }}"
         onclick="{{ $enableTopTabs ? "proccedto('{$defaultAddRecordsRoute}')" : "showButtonSection('rdp-add-records-id')" }}">
        <div class="button-icon">
            <svg xmlns="http://www.w3.org/2000/svg" width="29" height="29" viewBox="0 0 29 29" fill="none">
                <path d="M24.1667 15.7083H15.7083V24.1667H13.2917V15.7083H4.83333V13.2917H13.2917V4.83334H15.7083V13.2917H24.1667V15.7083Z" fill="#4F4F4F"/>
            </svg>
        </div>
        <div class="button-label">
            <span>Add Records</span>
        </div>
        @if(!$enableTopTabs)
        <div class="show-arrow">
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="11" viewBox="0 0 18 11" fill="none">
                <path d="M2.03223 9.76953L2.20898 9.59277L8.8125 2.98828L15.418 9.59375L15.5947 9.77148L15.7715
                9.59375L17.0967 8.26758L17.2734 8.09082L17.0967 7.91406L9.875 0.69043H9.87402C9.73533 0.551169
                9.57112 0.439765 9.38965 0.364258C9.20774 0.28857 9.01246 0.250036 8.81543 0.25C8.61847 0.25
                8.42308 0.28866 8.24121 0.364258C8.05943 0.439892 7.89373 0.550835 7.75488 0.69043L0.530273
                7.91406L0.353516 8.09082L2.03223 9.76953Z" fill="#646464" stroke="#646464" stroke-width="0.5"/>
            </svg>
        </div>
        @endif
    </div>
    <div class="functions-container">
        <div class="function-button {{ request()->routeIs('rdp.add-records.inventory-and-appraisal') ? 'force-active' : '' }}" onclick="proccedto('{{ route('rdp.add-records.inventory-and-appraisal') }}')">Inventory and Appraisal</div>
        <div class="function-button {{ request()->routeIs('rdp.add-records.records-and-disposition-schedule') ? 'force-active' : '' }}" onclick="proccedto('{{ route('rdp.add-records.records-and-disposition-schedule') }}')">Records and Disposition Schedule</div>
    </div>
</div>
@endif

@if($canDrafts)
<div id="rdp-draft-id" class="button-section-container {{ (request()->routeIs('rdp.draft.*') && !$enableTopTabs) ? 'show' : '' }}">
    <div class="button-container {{ request()->routeIs('rdp.draft.*') ? 'force-active' : '' }}" 
         data-nav-guide="{{ $navGuides['Draft'] ?? 'View and resume unsubmitted record inventory appraisal drafts' }}"
         onclick="{{ $enableTopTabs ? "proccedto('{$defaultDraftRoute}')" : "showButtonSection('rdp-draft-id')" }}">
        <div class="button-icon">
            <svg xmlns="http://www.w3.org/2000/svg" width="29" height="29" viewBox="0 0 24 24" fill="none">
                <path d="M3 17.25V21h3.75L17.81 9.94l-3.75-3.75L3 17.25zM20.71 7.04c.39-.39.39-1.02 0-1.41l-2.34-2.34c-.39-.39-1.02-.39-1.41 0l-1.83 1.83 3.75 3.75 1.83-1.83z" fill="#4F4F4F"/>
            </svg>
        </div>
        <div class="button-label">
            <span>Draft</span>
        </div>
        @if(!$enableTopTabs)
        <div class="show-arrow">
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="11" viewBox="0 0 18 11" fill="none">
                <path d="M2.03223 9.76953L2.20898 9.59277L8.8125 2.98828L15.418 9.59375L15.5947 9.77148L15.7715
                9.59375L17.0967 8.26758L17.2734 8.09082L17.0967 7.91406L9.875 0.69043H9.87402C9.73533 0.551169
                9.57112 0.439765 9.38965 0.364258C9.20774 0.28857 9.01246 0.250036 8.81543 0.25C8.61847 0.25
                8.42308 0.28866 8.24121 0.364258C8.05943 0.439892 7.89373 0.550835 7.75488 0.69043L0.530273
                7.91406L0.353516 8.09082L2.03223 9.76953Z" fill="#646464" stroke="#646464" stroke-width="0.5"/>
            </svg>
        </div>
        @endif
    </div>
    <div class="functions-container">
        <div class="function-button {{ request()->routeIs('rdp.draft.inventory-and-appraisal') ? 'force-active' : '' }}" onclick="proccedto('{{ route('rdp.draft.inventory-and-appraisal') }}')">Inventory and Appraisal</div>
        <div class="function-button {{ request()->routeIs('rdp.draft.records-and-disposition-schedule') ? 'force-active' : '' }}" onclick="proccedto('{{ route('rdp.draft.records-and-disposition-schedule') }}')">Records and Disposition Schedule</div>
    </div>
</div>
@endif

@if($canPendingList || $canForApproval)
<div id="rdp-pending-id" class="button-section-container {{ (request()->routeIs('rdp.pending.*') && !$enableTopTabs) ? 'show' : '' }}">
    <div class="button-container {{ request()->routeIs('rdp.pending.*') ? 'force-active' : '' }}" 
         data-nav-guide="{{ $navGuides['Pending'] ?? 'Track and review records currently submitted for approval and verification' }}"
         onclick="{{ $enableTopTabs ? "proccedto('{$defaultPendingRoute}')" : "showButtonSection('rdp-pending-id')" }}">
        <div class="button-icon">
            <svg xmlns="http://www.w3.org/2000/svg" width="29" height="29" viewBox="0 0 24 24" fill="none">
                <path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 14h-2v-2h2v2zm0-4h-2V7h2v5z" fill="#4F4F4F"/>
            </svg>
        </div>
        <div class="button-label">
            <span>Pending</span>
        </div>
        @if(!$enableTopTabs)
        <div class="show-arrow">
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="11" viewBox="0 0 18 11" fill="none">
                <path d="M2.03223 9.76953L2.20898 9.59277L8.8125 2.98828L15.418 9.59375L15.5947 9.77148L15.7715
                9.59375L17.0967 8.26758L17.2734 8.09082L17.0967 7.91406L9.875 0.69043H9.87402C9.73533 0.551169
                9.57112 0.439765 9.38965 0.364258C9.20774 0.28857 9.01246 0.250036 8.81543 0.25C8.61847 0.25
                8.42308 0.28866 8.24121 0.364258C8.05943 0.439892 7.89373 0.550835 7.75488 0.69043L0.530273
                7.91406L0.353516 8.09082L2.03223 9.76953Z" fill="#646464" stroke="#646464" stroke-width="0.5"/>
            </svg>
        </div>
        @endif
    </div>
    <div class="functions-container">
        @if($canPendingList)
        <div class="function-button {{ request()->routeIs('rdp.pending.list') ? 'force-active' : '' }}" onclick="proccedto('{{ route('rdp.pending.list') }}')">List</div>
        @endif
        @if($canForApproval)
        <div class="function-button {{ request()->routeIs('rdp.pending.for-approval') ? 'force-active' : '' }}" onclick="proccedto('{{ route('rdp.pending.for-approval') }}')">For Approval</div>
        @endif
    </div>
</div>
@endif

@if($canReferences)
<div id="rdp-references-id" class="button-section-container {{ (request()->routeIs('rdp.references.*') && !$enableTopTabs) ? 'show' : '' }}">
    <div class="button-container {{ request()->routeIs('rdp.references.*') ? 'force-active' : '' }}" 
         data-nav-guide="Browse National Archives classification references and retention periods"
         onclick="{{ $enableTopTabs ? "proccedto('{$defaultRefRoute}')" : "showButtonSection('rdp-references-id')" }}">
        <div class="button-icon">
            <svg xmlns="http://www.w3.org/2000/svg" width="29" height="29" viewBox="0 0 24 24" fill="none">
                <path d="M4 6H2v14c0 1.1.9 2 2 2h14v-2H4V6zm16-4H8c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2zm0 14H8V4h12v12z" fill="#4F4F4F"/>
            </svg>
        </div>
        <div class="button-label">
            <span>References</span>
        </div>
        @if(!$enableTopTabs)
        <div class="show-arrow">
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="11" viewBox="0 0 18 11" fill="none">
                <path d="M2.03223 9.76953L2.20898 9.59277L8.8125 2.98828L15.418 9.59375L15.5947 9.77148L15.7715
                9.59375L17.0967 8.26758L17.2734 8.09082L17.0967 7.91406L9.875 0.69043H9.87402C9.73533 0.551169
                9.57112 0.439765 9.38965 0.364258C9.20774 0.28857 9.01246 0.250036 8.81543 0.25C8.61847 0.25
                8.42308 0.28866 8.24121 0.364258C8.05943 0.439892 7.89373 0.550835 7.75488 0.69043L0.530273
                7.91406L0.353516 8.09082L2.03223 9.76953Z" fill="#646464" stroke="#646464" stroke-width="0.5"/>
            </svg>
        </div>
        @endif
    </div>
    <div class="functions-container">
        @foreach($refTypes as $typeItem)
            @php
                $isItemActive = request()->routeIs('rdp.references.show') && strtolower(request()->route('type')) === strtolower($typeItem->shorted_type);
            @endphp
            <div class="function-button {{ $isItemActive ? 'force-active' : '' }}" onclick="proccedto('{{ route('rdp.references.show', ['type' => strtolower($typeItem->shorted_type)]) }}')">
                {{ $typeItem->shorted_type }} ({{ $typeItem->type_name }})
            </div>
        @endforeach
    </div>
</div>
@endif

@if($canReports)
<div id="rdp-reports-id" class="button-section-container {{ (request()->routeIs('rdp.reports.*') && !$enableTopTabs) ? 'show' : '' }}">
    <div class="button-container {{ request()->routeIs('rdp.reports.*') ? 'force-active' : '' }}" 
         data-nav-guide="{{ $navGuides['Reports'] ?? 'Generate and export official NAP Form 1, Form 2, and Form 3 disposition documents' }}"
         onclick="{{ $enableTopTabs ? "proccedto('{$defaultReportsRoute}')" : "showButtonSection('rdp-reports-id')" }}">
        <div class="button-icon">
            <svg xmlns="http://www.w3.org/2000/svg" width="29" height="29" viewBox="0 0 29 29" fill="none">
                <path d="M22.9167 3.625H6.08333C4.76667 3.625 3.625 4.76667 3.625 6.08333V22.9167C3.625 24.2333 4.76667 25.375 6.08333 25.375H22.9167C24.2333 25.375 25.375 24.2333 25.375 22.9167V6.08333C25.375 4.76667 24.2333 3.625 22.9167 3.625ZM11 19.6875H8.54167V12.0833H11V19.6875ZM15.7292 19.6875H13.2708V9.375H15.7292V19.6875ZM20.4583 19.6875H18V14.5417H20.4583V19.6875Z" fill="#4F4F4F"/>
            </svg>
        </div>
        <div class="button-label">
            <span>Reports</span>
        </div>
        @if(!$enableTopTabs)
        <div class="show-arrow">
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="11" viewBox="0 0 18 11" fill="none">
                <path d="M2.03223 9.76953L2.20898 9.59277L8.8125 2.98828L15.418 9.59375L15.5947 9.77148L15.7715
                9.59375L17.0967 8.26758L17.2734 8.09082L17.0967 7.91406L9.875 0.69043H9.87402C9.73533 0.551169
                9.57112 0.439765 9.38965 0.364258C9.20774 0.28857 9.01246 0.250036 8.81543 0.25C8.61847 0.25
                8.42308 0.28866 8.24121 0.364258C8.05943 0.439892 7.89373 0.550835 7.75488 0.69043L0.530273
                7.91406L0.353516 8.09082L2.03223 9.76953Z" fill="#646464" stroke="#646464" stroke-width="0.5"/>
            </svg>
        </div>
        @endif
    </div>
    <div class="functions-container">
        <div class="function-button {{ request()->routeIs('rdp.reports.master-lifecycle') ? 'force-active' : '' }}" onclick="proccedto('{{ route('rdp.reports.master-lifecycle') }}')">Generalized Records</div>
        <div class="function-button {{ request()->routeIs('rdp.reports.nap-form-1') ? 'force-active' : '' }}" onclick="proccedto('{{ route('rdp.reports.nap-form-1') }}')">NAP Form 1</div>
        <div class="function-button {{ request()->routeIs('rdp.reports.nap-form-2') ? 'force-active' : '' }}" onclick="proccedto('{{ route('rdp.reports.nap-form-2') }}')">NAP Form 2</div>
        <div class="function-button {{ request()->routeIs('rdp.reports.nap-form-3') ? 'force-active' : '' }}" onclick="proccedto('{{ route('rdp.reports.nap-form-3') }}')">NAP Form 3</div>
    </div>
</div>
@endif

@if($canManageFiles)
<div id="rdp-manage-files-id" class="button-section-container">
    <div class="button-container {{ request()->routeIs('rdp.manage-files') ? 'force-active' : '' }}" 
         data-nav-guide="{{ $navGuides['Manage Files'] ?? 'Organize, browse, and manage archived files and attached transaction records' }}"
         onclick="proccedto('{{ route('rdp.manage-files') }}')">
        <div class="button-icon">
            <svg xmlns="http://www.w3.org/2000/svg" width="29" height="29" viewBox="0 0 24 24" fill="none">
                <path d="M19 3H5C3.89 3 3 3.89 3 5V19C3 20.1 3.89 21 5 21H19C20.1 21 21 20.1 21 19V5C21 3.89 20.1 3 19 3ZM19 19H5V5H19V19ZM17 14H12V17H17V14ZM10 17H7V7H10V17ZM17 11H12V7H17V11Z" fill="#4F4F4F"/>
            </svg>
        </div>
        <div class="button-label">
            <span>Manage Files</span>
        </div>
    </div>
</div>
@endif

<style>
    .button-container {
        position: relative;
    }
    .button-container[data-nav-guide]::after {
        content: attr(data-nav-guide);
        position: absolute;
        left: calc(100% + 14px);
        top: 50%;
        transform: translateY(-50%) translateX(-8px);
        background: #0f172a;
        color: #f8fafc;
        font-family: 'Inter', system-ui, sans-serif;
        font-size: 12px;
        font-weight: 500;
        line-height: 1.4;
        white-space: nowrap;
        padding: 7px 12px;
        border-radius: 8px;
        border: 1px solid rgba(255, 255, 255, 0.12);
        box-shadow: 0 10px 25px -4px rgba(0, 0, 0, 0.35);
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        transition: opacity 0.2s cubic-bezier(0.16, 1, 0.3, 1),
                    transform 0.2s cubic-bezier(0.16, 1, 0.3, 1),
                    visibility 0.2s;
        z-index: 99999;
    }
    .button-container[data-nav-guide]::before {
        content: '';
        position: absolute;
        left: calc(100% + 8px);
        top: 50%;
        transform: translateY(-50%);
        border-width: 5px 6px 5px 0;
        border-style: solid;
        border-color: transparent #0f172a transparent transparent;
        opacity: 0;
        visibility: hidden;
        pointer-events: none;
        transition: opacity 0.2s cubic-bezier(0.16, 1, 0.3, 1), visibility 0.2s;
        z-index: 99999;
    }
    .button-container[data-nav-guide]:hover::after {
        opacity: 1;
        visibility: visible;
        transform: translateY(-50%) translateX(0);
    }
    .button-container[data-nav-guide]:hover::before {
        opacity: 1;
        visibility: visible;
    }
    /* Replaced by unified fixed floating tooltip in dashboard.js (works in both expanded & collapsed modes without clipping) */
    .button-container[data-nav-guide]::before,
    .button-container[data-nav-guide]::after,
    .button-container[data-nav-guide]:hover::before,
    .button-container[data-nav-guide]:hover::after {
        display: none !important;
        opacity: 0 !important;
        visibility: hidden !important;
    }
    [data-theme="dark"] .button-container[data-nav-guide]::after {
        background: #1e293b;
        border-color: #334155;
    }
    [data-theme="dark"] .button-container[data-nav-guide]::before {
        border-color: transparent #1e293b transparent transparent;
    }
</style>
