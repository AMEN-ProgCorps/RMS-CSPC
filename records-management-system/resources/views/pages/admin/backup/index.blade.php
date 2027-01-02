<?php

use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

new #[Layout('layouts.admin')] #[Title('Admin Console - Backup & Recovery Manager')] class extends Component {
    use WithFileUploads;

    public string $successMessage = '';
    public string $errorMessage = '';

    // Backup & Recovery System State
    public array $backupsList = [];
    public string $backupStatus = 'unknown';
    public string $backupTestResult = '';
    public $uploadedBackupFile = null;
    public string $selectedTargetBackup = '';
    public bool $showRevertConfirmModal = false;
    public bool $showDeleteConfirmModal = false;
    public string $deleteTargetFilename = '';
    public string $deleteTargetType = '';
    public string $deleteTargetLocation = '';
    public string $deleteTargetSize = '';
    public bool $isBackupProcessing = false;
    public string $backupConfirmInput = '';

    // Live Reverting State (Preload Modal Style)
    public bool $isReverting = false;
    public int $revertProgress = 0;
    public string $revertCurrentTable = '';
    public int $revertCurrentIndex = 0;
    public array $revertTablesList = [];
    public array $revertLogs = [];
    public string $revertTargetFilename = '';

    // Backup Selection & Modal State
    public bool $showCreateBackupModal = false;
    public string $customBackupLabel = '';
    public string $backupMode = 'full'; // 'full' or 'selective'
    public array $selectedBackupCategories = [
        'users',
        'offices',
        'roles',
        'flows',
        'dts',
        'rdp',
        'dcs_catalogs',
        'dcs',
        'chat',
        'logs'
    ];

    // Automated Backup Schedule State
    public bool $scheduleEnabled = false;
    public string $scheduleFrequency = 'daily'; // 'daily', 'weekly', 'end_of_month', 'monthly'
    public string $scheduleTime = '23:59';
    public int $scheduleDayOfWeek = 0; // 0 = Sunday
    public string $scheduleDayOfMonth = 'last_day';
    public bool $scheduleTargetLocal = true;
    public bool $scheduleTargetNas = true;
    public bool $scheduleTargetGoogle = true;
    public int $scheduleRetentionCount = 30;
    public ?string $scheduleLastRun = null;
    public ?string $scheduleLastStatus = null;
    public ?string $scheduleNextRun = null;
    public ?string $scheduleLastMessage = null;
    public bool $isSavingSchedule = false;

    // Pagination & Search Filter State
    public int $currentPage = 1;
    public int $perPage = 5;
    public string $search = '';
    public string $filterType = 'all'; // 'all', 'full', 'selective'
    public string $filterSource = 'all'; // 'all', 'google', 'local', 'nas'

    /**
     * Enforces Super Administrator authorization on every request and action.
     * @return void
     */
    public function boot(): void
    {
        abort_unless(auth()->user()?->permissions?->is_sadm, 403, 'Unauthorized. Backup & Recovery is restricted to Super Administrators.');
    }

    /**
     * Initializes component state, authorization gates, and default configurations.
     * @return void
     */
    public function mount(): void
    {
        $this->loadScheduleSettings();
        $this->checkBackups();
    }

    /**
     * Retrieves and populates schedule settings data.
     * @return void
     */
    public function loadScheduleSettings(): void
    {
        $settings = \App\Services\BackupScheduleService::getSettings();
        $this->scheduleEnabled = (bool) ($settings['enabled'] ?? false);
        $this->scheduleFrequency = (string) ($settings['frequency'] ?? 'daily');
        $this->scheduleTime = (string) ($settings['time'] ?? '23:59');
        $this->scheduleDayOfWeek = (int) ($settings['day_of_week'] ?? 0);
        $this->scheduleDayOfMonth = (string) ($settings['day_of_month'] ?? 'last_day');
        $this->scheduleTargetLocal = (bool) ($settings['target_local'] ?? true);
        $this->scheduleTargetNas = (bool) ($settings['target_nas'] ?? true);
        $this->scheduleTargetGoogle = (bool) ($settings['target_google'] ?? true);
        $this->scheduleRetentionCount = (int) ($settings['retention_count'] ?? 30);
        $this->scheduleLastRun = $settings['last_run_at'] ?? null;
        $this->scheduleLastStatus = $settings['last_run_status'] ?? null;
        $this->scheduleLastMessage = $settings['last_run_message'] ?? null;
        $this->scheduleNextRun = \App\Services\BackupScheduleService::calculateNextRun();
    }

    /**
     * Toggles the schedule enabled setting or state.
     * @return void
     */
    public function toggleScheduleEnabled(): void
    {
        $this->scheduleEnabled = !$this->scheduleEnabled;
        $this->saveScheduleSettings();
    }

    /**
     * Persists schedule settings changes to the database.
     * @return void
     */
    public function saveScheduleSettings(): void
    {
        $this->isSavingSchedule = true;
        $saved = \App\Services\BackupScheduleService::saveSettings([
            'enabled' => $this->scheduleEnabled,
            'frequency' => $this->scheduleFrequency,
            'time' => $this->scheduleTime,
            'day_of_week' => $this->scheduleDayOfWeek,
            'day_of_month' => $this->scheduleDayOfMonth,
            'target_local' => $this->scheduleTargetLocal,
            'target_nas' => $this->scheduleTargetNas,
            'target_google' => $this->scheduleTargetGoogle,
            'retention_count' => $this->scheduleRetentionCount,
        ]);

        $this->loadScheduleSettings();
        $this->isSavingSchedule = false;

        if ($saved) {
            $statusText = $this->scheduleEnabled ? 'Active & Scheduled' : 'Paused (NAS Maintenance Mode)';
            $this->successMessage = "Automated backup schedule configuration saved successfully. Schedule is currently {$statusText}.";
        } else {
            $this->errorMessage = 'Failed to save backup schedule configuration to database.';
        }
    }

    /**
     * Triggers scheduled backup now.
     * @return void
     */
    public function triggerScheduledBackupNow(): void
    {
        $this->isBackupProcessing = true;
        $this->successMessage = '';
        $this->errorMessage = '';

        try {
            $result = \App\Services\BackupScheduleService::executeScheduledBackup(true, auth()->user()->username ?? 'Admin UI');

            $this->loadScheduleSettings();
            $this->checkBackups();

            if ($result['success']) {
                $filename = $result['filename'] ?? 'backup';
                $recs = number_format($result['total_records'] ?? 0);
                $this->successMessage = "🎉 Automated backup test executed successfully! Created snapshot [{$filename}] with {$recs} records and dispatched to configured storage targets.";
            } else {
                $this->errorMessage = "Scheduled backup test failed: " . ($result['message'] ?? 'Unknown error');
            }
        } catch (\Throwable $e) {
            $this->errorMessage = "Execution error: " . $e->getMessage();
        }

        $this->isBackupProcessing = false;
    }

    /**
     * Lifecycle hook executed after updating the search property.
     * @return void
     */
    public function updatedSearch(): void
    {
        $this->currentPage = 1;
    }

    /**
     * Lifecycle hook executed after updating the filter type property.
     * @return void
     */
    public function updatedFilterType(): void
    {
        $this->currentPage = 1;
    }

    /**
     * Lifecycle hook executed after updating the filter source property.
     * @return void
     */
    public function updatedFilterSource(): void
    {
        $this->currentPage = 1;
    }

    /**
     * Lifecycle hook executed after updating the per page property.
     * @return void
     */
    public function updatedPerPage(): void
    {
        $this->currentPage = 1;
    }

    /**
     * Sets the active page.
     *
     * @param int $page
     *
     * @return void
     */
    public function setPage(int $page): void
    {
        $totalPages = $this->getTotalPages();
        $this->currentPage = max(1, min($page, $totalPages));
    }

    /**
     * Previous page.
     * @return void
     */
    public function previousPage(): void
    {
        if ($this->currentPage > 1) {
            $this->currentPage--;
        }
    }

    /**
     * Nexts page.
     * @return void
     */
    public function nextPage(): void
    {
        if ($this->currentPage < $this->getTotalPages()) {
            $this->currentPage++;
        }
    }

    /**
     * Resets filters and clears active selections.
     * @return void
     */
    public function resetFilters(): void
    {
        $this->search = '';
        $this->filterType = 'all';
        $this->filterSource = 'all';
        $this->currentPage = 1;
    }

    /**
     * Retrieves and populates filtered backups data.
     * @return array
     */
    public function getFilteredBackups(): array
    {
        $list = $this->backupsList;

        if (!empty(trim($this->search))) {
            $term = strtolower(trim($this->search));
            $list = array_filter($list, function ($item) use ($term) {
                return str_contains(strtolower($item['filename']), $term)
                    || str_contains(strtolower($item['custom_label'] ?? ''), $term)
                    || str_contains(strtolower($item['date_formatted']), $term)
                    || str_contains(strtolower($item['type']), $term)
                    || str_contains(strtolower($item['source']), $term)
                    || str_contains(strtolower($item['size_formatted']), $term);
            });
        }

        if ($this->filterType === 'full') {
            $list = array_filter($list, fn($item) => ($item['type'] ?? '') === 'Full Snapshot');
        } elseif ($this->filterType === 'selective') {
            $list = array_filter($list, fn($item) => ($item['type'] ?? '') === 'Selective');
        }

        if ($this->filterSource === 'google') {
            $list = array_filter($list, fn($item) => str_contains($item['source'] ?? '', 'Google Drive'));
        } elseif ($this->filterSource === 'local') {
            $list = array_filter($list, fn($item) => str_contains($item['source'] ?? '', 'Local Only'));
        } elseif ($this->filterSource === 'nas') {
            $list = array_filter($list, fn($item) => str_contains($item['source'] ?? '', 'NAS'));
        }

        return array_values($list);
    }

    /**
     * Retrieves and populates total filtered count data.
     * @return int
     */
    public function getTotalFilteredCount(): int
    {
        return count($this->getFilteredBackups());
    }

    /**
     * Retrieves and populates total pages data.
     * @return int
     */
    public function getTotalPages(): int
    {
        $count = $this->getTotalFilteredCount();
        return max(1, (int) ceil($count / $this->perPage));
    }

    /**
     * Retrieves and populates paginated backups data.
     * @return array
     */
    public function getPaginatedBackups(): array
    {
        $filtered = $this->getFilteredBackups();
        $totalPages = $this->getTotalPages();
        if ($this->currentPage > $totalPages) {
            $this->currentPage = $totalPages;
        }

        $offset = ($this->currentPage - 1) * $this->perPage;
        return array_slice($filtered, $offset, $this->perPage);
    }

    /**
     * Retrieves and populates backup category definitions data.
     * @return array
     */
    public function getBackupCategoryDefinitions(): array
    {
        return [
            'users' => [
                'name' => 'Users & Accounts',
                'description' => 'User login accounts, profiles, security logs, tracking devices & security keys',
                'icon' => 'fa-solid fa-users',
                'color' => '#2563eb',
                'tables' => ['sys_account', 'sys_account_details', 'sys_security_logs', 'sys_security_status', 'sys_tracking_devices_log'],
            ],
            'offices' => [
                'name' => 'Offices & Organizational Structure',
                'description' => 'Campus offices, units, clusters & external source offices',
                'icon' => 'fa-solid fa-building-columns',
                'color' => '#0891b2',
                'tables' => ['sys_office', 'sys_cluster', 'dts_source_office'],
            ],
            'roles' => [
                'name' => 'Roles, Clearances & System Settings',
                'description' => 'Role clearances, subsystem versions, global system config & personal settings',
                'icon' => 'fa-solid fa-sliders',
                'color' => '#7c3aed',
                'tables' => ['sys_condition_key', 'sys_condition_details', 'sys_condition_defaults', 'sys_subsystems', 'sys_subsystem_versions_log', 'sys_system_settings', 'sys_personal_settings'],
            ],
            'flows' => [
                'name' => 'Transaction Flows',
                'description' => 'DTS routing flows, sequence rankings, hub predefined data, action options & email access configs',
                'icon' => 'fa-solid fa-route',
                'color' => '#d97706',
                'tables' => ['dts_transaction_flow', 'dts_sequence_list', 'dts_hub_flow_datas', 'dts_action_options', 'dts_email_access'],
            ],
            'dts' => [
                'name' => 'Document Tracking System (DTS)',
                'description' => 'Transactions, document trans, copy-furnished targets, QR codes, revisions & logs',
                'icon' => 'fa-solid fa-file-contract',
                'color' => '#059669',
                'tables' => ['dts_transactions', 'dts_transaction_details', 'dts_document_trans', 'sys_document_data', 'dts_copy_filled_transaction', 'dts_copy_filled_to_office', 'dts_qr_code', 'dts_transaction_version', 'dts_requestor_history', 'dts_transaction_logs', 'dts_transaction_log_types'],
            ],
            'rdp' => [
                'name' => 'Records Disposition Package (RDP)',
                'description' => 'Archival records, document records, retention periods, series brackets & folder configs',
                'icon' => 'fa-solid fa-box-archive',
                'color' => '#475569',
                'tables' => ['rdp_record', 'rdp_record_series', 'rdp_record_series_brackets', 'rdp_record_series_type', 'rdp_recorded_value', 'rdp_frequence_use', 'rdp_restriction_type', 'rdp_utility_medium', 'rdp_time_value', 'rdp_volume_value', 'rdp_volume_conversion', 'rdp_document_record', 'rdp_duplication_section', 'rdp_grouped_record', 'rdp_grouped_record_series', 'rdp_pending_record', 'rdp_pending_record_series', 'rdp_pending_status', 'rdp_period_covered', 'rdp_retention_period', 'rdp_utility_manager', 'sys_folder_data', 'rdp_main_pending_id', 'rdp_remark_key_triggers', 'rdp_remarks_logic', 'rdp_location_suggestion'],
            ],
            'dcs_catalogs' => [
                'name' => 'DCS Catalogs & Templates (No Documents)',
                'description' => 'Document types, version types, originators, colleges, programs, curricula, semesters, school years, year levels, faculties, courses, checklists, approval bodies, distribution groups, signatories, stamps, form templates & calendar',
                'icon' => 'fa-solid fa-layer-group',
                'color' => '#4f46e5',
                'tables' => [
                    'dcs_doc_types', 'dcs_version_type', 'dcs_originators', 'dcs_colleges', 'dcs_programs',
                    'dcs_program_curricula',
                    'dcs_semesters', 'dcs_school_years', 'dcs_year_levels', 'dcs_custom_stamps',
                    'dcs_faculties', 'dcs_faculty_colleges',
                    'dcs_program_courses', 'dcs_course_equivalencies', 'dcs_program_course_faculties',
                    'dcs_checklist_types', 'dcs_checklist_version', 'dcs_approval_body',
                    'dcs_distribution_office_groups', 'dcs_distribution_office_group_items',
                    'dcs_signatory_templates', 'dcs_signatory_template_fields',
                    'dcs_print_form_templates', 'dcs_print_form_template_revisions',
                    'dcs_report_templates',
                    'dcs_db_custom_columns',
                    'dcs_calendar_categories', 'dcs_calendar_events',
                ],
            ],
            'dcs' => [
                'name' => 'DCS Documents & Operations',
                'description' => 'Registered documents, masterlist, DRF/DCN requests, office intake, form/logbook & copy requests, distribution, retrieval, syllabi, stamps, OPCR, random checks, reports, edit history & activity logs',
                'icon' => 'fa-solid fa-file-circle-check',
                'color' => '#1d4ed8',
                'tables' => [
                    'dcs_document_requests', 'dcs_approval_records', 'dcs_document_change_notice', 'dcs_doc_revision',
                    'dcs_dcn_reviewers', 'dcs_dcn_approvals',
                    'dcs_document_request_form', 'dcs_office_intake_drf', 'dcs_office_intake_dcn',
                    'dcs_office_drf_batch_items', 'dcs_office_intake_trails',
                    'dcs_office_drf_offices', 'dcs_office_drf_distribute_offices', 'dcs_office_drf_originators',
                    'dcs_office_dcn_offices', 'dcs_office_dcn_reviewers', 'dcs_office_dcn_approvals', 'dcs_office_dcn_originators',
                    'dcs_form_logbook_requests', 'dcs_form_logbook_request_logs',
                    'dcs_copy_requests', 'dcs_copy_request_logs', 'dcs_office_hidden_suggestions',
                    'dcs_db_custom_column_values', 'dcs_intake_review_links',
                    'dcs_document_distribution', 'dcs_document_retrieval',
                    'dcs_masterlist_registration', 'dcs_masterlist_keywords', 'dcs_masterlist_originators',
                    'dcs_syllabi', 'dcs_syllabi_drf', 'dcs_syllabi_monitoring_status',
                    'dcs_document_stamps',
                    'dcs_opcr_ratings', 'dcs_monitoring_remarks',
                    'dcs_generated_reports', 'dcs_generated_report_filters',
                    'dcs_drf_offices', 'dcs_distribution_offices', 'dcs_retrieval_offices', 'dcs_dcn_offices',
                    'dcs_masterlist_source_offices', 'dcs_masterlist_related_docs',
                    'dcs_doc_no_shifts', 'dcs_doc_no_shift_lines',
                    'dcs_document_edit_history', 'dcs_document_edit_history_changes',
                    'dcs_random_check_schedules', 'dcs_random_checks', 'dcs_random_check_items',
                    'dcs_activity_events', 'dcs_activity_event_meta',
                ],
            ],
            'chat' => [
                'name' => 'Messify & Messaging System',
                'description' => 'Conversations, direct & group messages, reactions, read markers, chat backups & legal agreements',
                'icon' => 'fa-solid fa-comments',
                'color' => '#e11d48',
                'tables' => ['messify_chat_conversations', 'messify_chat_messages', 'messify_chat_reactions', 'messify_chat_read_markers', 'messify_chat_backup', 'chat_notifications', 'messify_chat_legal_agreements'],
            ],
            'logs' => [
                'name' => 'Audit Trails & System Logs',
                'description' => 'Admin action history, security login logs, chat audit logs, notifications & system tracking logs',
                'icon' => 'fa-solid fa-clipboard-list',
                'color' => '#4b5563',
                'tables' => ['sys_admin_logs', 'sys_security_logs', 'messify_chat_audit_logs', 'sys_notifications', 'sys_notification_div', 'sys_notif_content', 'dts_transaction_logs'],
            ],
        ];
    }

    /**
     * Displays the create backup modal.
     * @return void
     */
    public function openCreateBackupModal(): void
    {
        $this->showCreateBackupModal = true;
        $this->customBackupLabel = '';
        $this->successMessage = '';
        $this->errorMessage = '';
    }

    /**
     * Selects all categories and populates the details panel.
     * @return void
     */
    public function selectAllCategories(): void
    {
        $this->selectedBackupCategories = array_keys($this->getBackupCategoryDefinitions());
    }

    /**
     * Deselects all categories.
     * @return void
     */
    public function deselectAllCategories(): void
    {
        $this->selectedBackupCategories = [];
    }

    /**
     * Selects only the DCS Catalogs & Templates category (excludes all DCS documents).
     * @return void
     */
    public function selectDcsCatalogsOnly(): void
    {
        $this->backupMode = 'selective';
        $this->selectedBackupCategories = ['dcs_catalogs'];
    }

    /**
     * Ensures backup directories exist.
     * @return void
     */
    public function ensureBackupDirectoriesExist(): void
    {
        // 1. Check & create local storage/app/backups folder
        try {
            if (!\Illuminate\Support\Facades\Storage::disk('local')->exists('backups')) {
                \Illuminate\Support\Facades\Storage::disk('local')->makeDirectory('backups');
            }
        } catch (\Throwable $e) {
            logger()->warning("Failed creating local backups folder: " . $e->getMessage());
        }

        // 2. Check & create Google Drive backup/ folder
        try {
            if (!\Illuminate\Support\Facades\Storage::disk('google')->exists('backup')) {
                \Illuminate\Support\Facades\Storage::disk('google')->makeDirectory('backup');
            }
        } catch (\Throwable $e) {
            logger()->warning("Failed creating Google Drive backup folder: " . $e->getMessage());
        }
    }

    /**
     * Validates and verifies backups.
     * @return void
     */
    public function checkBackups(): void
    {
        @set_time_limit(180);
        @ini_set('max_execution_time', '180');

        $this->isBackupProcessing = true;
        $this->backupTestResult = '';
        $this->backupsList = [];

        try {
            $this->ensureBackupDirectoriesExist();

            $foundBackups = [];

            // 1. Scan Local storage/app/backups folder first (instant disk I/O)
            try {
                $localFiles = \Illuminate\Support\Facades\Storage::disk('local')->files('backups');
                foreach ($localFiles as $file) {
                    $filename = basename($file);
                    $isZip = str_ends_with(strtolower($filename), '.zip');
                    if ($isZip || str_ends_with($filename, '.json') || str_starts_with($filename, 'rms_backup_') || str_contains($filename, 'rms_backup_')) {
                        $size = \Illuminate\Support\Facades\Storage::disk('local')->size($file);
                        $lastModified = \Illuminate\Support\Facades\Storage::disk('local')->lastModified($file);
                        $isCustom = str_contains($filename, 'custom');

                        $customLabel = null;
                        if (preg_match('/^\[(.*?)\](.*)$/', $filename, $matches)) {
                            $customLabel = $matches[1];
                        }

                        $foundBackups[$filename] = [
                            'filename' => $filename,
                            'custom_label' => $customLabel,
                            'path' => $file,
                            'source' => 'Local Only',
                            'source_icon' => 'fa-solid fa-hard-drive',
                            'source_color' => '#64748b',
                            'type' => $isZip ? 'DCS Files (.zip)' : ($isCustom ? 'Selective' : 'Full Snapshot'),
                            'type_badge' => $isZip
                                ? 'background: #eef2ff; color: #3730a3; border: 1px solid #c7d2fe;'
                                : ($isCustom ? 'background: #fff7ed; color: #c2410c; border: 1px solid #ffedd5;' : 'background: #f0fdf4; color: #15803d; border: 1px solid #dcfce7;'),
                            'type_icon' => $isZip ? 'fa-solid fa-file-zipper' : ($isCustom ? 'fa-solid fa-filter' : 'fa-solid fa-database'),
                            'size_formatted' => $this->formatBytes($size),
                            'size' => $size,
                            'last_modified' => $lastModified,
                            'date_formatted' => date('M d, Y h:i A', $lastModified),
                        ];
                    }
                }
            } catch (\Throwable $e) {
                logger()->warning("Check local backups warning: " . $e->getMessage());
            }

            // 2. Scan S3 / NAS Silo backups/ folder
            try {
                if (\Illuminate\Support\Facades\Storage::disk('s3')->exists('backups')) {
                    $nasFiles = \Illuminate\Support\Facades\Storage::disk('s3')->files('backups');
                    foreach ($nasFiles as $file) {
                        $filename = basename($file);
                        $isZip = str_ends_with(strtolower($filename), '.zip');
                        if ($isZip || str_ends_with($filename, '.json') || str_starts_with($filename, 'rms_backup_') || str_contains($filename, 'rms_backup_')) {
                            if (isset($foundBackups[$filename])) {
                                $currentSource = $foundBackups[$filename]['source'];
                                if (!str_contains($currentSource, 'NAS')) {
                                    $foundBackups[$filename]['source'] = $currentSource . ' + NAS Silo';
                                }
                            } else {
                                $size = \Illuminate\Support\Facades\Storage::disk('s3')->size($file);
                                $lastModified = \Illuminate\Support\Facades\Storage::disk('s3')->lastModified($file);
                                $isCustom = str_contains($filename, 'custom');

                                $customLabel = null;
                                if (preg_match('/^\[(.*?)\](.*)$/', $filename, $matches)) {
                                    $customLabel = $matches[1];
                                }

                                $foundBackups[$filename] = [
                                    'filename' => $filename,
                                    'custom_label' => $customLabel,
                                    'path' => $file,
                                    'source' => 'S3 / NAS Silo',
                                    'source_icon' => 'fa-solid fa-server',
                                    'source_color' => '#8b5cf6',
                                    'type' => $isZip ? 'DCS Files (.zip)' : ($isCustom ? 'Selective' : 'Full Snapshot'),
                                    'type_badge' => $isZip
                                        ? 'background: #eef2ff; color: #3730a3; border: 1px solid #c7d2fe;'
                                        : ($isCustom ? 'background: #fff7ed; color: #c2410c; border: 1px solid #ffedd5;' : 'background: #f0fdf4; color: #15803d; border: 1px solid #dcfce7;'),
                                    'type_icon' => $isZip ? 'fa-solid fa-file-zipper' : ($isCustom ? 'fa-solid fa-filter' : 'fa-solid fa-database'),
                                    'size_formatted' => $this->formatBytes($size),
                                    'size' => $size,
                                    'last_modified' => $lastModified,
                                    'date_formatted' => date('M d, Y h:i A', $lastModified),
                                ];
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                logger()->warning("Check S3 / NAS backups warning: " . $e->getMessage());
            }

            // 3. Scan Google Drive backup/ folder via listContents (single API call with metadata)
            try {
                $googleItems = \Illuminate\Support\Facades\Storage::disk('google')->listContents('backup');
                foreach ($googleItems as $item) {
                    if (!$item->isFile()) continue;
                    $file = $item->path();
                    $filename = basename($file);
                    $isZip = str_ends_with(strtolower($filename), '.zip');
                    if ($isZip || str_ends_with($filename, '.json') || str_starts_with($filename, 'rms_backup_') || str_contains($filename, 'rms_backup_')) {
                        if (isset($foundBackups[$filename])) {
                            $foundBackups[$filename]['source'] = 'Google Drive & Local';
                            $foundBackups[$filename]['source_icon'] = 'fa-solid fa-cloud-arrow-down';
                            $foundBackups[$filename]['source_color'] = '#059669';
                        } else {
                            $size = $item->fileSize() ?? 0;
                            $lastModified = $item->lastModified() ?? time();
                            $isCustom = str_contains($filename, 'custom');

                            $customLabel = null;
                            if (preg_match('/^\[(.*?)\](.*)$/', $filename, $matches)) {
                                $customLabel = $matches[1];
                            }

                            $foundBackups[$filename] = [
                                'filename' => $filename,
                                'custom_label' => $customLabel,
                                'path' => $file,
                                'source' => 'Google Drive',
                                'source_icon' => 'fa-brands fa-google-drive',
                                'source_color' => '#2563eb',
                                'type' => $isZip ? 'DCS Files (.zip)' : ($isCustom ? 'Selective' : 'Full Snapshot'),
                                'type_badge' => $isZip
                                    ? 'background: #eef2ff; color: #3730a3; border: 1px solid #c7d2fe;'
                                    : ($isCustom ? 'background: #fff7ed; color: #c2410c; border: 1px solid #ffedd5;' : 'background: #f0fdf4; color: #15803d; border: 1px solid #dcfce7;'),
                                'type_icon' => $isZip ? 'fa-solid fa-file-zipper' : ($isCustom ? 'fa-solid fa-filter' : 'fa-solid fa-database'),
                                'size_formatted' => $this->formatBytes($size),
                                'size' => $size,
                                'last_modified' => $lastModified,
                                'date_formatted' => date('M d, Y h:i A', $lastModified),
                            ];
                        }
                    }
                }
            } catch (\Throwable $e) {
                logger()->warning("Check Google Drive backups warning: " . $e->getMessage());
            }

            // Sort by last modified descending (newest first)
            usort($foundBackups, fn($a, $b) => $b['last_modified'] <=> $a['last_modified']);

            // Sync / backfill discovered storage backups to sys_backup_logs
            if (\Illuminate\Support\Facades\Schema::hasTable('sys_backup_logs') && !empty($foundBackups)) {
                try {
                    $existingLogs = \DB::table('sys_backup_logs')->get()->keyBy('filename');
                    $now = now();
                    $missingLogs = [];

                    foreach ($foundBackups as $idx => $b) {
                        $fname = $b['filename'];
                        if (!$existingLogs->has($fname)) {
                            $isDrive = str_contains($b['source'] ?? '', 'Google Drive');
                            $isLocal = str_contains($b['source'] ?? '', 'Local');
                            $missingLogs[] = [
                                'name' => $b['custom_label'] ?? null,
                                'snap_type' => ($b['type'] === 'Selective') ? 'selective' : 'full',
                                'filename' => $fname,
                                'file_size' => $b['size_formatted'] ?? null,
                                'tables_count' => null,
                                'total_records' => null,
                                'categories_included' => null,
                                'is_saved_on_cloud' => $isDrive,
                                'cloud_service_name' => $isDrive ? 'Google Drive' : null,
                                'is_saved_on_local' => $isLocal,
                                'status' => 'completed',
                                'created_by' => auth()->id(),
                                'created_at' => date('Y-m-d H:i:s', $b['last_modified'] ?? time()),
                                'updated_at' => $now,
                            ];
                        } else {
                            $logEntry = $existingLogs->get($fname);
                            if (!empty($logEntry->name) && empty($foundBackups[$idx]['custom_label'])) {
                                $foundBackups[$idx]['custom_label'] = $logEntry->name;
                            }
                            if (!empty($logEntry->tables_count)) {
                                $foundBackups[$idx]['tables_count'] = $logEntry->tables_count;
                            }
                            if (!empty($logEntry->total_records)) {
                                $foundBackups[$idx]['total_records'] = $logEntry->total_records;
                            }
                        }
                    }

                    if (!empty($missingLogs)) {
                        \DB::table('sys_backup_logs')->insert($missingLogs);
                    }
                } catch (\Throwable $e) {
                    logger()->warning("Failed syncing sys_backup_logs: " . $e->getMessage());
                }
            }

            $this->backupsList = array_values($foundBackups);
            $this->backupStatus = 'success';
            $count = count($this->backupsList);
            $this->backupTestResult = "✅ Checked backup storage. Found {$count} backup bundle(s) available.";

        } catch (\Throwable $e) {
            $this->backupStatus = 'error';
            $this->backupTestResult = "❌ Error checking backup storage: " . $e->getMessage();
        }

        $this->isBackupProcessing = false;
    }

    /**
     * Creates a new backup record.
     * @return void
     */
    public function createBackup(): void
    {
        @set_time_limit(300);
        @ini_set('max_execution_time', '300');

        $this->isBackupProcessing = true;
        $this->successMessage = '';
        $this->errorMessage = '';

        try {
            $this->ensureBackupDirectoriesExist();

            $categoriesDef = $this->getBackupCategoryDefinitions();
            $tablesToBackup = [];
            $clearTablesOnRestore = [];
            $categoriesIncluded = [];

            if ($this->backupMode === 'selective') {
                if (empty($this->selectedBackupCategories)) {
                    $this->errorMessage = 'Please select at least one category to back up.';
                    $this->isBackupProcessing = false;
                    return;
                }

                $allDbTables = $this->getAllDatabaseTables();
                foreach ($this->selectedBackupCategories as $catKey) {
                    if (isset($categoriesDef[$catKey])) {
                        $categoriesIncluded[] = $categoriesDef[$catKey]['name'];
                        foreach ($categoriesDef[$catKey]['tables'] as $tbl) {
                            $resolvedTbl = \App\Services\BackupService::resolveTargetTableName($tbl);
                            if ($resolvedTbl && in_array($resolvedTbl, $allDbTables)) {
                                $tablesToBackup[] = $resolvedTbl;
                            }
                        }
                    }
                }
                $dcsCatalogTableSet = array_flip(array_map('strtolower', $categoriesDef['dcs_catalogs']['tables'] ?? []));

                // Ensure any new/unlisted DCS operational table in the database is included when DCS Documents & Operations is selected.
                if (in_array('dcs', $this->selectedBackupCategories, true)) {
                    foreach ($allDbTables as $dbTbl) {
                        $lowerTbl = strtolower($dbTbl);
                        if (str_starts_with($lowerTbl, 'dcs_') && !isset($dcsCatalogTableSet[$lowerTbl])) {
                            $tablesToBackup[] = $dbTbl;
                        }
                    }
                }
                $tablesToBackup = array_unique(array_values($tablesToBackup));

                // When backing up DCS Catalogs & Templates without DCS Documents, mark all DCS document/operational tables
                // to be cleared on restore so reverting yields a clean DCS with catalogs & templates only.
                if (in_array('dcs_catalogs', $this->selectedBackupCategories, true)
                    && !in_array('dcs', $this->selectedBackupCategories, true)) {
                    foreach (($categoriesDef['dcs']['tables'] ?? []) as $docTbl) {
                        $resolvedDocTbl = \App\Services\BackupService::resolveTargetTableName($docTbl);
                        if ($resolvedDocTbl && in_array($resolvedDocTbl, $allDbTables, true)) {
                            $clearTablesOnRestore[] = $resolvedDocTbl;
                        }
                    }
                    foreach ($allDbTables as $dbTbl) {
                        $lowerTbl = strtolower($dbTbl);
                        if (str_starts_with($lowerTbl, 'dcs_') && !isset($dcsCatalogTableSet[$lowerTbl])) {
                            $clearTablesOnRestore[] = $dbTbl;
                        }
                    }
                    $clearTablesOnRestore = array_values(array_unique($clearTablesOnRestore));
                }
            } else {
                $tablesToBackup = $this->getAllDatabaseTables();
                $categoriesIncluded = array_map(fn($c) => $c['name'], array_values($categoriesDef));
            }

            if (empty($tablesToBackup)) {
                $this->errorMessage = 'No database tables found matching the selected backup criteria.';
                $this->isBackupProcessing = false;
                return;
            }

            $label = trim($this->customBackupLabel);
            $cleanLabel = preg_replace('/[\/\\\:\*\?"<>\|]/', '', $label);
            $cleanLabel = trim($cleanLabel);

            $backupData = [
                'app_name' => config('app.name', 'RMS CSPC'),
                'version' => '1.0',
                'custom_label' => !empty($cleanLabel) ? $cleanLabel : null,
                'backup_mode' => $this->backupMode,
                'categories_included' => $categoriesIncluded,
                'clear_tables' => $clearTablesOnRestore,
                'created_at' => now()->toIso8601String(),
                'created_by' => auth()->user()?->email ?: 'Admin',
                'tables_count' => count($tablesToBackup),
                'total_records' => 0,
                'tables' => [],
            ];

            $totalRecords = 0;
            $isDtsIncluded = ($this->backupMode === 'full') || in_array('dts', $this->selectedBackupCategories);

            foreach ($tablesToBackup as $table) {
                try {
                    $query = \DB::table($table);

                    // If backing up transaction flows without DTS document transactions, filter out active transaction instance flows (REF- / Flow for ...)
                    if ($table === 'dts_transaction_flow' && !$isDtsIncluded) {
                        $query->where(function ($q) {
                            $q->whereNull('flow_code')
                              ->orWhere('flow_code', 'not like', 'REF-%');
                        })->where(function ($q) {
                            if (\Schema::hasColumn('dts_transaction_flow', 'referenced_flow')) {
                                $q->whereNull('referenced_flow')
                                  ->orWhere('referenced_flow', 'not like', 'REF-%');
                            }
                        })->where(function ($q) {
                            $q->whereNull('flow_name')
                              ->orWhere('flow_name', 'not like', 'Flow for %');
                        });
                    } elseif (($table === 'dts_sequence_list' || $table === 'dts_hub_flow_datas' || $table === 'hub_flow_datas') && !$isDtsIncluded) {
                        $masterFlowIds = \DB::table('dts_transaction_flow')
                            ->where(function ($q) {
                                $q->whereNull('flow_code')
                                  ->orWhere('flow_code', 'not like', 'REF-%');
                            })->where(function ($q) {
                                if (\Schema::hasColumn('dts_transaction_flow', 'referenced_flow')) {
                                    $q->whereNull('referenced_flow')
                                      ->orWhere('referenced_flow', 'not like', 'REF-%');
                                }
                            })->where(function ($q) {
                                $q->whereNull('flow_name')
                                  ->orWhere('flow_name', 'not like', 'Flow for %');
                            })
                            ->pluck('id');

                        $colName = ($table === 'dts_hub_flow_datas' || $table === 'hub_flow_datas') ? 'flow_owner' : 'control_id';
                        $query->whereIn($colName, $masterFlowIds);
                    }

                    $rows = $query->get()->map(function ($item) {
                        return (array) $item;
                    })->toArray();

                    $backupData['tables'][$table] = $rows;
                    $totalRecords += count($rows);
                } catch (\Throwable $e) {
                    logger()->warning("Failed backing up table {$table}: " . $e->getMessage());
                }
            }

            $backupData['total_records'] = $totalRecords;

            $jsonContent = json_encode($backupData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $filename = \App\Services\BackupService::generateBackupFilename($cleanLabel);

            // 1. Save to local storage
            \Illuminate\Support\Facades\Storage::disk('local')->put("backups/{$filename}", $jsonContent);

            // 2. Save to Google Drive backup/ folder
            $driveSaved = false;
            try {
                $driveSaved = \Illuminate\Support\Facades\Storage::disk('google')->put("backup/{$filename}", $jsonContent);
            } catch (\Throwable $e) {
                logger()->error("Failed uploading backup to Google Drive: " . $e->getMessage());
            }

            $typeLabel = ($this->backupMode === 'selective') ? "Selective Backup (" . count($categoriesIncluded) . " categories)" : "Full System Backup";

            \DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : 'admin_logs')->insert([
                'changes' => "Created {$typeLabel} [{$filename}] ({$totalRecords} records across " . count($tablesToBackup) . " tables). Saved to " . ($driveSaved ? "Google Drive & Local" : "Local Storage"),
                'admin_id' => auth()->id(),
                'what_system' => 3,
                'when_changes' => now(),
            ]);

            // Track & save backup record to sys_backup_logs
            if (\Illuminate\Support\Facades\Schema::hasTable('sys_backup_logs')) {
                try {
                    \DB::table('sys_backup_logs')->updateOrInsert(
                        ['filename' => $filename],
                        [
                            'name' => !empty($cleanLabel) ? $cleanLabel : null,
                            'snap_type' => $this->backupMode,
                            'file_size' => $this->formatBytes(strlen($jsonContent)),
                            'tables_count' => count($tablesToBackup),
                            'total_records' => $totalRecords,
                            'categories_included' => json_encode($categoriesIncluded),
                            'is_saved_on_cloud' => $driveSaved,
                            'cloud_service_name' => $driveSaved ? 'Google Drive' : null,
                            'is_saved_on_local' => true,
                            'status' => 'completed',
                            'created_by' => auth()->id(),
                            'updated_at' => now(),
                            'created_at' => now(),
                        ]
                    );
                } catch (\Throwable $e) {
                    logger()->warning("Failed saving sys_backup_logs: " . $e->getMessage());
                }
            }

            $this->showCreateBackupModal = false;
            $this->customBackupLabel = '';
            $this->successMessage = "🎉 {$typeLabel} [{$filename}] created successfully! (" . count($tablesToBackup) . " tables, {$totalRecords} total records backupped).";

            $this->checkBackups();

        } catch (\Throwable $e) {
            $this->errorMessage = "❌ Failed to create backup: " . $e->getMessage();
        }

        $this->isBackupProcessing = false;
    }

    /**
     * Exports and downloads backup data.
     *
     * @param string $filename
     */
    public function archiveDcsFiles(): void
    {
        $this->successMessage = '';
        $this->errorMessage = '';

        $service = new \App\Services\BackupService();
        $result = $service->createDcsFilesArchive();

        if ($result['success']) {
            $this->successMessage = $result['message'];
            $this->checkBackups();
        } else {
            $this->errorMessage = $result['message'];
        }
    }

    public function downloadBackup(string $filename)
    {
        $filename = basename($filename);
        return redirect()->route('admin.backup.download', ['filename' => $filename]);
    }

    /**
     * Processes and imports backup from uploaded file.
     * @return void
     */
    public function importBackup(): void
    {
        @set_time_limit(300);
        @ini_set('max_execution_time', '300');

        $this->isBackupProcessing = true;
        $this->successMessage = '';
        $this->errorMessage = '';

        try {
            if (!$this->uploadedBackupFile) {
                $this->errorMessage = 'Please select a valid backup JSON file to import.';
                $this->isBackupProcessing = false;
                return;
            }

            $rawJson = file_get_contents($this->uploadedBackupFile->getRealPath());
            $decoded = json_decode($rawJson, true);

            if (!$decoded || !is_array($decoded) || !isset($decoded['tables'])) {
                $this->errorMessage = 'Invalid backup file format. The file must be a valid RMS JSON backup payload.';
                $this->isBackupProcessing = false;
                return;
            }

            $origName = $this->uploadedBackupFile->getClientOriginalName();
            $cleanName = preg_replace('/[^a-zA-Z0-9_\-\.\[\]]/', '', $origName);
            if (!str_ends_with($cleanName, '.json')) {
                $cleanName = 'rms_imported_' . date('Y-m-d_His') . '.json';
            }

            // 1. Save to Local FIRST (Primary Storage)
            \Illuminate\Support\Facades\Storage::disk('local')->put("backups/{$cleanName}", $rawJson);

            // 2. Try saving to Google Drive with error isolation (Secondary Cloud Sync)
            $driveSaved = false;
            try {
                $driveSaved = \Illuminate\Support\Facades\Storage::disk('google')->put("backup/{$cleanName}", $rawJson);
            } catch (\Throwable $e) {
                logger()->warning("Google Drive backup sync skipped or timed out for [{$cleanName}]: " . $e->getMessage());
            }

            \DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : 'admin_logs')->insert([
                'changes' => "Imported external backup file [{$cleanName}] to storage inventory (" . count($decoded['tables']) . " tables payload). Saved to " . ($driveSaved ? "Local & Google Drive" : "Local Storage"),
                'admin_id' => auth()->id(),
                'what_system' => 3,
                'when_changes' => now(),
            ]);

            // Track & save imported backup to sys_backup_logs
            if (\Illuminate\Support\Facades\Schema::hasTable('sys_backup_logs')) {
                try {
                    \DB::table('sys_backup_logs')->updateOrInsert(
                        ['filename' => $cleanName],
                        [
                            'name' => $decoded['custom_label'] ?? $cleanName,
                            'snap_type' => $decoded['backup_mode'] ?? 'imported',
                            'file_size' => $this->formatBytes(strlen($rawJson)),
                            'tables_count' => isset($decoded['tables']) ? count($decoded['tables']) : null,
                            'total_records' => $decoded['total_records'] ?? null,
                            'categories_included' => isset($decoded['categories_included']) ? json_encode($decoded['categories_included']) : null,
                            'is_saved_on_cloud' => $driveSaved,
                            'cloud_service_name' => $driveSaved ? 'Google Drive' : null,
                            'is_saved_on_local' => true,
                            'status' => 'completed',
                            'created_by' => auth()->id(),
                            'updated_at' => now(),
                            'created_at' => now(),
                        ]
                    );
                } catch (\Throwable $e) {
                    logger()->warning("Failed saving imported sys_backup_logs: " . $e->getMessage());
                }
            }

            $this->uploadedBackupFile = null;
            $this->selectedTargetBackup = $cleanName;

            if ($driveSaved) {
                $this->successMessage = "🎉 Backup file [{$cleanName}] imported & registered successfully to Local Storage and Google Drive! You can revert your system database to it anytime.";
            } else {
                $this->successMessage = "🎉 Backup file [{$cleanName}] imported & registered successfully to Local Storage! (Cloud sync skipped or unavailable). You can revert your system database to it anytime.";
            }

            try {
                $this->checkBackups();
            } catch (\Throwable $e) {
                logger()->warning("Post-import checkBackups warning: " . $e->getMessage());
            }

        } catch (\Throwable $e) {
            $this->errorMessage = 'Failed to import backup file: ' . $e->getMessage();
            logger()->error("Import backup error: " . $e->getMessage(), ['exception' => $e]);
        }

        $this->isBackupProcessing = false;
    }

    /**
     * Submits and processes revert modal.
     *
     * @param string $filename
     *
     * @return void
     */
    public function confirmRevertModal(string $filename): void
    {
        $this->selectedTargetBackup = basename($filename);
        $this->backupConfirmInput = '';
        $this->errorMessage = '';
        $this->successMessage = '';
        $this->showRevertConfirmModal = true;
    }

    /**
     * Resets revert modal and clears active selections.
     * @return void
     */
    public function cancelRevertModal(): void
    {
        $this->showRevertConfirmModal = false;
        $this->selectedTargetBackup = '';
        $this->backupConfirmInput = '';
        $this->errorMessage = '';
    }

    /**
     * Retrieves and populates table priority map data.
     * @return array
     */
    public function getTablePriorityMap(): array
    {
        return \App\Services\BackupService::getTablePriorityMap();
    }

    /**
     * Starts revert process.
     * @return void
     */
    public function startRevertProcess(): void
    {
        @set_time_limit(300);
        @ini_set('max_execution_time', '300');

        $this->successMessage = '';
        $this->errorMessage = '';

        if (trim(strtoupper($this->backupConfirmInput)) !== 'REVERT') {
            $this->errorMessage = 'Authorization failed: You must type REVERT to confirm the system database restoration.';
            return;
        }

        $filename = basename($this->selectedTargetBackup);
        $this->showRevertConfirmModal = false;
        $this->isReverting = true;
        $this->revertProgress = 10;
        $this->revertTargetFilename = $filename;
        $this->revertCurrentTable = 'Restoring database records...';
        $this->revertLogs = [
            "- Initializing database restoration sequence from [{$filename}]...",
            "- Reading backup payload...",
        ];

        try {
            $backupService = new \App\Services\BackupService();
            $logs = [];
            $isZipArchive = str_ends_with(strtolower($filename), '.zip');

            if ($isZipArchive) {
                $this->revertCurrentTable = 'Restoring DCS files archive...';
                $result = $backupService->restoreDcsFilesArchive($filename, function ($message, $percent) use (&$logs) {
                    $logs[] = "- {$message}";
                });
                $this->revertLogs = array_merge($this->revertLogs, $logs);
                $this->revertProgress = 100;
                $this->isReverting = false;
                $this->selectedTargetBackup = '';
                $this->backupConfirmInput = '';

                if ($result['success']) {
                    $this->successMessage = $result['message'];
                    $this->checkBackups();
                } else {
                    $this->errorMessage = $result['message'];
                }

                return;
            }

            $result = $backupService->restoreBackupFile($filename, function ($message, $percent) use (&$logs) {
                $logs[] = "- {$message}";
            });

            $this->revertLogs = array_merge($this->revertLogs, $logs);

            if ($result['success']) {
                $adminId = auth()->id();
                $adminLogsTbl = \Illuminate\Support\Facades\Schema::hasTable('sys_admin_logs')
                    ? 'sys_admin_logs'
                    : (\Illuminate\Support\Facades\Schema::hasTable('admin_logs') ? 'admin_logs' : null);
                if ($adminId && $adminLogsTbl) {
                    try {
                        \DB::table($adminLogsTbl)->insert([
                            'changes' => "EMERGENCY REVERT PERFORMED: System database restored to target backup [{$filename}]",
                            'admin_id' => $adminId,
                            'what_system' => 3,
                            'when_changes' => now(),
                        ]);
                    } catch (\Throwable) {}
                }

                $this->revertProgress = 100;
                $this->isReverting = false;
                $this->selectedTargetBackup = '';
                $this->backupConfirmInput = '';

                try {
                    if (class_exists(\App\Helpers\OfficeIntakeHelper::class)) {
                        \App\Helpers\OfficeIntakeHelper::bumpOfficeInventoryCache();
                    }
                    \Illuminate\Support\Facades\Cache::flush();
                } catch (\Throwable $e) {
                    logger()->warning('Post-revert cache clear warning: '.$e->getMessage());
                }

                // Restore already wiped the sessions table; also end this Livewire request
                // and force a hard navigation so office-intake tabs cannot keep a stale cookie.
                try {
                    \Illuminate\Support\Facades\Auth::logout();
                } catch (\Throwable) {
                }
                try {
                    request()->session()->invalidate();
                    request()->session()->regenerateToken();
                } catch (\Throwable) {
                    // Sessions table may already be empty after restore.
                }

                $loginUrl = route('login', absolute: false);
                $this->js(
                    'window.location.replace('.json_encode($loginUrl.'?restored=1').');'
                );

                return;
            } else {
                $this->isReverting = false;
                $this->errorMessage = $result['message'];
            }
        } catch (\Throwable $e) {
            $this->isReverting = false;
            $this->errorMessage = 'Database revert encountered an unexpected error: ' . $e->getMessage();
            logger()->error("Database revert error: " . $e->getMessage(), ['exception' => $e]);
        }
    }

    /**
     * Reverts to target backup.
     * @return void
     */
    public function revertToTargetBackup(): void
    {
        $this->startRevertProcess();
    }

    /**
     * Resets revert and clears active selections.
     * @return void
     */
    public function cancelRevert(): void
    {
        $this->isReverting = false;
        $this->errorMessage = 'Database revert operation was cancelled by administrator.';
    }

    /**
     * Deletes or deactivates the specified backup.
     *
     * @param string $filename
     *
     * @return void
     */
    public function openDeleteModal(string $filename, string $type = '', string $location = '', string $size = ''): void
    {
        $this->errorMessage = '';
        $this->deleteTargetFilename = basename($filename);
        $this->deleteTargetType = $type;
        $this->deleteTargetLocation = $location;
        $this->deleteTargetSize = $size;
        $this->showDeleteConfirmModal = true;
    }

    public function cancelDeleteModal(): void
    {
        $this->showDeleteConfirmModal = false;
        $this->deleteTargetFilename = '';
        $this->deleteTargetType = '';
        $this->deleteTargetLocation = '';
        $this->deleteTargetSize = '';
    }

    public function confirmDeleteBackup(): void
    {
        $target = trim($this->deleteTargetFilename);
        if ($target === '') {
            $this->cancelDeleteModal();
            return;
        }
        $this->deleteBackup($target);
        $this->cancelDeleteModal();
    }

    /**
     * Permanently removes the specified backup file from storage.
     *
     * @param string $filename
     *
     * @return void
     */
    public function deleteBackup(string $filename): void
    {
        $filename = basename($filename);
        $localPath = "backups/{$filename}";
        $googlePath = "backup/{$filename}";
        $nasPath = "backups/{$filename}";

        try {
            if (\Illuminate\Support\Facades\Storage::disk('local')->exists($localPath)) {
                \Illuminate\Support\Facades\Storage::disk('local')->delete($localPath);
            }

            try {
                if (\Illuminate\Support\Facades\Storage::disk('google')->exists($googlePath)) {
                    \Illuminate\Support\Facades\Storage::disk('google')->delete($googlePath);
                }
            } catch (\Throwable $e) {
                logger()->warning("Failed deleting from Google Drive: " . $e->getMessage());
            }

            try {
                if (\Illuminate\Support\Facades\Storage::disk('s3')->exists($nasPath)) {
                    \Illuminate\Support\Facades\Storage::disk('s3')->delete($nasPath);
                }
            } catch (\Throwable $e) {
                logger()->warning("Failed deleting from S3 / NAS: " . $e->getMessage());
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('sys_backup_logs')) {
                try {
                    \DB::table('sys_backup_logs')->where('filename', $filename)->delete();
                } catch (\Throwable $e) {
                    logger()->warning("Failed deleting from sys_backup_logs: " . $e->getMessage());
                }
            }

            \DB::table(\Illuminate\Support\Facades\Schema::hasTable('sys_admin_logs') ? 'sys_admin_logs' : 'admin_logs')->insert([
                'changes' => "Deleted backup file [{$filename}] from Google Drive, NAS Silo & Local storage",
                'admin_id' => auth()->id(),
                'what_system' => 3,
                'when_changes' => now(),
            ]);

            $this->backupsList = array_values(array_filter(
                $this->backupsList,
                fn ($b) => basename((string) ($b['filename'] ?? '')) !== $filename
            ));

            $this->checkBackups();
            $this->backupsList = array_values(array_filter(
                $this->backupsList,
                fn ($b) => basename((string) ($b['filename'] ?? '')) !== $filename
            ));
            $this->successMessage = "Backup file [{$filename}] deleted successfully.";
            $this->errorMessage = '';

        } catch (\Throwable $e) {
            $this->errorMessage = "Failed to delete backup file: " . $e->getMessage();
        }
    }

    /**
     * Retrieves and populates all database tables data.
     * @return array
     */
    protected function getAllDatabaseTables(): array
    {
        $driver = \DB::getDriverName();
        $tables = [];

        if ($driver === 'pgsql') {
            $results = \DB::select("SELECT table_name FROM information_schema.tables WHERE table_schema = 'public' AND table_type = 'BASE TABLE'");
            foreach ($results as $row) {
                $tables[] = $row->table_name;
            }
        } elseif ($driver === 'sqlite') {
            $results = \DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");
            foreach ($results as $row) {
                $tables[] = $row->name;
            }
        } else {
            $results = \DB::select('SHOW TABLES');
            foreach ($results as $row) {
                $arr = (array) $row;
                $tables[] = reset($arr);
            }
        }

        return array_values(array_filter($tables, fn($t) => !in_array($t, ['migrations', 'sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs', 'sys_backup_logs'])));
    }

    /**
     * Formats and prepares bytes data.
     *
     * @param mixed $bytes
     * @param mixed $precision
     *
     * @return string
     */
    protected function formatBytes($bytes, $precision = 2): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= pow(1024, $pow);
        return round($bytes, $precision) . ' ' . $units[$pow];
    }
}; ?>

@push('styles')
    @vite(['resources/css/admin/activity_logs.css', 'resources/css/admin/subsystems.css'])
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.2/css/all.min.css">
    <style>
        /* Dark mode container & card backgrounds */
        [data-theme="dark"] div[style*="background: #ffffff"],
        [data-theme="dark"] div[style*="background:#ffffff"],
        [data-theme="dark"] div[style*="background: white"],
        [data-theme="dark"] div[style*="background:white"] {
            background-color: #131c2e !important;
            border-color: #1e293b !important;
            box-shadow: 0 4px 16px rgba(0, 0, 0, 0.3) !important;
        }

        /* Dark mode secondary backgrounds & filter bars */
        [data-theme="dark"] div[style*="background: #f8fafc"],
        [data-theme="dark"] div[style*="background:#f8fafc"] {
            background-color: #0b1120 !important;
            border-color: #1e293b !important;
        }

        /* Dark mode typography colors */
        [data-theme="dark"] h1[style*="color: #0f172a"],
        [data-theme="dark"] h2[style*="color: #0f172a"],
        [data-theme="dark"] h3[style*="color: #0f172a"],
        [data-theme="dark"] h4[style*="color: #0f172a"],
        [data-theme="dark"] div[style*="color: #0f172a"],
        [data-theme="dark"] span[style*="color: #0f172a"],
        [data-theme="dark"] strong[style*="color: #0f172a"],
        [data-theme="dark"] b[style*="color: #0f172a"],
        [data-theme="dark"] td[style*="color: #0f172a"],
        [data-theme="dark"] p[style*="color: #0f172a"] {
            color: #f8fafc !important;
        }

        [data-theme="dark"] div[style*="color: #334155"],
        [data-theme="dark"] span[style*="color: #334155"],
        [data-theme="dark"] td[style*="color: #334155"],
        [data-theme="dark"] label[style*="color: #334155"] {
            color: #cbd5e1 !important;
        }

        [data-theme="dark"] p[style*="color: #64748b"],
        [data-theme="dark"] span[style*="color: #64748b"],
        [data-theme="dark"] div[style*="color: #64748b"],
        [data-theme="dark"] td[style*="color: #64748b"] {
            color: #94a3b8 !important;
        }

        /* Dark mode inputs & selects */
        [data-theme="dark"] input[type="text"],
        [data-theme="dark"] input[type="time"],
        [data-theme="dark"] input[type="number"],
        [data-theme="dark"] select {
            background-color: #0b1120 !important;
            border-color: #334155 !important;
            color: #f8fafc !important;
        }
        [data-theme="dark"] input[type="text"]::placeholder {
            color: #64748b !important;
        }

        /* Dark mode table & cells */
        [data-theme="dark"] table {
            background-color: #131c2e !important;
        }
        [data-theme="dark"] table thead tr {
            background-color: #0b1120 !important;
            color: #94a3b8 !important;
            border-bottom-color: #1e293b !important;
        }
        [data-theme="dark"] table thead th {
            color: #94a3b8 !important;
            border-bottom-color: #1e293b !important;
        }
        [data-theme="dark"] table tbody tr {
            border-bottom-color: #1e293b !important;
        }
        [data-theme="dark"] table tbody td {
            color: #cbd5e1 !important;
        }
        [data-theme="dark"] table tbody tr:hover td,
        [data-theme="dark"] table tbody tr:hover {
            background-color: #1e293b !important;
        }

        /* Badges and pills */
        [data-theme="dark"] span[style*="background: #f8fafc"],
        [data-theme="dark"] span[style*="background:#f8fafc"] {
            background-color: #0b1120 !important;
            border-color: #1e293b !important;
        }
        [data-theme="dark"] span[style*="background: #fff7ed"],
        [data-theme="dark"] span[style*="background:#fff7ed"] {
            background-color: rgba(234, 88, 12, 0.15) !important;
            color: #fb923c !important;
            border-color: rgba(234, 88, 12, 0.3) !important;
        }
        [data-theme="dark"] span[style*="background: #f0fdf4"],
        [data-theme="dark"] span[style*="background:#f0fdf4"] {
            background-color: rgba(34, 197, 94, 0.15) !important;
            color: #4ade80 !important;
            border-color: rgba(34, 197, 94, 0.3) !important;
        }

        /* Pagination buttons */
        [data-theme="dark"] button[style*="background: #ffffff"],
        [data-theme="dark"] button[style*="background:#ffffff"] {
            background-color: #1e293b !important;
            border-color: #334155 !important;
            color: #cbd5e1 !important;
        }
        [data-theme="dark"] button[style*="background: #f8fafc"],
        [data-theme="dark"] button[style*="background:#f8fafc"] {
            background-color: #0b1120 !important;
            border-color: #1e293b !important;
            color: #64748b !important;
        }

        /* Selective category labels in modal */
        [data-theme="dark"] label[style*="background: #ffffff"],
        [data-theme="dark"] label[style*="background:#ffffff"] {
            background-color: #0b1120 !important;
            border-color: #1e293b !important;
        }

        /* Warning Callout Box & Highlights */
        .backup-warning-callout,
        [data-theme="dark"] div[style*="background: #fffbeb"],
        [data-theme="dark"] div[style*="background:#fffbeb"] {
            background-color: rgba(217, 119, 6, 0.15) !important;
            border: 1px solid rgba(245, 158, 11, 0.4) !important;
            color: #fef08a !important;
        }

        [data-theme="dark"] div[style*="background: #fffbeb"] strong,
        [data-theme="dark"] div[style*="background:#fffbeb"] strong {
            color: #fde047 !important;
        }

        [data-theme="dark"] code[style*="background: #fef3c7"],
        [data-theme="dark"] code[style*="background:#fef3c7"],
        [data-theme="dark"] code[style*="color: #78350f"] {
            background: #0f172a !important;
            color: #fde047 !important;
            border: 1px solid rgba(245, 158, 11, 0.3) !important;
        }

        [data-theme="dark"] code[style*="background: #eff6ff"],
        [data-theme="dark"] code[style*="background:#eff6ff"] {
            background: rgba(37, 99, 235, 0.15) !important;
            color: #60a5fa !important;
        }

        [data-theme="dark"] code[style*="background: #e2e8f0"],
        [data-theme="dark"] code[style*="background:#e2e8f0"] {
            background: #1e293b !important;
            color: #94a3b8 !important;
        }

        [data-theme="dark"] span[style*="background: #fffbeb"],
        [data-theme="dark"] span[style*="background:#fffbeb"] {
            background: rgba(217, 119, 6, 0.2) !important;
            color: #fde047 !important;
            border-color: rgba(245, 158, 11, 0.4) !important;
        }

        /* Mode selector cards in Create Backup Modal */
        [data-theme="dark"] div[wire\:click*="backupMode"][style*="background: #f0fdf4"],
        [data-theme="dark"] div[wire\:click*="backupMode"][style*="background:#f0fdf4"] {
            background-color: rgba(16, 185, 129, 0.15) !important;
            border-color: #10b981 !important;
        }

        [data-theme="dark"] div[wire\:click*="backupMode"][style*="background: #fffbeb"],
        [data-theme="dark"] div[wire\:click*="backupMode"][style*="background:#fffbeb"] {
            background-color: rgba(217, 119, 6, 0.15) !important;
            border-color: #d97706 !important;
        }

        /* Success and Error Alerts in Backup Page */
        [data-theme="dark"] div[style*="background: #f0fdf4"][style*="color: #166534"],
        [data-theme="dark"] div[style*="background:#f0fdf4"][style*="color:#166534"] {
            background-color: rgba(16, 185, 129, 0.15) !important;
            border-color: rgba(16, 185, 129, 0.35) !important;
            color: #4ade80 !important;
        }

        [data-theme="dark"] div[style*="background: #fef2f2"][style*="color: #991b1b"],
        [data-theme="dark"] div[style*="background:#fef2f2"][style*="color:#991b1b"] {
            background-color: rgba(239, 68, 68, 0.15) !important;
            border-color: rgba(239, 68, 68, 0.35) !important;
            color: #f87171 !important;
        }

        /* Revert Modal Dialog Box */
        [data-theme="dark"] div[style*="max-width: 520px"][style*="border: 2px solid #f59e0b"] {
            background-color: #131c2e !important;
            border-color: #d97706 !important;
            box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.7) !important;
        }

        [data-theme="dark"] button[style*="background: #e2e8f0"][style*="color: #475569"],
        [data-theme="dark"] button[style*="background:#e2e8f0"][style*="color:#475569"] {
            background-color: #1e293b !important;
            color: #cbd5e1 !important;
            border: 1px solid #334155 !important;
        }
        [data-theme="dark"] button[style*="background: #e2e8f0"]:hover {
            background-color: #334155 !important;
            color: #f8fafc !important;
        }

        [data-theme="dark"] div[style*="background: #ecfdf5"][style*="color: #10b981"] {
            background-color: rgba(16, 185, 129, 0.18) !important;
            color: #34d399 !important;
        }

        /* Dividers & Borders */
        [data-theme="dark"] div[style*="border-bottom: 1px solid #f1f5f9"],
        [data-theme="dark"] div[style*="border-top: 1px solid #f1f5f9"],
        [data-theme="dark"] div[style*="border-bottom: 1px solid #e2e8f0"] {
            border-color: #1e293b !important;
        }

        [data-theme="dark"] code {
            background: #0b1120 !important;
            color: #60a5fa !important;
        }

        /* Schedule On/Off Toggle Switch & Collapse Controls */
        [x-cloak] {
            display: none !important;
        }

        .schedule-toggle-wrap {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 6px 12px;
            border-radius: 9999px;
            background: #f8fafc;
            border: 1px solid #e2e8f0;
        }

        [data-theme="dark"] .schedule-toggle-wrap {
            background: #0b1120;
            border-color: #1e293b;
        }

        .schedule-toggle-label {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.05em;
            text-transform: uppercase;
            min-width: 26px;
            text-align: center;
            user-select: none;
        }

        .schedule-toggle-btn {
            position: relative;
            width: 44px;
            height: 24px;
            border-radius: 9999px;
            border: none;
            padding: 0;
            cursor: pointer;
            transition: background-color 0.2s ease;
            flex-shrink: 0;
        }

        .schedule-toggle-btn:disabled {
            opacity: 0.6;
            cursor: wait;
        }

        .schedule-toggle-btn.is-on {
            background-color: #10b981;
        }

        .schedule-toggle-btn.is-off {
            background-color: #cbd5e1;
        }

        [data-theme="dark"] .schedule-toggle-btn.is-off {
            background-color: #475569;
        }

        .schedule-toggle-thumb {
            position: absolute;
            top: 2px;
            left: 2px;
            width: 20px;
            height: 20px;
            border-radius: 9999px;
            background: #ffffff;
            box-shadow: 0 1px 3px rgba(15, 23, 42, 0.25);
            transition: transform 0.2s ease;
        }

        .schedule-toggle-btn.is-on .schedule-toggle-thumb {
            transform: translateX(20px);
        }

        .schedule-collapse-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 12px;
            border-radius: 8px;
            background: #f8fafc;
            color: #475569;
            border: 1px solid #e2e8f0;
            font-size: 12px;
            font-weight: 700;
            cursor: pointer;
            transition: background-color 0.15s ease, color 0.15s ease;
        }

        .schedule-collapse-btn:hover {
            background: #f1f5f9;
            color: #0f172a;
        }

        [data-theme="dark"] .schedule-collapse-btn {
            background: #0b1120;
            color: #cbd5e1;
            border-color: #334155;
        }

        [data-theme="dark"] .schedule-collapse-btn:hover {
            background: #1e293b;
            color: #f8fafc;
        }

        .schedule-header-open {
            margin-bottom: 20px;
            border-bottom: 1px solid #f1f5f9;
            padding-bottom: 16px;
        }

        [data-theme="dark"] .schedule-header-open {
            border-bottom-color: #1e293b;
        }
    </style>
