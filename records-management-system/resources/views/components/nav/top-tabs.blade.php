@props(['system' => 'dts'])

@php
    $currentRoute = request()->route()?->getName() ?? '';
    $tabs = [];
    $categoryTabs = [];
    $sectionTitle = '';
    $sectionIcon = '';

    if ($system === 'dts') {
        $perms = auth()->user()?->permissions;
        $isSadm = $perms?->is_sadm ?? false;

        $canCreateInternal = $isSadm || ($perms?->can_dts_create_internal ?? $perms?->can_dts_use_internal ?? false);
        $canCreateExternal = $isSadm || ($perms?->can_dts_create_external ?? $perms?->can_dts_use_external ?? false);
        $canCreateApplication = $isSadm || ($perms?->can_dts_create_application ?? $perms?->can_dts_use_application ?? false);
        $canCreateIssuance = $isSadm || ($perms?->can_dts_create_issuance ?? $perms?->can_dts_use_issuance ?? false);

        $canReceiveInternal = $isSadm || ($perms?->can_dts_receive_internal ?? $perms?->can_dts_use_internal ?? false);
        $canReceiveExternal = $isSadm || ($perms?->can_dts_receive_external ?? $perms?->can_dts_use_external ?? false);
        $canReceiveApplication = $isSadm || ($perms?->can_dts_receive_application ?? $perms?->can_dts_use_application ?? false);
        $canReceiveIssuance = $isSadm || ($perms?->can_dts_receive_issuance ?? $perms?->can_dts_use_issuance ?? false);

        $canListInternal = $canCreateInternal || $canReceiveInternal;
        $canListExternal = $canCreateExternal || $canReceiveExternal;
        $canListApplication = $canCreateApplication || $canReceiveApplication;
        $canListIssuance = $canCreateIssuance || $canReceiveIssuance;

        // 1. Transactions Section
        if (request()->routeIs('dts') || request()->routeIs('dts.incoming') || request()->routeIs('dts.my-transactions') || request()->routeIs('dts.received') || request()->routeIs('dts.forwarded')) {
            $sectionTitle = 'Transactions';
            $tabs = [
                [
                    'label' => 'My Transactions',
                    'url' => route('dts.my-transactions'),
                    'active' => request()->routeIs('dts.my-transactions'),
                ],
                [
                    'label' => 'Incoming Transactions',
                    'url' => route('dts.incoming'),
                    'active' => request()->routeIs('dts.incoming') || (request()->routeIs('dts') && !request()->routeIs('dts.*')),
                ],
                [
                    'label' => 'Received Transactions',
                    'url' => route('dts.received'),
                    'active' => request()->routeIs('dts.received'),
                ],
                [
                    'label' => 'Forwarded Transactions',
                    'url' => route('dts.forwarded'),
                    'active' => request()->routeIs('dts.forwarded'),
                ],
            ];
        }
        // 2. Scanner Section
        elseif (request()->routeIs('dts.scanner') || request()->routeIs('dts.receive')) {
            $sectionTitle = 'Scanner';
            $tabs = [
                [
                    'label' => 'Scanner',
                    'url' => route('dts.scanner'),
                    'active' => request()->routeIs('dts.scanner'),
                ],
            ];
        }
        // 3. Create Transaction Section
        elseif (request()->routeIs('dts.create.*')) {
            $sectionTitle = 'Create Transaction';
            if ($canCreateInternal) {
                $tabs[] = [
                    'label' => 'Internal Transaction',
                    'url' => route('dts.create.internal'),
                    'active' => request()->routeIs('dts.create.internal'),
                ];
            }
            if ($canCreateExternal) {
                $tabs[] = [
                    'label' => 'External Transaction',
                    'url' => route('dts.create.external'),
                    'active' => request()->routeIs('dts.create.external'),
                ];
            }
            if ($canCreateApplication) {
                $tabs[] = [
                    'label' => 'Application Letters',
                    'url' => route('dts.create.application-letters'),
                    'active' => request()->routeIs('dts.create.application-letters'),
                ];
            }
            if ($canCreateIssuance) {
                $tabs[] = [
                    'label' => 'Issuances',
                    'url' => route('dts.create.issuances'),
                    'active' => request()->routeIs('dts.create.issuances'),
                ];
            }
        }
        // 4. List of Transactions Section
        elseif (request()->routeIs('dts.list.*')) {
            $sectionTitle = 'List of Transactions';
            if ($canListInternal) {
                $tabs[] = [
                    'label' => 'Internal Transaction',
                    'url' => route('dts.list.internal'),
                    'active' => request()->routeIs('dts.list.internal'),
                ];
            }
            if ($canListExternal) {
                $tabs[] = [
                    'label' => 'External Transaction',
                    'url' => route('dts.list.external'),
                    'active' => request()->routeIs('dts.list.external'),
                ];
            }
            if ($canListApplication) {
                $tabs[] = [
                    'label' => 'Application Letters',
                    'url' => route('dts.list.application-letters'),
                    'active' => request()->routeIs('dts.list.application-letters'),
                ];
            }
            if ($canListIssuance) {
                $tabs[] = [
                    'label' => 'Issuances',
                    'url' => route('dts.list.issuances'),
                    'active' => request()->routeIs('dts.list.issuances'),
                ];
            }
        }
        // 5. Transaction History Section
        elseif (request()->routeIs('dts.history.*')) {
            $sectionTitle = 'Transaction History';
            if ($canListInternal) {
                $tabs[] = [
                    'label' => 'Internal Transaction',
                    'url' => route('dts.history.internal'),
                    'active' => request()->routeIs('dts.history.internal'),
                ];
            }
            if ($canListExternal) {
                $tabs[] = [
                    'label' => 'External Transaction',
                    'url' => route('dts.history.external'),
                    'active' => request()->routeIs('dts.history.external'),
                ];
            }
            if ($canListApplication) {
                $tabs[] = [
                    'label' => 'Application Letters',
                    'url' => route('dts.history.application-letters'),
                    'active' => request()->routeIs('dts.history.application-letters'),
                ];
            }
            if ($canListIssuance) {
                $tabs[] = [
                    'label' => 'Issuances',
                    'url' => route('dts.history.issuances'),
                    'active' => request()->routeIs('dts.history.issuances'),
                ];
            }
        }
        // 6. Document Logbook Section
        elseif (request()->routeIs('dts.logbook.*')) {
            $sectionTitle = 'Document Logbook';
            if ($canListInternal) {
                $tabs[] = [
                    'label' => 'Internal Transaction',
                    'url' => route('dts.logbook.internal'),
                    'active' => request()->routeIs('dts.logbook.internal'),
                ];
            }
            if ($canListExternal) {
                $tabs[] = [
                    'label' => 'External Transaction',
                    'url' => route('dts.logbook.external'),
                    'active' => request()->routeIs('dts.logbook.external'),
                ];
            }
            if ($canListApplication) {
                $tabs[] = [
                    'label' => 'Application Letters',
                    'url' => route('dts.logbook.application-letters'),
                    'active' => request()->routeIs('dts.logbook.application-letters'),
                ];
            }
            if ($canListIssuance) {
                $tabs[] = [
                    'label' => 'Issuances',
                    'url' => route('dts.logbook.issuances'),
                    'active' => request()->routeIs('dts.logbook.issuances'),
                ];
            }
        }
    } elseif ($system === 'rdp') {
        // 1. Dashboard Section
        if (request()->routeIs('rdp')) {
            $sectionTitle = 'Dashboard';
            $tabs = [
                [
                    'label' => 'Dashboard',
                    'url' => route('rdp'),
                    'active' => request()->routeIs('rdp'),
                ],
            ];
        }
        // Received Documents Section
        elseif (request()->routeIs('rdp.received-documents.*')) {
            $sectionTitle = 'Received Documents';
            $tabs = [
                [
                    'label' => 'Document Tracking System',
                    'url' => route('rdp.received-documents.dts'),
                    'active' => request()->routeIs('rdp.received-documents.dts') || request()->routeIs('rdp.received-documents.index'),
                ],
                [
                    'label' => 'Document Control System',
                    'url' => route('rdp.received-documents.dcs'),
                    'active' => request()->routeIs('rdp.received-documents.dcs'),
                ],
                [
                    'label' => 'Record Requests',
                    'url' => route('rdp.received-documents.record-requests'),
                    'active' => request()->routeIs('rdp.received-documents.record-requests'),
                ],
            ];
        }
        // 2. Add Records Section
        elseif (request()->routeIs('rdp.add-records.*')) {
            $sectionTitle = 'Add Records';
            $tabs = [
                [
                    'label' => 'Inventory and Appraisal',
                    'url' => route('rdp.add-records.inventory-and-appraisal'),
                    'active' => request()->routeIs('rdp.add-records.inventory-and-appraisal'),
                ],
                [
                    'label' => 'Records and Disposition Schedule',
                    'url' => route('rdp.add-records.records-and-disposition-schedule'),
                    'active' => request()->routeIs('rdp.add-records.records-and-disposition-schedule'),
                ],
            ];
        }
        // 3. Draft Section
        elseif (request()->routeIs('rdp.draft.*')) {
            $sectionTitle = 'Draft';
            $tabs = [
                [
                    'label' => 'Inventory and Appraisal',
                    'url' => route('rdp.draft.inventory-and-appraisal'),
                    'active' => request()->routeIs('rdp.draft.inventory-and-appraisal'),
                ],
                [
                    'label' => 'Records and Disposition Schedule',
                    'url' => route('rdp.draft.records-and-disposition-schedule'),
                    'active' => request()->routeIs('rdp.draft.records-and-disposition-schedule'),
                ],
            ];
        }
        // 4. Pending Section
        elseif (request()->routeIs('rdp.pending.*')) {
            $sectionTitle = 'Pending';
            $tabs = [
                [
                    'label' => 'List',
                    'url' => route('rdp.pending.list'),
                    'active' => request()->routeIs('rdp.pending.list'),
                ],
            ];
            $userPerms = auth()->user()?->permissions;
            if ($userPerms && ((bool)($userPerms->is_sadm ?? false) || (bool)($userPerms->can_rdp_access_for_approval ?? false))) {
                $tabs[] = [
                    'label' => 'For Approval',
                    'url' => route('rdp.pending.for-approval'),
                    'active' => request()->routeIs('rdp.pending.for-approval'),
                ];
            }
        }
        // 5. References Section
        elseif (request()->routeIs('rdp.references.*')) {
            $sectionTitle = 'References';
            $refTypes = \Illuminate\Support\Facades\DB::table('rdp_record_series_type')
                ->where('is_active', true)
                ->orderBy('id', 'asc')
                ->get();
            foreach ($refTypes as $typeItem) {
                $isItemActive = request()->routeIs('rdp.references.show') && strtolower(request()->route('type')) === strtolower($typeItem->shorted_type);
                $tabs[] = [
                    'label' => $typeItem->shorted_type . ' (' . $typeItem->type_name . ')',
                    'url' => route('rdp.references.show', ['type' => strtolower($typeItem->shorted_type)]),
                    'active' => $isItemActive,
                ];
            }
        }
        // 6. Reports Section
        elseif (request()->routeIs('rdp.reports.*')) {
            $sectionTitle = 'Reports';
            $tabs = [
                [
                    'label' => 'Generalized Records',
                    'url' => route('rdp.reports.master-lifecycle'),
                    'active' => request()->routeIs('rdp.reports.master-lifecycle'),
                ],
                [
                    'label' => 'NAP Form 1',
                    'url' => route('rdp.reports.nap-form-1'),
                    'active' => request()->routeIs('rdp.reports.nap-form-1'),
                ],
                [
                    'label' => 'NAP Form 2',
                    'url' => route('rdp.reports.nap-form-2'),
                    'active' => request()->routeIs('rdp.reports.nap-form-2'),
                ],
                [
                    'label' => 'NAP Form 3',
                    'url' => route('rdp.reports.nap-form-3'),
                    'active' => request()->routeIs('rdp.reports.nap-form-3'),
                ],
            ];
        }
        // 7. Manage Files Section
        elseif (request()->routeIs('rdp.manage-files')) {
            $sectionTitle = 'Manage Files';
            $tabs = [
                [
                    'label' => 'Manage Files',
                    'url' => route('rdp.manage-files'),
                    'active' => request()->routeIs('rdp.manage-files'),
                ],
            ];
        }
    } elseif ($system === 'dcs') {
        $isIntakeReviewer = \App\Helpers\RegisterQueryHelper::canBrowseAllOfficeIntake();

        // 1. Dashboard
        if (request()->routeIs('dcs') || request()->routeIs('dcs.dashboard')) {
            $sectionTitle = 'Dashboard';
            $tabs = [
                [
                    'label' => 'Dashboard',
                    'url' => route('dcs'),
                    'active' => request()->routeIs('dcs') || request()->routeIs('dcs.dashboard'),
                ],
            ];
        }
        elseif (request()->routeIs('dcs.office.drf.*')) {
            if ($isIntakeReviewer) {
                $sectionTitle = 'Office DRF';
                $tabs = [
                    [
                        'label' => 'All submissions',
                        'url' => route('dcs.office.drf.index'),
                        'active' => request()->routeIs('dcs.office.drf.index'),
                    ],
                    [
                        'label' => 'View form',
                        'url' => url()->current(),
                        'active' => request()->routeIs('dcs.office.drf.show') || request()->routeIs('dcs.office.drf.print'),
                    ],
                ];
            } else {
                $sectionTitle = 'My DRF';
                $tabs = [
                    [
                        'label' => 'My DRF',
                        'url' => route('dcs.office.drf.index'),
                        'active' => request()->routeIs('dcs.office.drf.index') || request()->routeIs('dcs.office.drf.show'),
                    ],
                    [
                        'label' => 'New DRF',
                        'url' => route('dcs.office.drf.create'),
                        'active' => request()->routeIs('dcs.office.drf.create'),
                    ],
                ];
            }
        }
        elseif (request()->routeIs('dcs.office.dcn.*')) {
            if ($isIntakeReviewer) {
                $sectionTitle = 'Office DCN';
                $tabs = [
                    [
                        'label' => 'All submissions',
                        'url' => route('dcs.office.dcn.index'),
                        'active' => request()->routeIs('dcs.office.dcn.index'),
                    ],
                    [
                        'label' => 'View form',
                        'url' => url()->current(),
                        'active' => request()->routeIs('dcs.office.dcn.show') || request()->routeIs('dcs.office.dcn.print'),
                    ],
                ];
            } else {
                $sectionTitle = 'My DCN';
                $tabs = [
                    [
                        'label' => 'My DCN',
                        'url' => route('dcs.office.dcn.index'),
                        'active' => request()->routeIs('dcs.office.dcn.index') || request()->routeIs('dcs.office.dcn.show'),
                    ],
                    [
                        'label' => 'New DCN',
                        'url' => route('dcs.office.dcn.create'),
                        'active' => request()->routeIs('dcs.office.dcn.create'),
                    ],
                ];
            }
        }
        elseif (request()->routeIs('dcs.office.documents')) {
            $sectionTitle = 'Documents';
            $activeDocType = request()->query('type', 'all');
            if ($activeDocType === '') {
                $activeDocType = 'all';
            }
            $tabs = [
                [
                    'label' => 'All',
                    'url' => route('dcs.office.documents', ['type' => 'all']),
                    'active' => $activeDocType === 'all',
                ],
            ];
            foreach (\App\Helpers\OfficeIntakeHelper::documentGroupDefs() as $key => $label) {
                $tabs[] = [
                    'label' => $label,
                    'url' => route('dcs.office.documents', ['type' => $key]),
                    'active' => $activeDocType === $key,
                ];
            }
        }
        // 2. Document Registration (+ Request for RFIU)
        elseif (request()->routeIs('dcs.register.*') || request()->routeIs('dcs.requests.*')) {
            $sectionTitle = 'Document Registration';
            $tabs = [
                    [
                        'label' => 'Register',
                        'url' => route('dcs.register.create'),
                        'active' => request()->routeIs('dcs.register.create') || request()->routeIs('dcs.register.revised'),
                    ],
                    [
                        'label' => 'Drafts',
                        'url' => route('dcs.register.drafts'),
                        'active' => request()->routeIs('dcs.register.drafts'),
                    ],
                    [
                        'label' => 'Update',
                        'url' => route('dcs.register.update'),
                        'active' => request()->routeIs('dcs.register.update')
                            || request()->routeIs('dcs.register.edit')
                            || request()->routeIs('dcs.register.history')
                            || request()->routeIs('dcs.register.historyByRequest'),
                    ],
            ];
            if ($isIntakeReviewer) {
                $pendingRequestCount = \App\Helpers\OfficeIntakeHelper::pendingOfficeRequestTotal();
                $tabs[] = [
                    'label' => 'Request',
                    'url' => route('dcs.requests.index'),
                    'active' => request()->routeIs('dcs.requests.*'),
                    'badge' => $pendingRequestCount,
                    'badgeAttr' => 'data-ofi-request-badge',
                ];
            }
        }
        // 3. Document Review
        elseif (request()->routeIs('dcs.review')) {
            $sectionTitle = 'Document Review';
            $tabs = [
                [
                    'label' => 'Document Review',
                    'url' => route('dcs.review'),
                    'active' => request()->routeIs('dcs.review'),
                ],
            ];
        }
        // 4. Monitoring
        elseif (request()->routeIs('dcs.reports.monitoring', 'dcs.reports.distributionRetrieval', 'dcs.reports.syllabiTos', 'dcs.reports.copyRequests')) {
            $sectionTitle = 'Monitoring';
            $pendingDistCount = \App\Helpers\DistributionRetrievalMonitorHelper::pendingDistributionOfficeCount();
            $pendingCopyReqCount = \App\Services\DcsCopyRequestService::pendingCount();
            $tabs = [
                [
                    'label' => 'Monitoring Reports',
                    'url' => route('dcs.reports.monitoring'),
                    'active' => request()->routeIs('dcs.reports.monitoring'),
                ],
                [
                    'label' => 'Distribution & Retrieval',
                    'url' => route('dcs.reports.distributionRetrieval'),
                    'active' => request()->routeIs('dcs.reports.distributionRetrieval'),
                    'badge' => $pendingDistCount,
                ],
                [
                    'label' => 'Syllabi & TOS/Rubrics',
                    'url' => route('dcs.reports.syllabiTos'),
                    'active' => request()->routeIs('dcs.reports.syllabiTos'),
                ],
                [
                    'label' => 'Copy Requests & Sharing',
                    'url' => route('dcs.reports.copyRequests'),
                    'active' => request()->routeIs('dcs.reports.copyRequests'),
                    'badge' => $pendingCopyReqCount,
                ],
            ];
        }
        // 4b. Generate Report
        elseif (request()->routeIs('dcs.reports.*')) {
            $sectionTitle = 'Generate Report';
            $tabs = [
                [
                    'label' => 'Masterlists',
                    'url' => route('dcs.reports.masterlist'),
                    'active' => request()->routeIs('dcs.reports.masterlist'),
                ],
                [
                    'label' => 'OPCR Targets',
                    'url' => route('dcs.reports.opcr'),
                    'active' => request()->routeIs('dcs.reports.opcr'),
                ],
                [
                    'label' => 'Others',
                    'url' => route('dcs.reports.others'),
                    'active' => request()->routeIs('dcs.reports.others'),
                ],
            ];
        }
        // 5. Stamp Document
        elseif (request()->routeIs('dcs.stamping.*') || request()->routeIs('dcs.stamp.*')) {
            $sectionTitle = 'Stamp Document';
            $tabs = [
                [
                    'label' => 'Stamp Document',
                    'url' => route('dcs.stamping.index'),
                    'active' => request()->routeIs('dcs.stamping.*') || request()->routeIs('dcs.stamp.*'),
                ],
            ];
        }
        // 6. Database
        elseif (request()->routeIs('dcs.database.*')) {
            $sectionTitle = 'Database';
            $tabs = [
                [
                    'label' => 'Database',
                    'url' => route('dcs.database.index'),
                    'active' => request()->routeIs('dcs.database.*'),
                ],
            ];
        }
        // 6b. Admin DCS Curriculum & Courses
        elseif (request()->routeIs('dcs.curricula')) {
            $sectionTitle = 'Curriculum & Courses';
            $tabs = [
                [
                    'label' => 'Curriculum & Courses',
                    'url' => route('dcs.curricula'),
                    'active' => true,
                ],
            ];
        }
        // 6a. Random Check
        elseif (request()->routeIs('dcs.random-check*')) {
            $sectionTitle = 'Random Check';
            $tabs = [
                [
                    'label' => 'Random Check',
                    'url' => route('dcs.random-check'),
                    'active' => request()->routeIs('dcs.random-check*'),
                ],
            ];
        }
        // 6b. Manage Files (Drive registry debug)
        elseif (request()->routeIs('dcs.manage-files')) {
            $sectionTitle = 'Manage Files';
            $tabs = [
                [
                    'label' => 'Manage Files',
                    'url' => route('dcs.manage-files'),
                    'active' => request()->routeIs('dcs.manage-files'),
                ],
            ];
        }
        // 7. Settings
        elseif (request()->routeIs('dcs.settings.*')) {
            $sectionTitle = 'Settings';
            $tabs = [
                [
                    'label' => 'Settings',
                    'url' => route('dcs.settings.index'),
                    'active' => request()->routeIs('dcs.settings.*'),
                ],
            ];
        }
    } elseif ($system === 'admin') {
        $perms = auth()->user()?->permissions;
        $isSadm = $perms?->is_sadm ?? false;

        // 1. Management Section (Users, Roles, Offices)
        if (request()->routeIs('admin.accounts.*')) {
            $sectionTitle = 'Management';
            $tabs = [
                [
                    'label' => 'Users',
                    'url' => route('admin.accounts.users'),
                    'active' => request()->routeIs('admin.accounts.users'),
                ],
                [
                    'label' => 'Roles',
                    'url' => route('admin.accounts.roles'),
                    'active' => request()->routeIs('admin.accounts.roles'),
                ],
                [
                    'label' => 'Offices',
                    'url' => route('admin.accounts.offices'),
                    'active' => request()->routeIs('admin.accounts.offices'),
                ],
            ];
        }
        // 2. Activity Logs Group (with Category Switcher Pills: Systems | DTS | RDP | DCS | Messify)
        elseif (request()->routeIs('admin.activity.*')) {
            $sectionTitle = 'Activity Logs';
            
            $categoryTabs = [
                [
                    'label' => 'Systems',
                    'icon' => 'fa-solid fa-server',
                    'url' => route('admin.activity.logins'),
                    'active' => request()->routeIs('admin.activity.logins') || request()->routeIs('admin.activity.account-changes') || request()->routeIs('admin.activity.file-uploads') || request()->routeIs('admin.activity.notifications'),
                ],
                [
                    'label' => 'DTS',
                    'icon' => 'fa-solid fa-file-lines',
                    'url' => route('admin.activity.dts.transaction-logs'),
                    'active' => request()->routeIs('admin.activity.dts.*'),
                ],
                [
                    'label' => 'RDP',
                    'icon' => 'fa-solid fa-box-archive',
                    'url' => route('admin.activity.rdp.records-logs'),
                    'active' => request()->routeIs('admin.activity.rdp.*'),
                ],
                [
                    'label' => 'DCS',
                    'icon' => 'fa-solid fa-stamp',
                    'url' => route('admin.activity.dcs.activity-logs'),
                    'active' => request()->routeIs('admin.activity.dcs.*'),
                ],
                [
                    'label' => 'Chatify',
                    'icon' => 'fa-solid fa-comments',
                    'url' => route('admin.activity.chat-audit'),
                    'active' => request()->routeIs('admin.activity.chat-audit'),
                ],
            ];

            // Sub-tabs for Systems
            if (request()->routeIs('admin.activity.logins') || request()->routeIs('admin.activity.account-changes') || request()->routeIs('admin.activity.file-uploads') || request()->routeIs('admin.activity.notifications')) {
                $tabs = [
                    [
                        'label' => 'Logins',
                        'url' => route('admin.activity.logins'),
                        'active' => request()->routeIs('admin.activity.logins'),
                    ],
                    [
                        'label' => 'Account Changes',
                        'url' => route('admin.activity.account-changes'),
                        'active' => request()->routeIs('admin.activity.account-changes'),
                    ],
                    [
                        'label' => 'File Uploads',
                        'url' => route('admin.activity.file-uploads'),
                        'active' => request()->routeIs('admin.activity.file-uploads'),
                    ],
                    [
                        'label' => 'Notifications',
                        'url' => route('admin.activity.notifications'),
                        'active' => request()->routeIs('admin.activity.notifications'),
                    ],
                ];
            }
            // Sub-tabs for DTS
            elseif (request()->routeIs('admin.activity.dts.*')) {
                $tabs = [
                    [
                        'label' => 'Transaction Logs',
                        'url' => route('admin.activity.dts.transaction-logs'),
                        'active' => request()->routeIs('admin.activity.dts.transaction-logs'),
                    ],
                    [
                        'label' => 'Update Logs',
                        'url' => route('admin.activity.dts.update-logs'),
                        'active' => request()->routeIs('admin.activity.dts.update-logs'),
                    ],
                    [
                        'label' => 'Flow Logs',
                        'url' => route('admin.activity.dts.flow-logs'),
                        'active' => request()->routeIs('admin.activity.dts.flow-logs'),
                    ],
                ];
            }
            // Sub-tabs for RDP
            elseif (request()->routeIs('admin.activity.rdp.*')) {
                $tabs = [
                    [
                        'label' => 'Records Logs',
                        'url' => route('admin.activity.rdp.records-logs'),
                        'active' => request()->routeIs('admin.activity.rdp.records-logs'),
                    ],
                    [
                        'label' => 'Volume Conversion Logs',
                        'url' => route('admin.activity.rdp.volume-conversion-logs'),
                        'active' => request()->routeIs(['admin.activity.rdp.volume-conversion-logs', 'admin.activity.rdp.update-logs']),
                    ],
                    [
                        'label' => 'Record Series Logs',
                        'url' => route('admin.activity.rdp.record-series-logs'),
                        'active' => request()->routeIs('admin.activity.rdp.record-series-logs'),
                    ],
                ];
            }
            // Sub-tabs for DCS
            elseif (request()->routeIs('admin.activity.dcs.*')) {
                $tabs = [
                    [
                        'label' => 'Activity Logs',
                        'url' => route('admin.activity.dcs.activity-logs'),
                        'active' => request()->routeIs('admin.activity.dcs.activity-logs'),
                    ],
                ];
            }
            // Sub-tabs for Messify
            elseif (request()->routeIs('admin.activity.chat-audit')) {
                $tabs = [
                    [
                        'label' => 'Audit Trail',
                        'url' => route('admin.activity.chat-audit'),
                        'active' => request()->routeIs('admin.activity.chat-audit'),
                    ],
                ];
            }
        }
        // 6. Subsystems Section
        elseif (request()->routeIs('admin.subsystems.*')) {
            $sectionTitle = 'Subsystems';
            $tabs = [
                [
                    'label' => 'Manage Subsystems',
                    'url' => route('admin.subsystems.manage'),
                    'active' => request()->routeIs('admin.subsystems.manage', 'admin.subsystems.add', 'admin.subsystems.activate', 'admin.subsystems.deactivate'),
                ],
                [
                    'label' => 'Changes Logs',
                    'url' => route('admin.subsystems.changes-logs'),
                    'active' => request()->routeIs('admin.subsystems.changes-logs'),
                ],
                [
                    'label' => 'Patch Notes',
                    'url' => route('admin.subsystems.patch-notes'),
                    'active' => request()->routeIs('admin.subsystems.patch-notes'),
                ],
            ];
        }
        // 7. Document Tracking Systems Section
        elseif (request()->routeIs('admin.dts.*')) {
            $sectionTitle = 'Document Tracking Systems';
            $tabs = [
                [
                    'label' => 'Transaction Flows',
                    'url' => route('admin.dts.transaction-flows'),
                    'active' => request()->routeIs('admin.dts.transaction-flows'),
                ],
                [
                    'label' => 'Action Options',
                    'url' => route('admin.dts.action-options'),
                    'active' => request()->routeIs('admin.dts.action-options'),
                ],
            ];
        }
        // 8. Records Disposition Program Section
        elseif (request()->routeIs('admin.rdp.*')) {
            $sectionTitle = 'Records Disposition Program';
            $tabs = [
                [
                    'label' => 'Volume Conversions',
                    'url' => route('admin.rdp.conversions'),
                    'active' => request()->routeIs('admin.rdp.conversions'),
                ],
                [
                    'label' => 'Record Series',
                    'url' => route('admin.rdp.record-series'),
                    'active' => request()->routeIs('admin.rdp.record-series'),
                ],
                [
                    'label' => 'Series Brackets',
                    'url' => route('admin.rdp.brackets'),
                    'active' => request()->routeIs('admin.rdp.brackets'),
                ],
                [
                    'label' => 'Remark Key Triggers',
                    'url' => route('admin.rdp.remark-key-triggers'),
                    'active' => request()->routeIs('admin.rdp.remark-key-triggers'),
                ],
            ];
        }
        // 8b. Document Control System Section
        elseif (request()->routeIs('admin.dcs.*')) {
            $sectionTitle = 'Document Control System';
            $tabs = [
                [
                    'label' => 'Document Types',
                    'url' => route('admin.dcs.settings'),
                    'active' => request()->routeIs('admin.dcs.settings'),
                ],
                [
                    'label' => 'Signatories',
                    'url' => route('admin.dcs.signatories'),
                    'active' => request()->routeIs('admin.dcs.signatories'),
                ],
                [
                    'label' => 'Form Templates',
                    'url' => route('admin.dcs.form-templates'),
                    'active' => request()->routeIs('admin.dcs.form-templates'),
                ],
                [
                    'label' => 'Audit & Edit History',
                    'url' => route('admin.dcs.audit-history'),
                    'active' => request()->routeIs('admin.dcs.audit-history'),
                ],
                [
                    'label' => 'ISO & Storage Health',
                    'url' => route('admin.dcs.compliance-health'),
                    'active' => request()->routeIs('admin.dcs.compliance-health'),
                ],
            ];
        }
        // 9. Server Settings Section
        elseif (request()->routeIs('admin.server-settings.*')) {
            $sectionTitle = 'Server Settings';
            $tabs = [
                [
                    'label' => 'Current Server',
                    'url' => route('admin.server-settings.current'),
                    'active' => request()->routeIs('admin.server-settings.current'),
                ],
                [
                    'label' => 'Server Diagnostic & Telemetry',
                    'url' => route('admin.server-settings.diagnostic'),
                    'active' => request()->routeIs('admin.server-settings.diagnostic'),
                ],
            ];
            if ($isSadm || ($perms?->is_developer ?? false)) {
                $tabs[] = [
                    'label' => 'Terminal',
                    'url' => route('admin.server-settings.terminal'),
                    'active' => request()->routeIs('admin.server-settings.terminal'),
                ];
            }
        }
    }
