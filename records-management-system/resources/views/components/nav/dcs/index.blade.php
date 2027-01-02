@php
    $enableTopTabs = auth()->user()?->enableTopTabs() ?? true;
    $isLimitedDcs = \App\Helpers\RegisterQueryHelper::isLimitedDcsUser();
    $isFullDcs = \App\Helpers\RegisterQueryHelper::isFullDcsUser();
    $isDcsPathPending = \App\Helpers\RegisterQueryHelper::isDcsPathPending();
    $canOfficeIntake = \App\Helpers\RegisterQueryHelper::canAccessOfficeIntake();
    $canRegister = \App\Helpers\RegisterQueryHelper::canAccessDcsModule('register');
    $canReports = \App\Helpers\RegisterQueryHelper::canAccessDcsModule('reports');
    $canReview = \App\Helpers\RegisterQueryHelper::canAccessDcsModule('review');
    $canStamping = \App\Helpers\RegisterQueryHelper::canAccessDcsModule('stamping');
    $canDatabase = \App\Helpers\RegisterQueryHelper::canAccessDcsModule('database');
    $canManageFiles = \App\Helpers\RegisterQueryHelper::canAccessDcsModule('manage_files');
    $canRandomCheck = \App\Helpers\RegisterQueryHelper::canAccessDcsModule('random_check');
    $canSettings = \App\Helpers\RegisterQueryHelper::canAccessDcsModule('settings');
    $navGuides = \App\Services\ManualService::getNavGuides();
@endphp

<label for="dcs-nav-open" class="nav-backdrop" aria-hidden="true"></label>