@endpush

<div class="space-y-6">
    <!-- Header Banner -->
    <div style="background: #ffffff; padding: 24px 28px; border-radius: 16px; border: 1px solid #e2e8f0; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.03); display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;">
        <div style="display: flex; align-items: center; gap: 16px;">
            <div style="width: 48px; height: 48px; border-radius: 12px; background: #ecfdf5; color: #10b981; display: flex; align-items: center; justify-content: center; font-size: 24px; box-shadow: 0 4px 8px rgba(16, 185, 129, 0.15);">
                <i class="fa-solid fa-box-archive"></i>
            </div>
            <div>
                <h1 style="font-size: 22px; font-weight: 800; color: #0f172a; margin: 0; letter-spacing: -0.02em;">Backup & Recovery Management</h1>
                <p style="font-size: 13px; color: #64748b; margin: 4px 0 0 0;">Create full system snapshots or selective data backups saved to Google Drive and local storage</p>
            </div>
        </div>

        <div style="display: flex; align-items: center; gap: 10px;">
            <button type="button" wire:click="checkBackups" wire:loading.attr="disabled" style="background: #0f172a; color: white; border: none; padding: 10px 16px; border-radius: 8px; font-weight: 700; font-size: 13px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px;">
                <i class="fa-solid fa-rotate" wire:loading.remove wire:target="checkBackups"></i>
                <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="checkBackups"></i>
                <span>Refresh Inventory</span>
            </button>
            <button type="button" wire:click="archiveDcsFiles" wire:loading.attr="disabled" style="background: #4f46e5; color: white; border: none; padding: 10px 16px; border-radius: 8px; font-weight: 700; font-size: 13px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 12px rgba(79, 70, 229, 0.25);">
                <i class="fa-solid fa-file-zipper" wire:loading.remove wire:target="archiveDcsFiles"></i>
                <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="archiveDcsFiles"></i>
                <span wire:loading.remove wire:target="archiveDcsFiles">Archive DCS Files (.zip)</span>
                <span wire:loading wire:target="archiveDcsFiles">Archiving...</span>
            </button>
            <button type="button" wire:click="openCreateBackupModal" wire:loading.attr="disabled" style="background: #10b981; color: white; border: none; padding: 10px 20px; border-radius: 8px; font-weight: 700; font-size: 13px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 12px rgba(16, 185, 129, 0.25);">
                <i class="fa-solid fa-cloud-arrow-up" wire:loading.remove wire:target="openCreateBackupModal"></i>
                <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="openCreateBackupModal"></i>
                <span>Create Backup</span>
            </button>
        </div>
    </div>

    <!-- Alert Messages -->
    @if ($successMessage)
        <div style="padding: 14px 18px; border-radius: 12px; font-size: 13px; font-weight: 600; background: #f0fdf4; color: #166534; border: 1px solid #bbf7d0; display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 10px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-circle-check" style="font-size: 16px;"></i>
                <span>{{ $successMessage }}</span>
            </div>
            <div style="display: flex; align-items: center; gap: 10px;">
                @if ($selectedTargetBackup && str_contains($successMessage, 'imported & registered successfully'))
                    <button type="button" wire:click="confirmRevertModal(@js($selectedTargetBackup))" wire:loading.attr="disabled" style="background: #d97706; color: white; border: none; padding: 6px 14px; border-radius: 6px; font-size: 12px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                        <i class="fa-solid fa-rotate-left"></i> Revert Database To This Backup Now
                    </button>
                @endif
                <button type="button" wire:click="$set('successMessage', '')" style="background: none; border: none; color: #166534; cursor: pointer; font-size: 16px;">&times;</button>
            </div>
        </div>
    @endif

    @if ($errorMessage)
        <div style="padding: 14px 18px; border-radius: 12px; font-size: 13px; font-weight: 600; background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; display: flex; align-items: center; justify-content: space-between;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <i class="fa-solid fa-triangle-exclamation" style="font-size: 16px;"></i>
                <span>{{ $errorMessage }}</span>
            </div>
            <button type="button" wire:click="$set('errorMessage', '')" style="background: none; border: none; color: #991b1b; cursor: pointer; font-size: 16px;">&times;</button>
        </div>
    @endif

    <!-- Automated Backup Schedule & NAS Configuration Card -->
    <div x-data="{ scheduleOpen: false }" style="background: #ffffff; border-radius: 16px; border: 1px solid #e2e8f0; padding: 20px 24px; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.03);">
        <div
            style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px;"
            :class="scheduleOpen ? 'schedule-header-open' : ''"
        >
            <div @click="scheduleOpen = !scheduleOpen" style="display: flex; align-items: center; gap: 14px; cursor: pointer; flex: 1; min-width: 240px;">
                <div style="width: 44px; height: 44px; border-radius: 12px; background: {{ $scheduleEnabled ? '#eff6ff' : '#fff7ed' }}; color: {{ $scheduleEnabled ? '#2563eb' : '#ea580c' }}; display: flex; align-items: center; justify-content: center; font-size: 20px; flex-shrink: 0;">
                    <i class="fa-solid fa-clock-rotate-left"></i>
                </div>
                <div>
                    <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                        <h2 style="font-size: 16px; font-weight: 800; color: #0f172a; margin: 0;">Automated Backup Schedule & NAS Storage</h2>
                        @if ($scheduleEnabled)
                            <span style="background: #ecfdf5; color: #059669; border: 1px solid #a7f3d0; font-size: 11px; font-weight: 800; padding: 3px 10px; border-radius: 9999px; display: inline-flex; align-items: center; gap: 5px;">
                                <span style="width: 7px; height: 7px; border-radius: 50%; background: #10b981;"></span> ACTIVE
                            </span>
                        @else
                            <span style="background: #fff7ed; color: #c2410c; border: 1px solid #fed7aa; font-size: 11px; font-weight: 800; padding: 3px 10px; border-radius: 9999px; display: inline-flex; align-items: center; gap: 5px;">
                                <span style="width: 7px; height: 7px; border-radius: 50%; background: #f97316;"></span> PAUSED (NAS MAINTENANCE)
                            </span>
                        @endif
                    </div>
                    <p style="font-size: 12px; color: #64748b; margin: 3px 0 0 0;">
                        Configure unattended database snapshots (e.g. daily at 23:59 or end-of-month) to ensure zero human-error data loss. Pause during NAS maintenance.
                    </p>
                </div>
            </div>

            <!-- Schedule On/Off Toggle & Show/Hide Controls -->
            <div style="display: flex; align-items: center; gap: 10px;">
                <div class="schedule-toggle-wrap" title="{{ $scheduleEnabled ? 'Turn Off Automated Backups (NAS Maintenance)' : 'Turn On Automated Backups' }}">
                    <span class="schedule-toggle-label" style="color: {{ $scheduleEnabled ? '#94a3b8' : '#dc2626' }};">OFF</span>
                    <button
                        type="button"
                        role="switch"
                        aria-checked="{{ $scheduleEnabled ? 'true' : 'false' }}"
                        aria-label="Toggle automated backup schedule"
                        wire:click="toggleScheduleEnabled"
                        wire:loading.attr="disabled"
                        wire:target="toggleScheduleEnabled"
                        class="schedule-toggle-btn {{ $scheduleEnabled ? 'is-on' : 'is-off' }}"
                    >
                        <span class="schedule-toggle-thumb"></span>
                    </button>
                    <span class="schedule-toggle-label" style="color: {{ $scheduleEnabled ? '#059669' : '#94a3b8' }};">ON</span>
                </div>

                <button
                    type="button"
                    @click="scheduleOpen = !scheduleOpen"
                    :aria-expanded="scheduleOpen.toString()"
                    class="schedule-collapse-btn"
                >
                    <span x-text="scheduleOpen ? 'Hide' : 'Show'">Show</span>
                    <i class="fa-solid fa-chevron-down" style="font-size: 11px; transition: transform 0.2s ease;" :style="scheduleOpen ? 'transform: rotate(180deg);' : 'transform: rotate(0deg);'"></i>
                </button>
            </div>
        </div>

        <div x-show="scheduleOpen" x-cloak style="display: none;">
        <!-- Telemetry / Status Cards Grid -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 14px; margin-bottom: 22px;">
            <!-- Next Scheduled Run -->
            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px 16px;">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px;">
                    <span style="font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.05em;">Next Expected Run</span>
                    <i class="fa-solid fa-hourglass-half" style="color: #2563eb; font-size: 13px;"></i>
                </div>
                <div style="font-size: 13px; font-weight: 800; color: #0f172a; line-height: 1.3;">
                    {{ $scheduleNextRun }}
                </div>
            </div>

            <!-- Last Run Telemetry -->
            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px 16px;">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px;">
                    <span style="font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.05em;">Last Automated Execution</span>
                    <i class="fa-solid fa-check-double" style="color: {{ $scheduleLastStatus === 'failed' ? '#dc2626' : '#10b981' }}; font-size: 13px;"></i>
                </div>
                <div style="font-size: 13px; font-weight: 800; color: #0f172a; line-height: 1.3;">
                    @if ($scheduleLastRun)
                        {{ date('M d, Y h:i A', strtotime($scheduleLastRun)) }}
                        <span style="font-size: 11px; font-weight: 700; color: {{ $scheduleLastStatus === 'failed' ? '#dc2626' : '#16a34a' }}; margin-left: 4px;">
                            ({{ ucfirst($scheduleLastStatus ?? 'completed') }})
                        </span>
                    @else
                        <span style="color: #94a3b8; font-weight: 600;">No schedule run recorded yet</span>
                    @endif
                </div>
            </div>

            <!-- Retention Policy -->
            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px 16px;">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px;">
                    <span style="font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.05em;">Retention Quota</span>
                    <i class="fa-solid fa-boxes-packing" style="color: #8b5cf6; font-size: 13px;"></i>
                </div>
                <div style="font-size: 13px; font-weight: 800; color: #0f172a; line-height: 1.3;">
                    Keep latest {{ $scheduleRetentionCount }} snapshots
                    <span style="font-size: 11px; color: #64748b; font-weight: 500; display: block; margin-top: 2px;">(Older backups pruned automatically)</span>
                </div>
            </div>

            <!-- Destination Disks -->
            <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px 16px;">
                <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 6px;">
                    <span style="font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase; letter-spacing: 0.05em;">Target Storage</span>
                    <i class="fa-solid fa-network-wired" style="color: #0d9488; font-size: 13px;"></i>
                </div>
                <div style="display: flex; gap: 6px; flex-wrap: wrap; margin-top: 4px;">
                    @if ($scheduleTargetLocal)
                        <span style="background: #e2e8f0; color: #334155; font-size: 10px; font-weight: 700; padding: 2px 7px; border-radius: 6px;">Local</span>
                    @endif
                    @if ($scheduleTargetNas)
                        <span style="background: #ede9fe; color: #6d28d9; font-size: 10px; font-weight: 700; padding: 2px 7px; border-radius: 6px;">NAS Silo</span>
                    @endif
                    @if ($scheduleTargetGoogle)
                        <span style="background: #dbeafe; color: #1d4ed8; font-size: 10px; font-weight: 700; padding: 2px 7px; border-radius: 6px;">Drive</span>
                    @endif
                </div>
            </div>
        </div>

        <!-- Configuration Settings Form -->
        <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 20px; margin-bottom: 20px;">
            <h3 style="font-size: 13px; font-weight: 800; color: #0f172a; margin: 0 0 14px 0; text-transform: uppercase; letter-spacing: 0.04em;">Schedule & Policy Controls</h3>
            
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 16px;">
                <!-- Frequency -->
                <div>
                    <label style="display: block; font-size: 11px; font-weight: 700; color: #475569; margin-bottom: 6px; text-transform: uppercase;">
                        Frequency Interval
                    </label>
                    <select wire:model.live="scheduleFrequency" style="width: 100%; padding: 8px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 13px; font-weight: 600; background: #ffffff; color: #0f172a; cursor: pointer;">
                        <option value="daily">Daily (Every Day)</option>
                        <option value="end_of_month">End of Month (Last Day 23:59)</option>
                        <option value="monthly">Monthly (Specific Day of Month)</option>
                        <option value="weekly">Weekly (Specific Day of Week)</option>
                    </select>
                </div>

                <!-- Specific Day (Conditional) -->
                @if ($scheduleFrequency === 'weekly')
                    <div>
                        <label style="display: block; font-size: 11px; font-weight: 700; color: #475569; margin-bottom: 6px; text-transform: uppercase;">
                            Day of Week
                        </label>
                        <select wire:model="scheduleDayOfWeek" style="width: 100%; padding: 8px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 13px; font-weight: 600; background: #ffffff; color: #0f172a; cursor: pointer;">
                            <option value="0">Sunday</option>
                            <option value="1">Monday</option>
                            <option value="2">Tuesday</option>
                            <option value="3">Wednesday</option>
                            <option value="4">Thursday</option>
                            <option value="5">Friday</option>
                            <option value="6">Saturday</option>
                        </select>
                    </div>
                @elseif ($scheduleFrequency === 'monthly')
                    <div>
                        <label style="display: block; font-size: 11px; font-weight: 700; color: #475569; margin-bottom: 6px; text-transform: uppercase;">
                            Day of Month
                        </label>
                        <select wire:model="scheduleDayOfMonth" style="width: 100%; padding: 8px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 13px; font-weight: 600; background: #ffffff; color: #0f172a; cursor: pointer;">
                            <option value="last_day">Last Day of Month (Dynamic)</option>
                            <option value="1">1st of the Month</option>
                            <option value="15">15th of the Month</option>
                            <option value="28">28th of the Month</option>
                        </select>
                    </div>
                @endif

                <!-- Time of Execution -->
                <div>
                    <label style="display: block; font-size: 11px; font-weight: 700; color: #475569; margin-bottom: 6px; text-transform: uppercase;">
                        Execution Time (24h)
                    </label>
                    <input 
                        type="time" 
                        wire:model="scheduleTime" 
                        style="width: 100%; padding: 7px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 13px; font-weight: 700; background: #ffffff; color: #0f172a;"
                    >
                </div>

                <!-- Retention Count -->
                <div>
                    <label style="display: block; font-size: 11px; font-weight: 700; color: #475569; margin-bottom: 6px; text-transform: uppercase;">
                        Max Snapshots to Keep
                    </label>
                    <input 
                        type="number" 
                        min="1" 
                        max="365" 
                        wire:model="scheduleRetentionCount" 
                        placeholder="30"
                        style="width: 100%; padding: 7px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 13px; font-weight: 600; background: #ffffff; color: #0f172a;"
                    >
                </div>
            </div>

            <!-- Target Disks Selection -->
            <div style="border-top: 1px solid #e2e8f0; padding-top: 14px; margin-top: 14px;">
                <label style="display: block; font-size: 11px; font-weight: 700; color: #475569; margin-bottom: 8px; text-transform: uppercase;">
                    Backup Storage Destinations:
                </label>
                <div style="display: flex; gap: 20px; flex-wrap: wrap;">
                    <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; color: #334155; cursor: pointer;">
                        <input type="checkbox" wire:model="scheduleTargetLocal" style="width: 16px; height: 16px; accent-color: #2563eb; cursor: pointer;">
                        <span>Primary Local Disk (<code style="font-size: 11px; background: #e2e8f0; padding: 2px 4px; border-radius: 4px;">storage/app/backups</code>)</span>
                    </label>
                    <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; color: #334155; cursor: pointer;">
                        <input type="checkbox" wire:model="scheduleTargetNas" style="width: 16px; height: 16px; accent-color: #7c3aed; cursor: pointer;">
                        <span>S3 / NAS Silo Storage (<code style="font-size: 11px; background: #e2e8f0; padding: 2px 4px; border-radius: 4px;">s3:backups/</code>)</span>
                    </label>
                    <label style="display: inline-flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; color: #334155; cursor: pointer;">
                        <input type="checkbox" wire:model="scheduleTargetGoogle" style="width: 16px; height: 16px; accent-color: #059669; cursor: pointer;">
                        <span>Google Drive Cloud Sync (<code style="font-size: 11px; background: #e2e8f0; padding: 2px 4px; border-radius: 4px;">google:backup/</code>)</span>
                    </label>
                </div>
            </div>
        </div>

        <!-- Buttons Row -->
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px;">
            <div style="font-size: 12px; color: #64748b; display: flex; align-items: center; gap: 6px;">
                <i class="fa-solid fa-shield-halved" style="color: #10b981;"></i>
                <span>Database revert is always available in one click from the inventory below.</span>
            </div>

            <div style="display: flex; align-items: center; gap: 10px;">
                <button 
                    type="button" 
                    wire:click="triggerScheduledBackupNow" 
                    wire:loading.attr="disabled" 
                    style="background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; padding: 9px 18px; border-radius: 8px; font-weight: 700; font-size: 12px; cursor: pointer; display: inline-flex; align-items: center; gap: 7px;"
                >
                    <i class="fa-solid fa-play" wire:loading.remove wire:target="triggerScheduledBackupNow"></i>
                    <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="triggerScheduledBackupNow"></i>
                    <span wire:loading.remove wire:target="triggerScheduledBackupNow">Run Scheduled Backup Now (Test)</span>
                    <span wire:loading wire:target="triggerScheduledBackupNow">Running Backup...</span>
                </button>

                <button 
                    type="button" 
                    wire:click="saveScheduleSettings" 
                    wire:loading.attr="disabled" 
                    style="background: #2563eb; color: white; border: none; padding: 9px 20px; border-radius: 8px; font-weight: 700; font-size: 12px; cursor: pointer; display: inline-flex; align-items: center; gap: 7px; box-shadow: 0 2px 8px rgba(37, 99, 235, 0.25);"
                >
                    <i class="fa-solid fa-floppy-disk" wire:loading.remove wire:target="saveScheduleSettings"></i>
                    <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="saveScheduleSettings"></i>
                    <span>Save Schedule Settings</span>
                </button>
            </div>
        </div>
        </div>
    </div>

    <!-- Main Card -->
    <div style="background: #ffffff; border-radius: 16px; border: 1px solid #e2e8f0; padding: 24px; box-shadow: 0 4px 12px rgba(0, 0, 0, 0.03);">
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin-bottom: 20px; border-bottom: 1px solid #f1f5f9; padding-bottom: 16px;">
            <div>
                <h2 style="font-size: 16px; font-weight: 800; color: #0f172a; margin: 0;">Backup Storage Inventory</h2>
                <span style="font-size: 12px; color: #64748b;">All database backups stored in Google Drive (<code style="background: #f1f5f9; padding: 2px 6px; border-radius: 4px;">backup/</code>) and local app storage</span>
            </div>

            <!-- Import Backup Upload -->
            <div style="display: flex; align-items: center; gap: 10px;">
                <input type="file" wire:model="uploadedBackupFile" id="importedBackupFileInputPage" accept=".json" style="display: none;">
                <label for="importedBackupFileInputPage" style="background: #0284c7; color: white; border: none; padding: 9px 16px; border-radius: 8px; font-weight: 700; font-size: 12px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; margin: 0; box-shadow: 0 2px 6px rgba(2, 132, 199, 0.2);">
                    <i class="fa-solid fa-file-import"></i>
                    <span>{{ $uploadedBackupFile ? $uploadedBackupFile->getClientOriginalName() : 'Import Backup (.json)' }}</span>
                </label>

                @if ($uploadedBackupFile)
                    <button type="button" wire:click="importBackup" wire:loading.attr="disabled" style="background: #16a34a; color: white; border: none; padding: 9px 16px; border-radius: 8px; font-weight: 700; font-size: 12px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                        <i class="fa-solid fa-upload" wire:loading.remove wire:target="importBackup"></i>
                        <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="importBackup"></i>
                        <span wire:loading.remove wire:target="importBackup">Upload & Register</span>
                        <span wire:loading wire:target="importBackup">Importing...</span>
                    </button>
                @endif
            </div>
        </div>

        @if ($backupTestResult)
            <div style="padding: 12px 16px; border-radius: 10px; font-size: 12px; font-weight: 600; margin-bottom: 20px; background: {{ str_contains($backupTestResult, '✅') ? '#f0fdf4' : '#fef2f2' }}; color: {{ str_contains($backupTestResult, '✅') ? '#166534' : '#991b1b' }}; border: 1px solid {{ str_contains($backupTestResult, '✅') ? '#bbf7d0' : '#fecaca' }};">
                {{ $backupTestResult }}
            </div>
        @endif

        <!-- Filter & Search Controls Bar -->
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 12px; margin-bottom: 16px; background: #f8fafc; padding: 12px 16px; border-radius: 12px; border: 1px solid #e2e8f0;">
            <!-- Left: Search Box -->
            <div style="position: relative; flex: 1; min-width: 240px; max-width: 380px;">
                <i class="fa-solid fa-magnifying-glass" style="position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 13px;"></i>
                <input 
                    type="text" 
                    wire:model.live.debounce.250ms="search" 
                    placeholder="Search backups by name, date, type..." 
                    style="width: 100%; padding: 8px 32px 8px 34px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 12px; background: #ffffff; color: #0f172a; outline: none; transition: border-color 0.15s;"
                >
                @if(!empty($search))
                    <button type="button" wire:click="$set('search', '')" style="position: absolute; right: 10px; top: 50%; transform: translateY(-50%); background: none; border: none; color: #94a3b8; cursor: pointer; font-size: 14px;">
                        &times;
                    </button>
                @endif
            </div>

            <!-- Middle: Filters -->
            <div style="display: flex; align-items: center; gap: 10px; flex-wrap: wrap;">
                <!-- Snapshot Type Filter -->
                <div style="display: flex; align-items: center; gap: 6px;">
                    <span style="font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase;">Type:</span>
                    <select wire:model.live="filterType" style="padding: 7px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 12px; background: #ffffff; color: #0f172a; cursor: pointer;">
                        <option value="all">All Snapshot Types</option>
                        <option value="full">Full Snapshots</option>
                        <option value="selective">Selective Backups</option>
                    </select>
                </div>

                <!-- Storage Location Filter -->
                <div style="display: flex; align-items: center; gap: 6px;">
                    <span style="font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase;">Location:</span>
                    <select wire:model.live="filterSource" style="padding: 7px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 12px; background: #ffffff; color: #0f172a; cursor: pointer;">
                        <option value="all">All Locations</option>
                        <option value="google">Google Drive (Synced)</option>
                        <option value="nas">S3 / NAS Silo Storage</option>
                        <option value="local">Local Only</option>
                    </select>
                </div>

                <!-- Per Page Selector -->
                <div style="display: flex; align-items: center; gap: 6px;">
                    <span style="font-size: 11px; font-weight: 700; color: #64748b; text-transform: uppercase;">Show:</span>
                    <select wire:model.live="perPage" style="padding: 7px 10px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 12px; background: #ffffff; color: #0f172a; cursor: pointer; font-weight: 700;">
                        <option value="5">5 per page</option>
                        <option value="10">10 per page</option>
                        <option value="20">20 per page</option>
                        <option value="50">50 per page</option>
                    </select>
                </div>

                @if(!empty($search) || $filterType !== 'all' || $filterSource !== 'all')
                    <button type="button" wire:click="resetFilters" style="background: #e2e8f0; color: #475569; border: none; padding: 7px 12px; border-radius: 8px; font-size: 11px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 5px;">
                        <i class="fa-solid fa-xmark"></i> Reset
                    </button>
                @endif
            </div>
        </div>

        @php
            $paginatedList = $this->getPaginatedBackups();
            $totalFiltered = $this->getTotalFilteredCount();
            $totalPages = $this->getTotalPages();
            $totalAll = count($backupsList);
        @endphp

        <!-- Backups Inventory Table -->
        <div style="overflow-x: auto; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px;">
            <table style="width: 100%; border-collapse: collapse; text-align: left; font-size: 13px;">
                <thead>
                    <tr style="background: #f8fafc; color: #475569; font-weight: 700; text-transform: uppercase; font-size: 11px; border-bottom: 1px solid #e2e8f0;">
                        <th style="padding: 12px 16px;">Backup File Name</th>
                        <th style="padding: 12px 16px;">Snapshot Type</th>
                        <th style="padding: 12px 16px;">Storage Location</th>
                        <th style="padding: 12px 16px;">Date Created</th>
                        <th style="padding: 12px 16px;">File Size</th>
                        <th style="padding: 12px 16px; text-align: right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($paginatedList as $backup)
                        <tr wire:key="backup-row-{{ md5($backup['filename']) }}" style="border-bottom: 1px solid #f1f5f9; transition: background 0.15s;">
                            <td style="padding: 14px 16px;">
                                @if(!empty($backup['custom_label']))
                                    <div style="font-size: 14px; font-weight: 800; color: #0f172a; margin-bottom: 3px; display: flex; align-items: center; gap: 6px;">
                                        <i class="fa-solid fa-tag" style="color: #2563eb; font-size: 12px;"></i>
                                        <span>{{ $backup['custom_label'] }}</span>
                                    </div>
                                    <div style="font-size: 11px; color: #64748b; font-family: monospace;">
                                        {{ $backup['filename'] }}
                                    </div>
                                @else
                                    <div style="font-weight: 700; color: #0f172a; font-family: monospace; font-size: 13px;">
                                        <i class="fa-solid fa-file-code" style="color: #64748b; margin-right: 6px;"></i>
                                        {{ $backup['filename'] }}
                                    </div>
                                @endif

                                @if(!empty($backup['total_records']) || !empty($backup['tables_count']))
                                    <div style="font-size: 11px; color: #64748b; margin-top: 4px; display: flex; align-items: center; gap: 8px;">
                                        @if(!empty($backup['tables_count']))
                                            <span><i class="fa-solid fa-table" style="margin-right: 3px; color: #94a3b8;"></i>{{ $backup['tables_count'] }} tables</span>
                                        @endif
                                        @if(!empty($backup['total_records']))
                                            <span><i class="fa-solid fa-database" style="margin-right: 3px; color: #94a3b8;"></i>{{ number_format($backup['total_records']) }} records</span>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td style="padding: 14px 16px;">
                                <span style="display: inline-flex; align-items: center; gap: 6px; font-size: 11px; font-weight: 700; padding: 4px 10px; border-radius: 6px; {{ $backup['type_badge'] ?? '' }}">
                                    <i class="{{ $backup['type_icon'] ?? 'fa-solid fa-database' }}"></i>
                                    {{ $backup['type'] ?? 'Full Snapshot' }}
                                </span>
                            </td>
                            <td style="padding: 14px 16px;">
                                <span style="display: inline-flex; align-items: center; gap: 6px; font-size: 11px; font-weight: 700; color: {{ $backup['source_color'] }}; background: #f8fafc; padding: 4px 10px; border-radius: 6px; border: 1px solid #e2e8f0;">
                                    <i class="{{ $backup['source_icon'] }}"></i>
                                    {{ $backup['source'] }}
                                </span>
                            </td>
                            <td style="padding: 14px 16px; color: #334155;">
                                {{ $backup['date_formatted'] }}
                            </td>
                            <td style="padding: 14px 16px; color: #64748b; font-family: monospace;">
                                {{ $backup['size_formatted'] }}
                            </td>
                            <td style="padding: 14px 16px; text-align: right;">
                                <div style="display: flex; gap: 8px; justify-content: flex-end;">
                                    <a href="{{ route('admin.backup.download', ['filename' => $backup['filename']]) }}" download="{{ $backup['filename'] }}" style="background: #2563eb; color: white; border: none; padding: 6px 12px; border-radius: 6px; font-size: 11px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 5px; text-decoration: none;" title="Download to local machine">
                                        <i class="fa-solid fa-download"></i> Download
                                    </a>

                                    <button type="button" wire:click="confirmRevertModal(@js($backup['filename']))" wire:loading.attr="disabled" style="background: #d97706; color: white; border: none; padding: 6px 12px; border-radius: 6px; font-size: 11px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 5px;" title="Revert system database to this target backup">
                                        <i class="fa-solid fa-rotate-left"></i> Revert
                                    </button>

                                    <button
                                        type="button"
                                        wire:click="openDeleteModal(@js($backup['filename']), @js($backup['type'] ?? ''), @js($backup['location'] ?? ''), @js($backup['size'] ?? ''))"
                                        wire:loading.attr="disabled"
                                        style="background: #ef4444; color: white; border: none; padding: 6px 10px; border-radius: 6px; font-size: 11px; font-weight: 700; cursor: pointer;"
                                        title="Delete backup file"
                                    >
                                        <i class="fa-solid fa-trash-can"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" style="padding: 36px; text-align: center; color: #64748b;">
                                <i class="fa-solid fa-box-open" style="font-size: 32px; color: #cbd5e1; margin-bottom: 10px; display: block;"></i>
                                @if(!empty($search) || $filterType !== 'all' || $filterSource !== 'all')
                                    <span style="font-size: 14px; font-weight: 600;">No backups match your current search or filter criteria.</span>
                                    <div style="margin-top: 12px;">
                                        <button type="button" wire:click="resetFilters" style="background: #2563eb; color: white; border: none; padding: 8px 18px; border-radius: 8px; font-weight: 700; font-size: 12px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                                            <i class="fa-solid fa-rotate-left"></i> Clear Filters
                                        </button>
                                    </div>
                                @else
                                    <span style="font-size: 14px; font-weight: 600;">No backup files found on Google Drive backup/ folder or local storage.</span>
                                    <div style="margin-top: 12px;">
                                        <button type="button" wire:click="openCreateBackupModal" style="background: #10b981; color: white; border: none; padding: 8px 18px; border-radius: 8px; font-weight: 700; font-size: 12px; cursor: pointer; display: inline-flex; align-items: center; gap: 6px;">
                                            <i class="fa-solid fa-plus"></i> Create First Backup Now
                                        </button>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <!-- Pagination Controls Bar -->
        @if ($totalFiltered > 0)
            <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px; margin-top: 16px; padding-top: 14px; border-top: 1px solid #f1f5f9;">
                <!-- Result Count Details -->
                <div style="font-size: 12px; color: #64748b;">
                    Showing <strong style="color: #0f172a; font-weight: 800;">{{ ($currentPage - 1) * $perPage + 1 }}</strong>
                    to <strong style="color: #0f172a; font-weight: 800;">{{ min($currentPage * $perPage, $totalFiltered) }}</strong>
                    of <strong style="color: #0f172a; font-weight: 800;">{{ $totalFiltered }}</strong> backup bundle(s)
                    @if($totalFiltered !== $totalAll)
                        <span style="background: #e2e8f0; color: #475569; padding: 2px 6px; border-radius: 4px; font-size: 11px; margin-left: 4px; font-weight: 600;">filtered from {{ $totalAll }} total</span>
                    @endif
                </div>

                <!-- Page Navigation Buttons -->
                @if ($totalPages > 1)
                    <div style="display: flex; align-items: center; gap: 6px;">
                        <!-- First Page -->
                        <button 
                            type="button" 
                            wire:click="setPage(1)" 
                            @if($currentPage === 1) disabled @endif 
                            style="padding: 6px 10px; border-radius: 6px; border: 1px solid #cbd5e1; background: {{ $currentPage === 1 ? '#f8fafc' : '#ffffff' }}; color: {{ $currentPage === 1 ? '#94a3b8' : '#334155' }}; cursor: {{ $currentPage === 1 ? 'not-allowed' : 'pointer' }}; font-size: 12px; font-weight: 700;"
                            title="First Page"
                        >
                            <i class="fa-solid fa-angles-left"></i>
                        </button>

                        <!-- Prev Page -->
                        <button 
                            type="button" 
                            wire:click="previousPage" 
                            @if($currentPage === 1) disabled @endif 
                            style="padding: 6px 12px; border-radius: 6px; border: 1px solid #cbd5e1; background: {{ $currentPage === 1 ? '#f8fafc' : '#ffffff' }}; color: {{ $currentPage === 1 ? '#94a3b8' : '#334155' }}; cursor: {{ $currentPage === 1 ? 'not-allowed' : 'pointer' }}; font-size: 12px; font-weight: 700; display: inline-flex; align-items: center; gap: 4px;"
                        >
                            <i class="fa-solid fa-chevron-left"></i> Prev
                        </button>

                        <!-- Numbered Page Pills -->
                        @php
                            $startPage = max(1, $currentPage - 2);
                            $endPage = min($totalPages, $currentPage + 2);
                        @endphp

                        @if ($startPage > 1)
                            <button type="button" wire:click="setPage(1)" style="padding: 6px 11px; border-radius: 6px; border: 1px solid #cbd5e1; background: #ffffff; color: #334155; cursor: pointer; font-size: 12px; font-weight: 700;">1</button>
                            @if ($startPage > 2)
                                <span style="color: #94a3b8; padding: 0 4px;">...</span>
                            @endif
                        @endif

                        @for ($page = $startPage; $page <= $endPage; $page++)
                            <button 
                                type="button" 
                                wire:click="setPage({{ $page }})" 
                                style="padding: 6px 12px; border-radius: 6px; font-size: 12px; font-weight: 800; cursor: pointer; transition: all 0.15s ease; border: 1px solid {{ $currentPage === $page ? '#2563eb' : '#cbd5e1' }}; background: {{ $currentPage === $page ? '#2563eb' : '#ffffff' }}; color: {{ $currentPage === $page ? '#ffffff' : '#334155' }}; box-shadow: {{ $currentPage === $page ? '0 2px 6px rgba(37, 99, 235, 0.3)' : 'none' }};"
                            >
                                {{ $page }}
                            </button>
                        @endfor

                        @if ($endPage < $totalPages)
                            @if ($endPage < $totalPages - 1)
                                <span style="color: #94a3b8; padding: 0 4px;">...</span>
                            @endif
                            <button type="button" wire:click="setPage({{ $totalPages }})" style="padding: 6px 11px; border-radius: 6px; border: 1px solid #cbd5e1; background: #ffffff; color: #334155; cursor: pointer; font-size: 12px; font-weight: 700;">{{ $totalPages }}</button>
                        @endif

                        <!-- Next Page -->
                        <button 
                            type="button" 
                            wire:click="nextPage" 
                            @if($currentPage === $totalPages) disabled @endif 
                            style="padding: 6px 12px; border-radius: 6px; border: 1px solid #cbd5e1; background: {{ $currentPage === $totalPages ? '#f8fafc' : '#ffffff' }}; color: {{ $currentPage === $totalPages ? '#94a3b8' : '#334155' }}; cursor: {{ $currentPage === $totalPages ? 'not-allowed' : 'pointer' }}; font-size: 12px; font-weight: 700; display: inline-flex; align-items: center; gap: 4px;"
                        >
                            Next <i class="fa-solid fa-chevron-right"></i>
                        </button>

                        <!-- Last Page -->
                        <button 
                            type="button" 
                            wire:click="setPage({{ $totalPages }})" 
                            @if($currentPage === $totalPages) disabled @endif 
                            style="padding: 6px 10px; border-radius: 6px; border: 1px solid #cbd5e1; background: {{ $currentPage === $totalPages ? '#f8fafc' : '#ffffff' }}; color: {{ $currentPage === $totalPages ? '#94a3b8' : '#334155' }}; cursor: {{ $currentPage === $totalPages ? 'not-allowed' : 'pointer' }}; font-size: 12px; font-weight: 700;"
                            title="Last Page"
                        >
                            <i class="fa-solid fa-angles-right"></i>
                        </button>
                    </div>
                @endif
            </div>
        @endif
    </div>

    <!-- Configure & Generate System Backup Modal -->
    @if ($showCreateBackupModal)
    <div style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(15, 23, 42, 0.85); backdrop-filter: blur(6px); z-index: 99999; display: flex; align-items: center; justify-content: center; color: #0f172a; padding: 20px;">
        <div style="background: #ffffff; padding: 28px 32px; border-radius: 16px; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.45); width: 100%; max-width: 720px; border: 1px solid #cbd5e1; max-height: 90vh; display: flex; flex-direction: column; overflow: hidden;">
            
            <!-- Modal Header -->
            <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 16px; border-bottom: 1px solid #f1f5f9; padding-bottom: 14px;">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <div style="width: 40px; height: 40px; border-radius: 10px; background: #ecfdf5; color: #10b981; display: flex; align-items: center; justify-content: center; font-size: 20px;">
                        <i class="fa-solid fa-sliders"></i>
                    </div>
                    <div>
                        <h3 style="font-size: 18px; font-weight: 800; margin: 0; color: #0f172a;">Configure System Backup</h3>
                        <span style="font-size: 12px; color: #64748b;">Choose between full system backup or custom selective data backup</span>
                    </div>
                </div>
                <button type="button" wire:click="$set('showCreateBackupModal', false)" style="background: none; border: none; font-size: 22px; color: #94a3b8; cursor: pointer; padding: 4px; line-height: 1;" onmouseover="this.style.color='#0f172a'" onmouseout="this.style.color='#94a3b8'">&times;</button>
            </div>

            <!-- Scrollable Body -->
            <div style="overflow-y: auto; flex: 1; padding-right: 4px;">
                <!-- Backup Mode Selector Cards -->
                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 12px; margin-bottom: 20px;">
                    <!-- Mode 1: Full System -->
                    <div wire:click="$set('backupMode', 'full')" style="padding: 16px; border-radius: 12px; border: 2px solid {{ $backupMode === 'full' ? '#10b981' : '#e2e8f0' }}; background: {{ $backupMode === 'full' ? '#f0fdf4' : '#ffffff' }}; cursor: pointer; transition: all 0.15s ease; position: relative;">
                        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 6px;">
                            <i class="fa-solid fa-database" style="font-size: 18px; color: {{ $backupMode === 'full' ? '#10b981' : '#64748b' }};"></i>
                            <span style="font-size: 14px; font-weight: 800; color: #0f172a;">Full System Snapshot</span>
                            @if($backupMode === 'full')
                                <span style="margin-left: auto; background: #10b981; color: white; padding: 2px 8px; border-radius: 9999px; font-size: 10px; font-weight: 800;">SELECTED</span>
                            @endif
                        </div>
                        <p style="margin: 0; font-size: 12px; color: #64748b; line-height: 1.4;">
                            Backs up all database tables in a single complete snapshot. Recommended for full protection.
                        </p>
                    </div>

                    <!-- Mode 2: Selective Backup -->
                    <div wire:click="$set('backupMode', 'selective')" style="padding: 16px; border-radius: 12px; border: 2px solid {{ $backupMode === 'selective' ? '#d97706' : '#e2e8f0' }}; background: {{ $backupMode === 'selective' ? '#fffbeb' : '#ffffff' }}; cursor: pointer; transition: all 0.15s ease; position: relative;">
                        <div style="display: flex; align-items: center; gap: 10px; margin-bottom: 6px;">
                            <i class="fa-solid fa-filter" style="font-size: 18px; color: {{ $backupMode === 'selective' ? '#d97706' : '#64748b' }};"></i>
                            <span style="font-size: 14px; font-weight: 800; color: #0f172a;">Selective Custom Backup</span>
                            @if($backupMode === 'selective')
                                <span style="margin-left: auto; background: #d97706; color: white; padding: 2px 8px; border-radius: 9999px; font-size: 10px; font-weight: 800;">SELECTED</span>
                            @endif
                        </div>
                        <p style="margin: 0; font-size: 12px; color: #64748b; line-height: 1.4;">
                            Choose specific data categories to back up (Users, Offices, Roles, Flows, DTS, RDP, DCS, Chatify, Logs).
                        </p>
                    </div>
                </div>

                <!-- Custom Backup Label / Name Input -->
                <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 14px 16px; margin-bottom: 18px;">
                    <label style="display: block; font-size: 13px; font-weight: 700; color: #334155; margin-bottom: 6px;">
                        <i class="fa-solid fa-tag" style="color: #2563eb; margin-right: 6px;"></i>
                        Custom Backup Name / Label <span style="font-size: 11px; font-weight: 500; color: #64748b;">(Optional)</span>
                    </label>
                    <input 
                        type="text" 
                        wire:model.live.debounce.250ms="customBackupLabel" 
                        placeholder="e.g. BACKUP for testing, Before 2026 Migration, Pre-update Snapshot" 
                        style="width: 100%; padding: 9px 12px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 13px; background: #ffffff; color: #0f172a; outline: none; box-sizing: border-box;"
                    >
                    <div style="font-size: 11px; color: #64748b; margin-top: 5px;">
                        @if(trim($customBackupLabel))
                            File name preview: <code style="font-family: monospace; font-weight: 700; color: #2563eb; background: #eff6ff; padding: 2px 6px; border-radius: 4px;">[{{ preg_replace('/[\/\\\:\*\?"<>\|]/', '', trim($customBackupLabel)) }}]{{ date('d-m-Y-Hi') }}.json</code>
                        @else
                            File name preview: <code style="font-family: monospace; color: #64748b; background: #e2e8f0; padding: 2px 6px; border-radius: 4px;">{{ date('d-m-Y-Hi') }}.json</code>
                        @endif
                    </div>
                </div>

                <!-- Category Checkboxes (Only when Selective mode is active) -->
                @if ($backupMode === 'selective')
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 16px; margin-bottom: 16px;">
                        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px; margin-bottom: 12px;">
                            <span style="font-size: 13px; font-weight: 700; color: #334155;">Select Categories to Include:</span>
                            <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                                <button type="button" wire:click="selectDcsCatalogsOnly" style="background: #eef2ff; color: #4338ca; border: 1px solid #c7d2fe; padding: 4px 10px; border-radius: 6px; font-size: 11px; font-weight: 700; cursor: pointer; display: inline-flex; align-items: center; gap: 5px;">
                                    <i class="fa-solid fa-layer-group"></i>
                                    DCS Catalogs Only (No Docs)
                                </button>
                                <button type="button" wire:click="selectAllCategories" style="background: #e2e8f0; color: #334155; border: none; padding: 4px 10px; border-radius: 6px; font-size: 11px; font-weight: 700; cursor: pointer;">
                                    Select All
                                </button>
                                <button type="button" wire:click="deselectAllCategories" style="background: #e2e8f0; color: #64748b; border: none; padding: 4px 10px; border-radius: 6px; font-size: 11px; font-weight: 700; cursor: pointer;">
                                    Deselect All
                                </button>
                            </div>
                        </div>

                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(290px, 1fr)); gap: 10px;">
                            @foreach ($this->getBackupCategoryDefinitions() as $catKey => $cat)
                                @php
                                    $isChecked = in_array($catKey, $selectedBackupCategories);
                                @endphp
                                <label style="display: flex; align-items: flex-start; gap: 12px; padding: 12px; border-radius: 8px; background: #ffffff; border: 1.5px solid {{ $isChecked ? $cat['color'] : '#e2e8f0' }}; cursor: pointer; transition: all 0.15s ease;">
                                    <input type="checkbox" wire:model.live="selectedBackupCategories" value="{{ $catKey }}" style="margin-top: 3px; accent-color: {{ $cat['color'] }}; width: 16px; height: 16px; cursor: pointer;">
                                    <div style="flex: 1;">
                                        <div style="display: flex; align-items: center; gap: 6px; margin-bottom: 2px;">
                                            <i class="{{ $cat['icon'] }}" style="color: {{ $cat['color'] }}; font-size: 13px;"></i>
                                            <strong style="font-size: 13px; color: #0f172a;">{{ $cat['name'] }}</strong>
                                        </div>
                                        <p style="margin: 0 0 4px 0; font-size: 11px; color: #64748b; line-height: 1.3;">
                                            {{ $cat['description'] }}
                                        </p>
                                        <span style="font-size: 10px; font-family: monospace; color: #94a3b8;">
                                            Tables: {{ implode(', ', $cat['tables']) }}
                                        </span>
                                    </div>
                                </label>
                            @endforeach
                        </div>
                    </div>
                @endif
            </div>

            <!-- Modal Footer -->
            <div style="display: flex; gap: 10px; justify-content: flex-end; border-top: 1px solid #f1f5f9; padding-top: 14px; margin-top: 12px;">
                <button type="button" wire:click="$set('showCreateBackupModal', false)" style="background: #e2e8f0; color: #475569; border: none; padding: 10px 18px; border-radius: 8px; font-weight: 700; font-size: 13px; cursor: pointer;">
                    Cancel
                </button>
                <button type="button" wire:click="createBackup" wire:loading.attr="disabled" style="background: #10b981; color: #ffffff; border: none; padding: 10px 22px; border-radius: 8px; font-weight: 700; font-size: 13px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);">
                    <i class="fa-solid fa-cloud-arrow-up" wire:loading.remove wire:target="createBackup"></i>
                    <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="createBackup"></i>
                    <span>Start Backup Generation</span>
                </button>
            </div>
        </div>
    </div>
    @endif

    <!-- Delete Backup Confirmation Modal -->
    @if ($showDeleteConfirmModal)
    <div
        wire:key="delete-backup-confirm-modal"
        @keydown.escape.window="$wire.cancelDeleteModal()"
        style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(15, 23, 42, 0.78); backdrop-filter: blur(5px); z-index: 99999; display: flex; align-items: center; justify-content: center; padding: 20px;"
    >
        <div style="background: #ffffff; color: #0f172a; padding: 26px 28px; border-radius: 16px; box-shadow: 0 25px 55px -12px rgba(0, 0, 0, 0.45); width: 100%; max-width: 480px; border: 1.5px solid #fca5a5;">
            <div style="display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; margin-bottom: 14px;">
                <div style="display: flex; align-items: center; gap: 12px;">
                    <div style="width: 42px; height: 42px; border-radius: 11px; background: #fef2f2; border: 1px solid #fecaca; color: #dc2626; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0;">
                        <i class="fa-solid fa-trash-can" style="font-size: 17px;"></i>
                    </div>
                    <div>
                        <h3 style="font-size: 17px; font-weight: 800; margin: 0; color: #0f172a;">Delete Backup File</h3>
                        <p style="font-size: 12px; color: #64748b; margin: 2px 0 0;">This action permanently removes the backup bundle.</p>
                    </div>
                </div>
                <button type="button" wire:click="cancelDeleteModal" aria-label="Close" style="background: transparent; border: none; color: #94a3b8; font-size: 20px; line-height: 1; cursor: pointer; padding: 2px 6px;">&times;</button>
            </div>

            <div style="background: #fef2f2; border: 1px solid #fecaca; border-radius: 10px; padding: 12px 14px; margin-bottom: 18px;">
                <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.05em; color: #991b1b; margin-bottom: 6px;">
                    Backup File to Delete
                </div>
                <div style="font-family: monospace; font-size: 13px; font-weight: 700; color: #7f1d1d; word-break: break-all; background: #ffffff; border: 1px solid #fecaca; border-radius: 7px; padding: 8px 10px;">
                    {{ $deleteTargetFilename }}
                </div>
                @if ($deleteTargetType !== '' || $deleteTargetLocation !== '' || $deleteTargetSize !== '')
                <div style="display: flex; flex-wrap: wrap; gap: 10px; margin-top: 8px; font-size: 11.5px; color: #991b1b;">
                    @if ($deleteTargetType !== '')
                        <span><strong>Type:</strong> {{ $deleteTargetType }}</span>
                    @endif
                    @if ($deleteTargetLocation !== '')
                        <span><strong>Storage:</strong> {{ $deleteTargetLocation }}</span>
                    @endif
                    @if ($deleteTargetSize !== '')
                        <span><strong>Size:</strong> {{ $deleteTargetSize }}</span>
                    @endif
                </div>
                @endif
            </div>

            <p style="font-size: 12.5px; color: #475569; line-height: 1.5; margin: 0 0 18px;">
                The selected file will be permanently deleted from <strong>Local</strong>, <strong>S3 / NAS</strong>, and <strong>Google Drive</strong> storage and cannot be recovered.
            </p>

            <div style="display: flex; gap: 10px; justify-content: flex-end;">
                <button
                    type="button"
                    wire:click="cancelDeleteModal"
                    wire:loading.attr="disabled"
                    wire:target="confirmDeleteBackup"
                    style="background: #f1f5f9; color: #334155; border: 1px solid #cbd5e1; padding: 9px 16px; border-radius: 8px; font-weight: 700; font-size: 13px; cursor: pointer;"
                >
                    Cancel
                </button>
                <button
                    type="button"
                    wire:click="confirmDeleteBackup"
                    wire:loading.attr="disabled"
                    wire:target="confirmDeleteBackup"
                    style="background: #dc2626; color: #ffffff; border: none; padding: 9px 18px; border-radius: 8px; font-weight: 700; font-size: 13px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 12px rgba(220, 38, 38, 0.28);"
                >
                    <i class="fa-solid fa-trash-can" wire:loading.remove wire:target="confirmDeleteBackup"></i>
                    <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="confirmDeleteBackup"></i>
                    <span wire:loading.remove wire:target="confirmDeleteBackup">Delete Backup</span>
                    <span wire:loading wire:target="confirmDeleteBackup">Deleting…</span>
                </button>
            </div>
        </div>
    </div>
    @endif

    <!-- Revert Confirmation Modal -->
    @if ($showRevertConfirmModal)
    @php
        $isZipTarget = str_ends_with(strtolower($selectedTargetBackup), '.zip');
    @endphp
    <div x-data="{ confirmText: '' }" style="position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(15, 23, 42, 0.85); backdrop-filter: blur(6px); z-index: 99999; display: flex; align-items: center; justify-content: center; color: white; padding: 20px;">
        <div style="background: #ffffff; color: #0f172a; padding: 28px 32px; border-radius: 16px; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.45); width: 100%; max-width: 520px; border: 2px solid #f59e0b;">
            <div style="display: flex; align-items: center; gap: 12px; margin-bottom: 14px; color: #d97706;">
                <i class="fa-solid fa-triangle-exclamation" style="font-size: 28px;"></i>
                <h3 style="font-size: 19px; font-weight: 800; margin: 0; color: #0f172a;">
                    {{ $isZipTarget ? 'Confirm Restoring DCS Files Archive' : 'Confirm Reverting System Database' }}
                </h3>
            </div>

            <div style="background: #fffbeb; border: 1px solid #fde68a; border-radius: 8px; padding: 12px 14px; font-size: 12px; color: #92400e; margin-bottom: 16px; line-height: 1.5;">
                <strong>⚠️ CAUTION & EMERGENCY WARNING:</strong>
                @if ($isZipTarget)
                    You are about to extract and restore physical DCS files from archive <code style="background: #fef3c7; padding: 2px 6px; border-radius: 4px; font-family: monospace; font-weight: 700; color: #78350f;">{{ $selectedTargetBackup }}</code>.
                    Matching files in DCS storage directories will be overwritten.
                @else
                    You are about to restore the system database to target backup <code style="background: #fef3c7; padding: 2px 6px; border-radius: 4px; font-family: monospace; font-weight: 700; color: #78350f;">{{ $selectedTargetBackup }}</code>.
                    All current database records will be replaced with data from this target backup file.
                @endif
            </div>

            @if ($errorMessage)
            <div style="background: #fef2f2; border: 1px solid #fecaca; border-radius: 8px; padding: 10px 14px; font-size: 12px; color: #dc2626; margin-bottom: 16px; font-weight: 600;">
                <i class="fa-solid fa-circle-exclamation"></i> {{ $errorMessage }}
            </div>
            @endif

            <div style="margin-bottom: 16px;">
                <label style="display: block; font-size: 12px; font-weight: 700; color: #334155; margin-bottom: 6px;">
                    Type <span style="color: #ef4444; font-family: monospace;">REVERT</span> below to authorize:
                </label>
                <input
                    type="text"
                    wire:model="backupConfirmInput"
                    x-model="confirmText"
                    @keydown.enter.prevent="if (confirmText.trim().toUpperCase() === 'REVERT') { $wire.startRevertProcess(); }"
                    placeholder="Type REVERT"
                    autocomplete="off"
                    style="width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 13px; font-family: monospace; font-weight: 700; color: #0f172a;"
                >
            </div>

            <div style="display: flex; gap: 10px; justify-content: flex-end;">
                <button type="button" wire:click="cancelRevertModal" wire:loading.attr="disabled" wire:target="startRevertProcess" style="background: #e2e8f0; color: #475569; border: none; padding: 10px 18px; border-radius: 8px; font-weight: 700; font-size: 13px; cursor: pointer;">
                    Cancel
                </button>
                <button
                    type="button"
                    wire:click="startRevertProcess"
                    wire:loading.attr="disabled"
                    wire:target="startRevertProcess"
                    :disabled="confirmText.trim().toUpperCase() !== 'REVERT'"
                    :style="{ opacity: confirmText.trim().toUpperCase() !== 'REVERT' ? 0.5 : 1, cursor: confirmText.trim().toUpperCase() !== 'REVERT' ? 'not-allowed' : 'pointer' }"
                    style="background: #d97706; color: #ffffff; border: none; padding: 10px 20px; border-radius: 8px; font-weight: 700; font-size: 13px; cursor: pointer; display: inline-flex; align-items: center; gap: 8px; box-shadow: 0 4px 12px rgba(217, 119, 6, 0.3);"
                >
                    <i class="fa-solid fa-rotate-left" wire:loading.remove wire:target="startRevertProcess"></i>
                    <i class="fa-solid fa-spinner fa-spin" wire:loading wire:target="startRevertProcess"></i>
                    <span wire:loading.remove wire:target="startRevertProcess">{{ $isZipTarget ? 'Restore DCS Files' : 'Execute Target Revert' }}</span>
                    <span wire:loading wire:target="startRevertProcess">{{ $isZipTarget ? 'Restoring Files...' : 'Restoring Database...' }}</span>
                </button>
            </div>
        </div>
    </div>
    @endif

    <!-- Active Restoring Overlay (Displays ONLY while server executes database restore) -->
    <div wire:loading.flex wire:target="startRevertProcess" style="display: none; position: fixed; top: 0; left: 0; right: 0; bottom: 0; background: rgba(15, 23, 42, 0.85); backdrop-filter: blur(6px); z-index: 100000; align-items: center; justify-content: center; color: white; padding: 20px;">
        <div style="background: #ffffff; color: #0f172a; padding: 32px 36px; border-radius: 16px; box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.5); width: 100%; max-width: 540px; text-align: center; border: 2px solid #d97706;">
            <div style="width: 64px; height: 64px; border-radius: 50%; background: #fef3c7; display: inline-flex; align-items: center; justify-content: center; margin-bottom: 18px;">
                <i class="fa-solid fa-rotate-left fa-spin" style="font-size: 30px; color: #d97706;"></i>
            </div>
            <h4 style="font-size: 20px; font-weight: 800; margin: 0 0 10px 0; color: #0f172a;">Restoring System Database...</h4>
            <p style="font-size: 13px; color: #64748b; line-height: 1.6; margin: 0 0 18px 0;">
                Clearing and applying records from <strong style="color: #0f172a; font-family: monospace;">{{ $selectedTargetBackup ?: ($revertTargetFilename ?: 'target backup snapshot') }}</strong>.<br>
                Please do not close or refresh this tab. This may take 15–30 seconds.
            </p>
            <div style="display: inline-flex; align-items: center; gap: 8px; font-size: 12px; font-weight: 700; color: #d97706; background: #fffbeb; padding: 8px 18px; border-radius: 9999px; border: 1px solid #fde68a;">
                <i class="fa-solid fa-database"></i> Executing safe transaction & sequence resync
            </div>
        </div>
    </div>
</div>