@endphp

@if((auth()->user()?->enableTopTabs() ?? true) && (!empty($tabs) || !empty($categoryTabs)))
<style>
    @media print {
        .top-nav-tabs-wrapper,
        .dcs-top-tabs-host {
            display: none !important;
        }
    }
</style>
<div class="top-nav-tabs-wrapper no-print" data-system="{{ $system }}">
    <div class="top-nav-tabs-container">
        @if(!empty($categoryTabs))
            <div class="top-nav-category-group">
                @foreach($categoryTabs as $cat)
                    <a href="{{ $cat['url'] }}" 
                       class="top-nav-category-pill {{ $cat['active'] ? 'active' : '' }}"
                       title="{{ $cat['label'] }} Activity Logs">
                        @if(!empty($cat['icon']))
                            <i class="{{ $cat['icon'] }}"></i>
                        @endif
                        <span>{{ $cat['label'] }}</span>
                    </a>
                @endforeach
            </div>
            <div class="top-nav-category-divider"></div>
        @endif

        @foreach($tabs as $tab)
            @php
                $tabBadge = (int) ($tab['badge'] ?? 0);
                $tabBadgeAttr = (string) ($tab['badgeAttr'] ?? '');
            @endphp
            <a href="{{ $tab['url'] }}"
               class="top-nav-tab-item {{ $tab['active'] ? 'active' : '' }}"
               title="{{ $tab['label'] }}{{ $tabBadge > 0 ? ' · '.$tabBadge : '' }}">
                <span class="top-nav-tab-label">{{ $tab['label'] }}</span>
                @if(array_key_exists('badge', $tab))
                    <span
                        class="top-nav-tab-badge"
                        @if($tabBadgeAttr !== '') {{ $tabBadgeAttr }} @endif
                        style="{{ $tabBadge > 0 ? '' : 'display:none;' }}"
                        @if($tabBadge < 1) hidden @endif
                    >{{ $tabBadge }}</span>
                @endif
                @if($tab['active'])
                    <span class="top-nav-tab-indicator"></span>
                @endif
            </a>
        @endforeach

        @if(
            $system === 'dcs'
            && auth()->check()
            && !\App\Helpers\RegisterQueryHelper::isLimitedDcsUser()
            && !\App\Helpers\RegisterQueryHelper::isDcsPathPending()
        )
            <button
                type="button"
                class="top-nav-cal-btn"
                x-data
                @click.stop="$store.dcsCal?.toggle?.()"
                :aria-expanded="($store.dcsCal?.open || false).toString()"
                :title="($store.dcsCal?.open ? 'Hide calendar' : 'Show calendar')"
                aria-label="Calendar"
            >
                <i
                    class="fa-solid"
                    :class="$store.dcsCal?.open ? 'fa-xmark' : 'fa-calendar-plus'"
                    aria-hidden="true"
                ></i>
            </button>
        @endif
    </div>
</div>
@endif