<nav class="side-nav" id="sideNav">
    <label class="collapse-btn" for="dcs-sidebar-collapsed" id="collapseBtn">
        <div class="collapse-btn-inner">
            <div class="toggle-icon-wrap">
                <img src="{{ asset('icons/toggle-nav-default.svg') }}" alt="" class="toggle-icon default-icon">
                <img src="{{ asset('icons/toggle-nav-section.svg') }}" alt="" class="toggle-icon active-icon">
            </div>
            <span class="collapse-text">
                <span class="collapse-label">Document Control System</span>
                <span class="collapse-version subsystem-version" title="View Update Logs & Release Notes" onclick="event.preventDefault(); event.stopPropagation(); window.dispatchEvent(new CustomEvent('open-patch-logs', { detail: { subsystem: 'DCS' } }))" style="cursor: pointer;">Version: {{ \App\Services\PatchNoteService::getSubsystemVersion('DCS') }}</span>
            </span>
        </div>
        <div class="collapse-indicator">
            <svg width="16" height="16" viewBox="0 0 16 16" fill="none">
                <path class="chevron-path" d="M10 4L6 8L10 12" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </div>
    </label>

    <div class="nav-divider"></div>

    <ul class="nav-links">
        <li data-page="dashboard"
            class="nav-item {{ request()->routeIs('dcs') || request()->routeIs('dcs.dashboard') ? 'active' : '' }}"
            data-nav-guide="{{ $isDcsPathPending
                ? ($navGuides['Home'] ?? 'Waiting for DCS clearance')
                : ($isLimitedDcs
                    ? ($navGuides['Home'] ?? 'Office Intake home for DRF, DCN, Incoming, and Masterlist')
                    : ($navGuides['DCS Dashboard'] ?? 'Admin DCS home for search, register actions, and request attention')) }}">
            <a href="{{ route('dcs', absolute: false) }}">
                <i class="fa-regular fa-square"></i>
                <span>{{ $isDcsPathPending ? 'Home' : 'Dashboard' }}</span>
                <span class="tooltip">{{ $isDcsPathPending
                    ? ($navGuides['Home'] ?? 'Waiting for DCS clearance')
                    : ($isLimitedDcs
                        ? ($navGuides['Home'] ?? 'Office Intake home')
                        : ($navGuides['DCS Dashboard'] ?? 'DCS Dashboard')) }}</span>
            </a>
        </li>

        @if($isLimitedDcs && $canOfficeIntake)
            @php
                $officeDocGroups = $enableTopTabs
                    ? []
                    : \App\Helpers\OfficeIntakeHelper::officeDocumentGroups(null, false, 'received');
                $incomingCount = \App\Helpers\OfficeIntakeHelper::officeIncomingAttentionTotal();
                $copyReqAttentionCount = \App\Services\DcsCopyRequestService::officeAttentionCount();
                $activeDocType = request()->query('type', 'all');
                $canManageCollegeCourses = \App\Helpers\RegisterQueryHelper::canManageCollegeCourses();
                $canViewCollegeSyllabiMon = \App\Helpers\RegisterQueryHelper::canViewCollegeSyllabiMonitoring();
            @endphp
            <li class="nav-item {{ request()->routeIs('dcs.office.incoming') ? 'active' : '' }}"
                data-nav-guide="{{ $navGuides['Incoming'] ?? 'Receive distributed controlled documents and finish office appraisal' }}">
                <a href="{{ route('dcs.office.incoming', absolute: false) }}">
                    <i class="fa-solid fa-inbox"></i>
                    <span>Incoming</span>
                    <span
                        id="ofiIncomingBadge"
                        class="ofi-nav-badge"
                        style="{{ $incomingCount > 0 ? '' : 'display:none;' }}"
                        data-ofi-incoming-badge
                        @if($incomingCount < 1) hidden @endif
                    >{{ $incomingCount }}</span>
                    <span class="tooltip">{{ $navGuides['Incoming'] ?? 'Documents to receive' }}</span>
                </a>
            </li>
            <li class="nav-item {{ request()->routeIs('dcs.office.drf.*') ? 'active' : '' }}"
                data-nav-guide="{{ $navGuides['My DRF'] ?? 'Create and track Document Request Forms' }}">
                <a href="{{ route('dcs.office.drf.index', absolute: false) }}">
                    <i class="fa-regular fa-file-lines"></i>
                    <span>My DRF</span>
                    <span class="tooltip">{{ $navGuides['My DRF'] ?? 'My Document Request Forms' }}</span>
                </a>
            </li>
            <li class="nav-item {{ request()->routeIs('dcs.office.dcn.*') ? 'active' : '' }}"
                data-nav-guide="{{ $navGuides['My DCN'] ?? 'Create and track Document Change Notices' }}">
                <a href="{{ route('dcs.office.dcn.index', absolute: false) }}">
                    <i class="fa-solid fa-file-pen"></i>
                    <span>My DCN</span>
                    <span class="tooltip">{{ $navGuides['My DCN'] ?? 'My Document Change Notices' }}</span>
                </a>
            </li>
            <li class="nav-item {{ request()->routeIs('dcs.office.form-requests.*') ? 'active' : '' }}"
                data-nav-guide="{{ $navGuides['Form & Logbook Requests'] ?? 'Submit and track Form & Logbook Registration Requests' }}">
                <a href="{{ route('dcs.office.form-requests.index', absolute: false) }}">
                    <i class="fa-solid fa-clipboard-list"></i>
                    <span>Form &amp; Logbook Requests</span>
                    <span class="tooltip">{{ $navGuides['Form & Logbook Requests'] ?? 'Form & Logbook Registration Requests' }}</span>
                </a>
            </li>
            <li class="nav-item {{ request()->routeIs('dcs.office.copy-requests.*') ? 'active' : '' }}"
                data-nav-guide="{{ $navGuides['Copy Requests'] ?? 'Request replacement hard or password-protected soft copies of received controlled documents' }}">
                <a href="{{ route('dcs.office.copy-requests.index', absolute: false) }}">
                    <i class="fa-regular fa-copy"></i>
                    <span>Copy Requests</span>
                    @if($copyReqAttentionCount > 0)
                        <span class="ofi-nav-badge" title="{{ $copyReqAttentionCount }} ready for download or receipt confirmation">{{ $copyReqAttentionCount }}</span>
                    @endif
                    <span class="tooltip">{{ $navGuides['Copy Requests'] ?? 'Replacement Copy Requests' }}</span>
                </a>
            </li>
            @if($enableTopTabs)
                <li class="nav-item {{ request()->routeIs('dcs.office.documents') ? 'active' : '' }}"
                    data-nav-guide="{{ $navGuides['Masterlist'] ?? 'Browse controlled documents your office has received' }}">
                    <a href="{{ route('dcs.office.documents', ['type' => 'all'], absolute: false) }}">
                        <i class="fa-solid fa-book"></i>
                        <span>Masterlist</span>
                        <span class="tooltip">{{ $navGuides['Masterlist'] ?? 'Received office masterlist' }}</span>
                    </a>
                </li>
            @else
                <li class="nav-item dropdown {{ request()->routeIs('dcs.office.documents') ? 'active' : '' }}"
                    data-nav-guide="{{ $navGuides['Masterlist'] ?? 'Browse controlled documents your office has received' }}">
                    <details {{ request()->routeIs('dcs.office.documents') ? 'open' : '' }}>
                        <summary class="dropdown-trigger">
                            <i class="fa-solid fa-book"></i>
                            <span>Masterlist</span>
                            <i class="fas fa-caret-down arrow"></i>
                            <span class="tooltip">{{ $navGuides['Masterlist'] ?? 'Received office masterlist' }}</span>
                        </summary>
                        <ul class="sub-dropdown">
                            <li>
                                <a
                                    href="{{ route('dcs.office.documents', ['type' => 'all'], absolute: false) }}"
                                    class="{{ request()->routeIs('dcs.office.documents') && $activeDocType === 'all' ? 'active-sub' : '' }}"
                                >All</a>
                            </li>
                            @foreach($officeDocGroups as $group)
                                <li>
                                    <a
                                        href="{{ route('dcs.office.documents', ['type' => $group['key']], absolute: false) }}"
                                        class="{{ request()->routeIs('dcs.office.documents') && $activeDocType === $group['key'] ? 'active-sub' : '' }}"
                                    >
                                        {{ $group['label'] }}
                                        @if($group['count'] < 1)
                                            <span class="ofi-nav-empty-hint">0</span>
                                        @endif
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                </li>
            @endif
            @if($canManageCollegeCourses)
                <li class="nav-item {{ request()->routeIs('dcs.office.courses') ? 'active' : '' }}"
                    data-nav-guide="{{ $navGuides['Curriculum & Courses'] ?? 'Manage curriculum versions, course names, and course equivalencies for your college' }}">
                    <a href="{{ route('dcs.office.courses', absolute: false) }}">
                        <i class="fa-solid fa-graduation-cap"></i>
                        <span>Program &amp; Courses</span>
                        <span class="tooltip">{{ $navGuides['Curriculum & Courses'] ?? 'College curricula & courses' }}</span>
                    </a>
                </li>
            @endif
            @if($canViewCollegeSyllabiMon)
                <li class="nav-item {{ request()->routeIs('dcs.office.monitoring.syllabi-tos') ? 'active' : '' }}"
                    data-nav-guide="{{ $navGuides['Syllabi & TOS Monitoring'] ?? 'Read-only monitoring of controlled and lacking Syllabi & TOS/Rubrics for your college' }}">
                    <a href="{{ route('dcs.office.monitoring.syllabi-tos', absolute: false) }}">
                        <i class="fa-solid fa-chart-column"></i>
                        <span>Syllabi &amp; TOS Monitoring</span>
                        <span class="tooltip">{{ $navGuides['Syllabi & TOS Monitoring'] ?? 'College Syllabi & TOS monitoring' }}</span>
                    </a>
                </li>
            @endif
        @endif

        @if($isFullDcs)
            @php
                $canReviewIntake = \App\Helpers\RegisterQueryHelper::canBrowseAllOfficeIntake();
                $pendingRequestCount = $canReviewIntake
                    ? \App\Helpers\OfficeIntakeHelper::pendingOfficeRequestTotal()
                    : 0;
            @endphp
            @if($canRegister)
                @if($enableTopTabs)
                    <li class="nav-item {{ request()->is('dcs/register*') || request()->routeIs('dcs.requests.*') ? 'active' : '' }}"
                        data-nav-guide="{{ $navGuides['Document Registration'] ?? 'Register new or revised controlled documents' }}">
                        <a href="{{ route('dcs.register.create', absolute: false) }}">
                            <i class="fa-regular fa-pen-to-square"></i>
                            <span>Document Registration</span>
                            @if($canReviewIntake)
                                <span
                                    id="ofiRequestBadge"
                                    class="ofi-nav-badge"
                                    style="{{ $pendingRequestCount > 0 ? '' : 'display:none;' }}"
                                    data-ofi-request-badge
                                    @if($pendingRequestCount < 1) hidden @endif
                                >{{ $pendingRequestCount }}</span>
                            @endif
                            <span class="tooltip">{{ $navGuides['Document Registration'] ?? 'Document Registration' }}{{ $canReviewIntake && $pendingRequestCount > 0 ? ' · '.$pendingRequestCount.' pending request'.($pendingRequestCount === 1 ? '' : 's') : '' }}</span>
                        </a>
                    </li>
                @else
                    <li class="nav-item dropdown {{ request()->is('dcs/register*') || request()->routeIs('dcs.requests.*') ? 'active' : '' }}"
                        data-nav-guide="{{ $navGuides['Document Registration'] ?? 'Register new or revised controlled documents' }}">
                        <details {{ request()->is('dcs/register*') || request()->routeIs('dcs.requests.*') ? 'open' : '' }}>
                            <summary class="dropdown-trigger">
                                <i class="fa-regular fa-pen-to-square"></i>
                                <span>Document Registration</span>
                                @if($canReviewIntake)
                                    <span
                                        class="ofi-nav-badge ofi-nav-badge-parent"
                                        style="{{ $pendingRequestCount > 0 ? '' : 'display:none;' }}"
                                        data-ofi-request-badge
                                        @if($pendingRequestCount < 1) hidden @endif
                                    >{{ $pendingRequestCount }}</span>
                                @endif
                                <i class="fas fa-caret-down arrow"></i>
                                <span class="tooltip">{{ $navGuides['Document Registration'] ?? 'Document Registration' }}</span>
                            </summary>
                            <ul class="sub-dropdown">
                                <li>
                                    <a href="{{ route('dcs.register.create', absolute: false) }}" class="{{ request()->routeIs('dcs.register.create') || request()->routeIs('dcs.register.revised') ? 'active-sub' : '' }}">Register</a>
                                </li>
                                <li>
                                    <a href="{{ route('dcs.register.drafts', absolute: false) }}" class="{{ request()->routeIs('dcs.register.drafts') ? 'active-sub' : '' }}">Drafts</a>
                                </li>
                                <li>
                                    <a href="{{ route('dcs.register.update', absolute: false) }}" class="{{ request()->routeIs('dcs.register.update') || request()->routeIs('dcs.register.edit') || request()->routeIs('dcs.register.history') || request()->routeIs('dcs.register.historyByRequest') ? 'active-sub' : '' }}">Update</a>
                                </li>
                                @if($canReviewIntake)
                                    <li>
                                        <a href="{{ route('dcs.requests.index', absolute: false) }}" class="{{ request()->routeIs('dcs.requests.*') ? 'active-sub' : '' }}">
                                            Request
                                            <span
                                                id="ofiRequestBadge"
                                                class="ofi-nav-badge ofi-nav-badge-inline"
                                                style="{{ $pendingRequestCount > 0 ? '' : 'display:none;' }}"
                                                data-ofi-request-badge
                                                @if($pendingRequestCount < 1) hidden @endif
                                            >{{ $pendingRequestCount }}</span>
                                        </a>
                                    </li>
                                @endif
                            </ul>
                        </details>
                    </li>
                @endif
            @elseif($canReviewIntake)
                <li class="nav-item {{ request()->routeIs('dcs.requests.*') ? 'active' : '' }}"
                    data-nav-guide="{{ $navGuides['Request'] ?? 'Review pending office DRF and DCN submissions' }}">
                    <a href="{{ route('dcs.requests.index', absolute: false) }}">
                        <i class="fa-solid fa-inbox"></i>
                        <span>Request</span>
                        <span
                            id="ofiRequestBadge"
                            class="ofi-nav-badge"
                            style="{{ $pendingRequestCount > 0 ? '' : 'display:none;' }}"
                            data-ofi-request-badge
                            @if($pendingRequestCount < 1) hidden @endif
                        >{{ $pendingRequestCount }}</span>
                        <span class="tooltip">{{ $navGuides['Request'] ?? 'Pending office DRF & DCN' }}</span>
                    </a>
                </li>
            @endif

            @if($canReports)
                @php
                    $onMonitoring = request()->routeIs('dcs.reports.monitoring', 'dcs.reports.distributionRetrieval', 'dcs.reports.syllabiTos', 'dcs.reports.copyRequests');
                    $onGenerateReport = request()->routeIs('dcs.reports.masterlist', 'dcs.reports.opcr', 'dcs.reports.others');
                    $pendingDistCount = \App\Helpers\DistributionRetrievalMonitorHelper::pendingDistributionOfficeCount();
                    $pendingCopyReqCount = \App\Services\DcsCopyRequestService::pendingCount();
                    $totalMonBadge = $pendingDistCount + $pendingCopyReqCount;
                @endphp
                @if($enableTopTabs)
                    <li class="nav-item {{ $onGenerateReport ? 'active' : '' }}"
                        data-nav-guide="{{ $navGuides['Generate Report'] ?? 'Export masterlists and other DCS report packs' }}">
                        <a href="{{ route('dcs.reports.masterlist', absolute: false) }}">
                            <i class="fa-regular fa-file-lines"></i>
                            <span>Generate Report</span>
                            <span class="tooltip">{{ $navGuides['Generate Report'] ?? 'Generate Report' }}</span>
                        </a>
                    </li>
                    <li class="nav-item {{ $onMonitoring ? 'active' : '' }}"
                        data-nav-guide="{{ $navGuides['Monitoring'] ?? 'Track distribution, retrieval, and compliance monitors' }}">
                        <a href="{{ route('dcs.reports.monitoring', absolute: false) }}">
                            <i class="fa-solid fa-chart-line"></i>
                            <span>Monitoring</span>
                            @if($totalMonBadge > 0)
                                <span class="ofi-nav-badge" title="{{ $pendingDistCount }} pending distribution · {{ $pendingCopyReqCount }} pending copy requests">{{ $totalMonBadge }}</span>
                            @endif
                            <span class="tooltip">{{ $navGuides['Monitoring'] ?? 'Monitoring' }}{{ $totalMonBadge > 0 ? ' · ' . $totalMonBadge . ' pending' : '' }}</span>
                        </a>
                    </li>
                @else
                    <li class="nav-item dropdown {{ $onGenerateReport ? 'active' : '' }}"
                        data-nav-guide="{{ $navGuides['Generate Report'] ?? 'Export masterlists and other DCS report packs' }}">
                        <details {{ $onGenerateReport ? 'open' : '' }}>
                            <summary class="dropdown-trigger">
                                <i class="fa-regular fa-file-lines"></i>
                                <span>Generate Report</span>
                                <i class="fas fa-caret-down arrow"></i>
                                <span class="tooltip">{{ $navGuides['Generate Report'] ?? 'Generate Report' }}</span>
                            </summary>
                            <ul class="sub-dropdown">
                                <li><a href="{{ route('dcs.reports.masterlist', absolute: false) }}" class="{{ request()->routeIs('dcs.reports.masterlist') ? 'active-sub' : '' }}">Masterlists</a></li>
                                <li><a href="{{ route('dcs.reports.opcr', absolute: false) }}" class="{{ request()->routeIs('dcs.reports.opcr') ? 'active-sub' : '' }}">OPCR Targets</a></li>
                                <li><a href="{{ route('dcs.reports.others', absolute: false) }}" class="{{ request()->routeIs('dcs.reports.others') ? 'active-sub' : '' }}">Others</a></li>
                            </ul>
                        </details>
                    </li>
                    <li class="nav-item dropdown {{ $onMonitoring ? 'active' : '' }}"
                        data-nav-guide="{{ $navGuides['Monitoring'] ?? 'Track distribution, retrieval, and compliance monitors' }}">
                        <details {{ $onMonitoring ? 'open' : '' }}>
                            <summary class="dropdown-trigger">
                                <i class="fa-solid fa-chart-line"></i>
                                <span>Monitoring</span>
                                @if($totalMonBadge > 0)
                                    <span class="ofi-nav-badge ofi-nav-badge-parent" title="{{ $pendingDistCount }} pending distribution · {{ $pendingCopyReqCount }} pending copy requests">{{ $totalMonBadge }}</span>
                                @endif
                                <i class="fas fa-caret-down arrow"></i>
                                <span class="tooltip">{{ $navGuides['Monitoring'] ?? 'Monitoring' }}</span>
                            </summary>
                            <ul class="sub-dropdown">
                                <li><a href="{{ route('dcs.reports.monitoring', absolute: false) }}" class="{{ request()->routeIs('dcs.reports.monitoring') ? 'active-sub' : '' }}">Monitoring Reports</a></li>
                                <li>
                                    <a href="{{ route('dcs.reports.distributionRetrieval', absolute: false) }}" class="{{ request()->routeIs('dcs.reports.distributionRetrieval') ? 'active-sub' : '' }}">
                                        Distribution &amp; Retrieval
                                        @if($pendingDistCount > 0)
                                            <span class="ofi-nav-badge ofi-nav-badge-inline">{{ $pendingDistCount }}</span>
                                        @endif
                                    </a>
                                </li>
                                <li><a href="{{ route('dcs.reports.syllabiTos', absolute: false) }}" class="{{ request()->routeIs('dcs.reports.syllabiTos') ? 'active-sub' : '' }}">Syllabi &amp; TOS/Rubrics Monitoring</a></li>
                                <li>
                                    <a href="{{ route('dcs.reports.copyRequests', absolute: false) }}" class="{{ request()->routeIs('dcs.reports.copyRequests') ? 'active-sub' : '' }}">
                                        Copy Requests &amp; Sharing
                                        @if($pendingCopyReqCount > 0)
                                            <span class="ofi-nav-badge ofi-nav-badge-inline">{{ $pendingCopyReqCount }}</span>
                                        @endif
                                    </a>
                                </li>
                            </ul>
                        </details>
                    </li>
                @endif
            @endif

            @if($canReview)
                <li class="nav-item {{ request()->routeIs('dcs.review') ? 'active' : '' }}"
                    data-nav-guide="{{ $navGuides['Document Review'] ?? 'Compare scans and registration data before release' }}">
                    <a href="{{ route('dcs.review', absolute: false) }}">
                        <i class="fa-solid fa-code-compare"></i>
                        <span>Document Review</span>
                        <span class="tooltip">{{ $navGuides['Document Review'] ?? 'Document Review' }}</span>
                    </a>
                </li>
            @endif

            @if($canStamping)
                <li class="nav-item {{ request()->routeIs('dcs.stamping.*') || request()->routeIs('dcs.stamp.*') ? 'active' : '' }}"
                    data-nav-guide="{{ $navGuides['Stamp Document'] ?? 'Apply official control stamps to scanned PDFs' }}">
                    <a href="{{ route('dcs.stamping.index', absolute: false) }}">
                        <i class="fa-solid fa-stamp"></i>
                        <span>Stamp Document</span>
                        <span class="tooltip">{{ $navGuides['Stamp Document'] ?? 'Stamp Document' }}</span>
                    </a>
                </li>
            @endif

            @if($canDatabase)
                <li class="nav-item {{ request()->routeIs('dcs.database.*') ? 'active' : '' }}"
                    data-nav-guide="{{ $navGuides['Database'] ?? 'Inventory spreadsheet of registered documents' }}">
                    <a href="{{ route('dcs.database.index', absolute: false) }}">
                        <i class="fa-solid fa-database"></i>
                        <span>Database</span>
                        <span class="tooltip">{{ $navGuides['Database'] ?? 'Inventory of registered documents' }}</span>
                    </a>
                </li>
            @endif

            @if($canRandomCheck)
                <li class="nav-item {{ request()->routeIs('dcs.random-check*') ? 'active' : '' }}"
                    data-nav-guide="{{ $navGuides['Random Check'] ?? 'Run compliance sampling checks and export reports' }}">
                    <a href="{{ route('dcs.random-check', absolute: false) }}">
                        <i class="fa-solid fa-clipboard-check"></i>
                        <span>Random Check</span>
                        <span class="tooltip">{{ $navGuides['Random Check'] ?? 'Random Check' }}</span>
                    </a>
                </li>
            @endif

            @if($canManageFiles)
                <li class="nav-item {{ request()->routeIs('dcs.manage-files') ? 'active' : '' }}"
                    data-nav-guide="{{ $navGuides['Manage Files'] ?? 'Browse and retrieve DCS scan files' }}">
                    <a href="{{ route('dcs.manage-files', absolute: false) }}">
                        <i class="fa-solid fa-folder-open"></i>
                        <span>Manage Files</span>
                        <span class="tooltip">{{ $navGuides['Manage Files'] ?? 'Browse DCS scans on Google Drive' }}</span>
                    </a>
                </li>
            @endif

            <li class="nav-item {{ request()->routeIs('dcs.curricula') ? 'active' : '' }}"
                data-nav-guide="{{ $navGuides['Curriculum & Courses'] ?? 'Manage current and previous-year curriculum versions and courses across all colleges' }}">
                <a href="{{ route('dcs.curricula', absolute: false) }}">
                    <i class="fa-solid fa-graduation-cap"></i>
                    <span>Curriculum &amp; Courses</span>
                    <span class="tooltip">{{ $navGuides['Curriculum & Courses'] ?? 'All-college curricula & courses' }}</span>
                </a>
            </li>

        @endif
    </ul>

    @php
        $dcsOfficeName = trim((string) (auth()->user()?->details?->office?->office_name ?? ''))
            ?: 'Records and Freedom of Information Office';
        $dcsAccountEmail = trim((string) (auth()->user()?->details?->email ?? ''));
    @endphp
    <div class="dcs-account-footer">
        @if(\App\Services\ServerManagementService::isMultiServerActive())
            <span class="dcs-account-server">{{ \App\Services\ServerManagementService::getServerLabel() }}</span>
        @endif
        @if($dcsAccountEmail !== '')
            <span class="dcs-account-email">{{ $dcsAccountEmail }}</span>
        @endif
        <span class="dcs-account-office" title="{{ $dcsOfficeName }}">{{ $dcsOfficeName }}</span>
    </div>
</nav>
